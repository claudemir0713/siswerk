@php
    $inf = $x->NFe->infNFe;
    $ide = $inf->ide;
    $emit = $inf->emit;
    $dest = $inf->dest;
    $tot = $inf->total->ICMSTot;
    $transp = $inf->transp;
    $prot = $x->protNFe->infProt;
    $chave = preg_replace('/\D/', '', (string) $inf['Id']);

    $t = fn ($v) => trim((string) $v);
    $v = fn ($no, $c = 2) => number_format((float) $no, $c, ',', '.');
    $d = fn ($no, $f = 'd/m/Y') => $t($no) === '' ? '' : \Carbon\Carbon::parse($t($no))->format($f);
    $doc = function ($p) use ($t) {
        $n = $t($p->CNPJ) ?: $t($p->CPF);
        return match (strlen($n)) {
            14 => preg_replace('/^(\d\d)(\d{3})(\d{3})(\d{4})(\d\d)$/', '$1.$2.$3/$4-$5', $n),
            11 => preg_replace('/^(\d{3})(\d{3})(\d{3})(\d\d)$/', '$1.$2.$3-$4', $n),
            default => $n,
        };
    };
    $cep = fn ($no) => preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $t($no));
    $rua = fn ($e) => implode(', ', array_filter([$t($e->xLgr), $t($e->nro), $t($e->xCpl)]));
    $busca = function ($no, string $tag) {
        $achados = $no ? $no->xpath('.//'.$tag) : [];
        return $achados ? (string) $achados[0] : '';
    };
    $fretes = ['0' => '0 - Por conta do remetente', '1' => '1 - Por conta do destinatário', '2' => '2 - Por conta de terceiros', '3' => '3 - Próprio do remetente', '4' => '4 - Próprio do destinatário', '9' => '9 - Sem transporte'];
    $autorizada = in_array($t($prot->cStat ?? ''), ['100', '150'], true);
    $marca = $t($ide->tpAmb) === '2' ? 'SEM VALOR FISCAL' : ($autorizada ? '' : 'NÃO AUTORIZADA');
    $volume = $transp->vol[0] ?? null;
@endphp
<!doctype html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<title>DANFE {{ $t($ide->nNF) }} - {{ $t($emit->xNome) }}</title>
<style>
    body { font-family: arial; font-size: 8.5pt; color: #000; }
    .dn table { width: 100%; border-collapse: collapse; }
    .dn td, .dn th { border: 1px solid #000; padding: 1px 3px; vertical-align: top; }
    .r { font-size: 5.8pt; }
    .val { font-weight: bold; }
    .n { text-align: right; } .c { text-align: center; }
    h2 { font-size: 7pt; margin: 5px 0 1px; }
    .emit strong { font-size: 11pt; }
    .titulo strong { font-size: 15pt; }
    .tipo { border: 1px solid #000; font-size: 13pt; font-weight: bold; }
    .chave { font-weight: bold; font-size: 7.8pt; text-align: center; }
    .itens th { font-size: 5.8pt; }
    .itens td { font-size: 7pt; border-top: 0; border-bottom: 1px dotted #999; }
    .obs { font-size: 7pt; height: 28mm; }
    .corte { border-top: 1px dashed #000; margin: 5px 0; }
</style>
</head>
<body>
<div class="dn">

    <table>
        <colgroup><col style="width:22%"><col style="width:60%"><col style="width:18%"></colgroup>
        <tr><td colspan="2"><span class="r">Recebemos de {{ $t($emit->xNome) }} os produtos e/ou serviços constantes da nota fiscal eletrônica indicada ao lado. Emissão: {{ $d($ide->dhEmi) }} · Valor total: R$ {{ $v($tot->vNF) }} · Destinatário: {{ $t($dest->xNome) }}</span></td>
            <td rowspan="2" class="c"><strong>NF-e<br>Nº {{ $t($ide->nNF) }}<br>Série {{ $t($ide->serie) }}</strong></td></tr>
        <tr style="height:9mm"><td><span class="r">Data de recebimento</span></td><td><span class="r">Identificação e assinatura do recebedor</span></td></tr>
    </table>
    <div class="corte"></div>

    <table>
        <colgroup><col style="width:39%"><col style="width:17%"><col style="width:44%"></colgroup>
        <tr>
            <td class="emit" rowspan="2"><span class="r">Identificação do emitente</span><strong>{{ $t($emit->xNome) }}</strong><br>
                {{ $rua($emit->enderEmit) }}<br>{{ $t($emit->enderEmit->xBairro) }} · CEP {{ $cep($emit->enderEmit->CEP) }}<br>{{ $t($emit->enderEmit->xMun) }} / {{ $t($emit->enderEmit->UF) }}@if ($t($emit->enderEmit->fone)) · Fone {{ $t($emit->enderEmit->fone) }}@endif</td>
            <td class="c titulo" rowspan="2"><strong>DANFE</strong><br>Documento Auxiliar da Nota Fiscal Eletrônica<br><br>0 - Entrada<br>1 - Saída <span class="tipo">{{ $t($ide->tpNF) }}</span><br><br><b>Nº {{ $t($ide->nNF) }}<br>Série {{ $t($ide->serie) }}</b></td>
            <td class="codigo"><barcode code="{{ $chave }}" type="C128C" height="0.9" size="0.75" /></td>
        </tr>
        <tr><td><span class="r">Chave de acesso</span><div class="chave">{{ trim(chunk_split($chave, 4, ' ')) }}</div>
            <div class="c" style="margin-top:4px">Consulta de autenticidade no portal nacional da NF-e<br>www.nfe.fazenda.gov.br/portal ou no site da Sefaz autorizadora</div></td></tr>
    </table>
    <table>
        <colgroup><col style="width:56%"><col style="width:44%"></colgroup>
        <tr><td><span class="r">Natureza da operação</span><br><span class="val">{{ $t($ide->natOp) }}</span></td>
            <td><span class="r">Protocolo de autorização de uso</span><br><span class="val c">{{ $t($prot->nProt ?? '') }} {{ $d($prot->dhRecbto ?? '', 'd/m/Y H:i:s') }}</span></td></tr>
    </table>
    <table><tr><td><span class="r">Inscrição estadual</span><br><span class="val">{{ $t($emit->IE) }}</span></td>
        <td><span class="r">Inscrição estadual do subst. tributário</span><br><span class="val">{{ $t($emit->IEST) }}</span></td>
        <td><span class="r">CNPJ</span><br><span class="val">{{ $doc($emit) }}</span></td></tr></table>

    <h2>Destinatário / remetente</h2>
    <table>
        <colgroup><col style="width:44%"><col style="width:20%"><col style="width:6%"><col style="width:16%"><col style="width:14%"></colgroup>
        <tr><td colspan="3"><span class="r">Nome / razão social</span><br><span class="val">{{ $t($dest->xNome) }}</span></td>
            <td><span class="r">CNPJ / CPF</span><br><span class="val">{{ $doc($dest) }}</span></td>
            <td><span class="r">Data da emissão</span><br><span class="val c">{{ $d($ide->dhEmi) }}</span></td></tr>
        <tr><td><span class="r">Endereço</span><br><span class="val">{{ $rua($dest->enderDest) }}</span></td>
            <td colspan="2"><span class="r">Bairro / distrito</span><br><span class="val">{{ $t($dest->enderDest->xBairro) }}</span></td>
            <td><span class="r">CEP</span><br><span class="val">{{ $cep($dest->enderDest->CEP) }}</span></td>
            <td><span class="r">Data da saída/entrada</span><br><span class="val c">{{ $d($ide->dhSaiEnt) }}</span></td></tr>
        <tr><td><span class="r">Município</span><br><span class="val">{{ $t($dest->enderDest->xMun) }}</span></td>
            <td><span class="r">Fone / fax</span><br><span class="val">{{ $t($dest->enderDest->fone) }}</span></td>
            <td><span class="r">UF</span><br><span class="val">{{ $t($dest->enderDest->UF) }}</span></td>
            <td><span class="r">Inscrição estadual</span><br><span class="val">{{ $t($dest->IE) }}</span></td>
            <td><span class="r">Hora da saída</span><br><span class="val c">{{ $d($ide->dhSaiEnt, 'H:i:s') }}</span></td></tr>
    </table>

    @if (isset($inf->cobr))
        <h2>Fatura / duplicatas</h2>
        <table>
            @if (isset($inf->cobr->fat))<tr><td colspan="6"><span class="r">Fatura</span><br><span class="val">Nº {{ $t($inf->cobr->fat->nFat) }} · original {{ $v($inf->cobr->fat->vOrig) }} · desconto {{ $v($inf->cobr->fat->vDesc) }} · líquido {{ $v($inf->cobr->fat->vLiq) }}</span></td></tr>@endif
            @php $dups = []; foreach ($inf->cobr->dup ?? [] as $dup) { $dups[] = $dup; } @endphp
            @foreach (array_chunk($dups, 6) as $linha)
                <tr>@foreach ($linha as $dup)<td><span class="r">{{ $t($dup->nDup) }} · {{ $d($dup->dVenc) }}</span><br><span class="val n">{{ $v($dup->vDup) }}</span></td>@endforeach
                    @for ($i = count($linha); $i < 6; $i++)<td></td>@endfor</tr>
            @endforeach
        </table>
    @endif

    <h2>Cálculo do imposto</h2>
    @php
        $linhasImposto = [
            ['Base de cálculo do ICMS' => $tot->vBC, 'Valor do ICMS' => $tot->vICMS, 'Base de cálculo ICMS ST' => $tot->vBCST, 'Valor do ICMS ST' => $tot->vST, 'Valor do PIS' => $tot->vPIS, 'Valor total dos produtos' => $tot->vProd],
            ['Valor do frete' => $tot->vFrete, 'Valor do seguro' => $tot->vSeg, 'Desconto' => $tot->vDesc, 'Outras despesas' => $tot->vOutro, 'Valor do IPI' => $tot->vIPI, 'Valor da COFINS' => $tot->vCOFINS],
        ];
        $ibs = $inf->total->IBSCBSTot ?? null;
    @endphp
    <table>
        @foreach ($linhasImposto as $linha)
            <tr>@foreach ($linha as $rotulo => $valor)<td><span class="r">{{ $rotulo }}</span><br><span class="val n">{{ $v($valor) }}</span></td>@endforeach</tr>
        @endforeach
        <tr><td colspan="2"><span class="r">Base de cálculo IBS/CBS</span><br><span class="val n">{{ $ibs ? $v($ibs->vBCIBSCBS) : '' }}</span></td>
            <td><span class="r">Valor do IBS</span><br><span class="val n">{{ $ibs ? $v($busca($ibs->gIBS, 'vIBS')) : '' }}</span></td>
            <td><span class="r">Valor da CBS</span><br><span class="val n">{{ $ibs ? $v($busca($ibs->gCBS, 'vCBS')) : '' }}</span></td>
            <td colspan="2"><span class="r">Valor total da nota</span><br><span class="val n" style="font-size:11pt">{{ $v($tot->vNF) }}</span></td></tr>
    </table>

    <h2>Transportador / volumes transportados</h2>
    <table>
        <colgroup><col style="width:32%"><col style="width:20%"><col style="width:12%"><col style="width:12%"><col style="width:5%"><col style="width:19%"></colgroup>
        <tr><td><span class="r">Nome / razão social</span><br><span class="val">{{ $t($transp->transporta->xNome ?? '') }}</span></td>
            <td><span class="r">Frete por conta</span><br><span class="val">{{ $fretes[$t($transp->modFrete)] ?? $t($transp->modFrete) }}</span></td>
            <td><span class="r">Código ANTT</span><br><span class="val">{{ $t($transp->veicTransp->RNTC ?? '') }}</span></td>
            <td><span class="r">Placa do veículo</span><br><span class="val">{{ $t($transp->veicTransp->placa ?? '') }}</span></td>
            <td><span class="r">UF</span><br><span class="val">{{ $t($transp->veicTransp->UF ?? '') }}</span></td>
            <td><span class="r">CNPJ / CPF</span><br><span class="val">{{ isset($transp->transporta) ? $doc($transp->transporta) : '' }}</span></td></tr>
        <tr><td><span class="r">Endereço</span><br><span class="val">{{ $t($transp->transporta->xEnder ?? '') }}</span></td>
            <td colspan="3"><span class="r">Município</span><br><span class="val">{{ $t($transp->transporta->xMun ?? '') }}</span></td>
            <td><span class="r">UF</span><br><span class="val">{{ $t($transp->transporta->UF ?? '') }}</span></td>
            <td><span class="r">Inscrição estadual</span><br><span class="val">{{ $t($transp->transporta->IE ?? '') }}</span></td></tr>
    </table>
    <table><tr>
        @foreach (['Quantidade' => 'qVol', 'Espécie' => 'esp', 'Marca' => 'marca', 'Numeração' => 'nVol', 'Peso bruto' => 'pesoB', 'Peso líquido' => 'pesoL'] as $rotulo => $campo)
            <td><span class="r">{{ $rotulo }}</span><br><span class="val">{{ $volume ? (str_starts_with($campo, 'peso') && $t($volume->{$campo}) !== '' ? $v($volume->{$campo}, 3) : $t($volume->{$campo})) : '' }}</span></td>
        @endforeach
    </tr></table>

    <h2>Dados dos produtos / serviços</h2>
    <table class="itens">
        <colgroup><col style="width:9%"><col style="width:23.5%"><col style="width:7.5%"><col style="width:4.5%"><col style="width:4.5%"><col style="width:4%"><col style="width:7%"><col style="width:7.5%"><col style="width:8%"><col style="width:7.5%"><col style="width:6.5%"><col style="width:5%"><col style="width:5.5%"></colgroup>
        <thead><tr><th>Código</th><th>Descrição do produto / serviço</th><th>NCM/SH</th><th>CST</th><th>CFOP</th><th>Un.</th><th>Quant.</th><th>Valor unit.</th><th>Valor total</th><th>B. cálc. ICMS</th><th>Valor ICMS</th><th>Valor IPI</th><th>% ICMS</th></tr></thead>
        <tbody>
        @foreach ($inf->det as $det)
            @php $p = $det->prod; $icms = $det->imposto->ICMS; @endphp
            <tr>
                <td>{{ $t($p->cProd) }}</td>
                <td>{{ $t($p->xProd) }}@if ($t($det->infAdProd))<br><small>{{ $t($det->infAdProd) }}</small>@endif</td>
                <td class="c">{{ $t($p->NCM) }}</td>
                <td class="c">{{ $busca($icms, 'orig') }}{{ $busca($icms, 'CST') ?: $busca($icms, 'CSOSN') }}</td>
                <td class="c">{{ $t($p->CFOP) }}</td>
                <td class="c">{{ $t($p->uCom) }}</td>
                <td class="n">{{ $v($p->qCom, 4) }}</td>
                <td class="n">{{ $v($p->vUnCom, 4) }}</td>
                <td class="n">{{ $v($p->vProd) }}</td>
                <td class="n">{{ $v($busca($icms, 'vBC')) }}</td>
                <td class="n">{{ $v($busca($icms, 'vICMS')) }}</td>
                <td class="n">{{ $v($busca($det->imposto->IPI, 'vIPI')) }}</td>
                <td class="n">{{ $v($busca($icms, 'pICMS')) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <h2>Dados adicionais</h2>
    <table>
        <colgroup><col style="width:66%"><col style="width:34%"></colgroup>
        <tr><td class="obs"><span class="r">Informações complementares</span>{{ $t($inf->infAdic->infCpl ?? '') }}</td>
            <td class="obs"><span class="r">Reservado ao fisco</span>{{ $t($inf->infAdic->infAdFisco ?? '') }}</td></tr>
    </table>
</div>
</body>
</html>
