<?php

namespace App\Services\Suprimentos;

use App\Services\Financeiro\FinPagarService;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;

/**
 * Financeiro dos contratos. A parcela do cronograma só vira título a pagar quando é LIBERADA: o liberador registra a condição
 * cumprida (marco físico, medição, termo) e precisa de alçada "PAGAMENTO" para o valor; quem preparou o contrato não libera
 * (administrador é exceção). O título vai ao `fluxo` legado como DÉBITO (valor negativo, como em Projetos), já LÍQUIDO da retenção,
 * com chave única SC{contrato}-{ordem} (idempotente: liberar duas vezes não duplica nada). A retenção de cada parcela entra no livro
 * sup_retencoes e só sai por LIBERAÇÃO de retenção (alçada própria, contrato encerrado ou todas as parcelas liberadas), que gera outro
 * título. A sincronização traz para a parcela o pagamento feito no financeiro (fluxo.DataPagto), sem alterar o fluxo.
 * Pedidos: leitura do que foi recebido e do que as notas vinculadas geraram no financeiro.
 */
class SupFinanceiroService extends SupBase
{
    private function cents($v): int { return (int) round(((float) $v) * 100); }
    private function reais($c): float { return round($c / 100, 2); }
    private function money($v): string { return 'R$ ' . number_format((float) $v, 2, ',', '.'); }

    private function contrato(int $empId, int $cid)
    {
        $c = $this->db()->table('sup_contratos')->where('id', $cid)->where('emp_id', $empId)->lockForUpdate()->first();
        if (!$c) { throw new TerrenoException('Contrato não encontrado.', 404); }
        return $c;
    }

    private function titulo($e, $c, array $d, callable $desfazer, string $origem, string $chave): int
    {
        $db = $this->db();
        CentroCustoGuarda::exigir($db, $e, 'SupFinanceiroService::titulo');
        if (!$c->conta_id || !$db->table('conta')->where('Cod', $c->conta_id)->exists()) { throw new TerrenoException('A conta do contrato não existe no plano de contas.'); }
        return FluxoPonte::de($db)->lancar($origem, $chave, ['NF' => (int) $c->id, 'Dpl' => mb_substr($d['dpl'], 0, 13), 'Fornecedor' => (int) $c->fornecedor_cli, 'Desp' => (int) $c->conta_id, 'Valor' => -$d['valor'], 'DataCom' => date('Y-m-d'), 'DataVenc' => $d['venc'], 'DataVencBaixa' => $d['venc'], 'ValorVenc' => -$d['valor'],
            'CodCa' => (int) $e->ca_cod, 'Obs' => mb_substr($d['obs'], 0, 199), 'Lanc' => 'CONTA', 'Tipo' => 'DÉBITO', 'Doc' => 'Em Aberto', 'CodSerie' => 1], $desfazer, (int) $c->emp_id);
    }

    // ------------------------------------------------------------------ liberação de parcela

    public function liberarParcela(int $empId, int $cid, int $ordem, array $in): array
    {
        $this->exigir('liberar_pagamento');
        return $this->tx(function ($desfazer) use ($empId, $cid, $ordem, $in) {
            $e = $this->empAcesso($empId); $this->exigirOperavel($e); $db = $this->db(); $uid = (int) auth()->id(); $adm = in_array($uid, config('suprimentos.administradores', []), true);
            $c = $this->contrato($empId, $cid);
            if (config('suprimentos.bloquear_pagamento_irregular')) { app(SupFornecedorService::class)->exigirApto($empId, (int) $c->fornecedor_cli, 'liberação de pagamento', $in['justificativa_irregular'] ?? null); }
            if ($c->situacao !== 'ATIVO') { throw new TerrenoException('Só parcela de contrato ativo é liberada (o contrato está ' . mb_strtolower(config('suprimentos.situacoes_contrato')[$c->situacao] ?? $c->situacao) . ').'); }
            if (config('suprimentos.segregacao_aprovacao') && (int) $c->criado_por_id === $uid && !$adm) { throw new TerrenoException('Quem preparou o contrato não pode liberar seus pagamentos (segregação de funções).'); }
            $p = $db->table('sup_contrato_parcelas')->where('contrato_id', $cid)->where('ordem', $ordem)->lockForUpdate()->first();
            if (!$p) { throw new TerrenoException('Parcela não encontrada.', 404); }
            if ($p->situacao !== 'PREVISTA' || $p->fluxo_n) { throw new TerrenoException('A parcela ' . $ordem . ' já foi liberada' . ($p->fluxo_n ? ' (título ' . $p->fluxo_n . ' no financeiro)' : '') . ': nada foi duplicado.'); }
            $ant = $db->table('sup_contrato_parcelas')->where('contrato_id', $cid)->whereNull('aditivo_id')->where('ordem', '<', $ordem)->where('situacao', 'PREVISTA')->count();
            if (!$p->aditivo_id && $ant) { throw new TerrenoException('Libere as parcelas anteriores antes (' . $ant . ' pendente(s) antes da parcela ' . $ordem . ').'); }
            $cond = trim((string) ($in['condicao_cumprida'] ?? ''));
            if (mb_strlen($cond) < 10) { throw new TerrenoException('Registre a condição cumprida que libera o pagamento (mínimo de 10 caracteres).'); }
            $venc = (string) ($in['vencimento'] ?? $p->vencimento);
            if (!$this->dataValida($venc)) { throw new TerrenoException('Informe o vencimento do pagamento.'); }
            if (!app(SupAlcadaService::class)->podeAprovar($empId, 'PAGAMENTO', (float) $p->valor, $uid)) { throw new TerrenoException('Você não tem alçada "Liberação de pagamento" para ' . $this->money($p->valor) . '.'); }
            $ret = (int) round($this->cents($p->valor) * (float) $c->retencao_pct / 100); $liq = $this->cents($p->valor) - $ret;
            if ($liq <= 0) { throw new TerrenoException('O valor líquido da parcela ficaria zerado.'); }
            $chave = 'SC' . $cid . '-' . $ordem;
            if ($db->table('sup_contrato_parcelas')->where('chave', $chave)->exists()) { throw new TerrenoException('Título ' . $chave . ' já existe: liberação duplicada bloqueada.'); }
            $fid = $this->titulo($e, $c, ['dpl' => 'SC' . $cid . '/' . $ordem, 'valor' => $this->reais($liq), 'venc' => $venc, 'obs' => $c->numero . ' - ' . $p->descricao . ($ret ? ' (líquido de retenção ' . number_format((float) $c->retencao_pct, 2, ',', '.') . '%)' : '')], $desfazer, 'SUP_PARCELA', $chave);
            $db->table('sup_contrato_parcelas')->where('contrato_id', $cid)->where('ordem', $ordem)->update(['chave' => $chave, 'situacao' => 'LIBERADA', 'liberada_em' => now(), 'liberada_por' => $this->usuario(), 'condicao_cumprida' => $cond, 'retencao_valor' => $this->reais($ret), 'valor_liquido' => $this->reais($liq), 'fluxo_n' => $fid, 'vencimento' => $venc]);
            // Contas a Pagar: espelha a parcela liberada na mesma transação (falha do espelho desfaz a liberação, inclusive o título do fluxo)
            app(FinPagarService::class)->espelharEmTransacao($e, ['origem_tipo' => 'SUP_CONTRATO', 'origem_id' => $cid, 'fornecedor_cli' => (int) $c->fornecedor_cli, 'descricao' => 'Contrato ' . $c->numero],
                ['origem_tipo' => 'SUP_PARCELA', 'origem_chave' => $chave, 'ordem' => $ordem, 'tipo' => 'PARCELA', 'descricao' => $p->descricao, 'vencimento' => $venc, 'valor_original' => $this->reais($liq), 'valor_bruto' => $p->valor,
                    'retencao' => $this->reais($ret), 'fluxo_n' => $fid, 'fornecedor_cli' => (int) $c->fornecedor_cli, 'conta_id' => (int) $c->conta_id], 'SupFinanceiroService::liberarParcela');
            if ($ret > 0) { $db->table('sup_retencoes')->insert(['chave' => 'RT' . $cid . '-' . $ordem, 'emp_id' => $empId, 'contrato_id' => $cid, 'tipo' => 'RETENCAO', 'parcela_ordem' => $ordem, 'valor' => $this->reais($ret), 'motivo' => 'Retenção de ' . number_format((float) $c->retencao_pct, 2, ',', '.') . '% da parcela ' . $ordem, 'usuario_id' => $uid, 'usuario' => $this->usuario()]); }
            $this->registrar($empId, 'CONTRATO: PARCELA LIBERADA E TÍTULO LANÇADO', ['situacao' => 'PREVISTA'], ['contrato' => $c->numero, 'parcela' => $ordem, 'valor' => (float) $p->valor, 'retencao' => $this->reais($ret), 'liquido' => $this->reais($liq), 'fluxo' => $fid, 'vencimento' => $venc], $cond, null, null, 'CONTRATO', $cid);
            return ['message' => 'Parcela ' . $ordem . ' liberada: título de ' . $this->money($this->reais($liq)) . ' lançado no financeiro' . ($ret ? ' (retenção de ' . $this->money($this->reais($ret)) . ' guardada)' : '') . '.', 'fluxo_n' => $fid];
        });
    }

    // ------------------------------------------------------------------ retenção

    public function saldoRetencao(int $cid): array
    {
        $db = $this->db();
        $r = (float) $db->table('sup_retencoes')->where('contrato_id', $cid)->where('tipo', 'RETENCAO')->sum('valor'); $l = (float) $db->table('sup_retencoes')->where('contrato_id', $cid)->where('tipo', 'LIBERACAO')->sum('valor');
        return ['retido' => round($r, 2), 'liberado' => round($l, 2), 'saldo' => round($r - $l, 2)];
    }

    public function liberarRetencao(int $empId, int $cid, array $in): array
    {
        $this->exigir('liberar_retencao');
        return $this->tx(function ($desfazer) use ($empId, $cid, $in) {
            $e = $this->empAcesso($empId); $this->exigirOperavel($e); $db = $this->db(); $uid = (int) auth()->id(); $adm = in_array($uid, config('suprimentos.administradores', []), true);
            $c = $this->contrato($empId, $cid);
            if (config('suprimentos.segregacao_aprovacao') && (int) $c->criado_por_id === $uid && !$adm) { throw new TerrenoException('Quem preparou o contrato não pode liberar a retenção (segregação de funções).'); }
            $abertas = (int) $db->table('sup_contrato_parcelas')->where('contrato_id', $cid)->where('situacao', 'PREVISTA')->count();
            if ($c->situacao !== 'ENCERRADO' && !($c->situacao === 'ATIVO' && $abertas === 0)) { throw new TerrenoException('A retenção só é liberada com o contrato encerrado ou com todas as parcelas já liberadas.'); }
            $s = $this->saldoRetencao($cid); $v = round($this->num($in['valor'] ?? $s['saldo']), 2);
            if ($v <= 0) { throw new TerrenoException('Informe o valor da liberação.'); }
            if ($v - $s['saldo'] > 0.004) { throw new TerrenoException('O valor excede o saldo retido (' . $this->money($s['saldo']) . ').'); }
            $venc = (string) ($in['vencimento'] ?? ''); if (!$this->dataValida($venc)) { throw new TerrenoException('Informe o vencimento do pagamento da retenção.'); }
            $mot = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($mot) < 10) { throw new TerrenoException('Registre o motivo/condição da liberação (ex.: termo de recebimento definitivo; mínimo de 10 caracteres).'); }
            if (!app(SupAlcadaService::class)->podeAprovar($empId, 'LIBERACAO_RETENCAO', $v, $uid)) { throw new TerrenoException('Você não tem alçada "Liberação de retenção" para ' . $this->money($v) . '.'); }
            $n = (int) $db->table('sup_retencoes')->where('contrato_id', $cid)->where('tipo', 'LIBERACAO')->count() + 1; $chave = 'RL' . $cid . '-' . $n;
            if ($db->table('sup_retencoes')->where('chave', $chave)->exists()) { throw new TerrenoException('Liberação ' . $chave . ' já existe.'); }
            $fid = $this->titulo($e, $c, ['dpl' => 'RL' . $cid . '/' . $n, 'valor' => $v, 'venc' => $venc, 'obs' => $c->numero . ' - liberação de retenção contratual'], $desfazer, 'SUP_RETENCAO', $chave);
            // Contas a Pagar: espelha a retenção liberada na mesma transação
            app(FinPagarService::class)->espelharEmTransacao($e, ['origem_tipo' => 'SUP_CONTRATO', 'origem_id' => $cid, 'fornecedor_cli' => (int) $c->fornecedor_cli, 'descricao' => 'Contrato ' . $c->numero],
                ['origem_tipo' => 'SUP_RETENCAO', 'origem_chave' => $chave, 'ordem' => 0, 'tipo' => 'RETENCAO', 'descricao' => 'Liberação de retenção', 'vencimento' => $venc, 'valor_original' => $v, 'fluxo_n' => $fid,
                    'fornecedor_cli' => (int) $c->fornecedor_cli, 'conta_id' => (int) $c->conta_id], 'SupFinanceiroService::liberarRetencao');
            $db->table('sup_retencoes')->insert(['chave' => $chave, 'emp_id' => $empId, 'contrato_id' => $cid, 'tipo' => 'LIBERACAO', 'valor' => $v, 'vencimento' => $venc, 'fluxo_n' => $fid, 'motivo' => $mot, 'usuario_id' => $uid, 'usuario' => $this->usuario()]);
            $this->registrar($empId, 'CONTRATO: RETENÇÃO LIBERADA E TÍTULO LANÇADO', ['saldo' => $s['saldo']], ['contrato' => $c->numero, 'valor' => $v, 'fluxo' => $fid, 'vencimento' => $venc], $mot, null, null, 'CONTRATO', $cid);
            return ['message' => 'Retenção liberada: título de ' . $this->money($v) . ' lançado no financeiro (saldo retido ' . $this->money($s['saldo'] - $v) . ').', 'fluxo_n' => $fid];
        });
    }

    // ------------------------------------------------------------------ sincronização com o financeiro

    public function sincronizar(int $empId): array
    {
        $this->exigir('sincronizar_financeiro');
        return $this->tx(function () use ($empId) {
            $this->empAcesso($empId); $db = $this->db();
            $ps = $db->table('sup_contrato_parcelas as p')->join('sup_contratos as c', 'c.id', '=', 'p.contrato_id')->where('c.emp_id', $empId)->where('p.situacao', 'LIBERADA')->whereNotNull('p.fluxo_n')->lockForUpdate()->get(['p.contrato_id', 'p.ordem', 'p.fluxo_n', 'p.valor_liquido']);
            $n = 0; $tot = 0.0;
            if ($ps->isNotEmpty()) {
                $fl = FluxoPonte::de($db)->baixados($ps->pluck('fluxo_n')->all(), ['N', 'ValorPagto', 'DataPagto']);
                foreach ($ps as $p) {
                    $f = $fl[$p->fluxo_n] ?? null; if (!$f) { continue; }
                    $v = abs((float) $f->ValorPagto) > 0 ? abs((float) $f->ValorPagto) : (float) $p->valor_liquido;
                    $db->table('sup_contrato_parcelas')->where('contrato_id', $p->contrato_id)->where('ordem', $p->ordem)->update(['situacao' => 'PAGA', 'pago_em' => $f->DataPagto, 'valor_pago' => round($v, 2)]);
                    $n++; $tot += $v;
                }
            }
            if ($n) { $this->registrar($empId, 'FINANCEIRO: PAGAMENTOS SINCRONIZADOS', null, ['parcelas' => $n, 'valor' => round($tot, 2)], null, null, null, 'FINANCEIRO', null, 'FLUXO:financeiro'); }
            return ['baixados' => $n, 'valor' => round($tot, 2), 'message' => $n ? $n . ' parcela(s) paga(s) conforme o financeiro (' . $this->money($tot) . ').' : 'Nenhum pagamento novo no financeiro.'];
        });
    }

    // ------------------------------------------------------------------ consulta

    public function painel(int $empId): array
    {
        $db = $this->db();
        $cs = $db->table('sup_contratos')->where('emp_id', $empId)->whereIn('situacao', ['ATIVO', 'ENCERRADO'])->orderBy('id')->get(['id', 'numero', 'fornecedor_nome', 'situacao', 'valor', 'retencao_pct']);
        $pa = $db->table('sup_contrato_parcelas')->whereIn('contrato_id', $cs->pluck('id')->all() ?: [0])->orderBy('ordem')->get()->groupBy('contrato_id');
        $out = []; $mes = []; $t = ['contratado' => 0.0, 'liberado' => 0.0, 'pago' => 0.0, 'a_pagar' => 0.0, 'previsto' => 0.0, 'retido' => 0.0];
        foreach ($cs as $c) {
            $ps = ($pa[$c->id] ?? collect())->values(); $r = $this->saldoRetencao((int) $c->id);
            $lib = (float) $ps->whereIn('situacao', ['LIBERADA', 'PAGA'])->sum('valor'); $pago = (float) $ps->where('situacao', 'PAGA')->sum('valor_pago'); $apagar = (float) $ps->where('situacao', 'LIBERADA')->sum('valor_liquido'); $prev = (float) $ps->where('situacao', 'PREVISTA')->sum('valor');
            $out[] = ['id' => (int) $c->id, 'numero' => $c->numero, 'fornecedor' => $c->fornecedor_nome, 'situacao' => $c->situacao, 'valor' => (float) $c->valor, 'liberado' => round($lib, 2), 'pago' => round($pago, 2), 'a_pagar' => round($apagar, 2), 'previsto' => round($prev, 2), 'retencao' => $r, 'parcelas' => $ps->all()];
            $t['contratado'] += (float) $c->valor; $t['liberado'] += $lib; $t['pago'] += $pago; $t['a_pagar'] += $apagar; $t['previsto'] += $prev; $t['retido'] += $r['saldo'];
            foreach ($ps as $p) { $k = substr((string) $p->vencimento, 0, 7); $mes[$k] = $mes[$k] ?? ['mes' => $k, 'previsto' => 0.0, 'a_pagar' => 0.0, 'pago' => 0.0]; if ($p->situacao === 'PREVISTA') { $mes[$k]['previsto'] += (float) $p->valor; } elseif ($p->situacao === 'LIBERADA') { $mes[$k]['a_pagar'] += (float) $p->valor_liquido; } else { $mes[$k]['pago'] += (float) $p->valor_pago; } }
        }
        ksort($mes); foreach ($mes as $k => $m) { $mes[$k] = ['mes' => $m['mes'], 'previsto' => round($m['previsto'], 2), 'a_pagar' => round($m['a_pagar'], 2), 'pago' => round($m['pago'], 2)]; }
        return ['contratos' => $out, 'fluxo_mensal' => array_values($mes), 'totais' => array_map(function ($v) { return round($v, 2); }, $t), 'pedidos' => $this->pedidosFinanceiro($empId)];
    }

    /** Pedidos emitidos: recebido e o que as notas vinculadas geraram no financeiro (somente leitura). */
    public function pedidosFinanceiro(int $empId): array
    {
        $db = $this->db();
        $ps = $db->table('sup_pedidos')->where('emp_id', $empId)->where('situacao', 'EMITIDO')->orderByDesc('id')->limit(200)->get(['id', 'numero', 'fornecedor_nome', 'pedido_id', 'nr_pedido', 'total', 'recebimento']);
        $out = []; $esp = SupLegadoEspelho::de($db); $ponte = FluxoPonte::de($db);
        $proprias = $db->table('sup_notas')->whereNotNull('nfc_id')->pluck('nfc_id')->all();
        foreach ($ps as $p) {
            $rec = round((float) $db->table('sup_pedido_itens')->where('pedido_id', $p->id)->selectRaw('COALESCE(SUM(quantidade_recebida * vlr_unit), 0) as v')->value('v'), 2);
            // títulos das notas lançadas no módulo (parcelas) + das notas lançadas na tela antiga para o mesmo pedido
            $notasMod = $db->table('sup_recebimentos')->where('pedido_id', $p->id)->where('situacao', 'REGISTRADO')->whereNotNull('nota_id')->distinct()->pluck('nota_id')->all();
            $fns = $db->table('sup_nota_parcelas')->whereIn('nota_id', $notasMod ?: [0])->where('situacao', '<>', 'CANCELADA')->pluck('fluxo_n')->filter()->all();
            $fl = $ponte->titulos($fns, ['N', 'Valor', 'ValorPagto', 'DataPagto'])->values();
            $nfsAntigas = array_values(array_diff($p->pedido_id ? $esp->notasDoPedido((int) $p->pedido_id) : [], $proprias));
            $fl = $fl->concat($ponte->porNfc($nfsAntigas, ['Valor', 'ValorPagto', 'DataPagto']));
            $out[] = ['id' => (int) $p->id, 'numero' => $p->numero, 'fornecedor' => $p->fornecedor_nome, 'nr_pedido' => $p->nr_pedido, 'total' => (float) $p->total, 'recebido' => $rec, 'notas' => count($notasMod) + count($nfsAntigas), 'titulos' => $fl->count(), 'titulos_valor' => round(abs((float) $fl->sum('Valor')), 2), 'pago' => round(abs((float) $fl->whereNotNull('DataPagto')->sum('ValorPagto')), 2)];
        }
        return $out;
    }
}
