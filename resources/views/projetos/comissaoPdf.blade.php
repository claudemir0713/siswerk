<style>
    body{
        font-family: Verdana, Geneva, Tahoma, sans-serif;
        font-size: 10px;
    }
    table,td,th {
        padding: 5px;
        border: 1px solid #ddd;
        border-collapse: collapse;
    }
    th {
        align:center;
        background: #f3f3f3;
    }

    .semLinha{
		box-shadow:none;
		border:none;
        outline:none;
        resize:none;
        overflow:none;
    }
    .centralizado {
        display: table-cell;
        text-align: center;
        vertical-align: middle;
    }
    .fonte-vermelha{
        color: red!important ;
    }
</style>
@php
    $comissaoTotal = $Venda->base_comissao * $Venda->PERC_COMISSAO;
    $somaValorPago = 0;
    $perc_acumulado = 0;
    $comissaoPaga = 0;
    $comissao = 0;
    $mostra = 'S';
    $data = '';
@endphp
<div class="container">
    <table class="table" width='100%'>
        <tr>
            <td class="centralizado">
                <img src=" {{url('/img/logo_preto.png')}} " height="40"><br>
            </td>
        </tr>
    </table>
    <table class="table" width='100%'>
        <tr bgcolor="#c3c3c3">
            <td colspan="3" align="center" width="45%"><h1>{{$Venda->Ca}}</h1></td>
            <td colspan="0" bgcolor="#c3c3c3" align="center"><b>Regra</b></td>
        </tr>
        <tr >
            <td colspan="0" >Data</td>
            <td colspan="2" >{{date('d/m/Y',strtotime($Venda->dt_reserva))}}</td>
            <td colspan="0" bgcolor="#e3e3e3" align="center"><b><i>A comissão será paga quando:</i></b></td>
        </tr>
        <tr >
            <td colspan="0" >Apto/Cliente</td>
            <td colspan="2" >{{$Venda->no_apto}} - {{$Venda->Razao}}</td>
            <td rowspan="8"  width="30%" align="justify" bgcolor="#ffffff" valign="top">
                <ul>
                    <li>
                        <i><b>
                            1º Quando o valor da entrada for maior ou igual a 20% do valor do bem menos as permutas, a comissão será paga integralmente sobre o valor do bem menos a permuta
                        </i></b>
                    </li><br>
                    <li>
                        <i><b>
                            2º Quando o valor de entrada for menor que 20% sobre o valor do bem menos a permuta,  a comissão será calculada sobre o valor recebido e o saldo quando a soma das parcelas atingir os 20%
                        </i></b>
                    </li>
                <ul>
            </td>
        <tr >
            <td colspan="0" >Corretor/Imobil.</td>
            <td colspan="2" >{{$Venda->indicador}}</td>
        </tr>
        <tr>
            <td colspan="2" >Valor do Bem</td>
            <td colspan="0" align="right">{{number_format($Venda->vl_negociado,2,',','.')}}</td>
        </tr>
        <tr>
            <td colspan="2" >Valor da Permuta</td>
            <td colspan="0" align="right">{{number_format($Venda->vlrPermuta,2,',','.')}}</td>
        </tr>
        <tr>
            <td colspan="2" >Valor do Bem - Permuta <b><i>( base comissão )</i></b></td>
            <td colspan="0" align="right">{{number_format($Venda->base_comissao,2,',','.')}}</td>
            </td>
        </tr>
        <tr>
            <td colspan="2" >% comissão</td>
            <td colspan="0" align="right">{{number_format($Venda->PERC_COMISSAO*100,2,',','.')}}%</td>
        </tr>
        <tr>
            <td colspan="2" >Comissão</td>
            <td colspan="0" align="right">{{number_format($comissaoTotal,2,',','.')}}</td>
        </tr>
        <tr>
            <td colspan="2" >Comissão Total?</td>
            <td colspan="0" ></td>
        </tr>
    </table><br>
    <table class="table" width='100%'>
        <thead>
            <tr>
                <th width="20%">Data Rec</th>
                <th width="20%">R$ Recebido</th>
                <th width="20%">% Recebido</th>
                <th width="15%">% Acumulado</th>
                <th width="15%">R$ Comissão</th>
                <th width="20%">Previsão Pgto</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($recebimento as $key=>$item)
                @php
                    $somaValorPago +=$item->ValorPagto;
                    $perc_acumulado = ($somaValorPago/$Venda->base_comissao)*100;
                @endphp
                @if($key==0 && $perc_acumulado >= 20)
                    {{$comissao =  $comissaoTotal}};
                    {{$comissaoPaga += $comissao}};
                    {{$mostra = 'S'}};
                    {{$data = date('d/m/Y',strtotime("+1 month",strtotime($item->ano.'-'.$item->mes.'-10')))}}
                @elseif($key==0 && $perc_acumulado < 20)
                    {{$comissao =  $item->ValorPagto*$Venda->PERC_COMISSAO}};
                    {{$comissaoPaga += $comissao}};
                    {{$mostra = 'S'}}
                    {{$data = date('d/m/Y',strtotime("+1 month",strtotime($item->ano.'-'.$item->mes.'-10')))}}
                @elseif($key>0 && $perc_acumulado < 20)
                    {{$comissao =  0}};
                    {{$mostra = 'S'}}
                    {{$data = ''}}
                @elseif($key>=0 && $perc_acumulado > 20 && ($comissaoPaga < $comissaoTotal))
                    {{$comissao =  $comissaoTotal - $comissaoPaga }};
                    {{$comissaoPaga = $comissaoTotal}};
                    {{$mostra = 'S'}}
                    {{$data = date('d/m/Y',strtotime("+1 month",strtotime($item->ano.'-'.$item->mes.'-10')))}}
                @else
                    {{$mostra = 'N'}}
                @endif
                @if ($mostra == 'S')
                    <tr>
                        <td align="center">{{str_pad($item->mes,2,'0',STR_PAD_LEFT)}}/{{$item->ano}}</td>
                        <td align="right">{{number_format($item->ValorPagto,2,',','.') }}</td>
                        <td align="right">{{number_format((($item->ValorPagto / $Venda->base_comissao)*100),2,',','.') }}</td>
                        <td align="right">{{number_format($perc_acumulado,2,',','.')}}</td>
                        <td align="right">{{number_format($comissao,2,',','.')}}</td>
                        <td align="center">{{$data}}</td>
                    </tr>
                @endif
            @endforeach
            <tr bgcolor="#f3f3f3">
                <td colspan="4">Total</td>
                <td align="right">{{number_format($comissaoPaga,2,',','.')}}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

</div>
