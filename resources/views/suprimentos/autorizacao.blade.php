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
    .cab { padding: 12px 18px; } .cab > div:first-child { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; } .cab .nf { font-size: 17px; }
    .resumo { padding: 10px 18px; gap: 8px; } .resumo div { padding: 6px 10px; min-width: 0; } .resumo b { display: block; font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .chips { display: flex; flex-wrap: wrap; gap: 6px; padding: 2px 18px 12px; }
    .acoes .chips { padding: 0; flex: 1 1 360px; }
    .chip { padding: 6px 12px; font-size: 12.5px; } .chip small { display: none; } .chip.zero { color: #8a97a8; border-color: #e1e7ef; background: #f7f9fc; font-weight: 700; }
    .chip.on { background: #1769d8; color: #fff; border-color: #1769d8; }
    .det-btn { display: none; border: 1px solid #c9defa; background: #fff; color: #1769d8; border-radius: 10px; padding: 10px 14px; font-weight: 800; font-size: 14px; cursor: pointer; }
    .dmod { border: 1px solid #e4eaf2; border-radius: 10px; margin-top: 8px; } .dmod summary { padding: 11px 14px; } .dmod .conteudo { padding: 0 14px 12px; }
    .dmod .resumo { padding: 0; grid-template-columns: 1fr 1fr; } .dmod .resumo b { white-space: normal; }
    #docModal { position: fixed; inset: 0; background: rgba(15,30,50,.55); z-index: 50; display: none; align-items: center; justify-content: center; padding: 16px; }
    #docModal.on { display: flex; }
    #docModal .box { background: #fff; border-radius: 14px; width: min(1100px, 100%); max-height: 94vh; display: flex; flex-direction: column; box-shadow: 0 20px 60px rgba(0,0,0,.3); }
    #docModal .mh { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 14px 18px; border-bottom: 1px solid #e4eaf2; font-weight: 800; font-size: 15px; }
    #docModal .mh small { font-weight: 600; color: #6b7a8c; margin-left: 6px; }
    #docModal .mh button { border: 1px solid #dfe5ee; background: #fff; border-radius: 8px; width: 32px; height: 32px; cursor: pointer; font-size: 15px; }
    #docModal .mb { padding: 14px 18px 18px; overflow: auto; flex: 1; }
    #docModal .mb .conteudo { padding: 0; }
    #docModal iframe { width: 100%; height: 72vh; border: 1px solid #e4eaf2; border-radius: 8px; }
    #docModal { background: rgba(15,28,46,.5); -webkit-backdrop-filter: blur(5px); backdrop-filter: blur(5px); }
    #docModal.on .box { animation: docIn .18s ease-out; }
    @keyframes docIn { from { opacity: 0; transform: translateY(14px) scale(.98); } to { opacity: 1; transform: none; } }
    #docModal .box { border-radius: 18px; box-shadow: 0 30px 80px rgba(8,20,40,.35), 0 0 0 1px rgba(255,255,255,.4) inset; overflow: hidden; }
    #docModal .mh { padding: 16px 22px; border-bottom: 1px solid #e8eef6; background: linear-gradient(180deg, #fbfdff, #f3f8ff); font-size: 17px; letter-spacing: -.2px; }
    #docModal .mh .ic { display: inline-grid; place-items: center; width: 34px; height: 34px; border-radius: 10px; background: #e6f0ff; margin-right: 10px; font-size: 16px; vertical-align: middle; }
    #docModal .mh small { display: inline-block; background: #e6f0ff; color: #1769d8; border-radius: 99px; padding: 2px 10px; font-size: 12px; font-weight: 800; vertical-align: middle; }
    #docModal .mh button { border: 0; background: #eef2f7; color: #51627a; width: 34px; height: 34px; border-radius: 50%; font-size: 15px; transition: background .12s, color .12s; }
    #docModal .mh button:hover { background: #fde8e8; color: #b91c1c; }
    #docModal .mb { padding: 18px 22px 22px; background: #fff; }
    #docModal .mb .sub { background: #f4f8fd; border: 1px solid #e4ecf6; border-radius: 10px; padding: 9px 13px; margin: 0 0 12px; font-size: 12.5px; line-height: 1.5; }
    #docModal .mb table { border-collapse: separate; border-spacing: 0; border: 1px solid #e4eaf2; border-radius: 12px; overflow: hidden; margin-bottom: 12px; }
    #docModal .mb th { background: #f3f7fc; padding: 10px 12px; border-bottom: 1px solid #e4eaf2; font-size: 10.5px; }
    #docModal .mb td { padding: 10px 12px; border-bottom: 1px solid #eff3f8; font-size: 13px; }
    #docModal .mb tr:last-child td { border-bottom: 0; } #docModal .mb tbody tr:nth-child(even) td, #docModal .mb tr:nth-child(even) td { background: #fbfcfe; }
    #docModal .mb tr:hover td { background: #eef5ff; } #docModal .mb td.d, #docModal .mb th.d { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    #docModal iframe { border-radius: 12px; border: 1px solid #dbe4f0; background: #f3f6fa; }
    #docModal .dmod { border-radius: 12px; border-color: #e4ecf6; overflow: hidden; } #docModal .dmod[open] { box-shadow: 0 4px 14px rgba(15,40,80,.07); } #docModal .dmod summary { background: #fafcff; }
    @media (max-width: 700px) { #docModal .mh { padding: 14px 16px; font-size: 15px; } #docModal .mh .ic { width: 30px; height: 30px; } #docModal .mb { padding: 12px 14px 20px; } }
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
    /* caixas de seleção */
    .sel input, .lote input { -webkit-appearance: none; appearance: none; width: 24px; height: 24px; border: 2px solid #9fb0c4; border-radius: 7px; background: #fff; cursor: pointer; display: inline-grid; place-content: center; transition: background .12s, border-color .12s, box-shadow .12s; flex: none; margin: 0; }
    .sel input:hover, .lote input:hover { border-color: #15803d; }
    .sel input:focus-visible, .lote input:focus-visible { box-shadow: 0 0 0 3px rgba(21,128,61,.25); outline: none; }
    .sel input::after, .lote input::after { content: ''; width: 6px; height: 12px; border: solid #fff; border-width: 0 3px 3px 0; transform: rotate(45deg) scale(0); margin-top: -2px; transition: transform .12s; }
    .sel input:checked, .lote input:checked { background: #16a34a; border-color: #16a34a; }
    .sel input:checked::after, .lote input:checked::after { transform: rotate(45deg) scale(1); }
    .sel { gap: 8px; margin: 0; padding: 4px 12px 4px 4px; border-radius: 99px; border: 1px solid #dfe5ee; background: #fff; font-size: 12px; font-weight: 800; color: #5b6b80; }
    .sel::after { content: 'Selecionar'; }
    .sel:has(input:checked) { background: #e8f7ee; border-color: #86d3a3; color: #15803d; } .sel:has(input:checked)::after { content: 'Selecionada'; }
    .cartao:has(.sel-aut:checked) { border-color: #16a34a; box-shadow: 0 0 0 2px rgba(22,163,74,.25), 0 2px 10px rgba(15,40,80,.06); }
    .lote label { padding: 4px 14px 4px 6px; border-radius: 99px; border: 1px solid #dfe5ee; background: #f7faff; }
    .lote label:has(input:checked) { background: #e8f7ee; border-color: #86d3a3; color: #15803d; }
    .lote button:disabled { opacity: .45; cursor: not-allowed; }
    @media (max-width: 700px) {
        .cartao .resumo, .cartao .chips { display: none !important; }
        .det-btn { display: block; width: 100%; }
        .cab { padding: 12px 14px; gap: 6px; } .cab .valor { width: 100%; text-align: left; display: flex; align-items: baseline; gap: 8px; } .cab .valor span { display: inline; }
        .cab .forn b { font-size: 15px; } .cab .forn span { display: block; margin-top: 2px; }
        .acoes { padding: 12px 14px; } .acoes .btn { flex: 1 1 45%; padding: 12px 10px; }
        .cartao { border-radius: 12px; margin-bottom: 12px; }
        #docModal .mh { position: sticky; top: 0; z-index: 2; } #docModal .mh::before { content: ''; position: absolute; left: 50%; top: 6px; width: 38px; height: 4px; margin-left: -19px; border-radius: 4px; background: #cfd8e4; }
        #docModal .mh { padding-top: 20px; }
        #docModal .dmod .resumo, #docModal .mb > .resumo { display: grid !important; grid-template-columns: 1fr 1fr; gap: 8px; margin-bottom: 4px; }
        #docModal .mb > .resumo div { background: #f4f8fd; border: 1px solid #e4ecf6; border-radius: 10px; padding: 8px 10px; }
        #docModal .mb > .resumo div:first-child, #docModal .mb > .resumo div:nth-child(2) { grid-column: 1 / -1; }
        #docModal .mb > .resumo b { font-size: 12.5px; }
        .dmod summary small { display: none; } .dmod summary { font-size: 14px; padding: 13px 14px; } .dmod summary::after { content: ''; margin-left: auto; }
        #docModal .mb table, #docModal .mb tbody { display: block; border: 0; border-radius: 0; }
        #docModal .mb tr:first-child:has(th) { display: none; }
        #docModal .mb tr { display: grid; grid-template-columns: repeat(3, 1fr); gap: 2px 8px; padding: 10px 12px; margin-bottom: 8px; border: 1px solid #e4ecf6; border-radius: 12px; background: #fff; }
        #docModal .mb tr:nth-child(even) td, #docModal .mb tr:hover td { background: transparent; }
        #docModal .mb td { display: block; padding: 0; border: 0; font-size: 13px; text-align: left; }
        #docModal .mb td:first-child { grid-column: 1 / -1; font-weight: 700; color: #1b2a3d; margin-bottom: 4px; }
        #docModal .mb td[data-l]:not(:first-child)::before { content: attr(data-l); display: block; font-size: 9.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .4px; color: #8392a6; }
        #docModal .mb td.d { text-align: left; }
        #docModal .mb tr:last-child { background: #f4f8fd; }
        #docModal .mb table.seq tr { grid-template-columns: 32px 1fr auto; align-items: center; } #docModal .mb table.seq td:first-child { grid-column: auto; margin: 0; color: #8392a6; } #docModal .mb table.seq td[data-l]::before { display: none !important; }
    #docModal { padding: 0; align-items: flex-end; } #docModal .box { width: 100%; max-height: 92vh; border-radius: 16px 16px 0 0; }
        #docModal .mb { padding: 10px 12px 18px; } #docModal table { font-size: 12px; }
    }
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
        var cart = box.closest('.cartao');
        cart.querySelectorAll('.docs > details').forEach(function (d) {
            var s = d.querySelector('summary'), b = document.createElement('button');
            b.type = 'button'; b.className = 'chip' + (/\(0\)/.test(s.textContent) ? ' zero' : ''); b.innerHTML = s.innerHTML; b._d = d; box.appendChild(b);
        });
        var dt = document.createElement('button'); dt.type = 'button'; dt.className = 'det-btn'; dt._cart = cart; dt.innerHTML = '🔎 Detalhar nota';
        var ac = cart.querySelector('.acoes');
        if (ac) { ac.insertBefore(box, ac.firstChild); ac.insertBefore(dt, ac.firstChild); dt.style.flexBasis = '100%'; } else { box.parentNode.insertBefore(dt, box.nextSibling); dt.style.margin = '0 14px 14px'; dt.style.width = 'calc(100% - 28px)'; }
    });
    function icone(t) { t = t.toLowerCase(); return t.indexOf('danfe') === 0 ? '🧾' : t.indexOf('itens') === 0 ? '📦' : t.indexOf('pagamento') === 0 ? '💳' : t.indexOf('pedido') === 0 ? '🛒' : t.indexOf('solicit') === 0 ? '📝' : t.indexOf('or') === 0 ? '📊' : '📄'; }
    function decorar() {
        corpo.querySelectorAll('table').forEach(function (t) {
            var ths = Array.prototype.map.call(t.querySelectorAll('tr:first-child th'), function (h) { return h.textContent.trim(); });
            if (ths[0] === '#') t.className += ' seq';
            t.querySelectorAll('tr').forEach(function (tr) { Array.prototype.forEach.call(tr.querySelectorAll('td'), function (td, i) { if (ths[i]) td.setAttribute('data-l', ths[i]); }); });
        });
    }
    function fechar() { modal.classList.remove('on'); corpo.innerHTML = ''; }
    document.addEventListener('click', function (e) {
        var dtb = e.target.closest('.det-btn');
        if (dtb) {
            var ct = dtb._cart, h = '', rs = ct.querySelector('.resumo');
            tit.innerHTML = '<span class="ic">🔎</span>' + ct.querySelector('.nf').textContent.trim();
            if (rs) h += rs.outerHTML;
            ct.querySelectorAll('.docs > details').forEach(function (d) {
                var url = d.getAttribute('data-danfe');
                h += '<details class="dmod">' + d.querySelector('summary').outerHTML + d.querySelector('.conteudo').outerHTML.replace(/<\/div>$/, (url ? '<div style="margin-top:8px"><a class="btn sec" target="_blank" rel="noopener" href="' + url + '">Ver DANFE</a></div>' : '') + '</div>') + '</details>';
            });
            corpo.innerHTML = h; decorar(); modal.classList.add('on'); return;
        }
        var c = e.target.closest('.chip');
        if (c) {
            var d = c._d, s = d.querySelector('summary'), url = d.getAttribute('data-danfe');
            tit.innerHTML = '<span class="ic">' + icone(s.textContent) + '</span>' + s.innerHTML;
            corpo.innerHTML = d.querySelector('.conteudo').outerHTML;
            decorar();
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
