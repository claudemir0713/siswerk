<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;

/**
 * Plano de compras do empreendimento: FOTOGRAFIA (snapshot) imutável do plano de compras do Orçamento Executivo APROVADO
 * (orc_compras, somente leitura). Cada geração é uma versão nova; a anterior fica SUPERADA e nunca é alterada. O saldo de cada
 * item é calculado pela chave do item (tipo, produto, descrição, unidade e mês), somando as solicitações ATIVAS de todas as
 * versões, para que trocar de versão não "devolva" o que já foi solicitado. Só entram linhas com quantidade líquida a comprar.
 */
class SupPlanoService extends SupBase
{
    public static function chave($tipo, $prod, string $desc, string $und, string $mes): string
    {
        return sha1($tipo . '|' . (int) $prod . '|' . mb_strtolower($desc) . '|' . $und . '|' . $mes);
    }

    /** Orçamento de referência: o APROVADO de maior versão (o que está em vigor). */
    public function orcamentoReferencia(int $empId)
    {
        return $this->db()->table('orc_orcamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->orderByDesc('versao')->first();
    }

    /** Pendências para gerar o plano a partir do orçamento. */
    public function pendencias(int $empId, $o): array
    {
        $p = [];
        if (!$o) { return ['Não há orçamento aprovado para este empreendimento.']; }
        if (!$o->compras_geradas_em) { $p[] = 'O orçamento aprovado não tem plano de compras gerado.'; return $p; }
        if ($o->dados_em && $o->compras_geradas_em < $o->dados_em) { $p[] = 'O plano de compras do orçamento está desatualizado em relação às alterações dos dados.'; }
        if (!(int) $this->db()->table('orc_compras')->where('orc_id', $o->id)->count()) { $p[] = 'O plano de compras do orçamento está vazio.'; }
        return $p;
    }

    public function gerar(int $empId, string $motivo = ''): int
    {
        $this->exigir('planejar_compras');
        return $this->tx(function () use ($empId, $motivo) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            $o = $this->orcamentoReferencia($empId);
            if ($pend = $this->pendencias($empId, $o)) { throw new TerrenoException($pend); }
            $linhas = $db->table('orc_compras')->where('orc_id', $o->id)->orderBy('mes')->orderBy('tipo')->orderBy('descricao')->orderBy('id')->get();
            $itens = []; $ign = 0; $total = 0.0;
            foreach ($linhas as $l) {
                if ((float) $l->qtd_liquida <= 0.00005) { $ign++; continue; }
                $itens[] = ['orc_compra_id' => (int) $l->id, 'chave' => self::chave($l->tipo, $l->prod_id, $l->descricao, $l->unidade, $l->mes), 'tipo' => $l->tipo, 'prod_id' => $l->prod_id ?: null, 'descricao' => $l->descricao, 'unidade' => $l->unidade, 'mes' => $l->mes, 'qtd_orcada' => round((float) $l->qtd_liquida, 4), 'valor_estimado' => round((float) $l->valor_estimado, 2), 'sem_produto' => (int) $l->sem_produto];
                $total += (float) $l->valor_estimado;
            }
            if (!$itens) { throw new TerrenoException('O plano de compras do orçamento não tem quantidade líquida a comprar.'); }
            $hash = hash('sha256', json_encode([$o->id, array_map(function ($x) { return [$x['chave'], $x['qtd_orcada'], $x['valor_estimado']]; }, $itens)]));
            $atual = $db->table('sup_planos')->where('emp_id', $empId)->where('situacao', 'VIGENTE')->lockForUpdate()->first();
            if ($atual && $atual->hash_conteudo === $hash) { throw new TerrenoException('O plano vigente (V' . $atual->versao . ') já reflete o orçamento aprovado V' . $o->versao . ': não há o que atualizar.'); }
            $versao = (int) $db->table('sup_planos')->where('emp_id', $empId)->max('versao') + 1;
            if ($atual) { $db->table('sup_planos')->where('id', $atual->id)->update(['situacao' => 'SUPERADO', 'updated_at' => now()]); }
            $pid = (int) $db->table('sup_planos')->insertGetId(['emp_id' => $empId, 'versao' => $versao, 'orc_id' => $o->id, 'orc_versao' => $o->versao, 'situacao' => 'VIGENTE', 'hash_conteudo' => $hash, 'itens_qtd' => count($itens), 'itens_ignorados' => $ign, 'total_estimado' => round($total, 2), 'motivo' => $this->txt($motivo, 1000), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            foreach (array_chunk($itens, 200) as $lote) { $db->table('sup_plano_itens')->insert(array_map(function ($x) use ($pid) { return $x + ['plano_id' => $pid]; }, $lote)); }
            $this->registrar($empId, 'PLANO DE COMPRAS GERADO', $atual ? ['plano_vigente' => (int) $atual->versao] : null, ['versao' => $versao, 'orcamento' => (int) $o->versao, 'itens' => count($itens), 'ignorados' => $ign, 'total' => round($total, 2), 'hash' => $hash], $motivo ?: null, null, null, 'PLANO', $pid);
            return $pid;
        });
    }

    /** Plano sem orçamento: nasce vazio e os itens são digitados. Só quando não há plano vigente nem orçamento pronto. */
    public function gerarSemOrcamento(int $empId, string $motivo = ''): int
    {
        $this->exigir('planejar_compras');
        return $this->tx(function () use ($empId, $motivo) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            $db = $this->db();
            if (!$this->pendencias($empId, $this->orcamentoReferencia($empId))) { throw new TerrenoException('Há orçamento aprovado pronto: gere o plano a partir dele.'); }
            if ($db->table('sup_planos')->where('emp_id', $empId)->where('situacao', 'VIGENTE')->lockForUpdate()->first()) { throw new TerrenoException('Já existe um plano vigente para este empreendimento.'); }
            $versao = (int) $db->table('sup_planos')->where('emp_id', $empId)->max('versao') + 1;
            $pid = (int) $db->table('sup_planos')->insertGetId(['emp_id' => $empId, 'versao' => $versao, 'orc_id' => null, 'orc_versao' => null, 'situacao' => 'VIGENTE', 'hash_conteudo' => hash('sha256', json_encode([null, []])), 'itens_qtd' => 0, 'itens_ignorados' => 0, 'total_estimado' => 0, 'motivo' => $this->txt($motivo, 1000), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'PLANO DE COMPRAS SEM ORÇAMENTO CRIADO', null, ['versao' => $versao], $motivo ?: null, null, null, 'PLANO', $pid);
            return $pid;
        });
    }

    public function itemIncluir(int $empId, array $in): int
    {
        $this->exigir('planejar_compras');
        return $this->tx(function () use ($empId, $in) {
            $this->exigirOperavel($this->empAcesso($empId, true));
            $db = $this->db();
            $plano = $this->planoManual($empId);
            $tipo = (string) ($in['tipo'] ?? '');
            if (!isset(config('suprimentos.tipos_item')[$tipo])) { throw new TerrenoException('Informe o tipo do item.'); }
            $prod = null;
            if ($tipo === 'MATERIAL') {
                $prod = $db->table('prod')->where('Id', (int) ($in['prod_id'] ?? 0))->first();
                if (!$prod) { throw new TerrenoException('Material exige um produto do cadastro: busque e selecione o produto.'); }
            }
            $desc = $this->txt($in['descricao'] ?? '', 200) ?: ($prod ? $this->txt($prod->descricao, 200) : null);
            $und = $this->txt($in['unidade'] ?? '', 10) ?: ($prod ? $this->txt($prod->und, 10) : null);
            $mes = (string) ($in['mes'] ?? '');
            $qtd = round($this->num($in['quantidade'] ?? 0), 4);
            $valor = round($this->num($in['valor_estimado'] ?? 0), 2);
            $erros = [];
            if (!$desc) { $erros[] = 'Informe a descrição.'; }
            if (!$und) { $erros[] = 'Informe a unidade.'; }
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) { $erros[] = 'Informe o mês da necessidade.'; }
            if ($qtd <= 0) { $erros[] = 'Informe a quantidade.'; }
            if ($valor < 0) { $erros[] = 'O valor estimado não pode ser negativo.'; }
            if ($erros) { throw new TerrenoException($erros); }
            $chave = self::chave($tipo, $prod ? $prod->Id : 0, $desc, $und, $mes);
            if ($db->table('sup_plano_itens')->where('plano_id', $plano->id)->where('chave', $chave)->exists()) { throw new TerrenoException('Este item já está no plano para o mesmo mês.'); }
            $id = (int) $db->table('sup_plano_itens')->insertGetId(['plano_id' => $plano->id, 'orc_compra_id' => null, 'chave' => $chave, 'tipo' => $tipo, 'prod_id' => $prod ? (int) $prod->Id : null, 'descricao' => $desc, 'unidade' => $und, 'mes' => $mes, 'qtd_orcada' => $qtd, 'valor_estimado' => $valor, 'sem_produto' => 0]);
            $this->recalcular((int) $plano->id);
            $this->registrar($empId, 'ITEM INCLUÍDO NO PLANO', null, ['item' => $desc, 'quantidade' => $qtd, 'valor' => $valor, 'mes' => $mes], null, null, null, 'PLANO', (int) $plano->id);
            return $id;
        });
    }

    public function itemExcluir(int $empId, int $itemId): void
    {
        $this->exigir('planejar_compras');
        $this->tx(function () use ($empId, $itemId) {
            $this->exigirOperavel($this->empAcesso($empId, true));
            $db = $this->db();
            $plano = $this->planoManual($empId);
            $i = $db->table('sup_plano_itens')->where('id', $itemId)->where('plano_id', $plano->id)->first();
            if (!$i) { throw new TerrenoException('Item não encontrado no plano.', 404); }
            foreach (['sup_solicitacao_itens', 'sup_cotacao_itens', 'sup_contrato_itens'] as $t) {
                if ($db->getSchemaBuilder()->hasTable($t) && $db->table($t)->where('plano_item_id', $itemId)->exists()) { throw new TerrenoException('Este item já foi usado em solicitação, cotação ou contrato e não pode ser excluído.'); }
            }
            $db->table('sup_plano_itens')->where('id', $itemId)->delete();
            $this->recalcular((int) $plano->id);
            $this->registrar($empId, 'ITEM EXCLUÍDO DO PLANO', ['item' => $i->descricao, 'quantidade' => (float) $i->qtd_orcada, 'mes' => $i->mes], null, null, null, null, 'PLANO', (int) $plano->id);
        });
    }

    public function buscarProdutos(string $q): array
    {
        $this->exigir('planejar_compras');
        $q = trim($q);
        if (mb_strlen($q) < 2) { return []; }
        return $this->db()->table('prod')->where(function ($w) use ($q) { $w->where('descricao', 'like', '%' . addcslashes($q, '%_\\') . '%')->orWhere('Id', ctype_digit($q) ? (int) $q : -1); })->orderBy('descricao')->limit(20)->get(['Id', 'descricao', 'und'])->all();
    }

    private function planoManual(int $empId)
    {
        $p = $this->db()->table('sup_planos')->where('emp_id', $empId)->where('situacao', 'VIGENTE')->lockForUpdate()->first();
        if (!$p || $p->orc_id) { throw new TerrenoException('Só o plano vigente sem orçamento aceita itens digitados.'); }
        return $p;
    }

    /** Mesmo formato de hash conferido pela auditoria (SupAuditoriaService). */
    private function recalcular(int $planoId): void
    {
        $itens = $this->db()->table('sup_plano_itens')->where('plano_id', $planoId)->orderBy('id')->get(['chave', 'qtd_orcada', 'valor_estimado']);
        $conteudo = $itens->map(function ($x) { return [$x->chave, round((float) $x->qtd_orcada, 4), round((float) $x->valor_estimado, 2)]; })->all();
        $this->db()->table('sup_planos')->where('id', $planoId)->update(['hash_conteudo' => hash('sha256', json_encode([null, $conteudo])), 'itens_qtd' => $itens->count(), 'total_estimado' => round((float) $itens->sum('valor_estimado'), 2), 'updated_at' => now()]);
    }

    /** Planos do empreendimento com itens, solicitado e saldo por chave (todas as versões). */
    public function listar(int $empId): array
    {
        $db = $this->db();
        $ps = $db->table('sup_planos')->where('emp_id', $empId)->orderByDesc('versao')->limit(20)->get();
        if ($ps->isEmpty()) { return []; }
        $sol = $this->solicitadoPorChave($empId);
        $itens = $db->table('sup_plano_itens')->whereIn('plano_id', $ps->pluck('id')->all())->orderBy('mes')->orderBy('tipo')->orderBy('descricao')->get()->groupBy('plano_id');
        foreach ($ps as $p) {
            $l = ($itens[$p->id] ?? collect())->map(function ($i) use ($sol) {
                $s = (float) ($sol[$i->chave] ?? 0);
                $i->solicitado = round($s, 4); $i->saldo = round((float) $i->qtd_orcada - $s, 4);
                return $i;
            })->values();
            $p->itens = $l->all();
            $p->solicitado_valor = round($l->sum(function ($i) { return (float) $i->qtd_orcada > 0 ? (float) $i->valor_estimado * min(1, $i->solicitado / (float) $i->qtd_orcada) : 0; }), 2);
        }
        return $ps->all();
    }

    /** Quantidade já solicitada (solicitações ATIVAS) por chave de item. */
    public function solicitadoPorChave(int $empId): array
    {
        return $this->db()->table('sup_solicitacao_itens as i')->join('sup_solicitacoes as s', 's.id', '=', 'i.sup_solicitacao_id')->where('s.emp_id', $empId)->where('s.situacao', 'ATIVA')
            ->selectRaw('i.chave, SUM(i.quantidade) as q')->groupBy('i.chave')->pluck('q', 'i.chave')->all();
    }
}
