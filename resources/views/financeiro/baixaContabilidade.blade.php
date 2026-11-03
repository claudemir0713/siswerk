    <table >
        <thead>
            <tr>
                <th align="center">Data_pagamento</th>
                <th align="center">Nr_Nota_fiscal</th>
                <th align="center">Banco_pago</th>
                <th align="center">Valor_pago</th>
                <th align="center">Cod_centro_custo</th>
                <th align="center">Centro_custo</th>
                <th align="center">Cnpj</th>
                <th align="center">Forncedor</th>
                <th align="center">Cod_Despesa</th>
                <th align="center">Despesa</th>
                <th align="center">Tipo</th>
                <th align="center">Lanc</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($resultado as $item )
                <tr>
                    <td align="center">{{ date('d/m/Y', strtotime($item->Data_pagamento)) }}</td>
                    <td align="right">{{ $item->Nr_Nota_fiscal  }}</td>
                    <td align="">{{ $item->Banco_pago  }}</td>
                    <td align="right">{{ number_format($item->Valor_pago,2,',','.')  }}</td>
                    <td align="">{{ $item->Cod_centro_custo  }}</td>
                    <td align="">{{ $item->Centro_custo  }}</td>
                    <td align="">{{ $item->Cnpj  }}</td>
                    <td align="">{{ $item->Forncedor  }}</td>
                    <td align="">{{ $item->Cod_Despesa  }}</td>
                    <td align="">{{ $item->Despesa  }}</td>
                    <td align="">{{ $item->Tipo  }}</td>
                    <td align="">{{ $item->Lanc  }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

