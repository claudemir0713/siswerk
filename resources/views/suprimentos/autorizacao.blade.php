<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Autorização de pagamento</title>
@php
    $link = $modo === 'link';
    $m = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
    $d = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '—';
    $dh = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y H:i') : '—';
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $rot = ['PENDENTE' => 'Pendente', 'APROVADA' => 'Aprovada', 'RECUSADA' => 'Recusada', 'CANCELADA' => 'Cancelada', 'VENCIDA' => 'Vencida'];
    $pend = array_values(array_filter($itens, fn ($i) => $i['situacao'] === 'PENDENTE'));
    $hist = array_values(array_filter($itens, fn ($i) => $i['situacao'] !== 'PENDENTE'));
@endphp
<style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: Inter, Arial, Helvetica, sans-serif; background: #eef1f6; color: #1b2a3d; font-size: 14px; }
    .topo { background: linear-gradient(135deg, #0f2744, #1a4a8a); color: #fff; padding: 16px 20px; display: flex; gap: 14px; align-items: center; flex-wrap: wrap; }
    .topo h1 { margin: 0; font-size: 18px; } .topo small { opacity: .8; display: block; font-size: 12px; margin-top: 2px; }
    .topo .vazio { flex: 1; }
    .topo a, .topo button { color: #fff; text-decoration: none; background: rgba(255,255,255,.15); border: 1px solid rgba(255,255,255,.3); padding: 7px 14px; border-radius: 9px; font-weight: 700; font-size: 13px; cursor: pointer; }
    .corpo { max-width: 1100px; margin: 16px auto; padding: 0 12px 40px; }
    .cartao { background: #fff; border: 1px solid #dfe5ee; border-radius: 16px; box-shadow: 0 2px 10px rgba(15,40,80,.06); margin-bottom: 16px; overflow: hidden; }
    .cab { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; padding: 14px 18px; border-bottom: 1px solid #e8edf4; background: #f7faff; }
    .cab .nf { font-size: 18px; font-weight: 800; } .cab .forn { flex: 1 1 240px; min-width: 0; } .cab .forn b { display: block; font-size: 14px; } .cab .forn span { font-size: 12px; color: #6b7a8c; }
    .valor { text-align: right; } .valor span { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #6b7a8c; font-weight: 800; } .valor b { font-size: 20px; color: #1769d8; }
    .selo { display: inline-block; padding: 3px 11px; border-radius: 99px; font-size: 12px; font-weight: 800; }
    .selo.PENDENTE { background: #fff3e0; color: #b45309; } .selo.APROVADA { background: #e3f7ea; color: #15803d; } .selo.RECUSADA, .selo.VENCIDA { background: #fde8e8; color: #b91c1c; } .selo.CANCELADA { background: #eceff3; color: #5b6b80; }
    .resumo { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; padding: 14px 18px; }
    .resumo div { background: #f6f9fd; border: 1px solid #e4eaf2; border-radius: 10px; padding: 8px 12px; } .resumo span { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .5px; color: #6b7a8c; font-weight: 800; } .resumo b { font-size: 13px; }
    details { border-top: 1px solid #e8edf4; } summary { cursor: pointer; padding: 11px 18px; font-weight: 800; font-size: 13px; list-style: none; display: flex; gap: 8px; align-items: center; } summary::-webkit-details-marker { display: none; }
    summary::before { content: '▸'; color: #1769d8; transition: transform .15s; } details[open] summary::before { transform: rotate(90deg); }
    summary small { font-weight: 600; color: #6b7a8c; }
    .docs { display: none; }
    .chips { display: flex; flex-wrap: wrap; gap: 8px; padding: 4px 18px 16px; }
    .chip { border: 1px solid #c9defa; background: #fff; color: #1769d8; border-radius: 99px; padding: 7px 14px; font-weight: 800; font-size: 13px; cursor: pointer; }
    .chip:hover { background: #eef5ff; } .chip small { color: #6b7a8c; font-weight: 700; margin-left: 4px; }
    #docModal { position: fixed; inset: 0; background: rgba(15,30,50,.55); z-index: 50; display: none; align-items: center; justify-content: center; padding: 16px; }
    #docModal.on { display: flex; }
    #docModal .box { background: #fff; border-radius: 14px; width: min(1100px, 100%); max-height: 94vh; display: flex; flex-direction: column; box-shadow: 0 20px 60px rgba(0,0,0,.3); }
    #docModal .mh { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 18px; border-bottom: 1px solid #e4eaf2; font-weight: 800; font-size: 15px; }
    #docModal .mh small { font-weight: 600; color: #6b7a8c; margin-left: 6px; }
    #docModal .mh button { border: 1px solid #dfe5ee; background: #fff; border-radius: 8px; width: 32px; height: 32px; cursor: pointer; font-size: 15px; }
    #docModal .mb { padding: 14px 18px 18px; overflow: auto; flex: 1; }
    #docModal .mb .conteudo { padding: 0; }
    #docModal iframe { width: 100%; height: 72vh; border: 1px solid #e4eaf2; border-radius: 8px; }
    .conteudo { padding: 0 18px 14px; overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 12.5px; } th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .4px; color: #6b7a8c; padding: 6px 8px; border-bottom: 2px solid #e4eaf2; background: #f6f9fd; } td { padding: 6px 8px; border-bottom: 1px solid #eef1f6; vertical-align: top; } .d { text-align: right; white-space: nowrap; }
    .fora { color: #b45309; font-weight: 700; font-size: 11px; }
    .sub { font-size: 12px; color: #6b7a8c; margin: 4px 0 8px; } .sub b { color: #1b2a3d; }
    .dif-mais { color: #b91c1c; font-weight: 800; } .dif-menos { color: #15803d; font-weight: 800; }
    .acoes { display: flex; gap: 10px; flex-wrap: wrap; padding: 14px 18px; background: #f7faff; border-top: 1px solid #e4eaf2; align-items: center; }
    .btn { border: 0; border-radius: 10px; padding: 10px 20px; font-weight: 800; font-size: 14px; cursor: pointer; color: #fff; } .btn.ok { background: #16a34a; } .btn.no { background: #dc2626; } .btn.sec { background: #fff; color: #1769d8; border: 1px solid #c9defa; text-decoration: none; display: inline-block; font-size: 13px; padding: 9px 16px; } .btn[disabled] { opacity: .55; cursor: wait; }
    .decidida { padding: 12px 18px; font-size: 13px; background: #f7faff; border-top: 1px solid #e4eaf2; } .decidida.APROVADA { background: #effbf3; } .decidida.RECUSADA { background: #fff1f1; }
    .vazio-msg { text-align: center; color: #6b7a8c; padding: 40px 10px; }
    .param { display: flex; gap: 12px; align-items: center; flex-wrap: wrap; background: #fff; border: 1px solid #dfe5ee; border-radius: 14px; padding: 12px 16px; margin-bottom: 16px; }
    .param label { display: flex; gap: 8px; align-items: center; font-weight: 800; cursor: pointer; } .param small { color: #6b7a8c; flex-basis: 100%; }
    h2.t { font-size: 13px; text-transform: uppercase; letter-spacing: .5px; color: #5b6b80; margin: 22px 4px 8px; }
    #msg { position: fixed; left: 50%; bottom: 20px; transform: translateX(-50%); background: #1b2a3d; color: #fff; padding: 11px 20px; border-radius: 12px; font-weight: 700; display: none; z-index: 20; max-width: 92vw; }
    @media (max-width: 640px) { .cab .valor { text-align: left; } .acoes .btn { flex: 1; } }
    .sel { display: inline-flex; align-items: center; margin: 0 10px 0 0; vertical-align: middle; cursor: pointer; }
    .sel input { width: 20px; height: 20px; cursor: pointer; accent-color: #15803d; }
    .lote { position: sticky; top: 0; z-index: 20; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; background: #ffffff; border: 1px solid #cfd9e6; border-radius: 14px; padding: 12px 16px; margin: 0 0 14px; box-shadow: 0 6px 18px rgba(15,42,74,.12); }
    .lote label { display: inline-flex; align-items: center; gap: 8px; font-weight: 700; cursor: pointer; }
    .lote input { width: 18px; height: 18px; accent-color: #15803d; }
    .lote .qtd { color: #475569; font-size: 13px; margin-right: auto; }
    .lote button:disabled { opacity: .45; cursor: not-allowed; }
</style>
</head>
<body>
<div class="topo">
    <div><h1>Autorização de pagamento</h1><small>@if ($link) Olá, {{ $destinatario ?? '' }}. Confira e aprove ou recuse cada nota. @else Notas de compra aguardando a decisão do diretor. @endif</small></div>
    <span class="vazio"></span>
    @unless ($link)<a href="{{ url('/suprimentos') }}">← Suprimentos</a>@endunless
</div>
<div class="corpo">
@if (!$disponivel)
    <div class="cartao"><div class="vazio-msg">As tabelas de autorização ainda não foram criadas nesta empresa. Execute a migration <b>2027_01_11_100000_create_sup_autorizacoes</b>.</div></div>
@else
    @unless ($link)
        <div class="param">
            <label><input type="checkbox" id="paramLigado" @checked($param) @disabled(!$podeConfigurar)> Exigir autorização digital para pagar títulos de compras</label>
            <small>Ligado: o financeiro recusa a baixa (pagamento) de título de nota de compra que não tenha sido aprovada pelo diretor. Desligado: só mostra se o título foi aprovado digitalmente.@unless ($podeConfigurar) Você não tem a permissão para alterar este parâmetro.@endunless</small>
        </div>
    @endunless

    <h2 class="t">Aguardando decisão ({{ count($pend) }})</h2>
    @if ($podeDecidir && count($pend) > 1)
        <div class="lote" id="lote" data-url="{{ $link ? url('/autorizar/' . $token . '/decidir-lote') : route('sup.autorizacoes.lote') }}">
            <label><input type="checkbox" id="selTodas"> Selecionar todas</label>
            <span class="qtd" id="selQtd">0 selecionadas · R$ 0,00</span>
            <button type="button" class="btn ok" data-lote="APROVADA" disabled>✔ Autorizar selecionadas</button>
            <button type="button" class="btn no" data-lote="RECUSADA" disabled>✖ Recusar selecionadas</button>
        </div>
    @endif
    @forelse ($pend as $i)
        @include('suprimentos._autorizacao_cartao', ['i' => $i, 'link' => $link, 'token' => $token, 'podeDecidir' => $podeDecidir, 'detalhe' => $i['detalhe'], 'm' => $m, 'd' => $d, 'dh' => $dh, 'q' => $q, 'rot' => $rot])
    @empty
        <div class="cartao"><div class="vazio-msg">Nenhuma nota aguardando autorização. ✔</div></div>
    @endforelse

    @if ($hist)
        <h2 class="t">Já decididas / encerradas</h2>
        @foreach ($hist as $i)
            @include('suprimentos._autorizacao_cartao', ['i' => $i, 'link' => $link, 'token' => $token, 'podeDecidir' => false, 'detalhe' => $i['detalhe'] ?? null, 'm' => $m, 'd' => $d, 'dh' => $dh, 'q' => $q, 'rot' => $rot])
        @endforeach
    @endif
@endif
</div>
<div id="docModal"><div class="box"><div class="mh"><span id="docTit"></span><button type="button" id="docFechar" title="Fechar">✕</button></div><div class="mb" id="docCorpo"></div></div></div>
<script>
(function () {
    var modal = document.getElementById('docModal'), corpo = document.getElementById('docCorpo'), tit = document.getElementById('docTit');
    document.querySelectorAll('.cartao .chips').forEach(function (box) {
        box.parentNode.querySelectorAll('.docs > details').forEach(function (d) {
            var s = d.querySelector('summary'), b = document.createElement('button');
            b.type = 'button'; b.className = 'chip'; b.innerHTML = s.innerHTML; b._d = d; box.appendChild(b);
        });
    });
    function fechar() { modal.classList.remove('on'); corpo.innerHTML = ''; }
    document.addEventListener('click', function (e) {
        var c = e.target.closest('.chip');
        if (c) {
            var d = c._d, s = d.querySelector('summary'), url = d.getAttribute('data-danfe');
            tit.innerHTML = s.innerHTML;
            corpo.innerHTML = d.querySelector('.conteudo').outerHTML;
            if (url) { corpo.insertAdjacentHTML('beforeend', '<iframe src="' + url + '"></iframe>'); }
            modal.classList.add('on'); return;
        }
        if (e.target === modal || e.target.id === 'docFechar') fechar();
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') fechar(); });
})();
</script>
<div id="msg"></div>
<script>
(function () {
    var CSRF = document.querySelector('meta[name=csrf-token]').content;
    function aviso(t, erro) { var m = document.getElementById('msg'); m.textContent = t; m.style.background = erro ? '#b91c1c' : '#1b2a3d'; m.style.display = 'block'; clearTimeout(aviso.t); aviso.t = setTimeout(function () { m.style.display = 'none'; }, 5000); }
    function post(url, dados) {
        return fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF}, body: JSON.stringify(dados || {})})
            .then(function (r) { return r.json().then(function (j) { if (!r.ok || j.ok === false) { throw new Error((j.erros || [j.message || 'Não foi possível concluir.']).join(' ')); } return j; }); });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-dec]'); if (!b) return;
        var dec = b.getAttribute('data-dec'), url = b.getAttribute('data-url');
        var botoes = b.parentNode.querySelectorAll('button');
        pedirSenha(dec, function (senha, motivo, erroFn, fim) {
            botoes.forEach(function (x) { x.disabled = true; });
            post(url, {decisao: dec, motivo: motivo, senha: senha}).then(function (j) { fim(); aviso(dec === 'APROVADA' ? 'Pagamento autorizado. Código ' + j.resultado.codigo + '.' : 'Pagamento recusado.'); setTimeout(function () { location.reload(); }, 1200); })
                .catch(function (err) { botoes.forEach(function (x) { x.disabled = false; }); erroFn(err.message); });
        });
    });
    // Janela de confirmação: pede a senha do sistema de quem decide (e o motivo, na recusa). A senha vai só nesta requisição.
    function pedirSenha(dec, enviar, titulo) {
        var rec = dec === 'RECUSADA', f = document.createElement('div');
        f.style.cssText = 'position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px';
        f.innerHTML = '<form autocomplete="off" style="background:#fff;border-radius:16px;max-width:420px;width:100%;padding:26px;box-shadow:0 20px 60px rgba(0,0,0,.35);font-family:inherit">' +
            '<div style="font-size:18px;font-weight:800;color:#0f2a4a;margin-bottom:4px">' + (titulo || (rec ? 'Recusar o pagamento' : 'Autorizar o pagamento')) + '</div>' +
            '<div style="font-size:13px;color:#64748b;margin-bottom:14px">Para confirmar que é você, digite a sua senha do sistema.</div>' +
            (rec ? '<label style="font-size:12px;font-weight:700;color:#475569">Motivo da recusa (obrigatório)</label><textarea id="pdMotivo" rows="3" style="width:100%;box-sizing:border-box;margin:4px 0 12px;padding:10px;border:1px solid #cbd5e1;border-radius:10px;font:inherit"></textarea>' : '') +
            '<label style="font-size:12px;font-weight:700;color:#475569">Senha</label><input id="pdSenha" type="password" autocomplete="current-password" style="width:100%;box-sizing:border-box;margin:4px 0 6px;padding:11px;border:1px solid #cbd5e1;border-radius:10px;font:inherit">' +
            '<div id="pdErro" style="min-height:18px;font-size:12.5px;color:#b91c1c;margin-bottom:10px"></div>' +
            '<div style="display:flex;gap:8px;justify-content:flex-end"><button type="button" id="pdCancela" style="padding:10px 16px;border:1px solid #cbd5e1;background:#fff;border-radius:10px;font-weight:700;cursor:pointer">Cancelar</button>' +
            '<button type="submit" id="pdOk" style="padding:10px 18px;border:0;border-radius:10px;font-weight:700;color:#fff;cursor:pointer;background:' + (rec ? '#b91c1c' : '#15803d') + '">' + (rec ? 'Confirmar recusa' : 'Confirmar autorização') + '</button></div></form>';
        document.body.appendChild(f);
        var senha = f.querySelector('#pdSenha'), erro = f.querySelector('#pdErro'), ok = f.querySelector('#pdOk');
        function fim() { if (f.parentNode) f.parentNode.removeChild(f); }
        function erroFn(t) { erro.textContent = t; ok.disabled = false; senha.value = ''; senha.focus(); }
        f.querySelector('#pdCancela').addEventListener('click', fim);
        f.querySelector('form').addEventListener('submit', function (ev) {
            ev.preventDefault();
            var mot = rec ? f.querySelector('#pdMotivo').value : '';
            if (rec && mot.trim().length < 5) { erro.textContent = 'Informe o motivo da recusa (mínimo de 5 caracteres).'; return; }
            if (!senha.value) { erro.textContent = 'Digite a sua senha.'; return; }
            erro.textContent = ''; ok.disabled = true; enviar(senha.value, mot, erroFn, fim);
        });
        (rec ? f.querySelector('#pdMotivo') : senha).focus();
    }
    // Decisão em lote: marca várias notas e confirma tudo com uma única senha.
    function marcadas() { return Array.prototype.slice.call(document.querySelectorAll('.sel-aut:checked')); }
    function atualizaLote() {
        var q = document.getElementById('selQtd'); if (!q) return;
        var s = marcadas(), tot = 0; s.forEach(function (c) { tot += parseFloat(c.getAttribute('data-valor')) || 0; });
        q.textContent = s.length + (s.length === 1 ? ' selecionada' : ' selecionadas') + ' · R$ ' + tot.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        document.querySelectorAll('[data-lote]').forEach(function (b) { b.disabled = !s.length; });
        var todas = document.querySelectorAll('.sel-aut'), t = document.getElementById('selTodas'); if (t) t.checked = todas.length > 0 && s.length === todas.length;
    }
    document.addEventListener('change', function (e) {
        if (e.target.id === 'selTodas') { document.querySelectorAll('.sel-aut').forEach(function (c) { c.checked = e.target.checked; }); }
        if (e.target.id === 'selTodas' || (e.target.classList && e.target.classList.contains('sel-aut'))) atualizaLote();
    });
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-lote]'); if (!b) return;
        var dec = b.getAttribute('data-lote'), url = document.getElementById('lote').getAttribute('data-url'), ids = marcadas().map(function (c) { return c.value; });
        if (!ids.length) return;
        var rotulo = (dec === 'RECUSADA' ? 'Recusar ' : 'Autorizar ') + ids.length + (ids.length === 1 ? ' pagamento' : ' pagamentos');
        pedirSenha(dec, function (senha, motivo, erroFn, fim) {
            post(url, {decisao: dec, motivo: motivo, senha: senha, ids: ids}).then(function (j) {
                fim();
                aviso(j.feitas + ' de ' + ids.length + (dec === 'APROVADA' ? ' autorizada(s)' : ' recusada(s)') + (j.erros.length ? '. Não foi possível: ' + j.erros.join(' | ') : '.'), j.erros.length > 0);
                setTimeout(function () { location.reload(); }, j.erros.length ? 5000 : 1400);
            }).catch(function (err) { erroFn(err.message); });
        }, rotulo);
    });
    atualizaLote();
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-cancelar]'); if (!b) return;
        if (!confirm('Cancelar este pedido de autorização?')) return;
        post(b.getAttribute('data-cancelar'), {}).then(function () { location.reload(); }).catch(function (err) { aviso(err.message, true); });
    });
    var p = document.getElementById('paramLigado');
    if (p) p.addEventListener('change', function () {
        var ligado = p.checked; p.disabled = true;
        post('{{ route('sup.autorizacoes.parametro') }}', {ligado: ligado ? 1 : 0}).then(function () { aviso(ligado ? 'Bloqueio ligado: títulos de compra só serão pagos com autorização digital.' : 'Bloqueio desligado.'); p.disabled = false; })
            .catch(function (err) { p.checked = !ligado; p.disabled = false; aviso(err.message, true); });
    });
})();
</script>
</body>
</html>
