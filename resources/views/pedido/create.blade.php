@extends('layouts.model')

@section('content')

<form id="cadastro-pedido-manual" action="{{ route('pedido.store') }}" method="POST" class="fonte-10">
    @csrf

    <div class="row">
        <div class="form-group col-md-8">
            <h3 class="x fonte-16">
                <i class="fas fa-plus-circle"></i> Inclusao Manual de Pedido
            </h3>
        </div>

        <div class="form-group col-md-2" align="right">
            <a href="{{ route('pedido.listAll') }}" class="btn btn-secondary btn-sm btn-block fonte-10">
                <i class="fas fa-arrow-left"></i>&nbsp;&nbsp;
                <span>Voltar</span>
            </a>
        </div>

        <div class="form-group col-md-2" align="right">
            <button type="submit" id="btn-salvar-pedido" class="btn btn-success btn-sm btn-block fonte-10">
                <i class="fas fa-save"></i>&nbsp;&nbsp;
                <span>Salvar Pedido</span>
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
                    <label for="fornecedor_id" class="fonte-10">Fornecedor padrao:</label>
                    <select name="fornecedor_id" id="fornecedor_id" class="form-control fonte-10">
                        <option value="">Selecione</option>
                        @foreach($fornecedores as $fornecedor)
                            <option value="{{ $fornecedor->Cod }}" {{ old('fornecedor_id') == $fornecedor->Cod ? 'selected' : '' }}>
                                {{ $fornecedor->Cod }} - {{ $fornecedor->Razao }}
                            </option>
                        @endforeach
                    </select>
                    <small class="form-text text-muted fonte-10">Usado nos itens sem fornecedor especifico.</small>
                </div>

                <div class="form-group col-md-3">
                    <label for="id_centro_custo" class="fonte-10">Centro de Custo: <span class="text-danger">*</span></label>
                    <select name="id_centro_custo" id="id_centro_custo" class="form-control fonte-10" required>
                        <option value="">Selecione</option>
                        @foreach($centros_custo as $centro)
                            <option value="{{ $centro->Cod }}" {{ old('id_centro_custo') == $centro->Cod ? 'selected' : '' }}>
                                {{ $centro->Cod }} - {{ $centro->Ca }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group col-md-3">
                    <label for="id_conta" class="fonte-10">Conta: <span class="text-danger">*</span></label>
                    <select name="id_conta" id="id_conta" class="form-control fonte-10" required>
                        <option value="">Selecione</option>
                        @foreach($contas as $conta)
                            <option value="{{ $conta->Cod }}" {{ old('id_conta') == $conta->Cod ? 'selected' : '' }}>
                                {{ $conta->Cod }} - {{ $conta->Conta }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group col-md-3">
                    <label for="nr_pedido" class="fonte-10">N. Pedido:</label>
                    <input type="text" name="nr_pedido" id="nr_pedido" class="form-control fonte-10" value="{{ old('nr_pedido', $proximoNrPedido ?? '') }}" autocomplete="off">
                    <small class="form-text text-muted fonte-10">Se vazio, o proximo numero sera gerado automaticamente.</small>
                </div>
            </div>

            <div class="row">
                <div class="form-group col-md-2">
                    <label for="data_pedido" class="fonte-10">Data Pedido: <span class="text-danger">*</span></label>
                    <input type="date" name="data_pedido" id="data_pedido" class="form-control fonte-10" value="{{ old('data_pedido', date('Y-m-d')) }}" required>
                </div>

                <div class="form-group col-md-2">
                    <label for="data_entrega" class="fonte-10">Data Entrega: <span class="text-danger">*</span></label>
                    <input type="date" name="data_entrega" id="data_entrega" class="form-control fonte-10" value="{{ old('data_entrega') }}" required>
                </div>

                <div class="form-group col-md-2">
                    <label for="status" class="fonte-10">Status:</label>
                    <select name="status" id="status" class="form-control fonte-10">
                        <option value="Aberto" {{ old('status', 'Aberto') == 'Aberto' ? 'selected' : '' }}>Aberto</option>
                        <option value="Aprovado" {{ old('status') == 'Aprovado' ? 'selected' : '' }}>Aprovado</option>
                        <option value="Cancelado" {{ old('status') == 'Cancelado' ? 'selected' : '' }}>Cancelado</option>
                        <option value="Finalizado" {{ old('status') == 'Finalizado' ? 'selected' : '' }}>Finalizado</option>
                    </select>
                </div>

                <div class="form-group col-md-2">
                    <label for="cond_pgto" class="fonte-10">Cond. Pgto:</label>
                    <input type="text" name="cond_pgto" id="cond_pgto" class="form-control fonte-10" value="{{ old('cond_pgto') }}" placeholder="Ex: 30/60/90" autocomplete="off">
                </div>

                <div class="form-group col-md-2">
                    <label for="total" class="fonte-10">Valor Total:</label>
                    <input type="text" name="total" id="total" class="form-control fonte-10 text-right" value="{{ old('total', '0,00') }}" readonly>
                </div>
            </div>

            <div class="row">
                <div class="form-group col-md-9">
                    <label for="obs" class="fonte-10">Observacao:</label>
                    <input type="text" name="obs" id="obs" class="form-control fonte-10" value="{{ old('obs') }}" autocomplete="off">
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3 card-itens-pedido">
        <div class="card-header fonte-10">
            <div class="row align-items-center">
                <div class="col-md-8"><strong>Itens do Pedido</strong></div>
                <div class="col-md-4 text-right">
                    <button type="button" id="btn-adicionar-item" class="btn btn-primary btn-sm fonte-10">
                        <i class="fas fa-plus"></i>&nbsp;&nbsp;Adicionar Item
                    </button>
                </div>
            </div>
        </div>

        <div class="card-body fonte-10">
            <div class="table-responsive area-itens-pedido">
                <table class="table table-sm table-bordered fonte-10" id="tabela-itens-pedido">
                    <thead>
                        <tr>
                            <th style="width:55px" class="text-center">Item</th>
                            <th style="min-width:280px">Descricao</th>
                            <th style="min-width:260px">Fornecedor</th>
                            <th style="width:110px">Codigo</th>
                            <th style="width:90px">Und</th>
                            <th style="width:125px">Quantidade</th>
                            <th style="width:130px">Valor Unit.</th>
                            <th style="width:130px">Valor Total</th>
                            <th style="width:65px" class="text-center">Acao</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="linha-sem-itens">
                            <td colspan="9" class="text-center text-muted fonte-10">Nenhum item informado. Clique em Adicionar Item.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="rodape-itens-pedido">
                <div class="row">
                    <div class="col-md-8">
                        <small class="text-muted fonte-10">O fornecedor do item e opcional. Se vazio, sera usado o fornecedor padrao.</small>
                    </div>
                    <div class="col-md-4 text-right"><strong>Total do Pedido:</strong> <span id="total-pedido-rodape">0,00</span></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="form-group col-md-8"><small class="text-muted fonte-10">Campos com asterisco sao obrigatorios.</small></div>
        <div class="form-group col-md-2">
            <a href="{{ route('pedido.listAll') }}" class="btn btn-secondary btn-sm btn-block fonte-10"><i class="fas fa-arrow-left"></i>&nbsp;&nbsp;Voltar</a>
        </div>
        <div class="form-group col-md-2">
            <button type="submit" class="btn btn-success btn-sm btn-block fonte-10"><i class="fas fa-save"></i>&nbsp;&nbsp;Salvar Pedido</button>
        </div>
    </div>

    <div class="espaco-final-pagina"></div>
</form>

<script>
$(document).ready(function () {
    let indiceItem = 0;
    let enviandoFormulario = false;
    let fornecedoresItem = @json($fornecedores->map(function ($fornecedor) {
        return ['Cod' => $fornecedor->Cod, 'Razao' => $fornecedor->Razao];
    })->values());

    inicializarChosenSeguro($('#fornecedor_id, #id_centro_custo, #id_conta, #status'));

    $('#btn-adicionar-item').on('click', function () {
        adicionarLinhaItem({});
    });

    $('#cadastro-pedido-manual').on('submit', function (event) {
        event.preventDefault();

        if (enviandoFormulario) {
            return false;
        }

        if (!$('#id_centro_custo').val()) {
            exibirAviso('Centro de Custo obrigatorio', 'Informe o Centro de Custo do pedido.');
            return false;
        }

        if (!$('#id_conta').val()) {
            exibirAviso('Conta obrigatoria', 'Informe a Conta do pedido.');
            return false;
        }

        if (!$('#data_pedido').val() || !$('#data_entrega').val()) {
            exibirAviso('Datas obrigatorias', 'Informe a Data do Pedido e a Data de Entrega.');
            return false;
        }

        let quantidadeItens = obterQuantidadeItens();

        if (quantidadeItens === 0) {
            exibirAviso('Nenhum item informado', 'Adicione pelo menos um item ao pedido.');
            return false;
        }

        let erroItem = validarItens();

        if (erroItem !== '') {
            exibirAviso('Verifique os itens', erroItem);
            return false;
        }

        let formulario = $(this);

        Swal.fire({
            type: 'question',
            title: 'Salvar pedido?',
            html: 'Confirma o salvamento com <strong>' + quantidadeItens + '</strong> item(ns)?',
            showCancelButton: true,
            confirmButtonText: 'Sim, salvar',
            cancelButtonText: 'Cancelar'
        }).then(function (resultado) {
            if (resultado.value) {
                salvarPedido(formulario);
            }
        });

        return false;
    });

    $(document).on('click', '.remover-item', function () {
        let linha = $(this).closest('tr');
        destruirChosenSeguro(linha.find('.fornecedor-item'));
        linha.remove();
        reindexarItens();
        calcularTotais();
        verificarTabelaVazia();
    });

    $(document).on('input', '.quantidade-item', function () {
        formatarCampoNumeroDigitando($(this), 3);
        calcularTotais();
    });

    $(document).on('input', '.valor-unitario-item', function () {
        formatarCampoNumeroDigitando($(this), 2);
        calcularTotais();
    });

    function adicionarLinhaItem(dados) {
        dados = dados || {};
        $('.linha-sem-itens').remove();

        let descricao = escapeHtml(dados.descricao || '');
        let fornecedorId = dados.fornecedor_id || '';
        let codigo = escapeHtml(dados.cod || dados.produto_id || '');
        let unidade = escapeHtml(dados.und || '');
        let quantidade = formatarNumeroBR(dados.quantidade || 1, 3);
        let valorUnitario = formatarNumeroBR(dados.valor_unitario || 0, 2);
        let valorTotal = converterNumeroBR(quantidade) * converterNumeroBR(valorUnitario);
        let linha = '';

        linha += '<tr class="linha-item">';
        linha += '<td class="text-center numero-item">' + (indiceItem + 1) + '</td>';
        linha += '<td><input type="text" name="itens[' + indiceItem + '][descricao]" class="form-control form-control-sm fonte-10 descricao-item" value="' + descricao + '" placeholder="Descricao do produto ou servico" autocomplete="off" required></td>';
        linha += '<td><select name="itens[' + indiceItem + '][fornecedor_id]" class="form-control form-control-sm fonte-10 fornecedor-item">' + montarOptionsFornecedores(fornecedorId) + '</select></td>';
        linha += '<td><input type="text" name="itens[' + indiceItem + '][cod]" class="form-control form-control-sm fonte-10 text-center codigo-item" value="' + codigo + '" placeholder="Codigo" autocomplete="off"><input type="hidden" name="itens[' + indiceItem + '][produto_id]" class="produto-id-item" value="' + codigo + '"></td>';
        linha += '<td><input type="text" name="itens[' + indiceItem + '][und]" class="form-control form-control-sm fonte-10 text-center unidade-item" value="' + unidade + '" placeholder="UN" autocomplete="off" required></td>';
        linha += '<td><input type="text" name="itens[' + indiceItem + '][quantidade]" class="form-control form-control-sm fonte-10 text-right quantidade-item" value="' + quantidade + '" autocomplete="off" required></td>';
        linha += '<td><input type="text" name="itens[' + indiceItem + '][valor_unitario]" class="form-control form-control-sm fonte-10 text-right valor-unitario-item" value="' + valorUnitario + '" autocomplete="off" required></td>';
        linha += '<td><input type="text" name="itens[' + indiceItem + '][valor_total]" class="form-control form-control-sm fonte-10 text-right valor-total-item" value="' + formatarNumeroBR(valorTotal, 2) + '" readonly></td>';
        linha += '<td class="text-center"><button type="button" class="btn btn-danger btn-sm fonte-10 remover-item" title="Remover item"><i class="fas fa-trash"></i></button></td>';
        linha += '</tr>';

        $('#tabela-itens-pedido tbody').append(linha);
        let novaLinha = $('#tabela-itens-pedido tbody tr.linha-item:last');
        inicializarChosenSeguro(novaLinha.find('.fornecedor-item'));
        indiceItem++;
        calcularTotais();
        novaLinha.find('.descricao-item').focus();
    }

    function montarOptionsFornecedores(fornecedorSelecionado) {
        let html = '<option value="">Usar fornecedor do cabecalho</option>';

        fornecedoresItem.forEach(function (fornecedor) {
            let codigo = String(fornecedor.Cod);
            let selecionado = codigo === String(fornecedorSelecionado) ? ' selected' : '';
            html += '<option value="' + escapeHtml(codigo) + '"' + selecionado + '>' + escapeHtml(codigo) + ' - ' + escapeHtml(fornecedor.Razao) + '</option>';
        });

        return html;
    }

    function inicializarChosenSeguro(elemento) {
        if (!$.fn.chosen) {
            return;
        }

        elemento.each(function () {
            let select = $(this);
            if (!select.data('chosen')) {
                select.chosen({width: '100%', no_results_text: 'Nenhum registro encontrado', allow_single_deselect: true, search_contains: true});
            }
        });
    }

    function destruirChosenSeguro(elemento) {
        if (!$.fn.chosen) {
            return;
        }

        elemento.each(function () {
            let select = $(this);
            if (select.data('chosen')) {
                select.chosen('destroy');
            }
        });
    }

    function reindexarItens() {
        $('#tabela-itens-pedido tbody tr.linha-item').each(function (index) {
            let linha = $(this);
            linha.find('.numero-item').text(index + 1);
            linha.find('input, select').each(function () {
                let campo = $(this);
                let nome = campo.attr('name');
                if (nome) {
                    campo.attr('name', nome.replace(/itens\[\d+\]/, 'itens[' + index + ']'));
                }
            });
        });
        indiceItem = obterQuantidadeItens();
    }

    function verificarTabelaVazia() {
        if (obterQuantidadeItens() === 0) {
            $('#tabela-itens-pedido tbody').html('<tr class="linha-sem-itens"><td colspan="9" class="text-center text-muted fonte-10">Nenhum item informado. Clique em Adicionar Item.</td></tr>');
        }
    }

    function obterQuantidadeItens() {
        return $('#tabela-itens-pedido tbody tr.linha-item').length;
    }

    function validarItens() {
        let mensagem = '';

        $('#tabela-itens-pedido tbody tr.linha-item').each(function (index) {
            let linha = $(this);
            let numero = index + 1;
            let descricao = $.trim(linha.find('.descricao-item').val() || '');
            let unidade = $.trim(linha.find('.unidade-item').val() || '');
            let quantidade = converterNumeroBR(linha.find('.quantidade-item').val());
            let valorUnitario = converterNumeroBR(linha.find('.valor-unitario-item').val());

            if (descricao === '') { mensagem = 'Informe a descricao do item ' + numero + '.'; return false; }
            if (unidade === '') { mensagem = 'Informe a unidade do item ' + numero + '.'; return false; }
            if (quantidade <= 0) { mensagem = 'Informe uma quantidade valida para o item ' + numero + '.'; return false; }
            if (valorUnitario <= 0) { mensagem = 'Informe um valor unitario valido para o item ' + numero + '.'; return false; }
        });

        return mensagem;
    }

    function calcularTotais() {
        let totalPedido = 0;

        $('#tabela-itens-pedido tbody tr.linha-item').each(function () {
            let linha = $(this);
            let quantidade = converterNumeroBR(linha.find('.quantidade-item').val());
            let valorUnitario = converterNumeroBR(linha.find('.valor-unitario-item').val());
            let valorTotal = quantidade * valorUnitario;
            linha.find('.valor-total-item').val(formatarNumeroBR(valorTotal, 2));
            totalPedido += valorTotal;
        });

        $('#total').val(formatarNumeroBR(totalPedido, 2));
        $('#total-pedido-rodape').text(formatarNumeroBR(totalPedido, 2));
    }

    function salvarPedido(formulario) {
        enviandoFormulario = true;
        $('#btn-salvar-pedido').prop('disabled', true);

        $.ajax({
            url: formulario.attr('action'),
            type: 'POST',
            data: new FormData(formulario[0]),
            processData: false,
            contentType: false,
            beforeSend: function () {
                Swal.fire({type: 'info', title: 'Salvando pedido...', text: 'Aguarde enquanto os dados sao gravados.', allowOutsideClick: false, allowEscapeKey: false, onOpen: function () { Swal.showLoading(); }});
            },
            success: function (retorno) {
                Swal.close();
                enviandoFormulario = false;
                $('#btn-salvar-pedido').prop('disabled', false);
                Swal.fire({type: retorno.type, title: retorno.title, html: retorno.html, timer: retorno.timer, showConfirmButton: retorno.timer ? false : true}).then(function () {
                    if (retorno.acao === 'voltar') {
                        window.location.href = "{{ route('pedido.listAll') }}";
                    }
                });
                if (retorno.timer && retorno.acao === 'voltar') {
                    setTimeout(function () { window.location.href = "{{ route('pedido.listAll') }}"; }, retorno.timer);
                }
            },
            error: function (xhr) {
                Swal.close();
                enviandoFormulario = false;
                $('#btn-salvar-pedido').prop('disabled', false);
                let mensagem = 'Nao foi possivel salvar o pedido.';
                if (xhr.responseJSON && xhr.responseJSON.message) { mensagem = xhr.responseJSON.message; }
                Swal.fire({type: 'error', title: 'Erro', html: mensagem});
            }
        });
    }

    function exibirAviso(titulo, mensagem) {
        Swal.fire({type: 'warning', title: titulo, text: mensagem});
    }

    function converterNumeroBR(valor) {
        if (valor === null || valor === undefined || valor === '') { return 0; }
        valor = String(valor).trim().replace('R$', '').replace(/\s/g, '').replace(/\./g, '').replace(',', '.');
        let numero = parseFloat(valor);
        return isNaN(numero) ? 0 : numero;
    }

    function formatarNumeroBR(valor, casas) {
        valor = parseFloat(valor);
        if (isNaN(valor)) { valor = 0; }
        return valor.toLocaleString('pt-BR', {minimumFractionDigits: casas, maximumFractionDigits: casas});
    }

    function formatarCampoNumeroDigitando(campo, casas) {
        let valor = String(campo.val() || '').replace(/\D/g, '');
        if (valor === '') { campo.val(''); return; }
        campo.val(formatarNumeroBR(parseFloat(valor) / Math.pow(10, casas), casas));
    }

    function escapeHtml(texto) {
        if (texto === null || texto === undefined) { return ''; }
        return String(texto).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }
});
</script>

<style>
html, body { overflow-y: auto !important; }
#cadastro-pedido-manual { padding-bottom: 60px; }
.card-compacto { margin-bottom: 12px !important; }
.card-compacto .card-header, .card-itens-pedido .card-header { padding: 8px 14px !important; }
.card-compacto .card-body, .card-itens-pedido .card-body { padding: 12px 28px 8px 28px !important; }
.card-compacto .form-group { margin-bottom: 8px !important; }
.card-compacto label { margin-bottom: 4px !important; }
.card-compacto .form-control { height: 34px !important; padding-top: 4px !important; padding-bottom: 4px !important; }
.card-itens-pedido { margin-top: 8px !important; margin-bottom: 10px !important; }
.area-itens-pedido { min-height: 245px; max-height: 390px; overflow-y: auto; overflow-x: auto; border: 1px solid #dee2e6; border-radius: 4px; }
.area-itens-pedido table { min-width: 1300px; margin-bottom: 0; }
.area-itens-pedido thead th { position: sticky; top: 0; background: #fff; z-index: 10; vertical-align: middle; }
.area-itens-pedido td { vertical-align: middle; }
.area-itens-pedido .form-control { height: 31px !important; padding: 4px 7px !important; }
.area-itens-pedido .chosen-container { width: 100% !important; font-size: 10px; }
.area-itens-pedido .chosen-container-single .chosen-single { height: 31px; line-height: 29px; border-radius: 4px; }
.area-itens-pedido .chosen-container-single .chosen-single div { top: 3px; }
.rodape-itens-pedido { background: #f8f9fa; border: 1px solid #dee2e6; border-top: 0; border-radius: 0 0 4px 4px; padding: 8px 15px; }
.espaco-final-pagina { height: 100px; }
@media (max-width: 768px) { .card-compacto .card-body, .card-itens-pedido .card-body { padding: 10px 12px !important; } .area-itens-pedido { max-height: 440px; } }
</style>

@endsection
