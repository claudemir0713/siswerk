@extends('layouts.model')

@section('content')

<div class="nfm cmp">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-file-invoice"></i></span>
        <div class="cmp-txt">
            <h1>Entrada de Nota por Pedido</h1>
            <p>Localize pedidos com saldo, selecione e gere a entrada da nota.</p>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="nfm-cards">
        <div class="nfm-card nfm-metric"><div><small>Pedidos com saldo</small><strong id="kpiPedidos">—</strong></div><span class="nfm-icon"><i class="fas fa-dolly"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Quantidade pedida</small><strong id="kpiQtd">—</strong></div><span class="nfm-icon roxo"><i class="fas fa-boxes"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Quantidade recebida</small><strong id="kpiRecebida">—</strong></div><span class="nfm-icon verde"><i class="fas fa-check"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Saldo a receber</small><strong id="kpiSaldo">—</strong></div><span class="nfm-icon ambar"><i class="fas fa-hourglass-half"></i></span></div>
    </div>

    <form class="nfm-card nfm-filters" onsubmit="buscarPedidos(); return false;">
        <div class="cmp-grade">
            <div class="nfm-field cmp-2">
                <label for="fornecedor_busca">Fornecedor</label>
                <input type="text" id="fornecedor_busca" name="fornecedor_busca" list="lista_fornecedores" autocomplete="off" placeholder="Digite código ou razão social">
                <datalist id="lista_fornecedores">
                    @foreach($fornecedores as $fornecedor)
                        <option value="{{ $fornecedor->Cod }} - {{ $fornecedor->Razao }}"></option>
                    @endforeach
                </datalist>
            </div>
            <div class="nfm-field"><label for="nr_pedido">Nº Pedido</label><input type="text" id="nr_pedido" name="nr_pedido"></div>
            <div class="nfm-field"><label for="data_inicial">Data inicial</label><input type="date" id="data_inicial" name="data_inicial"></div>
            <div class="nfm-field"><label for="data_final">Data final</label><input type="date" id="data_final" name="data_final"></div>
            <button class="nfm-btn primary" type="submit"><i class="fas fa-search"></i> Pesquisar</button>
        </div>
    </form>

    <form method="POST" action="{{ route('pedidoEntradaNota.montarEntrada') }}" id="formPedidos" class="nfm-card">
        @csrf
        <div class="nfm-table-title"><h3>Pedidos com saldo</h3></div>
        <div class="nfm-table-wrap">
        <table class="nfm-table compacta">
            <thead>
                <tr>
                    <th class="c">Sel.</th><th>Pedido</th><th>Fornecedor</th><th>Obra</th><th>Etapa</th><th>Data Pedido</th><th>Entrega</th><th>Status</th><th class="r">Qtd Pedido</th><th class="r">Recebida</th><th class="r">Saldo</th>
                </tr>
            </thead>

            <tbody id="tbodyPedidos">
                <tr>
                    <td colspan="11" class="nfm-vazio"><i class="fas fa-search"></i>Informe os filtros e clique em pesquisar.</td>
                </tr>
            </tbody>
        </table>
        </div>
        <div class="cmp-barra">
            <button type="submit" class="nfm-btn cmp-bt-escuro"><i class="fas fa-file-invoice-dollar"></i> Gerar Entrada da Nota</button>
        </div>
    </form>
</div>

    <script>
        function buscarPedidos() {
            let fornecedorBusca = document.getElementById('fornecedor_busca').value;
            let nrPedido = document.getElementById('nr_pedido').value;
            let dataInicial = document.getElementById('data_inicial').value;
            let dataFinal = document.getElementById('data_final').value;

            if (!fornecedorBusca && !nrPedido) {
                Swal.fire({ type: 'warning', title: 'Informe o fornecedor ou o número do pedido.' });
                return;
            }

            let url = "{{ route('pedidoEntradaNota.buscarPedidosComSaldo') }}";
            url += "?fornecedor_busca=" + encodeURIComponent(fornecedorBusca);
            url += "&nr_pedido=" + encodeURIComponent(nrPedido);
            url += "&data_inicial=" + encodeURIComponent(dataInicial);
            url += "&data_final=" + encodeURIComponent(dataFinal);

            indicadores(null);
            Swal.fire({ title: 'Buscando pedidos…', text: 'Aguarde.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); } });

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
                    throw new Error(text);
                }

                return JSON.parse(text);
            })
            .then(data => {
                Swal.close();
                indicadores(data.success ? (data.pedidos || []) : null);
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
                Swal.fire({ type: 'error', title: 'Erro ao buscar pedidos', text: 'Tente novamente. Detalhes no console do navegador.' });
            });
        }

        function indicadores(pedidos) {
            const soma = campo => formatarNumero(pedidos.reduce((s, p) => s + parseFloat(p[campo] || 0), 0), 3);
            document.getElementById('kpiPedidos').textContent = pedidos ? pedidos.length : '—';
            document.getElementById('kpiQtd').textContent = pedidos ? soma('quantidade_total') : '—';
            document.getElementById('kpiRecebida').textContent = pedidos ? soma('quantidade_recebida') : '—';
            document.getElementById('kpiSaldo').textContent = pedidos ? soma('quantidade_saldo') : '—';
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
    @include('compras._assets')

@endsection
