@extends('layouts.model')
@section('content')
@php $brl = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.'); @endphp
<div class="container py-3" style="max-width:760px">
    <h4>2ª via — boleto #{{ $t->id }} ({{ $rotulo }})</h4>
    <table class="table table-sm">
        <tr><th>Pagador</th><td>{{ $t->cliente_nome }}</td></tr>
        <tr><th>Vencimento</th><td>{{ $t->data_vencimento->format('d/m/Y') }}</td></tr>
        <tr><th>Valor</th><td>{{ $brl($t->valor) }}</td></tr>
        <tr><th>Nosso número</th><td>{{ $t->nosso_numero ?: '-' }}</td></tr>
        <tr><th>Linha digitável</th><td><code>{{ $t->linha_digitavel ?: '-' }}</code></td></tr>
        <tr><th>Código de barras</th><td><code>{{ $t->codigo_barras ?: '-' }}</code></td></tr>
        @if ($t->pix_copia_cola)<tr><th>Pix copia e cola</th><td><textarea class="form-control" rows="3" readonly onclick="this.select()">{{ $t->pix_copia_cola }}</textarea></td></tr>@endif
        <tr><th>Situação</th><td>{{ $t->status }}</td></tr>
    </table>
    <button class="btn btn-outline-secondary" onclick="window.print()">Imprimir</button>
    <p class="small text-muted mt-2">O PDF do banco só existe no Inter (abre direto pelo botão Imprimir). Nos demais, use a linha digitável e o código de barras acima.</p>
</div>
@endsection
