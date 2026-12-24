<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Alocação de equipes e equipamentos às atividades liberadas, por período. Regras: atividade planejável (liberada ou em execução)
 * da linha de base vigente; recurso ativo; equipe não passa do efetivo no mesmo dia (soma das alocações sobrepostas); equipamento
 * não é alocado em dois lugares ao mesmo tempo nem durante indisponibilidade; fornecedor da terceirizada/locado precisa estar regular.
 */
class ExeAlocacaoService extends ExeBase
{
    public function listar(int $empId): array
    {
        $db = $this->db(); $ind = $db->table('exe_equip_indisponibilidades')->where('emp_id', $empId)->get();
        return array_map(function ($a) use ($ind) {
            $a->conflito = false;
            if ($a->situacao === 'ATIVA' && $a->recurso === 'EQUIPAMENTO') { foreach ($ind as $i) { if ((int) $i->equipamento_id === (int) $a->equipamento_id && $i->inicio <= $a->fim && ($i->fim === null || $i->fim >= $a->inicio)) { $a->conflito = true; } } }
            return $a;
        }, $db->table('exe_alocacoes')->where('emp_id', $empId)->orderByRaw("FIELD(situacao,'ATIVA','ENCERRADA','CANCELADA')")->orderBy('inicio')->orderBy('id')->get()->all());
    }

    public function alocar(int $empId, array $in): int
    {
        $this->exigir('alocar_recursos');
        return $this->tx(function () use ($empId, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $erros = [];
            $a = $db->table('exe_atividades')->where('id', (int) ($in['atividade_id'] ?? 0))->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$a) { throw new TerrenoException('Atividade não encontrada.', 404); }
            $lb = $db->table('exe_linhas_base')->where('id', $a->linha_base_id)->first();
            if (!$lb || $lb->situacao !== 'VIGENTE') { $erros[] = 'A atividade pertence a uma linha de base superada.'; }
            if (!in_array($a->situacao, config('execucao.atividade_planejavel'), true)) { $erros[] = 'Só atividade liberada ou em execução recebe recursos (a atividade está ' . mb_strtolower(config('execucao.situacoes_atividade')[$a->situacao] ?? $a->situacao) . ').'; }
            $rec = (string) ($in['recurso'] ?? ''); if (!in_array($rec, ['EQUIPE', 'EQUIPAMENTO'], true)) { throw new TerrenoException('Informe se o recurso é equipe ou equipamento.'); }
            $ini = (string) ($in['inicio'] ?? ''); $fim = (string) ($in['fim'] ?? '');
            if (!$this->dataValida($ini) || !$this->dataValida($fim)) { $erros[] = 'Informe o período (início e fim válidos).'; } elseif ($fim < $ini) { $erros[] = 'O fim não pode ser anterior ao início.'; }
            $h = ($in['horas_dia'] ?? '') !== '' ? round($this->num($in['horas_dia']), 2) : 8.0; if ($h <= 0 || $h > 24) { $erros[] = 'Horas por dia deve ficar entre 0 e 24.'; }
            $qtd = ($in['quantidade'] ?? '') !== '' ? (int) $in['quantidade'] : 1; $eid = null; $qid = null;
            if ($erros) { throw new TerrenoException($erros); }
            if ($rec === 'EQUIPE') {
                $q = $db->table('exe_equipes')->where('id', (int) ($in['equipe_id'] ?? 0))->where('emp_id', $empId)->lockForUpdate()->first();
                if (!$q) { throw new TerrenoException('Equipe não encontrada.'); }
                if (!$q->ativa) { $erros[] = 'A equipe está inativa.'; }
                if ($qtd < 1 || $qtd > (int) $q->efetivo) { $erros[] = 'A quantidade de pessoas deve ficar entre 1 e o efetivo da equipe (' . $q->efetivo . ').'; }
                if ($q->tipo === 'TERCEIRIZADA' && $q->fornecedor_cli) { foreach (app(\App\Services\Suprimentos\SupFornecedorService::class)->pendencias((int) $q->fornecedor_cli) as $m) { $erros[] = $m; } }
                if (!$erros) {
                    $outros = (int) $db->table('exe_alocacoes')->where('equipe_id', $q->id)->where('situacao', 'ATIVA')->where('inicio', '<=', $fim)->where('fim', '>=', $ini)->sum('quantidade');
                    if ($outros + $qtd > (int) $q->efetivo) { $erros[] = 'A equipe ' . $q->nome . ' ficaria com ' . ($outros + $qtd) . ' pessoas alocadas no período (efetivo ' . $q->efetivo . ').'; }
                }
                $qid = (int) $q->id;
            } else {
                $q = $db->table('exe_equipamentos')->where('id', (int) ($in['equipamento_id'] ?? 0))->where('emp_id', $empId)->lockForUpdate()->first();
                if (!$q) { throw new TerrenoException('Equipamento não encontrado.'); }
                if (!$q->ativo) { $erros[] = 'O equipamento está inativo.'; }
                $qtd = 1;
                if ($q->posse === 'LOCADO' && $q->fornecedor_cli) { foreach (app(\App\Services\Suprimentos\SupFornecedorService::class)->pendencias((int) $q->fornecedor_cli) as $m) { $erros[] = $m; } }
                if ($db->table('exe_equip_indisponibilidades')->where('equipamento_id', $q->id)->where('inicio', '<=', $fim)->where(function ($w) use ($ini) { $w->whereNull('fim')->orWhere('fim', '>=', $ini); })->exists()) { $erros[] = 'O equipamento ' . $q->nome . ' está indisponível no período.'; }
                if ($db->table('exe_alocacoes')->where('equipamento_id', $q->id)->where('situacao', 'ATIVA')->where('inicio', '<=', $fim)->where('fim', '>=', $ini)->exists()) { $erros[] = 'O equipamento ' . $q->nome . ' já está alocado em outra atividade no período.'; }
                $eid = (int) $q->id;
            }
            if ($erros) { throw new TerrenoException($erros); }
            $id = (int) $db->table('exe_alocacoes')->insertGetId(['emp_id' => $empId, 'atividade_id' => $a->id, 'recurso' => $rec, 'equipe_id' => $qid, 'equipamento_id' => $eid, 'inicio' => $ini, 'fim' => $fim, 'quantidade' => $qtd, 'horas_dia' => $h, 'jornada' => $this->txt($in['jornada'] ?? '', 20), 'situacao' => 'ATIVA', 'criada_por_id' => auth()->id(), 'criada_por' => $this->usuario(), 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'RECURSO ALOCADO', null, ['atividade' => $a->codigo, 'recurso' => $rec, 'nome' => $q->nome, 'inicio' => $ini, 'fim' => $fim, 'quantidade' => $qtd], null, null, null, 'ALOCACAO', $id);
            return $id;
        });
    }

    /** acao: encerrar (fim efetivo, opcional) | cancelar (justificativa). */
    public function acao(int $empId, int $id, string $acao, array $in): array
    {
        if (!in_array($acao, ['encerrar', 'cancelar'], true)) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir('alocar_recursos');
        return $this->tx(function () use ($empId, $id, $acao, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $a = $db->table('exe_alocacoes')->where('id', $id)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$a) { throw new TerrenoException('Alocação não encontrada.', 404); }
            if ($a->situacao !== 'ATIVA') { throw new TerrenoException('Só alocação ativa pode ser alterada.'); }
            if ((int) ($in['versao'] ?? 0) !== (int) $a->versao) { throw new TerrenoException('A alocação foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            $mot = $this->txt($in['justificativa'] ?? '', 300); $upd = ['versao' => (int) $a->versao + 1, 'updated_at' => now()];
            if ($acao === 'cancelar') {
                if (mb_strlen((string) $mot) < 10) { throw new TerrenoException('Informe a justificativa do cancelamento (mín. 10 caracteres).'); }
                $upd += ['situacao' => 'CANCELADA', 'motivo' => $mot];
            } else {
                $fim = ($in['fim'] ?? '') !== '' ? (string) $in['fim'] : min(date('Y-m-d'), $a->fim);
                if (!$this->dataValida($fim) || $fim < $a->inicio || $fim > $a->fim) { throw new TerrenoException('O fim efetivo deve estar dentro do período da alocação.'); }
                $upd += ['situacao' => 'ENCERRADA', 'fim' => $fim, 'motivo' => $mot];
            }
            $db->table('exe_alocacoes')->where('id', $id)->update($upd);
            $this->registrar($empId, $acao === 'cancelar' ? 'ALOCAÇÃO CANCELADA' : 'ALOCAÇÃO ENCERRADA', ['situacao' => 'ATIVA', 'fim' => $a->fim], ['situacao' => $upd['situacao'], 'fim' => $upd['fim'] ?? $a->fim], $mot, null, null, 'ALOCACAO', $id);
            return ['message' => $acao === 'cancelar' ? 'Alocação cancelada.' : 'Alocação encerrada.'];
        });
    }
}
