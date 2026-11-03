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
    <h3 class=""><i class="fas fa-hotel"></i> Empreendimento</h3>
    <form action="" id="cadastro-ca" nome="cadastro-ca" method="post">
        @csrf
        @method('patch')
        <div class="row">
            <div class="form-group col-md-2">
                Código:
                <input class="form-control" type="text" name="Cod" id="Cod" value="{{$ca->Cod}}" autofocus>
            </div>
            <div class="form-group col-md-6">
                Nome:
                <input class="form-control" type="text" name="Ca" id="Ca" value="{{$ca->Ca}}" >
                <input type="hidden" name="tipo_ca" id="tipo_ca" value="D">
                <input type="hidden" name="route" id="route" value="/ca/edit/{{$ca->N}}">
                <input type="hidden" name="type" id="type" value="PATCH">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-2">
                Cep:
                <input class="form-control" type="text" name="Cep" id="Cep"  value="{{$ca->cep}}" >
            </div>
            <div class="form-group col-md-3">
                Endereço:
                <input class="form-control" type="text" name="Ender" id="Ender"  value="{{$ca->endereco}}" >
            </div>
            <div class="form-group col-md-3">
                Bairro:
                <input class="form-control" type="text" name="Bairro" id="Bairro"  value="{{$ca->bairro}}" >
            </div>
            <div class="form-group col-md-3">
                Cidade:
                <input class="form-control" type="text" name="Mun" id="Mun"  value="{{$ca->cidade}}" >
            </div>
            <div class="form-group col-md-1">
                Uf:
                <input class="form-control" type="text" name="Uf" id="Uf"  value="{{$ca->uf}}" >
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-3">
                <button type="submit" name="salvar" value="{{$ca->N}}" id="salvar" class="btn btn-success btn-block salvar">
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
                $(location).attr('href',url+'/ca');
            })


        })

    </script>

@endsection
