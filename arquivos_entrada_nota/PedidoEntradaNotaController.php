<?php

namespace App\Http\Controllers\pedido;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PedidoEntradaNotaController extends Controller
{
    private function conexao()
    {
        return session()->has('base')
            ? session('base')
            : config('database.default');
    }

    private function db()
    {
        return DB::connection($this->conexao());
    }

    public function index()
    {
        $fornecedores = $this->db()->table('Cli')
            ->select('Cod', 'Razao')
            ->where('Forn', -1)
            ->orderBy('Razao')
            ->get();

        return view('pedido_entrada_nota.index', compact('fornecedores'));
    }

    public function buscarPedidosComSaldo(Request $request)
    {
        try {
            $fornecedorBusca = trim((string) $request->fornecedor_busca);
            $fornecedorId = trim((string) $request->fornecedor_id);
            $nrPedido = trim((string) $request->nr_pedido);
            $dataInicial = $request->data_inicial;
            $dataFinal = $request->data_final;

            if (empty($fornecedorBusca) && empty($fornecedorId) && empty($nrPedido)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Informe o fornecedor ou o número do pedido.',
                ]);
            }

            $fornecedorIds = [];

            if (!empty($fornecedorId)) {
                $fornecedorIds[] = $fornecedorId;
            }

            if (!empty($fornecedorBusca)) {
                $codigoFornecedor = null;

                if (preg_match('/^\s*(\d+)/', $fornecedorBusca, $matches)) {
                    $codigoFornecedor = $matches[1];
                }

                $idsBusca = $this->db()->table('Cli')
                    ->where('Forn', -1)
                    ->where(function ($query) use ($fornecedorBusca, $codigoFornecedor) {
                        if ($codigoFornecedor) {
                            $query->where('Cod', $codigoFornecedor)
                                ->orWhere('Razao', 'like', '%' . $fornecedorBusca . '%');
                        } else {
                            $query->where('Razao', 'like', '%' . $fornecedorBusca . '%');
                        }
                    })
                    ->pluck('Cod')
                    ->toArray();

                $fornecedorIds = array_merge($fornecedorIds, $idsBusca);
            }

            $fornecedorIds = array_values(array_unique(array_filter($fornecedorIds)));

            $query = $this->db()->table('pedido as p')
                ->join('pedido_items as pi', 'pi.pedido_id', '=', 'p.id')
                ->leftJoin('Cli as c', 'c.Cod', '=', 'p.fornecedor_id')
                ->select(
                    'p.id',
                    'p.fornecedor_id',
                    'c.Razao as fornecedor_nome',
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
                    DB::raw('SUM(pi.quantidade) as quantidade_total'),
                    DB::raw('SUM(pi.quantidade_recebida) as quantidade_recebida'),
                    DB::raw('SUM(pi.quantidade_saldo) as quantidade_saldo')
                )
                ->where('pi.quantidade_saldo', '>', 0);

            if (count($fornecedorIds) > 0) {
                $query->whereIn('p.fornecedor_id', $fornecedorIds);
            }

            if (!empty($nrPedido)) {
                $query->where('p.nr_pedido', 'like', '%' . $nrPedido . '%');
            }

            if ($dataInicial) {
                $query->whereDate('p.data_pedido', '>=', $dataInicial);
            }

            if ($dataFinal) {
                $query->whereDate('p.data_pedido', '<=', $dataFinal);
            }

            $pedidos = $query
                ->groupBy(
                    'p.id',
                    'p.fornecedor_id',
                    'c.Razao',
                    'p.id_centro_custo',
                    'p.id_conta',
                    'p.nr_pedido',
                    'p.obra',
                    'p.etapa',
                    'p.data_pedido',
                    'p.data_entrega',
                    'p.status',
                    'p.cond_pgto',
                    'p.total'
                )
                ->orderByDesc('p.data_pedido')
                ->orderByDesc('p.nr_pedido')
                ->get();

            return response()->json([
                'success' => true,
                'pedidos' => $pedidos,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function montarEntrada(Request $request)
    {
        $pedidoIds = $request->input('pedido_ids', []);

        if (empty($pedidoIds)) {
            return redirect()
                ->back()
                ->with('error', 'Selecione pelo menos um pedido.');
        }

        $pedidos = $this->db()->table('pedido')
            ->whereIn('id', $pedidoIds)
            ->orderBy('nr_pedido')
            ->get();

        if ($pedidos->count() === 0) {
            return redirect()
                ->back()
                ->with('error', 'Nenhum pedido encontrado.');
        }

        $fornecedores = $pedidos->pluck('fornecedor_id')->unique();
        $fornecedorId = $fornecedores->first();

        $fornecedor = $this->db()->table('Cli')
            ->select('Cod', 'Razao')
            ->where('Cod', $fornecedorId)
            ->first();


        if ($fornecedores->count() > 1) {
            return redirect()
                ->back()
                ->with('error', 'Selecione apenas pedidos do mesmo fornecedor.');
        }

        $itens = $this->db()->table('pedido_items as pi')
            ->join('pedido as p', 'p.id', '=', 'pi.pedido_id')
            ->select(
                'pi.id as pedido_item_id',
                'pi.pedido_id',
                'p.nr_pedido',
                'p.id_centro_custo',
                'p.id_conta',
                'pi.produto_id',
                'pi.descricao',
                'pi.und',
                'pi.quantidade',
                'pi.quantidade_recebida',
                'pi.quantidade_saldo',
                'pi.valor_unitario',
                'pi.valor_total'
            )
            ->whereIn('pi.pedido_id', $pedidoIds)
            ->where('pi.quantidade_saldo', '>', 0)
            ->orderBy('p.nr_pedido')
            ->orderBy('pi.id')
            ->get();

        if ($itens->count() === 0) {
            return redirect()
                ->back()
                ->with('error', 'Os pedidos selecionados não possuem itens com saldo.');
        }
        return view('pedido_entrada_nota.form', [
            'pedidos'       => $pedidos,
            'itens'         => $itens,
            'fornecedor_id' => $fornecedorId,
            'fornecedor'    => $fornecedor,
            'filtros'       => $filtros ?? [],
        ]);
    }

    public function salvar(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nr_nota' => 'required',
            'dt_chegada' => 'required|date',
            'itens' => 'required|array',
        ], [
            'nr_nota.required' => 'Informe o número da nota.',
            'dt_chegada.required' => 'Informe a data de chegada.',
            'dt_chegada.date' => 'Data de chegada inválida.',
            'itens.required' => 'Nenhum item informado para entrada.',
        ]);

        if ($validator->fails()) {
            return $this->respostaErro($request, $validator->errors()->first());
        }

        $conexao = $this->conexao();

        DB::connection($conexao)->beginTransaction();

        try {
            $valorTotalItens = 0;
            $itensValidos = [];

            foreach ($request->itens as $itemRequest) {
                $qtdEntrada = $this->normalizarNumero($itemRequest['qtd_entrada'] ?? 0);
                $valorUnitario = $this->normalizarNumero($itemRequest['valor_unitario'] ?? 0);

                if ($qtdEntrada <= 0) {
                    continue;
                }

                if (empty($itemRequest['pedido_item_id'])) {
                    throw new \Exception('Item de pedido inválido.');
                }

                $pedidoItem = $this->db()->table('pedido_items')
                    ->where('id', $itemRequest['pedido_item_id'])
                    ->lockForUpdate()
                    ->first();

                if (!$pedidoItem) {
                    throw new \Exception('Item do pedido não encontrado.');
                }

                if ($qtdEntrada > (float) $pedidoItem->quantidade_saldo) {
                    throw new \Exception(
                        'Quantidade de entrada maior que o saldo para o item: ' . $pedidoItem->descricao
                    );
                }

                $valorTotalItem = $qtdEntrada * $valorUnitario;
                $valorTotalItens += $valorTotalItem;

                $itensValidos[] = [
                    'pedido_item' => $pedidoItem,
                    'qtd_entrada' => $qtdEntrada,
                    'valor_unitario' => $valorUnitario,
                    'valor_total' => $valorTotalItem,
                ];
            }

            if (count($itensValidos) === 0) {
                throw new \Exception('Informe quantidade de entrada em pelo menos um item.');
            }

            $vlDespesas = $this->normalizarNumero($request->vl_despesas ?? 0);
            $vlDesconto = $this->normalizarNumero($request->vl_desconto ?? 0);

            $valorTotalNota = $valorTotalItens + $vlDespesas - $vlDesconto;

            if ($valorTotalNota < 0) {
                $valorTotalNota = 0;
            }

            $primeiroPedidoId = $itensValidos[0]['pedido_item']->pedido_id;

            $primeiroPedido = $this->db()->table('pedido')
                ->where('id', $primeiroPedidoId)
                ->first();

            if (!$primeiroPedido) {
                throw new \Exception('Pedido não encontrado.');
            }

            $idCentroCusto = $request->id_centro_custo ?: $primeiroPedido->id_centro_custo;
            $idConta = $request->id_conta ?: $primeiroPedido->id_conta;

            if (empty($request->fornecedor_id)) {
                throw new \Exception('Fornecedor não informado.');
            }

            if (empty($idCentroCusto)) {
                throw new \Exception('Centro de custo não informado.');
            }

            if (empty($idConta)) {
                throw new \Exception('Conta/despesa não informada.');
            }

            $nfcId = $this->db()->table('nfc')->insertGetId([
                'id_fornecedor' => $request->fornecedor_id,
                'dt_emissao' => $request->dt_emissao ?: $request->dt_chegada,
                'dt_chegada' => $request->dt_chegada,
                'nr_nota' => $request->nr_nota,
                'vl_despesas' => $vlDespesas,
                'vl_desconto' => $vlDesconto,
                'vl_total' => $valorTotalNota,
                'id_centro_custo' => $idCentroCusto,
                'id_conta' => $idConta,
                'nr_serie' => $request->nr_serie,
                'cond_pagamento' => $request->cond_pagamento ?: null,
                'nf_id_origem' => 0,
                'tipo_nota' => 'Compra',
                'dev_compensada' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $pedidosAfetados = [];

            foreach ($itensValidos as $itemValido) {
                $pedidoItem = $itemValido['pedido_item'];
                $qtdEntrada = $itemValido['qtd_entrada'];
                $valorUnitario = $itemValido['valor_unitario'];
                $valorTotalItem = $itemValido['valor_total'];

                $this->db()->table('nfc_itens')->insert([
                    'id_nfc' => $nfcId,
                    'id_prod' => $pedidoItem->produto_id,
                    'und' => $pedidoItem->und,
                    'qtd' => $qtdEntrada,
                    'vl_unt' => $valorUnitario,
                    'vl_total' => $valorTotalItem,
                    'vl_despesa_rateada' => 0,
                    'vl_desconto_item' => 0,
                    'vl_custo_operacao' => $valorTotalItem,
                    'id_centro_custo' => $idCentroCusto,
                    'nf_id_origem' => 0,
                    'nf_itens_id_origem' => 0,
                    'pedido_id' => $pedidoItem->pedido_id,
                    'pedido_item_id' => $pedidoItem->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $novaQuantidadeRecebida = (float) $pedidoItem->quantidade_recebida + $qtdEntrada;
                $novaQuantidadeSaldo = (float) $pedidoItem->quantidade - $novaQuantidadeRecebida;

                if ($novaQuantidadeSaldo < 0) {
                    $novaQuantidadeSaldo = 0;
                }

                $this->db()->table('pedido_items')
                    ->where('id', $pedidoItem->id)
                    ->update([
                        'quantidade_recebida' => $novaQuantidadeRecebida,
                        'quantidade_saldo' => $novaQuantidadeSaldo,
                        'data_entrega' => $request->dt_chegada,
                        'updated_at' => now(),
                    ]);

                $pedidosAfetados[$pedidoItem->pedido_id] = $pedidoItem->pedido_id;
            }

            foreach ($pedidosAfetados as $pedidoId) {
                $this->atualizarStatusPedido($pedidoId);
            }

            /*
            * Atenção:
            * Estou passando $valorTotalItens porque a função gerarFinanceiroDaNota()
            * que montamos calcula o financeiro com:
            * total dos itens + despesas - desconto.
            */
            $this->gerarFinanceiroDaNota($nfcId, $request, $valorTotalNota);

            DB::connection($conexao)->commit();

            return $this->respostaSucesso(
                $request,
                'Entrada de nota registrada com sucesso.',
                route('pedidoEntradaNota.index')
            );

        } catch (\Exception $e) {
            DB::connection($conexao)->rollBack();

            return $this->respostaErro($request, $e->getMessage(), 500);
        }
    }

    private function atualizarStatusPedido($pedidoId)
    {
        $totalItens = $this->db()->table('pedido_items')
            ->where('pedido_id', $pedidoId)
            ->count();

        $itensComSaldo = $this->db()->table('pedido_items')
            ->where('pedido_id', $pedidoId)
            ->where('quantidade_saldo', '>', 0)
            ->count();

        $itensComRecebimento = $this->db()->table('pedido_items')
            ->where('pedido_id', $pedidoId)
            ->where('quantidade_recebida', '>', 0)
            ->count();

        $status = 'ABERTO';

        if ($totalItens > 0 && $itensComSaldo == 0) {
            $status = 'ATENDIDO';
        } elseif ($itensComRecebimento > 0) {
            $status = 'PARCIAL';
        }

        $this->db()->table('pedido')
            ->where('id', $pedidoId)
            ->update([
                'status' => $status,
                'updated_at' => now(),
            ]);
    }

    private function gerarFinanceiroDaNota($nfcId, Request $request, $valorTotalNota)
    {
        if ($valorTotalNota <= 0) {
            throw new \Exception('Valor total da nota inválido para gerar financeiro.');
        }

        $nota = $this->db()->table('nfc')
            ->where('id', $nfcId)
            ->first();

        if (!$nota) {
            throw new \Exception('Nota não encontrada para gerar financeiro.');
        }

        /*
        * Evita duplicar financeiro da mesma nota.
        */
        $financeiroExistente = $this->db()->table('fluxo')
            ->where('id_nfc', $nfcId)
            ->count();

        if ($financeiroExistente > 0) {
            throw new \Exception('Financeiro desta nota já foi gerado.');
        }

        /*
        * Dados fixos e principais do lançamento.
        */
        $tipo = 'DÉBITO';
        $codSerie = '1';

        $nrNota = $request->nr_nota;
        $dtEmissao = $request->dt_emissao ?: $request->dt_chegada;

        $fornecedor = $request->fornecedor_id ?? null;
        $conta = $request->id_conta ?? $nota->id_conta ?? null;
        $ca = $request->id_centro_custo ?? $nota->id_centro_custo ?? null;
        $lanc = $request->Lanc ?? $request->lanc ?? '';

        if (empty($fornecedor)) {
            throw new \Exception('Fornecedor não informado para gerar financeiro.');
        }

        if (empty($conta)) {
            throw new \Exception('Conta/despesa não informada para gerar financeiro.');
        }

        if (empty($ca)) {
            throw new \Exception('Centro de custo não informado para gerar financeiro.');
        }

        /*
        * Monta observação automática com os itens da nota.
        * Mantive prod.Id porque no teu código antigo estava com Id maiúsculo.
        * Se teu banco usar prod.id minúsculo, troque somente essa linha do join.
        */
        $itensObs = $this->db()->table('nfc_itens')
            ->leftJoin('prod', 'prod.Id', '=', 'nfc_itens.id_prod')
            ->select(
                'prod.descricao',
                'nfc_itens.und',
                'nfc_itens.qtd'
            )
            ->where('nfc_itens.id_nfc', $nfcId)
            ->get();

        $obsPadrao = '';

        foreach ($itensObs as $item) {
            $descricao = $item->descricao ?? '';
            $und = $item->und ?? '';
            $qtd = $item->qtd ?? 0;

            $obsPadrao .= $qtd . ' ' . $und . ' de ' . $descricao . "\n";
        }

        $obsPadrao = substr($obsPadrao, 0, 199);

        /*
        * Primeiro tenta pegar as parcelas pelo JSON montado no entradaNota.js.
        * Isso garante que as parcelas visíveis na tela sejam enviadas corretamente.
        */
        $parcelas = [];

        if ($request->filled('parcelas_json')) {
            $parcelasJson = json_decode($request->input('parcelas_json'), true);

            if (is_array($parcelasJson)) {
                $parcelas = $parcelasJson;
            }
        }

        /*
        * Se por algum motivo o JSON não vier, tenta pegar o array normal do Blade.
        */
        if (empty($parcelas)) {
            $parcelasRequest = $request->input('parcelas', []);

            if (is_array($parcelasRequest)) {
                $parcelas = $parcelasRequest;
            }
        }

        /*
        * Se ainda assim não tiver parcelas, gera uma parcela única.
        */
        if (empty($parcelas) || !is_array($parcelas)) {
            $parcelas = [
                [
                    'parcela' => 1,
                    'dias' => 0,
                    'data_vencimento' => $request->dt_chegada,
                    'valor' => $valorTotalNota,
                ]
            ];
        }

        /*
        * Normaliza e valida as parcelas.
        */
        $parcelasValidas = [];

        foreach ($parcelas as $key => $parcela) {
            $dataVencimento = $parcela['data_vencimento'] ?? null;
            $valorParcela = $this->normalizarNumero($parcela['valor'] ?? 0);

            if (!empty($dataVencimento)) {
                $dataVencimento = $this->normalizarDataBanco($dataVencimento);
            }

            if (empty($dataVencimento) && $valorParcela <= 0) {
                continue;
            }

            if (empty($dataVencimento)) {
                throw new \Exception('Data de vencimento não informada na parcela ' . ($key + 1) . '.');
            }

            if ($valorParcela <= 0) {
                throw new \Exception('Valor inválido na parcela ' . ($key + 1) . '.');
            }

            $parcelasValidas[] = [
                'parcela' => $parcela['parcela'] ?? ($key + 1),
                'dias' => $parcela['dias'] ?? 0,
                'data_vencimento' => $dataVencimento,
                'valor' => $valorParcela,
            ];
        }

        if (count($parcelasValidas) === 0) {
            throw new \Exception('Nenhuma parcela válida foi informada para gerar o financeiro.');
        }

        /*
        * Confere se a soma das parcelas bate com o total da nota.
        */
        $somaParcelas = 0;

        foreach ($parcelasValidas as $parcela) {
            $somaParcelas += $parcela['valor'];
        }

        if (round($somaParcelas, 2) != round($valorTotalNota, 2)) {
            throw new \Exception(
                'A soma das parcelas não confere com o valor total da nota. Total da nota: ' .
                number_format($valorTotalNota, 2, ',', '.') .
                ' Soma das parcelas: ' .
                number_format($somaParcelas, 2, ',', '.')
            );
        }

        /*
        * Grava uma linha no fluxo para cada parcela.
        */
        foreach ($parcelasValidas as $parcela) {
            $numeroParcela = $parcela['parcela'];
            $dataVencimento = $parcela['data_vencimento'];
            $valorParcela = $parcela['valor'];

            /*
            * Compra/contas a pagar entra negativo no fluxo.
            */
            $valorDpl = $valorParcela * -1;
            $dpl = $nrNota . '/' . $numeroParcela;

            $this->db()->table('fluxo')->insert([
                'id_nfc'     => $nfcId,
                'NF'         => $nrNota,
                'Dpl'        => $dpl,
                'Fornecedor' => $fornecedor,
                'Desp'       => $conta,
                'Valor'      => $valorDpl,
                'DataCom'    => $dtEmissao,
                'DataVenc'   => $dataVencimento,
                'CodCa'      => $ca,
                'Obs'        => $obsPadrao,
                'Lanc'       => $lanc,
                'Tipo'       => $tipo,
                'CodSerie'   => $codSerie,
            ]);

            /*
            * Baixa provisão conforme regra antiga.
            */
            $partes = explode('-', $dataVencimento);

            if (count($partes) >= 2) {
                $ano = (int) $partes[0];
                $mes = (int) $partes[1];

                $provisao = $this->db()->table('fluxo')
                    ->where('Desp', $conta)
                    ->where('CodCa', $ca)
                    ->whereYear('DataVencBaixa', $ano)
                    ->whereMonth('DataVencBaixa', $mes)
                    ->whereNull('Fornecedor')
                    ->first();

                if ($provisao && $provisao->ValorVenc < 0) {
                    $vlrBaixar = $provisao->ValorVenc + $valorParcela;

                    if ($vlrBaixar > 0) {
                        $vlrBaixar = 0;
                    }

                    $this->db()->table('fluxo')
                        ->where('Desp', $conta)
                        ->where('CodCa', $ca)
                        ->whereYear('DataVencBaixa', $ano)
                        ->whereMonth('DataVencBaixa', $mes)
                        ->whereNull('Fornecedor')
                        ->update([
                            'ValorVenc' => $vlrBaixar,
                        ]);
                }
            }
        }

        return true;
    }

    private function normalizarNumero($valor): float
    {
        if ($valor === null || $valor === '') {
            return 0;
        }

        if (is_numeric($valor)) {
            return (float) $valor;
        }

        $valor = trim((string) $valor);
        $valor = str_replace('R$', '', $valor);
        $valor = str_replace(' ', '', $valor);
        $valor = str_replace('.', '', $valor);
        $valor = str_replace(',', '.', $valor);

        return (float) $valor;
    }

    private function respostaErro(Request $request, $mensagem, $status = 422)
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => 'error',
                'message' => $mensagem,
            ], $status);
        }

        return redirect()
            ->back()
            ->withInput()
            ->with('error', $mensagem);
    }

    private function respostaSucesso(Request $request, $mensagem, $redirect)
    {
        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $mensagem,
                'redirect' => $redirect,
            ]);
        }

        return redirect($redirect)
            ->with('success', $mensagem);
    }

    private function normalizarDataBanco($data)
    {
        if ($data === null || $data === '') {
            return null;
        }

        $data = trim((string) $data);

        /*
        * Já está no formato do banco: yyyy-mm-dd
        */
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            return $data;
        }

        /*
        * Formato brasileiro: dd/mm/yyyy
        */
        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $data)) {
            $partes = explode('/', $data);

            return $partes[2] . '-' . $partes[1] . '-' . $partes[0];
        }

        /*
        * Se vier em outro formato, retorna como veio.
        * Isso evita quebrar caso o input date já venha em formato aceito.
        */
        return $data;
    }

}
