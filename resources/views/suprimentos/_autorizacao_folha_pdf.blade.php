@php
    $m = fn ($v) => number_format((float) $v, 2, ',', '.');
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '';
    $dh = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y H:i') : '';
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $nota = $f['nota']; $det = $f['det']; $aut = $f['aut'];
    $ap = $aut && $aut->situacao === 'APROVADA';
    $pd = $det['pedidos'][0]['p'] ?? null;
    $so = $det['solicitacoes'][0]['s'] ?? null;
@endphp
<div class="f{{ $compacto ? ' q4' : '' }}">
    <table class="cab"><tr><td class="sc"><h1>AUTORIZAÇÃO DE PAGAMENTO</h1><div class="sub">{{ $det['emp']->codigo ?? '' }} {{ $det['emp']->nome ?? '' }}</div></td><td class="sc num">{{ ($nota->origem ?? '') === 'CONTRATO' ? 'Contrato de serviço' : (($nota->origem ?? '') === 'CUPOM' ? 'Cupom fiscal' : 'Nota fiscal de compra') }}<br><b>{{ \App\Services\Suprimentos\SupAutorizacao::rotuloNota($nota) }}</b></td></tr></table>

    <table>
        <tr><td colspan="2"><span class="r">Fornecedor</span><br><span class="v">{{ $nota->fornecedor_nome }}</span></td><td><span class="r">Emissão</span><br><span class="v">{{ $d($nota->emissao) }}</span></td><td><span class="r">Entrada</span><br><span class="v">{{ $d($nota->entrada) }}</span></td></tr>
        <tr><td colspan="2"><span class="r">Conta (plano de contas)</span><br><span class="v">{{ $det['conta'] ?: '—' }}</span></td><td colspan="2"><span class="r">Centro de custo</span><br><span class="v">{{ $det['ca'] ?: '—' }}</span></td></tr>
        <tr><td><span class="r">Pedido</span><br><span class="v">{{ $pd->numero ?? '—' }}</span></td><td><span class="r">Solicitação</span><br><span class="v">{{ $so->numero ?? '—' }}</span></td><td colspan="2"><span class="r">Chave de acesso</span><br><span class="v" style="font-size:8pt;font-family:Consolas,monospace">{{ $nota->chave_acesso ?: '—' }}</span></td></tr>
    </table>

    @php $nIt = count($det['itens']); $lim = 15; @endphp
    @if ($compacto)
        <table><tr><td><span class="r">{{ ($nota->origem ?? '') === 'CONTRATO' ? 'Serviço medido' : (($nota->origem ?? '') === 'CUPOM' ? 'Itens do cupom' : 'Itens da nota') }}</span><br><span class="v">{{ $nIt }} {{ $nIt === 1 ? 'item' : 'itens' }} · total R$ {{ $m($nota->valor_total) }}</span></td></tr></table>
    @else
    <div class="t">{{ ($nota->origem ?? '') === 'CONTRATO' ? 'Serviço medido' : (($nota->origem ?? '') === 'CUPOM' ? 'Itens do cupom' : 'Itens da nota') }}</div>
    <table>
        <tr><th>Descrição</th><th class="d">Qtd.</th><th class="d">Unitário</th><th class="d">Total</th></tr>
        @foreach ($det['itens'] as $it)
            @if ($loop->index < $lim)
            <tr><td>{{ $it->descricao }}@if ($it->fora_pedido) <i>(fora do pedido)</i>@endif</td><td class="d">{{ $q($it->quantidade) }} {{ $it->unidade }}</td><td class="d">{{ $m($it->vlr_unit) }}</td><td class="d">{{ $m($it->valor_total) }}</td></tr>
            @endif
        @endforeach
        @if ($nIt > $lim)<tr><td colspan="4"><i>+ {{ $nIt - $lim }} itens não listados (veja a nota no sistema)</i></td></tr>@endif
        <tr><td colspan="3" class="d"><b>Valor total da nota</b></td><td class="d"><b>R$ {{ $m($nota->valor_total) }}</b></td></tr>
    </table>
    @endif

    <div class="t">Pagamento autorizado — {{ isset($f['parc']) ? 'parcela ' . $f['parc'][0] . ' de ' . $f['parc'][1] : 'parcelas' }}</div>
    <table>
        <tr><th style="width:12%">Parcela</th><th>Vencimento</th><th class="d">Valor</th></tr>
        @foreach ($det['parcelas'] as $p)<tr><td>{{ $p->ordem }}@isset($f['parc']) / {{ $f['parc'][1] }}@endisset</td><td>{{ $d($p->vencimento) }}</td><td class="d"><b>R$ {{ $m($p->valor) }}</b></td></tr>@endforeach
    </table>

    @if ($det['orcamento']['tem'])
        @php $o = $det['orcamento']; $dif = $o['pedido'] - $o['orcado']; @endphp
        <div class="sub">Orçamento: orçado R$ {{ $m($o['orcado']) }} · pedido R$ {{ $m($o['pedido']) }} ({{ $dif > 0.009 ? 'acima' : ($dif < -0.009 ? 'abaixo' : 'igual') }} do orçado, {{ ($dif > 0 ? '+' : '') }}R$ {{ $m($dif) }}).</div>
    @endif

    @php
        $papel = $aut && $aut->decidida_via === 'PAPEL';
    @endphp
    @if ($aut && $papel && in_array($aut->situacao, ['PENDENTE', 'APROVADA'], true))
        <table class="dig pend"><tr><td class="dg">
            <div class="dgt">AUTORIZAÇÃO POR IMPRESSÃO</div>
            <div>Emitida por <b>{{ $aut->solicitada_por }}</b> em <b>{{ $dh($aut->solicitada_em) }}</b>, para assinatura de <b>{{ $aut->destinatario_nome }}</b>.</div>
            <div class="dgc">Código: <b>{{ $aut->codigo }}</b></div>
        </td></tr></table>
    @elseif ($aut && $aut->situacao === 'APROVADA')
        <table class="dig"><tr><td class="dg">
            <div class="dgt">AUTORIZAÇÃO DIGITAL — APROVADA</div>
            <div>Aprovada por <b>{{ $aut->decidida_por }}</b> em <b>{{ $dh($aut->decidida_em) }}</b> ({{ $aut->decidida_via === 'LINK' ? 'pelo link enviado' : 'pelo sistema' }}, IP {{ $aut->decidida_ip ?: '—' }}).</div>
            <div class="dgc">Código de verificação: <b>{{ $aut->codigo }}</b></div>
        </td></tr></table>
    @elseif ($aut && $aut->situacao === 'PENDENTE')
        <table class="dig pend"><tr><td class="dg"><div class="dgt">AUTORIZAÇÃO DIGITAL PENDENTE</div><div>Enviada a <b>{{ $aut->destinatario_nome }}</b> em {{ $dh($aut->solicitada_em) }}; ainda sem decisão.</div></td></tr></table>
    @elseif ($aut && $aut->situacao === 'RECUSADA')
        <table class="dig rec"><tr><td class="dg"><div class="dgt">AUTORIZAÇÃO DIGITAL RECUSADA</div><div>Recusada por <b>{{ $aut->decidida_por }}</b> em {{ $dh($aut->decidida_em) }}@if ($aut->motivo) — {{ $aut->motivo }}@endif.</div></td></tr></table>
    @endif

    <table class="assina"><tr><td class="as">Diretor<br><small>{{ $aut && $aut->decidida_via === 'PAPEL' ? $aut->destinatario_nome . ' — assinar aqui' : ($ap ? $aut->decidida_por . ' — assinado digitalmente' : 'autorizo o pagamento') }}</small></td><td class="sc" style="width:10mm"></td><td class="as">Financeiro<br><small>conferido / pago em ____/____/______</small></td></tr></table>

    <div class="rodape">{{ \App\Services\Suprimentos\SupAutorizacao::rotuloNota($nota) }} · {{ $nota->fornecedor_nome }}</div>
</div>
