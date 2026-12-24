<?php

namespace App\Services\Orcamento;

/**
 * Leitura e calculo de precos: SINAPI (por competencia/UF/regime), ultima compra (nfc_itens), composicao propria e preco adotado.
 * Nao grava nada: so le as bases importadas e o historico de compras existente.
 */
class OrcPrecoService extends OrcBase
{
    private $cacheSinapi = [];
    private $cacheCompra = [];

    public function sinapiPreco($o, string $tipo, ?string $codigo): ?float
    {
        if (!$codigo || !$o->competencia) {
            return null;
        }
        // o orcamento fica preso a competencia, regime E REVISAO usados (retificacoes do SINAPI nao o recalculam)
        $rev = (int) ($o->sinapi_revisao ?? 0);
        $k = $o->competencia . $o->uf . $o->regime . $rev . $tipo . $codigo;
        if (!array_key_exists($k, $this->cacheSinapi)) {
            $v = $this->db()->table('orc_sinapi_itens')->where('competencia', $o->competencia)->where('uf', $o->uf)->where('regime', $o->regime)->where('revisao', $rev)
                ->where('tipo', $tipo)->where('codigo', $codigo)->value('preco');
            $this->cacheSinapi[$k] = $v === null ? null : (float) $v;
        }
        return $this->cacheSinapi[$k];
    }

    /** Ultimo preco unitario pago do produto (nfc_itens), convertido pelo fator do vinculo quando existir. */
    public function ultimaCompra(?int $prodId): ?float
    {
        if (!$prodId) {
            return null;
        }
        if (!array_key_exists($prodId, $this->cacheCompra)) {
            $v = $this->db()->table('nfc_itens')->where('id_prod', $prodId)->where('vl_unt', '>', 0)->orderByDesc('Id')->value('vl_unt');
            $this->cacheCompra[$prodId] = $v === null ? null : (float) $v;
        }
        return $this->cacheCompra[$prodId];
    }

    /** Preco unitario de um insumo da composicao: [preco|null, rotulo da origem]. */
    public function precoInsumo($o, $it): array
    {
        if ($it->fonte_preco === 'SINAPI') {
            $p = $this->sinapiPreco($o, $it->sinapi_tipo ?: 'INSUMO', $it->sinapi_codigo);
            if ($p !== null && $it->sinapi_codigo) {
                $v = $this->db()->table('orc_vinculos')->where('sinapi_tipo', $it->sinapi_tipo ?: 'INSUMO')->where('sinapi_codigo', $it->sinapi_codigo)->first();
                if ($v && (float) $v->fator > 0 && (float) $v->fator !== 1.0) {
                    $p = $p / (float) $v->fator;                       // preco SINAPI na unidade interna
                }
            }
            return [$p, 'SINAPI ' . ($it->sinapi_codigo ?: '')];
        }
        if ($it->fonte_preco === 'PRODUTO') {
            return [$this->ultimaCompra($it->prod_id ? (int) $it->prod_id : null), 'Última compra'];
        }
        return [$it->preco_manual === null ? null : (float) $it->preco_manual, 'Manual'];
    }

    /**
     * Custo unitario de uma composicao: totais por categoria, perdas, encargos, linhas e faltas (insumos sem preco / coeficiente invalido).
     */
    public function custoComposicao($o, int $composicaoId): array
    {
        $itens = $this->db()->table('orc_composicao_itens')->where('composicao_id', $composicaoId)->orderBy('ordem')->orderBy('id')->get();
        $r = ['MATERIAL' => 0.0, 'MAO_OBRA' => 0.0, 'EQUIPAMENTO' => 0.0, 'SERVICO' => 0.0, 'perdas' => 0.0, 'encargos' => 0.0, 'direto' => 0.0, 'completa' => $itens->count() > 0, 'faltas' => [], 'linhas' => []];
        if (!$itens->count()) {
            $r['faltas'][] = 'Composição sem insumos';
        }
        foreach ($itens as $it) {
            list($preco, $orig) = $this->precoInsumo($o, $it);
            $coef = (float) $it->coeficiente;
            if ($coef <= 0) {
                $r['completa'] = false;
                $r['faltas'][] = $it->descricao . ': coeficiente inválido';
            }
            if ($preco === null || $preco <= 0) {
                $r['completa'] = false;
                $r['faltas'][] = $it->descricao . ': sem preço (' . $orig . ')';
            }
            $base = $coef * (float) $preco;
            $perda = $base * (float) $it->perda_pct / 100;
            $r[$it->categoria] += $base;
            $r['perdas'] += $perda;
            $r['linhas'][] = ['id' => (int) $it->id, 'categoria' => $it->categoria, 'descricao' => $it->descricao, 'unidade' => $it->unidade, 'coeficiente' => $coef, 'perda_pct' => (float) $it->perda_pct,
                'preco' => $preco, 'origem' => $orig, 'custo' => round($base + $perda, 4)];
        }
        $r['encargos'] = $r['MAO_OBRA'] * (float) $o->encargos_pct / 100;
        $r['direto'] = $r['MATERIAL'] + $r['MAO_OBRA'] + $r['EQUIPAMENTO'] + $r['SERVICO'] + $r['perdas'] + $r['encargos'];
        return $r;
    }

    /** Recalcula a precificacao de TODOS os servicos do orcamento e o total. Chamar dentro de transacao. */
    public function recalcular($o): void
    {
        $db = $this->db();
        $itens = $db->table('orc_itens')->where('orc_id', $o->id)->get();
        $qtds = $db->table('orc_quantitativos')->where('orc_id', $o->id)->where('situacao', '!=', 'SUBSTITUIDO')->selectRaw('eap_id, SUM(quantidade) as q')->groupBy('eap_id')->pluck('q', 'eap_id')->all();
        $conta = app(OrcEapService::class)->contagem((int) $o->id);     // anti dupla contagem: so itens ativos que a totalizacao manda somar
        $total = 0.0;
        foreach ($itens as $i) {
            $qtd = (float) ($qtds[$i->eap_id] ?? 0);
            $pSin = $i->sinapi_codigo ? $this->sinapiPreco($o, 'COMPOSICAO', $i->sinapi_codigo) : null;
            $pPro = null; $cc = null;
            if ($i->composicao_id) {
                $cc = $this->custoComposicao($o, (int) $i->composicao_id);
                $pPro = $cc['completa'] ? round($cc['direto'], 4) : null;
            }
            $pCom = $this->ultimaCompra($i->prod_id ? (int) $i->prod_id : null);
            $mapa = ['PROPRIA' => $pPro, 'SINAPI' => $pSin, 'COMPRA' => $pCom, 'MANUAL' => $i->preco_manual === null ? null : (float) $i->preco_manual,
                'COTACAO' => $i->preco_manual === null ? null : (float) $i->preco_manual, 'CONTRATO' => $i->preco_manual === null ? null : (float) $i->preco_manual];
            $adot = $mapa[$i->fonte] ?? null;
            $adot = ($adot !== null && $adot > 0) ? round($adot, 4) : null;
            $mat = $mo = $eq = $sv = $pd = $en = 0.0;
            if ($adot !== null) {
                if ($i->fonte === 'PROPRIA' && $cc) {
                    $mat = $cc['MATERIAL']; $mo = $cc['MAO_OBRA']; $eq = $cc['EQUIPAMENTO']; $sv = $cc['SERVICO']; $pd = $cc['perdas']; $en = $cc['encargos'];
                } else {
                    $sv = $adot;
                }
            }
            $bdiPct = $i->bdi_pct !== null ? (float) $i->bdi_pct : (float) $o->bdi;
            $bdi = ($adot ?: 0) * $bdiPct / 100;
            $unit = ($adot ?: 0) + $bdi;
            $tot = isset($conta[$i->eap_id]) ? round($qtd * $unit, 2) : 0.0;
            $total += $tot;
            $db->table('orc_itens')->where('id', $i->id)->update([
                'preco_sinapi' => $pSin, 'preco_propria' => $pPro, 'preco_compra' => $pCom, 'preco_adotado' => $adot,
                'custo_material' => round($mat, 4), 'custo_mao_obra' => round($mo, 4), 'custo_equipamento' => round($eq, 4), 'custo_servico' => round($sv, 4),
                'custo_perdas' => round($pd, 4), 'custo_encargos' => round($en, 4), 'custo_bdi' => round($bdi, 4), 'preco_unit' => round($unit, 4), 'quantidade' => round($qtd, 4), 'total' => $tot, 'updated_at' => now(),
            ]);
        }
        $db->table('orc_orcamentos')->where('id', $o->id)->update(['total' => round($total, 2), 'updated_at' => now()]);
    }
}
