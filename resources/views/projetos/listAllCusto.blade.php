@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    <script src="{{ (asset('js/projeto/projeto.js?v='.$version_js)) }}"></script>

    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="40%">
                <h3>
                    <i class="fa fa-pencil-ruler"></i> Projeto {{$reserva->no_apto}} {{$reserva->Ca}}
                </h3>
            </td>
            <td width="20%" align="center">
                @if ($dataForm['Status'])
                    <h3>
                        <a class="" href="{{route('projetos.formListAlteracao')}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}">
                            <i class="fas fa-arrow-left"></i>&nbsp;&nbsp;&nbsp;
                            <span>Voltar</span>
                        </a>
                    </h3>
                @else
                    <h3>
                        <a class="" href="{{route('projetos.formListAlteracaoApto',[$reserva->Id])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status=">
                            <i class="fas fa-arrow-left"></i>&nbsp;&nbsp;&nbsp;
                            <span>Voltar</span>
                        </a>
                    </h3>
                @endif
            </td>
            <td width="20%" align="center">
                <button class="btn cor-digiliza" data-toggle="modal" data-target="#modalCopiar" >
                    <h3>
                        <i class="fas fa-clone"></i>&nbsp;&nbsp;&nbsp;
                        <span>Copiar</span>
                    </h3>
                </button>
            </td>
        <td width="20%" align="center">
                <h3>
                    <a class="cor-digiliza" href="{{route('projetos.formAddCusto',[$idReserva,$idAlteracao])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}">
                        <i class="fas fa-plus-circle"></i>&nbsp;&nbsp;&nbsp;
                        <span>Novo</span>
                    </a>
                </h3>
            </td>
        </tr>
    </table><hr>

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

    <table class="table table-bordered table-condensed table-striped">
        <thead>
            <tr>
                <th width="5%" data-field="id">Id</th>
                <th width="20%" data-field="name">Produto</th>
                <th width="5%" data-field="name">Qtd</th>
                <th width="5%" data-field="name">Und</th>
                <th width="5%" data-field="name">R$ Unt</th>
                <th width="5%" data-field="name">R$ Total</th>
                <th width="5%" data-field="name">R$ Tot.Cub</th>
                <th width="5%" data-field="name">R$ Cub</th>
                <th width="10%" data-field="name">BDI</th>
                <th width="10%" data-field="name">%Impostos</th>
                <th width="5%" data-field="name">Cob.Cli.</th>
                <th width="7%" data-field="name">Data</th>
                <th width="5%" data-field="">Ação</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($custos as $custo)

                <tr>
                    <td align="center">{{$custo->IdCusto}}</td>
                    <td>{{$custo->descricao}}</td>
                    <td align="right">{{number_format($custo->qtd,2,',','.')}}</td>
                    <td align="center">{{$custo->und}}</td>
                    <td align="right">{{number_format($custo->custo/$custo->qtd,2,',','.')}}</td>
                    <td align="right">{{number_format($custo->custo,2,',','.')}}</td>
                    <td align="right">{{number_format($custo->custos_cub,4,',','.')}}</td>
                    <td align="right">{{number_format($custo->valor_cub,4,',','.')}}</td>
                    <td align="right"><input type="number" class="col-12 semBorda markup" id="markup" name="markup[]" step="any" decimal="2" id_altercaco="{{$custo->IdCusto}}" value="{{$custo->markup}}" ></td>
                    <td align="right"><input type="number" class="col-12 semBorda imposto" id="imposto" name="imposto[]" step="any" decimal="2" markup = {{$custo->markup}} id_altercaco="{{$custo->IdCusto}}" value="{{$custo->imposto}}" ></td>
                    <td align="center">
                                    <input type="checkbox" class="gera_fatura" id="gera_fatura" name="mgera_faturarkup[]" id_altercaco="{{$custo->IdCusto}}" {!! $custo->gera_fatura == ('S') ? 'checked' : '' ; !!}>
                                    <input type="hidden" class="col-12 custo" id="custo" name="custo[]" step="any" decimal="2" id_altercaco="{{$custo->IdCusto}}" value="{{$custo->custo}}" >
                    </td>
                    <td align="center">{{date('d/m/Y',strTotime($custo->data))}}</td>
                    <td>
                        <div class="btn-group-vertical">
                            <div class="btn-group">
                                <button type="button"  class="btn btn-outline-info dropdown-toggle" data-toggle="dropdown">
                                    <i class="fas fa-cogs"></i>
                                    <span>Ação</span>
                                </button>
                                <div class="dropdown-menu">
                                    @if($custo->statusAlteracao=='Orçamento')
                                        <a class="dropdown-item" href="{{route('projetos.formEditCusto',[$custo->Id_reserva,$custo->id_reserva_alteracao,$custo->IdCusto])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}">
                                            <i class="far fa-edit"></i>&nbsp;&nbsp;&nbsp;
                                            <span>Editar</span>
                                        </a>
                                        <a class="dropdown-item" href="#">
                                            <form action=" {{ route('projetos.custoDestroy',$custo->IdCusto) }} " method="POST">
                                                @csrf
                                                @method('delete')
                                                <input type="hidden" name='Id_reserva' value=" {{ $custo->Id_reserva }} ">
                                                <input type="hidden" name='id_reserva_alteracao' value=" {{ $custo->id_reserva_alteracao}} ">
                                                <input type="hidden" name='id_reserva_alteracao_custo' value=" {{ $custo->IdCusto}} ">
                                                <input type="hidden" name='cliente' value=" {{ $dataForm['cliente'] }} ">
                                                <input type="hidden" name='centroCusto' value=" {{ $dataForm['cliente']  }} ">
                                                <input type="hidden" name='nr' value=" {{ $dataForm['cliente']  }} ">
                                                <input type="hidden" name='Status' value=" {{$dataForm['cliente'] }} ">
                                                <i class="far fa-trash-alt"></i>
                                                <input type="submit" class="btn btn-default delete"  value="Eliminar">
                                            </form>
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
<!-- Modal -->
<div class="modal fade" id="modalCopiar" tabindex="-1" role="dialog" aria-labelledby="modalCopiarlLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalCopiarlLabel">Copiar Custos</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="group col-md-4">
                        Número da Alteração:
                        <input class="form-control" id="nrAlteracao" name="nrAlteracao" >
                        <input type="hidden" class="form-control" id="idProjeto" name="idProjeto" value="{{$reserva->Id}}">
                        <input type="hidden" class="form-control" id="idAlteracao" name="idAlteracao" value="{{$idAlteracao}}">

                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" id="copiarCustos" class="btn btn-primary"  data-dismiss="modal">Copiar</button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>
@endsection


