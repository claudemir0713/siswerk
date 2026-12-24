<style>
    body { font-family: Arial, Helvetica, sans-serif; color: #111; font-size: 9pt; }
    table { width: 100%; border-collapse: collapse; }
    td, th { border: 0.3mm solid #333; padding: 1mm 1.6mm; vertical-align: top; }
    th { background-color: #e8ebf0; font-size: 7pt; text-transform: uppercase; text-align: left; }
    .r { font-size: 6pt; text-transform: uppercase; color: #444; }
    .v { font-size: 8.5pt; font-weight: bold; }
    .t { background-color: #dfe4ea; font-weight: bold; font-size: 7.5pt; text-transform: uppercase; padding: 1mm 1.6mm; border: 0.3mm solid #333; }
    .dir { text-align: right; }
    .chave { font-family: monospace; font-size: 9pt; letter-spacing: 0.5pt; }
    .grande { font-size: 11pt; }
    .aviso { padding: 1.2mm 2mm; background-color: #fff8e1; border: 0.3mm solid #f5d98a; font-size: 7.5pt; margin-bottom: 2mm; }
    .esp { height: 2mm; }
</style>

<div class="aviso">Visualização gerada a partir do XML para conferir os dados. Não substitui o DANFE oficial nem a consulta na Receita.</div>
<table>
<tr>
    <td style="width:46%"><div class="r">Emitente</div><div class="v grande">{{ $d['emitente']['nome'] }}</div>
        <div>{{ $d['emitente']['fantasia'] }}</div><div>{{ $d['emitente']['endereco'] }}</div></td>
    <td style="width:20%"><div class="v grande">DANFE</div><div>Documento Auxiliar da NF-e</div><div>{{ $d['tipo'] === '0' ? '0 – Entrada' : '1 – Saída' }}</div>
        <div><b>Nº {{ $d['numero'] }}</b> · Série {{ $d['serie'] }}</div></td>
    <td><div class="r">Chave de acesso</div><div class="v chave">{{ $d['chave_fmt'] }}</div>
        <div class="r" style="margin-top:1mm">Protocolo de autorização</div><div class="v">{{ $d['protocolo'] ?: '—' }}</div></td>
</tr>
<tr><td colspan="2"><div class="r">Natureza da operação</div><div class="v">{{ $d['natureza'] }}</div></td><td><div class="r">Emissão / Saída</div><div class="v">{{ $d['emissao'] }}{{ $d['saida'] ? ' / ' . $d['saida'] : '' }}</div></td></tr>
<tr><td><div class="r">CNPJ / CPF do emitente</div><div class="v">{{ $d['emitente']['doc'] }}</div></td><td><div class="r">Inscrição estadual</div><div class="v">{{ $d['emitente']['ie'] ?: '—' }}</div></td><td><div class="r">Telefone</div><div class="v">{{ $d['emitente']['fone'] ?: '—' }}</div></td></tr>
</table>

<div class="esp"></div>
<div class="t">Destinatário / remetente</div>
<table>
<tr><td style="width:46%"><div class="r">Nome / razão social</div><div class="v">{{ $d['destinatario']['nome'] ?: '—' }}</div></td><td><div class="r">CNPJ / CPF</div><div class="v">{{ $d['destinatario']['doc'] ?: '—' }}</div></td><td><div class="r">Inscrição estadual</div><div class="v">{{ $d['destinatario']['ie'] ?: '—' }}</div></td></tr>
<tr><td colspan="3"><div class="r">Endereço</div><div class="v">{{ $d['destinatario']['endereco'] ?: '—' }}</div></td></tr>
</table>

<div class="esp"></div>
<div class="t">Cálculo do imposto e totais</div>
<table>
<tr>
    @foreach ([['Base de cálculo ICMS', 'vBC'], ['Valor do ICMS', 'vICMS'], ['Valor do ICMS ST', 'vST'], ['Valor do IPI', 'vIPI'], ['Valor do frete', 'vFrete'], ['Valor do seguro', 'vSeg']] as [$rot, $k])
        <td class="dir"><div class="r">{{ $rot }}</div><div class="v">{{ $d['totais'][$k] }}</div></td>
    @endforeach
</tr>
<tr>
    @foreach ([['Total dos produtos', 'vProd'], ['Desconto', 'vDesc'], ['Outras despesas', 'vOutro']] as [$rot, $k])
        <td class="dir"><div class="r">{{ $rot }}</div><div class="v">{{ $d['totais'][$k] }}</div></td>
    @endforeach
    <td class="dir" colspan="3" style="background-color:#eef6ff"><div class="r">Valor total da nota</div><div class="v grande">{{ $d['totais']['vNF'] }}</div></td>
</tr>
</table>

<div class="esp"></div>
<div class="t">Transportador / volumes</div>
<table>
<tr><td style="width:40%"><div class="r">Transportador</div><div class="v">{{ $d['transporte']['nome'] ?: '—' }}</div></td><td><div class="r">Frete por conta</div><div class="v">{{ $d['transporte']['frete'] }}</div></td><td><div class="r">Placa</div><div class="v">{{ $d['transporte']['placa'] ?: '—' }}</div></td><td><div class="r">Volumes</div><div class="v">{{ $d['transporte']['volumes'] ?: '—' }}</div></td><td><div class="r">Peso bruto / líquido</div><div class="v">{{ $d['transporte']['peso'] ?: '—' }}</div></td></tr>
</table>

<div class="esp"></div>
<div class="t">Dados dos produtos / serviços ({{ count($d['itens']) }})</div>
<table>
<thead><tr><th>#</th><th>Código</th><th>Descrição</th><th>NCM</th><th>CFOP</th><th>Un.</th><th class="dir">Qtd.</th><th class="dir">Vl. unit.</th><th class="dir">Desconto</th><th class="dir">Vl. total</th></tr></thead>
<tbody>
@foreach ($d['itens'] as $i)
<tr><td>{{ $i['n'] }}</td><td>{{ $i['cod'] }}</td><td><b>{{ $i['descricao'] }}</b></td><td>{{ $i['ncm'] }}</td><td>{{ $i['cfop'] }}</td><td>{{ $i['und'] }}</td><td class="dir">{{ $i['qtd'] }}</td><td class="dir">{{ $i['unit'] }}</td><td class="dir">{{ $i['desc'] }}</td><td class="dir"><b>{{ $i['total'] }}</b></td></tr>
@endforeach
</tbody>
</table>

<div class="esp"></div>
<div class="t">Fatura / duplicatas</div>
<table>
<thead><tr><th>Número</th><th>Vencimento</th><th class="dir">Valor</th></tr></thead>
<tbody>
@forelse ($d['duplicatas'] as $p)
<tr><td>{{ $p['numero'] }}</td><td>{{ $p['venc'] }}</td><td class="dir"><b>{{ $p['valor'] }}</b></td></tr>
@empty
<tr><td colspan="3">Sem duplicatas informadas no XML (à vista ou sem cobrança).</td></tr>
@endforelse
</tbody>
</table>

<div class="esp"></div>
<div class="t">Dados adicionais</div>
<table><tr><td style="white-space:pre-wrap">{{ $d['adicionais'] ?: '—' }}</td></tr></table>
