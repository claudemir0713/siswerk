@php
    $m = fn ($v) => number_format((float) $v, 2, ',', '.');
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $dt = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '—';
    $n = $nota;
    $doc = $forn ? trim((string) ($forn->Cnpj ?? '')) : '';
@endphp
<style>
    body { font-family: Arial, Helvetica, sans-serif; color: #111; font-size: 9pt; }
    table { width: 100%; border-collapse: collapse; }
    td, th { border: 0.3mm solid #333; padding: 1mm 1.6mm; vertical-align: top; }
    th { background-color: #e8ebf0; font-size: 7pt; text-transform: uppercase; text-align: left; }
    .r { font-size: 6pt; text-transform: uppercase; color: #444; }
    .v { font-size: 8.5pt; font-weight: bold; }
    .t { background-color: #dfe4ea; font-weight: bold; font-size: 7.5pt; text-transform: uppercase; padding: 1mm 1.6mm; border: 0.3mm solid #333; }
    .dir { text-align: right; }
    .grande { font-size: 11pt; }
    .aviso { padding: 1.5mm 2mm; background-color: #fde8e8; border: 0.4mm solid #c0392b; color: #7b1d1d; font-size: 8.5pt; font-weight: bold; margin-bottom: 2mm; text-align: center; }
    .esp { height: 2mm; }
</style>

<div class="aviso">{{ !empty($legado) ? 'NOTA DO CADASTRO ANTIGO — DANFE montado a partir dos dados lançados, sem o XML. ' : 'NOTA LANÇADA MANUALMENTE — sem XML e sem chave de acesso. ' }}Documento interno de conferência, não é DANFE oficial e não substitui a consulta na Receita.</div>

<table>
<tr>
    <td style="width:46%"><div class="r">Fornecedor (emitente)</div><div class="v grande">{{ $n->fornecedor_nome ?: '—' }}</div>
        <div>CNPJ/CPF: {{ $doc ?: '—' }}</div></td>
    <td style="width:24%"><div class="v grande">{{ !empty($legado) ? 'DANFE (CADASTRO ANTIGO)' : 'DANFE MANUAL' }}</div><div>{{ !empty($legado) ? 'Montado dos dados lançados' : 'Lançamento manual' }}</div>
        <div><b>Nº {{ $n->numero }}</b>{{ $n->serie ? ' · Série ' . $n->serie : '' }}</div></td>
    <td><div class="r">Chave de acesso</div><div class="v">{{ !empty($n->chave_acesso) ? $n->chave_acesso : 'Não informada (lançamento manual)' }}</div>
        <div class="r" style="margin-top:1mm">Protocolo de autorização</div><div class="v">—</div></td>
</tr>
<tr><td><div class="r">Destinatário</div><div class="v">{{ $emp->spe_razao ?: $emp->nome }}</div><div>{{ $emp->nome }}{{ $emp->spe_cnpj ? ' · CNPJ ' . $emp->spe_cnpj : '' }}</div></td><td><div class="r">Emissão</div><div class="v">{{ $dt($n->emissao) }}</div></td><td><div class="r">Entrada</div><div class="v">{{ $dt($n->entrada) }}</div></td></tr>
<tr><td colspan="2"><div class="r">Situação</div><div class="v">{{ $n->situacao }}</div></td><td><div class="r">Lançado por</div><div class="v">{{ $n->usuario ?: '—' }}</div></td></tr>
</table>

<div class="esp"></div>
<div class="t">Cálculo dos totais</div>
<table>
<tr>
    <td class="dir"><div class="r">Total dos produtos</div><div class="v">{{ $m($n->valor_produtos) }}</div></td>
    <td class="dir"><div class="r">Frete</div><div class="v">{{ $m($n->frete) }}</div></td>
    <td class="dir"><div class="r">Outras despesas</div><div class="v">{{ $m($n->outras_despesas) }}</div></td>
    <td class="dir"><div class="r">Desconto</div><div class="v">{{ $m($n->desconto) }}</div></td>
    <td class="dir" style="background-color:#eef6ff"><div class="r">Valor total da nota</div><div class="v grande">{{ $m($n->valor_total) }}</div></td>
</tr>
</table>

<div class="esp"></div>
<div class="t">Dados dos produtos / serviços ({{ count($itens) }})</div>
<table>
<thead><tr><th>#</th><th>Descrição</th><th>Un.</th><th class="dir">Qtd.</th><th class="dir">Vl. unit.</th><th class="dir">Desconto</th><th class="dir">Vl. total</th></tr></thead>
<tbody>
@foreach ($itens as $k => $i)
<tr><td>{{ $k + 1 }}</td><td><b>{{ $i->descricao }}</b>{{ $i->fora_pedido ? ' (fora do pedido)' : '' }}</td><td>{{ $i->unidade }}</td><td class="dir">{{ $q($i->quantidade) }}</td><td class="dir">{{ number_format((float) $i->vlr_unit, 4, ',', '.') }}</td><td class="dir">{{ $m($i->desconto) }}</td><td class="dir"><b>{{ $m($i->valor_total) }}</b></td></tr>
@endforeach
</tbody>
</table>

<div class="esp"></div>
<div class="t">Fatura / parcelas</div>
<table>
<thead><tr><th>Parcela</th><th>Vencimento</th><th>Situação</th><th class="dir">Valor</th></tr></thead>
<tbody>
@forelse ($parcelas as $p)
<tr><td>{{ $n->numero }}/{{ $p->ordem }}</td><td>{{ $dt($p->vencimento) }}</td><td>{{ ['PAGA' => 'Paga', 'ABERTA' => 'A pagar', 'CANCELADA' => 'Cancelada'][$p->situacao] ?? ucfirst(mb_strtolower($p->situacao)) }}{{ !empty($p->pago_em) ? ' em ' . $dt($p->pago_em) . (!empty($p->valor_pago) ? ' (R$ ' . $m($p->valor_pago) . ')' : '') : '' }}</td><td class="dir"><b>{{ $m($p->valor) }}</b></td></tr>
@empty
<tr><td colspan="4">Sem parcelas.</td></tr>
@endforelse
</tbody>
</table>

<div class="esp"></div>
<div class="t">Dados adicionais</div>
<table><tr><td>{{ $n->observacao ?: (!empty($legado) ? 'Nota lançada no cadastro antigo de notas fiscais.' : 'Nota lançada manualmente no módulo de Suprimentos.') }}</td></tr></table>
