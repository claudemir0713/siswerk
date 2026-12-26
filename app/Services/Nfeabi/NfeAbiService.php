<?php

namespace App\Services\Nfeabi;

use App\Services\Financeiro\VinculoMoedaUnidade;
use App\Services\Nfse\MunicipiosIbge;
use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;

/**
 * NF-e ABI (modelo 77), alienação por incorporação (indIncorpLote=1): conferência dos cadastros, chave e XML.
 * Leiaute e regras do MOC on-line (NT 2026.001); ver NFE-ABI.md. O XML sai SEM assinatura e SEM QR-Code:
 * é assinado e validado contra o XSD só no envio (NfeAbiAssinador).
 */
class NfeAbiService
{
    public const INSTRUMENTOS = [
        '01' => 'Contrato ou instrumento particular',
        '02' => 'Instrumento particular junto a banco ou instituição financeira',
        '03' => 'Escritura pública',
    ];

    public const DETALHAMENTOS = ['01' => 'Promessa / compromisso de compra e venda', '02' => 'Compra e venda definitiva'];

    public const TIPOS_PARCELA = [
        'Sinal', 'Entrada', 'Mensal', 'Bimestral', 'Trimestral', 'Quadrimestral', 'Semestral', 'Anual',
        'Isolada', 'Chaves/entrega', 'Saldo residual', 'Associativo',
    ];

    private const HOMOLOGACAO = 'NF-E ABI EMITIDA EM AMBIENTE DE HOMOLOGACAO - SEM VALOR FISCAL';

    public function __construct(private MunicipiosIbge $municipios)
    {
    }

    public function db()
    {
        return DB::connection(BaseEmpresa::nome());
    }

    public function config(): object
    {
        return $this->db()->table('nfeabi_config')->first() ?: (object) [
            'id' => null, 'serie' => 1, 'proximo_numero' => 1, 'ambiente' => 2, 'aliq_ibs_uf' => null, 'aliq_ibs_mun' => null,
            'aliq_cbs' => null, 'reducao' => null, 'pag_cst' => null, 'pag_cclasstrib' => null, 'resp_cnpj' => null, 'resp_contato' => null, 'resp_email' => null, 'resp_fone' => null,
        ];
    }

    /** Parcelas sugeridas a partir dos títulos da unidade; o usuário confere antes de gerar. */
    /** O que falta no cadastro da empresa para ela ser o emitente (mesmas exigências de montar()). */
    public function faltasEmitente(?object $emp): array
    {
        $faltas = [];
        if (strlen(self::dig($emp->cnpj ?? '')) !== 14) $faltas[] = 'CNPJ';
        foreach (['razao' => 'razão social', 'endereco' => 'endereço', 'numero' => 'número'] as $campo => $nome) {
            if (trim((string) ($emp->{$campo} ?? '')) === '') $faltas[] = $nome;
        }
        if (! $this->municipio($emp->cod_municipio_ibge ?? null, $emp->cidade ?? null, $emp->uf ?? null)) $faltas[] = 'cidade e UF';

        return $faltas;
    }

    public function parcelasSugeridas(int $idReserva): array
    {
        $titulos = $this->db()->table('fluxo')->where('id_reserva', $idReserva)->where('Tipo', 'CRÉDITO')
            ->orderBy('DataVenc')->orderBy('N')->get(['DataVenc', 'Valor', 'Obs', 'Dpl']);
        if ($titulos->isEmpty()) return [['tipo' => '', 'quantidade' => '', 'observacao' => '']];

        // o que o próprio título diz que é; o resto são as parcelas do plano
        $grupos = ['Sinal' => [], 'Entrada' => [], 'plano' => [], 'reforco' => [], 'Chaves/entrega' => []];
        foreach ($titulos as $t) {
            $texto = mb_strtolower($t->Obs.' '.$t->Dpl);
            $grupo = match (true) {
                (bool) preg_match('/chaves|na entrega/u', $texto) => 'Chaves/entrega',
                (bool) preg_match('/refor[cç]/u', $texto) => 'reforco',
                str_contains($texto, 'sinal') => 'Sinal',
                str_contains($texto, 'entrada') => 'Entrada',
                default => 'plano',
            };
            $grupos[$grupo][] = $t;
        }
        // primeiro título com valor diferente do das parcelas: é a entrada
        if (! $grupos['Entrada'] && ! $grupos['Sinal'] && count($grupos['plano']) > 2) {
            $valores = array_count_values(array_map(fn ($t) => number_format((float) $t->Valor, 2, '.', ''), $grupos['plano']));
            arsort($valores);
            $usual = (float) array_key_first($valores);
            if ($usual > 0 && abs((float) $grupos['plano'][0]->Valor - $usual) > $usual * 0.2) $grupos['Entrada'][] = array_shift($grupos['plano']);
        }

        $linhas = [];
        foreach ($grupos as $grupo => $lista) {
            if (! $lista) continue;
            $tipo = in_array($grupo, ['plano', 'reforco'], true) ? self::periodicidade($lista) : $grupo;
            $linhas[] = ['tipo' => $tipo, 'quantidade' => count($lista), 'observacao' => $grupo === 'reforco' ? 'Reforço' : ''];
        }

        return $linhas;
    }

    /** Tipo da parcela pelo intervalo (em meses) mais comum entre os vencimentos. */
    private static function periodicidade(array $titulos): string
    {
        $intervalos = [];
        for ($i = 1; $i < count($titulos); $i++) {
            [$a, $b] = [strtotime((string) $titulos[$i - 1]->DataVenc), strtotime((string) $titulos[$i]->DataVenc)];
            $meses = (int) round(($b - $a) / 2629800);
            if ($meses > 0) $intervalos[] = $meses;
        }
        if (! $intervalos) return 'Isolada';
        $vezes = array_count_values($intervalos);
        arsort($vezes);

        return [1 => 'Mensal', 2 => 'Bimestral', 3 => 'Trimestral', 4 => 'Quadrimestral', 6 => 'Semestral', 12 => 'Anual'][array_key_first($vezes)] ?? 'Isolada';
    }

    /**
     * Dados do contrato: a data é a da venda na unidade (a mesma da tela "Unidades").
     * Instrumento e detalhamento não existem na unidade: vêm como contrato particular e promessa, e podem ser trocados.
     */
    public function contrato(object $unidade): object
    {
        // venda pelo contrato do Comercial: a data e o instrumento já vêm prontos (NfeAbiContrato)
        if (! empty($unidade->origem_contrato)) return clone $unidade;
        $c = clone $unidade;
        $venda = app(VinculoMoedaUnidade::class)->dataBaseUnidade($unidade)['data'];
        $c->data_da_unidade = (bool) $venda;
        $c->dt_contrato = $venda ?: $unidade->dt_contrato;
        $c->tp_instrumento = $unidade->tp_instrumento ?: '01';
        $c->det_operacao = $unidade->det_operacao ?: '01';

        return $c;
    }

    /**
     * Reúne os dados da nota de um imóvel da unidade e diz o que falta.
     *
     * @param  array  $parcelas  [['tipo' =>, 'quantidade' =>, 'observacao' =>], ...]
     * @param  int[]|null  $clientes  venda pelo contrato: códigos (cli) dos compradores; null = os da unidade legada
     * @return array{dados:array, faltas:string[], avisos:string[]}
     */
    public function montar(object $unidade, ?object $registro, array $parcelas, ?array $clientes = null): array
    {
        $doContrato = $clientes !== null;
        $db = $this->db();
        $unidade = $this->contrato($unidade);
        $faltas = [];
        $avisos = [];
        $exigir = function ($valor, string $mensagem) use (&$faltas) {
            $valor = trim((string) $valor);
            if ($valor === '') $faltas[] = $mensagem;
            return $valor;
        };

        $config = $this->config();
        $emp = $db->table('empresa')->first();
        $ca = $db->table('ca')->where('Cod', $unidade->centro_custo)->first();

        // ---- emitente (a empresa da base)
        $cnpj = self::dig($emp->cnpj ?? '');
        if (strlen($cnpj) !== 14) $faltas[] = 'Empresa: CNPJ com 14 números.';
        $munEmp = $this->municipio($emp->cod_municipio_ibge ?? null, $emp->cidade ?? null, $emp->uf ?? null);
        if (! $munEmp) $faltas[] = 'Empresa: cidade e UF (ou o código IBGE do município) não encontrados.';
        $emitente = [
            'cnpj' => $cnpj,
            'nome' => $exigir($emp->razao ?? '', 'Empresa: razão social.'),
            'fantasia' => trim((string) ($emp->fantasia ?? '')),
            'fone' => self::dig($emp->telefone ?? ''),
            'endereco' => [
                'xLgr' => $exigir($emp->endereco ?? '', 'Empresa: endereço.'),
                'nro' => $exigir($emp->numero ?? '', 'Empresa: número do endereço.'),
                'xCpl' => trim((string) ($emp->complemento ?? '')),
                'xBairro' => trim((string) ($emp->bairro ?? '')),
                'mun' => $munEmp,
                'CEP' => self::dig($emp->cep ?? ''),
            ],
        ];

        // ---- compradores
        $vinculos = $doContrato ? collect($clientes)->map(fn ($c) => (object) ['cod_cli' => $c])
            : $db->table('reservas_comprador')->where('id_reserva', $unidade->Id)->orderBy('id')->get();
        if ($vinculos->isEmpty()) $faltas[] = $doContrato ? 'Contrato sem comprador vinculado ao cadastro de clientes.' : 'Unidade: informe os compradores em "Dados da nota".';
        $compradores = [];
        foreach ($vinculos as $v) {
            $cli = $db->table('cli')->where('Cod', $v->cod_cli)->first();
            if (! $cli) {
                $faltas[] = "Comprador de código {$v->cod_cli} não encontrado no cadastro de clientes.";
                continue;
            }
            $quem = 'Comprador '.trim($cli->Razao).': ';
            $doc = self::dig($cli->Cnpj);
            if (! in_array(strlen($doc), [11, 14])) $faltas[] = $quem.'CPF ou CNPJ.';
            $mun = $this->municipio(null, $cli->Mun, $cli->Uf);
            if (! $mun) $faltas[] = $quem.'município e UF não encontrados na tabela do IBGE.';
            $compradores[] = [
                'doc' => $doc,
                'nome' => $exigir($cli->Razao, $quem.'nome.'),
                'contribuinte' => (int) $cli->contribuinte_ibs,
                'fone' => self::dig($cli->Fone),
                'endereco' => [
                    'xLgr' => $exigir($cli->Ender, $quem.'endereço.'),
                    'nro' => $exigir($cli->numero, $quem.'número do endereço.'),
                    'xCpl' => trim((string) $cli->complemento),
                    'xBairro' => trim((string) $cli->Bairro),
                    'mun' => $mun,
                    'CEP' => self::dig($cli->Cep),
                ],
            ];
        }

        // ---- empreendimento e imóvel
        $imovel = [];
        $incorporacao = [];
        if (! $ca) {
            $faltas[] = 'Unidade sem empreendimento.';
        } else {
            if ((string) $ca->indicador_incorporacao !== '1') {
                $faltas[] = (string) $ca->indicador_incorporacao === ''
                    ? 'Empreendimento: informe "Venda por incorporação" em "Dados da nota".'
                    : 'Empreendimento: por enquanto só é gerada a nota de venda por incorporação.';
            }
            $munObra = $this->municipio($ca->cod_municipio_ibge, $ca->cidade, $ca->uf);
            if (! $munObra) $faltas[] = 'Empreendimento: município e UF (ou o código IBGE).';
            // o XSD aceita só números no CNO; no cadastro ele costuma ser digitado com pontos e barra
            $obra = self::dig($ca->cno);
            if (trim((string) $ca->cno) !== '' && strlen($obra) !== 12) $faltas[] = 'Empreendimento: o CNO tem 12 números.';
            $cibObra = trim((string) $ca->cib);
            if (trim((string) $ca->cno) === '' && $cibObra === '') $faltas[] = 'Empreendimento: informe o CNO ou o CIB da obra.';
            $incorporacao = ['CNPJempImob' => strlen(self::dig($ca->cnpj_ca)) === 14 ? self::dig($ca->cnpj_ca) : '', 'cCIBObra' => $cibObra, 'CNO' => $cibObra === '' ? $obra : ''];

            $especies = ['Apartamento' => '03', 'Garagem' => '04', 'Box' => '99', 'Sala' => '06', 'Lote' => '01', 'Casa' => '02'];
            $tipo = trim((string) ($registro->descricao ?? ''));
            $comercial = ($unidade->uso_imovel ?? '') === 'COMERCIAL';
            if ($tipo === '') $faltas[] = $doContrato ? 'Imóvel: informe o tipo (apartamento, casa...).' : 'Imóvel: informe o tipo (apartamento, garagem...) em "Dados da nota" da unidade.';
            if (! $unidade->uso_imovel) $faltas[] = 'Unidade: informe o uso (residencial ou comercial).';
            $inscricao = trim((string) ($registro->inscricao_imobiliaria ?? ''));
            $imovel = [
                'cCIB' => trim((string) ($registro->cib ?? '')),
                'nIPTU' => $inscricao,
                'espImovel' => $especies[$tipo] ?? '99',
                'xOutros' => isset($especies[$tipo]) && $especies[$tipo] !== '99' ? '' : $tipo,
                'enquadramento' => $comercial ? '04' : ($tipo === 'Lote' ? '03' : '01'),
                'matricula' => trim((string) ($registro->matricula ?? '')),
                'cartorio' => trim((string) $ca->cartorio_ri),
                'endereco' => [
                    'xLgr' => $exigir($ca->endereco, 'Empreendimento: endereço.'),
                    'nro' => $exigir($ca->end_numero, 'Empreendimento: número do endereço.'),
                    'xCpl' => trim((string) $unidade->no_apto),
                    'xBairro' => trim((string) $ca->bairro),
                    'mun' => $munObra,
                    'CEP' => self::dig($ca->cep),
                ],
            ];
        }

        // ---- operação
        $registros = $doContrato ? collect([$registro]) : $db->table('reservas_registro')->where('id_reserva', $unidade->Id)->get();
        $valor = (float) ($registro->valor ?? 0);
        if ($valor <= 0 && $registros->count() === 1) $valor = (float) $unidade->vl_negociado;
        if (! $registro) $faltas[] = 'Unidade: cadastre o imóvel em "Dados da nota".';
        elseif ($valor <= 0) $faltas[] = 'Imóvel: informe o valor deste imóvel.';
        if ($registros->count() > 1 && $registros->sum('valor') > 0 && abs($registros->sum('valor') - (float) $unidade->vl_negociado) > 0.01) {
            $avisos[] = 'A soma dos valores dos imóveis é diferente do valor negociado da unidade (R$ '.number_format((float) $unidade->vl_negociado, 2, ',', '.').').';
        }
        if ($registros->count() > 1) $avisos[] = 'Cada imóvel tem a sua própria nota. As parcelas abaixo são do contrato inteiro: ajuste se necessário.';
        if ($imovel && $imovel['cCIB'] === '' && $imovel['nIPTU'] === '') $avisos[] = 'Imóvel sem CIB e sem inscrição imobiliária: o manual prevê exigir um deles no futuro.';

        $contrato = [
            'data' => $exigir($unidade->dt_contrato, 'Contrato: data.'),
            'instrumento' => $exigir($unidade->tp_instrumento, 'Contrato: tipo de instrumento.'),
            'detalhamento' => $exigir($unidade->det_operacao, 'Contrato: detalhamento (promessa ou venda definitiva).'),
        ];

        $parcelas = array_values(array_filter($parcelas, fn ($p) => ($p['tipo'] ?? '') !== '' && (int) ($p['quantidade'] ?? 0) > 0));
        if (! $parcelas) $faltas[] = 'Pagamento previsto: informe ao menos um tipo de parcela com a quantidade.';

        // ---- responsável técnico
        $resp = [
            'CNPJ' => self::dig($config->resp_cnpj), 'xContato' => trim((string) $config->resp_contato),
            'email' => trim((string) $config->resp_email), 'fone' => self::dig($config->resp_fone),
        ];
        if (strlen($resp['CNPJ']) !== 14 || $resp['xContato'] === '' || $resp['email'] === '' || $resp['fone'] === '') {
            $faltas[] = 'Configuração: responsável técnico (CNPJ, contato, e-mail e telefone).';
        }

        return [
            'dados' => [
                'ambiente' => (int) $config->ambiente, 'emitente' => $emitente, 'compradores' => $compradores, 'imovel' => $imovel,
                'incorporacao' => $incorporacao, 'valor' => $valor, 'contrato' => $contrato, 'parcelas' => $parcelas, 'resp' => $resp,
            ],
            'faltas' => array_values(array_unique($faltas)),
            'avisos' => $avisos,
        ];
    }

    /** Evento de cancelamento (110111), sem assinatura. A sequência é sempre 1. */
    public static function xmlCancelamento(string $chave, int $ambiente, string $protocolo, string $justificativa, string $dhEvento): string
    {
        return self::xmlEvento($chave, $ambiente, '110111', 1, $dhEvento, function ($el, $det) use ($protocolo, $justificativa) {
            $canc = $el($det, 'evCancNFeABI');
            $canc->setAttribute('versao', '1.00');
            $el($canc, 'descEvento', 'Cancelamento');
            $el($canc, 'nProt', $protocolo);
            $el($canc, 'xJust', $justificativa);
        });
    }

    /** Evento de pagamento de parcela (112310), sem assinatura; $p vem de pagamento(). Uma sequência por título. */
    public static function xmlPagamento(string $chave, int $ambiente, int $sequencia, string $dhEvento, array $p): string
    {
        $v = fn ($n) => number_format((float) $n, 2, '.', '');
        $a = fn ($n) => number_format((float) $n, 4, '.', '');

        return self::xmlEvento($chave, $ambiente, '112310', $sequencia, $dhEvento, function ($el, $det) use ($p, $v, $a) {
            $pag = $el($det, 'evPagParcelaNFeABI');
            $pag->setAttribute('versao', '1.00');
            $el($pag, 'descEvento', 'Pagamento de Parcela');
            // 01 = incorporação (indIncorpLote = 1 na nota)
            $el($pag, 'cdEventoPag', '01');
            $el($pag, 'vParcela', $v($p['principal']));
            $el($pag, 'vAcrescimos', $v($p['acrescimos']));
            $el($pag, 'vTotalParcela', $v($p['total']));
            $el($pag, 'dataPag', $p['data']);
            $el($pag, 'CST', $p['cst']);
            $el($pag, 'cClassTrib', $p['cclass']);
            $g = $el($pag, 'gIBSCBS');
            $el($g, 'vOperacIndiv', $v($p['total']));
            // redutores só vão se a nota os declarou (regra ZZA14-20, rejeição 887); senão a tag nem aparece
            if ($p['nota_red_ajuste']) $el($g, 'vRedAjusteIndiv', $v($p['red_ajuste']));
            if ($p['nota_red_social']) $el($g, 'vRedSocialIndiv', $v($p['red_social']));
            $el($g, 'vBC', $v($p['bc']));
            foreach (['gIBSUF' => ['ibs_uf', 'pIBSUF', 'vIBSUF'], 'gIBSMun' => ['ibs_mun', 'pIBSMun', 'vIBSMun'], 'gCBS' => ['cbs', 'pCBS', 'vCBS']] as $grupo => [$k, $pTag, $vTag]) {
                $no = $el($g, $grupo);
                $el($no, $pTag, $a($p[$k]['aliq']));
                $red = $el($no, 'gRed');
                $el($red, 'pRedAliq', $a($p[$k]['reducao']));
                $el($red, 'pAliqEfet', $a($p[$k]['efetiva']));
                $el($no, $vTag, $v($p[$k]['valor']));
            }
        });
    }

    /** Envelope comum dos eventos: o órgão é a UF da chave, o autor é o emitente. */
    private static function xmlEvento(string $chave, int $ambiente, string $tpEvento, int $sequencia, string $dhEvento, callable $detalhe): string
    {
        $ns = 'http://www.portalfiscal.inf.br/nfeabi';
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $el = function (\DOMNode $pai, string $nome, ?string $texto = null) use ($doc, $ns) {
            $no = $pai->appendChild($doc->createElementNS($ns, $nome));
            if ($texto !== null) $no->appendChild($doc->createTextNode($texto));
            return $no;
        };
        $evento = $el($doc, 'evento');
        $evento->setAttribute('versao', '1.00');
        $inf = $el($evento, 'infEvento');
        $inf->setAttribute('Id', 'ID'.$tpEvento.$chave.str_pad((string) $sequencia, 3, '0', STR_PAD_LEFT));
        foreach (['cOrgao' => substr($chave, 0, 2), 'tpAmb' => (string) $ambiente, 'CNPJ' => substr($chave, 6, 14), 'chNFeABI' => $chave,
            'dhEvento' => $dhEvento, 'tpEvento' => $tpEvento, 'nSeqEvento' => (string) $sequencia, 'verEvento' => '1.00'] as $nome => $texto) {
            $el($inf, $nome, $texto);
        }
        $det = $el($inf, 'detEvento');
        $det->setAttribute('versaoEvento', '1.00');
        $detalhe($el, $det);

        return $doc->saveXML($doc->documentElement);
    }

    /**
     * Regimes do IBS/CBS dos pagamentos, do cadastro (tabela nfeabi_regimes), pelo código gravado em ca.nfeabi_regime.
     * cálculo "reducao": alíquotas de referência com redução do percentual (ex.: regular, art. 261, 50%);
     * cálculo "fixa": percentual sobre o recebido, dividido entre IBS estadual, IBS municipal e CBS na proporção
     * das alíquotas de referência (ex.: RET, art. 485 §8). "redutores" diz se os redutores do contrato entram.
     *
     * @return array<string, array{id:int, nome:string, cst:string, cclass:string, calculo:string, percentual:float, redutores:bool, ativo:bool}>
     */
    public static function regimes(bool $inativos = false): array
    {
        $db = app(self::class)->db();
        if (! $db->getSchemaBuilder()->hasTable('nfeabi_regimes')) return [];
        $lista = [];
        foreach ($db->table('nfeabi_regimes')->when(! $inativos, fn ($q) => $q->where('ativo', 1))->orderBy('nome')->get() as $r) {
            $lista[$r->codigo] = ['id' => (int) $r->id, 'nome' => $r->nome, 'cst' => $r->cst, 'cclass' => $r->cclasstrib, 'calculo' => $r->calculo,
                'percentual' => (float) $r->percentual, 'redutores' => (bool) $r->redutores, 'ativo' => (bool) $r->ativo];
        }

        return $lista;
    }

    /** Texto curto do que o regime faz no imposto, para as telas. */
    public static function descricaoRegime(array $r): string
    {
        $p = rtrim(rtrim(number_format($r['percentual'], 4, ',', ''), '0'), ',');

        return $r['calculo'] === 'fixa'
            ? "$p% sobre o valor recebido".($r['redutores'] ? ', descontando os redutores.' : ', sem redutores.')
            : "Alíquotas com redução de $p%".($r['redutores'] ? ', descontando os redutores de ajuste e social.' : ', sem redutores.');
    }

    /**
     * Valores do evento de pagamento de um título recebido. Principal limitado ao que foi pago; o que passar dele
     * (juros, multa, correção) são acréscimos. No regime regular os redutores do contrato entram proporcionais
     * à parte do principal no valor do imóvel (Tabela de Códigos da NF-e ABI).
     */
    public function pagamento(object $nota, object $titulo, object $unidade): array
    {
        $c = $this->config();
        $ca = $this->db()->table('ca')->where('Cod', $unidade->centro_custo)->first(['Cod', 'Ca', 'nfeabi_regime']);
        $regime = self::regimes(true)[$ca->nfeabi_regime ?? ''] ?? null;
        $faltas = [];
        if (! $regime) $faltas[] = 'Empreendimento '.trim((string) ($ca->Ca ?? '')).': regime do IBS/CBS (Cadastros > Centro de Atividade).';
        elseif (! $regime['ativo']) $faltas[] = 'Empreendimento '.trim((string) ($ca->Ca ?? '')).': o regime "'.$regime['nome'].'" está inativo.';
        foreach (['aliq_ibs_uf' => 'alíquota do IBS estadual', 'aliq_ibs_mun' => 'alíquota do IBS municipal', 'aliq_cbs' => 'alíquota da CBS'] as $campo => $nome) {
            if (($c->{$campo} ?? null) === null || trim((string) $c->{$campo}) === '') $faltas[] = "Configuração: $nome.";
        }
        $total = round((float) $titulo->ValorPagto, 2);
        $principal = round(min((float) $titulo->Valor, $total), 2);
        $ret = ($regime['calculo'] ?? '') === 'fixa';
        $comRedutores = (bool) ($regime['redutores'] ?? false);
        $parte = $comRedutores && (float) $nota->valor > 0 ? $principal / (float) $nota->valor : 0;
        // a nota autorizada diz quais redutores existem: gRedAjusteImovel e indRedSocial = 1
        $notaRedAjuste = str_contains((string) $nota->xml, '<gRedAjusteImovel>');
        $notaRedSocial = (bool) preg_match('#<indRedSocial>1</indRedSocial>#', (string) $nota->xml);
        $redAjuste = $notaRedAjuste ? round((float) ($unidade->redutor_ajuste ?? 0) * $parte, 2) : 0.0;
        $redSocial = $notaRedSocial ? round((float) ($unidade->redutor_social ?? 0) * $parte, 2) : 0.0;
        $bc = max(round($total - $redAjuste - $redSocial, 2), 0);
        $aliqs = ['ibs_uf' => (float) $c->aliq_ibs_uf, 'ibs_mun' => (float) $c->aliq_ibs_mun, 'cbs' => (float) $c->aliq_cbs];
        $soma = array_sum($aliqs);
        if ($ret && $soma <= 0) $faltas[] = 'Configuração: alíquotas de referência para dividir o RET.';
        $p = ['faltas' => $faltas, 'regime' => $ca->nfeabi_regime ?? null, 'principal' => $principal, 'acrescimos' => round($total - $principal, 2),
            'total' => $total, 'red_ajuste' => $redAjuste, 'red_social' => $redSocial,
            'nota_red_ajuste' => $notaRedAjuste && $comRedutores, 'nota_red_social' => $notaRedSocial && $comRedutores, 'bc' => $bc, 'data' => substr((string) $titulo->DataPagto, 0, 10),
            'cst' => $regime['cst'] ?? '', 'cclass' => $regime['cclass'] ?? ''];
        foreach ($aliqs as $k => $aliq) {
            // RET: a parte deste tributo nos 2,08% (ou 0,53%), sem redução; regular: alíquota com a redução de 50%
            $reducao = $ret ? 0.0 : (float) ($regime['percentual'] ?? 0);
            $nominal = $ret ? ($soma > 0 ? round($regime['percentual'] * $aliq / $soma, 4) : 0.0) : round($aliq, 4);
            $efetiva = round($nominal * (1 - $reducao / 100), 4);
            $p[$k] = ['aliq' => $nominal, 'reducao' => $reducao, 'efetiva' => $efetiva, 'valor' => round($bc * $efetiva / 100, 2)];
        }
        $p['imposto'] = round($p['ibs_uf']['valor'] + $p['ibs_mun']['valor'] + $p['cbs']['valor'], 2);
        if ($total <= 0) $p['faltas'][] = 'Título sem valor recebido.';

        return $p;
    }

    /** Chave de 44 posições: cUF AAMM CNPJ mod serie nNF tpEmis nSiteAutoriz cNF DV. */
    public static function chave(string $cUF, string $aamm, string $cnpj, int $serie, int $numero, string $cNF): string
    {
        $base = $cUF.$aamm.$cnpj.'77'.sprintf('%03d%09d', $serie, $numero).'1'.'0'.$cNF;
        $soma = 0;
        $peso = 2;
        for ($i = strlen($base) - 1; $i >= 0; $i--) {
            $soma += (int) $base[$i] * $peso;
            $peso = $peso === 9 ? 2 : $peso + 1;
        }
        $dv = 11 - ($soma % 11);

        return $base.($dv >= 10 ? 0 : $dv);
    }

    /** Monta o XML na ordem do leiaute. $chave já calculada; $dhEmi em ISO 8601 com fuso. */
    public function xml(array $d, string $chave, int $serie, int $numero, string $dhEmi): string
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = false; // a SEFAZ não aceita espaços entre os elementos
        $ns = 'http://www.portalfiscal.inf.br/nfeabi';
        $raiz = $doc->appendChild($doc->createElementNS($ns, 'NFeABI'));

        // cria <nome> em $pai; texto vazio não gera o elemento, grupo (null) sempre gera
        $el = function (\DOMElement $pai, string $nome, $texto = null) use ($doc, $ns) {
            if ($texto !== null && trim((string) $texto) === '') return null;
            $no = $doc->createElementNS($ns, $nome);
            if ($texto !== null) $no->appendChild($doc->createTextNode(trim((string) $texto)));
            return $pai->appendChild($no);
        };
        $endereco = function (\DOMElement $pai, string $nome, array $e, string $extra = '') use ($el) {
            $g = $el($pai, $nome);
            $el($g, 'xLgr', $e['xLgr']);
            $el($g, 'nro', $e['nro']);
            $el($g, 'xCpl', $e['xCpl']);
            $el($g, 'xBairro', $e['xBairro']);
            $el($g, 'cMun', $e['mun']['codigo'] ?? '');
            $el($g, 'xMun', $e['mun']['nome'] ?? '');
            $el($g, 'UF', $e['mun']['uf'] ?? '');
            $el($g, 'CEP', strlen($e['CEP']) === 8 ? $e['CEP'] : '');
            return $g;
        };
        $homologacao = $d['ambiente'] === 2;
        $pct = '100.0000';
        $valor = number_format($d['valor'], 2, '.', '');

        $inf = $el($raiz, 'infNFeABI');
        $inf->setAttribute('versao', '1.00');
        $inf->setAttribute('Id', 'NFeABI'.$chave);

        $ide = $el($inf, 'ide');
        foreach (['cUF' => substr($chave, 0, 2), 'cNF' => substr($chave, 36, 7), 'mod' => '77', 'serie' => $serie, 'nNF' => $numero,
            'dhEmi' => $dhEmi, 'tpNF' => '1', 'tpImp' => '1'] as $nome => $texto) {
            $el($ide, $nome, (string) $texto);
        }
        $modNat = $el($ide, 'gModNat');
        $el($modNat, 'modOper', '01');
        $el($modNat, 'natOper', '01');
        $el($modNat, 'detOper', $d['contrato']['detalhamento']);
        foreach (['tpEmis' => '1', 'nSiteAutoriz' => '0', 'cDV' => substr($chave, -1), 'tpAmb' => (string) $d['ambiente'],
            'finNFe' => '1', 'procEmi' => '0', 'verProc' => 'Siswerk 1.0'] as $nome => $texto) {
            $el($ide, $nome, $texto);
        }

        $emit = $el($inf, 'emit');
        $el($emit, 'CNPJ', $d['emitente']['cnpj']);
        $el($emit, 'xNome', $homologacao ? self::HOMOLOGACAO : $d['emitente']['nome']); // rejeição 858
        $el($emit, 'xFant', $d['emitente']['fantasia']);
        $g = $endereco($emit, 'enderEmit', $d['emitente']['endereco']);
        $el($g, 'fone', $d['emitente']['fone']);
        $el($emit, 'tpEmit', '01');

        // quem vende é a própria empresa: único transmitente, declarante, contribuinte do regime regular
        $tr = $el($inf, 'transmit');
        $tr->setAttribute('nTransmit', '1');
        $el($tr, 'indDeclarante', '1');
        $el($tr, 'CNPJ', $d['emitente']['cnpj']);
        $el($tr, 'xNome', $homologacao ? self::HOMOLOGACAO : $d['emitente']['nome']);
        $endereco($tr, 'enderTransmit', $d['emitente']['endereco']);
        $el($tr, 'pTransIndiv', $pct);
        $el($tr, 'indContrib', '1');

        // na alienação em geral o percentual de cada comprador (pAquisicao) é proibido (regra F18-20)
        foreach ($d['compradores'] as $i => $c) {
            $ad = $el($inf, 'adquirente');
            $ad->setAttribute('nAdquir', (string) ($i + 1));
            $el($ad, strlen($c['doc']) === 14 ? 'CNPJ' : 'CPF', $c['doc']);
            $el($ad, 'xNome', $homologacao ? self::HOMOLOGACAO : $c['nome']);
            $g = $endereco($ad, 'enderAdquirente', $c['endereco']);
            $el($g, 'fone', $c['fone']);
            $el($ad, 'indContrib', (string) $c['contribuinte']);
        }

        $im = $d['imovel'];
        $imovel = $el($inf, 'imovel');
        $el($imovel, 'tipo', '1');
        $cad = $el($imovel, 'cadastro');
        $el($cad, 'cCIB', $im['cCIB']);
        $el($cad, 'indIPTU', $im['nIPTU'] !== '' ? '1' : '0');
        $el($cad, 'nIPTU', $im['nIPTU']);
        $el($imovel, 'espImovel', $im['espImovel']);
        $el($imovel, 'xOutrosEspecies', $im['xOutros']);
        $el($imovel, 'enquadramento', $im['enquadramento']);
        $endereco($imovel, 'enderImovel', $im['endereco']);
        $el($imovel, 'cartorioRegistro', $im['cartorio']);
        $el($imovel, 'matricTransc', $im['matricula']);

        $op = $el($inf, 'infOper');
        $el($op, 'pTransImovel', $pct);
        $el($op, 'vTotalOperacao', $valor);
        $inc = $el($op, 'gIncorpLote');
        $el($inc, 'indIncorpLote', '1');
        foreach (['CNPJempImob', 'cCIBObra', 'CNO'] as $campo) {
            $el($inc, $campo, $d['incorporacao'][$campo]);
        }
        $inst = $el($op, 'instrumento');
        $el($inst, 'tpInstrumento', $d['contrato']['instrumento']);
        $el($inst, 'dtInstrumento', $d['contrato']['data']);
        $el($op, 'indIntermedCorret', '0');

        // incorporação: sem destaque de IBS/CBS na nota (CST 820, cClassTrib 820005)
        $trib = $el($el($inf, 'gInfTrib'), 'IBSCBS');
        $el($trib, 'CST', '820');
        $el($trib, 'cClassTrib', '820005');

        $pag = $el($inf, 'pag');
        foreach ($d['parcelas'] as $i => $p) {
            $det = $el($pag, 'detPagIncorpLote');
            $det->setAttribute('nDetPag', (string) ($i + 1));
            $el($det, 'tParcela', $p['tipo']);
            $el($det, 'nParcela', (string) (int) $p['quantidade']);
            $el($det, 'xParcela', $p['observacao'] ?? '');
        }

        $rt = $el($inf, 'infRespTec');
        foreach ($d['resp'] as $nome => $texto) {
            $el($rt, $nome, $texto);
        }

        // informações suplementares (QR-Code): depois de infNFeABI, fora da assinatura
        $supl = $el($raiz, 'infNFeSupl');
        $el($supl, 'qrCode', config('nfeabi.qrcode').'?chNFeABI='.$chave.'&tpAmb='.$d['ambiente']);
        $el($supl, 'urlChave', config('nfeabi.url_chave'));

        return $doc->saveXML();
    }

    /** Código, nome e UF do município, pelo código informado ou por nome + UF. */
    private function municipio(?string $codigo, ?string $nome, ?string $uf): ?array
    {
        $codigo = self::dig($codigo);

        return strlen($codigo) === 7 ? $this->municipios->porCodigo($codigo) : $this->municipios->resolver($nome, $uf);
    }

    public static function dig($v): string
    {
        return preg_replace('/\D/', '', (string) $v);
    }
}
