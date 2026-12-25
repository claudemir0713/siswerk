@php
    $a = $i['a']; $n = $i['nota']; $sit = $i['situacao'];
    $urlDanfe = $link ? url('/autorizar/' . $token . '/' . $a->id . '/danfe') : route('sup.nota.danfe.lancada', [$a->emp_id, $a->nota_id]);
    $urlDecidir = $link ? url('/autorizar/' . $token . '/' . $a->id . '/decidir') : route('sup.autorizacoes.decidir', $a->id);
    $temXml = $n && $n->xml_caminho;
    $ehContrato = $n && ($n->origem ?? '') === 'CONTRATO';
    $semXml = $n && !$temXml && (!empty($n->legado) || ($n->origem ?? '') === 'MANUAL');   // manual ou cadastro antigo: DANFE de conferência
@endphp
@if ($n)
<div class="cartao">
    <div class="cab">
        <div>@if ($sit === 'PENDENTE' && $podeDecidir)<label class="sel" title="Marcar para decidir em lote"><input type="checkbox" class="sel-aut" value="{{ $a->id }}" data-valor="{{ (float) $n->valor_total }}"></label>@endif<div class="nf">{{ \App\Services\Suprimentos\SupAutorizacao::rotuloNota($n) }}</div><span class="selo {{ $sit }}">{{ $rot[$sit] ?? $sit }}</span></div>
        <div class="forn"><b>{{ $n->fornecedor_nome }}</b><span>Emissão {{ $d($n->emissao) }} · solicitada por {{ $a->solicitada_por ?: '—' }} em {{ $dh($a->solicitada_em) }}@if ($sit === 'PENDENTE') · vale até {{ $dh($a->expira_em) }}@endif</span></div>
        <div class="valor"><span>{{ ($n->origem ?? '') === 'CONTRATO' ? 'Valor do título (líquido)' : 'Valor da nota' }}</span><b>{{ $m($n->valor_total) }}</b></div>
    </div>

    @if ($detalhe)
        <div class="resumo">
            <div><span>Empreendimento</span><b>{{ $detalhe['emp']->codigo ?? '' }} {{ $detalhe['emp']->nome ?? '—' }}</b></div>
            <div><span>Conta</span><b>{{ $detalhe['conta'] ?: '—' }}</b></div>
            <div><span>Centro de custo</span><b>{{ $detalhe['ca'] ?: '—' }}</b></div>
            <div><span>Parcelas</span><b>{{ count($detalhe['parcelas']) }} · 1º venc. {{ $detalhe['parcelas'] ? $d($detalhe['parcelas'][0]->vencimento) : '—' }}</b></div>
        </div>

        <div class="chips"></div>
        <div class="docs">
        @include('suprimentos._autorizacao_secoes')
        </div>
    @endif

    @if ($sit === 'PENDENTE' && $podeDecidir)
        <div class="acoes">
            <button class="btn ok" data-dec="APROVADA" data-url="{{ $urlDecidir }}">✔ Autorizar pagamento</button>
            <button class="btn no" data-dec="RECUSADA" data-url="{{ $urlDecidir }}">✖ Recusar</button>
            @unless ($link)<span class="sub" style="margin:0 0 0 auto">Pedido para {{ $a->destinatario_nome }}</span>@endunless
        </div>
    @elseif ($sit === 'PENDENTE' && !$link)
        <div class="acoes"><span class="sub" style="margin:0">Aguardando {{ $a->destinatario_nome }}.</span>
            @if (\App\Services\Suprimentos\SupPermissao::pode('solicitar_autorizacao'))<button class="btn sec" data-cancelar="{{ route('sup.autorizacoes.cancelar', $a->id) }}" style="margin-left:auto">Cancelar pedido</button>@endif</div>
    @elseif (in_array($sit, ['APROVADA', 'RECUSADA']))
        <div class="decidida {{ $sit }}"><b>{{ $sit === 'APROVADA' ? 'Autorizada' : 'Recusada' }}</b> por {{ $a->decidida_por }} em {{ $dh($a->decidida_em) }} ({{ $a->decidida_via === 'LINK' ? 'pelo link' : ($a->decidida_via === 'PAPEL' ? 'por impressão, assinada em papel' : 'pelo sistema') }}) · código <b>{{ $a->codigo }}</b>@if ($a->motivo) · motivo: {{ $a->motivo }}@endif</div>
    @elseif ($sit === 'VENCIDA')
        <div class="decidida RECUSADA">O prazo deste pedido venceu em {{ $dh($a->expira_em) }}. Peça uma nova autorização.</div>
    @endif
</div>
@endif
