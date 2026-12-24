<?php

namespace App\Services\Comercial;

use App\Services\Financeiro\FinReceberService;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;

/**
 * Carteira de recebíveis dos contratos ativos. A baixa é feita no financeiro (fluxo.DataPagto); a sincronização traz essa
 * baixa para com_recebiveis (ABERTA -> RECEBIDA, valor e data), de forma idempotente e auditada, sem alterar o fluxo legado.
 * Os recebíveis SUBSTITUIDA (renegociação) e a parcela de permuta ficam fora do saldo financeiro. Valores em reais; a data
 * de referência do aging é sempre o dia da consulta.
 */
class ComCarteiraService extends ComBase
{
    /**
     * Traz para com_recebiveis o que o financeiro já baixou (fluxo.DataPagto). Cada título roda na SUA transação: o espelho do
     * Contas a Receber (FinReceberService) é gravado junto e, se ele recusar, só aquele título volta atrás e entra em `falhas`;
     * os demais seguem. Baixa PARCIAL (valor pago menor que o devido) nunca quita: grava só valor_recebido, a parcela continua
     * ABERTA com saldo, e a linha residual que a tela legada cria no fluxo NÃO é ligada (sem origem comprovada): vai para `parciais`.
     */
    public function sincronizar(int $empId): array
    {
        $this->exigir('carteira');
        $this->empAcesso($empId);
        $db = $this->db();
        $recs = $db->table('com_recebiveis')->where('emp_id', $empId)->where('situacao', 'ABERTA')->whereNotNull('fluxo_n')->get();
        if ($recs->isEmpty()) { return ['baixados' => 0, 'valor' => 0.0, 'parciais' => [], 'falhas' => [], 'message' => 'Nenhum recebível em aberto com título no financeiro.']; }
        $fl = FluxoPonte::de($db)->baixados($recs->pluck('fluxo_n')->all(), ['N', 'Valor', 'ValorPagto', 'DataPagto']);
        $n = 0; $total = 0.0; $ids = []; $parciais = []; $falhas = [];
        foreach ($recs as $r) {
            $f = $fl[$r->fluxo_n] ?? null;
            if (!$f) { continue; }
            try {
                $res = $this->tx(function () use ($empId, $r, $f) {
                    $e = $this->empAcesso($empId, true);
                    $db = $this->db();
                    $x = $db->table('com_recebiveis')->where('id', $r->id)->lockForUpdate()->first();
                    if (!$x || $x->situacao !== 'ABERTA') { return ['tipo' => 'ignorado']; }
                    $devido = round((float) $x->valor_original, 2);
                    $pago = (float) $f->ValorPagto > 0 ? round((float) $f->ValorPagto, 2) : $devido;
                    if ($pago + 0.004 < $devido) {
                        // parcial: a parcela segue aberta; só registra o recebido (o saldo da carteira é valor_original - valor_recebido)
                        if (abs((float) $x->valor_recebido - $pago) > 0.004) {
                            $db->table('com_recebiveis')->where('id', $x->id)->update(['valor_recebido' => $pago, 'updated_at' => now()]);
                            app(FinReceberService::class)->espelharEmTransacao($e, (int) $x->contrato_id, 'ComCarteiraService::sincronizar', 'baixa', (int) $x->id);
                        }
                        return ['tipo' => 'parcial', 'recebivel_id' => (int) $x->id, 'contrato_id' => (int) $x->contrato_id, 'fluxo_n' => (int) $x->fluxo_n, 'devido' => $devido, 'pago' => $pago, 'saldo' => round($devido - $pago, 2)];
                    }
                    $db->table('com_recebiveis')->where('id', $x->id)->update(['situacao' => 'RECEBIDA', 'valor_recebido' => $pago, 'data_baixa' => $f->DataPagto, 'updated_at' => now()]);
                    app(FinReceberService::class)->espelharEmTransacao($e, (int) $x->contrato_id, 'ComCarteiraService::sincronizar', 'baixa', (int) $x->id);
                    return ['tipo' => 'baixado', 'recebivel_id' => (int) $x->id, 'pago' => $pago];
                });
            } catch (TerrenoException $ex) {
                $falhas[] = ['recebivel_id' => (int) $r->id, 'contrato_id' => (int) $r->contrato_id, 'fluxo_n' => (int) $r->fluxo_n, 'motivo' => implode(' ', $ex->erros())];
                continue;
            }
            if ($res['tipo'] === 'baixado') { $n++; $total += $res['pago']; $ids[] = $res['recebivel_id']; }
            elseif ($res['tipo'] === 'parcial') { $parciais[] = $res; }
        }
        if ($n || $parciais || $falhas) {
            try {
                $this->tx(function () use ($empId, $ids, $total, $parciais, $falhas) {
                    $this->registrar($empId, 'CARTEIRA: BAIXAS SINCRONIZADAS DO FINANCEIRO', null, ['recebiveis' => $ids, 'valor' => round($total, 2), 'parciais' => $parciais, 'falhas' => $falhas], null, null, null, 'CARTEIRA', null, 'FLUXO:financeiro');
                });
            } catch (\Throwable $x) { \Log::warning('Carteira: auditoria do lote de baixas não gravada: ' . $x->getMessage()); }
        }
        $msg = $n ? $n . ' recebível(is) baixado(s) conforme o financeiro (R$ ' . number_format($total, 2, ',', '.') . ').' : 'Nenhuma baixa nova no financeiro.';
        if ($parciais) { $msg .= ' ' . count($parciais) . ' baixa(s) parcial(is) registrada(s) sem quitar a parcela.'; }
        if ($falhas) { $msg .= ' ' . count($falhas) . ' título(s) não sincronizado(s): ' . implode(' | ', array_map(function ($f) { return 'recebível ' . $f['recebivel_id'] . ': ' . $f['motivo']; }, array_slice($falhas, 0, 3))) . '.'; }
        return ['baixados' => $n, 'valor' => round($total, 2), 'parciais' => $parciais, 'falhas' => $falhas, 'message' => $msg];
    }

    /** Carteira por contrato ativo + totais e aging. */
    public function carteira(int $empId): array
    {
        $db = $this->db(); $hoje = date('Y-m-d'); $faixas = config('comercial.aging_faixas');
        $cs = $db->table('com_contratos as c')->join('emp_unidades as u', 'u.id', '=', 'c.unidade_id')->where('c.emp_id', $empId)->where('c.situacao', 'ATIVO')->orderBy('c.numero')->get(['c.id', 'c.numero', 'c.preco', 'u.numero as unidade_numero']);
        if ($cs->isEmpty()) { return ['contratos' => [], 'totais' => $this->zerado($faixas), 'aging' => $this->zerado($faixas)['aging']]; }
        $compr = $db->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->whereIn('p.contrato_id', $cs->pluck('id')->all())->where('p.papel', 'COMPRADOR')->orderBy('p.id')->get(['p.contrato_id', 'l.nome'])->groupBy('contrato_id');
        $recs = $db->table('com_recebiveis')->where('emp_id', $empId)->whereIn('contrato_id', $cs->pluck('id')->all())->whereNotIn('situacao', ['SUBSTITUIDA'])->where('tipo', '<>', 'PERMUTA')->get(['contrato_id', 'situacao', 'vencimento', 'valor_original', 'valor_recebido'])->groupBy('contrato_id');
        $out = []; $tot = $this->zerado($faixas);
        foreach ($cs as $c) {
            $l = $this->zerado($faixas); $prox = null;
            foreach ($recs[$c->id] ?? [] as $r) {
                $orig = (float) $r->valor_original; $rec = (float) $r->valor_recebido;
                $l['total'] += $orig; $l['recebido'] += $rec;
                if (in_array($r->situacao, ['ABERTA'], true)) {
                    $aberto = round($orig - $rec, 2); $l['saldo'] += $aberto;
                    if ($r->vencimento && $r->vencimento < $hoje) {
                        $dias = (int) ((strtotime($hoje) - strtotime($r->vencimento)) / 86400); $l['vencido'] += $aberto;
                        foreach ($faixas as $i => $f) { if ($dias >= $f[0] && $dias <= $f[1]) { $l['aging'][$i] += $aberto; break; } }
                    } else { $l['a_vencer'] += $aberto; if ($r->vencimento && (!$prox || $r->vencimento < $prox)) { $prox = $r->vencimento; } }
                }
            }
            $l = $this->arredonda($l);
            $out[] = ['contrato_id' => (int) $c->id, 'contrato_numero' => $c->numero, 'unidade_numero' => $c->unidade_numero, 'cliente' => ($compr[$c->id][0]->nome ?? '—'), 'proximo_vencimento' => $prox, 'inadimplencia_pct' => $l['total'] > 0 ? round($l['vencido'] / $l['total'] * 100, 2) : 0] + $l;
            foreach (['total', 'recebido', 'saldo', 'a_vencer', 'vencido'] as $k) { $tot[$k] += $l[$k]; }
            foreach ($l['aging'] as $i => $v) { $tot['aging'][$i] += $v; }
        }
        $tot = $this->arredonda($tot); $tot['inadimplencia_pct'] = $tot['total'] > 0 ? round($tot['vencido'] / $tot['total'] * 100, 2) : 0;
        return ['contratos' => $out, 'totais' => $tot, 'aging' => $tot['aging']];
    }

    private function zerado(array $faixas): array { return ['total' => 0.0, 'recebido' => 0.0, 'saldo' => 0.0, 'a_vencer' => 0.0, 'vencido' => 0.0, 'aging' => array_fill(0, count($faixas), 0.0)]; }

    private function arredonda(array $l): array
    {
        foreach (['total', 'recebido', 'saldo', 'a_vencer', 'vencido'] as $k) { $l[$k] = round($l[$k], 2); }
        $l['aging'] = array_map(function ($v) { return round($v, 2); }, $l['aging']);
        return $l;
    }
}
