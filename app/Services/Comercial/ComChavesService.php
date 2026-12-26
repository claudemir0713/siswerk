<?php

namespace App\Services\Comercial;

use App\Services\Financeiro\FinReceberService;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;

/**
 * Entrega das chaves: todas as parcelas nascem no índice "até as chaves" (ex.: CUB-SC). Na data efetiva da entrega,
 * as parcelas em aberto são atualizadas pelo índice do mês da entrega e substituídas por novas parcelas (mesmos
 * vencimentos) corrigidas daí em diante pelo índice "após as chaves" (ex.: IGP-M), com data-base no mês da entrega.
 * Registra também o evento de transição do reajuste. Simula antes; a aplicação é única por contrato.
 */
class ComChavesService extends ComBase
{
    private function contrato(int $empId, int $cid, bool $lock = false)
    {
        $q = $this->db()->table('com_contratos')->where('id', $cid)->where('emp_id', $empId);
        $c = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$c) { throw new TerrenoException('Contrato não encontrado.', 404); }
        if ($c->situacao !== 'ATIVO') { throw new TerrenoException('A entrega das chaves vale para contratos ativos.'); }
        return $c;
    }

    private function mes(string $d): string { return substr($d, 0, 7); }

    /** Monta a conversão das parcelas abertas para a data informada (sem gravar). */
    private function montar($c, string $data): array
    {
        $db = $this->db(); $ind = app(ComIndiceService::class);
        $regra = app(ComReajusteService::class)->regra((int) $c->id);
        $idxAte = $regra->indice_ate ?? $c->indice_ate; $idxApos = $regra->indice_apos ?? $c->indice_apos;
        $base = (string) ($regra->competencia_base ?? ($c->competencia_base ?? '')) ?: $this->mes((string) $c->created_at);
        $def = (int) ($regra->defasagem_meses ?? 0);
        $ref = ComIndiceService::somaMeses($this->mes($data), -$def);
        if (!$idxAte || !$idxApos) { throw new TerrenoException('Defina os índices até e após as chaves no contrato.'); }
        $f = $ind->fator($idxAte, $base, $ref);
        $eleg = app(ComRenegociacaoService::class)->elegiveis((int) $c->id);
        $lin = []; $fora = []; $tOrig = 0.0; $tNovo = 0.0;
        foreach ($eleg as $e) {
            if ($e['motivo']) { $fora[] = ['ordem' => $e['ordem'], 'tipo' => $e['tipo'], 'vencimento' => $e['vencimento'], 'valor' => $e['valor_original'], 'motivo' => $e['motivo']]; continue; }
            $novo = $f['fator'] !== null ? round($e['valor_original'] * $f['fator'], 2) : null;
            $lin[] = ['id' => $e['id'], 'ordem' => $e['ordem'], 'tipo' => $e['tipo'], 'vencimento' => $e['vencimento'], 'valor_original' => $e['valor_original'], 'fator' => $f['fator'], 'valor_novo' => $novo, 'fluxo_n' => $e['fluxo_n']];
            $tOrig += $e['valor_original']; $tNovo += (float) $novo;
        }
        return ['data' => $data, 'indice_ate' => $idxAte, 'indice_apos' => $idxApos, 'base' => $base, 'referencia' => $ref, 'fator' => $f['fator'], 'indice_base' => $f['base'], 'indice_aplicado' => $f['aplicado'],
            'faltam' => $f['fator'] === null ? $f['faltam'] : [], 'parcelas' => $lin, 'fora' => $fora, 'total_original' => round($tOrig, 2), 'total_novo' => round($tNovo, 2)];
    }

    public function simular(int $empId, int $cid, string $data): array
    {
        $this->exigir('reajustar');
        $this->empAcesso($empId);
        if (!$this->dataValida($data) || $data > date('Y-m-d')) { throw new TerrenoException('Informe a data efetiva da entrega das chaves (válida e não futura).'); }
        $c = $this->contrato($empId, $cid);
        if ($this->db()->table('com_reajuste_eventos')->where('contrato_id', $cid)->exists()) { throw new TerrenoException('A entrega das chaves deste contrato já foi registrada.'); }
        return $this->montar($c, $data);
    }

    public function aplicar(int $empId, int $cid, string $data, ?string $obs = null): array
    {
        $this->exigir('reajustar');
        if (!$this->dataValida($data) || $data > date('Y-m-d')) { throw new TerrenoException('Informe a data efetiva da entrega das chaves (válida e não futura).'); }
        return $this->tx(function ($desfazer) use ($empId, $cid, $data, $obs) {
            $e = $this->empAcesso($empId); $db = $this->db(); $cfg = config('comercial');
            $c = $this->contrato($empId, $cid, true);
            if ($db->table('com_reajuste_eventos')->where('contrato_id', $cid)->exists()) { throw new TerrenoException('A entrega das chaves deste contrato já foi registrada: nada foi alterado.'); }
            $s = $this->montar($c, $data);
            if ($s['fator'] === null) { throw new TerrenoException(array_merge(['Falta o ' . $s['indice_ate'] . ' para atualizar as parcelas:'], $s['faltam'])); }
            $conta = (int) $cfg['conta_receita_venda'];
            if (!$db->table('conta')->where('Cod', $conta)->exists()) { throw new TerrenoException('A conta de receita de venda (' . $conta . ') não existe no plano de contas.'); }
            CentroCustoGuarda::exigir($db, $e, 'ComChavesService::aplicar');
            $unidade = $db->table('emp_unidades')->where('id', $c->unidade_id)->value('numero');
            $temBase = $db->getSchemaBuilder()->hasColumn('com_recebiveis', 'base_correcao');
            $ordem = (int) $db->table('com_recebiveis')->where('contrato_id', $cid)->max('ordem'); $n = 0; $mesBase = $this->mes($data);
            $db->table('com_recebiveis')->whereIn('id', array_column($s['parcelas'], 'id') ?: [0])->lockForUpdate()->get();
            foreach ($s['parcelas'] as $p) {
                $r = $db->table('com_recebiveis')->where('id', $p['id'])->first();
                if (!$r || $r->situacao !== 'ABERTA') { throw new TerrenoException('A parcela ' . $p['ordem'] . ' mudou durante a operação. Simule de novo.'); }
                $fl = FluxoPonte::de($db)->titulo((int) $r->fluxo_n);
                FluxoPonte::de($db)->atualizar('COM_CHAVES_ANTES', 'KA' . $cid . '-' . $r->id, (int) $r->fluxo_n, ['Valor' => 0, 'ValorVenc' => 0, 'Doc' => 'Substituído', 'Obs' => mb_substr('ENTREGA DAS CHAVES ' . date('d/m/Y', strtotime($data)) . ' - ' . $fl->Obs, 0, 199)], $desfazer, (int) $c->emp_id);
                $db->table('com_recebiveis')->where('id', $r->id)->update(['situacao' => 'SUBSTITUIDA', 'updated_at' => now()]);
                $ordem++; $chave = 'K' . $cid . '-' . $r->id;
                if ($db->table('com_recebiveis')->where('chave', $chave)->exists()) { throw new TerrenoException('Recebível ' . $chave . ' já existe: aplicação duplicada bloqueada.'); }
                $rot = $cfg['tipos_parcela'][$r->tipo] ?? $r->tipo;
                $fid = FluxoPonte::de($db)->lancar('COM_CHAVES_DEPOIS', $chave, [
                    'NF' => (int) $c->id, 'Dpl' => mb_substr('K' . $cid . '/' . (($fl && strpos((string) $fl->Dpl, '/') !== false) ? substr((string) $fl->Dpl, strpos((string) $fl->Dpl, '/') + 1) : $r->ordem), 0, 13), 'Fornecedor' => (int) $r->cli_cod, 'Desp' => $conta, 'Valor' => (float) $p['valor_novo'], 'DataCom' => date('Y-m-d'), 'DataVenc' => $r->vencimento, 'DataVencBaixa' => $r->vencimento, 'ValorVenc' => (float) $p['valor_novo'],
                    'CodCa' => (int) $e->ca_cod, 'Obs' => mb_substr('Receita venda Apto ' . $unidade . ' - contrato ' . $c->numero . ' - ' . $rot . ' (após chaves, ' . $s['indice_apos'] . ')', 0, 199), 'Lanc' => 'CONTA', 'Tipo' => 'CRÉDITO', 'Doc' => 'Em Aberto', 'CodSerie' => 1,
                ] + ComRecebivelService::camposMoeda($db, $s['indice_apos'], $mesBase, (float) $p['valor_novo']), $desfazer, (int) $c->emp_id);
                $novo = ['chave' => $chave, 'emp_id' => (int) $c->emp_id, 'contrato_id' => $cid, 'unidade_id' => (int) $c->unidade_id, 'ordem' => $ordem, 'tipo' => $r->tipo, 'vencimento' => $r->vencimento, 'valor_original' => (float) $p['valor_novo'], 'valor_recebido' => 0,
                    'situacao' => 'ABERTA', 'cli_cod' => $r->cli_cod, 'fluxo_n' => $fid, 'indice' => $s['indice_apos'], 'created_at' => now(), 'updated_at' => now()];
                if ($temBase) { $novo['base_correcao'] = $mesBase; }
                $db->table('com_recebiveis')->insert($novo);
                $n++;
            }
            $db->table('com_reajuste_eventos')->insert(['contrato_id' => $cid, 'evento' => $c->evento_transicao, 'data_evento' => $data, 'observacao' => $this->txt($obs ?? 'Entrega das chaves: parcelas convertidas para ' . $s['indice_apos'], 255), 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $db->table('com_contratos')->where('id', $cid)->update(['versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            if ($n) { app(FinReceberService::class)->espelharEmTransacao($e, $cid, 'ComChavesService::aplicar', 'chaves'); }
            $this->registrar($empId, 'ENTREGA DAS CHAVES: PARCELAS CONVERTIDAS', null, ['data' => $data, 'indice_ate' => $s['indice_ate'], 'base' => $s['base'], 'referencia' => $s['referencia'], 'fator' => $s['fator'], 'indice_apos' => $s['indice_apos'], 'parcelas' => $n, 'total_original' => $s['total_original'], 'total_novo' => $s['total_novo']], $obs, null, null, 'CONTRATO', $cid);
            return ['message' => 'Entrega das chaves registrada: ' . $n . ' parcela(s) atualizada(s) pelo ' . $s['indice_ate'] . ' e convertida(s) para ' . $s['indice_apos'] . '.'];
        });
    }
}
