<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Atividades da execução (nascidas da linha de base vigente): local (obra, bloco, pavimento, unidade, área comum), responsável e
 * projeto (disciplina) que a libera. Só atividade LIBERADA — com projeto de versão aprovada e responsável — poderá receber
 * execução (apontamentos, nas próximas etapas). As datas e quantidades da linha de base nunca são editadas aqui.
 */
class ExeAtividadeService extends ExeBase
{
    private function atividade(int $empId, int $aid, bool $lock = false)
    {
        $q = $this->db()->table('exe_atividades')->where('id', $aid)->where('emp_id', $empId);
        $a = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$a) { throw new TerrenoException('Atividade não encontrada.', 404); }
        $lb = $this->db()->table('exe_linhas_base')->where('id', $a->linha_base_id)->first();
        if (!$lb || $lb->situacao !== 'VIGENTE') { throw new TerrenoException('A atividade pertence a uma linha de base superada e não pode ser alterada.'); }
        return $a;
    }

    private function idUsuarioDaBase(int $uid): ?string
    {
        $base = (string) session('base');
        return \Illuminate\Support\Facades\DB::connection(config('database.default'))->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
            ->where('bases.base', $base)->where('users.id', $uid)->value('users.name');
    }

    /** Versão APROVADA do projeto (disciplina), ou null. */
    public function versaoAprovada(int $projetoId)
    {
        return $this->db()->table('emp_projeto_versoes')->where('projeto_id', $projetoId)->where('status', config('execucao.status_versao_liberada'))->orderByDesc('id')->first();
    }

    public function salvar(int $empId, int $aid, array $in): int
    {
        $this->exigir('planejar');
        return $this->tx(function () use ($empId, $aid, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $a = $this->atividade($empId, $aid, true);
            if (!in_array($a->situacao, config('execucao.atividade_editavel'), true)) { throw new TerrenoException('Atividade ' . (config('execucao.situacoes_atividade')[$a->situacao] ?? $a->situacao) . ' não aceita alterações.'); }
            if ((int) ($in['versao'] ?? 0) !== (int) $a->versao) { throw new TerrenoException('A atividade foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            $erros = []; $d = [];
            $lt = (string) ($in['local_tipo'] ?? $a->local_tipo);
            if (!isset(config('execucao.tipos_local')[$lt])) { $erros[] = 'Tipo de local inválido.'; }
            $d['local_tipo'] = $lt;
            $eid = ($in['estrutura_id'] ?? '') !== '' ? (int) $in['estrutura_id'] : null;
            $uid = ($in['unidade_id'] ?? '') !== '' ? (int) $in['unidade_id'] : null;
            if ($eid && !$db->table('emp_estrutura')->where('id', $eid)->where('emp_id', $empId)->exists()) { $erros[] = 'Bloco/pavimento não pertence a este empreendimento.'; }
            if ($uid) {
                $un = $db->table('emp_unidades')->where('id', $uid)->where('emp_id', $empId)->first();
                if (!$un) { $erros[] = 'Unidade não pertence a este empreendimento.'; } elseif (!$eid) { $eid = $un->estrutura_id ?: null; }
            }
            if ($lt === 'UNIDADE' && !$uid) { $erros[] = 'Informe a unidade.'; }
            if (in_array($lt, ['BLOCO', 'PAVIMENTO'], true) && !$eid) { $erros[] = 'Informe o bloco ou pavimento.'; }
            if ($lt !== 'UNIDADE') { $uid = null; }
            $d['estrutura_id'] = $eid; $d['unidade_id'] = $uid;
            $d['local_descricao'] = $this->txt($in['local_descricao'] ?? '', 200);
            $rid = ($in['responsavel_id'] ?? '') !== '' ? (int) $in['responsavel_id'] : null;
            if ($rid) { $nome = $this->idUsuarioDaBase($rid); if (!$nome) { $erros[] = 'Responsável inválido para esta empresa.'; } else { $d['responsavel'] = $nome; } } else { $d['responsavel'] = null; }
            $d['responsavel_id'] = $rid;
            $pid = ($in['projeto_id'] ?? '') !== '' ? (int) $in['projeto_id'] : null;
            if ($pid && !$db->table('emp_projetos')->where('id', $pid)->where('emp_id', $empId)->exists()) { $erros[] = 'Projeto não pertence a este empreendimento.'; }
            $d['projeto_id'] = $pid;
            $d['observacao'] = $this->txt($in['observacao'] ?? '', 1000);
            if ($erros) { throw new TerrenoException($erros); }
            $volta = $a->situacao === 'LIBERADA' && ((int) $a->projeto_id !== (int) $pid || (int) $a->responsavel_id !== (int) $rid);
            if ($volta) { $d += ['situacao' => 'PLANEJADA', 'projeto_versao_id' => null, 'liberada_por_id' => null, 'liberada_por' => null, 'liberada_em' => null]; }
            $db->table('exe_atividades')->where('id', $aid)->update($d + ['versao' => (int) $a->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, $volta ? 'ATIVIDADE ALTERADA — LIBERAÇÃO REVOGADA' : 'ATIVIDADE ALTERADA', array_intersect_key((array) $a, $d), $d, null, null, null, 'ATIVIDADE', $aid);
            return $aid;
        });
    }

    /** acao: liberar | revogar | cancelar. */
    public function acao(int $empId, int $aid, string $acao, array $in): array
    {
        $perm = ['liberar' => 'liberar_atividade', 'revogar' => 'liberar_atividade', 'cancelar' => 'cancelar_atividade'][$acao] ?? null;
        if (!$perm) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm);
        return $this->tx(function () use ($empId, $aid, $acao, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $a = $this->atividade($empId, $aid, true); $just = $this->txt($in['justificativa'] ?? '', 500);
            $rot = config('execucao.situacoes_atividade');
            if ((int) ($in['versao'] ?? 0) !== (int) $a->versao) { throw new TerrenoException('A atividade foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            if ($acao === 'liberar') {
                if (!in_array($a->situacao, config('execucao.atividade_liberavel'), true)) { throw new TerrenoException('Só atividade planejada pode ser liberada (está ' . mb_strtolower($rot[$a->situacao] ?? $a->situacao) . ').'); }
                $erros = [];
                if (!$a->responsavel_id) { $erros[] = 'Defina o responsável pela atividade.'; }
                $vid = null;
                if (config('execucao.projeto_obrigatorio')) {
                    if (!$a->projeto_id) { $erros[] = 'Vincule o projeto (disciplina) que libera esta atividade.'; }
                    else {
                        $v = $this->versaoAprovada((int) $a->projeto_id);
                        if (!$v) { $p = $db->table('emp_projetos')->where('id', $a->projeto_id)->value('disciplina'); $erros[] = 'O projeto "' . $p . '" não tem versão aprovada: a execução não pode ser liberada.'; } else { $vid = (int) $v->id; }
                    }
                }
                if ($erros) { throw new TerrenoException($erros); }
                $db->table('exe_atividades')->where('id', $aid)->update(['situacao' => 'LIBERADA', 'projeto_versao_id' => $vid, 'liberada_por_id' => auth()->id(), 'liberada_por' => $this->usuario(), 'liberada_em' => now(), 'versao' => (int) $a->versao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'ATIVIDADE LIBERADA PARA EXECUÇÃO', ['situacao' => $a->situacao], ['situacao' => 'LIBERADA', 'projeto_versao_id' => $vid], $just, null, null, 'ATIVIDADE', $aid);
                return ['message' => 'Atividade ' . $a->codigo . ' liberada para execução.'];
            }
            if ($acao === 'revogar') {
                if ($a->situacao !== 'LIBERADA') { throw new TerrenoException('Só atividade liberada pode ter a liberação revogada.'); }
                if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe a justificativa (mín. 10 caracteres).'); }
                $db->table('exe_atividades')->where('id', $aid)->update(['situacao' => 'PLANEJADA', 'projeto_versao_id' => null, 'liberada_por_id' => null, 'liberada_por' => null, 'liberada_em' => null, 'versao' => (int) $a->versao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'ATIVIDADE: LIBERAÇÃO REVOGADA', ['situacao' => 'LIBERADA'], ['situacao' => 'PLANEJADA'], $just, null, null, 'ATIVIDADE', $aid);
                return ['message' => 'Liberação revogada: a atividade voltou a planejada.'];
            }
            if (!in_array($a->situacao, ['PLANEJADA', 'LIBERADA'], true)) { throw new TerrenoException('Atividade ' . mb_strtolower($rot[$a->situacao] ?? $a->situacao) . ' não pode ser cancelada.'); }
            if (mb_strlen((string) $just) < 10) { throw new TerrenoException('Informe a justificativa do cancelamento (mín. 10 caracteres).'); }
            $db->table('exe_atividades')->where('id', $aid)->update(['situacao' => 'CANCELADA', 'versao' => (int) $a->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'ATIVIDADE CANCELADA', ['situacao' => $a->situacao], ['situacao' => 'CANCELADA'], $just, null, null, 'ATIVIDADE', $aid);
            return ['message' => 'Atividade cancelada.'];
        });
    }
}
