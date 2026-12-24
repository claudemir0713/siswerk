<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;

/**
 * Comissões do contrato (a previsão nasce na ativação, Etapa 4). A comissão é LIBERADA em proporção ao que o cliente
 * efetivamente pagou (recebido ÷ total financeiro, sem a permuta nem as parcelas substituídas) e rateada entre os
 * beneficiários. O pagamento segue SOLICITADO -> APROVADO -> PAGO, com segregação de funções, e só pode usar o que está
 * liberado e ainda não pago. Pagamento indevido é corrigido por ESTORNO (nunca por exclusão). O recálculo desconta os
 * descontos das renegociações aplicadas (Etapa 7) e não pode ficar abaixo do que já foi pago.
 */
class ComComissaoService extends ComBase
{
    private function comissao(int $empId, int $cid, bool $lock = false)
    {
        $q = $this->db()->table('com_comissoes')->where('contrato_id', $cid)->where('emp_id', $empId);
        $x = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$x) { throw new TerrenoException('Comissão não encontrada para o contrato.', 404); }
        return $x;
    }

    /** Valores atuais da comissão: liberado, por beneficiário (rateio, pago, reservado, disponível). */
    public function posicao($c): array
    {
        $db = $this->db();
        $q = $db->table('com_recebiveis')->where('contrato_id', $c->contrato_id)->where('situacao', '<>', 'SUBSTITUIDA')->where('tipo', '<>', 'PERMUTA');
        $total = (float) (clone $q)->sum('valor_original'); $rec = (float) (clone $q)->sum('valor_recebido');
        $razao = $total > 0.004 ? min(1.0, $rec / $total) : 0.0;
        $prev = (float) $c->valor_previsto; $lib = round($prev * $razao, 2);
        $bs = $db->table('com_comissao_beneficiarios')->where('comissao_id', $c->id)->orderBy('id')->get();
        $pg = $db->table('com_comissao_pagamentos')->where('comissao_id', $c->id)->get()->groupBy('beneficiario_id');
        $out = []; $acum = 0.0; $n = count($bs); $i = 0;
        foreach ($bs as $b) {
            $i++; $share = $i === $n ? round($lib - $acum, 2) : round($lib * (float) $b->percentual / 100, 2); $acum += $share;
            $pago = 0.0; $res = 0.0;
            foreach ($pg[$b->id] ?? [] as $p) {
                if ($p->tipo === 'PAGAMENTO' && $p->situacao === 'PAGO') { $pago += (float) $p->valor; }
                elseif ($p->tipo === 'ESTORNO' && $p->situacao === 'PAGO') { $pago -= (float) $p->valor; }
                elseif ($p->tipo === 'PAGAMENTO' && in_array($p->situacao, ['SOLICITADO', 'APROVADO'], true)) { $res += (float) $p->valor; }
            }
            $prevB = round($prev * (float) $b->percentual / 100, 2);
            $out[] = ['id' => (int) $b->id, 'tipo' => $b->tipo, 'nome' => $b->nome, 'documento' => $b->documento, 'percentual' => (float) $b->percentual, 'previsto' => $prevB, 'liberado' => $share, 'pago' => round($pago, 2), 'reservado' => round($res, 2), 'disponivel' => round(max(0, $share - $pago - $res), 2)];
        }
        $pagoTot = array_sum(array_column($out, 'pago'));
        return ['total_financeiro' => round($total, 2), 'recebido' => round($rec, 2), 'razao_pct' => round($razao * 100, 4), 'previsto' => round($prev, 2), 'liberado' => $lib, 'pago' => round($pagoTot, 2), 'a_liberar' => round($prev - $lib, 2), 'beneficiarios' => $out];
    }

    private function situacao($c): string
    {
        $p = $this->posicao($c);
        if ($p['previsto'] > 0.004 && $p['pago'] + 0.004 >= $p['previsto']) { return 'PAGA'; }
        return $p['liberado'] > 0.004 ? 'LIBERADA' : 'PREVISTA';
    }

    private function atualizarSituacao(int $comId): void
    {
        $c = $this->db()->table('com_comissoes')->where('id', $comId)->first();
        $s = $this->situacao($c);
        if ($s !== $c->situacao) { $this->db()->table('com_comissoes')->where('id', $comId)->update(['situacao' => $s, 'updated_at' => now()]); }
    }

    public function beneficiarios(int $empId, int $cid, array $lista): void
    {
        $this->exigir('comissionar');
        $this->tx(function () use ($empId, $cid, $lista) {
            $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial');
            $c = $this->comissao($empId, $cid, true);
            if ($db->table('com_comissao_pagamentos')->where('comissao_id', $c->id)->where('situacao', '<>', 'CANCELADO')->exists()) { throw new TerrenoException('Já existe pagamento (solicitado, aprovado ou pago): o rateio não pode mais ser alterado. Cancele os pagamentos pendentes ou estorne os pagos.'); }
            $erros = []; $soma = 0.0; $rows = [];
            foreach ($lista as $i => $b) {
                $tipo = (string) ($b['tipo'] ?? ''); $nome = $this->txt($b['nome'] ?? '', 120); $pct = $this->num($b['percentual'] ?? 0); $n = $i + 1;
                if (!isset($cfg['tipos_beneficiario'][$tipo])) { $erros[] = "Beneficiário $n: tipo inválido."; }
                if (!$nome) { $erros[] = "Beneficiário $n: informe o nome."; }
                if ($pct <= 0 || $pct > 100) { $erros[] = "Beneficiário $n: percentual entre 0,01 e 100."; }
                $soma += $pct; $rows[] = ['comissao_id' => $c->id, 'tipo' => $tipo, 'nome' => $nome, 'documento' => $this->txt($b['documento'] ?? '', 20), 'percentual' => round($pct, 4), 'created_at' => now(), 'updated_at' => now()];
            }
            if (!$rows) { $erros[] = 'Informe ao menos um beneficiário.'; }
            if ($rows && abs($soma - 100) > 0.0001) { $erros[] = 'O rateio deve somar 100% (soma atual: ' . number_format($soma, 4, ',', '.') . '%).'; }
            if ($erros) { throw new TerrenoException($erros); }
            $ant = $db->table('com_comissao_beneficiarios')->where('comissao_id', $c->id)->get(['tipo', 'nome', 'documento', 'percentual'])->all();
            $db->table('com_comissao_beneficiarios')->where('comissao_id', $c->id)->delete();
            $db->table('com_comissao_beneficiarios')->insert($rows);
            $db->table('com_comissoes')->where('id', $c->id)->update(['versao' => (int) $c->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'COMISSÃO: RATEIO DEFINIDO', $ant, array_map(function ($r) { return array_intersect_key($r, array_flip(['tipo', 'nome', 'documento', 'percentual'])); }, $rows), null, null, null, 'COMISSAO', (int) $c->id);
        });
    }

    public function recalcular(int $empId, int $cid, string $justificativa): array
    {
        $this->exigir('comissionar');
        return $this->tx(function () use ($empId, $cid, $justificativa) {
            $this->empAcesso($empId);
            $db = $this->db();
            if (mb_strlen(trim($justificativa)) < 10) { throw new TerrenoException('Informe a justificativa do recálculo (mínimo de 10 caracteres).'); }
            $c = $this->comissao($empId, $cid, true);
            $baseOrig = $c->base_original !== null ? (float) $c->base_original : (float) $c->base_valor;
            $desc = (float) $db->table('com_renegociacoes')->where('contrato_id', $cid)->where('situacao', 'APLICADA')->sum('desconto');
            $base = round($baseOrig - $desc, 2); $prev = round($base * (float) $c->percentual / 100, 2);
            $pagoLiq = $this->posicao($c)['pago'];
            if ($prev + 0.004 < $pagoLiq) { throw new TerrenoException('A nova comissão (R$ ' . number_format($prev, 2, ',', '.') . ') ficaria abaixo do que já foi pago (R$ ' . number_format($pagoLiq, 2, ',', '.') . '). Registre o estorno antes de recalcular.'); }
            if (abs($base - (float) $c->base_valor) < 0.004 && $c->base_original !== null) { return ['message' => 'Nada a recalcular: a base já considera os descontos das renegociações aplicadas.']; }
            $regra = json_decode((string) $c->regra, true) ?: []; $regra['recalculo'] = ['base_original' => $baseOrig, 'descontos_renegociacao' => $desc, 'em' => date('Y-m-d H:i:s')];
            $db->table('com_comissoes')->where('id', $c->id)->update(['base_original' => $baseOrig, 'base_valor' => $base, 'valor_previsto' => $prev, 'regra' => json_encode($regra, JSON_UNESCAPED_UNICODE), 'versao' => (int) $c->versao + 1, 'recalculada_em' => now(), 'updated_at' => now()]);
            $this->atualizarSituacao((int) $c->id);
            $this->registrar($empId, 'COMISSÃO: RECALCULADA', ['base' => (float) $c->base_valor, 'previsto' => (float) $c->valor_previsto], ['base' => $base, 'previsto' => $prev, 'descontos_renegociacao' => $desc], trim($justificativa), null, null, 'COMISSAO', (int) $c->id);
            return ['message' => 'Comissão recalculada: base R$ ' . number_format($base, 2, ',', '.') . ', previsto R$ ' . number_format($prev, 2, ',', '.') . '.'];
        });
    }

    public function solicitar(int $empId, int $cid, array $in): int
    {
        $this->exigir('comissionar');
        return $this->tx(function () use ($empId, $cid, $in) {
            $this->empAcesso($empId);
            $db = $this->db();
            $c = $this->comissao($empId, $cid, true);
            $ct = $db->table('com_contratos')->where('id', $cid)->value('situacao');
            if ($ct !== 'ATIVO') { throw new TerrenoException('Só se paga comissão de contrato ativo.'); }
            $pos = $this->posicao($c); $b = null;
            foreach ($pos['beneficiarios'] as $x) { if ($x['id'] === (int) ($in['beneficiario_id'] ?? 0)) { $b = $x; } }
            if (!$b) { throw new TerrenoException('Selecione o beneficiário (defina o rateio antes).'); }
            $v = round($this->num($in['valor'] ?? 0), 2);
            if ($v <= 0) { throw new TerrenoException('Informe o valor do pagamento.'); }
            if ($v - $b['disponivel'] > 0.004) { throw new TerrenoException('O valor excede o disponível para ' . $b['nome'] . ': R$ ' . number_format($b['disponivel'], 2, ',', '.') . ' (liberado R$ ' . number_format($b['liberado'], 2, ',', '.') . ', pago R$ ' . number_format($b['pago'], 2, ',', '.') . ', em andamento R$ ' . number_format($b['reservado'], 2, ',', '.') . '). A comissão só é liberada conforme o cliente paga.'); }
            $id = (int) $db->table('com_comissao_pagamentos')->insertGetId(['comissao_id' => $c->id, 'emp_id' => $empId, 'beneficiario_id' => $b['id'], 'tipo' => 'PAGAMENTO', 'valor' => $v, 'situacao' => 'SOLICITADO', 'motivo' => $this->txt($in['observacao'] ?? '', 500), 'solicitado_por_id' => auth()->id(), 'solicitado_por' => $this->usuario(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'COMISSÃO: PAGAMENTO SOLICITADO', null, ['beneficiario' => $b['nome'], 'valor' => $v], null, null, null, 'COMISSAO', (int) $c->id);
            return $id;
        });
    }

    public function acaoPagamento(int $empId, int $pid, string $acao, array $in = []): array
    {
        $perm = ['aprovar' => 'aprovar_comissao', 'pagar' => 'pagar_comissao', 'cancelar' => 'comissionar', 'estornar' => 'aprovar_comissao'];
        if (!isset($perm[$acao])) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm[$acao]);
        return $this->tx(function () use ($empId, $pid, $acao, $in) {
            $this->empAcesso($empId);
            $db = $this->db(); $cfg = config('comercial'); $uid = (int) auth()->id(); $adm = in_array($uid, config('comercial.administradores', []), true);
            $p = $db->table('com_comissao_pagamentos')->where('id', $pid)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$p) { throw new TerrenoException('Pagamento não encontrado.', 404); }
            $c = $db->table('com_comissoes')->where('id', $p->comissao_id)->lockForUpdate()->first();
            $nomeS = mb_strtolower($cfg['situacoes_pagamento_comissao'][$p->situacao] ?? $p->situacao);
            $up = ['versao' => (int) $p->versao + 1, 'updated_at' => now()]; $just = null; $msg = '';
            $exige = function (array $de) use ($p, $nomeS) { if ($p->tipo !== 'PAGAMENTO' || !in_array($p->situacao, $de, true)) { throw new TerrenoException('O pagamento está ' . $nomeS . ': esta etapa não está disponível.'); } };
            switch ($acao) {
                case 'aprovar':
                    $exige(['SOLICITADO']);
                    if ($cfg['segregacao_aprovacao'] && (int) $p->solicitado_por_id === $uid && !$adm) { throw new TerrenoException('Quem solicitou o pagamento não pode aprová-lo (segregação de funções).'); }
                    if ($db->table('com_contratos')->where('id', $c->contrato_id)->value('situacao') !== 'ATIVO') { throw new TerrenoException('O contrato não está ativo.'); }
                    $b = null; foreach ($this->posicao($c)['beneficiarios'] as $x) { if ($x['id'] === (int) $p->beneficiario_id) { $b = $x; } }
                    if (!$b || $b['liberado'] - $b['pago'] - $b['reservado'] < -0.004) { throw new TerrenoException('O valor liberado para o beneficiário não comporta mais este pagamento (houve mudança no recebimento ou estorno).'); }
                    $up += ['situacao' => 'APROVADO', 'aprovado_por_id' => $uid, 'aprovado_por' => $this->usuario(), 'aprovado_em' => now()]; $hist = 'COMISSÃO: PAGAMENTO APROVADO'; break;
                case 'pagar':
                    $exige(['APROVADO']);
                    if ($cfg['segregacao_aprovacao'] && (int) $p->solicitado_por_id === $uid && !$adm) { throw new TerrenoException('Quem solicitou o pagamento não pode efetivá-lo (segregação de funções).'); }
                    $dt = (string) ($in['pago_em'] ?? ''); $forma = (string) ($in['forma'] ?? ''); $ref = $this->txt($in['referencia'] ?? '', 80);
                    if (!$this->dataValida($dt) || $dt > date('Y-m-d')) { throw new TerrenoException('Informe a data do pagamento (válida e não futura).'); }
                    if (!isset($cfg['formas_pagamento_comissao'][$forma])) { throw new TerrenoException('Informe a forma de pagamento.'); }
                    if (mb_strlen((string) $ref) < 3) { throw new TerrenoException('Informe a referência do pagamento (comprovante, lote ou nº da transferência).'); }
                    $up += ['situacao' => 'PAGO', 'pago_em' => $dt, 'forma' => $forma, 'referencia' => $ref, 'pago_por' => $this->usuario()]; $hist = 'COMISSÃO: PAGAMENTO EFETIVADO'; break;
                case 'cancelar':
                    $exige(['SOLICITADO', 'APROVADO']);
                    $just = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('O cancelamento exige motivo (mínimo de 10 caracteres).'); }
                    $up += ['situacao' => 'CANCELADO', 'motivo' => $just]; $hist = 'COMISSÃO: PAGAMENTO CANCELADO'; break;
                case 'estornar':
                    $exige(['PAGO']);
                    $just = trim((string) ($in['motivo'] ?? '')); if (mb_strlen($just) < 10) { throw new TerrenoException('O estorno exige motivo (mínimo de 10 caracteres).'); }
                    if ($db->table('com_comissao_pagamentos')->where('estorno_de', $p->id)->exists()) { throw new TerrenoException('Este pagamento já foi estornado.'); }
                    $eid = (int) $db->table('com_comissao_pagamentos')->insertGetId(['comissao_id' => $p->comissao_id, 'emp_id' => $empId, 'beneficiario_id' => $p->beneficiario_id, 'tipo' => 'ESTORNO', 'estorno_de' => $p->id, 'valor' => $p->valor, 'situacao' => 'PAGO', 'pago_em' => date('Y-m-d'), 'motivo' => $just, 'solicitado_por_id' => $uid, 'solicitado_por' => $this->usuario(), 'aprovado_por_id' => $uid, 'aprovado_por' => $this->usuario(), 'aprovado_em' => now(), 'pago_por' => $this->usuario(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    $this->atualizarSituacao((int) $c->id);
                    $this->registrar($empId, 'COMISSÃO: PAGAMENTO ESTORNADO', ['pagamento' => (int) $p->id, 'valor' => (float) $p->valor], ['estorno' => $eid], $just, null, null, 'COMISSAO', (int) $c->id);
                    return ['message' => 'Estorno registrado: o valor volta a ficar disponível para novo pagamento.'];
            }
            $db->table('com_comissao_pagamentos')->where('id', $pid)->update($up);
            $this->atualizarSituacao((int) $c->id);
            $this->registrar($empId, $hist, ['situacao' => $p->situacao, 'valor' => (float) $p->valor], array_diff_key($up, ['versao' => 1, 'updated_at' => 1]), $just, null, null, 'COMISSAO', (int) $c->id);
            return ['message' => 'Pagamento atualizado: ' . mb_strtolower($cfg['situacoes_pagamento_comissao'][$up['situacao']]) . '.' . $msg];
        });
    }

    public function listar(int $empId): array
    {
        $db = $this->db();
        $cs = $db->table('com_comissoes as m')->join('com_contratos as c', 'c.id', '=', 'm.contrato_id')->join('emp_unidades as u', 'u.id', '=', 'c.unidade_id')->where('m.emp_id', $empId)->orderByDesc('m.id')->limit(300)->get(['m.*', 'c.numero as contrato_numero', 'c.situacao as contrato_situacao', 'u.numero as unidade_numero']);
        $pg = $db->table('com_comissao_pagamentos')->whereIn('comissao_id', $cs->pluck('id')->all() ?: [0])->orderBy('id')->get()->groupBy('comissao_id');
        foreach ($cs as $c) { $c->posicao = $this->posicao($c); $c->pagamentos = ($pg[$c->id] ?? collect())->values()->all(); }
        return $cs->all();
    }
}
