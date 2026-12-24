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
                ->where('pi.quantidade_saldo', '>', 0)
                ->where('p.status', '<>', 'ENCERRADO');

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
                'pi.valor_total',
                'pi.desconto_calculado'
            )
            ->whereIn('pi.pedido_id', $pedidoIds)
            ->where('p.status', '<>', 'ENCERRADO')
            ->where('pi.quantidade_saldo', '>', 0)
            ->orderBy('p.nr_pedido')
            ->orderBy('pi.id')
            ->get();

        if ($itens->count() === 0) {
            return redirect()
                ->back()
                ->with('error', 'Os pedidos selecionados não possuem itens com saldo.');
        }

        // Desconto e frete do pedido, por unidade, para a nota acompanhar o pedido na entrada
        // (total ou parcial): desconto do item e a parte do frete que cabe ao item.
        $pedidosPorId = $pedidos->keyBy('id');
        foreach ($itens as $itemNota) {
            $pedidoDoItem = $pedidosPorId->get($itemNota->pedido_id);
            $quantidadePedida = (float) $itemNota->quantidade;
            $liquidoPedido = $pedidoDoItem ? (float) $pedidoDoItem->subtotal_bruto - (float) $pedidoDoItem->desconto_total : 0;
            $fretePedido = $pedidoDoItem ? (float) $pedidoDoItem->frete : 0;
            $itemNota->desconto_unit = $quantidadePedida > 0 ? (float) $itemNota->desconto_calculado / $quantidadePedida : 0;
            $itemNota->frete_unit = ($quantidadePedida > 0 && $liquidoPedido > 0 && $fretePedido > 0)
                ? $fretePedido * ((float) $itemNota->valor_total / $liquidoPedido) / $quantidadePedida
                : 0;
        }
        $solicitacaoCompraIds=$pedidos->pluck('solicitacao_compra_id')->filter()->unique()->values();
        $solicitacaoCompraId=$solicitacaoCompraIds->count()===1?(int)$solicitacaoCompraIds->first():null;
        $urlRetorno=$solicitacaoCompraId?route('solicitacaoCompra.analise',['id'=>$solicitacaoCompraId]):route('pedidoEntradaNota.index');

        return view('pedido_entrada_nota.form', [
            'pedidos'       => $pedidos,
            'itens'         => $itens,
            'fornecedor_id' => $fornecedorId,
            'fornecedor'    => $fornecedor,
            'filtros'       => $filtros ?? [],
            'solicitacao_compra_id'=>$solicitacaoCompraId, 'url_retorno'=>$urlRetorno,
            'cond_pagamento_origem'=>trim((string)$request->input('cond_pagamento','')),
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

            $urlRetorno=route('pedidoEntradaNota.index');$solicitacaoCompraId=(int)$request->input('solicitacao_compra_id',0);if($solicitacaoCompraId>0&&DB::connection($conexao)->table('solicitacao_compras')->where('id',$solicitacaoCompraId)->exists())$urlRetorno=route('solicitacaoCompra.analise',['id'=>$solicitacaoCompraId]);return $this->respostaSucesso($request,'Entrada de nota e financeiro registrados com sucesso.',$urlRetorno);

        } catch (\Exception $e) {
            DB::connection($conexao)->rollBack();

            return $this->respostaErro($request, $e->getMessage(), 500);
        }
    }

    /**
     * Modal "Gerar Pedido + Receber Nota": dados do pedido recem-gerado e saldo por item.
     * O saldo vem das notas ja lancadas (mesma fonte do PedidoRecebimentoService).
     */
    public function dadosManual(Request $request)
    {
        $pedido = $this->db()->table('pedido as p')->leftJoin('Cli as c', 'c.Cod', '=', 'p.fornecedor_id')
            ->where('p.id', (int) $request->input('pedido_id'))
            ->select('p.*', 'c.Razao as fornecedor_nome')->first();
        if (!$pedido) {
            return response()->json(['status' => 'error', 'message' => 'Pedido não encontrado.'], 404);
        }
        $servico = app(\App\Services\Pedido\PedidoRecebimentoService::class);
        $itens = [];
        foreach ($this->db()->table('pedido_items')->where('pedido_id', $pedido->id)->orderBy('id')->get() as $i) {
            $qtd = (float) $i->quantidade;
            $recebida = $servico->recebidoDoItem((int) $i->id);
            $itens[] = [
                'pedido_item_id' => (int) $i->id, 'descricao' => $i->descricao, 'und' => trim((string) $i->und), 'qtd_pedido' => $qtd,
                'qtd_recebida' => round($recebida, 3), 'saldo' => round(max($qtd - $recebida, 0), 3),
                'valor_unitario' => $qtd > 0 ? round((float) $i->valor_total / $qtd, 4) : (float) $i->valor_unitario,
            ];
        }
        return response()->json(['status' => 'success', 'pedido' => [
            'id' => (int) $pedido->id, 'nr_pedido' => $pedido->nr_pedido, 'fornecedor_id' => $pedido->fornecedor_id,
            'fornecedor' => trim($pedido->fornecedor_id . ' - ' . $pedido->fornecedor_nome), 'cond_pgto' => $pedido->cond_pgto,
            'frete' => (float) $pedido->frete, 'liquido' => round((float) $pedido->total - (float) $pedido->frete, 2), 'status' => $pedido->status, 'data_pedido' => $pedido->data_pedido,
            'frete_cobrado' => (float) $this->db()->table('nfc')->whereIn('Id', $this->db()->table('nfc_itens')->where('pedido_id', $pedido->id)->pluck('id_nfc')->all() ?: [0])->sum('vl_despesas'),
        ], 'itens' => $itens]);
    }

    /**
     * Nota manual (sem XML/SEFAZ) vinculada a um pedido, parcial ou total. Cada nota tem seu proprio financeiro.
     * Tudo e validado antes de gravar; se algo falhar depois de gravar, a nota e desfeita a mao
     * (as tabelas MyISAM nao tem rollback).
     */
    public function salvarManual(Request $request)
    {
        $v = Validator::make($request->all(), [
            'pedido_id' => 'required|integer', 'nr_nota' => 'required', 'nr_serie' => 'required',
            'dt_emissao' => 'required|date', 'dt_chegada' => 'required|date', 'itens' => 'required|array',
        ], [
            'nr_nota.required' => 'Informe o número da nota.', 'nr_serie.required' => 'Informe a série da nota.',
            'dt_emissao.required' => 'Informe a data de emissão.', 'dt_emissao.date' => 'Data de emissão inválida.',
            'dt_chegada.required' => 'Informe a data de entrada.', 'dt_chegada.date' => 'Data de entrada inválida.',
            'itens.required' => 'Nenhum item informado para entrada.',
        ]);
        if ($v->fails()) {
            return $this->respostaErro($request, $v->errors()->first());
        }

        $conexao = $this->conexao();
        $db = DB::connection($conexao);
        $servico = app(\App\Services\Pedido\PedidoRecebimentoService::class);
        $nfcId = null;
        $db->beginTransaction();
        try {
            $pedido = $db->table('pedido')->where('id', (int) $request->pedido_id)->lockForUpdate()->first();
            if (!$pedido) { throw new \Exception('Pedido não encontrado.'); }
            if ($pedido->status === 'ENCERRADO') { throw new \Exception('O pedido está encerrado.'); }
            if (empty($pedido->fornecedor_id) || empty($pedido->id_centro_custo)) {
                throw new \Exception('O pedido precisa de fornecedor e centro de custo para gerar a nota.');
            }
            // Pedido sem conta (ex.: gerado pela cotacao): usa a conta informada na tela e grava no pedido
            $contaNota = (int) $pedido->id_conta ?: (int) $request->input('id_conta');
            if ($contaNota && !(int) $pedido->id_conta) {
                if (!$db->table('conta')->where('Cod', $contaNota)->exists()) { throw new \Exception('Conta informada não encontrada.'); }
                $db->table('pedido')->where('id', $pedido->id)->update(['id_conta' => $contaNota, 'updated_at' => now()]);
            }
            $nrNota = trim((string) $request->nr_nota);
            $nrSerie = trim((string) $request->nr_serie);
            if ($db->table('nfc')->where('id_fornecedor', $pedido->fornecedor_id)->where('nr_nota', $nrNota)->where('nr_serie', $nrSerie)
                ->where(function ($w) { $w->whereNull('tipo_nota')->orWhere('tipo_nota', '<>', 'Devolução'); })->exists()) {
                throw new \Exception('Já existe uma nota ' . $nrNota . ' série ' . $nrSerie . ' deste fornecedor. Corrija os campos "Número da nota" e "Série".');
            }

            $linhas = [];
            $totalItens = 0;
            foreach ($request->itens as $r) {
                $qtd = $this->normalizarNumero($r['qtd'] ?? 0);
                if ($qtd < 0) { throw new \Exception('Quantidade recebida não pode ser negativa.'); }
                if ($qtd == 0) { continue; }
                $pi = $db->table('pedido_items')->where('id', (int) ($r['pedido_item_id'] ?? 0))->where('pedido_id', $pedido->id)->lockForUpdate()->first();
                if (!$pi) { throw new \Exception('Item do pedido não encontrado.'); }
                $recebida = $servico->recebidoDoItem((int) $pi->id);
                $saldo = (float) $pi->quantidade - $recebida;
                if ($qtd > $saldo + \App\Services\Pedido\PedidoRecebimentoService::EPS) {
                    throw new \Exception('Item "' . $pi->descricao . '": a quantidade desta nota é maior que o saldo (' . round(max($saldo, 0), 3) . '). Corrija a coluna "Qtd. desta nota".');
                }
                $unitPedido = (float) $pi->quantidade > 0 ? (float) $pi->valor_total / (float) $pi->quantidade : (float) $pi->valor_unitario;
                $unit = isset($r['valor_unitario']) && $r['valor_unitario'] !== '' ? $this->normalizarNumero($r['valor_unitario']) : $unitPedido;
                if ($unit <= 0) { throw new \Exception('Item "' . $pi->descricao . '": informe um valor maior que zero na coluna "Valor unit.".'); }
                $total = round($qtd * $unit, 2);
                $totalItens += $total;
                $linhas[] = compact('pi', 'qtd', 'unit', 'unitPedido', 'total', 'saldo');
            }
            if (!$linhas) { throw new \Exception('Informe a "Qtd. desta nota" maior que zero em pelo menos um item.'); }

            // Frete do pedido: proporcional ao valor da nota; a nota que zera o saldo leva o que sobrou.
            $zeraSaldo = true;
            $idsNota = array_map(function ($l) { return (int) $l['pi']->id; }, $linhas);
            foreach ($db->table('pedido_items')->where('pedido_id', $pedido->id)->get() as $pi) {
                $qtdNota = 0;
                foreach ($linhas as $l) { if ((int) $l['pi']->id === (int) $pi->id) { $qtdNota = $l['qtd']; } }
                if ((float) $pi->quantidade - $servico->recebidoDoItem((int) $pi->id) - $qtdNota > \App\Services\Pedido\PedidoRecebimentoService::EPS) { $zeraSaldo = false; }
            }
            $freteJaCobrado = (float) $db->table('nfc')->whereIn('Id', $db->table('nfc_itens')->where('pedido_id', $pedido->id)->pluck('id_nfc')->all() ?: [0])->sum('vl_despesas');
            $fretePedido = (float) $pedido->frete;
            $liquidoPedido = (float) $pedido->total - $fretePedido;
            $frete = $zeraSaldo ? max($fretePedido - $freteJaCobrado, 0) : ($liquidoPedido > 0 ? min(round($fretePedido * $totalItens / $liquidoPedido, 2), max($fretePedido - $freteJaCobrado, 0)) : 0);
            $totalNota = round($totalItens + $frete, 2);
            if ($totalNota <= 0) { throw new \Exception('Total da nota inválido.'); }

            $parcelas = [];
            if ($request->boolean('gerar_parcelas')) {
                $editadas = $request->input('parcelas');
                if (is_array($editadas) && count($editadas)) {
                    // Parcelas conferidas/editadas na tela: a soma precisa fechar com o total (validado ao gerar o financeiro).
                    foreach (array_values($editadas) as $k => $pa) {
                        $dt = $this->normalizarDataBanco($pa['data_vencimento'] ?? null);
                        $vl = $this->normalizarNumero($pa['valor'] ?? 0);
                        if (!$dt || $vl <= 0) { throw new \Exception('Parcela ' . ($k + 1) . ' inválida. Corrija na tabela "Parcelas financeiras desta nota": preencha o Vencimento e um Valor maior que zero.'); }
                        $parcelas[] = ['parcela' => $k + 1, 'dias' => max(0, (int) round((strtotime($dt) - strtotime($request->dt_chegada)) / 86400)), 'data_vencimento' => $dt, 'valor' => $vl];
                    }
                } else {
                    $parcelas = $this->parcelasDaCondicao($request->cond_pagamento, $request->dt_chegada, $totalNota);
                }
            }

            $nfcId = $db->table('nfc')->insertGetId([
                'id_fornecedor' => $pedido->fornecedor_id, 'dt_emissao' => $request->dt_emissao, 'dt_chegada' => $request->dt_chegada,
                'nr_nota' => $nrNota, 'nr_serie' => $nrSerie, 'vl_despesas' => $frete, 'vl_desconto' => 0, 'vl_total' => $totalNota,
                'id_centro_custo' => $pedido->id_centro_custo, 'id_conta' => $contaNota ?: null, 'cond_pagamento' => $request->cond_pagamento ?: null,
                'nf_id_origem' => 0, 'tipo_nota' => 'Compra', 'dev_compensada' => null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($linhas as $l) {
                $pi = $l['pi'];
                $nfcItemId = $db->table('nfc_itens')->insertGetId([
                    'id_nfc' => $nfcId, 'id_prod' => $pi->produto_id, 'und' => $pi->und, 'qtd' => $l['qtd'], 'vl_unt' => $l['unit'], 'vl_total' => $l['total'],
                    'vl_despesa_rateada' => 0, 'vl_desconto_item' => 0, 'vl_custo_operacao' => $l['total'], 'id_centro_custo' => $pedido->id_centro_custo,
                    'nf_id_origem' => 0, 'nf_itens_id_origem' => 0, 'pedido_id' => $pedido->id, 'pedido_item_id' => $pi->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $saldoPos = max($l['saldo'] - $l['qtd'], 0);
                $db->table('pedido_recebimentos')->insert([
                    'pedido_id' => $pedido->id, 'pedido_item_id' => $pi->id, 'nfc_id' => $nfcId, 'nfc_item_id' => $nfcItemId,
                    'qtd_pedida' => $pi->quantidade, 'qtd_saldo_anterior' => max($l['saldo'], 0), 'qtd_nota' => $l['qtd'], 'qtd_saldo_posterior' => $saldoPos, 'qtd_excesso' => 0,
                    'valor_unit_pedido' => $l['unitPedido'], 'valor_unit_nota' => $l['unit'],
                    'divergencia_preco' => abs($l['unit'] - $l['unitPedido']) > \App\Services\Pedido\PedidoRecebimentoService::TOLERANCIA_PRECO ? 1 : 0,
                    'justificativa' => null, 'usuario_id' => \Illuminate\Support\Facades\Auth::id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            if ($parcelas) {
                $this->gerarFinanceiroDaNota($nfcId, Request::create('/', 'POST', [
                    'nr_nota' => $nrNota, 'dt_emissao' => $request->dt_emissao, 'dt_chegada' => $request->dt_chegada, 'fornecedor_id' => $pedido->fornecedor_id,
                    'id_conta' => $contaNota ?: null, 'id_centro_custo' => $pedido->id_centro_custo, 'parcelas_json' => json_encode($parcelas),
                ]), $totalNota);
            }

            $obs = trim((string) $request->obs);
            $servico->historico((int) $pedido->id, (int) $nfcId, 'NF_VINCULADA',
                'NF manual ' . $nrNota . '/' . $nrSerie . ' vinculada a ' . count($linhas) . ' item(ns), ' . round(array_sum(array_column($linhas, 'qtd')), 3) . ' un., total R$ '
                . number_format($totalNota, 2, ',', '.') . ($parcelas ? ', ' . count($parcelas) . ' parcela(s)' : ', sem parcelas') . '.' . ($obs !== '' ? ' Obs.: ' . $obs : ''));
            $statusPedido = $servico->recalcular((int) $pedido->id);

            $statusSolicitacao = $this->atualizarStatusSolicitacao($db, $pedido->solicitacao_compra_id);
            $db->commit();
        } catch (\Throwable $e) {
            try { $db->rollBack(); } catch (\Throwable $e2) { /* sem transacao ativa */ }
            if ($nfcId) {
                $db->table('fluxo')->where('id_nfc', $nfcId)->delete();
                $db->table('pedido_recebimentos')->where('nfc_id', $nfcId)->delete();
                $db->table('nfc_itens')->where('id_nfc', $nfcId)->delete();
                $db->table('nfc')->where('Id', $nfcId)->delete();
                $servico->recalcular((int) $request->pedido_id);
            }
            return $this->respostaErro($request, $e->getMessage(), 422);
        }

        if ($statusSolicitacao && $pedido->solicitacao_compra_id) {
            try { app(\App\Services\BotCompras\Avisos::class)->statusSolicitacao($conexao, (int) $pedido->solicitacao_compra_id, \Illuminate\Support\Facades\Auth::id()); } catch (\Throwable $e) { report($e); }
        }
        $saldoRestante = (float) $db->table('pedido_items')->where('pedido_id', $pedido->id)->sum('quantidade_saldo');
        return response()->json([
            'status' => 'success', 'message' => 'Nota ' . $nrNota . ' registrada' . ($saldoRestante > 0 ? '; saldo pendente do pedido: ' . round($saldoRestante, 3) . '.' : '; pedido recebido por completo.'),
            'pedido_status' => $statusPedido, 'rotulo' => \App\Services\Pedido\PedidoRecebimentoService::ROTULOS[$statusPedido] ?? $statusPedido, 'saldo_restante' => round($saldoRestante, 3),
        ]);
    }

    /** Parcelas a partir da condicao ("30/60/90", "0", "28 35"): iguais, a ultima leva a diferenca de centavos. Vencimento conta da data de entrada. */
    private function parcelasDaCondicao($condicao, $base, $total): array
    {
        $dias = [];
        foreach (preg_split('/[\s\/,;\-]+/', trim((string) $condicao)) as $d) {
            if ($d !== '' && ctype_digit($d)) { $dias[] = (int) $d; }
        }
        if (!$dias) { $dias = [0]; }
        $n = count($dias);
        $parte = floor($total / $n * 100) / 100;
        $acumulado = 0;
        $parcelas = [];
        foreach ($dias as $k => $d) {
            $valor = $k === $n - 1 ? round($total - $acumulado, 2) : $parte;
            $acumulado += $valor;
            $parcelas[] = ['parcela' => $k + 1, 'dias' => $d, 'data_vencimento' => date('Y-m-d', strtotime($base . ' +' . $d . ' days')), 'valor' => $valor];
        }
        return $parcelas;
    }

    /** Solicitacao so muda de situacao quando tudo foi pedido e recebido (NOTA GERADA); antes disso mantem PEDIDO GERADO/PARCIAL. Retorna o novo status se mudou. */
    private function atualizarStatusSolicitacao($db, $solicitacaoId): ?string
    {
        if (!$solicitacaoId) { return null; }
        $sol = $db->table('solicitacao_compras')->where('id', $solicitacaoId)->lockForUpdate()->first();
        if (!$sol || in_array($sol->status, ['CANCELADO', 'NOTA GERADA'], true)) { return null; }
        $semPedir = $db->table('solicitacao_compra_items')->where('solicitacao_compra_id', $solicitacaoId)->where('quantidade_saldo', '>', 0)->count();
        $semReceber = $db->table('pedido_items as pi')->join('pedido as p', 'p.id', '=', 'pi.pedido_id')->where('p.solicitacao_compra_id', $solicitacaoId)
            ->where('pi.quantidade_saldo', '>', \App\Services\Pedido\PedidoRecebimentoService::EPS)->where('p.status', '<>', 'ENCERRADO')->count();
        if ($semPedir > 0 || $semReceber > 0) { return null; }
        $db->table('solicitacao_compras')->where('id', $solicitacaoId)->update(['status' => 'NOTA GERADA', 'updated_at' => now()]);
        return 'NOTA GERADA';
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

        // situacao final (divergente/encerrado) e historico vem do servico de recebimento
        try {
            app(\App\Services\Pedido\PedidoRecebimentoService::class)->recalcular((int) $pedidoId);
        } catch (\Throwable $e) {
            report($e);
        }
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
                'A soma das parcelas (R$ ' . number_format($somaParcelas, 2, ',', '.') .
                ') é diferente do total da nota (R$ ' . number_format($valorTotalNota, 2, ',', '.') .
                '). Corrija a coluna "Valor" na tabela "Parcelas financeiras desta nota" ou clique em "Recalcular".'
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
