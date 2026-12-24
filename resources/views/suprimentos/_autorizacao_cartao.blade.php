@php
    $a = $i['a']; $n = $i['nota']; $sit = $i['situacao'];
    $urlDanfe = $link ? url('/autorizar/' . $token . '/' . $a->id . '/danfe') : route('sup.nota.danfe.lancada', [$a->emp_id, $a->nota_id]);
    $urlDecidir = $link ? url('/autorizar/' . $token . '/' . $a->id . '/decidir') : route('sup.autorizacoes.decidir', $a->id);
    $temXml = $n && $n->xml_caminho;
    $semXml = $n && !$temXml && (!empty($n->legado) || ($n->origem ?? '') === 'MANUAL');   // manual ou cadastro antigo: DANFE de conferência
@endphp
@if ($n)
<div class="cartao">
    <div class="cab">
        <div>@if ($sit === 'PENDENTE' && $podeDecidir)<label class="sel" title="Marcar para decidir em lote"><input type="checkbox" class="sel-aut" value="{{ $a->id }}" data-valor="{{ (float) $n->valor_total }}"></label>@endif<div class="nf">NF {{ $n->numero }}{{ $n->serie ? '/' . $n->serie : '' }}</div><span class="selo {{ $sit }}">{{ $rot[$sit] ?? $sit }}</span></div>
        <div class="forn"><b>{{ $n->fornecedor_nome }}</b><span>Emissão {{ $d($n->emissao) }} · solicitada por {{ $a->solicitada_por ?: '—' }} em {{ $dh($a->solicitada_em) }}@if ($sit === 'PENDENTE') · vale até {{ $dh($a->expira_em) }}@endif</span></div>
        <div class="valor"><span>Valor da nota</span><b>{{ $m($n->valor_total) }}</b></div>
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
        <details data-danfe="{{ ($temXml || $semXml) ? $urlDanfe : '' }}">
            <summary>DANFE <small>nota fiscal eletrônica</small></summary>
            <div class="conteudo">
                @if ($temXml)<a class="btn sec" target="_blank" rel="noopener" href="{{ $urlDanfe }}">Abrir o DANFE em outra aba</a> <span class="sub">Chave {{ $n->chave_acesso }}</span>
                @elseif ($semXml)<a class="btn sec" target="_blank" rel="noopener" href="{{ $urlDanfe }}">Abrir o DANFE de conferência em outra aba</a> <span class="sub">{{ !empty($n->legado) ? 'Nota do cadastro antigo' : 'Nota lançada manualmente' }}, sem XML: o DANFE é montado com os dados lançados.</span>
                @else<div class="sub">Não há DANFE para esta nota.</div>@endif
            </div>
        </details>

        <details>
            <summary>Itens da nota <small>({{ count($detalhe['itens']) }})</small></summary>
            <div class="conteudo"><table>
                <tr><th>Item</th><th class="d">Qtd.</th><th class="d">Unitário</th><th class="d">Total</th></tr>
                @foreach ($detalhe['itens'] as $it)
                    <tr><td>{{ $it->descricao }}@if ($it->fora_pedido) <span class="fora">· fora do pedido</span>@endif</td><td class="d">{{ $q($it->quantidade) }} {{ $it->unidade }}</td><td class="d">{{ $m($it->vlr_unit) }}</td><td class="d"><b>{{ $m($it->valor_total) }}</b></td></tr>
                @endforeach
            </table>
            <div class="sub">Produtos {{ $m($n->valor_produtos) }} · frete {{ $m($n->frete) }} · outras despesas {{ $m($n->outras_despesas) }} · desconto {{ $m($n->desconto) }} · <b>total {{ $m($n->valor_total) }}</b></div></div>
        </details>

        <details>
            <summary>Pagamento <small>parcelas a autorizar</small></summary>
            <div class="conteudo"><table>
                <tr><th>#</th><th>Vencimento</th><th class="d">Valor</th></tr>
                @foreach ($detalhe['parcelas'] as $p)<tr><td>{{ $p->ordem }}</td><td>{{ $d($p->vencimento) }}</td><td class="d"><b>{{ $m($p->valor) }}</b></td></tr>@endforeach
            </table></div>
        </details>

        <details>
            <summary>Pedido <small>({{ count($detalhe['pedidos']) }})</small></summary>
            <div class="conteudo">
                @forelse ($detalhe['pedidos'] as $pd)
                    <div class="sub"><b>Pedido {{ $pd['p']->numero }}</b>@if ($pd['p']->nr_pedido) · compras {{ $pd['p']->nr_pedido }}@endif · {{ $pd['p']->fornecedor_nome }} · emitido {{ $d($pd['p']->data_pedido ?: $pd['p']->emitido_em) }} · condição {{ $pd['p']->cond_pgto ?: '—' }} · total <b>{{ $m($pd['p']->total) }}</b></div>
                    <table><tr><th>Item</th><th class="d">Qtd.</th><th class="d">Unitário</th><th class="d">Total</th></tr>
                    @foreach ($pd['itens'] as $pi)<tr><td>{{ $pi->descricao }}</td><td class="d">{{ $q($pi->quantidade) }} {{ $pi->unidade }}</td><td class="d">{{ $m($pi->vlr_unit) }}</td><td class="d">{{ $m($pi->valor_total) }}</td></tr>@endforeach</table>
                @empty
                    <div class="sub">Nenhum item da nota está ligado a um pedido do módulo.</div>
                @endforelse
            </div>
        </details>

        <details>
            <summary>Solicitação de compra <small>({{ count($detalhe['solicitacoes']) }})</small></summary>
            <div class="conteudo">
                @forelse ($detalhe['solicitacoes'] as $so)
                    <div class="sub"><b>Solicitação {{ $so['s']->numero }}</b> · {{ $so['s']->situacao }} · pedida por {{ $so['s']->usuario ?: '—' }} em {{ $dh($so['s']->created_at) }}@if ($so['s']->data_necessidade) · necessária em {{ $d($so['s']->data_necessidade) }}@endif @if ($so['s']->obs)<br>Obs.: {{ $so['s']->obs }}@endif @if ($so['s']->justificativa)<br>Justificativa: {{ $so['s']->justificativa }}@endif</div>
                    <table><tr><th>Item</th><th class="d">Qtd. pedida</th><th class="d">Atendida</th><th class="d">Valor estimado</th></tr>
                    @foreach ($so['itens'] as $si)<tr><td>{{ $si->descricao }}</td><td class="d">{{ $q($si->quantidade) }} {{ $si->unidade }}</td><td class="d">{{ $q($si->quantidade_atendida) }}</td><td class="d">{{ $m($si->valor_estimado) }}</td></tr>@endforeach</table>
                @empty
                    <div class="sub">Não há solicitação do módulo ligada a esta nota.</div>
                @endforelse
            </div>
        </details>

        <details>
            <summary>Orçamento <small>orçado × pedido × nota</small></summary>
            <div class="conteudo">
                @if ($detalhe['orcamento']['tem'])
                    @php $o = $detalhe['orcamento']; $dif = $o['pedido'] - $o['orcado']; @endphp
                    <table><tr><th>Item</th><th class="d">Orçado</th><th class="d">Pedido</th><th class="d">Nota</th></tr>
                    @foreach ($o['linhas'] as $l)<tr><td>{{ $l['descricao'] }}@if ($l['fora']) <span class="fora">· fora do pedido</span>@endif</td><td class="d">{{ $l['orcado'] !== null ? $m($l['orcado']) : '—' }}</td><td class="d">{{ $l['pedido'] !== null ? $m($l['pedido']) : '—' }}</td><td class="d">{{ $m($l['nota']) }}</td></tr>@endforeach
                    <tr><td><b>Total</b></td><td class="d"><b>{{ $m($o['orcado']) }}</b></td><td class="d"><b>{{ $m($o['pedido']) }}</b></td><td class="d"><b>{{ $m($o['nota']) }}</b></td></tr></table>
                    <div class="sub">Pedido em relação ao orçado: <span class="{{ $dif > 0.009 ? 'dif-mais' : 'dif-menos' }}">{{ ($dif > 0 ? '+' : '') . $m($dif) }}</span> ({{ $dif > 0.009 ? 'acima do orçamento' : ($dif < -0.009 ? 'abaixo do orçamento' : 'igual ao orçamento') }}).</div>
                @else
                    <div class="sub">Os itens desta nota não têm valor orçado ligado (nota manual, fora do plano ou item fora do pedido).</div>
                @endif
            </div>
        </details>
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
        <div class="decidida {{ $sit }}"><b>{{ $sit === 'APROVADA' ? 'Autorizada' : 'Recusada' }}</b> por {{ $a->decidida_por }} em {{ $dh($a->decidida_em) }} ({{ $a->decidida_via === 'LINK' ? 'pelo link' : 'pelo sistema' }}) · código <b>{{ $a->codigo }}</b>@if ($a->motivo) · motivo: {{ $a->motivo }}@endif</div>
    @elseif ($sit === 'VENCIDA')
        <div class="decidida RECUSADA">O prazo deste pedido venceu em {{ $dh($a->expira_em) }}. Peça uma nova autorização.</div>
    @endif
</div>
@endif
