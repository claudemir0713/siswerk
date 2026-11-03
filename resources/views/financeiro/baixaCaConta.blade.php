@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    @push('scripts')
        <script src="{{ asset('js/projeto/financeiro.js?v='.$version_js.'-financeiro-jquery-fix-1') }}"></script>
    @endpush

    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="60%">
                <h3>
                    <i class="fa fa-dollar"></i> Financeiro
                </h3>
            </td>
        </tr>
    </table><hr>
    <form action="{{route('financeiro.ImprimirbaixaCaConta')}}" target="_blanck" >
        <div class="row">
            <div class="form-group col-md-2">
                Data inicial:
                <input class="form-control" type="date" name="dataI" id="dataI" >
            </div>
            <div class="form-group col-md-2">
                Data final:
                <input class="form-control" type="date" name="dataF" id="dataF" >
            </div>
            <div class="form-group col-md-3">
                Centro de custo:
                <select name="ca" id="ca">
                    <option value="">Selecione</option>
                    @foreach ( $ca as $item )
                        <option value="{{$item->Cod}}">{{$item->Ca}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-3">
                Conta:
                <select name="conta[]" id="conta" multiple>
                    <option value="">Selecione</option>
                    @foreach ( $conta as $item )
                        <option value="{{$item->Cod}}">{{$item->Conta}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2">
                Tipo:
                <select name="tipo" id="tipo">
                    <option value="%">Todos</option>
                    <option value="Débito">Débito</option>
                    <option value="Crédito">Crédito</option>
                </select>
            </div>
            <div class="form-group col-md-6">
                Cliente:
                <input class="form-control" type="text" name="cliente" id="cliente" >
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-2">
                <button class="btn btn-success"><i class="fa fa-print"></i> Imprimir</button>
            </div>
        </div>
    </form>
@endsection


