{{-- Comprovante (um evento) ou extrato (vários) dos pagamentos de parcela informados; mPDF, layout em tabelas. --}}
@php
    $t = fn ($x) => trim((string) $x) === '' ? '—' : $x;
    $r = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
    $p = fn ($v) => number_format((float) $v, 4, ',', '.').'%';
    $um = $itens->count() === 1;
    $imposto = fn ($i) => $i['ibsUf']['valor'] + $i['ibsMun']['valor'] + $i['cbs']['valor'];
@endphp
<style>
    body { font-family: dejavusanscondensed, sans-serif; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; }
    .quadro td { border: .2mm solid #000; padding: .6mm 1.5mm; font-size: 8.5pt; }
    .rotulo { font-size: 6pt; text-transform: uppercase; color: #333; }
    .bloco { margin-bottom: 1.5mm; }
    .titulo td { background-color: #e6e6e6; font-size: 8pt; font-weight: bold; padding: .6mm 1.5mm; border: .2mm solid #000; }
    .lista { border: .2mm solid #000; }
    .lista th { font-size: 6pt; font-weight: normal; text-transform: uppercase; text-align: left; border-bottom: .2mm solid #000; padding: .6mm 1.2mm; }
    .lista td { font-size: 7.5pt; padding: .6mm 1.2mm; border-bottom: .1mm solid #bbb; }
    .lista .total td { font-weight: bold; border-top: .2mm solid #000; border-bottom: 0; }
    .num, .lista th.num, .lista td.num { text-align: right; }
</style>

<div class="bloco">
    <table class="quadro">
        <tr>
            <td width="34%">
                <img src="{{ public_path('img/logo-werk.png') }}" style="width:40mm"><br>
                <b style="font-size:9pt">{{ $d['emitente']['nome'] }}</b><br>
                CNPJ {{ $d['emitente']['doc'] }}<br>
                {{ $d['emitente']['endereco'] }}
            </td>
            <td width="26%" style="text-align:center">
                <b style="font-size:11pt">{{ mb_strtoupper($titulo) }}</b><br>
                <span style="font-size:7.5pt">Evento 112310 da NF-e ABI</span><br><br>
                NF-e ABI Nº {{ $d['numero'] }} &nbsp; Série {{ $d['serie'] }}
            </td>
            <td width="40%" style="text-align:center">
                <barcode code="{{ $d['chave'] }}" type="C128C" size="0.5" height="1.4" />
                <div class="rotulo" style="text-align:left">Chave de acesso da nota</div>
                <b style="font-size:8pt">{{ implode(' ', str_split($d['chave'], 4)) }}</b>
            </td>
        </tr>
    </table>
</div>

<div class="bloco">
    <table class="titulo"><tr><td>NOTA E IMÓVEL</td></tr></table>
    <table class="quadro">
        <tr>
            <td width="34%"><div class="rotulo">Empreendimento / unidade</div>{{ trim($nota->empreendimento) }} · Unidade {{ $nota->no_apto }}</td>
            <td width="33%"><div class="rotulo">Protocolo de autorização da nota</div>{{ $t($d['protocolo']) }}</td>
            <td width="33%"><div class="rotulo">Valor da operação</div><b>{{ $d['operacao']['valor'] }}</b></td>
        </tr>
        <tr>
            <td colspan="2"><div class="rotulo">Adquirente(s)</div>{{ collect($d['adquirentes'])->map(fn ($a) => $a['nome'].' ('.$a['doc'].')')->implode('; ') }}</td>
            <td><div class="rotulo">Endereço do imóvel</div>{{ $t($d['imovel']['endereco']) }}</td>
        </tr>
    </table>
</div>

@if ($um)
    @php $i = $itens[0]; @endphp
    <div class="bloco">
        <table class="titulo"><tr><td>PAGAMENTO DA PARCELA</td></tr></table>
        <table class="quadro">
            <tr>
                <td width="25%"><div class="rotulo">Parcela</div><b>{{ $i['parcela'] }}</b>@if ($i['obs'])<br><span style="font-size:7pt">{{ $i['obs'] }}</span>@endif</td>
                <td width="25%"><div class="rotulo">Data do pagamento</div>{{ $i['dataPag'] }}</td>
                <td width="25%"><div class="rotulo">Sequência do evento</div>{{ $i['sequencia'] }}</td>
                <td width="25%"><div class="rotulo">Data e hora do evento</div>{{ $i['dhEvento'] }}</td>
            </tr>
            <tr>
                <td><div class="rotulo">Valor principal</div>{{ $r($i['principal']) }}</td>
                <td><div class="rotulo">Acréscimos</div>{{ $r($i['acrescimos']) }}</td>
                <td colspan="2"><div class="rotulo">Valor total da parcela</div><b>{{ $r($i['total']) }}</b></td>
            </tr>
        </table>
    </div>
    <div class="bloco">
        <table class="titulo"><tr><td>CÁLCULO DO IBS E DA CBS</td></tr></table>
        <table class="quadro">
            <tr>
                <td width="25%"><div class="rotulo">CST / cClassTrib</div>{{ $i['cst'] }} / {{ $i['cclass'] }}</td>
                <td width="25%"><div class="rotulo">Valor da operação individual</div>{{ $r($i['operacao']) }}</td>
                <td width="25%"><div class="rotulo">Redutor de ajuste / social</div>{{ $r($i['redAjuste']) }} / {{ $r($i['redSocial']) }}</td>
                <td width="25%"><div class="rotulo">Base de cálculo</div><b>{{ $r($i['bc']) }}</b></td>
            </tr>
        </table>
        <table class="lista" style="margin-top:1mm">
            <tr><th>Tributo</th><th class="num">Alíquota</th><th class="num">Redução</th><th class="num">Alíquota efetiva</th><th class="num">Valor</th></tr>
            @foreach (['IBS estadual' => $i['ibsUf'], 'IBS municipal' => $i['ibsMun'], 'CBS' => $i['cbs']] as $nome => $x)
                <tr><td>{{ $nome }}</td><td class="num">{{ $p($x['aliq']) }}</td><td class="num">{{ $p($x['reducao']) }}</td><td class="num">{{ $p($x['efetiva']) }}</td><td class="num">{{ $r($x['valor']) }}</td></tr>
            @endforeach
            <tr class="total"><td colspan="4">Total de IBS e CBS</td><td class="num">{{ $r($imposto($i)) }}</td></tr>
        </table>
    </div>
    <div class="bloco">
        <table class="titulo"><tr><td>RETORNO DA SEFAZ</td></tr></table>
        <table class="quadro">
            <tr>
                <td width="25%"><div class="rotulo">Protocolo do evento</div><b>{{ $t($i['protocolo']) }}</b></td>
                <td width="25%"><div class="rotulo">Registrado em</div>{{ $t($i['dhRegistro']) }}</td>
                <td width="50%"><div class="rotulo">Situação</div>{{ $t(trim($i['cStat'].' – '.$i['xMotivo'], ' –')) }}</td>
            </tr>
        </table>
    </div>
@else
    <div class="bloco">
        <table class="titulo"><tr><td>PAGAMENTOS INFORMADOS À SEFAZ ({{ $itens->count() }})</td></tr></table>
        <table class="lista">
            <tr>
                <th>Seq.</th><th>Parcela</th><th>Pago em</th><th class="num">Principal</th><th class="num">Acréscimos</th><th class="num">Total</th>
                <th class="num">Base</th><th class="num">IBS + CBS</th><th>Protocolo</th><th>Registrado em</th><th>Retorno</th>
            </tr>
            @foreach ($itens as $i)
                <tr>
                    <td>{{ $i['sequencia'] }}</td><td>{{ $i['parcela'] }}</td><td>{{ $i['dataPag'] }}</td>
                    <td class="num">{{ number_format($i['principal'], 2, ',', '.') }}</td><td class="num">{{ number_format($i['acrescimos'], 2, ',', '.') }}</td>
                    <td class="num">{{ number_format($i['total'], 2, ',', '.') }}</td><td class="num">{{ number_format($i['bc'], 2, ',', '.') }}</td>
                    <td class="num">{{ number_format($imposto($i), 2, ',', '.') }}</td>
                    <td>{{ $t($i['protocolo']) }}</td><td>{{ $t($i['dhRegistro']) }}</td><td>{{ $t($i['cStat']) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="3">Totais</td>
                <td class="num">{{ number_format($itens->sum('principal'), 2, ',', '.') }}</td><td class="num">{{ number_format($itens->sum('acrescimos'), 2, ',', '.') }}</td>
                <td class="num">{{ number_format($itens->sum('total'), 2, ',', '.') }}</td><td class="num">{{ number_format($itens->sum('bc'), 2, ',', '.') }}</td>
                <td class="num">{{ number_format($itens->sum($imposto), 2, ',', '.') }}</td><td colspan="3"></td>
            </tr>
        </table>
        <div style="font-size:7pt;margin-top:1mm">Regime: CST {{ $itens[0]['cst'] }} / cClassTrib {{ $itens[0]['cclass'] }}. Retorno 135 = evento registrado e vinculado à nota; 573 = já constava na SEFAZ.</div>
    </div>
@endif
