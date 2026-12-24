<?php

namespace App\Http\Controllers\nfc;

use App\Http\Controllers\Controller;
use App\Helpers\Helper;
use App\Models\ca;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\nfc;
use App\Models\clientes;
use App\Models\conta;
use App\Models\empresa;
use App\Models\nfc_itens;
use App\Models\fluxo;
use App\Models\proConversao;
use App\Models\prod;
use App\Models\produto_fornecedor;
use App\Models\produtos;
use App\Models\proGrupo;
use App\Models\und_medida;
use Symfony\Component\Console\Output\Output;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use PHPUnit\TextUI\Help;
use App\Services\Pedido\PedidoRecebimentoService;

Paginator::useBootstrap();

class NfcController extends Controller
{

    public function listAllNfc(Request $request)
    {
        $dateForm = $request->except('_token');

        $filtros = [];
        if ($request->get('dtI')) {
            $filtros[] = ['dt_chegada', '>=', $request->get('dtI')];
        }
        if ($request->get('dtI')) {
            $filtros[] = ['dt_chegada', '<=', $request->get('dtF')];
        }
        if ($request->get('fornecedor')) {
            $filtros[] = ['Razao', 'like', ($request->get('fornecedor') . '%')];
        }
        if ($request->get('Nota')) {
            $filtros[] = ['nr_nota', '=', ($request->get('Nota'))];
        }
        if ($request->get('tipo')) {
            $filtros[] = ['tipo_nota', '=', ($request->get('tipo'))];
        }

        session()->put('dateForm',$dateForm);

        // origem XML e pedido: so consulta nfc_xml se a tabela existir na base ativa
        $temNfcXml = \Illuminate\Support\Facades\Schema::connection(session('base'))->hasTable('nfc_xml');
        $subOrigem = $temNfcXml
            ? "(SELECT (case when count(*) >0 then 'XML' else 'Manual' end) FROM nfc_xml WHERE nfc_xml.id_nfc = nfc.Id) AS origem"
            : "'Manual' AS origem";
        $subPedido = "COALESCE((SELECT p.nr_pedido FROM pedido p WHERE p.id = nfc.pedido_id), (SELECT p2.nr_pedido FROM nfc_itens i2 JOIN pedido p2 ON p2.id = i2.pedido_id WHERE i2.id_nfc = nfc.Id LIMIT 1)) AS nr_pedido";

        // indicadores reais, com os mesmos filtros da listagem
        $baseStats = nfc::where($filtros)->leftJoin('cli', 'cli.Cod', '=', 'nfc.id_fornecedor');
        $stats = [
            'notas'      => (clone $baseStats)->count(),
            'valor'      => (float) (clone $baseStats)->sum(DB::raw('COALESCE(nfc.vl_total,0) + COALESCE(nfc.vl_despesas,0) - COALESCE(nfc.vl_desconto,0)')),
            'xml'        => $temNfcXml ? (clone $baseStats)->whereExists(function ($q) {
                                $q->select(DB::raw(1))->from('nfc_xml')->whereColumn('nfc_xml.id_nfc', 'nfc.Id');
                            })->count() : 0,
            'sem_pedido' => (clone $baseStats)->whereNull('nfc.pedido_id')->whereNotExists(function ($q) {
                                $q->select(DB::raw(1))->from('nfc_itens')->whereColumn('nfc_itens.id_nfc', 'nfc.Id')->whereNotNull('nfc_itens.pedido_id');
                            })->count(),
        ];

        $nfcs = nfc::where($filtros)
            ->select(
                'nfc.Id',
                'nfc.id_fornecedor',
                'nfc.dt_emissao',
                'nfc.dt_chegada',
                'nfc.nr_nota',
                'nfc.vl_despesas',
                'nfc.vl_desconto',
                'nfc.vl_total',
                'nfc.id_centro_custo',
                'nfc.id_conta',
                'nfc.tipo_nota',
                'Cli.Razao',
                DB::raw("(SELECT (case when count(*) >0 then 'S' else 'N' end) FROM fluxo WHERE fluxo.Fornecedor = nfc.id_fornecedor AND fluxo.NF = nfc.nr_nota AND DataPagto IS NOT null ) AS Baixa"),
                DB::raw($subOrigem),
                DB::raw($subPedido)
            )
            ->leftJoin('cli', 'cli.Cod', '=', 'nfc.id_fornecedor')
            ->orderBy('dt_chegada', 'DESC')
            ->Paginate(5);
        return view('nfc.listAllNfc', compact('nfcs','dateForm','stats'));
    }

    public function formAddNfc()
    {
        $sql_clientes = "SELECT N,Cod,Razao FROM cli WHERE Forn = -1 order by Razao";
        $nomeFors = DB::connection(session('base'))->select($sql_clientes);
        $fornecedores = [];
        foreach ($nomeFors as $nomeFor) {
            $fornecedores[] = array(
                'Cod'    => $nomeFor->Cod,
                'Razao'  => strtoupper($nomeFor->Razao)
            );
        }

        $sql_cc = "SELECT Cod,Ca FROM ca order by Ca";
        $nomeCas = DB::connection(session('base'))->select($sql_cc);
        $Cas = [];
        foreach ($nomeCas as $nomeCa) {
            $Cas[] = array(
                'Cod'    => $nomeCa->Cod,
                'Ca'  => strtoupper($nomeCa->Ca)
            );
        }

        $sql_desp = "SELECT Cod, ltrim(rtrim(Conta)) Conta FROM conta order by Conta";
        $nomeContas = DB::connection(session('base'))->select($sql_desp);
        $Contas = [];
        foreach ($nomeContas as $nomeConta) {
            $Contas[] = array(
                'Cod'    => $nomeConta->Cod,
                'Conta'  => strtoupper($nomeConta->Conta)
            );
        }

        $sql_produto = "SELECT Id,descricao, und FROM prod order by descricao";
        $nomeProdutos = DB::connection(session('base'))->select($sql_produto);
        $Produtos = [];
        foreach ($nomeProdutos as $nomeProduto) {
            $Produtos[] = array(
                'Id'    => $nomeProduto->Id,
                'Produto'  => strtoupper($nomeProduto->descricao)
            );
        }

        $Cod            = '';
        $nf_nr          = '';
        $dt_emissa      = date('Y-m-d');
        $Vlr            = 0;
        $Vlr_desconto   = 0;
        $pro_cod        = [];
        $pro_cod_xml    = [];
        $produto        = [];
        $und            = [];
        $qtd            = [];
        $unt            = [];
        $total          = [];
        $nDup           = [];
        $dVenc          = [];
        $vDup           = [];

        $und_medida = und_medida::orderBy('descricao')->get();
        $proGrupo = proGrupo::orderBy('gru_des')->get();

        return view('nfc.addNfc', compact('fornecedores', 'Cas', 'Contas', 'proGrupo', 'Produtos', 'und_medida', 'nf_nr', 'dt_emissa', 'Vlr', 'Vlr_desconto', 'Cod', 'pro_cod', 'pro_cod_xml', 'produto', 'und', 'qtd', 'unt', 'total', 'nDup', 'dVenc', 'vDup'));
    }

    public function consultaNotaCompra(Request $request)
    {
        $fornecedor = $request->fornecedor;
        $nota = $request->nota;
        $consulta = nfc::where('id_fornecedor', $fornecedor)->where('nr_nota', $nota)->get();
        $wordCount = $consulta->count();
        return response()->json($wordCount);
    }

    public function  stroreNfc(Request $request)
    {
        // vinculo item da nota x item do pedido: valida ANTES de gravar qualquer coisa (saldo, produto, fornecedor, justificativa)
        $vinculoPedido = app(PedidoRecebimentoService::class)->validarRequisicao($request);
        if ($vinculoPedido['erros']) {
            return response()->json(['erro' => 1, 'erros' => $vinculoPedido['erros']], 422);
        }
        // DB::beginTransaction();
        $erro = 0;
        $vlrDespesas        = $request->vlrDespesas;
        $vlrDesconto        = $request->vlrDesconto;
        $fornecedor         = $request->fornecedor;
        $dtEmissao          = $request->dtEmissao;
        $nrNota             = $request->nrNota;
        $Ca                 = $request->Ca;
        $Conta              = $request->Conta;
        $Lanc               = $request->nr_serie;

        try {
            $nfc = new nfc();
            $nfc->id_fornecedor        = $fornecedor;
            $nfc->dt_emissao        = $dtEmissao;
            $nfc->dt_chegada        = $request->dtChegada;
            $nfc->nr_nota            = $nrNota;
            $nfc->nr_serie            = $request->nr_serie;
            $nfc->vl_despesas        = $vlrDespesas;
            $nfc->vl_desconto       = $vlrDesconto;
            $nfc->vl_total          = $request->vlrTotalNf;
            $nfc->id_centro_custo   = $Ca;
            $nfc->id_conta          = $Conta;
            $nfc->tipo_nota         = 'Compra';

            $nfc->save();
            $nfc_id                 = $nfc->Id;
        } catch (\Exception $e) {
            $erro = 1;
            echo response()->json($e);
        }
        foreach ($request->Produto as $key => $Produtos) {

            $total              = $request->vlrTotalNf;
            $total              = $total - $vlrDesconto;
            $TotalItem          = $request->total[$key];
            $perc               = $TotalItem / $total;
            $vl_despesa_rateada = $vlrDespesas * $perc;
            $vl_desconto_item   = $vlrDesconto * $perc;
            $vl_custo_operacao  = $TotalItem + $vl_despesa_rateada - $vl_desconto_item;

            $qtd = $request->qtd[$key];
            $qtdXml = $request->qtdXml[$key];

            if ($qtd <= 0) {
                $qtd = $qtdXml;
            };

            try {
                $nfc_itens = new nfc_itens();
                $nfc_itens->id_nfc              = $nfc_id;
                $nfc_itens->id_prod              = $Produtos;
                $nfc_itens->und                 = $request->und[$key];
                $nfc_itens->qtd                 = $qtd;

                $nfc_itens->vl_unt                 = $request->vl_unt[$key];
                $nfc_itens->vl_total             = $request->total[$key];
                $nfc_itens->vl_despesa_rateada  = $vl_despesa_rateada;
                $nfc_itens->vl_desconto_item    = $vl_desconto_item;
                $nfc_itens->vl_custo_operacao   = $vl_custo_operacao;
                $nfc_itens->id_centro_custo     = $request->Ca;

                $nfc_itens->und_xml             = $request->UndNota[$key];
                $nfc_itens->qtd_xml             = $qtdXml;
                $nfc_itens->conversor             = $request->conversor[$key];

                $nfc_itens->save();
            } catch (\Exception $e) {
                $erro = 1;
                dd($e);
            }
        }
        $Tipo   = 'DÉBITO';
        $CodSerie = '1';

        /***********************obs***********************************/
        $sql = "
        SELECT
            prod.descricao,
            nfc_itens.und,
            nfc_itens.qtd
        FROM nfc
        LEFT JOIN nfc_itens  ON nfc_itens.id_nfc = nfc.Id
        LEFT JOIN prod ON  prod.Id = nfc_itens.id_prod
        WHERE id_nfc = $nfc_id
        ";
        $Obs = '';
        $hists = DB::connection(session('base'))->select($sql);
        foreach ($hists as $hist) {
            $Obs .= $hist->qtd . ' ' . $hist->und . ' de ' . $hist->descricao . " \n";
        };


        $Obs = substr($Obs, 0, 199);
        /*************************************************************/

        foreach ($request->vencimento as $key => $vencimentos) {
            try {
                if ($request->obsDpl[$key]) {
                    $Obs = $request->obsDpl[$key];
                };

                $valorDpl = $request->valorDpl[$key] * -1;
                $fluxo = new fluxo();
                $fluxo->id_nfc        = $nfc_id;
                $fluxo->NF            = $nrNota;
                $fluxo->Dpl            = $request->dpl[$key];
                $fluxo->Fornecedor    = $fornecedor;
                $fluxo->Desp        = $Conta;
                $fluxo->Valor        = $valorDpl;
                $fluxo->DataCom     = $dtEmissao;
                $fluxo->DataVenc    = $vencimentos;
                $fluxo->CodCa       = $Ca;
                $fluxo->Obs         = $Obs;
                $fluxo->Lanc        = $Lanc;
                $fluxo->Tipo        = $Tipo;
                $fluxo->CodSerie    = $CodSerie;
                $fluxo->save();
            } catch (\Exception $e) {
                $erro = 1;
                echo response()->json($e);
            }
            /***********baixa provisão******************/
            $valorDpl = $request->valorDpl[$key];
            $partes = explode("-", $vencimentos);
            $mes = $partes[1];
            $ano = $partes[0];
            $vlrProvisao = 0;

            $sql_Provisao = "
                        SELECT
                            ValorVenc
                        FROM fluxo
                        WHERE Desp = $Conta
                        AND codCa = $Ca
                        AND year(DataVencBaixa) = $ano
                        AND month(DataVencBaixa) = $mes
                        AND Fornecedor IS NULL
                        ";

            $valor_Provisao = DB::connection(session('base'))->select($sql_Provisao);
            foreach ($valor_Provisao as $x) {
                $vlrProvisao = $x->ValorVenc;
            }

            if ($vlrProvisao < 0) {
                $vlr_baixar = $vlrProvisao + $valorDpl;
                if ($vlr_baixar > 0) {
                    $vlr_baixar = 0;
                };
                $sql_upd_provisao = "
                    UPDATE fluxo
                        SET ValorVenc = $vlr_baixar
                    WHERE Desp = $Conta
                    AND codCa = $Ca
                    AND year(DataVencBaixa) = $ano
                    AND month(DataVencBaixa) = $mes
                    AND Fornecedor IS NULL
                ";

                try {
                    DB::update($sql_upd_provisao);
                } catch (\Exception $e) {
                    echo response()->json($e);
                    $vlrProvisao = 0;
                }
            }
        }

        if ($erro == 0 && !empty($vinculoPedido['links'])) {
            try {
                app(PedidoRecebimentoService::class)->aplicarRequisicao($nfc_id, $request);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return response()->json($erro);
        echo response()->json($erro);
        if ($erro == 0) {
            // DB::commit();
        } else {
            // DB::rollBack();
            $sql_delete = "DELETE FROM nfc WHERE Id =$nfc_id";
            DB::connection(session('base'))->select($sql_delete);
            $sql_delete = "DELETE FROM nfc_itens WHERE id_nfc =$nfc_id";
            DB::connection(session('base'))->select($sql_delete);
            $sql_delete = "DELETE FROM fluxo WHERE id_nfc =$nfc_id";
            DB::connection(session('base'))->select($sql_delete);
        }
    }
    public function formEditNfc($idNfc)
    {
        $sql_clientes = "SELECT N,Cod,Razao FROM cli order by Razao";
        $nomeFors = DB::connection(session('base'))->select($sql_clientes);
        $fornecedores = [];
        foreach ($nomeFors as $nomeFor) {
            $fornecedores[] = array(
                'Cod'    => $nomeFor->Cod,
                'Razao'  => strtoupper($nomeFor->Razao)
            );
        }

        $sql_cc = "SELECT Cod,Ca FROM ca order by Ca";
        $nomeCas = DB::connection(session('base'))->select($sql_cc);
        $Cas = [];
        foreach ($nomeCas as $nomeCa) {
            $Cas[] = array(
                'Cod'    => $nomeCa->Cod,
                'Ca'  => strtoupper($nomeCa->Ca)
            );
        }

        $sql_desp = "SELECT Cod, ltrim(rtrim(Conta)) Conta FROM conta order by Conta";
        $nomeContas = DB::connection(session('base'))->select($sql_desp);
        $Contas = [];
        foreach ($nomeContas as $nomeConta) {
            $Contas[] = array(
                'Cod'    => $nomeConta->Cod,
                'Conta'  => strtoupper($nomeConta->Conta)
            );
        }

        $sql_produto = "SELECT Id,descricao, und FROM prod order by descricao";
        $nomeProdutos = DB::connection(session('base'))->select($sql_produto);
        $Produtos = [];
        foreach ($nomeProdutos as $nomeProduto) {
            $Produtos[] = array(
                'Id'    => $nomeProduto->Id,
                'Produto'  => strtoupper($nomeProduto->descricao)
            );
        }


        /****************** buscando os itens e jogando para um array ******************************************************/
        $nfcItens  = nfc_itens::leftJoin('prod', 'prod.Id', 'id_prod')
            ->where('id_nfc', '=', $idNfc)
            ->orderBy('nfc_itens.id', 'ASC')
            ->get();
        $nfcItensCadastrados = [];
        foreach ($nfcItens as $nfcItem) {
            $nfcItensCadastrados[] = array(
                'id_nfc'            => $nfcItem->id_nfc,
                'id_produto'        => $nfcItem->id_prod,
                'und'               => $nfcItem->und,
                'qtd'               => $nfcItem->qtd,
                'vl_unt'            => $nfcItem->vl_unt,
                'total'             => $nfcItem->vl_total,
                'produto'           => $nfcItem->descricao,
                'und_xml'           => $nfcItem->und_xml,
                'qtd_xml'           => $nfcItem->qtd_xml,
                'conversor'         => $nfcItem->conversor,
                'pedido_item_id'    => $nfcItem->pedido_item_id,
                'pedido_id'         => $nfcItem->pedido_id
            );
        };
        /****************** buscando os itens e jogando para um array ******************************************************/
        $fluxo  = fluxo::where('id_nfc', '=', $idNfc)->orderBy('N', 'ASC')->get();
        $ContasPagar = [];
        foreach ($fluxo as $ContaPagar) {
            $VlrDpl = $ContaPagar->Valor;
            if ($VlrDpl <= 0) {
                $VlrDpl = $VlrDpl * -1;
            };
            $ContasPagar[] = array(
                'Vencimento'    => $ContaPagar->DataVenc,
                'Dpl'           => $ContaPagar->Dpl,
                'VlrDpl'        => $VlrDpl,
                'Obs'           => $ContaPagar->Obs
            );
        };
        /*************************cabeçalho da nota *************************************************************************/
        $nfc = nfc::where('Id', '=', $idNfc)->first();

        return view('nfc.editNfc', compact('nfc', 'fornecedores', 'Cas', 'Contas', 'Produtos', 'nfcItensCadastrados', 'ContasPagar'));
    }

    public function edit($idNfc, Request $request)
    {
        $pedidoSvc = app(PedidoRecebimentoService::class);
        $vinculoPedido = $pedidoSvc->validarRequisicao($request, (int) $idNfc);
        if ($vinculoPedido['erros']) {
            return response()->json(['erro' => 1, 'erros' => $vinculoPedido['erros']], 422);
        }
        $pedidosAnteriores = $pedidoSvc->pedidosDaNota((int) $idNfc);
        // dd($request);
        $vlrDespesas        = $request->vlrDespesas;
        $vlrDesconto        = $request->vlrDesconto;
        $fornecedor         = $request->fornecedor;
        $dtEmissao          = $request->dtEmissao;
        $nrNota             = $request->nrNota;
        $Ca                 = $request->Ca;
        $Conta              = $request->Conta;

        $Lanc               = $request->nr_serie;

        $nfc = nfc::find($idNfc);
        $nfc->id_fornecedor        = $fornecedor;
        $nfc->dt_emissao        = $dtEmissao;
        $nfc->dt_chegada        = $request->dtChegada;
        $nfc->nr_nota            = $nrNota;
        $nfc->nr_serie            = $request->nr_serie;
        $nfc->vl_despesas        = $vlrDespesas;
        $nfc->vl_desconto       = $vlrDesconto;
        $nfc->vl_total          = $request->vlrTotalNf;
        $nfc->id_centro_custo   = $Ca;
        $nfc->id_conta          = $Conta;

        $nfc->save();
        $nfc_id               = $nfc->Id;

        $nfc->nfcItens()->delete(); // elimina todos os itens relacionados  conforme public function reservasProjetos() do model Reservas
        $nfc->fluxo()->delete(); // elimina todos os itens relacionados  conforme public function fluxo() do model nfc

        foreach ($request->Produto as $key => $Produtos) {

            $total              = $request->vlrTotalNf;
            $total              = $total - $vlrDesconto;
            $TotalItem          = $request->total[$key];
            $perc               = $TotalItem / $total;
            $vl_despesa_rateada = $vlrDespesas * $perc;
            $vl_desconto_item   = $vlrDesconto * $perc;
            $vl_custo_operacao  = $TotalItem + $vl_despesa_rateada - $vl_desconto_item;

            $nfc_itens = new nfc_itens();
            $nfc_itens->id_nfc              = $nfc_id;
            $nfc_itens->id_prod              = $Produtos;
            $nfc_itens->und                 = $request->und[$key];
            $nfc_itens->qtd                 = $request->qtd[$key];
            $nfc_itens->vl_unt                 = $request->vl_unt[$key];
            $nfc_itens->vl_total             = $request->total[$key];
            $nfc_itens->vl_despesa_rateada  = $vl_despesa_rateada;
            $nfc_itens->vl_desconto_item    = $vl_desconto_item;
            $nfc_itens->vl_custo_operacao   = $vl_custo_operacao;
            $nfc_itens->id_centro_custo     = $request->Ca;
            $nfc_itens->und_xml             = ($request->UndNota[$key]) ? $request->UndNota[$key] : $request->und[$key];
            $nfc_itens->qtd_xml             = ($request->qtdXml[$key]) ? $request->qtdXml[$key] : $request->qtd[$key];
            $nfc_itens->conversor             = ($request->conversor[$key]) ? $request->conversor[$key] : 1;

            $nfc_itens->save();
        }
        $Tipo   = 'DÉBITO';
        $CodSerie = '1';

        /***********************obs***********************************/
        $sql = "
        SELECT
            prod.descricao,
            nfc_itens.und,
            nfc_itens.qtd
        FROM nfc
        LEFT JOIN nfc_itens  ON nfc_itens.id_nfc = nfc.Id
        LEFT JOIN prod ON  prod.Id = nfc_itens.id_prod
        WHERE id_nfc = $nfc_id
        ";
        $Obs = '';
        $hists = DB::connection(session('base'))->select($sql);
        foreach ($hists as $hist) {
            $Obs .= '->' . $hist->qtd . ' ' . $hist->und . ' de ' . $hist->descricao . " /n";
        };


        $Obs = substr($Obs, 0, 199);
        /*************************************************************/

        foreach ($request->vencimento as $key => $vencimentos) {
            if ($request->obsDpl[$key]) {
                $Obs = $request->obsDpl[$key];
            };

            $valorDpl = $request->valorDpl[$key] * -1;
            $fluxo = new fluxo();
            $fluxo->id_nfc        = $nfc_id;
            $fluxo->NF            = $nrNota;
            $fluxo->NF            = $nrNota;
            $fluxo->Dpl            = $request->dpl[$key];
            $fluxo->Fornecedor    = $fornecedor;
            $fluxo->Desp        = $Conta;
            $fluxo->Valor        = $valorDpl;
            $fluxo->DataCom        = $dtEmissao;
            $fluxo->DataVenc    = $vencimentos;
            $fluxo->CodCa        = $Ca;
            $fluxo->Obs            = $Obs;
            $fluxo->Lanc        = $Lanc;
            $fluxo->Tipo        = $Tipo;
            $fluxo->CodSerie    = $CodSerie;

            $fluxo->save();
        }
        $erro = 0;
        try {
            if (!empty($vinculoPedido['links']) || $pedidosAnteriores) {
                $pedidoSvc->aplicarRequisicao((int) $idNfc, $request, $pedidosAnteriores);
            }
        } catch (\Throwable $e) {
            report($e);
        }
        echo $erro;
    }

    public function ConsultaProduto(Request $request)
    {
        $ProdutoId = $request->ProdutoId;
        $sql = "
            SELECT
                prod.descricao
                ,prod.und
                ,nfc_itens.vl_unt
                ,nfc.dt_chegada
            FROM prod
            LEFT JOIN nfc_itens ON nfc_itens.id_prod = prod.Id
            LEFT JOIN  nfc ON  nfc.Id = nfc_itens.id_nfc

            WHERE prod.Id = $ProdutoId

            ORDER BY nfc.dt_chegada DESC

            LIMIT 1
        ";
        $Prods = DB::connection(session('base'))->select($sql);
        // dd($sql);
        $produto = [];
        foreach ($Prods as $Prod) {
            $produto[] = array(
                'Produto'   => strtoupper($Prod->descricao),
                'und'       => strtoupper($Prod->und),
                'vl_unt'    => strtoupper($Prod->vl_unt)
            );
        }

        return $produto;
    }
    public function ConsultaTodosProduto(Request $request)
    {
        $Prods = prod::orderBy('descricao')->get();
        $produto = [];
        foreach ($Prods as $Prod) {
            $produto[] = array(
                'Id'   => strtoupper($Prod->Id),
                'Produto'   => strtoupper($Prod->descricao),
            );
        }

        return $produto;
    }
    public function destroy(Request $request)
    {
        $id = $request->id;
        $fluxo = fluxo::where('id_nfc',$id)->whereNotNull('DataPagto')->count();

        if($fluxo>0){
        return response()->json([
                'message'   => 'Erro',
                'title'     => 'Error',
                'type'      => 'error',
                'acao'      => 'atualizar',
                'html'      => 'Nota com registro de pagamento!',
                'timer'     => 3500
            ], 200);
        }else{
            $pedidoSvc = app(PedidoRecebimentoService::class);
            $pedidosDaNota = $pedidoSvc->pedidosDaNota((int) $id);
            $nrNotaExcluida = (string) (nfc::where('id', $id)->value('nr_nota'));
            fluxo::where('id_nfc',$id)->delete();
            nfc_itens::where('id_nfc', $id)->delete();
            nfc::where('id', $id)->delete();
            try {
                $pedidoSvc->aoExcluirNota((int) $id, $pedidosDaNota, $nrNotaExcluida);
            } catch (\Throwable $e) {
                report($e);
            }
            return response()->json([
                    'message'   => 'Success',
                    'title'     => 'Success',
                    'type'      => 'success',
                    'acao'      => 'atualizar',
                    'html'      => 'Cadastro Eliminado!',
                    'timer'     => 500
                ], 200);

        }

    }

    public function autorizacaoPdf($nf, $codFor)
    {
        $dadosFluxo  = fluxo::where('NF', '=', $nf)
            ->leftJoin('Ca', 'ca.Cod', '=', 'fluxo.CodCa')
            ->where('Fornecedor', '=', $codFor)
            ->select(
                'NF',
                'Dpl',
                'Razao',
                'DataCom',
                'DataVenc',
                'Valor',
                'fluxo.Obs',
                'Fornecedor',
                'fluxo.N',
                'ca.Ca'
            )
            ->leftJoin('cli', 'cli.Cod', '=', 'Fornecedor')
            ->orderby('DataVenc')
            ->get();
        $fileName = 'teste.pdf';
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left'   => 15,
            'margin_rigth'  => 10,
            'margin_top'    => 5,
            'margin_bottom' => 5,
            'margin_header' => 0,
            'margin_footer' => 0
        ]);

        $html = view('nfc.autorizacaoPdf', compact('dadosFluxo'));
        $html->render();
        $mpdf->AddPage('P');
        $mpdf->WriteHTML($html);
        $mpdf->Output($fileName, 'I');
    }

    public function autorizacaoPdfData($dataI, $dataF)
    {
        ini_set("pcre.backtrack_limit", "5000000");
        $dataI = $dataI . ' 00:00:00';
        $dataF = $dataF . ' 23:59:59';
        // dd($dataI,$dataF);
        $dadosFluxo  = fluxo::leftJoin('nfc', 'nfc.Id', 'fluxo.id_nfc')
            ->leftJoin('cli', 'cli.Cod', '=', 'Fornecedor')
            ->leftJoin('Ca', 'ca.Cod', '=', 'fluxo.CodCa')
            ->where('nfc.created_at', '>=', $dataI)
            ->where('nfc.created_at', '<=', $dataF)
            ->where('Tipo', 'DÉBITO')
            ->where('NF', '>', 0)
            ->select(
                'NF',
                'Dpl',
                'Razao',
                'DataCom',
                'DataVenc',
                'Valor',
                'fluxo.Obs',
                'Fornecedor',
                'fluxo.N',
                'ca.Ca'
            )
            ->orderBy('cli.Razao')
            ->orderby('DataVenc')
            ->get();

        // dd($dadosFluxo);
        if ($dadosFluxo) {
            $fileName = 'autorizacao.pdf';
            $mpdf = new \Mpdf\Mpdf([
                'format' => 'A4',
                'margin_left'   => 15,
                'margin_rigth'  => 10,
                'margin_top'    => 5,
                'margin_bottom' => 5,
                'margin_header' => 0,
                'margin_footer' => 0
            ]);

            $html = view('nfc.autorizacaoPdf', compact('dadosFluxo'));
            $html->render();
            $mpdf->AddPage('P');
            $mpdf->WriteHTML($html);
            $mpdf->Output($fileName, 'I');
        }
    }

    public function consultaProdutoModal(Request $request)
    {
        $prod = $request->produto;
        // somente a base da empresa ativa, com parametro (sem concatenar o texto digitado)
        $produto = DB::connection(session('base'))->select("SELECT Id, descricao, und FROM prod WHERE descricao LIKE ? ORDER BY descricao LIMIT 200", [$prod . '%']);
        return response()->json($produto);
    }

    public function consultaUndModal(Request $request)
    {
        $ProdutoId = $request->ProdutoId;
        $undProduto = proConversao::where('id_prod', $ProdutoId)->get();
        return response()->json($undProduto);
    }


    public function listAllNfcItem(Request $request)
    {
        $dateForm = $request->except('_token');

        $request->get('dtI') ? $filtroDtI = $request->get('dtI') : $filtroDtI = date('Y-m-d');
        $request->get('dtF') ? $filtroDtF = $request->get('dtF') : $filtroDtF = date('Y-m-d');
        $filtroProduto = $request->get('produto');
        $filtroFornecedor = $request->get('fornecedor');
        $filtroCC = $request->get('cc');
        $filtroNota = $request->get('Nota');

        $filtros = [];
        $filtros[] = ['dt_chegada', '>=', $filtroDtI];
        $filtros[] = ['dt_chegada', '<=', $filtroDtF];

        $dataI = $filtroDtI;
        $dataF = $filtroDtF;

        $fornecedor = '';
        if ($request->get('fornecedor')) {
            $filtros[] = ['Razao', 'like', ('%' . $request->get('fornecedor') . '%')];
            $fornecedor = '%' . $request->get('fornecedor') . '%';
            $fornecedor = "AND Cli.Razao LIKE '$fornecedor'";
        }

        $nota = '';
        if ($request->get('Nota')) {
            $filtros[] = ['nr_nota', '=', ($request->get('Nota'))];
            $nota  = '%' . $request->get('Nota') . '%';
            $nota = "AND nfc.nr_nota = '$nota' ";
        }
        $produto = '';
        if ($request->get('produto')) {
            $filtros[] = ['prod.descricao', 'like', ('%' . $request->get('produto') . '%')];
            $produto = '%' . $request->get('produto') . '%';
            $produto = "AND prod.descricao LIKE '$produto'";
        }

        $cc = '';
        if ($request->get('cc')) {
            $filtros[] = ['Ca', 'like', ('%' . $request->get('cc') . '%')];
            $cc = '%' . $request->get('cc') . '%';
            $cc = "AND ca.Ca LIKE '$cc'";
        }
        // DB::connection()->enableQueryLog();
        $itens = nfc::select([
            'id_prod',
            'descricao',
            'ca.Ca',
            'nr_nota',
            'Conta',
            'Razao',
            'dt_chegada',
            'qtd',
            'nfc_itens.und',
            'vl_unt',
            DB::raw('qtd * vl_unt as total'),
            'vl_despesa_rateada',
            'vl_custo_operacao',
            'tipo_nota'
        ])
            ->leftJoin('nfc_itens', 'id_nfc', '=', 'nfc.id')
            ->leftJoin('prod', 'prod.id', '=', 'nfc_itens.id_prod')
            ->leftJoin('cli', 'cli.Cod', '=', 'nfc.id_fornecedor')
            ->leftJoin('ca', 'ca.Cod', '=', 'nfc.id_centro_custo')
            ->leftJoin('conta', 'conta.Cod', '=', 'id_conta')
            ->where($filtros)
            ->where('tipo_nota','Compra')
            ->orderBy('dt_chegada', 'desc')
            ->orderBy('Razao')
            ->orderBy('prod.descricao')
            ->get();
        // $queries = DB::getQueryLog();
        // dd($queries);

        $sql_agrupado = "
            SELECT
                descricao
                ,SUM(coalesce(nfc_itens.qtd,1)) qtd
                ,SUM(coalesce(nfc_itens.vl_total,0)) vl_total
                ,SUM(vl_despesa_rateada) desp
                ,SUM(vl_custo_operacao) custo_operacao

            FROM nfc
            LEFT JOIN nfc_itens ON nfc_itens.id_nfc = nfc.Id
            LEFT JOIN prod ON prod.Id = nfc_itens.id_prod
            LEFT JOIN cli ON cli.N = nfc.id_fornecedor
            LEFT JOIN ca on ca.Cod = nfc.id_centro_custo
            WHERE 1=1
            and tipo_nota ='Compra'
            AND dt_chegada BETWEEN '$dataI' AND '$dataF'
            $produto
            $nota
            $fornecedor
            $cc
            GROUP BY descricao
        ";
        $agrupados = DB::connection(session('base'))->select($sql_agrupado);

        return view('nfc.listAllNfcItem', compact('itens', 'agrupados', 'filtroDtI', 'filtroDtF', 'filtroProduto', 'filtroFornecedor', 'filtroCC', 'filtroNota', 'filtroProduto'));
    }


    public function uploadXml()
    {
        return view('nfc.uploadXml');
    }

    public function uploadDoc(request $request)
    {
        $nome = $request->file('arquivo')->getClientOriginalName();
        $request->file('arquivo')->storeAs('xml', $nome);
        return redirect()->route('nfc.importaXml', ['xml' => $nome]);
    }

    public function importaXML($xml)
    {
        // $xml ='42230110792559000155550010000191011398514570-NFe.xml';
        $dados = Helper::xmlNfe($xml);

        $Cnpj = $dados['Cnpj'];
        $Cnpj_raiz = substr($Cnpj, 0, 10);
        $Cod        = clientes::where('Cnpj', 'like', $Cnpj_raiz . '%')->first(['Cod']);
        if ($Cod) {
            $Cod = $Cod->Cod;
        };
        $pro_cod_vincular = [];

        $nf_nr      = $dados['nf_nr'];
        $dt_emissa  = $dados['dt_emissa'];
        $Vlr        = $dados['Vlr'];
        $Vlr_desconto  = $dados['Vlr_desconto'];
        $Razao      = $dados['Razao'];
        $Nome       = $dados['Nome'];
        $Ender      = $dados['Ender'];
        $Bairro     = $dados['Bairro'];
        $Mun        = $dados['Mun'];
        $Uf         = $dados['Uf'];
        $Cep        = $dados['Cep'];
        $Ie         = $dados['Ie'];
        $Fone       = $dados['Fone'];
        $Cli        = -1;

        if (!$Cod) //caso não localise o cadastro do cliente/fornecedor vai cadastrar com os dados do xml
        {
            $Cod  = clientes::max('Cod') + 1;
            $this->cadastrarFornecedorXml($Cod, $Razao, $Nome, $Ender, $Bairro, $Mun, $Uf, $Cep, $Cnpj, $Ie, $Fone, $Cli);
        }

        foreach ($dados['pro_cod_xml'] as $key => $item) {
            $codigo_fornecedor = $dados['pro_cod_xml'][$key];
            $pro_cod_xml[] = $dados['pro_cod_xml'][$key];
            $pro_cod[]  = $this->consultaProdutoForncedor($codigo_fornecedor, $Cod);
            $pro_cod1   = $this->consultaProdutoForncedor($codigo_fornecedor, $Cod);
            $produto[]  = $dados['produto'][$key];
            $undXml[]      = $dados['und'][$key];
            $qtdXml[]      = $dados['qtd'][$key];
            $unt[]      = $dados['unt'][$key];
            $total[]    = $dados['total'][$key];

            $undPro = prod::find($pro_cod1);
            $conversao = '';
            if ($undPro) {
                $und[]      = $undPro['und'];
                $conversao = proConversao::where('id_prod', $pro_cod1)->where('und', $undPro['und'])->first();
            } else {
                $und[] = '';
            }

            if ($conversao) {
                $fator = $conversao->fator;
                $operador = $conversao->operador;

                if ($operador == "*") {
                    $qtd[]      = $dados['qtd'][$key] * $fator;
                } elseif ($operador == "/") {
                    $qtd[]      = $dados['qtd'][$key] / $fator;
                };
            } else {
                $qtd[] = 0;
            }

            // dd($fator,$operador,$qtd);
        }

        foreach ($dados['nDup'] as $key => $item) {
            $nDup[]     = $dados['nDup'][$key];
            $dVenc[]    = $dados['dVenc'][$key];
            $vDup[]     = $dados['vDup'][$key];
        }
        // dd($dados);

        $fornecedores = clientes::where('Forn', -1)->get(['Cod', 'Razao']);
        $Cas = ca::orderBy('Ca')->get(['Cod', 'Ca']);
        $Contas = conta::OrderBy('Conta')->get(['Cod', 'Conta']);
        $Produtos = produtos::OrderBy('descricao')->get(['Id', 'descricao']);
        $und_medida = und_medida::orderBy('descricao')->get();
        $proGrupo = proGrupo::orderBy('gru_des')->get();
        return view('nfc.addNfc', compact('fornecedores', 'Cas', 'Contas', 'Produtos', 'nf_nr', 'dt_emissa', 'Vlr', 'Vlr_desconto', 'Cod', 'pro_cod', 'pro_cod_xml', 'produto', 'conversao', 'qtdXml', 'undXml', 'und', 'qtd', 'unt', 'total', 'nDup', 'dVenc', 'vDup', 'und_medida', 'proGrupo'));
    }

    public function consultaProdutoForncedor($codigo_fornecedor, $Cod)
    {
        $produto_fornecedor = produto_fornecedor::where('fornecedor_id', $Cod)
            ->where('codigo_fornecedor', $codigo_fornecedor)
            ->first();
        if ($produto_fornecedor) {
            return $produto_fornecedor->produto_id;
        } else {
            return 'error';
        }
    }

    public function cadastrarFornecedorXml($Cod, $Razao, $Nome, $Ender, $Bairro, $Mun, $Uf, $Cep, $Cnpj, $Ie, $Fone, $Cli)
    {
        try {
            $cliente = new clientes([
                'Cod'        => $Cod,
                'Razao'    => $Razao,
                'Nome'        => $Nome,
                'Ender'    => $Ender,
                'Bairro'    => $Bairro,
                'Mun'        => $Mun,
                'Uf'        => $Uf,
                'Cep'        => $Cep,
                'Cnpj'     => $Cnpj,
                'Ie'        => $Ie,
                'Fone'        => $Fone,
                'Forn'        => $Cli

            ]);
            // dd($cliente);
            $cliente->save();
        } catch (\Exception $e) {
        }
    }

    public function ConsultaProdutoFornecedor(Request $request)
    {
        $fornecedor_id = $request->codfor;
        $ProdutoId = $request->ProdutoId;
        $pro_cod_xml = $request->pro_cod_xml;

        produto_fornecedor::where('fornecedor_id', $fornecedor_id)->where('codigo_fornecedor', $pro_cod_xml)->delete();

        $produtoFornecedor = new produto_fornecedor();
        $produtoFornecedor->fornecedor_id = $fornecedor_id;
        $produtoFornecedor->produto_id = $ProdutoId;
        $produtoFornecedor->codigo_fornecedor = $pro_cod_xml;
        $produtoFornecedor->save();
    }

    public function conversaoPrdNf(Request $request)
    {
        try {
            $undConversar = new proConversao([
                "id_prod"       => $request->id_prod,
                "und"          => $request->und,
                "fator"        => $request->fator,
                "operador"     => $request->operador
            ]);

            $undConversar->save();
        } catch (\Exception $e) {
            return response()->json($e);
        }
    }


    public function listaNfContabilidade(Request $request)
    {
        return view('nfc.listaNfContabilidade');
    }
    public function gerarNfContabilidade(Request $request)
    {
        $filtros = [];
        $dtI = $request->dtI;
        $dtF = $request->dtF;
        $Lanc = $request->Lanc;


        if ($request->dtI) {
            $filtros[] = ['DataCom', '>=', $request->dtI];
        }
        if ($request->dtF) {
            $filtros[] = ['DataCom', '<=', $request->dtF];
        }
        if ($request->Lanc) {
            $filtros[] = ['Lanc', '=', $request->Lanc];
        }
        $empresa = empresa::first();

        $DadosNf = fluxo::leftJoin('nfc', 'nfc.Id', 'fluxo.id_nfc')
            ->leftJoin('ca', 'ca.Cod', 'fluxo.CodCa')
            ->leftJoin('conta', 'conta.Cod', 'fluxo.Desp')
            ->leftJoin('cli', 'cli.Cod', 'fluxo.Fornecedor')
            ->where($filtros)
            ->select([
                db::raw("coalesce(nfc.nr_nota,fluxo.NF) as NF"),
                db::raw("coalesce(nfc.dt_chegada,fluxo.DataCom) as DataCom"),
                db::raw("sum(coalesce(nfc.vl_total,fluxo.Valor)) as Valor"),
                'nfc.tipo_nota',
                'fluxo.Lanc',
                'fluxo.Tipo',
                'cli.Razao',
                'ca.Ca',
                'conta.Conta'
            ])
            ->groupBy(db::raw("coalesce(nfc.nr_nota,fluxo.NF)"))
            ->groupBy(db::raw("coalesce(nfc.dt_chegada,fluxo.DataCom)"))
            ->groupBy('fluxo.Lanc')
            ->groupBy('fluxo.Tipo')
            ->groupBy('cli.Razao')
            ->groupBy('ca.Ca')
            ->groupBy('conta.Conta')
            ->orderBy(db::raw("coalesce(nfc.dt_chegada,fluxo.DataCom)"))
            ->get();
        $fileName = 'listaNf.pdf';
        $mpdf = new \Mpdf\Mpdf([
            'format' => 'A4',
            'margin_left'   => 15,
            'margin_rigth'  => 10,
            'margin_top'    => 5,
            'margin_bottom' => 10,
            'margin_header' => 5,
            'margin_footer' => 5
        ]);

        $html = view('nfc.listaNfContabilidadePdf', compact('DadosNf', 'empresa', 'dtI', 'dtF', 'Lanc'));
        $html->render();
        $mpdf->SetHTMLFooter('<hr>
                                <div style="text-align: right; font-size: 10px;;">
                                    {DATE j/m/Y} | {PAGENO}/{nbpg}
                                </div>
                            ');
        $mpdf->AddPage('P');
        $mpdf->WriteHTML($html);
        $mpdf->Output($fileName, 'I');
    }

    public function nfcDevolucao(Request $request)
    {
        return view('nfc.listAllDevocucaoNfc');
    }

    public function localizaNfDevolucao(Request $request)
    {
        $filtros = [];
        if ($request->dtI) {
            $filtros[] = ['dt_chegada', '>=', $request->dtI];
        }

        if ($request->dtF) {
            $filtros[] = ['dt_chegada', '>=', $request->dtF];
        }

        if ($request->Nota) {
            $filtros[] = ['nr_nota', '=', $request->Nota];
        }

        if ($request->fornecedor) {
            $filtros[] = ['Razao', 'like', '%' . $request->fornecedor . '%'];
        }
        // dd($filtros);
        $nfc = nfc::leftJoin('cli', 'cli.Cod', 'id_fornecedor')
            ->leftJoin('nfc_itens', 'nfc_itens.id_nfc', 'nfc.Id')
            ->leftJoin('prod', 'prod.Id', 'nfc_itens.id_prod')
            ->where($filtros)
            ->select([
                'nfc.Id',
                'id_fornecedor',
                'dt_emissao',
                'dt_chegada',
                'nr_serie',
                'prod.descricao as produto',
                'nfc_itens.Id as item_id',
                'nfc_itens.qtd',
                'nfc_itens.vl_unt',
                'nfc_itens.vl_total',
                'nfc_itens.vl_despesa_rateada',
                'nfc_itens.vl_desconto_item',
                'nfc_itens.id_centro_custo',
                db::raw("(CASE WHEN (SELECT count(*) FROM nfc_itens as nfci WHERE nfci.nf_itens_id_origem = nfc_itens.Id) >= 1 THEN 'S' ELSE 'N' END) as itemDevolvido")
            ])
            ->get();
        // dd($nfc);
        return response()->json($nfc);
    }

    public function devolucaoStore(Request $request)
    {
        $return = 'success';
        $nf_id = $request->nf_id[0];

        $nf_origem = nfc::find($nf_id);
        try{
            $nfc = new nfc([
                'id_fornecedor'     => $nf_origem->id_fornecedor
                ,'dt_emissao'       => $request->Data_devolucao
                ,'dt_chegada'       => $request->Data_devolucao
                ,'nr_nota'          => $request->Nota_devolucao
                ,'vl_despesas'      => 0
                ,'vl_desconto'      => 0
                ,'vl_total'         => $request->somaValor
                ,'id_centro_custo'  => $nf_origem->id_centro_custo
                ,'id_conta'         => $nf_origem->id_conta
                ,'nr_serie'         => $nf_origem->nr_serie
                ,'cond_pagamento'   => $nf_origem->cond_pagamento
                ,'tipo_nota'        => 'Devolução'
                ,'dev_compensada'   => 'N'
                ,'nf_id_origem'     => $nf_id
            ]);
            $nfc->save();
            $nfc_id = $nfc->Id;
            try{
                foreach($request->qtdDev as $key=>$qtdDev){
                    if($qtdDev){
                        $itemOrigem = nfc_itens::find($request->nfi_id[$key]);
                        $nfcItens = new nfc_itens([
                            'id_nfc'                =>$nfc_id
                            , 'id_prod'             =>$itemOrigem->id_prod
                            , 'und'                 =>$itemOrigem->und
                            , 'qtd'                 =>$qtdDev
                            , 'vl_unt'              =>$request->vlrDev[$key]/$qtdDev
                            , 'vl_total'            =>$request->vlrDev[$key]
                            , 'vl_despesa_rateada'  =>0
                            , 'vl_desconto_item'    =>0
                            , 'vl_custo_operacao'   =>$request->vlrDev[$key]/$qtdDev
                            , 'id_centro_custo'     =>$itemOrigem->id_centro_custo
                            , 'nf_id_origem'        =>$itemOrigem->id_nfc
                            , 'nf_itens_id_origem'  =>$itemOrigem->Id
                        ]);
                        $nfcItens->save();
                    }
                }
            }catch(\Exception $e){
                $return = $e;
            }
        }catch(\Exception $e){
            $return = $e;
        }
        return response()->json($return);
    }

    public function nfcVerificaDevolucao(Request $request){
        // dd()
        return view('nfc.listAllVerificaDevocucaoNfc');
    }

    public function veririfcaNfDevolucao(Request $request){
        $filtros = [];

        $filtros[] =['dev_compensada','N'];
        if($request->forne){
            $filtros[] =['Razao','like','%'.$request->forne.'%'];
        }
        if($request->Nota){
            $filtros[] =['nr_nota',$request->Nota];
        }

        $verifica = nfc::leftJoin('cli','cli.Cod','nfc.id_fornecedor')
                    ->leftJoin('ca','ca.Cod','nfc.id_centro_custo')
                    ->leftJoin('conta','conta.Cod','nfc.id_conta')
                    ->where($filtros)
                    ->get([
                        'Id'
                        , 'dt_emissao'
                        , 'nr_nota'
                        , 'vl_total'
                        , 'id_centro_custo'
                        , 'id_conta'
                        , 'nf_id_origem'
                        , 'tipo_nota'
                        , 'dev_compensada'
                        , 'Razao'
                        , 'Conta'
                        , 'Ca'
                    ]);
        return $verifica;
    }

    public function baixarDevolucao(Request $request){
        $nfc = nfc::find( $request->nf_id);
        $nfc->dev_compensada = 'S';
        $nfc->save();
        return response()->json('success');
    }
}
