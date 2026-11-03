@extends('layouts.model')
@section('content')
    @if (session()->get('success'))
        <div class="alert alert-success">
            {{ session()->get('success') }}
        </div>
        <br/>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        <br/>
    @endif
    <h3>
        <i class="fas fa-dollar-sign"></i> Cobrança
    </h3>

    <button class="btn btn-primary" type="button" data-toggle="collapse" data-target="#collapseExample" aria-expanded="false" aria-controls="collapseExample">
        <span class="fas fa-filter"></span> Filtros
    </button><p>
    <div class="collapse" id="collapseExample">
        <div class="card card-body">
            <form method="get" action="{{ route('projetos.formListAlteracaoFinanceiro') }}">
                @csrf
                <div class="row">
                    <div class="form-group col-md-6">
                        Cliente:
                        <input class="form-control" type="text" name="cliente" value="{{$filtroCliente}}">
                        <input class="form-control" type="hidden" name="Status" value="{{$dataForm['Status']}}">
                    </div>
                    <div class="form-group col-md-6">
                        Empreendimento:
                        <input class="form-control" type="text" name="centroCusto" value="{{$filtrocentroCusto}}">
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-3">
                        Apto:
                        <input class="form-control" type="text" name="nr" value="{{$filtroNr}}">
                    </div>
                    <div class="form-group col-md-3">
                        Orçamento:
                        <input class="form-control" type="text" name="nrOrcamento" value="{{$filtroNrOrcamento}}">
                    </div>
                </div>

                <button class="btn btn-primary" type="submit" >
                    <span class="fas fa-play"></span> Filtrar
                </button>
            </form >
        </div>
    </div>
    <p>
    <table class="table table-bordered table-condensed table-striped">
        <thead>
            <tr>
                <th width="5%" data-field="id">Cod</th>
                <th width="25%" data-field="name">Cliente</th>
                <th width="10%" data-field="name">R$ </th>
                <th width="10%" data-field="name">Cub</th>
                <th width="5%" data-field="">Ação</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($alteracao as $projeto)
                @if ($projeto->custo<0)
                    @php $font = 'class =fonte-vermelha' @endphp
                @else
                    @php $font = '' @endphp
                @endif
                <tr  {{$font}}>
                    <td align="center">{{$projeto->Cod}}</td>
                    <td align="">{{$projeto->Razao}}</td>
                    <td align="right">{{number_format($projeto->custo,2,',','.')}}</td>
                    <td align="right">{{number_format($projeto->custos_cub,4,',','.')}}</td>
                    <td>
                        <div class="btn-group-vertical">
                            <div class="btn-group">
                                <button type="button"  class="btn btn-outline-info dropdown-toggle" data-toggle="dropdown">
                                    <i class="fas fa-cogs"></i>
                                    <span>Ação</span>
                                </button>
                                <div class="dropdown-menu">
                                    <a class="dropdown-item" href="{{route('projetos.formListaFinanceiro',[$projeto->Cod])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}">
                                        <i class="fa fa-dollar-sign"></i>&nbsp;&nbsp;&nbsp;
                                        <span>Gera Financeiro</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Total</td>
                <td align="right">{{number_format(collect($alteracao)->sum('custo'),2,',','.')}}</td>
                <td align="right">{{number_format(collect($alteracao)->sum('custos_cub'),4,',','.')}}</td>
                <td ></td>
            </tr>
        </tfoot>
    </table>
{{--
    @if (isset($dataForm))
        {{ $alteracao->appends($dataForm)->links() }}
    @else
        {{ $alteracao->links() }}

    @endif --}}



@endsection


