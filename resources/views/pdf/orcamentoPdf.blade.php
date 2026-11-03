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


/* ******************etiqueta**************************** */
    table.etiqueta {
        border-collapse: collapse;
        background: #FFF;
        width: 100%;

    }
    table.etiqueta td, table th {
        border: 1px solid black;
    }
    table.etiqueta tr:first-child th {
        border-top: 0;
    }
    table.etiqueta tr:last-child td {
        border-bottom: 0;
        padding: 0.20em;
    }
    table.etiqueta tr td:first-child,
    table.etiqueta tr th:first-child {
        border-left: 0;
    }
    table.etiqueta tr td:last-child,
    table.etiqueta tr th:last-child {
        border-right: 0;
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

    .quadrado{
		border-top: 	1px;
		border-left: 	1px;
		border-right: 	1px;
		border-bottom: 	1px;
		border-style: 	solid;
		border-color: 	#999;
}

.quadradoSel {
    background-color:white;
    height: 40px !important;
    width: 40px !important;
    text-align: center;
    border: 1px solid;
    border-color: black;
    padding-top: 50%;
}

</style>

<table class="table borda font10">
    <caption>Lista de Orçamento por Vendedor {{$cidade}}</caption>
    <thead>
        <tr>
            <th width="5%">Nr</th>
            <th width="10%">Data</th>
            <th width="20%">Cliente</th>
            <th width="30%">Produto</th>
            <th width="10%">Valor</th>
            <th width="10%">Status</th>
        </tr>
    </thead>
    <tbody>
        @php
            $vend = '@';
            $totVend = 0;
            $total = 0;
        @endphp
        @foreach ($orcamentos as $item )
            @if($vend != $item->vendedor)
                @if ($vend !='@')
                    <tr bgcolor="#e3e3e3">
                        <td colspan="4">Total do vendedor</td>
                        <td align="right">{{number_format($totVend,2,',','.')}}</td>
                        <td></td>
                    </tr>
                    <tr>
                        <td colspan="6" ></td>
                    </tr>
                @endif

                <tr bgcolor="#c3c3c3">
                    <td colspan="6" class="font12">{{$item->vendedor}}</td>
                </tr>
                @php
                    $vend = $item->vendedor;
                    $totVend = 0;
                @endphp
            @endif
            @php
                $total = $total+$item->preco_venda;
                $totVend = $totVend+$item->preco_venda;
            @endphp

            <tr>
                <td align="center">{{$item->nr_orcamento}}/{{$item->versao}}</td>
                <td align="center">{{date('d/m/Y',strtotime($item->data))}}</td>
                <td>{{$item->cliente}}</td>
                <td>{{$item->produto}}</td>
                <td align="right">{{number_format($item->preco_venda,2,',','.')}}</td>
                <td align="center">{{$item->status}}</td>
            </tr>
        @endforeach
        <tr bgcolor="#e3e3e3">
            <td colspan="4">Total do vendedor</td>
            <td align="right">{{number_format($totVend,2,',','.')}}</td>
            <td></td>
        </tr>
        <tr>
            <td colspan="6" ></td>
        </tr>
        <tr bgcolor="#c3c3c3">
            <td colspan="4">Total</td>
            <td align="right">{{number_format($total,2,',','.')}}</td>
            <td></td>
        </tr>


    </tbody>
</table>
