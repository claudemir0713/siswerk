@extends('layouts.model')
@section('content')
    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="80%">
                <h3>
                    <i class="fa fa-pencil-ruler"></i> Unidades
                </h3>
            </td>
            <td width="50%" align="center">
                <h3>
                    <a class="cor-digiliza" href="{{route('projetos.formAddProjetos')}}?cliente={{$dateForm['cliente']}}&centroCusto={{$dateForm['centroCusto']}}&nr={{$dateForm['nr']}}&Status=">
                        <i class="fas fa-plus-circle"></i>&nbsp;&nbsp;&nbsp;
                        <span>Novo</span>
                    </a>
                </h3>
            </td>
        </tr>
    </table><hr>

    <button class="btn btn-primary" type="button" data-toggle="collapse" data-target="#collapseExample" aria-expanded="false" aria-controls="collapseExample">
        <span class="fas fa-filter"></span> Filtros
    </button><p>
    <div class="collapse" id="collapseExample">
        <div class="card card-body">
            <form method="get" action="{{ route('projetos.listAll') }}">
                @csrf
                <div class="row">
                    <div class="form-group col-md-6">
                        Cliente:
                        <input class="form-control" type="text" name="cliente" value="{{ array_key_exists('cliente',$dateForm) ? $dateForm['cliente'] : '' }}">
                    </div>
                    <div class="form-group col-md-6">
                        Empreendimento:
                        <select class="form-control" name="centroCusto" id="centroCusto">
                            <option value="0">Selecione</option>
                            @foreach ($centroCusto as $item)
                                <option value="{{$item->Cod}}" {{ (array_key_exists('centroCusto',$dateForm))? (($dateForm['centroCusto']==$item->Cod) ? 'selected' : '') :'' }} >{{$item->Ca}}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-3">
                        Apto:
                        <input class="form-control" type="text" name="nr" value="{{ array_key_exists('nr',$dateForm) ? $dateForm['nr'] : '' }}">
                    </div>
                    <div class="form-group col-md-3">
                        Alteração:
                        <select class="form-control" name="alteracao">
                            <option value="">Todos</option>
                            @foreach ($servicos as $servico)
                                <option value="{{$servico->Id}}">{{$servico->servico}}</option>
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
    <table class="table table-bordered table-condensed fonte-12">
        <thead>
            <tr>
                <th width="5%">Id</th>
                <th width="10%">Empreendimento</th>
                <th width="10%">Apto</th>
                <th width="30%">Cliente</th>
                <th width="5%">Vagas</th>
                <th width="10%">R$</th>
                <th width="10%">Cubs</th>
                <th width="10%">Status</th>
                <th width="5%">M²</th>
                <th width="5%">Ação</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($projetos as $projeto )
                <tr>
                    <td align="center"> {{ $projeto->Id }} </td>
                    <td align="center"> {{ $projeto->Ca }} </td>
                    <td align="center" title="{{ $projeto->Desc_apto }}"> {{ $projeto->no_apto }} </td>
                    <td> {{ $projeto->Razao }} </td>
                    <td align="center"> {{ $projeto->no_vagas_garagem }} </td>
                    <td align="right"> {{ number_format($projeto->vl_negociado,2,',','.') }} </td>
                    <td align="right"> {{ number_format($projeto->cubs,3,',','.') }} </td>
                    <td align="center"> {{ $projeto->Status }} </td>
                    <td align="right"> {{ number_format($projeto->m2,3,',','.') }} </td>
                    <td>
                        <div class="btn-group-vertical">
                            <div class="btn-group">
                            <button type="button"  class="btn btn-outline-info dropdown-toggle" data-toggle="dropdown">
                                <i class="fas fa-cogs"></i>
                                <span>Ação</span>
                            </button>
                            <div class="dropdown-menu">
                                <a class="dropdown-item" href="{{route('projetos.formEditProjetos',$projeto->Id )}}?cliente={{$dateForm['cliente']}}&centroCusto={{$dateForm['centroCusto']}}&nr={{$dateForm['nr']}}&Status=">
                                    <i class="far fa-edit"></i>&nbsp;&nbsp;&nbsp;
                                    <span>Editar</span>
                                </a>
                                <a class="dropdown-item" href="{{route('projetos.formListAlteracaoApto',$projeto->Id)}}?cliente={{$dateForm['cliente']}}&centroCusto={{$dateForm['centroCusto']}}&nr={{$dateForm['nr']}}&Status=">
                                    <i class="far fa-building"></i>&nbsp;&nbsp;&nbsp;
                                    <span>Alteração</span>
                                </a>
                                @if ($projeto->Razao && $projeto->Status=="Vendido" && $projeto->financeiro==0)
                                    <a class="dropdown-item" href="{{route('projetos.formListFinanceiroApto',['projeto'=>$projeto->Id,'empreendimento'=>$projeto->cod_cc,'cliente_id'=>$projeto->cod_cli])}}&cliente={{$dateForm['cliente']}}&centroCusto={{$dateForm['centroCusto']}}&nr={{$dateForm['nr']}}&Status=" target="_blanck">
                                        <i class="fas fa-money-bill-alt"></i>&nbsp;&nbsp;&nbsp;
                                        <span>Financeiro</span>
                                    </a>
                                @elseif ($projeto->Razao && $projeto->Status=="Vendido" && $projeto->financeiro>=0)
                                    <a class="dropdown-item" href="{{route('projetos.formListComissao',['projeto'=>$projeto->Id,'empreendimento'=>$projeto->cod_cc,'cliente_id'=>$projeto->cod_cli])}}&cliente={{$dateForm['cliente']}}&centroCusto={{$dateForm['centroCusto']}}&nr={{$dateForm['nr']}}&Status=" target="_blanck">
                                        <i class="fas fa-money-bill-alt"></i>&nbsp;&nbsp;&nbsp;
                                        <span>Comissão</span>
                                    </a>
                                @endif
                                <a class="dropdown-item" href="#">
                                    <form action=" {{ route('projetos.destroy',['projeto'=> $projeto->Id ]) }} " method="POST">
                                        @csrf
                                        @method('delete')
                                        <input type="hidden" name='projeto' value=" {{ $projeto->Id }} ">
                                        <i class="far fa-trash-alt"></i>
                                        <input type="submit" class="btn btn-default delete"  value="Eliminar">
                                    </form>
                                </a>
                            </div>
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if (isset($dateForm))
        {{$projetos->appends($dateForm)->links()}}
    @else
        {{$projetos->links()}}
    @endif

@endsection


