@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    <script src="{{ (asset('js/projeto/projeto.js?v='.$version_js)) }}"></script>

    <h3 class=""><i class="fa fa-upload"></i> Anexos -> {{$anexos[0]->Ca}} - > Apto: {{$anexos[0]->no_apto}} - > Serviço: {{$anexos[0]->servico}}</h4>
    <hr>
    <form action="{{ route('upload') }}" method="post" enctype="multipart/form-data">
        @csrf
        <div class="row">
            <div class="form-group col-md-4">
                Nome do Arquivo
                <input type="text" name="nomeArquivo" id="nomeArquivo" class="form-control">
                <input type="hidden" name="nomeAnexo" id="nomeAnexo" value="{{$nomeAnexo}}">
                <input type="hidden" name="idAlteracao" id="idAlteracao" value="{{$anexos[0]->idAlteracao}}">
                <input type="hidden" name="codCa" id="codCa" value="{{$anexos[0]->centro_custo}}">
            </div>
            <div class="form-group col-md-4">
                Arquivo:<br>
                <div class="input-group mb-3">
                    <div class="">
                        <input type="file" class="custom-file-input" name="arquivo" id="arquivo" aria-describedby="">
                        <label class="custom-file-label" for="validatedCustomFile">Selecione....</label>
                    </div>
                </div>
            </div>

            <div class="form-group col-md-4">
                <br>
                <button type="submit" class="btn btn-primary">Enviar arquivo</button>
            </div>
        </div>
    </form><hr>
        <div class="row">
            <table class="table table-condensed table-bordered">
                <thead>
                    <tr>
                        <th width='45%'>Descrição</th>
                        <th width='45%'>Anexo</th>
                        <th width='5%'>Remover</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $url = str_replace('public','',url(''));
                    @endphp
                    @foreach ($anexos as $anexo )
                        <tr>
                            <td>{{$anexo->descricao}}</td>
                            <td>
                                {{-- <a href="{{ url('/storage/app/public/arquivos/'.$anexo->anexo)  }}" target="_blank"> --}}
                                <a href="{{ $url.'/storage/app/public/arquivos/'.$anexo->anexo  }}" target="_blank">
                                    {{$anexo->anexo}}
                                </a>
                            </td>
                            <td>
                                <a class="dropdown-item" href="#">
                                    <form action=" {{ route('projetos.destroyAnexo',['idAnexo'=> $anexo->idAnexo]) }} " method="POST">
                                        @csrf
                                        @method('delete')
                                        <input type="hidden" name='idAnexo' value=" {{ $anexo->idAnexo }} ">
                                        <input type="hidden" name='idAlteracao' value=" {{ $anexo->idAlteracao }} ">
                                        <input type="hidden" name='codCa' value=" {{ $anexo->centro_custo }} ">
                                        <input type="hidden" name='nomeAnexo' value="{{('app/public/arquivos/'.$anexo->anexo)}}">
                                        <i class="far fa-trash-alt"></i>
                                        <input type="submit" class="btn btn-default delete"  value="Eliminar">
                                    </form>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </thead>
            </table>
        </div>
@endsection
