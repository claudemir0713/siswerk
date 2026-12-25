@php
    $m = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '—';
    $dh = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y H:i') : '—';
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
@endphp
<div class="resumo">
    <div><span>Empreendimento</span><b>{{ $detalhe['emp']->codigo ?? '' }} {{ $detalhe['emp']->nome ?? '—' }}</b></div>
    <div><span>Conta</span><b>{{ $detalhe['conta'] ?: '—' }}</b></div>
    <div><span>Centro de custo</span><b>{{ $detalhe['ca'] ?: '—' }}</b></div>
    <div><span>Parcelas</span><b>{{ count($detalhe['parcelas']) }} · 1º venc. {{ $detalhe['parcelas'] ? $d($detalhe['parcelas'][0]->vencimento) : '—' }}</b></div>
</div>
<div class="docs">
@include('suprimentos._autorizacao_secoes')
</div>
