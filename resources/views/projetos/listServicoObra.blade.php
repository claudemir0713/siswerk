@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    <script src="{{ (asset('js/projeto/projeto.js?v='.$version_js)) }}"></script>

    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="80%">
                <h3>
                    <i class="fa fa-edit"></i> Serviço Obra
                </h3>
            </td>
        </tr>
    </table><hr>
    <form method="post" action="{{ route('projetos.listServicosObrasPdf') }}" target="_blank">
        <div class="row">
                @csrf
            <div class="form-group col-md-3">
                Empreendimento:
                <select id="cc" name="cc">
                    <option value="">Todos</option>
                    @foreach ($cc as $item )
                        <option value="{{$item->Cod}}">{{$item->Ca}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-3">
                Serviço:
                <select id="servico" name="servico">
                    <option value="">Todos</option>
                    @foreach ($servico as $item )
                        <option value="{{$item->servico}}">{{$item->servico}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2">
                Apto:
                <input class="form-control" type="text" id="unidade" name="unidade">
            </div>
            <div class="form-group col-md-3">
                Status:
                <select class="form-control" type="text" id="status" name="status[]" multiple>
                    <option value="Orçamento">Orçamento</option>
                    <option value="Em Aprovação">Em Aprovação</option>
                    <option value="Agendamento" selected>Agendamento</option>
                    <option value="Execução" selected>Execução</option>
                    <option value="Concluído">Concluído</option>
                    <option value="Cancelado">Cancelado</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                <br>
                <button type="button" class="btn btn-success" id="btnBuscaServicoObra"><span class="fa fa-search" value="buscar"></span> Buscar</button>
            </div>
            <div class="form-group col-md-2">
                <br>
                <button type="submit" class="btn btn-success" id="btnBuscaServiImprimir"><span class="fa fa-print" value="imprimir"></span> Imprimir</button>
            </div>
        </div>
    </form>
    <table class="table table-bordered table-condensed fonte-10">
        <thead>
            <tr>
                <th width="5%">#</th>
                <th width="10%">Empreendimento</th>
                <th width="5%">Unidade</th>
                <th width="20%">Cliente</th>
                <th width="5%">tipo</th>
                <th width="10%">Serviço</th>
                <th width="30%">Desc</th>
                <th width="10%">Situação</th>
                <th width="5%">R$</th>
                <th width="5%">Anexos</th>
                <th width="5%">Cob.Gerada</th>
            </tr>
        </thead>
        <tbody class="returnDados">

        </tbody>
    </table>


@endsection


