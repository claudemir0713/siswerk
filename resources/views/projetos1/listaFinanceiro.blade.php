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
    <div class="row">
        <div class="form-group col-md-4">
            <h3>
                @if ($alteracao)
                    {{$alteracao[0]->Razao}}
                @endif
            </h3>
        </div>
        <div class="form-group col-md-4" align="right">
            <h3>
                @if ($alteracao)
                    <a class="linkNovoSaldo" href="{{route('projetos.formGeraFinanceiroAlteracao',$alteracao[0]->codCli)}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}&Financeiro=N">
                        <i class="fa fa-dollar-sign"></i>
                        <span>Gera Financeiro</span>
                    </a>
                @endif
            </h3>
        </div>
        <div class="form-group col-md-2" align="right">
            <h3>
                @if ($alteracao)
                    <a class="" href="{{route('projetos.cobrancaPdf',$alteracao[0]->codCli)}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}&Financeiro=N" target="_blank"  >
                        <i class="fa fa-print"></i>
                        <span>Imprimir</span>
                    </a>
                @endif
            </h3>
        </div>
        <div class="form-group col-md-2"  align="right">
            <h3>
                <a class="" href="{{route('projetos.formListAlteracaoFinanceiro')}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}&Financeiro=N">
                    <i class="fas fa-arrow-left"></i>
                    <span>Voltar</span>
                </a>
            </h3>
        </div>
    </div>
    <table class="table table-bordered table-condensed table-striped">
        <thead>
            <tr>
                <th width="5%" data-field="id">Orçamento</th>
                <th width="5%" data-field="id">Tipo</th>
                <th width="25%" data-field="name">Empreendimento</th>
                <th width="10%" data-field="name">Apto</th>
                <th width="10%" data-field="name">R$</th>
                <th width="10%" data-field="name">Cub</th>
                <th width="5%" data-field="name"></th>
                <th width="10%" data-field="name">Status</th>
                <th width="10%" data-field="name"></th>
            </tr>
        </thead>
        <tbody>
            {{-- {{dd($alteracao)}} --}}
            @foreach ($alteracao as $projeto)
                @if ($projeto->custo<0)
                    @php $font = 'class =fonte-vermelha' @endphp
                @else
                @php $font = '' @endphp
                @endif
                <tr  {{$font}}>
                    <td align="center">{{$projeto->orcamento}}</td>
                    <td align="">{{$projeto->Tipo}}</td>
                    <td align="">{{$projeto->Ca}}</td>
                    <td align="">{{$projeto->no_apto}}</td>
                    <td align="right"><span class="custo">{{number_format($projeto->custo,2,',','.')}}</span> </td>
                    <td align="right">{{number_format($projeto->custos_cub,4,',','.')}}</td>
                    <td align="center"><input type="checkbox" class="geraFinanceiro" @if ($projeto->geraFinanceiro=='S') {{'checked'}}@endif value="{{$projeto->orcamento}}" ></td>
                    <td align="">
                        <select id="status" class="status semBorda" id_altercaco="{{$projeto->orcamento}}" {{ ($projeto->cobranca_gerada=='S' && $projeto->status == 'Concluido') ? 'disabled' : ''}} >
                            <option value="Em Aprovação" {{ trim($projeto->status) == 'Em Aprovação' ? 'selected' : ''}}>Em Aprovação</option>
                            <option value="Financeiro" {{ trim($projeto->status) == 'Financeiro' ? 'selected' : ''}}>Financeiro</option>
                            <option value="Execução" {{ trim($projeto->status) == 'Execução' ? 'selected' : ''}}>Execução</option>
                            <option value="Concluído" {{ trim($projeto->status) == 'Concluído' ? 'selected' : ''}}>Concluído</option>
                        </select>
                    </td>
                    <td>
                        <div class="btn-group-vertical">
                            <div class="btn-group">
                                <button type="button"  class="btn btn-outline-info dropdown-toggle" data-toggle="dropdown">
                                    <i class="fas fa-cogs"></i>
                                    <span>Ação</span>
                                </button>
                                <div class="dropdown-menu">
                                    <a class="dropdown-item" href="{{route('projetos.orcamentoAnexo',[$projeto->orcamento,$projeto->Cod])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}" target="_blank">
                                        <i class="fa fa-upload"></i>&nbsp;&nbsp;&nbsp;
                                        <span>Anexos</span>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
                <tr>
                    <td colspan="5">Total</td>
                    <td align="right">
                        {{number_format(collect($alteracao)->sum('custo'),2,',','.')}}
                    </td>
                    <td align="right">{{number_format(collect($alteracao)->sum('custos_cub'),2,',','.')}}</td>
                    <td colspan="2" align="right">
                        <span class="novoSaldo"></span>
                    </td>
                </tr>
        </tbody>
    </table>
@endsection


