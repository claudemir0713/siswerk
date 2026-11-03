@extends('layouts.model')

@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    <script src="{{ (asset('js/projeto/previsao.js?v='.$version_js)) }}"></script>

    <h3 class=""><i class="fas fa-ruble-sign"></i> Previsão</h3>
    <form action="" id="cadastro-previsao" nome="cadastro-previsao" method="post">
        @csrf
        @method('patch')
        <input type="hidden" name="route" id="route" value="/previsao/edit/{{$provisao->N}}">
        <input type="hidden" name="type" id="type" value="PATCH">
        <input type="hidden" name="origem" id="origem" value="previsao">

        <div class="row fonte-10">
            <div class="form-group col-md-2">
                Tipo:
                <select class="form-control fonte-10" id="Tipo" name="Tipo">
                    <option value="">Selecione</option>
                    <option value="DÉBITO" {{ ($provisao->Tipo=='DÉBITO')? 'selected' : '' }}>DÉBITO</option>
                    <option value="CRÉDITO"{{ ($provisao->Tipo=='CRÉDITO')? 'selected' : '' }}>CRÉDITO</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Centro Atividade:
                <select class="form-control fonte-10" id="CodCa" name="CodCa">
                    <option value="">Selecione</option>
                    @foreach ($ca as $item )
                        <option value="{{$item->Cod}}" {{ ($provisao->CodCa==$item->Cod)? 'selected' : '' }} >{{$item->Ca}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2">
                Conta:
                <select class="form-control fonte-10" id="CodConta" name="CodConta">
                    <option value="">Selecione</option>
                    @foreach ($conta as $item )
                        <option value="{{$item->Cod}}" {{ ($provisao->Desp==$item->Cod)? 'selected' : '' }} >{{$item->Conta}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2">
                Vencimento:
                <input type="date" class="form-control fonte-10 parcela_previsao" id="DataVencBaixa" name="DataVencBaixa" value="{{$provisao->DataVencBaixa}}">
            </div>
            <div class="form-group col-md-2">
                Valor:
                <input type="text" class="form-control fonte-10 money-br parcela_previsao" id="ValorVenc" name="ValorVenc" value="{{number_format(($provisao->ValorVenc>0)? $provisao->ValorVenc : $provisao->ValorVenc*-1 ,2,',','.')}}">
            </div>
        </div>
        <div class="row fonte-10">
            <div class="form-group col-md-4">
                Obs:
                <textarea class="form-control fonte-10 parcela_previsao" id="Obs" name="Obs" rows="3">{{$provisao->Obs}}</textarea>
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
