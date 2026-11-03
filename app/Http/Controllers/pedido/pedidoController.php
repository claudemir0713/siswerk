<?php

namespace App\Http\Controllers\pedido;

use App\Http\Controllers\Controller;
use App\Models\ca;
use App\Models\clientes;
use App\Models\conta;
use App\Models\pedido;
use App\Models\pedido_item;
use App\Models\prod;
use App\Services\Pedido\PedidoEliminacaoException;
use App\Services\Pedido\PedidoEliminacaoService;
use App\Services\Pedido\PedidoExcelImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Pagination\Paginator;

Paginator::useBootstrap();

class pedidoController extends Controller
{
    public function listAll()
    {
        $request = request();

        $conexao = session()->has('base')
            ? session('base')
            : config('database.default');

        $dateForm = [
            'id'          => $request->id,
            'nr_pedido'   => $request->nr_pedido,
            'fornecedor'  => $request->fornecedor,
            'data_pedido' => $request->data_pedido,
            'status'      => $request->status,
            'obs'         => $request->obs,
        ];

        $query = DB::connection($conexao)
            ->table('pedido as p')
            ->leftJoin('Cli as fornecedor', 'fornecedor.Cod', '=', 'p.fornecedor_id')
            ->select(
                'p.id',
                'p.fornecedor_id',
                'fornecedor.Cod as fornecedor_cod',
                'fornecedor.Razao as fornecedor_nome',
                'p.id_centro_custo',
                'p.id_conta',
                'p.nr_pedido',
                'p.obra',
                'p.etapa',
                'p.data_pedido',
                'p.data_entrega',
                'p.status',
                'p.cond_pgto',
                'p.total',
                'p.obs',
                'p.created_at',
                'p.updated_at'
            );

        if (!empty($dateForm['id'])) {
            $query->where('p.id', $dateForm['id']);
        }

        if (!empty($dateForm['nr_pedido'])) {
            $query->where('p.nr_pedido', 'like', '%' . $dateForm['nr_pedido'] . '%');
        }

        if (!empty($dateForm['fornecedor'])) {
            $query->where(function ($q) use ($dateForm) {
                $q->where('p.fornecedor_id', 'like', '%' . $dateForm['fornecedor'] . '%')
                    ->orWhere('fornecedor.Razao', 'like', '%' . $dateForm['fornecedor'] . '%');
            });
        }

        if (!empty($dateForm['data_pedido'])) {
            $query->whereDate('p.data_pedido', $dateForm['data_pedido']);
        }

        if (!empty($dateForm['status'])) {
            $query->where('p.status', 'like', '%' . $dateForm['status'] . '%');
        }

        if (!empty($dateForm['obs'])) {
            $query->where('p.obs', 'like', '%' . $dateForm['obs'] . '%');
        }

        $resumo = (clone $query)
            ->reorder()
            ->select(DB::raw(
                "COUNT(*) as pedidos, COALESCE(SUM(p.total), 0) as valor, "
                . "COALESCE(SUM(p.status IN ('ABERTO', 'PARCIAL', 'PARCIALMENTE ATENDIDO')), 0) as abertos, "
                . "COALESCE(SUM(p.status = 'DIVERGENTE'), 0) as divergentes"
            ))
            ->first();

        $stats = [
            'pedidos'     => (int) $resumo->pedidos,
            'valor'       => (float) $resumo->valor,
            'abertos'     => (int) $resumo->abertos,
            'divergentes' => (int) $resumo->divergentes,
        ];

        $pedidos = $query
            ->orderBy('p.id', 'desc')
            ->paginate(20)
            ->appends($request->query());

        return view('pedido.listAll', compact('pedidos', 'dateForm', 'stats'));
    }

    public function create()
    {
        $conexao = session()->has('base')
            ? session('base')
            : config('database.default');

        $fornecedores = clientes::where('Forn', -1)
            ->orderBy('Razao')
            ->get();

        $centros_custo = ca::where('tipo_ca', 'D')
            ->orderBy('Ca')
            ->get();

        $contas = conta::orderBy('Conta')->get();

        $ultimoNrPedido = DB::connection($conexao)
            ->table('pedido')
            ->whereRaw("nr_pedido REGEXP '^[0-9]+$'")
            ->orderByRaw('CAST(nr_pedido AS UNSIGNED) DESC')
            ->value('nr_pedido');

        $proximoNrPedido = ((int) $ultimoNrPedido) + 1;

        return view('pedido.create', compact(
            'fornecedores',
            'centros_custo',
            'contas',
            'proximoNrPedido'
        ));
    }

    public function store(Request $request, PedidoExcelImportService $pedidoExcelService)
    {
        return $this->salvarPedidoComItens($request, $pedidoExcelService, 'manual');
    }

    public function salvarImportacaoExcel(Request $request, PedidoExcelImportService $pedidoExcelService)
    {
        return $this->salvarPedidoComItens($request, $pedidoExcelService, 'excel');
    }

    private function salvarPedidoComItens(Request $request, PedidoExcelImportService $pedidoExcelService, $origem = 'manual')
    {
        /*
    |--------------------------------------------------------------------------
    | Validação principal
    |--------------------------------------------------------------------------
    */
        $validator = Validator::make($request->all(), [
            'id_centro_custo' => 'required',
            'id_conta'        => 'required',
            'data_pedido'     => 'required|date',
            'data_entrega'    => 'required|date',
            'nr_pedido'       => 'nullable',
            'itens'           => 'required|array|min:1',

            'itens.*.descricao'      => 'required',
            'itens.*.und'            => 'required',
            'itens.*.quantidade'     => 'required',
            'itens.*.valor_unitario' => 'required',
        ], [
            'id_centro_custo.required' => 'Informe o Centro de Custo.',
            'id_conta.required'        => 'Informe a Conta.',
            'data_pedido.required'     => 'Informe a Data do Pedido.',
            'data_pedido.date'         => 'Informe uma Data do Pedido válida.',
            'data_entrega.required'    => 'Informe a Data de Entrega.',
            'data_entrega.date'        => 'Informe uma Data de Entrega válida.',
            'itens.required'           => 'Informe ao menos um item.',
            'itens.array'              => 'Os itens do pedido estão em formato inválido.',
            'itens.min'                => 'Informe ao menos um item.',

            'itens.*.descricao.required'      => 'Informe a descrição de todos os itens.',
            'itens.*.und.required'            => 'Informe a unidade de todos os itens.',
            'itens.*.quantidade.required'     => 'Informe a quantidade de todos os itens.',
            'itens.*.valor_unitario.required' => 'Informe o valor unitário de todos os itens.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Error',
                'title'   => 'Error',
                'type'    => 'error',
                'acao'    => '',
                'html'    => $validator->errors()->first(),
                'timer'   => 3000
            ], 200);
        }

        $conexao = session()->has('base')
            ? session('base')
            : config('database.default');

        DB::connection($conexao)->beginTransaction();

        try {

            /*
        |--------------------------------------------------------------------------
        | Número base do pedido
        |--------------------------------------------------------------------------
        | Se a tela mandar nr_pedido, usa o informado.
        | Se vier vazio, gera o próximo número numérico da tabela pedido.
        */
            $nrPedidoBase = trim((string) $request->nr_pedido);

            if ($nrPedidoBase === '') {
                $ultimoNrPedido = DB::connection($conexao)
                    ->table('pedido')
                    ->whereRaw("nr_pedido REGEXP '^[0-9]+$'")
                    ->lockForUpdate()
                    ->orderByRaw('CAST(nr_pedido AS UNSIGNED) DESC')
                    ->value('nr_pedido');

                $nrPedidoBase = (string) (((int) $ultimoNrPedido) + 1);
            }

            /*
        |--------------------------------------------------------------------------
        | Cadastra produtos automaticamente quando houver código informado
        |--------------------------------------------------------------------------
        | No pedido manual o produto_id é opcional.
        | Se informar produto_id ou cod, o sistema cadastra em prod caso não exista.
        */
            $produtosCadastrados = [];

            foreach ($request->itens as $itemProduto) {
                if (empty($itemProduto['descricao'])) {
                    continue;
                }

                $codProdutoCadastro = $itemProduto['cod'] ?? $itemProduto['produto_id'] ?? null;

                if ($codProdutoCadastro !== null) {
                    $codProdutoCadastro = trim((string) $codProdutoCadastro);
                }

                if (empty($codProdutoCadastro)) {
                    continue;
                }

                $produtoExistente = prod::on($conexao)
                    ->where('Id', $codProdutoCadastro)
                    ->first();

                if (!$produtoExistente) {
                    $produto = new prod();
                    $produto->setConnection($conexao);

                    $produto->Id = $codProdutoCadastro;
                    $produto->Descricao = $itemProduto['descricao'];
                    $produto->und = $itemProduto['und'] ?? null;
                    $produto->gru_cod = 1;
                    $produto->sub_cod = 1;
                    $produto->tipo = 'Consumo';
                    $produto->mov_estoque = 'S';

                    $produto->save();

                    $produtosCadastrados[] = $codProdutoCadastro . ' - ' . $itemProduto['descricao'];
                }
            }

            /*
        |--------------------------------------------------------------------------
        | Agrupa itens por fornecedor
        |--------------------------------------------------------------------------
        | Manual: normalmente usa fornecedor do cabeçalho.
        | Excel: pode vir fornecedor_id por item.
        | Se não tiver fornecedor, salva como pedido sem fornecedor.
        */
            $itensAgrupadosPorFornecedor = [];

            foreach ($request->itens as $item) {
                if (empty($item['descricao'])) {
                    continue;
                }

                $fornecedorItem = $item['fornecedor_id'] ?? null;

                if (empty($fornecedorItem)) {
                    $fornecedorItem = $request->fornecedor_id ?: null;
                }

                $chaveFornecedor = !empty($fornecedorItem)
                    ? (string) $fornecedorItem
                    : '_sem_fornecedor';

                if (!isset($itensAgrupadosPorFornecedor[$chaveFornecedor])) {
                    $itensAgrupadosPorFornecedor[$chaveFornecedor] = [];
                }

                $itensAgrupadosPorFornecedor[$chaveFornecedor][] = $item;
            }

            if (count($itensAgrupadosPorFornecedor) === 0) {
                DB::connection($conexao)->rollBack();

                return response()->json([
                    'message' => 'Error',
                    'title'   => 'Error',
                    'type'    => 'error',
                    'acao'    => '',
                    'html'    => 'Nenhum item válido foi encontrado para salvar.',
                    'timer'   => 3000
                ], 200);
            }

            /*
        |--------------------------------------------------------------------------
        | Se houver mais de um fornecedor, gera pedidos separados
        |--------------------------------------------------------------------------
        | Exemplo:
        | nr_pedido 100 para fornecedor 10 vira 100-10
        | nr_pedido 100 para fornecedor 20 vira 100-20
        */
            $multiFornecedor = count($itensAgrupadosPorFornecedor) > 1;
            $pedidosGerados = [];

            /*
        |--------------------------------------------------------------------------
        | Valida duplicidade antes de criar qualquer pedido
        |--------------------------------------------------------------------------
        */
            foreach ($itensAgrupadosPorFornecedor as $chaveFornecedor => $itensFornecedor) {
                $nrPedidoGerado = $nrPedidoBase;

                if ($multiFornecedor) {
                    if ($chaveFornecedor === '_sem_fornecedor') {
                        $sufixoFornecedor = 'SEMFORNECEDOR';
                    } else {
                        $sufixoFornecedor = preg_replace('/[^0-9A-Za-z]/', '', (string) $chaveFornecedor);
                    }

                    if (empty($sufixoFornecedor)) {
                        $sufixoFornecedor = $chaveFornecedor;
                    }

                    $nrPedidoGerado = $nrPedidoBase . '-' . $sufixoFornecedor;
                }

                $pedidoExistente = pedido::on($conexao)
                    ->where('nr_pedido', $nrPedidoGerado)
                    ->first();

                if ($pedidoExistente) {
                    DB::connection($conexao)->rollBack();

                    return response()->json([
                        'message' => 'Error',
                        'title'   => 'Error',
                        'type'    => 'error',
                        'acao'    => '',
                        'html'    => 'Já existe um pedido cadastrado com o número ' . $nrPedidoGerado . '.',
                        'timer'   => 3000
                    ], 200);
                }
            }

            /*
        |--------------------------------------------------------------------------
        | Cria pedido e itens
        |--------------------------------------------------------------------------
        */
            foreach ($itensAgrupadosPorFornecedor as $chaveFornecedor => $itensFornecedor) {
                $nrPedidoGerado = $nrPedidoBase;

                if ($multiFornecedor) {
                    if ($chaveFornecedor === '_sem_fornecedor') {
                        $sufixoFornecedor = 'SEMFORNECEDOR';
                    } else {
                        $sufixoFornecedor = preg_replace('/[^0-9A-Za-z]/', '', (string) $chaveFornecedor);
                    }

                    if (empty($sufixoFornecedor)) {
                        $sufixoFornecedor = $chaveFornecedor;
                    }

                    $nrPedidoGerado = $nrPedidoBase . '-' . $sufixoFornecedor;
                }

                $fornecedorIdBanco = $chaveFornecedor === '_sem_fornecedor'
                    ? null
                    : $chaveFornecedor;

                /*
            |--------------------------------------------------------------------------
            | Cabeçalho do pedido
            |--------------------------------------------------------------------------
            */
                $pedido = new pedido();
                $pedido->setConnection($conexao);

                $pedido->fornecedor_id   = $fornecedorIdBanco;
                $pedido->id_centro_custo = $request->id_centro_custo;
                $pedido->id_conta        = $request->id_conta;
                $pedido->nr_pedido       = $nrPedidoGerado;
                $pedido->obra            = $request->obra ?: null;
                $pedido->etapa           = $request->etapa ?: null;
                $pedido->data_pedido     = $request->data_pedido;
                $pedido->data_entrega    = $request->data_entrega;
                $pedido->status          = $request->status ?: 'ABERTO';
                $pedido->cond_pgto       = $request->cond_pgto ?: null;
                $pedido->total           = 0;
                $pedido->obs             = $request->obs ?: null;

                $pedido->save();

                $totalPedido = 0;
                $qtdItens = 0;

                /*
            |--------------------------------------------------------------------------
            | Itens do pedido
            |--------------------------------------------------------------------------
            */
                foreach ($itensFornecedor as $item) {
                    if (empty($item['descricao'])) {
                        continue;
                    }

                    $codProduto = $item['cod'] ?? $item['produto_id'] ?? null;

                    if ($codProduto !== null) {
                        $codProduto = trim((string) $codProduto);
                    }

                    if (empty($codProduto)) {
                        $codProduto = null;
                    }

                    $quantidade = $pedidoExcelService->normalizarNumero($item['quantidade'] ?? 0);
                    $valorUnitario = $pedidoExcelService->normalizarNumero($item['valor_unitario'] ?? 0);
                    $valorTotal = $pedidoExcelService->normalizarNumero($item['valor_total'] ?? 0);
                    $quantidadeRecebida = $pedidoExcelService->normalizarNumero($item['quantidade_recebida'] ?? 0);
                    $quantidadeSaldo = $pedidoExcelService->normalizarNumero($item['quantidade_saldo'] ?? 0);

                    if ($valorTotal <= 0 && $quantidade > 0 && $valorUnitario > 0) {
                        $valorTotal = $quantidade * $valorUnitario;
                    }

                    if ($quantidadeSaldo <= 0) {
                        $quantidadeSaldo = $quantidade - $quantidadeRecebida;
                    }

                    if ($quantidadeSaldo < 0) {
                        $quantidadeSaldo = 0;
                    }

                    if ($quantidade <= 0) {
                        DB::connection($conexao)->rollBack();

                        return response()->json([
                            'message' => 'Error',
                            'title'   => 'Error',
                            'type'    => 'error',
                            'acao'    => '',
                            'html'    => 'O item "' . $item['descricao'] . '" está com quantidade inválida.',
                            'timer'   => 3000
                        ], 200);
                    }

                    if ($valorUnitario <= 0) {
                        DB::connection($conexao)->rollBack();

                        return response()->json([
                            'message' => 'Error',
                            'title'   => 'Error',
                            'type'    => 'error',
                            'acao'    => '',
                            'html'    => 'O item "' . $item['descricao'] . '" está com valor unitário inválido.',
                            'timer'   => 3000
                        ], 200);
                    }

                    $pedidoItem = new pedido_item();
                    $pedidoItem->setConnection($conexao);

                    $pedidoItem->pedido_id           = $pedido->id;
                    $pedidoItem->produto_id          = $codProduto;
                    $pedidoItem->descricao           = $item['descricao'];
                    $pedidoItem->und                 = $item['und'] ?? null;
                    $pedidoItem->quantidade          = $quantidade;
                    $pedidoItem->valor_unitario      = $valorUnitario;
                    $pedidoItem->valor_total         = $valorTotal;
                    $pedidoItem->quantidade_recebida = $quantidadeRecebida;
                    $pedidoItem->quantidade_saldo    = $quantidadeSaldo;
                    $pedidoItem->data_entrega        = !empty($item['data_entrega'])
                        ? $item['data_entrega']
                        : $request->data_entrega;

                    $pedidoItem->save();

                    $totalPedido += $valorTotal;
                    $qtdItens++;
                }

                if ($qtdItens === 0) {
                    DB::connection($conexao)->rollBack();

                    return response()->json([
                        'message' => 'Error',
                        'title'   => 'Error',
                        'type'    => 'error',
                        'acao'    => '',
                        'html'    => 'Nenhum item válido foi encontrado para o pedido ' . $nrPedidoGerado . '.',
                        'timer'   => 3000
                    ], 200);
                }

                /*
            |--------------------------------------------------------------------------
            | Atualiza total do pedido
            |--------------------------------------------------------------------------
            */
                $pedido->total = $totalPedido;
                $pedido->save();

                $pedidosGerados[] = $nrPedidoGerado;
            }

            DB::connection($conexao)->commit();

            /*
        |--------------------------------------------------------------------------
        | Retorno de sucesso
        |--------------------------------------------------------------------------
        */
            if ($origem === 'excel') {
                $mensagemSucesso = 'Pedido(s) importado(s) e salvo(s) com sucesso.';
            } else {
                $mensagemSucesso = 'Pedido salvo com sucesso.';
            }

            if (count($pedidosGerados) > 0) {
                $mensagemSucesso .= '<br><br>Pedido(s) gerado(s):<br>';
                $mensagemSucesso .= implode('<br>', $pedidosGerados);
            }

            if (count($produtosCadastrados) > 0) {
                $mensagemSucesso .= '<br><br>Produto(s) cadastrado(s) automaticamente:<br>';
                $mensagemSucesso .= implode('<br>', $produtosCadastrados);
            }

            return response()->json([
                'message' => 'Success',
                'title'   => 'Success',
                'type'    => 'success',
                'acao'    => 'voltar',
                'html'    => $mensagemSucesso,
                'timer'   => count($produtosCadastrados) > 0 || count($pedidosGerados) > 1 ? 4000 : 800
            ], 200);
        } catch (\Exception $e) {
            DB::connection($conexao)->rollBack();

            return response()->json([
                'message' => 'Error',
                'title'   => 'Error',
                'type'    => 'error',
                'acao'    => '',
                'html'    => $e->getMessage(),
                'timer'   => 3000
            ], 200);
        }
    }


    public function destroy(Request $request, PedidoEliminacaoService $eliminacao)
    {
        $conexao = session()->has('base')
            ? session('base')
            : config('database.default');

        $id = (int) $request->id;
        if ($id <= 0) {
            return response()->json(['success' => false, 'message' => 'Pedido não informado.', 'type' => 'error', 'title' => 'Atenção', 'html' => 'Pedido não informado.'], 422);
        }

        try {
            $resultado = $eliminacao->eliminar($conexao, $id);
            $mensagem = PedidoEliminacaoService::mensagemSucesso($resultado);

            return response()->json($resultado + [
                'message' => $mensagem,
                'title'   => 'Sucesso',
                'type'    => 'success',
                'acao'    => '',
                'html'    => $mensagem,
                'timer'   => 2000,
            ], 200);
        } catch (PedidoEliminacaoException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'title'   => 'Atenção',
                'type'    => 'error',
                'html'    => $e->getMessage(),
            ], $e->getCode());
        } catch (\Throwable $e) {
            Log::error('Erro ao eliminar pedido ' . $id . ': ' . $e->getMessage(), ['exception' => $e]);

            return response()->json([
                'success' => false,
                'message' => 'Não foi possível eliminar o pedido. Tente novamente.',
                'title'   => 'Erro',
                'type'    => 'error',
                'html'    => 'Não foi possível eliminar o pedido. Tente novamente.',
            ], 500);
        }
    }

    public function formImportarExcel()
    {
        $fornecedores = clientes::where('Forn', -1)
            ->orderBy('Razao')
            ->get();

        $centros_custo = ca::where('tipo_ca', 'D')
            ->orderBy('Ca')
            ->get();

        $contas = conta::orderBy('Conta')->get();

        return view('pedido.importar', compact('centros_custo', 'contas', 'fornecedores'));
    }

    public function lerExcel(Request $request, PedidoExcelImportService $service)
    {
        $request->validate([
            'arquivo' => 'required|file|mimes:xlsx,xls',
        ], [
            'arquivo.required' => 'Selecione uma planilha para importar.',
            'arquivo.mimes'    => 'O arquivo deve ser uma planilha Excel nos formatos XLSX ou XLS.',
        ]);

        try {
            $dados = $service->lerArquivo($request->file('arquivo'));

            return response()->json([
                'success' => true,
                'message' => 'Planilha lida com sucesso. Confira os dados antes de salvar.',
                'pedido'  => $dados['pedido'],
                'itens'   => $dados['itens'],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }


    // public function salvarImportacaoExcel(Request $request, PedidoExcelImportService $pedidoExcelService)
    // {
    //     $validator = Validator::make($request->all(), [
    //         'nr_pedido' => 'required',
    //         'itens'     => 'required|array|min:1',
    //     ], [
    //         'nr_pedido.required' => 'Informe o número do pedido.',
    //         'itens.required'     => 'Nenhum item foi informado.',
    //         'itens.min'          => 'Nenhum item foi informado.',
    //     ]);

    //     if ($validator->fails()) {
    //         return response()->json([
    //             'message' => 'Error',
    //             'title'   => 'Error',
    //             'type'    => 'error',
    //             'acao'    => '',
    //             'html'    => $validator->errors()->first(),
    //             'timer'   => 3000
    //         ], 200);
    //     }

    //     $conexao = session()->has('base')
    //         ? session('base')
    //         : config('database.default');

    //     DB::connection($conexao)->beginTransaction();

    //     try {

    //         /*
    //         |--------------------------------------------------------------------------
    //         | Valida se existem códigos de produtos nos itens
    //         |--------------------------------------------------------------------------
    //         */
    //         $codigosProdutos = collect($request->itens)
    //             ->filter(function ($item) {
    //                 return !empty($item['descricao']);
    //             })
    //             ->map(function ($item) {
    //                 $codigo = $item['cod'] ?? $item['produto_id'] ?? null;

    //                 if ($codigo === null) {
    //                     return null;
    //                 }

    //                 return trim((string) $codigo);
    //             })
    //             ->filter()
    //             ->unique()
    //             ->values();

    //         if ($codigosProdutos->count() === 0) {
    //             DB::connection($conexao)->rollBack();

    //             return response()->json([
    //                 'message' => 'Error',
    //                 'title'   => 'Error',
    //                 'type'    => 'error',
    //                 'acao'    => '',
    //                 'html'    => 'Nenhum código de produto foi encontrado nos itens da planilha.',
    //                 'timer'   => 3000
    //             ], 200);
    //         }

    //         /*
    //         |--------------------------------------------------------------------------
    //         | Cadastra produtos automaticamente, se ainda não existirem
    //         |--------------------------------------------------------------------------
    //         */
    //         $produtosCadastrados = [];

    //         foreach ($request->itens as $itemProduto) {
    //             if (empty($itemProduto['descricao'])) {
    //                 continue;
    //             }

    //             $codProdutoCadastro = $itemProduto['cod'] ?? $itemProduto['produto_id'] ?? null;

    //             if ($codProdutoCadastro !== null) {
    //                 $codProdutoCadastro = trim((string) $codProdutoCadastro);
    //             }

    //             if (empty($codProdutoCadastro)) {
    //                 continue;
    //             }

    //             $produtoExistente = prod::on($conexao)
    //                 ->where('Id', $codProdutoCadastro)
    //                 ->first();

    //             if (!$produtoExistente) {
    //                 $produto = new prod();
    //                 $produto->setConnection($conexao);

    //                 $produto->Id = $codProdutoCadastro;
    //                 $produto->Descricao = $itemProduto['descricao'];
    //                 $produto->und = $itemProduto['und'] ?? null;
    //                 $produto->gru_cod = 1;
    //                 $produto->sub_cod = 1;
    //                 $produto->tipo = 'Consumo';
    //                 $produto->mov_estoque = 'S';

    //                 $produto->save();

    //                 $produtosCadastrados[] = $codProdutoCadastro . ' - ' . $itemProduto['descricao'];
    //             }
    //         }

    //         /*
    //         |--------------------------------------------------------------------------
    //         | Agrupa os itens por fornecedor
    //         |--------------------------------------------------------------------------
    //         | Se o item tiver fornecedor_id próprio, usa ele.
    //         | Se não tiver, usa o fornecedor do cabeçalho.
    //         */
    //         $itensAgrupadosPorFornecedor = [];

    //         foreach ($request->itens as $item) {
    //             if (empty($item['descricao'])) {
    //                 continue;
    //             }

    //             $fornecedorItem = $item['fornecedor_id'] ?? null;

    //             if (empty($fornecedorItem)) {
    //                 $fornecedorItem = $request->fornecedor_id ?: null;
    //             }

    //             if (empty($fornecedorItem)) {
    //                 DB::connection($conexao)->rollBack();

    //                 return response()->json([
    //                     'message' => 'Error',
    //                     'title'   => 'Error',
    //                     'type'    => 'error',
    //                     'acao'    => '',
    //                     'html'    => 'Informe o fornecedor no cabeçalho ou no item "' . $item['descricao'] . '".',
    //                     'timer'   => 3000
    //                 ], 200);
    //             }

    //             $itensAgrupadosPorFornecedor[$fornecedorItem][] = $item;
    //         }

    //         if (count($itensAgrupadosPorFornecedor) === 0) {
    //             DB::connection($conexao)->rollBack();

    //             return response()->json([
    //                 'message' => 'Error',
    //                 'title'   => 'Error',
    //                 'type'    => 'error',
    //                 'acao'    => '',
    //                 'html'    => 'Nenhum item válido foi encontrado para salvar.',
    //                 'timer'   => 3000
    //             ], 200);
    //         }

    //         /*
    //         |--------------------------------------------------------------------------
    //         | Define se vai gerar pedido único ou vários pedidos por fornecedor
    //         |--------------------------------------------------------------------------
    //         */
    //         $multiFornecedor = count($itensAgrupadosPorFornecedor) > 1;
    //         $pedidosGerados = [];

    //         /*
    //         |--------------------------------------------------------------------------
    //         | Valida duplicidade antes de criar qualquer pedido
    //         |--------------------------------------------------------------------------
    //         */
    //         foreach ($itensAgrupadosPorFornecedor as $fornecedorId => $itensFornecedor) {
    //             $nrPedidoGerado = $request->nr_pedido;

    //             if ($multiFornecedor) {
    //                 $sufixoFornecedor = preg_replace('/[^0-9A-Za-z]/', '', (string) $fornecedorId);

    //                 if (empty($sufixoFornecedor)) {
    //                     $sufixoFornecedor = $fornecedorId;
    //                 }

    //                 $nrPedidoGerado = $request->nr_pedido . '-' . $sufixoFornecedor;
    //             }

    //             $pedidoExistente = pedido::on($conexao)
    //                 ->where('nr_pedido', $nrPedidoGerado)
    //                 ->first();

    //             if ($pedidoExistente) {
    //                 DB::connection($conexao)->rollBack();

    //                 return response()->json([
    //                     'message' => 'Error',
    //                     'title'   => 'Error',
    //                     'type'    => 'error',
    //                     'acao'    => '',
    //                     'html'    => 'Já existe um pedido cadastrado com o número ' . $nrPedidoGerado . '.',
    //                     'timer'   => 3000
    //                 ], 200);
    //             }
    //         }

    //         /*
    //         |--------------------------------------------------------------------------
    //         | Cria um pedido para cada fornecedor
    //         |--------------------------------------------------------------------------
    //         */
    //         foreach ($itensAgrupadosPorFornecedor as $fornecedorId => $itensFornecedor) {
    //             $nrPedidoGerado = $request->nr_pedido;

    //             if ($multiFornecedor) {
    //                 $sufixoFornecedor = preg_replace('/[^0-9A-Za-z]/', '', (string) $fornecedorId);

    //                 if (empty($sufixoFornecedor)) {
    //                     $sufixoFornecedor = $fornecedorId;
    //                 }

    //                 $nrPedidoGerado = $request->nr_pedido . '-' . $sufixoFornecedor;
    //             }

    //             $pedido = new pedido();
    //             $pedido->setConnection($conexao);

    //             $pedido->fornecedor_id   = $fornecedorId;
    //             $pedido->id_centro_custo = $request->id_centro_custo ?: null;
    //             $pedido->id_conta        = $request->id_conta ?: null;
    //             $pedido->nr_pedido       = $nrPedidoGerado;
    //             $pedido->obra            = $request->obra ?: null;
    //             $pedido->etapa           = $request->etapa ?: null;
    //             $pedido->data_pedido     = $request->data_pedido ?: null;
    //             $pedido->data_entrega    = $request->data_entrega ?: null;
    //             $pedido->status          = $request->status ?: 'Aberto';
    //             $pedido->cond_pgto       = $request->cond_pgto ?: null;
    //             $pedido->total           = 0;
    //             $pedido->obs             = $request->obs ?: null;

    //             $pedido->save();

    //             $totalPedido = 0;
    //             $qtdItens = 0;

    //             foreach ($itensFornecedor as $item) {
    //                 if (empty($item['descricao'])) {
    //                     continue;
    //                 }

    //                 $codProduto = $item['cod'] ?? $item['produto_id'] ?? null;

    //                 if ($codProduto !== null) {
    //                     $codProduto = trim((string) $codProduto);
    //                 }

    //                 if (empty($codProduto)) {
    //                     DB::connection($conexao)->rollBack();

    //                     return response()->json([
    //                         'message' => 'Error',
    //                         'title'   => 'Error',
    //                         'type'    => 'error',
    //                         'acao'    => '',
    //                         'html'    => 'O item "' . $item['descricao'] . '" está sem código do produto.',
    //                         'timer'   => 3000
    //                     ], 200);
    //                 }

    //                 $quantidade = $pedidoExcelService->normalizarNumero($item['quantidade'] ?? 0);
    //                 $valorUnitario = $pedidoExcelService->normalizarNumero($item['valor_unitario'] ?? 0);
    //                 $valorTotal = $pedidoExcelService->normalizarNumero($item['valor_total'] ?? 0);

    //                 if ($valorTotal <= 0 && $quantidade > 0 && $valorUnitario > 0) {
    //                     $valorTotal = $quantidade * $valorUnitario;
    //                 }

    //                 $pedidoItem = new pedido_item();
    //                 $pedidoItem->setConnection($conexao);

    //                 $pedidoItem->pedido_id           = $pedido->id;
    //                 $pedidoItem->produto_id          = $codProduto;
    //                 $pedidoItem->descricao           = $item['descricao'];
    //                 $pedidoItem->und                 = $item['und'] ?? null;
    //                 $pedidoItem->quantidade          = $quantidade;
    //                 $pedidoItem->valor_unitario      = $valorUnitario;
    //                 $pedidoItem->valor_total         = $valorTotal;
    //                 $pedidoItem->quantidade_recebida = 0;
    //                 $pedidoItem->quantidade_saldo    = $quantidade;
    //                 $pedidoItem->data_entrega        = $request->data_entrega ?: null;

    //                 $pedidoItem->save();

    //                 $totalPedido += $valorTotal;
    //                 $qtdItens++;
    //             }

    //             if ($qtdItens === 0) {
    //                 DB::connection($conexao)->rollBack();

    //                 return response()->json([
    //                     'message' => 'Error',
    //                     'title'   => 'Error',
    //                     'type'    => 'error',
    //                     'acao'    => '',
    //                     'html'    => 'Nenhum item válido foi encontrado para o fornecedor ' . $fornecedorId . '.',
    //                     'timer'   => 3000
    //                 ], 200);
    //             }

    //             $pedido->total = $totalPedido;
    //             $pedido->save();

    //             $pedidosGerados[] = $nrPedidoGerado;
    //         }

    //         DB::connection($conexao)->commit();

    //         /*
    //         |--------------------------------------------------------------------------
    //         | Mensagem de sucesso
    //         |--------------------------------------------------------------------------
    //         */
    //         $mensagemSucesso = 'Pedido(s) importado(s) e salvo(s) com sucesso.';

    //         if (!empty($pedidosGerados)) {
    //             $mensagemSucesso .= '<br><br>Pedido(s) gerado(s):<br>';
    //             $mensagemSucesso .= implode('<br>', $pedidosGerados);
    //         }

    //         if (count($produtosCadastrados) > 0) {
    //             $mensagemSucesso .= '<br><br>Produto(s) cadastrado(s) automaticamente:<br>';
    //             $mensagemSucesso .= implode('<br>', $produtosCadastrados);
    //         }

    //         return response()->json([
    //             'message' => 'Success',
    //             'title'   => 'Success',
    //             'type'    => 'success',
    //             'acao'    => 'voltar',
    //             'html'    => $mensagemSucesso,
    //             'timer'   => count($produtosCadastrados) > 0 || count($pedidosGerados) > 1 ? 4000 : 800
    //         ], 200);
    //     } catch (\Exception $e) {
    //         DB::connection($conexao)->rollBack();

    //         return response()->json([
    //             'message' => 'Error',
    //             'title'   => 'Error',
    //             'type'    => 'error',
    //             'acao'    => '',
    //             'html'    => $e->getMessage(),
    //             'timer'   => 3000
    //         ], 200);
    //     }
    // }

    public function relatorioFornecedor($id)
    {
        $conexao = session()->has('base')
            ? session('base')
            : config('database.default');

        $empresa = DB::connection($conexao)
            ->table('empresa')
            ->orderBy('id')
            ->first();

        $logoPath = public_path('img/logo.png');
        $logoPathPdf = null;

        if (file_exists($logoPath)) {
            $logoPathPdf = 'file:///' . str_replace('\\', '/', $logoPath);
        }

        $pedido = DB::connection($conexao)
            ->table('pedido as p')
            ->leftJoin('Cli as c', 'c.Cod', '=', 'p.fornecedor_id')
            ->select(
                'p.id',
                'p.nr_pedido',
                'p.fornecedor_id',
                'p.data_pedido',
                'p.data_entrega',
                'p.status',
                'p.cond_pgto',
                'p.total',
                'p.obs',
                'p.id_centro_custo',
                'p.id_conta',
                'c.Cod as fornecedor_cod',
                'c.Razao as fornecedor_nome'
            )
            ->where('p.id', $id)
            ->first();

        if (!$pedido) {
            return redirect()
                ->back()
                ->with('error', 'Pedido não encontrado.');
        }

        $itens = DB::connection($conexao)
            ->table('pedido_items')
            ->where('pedido_id', $id)
            ->orderBy('id')
            ->get();

        $totalPedido = 0;

        foreach ($itens as $item) {
            $quantidade = isset($item->quantidade) ? (float) $item->quantidade : 0;
            $valorUnitario = isset($item->valor_unitario) ? (float) $item->valor_unitario : 0;

            if (isset($item->valor_total) && (float) $item->valor_total > 0) {
                $valorTotal = (float) $item->valor_total;
            } else {
                $valorTotal = $quantidade * $valorUnitario;
            }

            $totalPedido += $valorTotal;
        }

        if (!empty($pedido->total) && (float) $pedido->total > 0) {
            $totalPedido = (float) $pedido->total;
        }


        $html = view('pedido.relatorio_fornecedor', [
            'empresa' => $empresa,
            'pedido' => $pedido,
            'itens' => $itens,
            'totalPedido' => $totalPedido,
            'logoPathPdf' => $logoPathPdf,
        ])->render();

        $mpdf = new \Mpdf\Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'margin_left' => 8,
            'margin_right' => 8,
            'margin_top' => 8,
            'margin_bottom' => 15,
            'default_font' => 'dejavusans',
        ]);

        $dataGeracao = date('d/m/Y H:i:s');

        $mpdf->SetTitle('Pedido Fornecedor - ' . ($pedido->nr_pedido ?? $pedido->id));

        $mpdf->SetHTMLFooter('
            <table width="100%" style="border-top: 1px solid #cccccc; font-size: 8px; color: #666666; padding-top: 4px;">
                <tr>
                    <td width="33%" style="text-align: left;">
                        Gerado em: ' . $dataGeracao . '
                    </td>
                    <td width="33%" style="text-align: right;">
                        Página {PAGENO} de {nbpg}
                    </td>
                </tr>
            </table>
        ');

        $mpdf->WriteHTML($html);
        $nomeArquivo = 'pedido-fornecedor-' . ($pedido->nr_pedido ?? $pedido->id) . '.pdf';

        return response($mpdf->Output($nomeArquivo, 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="' . $nomeArquivo . '"');
    }
}
