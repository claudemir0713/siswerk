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
                        {{trim($alteracao->servico) == (trim($servico['servico'])) ? $selected='selected' : $selected=''}}
                        <option value="{{ trim($servico['servico']) }}" {{$selected}}>{{ $servico['servico'] }} </option>
                    @endforeach
                </select>
                <input type="hidden" name="route" id="route" value="/projetos/editAlteracao1/{{$alteracao->Id}}">
                <input type="hidden" name="type" id="type" value="PATCH">
                <input type="hidden" id="idProjeto"  value="{{$idProjetos}}">
                <input type="hidden" id="idAlteracao" value="{{$alteracao->Id}}">
                <input type="hidden" id="usuario"  value="{{ Auth::user()->usuario }}">

                <input type="hidden" id="filtroCliente"  value="{{$dataForm['cliente']}}">
                <input type="hidden" id="filtroCentroCusto"  value="{{$dataForm['centroCusto']}}">
                <input type="hidden" id="filtroNr"  value="{{$dataForm['nr']}}">
                <input type="hidden" id="filtroStatus"  value="{{$dataForm['Status']}}">

            </div>
            <div class="form-group col-md-2">
                Tipo:
                <select id="Tipo" name="Tipo" class="form-control">
                    <option value="">Selecione</option>
                    <option value="Alteracao" {{ trim($alteracao->Tipo) == 'Alteracao' ? 'selected' : ''}}>Alteracao</option>
                    <option value="Manutencao" {{ trim($alteracao->Tipo) == 'Manutencao' ? 'selected' : ''}}>Manutencao</option>
                    <option value="Bonificacao" {{ trim($alteracao->Tipo) == 'Bonificacao' ? 'selected' : ''}}>Bonificacao</option>
                    <option value="Crédito" {{ trim($alteracao->Tipo) == 'Crédito' ? 'selected' : ''}}>Crédito</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Status:
                <select id="status" name="status" class="form-control">
                    <option value="">Selecione</option>
                    <option value="Orçamento" {{ trim($alteracao->status) == 'Orçamento' ? 'selected' : ''}}>Orçamento</option>
                    <option value="Em Aprovação" {{ trim($alteracao->status) == 'Em Aprovação' ? 'selected' : ''}}>Em Aprovação</option>
                    <option value="Agendamento" {{ trim($alteracao->status) == 'Agendamento' ? 'selected' : ''}}>Agendamento</option>
                    <option value="Execuçao" {{ trim($alteracao->status) == 'Execuçao' ? 'selected' : ''}}>Execuçao</option>
                    <option value="Concluído" {{ trim($alteracao->status) == 'Concluído' ? 'selected' : ''}}>Concluído</option>
                    <option value="Cancelado" {{ trim($alteracao->status) == 'Cancelado' ? 'selected' : ''}}>Cancelado</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Solicitante:
                <select id="solicitante" name="solicitante" class="form-control">
                    <option value="">Selecione</option>
                    <option value="Empresa" {{ trim($alteracao->solicitante) == 'Empresa' ? 'selected' : ''}}>Empresa</option>
                    <option value="Cliente" {{ trim($alteracao->solicitante) == 'Cliente' ? 'selected' : ''}}>Cliente</option>
                    <option value="Erro" {{ trim($alteracao->solicitante) == 'Erro' ? 'selected' : ''}}>Erro</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                Data:
                <input type="date" name="data" id="data" class="form-control" value="{{$alteracao->data}}">
            </div>
            <div class="form-group col-md-2">
                Validade (dias):
                <input type="number" name="validadeProposta" id="validadeProposta" class="form-control" value="{{$alteracao->validadeProposta}}">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-12">
                Descrição:
                <input type="text" name="descricao" id="descricao" class="form-control" value="{{$alteracao->descricao}}">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-12">
                <textarea name="obs" id="obs" class="form-control" rows="5">{{($alteracao->obs)}}</textarea>
            </div>
        </div>
        <hr>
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
                var Status=$('#filtroStatus').val();

                if(Status){
                    $(location).attr('href',url+'/projetos/alteracao?cliente='+cliente+'&centroCusto='+centroCusto+'&nr='+nr+'&Status='+Status);
                }else{
                    $(location).attr('href',url+'/projetos/alteracaoApto/'+idProjeto+'?cliente='+cliente+'&centroCusto='+centroCusto+'&nr='+nr);
                }
            })


        })
    </script>
@endsection
