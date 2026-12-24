<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#1d4ed8">
<title>Cotação de preços{{ !empty($empresa) ? ' - ' . ($empresa->fantasia ?? $empresa->razao ?? '') : '' }}</title>
<meta property="og:type" content="website">
<meta property="og:title" content="Cotação de preços{{ !empty($empresa) ? ' - ' . ($empresa->fantasia ?? $empresa->razao ?? '') : '' }}">
<meta property="og:description" content="Informe o preço unitário de cada item em poucos minutos.">
<meta property="og:image" content="{{ asset('img/cotacao-og.png') }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<link rel="icon" href="{{ asset('img/favicon.png') }}">
<style>
* { box-sizing: border-box; }
:root { --az: #2563eb; --az2: #1d4ed8; --tx: #1e293b; --mu: #64748b; --bd: #e6ebf3; --vd: #16a34a; --vdbg: #ecfdf3; }
body { margin: 0; font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f1f5fb; color: var(--tx); -webkit-font-smoothing: antialiased; }
.w { max-width: 780px; margin: 0 auto; padding: 14px 14px 120px; }
.hero { position: relative; overflow: hidden; background: linear-gradient(135deg, #0f3f94 0%, #1d4ed8 58%, #3b82f6 100%); color: #fff; border-radius: 20px; padding: 24px 24px 22px; margin-bottom: 14px; box-shadow: 0 14px 32px rgba(29, 78, 216, .25); }
.hero::after { content: ''; position: absolute; right: -50px; top: -60px; width: 220px; height: 220px; border-radius: 50%; background: rgba(255, 255, 255, .09); }
.hero::before { content: ''; position: absolute; right: 60px; bottom: -90px; width: 180px; height: 180px; border-radius: 50%; background: rgba(255, 255, 255, .06); }
.hero .sel { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; background: rgba(255, 255, 255, .16); padding: 5px 11px; border-radius: 20px; margin-bottom: 12px; }
.hero h1 { position: relative; z-index: 1; margin: 0; font-size: 23px; line-height: 1.2; font-weight: 800; letter-spacing: -.01em; }
.chips { position: relative; z-index: 1; display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.chip { font-size: 12.5px; font-weight: 600; background: rgba(255, 255, 255, .15); border: 1px solid rgba(255, 255, 255, .2); padding: 5px 11px; border-radius: 20px; }
.card { background: #fff; border: 1px solid var(--bd); border-radius: 18px; box-shadow: 0 2px 12px rgba(20, 40, 80, .05); padding: 20px; margin-bottom: 14px; }
.hi { display: flex; gap: 14px; align-items: flex-start; }
.hi .av { flex: none; width: 44px; height: 44px; border-radius: 14px; background: #e8f0fe; color: var(--az); display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 18px; }
.hi p { margin: 0; font-size: 15px; line-height: 1.5; color: #334155; }
.hi b { color: var(--tx); }
.prog { margin-top: 16px; }
.prog .tx { display: flex; justify-content: space-between; font-size: 12.5px; font-weight: 600; color: var(--mu); margin-bottom: 7px; }
.prog .tr { height: 8px; background: #e8eef7; border-radius: 8px; overflow: hidden; }
.prog .tr i { display: block; height: 100%; width: 0; background: linear-gradient(90deg, #3b82f6, var(--vd)); border-radius: 8px; transition: width .25s; }
.it { display: grid; grid-template-columns: 34px 1fr auto; gap: 14px; align-items: center; padding: 16px 0; border-bottom: 1px solid #eef2f7; }
.it:first-child { padding-top: 4px; }
.it:last-child { border-bottom: 0; padding-bottom: 4px; }
.it .n { width: 34px; height: 34px; border-radius: 50%; background: #e8f0fe; color: var(--az); font-weight: 800; font-size: 14px; display: flex; align-items: center; justify-content: center; transition: background .2s, color .2s; }
.it.ok .n { background: var(--vd); color: #fff; }
.it .d { font-weight: 700; font-size: 15px; line-height: 1.3; }
.it .q { display: inline-block; margin-top: 5px; font-size: 12.5px; font-weight: 600; color: var(--mu); background: #f1f5f9; padding: 2px 9px; border-radius: 20px; }
.it .sub { display: block; margin-top: 6px; font-size: 12.5px; color: var(--vd); font-weight: 600; min-height: 16px; }
.pr { position: relative; width: 168px; }
.pr span { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); font-size: 13px; font-weight: 700; color: var(--mu); pointer-events: none; }
.pr input { width: 100%; height: 52px; text-align: right; font-size: 18px; font-weight: 700; padding: 0 14px 0 40px; border: 1.5px solid #d8e0ec; border-radius: 14px; background: #fbfcfe; color: var(--tx); transition: border-color .15s, box-shadow .15s, background .15s; }
.pr input::placeholder { color: #b7c2d3; font-weight: 500; }
.pr input:hover { border-color: #b9c8e0; }
.pr input:focus { outline: none; border-color: var(--az); background: #fff; box-shadow: 0 0 0 4px rgba(37, 99, 235, .14); }
.it.ok .pr input { background: var(--vdbg); border-color: #86d9a6; color: #166534; }
.fim { text-align: center; padding: 34px 20px; }
.fim-i { width: 64px; height: 64px; border-radius: 50%; background: var(--vdbg); color: var(--vd); font-size: 32px; font-weight: 800; display: flex; align-items: center; justify-content: center; margin: 0 auto 14px; }
.fim h2 { margin: 0 0 8px; font-size: 20px; }
.fim p { margin: 0 0 18px; color: #475569; line-height: 1.5; }
.fim-r { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; margin: 0 0 20px; }
.fim-r div { background: #f4f7fc; border: 1px solid var(--bd); border-radius: 14px; padding: 10px 18px; min-width: 120px; }
.fim-r small { display: block; font-size: 11.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--mu); font-weight: 700; }
.fim-r b { font-size: 17px; color: var(--tx); }
.fim-s { margin-top: 12px; font-size: 12.5px; color: var(--mu); }
.fim-b { border: 1.5px solid #cdd9ea; background: #fff; color: var(--az); border-radius: 12px; padding: 11px 18px; font-weight: 700; cursor: pointer; font-family: inherit; }
.fim-b:hover { background: #f0f6ff; }
.nc-b { display: block; width: 100%; margin-top: 16px; padding: 13px; border: 1.5px dashed #e2b4b4; border-radius: 14px; background: #fff7f7; color: #b42318; font-weight: 700; font-size: 14.5px; cursor: pointer; font-family: inherit; }
.nc-b i { font-style: normal; margin-right: 6px; }
.nc-b:hover { background: #fdecec; border-color: #d46a6a; }
.msg.av { background: #fffbeb; color: #7a4a05; border: 1px solid #f3dfa2; }
.card .msg.av#avImp { margin: 12px 0 0; padding: 9px 12px; font-size: 13px; border-radius: 10px; }
.nota-fr { margin-top: 12px; font-size: 12.5px; color: #475569; background: #f1f6ff; border-radius: 10px; padding: 9px 12px; line-height: 1.45; }
.imp-t { font-weight: 800; font-size: 15px; margin-bottom: 12px; color: var(--tx); }
.imp-t span { font-size: 11px; font-weight: 700; color: #b45309; background: #fef3c7; border-radius: 20px; padding: 2px 9px; margin-left: 6px; vertical-align: middle; }
.imp-o { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.imp-o label { cursor: pointer; margin: 0; }
.imp-o input { position: absolute; opacity: 0; pointer-events: none; }
.imp-o span { display: block; border: 1.5px solid #d8e0ec; border-radius: 14px; padding: 12px 14px; transition: all .15s; }
.imp-o b { display: block; font-size: 15px; color: var(--tx); }
.imp-o small { display: block; font-size: 12.5px; color: var(--mu); margin-top: 2px; }
.imp-o input:checked + span { border-color: var(--az); background: #eaf2ff; box-shadow: 0 0 0 3px rgba(37, 99, 235, .14); }
.imp-o input:focus-visible + span { box-shadow: 0 0 0 4px rgba(37, 99, 235, .3); }
@media (max-width: 480px) { .imp-o { grid-template-columns: 1fr; } }
.f label { display: block; font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--mu); margin: 14px 0 6px; }
.f label:first-child { margin-top: 0; }
.f input[type=text], .f textarea { width: 100%; font-size: 16px; font-family: inherit; padding: 13px 14px; border: 1.5px solid #d8e0ec; border-radius: 14px; background: #fbfcfe; color: var(--tx); transition: border-color .15s, box-shadow .15s; }
.f input[type=text]:focus, .f textarea:focus { outline: none; border-color: var(--az); background: #fff; box-shadow: 0 0 0 4px rgba(37, 99, 235, .14); }
.f textarea { resize: vertical; min-height: 84px; }
.bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 20; background: rgba(255, 255, 255, .96); backdrop-filter: blur(8px); border-top: 1px solid var(--bd); box-shadow: 0 -8px 24px rgba(20, 40, 80, .08); padding: 12px 14px calc(12px + env(safe-area-inset-bottom)); }
.bar .in { max-width: 780px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 14px; }
.bar .tt { font-size: 12.5px; color: var(--mu); line-height: 1.3; }
.bar .tt b { display: block; font-size: 20px; color: var(--tx); font-weight: 800; }
.bar button { flex: none; height: 52px; padding: 0 30px; font-size: 16px; font-weight: 700; color: #fff; background: linear-gradient(135deg, #1d4ed8, #2f7bf0); border: 0; border-radius: 14px; cursor: pointer; box-shadow: 0 8px 18px rgba(29, 78, 216, .3); transition: transform .1s, opacity .15s; }
.bar button:active { transform: scale(.98); }
.bar button:disabled { opacity: .6; cursor: default; }
.msg { border-radius: 14px; padding: 14px 16px; margin-bottom: 14px; font-size: 14.5px; line-height: 1.45; }
.msg.ok { background: var(--vdbg); color: #14663a; border: 1px solid #b7e6c9; }
.msg.er { background: #fdecec; color: #a32020; border: 1px solid #f5c2c2; }
.vazio { text-align: center; padding: 34px 20px; }
.vazio h2 { margin: 0 0 8px; font-size: 20px; }
.vazio p { margin: 0; color: var(--mu); }
@media (max-width: 560px) {
    .hero { padding: 20px 18px; border-radius: 18px; } .hero h1 { font-size: 20px; }
    .it { grid-template-columns: 30px 1fr; row-gap: 10px; column-gap: 12px; }
    .it .n { width: 30px; height: 30px; font-size: 13px; }
    .pr { grid-column: 1 / -1; width: 100%; }
    .bar .in { gap: 10px; } .bar button { padding: 0 22px; }
}
</style>
</head>
<body>
<div class="w">
@if($erro)
    <div class="hero"><div class="sel">Cotação</div><h1>Não foi possível abrir</h1></div>
    <div class="card vazio"><h2>Link indisponível</h2><p>{{ $erro }}</p></div>
@else
    <div class="hero">
        <div class="sel">Pedido de cotação</div>
        <h1>{{ $empresa->razao ?? 'Cotação' }}</h1>
        <div class="chips">
            <span class="chip">Solicitação {{ collect($sols)->pluck('nr_solicitacao')->implode(', ') }}</span>
            @if($obra)<span class="chip">{{ $obra }}</span>@endif
            <span class="chip">{{ count($itens) }} {{ count($itens) == 1 ? 'item' : 'itens' }}</span>
            @if($link->expira_em)<span class="chip">Responder até {{ date('d/m/Y', strtotime($link->expira_em)) }}</span>@endif
        </div>
    </div>
    <div class="card">
        <div class="hi">
            <div class="av">{{ mb_strtoupper(mb_substr(trim((string) $link->fornecedor_nome), 0, 1)) }}</div>
            <p>Olá, <b>{{ $link->fornecedor_nome }}</b>. Informe o <b>preço unitário</b> de cada item. Deixe em branco o que você não fornece.</p>
        </div>
        <div class="prog" id="prog" @if(!empty($recusou) || (!empty($precos) && !session('erro'))) style="display:none" @endif>
            <div class="tx"><span id="pgTx">0 de {{ count($itens) }} itens com preço</span><span id="pgPc">0%</span></div>
            <div class="tr"><i id="pgBar"></i></div>
        </div>
        <div class="msg av" id="avImp" @if(!empty($recusou) || (!empty($precos) && !session('erro'))) style="display:none" @endif>⚠ <b>Importante:</b> se você <b>não informar a CBS/IPI nem o frete</b>, consideraremos que o preço digitado é o <b>valor final que {{ $empresa->fantasia ?? $empresa->razao ?? 'a empresa' }} vai pagar</b>, com impostos e frete já inclusos.</div>
    </div>
    @if(!empty($recusou))
    <div class="card fim" id="fim">
        <div class="fim-i">✓</div>
        <h2>Resposta registrada</h2>
        <p>Você informou que <b>não vai cotar</b> esta solicitação. O comprador já foi avisado.<br>Obrigado pelo retorno!</p>
        <button type="button" id="mudei" class="fim-b">Mudei de ideia, quero cotar</button>
    </div>
    @endif
    @php
        $jaEnviou = empty($recusou) && !empty($precos) && !session('erro');
        $totEnv = 0; $nEnv = 0;
        if ($jaEnviou) { foreach ($itens as $it) { $pv = (float) str_replace(',', '.', str_replace('.', '', (string) ($precos[$it->id] ?? ''))); if ($pv > 0) { $totEnv += $pv * (float) $it->quantidade_saldo; $nEnv++; } } }
        $frTxt = ($frete ?? '') === '' ? '' : (strpos($frete, 'SEM') === 0 ? 'SEM frete' : 'COM frete' . (strlen($frete) > 4 ? ' R$ ' . substr($frete, 4) : ''));
    @endphp
    @if($jaEnviou)
    <div class="card fim" id="fimOk">
        <div class="fim-i">✓</div>
        <h2>Proposta enviada</h2>
        <p>Recebemos os preços de <b>{{ $nEnv }} {{ $nEnv == 1 ? 'item' : 'itens' }}</b>. O comprador já foi avisado.<br>Obrigado!</p>
        <div class="fim-r">
            <div><small>Total da proposta</small><b>R$ {{ number_format($totEnv, 2, ',', '.') }}</b></div>
            @if(!empty($impostos))<div><small>Impostos</small><b>{{ $impostos }} CBS/IPI</b></div>@endif
            @if($frTxt !== '')<div><small>Frete</small><b>{{ $frTxt }}</b></div>@endif
        </div>
        <button type="button" id="corrigir" class="fim-b">Corrigir minha proposta</button>
        <div class="fim-s">Você pode corrigir até {{ $link->expira_em ? date('d/m/Y', strtotime($link->expira_em)) : 'a data limite' }}.</div>
    </div>
    @endif
    @if(session('erro'))<div class="msg er">{{ session('erro') }}</div>@endif
    <form method="post" action="{{ route('cotacaoFornecedor.enviar', ['token' => $token]) }}" id="f" @if(!empty($recusou) || $jaEnviou) style="display:none" @endif>
        @csrf
        <div class="card imp">
            <div class="imp-t">Os preços informados são: <span>obrigatório</span></div>
            @php $impSel = old('impostos', $impostos ?? ''); @endphp
            <div class="imp-o">
                <label><input type="radio" name="impostos" value="COM" required {{ $impSel === 'COM' ? 'checked' : '' }}><span><b>COM CBS/IPI</b><small>o imposto já está incluso no preço</small></span></label>
                <label><input type="radio" name="impostos" value="SEM" required {{ $impSel === 'SEM' ? 'checked' : '' }}><span><b>SEM CBS/IPI</b><small>o imposto será acrescentado</small></span></label>
            </div>
        </div>
        <div class="card imp">
            <div class="imp-t">Tem frete? <span>obrigatório</span></div>
            @php $frSel = old('frete', ($frete ?? '') ? substr($frete, 0, 3) : ''); $frVal = old('frete_valor', strlen($frete ?? '') > 4 ? substr($frete, 4) : ''); @endphp
            <div class="imp-o">
                <label><input type="radio" name="frete" value="COM" required {{ $frSel === 'COM' ? 'checked' : '' }}><span><b>COM frete</b><small>há cobrança de frete (informe o valor abaixo)</small></span></label>
                <label><input type="radio" name="frete" value="SEM" required {{ $frSel === 'SEM' ? 'checked' : '' }}><span><b>SEM frete</b><small>entrega inclusa / sem cobrança</small></span></label>
            </div>
            <div class="nota-fr"><b>Como o frete é tratado:</b> ele será <b>rateado entre os itens</b> da compra (proporcional ao valor de cada um) e passa a fazer parte do <b>custo de cada produto</b>.</div>
            <div class="pr fv" id="fv" style="width:100%;margin-top:12px;{{ $frSel === 'COM' ? '' : 'display:none' }}"><span>R$</span><input type="text" inputmode="decimal" autocomplete="off" name="frete_valor" placeholder="Valor do frete (opcional)" value="{{ $frVal }}" style="text-align:left;padding-left:40px;font-size:16px"></div>
        </div>
        <div class="card">
            @foreach($itens as $i => $it)
                <div class="it" data-q="{{ (float) $it->quantidade_saldo }}">
                    <div class="n">{{ $i + 1 }}</div>
                    <div>
                        <div class="d">{{ $it->descricao }}</div>
                        <span class="q">{{ rtrim(rtrim(number_format((float) $it->quantidade_saldo, 3, ',', '.'), '0'), ',') }} {{ $it->und }}</span>
                        <span class="sub"></span>
                    </div>
                    <div class="pr"><span>R$</span><input type="text" inputmode="decimal" autocomplete="off" name="p[{{ $it->id }}]" placeholder="0,00" value="{{ old('p.'.$it->id, $precos[$it->id] ?? '') }}"></div>
                </div>
            @endforeach
        </div>
        <div class="card f">
            <label for="prazo">Prazo de entrega</label><input type="text" id="prazo" name="prazo" maxlength="100" placeholder="Ex.: 5 dias úteis" value="{{ old('prazo', $link->prazo_entrega) }}">
            <label for="cond">Condição de pagamento</label><input type="text" id="cond" name="cond" maxlength="100" placeholder="Ex.: 28 dias" value="{{ old('cond', $link->cond_pagamento) }}">
            <label for="obs">Observações</label><textarea id="obs" name="obs" rows="3" maxlength="500">{{ old('obs', $obsTxt ?? '') }}</textarea>
            <input type="hidden" name="nao_cota" id="nc" value="0">
            <button type="button" id="naoCota" class="nc-b"><i>✕</i> Não vou cotar esta solicitação</button>
        </div>
        <div class="bar"><div class="in">
            <div class="tt">Total da sua proposta<b id="tot">R$ 0,00</b></div>
            <button type="submit" id="b">Enviar proposta</button>
        </div></div>
    </form>
    <script src="{{ asset('js/sweetalert2.all.min.js') }}"></script>
    <script>
    (function () {
        var form = document.getElementById('f'), linhas = [].slice.call(document.querySelectorAll('.it')), N = linhas.length;
        function num(v) {
            v = String(v || '').trim();
            if (v.indexOf(',') < 0 && /^\d+\.\d{1,2}$/.test(v)) return parseFloat(v);
            v = parseFloat(v.replace(/\./g, '').replace(',', '.'));
            return isNaN(v) ? 0 : v;
        }
        function brl(x) { return x.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
        function atualiza() {
            var feitos = 0, total = 0;
            linhas.forEach(function (l) {
                var p = num(l.querySelector('input').value), q = parseFloat(l.getAttribute('data-q')) || 0, sub = l.querySelector('.sub');
                l.classList.toggle('ok', p > 0);
                sub.textContent = p > 0 ? 'Subtotal R$ ' + brl(p * q) : '';
                if (p > 0) { feitos++; total += p * q; }
            });
            document.getElementById('pgTx').textContent = feitos + ' de ' + N + (N === 1 ? ' item com preço' : ' itens com preço');
            var pc = N ? Math.round(feitos * 100 / N) : 0;
            document.getElementById('pgPc').textContent = pc + '%';
            document.getElementById('pgBar').style.width = pc + '%';
            document.getElementById('tot').textContent = 'R$ ' + brl(total);
        }
        linhas.forEach(function (l, i) {
            var inp = l.querySelector('input');
            inp.addEventListener('input', atualiza);
            // ao sair do campo, padroniza com duas casas (sem separador de milhar, para o servidor ler igual)
            inp.addEventListener('blur', function () { var v = num(inp.value); inp.value = v > 0 ? v.toFixed(2).replace('.', ',') : ''; atualiza(); });
            inp.addEventListener('focus', function () { setTimeout(function () { try { inp.select(); } catch (e) {} }, 0); });
            inp.addEventListener('keydown', function (e) {
                var k = e.key;
                if (k === 'Enter' || k === 'ArrowDown') { e.preventDefault(); var n = linhas[i + 1]; (n ? n.querySelector('input') : document.getElementById('prazo')).focus(); }
                else if (k === 'ArrowUp' && i > 0) { e.preventDefault(); linhas[i - 1].querySelector('input').focus(); }
            });
        });
        atualiza();
        document.querySelectorAll('input[name=frete]').forEach(function (r) { r.addEventListener('change', function () { document.getElementById('fv').style.display = this.value === 'COM' ? '' : 'none'; }); });
        function abrirForm(idCard) { document.getElementById(idCard).style.display = 'none'; document.getElementById('prog').style.display = ''; document.getElementById('avImp').style.display = ''; form.style.display = ''; window.scrollTo(0, 0); }
        var corrigir = document.getElementById('corrigir');
        if (corrigir) corrigir.addEventListener('click', function () { abrirForm('fimOk'); });
        var mudei = document.getElementById('mudei');
        if (mudei) mudei.addEventListener('click', function () { abrirForm('fim'); });
        function aviso(t, msg, foco) { Swal.fire({ type: 'warning', icon: 'warning', title: t, text: msg, confirmButtonText: 'OK', confirmButtonColor: '#1d4ed8' }).then(function () { if (foco) { try { foco.scrollIntoView({ block: 'center', behavior: 'smooth' }); } catch (e) {} } }); }
        function carregando(t) { Swal.fire({ type: 'info', icon: 'info', title: t, allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } }); }
        var enviando = false;
        document.getElementById('naoCota').addEventListener('click', function () {
            Swal.fire({
                type: 'question', icon: 'question', title: 'Não vai cotar?',
                html: 'O comprador será avisado de que você <b>não vai cotar</b> esta solicitação.<br><small>Se quiser, diga o motivo no campo Observações antes de confirmar.</small>',
                showCancelButton: true, confirmButtonText: 'Sim, não vou cotar', cancelButtonText: 'Voltar', confirmButtonColor: '#b42318'
            }).then(function (r) {
                if (!(r.value || r.isConfirmed)) return;
                document.getElementById('nc').value = '1';
                enviando = true;
                carregando('Enviando...');
                form.submit();
            });
        });
        form.setAttribute('novalidate', 'novalidate');
        form.addEventListener('submit', function (e) {
            if (enviando) return;
            e.preventDefault();
            if (!linhas.some(function (l) { return num(l.querySelector('input').value) > 0; })) { aviso('Informe um preço', 'Preencha o preço de ao menos um item (ou use "Não vou cotar").', linhas[0]); return; }
            if (!form.querySelector('input[name=impostos]:checked')) { aviso('Falta uma informação', 'Informe se os preços são COM ou SEM CBS/IPI.', document.querySelector('.imp')); return; }
            if (!form.querySelector('input[name=frete]:checked')) { aviso('Falta uma informação', 'Informe se tem frete ou não.', document.querySelectorAll('.imp')[1]); return; }
            enviando = true;
            carregando('Enviando proposta...');
            form.submit();
        });
    })();
    </script>
@endif
</div>
</body>
</html>
