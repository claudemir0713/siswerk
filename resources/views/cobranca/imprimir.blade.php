@php $brl = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp
<style>
    body { font-family: arial; font-size: 10pt; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: .3mm solid #999; padding: 2mm; text-align: left; vertical-align: top; }
    th { width: 32%; background-color: #f2f2f2; }
</style>
<h2>2ª via — boleto #{{ $t->id }} ({{ $rotulo }})</h2>
<table>
    <tr><th>Pagador</th><td>{{ $t->cliente_nome }}</td></tr>
    <tr><th>Vencimento</th><td>{{ $t->data_vencimento->format('d/m/Y') }}</td></tr>
    <tr><th>Valor</th><td>{{ $brl($t->valor) }}</td></tr>
    <tr><th>Nosso número</th><td>{{ $t->nosso_numero ?: '-' }}</td></tr>
    <tr><th>Linha digitável</th><td>{{ $t->linha_digitavel ?: '-' }}</td></tr>
    <tr><th>Código de barras</th><td>{{ $t->codigo_barras ?: '-' }}</td></tr>
    @if ($t->pix_copia_cola)<tr><th>Pix copia e cola</th><td style="font-size:7pt;word-break:break-all">{{ $t->pix_copia_cola }}</td></tr>@endif
    <tr><th>Situação</th><td>{{ $t->status }}</td></tr>
</table>
<p style="font-size:8pt;color:#555">O PDF do banco só existe no Inter. Nos demais, use a linha digitável e o código de barras acima.</p>
