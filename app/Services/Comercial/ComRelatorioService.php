<?php

namespace App\Services\Comercial;

use App\Services\Terreno\TerrenoException;

/**
 * Relatórios gerenciais do Comercial e Vendas. Cada geração (tela ou CSV) é registrada em com_relatorio_execucoes com o
 * usuário, os filtros, o número de linhas e o SHA-256 do conteúdo, para saber quem extraiu o quê. A exportação exige a
 * permissão "relatorios"; a visualização em tela exige "visualizar". Os dados vêm das tabelas com_* (nada de cálculo novo
 * aqui: a carteira vem de ComCarteiraService e a comissão de ComComissaoService).
 */
class ComRelatorioService extends ComBase
{
    private function periodo(array $f): array
    {
        $de = (string) ($f['de'] ?? ''); $ate = (string) ($f['ate'] ?? '');
        if ($de !== '' && !$this->dataValida($de)) { throw new TerrenoException('Data inicial inválida.'); }
        if ($ate !== '' && !$this->dataValida($ate)) { throw new TerrenoException('Data final inválida.'); }
        if ($de !== '' && $ate !== '' && $de > $ate) { throw new TerrenoException('A data inicial não pode ser posterior à final.'); }
        return [$de ?: null, $ate ?: null];
    }

    public function gerar(int $empId, string $tipo, array $f = [], string $formato = 'TELA'): array
    {
        $this->exigir($formato === 'CSV' ? 'relatorios' : 'visualizar');
        $this->empAcesso($empId);
        if (!isset(config('comercial.relatorios')[$tipo])) { throw new TerrenoException('Relatório inválido.'); }
        [$de, $ate] = $this->periodo($f);
        $r = $this->$tipo($empId, $de, $ate, $f);
        $r['titulo'] = config('comercial.relatorios')[$tipo]; $r['tipo'] = $tipo; $r['gerado_em'] = date('Y-m-d H:i:s'); $r['filtros'] = ['de' => $de, 'ate' => $ate] + array_intersect_key($f, array_flip(['usuario', 'entidade']));
        $hash = hash('sha256', json_encode([$r['colunas'], $r['linhas']], JSON_UNESCAPED_UNICODE));
        $this->db()->table('com_relatorio_execucoes')->insert(['emp_id' => $empId, 'tipo' => $tipo, 'formato' => $formato, 'filtros' => json_encode($r['filtros']), 'linhas' => count($r['linhas']), 'hash_sha256' => $hash, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'ip' => request()->ip()]);
        $r['hash'] = $hash;
        return $r;
    }

    /** CSV (UTF-8 com BOM, separador ;) com a linha de totais, quando houver. */
    public function csv(array $r): string
    {
        $esc = function ($v) { $v = (string) $v; if ($v !== '' && strpbrk($v[0], '=+-@') !== false) { $v = "'" . $v; } return '"' . str_replace('"', '""', $v) . '"'; };
        $fmt = function ($v, $t) { if ($v === null) { return ''; } return in_array($t, ['moeda', 'pct'], true) ? number_format((float) $v, 2, ',', '') : (string) $v; };
        $o = "\xEF\xBB\xBF" . implode(';', array_map(function ($c) use ($esc) { return $esc($c[1]); }, $r['colunas'])) . "\r\n";
        foreach ($r['linhas'] as $l) { $o .= implode(';', array_map(function ($c) use ($l, $esc, $fmt) { return $esc($fmt($l[$c[0]] ?? null, $c[2])); }, $r['colunas'])) . "\r\n"; }
        if (!empty($r['totais'])) { $o .= implode(';', array_map(function ($c, $i) use ($r, $esc, $fmt) { return $esc($i === 0 ? 'TOTAL' : (isset($r['totais'][$c[0]]) ? $fmt($r['totais'][$c[0]], $c[2]) : '')); }, $r['colunas'], array_keys($r['colunas']))) . "\r\n"; }
        return $o;
    }

    private function tot(array $linhas, array $chaves): array { $t = []; foreach ($chaves as $k) { $t[$k] = round(array_sum(array_column($linhas, $k)), 2); } return $t; }

    private function VENDAS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $q = $this->db()->table('com_contratos as c')->join('emp_unidades as u', 'u.id', '=', 'c.unidade_id')->leftJoin('com_comissoes as m', 'm.contrato_id', '=', 'c.id')->where('c.emp_id', $empId)->where('c.situacao', 'ATIVO')->orderBy('c.ativado_em');
        if ($de) { $q->where('c.ativado_em', '>=', $de . ' 00:00:00'); } if ($ate) { $q->where('c.ativado_em', '<=', $ate . ' 23:59:59'); }
        $cs = $q->get(['c.id', 'c.numero', 'c.preco', 'c.permuta_valor', 'c.saldo_financeiro', 'c.ativado_em', 'u.numero as unidade', 'm.corretor']);
        $cli = $this->db()->table('com_contrato_partes as p')->join('com_leads as l', 'l.id', '=', 'p.lead_id')->whereIn('p.contrato_id', $cs->pluck('id')->all() ?: [0])->where('p.papel', 'COMPRADOR')->orderBy('p.id')->get(['p.contrato_id', 'l.nome'])->groupBy('contrato_id');
        $l = []; foreach ($cs as $c) { $l[] = ['contrato' => $c->numero, 'unidade' => $c->unidade, 'cliente' => $cli[$c->id][0]->nome ?? '—', 'corretor' => $c->corretor ?: '—', 'ativado_em' => substr((string) $c->ativado_em, 0, 10), 'preco' => (float) $c->preco, 'permuta' => (float) $c->permuta_valor, 'saldo' => (float) $c->saldo_financeiro]; }
        return ['colunas' => [['contrato', 'Contrato', 'txt'], ['unidade', 'Unidade', 'txt'], ['cliente', 'Cliente', 'txt'], ['corretor', 'Corretor', 'txt'], ['ativado_em', 'Ativação', 'data'], ['preco', 'Preço', 'moeda'], ['permuta', 'Permuta', 'moeda'], ['saldo', 'Saldo financeiro', 'moeda']], 'linhas' => $l, 'totais' => $this->tot($l, ['preco', 'permuta', 'saldo'])];
    }

    private function ESTOQUE(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $esp = app(ComConsultaService::class)->espelho($empId); $nomes = config('comercial.situacoes_unidade'); $g = [];
        foreach ($esp['unidades'] as $u) { $s = $u['situacao']; $g[$s] = $g[$s] ?? ['qtd' => 0, 'vgv' => 0.0]; $g[$s]['qtd']++; $g[$s]['vgv'] += (float) ($u['preco'] ?? 0); }
        $l = []; foreach ($g as $s => $x) { $l[] = ['situacao' => $nomes[$s] ?? $s, 'qtd' => $x['qtd'], 'vgv' => round($x['vgv'], 2)]; }
        return ['colunas' => [['situacao', 'Situação', 'txt'], ['qtd', 'Unidades', 'num'], ['vgv', 'VGV (tabela de referência)', 'moeda']], 'linhas' => $l, 'totais' => $this->tot($l, ['qtd', 'vgv'])];
    }

    private function FUNIL(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $db = $this->db(); $l = [];
        $q = $db->table('com_oportunidades')->where('emp_id', $empId); if ($de) { $q->where('created_at', '>=', $de . ' 00:00:00'); } if ($ate) { $q->where('created_at', '<=', $ate . ' 23:59:59'); }
        foreach ($q->selectRaw('etapa, count(*) as n')->groupBy('etapa')->get() as $x) { $l[] = ['origem' => 'Oportunidades', 'situacao' => $x->etapa, 'qtd' => (int) $x->n, 'valor' => 0.0]; }
        $q = $db->table('com_propostas')->where('emp_id', $empId); if ($de) { $q->where('created_at', '>=', $de . ' 00:00:00'); } if ($ate) { $q->where('created_at', '<=', $ate . ' 23:59:59'); }
        foreach ($q->selectRaw('situacao, count(*) as n, sum(preco_proposto) as v')->groupBy('situacao')->get() as $x) { $l[] = ['origem' => 'Propostas', 'situacao' => $x->situacao, 'qtd' => (int) $x->n, 'valor' => round((float) $x->v, 2)]; }
        return ['colunas' => [['origem', 'Origem', 'txt'], ['situacao', 'Situação/Etapa', 'txt'], ['qtd', 'Quantidade', 'num'], ['valor', 'Valor proposto', 'moeda']], 'linhas' => $l, 'totais' => $this->tot($l, ['qtd', 'valor'])];
    }

    private function CARTEIRA(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $c = app(ComCarteiraService::class)->carteira($empId); $fx = config('comercial.aging_faixas'); $l = [];
        foreach ($c['contratos'] as $x) { $l[] = ['contrato' => $x['contrato_numero'], 'unidade' => $x['unidade_numero'], 'cliente' => $x['cliente'], 'total' => $x['total'], 'recebido' => $x['recebido'], 'saldo' => $x['saldo'], 'a_vencer' => $x['a_vencer'], 'vencido' => $x['vencido'], 'f1' => $x['aging'][0], 'f2' => $x['aging'][1], 'f3' => $x['aging'][2], 'f4' => $x['aging'][3]]; }
        $col = [['contrato', 'Contrato', 'txt'], ['unidade', 'Unidade', 'txt'], ['cliente', 'Cliente', 'txt'], ['total', 'Total financeiro', 'moeda'], ['recebido', 'Recebido', 'moeda'], ['saldo', 'Saldo a receber', 'moeda'], ['a_vencer', 'A vencer', 'moeda'], ['vencido', 'Vencido', 'moeda']];
        foreach ($fx as $i => $x) { $col[] = ['f' . ($i + 1), $x[1] >= 99999 ? 'Vencido > ' . ($x[0] - 1) . ' dias' : 'Vencido ' . $x[0] . '-' . $x[1] . ' dias', 'moeda']; }
        return ['colunas' => $col, 'linhas' => $l, 'totais' => $this->tot($l, ['total', 'recebido', 'saldo', 'a_vencer', 'vencido', 'f1', 'f2', 'f3', 'f4'])];
    }

    private function INADIMPLENCIA(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $c = app(ComCarteiraService::class)->carteira($empId); $l = [];
        foreach ($c['contratos'] as $x) { if ($x['vencido'] > 0.004) { $l[] = ['contrato' => $x['contrato_numero'], 'unidade' => $x['unidade_numero'], 'cliente' => $x['cliente'], 'vencido' => $x['vencido'], 'total' => $x['total'], 'pct' => $x['inadimplencia_pct']]; } }
        usort($l, function ($a, $b) { return $b['vencido'] <=> $a['vencido']; });
        return ['colunas' => [['contrato', 'Contrato', 'txt'], ['unidade', 'Unidade', 'txt'], ['cliente', 'Cliente', 'txt'], ['vencido', 'Valor vencido', 'moeda'], ['total', 'Total financeiro', 'moeda'], ['pct', '% do contrato', 'pct']], 'linhas' => $l, 'totais' => $this->tot($l, ['vencido', 'total'])];
    }

    private function COMISSOES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $l = []; $nom = config('comercial.situacoes_comissao');
        foreach (app(ComComissaoService::class)->listar($empId) as $c) { $p = $c->posicao; $l[] = ['contrato' => $c->contrato_numero, 'unidade' => $c->unidade_numero, 'corretor' => $c->corretor ?: '—', 'situacao' => $nom[$c->situacao] ?? $c->situacao, 'base' => (float) $c->base_valor, 'previsto' => $p['previsto'], 'liberado' => $p['liberado'], 'pago' => $p['pago'], 'a_pagar' => round($p['liberado'] - $p['pago'], 2)]; }
        return ['colunas' => [['contrato', 'Contrato', 'txt'], ['unidade', 'Unidade', 'txt'], ['corretor', 'Corretor', 'txt'], ['situacao', 'Situação', 'txt'], ['base', 'Base', 'moeda'], ['previsto', 'Previsto', 'moeda'], ['liberado', 'Liberado', 'moeda'], ['pago', 'Pago', 'moeda'], ['a_pagar', 'Liberado a pagar', 'moeda']], 'linhas' => $l, 'totais' => $this->tot($l, ['base', 'previsto', 'liberado', 'pago', 'a_pagar'])];
    }

    private function RENEGOCIACOES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $q = $this->db()->table('com_renegociacoes as g')->join('com_contratos as c', 'c.id', '=', 'g.contrato_id')->where('g.emp_id', $empId)->orderBy('g.id'); if ($de) { $q->where('g.created_at', '>=', $de . ' 00:00:00'); } if ($ate) { $q->where('g.created_at', '<=', $ate . ' 23:59:59'); }
        $t = config('comercial.tipos_renegociacao'); $s = config('comercial.situacoes_renegociacao'); $l = [];
        foreach ($q->get(['g.*', 'c.numero as contrato']) as $g) { $l[] = ['numero' => $g->numero, 'contrato' => $g->contrato, 'tipo' => $t[$g->tipo] ?? $g->tipo, 'situacao' => $s[$g->situacao] ?? $g->situacao, 'antes' => (float) $g->saldo_antes, 'depois' => (float) $g->saldo_depois, 'desconto' => (float) $g->desconto, 'acrescimos' => (float) $g->acrescimos, 'criada_por' => $g->criado_por, 'decidida_por' => $g->decidido_por ?: '—']; }
        return ['colunas' => [['numero', 'Renegociação', 'txt'], ['contrato', 'Contrato', 'txt'], ['tipo', 'Tipo', 'txt'], ['situacao', 'Situação', 'txt'], ['antes', 'Saldo antes', 'moeda'], ['depois', 'Saldo depois', 'moeda'], ['desconto', 'Desconto', 'moeda'], ['acrescimos', 'Juros/encargos', 'moeda'], ['criada_por', 'Preparada por', 'txt'], ['decidida_por', 'Decidida por', 'txt']], 'linhas' => $l, 'totais' => $this->tot($l, ['antes', 'depois', 'desconto', 'acrescimos'])];
    }

    private function PERMUTAS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $q = $this->db()->table('com_permutas as p')->join('emp_unidades as u', 'u.id', '=', 'p.unidade_id')->where('p.emp_id', $empId)->orderBy('p.id'); if ($de) { $q->where('p.created_at', '>=', $de . ' 00:00:00'); } if ($ate) { $q->where('p.created_at', '<=', $ate . ' 23:59:59'); }
        $t = config('comercial.tipos_bem_permuta'); $s = config('comercial.situacoes_permuta'); $l = [];
        foreach ($q->get(['p.*', 'u.numero as unidade']) as $p) { $l[] = ['numero' => $p->numero, 'unidade' => $p->unidade, 'tipo' => $t[$p->tipo_bem] ?? $p->tipo_bem, 'situacao' => $s[$p->situacao] ?? $p->situacao, 'informado' => (float) $p->valor_informado, 'avaliado' => (float) $p->valor_avaliado, 'aprovado' => (float) $p->valor_aprovado]; }
        return ['colunas' => [['numero', 'Permuta', 'txt'], ['unidade', 'Unidade', 'txt'], ['tipo', 'Bem', 'txt'], ['situacao', 'Situação', 'txt'], ['informado', 'Informado', 'moeda'], ['avaliado', 'Avaliado', 'moeda'], ['aprovado', 'Aprovado', 'moeda']], 'linhas' => $l, 'totais' => $this->tot($l, ['informado', 'avaliado', 'aprovado'])];
    }

    private function AUDITORIA(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $this->exigir('auditar');
        $l = app(ComAuditoriaService::class)->historico($empId, ['de' => $de, 'ate' => $ate] + $f, 2000);
        $rows = []; foreach ($l as $h) { $rows[] = ['quando' => (string) $h->created_at, 'entidade' => $h->entidade ?: '—', 'registro' => $h->entidade_id ?: '', 'acao' => $h->acao, 'usuario' => $h->usuario ?: '—', 'origem' => $h->origem ?: '', 'justificativa' => (string) $h->justificativa]; }
        return ['colunas' => [['quando', 'Quando', 'txt'], ['entidade', 'Entidade', 'txt'], ['registro', 'Registro', 'txt'], ['acao', 'Ação', 'txt'], ['usuario', 'Usuário', 'txt'], ['origem', 'Origem', 'txt'], ['justificativa', 'Justificativa', 'txt']], 'linhas' => $rows, 'totais' => []];
    }
}
