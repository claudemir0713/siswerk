<?php

namespace App\Services\Execucao;

use App\Services\Terreno\TerrenoException;

/**
 * Relatórios do módulo Execução e Diário de Obra. Cada geração (tela ou CSV) é registrada em exe_relatorio_execucoes com usuário,
 * filtros, número de linhas e SHA-256 do conteúdo. Tela exige "visualizar"; CSV exige "relatorios"; a trilha exige "auditar".
 * Os números vêm do mesmo detalhe que alimenta a tela (nada é recalculado por fora). O período (de/ate) usa a coluna "data" de cada linha.
 */
class ExeRelatorioService extends ExeBase
{
    private function periodo(array $f): array
    {
        $de = (string) ($f['de'] ?? ''); $ate = (string) ($f['ate'] ?? '');
        if ($de !== '' && !$this->dataValida($de)) { throw new TerrenoException('Data inicial inválida.'); }
        if ($ate !== '' && !$this->dataValida($ate)) { throw new TerrenoException('Data final inválida.'); }
        if ($de !== '' && $ate !== '' && $de > $ate) { throw new TerrenoException('A data inicial não pode ser posterior à final.'); }
        return [$de ?: null, $ate ?: null];
    }

    private function filtrar(array $l, ?string $de, ?string $ate): array
    {
        if (!$de && !$ate) { return $l; }
        return array_values(array_filter($l, function ($x) use ($de, $ate) { $d = substr((string) ($x['data'] ?? ''), 0, 10); if ($d === '') { return true; } return (!$de || $d >= $de) && (!$ate || $d <= $ate); }));
    }

    public function gerar(int $empId, string $tipo, array $f = [], string $formato = 'TELA'): array
    {
        $this->exigir($formato === 'CSV' ? 'relatorios' : 'visualizar');
        $this->empAcesso($empId);
        if (!isset(config('execucao.relatorios')[$tipo])) { throw new TerrenoException('Relatório inválido.'); }
        [$de, $ate] = $this->periodo($f); $this->cache = [];
        $r = $this->$tipo($empId, $de, $ate, $f);
        $r['linhas'] = $this->filtrar($r['linhas'], $de, $ate);
        if (!empty($r['totais'])) { $r['totais'] = $this->tot($r['linhas'], array_keys($r['totais'])); }
        $r['titulo'] = config('execucao.relatorios')[$tipo]; $r['tipo'] = $tipo; $r['gerado_em'] = date('Y-m-d H:i:s'); $r['filtros'] = ['de' => $de, 'ate' => $ate] + array_intersect_key($f, array_flip(['usuario', 'entidade', 'acao']));
        $hash = hash('sha256', json_encode([$r['colunas'], $r['linhas']], JSON_UNESCAPED_UNICODE));
        $this->db()->table('exe_relatorio_execucoes')->insert(['emp_id' => $empId, 'tipo' => $tipo, 'formato' => $formato, 'filtros' => json_encode($r['filtros']), 'linhas' => count($r['linhas']), 'hash_sha256' => $hash, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'ip' => request()->ip()]);
        $r['hash'] = $hash;
        return $r;
    }

    /** CSV (UTF-8 com BOM, separador ;), com neutralização de fórmulas e linha de totais. */
    public function csv(array $r): string
    {
        $esc = function ($v) { $v = (string) $v; if ($v !== '' && strpbrk($v[0], '=+-@') !== false) { $v = "'" . $v; } return '"' . str_replace('"', '""', $v) . '"'; };
        $fmt = function ($v, $t) { if ($v === null) { return ''; } return in_array($t, ['moeda', 'pct', 'num'], true) ? number_format((float) $v, 2, ',', '') : (string) $v; };
        $o = "\xEF\xBB\xBF" . implode(';', array_map(function ($c) use ($esc) { return $esc($c[1]); }, $r['colunas'])) . "\r\n";
        foreach ($r['linhas'] as $l) { $o .= implode(';', array_map(function ($c) use ($l, $esc, $fmt) { return $esc($fmt($l[$c[0]] ?? null, $c[2])); }, $r['colunas'])) . "\r\n"; }
        if (!empty($r['totais']) && $r['linhas']) { $o .= implode(';', array_map(function ($c, $i) use ($r, $esc, $fmt) { return $esc($i === 0 ? 'TOTAL' : (isset($r['totais'][$c[0]]) ? $fmt($r['totais'][$c[0]], $c[2]) : '')); }, $r['colunas'], array_keys($r['colunas']))) . "\r\n"; }
        return $o;
    }

    private function tot(array $linhas, array $chaves): array { $t = []; foreach ($chaves as $k) { $t[$k] = round(array_sum(array_column($linhas, $k)), 2); } return $t; }
    private $cache = [];
    private function det(int $empId): array { return $this->cache[$empId] ?? ($this->cache[$empId] = app(ExeConsultaService::class)->detalhe($empId)); }
    private function ativ(array $d): array { $m = []; foreach ($d['atividades'] as $a) { $m[$a->id] = $a; } return $m; }
    private function sit(string $chave, $v) { return config('execucao.' . $chave)[$v] ?? $v; }
    private function dias($a, $b): ?int { return ($a && $b) ? (int) ((strtotime($b) - strtotime($a)) / 86400) : null; }

    // ------------------------------------------------------------------ relatórios
    private function LINHA_BASE(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $l = [];
        foreach ($d['atividades'] as $a) { $iv = $a->inicio_prog ?: $a->inicio_base; $fv = $a->fim_prog ?: $a->fim_base; $l[] = ['data' => $a->inicio_base, 'codigo' => $a->codigo, 'atividade' => $a->nome, 'inicio_orig' => $a->inicio_base, 'fim_orig' => $a->fim_base, 'inicio_vig' => $iv, 'fim_vig' => $fv, 'desvio_dias' => $this->dias($a->fim_base, $fv), 'qtd' => (float) $a->qtd_prevista, 'und' => $a->und, 'valor' => (float) $a->valor_previsto]; }
        return ['colunas' => [['codigo', 'EAP', 'txt'], ['atividade', 'Atividade', 'txt'], ['inicio_orig', 'Início (base)', 'txt'], ['fim_orig', 'Fim (base)', 'txt'], ['inicio_vig', 'Início vigente', 'txt'], ['fim_vig', 'Fim vigente', 'txt'], ['desvio_dias', 'Desvio do fim (dias)', 'txt'], ['qtd', 'Quantidade', 'num'], ['und', 'Un.', 'txt'], ['valor', 'Valor previsto', 'moeda']], 'linhas' => $l, 'totais' => []];
    }

    private function ATIVIDADES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $l = [];
        foreach ($d['atividades'] as $a) { $l[] = ['data' => $a->inicio_base, 'codigo' => $a->codigo, 'atividade' => $a->nome, 'local' => (config('execucao.tipos_local')[$a->local_tipo] ?? $a->local_tipo) . ($a->local_descricao ? ' • ' . $a->local_descricao : ''), 'responsavel' => (string) $a->responsavel, 'situacao' => $this->sit('situacoes_atividade', $a->situacao), 'previsto' => (float) $a->qtd_prevista, 'executado' => (float) $a->acum_aprovado, 'perc' => (float) $a->perc_exec, 'valor' => (float) $a->valor_previsto]; }
        return ['colunas' => [['codigo', 'EAP', 'txt'], ['atividade', 'Atividade', 'txt'], ['local', 'Local', 'txt'], ['responsavel', 'Responsável', 'txt'], ['situacao', 'Situação', 'txt'], ['previsto', 'Previsto', 'num'], ['executado', 'Executado (aprovado)', 'num'], ['perc', '% executado', 'pct'], ['valor', 'Valor previsto', 'moeda']], 'linhas' => $l, 'totais' => ['valor' => 0]];
    }

    private function SEMANAS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $m = $this->ativ($d); $l = [];
        foreach ($d['semanas'] as $s) { foreach ($s->itens as $it) { $a = $m[$it['atividade_id']] ?? null; $l[] = ['data' => $s->inicio, 'semana' => $s->inicio . ' a ' . $s->fim, 'situacao' => $this->sit('situacoes_semana', $s->situacao), 'atividade' => $a ? $a->codigo . ' — ' . $a->nome : '', 'comprometido' => $it['total'], 'comprometida_por' => (string) $s->comprometida_por]; } }
        return ['colunas' => [['semana', 'Semana', 'txt'], ['situacao', 'Situação', 'txt'], ['atividade', 'Atividade', 'txt'], ['comprometido', 'Comprometido', 'num'], ['comprometida_por', 'Comprometida por', 'txt']], 'linhas' => $l, 'totais' => []];
    }

    private function PPC(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $l = [];
        foreach ($d['ppc'] as $p) { $l[] = ['data' => $p['inicio'], 'semana' => $p['inicio'] . ' a ' . $p['fim'], 'atividades' => $p['atividades'], 'cumpridas' => $p['cumpridas'], 'ppc' => $p['ppc'], 'ppc_qtd' => $p['ppc_qtd'], 'em_andamento' => $p['em_andamento'] ? 'sim' : 'não', 'causas' => implode(' · ', array_map(function ($c) { return (config('execucao.tipos_ocorrencia')[$c['tipo']] ?? $c['tipo']) . ' (' . $c['horas'] . ' h)'; }, $p['causas']))]; }
        return ['colunas' => [['semana', 'Semana', 'txt'], ['atividades', 'Atividades', 'txt'], ['cumpridas', 'Cumpridas', 'txt'], ['ppc', 'PPC %', 'pct'], ['ppc_qtd', 'PPC por quantidade %', 'pct'], ['em_andamento', 'Em andamento', 'txt'], ['causas', 'Causas', 'txt']], 'linhas' => $l, 'totais' => []];
    }

    private function RESTRICOES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $m = $this->ativ($d); $l = [];
        foreach ($d['restricoes'] as $r) { $a = $m[$r->atividade_id] ?? null; $l[] = ['data' => substr($r->created_at, 0, 10), 'atividade' => $a ? $a->codigo . ' — ' . $a->nome : '', 'tipo' => $this->sit('tipos_restricao', $r->tipo), 'descricao' => $r->descricao, 'bloqueia' => $r->bloqueadora ? 'sim' : 'não', 'prazo' => (string) $r->prazo, 'responsavel' => (string) $r->responsavel, 'situacao' => $this->sit('situacoes_restricao', $r->situacao), 'tratativa' => (string) $r->tratativa]; }
        return ['colunas' => [['atividade', 'Atividade', 'txt'], ['tipo', 'Tipo', 'txt'], ['descricao', 'Descrição', 'txt'], ['bloqueia', 'Bloqueia', 'txt'], ['prazo', 'Prazo', 'txt'], ['responsavel', 'Responsável', 'txt'], ['situacao', 'Situação', 'txt'], ['tratativa', 'Tratativa', 'txt']], 'linhas' => $l, 'totais' => []];
    }

    private function RECURSOS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $m = $this->ativ($d); $eq = []; foreach ($d['equipes'] as $x) { $eq[$x->id] = $x->nome; } $qp = []; foreach ($d['equipamentos'] as $x) { $qp[$x->id] = $x->nome; } $l = [];
        foreach ($d['alocacoes'] as $a) { $at = $m[$a->atividade_id] ?? null; $l[] = ['data' => $a->inicio, 'atividade' => $at ? $at->codigo . ' — ' . $at->nome : '', 'recurso' => $a->recurso === 'EQUIPE' ? 'Equipe' : 'Equipamento', 'nome' => $a->recurso === 'EQUIPE' ? ($eq[$a->equipe_id] ?? '') : ($qp[$a->equipamento_id] ?? ''), 'inicio' => $a->inicio, 'fim' => $a->fim, 'quantidade' => $a->quantidade, 'horas_dia' => (float) $a->horas_dia, 'situacao' => $this->sit('situacoes_alocacao', $a->situacao)]; }
        return ['colunas' => [['atividade', 'Atividade', 'txt'], ['recurso', 'Recurso', 'txt'], ['nome', 'Nome', 'txt'], ['inicio', 'Início', 'txt'], ['fim', 'Fim', 'txt'], ['quantidade', 'Qtd', 'txt'], ['horas_dia', 'Horas/dia', 'num'], ['situacao', 'Situação', 'txt']], 'linhas' => $l, 'totais' => []];
    }

    private function DIARIOS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $l = [];
        foreach ($d['diarios'] as $g) { $l[] = ['data' => $g->data, 'situacao' => $this->sit('situacoes_diario', $g->situacao), 'clima' => (config('execucao.climas')[$g->clima_manha] ?? '') . ' / ' . (config('execucao.climas')[$g->clima_tarde] ?? ''), 'efetivo' => (int) $g->efetivo_proprio + (int) $g->efetivo_terceiros, 'apontamentos' => count($g->apontamentos), 'ocorrencias' => count($g->ocorrencias), 'horas_improdutivas' => (float) $g->horas_improdutivas, 'elaborado_por' => (string) $g->elaborado_por, 'conferido_por' => (string) $g->conferido_por, 'aprovado_por' => (string) $g->aprovado_por]; }
        return ['colunas' => [['data', 'Data', 'txt'], ['situacao', 'Situação', 'txt'], ['clima', 'Clima', 'txt'], ['efetivo', 'Efetivo', 'txt'], ['apontamentos', 'Apontamentos', 'txt'], ['ocorrencias', 'Ocorrências', 'txt'], ['horas_improdutivas', 'Horas improdutivas', 'num'], ['elaborado_por', 'Elaborado por', 'txt'], ['conferido_por', 'Conferido por', 'txt'], ['aprovado_por', 'Aprovado por', 'txt']], 'linhas' => $l, 'totais' => ['horas_improdutivas' => 0]];
    }

    private function APONTAMENTOS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $m = $this->ativ($d); $l = [];
        foreach ($d['diarios'] as $g) { foreach ($g->apontamentos as $a) { $at = $m[$a->atividade_id] ?? null; $l[] = ['data' => $g->data, 'atividade' => $at ? $at->codigo . ' — ' . $at->nome : '', 'quantidade' => (float) $a->quantidade, 'und' => $at ? $at->und : '', 'horas' => (float) $a->horas, 'situacao' => $a->situacao === 'APROVADO' ? 'Aprovado' : ($a->situacao === 'ENVIADO' ? 'Enviado' : 'Rascunho'), 'excedente' => (float) $a->excedente_qtd, 'autorizado_por' => (string) $a->excedente_autorizado_por, 'justificativa' => (string) $a->justificativa_excedente]; } }
        return ['colunas' => [['data', 'Data', 'txt'], ['atividade', 'Atividade', 'txt'], ['quantidade', 'Quantidade', 'num'], ['und', 'Un.', 'txt'], ['horas', 'Horas', 'num'], ['situacao', 'Situação', 'txt'], ['excedente', 'Acima do previsto', 'num'], ['autorizado_por', 'Autorizado por', 'txt'], ['justificativa', 'Justificativa', 'txt']], 'linhas' => $l, 'totais' => ['horas' => 0]];
    }

    private function AVANCO(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $l = [];
        foreach ($d['fechamentos'] as $x) { $l[] = ['data' => $x->data_corte, 'competencia' => $x->competencia, 'versao' => 'V' . $x->versao, 'situacao' => $x->situacao === 'FECHADO' ? 'Fechado' : 'Superado', 'planejado' => (float) $x->planejado_pct, 'realizado' => (float) $x->realizado_pct, 'valor' => (float) $x->valor_executado, 'fechado_por' => (string) $x->fechado_por, 'hash' => substr($x->hash_conteudo, 0, 16)]; }
        return ['colunas' => [['competencia', 'Competência', 'txt'], ['versao', 'Versão', 'txt'], ['data', 'Corte', 'txt'], ['situacao', 'Situação', 'txt'], ['planejado', 'Planejado %', 'pct'], ['realizado', 'Realizado %', 'pct'], ['valor', 'Valor executado', 'moeda'], ['fechado_por', 'Fechado por', 'txt'], ['hash', 'Hash', 'txt']], 'linhas' => $l, 'totais' => ['valor' => 0]];
    }

    private function PRODUTIVIDADE(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $l = [];
        foreach ($d['produtividade'] as $p) { $l[] = ['codigo' => $p['codigo'], 'atividade' => $p['nome'], 'qtd' => $p['qtd'], 'und' => $p['und'], 'horas' => $p['horas'], 'meta' => $p['meta'], 'realizado' => $p['realizado'], 'variacao' => $p['variacao_pct'], 'desvio_hh' => $p['desvio_hh']]; }
        return ['colunas' => [['codigo', 'EAP', 'txt'], ['atividade', 'Atividade', 'txt'], ['qtd', 'Quantidade', 'num'], ['und', 'Un.', 'txt'], ['horas', 'Horas (hh)', 'num'], ['meta', 'Meta (un/hh)', 'num'], ['realizado', 'Realizado (un/hh)', 'num'], ['variacao', 'Variação %', 'pct'], ['desvio_hh', 'Desvio hh', 'num']], 'linhas' => $l, 'totais' => []];
    }

    private function IMPEDIMENTOS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $l = [];
        foreach ($d['impedimentos'] as $i) { $l[] = ['data' => substr($i->created_at, 0, 10), 'codigo' => $i->codigo, 'tipo' => $this->sit('tipos_ocorrencia', $i->tipo), 'prioridade' => $this->sit('prioridades', $i->prioridade), 'descricao' => $i->descricao, 'causa' => $i->causa, 'impacto_dias' => (float) $i->impacto_dias, 'impacto_horas' => (float) $i->impacto_horas, 'responsavel' => (string) $i->responsavel, 'prazo' => (string) $i->prazo, 'situacao' => $this->sit('situacoes_impedimento', $i->situacao), 'vencido' => $i->vencido ? 'sim' : 'não']; }
        return ['colunas' => [['codigo', 'Código', 'txt'], ['tipo', 'Tipo', 'txt'], ['prioridade', 'Prioridade', 'txt'], ['descricao', 'Descrição', 'txt'], ['causa', 'Causa', 'txt'], ['impacto_dias', 'Impacto (dias)', 'num'], ['impacto_horas', 'Horas', 'num'], ['responsavel', 'Responsável', 'txt'], ['prazo', 'Prazo', 'txt'], ['situacao', 'Situação', 'txt'], ['vencido', 'Vencido', 'txt']], 'linhas' => $l, 'totais' => ['impacto_dias' => 0, 'impacto_horas' => 0]];
    }

    private function ALTERACOES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $l = [];
        foreach ($d['alteracoes'] as $a) { $l[] = ['data' => substr($a->created_at, 0, 10), 'codigo' => $a->codigo, 'titulo' => $a->titulo, 'origem' => $this->sit('origens_alteracao', $a->origem), 'prazo' => $a->impacto_prazo_dias === null ? null : (float) $a->impacto_prazo_dias, 'custo' => $a->impacto_custo === null ? null : (float) $a->impacto_custo, 'cobranca' => $a->cobranca ? $this->sit('cobrancas', $a->cobranca) : '', 'valor_cobrado' => $a->cobranca_valor === null ? null : (float) $a->cobranca_valor, 'situacao' => $this->sit('situacoes_alteracao', $a->situacao), 'decidida_por' => (string) $a->decidida_por]; }
        return ['colunas' => [['codigo', 'Código', 'txt'], ['titulo', 'Título', 'txt'], ['origem', 'Origem', 'txt'], ['prazo', 'Impacto prazo (dias)', 'num'], ['custo', 'Impacto custo', 'moeda'], ['cobranca', 'Cobrança', 'txt'], ['valor_cobrado', 'Valor cobrado', 'moeda'], ['situacao', 'Situação', 'txt'], ['decidida_por', 'Decidida por', 'txt']], 'linhas' => $l, 'totais' => ['custo' => 0, 'valor_cobrado' => 0]];
    }

    private function REPROGRAMACOES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $d = $this->det($empId); $m = $this->ativ($d); $l = [];
        foreach ($d['reprogramacoes'] as $r) { foreach ($r->itens as $i) { $a = $m[$i->atividade_id] ?? null; $l[] = ['data' => substr($r->created_at, 0, 10), 'versao' => 'Plano V' . ($r->versao + 1), 'situacao' => $this->sit('situacoes_reprogramacao', $r->situacao), 'causa' => $this->sit('causas_reprogramacao', $r->causa), 'atividade' => $a ? $a->codigo . ' — ' . $a->nome : '', 'de' => $i->inicio_anterior . ' a ' . $i->fim_anterior, 'para' => $i->inicio_novo . ' a ' . $i->fim_novo, 'atraso_termino' => (float) $r->atraso_termino_dias, 'solicitada_por' => (string) $r->solicitada_por, 'decidida_por' => (string) $r->decidida_por]; } }
        return ['colunas' => [['versao', 'Versão', 'txt'], ['situacao', 'Situação', 'txt'], ['causa', 'Causa', 'txt'], ['atividade', 'Atividade', 'txt'], ['de', 'De', 'txt'], ['para', 'Para', 'txt'], ['atraso_termino', 'Atraso do término (dias)', 'num'], ['solicitada_por', 'Solicitada por', 'txt'], ['decidida_por', 'Decidida por', 'txt']], 'linhas' => $l, 'totais' => []];
    }

    private function AUDITORIA(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $this->exigir('auditar');
        $l = []; foreach (app(ExeAuditoriaService::class)->historico($empId, ['de' => $de, 'ate' => $ate] + $f, 3000) as $x) { $l[] = ['data' => substr($x->created_at, 0, 10), 'quando' => $x->created_at, 'entidade' => (string) $x->entidade, 'acao' => $x->acao, 'usuario' => (string) $x->usuario, 'origem' => (string) $x->origem, 'justificativa' => (string) $x->justificativa]; }
        return ['colunas' => [['quando', 'Quando', 'txt'], ['entidade', 'Entidade', 'txt'], ['acao', 'Ação', 'txt'], ['usuario', 'Usuário', 'txt'], ['origem', 'Origem', 'txt'], ['justificativa', 'Justificativa', 'txt']], 'linhas' => $l, 'totais' => []];
    }
}
