<?php

namespace App\Services\Orcamento;

use App\Services\Terreno\TerrenoException;

/**
 * Leitura consolidada para a tela: painel por empreendimento e detalhe do orcamento (EAP, quantitativos, precos,
 * composicoes, SINAPI, cronogramas, compras, bloqueadores, comparativos e historico).
 */
class OrcConsultaService extends OrcBase
{
    /** Passos do fluxo (pacote → EAP → quantitativos → composicoes e precos → fisico → financeiro → compras → aprovacao). */
    public function passos($o, array $bloq, array $alertas): array
    {
        $ok = function (array $chaves) use ($bloq) {
            foreach ($bloq as $b) { if (in_array($b['chave'], $chaves, true) && !$b['ok']) { return false; } }
            return true;
        };
        $p = [
            ['nome' => 'Pacote executivo', 'feito' => !$alertas && $ok(['PACOTE_PENDENCIA'])],
            ['nome' => 'EAP', 'feito' => $ok(['EAP_SEM_VINCULO'])],
            ['nome' => 'Quantitativos', 'feito' => $ok(['QUANT_SEM_ORIGEM', 'VERSAO_PROJETO', 'DIVERGENCIA_PROJETO', 'EAP_QUANT_VALIDACAO'])],
            ['nome' => 'Composições e preços', 'feito' => $ok(['ITEM_SEM_PRECO', 'COMPOSICAO_INCOMPLETA', 'SINAPI_PENDENTE', 'DIFERENCA_VIABILIDADE'])],
            ['nome' => 'Cronograma físico', 'feito' => (bool) $o->fisico_fechado_em && (!$o->dados_em || $o->dados_em <= $o->fisico_fechado_em)],
            ['nome' => 'Cronograma financeiro', 'feito' => (bool) $o->financeiro_fechado_em && $ok(['CRONOGRAMA'])],
            ['nome' => 'Compras e contratações', 'feito' => $ok(['PLANO_COMPRAS'])],
            ['nome' => 'Aprovação do orçamento-base', 'feito' => $o->situacao === 'APROVADO'],
        ];
        $atual = false;
        foreach ($p as &$x) { $x['atual'] = false; if (!$x['feito'] && !$atual) { $x['atual'] = true; $atual = true; } }
        return $p;
    }

    private function resumo($o, array $bloq, array $alertas): array
    {
        $passos = $this->passos($o, $bloq, $alertas);
        $n = 0; foreach ($passos as $p) { $n += $p['feito'] ? 1 : 0; }
        $semPreco = 0; $div = 0; $abertos = 0;
        foreach ($bloq as $b) { if (!$b['ok']) { $abertos++; if ($b['chave'] === 'ITEM_SEM_PRECO') { $semPreco = $b['n']; } if ($b['chave'] === 'DIVERGENCIA_PROJETO') { $div = $b['n']; } } }
        return ['total' => (float) $o->total, 'area_ref' => (float) $o->area_ref, 'custo_m2' => (float) $o->area_ref > 0 ? round((float) $o->total / (float) $o->area_ref, 2) : null, 'pct' => (int) round($n / count($passos) * 100),
            'sem_preco' => $semPreco, 'divergencias' => $div, 'bloqueadores' => $abertos, 'passos' => $passos];
    }

    public function painel(): array
    {
        $this->exigir('visualizar');
        $db = $this->db();
        $permitidos = OrcPermissao::empreendimentos();
        $q = $db->table('emp_empreendimentos')->orderBy('codigo');
        if ($permitidos !== null) { $q->whereIn('id', $permitidos ?: [0]); }
        $blq = app(OrcBloqueioService::class);
        $srv = app(OrcService::class);
        $lista = [];
        foreach ($q->get() as $e) {
            $pk = $db->table('prj_pacotes')->where('emp_id', $e->id)->orderByDesc('versao')->first();
            $o = $db->table('orc_orcamentos')->where('emp_id', $e->id)->orderByDesc('versao')->first();
            $e->pacote = $pk ? ['versao' => (int) $pk->versao, 'situacao' => $pk->situacao] : null;
            $e->liberado = (bool) $db->table('prj_pacotes')->where('emp_id', $e->id)->where('situacao', 'LIBERADO')->exists();
            $e->orc = null;
            if ($o) {
                $b = $blq->avaliar($o);
                $al = $srv->alertasPacote($o);
                $e->orc = ['id' => (int) $o->id, 'versao' => (int) $o->versao, 'situacao' => $o->situacao, 'alertas' => count($al)] + $this->resumo($o, $b, $al);
            }
            if ($e->orc || $e->liberado) { $lista[] = $e; }
        }
        return $lista;
    }

    public function indicadores(array $lista): array
    {
        $i = ['empreendimentos' => count($lista), 'total' => 0.0, 'sem_preco' => 0, 'bloqueadores' => 0, 'divergencias' => 0, 'alertas' => 0, 'aprovados' => 0];
        foreach ($lista as $e) {
            if (!$e->orc) { continue; }
            $i['total'] += $e->orc['total']; $i['sem_preco'] += $e->orc['sem_preco']; $i['bloqueadores'] += $e->orc['bloqueadores']; $i['divergencias'] += $e->orc['divergencias']; $i['alertas'] += $e->orc['alertas'];
            $i['aprovados'] += $e->orc['situacao'] === 'APROVADO' ? 1 : 0;
        }
        return $i;
    }

    /** Protecoes contra dados inconsistentes de outros modulos (somente leitura). */
    private function integridadeExterna(int $empId): array
    {
        $ig = app(OrcIntegridadeService::class);
        $t = $ig->custoTerreno($empId);
        return ['centro_custo' => $ig->centroCusto($empId), 'estrutura' => $ig->estruturaFisica($empId), 'terreno' => $t,
            'consolidacao_economica' => ['bloqueada' => $t['bloqueado'], 'motivo' => $t['bloqueado'] ? 'Custo do terreno divergente: consolidação econômica, margem e TIR definitivas, aprovação econômica e congelamento integrado da linha de base ficam bloqueados.' : null]];
    }

    public function detalhe(int $empId, ?int $orcId = null): array
    {
        $this->exigir('visualizar');
        $e = $this->empAcesso($empId);
        $db = $this->db();
        $lib = $db->table('prj_pacotes')->where('emp_id', $empId)->where('situacao', 'LIBERADO')->orderByDesc('versao')->first();
        $versoes = $db->table('orc_orcamentos')->where('emp_id', $empId)->orderByDesc('versao')->get(['id', 'versao', 'situacao', 'total', 'justificativa', 'usuario', 'created_at', 'aprovado_por', 'aprovado_em', 'pacote_id'])->all();
        $base = [
            'empreendimento' => ['id' => (int) $e->id, 'codigo' => $e->codigo, 'nome' => $e->nome, 'endereco' => $e->endereco, 'status' => $e->status, 'ca_cod' => $e->ca_cod, 'bdi' => (float) $e->bdi],
            'permissoes' => OrcPermissao::todas(), 'limite_alcada' => OrcPermissao::limite('aprovar'), 'hoje' => date('Y-m-d'),
            'pacote_liberado' => $lib ? ['id' => (int) $lib->id, 'versao' => (int) $lib->versao, 'data_base' => $lib->data_base] : null,
            'versoes' => $versoes, 'competencias' => app(OrcSinapiService::class)->competencias(),
        ];
        $o = $orcId ? $this->orc($empId, $orcId) : ($versoes ? $this->orc($empId, (int) $versoes[0]->id) : null);
        if (!$o) { return $base + ['orcamento' => null]; }

        $srv = app(OrcService::class);
        $blq = app(OrcBloqueioService::class);
        $bloq = $blq->avaliar($o);
        $alertas = $srv->alertasPacote($o);
        $pk = $this->pacote((int) $o->pacote_id);
        $itensPk = $db->table('prj_pacote_itens')->where('pacote_id', $o->pacote_id)->orderBy('id')->get(['id', 'tipo', 'descricao', 'projeto_id', 'versao_id', 'hash_sha256'])->all();
        $itens = $db->table('orc_itens')->where('orc_id', $o->id)->get()->keyBy('eap_id');
        $arvore = $srv->arvore((int) $o->id);
        foreach ($arvore as $n) { $n->item = $itens[$n->id] ?? null; }
        $projetos = $db->table('emp_projetos')->where('emp_id', $empId)->orderBy('disciplina')->get(['id', 'disciplina'])->all();
        foreach ($projetos as $p) { $p->versoes = $db->table('emp_projeto_versoes')->where('projeto_id', $p->id)->orderByDesc('versao')->get(['id', 'versao', 'status'])->all(); }
        $comp = app(OrcComposicaoService::class);
        $preco = app(OrcPrecoService::class);
        $composicoes = $comp->listar();
        foreach ($composicoes as $c) { $cc = $preco->custoComposicao($o, (int) $c->id); $c->custo = $cc['completa'] ? round($cc['direto'], 4) : null; $c->faltas = $cc['faltas']; }
        $plano = app(OrcPlanoService::class);
        $dist = $plano->distribuicao((int) $o->id);
        $valid = app(OrcValidacaoService::class)->avaliar($o);
        $qAnt = [];      // quantidade total por codigo da EAP na revisao anterior (coluna Diferenca)
        if ($o->base_id) {
            $cods = $db->table('orc_eap')->where('orc_id', $o->base_id)->pluck('codigo', 'id')->all();
            foreach ($db->table('orc_quantitativos')->where('orc_id', $o->base_id)->where('situacao', '!=', 'SUBSTITUIDO')->selectRaw('eap_id, SUM(quantidade) q')->groupBy('eap_id')->get() as $x) { if (isset($cods[$x->eap_id])) { $qAnt[$cods[$x->eap_id]] = (float) $x->q; } }
        }
        $fin = $db->table('orc_cron_financeiro')->where('orc_id', $o->id)->orderBy('mes')->get()->all();

        return $base + [
            'orcamento' => $o, 'pacote' => $pk ? ['id' => (int) $pk->id, 'versao' => (int) $pk->versao, 'situacao' => $pk->situacao, 'data_base' => $pk->data_base, 'itens' => $itensPk] : null, 'alertas' => $alertas,
            'bloqueadores' => $bloq, 'kpis' => $this->resumo($o, $bloq, $alertas), 'fluxo' => ['passos' => $this->passos($o, $bloq, $alertas)],
            'eap' => $arvore, 'quantitativos' => $db->table('orc_quantitativos')->where('orc_id', $o->id)->orderBy('eap_id')->orderBy('id')->get()->all(),
            'composicoes' => $composicoes, 'vinculos' => app(OrcSinapiService::class)->vinculos(),
            'cron_fisico' => $db->table('orc_cron_fisico')->where('orc_id', $o->id)->orderBy('inicio')->get()->all(), 'cron_meses' => $dist['meses'], 'cron_descobertos' => $dist['descobertos'],
            'cron_financeiro' => $fin, 'compras' => $db->table('orc_compras')->where('orc_id', $o->id)->orderBy('mes')->orderBy('tipo')->orderBy('descricao')->get()->all(),
            'comparativo' => $srv->comparativo($e, $o), 'integridade_externa' => $this->integridadeExterna($empId), 'projetos' => $projetos, 'estrutura' => $db->table('emp_estrutura')->where('emp_id', $empId)->orderBy('ordem')->orderBy('id')->get(['id', 'pai_id', 'tipo', 'nome', 'ordem', 'area_construida'])->all(),
            'unidades' => $db->table('emp_unidades')->where('emp_id', $empId)->orderBy('numero')->get(['id', 'numero', 'tipologia_id', 'area_privativa'])->all(),
            'tipologias' => $db->table('emp_tipologias')->where('emp_id', $empId)->orderBy('codigo')->get(['id', 'codigo', 'descricao', 'quantidade'])->all(),
            'modelos' => app(OrcEapModeloService::class)->listar(), 'lotes' => app(OrcEapModeloService::class)->lotes((int) $o->id), 'locais' => app(OrcLocalService::class)->listar((int) $o->id),
            'quant_anterior' => $qAnt, 'familias' => app(OrcSinapiMapaService::class)->familias(), 'validacoes' => $valid, 'validacao_resumo' => app(OrcValidacaoService::class)->resumo($valid),
            'aprovacoes' => $db->table('orc_aprovacoes')->where('orc_id', $o->id)->orderByDesc('id')->get()->all(), 'integridade' => $blq->integridade($o),
            'historico' => $db->table('orc_historicos')->where('emp_id', $empId)->where(function ($w) use ($o) { $w->where('orc_id', $o->id)->orWhereNull('orc_id'); })->orderByDesc('id')->limit(200)->get()->all(),
            'linha_base' => $o->linha_base ? json_decode($o->linha_base, true) : null,
        ];
    }
}
