@extends('layouts.model')
@section('content')
@include('compras._assets')
<div class="nfm cmp gc">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-sitemap"></i></span>
        <div class="cmp-txt">
            <h1>Grupos e subgrupos de produto</h1>
            <p>Cadastre os grupos e subgrupos e defina a conta (despesa) de cada um. Ao gerar o pedido, cada item usa a conta do seu subgrupo, ou a do grupo.</p>
        </div>
    </div>

    <div class="gc-tabs">
        <button type="button" class="gc-tab on" data-tab="1"><i class="fas fa-sitemap"></i> Grupos e contas</button>
        <button type="button" class="gc-tab" data-tab="2"><i class="fas fa-tags"></i> Classificar produtos @if(($qtdProd['0|0'] ?? 0) > 0)<b>{{ $qtdProd['0|0'] }}</b>@endif</button>
    </div>
    <div id="gcPane1">
    @if(!$pronto)
        <div class="gc-aviso">A tabela de contas por grupo ainda não existe nesta base. Peça a atualização do banco para liberar esta tela.</div>
    @else
    @php
        $nSem = 0;
        foreach ($grupos as $g) {
            $subsG = $subs[$g->gru_cod] ?? collect();
            if ($subsG->isEmpty()) { if (!isset($mapa[$g->gru_cod.'|0'])) $nSem++; continue; }
            foreach ($subsG as $sb) { if (!isset($mapa[$g->gru_cod.'|'.$sb->sub_cod]) && !isset($mapa[$g->gru_cod.'|0'])) $nSem++; }
        }
    @endphp
    <div class="gc-barra">
        <input type="text" id="gcBusca" class="gc-busca" placeholder="Buscar grupo ou subgrupo">
        <span class="gc-chip {{ $nSem ? 'av' : 'ok' }}" id="gcSem"><i class="fas {{ $nSem ? 'fa-exclamation-circle' : 'fa-check-circle' }}"></i> <b>{{ $nSem }}</b> subgrupo(s) sem conta</span>
        <span class="gc-dica">Se o subgrupo não tiver conta, vale a conta do grupo.</span>
        <button type="button" class="gc-btn" data-tab="2" style="margin-left:auto"><i class="fas fa-tags"></i> Classificar produtos</button>
        <button type="button" class="gc-btn pri" id="gcNovoGrupo" style="margin-left:0"><i class="fas fa-plus"></i> Novo grupo</button>
    </div>

    <div class="gc-lista">
    @foreach($grupos as $g)
        <?php $subsG = $subs[$g->gru_cod] ?? collect(); ?>
        <div class="gc-grupo" data-tx="{{ mb_strtolower($g->gru_des.' '.$subsG->pluck('sub_des')->implode(' ')) }}">
            <div class="gc-lin gc-g">
                <div class="gc-nome"><i class="fas fa-folder"></i> <b>{{ $g->gru_des }}</b> <small>grupo inteiro</small></div>
                <div class="gc-acoes">
                    <button type="button" class="gc-btn" data-act="subNovo" data-gru="{{ $g->gru_cod }}" title="Novo subgrupo"><i class="fas fa-plus"></i> Subgrupo</button>
                    <button type="button" class="gc-ic" data-act="gruRen" data-gru="{{ $g->gru_cod }}" data-nome="{{ $g->gru_des }}" title="Renomear grupo"><i class="fas fa-pen"></i></button>
                    <button type="button" class="gc-ic del" data-act="gruDel" data-gru="{{ $g->gru_cod }}" data-nome="{{ $g->gru_des }}" title="Excluir grupo"><i class="fas fa-trash"></i></button>
                </div>
                <div class="gc-sel">
                    <select class="gc-conta" data-gru="{{ $g->gru_cod }}" data-sub="0" data-ant="{{ $mapa[$g->gru_cod.'|0'] ?? '' }}">
                        <option value="">— sem conta —</option>
                        @foreach($contas as $ct)<option value="{{ $ct->Cod }}" {{ (string) ($mapa[$g->gru_cod.'|0'] ?? '') === (string) $ct->Cod ? 'selected' : '' }}>{{ $ct->Cod }} - {{ $ct->Conta }}</option>@endforeach
                    </select>
                </div>
            </div>
            @foreach($subsG as $sb)
            <div class="gc-lin gc-s" data-tx="{{ mb_strtolower($g->gru_des.' '.$sb->sub_des) }}">
                <div class="gc-nome"><i class="fas fa-level-up-alt fa-rotate-90"></i> {{ $sb->sub_des }} <a href="#" class="gc-prods" data-act="prods" data-gru="{{ $g->gru_cod }}" data-sub="{{ $sb->sub_cod }}" data-nome="{{ $sb->sub_des }}">{{ $qtdProd[$g->gru_cod.'|'.$sb->sub_cod] ?? 0 }} produto(s)</a></div>
                <div class="gc-acoes">
                    <button type="button" class="gc-ic" data-act="subRen" data-gru="{{ $g->gru_cod }}" data-sub="{{ $sb->sub_cod }}" data-nome="{{ $sb->sub_des }}" title="Renomear subgrupo"><i class="fas fa-pen"></i></button>
                    <button type="button" class="gc-ic del" data-act="subDel" data-gru="{{ $g->gru_cod }}" data-sub="{{ $sb->sub_cod }}" data-nome="{{ $sb->sub_des }}" title="Excluir subgrupo"><i class="fas fa-trash"></i></button>
                </div>
                <div class="gc-sel">
                    <select class="gc-conta" data-gru="{{ $g->gru_cod }}" data-sub="{{ $sb->sub_cod }}" data-ant="{{ $mapa[$g->gru_cod.'|'.$sb->sub_cod] ?? '' }}">
                        <option value="">— usar a do grupo —</option>
                        @foreach($contas as $ct)<option value="{{ $ct->Cod }}" {{ (string) ($mapa[$g->gru_cod.'|'.$sb->sub_cod] ?? '') === (string) $ct->Cod ? 'selected' : '' }}>{{ $ct->Cod }} - {{ $ct->Conta }}</option>@endforeach
                    </select>
                </div>
            </div>
            @endforeach
            @if(($qtdProd[$g->gru_cod.'|0'] ?? 0) > 0)
            <div class="gc-lin gc-s gc-sem" data-tx="{{ mb_strtolower($g->gru_des.' sem subgrupo') }}">
                <div class="gc-nome"><i class="fas fa-exclamation-circle"></i> Sem subgrupo definido <a href="#" class="gc-prods av" data-act="prods" data-gru="{{ $g->gru_cod }}" data-sub="0" data-nome="{{ $g->gru_des }} · sem subgrupo">{{ $qtdProd[$g->gru_cod.'|0'] }} produto(s)</a></div>
            </div>
            @endif
        </div>
    @endforeach
    @if(($qtdProd['0|0'] ?? 0) > 0)
        <div class="gc-grupo">
            <div class="gc-lin gc-g gc-sem">
                <div class="gc-nome"><i class="fas fa-exclamation-circle"></i> <b>Sem grupo definido</b> <a href="#" class="gc-prods av" data-act="prods" data-gru="0" data-sub="0" data-nome="Sem grupo">{{ $qtdProd['0|0'] }} produto(s)</a></div>
                <div class="gc-dica">Produtos que nunca receberam grupo. Abra a lista, marque e mova para o grupo e subgrupo certos.</div>
            </div>
        </div>
    @endif
    </div>
    @endif
    </div>
    <div id="gcPane2" style="display:none">
        @php
            $arvoreCl = [];
            foreach ($grupos as $gx) {
                $itensCl = [];
                foreach (($subs[$gx->gru_cod] ?? []) as $sx) { $itensCl[] = ['c' => $sx->sub_cod, 'n' => $sx->sub_des]; }
                $arvoreCl[] = ['g' => $gx->gru_cod, 'n' => $gx->gru_des, 's' => $itensCl];
            }
        @endphp
        @include('prod._classificar', ['arvore' => $arvoreCl, 'semGrupo' => (int) ($qtdProd['0|0'] ?? 0), 'urlsCl' => ['lista' => route('prod.classificarLista'), 'aplicar' => route('prod.classificarAplicar')]])
    </div>
</div>

<style>
.gc-aviso { background: #fffbeb; border: 1px solid #f3dfa2; color: #7a4a05; border-radius: 12px; padding: 14px 18px; }
.gc-barra { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; margin: 0 0 10px; padding: 8px 12px; background: #fff; border: 1px solid #e5eaf1; border-radius: 12px; }
.gc-busca { flex: 1 1 200px; min-width: 160px; max-width: 320px; border: 1.5px solid #e2e8f0; border-radius: 10px; padding: 7px 12px; font-size: 12px; background: #f8fafc; outline: none; }
.gc-busca:focus { border-color: #38a3e8; background: #fff; box-shadow: 0 0 0 3px rgba(56,163,232,.15); }
.gc-chip { border-radius: 999px; padding: 4px 11px; font-size: 11px; font-weight: 700; }
.gc-chip.av { background: #fef3c7; color: #b45309; } .gc-chip.ok { background: #dcfce7; color: #15803d; }
.gc-dica { color: #94a3b8; font-size: 11px; flex: 1 1 auto; min-width: 0; }
.gc-lista { display: flex; flex-direction: column; gap: 8px; }
.gc-grupo { background: #fff; border: 1px solid #e5eaf1; border-radius: 14px; box-shadow: 0 6px 18px -14px rgba(15,23,42,.35); position: relative; }
.gc-grupo:focus-within { z-index: 5; }
.gc-grupo > .gc-g { border-radius: 13px 13px 0 0; } .gc-grupo > .gc-lin:last-child { border-radius: 0 0 13px 13px; } .gc-grupo > .gc-g:last-child { border-radius: 13px; }
.gc-lin { display: flex; align-items: center; gap: 12px; padding: 5px 14px; }
.gc-g { background: linear-gradient(90deg, #f1f7fc, #fff); border-bottom: 1px solid #e5eaf1; }
.gc-s { border-top: 1px solid #f1f5f9; padding-left: 34px; } .gc-s:hover { background: #fafcff; }
.gc-nome { flex: 1; min-width: 0; font-size: 12px; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; } .gc-nome small { color: #94a3b8; font-size: 10.5px; margin-left: 6px; }
.gc-nome i { color: #94a3b8; margin-right: 6px; } .gc-g .gc-nome i { color: #1769d8; }
.gc-sel { width: 42%; max-width: 520px; min-width: 240px; flex: none; }
.gc, .gc * { box-sizing: border-box; } .gc { max-width: 100%; overflow-x: clip; }
.gc .chosen-container-single .chosen-single { height: 30px; line-height: 28px; border-radius: 9px; border: 1.5px solid #e2e8f0; background: #f8fafc; box-shadow: none; font-size: 12px; }
.gc .chosen-container-active .chosen-single { border-color: #38a3e8; background: #fff; }
.gc .chosen-container .chosen-drop { border-radius: 10px; border: 1px solid #cfe0f3; box-shadow: 0 14px 30px -12px rgba(15,23,42,.35); margin-top: 3px; z-index: 1060; }
.gc .chosen-container .chosen-results { max-height: 230px; font-size: 12px; } .gc .chosen-container .chosen-results li { padding: 6px 10px; }
.gc .chosen-container .chosen-results li.highlighted { background: #1769d8; }
.gc .chosen-container .chosen-search input { border-radius: 8px; border: 1.5px solid #e2e8f0; padding: 6px 28px 6px 10px; height: 30px; }
.gc-sel .chosen-container { font-size: 12px; }
.gc-acoes { display: flex; align-items: center; gap: 4px; }
.gc-btn { border: 1.5px solid #cfe0f3; background: #fff; color: #1769d8; border-radius: 9px; padding: 4px 10px; font-size: 11px; font-weight: 700; cursor: pointer; }
.gc-btn:hover { background: #eef5fd; } .gc-btn.pri { background: #1769d8; border-color: #1769d8; color: #fff; margin-left: auto; white-space: nowrap; } .gc-btn.pri:hover { background: #0f55b3; }
.gc-ic { border: 0; background: transparent; color: #94a3b8; width: 26px; height: 26px; border-radius: 8px; cursor: pointer; font-size: 11px; }
.gc-ic:hover { background: #eef2f7; color: #1769d8; } .gc-ic.del:hover { background: #fee2e2; color: #dc2626; }
.gc-prods { color: #1769d8; font-size: 10.5px; margin-left: 6px; font-weight: 600; } .gc-prods:hover { text-decoration: underline; }
.mv-box { text-align: left; font-size: 12px; } .mv-lista { max-height: 260px; overflow: auto; border: 1px solid #e5eaf1; border-radius: 10px; margin: 8px 0; }
.mv-lista label { display: flex; gap: 8px; align-items: center; padding: 5px 10px; border-bottom: 1px solid #f1f5f9; margin: 0; font-weight: 500; cursor: pointer; }
.mv-lista label:hover { background: #f8fafc; } .mv-dest { display: flex; gap: 8px; } .mv-dest select { flex: 1; border: 1.5px solid #e2e8f0; border-radius: 9px; padding: 6px; font-size: 12px; }
.mv-top { display: flex; gap: 8px; align-items: center; } .mv-top input[type=text] { flex: 1; border: 1.5px solid #e2e8f0; border-radius: 9px; padding: 6px 10px; font-size: 12px; }
.gc-sem .gc-nome i { color: #d97706; } .gc-prods.av { color: #b45309; background: #fef3c7; border-radius: 999px; padding: 1px 8px; }
.gc-lin.salvo { background: #f0fdf4; transition: background .4s; }
.gc-tabs { display: flex; gap: 6px; margin: 0 0 10px; }
.gc-tab { border: 1.5px solid #e2e8f0; background: #fff; color: #475569; border-radius: 12px; padding: 8px 16px; font-size: 12.5px; font-weight: 800; cursor: pointer; transition: all .15s; }
.gc-tab:hover { border-color: #9cc4f2; color: #1769d8; }
.gc-tab.on { background: #1769d8; border-color: #1769d8; color: #fff; box-shadow: 0 8px 18px -10px rgba(23,105,216,.8); }
.gc-tab b { background: #fef3c7; color: #b45309; border-radius: 999px; padding: 0 8px; margin-left: 4px; font-size: 10.5px; } .gc-tab.on b { background: rgba(255,255,255,.25); color: #fff; }
</style>
@endsection

@php
    $arvore = [];
    foreach ($grupos as $g) {
        $itens = [];
        foreach (($subs[$g->gru_cod] ?? []) as $x) { $itens[] = ['c' => $x->sub_cod, 'n' => $x->sub_des]; }
        $arvore[] = ['g' => $g->gru_cod, 'n' => $g->gru_des, 's' => $itens];
    }
    $urls = [
        'gruCriar' => route('prod.grupoCriar'), 'gruRen' => route('prod.grupoRenomear'), 'gruDel' => route('prod.grupoExcluir'),
        'subCriar' => route('prod.subCriar'), 'subRen' => route('prod.subRenomear'), 'subDel' => route('prod.subExcluir'),
        'prods' => route('prod.grupoProdutos'), 'mover' => route('prod.grupoMover'),
    ];
@endphp
@push('scripts')
<script>
$(function () {
    var URL = @json(route('prod.grupoContaSalvar'));
    if ($.fn.chosen) $('.gc-conta').chosen({ width: '100%', search_contains: true, allow_single_deselect: true, no_results_text: 'Conta não encontrada' });
    function sem() {
        var n = 0;
        $('.gc-grupo').each(function () {
            var $g = $(this), gConta = $g.find('.gc-g .gc-conta').val(), $subs = $g.find('.gc-s .gc-conta');
            if (!$subs.length) { if (!gConta) n++; return; }
            $subs.each(function () { if (!$(this).val() && !gConta) n++; });
        });
        $('#gcSem').toggleClass('av', n > 0).toggleClass('ok', n === 0).html('<i class="fas ' + (n ? 'fa-exclamation-circle' : 'fa-check-circle') + '"></i> <b>' + n + '</b> subgrupo(s) sem conta');
    }
    function aviso(tipo, texto) {
        Swal.fire({ toast: true, position: 'top-end', type: tipo, icon: tipo, title: texto, showConfirmButton: false, timer: 1000 });
    }
    $(document).on('change', '.gc-conta', function () {
        var $s = $(this), $lin = $s.closest('.gc-lin'), ant = String($s.data('ant') || ''), novo = String($s.val() || '');
        // discreto: aviso pequeno no canto, sem bloquear a tela
        $lin.addClass('salvando').css('opacity', .6);
        $.ajax({ url: URL, type: 'POST', dataType: 'json', global: false, timeout: 20000, data: { _token: $('meta[name="csrf-token"]').attr('content'), gru_cod: $s.data('gru'), sub_cod: $s.data('sub'), id_conta: novo } })
            .done(function () {
                $s.data('ant', novo); sem();
                $lin.addClass('salvo'); setTimeout(function () { $lin.removeClass('salvo'); }, 1200);
                aviso('success', 'Conta salva');
            })
            .fail(function (x) {
                var r = x.responseJSON || {};
                $s.val(ant).trigger('chosen:updated');
                Swal.fire({ type: 'error', icon: 'error', title: 'Não foi possível salvar', html: r.html || 'Tente novamente.' });
            })
            .always(function () { $lin.removeClass('salvando').css('opacity', ''); });
    });
    $('#gcBusca').on('input', function () {
        var t = String($(this).val() || '').toLowerCase().trim();
        $('.gc-grupo').each(function () {
            var $g = $(this), ver = !t || String($g.data('tx')).indexOf(t) >= 0;
            $g.toggle(ver);
            if (ver) $g.find('.gc-s').each(function () { $(this).toggle(!t || String($g.find('.gc-g .gc-nome').text()).toLowerCase().indexOf(t) >= 0 || String($(this).data('tx')).indexOf(t) >= 0); });
        });
    });

    // ------------------------------------------------ cadastro de grupos, subgrupos e movimentacao de produtos
    var U = @json($urls);
    var ARV = @json($arvore);
    function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }
    function envia(url, dados, ok) {
        Swal.fire({ toast: true, position: 'top-end', title: 'Salvando...', showConfirmButton: false, allowOutsideClick: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } });
        dados._token = $('meta[name="csrf-token"]').attr('content');
        $.ajax({ url: url, type: 'POST', dataType: 'json', global: false, timeout: 30000, data: dados })
            .done(function (r) { ok(r); })
            .fail(function (x) { var r = x.responseJSON || {}; Swal.fire({ type: 'error', icon: 'error', title: r.title || 'Não foi possível salvar', html: r.html || 'Tente novamente.' }); });
    }
    function recarrega(msg) { aviso('success', msg); setTimeout(function () { location.reload(); }, 350); }
    function pedeNome(titulo, valor, cb) {
        Swal.fire({ title: titulo, input: 'text', inputValue: valor || '', showCancelButton: true, confirmButtonText: 'Salvar', cancelButtonText: 'Cancelar', inputAttributes: { maxlength: 100 },
            inputValidator: function (v) { if (!String(v || '').trim()) return 'Informe o nome.'; } })
            .then(function (res) { var v = res && (res.value !== undefined ? res.value : null); if (v && String(v).trim()) cb(String(v).trim()); });
    }
    function confirma(titulo, html, cb) {
        Swal.fire({ title: titulo, html: html, type: 'warning', icon: 'warning', showCancelButton: true, confirmButtonText: 'Sim, excluir', cancelButtonText: 'Cancelar' })
            .then(function (res) { if (res && (res.value || res.isConfirmed)) cb(); });
    }
    var desatualizado = false;
    function abreAba(n) {
        if (n === 1 && desatualizado) { location.reload(); return; }
        $('.gc-tab').removeClass('on').filter('[data-tab="' + n + '"]').addClass('on');
        $('#gcPane1').toggle(n === 1); $('#gcPane2').toggle(n === 2);
        if (n === 2 && window.ClassificarProdutos && !$('#gcPane2').data('ok')) { $('#gcPane2').data('ok', 1); }
    }
    $(document).on('click', '[data-tab]', function () { abreAba(parseInt($(this).data('tab'), 10)); });
    $(document).on('classificar:aplicado', function () { desatualizado = true; });
    $('#gcNovoGrupo').on('click', function () { pedeNome('Novo grupo', '', function (n) { envia(U.gruCriar, { nome: n }, function () { recarrega('Grupo criado'); }); }); });
    $(document).on('click', '[data-act]', function (e) {
        var $b = $(this), a = $b.data('act'), g = $b.data('gru'), s = $b.data('sub'), n = String($b.data('nome') || '');
        if (a === 'prods') {
            e.preventDefault();
            // o vinculo agora e feito aqui mesmo, na aba Classificar produtos, ja filtrada no grupo/subgrupo clicado
            abreAba(2);
            return window.ClassificarProdutos && window.ClassificarProdutos.abrir(g, (parseInt(g, 10) > 0 && !(parseInt(s, 10) > 0)) ? 'sem' : s);
        }
        if (a === 'subNovo') return pedeNome('Novo subgrupo', '', function (v) { envia(U.subCriar, { gru_cod: g, nome: v }, function () { recarrega('Subgrupo criado'); }); });
        if (a === 'gruRen') return pedeNome('Renomear grupo', n, function (v) { envia(U.gruRen, { gru_cod: g, nome: v }, function () { recarrega('Grupo renomeado'); }); });
        if (a === 'subRen') return pedeNome('Renomear subgrupo', n, function (v) { envia(U.subRen, { gru_cod: g, sub_cod: s, nome: v }, function () { recarrega('Subgrupo renomeado'); }); });
        if (a === 'gruDel') return confirma('Excluir o grupo?', 'O grupo <b>' + esc(n) + '</b> e todos os seus subgrupos serão excluídos. Só é possível se não houver produtos neles.', function () { envia(U.gruDel, { gru_cod: g }, function () { recarrega('Grupo excluído'); }); });
        if (a === 'subDel') return confirma('Excluir o subgrupo?', 'O subgrupo <b>' + esc(n) + '</b> será excluído. Só é possível se não houver produtos nele.', function () { envia(U.subDel, { gru_cod: g, sub_cod: s }, function () { recarrega('Subgrupo excluído'); }); });
    });
    function abreProdutos(g, s, nome) {
        Swal.fire({ title: 'Carregando...', allowOutsideClick: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } });
        $.getJSON(U.prods, { gru_cod: g, sub_cod: s }).done(function (r) {
            var optG = ARV.map(function (x) { return '<option value="' + x.g + '"' + (String(x.g) === String(g) ? ' selected' : '') + '>' + esc(x.n) + '</option>'; }).join('');
            var lista = (r.produtos || []).map(function (p) { return '<label data-tx="' + esc((p.Id + ' ' + p.descricao).toLowerCase()) + '"><input type="checkbox" class="mv-ck" value="' + p.Id + '"> <span>' + esc(p.descricao) + ' <small style="color:#94a3b8">#' + p.Id + (p.und ? ' · ' + esc(p.und) : '') + '</small></span></label>'; }).join('') || '<div style="padding:14px;color:#94a3b8">Nenhum produto neste subgrupo.</div>';
            var h = '<div class="mv-box"><div class="mv-top"><input type="text" id="mvBusca" placeholder="Buscar produto"><label style="margin:0"><input type="checkbox" id="mvTodos"> todos</label></div>' +
                '<div class="mv-lista">' + lista + '</div>' + (r.total > 300 ? '<small>Mostrando 300 de ' + r.total + '. Use a busca no cadastro de produto para os demais.</small>' : '') +
                '<div style="margin:8px 0 4px;font-weight:700">Mover os marcados para:</div><div class="mv-dest"><select id="mvG">' + optG + '</select><select id="mvS"></select></div></div>';
            Swal.fire({ title: esc(nome) + ' · ' + r.total + ' produto(s)', html: h, width: 640, showCancelButton: true, confirmButtonText: 'Mover marcados', cancelButtonText: 'Fechar',
                onOpen: ini, didOpen: ini, preConfirm: function () { return true; } }).then(function (res) {
                if (!(res && (res.value || res.isConfirmed))) return;
                var ids = []; $('.mv-ck:checked').each(function () { ids.push($(this).val()); });
                var dg = $('#mvG').val(), ds = $('#mvS').val();
                if (!ids.length) return Swal.fire({ type: 'info', icon: 'info', title: 'Marque ao menos um produto' });
                if (!ds) return Swal.fire({ type: 'info', icon: 'info', title: 'Escolha o subgrupo de destino' });
                envia(U.mover, { ids: ids, gru_cod: dg, sub_cod: ds }, function (x) { recarrega(x.movidos + ' produto(s) movido(s)'); });
            });
            function ini() {
                function subs() { var gg = $('#mvG').val(), o = '<option value="">— subgrupo —</option>'; ARV.forEach(function (x) { if (String(x.g) === String(gg)) x.s.forEach(function (y) { o += '<option value="' + y.c + '">' + esc(y.n) + '</option>'; }); }); $('#mvS').html(o); }
                subs(); $('#mvG').on('change', subs);
                $('#mvBusca').on('input', function () { var t = String($(this).val()).toLowerCase().trim(); $('.mv-lista label').each(function () { $(this).toggle(!t || String($(this).data('tx')).indexOf(t) >= 0); }); });
                $('#mvTodos').on('change', function () { $('.mv-lista label:visible .mv-ck').prop('checked', this.checked); });
            }
        }).fail(function () { Swal.fire({ type: 'error', icon: 'error', title: 'Não foi possível carregar os produtos' }); });
    }
});
</script>
@endpush
