<?php

namespace App\Services\Comercial;

use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;

/**
 * Recebíveis do contrato. Geração IDEMPOTENTE: cada parcela tem uma chave única (C{contrato}-{ordem}) em com_recebiveis;
 * chamar duas vezes não duplica nem recria títulos. Os títulos financeiros vão ao `fluxo` legado (MyISAM, sem rollback):
 * quem chama passa o $desfazer para compensar. O vínculo legado fluxo.id_reserva NÃO é gravado (pertence ao cadastro antigo
 * de reservas); o elo é com_recebiveis.fluxo_n. Parcela de permuta não é financeira (não gera título); o sinal já recebido
 * na reserva não é cobrado de novo.
 */
class ComRecebivelService extends ComBase
{
    public function gerar($contrato, $e, int $cliCod, callable $desfazer): array
    {
        $db = $this->db(); $cfg = config('comercial');
        $conta = (int) $cfg['conta_receita_venda'];
        if (!$db->table('conta')->where('Cod', $conta)->exists()) { throw new TerrenoException('A conta de receita de venda (' . $conta . ') não existe no plano de contas. Configure "conta_receita_venda".'); }
        CentroCustoGuarda::exigir($db, $e, 'ComRecebivelService::gerar');
        $unidade = $db->table('emp_unidades')->where('id', $contrato->unidade_id)->value('numero');
        $reserva = $db->table('com_reservas')->where('id', $contrato->reserva_id)->first();
        $recSinal = (float) ($reserva->sinal_recebido ?? 0);
        $criados = 0; $existentes = 0; $fluxo = 0;
        foreach ($db->table('com_contrato_parcelas')->where('contrato_id', $contrato->id)->orderBy('ordem')->get() as $p) {
            $chave = 'C' . $contrato->id . '-' . $p->ordem;
            if ($db->table('com_recebiveis')->where('chave', $chave)->exists()) { $existentes++; continue; }
            $valor = (float) $p->valor; $recebido = 0.0; $sit = 'ABERTA'; $fluxoN = null;
            if ($p->tipo === 'PERMUTA') { $sit = 'NAO_FINANCEIRA'; }
            else {
                if ($p->tipo === 'SINAL' && $recSinal > 0) { $recebido = min($recSinal, $valor); $recSinal -= $recebido; }
                $aReceber = round($valor - $recebido, 2);
                if ($aReceber <= 0.004) { $sit = 'RECEBIDA_NA_RESERVA'; }
                else {
                    $venc = $p->vencimento ?: $contrato->data_chaves_prevista;
                    if (!$venc) { throw new TerrenoException('A parcela ' . $p->ordem . ' (' . ($cfg['tipos_parcela'][$p->tipo] ?? $p->tipo) . ') não tem vencimento.'); }
                    $fluxoN = FluxoPonte::de($db)->lancar('COM_RECEBIVEL', $chave, [
                        'NF' => (int) $contrato->id, 'Dpl' => mb_substr('C' . $contrato->id . '/' . $p->ordem, 0, 13), 'Fornecedor' => $cliCod, 'Desp' => $conta, 'Valor' => $aReceber, 'DataCom' => date('Y-m-d'), 'DataVenc' => $venc, 'DataVencBaixa' => $venc, 'ValorVenc' => $aReceber,
                        'CodCa' => (int) $e->ca_cod, 'Obs' => mb_substr('Receita venda Apto ' . $unidade . ' - contrato ' . $contrato->numero . ' - ' . ($cfg['tipos_parcela'][$p->tipo] ?? $p->tipo) . ' ' . $p->ordem, 0, 199), 'Lanc' => 'CONTA', 'Tipo' => 'CRÉDITO', 'Doc' => 'Em Aberto', 'CodSerie' => 1,
                    ], $desfazer, (int) $contrato->emp_id);
                    $fluxo++;
                }
            }
            $db->table('com_recebiveis')->insert(['chave' => $chave, 'emp_id' => (int) $contrato->emp_id, 'contrato_id' => (int) $contrato->id, 'unidade_id' => (int) $contrato->unidade_id, 'ordem' => (int) $p->ordem, 'tipo' => $p->tipo, 'vencimento' => $p->vencimento, 'valor_original' => $valor, 'valor_recebido' => $recebido,
                'situacao' => $sit, 'cli_cod' => $cliCod, 'fluxo_n' => $fluxoN, 'indice' => $p->indice, 'created_at' => now(), 'updated_at' => now()]);
            $criados++;
        }
        $total = (int) $db->table('com_contrato_parcelas')->where('contrato_id', $contrato->id)->count();
        if ((int) $db->table('com_recebiveis')->where('contrato_id', $contrato->id)->whereNull('reneg_id')->count() !== $total) { throw new TerrenoException('Recebíveis divergentes das parcelas do contrato.'); }
        return ['criados' => $criados, 'existentes' => $existentes, 'titulos_fluxo' => $fluxo];
    }

    /** Confere os recebíveis contra o contrato (bloqueador: recebíveis divergentes). */
    public function conferir(int $contratoId): array
    {
        $db = $this->db(); $p = [];
        $parc = $db->table('com_contrato_parcelas')->where('contrato_id', $contratoId)->orderBy('ordem')->get();
        $rec = $db->table('com_recebiveis')->where('contrato_id', $contratoId)->get()->keyBy('ordem');
        foreach ($parc as $x) {
            $r = $rec[$x->ordem] ?? null;
            if (!$r) { $p[] = 'Parcela ' . $x->ordem . ' sem recebível.'; continue; }
            if ($r->situacao === 'SUBSTITUIDA') { if (!$r->substituido_por || !$db->table('com_renegociacoes')->where('id', $r->substituido_por)->where('situacao', 'APLICADA')->exists()) { $p[] = 'Parcela ' . $x->ordem . ': substituída sem renegociação aplicada.'; } continue; }
            if (abs((float) $r->valor_original - (float) $x->valor) > 0.004) { $p[] = 'Parcela ' . $x->ordem . ': valor do recebível difere do contrato.'; }
            if ($r->fluxo_n) { $fl = FluxoPonte::de($db)->titulo((int) $r->fluxo_n); if (!$fl) { $p[] = 'Parcela ' . $x->ordem . ': título do financeiro não encontrado.'; } elseif (abs((float) $fl->Valor - ($r->situacao === 'RECEBIDA' ? (float) $r->valor_original : (float) $r->valor_original - (float) $r->valor_recebido)) > 0.004) { $p[] = 'Parcela ' . $x->ordem . ': título do financeiro com valor diferente.'; } }
        }
        foreach ($db->table('com_recebiveis')->where('contrato_id', $contratoId)->whereNotNull('reneg_id')->where('situacao', 'ABERTA')->get() as $r) {
            $fl = $r->fluxo_n ? FluxoPonte::de($db)->titulo((int) $r->fluxo_n) : null;
            if (!$fl) { $p[] = 'Recebível ' . $r->chave . ': título do financeiro não encontrado.'; } elseif (abs((float) $fl->Valor - (float) $r->valor_original) > 0.004 && empty($fl->DataPagto)) { $p[] = 'Recebível ' . $r->chave . ': título do financeiro com valor diferente.'; }
        }
        return $p;
    }

    public function listar(int $empId): array
    {
        $db = $this->db();
        return $db->table('com_recebiveis as r')->join('emp_unidades as u', 'u.id', '=', 'r.unidade_id')->join('com_contratos as c', 'c.id', '=', 'r.contrato_id')->where('r.emp_id', $empId)->orderBy('r.vencimento')->orderBy('r.id')->limit(1500)
            ->get(['r.*', 'u.numero as unidade_numero', 'c.numero as contrato_numero'])->all();
    }
}
