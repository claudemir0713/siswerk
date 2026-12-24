<?php

namespace App\Services\Suprimentos;

use Illuminate\Support\Facades\DB;

/**
 * Cotacoes e pedidos da obra que NAO nasceram do modulo de suprimentos (plano de compras): mapa de cotacao simples
 * (links enviados aos fornecedores) e pedidos gerados direto pelo cadastro de compras. So leitura, para as abas Cotacoes e Pedidos.
 */
class SupForaDoPlano extends SupBase
{
    /** Dados de uma nota do cadastro antigo (nfc), no mesmo formato do DANFE manual. Só notas ligadas a pedidos desta obra. */
    public function danfeLegadoDados(int $empId, int $nfcId): array
    {
        return $this->danfeLegadoCom($this->db(), $this->empAcesso($empId), $nfcId);
    }

    /** Mesma montagem, com a conexão e o empreendimento já resolvidos (também usada pela autorização de pagamento, que abre por link sem login). */
    public function danfeLegadoCom($db, $e, int $nfcId): array
    {
        $n = $db->table('nfc')->where('Id', $nfcId)->first();
        $peds = $e->ca_cod ? $db->table('pedido')->where('id_centro_custo', $e->ca_cod)->pluck('id')->all() : [];
        if (!$n || !$peds || !$db->table('nfc_itens')->where('id_nfc', $nfcId)->whereIn('pedido_id', $peds)->exists()) {
            throw new \App\Services\Terreno\TerrenoException('Nota não encontrada nesta obra.', 404);
        }
        $forn = $n->id_fornecedor ? $db->table('cli')->where('Cod', $n->id_fornecedor)->first() : null;
        $prod = $db->table('prod')->whereIn('Id', $db->table('nfc_itens')->where('id_nfc', $nfcId)->pluck('id_prod')->all() ?: [0])->pluck('descricao', 'Id')->all();
        $itens = [];
        foreach ($db->table('nfc_itens')->where('id_nfc', $nfcId)->orderBy('Id')->get() as $i) {
            $q = (float) $i->qtd;
            $itens[] = (object) ['descricao' => trim((string) ($prod[$i->id_prod] ?? ('Produto ' . $i->id_prod))), 'unidade' => $i->und, 'quantidade' => $q, 'vlr_unit' => (float) $i->vl_unt, 'valor_total' => (float) $i->vl_total, 'desconto' => (float) ($i->vl_desconto_item ?? 0), 'fora_pedido' => 0];
        }
        $parcelas = [];
        foreach ($db->table('fluxo')->where('id_nfc', $nfcId)->orderBy('DataVenc')->get() as $k => $f) {
            $paga = !empty($f->DataPagto);
            $parcelas[] = (object) ['ordem' => $k + 1, 'vencimento' => $f->DataVenc, 'valor' => abs((float) $f->Valor), 'situacao' => $paga ? 'PAGA' : (substr((string) $f->DataVenc, 0, 10) < date('Y-m-d') ? 'VENCIDA' : 'A PAGAR'),
                'pago_em' => $paga ? $f->DataPagto : null, 'valor_pago' => $paga ? abs((float) $f->ValorPagto) : null];
        }
        $chave = null;
        try { $chave = $db->table('nfc_xml')->where('id_nfc', $nfcId)->value('chave'); } catch (\Throwable $ex) { $chave = null; }
        $desc = (float) ($n->vl_desconto ?? 0); $desp = (float) $n->vl_despesas; $tot = (float) $n->vl_total;
        $nota = (object) ['numero' => (string) $n->nr_nota, 'serie' => $n->nr_serie, 'fornecedor_nome' => $forn ? trim($forn->Razao) : '', 'emissao' => $n->dt_emissao, 'entrada' => $n->dt_chegada,
            'valor_produtos' => round($tot - $desp + $desc, 2), 'frete' => 0, 'outras_despesas' => $desp, 'desconto' => $desc, 'valor_total' => $tot, 'situacao' => 'LANÇADA', 'usuario' => null, 'observacao' => null, 'chave_acesso' => $chave];
        return ['nota' => $nota, 'itens' => $itens, 'parcelas' => $parcelas, 'forn' => $forn, 'emp' => $e, 'legado' => true];
    }

    public function listar(int $empId): array
    {
        $vazio = ['cotacoes' => [], 'pedidos' => [], 'notas' => []];
        $db = $this->db();
        $e = $this->empAcesso($empId);
        if (!$e->ca_cod) {
            return $vazio;
        }
        $sols = $db->table('solicitacao_compras')->where('id_centro_custo', $e->ca_cod)->get(['id', 'nr_solicitacao'])->pluck('nr_solicitacao', 'id')->all();
        if (!$sols) {
            return $vazio;
        }
        $solIds = array_keys($sols);

        // ---- pedidos gerados pelo cadastro de compras (fora de sup_pedidos)
        $naModulo = $db->table('sup_pedidos')->whereNotNull('pedido_id')->pluck('pedido_id')->all();
        $ps = $db->table('pedido')->where('id_centro_custo', $e->ca_cod)->when($naModulo, function ($q) use ($naModulo) { $q->whereNotIn('id', $naModulo); })->orderByDesc('id')->limit(200)->get();
        $forn = $db->table('cli')->whereIn('Cod', $ps->pluck('fornecedor_id')->filter()->unique()->all() ?: [0])->pluck('Razao', 'Cod')->all();
        $recebido = $db->table('pedido_items')->whereIn('pedido_id', $ps->pluck('id')->all() ?: [0])->selectRaw('pedido_id as pid, SUM(quantidade) as q, SUM(quantidade_recebida) as r')->groupBy('pedido_id')->get()->keyBy('pid');
        $pedidos = [];
        foreach ($ps as $p) {
            $pedidos[] = [
                'id' => (int) $p->id, 'numero' => $p->nr_pedido, 'fornecedor' => $forn[$p->fornecedor_id] ?? '', 'data' => $p->data_pedido,
                'solicitacao' => $sols[$p->solicitacao_compra_id] ?? '', 'solicitacao_id' => (int) $p->solicitacao_compra_id,
                'total' => (float) $p->total, 'frete' => (float) $p->frete, 'status' => $p->status,
                'qtd_pedida' => round((float) ($recebido[$p->id]->q ?? 0), 3), 'qtd_recebida' => round((float) ($recebido[$p->id]->r ?? 0), 3),
                'url' => route('solicitacaoCompra.analise', ['id' => $p->solicitacao_compra_id], false),
            ];
        }

        // ---- notas fiscais lancadas contra esses pedidos (recebimento pelo cadastro de compras)
        $notas = [];
        $vinc = $db->table('nfc_itens')->whereIn('pedido_id', $ps->pluck('id')->all() ?: [0])->whereNotNull('id_nfc')->select('id_nfc', 'pedido_id')->get();
        $pedPorNfc = [];
        foreach ($vinc as $v) {
            $pedPorNfc[(int) $v->id_nfc][(int) $v->pedido_id] = true;
        }
        if ($pedPorNfc) {
            $numPed = $ps->pluck('nr_pedido', 'id')->all();
            $parc = $db->table('fluxo')->whereIn('id_nfc', array_keys($pedPorNfc))->selectRaw('id_nfc as nid, COUNT(*) as n, SUM(ABS(Valor)) as v')->groupBy('id_nfc')->get()->keyBy('nid');
            foreach ($db->table('nfc')->whereIn('Id', array_keys($pedPorNfc))->orderByDesc('Id')->get() as $n) {
                $pids = array_keys($pedPorNfc[(int) $n->Id]);
                $notas[] = [
                    'id' => (int) $n->Id, 'numero' => $n->nr_nota, 'serie' => $n->nr_serie, 'emissao' => $n->dt_emissao, 'entrada' => $n->dt_chegada,
                    'fornecedor' => $forn[$n->id_fornecedor] ?? '', 'total' => (float) $n->vl_total, 'frete' => (float) $n->vl_despesas,
                    'parcelas' => (int) ($parc[$n->Id]->n ?? 0), 'valor_parcelas' => round((float) ($parc[$n->Id]->v ?? 0), 2),
                    'pedidos' => implode(', ', array_map(function ($i) use ($numPed) { return $numPed[$i] ?? $i; }, $pids)),
                    'url' => route('solicitacaoCompra.analise', ['id' => $ps->firstWhere('id', $pids[0])->solicitacao_compra_id ?? 0], false),
                ];
            }
        }

        $aut = $notas && SupAutorizacao::disponivel($db) ? SupAutorizacao::statusDasNotas($db, array_map(function ($n) { return SupAutorizacao::LEGADO + $n['id']; }, $notas)) : [];
        foreach ($notas as &$nt) { $nt['autorizacao'] = $aut[SupAutorizacao::LEGADO + $nt['id']] ?? null; }
        unset($nt);

        // ---- cotacoes feitas pelo mapa simples: um grupo por conjunto de solicitacoes (links enviados aos fornecedores)
        $cotacoes = [];
        try {
            $links = $db->table('solicitacao_cotacao_links')->orderBy('id')->get();
        } catch (\Throwable $ex) {
            $links = collect();
        }
        $grupos = [];
        foreach ($links as $l) {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) $l->solicitacao_ids))));
            if (!$ids || array_diff($ids, $solIds)) {
                continue; // outra obra
            }
            $grupos[implode(',', $ids)][] = $l;
        }
        foreach ($grupos as $chave => $ls) {
            $ids = array_map('intval', explode(',', $chave));
            $nrs = array_map(function ($i) use ($sols) { return $sols[$i] ?? $i; }, $ids);
            $fs = [];
            foreach ($ls as $l) {
                $recusou = strpos((string) $l->obs, '[NAO COTA]') === 0;
                $fs[$l->fornecedor_id] = ['nome' => $l->fornecedor_nome, 'respondeu' => (bool) $l->respondido_em && !$recusou, 'recusou' => $recusou];
            }
            $resp = count(array_filter($fs, function ($f) { return $f['respondeu']; }));
            $recus = count(array_filter($fs, function ($f) { return $f['recusou']; }));
            $abertas = $db->table('solicitacao_compras')->whereIn('id', $ids)->whereNotIn('status', ['PEDIDO GERADO', 'CANCELADO'])->count();
            $cotacoes[] = [
                'solicitacoes' => implode(', ', $nrs), 'itens' => (int) $db->table('solicitacao_compra_items')->whereIn('solicitacao_compra_id', $ids)->count(),
                'fornecedores' => count($fs), 'responderam' => $resp, 'recusaram' => $recus, 'ultima' => max(array_map(function ($l) { return (string) $l->updated_at; }, $ls)),
                'situacao' => $abertas ? 'EM ABERTO' : 'ENCERRADA', 'nomes' => array_values(array_map(function ($f) { return $f['nome']; }, $fs)),
                'url' => $abertas ? route('solicitacaoCompra.cotacao', ['id' => $ids[0]], false) . '?ids=' . implode(',', $ids) : null,
            ];
        }
        usort($cotacoes, function ($a, $b) { return strcmp($b['ultima'], $a['ultima']); });
        return ['cotacoes' => $cotacoes, 'pedidos' => $pedidos, 'notas' => $notas];
    }
}
