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
    <h3 class=""><i class="fas fa-pencil-ruler"></i> Alteração {{$alteracao->no_apto}} - {{$alteracao->Ca}}</h3>
    <form action="" id="cadastro-alteracao" nome="cadastro-alteracao" method="post" enctype="multipart/form-data">
        @csrf
        @method('patch')
        <div class="row">
            <div class="form-group col-md-2">
                Serviço:
                {{-- {{dd($alteracao->servico,$servicosArr[13]['servico'])}} --}}
                <select id="servico" name="servico" class="form-control">
                    <option value="">Selecione</option>
                    @foreach ($servicosArr as $servico)
                        <option value="{{ trim($servico['servico']) }}">{{ $servico['servico'] }} </option>
                    @endforeach
                </select>
                <input type="hidden" name="route" id="route" value="/projetos/storeAlteracao">
                <input type="hidden" name="type" id="type" value="POST">
                <input type="hidden" id="idProjeto" id="type" value="{{$idProjetos}}">
                <input type="hidden" id="idAlteracao" id="type" value="{{$alteracao->Id}}">
                <input type="hidden" id="usuario"  value="{{ Auth::user()->usuario }}">

                <input type="hidden" id="filtroCliente"  value="{{$dataForm['cliente']}}">
                <input type="hidden" id="filtroCentroCusto"  value="{{$dataForm['centroCusto']}}">
                <input type="hidden" id="filtroNr"  value="{{$dataForm['nr']}}">


            </div>
            <div class="form-group col-md-2">
                Tipo:
                <select id="Tipo" name="Tipo" class="form-control">
                    <option value="Alteracao">Alteracao</option>
                    <option value="Manutencao">Manutencao</option>
                    <option value="Bonificacao">Bonificacao</option>
                    <option value="Crédito">Crédito</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Status:
                <select id="status" name="status" class="form-control">
                    <option value="Orçamento">Orçamento</option>
                    <option value="Em Aprovação">Em Aprovação</option>
                    <option value="Agendamento">Agendamento</option>
                    <option value="Execução">Execução</option>
                    <option value="Concluído">Concluído</option>
                    <option value="Cancelado">Cancelado</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Solicitante:
                <select id="solicitante" name="solicitante" class="form-control">
                    <option value="Cliente">Cliente</option>
                    <option value="Empresa">Empresa</option>
                    <option value="Erro">Erro</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Data:
                <input type="date" name="data" id="data" class="form-control" >
            </div>
            <div class="form-group col-md-2">
                Validade (dias):
                <input type="number" name="validadeProposta" id="validadeProposta" class="form-control" >
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-12">
                Descrição:
                <input type="text" name="descricao" id="descricao" class="form-control" >
            </div>

        </div>
        <div class="row">
            <div class="form-group col-md-12">
                <textarea name="obs" id="obs" class="form-control" rows="5"></textarea>
            </div>
        </div>
        <hr>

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
            var idProjeto = $('#idProjeto').val();
            $('button#sair').click(function(){
                var cliente = $('#filtroCliente').val();
                var centroCusto = $('#filtroCentroCusto').val();
                var nr=$('#filtroNr').val();

                $(location).attr('href',url+'/projetos/alteracaoApto/'+idProjeto+'?cliente='+cliente+'&centroCusto='+centroCusto+'&nr='+nr);
            })

            data();

        })

        function data() {
            var data = new Date(),
                dia = ("00" +(data.getDate())).slice(-2),
                mes = ("00" +(data.getMonth() + 1)).slice(-2),
                ano = data.getFullYear();
                $('#data').val([ano, mes, dia].join('-'));
        }
    </script>
@endsection
