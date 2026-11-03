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
    <button class="btn btn-primary" type="button" data-toggle="collapse" data-target="#collapseExample" aria-expanded="false" aria-controls="collapseExample">
        <span class="fas fa-filter"></span> Filtros
    </button><p>
    <div class="collapse" id="collapseExample">
        <div class="card card-body">
            <form method="get" action="{{ route('financeiro.vinculaFinanceiro') }}">
                @csrf
                <div class="row">
                    <div class="form-group col-md-3">
                        Centro de custo:
                        <select name="CodCa" id="CodCa">
                            <option value="">Selecione</option>
                            @foreach ( $ca as $item )
                                <option value="{{$item->Cod}}">{{$item->Ca}}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        Conta:
                        <select name="Desp" id="Desp">
                            <option value="">Selecione</option>
                            @foreach ( $conta as $item )
                                <option value="{{$item->Cod}}">{{$item->Conta}}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-6">
                        Cliente:
                        <select name="cli" id="cli">
                            <option value="">Selecione</option>
                            @foreach ( $cli as $item )
                                <option value="{{$item->Cod}}">{{$item->Razao}}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row">
                    <button class="btn btn-primary" type="submit" >
                        <span class="fas fa-play"></span> Filtrar
                    </button>
                </div>
            </form>
@endsection


