@extends('layouts.model')

@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp

    <script src="{{ asset('js/projeto/pedido.js?v=' . $version_js) }}"></script>

    <form id="cadastro-pedido" method="post" enctype="multipart/form-data" class="fonte-10">
        @csrf

        <input type="hidden" name="route" id="route" value="{{ route('pedido.salvarImportacaoExcel') }}">
        <input type="hidden" name="type" id="type" value="POST">

        {{-- Campos ocultos vindos da planilha --}}
        <input type="hidden" name="obra" id="obra">
        <input type="hidden" name="etapa" id="etapa">
        <input type="hidden" name="obs" id="obs">

        <div class="row">
            <div class="form-group col-md-8">
                <h3 class="x fonte-16">
                    <i class="fas fa-file-excel"></i> Importar Pedido por Excel
                </h3>
            </div>

            <div class="form-group col-md-2" align="right">
                <a href="{{ route('pedido.listAll') }}" class="btn btn-secondary btn-sm btn-block fonte-10">
                    <i class="fas fa-arrow-left"></i>&nbsp;&nbsp;
                    <span>Voltar</span>
                </a>
            </div>

            <div class="col-md-2" align="right">
                <button type="submit" class="btn btn-success btn-sm btn-block fonte-10">
                    <i class="fas fa-save"></i>&nbsp;&nbsp;
                    Salvar Pedido
                </button>
            </div>
        </div>

        <div class="card mb-3 card-compacto">
            <div class="card-header fonte-10">
                <strong>Dados do Pedido</strong>
            </div>

            <div class="card-body fonte-10">

                <div class="row">
                    <div class="form-group col-md-3">
                        <label for="fornecedor_id" class="fonte-10">Fornecedor:</label>
                        <select name="fornecedor_id" id="fornecedor_id" class="form-control fonte-10">
                            <option value="">Selecione</option>

                            @foreach ($fornecedores as $fornecedor)
                                <option value="{{ $fornecedor->Cod }}">
                                    {{ $fornecedor->Razao }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group col-md-3">
                        <label for="id_centro_custo" class="fonte-10">Centro de Custo:</label>
                        <select name="id_centro_custo" id="id_centro_custo" class="form-control fonte-10">
                            <option value="">Selecione</option>

                            @foreach ($centros_custo as $centro)
                                <option value="{{ $centro->Cod }}">
                                    {{ $centro->Cod }}-{{ $centro->Ca }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group col-md-3">
                        <label for="id_conta" class="fonte-10">Conta:</label>
                        <select name="id_conta" id="id_conta" class="form-control fonte-10">
                            <option value="">Selecione</option>

                            @foreach ($contas as $conta)
                                <option value="{{ $conta->Cod }}">
                                    {{ $conta->Conta }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="form-group col-md-3">
                        <label for="arquivo" class="fonte-10">
                            Arquivo Excel
                            <span class="text-danger">*</span>
                        </label>

                        <input type="file" name="arquivo" id="arquivo" class="form-control fonte-10"
                            accept=".xlsx,.xls,.xlsm">

                        <small class="form-text text-muted fonte-10 texto-arquivo-excel">
                            Ao selecionar, a leitura será feita automaticamente.
                        </small>
                    </div>
                </div>

                <div class="row">
                    <div class="form-group col-md-2">
                        <label for="nr_pedido" class="fonte-10">Nº Pedido:</label>
                        <input type="text" name="nr_pedido" id="nr_pedido" class="form-control fonte-10" required>
                    </div>

                    <div class="form-group col-md-2">
                        <label for="data_pedido" class="fonte-10">Data Pedido:</label>
                        <input type="date" name="data_pedido" id="data_pedido" class="form-control fonte-10">
                    </div>

                    <div class="form-group col-md-2">
                        <label for="data_entrega" class="fonte-10">Data Entrega:</label>
                        <input type="date" name="data_entrega" id="data_entrega" class="form-control fonte-10">
                    </div>

                    <div class="form-group col-md-2">
                        <label for="status" class="fonte-10">Status:</label>
                        <select name="status" id="status" class="form-control fonte-10">
                            <option value="Aberto">Aberto</option>
                            <option value="Aprovado">Aprovado</option>
                            <option value="Cancelado">Cancelado</option>
                            <option value="Finalizado">Finalizado</option>
                        </select>
                    </div>

                    <div class="form-group col-md-2">
                        <label for="cond_pgto" class="fonte-10">Cond. Pgto:</label>
                        <input type="text" name="cond_pgto" id="cond_pgto" class="form-control fonte-10">
                    </div>

                    <div class="form-group col-md-2">
                        <label for="total" class="fonte-10">Valor Total:</label>
                        <input type="text" name="total" id="total" class="form-control fonte-10 text-right"
                            value="0,00" readonly>
                    </div>
                </div>

            </div>
        </div>

        {{-- ITENS DO PEDIDO --}}
        <div class="card mb-3 card-itens-pedido">
            <div class="card-header fonte-10">
                <strong>Itens do Pedido</strong>
            </div>

            <div class="card-body fonte-10">
                <div class="table-responsive area-itens-pedido">
                    <table class="table table-sm table-bordered fonte-10" id="tabela-itens-pedido">
                        <thead>
                            <tr>
                                <th style="width: 60px;">Item</th>
                                <th>Descrição</th>
                                <th style="width: 260px;">Fornecedor</th>
                                <th style="width: 90px;">Cod</th>
                                <th style="width: 100px;">Und</th>
                                <th style="width: 130px;">Quantidade</th>
                                <th style="width: 130px;">Valor Unit.</th>
                                <th style="width: 130px;">Valor Total</th>
                                <th style="width: 60px;">Ação</th>
                            </tr>
                        </thead>

                        <tbody>
                            <tr>
                                <td colspan="9" class="text-center text-muted fonte-10">
                                    Nenhum item carregado.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <small class="text-muted fonte-10">
                    Os itens serão preenchidos automaticamente após selecionar a planilha.
                    O fornecedor por item é opcional. Se não informado, será usado o fornecedor do cabeçalho.
                </small>
            </div>
        </div>
    </form>

    <script>
        $(document).ready(function() {

            let fornecedoresItem = @json(
                $fornecedores->map(function ($fornecedor) {
                        return [
                            'Cod' => $fornecedor->Cod,
                            'Razao' => $fornecedor->Razao,
                        ];
                    })->values());

            $('#arquivo').on('change', function() {
                let arquivo = $('#arquivo')[0].files[0];

                if (!arquivo) {
                    return;
                }

                let formData = new FormData();
                formData.append('arquivo', arquivo);
                formData.append('_token', $('input[name="_token"]').val());

                $.ajax({
                    url: "{{ route('pedido.importar.ler') }}",
                    type: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,

                    beforeSend: function() {
                        Swal.fire({
                            type: 'info',
                            title: 'Lendo planilha...',
                            text: 'Aguarde enquanto os dados são carregados.',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            onOpen: function() {
                                Swal.showLoading();
                            }
                        });
                    },

                    success: function(retorno) {
                        Swal.close();

                        if (retorno.success === false) {
                            Swal.fire({
                                type: 'error',
                                title: 'Atenção',
                                text: retorno.message
                            });

                            return;
                        }

                        preencherPedido(retorno.pedido);
                        preencherItens(retorno.itens);

                        Swal.fire({
                            type: 'success',
                            title: 'Planilha lida com sucesso!',
                            text: retorno.message,
                            timer: 2500,
                            showConfirmButton: false
                        });
                    },

                    error: function(xhr) {
                        Swal.close();

                        let mensagem = 'Erro ao ler a planilha.';

                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            mensagem = xhr.responseJSON.message;
                        }

                        if (xhr.responseJSON && xhr.responseJSON.errors) {
                            mensagem = '';

                            $.each(xhr.responseJSON.errors, function(campo, erros) {
                                mensagem += erros.join('<br>') + '<br>';
                            });
                        }

                        Swal.fire({
                            type: 'error',
                            title: 'Erro na importação',
                            html: mensagem
                        });
                    }
                });
            });

            /*
            |--------------------------------------------------------------------------
            | Salvar pedido
            |--------------------------------------------------------------------------
            */
            $('#cadastro-pedido').off('submit').on('submit', function(e) {
                e.preventDefault();
                e.stopImmediatePropagation();

                let possuiItens = $('#tabela-itens-pedido tbody tr').find('input[name*="[descricao]"]')
                    .length;

                if (possuiItens === 0) {
                    Swal.fire({
                        type: 'warning',
                        title: 'Nenhum item carregado',
                        text: 'Selecione uma planilha válida antes de salvar o pedido.'
                    });

                    return false;
                }

                let possuiItemSemCodigo = false;
                let descricaoSemCodigo = '';

                $('#tabela-itens-pedido tbody tr').each(function() {
                    let descricao = $(this).find('input[name*="[descricao]"]').val();
                    let cod = $(this).find('input[name*="[cod]"]').val();
                    let produtoId = $(this).find('input[name*="[produto_id]"]').val();

                    if (descricao && !cod && !produtoId) {
                        possuiItemSemCodigo = true;
                        descricaoSemCodigo = descricao;
                        return false;
                    }
                });

                if (possuiItemSemCodigo) {
                    Swal.fire({
                        type: 'warning',
                        title: 'Produto sem código',
                        text: 'O item "' + descricaoSemCodigo + '" está sem código do produto.'
                    });

                    return false;
                }

                let formData = new FormData(this);

                $.ajax({
                    url: $('#route').val(),
                    type: $('#type').val(),
                    data: formData,
                    processData: false,
                    contentType: false,

                    beforeSend: function() {
                        Swal.fire({
                            type: 'info',
                            title: 'Salvando pedido...',
                            text: 'Aguarde enquanto o pedido é salvo.',
                            allowOutsideClick: false,
                            allowEscapeKey: false,
                            onOpen: function() {
                                Swal.showLoading();
                            }
                        });
                    },

                    success: function(retorno) {
                        Swal.close();

                        Swal.fire({
                            type: retorno.type,
                            title: retorno.title,
                            html: retorno.html,
                            timer: retorno.timer,
                            showConfirmButton: retorno.timer ? false : true
                        }).then(function() {
                            if (retorno.acao === 'voltar') {
                                window.location.href = "{{ route('pedido.listAll') }}";
                            }
                        });

                        if (retorno.timer && retorno.acao === 'voltar') {
                            setTimeout(function() {
                                window.location.href = "{{ route('pedido.listAll') }}";
                            }, retorno.timer);
                        }
                    },

                    error: function(xhr) {
                        Swal.close();

                        let mensagem = 'Erro ao salvar o pedido.';

                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            mensagem = xhr.responseJSON.message;
                        }

                        if (xhr.responseJSON && xhr.responseJSON.errors) {
                            mensagem = '';

                            $.each(xhr.responseJSON.errors, function(campo, erros) {
                                mensagem += erros.join('<br>') + '<br>';
                            });
                        }

                        Swal.fire({
                            type: 'error',
                            title: 'Erro',
                            html: mensagem
                        });
                    }
                });

                return false;
            });

            function preencherPedido(pedido) {
                $('#nr_pedido').val(pedido.nr_pedido);
                $('#obra').val(pedido.obra);
                $('#etapa').val(pedido.etapa);
                $('#data_pedido').val(pedido.data_pedido);
                $('#data_entrega').val(pedido.data_entrega);
                $('#status').val(pedido.status);
                $('#cond_pgto').val(pedido.cond_pgto);
                $('#total').val(pedido.total);
                $('#obs').val(pedido.obs);
            }

            function preencherItens(itens) {
                let tbody = $('#tabela-itens-pedido tbody');
                tbody.html('');

                if (!itens || itens.length === 0) {
                    tbody.append(
                        '<tr>' +
                        '<td colspan="9" class="text-center text-muted fonte-10">Nenhum item carregado.</td>' +
                        '</tr>'
                    );

                    return;
                }

                $.each(itens, function(index, item) {
                    adicionarLinhaItem(index, item);
                });

                calcularTotais();
            }

            function montarOptionsFornecedores() {
                let html = '<option value="">Usar fornecedor do cabeçalho</option>';

                fornecedoresItem.forEach(function(fornecedor) {
                    html += '<option value="' + escapeHtml(fornecedor.Cod) + '">';
                    html += escapeHtml(fornecedor.Cod) + ' - ' + escapeHtml(fornecedor.Razao);
                    html += '</option>';
                });

                return html;
            }

            function adicionarLinhaItem(index, item) {
                let descricao = escapeHtml(item.descricao || '');
                let cod = escapeHtml(item.cod || item.produto_id || '');
                let und = escapeHtml(item.und || '');

                let quantidade = formatarNumeroBR(item.quantidade || 0, 2);
                let valorUnitario = formatarNumeroBR(item.valor_unitario || 0, 2);
                let valorTotal = formatarNumeroBR(item.valor_total || 0, 2);

                let numeroItem = item.item ? item.item : (index + 1);
                let linha = '';

                linha += '<tr>';

                linha += '<td class="text-center fonte-10">';
                linha += numeroItem;
                linha += '</td>';

                linha += '<td>';
                linha += '<input type="text" name="itens[' + index +
                    '][descricao]" class="form-control form-control-sm fonte-10" value="' + descricao +
                    '" required>';
                linha += '</td>';

                linha += '<td>';
                linha += '<select name="itens[' + index +
                    '][fornecedor_id]" class="form-control form-control-sm fonte-10 fornecedor-item chosen-fornecedor-item">';
                linha += montarOptionsFornecedores();
                linha += '</select>';
                linha += '</td>';

                linha += '<td>';
                linha += '<input type="text" name="itens[' + index +
                    '][cod]" class="form-control form-control-sm fonte-10 text-center" value="' + cod +
                    '" required tabindex="-1" onkeydown="return false;" onpaste="return false;">';
                linha += '<input type="hidden" name="itens[' + index + '][produto_id]" value="' + cod + '">';
                linha += '</td>';

                linha += '<td>';
                linha += '<input type="text" name="itens[' + index +
                    '][und]" class="form-control form-control-sm fonte-10" value="' + und + '">';
                linha += '</td>';

                linha += '<td>';
                linha += '<input type="text" name="itens[' + index +
                    '][quantidade]" class="form-control form-control-sm fonte-10 text-right quantidade-item numero-br" value="' +
                    quantidade + '" required>';
                linha += '</td>';

                linha += '<td>';
                linha += '<input type="text" name="itens[' + index +
                    '][valor_unitario]" class="form-control form-control-sm fonte-10 text-right valor-unitario-item numero-br" value="' +
                    valorUnitario + '">';
                linha += '</td>';

                linha += '<td>';
                linha += '<input type="text" name="itens[' + index +
                    '][valor_total]" class="form-control form-control-sm fonte-10 text-right valor-total-item" value="' +
                    valorTotal + '" readonly>';
                linha += '</td>';

                linha += '<td class="text-center">';
                linha += '<button type="button" class="btn btn-danger btn-sm fonte-10 remover-item">';
                linha += '<i class="fas fa-trash"></i>';
                linha += '</button>';
                linha += '</td>';

                linha += '</tr>';

                $('#tabela-itens-pedido tbody').append(linha);

                inicializarChosenFornecedorItem(
                    $('#tabela-itens-pedido tbody tr:last').find('.chosen-fornecedor-item')
                );
            }

            function inicializarChosenFornecedorItem(elemento) {
                if ($.fn.chosen) {
                    elemento.chosen({
                        width: '100%',
                        no_results_text: 'Nenhum fornecedor encontrado',
                        placeholder_text_single: 'Usar fornecedor do cabeçalho',
                        allow_single_deselect: true
                    });

                    return;
                }

                console.log('Plugin Chosen não encontrado para fornecedor do item.');
            }

            $(document).on('input', '.quantidade-item', function() {
                formatarCampoNumeroDigitando($(this), 2);
                calcularTotais();
            });

            $(document).on('input', '.valor-unitario-item', function() {
                formatarCampoNumeroDigitando($(this), 2);
                calcularTotais();
            });

            $(document).on('click', '.remover-item', function() {
                let linha = $(this).closest('tr');

                linha.find('.chosen-fornecedor-item').each(function() {
                    if ($.fn.chosen && $(this).data('chosen')) {
                        $(this).chosen('destroy');
                    }
                });

                linha.remove();

                reindexarItens();
                calcularTotais();

                let possuiItens = $('#tabela-itens-pedido tbody tr').find('input[name*="[descricao]"]')
                    .length;

                if (possuiItens === 0) {
                    $('#tabela-itens-pedido tbody').html(
                        '<tr>' +
                        '<td colspan="9" class="text-center text-muted fonte-10">Nenhum item carregado.</td>' +
                        '</tr>'
                    );
                }
            });

            function calcularTotais() {
                let totalPedido = 0;

                $('#tabela-itens-pedido tbody tr').each(function() {
                    let quantidade = converterNumeroBR($(this).find('.quantidade-item').val());
                    let valorUnitario = converterNumeroBR($(this).find('.valor-unitario-item').val());

                    let valorTotal = quantidade * valorUnitario;

                    $(this).find('.valor-total-item').val(formatarNumeroBR(valorTotal, 2));

                    totalPedido += valorTotal;
                });

                $('#total').val(formatarNumeroBR(totalPedido, 2));
            }

            function reindexarItens() {
                $('#tabela-itens-pedido tbody tr').each(function(index) {
                    $(this).find('td:first').text(index + 1);

                    $(this).find('input, select').each(function() {
                        let name = $(this).attr('name');

                        if (name) {
                            name = name.replace(/itens\[\d+\]/, 'itens[' + index + ']');
                            $(this).attr('name', name);
                        }
                    });
                });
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

            function converterNumeroBR(valor) {
                if (valor === null || valor === undefined || valor === '') {
                    return 0;
                }

                valor = String(valor).trim();
                valor = valor.replace(/\./g, '');
                valor = valor.replace(',', '.');

                let numero = parseFloat(valor);

                if (isNaN(numero)) {
                    return 0;
                }

                return numero;
            }

            function formatarNumeroBR(valor, casas) {
                valor = parseFloat(valor);

                if (isNaN(valor)) {
                    valor = 0;
                }

                return valor.toLocaleString('pt-BR', {
                    minimumFractionDigits: casas,
                    maximumFractionDigits: casas
                });
            }

            function formatarCampoNumeroDigitando(campo, casas) {
                let valor = campo.val();

                valor = valor.replace(/\D/g, '');

                if (valor === '') {
                    campo.val('');
                    return;
                }

                valor = parseFloat(valor) / Math.pow(10, casas);

                campo.val(formatarNumeroBR(valor, casas));
            }

            $(document).on('keydown', '#tabela-itens-pedido input', function(e) {
                let tecla = e.key;

                if (
                    tecla !== 'ArrowUp' &&
                    tecla !== 'ArrowDown' &&
                    tecla !== 'ArrowLeft' &&
                    tecla !== 'ArrowRight'
                ) {
                    return;
                }

                let campoAtual = $(this);
                let linhaAtual = campoAtual.closest('tr');
                let linhas = $('#tabela-itens-pedido tbody tr');

                let indexLinha = linhas.index(linhaAtual);
                let camposLinhaAtual = linhaAtual.find('input:visible:not([readonly])');
                let indexCampo = camposLinhaAtual.index(campoAtual);

                if (tecla === 'ArrowLeft') {
                    let posicaoCursor = campoAtual[0].selectionStart;

                    if (posicaoCursor > 0) {
                        return;
                    }

                    e.preventDefault();

                    let campoAnterior = camposLinhaAtual.eq(indexCampo - 1);

                    if (campoAnterior.length) {
                        campoAnterior.focus().select();
                    }

                    return;
                }

                if (tecla === 'ArrowRight') {
                    let posicaoCursor = campoAtual[0].selectionStart;
                    let tamanhoTexto = campoAtual.val().length;

                    if (posicaoCursor < tamanhoTexto) {
                        return;
                    }

                    e.preventDefault();

                    let proximoCampo = camposLinhaAtual.eq(indexCampo + 1);

                    if (proximoCampo.length) {
                        proximoCampo.focus().select();
                    }

                    return;
                }

                if (tecla === 'ArrowUp') {
                    e.preventDefault();

                    let linhaAnterior = linhas.eq(indexLinha - 1);

                    if (linhaAnterior.length) {
                        let camposLinhaAnterior = linhaAnterior.find('input:visible:not([readonly])');
                        let campoDestino = camposLinhaAnterior.eq(indexCampo);

                        if (campoDestino.length) {
                            campoDestino.focus().select();
                        }
                    }

                    return;
                }

                if (tecla === 'ArrowDown') {
                    e.preventDefault();

                    let proximaLinha = linhas.eq(indexLinha + 1);

                    if (proximaLinha.length) {
                        let camposProximaLinha = proximaLinha.find('input:visible:not([readonly])');
                        let campoDestino = camposProximaLinha.eq(indexCampo);

                        if (campoDestino.length) {
                            campoDestino.focus().select();
                        }
                    }

                    return;
                }
            });

        });
    </script>

    @if (session('success'))
        <script>
            Swal.fire({
                type: 'success',
                title: 'Sucesso!',
                text: @json(session('success')),
                timer: 2500,
                showConfirmButton: false
            });
        </script>
    @endif

    @if (session('error'))
        <script>
            Swal.fire({
                type: 'error',
                title: 'Erro!',
                text: @json(session('error'))
            });
        </script>
    @endif

    @if ($errors->any())
        <script>
            Swal.fire({
                type: 'error',
                title: 'Verifique os dados',
                html: `{!! implode('<br>', $errors->all()) !!}`
            });
        </script>
    @endif

    <style>
        .card-compacto {
            margin-bottom: 12px !important;
        }

        .card-compacto .card-header {
            padding: 8px 14px !important;
        }

        .card-compacto .card-body {
            padding: 12px 28px 8px 28px !important;
        }

        .card-compacto .form-group {
            margin-bottom: 8px !important;
        }

        .card-compacto label {
            margin-bottom: 4px !important;
        }

        .card-compacto .form-control {
            height: 34px !important;
            padding-top: 4px !important;
            padding-bottom: 4px !important;
        }

        .texto-arquivo-excel {
            display: block;
            margin-top: 3px;
            line-height: 12px;
        }

        .card-itens-pedido {
            margin-top: 8px !important;
            margin-bottom: 10px !important;
        }

        .card-itens-pedido .card-header {
            padding: 8px 14px !important;
        }

        .card-itens-pedido .card-body {
            padding: 12px 28px 8px 28px !important;
        }

        .area-itens-pedido {
            height: 285px;
            max-height: 285px;
            overflow-y: auto;
            overflow-x: auto;
            border: 1px solid #dee2e6;
            border-radius: 4px;
        }

        .area-itens-pedido table {
            margin-bottom: 0;
        }

        .area-itens-pedido thead th {
            position: sticky;
            top: 0;
            background: #ffffff;
            z-index: 10;
        }

        .area-itens-pedido .chosen-container {
            font-size: 10px;
        }

        .area-itens-pedido .chosen-container-single .chosen-single {
            height: 31px;
            line-height: 29px;
            border-radius: 4px;
        }

        .area-itens-pedido .chosen-container-single .chosen-single div {
            top: 3px;
        }

        .rodape-itens-pedido {
            background: #f8f9fa;
            border-top: 1px solid #dee2e6;
            padding: 8px 15px;
        }

        .barra-salvar-fixa {
            position: fixed;
            left: 80px;
            right: 0;
            bottom: 0;
            background: #f5f5f5;
            padding: 12px 28px;
            z-index: 999;
            border-top: 1px solid #ddd;
            box-shadow: 0 -2px 6px rgba(0, 0, 0, 0.08);
        }

        @media (max-width: 768px) {
            .barra-salvar-fixa {
                left: 0;
                padding: 10px 15px;
            }
        }
    </style>
@endsection
