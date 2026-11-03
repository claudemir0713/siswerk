@extends('layouts.model')
@section('content')
    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="60%">
                <h3>
                    <i class="fa fa-shopping-cart"></i> Notas Contabilidade
                </h3>
            </td>
        </tr>
    </table><hr>
    <div class="collapse1" id="collapseExample">
        <div class="card card-body">
            <form method="get" action="{{ route('nfc.gerarNfContabilidade') }}" target="blanck">
                @csrf
                <div class="row">
                    <div class="form-group col-md-2">
                        Data Chegada de:
                        <input class="form-control fonte-12" type="date" name="dtI" value="">
                    </div>
                    <div class="form-group col-md-2">
                        Data Chegada até:
                        <input class="form-control fonte-12" type="date" name="dtF" value="">
                    </div>
                    <div class="form-group col-md-2">
                        Tipo:
                        <select id="Lanc" name="Lanc" class=" fonte-12">
                            <option value="CONTA">Conta</option>
                            <option value="CAIXA">Caixa</option>
                        </select>
                    </div>
                </div>
                <button class="btn btn-primary btn-sm  fonte-12" type="submit" >
                    <span class="fas fa-play"></span> Gerar
                </button>
            </form >
        </div>
    </div>
@endsection


