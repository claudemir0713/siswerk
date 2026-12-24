@extends('layouts.model')
@section('content')
@push('styles')
<style>
.alx { max-width: 760px; margin: 0 auto; padding: 8px 4px 120px; }
.alx-head { display: flex; align-items: center; gap: 12px; margin: 6px 0 14px; }
.alx-ico { width: 44px; height: 44px; border-radius: 12px; background: #e8f0fe; color: #1a5fd0; display: flex; align-items: center; justify-content: center; font-size: 20px; flex: none; }
.alx-head h1 { font-size: 20px; margin: 0; font-weight: 700; color: #1f2d3d; }
.alx-head p { margin: 2px 0 0; font-size: 13px; color: #6b7a8c; }
.alx-card { background: #fff; border: 1px solid #e3e9f0; border-radius: 14px; padding: 14px; margin-bottom: 12px; box-shadow: 0 1px 2px rgba(20, 40, 70, .04); }
.alx-lbl { display: block; font-size: 12px; font-weight: 600; color: #52627a; margin: 0 0 5px; text-transform: uppercase; letter-spacing: .02em; }
.alx-in { width: 100%; height: 48px; border: 1px solid #cfd8e3; border-radius: 10px; padding: 0 12px; font-size: 16px; background: #fff; color: #1f2d3d; }
.alx-in:focus { outline: none; border-color: #1a5fd0; box-shadow: 0 0 0 3px rgba(26, 95, 208, .15); }
textarea.alx-in { height: auto; min-height: 70px; padding: 10px 12px; resize: vertical; }
.alx-row { display: grid; grid-template-columns: 1fr; gap: 12px; }
@media (min-width: 560px) { .alx-row.dois { grid-template-columns: 1.6fr 1fr; } }
.alx-item { position: relative; background: #fff; border: 1px solid #e3e9f0; border-left: 4px solid #1a5fd0; border-radius: 14px; padding: 12px; margin-bottom: 10px; }
.alx-item.novo { border-left-color: #e08a00; }
.alx-item-top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; font-size: 12px; color: #6b7a8c; font-weight: 600; }
.alx-tag { display: none; background: #fff3dc; color: #a35f00; border-radius: 20px; padding: 2px 9px; font-size: 11px; margin-left: 8px; }
.alx-item.novo .alx-tag { display: inline-block; }
.alx-del { border: 0; background: #fdecec; color: #c0392b; width: 36px; height: 36px; border-radius: 10px; font-size: 15px; }
.alx-busca { position: relative; }
.alx-lista { position: absolute; z-index: 30; left: 0; right: 0; top: 52px; background: #fff; border: 1px solid #cfd8e3; border-radius: 10px; box-shadow: 0 8px 24px rgba(20, 40, 70, .14); max-height: 260px; overflow-y: auto; display: none; }
.alx-lista button { display: block; width: 100%; text-align: left; border: 0; border-bottom: 1px solid #eef2f6; background: #fff; padding: 12px; font-size: 15px; color: #1f2d3d; }
.alx-lista button small { color: #6b7a8c; margin-left: 6px; }
.alx-lista button:hover, .alx-lista button:active { background: #f1f6ff; }
.alx-lista .alx-usar { color: #a35f00; font-weight: 600; background: #fffaf0; }
.alx-qu { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 10px; }
.alx-un { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.alx-un button { border: 1px solid #cfd8e3; background: #f7f9fc; border-radius: 20px; padding: 6px 12px; font-size: 13px; color: #3b4b61; }
.alx-add { width: 100%; height: 50px; border: 2px dashed #b6c5d8; background: #f7faff; color: #1a5fd0; border-radius: 12px; font-weight: 700; font-size: 15px; margin-bottom: 14px; }
.alx-bar { position: fixed; left: 0; right: 0; bottom: 0; z-index: 900; padding: 22px 12px calc(12px + env(safe-area-inset-bottom)); background: linear-gradient(to top, #f2f5f9 72%, rgba(242, 245, 249, 0)); pointer-events: none; }
.alx-bar .alx-env { pointer-events: auto; }
.alx-bar .alx-env { width: 100%; height: 56px; border: 0; border-radius: 12px; background: #1a5fd0; color: #fff; font-size: 17px; font-weight: 700; box-shadow: 0 6px 16px rgba(26, 95, 208, .28); }
.alx-bar .alx-env:disabled { opacity: .6; }
.alx-pz { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.alx-pz button { border: 1px solid #cfd8e3; background: #f7f9fc; border-radius: 20px; padding: 6px 12px; font-size: 13px; color: #3b4b61; }
.alx-pz button.on { background: #1a5fd0; border-color: #1a5fd0; color: #fff; }
.alx-step { display: grid; grid-template-columns: 56px 1fr 56px; gap: 6px; }
.alx-step button { border: 1px solid #cfd8e3; background: #f7f9fc; border-radius: 10px; font-size: 22px; font-weight: 700; color: #1a5fd0; height: 56px; }
.alx-step .alx-in { text-align: center; font-weight: 600; }
.alx-cnt { font-size: 12px; font-weight: 600; color: #6b7a8c; margin: 4px 2px 8px; }
.alx-h2 { font-size: 15px; font-weight: 700; color: #1f2d3d; margin: 22px 0 8px; }
.alx-rec { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 0; border-bottom: 1px solid #eef2f6; font-size: 14px; }
.alx-rec:last-child { border-bottom: 0; }
.alx-rec b { color: #1f2d3d; }
.alx-rec small { color: #6b7a8c; display: block; }
.alx-st { border-radius: 20px; padding: 3px 10px; font-size: 12px; font-weight: 600; background: #e8f0fe; color: #1a5fd0; white-space: nowrap; }
.alx-st.ok { background: #e3f6ea; color: #1b7a43; }
.alx-st.no { background: #fdecec; color: #c0392b; }
.alx input.alx-in, .alx select.alx-in { height: 56px !important; box-sizing: border-box !important; }
.alx textarea.alx-in { box-sizing: border-box !important; }
.alx .chosen-container { width: 100% !important; }
.alx .chosen-container-single .chosen-single { height: 56px !important; line-height: 54px !important; box-sizing: border-box !important; border-radius: 10px; border: 1px solid #cfd8e3; font-size: 16px; background: #fff; box-shadow: none; padding: 0 12px; }
.alx .chosen-container-single .chosen-single span { margin-right: 26px; }
.alx .chosen-container-single .chosen-single div { width: 26px; }
.alx .chosen-container-single .chosen-single div { display: none !important; }
.alx .chosen-container-single .chosen-single { position: relative; }
.alx .chosen-container-single .chosen-single::after { content: ''; position: absolute; right: 18px; top: 50%; width: 8px; height: 8px; border-right: 2px solid #6b7a8c; border-bottom: 2px solid #6b7a8c; transform: translateY(-75%) rotate(45deg); transition: transform .15s; }
.alx .chosen-container-active.chosen-with-drop .chosen-single::after { transform: translateY(-25%) rotate(225deg); }
.alx .chosen-container .chosen-drop { border-radius: 0 0 10px 10px; }
.alx .chosen-container .chosen-results li { padding: 12px; font-size: 15px; }
.alx .chosen-container .chosen-search input { height: 40px; font-size: 15px; }
.alx .chosen-container-active .chosen-single { border-color: #1a5fd0; box-shadow: 0 0 0 3px rgba(26, 95, 208, .15); }

/* ---- acabamento visual ---- */
.alx { --az: #1a5fd0; --az2: #0f3f94; --tx: #1b2a3d; --mu: #6b7a8c; --bd: #e4eaf2; }
.alx-head { background: linear-gradient(135deg, #0f3f94 0%, #1a5fd0 60%, #3b82f6 100%); border-radius: 18px; padding: 18px 20px; margin: 6px 0 16px; box-shadow: 0 10px 24px rgba(26, 95, 208, .22); position: relative; overflow: hidden; }
.alx-head::after { content: ''; position: absolute; right: -30px; top: -40px; width: 160px; height: 160px; border-radius: 50%; background: rgba(255, 255, 255, .08); }
.alx-head .alx-ico { background: rgba(255, 255, 255, .18); color: #fff; width: 50px; height: 50px; font-size: 22px; backdrop-filter: blur(4px); }
.alx-head h1 { color: #fff; font-size: 22px; letter-spacing: -.01em; }
.alx-head p { color: rgba(255, 255, 255, .82); font-size: 13.5px; }
.alx-card { border: 1px solid var(--bd); border-radius: 16px; padding: 16px; box-shadow: 0 2px 10px rgba(20, 40, 70, .05); }
.alx-lbl { color: var(--mu); font-size: 11.5px; letter-spacing: .06em; }
.alx-in { border: 1.5px solid #d5deea; border-radius: 12px; background: #fbfcfe; transition: border-color .15s, box-shadow .15s, background .15s; }
.alx-in:hover { border-color: #b7c6da; }
.alx-in:focus { background: #fff; border-color: var(--az); box-shadow: 0 0 0 4px rgba(26, 95, 208, .13); }
.alx .chosen-container-single .chosen-single { border: 1.5px solid #d5deea; border-radius: 12px; background: #fbfcfe; }
.alx .chosen-container-active .chosen-single { border-color: var(--az); background: #fff; box-shadow: 0 0 0 4px rgba(26, 95, 208, .13); }
.alx-item { border: 1px solid var(--bd); border-left: 0; border-radius: 16px; padding: 14px 14px 16px; box-shadow: 0 2px 10px rgba(20, 40, 70, .05); animation: alxIn .22s ease-out; }
.alx-item::before { content: ''; position: absolute; left: 0; top: 14px; bottom: 14px; width: 4px; border-radius: 0 4px 4px 0; background: var(--az); }
.alx-item.novo::before { background: #f59e0b; }
@keyframes alxIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
.alx-item-top { color: var(--tx); font-size: 13px; }
.alx-num { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; border-radius: 50%; background: #e8f0fe; color: var(--az); font-size: 13px; margin-right: 8px; }
.alx-item.novo .alx-num { background: #fff3dc; color: #a35f00; }
.alx-tag { background: #fff3dc; color: #a35f00; font-weight: 700; }
.alx-del { background: #fff; border: 1px solid #f3cfcf; color: #c0392b; border-radius: 50%; width: 34px; height: 34px; transition: background .15s; }
.alx-del:hover { background: #fdecec; }
.alx-lista { border: 0; border-radius: 14px; box-shadow: 0 14px 34px rgba(20, 40, 70, .18); overflow-x: hidden; }
.alx-lista button { padding: 13px 14px; }
.alx-un button, .alx-pz button { border: 1px solid #dbe3ee; background: #fff; transition: all .15s; }
.alx-un button:hover, .alx-pz button:hover { border-color: var(--az); color: var(--az); background: #f1f6ff; }
.alx-pz button.on { background: var(--az); border-color: var(--az); color: #fff; box-shadow: 0 3px 8px rgba(26, 95, 208, .3); }
.alx-step button { background: #fff; border: 1.5px solid #d5deea; border-radius: 12px; transition: all .15s; }
.alx-step button:active { background: #e8f0fe; border-color: var(--az); }
.alx-add { border: 2px dashed #b9cbe6; background: #f5f9ff; border-radius: 14px; transition: all .15s; }
.alx-add:hover { background: #eaf2ff; border-color: var(--az); }
.alx-bar .alx-env { background: linear-gradient(135deg, #1a5fd0, #2f7bf0); border-radius: 14px; box-shadow: 0 10px 22px rgba(26, 95, 208, .32); transition: transform .1s, box-shadow .15s; }
.alx-bar .alx-env:active { transform: scale(.985); }
.alx-h2 { font-size: 13px; text-transform: uppercase; letter-spacing: .06em; color: var(--mu); margin: 26px 4px 8px; }
.alx-rec { padding: 12px 4px; }
.alx-st { background: #e8f0fe; font-size: 11.5px; padding: 4px 11px; }
.alx-cnt { margin: 6px 4px 10px; text-transform: uppercase; letter-spacing: .06em; font-size: 11.5px; }
@media (max-width: 560px) { .alx-head { border-radius: 16px; padding: 15px 16px; } .alx-head h1 { font-size: 19px; } .alx-card { padding: 14px; } }

/* ---- folha de busca da obra (celular) ---- */
.alx-pick { display: none; width: 100%; align-items: center; justify-content: space-between; gap: 10px; text-align: left; cursor: pointer; padding: 0 14px; }
.alx-pick span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.alx-pick span.vazio { color: #8a97a8; }
.alx-pick i { color: #6b7a8c; font-size: 13px; flex: none; }
.alx-sheet-bg { position: fixed; inset: 0; z-index: 2000; background: #fff; display: none; align-items: stretch; height: 100%; }
.alx-sheet-bg.on { display: flex; }
.alx-sheet { width: 100%; height: 100%; background: #fff; display: flex; flex-direction: column; animation: alxUp .2s ease-out; }
@keyframes alxUp { from { transform: translateY(40px); opacity: .6; } to { transform: none; opacity: 1; } }
.alx-sheet-top { padding: 14px 16px 6px; border-bottom: 1px solid #eef2f6; flex: none; }
.alx-sheet-grip { display: none; }
.alx-sheet-tt { display: flex; align-items: center; justify-content: space-between; font-size: 18px; font-weight: 700; color: #1b2a3d; margin-bottom: 12px; }
.alx-sheet-x { border: 0; background: #eef2f7; color: #52627a; width: 38px; height: 38px; border-radius: 50%; font-size: 16px; }
.alx-sheet-busca { position: relative; }
.alx-sheet-busca i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #8a97a8; }
.alx-sheet-busca input { width: 100%; height: 52px; box-sizing: border-box; border: 1.5px solid #d5deea; border-radius: 14px; padding: 0 40px 0 40px; font-size: 16px; background: #f5f8fc; color: #1b2a3d; }
.alx-sheet-busca input:focus { outline: none; border-color: #1a5fd0; background: #fff; box-shadow: 0 0 0 4px rgba(26, 95, 208, .13); }
.alx-sheet-busca .lim { position: absolute; right: 8px; top: 50%; transform: translateY(-50%); border: 0; background: #dfe6f0; color: #52627a; width: 28px; height: 28px; border-radius: 50%; font-size: 12px; display: none; }
.alx-sheet-n { font-size: 12px; color: #6b7a8c; font-weight: 600; margin: 10px 2px 2px; text-transform: uppercase; letter-spacing: .05em; }
.alx-sheet-list { flex: 1 1 auto; min-height: 0; overflow-y: auto; -webkit-overflow-scrolling: touch; padding: 4px 10px calc(14px + env(safe-area-inset-bottom)); }
.alx-op { display: flex; align-items: center; gap: 12px; width: 100%; text-align: left; border: 0; background: #fff; padding: 14px 8px; border-bottom: 1px solid #eef2f6; font-size: 16px; color: #1b2a3d; min-height: 58px; }
.alx-op:active { background: #eef4ff; }
.alx-op b { background: #e8f0fe; color: #1a5fd0; border-radius: 8px; padding: 4px 8px; font-size: 13px; flex: none; }
.alx-op span { flex: 1; line-height: 1.25; }
.alx-op i { color: #1a5fd0; flex: none; }
.alx-op.sel { background: #f1f6ff; }
.alx-op mark { background: #fff1b8; color: inherit; border-radius: 3px; padding: 0 1px; }
.alx-vazio { text-align: center; color: #6b7a8c; padding: 28px 10px; font-size: 15px; }
body.alx-trava { overflow: hidden; }
.alx-aviso { padding: 14px; font-size: 14px; color: #6b7a8c; }
</style>
@endpush

<div class="alx">
    <div class="alx-head">
        <span class="alx-ico"><i class="fas fa-dolly-flatbed"></i></span>
        <div>
            <h1>Solicitar compra</h1>
            <p>Escolha a obra, informe o que precisa e envie.</p>
        </div>
    </div>

    <div class="alx-card">
        <div class="alx-row dois">
            <div>
                <label class="alx-lbl" for="alxObra">Obra</label>
                <select id="alxObra" class="alx-in">
                    @if ($obras->count() !== 1)<option value="">Selecione a obra</option>@endif
                    @foreach ($obras as $obra)
                        <option value="{{ $obra->Cod }}" {{ $obras->count() === 1 ? 'selected' : '' }}>{{ $obra->Cod }} - {{ $obra->Ca }}</option>
                    @endforeach
                </select>
                <button type="button" class="alx-in alx-pick" id="alxObraBtn"><span class="vazio">Selecione a obra</span><i class="fas fa-chevron-down"></i></button>
            </div>
            <div>
                <label class="alx-lbl" for="alxPrazo">Para quando</label>
                <input type="date" id="alxPrazo" class="alx-in" value="{{ $prazo }}" min="{{ $hoje }}">
                <div class="alx-pz" id="alxPz"><button type="button" data-d="0">Hoje</button><button type="button" data-d="1">Amanhã</button><button type="button" data-d="3">3 dias</button><button type="button" data-d="7">7 dias</button><button type="button" data-d="15">15 dias</button></div>
            </div>
        </div>
    </div>

    <div class="alx-cnt" id="alxCnt"></div>
    <div id="alxItens"></div>
    <button type="button" class="alx-add" id="alxAdd"><i class="fas fa-plus"></i> Adicionar item</button>

    <div class="alx-card">
        <label class="alx-lbl" for="alxObs">Observação (opcional)</label>
        <textarea id="alxObs" class="alx-in" placeholder="Ex.: urgente, entregar no bloco B"></textarea>
    </div>

    <div class="alx-h2">Minhas solicitações</div>
    <div class="alx-card" style="padding-top:4px;padding-bottom:4px">
        @forelse ($recentes as $r)
            @php
                $cl = in_array($r->status, ['PEDIDO GERADO'], true) ? 'ok' : ($r->status === 'CANCELADO' ? 'no' : '');
            @endphp
            <div class="alx-rec">
                <div>
                    <b>{{ $r->nr_solicitacao }}</b>
                    <small>{{ $r->obra }} · {{ date('d/m/Y', strtotime($r->data_solicitacao)) }} · {{ $r->qtd_itens }} {{ $r->qtd_itens == 1 ? 'item' : 'itens' }}</small>
                </div>
                <span class="alx-st {{ $cl }}">{{ ucfirst(mb_strtolower($r->status)) }}</span>
            </div>
        @empty
            <div class="alx-rec" style="color:#6b7a8c">Você ainda não enviou nenhuma solicitação.</div>
        @endforelse
    </div>
    <div class="alx-bar"><button type="button" class="alx-env" id="alxEnviar"><i class="fas fa-paper-plane"></i> <span id="alxEnvTxt">Enviar solicitação</span></button></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var URL_BUSCA = {!! json_encode(route('solicitacaoCompra.produtosAlmoxarifado')) !!};
    var URL_ENVIO = {!! json_encode(route('solicitacaoCompra.store')) !!};
    var HOJE = {!! json_encode($hoje) !!};
    var UNID = ['un', 'kg', 'sc', 'm', 'm²', 'm³', 'cx', 'L', 'pç', 'rl'];
    var seq = 0, timer = null;

    function esc(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function aviso(tipo, titulo, msg) {
        Swal.fire({ type: tipo, icon: tipo, title: titulo, html: msg, confirmButtonText: 'OK' });
    }


    // Celular/tablet estreito: a busca da obra abre numa folha em tela cheia, mais facil de tocar que o Chosen.
    var MOBILE = window.matchMedia('(max-width: 820px)').matches;
    if (MOBILE) {
        var $sel = $('#alxObra').hide(), $btn = $('#alxObraBtn').css('display', 'flex');
        var obras = $sel.find('option').filter(function () { return this.value !== ''; }).map(function () { return { id: this.value, txt: $(this).text() }; }).get();
        var semAcento = function (t) { return String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
        var $bg = $('<div class="alx-sheet-bg"><div class="alx-sheet"><div class="alx-sheet-top"><div class="alx-sheet-grip"></div>' +
            '<div class="alx-sheet-tt"><span>Escolha a obra</span><button type="button" class="alx-sheet-x" aria-label="Fechar"><i class="fas fa-times"></i></button></div>' +
            '<div class="alx-sheet-busca"><i class="fas fa-search"></i><input type="search" placeholder="Buscar por nome ou código" autocomplete="off"><button type="button" class="lim" aria-label="Limpar"><i class="fas fa-times"></i></button></div>' +
            '<div class="alx-sheet-n"></div></div><div class="alx-sheet-list"></div></div></div>').appendTo('body');
        var $in = $bg.find('input'), $lim = $bg.find('.lim'), $lista = $bg.find('.alx-sheet-list'), $n = $bg.find('.alx-sheet-n');
        var marcar = function (txt, termo) {
            if (!termo) return esc(txt);
            var i = semAcento(txt).indexOf(termo);
            if (i < 0) return esc(txt);
            return esc(txt.slice(0, i)) + '<mark>' + esc(txt.slice(i, i + termo.length)) + '</mark>' + esc(txt.slice(i + termo.length));
        };
        var desenhar = function () {
            var termo = semAcento($.trim($in.val())), atual = $sel.val(), h = '', c = 0;
            $lim.toggle(!!$in.val());
            obras.forEach(function (o) {
                if (termo && semAcento(o.txt).indexOf(termo) < 0) return;
                c++;
                var p = o.txt.indexOf(' - '), cod = p > 0 ? o.txt.slice(0, p) : '', nome = p > 0 ? o.txt.slice(p + 3) : o.txt;
                h += '<button type="button" class="alx-op' + (o.id === atual ? ' sel' : '') + '" data-id="' + esc(o.id) + '">' +
                    (cod ? '<b>' + esc(cod) + '</b>' : '') + '<span>' + marcar(nome, termo) + '</span>' + (o.id === atual ? '<i class="fas fa-check"></i>' : '') + '</button>';
            });
            $lista.html(h || '<div class="alx-vazio"><i class="fas fa-search"></i><br>Nenhuma obra encontrada para «' + esc($in.val()) + '»</div>');
            $n.text(c + (c === 1 ? ' obra' : ' obras'));
        };
        var rotulo = function () {
            var o = obras.filter(function (x) { return x.id === $sel.val(); })[0];
            $btn.find('span').text(o ? o.txt : 'Selecione a obra').toggleClass('vazio', !o);
        };
        var ajustar = function () {
            var vv = window.visualViewport;
            if (vv) { $bg.css({ top: vv.offsetTop + 'px', height: vv.height + 'px' }); } else { $bg.css({ top: 0, height: window.innerHeight + 'px' }); }
        };
        if (window.visualViewport) { window.visualViewport.addEventListener('resize', ajustar); window.visualViewport.addEventListener('scroll', ajustar); }
        var abrir = function () { $in.val(''); desenhar(); ajustar(); $bg.addClass('on'); $('body').addClass('alx-trava'); ajustar(); setTimeout(function () { $in.trigger('focus'); ajustar(); }, 120); };
        var fechar = function () { $bg.removeClass('on'); $('body').removeClass('alx-trava'); $in.trigger('blur'); };
        $btn.on('click', abrir);
        $bg.on('click', '.alx-sheet-x', fechar).on('click', function (e) { if (e.target === this) fechar(); });
        $in.on('input', desenhar);
        $lim.on('click', function () { $in.val('').trigger('focus'); desenhar(); });
        $lista.on('click', '.alx-op', function () { $sel.val($(this).data('id')); rotulo(); fechar(); });
        rotulo();
    } else if ($.fn.chosen) {
        $('#alxObra').chosen({ width: '100%', search_contains: true, no_results_text: 'Nenhuma obra encontrada' });
    }

    function novoItem() {
        seq++;
        var n = $('#alxItens .alx-item').length + 1;
        var h = '<div class="alx-item" data-id="">' +
            '<div class="alx-item-top"><span><span class="alx-num"><b class="alx-n">' + n + '</b></span>Item<span class="alx-tag">item novo</span></span>' +
            '<button type="button" class="alx-del" aria-label="Remover item"><i class="fas fa-times"></i></button></div>' +
            '<div class="alx-busca"><input type="text" class="alx-in alx-desc" placeholder="Digite o material (ex.: cimento)" autocomplete="off">' +
            '<div class="alx-lista"></div></div>' +
            '<div class="alx-qu"><div><label class="alx-lbl">Quantidade</label><div class="alx-step"><button type="button" class="alx-mn" aria-label="Diminuir">−</button><input type="text" inputmode="decimal" class="alx-in alx-qtd" placeholder="0"><button type="button" class="alx-pl" aria-label="Aumentar">+</button></div></div>' +
            '<div><label class="alx-lbl">Unidade</label><input type="text" class="alx-in alx-und" list="alxUnidades" maxlength="10" placeholder="un"></div></div>' +
            '<div class="alx-un">' + UNID.map(function (u) { return '<button type="button" data-u="' + esc(u) + '">' + esc(u) + '</button>'; }).join('') + '</div>' +
            '</div>';
        var $i = $(h).appendTo('#alxItens');
        return $i;
    }
    function renumerar() { $('#alxItens .alx-item').each(function (i) { $(this).find('.alx-n').text(i + 1); }); }

    $('body').append('<datalist id="alxUnidades">' + UNID.map(function (u) { return '<option value="' + esc(u) + '">'; }).join('') + '</datalist>');

    $('#alxAdd').on('click', function () { novoItem().find('.alx-desc').focus(); });
    $('#alxItens').on('click', '.alx-del', function () {
        var $it = $(this).closest('.alx-item');
        if ($('#alxItens .alx-item').length === 1) { $it.find('input').val(''); $it.attr('data-id', '').removeClass('novo'); return; }
        $it.remove(); renumerar();
    });
    $('#alxItens').on('click', '.alx-un button', function () {
        $(this).closest('.alx-item').find('.alx-und').val($(this).data('u'));
    });

    // Busca de produto: escolher preenche a unidade; o que nao existir vira "item novo".
    $('#alxItens').on('input', '.alx-desc', function () {
        var $in = $(this), $it = $in.closest('.alx-item'), $l = $it.find('.alx-lista'), termo = $.trim($in.val());
        $it.attr('data-id', '').removeClass('novo');
        clearTimeout(timer);
        if ($it.data('xhr')) { $it.data('xhr').abort(); $it.removeData('xhr'); }
        if (termo.length < 3) {
            if (termo.length) { $l.html('<div class="alx-aviso">Digite ao menos 3 letras para buscar…</div>').show(); } else { $l.hide().empty(); }
            return;
        }
        timer = setTimeout(function () {
            $l.html('<div class="alx-aviso"><i class="fas fa-circle-notch fa-spin"></i> Buscando…</div>').show();
            var xhr = $.ajax({ url: URL_BUSCA, data: { termo: termo }, timeout: 12000, global: false, semSalvando: true });
            $it.data('xhr', xhr);
            xhr.done(function (r) {
                if ($.trim($in.val()) !== termo) return;
                var h = '';
                if (r.ignorados && r.ignorados.length) { h += '<div class="alx-aviso">Sem resultado exato. Ignorei: <b>' + esc(r.ignorados.join(', ')) + '</b></div>'; }
                (r.produtos || []).slice(0, 12).forEach(function (p) {
                    h += '<button type="button" data-id="' + esc(p.Id) + '" data-d="' + esc(p.Descricao) + '" data-u="' + esc(p.und || '') + '">' + esc(p.Descricao) + '<small>' + esc(p.und || '') + '</small></button>';
                });
                h += '<button type="button" class="alx-usar" data-novo="1"><i class="fas fa-plus-circle"></i> Usar «' + esc(termo) + '» como item novo</button>';
                $l.html(h).show();
            }).fail(function (x, st) {
                if (st === 'abort') return;
                $l.html('<div class="alx-aviso">Não deu para buscar agora.</div><button type="button" class="alx-usar" data-novo="1"><i class="fas fa-plus-circle"></i> Usar «' + esc(termo) + '» como item novo</button>').show();
            });
        }, 400);
    });
    $('#alxItens').on('click', '.alx-lista button', function () {
        var $b = $(this), $it = $b.closest('.alx-item');
        if ($b.data('novo')) {
            $it.addClass('novo').attr('data-id', '');
        } else {
            $it.attr('data-id', $b.data('id')).removeClass('novo');
            $it.find('.alx-desc').val($b.data('d'));
            $it.find('.alx-und').val($b.data('u'));
        }
        $it.find('.alx-lista').hide().empty();
        $it.find('.alx-qtd').focus();
    });
    $(document).on('click', function (e) { if (!$(e.target).closest('.alx-busca').length) $('.alx-lista').hide(); });

    $('#alxEnviar').on('click', function () {
        var obra = $('#alxObra').val(), prazo = $('#alxPrazo').val(), itens = [], erro = '';
        if (!obra) erro = 'Selecione a obra.';
        else if (!prazo) erro = 'Informe para quando precisa.';
        $('#alxItens .alx-item').each(function (i) {
            if (erro) return;
            var $it = $(this), d = $.trim($it.find('.alx-desc').val()), q = $.trim($it.find('.alx-qtd').val()), u = $.trim($it.find('.alx-und').val());
            if (!d && !q) return; // linha vazia e ignorada
            var n = i + 1;
            if (!d) erro = 'Item ' + n + ': digite o material.';
            else if (!q || !(parseFloat(q.replace(/\./g, '').replace(',', '.')) > 0)) erro = 'Item ' + n + ': informe a quantidade.';
            else if (!u) erro = 'Item ' + n + ': informe a unidade.';
            else itens.push({ produto_id: $it.attr('data-id') || '', descricao: d, quantidade: q, und: u });
        });
        if (!erro && !itens.length) erro = 'Adicione ao menos um item.';
        if (erro) { aviso('warning', 'Falta preencher', erro); return; }

        var $btn = $(this).prop('disabled', true);
        $.ajax({
            url: URL_ENVIO, type: 'POST', dataType: 'json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: { id_centro_custo: obra, data_solicitacao: HOJE, data_necessidade: prazo, obs: $('#alxObs').val(), itens: itens }
        }).done(function (r) {
            if (r && r.type === 'success') {
                Swal.fire({ type: 'success', icon: 'success', title: 'Enviada', html: r.html, timer: 1500, showConfirmButton: false }).then(function () { location.reload(); });
                setTimeout(function () { location.reload(); }, 1700);
            } else {
                $btn.prop('disabled', false);
                aviso('error', 'Não foi possível enviar', (r && r.html) || 'Tente novamente.');
            }
        }).fail(function () {
            $btn.prop('disabled', false);
            aviso('error', 'Erro', 'Falha de comunicação. Confira a conexão e tente de novo.');
        });
    });

    function fmtData(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function marcarPrazo() {
        var v = $('#alxPrazo').val();
        $('#alxPz button').each(function () {
            var d = new Date(HOJE + 'T12:00:00'); d.setDate(d.getDate() + parseInt($(this).data('d'), 10));
            $(this).toggleClass('on', fmtData(d) === v);
        });
    }
    $('#alxPz').on('click', 'button', function () {
        var d = new Date(HOJE + 'T12:00:00'); d.setDate(d.getDate() + parseInt($(this).data('d'), 10));
        $('#alxPrazo').val(fmtData(d)); marcarPrazo();
    });
    $('#alxPrazo').on('change input', marcarPrazo);

    function numQtd(t) { return parseFloat(String(t || '').replace(/\./g, '').replace(',', '.')) || 0; }
    $('#alxItens').on('click', '.alx-mn, .alx-pl', function () {
        var $q = $(this).closest('.alx-step').find('.alx-qtd'), v = numQtd($q.val()) + ($(this).hasClass('alx-pl') ? 1 : -1);
        $q.val(v > 0 ? String(Math.round(v * 1000) / 1000).replace('.', ',') : '').trigger('input');
    });

    function atualizar() {
        var n = 0;
        $('#alxItens .alx-item').each(function () { if ($.trim($(this).find('.alx-desc').val())) n++; });
        $('#alxCnt').text($('#alxItens .alx-item').length + ($('#alxItens .alx-item').length === 1 ? ' item na solicitação' : ' itens na solicitação'));
        $('#alxEnvTxt').text(n ? 'Enviar solicitação (' + n + (n === 1 ? ' item)' : ' itens)') : 'Enviar solicitação');
    }
    $('#alxItens').on('input click', atualizar);
    $('#alxAdd').on('click', atualizar);

    // Barra de envio fixa no rodape da janela, com a mesma largura e posicao do conteudo.
    $('.alx-bar').appendTo('body');
    function posBarra() {
        var r = document.querySelector('.alx').getBoundingClientRect();
        $('.alx-bar').css({ left: Math.max(0, r.left) + 'px', right: 'auto', width: Math.min(r.width, window.innerWidth) + 'px' });
        var vv = window.visualViewport;
        $('.alx-bar').css('bottom', vv ? Math.max(0, window.innerHeight - vv.height - vv.offsetTop) + 'px' : '0');
    }
    $(window).on('resize scroll', posBarra);
    if (window.visualViewport) { window.visualViewport.addEventListener('resize', posBarra); window.visualViewport.addEventListener('scroll', posBarra); }

    novoItem(); marcarPrazo(); atualizar(); posBarra(); setTimeout(posBarra, 300);
})();
</script>
@endpush
