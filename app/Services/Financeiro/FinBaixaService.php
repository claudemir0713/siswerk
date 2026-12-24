<?php

namespace App\Services\Financeiro;

use App\Services\Comercial\ComBase;
use App\Services\Integracao\CentroCustoGuarda;
use App\Services\Integracao\FluxoPonte;
use App\Services\Terreno\TerrenoException;
use Illuminate\Support\Facades\Auth;

/**
 * Financeiro, Fase 4A (MODO SOMBRA): fin_baixas e fin_baixas_vinculos.
 *
 * Registra e rastreia baixas totais, parciais, múltiplas (uma baixa em várias parcelas) e estornos, com principal, correção, juros,
 * multa e desconto separados, saldo antes/depois e os títulos do fluxo envolvidos. É SOMBRA: o fluxo continua dono da baixa e nada
 * aqui o escreve (só lê, via FluxoPonte), fin_receber_parcelas (valor_quitado/saldo) continua espelho do Comercial, nenhum reajuste
 * é recalculado e nenhuma carteira histórica é migrada. A conferência mostra onde a sombra e o legado ainda não concordam.
 *
 * Regras: idempotente por chave (repetir não grava; mesma chave com conteúdo diferente é recusada), principal acumulado nunca passa
 * do valor devido da parcela, estorno é uma nova baixa que aponta para a original (nada é apagado), uma linha paga do fluxo pertence a
 * um só vínculo ativo, e a linha residual só é ligada com origem comprovada (existe, está em aberto e vale o saldo). Tudo em uma
 * transação InnoDB, com CentroCustoGuarda antes de qualquer escrita, permissão por ação e por empreendimento e auditoria em com_historicos.
 */
class FinBaixaService extends ComBase
{
    private const COMPONENTES = ['principal', 'correcao', 'juros', 'multa', 'desconto'];

    /**
     * Registra uma baixa (total, parcial ou múltipla) em modo sombra. $d: chave, data_pagamento, observacao e itens
     * [{parcela_id, principal, correcao, juros, multa, desconto, fluxo_n_pago?, fluxo_n_residual?}].
     */
    public function registrarBaixa(int $empId, array $d): array
    {
        $this->exigir('fin_baixa_registrar');
        return $this->tx(function () use ($empId, $d) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            CentroCustoGuarda::exigir($this->db(), $e, 'FinBaixaService::registrar');
            $chave = $this->chave($d['chave'] ?? '');
            return $this->gravar($empId, $chave, 'MANUAL', (string) ($d['data_pagamento'] ?? ''), (array) ($d['itens'] ?? []), $this->txt($d['observacao'] ?? '', 500));
        });
    }

    /** Estorna a baixa inteira: cria uma baixa do tipo ESTORNO apontando para a original e libera o saldo e as linhas do fluxo. Idempotente. */
    public function estornar(int $empId, int $baixaId, string $justificativa): array
    {
        $this->exigir('fin_baixa_estornar');
        $just = $this->txt($justificativa, 500);
        if ($just === null || mb_strlen($just) < 5) { throw new TerrenoException('Informe a justificativa do estorno (mínimo de 5 caracteres).'); }
        return $this->tx(function () use ($empId, $baixaId, $just) {
            $e = $this->empAcesso($empId, true);
            $this->exigirOperavel($e);
            CentroCustoGuarda::exigir($this->db(), $e, 'FinBaixaService::estornar');
            $db = $this->db();
            $b = $db->table('fin_baixas')->where('id', $baixaId)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$b) { throw new TerrenoException('Baixa não encontrada neste empreendimento.', 404); }
            if ($b->tipo !== 'BAIXA') { throw new TerrenoException('Só uma baixa pode ser estornada: este registro já é um estorno.'); }
            $ja = $db->table('fin_baixas')->where('baixa_origem_id', $b->id)->first();
            if ($ja) { return ['baixa_id' => (int) $b->id, 'estorno_id' => (int) $ja->id, 'repetida' => true, 'message' => 'A baixa ' . $b->id . ' já foi estornada (estorno ' . $ja->id . '): nada a alterar.']; }
            $vs = $db->table('fin_baixas_vinculos')->where('baixa_id', $b->id)->orderBy('parcela_id')->lockForUpdate()->get();
            $ps = $db->table('fin_receber_parcelas')->whereIn('id', $vs->pluck('parcela_id')->all())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $eid = (int) $db->table('fin_baixas')->insertGetId($this->linhaBaixa('ES:' . $b->id, 'ESTORNO', (int) $b->id, $b->origem_tipo, $empId, $b->data_pagamento, $this->somar($vs), $just) + ['hash' => hash('sha256', 'ESTORNO|' . $b->id . '|' . $just)]);
            foreach ($vs as $v) {
                $ativo = $this->principalAtivo($db, (int) $v->parcela_id);
                $db->table('fin_baixas_vinculos')->insert(['baixa_id' => $eid, 'parcela_id' => (int) $v->parcela_id, 'tipo' => 'ESTORNO', 'vinculo_origem_id' => (int) $v->id, 'ativo' => null,
                    'principal' => $v->principal, 'correcao' => $v->correcao, 'juros' => $v->juros, 'multa' => $v->multa, 'desconto' => $v->desconto, 'nao_decomposto' => $v->nao_decomposto, 'valor_total' => $v->valor_total,
                    'saldo_antes' => $this->dec(bcsub($this->dec($ps[$v->parcela_id]->valor_devido), $ativo, 2)), 'saldo_depois' => $this->dec(bcsub($this->dec($ps[$v->parcela_id]->valor_devido), bcsub($ativo, $this->dec($v->principal), 2), 2)),
                    'fluxo_n_original' => $v->fluxo_n_original, 'fluxo_n_pago' => $v->fluxo_n_pago, 'fluxo_n_residual' => $v->fluxo_n_residual, 'created_at' => now(), 'updated_at' => now()]);
            }
            $db->table('fin_baixas_vinculos')->where('baixa_id', $b->id)->update(['ativo' => null, 'updated_at' => now()]);
            $db->table('fin_baixas')->where('id', $b->id)->update(['situacao' => 'ESTORNADA', 'versao' => (int) $b->versao + 1, 'updated_at' => now()]);
            $this->registrar_auditoria($empId, 'FIN: BAIXA ESTORNADA', ['baixa' => (int) $b->id, 'situacao' => 'CONFIRMADA'], ['estorno' => $eid, 'valor_total' => $this->dec($b->valor_total), 'parcelas' => $vs->pluck('parcela_id')->all()], $just, (int) $b->id, 'estorno');
            return ['baixa_id' => (int) $b->id, 'estorno_id' => $eid, 'repetida' => false, 'message' => 'Baixa ' . $b->id . ' estornada (estorno ' . $eid . '): R$ ' . $this->dec($b->valor_total) . ' devolvidos ao saldo das parcelas.'];
        });
    }

    /**
     * Traz para a sombra o que o legado já baixou (fin_receber_parcelas com valor_quitado e SEM baixa registrada). Cada parcela roda na SUA
     * transação: a que falhar entra em `falhas` e as demais seguem. A linha residual do split legado NÃO é ligada (sem origem comprovada).
     * Parcela que já tem baixa na sombra com total diferente do quitado não é tocada: vai para `divergentes`. Não grava no fluxo.
     */
    public function capturarDoLegado(int $empId, ?int $contratoId = null): array
    {
        $this->exigir('fin_baixa_sombra');
        $this->empAcesso($empId);
        $db = $this->db();
        $q = $db->table('fin_receber_parcelas as p')->join('fin_receber as r', 'r.id', '=', 'p.receber_id')->where('r.emp_id', $empId)
            ->whereIn('p.situacao', ['PARCIAL', 'QUITADA'])->where('p.valor_quitado', '>', 0)->orderBy('p.id');
        if ($contratoId) { $q->where('r.contrato_id', $contratoId); }
        $ids = $q->pluck('p.id')->all();
        $criadas = 0; $jaTinham = 0; $divergentes = []; $falhas = []; $criadasIds = [];
        foreach ($ids as $pid) {
            try {
                $res = $this->tx(function () use ($empId, $pid) { return $this->capturarParcela($empId, (int) $pid); });
            } catch (TerrenoException $ex) {
                $falhas[] = ['parcela_id' => (int) $pid, 'motivo' => implode(' ', $ex->erros())];
                continue;
            }
            if ($res['tipo'] === 'criada') { $criadas++; $criadasIds[] = $res['baixa_id']; }
            elseif ($res['tipo'] === 'ja_registrada') { $jaTinham++; }
            elseif ($res['tipo'] === 'divergente') { $divergentes[] = $res; }
        }
        return ['criadas' => $criadas, 'ja_registradas' => $jaTinham, 'divergentes' => $divergentes, 'falhas' => $falhas, 'baixas' => $criadasIds,
            'message' => $criadas . ' baixa(s) do legado registrada(s) em sombra; ' . $jaTinham . ' já registrada(s); ' . count($divergentes) . ' divergente(s); ' . count($falhas) . ' falha(s).'];
    }

    private function capturarParcela(int $empId, int $pid): array
    {
        $db = $this->db();
        $e = $this->empAcesso($empId, true);
        CentroCustoGuarda::exigir($db, $e, 'FinBaixaService::capturarDoLegado');
        $p = $db->table('fin_receber_parcelas')->where('id', $pid)->lockForUpdate()->first();
        $r = $p ? $db->table('fin_receber')->where('id', $p->receber_id)->first() : null;
        if (!$p || !$r || (int) $r->emp_id !== $empId) { throw new TerrenoException('Parcela ' . $pid . ' não pertence ao empreendimento.'); }
        $total = $this->dec($p->valor_quitado);
        $ativo = $this->totalAtivo($db, $pid);
        $chave = 'BX:LEGADO:P' . $pid;
        if ($db->table('fin_baixas')->where('chave', $chave)->exists()) { return ['tipo' => 'ja_registrada', 'parcela_id' => $pid]; }
        if (bccomp($ativo, '0.00', 2) > 0) {
            return bccomp($ativo, $total, 2) === 0 ? ['tipo' => 'ja_registrada', 'parcela_id' => $pid]
                : ['tipo' => 'divergente', 'parcela_id' => $pid, 'quitado_financeiro' => $total, 'registrado_na_sombra' => $ativo, 'motivo' => 'A parcela já tem baixa na sombra com total diferente do quitado do Comercial: não foi alterada.'];
        }
        $fluxoPago = null; $data = null; $corr = '0.00'; $jur = '0.00';
        if ($p->fluxo_n && $db->getSchemaBuilder()->hasTable('fluxo')) {
            $f = FluxoPonte::de($db)->baixados([(int) $p->fluxo_n])->get((int) $p->fluxo_n);
            if ($f) {
                $fluxoPago = (int) $p->fluxo_n; $data = $f->DataPagto;
                $sb = $db->getSchemaBuilder();
                if ($sb->hasColumn('fluxo', 'valor_correcao') && (float) ($f->valor_correcao ?? 0) > 0) { $corr = $this->dec($f->valor_correcao); }
                if ($sb->hasColumn('fluxo', 'valor_juros') && (float) ($f->valor_juros ?? 0) > 0) { $jur = $this->dec($f->valor_juros); }
            }
        }
        if (!$data && $p->recebivel_id) { $data = $db->table('com_recebiveis')->where('id', $p->recebivel_id)->value('data_baixa'); }
        if (!$data && $p->tipo === 'SINAL' && $db->getSchemaBuilder()->hasTable('com_reserva_sinais')) {
            // sinal recebido na reserva (RECEBIDA_NA_RESERVA) nao tem titulo no fluxo: a data vem do recebimento do sinal da reserva do contrato
            $rid = $r->contrato_id ? $db->table('com_contratos')->where('id', $r->contrato_id)->value('reserva_id') : null;
            $data = $rid ? $db->table('com_reserva_sinais')->where('reserva_id', $rid)->max('data_recebimento') : null;
        }
        if (!$data) { throw new TerrenoException('Parcela ' . $pid . ' sem data de pagamento no fluxo nem no recebível: não há como datar a baixa.'); }
        // composição: o que o legado informa (correção e juros) sai do total; o principal é o resto até o devido; o que sobrar fica sem composição
        $acres = bcadd($corr, $jur, 2);
        if (bccomp($acres, $total, 2) > 0) { $corr = '0.00'; $jur = '0.00'; $acres = '0.00'; }
        $devido = $this->dec($p->valor_devido);
        $principal = bcsub($total, $acres, 2); if (bccomp($principal, $devido, 2) > 0) { $principal = $devido; }
        $naoDec = bcsub(bcsub($total, $principal, 2), $acres, 2);
        $r = $this->gravar($empId, $chave, 'LEGADO_FLUXO', substr((string) $data, 0, 10), [[
            'parcela_id' => $pid, 'principal' => $principal, 'correcao' => $corr, 'juros' => $jur, 'multa' => '0.00', 'desconto' => '0.00', 'nao_decomposto' => $naoDec, 'fluxo_n_pago' => $fluxoPago,
        ]], 'Captura da baixa já feita no legado (modo sombra).');
        return ['tipo' => 'criada', 'parcela_id' => $pid, 'baixa_id' => $r['baixa_id']];
    }

    /** Corpo comum de gravação: dentro de uma transação já aberta, com empreendimento travado e guarda feita por quem chama. */
    private function gravar(int $empId, string $chave, string $origemTipo, string $data, array $itens, ?string $obs): array
    {
        $db = $this->db();
        if ($db->transactionLevel() < 1) { throw new \LogicException('FinBaixaService::gravar exige transação.'); }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data) || !checkdate((int) substr($data, 5, 2), (int) substr($data, 8, 2), (int) substr($data, 0, 4))) { throw new TerrenoException('Informe a data do pagamento (AAAA-MM-DD).'); }
        if (!$itens) { throw new TerrenoException('Informe ao menos uma parcela na baixa.'); }
        $norm = []; $vistos = [];
        foreach ($itens as $i => $it) {
            $pid = (int) ($it['parcela_id'] ?? 0);
            if ($pid <= 0) { throw new TerrenoException('Item ' . ($i + 1) . ': informe a parcela.'); }
            if (isset($vistos[$pid])) { throw new TerrenoException('A parcela ' . $pid . ' aparece mais de uma vez na mesma baixa: some os valores em um só item.'); }
            $vistos[$pid] = true;
            $x = ['parcela_id' => $pid, 'nao_decomposto' => $this->dec($it['nao_decomposto'] ?? 0)];
            foreach (self::COMPONENTES as $c) {
                $v = $it[$c] ?? 0;
                if (!is_numeric($v) || (float) $v < 0) { throw new TerrenoException('Parcela ' . $pid . ': ' . $c . ' deve ser um valor numérico maior ou igual a zero.'); }
                $x[$c] = $this->dec($v);
            }
            if (bccomp($x['nao_decomposto'], '0.00', 2) < 0) { throw new TerrenoException('Parcela ' . $pid . ': valor sem composição não pode ser negativo.'); }
            $x['valor_total'] = $this->total($x);
            if (bccomp($x['valor_total'], '0.00', 2) < 0) { throw new TerrenoException('Parcela ' . $pid . ': o desconto não pode superar principal, correção, juros e multa.'); }
            if (bccomp($x['valor_total'], '0.00', 2) === 0 && bccomp($x['desconto'], '0.00', 2) === 0) { throw new TerrenoException('Parcela ' . $pid . ': informe algum valor pago.'); }
            $x['fluxo_n_pago'] = !empty($it['fluxo_n_pago']) ? (int) $it['fluxo_n_pago'] : null;
            $x['fluxo_n_residual'] = !empty($it['fluxo_n_residual']) ? (int) $it['fluxo_n_residual'] : null;
            $norm[$pid] = $x;
        }
        ksort($norm);
        $hash = hash('sha256', json_encode(['emp' => $empId, 'data' => $data, 'itens' => array_values($norm)]));
        $ex = $db->table('fin_baixas')->where('chave', $chave)->lockForUpdate()->first();
        if ($ex) {
            if ($ex->hash !== $hash) { throw new TerrenoException('A chave "' . $chave . '" já foi usada para uma baixa com conteúdo diferente (baixa ' . $ex->id . '). Use outra chave para outra baixa.'); }
            return ['baixa_id' => (int) $ex->id, 'repetida' => true, 'valor_total' => $this->dec($ex->valor_total), 'message' => 'Baixa já registrada (' . $ex->id . '): nada a alterar.'];
        }
        // parcelas travadas em ordem de id (evita impasse entre duas baixas que dividem parcelas)
        $ps = $db->table('fin_receber_parcelas')->whereIn('id', array_keys($norm))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $fx = $db->getSchemaBuilder()->hasTable('fluxo') ? FluxoPonte::de($db) : null;
        $calc = [];
        foreach ($norm as $pid => $x) {
            $p = $ps->get($pid);
            $r = $p ? $db->table('fin_receber')->where('id', $p->receber_id)->first() : null;
            if (!$p || !$r || (int) $r->emp_id !== $empId) { throw new TerrenoException('Parcela ' . $pid . ' não encontrada neste empreendimento.', 404); }
            if (in_array($p->situacao, ['SUBSTITUIDA', 'CANCELADA'], true)) { throw new TerrenoException('Parcela ' . $pid . ' está ' . strtolower($p->situacao) . ' e não recebe baixa.'); }
            $devido = $this->dec($p->valor_devido);
            $ativo = $this->principalAtivo($db, $pid);
            $antes = bcsub($devido, $ativo, 2);
            if (bccomp($x['principal'], $antes, 2) > 0) {
                throw new TerrenoException('Parcela ' . $pid . ': principal de ' . $x['principal'] . ' maior que o saldo em aberto de ' . $antes . ' (devido ' . $devido . ', já baixado ' . $ativo . ').');
            }
            $depois = bcsub($antes, $x['principal'], 2);
            foreach (['fluxo_n_pago', 'fluxo_n_residual'] as $col) {
                if ($x[$col] && $db->table('fin_baixas_vinculos')->where($col, $x[$col])->where('ativo', 1)->exists()) { throw new TerrenoException('Parcela ' . $pid . ': a linha ' . $x[$col] . ' do fluxo já pertence a outra baixa ativa (' . $col . ').'); }
            }
            if ($x['fluxo_n_pago'] && $fx) {
                $t = $fx->titulo($x['fluxo_n_pago'], ['N', 'DataPagto']);
                if (!$t) { throw new TerrenoException('Parcela ' . $pid . ': o título ' . $x['fluxo_n_pago'] . ' não existe no fluxo.'); }
                if (empty($t->DataPagto)) { throw new TerrenoException('Parcela ' . $pid . ': o título ' . $x['fluxo_n_pago'] . ' do fluxo não está baixado (sem data de pagamento).'); }
            }
            if ($x['fluxo_n_residual']) {
                // origem comprovada: existe, está em aberto, vale o saldo que sobrou e não é a linha paga
                $t = $fx ? $fx->titulo($x['fluxo_n_residual']) : null;
                if (!$t) { throw new TerrenoException('Parcela ' . $pid . ': a linha residual ' . $x['fluxo_n_residual'] . ' não existe no fluxo: não foi ligada.'); }
                if (!empty($t->DataPagto)) { throw new TerrenoException('Parcela ' . $pid . ': a linha residual ' . $x['fluxo_n_residual'] . ' já está baixada: não é um saldo em aberto.'); }
                if ($x['fluxo_n_residual'] === $x['fluxo_n_pago']) { throw new TerrenoException('Parcela ' . $pid . ': a linha paga e a residual não podem ser a mesma.'); }
                if (!$x['fluxo_n_pago']) { throw new TerrenoException('Parcela ' . $pid . ': a linha residual só é ligada junto com a linha paga que a originou (fluxo_n_pago): sem origem comprovada, não foi ligada.'); }
                $pg = $fx->titulo($x['fluxo_n_pago']);
                foreach (['NF', 'Dpl', 'DataVenc', 'CodCa', 'Fornecedor', 'Desp'] as $col) {
                    // o split do legado copia a identidade do titulo original: se a residual diverge dela, nao e o saldo desta baixa
                    if ($pg && property_exists($t, $col) && property_exists($pg, $col) && (string) $t->$col !== (string) $pg->$col) { throw new TerrenoException('Parcela ' . $pid . ': a linha residual ' . $x['fluxo_n_residual'] . ' diverge da linha paga em ' . $col . ': sem origem comprovada, não foi ligada.'); }
                }
                if (abs((float) $t->Valor - (float) $depois) > 0.011) { throw new TerrenoException('Parcela ' . $pid . ': a linha residual ' . $x['fluxo_n_residual'] . ' vale ' . $this->dec($t->Valor) . ' e o saldo da parcela depois da baixa é ' . $depois . ': sem origem comprovada, não foi ligada.'); }
            }
            $calc[$pid] = $x + ['saldo_antes' => $antes, 'saldo_depois' => $depois, 'fluxo_n_original' => $p->fluxo_n ? (int) $p->fluxo_n : null];
        }
        $soma = $this->somar(array_map(function ($c) { return (object) $c; }, $calc));
        $bid = (int) $db->table('fin_baixas')->insertGetId($this->linhaBaixa($chave, 'BAIXA', null, $origemTipo, $empId, $data, $soma, $obs) + ['hash' => $hash]);
        foreach ($calc as $pid => $c) {
            $db->table('fin_baixas_vinculos')->insert(['baixa_id' => $bid, 'parcela_id' => $pid, 'tipo' => 'BAIXA', 'ativo' => 1, 'vinculo_origem_id' => null,
                'principal' => $c['principal'], 'correcao' => $c['correcao'], 'juros' => $c['juros'], 'multa' => $c['multa'], 'desconto' => $c['desconto'], 'nao_decomposto' => $c['nao_decomposto'], 'valor_total' => $c['valor_total'],
                'saldo_antes' => $c['saldo_antes'], 'saldo_depois' => $c['saldo_depois'], 'fluxo_n_original' => $c['fluxo_n_original'], 'fluxo_n_pago' => $c['fluxo_n_pago'], 'fluxo_n_residual' => $c['fluxo_n_residual'],
                'created_at' => now(), 'updated_at' => now()]);
        }
        $parcial = array_filter($calc, function ($c) { return bccomp($c['saldo_depois'], '0.00', 2) > 0; });
        $this->registrar_auditoria($empId, 'FIN: BAIXA REGISTRADA (SOMBRA)', null, ['chave' => $chave, 'origem' => $origemTipo, 'valor_total' => $soma['valor_total'], 'parcelas' => array_keys($calc), 'parciais' => array_keys($parcial)], $obs, $bid, 'registro');
        return ['baixa_id' => $bid, 'repetida' => false, 'valor_total' => $soma['valor_total'], 'parciais' => array_keys($parcial),
            'message' => 'Baixa ' . $bid . ' registrada em modo sombra: R$ ' . $soma['valor_total'] . ' em ' . count($calc) . ' parcela(s)' . ($parcial ? ', ' . count($parcial) . ' com saldo' : '') . '. O fluxo não foi alterado.'];
    }

    /** Extrato de baixas de uma parcela (só leitura). */
    public function extrato(int $empId, int $parcelaId): array
    {
        $this->exigir('fin_baixa_ver');
        $this->empAcesso($empId);
        $db = $this->db();
        $p = $db->table('fin_receber_parcelas as p')->join('fin_receber as r', 'r.id', '=', 'p.receber_id')->where('p.id', $parcelaId)->where('r.emp_id', $empId)->first(['p.*']);
        if (!$p) { throw new TerrenoException('Parcela não encontrada neste empreendimento.', 404); }
        $vs = $db->table('fin_baixas_vinculos as v')->join('fin_baixas as b', 'b.id', '=', 'v.baixa_id')->where('v.parcela_id', $parcelaId)->orderBy('v.id')
            ->get(['v.*', 'b.chave', 'b.data_pagamento', 'b.situacao as baixa_situacao', 'b.origem_tipo']);
        $ativo = $this->principalAtivo($db, $parcelaId);
        return ['parcela' => $p, 'baixas' => $vs->all(), 'principal_baixado' => $ativo, 'saldo_principal' => bcsub($this->dec($p->valor_devido), $ativo, 2), 'total_recebido' => $this->totalAtivo($db, $parcelaId)];
    }

    /** Confere a sombra: integridade das baixas e concordância com o que o Comercial espelha. Só leitura. */
    public function conferir(int $empId, ?int $contratoId = null): array
    {
        $this->exigir('fin_baixa_ver');
        $this->empAcesso($empId);
        $db = $this->db(); $div = [];
        $ps = $db->table('fin_receber_parcelas as p')->join('fin_receber as r', 'r.id', '=', 'p.receber_id')->where('r.emp_id', $empId)->when($contratoId, function ($q) use ($contratoId) { $q->where('r.contrato_id', $contratoId); })->get(['p.*']);
        foreach ($ps as $p) {
            $pid = (int) $p->id; $ativo = $this->principalAtivo($db, $pid); $tot = $this->totalAtivo($db, $pid);
            if (bccomp($ativo, $this->dec($p->valor_devido), 2) > 0) { $div[] = ['gravidade' => 'ERRO', 'tipo' => 'PRINCIPAL_EXCEDE_DEVIDO', 'parcela_id' => $pid, 'detalhe' => 'Principal baixado ' . $ativo . ' maior que o devido ' . $this->dec($p->valor_devido) . '.']; }
            $temBaixa = $db->table('fin_baixas_vinculos')->where('parcela_id', $pid)->exists();
            if ($temBaixa && bccomp($tot, $this->dec($p->valor_quitado), 2) !== 0) { $div[] = ['gravidade' => 'AVISO', 'tipo' => 'QUITADO_DIVERGE_SOMBRA', 'parcela_id' => $pid, 'detalhe' => 'Recebido na sombra ' . $tot . ' e quitado espelhado do Comercial ' . $this->dec($p->valor_quitado) . ' (esperado enquanto o legado é o dono da baixa).']; }
            if (!$temBaixa && bccomp($this->dec($p->valor_quitado), '0.00', 2) > 0) { $div[] = ['gravidade' => 'AVISO', 'tipo' => 'QUITADO_SEM_BAIXA_SOMBRA', 'parcela_id' => $pid, 'detalhe' => 'Parcela com ' . $this->dec($p->valor_quitado) . ' quitado e nenhuma baixa na sombra. Rode a captura do legado.']; }
        }
        $ids = $ps->pluck('id')->all();
        if ($ids) {
            foreach ($db->table('fin_baixas as b')->join('fin_baixas_vinculos as v', 'v.baixa_id', '=', 'b.id')->whereIn('v.parcela_id', $ids)->groupBy('b.id', 'b.valor_total', 'b.situacao', 'b.tipo')
                ->get(['b.id', 'b.valor_total', 'b.situacao', 'b.tipo', \Illuminate\Support\Facades\DB::raw('SUM(v.valor_total) as soma')]) as $b) {
                if (bccomp($this->dec($b->valor_total), $this->dec($b->soma), 2) !== 0) { $div[] = ['gravidade' => 'ERRO', 'tipo' => 'TOTAL_DIVERGE_VINCULOS', 'baixa_id' => (int) $b->id, 'detalhe' => 'Total da baixa ' . $this->dec($b->valor_total) . ' e soma dos vínculos ' . $this->dec($b->soma) . '.']; }
            }
            foreach ($db->table('fin_baixas_vinculos as v')->join('fin_baixas as b', 'b.id', '=', 'v.baixa_id')->whereIn('v.parcela_id', $ids)->where('v.tipo', 'BAIXA')
                ->whereRaw('(b.situacao = ? and v.ativo is null) or (b.situacao = ? and v.ativo = 1)', ['CONFIRMADA', 'ESTORNADA'])->get(['v.id', 'v.baixa_id']) as $v) {
                $div[] = ['gravidade' => 'ERRO', 'tipo' => 'VINCULO_INCONSISTENTE', 'baixa_id' => (int) $v->baixa_id, 'detalhe' => 'Vínculo ' . $v->id . ' não concorda com a situação da baixa.'];
            }
        }
        return ['ok' => !array_filter($div, function ($d) { return $d['gravidade'] === 'ERRO'; }), 'parcelas' => $ps->count(), 'divergencias' => $div];
    }

    // ------------------------------------------------------------------ apoio

    private function linhaBaixa(string $chave, string $tipo, ?int $origemId, string $origemTipo, int $empId, string $data, array $s, ?string $obs): array
    {
        return ['chave' => $chave, 'tipo' => $tipo, 'baixa_origem_id' => $origemId, 'modo' => 'SOMBRA', 'origem_tipo' => $origemTipo, 'emp_id' => $empId, 'data_pagamento' => $data,
            'principal' => $s['principal'], 'correcao' => $s['correcao'], 'juros' => $s['juros'], 'multa' => $s['multa'], 'desconto' => $s['desconto'], 'nao_decomposto' => $s['nao_decomposto'], 'valor_total' => $s['valor_total'],
            'situacao' => 'CONFIRMADA', 'justificativa' => $obs, 'versao' => 1, 'usuario_id' => Auth::id(), 'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()];
    }

    /** Soma dos componentes dos vínculos (objetos ou linhas) com 2 casas. */
    private function somar($vs): array
    {
        $s = ['principal' => '0.00', 'correcao' => '0.00', 'juros' => '0.00', 'multa' => '0.00', 'desconto' => '0.00', 'nao_decomposto' => '0.00', 'valor_total' => '0.00'];
        foreach ($vs as $v) { foreach (array_keys($s) as $k) { $s[$k] = bcadd($s[$k], $this->dec($v->$k ?? 0), 2); } }
        return $s;
    }

    private function total(array $x): string
    {
        return bcsub(bcadd(bcadd(bcadd(bcadd($x['principal'], $x['correcao'], 2), $x['juros'], 2), $x['multa'], 2), $x['nao_decomposto'], 2), $x['desconto'], 2);
    }

    private function principalAtivo($db, int $parcelaId): string
    {
        return $this->dec($db->table('fin_baixas_vinculos')->where('parcela_id', $parcelaId)->where('ativo', 1)->sum('principal'));
    }

    private function totalAtivo($db, int $parcelaId): string
    {
        return $this->dec($db->table('fin_baixas_vinculos')->where('parcela_id', $parcelaId)->where('ativo', 1)->sum('valor_total'));
    }

    private function chave($c): string
    {
        $c = trim((string) $c);
        if (!preg_match('/^[A-Za-z0-9:._-]{6,70}$/', $c)) { throw new TerrenoException('Informe a chave da operação (6 a 70 caracteres: letras, números e : . _ -). Ela impede gravar a mesma baixa duas vezes.'); }
        return 'BX:' . $c;
    }

    private function registrar_auditoria(int $empId, string $acao, $antes, $depois, ?string $just, int $baixaId, string $origem): void
    {
        $this->registrar($empId, $acao, $antes, $depois, $just, null, null, 'FIN_BAIXA', $baixaId, 'FIN_BAIXA:' . $origem);
    }

    private function dec($v): string
    {
        return number_format(round((float) $v, 2), 2, '.', '');
    }
}
