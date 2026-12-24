@php
    $meses = ['Janeiro','Fevereiro','Março','Abril','Maio','Junho','Julho','Agosto','Setembro','Outubro','Novembro','Dezembro'];
    $fmt = fn($v, $d = 2) => number_format((float) $v, $d, ',', '.');
@endphp
<style>
    body { font-family: sans-serif; font-size: 8pt; }
    h3 { color: #c00000; text-align: center; margin: 0 0 6px 0; font-size: 12pt; }
    table.pl { border-collapse: collapse; width: 100%; margin-bottom: 14px; }
    table.pl th, table.pl td { border: 0.3mm solid #999; padding: 2px 4px; }
    table.pl th { background: #f0f0f0; text-align: center; }
    table.pl td.n { text-align: right; }
    table.pl td.pg { background: #d8ecd0; }
    table.pl th.m { text-align: left; width: 60px; }
    table.pl tr.tot td, table.pl tr.tot th { border-top: 0.8mm solid #333; font-weight: bold; background: #fafafa; }
</style>
<h3>{{ $d['unidade']['empreendimento'] }} - Apto {{ $d['unidade']['apto'] }} &nbsp; <span style="color:#000">{{ $d['unidade']['cliente'] }}</span></h3>
@php $k = $d['contrato']; @endphp
<table width="100%" style="border-collapse:collapse; margin-bottom:8px; font-size:8pt">
    <tr>
        <td style="border:0.3mm solid #999;padding:3px"><small>Situação</small><br><b>{{ $k['status'] }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>Data da venda</small><br><b>{{ $k['data_venda'] }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>Data base</small><br><b>{{ $k['data_base'] }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>Valor do contrato</small><br><b>R$ {{ $fmt($k['valor']) }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>Permuta</small><br><b>{{ $k['permuta'] ? 'R$ '.$fmt($k['permuta']) : '-' }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>Moeda / índice</small><br><b>{{ $k['moeda'] }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>Cotação base</small><br><b>{{ $k['cotacao_base'] ? 'R$ '.$fmt($k['cotacao_base']) : '-' }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>Qtd moeda</small><br><b>{{ $k['qtd_moeda'] ? $fmt($k['qtd_moeda'], 4) : '-' }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>Comissão</small><br><b>{{ $k['comissao'] ? 'R$ '.$fmt($k['comissao']) : '-' }}</b></td>
        <td style="border:0.3mm solid #999;padding:3px"><small>M² / Vagas</small><br><b>{{ $fmt($k['m2']) }} / {{ $k['vagas'] }}</b></td>
    </tr>
</table>

@foreach (array_chunk($d['anos'], 4) as $anos)
<table class="pl">
    <thead>
        <tr>
            <th class="m" rowspan="2">Mês</th>
            @foreach ($anos as $a)<th colspan="3">{{ $a }}</th>@endforeach
        </tr>
        <tr>
            @foreach ($anos as $a)<th>Cotação</th><th>Qtd moeda</th><th>Valor real</th>@endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($meses as $i => $nome)
            <tr>
                <th class="m">{{ $nome }}</th>
                @foreach ($anos as $a)
                    @php $c = $d['celulas'][$a][$i + 1] ?? null; $cl = ($c && !empty($c['quitado'])) ? 'n pg' : 'n'; @endphp
                    @if ($c)
                        <td class="{{ $cl }}" @if(!empty($c['estimada'])) style="font-style:italic;color:#777" @endif>{{ $c['cotacao'] !== null ? $fmt($c['cotacao']) : '' }}</td>
                        <td class="{{ $cl }}">{{ $fmt($c['qtd'], 4) }}</td>
                        <td class="{{ $cl }}">{{ $fmt($c['valor']) }}</td>
                    @else
                        <td></td><td></td><td></td>
                    @endif
                @endforeach
            </tr>
        @endforeach
        <tr class="tot">
            <th class="m">Total</th>
            @foreach ($anos as $a)
                <td></td><td class="n">{{ $fmt($d['totais'][$a]['qtd'], 4) }}</td><td class="n">R$ {{ $fmt($d['totais'][$a]['valor']) }}</td>
            @endforeach
        </tr>
    </tbody>
</table>
@endforeach

<p style="text-align:right; font-size:10pt">
    <b>Total geral:</b> {{ $fmt($d['geral']['qtd'], 4) }} moeda &nbsp;|&nbsp; <b>R$ {{ $fmt($d['geral']['valor']) }}</b>
    &nbsp;&nbsp; <span style="background:#d8ecd0">&nbsp;&nbsp;&nbsp;</span> pago &nbsp;&nbsp; <i style="color:#777">itálico</i> = cotação estimada (última disponível)
</p>
