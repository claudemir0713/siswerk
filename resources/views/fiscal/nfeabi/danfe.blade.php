{{-- DANFE-ABI em retrato, gerado com mPDF: o layout é todo em tabelas (o mPDF não tem flexbox). --}}
@php($t = fn ($x) => trim((string) $x) === '' ? '—' : $x)
<style>
    body { font-family: dejavusanscondensed, sans-serif; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: top; }
    .quadro td { border: .2mm solid #000; padding: .6mm 1.5mm; font-size: 8.5pt; }
    .rotulo { font-size: 6pt; text-transform: uppercase; color: #333; }
    .bloco { margin-bottom: 1.5mm; }
    .titulo td { background-color: #e6e6e6; font-size: 8pt; font-weight: bold; padding: .6mm 1.5mm; border: .2mm solid #000; }
    .lista { border: .2mm solid #000; }
    .lista th { font-size: 6pt; font-weight: normal; text-transform: uppercase; text-align: left; border-bottom: .2mm solid #000; padding: .6mm 1.5mm; }
    .lista td { font-size: 8pt; padding: .6mm 1.5mm; }
</style>

<div class="bloco">
    <table class="quadro">
        <tr>
            <td width="34%">
                <img src="{{ public_path('img/logo-werk.png') }}" style="width:44mm"><br>
                <b style="font-size:9pt">{{ $d['emitente']['nome'] }}</b><br>
                {{ $d['emitente']['fantasia'] }}<br>
                CNPJ {{ $d['emitente']['doc'] }}<br>
                {{ $d['emitente']['endereco'] }}
                @if ($d['emitente']['fone'])<br>Fone {{ $d['emitente']['fone'] }}@endif
            </td>
            <td width="23%" style="text-align:center">
                <b style="font-size:13pt">DANFE-ABI</b><br>
                <span style="font-size:7.5pt">Documento Auxiliar da Nota Fiscal Eletrônica de Alienação de Bens Imóveis</span><br><br>
                Nº {{ $d['numero'] }} &nbsp; Série {{ $d['serie'] }}<br>
                FOLHA 1/{nbpg}
            </td>
            <td width="43%" style="text-align:center">
                <barcode code="{{ $d['chave'] }}" type="C128C" size="0.55" height="1.6" />
                <br><br>
                <div class="rotulo" style="text-align:left">Chave de acesso</div>
                <b style="font-size:8pt">{{ implode(' ', str_split($d['chave'], 4)) }}</b>
            </td>
        </tr>
    </table>
    <table class="quadro">
        <tr>
            <td width="34%"><span class="rotulo">Protocolo de autorização de uso</span><br>{{ $t($d['protocolo']) }}</td>
            <td width="23%"><span class="rotulo">Data e hora de emissão</span><br>{{ $t($d['emissao']) }}</td>
            <td width="23%"><span class="rotulo">Tipo do documento</span><br>{{ $t($d['tipo']) }}</td>
            <td width="20%"><span class="rotulo">Finalidade</span><br>{{ $t($d['finalidade']) }}</td>
        </tr>
    </table>
    <table class="quadro">
        <tr>
            <td width="30%"><span class="rotulo">Modalidade da operação</span><br>{{ $t($d['modalidade']) }}</td>
            <td width="42%"><span class="rotulo">Detalhamento da operação</span><br>{{ $t($d['detalhamento']) }}</td>
            <td width="28%"><span class="rotulo">Natureza da operação</span><br>{{ $t($d['natureza']) }}</td>
        </tr>
    </table>
    <table class="quadro">
        <tr>
            <td width="50%"><span class="rotulo">Tipo do emitente</span><br>{{ $t($d['tipoEmitente']) }}</td>
            <td width="50%"><span class="rotulo">Tipo de pagamento</span><br>—</td>
        </tr>
    </table>
</div>

@foreach (['Transmitentes' => [$d['transmitentes'], 'Proporção transmitida'], 'Adquirentes' => [$d['adquirentes'], 'Percentual de aquisição']] as $titulo => [$lista, $coluna])
    <div class="bloco">
        <table class="titulo"><tr><td>{{ mb_strtoupper($titulo) }}</td></tr></table>
        <table class="lista">
            <thead><tr><th width="4%">Nº</th><th width="17%">CPF/CNPJ</th><th width="40%">Nome / Razão social</th><th width="14%">{{ $coluna }}</th><th width="16%">Contribuinte IBS/CBS</th><th width="9%">Declarante</th></tr></thead>
            @foreach ($lista as $p)
                <tr><td>{{ $p['n'] }}</td><td>{{ $p['doc'] }}</td><td>{{ $p['nome'] }}</td><td>{{ $t($p['proporcao']) }}</td><td>{{ $t($p['contribuinte']) }}</td><td>{{ $t($p['declarante']) }}</td></tr>
            @endforeach
        </table>
    </div>
@endforeach

@php($i = $d['imovel'])
<div class="bloco">
    <table class="titulo"><tr><td>IDENTIFICAÇÃO DO IMÓVEL</td></tr></table>
    <table class="quadro">
        <tr>
            <td><span class="rotulo">Tipo do imóvel</span><br>{{ $t($i['tipo']) }}</td>
            <td><span class="rotulo">Espécie do imóvel</span><br>{{ $t($i['especie']) }}</td>
            <td><span class="rotulo">Enquadramento do imóvel</span><br>{{ $t($i['enquadramento']) }}</td>
            @if ($i['outros'])<td><span class="rotulo">Descrição (outras espécies)</span><br>{{ $i['outros'] }}</td>@endif
        </tr>
    </table>
    <table class="quadro">
        <tr>
            <td width="20%"><span class="rotulo">Matrícula ou transcrição</span><br>{{ $t($i['matricula']) }}</td>
            <td width="40%"><span class="rotulo">Cartório de registro de imóveis</span><br>{{ $t($i['cartorio']) }}</td>
            <td width="20%"><span class="rotulo">CIB</span><br>{{ $t($i['cib']) }}</td>
            <td width="20%"><span class="rotulo">IPTU</span><br>{{ $t($i['iptu']) }}</td>
        </tr>
    </table>
    <table class="quadro"><tr><td><span class="rotulo">Endereço</span><br>{{ $t($i['endereco']) }}</td></tr></table>
</div>

@php($o = $d['operacao'])
<div class="bloco">
    <table class="titulo"><tr><td>INFORMAÇÕES DA OPERAÇÃO</td></tr></table>
    <table class="quadro">
        <tr>
            <td width="22%"><span class="rotulo">Proporção transmitida</span><br>{{ $t($o['proporcao']) }}</td>
            <td width="22%"><span class="rotulo">Valor da operação</span><br><b>{{ $t($o['valor']) }}</b></td>
            <td width="34%"><span class="rotulo">Instrumento</span><br>{{ $t($o['instrumento']) }}</td>
            <td width="22%"><span class="rotulo">Data do instrumento</span><br>{{ $t($o['data']) }}</td>
        </tr>
    </table>
    <table class="quadro">
        <tr>
            <td width="20%"><span class="rotulo">Incorporação / loteamento</span><br>{{ $t($o['incorporacao']) }}</td>
            <td width="20%"><span class="rotulo">CNPJ do empreendimento</span><br>{{ $t($o['cnpjEmpreendimento']) }}</td>
            <td width="20%"><span class="rotulo">CIB da obra</span><br>{{ $t($o['cibObra']) }}</td>
            <td width="20%"><span class="rotulo">CNO</span><br>{{ $t($o['cno']) }}</td>
            <td width="20%"><span class="rotulo">Intermediação / corretagem</span><br>{{ $t($o['intermediacao']) }}</td>
        </tr>
    </table>
</div>

@if ($d['parcelas'])
    <div class="bloco">
        <table class="titulo"><tr><td>PAGAMENTO INICIALMENTE PREVISTO</td></tr></table>
        <table class="lista">
            <thead><tr><th width="4%">Nº</th><th width="36%">Tipo de parcelas</th><th width="15%">Quantidade</th><th width="45%">Observações</th></tr></thead>
            @foreach ($d['parcelas'] as $p)
                <tr><td>{{ $p['n'] }}</td><td>{{ $p['tipo'] }}</td><td>{{ $p['quantidade'] }}</td><td>{{ $t($p['obs']) }}</td></tr>
            @endforeach
        </table>
    </div>
@endif

<div class="bloco">
    <table class="titulo"><tr><td>CÁLCULO DO IBS E DA CBS</td></tr></table>
    <table class="quadro"><tr><td><span class="rotulo">CST / cClassTrib</span><br>{{ $d['tributo']['cst'] }} / {{ $d['tributo']['classe'] }}</td></tr></table>
</div>

<div class="bloco" style="page-break-inside:avoid">
    <table class="titulo"><tr><td>DADOS ADICIONAIS</td></tr></table>
    <table class="quadro">
        <tr>
            <td width="24%" style="text-align:center">
                <span class="rotulo">Consulta via QR Code</span><br><br>
                <barcode code="{{ $d['qrCode'] }}" type="QR" size="1.2" error="M" disableborder="1" /><br>
                <span style="font-size:6.5pt">Consulte pela chave de acesso em:<br>{{ $d['urlChave'] }}</span>
            </td>
            <td width="48%" style="height:40mm">
                <span class="rotulo">Informações complementares</span><br>
                @if ($d['ambiente'] === 2)<b>EMITIDA EM AMBIENTE DE HOMOLOGAÇÃO – SEM VALOR FISCAL</b><br>@endif
                {!! nl2br(e($d['complementares'])) !!}
            </td>
            <td width="28%"><span class="rotulo">Reservado ao Fisco</span><br>{{ $d['fisco'] }}</td>
        </tr>
    </table>
</div>
