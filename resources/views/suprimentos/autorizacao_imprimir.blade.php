<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Autorização de pagamento – NF {{ $nota->numero }}</title>
@php
    $m = fn ($v) => number_format((float) $v, 2, ',', '.');
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '';
    $dh = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y H:i') : '';
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $ap = $aut && $aut->situacao === 'APROVADA';
    $pd = $det['pedidos'][0]['p'] ?? null;
    $so = $det['solicitacoes'][0]['s'] ?? null;
@endphp
<style>
    @page { size: A4 portrait; margin: 10mm; }
    * { box-sizing: border-box; }
    body { font-family: Arial, Helvetica, sans-serif; color: #000; margin: 0; background: #e9edf2; font-size: 10pt; }
    .barra { position: sticky; top: 0; display: flex; gap: 10px; justify-content: center; padding: 9px; background: #0f2744; }
    .barra button { padding: 8px 20px; border: 0; border-radius: 8px; font-weight: 700; cursor: pointer; background: #2f80ed; color: #fff; } .barra button.sec { background: #fff; color: #0f2744; }
    .folha { width: 190mm; min-height: 270mm; margin: 12px auto; background: #fff; padding: 9mm 10mm; box-shadow: 0 2px 10px rgba(0,0,0,.15); position: relative; }
    h1 { font-size: 15pt; margin: 0; letter-spacing: .5px; } .sub { font-size: 9pt; color: #333; }
    .cab { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: .6mm solid #000; padding-bottom: 3mm; margin-bottom: 4mm; }
    .num { text-align: right; font-size: 9pt; } .num b { font-size: 12pt; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 3.5mm; }
    td, th { border: .3mm solid #000; padding: 1.2mm 2mm; vertical-align: top; }
    th { background: #eee; font-size: 8pt; text-transform: uppercase; text-align: left; }
    .r { display: block; font-size: 6.5pt; text-transform: uppercase; color: #333; } .v { display: block; font-size: 10pt; font-weight: 700; min-height: 4mm; }
    .d { text-align: right; white-space: nowrap; }
    .t { font-size: 8pt; font-weight: 700; text-transform: uppercase; margin: 3mm 0 1mm; }
    .assina { display: grid; grid-template-columns: 1fr 1fr; gap: 14mm; margin-top: 16mm; }
    .assina div { border-top: .3mm solid #000; text-align: center; padding-top: 1.5mm; font-size: 9pt; }
    .assina small { display: block; color: #444; font-size: 7.5pt; }
    .digital { border: .6mm solid #15803d; background: #effbf3; padding: 3mm 4mm; margin-top: 5mm; font-size: 9.5pt; }
    .digital.pend { border-color: #b45309; background: #fff7ea; } .digital.rec { border-color: #b91c1c; background: #fff1f1; }
    .rodape { position: absolute; left: 10mm; right: 10mm; bottom: 6mm; font-size: 7.5pt; color: #444; border-top: .2mm solid #999; padding-top: 1.5mm; display: flex; justify-content: space-between; }
    @media print { body { background: #fff; } .barra { display: none; } .folha { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; } .rodape { position: fixed; bottom: 0; left: 0; right: 0; } }
</style>
</head>
<body>
<div class="barra"><button onclick="window.print()">Imprimir</button><button class="sec" onclick="window.close()">Fechar</button></div>
<div class="folha">
    <div class="cab">
        <div><h1>AUTORIZAÇÃO DE PAGAMENTO</h1><div class="sub">{{ $det['emp']->codigo ?? '' }} {{ $det['emp']->nome ?? '' }}</div></div>
        <div class="num">Nota fiscal de compra<br><b>NF {{ $nota->numero }}{{ $nota->serie ? '/' . $nota->serie : '' }}</b></div>
    </div>

    <table>
        <tr><td colspan="2"><span class="r">Fornecedor</span><span class="v">{{ $nota->fornecedor_nome }}</span></td><td><span class="r">Emissão</span><span class="v">{{ $d($nota->emissao) }}</span></td><td><span class="r">Entrada</span><span class="v">{{ $d($nota->entrada) }}</span></td></tr>
        <tr><td colspan="2"><span class="r">Conta (plano de contas)</span><span class="v">{{ $det['conta'] ?: '—' }}</span></td><td colspan="2"><span class="r">Centro de custo</span><span class="v">{{ $det['ca'] ?: '—' }}</span></td></tr>
        <tr><td><span class="r">Pedido</span><span class="v">{{ $pd->numero ?? '—' }}</span></td><td><span class="r">Solicitação</span><span class="v">{{ $so->numero ?? '—' }}</span></td><td colspan="2"><span class="r">Chave de acesso</span><span class="v" style="font-size:8pt;font-family:Consolas,monospace">{{ $nota->chave_acesso ?: '—' }}</span></td></tr>
    </table>

    <div class="t">Itens da nota</div>
    <table>
        <tr><th>Descrição</th><th class="d">Qtd.</th><th class="d">Unitário</th><th class="d">Total</th></tr>
        @foreach ($det['itens'] as $it)
            <tr><td>{{ $it->descricao }}@if ($it->fora_pedido) <i>(fora do pedido)</i>@endif</td><td class="d">{{ $q($it->quantidade) }} {{ $it->unidade }}</td><td class="d">{{ $m($it->vlr_unit) }}</td><td class="d">{{ $m($it->valor_total) }}</td></tr>
        @endforeach
        <tr><td colspan="3" class="d"><b>Valor total da nota</b></td><td class="d"><b>R$ {{ $m($nota->valor_total) }}</b></td></tr>
    </table>

    <div class="t">Pagamento autorizado — parcelas</div>
    <table>
        <tr><th style="width:12%">#</th><th>Vencimento</th><th class="d">Valor</th></tr>
        @foreach ($det['parcelas'] as $p)<tr><td>{{ $p->ordem }}</td><td>{{ $d($p->vencimento) }}</td><td class="d"><b>R$ {{ $m($p->valor) }}</b></td></tr>@endforeach
    </table>

    @if ($det['orcamento']['tem'])
        @php $o = $det['orcamento']; $dif = $o['pedido'] - $o['orcado']; @endphp
        <div class="sub">Orçamento: orçado R$ {{ $m($o['orcado']) }} · pedido R$ {{ $m($o['pedido']) }} ({{ $dif > 0.009 ? 'acima' : ($dif < -0.009 ? 'abaixo' : 'igual') }} do orçado, {{ ($dif > 0 ? '+' : '') }}R$ {{ $m($dif) }}).</div>
    @endif

    @if ($aut && $aut->situacao === 'APROVADA')
        <div class="digital"><b>AUTORIZAÇÃO DIGITAL — APROVADA</b><br>Aprovada por <b>{{ $aut->decidida_por }}</b> em <b>{{ $dh($aut->decidida_em) }}</b> ({{ $aut->decidida_via === 'LINK' ? 'pelo link enviado' : 'pelo sistema' }}, IP {{ $aut->decidida_ip ?: '—' }}).<br>Código de verificação: <b>{{ $aut->codigo }}</b></div>
    @elseif ($aut && $aut->situacao === 'PENDENTE')
        <div class="digital pend"><b>Autorização digital PENDENTE</b> — enviada a {{ $aut->destinatario_nome }} em {{ $dh($aut->solicitada_em) }}; ainda sem decisão.</div>
    @elseif ($aut && $aut->situacao === 'RECUSADA')
        <div class="digital rec"><b>Autorização digital RECUSADA</b> por {{ $aut->decidida_por }} em {{ $dh($aut->decidida_em) }}@if ($aut->motivo) — {{ $aut->motivo }}@endif.</div>
    @endif

    <div class="assina">
        <div>Diretor<small>{{ $ap ? $aut->decidida_por . ' — assinado digitalmente' : 'autorizo o pagamento' }}</small></div>
        <div>Financeiro<small>conferido / pago em ____/____/______</small></div>
    </div>

    <div class="rodape"><span>Emitida por {{ $emitidoPor }} em {{ now()->format('d/m/Y H:i') }}</span><span>NF {{ $nota->numero }}{{ $nota->serie ? '/' . $nota->serie : '' }} · {{ $nota->fornecedor_nome }}</span></div>
</div>
</body>
</html>
