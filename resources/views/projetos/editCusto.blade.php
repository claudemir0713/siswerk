@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    <script src="{{ (asset('js/projeto/projeto.js?v='.$version_js)) }}"></script>


<h3 class=""><i class="fas fa-pencil-ruler"></i> Custo {{$custos[0]->Ca}} - > Apto: {{$custos[0]->no_apto}} - > Serviço: {{$custos[0]->servico}}</h4>
    <form action="" id="cadastro-custo" nome="cadastro-custo" method="post">
        @csrf
        @method('patch')
        <div class="row">
            <div class="form-group col-md-4">
                Produto:
                <input type="hidden" name="route" id="route" value="/projetos/alteraCusto/{{$idCusto}}">
                <input type="hidden" name="type" id="type" value="PATCH">
                <input type="hidden" name="idProjetos" id="idProjetos" value="{{$idProjetos}}">
                <input type="hidden" name="idAlteracao" id="idAlteracao" value="{{$idAlteracao}}">
                <input type="hidden" name="idCusto" id="idCusto" value="{{$idCusto}}">
                <input type="hidden" name="data" id="data" value="{{$custo->data}}">

                <input type="hidden" name="cliente" id="filtroCliente" value="{{$dataForm['cliente']}}">
                <input type="hidden" name="centroCusto" id="filtroCentroCusto" value="{{$dataForm['centroCusto']}}">
                <input type="hidden" name="nr" id="filtroNr" value="{{$dataForm['nr']}}">
                <input type="hidden" name="Status" id="filtroStatus" value="{{$dataForm['Status']}}">
                <select class="form-control Produto" id="produto" name="produto">
                    <option value="">Selecione</option>
                    @foreach ($produtoArr as $produto)
                        {{  $custo->cod_prod == (trim($produto['id'])) ? $selected='selected' : $selected=''  }}
                        <option value="{{ trim($produto['id']) }} "  {{$selected}}>{{ $produto['produto'] }} </option>
                    @endforeach

                </select>
            </div>
            <div class="form-group col-md-2">
                Qtd:
                <input class="form-control calculaTotal" type="text" step="any" name="qtd" id="qtd" value="{{number_format($custo->qtd,4,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                Und:
                <input class="form-control" type="text" name="und" id="und" value="{{$custo->und}}">
            </div>
            <div class="form-group col-md-2">
                R$ Unt:
                <input class="form-control ultimoVlr calculaTotal" type="text"  name="vl_unt" id="vl_unt" value="{{number_format($custo->custo/$custo->qtd,4,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                R$ Total:
                <input class="form-control calculaUnt" type="text" step="any" name="total" id="total" value="{{number_format($custo->custo,4,',','.')}}">
            </div>
        </div>
        <div class="row">
            <div class="col-10" align="right">
                    <h3>Total em cubs</h3>
            </div>
            <div class="col-2">
                <input class="form-control" type="text" step="any" name="custos_cub" id="custos_cub" value="{{number_format($custo->custos_cub,4,',','.')}}">
            </div>
        </div>
        <div class="row">
            <div class="col-10" align="right">
                    <h3>Valor do cub</h3>
            </div>
            <div class="col-2">
                <input class="form-control" type="text" step="any" name="cub" disabled id="cub" value="{{number_format($cubArr[0]['valor_cub'],4,',','.')}}">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-3">
                <button type="submit" name="sair"  class="btn btn-success btn-block salvar">
                    <span class="fas fa-save"></span> Salvar
                </button>
            </div>
                <div class="form-group col-md-3">
                    <button type="button" name="sair" id="sair" value="" class="btn btn-danger btn-block">
                        <span class="fa fa-door-open"></span> Sair
                    </button>
                </div>
            </div>
        </div>
    </form>

    <script>
        $(document).ready(function(){
            $('button#sair').click(function(){
                var cliente = $('#filtroCliente').val();
                var centroCusto = $('#filtroCentroCusto').val();
                var nr=$('#filtroNr').val();
                var Status=$('#filtroStatus').val();

                var idAlteracao = $('#idAlteracao').val();
                var idProjetos = $('#idProjetos').val();

                $(location).attr('href',url+'/projetos/custo/'+idAlteracao+'/'+idProjetos+'?cliente='+cliente+'&centroCusto='+centroCusto+'&nr='+nr+'&Status='+Status);
            })


        })
    </script>

@endsection
