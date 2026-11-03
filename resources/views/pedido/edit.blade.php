@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp

    <script src="{{ (asset('js/projeto/banco.js?v='.$version_js)) }}"></script>
    <h3 class=""><i class="fas fa-hotel"></i> Banco</h3><hr>

    <form action=""  id="cadastro-banco"  method="post">
        @csrf
        @method('patch')
        <input type="hidden" name="route" id="route" value="/banco/edit/{{$banco->N}}">
        <input type="hidden" name="type" id="type" value="PATCH">

        <div class="row fonte-10">
            <div class="form-group col-md-1">
                Código:
                <input class="form-control fonte-10" type="text" name="Cod" id="Cod" value="{{$banco->Cod}}"  readonly>
            </div>
            <div class="form-group col-md-3">
                Banco:
                <input class="form-control fonte-10" type="text" name="Banco" id="Banco" value="{{$banco->Banco}}" autofocus>
            </div>
            <div class="form-group col-md-1">
                Constitui Saldo:
                <select class="form-control fonte-10" id="ConsSaldo" name="ConsSaldo">
                    <option value="-1" {{ ($banco->ConsSaldo=='S')? 'selected' : '' }}>Sim</option>
                    <option value="0" {{ ($banco->ConsSaldo=='N')? 'selected' : '' }}>Não</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Tipo:
                <select class="form-control fonte-10" id="tipoConta" name="tipoConta">
                    <option value="Conta Corrente" {{ ($banco->tipoConta=='Conta Corrente')? 'selected' : '' }}>Conta Corrente</option>
                    <option value="Aplicação" {{ ($banco->tipoConta=='Aplicação')? 'selected' : '' }}>Aplicação</option>
                </select>
            </div>
            <div class="form-group col-md-1">
                Monitora aplic.:
                <select class="form-control fonte-10" id="MonitoraAplicacao" name="MonitoraAplicacao">
                    <option value="N" {{ ($banco->MonitoraAplicacao=='N')? 'selected' : '' }}>Não</option>
                    <option value="S" {{ ($banco->MonitoraAplicacao=='S')? 'selected' : '' }}>Sim</option>
                </select>
            </div>
            <div class="form-group col-md-3">
                Empreendimento:
                <select class="form-control fonte-10" id="cod_ca" name="cod_ca">
                    <option value="0">Sem</option>
                    @foreach ($ca as $item )
                        <option value="{{$item->Cod}}" {{ ($banco->cod_ca==$item->Cod)? 'selected' : '' }} >{{$item->Ca}}</option>
                    @endforeach
                </select>
            </div>
        </div><hr>
        <div class="row">
            <div class="form-group col-md-1">
                <button type="submit" name="sair"  class="btn btn-success btn-block btn-sm salvar">
                    <span class="fas fa-save"></span> Salvar
                </button>
            </div>
            <div class="form-group col-md-1">
                <button type="button" name="sair" id="sair" value="" class="btn btn-danger btn-block btn-sm">
                    <span class="fa fa-door-open"></span> Sair
                </button>
            </div>
        </div>
    </form>

    <script>
        $(document).ready(function(){
            $('button#sair').click(function(){
                $(location).attr('href',url+'/banco');
            })

        })
    </script>
@endsection
