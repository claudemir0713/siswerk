@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp

    <script src="{{ (asset('js/projeto/previsao.js?v='.$version_js)) }}"></script>


    <div class="row">
        <div class="form-group col-md-6">
            <h3><i class="fas fa-ruble-sign"></i> Previsão </h3>
        </div>
    </div>
    <div class="row">
        <div class="form-group col-md-1">
            <button class="btn btn-primary btn-sm" type="button" data-toggle="collapse" data-target="#collapseExample" aria-expanded="false" aria-controls="collapseExample">
                <span class="fas fa-filter"></span> Filtros
            </button>
        </div>
        <div class="form-group col-md-1">
            <a class="btn btn-primary btn-sm" href="{{route('previsao.formAdd')}}">
                <i class="fas fa-plus-circle"></i>&nbsp;&nbsp;&nbsp;
                <span>Novo</span>
            </a>
        </div>
        <div class="form-group col-md-1">
            <button class="btn btn-danger btn-sm btn-block deletarSelecionados" type="button"   title="Deletar selecionados">
                <span class="far fa-trash-alt"></span>
            </button>
        </div>

    </div>

    <div class="collapse" id="collapseExample">
        <div class="card card-body fonte-10">
            <form method="get" action="{{ route('previsao.listAll') }}">
                @csrf
                <div class="row">
                    <div class="form-group col-md-2">
                        Conta:
                        <select  class="form-control fonte-10" id="Desp" name="Desp">
                            <option value="">Selecione</option>
                            @foreach ($conta as $item )
                                <option value="{{ $item->Cod }}" {{(old('Desp', $dateForm['Desp'] ?? '') == $item->Cod)? 'selected' : ''}}>{{ $item->Conta }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        Centro Atividade:
                        <select  class="form-control fonte-10" id="CodCa" name="CodCa">
                            <option value="">Selecione</option>
                            @foreach ($ca as $item )
                                <option value="{{ $item->Cod }}" {{(old('CodCa', $dateForm['CodCa'] ?? '') == $item->Cod)? 'selected' : ''}}>{{ $item->Ca }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        Data inicio:
                        <input class="form-control fonte-10" type="date" id="dti" name="dti" value="{{ old('dti',$dateForm['dti'] ?? '') }}">
                    </div>
                    <div class="form-group col-md-2">
                        Data fim:
                        <input class="form-control fonte-10" type="date" id="dtf" name="dtf" value="{{ old('dtf',$dateForm['dtf'] ?? '') }}">
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" type="submit" >
                    <span class="fas fa-play"></span> Filtrar
                </button>
            </form >
        </div><p>
    </div>
    <table class="table table-bordered table-condensed table-striped fonte-10">
        <thead>
            <tr>
                <th width="2%"><input type="checkbox" id="checkAll" title="selecinar todos"></th>
                <th width="5%">Conta</th>
                <th width="15%">Conta</th>
                <th width="5%">Cod.Ca</th>
                <th width="15%">Ca</th>
                <th width="10%">Valor</th>
                <th width="20%">Obs</th>
                <th width="8%" colspan="2"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($previsao as $item)
                <tr>
                    <td align="center">
                        <input class="checkboxVlr" type="checkbox" id="N{{ $item->N}}" name="N[]" N={{ $item->N}} value="{{$item->N}}">
                        {{$item->N}}
                    </td>
                    <td align="center"> {{ $item->Desp}} </td>
                    <td align=""> {{ $item->Conta}} </td>
                    <td align="center"> {{ $item->CodCa }} </td>
                    <td align=""> {{ $item->Ca}} </td>
                    <td align="right"> {{ number_format($item->ValorVenc,2,',','.') }} </td>
                    <td align=""> {{ $item->Obs }} </td>
                    <td align="center"  width="4%">
                        <a class="btn btn-warning btn-sm btn-block fonte-10" href="{{route('previsao.formEdit', ['N'=>$item->N])}}">
                            <i class="far fa-edit"></i>&nbsp;&nbsp;&nbsp;
                            <span>Editar</span>
                        </a>
                    </td>
                    <td align="center" width="4%">
                        <a class="btn btn-danger btn-sm fonte-10 btn-block delete" href="#" id="{{$item->N}}" route="/previsao/destroy" origem="previsao">
                            <i class="far fa-trash-alt"></i>&nbsp;&nbsp;&nbsp;
                            <span>Eliminar</span>
                        </a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection


