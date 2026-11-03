@extends('layouts.model')
@section('content')
    <div class="row">
        <div class="form-group col-md-5">
            <button class="btn btn-success" id="btn_grava_financeiro_reserva">Gera Financeiro</button>
        </div>
    </div>

    <div class="row">
        <table class="table table-bordered table-condensed fonte-12">
            <thead>
                <tr>
                    <th width="5%">#</th>
                    <th width="5%">Id</th>
                    <th width="10%">Empreendimento</th>
                    <th width="5%">Apto</th>
                    <th width="30%">Cliente</th>
                    <th width="10%">R$ Venda</th>
                    <th width="10%">R$ Comissão</th>
                    <th width="10%">R$ Permuta</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($aptos as $item)
                    <tr>
                        <td align="center">
                            <input type="checkbox" id="reserva_item" name="reserva_item[]" class="reserva_item"
                                reserva_id="{{$item->Id}}"
                                vl_negociado="{{$item->vl_negociado}}"
                                Vlr_comissao="{{$item->Vlr_comissao}}"
                                vlrPermuta="{{$item->vlrPermuta}}"
                                cod_cli="{{$item->cod_cli}}"
                                centro_custo="{{$item->centro_custo}}"
                            >
                        </td>
                        <td align="center">{{$item->Id}}</td>
                        <td>{{$item->Ca}}</td>
                        <td>{{$item->no_apto}}</td>
                        <td>{{$item->Razao}}</td>
                        <td align="right">{{number_format($item->vl_negociado,2,',','.')}}</td>
                        <td align="right">{{number_format($item->Vlr_comissao,2,',','.')}}</td>
                        <td align="right">{{number_format($item->vlrPermuta,2,',','.')}}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr bgcolor="#c3c3c3" class="b i">
                    <td colspan="5">Total</td>
                    <td align="right"><span class="totalVenda">0,00</span></td>
                    <td align="right"><span class="totalComissao">0,00</span></td>
                    <td align="right"><span class="totalPermuta">0,00</span></td>
                </tr>
            </tfoot>
        </table>
    </div>
@endsection


