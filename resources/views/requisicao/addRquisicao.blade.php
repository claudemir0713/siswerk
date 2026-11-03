@extends('layouts.model')

@section('content')
    <h3 class=""><i class="fa fa-cogs"></i> Requisição</h3>
    <hr>
    <form action=""  id="cadastro-requisicao"  method="post">
        @csrf
        <input type="hidden" name="route" id="route" value="/requisicao/store">
        <input type="hidden" name="type" id="type" value="POST">
        <input type="hidden" name="origem" id="origem" value="requisicao">
        <div class="row">
            <div class="form-group col-md-3">
                Data:
                <input class="form-control" type="date" id="data" name="data" value="{{ date('Y-m-d') }}" autofocus>
            </div>
            <div class="form-group col-md-2">
                Qtd:
                <input class="form-control limpar" type="number" step="any" id="qtd" name="qtd">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-4">
                Material:
                <select class="form-control" id="material" name="material">
                    <option value="">Selecione</option>
                    @foreach ($materiais as $item )
                        <option value="{{ $item->Id }}">{{ $item->descricao }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-4">
                Despesa:
                <select class="form-control" id="despesa" name="despesa">
                    <option value="">Selecione</option>
                    @foreach ($contas as $item )
                        <option value="{{ $item->Cod }}">{{ $item->Conta }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-4">
                Origem:
                <select class="form-control" id="origem" name="origem">
                    <option value="">Selecione</option>
                    @foreach ($cas as $ca )
                        <option value="{{ $ca->Cod }}">{{ $ca->Ca }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-4">
                Destino:
                <select class="form-control" id="destino" name="destino">
                    <option value="">Selecione</option>
                    @foreach ($cas as $ca1 )
                        <option value="{{ $ca1->Cod }}">{{ $ca1->Ca }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <hr>
        <div class="row">
            <div class="form-group col-md-3">
                <button type="submit" name="sair"  class="btn btn-success btn-block salvar">
                    <span class="fas fa-save"></span> Salvar
                </button>
            </div>
                <div class="form-group col-md-3">
                    <button type="button" name="sair" id="sair" value="" class="btn btn-danger btn-block">
                        <span class="fa fa-door-open"></span> Sair
                    </button>
                </div>
            </div>
        </div>
    </form>



<script>
    $(document).ready(function(){

        $('button#sair').click(function(){
            $(location).attr('href',url+'/requisicao');
        })
    })

</script>

@endsection



