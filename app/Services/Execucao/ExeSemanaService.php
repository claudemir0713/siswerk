<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Plano semanal (segunda a domingo): compromissos de quantidade por atividade e dia. Só atividade LIBERADA ou EM_EXECUCAO, da
 * linha de base vigente e SEM restrição bloqueadora aberta entra no plano comprometido. A soma dos compromissos de todas as semanas
 * não passa da quantidade prevista da atividade. Comprometer congela a semana (hash); ela é a base do PPC (etapa 5).
 */
class ExeSemanaService extends ExeBase
{
    public static function segunda(string $data): string
    {
        $t = strtotime($data);
        return date('Y-m-d', strtotime('-' . ((int) date('N', $t) - 1) . ' days', $t));
    }

    private function semana(int $empId, int $sid, bool $lock = false)
    {
        $q = $this->db()->table('exe_semanas')->where('id', $sid)->where('emp_id', $empId);
        $s = $lock ? $q->lockForUpdate()->first() : $q->first();
        if (!$s) { throw new TerrenoException('Semana não encontrada.', 404); }
        return $s;
    }

    public function listar(int $empId): array
    {
        $db = $this->db(); $r = [];
        $its = $db->table('exe_semana_itens')->where('emp_id', $empId)->orderBy('dia')->get()->groupBy('semana_id');
        foreach ($db->table('exe_semanas')->where('emp_id', $empId)->orderByDesc('inicio')->get() as $s) {
            $s->itens = ($its[$s->id] ?? collect())->groupBy('atividade_id')->map(function ($g, $aid) {
                return ['atividade_id' => (int) $aid, 'dias' => $g->mapWithKeys(function ($x) { return [$x->dia => (float) $x->qtd_planejada]; })->all(), 'total' => round((float) $g->sum('qtd_planejada'), 4)];
            })->values()->all();
            $r[] = $s;
        }
        return $r;
    }

    public function criar(int $empId, string $data): int
    {
        $this->exigir('planejar_semana');
        return $this->tx(function () use ($empId, $data) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            if (!$this->dataValida($data)) { throw new TerrenoException('Informe uma data válida para a semana.'); }
            $db = $this->db(); $lb = app(ExeLinhaBaseService::class)->vigente($empId);
            if (!$lb) { throw new TerrenoException('Gere a linha de base antes de planejar a semana.'); }
            $ini = self::segunda($data); $fim = date('Y-m-d', strtotime('+6 days', strtotime($ini)));
            if ($db->table('exe_semanas')->where('emp_id', $empId)->where('inicio', $ini)->exists()) { throw new TerrenoException('Já existe plano para a semana de ' . date('d/m/Y', strtotime($ini)) . '.'); }
            $id = (int) $db->table('exe_semanas')->insertGetId(['emp_id' => $empId, 'linha_base_id' => $lb->id, 'inicio' => $ini, 'fim' => $fim, 'situacao' => 'RASCUNHO', 'criada_por_id' => auth()->id(), 'criada_por' => $this->usuario(), 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($empId, 'SEMANA CRIADA', null, ['inicio' => $ini, 'fim' => $fim], null, null, null, 'SEMANA', $id);
            return $id;
        });
    }

    /** Pendências de uma atividade para entrar no plano semanal. */
    public function impedimentos($a, ?int $semanaLinha = null): array
    {
        $p = [];
        if (!in_array($a->situacao, config('execucao.atividade_planejavel'), true)) { $p[] = 'A atividade ' . $a->codigo . ' está ' . mb_strtolower(config('execucao.situacoes_atividade')[$a->situacao] ?? $a->situacao) . ': só atividade liberada entra no plano.'; }
        foreach (app(ExeRestricaoService::class)->bloqueios((int) $a->id) as $r) { $p[] = 'A atividade ' . $a->codigo . ' tem restrição bloqueadora aberta (' . (config('execucao.tipos_restricao')[$r->tipo] ?? $r->tipo) . '): ' . $r->descricao; }
        foreach (app(ExeAlteracaoService::class)->bloqueios((int) $a->id) as $m) { $p[] = $m; }
        return $p;
    }

    private function jaPlanejado(int $atividadeId, int $exceto): float
    {
        return (float) $this->db()->table('exe_semana_itens as i')->join('exe_semanas as s', 's.id', '=', 'i.semana_id')->where('i.atividade_id', $atividadeId)->where('s.id', '<>', $exceto)->sum('i.qtd_planejada');
    }

    private function reconta(int $sid): void
    {
        $n = (int) $this->db()->table('exe_semana_itens')->where('semana_id', $sid)->distinct()->count('atividade_id');
        $this->db()->table('exe_semanas')->where('id', $sid)->update(['itens_qtd' => $n, 'updated_at' => now()]);
    }

    /** $in: atividade_id, d0..d6 (segunda a domingo), versao da semana. Substitui os compromissos da atividade nesta semana. */
    public function salvarItem(int $empId, int $sid, array $in): array
    {
        $this->exigir('planejar_semana');
        return $this->tx(function () use ($empId, $sid, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $s = $this->semana($empId, $sid, true);
            if ($s->situacao !== 'RASCUNHO') { throw new TerrenoException('Só semana em elaboração aceita alterações.'); }
            if ((int) ($in['versao'] ?? 0) !== (int) $s->versao) { throw new TerrenoException('A semana foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            $a = $db->table('exe_atividades')->where('id', (int) ($in['atividade_id'] ?? 0))->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$a) { throw new TerrenoException('Atividade não encontrada.', 404); }
            $lb = $db->table('exe_linhas_base')->where('id', $a->linha_base_id)->first();
            if (!$lb || $lb->situacao !== 'VIGENTE') { throw new TerrenoException('A atividade pertence a uma linha de base superada.'); }
            $dias = []; $tot = 0.0; $erros = [];
            for ($i = 0; $i < 7; $i++) {
                $v = $in['d' . $i] ?? ''; if ($v === '' || $v === null) { continue; }
                $q = round($this->num($v), 4);
                if ($q < 0) { $erros[] = 'Quantidade negativa não é permitida.'; continue; }
                if ($q > 0) { $dias[date('Y-m-d', strtotime('+' . $i . ' days', strtotime($s->inicio)))] = $q; $tot += $q; }
            }
            if ($erros) { throw new TerrenoException($erros); }
            $db->table('exe_semana_itens')->where('semana_id', $sid)->where('atividade_id', $a->id)->delete();
            if (!$dias) { $this->reconta($sid); $db->table('exe_semanas')->where('id', $sid)->update(['versao' => (int) $s->versao + 1]); return ['message' => 'Atividade retirada do plano da semana.', 'removido' => true]; }
            if ($imp = $this->impedimentos($a)) { throw new TerrenoException($imp); }
            $prev = $this->jaPlanejado((int) $a->id, $sid); $max = (float) $a->qtd_prevista;
            if ($prev + $tot > $max + 0.00005) { throw new TerrenoException('Os compromissos de ' . $a->codigo . ' (' . rtrim(rtrim(number_format($prev + $tot, 4, ',', '.'), '0'), ',') . ') passam da quantidade prevista (' . rtrim(rtrim(number_format($max, 4, ',', '.'), '0'), ',') . ' ' . $a->und . ').'); }
            foreach ($dias as $d => $q) { $db->table('exe_semana_itens')->insert(['emp_id' => $empId, 'semana_id' => $sid, 'atividade_id' => $a->id, 'dia' => $d, 'qtd_planejada' => $q, 'created_at' => now(), 'updated_at' => now()]); }
            $this->reconta($sid); $db->table('exe_semanas')->where('id', $sid)->update(['versao' => (int) $s->versao + 1]);
            $this->registrar($empId, 'SEMANA: COMPROMISSO DA ATIVIDADE', null, ['atividade' => $a->codigo, 'total' => $tot, 'dias' => $dias], null, null, null, 'SEMANA', $sid);
            return ['message' => 'Compromisso registrado na semana.', 'removido' => false];
        });
    }

    /** acao: comprometer | excluir | encerrar. */
    public function acao(int $empId, int $sid, string $acao, array $in): array
    {
        $perm = ['comprometer' => 'comprometer_semana', 'excluir' => 'planejar_semana', 'encerrar' => 'comprometer_semana'][$acao] ?? null;
        if (!$perm) { throw new TerrenoException('Ação inválida.'); }
        $this->exigir($perm);
        return $this->tx(function () use ($empId, $sid, $acao, $in) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            $db = $this->db(); $s = $this->semana($empId, $sid, true);
            if ((int) ($in['versao'] ?? 0) !== (int) $s->versao) { throw new TerrenoException('A semana foi alterada por outra pessoa. Recarregue e tente de novo.'); }
            if ($acao === 'excluir') {
                if ($s->situacao !== 'RASCUNHO') { throw new TerrenoException('Só semana em elaboração pode ser excluída.'); }
                $db->table('exe_semana_itens')->where('semana_id', $sid)->delete(); $db->table('exe_semanas')->where('id', $sid)->delete();
                $this->registrar($empId, 'SEMANA EXCLUÍDA', ['inicio' => $s->inicio], null, $this->txt($in['justificativa'] ?? '', 300), null, null, 'SEMANA', $sid);
                return ['message' => 'Semana excluída.'];
            }
            if ($acao === 'encerrar') {
                if ($s->situacao !== 'COMPROMETIDA') { throw new TerrenoException('Só semana comprometida pode ser encerrada.'); }
                if (date('Y-m-d') < $s->fim) { throw new TerrenoException('A semana só pode ser encerrada depois de ' . date('d/m/Y', strtotime($s->fim)) . '.'); }
                $db->table('exe_semanas')->where('id', $sid)->update(['situacao' => 'ENCERRADA', 'versao' => (int) $s->versao + 1, 'updated_at' => now()]);
                $this->registrar($empId, 'SEMANA ENCERRADA', ['situacao' => 'COMPROMETIDA'], ['situacao' => 'ENCERRADA'], null, null, null, 'SEMANA', $sid);
                return ['message' => 'Semana encerrada.'];
            }
            if ($s->situacao !== 'RASCUNHO') { throw new TerrenoException('A semana já está ' . mb_strtolower(config('execucao.situacoes_semana')[$s->situacao]) . '.'); }
            $itens = $db->table('exe_semana_itens')->where('semana_id', $sid)->orderBy('atividade_id')->orderBy('dia')->get();
            if (!$itens->count()) { throw new TerrenoException('A semana não tem nenhum compromisso.'); }
            $erros = [];
            foreach ($itens->groupBy('atividade_id') as $aid => $g) {
                $a = $db->table('exe_atividades')->where('id', $aid)->lockForUpdate()->first();
                if (!$a) { $erros[] = 'Atividade removida.'; continue; }
                foreach ($this->impedimentos($a) as $m) { $erros[] = $m; }
                if ($this->jaPlanejado((int) $aid, $sid) + (float) $g->sum('qtd_planejada') > (float) $a->qtd_prevista + 0.00005) { $erros[] = 'Compromissos de ' . $a->codigo . ' passam da quantidade prevista.'; }
            }
            if ($erros) { throw new TerrenoException(array_merge(['Não é possível comprometer a semana:'], array_values(array_unique($erros)))); }
            $hash = hash('sha256', json_encode([$s->inicio, $itens->map(function ($x) { return [(int) $x->atividade_id, $x->dia, round((float) $x->qtd_planejada, 4)]; })->all()]));
            $db->table('exe_semanas')->where('id', $sid)->update(['situacao' => 'COMPROMETIDA', 'hash_conteudo' => $hash, 'comprometida_por_id' => auth()->id(), 'comprometida_por' => $this->usuario(), 'comprometida_em' => now(), 'versao' => (int) $s->versao + 1, 'updated_at' => now()]);
            $this->registrar($empId, 'SEMANA COMPROMETIDA', ['situacao' => 'RASCUNHO'], ['situacao' => 'COMPROMETIDA', 'atividades' => $itens->pluck('atividade_id')->unique()->count(), 'sha256' => $hash], $this->txt($in['justificativa'] ?? '', 300), null, null, 'SEMANA', $sid);
            return ['message' => 'Semana comprometida: os compromissos ficam congelados.'];
        });
    }
}
