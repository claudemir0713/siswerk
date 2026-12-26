<?php

namespace App\Http\Controllers\fiscal;

use App\Http\Controllers\Controller;
use App\Services\Financeiro\FinanceiroEscopo;
use App\Services\Fiscal\SefazDistribuicaoService;
use App\Services\Nfeabi\NfeAbiAssinador;
use App\Services\Nfeabi\NfeAbiContrato;
use App\Services\Nfeabi\NfeAbiDanfe;
use App\Services\Nfeabi\NfeAbiForaDoAr;
use App\Services\Nfeabi\NfeAbiService;
use App\Services\Nfeabi\NfeAbiWebService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Telas de NF-e ABI: notas, configuração fiscal e a emissão a partir da unidade legada (reservas) ou do contrato do
 * Comercial (com_contratos, nota com contrato_id). Regras em App\Services\Nfeabi.
 */
class NfeAbiController extends Controller
{
    public function __construct(private NfeAbiService $nfe, private NfeAbiContrato $ctr)
    {
    }

    // campos que se preenchem pelo aviso "Falta para gerar o XML": [rótulo, largura, tamanho]
    private const CAMPOS = [
        'empresa' => [
            'razao' => ['Razão social', 8, 255], 'cnpj' => ['CNPJ', 4, 20],
            'endereco' => ['Endereço', 6, 255], 'numero' => ['Número', 2, 20], 'complemento' => ['Complemento', 4, 60],
            'bairro' => ['Bairro', 3, 50], 'cidade' => ['Cidade', 3, 100], 'uf' => ['UF', 1, 2],
            'cep' => ['CEP', 3, 15], 'cod_municipio_ibge' => ['Código IBGE', 2, 7],
        ],
        'cli' => [
            'Razao' => ['Nome', 8, 50], 'Cnpj' => ['CPF ou CNPJ', 4, 20],
            'Ender' => ['Endereço', 6, 50], 'numero' => ['Número', 2, 20], 'complemento' => ['Complemento', 4, 60],
            'Bairro' => ['Bairro', 4, 30], 'Mun' => ['Cidade', 4, 30], 'Uf' => ['UF', 1, 2], 'Cep' => ['CEP', 3, 10],
        ],
        'regime' => [
            'nfeabi_regime' => ['Regime do IBS/CBS', 12, 20],
        ],
        'ca' => [
            'cnpj_ca' => ['CNPJ do empreendimento', 3, 50],
            'indicador_incorporacao' => ['Venda por incorporação', 5, 1], 'cno' => ['CNO (cadastro da obra)', 2, 20], 'cib' => ['CIB do terreno', 2, 20],
            'endereco' => ['Endereço da obra', 6, 255], 'end_numero' => ['Número do endereço', 2, 20], 'bairro' => ['Bairro', 4, 255],
            'cidade' => ['Cidade', 4, 255], 'uf' => ['UF', 1, 2], 'cep' => ['CEP', 3, 15], 'cod_municipio_ibge' => ['Código IBGE', 2, 7],
        ],
    ];

    private function permitir(): void
    {
        FinanceiroEscopo::autorizar('nfeabi.index');
        abort_unless(session('base'), 403, 'Nenhuma empresa selecionada.');
    }

    public function index()
    {
        $this->permitir();
        // só a lista de empreendimentos com venda; as unidades vêm por AJAX, um empreendimento por vez
        $empreendimentos = $this->nfe->db()->table('reservas as r')->join('ca', 'ca.Cod', '=', 'r.centro_custo')
            ->where('r.Status', 'Vendido')->groupBy('ca.Cod', 'ca.Ca')->orderBy('ca.Ca')
            ->selectRaw('ca.Cod as id, ca.Ca as nome, count(*) as vendidas')->get();

        return view('fiscal.nfeabi.index', ['notas' => $this->listarNotas(), 'empreendimentos' => $empreendimentos, 'config' => $this->nfe->config()]);
    }

    /** Unidades vendidas de um empreendimento (trecho da tela). */
    public function unidades(Request $request)
    {
        $this->permitir();
        $ca = (int) $request->query('ca');
        abort_unless($ca > 0, 422, 'Escolha um empreendimento.');
        $db = $this->nfe->db();
        // toda unidade com status "Vendido" (ou que já tem nota) entra aqui; o que faltar é preenchido na emissão
        $unidades = $db->table('reservas as r')->where('r.centro_custo', $ca)
            ->where(fn ($w) => $w->where('r.Status', 'Vendido')
                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('nfeabi_notas as x')->whereColumn('x.id_reserva', 'r.Id')))
            ->orderBy('r.no_apto')->get(['r.Id', 'r.no_apto', 'r.dt_reserva', 'r.cod_cli']);
        $ids = $unidades->pluck('Id');
        $compradores = $db->table('reservas_comprador as rc')->join('cli', 'cli.Cod', '=', 'rc.cod_cli')
            ->whereIn('rc.id_reserva', $ids)->get(['rc.id_reserva', 'cli.Razao'])
            ->groupBy('id_reserva')->map(fn ($l) => $l->pluck('Razao')->map(fn ($n) => trim($n))->implode(', '));
        // sem comprador informado nos "Dados da nota": o cliente da própria unidade
        $clientes = $db->table('cli')->whereIn('Cod', $unidades->pluck('cod_cli')->filter()->unique())->pluck('Razao', 'Cod');
        $imoveis = $db->table('reservas_registro')->whereIn('id_reserva', $ids)
            ->selectRaw('id_reserva, count(*) as qtd')->groupBy('id_reserva')->pluck('qtd', 'id_reserva');
        // emitida quando todos os imóveis têm nota autorizada; rascunho quando há algum em aberto
        $porUnidade = $db->table('nfeabi_notas')->whereIn('id_reserva', $ids)->where('situacao', '<>', 'CANCELADA')
            ->get(['id', 'id_reserva', 'id_registro', 'serie', 'numero', 'ambiente', 'situacao', 'valor', 'parcelas'])->groupBy('id_reserva');
        foreach ($unidades as $u) {
            $dela = $porUnidade->get($u->Id, collect());
            $u->comprador = $compradores->get($u->Id) ?: trim((string) $clientes->get($u->cod_cli));
            $u->venda = preg_match('/^[12]\d{3}-\d\d-\d\d/', (string) $u->dt_reserva) ? date('d/m/Y', strtotime($u->dt_reserva)) : '';
            $u->imoveis = (int) $imoveis->get($u->Id, 0);
            $u->estado = $dela->where('situacao', 'AUTORIZADA')->count() >= max(1, $u->imoveis) ? 'emitida'
                : ($dela->where('situacao', '!=', 'AUTORIZADA')->isNotEmpty() ? 'rascunho' : 'pendente');
            // rascunho sem nada faltando pode ser enviado direto do cartão (o envio confere tudo de novo)
            $u->prontas = collect();
            $u->faltas = [];
            foreach ($dela->where('situacao', 'RASCUNHO') as $nota) {
                [$unidade, $registros] = $this->carregar((int) $u->Id, (int) $nota->id_registro);
                $registro = $registros->firstWhere('id', $nota->id_registro);
                if (! $registro) continue;
                $conferencia = $this->nfe->montar($unidade, $registro, (array) json_decode((string) $nota->parcelas, true));
                if (! $conferencia['faltas'] && $conferencia['dados']['ambiente'] === (int) $nota->ambiente) $u->prontas->push($nota);
                else $u->faltas = array_merge($u->faltas, $conferencia['faltas'] ?: ['O ambiente mudou: gere o XML de novo.']);
            }
        }
        // o que já foi começado aparece primeiro
        $unidades = $unidades->sortBy(fn ($u) => $u->estado === 'rascunho' ? 0 : 1)->values();

        return view('fiscal.nfeabi._unidades', ['unidades' => $unidades]);
    }

    /** Tabela de notas (trecho da tela), para atualizar sem recarregar. */
    public function notas()
    {
        $this->permitir();

        return view('fiscal.nfeabi._notas', ['notas' => $this->listarNotas()]);
    }

    private function listarNotas()
    {
        return $this->notasComUnidade()->orderByDesc('n.id')
            ->get(array_merge(['n.id', 'n.id_reserva', 'n.serie', 'n.numero', 'n.ambiente', 'n.situacao', 'n.valor', 'n.updated_at'], $this->colunasUnidade(), [
                // recebimentos já informados à SEFAZ nesta nota (eventos de pagamento aceitos)
                DB::raw("(select count(*) from nfeabi_eventos ev where ev.id_nota = n.id and ev.tipo = '112310' and ev.cstat <> 'ENV') as informados")]));
    }

    /** nfeabi_notas (n) com empreendimento e unidade, seja a nota da unidade legada ou do contrato do Comercial. */
    private function notasComUnidade()
    {
        $q = $this->nfe->db()->table('nfeabi_notas as n')
            ->leftJoin('reservas as r', 'r.Id', '=', 'n.id_reserva')
            ->leftJoin('reservas_registro as g', 'g.id', '=', 'n.id_registro');
        if (! $this->ctr->disponivel()) return $q->leftJoin('ca', 'ca.Cod', '=', 'r.centro_custo');

        return $q->leftJoin('com_contratos as ct', 'ct.id', '=', 'n.contrato_id')
            ->leftJoin('emp_unidades as eu', 'eu.id', '=', 'ct.unidade_id')
            ->leftJoin('emp_empreendimentos as ee', 'ee.id', '=', 'ct.emp_id')
            ->leftJoin('nfeabi_contratos as nc', 'nc.contrato_id', '=', 'n.contrato_id')
            ->leftJoin('ca', 'ca.Cod', '=', DB::raw('COALESCE(r.centro_custo, ee.ca_cod)'));
    }

    /** Colunas no_apto, empreendimento, imovel, matricula e contrato_id/contrato_numero de notasComUnidade(). */
    private function colunasUnidade(): array
    {
        if (! $this->ctr->disponivel()) {
            return ['r.no_apto', 'ca.Ca as empreendimento', 'g.descricao as imovel', 'g.matricula', DB::raw('NULL as contrato_id'), DB::raw('NULL as contrato_numero')];
        }

        return [DB::raw('COALESCE(r.no_apto, eu.numero) as no_apto'), DB::raw('COALESCE(ca.Ca, ee.nome) as empreendimento'),
            DB::raw('COALESCE(g.descricao, nc.tipo_imovel) as imovel'), DB::raw('COALESCE(g.matricula, nc.matricula) as matricula'),
            'n.contrato_id', 'ct.numero as contrato_numero'];
    }

    /** A "unidade" que o cálculo do pagamento usa (empreendimento e redutores), para nota de unidade ou de contrato. */
    private function unidadeDaNota(object $nota): ?object
    {
        if (! empty($nota->contrato_id)) return $this->ctr->carregar((int) $nota->contrato_id)['unidade'];

        return $this->nfe->db()->table('reservas')->where('Id', $nota->id_reserva)->first();
    }

    /** Confere de novo os dados de um rascunho: [conferência de montar(), chave da nota para gravarRascunho()] ou null se o imóvel sumiu. */
    private function conferirNota(object $nota): ?array
    {
        if (! empty($nota->contrato_id)) {
            $c = $this->ctr->carregar((int) $nota->contrato_id);

            return [$this->nfe->montar($c['unidade'], $c['registro'], (array) json_decode((string) $nota->parcelas, true), $c['clientes']), ['contrato_id' => (int) $nota->contrato_id]];
        }
        [$unidade, $registros] = $this->carregar((int) $nota->id_reserva, (int) $nota->id_registro);
        $registro = $registros->firstWhere('id', $nota->id_registro);
        if (! $registro) return null;

        return [$this->nfe->montar($unidade, $registro, (array) json_decode((string) $nota->parcelas, true)), ['id_reserva' => (int) $nota->id_reserva, 'id_registro' => (int) $registro->id]];
    }

    public function configuracao(SefazDistribuicaoService $certificados)
    {
        $this->permitir();
        $db = $this->nfe->db();
        $config = $this->nfe->config();
        $empresa = $db->table('empresa')->first();
        try {
            $cert = $certificados->status();
        } catch (\Throwable $e) {
            report($e);
            $cert = ['configurado' => false, 'valido' => false, 'motivo' => 'Não foi possível ler o certificado.'];
        }
        // o certificado precisa ser da mesma raiz de CNPJ da empresa (mesma regra do envio)
        $raiz = substr(NfeAbiService::dig($cert['cnpj'] ?? ''), 0, 8);
        if ($cert['valido'] && $raiz !== '' && $raiz !== substr(NfeAbiService::dig($empresa->cnpj ?? ''), 0, 8)) {
            $cert = ['valido' => false, 'motivo' => 'O certificado cadastrado é de outro CNPJ.'] + $cert;
        }

        return view('fiscal.nfeabi.configuracao', [
            'config' => $config, 'empresa' => $empresa, 'cert' => $cert,
            'faltasEmpresa' => $this->nfe->faltasEmitente($empresa),
            'respOk' => strlen(NfeAbiService::dig($config->resp_cnpj)) === 14 && $config->resp_contato && $config->resp_email && $config->resp_fone,
            // maior número já usado na série atual, por ambiente
            'usados' => $db->table('nfeabi_notas')->where('serie', $config->serie)->groupBy('ambiente')
                ->selectRaw('ambiente, max(numero) as numero')->pluck('numero', 'ambiente'),
            'semProducao' => ! config('nfeabi.autorizacao.1'),
        ]);
    }

    public function salvarConfiguracao(Request $request)
    {
        $this->permitir();
        $v = Validator::make($request->all(), [
            'serie' => 'required|integer|min:0|max:999',
            'proximo_numero' => 'required|integer|min:1|max:999999999',
            'ambiente' => 'required|in:1,2',
            'aliq_ibs_uf' => 'nullable|string|max:10', 'aliq_ibs_mun' => 'nullable|string|max:10',
            'aliq_cbs' => 'nullable|string|max:10', 'reducao' => 'nullable|string|max:10',
            'pag_cst' => ['nullable', 'regex:/^\d{3}$/'], 'pag_cclasstrib' => ['nullable', 'regex:/^\d{6}$/'],
            'resp_cnpj' => 'nullable|string|max:20', 'resp_contato' => 'nullable|string|max:60',
            'resp_email' => 'nullable|email|max:60', 'resp_fone' => 'nullable|string|max:20',
        ], ['resp_email.email' => 'E-mail do responsável técnico inválido.', 'pag_cst.regex' => 'A situação tributária (CST) tem 3 números.', 'pag_cclasstrib.regex' => 'A classificação tributária (cClassTrib) tem 6 números.', 'required' => 'Informe :attribute.']);
        if ($v->fails()) return response()->json(['message' => $v->errors()->first()], 422);
        $cnpj = NfeAbiService::dig($request->resp_cnpj);
        if ($cnpj !== '' && strlen($cnpj) !== 14) return response()->json(['message' => 'O CNPJ do responsável técnico tem 14 números.'], 422);
        $fone = NfeAbiService::dig($request->resp_fone);
        if ($fone !== '' && (strlen($fone) < 10 || strlen($fone) > 14)) return response()->json(['message' => 'Informe o telefone com DDD.'], 422);
        foreach (['aliq_ibs_uf', 'aliq_ibs_mun', 'aliq_cbs', 'reducao'] as $campo) {
            $n = self::numero($request->input($campo));
            if (trim((string) $request->input($campo)) !== '' && ($n === null || $n < 0 || $n > 100)) {
                return response()->json(['message' => 'As alíquotas e a redução vão de 0 a 100.'], 422);
            }
        }

        $dados = ['serie' => (int) $request->serie, 'proximo_numero' => (int) $request->proximo_numero, 'ambiente' => (int) $request->ambiente];
        foreach (['aliq_ibs_uf', 'aliq_ibs_mun', 'aliq_cbs', 'reducao'] as $campo) {
            $dados[$campo] = self::numero($request->input($campo));
        }
        foreach (['resp_contato', 'resp_email', 'pag_cst', 'pag_cclasstrib'] as $campo) {
            $dados[$campo] = trim((string) $request->input($campo)) ?: null;
        }
        foreach (['resp_cnpj', 'resp_fone'] as $campo) {
            $dados[$campo] = substr(NfeAbiService::dig($request->input($campo)), 0, 14) ?: null;
        }

        $db = $this->nfe->db();
        $atual = $db->table('nfeabi_config')->first();
        if ($atual) $db->table('nfeabi_config')->where('id', $atual->id)->update($dados + ['updated_at' => now()]);
        else $db->table('nfeabi_config')->insert($dados + ['created_at' => now(), 'updated_at' => now()]);

        return response()->json(['message' => 'Configuração salva.']);
    }

    /** Consulta o status do serviço no ambiente gravado na configuração; não emite nem grava nada. */
    public function testarConexao(NfeAbiWebService $sefaz)
    {
        $this->permitir();
        $ambiente = (int) $this->nfe->config()->ambiente;
        $nome = $ambiente === 1 ? 'Produção' : 'Homologação';
        try {
            $r = $sefaz->statusServico($ambiente);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $texto = "$nome: {$r['cStat']} - {$r['xMotivo']}".($r['xObs'] ? " ({$r['xObs']})" : '');

        return response()->json(['message' => $texto], $r['cStat'] === '107' ? 200 : 422);
    }

    public function unidade(int $id, Request $request)
    {
        $this->permitir();
        [$unidade, $registros, $registro] = $this->carregar($id, (int) $request->query('registro'));
        $nota = $registro ? $this->nota($id, (int) $registro->id) : null;
        $parcelas = $nota && $nota->parcelas ? json_decode($nota->parcelas, true) : $this->nfe->parcelasSugeridas($id);
        $conferencia = $this->nfe->montar($unidade, $registro, $parcelas);

        return view('fiscal.nfeabi.unidade', [
            'unidade' => $this->nfe->contrato($unidade), 'registros' => $registros, 'registro' => $registro, 'nota' => $nota, 'parcelas' => $parcelas,
            'faltas' => $conferencia['faltas'], 'avisos' => $conferencia['avisos'], 'valor' => $conferencia['dados']['valor'],
            'empreendimento' => $this->nfe->db()->table('ca')->where('Cod', $unidade->centro_custo)->value('Ca'),
            'instrumentos' => NfeAbiService::INSTRUMENTOS, 'detalhamentos' => NfeAbiService::DETALHAMENTOS,
            'tiposParcela' => NfeAbiService::TIPOS_PARCELA,
        ] + $this->pendencias($unidade, $conferencia['faltas']));
    }

    /**
     * Para cada item que falta, onde preencher: um modal desta tela (ou a configuração).
     * $clientes: venda pelo contrato (compradores do contrato); null = compradores da unidade legada.
     */
    private function pendencias(object $unidade, array $faltas, ?array $clientes = null): array
    {
        $db = $this->nfe->db();
        $modais = [];
        $abrir = function (string $grupo, string $titulo, ?object $linha, string $cod = '') use (&$modais) {
            if (! $linha) return null;
            $id = 'pend-'.$grupo.$cod;
            $campos = [];
            foreach (self::CAMPOS[$grupo] as $nome => [$rotulo, $col, $max]) {
                $campos[$nome] = ['rotulo' => $rotulo, 'col' => $col, 'max' => $max, 'valor' => $linha->{$nome} ?? ''];
            }
            // código IBGE vazio: já vem preenchido pela cidade e UF (tabela nfse_municipios), sem depender da busca do CEP
            if (isset($campos['cod_municipio_ibge']) && trim((string) $campos['cod_municipio_ibge']['valor']) === '') {
                $mun = app(\App\Services\Nfse\MunicipiosIbge::class)->resolver($linha->cidade ?? null, $linha->uf ?? null);
                if ($mun) $campos['cod_municipio_ibge'] += ['valor' => '', 'sugerido' => $mun['codigo']];
            }
            $modais[$id] = compact('id', 'grupo', 'cod', 'titulo', 'campos');

            return $id;
        };
        $compradores = $db->table('cli')->whereIn('Cod', $clientes ?? $db->table('reservas_comprador')->where('id_reserva', $unidade->Id)->pluck('cod_cli'))->get();
        $obra = $db->table('ca')->where('Cod', $unidade->centro_custo)->first();

        $itens = [];
        foreach ($faltas as $texto) {
            $modal = null;
            if (str_starts_with($texto, 'Empresa:')) {
                $modal = $abrir('empresa', 'Dados da empresa', $db->table('empresa')->first());
            } elseif (str_starts_with($texto, 'Empreendimento:')) {
                $modal = $abrir('ca', 'Empreendimento '.($obra->Ca ?? ''), $obra);
            } elseif (str_starts_with($texto, 'Comprador ')) {
                $cli = $compradores->first(fn ($c) => str_starts_with($texto, 'Comprador '.trim($c->Razao).':'));
                $modal = $cli ? $abrir('cli', 'Comprador '.trim($cli->Razao), $cli, (string) $cli->Cod) : ($clientes === null ? 'modalDadosNota' : null);
            } elseif ($clientes === null && (str_starts_with($texto, 'Unidade') || str_starts_with($texto, 'Imóvel:'))) {
                // na venda pelo contrato o imóvel se preenche no próprio formulário
                $modal = 'modalDadosNota';
            }
            $itens[] = ['texto' => $texto, 'modal' => $modal, 'url' => str_starts_with($texto, 'Configuração:') ? route('nfeabi.config') : null];
        }

        return ['itens' => $itens, 'modais' => array_values($modais)];
    }

    /** Grava o que foi preenchido em um dos modais de pendência. */
    public function pendencia(int $id, Request $request)
    {
        $this->permitir();
        [$unidade] = $this->carregar($id, 0);

        return $this->salvarPendencia($request, (int) $unidade->centro_custo, $this->nfe->db()->table('reservas_comprador')->where('id_reserva', $id)->pluck('cod_cli')->all());
    }

    /** Pendência de uma nota de contrato: empreendimento do contrato e só os compradores dele. */
    public function pendenciaContrato(int $id, Request $request)
    {
        $this->permitir();
        abort_unless($this->ctr->disponivel(), 404);
        $c = $this->ctr->carregar($id);

        return $this->salvarPendencia($request, (int) $c['unidade']->centro_custo, $c['clientes']);
    }

    private function salvarPendencia(Request $request, int $ca, array $clientes)
    {
        $grupo = (string) $request->input('grupo');
        abort_unless(isset(self::CAMPOS[$grupo]), 404);
        if ($grupo === 'empresa') FinanceiroEscopo::autorizar('empresa.edit');

        $regras = $rotulos = [];
        foreach (self::CAMPOS[$grupo] as $nome => [$rotulo, , $max]) {
            $regras[$nome] = match ($nome) {
                'indicador_incorporacao' => 'nullable|in:0,1,2',
                'nfeabi_regime' => 'required|in:'.implode(',', array_keys(NfeAbiService::regimes())),
                'cod_municipio_ibge' => 'nullable|digits:7',
                default => 'nullable|string|max:'.$max,
            };
            $rotulos[$nome] = $rotulo;
        }
        $v = Validator::make($request->all(), $regras, [
            'digits' => 'O código IBGE do município tem 7 números.', 'max' => 'O campo ":attribute" passou do tamanho permitido.',
        ], $rotulos);
        if ($v->fails()) return response()->json(['message' => $v->errors()->first()], 422);

        $db = $this->nfe->db();
        $consulta = match ($grupo) {
            'empresa' => $db->table('empresa'),
            'ca', 'regime' => $db->table('ca')->where('Cod', $ca),
            // só os compradores desta unidade (ou deste contrato)
            'cli' => $db->table('cli')->where('Cod', (int) $request->input('cod'))->whereIn('Cod', $clientes ?: [0]),
        };
        $atual = (clone $consulta)->first();
        if (! $atual) return response()->json(['message' => 'Cadastro não encontrado.'], 404);

        $dados = [];
        foreach (array_keys($regras) as $nome) {
            if (! $request->has($nome)) continue;
            $valor = trim((string) $request->input($nome));
            if (strtolower($nome) === 'uf') $valor = strtoupper($valor);
            if ($valor === '' && ($atual->{$nome} ?? null) === null) continue;
            $dados[$nome] = $valor === '' && in_array($nome, ['indicador_incorporacao', 'cod_municipio_ibge'], true) ? null : $valor;
        }
        if ($dados) $consulta->limit(1)->update($dados);

        return response()->json(['message' => 'Dados salvos.']);
    }

    /** Grava o que foi digitado, confere e, sem pendências, gera o rascunho com o XML. */
    public function gerar(int $id, Request $request)
    {
        $this->permitir();
        $v = Validator::make($request->all(), [
            'registro' => 'required|integer',
            'dt_contrato' => 'nullable|date',
            'tp_instrumento' => 'nullable|in:'.implode(',', array_keys(NfeAbiService::INSTRUMENTOS)),
            'det_operacao' => 'nullable|in:'.implode(',', array_keys(NfeAbiService::DETALHAMENTOS)),
            'valor' => 'nullable|string|max:20', 'redutor_ajuste' => 'nullable|string|max:20', 'redutor_social' => 'nullable|string|max:20',
            'parcela' => 'nullable|array|max:99',
            'parcela.*.tipo' => 'nullable|in:'.implode(',', NfeAbiService::TIPOS_PARCELA),
            'parcela.*.quantidade' => 'nullable|integer|min:0|max:999',
            'parcela.*.observacao' => 'nullable|string|max:60',
        ], ['registro.required' => 'Cadastre o imóvel em "Dados da nota" da unidade.']);
        if ($v->fails()) return response()->json(['message' => $v->errors()->first()], 422);

        [$unidade, , $registro] = $this->carregar($id, (int) $request->registro);
        if (! $registro || (int) $registro->id !== (int) $request->registro) return response()->json(['message' => 'Imóvel não encontrado nesta unidade.'], 404);

        $db = $this->nfe->db();
        $db->table('reservas')->where('Id', $id)->update([
            'dt_contrato' => $request->dt_contrato ?: null,
            'tp_instrumento' => $request->tp_instrumento ?: null,
            'det_operacao' => $request->det_operacao ?: null,
            'redutor_ajuste' => self::numero($request->redutor_ajuste),
            'redutor_social' => self::numero($request->redutor_social),
        ]);
        $db->table('reservas_registro')->where('id', $registro->id)->update(['valor' => self::numero($request->valor), 'updated_at' => now()]);
        [$unidade, , $registro] = $this->carregar($id, (int) $registro->id);

        $conferencia = $this->nfe->montar($unidade, $registro, array_values((array) $request->input('parcela', [])));
        if ($conferencia['faltas']) {
            return response()->json(['message' => 'Os dados foram salvos, mas ainda falta: '.implode(' ', $conferencia['faltas'])], 422);
        }

        $erro = $this->gravarRascunho(['id_reserva' => $id, 'id_registro' => (int) $registro->id], $conferencia['dados']);
        if ($erro) return response()->json(['message' => $erro], 422);

        return response()->json(['message' => 'Rascunho do XML gerado.']);
    }

    /** Emissão pelo contrato do Comercial: tudo vem do contrato; aqui só se confere e completa o imóvel. */
    public function contrato(int $id)
    {
        $this->permitir();
        abort_unless($this->ctr->disponivel(), 404, 'A NF-e ABI por contrato ainda não foi instalada nesta base.');
        $c = $this->ctr->carregar($id);
        $nota = $this->notaContrato($id);
        $parcelas = $nota && $nota->parcelas && $nota->situacao !== 'CANCELADA' ? json_decode($nota->parcelas, true) : $this->ctr->parcelas($id);
        $conferencia = $this->nfe->montar($c['unidade'], $c['registro'], $parcelas, $c['clientes']);
        $compradores = $this->nfe->db()->table('cli')->whereIn('Cod', $c['clientes'] ?: [0])->pluck('Razao')->map(fn ($n) => trim($n))->implode(', ');

        return view('fiscal.nfeabi.contrato', [
            'c' => $c['contrato'], 'unidade' => $c['unidade'], 'registro' => $c['registro'], 'nota' => $nota, 'parcelas' => $parcelas,
            'compradores' => $compradores, 'faltas' => $conferencia['faltas'], 'avisos' => array_merge($this->ctr->avisos($c), $conferencia['avisos']),
            'empreendimento' => $this->nfe->db()->table('ca')->where('Cod', $c['unidade']->centro_custo)->value('Ca') ?: ($c['emp']->nome ?? ''),
            'ambiente' => (int) $this->nfe->config()->ambiente, 'pendenciaUrl' => route('nfeabi.contrato.pendencia', ['id' => $id]),
            'instrumentos' => NfeAbiService::INSTRUMENTOS, 'detalhamentos' => NfeAbiService::DETALHAMENTOS, 'tiposParcela' => NfeAbiService::TIPOS_PARCELA,
            'usos' => NfeAbiContrato::USOS, 'tiposImovel' => NfeAbiContrato::TIPOS_IMOVEL,
        ] + $this->pendencias($c['unidade'], $conferencia['faltas'], $c['clientes']));
    }

    /**
     * Grava os dados do imóvel, confere, gera o rascunho e, com "enviar", já transmite à SEFAZ (um clique só).
     * Só contrato ativo (assinado e com os compradores no cadastro de clientes) emite nota.
     */
    public function gerarContrato(int $id, Request $request, NfeAbiWebService $sefaz, NfeAbiAssinador $assinador)
    {
        $this->permitir();
        abort_unless($this->ctr->disponivel(), 404);
        $v = Validator::make($request->all(), [
            'tipo_imovel' => 'required|in:'.implode(',', NfeAbiContrato::TIPOS_IMOVEL),
            'uso_imovel' => 'required|in:'.implode(',', array_keys(NfeAbiContrato::USOS)),
            'matricula' => 'nullable|string|max:40', 'inscricao_imobiliaria' => 'nullable|string|max:60', 'cib' => 'nullable|string|max:20',
            'dt_contrato' => 'required|date',
            'tp_instrumento' => 'required|in:'.implode(',', array_keys(NfeAbiService::INSTRUMENTOS)),
            'det_operacao' => 'required|in:'.implode(',', array_keys(NfeAbiService::DETALHAMENTOS)),
            'redutor_ajuste' => 'nullable|string|max:20', 'redutor_social' => 'nullable|string|max:20',
            'parcela' => 'nullable|array|max:99',
            'parcela.*.tipo' => 'nullable|in:'.implode(',', NfeAbiService::TIPOS_PARCELA),
            'parcela.*.quantidade' => 'nullable|integer|min:0|max:999',
            'parcela.*.observacao' => ['nullable', 'string', 'max:60', 'regex:/^$|^.{6,}$/u'],
        ], [
            'tipo_imovel.required' => 'Escolha o tipo do imóvel.', 'uso_imovel.required' => 'Escolha o uso do imóvel.', 'dt_contrato.required' => 'Informe a data do contrato.',
            'tp_instrumento.required' => 'Escolha o tipo de instrumento.', 'det_operacao.required' => 'Escolha o detalhamento.',
            'parcela.*.observacao.regex' => 'A observação da parcela precisa ter ao menos 6 letras (ou ficar vazia).',
        ]);
        if ($v->fails()) return response()->json(['message' => $v->errors()->first()], 422);

        $db = $this->nfe->db();
        $situacao = $db->table('com_contratos')->where('id', $id)->value('situacao');
        abort_unless($situacao, 404, 'Contrato não encontrado.');
        if ($situacao !== 'ATIVO') return response()->json(['message' => 'Só contrato ativo (com todas as assinaturas) emite a nota.'], 422);
        $atual = $this->notaContrato($id);
        if ($atual && in_array($atual->situacao, ['AUTORIZADA', 'ENVIADA', 'CANCELANDO'], true)) {
            return response()->json(['message' => 'Este contrato já tem nota enviada. Use "Consultar na SEFAZ".'], 422);
        }

        $dados = ['contrato_id' => $id, 'updated_at' => now(), 'usuario_id' => auth()->id(),
            'redutor_ajuste' => self::numero($request->redutor_ajuste), 'redutor_social' => self::numero($request->redutor_social)];
        foreach (['tipo_imovel', 'uso_imovel', 'matricula', 'inscricao_imobiliaria', 'cib', 'dt_contrato', 'tp_instrumento', 'det_operacao'] as $campo) {
            $dados[$campo] = trim((string) $request->input($campo)) ?: null;
        }
        if ($db->table('nfeabi_contratos')->where('contrato_id', $id)->exists()) $db->table('nfeabi_contratos')->where('contrato_id', $id)->update($dados);
        else $db->table('nfeabi_contratos')->insert($dados + ['created_at' => now()]);

        $c = $this->ctr->carregar($id);
        $conferencia = $this->nfe->montar($c['unidade'], $c['registro'], array_values((array) $request->input('parcela', [])), $c['clientes']);
        if ($conferencia['faltas']) {
            return response()->json(['message' => 'Os dados foram salvos, mas ainda falta: '.implode(' ', $conferencia['faltas']), 'recarregar' => true], 422);
        }
        if ($erro = $this->gravarRascunho(['contrato_id' => $id], $conferencia['dados'])) return response()->json(['message' => $erro], 422);
        if (! $request->boolean('enviar')) return response()->json(['message' => 'Rascunho da nota gerado.']);

        $nota = $this->notaContrato($id);

        return $this->enviar((int) $nota->id, $sefaz, $assinador);
    }

    /** A nota do contrato no ambiente atual: a que vale (não cancelada) antes da cancelada. */
    private function notaContrato(int $cid): ?object
    {
        return $this->nfe->db()->table('nfeabi_notas')->where('contrato_id', $cid)->where('ambiente', $this->nfe->config()->ambiente)
            ->orderByRaw("situacao = 'CANCELADA'")->orderByDesc('id')->first();
    }

    /**
     * Grava o rascunho com o XML dos dados atuais. O rascunho mantém o número; um novo consome o próximo.
     * $vinculo: ['id_reserva' =>, 'id_registro' =>] (unidade legada) ou ['contrato_id' =>] (contrato do Comercial).
     */
    private function gravarRascunho(array $vinculo, array $d): ?string
    {
        $db = $this->nfe->db();

        return $db->transaction(function () use ($db, $vinculo, $d) {
            $config = $db->table('nfeabi_config')->lockForUpdate()->first();
            if (! $config) return 'Salve a configuração da NF-e ABI (série e número) antes de gerar a nota.';
            // nota cancelada fica guardada; o imóvel pode receber outra, com número novo
            $nota = $db->table('nfeabi_notas')->where($vinculo)->where('ambiente', $d['ambiente'])
                ->where('situacao', '<>', 'CANCELADA')->first();
            if ($nota && $nota->situacao !== 'RASCUNHO') return 'Este imóvel já tem nota enviada.';

            $serie = $nota ? $nota->serie : (int) $config->serie;
            $numero = $nota ? $nota->numero : (int) $config->proximo_numero;
            if (! $nota) {
                while ($db->table('nfeabi_notas')->where('ambiente', $d['ambiente'])->where('serie', $serie)->where('numero', $numero)->exists()) $numero++;
                $db->table('nfeabi_config')->where('id', $config->id)->update(['proximo_numero' => $numero + 1]);
            }
            $emissao = now();
            $cNF = $nota ? substr($nota->chave, 36, 7) : sprintf('%07d', random_int(0, 9999999));
            $chave = NfeAbiService::chave(substr($d['emitente']['endereco']['mun']['codigo'], 0, 2), $emissao->format('ym'), $d['emitente']['cnpj'], $serie, $numero, $cNF);

            $linha = $vinculo + [
                'serie' => $serie, 'numero' => $numero, 'chave' => $chave,
                'ambiente' => $d['ambiente'], 'valor' => $d['valor'], 'parcelas' => json_encode($d['parcelas'], JSON_UNESCAPED_UNICODE),
                'xml' => $this->nfe->xml($d, $chave, $serie, $numero, $emissao->format('Y-m-d\TH:i:sP')),
                'usuario_id' => auth()->id(), 'updated_at' => now(),
            ];
            if ($nota) $db->table('nfeabi_notas')->where('id', $nota->id)->update($linha);
            else $db->table('nfeabi_notas')->insert($linha + ['created_at' => now()]);

            return null;
        });
    }

    /** Monta o XML de novo com os dados atuais, assina, valida contra o XSD e envia. */
    public function enviar(int $id, NfeAbiWebService $sefaz, NfeAbiAssinador $assinador)
    {
        $this->permitir();
        $db = $this->nfe->db();
        $nota = $db->table('nfeabi_notas')->where('id', $id)->first();
        abort_unless($nota, 404);
        if ($nota->situacao !== 'RASCUNHO') return response()->json(['message' => 'Esta nota já foi enviada. Use "Consultar na SEFAZ".'], 422);

        // o XML é refeito na hora: cadastro corrigido (ou ajuste no sistema) depois do rascunho já vai no envio
        $conferido = $this->conferirNota($nota);
        if (! $conferido) return response()->json(['message' => 'O imóvel deste rascunho não existe mais na unidade. Exclua o rascunho e gere de novo.'], 422);
        [$conferencia, $vinculo] = $conferido;
        if ($conferencia['faltas']) return response()->json(['message' => 'Ainda falta: '.implode(' ', $conferencia['faltas'])], 422);
        if ($conferencia['dados']['ambiente'] !== (int) $nota->ambiente) return response()->json(['message' => 'O ambiente mudou na configuração. Abra a nota e gere o XML de novo.'], 422);
        if ($erro = $this->gravarRascunho($vinculo, $conferencia['dados'])) return response()->json(['message' => $erro], 422);
        $nota = $db->table('nfeabi_notas')->where('id', $id)->first();

        try {
            $assinado = $assinador->assinar($nota->xml, $sefaz->certificado());
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if ($erros = $assinador->validar($assinado)) {
            return response()->json(['message' => 'O XML não passou na validação oficial: '.implode(' | ', array_slice($erros, 0, 3))], 422);
        }

        // marca antes de enviar: dois cliques não enviam duas vezes, e uma falha no meio fica para consultar
        $marcou = $db->table('nfeabi_notas')->where('id', $id)->where('situacao', 'RASCUNHO')
            ->update(['situacao' => 'ENVIADA', 'xml' => $assinado, 'updated_at' => now()]);
        if (! $marcou) return response()->json(['message' => 'Esta nota já está sendo enviada.'], 422);

        try {
            $r = $sefaz->autorizar((int) $nota->ambiente, $assinado);
        } catch (NfeAbiForaDoAr $e) {
            // a SEFAZ recusou antes de processar: certo que não chegou, volta a rascunho com o mesmo número
            $db->table('nfeabi_notas')->where('id', $id)->update(['situacao' => 'RASCUNHO', 'xml' => $nota->xml, 'updated_at' => now()]);

            return response()->json(['titulo' => 'SEFAZ fora do ar', 'message' => $e->getMessage().' A nota continua em rascunho, com o mesmo número: tente emitir de novo mais tarde.', 'recarregar' => true], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage().' Use "Consultar na SEFAZ" para saber se a nota chegou.', 'parar' => true], 422);
        }
        if ($r['autorizada']) {
            $this->autorizada($id, $assinado, $r);
            return response()->json(['message' => "Autorizada: {$r['cStat']} - {$r['xMotivo']}. Protocolo {$r['protocolo']}."]);
        }
        $db->table('nfeabi_notas')->where('id', $id)->update(['situacao' => 'RASCUNHO', 'xml' => $nota->xml, 'updated_at' => now()]);

        return response()->json(['message' => "A SEFAZ rejeitou: {$r['cStat']} - {$r['xMotivo']}"], 422);
    }

    /** Cancela na SEFAZ uma nota autorizada (evento 110111). */
    public function cancelar(int $id, Request $request, NfeAbiWebService $sefaz, NfeAbiAssinador $assinador)
    {
        $this->permitir();
        // o XSD não aceita quebra de linha nem espaços nas pontas
        $just = trim(preg_replace('/\s+/u', ' ', (string) $request->input('justificativa')));
        if (mb_strlen($just) < 15 || mb_strlen($just) > 255) return response()->json(['message' => 'A justificativa precisa ter de 15 a 255 caracteres.'], 422);
        $db = $this->nfe->db();
        $nota = $db->table('nfeabi_notas')->where('id', $id)->first();
        abort_unless($nota, 404);
        if ($nota->situacao !== 'AUTORIZADA') return response()->json(['message' => 'Só uma nota autorizada pode ser cancelada.'], 422);

        try {
            $xml = NfeAbiService::xmlCancelamento($nota->chave, (int) $nota->ambiente, $nota->protocolo, $just, now()->format('Y-m-d\TH:i:sP'));
            $assinado = $assinador->assinar($xml, $sefaz->certificado(), 'infEvento');
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if ($erros = $this->validarEvento($assinador, $assinado, 'evCancNFeABI', 'evCancNFeABI_v1.00.xsd')) {
            return response()->json(['message' => 'O evento não passou na validação oficial: '.implode(' | ', array_slice($erros, 0, 3))], 422);
        }

        // dois cliques não enviam dois cancelamentos
        $marcou = $db->table('nfeabi_notas')->where('id', $id)->where('situacao', 'AUTORIZADA')->update(['situacao' => 'CANCELANDO', 'updated_at' => now()]);
        if (! $marcou) return response()->json(['message' => 'O cancelamento desta nota já está sendo enviado.'], 422);
        $voltar = fn () => $db->table('nfeabi_notas')->where('id', $id)->update(['situacao' => 'AUTORIZADA', 'updated_at' => now()]);

        try {
            $r = $sefaz->registrarEvento((int) $nota->ambiente, $assinado);
        } catch (NfeAbiForaDoAr $e) {
            $voltar();
            return response()->json(['titulo' => 'SEFAZ fora do ar', 'message' => $e->getMessage().' A nota continua autorizada: tente cancelar de novo mais tarde.'], 422);
        } catch (\RuntimeException $e) {
            $voltar();
            return response()->json(['message' => $e->getMessage().' Use "Consultar na SEFAZ" para saber se o cancelamento chegou.'], 422);
        }
        if (! $r['registrado']) {
            $voltar();
            return response()->json(['message' => "A SEFAZ rejeitou o cancelamento: {$r['cStat']} - {$r['xMotivo']}"], 422);
        }

        $proc = '<?xml version="1.0" encoding="UTF-8"?><procEventoNFeABI xmlns="http://www.portalfiscal.inf.br/nfeabi" versao="1.00">'
            .$assinado.$r['retorno'].'</procEventoNFeABI>';
        $db->table('nfeabi_eventos')->insert(['id_nota' => $id, 'tipo' => '110111', 'justificativa' => $just, 'protocolo' => $r['protocolo'],
            'cstat' => $r['cStat'], 'xml' => $proc, 'usuario_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        $db->table('nfeabi_notas')->where('id', $id)->update(['situacao' => 'CANCELADA', 'updated_at' => now()]);

        return response()->json(['message' => "Nota cancelada: {$r['cStat']} - {$r['xMotivo']}. Protocolo {$r['protocolo']}."]);
    }

    /** Títulos recebidos da unidade, ou dos recebíveis do contrato (crédito baixado). Caixa não entra. */
    private function titulosRecebidos(object $nota)
    {
        $db = $this->nfe->db();
        $q = ! empty($nota->contrato_id)
            ? $db->table('fluxo')->whereIn('fluxo.N', $db->table('com_recebiveis')->where('contrato_id', $nota->contrato_id)->whereNotNull('fluxo_n')->select('fluxo_n'))
            : $db->table('fluxo')->where('fluxo.id_reserva', $nota->id_reserva);

        return $this->somenteRecebidos($q)->orderBy('DataPagto')->orderBy('N')->get(['N', 'Dpl', 'Obs', 'Valor', 'ValorPagto', 'DataVenc', 'DataPagto', 'Lanc']);
    }

    private function somenteRecebidos($consulta)
    {
        return $consulta->where('fluxo.Tipo', 'CRÉDITO')
            ->whereNotNull('fluxo.ValorPagto')->where('fluxo.ValorPagto', '>', 0)->whereNotNull('fluxo.DataPagto')
            ->where(fn ($w) => $w->whereNull('fluxo.Lanc')->orWhere('fluxo.Lanc', '<>', 'CAIXA'));
    }

    /** Eventos de pagamento já feitos para os títulos da unidade, em qualquer nota dela. */
    private function eventosPagamento(object $nota)
    {
        $db = $this->nfe->db();
        // nota cancelada leva junto os eventos dela: a nota nova informa de novo
        $mesma = ! empty($nota->contrato_id) ? ['contrato_id' => $nota->contrato_id] : ['id_reserva' => $nota->id_reserva];
        $notas = $db->table('nfeabi_notas')->where($mesma)->where('situacao', '<>', 'CANCELADA')->pluck('id')->push($nota->id);

        return $db->table('nfeabi_eventos')->whereIn('id_nota', $notas)->where('tipo', '112310')->orderBy('id')->get()->keyBy('id_fluxo');
    }

    /** Cadastro dos regimes do IBS/CBS usados nos pagamentos. */
    public function regimes(Request $request)
    {
        $this->permitir();
        // lista curta (código => nome) dos ativos, para atualizar o campo do Centro de Atividade
        if ($request->boolean('json')) return response()->json(collect(NfeAbiService::regimes())->map(fn ($r) => $r['nome']));
        $db = $this->nfe->db();
        $regimes = $db->table('nfeabi_regimes')->orderByDesc('ativo')->orderBy('nome')->get();
        $uso = $db->table('ca')->whereNotNull('nfeabi_regime')->selectRaw('nfeabi_regime, count(*) as qtd')->groupBy('nfeabi_regime')->pluck('qtd', 'nfeabi_regime');
        $dados = ['regimes' => $regimes, 'uso' => $uso];

        return $request->ajax() ? view('fiscal.nfeabi._regimesLista', $dados) : view('fiscal.nfeabi.regimes', $dados);
    }

    public function salvarRegimeCadastro(Request $request)
    {
        $this->permitir();
        $v = Validator::make($request->all(), [
            'id' => 'nullable|integer', 'nome' => 'required|string|max:80', 'cst' => ['required', 'regex:/^\d{3}$/'], 'cclasstrib' => ['required', 'regex:/^\d{6}$/'],
            'calculo' => 'required|in:reducao,fixa', 'percentual' => 'required|string|max:12',
        ], ['nome.required' => 'Informe o nome.', 'cst.regex' => 'O CST tem 3 números.', 'cst.required' => 'Informe o CST.',
            'cclasstrib.regex' => 'O cClassTrib tem 6 números.', 'cclasstrib.required' => 'Informe o cClassTrib.', 'percentual.required' => 'Informe o percentual.']);
        if ($v->fails()) return response()->json(['message' => $v->errors()->first()], 422);
        $pct = self::numero($request->percentual);
        if ($pct === null || $pct < 0 || $pct > 100) return response()->json(['message' => 'O percentual vai de 0 a 100.'], 422);
        // o cClassTrib começa pelo CST (tabela cClassTrib)
        if (substr($request->cclasstrib, 0, 3) !== $request->cst) return response()->json(['message' => 'O cClassTrib começa com os 3 números do CST.'], 422);

        $db = $this->nfe->db();
        $dados = ['nome' => trim($request->nome), 'cst' => $request->cst, 'cclasstrib' => $request->cclasstrib, 'calculo' => $request->calculo,
            'percentual' => $pct, 'redutores' => $request->boolean('redutores'), 'ativo' => $request->boolean('ativo'), 'updated_at' => now()];
        if ($request->id) {
            abort_unless($db->table('nfeabi_regimes')->where('id', $request->id)->exists(), 404);
            $db->table('nfeabi_regimes')->where('id', $request->id)->update($dados);
        } else {
            // código interno (gravado no empreendimento): tirado do nome, sem repetir
            $base = substr(\Illuminate\Support\Str::slug($dados['nome'], '_'), 0, 9) ?: 'regime';
            $codigo = $base;
            for ($i = 2; $db->table('nfeabi_regimes')->where('codigo', $codigo)->exists(); $i++) $codigo = $base.'_'.$i;
            $db->table('nfeabi_regimes')->insert($dados + ['codigo' => $codigo, 'created_at' => now()]);
        }

        return response()->json(['message' => 'Regime salvo.', 'id' => (int) ($request->id ?: $db->table('nfeabi_regimes')->where('codigo', $codigo ?? '')->value('id')), 'codigo' => $codigo ?? $db->table('nfeabi_regimes')->where('id', $request->id)->value('codigo'), 'nome' => $dados['nome']]);
    }

    /** Todos os eventos registrados de uma nota, com o que a SEFAZ devolveu no XML. */
    private function eventosRegistrados(int $id)
    {
        $db = $this->nfe->db();
        $dpl = $db->table('fluxo')->whereIn('N', $db->table('nfeabi_eventos')->where('id_nota', $id)->pluck('id_fluxo')->filter())->get(['N', 'Dpl', 'Obs'])->keyBy('N');

        return $db->table('nfeabi_eventos')->where('id_nota', $id)->where('cstat', '<>', 'ENV')->orderBy('tipo')->orderBy('sequencia')->get()
            ->map(fn ($e) => (object) (NfeAbiDanfe::evento($e->xml) + ['id' => $e->id, 'tipo' => $e->tipo, 'valor' => $e->valor,
                'justificativa' => $e->justificativa, 'obs' => trim((string) ($dpl->get($e->id_fluxo)->Obs ?? '')),
                'parcela' => $e->id_fluxo ? (($dpl->get($e->id_fluxo)->Dpl ?? '') ?: $e->id_fluxo) : null]))
            // pagamentos em ordem de data; o cancelamento (sem data de pagamento) fica no fim
            ->sortBy(fn ($e) => self::ordemCronologica($e->tipo === '112310' ? $e->dataPag : null, $e->sequencia))->values();
    }

    /** Chave de ordenação de um evento: data do pagamento (dd/mm/aaaa) e, no mesmo dia, a sequência. */
    private static function ordemCronologica(?string $data, $sequencia): string
    {
        $dia = preg_match('#^(\d\d)/(\d\d)/(\d{4})#', (string) $data, $m) ? $m[3].$m[2].$m[1] : '99999999';

        return $dia.str_pad((string) (int) $sequencia, 4, '0', STR_PAD_LEFT);
    }

    /** Envios vinculados à nota (trecho do modal da lista de notas). */
    public function envios(int $id)
    {
        $this->permitir();
        $nota = $this->notasComUnidade()->where('n.id', $id)
            ->first(array_merge(['n.id', 'n.serie', 'n.numero', 'n.chave', 'n.protocolo', 'n.situacao', 'n.updated_at'], $this->colunasUnidade()));
        abort_unless($nota, 404);

        return view('fiscal.nfeabi._envios', ['nota' => $nota, 'registrados' => $this->eventosRegistrados($id)]);
    }

    /** Aba "Recebimentos" (trecho da tela). */
    public function recebimentos(int $id)
    {
        $this->permitir();
        $db = $this->nfe->db();
        $nota = $db->table('nfeabi_notas')->where('id', $id)->first();
        abort_unless($nota, 404);
        $unidade = $this->unidadeDaNota($nota);
        $eventos = $this->eventosPagamento($nota);
        $titulos = $this->titulosRecebidos($nota)->map(function ($t) use ($nota, $unidade, $eventos) {
            $t->evento = $eventos->get($t->N);
            $t->calculo = $this->nfe->pagamento($nota, $t, $unidade);
            return $t;
        });

        $registrados = $this->eventosRegistrados($id);

        return view('fiscal.nfeabi._recebimentos', ['nota' => $nota, 'titulos' => $titulos, 'unidade' => $unidade, 'registrados' => $registrados]);
    }

    /**
     * Todos os recebimentos ainda não informados, de todas as notas autorizadas (trecho da tela inicial).
     * Unidade com mais de uma nota: o pagamento vai para a primeira nota autorizada dela.
     */
    public function pendentesPagamento(Request $request)
    {
        $this->permitir();
        $db = $this->nfe->db();
        $mes = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? $request->query('mes') : null;
        $notas = $this->notasComUnidade()->where('n.situacao', 'AUTORIZADA')->where('n.ambiente', $this->nfe->config()->ambiente)->orderBy('n.id')
            ->get(array_merge(['n.*'], $this->colunasUnidade()))
            ->unique(fn ($n) => $n->contrato_id ? 'c'.$n->contrato_id : 'r'.$n->id_reserva);
        $linhas = collect();
        $informados = collect();
        foreach ($notas as $nota) {
            $unidade = $this->unidadeDaNota($nota);
            $eventos = $this->eventosPagamento($nota);
            foreach ($this->titulosRecebidos($nota) as $t) {
                $e = $eventos->get($t->N);
                if ($mes && substr((string) $t->DataPagto, 0, 7) !== $mes) continue;
                // já informado: vai para "Já informados", com o protocolo e o imposto que foi no evento
                if ($e && $e->cstat !== 'ENV') {
                    $t->nota = $nota;
                    $t->evento = $e;
                    preg_match_all('#<v(?:IBSUF|IBSMun|CBS)>([\d.]+)</#', (string) $e->xml, $v);
                    $t->imposto = array_sum(array_map('floatval', $v[1]));
                    $informados->push($t);
                    continue;
                }
                $t->nota = $nota;
                $t->pendente = (bool) $e;
                $t->calculo = $this->nfe->pagamento($nota, $t, $unidade);
                $linhas->push($t);
            }
        }

        // recebido de unidade vendida que ainda não tem nota autorizada: só aparece, não há o que informar
        $semNota = $this->somenteRecebidos($db->table('fluxo')->join('reservas', 'reservas.Id', '=', 'fluxo.id_reserva')
            ->join('ca', 'ca.Cod', '=', 'reservas.centro_custo')
            ->where('reservas.Status', 'Vendido')->whereNotIn('reservas.Id', $notas->pluck('id_reserva')->values()->all()))
            ->when($mes, fn ($q) => $q->where('fluxo.DataPagto', 'like', $mes.'%'))
            ->orderBy('fluxo.DataPagto')->orderBy('fluxo.N')
            ->get(['fluxo.N', 'fluxo.Dpl', 'fluxo.Obs', 'fluxo.ValorPagto', 'fluxo.DataPagto', 'reservas.Id as id_reserva', 'reservas.no_apto', 'ca.Ca as empreendimento', DB::raw('NULL as contrato_id')]);
        // o mesmo para os contratos ativos do Comercial ainda sem nota autorizada
        if ($this->ctr->disponivel()) {
            $semNota = $semNota->concat($this->somenteRecebidos($db->table('fluxo')->join('com_recebiveis as rc', 'rc.fluxo_n', '=', 'fluxo.N')
                ->join('com_contratos as ct', 'ct.id', '=', 'rc.contrato_id')->join('emp_unidades as eu', 'eu.id', '=', 'ct.unidade_id')
                ->join('emp_empreendimentos as ee', 'ee.id', '=', 'ct.emp_id')
                ->where('ct.situacao', 'ATIVO')->whereNotIn('ct.id', $notas->pluck('contrato_id')->filter()->values()->all() ?: [0]))
                ->when($mes, fn ($q) => $q->where('fluxo.DataPagto', 'like', $mes.'%'))
                ->orderBy('fluxo.DataPagto')->orderBy('fluxo.N')
                ->get(['fluxo.N', 'fluxo.Dpl', 'fluxo.Obs', 'fluxo.ValorPagto', 'fluxo.DataPagto', DB::raw('NULL as id_reserva'), 'eu.numero as no_apto', 'ee.nome as empreendimento', 'ct.id as contrato_id']))
                ->sortBy('DataPagto')->values();
        }

        return view('fiscal.nfeabi._pendentesPagamento', ['linhas' => $linhas->sortBy('DataPagto')->values(), 'semNota' => $semNota, 'mes' => $mes,
            'informados' => $informados->sortByDesc('DataPagto')->values()]);
    }

    /** Envia à SEFAZ o pagamento de um título (evento 112310). */
    public function informarPagamento(int $id, int $titulo, NfeAbiWebService $sefaz, NfeAbiAssinador $assinador)
    {
        $this->permitir();
        $db = $this->nfe->db();
        $nota = $db->table('nfeabi_notas')->where('id', $id)->first();
        abort_unless($nota, 404);
        if ($nota->situacao !== 'AUTORIZADA') return response()->json(['message' => 'Só a nota autorizada recebe os pagamentos.'], 422);
        $t = $this->titulosRecebidos($nota)->firstWhere('N', $titulo);
        if (! $t) return response()->json(['message' => 'Título não encontrado entre os recebimentos desta unidade (caixa não entra).'], 404);
        $ja = $this->eventosPagamento($nota)->get($titulo);
        if ($ja && $ja->cstat !== 'ENV') return response()->json(['message' => 'Este recebimento já foi informado à SEFAZ.'], 422);

        $p = $this->nfe->pagamento($nota, $t, $this->unidadeDaNota($nota));
        if ($p['faltas']) return response()->json(['message' => 'Ainda falta: '.implode(' ', $p['faltas'])], 422);
        // envio que ficou sem resposta usa a mesma sequência: se chegou, a SEFAZ acusa duplicidade
        $seq = $ja ? (int) $ja->sequencia
            : (int) $db->table('nfeabi_eventos')->where('id_nota', $id)->where('tipo', '112310')->max('sequencia') + 1;
        if ($seq > 999) return response()->json(['message' => 'Limite de 999 eventos de pagamento por nota.'], 422);

        try {
            $xml = NfeAbiService::xmlPagamento($nota->chave, (int) $nota->ambiente, $seq, now()->format('Y-m-d\TH:i:sP'), $p);
            $assinado = $assinador->assinar($xml, $sefaz->certificado(), 'infEvento');
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if ($erros = $this->validarEvento($assinador, $assinado, 'evPagParcelaNFeABI', 'evPagParcelaNFeABI_v1.00.xsd')) {
            return response()->json(['message' => 'O evento não passou na validação oficial: '.implode(' | ', array_slice($erros, 0, 3))], 422);
        }

        // reserva a sequência antes de enviar: dois cliques não mandam o mesmo título duas vezes
        if ($ja) {
            $idEvento = $ja->id;
            $db->table('nfeabi_eventos')->where('id', $idEvento)->update(['xml' => $assinado, 'valor' => $p['total'], 'updated_at' => now()]);
        } else {
            try {
                $idEvento = $db->table('nfeabi_eventos')->insertGetId(['id_nota' => $id, 'tipo' => '112310', 'id_fluxo' => $titulo, 'sequencia' => $seq,
                    'valor' => $p['total'], 'cstat' => 'ENV', 'xml' => $assinado, 'usuario_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Illuminate\Database\QueryException $e) {
                return response()->json(['message' => 'Este recebimento já está sendo enviado.'], 422);
            }
        }

        try {
            $r = $sefaz->registrarEvento((int) $nota->ambiente, $assinado);
        } catch (NfeAbiForaDoAr $e) {
            // não chegou: o envio novo some (a sequência fica livre); o que já estava pendente continua pendente
            if (! $ja) $db->table('nfeabi_eventos')->where('id', $idEvento)->delete();

            return response()->json(['titulo' => 'SEFAZ fora do ar', 'message' => $e->getMessage().' Informe este recebimento de novo mais tarde.'], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage().' Clique em "Informar" de novo: se já tiver chegado, a SEFAZ acusa duplicidade e o sistema marca como informado.'], 422);
        }
        if (! $r['registrado'] && $r['cStat'] !== '573') {
            $db->table('nfeabi_eventos')->where('id', $idEvento)->delete();
            return response()->json(['message' => "A SEFAZ rejeitou: {$r['cStat']} - {$r['xMotivo']}"], 422);
        }
        $proc = $r['retorno']
            ? '<?xml version="1.0" encoding="UTF-8"?><procEventoNFeABI xmlns="http://www.portalfiscal.inf.br/nfeabi" versao="1.00">'.$assinado.$r['retorno'].'</procEventoNFeABI>'
            : $assinado;
        $db->table('nfeabi_eventos')->where('id', $idEvento)->update(['cstat' => $r['cStat'], 'protocolo' => $r['protocolo'], 'xml' => $proc, 'updated_at' => now()]);

        return response()->json(['message' => $r['cStat'] === '573'
            ? 'Este recebimento já estava registrado na SEFAZ (duplicidade). Marcado como informado.'
            : "Pagamento informado: {$r['cStat']} - {$r['xMotivo']}. Protocolo {$r['protocolo']}."]);
    }

    /** Comprovante em PDF de um recebimento informado (evento 112310). */
    public function eventoPdf(int $evento, NfeAbiDanfe $danfe)
    {
        $this->permitir();
        $e = $this->nfe->db()->table('nfeabi_eventos')->where('id', $evento)->where('tipo', '112310')->where('cstat', '<>', 'ENV')->first();
        abort_unless($e, 404);

        return $this->pdfRecebimentos((int) $e->id_nota, collect([$e]), $danfe);
    }

    /** Extrato em PDF de todos os recebimentos informados de uma nota. */
    public function recebimentosPdf(int $id, NfeAbiDanfe $danfe)
    {
        $this->permitir();
        // "ids" = só os envios que estão filtrados na janela
        $ids = array_filter(array_map('intval', explode(',', (string) request()->query('ids'))));
        $eventos = $this->nfe->db()->table('nfeabi_eventos')->where('id_nota', $id)->where('tipo', '112310')->where('cstat', '<>', 'ENV')
            ->when($ids, fn ($q) => $q->whereIn('id', $ids))->get();
        abort_if($eventos->isEmpty(), 404, 'Nenhum recebimento informado nesta nota.');

        return $this->pdfRecebimentos($id, $eventos, $danfe);
    }

    private function pdfRecebimentos(int $idNota, $eventos, NfeAbiDanfe $danfe)
    {
        $db = $this->nfe->db();
        $nota = $this->notasComUnidade()->where('n.id', $idNota)->first(array_merge(['n.*'], $this->colunasUnidade()));
        abort_unless($nota, 404);
        $titulos = $db->table('fluxo')->whereIn('N', $eventos->pluck('id_fluxo')->filter())->get(['N', 'Dpl', 'Obs'])->keyBy('N');
        $itens = $eventos->map(function ($e) use ($titulos) {
            $t = $titulos->get($e->id_fluxo);
            return NfeAbiDanfe::evento($e->xml) + ['parcela' => $t ? ($t->Dpl ?: $t->N) : $e->id_fluxo, 'obs' => trim((string) ($t->Obs ?? ''))];
        })->sortBy(fn ($i) => self::ordemCronologica($i['dataPag'], $i['sequencia']))->values();
        $d = $danfe->dados($nota->xml);

        $pdf = new \Mpdf\Mpdf([
            'format' => 'A4', 'margin_left' => 7, 'margin_right' => 7, 'margin_top' => 7, 'margin_bottom' => 12,
            'margin_header' => 0, 'margin_footer' => 5, 'tempDir' => storage_path('app/mpdf'),
        ]);
        $titulo = $itens->count() === 1 ? 'Comprovante de pagamento de parcela' : 'Extrato de pagamentos informados';
        $pdf->SetTitle($titulo.' '.$nota->chave);
        $pdf->SetHTMLFooter('<table width="100%" style="font-size:7pt;color:#555"><tr><td>Documento interno da Werk, montado a partir dos eventos registrados na SEFAZ. Não substitui a consulta do documento fiscal.</td><td align="right">Página {PAGENO} de {nbpg}</td></tr></table>');
        if ((int) $nota->ambiente === 2) {
            $pdf->SetWatermarkText('SEM VALOR FISCAL', 0.09);
            $pdf->showWatermarkText = true;
        }
        $pdf->WriteHTML(view('fiscal.nfeabi.comprovanteRecebimentos', ['d' => $d, 'nota' => $nota, 'itens' => $itens, 'titulo' => $titulo])->render());
        $arquivo = ($itens->count() === 1 ? 'Pagamento-'.$itens[0]['sequencia'] : 'Pagamentos').'-NFeABI-'.$nota->chave.'.pdf';

        return response($pdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$arquivo.'"']);
    }

    /** XML de um evento guardado (comprovante). */
    public function xmlEvento(int $evento)
    {
        $this->permitir();
        $e = $this->nfe->db()->table('nfeabi_eventos as e')->join('nfeabi_notas as n', 'n.id', '=', 'e.id_nota')
            ->where('e.id', $evento)->first(['e.xml', 'e.tipo', 'e.sequencia', 'n.chave']);
        abort_unless($e, 404);

        return response($e->xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Evento'.$e->tipo.'-'.$e->chave.'-'.($e->sequencia ?: 1).'.xml"',
        ]);
    }

    /** Validação em duas etapas exigida pelo leiaute: envelope do evento e, à parte, o detalhe pelo XSD dele. */
    private function validarEvento(NfeAbiAssinador $assinador, string $assinado, string $tag, string $xsd): array
    {
        if ($erros = $assinador->validar($assinado, 'eventoNFeABI_v1.00.xsd')) return $erros;
        $d = new \DOMDocument();
        $d->loadXML($assinado);
        $no = $d->getElementsByTagNameNS('http://www.portalfiscal.inf.br/nfeabi', $tag)->item(0);
        if (! $no) return ["Evento sem $tag."];
        $so = new \DOMDocument('1.0', 'UTF-8');
        $so->appendChild($so->importNode($no, true));

        return $assinador->validar($so->saveXML(), $xsd);
    }

    public function consultar(int $id, NfeAbiWebService $sefaz)
    {
        $this->permitir();
        $db = $this->nfe->db();
        $nota = $db->table('nfeabi_notas')->where('id', $id)->first();
        abort_unless($nota, 404);
        try {
            $r = $sefaz->consultar((int) $nota->ambiente, $nota->chave);
        } catch (NfeAbiForaDoAr $e) {
            return response()->json(['titulo' => 'SEFAZ fora do ar', 'message' => $e->getMessage().' Consulte de novo mais tarde.'], 422);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        if ($r['autorizada'] && $nota->situacao === 'ENVIADA') $this->autorizada($id, $nota->xml, $r);
        // cancelamento que ficou sem resposta: a situação passa a ser a da SEFAZ
        if ($r['cancelada'] || ($r['autorizada'] && $nota->situacao === 'CANCELANDO')) {
            $db->table('nfeabi_notas')->where('id', $id)->update(['situacao' => $r['cancelada'] ? 'CANCELADA' : 'AUTORIZADA', 'updated_at' => now()]);
        }
        // 217 = a nota não consta na SEFAZ: o envio não chegou, volta a ser rascunho
        if ($r['cStat'] === '217' && $nota->situacao === 'ENVIADA') {
            $db->table('nfeabi_notas')->where('id', $id)->update(['situacao' => 'RASCUNHO', 'updated_at' => now()]);
        }

        return response()->json(['message' => "{$r['cStat']} - {$r['xMotivo']}".($r['protocolo'] ? ". Protocolo {$r['protocolo']}." : '')]);
    }

    /** Guarda o protocolo e o documento processado (nota + protocolo). */
    private function autorizada(int $id, string $assinado, array $r): void
    {
        $proc = '<?xml version="1.0" encoding="UTF-8"?><nfeabiProc xmlns="http://www.portalfiscal.inf.br/nfeabi" versao="1.00">'
            .preg_replace('/^<\?xml[^>]*>\s*/', '', $assinado).$r['protNFeABI'].'</nfeabiProc>';
        $this->nfe->db()->table('nfeabi_notas')->where('id', $id)
            ->update(['situacao' => 'AUTORIZADA', 'protocolo' => $r['protocolo'], 'xml' => $proc, 'updated_at' => now()]);
    }

    public function danfe(int $id, NfeAbiDanfe $danfe)
    {
        $this->permitir();
        $nota = $this->nfe->db()->table('nfeabi_notas')->where('id', $id)->first();
        abort_unless($nota, 404);
        abort_unless($nota->situacao === 'AUTORIZADA', 422, 'O DANFE-ABI só existe para nota autorizada.');
        $d = $danfe->dados($nota->xml);


        $pdf = new \Mpdf\Mpdf([
            'format' => 'A4', 'margin_left' => 7, 'margin_right' => 7, 'margin_top' => 7, 'margin_bottom' => 7,
            'margin_header' => 0, 'margin_footer' => 0, 'tempDir' => storage_path('app/mpdf'),
        ]);
        $pdf->SetTitle('DANFE-ABI '.$d['chave']);
        if ($d['ambiente'] === 2) {
            $pdf->SetWatermarkText('SEM VALOR FISCAL', 0.09);
            $pdf->showWatermarkText = true;
        }
        $pdf->WriteHTML(view('fiscal.nfeabi.danfe', ['d' => $d])->render());

        return response($pdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="DANFE-ABI-'.$d['chave'].'.pdf"',
        ]);
    }

    public function xml(int $id)
    {
        $this->permitir();
        $nota = $this->nfe->db()->table('nfeabi_notas')->where('id', $id)->first(['chave', 'xml']);
        abort_unless($nota, 404);

        return response($nota->xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="NFeABI'.$nota->chave.'.xml"',
        ]);
    }

    public function excluir(int $id)
    {
        $this->permitir();
        $apagadas = $this->nfe->db()->table('nfeabi_notas')->where('id', $id)->where('situacao', 'RASCUNHO')->delete();
        if (! $apagadas) return response()->json(['message' => 'Só é possível excluir rascunho.'], 422);

        return response()->json(['message' => 'Rascunho excluído.']);
    }

    private function carregar(int $idUnidade, int $idRegistro): array
    {
        $db = $this->nfe->db();
        $unidade = $db->table('reservas')->where('Id', $idUnidade)->first();
        abort_unless($unidade, 404);
        $registros = $db->table('reservas_registro')->where('id_reserva', $idUnidade)->orderBy('id')->get();

        return [$unidade, $registros, $registros->firstWhere('id', $idRegistro) ?: $registros->first()];
    }

    private function nota(int $idUnidade, int $idRegistro): ?object
    {
        return $this->nfe->db()->table('nfeabi_notas')->where('id_reserva', $idUnidade)->where('id_registro', $idRegistro)
            ->where('ambiente', $this->nfe->config()->ambiente)->orderByRaw("situacao = 'CANCELADA'")->orderByDesc('id')->first();
    }

    /** "1.234,56" ou "1234.56" => float; vazio => null. */
    private static function numero($texto): ?float
    {
        $texto = trim((string) $texto);
        if (strpos($texto, ',') !== false) $texto = str_replace(['.', ','], ['', '.'], $texto);

        return is_numeric($texto) ? (float) $texto : null;
    }
}
