<?php
namespace App\Helpers;
use App\Models\fluxo;
use Illuminate\Support\Facades\DB;

class ConsultaFluxo{

    /** Cotacao da moeda do titulo (regra original do Schmitt: competencia da baixa antecipada, senao do vencimento). */
    private static function sqlVlrMoeda()
    {
        return DB::raw("
            CASE
                WHEN fluxo.moeda_id IS NULL THEN NULL
                WHEN fluxo.DataPagto IS NOT NULL AND fluxo.DataPagto < fluxo.DataVenc THEN
                    (
                        SELECT
                            valor
                        FROM(
                            SELECT
                                concat(ano,'/',LPAD(mes, 2, '0')) AS periodo
                                ,valor
                                ,moeda_id
                            FROM moeda_ptax
                        )cub
                        WHERE periodo <= concat(YEAR(fluxo.DataPagto),'/',LPAD(MONTH(fluxo.DataPagto), 2, '0'))
                        and cub.moeda_id = fluxo.moeda_id
                        ORDER BY periodo DESC
                        limit 1
                    )
                ELSE
                    (
                        SELECT
                            valor
                        FROM(
                            SELECT
                                concat(ano,'/',LPAD(mes, 2, '0')) AS periodo
                                ,valor
                                ,moeda_id
                            FROM moeda_ptax
                        )cub
                        WHERE periodo <= concat(YEAR(fluxo.DataVenc),'/',LPAD(MONTH(fluxo.DataVenc), 2, '0'))
                        and cub.moeda_id = fluxo.moeda_id
                        ORDER BY periodo DESC
                        limit 1
                    )
            END AS vlr_moeda
        ");
    }

    /** Quantidade da moeda contratual, calculada dinamicamente (não é gravada em lugar nenhum). */
    private static function sqlQtdMoeda()
    {
        return DB::raw("
            (
                SELECT ABS(fluxo.Valor) / NULLIF(r.valor_cotacao,0)
                FROM reservas r
                WHERE r.Id = fluxo.id_reserva
            ) AS qtd_moeda");
    }

    /**
     * Calcula saldo_cub (sempre valor_em_cub) e vlr_atualizado, usados pela tela e pelo Excel.
     * CUB: saldo CUB x cotação CUB (regra existente). Outras moedas: qtd_moeda x cotação vigente.
     */
    public static function aplicaMoedaContratual($fluxo)
    {
        foreach ($fluxo as $item) {
            $ehCub = strtolower((string)$item->moeda) === 'cub';
            $item->saldo_cub = $item->valor_em_cub !== null
                ? abs((float)$item->valor_em_cub)
                : abs((float)$item->valor_convertido);
            // Moeda contratual diferente de CUB (ex.: INCC): o saldo na moeda é a quantidade
            // da própria moeda (Valor / cotação da reserva), para fechar com "Valor em ..." do contrato.
            if ($item->moeda !== null && !$ehCub && $item->qtd_moeda !== null) {
                $item->saldo_cub = abs((float)$item->qtd_moeda);
            }
            if ($item->moeda === null || $item->vlr_moeda === null) {
                $item->vlr_atualizado = 0;
            } elseif ($ehCub) {
                $item->vlr_atualizado = $item->saldo_cub * abs((float)$item->vlr_moeda);
            } else {
                $item->vlr_atualizado = (float)$item->qtd_moeda * abs((float)$item->vlr_moeda);
            }

            // Valor atualizado usado nos totalizadores: título que não pôde ser indexado (sem moeda, sem cotação
            // ou sem quantidade) permanece pelo valor original, para não sair dos totais. A coluna R$ Atualizado
            // da grade (vlr_atualizado) não é alterada.
            $item->atualizado_sem_indice = abs((float)$item->vlr_atualizado) <= 0 && abs((float)$item->Valor) > 0;
            $item->vlr_atualizado_total  = $item->atualizado_sem_indice
                ? abs((float)$item->Valor)
                : abs((float)$item->vlr_atualizado);
        }
        return $fluxo;
    }

    public static function consultaFluxo($filtros){
        // unidade do título e NF-e ABI autorizada da unidade (a tabela só existe nas bases que já têm a nota)
        $temNfeabi = (new fluxo)->getConnection()->getSchemaBuilder()->hasTable('nfeabi_notas');
        $sbFluxo = (new fluxo)->getConnection()->getSchemaBuilder();
        $temJuros = $sbFluxo->hasColumn('fluxo', 'valor_juros'); $temCorr = $sbFluxo->hasColumn('fluxo', 'valor_correcao');
        $fluxo = fluxo::where($filtros)
        ->Join('cli','cli.Cod','fluxo.Fornecedor')
        ->Join('conta','conta.Cod','fluxo.Desp')
        ->Join('ca','ca.Cod','fluxo.CodCa')
        ->LeftJoin('bancos','bancos.Cod','fluxo.CodBancoMov')
        ->LeftJoin('serie','serie.Cod','fluxo.CodSerie')
        ->LeftJoin('moedas','moedas.id','fluxo.moeda_id')
        ->select([
            DB::raw('STRAIGHT_JOIN cli.Razao')   // fluxo primeiro: usa o índice do filtro em vez de varrer a tabela inteira
            ,'conta.Conta'
            ,'ca.Ca'
            ,'bancos.Banco'
            ,'Serie'
            ,'fluxo.N'
            ,'fluxo.Tipo'
            ,'fluxo.NF'
            ,'fluxo.CodSerie'
            ,'fluxo.Dpl'
            ,'fluxo.Lanc'
            ,'fluxo.Doc'
            ,'fluxo.Valor'
            ,'fluxo.DataCom'
            ,'fluxo.DataVenc'
            ,'fluxo.ValorVenc'
            ,'fluxo.DataPagto'
            ,'fluxo.ValorPagto'
            ,'fluxo.Obs'
            ,'fluxo.CodBancoMov'
            ,'fluxo.DataConc'
            ,'Cli.Cod   as CodCli'
            ,DB::raw("if(ValorPagto>Valor , ValorPagto-Valor , 0) juros")
            ,DB::raw("if(ValorPagto<Valor , ValorPagto-Valor , 0) descontos")
            ,'moedas.moeda'
            ,'valor_convertido'
            ,'valor_cotacao'
            ,self::sqlVlrMoeda()
            ,self::sqlQtdMoeda()

            ,'fluxo.valor_em_cub'
            ,$temJuros ? 'fluxo.valor_juros' : DB::raw('null as valor_juros')
            ,$temCorr ? 'fluxo.valor_correcao' : DB::raw('null as valor_correcao')
            ,'Conta.Cod as CodConta'
            ,'Ca.Cod as CodCa'
            ,'Cli.Cnpj'
            ,'fluxo.id_reserva'
            ,DB::raw('(select unid.no_apto from reservas unid where unid.Id = fluxo.id_reserva) as unidade')
            ,$temNfeabi
                ? DB::raw("(select group_concat(distinct concat(nn.serie, '/', nn.numero) order by nn.numero separator ', ') from nfeabi_notas nn where nn.id_reserva = fluxo.id_reserva and nn.situacao = 'AUTORIZADA') as nfeabi")
                : DB::raw('null as nfeabi')
        ])
        ->orderBy('DataCom')
        ->orderBy('cli.Razao')
        ->orderBy('conta.Conta')
        ->orderBy('fluxo.Dpl')
        ->orderBy('fluxo.Valor')
        ->get();

        return self::aplicaMoedaContratual($fluxo);
    }

    public static function consultaTransf($filtros){
        $fluxo = fluxo::where($filtros)
        ->where('Desp','<',0)
        ->LeftJoin('cli','cli.Cod','fluxo.Fornecedor')
        ->LeftJoin('conta','conta.Cod','fluxo.Desp')
        ->LeftJoin('ca','ca.Cod','fluxo.CodCa')
        ->LeftJoin('bancos','bancos.Cod','fluxo.CodBancoMov')
        ->LeftJoin('serie','serie.Cod','fluxo.CodSerie')
        ->select([
            'bancos.Banco as Razao'
            ,DB::raw("'Transferência' as Conta")
            ,'ca.Ca'
            ,'bancos.Banco'
            ,'Serie'
            ,'fluxo.N'
            ,'fluxo.Tipo'
            ,DB::raw("fluxo.Desp *-1 as NF")
            ,'fluxo.CodSerie'
            ,DB::raw("fluxo.Desp *-1 as Dpl")
            ,'fluxo.Lanc'
            ,'fluxo.Doc'
            ,'fluxo.ValorPagto as Valor'
            ,'fluxo.DataPagto as DataCom'
            ,'fluxo.DataPagto as DataVenc'
            ,'fluxo.ValorPagto as ValorVenc'
            ,'fluxo.DataPagto'
            ,'fluxo.ValorPagto'
            ,'fluxo.Obs'
            ,'fluxo.CodBancoMov'
            ,'fluxo.DataConc'
            ,DB::raw("if(ValorPagto>Valor , ValorPagto-Valor , 0) juros")
            ,DB::raw("if(ValorPagto<Valor , ValorPagto-Valor , 0) descontos")
        ])
        ->orderBy('DataCom')
        ->orderBy('N')
        ->get();
        return $fluxo;
    }
    public static function consultaExtrato($filtros){
        $tipoData = $filtros[1][0];


        $fluxo = fluxo::where($filtros)
        ->LeftJoin('cli','cli.Cod','fluxo.Fornecedor')
        ->LeftJoin('conta','conta.Cod','fluxo.Desp')
        ->LeftJoin('ca','ca.Cod','fluxo.CodCa')
        ->LeftJoin('bancos','bancos.Cod','fluxo.CodBancoMov')
        ->LeftJoin('serie','serie.Cod','fluxo.CodSerie')
        ->select([
            DB::raw("coalesce(cli.Razao,bancos.Banco) as Razao")
            ,DB::raw("coalesce(conta.Conta,'Transferência') as Conta")
            ,DB::raw("coalesce(conta.Cod,fluxo.Desp *-1) as CodConta")
            ,'ca.Ca'
            ,'bancos.Banco'
            ,'Serie'
            ,'fluxo.N'
            ,'fluxo.Tipo'
            ,DB::raw("coalesce(NF,fluxo.Desp *-1) as NF")
            ,'fluxo.CodSerie'
            ,DB::raw("coalesce(Dpl,fluxo.Desp *-1) as Dpl")
            ,'fluxo.Lanc'
            ,'fluxo.Doc'
            ,'fluxo.ValorPagto as Valor'
            ,'fluxo.DataPagto as DataCom'
            ,'fluxo.DataPagto as DataVenc'
            ,'fluxo.ValorPagto as ValorVenc'
            ,'fluxo.DataPagto'
            ,'fluxo.ValorPagto'
            ,'fluxo.Obs'
            ,'fluxo.CodBancoMov'
            ,'fluxo.DataConc'
            ,DB::raw("if(ValorPagto>Valor , ValorPagto-Valor , 0) juros")
            ,DB::raw("if(ValorPagto<Valor , ValorPagto-Valor , 0) descontos")
        ])
        ->orderBy($tipoData)
        // ->orderBy('N')
        ->get();
        return $fluxo;
    }

public static function consultaOutrosTitulos($dateForm, $fluxoConsulta = null)
{
    if (
        !array_key_exists('nf', $dateForm) ||
        !$dateForm['nf']
    ) {
        return collect();
    }

    if (
        array_key_exists('transferencia', $dateForm) &&
        $dateForm['transferencia'] == 'S'
    ) {
        return collect();
    }

    $nfPesquisa = Helper::inteiro($dateForm['nf']);
    $documentoPesquisa = trim($dateForm['nf']);

    $fornecedores = [];

    /*
     * 1. Fornecedor que veio na consulta principal.
     * Exemplo: 1086
     */
    if ($fluxoConsulta && count($fluxoConsulta) > 0) {
        $fornecedoresFluxo = $fluxoConsulta
            ->pluck('CodCli')
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        $fornecedores = array_merge(
            $fornecedores,
            $fornecedoresFluxo
        );
    }

    /*
     * 2. Busca o documento informado diretamente no fluxo,
     * inclusive se estiver baixado.
     *
     * Aqui NÃO deve filtrar DataPagto.
     * Aqui também NÃO deve buscar por Centro Custo aberto,
     * senão traz 94 fornecedores.
     */
    $documentosOrigem = fluxo::where(function ($query) use (
            $nfPesquisa,
            $documentoPesquisa
        ) {
            $query->where('fluxo.NF', $nfPesquisa)
                ->orWhere('fluxo.Doc', $documentoPesquisa)
                ->orWhere('fluxo.Dpl', $documentoPesquisa)
                ->orWhere('fluxo.Dpl', 'like', $documentoPesquisa . '/%');
        })
        ->get([
            'fluxo.Fornecedor',
            'fluxo.Cedente',
            'fluxo.CodCa',
            'fluxo.Desp',
            'fluxo.Tipo',
            'fluxo.NF',
            'fluxo.Dpl',
            'fluxo.Doc',
            'fluxo.DataPagto',
            'fluxo.ValorPagto'
        ]);

    if (count($documentosOrigem) > 0) {
        $fornecedoresDocumento = $documentosOrigem
            ->pluck('Fornecedor')
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        $fornecedores = array_merge(
            $fornecedores,
            $fornecedoresDocumento
        );

        /*
         * Se o sistema usa Cedente para guardar o titular anterior,
         * entra aqui.
         */
        $cedentesDocumento = $documentosOrigem
            ->pluck('Cedente')
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        $fornecedores = array_merge(
            $fornecedores,
            $cedentesDocumento
        );
    }

    /*
     * 3. Se Pessoa foi selecionada na tela,
     * deve obedecer somente ela.
     */
    if (
        array_key_exists('Cli', $dateForm) &&
        ($dateForm['Cli'] || $dateForm['Cli'] == '0')
    ) {
        $fornecedores = [
            Helper::inteiro($dateForm['Cli'])
        ];
    }

    $fornecedores = array_values(
        array_unique($fornecedores)
    );

    if (count($fornecedores) == 0) {
        return collect();
    }

    /*
     * 4. Consulta final.
     *
     * Regra:
     * Fornecedor IN (...)
     * NF <> documento pesquisado
     * DataPagto IS NULL
     * E aplica os filtros da tela.
     */
    $queryOutrosTitulos = fluxo::join(
            'cli',
            'cli.Cod',
            '=',
            'fluxo.Fornecedor'
        )
        ->whereIn(
            'fluxo.Fornecedor',
            $fornecedores
        )
        ->where(
            'fluxo.NF',
            '<>',
            $nfPesquisa
        )
        ->whereNull(
            'fluxo.DataPagto'
        );

    /*
     * Filtro Tipo.
     */
    if (
        array_key_exists('Tipo', $dateForm) &&
        $dateForm['Tipo']
    ) {
        $queryOutrosTitulos->where(
            'fluxo.Tipo',
            $dateForm['Tipo']
        );
    }

    /*
     * Filtro Conta.
     */
    if (
        array_key_exists('Conta', $dateForm) &&
        $dateForm['Conta']
    ) {
        $queryOutrosTitulos->where(
            'fluxo.Desp',
            $dateForm['Conta']
        );
    }

    /*
     * Filtro Centro Custo.
     */
    if (
        array_key_exists('Ca', $dateForm) &&
        $dateForm['Ca']
    ) {
        $queryOutrosTitulos->where(
            'fluxo.CodCa',
            $dateForm['Ca']
        );
    }

    /*
     * Filtro CNPJ.
     */
    if (
        array_key_exists('Cnpj', $dateForm) &&
        $dateForm['Cnpj']
    ) {
        $queryOutrosTitulos->where(
            'cli.Cnpj',
            $dateForm['Cnpj']
        );
    }

    /*
     * Filtro Obs.
     */
    if (
        array_key_exists('Obs', $dateForm) &&
        $dateForm['Obs']
    ) {
        $queryOutrosTitulos->where(
            'fluxo.Obs',
            'like',
            '%' . $dateForm['Obs'] . '%'
        );
    }

    /*
     * Filtro Série.
     */
    if (
        array_key_exists('serie', $dateForm) &&
        $dateForm['serie']
    ) {
        $queryOutrosTitulos->where(
            'fluxo.CodSerie',
            $dateForm['serie']
        );
    }

    /*
     * Filtro Duplicata.
     */
    if (
        array_key_exists('dpl', $dateForm) &&
        $dateForm['dpl']
    ) {
        $queryOutrosTitulos->where(
            'fluxo.Dpl',
            'like',
            $dateForm['dpl'] . '%'
        );
    }

    $titulos = $queryOutrosTitulos
        ->leftJoin(
            'conta',
            'conta.Cod',
            '=',
            'fluxo.Desp'
        )
        ->leftJoin(
            'ca',
            'ca.Cod',
            '=',
            'fluxo.CodCa'
        )
        ->leftJoin(
            'bancos',
            'bancos.Cod',
            '=',
            'fluxo.CodBancoMov'
        )
        ->leftJoin(
            'serie',
            'serie.Cod',
            '=',
            'fluxo.CodSerie'
        )
        ->leftJoin(
            'moedas',
            'moedas.id',
            '=',
            'fluxo.moeda_id'
        )
        ->select([
            'cli.Razao',
            'conta.Conta',
            'ca.Ca',
            'bancos.Banco',
            'serie.Serie',

            'fluxo.N',
            'fluxo.Tipo',
            'fluxo.NF',
            'fluxo.CodSerie',
            'fluxo.Dpl',
            'fluxo.Lanc',
            'fluxo.Doc',
            'fluxo.Valor',
            'fluxo.DataCom',
            'fluxo.DataVenc',
            'fluxo.ValorVenc',
            'fluxo.DataPagto',
            'fluxo.ValorPagto',
            'fluxo.Obs',
            'fluxo.CodBancoMov',
            'fluxo.DataConc',

            'fluxo.Fornecedor as CodCli',
            'fluxo.Desp as CodConta',
            'fluxo.CodCa as CodCa',

            'cli.Cnpj',

            'moedas.moeda',
            'fluxo.valor_convertido',
            'fluxo.valor_cotacao',
            'fluxo.valor_em_cub',

            DB::raw("
                IF(
                    fluxo.ValorPagto > fluxo.Valor,
                    fluxo.ValorPagto - fluxo.Valor,
                    0
                ) AS juros
            "),

            DB::raw("
                IF(
                    fluxo.ValorPagto < fluxo.Valor,
                    fluxo.ValorPagto - fluxo.Valor,
                    0
                ) AS descontos
            "),

            self::sqlVlrMoeda(),
            self::sqlQtdMoeda()
        ])
        ->orderBy('cli.Razao')
        ->orderBy('fluxo.NF')
        ->orderBy('fluxo.DataVenc')
        ->orderBy('fluxo.Dpl')
        ->get();

        return self::aplicaMoedaContratual($titulos);
}

}
