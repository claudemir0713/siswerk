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
        <i class="fa fa-pencil-ruler"></i> Projetos
    </h3>

    <button class="btn btn-primary" type="button" data-toggle="collapse" data-target="#collapseExample" aria-expanded="false" aria-controls="collapseExample">
        <span class="fas fa-filter"></span> Filtros
    </button><p>
    <div class="collapse" id="collapseExample">
        <div class="card card-body">
            <form method="get" action="{{ route('projetos.formListAlteracao') }}">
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
                    <div class="form-group col-md-3">
                        Serviço:
                        <select class="form-control" name="servico" >
                            <option value="">Todos</option>
                            @foreach ($servicos as $servico)
                                <option value="{{$servico->servico}}">{{$servico->servico}}</option>
                            @endforeach
                        </select>

                    </div>
                </div>

                <button class="btn btn-primary" type="submit" >
                    <span class="fas fa-play"></span> Filtrar
                </button>
            </form >
        </div>
    </div>
    <p>
    <table class="table table-bordered table-condensed table-striped fonte-10">
        <thead>
            <tr>
                <th width="5%" data-field="id">Id</th>
                <th width="15%" data-field="name">Empreendimento</th>
                <th width="20%" data-field="name">Cliente/Apto</th>
                <th width="5%" data-field="name">Tipo</th>
                <th width="10%" data-field="name">Serviço</th>
                <th width="10%" data-field="name">Descrição</th>
                <th width="5%" data-field="name">Solicitante</th>
                <th width="10%" data-field="name">Status</th>
                <th width="5%" data-field="name">Data</th>
                <th width="5%" data-field="name">R$ Cobrar</th>
                {{-- <th width="5%" data-field="name">Cobrança Gerada</th> --}}
                <th width="5%" data-field="">Ação</th>
            </tr>
        </thead>
        <tbody>
            {{-- {{dd($alteracao)}} --}}
            @foreach ($alteracao as $projeto)
                @php
                    if($projeto->Tipo=='Crédito'){$bgColor = 'class="fonte-vermelha"';}else{$bgColor ='';};
                @endphp
                <tr>
                    <td align="center" {{$bgColor}}>{{$projeto->Id}}</td>
                    <td align="">{{$projeto->Ca}}</td>
                    <td align="">{{$projeto->no_apto}} - {{$projeto->Razao}}</td>
                    <td align="">{{$projeto->Tipo}}</td>
                    <td align="">{{$projeto->servico}}</td>
                    <td align="">{{$projeto->descricao}}</td>
                    <td align="">{{$projeto->solicitante}}</td>
                    <td align="">

                        @if ($projeto->status == 'Concluido' && $projeto->cobranca_gerada=='S')
                            @php
                                $disabled = 'disabled';
                                $title ='';
                            @endphp
                        @elseif ($projeto->status == 'Orçamento' && $projeto->vlr_cobrar ==null)
                            @php
                                $disabled = 'disabled';
                                $title ='Orçamento sem valor';
                            @endphp
                        @elseif ($projeto->status == 'Aprovado' && $projeto->Razao ==null)
                            @php
                                $disabled = 'disabled';
                                $title = "Apto sem cliente";
                            @endphp
                        @else
                            @php
                                $disabled = '';
                                $title ='';
                            @endphp
                        @endif

                        <select id="status" class="status semBorda" id_altercaco="{{$projeto->Id}}" {{ $disabled }} title="{{ $title }}">
                            @if ($projeto->status=='Orçamento' && $projeto->cobranca_gerada!='S')
                                <option value="Orçamento" {{ trim($projeto->status) == 'Orçamento' ? 'selected' : ''}}>Orçamento</option>
                                <option value="Em Aprovação" {{ trim($projeto->status) == 'Em Aprovação' ? 'selected' : ''}}>Em Aprovação</option>
                                <option value="Cancelado" {{ trim($projeto->status) == 'Cancelado' ? 'selected' : ''}}>Cancelado</option>
                            @endif

                            @if ($projeto->status=='Em Aprovação' && $projeto->cobranca_gerada!='S')
                                <option value="Orçamento" {{ trim($projeto->status) == 'Orçamento' ? 'selected' : ''}}>Orçamento</option>
                                <option value="Em Aprovação" {{ trim($projeto->status) == 'Em Aprovação' ? 'selected' : ''}}>Em Aprovação</option>
                                <option value="Financeiro" {{ trim($projeto->status) == 'Financeiro' ? 'selected' : ''}}>Financeiro</option>
                                <option value="Execução" {{ trim($projeto->status) == 'Execução' ? 'selected' : ''}}>Execução</option>
                                <option value="Cancelado" {{ trim($projeto->status) == 'Cancelado' ? 'selected' : ''}}>Cancelado</option>
                            @endif

                            @if ($projeto->status=='Agendamento')
                                <option value="Orçamento" {{ trim($projeto->status) == 'Orçamento' ? 'selected' : ''}}>Orçamento</option>
                                <option value="Agendamento" {{ trim($projeto->status) == 'Agendamento' ? 'selected' : ''}}>Agendamento</option>
                                <option value="Execução" {{ trim($projeto->status) == 'Execução' ? 'selected' : ''}}>Execução</option>
                                <option value="Cancelado" {{ trim($projeto->status) == 'Cancelado' ? 'selected' : ''}}>Cancelado</option>
                            @endif

                            @if ($projeto->status=='Execução')
                                <option value="Execução" {{ trim($projeto->status) == 'Execução' ? 'selected' : ''}}>Execução</option>
                                <option value="Concluído" {{ trim($projeto->status) == 'Concluído' ? 'selected' : ''}}>Concluído</option>
                                <option value="Cancelado" {{ trim($projeto->status) == 'Cancelado' ? 'selected' : ''}}>Cancelado</option>
                            @endif

                        </select>
                    </td>
                    <td align="">{{date('d/m/Y',strtotime($projeto->data))}}</td>
                    <td align="right">{{number_format($projeto->vlr_cobrar,2,',','.')}}</td>
                    {{-- <td align="">{{$projeto->cobranca_gerada}}</td> --}}
                    <td>
                        <div class="btn-group-vertical">
                            <div class="btn-group">
                                <button type="button"  class="btn btn-outline-info dropdown-toggle" data-toggle="dropdown">
                                    <i class="fas fa-cogs"></i>
                                    <span>Ação</span>
                                </button>
                                <div class="dropdown-menu">
                                    @if ($dataForm['Status']!='Concluído')
                                        <a class="dropdown-item" href="{{route('projetos.formEditAlteracao',[$projeto->id_reserva,$projeto->Id])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}">
                                            <i class="far fa-edit"></i>&nbsp;&nbsp;&nbsp;
                                            <span>Editar</span>
                                        </a>
                                        <a class="dropdown-item" href="{{route('projetos.orcamentoAnexo',[$projeto->Id,$projeto->Cod])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}" target="_blank">
                                            <i class="fa fa-upload"></i>&nbsp;&nbsp;&nbsp;
                                            <span>Anexos</span>
                                        </a>
                                            <a class="dropdown-item" href="{{route('projetos.formListAllCusto',[$projeto->Id,$projeto->id_reserva])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}" target="_blank">
                                            <i class="fa fa-dollar-sign"></i>&nbsp;&nbsp;&nbsp;
                                            <span>Custos</span>
                                        </a>
                                        <a class="dropdown-item" href="{{route('projetos.orcamentoPdf',[$projeto->Id])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}" target="_blank">
                                            <i class="fa fa-print"></i>&nbsp;&nbsp;&nbsp;
                                            <span>Imprimir</span>
                                        </a>
                                    @else

                                    @endif
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    {{-- @if (isset($dataForm))
        {{ $alteracao->appends($dataForm)->links() }}
    @else
        {{ $alteracao->links() }}

    @endif --}}



@endsection


