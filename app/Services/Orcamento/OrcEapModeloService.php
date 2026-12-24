<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * Modelos de EAP reutilizaveis (so estrutura: etapas, subetapas e servicos com unidade; nunca quantidade, composicao ou preco).
 * Aplicacao complementar e idempotente: reutiliza o que ja existe (mesmo nome sob o mesmo pai), cria so o que falta, mostra a
 * previa do impacto, aceita itens opcionais e pode ser desfeita em lote (com justificativa e auditoria).
 */
class OrcEapModeloService extends OrcBase
{
    /** Popula o modelo padrao a partir de config/orcamento_modelos.php na primeira leitura (idempotente). */
    private function semear(): void
    {
        $db = $this->db();
        foreach (config('orcamento_modelos', []) as $codigo => $m) {
            if ($db->table('orc_eap_modelos')->where('codigo', $codigo)->exists()) { continue; }
            $mid = (int) $db->table('orc_eap_modelos')->insertGetId(['codigo' => $codigo, 'nome' => $m['nome'], 'descricao' => $m['descricao'], 'sistema' => 1, 'ativo' => 1, 'usuario' => 'sistema', 'created_at' => now(), 'updated_at' => now()]);
            foreach ($m['etapas'] as $i => $e) {
                $eid = (int) $db->table('orc_eap_modelo_itens')->insertGetId(['modelo_id' => $mid, 'pai_id' => null, 'seg' => str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT), 'nome' => $e[0], 'natureza' => 'AGRUPADOR', 'familia' => $e[1] ?? null, 'ordem' => $i + 1]);
                foreach ($e[2] as $j => $s) {
                    $sid = (int) $db->table('orc_eap_modelo_itens')->insertGetId(['modelo_id' => $mid, 'pai_id' => $eid, 'seg' => str_pad((string) ($j + 1), 2, '0', STR_PAD_LEFT), 'nome' => $s[0], 'natureza' => 'PACOTE', 'familia' => $e[1] ?? null, 'ordem' => $j + 1]);
                    foreach ($s[1] as $k => $sv) {
                        $p = explode('|', $sv);
                        $db->table('orc_eap_modelo_itens')->insert(['modelo_id' => $mid, 'pai_id' => $sid, 'seg' => str_pad((string) ($k + 1), 2, '0', STR_PAD_LEFT), 'nome' => $p[0], 'natureza' => 'SERVICO', 'und' => $p[1] ?? null, 'familia' => $e[1] ?? null, 'opcional' => ($p[2] ?? '') === 'opc' ? 1 : 0, 'ordem' => $k + 1]);
                    }
                }
            }
        }
    }

    public function listar(): array
    {
        $this->exigir('visualizar');
        $this->semear();
        $db = $this->db();
        $r = [];
        foreach ($db->table('orc_eap_modelos')->where('ativo', 1)->orderBy('nome')->get() as $m) {
            $it = $db->table('orc_eap_modelo_itens')->where('modelo_id', $m->id)->orderBy('ordem')->orderBy('id')->get();
            $m->itens = $it->all();
            $m->resumo = ['etapas' => $it->where('natureza', 'AGRUPADOR')->count(), 'pacotes' => $it->where('natureza', 'PACOTE')->count(), 'servicos' => $it->where('natureza', 'SERVICO')->count(), 'opcionais' => $it->where('opcional', 1)->count()];
            $r[] = $m;
        }
        return $r;
    }

    /** Plano de aplicacao: cada item do modelo com a acao (CRIAR | REUTILIZAR | OMITIR) e o codigo resultante. Nao grava. */
    private function plano(int $oid, int $modeloId, int $paiId, array $opcionais): array
    {
        $db = $this->db();
        $m = $db->table('orc_eap_modelos')->where('id', $modeloId)->where('ativo', 1)->first();
        if (!$m) { throw new TerrenoException('Modelo de EAP não encontrado.', 404); }
        $pai = $db->table('orc_eap')->where('id', $paiId)->where('orc_id', $oid)->first();
        if (!$pai) { throw new TerrenoException('Informe o item da EAP onde o modelo será aplicado.'); }
        if (!$pai->ativo) { throw new TerrenoException('O item de destino está inativo.'); }
        $cfg = config('orcamento');
        if (!in_array('ETAPA', $cfg['eap_filhos'][$pai->tipo] ?? [], true)) { throw new TerrenoException('Um(a) ' . $cfg['eap_tipos'][$pai->tipo] . ' não aceita etapas. Escolha o empreendimento, obra, bloco ou outra etapa.'); }
        $itens = $db->table('orc_eap_modelo_itens')->where('modelo_id', $modeloId)->orderBy('ordem')->orderBy('id')->get();
        $porPai = $itens->groupBy(function ($x) { return $x->pai_id ?: 0; });
        $existentes = $db->table('orc_eap')->where('orc_id', $oid)->get();
        $codigos = $existentes->pluck('codigo')->flip()->all();
        $linhas = []; $erros = [];
        $max = 0;
        $visita = function ($mi, $paiReal, $paiCod, $nivel, $herdaOmitido) use (&$visita, &$linhas, &$erros, $porPai, $existentes, &$codigos, $opcionais, $cfg, &$max) {
            $omitido = $herdaOmitido || ($mi->opcional && !in_array((int) $mi->id, $opcionais, true));
            $ex = $paiReal ? $existentes->first(function ($x) use ($paiReal, $mi) { return (int) $x->pai_id === (int) $paiReal && OrcEapService::norm($x->nome) === OrcEapService::norm($mi->nome) && $x->ativo; }) : null;
            $acao = $omitido ? 'OMITIR' : ($ex ? 'REUTILIZAR' : 'CRIAR');
            $cod = $ex ? $ex->codigo : null;
            if ($acao === 'CRIAR') {
                $cod = $paiCod . '.' . $mi->seg;
                if (isset($codigos[$cod])) { $n = 1; do { $cod = $paiCod . '.' . str_pad((string) (100 + $n++), 3, '0', STR_PAD_LEFT); } while (isset($codigos[$cod])); }
                $codigos[$cod] = true;
            }
            if ($nivel > $cfg['eap_nivel_max'] && $acao !== 'OMITIR') { $erros[] = $mi->nome . ' ficaria no nível ' . $nivel . ' (máximo ' . $cfg['eap_nivel_max'] . ').'; }
            $max = max($max, $nivel);
            $linhas[] = ['id' => (int) $mi->id, 'pai_modelo_id' => $mi->pai_id ? (int) $mi->pai_id : null, 'nivel' => $nivel, 'natureza' => $mi->natureza, 'nome' => $mi->nome, 'und' => $mi->und, 'opcional' => (bool) $mi->opcional, 'acao' => $acao, 'codigo' => $cod, 'eap_id' => $ex ? (int) $ex->id : null, 'omitido' => $omitido];
            foreach ($porPai[$mi->id] ?? [] as $f) { $visita($f, $ex ? $ex->id : null, $cod ?? ($paiCod . '.' . $mi->seg), $nivel + 1, $omitido); }
        };
        foreach ($porPai[0] ?? [] as $raiz) { $visita($raiz, $pai->id, $pai->codigo, $pai->nivel + 1, false); }
        if ($erros) { throw new TerrenoException(array_merge(['O modelo não cabe no destino escolhido:'], $erros)); }
        return ['modelo' => $m, 'pai' => $pai, 'linhas' => $linhas];
    }

    public function previa(int $empId, int $oid, int $modeloId, int $paiId, array $opcionais): array
    {
        $this->exigir('estruturar');
        $this->empAcesso($empId);
        $this->orc($empId, $oid);
        $p = $this->plano($oid, $modeloId, $paiId, array_map('intval', $opcionais));
        $c = ['CRIAR' => 0, 'REUTILIZAR' => 0, 'OMITIR' => 0];
        foreach ($p['linhas'] as $l) { $c[$l['acao']]++; }
        return ['linhas' => $p['linhas'], 'contagem' => $c, 'destino' => $p['pai']->codigo . ' ' . $p['pai']->nome];
    }

    public function aplicar(int $empId, int $oid, int $modeloId, int $paiId, array $opcionais): array
    {
        $this->exigir('estruturar');
        $this->empAcesso($empId);
        app(OrcIntegridadeService::class)->exigirCentroCusto($empId, 'aplicar modelo de EAP');
        return $this->tx(function () use ($empId, $oid, $modeloId, $paiId, $opcionais) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $opcionais = array_map('intval', $opcionais);
            $p = $this->plano($oid, $modeloId, $paiId, $opcionais);
            $cfg = config('orcamento');
            $lote = (int) $db->table('orc_eap_lotes')->insertGetId(['orc_id' => $oid, 'modelo_id' => $modeloId, 'pai_id' => $paiId, 'selecao' => json_encode($opcionais), 'usuario' => $this->usuario(), 'created_at' => now()]);
            $real = [];                       // id do item do modelo => id real na EAP
            $criados = 0; $reuso = 0;
            $porId = [];
            foreach ($p['linhas'] as $l) { $porId[$l['id']] = $l; }
            foreach ($p['linhas'] as $l) {
                if ($l['acao'] === 'OMITIR') { continue; }
                if ($l['acao'] === 'REUTILIZAR') { $real[$l['id']] = $l['eap_id']; $reuso++; continue; }
                $paiReal = $l['pai_modelo_id'] ? ($real[$l['pai_modelo_id']] ?? null) : $paiId;
                if (!$paiReal) { continue; }
                $tipo = $cfg['natureza_tipo'][$l['natureza']];
                $nivel = (int) $db->table('orc_eap')->where('id', $paiReal)->value('nivel') + 1;
                $id = (int) $db->table('orc_eap')->insertGetId([
                    'orc_id' => $oid, 'pai_id' => $paiReal, 'tipo' => $tipo, 'natureza' => $l['natureza'], 'nivel' => $nivel, 'totalizacao' => $cfg['totalizacao_padrao'][$l['natureza']],
                    'codigo' => $l['codigo'], 'nome' => $l['nome'], 'und' => $tipo === 'SERVICO' ? $l['und'] : null, 'ordem' => (int) $db->table('orc_eap')->where('pai_id', $paiReal)->max('ordem') + 1,
                    'ativo' => 1, 'lote_id' => $lote, 'modelo_item_id' => $l['id'], 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($tipo === 'SERVICO') { $db->table('orc_itens')->insert(['orc_id' => $oid, 'eap_id' => $id, 'fonte' => 'PROPRIA', 'created_at' => now(), 'updated_at' => now()]); }
                $real[$l['id']] = $id; $criados++;
            }
            $db->table('orc_eap_lotes')->where('id', $lote)->update(['criados' => $criados, 'reutilizados' => $reuso]);
            if ($criados) { $this->tocar($oid); }
            else { $db->table('orc_eap_lotes')->where('id', $lote)->delete(); $lote = 0; }
            $this->registrar($empId, 'MODELO DE EAP APLICADO', null, ['modelo' => $p['modelo']->nome, 'destino' => $p['pai']->codigo, 'criados' => $criados, 'reutilizados' => $reuso, 'lote' => $lote], null, null, null, $oid);
            return ['lote' => $lote, 'message' => $criados ? $criados . ' item(ns) criado(s) e ' . $reuso . ' reutilizado(s). Nenhuma quantidade, composição ou preço foi criado.' : 'Nada a criar: a EAP já contém todos os itens selecionados (' . $reuso . ' reutilizado(s)).'];
        });
    }

    public function lotes(int $oid): array
    {
        $db = $this->db();
        $r = $db->table('orc_eap_lotes')->where('orc_id', $oid)->orderByDesc('id')->limit(50)->get();
        foreach ($r as $l) { $l->modelo = $db->table('orc_eap_modelos')->where('id', $l->modelo_id)->value('nome'); $l->itens_atuais = $db->table('orc_eap')->where('lote_id', $l->id)->count(); }
        return $r->all();
    }

    /** Desfaz o lote: exclui os itens que ele criou. Tudo ou nada: se algum tiver filho, quantitativo, preco, cronograma ou vinculo, informa onde. */
    public function desfazer(int $empId, int $oid, int $loteId, ?string $just): int
    {
        $this->exigir('excluir');
        $n = 0;
        $this->tx(function () use ($empId, $oid, $loteId, $just, &$n) {
            $this->empAcesso($empId);
            $o = $this->orc($empId, $oid, true);
            $this->editavel($o);
            $db = $this->db();
            $just = trim((string) $just);
            if (mb_strlen($just) < 10) { throw new TerrenoException('Informe a justificativa (mínimo de 10 caracteres).'); }
            $l = $db->table('orc_eap_lotes')->where('id', $loteId)->where('orc_id', $oid)->first();
            if (!$l) { throw new TerrenoException('Aplicação não encontrada.', 404); }
            if ($l->desfeito_em) { throw new TerrenoException('Esta aplicação já foi desfeita.'); }
            $ids = $db->table('orc_eap')->where('orc_id', $oid)->where('lote_id', $loteId)->pluck('id')->map(function ($x) { return (int) $x; })->all();
            $alheios = $db->table('orc_eap')->where('orc_id', $oid)->whereIn('pai_id', $ids ?: [0])->whereNotIn('id', $ids ?: [0])->get(['codigo', 'nome']);
            $msg = [];
            foreach ($alheios as $a) { $msg[] = $a->codigo . ' ' . $a->nome . ' foi incluído depois sob um item deste lote.'; }
            $msg = array_merge($msg, app(OrcEapService::class)->dependencias($oid, $ids));
            if ($msg) { throw new TerrenoException(array_merge(['Não é possível desfazer a aplicação. Itens do lote em uso:'], $msg, ['Remova ou mova esses vínculos antes, ou inative os itens.'])); }
            $db->table('orc_itens')->whereIn('eap_id', $ids ?: [0])->delete();
            $db->table('orc_eap')->whereIn('id', $ids ?: [0])->delete();
            $db->table('orc_eap_lotes')->where('id', $loteId)->update(['desfeito_em' => now(), 'desfeito_just' => mb_substr($just, 0, 255), 'desfeito_por' => $this->usuario()]);
            $n = count($ids);
            $this->tocar($oid);
            app(OrcPrecoService::class)->recalcular($this->orc($empId, $oid));
            $this->registrar($empId, 'MODELO DE EAP DESFEITO', ['lote' => $loteId, 'criados' => $l->criados], ['itens_removidos' => $n], $just, null, null, $oid);
        });
        return $n;
    }
}
