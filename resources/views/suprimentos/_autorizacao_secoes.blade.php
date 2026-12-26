@php
    $m = $m ?? fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $d = $d ?? fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '—';
    $dh = $dh ?? fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y H:i') : '—';
    $q = $q ?? fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
@endphp
        <details data-danfe="{{ ($temXml || $semXml) ? $urlDanfe : '' }}">
            <summary>DANFE <small>nota fiscal eletrônica</small></summary>
            <div class="conteudo">
                @if ($temXml)<a class="btn sec" target="_blank" rel="noopener" href="{{ $urlDanfe }}">Abrir o DANFE em outra aba</a> <span class="sub">Chave {{ $n->chave_acesso }}</span>
                @elseif ($semXml)<a class="btn sec" target="_blank" rel="noopener" href="{{ $urlDanfe }}">Abrir o DANFE de conferência em outra aba</a> <span class="sub">{{ !empty($n->legado) ? 'Nota do cadastro antigo' : 'Nota lançada manualmente' }}, sem XML: o DANFE é montado com os dados lançados.</span>
                @else<div class="sub">{{ !empty($ehContrato) ? 'Medição/parcela de contrato: o documento é o contrato do fornecedor (o número da nota fiscal da medição está na descrição do serviço).' : (($n->origem ?? '') === 'TITULO' ? 'Título lançado direto no Financeiro: não tem nota fiscal do Suprimentos. Confira a observação e os dados do lançamento.' : 'Não há DANFE para esta nota.') }}</div>@endif
            </div>
        </details>

        <details>
            <summary>{{ !empty($ehContrato) ? 'Serviço medido' : 'Itens da nota' }} <small>({{ count($detalhe['itens']) }})</small></summary>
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
