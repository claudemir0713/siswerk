<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<meta name="robots" content="noindex">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Enviar cupom fiscal</title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: -apple-system, "Segoe UI", Roboto, Arial, sans-serif; background: #f2f5f9; color: #1b2a3d; }
    .topo { background: linear-gradient(135deg, #0f2a4d, #1d6b8f); color: #fff; padding: 18px 16px 22px; }
    .topo h1 { margin: 0; font-size: 19px; } .topo p { margin: 4px 0 0; font-size: 13px; opacity: .85; }
    .cx { max-width: 480px; margin: -12px auto 24px; padding: 0 12px; }
    .cartao { background: #fff; border-radius: 16px; padding: 16px; box-shadow: 0 4px 18px rgba(15, 42, 77, .08); margin-bottom: 12px; }
    label { display: block; font-size: 11px; font-weight: 800; color: #6b7a8d; text-transform: uppercase; letter-spacing: .3px; margin: 12px 0 5px; }
    label:first-child { margin-top: 0; }
    input[type=text], input[type=date], input[type=tel] { width: 100%; height: 48px; border: 1px solid #cfd8e3; border-radius: 12px; padding: 0 14px; font-size: 17px; background: #fff; color: #1b2a3d; }
    input:focus { outline: 0; border-color: #2f6fed; box-shadow: 0 0 0 3px rgba(47, 111, 237, .18); }
    .foto-bt { display: flex; align-items: center; justify-content: center; gap: 10px; width: 100%; height: 64px; border: 2px dashed #2f6fed; border-radius: 14px; background: #f3f7ff; color: #1f5bd4; font-size: 18px; font-weight: 800; cursor: pointer; }
    .foto-bt svg { width: 28px; height: 28px; }
    #foto { display: none; }
    #prev { display: none; width: 100%; max-height: 260px; object-fit: contain; border-radius: 12px; margin-top: 12px; background: #eef1f5; }
    .leitura { display: none; margin-top: 12px; padding: 11px 13px; border-radius: 12px; font-size: 14px; line-height: 1.4; }
    .leitura.ok { display: block; background: #e3f7ea; color: #15803d; } .leitura.aviso { display: block; background: #fff3e0; color: #b45309; } .leitura.erro { display: block; background: #fde8e8; color: #b91c1c; }
    .leitura b { display: block; font-size: 15px; }
    .env { width: 100%; height: 54px; border: 0; border-radius: 14px; background: #2f6fed; color: #fff; font-size: 18px; font-weight: 800; margin-top: 0; }
    .env:disabled { background: #9db6e8; }
    .msg { display: none; margin-top: 12px; padding: 11px 13px; border-radius: 12px; background: #fde8e8; color: #b91c1c; font-size: 14px; line-height: 1.4; }
    .feito { display: none; text-align: center; padding: 28px 16px; }
    .feito .ico { font-size: 54px; } .feito h2 { margin: 8px 0 4px; } .feito p { color: #5b6b80; margin: 0 0 16px; }
    .feito button { height: 50px; padding: 0 22px; border: 0; border-radius: 12px; background: #2f6fed; color: #fff; font-size: 16px; font-weight: 800; }
    .auto-ocr { background: #fffbe6 !important; border-color: #e0b800 !important; }
    .rec-bt2 { display: none; width: 100%; height: 46px; margin-top: 10px; border: 1px solid #2f6fed; border-radius: 12px; background: #fff; color: #1f5bd4; font-size: 16px; font-weight: 800; }
    #rec { display: none; position: fixed; inset: 0; z-index: 50; background: #0b1220; flex-direction: column; }
    #rec .rec-top { padding: 12px 14px; color: #fff; display: flex; justify-content: space-between; align-items: center; font-size: 14px; }
    #rec .rec-top button { border: 1px solid #fff4; background: #ffffff1a; color: #fff; border-radius: 10px; height: 38px; padding: 0 14px; font-size: 14px; font-weight: 700; }
    #rec .rec-area { flex: 1; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    #recWrap { position: relative; touch-action: none; user-select: none; }
    #recWrap canvas { display: block; }
    #recBox { position: absolute; border: 2px solid #fff; box-shadow: 0 0 0 9999px rgba(0, 0, 0, .55); touch-action: none; cursor: move; }
    #recBox i { position: absolute; width: 30px; height: 30px; background: #2f6fed; border: 3px solid #fff; border-radius: 50%; touch-action: none; }
    #recBox i[data-h=nw] { left: -15px; top: -15px; } #recBox i[data-h=ne] { right: -15px; top: -15px; } #recBox i[data-h=sw] { left: -15px; bottom: -15px; } #recBox i[data-h=se] { right: -15px; bottom: -15px; }
    #rec .rec-bar { display: flex; gap: 10px; padding: 12px 14px 18px; }
    #rec .rec-bar button { flex: 1; height: 52px; border: 0; border-radius: 14px; font-size: 17px; font-weight: 800; background: #e8edf4; color: #1b2a3d; }
    #rec .rec-bar button.p { background: #2f6fed; color: #fff; }
    #qrLive { display: none; position: fixed; inset: 0; z-index: 60; background: #000; }
    #qrLive video { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
    .ql-mira { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; pointer-events: none; }
    .ql-mira i { width: 66vmin; height: 66vmin; border: 3px solid #fff; border-radius: 22px; box-shadow: 0 0 0 9999px rgba(0, 0, 0, .5); transition: border-color .15s; }
    #qrLive.ok .ql-mira i { border-color: #22c55e; }
    .ql-txt { position: absolute; left: 0; right: 0; top: 0; padding: 22px 18px 16px; text-align: center; color: #fff; font-size: 16px; font-weight: 700; line-height: 1.35; background: linear-gradient(#000c, #0000); }
    #qrLive.ok .ql-txt { color: #86efac; font-size: 20px; }
    #qlFechar { position: absolute; left: 16px; right: 16px; bottom: calc(18px + env(safe-area-inset-bottom)); height: 54px; border: 0; border-radius: 14px; background: #ffffffe6; color: #1b2a3d; font-size: 17px; font-weight: 800; }
    .desp { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin: 6px 0 4px; }
    .dp { position: relative; min-height: 52px; padding: 8px 10px; border: 2px solid #d3dce8; border-radius: 14px; background: #fff; color: #17304f; font-size: 14px; font-weight: 700; line-height: 1.2; text-align: center; }
    .dp .ck { display: none; position: absolute; top: 4px; right: 7px; font-size: 13px; }
    .dp.on { border-color: #2f6fed; background: #2f6fed; color: #fff; box-shadow: 0 3px 10px rgba(47, 111, 237, .3); }
    .dp.on .ck { display: block; }
    .desp.erro { outline: 2px solid #e0584f; outline-offset: 4px; border-radius: 12px; }
    .tit { display: flex; gap: 11px; align-items: center; margin-bottom: 12px; }
    .tit .n { flex: 0 0 30px; width: 30px; height: 30px; border-radius: 50%; background: #e6efff; color: #1f5bd4; font-weight: 800; display: flex; align-items: center; justify-content: center; font-size: 15px; }
    .tit b { display: block; font-size: 16px; } .tit small { display: block; color: #6b7a8d; font-size: 12.5px; margin-top: 1px; line-height: 1.3; }
    .tit .amarelo { background: #fffbe6; border: 1px solid #e0b800; border-radius: 4px; padding: 0 4px; font-style: normal; }
    label em { text-transform: none; letter-spacing: 0; font-weight: 600; color: #6b7a8d; font-style: normal; }
    .duas { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; } .duas label { margin-top: 0; } .duas input { min-width: 0; padding: 0 10px; }
    #cnpjMsg { font-size: 12.5px; color: #6b7a8d; margin-top: 4px; min-height: 0; }
    .foto-bt { margin: 0; text-transform: none; letter-spacing: 0; }
    .barra { position: fixed; left: 0; right: 0; bottom: 0; z-index: 20; background: rgba(255, 255, 255, .96); backdrop-filter: blur(6px); border-top: 1px solid #dde5ee; padding: 8px 12px calc(10px + env(safe-area-inset-bottom)); box-shadow: 0 -6px 18px rgba(15, 42, 77, .08); }
    .barra .falta { max-width: 480px; margin: 0 auto 6px; font-size: 13px; color: #8a5a00; text-align: center; min-height: 17px; }
    .barra .falta.ok { color: #15803d; font-weight: 700; }
    .barra .env { display: block; max-width: 480px; margin: 0 auto; }
    body { padding-bottom: 110px; }
    .versao { text-align: center; font-size: 12px; color: #8a97a8; margin: 2px 0 10px; }
    .dica { font-size: 12px; color: #7a8899; text-align: center; margin: 4px 8px 0; }
</style>
</head>
<body>
<div class="topo">
    <h1>Enviar cupom fiscal</h1>
    <p>{{ $ctx['empreendimento'] }}@if (!empty($ctx['rotulo'])) · {{ $ctx['rotulo'] }}@endif</p>
</div>
<div class="cx">
    <div id="form">
        <div class="cartao">
            <div class="tit"><span class="n">1</span><div><b>Foto do cupom</b><small>Tire a foto com o cupom esticado e bem iluminado</small></div></div>
            <label for="foto" class="foto-bt">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                <span id="fotoTxt">Tirar foto do cupom</span>
            </label>
            <input type="file" id="foto" accept="image/*" capture="environment">
            <img id="prev" alt="">
            <button type="button" class="rec-bt2" id="recAbrir">✂ Recortar / girar a foto</button>
            <div class="leitura" id="leitura"></div>
            <div class="leitura" id="ocrMsg" style="display:none"></div>
            <button type="button" class="rec-bt2" id="ocrBt">🧾 Ler de novo o valor e os itens do cupom</button>
            <button type="button" class="rec-bt2" id="qrFoto">📷 Ler o QR Code com a câmera (de perto)</button>
            <input type="file" id="fotoQr" accept="image/*" capture="environment" style="display:none">
        </div>

        <div class="cartao">
            <div class="tit"><span class="n">2</span><div><b>Dados do cupom</b><small>Os campos em <i class="amarelo">amarelo</i> foram preenchidos pela leitura: confira</small></div></div>
            <div class="duas">
                <div><label for="valor">Valor total (R$)</label><input type="text" id="valor" inputmode="decimal" placeholder="0,00" autocomplete="off"></div>
                <div><label for="emissao">Data da compra</label><input type="date" id="emissao" value="{{ date('Y-m-d') }}" max="{{ date('Y-m-d') }}"></div>
            </div>
            <label for="numero">Número do cupom <em>(vem do QR Code; se não ler, digite)</em></label>
            <input type="text" id="numero" inputmode="numeric" maxlength="9" placeholder="Ex.: 85121" autocomplete="off">
        </div>

        <div class="cartao" id="blocoForn">
            <div class="tit"><span class="n">3</span><div><b>Estabelecimento</b><small>Digitando o CNPJ, o nome vem sozinho</small></div></div>
            <label for="cnpj">CNPJ <em>(opcional)</em></label>
            <input type="text" id="cnpj" inputmode="numeric" maxlength="18" placeholder="00.000.000/0000-00" autocomplete="off">
            <div id="cnpjMsg"></div>
            <label for="fornecedor">Nome do estabelecimento</label>
            <input type="text" id="fornecedor" maxlength="150" placeholder="Ex.: Posto Shell, Casa do Parafuso" autocomplete="off">
        </div>

        <div class="cartao">
            <div class="tit"><span class="n">4</span><div><b>O que foi comprado</b><small>Escolha o tipo de despesa e descreva em poucas palavras</small></div></div>
            @if (!empty($ctx['despesas']))
            <label>Tipo de despesa <em>(obrigatório: toque em um)</em></label>
            <div class="desp" id="desp">
                @foreach ($ctx['despesas'] as $d)<button type="button" class="dp" data-id="{{ $d['id'] }}"><span class="ck">✓</span>{{ $d['nome'] }}</button>@endforeach
            </div>
            @endif
            <label for="descricao">Descrição</label>
            <input type="text" id="descricao" maxlength="255" placeholder="Ex.: 20 litros de diesel para o gerador" autocomplete="off">
        </div>

        <div class="cartao">
            <div class="tit"><span class="n">5</span><div><b>Quem comprou</b><small>Para o financeiro saber com quem falar</small></div></div>
            <label for="nome">Seu nome</label>
            <input type="text" id="nome" maxlength="80" placeholder="Quem comprou" autocomplete="name">
            <div class="msg" id="msg"></div>
            <p class="dica">O financeiro confere a foto e lança no sistema.</p>
        </div>

        <div class="barra">
            <div class="falta" id="falta"></div>
            <button type="button" class="env" id="enviar">Enviar cupom</button>
        </div>
    </div>
    <p class="versao">Versão {{ date('d/m/Y H:i', filemtime(__FILE__)) }} · <span id="verCam"></span></p>
    <div class="cartao feito" id="feito">
        <div class="ico">✅</div>
        <h2>Cupom enviado!</h2>
        <p>O financeiro vai conferir e lançar.</p>
        <button type="button" id="outro">Enviar outro cupom</button>
    </div>
</div>
<div id="qrLive">
    <video id="qrVid" playsinline muted autoplay></video>
    <div class="ql-mira"><i></i></div>
    <div class="ql-txt" id="qlTxt">Aponte para o QR Code do cupom, bem de perto e reto.<br>Fecha sozinho quando ler.</div>
    <button type="button" id="qlFechar">Cancelar</button>
</div>
<div id="rec">
    <div class="rec-top"><span id="recDica">Arraste os cantos para deixar só o cupom</span><span style="display:flex;gap:8px"><button type="button" id="recAuto">✨ Sugerir</button><button type="button" id="recGirar">⟳ Girar</button></span></div>
    <div class="rec-area"><div id="recWrap"><canvas id="recCv"></canvas><div id="recBox"><i data-h="nw"></i><i data-h="ne"></i><i data-h="sw"></i><i data-h="se"></i></div></div></div>
    <div class="rec-bar"><button type="button" id="recCancel">Cancelar</button><button type="button" class="p" id="recOk">Usar recorte</button></div>
</div>
<script src="{{ asset('js/vendor/jsQR.js') }}"></script>
<script src="{{ asset('js/vendor/zxing/zxing-reader.iife.js') }}"></script>
<script>
(function () {
    var TOKEN = @json($token), CSRF = document.querySelector('meta[name=csrf-token]').content;
    var $ = function (id) { return document.getElementById(id); };
    var fotoBlob = null, chave = null, lendo = false, base = null, grande = null, grandeRec = null;

    try { $('nome').value = localStorage.getItem('cupom_nome') || ''; } catch (e) {}

    function aviso(t) { var m = $('msg'); m.textContent = t || ''; m.style.display = t ? 'block' : 'none'; if (t) m.scrollIntoView({behavior: 'smooth', block: 'center'}); }
    function leitura(cls, html) { var l = $('leitura'); l.className = 'leitura ' + cls; l.innerHTML = html; }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }

    // reduz a foto (celular tira 8-12 MP): ~1600 px no lado maior, JPEG
    function carregar(file) {
        return new Promise(function (ok, no) {
            var url = URL.createObjectURL(file), img = new Image();
            img.onload = function () { ok({img: img, url: url}); };
            img.onerror = function () { URL.revokeObjectURL(url); no(new Error('foto')); };
            img.src = url;
        });
    }
    function desenhar(img, max) {
        var w = img.naturalWidth || img.width, h = img.naturalHeight || img.height, k = Math.min(1, max / Math.max(w, h));
        var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        return c;
    }
    // ---- leitura do QR Code: leitor nativo do navegador (quando existe) + jsQR em várias escalas, em pedaços da foto e com realce de contraste
    function recorta(src, sx, sy, sw, sh, alvo) {
        var k = Math.min(2, alvo / Math.max(sw, sh)), c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(sw * k)); c.height = Math.max(1, Math.round(sh * k));
        c.getContext('2d').drawImage(src, sx, sy, sw, sh, 0, 0, c.width, c.height);
        return c;
    }
    function realca(d) {   // tons de cinza com contraste esticado (percentis 2 e 98): ajuda com foto escura, lavada ou com sombra
        var h = new Array(256).fill(0), n = d.length / 4, i, v;
        for (i = 0; i < n; i++) { v = Math.round(0.299 * d[i * 4] + 0.587 * d[i * 4 + 1] + 0.114 * d[i * 4 + 2]); d[i * 4] = v; h[v]++; }
        var a = 0, lo = 0, hi = 255, acc = 0;
        for (v = 0; v < 256; v++) { acc += h[v]; if (acc >= n * 0.02) { lo = v; break; } }
        acc = 0; for (v = 255; v >= 0; v--) { acc += h[v]; if (acc >= n * 0.02) { hi = v; break; } }
        var f = hi > lo + 10 ? 255 / (hi - lo) : 1;
        for (i = 0; i < n; i++) { v = Math.max(0, Math.min(255, Math.round((d[i * 4] - lo) * f))); d[i * 4] = d[i * 4 + 1] = d[i * 4 + 2] = v; }
    }
    function nativo(src) {
        if (!('BarcodeDetector' in window)) { return Promise.resolve(null); }
        try {
            return new BarcodeDetector({formats: ['qr_code']}).detect(src).then(function (r) { return r && r.length && r[0].rawValue ? r[0].rawValue : null; }, function () { return null; });
        } catch (e) { return Promise.resolve(null); }
    }
    // ZXing (WebAssembly) é o leitor principal: lê QR denso, torto, de cabeça para baixo e com ruído, o que o jsQR não consegue
    var zxPronto = false;
    function zx(canvas) {
        if (!window.ZXingWASM) { return Promise.resolve(null); }
        if (!zxPronto) { zxPronto = true; try { ZXingWASM.setZXingModuleOverrides({locateFile: function (f, pre) { return /\.wasm$/.test(f) ? '{{ asset('js/vendor/zxing/zxing_reader.wasm') }}' : pre + f; }}); } catch (e) {} }
        try {
            var d = canvas.getContext('2d').getImageData(0, 0, canvas.width, canvas.height);
            return ZXingWASM.readBarcodes(d, {formats: ['QRCode'], tryHarder: true, tryRotate: true, tryInvert: true, tryDownscale: true, maxNumberOfSymbols: 1}).then(function (r) {
                return r && r.length && r[0].text ? String(r[0].text).replace(/^\uFEFF/, '') : null;
            }, function () { return null; });
        } catch (e) { return Promise.resolve(null); }
    }
    function lerQr(src) {   // src: canvas na maior resolução disponível; devolve uma Promise com o texto do QR ou null
        return new Promise(function (ok) {
            var W = src.width, H = src.height, tarefas = [];
            function z(sx, sy, sw, sh, alvo, real) {   // ZXing
                tarefas.push(function () { var c = recorta(src, sx, sy, sw, sh, alvo); if (real) { var x = c.getContext('2d'), d = x.getImageData(0, 0, c.width, c.height); realca(d.data); x.putImageData(d, 0, 0); } return zx(c); });
            }
            function q(sx, sy, sw, sh, alvo, real, inv) {   // jsQR (reserva, se o ZXing não carregar)
                tarefas.push(function () {
                    if (!window.jsQR) { return null; }
                    var c = recorta(src, sx, sy, sw, sh, alvo), d = c.getContext('2d').getImageData(0, 0, c.width, c.height);
                    if (real) { realca(d.data); }
                    var r = jsQR(d.data, c.width, c.height, {inversionAttempts: inv ? 'attemptBoth' : 'dontInvert'});
                    return r && r.data ? r.data : null;
                });
            }
            var grandes = Math.max(W, H) > 1800;
            z(0, 0, W, H, 3000, false);
            if (grandes) { z(0, 0, W, H, 1600, false); }
            z(0, 0, W, H, 2000, true);
            [[0.5, 1500], [0.34, 1200]].forEach(function (cfg) {   // pedaços da foto (o QR fica pequeno no meio de muito texto)
                var fr = cfg[0], tw = Math.round(W * fr), th = Math.round(H * fr), px = Math.max(1, Math.round(tw / 2)), py = Math.max(1, Math.round(th / 2)), y, x;
                [false, true].forEach(function (real) {
                    for (y = 0; y + th <= H + 1; y += py) { for (x = 0; x + tw <= W + 1; x += px) { z(Math.min(x, W - tw), Math.min(y, H - th), tw, th, cfg[1], real); } }
                });
            });
            if (!window.ZXingWASM) {
                [1400, 2200, 1000].forEach(function (a) { q(0, 0, W, H, a, false, true); });
                q(0, 0, W, H, 1400, true, true);
                [[0.5, 1000], [0.34, 900]].forEach(function (cfg) {
                    var fr = cfg[0], tw = Math.round(W * fr), th = Math.round(H * fr), px = Math.max(1, Math.round(tw / 2)), py = Math.max(1, Math.round(th / 2)), y, x;
                    [false, true].forEach(function (real) { for (y = 0; y + th <= H + 1; y += py) { for (x = 0; x + tw <= W + 1; x += px) { q(Math.min(x, W - tw), Math.min(y, H - th), tw, th, cfg[1], real, false); } } });
                });
            }
            var i = 0;
            function passo() {
                if (i >= tarefas.length) { return ok(null); }
                var f = tarefas[i++], r;
                try { r = f(); } catch (e) { r = null; }
                Promise.resolve(r).then(function (v) { if (v) { ok(v); } else if (i % 3 === 0) { setTimeout(passo, 0); } else { passo(); } }, function () { passo(); });
            }
            nativo(src).then(function (r) { if (r) { ok(r); } else { passo(); } });
        });
    }

    // ---- leitura do cupom por OCR: valor total, estabelecimento e itens (tudo é sugestão: o funcionário confere)
    // aceita "114,97", "599.90" e "599 90" (o OCR troca a vírgula por ponto ou espaço); milhar só com ponto
    var DIN = /(^|[^\d,.])(\d{1,3}(?:\.\d{3})+|\d+)[,.\s](\d{2})(?![\d])/g;
    var UNID = '(?:UN|UND|PC|PCT|KG|G|ML|L|M|CX|FD|PAR|SC|LT)';
    function dinheiros(linha) { var r = [], m; DIN.lastIndex = 0; while ((m = DIN.exec(linha))) { r.push(parseFloat(m[2].replace(/\./g, '') + '.' + m[3])); DIN.lastIndex = m.index + m[0].length - 1; } return r; }
    function limpaDesc(d) {
        d = d.replace(/[^A-Za-zÀ-ÿ0-9 %&.,\-\/]/g, ' ').replace(/\s+/g, ' ').trim();                           // tira o lixo do OCR primeiro
        d = d.replace(/^\d{1,3}\s+(?=\S)/, '');                                                               // nº do item (001, 002...)
        for (var k = 0; k < 2 && /^(?=[A-Za-z0-9.\-]*\d)[A-Za-z0-9.\-]{3,14}\s+\S*[A-Za-zÀ-ÿ]{3}/.test(d); k++) { d = d.replace(/^\S+\s+/, ''); }   // código solto ("278545-2 CORTINA")
        d = d.replace(/^(?=[A-Za-z0-9.]*\d)[A-Za-z0-9.]{2,10}-(?=[A-Za-zÀ-ÿ]{3})/, '');                        // código colado ("65146-TENIS" -> "TENIS")
        return d.trim();
    }
    // Um item: linhas da descrição + a linha que traz quantidade/unidade/valores (pode ser a mesma ou a seguinte).
    // Devolve {desc, total}; total só quando há valor depois da quantidade (a quantidade sozinha não é total).
    function itensDoTexto(t) {
        var L = t.split(/\r?\n/), ini = 0, fim = L.length, i, comCab = false;
        for (i = 0; i < L.length; i++) { if (/DESCRI/i.test(L[i]) && /(QTD|QTDE|UN\b|TOTAL|COD)/i.test(L[i])) { ini = i + 1; comCab = true; break; } }
        for (i = ini; i < L.length; i++) { if (/Q[TtDd]{1,2}[DdEe]?\.?\s*TOT|TOTAL\s*DE\s*ITENS|VALOR\s*TOTAL/i.test(L[i])) { fim = i; break; } }
        var out = [], buf = [], reQtd = new RegExp('\\s\\d{1,5}\\s?[,.]\\s?\\d{1,4}\\s*' + UNID + '?\\b', 'i');
        for (i = ini; i < fim; i++) {
            var l = L[i].trim();
            if (!l || /^E\w{1,2}n?\.?\s*\d{6,}/i.test(l) || /\d{10,}/.test(l)) { continue; }                 // linha do código de barras (Ean.)
            var numerada = /^\s*0\d{2}\s+\S/.test(l);
            if (numerada) { buf = []; }                                                                      // novo item numerado: descarta sobra
            if (!comCab && !buf.length && !numerada) { continue; }                                          // sem cabeçalho legível: só começa em linha numerada
            buf.push(l);
            var q = l.search(new RegExp('\\d{1,5}\\s?[,.]\\s?\\d{1,4}\\s*' + UNID + '\\b', 'i')), din = dinheiros(q >= 0 ? l.slice(q) : l);
            var tem = q >= 0 || din.length >= 2;                  // linha com "1,00 UN ..." ou com dois valores: fecha o item
            if (!tem) { continue; }
            var depois = q >= 0 ? din.slice(1) : din;             // tira a quantidade; o resto são preço unitário e total
            var junto = buf.join(' '), p = junto.search(reQtd);
            var desc = limpaDesc((p > 3 ? junto.slice(0, p) : junto).replace(/[0-9IlOo]\s?[.,]\s?[0-9Oo]{2,4}.*$/, '').replace(/\s+(?:UN|UND|PC|PCT|KG|CX|FD|PAR|SC|LT)\b.*$/i, ''));
            if (desc.replace(/[^A-Za-zÀ-ÿ]/g, '').length >= 3) { out.push({desc: desc, total: depois.length ? depois[depois.length - 1] : null}); }
            buf = [];
        }
        return out;
    }
    // valor mais provável: cada linha de "total"/"pago" vota; a soma dos itens vota forte; entre números do mesmo tamanho vence o dígito mais votado
    // em cada posição (o OCR erra um dígito diferente a cada leitura: 599,90 / 589.90 / 509,90 => 599,90)
    function consenso(cands) {
        var grupos = {}; cands.forEach(function (c) { var k = c.s.length; (grupos[k] = grupos[k] || []).push(c); });
        var melhor = null, peso = 0;
        Object.keys(grupos).forEach(function (k) { var w = grupos[k].reduce(function (a, c) { return a + c.w; }, 0); if (w > peso) { peso = w; melhor = grupos[k]; } });
        if (!melhor) { return {valor: null, pts: 0}; }
        var s = '', i, n = melhor[0].s.length;
        for (i = 0; i < n; i++) { var v = {}, mx = '', mp = 0; melhor.forEach(function (c) { v[c.s[i]] = (v[c.s[i]] || 0) + c.w; }); Object.keys(v).forEach(function (d) { if (v[d] > mp) { mp = v[d]; mx = d; } }); s += mx; }
        return {valor: parseFloat(s), pts: peso};
    }
    function interpretaCupom(textos) {
        var cands = [], melhorItens = [], nome = null, nota = 0;
        textos.forEach(function (t) {
            var linhas = t.split(/\r?\n/), i, j;
            for (i = 0; i < linhas.length; i++) {
                var l = linhas[i], forte = /VALOR\s*TOTAL|TOTAL\s*(R\$|A\s*PAGAR|GERAL)|VALOR\s*A\s*PAGAR/i.test(l), fraco = /VALOR\s*PAGO|VALOR\s*:|^\W*(DINHEIRO|CART|D[EÉ]BITO|CR[EÉ]DITO|PIX|VISA|MASTER|ELO)/i.test(l);
                if (!forte && !fraco) { continue; }
                var d = dinheiros(l); if (!d.length && forte && linhas[i + 1]) { d = dinheiros(linhas[i + 1]); }
                if (d.length) { cands.push({s: d[d.length - 1].toFixed(2), w: forte ? 3 : 1}); }
            }
            var it = itensDoTexto(t); if (it.length > melhorItens.length) { melhorItens = it; }
            // estabelecimento: linhas do cabeçalho (antes do "Documento auxiliar"/itens/consumidor); só aceita o que parece nome
            var cab = []; for (j = 0; j < linhas.length && j < 12; j++) { if (/AUXILIAR|DANFE|DANE\b|DESCRI|CONSUMIDOR|CPF/i.test(linhas[j])) { break; } cab.push(linhas[j]); }
            cab.forEach(function (c) {
                var x = c.replace(/CNPJ[:\s]*[\d.\/\-\s]*/i, ' ').replace(/[^A-Za-zÀ-ÿ0-9.\-\/ ]/g, ' ').replace(/\s+/g, ' ').trim().replace(/^(\S{1,2}\s+)+(?=\S{3})/, '');
                var letras = (x.match(/[A-Za-zÀ-ÿ]/g) || []).length, palavras = x.split(' ').filter(function (w) { return w.replace(/[^A-Za-zÀ-ÿ]/g, '').length >= 3; }).length;
                var soAlnum = x.replace(/[^A-Za-zÀ-ÿ0-9]/g, ''), uns = x.split(' ').filter(function (w) { return w.replace(/[^A-Za-zÀ-ÿ0-9]/g, '').length === 1; }).length;
                var boa = x.split(' ').some(function (w) { return /^[A-Za-zÀ-ÿ]{4,}$/.test(w) && /[AEIOUÀ-Ü]/i.test(w); });
                var s = boa && letras >= 8 && letras / Math.max(1, soAlnum.length) >= 0.85 && uns === 0 && !/\d{4,}|^RUA|\bROD\b|\bAV\b|AVENIDA|BR\s*\d|FONE|\bSC\b/i.test(x) ? letras + palavras * 4 : 0;   // só aceita texto que parece nome
                if (s > nota) { nota = s; nome = x; }
            });
        });
        // conferência pela soma dos itens: é a prova mais forte, porque o OCR erra um dígito aqui e outro ali
        if (melhorItens.length && melhorItens.every(function (x) { return x.total !== null; })) {
            var soma = Math.round(melhorItens.reduce(function (a, x) { return a + x.total; }, 0) * 100) / 100, qtdDecl = null;
            textos.forEach(function (t) { var m = t.match(/TOTAL\s*DE\s*ITENS\D{0,40}?(\d{1,3})\b/i); if (m) { qtdDecl = parseInt(m[1], 10); } });
            if (soma > 0 && qtdDecl !== null && qtdDecl === melhorItens.length) { cands.push({s: soma.toFixed(2), w: 6}); }   // só confia na soma se leu todos os itens declarados
            else if (soma > 0 && qtdDecl === null) { cands.push({s: soma.toFixed(2), w: 2}); }
        }
        var r = consenso(cands);
        return {valor: r.pts >= 3 ? r.valor : null, votos: r.pts, itens: melhorItens.map(function (x) { return x.desc; }), estabelecimento: nome};
    }

    var OCR = {worker: null, rodando: false, base: '{{ asset('js/vendor/tesseract') }}'};
    function carregaScript(url) { return new Promise(function (ok, no) { if (window.Tesseract) { return ok(); } var e = document.createElement('script'); e.src = url; e.onload = ok; e.onerror = function () { no(new Error('ocr')); }; document.head.appendChild(e); }); }
    function msgOcr(h, cls) { var e = $('ocrMsg'); e.className = 'leitura ' + (cls || 'aviso'); e.innerHTML = h; e.style.display = h ? 'block' : 'none'; }
    // foto na melhor resolução, já recortada no cupom (recorte do funcionário ou a sugestão automática)
    function fonteOcr() {
        var f = grandeRec || grande; if (!f) { return null; }
        if (!grandeRec) { var sg = sugereRecorte(f); if (sg) { return recorta(f, Math.round(sg.x * f.width), Math.round(sg.y * f.height), Math.max(1, Math.round(sg.w * f.width)), Math.max(1, Math.round(sg.h * f.height)), 4000); } }
        return f;
    }
    function prepara(src, modo) {   // cinza + (modo "adapt") limiar local: o cupom térmico tem fundo cinza e tinta fraca
        var alvo = 1900, k = Math.min(2.5, alvo / src.width), w = Math.max(1, Math.round(src.width * k)), h = Math.max(1, Math.round(src.height * k));
        var c = document.createElement('canvas'); c.width = w; c.height = h; var x = c.getContext('2d'); x.drawImage(src, 0, 0, w, h);
        var im = x.getImageData(0, 0, w, h), d = im.data, n = w * h, g = new Uint8ClampedArray(n), i;
        for (i = 0; i < n; i++) { g[i] = Math.round(0.299 * d[i * 4] + 0.587 * d[i * 4 + 1] + 0.114 * d[i * 4 + 2]); }
        if (modo === 'adapt') {
            var ii = new Float64Array((w + 1) * (h + 1)), y, xx, r = Math.max(8, Math.round(w / 24)), c0 = 12;
            for (y = 0; y < h; y++) { var lin = 0; for (xx = 0; xx < w; xx++) { lin += g[y * w + xx]; ii[(y + 1) * (w + 1) + xx + 1] = ii[y * (w + 1) + xx + 1] + lin; } }
            for (y = 0; y < h; y++) { var y0 = Math.max(0, y - r), y1 = Math.min(h, y + r + 1); for (xx = 0; xx < w; xx++) { var x0 = Math.max(0, xx - r), x1 = Math.min(w, xx + r + 1), area = (x1 - x0) * (y1 - y0); var m = (ii[y1 * (w + 1) + x1] - ii[y0 * (w + 1) + x1] - ii[y1 * (w + 1) + x0] + ii[y0 * (w + 1) + x0]) / area; g[y * w + xx] = g[y * w + xx] < m - c0 ? 0 : 255; } }
        } else { var tmp = new Uint8ClampedArray(n * 4); for (i = 0; i < n; i++) { tmp[i * 4] = g[i]; } realca(tmp); for (i = 0; i < n; i++) { g[i] = tmp[i * 4]; } }
        for (i = 0; i < n; i++) { d[i * 4] = d[i * 4 + 1] = d[i * 4 + 2] = g[i]; d[i * 4 + 3] = 255; }
        x.putImageData(im, 0, 0); return c;
    }
    function criaWorker() {
        return carregaScript(OCR.base + '/tesseract.min.js').then(function () {
            return Tesseract.createWorker('por', 1, {workerPath: OCR.base + '/worker.min.js', corePath: OCR.base, langPath: OCR.base + '/lang', gzip: true,
                logger: function (m) { if (m && m.status === 'recognizing text') { msgOcr('Lendo os dados do cupom… ' + Math.round((m.progress || 0) * 100) + '%'); } else if (m && /loading/.test(m.status || '')) { msgOcr('Preparando o leitor do cupom (só na primeira vez, pode demorar)…'); } }});
        });
    }
    function marcaAuto(id) { var e = $(id); e.classList.add('auto-ocr'); e.setAttribute('data-auto', '1'); }
    ['valor', 'descricao', 'fornecedor'].forEach(function (id) { $(id).addEventListener('input', function () { this.classList.remove('auto-ocr'); this.removeAttribute('data-auto'); }); });
    function livre(id) { var e = $(id); return !e.value.trim() || e.getAttribute('data-auto') === '1' || e.getAttribute('data-desp') === '1'; }
    function iniciaOcr() {
        if (OCR.rodando) { OCR.pend = true; return; }   // ainda lendo a foto anterior: refaz com a atual quando terminar
        var fonte = fonteOcr(); if (!fonte) { return; }
        var gOcr = gen;
        OCR.rodando = true; $('ocrBt').style.display = 'none'; msgOcr('Lendo os dados do cupom…');
        var textos = [], res = null;
        function passa(modo, psm) {
            return OCR.worker.setParameters({tessedit_pageseg_mode: String(psm), preserve_interword_spaces: '1'}).then(function () { return OCR.worker.recognize(prepara(fonte, modo)); }).then(function (r) { textos.push(r.data.text || ''); res = interpretaCupom(textos); });
        }
        (OCR.worker ? Promise.resolve() : criaWorker().then(function (w) { OCR.worker = w; }))
            .then(function () { return passa('adapt', 4); })
            .then(function () { if (!res.valor || res.votos < 5 || !res.itens.length) { return passa('plano', 4); } })
            .then(function () { if (!res.valor) { return passa('adapt', 6); } })
            .then(function () {
                if (gOcr !== gen) { return; }   // a foto mudou enquanto lia: não usa nada desta leitura
                var feito = [], falta = [];
                if (res.valor && livre('valor')) { $('valor').value = brlTxt(res.valor); marcaAuto('valor'); feito.push('valor <b>R$ ' + brlTxt(res.valor) + '</b>'); } else if (!res.valor && livre('valor')) { falta.push('o valor total'); }
                if (res.itens.length && livre('descricao')) { $('descricao').value = res.itens.join('; ').slice(0, 255); $('descricao').removeAttribute('data-desp'); marcaAuto('descricao'); feito.push(res.itens.length + ' item(ns)'); } else if (!res.itens.length && livre('descricao')) { falta.push('o que foi comprado'); }
                var cnpjOcr = null;   // CNPJ impresso no cupom (o primeiro com dígitos verificadores corretos)
                if (!chave && !$('cnpj').value) { cnpjOcr = cnpjDoTexto(textos); }
                if (cnpjOcr) { $('cnpj').value = fmtCnpj(cnpjOcr); marcaAuto('cnpj'); feito.push('CNPJ'); }
                if (res.estabelecimento && livre('fornecedor') && !cnpjOcr) { $('fornecedor').value = res.estabelecimento; marcaAuto('fornecedor'); feito.push('estabelecimento'); }
                function fim() {
                    msgOcr('<b>Li o cupom ✓</b>' + (feito.length ? 'Preenchi: ' + feito.join(', ') + '.' : 'Nada novo para preencher.') + '<div style="margin-top:4px;font-weight:600;color:#8a5a00">Confira os campos em amarelo' + (falta.length ? ' e preencha ' + falta.join(', ') : '') + ': a leitura pode errar letras e números.</div>', feito.length ? 'ok' : 'aviso');
                }
                if (cnpjOcr) { return consultaCnpj(true).then(function () { if (!$('fornecedor').value && res.estabelecimento) { $('fornecedor').value = res.estabelecimento; marcaAuto('fornecedor'); } fim(); }); }
                fim();
            })
            .catch(function () { msgOcr('<b>Não consegui ler os dados do cupom.</b>Preencha o valor e o que foi comprado à mão.', 'aviso'); })
            .then(function () { OCR.rodando = false; $('ocrBt').style.display = 'block'; if (OCR.pend) { OCR.pend = false; setTimeout(iniciaOcr, 50); } if (OCR.worker) { var w = OCR.worker; OCR.worker = null; try { w.terminate(); } catch (e) {} } });   // libera a memória do celular
    }
    $('ocrBt').addEventListener('click', function () { iniciaOcr(); });

    $('foto').addEventListener('change', function () {
        var f = this.files && this.files[0]; if (!f) return;
        zeraCaptura(); var g = gen;
        aviso(''); chave = null; fotoBlob = null; lendo = true; $('enviar').disabled = true; grande = null; grandeRec = null; $('qrFoto').style.display = 'none'; msgOcr(''); $('ocrBt').style.display = 'none';
        leitura('aviso', 'Lendo a foto…');
        carregar(f).then(function (o) {
            if (g !== gen) { URL.revokeObjectURL(o.url); return; }
            var cheia = desenhar(o.img, 4000);   // maior resolução, só para ler o QR Code (o QR do cupom é pequeno)
            base = desenhar(o.img, 2200); mostrar(base, function () { lendo = false; $('enviar').disabled = false; });
            $('fotoTxt').textContent = 'Tirar outra foto'; $('recAbrir').style.display = 'block';
            URL.revokeObjectURL(o.url);
            grande = cheia;   // guardada para reler o QR no recorte, na maior resolução
            lerQr(cheia).then(function (texto) { if (g !== gen) return; aposLeitura(texto); iniciaOcr(); });
        }).catch(function () { if (g !== gen) return; lendo = false; $('enviar').disabled = false; leitura('erro', 'Não consegui abrir esta foto. Tire de novo.'); });
    });
    // preenche o formulário com o que o QR Code e a chave de acesso trazem
    var gen = 0;   // cada foto nova abre uma geração: o que ainda estiver sendo lido da foto anterior é descartado
    function zeraCaptura() {   // nada da captura anterior pode ir junto: valor, data, número, estabelecimento, CNPJ e descrição
        gen++; chave = null; cnpjUlt = ''; msgCnpj('');
        ['valor', 'numero', 'fornecedor', 'cnpj', 'descricao'].forEach(function (id) { var e = $(id); e.value = ''; e.classList.remove('auto-ocr'); e.removeAttribute('data-auto'); });
        $('descricao').removeAttribute('data-desp'); $('emissao').value = '{{ date('Y-m-d') }}'; if (typeof descDaDespesa === 'function') descDaDespesa();
    }
    function brlTxt(v) { return Number(v).toFixed(2).replace('.', ','); }
    // ---- CNPJ do estabelecimento (opcional): confere os dígitos aqui e pergunta o nome ao servidor (cadastro da empresa ou consulta pública)
    function cnpjOk(c) {
        c = String(c || '').replace(/\D+/g, ''); if (c.length !== 14 || /^(\d)\1{13}$/.test(c)) { return false; }
        for (var n = 12; n <= 13; n++) { var soma = 0, pes = n === 12 ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2] : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]; for (var i = 0; i < n; i++) { soma += Number(c[i]) * pes[i]; } var d = soma % 11 < 2 ? 0 : 11 - soma % 11; if (Number(c[n]) !== d) { return false; } }
        return true;
    }
    function fmtCnpj(c) { c = String(c || '').replace(/\D+/g, '').slice(0, 14); return c.replace(/^(\d{2})(\d)/, '$1.$2').replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3').replace(/\.(\d{3})(\d)/, '.$1/$2').replace(/(\d{4})(\d)/, '$1-$2'); }
    function msgCnpj(t, cor) { var e = $('cnpjMsg'); e.innerHTML = t || ''; e.style.color = cor || '#6b7a8d'; }
    // CNPJ impresso no cupom, lido pelo OCR: aceita as confusões comuns (1 lido como !, | ou l; 0 como O) e corrige um único dígito errado se só uma troca fecha os dígitos verificadores.
    function cnpjDoTexto(textos) {
        var linhas = textos.join('\n').split('\n'), cands = [];
        linhas.forEach(function (l) {
            var m = l.match(/CNP[J)\]I1l]?\s*[:;.\-]?\s*(.*)$/i); if (!m) { return; }
            var d = m[1].substring(0, 28).replace(/[!|lI\]\[]/g, '1').replace(/[Oo]/g, '0').replace(/[Ss]/g, '5').replace(/[Bb]/g, '8').replace(/\D+/g, '');
            if (d.length >= 14) { cands.push(d.substring(0, 14)); }
        });
        for (var k = 0; k < cands.length; k++) { if (cnpjOk(cands[k])) { return cands[k]; } }
        for (k = 0; k < cands.length; k++) {   // um dígito mal lido: só vale se uma única troca fecha
            var c = cands[k], achou = [];
            for (var p = 0; p < 14; p++) { for (var dg = 0; dg <= 9; dg++) { if (String(dg) === c[p]) { continue; } var t = c.substring(0, p) + dg + c.substring(p + 1); if (cnpjOk(t)) { achou.push(t); } } }
            if (achou.length === 1) { return achou[0]; }
        }
        return null;
    }
    var cnpjUlt = '';
    function consultaCnpj(forcar) {   // devolve uma Promise; preenche o nome se o campo estiver livre
        var dg = $('cnpj').value.replace(/\D+/g, '');
        if (!dg) { cnpjUlt = ''; msgCnpj(''); return Promise.resolve(); }
        if (dg.length < 14) { msgCnpj(''); return Promise.resolve(); }
        if (!cnpjOk(dg)) { msgCnpj('Este CNPJ não parece válido. Confira os números ou apague para deixar em branco.', '#b91c1c'); return Promise.resolve(); }
        if (dg === cnpjUlt && !forcar) { return Promise.resolve(); }
        cnpjUlt = dg; msgCnpj('Consultando o CNPJ…');
        var fd = new FormData(); fd.append('cnpj', dg);
        return fetch('/cupom/' + TOKEN + '/cnpj', {method: 'POST', headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'}, body: fd}).then(function (r) { return r.json(); }).then(function (j) {
            if (!j.ok) { msgCnpj(esc((j.erros || ['Não consegui consultar o CNPJ.'])[0]), '#b91c1c'); return; }
            var x = j.cnpj, nome = x.fornecedor_nome || x.nome_receita;
            if (nome) {
                if (livre('fornecedor') || forcar) { $('fornecedor').value = nome; marcaAuto('fornecedor'); }
                msgCnpj('✓ ' + esc(x.razao_receita && x.razao_receita !== nome ? x.razao_receita : nome) + (x.fornecedor_cli ? ' (já cadastrado)' : ' (pela consulta do CNPJ)'), '#15803d');
            } else { msgCnpj('CNPJ válido, mas não achei o nome. Digite o nome do estabelecimento.', '#8a5a00'); }
        }).catch(function () { msgCnpj('Sem conexão para consultar o CNPJ. Digite o nome do estabelecimento.', '#8a5a00'); });
    }
    $('cnpj').addEventListener('input', function () { var p = this.selectionStart === this.value.length; this.value = fmtCnpj(this.value); consultaCnpj(false); });
    $('cnpj').addEventListener('blur', function () { consultaCnpj(false); });

    function preencher(x) {
        var feito = [], falta = [];
        if (x.numero) { $('numero').value = x.numero; feito.push('cupom nº <b>' + esc(x.numero) + '</b>' + (x.serie ? ' série ' + esc(x.serie) : '')); }
        if (x.cnpj) { $('cnpj').value = fmtCnpj(x.cnpj); cnpjUlt = String(x.cnpj); }
        if (x.fornecedor_nome) { $('fornecedor').value = x.fornecedor_nome; feito.push(esc(x.fornecedor_nome)); msgCnpj(''); } else if (x.nome_receita) { $('fornecedor').value = x.nome_receita; marcaAuto('fornecedor'); feito.push(esc(x.nome_receita) + ' <small>(pela consulta do CNPJ)</small>'); falta.push('o nome do estabelecimento (veio da consulta do CNPJ)'); } else { var cj = String(x.cnpj || ''); if (cj.length === 14) { feito.push('CNPJ ' + cj.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5')); } falta.push('o nome do estabelecimento (não está cadastrado)'); }
        if (x.valor) { $('valor').value = brlTxt(x.valor); feito.push('valor <b>R$ ' + brlTxt(x.valor) + '</b>'); } else { falta.push('o valor total'); }
        if (x.emissao) { $('emissao').value = x.emissao; feito.push('data <b>' + x.emissao.split('-').reverse().join('/') + '</b>'); }
        else if (x.mes) {
            var hoje = new Date(), mh = hoje.getFullYear() + '-' + ('0' + (hoje.getMonth() + 1)).slice(-2);
            if (x.mes !== mh) { var p = x.mes.split('-'), ult = new Date(Number(p[0]), Number(p[1]), 0), lim = new Date(); lim.setDate(lim.getDate() - 60); if (ult > hoje) { ult = hoje; } if (ult >= lim) { $('emissao').value = ult.getFullYear() + '-' + ('0' + (ult.getMonth() + 1)).slice(-2) + '-' + ('0' + ult.getDate()).slice(-2); } }
            falta.push('o dia da compra (o QR traz só o mês ' + p0(x.mes) + ')');
        } else { falta.push('a data da compra'); }
        leitura('ok', '<b>QR Code lido ✓</b>' + feito.join(' · ') + (falta.length ? '<div style="margin-top:4px;font-weight:600;color:#8a5a00">Confira: ' + falta.join('; ') + '.</div>' : ''));
    }
    function atualizaFalta() {
        var f = [];
        if (!fotoBlob) f.push('a foto'); if (document.querySelector('.dp') && !contaSel) f.push('o tipo de despesa'); if (!$('valor').value.trim()) f.push('o valor'); if (!$('emissao').value) f.push('a data');
        if (!chave && !$('fornecedor').value.trim()) f.push('o estabelecimento'); if ($('descricao').value.trim().length < 3) f.push('o que foi comprado'); if ($('nome').value.trim().length < 2) f.push('seu nome');
        var e = $('falta'); if (!e) return;
        if (f.length) { e.className = 'falta'; e.textContent = 'Falta: ' + f.join(', ') + '.'; }
        else { e.className = 'falta ok'; e.textContent = 'Tudo certo · R$ ' + $('valor').value + (contaSel ? '' : ''); }
    }
    setInterval(atualizaFalta, 500);
    var contaSel = '';
    function nomeDespesa() { var b = document.querySelector('.dp.on'); if (!b) return ''; var t = b.textContent.replace('✓', '').trim().toLowerCase(); return t.charAt(0).toUpperCase() + t.slice(1); }
    function descDaDespesa() {   // descrição vazia (ou que veio da despesa): usa o nome da despesa escolhida
        var e = $('descricao'), n = nomeDespesa();
        if (e.value.trim() && e.getAttribute('data-desp') !== '1') { return; }
        if (n) { e.value = n; e.setAttribute('data-desp', '1'); } else if (e.getAttribute('data-desp') === '1') { e.value = ''; e.removeAttribute('data-desp'); }
    }
    $('descricao').addEventListener('input', function () { this.removeAttribute('data-desp'); });
    document.addEventListener('click', function (ev) { var b = ev.target.closest && ev.target.closest('.dp'); if (!b) return; var on = b.classList.contains('on'); [].forEach.call(document.querySelectorAll('.dp'), function (x) { x.classList.remove('on'); }); $('desp').classList.remove('erro'); aviso(''); if (!on) { b.classList.add('on'); contaSel = b.getAttribute('data-id'); } else { contaSel = ''; } descDaDespesa(); });
    function p0(m) { var a = String(m).split('-'); return a[1] + '/' + a[0]; }
    function aposLeitura(texto) {
        {
            if (!texto) { leitura('aviso', '<b>Não consegui ler o QR Code.</b>Toque em <b>📷 Fotografar só o QR Code</b> e tire uma foto bem de perto, com o QR reto e sem reflexo (é a forma mais segura). Ou preencha os dados abaixo.'); $('qrFoto').style.display = 'block'; return; }
            $('qrFoto').style.display = 'none';
            var fd = new FormData(), g = gen; fd.append('texto', texto);
            fetch('/cupom/' + TOKEN + '/chave', {method: 'POST', headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'}, body: fd}).then(function (r) { return r.json(); }).then(function (j) {
                if (!j.ok) { leitura('aviso', '<b>' + esc((j.erros || [''])[0]) + '</b>Preencha os dados abaixo.'); return; }
                if (g !== gen) return;
                var x = j.chave;
                if (x.duplicado) { leitura('erro', '<b>' + esc(x.duplicado) + '</b>Não precisa enviar de novo.'); $('enviar').disabled = true; return; }
                chave = x.chave; preencher(x);
            }).catch(function () { leitura('aviso', '<b>Sem conexão para conferir o QR Code.</b>Preencha os dados abaixo.'); });
        }
    }

    // segunda foto, de perto, só para ler o QR Code (não substitui a foto do cupom que vai no envio)
    var camVivo = !!(window.isSecureContext && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);   // câmera ao vivo só em endereço seguro (https)
    if (!camVivo) { $('qrFoto').textContent = '📷 Fotografar só o QR Code (de perto)'; }   // sem https o botão é honesto: tira uma foto e lê
    function mostraResultado(ok) { try { navigator.vibrate && navigator.vibrate(ok ? 120 : [60, 60, 60]); } catch (e) {} try { $('leitura').scrollIntoView({behavior: 'smooth', block: 'center'}); } catch (e) {} }
    $('verCam').textContent = location.protocol === 'https:' ? (camVivo ? 'https · câmera ao vivo: sim' : 'https · câmera ao vivo: indisponível') : 'http · câmera ao vivo: não (precisa de https)';
    var scan = null;
    function fechaScanner() { if (!scan) return; scan.fim = true; try { scan.stream.getTracks().forEach(function (t) { t.stop(); }); } catch (e) {} $('qrVid').srcObject = null; $('qrLive').style.display = 'none'; $('qrLive').classList.remove('ok'); scan = null; document.body.style.overflow = ''; }
    function abreScanner() {
        $('qlTxt').innerHTML = 'Aponte para o QR Code do cupom, bem de perto e reto.<br>Fecha sozinho quando ler.';
        navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}, width: {ideal: 1920}, height: {ideal: 1080}}, audio: false}).then(function (stream) {
            var S = scan = {stream: stream, fim: false, g: gen}; $('qrVid').srcObject = stream; $('qrLive').style.display = 'block'; document.body.style.overflow = 'hidden';
            try { var tr = stream.getVideoTracks()[0]; if (tr.applyConstraints) tr.applyConstraints({advanced: [{focusMode: 'continuous'}]}).catch(function () {}); } catch (e) {}
            var cv = document.createElement('canvas'), v = $('qrVid');
            (function tick() {
                if (S.fim) return;
                if (!v.videoWidth) { setTimeout(tick, 150); return; }
                var w = Math.min(v.videoWidth, 1280), h = Math.round(v.videoHeight * w / v.videoWidth); cv.width = w; cv.height = h; cv.getContext('2d').drawImage(v, 0, 0, w, h);
                nativo(cv).then(function (t) { return t || zx(cv); }).then(function (t) {
                    if (S.fim) return;
                    if (t && /\d{44}/.test(t)) {   // só vale QR de cupom fiscal (tem a chave de 44 dígitos)
                        S.fim = true; $('qrLive').classList.add('ok'); $('qlTxt').innerHTML = '✓ QR Code lido!'; try { navigator.vibrate && navigator.vibrate(120); } catch (e) {}
                        setTimeout(function () { fechaScanner(); leitura('aviso', 'Conferindo o QR Code…'); aposLeitura(t); }, 700);
                    } else { setTimeout(tick, 120); }
                });
            })();
        }, function () { leitura('aviso', '<b>Não consegui abrir a câmera.</b>Libere o acesso à câmera no navegador, ou tire uma foto do QR Code.'); $('fotoQr').value = ''; $('fotoQr').click(); });
    }
    $('qlFechar').addEventListener('click', function () { fechaScanner(); $('qrFoto').style.display = 'block'; });
    $('qrFoto').addEventListener('click', function () {
        if (camVivo) { abreScanner(); }   // leitura ao vivo: fecha sozinha ao ler
        else { $('fotoQr').value = ''; $('fotoQr').click(); }   // sem HTTPS o navegador não libera a câmera ao vivo: cai na foto de perto, que lê sozinha ao escolher
    });
    $('fotoQr').addEventListener('change', function () {
        var f = this.files && this.files[0]; if (!f) return;
        leitura('aviso', '<b>Lendo o QR Code…</b>Aguarde um instante.'); $('qrFoto').style.display = 'none'; mostraResultado(true);
        carregar(f).then(function (o) {
            var c = desenhar(o.img, 3200); URL.revokeObjectURL(o.url);
            lerQr(c).then(function (t) {
                if (!t) { leitura('erro', '<b>✗ Não li o QR Code.</b>Toque em <b>Fotografar só o QR Code</b> e tire de novo: bem de perto, reto, com luz e sem reflexo.'); $('qrFoto').style.display = 'block'; mostraResultado(false); return; }
                aposLeitura(t); mostraResultado(true);
            });
        }).catch(function () { leitura('erro', 'Não consegui abrir esta foto. Tire de novo.'); $('qrFoto').style.display = 'block'; });
    });

    // prévia e arquivo que vai no envio (no máx. 1600 px, JPEG) a partir do canvas "base"
    function mostrar(cv, depois) {
        var c = desenhar(cv, 1600);
        $('prev').src = c.toDataURL('image/jpeg', 0.8); $('prev').style.display = 'block';
        c.toBlob(function (b) { fotoBlob = b; if (depois) depois(); }, 'image/jpeg', 0.82);
    }

    // ---- recortar / girar
    var rv = null; // {src, k, box:{x,y,w,h}, dw, dh}
    function rDesenha() {
        var src = rv.src, area = document.querySelector('#rec .rec-area');
        var maxW = area.clientWidth - 30, maxH = area.clientHeight - 30;
        var k = Math.min(maxW / src.width, maxH / src.height, 1);
        var dw = Math.round(src.width * k), dh = Math.round(src.height * k);
        var cv = $('recCv'); cv.width = dw; cv.height = dh; cv.getContext('2d').drawImage(src, 0, 0, dw, dh);
        $('recWrap').style.width = dw + 'px'; $('recWrap').style.height = dh + 'px';
        rv.k = k; rv.dw = dw; rv.dh = dh;
        var mx = Math.round(dw * 0.05), my = Math.round(dh * 0.05);
        rv.box = {x: mx, y: my, w: dw - 2 * mx, h: dh - 2 * my};
        var sug = sugereRecorte(src);   // sugestão automática: o papel claro do cupom contra o fundo mais escuro
        if (sug) { rv.box = {x: Math.round(sug.x * dw), y: Math.round(sug.y * dh), w: Math.max(50, Math.round(sug.w * dw)), h: Math.max(50, Math.round(sug.h * dh))}; }
        $('recDica').textContent = sug ? 'Sugeri o recorte no cupom. Ajuste os cantos se precisar.' : 'Arraste os cantos para deixar só o cupom';
        rBox();
    }
    // acha o retângulo do cupom (frações 0..1 da imagem) pelo contraste do papel claro com o fundo; null se não houver contraste claro
    function sugereRecorte(src) {
        try {
            var k = Math.min(1, 240 / Math.max(src.width, src.height)), w = Math.max(8, Math.round(src.width * k)), h = Math.max(8, Math.round(src.height * k));
            var c = document.createElement('canvas'); c.width = w; c.height = h; var x = c.getContext('2d'); x.drawImage(src, 0, 0, w, h);
            var d = x.getImageData(0, 0, w, h).data, g = new Uint8Array(w * h), hist = new Array(256).fill(0), i, n = w * h;
            for (i = 0; i < n; i++) { var v = Math.round(0.299 * d[i * 4] + 0.587 * d[i * 4 + 1] + 0.114 * d[i * 4 + 2]); g[i] = v; hist[v]++; }
            var tot = n, sum = 0, t; for (t = 0; t < 256; t++) sum += t * hist[t];
            var sB = 0, wB = 0, best = 0, th = 128;   // Otsu
            for (t = 0; t < 256; t++) { wB += hist[t]; if (!wB) continue; var wF = tot - wB; if (!wF) break; sB += t * hist[t]; var mB = sB / wB, mF = (sum - sB) / wF, bt = wB * wF * (mB - mF) * (mB - mF); if (bt > best) { best = bt; th = t; } }
            var cl = 0; for (i = 0; i < n; i++) if (g[i] > th) cl++;
            var f = cl / n; if (f < 0.08 || f > 0.92) return null;
            var lin = new Array(h).fill(0), col = new Array(w).fill(0), y, xx;
            for (y = 0; y < h; y++) for (xx = 0; xx < w; xx++) if (g[y * w + xx] > th) { lin[y]++; col[xx]++; }
            var x0 = 0, x1 = w - 1, y0 = 0, y1 = h - 1, mc = Math.max(3, Math.round(h * 0.08)), ml = Math.max(3, Math.round(w * 0.08));
            while (x0 < w - 1 && col[x0] < mc) x0++; while (x1 > x0 && col[x1] < mc) x1--;
            while (y0 < h - 1 && lin[y0] < ml) y0++; while (y1 > y0 && lin[y1] < ml) y1--;
            var bw = (x1 - x0 + 1) / w, bh = (y1 - y0 + 1) / h;
            if (bw * bh < 0.12 || bw * bh > 0.96) return null;   // sem contraste útil ou já ocupa a foto toda
            var mg = 0.015, fx = Math.max(0, x0 / w - mg), fy = Math.max(0, y0 / h - mg), fx2 = Math.min(1, (x1 + 1) / w + mg), fy2 = Math.min(1, (y1 + 1) / h + mg);
            return {x: fx, y: fy, w: fx2 - fx, h: fy2 - fy};
        } catch (e) { return null; }
    }
    function rBox() { var b = rv.box, e = $('recBox'); e.style.left = b.x + 'px'; e.style.top = b.y + 'px'; e.style.width = b.w + 'px'; e.style.height = b.h + 'px'; }
    $('recAbrir').addEventListener('click', function () {
        if (!base) return;
        rv = {src: base, full: grande}; $('rec').style.display = 'flex'; document.body.style.overflow = 'hidden'; rDesenha();
    });
    $('recCancel').addEventListener('click', function () { $('rec').style.display = 'none'; document.body.style.overflow = ''; rv = null; });
    $('recAuto').addEventListener('click', function () { if (rv) { rDesenha(); } });
    $('recGirar').addEventListener('click', function () {
        var s = rv.src, c = document.createElement('canvas'); c.width = s.height; c.height = s.width;
        var x = c.getContext('2d'); x.translate(c.width, 0); x.rotate(Math.PI / 2); x.drawImage(s, 0, 0);
        rv.src = c;
        if (rv.full) { var f = rv.full, g = document.createElement('canvas'); g.width = f.height; g.height = f.width; var y = g.getContext('2d'); y.translate(g.width, 0); y.rotate(Math.PI / 2); y.drawImage(f, 0, 0); rv.full = g; }
        rDesenha();
    });
    (function () {
        var arr = null, MIN = 50;
        function ini(e) {
            e.preventDefault(); var h = e.target.getAttribute && e.target.getAttribute('data-h');
            arr = {modo: h || 'mover', x: e.clientX, y: e.clientY, b: {x: rv.box.x, y: rv.box.y, w: rv.box.w, h: rv.box.h}};
            try { e.target.setPointerCapture(e.pointerId); } catch (x) {}
        }
        function mov(e) {
            if (!arr) return; e.preventDefault();
            var dx = e.clientX - arr.x, dy = e.clientY - arr.y, b = arr.b, W = rv.dw, H = rv.dh, n = {x: b.x, y: b.y, w: b.w, h: b.h};
            if (arr.modo === 'mover') { n.x = Math.max(0, Math.min(W - b.w, b.x + dx)); n.y = Math.max(0, Math.min(H - b.h, b.y + dy)); }
            else {
                var l = b.x, t = b.y, r = b.x + b.w, bo = b.y + b.h;
                if (arr.modo.indexOf('w') >= 0) l = Math.max(0, Math.min(r - MIN, b.x + dx));
                if (arr.modo.indexOf('e') >= 0) r = Math.min(W, Math.max(l + MIN, r + dx));
                if (arr.modo.indexOf('n') >= 0) t = Math.max(0, Math.min(bo - MIN, b.y + dy));
                if (arr.modo.indexOf('s') >= 0) bo = Math.min(H, Math.max(t + MIN, bo + dy));
                n = {x: l, y: t, w: r - l, h: bo - t};
            }
            rv.box = n; rBox();
        }
        function fim() { arr = null; }
        var box = $('recBox');
        box.addEventListener('pointerdown', ini); box.addEventListener('pointermove', mov); box.addEventListener('pointerup', fim); box.addEventListener('pointercancel', fim);
    })();
    $('recOk').addEventListener('click', function () {
        var b = rv.box, k = rv.k, c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(b.w / k)); c.height = Math.max(1, Math.round(b.h / k));
        c.getContext('2d').drawImage(rv.src, Math.round(b.x / k), Math.round(b.y / k), c.width, c.height, 0, 0, c.width, c.height);
        var lerDe = c;   // para o QR: o mesmo recorte, mas tirado da foto na maior resolução
        if (rv.full) { var F = rv.full, fx = F.width / rv.dw, fy = F.height / rv.dh; lerDe = recorta(F, Math.round(b.x * fx), Math.round(b.y * fy), Math.max(1, Math.round(b.w * fx)), Math.max(1, Math.round(b.h * fy)), 4000); }
        grandeRec = lerDe;
        base = c; $('rec').style.display = 'none'; document.body.style.overflow = ''; rv = null;
        mostrar(base);
        if (chave) { iniciaOcr(); return; }   // o QR já foi lido antes: só refaz a leitura do cupom no recorte
        leitura('aviso', 'Lendo o QR Code no recorte…');
        lerQr(lerDe).then(function (tx) { aposLeitura(tx); iniciaOcr(); });   // primeiro o QR (rápido), depois o valor e os itens
    });

    $('valor').addEventListener('blur', function () {
        var t = String(this.value || '').replace(/[^0-9,.]/g, ''); if (!t) return;
        if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.'); else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
        var n = parseFloat(t); if (!isNaN(n)) this.value = n.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    });

    $('enviar').addEventListener('click', function () {
        aviso('');
        if (!fotoBlob) { aviso(lendo ? 'Aguarde a foto terminar de carregar.' : 'Tire a foto do cupom.'); return; }
        descDaDespesa();
        if (document.querySelector('.dp') && !contaSel) { aviso('Escolha o tipo de despesa.'); var d = $('desp'); d.classList.add('erro'); d.scrollIntoView({behavior: 'smooth', block: 'center'}); return; }
        var b = this; b.disabled = true; b.textContent = 'Enviando…';
        var fd = new FormData();
        fd.append('foto', fotoBlob, 'cupom.jpg'); fd.append('valor', $('valor').value); fd.append('emissao', $('emissao').value); fd.append('fornecedor', $('fornecedor').value);
        if (contaSel) fd.append('conta_id', contaSel); fd.append('descricao', $('descricao').value); fd.append('nome', $('nome').value); if (chave) fd.append('chave', chave); else { fd.append('numero', $('numero').value); fd.append('cnpj', $('cnpj').value.replace(/\D+/g, '')); }
        fetch('/cupom/' + TOKEN + '/enviar', {method: 'POST', headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'}, body: fd}).then(function (r) { return r.json().catch(function () { return {ok: false, erros: ['Não foi possível enviar. Tente de novo.']}; }); }).then(function (j) {
            b.disabled = false; b.textContent = 'Enviar cupom';
            if (!j.ok) { aviso((j.erros || ['Não foi possível enviar.'])[0]); return; }
            try { localStorage.setItem('cupom_nome', $('nome').value); } catch (e) {}
            $('form').style.display = 'none'; $('feito').style.display = 'block'; window.scrollTo(0, 0);
        }).catch(function () { b.disabled = false; b.textContent = 'Enviar cupom'; aviso('Sem conexão. Confira o sinal e tente de novo.'); });
    });

    $('outro').addEventListener('click', function () {
        $('feito').style.display = 'none'; $('form').style.display = 'block';
        contaSel = ''; [].forEach.call(document.querySelectorAll('.dp'), function (x) { x.classList.remove('on'); });
        zeraCaptura(); grandeRec = null; msgOcr(''); $('ocrBt').style.display = 'none';
        $('foto').value = ''; grande = null; $('qrFoto').style.display = 'none'; $('prev').style.display = 'none'; $('prev').src = ''; $('fotoTxt').textContent = 'Tirar foto do cupom'; $('leitura').className = 'leitura'; fotoBlob = null; chave = null; base = null; $('recAbrir').style.display = 'none'; $('enviar').disabled = false;
    });
})();
</script>
</body>
</html>
