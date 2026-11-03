@extends('layouts.model')

@section('content')
    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="80%">
                <h3>
                    <i class="fas fa-file-invoice-dollar"></i> Registrar Entrada da Nota
                </h3>
            </td>
        </tr>
    </table>
    <hr>

    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp


        <form action="{{ route('pedidoEntradaNota.salvar') }}" id="entrada-nota" name="entrada-nota" method="POST">
            @csrf

            <input type="hidden" name="route" id="route" value="{{ '/pedido/entrada-nota/salvar' }}">
            <input type="hidden" name="type" id="type" value="POST">
            <input type="hidden" name="solicitacao_compra_id" value="{{ $solicitacao_compra_id ?? '' }}">

            <div style="display:none;">
                <input type="hidden" name="fornecedor_id" value="{{ $fornecedor_id }}">

                <input type="hidden"
                    name="id_centro_custo"
                    value="{{ old('id_centro_custo', optional($pedidos->first())->id_centro_custo) }}">

                <input type="hidden"
                    name="id_conta"
                    value="{{ old('id_conta', optional($pedidos->first())->id_conta) }}">
            </div>


            <div class="row fonte-10">

                <div class="form-group col-md-2">
                    Nº Nota:
                    <input type="text" name="nr_nota" class="form-control fonte-10" value="{{ old('nr_nota') }}"
                        required>
                </div>

                <div class="form-group col-md-1">
                    Série:
                    <input type="text" name="nr_serie" class="form-control fonte-10" value="1" readonly>
                </div>

                <div class="form-group col-md-2">
                    Data Emissão:
                    <input type="date" name="dt_emissao" id="dt_emissao" class="form-control fonte-10"
                        value="{{ old('dt_emissao', date('Y-m-d')) }}">
                </div>

                <div class="form-group col-md-2">
                    Data Chegada:
                    <input type="date" name="dt_chegada" id="dt_chegada" class="form-control fonte-10"
                        value="{{ old('dt_chegada', date('Y-m-d')) }}" required>
                </div>

                <div class="form-group col-md-3">
                    Fornecedor:
                    <input type="text" class="form-control fonte-10"
                        value="{{ ($fornecedor->Cod ?? $fornecedor_id) . ' - ' . ($fornecedor->Razao ?? '') }}" readonly>
                </div>

                <div class="form-group col-md-2">
                    Cond. Pagamento:
                    <input type="text" name="cond_pagamento" id="cond_pagamento" class="form-control fonte-10"
                        value="{{ old('cond_pagamento', $cond_pagamento_origem ?? '') }}" placeholder="Ex: 30/60/90">
                </div>

            </div>

            <div class="row fonte-10">

                <div class="form-group col-md-2">
                    Dia Fixo:
                    <select name="usar_dia_fixo" id="usar_dia_fixo" class="form-control fonte-10">
                        <option value="N" {{ old('usar_dia_fixo') == 'N' ? 'selected' : '' }}>Não</option>
                        <option value="S" {{ old('usar_dia_fixo') == 'S' ? 'selected' : '' }}>Sim</option>
                    </select>
                </div>

                <div class="form-group col-md-2">
                    Dia:
                    <input type="number" name="dia_fixo_pagamento" id="dia_fixo_pagamento" class="form-control fonte-10"
                        min="1" max="31" value="{{ old('dia_fixo_pagamento') }}" placeholder="Ex: 10">
                </div>

                <div class="form-group col-md-2">
                    Despesas:
                    <input type="text" name="vl_despesas" id="vl_despesas" class="form-control fonte-10"
                        value="{{ old('vl_despesas', '0,00') }}">
                </div>

                <div class="form-group col-md-2">
                    Desconto:
                    <input type="text" name="vl_desconto" id="vl_desconto" class="form-control fonte-10"
                        value="{{ old('vl_desconto', '0,00') }}">
                </div>

                <div class="form-group col-md-4">
                    <small class="text-muted fonte-10">
                        Se usar dia fixo, as parcelas vencerão sempre no mesmo dia do mês.
                    </small>
                </div>

            </div>

        </div>

        <br>

        <table class="table table-bordered table-condensed table-striped fonte-10">
            <thead>
                <tr>
                    <th width="7%">Pedido</th>
                    <th width="7%">Produto</th>
                    <th width="28%">Descrição</th>
                    <th width="6%">Und</th>
                    <th width="8%" class="text-right">Qtd Pedido</th>
                    <th width="8%" class="text-right">Recebida</th>
                    <th width="8%" class="text-right">Saldo</th>
                    <th width="9%">Qtd Entrada</th>
                    <th width="9%">Valor Unit.</th>
                    <th width="10%" class="text-right">Total</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($itens as $index => $item)
                    <tr>
                        <td align="center">
                            {{ $item->nr_pedido }}

                            <input type="hidden" name="itens[{{ $index }}][pedido_id]"
                                value="{{ $item->pedido_id }}">
                            <input type="hidden" name="itens[{{ $index }}][pedido_item_id]"
                                value="{{ $item->pedido_item_id }}">
                        </td>

                        <td align="center">
                            {{ $item->produto_id }}
                            <input type="hidden" name="itens[{{ $index }}][produto_id]"
                                value="{{ $item->produto_id }}">
                        </td>

                        <td>
                            {{ $item->descricao }}
                            <input type="hidden" name="itens[{{ $index }}][descricao]"
                                value="{{ $item->descricao }}">
                        </td>

                        <td align="center">
                            {{ $item->und }}
                            <input type="hidden" name="itens[{{ $index }}][und]" value="{{ $item->und }}">
                        </td>

                        <td align="right">
                            {{ number_format($item->quantidade, 3, ',', '.') }}
                        </td>

                        <td align="right">
                            {{ number_format($item->quantidade_recebida, 3, ',', '.') }}
                        </td>

                        <td align="right">
                            {{ number_format($item->quantidade_saldo, 3, ',', '.') }}
                        </td>

                        <td>
                            <input type="text" name="itens[{{ $index }}][qtd_entrada]"
                                class="form-control fonte-10 qtd-entrada" data-saldo="{{ $item->quantidade_saldo }}"
                                data-desconto-unit="{{ round($item->desconto_unit ?? 0, 8) }}"
                                data-frete-unit="{{ round($item->frete_unit ?? 0, 8) }}"
                                value="{{ number_format($item->quantidade_saldo, 3, ',', '.') }}">
                        </td>

                        <td>
                            <input type="text" name="itens[{{ $index }}][valor_unitario]"
                                class="form-control fonte-10 valor-unitario"
                                value="{{ number_format($item->valor_unitario, 2, ',', '.') }}">
                        </td>

                        <td align="right" class="total-linha">
                            {{ number_format($item->quantidade_saldo * $item->valor_unitario, 2, ',', '.') }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="row">
            <div class="col-md-12 text-right">
                <h5>
                    Total da Nota:
                    <span id="totalNota">0,00</span>
                </h5>
            </div>
        </div>

        <div class="card mt-3" id="cardParcelas" style="display: none;">
            <div class="card-header fonte-10">
                <strong>Conferência das Parcelas</strong>
            </div>

            <div class="card-body">
                <table class="table table-bordered table-sm fonte-10">
                    <thead>
                        <tr>
                            <th width="10%">Parcela</th>
                            <th width="15%">Dias</th>
                            <th width="25%">Vencimento</th>
                            <th width="25%" class="text-right">Valor</th>
                        </tr>
                    </thead>

                    <tbody id="tbodyParcelas">
                    </tbody>
                </table>

                <small class="text-muted">
                    As parcelas são geradas pela condição de pagamento. Exemplo: 0/30/60/90.
                    As datas e valores podem ser ajustados antes de salvar.
                </small>
            </div>
        </div>

        <br>

        <button type="submit" id="btnSalvarEntradaNota" class="btn btn-success btn-sm">
            <i class="fas fa-save"></i>&nbsp;&nbsp;
            Salvar Entrada e Gerar Financeiro
        </button>

        <a href="{{ $url_retorno ?? route('pedidoEntradaNota.index') }}" class="btn btn-secondary btn-sm">
            <i class="fas fa-arrow-left"></i>&nbsp;&nbsp;
            Voltar
        </a>
        <div class="espaco-final-pagina"></div>

    </form>
@endsection

@push('styles')
<style>
        html,
        body {
            overflow-y: auto !important;
        }

        form {
            padding-bottom: 80px;
        }

        .espaco-final-pagina {
            height: 120px;
        }
    </style>
@endpush

@push('scripts')
<script>
        document.addEventListener('input', function(e) {
            if (
                e.target.classList.contains('qtd-entrada') ||
                e.target.classList.contains('valor-unitario')
            ) {
                calcularTotais();
            }

            if (
                e.target.id === 'cond_pagamento' ||
                e.target.id === 'usar_dia_fixo' ||
                e.target.id === 'dia_fixo_pagamento' ||
                e.target.id === 'vl_despesas' ||
                e.target.id === 'vl_desconto'
            ) {
                calcularTotais();
            }
        });

        document.addEventListener('change', function(e) {
            if (
                e.target.id === 'dt_emissao' ||
                e.target.id === 'dt_chegada' ||
                e.target.id === 'usar_dia_fixo' ||
                e.target.id === 'dia_fixo_pagamento'
            ) {
                gerarParcelasCondicaoPagamento();
            }
        });

        document.addEventListener('DOMContentLoaded', function() {
            calcularTotais();
            gerarParcelasCondicaoPagamento();
        });

        // Despesas (frete) e desconto vindos do pedido: seguem a quantidade da entrada enquanto
        // o usuario nao digitar nesses campos.
        let despesasEditada = false,
            descontoEditado = false;
        document.addEventListener('input', function(e) {
            if (!e.isTrusted) return;
            if (e.target.id === 'vl_despesas') despesasEditada = true;
            if (e.target.id === 'vl_desconto') descontoEditado = true;
        });

        function calcularTotais() {
            let totalItens = 0,
                freteDoPedido = 0,
                descontoDoPedido = 0,
                temDadosDoPedido = false;

            document.querySelectorAll('tbody tr').forEach(function(row) {
                let qtdInput = row.querySelector('.qtd-entrada');
                let valorInput = row.querySelector('.valor-unitario');
                let totalCell = row.querySelector('.total-linha');

                if (!qtdInput || !valorInput || !totalCell) {
                    return;
                }

                let qtd = normalizarNumero(qtdInput.value);
                let valor = normalizarNumero(valorInput.value);
                let saldo = parseFloat(qtdInput.dataset.saldo || 0);

                if (qtd > saldo) {
                    qtd = saldo;
                    qtdInput.value = formatarNumero(saldo, 3);
                }

                if (qtd < 0) {
                    qtd = 0;
                    qtdInput.value = formatarNumero(0, 3);
                }

                let totalLinha = qtd * valor;
                totalItens += totalLinha;

                let descontoUnit = parseFloat(qtdInput.dataset.descontoUnit || 0);
                let freteUnit = parseFloat(qtdInput.dataset.freteUnit || 0);
                if (descontoUnit > 0 || freteUnit > 0) temDadosDoPedido = true;
                descontoDoPedido += qtd * descontoUnit;
                freteDoPedido += qtd * freteUnit;

                totalCell.innerText = formatarNumero(totalLinha, 2);
            });

            if (temDadosDoPedido) {
                if (!despesasEditada) {
                    document.getElementById('vl_despesas').value = formatarNumero(Math.round(freteDoPedido * 100) / 100, 2);
                }
                if (!descontoEditado) {
                    document.getElementById('vl_desconto').value = formatarNumero(Math.round(descontoDoPedido * 100) / 100, 2);
                }
            }

            let despesas = normalizarNumero(document.getElementById('vl_despesas').value);
            let desconto = normalizarNumero(document.getElementById('vl_desconto').value);

            let totalNota = totalItens + despesas - desconto;

            if (totalNota < 0) {
                totalNota = 0;
            }

            document.getElementById('totalNota').innerText = formatarNumero(totalNota, 2);

            gerarParcelasCondicaoPagamento();
        }

        function gerarParcelasCondicaoPagamento() {
            let campoCondicao = document.getElementById('cond_pagamento');
            let campoDataEmissao = document.getElementById('dt_emissao');
            let campoDataChegada = document.getElementById('dt_chegada');
            let totalNotaSpan = document.getElementById('totalNota');

            let campoUsarDiaFixo = document.getElementById('usar_dia_fixo');
            let campoDiaFixo = document.getElementById('dia_fixo_pagamento');

            let cardParcelas = document.getElementById('cardParcelas');
            let tbodyParcelas = document.getElementById('tbodyParcelas');

            if (!campoCondicao || !campoDataEmissao || !campoDataChegada || !totalNotaSpan) {
                return;
            }

            let condicao = campoCondicao.value;
            let dataBase = campoDataEmissao.value || campoDataChegada.value;
            let totalNota = normalizarNumero(totalNotaSpan.innerText);

            let usarDiaFixo = campoUsarDiaFixo && campoUsarDiaFixo.value === 'S';
            let diaFixo = campoDiaFixo ? parseInt(campoDiaFixo.value) : null;

            tbodyParcelas.innerHTML = '';

            if (!condicao || !dataBase || totalNota <= 0) {
                cardParcelas.style.display = 'none';
                return;
            }

            let dias = condicao
                .split('/')
                .map(function(valor) {
                    return parseInt(valor.trim());
                })
                .filter(function(valor) {
                    return !isNaN(valor) && valor >= 0;
                });

            if (dias.length === 0) {
                cardParcelas.style.display = 'none';
                return;
            }

            if (usarDiaFixo && (!diaFixo || diaFixo < 1 || diaFixo > 31)) {
                cardParcelas.style.display = 'none';
                return;
            }

            cardParcelas.style.display = 'block';

            let valorBase = Math.floor((totalNota / dias.length) * 100) / 100;
            let totalDistribuido = 0;

            dias.forEach(function(dia, index) {
                let valorParcela = valorBase;

                if (index === dias.length - 1) {
                    valorParcela = totalNota - totalDistribuido;
                }

                totalDistribuido += valorParcela;

                let vencimento = '';

                if (usarDiaFixo) {
                    vencimento = calcularDataVencimentoDiaFixo(dataBase, dia, diaFixo);
                } else {
                    vencimento = calcularDataVencimento(dataBase, dia);
                }

                tbodyParcelas.innerHTML += `
                    <tr>
                        <td align="center">
                            ${index + 1}
                            <input type="hidden" name="parcelas[${index}][parcela]" value="${index + 1}">
                        </td>

                        <td align="center">
                            ${dia}
                            <input type="hidden" name="parcelas[${index}][dias]" value="${dia}">
                        </td>

                        <td>
                            <input type="date"
                                   name="parcelas[${index}][data_vencimento]"
                                   class="form-control fonte-10"
                                   value="${vencimento}">
                        </td>

                        <td>
                            <input type="text"
                                   name="parcelas[${index}][valor]"
                                   class="form-control fonte-10 text-right parcela-valor"
                                   value="${formatarNumero(valorParcela, 2)}">
                        </td>
                    </tr>
                `;
            });
        }

        function calcularDataVencimento(dataBase, dias) {
            let data = new Date(dataBase + 'T00:00:00');

            data.setDate(data.getDate() + dias);

            let ano = data.getFullYear();
            let mes = String(data.getMonth() + 1).padStart(2, '0');
            let dia = String(data.getDate()).padStart(2, '0');

            return ano + '-' + mes + '-' + dia;
        }

        function calcularDataVencimentoDiaFixo(dataBase, dias, diaFixo) {
            let dataReferencia = new Date(dataBase + 'T00:00:00');

            dataReferencia.setDate(dataReferencia.getDate() + dias);

            let ano = dataReferencia.getFullYear();
            let mes = dataReferencia.getMonth();

            let ultimoDiaMes = new Date(ano, mes + 1, 0).getDate();

            let diaFinal = diaFixo;

            if (diaFinal > ultimoDiaMes) {
                diaFinal = ultimoDiaMes;
            }

            let dataFinal = new Date(ano, mes, diaFinal);

            let anoFinal = dataFinal.getFullYear();
            let mesFinal = String(dataFinal.getMonth() + 1).padStart(2, '0');
            let diaFinalFormatado = String(dataFinal.getDate()).padStart(2, '0');

            return anoFinal + '-' + mesFinal + '-' + diaFinalFormatado;
        }

        function normalizarNumero(valor) {
            if (!valor) {
                return 0;
            }

            valor = valor.toString();
            valor = valor.replace('R$', '');
            valor = valor.replace(/\s/g, '');
            valor = valor.replace(/\./g, '');
            valor = valor.replace(',', '.');

            let numero = parseFloat(valor);

            if (isNaN(numero)) {
                return 0;
            }

            return numero;
        }

        function formatarNumero(valor, casas) {
            valor = parseFloat(valor || 0);

            return valor.toLocaleString('pt-BR', {
                minimumFractionDigits: casas,
                maximumFractionDigits: casas
            });
        }
    </script>
<script src="{{ asset('js/projeto/entradaNota.js?v=' . $version_js) }}"></script>
@endpush
