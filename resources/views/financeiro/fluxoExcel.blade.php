<table>
    <thead>
        <tr>
            <th align="center">NF</th>
            <th align="center">Dpl</th>
            <th align="center">Fornecedor</th>
            <th align="center">CNPJ</th>
            <th align="center">Razao</th>
            <th align="center">Desp</th>
            <th align="center">Conta</th>
            <th align="center">Valor</th>
            <th align="center">Moeda</th>
            <th align="center">Saldo Moeda</th>
            <th align="center">Cotação da moeda</th>
            <th align="center">R$ Atualizado</th>
            <th align="center">DataCom</th>
            <th align="center">DataVenc</th>
            <th align="center">DataPagto</th>
            <th align="center">ValorPagto</th>
            <th align="center">Tipo</th>
            <th align="center">Obs</th>
            <th align="center">Lanc</th>
            <th align="center">Cod Ca</th>
            <th align="center">Ca</th>
            <th align="center">CodBanco</th>
            <th align="center">Banco</th>
            <th align="center">Serie</th>
            <th align="center">Doc</th>
            <th align="center">DataConc</th>
        </tr>
    </thead>

    <tbody>
        @foreach($resultado as $item)
            @php
                $valorCub = $item->saldo_cub;
                $cotacaoCub = $item->vlr_moeda !== null ? $item->vlr_moeda : 0;
                $valorAtualizado = $item->vlr_atualizado;
            @endphp

            <tr>
                <td>{{ $item->NF }}</td>
                <td>{{ $item->Dpl }}</td>
                <td>{{ $item->CodCli }}</td>
                <td>{{ $item->Cnpj }}</td>
                <td>{{ $item->Razao }}</td>
                <td>{{ $item->CodConta }}</td>
                <td>{{ $item->Conta }}</td>

                <td align="right">
                    {{ $item->Valor }}
                </td>

                <td align="center">

                    {{ $item->moeda }}

                </td>

                <td align="right">
                    {{ $valorCub }}
                </td>

                <td align="right">
                    {{ $cotacaoCub }}
                </td>

                <td align="right">
                    {{ $valorAtualizado }}
                </td>

                <td align="center">
                    {{ $item->DataCom
                        ? date('d/m/Y', strtotime($item->DataCom))
                        : ''
                    }}
                </td>

                <td align="center">
                    {{ $item->DataVenc
                        ? date('d/m/Y', strtotime($item->DataVenc))
                        : ''
                    }}
                </td>

                <td align="center">
                    {{ $item->DataPagto
                        ? date('d/m/Y', strtotime($item->DataPagto))
                        : ''
                    }}
                </td>

                <td align="right">
                    {{ $item->ValorPagto }}
                </td>

                <td>{{ $item->Tipo }}</td>
                <td>{{ $item->Obs }}</td>
                <td>{{ $item->Lanc }}</td>
                <td>{{ $item->CodCa }}</td>
                <td>{{ $item->Ca }}</td>
                <td>{{ $item->CodBancoMov }}</td>
                <td>{{ $item->Banco }}</td>
                <td>{{ $item->Serie }}</td>
                <td>{{ $item->Doc }}</td>

                <td align="center">
                    {{ $item->DataConc
                        ? date('d/m/Y', strtotime($item->DataConc))
                        : ''
                    }}
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

@if(isset($titulosOutrasNfs) && $titulosOutrasNfs->count() > 0)
    @php
        $quantidadeOutrosTitulos = $titulosOutrasNfs->count();
        $valorTotalOutrosTitulos = 0;
        $valorAbertoOutrosTitulos = 0;

        foreach ($titulosOutrasNfs as $tituloAberto) {
            $valorTitulo = $tituloAberto->Valor !== null
                ? $tituloAberto->Valor
                : 0;

            $valorPagoTitulo = $tituloAberto->ValorPagto !== null
                ? $tituloAberto->ValorPagto
                : 0;

            $valorTotalOutrosTitulos += $valorTitulo;
            $valorAbertoOutrosTitulos +=
                $valorTitulo - $valorPagoTitulo;
        }
    @endphp

    <table>
        <tbody>
            <tr>
                <td colspan="25"></td>
            </tr>

            <tr>
                <td
                    colspan="25"
                    style="
                        font-size: 14px;
                        font-weight: bold;
                        color: #856404;
                        background-color: #fff3cd;
                    "
                >
                    OUTROS TÍTULOS EM ABERTO
                </td>
            </tr>

            <tr>
                <td
                    colspan="25"
                    style="
                        font-weight: bold;
                        color: #856404;
                        background-color: #fff3cd;
                    "
                >
                    Foram encontrados
                    {{ $quantidadeOutrosTitulos }}
                    título(s) aberto(s) dos fornecedores relacionados,
                    vinculados a outras notas fiscais.

                    Valor total em aberto:

                    R$ {{ number_format(
                        $valorAbertoOutrosTitulos,
                        2,
                        ',',
                        '.'
                    ) }}
                </td>
            </tr>

            <tr>
                <td colspan="25"></td>
            </tr>
        </tbody>
    </table>

    <table>
        <thead>
            <tr>
                <th align="center">NF</th>
                <th align="center">Dpl</th>
                <th align="center">Fornecedor</th>
                <th align="center">CNPJ</th>
                <th align="center">Razao</th>
                <th align="center">Desp</th>
                <th align="center">Conta</th>
                <th align="center">Valor</th>
                <th align="center">Moeda</th>
                <th align="center">Saldo Moeda</th>
                <th align="center">Cotação da moeda</th>
                <th align="center">R$ Atualizado</th>
                <th align="center">DataCom</th>
                <th align="center">DataVenc</th>
                <th align="center">DataPagto</th>
                <th align="center">ValorPagto</th>
                <th align="center">Tipo</th>
                <th align="center">Obs</th>
                <th align="center">Lanc</th>
                <th align="center">Cod Ca</th>
                <th align="center">Ca</th>
                <th align="center">CodBanco</th>
                <th align="center">Banco</th>
                <th align="center">Serie</th>
                <th align="center">Doc</th>
                <th align="center">DataConc</th>
            </tr>
        </thead>

        <tbody>
            @foreach($titulosOutrasNfs as $item)
                @php
                $valorCub = $item->saldo_cub;
                $cotacaoCub = $item->vlr_moeda !== null ? $item->vlr_moeda : 0;
                $valorAtualizado = $item->vlr_atualizado;
            @endphp

                <tr>
                    <td>{{ $item->NF }}</td>
                    <td>{{ $item->Dpl }}</td>
                    <td>{{ $item->CodCli }}</td>
                    <td>{{ $item->Cnpj }}</td>
                    <td>{{ $item->Razao }}</td>
                    <td>{{ $item->CodConta }}</td>
                    <td>{{ $item->Conta }}</td>

                    <td align="right">
                        {{ $item->Valor }}
                    </td>

                    <td align="center">

                        {{ $item->moeda }}

                    </td>

                    <td align="right">
                        {{ $valorCub }}
                    </td>

                    <td align="right">
                        {{ $cotacaoCub }}
                    </td>

                    <td align="right">
                        {{ $valorAtualizado }}
                    </td>

                    <td align="center">
                        {{ $item->DataCom
                            ? date('d/m/Y', strtotime($item->DataCom))
                            : ''
                        }}
                    </td>

                    <td align="center">
                        {{ $item->DataVenc
                            ? date('d/m/Y', strtotime($item->DataVenc))
                            : ''
                        }}
                    </td>

                    <td align="center">
                        {{ $item->DataPagto
                            ? date('d/m/Y', strtotime($item->DataPagto))
                            : ''
                        }}
                    </td>

                    <td align="right">
                        {{ $item->ValorPagto }}
                    </td>

                    <td>{{ $item->Tipo }}</td>
                    <td>{{ $item->Obs }}</td>
                    <td>{{ $item->Lanc }}</td>
                    <td>{{ $item->CodCa }}</td>
                    <td>{{ $item->Ca }}</td>
                    <td>{{ $item->CodBancoMov }}</td>
                    <td>{{ $item->Banco }}</td>
                    <td>{{ $item->Serie }}</td>
                    <td>{{ $item->Doc }}</td>

                    <td align="center">
                        {{ $item->DataConc
                            ? date('d/m/Y', strtotime($item->DataConc))
                            : ''
                        }}
                    </td>
                </tr>
            @endforeach
        </tbody>

        <tfoot>
            <tr>
                <th colspan="7">
                    Totais outros títulos
                </th>

                <th align="right">
                    {{ $valorTotalOutrosTitulos }}
                </th>

                <th colspan="17">
                    Quantidade:
                    {{ $quantidadeOutrosTitulos }}

                    | Valor em aberto:

                    {{ $valorAbertoOutrosTitulos }}
                </th>
            </tr>
        </tfoot>
    </table>
@endif
