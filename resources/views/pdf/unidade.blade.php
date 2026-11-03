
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


    .titulo-unidade{
        font-weight: bold;
        margin: 10px 0 4px 0;
        text-transform: uppercase;
    }
    .linha-separadora{
        border: 0;
        border-top: 1px solid #999;
        margin: 10px 0;
    }

</style>
        @foreach($unidade as $l)
            <div class="titulo-unidade font10">
                Unidade: {{ $l['no_apto'] }}
            </div>
            <table class="bordaSimples font10" width="100%" border="0" cellspacing="0" cellpadding="2">
                <tr>
                    <td width="20%">Espécie</td>
                    <td width="80%">Apartamento</td>
                </tr>
                <tr>
                    <td>Número</td>
                    <td align="">{{ $l['no_apto'] }}</td>
                </tr>
                    @if($l['m2_total']>0)
                        <tr>
                            <td>Área total da unidade</td>
                            <td align="">{{ number_format($l['m2_total'], 2, ',', '.') }} m² cada unidade</td>
                        </tr>
                    @endif
                <tr>
                    <td>Área privativa</td>
                    <td align="">{{ number_format($l['m2'], 2, ',', '.') }} m² cada unidade</td>
                </tr>
                <tr>
                    <td>Descritivo</td>
                    <td align="">{{$l['Desc_apto']}}</td>
                </tr>
            </table>
        @endforeach

