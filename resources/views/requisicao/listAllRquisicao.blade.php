@extends('layouts.model')
@section('content')
    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="80%">
                <h3>
                    <i class="fa fa-cogs"></i> Requisição
                </h3>
            </td>
            <td width="50%" align="center">
                <h3>
                    <a class="cor-digiliza" href="{{route('requisicao.formAddRequisicao')}}">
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

    <button class="btn btn-primary" type="button" data-toggle="collapse" data-target="#collapseExample" aria-expanded="false" aria-controls="collapseExample">
        <span class="fas fa-filter"></span> Filtros
    </button><p>
    <div class="collapse" id="collapseExample">
        <div class="card card-body">
            <form method="get" action="{{ route('requisicao.listAll') }}">
                @csrf
                <div class="row">
                    <div class="form-group col-md-6">
                        Empreendimento:
                        <input class="form-control" type="text" name="ca" value="">
                    </div>
                </div>
                <button class="btn btn-primary" type="submit" >
                    <span class="fas fa-play"></span> Filtrar
                </button>
            </form >
        </div>
    </div>
    <p>
    <table class="table table-bordered table-condensed table-striped fonte-10">
        <thead>
            <tr>
                <th width="5%">#</th>
                <th width="20%">Material</th>
                <th width="20%">Despesa</th>
                <th width="20%">Origem</th>
                <th width="20%">Destino</th>
                <th width="5%">Qtd</th>
                <th width="5%">Valor</th>
                <th width="5%">Ação</th>
            </tr>
        </thead>
        <tbody>
            {{-- {{ dd($requisicoes) }} --}}
            @foreach ($requisicoes as $requisicao)
                <tr>
                    <td align="center"> {{ $requisicao->Id}} </td>
                    <td> {{ $requisicao->produto }} </td>
                    <td> {{ $requisicao->Conta }} </td>
                    <td> {{ $requisicao->origem }} </td>
                    <td> {{ $requisicao->destino }} </td>
                    <td align="right"> {{ number_format($requisicao->Qtd_baixada,2,',','.') }} </td>
                    <td align="right"> {{ number_format($requisicao->Valor,2,',','.') }} </td>

                    <td>
                        <div class="btn-group-vertical">
                            <div class="btn-group">
                            <button type="button"  class="btn btn-outline-info dropdown-toggle" data-toggle="dropdown">
                                <i class="fas fa-cogs"></i>
                                <span>Ação</span>
                            </button>
                            <div class="dropdown-menu">
                                <a class="dropdown-item" href="{{route('requisicao.formEditRequisicao', $requisicao->Id)}}">
                                    <i class="far fa-edit"></i>&nbsp;&nbsp;&nbsp;
                                    <span>Editar</span>
                                </a>
                                <a class="dropdown-item" href="#">
                                    <form action=" {{ route('requisicao.destroy',['requisicao'=> $requisicao->Id ]) }} " method="POST">
                                        @csrf
                                        @method('delete')
                                        <input type="hidden" name='ca' value=" {{ $requisicao->Id }} ">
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

    {{$requisicoes->links()}}
@endsection


