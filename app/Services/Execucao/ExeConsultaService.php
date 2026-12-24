<?php

namespace App\Services\Execucao;

use Illuminate\Support\Facades\DB;

/** Leitura do módulo Execução e Diário de Obra: painel de empreendimentos e detalhe do empreendimento. Somente leitura. */
class ExeConsultaService extends ExeBase
{
    public function painel(): array
    {
        $db = $this->db(); $emps = ExePermissao::empreendimentos();
        $q = $db->table('emp_empreendimentos')->orderBy('codigo');
        if ($emps !== null) { $q->whereIn('id', $emps ?: [0]); }
        $lista = $q->get(['id', 'codigo', 'nome', 'status']);
        $lb = app(ExeLinhaBaseService::class);
        foreach ($lista as $e) {
            $o = $lb->orcamentoReferencia((int) $e->id);
            $l = $lb->vigente((int) $e->id);
            $e->orcamento = $o ? ['id' => (int) $o->id, 'versao' => (int) $o->versao] : null;
            $e->linha_base = $l ? ['versao' => (int) $l->versao, 'atividades' => (int) $l->atividades_qtd, 'orc_versao' => (int) $l->orc_versao, 'fim' => $l->fim] : null;
            $e->desatualizada = $o && $l && ((int) $o->id !== (int) $l->orc_id);
            $e->liberadas = $l ? (int) $db->table('exe_atividades')->where('linha_base_id', $l->id)->whereIn('situacao', ['LIBERADA', 'EM_EXECUCAO'])->count() : 0;
        }
        return $lista->all();
    }

    public function indicadores(array $lista): array
    {
        $k = ['empreendimentos' => count($lista), 'com_base' => 0, 'atividades' => 0, 'liberadas' => 0, 'sem_base' => 0];
        foreach ($lista as $e) { if ($e->linha_base) { $k['com_base']++; $k['atividades'] += $e->linha_base['atividades']; } elseif ($e->orcamento) { $k['sem_base']++; } $k['liberadas'] += $e->liberadas; }
        return $k;
    }

    public function detalhe(int $empId): array
    {
        $this->exigir('visualizar');
        $e = $this->empAcesso($empId);
        $db = $this->db(); $lb = app(ExeLinhaBaseService::class); $at = app(ExeAtividadeService::class);
        $o = $lb->orcamentoReferencia($empId); $v = $lb->vigente($empId);
        $r = ['empreendimento' => ['id' => (int) $e->id, 'codigo' => $e->codigo, 'nome' => $e->nome, 'endereco' => $e->endereco, 'status' => $e->status],
            'orcamento' => $o ? ['id' => (int) $o->id, 'versao' => (int) $o->versao, 'total' => (float) $o->total, 'hash' => $o->hash_conteudo] : null,
            'pendencias_base' => $o ? $lb->pendencias($empId, $o) : [], 'linhas_base' => $lb->listar($empId), 'linha_vigente' => $v ? (int) $v->id : null,
            'desatualizada' => $o && $v && ((int) $o->id !== (int) $v->orc_id), 'atividades' => [], 'plano_mensal' => [], 'projetos' => [], 'usuarios' => [], 'estruturas' => [], 'unidades' => [],
            'kpis' => ['atividades' => 0, 'planejadas' => 0, 'liberadas' => 0, 'em_execucao' => 0, 'concluidas' => 0, 'canceladas' => 0, 'sem_responsavel' => 0, 'sem_projeto' => 0, 'projeto_desatualizado' => 0, 'previsto_hoje' => null, 'cobertura' => null, 'valor_programado' => 0.0],
            'historico' => ExePermissao::pode('auditar') ? $db->table('exe_historicos')->where('emp_id', $empId)->orderByDesc('id')->limit(300)->get()->all() : []];
        $r['projetos'] = $db->table('emp_projetos')->where('emp_id', $empId)->orderBy('disciplina')->get(['id', 'disciplina', 'situacao'])
            ->map(function ($p) use ($at) { $va = $at->versaoAprovada((int) $p->id); return ['id' => (int) $p->id, 'disciplina' => $p->disciplina, 'situacao' => $p->situacao, 'versao_aprovada' => $va ? (int) $va->versao : null, 'versao_aprovada_id' => $va ? (int) $va->id : null]; })->all();
        $r['usuarios'] = DB::connection(config('database.default'))->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')
            ->where('bases.base', (string) session('base'))->orderBy('users.name')->get(['users.id', 'users.name'])->all();
        $r['estruturas'] = $db->table('emp_estrutura')->where('emp_id', $empId)->orderBy('ordem')->orderBy('id')->get(['id', 'tipo', 'nome', 'pai_id'])->all();
        $r['unidades'] = $db->table('emp_unidades')->where('emp_id', $empId)->orderBy('numero')->limit(3000)->get(['id', 'numero', 'estrutura_id'])->all();
        $rs = app(ExeRestricaoService::class); $r['restricoes'] = $rs->listar($empId); $r['semanas'] = app(ExeSemanaService::class)->listar($empId); $r['lookahead'] = []; $r['lookahead_semanas'] = (int) config('execucao.lookahead_semanas');
        $r['kpis']['restricoes_abertas'] = 0; $r['kpis']['bloqueadoras'] = 0; $r['kpis']['semanas_comprometidas'] = 0;
        foreach ($r['restricoes'] as $x) { if ($x->situacao === 'ABERTA') { $r['kpis']['restricoes_abertas']++; if ($x->bloqueadora) { $r['kpis']['bloqueadoras']++; } } }
        foreach ($r['semanas'] as $x) { if ($x->situacao !== 'RASCUNHO') { $r['kpis']['semanas_comprometidas']++; } }
        $rc = app(ExeRecursoService::class); $al = app(ExeAlocacaoService::class);
        $r['equipes'] = $rc->equipes($empId); $r['equipamentos'] = $rc->equipamentos($empId); $r['indisponibilidades'] = $rc->indisponibilidades($empId); $r['alocacoes'] = $al->listar($empId);
        $r['contratos_ativos'] = $db->table('sup_contratos')->where('emp_id', $empId)->where('situacao', 'ATIVO')->orderBy('numero')->get(['id', 'numero', 'fornecedor_cli', 'fornecedor_nome'])->all();
        $r['funcionarios'] = $db->table('x_funcionario')->where('ativo', 'S')->orderBy('nome')->limit(600)->get(['Cod', 'nome'])->all();
        $r['kpis']['equipes_ativas'] = count(array_filter($r['equipes'], function ($x) { return $x->ativa; })); $r['kpis']['equipamentos_ativos'] = count(array_filter($r['equipamentos'], function ($x) { return $x->ativo; }));
        $r['kpis']['indisponiveis_hoje'] = count(array_filter($r['equipamentos'], function ($x) { return $x->indisponivel_hoje; }));
        $r['kpis']['alocacoes_ativas'] = count(array_filter($r['alocacoes'], function ($x) { return $x->situacao === 'ATIVA'; })); $r['kpis']['alocacoes_conflito'] = count(array_filter($r['alocacoes'], function ($x) { return $x->conflito; }));
        $r['diarios'] = app(ExeDiarioService::class)->listar($empId); $r['climas'] = config('execucao.climas');
        foreach (['rascunho' => 'RASCUNHO', 'enviados' => 'ENVIADO', 'conferidos' => 'CONFERIDO', 'aprovados' => 'APROVADO'] as $k => $sit) { $r['kpis']['diarios_' . $k] = count(array_filter($r['diarios'], function ($x) use ($sit) { return $x->situacao === $sit; })); }
        $r['kpis']['avanco_fisico'] = null; $r['kpis']['horas_apontadas'] = 0.0; $r['kpis']['apontamentos_aprovados'] = 0;
        $av = app(ExeAvancoService::class); $r['fechamentos'] = $av->fechamentos($empId); $r['reprogramacoes'] = app(ExeReprogramacaoService::class)->listar($empId); $r['plano_versao'] = $v ? (int) $v->plano_versao : 1; $r['avanco'] = null; $r['avanco_mensal'] = []; $r['ppc'] = []; $r['produtividade'] = [];
        $r['impedimentos'] = app(ExeImpedimentoService::class)->listar($empId); $r['fotos'] = app(ExeFotoService::class)->listar($empId); $r['alteracoes'] = app(ExeAlteracaoService::class)->listar($empId);
        $r['kpis']['impedimentos_abertos'] = 0; $r['kpis']['impedimentos_criticos'] = 0; $r['kpis']['impedimentos_vencidos'] = 0;
        foreach ($r['impedimentos'] as $x) { if (in_array($x->situacao, ['REGISTRADO', 'EM_TRATAMENTO', 'VALIDACAO'], true)) { $r['kpis']['impedimentos_abertos']++; if ($x->prioridade === 'CRITICA' || $x->caminho_critico) { $r['kpis']['impedimentos_criticos']++; } if ($x->vencido) { $r['kpis']['impedimentos_vencidos']++; } } }
        $r['kpis']['alteracoes_abertas'] = count(array_filter($r['alteracoes'], function ($x) { return in_array($x->situacao, config('execucao.alteracao_abertas'), true); })); $r['kpis']['fotos'] = count($r['fotos']);
        if (!$v) { return $r; }
        $r['avanco'] = $av->calcular($empId, date('Y-m-d')); $r['avanco_mensal'] = $av->mensal($empId); $r['ppc'] = $av->ppc($empId); $r['produtividade'] = $av->produtividade($empId);
        $r['kpis']['ppc_ultimo'] = null; foreach ($r['ppc'] as $x) { if (!$x['em_andamento']) { $r['kpis']['ppc_ultimo'] = $x['ppc']; break; } }
        $ativ = $db->table('exe_atividades')->where('linha_base_id', $v->id)->orderBy('id')->get();
        $arr = $ativ->all(); usort($arr, function ($a, $b) { return strnatcmp($a->codigo, $b->codigo); });
        $pm = $db->table('exe_plano_mensal')->where('linha_base_id', $v->id)->where('versao', (int) $v->plano_versao)->orderBy('competencia')->get()->groupBy('atividade_id');
        $aprov = $db->table('emp_projeto_versoes')->whereIn('id', array_filter(array_column($arr, 'projeto_versao_id')) ?: [0])->pluck('status', 'id')->all();
        $apr = $db->table('exe_apontamentos')->where('emp_id', $empId)->where('situacao', 'APROVADO')->selectRaw('atividade_id, SUM(quantidade) as q, SUM(horas) as h, COUNT(*) as n')->groupBy('atividade_id')->get()->keyBy('atividade_id'); $avN = 0.0; $avD = 0.0;
        $hoje = date('Y-m-d'); $k = &$r['kpis']; $totFolha = 0.0; $prevHoje = 0.0; $mensal = [];
        $rot = ['PLANEJADA' => 'planejadas', 'LIBERADA' => 'liberadas', 'EM_EXECUCAO' => 'em_execucao', 'CONCLUIDA' => 'concluidas', 'CANCELADA' => 'canceladas'];
        foreach ($arr as $a) {
            $a->projeto_desatualizado = $a->projeto_versao_id && (($aprov[$a->projeto_versao_id] ?? null) !== config('execucao.status_versao_liberada')) && in_array($a->situacao, ['LIBERADA', 'EM_EXECUCAO'], true);
            $a->plano = ($pm[$a->id] ?? collect())->map(function ($x) { return ['competencia' => $x->competencia, 'qtd' => (float) $x->qtd_prevista, 'perc' => (float) $x->perc_previsto]; })->values()->all();
            $k['atividades']++; $k[$rot[$a->situacao] ?? 'planejadas']++;
            $ap = $apr[$a->id] ?? null; $a->acum_aprovado = $ap ? round((float) $ap->q, 4) : 0.0; $a->perc_exec = (float) $a->qtd_prevista > 0 ? round(100 * $a->acum_aprovado / (float) $a->qtd_prevista, 2) : 0.0;
            if ($ap) { $k['horas_apontadas'] += (float) $ap->h; $k['apontamentos_aprovados'] += (int) $ap->n; }
            if ($a->folha) { $avN += (float) $a->valor_previsto * min(1.0, $a->perc_exec / 100); $avD += (float) $a->valor_previsto; }
            // a linha de base é preservada: atividade cancelada continua no previsto (o escopo só sai por reprogramação)
            if ($a->situacao !== 'CANCELADA') {
                if (!$a->responsavel_id) { $k['sem_responsavel']++; }
                if (!$a->projeto_id) { $k['sem_projeto']++; }
                if ($a->projeto_desatualizado) { $k['projeto_desatualizado']++; }
            }
            if ($a->folha) {
                $val = (float) $a->valor_previsto; $totFolha += $val;
                $dias = max(1, (int) (new \DateTime($a->inicio_base))->diff(new \DateTime($a->fim_base))->days + 1);
                $dec = $hoje < $a->inicio_base ? 0 : ($hoje >= $a->fim_base ? $dias : (int) (new \DateTime($a->inicio_base))->diff(new \DateTime($hoje))->days + 1);
                $prevHoje += $val * $dec / $dias;
                foreach ($a->plano as $p) { $mensal[$p['competencia']] = ($mensal[$p['competencia']] ?? 0.0) + $val * $p['perc'] / 100; }
            }
        }
        ksort($mensal); $ac = 0.0; $pmv = [];
        foreach ($mensal as $c => $val) { $ac += $val; $pmv[] = ['competencia' => $c, 'valor' => round($val, 2), 'perc' => $totFolha > 0 ? round(100 * $val / $totFolha, 2) : 0, 'perc_acum' => $totFolha > 0 ? round(100 * $ac / $totFolha, 2) : 0]; }
        $k['avanco_fisico'] = $avD > 0 ? round(100 * $avN / $avD, 2) : null; $k['horas_apontadas'] = round($k['horas_apontadas'], 2);
        $k['previsto_hoje'] = $totFolha > 0 ? round(100 * $prevHoje / $totFolha, 2) : null;
        $k['cobertura'] = (float) $v->valor_total > 0 ? round(100 * (float) $v->valor_programado / (float) $v->valor_total, 2) : null;
        $k['valor_programado'] = (float) $v->valor_programado;
        $r['atividades'] = $arr; $r['plano_mensal'] = $pmv;
        // lookahead: atividades que começam (ou estão em curso) nas próximas semanas, com a prontidão para entrar no plano
        $ab = []; foreach ($r['restricoes'] as $x) { if ($x->situacao === 'ABERTA') { $ab[$x->atividade_id][] = $x; } }
        $limite = date('Y-m-d', strtotime('+' . ((int) config('execucao.lookahead_semanas') * 7) . ' days')); $seg0 = ExeSemanaService::segunda($hoje);
        foreach ($arr as $a) {
            $iv = $a->inicio_prog ?: $a->inicio_base; $fv = $a->fim_prog ?: $a->fim_base; $a->inicio_vigente = $iv; $a->fim_vigente = $fv;
            $a->restricoes_abertas = count($ab[$a->id] ?? []); $a->bloqueios = count(array_filter($ab[$a->id] ?? [], function ($x) { return $x->bloqueadora; }));
            if (in_array($a->situacao, ['CANCELADA', 'CONCLUIDA'], true) || $fv < $hoje || $iv > $limite) { continue; }
            $r['lookahead'][] = ['atividade_id' => (int) $a->id, 'codigo' => $a->codigo, 'nome' => $a->nome, 'inicio' => $iv, 'fim' => $fv, 'situacao' => $a->situacao, 'semana' => max($seg0, ExeSemanaService::segunda($iv)),
                'restricoes_abertas' => $a->restricoes_abertas, 'bloqueios' => $a->bloqueios, 'pronta' => in_array($a->situacao, config('execucao.atividade_planejavel'), true) && $a->bloqueios === 0, 'atrasada' => $iv < $hoje && in_array($a->situacao, ['PLANEJADA', 'LIBERADA'], true)];
        }
        usort($r['lookahead'], function ($x, $y) { return [$x['semana'], $x['codigo']] <=> [$y['semana'], $y['codigo']]; });
        return $r;
    }

    /** Busca de fornecedores (cli Forn = -1) por nome ou código, para equipes terceirizadas e equipamentos locados. */
    public function fornecedores(int $empId, string $q): array
    {
        $this->exigir('visualizar'); $this->empAcesso($empId);
        $q = trim($q); if (mb_strlen($q) < 2 && !ctype_digit($q)) { return ['itens' => []]; }
        $esc = str_replace(['%', '_'], ['\%', '\_'], $q);
        $l = $this->db()->table('cli')->where('Forn', -1)->where(function ($w) use ($esc, $q) { $w->where('Razao', 'like', '%' . $esc . '%')->orWhere('Cod', ctype_digit($q) ? (int) $q : -1); })->orderBy('Razao')->limit(20)->get(['Cod', 'Razao']);
        return ['itens' => $l->map(function ($x) { return ['Cod' => (int) $x->Cod, 'Razao' => $x->Razao]; })->all()];
    }
}
