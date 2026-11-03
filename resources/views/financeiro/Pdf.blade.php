<style>
    table,td,th {
        padding: 5px;
        border: 0px solid #ddd;
        border-collapse: collapse;
        font-family: Georgia, 'Times New Roman', Times, serif;
        font-size: 10px;
    }
    th {
        align:center;
        background: #f3f3f3;
    }
    .fonte15{
        font-size: 15px;
    }

    .semLinha{
		box-shadow:none;
		border:none;
        outline:none;
        resize:none;
        overflow:none;
    }

</style>
@php($count=0)
<div class="container">
    <table width='100%'>
        <tr>
            <td class="fonte15">{{ config('app.name') }}</td>
            <td class="fonte15">{{$resultado[0]->Ca}}</td>
        </tr>
        <tr>
            <td colspan="2"><hr></td>
        </tr>
        <tr>
            <td colspan="">
                Relatório de recebimentos de {{date('d/m/Y',strtotime($dataI))}} até {{date('d/m/Y',strtotime($dataF))}}
            </td>
            <td>Valor do Cub em {!! $mes.'/'.$ano.'&nbsp;<b><i>R$'. number_format($cub->valor_cub,3,',','.').'</i></b>' !!}</td>
        </tr>
    </table>
    <hr>
    <table width='100%'>
        {{$forne = ''}};
        <tr>
            <td align="center">Dpl</td>
            <td align="center">Data Vcto</td>
            <td align="center">R$ Parcela</td>
            <td align="center">Data pgto</td>
            <td align="center">R$ Pago</td>
            <td align="center">Tot Cub pgto</td>
            <td align="center">Obs</td>
        </tr>

        @foreach ($resultado as $item )
            @if($forne != $item->Cod)
                {{$forne = $item->Cod}}

                <tr>
                    <td colspan="7"><hr><b>{{$item->Cod}} {{$item->Razao}}</b></td>
                </tr>
            @endif
            <tr>
                <td>{{$item->Dpl}}</td>
                <td>{{date('d/m/Y',strtotime($item->DataVenc))}}</td>
                <td align="right">{{number_format($item->Valor,2,',','.')}}</td>
                <td>{{date('d/m/Y',strtotime($item->DataPagto))}}</td>
                <td align="right">{{number_format($item->ValorPagto,2,',','.')}}</td>
                <td align="right">{{number_format($item->VlrCub,4,',','.')}}</td>
                <td>{{$item->Obs}}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="7"><hr></td>
        </tr>
        <tr>
            <td colspan="2">Total</td>
            <td align="right">{{number_format(array_sum(array_column($resultado,'Valor')),2,',','.')}}</td>
            <td></td>
            <td align="right">{{number_format(array_sum(array_column($resultado,'ValorPagto')),2,',','.')}}</td>
            <td align="right">{{number_format(array_sum(array_column($resultado,'VlrCub')),4,',','.')}}</td>
        </tr>
    </table>
</div>
