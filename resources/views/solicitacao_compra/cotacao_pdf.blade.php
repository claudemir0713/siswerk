<style>
body { font-family: dejavusans; font-size: 10px; color: #111; }
.sem-borda td { border: 0; padding: 0; }
.empresa { font-size: 13px; font-weight: bold; }
.titulo { font-size: 14px; font-weight: bold; margin-top: 8px; }
.sub { font-size: 9px; color: #555; margin-bottom: 8px; }
table.t { width: 100%; border-collapse: collapse; }
table.t th { background: #e8eef7; border: 1px solid #888; padding: 5px; font-size: 9px; text-align: center; }
table.t td { border: 1px solid #888; padding: 7px 5px; }
.n { text-align: right; }
.vazio { height: 22px; }
.rod { margin-top: 14px; font-size: 9px; }
</style>
<table class="sem-borda" width="100%"><tr>
    <td width="70%"><div class="empresa">{{ $empresa->razao ?? '' }}</div></td>
    <td width="30%" style="text-align:right">@if(!empty($logoPathPdf))<img src="{{ $logoPathPdf }}" width="110">@endif</td>
</tr></table>
<div class="titulo">{{ $titulo }}</div>
@if($fornecedor)<div style="font-size:12px;margin-top:4px">Fornecedor: <b>{{ $fornecedor }}</b></div>
@else<table width="100%" style="margin-top:10px;font-size:11px"><tr><td width="12%" style="border:0;padding:0"><b>Fornecedor:</b></td><td style="border:0;border-bottom:1px solid #000;padding:0">&nbsp;</td><td width="4%" style="border:0"></td><td width="8%" style="border:0;padding:0"><b>CNPJ:</b></td><td width="26%" style="border:0;border-bottom:1px solid #000;padding:0">&nbsp;</td></tr></table>@endif
<div class="sub">{{ $obra }} @if(count($sols) == 1 && $sols[0]->data_necessidade) · necessidade {{ date('d/m/Y', strtotime($sols[0]->data_necessidade)) }} @endif · {{ $itens->count() }} {{ $itens->count() == 1 ? 'item' : 'itens' }}</div>
<table class="t">
    <thead><tr>
        <th width="4%">#</th><th>Item</th><th width="9%">Und</th><th width="9%">Qtd</th>
        <th width="24%">Preço unit. (R$)</th>
    </tr></thead>
    <tbody>
    @foreach($itens as $i => $it)
        <tr>
            <td style="text-align:center">{{ $i + 1 }}</td>
            <td>{{ $it->descricao }}@if(count($sols) > 1)<br><span style="font-size:8px;color:#666">solicitação {{ $it->nr }}</span>@endif</td>
            <td style="text-align:center">{{ $it->und }}</td>
            <td class="n">{{ rtrim(rtrim(number_format((float) $it->quantidade_saldo, 3, ',', '.'), '0'), ',') }}</td>
            <td class="vazio"></td>
        </tr>
    @endforeach
    </tbody>
</table>
<div style="margin-top:12px;font-size:10px;border:1px solid #888;padding:6px 8px"><b>Os preços informados são:</b> &nbsp;&nbsp; ( &nbsp; ) COM CBS/IPI incluso &nbsp;&nbsp;&nbsp; ( &nbsp; ) SEM CBS/IPI (será acrescentado)</div>
<div style="margin-top:8px;font-size:10px;border:1px solid #888;padding:6px 8px"><b>Frete:</b> &nbsp;&nbsp; ( &nbsp; ) COM frete &nbsp; Valor R$ ____________ &nbsp;&nbsp;&nbsp; ( &nbsp; ) SEM frete</div>
<div style="margin-top:8px;font-size:9px;border:1px solid #c9a227;background:#fffbea;padding:6px 8px;color:#5c4500">
<b>Atenção:</b> o frete será <b>rateado entre os itens</b> (proporcional ao valor de cada um) e fará parte do <b>custo de cada produto</b>.
Se <b>não for informado</b> o CBS/IPI nem o frete, será considerado que o <b>preço unitário informado é o valor final que {{ $empresa->fantasia ?? $empresa->razao ?? 'a empresa' }} vai pagar</b> (impostos e frete já inclusos).</div>
<div class="rod">Prazo de entrega: ______________________ &nbsp;&nbsp; Condição de pagamento: ______________________ &nbsp;&nbsp; Validade da proposta: ____________</div>
