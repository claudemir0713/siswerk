<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Avanço físico, planejado x realizado, PPC semanal e produtividade. TUDO vem dos apontamentos de diário APROVADO e da linha de
 * base (nada é digitado). O avanço é ponderado pelo valor previsto das atividades folha. O fechamento por competência grava uma
 * fotografia imutável (hash) que servirá de base às Medições; refazer um fechamento exige justificativa e preserva a versão anterior.
 */
class ExeAvancoService extends ExeBase
{
    private function vigente(int $empId)
    {
        $lb = app(ExeLinhaBaseService::class)->vigente($empId);
        if (!$lb) { throw new TerrenoException('Gere a linha de base antes de medir o avanço.'); }
        return $lb;
    }

    private static function dias(string $a, string $b): int
    {
        return (int) (new \DateTime($a))->diff(new \DateTime($b))->days;
    }

    /** % do cronograma decorrido da atividade na data de corte (linear nos dias corridos). */
    public static function planejadoEm(string $ini, string $fim, string $corte): float
    {
        if ($corte < $ini) { return 0.0; }
        if ($corte >= $fim) { return 100.0; }
        return round(100 * (self::dias($ini, $corte) + 1) / (self::dias($ini, $fim) + 1), 4);
    }

    /** Avanço na data de corte. */
    public function calcular(int $empId, string $corte): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        if (!$this->dataValida($corte)) { throw new TerrenoException('Data de corte inválida.'); }
        $db = $this->db(); $lb = $this->vigente($empId);
        $ativ = $db->table('exe_atividades')->where('linha_base_id', $lb->id)->get()->keyBy('id');
        $acum = $db->table('exe_apontamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->where('data', '<=', $corte)->selectRaw('atividade_id, SUM(quantidade) as q')->groupBy('atividade_id')->pluck('q', 'atividade_id')->all();
        $porEap = []; foreach ($ativ as $a) { $porEap[$a->eap_id] = $a; }
        $linhas = []; $tot = 0.0; $plan = 0.0; $prog = 0.0; $real = 0.0; $grupos = []; $fimVig = $lb->fim;
        foreach ($ativ as $a) {
            $q = round((float) ($acum[$a->id] ?? 0), 4); $prev = (float) $a->qtd_prevista;
            $pr = $prev > 0 ? round(min(100.0, 100 * $q / $prev), 2) : 0.0; $pp = round(self::planejadoEm($a->inicio_base, $a->fim_base, $corte), 2); $val = (float) $a->valor_previsto; $ivg = $a->inicio_prog ?: $a->inicio_base; $fvg = $a->fim_prog ?: $a->fim_base; $pg = round(self::planejadoEm($ivg, $fvg, $corte), 2); if ($a->situacao !== 'CANCELADA' && $fvg > $fimVig) { $fimVig = $fvg; }
            $linhas[] = ['perc_programado' => $pg, 'atividade_id' => (int) $a->id, 'codigo' => $a->codigo, 'nome' => $a->nome, 'und' => $a->und, 'qtd_prevista' => $prev, 'qtd_acumulada' => $q, 'perc_realizado' => $pr, 'perc_planejado' => $pp, 'valor_previsto' => $val, 'valor_executado' => round($val * (($prev > 0) ? min(1.0, $q / $prev) : 0.0), 2), 'folha' => (int) $a->folha, 'situacao' => $a->situacao];
            if ($a->folha) {
                $tot += $val; $plan += $val * $pp / 100; $prog += $val * $pg / 100; $real += $val * (($prev > 0) ? min(1.0, $q / $prev) : 0.0);
                $top = $a; $g = 0; while ($top->pai_eap_id && isset($porEap[$top->pai_eap_id]) && $g++ < 30) { $top = $porEap[$top->pai_eap_id]; }
                $k = $top->id; $grupos[$k] = $grupos[$k] ?? ['codigo' => $top->codigo, 'nome' => $top->nome, 'valor' => 0.0, 'plan' => 0.0, 'real' => 0.0];
                $grupos[$k]['valor'] += $val; $grupos[$k]['plan'] += $val * $pp / 100; $grupos[$k]['real'] += $val * (($prev > 0) ? min(1.0, $q / $prev) : 0.0);
            }
        }
        $macro = array_values(array_map(function ($g) { return ['codigo' => $g['codigo'], 'nome' => $g['nome'], 'valor' => round($g['valor'], 2), 'planejado' => $g['valor'] > 0 ? round(100 * $g['plan'] / $g['valor'], 2) : 0, 'realizado' => $g['valor'] > 0 ? round(100 * $g['real'] / $g['valor'], 2) : 0]; }, $grupos));
        usort($macro, function ($a, $b) { return strnatcmp($a['codigo'], $b['codigo']); });
        foreach ($macro as &$m) { $m['desvio'] = round($m['realizado'] - $m['planejado'], 2); } unset($m);
        $pp = $tot > 0 ? round(100 * $plan / $tot, 2) : 0.0; $pr = $tot > 0 ? round(100 * $real / $tot, 2) : 0.0; $desv = round($pr - $pp, 2);
        $diasBase = self::dias($lb->inicio, $lb->fim) + 1;
        return ['corte' => $corte, 'linha_base' => (int) $lb->versao, 'planejado_pct' => $pp, 'realizado_pct' => $pr, 'desvio_pp' => $desv, 'valor_programado' => round($tot, 2), 'valor_executado' => round($real, 2), 'reprogramado_pct' => $tot > 0 ? round(100 * $prog / $tot, 2) : 0.0, 'termino_base' => $lb->fim, 'termino_vigente' => $fimVig, 'atraso_termino_dias' => (int) (new \DateTime($lb->fim))->diff(new \DateTime($fimVig))->days * ($fimVig >= $lb->fim ? 1 : -1), 'plano_versao' => (int) $lb->plano_versao,
            'atraso_dias' => $desv < 0 ? round(-$desv * $diasBase / 100, 1) : 0.0, 'atividades' => $linhas, 'macroetapas' => $macro];
    }

    /** Curva mensal: planejado (plano mensal) × realizado (apontamentos aprovados) acumulados, com o fechamento de cada competência. */
    public function mensal(int $empId): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $db = $this->db(); $lb = app(ExeLinhaBaseService::class)->vigente($empId); if (!$lb) { return []; }
        $ativ = $db->table('exe_atividades')->where('linha_base_id', $lb->id)->where('folha', 1)->get();
        $tot = (float) $ativ->sum('valor_previsto'); if ($tot <= 0) { return []; }
        $pm = $db->table('exe_plano_mensal')->where('linha_base_id', $lb->id)->where('versao', 1)->whereIn('atividade_id', $ativ->pluck('id')->all())->get()->groupBy('competencia');
        $pmv = (int) $lb->plano_versao > 1 ? $db->table('exe_plano_mensal')->where('linha_base_id', $lb->id)->where('versao', (int) $lb->plano_versao)->whereIn('atividade_id', $ativ->pluck('id')->all())->get()->groupBy('competencia') : collect(); $acR = 0.0;
        $val = $ativ->pluck('valor_previsto', 'id')->all(); $prev = $ativ->pluck('qtd_prevista', 'id')->all();
        $fech = $db->table('exe_avancos')->where('emp_id', $empId)->where('situacao', 'FECHADO')->pluck('versao', 'competencia')->all();
        $r = []; $acP = 0.0; $hoje = date('Y-m-d');
        $ini = substr($lb->inicio, 0, 7); $fim = substr($lb->fim, 0, 7); $m = new \DateTime($ini . '-01');
        while ($m->format('Y-m') <= $fim) {
            $c = $m->format('Y-m'); $fimMes = $m->format('Y-m-t');
            foreach (($pm[$c] ?? collect()) as $x) { $acP += (float) ($val[$x->atividade_id] ?? 0) * (float) $x->perc_previsto / 100; }
            $real = null;
            if ($m->format('Y-m-01') <= $hoje) {
                $corte = min($fimMes, $hoje); $acum = $db->table('exe_apontamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->where('data', '<=', $corte)->selectRaw('atividade_id, SUM(quantidade) as q')->groupBy('atividade_id')->pluck('q', 'atividade_id')->all();
                $s = 0.0; foreach ($val as $aid => $v) { $p = (float) ($prev[$aid] ?? 0); $s += $v * ($p > 0 ? min(1.0, (float) ($acum[$aid] ?? 0) / $p) : 0); }
                $real = round(100 * $s / $tot, 2);
            }
            $pl = round(100 * $acP / $tot, 2);
            $rp = $pl; if ((int) $lb->plano_versao > 1) { $acR = $acR ?? 0.0; foreach (($pmv[$c] ?? collect()) as $x) { $acR += (float) ($val[$x->atividade_id] ?? 0) * (float) $x->perc_previsto / 100; } $rp = round(100 * $acR / $tot, 2); }
            $r[] = ['competencia' => $c, 'reprogramado_acum' => $rp, 'planejado_acum' => $pl, 'realizado_acum' => $real, 'desvio' => $real === null ? null : round($real - $pl, 2), 'fechada' => isset($fech[$c]), 'versao_fechamento' => $fech[$c] ?? null];
            $m->modify('first day of next month');
        }
        return $r;
    }

    /** PPC (percentual do plano concluído) das semanas comprometidas: atividade cumprida = executado aprovado na semana >= comprometido. */
    public function ppc(int $empId): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $db = $this->db(); $tol = (float) config('execucao.tolerancia_qtd'); $hoje = date('Y-m-d'); $r = [];
        $semanas = $db->table('exe_semanas')->where('emp_id', $empId)->whereIn('situacao', ['COMPROMETIDA', 'ENCERRADA'])->orderBy('inicio')->get();
        foreach ($semanas as $s) {
            $it = $db->table('exe_semana_itens')->where('semana_id', $s->id)->selectRaw('atividade_id, SUM(qtd_planejada) as q')->groupBy('atividade_id')->pluck('q', 'atividade_id')->all();
            if (!$it) { continue; }
            $exe = $db->table('exe_apontamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->whereBetween('data', [$s->inicio, $s->fim])->selectRaw('atividade_id, SUM(quantidade) as q')->groupBy('atividade_id')->pluck('q', 'atividade_id')->all();
            $cumpr = 0; $sp = 0.0; $sr = 0.0; $falhas = [];
            foreach ($it as $aid => $q) { $e = (float) ($exe[$aid] ?? 0); $sp += (float) $q; $sr += min($e, (float) $q); if ($e >= (float) $q - $tol) { $cumpr++; } else { $falhas[] = (int) $aid; } }
            $causas = [];
            if ($falhas) {
                foreach ($db->table('exe_diario_ocorrencias as o')->join('exe_diarios as d', 'd.id', '=', 'o.diario_id')->where('d.emp_id', $empId)->where('d.situacao', 'APROVADO')->whereBetween('d.data', [$s->inicio, $s->fim])->where(function ($w) use ($falhas) { $w->whereNull('o.atividade_id')->orWhereIn('o.atividade_id', $falhas); })->selectRaw('o.tipo, COUNT(*) as n, SUM(o.horas_improdutivas) as h')->groupBy('o.tipo')->get() as $c) { $causas[] = ['tipo' => $c->tipo, 'qtd' => (int) $c->n, 'horas' => round((float) $c->h, 2)]; }
            }
            $r[] = ['semana_id' => (int) $s->id, 'inicio' => $s->inicio, 'fim' => $s->fim, 'situacao' => $s->situacao, 'em_andamento' => $s->fim >= $hoje, 'atividades' => count($it), 'cumpridas' => $cumpr, 'ppc' => round(100 * $cumpr / count($it), 1), 'ppc_qtd' => $sp > 0 ? round(100 * $sr / $sp, 1) : 0.0, 'nao_cumpridas' => $falhas, 'causas' => $causas];
        }
        return array_reverse($r);
    }

    /** Produtividade realizada (quantidade por hora-homem apontada) × meta definida na atividade. */
    public function produtividade(int $empId): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $db = $this->db(); $lb = app(ExeLinhaBaseService::class)->vigente($empId); if (!$lb) { return []; }
        $tot = $db->table('exe_apontamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->selectRaw('atividade_id, SUM(quantidade) as q, SUM(horas) as h')->groupBy('atividade_id')->get()->keyBy('atividade_id');
        $r = [];
        foreach ($db->table('exe_atividades')->where('linha_base_id', $lb->id)->orderBy('codigo')->get() as $a) {
            $x = $tot[$a->id] ?? null; if (!$x && $a->meta_prod === null) { continue; }
            $q = $x ? (float) $x->q : 0.0; $h = $x ? (float) $x->h : 0.0; $meta = $a->meta_prod !== null ? (float) $a->meta_prod : null; $real = $h > 0 ? round($q / $h, 4) : null;
            $r[] = ['atividade_id' => (int) $a->id, 'codigo' => $a->codigo, 'nome' => $a->nome, 'und' => $a->und, 'qtd' => round($q, 4), 'horas' => round($h, 2), 'meta' => $meta, 'realizado' => $real,
                'variacao_pct' => ($meta && $real !== null) ? round(100 * ($real / $meta - 1), 1) : null, 'hh_previsto' => ($meta && $q > 0) ? round($q / $meta, 2) : null, 'desvio_hh' => ($meta && $q > 0) ? round($h - $q / $meta, 2) : null];
        }
        return $r;
    }

    public function definirMeta(int $empId, int $aid, $meta): void
    {
        $this->exigir('planejar');
        $this->tx(function () use ($empId, $aid, $meta) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e); $db = $this->db();
            $a = $db->table('exe_atividades')->where('id', $aid)->where('emp_id', $empId)->lockForUpdate()->first();
            if (!$a) { throw new TerrenoException('Atividade não encontrada.', 404); }
            $lb = $db->table('exe_linhas_base')->where('id', $a->linha_base_id)->first();
            if (!$lb || $lb->situacao !== 'VIGENTE') { throw new TerrenoException('A atividade pertence a uma linha de base superada.'); }
            $m = ($meta === null || $meta === '') ? null : round($this->num($meta), 4);
            if ($m !== null && ($m <= 0 || $m > 1000000)) { throw new TerrenoException('A meta de produtividade deve ser maior que zero (ou vazia para remover).'); }
            $db->table('exe_atividades')->where('id', $aid)->update(['meta_prod' => $m, 'updated_at' => now()]);
            $this->registrar($empId, 'META DE PRODUTIVIDADE DEFINIDA', ['meta' => $a->meta_prod], ['meta' => $m, 'und' => $a->und . '/hh'], null, null, null, 'ATIVIDADE', $aid);
        });
    }

    public function fechamentos(int $empId): array
    {
        return $this->db()->table('exe_avancos')->where('emp_id', $empId)->orderByDesc('competencia')->orderByDesc('versao')->get()->all();
    }

    public function fechar(int $empId, string $competencia, string $justificativa = ''): int
    {
        $this->exigir('fechar_avanco');
        return $this->tx(function () use ($empId, $competencia, $justificativa) {
            $e = $this->empAcesso($empId, true); $this->exigirOperavel($e);
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $competencia)) { throw new TerrenoException('Competência inválida (use AAAA-MM).'); }
            if ($competencia > date('Y-m')) { throw new TerrenoException('Não é possível fechar competência futura.'); }
            $db = $this->db(); $lb = $this->vigente($empId);
            $fimMes = date('Y-m-t', strtotime($competencia . '-01')); $corte = min($fimMes, date('Y-m-d'));
            $pend = $db->table('exe_diarios')->where('emp_id', $empId)->whereBetween('data', [$competencia . '-01', $fimMes])->where('situacao', '<>', 'APROVADO')->orderBy('data')->get(['data', 'situacao']);
            if ($pend->count()) { throw new TerrenoException(array_merge(['Há diário(s) da competência ainda não aprovado(s):'], $pend->map(function ($x) { return date('d/m/Y', strtotime($x->data)) . ' — ' . mb_strtolower(config('execucao.situacoes_diario')[$x->situacao]); })->all())); }
            $ant = $db->table('exe_avancos')->where('emp_id', $empId)->where('competencia', $competencia)->where('situacao', 'FECHADO')->lockForUpdate()->first(); $just = $this->txt($justificativa, 500);
            if ($ant) {
                if (mb_strlen((string) $just) < 10) { throw new TerrenoException('A competência já está fechada (V' . $ant->versao . '). Para refazer informe a justificativa (mín. 10 caracteres).'); }
                if ($db->table('exe_avancos')->where('emp_id', $empId)->where('competencia', '>', $competencia)->where('situacao', 'FECHADO')->exists()) { throw new TerrenoException('Há competência posterior fechada: só o último fechamento pode ser refeito.'); }
            }
            $c = $this->calcular($empId, $corte);
            $hash = hash('sha256', json_encode([$competencia, $corte, (int) $lb->id, array_map(function ($x) { return [$x['atividade_id'], $x['qtd_acumulada'], $x['perc_realizado'], $x['perc_planejado']]; }, $c['atividades'])]));
            if ($ant) { $db->table('exe_avancos')->where('id', $ant->id)->update(['situacao' => 'SUPERADO', 'updated_at' => now()]); }
            $versao = (int) $db->table('exe_avancos')->where('emp_id', $empId)->where('competencia', $competencia)->max('versao') + 1;
            $id = (int) $db->table('exe_avancos')->insertGetId(['emp_id' => $empId, 'linha_base_id' => $lb->id, 'competencia' => $competencia, 'versao' => $versao, 'situacao' => 'FECHADO', 'data_corte' => $corte, 'planejado_pct' => $c['planejado_pct'], 'realizado_pct' => $c['realizado_pct'], 'valor_executado' => $c['valor_executado'], 'valor_programado' => $c['valor_programado'], 'hash_conteudo' => $hash, 'fechado_por_id' => auth()->id(), 'fechado_por' => $this->usuario(), 'justificativa' => $just, 'created_at' => now(), 'updated_at' => now()]);
            foreach (array_chunk($c['atividades'], 200) as $lote) { $db->table('exe_avanco_itens')->insert(array_map(function ($x) use ($id) { return ['avanco_id' => $id, 'atividade_id' => $x['atividade_id'], 'codigo' => $x['codigo'], 'nome' => mb_substr($x['nome'], 0, 200), 'und' => $x['und'], 'qtd_prevista' => $x['qtd_prevista'], 'qtd_acumulada' => $x['qtd_acumulada'], 'perc_realizado' => $x['perc_realizado'], 'perc_planejado' => $x['perc_planejado'], 'valor_previsto' => $x['valor_previsto'], 'valor_executado' => $x['valor_executado'], 'folha' => $x['folha']]; }, $lote)); }
            $this->registrar($empId, $ant ? 'AVANÇO REFEITO' : 'AVANÇO FECHADO', $ant ? ['versao' => $ant->versao, 'realizado' => (float) $ant->realizado_pct] : null, ['competencia' => $competencia, 'versao' => $versao, 'realizado' => $c['realizado_pct'], 'planejado' => $c['planejado_pct'], 'sha256' => $hash], $just, null, null, 'AVANCO', $id);
            return $id;
        });
    }
}
