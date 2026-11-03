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
    <form action="{{route('financeiro.baixaContabildiade')}}" target="_blanck" >
        <div class="row">
            <div class="form-group col-md-2">
                Ano:
                <input class="form-control" type="number" name="ano" id="ano" value="{{date('Y')}}">
            </div>
            <div class="form-group col-md-2">
                Mês:
                <input class="form-control" type="number" name="mes" id="mes" value="{{date('m')-1}}">
            </div>
            <div class="form-group col-md-2">
                Tipo:
                <select id="Tipo" name="Tipo">
                    <option value="DÉBITO">DÉBITO</option>
                    <option value="CRÉDITO">CRÉDITO</option>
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

        </div>
        <div class="row">
            <div class="form-group col-md-2">
                <button class="btn btn-success"><i class="fa fa-print"></i> Gerar</button>
            </div>
        </div>
    </form>
@endsection


