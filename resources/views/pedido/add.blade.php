@extends('layouts.model')

@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp

    <script src="{{ (asset('js/projeto/pedido.js?v='.$version_js)) }}"></script>

    <div class="row">
        <div class="form-group col-md-9">
            <h3 class=""><i class="fas fa-dolly"></i> Pedido</h3>
        </div>

        <div class="form-group col-md-3" align="right">
            <button class="btn btn-outline-success btn-sm" type="button">
                <a href="" class="btn btn-info btn-sm">
                    <i class="fas fa-file-excel"></i>&nbsp;&nbsp;&nbsp;
                    <span>Importar Excel</span>
                </a>
            </button>
        </div>
    </div>

    <form action=""  id="cadastro-pedido"  method="post">
        @csrf

        <input type="hidden" name="route" id="route" value="/pedido/store">
        <input type="hidden" name="type" id="type" value="POST">

        <div class="row fonte-10">

            <div class="form-group col-md-3">
                Fornecedor:
                <select class="form-control fonte-10" id="fornecedor_id" name="fornecedor_id">
                    <option value="">Selecione</option>
                    @foreach ($fornecedores as $fornecedor)
                        <option value="{{$fornecedor['Cod']}}">{{$fornecedor['Razao']}}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group col-md-2">
                Nº Pedido:
                <input type="text" class="form-control fonte-10" id="nr_pedido" name="nr_pedido" value="" autofocus>
            </div>

            <div class="form-group col-md-3">
                Obra:
                <input type="text" class="form-control fonte-10" id="obra" name="obra" value="">
            </div>

            <div class="form-group col-md-3">
                Etapa:
                <input type="text" class="form-control fonte-10" id="etapa" name="etapa" value="">
            </div>

        </div>

        <div class="row fonte-10">

            <div class="form-group col-md-2">
                Data Pedido:
                <input type="date" class="form-control fonte-10" id="data_pedido" name="data_pedido" value="{{date('Y-m-d')}}">
            </div>

            <div class="form-group col-md-2">
                Data Entrega:
                <input type="date" class="form-control fonte-10" id="data_entrega" name="data_entrega" value="">
            </div>

            <div class="form-group col-md-2">
                Status:
                <select class="form-control fonte-10" id="status" name="status">
                    <option value="ABERTO">Aberto</option>
                    <option value="FECHADO">Fechado</option>
                    <option value="CANCELADO">Cancelado</option>
                </select>
            </div>

            <div class="form-group col-md-3">
                Cond. Pgto:
                <input type="text" class="form-control fonte-10" id="cond_pgto" name="cond_pgto" value="">
            </div>

            <div class="form-group col-md-2">
                Valor Total:
                <input type="number" step="any" class="form-control fonte-10 right" id="total" name="total" value="0" readonly>
            </div>

        </div>

        <div class="row fonte-10">

            <div class="form-group col-md-4">
                Centro de Custo:
                <select class="form-control fonte-10" id="id_centro_custo" name="id_centro_custo">
                    <option value="">Selecione</option>
                    @foreach ($Cas as $ca)
                        <option value="{{$ca['Cod']}}">{{$ca['Ca']}}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group col-md-5">
                Conta:
                <select class="form-control fonte-10" id="id_conta" name="id_conta">
                    <option value="">Selecione</option>
                    @foreach ($Contas as $conta)
                        <option value="{{$conta['Cod']}}">{{$conta['Conta']}}</option>
                    @endforeach
                </select>
            </div>

        </div>

        <div class="row fonte-10">

            <div class="form-group col-md-11">
                Observação:
                <input type="text" class="form-control fonte-10" id="obs" name="obs" value="">
            </div>

        </div>

        <hr>

        <div class="row fonte-10">
            <div class="form-group col-md-1">Produto</div>
            <div class="form-group col-md-3">Descrição</div>
            <div class="form-group col-md-1">Und</div>
            <div class="form-group col-md-1">Qtd</div>
            <div class="form-group col-md-1">R$ Unit.</div>
            <div class="form-group col-md-1">R$ Total</div>
            <div class="form-group col-md-1">Qtd Rec.</div>
            <div class="form-group col-md-1">Saldo</div>
            <div class="form-group col-md-1">Entrega</div>
            <div class="form-group col-md-1">Ação</div>
        </div>

        <div id="sectionItem">

            <div class="sectionItem">
                <div class="row fonte-10">

                    <div class="form-group col-md-1">
                        <input type="text" class="form-control produto_id fonte-10 right" id="produto_id" name="produto_id[]" value="">
                    </div>

                    <div class="form-group col-md-3">
                        <input type="text" class="form-control descricao fonte-10" id="descricao" name="descricao[]" value="">
                    </div>

                    <div class="form-group col-md-1">
                        <input type="text" class="form-control und fonte-10 right" id="und" name="und[]" value="">
                    </div>

                    <div class="form-group col-md-1">
                        <input type="number" step="any" class="form-control quantidade fonte-10 right" id="quantidade" name="quantidade[]" value="">
                    </div>

                    <div class="form-group col-md-1">
                        <input type="number" step="any" class="form-control valor_unitario fonte-10 right" id="valor_unitario" name="valor_unitario[]" value="">
                    </div>

                    <div class="form-group col-md-1">
                        <input type="number" step="any" class="form-control valor_total fonte-10 right" id="valor_total" name="valor_total[]" value="" readonly>
                    </div>

                    <div class="form-group col-md-1">
                        <input type="number" step="any" class="form-control quantidade_recebida fonte-10 right" id="quantidade_recebida" name="quantidade_recebida[]" value="0">
                    </div>

                    <div class="form-group col-md-1">
                        <input type="number" step="any" class="form-control quantidade_saldo fonte-10 right" id="quantidade_saldo" name="quantidade_saldo[]" value="" readonly>
                    </div>

                    <div class="form-group col-md-1">
                        <input type="date" class="form-control data_entrega_item fonte-10" id="data_entrega_item" name="data_entrega_item[]" value="">
                    </div>

                    <div class="form-group col-md-1">
                        <button type="button" name="add-Item[]" id="addItem" value="" class="btn btn-outline-primary addsectionItem fas fonte-10">
                            <span class="fas fa-plus"></span>
                        </button>

                        <button type="button" name="delItem" id="minusItem" value="" class="btn btn-outline-danger removeItem fas fonte-10">
                            <span class="fas fa-minus"></span>
                        </button>
                    </div>

                </div>
            </div>

        </div>

        <div class="row">
            <div class="form-group col-md-7">
                <h5>Total dos itens -></h5>
            </div>

            <div class="form-group col-md-2">
                <h3>
                    <b>
                        <div class="form-control fonte-10 right" id="total-geral-div"></div>
                    </b>
                </h3>
                <input type="hidden" class="form-control right" name="total_geral" id="total_geral" value="">
            </div>
        </div>

        <hr>

        <div class="row">

            <div class="form-group col-md-3">
                <button type="submit" name="salvar" class="btn btn-success btn-block salvar">
                    <span class="fas fa-save"></span> Salvar
                </button>
            </div>

            <div class="form-group col-md-3">
                <button type="button" name="sair" id="sair" value="" class="btn btn-danger btn-block">
                    <span class="fa fa-door-open"></span> Sair
                </button>
            </div>

        </div>

    </form>

    <script>
        $(document).ready(function(){

            $('button#sair').click(function(){
                $(location).attr('href', url + '/pedido');
            });

        });

        /******************************** clone Item ******************************/
        var templateItem = $('#sectionItem .sectionItem:first').clone();

        templateItem.find("select").val('');
        templateItem.find("input").val('');

        var sectionsCountItem = $(document).find('.sectionItem').length;

        $('body').on('click', '.addsectionItem', function() {

            sectionsCountItem++;

            var section = templateItem.clone().find(':input').each(function(){

                var newIdItem = this.id + sectionsCountItem;

                $(this).prev().attr('for', newIdItem);

                this.id = newIdItem;

            }).end()

            .appendTo('#sectionItem');

            var Key = parseInt($(this).attr("id").replace(/\D/g, ''));

            if(isNaN(Key)){
                Key = 1;
            }

            Key++;

            $(document).find('#produto_id' + Key).focus();

            return false;
        });

        $('#sectionItem').on('click', '.removeItem', function() {

            if($(document).find('.sectionItem').length > 1){

                $(this).parent().fadeOut(300, function(){

                    $(this).parent().parent().remove();

                    somaTotalItens();

                    return false;
                });
            }

            return false;
        });

        $(document).on('keyup change', '.quantidade, .valor_unitario, .quantidade_recebida', function(){
            calculaItem($(this));
            somaTotalItens();
        });

        function calculaItem(elemento)
        {
            var linha = elemento.closest('.row');

            var quantidade = parseFloat(linha.find('.quantidade').val()) || 0;
            var valor_unitario = parseFloat(linha.find('.valor_unitario').val()) || 0;
            var quantidade_recebida = parseFloat(linha.find('.quantidade_recebida').val()) || 0;

            var valor_total = quantidade * valor_unitario;
            var quantidade_saldo = quantidade - quantidade_recebida;

            linha.find('.valor_total').val(valor_total.toFixed(2));
            linha.find('.quantidade_saldo').val(quantidade_saldo.toFixed(3));
        }

        function somaTotalItens()
        {
            var total = 0;

            $('.valor_total').each(function(){
                total += parseFloat($(this).val()) || 0;
            });

            $('#total-geral-div').html(total.toFixed(2));
            $('#total_geral').val(total.toFixed(2));
            $('#total').val(total.toFixed(2));
        }
    </script>

@endsection
