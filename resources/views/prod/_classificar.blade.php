{{-- Classificar produtos: busca, marca e aplica grupo e subgrupo de uma vez.
     Usado dentro de "Grupos e subgrupos" e na tela /prod/classificar.
     Espera: $arvore (grupos e subgrupos), $semGrupo (qtd sem grupo), $urlsCl (lista e aplicar). --}}
<div class="cl" id="clRaiz">
    <div class="cl-filtro">
        <div class="cl-chips" id="clSit">
            <button type="button" class="cl-chip on" data-sit="sem">Sem grupo <b id="clSemN">{{ $semGrupo }}</b></button>
            <button type="button" class="cl-chip" data-sit="semsub">Sem subgrupo</button>
            <button type="button" class="cl-chip" data-sit="pendente">Todos os pendentes</button>
            <button type="button" class="cl-chip" data-sit="todos">Todos</button>
            <button type="button" class="cl-chip" data-sit="grupo">De um grupo</button>
        </div>
        <div class="cl-linha">
            <div class="cl-busca-w"><i class="fas fa-search"></i><input type="text" id="clBusca" class="cl-busca" placeholder="Buscar pela descrição (ex.: cimento 50kg)" autocomplete="off"></div>
            <span id="clPorGrupo" style="display:none" class="cl-dois">
                <span class="cl-sw"><select id="clFG" class="sem-chosen"></select></span>
                <span class="cl-sw"><select id="clFS" class="sem-chosen"></select></span>
            </span>
            <span class="cl-info" id="clInfo"></span>
        </div>
        <div class="cl-acao" id="clAcao">
            <div class="cl-sel"><b id="clMarc">0</b> marcado(s)</div>
            <span class="cl-seta">Aplicar em:</span>
            <span class="cl-sw cl-sw2"><select id="clDG" class="sem-chosen"></select></span>
            <span class="cl-sw cl-sw2"><select id="clDS" class="sem-chosen"></select></span>
            <button type="button" class="cl-btn" id="clAplicaMarc" disabled><i class="fas fa-check"></i> Aplicar aos marcados</button>
            <button type="button" class="cl-btn sec" id="clAplicaTodos" disabled><i class="fas fa-layer-group"></i> Aplicar a todos os <span id="clN">0</span> encontrados</button>
        </div>
    </div>

    <div class="cl-tab">
        <table>
            <thead><tr>
                <th style="width:34px"><input type="checkbox" id="clTodos" title="Marcar os da página"></th>
                <th>Produto</th><th style="width:70px">Un.</th><th style="width:30%">Classificação atual</th>
            </tr></thead>
            <tbody id="clCorpo"><tr><td colspan="4" class="cl-vazio">Carregando...</td></tr></tbody>
        </table>
    </div>
</div>

<style>
.cl, .cl * { box-sizing: border-box; }
.cl-filtro { background: #fff; border: 1px solid #e5eaf1; border-radius: 14px; padding: 12px 14px; margin-bottom: 10px; box-shadow: 0 6px 18px -14px rgba(15,23,42,.35); }
.cl-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
.cl-chip { border: 1.5px solid #e2e8f0; background: #f8fafc; color: #475569; border-radius: 999px; padding: 5px 13px; font-size: 11.5px; font-weight: 700; cursor: pointer; transition: all .15s; }
.cl-chip:hover { border-color: #9cc4f2; color: #1769d8; }
.cl-chip b { background: #fef3c7; color: #b45309; border-radius: 999px; padding: 0 7px; margin-left: 4px; font-size: 10.5px; }
.cl-chip.on { background: #1769d8; border-color: #1769d8; color: #fff; box-shadow: 0 6px 14px -8px rgba(23,105,216,.8); } .cl-chip.on b { background: rgba(255,255,255,.25); color: #fff; }
.cl-linha { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; }
.cl-busca-w { position: relative; flex: 1 1 280px; max-width: 460px; } .cl-busca-w i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 12px; }
.cl-busca { width: 100%; border: 1.5px solid #e2e8f0; border-radius: 10px; padding: 8px 12px 8px 32px; font-size: 12px; background: #f8fafc; outline: none; }
.cl-busca:focus { border-color: #38a3e8; background: #fff; box-shadow: 0 0 0 3px rgba(56,163,232,.15); }
.cl-dois { display: inline-flex; gap: 8px; } .cl-sw { display: inline-block; width: 230px; }
.cl-info { color: #64748b; font-size: 11.5px; margin-left: auto; font-weight: 600; }
.cl .chosen-container-single .chosen-single { height: 34px; line-height: 32px; border-radius: 10px; border: 1.5px solid #e2e8f0; background: #f8fafc; box-shadow: none; font-size: 12px; }
.cl .chosen-container-single .chosen-single div b { background-position: 0 6px; }
.cl .chosen-container-active .chosen-single { border-color: #38a3e8; background: #fff; }
.cl .chosen-container .chosen-drop { border-radius: 10px; border: 1px solid #cfe0f3; box-shadow: 0 14px 30px -12px rgba(15,23,42,.35); margin-top: 3px; z-index: 1060; }
.cl .chosen-container .chosen-results { max-height: 230px; font-size: 12px; } .cl .chosen-container .chosen-results li.highlighted { background: #1769d8; }
.cl-tab { background: #fff; border: 1px solid #e5eaf1; border-radius: 14px; overflow-x: hidden; overflow-y: auto; max-height: calc(100vh - 350px); min-height: 320px; box-shadow: 0 6px 18px -14px rgba(15,23,42,.35); }
.cl-tab table { width: 100%; border-collapse: collapse; font-size: 12px; }
.cl-tab th { position: sticky; top: 0; z-index: 2; background: #f8fafc; color: #64748b; font-size: 9.5px; text-transform: uppercase; letter-spacing: .05em; padding: 8px 10px; text-align: left; border-bottom: 1px solid #e5eaf1; }
.cl-tab td { padding: 6px 10px; border-bottom: 1px solid #f1f5f9; color: #1e293b; }
.cl-tab tbody tr { cursor: pointer; } .cl-tab tbody tr:hover { background: #f5f9ff; } .cl-tab tbody tr.on { background: #e8f1fd; }
.cl-tab small { color: #94a3b8; } .cl-vazio { text-align: center; color: #94a3b8; padding: 28px !important; }
.cl-atual { color: #64748b; } .cl-atual.sem { color: #b45309; font-weight: 700; }
.cl-pag { display: flex; align-items: center; justify-content: center; gap: 10px; padding: 12px 0 8px; font-size: 12px; color: #64748b; }
.cl-pag button { border: 1.5px solid #cfe0f3; background: #fff; color: #1769d8; border-radius: 9px; padding: 4px 12px; font-weight: 700; cursor: pointer; } .cl-pag button:disabled { opacity: .4; cursor: default; }
.cl-acao { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; background: linear-gradient(90deg, #0f2d54, #15477c); color: #fff; border-radius: 12px; padding: 9px 12px; margin-top: 10px; }
.cl-acao .cl-sel b { font-size: 15px; } .cl-seta { color: #9fb6d4; font-size: 11.5px; margin-left: 6px; }
.cl-sw2 { width: 240px; max-width: 100%; }
.cl-btn { border: 0; background: #16c79a; color: #04382b; border-radius: 10px; padding: 8px 14px; font-size: 12px; font-weight: 800; cursor: pointer; }
.cl-btn.sec { background: #fff; color: #0f2d54; } .cl-btn:disabled { opacity: .4; cursor: default; }
@media (max-width: 900px) { .cl-sw, .cl-sw2 { width: 100%; } }
</style>

@push('scripts')
<script>
$(function () {
    var D = @json(['urls' => $urlsCl, 'arv' => $arvore]), ARV = D.arv, st = { sit: 'sem', pag: 1, total: 0, sel: {}, t: null };
    function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }
    // Chosen com busca por qualquer parte; as opcoes sao montadas por JS, entao precisa avisar o Chosen.
    function cs($s) {
        if ($s.data('chosen')) { $s.trigger('chosen:updated'); return; }
        if ($.fn.chosen) $s.chosen({ width: '100%', search_contains: true, no_results_text: 'Não encontrado' });
    }
    function optG(v, vazio) { return '<option value="">' + vazio + '</option>' + ARV.map(function (g) { return '<option value="' + g.g + '"' + (String(v) === String(g.g) ? ' selected' : '') + '>' + esc(g.n) + '</option>'; }).join(''); }
    function optS(g, vazio, comSem) {
        var o = '<option value="">' + vazio + '</option>' + (comSem && g ? '<option value="sem">— Sem subgrupo —</option>' : '');
        ARV.forEach(function (x) { if (String(x.g) === String(g)) x.s.forEach(function (y) { o += '<option value="' + y.c + '">' + esc(y.n) + '</option>'; }); });
        return o;
    }
    function montaSelects() {
        $('#clFG').html(optG('', 'Todos os grupos')); $('#clFS').html(optS('', 'Todos os subgrupos', true));
        $('#clDG').html(optG('', '— grupo de destino —')); $('#clDS').html(optS('', '— subgrupo de destino —'));
        cs($('#clFG')); cs($('#clFS')); cs($('#clDG')); cs($('#clDS'));
    }
    montaSelects();
    $('#clFG').on('change', function () { $('#clFS').html(optS($(this).val(), 'Todos os subgrupos', true)); cs($('#clFS')); st.pag = 1; carrega(); });
    $('#clFS').on('change', function () { st.pag = 1; carrega(); });
    $('#clDG').on('change', function () { $('#clDS').html(optS($(this).val(), '— subgrupo de destino —')); cs($('#clDS')); atualizaAcao(); });
    $('#clDS').on('change', atualizaAcao);

    function filtros() { return { sit: st.sit, q: $('#clBusca').val(), gru: $('#clFG').val(), sub: $('#clFS').val(), pag: st.pag }; }
    function nSel() { return Object.keys(st.sel).length; }
    function atualizaAcao() {
        var ok = $('#clDG').val() && $('#clDS').val();
        $('#clMarc').text(nSel()); $('#clN').text(st.total);
        $('#clAplicaMarc').prop('disabled', !(ok && nSel()));
        $('#clAplicaTodos').prop('disabled', !(ok && st.total));
    }
    function desenha(r) {
        st.total = r.total;
        var h = (r.produtos || []).map(function (p) {
            var atual = p.grupo ? esc(p.grupo) + (p.sub ? ' › ' + esc(p.sub) : ' › <i>sem subgrupo</i>') : '<span class="cl-atual sem">sem grupo</span>';
            return '<tr data-id="' + p.Id + '" class="' + (st.sel[p.Id] ? 'on' : '') + '"><td><input type="checkbox" class="cl-ck" ' + (st.sel[p.Id] ? 'checked' : '') + '></td><td>' + esc(p.descricao) + ' <small>#' + p.Id + '</small></td><td>' + esc(p.und || '') + '</td><td class="cl-atual">' + atual + '</td></tr>';
        }).join('') || '<tr><td colspan="4" class="cl-vazio">Nenhum produto encontrado.</td></tr>';
        $('#clCorpo').html(h);
        $('#clInfo').text(r.total + ' produto(s) encontrado(s)');
        $('#clTodos').prop('checked', false);
        atualizaAcao();
    }
    function carrega() {
        $('#clCorpo').css('opacity', .5);
        $.getJSON(D.urls.lista, filtros()).done(desenha).fail(function () { $('#clCorpo').html('<tr><td colspan="4" class="cl-vazio">Não foi possível carregar. Tente de novo.</td></tr>'); }).always(function () { $('#clCorpo').css('opacity', 1); });
    }
    function chip(sit) {
        st.sit = sit; st.pag = 1;
        $('#clSit .cl-chip').removeClass('on').filter('[data-sit="' + sit + '"]').addClass('on');
        $('#clPorGrupo').toggle(sit === 'grupo');
    }
    $('#clSit').on('click', '.cl-chip', function () { chip($(this).data('sit')); carrega(); });
    $('#clBusca').on('input', function () { clearTimeout(st.t); st.t = setTimeout(function () { st.pag = 1; carrega(); }, 350); });
    $('#clCorpo').on('click', 'tr[data-id]', function (e) {
        var id = $(this).data('id'), $ck = $(this).find('.cl-ck');
        if (!$(e.target).is('.cl-ck')) $ck.prop('checked', !$ck.prop('checked'));
        if ($ck.prop('checked')) st.sel[id] = 1; else delete st.sel[id];
        $(this).toggleClass('on', $ck.prop('checked')); atualizaAcao();
    });
    $('#clTodos').on('change', function () {
        var on = this.checked;
        $('#clCorpo tr[data-id]').each(function () { var id = $(this).data('id'); $(this).find('.cl-ck').prop('checked', on); $(this).toggleClass('on', on); if (on) st.sel[id] = 1; else delete st.sel[id]; });
        atualizaAcao();
    });
    function aplica(modo) {
        var g = $('#clDG').val(), s = $('#clDS').val(), gn = $('#clDG option:selected').text(), sn = $('#clDS option:selected').text();
        var n = modo === 'filtro' ? st.total : nSel();
        Swal.fire({ title: 'Aplicar classificação?', html: '<b>' + n + '</b> produto(s) irão para<br><b>' + esc(gn) + ' › ' + esc(sn) + '</b>', type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Aplicar', cancelButtonText: 'Cancelar' })
            .then(function (res) {
                if (!(res && (res.value || res.isConfirmed))) return;
                Swal.fire({ title: 'Aplicando...', allowOutsideClick: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); } });
                var d = $.extend(filtros(), { _token: $('meta[name="csrf-token"]').attr('content'), gru_cod: g, sub_cod: s, modo: modo, ids: Object.keys(st.sel) });
                $.ajax({ url: D.urls.aplicar, type: 'POST', dataType: 'json', global: false, timeout: 120000, data: d })
                    .done(function (r) {
                        st.sel = {}; st.pag = 1;
                        Swal.fire({ type: 'success', icon: 'success', title: r.movidos + ' produto(s) classificado(s)', timer: 1400, showConfirmButton: false });
                        carrega();
                        $(document).trigger('classificar:aplicado');
                    })
                    .fail(function (x) { var r = x.responseJSON || {}; Swal.fire({ type: 'error', icon: 'error', title: 'Não foi possível aplicar', html: r.html || 'Tente novamente.' }); });
            });
    }
    $('#clAplicaMarc').on('click', function () { aplica('ids'); });
    $('#clAplicaTodos').on('click', function () { aplica('filtro'); });

    // Chamado pela tela de grupos: abre a lista ja filtrada no grupo (e subgrupo) clicado.
    window.ClassificarProdutos = {
        abrir: function (g, s) {
            st.sel = {};
            if (!(parseInt(g, 10) > 0)) { chip('sem'); }
            else {
                chip('grupo');
                $('#clFG').val(String(g)); $('#clFS').html(optS(g, 'Todos os subgrupos', true));
                $('#clFS').val(parseInt(s, 10) > 0 ? String(s) : (s === 'sem' ? 'sem' : ''));
                cs($('#clFG')); cs($('#clFS'));
            }
            $('#clBusca').val('');
            carrega();
        },
        recarregar: carrega
    };
    carrega();
});
</script>
@endpush
