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
                    {{-- {{dd($reserva)}} --}}
                    <i class="fa fa-pencil-ruler"></i> Projeto {{$reserva->no_apto}} {{$reserva->Ca}}
                </h3>
            </td>
            <td width="20%" align="center">
                <h3>
                    <a class="" href="{{route('projetos.listAll')}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}">
                        <i class="fas fa-arrow-left"></i>&nbsp;&nbsp;&nbsp;
                        <span>Voltar</span>
                    </a>
                </h3>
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
                    <a class="cor-digiliza" href="{{route('projetos.formAddAlteracao',$reserva->Id)}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}">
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
                <th width="5%" data-field="name">Tipo</th>
                <th width="10%" data-field="name">Serviço</th>
                <th width="10%" data-field="name">Descrição</th>
                <th width="5%" data-field="name">Solicitante</th>
                <th width="5%" data-field="name">Status</th>
                <th width="5%" data-field="name">Data</th>
                <th width="5%" data-field="name">R$ Cobrar</th>
                <th width="5%" data-field="name">Cobrança Gerada</th>
                <th width="5%" data-field="">Ação</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($alteracao as $projeto)
                {{-- {{dd($projeto)}} --}}
                @php
                    if($projeto->Tipo=='Crédito'){$bgColor = 'class="fonte-vermelha"';}else{$bgColor ='';};
                @endphp
                <tr>
                    <td align="center" {{$bgColor}}>{{$projeto->Id}}</td>
                    <td align="">{{$projeto->Tipo}}</td>
                    <td align="">{{$projeto->servico}}</td>
                    <td align="">{{$projeto->descricao}}</td>
                    <td align="">{{$projeto->solicitante}}</td>
                    <td align="">
                        <select id="status" class="status semBorda" id_altercaco="{{$projeto->Id}}" {{ ($projeto->cobranca_gerada=='S' || $projeto->status == 'Concluido' || $projeto->status == 'Cancelado') ? 'disabled' : ''}} >
                            <option value="Orçamento" {{ trim($projeto->status) == 'Orçamento' ? 'selected' : ''}}>Orçamento</option>
                            <option value="Em Aprovação" {{ trim($projeto->status) == 'Em Aprovação' ? 'selected' : ''}}>Em Aprovação</option>
                            <option value="Financeiro" {{ trim($projeto->status) == 'Financeiro' ? 'selected' : ''}}>Financeiro</option>
                            <option value="Agendamento" {{ trim($projeto->status) == 'Agendamento' ? 'selected' : ''}}>Agendamento</option>
                            <option value="Execução" {{ trim($projeto->status) == 'Execução' ? 'selected' : ''}}>Execução</option>
                            <option value="Concluído" {{ trim($projeto->status) == 'Concluído' ? 'selected' : ''}}>Concluído</option>
                            <option value="Cancelado" {{ trim($projeto->status) == 'Cancelado' ? 'selected' : ''}}>Cancelado</option>
                        </select>
                    </td>
                    <td align="">{{date('d/m/Y',strtotime($projeto->data))}}</td>
                    <td align="">{{number_format($projeto->vlr_cobrar,2,',','.')}}</td>
                    <td align="">{{$projeto->cobranca_gerada}}</td>
                    <td>
                        <div class="btn-group-vertical">
                            <div class="btn-group">
                                <button type="button"  class="btn btn-outline-info dropdown-toggle" data-toggle="dropdown">
                                    <i class="fas fa-cogs"></i>
                                    <span>Ação</span>
                                </button>
                                <div class="dropdown-menu">
                                    <a class="dropdown-item" href="{{route('projetos.formEditAlteracao',[$projeto->id_reserva,$projeto->Id])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status=">
                                        <i class="far fa-edit"></i>&nbsp;&nbsp;&nbsp;
                                        <span>Editar</span>
                                    </a>
                                    <a class="dropdown-item" href="{{route('projetos.orcamentoAnexo',[$projeto->Id,$projeto->Cod])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}" target="_blank">
                                        <i class="fa fa-upload"></i>&nbsp;&nbsp;&nbsp;
                                        <span>Anexos</span>
                                    </a>
                                    <a class="dropdown-item" href="{{route('projetos.formListAllCusto',[$projeto->Id,$projeto->id_reserva])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status=">
                                        <i class="fa fa-dollar-sign"></i>&nbsp;&nbsp;&nbsp;
                                        <span>Custos</span>
                                    </a>
                                    <a class="dropdown-item" href="{{route('projetos.orcamentoPdf',[$projeto->Id])}}?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}" target="_blank">
                                        <i class="fa fa-print"></i>&nbsp;&nbsp;&nbsp;
                                        <span>Imprimir</span>
                                    </a>
                                    @if (trim($projeto->status) == 'Orçamento')
                                        <a class="dropdown-item" href="#">
                                            <form action=" {{ route('projetos.destroyAlteraco',['idAlteracao'=> $projeto->Id]) }} " method="POST">
                                                @csrf
                                                @method('delete')
                                                <input type="hidden" name='projeto' value=" {{ $projeto->id_reserva }} ">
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
                @foreach ($anexos as $anexo )
                    @if($anexo->id == $projeto->Id)
                        <tr>
                            <td></td>
                            <td align="center">
                                <a href="{{ url('/storage/arquivos/'.$anexo->anexo)  }}" target="_blank">
                                    <i class="fa fa-download"></i>
                                </a>
                            </td>
                            <td colspan="8" class="fonte-10">
                                <b><i>{{$anexo->descricao}}</i></b>
                            </td>
                            </td>
                        </tr>
                    @endif
                @endforeach
            @endforeach
        </tbody>
    </table>

    @if (isset($dataForm))
        {{ $alteracao->appends($dataForm)->links() }}
    @else
        {{ $alteracao->links() }}

    @endif


<!-- Modal -->
    <div class="modal fade" id="modalCopiar" tabindex="-1" role="dialog" aria-labelledby="modalCopiarlLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCopiarlLabel">Copiar Alteração</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fechar">
                    <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="group col-md-4">
                            Número
                            <input class="form-control" id="nrAlteracao" name="nrAlteracao" >
                            <input type="hidden" class="form-control" id="idProjeto" name="idProjeto" value="{{$reserva->Id}}">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" id="copiarAlteracao" class="btn btn-primary"  data-dismiss="modal">Copiar</button>
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>
@endsection


