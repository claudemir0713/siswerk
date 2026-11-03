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
                    <i class="fa fa-edit"></i> Diário
                </h3>
            </td>
            <td width="50%" align="center">
                <h3>
                    <a class="cor-digiliza" href="{{route('projetos.formAddProjetos')}}>
                        <i class="fas fa-plus-circle"></i>&nbsp;&nbsp;&nbsp;
                        <span>Novo</span>
                    </a>
                </h3>
            </td>
        </tr>
    </table><hr>
    <div class="row">
        <div class="form-group col-md-4">
            Empreendimento:
            <select id="cc" name="cc">
                <option value="">Selecione</option>
                @foreach ($cc as $item )
                    <option value="{{$item->Cod}}">{{$item->Ca}}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group col-md-2">
            Apto:
            <input class="form-control" type="text" id="apto" name="apto">
        </div>
    </div>
    <table class="table table-bordered table-condensed">
        <thead>
            <tr>
                <th width="5%">Data</th>
                <th width="20%">Diário</th>
                <th width="20%">Anexo</th>
            </tr>
        </thead>
        <tbody class="returnDados">

        </tbody>
    </table>


@endsection


