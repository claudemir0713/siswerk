<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Pedido Fornecedor - {{ $pedido->nr_pedido ?? $pedido->id }}</title>

    <style>
        body {
            font-family: dejavusans, Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #222;
            margin: 0;
        }

        .cabecalho {
            width: 100%;
            border-bottom: 2px solid #333;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .tabela-cabecalho {
            width: 100%;
            border-collapse: collapse;
        }

        .tabela-cabecalho td {
            border: none;
            vertical-align: top;
            padding: 0;
        }

        .logo-box {
            vertical-align: middle;
            text-align: right;
            padding-right: 4mm;
        }

        .logo-empresa {
            width: 34mm;
            height: auto;
        }

        .empresa-nome {
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            line-height: 1.15;
        }

        .empresa-dados {
            font-size: 8.5px;
            line-height: 1.35;
            margin-top: 3px;
        }

        .titulo-documento {
            text-align: right;
            font-size: 16px;
            font-weight: bold;
            margin-top: 2px;
        }

        .subtitulo-documento {
            text-align: right;
            font-size: 9px;
            color: #555;
            margin-top: 3px;
        }

        .box {
            border: 1px solid #bbb;
            border-radius: 3px;
            padding: 7px;
            margin-bottom: 8px;
        }

        .box-title {
            font-weight: bold;
            font-size: 11px;
            margin-bottom: 5px;
            color: #222;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #eeeeee;
            border: 1px solid #bfbfbf;
            padding: 5px;
            font-size: 9px;
            font-weight: bold;
        }

        td {
            border: 1px solid #c9c9c9;
            padding: 4px;
            font-size: 9px;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .text-left {
            text-align: left;
        }

        .total-box {
            width: 35%;
            margin-left: 65%;
            margin-top: 6px;
        }

        .observacao {
            min-height: 35px;
            white-space: pre-line;
            font-size: 9px;
        }

        .assinaturas {
            width: 100%;
            margin-top: 35px;
        }

        .assinaturas td {
            border: none;
            text-align: center;
            padding-top: 25px;
            font-size: 9px;
        }

        .linha-assinatura {
            border-top: 1px solid #333;
            display: inline-block;
            width: 220px;
            padding-top: 4px;
        }

        .nowrap {
            white-space: nowrap;
        }
    </style>
</head>
<body>

    <div class="cabecalho">
        <table class="tabela-cabecalho">
            <tr>
                <td width="70%">
                    <div class="empresa-nome">
                        {{ $empresa->razao ?? '' }}
                    </div>

                    <div class="empresa-dados">
                        @if (!empty($empresa->fantasia))
                            Fantasia: {{ $empresa->fantasia }}<br>
                        @endif

                        @if (!empty($empresa->cnpj))
                            CNPJ: {{ $empresa->cnpj }}
                        @endif

                        @if (!empty($empresa->insc_est))
                            &nbsp;&nbsp; I.E.: {{ $empresa->insc_est }}
                        @endif

                        <br>

                        @if (!empty($empresa->endereco))
                            {{ $empresa->endereco }}
                        @endif

                        @if (!empty($empresa->bairro))
                            - {{ $empresa->bairro }}
                        @endif

                        @if (!empty($empresa->cidade))
                            - {{ $empresa->cidade }}
                        @endif

                        @if (!empty($empresa->uf))
                            / {{ $empresa->uf }}
                        @endif

                        @if (!empty($empresa->cep))
                            - CEP: {{ $empresa->cep }}
                        @endif

                        @if (!empty($empresa->telefone))
                            <br>Telefone: {{ $empresa->telefone }}
                        @endif
                    </div>
                </td>

                <td width="30%">
                    <div>
                        @if (!empty($logoPathPdf))
                            <img  src="{{ $logoPathPdf }}" width="150">
                        @endif
                    </div>
                    <div class="titulo-documento">
                        Pedido de Compra
                    </div>

                    <div class="subtitulo-documento">
                        Nº {{ $pedido->nr_pedido ?? $pedido->id }}
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <div class="box">
        <div class="box-title">Dados do Pedido</div>

        <table>
            <tr>
                <td width="12%"><strong>Código:</strong></td>
                <td width="12%">{{ $pedido->id ?? '' }}</td>

                <td width="13%"><strong>Nº Pedido:</strong></td>
                <td width="20%">{{ $pedido->nr_pedido ?? '' }}</td>

                <td width="13%"><strong>Status:</strong></td>
                <td width="30%">{{ $pedido->status ?? '' }}</td>
            </tr>

            <tr>
                <td><strong>Fornecedor:</strong></td>
                <td colspan="3">
                    {{-- @if (!empty($pedido->fornecedor_nome))
                        {{ $pedido->fornecedor_cod ?? $pedido->fornecedor_id }} - {{ $pedido->fornecedor_nome }}
                    @elseif (!empty($pedido->fornecedor_id))
                        {{ $pedido->fornecedor_id }}
                    @endif --}}
                </td>

                <td><strong>Cond. Pgto:</strong></td>
                <td>{{ $pedido->cond_pgto ?? '' }}</td>
            </tr>

            <tr>
                <td><strong>Data Pedido:</strong></td>
                <td>
                    {{ !empty($pedido->data_pedido) ? date('d/m/Y', strtotime($pedido->data_pedido)) : '' }}
                </td>

                <td><strong>Data Entrega:</strong></td>
                <td>
                    {{ !empty($pedido->data_entrega) ? date('d/m/Y', strtotime($pedido->data_entrega)) : '' }}
                </td>

                <td><strong>Total:</strong></td>
                <td class="text-right">
                    {{ number_format($totalPedido ?? 0, 2, ',', '.') }}
                </td>
            </tr>

            <tr>
                <td><strong>Centro Custo:</strong></td>
                <td>{{ $pedido->id_centro_custo ?? '' }}</td>

                <td><strong>Conta:</strong></td>
                <td>{{ $pedido->id_conta ?? '' }}</td>

                <td></td>
                <td></td>
            </tr>
        </table>
    </div>

    <div class="box">
        <div class="box-title">Itens do Pedido</div>

        <table>
            <thead>
                <tr>
                    <th width="5%">Item</th>
                    <th width="8%">Produto</th>
                    <th width="43%">Descrição</th>
                    <th width="7%">Und</th>
                    <th width="11%">Qtd</th>
                    <th width="13%">Valor Unit.</th>
                    <th width="13%">Total</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($itens as $index => $item)
                    @php
                        $quantidade = isset($item->quantidade) ? (float) $item->quantidade : 0;
                        $valorUnitario = isset($item->valor_unitario) ? (float) $item->valor_unitario : 0;

                        if (isset($item->valor_total) && (float) $item->valor_total > 0) {
                            $valorTotal = (float) $item->valor_total;
                        } else {
                            $valorTotal = $quantidade * $valorUnitario;
                        }
                    @endphp

                    <tr>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="text-center">{{ $item->produto_id ?? '' }}</td>
                        <td>{{ $item->descricao ?? '' }}</td>
                        <td class="text-center">{{ $item->und ?? '' }}</td>
                        <td class="text-right">{{ number_format($quantidade, 3, ',', '.') }}</td>
                        <td class="text-right">{{ number_format($valorUnitario, 2, ',', '.') }}</td>
                        <td class="text-right">{{ number_format($valorTotal, 2, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center">
                            Nenhum item encontrado para este pedido.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <table class="total-box">
            <tr>
                <td width="55%"><strong>Total do Pedido:</strong></td>
                <td width="45%" class="text-right">
                    <strong>{{ number_format($totalPedido ?? 0, 2, ',', '.') }}</strong>
                </td>
            </tr>
        </table>
    </div>

    <div class="box">
        <div class="box-title">Observação</div>

        <div class="observacao">
            {{ $pedido->obs ?? '' }}
        </div>
    </div>

    <table class="assinaturas">
        <tr>
            <td width="50%">
                <span class="linha-assinatura">Empresa / Compras</span>
            </td>

            <td width="50%">
                <span class="linha-assinatura">Fornecedor</span>
            </td>
        </tr>
    </table>

</body>
</html>