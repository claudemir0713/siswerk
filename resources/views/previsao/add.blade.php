@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp

    <script src="{{ (asset('js/projeto/previsao.js?v='.$version_js)) }}"></script>


    <h3 class=""><i class="fas fa-ruble-sign"></i> Previsão</h3>
    <hr>
    <form action=""  id="cadastro-previsao"  method="post">
        @csrf
        <input type="hidden" name="route" id="route" value="/previsao/store">
        <input type="hidden" name="type" id="type" value="POST">
        <input type="hidden" name="origem" id="origem" value="previsao">

        <div class="row fonte-10">
            <div class="form-group col-md-2">
                Tipo:
                <select class="form-control fonte-10" id="Tipo" name="Tipo">
                    <option value="">Selecione</option>
                    <option value="DÉBITO">DÉBITO</option>
                    <option value="CRÉDITO">CRÉDITO</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Centro Atividade:
                <select class="form-control fonte-10" id="CodCa" name="CodCa">
                    <option value="">Selecione</option>
                    @foreach ($ca as $item )
                        <option value="{{$item->Cod}}">{{$item->Ca}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2">
                Conta:
                <select class="form-control fonte-10" id="CodConta" name="CodConta">
                    <option value="">Selecione</option>
                    @foreach ($conta as $item )
                        <option value="{{$item->Cod}}">{{$item->Conta}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-1">
                Parcelas:
                <input type="number" step="any" min="1" max="100"  class="form-control fonte-10 parcela_previsao" id="parcelas" name="parcelas" value="1">
            </div>
            <div class="form-group col-md-2">
                Vencimento:
                <input type="date" class="form-control fonte-10 parcela_previsao" id="DataVencBaixa" name="DataVencBaixa" value="{{date('Y-m-d')}}">
            </div>
            <div class="form-group col-md-2">
                Valor:
                <input type="text" class="form-control fonte-10 money-br parcela_previsao" id="ValorVenc" name="ValorVenc" value="0">
            </div>
        </div>
        <div class="row fonte-10">
            <div class="form-group col-md-4">
                Obs:
                <textarea class="form-control fonte-10 parcela_previsao" id="Obs" name="Obs" rows="3"></textarea>
            </div>
            <div class="form-group col-md-2">
                <br>
                <button type="submit" name="sair"  class="btn btn-success btn-block salvar">
                    <span class="fas fa-save"></span> Salvar
                </button>
            </div>
            <div class="form-group col-md-2">
                <br>
                <button type="button" name="sair" id="sair" value="" class="btn btn-danger btn-block">
                    <span class="fa fa-door-open"></span> Sair
                </button>
            </div>
        </div>
    </form>
<script>
    $(document).ready(function(){
        $('button#sair').click(function(){
            $(location).attr('href',url+'/previsao');
        })
    })

</script>

@endsection



