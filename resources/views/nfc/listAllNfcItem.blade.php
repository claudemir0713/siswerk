@extends('layouts.model')
@section('content')
    <table class="table table-borderless table-advance table-condensed">
        <tr>
            <td width="60%">
                <h3>
                    <i class="fa fa-shopping-cart"></i> Notas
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

    <button class="btn btn-primary btn-sm fonte-12" type="button" data-toggle="collapse" data-target="#collapseExample" aria-expanded="false" aria-controls="collapseExample">
        <span class="fas fa-filter"></span> Filtros
    </button><p>
    <div class="collapse" id="collapseExample">
        <div class="card card-body">
            <form method="get" action="{{ route('nfc.listAllNfcItem') }}">
                @csrf
                <div class="row">
                    <div class="form-group col-md-2">
                        Data Chegada de:
                        <input class="form-control fonte-12" type="date" name="dtI" value="{{ $filtroDtI }}">
                    </div>
                    <div class="form-group col-md-2">
                        Data Chegada até:
                        <input class="form-control fonte-12" type="date" name="dtF" value="{{ $filtroDtF }}">
                    </div>
                    <div class="form-group col-md-4">
                        Fornecedor:
                        <input class="form-control fonte-12" type="text" name="fornecedor" value="{{ $filtroFornecedor }}">
                    </div>
                    <div class="form-group col-md-2">
                        Nota:
                        <input class="form-control fonte-12" type="text" name="Nota" value="{{ $filtroNota }}">
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-4">
                        Produto:
                        <input class="form-control fonte-12" type="text" name="produto" value="{{ $filtroProduto }}">
                    </div>
                    <div class="form-group col-md-4">
                        Empreedimento:
                        <input class="form-control fonte-12" type="text" name="cc" value="{{ $filtroCC }}">
                    </div>
                </div>
                <button class="btn btn-primary btn-sm fonte-12" type="submit" >
                    <span class="fas fa-play"></span> Filtrar
                </button>
            </form >
        </div>
    </div>
    <p>
    <table class="table table-bordered table-condensed table-striped fonte-10">
        <thead>
            <tr>
                <th width="10%">Empreendimento</th>
                <th width="5%">Código</th>
                <th width="10%">Produto</th>
                <th width="5%">Nota</th>
                <th width="20%">Fornecedor</th>
                <th width="10%">Conta</th>
                <th width="5%">Data</th>
                <th width="5%">Qtd</th>
                <th width="5%">Und</th>
                <th width="5%">Unt</th>
                <th width="5%">Total</th>
                <th width="5%">Frete</th>
                <th width="5%">Custo</th>
            </tr>
        </thead>
        <tbody>
            @php
                $qtd_total = 0;
                $vlr_total = 0;
                $vlr_desp  = 0;
                $vlr_custo = 0;

            @endphp
            @foreach ($itens as $item)
                @php
                    $qtd_total += $item->qtd;
                    $vlr_total += $item->total;
                    $vlr_desp  += $item->vl_despesa_rateada;
                    $vlr_custo += $item->vl_custo_operacao;
                @endphp
                <tr>
                    <td align="">{{$item->Ca}}</td>
                    <td align="">{{$item->id_prod}}</td>
                    <td align="">{{$item->descricao}}</td>
                    <td align="">{{$item->nr_nota}}</td>
                    <td align="">{{$item->Razao}}</td>
                    <td align="">{{$item->Conta}}</td>
                    <td align="center">{{date('d/m/Y',strtotime($item->dt_chegada))}}</td>
                    <td align="right">{{number_format($item->qtd,2,',','.')}}</td>
                    <td align="center">{{$item->und}}</td>
                    <td align="right">{{number_format($item->vl_unt,2,',','.')}}</td>
                    <td align="right">{{number_format($item->total,2,',','.')}}</td>
                    <td align="right">{{number_format($item->vl_despesa_rateada,2,',','.')}}</td>
                    <td align="right">{{number_format($item->vl_custo_operacao,2,',','.')}}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr bgcolor="#c3c3c3">
                <td colspan="7">Total</td>
                <td align="right">{{ number_format($qtd_total,2,',','.') }}</td>
                <td></td>
                <td></td>
                <td align="right">{{ number_format($vlr_total,2,',','.') }}</td>
                <td align="right">{{ number_format($vlr_desp,2,',','.') }}</td>
                <td align="right">{{ number_format($vlr_custo,2,',','.') }}</td>
            </tr>
        </tfoot>
    </table>
    <table class="table table-bordered table-condensed table-striped fonte-10">
        <thead>
            <tr>
                <th>Produto</th>
                <th>Qtd</th>
                <th>R$ unt</th>
                <th>R$ Total</th>
                <th width="5%">Frete</th>
                <th width="5%">Custo</th>
            </tr>
        </thead>
        <tbody>
            @php
                $qtd_total = 0;
                $vlr_total = 0;
                $vlr_desp  = 0;
                $vlr_custo = 0;
            @endphp
            @foreach ($agrupados as $item)
                @php
                    $qtd_total += $item->qtd;
                    $vlr_total += $item->vl_total;
                    $vlr_desp += $item->desp;
                    $vlr_custo += $item->custo_operacao;
                @endphp

                <tr>
                    <td>{{$item->descricao}}</td>
                    <td align="right">{{number_format($item->qtd,2,',','.')}}</td>
                    <td align="right">{{number_format($item->vl_total/$item->qtd,2,',','.')}}</td>
                    <td align="right">{{number_format($item->vl_total,2,',','.')}}</td>
                    <td align="right">{{number_format($item->desp,2,',','.')}}</td>
                    <td align="right">{{number_format($item->custo_operacao,2,',','.')}}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr bgcolor="#c3c3c3">
                <td colspan="0">Total</td>
                <td align="right">{{ number_format($qtd_total,2,',','.') }}</td>
                <td></td>
                <td align="right">{{ number_format($vlr_total,2,',','.') }}</td>
                <td align="right">{{ number_format($vlr_desp,2,',','.') }}</td>
                <td align="right">{{ number_format($vlr_custo,2,',','.') }}</td>
            </tr>
        </tfoot>

    </table>

@endsection


