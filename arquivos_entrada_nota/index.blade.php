@extends('layouts.model')

@section('content')

    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="80%">
                <h3>
                    <i class="fas fa-file-invoice"></i> Entrada de Nota por Pedido
                </h3>
            </td>
        </tr>
    </table>
    <hr>

    @if(session('success'))
        <div class="alert alert-success fonte-10">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger fonte-10">
            {{ session('error') }}
        </div>
    @endif

    <div class="row">
        <div class="form-group col-md-1">
            <button class="btn btn-primary btn-sm"
                    type="button"
                    data-toggle="collapse"
                    data-target="#collapseFiltros"
                    aria-expanded="true"
                    aria-controls="collapseFiltros">
                <span class="fas fa-filter"></span> Filtros
            </button>
        </div>
    </div>

    <div class="collapse show" id="collapseFiltros">
        <div class="card card-body">


                <div class="row fonte-10">

                    <div class="form-group col-md-3">
                        Fornecedor:
                        <input class="form-control fonte-10"
                               type="text"
                               id="fornecedor_busca"
                               name="fornecedor_busca"
                               list="lista_fornecedores"
                               autocomplete="off"
                               placeholder="Digite código ou razão social">

                        <datalist id="lista_fornecedores">
                            @foreach($fornecedores as $fornecedor)
                                <option value="{{ $fornecedor->Cod }} - {{ $fornecedor->Razao }}"></option>
                            @endforeach
                        </datalist>
                    </div>

                    <div class="form-group col-md-2">
                        Nº Pedido:
                        <input class="form-control fonte-10"
                               type="text"
                               id="nr_pedido"
                               name="nr_pedido">
                    </div>

                    <div class="form-group col-md-2">
                        Data Inicial:
                        <input class="form-control fonte-10"
                               type="date"
                               id="data_inicial"
                               name="data_inicial">
                    </div>

                    <div class="form-group col-md-2">
                        Data Final:
                        <input class="form-control fonte-10"
                               type="date"
                               id="data_final"
                               name="data_final">
                    </div>

                    <div class="form-group col-md-2">
                        &nbsp;<br>
                        <button class="btn btn-primary btn-sm"
                                type="button"
                                onclick="buscarPedidos()">
                            <span class="fas fa-play"></span> Pesquisar
                        </button>
                    </div>

                </div>
            </form>

        </div>
        <br>
    </div>

    <form method="POST" action="{{ route('pedidoEntradaNota.montarEntrada') }}" id="formPedidos">
        @csrf

        <table class="table table-bordered table-condensed table-striped fonte-10">
            <thead>
                <tr>
                    <th width="4%" align="center">Sel.</th>
                    <th width="8%">Pedido</th>
                    <th width="18%">Fornecedor</th>
                    <th width="15%">Obra</th>
                    <th width="12%">Etapa</th>
                    <th width="8%">Data Pedido</th>
                    <th width="8%">Entrega</th>
                    <th width="7%">Status</th>
                    <th width="7%" class="text-right">Qtd Pedido</th>
                    <th width="7%" class="text-right">Recebida</th>
                    <th width="6%" class="text-right">Saldo</th>
                </tr>
            </thead>

            <tbody id="tbodyPedidos">
                <tr>
                    <td colspan="11" align="center">
                        Informe os filtros e clique em pesquisar.
                    </td>
                </tr>
            </tbody>
        </table>

        <button type="submit" class="btn btn-success btn-sm">
            <i class="fas fa-file-invoice-dollar"></i>&nbsp;&nbsp;
            Gerar Entrada da Nota
        </button>

    </form>

    <script>
        function buscarPedidos() {
            let fornecedorBusca = document.getElementById('fornecedor_busca').value;
            let nrPedido = document.getElementById('nr_pedido').value;
            let dataInicial = document.getElementById('data_inicial').value;
            let dataFinal = document.getElementById('data_final').value;

            if (!fornecedorBusca && !nrPedido) {
                alert('Informe o fornecedor ou o número do pedido.');
                return;
            }

            let url = "{{ route('pedidoEntradaNota.buscarPedidosComSaldo') }}";
            url += "?fornecedor_busca=" + encodeURIComponent(fornecedorBusca);
            url += "&nr_pedido=" + encodeURIComponent(nrPedido);
            url += "&data_inicial=" + encodeURIComponent(dataInicial);
            url += "&data_final=" + encodeURIComponent(dataFinal);

            fetch(url, {
                headers: {
                    'Accept': 'application/json'
                }
            })
            .then(async response => {
                const text = await response.text();

                if (!response.ok) {
                    console.log('Erro HTTP:', response.status);
                    console.log(text);
                    alert('Erro ao buscar pedidos. Veja o console do navegador.');
                    throw new Error(text);
                }

                return JSON.parse(text);
            })
            .then(data => {
                let tbody = document.getElementById('tbodyPedidos');
                tbody.innerHTML = '';

                if (!data.success) {
                    tbody.innerHTML = `
                        <tr>
                            <td colspan="11" align="center" class="text-danger">
                                ${data.message}
                            </td>
                        </tr>
                    `;
                    return;
                }

                if (!data.pedidos || data.pedidos.length === 0) {
                    tbody.innerHTML = `
                        <tr>
                            <td colspan="11" align="center">
                                Nenhum pedido com saldo encontrado.
                            </td>
                        </tr>
                    `;
                    return;
                }

                data.pedidos.forEach(function(pedido) {
                    let fornecedorTexto = '';

                    if (pedido.fornecedor_nome) {
                        fornecedorTexto = (pedido.fornecedor_id ?? '') + ' - ' + pedido.fornecedor_nome;
                    } else if (pedido.fornecedor_id) {
                        fornecedorTexto = pedido.fornecedor_id;
                    }

                    tbody.innerHTML += `
                        <tr>
                            <td align="center">
                                <input type="checkbox" name="pedido_ids[]" value="${pedido.id}">
                            </td>

                            <td align="center">${pedido.nr_pedido ?? ''}</td>

                            <td title="${escapeHtml(fornecedorTexto)}">
                                ${escapeHtml(fornecedorTexto)}
                            </td>

                            <td>${pedido.obra ?? ''}</td>
                            <td>${pedido.etapa ?? ''}</td>
                            <td align="center">${formatarData(pedido.data_pedido)}</td>
                            <td align="center">${formatarData(pedido.data_entrega)}</td>
                            <td align="center">${pedido.status ?? ''}</td>
                            <td align="right">${formatarNumero(pedido.quantidade_total, 3)}</td>
                            <td align="right">${formatarNumero(pedido.quantidade_recebida, 3)}</td>
                            <td align="right">${formatarNumero(pedido.quantidade_saldo, 3)}</td>
                        </tr>
                    `;
                });
            })
            .catch(error => {
                console.log('Erro final:', error);
            });
        }

        function formatarNumero(valor, casas) {
            valor = parseFloat(valor || 0);

            return valor.toLocaleString('pt-BR', {
                minimumFractionDigits: casas,
                maximumFractionDigits: casas
            });
        }

        function formatarData(data) {
            if (!data) {
                return '';
            }

            let partes = data.split('-');

            if (partes.length !== 3) {
                return data;
            }

            return partes[2] + '/' + partes[1] + '/' + partes[0];
        }

        function escapeHtml(texto) {
            if (texto === null || texto === undefined) {
                return '';
            }

            return String(texto)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');
        }
    </script>

@endsection
