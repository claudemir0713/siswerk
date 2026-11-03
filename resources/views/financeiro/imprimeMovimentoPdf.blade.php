<style>
    table,
    td,
    th {
        border-collapse: collapse;
        font-family: 'Courier New', Courier, monospace;
        font-size: 8px;
    }

    .fonte-18 {
        font-size: 18px !important;
    }

    .cabecalho {
        width: 100%;
        background: #f3f3f3;
        border: 1px solid #d9d9d9;
    }

    .cabecalho td {
        padding: 5px 8px;
        font-size: 9px;
    }

    .tabela-mov {
        width: 100%;
    }

    .tabela-mov th {
        padding: 4px 3px;
        font-size: 7px;
        text-align: center;
        background: #f3f3f3;
        border: 1px solid #ddd;
    }

    .tabela-mov td {
        padding: 3px;
        font-size: 7px;
        border-bottom: 1px solid #e5e5e5;
        vertical-align: top;
    }

    .tabela-mov th.idx,
    .tabela-mov td.idx {
        background: #eaf3fc;
    }

    .tabela-mov td.obs {
        border-bottom: 1px solid #ddd;
        font-style: italic;
        font-size: 7px;
    }

    .tabela-mov tr.total td {
        background: #d3d3d3;
        font-weight: bold;
        border-top: 1px solid #aaa;
        border-bottom: 1px solid #aaa;
    }

    .tabela-mov tr.aberto td {
        background: #fff3cd;
        font-weight: bold;
    }

    .card {
        background: #ffffff;
    }

    .card-titulo {
        padding: 5px 8px;
        height: 7mm;
        text-align: left;
        background: #e8eef5;
        border-bottom: 1px solid #cfd8e3;
        font-size: 9px;
        font-weight: bold;
        color: #33415c;
    }

    .card th {
        padding: 3px 8px;
        font-size: 8px;
        background: #f7f9fc;
        border-bottom: 1px solid #e1e7ef;
        color: #555;
    }

    .card td {
        padding: 3px 8px;
        font-size: 8px;
        border-bottom: 1px solid #edf0f5;
    }

    .moeda-azul {
        color: #1d5fa8;
        font-weight: bold;
    }

    .valor-verde {
        color: #1e7e34;
        font-weight: bold;
    }

    .linha-verde td {
        background: #e6f4ea;
        color: #1e7e34;
        font-weight: bold;
        border-bottom: 0;
    }
</style>

@php
    // Dados de moeda/indexação de um título (campos da consulta: moeda, saldo_cub, vlr_moeda, vlr_atualizado)
    $dadosMoeda = function ($titulo) {
        $moeda = trim((string) ($titulo->moeda ?? ''));
        $indexado = $moeda !== '';
        $valor = $titulo->Valor !== null ? (float) $titulo->Valor : 0;
        $saldo = $indexado ? (float) ($titulo->saldo_cub ?? 0) : 0;
        $cotacao = ($indexado && $titulo->vlr_moeda !== null)
            ? (float) $titulo->vlr_moeda
            : null;
        $atualizado = $indexado
            ? (float) ($titulo->vlr_atualizado ?? 0)
            : $valor;

        return [
            'indexado'   => $indexado,
            'moeda'      => $indexado ? $moeda : '-',
            'saldo'      => $saldo,
            'saldoTxt'   => ($indexado && $saldo > 0)
                ? number_format($saldo, 6, ',', '.')
                : '-',
            'cotacaoTxt' => $cotacao !== null
                ? number_format($cotacao, 2, ',', '.')
                : '-',
            'atualizado' => $atualizado,
        ];
    };

    $fmt = function ($v) {
        return number_format((float) $v, 2, ',', '.');
    };
@endphp

<div class="container">
    <table class="cabecalho">
        <tr>
            <td align="center" colspan="2" class="fonte-18">
                <b><i>Movimentação Financeira</i></b>
            </td>
        </tr>

        <tr>
            <td width="50%" align="left">
                <b>Débito/Crédito:</b>
                {{ (!$Tipo) ? 'Tudo' : $Tipo }}
            </td>

            <td width="50%" align="right">
                <b>Período de</b>
                {{ $dtI }}
                <b>até</b>
                {{ $dtF }}
            </td>
        </tr>
    </table>

    <div style="height: 4mm;"></div>

    <table class="tabela-mov" repeat_header="1">
        <thead>
            <tr>
                <th width="5%">Nº Doc</th>
                <th width="4%">Dpl</th>
                <th width="13%">Razão Cliente/Fornecedor</th>
                <th width="8%">Descrição Conta</th>
                <th width="6.5%">Emissão</th>
                <th width="7%">Valor R$</th>
                <th width="5%" class="idx">Moeda</th>
                <th width="7%" class="idx">Saldo Moeda</th>
                <th width="6.5%" class="idx">Cotação</th>
                <th width="7%" class="idx">R$ Atualizado</th>
                <th width="6.5%">Vencimento</th>
                <th width="6.5%">Baixa</th>
                <th width="7%">R$ Baixa</th>
                <th width="4%">Portador</th>
                <th width="7%">Setor/Tipo Mov. Fin.</th>
            </tr>
        </thead>

        <tbody>
            @php
                $valorTotal = 0;
                $valorBaixa = 0;
                $valorAtualizadoTotal = 0;
                $acrescimoRecebido = 0;
                $resumoMoedas = [];
            @endphp

            @foreach($fluxo as $item)
                @php
                    $valorItem = $item->Valor !== null ? $item->Valor : 0;
                    $valorPagoItem = $item->ValorPagto !== null ? $item->ValorPagto : 0;

                    $m = $dadosMoeda($item);

                    $valorTotal += $valorItem;
                    $valorBaixa += $valorPagoItem;
                    $valorAtualizadoTotal += $m['atualizado'];

                    if ($valorItem >= 0) {
                        $acrescimoRecebido += (float) ($item->juros ?? 0);
                    }

                    if ($m['indexado']) {
                        if (!isset($resumoMoedas[$m['moeda']])) {
                            $resumoMoedas[$m['moeda']] = ['saldo' => 0, 'original' => 0, 'atualizado' => 0];
                        }
                        $resumoMoedas[$m['moeda']]['saldo'] += $m['saldo'];
                        $resumoMoedas[$m['moeda']]['original'] += $valorItem;
                        $resumoMoedas[$m['moeda']]['atualizado'] += $m['atualizado'];
                    }
                @endphp

                <tr style="page-break-inside: avoid;">
                    <td align="center">{{ $item->NF }}</td>
                    <td align="center">{{ $item->Dpl }}</td>
                    <td align="left">{{ $item->Razao }}</td>
                    <td align="left">{{ $item->Conta }}</td>
                    <td align="center">
                        @if($item->DataCom)
                            {{ date('d/m/Y', strtotime($item->DataCom)) }}
                        @endif
                    </td>
                    <td align="right">{{ $fmt($valorItem) }}</td>
                    <td align="center" class="idx">{{ $m['moeda'] }}</td>
                    <td align="right" class="idx">{{ $m['saldoTxt'] }}</td>
                    <td align="right" class="idx">{{ $m['cotacaoTxt'] }}</td>
                    <td align="right" class="idx">{{ $fmt($m['atualizado']) }}</td>
                    <td align="center">
                        @if($item->DataVenc)
                            {{ date('d/m/Y', strtotime($item->DataVenc)) }}
                        @endif
                    </td>
                    <td align="center">
                        @if($item->DataPagto)
                            {{ date('d/m/Y', strtotime($item->DataPagto)) }}
                        @endif
                    </td>
                    <td align="right">{{ $fmt($valorPagoItem) }}</td>
                    <td align="center">{{ $item->CodBancoMov }}</td>
                    <td align="left">{{ $item->Ca }}</td>
                </tr>

                <tr style="page-break-inside: avoid;">
                    <td class="obs" colspan="15">
                        <sup><b>Obs:</b></sup>
                        {{ $item->Obs }}
                    </td>
                </tr>
            @endforeach

        <tfoot>
            <tr class="total">
                <td colspan="5">Total Geral</td>
                <td align="right">{{ $fmt($valorTotal) }}</td>
                <td colspan="3"></td>
                <td align="right">{{ $fmt($valorAtualizadoTotal) }}</td>
                <td colspan="2"></td>
                <td align="right">{{ $fmt($valorBaixa) }}</td>
                <td colspan="2"></td>
            </tr>
        </tfoot>
    </table>

    @php
        // Mesma altura para os dois cards: título + cabeçalho/linhas de 6mm
        $linhasCard = max(4, count($resumoMoedas) + 1);
        $alturaLinhaFin = ($linhasCard * 6) / 4;
        $estiloCard = 'border-collapse: separate; border-spacing: 0; border: 1px solid #cfd8e3; border-radius: 6px;';
    @endphp

    <div style="height: 5mm;"></div>

    <table width="100%" style="page-break-inside: avoid;">
        <tr>
            <td width="49.5%" valign="top" style="padding: 0; border: 0;">
                <table width="100%" class="card" style="{{ $estiloCard }}">
                    <tr>
                        <td colspan="4" class="card-titulo">Resumo das moedas indexadoras</td>
                    </tr>
                    <tr>
                        <th align="left" style="height: 6mm;">Moeda</th>
                        <th align="right">Saldo na moeda</th>
                        <th align="right">Valor original</th>
                        <th align="right">Valor atualizado</th>
                    </tr>
                    @forelse($resumoMoedas as $nomeMoeda => $res)
                        <tr>
                            <td align="left" class="moeda-azul" style="height: 6mm;">{{ $nomeMoeda }}</td>
                            <td align="right">{{ number_format($res['saldo'], 6, ',', '.') }}</td>
                            <td align="right">{{ $fmt($res['original']) }}</td>
                            <td align="right" class="valor-verde">{{ $fmt($res['atualizado']) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" align="center" style="height: 6mm;">
                                Sem títulos indexados no período
                            </td>
                        </tr>
                    @endforelse
                    @for($vazio = count($resumoMoedas) + 1; $vazio < $linhasCard; $vazio++)
                        <tr>
                            <td colspan="4" style="height: 6mm; border-bottom: 0;">&nbsp;</td>
                        </tr>
                    @endfor
                </table>
            </td>

            <td width="1%" style="padding: 0; border: 0;"></td>

            <td width="49.5%" valign="top" style="padding: 0; border: 0;">
                <table width="100%" class="card" style="{{ $estiloCard }}">
                    <tr>
                        <td colspan="2" class="card-titulo">Resumo financeiro</td>
                    </tr>
                    <tr>
                        <td align="left" style="height: {{ $alturaLinhaFin }}mm;">Valor original</td>
                        <td align="right">{{ $fmt($valorTotal) }}</td>
                    </tr>
                    <tr>
                        <td align="left" style="height: {{ $alturaLinhaFin }}mm;">Valor atualizado</td>
                        <td align="right">{{ $fmt($valorAtualizadoTotal) }}</td>
                    </tr>
                    <tr>
                        <td align="left" style="height: {{ $alturaLinhaFin }}mm;">Total baixado</td>
                        <td align="right">{{ $fmt($valorBaixa) }}</td>
                    </tr>
                    <tr class="linha-verde">
                        <td align="left" style="height: {{ $alturaLinhaFin }}mm;">Acréscimo total recebido</td>
                        <td align="right">{{ $fmt($acrescimoRecebido) }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</div>

@if(isset($titulosOutrasNfs) && $titulosOutrasNfs->count() > 0)
    @php
        $quantidadeOutrosTitulos = $titulosOutrasNfs->count();
        $valorTotalOutros = 0;
        $valorBaixaOutros = 0;
        $valorAbertoOutros = 0;
        $valorAtualizadoOutros = 0;

        foreach ($titulosOutrasNfs as $tituloAberto) {
            $valorAtualizadoOutros += $dadosMoeda($tituloAberto)['atualizado'];

            $valorTitulo = $tituloAberto->Valor !== null ? $tituloAberto->Valor : 0;
            $valorPagoTitulo = $tituloAberto->ValorPagto !== null ? $tituloAberto->ValorPagto : 0;
            $valorVencimentoTitulo = $tituloAberto->ValorVenc !== null
                ? $tituloAberto->ValorVenc
                : $valorTitulo;

            $valorTotalOutros += $valorTitulo;
            $valorBaixaOutros += $valorPagoTitulo;
            $valorAbertoOutros += $valorVencimentoTitulo - $valorPagoTitulo;
        }
    @endphp

    <pagebreak />

    <div class="container">
        <table class="cabecalho">
            <tr>
                <td align="center" colspan="2" class="fonte-18">
                    <b><i>Outros Títulos em Aberto</i></b>
                </td>
            </tr>

            <tr>
                <td width="50%" align="left">
                    <b>Quantidade:</b>
                    {{ $quantidadeOutrosTitulos }} título(s)
                </td>

                <td width="50%" align="right">
                    <b>Valor total em aberto:</b>
                    R$ {{ $fmt($valorAbertoOutros) }}
                </td>
            </tr>
        </table>

        <div style="height: 4mm;"></div>

        <table class="tabela-mov" repeat_header="1">
            <thead>
                <tr>
                    <th width="5%">Nº Doc</th>
                    <th width="4%">Dpl</th>
                    <th width="13%">Razão Cliente/Fornecedor</th>
                    <th width="8%">Descrição Conta</th>
                    <th width="6.5%">Emissão</th>
                    <th width="7%">Valor R$</th>
                    <th width="5%" class="idx">Moeda</th>
                    <th width="7%" class="idx">Saldo Moeda</th>
                    <th width="6.5%" class="idx">Cotação</th>
                    <th width="7%" class="idx">R$ Atualizado</th>
                    <th width="6.5%">Vencimento</th>
                    <th width="6.5%">Baixa</th>
                    <th width="7%">R$ Baixa</th>
                    <th width="4%">Portador</th>
                    <th width="7%">Setor/Tipo Mov. Fin.</th>
                </tr>
            </thead>

            <tbody>
                @foreach($titulosOutrasNfs as $outroTitulo)
                    @php
                        $valorTitulo = $outroTitulo->Valor !== null ? $outroTitulo->Valor : 0;
                        $valorPagoTitulo = $outroTitulo->ValorPagto !== null ? $outroTitulo->ValorPagto : 0;
                        $valorVencimentoTitulo = $outroTitulo->ValorVenc !== null
                            ? $outroTitulo->ValorVenc
                            : $valorTitulo;
                        $valorAbertoTitulo = $valorVencimentoTitulo - $valorPagoTitulo;

                        $m = $dadosMoeda($outroTitulo);
                    @endphp

                    <tr style="page-break-inside: avoid;">
                        <td align="center">{{ $outroTitulo->NF }}</td>
                        <td align="center">{{ $outroTitulo->Dpl }}</td>
                        <td align="left">{{ $outroTitulo->Razao }}</td>
                        <td align="left">{{ $outroTitulo->Conta }}</td>
                        <td align="center">
                            @if($outroTitulo->DataCom)
                                {{ date('d/m/Y', strtotime($outroTitulo->DataCom)) }}
                            @endif
                        </td>
                        <td align="right">{{ $fmt($valorTitulo) }}</td>
                        <td align="center" class="idx">{{ $m['moeda'] }}</td>
                        <td align="right" class="idx">{{ $m['saldoTxt'] }}</td>
                        <td align="right" class="idx">{{ $m['cotacaoTxt'] }}</td>
                        <td align="right" class="idx">{{ $fmt($m['atualizado']) }}</td>
                        <td align="center">
                            @if($outroTitulo->DataVenc)
                                {{ date('d/m/Y', strtotime($outroTitulo->DataVenc)) }}
                            @endif
                        </td>
                        <td align="center">
                            @if($outroTitulo->DataPagto)
                                {{ date('d/m/Y', strtotime($outroTitulo->DataPagto)) }}
                            @endif
                        </td>
                        <td align="right">{{ $fmt($valorPagoTitulo) }}</td>
                        <td align="center">{{ $outroTitulo->CodBancoMov }}</td>
                        <td align="left">{{ $outroTitulo->Ca }}</td>
                    </tr>

                    <tr style="page-break-inside: avoid;">
                        <td class="obs" colspan="15">
                            <sup><b>Obs:</b></sup>
                            {{ $outroTitulo->Obs }}

                            <span style="float: right;">
                                <b>Valor em aberto:</b>
                                R$ {{ $fmt($valorAbertoTitulo) }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>

            <tfoot>
                <tr class="total">
                    <td colspan="5">Total</td>
                    <td align="right">{{ $fmt($valorTotalOutros) }}</td>
                    <td colspan="3"></td>
                    <td align="right">{{ $fmt($valorAtualizadoOutros) }}</td>
                    <td colspan="2"></td>
                    <td align="right">{{ $fmt($valorBaixaOutros) }}</td>
                    <td colspan="2"></td>
                </tr>

                <tr class="aberto">
                    <td colspan="12" align="right">Valor total em aberto:</td>
                    <td align="right">{{ $fmt($valorAbertoOutros) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
        </table>
    </div>
@endif
