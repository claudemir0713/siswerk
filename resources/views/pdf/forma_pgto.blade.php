
@php
    use App\Helpers\Helper;
@endphp
<style>
    table.borda {
        border-collapse: collapse;
        background: #FFF;
        width: 100%;
    }

    table.borda td {
        border-bottom: 1px solid black;
        /* border-left: 1px solid black; */
        padding: 0.20em;
    }

    table.borda th {
        border: 1px solid black;
        background: #F0FFF0;
        padding: 0.20em;
    }
    table tr td:first-child,
    table tr th:first-child {
        border-left: 0;
    }

    /* ******************bordaSimples**************************** */
    table.bordaSimples {
            border-collapse: collapse;
            background: #FFF;
            width: 100%;
        }
        table.bordaSimples td {
            border: 1px solid black;
            padding: 0.20em;
        }

    /* ******************bordaSimples**************************** */
    table.semBordas {
            border-collapse: collapse;
            background: #FFF;
            width: 100%;
        }
        table.semBordas td {
            border: 0px solid black;
            padding: 0.20em;
        }

    /* ******************fonte**************************** */
        .fontArial{
            font-family: Arial, Helvetica, sans-serif;
        }
        .font7{
            font-size: 7px;
        }
        .font10{
            font-size: 10px;
        }
        .font12{
            font-size: 12px;
        }
</style>

<table class="bordaSimples font10" width="100%" border="0" cellspacing="0" cellpadding="2">
    <thead>
        <tr>
            <th colspan="5" align="center">Forma de Pagamento</th>
        </tr>
        <tr>
            <th width="35%">Tipo de Parcela</th>
            <th width="5%">Qthe.</th>
            <th width="20%">Valor Parcela</th>
            <th width="20%">Valor em CUB/SC</th>
            <th width="30%">Vencimento</th>
        </tr>
    </thead>
    <tbody>
        @foreach($linhasPgto as $l)
            <tr>
                <td>{{ $l['tipo'] }}</td>
                <td align="center">{{ $l['qtde'] }}</td>
                <td align="right">R$ {{ number_format($l['valor_parcela'], 2, ',', '.') }}</td>
                <td align="right">{{ number_format($l['valor_cub'], 4, ',', '.') }}</td>
                <td align="center">{{  Helper::formataData($l['vencimento']) }}</td>
            </tr>
        @endforeach

        <tr>
            <td><b>TOTAL</b></td>
            <td></td>
            <td align="right"><b>R$ {{ number_format($totalPgto, 2, ',', '.') }}</b></td>
            <td align="right"><b>{{ number_format($totalCub, 2, ',', '.') }}</b></td>
            <td></td>
        </tr>
    </tbody>
</table>

