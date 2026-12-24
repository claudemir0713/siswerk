<?php

namespace App\Services\Suprimentos;

use App\Services\Terreno\TerrenoException;

/**
 * Relatórios do módulo Suprimentos e Contratos. Cada geração (tela ou CSV) é registrada em sup_relatorio_execucoes com usuário,
 * filtros, número de linhas e SHA-256 do conteúdo. Visualização em tela exige "visualizar"; exportação CSV exige "relatorios";
 * a trilha exige "auditar". Os números vêm dos próprios serviços do módulo (nada é recalculado por fora). O filtro de período
 * (de/ate) usa a data de criação de cada registro.
 */
class SupRelatorioService extends SupBase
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
        if (!isset(config('suprimentos.relatorios')[$tipo])) { throw new TerrenoException('Relatório inválido.'); }
        [$de, $ate] = $this->periodo($f);
        $r = $this->$tipo($empId, $de, $ate, $f);
        $r['linhas'] = $this->filtrar($r['linhas'], $de, $ate);
        if (!empty($r['totais'])) { $r['totais'] = $this->tot($r['linhas'], array_keys($r['totais'])); }
        $r['titulo'] = config('suprimentos.relatorios')[$tipo]; $r['tipo'] = $tipo; $r['gerado_em'] = date('Y-m-d H:i:s'); $r['filtros'] = ['de' => $de, 'ate' => $ate] + array_intersect_key($f, array_flip(['usuario', 'entidade', 'acao']));
        $hash = hash('sha256', json_encode([$r['colunas'], $r['linhas']], JSON_UNESCAPED_UNICODE));
        $this->db()->table('sup_relatorio_execucoes')->insert(['emp_id' => $empId, 'tipo' => $tipo, 'formato' => $formato, 'filtros' => json_encode($r['filtros']), 'linhas' => count($r['linhas']), 'hash_sha256' => $hash, 'usuario_id' => auth()->id(), 'usuario' => $this->usuario(), 'ip' => request()->ip()]);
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
    private function mes($m) { $p = explode('-', (string) $m); return count($p) === 2 ? $p[1] . '/' . $p[0] : (string) $m; }

    // ------------------------------------------------------------------ relatórios

    private function PLANO(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $vig = collect(app(SupPlanoService::class)->listar($empId))->firstWhere('situacao', 'VIGENTE'); $l = [];
        foreach ($vig ? $vig->itens : [] as $i) { $l[] = ['mes' => $this->mes($i->mes), 'tipo' => config('suprimentos.tipos_item')[$i->tipo] ?? $i->tipo, 'descricao' => $i->descricao, 'unidade' => $i->unidade, 'orcado' => (float) $i->qtd_orcada, 'solicitado' => (float) $i->solicitado, 'saldo' => (float) $i->saldo, 'valor' => (float) $i->valor_estimado, 'data' => $vig->created_at]; }
        return ['colunas' => [['mes', 'Mês', 'txt'], ['tipo', 'Tipo', 'txt'], ['descricao', 'Item', 'txt'], ['unidade', 'Un.', 'txt'], ['orcado', 'Qtd orçada', 'num'], ['solicitado', 'Solicitado', 'num'], ['saldo', 'Saldo', 'num'], ['valor', 'Valor estimado', 'moeda']], 'linhas' => $l, 'totais' => ['valor' => 0]];
    }

    private function SOLICITACOES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $l = [];
        foreach (app(SupSolicitacaoService::class)->listar($empId) as $s) { $l[] = ['numero' => $s->numero, 'plano' => isset($s->origem) ? 'Almoxarifado' : 'V' . $s->plano_versao, 'status' => $s->status_legado, 'situacao' => config('suprimentos.situacoes_solicitacao')[$s->situacao] ?? $s->situacao, 'itens' => count($s->itens), 'valor' => (float) $s->valor_estimado, 'excedente' => $s->excedente ? 'Sim' : 'Não', 'pedidos' => (int) $s->pedidos, 'usuario' => $s->usuario, 'data' => $s->created_at]; }
        return ['colunas' => [['numero', 'Solicitação', 'txt'], ['plano', 'Plano', 'txt'], ['status', 'Status em compras', 'txt'], ['situacao', 'Situação', 'txt'], ['itens', 'Itens', 'num'], ['valor', 'Valor estimado', 'moeda'], ['excedente', 'Excedente', 'txt'], ['pedidos', 'Pedidos', 'num'], ['usuario', 'Solicitante', 'txt']], 'linhas' => $l, 'totais' => ['valor' => 0]];
    }

    private function COTACOES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $l = [];
        foreach (app(SupCotacaoService::class)->listar($empId) as $c) {
            $adj = in_array($c->situacao, ['AGUARDA_APROVACAO', 'ADJUDICADA'], true) ? (float) $c->valor_adjudicado : 0.0;
            $l[] = ['numero' => $c->numero, 'descricao' => $c->descricao, 'situacao' => config('suprimentos.situacoes_cotacao')[$c->situacao] ?? $c->situacao, 'itens' => count($c->mapa['itens']), 'fornecedores' => count($c->mapa['fornecedores']), 'propostas' => (int) $c->mapa['validas'], 'orcado' => (float) $c->valor_orcado, 'adjudicado' => $adj, 'economia' => $adj > 0 ? round((float) $c->valor_orcado - $adj, 2) : 0.0, 'nao_menor' => (float) $c->nao_menor_pct, 'dispensa' => $c->dispensa_minimo ? 'Sim' : 'Não', 'decidido_por' => $c->decidido_por ?: '—', 'data' => $c->created_at];
        }
        return ['colunas' => [['numero', 'Cotação', 'txt'], ['descricao', 'Descrição', 'txt'], ['situacao', 'Situação', 'txt'], ['itens', 'Itens', 'num'], ['fornecedores', 'Fornecedores', 'num'], ['propostas', 'Propostas válidas', 'num'], ['orcado', 'Orçado', 'moeda'], ['adjudicado', 'Adjudicado', 'moeda'], ['economia', 'Economia (orçado − adjudicado)', 'moeda'], ['nao_menor', 'Vencedor acima do menor (%)', 'pct'], ['dispensa', 'Mínimo dispensado', 'txt'], ['decidido_por', 'Decidido por', 'txt']], 'linhas' => $l, 'totais' => ['orcado' => 0, 'adjudicado' => 0, 'economia' => 0]];
    }

    private function PEDIDOS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $l = [];
        foreach (app(SupPedidoService::class)->listar($empId) as $p) { $l[] = ['numero' => $p->numero, 'fornecedor' => $p->fornecedor_nome, 'cotacao' => $p->cotacao_numero, 'solicitacao' => $p->solicitacao_numero, 'situacao' => config('suprimentos.situacoes_pedido')[$p->situacao] ?? $p->situacao, 'total' => (float) $p->total, 'estouro' => (float) $p->estouro_valor, 'pedida' => (float) $p->qtd_pedida, 'recebida' => (float) $p->qtd_recebida, 'valor_recebido' => (float) $p->valor_recebido, 'legado' => $p->legado_status ?: '—', 'entrega' => $p->data_entrega, 'data' => $p->created_at]; }
        return ['colunas' => [['numero', 'Pedido', 'txt'], ['fornecedor', 'Fornecedor', 'txt'], ['cotacao', 'Cotação', 'txt'], ['solicitacao', 'Solicitação', 'txt'], ['situacao', 'Situação', 'txt'], ['total', 'Total', 'moeda'], ['estouro', 'Estouro do orçado', 'moeda'], ['pedida', 'Qtd pedida', 'num'], ['recebida', 'Qtd recebida', 'num'], ['valor_recebido', 'Valor recebido', 'moeda'], ['legado', 'Status em compras', 'txt'], ['entrega', 'Entrega prevista', 'data']], 'linhas' => $l, 'totais' => ['total' => 0, 'estouro' => 0, 'pedida' => 0, 'recebida' => 0, 'valor_recebido' => 0]];
    }

    private function CONTRATOS(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $fin = []; foreach (app(SupFinanceiroService::class)->painel($empId)['contratos'] as $c) { $fin[$c['id']] = $c; }
        $l = [];
        foreach (app(SupContratoService::class)->listar($empId) as $c) { $x = $fin[$c->id] ?? null; $l[] = ['numero' => $c->numero, 'fornecedor' => $c->fornecedor_nome, 'tipo' => config('suprimentos.tipos_contrato')[$c->tipo] ?? $c->tipo, 'situacao' => config('suprimentos.situacoes_contrato')[$c->situacao] ?? $c->situacao, 'original' => (float) $c->valor_original, 'valor' => (float) $c->valor, 'aditivos' => count(array_filter($c->aditivos, function ($a) { return $a->situacao === 'APLICADO'; })), 'liberado' => $x ? $x['liberado'] : 0.0, 'pago' => $x ? $x['pago'] : 0.0, 'retido' => $x ? $x['retencao']['saldo'] : 0.0, 'inicio' => $c->prazo_inicio, 'fim' => $c->prazo_fim, 'data' => $c->created_at]; }
        return ['colunas' => [['numero', 'Contrato', 'txt'], ['fornecedor', 'Fornecedor', 'txt'], ['tipo', 'Tipo', 'txt'], ['situacao', 'Situação', 'txt'], ['original', 'Valor original', 'moeda'], ['valor', 'Valor atual', 'moeda'], ['aditivos', 'Aditivos aplicados', 'num'], ['liberado', 'Liberado p/ pagamento', 'moeda'], ['pago', 'Pago', 'moeda'], ['retido', 'Retenção (saldo)', 'moeda'], ['inicio', 'Início', 'data'], ['fim', 'Término', 'data']], 'linhas' => $l, 'totais' => ['original' => 0, 'valor' => 0, 'liberado' => 0, 'pago' => 0, 'retido' => 0]];
    }

    private function FINANCEIRO(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $l = [];
        foreach (app(SupFinanceiroService::class)->painel($empId)['contratos'] as $c) {
            foreach ($c['parcelas'] as $p) { $l[] = ['contrato' => $c['numero'], 'fornecedor' => $c['fornecedor'], 'item' => 'Parcela ' . $p->ordem . ' — ' . $p->descricao, 'situacao' => config('suprimentos.situacoes_parcela')[$p->situacao] ?? $p->situacao, 'vencimento' => $p->vencimento, 'valor' => (float) $p->valor, 'retencao' => (float) $p->retencao_valor, 'liquido' => $p->valor_liquido !== null ? (float) $p->valor_liquido : 0.0, 'titulo' => $p->fluxo_n ?: '', 'pago_em' => $p->pago_em, 'valor_pago' => (float) $p->valor_pago, 'data' => $p->vencimento]; }
        }
        foreach ($this->db()->table('sup_retencoes as r')->join('sup_contratos as c', 'c.id', '=', 'r.contrato_id')->where('r.emp_id', $empId)->where('r.tipo', 'LIBERACAO')->orderBy('r.id')->get(['r.*', 'c.numero', 'c.fornecedor_nome']) as $r) { $l[] = ['contrato' => $r->numero, 'fornecedor' => $r->fornecedor_nome, 'item' => 'Liberação de retenção', 'situacao' => 'Liberada (a pagar)', 'vencimento' => $r->vencimento, 'valor' => (float) $r->valor, 'retencao' => 0.0, 'liquido' => (float) $r->valor, 'titulo' => $r->fluxo_n ?: '', 'pago_em' => null, 'valor_pago' => 0.0, 'data' => $r->vencimento]; }
        return ['colunas' => [['contrato', 'Contrato', 'txt'], ['fornecedor', 'Fornecedor', 'txt'], ['item', 'Parcela / lançamento', 'txt'], ['situacao', 'Situação', 'txt'], ['vencimento', 'Vencimento', 'data'], ['valor', 'Valor', 'moeda'], ['retencao', 'Retenção', 'moeda'], ['liquido', 'Líquido', 'moeda'], ['titulo', 'Título no financeiro', 'txt'], ['pago_em', 'Pago em', 'data'], ['valor_pago', 'Valor pago', 'moeda']], 'linhas' => $l, 'totais' => ['valor' => 0, 'retencao' => 0, 'liquido' => 0, 'valor_pago' => 0]];
    }

    private function ORCAMENTARIO(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $ctl = app(SupPedidoService::class)->controle($empId); $db = $this->db(); $rec = [];
        foreach ($db->table('sup_pedido_itens as i')->join('sup_pedidos as p', 'p.id', '=', 'i.pedido_id')->where('p.emp_id', $empId)->where('p.situacao', 'EMITIDO')->get(['i.chave', 'i.quantidade_recebida', 'i.vlr_unit']) as $x) { $rec[$x->chave] = ($rec[$x->chave] ?? 0) + (float) $x->quantidade_recebida * (float) $x->vlr_unit; }
        $l = [];
        foreach ($ctl['itens'] as $i) { $r = round((float) ($rec[$i['chave']] ?? 0), 2); $l[] = ['mes' => $this->mes($i['mes']), 'item' => $i['descricao'], 'orcado' => $i['orcado'], 'solicitado' => $i['solicitado_valor'], 'comprometido' => $i['comprometido'], 'recebido' => $r, 'saldo' => $i['saldo'], 'pct' => $i['pct'] ?? 0.0, 'situacao' => $i['estourado'] ? 'ESTOURADO' : 'Dentro do orçado']; }
        return ['colunas' => [['mes', 'Mês', 'txt'], ['item', 'Item', 'txt'], ['orcado', 'Orçado', 'moeda'], ['solicitado', 'Solicitado (est.)', 'moeda'], ['comprometido', 'Comprometido', 'moeda'], ['recebido', 'Recebido (pedidos)', 'moeda'], ['saldo', 'Saldo', 'moeda'], ['pct', '% do orçado comprometido', 'pct'], ['situacao', 'Situação', 'txt']], 'linhas' => $l, 'totais' => ['orcado' => 0, 'solicitado' => 0, 'comprometido' => 0, 'recebido' => 0, 'saldo' => 0]];
    }

    private function FORNECEDORES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $l = [];
        foreach (app(SupFornecedorService::class)->listar($empId) as $x) { $l[] = ['nome' => $x->nome, 'cli' => $x->fornecedor_cli, 'situacao' => config('suprimentos.situacoes_fornecedor')[$x->situacao] ?? $x->situacao, 'regular' => $x->regular ? 'Sim' : 'Não', 'pendencias' => implode(' · ', $x->pendencias), 'validade' => $x->validade_qualificacao, 'nota' => $x->nota_media !== null ? (float) $x->nota_media : null, 'avaliacoes' => (int) $x->avaliacoes_qtd, 'atencao' => $x->atencao ? 'Sim' : 'Não', 'data' => $x->created_at]; }
        return ['colunas' => [['nome', 'Fornecedor', 'txt'], ['cli', 'Código', 'txt'], ['situacao', 'Situação', 'txt'], ['regular', 'Regular', 'txt'], ['pendencias', 'Pendências', 'txt'], ['validade', 'Qualificação até', 'data'], ['nota', 'Nota média', 'num'], ['avaliacoes', 'Avaliações', 'num'], ['atencao', 'Atenção', 'txt']], 'linhas' => $l, 'totais' => []];
    }

    private function EXCECOES(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $db = $this->db(); $l = [];
        foreach ($db->table('sup_pedidos')->where('emp_id', $empId)->where('estouro_aprovado', '>', 0)->get() as $p) { $l[] = ['quando' => (string) $p->decidido_em, 'tipo' => 'Estouro do orçado aprovado (pedido)', 'ref' => $p->numero, 'valor' => (float) $p->estouro_aprovado, 'quem' => $p->decidido_por ?: '—', 'justificativa' => (string) $p->parecer, 'data' => substr((string) $p->decidido_em, 0, 10)]; }
        foreach ($db->table('sup_contratos')->where('emp_id', $empId)->where('estouro_aprovado', '>', 0)->get() as $c) { $l[] = ['quando' => (string) $c->decidido_em, 'tipo' => 'Estouro do orçado aprovado (contrato)', 'ref' => $c->numero, 'valor' => (float) $c->estouro_aprovado, 'quem' => $c->decidido_por ?: '—', 'justificativa' => (string) $c->parecer, 'data' => substr((string) $c->decidido_em, 0, 10)]; }
        foreach ($db->table('sup_cotacao_adjudicacoes as a')->join('sup_cotacoes as c', 'c.id', '=', 'a.cotacao_id')->where('c.emp_id', $empId)->where('a.acima_menor_pct', '>', 0)->whereIn('c.situacao', ['AGUARDA_APROVACAO', 'ADJUDICADA'])->get(['a.*', 'c.numero', 'c.decidido_por', 'c.decidido_em']) as $a) { $l[] = ['quando' => (string) $a->decidido_em, 'tipo' => 'Vencedor acima do menor preço', 'ref' => $a->numero, 'valor' => (float) $a->acima_menor_pct, 'quem' => $a->decidido_por ?: '—', 'justificativa' => (string) $a->justificativa, 'data' => substr((string) $a->decidido_em, 0, 10)]; }
        foreach ($db->table('sup_cotacoes')->where('emp_id', $empId)->whereNotNull('dispensa_minimo')->get() as $c) { $l[] = ['quando' => (string) $c->updated_at, 'tipo' => 'Mínimo de propostas dispensado', 'ref' => $c->numero, 'valor' => 0.0, 'quem' => $c->criado_por ?: '—', 'justificativa' => (string) $c->dispensa_minimo, 'data' => substr((string) $c->updated_at, 0, 10)]; }
        foreach ($db->table('sup_historicos')->where('emp_id', $empId)->where('acao', 'FORNECEDOR: IRREGULAR LIBERADO POR EXCEÇÃO')->orderBy('id')->get() as $h) { $n = json_decode((string) $h->dados_novos, true) ?: []; $l[] = ['quando' => (string) $h->created_at, 'tipo' => 'Fornecedor irregular liberado (' . ($n['operacao'] ?? '') . ')', 'ref' => (string) ($n['fornecedor'] ?? ''), 'valor' => 0.0, 'quem' => $h->usuario ?: '—', 'justificativa' => (string) $h->justificativa, 'data' => substr((string) $h->created_at, 0, 10)]; }
        usort($l, function ($a, $b) { return strcmp($b['quando'], $a['quando']); });
        return ['colunas' => [['quando', 'Quando', 'txt'], ['tipo', 'Tipo', 'txt'], ['ref', 'Referência', 'txt'], ['valor', 'Valor / %', 'num'], ['quem', 'Decidido por', 'txt'], ['justificativa', 'Justificativa', 'txt']], 'linhas' => $l, 'totais' => []];
    }

    private function AUDITORIA(int $empId, ?string $de, ?string $ate, array $f): array
    {
        $this->exigir('auditar');
        $rows = []; foreach (app(SupAuditoriaService::class)->historico($empId, ['de' => $de, 'ate' => $ate] + $f, 3000) as $h) { $rows[] = ['quando' => (string) $h->created_at, 'entidade' => $h->entidade ?: '—', 'registro' => $h->entidade_id ?: '', 'acao' => $h->acao, 'usuario' => $h->usuario ?: '—', 'origem' => $h->origem ?: '', 'justificativa' => (string) $h->justificativa]; }
        return ['colunas' => [['quando', 'Quando', 'txt'], ['entidade', 'Entidade', 'txt'], ['registro', 'Registro', 'txt'], ['acao', 'Ação', 'txt'], ['usuario', 'Usuário', 'txt'], ['origem', 'Origem', 'txt'], ['justificativa', 'Justificativa', 'txt']], 'linhas' => $rows, 'totais' => []];
    }
}
