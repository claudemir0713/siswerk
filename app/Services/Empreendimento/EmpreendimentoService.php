<?php

namespace App\Services\Empreendimento;

use App\Services\Terreno\TerrenoException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Estruturacao do Empreendimento: constituicao a partir do terreno adquirido, dados, produto, estrutura fisica, projetos e licencas.
 * O terreno de origem (terreno_*, ca, ativo) e somente leitura aqui; tudo o que nasce neste modulo vive em emp_*.
 */
class EmpreendimentoService extends EmpBase
{
    /**
     * Cadastros simples (CRUD generico). c = campos: [tipo, parametro, obrigatorio]. dep = vinculos que impedem a exclusao.
     * tipos: txt(max) | int | num(casas) | date | enum(lista ou cfg:chave) | bool | ref(tabela do proprio empreendimento) | cli
     */
    const ENT = [
        'responsaveis' => ['t' => 'emp_responsaveis', 'a' => 'estruturar', 'r' => 'responsável', 'dep' => [], 'c' => [
            'funcao' => ['txt', 80, 1], 'nome' => ['txt', 120, 1], 'cli_cod' => ['cli'], 'registro' => ['txt', 60], 'inicio' => ['date'], 'situacao' => ['enum', 'Ativo,Inativo']]],
        'tipologias' => ['t' => 'emp_tipologias', 'a' => 'estruturar', 'r' => 'tipologia', 'dep' => [['emp_unidades', 'tipologia_id', 'unidade(s)'], ['orc_quantitativos', 'tipologia_id', 'quantitativo(s) de orçamento'], ['orc_eap_local', 'tipologia_id', 'vínculo(s) EAP × local do orçamento']], 'c' => [
            'codigo' => ['txt', 20, 1], 'descricao' => ['txt', 120, 1], 'area_privativa' => ['num', 2], 'quartos' => ['int'], 'suites' => ['int'], 'vagas' => ['int'],
            'preco' => ['num', 2], 'quantidade' => ['int', 0, 1], 'diferenciais' => ['txt', 500]]],
        'areas' => ['t' => 'emp_areas', 'a' => 'estruturar', 'r' => 'grupo do quadro de áreas', 'dep' => [], 'c' => [
            'grupo' => ['txt', 80, 1], 'vinculo' => ['enum', ',UNIDADES,GARAGEM,AREA_COMUM,INFRA'], 'area_privativa' => ['num', 2], 'area_comum' => ['num', 2], 'area_construida' => ['num', 2], 'validacao' => ['enum', 'Preliminar,Revisar,Conferida']]],
        'diferenciais' => ['t' => 'emp_diferenciais', 'a' => 'estruturar', 'r' => 'diferencial', 'dep' => [], 'c' => [
            'descricao' => ['txt', 160, 1], 'observacao' => ['txt', 255], 'situacao' => ['enum', 'Incluído,Premissa,Analisar,Descartado']]],
        'estrutura' => ['t' => 'emp_estrutura', 'a' => 'estruturar', 'r' => 'item da estrutura', 'dep' => [['emp_estrutura', 'pai_id', 'item(ns) filho(s)'], ['emp_unidades', 'estrutura_id', 'unidade(s)'], ['emp_unidades', 'estrutura_sup_id', 'unidade(s) duplex (nível de cima)'], ['orc_eap', 'estrutura_id', 'item(ns) de EAP de orçamento'], ['orc_eap_local', 'estrutura_id', 'vínculo(s) EAP × local do orçamento'], ['orc_eap_local', 'pav_ini_id', 'faixa(s) de pavimentos do orçamento'], ['orc_eap_local', 'pav_fim_id', 'faixa(s) de pavimentos do orçamento'], ['emp_compatibilizacoes', 'estrutura_id', 'compatibilização(ões)'], ['com_complementos', 'estrutura_id', 'complemento(s) comercial(is)'], ['exe_atividades', 'estrutura_id', 'atividade(s) de execução'], ['exe_fotos', 'estrutura_id', 'foto(s) de obra']], 'c' => [
            'pai_id' => ['ref', 'emp_estrutura'], 'tipo' => ['enum', 'cfgkeys:tipos_estrutura', 1], 'nome' => ['txt', 80, 1], 'ordem' => ['int'],
            'area_construida' => ['num', 2], 'computavel' => ['bool']]],
        'unidades' => ['t' => 'emp_unidades', 'a' => 'estruturar', 'r' => 'unidade', 'dep' => [['orc_eap', 'unidade_id', 'item(ns) de EAP de orçamento'], ['com_propostas', 'unidade_id', 'proposta(s) comercial(is)'], ['com_reservas', 'unidade_id', 'reserva(s) comercial(is)'], ['com_contratos', 'unidade_id', 'contrato(s) de venda'],
            ['com_tabela_itens', 'unidade_id', 'preço(s) em tabela de vendas'], ['com_recebiveis', 'unidade_id', 'recebível(is)'], ['com_permutas', 'unidade_id', 'permuta(s)'], ['com_oportunidades', 'unidade_id', 'oportunidade(s) do CRM'], ['com_complementos', 'unidade_id', 'complemento(s) vinculado(s)'],
            ['emp_compatibilizacoes', 'unidade_id', 'compatibilização(ões)'], ['exe_atividades', 'unidade_id', 'atividade(s) de execução'], ['exe_alteracoes', 'unidade_id', 'alteração(ões) de projeto na obra'], ['exe_fotos', 'unidade_id', 'foto(s) de obra']], 'c' => [
            'estrutura_id' => ['ref', 'emp_estrutura'], 'tipologia_id' => ['ref', 'emp_tipologias'], 'numero' => ['txt', 20, 1], 'area_privativa' => ['num', 2], 'area_comum' => ['num', 2],
            'quartos' => ['int'], 'suites' => ['int'], 'vagas' => ['int'], 'vaga_ident' => ['txt', 60], 'posicao_solar' => ['txt', 30], 'fracao_ideal' => ['num', 6],
            'situacao' => ['enum', 'cfg:situacoes_unidade']]],
        'projetos' => ['t' => 'emp_projetos', 'a' => 'projetar', 'r' => 'projeto', 'dep' => [['emp_projeto_versoes', 'projeto_id', 'versão(ões) de projeto'], ['emp_compatibilizacoes', 'projeto_id', 'compatibilização(ões)'],
            ['emp_compatibilizacoes', 'projeto_origem_id', 'compatibilização(ões) de origem'], ['prj_propostas', 'projeto_id', 'proposta(s) de contratação'], ['prj_contratos', 'projeto_id', 'contrato(s)'],
            ['prj_art', 'projeto_id', 'ART/RRT'], ['prj_dependencias', 'projeto_id', 'dependência(s)'], ['prj_dependencias', 'depende_id', 'disciplina(s) dependente(s)'],
            ['prj_exigencias', 'projeto_id', 'exigência(s) de órgão'], ['prj_reprogramacoes', 'projeto_id', 'reprogramação(ões)'], ['orc_quantitativos', 'projeto_id', 'quantitativo(s) de orçamento'], ['prj_pacote_itens', 'projeto_id', 'pacote(s) de projetos'], ['prj_ciencias', 'projeto_id', 'ciência(s) de versão'], ['exe_atividades', 'projeto_id', 'atividade(s) de execução'], ['exe_alteracoes', 'projeto_id', 'alteração(ões) de projeto na obra']], 'c' => [
            'disciplina' => ['txt', 80, 1], 'responsavel' => ['txt', 120], 'cli_cod' => ['cli'], 'minimo' => ['bool'], 'situacao' => ['enum', 'cfg:situacoes_projeto'],
            'art_rrt_numero' => ['txt', 40], 'art_rrt_situacao' => ['enum', 'cfg:situacoes_art'], 'proxima_entrega' => ['date']]],
        'compatibilizacoes' => ['t' => 'emp_compatibilizacoes', 'a' => 'projetar', 'r' => 'compatibilização', 'dep' => [['prj_evidencias', 'compat_id', 'evidência(s) anexada(s)']], 'c' => [
            'projeto_id' => ['ref', 'emp_projetos'], 'descricao' => ['txt', 255, 1], 'situacao' => ['enum', 'Aberta,Resolvida']]],
        'licencas' => ['t' => 'emp_licencas', 'a' => 'projetar', 'r' => 'licença', 'dep' => [['emp_licenca_documentos', 'licenca_id', 'documento(s) anexado(s)'], ['prj_exigencias', 'licenca_id', 'exigência(s) de órgão']], 'c' => [
            'nome' => ['txt', 120, 1], 'orgao' => ['txt', 80], 'protocolo' => ['txt', 40], 'data_protocolo' => ['date'], 'previsao' => ['date'], 'validade' => ['date'],
            'situacao' => ['enum', 'cfg:situacoes_licenca'], 'bloqueio' => ['enum', ',ALVARA_CONSTRUCAO,REGISTRO_INCORPORACAO'], 'pendencias' => ['txt', 255], 'observacao' => ['txt', 255]]],
    ];

    /** Tipos de item da estrutura que carregam area propria (os demais somam as unidades). */
    const TIPOS_COM_AREA = ['GARAGEM', 'AREA_COMUM', 'INFRA'];

    /** Cache por instancia: a migration do gerador por intervalos ja foi aplicada nesta base? */
    private $fisicaOk = null;

    /* ------------------------------------------------------------ quadro de areas calculado */

    /**
     * Quadro de areas calculado pela estrutura: unidades (privativa + comum) e os itens Garagem, Area comum e Infraestrutura.
     * Compara cada grupo com o quadro informado pela arquitetura (emp_areas com vinculo) e diz se confere (tolerancia de 0,5% ou 1 m2).
     */
    public function quadroAreas(int $id): array
    {
        $db = $this->db();
        $un = $db->table('emp_unidades')->where('emp_id', $id)->get(['area_privativa', 'area_comum', 'area_total']);
        $nos = $db->table('emp_estrutura')->where('emp_id', $id)->whereIn('tipo', self::TIPOS_COM_AREA)->get(['tipo', 'area_construida', 'computavel']);
        $inf = $db->table('emp_areas')->where('emp_id', $id)->whereNotNull('vinculo')->where('vinculo', '<>', '')->get(['vinculo', 'area_construida']);
        $grupos = [];
        $grupos['UNIDADES'] = ['chave' => 'UNIDADES', 'nome' => 'Unidades', 'privativa' => round((float) $un->sum('area_privativa'), 2), 'comum' => round((float) $un->sum('area_comum'), 2),
            'construida' => round((float) $un->sum('area_total'), 2), 'itens' => $un->count(), 'computavel' => round((float) $un->sum('area_total'), 2)];
        foreach (self::TIPOS_COM_AREA as $k) {
            $l = $nos->where('tipo', $k);
            $grupos[$k] = ['chave' => $k, 'nome' => config('empreendimento.tipos_estrutura')[$k], 'privativa' => 0.0, 'comum' => 0.0, 'construida' => round((float) $l->sum('area_construida'), 2), 'itens' => $l->count(),
                'computavel' => round((float) $l->where('computavel', 1)->sum('area_construida'), 2)];
        }
        foreach ($grupos as $k => &$g) {
            $i = $inf->where('vinculo', $k);
            $g['informado'] = $i->count() ? round((float) $i->sum('area_construida'), 2) : null;
            $g['diferenca'] = $g['informado'] === null ? null : round($g['construida'] - $g['informado'], 2);
            $tol = max(1.0, abs((float) ($g['informado'] ?? 0)) * 0.005);
            $g['situacao'] = $g['informado'] === null ? 'Sem informado' : (abs($g['diferenca']) <= $tol ? 'Conferida' : 'Revisar');
        }
        unset($g);
        // total = privativa das unidades + areas dos itens da estrutura. A area comum rateada nas unidades ja vem dos itens (ou foi digitada
        // sem itens), entao nao e somada duas vezes: vale o maior entre o total dos itens e o comum das unidades.
        $priv = $grupos['UNIDADES']['privativa'];
        $comUn = $grupos['UNIDADES']['comum'];
        $itens = round((float) $nos->sum('area_construida'), 2);
        $itensComp = round((float) $nos->where('computavel', 1)->sum('area_construida'), 2);
        $total = $priv + max($itens, $comUn);
        $comp = $priv + ($itens >= $comUn ? $itensComp : $comUn);
        return ['grupos' => array_values($grupos), 'total' => round($total, 2), 'computavel' => round($comp, 2)];
    }

    /**
     * Rateia as areas comuns escolhidas (itens Area comum, Garagem e/ou Infraestrutura) entre as unidades, proporcionalmente a area privativa,
     * fecha a soma exata e recalcula as fracoes ideais sobre a area total.
     */
    public function ratearAreasComuns(int $id, array $grupos): array
    {
        $this->exigir('estruturar');
        $grupos = array_values(array_intersect(self::TIPOS_COM_AREA, $grupos));
        if (!$grupos) {
            throw new TerrenoException('Escolha ao menos um grupo de área para ratear.');
        }
        return $this->tx(function () use ($id, $grupos) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $total = round((float) $db->table('emp_estrutura')->where('emp_id', $id)->whereIn('tipo', $grupos)->sum('area_construida'), 2);
            if ($total <= 0) {
                $nomes = config('empreendimento.tipos_estrutura');
                $sem = [];
                foreach ($grupos as $g) {
                    $sem[] = $nomes[$g] ?? $g;
                }
                throw new TerrenoException('Sem área construída em: ' . implode(', ', $sem) . '. Informe a área na aba Estrutura física (selecione o item e preencha "Área construída") ou desmarque o grupo sem área.');
            }
            $un = $db->table('emp_unidades')->where('emp_id', $id)->get(['id', 'area_privativa']);
            $priv = (float) $un->sum('area_privativa');
            if (!$un->count() || $priv <= 0) {
                throw new TerrenoException('Cadastre unidades com área privativa para ratear as áreas comuns.');
            }
            $parte = [];
            foreach ($un as $u) {
                $parte[$u->id] = round($u->area_privativa / $priv * $total, 2);
            }
            $dif = round($total - array_sum($parte), 2);
            if (abs($dif) > 0) {
                $maior = $un->sortByDesc('area_privativa')->first();
                $parte[$maior->id] = round($parte[$maior->id] + $dif, 2);
            }
            foreach ($un as $u) {
                $db->table('emp_unidades')->where('id', $u->id)->update(['area_comum' => $parte[$u->id], 'area_total' => round($u->area_privativa + $parte[$u->id], 2), 'updated_at' => now()]);
            }
            $this->registrar($id, 'ÁREAS COMUNS RATEADAS', null, ['grupos' => $grupos, 'area_comum_total' => $total, 'unidades' => $un->count()]);
            $this->calcularFracoes($id);
            return ['total' => $total, 'unidades' => $un->count()];
        });
    }

    /* ------------------------------------------------------------ painel */

    public function listar(): array
    {
        $db = $this->db();
        $etapas = config('empreendimento.etapas');
        $ordem = array_keys($etapas);
        $linhas = $db->table('emp_empreendimentos')->orderByDesc('id')->get();
        $out = [];
        foreach ($linhas as $e) {
            $i = array_search($e->etapa, $ordem, true);
            $e->progresso = $e->status === 'LIBERADO' ? 100 : (int) round(($i === false ? 0 : $i) / (count($ordem) - 1) * 100);
            $e->unidades = (int) $db->table('emp_unidades')->where('emp_id', $e->id)->count();
            $e->origem_codigo = $e->oportunidade_id ? $db->table('terreno_oportunidades')->where('id', $e->oportunidade_id)->value('codigo') : null;
            $out[] = $e;
        }
        return $out;
    }

    public function indicadores(): array
    {
        $db = $this->db();
        $ativos = $db->table('emp_empreendimentos')->where('status', 'ATIVO');
        return [
            'em_estruturacao' => (int) (clone $ativos)->count(),
            'liberados'       => (int) $db->table('emp_empreendimentos')->where('status', 'LIBERADO')->count(),
            'unidades'        => (int) $db->table('emp_unidades')->count(),
            'projetos_pend'   => (int) $db->table('emp_projetos')->whereNotIn('situacao', config('empreendimento.situacoes_projeto_ok'))->count(),
            'licencas_crit'   => (int) $db->table('emp_licencas')->whereNotNull('bloqueio')->where('bloqueio', '<>', '')->where('situacao', '<>', 'Aprovada')->count(),
        ];
    }

    /** Terrenos com aquisicao concluida e centro de custo definido que ainda nao foram estruturados. */
    public function candidatos(): array
    {
        $this->exigir('visualizar');
        return $this->db()->table('terreno_oportunidades as o')
            ->where('o.status', 'CONCLUIDA')->whereNotNull('o.ca_cod')
            ->whereNotIn('o.id', function ($q) { $q->select('oportunidade_id')->from('emp_empreendimentos')->whereNotNull('oportunidade_id'); })
            ->whereNotIn('o.ca_cod', function ($q) { $q->select('ca_cod')->from('emp_empreendimentos'); })
            ->orderByDesc('o.id')->get(['o.id', 'o.codigo', 'o.nome', 'o.municipio', 'o.uf', 'o.ca_cod'])->all();
    }

    /* ------------------------------------------------------------ constituicao */

    public function constituir(int $oportunidadeId): array
    {
        $this->exigir('estruturar');
        return $this->tx(function () use ($oportunidadeId) {
            $db = $this->db();
            $o = $this->opp($oportunidadeId, true);
            if ($o->status !== 'CONCLUIDA' || !$o->ca_cod) {
                throw new TerrenoException('Só é possível estruturar um terreno com a aquisição concluída e o centro de custo definido.');
            }
            if ($db->table('emp_empreendimentos')->where('oportunidade_id', $o->id)->orWhere('ca_cod', $o->ca_cod)->exists()) {
                throw new TerrenoException('Este terreno já foi constituído como empreendimento.');
            }
            $ca = $db->table('ca')->where('Cod', $o->ca_cod)->first();
            $ano = date('Y');
            $n = (int) $db->table('emp_empreendimentos')->where('codigo', 'like', 'EMP-' . $ano . '-%')->lockForUpdate()->count() + 1;
            while ($db->table('emp_empreendimentos')->where('codigo', 'EMP-' . $ano . '-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT))->exists()) {
                $n++;
            }
            $p = config('empreendimento.parametros');
            $empresa = null;
            try {
                $empresa = $db->table('empresa')->value('razao');
            } catch (\Throwable $e) {
                $empresa = null;
            }
            $id = (int) $db->table('emp_empreendimentos')->insertGetId([
                'ca_cod' => (int) $o->ca_cod, 'oportunidade_id' => $o->id, 'codigo' => 'EMP-' . $ano . '-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT),
                'nome' => mb_substr((string) ($ca->Ca ?? $o->nome), 0, 160), 'tipo' => config('empreendimento.tipos')[0], 'padrao' => 'Médio',
                'etapa' => 'CONSTITUICAO', 'status' => 'ATIVO', 'empresa_responsavel' => $empresa ? mb_substr($empresa, 0, 160) : null, 'modelo_societario' => 'EMPRESA',
                'endereco' => mb_substr(trim(($o->endereco ?: '') . ($o->bairro ? ' - ' . $o->bairro : '') . ($o->municipio ? ', ' . $o->municipio . '/' . $o->uf : '')), 0, 255),
                'moeda' => $p['moeda'], 'indice' => $p['indice'], 'competencia' => date('Y-m'), 'bdi' => $p['bdi'], 'margem_minima' => $p['margem_minima'], 'tir_minima' => $p['tir_minima'],
                'usuario' => $this->usuario(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (array_keys(config('empreendimento.bloqueadores')) as $chave) {
                $db->table('emp_bloqueadores')->insert(['emp_id' => $id, 'chave' => $chave, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach (array_keys(config('empreendimento.destinos')) as $d) {
                $db->table('emp_liberacoes')->insert(['emp_id' => $id, 'destino' => $d, 'situacao' => 'BLOQUEADA', 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach (config('empreendimento.disciplinas_padrao') as [$disc, $min]) {
                $db->table('emp_projetos')->insert(['emp_id' => $id, 'disciplina' => $disc, 'minimo' => $min ? 1 : 0, 'created_at' => now(), 'updated_at' => now()]);
            }
            foreach (config('empreendimento.licencas_padrao') as [$nome, $orgao, $bloqueio]) {
                $db->table('emp_licencas')->insert(['emp_id' => $id, 'nome' => $nome, 'orgao' => $orgao, 'bloqueio' => $bloqueio ?: null, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->registrar($id, 'EMPREENDIMENTO CONSTITUÍDO', null, ['terreno' => $o->codigo, 'ca_cod' => $o->ca_cod], null, null, 'CONSTITUICAO');
            return ['id' => $id];
        });
    }

    /* ------------------------------------------------------------ leitura */

    public function detalhe(int $id): array
    {
        $this->exigir('visualizar');
        $db = $this->db();
        $e = $this->emp($id);
        $um = function ($t, $ord = 'id') use ($db, $id) { return $db->table($t)->where('emp_id', $id)->orderBy($ord)->get()->all(); };

        $projetos = $um('emp_projetos');
        $versoes = $db->table('emp_projeto_versoes')->where('emp_id', $id)->orderByDesc('versao')->orderByDesc('created_at')->get()->groupBy('projeto_id');
        foreach ($projetos as $p) {
            $p->versoes = ($versoes[$p->id] ?? collect())->values()->all();
            $p->versao_atual = $p->versoes ? $p->versoes[0]->versao : 0;
            $p->tem_arquivo = $p->versoes && $p->versoes[0]->caminho ? 1 : 0;
        }
        $docs = $db->table('emp_licenca_documentos')->where('emp_id', $id)->orderBy('id')->get()->groupBy('licenca_id');
        $licencas = $um('emp_licencas');
        foreach ($licencas as $l) {
            $l->documentos = ($docs[$l->id] ?? collect())->values()->all();
        }
        $unidades = $um('emp_unidades', 'numero');
        $tip = $um('emp_tipologias');
        $viab = $db->table('emp_viabilidades')->where('emp_id', $id)->orderByDesc('versao')->get()->all();
        $cen = $db->table('emp_viab_cenarios')->whereIn('viabilidade_id', array_map(function ($v) { return $v->id; }, $viab) ?: [0])->get()->groupBy('viabilidade_id');
        foreach ($viab as $v) {
            $v->cenarios = ($cen[$v->id] ?? collect())->values()->all();
        }
        $aprov = $db->table('emp_aprovacoes')->where('emp_id', $id)->orderByDesc('id')->first();
        $condicoes = $aprov ? $db->table('emp_condicoes')->where('aprovacao_id', $aprov->id)->orderBy('id')->get()->all() : [];
        $soma = round((float) array_sum(array_map(function ($u) { return (float) $u->fracao_ideal; }, $unidades)), 6);
        $privativa = array_sum(array_map(function ($u) { return (float) $u->area_privativa; }, $unidades));

        return [
            'empreendimento' => $e,
            'origem'         => $this->origem($e),
            'responsaveis'   => $um('emp_responsaveis'),
            'tipologias'     => $tip,
            'areas'          => $um('emp_areas'),
            'diferenciais'   => $um('emp_diferenciais'),
            'estrutura'      => $um('emp_estrutura', 'ordem'),
            'unidades'       => $unidades,
            'projetos'       => $projetos,
            'compatibilizacoes' => $um('emp_compatibilizacoes'),
            'licencas'       => $licencas,
            'viabilidades'   => $viab,
            'aprovacao'      => $aprov,
            'condicoes'      => $condicoes,
            'liberacoes'     => $um('emp_liberacoes'),
            'pendencias'     => $this->pendenciasLiberacao($e),
            'validacao'      => (new EstruturaValidacaoService())->validar($id),
            'quadro_calculado' => $this->quadroAreas($id),
            'lotes'          => $this->lotesEstrutura($id),
            'fisica_instalada' => $this->fisicaInstalada(),
            'historico'      => $db->table('emp_historicos')->where('emp_id', $id)->orderByDesc('id')->limit(300)->get()->all(),
            'indicadores'    => [
                'unidades_projetadas' => (int) array_sum(array_map(function ($t) { return (int) $t->quantidade; }, $tip)),
                'unidades_cadastradas' => count($unidades),
                'area_privativa' => round($privativa, 2),
                'vagas' => (int) array_sum(array_map(function ($u) { return (int) $u->vagas; }, $unidades)) ?: (int) array_sum(array_map(function ($t) { return (int) $t->vagas * (int) $t->quantidade; }, $tip)),
                'vgv_preliminar' => round((float) array_sum(array_map(function ($t) { return (float) $t->preco * (int) $t->quantidade; }, $tip)), 2),
                'soma_fracao' => $soma,
            ],
            'permissoes'     => EmpPermissao::todas(),
            'limite_alcada'  => EmpPermissao::limite('aprovar'),
            'usuario_id'     => (int) \Illuminate\Support\Facades\Auth::id(),
        ];
    }

    /** Terreno de origem: somente leitura (valores, documentos, matricula e viabilidade congelada da compra). */
    private function origem($e): array
    {
        $db = $this->db();
        if (!$e->oportunidade_id) {
            return [];
        }
        $o = $db->table('terreno_oportunidades')->where('id', $e->oportunidade_id)->first();
        $ativo = $db->table('terreno_ativos')->where('oportunidade_id', $e->oportunidade_id)->first();
        $docs = $db->table('terreno_documentos')->where('oportunidade_id', $e->oportunidade_id)->orderBy('id')
            ->get(['id', 'tipo', 'versao', 'situacao', 'validade', 'nome_arquivo', 'caminho'])->map(function ($d) { $d->tem_arquivo = $d->caminho ? 1 : 0; unset($d->caminho); return $d; })->all();
        $viab = $db->table('terreno_viabilidades')->where('oportunidade_id', $e->oportunidade_id)->where('congelada', 1)->orderByDesc('versao')->first();
        return ['oportunidade' => $o, 'ativo' => $ativo, 'documentos' => $docs, 'viabilidade_compra' => $viab];
    }

    /* ------------------------------------------------------------ dados e etapa */

    public function salvarDados(int $id, array $in): void
    {
        $this->exigir('estruturar');
        $this->tx(function () use ($id, $in) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $erros = [];
            $nome = trim((string) ($in['nome'] ?? ''));
            if (mb_strlen($nome) < 3) {
                $erros[] = 'Informe o nome do empreendimento.';
            }
            $datas = [];
            foreach (['prev_lancamento', 'inicio_previsto', 'conclusao_prevista', 'inicio_vendas'] as $k) {
                $v = $in[$k] ?? '';
                if ($v !== '' && $v !== null && !$this->dataValida($v)) {
                    $erros[] = 'Data inválida em ' . str_replace('_', ' ', $k) . '.';
                }
                $datas[$k] = $v ?: null;
            }
            $comp = trim((string) ($in['competencia'] ?? ''));
            if ($comp !== '' && !preg_match('/^\d{4}-\d{2}$/', $comp)) {
                $erros[] = 'Competência inicial inválida (use AAAA-MM).';
            }
            $modelo = (string) ($in['modelo_societario'] ?? 'EMPRESA');
            if (!in_array($modelo, ['EMPRESA', 'SPE'], true)) {
                $erros[] = 'Modelo societário inválido.';
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }
            $dados = $datas + [
                'nome' => mb_substr($nome, 0, 160), 'tipo' => $this->txt($in['tipo'] ?? null, 40), 'padrao' => $this->txt($in['padrao'] ?? null, 30),
                'empresa_responsavel' => $this->txt($in['empresa_responsavel'] ?? null, 160), 'modelo_societario' => $modelo,
                'spe_razao' => $this->txt($in['spe_razao'] ?? null, 160), 'spe_cnpj' => $this->txt($in['spe_cnpj'] ?? null, 20),
                'patrimonio_afetacao' => $this->txt($in['patrimonio_afetacao'] ?? null, 20), 'endereco' => $this->txt($in['endereco'] ?? null, 255),
                'moeda' => $this->txt($in['moeda'] ?? 'BRL', 5) ?: 'BRL', 'indice' => $this->txt($in['indice'] ?? null, 15), 'competencia' => $comp ?: null,
                'bdi' => round($this->num($in['bdi'] ?? 0), 2), 'margem_minima' => round($this->num($in['margem_minima'] ?? 0), 2), 'tir_minima' => round($this->num($in['tir_minima'] ?? 0), 2),
                'preco_m2' => round($this->num($in['preco_m2'] ?? 0), 2), 'vendas_mes' => round($this->num($in['vendas_mes'] ?? 0), 2),
                'entrada_pct' => round($this->num($in['entrada_pct'] ?? 0), 2), 'parcelas_obra' => max(0, (int) ($in['parcelas_obra'] ?? 0)),
                'saldo_chaves_pct' => round($this->num($in['saldo_chaves_pct'] ?? 0), 2), 'observacao' => $this->txt($in['observacao'] ?? null, 2000),
            ];
            [$ant, $novo] = $this->diff($e, $dados);
            if (!$novo) {
                return;
            }
            $db->table('emp_empreendimentos')->where('id', $id)->update($dados + ['updated_at' => now()]);
            $this->registrar($id, 'DADOS ATUALIZADOS', $ant, $novo);
        });
    }

    public function mudarEtapa(int $id, string $acao, ?string $just = null): void
    {
        $this->exigir('estruturar');
        $this->tx(function () use ($id, $acao, $just) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $ordem = array_keys(config('empreendimento.etapas'));
            $i = array_search($e->etapa, $ordem, true);
            $limite = array_search('LIBERACAO', $ordem, true); // LIBERADO so por liberar()
            if ($acao === 'avancar') {
                if ($i >= $limite) {
                    throw new TerrenoException('A etapa de Liberação só avança pela liberação do empreendimento.');
                }
                $nova = $ordem[$i + 1];
                if ($e->etapa === 'ESTRUTURA') {
                    $sv = new EstruturaValidacaoService();
                    $v = $sv->validar($id);
                    if ($v['pendencias']) {
                        throw new TerrenoException(array_merge(['A estrutura física ainda não pode ser concluída:'], $sv->textos($v['pendencias'])));
                    }
                    if ($v['instalado'] && $v['situacao'] !== 'VALIDADA') {
                        throw new TerrenoException('Valide e conclua a estrutura na aba Estrutura física (botão "Validar e concluir estrutura") antes de avançar.');
                    }
                }
            } elseif ($acao === 'retornar') {
                if ($i <= 0) {
                    throw new TerrenoException('O empreendimento já está na primeira etapa.');
                }
                $nova = $ordem[$i - 1];
            } else {
                throw new TerrenoException('Ação inválida.');
            }
            $db->table('emp_empreendimentos')->where('id', $id)->update(['etapa' => $nova, 'updated_at' => now()]);
            $this->registrar($id, $acao === 'avancar' ? 'ETAPA AVANÇADA' : 'ETAPA RETORNADA', ['etapa' => $e->etapa], ['etapa' => $nova], $just, $e->etapa, $nova);
        });
    }

    public function cancelar(int $id, string $justificativa): void
    {
        $this->exigir('liberar');
        if (mb_strlen(trim($justificativa)) < 10) {
            throw new TerrenoException('Informe a justificativa do cancelamento (mínimo de 10 caracteres).');
        }
        $this->tx(function () use ($id, $justificativa) {
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $this->db()->table('emp_empreendimentos')->where('id', $id)->update(['status' => 'CANCELADO', 'updated_at' => now()]);
            $this->registrar($id, 'EMPREENDIMENTO CANCELADO', ['status' => $e->status], ['status' => 'CANCELADO'], trim($justificativa));
        });
    }

    /* ------------------------------------------------------------ cadastros simples */

    private function opcoes(string $spec): array
    {
        if (strpos($spec, 'cfgkeys:') === 0) {
            return array_keys(config('empreendimento.' . substr($spec, 8)));
        }
        if (strpos($spec, 'cfg:') === 0) {
            return config('empreendimento.' . substr($spec, 4));
        }
        return explode(',', $spec);
    }

    public function salvarItem(int $id, string $ent, array $in): int
    {
        $def = self::ENT[$ent] ?? null;
        if (!$def) {
            throw new TerrenoException('Cadastro inválido.');
        }
        $this->exigir($def['a']);
        return $this->tx(function () use ($id, $ent, $def, $in) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $iid = !empty($in['id']) ? (int) $in['id'] : null;
            $atual = $iid ? $db->table($def['t'])->where('id', $iid)->where('emp_id', $id)->first() : null;
            if ($iid && !$atual) {
                throw new TerrenoException('Registro não encontrado.', 404);
            }
            $erros = [];
            $dados = [];
            foreach ($def['c'] as $campo => $spec) {
                $v = array_key_exists($campo, $in) ? $in[$campo] : ($atual->$campo ?? null);
                $tipo = $spec[0];
                $rot = str_replace('_', ' ', $campo);
                $obrig = ($tipo === 'enum' ? ($spec[2] ?? 0) : ($spec[2] ?? 0)) ? true : false;
                $vazio = $v === null || $v === '';
                if ($obrig && $vazio) {
                    $erros[] = 'Informe ' . $rot . '.';
                    continue;
                }
                switch ($tipo) {
                    case 'txt':
                        $dados[$campo] = $this->txt($v, $spec[1]);
                        break;
                    case 'int':
                        $dados[$campo] = $vazio ? 0 : max(0, (int) $v);
                        break;
                    case 'num':
                        $dados[$campo] = $vazio ? 0 : round($this->num($v), $spec[1]);
                        break;
                    case 'date':
                        if (!$vazio && !$this->dataValida($v)) {
                            $erros[] = 'Data inválida em ' . $rot . '.';
                        }
                        $dados[$campo] = $vazio ? null : $v;
                        break;
                    case 'bool':
                        $dados[$campo] = !empty($v) && $v !== '0' ? 1 : 0;
                        break;
                    case 'enum':
                        $ops = $this->opcoes($spec[1]);
                        if ($vazio) {
                            $dados[$campo] = ($campo === 'bloqueio' || $campo === 'vinculo') ? null : ($ops[0] ?? null);
                        } elseif (!in_array((string) $v, $ops, true)) {
                            $erros[] = 'Valor inválido em ' . $rot . '.';
                        } else {
                            $dados[$campo] = (string) $v;
                        }
                        break;
                    case 'ref':
                        if ($vazio) {
                            $dados[$campo] = null;
                        } elseif (!$db->table($spec[1])->where('id', (int) $v)->where('emp_id', $id)->exists() || ($ent === 'estrutura' && $iid && (int) $v === $iid)) {
                            $erros[] = 'Vínculo inválido em ' . $rot . '.';
                        } else {
                            $dados[$campo] = (int) $v;
                        }
                        break;
                    case 'cli':
                        if ($vazio) {
                            $dados[$campo] = null;
                        } elseif (!$db->table('cli')->where('Cod', (int) $v)->exists()) {
                            $erros[] = 'O cadastro informado não existe em clientes/fornecedores.';
                        } else {
                            $dados[$campo] = (int) $v;
                        }
                        break;
                }
            }
            if ($ent === 'unidades' && isset($dados['numero'])) {
                if ($db->table('emp_unidades')->where('emp_id', $id)->where('numero', $dados['numero'])->when($iid, function ($q) use ($iid) { $q->where('id', '<>', $iid); })->exists()) {
                    $erros[] = 'Já existe uma unidade com o número ' . $dados['numero'] . '.';
                }
                $dados['area_total'] = round(($dados['area_privativa'] ?? 0) + ($dados['area_comum'] ?? 0), 2);
                if (($dados['situacao'] ?? '') === 'Planejada' && $dados['area_privativa'] > 0 && $dados['fracao_ideal'] > 0 && !empty($dados['tipologia_id'])) {
                    $dados['situacao'] = 'Configurada';
                }
            }
            if ($ent === 'estrutura') {
                // pavimentos e areas recebem area construida propria; obra e bloco nao
                if (!in_array($dados['tipo'] ?? '', EstruturaValidacaoService::TIPOS_PAVIMENTO, true)) {
                    $dados['area_construida'] = 0;
                }
                if (!$atual && !array_key_exists('computavel', $in)) {
                    $dados['computavel'] = 1;
                }
            }
            if ($ent === 'projetos' && $atual && isset($dados['situacao']) && $dados['situacao'] !== $atual->situacao
                && in_array($dados['situacao'], config('empreendimento.situacoes_projeto_ok'), true)
                && $db->table('emp_compatibilizacoes')->where('projeto_id', $iid)->where('situacao', 'Aberta')->exists()) {
                $erros[] = 'O projeto ' . $atual->disciplina . ' tem compatibilização aberta: resolva as pendências antes de marcá-lo como ' . $dados['situacao'] . '.';
            }
            if ($ent === 'tipologias' && isset($dados['codigo']) && $db->table('emp_tipologias')->where('emp_id', $id)->where('codigo', $dados['codigo'])->when($iid, function ($q) use ($iid) { $q->where('id', '<>', $iid); })->exists()) {
                $erros[] = 'Já existe uma tipologia com o código ' . $dados['codigo'] . '.';
            }
            if ($erros) {
                throw new TerrenoException($erros);
            }
            $rot = strtoupper($def['r']);
            if ($atual) {
                [$ant, $novo] = $this->diff($atual, $dados);
                if ($novo) {
                    $db->table($def['t'])->where('id', $iid)->update($dados + ['updated_at' => now()]);
                    $this->registrar($id, mb_strtoupper($rot) . ' ALTERADO(A)', ['id' => $iid] + $ant, $novo);
                }
                return $iid;
            }
            $novoId = (int) $db->table($def['t'])->insertGetId($dados + ['emp_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $this->registrar($id, mb_strtoupper($rot) . ' INCLUÍDO(A)', null, ['id' => $novoId] + $dados);
            return $novoId;
        });
    }

    /** Exclusao definitiva: so sem vinculos (dependencias validadas) e com auditoria. */
    public function excluirItem(int $id, string $ent, int $iid): void
    {
        $def = self::ENT[$ent] ?? null;
        if (!$def) {
            throw new TerrenoException('Cadastro inválido.');
        }
        $this->exigir('excluir');
        $this->tx(function () use ($id, $ent, $def, $iid) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $r = $db->table($def['t'])->where('id', $iid)->where('emp_id', $id)->first();
            if (!$r) {
                throw new TerrenoException('Registro não encontrado.', 404);
            }
            $dep = [];
            foreach ($def['dep'] as [$tab, $col, $rot]) {
                try {
                    $n = (int) $db->table($tab)->where($col, $iid)->count();
                } catch (\Throwable $e) {
                    $n = 0; // tabela de modulo posterior (prj_*) ainda nao existe nesta base
                }
                if ($n) {
                    $dep[] = $n . ' ' . $rot;
                }
            }
            if ($ent === 'unidades' && $r->situacao === 'Reservada') {
                $dep[] = 'reserva comercial ativa';
            }
            if ($dep) {
                throw new TerrenoException('Não é possível excluir: o registro possui vínculos (' . implode(', ', $dep) . ').');
            }
            if ($ent === 'unidades') {
                $this->liberarEspelhoComercial([$iid]);
            }
            $db->table($def['t'])->where('id', $iid)->delete();
            $this->registrar($id, mb_strtoupper($def['r']) . ' EXCLUÍDO(A)', (array) $r, null);
        });
    }

    /* ------------------------------------------------------------ estrutura fisica */

    /** A migration do gerador por intervalos (lotes, classe/nível do pavimento e duplex) já foi aplicada nesta base? */
    public function fisicaInstalada(): bool
    {
        if ($this->fisicaOk === null) {
            try {
                $s = $this->db()->getSchemaBuilder();
                $this->fisicaOk = $s->hasTable('emp_estrutura_lotes') && $s->hasColumn('emp_estrutura', 'lote_id') && $s->hasColumn('emp_estrutura', 'nivel')
                    && $s->hasColumn('emp_estrutura', 'classe') && $s->hasColumn('emp_unidades', 'lote_id') && $s->hasColumn('emp_unidades', 'estrutura_sup_id');
            } catch (\Throwable $e) {
                $this->fisicaOk = false;
            }
        }
        return $this->fisicaOk;
    }
    /** Lotes da Estrutura física (mais novo primeiro), com a quantidade de unidades que ainda existem de cada um. */
    public function lotesEstrutura(int $id): array
    {
        if (!$this->fisicaInstalada()) {
            return [];
        }
        $db = $this->db();
        $atuais = $db->table('emp_unidades')->where('emp_id', $id)->whereNotNull('lote_id')->selectRaw('lote_id, count(*) as n')->groupBy('lote_id')->pluck('n', 'lote_id');
        return $db->table('emp_estrutura_lotes')->where('emp_id', $id)->orderByDesc('id')->get()->map(function ($l) use ($atuais) {
            $l->resumo = $l->resumo ? json_decode($l->resumo, true) : null;
            $l->unidades_atuais = (int) ($atuais[$l->id] ?? 0);
            unset($l->configuracao);
            return $l;
        })->all();
    }
    /** Distribui as fracoes ideais proporcionalmente a area total de cada unidade e fecha a soma em 100%. */
    public function calcularFracoes(int $id): array
    {
        $this->exigir('estruturar');
        return $this->tx(function () use ($id) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $un = $db->table('emp_unidades')->where('emp_id', $id)->get();
            $total = (float) $un->sum('area_total');
            if (!$un->count() || $total <= 0) {
                throw new TerrenoException('Cadastre unidades com área para calcular as frações ideais.');
            }
            $fr = [];
            foreach ($un as $u) {
                $fr[$u->id] = round($u->area_total / $total * 100, 6);
            }
            $dif = round(100 - array_sum($fr), 6);
            if (abs($dif) > 0) {
                $maior = $un->sortByDesc('area_total')->first();
                $fr[$maior->id] = round($fr[$maior->id] + $dif, 6);
            }
            foreach ($fr as $uid => $v) {
                $db->table('emp_unidades')->where('id', $uid)->update(['fracao_ideal' => $v, 'updated_at' => now()]);
            }
            $db->table('emp_unidades')->where('emp_id', $id)->where('situacao', 'Planejada')->whereNotNull('tipologia_id')->where('area_privativa', '>', 0)->update(['situacao' => 'Configurada']);
            $this->registrar($id, 'FRAÇÕES IDEAIS CALCULADAS', null, ['unidades' => $un->count(), 'soma' => round(array_sum($fr), 6)]);
            return ['unidades' => $un->count()];
        });
    }

    /**
     * Exclui um item da estrutura COM tudo o que existe dentro dele (itens filhos e unidades) ou, sem item, toda a estrutura e
     * todas as unidades do empreendimento. So e barrado por unidade com reserva comercial ativa. Fica na auditoria com a lista do que saiu.
     */
    /**
     * Vínculos de uma lista de registros com as tabelas dos outros módulos (a mesma lista 'dep' de ENT), em lote.
     * $ignorar: tabelas que saem junto na mesma exclusão (filhos e unidades da própria estrutura). Devolve frases "N rótulo".
     */
    protected function vinculosEmLote(string $ent, array $ids, array $ignorar = []): array
    {
        $db = $this->db();
        $r = [];
        if (!$ids) {
            return $r;
        }
        foreach (self::ENT[$ent]['dep'] as [$tab, $col, $rot]) {
            if (in_array($tab, $ignorar, true)) {
                continue;
            }
            $n = 0;
            try {
                foreach (array_chunk($ids, 500) as $lote) {
                    $n += (int) $db->table($tab)->whereIn($col, $lote)->count();
                }
            } catch (\Throwable $e) {
                $n = 0; // tabela de módulo posterior que ainda não existe nesta base
            }
            if ($n) {
                $r[] = $n . ' ' . $rot;
            }
        }
        return $r;
    }

    /**
     * com_unidades é o espelho comercial da unidade (dado derivado, criado no primeiro uso do Comercial). Só sai junto com a unidade
     * quando está DISPONÍVEL; em qualquer outra situação a exclusão é barrada.
     */
    protected function liberarEspelhoComercial(array $ids): void
    {
        if (!$ids) {
            return;
        }
        $db = $this->db();
        try {
            $linhas = $db->table('com_unidades')->whereIn('unidade_id', $ids)->get(['id', 'unidade_id', 'situacao']);
        } catch (\Throwable $e) {
            return; // base sem o módulo Comercial
        }
        $uso = $linhas->filter(function ($l) { return $l->situacao !== 'DISPONIVEL'; });
        if ($uso->count()) {
            throw new TerrenoException('Não é possível excluir: ' . $uso->count() . ' unidade(s) com situação comercial diferente de disponível (reservada, vendida, bloqueada...).');
        }
        foreach (array_chunk($linhas->pluck('id')->all(), 500) as $lote) {
            $db->table('com_unidades')->whereIn('id', $lote)->delete();
        }
    }

    public function excluirEstrutura(int $id, ?int $no): array
    {
        $this->exigir('excluir');
        return $this->tx(function () use ($id, $no) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $nos = $db->table('emp_estrutura')->where('emp_id', $id)->get(['id', 'pai_id', 'tipo', 'nome']);
            $ids = [];
            if ($no) {
                if (!$nos->where('id', $no)->count()) {
                    throw new TerrenoException('Item da estrutura não encontrado.', 404);
                }
                $ids = [$no];
                $mudou = true;
                while ($mudou) { // desce a arvore: todo item cujo pai ja esta na lista
                    $mudou = false;
                    foreach ($nos as $n) {
                        if ($n->pai_id && in_array((int) $n->pai_id, $ids, true) && !in_array((int) $n->id, $ids, true)) {
                            $ids[] = (int) $n->id;
                            $mudou = true;
                        }
                    }
                }
            } else {
                $ids = $nos->pluck('id')->map(function ($x) { return (int) $x; })->all();
            }
            $un = $db->table('emp_unidades')->where('emp_id', $id)->when($no, function ($q) use ($ids) { $q->where(function ($w) use ($ids) { $w->whereIn('estrutura_id', $ids)->orWhereIn('estrutura_sup_id', $ids); }); })->get(['id', 'numero', 'situacao']);
            $reservadas = $un->where('situacao', 'Reservada')->pluck('numero')->all();
            if ($reservadas) {
                throw new TerrenoException('Não é possível excluir: há unidade(s) com reserva comercial ativa (' . implode(', ', array_slice($reservadas, 0, 10)) . (count($reservadas) > 10 ? '...' : '') . '). Libere a reserva antes.');
            }
            $bloq = array_merge($this->vinculosEmLote('unidades', $un->pluck('id')->all()), $this->vinculosEmLote('estrutura', $ids, ['emp_estrutura', 'emp_unidades']));
            if ($bloq) {
                throw new TerrenoException(array_merge(['Não é possível excluir: a estrutura tem vínculos com outros módulos:'], $bloq, ['Desfaça ou conclua esses vínculos antes de excluir.']));
            }
            $this->liberarEspelhoComercial($un->pluck('id')->all());
            foreach (array_chunk($un->pluck('id')->all(), 200) as $lote) {
                $db->table('emp_unidades')->whereIn('id', $lote)->delete();
            }
            foreach (array_chunk($ids, 200) as $lote) {
                $db->table('emp_estrutura')->whereIn('id', $lote)->delete();
            }
            $nomes = $nos->filter(function ($n) use ($ids) { return in_array((int) $n->id, $ids, true); })->map(function ($n) { return $n->tipo . ': ' . $n->nome; })->values()->all();
            $this->registrar($id, $no ? 'ESTRUTURA EXCLUÍDA (COM O CONTEÚDO)' : 'TODA A ESTRUTURA EXCLUÍDA', ['itens' => $nomes, 'unidades' => array_slice($un->pluck('numero')->all(), 0, 300)], ['itens_excluidos' => count($ids), 'unidades_excluidas' => $un->count()]);
            return ['itens' => count($ids), 'unidades' => $un->count()];
        });
    }

    public function anexarPlanta(int $id, int $uid, UploadedFile $arq): void
    {
        $this->exigir('estruturar');
        $ext = $this->validarArquivo($arq);
        $this->tx(function ($desfazer) use ($id, $uid, $arq, $ext) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $u = $db->table('emp_unidades')->where('id', $uid)->where('emp_id', $id)->first();
            if (!$u) {
                throw new TerrenoException('Unidade não encontrada.', 404);
            }
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $id . '/plantas', bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $nome = $this->nomeArquivo($arq);
            // a planta anterior nao e apagada do disco: fica referenciada no historico
            $db->table('emp_unidades')->where('id', $uid)->update(['planta_caminho' => $caminho, 'planta_nome' => $nome, 'updated_at' => now()]);
            $this->registrar($id, 'PLANTA DA UNIDADE ANEXADA', ['unidade' => $u->numero, 'arquivo_anterior' => $u->planta_caminho], ['arquivo' => $nome]);
        });
    }

    /* ------------------------------------------------------------ projetos e licencas */

    public function anexarVersaoProjeto(int $id, int $pid, array $in, ?UploadedFile $arq): void
    {
        $this->exigir('projetar');
        $ext = $arq ? $this->validarArquivo($arq) : null;
        $this->tx(function ($desfazer) use ($id, $pid, $in, $arq, $ext) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $p = $db->table('emp_projetos')->where('id', $pid)->where('emp_id', $id)->first();
            if (!$p) {
                throw new TerrenoException('Projeto não encontrado.', 404);
            }
            $entrega = $in['entrega_data'] ?? '';
            if ($entrega !== '' && !$this->dataValida($entrega)) {
                throw new TerrenoException('Data de entrega inválida.');
            }
            $ult = $db->table('emp_projeto_versoes')->where('projeto_id', $pid)->orderByDesc('versao')->first();
            if ($ult && $ult->versao > 0 && !$arq && empty(trim((string) ($in['justificativa'] ?? '')))) {
                throw new TerrenoException('Informe a justificativa da nova revisão ou anexe o arquivo.');
            }
            $caminho = null;
            $nome = null;
            if ($arq) {
                $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $id . '/projetos', bin2hex(random_bytes(10)) . '.' . $ext, 'local');
                $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
                $nome = $this->nomeArquivo($arq);
            }
            $versao = ($ult ? (int) $ult->versao : 0) + 1;
            // cada envio gera uma nova versao; as anteriores (e seus arquivos) permanecem intactas
            $db->table('emp_projeto_versoes')->insert([
                'emp_id' => $id, 'projeto_id' => $pid, 'versao' => $versao, 'revisao' => $this->txt($in['revisao'] ?? null, 20), 'descricao' => $this->txt($in['descricao'] ?? null, 255),
                'caminho' => $caminho, 'nome_arquivo' => $nome, 'entrega_data' => $entrega ?: null, 'justificativa' => $this->txt($in['justificativa'] ?? null, 255), 'usuario' => $this->usuario(),
            ]);
            $this->registrar($id, 'VERSÃO DE PROJETO REGISTRADA', null, ['disciplina' => $p->disciplina, 'versao' => $versao, 'arquivo' => $nome], $this->txt($in['justificativa'] ?? null, 255));
        });
    }

    public function anexarDocumentoLicenca(int $id, int $lid, ?string $tipo, UploadedFile $arq): void
    {
        $this->exigir('projetar');
        $ext = $this->validarArquivo($arq);
        $this->tx(function ($desfazer) use ($id, $lid, $tipo, $arq, $ext) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $l = $db->table('emp_licencas')->where('id', $lid)->where('emp_id', $id)->first();
            if (!$l) {
                throw new TerrenoException('Licença não encontrada.', 404);
            }
            $caminho = $arq->storeAs('empreendimentos/' . session('base') . '/' . $id . '/licencas', bin2hex(random_bytes(10)) . '.' . $ext, 'local');
            $desfazer(function () use ($caminho) { Storage::disk('local')->delete($caminho); });
            $nome = $this->nomeArquivo($arq);
            $db->table('emp_licenca_documentos')->insert(['emp_id' => $id, 'licenca_id' => $lid, 'tipo' => $this->txt($tipo, 60), 'caminho' => $caminho, 'nome_arquivo' => $nome, 'usuario' => $this->usuario()]);
            $this->registrar($id, 'DOCUMENTO DE LICENÇA ANEXADO', null, ['licenca' => $l->nome, 'arquivo' => $nome]);
        });
    }

    /* ------------------------------------------------------------ bloqueadores e pendencias */

    public function salvarBloqueadores(int $id, array $ativos, string $justificativa): void
    {
        $this->exigir('liberar');
        $this->tx(function () use ($id, $ativos, $justificativa) {
            $db = $this->db();
            $e = $this->emp($id, true);
            $this->exigirAberto($e);
            $chaves = array_keys(config('empreendimento.bloqueadores'));
            $ativos = array_values(array_intersect($chaves, $ativos));
            $antes = $this->bloqueadoresAtivos($id);
            $desligados = array_values(array_diff($antes, $ativos));
            if ($desligados && mb_strlen(trim($justificativa)) < 10) {
                throw new TerrenoException('Para desativar um bloqueador informe a justificativa (mínimo de 10 caracteres).');
            }
            foreach ($chaves as $c) {
                $db->table('emp_bloqueadores')->where('emp_id', $id)->where('chave', $c)->update(['ativo' => in_array($c, $ativos, true) ? 1 : 0, 'updated_at' => now()]);
            }
            if ($antes != $ativos) {
                $this->registrar($id, 'BLOQUEADORES ALTERADOS', ['ativos' => $antes], ['ativos' => $ativos], trim($justificativa) ?: null);
            }
        });
    }

    public function bloqueadoresAtivos(int $id): array
    {
        $db = $this->db();
        $linhas = $db->table('emp_bloqueadores')->where('emp_id', $id)->pluck('ativo', 'chave')->all();
        $out = [];
        foreach (array_keys(config('empreendimento.bloqueadores')) as $c) {
            if (!array_key_exists($c, $linhas) || (int) $linhas[$c] === 1) {
                $out[] = $c;
            }
        }
        return $out;
    }

    /** Pendencias da liberacao: cada item diz se esta ok e se e bloqueador ativo neste empreendimento. */
    public function pendenciasLiberacao($e): array
    {
        $db = $this->db();
        $id = (int) $e->id;
        $ativos = $this->bloqueadoresAtivos($id);
        $rot = config('empreendimento.bloqueadores');
        $out = [];

        $un = $db->table('emp_unidades')->where('emp_id', $id)->get(['fracao_ideal']);
        $soma = round((float) $un->sum('fracao_ideal'), 6);
        $out[] = ['chave' => 'FRACAO_IDEAL', 'ok' => $un->count() > 0 && abs($soma - 100) <= 0.0005,
            'detalhe' => $un->count() ? 'Soma de ' . rtrim(rtrim(number_format($soma, 6, ',', '.'), '0'), ',') . '% em ' . $un->count() . ' unidade(s)' : 'Nenhuma unidade cadastrada'];

        $minimos = $db->table('emp_projetos')->where('emp_id', $id)->where('minimo', 1)->get();
        $falta = [];
        $avisoArt = [];
        foreach ($minimos as $p) {
            $okSit = in_array($p->situacao, config('empreendimento.situacoes_projeto_ok'), true);
            $okArt = in_array($p->art_rrt_situacao, ['Recebida', 'Dispensada'], true);
            if (!$okSit) {
                $falta[] = $p->disciplina;
            } elseif (!$okArt) {
                if ($p->situacao === 'Entregue') {
                    $avisoArt[] = $p->disciplina; // entregue: ART/RRT pendente apenas avisa, nao bloqueia
                } else {
                    $falta[] = $p->disciplina . ' (ART/RRT)';
                }
            }
        }
        $det = $minimos->count() ? ($falta ? 'Pendentes: ' . implode(', ', $falta) : 'Todos os projetos mínimos aprovados ou entregues') : 'Nenhum projeto mínimo definido';
        $out[] = ['chave' => 'PROJETOS_MINIMOS', 'ok' => $minimos->count() > 0 && !$falta, 'detalhe' => $det,
            'aviso' => $avisoArt ? 'Atenção: ART/RRT pendente em ' . implode(', ', $avisoArt) . ' (entregue; não bloqueia a liberação).' : null];

        foreach (['ALVARA_CONSTRUCAO', 'REGISTRO_INCORPORACAO'] as $ch) {
            $ls = $db->table('emp_licencas')->where('emp_id', $id)->where('bloqueio', $ch)->get();
            $nao = $ls->filter(function ($l) { return $l->situacao !== 'Aprovada'; });
            $out[] = ['chave' => $ch, 'ok' => $ls->count() > 0 && !$nao->count(), 'detalhe' => $ls->count() ? ($nao->count() ? $nao->first()->nome . ': ' . $nao->first()->situacao : 'Aprovada') : 'Licença não cadastrada'];
        }

        // Sem burocracia: nao ha aprovacao por alcada; basta uma versao da viabilidade congelada.
        $cong = $db->table('emp_viabilidades')->where('emp_id', $id)->where('congelada', 1)->orderByDesc('versao')->first();
        $out[] = ['chave' => 'VIABILIDADE_APROVADA', 'ok' => (bool) $cong, 'detalhe' => $cong ? 'Viabilidade V' . $cong->versao . ' congelada' : 'Congele uma versão da viabilidade consolidada'];

        foreach ($out as &$o) {
            $o['rotulo'] = $rot[$o['chave']];
            $o['bloqueador'] = in_array($o['chave'], $ativos, true);
        }
        unset($o);
        // a estrutura fisica e sempre bloqueadora: frações em 100% sozinhas não a concluem
        $v = (new EstruturaValidacaoService())->validar($id);
        $okEstr = $v['instalado'] ? $v['situacao'] === 'VALIDADA' : (!$v['pendencias'] && $v['situacao'] !== 'SEM_ESTRUTURA');
        $out[] = ['chave' => 'ESTRUTURA_VALIDADA', 'rotulo' => 'Estrutura física validada', 'bloqueador' => true, 'ok' => $okEstr,
            'detalhe' => $okEstr ? 'Validada' : ($v['pendencias'] ? count($v['pendencias']) . ' pendência(s) na aba Estrutura física' : 'Gerada, mas ainda não validada e concluída')];
        return $out;
    }

    /* ------------------------------------------------------------ arquivos */

    /** Arquivo de um registro do empreendimento: tipo versao | planta | licenca. */
    public function arquivo(int $id, string $tipo, int $aid)
    {
        $this->exigir('visualizar');
        $this->emp($id);
        $db = $this->db();
        if ($tipo === 'versao') {
            $r = $db->table('emp_projeto_versoes')->where('id', $aid)->where('emp_id', $id)->first();
            $c = $r->caminho ?? null; $n = $r->nome_arquivo ?? null;
        } elseif ($tipo === 'planta') {
            $r = $db->table('emp_unidades')->where('id', $aid)->where('emp_id', $id)->first();
            $c = $r->planta_caminho ?? null; $n = $r->planta_nome ?? null;
        } elseif ($tipo === 'licenca') {
            $r = $db->table('emp_licenca_documentos')->where('id', $aid)->where('emp_id', $id)->first();
            $c = $r->caminho ?? null; $n = $r->nome_arquivo ?? null;
        } else {
            throw new TerrenoException('Arquivo não encontrado.', 404);
        }
        if (!$c || !Storage::disk('local')->exists($c)) {
            throw new TerrenoException('Arquivo não encontrado.', 404);
        }
        return (object) ['caminho' => $c, 'nome' => $n ?: basename($c)];
    }

    /** Documento herdado da aquisicao (somente leitura). */
    public function arquivoOrigem(int $id, int $did)
    {
        $this->exigir('visualizar');
        $e = $this->emp($id);
        $d = $this->db()->table('terreno_documentos')->where('id', $did)->where('oportunidade_id', $e->oportunidade_id)->first();
        if (!$d || !$d->caminho || !Storage::disk('local')->exists($d->caminho)) {
            throw new TerrenoException('Arquivo não encontrado.', 404);
        }
        return (object) ['caminho' => $d->caminho, 'nome' => $d->nome_arquivo ?: basename($d->caminho)];
    }
}
