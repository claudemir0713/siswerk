@extends('layouts.model')
@section('content')
    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="60%">
                <h3>
                    <i class="fa fa-shopping-cart"></i> Devoluções Notas
                </h3>
            </td>
        </tr>
    </table><hr>
    <div class="card">
        <div class="card card-header">Dados da nota de compra</div>
        <div class="card card-body">
            <div class="row">
                <div class="form-group col-md-4">
                    Fornecedor:
                    <input class="form-control" type="text" name="forne" id="forne" value="">
                </div>
                <div class="form-group col-md-2">
                    Nota:
                    <input class="form-control" type="text" name="Nota" id="Nota" value="">
                </div>
                <div class="form-group col-md-2">
                    <br>
                    <button class="btn btn-outline-info btn-sm localizaNfDevolucao" type="button" >
                        <span class="fas fa-search"></span> Localizar
                    </button>
                </div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card card-header">Dados da nota de devolução</div>
        <div class="card card-body">
            <div class="row">
                <div class="form-group col-md-2">
                    Nr. da nota :
                    <input class="form-control" type="text" name="Nota_devolucao" id="Nota_devolucao" value="">
                </div>
                <div class="form-group col-md-2">
                    Data da nota:
                    <input class="form-control" type="date" name="Data_devolucao" id="Data_devolucao" value="{{date('Y-m-d')}}">
                </div>
                <div class="form-group col-md-2">
                    <br>
                    <button class="btn btn-outline-warning btn-sm devolverNfDevolucao" type="button" >
                        <span class="fas fa-search"></span> Devolver
                    </button>
                </div>
            </div>
        </div>
    </div>    <p>
    <table class="table table-bordered table-condensed table-striped fonte-10" id="tbNfDevolucao">
        <thead>
            <tr>
                <th width="20%">Produto</th>
                <th width="10%">Qtd</th>
                <th width="10%">R$ Unt</th>
                <th width="10%">Qtd Dev.</th>
                <th width="10%">R$ Dev.</th>
            </tr>
        </thead>
        <tbody></tbody>
    </table>
@endsection


