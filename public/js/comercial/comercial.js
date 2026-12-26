/* Comercial e Vendas (etapa 1): painel, espelho de vendas, tabelas de venda versionadas e vagas/depositos, tudo via jQuery/AJAX.
 * Mensagens em SweetAlert; reaproveita o visual e os padroes de Estruturacao, Projetos e Orcamento. */
(function ($) {
    'use strict';
    var C = window.COM;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var S = {id: null, tid: null, d: null, tab: 'painel', sub: {tabela: 'precos'}, bloco: null, filtroSit: '', ocupado: false, retorno: null};
    S.dicas = (function () { try { return localStorage.getItem('comDicas2') === '1'; } catch (e) { return false; } })();

    /* ------------------------------------------------------------------ utilidades */
    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function brl(n) { return 'R$ ' + (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function dec(n, c) { return (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: c === undefined ? 2 : c, maximumFractionDigits: c === undefined ? 2 : c}); }
    function pct(n) { return n === null || n === undefined || n === '' ? '—' : dec(n) + '%'; }
    function fmtData(d) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? m[3] + '/' + m[2] + '/' + m[1] : '—'; }
    function fmtDH(d) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/); return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] : (d || ''); }
    function eu(id, path) { return C.base + '/' + id + (path || ''); }
    function P(a) { return !!(S.d && S.d.permissoes && S.d.permissoes[a]); }
    function aberto() { return S.d && S.d.empreendimento.status !== 'CANCELADO'; }
    function can(a) { return P(a) && aberto(); }
    function badge(t, cor) { return '<span class="tz-badge ' + (cor || '') + '">' + esc(t) + '</span>'; }
    function sec(t, acoes) { return '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>' + esc(t) + '</h3><div class="tz-ib">' + (acoes || '') + '</div></div>'; }
    var CMSW = 'cm-swal';   // SweetAlert2 antigo: customClass é texto (classe do popup)
    function btn(attr, txt, cls, ic) { return '<button type="button" class="tz-btn ' + (cls || 'sm') + '" ' + attr + '>' + (ic ? '<i class="fas ' + ic + '"></i> ' : '') + txt + '</button>'; }
    function tabela(cab, linhas, vazio) { return '<div class="tz-tw"><table class="tz-tbl"><thead><tr>' + cab.map(function (c) { return '<th>' + c + '</th>'; }).join('') + '</tr></thead><tbody>' + (linhas.length ? linhas.join('') : '<tr><td colspan="' + cab.length + '" class="tz-sub">' + esc(vazio || 'Nenhum registro.') + '</td></tr>') + '</tbody></table></div>'; }
    function sel1(arr, id) { return $.grep(arr || [], function (x) { return x.id == id; })[0]; }
    var DICAS = {};
    
    function lista(arr, tpl) { return $.map(arr, tpl).join(''); }

    function req(metodo, endereco, dados, fd) {
        var o = {url: endereco, type: metodo === 'GET' ? 'GET' : 'POST', dataType: 'json', headers: {'X-CSRF-TOKEN': token}};
        if (fd) { if (metodo !== 'POST') fd.append('_method', metodo); o.data = fd; o.processData = false; o.contentType = false; }
        else if (metodo === 'GET') o.data = dados; else o.data = $.extend({_method: metodo}, dados);
        return $.ajax(o);
    }
    function errosDe(xhr) {
        var j = xhr.responseJSON || {};
        if (j.erros) return j.erros;
        if (j.errors) { var l = []; $.each(j.errors, function (k, v) { l = l.concat(v); }); return l; }
        if (xhr.status === 403) return ['Você não tem permissão para esta ação.'];
        if (xhr.status === 419) return ['Sua sessão expirou. Recarregue a página e tente novamente.'];
        if (xhr.status === 429) return ['Muitas requisições. Aguarde alguns segundos.'];
        if (xhr.status === 413) return ['O arquivo é maior que o limite aceito pelo servidor.'];
        return ['Não foi possível concluir a operação. Tente novamente.'];
    }
    /** Mensagem com marca [[corrigir:tipo:id]] vira texto + botão que abre a janela para corrigir o problema. */
    var CORRIGIR_RX = /\s*\[\[corrigir:([a-z]+):(\d+)\]\]/;
    var CORRIGIR_TXT = {lead: 'Completar cadastro', contrato: 'Abrir contrato', permuta: 'Preencher permuta', pagamento: 'Abrir formas de pagamento', garantias: 'Abrir garantias'};
    function itemErro(x) {
        var m = CORRIGIR_RX.exec(String(x)), txt = String(x).replace(CORRIGIR_RX, '');
        return esc(txt) + (m ? ' <button type="button" class="cm-corrigir" data-corrigir="' + m[1] + ':' + m[2] + '">' + esc(CORRIGIR_TXT[m[1]] || 'Corrigir') + ' ›</button>' : '');
    }
    function erro(xhr) {
        var l = $.isArray(xhr) ? xhr : errosDe(xhr), temAcao = $.grep(l, function (x) { return CORRIGIR_RX.test(String(x)); }).length > 0;
        var html = l.length > 1 ? '<div style="text-align:left"><b>' + itemErro(l[0]) + '</b><ul class="cm-erros">' + l.slice(1).map(function (x) { return '<li>' + itemErro(x) + '</li>'; }).join('') + '</ul></div>' : '<div class="cm-erro1">' + itemErro(l[0]) + '</div>';
        return Swal.fire({customClass: CMSW, title: 'Atenção', html: html, type: temAcao ? 'warning' : 'error', icon: temAcao ? 'warning' : 'error', confirmButtonText: temAcao ? 'Fechar' : 'Entendi'});
    }
    $(document).on('click', '[data-corrigir]', function () {
        var p = String($(this).data('corrigir')).split(':'), t = p[0], id = Number(p[1]); Swal.close();
        $('.tz-modal-bg').remove(); pilha.length = 0;
        var c = sel1(S.d.contratos, id);
        if (t === 'lead') { var l = sel1((S.d.crm && S.d.crm.leads) || [], id); if (l) formLead(l); else erro(['Cadastro não encontrado nesta tela. Abra a aba CRM › Leads.']); }
        else if (t === 'contrato' && c) abrirContrato(id);
        else if (t === 'pagamento' && c) editarParcelasContrato(c);
        else if (t === 'permuta' && c) editarParcelasContrato(c, 'PERMUTA');
        else if (t === 'garantias' && c) formContratoAtualizar(c);
    });
    function ok(msg, avisos) {
        if (avisos && avisos.length) { return Swal.fire({customClass: CMSW, toast: true, position: 'top-end', icon: 'warning', title: msg, html: '<div style="font-size:12px;text-align:left"><b>Pendente:</b><br>' + $.map(avisos, function (a) { return esc(a); }).join('<br>') + '</div>', timer: 7000, timerProgressBar: true, showConfirmButton: false}); }
        return Swal.fire({customClass: CMSW, title: 'Sucesso', text: msg, type: 'success', icon: 'success', timer: 1600, showConfirmButton: false});
    }
    /** Volta a janela de origem (contrato, proposta, reserva...) depois de uma acao feita a partir dela. */
    function retomar() { var f = S.retorno; S.retorno = null; if (f && !pilha.length) { f(); } }
    function confirmar(t, txt, b) { return Swal.fire({customClass: CMSW, title: t, text: txt, type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: b || 'Confirmar', cancelButtonText: 'Cancelar'}).then(function (r) { var sim = !!(r && (r.value || r.isConfirmed)); if (!sim) { retomar(); } return sim; }); }
    function pedirTexto(t, rotulo, min) {
        return Swal.fire({customClass: CMSW, title: t, input: 'textarea', inputPlaceholder: rotulo, showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Cancelar',
            inputValidator: function (v) { return (!v || v.trim().length < (min || 10)) ? 'Informe ao menos ' + (min || 10) + ' caracteres.' : null; }
        }).then(function (r) { var v = (r && (r.value || r.isConfirmed) && r.value) ? String(r.value).trim() : null; if (!v) { retomar(); } return v; });
    }
    /** Executa a chamada e recarrega o empreendimento aberto. silencioso = sem aviso de sucesso (arrastes do kanban). */
    function agir(promessa, silencioso, depois) {
        if (S.ocupado) return $.Deferred().reject().promise();
        S.ocupado = true;
        return promessa.then(function (r) {
            S.ocupado = false;
            return carregar(S.id).then(function () { if (depois) { depois(r); } retomar(); return silencioso ? undefined : ok(r && r.message, r && r.avisos); });
        }, function (xhr) { S.ocupado = false; erro(xhr); retomar(); });
    }

    /* ------------------------------------------------------------------ select pesquisavel */
    var ssSeq = 0;
    function semAcento(s) { return String(s === null || s === undefined ? '' : s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function destacar(texto, termos) {
        var chars = Array.from(texto), n = chars.map(function (c) { var r = semAcento(c); return r.length === 1 ? r : c.toLowerCase(); }), marc = [], base = n.join('');
        if (base.length !== chars.length || !termos.length) return esc(texto);
        $.each(termos, function (i, t) { var p = base.indexOf(t); while (p >= 0) { for (var k = p; k < p + t.length; k++) marc[k] = true; p = base.indexOf(t, p + t.length); } });
        return chars.map(function (c, i) { return marc[i] ? '<mark>' + esc(c) + '</mark>' : esc(c); }).join('').replace(/<\/mark><mark>/g, '');
    }
    function selectPesquisavel(sel) {
        var $sel = $(sel);
        if ($sel.data('ss') || $sel.prop('multiple')) return;
        var id = ++ssSeq, ns = '.tzss' + id;
        var opts = $sel.find('option').map(function () { return {v: this.value, t: $.trim(this.text)}; }).get();
        var comBusca = opts.length > 7;
        var $w = $('<div class="tz-ss"><button type="button" class="tz-ss-btn"><span class="tz-ss-txt"></span></button></div>');
        $sel.data('ss', 1).hide().after($w);
        var $btn = $w.find('.tz-ss-btn'), $txt = $w.find('.tz-ss-txt'), $pop = null, filtrado = [], ativo = 0, termos = [], onScroll = null;
        if (sel.disabled) $btn.prop('disabled', true);
        function rotulo() { var v = String($sel.val() === null ? '' : $sel.val()), o = opts.filter(function (x) { return x.v === v; })[0]; $txt.text(o && o.t ? o.t : 'Selecione').toggleClass('vazio', !o || v === ''); }
        function fechar(foco) {
            if (!$pop) return;
            $pop.remove(); $pop = null; $(document).off(ns); $(window).off(ns);
            if (onScroll) { document.removeEventListener('scroll', onScroll, true); onScroll = null; }
            $btn.removeClass('aberto'); if (foco) $btn.focus();
        }
        function escolher(i, avancar) { var o = filtrado[i]; if (!o) return; $sel.val(o.v).trigger('change'); fechar(true); if (avancar && window.schmittEnterProximo) window.schmittEnterProximo(sel); }
        function rolar() {
            var $l = $pop.find('.tz-ss-list'), $it;
            $l.find('.tz-ss-it').removeClass('on'); $it = $l.find('.tz-ss-it').eq(ativo).addClass('on');
            if ($it.length) { var t = $it.position().top + $l.scrollTop(), b = t + $it.outerHeight(); if (t < $l.scrollTop()) $l.scrollTop(t); else if (b > $l.scrollTop() + $l.innerHeight()) $l.scrollTop(b - $l.innerHeight()); }
        }
        function desenhar(q) {
            termos = semAcento(q).split(/\s+/).filter(Boolean);
            filtrado = opts.filter(function (o) { if (termos.length && o.v === '') return false; var n = semAcento(o.t); return termos.every(function (t) { return n.indexOf(t) >= 0; }); });
            var atual = String($sel.val() === null ? '' : $sel.val()); ativo = 0;
            if (!termos.length) { $.each(filtrado, function (i, o) { if (o.v === atual) ativo = i; }); }
            $pop.find('.tz-ss-n').text(comBusca ? (termos.length ? filtrado.length + ' de ' + opts.length : opts.length + ' itens') : '');
            $pop.find('.tz-ss-list').html(filtrado.length ? filtrado.map(function (o, i) {
                return '<div class="tz-ss-it' + (i === ativo ? ' on' : '') + (o.v === atual && o.v !== '' ? ' sel' : '') + (o.v === '' ? ' vazio' : '') + '" data-i="' + i + '">' + (o.t ? destacar(o.t, termos) : 'Selecione') + '</div>';
            }).join('') : '<div class="tz-ss-vz">Nada encontrado para "' + esc(q) + '"</div>');
            rolar();
        }
        function abrir(inicial) {
            if ($pop || sel.disabled) return;
            $pop = $('<div class="tz-ss-pop"><div class="tz-ss-sb"' + (comBusca ? '' : ' style="display:none"') + '><input class="tz-ss-q" type="text" placeholder="Pesquisar..." autocomplete="off"><span class="tz-ss-n"></span></div><div class="tz-ss-list" tabindex="-1"></div></div>').appendTo('body');
            var r = $btn[0].getBoundingClientRect(), largura = Math.max(r.width, 240), abaixo = window.innerHeight - r.bottom, estilo = {left: Math.min(r.left, Math.max(8, window.innerWidth - largura - 8)), width: largura};
            if (abaixo < 300 && r.top > abaixo) { estilo.bottom = window.innerHeight - r.top + 4; $pop.find('.tz-ss-list').css('max-height', Math.min(260, r.top - 70)); }
            else { estilo.top = r.bottom + 4; $pop.find('.tz-ss-list').css('max-height', Math.min(260, Math.max(120, abaixo - 70))); }
            $pop.css(estilo); $btn.addClass('aberto');
            var $q = $pop.find('.tz-ss-q'); if (inicial) $q.val(inicial);
            desenhar($q.val()); (comBusca ? $q : $pop.find('.tz-ss-list')).focus();
            $q.on('input', function () { desenhar(this.value); });
            $pop.on('mousedown', '.tz-ss-it', function (e) { e.preventDefault(); escolher(Number($(this).data('i')), false); });
            $pop.on('mousemove', '.tz-ss-it', function () { var i = Number($(this).data('i')); if (i !== ativo) { ativo = i; rolar(); } });
            $pop.on('keydown', function (e) {
                var k = e.key;
                if (k === 'ArrowDown') { ativo = Math.min(filtrado.length - 1, ativo + 1); rolar(); } else if (k === 'ArrowUp') { ativo = Math.max(0, ativo - 1); rolar(); }
                else if (k === 'PageDown') { ativo = Math.min(filtrado.length - 1, ativo + 8); rolar(); } else if (k === 'PageUp') { ativo = Math.max(0, ativo - 8); rolar(); }
                else if (k === 'Enter') { escolher(ativo, true); } else if (k === 'Escape') { fechar(true); } else if (k === 'Tab') { escolher(ativo, false); } else return;
                e.preventDefault(); e.stopPropagation();
            });
            $(document).on('mousedown' + ns, function (e) { if (!$.contains($pop[0], e.target) && !$.contains($w[0], e.target)) fechar(false); });
            $(window).on('resize' + ns, function () { fechar(false); });
            onScroll = function (e) { if ($pop && !$.contains($pop[0], e.target) && e.target !== $pop[0]) fechar(false); };
            document.addEventListener('scroll', onScroll, true);
        }
        $btn.on('click', function () { if ($pop) fechar(true); else abrir(''); });
        $btn.on('keydown', function (e) {
            var k = e.key;
            if (k === 'Enter') { if (e.shiftKey || e.ctrlKey || e.altKey || e.metaKey) return; e.preventDefault(); if (window.schmittEnterProximo) window.schmittEnterProximo(sel); }
            else if (k === 'ArrowDown' || k === 'ArrowUp' || k === ' ') { e.preventDefault(); abrir(''); }
            else if (k.length === 1 && !e.ctrlKey && !e.altKey && !e.metaKey) { e.preventDefault(); abrir(k); }
        });
        $sel.on('change', rotulo); rotulo();
    }

    /* ------------------------------------------------------------------ modal e formularios */
    var pilha = [];
    /** Icone (SVG inline: nao depende de fonte externa) do cabecalho do modal, conforme o assunto do titulo. */
    var SVGI = {
        clip: '<path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/>',
        info: '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
        money: '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        doc: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        mark: '<path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>',
        swap: '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
        users: '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        home: '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        chart: '<polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/>',
        no: '<circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/>',
        layers: '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        shield: '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        filePlus: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="12" y1="18" x2="12" y2="12"/><line x1="9" y1="15" x2="15" y2="15"/>',
        pen: '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        send: '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
        check: '<polyline points="20 6 9 17 4 12"/>',
        nfe: '<path d="M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1z"/><path d="M16 8h-6a2 2 0 1 0 0 4h4a2 2 0 1 1 0 4H8"/><path d="M12 17.5v-11"/>',
        x: '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        eye: '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        sign: '<path d="M20 17.5V20H4"/><path d="M15.5 4.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4z"/>',
        upload: '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
        undo: '<polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>',
        fileUp: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><polyline points="9 14 12 11 15 14"/><line x1="12" y1="11" x2="12" y2="18"/>',
        print: '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>'
    };
    /** Botão só com ícone (SVG embutido, não depende do Font Awesome) e dica ao passar o mouse. */
    function ib(attr, titulo, ic, cls) { return '<button type="button" class="tz-btn sm cm-ib ' + (cls || '') + '" title="' + esc(titulo) + '" aria-label="' + esc(titulo) + '" ' + attr + '><svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (SVGI[ic] || '') + '</svg></button>'; }
    function iconeModal(t) {
        var m = [[/anexar|minuta|termo/i, 'clip'], [/sinal|pagamento|recebe|comiss|rateio|repasse/i, 'money'], [/proposta|simula|contrato|aditivo|documento|modelo/i, 'doc'], [/reserva/i, 'mark'], [/permuta|renegoc/i, 'swap'], [/oportunidade|lead|contato|cliente|comprador/i, 'users'], [/unidade|espelho|tabela|pre[cç]o/i, 'home'], [/concilia|integridade|carteira|mem[oó]ria|reajuste|[ií]ndice/i, 'chart'], [/cancel|recus|perd/i, 'no']], k = 'layers';
        for (var i = 0; i < m.length; i++) if (m[i][0].test(t)) { k = m[i][1]; break; }
        return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + SVGI[k] + '</svg>';
    }
    function modal(titulo, corpo, opts) {
        opts = opts || {};
        var $bg = $('<div class="tz-modal-bg"><div class="tz-modal cm' + (opts.sm ? ' sm' : '') + (opts.cmp ? ' cmp' : '') + (opts.cls ? ' ' + opts.cls : '') + '"><div class="tz-mh"><b><span class="cm-ic">' + iconeModal(titulo) + '</span><span>' + esc(titulo) + '</span></b><button type="button" class="tz-btn sm" data-x>✕</button></div><div class="tz-mb">' + corpo + '</div><div class="tz-mf"></div></div></div>');
        var $f = $bg.find('.tz-mf'), m = {$el: $bg, opts: opts, close: function () { $bg.remove(); pilha.pop(); }};
        // opts.sujo(): há alterações não salvas -> confirma antes de fechar (X, Esc ou Cancelar), para não perder o trabalho num clique sem querer
        m.tentar = function (depois) { var fim = function () { m.close(); if (depois) depois(); }; if (opts.sujo && opts.sujo()) confirmar('Descartar as alterações?', 'O que você alterou nesta janela ainda não foi salvo e será perdido.', 'Descartar').then(function (s) { if (s) fim(); }); else fim(); };
        if (opts.reabrir) { S.retorno = null; }
        $bg.on('click', '[data-x]', function () { m.tentar(function () { if (!opts.reabrir) { retomar(); } if (opts.aoFechar) opts.aoFechar(); }); });
        var bts = opts.botoes || [], mk = function (b) { var $b = $('<button type="button" class="tz-btn ' + (b.cls || '') + '">' + b.t + '</button>'); $b.on('click', function () { if (opts.reabrir) { S.retorno = b.t === 'Fechar' ? null : opts.reabrir; } b.fn(m, $b); }); return $b; };
        if (bts.length > 4) {   // muitas acoes: esquerda = fechar e acoes neutras; direita = perigosas (discretas) e a principal por ultimo
            var $l = $('<div class="cm-g l"></div>'), $r = $('<div class="cm-g r"></div>');
            $.each(bts, function (i, b) { var c = b.cls || ''; if (c.indexOf('danger') >= 0) $r.append(mk(b)); else if (c.indexOf('primary') >= 0 || c.indexOf('success') >= 0) $r.append(mk(b)); else $l.append(mk(b)); });
            $r.append($r.children('.primary,.success'));
            $f.append($l, $r).addClass('cm-mf2');
        } else $.each(bts, function (i, b) { $f.append(mk(b)); });
        if (!(opts.botoes || []).length) $f.hide();
        $bg.appendTo('body'); $bg.find('select:not(.sem-ss)').each(function () { selectPesquisavel(this); }); pilha.push(m);
        return m;
    }
    $(document).on('keydown', function (e) { if (e.key === 'Escape' && pilha.length && !$('.swal2-container').length && !$('.tz-ss-pop').length && !$('.cke_dialog:visible,.cke_maximized').length) { var sc = pilha[pilha.length - 1].$el.data('minSairCheia'); if (sc && sc()) return; var t = pilha[pilha.length - 1]; t.tentar(function () { retomar(); if (t.opts && t.opts.aoFechar) t.opts.aoFechar(); }); } });

    var HELP = {
        painel: 'Visão geral do empreendimento: situação das disciplinas, bloqueadores e o fluxo até o pacote de orçamento executivo.',
        plano: 'Plano de projetos: cada disciplina com escopo, entregáveis, responsável, datas e dependências. As marcadas como obrigatórias bloqueiam o pacote até serem aprovadas.',
        contratacao: 'Contratação dos projetistas: propostas, comparativo, contrato (aprovado por alçada), aditivos e etapas de pagamento. Cada etapa lançada vira conta a pagar no financeiro.',
        cronograma: 'Cronograma por disciplina com dependências e caminho crítico: o que atrasar uma disciplina crítica atrasa o conjunto. Reprogramações exigem motivo e ficam registradas.',
        versoes: 'Central de documentos: cada envio gera uma versão nova e imutável (SHA-256 dos arquivos). Alterações relevantes pedem ciência das áreas afetadas; a versão aprovada supera a anterior.',
        compat: 'Compatibilização em kanban. Arraste o conflito pelas etapas: Em correção exige responsável, Validação exige a solução, e Encerrado exige a versão corretiva ou o motivo.',
        art: 'ART/RRT por disciplina: responsável técnico, conselho, número, emissão, pagamento e validade. Projetos obrigatórios não são aprovados sem ART/RRT válida.',
        licencas: 'Licenças e protocolos por município e órgão (catálogo configurável), exigências dos órgãos com resposta e reenvio, e calendário de prazos.',
        pacote: 'Pacote de orçamento executivo: congela as versões aprovadas, memoriais, quadro de áreas, ART/RRT e premissas. Só é liberado ao próximo módulo sem nenhum bloqueador.',
        historico: 'Auditoria: quem fez o quê, quando e com qual justificativa.'
    };
    var DICAS = {
        escopo: 'O que o projetista entrega nesta disciplina (ex.: Legal + executivo).', entregaveis: 'Lista dos produtos: plantas, cortes, memorial, arquivos editáveis.', minimo: 'Obrigatória para o orçamento: precisa de versão aprovada e ART/RRT.',
        fase: 'Etapa do ciclo da disciplina.', progresso: 'Percentual de avanço de 0 a 100.', fornecedor_cli: 'Fornecedor do cadastro de clientes/fornecedores (use a busca acima do código).',
        valor: 'Valor em reais.', nota_tecnica: 'Avaliação técnica de 0 a 10, usada no comparativo.', revisoes: 'Revisões incluídas no preço.', conta_id: 'Código da conta do plano de contas que recebe os pagamentos.',
        solicitacao_id: 'Opcional: número da solicitação de compra que originou a contratação.', percentual: 'Percentual do contrato; as etapas devem somar 100%.', versao_id: 'Entrega (versão aprovada) que libera o pagamento desta etapa.',
        prioridade: 'Crítica bloqueia o pacote enquanto aberta.', projeto_origem_id: 'Disciplina que causou o conflito.', local: 'Onde ocorre (ex.: Shaft 03, fachada sul).', solucao: 'Solução proposta ou aplicada; obrigatória para ir à Validação.',
        versao_corretiva_id: 'Versão em que o conflito foi corrigido.', conselho: 'CREA, CAU ou CFT.', responsavel_tecnico: 'Profissional responsável pela ART/RRT.', validade: 'Fim da validade do documento.',
        bloqueio: 'Chave usada pela Estruturação (alvará/registro da incorporação).', bloqueia: 'Etapa que fica bloqueada até esta licença sair.', impeditiva: 'Marque se a exigência impede o prosseguimento.',
        municipio: 'Município em que a regra vale; vazio = qualquer.', tipo_empreendimento: 'Tipo de empreendimento; vazio = qualquer.'
    };
    function dicaCampo(f) { if (!S.dicas) return ''; var t = f.dica || DICAS[f.n]; return t ? '<small class="tz-dica-campo">' + esc(t) + '</small>' : ''; }
    /** Campo: {n, l, t: text|money|num|date|select|textarea|check|file, c: code|mid|desc|half|w10|full, o, ro, ph, max, v, dica} */
    function campo(f, v) {
        if (f.sep) return '<div class="tz-sep">' + esc(f.sep) + '</div>';
        var val = v[f.n] === undefined || v[f.n] === null ? (f.v === undefined ? '' : f.v) : v[f.n];
        var h = '<div class="tz-f ' + (f.c || '') + '"><label>' + esc(f.l) + '</label>';
        if (f.t === 'select') {
            h += '<select class="tz-sel sem-chosen" name="' + f.n + '"' + (f.ro ? ' disabled' : '') + '>' + (f.vazio === false ? '' : '<option value="">Selecione</option>') + $.map(f.o, function (o) {
                var id = typeof o === 'object' ? o.id : o, nm = typeof o === 'object' ? o.nome : o;
                return '<option value="' + esc(id) + '"' + (String(id) === String(val) ? ' selected' : '') + '>' + esc(nm) + '</option>';
            }).join('') + '</select>';
        } else if (f.t === 'textarea') { h += '<textarea class="tz-ta" rows="' + (f.rows || 3) + '" name="' + f.n + '" placeholder="' + esc(f.ph || '') + '">' + esc(val) + '</textarea>'; }
        else if (f.t === 'check') { h += '<label style="font-weight:600;text-transform:none;font-size:12px"><input type="checkbox" name="' + f.n + '" value="1"' + (val && val !== '0' ? ' checked' : '') + '> ' + esc(f.txt || '') + '</label>'; }
        else if (f.t === 'file') { h += '<input type="file" class="tz-in" name="' + f.n + '" style="height:auto;padding:8px">'; }
        else {
            if (f.t === 'money' && val !== '' && !isNaN(Number(val))) val = dec(val);
            if (f.t === 'date') val = String(val).slice(0, 10);
            if (f.t === 'datetime') val = String(val).replace(' ', 'T').slice(0, 16);
            h += '<input class="tz-in" type="' + (f.t === 'date' ? 'date' : (f.t === 'datetime' ? 'datetime-local' : 'text')) + '" name="' + f.n + '" value="' + esc(val) + '" placeholder="' + esc(f.ph || '') + '"' + (f.t === 'money' ? ' inputmode="decimal" data-money' : (f.t === 'num' ? ' inputmode="numeric"' : '')) + (f.max ? ' maxlength="' + f.max + '"' : '') + (f.ro ? ' readonly' : '') + '>';
        }
        return h + dicaCampo(f) + '</div>';
    }
    $(document).on('blur', '.tz-modal [data-money]', function () {
        var t = String(this.value || '').replace(/[^0-9,.\-]/g, ''); if (!t) return;
        if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.'); else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
        var n = parseFloat(t); if (!isNaN(n)) this.value = dec(n);
    });
    function coletar($m) {
        var o = {};
        $m.find('[name]').each(function () { if (this.type === 'file') return; if (this.type === 'checkbox') { o[this.name] = this.checked ? 1 : 0; return; } o[this.name] = $(this).val(); });
        return o;
    }
    /** Envia e fecha o modal: sucesso recarrega e confirma; erro mostra o alerta. */
    function submeter(m, chamada, depois) {
        if (!chamada || S.ocupado) return;
        S.ocupado = true;
        Swal.fire({customClass: CMSW, title: 'Salvando...', text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
        chamada.then(function (r) {
            S.ocupado = false; m.close();
            $.when(depois ? depois(r) : (S.id ? carregar(S.id) : null)).then(function () { ok(r && r.message); retomar(); });
        }, function (xhr) { S.ocupado = false; erro(xhr); });
    }
    function formModal(titulo, campos, valores, enviar, opts) {
        opts = opts || {};
        var corpo = (opts.aviso ? '<div class="tz-alert">' + opts.aviso + '</div>' : '') + '<div class="tz-fg">' + $.map(campos, function (f) { return campo(f, valores || {}); }).join('') + '</div>';
        var m = modal(titulo, corpo, {sm: opts.sm, cmp: opts.cmp, botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); retomar(); }}, {t: opts.ok || 'Salvar', cls: opts.cls || 'primary', fn: function (mm) { if (S.ocupado) return; submeter(mm, enviar(coletar(mm.$el), mm), opts.depois); }}]});
        if (opts.busca) buscaFornecedor(m);
        return m;
    }
    /** Busca de fornecedor acima do campo de codigo (cli com Forn = -1). */
    function buscaFornecedor(m) {
        var $cod = m.$el.find('[name=fornecedor_cli]'); if (!$cod.length) return;
        var $w = $cod.closest('.tz-f').addClass('tz-busca'), t;
        var $q = $('<input class="tz-in" placeholder="Buscar fornecedor por nome, CNPJ ou código" style="margin-bottom:6px">').val($cod.val() ? fornNome($cod.val()) : ''); $cod.before($q);
        var $l = $('<div class="tz-busca-list tz-hide"></div>').appendTo($w);
        $q.on('input', function () { var v = this.value; clearTimeout(t); if (v.length < 2) { $l.addClass('tz-hide'); return; } t = setTimeout(function () { req('GET', eu(S.id, '/fornecedores'), {q: v}).then(function (r) { $l.html(r.itens.map(function (x) { return '<div data-cod="' + x.Cod + '" data-nome="' + esc(x.Razao) + '">' + esc(x.Cod + ' — ' + x.Razao + (x.Cnpj ? ' (' + x.Cnpj + ')' : '')) + '</div>'; }).join('')).toggleClass('tz-hide', !r.itens.length); }); }, 300); });
        $l.on('click', 'div', function () { $cod.val($(this).data('cod')); $q.val($(this).data('nome')); $l.addClass('tz-hide'); });
    }


    /* ------------------------------------------------------------------ carga e render */
    function tiposO(o) { return $.map(o, function (n, k) { return {id: k, nome: n}; }); }
    function carregar(id, tid) {
        return req('GET', eu(id, '/dados'), {tabela: tid || S.tid || ''}).then(function (r) { S.id = id; S.d = r; S.tid = r.tabela ? Number(r.tabela.id) : null; render(); }, function (xhr) { erro(xhr); });
    }
    function abrir(id) { $('#comPainel,#comPerm').addClass('tz-hide'); $('#comDetalhe').removeClass('tz-hide').html('<div class="tz-sub" style="padding:30px">Carregando...</div>'); S.tab = 'painel'; S.tid = null; S.bloco = null; carregar(id); }
    function voltar() { window.location.href = C.base; }
    var ABAS = [['painel', 'Painel comercial'], ['espelho', 'Espelho de vendas'], ['tabelas', 'Tabelas de venda'], ['crm', 'CRM e oportunidades'], ['propostas', 'Simulações e propostas'], ['reservas', 'Reservas'], ['contratos', 'Contratos'], ['permutas', 'Permutas'], ['renegociacoes', 'Renegociações'], ['recebiveis', 'Recebíveis'], ['carteira', 'Carteira'], ['comissoes', 'Comissões'], ['reajustes', 'Índices e reajustes'], ['alcadas', 'Alçadas'], ['complementos', 'Vagas e depósitos'], ['relatorios', 'Relatórios'], ['auditoria', 'Auditoria'], ['historico', 'Histórico']];
    var COR_SIT = {DISPONIVEL: 'green', EM_PROPOSTA: 'purple', RESERVADA: 'orange', VENDIDA: 'blue', BLOQ_COMERCIAL: '', BLOQ_TECNICO: '', DISTRATADA: 'red', PERMUTADA: 'purple', INDISPONIVEL: ''};
    var COR_TAB = {RASCUNHO: '', EM_ANALISE: 'orange', APROVADA: 'blue', PUBLICADA: 'green', ENCERRADA: '', SUBSTITUIDA: ''};
    function sitU(s) { return C.situacoesUnidade[s] || s; }
    function mil(v) { return v === null || v === undefined ? '—' : (v >= 1000000 ? 'R$ ' + dec(v / 1000000, 2) + ' mi' : 'R$ ' + dec(v / 1000, 0) + ' mil'); }
    var HELP = {
        painel: 'Situação comercial do empreendimento: VGV, unidades por situação e o que impede a operação. As etapas seguintes (CRM, propostas, reservas, contratos e recebíveis) entram nas próximas entregas.',
        crm: 'Funil de oportunidades com leads, contatos, visitas e tarefas. Evita duplicidade por CPF/CNPJ, telefone e e-mail e registra toda mudança de etapa.',
        propostas: 'Simule o fluxo de pagamento (calculado em centavos, fecha sempre em 100%), veja margem e alçadas exigidas e envie a proposta. Ela fica presa à tabela vigente no envio e expira na validade.',
        reservas: 'Reserva a partir de proposta aprovada (ou autorização específica), com sinal, documentos, análise cadastral e prorrogações. Vencidas são liberadas pelo comando de liberação, exceto com sinal, análise aprovada ou exceção.',
        contratos: 'Contrato a partir da reserva aprovada: partes, parcelas da proposta, minuta versionada e assinaturas. Só fica ativo com todas as assinaturas; ao ativar, a unidade é vendida e os recebíveis são gerados sem duplicar. Contrato ativo não se altera.',
        reajustes: 'Índices econômicos (nunca sobrescritos: correção vira nova revisão), regra de reajuste por contrato em duas fases (até e após o evento de transição) e memória de cálculo por parcela. Índice ausente bloqueia o cálculo definitivo.',
        permutas: 'Bens recebidos como parte do pagamento: documentos, avaliação, análise jurídica, aprovação por alçada, transferência com comprovação, recebimento (registro no patrimônio) e liquidação da parcela. Só o valor aprovado entra no preço.',
        renegociacoes: 'Reparcelamento, antecipação, carência e quitação com desconto em contratos ativos: simulação com comparativo antes × depois, aprovação por alçada, termo/aditivo versionado e aplicação que substitui as parcelas sem apagá-las.',
        carteira: 'Saldo a receber dos contratos ativos, vencido por faixa de atraso e inadimplência. As baixas feitas no financeiro entram pela sincronização (idempotente).',
        comissoes: 'Comissão liberada em proporção ao que o cliente pagou, rateada entre os beneficiários. Pagamento solicitado, aprovado (outra pessoa) e registrado; erro se corrige por estorno.',
        relatorios: 'Vendas, estoque, funil, carteira, inadimplência, comissões, renegociações, permutas e auditoria, em tela ou CSV. Toda geração fica registrada.',
        auditoria: 'Trilha filtrável (quem, o quê, quando, origem e justificativa) e conferência de integridade: hashes, arquivos, recebíveis, renegociações e comissões.',
        recebiveis: 'Parcelas a receber geradas na ativação do contrato (uma por parcela, idempotente), com o título correspondente no financeiro.',
        alcadas: 'Quem pode aprovar cada exceção (desconto, margem, entrada, prazo, juros, índice, permuta, comissão) e até quanto.',
        espelho: 'Mapa por bloco e pavimento. A situação só muda aqui para bloqueios; venda, reserva e proposta seguem o fluxo próprio. Cada mudança usa bloqueio de concorrência e fica no histórico.',
        tabelas: 'Tabela de vendas versionada: rascunho → em análise → aprovada → publicada. Tabela publicada não se edita: crie nova versão. Só uma tabela vigente por finalidade; as propostas ficam presas à versão usada.',
        complementos: 'Vagas, depósitos e áreas comerciais com código, área e preço. Podem ser vinculados à unidade e não são excluídos quando vinculados ou vendidos.',
        historico: 'Auditoria: quem fez o quê, quando, com qual origem e justificativa.'
    };
    function render() {
        var d = S.d, e = d.empreendimento;
        var h = '<div class="tz-head"><div><h1>' + esc(e.codigo) + ' • ' + esc(e.nome) + '</h1><p>' + esc(e.endereco || '') + '</p></div><div class="tz-actions">' + btn('id="comVoltar"', 'Painel', '', 'fa-arrow-left') + '</div></div>';
        h += '<div class="tz-card tz-flow">' + $.map(passos(), function (p, i, a) { return '<div class="tz-step ' + (p.feito ? 'done' : (p.atual ? 'current' : '')) + '"' + (p.aba ? ' data-aba="' + p.aba + '" style="cursor:pointer"' : '') + '>' + (i + 1) + '. ' + esc(p.nome) + '</div>' + (i < 7 ? '<span class="tz-arrow">→</span>' : ''); }).join('') + '</div>';
        h += '<div class="tz-card"><div class="tz-tabs">' + $.map(ABAS, function (a) { return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</div><div class="tz-body" id="comAba"></div></div>';
        $('#comDetalhe').html(h); $('#comAba').html(aba());
    }
    function passos() {
        var d = S.d, tv = !!d.vigente, p = [{nome: 'Produto liberado', feito: d.liberado, aba: 'painel'}, {nome: 'Tabela aprovada e publicada', feito: tv, aba: 'tabelas'}, {nome: 'Lead e oportunidade'}, {nome: 'Simulação'}, {nome: 'Proposta'}, {nome: 'Reserva'}, {nome: 'Contrato'}, {nome: 'Recebíveis'}];
        p[2].feito = d.crm.leads.length > 0; p[2].aba = 'crm'; p[3].feito = d.propostas.length > 0; p[3].aba = 'propostas'; p[4].feito = $.grep(d.propostas, function (x) { return ['APROVADA', 'CONVERTIDA'].indexOf(x.situacao) >= 0; }).length > 0; p[4].aba = 'propostas'; var a = false; $.each(p, function (i, x) { x.atual = false; if (!x.feito && !a) { x.atual = true; a = true; } p[5].feito = $.grep(d.reservas || [], function (x) { return ['ATIVA', 'EM_ANALISE', 'APROVADA', 'CONVERTIDA'].indexOf(x.situacao) >= 0; }).length > 0; p[5].aba = 'reservas'; p[6].feito = $.grep(d.contratos || [], function (x) { return x.situacao === 'ATIVO'; }).length > 0; p[6].aba = 'contratos'; p[7].feito = (d.recebiveis || []).length > 0; p[7].aba = 'recebiveis'; });  return p;
    }
    function ajuda() {
        var t = HELP[S.tab]; if (!t) return '';
        return S.dicas ? '<div class="tz-dica"><i class="fas fa-info-circle"></i><div>' + esc(t) + ' <a href="#" data-dicas="0">ocultar dicas</a></div></div>' : '<div style="text-align:right;margin-bottom:6px"><a href="#" class="tz-dica-link" data-dicas="1"><i class="fas fa-question-circle"></i> mostrar dicas</a></div>';
    }
    function aba() { var f = {painel: tPainel, espelho: tEspelho, tabelas: tTabelas, crm: tCrm, propostas: tPropostas, reservas: tReservas, contratos: tContratos, permutas: tPermutas, renegociacoes: tRenegociacoes, carteira: tCarteira, comissoes: tComissoes, relatorios: tRelatorios, auditoria: tAuditoria, recebiveis: tRecebiveis, reajustes: tReajustes, alcadas: tAlcadas, complementos: tComplementos, historico: tHistorico}[S.tab]; return f ? ajuda() + f() : ''; }
    function refaz() { $('#comAba').html(aba()); }
    $(document).on('click', '[data-dicas]', function (e) { e.preventDefault(); S.dicas = String($(this).data('dicas')) === '1'; try { localStorage.setItem('comDicas2', S.dicas ? '1' : '0'); } catch (x) {} refaz(); });
    $(document).on('click', '#comPainel tr.clk', function () { abrir($(this).data('id')); });
    $(document).on('click', '#comVoltar', voltar);
    $(document).on('click', '.tz-tab', function () { S.tab = $(this).data('tab'); render(); });
    $(document).on('click', '.tz-step[data-aba]', function () { S.tab = $(this).data('aba'); render(); });
    $(document).on('click', '[data-sub]', function () { var p = String($(this).data('sub')).split(':'); S.sub[p[0]] = p[1]; refaz(); });

    /* ------------------------------------------------------------------ painel */
    function tPainel() {
        var d = S.d, k = d.kpis, s = k.situacoes;
        var h = '<div class="tz-mini com-kpis"><div><span>VGV total</span><b>' + mil(k.vgv_total) + '</b><small class="tz-sub">' + (d.tabela_ref ? 'Tabela V' + d.tabela_ref.versao + (d.tabela_ref.vigente ? ' vigente' : ' (sem vigência)') : 'Sem tabela') + '</small></div><div><span>VGV disponível</span><b>' + mil(k.vgv_disponivel) + '</b></div><div><span>VGV reservado</span><b>' + mil(k.vgv_reservado) + '</b></div><div><span>VGV vendido</span><b>' + mil(k.vgv_vendido) + '</b><small class="tz-sub">' + (k.vgv_total ? dec(k.vgv_vendido / k.vgv_total * 100, 1) : '0,0') + '% comercializado</small></div>' +
            '<div><span>Disponíveis</span><b style="color:#1d9969">' + s.DISPONIVEL + '</b></div><div><span>Reservadas / em proposta</span><b style="color:#e99a1b">' + (s.RESERVADA + s.EM_PROPOSTA) + '</b></div><div><span>Vendidas</span><b style="color:#2678d4">' + (s.VENDIDA + s.PERMUTADA) + '</b></div><div><span>Bloqueadas</span><b>' + (s.BLOQ_COMERCIAL + s.BLOQ_TECNICO + s.INDISPONIVEL) + '</b></div>' +
            '<div><span>Ticket médio</span><b>' + (k.ticket_medio === null ? '—' : mil(k.ticket_medio)) + '</b></div><div><span>Margem média</span><b>' + (k.margem_media === null ? '—' : pct(k.margem_media)) + '</b></div><div><span>Propostas abertas</span><b>' + (k.propostas_abertas || 0) + '</b><small class="tz-sub">' + (k.propostas_aprovacao || 0) + ' em aprovação · ' + (k.propostas_vencendo || 0) + ' vencendo</small></div><div><span>Desconto médio</span><b>' + (k.desconto_medio === null || k.desconto_medio === undefined ? '—' : pct(k.desconto_medio)) + '</b></div><div><span>Oportunidades</span><b>' + (k.oportunidades || 0) + '</b></div><div><span>Reservas vivas</span><b>' + (k.reservas_ativas || 0) + '</b><small class="tz-sub">' + (k.reservas_vencendo || 0) + ' vencendo em 48 h</small></div></div>';
        var bl = []; if (!d.liberado) bl.push(['Empreendimento não liberado comercialmente', 'Libere o destino Comercial na Estruturação do Empreendimento.']); if (!d.vigente) bl.push(['Sem tabela de vendas vigente', 'Nenhuma proposta ou reserva pode ser feita sem tabela aprovada, publicada e dentro da vigência.']); if (k.sem_preco) bl.push([k.sem_preco + ' unidade(s) sem preço', 'Calcule ou complete a tabela de vendas.']);
        h += '<div class="tz-two" style="margin-top:14px"><div>' + sec('Resumo por tipologia', '') + resumoTip() + '</div><div>' + sec('Bloqueadores e alertas', '') + '<div class="tz-list">' + (bl.length ? lista(bl, function (b) { return '<div class="tz-item"><div class="tz-mark x">!</div><div><b>' + esc(b[0]) + '</b><small>' + esc(b[1]) + '</small></div></div>'; }) : '<div class="tz-item"><div class="tz-mark">✓</div><div><b>Nenhum bloqueador</b><small>Empreendimento liberado, tabela vigente e unidades com preço.</small></div></div>') + '</div></div></div>';
        return h;
    }
    function resumoTip() {
        var m = {}; $.each(S.d.espelho, function (i, u) { var k = u.tipologia || '—'; m[k] = m[k] || {n: 0, disp: 0, vend: 0, preco: 0, area: u.area_privativa}; m[k].n++; if (u.situacao === 'DISPONIVEL') m[k].disp++; if (u.situacao === 'VENDIDA' || u.situacao === 'PERMUTADA') m[k].vend++; m[k].preco += Number(u.preco || 0); });
        return tabela(['Tipologia', 'Total', 'Disponível', 'Preço médio', 'Vendido'], $.map(Object.keys(m), function (k) { var x = m[k]; return '<tr><td>' + esc(k) + ' <span class="tz-sub">' + dec(x.area) + ' m²</span></td><td>' + x.n + '</td><td>' + x.disp + '</td><td class="tz-nw">' + (x.preco ? brl(x.preco / x.n) : '—') + '</td><td>' + dec(x.vend / x.n * 100, 1) + '%</td></tr>'; }), 'Sem unidades.');
    }

    /* ------------------------------------------------------------------ espelho */
    function tEspelho() {
        var d = S.d, us = d.espelho, blocos = {}; $.each(us, function (i, u) { blocos[u.bloco_id + '|' + u.bloco] = 1; });
        var bl = Object.keys(blocos); if (!S.bloco || bl.map(function (b) { return b.split('|')[0]; }).indexOf(String(S.bloco)) < 0) S.bloco = bl.length ? bl[0].split('|')[0] : null;
        var filtro = S.filtroSit || '';
        var sel = $.grep(us, function (u) { return String(u.bloco_id) === String(S.bloco) && (!filtro || u.situacao === filtro); });
        var pavs = {}; $.each(sel, function (i, u) { var k = u.pavimento_ordem + '|' + u.pavimento; (pavs[k] = pavs[k] || []).push(u); });
        var ks = Object.keys(pavs).sort(function (a, b) { return Number(b.split('|')[0]) - Number(a.split('|')[0]); });
        var h = '<div class="com-esp"><div class="com-towers"><b>Blocos</b>' + $.map(bl, function (b) { var p = b.split('|'); return '<div class="com-tower' + (String(p[0]) === String(S.bloco) ? ' on' : '') + '" data-bloco="' + p[0] + '">' + esc(p[1]) + ' <span class="tz-sub">' + $.grep(us, function (u) { return String(u.bloco_id) === p[0]; }).length + ' un.</span></div>'; }).join('') +
            '<div class="tz-sub" style="margin:14px 0 6px">Legenda</div>' + $.map(['DISPONIVEL', 'EM_PROPOSTA', 'RESERVADA', 'VENDIDA', 'BLOQ_COMERCIAL', 'BLOQ_TECNICO', 'DISTRATADA', 'PERMUTADA'], function (s) { return '<div class="com-legitem"><span class="com-leg leg-' + s + '"></span> ' + esc(sitU(s)) + '</div>'; }).join('') + '</div><div class="com-mirror"><div class="tz-ib" style="justify-content:flex-start;margin-bottom:10px"><select id="comFiltroSit" class="tz-sel sem-chosen" style="min-width:200px"><option value="">Todas as situações</option>' + $.map(C.situacoesUnidade, function (n, k) { return '<option value="' + k + '"' + (filtro === k ? ' selected' : '') + '>' + esc(n) + '</option>'; }).join('') + '</select>' +
            (d.tabela_ref ? '<span class="tz-sub">Preços da tabela V' + d.tabela_ref.versao + ' (' + esc(C.situacoesTabela[d.tabela_ref.situacao]) + ')' + (d.tabela_ref.vigente ? '' : ' — <b style="color:#b7354a">sem tabela vigente</b>') + '</span>' : '<span class="tz-sub" style="color:#b7354a">Nenhuma tabela de vendas</span>') + '</div>' +
            (ks.length ? $.map(ks, function (k) { var p = k.split('|'); return '<div class="com-floor"><div class="com-floorlabel">' + esc(p[1].replace('Pavimento ', '') + 'º') + '</div>' + $.map(pavs[k], function (u) {
                return '<div class="com-unit sit-' + u.situacao + '" data-un="' + u.id + '" title="' + esc(sitU(u.situacao)) + '"><b>' + esc(u.numero) + '</b><small>' + esc((u.tipologia || '') + ' • ' + (u.preco ? mil(u.preco) : 'sem preço')) + '</small>' + (u.situacao !== 'DISPONIVEL' ? '<small>' + esc(sitU(u.situacao)) + '</small>' : '') + '</div>'; }).join('') + '</div>'; }).join('') : '<div class="tz-sub">Nenhuma unidade neste filtro.</div>') + '</div></div>';
        return h;
    }
    $(document).on('click', '[data-bloco]', function () { S.bloco = $(this).data('bloco'); refaz(); });
    $(document).on('change', '#comFiltroSit', function () { S.filtroSit = $(this).val(); refaz(); $('#comFiltroSit').each(function () { selectPesquisavel(this); }); });
    $(document).on('click', '[data-un]', function () { abrirUnidade($(this).data('un')); });
    function abrirUnidade(uid) {
        req('GET', eu(S.id, '/unidades/' + uid)).then(function (r) {
            var u = r.unidade; if (!u) return;
            var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(sitU(u.situacao), COR_SIT[u.situacao]) + '</b></div><div><span>Preço vigente</span><b>' + (u.preco ? brl(u.preco) : '—') + '</b></div><div><span>Custo estimado</span><b>' + (u.custo ? brl(u.custo) : '—') + '</b></div><div><span>Margem estimada</span><b>' + (u.margem === null ? '—' : pct(u.margem)) + '</b></div></div>' +
                '<table class="tz-tbl" style="margin-top:10px"><tbody><tr><td>Bloco / pavimento</td><td>' + esc(u.bloco) + ' / ' + esc(u.pavimento) + '</td><td>Tipologia</td><td>' + esc((u.tipologia || '—') + (u.tipologia_desc ? ' — ' + u.tipologia_desc : '')) + '</td></tr><tr><td>Área privativa / comum / total</td><td>' + dec(u.area_privativa) + ' / ' + dec(u.area_comum) + ' / ' + dec(u.area_total) + ' m²</td><td>Fração ideal</td><td>' + dec(u.fracao_ideal, 6) + '%</td></tr>' +
                '<tr><td>Quartos / suítes / vagas</td><td>' + u.quartos + ' / ' + u.suites + ' / ' + u.vagas + (u.vaga_ident ? ' (' + esc(u.vaga_ident) + ')' : '') + '</td><td>Posição solar</td><td>' + esc(u.posicao_solar || '—') + '</td></tr><tr><td>Vista</td><td>' + esc(u.vista || '—') + '</td><td>Diferenciais</td><td>' + esc(u.diferenciais || '—') + '</td></tr><tr><td>Planta</td><td>' + esc(u.planta || '—') + '</td><td>Complementos</td><td>' + (r.complementos.length ? esc($.map(r.complementos, function (c) { return c.codigo; }).join(', ')) : '—') + '</td></tr></tbody></table>' +
                (u.motivo ? '<div class="tz-alert" style="margin-top:10px">Motivo: ' + esc(u.motivo) + '</div>' : '') + (r.bloqueios.length ? '<div class="tz-alert" style="margin-top:10px"><b>Para propor/reservar:</b><br>' + esc(r.bloqueios.join(' ')) + '</div>' : '') +
                '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Histórico</h3>' + tabela(['Data', 'Ação', 'Origem', 'Quem', 'Justificativa'], $.map(r.historico, function (x) { return '<tr><td class="tz-nw">' + fmtDH(x.created_at) + '</td><td>' + esc(x.acao) + '</td><td>' + esc(x.origem || '') + '</td><td>' + esc(x.usuario || '') + '</td><td>' + esc(x.justificativa || '') + '</td></tr>'; }), 'Sem registros.');
            var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}], perm = can('espelho'), trs = C.transicoes[u.situacao] || [];
            if (perm) bt.push({t: 'Dados comerciais', fn: function (m) { m.close(); formDados(u); }});
            if (perm && trs.length) bt.push({t: 'Alterar situação', cls: 'primary', fn: function (m) { m.close(); formSituacao(u, trs); }});
            modal('Unidade ' + u.numero, corpo, {botoes: bt});
        }, erro);
    }
    function formSituacao(u, trs) {
        formModal('Situação da unidade ' + u.numero, [{n: 'situacao', l: 'Nova situação', c: 'half', t: 'select', o: $.map(trs, function (s) { return {id: s, nome: sitU(s)}; }), vazio: false}, {n: 'motivo', l: 'Motivo (obrigatório em bloqueios)', c: 'full', t: 'textarea', rows: 3}], {}, function (d) { return req('POST', eu(S.id, '/unidades/' + u.id + '/situacao'), $.extend(d, {versao: u.versao})); },
            {sm: true, ok: 'Confirmar', aviso: 'A situação é revalidada no momento da confirmação, com bloqueio de concorrência. Reservas, propostas e vendas seguem o fluxo próprio.'});
    }
    function formDados(u) {
        formModal('Dados comerciais ' + u.numero, [{n: 'vista', l: 'Vista', c: 'half', max: 80, ph: 'Vista livre, mar...'}, {n: 'diferenciais', l: 'Diferenciais', c: 'full', max: 255, ph: 'esquina, terraço, acabamento premium'}], u, function (d) { return req('POST', eu(S.id, '/unidades/' + u.id + '/dados'), $.extend(d, {versao: u.versao})); },
            {sm: true, aviso: 'Vista e diferenciais alimentam as regras de formação de preço (valorização) da tabela.'});
    }

    /* ------------------------------------------------------------------ tabelas de venda */
    function tTabelas() {
        var d = S.d, t = d.tabela, ed = P('precificar');
        var h = sec('Versões da tabela de vendas', (ed ? (d.tabelas.length ? '' : btn('id="comTabNova"', 'Nova tabela de vendas', 'primary sm', 'fa-plus')) : '')) + tabela(['Finalidade', 'Versão', 'Situação', 'Vigência', 'VGV', 'Criada por', 'Justificativa', ''], $.map(d.tabelas, function (x) {
            return '<tr' + (t && x.id == t.id ? ' style="background:#eaf3ff"' : '') + '><td>' + esc(C.finalidades[x.finalidade] || x.finalidade) + '</td><td><b>V' + x.versao + '</b></td><td>' + badge(C.situacoesTabela[x.situacao], COR_TAB[x.situacao]) + (d.vigente == x.id ? ' ' + badge('Vigente', 'green') : '') + '</td><td class="tz-nw">' + fmtData(x.vigencia_ini) + ' → ' + (x.vigencia_fim ? fmtData(x.vigencia_fim) : '…') + '</td><td class="tz-nw">' + mil(x.vgv) + '</td><td>' + esc(x.usuario || '') + '<br><small class="tz-sub">' + fmtDH(x.created_at) + '</small></td><td>' + esc((x.justificativa || '').substr(0, 60)) + '</td><td class="tz-ib">' + btn('data-tab-abrir="' + x.id + '"', t && x.id == t.id ? 'Aberta' : 'Abrir') +
                (ed && ['PUBLICADA', 'SUBSTITUIDA', 'ENCERRADA', 'APROVADA'].indexOf(x.situacao) >= 0 && !$.grep(d.tabelas, function (y) { return y.situacao === 'RASCUNHO' || y.situacao === 'EM_ANALISE'; }).length && d.tabelas[0].id == x.id ? btn('data-tab-versao="' + x.id + '"', 'Nova versão', 'sm primary') : '') + '</td></tr>';
        }), 'Nenhuma tabela. Crie a primeira tabela de vendas deste empreendimento.');
        if (!t) return h;
        var sub = S.sub.tabela || 'precos', rasc = t.situacao === 'RASCUNHO';
        h += '<div style="margin-top:16px"><div class="tz-chips">' + $.map([['precos', 'Preços por unidade'], ['regras', 'Regras de formação'], ['param', 'Parâmetros e condições'], ['aprov', 'Aprovação e publicação']], function (s) { return '<button type="button" class="tz-chip' + (sub === s[0] ? ' active' : '') + '" data-sub="tabela:' + s[0] + '">' + s[1] + '</button>'; }).join('') + '<span class="tz-sub" style="align-self:center">V' + t.versao + ' — ' + esc(C.situacoesTabela[t.situacao]) + (d.integridade === false ? ' ' + '</span>' + badge('CONTEÚDO ALTERADO', 'red') : '</span>') + '</div>' + ({precos: tbPrecos, regras: tbRegras, param: tbParam, aprov: tbAprov}[sub] || tbPrecos)(t, rasc) + '</div>';
        return h;
    }
    $(document).on('click', '[data-tab-abrir]', function () { S.tid = $(this).data('tab-abrir'); S.sub.tabela = 'precos'; carregar(S.id, S.tid); });
    function camposTabela(nova) {
        return [{n: 'finalidade', l: 'Finalidade', c: 'half', t: 'select', o: tiposO(C.finalidades), vazio: false, ro: !nova}, {n: 'vigencia_ini', l: 'Vigência inicial', c: 'mid', t: 'date'}, {n: 'vigencia_fim', l: 'Vigência final', c: 'mid', t: 'date'}, {n: 'preco_m2', l: 'Preço/m² (s/ tipologia)', c: 'mid', t: 'money'},
            {n: 'margem_minima', l: 'Margem mín. (%)', c: 'mid', t: 'money'}, {n: 'desconto_max_pct', l: 'Desc. máx. (%)', c: 'mid', t: 'money'}, {n: 'entrada_min_pct', l: 'Entrada mín. (%)', c: 'mid', t: 'money'}, {n: 'comissao_pct', l: 'Comissão (%)', c: 'mid', t: 'money'}, {n: 'tributos_pct', l: 'Tributos (%)', c: 'mid', t: 'money'}, {n: 'desp_financeiras_pct', l: 'Desp. financ. (%)', c: 'mid', t: 'money'},
            {sep: 'Condição de pagamento padrão'}, {n: 'c_entrada', l: 'Entrada (%)', c: 'mid', t: 'money'}, {n: 'c_mensais', l: 'Mensais', c: 'mid', t: 'num'}, {n: 'c_reforcos', l: 'Reforços', c: 'mid', t: 'num'}, {n: 'c_chaves', l: 'Chaves (%)', c: 'mid', t: 'money'},
            {sep: 'Índices'}, {n: 'i_ate', l: 'Índice até as chaves', c: 'mid', t: 'select', o: ['CUB-SC', 'INCC', 'IPCA', 'IGP-M', 'INPC', 'Sem correção']}, {n: 'i_apos', l: 'Índice após as chaves', c: 'mid', t: 'select', o: ['IPCA', 'IGP-M', 'INPC', 'CUB-SC', 'INCC', 'Sem correção']}, {n: 'i_juros', l: 'Juros após (% a.m.)', c: 'mid', t: 'money'},
            {n: 'aprovadores', l: 'Aprovadores', c: 'full', max: 255, ph: 'Diretoria Comercial; Diretoria Financeira'}].concat(nova ? [{n: 'justificativa', l: 'Justificativa', c: 'full', max: 255}] : []);
    }
    function valoresTabela(t) {
        var v = $.extend({}, t || {}), c = (t && t.condicoes) || {}, i = (t && t.indices) || {};
        v.c_entrada = c.entrada_pct; v.c_mensais = c.mensais; v.c_reforcos = c.reforcos; v.c_chaves = c.chaves_pct; v.i_ate = i.ate_chaves; v.i_apos = i.apos_chaves; v.i_juros = i.juros_apos_pct; return v;
    }
    function empacotar(d) {
        d.condicoes = {entrada_pct: d.c_entrada, mensais: d.c_mensais, reforcos: d.c_reforcos, chaves_pct: d.c_chaves}; d.indices = {ate_chaves: d.i_ate, apos_chaves: d.i_apos, juros_apos_pct: d.i_juros};
        $.each(['c_entrada', 'c_mensais', 'c_reforcos', 'c_chaves', 'i_ate', 'i_apos', 'i_juros'], function (i, k) { delete d[k]; }); return d;
    }
    $(document).on('click', '#comTabNova', function () {
        formModal('Nova tabela de vendas', camposTabela(true), valoresTabela({finalidade: 'VENDA', preco_m2: S.d.empreendimento.preco_m2, margem_minima: S.d.empreendimento.margem_minima, vigencia_ini: S.d.hoje}), function (d) { return req('POST', eu(S.id, '/tabelas'), empacotar(d)); }, 
            {cmp: true, ok: 'Criar rascunho', aviso: 'O preço de cada unidade parte da tipologia (ou da área x preço/m²), recebe as regras de valorização e é confrontado com o custo do orçamento aprovado.', depois: function (r) { return carregar(S.id, r.tabela); }});
    });
    $(document).on('click', '[data-tab-versao]', function () {
        var b = sel1(S.d.tabelas, $(this).data('tab-versao')); var full = S.d.tabela && S.d.tabela.id == b.id ? S.d.tabela : null;
        formModal('Nova versão a partir da V' + b.versao, [{n: 'vigencia_ini', l: 'Vigência inicial', c: 'mid', t: 'date'}, {n: 'vigencia_fim', l: 'Vigência final', c: 'mid', t: 'date'}, {n: 'reajuste_geral_pct', l: 'Reajuste geral (%)', c: 'code', t: 'money'}, {n: 'justificativa', l: 'Justificativa da nova versão', c: 'full', t: 'textarea', rows: 3}], {vigencia_ini: S.d.hoje, reajuste_geral_pct: 0}, function (d) { return req('POST', eu(S.id, '/tabelas/' + b.id + '/versao'), d); },
            {ok: 'Criar rascunho', aviso: 'Copia regras e preços da versão escolhida (que permanece intacta). Propostas, reservas e contratos existentes continuam vinculados à versão original. O reajuste geral vale para preços manuais; os demais são recalculados.', depois: function (r) { return carregar(S.id, r.tabela); }});
    });
    function tbPrecos(t, rasc) {
        var d = S.d, ed = P('precificar') && rasc;
        return '<div class="tz-mini" style="margin:10px 0"><div><span>VGV da tabela</span><b>' + mil(t.vgv) + '</b></div><div><span>Unidades</span><b>' + d.itens.length + '</b></div><div><span>Margem mínima</span><b>' + pct(t.margem_minima) + '</b></div><div><span>Desconto máximo</span><b>' + pct(t.desconto_max_pct) + '</b></div></div>' + sec('Preços por unidade', ed ? btn('data-tab-acao="recalcular"', 'Recalcular', 'sm', 'fa-sync') : '') +
            tabela(['Unidade', 'Preço-base', 'Ajustes', 'Preço final', 'Custo estimado', 'Margem', 'Origem', ''], $.map(d.itens, function (i) {
                var baixa = i.margem_pct !== null && Number(i.margem_pct) < Number(t.margem_minima);
                return '<tr><td><b>' + esc(i.numero) + '</b></td><td class="tz-nw">' + brl(i.preco_base) + '</td><td class="tz-nw">' + brl(i.ajustes) + '</td><td class="tz-nw"><b>' + brl(i.preco_final) + '</b></td><td class="tz-nw">' + (i.custo_estimado > 0 ? brl(i.custo_estimado) : '—') + '</td><td>' + (i.margem_pct === null ? '—' : badge(pct(i.margem_pct), baixa ? 'red' : 'green')) + '</td><td>' + (i.manual == 1 ? badge('Manual', 'orange') + '<div class="tz-sub">' + esc(i.justificativa || '') + '</div>' : '<span title="' + esc(JSON.stringify(i.calculo && i.calculo.regras || [])) + '">Calculado</span>') + '</td><td class="tz-ib">' + (ed ? btn('data-preco-un="' + i.unidade_id + '"', 'Preço manual') : '') + '</td></tr>';
            }), 'Sem itens.');
    }
    $(document).on('click', '[data-preco-un]', function () {
        var uid = $(this).data('preco-un'), t = S.d.tabela, i = $.grep(S.d.itens, function (x) { return x.unidade_id == uid; })[0];
        var m = formModal('Preço manual — ' + i.numero, [{n: 'preco', l: 'Preço (R$)', c: 'mid', t: 'money'}, {n: 'justificativa', l: 'Justificativa (obrigatória)', c: 'full', t: 'textarea', rows: 3}], {preco: i.preco_final, justificativa: i.justificativa}, function (d) { return req('POST', eu(S.id, '/tabelas/' + t.id + '/unidades/' + uid + '/preco'), d); }, {sm: true, aviso: 'O preço manual é mantido nos recálculos e fica registrado com a justificativa.'});
        if (i.manual == 1) m.$el.find('.tz-mf').prepend('<button type="button" class="tz-btn danger" id="comRestaurar" style="margin-right:auto">Voltar ao cálculo</button>');
        m.$el.on('click', '#comRestaurar', function () { m.close(); agir(req('POST', eu(S.id, '/tabelas/' + t.id + '/unidades/' + uid + '/preco'), {restaurar: 1})); });
    });
    $(document).on('click', '[data-tab-acao="recalcular"]', function () { agir(req('POST', eu(S.id, '/tabelas/' + S.d.tabela.id + '/recalcular'))); });
    function tbRegras(t, rasc) {
        var d = S.d, ed = P('precificar') && rasc;
        return sec('Regras de formação e valorização', ed ? btn('data-regra="novo"', 'Regra', 'primary sm', 'fa-plus') : '') + tabela(['Tipo', 'Chave', 'Modo', 'Valor', 'Descrição', ''], $.map(d.regras, function (r) {
            return '<tr><td>' + esc(C.tiposRegra[r.tipo] || r.tipo) + '</td><td>' + esc(r.chave || '—') + '</td><td>' + esc(C.modosRegra[r.modo]) + '</td><td class="tz-nw">' + (r.modo === 'PCT' ? dec(r.valor) + '%' : brl(r.valor)) + '</td><td>' + esc(r.descricao || '') + '</td><td class="tz-ib">' + (ed ? btn('data-regra="ed:' + r.id + '"', 'Editar') + (P('excluir') ? btn('data-regra="del:' + r.id + '"', '✕', 'sm danger') : '') : '') + '</td></tr>';
        }), 'Nenhuma regra: o preço é o da tipologia.') + '<div class="tz-sub" style="margin-top:8px">Pavimento: valor por andar acima do 1º. Posição solar: compara com a posição da unidade. Vista e diferencial: comparam com os dados comerciais da unidade (espelho). Vaga adicional: chave = vagas do padrão; cobra por vaga acima.</div>';
    }
    $(document).on('click', '[data-regra]', function () {
        var p = String($(this).data('regra')).split(':'), t = S.d.tabela;
        if (p[0] === 'del') { confirmar('Excluir regra?', 'Os preços serão recalculados.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', eu(S.id, '/tabelas/' + t.id + '/regras/' + p[1]))); }); return; }
        var r = p[0] === 'ed' ? sel1(S.d.regras, p[1]) : {modo: 'PCT', tipo: 'SOLAR'};
        formModal(r.id ? 'Editar regra' : 'Nova regra', [{n: 'tipo', l: 'Tipo', c: 'full', t: 'select', o: tiposO(C.tiposRegra), vazio: false}, {n: 'chave', l: 'Chave', c: 'half', max: 80, ph: 'Norte, vista livre, esquina...'}, {n: 'modo', l: 'Modo', c: 'half', t: 'select', o: tiposO(C.modosRegra), vazio: false}, {n: 'valor', l: 'Valor', c: 'mid', t: 'money'}, {n: 'descricao', l: 'Descrição', c: 'full', max: 150}], r,
            function (d) { if (r.id) d.id = r.id; return req('POST', eu(S.id, '/tabelas/' + t.id + '/regras'), d); }, {aviso: 'Pavimento e vaga adicional são sempre em valor (R$). Redutor é aplicado como desconto.'});
    });
    function tbParam(t, rasc) {
        var c = t.condicoes || {}, i = t.indices || {};
        return sec('Parâmetros', P('precificar') && rasc ? btn('id="comTabParam"', 'Editar', 'sm', 'fa-pen') : '') + '<table class="tz-tbl"><tbody><tr><td>Finalidade</td><td>' + esc(C.finalidades[t.finalidade]) + '</td><td>Vigência</td><td>' + fmtData(t.vigencia_ini) + ' → ' + (t.vigencia_fim ? fmtData(t.vigencia_fim) : 'sem fim') + '</td></tr><tr><td>Preço/m² de apoio</td><td>' + brl(t.preco_m2) + '</td><td>Orçamento de custo</td><td>' + (t.orc_id ? (function () { var o = sel1(S.d.orcamentos, t.orc_id); return o ? 'V' + o.versao + ' — ' + brl(o.total) : '#' + t.orc_id; })() : 'Viabilidade (rateio)') + '</td></tr>' +
            '<tr><td>Margem mínima</td><td>' + pct(t.margem_minima) + '</td><td>Desconto máximo · entrada mínima</td><td>' + pct(t.desconto_max_pct) + ' · ' + pct(t.entrada_min_pct) + '</td></tr><tr><td>Comissão · tributos · desp. financeiras</td><td>' + pct(t.comissao_pct) + ' · ' + pct(t.tributos_pct) + ' · ' + pct(t.desp_financeiras_pct) + '</td><td>Aprovadores</td><td>' + esc(t.aprovadores || '—') + '</td></tr>' +
            '<tr><td>Condição padrão</td><td>' + (c.entrada_pct !== undefined ? 'Entrada ' + pct(c.entrada_pct) + ' · ' + c.mensais + ' mensais · ' + c.reforcos + ' reforços · chaves ' + pct(c.chaves_pct) : '—') + '</td><td>Índices</td><td>' + (i.ate_chaves ? esc(i.ate_chaves) + ' até as chaves; ' + esc(i.apos_chaves) + ' + ' + pct(i.juros_apos_pct) + ' após' : '—') + '</td></tr></tbody></table>' + (t.motivo_recusa ? '<div class="tz-alert" style="margin-top:10px">Recusada: ' + esc(t.motivo_recusa) + '</div>' : '');
    }
    $(document).on('click', '#comTabParam', function () {
        var t = S.d.tabela, orcs = $.map(S.d.orcamentos, function (o) { return {id: o.id, nome: 'V' + o.versao + ' — ' + brl(o.total)}; });
        var campos = camposTabela(false); campos.splice(3, 0, {n: 'orc_id', l: 'Orçamento de custo (aprovado)', c: 'half', t: 'select', o: orcs});
        formModal('Parâmetros da tabela V' + t.versao, campos, valoresTabela(t), function (d) { return req('POST', eu(S.id, '/tabelas/' + t.id + '/parametros'), empacotar(d)); }, {cmp: true, aviso: 'Alterar parâmetros recalcula os preços e as margens.'});
    });
    function tbAprov(t, rasc) {
        var d = S.d, ab = $.grep(d.bloqueadores, function (b) { return !b.ok; });
        var h = '<div class="tz-two"><div>' + sec('Checklist', badge(ab.length ? ab.length + ' pendência(s)' : 'Sem pendências', ab.length ? 'red' : 'green')) + '<div class="tz-list">' + lista(d.bloqueadores, function (b) {
            return '<div class="tz-item"><div class="tz-mark ' + (b.ok ? '' : 'x') + '">' + (b.ok ? '✓' : '!') + '</div><div><b>' + esc(b.rotulo) + '</b><small>' + esc(b.detalhe) + '</small></div><div>' + badge(b.ok ? 'OK' : (b.chave === 'MARGEM_MINIMA' ? 'Exige alçada' : 'Bloqueador'), b.ok ? 'green' : 'red') + '</div></div>'; }) + '</div></div><div>' + sec('Fluxo: ' + C.situacoesTabela[t.situacao], '') +
            '<table class="tz-tbl"><tbody><tr><td>Enviada</td><td>' + (t.submetido_por ? esc(t.submetido_por) + ' · ' + fmtDH(t.submetido_em) : '—') + '</td></tr><tr><td>Aprovada</td><td>' + (t.aprovado_por ? esc(t.aprovado_por) + ' · ' + fmtDH(t.aprovado_em) : '—') + '</td></tr><tr><td>Publicada</td><td>' + (t.publicado_por ? esc(t.publicado_por) + ' · ' + fmtDH(t.publicado_em) : '—') + '</td></tr><tr><td>Sua alçada (VGV)</td><td>' + (d.limite_alcada === null ? 'Sem limite' : brl(d.limite_alcada)) + '</td></tr><tr><td>SHA-256</td><td><span class="prj-hash">' + esc(t.hash_conteudo ? String(t.hash_conteudo).substr(0, 24) + '…' : '—') + '</span> ' + (d.integridade === true ? badge('Íntegro', 'green') : (d.integridade === false ? badge('ALTERADO', 'red') : '')) + '</td></tr></tbody></table><div class="tz-ib" style="justify-content:flex-start;margin-top:12px">' +
            (t.situacao === 'RASCUNHO' && P('submeter') ? btn('data-tab-acao="submeter"', 'Enviar à análise', 'primary', 'fa-paper-plane') : '') + (t.situacao === 'RASCUNHO' && P('excluir') ? btn('data-tab-acao="excluir"', 'Excluir rascunho', 'danger') : '') +
            (t.situacao === 'EM_ANALISE' && P('aprovar') ? btn('data-tab-acao="aprovar"', 'Aprovar', 'primary', 'fa-check') + btn('data-tab-acao="recusar"', 'Recusar', 'danger') : '') + (t.situacao === 'APROVADA' && P('publicar') ? btn('data-tab-acao="publicar"', 'Publicar', 'primary', 'fa-bullhorn') : '') + (t.situacao === 'PUBLICADA' && P('publicar') ? btn('data-tab-acao="encerrar"', 'Encerrar', 'danger') : '') + '</div></div></div>';
        return h;
    }
    $(document).on('click', '[data-tab-acao]', function () {
        var a = $(this).data('tab-acao'), t = S.d.tabela, url = eu(S.id, '/tabelas/' + t.id + '/acao');
        if (a === 'recalcular') return;
        if (a === 'submeter') confirmar('Enviar tabela à análise', 'O conteúdo fica bloqueado para edição e recebe um SHA-256.', 'Enviar').then(function (s) { if (s) agir(req('POST', url, {acao: a})); });
        else if (a === 'publicar') confirmar('Publicar tabela V' + t.versao, 'A tabela passa a valer a partir da vigência inicial e encerra a vigência da versão anterior. Depois de publicada não se edita.', 'Publicar').then(function (s) { if (s) agir(req('POST', url, {acao: a})); });
        else if (a === 'excluir') confirmar('Excluir rascunho?', 'Definitivo. Só rascunhos sem vínculos podem ser excluídos.', 'Excluir').then(function (s) { if (s) { S.tid = null; agir(req('POST', url, {acao: a})); } });
        else if (a === 'aprovar') formModal('Aprovar tabela V' + t.versao, [{n: 'justificativa', l: 'Observação (obrigatória se houver margem abaixo do mínimo)', c: 'full', t: 'textarea', rows: 3}], {}, function (d) { return req('POST', url, {acao: 'aprovar', justificativa: d.justificativa}); }, {ok: 'Aprovar', sm: true, aviso: 'Aprovação sujeita à sua alçada (VGV). Margem abaixo do mínimo exige a alçada de exceção.'});
        else pedirTexto(a === 'recusar' ? 'Recusar tabela' : 'Encerrar tabela', a === 'recusar' ? 'Motivo da recusa' : 'Justificativa do encerramento', 10).then(function (j) { if (j) agir(req('POST', url, {acao: a, justificativa: j})); });
    });

    /* ------------------------------------------------------------------ complementos */
    function tComplementos() {
        var d = S.d, ed = can('complementos');
        return sec('Vagas, depósitos e áreas comerciais', ed ? btn('data-compl="novo"', 'Cadastrar', 'primary sm', 'fa-plus') : '') + tabela(['Tipo', 'Código', 'Descrição', 'Local', 'Área', 'Preço', 'Unidade', 'Situação', ''], $.map(d.complementos, function (c) {
            var un = c.unidade_id ? sel1(d.espelho, c.unidade_id) : null, es = c.estrutura_id ? sel1(d.estrutura, c.estrutura_id) : null;
            return '<tr><td>' + esc(C.tiposComplemento[c.tipo]) + '</td><td><b>' + esc(c.codigo) + '</b></td><td>' + esc(c.descricao || '') + '</td><td>' + esc(es ? es.nome : '—') + '</td><td>' + dec(c.area) + ' m²</td><td class="tz-nw">' + brl(c.preco) + '</td><td>' + esc(un ? un.numero : '—') + '</td><td>' + badge(C.situacoesComplemento[c.situacao], c.situacao === 'DISPONIVEL' ? 'green' : '') + '</td><td class="tz-ib">' + (ed && c.situacao !== 'VENDIDO' ? btn('data-compl="ed:' + c.id + '"', 'Editar') : '') + (P('excluir') ? btn('data-compl="del:' + c.id + '"', '✕', 'sm danger') : '') + '</td></tr>';
        }), 'Nenhuma vaga ou depósito cadastrado.');
    }
    $(document).on('click', '[data-compl]', function () {
        var p = String($(this).data('compl')).split(':');
        if (p[0] === 'del') { confirmar('Excluir registro?', 'Só é permitido sem vínculo com unidade e sem venda. Fica na auditoria.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', eu(S.id, '/complementos/' + p[1]))); }); return; }
        var c = p[0] === 'ed' ? sel1(S.d.complementos, p[1]) : {tipo: 'VAGA', situacao: 'DISPONIVEL'};
        formModal(c.id ? 'Editar ' + c.codigo : 'Cadastrar vaga ou depósito', [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposComplemento), vazio: false}, {n: 'codigo', l: 'Código', c: 'code', max: 20}, {n: 'descricao', l: 'Descrição', c: 'desc', max: 150}, {n: 'estrutura_id', l: 'Local (estrutura)', c: 'half', t: 'select', o: $.map(S.d.estrutura, function (x) { return {id: x.id, nome: x.nome}; })},
            {n: 'area', l: 'Área (m²)', c: 'code', t: 'money'}, {n: 'preco', l: 'Preço (R$)', c: 'mid', t: 'money'}, {n: 'unidade_id', l: 'Unidade vinculada', c: 'mid', t: 'select', o: $.map(S.d.espelho, function (u) { return {id: u.id, nome: u.numero}; })}, {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: tiposO(C.situacoesComplemento), vazio: false}], c,
            function (d) { if (c.id) { d.id = c.id; d.versao = c.versao; } return req('POST', eu(S.id, '/complementos'), d); });
    });

    /* ------------------------------------------------------------------ historico */
    function tHistorico() {
        var d = S.d;
        return '<div class="tz-time">' + (d.historico.length ? $.map(d.historico, function (x, i) {
            var det = ''; try { var n = x.dados_novos ? JSON.parse(x.dados_novos) : null; if (n && typeof n === 'object') det = Object.keys(n).slice(0, 6).map(function (k) { var v = n[k]; return k + ': ' + (typeof v === 'object' ? JSON.stringify(v) : v); }).join(' · '); } catch (e) {}
            return '<div class="tz-ti"><div class="tz-tl"><span class="tz-dot"></span>' + (i < d.historico.length - 1 ? '<span class="tz-stem"></span>' : '') + '</div><div class="tz-tc"><b>' + esc(x.acao) + '</b><p>' + esc(x.usuario || '') + ' · ' + fmtDH(x.created_at) + (x.origem ? ' · ' + esc(x.origem) : '') + (x.ip ? ' · ' + esc(x.ip) : '') + '</p>' + (x.justificativa ? '<p><b>Justificativa:</b> ' + esc(x.justificativa) + '</p>' : '') + (det ? '<p>' + esc(det.substring(0, 300)) + '</p>' : '') + '</div></div>';
        }).join('') : '<div class="tz-sub">Sem registros.</div>') + '</div>';
    }


    /* ------------------------------------------------------------------ ETAPA 2: CRM */
    var COR_ET = {NOVO: 'orange', QUALIFICACAO: 'blue', ATENDIMENTO: 'blue', VISITA: 'blue', SIMULACAO: 'purple', PROPOSTA: 'purple', RESERVA: 'orange', CONTRATO: 'blue', GANHO: 'green', PERDIDO: 'red'};
    var COR_TEMP = {FRIA: 'blue', MORNA: 'orange', QUENTE: 'red'};
    function leadDe(id) { return sel1(S.d.crm.leads, id) || {nome: '#' + id}; }
    function unNum(id) { var u = id ? sel1(S.d.espelho, id) : null; return u ? u.numero : '—'; }
    function tCrm() {
        var sub = S.sub.crm || 'funil';
        return '<div class="tz-chips">' + $.map([['funil', 'Funil de oportunidades'], ['leads', 'Leads e pessoas'], ['conversao', 'Conversão']], function (s) { return '<button type="button" class="tz-chip' + (sub === s[0] ? ' active' : '') + '" data-sub="crm:' + s[0] + '">' + s[1] + '</button>'; }).join('') + '</div>' + ({funil: cFunil, leads: cLeads, conversao: cConversao}[sub] || cFunil)();
    }
    function cFunil() {
        var d = S.d, ed = can('crm');
        var h = sec('Funil', ed ? btn('data-lead="novo"', 'Lead', 'primary sm', 'fa-plus') : '') + (ed ? '<p class="tz-sub" style="margin:0 0 8px">Arraste os cartões entre Novo contato e Simulação. Proposta, reserva, contrato e ganho avançam pelo fluxo próprio. Soltar em Perdido pede o motivo.</p>' : '');
        h += '<div class="tz-kbw"><div class="tz-kb n10">' + $.map(Object.keys(C.funil), function (et) {
            var col = $.grep(d.crm.oportunidades, function (o) { return o.etapa === et; });
            return '<div class="tz-kcol" data-kind="op" data-sit="' + et + '"><div class="tz-kh">' + badge(C.funil[et], COR_ET[et]) + '<span class="tz-sub">' + col.length + '</span></div><div class="tz-kbody">' + (col.length ? lista(col, function (o) {
                var l = leadDe(o.lead_id);
                return '<div class="tz-kcard" data-kind="op" data-id="' + o.id + '" draggable="' + (ed && ['PROPOSTA', 'RESERVA', 'CONTRATO', 'GANHO'].indexOf(et) < 0 ? 'true' : 'false') + '"><b>' + esc(l.nome) + '</b><div class="tz-sub">' + esc(o.unidade_id ? 'Unidade ' + unNum(o.unidade_id) : 'Sem unidade') + '</div><div class="prj-meta"><span>' + badge(C.temperaturas[o.temperatura], COR_TEMP[o.temperatura]) + '</span><span>' + esc(o.corretor || '') + '</span></div>' + (o.tarefas_abertas ? '<div class="tz-sub" style="color:#b7354a">' + o.tarefas_abertas + ' tarefa(s) aberta(s)</div>' : '') + (o.motivo_perda ? '<div class="tz-sub">' + esc(C.motivosPerda[o.motivo_perda] || '') + '</div>' : '') + '</div>';
            }) : '<div class="tz-sub" style="text-align:center;padding:8px">—</div>') + '</div></div>';
        }).join('') + '</div></div>';
        return h;
    }
    $(document).on('click', '.tz-kcard[data-kind=op]', function () { abrirOp($(this).data('id')); });
    var dragOp = null;
    $(document).on('dragstart', '.tz-kcard[data-kind=op][draggable=true]', function (e) { dragOp = $(this).data('id'); $(this).addClass('arrasto'); if (e.originalEvent.dataTransfer) { e.originalEvent.dataTransfer.effectAllowed = 'move'; e.originalEvent.dataTransfer.setData('text/plain', String(dragOp)); } });
    $(document).on('dragend', '.tz-kcard[data-kind=op]', function () { dragOp = null; $(this).removeClass('arrasto'); $('.tz-kcol').removeClass('sobre'); });
    $(document).on('dragover', '.tz-kcol[data-kind=op]', function (e) { if (!dragOp) return; e.preventDefault(); $(this).addClass('sobre'); });
    $(document).on('dragleave', '.tz-kcol[data-kind=op]', function (e) { if (!$.contains(this, e.relatedTarget)) $(this).removeClass('sobre'); });
    $(document).on('drop', '.tz-kcol[data-kind=op]', function (e) {
        e.preventDefault(); var id = dragOp, et = $(this).data('sit'); dragOp = null; $('.tz-kcol').removeClass('sobre');
        var o = id ? sel1(S.d.crm.oportunidades, id) : null; if (!o || o.etapa === et) return;
        var url = eu(S.id, '/oportunidades/' + o.id + '/etapa');
        if (et === 'PERDIDO') { formModal('Oportunidade perdida', [{n: 'motivo_perda', l: 'Motivo da perda', c: 'half', t: 'select', o: tiposO(C.motivosPerda), vazio: false}, {n: 'concorrente', l: 'Concorrente (se informado)', c: 'half', max: 100}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}], {}, function (d) { return req('POST', url, $.extend({etapa: et, versao: o.versao}, d)); }, {sm: true, ok: 'Registrar perda'}); return; }
        if (o.etapa === 'PERDIDO') { pedirTexto('Reabrir oportunidade', 'Justificativa da reabertura', 10).then(function (j) { if (j) agir(req('POST', url, {etapa: et, versao: o.versao, observacao: j}), true); }); return; }
        agir(req('POST', url, {etapa: et, versao: o.versao}), true);
    });
    function abrirOp(oid) {
        var o = sel1(S.d.crm.oportunidades, oid); if (!o) return; var l = leadDe(o.lead_id), ed = can('crm');
        var corpo = '<table class="tz-tbl"><tbody><tr><td>Contato</td><td>' + esc(l.nome) + ' <span class="tz-sub">' + esc(l.tipo_pessoa) + '</span></td><td>Telefone · e-mail</td><td>' + esc(fmtTel(l.telefone)) + ' · ' + esc(l.email || '—') + '</td></tr><tr><td>Etapa</td><td>' + badge(C.funil[o.etapa], COR_ET[o.etapa]) + ' ' + badge(C.temperaturas[o.temperatura], COR_TEMP[o.temperatura]) + '</td><td>Unidade de interesse · corretor</td><td>' + esc(unNum(o.unidade_id)) + ' · ' + esc(o.corretor || '—') + '</td></tr>' +
            (o.motivo_perda ? '<tr><td>Perda</td><td colspan="3">' + esc(C.motivosPerda[o.motivo_perda]) + ' em ' + fmtData(o.perda_data) + (o.concorrente ? ' — concorrente: ' + esc(o.concorrente) : '') + (o.perda_obs ? ' — ' + esc(o.perda_obs) : '') + '</td></tr>' : '') + '</tbody></table>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Contatos, visitas e tarefas</h3>' + tabela(['Quando', 'Tipo', 'Descrição', 'Quem', ''], $.map(o.contatos, function (c) { return '<tr><td class="tz-nw">' + fmtDH(c.data_hora) + '</td><td>' + badge(C.tiposContato[c.tipo], c.tipo === 'TAREFA' && c.concluida == 0 ? 'red' : '') + '</td><td>' + esc(c.descricao) + '</td><td>' + esc(c.usuario || '') + '</td><td>' + (c.tipo === 'TAREFA' && c.concluida == 0 && ed ? btn('data-tconc="' + c.id + '"', 'Concluir', 'sm') : '') + '</td></tr>'; }), 'Sem registros.');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}];
        if (ed) bt.push({t: 'Registrar contato', fn: function (m) { m.close(); formContato(o); }}, {t: 'Editar', fn: function (m) { m.close(); formOp(o); }});
        if (can('propor') && ['GANHO', 'PERDIDO'].indexOf(o.etapa) < 0) bt.push({t: 'Simular proposta', cls: 'primary', fn: function (m) { m.close(); S.tab = 'propostas'; render(); abrirSimulacao({oportunidade_id: o.id, unidade_id: o.unidade_id, lead_id: o.lead_id}); }});
        modal('Oportunidade — ' + l.nome, corpo, {botoes: bt});
    }
    function fmtTel(t) { t = String(t || ''); return t.length >= 10 ? '(' + t.substr(0, 2) + ') ' + t.substr(2, t.length - 6) + '-' + t.substr(-4) : (t || '—'); }
    $(document).on('click', '[data-tconc]', function () { var id = $(this).data('tconc'); $('.tz-modal-bg').last().remove(); pilha.pop(); agir(req('POST', eu(S.id, '/contatos/' + id + '/concluir'))); });
    function formContato(o) {
        var agora = new Date(); var iso = agora.getFullYear() + '-' + ('0' + (agora.getMonth() + 1)).slice(-2) + '-' + ('0' + agora.getDate()).slice(-2) + 'T' + ('0' + agora.getHours()).slice(-2) + ':' + ('0' + agora.getMinutes()).slice(-2);
        formModal('Registrar contato', [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposContato), vazio: false}, {n: 'data_hora', l: 'Quando', c: 'mid', t: 'datetime'}, {n: 'descricao', l: 'Descrição', c: 'full', t: 'textarea', rows: 3}, {n: 'concluida', l: 'Tarefa', c: 'mid', t: 'check', txt: 'Já concluída'}], {tipo: 'CONTATO', data_hora: iso}, function (d) { return req('POST', eu(S.id, '/oportunidades/' + o.id + '/contatos'), d); }, {sm: true});
    }
    function formOp(o) {
        formModal('Editar oportunidade', [{n: 'temperatura', l: 'Temperatura', c: 'mid', t: 'select', o: tiposO(C.temperaturas), vazio: false}, {n: 'corretor', l: 'Corretor', c: 'half', max: 100}, {n: 'unidade_id', l: 'Unidade de interesse', c: 'half', t: 'select', o: $.map(S.d.espelho, function (u) { return {id: u.id, nome: u.numero + ' — ' + u.tipologia}; })}], o, function (d) { return req('POST', eu(S.id, '/oportunidades/' + o.id), $.extend(d, {versao: o.versao})); }, {sm: true});
    }
    function cLeads() {
        var d = S.d, ed = can('crm');
        return sec('Leads e pessoas', ed ? btn('data-lead="novo"', 'Lead', 'primary sm', 'fa-plus') : '') + tabela(['Nome', 'Documento', 'Contato', 'Origem / canal', 'Corretor', 'Interesse', 'Oportunidade', ''], $.map(d.crm.leads, function (l) {
            var ops = $.grep(d.crm.oportunidades, function (o) { return o.lead_id == l.id; }), aberta = $.grep(ops, function (o) { return ['GANHO', 'PERDIDO'].indexOf(o.etapa) < 0; })[0];
            return '<tr><td><b>' + esc(l.nome) + '</b> <span class="tz-sub">' + esc(l.tipo_pessoa) + '</span></td><td>' + esc(fmtDoc(l.cpf_cnpj)) + '</td><td>' + esc(fmtTel(l.telefone)) + '<div class="tz-sub">' + esc(l.email || '') + '</div></td><td>' + esc((C.origensLead[l.origem] || '—') + ' / ' + (C.canais[l.canal] || '—')) + '</td><td>' + esc(l.corretor || '—') + '</td><td>' + esc(l.tipologia || '') + (l.faixa_max ? '<div class="tz-sub">até ' + brl(l.faixa_max) + '</div>' : '') + '</td><td>' + (aberta ? badge(C.funil[aberta.etapa], COR_ET[aberta.etapa]) : (ops.length ? badge('Encerrada') : '—')) + '</td><td class="tz-ib">' + (ed ? btn('data-lead="ed:' + l.id + '"', 'Editar') + (!aberta ? btn('data-lead="op:' + l.id + '"', 'Oportunidade', 'sm primary') : '') : '') + '</td></tr>';
        }), 'Nenhum lead cadastrado.');
    }
    function fmtDoc(v) { v = String(v || ''); return v.length === 11 ? v.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4') : (v.length === 14 ? v.replace(/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/, '$1.$2.$3/$4-$5') : (v || '—')); }
    $(document).on('click', '[data-lead]', function () {
        var p = String($(this).data('lead')).split(':');
        if (p[0] === 'op') { var l = leadDe(p[1]); formModal('Nova oportunidade — ' + l.nome, [{n: 'unidade_id', l: 'Unidade de interesse', c: 'half', t: 'select', o: $.map(S.d.espelho, function (u) { return {id: u.id, nome: u.numero + ' — ' + u.tipologia}; })}, {n: 'temperatura', l: 'Temperatura', c: 'mid', t: 'select', o: tiposO(C.temperaturas), vazio: false}, {n: 'corretor', l: 'Corretor', c: 'half', max: 100}], {corretor: l.corretor, temperatura: 'MORNA'}, function (d) { return req('POST', eu(S.id, '/leads/' + l.id + '/oportunidade'), d); }, {sm: true}); return; }
        formLead(p[0] === 'ed' ? leadDe(p[1]) : {tipo_pessoa: 'PF', canal: 'DIRETO', origem: 'PLANTAO', consentimento: 0});
    });
    /* ---------- máscaras de CPF/CNPJ e telefone (o servidor guarda só os dígitos) */
    function digitos(v) { return String(v || '').replace(/\D/g, ''); }
    function cpfOk(d) { if (d.length !== 11 || /^(\d)\1+$/.test(d)) return false; for (var t = 9; t < 11; t++) { var s = 0; for (var i = 0; i < t; i++) s += +d[i] * (t + 1 - i); if (((s * 10) % 11) % 10 !== +d[t]) return false; } return true; }
    function cnpjOk(d) { if (d.length !== 14 || /^(\d)\1+$/.test(d)) return false; var calc = function (n) { var s = 0, p = n - 7; for (var i = 0; i < n; i++) { s += +d[i] * p--; if (p < 2) p = 9; } var r = s % 11; return r < 2 ? 0 : 11 - r; }; return calc(12) === +d[12] && calc(13) === +d[13]; }
    function mascaraDoc(v, tipo) {
        var d = digitos(v).slice(0, tipo === 'PJ' ? 14 : (tipo === 'PF' ? 11 : 14));
        if (tipo === 'PJ' || (!tipo && d.length > 11)) return d.replace(/^(\d{2})(\d)/, '$1.$2').replace(/^(\d{2})\.(\d{3})(\d)/, '$1.$2.$3').replace(/\.(\d{3})(\d)/, '.$1/$2').replace(/(\d{4})(\d)/, '$1-$2');
        return d.replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d{1,2})$/, '$1-$2');
    }
    function mascaraTel(v) { var d = digitos(v).slice(0, 11); if (d.length <= 2) return d.length ? '(' + d : ''; if (d.length <= 6) return '(' + d.slice(0, 2) + ') ' + d.slice(2); return '(' + d.slice(0, 2) + ') ' + d.slice(2, d.length - 4) + '-' + d.slice(-4); }
    function pintaDoc($i) {
        var tipo = $i.closest('.tz-modal').find('[name=tipo_pessoa]').val(), d = digitos($i.val()), $f = $i.closest('.tz-f'), cpf = tipo === 'PF' || (!tipo && d.length <= 11);
        $i.attr('placeholder', cpf ? '000.000.000-00' : '00.000.000/0000-00').attr('maxlength', cpf ? 14 : 18);
        var completo = d.length === (cpf ? 11 : 14), ok = completo && (cpf ? cpfOk(d) : cnpjOk(d));
        $i.toggleClass('cm-inv', !!d && completo && !ok).toggleClass('cm-ok', ok);
        $f.find('.cm-doc-msg').remove(); if (d && completo && !ok) $f.append('<small class="cm-doc-msg">' + (cpf ? 'CPF' : 'CNPJ') + ' inválido: confira os dígitos.</small>');
    }
    $(document).on('input', '.tz-modal.cm [name=cpf_cnpj]', function () { var $i = $(this); $i.val(mascaraDoc($i.val(), $i.closest('.tz-modal').find('[name=tipo_pessoa]').val())); pintaDoc($i); });
    $(document).on('change', '.tz-modal.cm [name=tipo_pessoa]', function () { $(this).closest('.tz-modal').find('[name=cpf_cnpj]').trigger('input'); });
    $(document).on('input', '.tz-modal.cm [name=telefone]', function () { $(this).val(mascaraTel($(this).val())).attr('placeholder', '(47) 00000-0000'); });
    function formLead(l) {
        var novo = !l.id;
        var campos = [{n: 'tipo_pessoa', l: 'Pessoa', c: 'code', t: 'select', o: [{id: 'PF', nome: 'Física'}, {id: 'PJ', nome: 'Jurídica'}], vazio: false}, {n: 'nome', l: 'Nome / razão social', c: 'desc', max: 150}, {n: 'cpf_cnpj', l: 'CPF / CNPJ', c: 'mid', max: 18}, {n: 'telefone', l: 'Telefone', c: 'mid', max: 20, ph: '(47) 00000-0000'}, {n: 'email', l: 'E-mail', c: 'half', max: 150},
            {n: 'origem', l: 'Origem', c: 'mid', t: 'select', o: tiposO(C.origensLead)}, {n: 'canal', l: 'Canal', c: 'mid', t: 'select', o: tiposO(C.canais)}, {n: 'campanha', l: 'Campanha', c: 'mid', max: 80}, {n: 'corretor', l: 'Corretor', c: 'half', max: 100}, {n: 'imobiliaria', l: 'Imobiliária', c: 'half', max: 100},
            {n: 'tipologia', l: 'Tipologia de interesse', c: 'half', max: 60}, {n: 'faixa_min', l: 'Investimento de (R$)', c: 'mid', t: 'money'}, {n: 'faixa_max', l: 'até (R$)', c: 'mid', t: 'money'}, {n: 'prazo_decisao', l: 'Prazo de decisão', c: 'mid', max: 40, ph: 'Até 30 dias'},
            {n: 'consentimento', l: 'Consentimento (LGPD)', c: 'full', t: 'check', txt: 'O titular autorizou o registro e o contato com os dados informados'}, {n: 'observacoes', l: 'Observações', c: 'full', t: 'textarea', rows: 3}].concat(novo ? [{n: 'criar_oportunidade', l: 'Oportunidade', c: 'mid', t: 'check', txt: 'Criar oportunidade para este empreendimento'}] : []);
        var m = formModal(novo ? 'Novo lead' : 'Editar lead', campos, $.extend({criar_oportunidade: 1}, l), function (d) {
            if (!novo) d.id = l.id; var dfd = $.Deferred();
            req('POST', eu(S.id, '/leads'), d).then(function (r) { dfd.resolve(r); }, function (xhr) {
                var e = errosDe(xhr);
                if (xhr.status === 409 && e[0].indexOf('duplicidades') >= 0) { Swal.fire({customClass: CMSW, title: 'Possíveis duplicidades', html: '<div style="text-align:left">' + $.map(e.slice(1), function (x) { return esc(x); }).join('<br>') + '</div>', icon: 'warning', type: 'warning', showCancelButton: true, confirmButtonText: 'Cadastrar mesmo assim', cancelButtonText: 'Voltar'}).then(function (r) { if (r && (r.value || r.isConfirmed)) { req('POST', eu(S.id, '/leads'), $.extend(d, {confirmar_duplicidade: 1})).then(function (r2) { dfd.resolve(r2); }, function (x2) { dfd.reject(x2); }); } else { dfd.reject({status: 0, responseJSON: {erros: ['Cadastro cancelado.']}}); } }); }
                else dfd.reject(xhr);
            });
            return dfd.promise();
        }, {aviso: 'Antes de salvar o sistema confere CPF/CNPJ (bloqueia), telefone e e-mail (avisa) para evitar leads duplicados.'});
        if (m && m.$el) { m.$el.find('[name=cpf_cnpj],[name=telefone]').attr('inputmode', 'numeric').trigger('input'); }
        var t; m.$el.on('blur', '[name=cpf_cnpj],[name=telefone],[name=email]', function () {
            clearTimeout(t); t = setTimeout(function () {
                var q = coletar(m.$el); req('GET', eu(S.id, '/leads/duplicidade'), {cpf_cnpj: q.cpf_cnpj, telefone: q.telefone, email: q.email, ignorar: l.id || ''}).then(function (r) {
                    m.$el.find('.com-dup').remove(); if (!r.itens.length) return;
                    m.$el.find('.tz-mb').prepend('<div class="tz-alert com-dup"><b>Possíveis correspondências:</b><br>' + $.map(r.itens, function (x) { return esc('#' + x.id + ' ' + x.nome + ' — mesmo ' + x.por.join(', ')) + (x.forte ? ' <b>(CPF/CNPJ: não pode duplicar)</b>' : ''); }).join('<br>') + '</div>');
                });
            }, 200);
        });
    }
    function cConversao() {
        var cv = S.d.conversao;
        var lin = function (obj, nomes) { return $.map(Object.keys(obj), function (k) { var x = obj[k]; return '<tr><td>' + esc(nomes ? (nomes[k] || k) : k) + '</td><td>' + x.total + '</td><td>' + x.ganhas + '</td><td>' + x.perdidas + '</td><td>' + (x.total ? dec(x.ganhas / x.total * 100, 1) : '0,0') + '%</td></tr>'; }); };
        return '<div class="tz-two"><div>' + sec('Por canal', '') + tabela(['Canal', 'Oportunidades', 'Ganhas', 'Perdidas', 'Conversão'], lin(cv.canal, C.canais), 'Sem dados.') + sec('Por corretor', '') + tabela(['Corretor', 'Oportunidades', 'Ganhas', 'Perdidas', 'Conversão'], lin(cv.corretor), 'Sem dados.') + '</div><div>' + sec('Por etapa', '') + tabela(['Etapa', 'Oportunidades'], $.map(Object.keys(C.funil), function (e) { return '<tr><td>' + badge(C.funil[e], COR_ET[e]) + '</td><td>' + (cv.etapa[e] || 0) + '</td></tr>'; }), 'Sem dados.') + '</div></div>';
    }

    /* ------------------------------------------------------------------ ETAPA 2: propostas */
    var COR_PROP = {RASCUNHO: '', CALCULADA: 'blue', ENVIADA: 'blue', EM_APROVACAO: 'orange', APROVADA: 'green', RECUSADA: 'red', EXPIRADA: '', CONVERTIDA: 'purple', CANCELADA: ''};
    function tPropostas() {
        var d = S.d, ed = can('propor');
        return sec('Simulações e propostas', ed ? btn('data-sim="novo"', 'Nova simulação', 'primary sm', 'fa-calculator') : '') + tabela(['Proposta', 'Unidade', 'Comprador', 'Tabela', 'Preço proposto', 'Desconto', 'Margem', 'Validade', 'Situação', ''], $.map(d.propostas, function (p) {
            var pend = $.grep(p.aprovacoes, function (a) { return a.situacao === 'PENDENTE'; }).length;
            return '<tr><td><b>' + esc(p.numero) + '</b></td><td>' + esc(p.unidade_numero) + '</td><td>' + esc($.map(p.participantes, function (x) { return x.nome; }).join(', ')) + '</td><td>V' + (p.tabela_versao || '?') + '</td><td class="tz-nw"><b>' + brl(p.preco_proposto) + '</b><div class="tz-sub">tabela ' + brl(p.preco_tabela) + '</div></td><td>' + (Number(p.desconto_pct) ? pct(p.desconto_pct) : '—') + '</td><td>' + (p.margem_depois === null ? '—' : pct(p.margem_depois)) + '</td><td class="tz-nw"' + (p.validade < d.hoje && ['ENVIADA', 'EM_APROVACAO', 'APROVADA', 'CALCULADA'].indexOf(p.situacao) >= 0 ? ' style="color:#b7354a;font-weight:700"' : '') + '>' + fmtData(p.validade) + '</td><td>' + badge(C.situacoesProposta[p.situacao], COR_PROP[p.situacao]) + (pend ? '<div class="tz-sub">' + pend + ' alçada(s) pendente(s)</div>' : '') + '</td><td class="tz-nw tz-r"><div class="com-acoes">' + (p.situacao === 'ENVIADA' && P('aprovar_proposta') ? btn('data-pacao="aprovar:' + p.id + '" title="Aprovar proposta" aria-label="Aprovar proposta"', '', 'sm success', 'fa-check') + btn('data-pacao="recusar:' + p.id + '" title="Recusar proposta" aria-label="Recusar proposta"', '', 'sm danger', 'fa-ban') : '') + (ed && ['ENVIADA', 'EM_APROVACAO', 'APROVADA', 'RASCUNHO', 'CALCULADA'].indexOf(p.situacao) >= 0 ? btn('data-pacao="cancelar:' + p.id + '" title="Cancelar proposta" aria-label="Cancelar proposta"', '', 'sm danger ghost', 'fa-times') : '') + btn('data-pdfprop="' + p.id + '" title="Imprimir a proposta (PDF)" aria-label="Imprimir a proposta"', '', 'sm', 'fa-print') + btn('data-prop="' + p.id + '" title="Abrir proposta" aria-label="Abrir proposta"', '', 'sm', 'fa-eye') + '</div></td></tr>';
        }), 'Nenhuma proposta. Faça uma simulação a partir de uma unidade disponível.');
    }
    function hojeMais(dias) { var x = new Date(); x.setDate(x.getDate() + dias); return x.getFullYear() + '-' + ('0' + (x.getMonth() + 1)).slice(-2) + '-' + ('0' + x.getDate()).slice(-2); }
    $(document).on('click', '[data-sim]', function () { abrirSimulacao({}); });
    function abrirSimulacao(ini, existente) {
        var d = S.d, ct = d.config_tabela || {}, cond = ct.condicoes || {}, ind = ct.indices || {};
        var disp = $.grep(d.espelho, function (u) { return ['DISPONIVEL', 'EM_PROPOSTA'].indexOf(u.situacao) >= 0; });
        var leads = $.map(d.crm.leads, function (l) { return {id: l.id, nome: l.nome + (l.cpf_cnpj ? ' — ' + fmtDoc(l.cpf_cnpj) : '')}; });
        var v = existente ? $.extend({}, existente, {participante1: (existente.participantes[0] || {}).lead_id, participante2: (existente.participantes[1] || {}).lead_id, papel2: (existente.participantes[1] || {}).papel || 'CONJUGE'}) : $.extend({entrada_pct: cond.entrada_pct, mensais_qtd: cond.mensais, reforcos_qtd: 0, reforcos_pct: 0, reforco_periodo: 6, chaves_pct: cond.chaves_pct, carencia_meses: 0, indice_ate: ind.ate_chaves || 'CUB-SC', indice_apos: ind.apos_chaves || 'IPCA', juros_apos_pct: ind.juros_apos_pct, comissao_pct: ct.comissao_pct, data_chaves: d.conclusao_prevista || '', validade: hojeMais(3), primeiro_vencimento: hojeMais(30), participante1: ini.lead_id}, ini);
        var campos = [{n: 'unidade_id', l: 'Unidade (disponível em tempo real)', c: 'half', t: 'select', o: $.map(disp, function (u) { return {id: u.id, nome: u.numero + ' — ' + (u.tipologia || '') + ' — ' + (u.preco ? brl(u.preco) : 'sem preço')}; }), vazio: false}, {n: 'validade', l: 'Validade', c: 'mid', t: 'date'}, {n: 'primeiro_vencimento', l: '1º vencimento', c: 'mid', t: 'date'},
            {n: 'participante1', l: 'Comprador', c: 'half', t: 'select', o: leads, vazio: false}, {n: 'participante2', l: 'Segundo participante', c: 'half', t: 'select', o: leads}, {n: 'papel2', l: 'Papel', c: 'mid', t: 'select', o: tiposO(C.papeis), vazio: false},
            {sep: 'Preço e entrada'}, {n: 'preco_proposto', l: 'Preço proposto (R$)', c: 'mid', t: 'money', ph: 'tabela'}, {n: 'entrada_pct', l: 'Entrada (%)', c: 'code', t: 'money'}, {n: 'sinal_valor', l: 'Sinal (R$)', c: 'mid', t: 'money'}, {n: 'comissao_pct', l: 'Comissão (%)', c: 'mid', t: 'money'},
            {sep: 'Parcelamento'}, {n: 'mensais_qtd', l: 'Mensais', c: 'code', t: 'num'}, {n: 'carencia_meses', l: 'Carência (meses)', c: 'code', t: 'num'}, {n: 'reforcos_qtd', l: 'Reforços', c: 'code', t: 'num'}, {n: 'reforcos_pct', l: 'Reforços (% do preço)', c: 'code', t: 'money'}, {n: 'reforco_periodo', l: 'Período (meses)', c: 'code', t: 'num'},
            {n: 'chaves_pct', l: 'Chaves (%)', c: 'code', t: 'money'}, {n: 'data_chaves', l: 'Data prevista das chaves', c: 'mid', t: 'date'}, {n: 'financiamento_valor', l: 'Financiamento (R$)', c: 'mid', t: 'money'}, {n: 'permuta_valor', l: 'Permuta (R$)', c: 'mid', t: 'money'},
            {sep: 'Índices'}, {n: 'indice_ate', l: 'Índice até as chaves', c: 'mid', t: 'select', o: C.indices, vazio: false}, {n: 'indice_apos', l: 'Índice após as chaves', c: 'mid', t: 'select', o: C.indices, vazio: false}, {n: 'juros_apos_pct', l: 'Juros após (% a.m.)', c: 'code', t: 'money'}, {n: 'observacoes', l: 'Observações e condições especiais', c: 'full', t: 'textarea', rows: 2}];
        var ultimo = null;
        var m = modal(existente ? 'Alterar proposta ' + existente.numero : 'Nova simulação e proposta', '<div class="tz-fg">' + $.map(campos, function (f) { return campo(f, v); }).join('') + '</div><div id="comSim" style="margin-top:14px"></div>', {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: 'Calcular', fn: function (mm) { calcular(); }}, {t: 'Salvar proposta', cls: 'primary', fn: function (mm, $b) { salvar(mm, $b); }}]});
        function dados() {
            var q = coletar(m.$el); q.participantes = []; if (q.participante1) q.participantes.push({lead_id: q.participante1, papel: 'COMPRADOR'}); if (q.participante2 && q.participante2 !== q.participante1) q.participantes.push({lead_id: q.participante2, papel: q.papel2});
            delete q.participante1; delete q.participante2; delete q.papel2; if (ini.oportunidade_id) q.oportunidade_id = ini.oportunidade_id; else if (existente && existente.oportunidade_id) q.oportunidade_id = existente.oportunidade_id; if (existente) { q.id = existente.id; q.versao = existente.versao; } return q;
        }
        function calcular() {
            req('POST', eu(S.id, '/simular'), dados()).then(function (r) { ultimo = r.simulacao; $('#comSim').html(resultadoSim(ultimo)); }, erro);
        }
        // Salvar sempre calcula primeiro com o que está na tela: só grava se o cálculo fechar. O botão fica travado enquanto trabalha (evita gravar duas vezes).
        function salvar(mm, $b) {
            if (S.ocupado || mm.salvando) return;
            mm.salvando = true; if ($b) $b.prop('disabled', true);
            var liberar = function () { mm.salvando = false; if ($b) $b.prop('disabled', false); };
            req('POST', eu(S.id, '/simular'), dados()).then(function (r) {
                ultimo = r.simulacao; $('#comSim').html(resultadoSim(ultimo));
                if (!ultimo.ok) { liberar(); var el = document.getElementById('comSim'); if (el && el.scrollIntoView) el.scrollIntoView({block: 'nearest'}); return; }
                var q = req('POST', eu(S.id, '/propostas'), dados());
                q.fail(liberar);
                submeter(mm, q, function (r2) { S.tab = 'propostas'; return carregar(S.id); });
            }, function (xhr) { liberar(); erro(xhr); });
        }
        m.$el.on('change', '[name=unidade_id]', function () { /* recalcula ao trocar de unidade */ if (ultimo) calcular(); });
    }
    function resultadoSim(r) {
        if (!r.ok) return '<div class="tz-alert"><b>Não foi possível calcular:</b><br>' + $.map(r.bloqueios, function (b) { return esc(b); }).join('<br>') + '</div>';
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Tabela V' + r.tabela_versao + '</span><b>' + brl(r.preco_tabela) + '</b></div><div><span>Preço proposto</span><b>' + brl(r.preco_proposto) + '</b></div><div><span>Desconto</span><b style="color:' + (r.desconto_valor > 0 ? '#e99a1b' : 'inherit') + '">' + brl(r.desconto_valor) + ' (' + pct(r.desconto_pct) + ')</b></div><div><span>Margem antes → depois</span><b>' + (r.margem_antes === null ? '—' : pct(r.margem_antes)) + ' → ' + (r.margem_depois === null ? '—' : pct(r.margem_depois)) + '</b></div>' +
            '<div><span>Saldo financeiro</span><b>' + brl(r.saldo_financeiro) + '</b></div><div><span>Permuta</span><b>' + brl(r.permuta_valor) + '</b></div><div><span>Comissão</span><b>' + brl(r.comissao_valor) + '</b></div><div><span>Impacto no VGV</span><b>' + brl(r.impacto_vgv) + '</b></div></div>';
        h += '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Aprovações necessárias</h3>' + (r.necessidades.length ? tabela(['Alçada', 'Limite', 'Proposto', 'Excesso', 'Quem pode aprovar'], $.map(r.necessidades, function (n) { return '<tr><td>' + esc(C.tiposAlcada[n.tipo]) + '</td><td>' + dec(n.referencia, 2) + '</td><td>' + dec(n.proposto, 2) + '</td><td>' + dec(n.excesso, 2) + '</td><td>' + (n.aprovadores.length ? esc($.map(n.aprovadores, function (a) { return a.nome; }).join(', ')) + ' (e administradores)' : badge('Ninguém com alçada', 'red')) + '</td></tr>'; })) : '<div class="tz-sub">Nenhuma: dentro de todos os limites.</div>');
        if (r.alertas.length) h += '<div class="tz-alert" style="margin-top:8px">' + esc(r.alertas.join(' ')) + '</div>';
        h += '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Fluxo de pagamento (soma = ' + brl(r.preco_proposto) + ')</h3>' + parcelasTab(r.parcelas);
        return h;
    }
    function parcelasTab(ps) {
        // agrupa por tipo + índice: as mensais depois das chaves usam o índice "após as chaves" e aparecem em linha própria
        var grupos = {}, ord = []; $.each(ps, function (i, p) { var k = p.tipo + '|' + (p.indice || ''); if (!grupos[k]) { grupos[k] = {tipo: p.tipo, n: 0, total: 0, uni: p.valor, ini: p.vencimento, fim: p.vencimento, ind: p.indice}; ord.push(k); } var g = grupos[k]; g.n++; g.total += Number(p.valor); g.fim = p.vencimento; });
        var soma = 0; $.each(ord, function (i, k) { soma += grupos[k].total; });
        var linhas = $.map(ord, function (k) {
            var g = grupos[k], mesmos = $.grep(ord, function (o) { return grupos[o].tipo === g.tipo; }), nome = C.tiposParcela[g.tipo] + (mesmos.length > 1 ? (mesmos[0] === k ? ' (até as chaves)' : ' (após as chaves)') : '');
            return '<tr><td>' + esc(nome) + '</td><td>' + g.n + '</td><td class="tz-nw">' + brl(g.uni) + '</td><td class="tz-nw"><b>' + brl(g.total) + '</b></td><td class="tz-nw">' + (soma > 0 ? pct(g.total / soma * 100) : '—') + '</td><td class="tz-nw">' + (g.ini ? fmtData(g.ini) + (g.n > 1 ? ' → ' + fmtData(g.fim) : '') : '—') + '</td><td>' + esc(g.ind || '—') + '</td></tr>'; });
        linhas.push('<tr><td colspan="3"><b>Total do fluxo</b></td><td class="tz-nw"><b>' + brl(soma) + '</b></td><td class="tz-nw"><b>100,00%</b></td><td colspan="2"></td></tr>');
        return tabela(['Parcela', 'Quantidade', 'Valor unitário (1ª)', 'Total', '% do total', 'Vencimentos', 'Correção'], linhas);
    }
    $(document).on('click', '[data-prop]', function () { abrirProposta($(this).data('prop')); });
    $(document).on('click', '[data-pdfprop]', function () { window.open(eu(S.id, '/propostas/' + $(this).data('pdfprop') + '/documento'), '_blank', 'noopener'); });
    /** Aprovar, recusar ou cancelar direto pela lista (mesmas regras e mensagens da janela da proposta). */
    $(document).on('click', '[data-pacao]', function (e) {
        e.stopPropagation(); var x = String($(this).data('pacao')).split(':'), a = x[0], p = sel1(S.d.propostas, x[1]); if (!p || S.ocupado) return;
        var url = eu(S.id, '/propostas/' + p.id + '/acao');
        if (a === 'aprovar') confirmar('Aprovar proposta ' + p.numero, 'Ao aprovar, a unidade já fica reservada (72 horas) e a proposta segue para a análise cadastral e o contrato.', 'Aprovar').then(function (s) { if (s) agir(req('POST', url, {acao: 'aprovar'}), false, function (r) { if (r && r.reserva_id) { abrirReserva(r.reserva_id); } }); });
        else if (a === 'recusar') pedirTexto('Recusar proposta ' + p.numero, 'Motivo da recusa', 10).then(function (j) { if (j) agir(req('POST', url, {acao: 'recusar', motivo: j})); });
        else if (a === 'cancelar') pedirTexto('Cancelar proposta ' + p.numero, 'Motivo do cancelamento', 10).then(function (j) { if (j) agir(req('POST', url, {acao: 'cancelar', motivo: j})); });
    });
    function abrirProposta(pid) {
        var p = sel1(S.d.propostas, pid); if (!p) return; var d = S.d, ed = can('propor');
        var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesProposta[p.situacao], COR_PROP[p.situacao]) + '</b></div><div><span>Preço proposto</span><b>' + brl(p.preco_proposto) + '</b></div><div><span>Desconto</span><b>' + brl(p.desconto_valor) + ' (' + pct(p.desconto_pct) + ')</b></div><div><span>Margem</span><b>' + (p.margem_antes === null ? '—' : pct(p.margem_antes)) + ' → ' + (p.margem_depois === null ? '—' : pct(p.margem_depois)) + '</b></div></div>' +
            '<table class="tz-tbl" style="margin-top:10px"><tbody><tr><td>Unidade</td><td>' + esc(p.unidade_numero) + '</td><td>Tabela</td><td>V' + (p.tabela_versao || '?') + ' (preço ' + brl(p.preco_tabela) + ')</td></tr><tr><td>Participantes</td><td>' + esc($.map(p.participantes, function (x) { return x.nome + ' (' + (C.papeis[x.papel] || x.papel).toLowerCase() + ')'; }).join(', ')) + '</td><td>Validade</td><td>' + fmtData(p.validade) + '</td></tr><tr><td>Índices</td><td>' + esc(p.indice_ate + ' até as chaves; ' + p.indice_apos + ' + ' + dec(p.juros_apos_pct) + '% a.m. após') + '</td><td>Comissão · permuta</td><td>' + pct(p.comissao_pct) + ' (' + brl(p.comissao_valor) + ') · ' + brl(p.permuta_valor) + '</td></tr></tbody></table>' +
            (p.motivo ? '<div class="tz-alert" style="margin-top:8px">Motivo: ' + esc(p.motivo) + '</div>' : '') + '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Fluxo</h3>' + parcelasTab(p.parcelas) +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Alçadas</h3>' + tabela(['Alçada', 'Limite', 'Proposto', 'Situação', 'Quem', 'Justificativa', ''], $.map(p.aprovacoes, function (a) {
                return '<tr><td>' + esc(C.tiposAlcada[a.tipo_operacao]) + '</td><td>' + dec(a.valor_referencia, 2) + '</td><td>' + dec(a.valor_proposto, 2) + '</td><td>' + badge(a.situacao, a.situacao === 'APROVADA' ? 'green' : (a.situacao === 'PENDENTE' ? 'orange' : 'red')) + '</td><td>' + esc(a.aprovador || '—') + '</td><td>' + esc(a.justificativa || '') + '</td><td class="tz-ib">' + (a.situacao === 'PENDENTE' && P('aprovar_proposta') ? btn('data-adec="aprovar:' + a.id + '"', 'Aprovar', 'sm primary') + btn('data-adec="recusar:' + a.id + '"', 'Recusar', 'sm danger') : '') + '</td></tr>'; }), 'Sem alçadas exigidas.');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}];
        if (ed && ['RASCUNHO', 'CALCULADA'].indexOf(p.situacao) >= 0) bt.push({t: 'Alterar', fn: function (m) { m.close(); abrirSimulacao({}, p); }}, {t: 'Enviar', cls: 'primary', fn: function (m) { m.close(); confirmar('Enviar proposta ' + p.numero, 'Confere novamente a tabela vigente, o preço, a unidade, os documentos e as alçadas. Sem alçadas, a proposta fica enviada, aguardando a aprovação de quem tem permissão.', 'Enviar').then(function (s) {
                if (!s) return;
                var w = window.open('', '_blank');   // abre já no clique (evita bloqueio de pop-up); recebe o PDF quando o envio der certo
                var rq = req('POST', eu(S.id, '/propostas/' + p.id + '/acao'), {acao: 'enviar'});
                rq.then(function () { if (w) { w.location.href = eu(S.id, '/propostas/' + p.id + '/documento'); } }, function () { if (w) { w.close(); } });
                agir(rq);
            }); }});
        if (p.situacao === 'ENVIADA' && P('aprovar_proposta')) bt.push(
            {t: 'Aprovar', cls: 'primary', fn: function (m) { m.close(); confirmar('Aprovar proposta ' + p.numero, 'Ao aprovar, a unidade já fica reservada (72 horas) e a proposta segue para a análise cadastral e o contrato.', 'Aprovar').then(function (s) { if (s) agir(req('POST', eu(S.id, '/propostas/' + p.id + '/acao'), {acao: 'aprovar'}), false, function (r) { if (r && r.reserva_id) { abrirReserva(r.reserva_id); } }); }); }},
            {t: 'Recusar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Recusar proposta ' + p.numero, 'Motivo da recusa', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/propostas/' + p.id + '/acao'), {acao: 'recusar', motivo: j})); }); }});
        if (p.situacao === 'APROVADA' && P('reservar') && aberto()) bt.push({t: 'Reservar unidade', cls: 'primary', fn: function (m) { m.close(); formReserva(p.id); }});
        if (ed && ['ENVIADA', 'EM_APROVACAO', 'APROVADA', 'RASCUNHO', 'CALCULADA'].indexOf(p.situacao) >= 0) bt.push({t: 'Cancelar proposta', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Cancelar proposta ' + p.numero, 'Motivo do cancelamento', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/propostas/' + p.id + '/acao'), {acao: 'cancelar', motivo: j})); }); }});
        if (ed && ['RASCUNHO', 'CALCULADA', 'CANCELADA', 'RECUSADA', 'EXPIRADA'].indexOf(p.situacao) >= 0) bt.push({t: 'Excluir', cls: 'danger', fn: function (m) { m.close(); confirmar('Excluir proposta ' + p.numero, 'A proposta, o fluxo de parcelas e os participantes serão apagados de vez. Use quando criou sem querer.', 'Excluir').then(function (s) { if (s) agir(req('POST', eu(S.id, '/propostas/' + p.id + '/acao'), {acao: 'excluir'})); }); }});
        if (ed && ['ENVIADA', 'EM_APROVACAO', 'RECUSADA', 'EXPIRADA', 'CANCELADA', 'APROVADA'].indexOf(p.situacao) >= 0) bt.push({t: 'Duplicar', fn: function (m) { m.close(); agir(req('POST', eu(S.id, '/propostas/' + p.id + '/acao'), {acao: 'duplicar'})); }});
        bt.unshift({t: 'Documento (PDF)', cls: 'primary', fn: function () { window.open(eu(S.id, '/propostas/' + p.id + '/documento'), '_blank', 'noopener'); }});
        if (P('precificar')) bt.splice(1, 0, {t: 'Modelo do documento', fn: function () { editarModeloProposta(p.id); }});
        modal('Proposta ' + p.numero, corpo, {botoes: bt, reabrir: function () { abrirProposta(p.id); }});
    }
    /** Editor do modelo de texto do documento da proposta: campos {{nome}}, prévia com a proposta aberta e histórico de versões. */
    function editarModeloProposta(pid) {
        Swal.fire({customClass: CMSW, title: 'Carregando...', allowOutsideClick: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
        req('GET', eu(S.id, '/proposta-modelo')).then(function (r) {
            Swal.close(); var md = r.modelo;
            var vars = $.map(md.variaveis, function (v) { return '<a href="#" class="com-var" data-v="' + esc(v.nome) + '" title="' + esc(v.descricao) + '">{{' + esc(v.nome) + '}}</a>'; }).join(' ');
            var corpo = '<div class="tz-sub" style="margin-bottom:6px">' + (md.proprio ? 'Modelo próprio, versão ' + md.versao + '.' : 'Modelo padrão do sistema (ainda não alterado).') + ' A primeira linha é o título. Linhas "CLÁUSULA ..." viram títulos. Linhas começando com 2 espaços ficam em quadro. Clique num campo para inserir no texto.</div>' +
                '<div class="com-vars">' + vars + '</div>' +
                '<textarea id="comModTxt" spellcheck="false" style="width:100%;height:46vh;font-family:Consolas,monospace;font-size:12px;line-height:1.4;padding:8px;border:1px solid #cfd8e3;border-radius:8px;resize:vertical">' + esc(md.conteudo) + '</textarea>' +
                '<pre id="comModPrev" style="display:none;margin-top:8px;max-height:30vh;overflow:auto;background:#f3f6fb;border-left:3px solid #0f2a4d;padding:8px;font-size:11px;white-space:pre-wrap"></pre>';
            var m = modal('Modelo do documento da proposta', corpo, {botoes: [
                {t: 'Fechar', fn: function (mm) { mm.close(); }},
                {t: 'Restaurar padrão', cls: 'danger', fn: function (mm) { confirmar('Restaurar o modelo padrão?', 'O modelo atual continua no histórico, mas deixa de valer.', 'Restaurar').then(function (ok1) { if (ok1) submeter(mm, req('POST', eu(S.id, '/proposta-modelo/restaurar')), function () { return null; }); }); }},
                {t: 'Prévia com esta proposta', fn: function (mm) { req('POST', eu(S.id, '/proposta-modelo/previa'), {proposta: pid, conteudo: mm.$el.find('#comModTxt').val()}).then(function (x) { mm.$el.find('#comModPrev').text(x.texto).show()[0].scrollIntoView({block: 'nearest'}); }, erro); }},
                {t: 'Salvar modelo', cls: 'primary', fn: function (mm) { if (S.ocupado) return; submeter(mm, req('POST', eu(S.id, '/proposta-modelo'), {conteudo: mm.$el.find('#comModTxt').val()}), function () { return null; }); }}]});
            m.$el.on('click', '.com-var', function (e) { e.preventDefault(); var t = m.$el.find('#comModTxt')[0], ins = '{{' + $(this).data('v') + '}}', i = t.selectionStart, f = t.selectionEnd; t.value = t.value.slice(0, i) + ins + t.value.slice(f); t.focus(); t.selectionStart = t.selectionEnd = i + ins.length; });
        }, function (xhr) { Swal.close(); erro(xhr); });
    }
    $(document).on('click', '[data-adec]', function () {
        var p = String($(this).data('adec')).split(':'), a = p[0];
        $('.tz-modal-bg').last().remove(); pilha.pop();
        pedirTexto(a === 'aprovar' ? 'Aprovar alçada' : 'Recusar alçada', 'Justificativa da decisão', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/aprovacoes/' + p[1] + '/decidir'), {decisao: a, justificativa: j}), false, function (r) { if (r && r.reserva_id) { abrirReserva(r.reserva_id); } }); });
    });

    /* ------------------------------------------------------------------ minuta do contrato: modelo, ajuste na venda e formas de pagamento */
    function numBr(s) { s = String(s === null || s === undefined ? '' : s).trim(); if (!s) return 0; if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.'); return Number(s) || 0; }
    function inserirNoTexto(t, ins) { var i = t.selectionStart, f = t.selectionEnd; t.value = t.value.slice(0, i) + ins + t.value.slice(f); t.focus(); t.selectionStart = t.selectionEnd = i + ins.length; }

    /* Editor rico da minuta (CKEditor 4, já carregado no layout): títulos, negrito, listas, tabelas, alinhamento, recuo,
     * quebra de página e colar do Word. O servidor limpa o HTML ao salvar; os estilos abaixo batem com o PDF. */
    var MIN_ESTILOS = [
        {name: 'Trecho em destaque', element: 'p', attributes: {'class': 'destaque'}},
        {name: 'Subtítulo da capa', element: 'p', attributes: {'class': 'subtitulo'}},
        {name: 'Quadro (rótulo e valor)', element: 'table', attributes: {'class': 'q'}},
        {name: 'Tabela de valores', element: 'table', attributes: {'class': 'f'}},
        {name: 'Linhas de assinatura', element: 'table', attributes: {'class': 'assinaturas'}}];
    function editorMinuta(el, altura) {
        if (!window.CKEDITOR) return null;
        if (!CKEDITOR.__minutaTab) {   // tabela nova já sai com largura total, bordas e 1ª linha como cabeçalho
            CKEDITOR.__minutaTab = 1;
            CKEDITOR.on('dialogDefinition', function (ev) {
                if (ev.data.name !== 'table' || !ev.editor.config.minuta) return;
                var info = ev.data.definition.getContents('info'), def = function (id, v) { var f = info && info.get(id); if (f) f['default'] = v; };
                def('txtWidth', '100%'); def('txtBorder', '1'); def('txtCellPad', ''); def('txtCellSpace', ''); def('selHeaders', 'row'); def('txtRows', '3'); def('txtCols', '2');
            });
        }
        var ed = CKEDITOR.replace(el, {
            customConfig: '', minuta: true, language: 'pt-br', height: altura || '52vh', width: '100%', baseFloatZIndex: 200000,
            enterMode: CKEDITOR.ENTER_P, shiftEnterMode: CKEDITOR.ENTER_BR,
            toolbar: [
                {name: 'h', items: ['Undo', 'Redo']}, {name: 'f', items: ['Format', 'Styles']},
                {name: 'b', items: ['Bold', 'Italic', 'Underline', 'Strike', 'Subscript', 'Superscript', '-', 'RemoveFormat']},
                {name: 'p', items: ['NumberedList', 'BulletedList', '-', 'Outdent', 'Indent', '-', 'Blockquote']},
                {name: 'a', items: ['JustifyLeft', 'JustifyCenter', 'JustifyRight', 'JustifyBlock']},
                {name: 'i', items: ['Table', 'HorizontalRule', 'PageBreak', 'SpecialChar']},
                {name: 'c', items: ['TextColor', 'BGColor', 'FontSize']},
                {name: 'e', items: ['Find', 'Replace', '-', 'Maximize', 'Source']}],
            removePlugins: 'elementspath,resize,image,flash,iframe,smiley,forms,save,newpage,print,templates,language,scayt,wsc,uploadimage,uploadwidget,filebrowser,link,about,preview,div,copyformatting',
            format_tags: 'p;h1;h2;h3;h4', stylesSet: MIN_ESTILOS, removeDialogTabs: 'table:advanced;tableProperties:advanced',
            allowedContent: 'h1 h2 h3 h4 p blockquote li{text-align,margin-left}(*); div{text-align,margin-left,page-break-after}(*); strong em u s sub sup br hr; span{color,background-color,font-size,display}; ul ol[start,type]{list-style-type}(*); table[border,cellpadding,cellspacing]{width,border-collapse}(*); thead tbody tfoot tr(*); th td[colspan,rowspan]{width,text-align,vertical-align,background-color}(*); caption',
            contentsCss: [C.minutaCss], bodyClass: 'minuta-ed',
            disableNativeSpellChecker: false, pasteFromWordRemoveFontStyles: true, magicline_color: '#2563eb', fontSize_sizes: '8/8pt;9/9pt;10/10pt;11/11pt;12/12pt;14/14pt;16/16pt'
        });
        ed.on('langLoaded', function () { var f = ed.lang.format; if (f) { f.tag_p = 'Parágrafo'; f.tag_h1 = 'Título do contrato'; f.tag_h2 = 'Seção (faixa)'; f.tag_h3 = 'Cláusula'; f.tag_h4 = 'Subtítulo'; } });
        return ed;
    }
    /** Liga o editor a um modal: fecha junto e devolve o HTML. */
    function editorNoModal(m, sel, altura) {
        var ed = editorMinuta(m.$el.find(sel)[0], altura), fechar = m.close;
        m.close = function () { if (ed) { try { ed.destroy(true); } catch (e) { } ed = null; } fechar(); };
        return {
            ed: function () { return ed; },
            html: function () { return ed ? ed.getData() : m.$el.find(sel).val(); },
            set: function (h) { if (ed) { ed.setData(h, {callback: function () { ed.resetDirty(); ed.focus(); }}); } else { m.$el.find(sel).val(h); } },
            alterado: function () { return ed ? ed.checkDirty() : true; },
            inserir: function (t) { if (ed) { ed.focus(); ed.insertText(t); } else { inserirNoTexto(m.$el.find(sel)[0], t); } }
        };
    }
    /** Abre um PDF gerado por POST numa nova aba (prévia do texto ainda não salvo). */
    function pdfPost(url, campos) {
        var $f = $('<form method="POST" target="_blank" style="display:none"></form>').attr('action', url);
        campos._token = token;
        $.each(campos, function (k, v) { $('<input type="hidden">').attr('name', k).val(v).appendTo($f); });
        $f.appendTo('body'); $f[0].submit(); $f.remove();
    }
    var MIN_AJUDA = 'Use a barra do editor: <b>Formatar</b> define <b>Título do contrato</b> (capa do PDF), <b>Seção</b> e <b>Cláusula</b>; há negrito, listas numeradas e com marcadores, recuo, alinhamento, <b>tabela</b> e quebra de página. Em <b>Estilos</b>: trecho em destaque, quadro rótulo/valor, tabela de valores e linhas de assinatura. Colar do Word mantém a formatação básica.';

    /** Painel lateral (direita) com os campos do modelo: pesquisa, clique para inserir e botão para ocultar. */
    function painelCampos(variaveis) {
        var itens = $.map(variaveis, function (v) {
            return '<a href="#" class="com-var cms-i" data-v="' + esc(v.nome) + '" data-busca="' + esc(semAcento(v.nome + ' ' + v.descricao)) + '"><code>{{' + esc(v.nome) + '}}</code><span>' + esc(v.descricao) + '</span></a>';
        }).join('');
        return '<aside class="com-min-side"><div class="cms-h"><b>Campos</b><span class="cms-n">' + variaveis.length + '</span><button type="button" class="cms-x" title="Ocultar os campos">&raquo;</button></div>' +
            '<div class="cms-b"><input type="search" class="tz-in cms-q" placeholder="Pesquisar campo..." autocomplete="off"><div class="cms-d">Clique para inserir onde está o cursor.</div>' +
            '<div class="cms-l">' + itens + '</div><div class="cms-v" style="display:none">Nenhum campo encontrado.</div></div></aside>' +
            '<button type="button" class="cms-abrir" title="Mostrar os campos">&laquo; Campos</button>';
    }
    function semAcento(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }

    /** Tela do editor da minuta: botão de tela cheia no cabeçalho, painel de campos e editor ocupando toda a altura livre. */
    function telaMinuta(m, E) {
        var $md = m.$el.find('.tz-modal').addClass('com-min-modal'), $wrap = m.$el.find('.com-min-wrap');
        var ajustar = function () {
            var ed = E.ed(); if (!ed || !ed.container) return;
            var h = Math.max(260, Math.floor($wrap.innerHeight())); if (h) { try { ed.resize('100%', h); } catch (e) { } }
        };
        var cheia = localStorage.getItem('comMinCheia') === '1', lado = localStorage.getItem('comMinLado') !== '0';
        var $bt = $('<button type="button" class="tz-btn sm com-min-tc"></button>').insertBefore(m.$el.find('.tz-mh [data-x]'));
        var aplicar = function () {
            $md.toggleClass('com-min-cheia', cheia); $wrap.toggleClass('sem-lado', !lado);
            $bt.html(cheia ? '<i class="fas fa-compress"></i> Sair da tela cheia' : '<i class="fas fa-expand"></i> Tela cheia').attr('title', cheia ? 'Voltar ao tamanho normal (Esc)' : 'Usar a tela inteira para editar');
            setTimeout(ajustar, 30);
        };
        $bt.on('click', function () { cheia = !cheia; localStorage.setItem('comMinCheia', cheia ? '1' : '0'); aplicar(); });
        m.$el.on('click', '.cms-x, .cms-abrir', function () { lado = !lado; localStorage.setItem('comMinLado', lado ? '1' : '0'); aplicar(); if (lado) m.$el.find('.cms-q').trigger('focus'); });
        m.$el.on('input', '.cms-q', function () {
            var q = semAcento($(this).val()).trim(), n = 0;
            m.$el.find('.cms-i').each(function () { var ok = !q || String($(this).data('busca')).indexOf(q) >= 0; $(this).toggle(ok); if (ok) n++; });
            m.$el.find('.cms-v').toggle(!n);
        });
        m.$el.data('minSairCheia', function () { if (!cheia) return false; $bt.trigger('click'); return true; });
        var rs = function () { ajustar(); }; $(window).on('resize', rs);
        var fechar = m.close; m.close = function () { $(window).off('resize', rs); fechar(); };
        var ed = E.ed(); if (ed) { ed.on('instanceReady', function () { aplicar(); }); ed.on('maximize', function (e) { if (e.data === CKEDITOR.TRISTATE_OFF) setTimeout(ajustar, 30); }); }
        aplicar();
    }

    /** Modelo da minuta (vale para todos os contratos novos): editar, importar de um contrato em PDF, ver a prévia e salvar. */
    function editarModeloContrato(cid) {
        Swal.fire({customClass: CMSW, title: 'Carregando...', allowOutsideClick: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
        req('GET', eu(S.id, '/contrato-modelo')).then(function (r) {
            Swal.close(); var md = r.modelo, E = null;
            var corpo = '<div class="tz-sub com-min-ajuda">' + (md.proprio ? 'Modelo próprio, versão ' + md.versao + '.' : 'Modelo padrão do sistema (ainda não alterado).') + ' ' + MIN_AJUDA +
                ' <span class="com-min-dica" title="Clique num campo para inseri-lo onde está o cursor. Campo sozinho num parágrafo, como {{fluxo_resumo}}, {{fluxo}} ou {{compradores}}, vira tabela ou lista pronta no contrato. Cada venda pode ajustar a própria minuta depois de gerada."><i class="fas fa-info-circle"></i> campos</span></div>' +
                '<div id="comModImp" class="tz-alert ok" style="display:none"></div>' +
                '<div class="com-min-wrap"><div class="com-min-main"><textarea id="comModTxt" class="com-ed">' + esc(md.conteudo) + '</textarea></div>' + painelCampos(md.variaveis) + '</div>' +
                '<input type="file" id="comModPdf" accept="application/pdf,.pdf" style="display:none">';
            var m = modal('Modelo da minuta do contrato', corpo, {botoes: [
                {t: 'Fechar', fn: function (mm) { if (E.alterado()) { confirmar('Fechar sem salvar?', 'As alterações feitas no modelo serão perdidas.', 'Fechar').then(function (s) { if (s) mm.close(); }); } else mm.close(); }},
                {t: 'Restaurar padrão', cls: 'danger', fn: function (mm) { confirmar('Restaurar o modelo padrão?', 'O modelo atual continua no histórico, mas deixa de valer.', 'Restaurar').then(function (s) { if (s) submeter(mm, req('POST', eu(S.id, '/contrato-modelo/restaurar')), function () { return null; }); }); }},
                {t: 'Importar contrato (PDF)', fn: function (mm) { mm.$el.find('#comModPdf').val('').trigger('click'); }},
                {t: 'Prévia em PDF', fn: function () {
                    var id = cid || (S.d.contratos[0] && S.d.contratos[0].id); if (!id) { erro(['Crie um contrato para ver a prévia com dados reais.']); return; }
                    pdfPost(eu(S.id, '/contrato-modelo/previa-pdf'), {contrato: id, conteudo: E.html()}); }},
                {t: 'Salvar modelo', cls: 'primary', fn: function (mm) { if (S.ocupado) return; submeter(mm, req('POST', eu(S.id, '/contrato-modelo'), {conteudo: E.html()}), function () { return null; }); }}]});
            E = editorNoModal(m, '#comModTxt', 400);
            telaMinuta(m, E);
            m.$el.on('click', '.com-var', function (e) { e.preventDefault(); E.inserir('{{' + $(this).data('v') + '}}'); });
            m.$el.on('change', '#comModPdf', function () {
                var f = this.files[0]; if (!f) return; var fd = new FormData(); fd.append('arquivo', f);
                req('POST', eu(S.id, '/contrato-modelo/importar'), null, fd).then(function (x) {
                    var aplicar = function () { E.set(x.conteudo); m.$el.find('#comModImp').html('<b>Contrato lido (' + esc(f.name) + ').</b> Nada foi salvo ainda: revise o texto abaixo e clique em Salvar modelo.<ul style="margin:6px 0 0 18px">' + $.map(x.substituicoes, function (s) { return '<li>' + esc(s) + '</li>'; }).join('') + '</ul>').show(); };
                    if (E.alterado()) confirmar('Substituir o texto do editor?', 'Você já alterou o texto. O modelo gerado a partir do PDF vai ocupar o lugar dele (nada é salvo até clicar em Salvar modelo).', 'Substituir').then(function (s) { if (s) aplicar(); }); else aplicar();
                }, erro);
            });
        }, function (xhr) { Swal.close(); erro(xhr); });
    }
    $(document).on('click', '[data-cmod]', function () { editarModeloContrato(0); });

    /** Ajuste do texto da minuta de uma venda: grava nova versão (as anteriores ficam imutáveis). */
    function editarMinuta(c) {
        if (!c.minuta_versao) { erro(['Gere a minuta antes de ajustá-la.']); return; }
        req('GET', eu(S.id, '/contratos/' + c.id + '/minuta-texto')).then(function (r) {
            var E = null;
            var corpo = '<div class="tz-sub com-min-ajuda">Ajuste o texto desta venda. Ao salvar nasce uma <b>nova versão</b> da minuta (a versão ' + r.versao + ' continua guardada). ' + MIN_AJUDA + '</div>' +
                '<div class="com-min-wrap sem-campos"><div class="com-min-main"><textarea id="comMinTxt" class="com-ed">' + esc(r.texto || '') + '</textarea></div></div>' +
                '<div class="tz-f full" style="margin-top:10px"><label>O que foi ajustado (obrigatório)</label><input class="tz-in" id="comMinMot" maxlength="200" placeholder="Ex.: incluída cláusula de multa por atraso negociada com o cliente"></div>';
            var m = modal('Ajustar minuta — ' + c.numero, corpo, {botoes: [
                {t: 'Cancelar', fn: function (mm) { var sair = function () { mm.close(); abrirContrato(c.id); }; if (E.alterado()) { confirmar('Sair sem salvar?', 'Os ajustes feitos no texto serão perdidos.', 'Sair').then(function (s) { if (s) sair(); }); } else sair(); }},
                {t: 'Prévia em PDF', fn: function () { pdfPost(eu(S.id, '/contratos/' + c.id + '/minuta-previa'), {texto: E.html()}); }},
                {t: 'Salvar minuta', cls: 'primary', fn: function (mm) {
                    var txt = E.html(), mot = mm.$el.find('#comMinMot').val();
                    if (String(mot).trim().length < 5) { erro(['Informe o que foi ajustado (mínimo de 5 caracteres).']); return; }
                    if (S.ocupado) return; var w = window.open('', '_blank'), rq = req('POST', eu(S.id, '/contratos/' + c.id + '/acao'), {acao: 'minuta_salvar', texto: txt, motivo: mot});
                    rq.then(function (x) { if (w && x && x.versao) { w.location.href = eu(S.id, '/contratos/' + c.id + '/minuta/' + x.versao) + '?t=' + Date.now(); } else if (w) { w.close(); } }, function () { if (w) { w.close(); } });
                    submeter(mm, rq, function () { return carregar(S.id).then(function () { abrirContrato(c.id); }); }); }}]});   // só fecha depois de gravar
            E = editorNoModal(m, '#comMinTxt', 400);
            telaMinuta(m, E);
        }, erro);
    }

    /**
     * Formas de pagamento do contrato em rascunho — mesmo fluxo da tela financeira da unidade (projetos):
     * 1) compor os valores por categoria (entrada, reforços, chaves, mensais = saldo), 2) configurar cada bloco e gerar o plano,
     * 3) conferir e ajustar as parcelas por aba. O preço total não muda: a soma das parcelas precisa fechar com ele.
     */
    function editarParcelasContrato(c, abaInicial) {
        var preco = Number(c.preco) || 0;
        var r2 = function (n) { return Math.round((Number(n) || 0) * 100) / 100; };
        var PER = [[0, 'Mesma data'], [1, 'Mensal'], [2, 'Bimestral'], [3, 'Trimestral'], [4, 'Quadrimestral'], [6, 'Semestral'], [12, 'Anual']];
        var CATS = [
            {k: 'PERMUTA', nome: 'Permuta', cor: '#e0782b', tipos: ['PERMUTA'], tipo: 'PERMUTA', per: 0, nota: 'Pode ser ajustada antes da geração', fixo: true, bens: true},
            {k: 'ENTRADA', nome: 'Entrada', cor: '#20976b', tipos: ['SINAL', 'ENTRADA'], tipo: 'ENTRADA', per: 1, nota: 'Sinal e entrada'},
            {k: 'REFORCO', nome: 'Reforços', cor: '#7c5cd6', tipos: ['REFORCO'], tipo: 'REFORCO', per: 6, nota: 'Redistribui entre os reforços'},
            {k: 'CHAVES', nome: 'Parcela nas chaves', cor: '#e79b20', tipos: ['CHAVES'], tipo: 'CHAVES', per: 0, nota: 'Paga na entrega das chaves', opcional: true},
            {k: 'FINANCIAMENTO', nome: 'Financiamento', cor: '#0d9aa6', tipos: ['FINANCIAMENTO'], tipo: 'FINANCIAMENTO', per: 0, nota: 'Repasse bancário', opcional: true},
            {k: 'MENSAL', nome: 'Parcelas mensais', cor: '#2477d4', tipos: ['MENSAL'], tipo: 'MENSAL', per: 1, nota: 'Saldo parcelado (o que sobra do preço)', saldo: true}
        ];
        function addMes(iso, n) {
            if (!iso) return ''; var p = iso.split('-'), d = new Date(+p[0], +p[1] - 1, +p[2]), dia = d.getDate();
            d.setDate(1); d.setMonth(d.getMonth() + n); d.setDate(Math.min(dia, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate()));
            return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
        }
        function mesesEntre(a, b) { var x = a.split('-'), y = b.split('-'); return (+y[0] - +x[0]) * 12 + (+y[1] - +x[1]); }
        function cat(k) { return $.grep(CATS, function (x) { return x.k === k; })[0]; }
        function sum(x) { var t = 0; $.each(x.rows, function (i, r) { t += Number(r.valor) || 0; }); return r2(t); }
        function visiveis() { return $.grep(CATS, function (x) { return x.vis; }); }
        function soma() { var t = 0; $.each(visiveis(), function (i, x) { t += sum(x); }); return r2(t); }
        function qtdLinhas() { var n = 0; $.each(visiveis(), function (i, x) { n += x.rows.length; }); return n; }

        // carrega as parcelas atuais em cada categoria
        var todas = $.map(c.parcelas, function (p) { return {tipo: p.tipo, vencimento: String(p.vencimento || '').slice(0, 10), valor: Number(p.valor), indice: p.indice || ''}; });
        todas.sort(function (a, b) { return a.vencimento < b.vencimento ? -1 : (a.vencimento > b.vencimento ? 1 : 0); });
        $.each(CATS, function (i, x) {
            x.rows = $.grep(todas, function (p) { return x.tipos.indexOf(p.tipo) >= 0; });
            x.total = sum(x); x.qtd = x.rows.length; x.venc = x.rows.length ? x.rows[0].vencimento : '';
            if (x.rows.length > 1) { var mm = mesesEntre(x.rows[0].vencimento, x.rows[1].vencimento); x.per = [0, 1, 2, 3, 4, 6, 12].indexOf(mm) >= 0 ? mm : x.per; }
            x.vis = x.rows.length > 0 || (!x.opcional && !x.fixo) || !!x.bens;
        });
        var LIVRES = ['OFERECIDO', 'DOCUMENTOS', 'EM_AVALIACAO', 'ANALISE_JURIDICA', 'AGUARDA_APROVACAO', 'APROVADA'], bensMexidos = false;
        var bens = $.map($.grep(S.d.permutas || [], function (b) { return Number(b.proposta_id) === Number(c.proposta_id) && ['RECUSADA', 'CANCELADA'].indexOf(b.situacao) < 0; }), function (b) {
            var livre = LIVRES.indexOf(b.situacao) >= 0;
            return {id: b.id, numero: b.numero, situacao: b.situacao, livre: livre, tipo_bem: b.tipo_bem, descricao: b.descricao || '', identificacao: b.identificacao || '', proprietario: b.proprietario || '', localizacao: b.localizacao || '', onus: b.onus || '',
                condicao_transferencia: b.condicao_transferencia || 'NA_ASSINATURA', prazo_transferencia: String(b.prazo_transferencia || '').slice(0, 10), cartorio: b.cartorio || '', situacao_bem: b.situacao_bem || 'Pendente de recebimento', referencia: b.referencia || '', observacoes: b.observacoes || '', conta_saida_id: b.conta_saida_id || '', valor: Number(livre ? b.valor_informado : (b.valor_aprovado || b.valor_informado)) || 0};
        });
        var PMT = cat('PERMUTA'), legadoPmt = !bens.length && PMT.rows.length > 0;
        var idxAte = c.indice_ate || (todas[0] && todas[0].indice) || '', idxApos = c.indice_apos || idxAte;
        var ch = cat('CHAVES').rows[0], aposPrim = $.grep(todas, function (p) { return p.indice && p.indice === idxApos && idxApos !== idxAte; })[0];
        var dtChaves = (ch && ch.vencimento) || (aposPrim && aposPrim.vencimento) || String(c.data_chaves_prevista || '').slice(0, 10);
        var aba = (visiveis()[0] || {}).k, alterado = false;
        var base = String(c.competencia_base || c.created_at || S.d.hoje || '').slice(0, 7);
        var M = cat('MENSAL');
        var trocouIdx = false; $.each(CATS, function (i, x) { if (x.bens) return; $.each(x.rows, function (j, r) { if (idxAte && r.indice !== idxAte) { r.indice = idxAte; trocouIdx = true; } }); });
        if (trocouIdx) alterado = true;
        function outros() { var o = 0; $.each(visiveis(), function (i, x) { if (!x.saldo) o += x.total; }); return r2(o); }
        function recalcSaldo() { M.total = r2(preco - outros()); }
        function indicePara() { return idxAte; }   // todas as parcelas nascem no índice até as chaves; a troca acontece na rotina de entrega das chaves
        function pend(x) { if (x.fixo) return false; return (!x.manual && Math.abs(sum(x) - x.total) > 0.004) || (x.total > 0 && x.qtd !== x.rows.length) || (x.total <= 0 && x.rows.length > 0); }
        function opcoes(lista, v) { return $.map(lista, function (o) { return '<option value="' + esc(o[0]) + '"' + (String(o[0]) === String(v) ? ' selected' : '') + '>' + esc(o[1]) + '</option>'; }).join(''); }
        var optsInd = $.map([''].concat(C.indices || []), function (i) { return [[i, i || 'Sem correção']]; });

        /** O cartão de permuta é editável enquanto houver no máximo um bem ainda não avaliado (com mais bens, edita-se na aba Permuta). */
        function pmtEditavel() { return bens.length === 0 || (bens.length === 1 && bens[0].livre); }
        function definirPermuta(v) {
            v = Math.max(0, r2(v));
            if (!bens.length) { if (!v) return; bens.push(novoBem(v)); }
            else if (!v && !bens[0].id) { bens.splice(0, 1); }
            else { bens[0].valor = v; }
            bensMexidos = true; syncPermuta();
        }
        /** Atualiza só o bloco da permuta, sem refazer a tela (não rouba o foco do campo em edição). */
        function ssPermuta() { $c.find('#p3Panel .p3-conta select').each(function () { selectPesquisavel(this); }); }
        function atualizaBlocoPermuta() { if (aba === 'PERMUTA') { $c.find('#p3Panel').html(painelPermuta()); ssPermuta(); } }
        function vencBem(b) { return b.prazo_transferencia || dtChaves || S.d.hoje || ''; }
        function syncPermuta() {
            if (legadoPmt && !bensMexidos) return;
            PMT.rows = $.map(bens, function (b) { return {tipo: 'PERMUTA', vencimento: vencBem(b), valor: r2(b.valor), indice: ''}; });
            PMT.total = sum(PMT); PMT.qtd = PMT.rows.length; recalcSaldo();
        }
        function opTipos(o, v) { return $.map(o, function (n, k) { return '<option value="' + esc(k) + '"' + (k === v ? ' selected' : '') + '>' + esc(n) + '</option>'; }).join(''); }
        var refVenda = ((S.d.empreendimento && (S.d.empreendimento.nome || S.d.empreendimento.descricao)) || 'Empreendimento') + ' - ' + (c.unidade_numero || '');
        var SIT_BEM = ['Pendente de recebimento', 'Recebido', 'Disponível'];
        function novoBem(v) { var ct = $.grep(C.contasSaida || [], function (o) { return o.id === 104; })[0]; return {id: 0, livre: true, situacao: 'OFERECIDO', tipo_bem: '', descricao: '', identificacao: '', proprietario: '', localizacao: '', onus: '', cartorio: '', situacao_bem: SIT_BEM[0], referencia: refVenda, observacoes: '', conta_saida_id: ct ? 104 : '', condicao_transferencia: 'NA_ASSINATURA', prazo_transferencia: S.d.hoje || '', valor: v || 0}; }
        function bemCompleto(b) { return !!(b && b.tipo_bem && String(b.descricao || '').trim() && b.conta_saida_id); }
        function painelPermuta() {
            var v = sum(PMT), b = bens[0], ro = b && !b.livre ? ' disabled' : '';
            var cab = '<div class="p3-ralerta">A permuta gera automaticamente dois lançamentos no fluxo. A conta da saída é selecionada no cadastro do bem.</div>' +
                '<div class="p3-rperm"><div class="p3-rhead"><div><h4>Permuta vinculada à venda</h4><small>Financeiro da venda · ' + esc(c.numero) + '</small></div><b>' + brl(v) + '</b></div>' +
                '<div class="p3-fluxos"><div class="p3-fluxo entrada"><h5>Entrada automática</h5><p><span>Documento</span><b>' + esc(c.numero) + '/PMT-E</b></p><p><span>Valor</span><b>' + brl(v) + '</b></p></div><div class="p3-seta">⇄</div>' +
                '<div class="p3-fluxo saida"><h5>Saída automática</h5><div class="p3-conta"><label>Conta de saída*</label><select class="tz-sel" data-bk="conta_saida_id"' + (b ? ro : ' disabled') + '><option value="">Selecione</option>' + $.map(C.contasSaida || [], function (o) { return '<option value="' + o.id + '"' + (b && String(b.conta_saida_id) === String(o.id) ? ' selected' : '') + '>' + esc(o.nome) + '</option>'; }).join('') + '</select></div><p><span>Documento</span><b>' + esc(c.numero) + '/PMT-S</b></p><p><span>Valor</span><b>- ' + brl(v) + '</b></p></div></div></div>';
            if (!b) return '<div class="p3-pmt" data-b="0">' + cab + '<div class="p3-vazio">Sem permuta nesta venda. Para incluir, informe o valor no cartão <b>Permuta</b> (1. Compor valores).</div></div>';
            var f = function (cl, rot, campo) { return '<label class="' + cl + '">' + rot + campo + '</label>'; };
            return '<div class="p3-pmt" data-b="0">' + cab +
                '<div class="p3-bemcard"><div class="p3-bemh"><b>⇄ Dados do bem recebido em permuta</b><small>Origem: financeiro desta venda. Estes dados gerarão a entrada, a saída e o controle do bem.' + (b.livre ? '' : ' Bem já em transferência: dados congelados.') + '</small></div><div class="p3-bgrid2">' +
                f('g-tipo', 'Tipo do bem*', '<select class="tz-sel sem-ss" data-bk="tipo_bem"' + ro + '><option value="">Selecione</option>' + opTipos(C.tiposBemPermuta || {}, b.tipo_bem) + '</select>') +
                f('g-desc', 'Descrição*', '<input class="tz-in" data-bk="descricao" maxlength="255" value="' + esc(b.descricao) + '"' + ro + '>') +
                f('g-mat', 'Matrícula/Placa', '<input class="tz-in" data-bk="identificacao" maxlength="120" value="' + esc(b.identificacao) + '"' + ro + '>') +
                f('g-cart', 'Cartório/Identificação', '<input class="tz-in" data-bk="cartorio" maxlength="120" value="' + esc(b.cartorio) + '"' + ro + '>') +
                f('g-data', 'Data de entrega', '<input type="date" class="tz-in" data-bk="prazo_transferencia" value="' + esc(b.prazo_transferencia) + '"' + ro + '>') +
                f('g-sit', 'Situação', '<select class="tz-sel sem-ss" data-bk="situacao_bem"' + ro + '>' + $.map(SIT_BEM, function (o) { return '<option' + (o === b.situacao_bem ? ' selected' : '') + '>' + esc(o) + '</option>'; }).join('') + '</select>') +
                f('g-end', 'Endereço/Localização', '<input class="tz-in" data-bk="localizacao" maxlength="200" value="' + esc(b.localizacao) + '"' + ro + '>') +
                f('g-ref', 'Referência da venda', '<input class="tz-in" data-bk="referencia" maxlength="150" value="' + esc(b.referencia) + '"' + ro + '>') +
                f('g-obs', 'Observações', '<textarea class="tz-in" data-bk="observacoes" maxlength="1000" rows="2"' + ro + '>' + esc(b.observacoes) + '</textarea>') +
                '</div></div>' + (bens.length > 1 ? '<div class="p3-vazio">Há outros ' + (bens.length - 1) + ' bem(ns) nesta venda, controlados na aba Permutas.</div>' : '') + '</div>';
        }

        // ---------- montagem
        function cartaoResumo(x) {
            var ed = !x.saldo && (!x.fixo || (x.bens && pmtEditavel()));
            return '<div class="p3-card" data-c="' + x.k + '" style="--cor:' + x.cor + '"><div class="p3-ct"><small>' + esc(x.nome) + '</small>' + (ed ? '<em>✎ editável</em>' : (x.saldo ? '<em class="auto">automático</em>' : '')) + '</div>' +
                '<label class="p3-val' + (ed ? '' : ' ro') + '"><span>R$</span><input data-k="total" inputmode="decimal"' + (ed ? '' : ' readonly tabindex="-1"') + '></label><p>' + esc(x.nota) + '</p></div>';
        }
        function bloco(x) {
            if (x.bens) return '';
            if (x.fixo) return '';
            return '<article class="p3-blk" data-c="' + x.k + '" style="--cor:' + x.cor + '"><header><h4>' + esc(x.nome) + '</h4><span class="p3-badge" data-k="badge"></span></header>' +
                '<div class="p3-campos"><label>' + (x.saldo ? 'Saldo' : 'Valor total') + '<input class="tz-in" data-k="total" inputmode="decimal"' + (x.saldo ? ' readonly' : '') + '></label><label>Quantidade<input class="tz-in" data-k="qtd" type="number" min="0" max="360"></label>' +
                '<label>' + (x.k === 'CHAVES' || x.k === 'FINANCIAMENTO' ? 'Vencimento' : '1º vencimento') + '<input class="tz-in" data-k="venc" type="date"></label><label>Periodicidade<select class="tz-sel sem-ss" data-k="per">' + opcoes(PER, x.per) + '</select></label></div>' +
                '<footer><span>Valor por parcela</span><strong data-k="unit"></strong></footer><div class="p3-st" data-k="st"></div>' +
                (x.opcional ? '<button type="button" class="p3-x" data-p3="tirar" title="Tirar este bloco">✕</button>' : '') + '</article>';
        }
        var corpo = '<div class="pl3">' +
            '<div class="p3-steps"><span data-s="1"><i>✓</i> 1. Compor valores</span><span data-s="2"><i>2</i> 2. Gerar o plano</span><span data-s="3"><i>3</i> 3. Conferir e ajustar parcelas</span></div>' +
            '<div id="p3Nota"></div><div class="p3-res"><div class="p3-card total" style="--cor:#1f6fd1"><div class="p3-ct"><small>Valor do contrato</small></div><b class="p3-big">' + brl(preco) + '</b><p>Preço total da venda (não muda)</p></div><div id="p3Cards" class="p3-cards"></div></div>' +
            '<div class="p3-conf" id="p3Conf"></div>' +
            '<section class="p3-box"><div class="p3-head"><div><h4>Composição do plano</h4><span>Cada bloco é configurado separadamente. As parcelas só mudam quando você clica em Gerar plano.</span></div></div>' +
            '<div class="p3-idx"><b>Correção monetária</b><label>Até as chaves<select class="tz-sel sem-ss" id="p3IdxAte">' + opcoes(optsInd, idxAte) + '</select></label><label>Após as chaves<select class="tz-sel sem-ss" id="p3IdxApos">' + opcoes(optsInd, idxApos) + '</select></label><label>Data-base do índice<input type="month" class="tz-in" id="p3Base" value="' + esc(base) + '"></label><label class="p3-lv">Valor do índice na data-base<span class="p3-idxv" id="p3IdxVal"></span></label><label>Entrega das chaves prevista<input type="date" class="tz-in" id="p3DtCh" value="' + esc(dtChaves) + '"></label><small>Todas as parcelas são geradas no índice <b>até as chaves</b>. Na entrega das chaves (rotina do contrato), as parcelas em aberto são atualizadas por esse índice na data e passam a ser corrigidas pelo índice <b>após as chaves</b>. A data prevista vai para o contrato.</small></div>' +
            '<div class="p3-grid" id="p3Blocos"></div>' +
            '<div class="p3-acoes"><span id="p3Opc"></span><span class="pl-sp"></span><button type="button" class="p3-gerar" data-p3="gerar">⚙ Gerar plano de pagamento</button></div></section>' +
            '<section class="p3-box"><div class="p3-head"><div><h4>Conferência e ajuste das parcelas</h4><span>Revise vencimento, valor e correção antes de salvar.</span></div><em class="p3-tag">Alterações permitidas</em></div>' +
            '<div class="p3-aviso" id="p3Aviso"></div><div class="p3-tabs" id="p3Tabs"></div><div id="p3Panel"></div><div class="p3-tot" id="p3Tot"></div>' +
            '<div class="tz-f full p3-mot"><label>Motivo da alteração (opcional)</label><input class="tz-in" id="p3Mot" maxlength="200" placeholder="Ex.: cliente pediu para reduzir a entrada e aumentar os reforços"></div></section></div>';
        var m = modal('Formas de pagamento — ' + c.numero, corpo, {botoes: [
            {t: 'Cancelar', fn: function (mm) { mm.tentar(function () { abrirContrato(c.id); }); }},
            {t: 'Salvar plano', cls: 'primary', fn: function (mm) {
                var d = r2(soma() - preco), erros = [];
                if (Math.abs(d) > 0.004) erros.push('As parcelas somam ' + brl(soma()) + ' e o preço é ' + brl(preco) + ' (diferença de ' + brl(d) + '). Clique em Gerar plano ou use "Ajustar diferença".');
                var ls = []; $.each(visiveis(), function (i, x) { $.each(x.rows, function (j, r) { if (!r.vencimento) erros.push(x.nome + ', parcela ' + (j + 1) + ': informe o vencimento.'); if (!(r.valor > 0)) erros.push(x.nome + ', parcela ' + (j + 1) + ': valor precisa ser maior que zero.'); ls.push({tipo: r.tipo, vencimento: r.vencimento, valor: r.valor, indice: r.indice}); }); });
                if (sum(PMT) > 0 && bens[0] && bens[0].livre && !bemCompleto(bens[0]) && !erros.length) {
                    aba = 'PERMUTA'; montarAbas(); var alvo = mm.$el.find('#p3Tabs')[0]; if (alvo) alvo.scrollIntoView({behavior: 'smooth', block: 'start'});
                    Swal.fire({customClass: CMSW, type: 'info', icon: 'info', title: 'Parcelas conferidas', text: 'Preencha os dados do bem recebido em permuta (tipo, descrição e conta de saída) e confirme para gravar.', confirmButtonText: 'Entendi'}); return;
                }
                var mot = mm.$el.find('#p3Mot').val();
                if (erros.length) { erro(erros.slice(0, 8)); return; }
                // a janela só fecha depois de gravar: se der erro, o que foi digitado continua na tela
                if (S.ocupado) return; S.ocupado = true; mm.$el.find('.tz-mf .tz-btn').prop('disabled', true);
                Swal.fire({customClass: CMSW, title: 'Salvando…', text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }});
                req('POST', eu(S.id, '/contratos/' + c.id + '/acao'), $.extend({acao: 'parcelas_editar', parcelas: ls, motivo: mot, competencia_base: base, indice_ate: idxAte, indice_apos: idxApos, data_chaves_prevista: dtChaves}, (bens.length || bensMexidos) ? {permutas_enviadas: 1, permutas: $.map(bens, function (b) { return {id: b.id || '', tipo_bem: b.tipo_bem, descricao: b.descricao, identificacao: b.identificacao, proprietario: b.proprietario, localizacao: b.localizacao, onus: b.onus, cartorio: b.cartorio, situacao_bem: b.situacao_bem, referencia: b.referencia, observacoes: b.observacoes, conta_saida_id: b.conta_saida_id, condicao_transferencia: b.condicao_transferencia, prazo_transferencia: b.prazo_transferencia, valor: b.valor}; })} : {})).then(function (r) {
                    S.ocupado = false; alterado = false; mm.close();
                    carregar(S.id).then(function () { abrirContrato(c.id); ok(r && r.message, r && r.avisos); });
                }, function (xhr) { S.ocupado = false; mm.$el.find('.tz-mf .tz-btn').prop('disabled', false); Swal.close(); erro(xhr); }); }}],
            sujo: function () { return alterado; }, aoFechar: function () { abrirContrato(c.id); }});
        var $c = m.$el;
        $c.on('input change', 'input, select', function () { alterado = true; });
        $c.on('click', '[data-p3]', function () { alterado = true; });
        function valorIndice() {
            var $v = $c.find('#p3IdxVal'), mes = base ? base.slice(5, 7) + '/' + base.slice(0, 4) : '';
            $v.removeClass('sem');
            if (!idxAte || !base) { $v.html('<em>Informe o índice e a data-base</em>'); return; }
            $v.html('<em>Consultando ' + esc(idxAte) + '...</em>');
            req('GET', eu(S.id, '/indice-valor'), {codigo: idxAte, comp: base}).then(function (r) {
                $v.toggleClass('sem', r.valor === null).html('<small>' + esc(idxAte) + ' em ' + mes + '</small><b>' + (r.valor !== null ? (/CUB/i.test(idxAte) ? 'R$ ' + dec(r.valor, 2) : dec(r.valor, 4)) : 'sem valor publicado') + '</b>');
            }, function () { $v.addClass('sem').html('<small>' + esc(idxAte) + '</small><b>não consultado</b>'); });
        }

        function montar() {
            $c.find('#p3Cards').html($.map($.grep(visiveis(), function (x) { return !x.fixo || x.rows.length || x.bens; }), cartaoResumo).join(''));
            $c.find('#p3Blocos').html($.map(visiveis(), bloco).join(''));
            var f = cat('FINANCIAMENTO'), ch = cat('CHAVES'); $c.find('#p3Opc').html((f.vis ? '' : '<button type="button" class="tz-btn sm" data-p3="fin">+ Financiamento bancário</button>'));
            montarAbas(); pinta();
        }
        function montarAbas() {
            var vs = $.grep(visiveis(), function (y) { return !y.bens; }).concat([PMT]); if (!cat(aba) || !cat(aba).vis) aba = (vs[0] || {}).k;
            $c.find('#p3Tabs').html($.map(vs, function (x) { return '<button type="button" data-aba="' + x.k + '" class="' + (x.k === aba ? 'on' : '') + '" style="--cor:' + x.cor + '">' + esc(x.nome) + ' <b>(' + (x.bens ? (sum(x) > 0 ? 2 : 0) : x.rows.length) + ')</b></button>'; }).join(''));
            var x = cat(aba); if (!x) { $c.find('#p3Panel').html(''); return; }
            if (x.bens) { $c.find('#p3Panel').html(painelPermuta()); ssPermuta(); pinta(); return; }
            var tipoNm = function (t) { return C.tiposParcela[t] || t; };
            $c.find('#p3Panel').html((x.rows.length ? '<div class="tz-tw p3-w"><table class="tz-tbl p3-t"><thead><tr><th style="width:56px">Nº</th><th>Tipo</th><th>Vencimento</th><th class="tz-r">Valor (R$)</th><th>Correção</th><th style="width:48px"></th></tr></thead><tbody>' + $.map(x.rows, function (r, i) {
                return '<tr data-i="' + i + '"><td class="p3-n">' + (i + 1) + '</td><td><span class="tz-badge" style="background:color-mix(in srgb,' + x.cor + ' 12%,#fff);color:' + x.cor + '">' + esc(tipoNm(r.tipo)) + '</span></td><td><input type="date" class="tz-in" data-r="vencimento" value="' + esc(r.vencimento) + '"></td><td><input class="tz-in" data-r="valor" inputmode="decimal" value="' + dec(r.valor) + '"></td><td><select class="tz-sel sem-ss" data-r="indice">' + opcoes(optsInd, r.indice) + '</select></td><td>' + (x.fixo ? '' : '<button type="button" class="tz-btn sm danger" data-p3="del" title="Remover parcela">✕</button>') + '</td></tr>';
            }).join('') + '</tbody></table></div>' : '<div class="p3-vazio">Nenhuma parcela de ' + esc(x.nome.toLowerCase()) + '. Informe o valor no bloco acima e clique em Gerar plano.</div>') +
            (x.fixo ? '' : '<div class="p3-ptools"><button type="button" class="tz-btn sm" data-p3="add">+ Parcela</button><button type="button" class="tz-btn sm" data-p3="igualar" title="Divide o total desta aba em valores iguais">Igualar valores</button><button type="button" class="tz-btn sm" data-p3="fix" title="Soma a diferença para o preço na última parcela desta aba">Ajustar diferença aqui</button><span class="pl-sp"></span><span class="p3-ptot">Total de ' + esc(x.nome.toLowerCase()) + ' <b id="p3AbaTot"></b></span></div>'));
            pinta();
        }
        function pinta() {
            var s = soma(), d = r2(s - preco), plan = r2(outros() + Math.max(0, M.total)), dp = r2(plan - preco), algumPend = false;
            $.each(visiveis(), function (i, x) {
                var p = pend(x); algumPend = algumPend || p;
                var $k = $c.find('.p3-card[data-c="' + x.k + '"], .p3-blk[data-c="' + x.k + '"]');
                $k.find('[data-k=total]').each(function () { if (!$(this).is(':focus')) $(this).val(dec(x.saldo ? Math.max(0, x.total) : (x.fixo ? sum(x) : x.total))); });
                $k.find('[data-k=qtd]').each(function () { if (!$(this).is(':focus')) $(this).val(x.qtd); });
                $k.find('[data-k=venc]').each(function () { if (!$(this).is(':focus')) $(this).val(x.venc); });
                $k.find('[data-k=unit]').text(brl(x.qtd ? Math.max(0, x.total) / x.qtd : 0));
                $k.find('[data-k=badge]').text(x.rows.length + ' parcela' + (x.rows.length === 1 ? '' : 's'));
                $k.filter('.p3-blk').toggleClass('pend', p).find('[data-k=st]').html(p ? '● Alterado: clique em <b>Gerar plano</b>' : '✓ Parcelas geradas');
                $k.filter('.p3-card').toggleClass('neg', x.saldo && x.total < 0);
            });
            $c.find('#p3Conf').html('<div><b>Conferência da composição</b><small>Contrato = ' + $.map(visiveis(), function (x) { return esc(x.nome); }).join(' + ') + '</small></div><div class="' + (Math.abs(dp) < 0.005 && M.total >= 0 ? 'ok' : 'err') + '"><small>' + brl(plan) + ' de ' + brl(preco) + '</small><b>' + (M.total < 0 ? 'Os blocos passam do preço em ' + brl(-M.total) : 'Diferença ' + brl(dp)) + '</b></div>');
            $c.find('[data-s]').removeClass('on cur'); $c.find('[data-s=1]').addClass('on'); if (algumPend) $c.find('[data-s=2]').addClass('cur'); else $c.find('[data-s=2]').addClass('on').end().find('[data-s=3]').addClass('cur');
            $c.find('[data-s=2] i').text(algumPend ? '2' : '✓');
            $c.find('#p3Aviso').toggleClass('warn', algumPend).html(algumPend ? 'A composição mudou e as parcelas abaixo ainda são as antigas. Clique em <b>Gerar plano de pagamento</b> para refazê-las.' : '✓ Plano conferido. As parcelas abaixo ainda <b>não foram salvas</b>: ajuste o que precisar e clique em Salvar plano.');
            $c.find('#p3Tot').html($.map(visiveis(), function (x) { return '<div style="--cor:' + x.cor + '"><span>' + esc(x.nome) + '</span><b>' + brl(sum(x)) + '</b></div>'; }).join('') + '<div class="t"><span>Total (' + qtdLinhas() + ' parcelas)</span><b>' + brl(s) + '</b></div><div class="' + (Math.abs(d) < 0.005 ? 'ok' : 'err') + '"><span>Diferença para o preço</span><b>' + brl(d) + '</b></div>');
            $c.find('#p3Tabs [data-aba]').each(function () { var x = cat($(this).data('aba')); $(this).find('b').text('(' + (x.bens ? (sum(x) > 0 ? 2 : 0) : x.rows.length) + ')'); });
            var xa = cat(aba); if (xa) $c.find('#p3AbaTot').text(brl(sum(xa)));
        }
        function gerar(x) {
            if (x.fixo) return;
            x.manual = false; var tot = Math.max(0, r2(x.total)), q = tot > 0 ? Math.max(1, Math.min(360, parseInt(x.qtd, 10) || 1)) : 0; x.qtd = q; x.rows = [];
            var base = q ? r2(tot / q) : 0, ac = 0;   // mesmo valor exibido em "Valor por parcela"; a última fecha os centavos
            for (var i = 0; i < q; i++) { var v = i === q - 1 ? r2(tot - ac) : base; ac = r2(ac + v); var vc = x.per ? addMes(x.venc, i * x.per) : x.venc; x.rows.push({tipo: x.tipo, vencimento: vc, valor: v, indice: indicePara(vc)}); }
        }
        // regra nova: sem parcela nas chaves (data incerta). O valor dela volta para o saldo das mensais, já regeradas.
        var CHV = cat('CHAVES'), chvIncorp = 0;
        if (CHV.rows.length) { chvIncorp = sum(CHV); CHV.rows = []; CHV.total = 0; CHV.qtd = 0; CHV.vis = false; alterado = true; }
        syncPermuta(); recalcSaldo(); if (chvIncorp && M.total >= 0 && M.venc) gerar(M); if (abaInicial) aba = abaInicial; montar(); valorIndice();
        if (abaInicial) setTimeout(function () { var t = $c.find('#p3Tabs')[0]; if (t) t.scrollIntoView({behavior: 'smooth', block: 'start'}); }, 60);
        if (chvIncorp || trocouIdx) $c.find('#p3Nota').html('<div class="p3-ralerta"><b>Plano ajustado à regra atual:</b> ' + (chvIncorp ? 'a parcela nas chaves (' + brl(chvIncorp) + ') foi incorporada às parcelas mensais, que agora são ' + M.rows.length + ' de ' + brl(M.rows.length ? M.rows[0].valor : 0) + '. ' : '') + (trocouIdx ? 'Todas as parcelas passaram para ' + esc(idxAte) + ' (a troca de índice acontece na entrega das chaves). ' : '') + 'Clique em <b>Salvar plano</b> para gravar; a minuta é atualizada sozinha.</div>');

        /** Gera sozinho as parcelas do bloco alterado e o saldo mensal (sem precisar clicar em Gerar plano). */
        function autoGerar(x) {
            recalcSaldo(); if (M.total < 0) { pinta(); return; }
            $.each([x, M], function (i, y) { if (y && !y.fixo && y.vis && (y.total <= 0 || y.venc)) gerar(y); });
            montarAbas();
        }
        // ---------- eventos
        $c.on('input', '[data-c] [data-k]', function () {
            var x = cat($(this).closest('[data-c]').data('c')), k = $(this).data('k'), v = $(this).val();
            if (k === 'total' && x.bens) { if (pmtEditavel()) { definirPermuta(numBr(v)); M.manual = false; atualizaBlocoPermuta(); } }
            else if (k === 'total' && !x.saldo && !x.fixo) { x.total = Math.max(0, numBr(v)); if (x.total > 0 && !x.qtd) x.qtd = 1; recalcSaldo(); M.manual = false; }
            else if (k === 'qtd') x.qtd = Math.max(0, parseInt(v, 10) || 0);
            else if (k === 'venc') x.venc = v;
            if (x.bens) { recalcSaldo(); if (M.total >= 0) gerar(M); montarAbas(); } else { autoGerar(x); }
        });
        $c.on('change', '[data-c] [data-k=per]', function () { var x = cat($(this).closest('[data-c]').data('c')); x.per = parseInt($(this).val(), 10) || 0; autoGerar(x); });
        $c.on('blur', '[data-c] [data-k=total]', function () { pinta(); });
        $c.on('change', '#p3IdxAte', function () { idxAte = $(this).val(); $.each(CATS, function (i, x) { if (!x.bens) $.each(x.rows, function (j, r) { r.indice = idxAte; }); }); montarAbas(); valorIndice(); });
        $c.on('change', '#p3Base', function () { base = $(this).val(); valorIndice(); });
        $c.on('change', '#p3IdxApos', function () { idxApos = $(this).val(); });
        $c.on('change', '#p3DtCh', function () { dtChaves = $(this).val(); });
        $c.on('click', '[data-aba]', function () { aba = $(this).data('aba'); montarAbas(); });
        $c.on('input change', '#p3Panel [data-r]', function () {
            var x = cat(aba), i = $(this).closest('tr').data('i'), k = $(this).data('r');
            if (k === 'valor') x.rows[i].valor = numBr($(this).val()); else x.rows[i][k] = $(this).val();
            if (k === 'valor') { x.qtd = x.rows.length; if (x.saldo) x.manual = true; else if (!x.fixo) { x.total = sum(x); recalcSaldo(); } }
            pinta();
        });
        $c.on('blur', '#p3Panel [data-r=valor]', function () { $(this).val(dec(numBr($(this).val()))); });
        $c.on('input change', '[data-bk]', function () {
            var b = bens[$(this).closest('[data-b]').data('b')], k = $(this).data('bk'); if (!b || !b.livre) return;
            b[k] = k === 'valor' ? numBr($(this).val()) : $(this).val(); bensMexidos = true; if (k !== 'valor' && k !== 'prazo_transferencia') { return; } syncPermuta(); if (M.total >= 0) gerar(M);
            pinta();
        });
        $c.on('blur', '[data-bk=valor]', function () { $(this).val(dec(numBr($(this).val()))); });
        $c.on('click', '[data-p3]', function () {
            var a = $(this).data('p3'), x = cat(aba);
            if (a === 'gerar') {
                recalcSaldo(); var er = [];
                if (M.total < 0) er.push('Os blocos passam do preço em ' + brl(-M.total) + '. Reduza a entrada, os reforços ou a parcela das chaves.');
                $.each(visiveis(), function (i, y) { if (!y.fixo && y.total > 0 && !y.venc) er.push('Informe o vencimento de ' + y.nome.toLowerCase() + '.'); });
                if (er.length) { erro(er); return; }
                $.each(visiveis(), function (i, y) { gerar(y); }); montar();
                var lin = [], tp = 0;
                $.each(visiveis(), function (i, y) { if (y.rows.length) { tp += y.rows.length; lin.push('<li><b>' + esc(y.nome) + ':</b> ' + y.rows.length + (y.rows.length === 1 ? ' parcela' : ' parcelas') + ' · ' + brl(sum(y)) + '</li>'); } });
                if (!tp) { Swal.fire({customClass: CMSW, title: 'Nada para gerar', text: 'Informe o valor e a quantidade de ao menos um bloco antes de gerar o plano.', type: 'warning', icon: 'warning', confirmButtonText: 'Entendi'}); }
                else { Swal.fire({customClass: CMSW, title: 'Plano gerado', html: '<div style="text-align:left"><ul style="margin:0 0 8px 18px">' + lin.join('') + '</ul><div><b>Total:</b> ' + tp + ' parcelas · ' + brl(soma()) + '</div><div style="margin-top:6px;font-size:12px;color:#6b7c92">Confira as parcelas abaixo e clique em <b>Salvar plano</b> para gravar.</div></div>', type: 'success', icon: 'success', confirmButtonText: 'Conferir parcelas'}); }
            } else if (a === 'bemadd') { bens.push({id: 0, livre: true, situacao: 'OFERECIDO', tipo_bem: '', descricao: '', identificacao: '', proprietario: '', localizacao: '', onus: '', condicao_transferencia: 'NA_ASSINATURA', prazo_transferencia: '', valor: 0}); bensMexidos = true; syncPermuta(); montar(); setTimeout(function () { $c.find('.p3-bem').last().find('[data-bk=tipo_bem]').focus(); }, 30); }
            else if (a === 'bemdel') { bens.splice($(this).closest('[data-b]').data('b'), 1); bensMexidos = true; syncPermuta(); montar(); }
            else if (a === 'bemir') { aba = 'PERMUTA'; montarAbas(); var $t = $c.find('#p3Tabs'); if ($t.length) $t[0].scrollIntoView({behavior: 'smooth', block: 'start'}); }
            else if (a === 'chv') { var h = cat('CHAVES'); h.vis = true; h.total = 0; h.qtd = 0; h.venc = dtChaves || ''; h.rows = []; recalcSaldo(); montar(); }
            else if (a === 'fin') { var f = cat('FINANCIAMENTO'); f.vis = true; f.total = 0; f.qtd = 0; f.venc = dtChaves || ''; f.rows = []; aba = 'FINANCIAMENTO'; montar(); }
            else if (a === 'tirar') { var t = cat($(this).closest('[data-c]').data('c')); t.vis = false; t.total = 0; t.rows = []; recalcSaldo(); if (M.total >= 0) gerar(M); montar(); }
            else if (a === 'del') { x.rows.splice($(this).closest('tr').data('i'), 1); x.qtd = x.rows.length; if (!x.saldo) { x.total = sum(x); recalcSaldo(); } montarAbas(); }
            else if (a === 'add') { var u = x.rows[x.rows.length - 1], vc = u ? (x.per ? addMes(u.vencimento, x.per) : u.vencimento) : (x.venc || dtChaves || ''); x.rows.push({tipo: x.tipo, vencimento: vc, valor: 0, indice: indicePara(vc)}); x.qtd = x.rows.length; montarAbas(); }
            else if (a === 'igualar') { var t2 = sum(x), q = x.rows.length, base = Math.floor(t2 / q * 100) / 100, ac = 0; $.each(x.rows, function (i, r) { r.valor = i === q - 1 ? r2(t2 - ac) : base; ac = r2(ac + r.valor); }); montarAbas(); }
            else if (a === 'fix') { var d = r2(preco - soma()); if (!d || !x.rows.length) return; var ul = x.rows[x.rows.length - 1]; ul.valor = Math.max(0, r2(ul.valor + d)); if (!x.saldo) { x.total = sum(x); recalcSaldo(); } montarAbas(); }
        });
    }

    /* ------------------------------------------------------------------ ETAPA 2: alcadas */
    function tAlcadas() {
        var d = S.d, ed = can('alcadas');
        return '<div class="tz-alert">Defina quem pode aprovar cada tipo de exceção e até quanto. O limite é o <b>excesso</b> aprovável (por exemplo, desconto de 3 pontos percentuais acima do máximo da tabela). Administradores aprovam qualquer valor; quem preparou a proposta não a aprova.</div>' + sec('Alçadas de aprovação', ed ? btn('data-alc="novo"', 'Alçada', 'primary sm', 'fa-plus') : '') + tabela(['Usuário', 'Perfil', 'Operação', 'Escopo', 'Limite', 'Situação', ''], $.map(d.alcadas, function (a) {
            return '<tr><td>' + esc(a.usuario_nome) + '</td><td>' + esc(a.perfil || '—') + '</td><td>' + esc(C.tiposAlcada[a.tipo_operacao] || a.tipo_operacao) + '</td><td>' + (a.emp_id ? 'Este empreendimento' : 'Todos da empresa') + '</td><td class="tz-nw">' + dec(a.limite, 2) + '</td><td>' + (a.ativo == 1 ? badge('Ativa', 'green') : badge('Inativa')) + '</td><td class="tz-ib">' + (ed ? btn('data-alc="ed:' + a.id + '"', 'Editar') + btn('data-alc="del:' + a.id + '"', '✕', 'sm danger') : '') + '</td></tr>';
        }), 'Nenhuma alçada configurada. Sem alçadas, propostas com exceções não podem ser enviadas.');
    }
    $(document).on('click', '[data-alc]', function () {
        var p = String($(this).data('alc')).split(':');
        if (p[0] === 'del') { confirmar('Excluir alçada?', 'Fica registrado na auditoria.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', eu(S.id, '/alcadas/' + p[1]))); }); return; }
        var a = p[0] === 'ed' ? sel1(S.d.alcadas, p[1]) : {ativo: 1}, us = $.map(S.d.usuarios, function (n, k) { return {id: k, nome: n}; });
        var tipos = $.map(C.tiposAlcada, function (n, k) { return C.tiposAlcadaE2.indexOf(k) >= 0 ? {id: k, nome: n} : null; });
        formModal(a.id ? 'Editar alçada' : 'Nova alçada', [{n: 'usuario_id', l: 'Usuário', c: 'half', t: 'select', o: us, vazio: false}, {n: 'perfil', l: 'Perfil (rótulo)', c: 'half', max: 60, ph: 'Gerência, Diretoria'}, {n: 'tipo_operacao', l: 'Operação', c: 'full', t: 'select', o: tipos, vazio: false}, {n: 'limite', l: 'Limite (excesso máximo)', c: 'mid', t: 'dec'},
            {n: 'emp_id', l: 'Escopo', c: 'half', t: 'select', o: [{id: S.id, nome: 'Somente este empreendimento'}], ro: false}, {n: 'ativo', l: 'Situação', c: 'mid', t: 'check', txt: 'Ativa'}], a, function (d) { if (a.id) d.id = a.id; return req('POST', eu(S.id, '/alcadas'), d); }, {aviso: 'Deixe o escopo em branco para valer em todos os empreendimentos da empresa.'});
    });


    /* ------------------------------------------------------------------ ETAPA 3: reservas */
    var COR_RES = {RASCUNHO: '', ATIVA: 'green', EM_ANALISE: 'blue', APROVADA: 'green', CONVERTIDA: 'purple', VENCIDA: '', CANCELADA: 'red'};
    var VIVAS = ['ATIVA', 'EM_ANALISE', 'APROVADA'];
    function fmtDHm(v) { return v ? fmtDH(v) : '—'; }
    function tReservas() {
        var d = S.d, ed = can('reservar'), k = d.kpis;
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-bottom:12px"><div><span>Reservas vivas</span><b>' + (k.reservas_ativas || 0) + '</b></div><div><span>Vencendo em 48 h</span><b style="color:' + (k.reservas_vencendo ? '#b7354a' : 'inherit') + '">' + (k.reservas_vencendo || 0) + '</b></div><div><span>Sinal recebido (reservas vivas)</span><b>' + brl(k.sinal_recebido || 0) + '</b></div><div><span>Vencidas aguardando decisão</span><b>' + $.grep(d.reservas, function (r) { return r.vencida_pendente == 1 && VIVAS.indexOf(r.situacao) >= 0; }).length + '</b></div></div>';
        return h + sec('Reservas', ed ? btn('data-resv="nova"', 'Nova reserva', 'primary sm', 'fa-lock') : '') + tabela(['Reserva', 'Unidade', 'Comprador', 'Origem', 'Início', 'Vencimento', 'Sinal', 'Documentos', 'Situação', ''], $.map(d.reservas, function (r) {
            var rec = $.grep(r.documentos, function (x) { return x.situacao === 'RECEBIDO'; }).length, venc = VIVAS.indexOf(r.situacao) >= 0 && new Date(r.vencimento.replace(' ', 'T')) < new Date();
            return '<tr><td><b>' + esc(r.numero) + '</b>' + (r.proposta_numero ? '<div class="tz-sub">' + esc(r.proposta_numero) + '</div>' : '<div class="tz-sub">Autorização</div>') + '</td><td>' + esc(r.unidade_numero) + '</td><td>' + esc(r.comprador || '—') + '</td><td>' + (r.origem === 'PROPOSTA' ? 'Proposta' : 'Autorização') + '</td><td class="tz-nw">' + fmtDHm(r.inicio) + '</td><td class="tz-nw"' + (venc ? ' style="color:#b7354a;font-weight:700"' : '') + '>' + fmtDHm(r.vencimento) + (r.prorrogacoes > 0 ? '<div class="tz-sub">' + r.prorrogacoes + ' prorrogação(ões)</div>' : '') + '</td><td class="tz-nw">' + brl(r.sinal_recebido) + (r.sinal_previsto > 0 ? '<div class="tz-sub">previsto ' + brl(r.sinal_previsto) + '</div>' : '') + '</td><td>' + rec + '/' + r.documentos.length + '</td><td>' + badge(C.situacoesReserva[r.situacao], COR_RES[r.situacao]) + (r.vencida_pendente == 1 && VIVAS.indexOf(r.situacao) >= 0 ? '<div>' + badge('Vencida: decidir', 'red') + '</div>' : '') + (r.bloqueia_liberacao == 1 && VIVAS.indexOf(r.situacao) >= 0 ? '<div class="tz-sub">liberação automática bloqueada</div>' : '') + '</td><td class="tz-ib">' + btn('data-resv="ver:' + r.id + '"', 'Abrir') + '</td></tr>';
        }), 'Nenhuma reserva. Uma reserva nasce de uma proposta aprovada ou de uma autorização específica.');
    }
    $(document).on('click', '[data-resv]', function () {
        var p = String($(this).data('resv')).split(':');
        if (p[0] === 'nova') formReserva(); else abrirReserva(Number(p[1]));
    });
    function datetimeLocal(horas) { var x = new Date(Date.now() + horas * 3600000); return x.getFullYear() + '-' + ('0' + (x.getMonth() + 1)).slice(-2) + '-' + ('0' + x.getDate()).slice(-2) + 'T' + ('0' + x.getHours()).slice(-2) + ':' + ('0' + x.getMinutes()).slice(-2); }
    function formReserva(propostaId) {
        var d = S.d, aprov = $.grep(d.propostas, function (p) { return p.situacao === 'APROVADA' && p.validade >= d.hoje; });
        var props = $.map(aprov, function (p) { return {id: p.id, nome: p.numero + ' — unidade ' + p.unidade_numero + ' — ' + brl(p.preco_proposto) + ' — ' + $.map(p.participantes, function (x) { return x.nome; }).join(', ')}; });
        var disp = $.map($.grep(d.espelho, function (u) { return u.situacao === 'DISPONIVEL' || u.situacao === 'EM_PROPOSTA'; }), function (u) { return {id: u.id, nome: u.numero + ' — ' + (u.tipologia || '') + ' — ' + (u.preco ? brl(u.preco) : 'sem preço')}; });
        var leads = $.map(d.crm.leads, function (l) { return {id: l.id, nome: l.nome}; });
        var campos = [{n: 'proposta_id', l: 'Proposta aprovada', c: 'full', t: 'select', o: props}, {n: 'vencimento', l: 'Vencimento', c: 'mid', t: 'date'}, {n: 'sinal_previsto', l: 'Sinal previsto (R$)', c: 'mid', t: 'money'}, {n: 'corretor', l: 'Corretor', c: 'half', max: 100}, {n: 'observacoes', l: 'Observações', c: 'full', max: 255}];
        if (P('autorizar_reserva')) campos = campos.concat([{sep: 'Ou reserva por autorização específica (sem proposta aprovada)'}, {n: 'unidade_id', l: 'Unidade', c: 'half', t: 'select', o: disp}, {n: 'lead_id', l: 'Comprador (lead)', c: 'half', t: 'select', o: leads}, {n: 'autorizacao', l: 'Justificativa da autorização (mínimo de 10 caracteres)', c: 'full', t: 'textarea', rows: 2}]);
        formModal('Nova reserva', campos, {vencimento: datetimeLocal(72).slice(0, 10), proposta_id: propostaId || ''}, function (x) { if (x.vencimento) x.vencimento += 'T23:59'; if (x.proposta_id) { delete x.unidade_id; delete x.lead_id; delete x.autorizacao; } return req('POST', eu(S.id, '/reservas'), x); },
            {ok: 'Confirmar reserva', aviso: 'Antes de salvar o sistema revalida a proposta, a tabela vigente, o preço e a disponibilidade da unidade, com bloqueio de concorrência. Informe a proposta <b>ou</b> a unidade com a autorização.'});
    }
    function abrirReserva(rid) {
        var r = sel1(S.d.reservas, rid); if (!r) return; var ed = can('reservar'), an = P('analisar_reserva'), viva = VIVAS.indexOf(r.situacao) >= 0;
        var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesReserva[r.situacao], COR_RES[r.situacao]) + '</b></div><div><span>Vencimento</span><b style="font-size:14px">' + fmtDHm(r.vencimento) + '</b></div><div><span>Sinal recebido</span><b>' + brl(r.sinal_recebido) + '</b></div><div><span>Análise cadastral</span><b style="font-size:13px">' + badge(r.analise, r.analise === 'APROVADA' ? 'green' : (r.analise === 'REPROVADA' ? 'red' : '')) + '</b></div></div>' +
            (r.vencida_pendente == 1 && viva ? '<div class="tz-alert" style="margin-top:10px"><b>Reserva vencida.</b> Há sinal recebido, análise aprovada ou exceção registrada: a liberação automática não ocorre. Prorrogue com justificativa ou cancele informando o destino do sinal.</div>' : '') +
            '<table class="tz-tbl" style="margin-top:10px"><tbody><tr><td>Unidade</td><td>' + esc(r.unidade_numero) + '</td><td>Comprador</td><td>' + esc(r.comprador || '—') + '</td></tr><tr><td>Origem</td><td>' + (r.origem === 'PROPOSTA' ? 'Proposta ' + esc(r.proposta_numero) + ' (' + brl(r.preco_proposto) + ')' : 'Autorização: ' + esc(r.autorizacao || '')) + '</td><td>Corretor</td><td>' + esc(r.corretor || '—') + '</td></tr>' +
            (r.analise_obs ? '<tr><td>Parecer</td><td colspan="3">' + esc(r.analise_obs) + '</td></tr>' : '') + (r.bloqueia_liberacao == 1 ? '<tr><td>Exceção</td><td colspan="3">Liberação automática bloqueada: ' + esc(r.bloqueia_motivo || '') + '</td></tr>' : '') + (r.motivo ? '<tr><td>Motivo</td><td colspan="3">' + esc(r.motivo) + (r.sinal_destino ? ' — sinal: ' + esc(C.destinosSinal[r.sinal_destino]) : '') + '</td></tr>' : '') + '</tbody></table>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Documentos</h3>' + tabela(['Documento', 'Situação', 'Arquivo', 'SHA-256', ''], $.map(r.documentos, function (x) { return '<tr><td>' + esc(C.docsReserva[x.tipo] || x.tipo) + '</td><td>' + badge(x.situacao, x.situacao === 'RECEBIDO' ? 'green' : 'orange') + '</td><td>' + (x.nome_arquivo ? '<a target="_blank" rel="noopener" href="' + eu(S.id, '/reservas/documentos/' + x.id) + '">' + esc(x.nome_arquivo) + '</a>' : '—') + '</td><td><span class="prj-hash">' + esc(x.hash_sha256 ? String(x.hash_sha256).substr(0, 14) + '…' : '') + '</span></td><td class="tz-ib">' + (ed && viva ? btn('data-rdoc="' + r.id + ':' + x.tipo + '"', x.situacao === 'RECEBIDO' ? 'Substituir' : 'Anexar') : '') + '</td></tr>'; })) +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Sinal recebido</h3>' + tabela(['Data', 'Valor', 'Forma', 'Documento', 'Quem'], $.map(r.sinais, function (x) { return '<tr><td>' + fmtData(x.data_recebimento) + '</td><td class="tz-nw">' + brl(x.valor) + '</td><td>' + esc(C.formasSinal[x.forma] || x.forma) + '</td><td>' + esc(x.documento || '') + '</td><td>' + esc(x.usuario || '') + '</td></tr>'; }), 'Nenhum sinal registrado.') +
            (r.prorrogacoes_lista.length ? '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Prorrogações</h3>' + tabela(['De', 'Para', 'Justificativa', 'Quem'], $.map(r.prorrogacoes_lista, function (x) { return '<tr><td>' + fmtDHm(x.vencimento_anterior) + '</td><td>' + fmtDHm(x.vencimento_novo) + '</td><td>' + esc(x.justificativa) + '</td><td>' + esc(x.usuario || '') + '</td></tr>'; })) : '');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}], url = eu(S.id, '/reservas/' + r.id + '/acao');
        if (ed && viva) bt.push({t: 'Registrar sinal', fn: function (m) { m.close(); formSinal(r); }}, {t: 'Prorrogar', fn: function (m) { m.close(); formProrrogar(r); }});
        if (ed && r.situacao === 'ATIVA') bt.push({t: 'Enviar à análise', fn: function (m) { m.close(); agir(req('POST', url, {acao: 'iniciar_analise'})); }});
        if (an && r.situacao === 'EM_ANALISE') bt.push({t: 'Aprovar análise', cls: 'primary', fn: function (m) { m.close(); var pend = $.grep(r.documentos, function (x) { return x.situacao !== 'RECEBIDO'; }), aviso = pend.length ? Swal.fire({customClass: CMSW, type: 'warning', icon: 'warning', title: 'Documentos pendentes', html: '<div class="cm-sw-txt">A análise pode ser aprovada, mas ainda faltam estes documentos:</div><div class="cm-sw-list">' + $.map(pend, function (x) { return '<div class="cm-sw-it"><i></i>' + esc(C.docsReserva[x.tipo] || x.tipo) + '</div>'; }).join('') + '</div>', confirmButtonText: 'Entendi, continuar'}) : $.Deferred().resolve(); $.when(aviso).then(function () { return pedirTexto('Aprovar análise cadastral', 'Parecer da análise', 10); }).then(function (j) { if (j) agir(req('POST', url, {acao: 'aprovar_analise', observacao: j}), false, function (r) { if (r && r.contrato_id) { abrirContrato(r.contrato_id); } }); }); }}, {t: 'Reprovar análise', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Reprovar análise cadastral', 'Parecer da análise', 10).then(function (j) { if (j) agir(req('POST', url, {acao: 'reprovar_analise', observacao: j})); }); }});
        if (an && viva) bt.push(r.bloqueia_liberacao == 1 ? {t: 'Restabelecer liberação automática', fn: function (m) { m.close(); agir(req('POST', url, {acao: 'liberar_liberacao'})); }} : {t: 'Bloquear liberação automática', fn: function (m) { m.close(); pedirTexto('Bloquear liberação automática', 'Motivo da exceção', 10).then(function (j) { if (j) agir(req('POST', url, {acao: 'bloquear_liberacao', motivo: j})); }); }});
        if (ed && viva) bt.push({t: 'Cancelar reserva', cls: 'danger', fn: function (m) { m.close(); formCancelarReserva(r); }});
        modal('Reserva ' + r.numero, corpo, {botoes: bt, reabrir: function () { abrirReserva(r.id); }});
    }
    function formSinal(r) {
        formModal('Sinal da reserva ' + r.numero, [{n: 'valor', l: 'Valor recebido (R$)', c: 'mid', t: 'money'}, {n: 'data_recebimento', l: 'Data', c: 'mid', t: 'date'}, {n: 'forma', l: 'Forma', c: 'mid', t: 'select', o: tiposO(C.formasSinal), vazio: false}, {n: 'documento', l: 'Comprovante / documento', c: 'half', max: 60}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}], {data_recebimento: S.d.hoje, forma: 'PIX', valor: r.sinal_previsto - r.sinal_recebido > 0 ? r.sinal_previsto - r.sinal_recebido : ''},
            function (x) { return req('POST', eu(S.id, '/reservas/' + r.id + '/acao'), $.extend({acao: 'sinal'}, x)); }, {sm: true, aviso: 'O sinal fica vinculado à reserva. A geração do recebível no financeiro acontece na etapa de contrato.'});
    }
    function formProrrogar(r) {
        formModal('Prorrogar reserva ' + r.numero, [{n: 'vencimento', l: 'Novo vencimento', c: 'half', t: 'date'}, {n: 'justificativa', l: 'Justificativa (obrigatória)', c: 'full', t: 'textarea', rows: 3}], {vencimento: datetimeLocal(48).slice(0, 10)}, function (x) { x.vencimento = x.vencimento ? x.vencimento + 'T' + (String(r.vencimento || '').replace(' ', 'T').slice(11, 16) || '23:59') : x.vencimento; return req('POST', eu(S.id, '/reservas/' + r.id + '/acao'), $.extend({acao: 'prorrogar'}, x)); }, {sm: true, aviso: 'O número de prorrogações é limitado; acima do limite só quem tem permissão de análise pode prorrogar.'});
    }
    function formCancelarReserva(r) {
        var campos = [{n: 'motivo', l: 'Motivo do cancelamento', c: 'full', t: 'textarea', rows: 3}];
        if (Number(r.sinal_recebido) > 0) campos.push({n: 'sinal_destino', l: 'Destino do sinal recebido (' + brl(r.sinal_recebido) + ')', c: 'half', t: 'select', o: tiposO(C.destinosSinal), vazio: false});
        formModal('Cancelar reserva ' + r.numero, campos, {}, function (x) { return req('POST', eu(S.id, '/reservas/' + r.id + '/acao'), $.extend({acao: 'cancelar'}, x)); }, {sm: true, ok: 'Cancelar reserva', cls: 'danger', aviso: 'A unidade volta a ficar disponível. A reserva e o histórico não são excluídos.'});
    }
    $(document).on('click', '[data-rdoc]', function () {
        var p = String($(this).data('rdoc')).split(':'), rid = p[0], tipo = p[1]; $('.tz-modal-bg').last().remove(); pilha.pop();
        formModal('Anexar: ' + (C.docsReserva[tipo] || tipo), [{n: 'arquivo', l: 'Arquivo (PDF, JPG ou PNG, até 10 MB)', c: 'full', t: 'file'}], {}, function (x, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); fd.append('tipo', tipo); return req('POST', eu(S.id, '/reservas/' + rid + '/documentos'), null, fd);
        }, {sm: true, ok: 'Enviar', aviso: 'O arquivo recebe um SHA-256. Se já houver arquivo, o anterior é preservado e a troca fica no histórico.'});
    });


    /* ------------------------------------------------------------------ ETAPA 4: contratos e recebiveis */
    var COR_CTR = {RASCUNHO: '', AGUARDANDO_ASSINATURA: 'orange', ATIVO: 'green', CANCELADO: 'red'};
    function tContratos() {
        var d = S.d, ed = can('contratar'), k = d.kpis;
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-bottom:12px"><div><span>Contratos ativos</span><b>' + (k.contratos_ativos || 0) + '</b></div><div><span>Aguardando assinatura</span><b>' + (k.contratos_aguardando || 0) + '</b></div><div><span>A receber (total)</span><b>' + brl(k.receber_total || 0) + '</b></div><div><span>A receber em 30 dias</span><b>' + brl(k.receber_30d || 0) + '</b></div></div>';
        return h + sec('Contratos', (P('consultar_legado') ? btn('data-cleg="1"', 'Cadastro antigo', 'sm', 'fa-history') : '') + (P('precificar') ? btn('data-cmod="1"', 'Modelo da minuta', 'sm', 'fa-file-alt') : '') + (ed ? btn('data-ctr="novo"', 'Novo contrato', 'primary sm', 'fa-file-signature') : '')) + filtroContratos() + tabela(['Contrato', 'Unidade', 'Compradores', 'Preço', 'Proposta / reserva', 'Assinaturas', 'Situação', ''], $.map(d.contratos, function (c) {
            var ass = $.grep(c.assinaturas, function (a) { return a.situacao === 'ASSINADO'; }).length, leg = c.origem === 'LEGADO';
            return '<tr data-cid="' + c.id + '"' + (ctrOk(c) ? '' : ' style="display:none"') + '><td><b>' + esc(c.numero) + '</b></td><td>' + esc(c.unidade_numero) + (leg && c.quadro_resumo && c.quadro_resumo.unidades_do_grupo && c.quadro_resumo.unidades_do_grupo.length > 1 ? '<div class="tz-sub">' + esc(c.quadro_resumo.unidades_do_grupo.join(' + ')) + '</div>' : '') + '</td><td>' + esc($.map($.grep(c.partes, function (x) { return x.papel === 'COMPRADOR'; }), function (x) { return x.nome; }).join(', ')) + '</td><td class="tz-nw">' + brl(c.preco) + '</td><td>' + (leg ? badge('Cadastro antigo', 'blue') + '<div class="tz-sub">reserva ' + esc(c.leg_reserva_id) + '</div>' : esc(c.proposta_numero) + '<div class="tz-sub">' + esc(c.reserva_numero) + '</div>') + '</td><td>' + (leg ? '—' : ass + '/' + c.assinaturas.length) + '</td><td>' + badge(C.situacoesContrato[c.situacao], COR_CTR[c.situacao]) + nfeSituacao(c) + '</td><td class="tz-nw tz-r"><div class="com-acoes cm-acl">' + nfeBotao(c) + $.map(acoesContrato(c, true), function (y) { return (y.id === 'cancelar' || y.id === 'enviar' || y.id === 'ativar' ? '<span class="cm-sep"></span>' : '') + ib('data-cacao="' + y.id + ':' + c.id + '"', y.t, y.ic, y.cls); }).join('') + btn('data-ctr="ver:' + c.id + '"', 'Abrir', 'sm cm-abrir') + '</div></td></tr>';
        }), 'Nenhum contrato. Uma reserva com análise cadastral aprovada pode virar contrato.') + '<div id="cfVazio" class="tz-sub" style="padding:12px;' + (!d.contratos.length || $.grep(d.contratos, ctrOk).length ? 'display:none' : '') + '">Nenhum contrato com esses filtros.</div>';
    }
    /* filtro da lista de contratos: na própria tela (sem recarregar); botões da mesma linha somam (ou), linhas diferentes se combinam (e) */
    S.fc = S.fc || {q: '', sit: [], nfe: [], ori: []};
    function semAcento(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    function nfeDe(c) { if (c.situacao !== 'ATIVO') return ''; return c.nfe ? c.nfe.situacao : 'EMITIR'; }
    function ctrOk(c) {
        var f = S.fc;
        if (f.sit.length && f.sit.indexOf(c.situacao) < 0) return false;
        if (f.nfe.length && f.nfe.indexOf(nfeDe(c)) < 0) return false;
        if (f.ori.length && f.ori.indexOf(c.origem === 'LEGADO' ? 'LEGADO' : 'NOVO') < 0) return false;
        if (f.q) {
            var h = semAcento([c.numero, c.unidade_numero, c.proposta_numero, c.reserva_numero, $.map(c.partes || [], function (x) { return x.nome + ' ' + (x.cpf_cnpj || ''); }).join(' '), c.quadro_resumo && c.quadro_resumo.unidades_do_grupo ? c.quadro_resumo.unidades_do_grupo.join(' ') : ''].join(' '));
            var ok = true; $.each(semAcento(f.q).split(/\s+/), function (i, t) { if (t && h.indexOf(t) < 0) { ok = false; return false; } });
            if (!ok) return false;
        }
        return true;
    }
    function filtroContratos() {
        var cs = S.d.contratos || []; if (cs.length < 2) return '';
        var f = S.fc, conta = function (fn) { return $.grep(cs, fn).length; };
        // um filtro só aparece quando tem o que escolher (2 opções ou mais com contratos)
        function filtro(grp, rotulo, lista) {
            var ops = $.grep(lista, function (x) { return x[2] > 0 || f[grp].indexOf(x[0]) >= 0; });
            if (ops.length < 2 && !f[grp].length) return '';
            return '<select class="tz-sel sem-chosen cf-sel' + (f[grp].length ? ' on' : '') + '" data-cfs="' + grp + '"><option value="">' + esc(rotulo) + ': todos</option>' + $.map(ops, function (x) { return '<option value="' + esc(x[0]) + '"' + (f[grp][0] === x[0] ? ' selected' : '') + '>' + esc(x[1]) + ' (' + x[2] + ')</option>'; }).join('') + '</select>';
        }
        var sit = $.map(C.situacoesContrato, function (nome, k) { return [[k, nome, conta(function (c) { return c.situacao === k; })]]; });
        var h = filtro('sit', 'Situação', sit);
        if (C.nfeabi) {
            var nf = [['EMITIR', 'NF-e a emitir'], ['RASCUNHO', 'NF-e em rascunho'], ['ENVIADA', 'NF-e enviada'], ['AUTORIZADA', 'NF-e autorizada'], ['CANCELADA', 'NF-e cancelada']];
            h += filtro('nfe', 'NF-e ABI', $.map(nf, function (x) { return [[x[0], x[1], conta(function (c) { return nfeDe(c) === x[0]; })]]; }));
        }
        var nLeg = conta(function (c) { return c.origem === 'LEGADO'; });
        h += filtro('ori', 'Origem', [['NOVO', 'Contratos novos', cs.length - nLeg], ['LEGADO', 'Cadastro antigo', nLeg]]);
        var ativo = f.q || f.sit.length || f.nfe.length || f.ori.length;
        return '<div class="cf"><div class="cf-busca"><i class="fas fa-search"></i><input class="tz-in" id="cfBusca" placeholder="Buscar contrato, unidade ou comprador" value="' + esc(f.q) + '" autocomplete="off"></div>' + h + '<span class="tz-sub cf-cont" id="cfCont">' + $.grep(cs, ctrOk).length + ' de ' + cs.length + '</span><button type="button" class="tz-btn sm cf-limpar" data-cf="limpar"' + (ativo ? '' : ' style="display:none"') + '><i class="fas fa-times"></i> Limpar</button></div>';
    }
    function aplicarFiltroContratos() {
        var tot = 0, vis = 0, f = S.fc;
        $('#comAba tr[data-cid]').each(function () { var c = sel1(S.d.contratos, $(this).data('cid')), ok = !c || ctrOk(c); tot++; if (ok) vis++; $(this).toggle(ok); });
        $('#cfVazio').toggle(tot > 0 && vis === 0);
        $('#cfCont').text(vis + ' de ' + tot); $('[data-cf="limpar"]').toggle(!!(f.q || f.sit.length || f.nfe.length || f.ori.length));
    }
    $(document).on('input', '#cfBusca', function () { S.fc.q = $.trim($(this).val()); aplicarFiltroContratos(); });
    $(document).on('change', '[data-cfs]', function () { var v = $(this).val(); S.fc[$(this).data('cfs')] = v ? [v] : []; $(this).toggleClass('on', !!v); aplicarFiltroContratos(); });
    $(document).on('click', '[data-cf="limpar"]', function () { S.fc = {q: '', sit: [], nfe: [], ori: []}; refaz(); });
    /* NF-e ABI do contrato ativo: emitida na própria tela, num modal com a emissão (tela /nfeabi/contrato/{id}) */
    var NFE_SIT = {RASCUNHO: ['NF-e em rascunho', 'orange'], ENVIADA: ['NF-e enviada', 'orange'], AUTORIZADA: ['NF-e autorizada', 'green'], CANCELANDO: ['NF-e cancelando', 'orange'], CANCELADA: ['NF-e cancelada', 'red']};
    function nfeSituacao(c) {
        if (!C.nfeabi || c.situacao !== 'ATIVO') return '';
        var n = c.nfe, s = n ? NFE_SIT[n.situacao] || [n.situacao, ''] : ['NF-e a emitir', 'orange'];
        return '<div class="tz-sub cm-nfe-sit cm-nfe-' + (s[1] || 'x') + '">' + esc(s[0]) + (n && n.situacao !== 'CANCELADA' ? ' · nº ' + n.numero : '') + '</div>';
    }
    function nfeBotao(c) {
        if (!C.nfeabi || c.situacao !== 'ATIVO') return '';
        var n = c.nfe, emitir = !n || n.situacao === 'CANCELADA' || n.situacao === 'RASCUNHO';
        if (n && n.legado) return '<span class="tz-sub" title="Nota emitida pela reserva do cadastro antigo (tela NF-e ABI). Não emita de novo pelo contrato.">NF-e da reserva antiga</span><span class="cm-sep"></span>';   // contrato gerado do cadastro antigo
        return ib('data-cnfe="' + c.id + '"', emitir ? 'Emitir NF-e ABI' : 'NF-e ABI nº ' + n.numero + ' (DANFE, XML e recebimentos)', 'nfe', emitir ? 'cm-nfe-emitir' : 'cm-nfe-ok') + '<span class="cm-sep"></span>';
    }
    $(document).on('click', '[data-cnfe]', function (e) {
        e.stopPropagation(); var c = sel1(S.d.contratos, $(this).data('cnfe')); if (!c || !C.nfeabi) return;
        var m = modal('NF-e ABI — ' + c.numero + ' · unidade ' + c.unidade_numero, '<div class="cm-nfe-carregando"><i class="fas fa-circle-notch fa-spin"></i> Abrindo a nota...</div><iframe title="NF-e ABI do contrato"></iframe>',
            {cls: 'cm-nfe', aoFechar: function () { carregar(S.id); }});
        m.$el.find('iframe').on('load', function () { m.$el.find('.cm-nfe-carregando').remove(); }).attr('src', C.nfeabi + '/' + c.id);
    });
    $(document).on('click', '[data-ctr]', function () { var p = String($(this).data('ctr')).split(':'); if (p[0] === 'novo') formContrato(); else abrirContrato(Number(p[1])); });

    /* ------------------------------------------------------------------ contratos da base histórica (cadastro antigo) */
    var COR_LEGV = {PRONTA: 'blue', PENDENTE: 'orange', GERADA: 'green'}, NOME_LEGV = {PRONTA: 'Pronta', PENDENTE: 'Pendente', GERADA: 'Gerada'};
    function carregandoLeg(t) { Swal.fire({customClass: CMSW, title: t, allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }}); }
    function fecharModalLeg() { if ($('.tz-modal-bg').last().find('#legTab').length) { $('.tz-modal-bg').last().remove(); pilha.pop(); } }
    function abrirContratosLegado() {
        carregandoLeg('Lendo as vendas do cadastro antigo...');
        req('GET', eu(S.id, '/legado/contratos')).then(function (r) { Swal.close(); telaContratosLegado(r.analise, r.pode_gerar); }, function (xhr) { Swal.close(); erro(xhr); });
    }
    function telaContratosLegado(a, pode) {
        var t = a.totais, f = S.legFiltro || (S.legFiltro = {PRONTA: true, PENDENTE: true, GERADA: false}), podeGerar = pode && a.preparado && aberto();
        function linhas() {
            var q = semAcento($('#legBusca').val() || '').trim();
            return $.map($.grep(a.vendas, function (v) { return f[v.status] && (!q || semAcento(v.unidades.join(' ') + ' ' + $.map(v.clientes, function (c) { return c.nome || ''; }).join(' ')).indexOf(q) >= 0); }), function (v) {
                var nomes = $.map(v.clientes, function (c) { return c.nome || ('cliente ' + c.cod); }).join(', ');
                var pend = v.pendencias.length ? '<ul style="margin:0;padding-left:15px">' + $.map(v.pendencias, function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>' : '';
                var av = v.avisos.length ? '<div class="tz-sub" title="' + esc(v.avisos.join('\n')) + '" style="cursor:help">⚠ ' + esc(v.avisos.length > 1 ? v.avisos.length + ' avisos (passe o mouse)' : v.avisos[0]) + '</div>' : '';
                var acao = v.status === 'GERADA' ? (podeGerar ? btn('data-legdesf="' + v.contrato.id + ':' + esc(v.contrato.numero) + '"', 'Desfazer', 'sm') : '')
                    : (v.status === 'PRONTA' && podeGerar ? btn('data-leggera="' + v.reserva_id + '"', 'Gerar', 'sm primary')
                    : (v.falta_valor && v.pendencias.length === 1 && podeGerar ? btn('data-legperm="' + v.reserva_id + ':' + (v.valor_sugerido || '') + ':' + esc(v.unidades.join(' + ')) + '"', 'Informar permuta', 'sm primary') : ''));
                if (v.modo === 'PERMUTA') av = '<div>' + badge('100% permuta', 'blue') + '</div>' + av;
                var tipos = $.map(Object.keys(v.tipos || {}), function (k) { return (C.tiposParcela[k] || k) + ' ' + v.tipos[k]; }).join(' · ');
                return '<tr><td><b>' + esc(v.unidades.join(' + ')) + '</b><div class="tz-sub">reserva ' + v.reserva_id + '</div></td><td>' + esc(nomes || '—') + '<div class="tz-sub">' + (v.data_venda ? 'vendida em ' + fmtData(v.data_venda) : 'sem data de venda') + '</div></td><td class="tz-nw">' + brl(v.preco) + '</td>' +
                    '<td class="tz-nw" title="' + esc(tipos) + '">' + v.titulos + ' · ' + brl(v.soma_titulos) + '<div class="tz-sub">' + v.pagos + ' pago(s) · ' + brl(v.recebido) + '</div></td>' +
                    '<td>' + badge(NOME_LEGV[v.status], COR_LEGV[v.status]) + (v.contrato ? '<div class="tz-sub">' + esc(v.contrato.numero) + '</div>' + (v.contrato.origem_mudou ? badge('origem mudou', 'red') : '') : '') + '</td><td style="max-width:420px">' + pend + av + '</td><td class="tz-ib">' + acao + '</td></tr>';
            });
        }
        function desenhar() {
            $('#legTab').html(tabela(['Unidade', 'Comprador', 'Valor negociado', 'Títulos no financeiro', 'Situação', 'Motivo / avisos', ''], linhas(), 'Nenhuma venda neste filtro.'));
            $('[data-legf]').each(function () { $(this).toggleClass('primary', !!f[$(this).data('legf')]); });
        }
        var chip = function (k, n) { return '<button type="button" class="tz-btn sm' + (f[k] ? ' primary' : '') + '" data-legf="' + k + '">' + NOME_LEGV[k] + 's <b>' + n + '</b></button>'; };
        var corpo = '<div style="font-size:12px"><div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-bottom:10px"><div><span>Vendas no cadastro antigo</span><b>' + t.vendas + '</b></div><div><span>Prontas para gerar</span><b>' + t.prontas + '</b><small class="tz-sub">' + brl(t.valor_prontas) + '</small></div><div><span>Pendentes de correção</span><b>' + t.pendentes + '</b><small class="tz-sub">' + brl(t.valor_pendentes) + '</small></div><div><span>Já geradas</span><b>' + t.geradas + '</b><small class="tz-sub">' + brl(t.valor_geradas) + '</small></div></div>' +
            (a.preparado ? '' : '<div class="tz-alert">A base ainda não está preparada para gerar (migration 2027_01_19_100000). A simulação funciona normalmente.</div>') +
            (a.observacoes.length ? '<div class="tz-sub" style="margin-bottom:8px">' + $.map(a.observacoes, function (o) { return 'Obs.: ' + esc(o); }).join('<br>') + '</div>' : '') +
            '<div style="display:flex;gap:6px;align-items:center;margin-bottom:8px;flex-wrap:wrap">' + chip('PRONTA', t.prontas) + chip('PENDENTE', t.pendentes) + chip('GERADA', t.geradas) +
            '<input type="search" id="legBusca" class="tz-in" placeholder="Buscar unidade ou comprador" style="max-width:260px;margin-left:auto;height:30px">' + ib('data-leginfo="1"', 'Como funciona', 'info') + '</div>' +
            '<div id="legTab"></div></div>';
        var bts = [{t: 'Fechar', fn: function (m) { m.close(); }}, {t: 'Conferir gerados', fn: function () { conferirLegado(); }}];
        if (podeGerar && t.prontas) bts.push({t: 'Gerar ' + t.prontas + ' contrato(s) pronto(s)', cls: 'primary', fn: function (m) {
            confirmar('Gerar contratos do cadastro antigo', 'Gera ' + t.prontas + ' contrato(s) ativo(s), somando ' + brl(t.valor_prontas) + ', ligados aos títulos que o financeiro já tem. O cadastro antigo e o financeiro antigo não são alterados. Cada contrato pode ser desfeito enquanto não tiver movimento no novo processo.', 'Gerar').then(function (s) { if (s) { m.close(); gerarLegado([]); } });
        }});
        var m = modal('Contratos do cadastro antigo — ' + a.empreendimento.nome, corpo, {botoes: bts});
        desenhar();
        m.$el.on('click', '[data-legf]', function () { var k = $(this).data('legf'); f[k] = !f[k]; desenhar(); });
        m.$el.on('input', '#legBusca', desenhar);
    }
    function gerarLegado(ids, valores) {
        agir(req('POST', eu(S.id, '/legado/contratos/gerar'), {reservas: ids, valores: valores || {}}), true, function (r) {
            var fim = r.falhas && r.falhas.length ? erro([r.message].concat($.map(r.falhas, function (x) { return x.unidades + ': ' + x.motivo; }))) : ok(r.message);
            fim.then(function () { abrirContratosLegado(); });
        });
    }
    function conferirLegado() {
        carregandoLeg('Conferindo os contratos gerados...');
        req('GET', eu(S.id, '/legado/contratos/conferir')).then(function (r) {
            Swal.close();
            var cor = {ERRO: 'red', AVISO: 'orange', INFO: 'blue'};
            modal('Conferência dos contratos do cadastro antigo', '<div style="font-size:12px"><div class="tz-sub" style="margin-bottom:8px">' + r.contratos + ' contrato(s) do cadastro antigo conferido(s) contra a venda antiga, os títulos do financeiro e o Contas a Receber.</div>' +
                tabela(['Nível', 'Contrato', 'O que foi encontrado'], $.map(r.itens, function (i) { return '<tr><td>' + badge(i.nivel, cor[i.nivel]) + '</td><td class="tz-nw">' + esc(i.contrato) + '</td><td>' + esc(i.mensagem) + '</td></tr>'; })) + '</div>', {botoes: [{t: 'Fechar', fn: function (mm) { mm.close(); }}]});
        }, function (xhr) { Swal.close(); erro(xhr); });
    }
    $(document).on('click', '[data-cleg]', function () { abrirContratosLegado(); });
    $(document).on('click', '[data-leggera]', function () {
        var rid = Number($(this).data('leggera'));
        confirmar('Gerar este contrato', 'Gera o contrato ativo desta venda, ligado aos títulos que o financeiro já tem. Nada do cadastro antigo é alterado.', 'Gerar').then(function (s) { if (s) { fecharModalLeg(); gerarLegado([rid]); } });
    });
    /** Venda sem títulos e sem valor no cadastro antigo: o contrato sai 100% em permuta pelo valor informado aqui (sugestão: tabela publicada). */
    $(document).on('click', '[data-legperm]', function () {
        var p = String($(this).data('legperm')).split(':'), rid = Number(p[0]), sug = Number(p[1]) || 0, un = p.slice(2).join(':');
        Swal.fire({customClass: CMSW, title: 'Permuta — unidade ' + un, html: '<div style="text-align:left;font-size:13px">A venda não tem títulos nem valor no cadastro antigo. O contrato sai com <b>uma parcela de permuta (100%)</b>, já quitada, pelo valor abaixo.' + (sug ? '<br><span class="tz-sub">Sugestão: preço da tabela publicada (' + brl(sug) + ').</span>' : '') + '</div>',
            input: 'text', inputValue: sug ? dec(sug) : '', inputPlaceholder: 'Valor da permuta (R$)', showCancelButton: true, confirmButtonText: 'Gerar contrato', cancelButtonText: 'Cancelar',
            inputValidator: function (v) { var n = Number(String(v || '').replace(/\./g, '').replace(',', '.')); return !(n > 0) ? 'Informe um valor maior que zero.' : null; }
        }).then(function (r) {
            var v = r && (r.value || r.isConfirmed) && r.value ? Number(String(r.value).replace(/\./g, '').replace(',', '.')) : 0;
            if (!(v > 0)) return;
            var val = {}; val[rid] = v.toFixed(2); fecharModalLeg(); gerarLegado([rid], val);
        });
    });
    $(document).on('click', '[data-legdesf]', function () {
        var p = String($(this).data('legdesf')).split(':'), cid = Number(p[0]);
        pedirTexto('Desfazer o contrato ' + p[1], 'Por que desfazer? (ex.: corrigir os títulos no cadastro antigo e gerar de novo)', 10).then(function (j) {
            if (!j) return; fecharModalLeg();
            agir(req('POST', eu(S.id, '/legado/contratos/' + cid + '/desfazer'), {motivo: j}), true, function (r) { ok(r.message).then(function () { abrirContratosLegado(); }); });
        });
    });
    $(document).on('click', '[data-leginfo]', function () {
        Swal.fire({customClass: CMSW, title: 'Como funciona', width: 640, confirmButtonText: 'Entendi', html: '<div style="text-align:left;font-size:13px;line-height:1.5">' +
            '<p>Cada venda do cadastro antigo deste empreendimento vira um <b>contrato ativo</b> no novo processo, com uma parcela para cada título que o financeiro já tem (vencimento, valor e baixa do próprio título).</p>' +
            '<p><b>Pronta</b>: unidade existe na Estruturação e está disponível, tem comprador, e os títulos fecham com o valor negociado (diferença de até R$ 1,00).</p>' +
            '<p><b>Pendente</b>: algo precisa ser corrigido na origem (o motivo aparece na linha). Corrija no cadastro antigo ou na Estruturação e abra esta janela de novo.</p>' +
            '<p>Títulos do mesmo cliente sem ligação com a reserva só entram quando fecham a diferença exatamente.</p>' +
            '<p>Nada do cadastro antigo nem do financeiro antigo é alterado. Gerar de novo não duplica. <b>Desfazer</b> só é aceito enquanto o contrato não tiver renegociação, reajuste, permuta, comissão ou baixa no Contas a Receber.</p>' +
            '<p>Depois de gerar, use <b>Conferir gerados</b>. Baixas feitas no financeiro depois da geração entram pela Carteira (Sincronizar baixas).</p></div>'});
    });
    function checksComplementos(sel) {
        var livres = $.grep(S.d.complementos, function (x) { return x.situacao === 'DISPONIVEL' || sel.indexOf(Number(x.id)) >= 0; });
        return livres.length ? '<div class="tz-perm" id="comCompl">' + $.map(livres, function (x) { return '<label><input type="checkbox" value="' + x.id + '"' + (sel.indexOf(Number(x.id)) >= 0 ? ' checked' : '') + '> ' + esc(C.tiposComplemento[x.tipo] + ' ' + x.codigo + (x.descricao ? ' — ' + x.descricao : '')) + '</label>'; }).join('') + '</div>' : '<div class="tz-sub">Nenhuma vaga ou depósito disponível.</div>';
    }
    function formContrato() {
        var d = S.d, usadas = $.map(d.contratos, function (c) { return Number(c.reserva_id); });
        var aptas = $.grep(d.reservas, function (r) { return r.situacao === 'APROVADA' && r.proposta_id && usadas.indexOf(Number(r.id)) < 0; });
        var leads = $.map(d.crm.leads, function (l) { return {id: l.id, nome: l.nome}; });
        var m = formModal('Novo contrato', [{n: 'reserva_id', l: 'Reserva aprovada', c: 'full', t: 'select', o: $.map(aptas, function (r) { return {id: r.id, nome: r.numero + ' — unidade ' + r.unidade_numero + ' — ' + (r.comprador || '') + ' — ' + brl(r.preco_proposto)}; }), vazio: false}, {n: 'evento_transicao', l: 'Evento que encerra o reajuste até as chaves', c: 'half', t: 'select', o: tiposO(C.eventosTransicao), vazio: false},
            {n: 'parte_lead', l: 'Cônjuge / procurador (opcional)', c: 'half', t: 'select', o: leads}, {n: 'parte_papel', l: 'Papel', c: 'mid', t: 'select', o: tiposO(C.papeis), vazio: false}, {n: 'garantias', l: 'Garantias', c: 'full', t: 'textarea', rows: 2}], {evento_transicao: 'ENTREGA_CHAVES', parte_papel: 'CONJUGE'},
            function (x, mm) { x.complementos_ids = mm.$el.find('#comCompl input:checked').map(function () { return this.value; }).get(); if (x.parte_lead) x.partes = [{lead_id: x.parte_lead, papel: x.parte_papel}]; delete x.parte_lead; delete x.parte_papel; return req('POST', eu(S.id, '/contratos'), x); },
            {ok: 'Criar contrato', aviso: 'Confere a reserva, a proposta (hash), as alçadas e a unidade. O contrato nasce em rascunho; as parcelas são copiadas da proposta aprovada. A reserva por autorização (sem proposta) não pode virar contrato.', depois: function (r) { S.tab = 'contratos'; return carregar(S.id); }});
        m.$el.find('.tz-fg').append('<div class="tz-f full"><label>Vagas e depósitos incluídos</label>' + checksComplementos([]) + '</div>');
    }
    /** Ações do contrato conforme a situação e a permissão; usadas na janela do contrato e na lista. */
    function acoesContrato(c, daLista) {
        var ed = can('contratar'), at = P('ativar_contrato'), url = eu(S.id, '/contratos/' + c.id + '/acao'), l = [];
        if (Number(c.minuta_versao) > 0) l.push({id: 'imprimir', t: 'Imprimir minuta (PDF)', ic: 'print', run: function () { window.open(eu(S.id, '/contratos/' + c.id + '/minuta/' + c.minuta_versao) + '?t=' + Date.now(), '_blank', 'noopener'); }});
        if (ed && c.situacao === 'RASCUNHO') l.push(
            {id: 'garantias', t: 'Garantias e vagas', ic: 'shield', run: function () { formContratoAtualizar(c); }},
            {id: 'pagamento', t: 'Formas de pagamento', ic: 'money', run: function () { editarParcelasContrato(c); }},
            {id: 'minuta', t: 'Gerar minuta', ic: 'filePlus', run: function () {
                var w = window.open('', '_blank'), rq = req('POST', url, {acao: 'minuta'});   // abre já no clique (evita bloqueio de pop-up); recebe a minuta quando for gerada
                rq.then(function (r) { if (w && r && r.versao) { w.location.href = eu(S.id, '/contratos/' + c.id + '/minuta/' + r.versao) + '?t=' + Date.now(); } else if (w) { w.close(); } }, function () { if (w) { w.close(); } });
                agir(rq, true, function () { ok('Minuta gerada. Confira o texto na nova aba antes de enviar para assinatura.'); if (!daLista) { abrirContrato(c.id); } }); }},
            {id: 'ajustar', t: 'Ajustar minuta', ic: 'pen', run: function () { editarMinuta(c); }},
            {id: 'enviar', t: 'Enviar para assinatura', ic: 'send', cls: 'primary', run: function () { confirmar('Enviar para assinatura', 'O conteúdo (partes, parcelas, índices e minuta vigente) é congelado com SHA-256. Alterações só criando outro contrato.', 'Enviar').then(function (s) { if (s) agir(req('POST', url, {acao: 'enviar'})); }); }});
        if (ed && c.situacao === 'AGUARDANDO_ASSINATURA') l.push({id: 'reabrir', t: 'Cliente pediu alteração (voltar para edição)', ic: 'undo', run: function () { pedirTexto('Alterar contrato ' + c.numero, 'O que o cliente pediu para alterar?', 10).then(function (j) { if (j) agir(req('POST', url, {acao: 'reabrir', motivo: j})); }); }});
        if (ed && c.situacao === 'AGUARDANDO_ASSINATURA') l.push({id: 'assinar', t: 'Importar contrato assinado', ic: 'fileUp', cls: 'primary', run: function () { assinaturasContrato(c); }});
        if (at && c.situacao === 'AGUARDANDO_ASSINATURA') l.push({id: 'ativar', t: 'Ativar contrato', ic: 'check', cls: 'success', run: function () { confirmar('Ativar contrato ' + c.numero, 'Marca a unidade como vendida, vincula/cria o cliente no cadastro, gera os recebíveis (sem duplicar), a previsão de comissão e a auditoria, tudo em uma transação.', 'Ativar').then(function (s) { if (s) agir(req('POST', url, {acao: 'ativar'})); }); }});
        if (P('reajustar') && c.situacao === 'ATIVO' && !(S.d.reajuste && S.d.reajuste.eventos && S.d.reajuste.eventos[c.id])) l.push({id: 'chaves', t: 'Entrega das chaves', ic: 'home', run: function () { entregaChaves(c); }});
        if (ed && ['RASCUNHO', 'AGUARDANDO_ASSINATURA'].indexOf(c.situacao) >= 0) l.push({id: 'cancelar', t: 'Cancelar contrato', ic: 'x', cls: 'danger', run: function () { pedirTexto('Cancelar contrato ' + c.numero, 'Motivo do cancelamento', 10).then(function (j) { if (j) agir(req('POST', url, {acao: 'cancelar', motivo: j})); }); }});
        return l;
    }
    /** Entrega das chaves: informa a data efetiva, simula a atualização das parcelas abertas e confirma a conversão para o índice após as chaves. */
    function entregaChaves(c) {
        var url = eu(S.id, '/contratos/' + c.id + '/entrega-chaves');
        var m = modal('Entrega das chaves — ' + c.numero, '<div class="cm-chv"><div class="tz-alert">Na data da entrega, cada parcela em aberto é atualizada pelo <b>' + esc(c.indice_ate || 'índice até as chaves') + '</b> do mês e substituída por uma nova parcela, com o mesmo vencimento, corrigida dali em diante pelo <b>' + esc(c.indice_apos || 'índice após as chaves') + '</b>. O evento de transição do reajuste é registrado junto.</div>' +
            '<div class="tz-fg"><div class="tz-f mid"><label>Data efetiva da entrega</label><input type="date" class="tz-in" id="chvData" value="' + esc(S.d.hoje || '') + '" max="' + esc(S.d.hoje || '') + '"></div><div class="tz-f half"><label>Observação</label><input class="tz-in" id="chvObs" maxlength="255" placeholder="Ex.: Habite-se expedido; chaves entregues ao comprador"></div><div class="tz-f mid" style="display:flex;align-items:flex-end"><button type="button" class="tz-btn primary" id="chvSim">Simular</button></div></div>' +
            '<div id="chvRes" class="cm-chv-res"><div class="p3-vazio">Informe a data e clique em <b>Simular</b> para ver as parcelas atualizadas.</div></div></div>',
            {botoes: [{t: 'Fechar', fn: function (mm) { mm.close(); }}, {t: 'Confirmar entrega das chaves', cls: 'primary', fn: function (mm) {
                var d = mm.$el.find('#chvData').val(); if (!mm.$el.data('simulado') || mm.$el.data('simulado') !== d) { erro(['Simule com a data informada antes de confirmar.']); return; }
                confirmar('Confirmar entrega das chaves', 'As parcelas em aberto serão substituídas pelas novas, corrigidas por ' + (c.indice_apos || 'índice após as chaves') + '. Esta operação é única por contrato.', 'Confirmar').then(function (ok2) { if (!ok2) return; mm.close(); agir(req('POST', url, {acao: 'aplicar', data: d, observacao: mm.$el.find('#chvObs').val()})); });
            }}]});
        m.$el.on('click', '#chvSim', function () {
            var d = m.$el.find('#chvData').val(); if (!d) { erro(['Informe a data efetiva da entrega.']); return; }
            m.$el.find('#chvRes').html('<div class="p3-vazio">Calculando...</div>');
            req('POST', url, {acao: 'simular', data: d}).then(function (r) {
                m.$el.data('simulado', r.fator !== null ? d : '');
                var cab = '<div class="tz-mini" style="margin-top:12px"><div><span>' + esc(r.indice_ate) + ' base ' + esc(r.base) + '</span><b>' + (r.indice_base !== null && r.indice_base !== undefined ? dec(r.indice_base, 4) : '—') + '</b></div><div><span>' + esc(r.indice_ate) + ' em ' + esc(r.referencia) + '</span><b>' + (r.indice_aplicado !== null && r.indice_aplicado !== undefined ? dec(r.indice_aplicado, 4) : '—') + '</b></div><div><span>Fator</span><b>' + (r.fator !== null ? dec(r.fator, 6) : '—') + '</b></div><div><span>Saldo atualizado</span><b>' + brl(r.total_novo) + '</b></div></div>';
                if (r.fator === null) { m.$el.find('#chvRes').html(cab + '<div class="tz-alert" style="margin-top:10px">Falta o ' + esc(r.indice_ate) + ': ' + esc((r.faltam || []).join(', ')) + '. Cadastre o índice em Reajustes › Índices.</div>'); return; }
                m.$el.find('#chvRes').html(cab + tabela(['Nº', 'Tipo', 'Vencimento', 'Valor atual', 'Valor atualizado', 'Novo índice'], $.map(r.parcelas, function (p) { return '<tr><td>' + p.ordem + '</td><td>' + esc(C.tiposParcela[p.tipo] || p.tipo) + '</td><td>' + fmtData(p.vencimento) + '</td><td class="tz-nw">' + brl(p.valor_original) + '</td><td class="tz-nw"><b>' + brl(p.valor_novo) + '</b></td><td>' + esc(r.indice_apos) + '</td></tr>'; }), 'Nenhuma parcela em aberto para converter.') +
                    (r.fora.length ? '<div class="tz-sub" style="margin-top:8px">Ficam como estão (' + r.fora.length + '): ' + esc($.map(r.fora, function (x) { return 'nº ' + x.ordem + ' — ' + x.motivo; }).join('; ')) + '</div>' : ''));
            }, function (x) { m.$el.find('#chvRes').html(''); erro(x); });
        });
    }
    /** Assinaturas pela lista: importar o contrato assinado por todos (um PDF) ou registrar parte a parte. */
    function assinaturasContrato(c) {
        var pend = $.grep(c.assinaturas, function (a) { return a.situacao !== 'ASSINADO'; });
        var corpo = '<div class="cm-ass"><div class="cm-ass-imp"><div class="cm-ass-ic"><svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + SVGI.upload + '</svg></div><div><b>Importar contrato assinado</b><small>Anexe o PDF do contrato assinado por todas as partes. As assinaturas ficam registradas e o contrato pode ser ativado.</small></div></div>' +
            '<div class="tz-fg"><div class="tz-f mid"><label>Data da assinatura</label><input type="date" class="tz-in" id="assData" value="' + esc(S.d.hoje || '') + '" max="' + esc(S.d.hoje || '') + '"></div><div class="tz-f half"><label>Contrato assinado (PDF, até 20 MB)</label><input type="file" accept="application/pdf,.pdf" id="assArq"></div></div>' +
            '<div class="cm-ass-partes"><span>Assinam:</span>' + $.map(c.assinaturas, function (a) { return '<em>' + esc(a.nome) + ' <small>' + esc(a.papel === 'VENDEDORA' ? 'vendedora' : (C.papeis[a.papel] || a.papel).toLowerCase()) + '</small></em>'; }).join('') + '</div></div>';
        var m = modal('Contrato assinado — ' + c.numero, corpo, {botoes: [{t: 'Fechar', fn: function (mm) { mm.close(); }}, {t: 'Importar contrato assinado', cls: 'primary', fn: function (mm) {
            var f = mm.$el.find('#assArq')[0].files[0]; if (!f) { erro(['Selecione o PDF do contrato assinado.']); return; }
            var fd = new FormData(); fd.append('arquivo', f); fd.append('data', mm.$el.find('#assData').val());
            submeter(mm, req('POST', eu(S.id, '/contratos/' + c.id + '/assinaturas-todas'), null, fd));
        }}], reabrir: function () { var n = sel1(S.d.contratos, c.id); if (n && n.situacao === 'AGUARDANDO_ASSINATURA') assinaturasContrato(n); }});
        return m;
    }
    $(document).on('click', '[data-cacao]', function (e) {
        e.stopPropagation(); var x = String($(this).data('cacao')).split(':'), c = sel1(S.d.contratos, x[1]); if (!c || S.ocupado) return;
        var ac = $.grep(acoesContrato(c, true), function (y) { return y.id === x[0]; })[0]; if (ac) ac.run();
    });
    function abrirContrato(cid) {
        var c = sel1(S.d.contratos, cid); if (!c) return; var ed = can('contratar'), at = P('ativar_contrato'), q = c.quadro_resumo || {};
        var parc = {}; $.each(c.parcelas, function (i, p) { parc[p.tipo] = parc[p.tipo] || {n: 0, t: 0}; parc[p.tipo].n++; parc[p.tipo].t += Number(p.valor); });
        var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesContrato[c.situacao], COR_CTR[c.situacao]) + '</b></div><div><span>Preço</span><b>' + brl(c.preco) + '</b></div><div><span>Permuta</span><b>' + brl(c.permuta_valor) + '</b></div><div><span>Comissão prevista</span><b>' + (c.comissao ? brl(c.comissao.valor_previsto) : '—') + '</b></div></div>' +
            '<table class="tz-tbl" style="margin-top:10px"><tbody><tr><td>Unidade</td><td>' + esc(c.unidade_numero) + (q.complementos && q.complementos.length ? ' + ' + esc($.map(q.complementos, function (x) { return x.codigo; }).join(', ')) : '') + '</td><td>' + (c.origem === 'LEGADO' ? 'Origem</td><td>Cadastro antigo · reserva ' + esc(c.leg_reserva_id) + (q.unidades_do_grupo && q.unidades_do_grupo.length > 1 ? ' · unidades ' + esc(q.unidades_do_grupo.join(' + ')) : '') : 'Proposta · reserva</td><td>' + esc(c.proposta_numero) + ' · ' + esc(c.reserva_numero)) + '</td></tr><tr><td>Índices</td><td>' + esc((c.indice_ate || '—') + ' até o evento; ' + (c.indice_apos || '—') + ' + ' + dec(c.juros_apos_pct) + '% a.m. depois') + '</td><td>Evento de transição</td><td>' + esc(C.eventosTransicao[c.evento_transicao] || c.evento_transicao) + '</td></tr><tr><td>Partes</td><td colspan="3">' + esc($.map(c.partes, function (p) { return p.nome + ' (' + (C.papeis[p.papel] || p.papel).toLowerCase() + ')'; }).join(' · ') || '—') + '</td></tr><tr><td>Garantias</td><td colspan="3">' + esc(c.garantias || '—') + '</td></tr>' + (c.motivo ? '<tr><td>Motivo</td><td colspan="3">' + esc(c.motivo) + '</td></tr>' : '') + '</tbody></table>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Parcelas (' + (c.origem === 'LEGADO' ? 'títulos do financeiro antigo' : 'preservadas da proposta') + ')</h3>' + tabela(['Tipo', 'Quantidade', 'Total'], $.map(Object.keys(parc), function (t) { return '<tr><td>' + esc(C.tiposParcela[t] || t) + '</td><td>' + parc[t].n + '</td><td class="tz-nw">' + brl(parc[t].t) + '</td></tr>'; })) +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Assinaturas</h3>' + tabela(['Parte', 'Papel', 'Situação', 'Documento assinado', ''], $.map(c.assinaturas, function (a) { return '<tr><td>' + esc(a.nome) + '</td><td>' + esc(a.papel === 'VENDEDORA' ? 'Vendedora' : (C.papeis[a.papel] || a.papel)) + '</td><td>' + badge(a.situacao, a.situacao === 'ASSINADO' ? 'green' : 'orange') + (a.assinado_em ? '<div class="tz-sub">' + fmtData(a.assinado_em) + '</div>' : '') + '</td><td>' + (a.nome_arquivo ? '<a target="_blank" rel="noopener" href="' + eu(S.id, '/assinaturas/' + a.id + '/arquivo') + '">' + esc(a.nome_arquivo) + '</a> <span class="prj-hash">' + esc(String(a.hash_sha256).substr(0, 12)) + '…</span>' : '—') + '</td><td class="tz-ib">' + '' + '</td></tr>'; })) +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">' + (c.enviado_assinatura_em ? 'Versões da minuta (imutáveis)' : 'Minuta (rascunho — atualizada a cada mudança até o envio)') + '</h3>' + tabela(['Versão', 'Quando', 'Quem', 'SHA-256', ''], $.map(c.versoes, function (v) { return '<tr><td>V' + v.versao + (c.minuta_versao == v.versao ? ' ' + badge('vigente', 'blue') : '') + '</td><td>' + fmtDH(v.created_at) + '</td><td>' + esc(v.usuario || '') + '</td><td><span class="prj-hash">' + esc(String(v.hash_sha256).substr(0, 16)) + '…</span></td><td><a target="_blank" rel="noopener" href="' + eu(S.id, '/contratos/' + c.id + '/minuta/' + v.versao) + '?h=' + esc(String(v.hash_sha256).substr(0, 10)) + '">Abrir texto</a></td></tr>'; }), 'Nenhuma minuta gerada.');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}].concat($.map(acoesContrato(c, false), function (x) { return {t: x.t, cls: x.cls === 'success' ? 'primary' : x.cls, fn: function (m) { m.close(); x.run(); }}; }));
        modal('Contrato ' + c.numero, corpo, {botoes: bt, reabrir: function () { abrirContrato(c.id); }});
    }
    function formContratoAtualizar(c) {
        var atuais = c.complementos_ids ? JSON.parse(c.complementos_ids) : [], leads = $.map(S.d.crm.leads, function (l) { return {id: l.id, nome: l.nome}; });
        var m = formModal('Garantias e vagas — ' + c.numero, [{n: 'evento_transicao', l: 'Evento de transição', c: 'half', t: 'select', o: tiposO(C.eventosTransicao), vazio: false}, {n: 'parte_lead', l: 'Adicionar cônjuge / procurador', c: 'half', t: 'select', o: leads}, {n: 'parte_papel', l: 'Papel', c: 'mid', t: 'select', o: tiposO(C.papeis), vazio: false}, {n: 'garantias', l: 'Garantias', c: 'full', t: 'textarea', rows: 3}], {evento_transicao: c.evento_transicao, garantias: c.garantias, parte_papel: 'CONJUGE'},
            function (x, mm) { x.complementos_ids = mm.$el.find('#comCompl input:checked').map(function () { return this.value; }).get(); var ex = mm.$el.find('.comParte:checked').map(function () { return {lead_id: $(this).data('lead'), papel: $(this).data('papel')}; }).get(), total = $.grep(c.partes, function (p) { return p.papel !== 'COMPRADOR'; }).length; if (x.parte_lead || ex.length !== total) { x.partes = x.parte_lead ? ex.concat([{lead_id: x.parte_lead, papel: x.parte_papel}]) : ex; x.partes_alterar = 1; } delete x.parte_lead; delete x.parte_papel; return req('POST', eu(S.id, '/contratos/' + c.id + '/acao'), $.extend({acao: 'atualizar'}, x)); }, {aviso: 'Alterar partes refaz a lista de assinaturas. Depois de alterar, gere uma nova minuta.'});
        var outras = $.grep(c.partes, function (p) { return p.papel !== 'COMPRADOR'; });
        if (outras.length) { m.$el.find('[name=parte_lead]').closest('.tz-f').before('<div class="tz-f full"><label>Partes já incluídas (desmarque para remover)</label>' + $.map(outras, function (p) { return '<label style="display:block;font-weight:600;font-size:12px;text-transform:none;letter-spacing:0"><input type="checkbox" class="comParte" checked data-lead="' + p.lead_id + '" data-papel="' + esc(p.papel) + '"> ' + esc(p.nome) + ' — ' + esc(C.papeis[p.papel] || p.papel) + '</label>'; }).join('') + '</div>'); }
        m.$el.find('.tz-fg').append('<div class="tz-f full"><label>Vagas e depósitos incluídos</label>' + checksComplementos($.map(atuais, Number)) + '</div>');
    }
    $(document).on('click', '[data-assin]', function () {
        var aid = $(this).data('assin'), ctr = $.grep(S.d.contratos, function (k) { return $.grep(k.assinaturas, function (a) { return a.id == aid; }).length; })[0]; $('.tz-modal-bg').last().remove(); pilha.pop(); if (ctr) { var deAss = $(this).closest('.cm-ass').length > 0; S.retorno = function () { var n = sel1(S.d.contratos, ctr.id) || ctr; if (deAss && n.situacao === 'AGUARDANDO_ASSINATURA') assinaturasContrato(n); else abrirContrato(ctr.id); }; }
        formModal('Registrar assinatura', [{n: 'data', l: 'Data da assinatura', c: 'mid', t: 'date'}, {n: 'arquivo', l: 'Documento assinado (PDF, até 20 MB)', c: 'full', t: 'file'}], {data: S.d.hoje}, function (x, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Anexe o documento assinado em PDF.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); fd.append('data', x.data); return req('POST', eu(S.id, '/assinaturas/' + aid), null, fd);
        }, {sm: true, ok: 'Registrar', aviso: 'Nesta fase a assinatura é registrada manualmente: o PDF assinado recebe SHA-256 e não pode ser substituído.'});
    });
    function tRecebiveis() {
        var d = S.d;
        return sec('Recebíveis dos contratos', '') + '<div class="tz-sub" style="margin-bottom:8px">Gerados na ativação do contrato, uma vez por parcela. Os títulos vão para o financeiro (conta a receber); o sinal pago na reserva e a permuta não geram título.</div>' + tabela(['Vencimento', 'Contrato', 'Unidade', 'Parcela', 'Valor original', 'Recebido', 'Correção', 'Situação', 'Título'], $.map(d.recebiveis, function (r) {
            return '<tr><td class="tz-nw">' + (r.vencimento ? fmtData(r.vencimento) : '—') + '</td><td>' + esc(r.contrato_numero) + '</td><td>' + esc(r.unidade_numero) + '</td><td>' + esc(C.tiposParcela[r.tipo] || r.tipo) + ' ' + r.ordem + '</td><td class="tz-nw">' + brl(r.valor_original) + '</td><td class="tz-nw">' + brl(r.valor_recebido) + '</td><td>' + esc(r.indice || '—') + '</td><td>' + badge(C.situacoesRecebivel[r.situacao] || r.situacao, r.situacao === 'ABERTA' ? 'blue' : (r.situacao === 'RECEBIDA_NA_RESERVA' ? 'green' : '')) + '</td><td>' + (r.fluxo_n ? '#' + r.fluxo_n : '—') + '</td></tr>';
        }), 'Nenhum recebível. Ative um contrato para gerá-los.');
    }


    /* ------------------------------------------------------------------ ETAPA 5: indices e reajustes */
    function tReajustes() {
        var sub = S.sub.reaj || 'contratos';
        return '<div class="tz-chips">' + $.map([['contratos', 'Regras e eventos por contrato'], ['calculos', 'Reajustes calculados'], ['indices', 'Índices']], function (s) { return '<button type="button" class="tz-chip' + (sub === s[0] ? ' active' : '') + '" data-sub="reaj:' + s[0] + '">' + s[1] + '</button>'; }).join('') + '</div>' + ({contratos: rContratos, calculos: rCalculos, indices: rIndices}[sub] || rContratos)();
    }
    function ativos() { return $.grep(S.d.contratos, function (c) { return c.situacao === 'ATIVO'; }); }
    function regraVig(cid) { return $.grep(S.d.reajuste.regras, function (r) { return r.contrato_id == cid && r.situacao === 'VIGENTE'; })[0]; }
    function rContratos() {
        var d = S.d, ed = can('reajustar'), pend = d.reajuste_pendencias;
        var h = pend.length ? '<div class="tz-alert"><b>Índices pendentes / contratos sem regra:</b><br>' + $.map(pend, function (p) { return esc(p.contrato + ': ' + p.detalhe); }).join('<br>') + '</div>' : '';
        return h + '<div class="tz-alert">A troca de índice <b>não usa a data prevista da obra</b>: só o evento contratual efetivamente registrado (entrega das chaves, Habite-se...). Juros nunca são presumidos: a modalidade (simples ou composto) vem da regra e precisa da validação do Jurídico.</div>' + sec('Contratos ativos', '') +
            tabela(['Contrato', 'Unidade', 'Até o evento', 'Após o evento', 'Evento de transição', 'Jurídico', ''], $.map(ativos(), function (c) {
                var r = regraVig(c.id), ev = d.reajuste.eventos[c.id];
                return '<tr><td><b>' + esc(c.numero) + '</b></td><td>' + esc(c.unidade_numero) + '</td><td>' + (r ? esc((r.indice_ate || '—') + ' (base ' + (r.competencia_base || '—') + ', ' + (C.periodicidadesReajuste[r.periodicidade] || r.periodicidade).toLowerCase() + ', defasagem ' + r.defasagem_meses + ')') + '<div class="tz-sub">v' + r.versao + '</div>' : badge('Sem regra', 'red')) + '</td><td>' + (r ? esc((r.indice_apos || '—') + (Number(r.juros_pct) > 0 ? ' + ' + dec(r.juros_pct, 4) + '% (' + (C.modalidadesJuros[r.juros_modalidade] || '?') + ')' : '')) : '—') + '</td><td>' + (ev ? badge(fmtData(ev.data_evento), 'green') + '<div class="tz-sub">' + esc(C.eventosTransicao[ev.evento] || ev.evento) + '</div>' : esc(C.eventosTransicao[c.evento_transicao]) + '<div class="tz-sub">aguardando evento</div>') + '</td><td>' + (r ? (r.validada_juridico == 1 ? badge('Validada', 'green') : badge('Pendente', 'orange')) : '—') + '</td><td class="tz-ib">' +
                    (ed ? btn('data-rj="regra:' + c.id + '"', r ? 'Nova versão da regra' : 'Definir regra', 'sm primary') + (r ? btn('data-rj="evento:' + c.id + '"', 'Registrar evento') : '') : '') + (r && P('validar_juridico') && r.validada_juridico != 1 ? btn('data-rj="validar:' + c.id + '"', 'Validar (Jurídico)') : '') + (r ? btn('data-rj="calcular:' + c.id + '"', 'Calcular reajuste') : '') + '</td></tr>';
            }), 'Nenhum contrato ativo.');
    }
    $(document).on('click', '[data-rj]', function () {
        var p = String($(this).data('rj')).split(':'), a = p[0], c = sel1(S.d.contratos, p[1]);
        if (a === 'regra') formRegra(c); else if (a === 'evento') formEvento(c); else if (a === 'calcular') abrirCalculo(c);
        else if (a === 'validar') confirmar('Validar regra de reajuste', 'Confirma que os juros e a modalidade (' + (C.modalidadesJuros[regraVig(c.id).juros_modalidade] || 'sem juros') + ') conferem com o contrato?', 'Validar').then(function (s) { if (s) agir(req('POST', eu(S.id, '/contratos/' + c.id + '/reajuste/validar'))); });
    });
    function formRegra(c) {
        var r = regraVig(c.id), idx = $.map($.grep(S.d.indices, function (i) { return i.ativo == 1; }), function (i) { return i.codigo; });
        var v = r ? $.extend({}, r) : {indice_ate: c.indice_ate !== 'Sem correção' ? c.indice_ate : '', competencia_base: (c.created_at || S.d.hoje).substr(0, 7), periodicidade: 'MENSAL', defasagem_meses: 0, dia_aplicacao: 1, proporcionalidade: 'NENHUMA', arredondamento: 'CENTAVOS', indice_pendente: 'BLOQUEAR', indice_apos: c.indice_apos !== 'Sem correção' ? c.indice_apos : '', juros_pct: c.juros_apos_pct, juros_base: 'MENSAL', saldo_sujeito: 'PARCELAS_ABRANGIDAS', defasagem2_meses: 0, multa_pct: 0, mora_pct_mes: 0};
        formModal((r ? 'Nova versão da regra — ' : 'Regra de reajuste — ') + c.numero, [{sep: 'Até o evento de transição'}, {n: 'indice_ate', l: 'Índice', c: 'mid', t: 'select', o: idx}, {n: 'competencia_base', l: 'Competência-base', c: 'mid', max: 7, ph: 'AAAA-MM'}, {n: 'data_base', l: 'Data-base', c: 'mid', t: 'date'}, {n: 'periodicidade', l: 'Periodicidade', c: 'mid', t: 'select', o: tiposO(C.periodicidadesReajuste), vazio: false}, {n: 'defasagem_meses', l: 'Defasagem (meses)', c: 'code', t: 'num'}, {n: 'dia_aplicacao', l: 'Dia', c: 'code', t: 'num'},
            {n: 'proporcionalidade', l: 'Proporcionalidade', c: 'mid', t: 'select', o: tiposO(C.proporcionalidades), vazio: false}, {n: 'arredondamento', l: 'Arredondamento', c: 'mid', t: 'select', o: tiposO(C.arredondamentos), vazio: false}, {n: 'indice_pendente', l: 'Índice ainda não publicado', c: 'half', t: 'select', o: tiposO(C.tratamentosPendente), vazio: false},
            {sep: 'Após o evento de transição'}, {n: 'indice_apos', l: 'Índice', c: 'mid', t: 'select', o: idx}, {n: 'defasagem2_meses', l: 'Defasagem (meses)', c: 'code', t: 'num'}, {n: 'juros_pct', l: 'Juros adicionais (%)', c: 'code', t: 'money'}, {n: 'juros_base', l: 'Taxa', c: 'mid', t: 'select', o: tiposO(C.basesJuros), vazio: false}, {n: 'juros_modalidade', l: 'Modalidade dos juros', c: 'mid', t: 'select', o: tiposO(C.modalidadesJuros)}, {n: 'saldo_sujeito', l: 'Saldo sujeito', c: 'half', t: 'select', o: tiposO(C.saldosSujeitos), vazio: false},
            {n: 'multa_pct', l: 'Multa (%)', c: 'code', t: 'money'}, {n: 'mora_pct_mes', l: 'Mora (% a.m.)', c: 'code', t: 'money'}, {n: 'justificativa', l: r ? 'Justificativa da nova versão' : 'Observação', c: 'full', max: 255}], v, function (x) { return req('POST', eu(S.id, '/contratos/' + c.id + '/reajuste/regra'), x); },
            {aviso: 'Juros sem modalidade são recusados (não se presume capitalização). Toda nova versão volta a exigir a validação do Jurídico.'});
    }
    function formEvento(c) {
        var ev = S.d.reajuste.eventos[c.id];
        formModal('Evento de transição — ' + c.numero, [{n: 'evento', l: 'Evento contratado', c: 'half', t: 'select', o: [{id: c.evento_transicao, nome: C.eventosTransicao[c.evento_transicao]}], vazio: false}, {n: 'data_evento', l: 'Data efetiva do evento', c: 'mid', t: 'date'}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}].concat(ev ? [{n: 'justificativa', l: 'Justificativa da correção', c: 'full', max: 255}] : []), ev || {evento: c.evento_transicao},
            function (x) { return req('POST', eu(S.id, '/contratos/' + c.id + '/reajuste/evento'), x); }, {sm: true, aviso: 'Use a data em que o evento realmente ocorreu (não a prevista da obra). As parcelas que vencem a partir dela passam à segunda fase.'});
    }
    function abrirCalculo(c) {
        var m = modal('Reajuste — ' + c.numero, '<div class="tz-fg">' + campo({n: 'data_referencia', l: 'Data de referência', c: 'mid', t: 'date'}, {data_referencia: S.d.hoje}) + '</div><div class="tz-sub">Entram as parcelas abertas com vencimento até a data de referência. Parcelas vencidas recebem multa e mora da regra.</div><div id="comRj" style="margin-top:12px"></div>', {botoes: [{t: 'Fechar', fn: function (mm) { mm.close(); }}, {t: 'Simular', fn: function () { rodar(false); }}, {t: 'Calcular e registrar (definitivo)', cls: 'primary', fn: function () { rodar(true); }}]});
        function rodar(def) {
            var q = coletar(m.$el), url = eu(S.id, '/contratos/' + c.id + '/reajuste/calcular');
            var go = function () { req('POST', url, {data_referencia: q.data_referencia, modo: def ? 'definitivo' : 'simulacao'}).then(function (r) { $('#comRj').html(resultadoCalc(r.calculo)); if (def) { ok(r.message); carregar(S.id); } }, erro); };
            if (def) confirmar('Calcular em definitivo', 'Grava o cálculo de cada parcela com a memória completa. Índice ausente, juros sem validação ou regra incompleta bloqueiam.', 'Calcular').then(function (s) { if (s) go(); }); else go();
        }
    }
    function resultadoCalc(r) {
        var h = (r.pendencias.length ? '<div class="tz-alert"><b>Pendências' + (r.definitivo ? '' : ' (impedem o cálculo definitivo)') + ':</b><br>' + $.map(r.pendencias, function (p) { return esc(p); }).join('<br>') + '</div>' : '') + '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr)"><div><span>Original</span><b>' + brl(r.total_original) + '</b></div><div><span>Atualizado</span><b>' + brl(r.total_atualizado) + '</b></div><div><span>Regra v' + r.regra_versao + '</span><b style="font-size:13px">' + (r.definitivo ? 'Gravado' : 'Simulação') + '</b></div></div>';
        return h + tabela(['Parcela', 'Vencimento', 'Fase', 'Índice (base → aplicado)', 'Fator', 'Correção', 'Taxa', 'Juros', 'Multa', 'Mora', 'Abatimento', 'Atualizado'], $.map(r.parcelas, function (p) {
            return '<tr><td>' + esc(C.tiposParcela[p.tipo] || p.tipo) + ' ' + p.ordem + '<div class="tz-sub">orig. ' + brl(p.valor_original) + '</div></td><td class="tz-nw">' + fmtData(p.vencimento) + '</td><td>' + esc(p.fase) + '</td><td>' + esc(p.indice || '—') + '<div class="tz-sub">' + (p.indice_base ? dec(p.indice_base, 2) + ' → ' + dec(p.indice_aplicado, 2) : '') + '</div></td><td>' + dec(p.fator, 6) + '</td><td class="tz-nw">' + brl(p.correcao) + '</td><td>' + (p.taxa_adicional_pct ? dec(p.taxa_adicional_pct, 4) + '%' : '—') + '</td><td class="tz-nw">' + brl(p.juros) + '</td><td class="tz-nw">' + brl(p.multa) + '</td><td class="tz-nw">' + brl(p.mora) + '</td><td class="tz-nw">' + brl(p.abatimentos) + '</td><td class="tz-nw"><b>' + brl(p.valor_atualizado) + '</b>' + (p.pendencias.length ? '<div class="tz-sub" style="color:#b7354a">pendente</div>' : '') + '</td></tr>';
        }), 'Nenhuma parcela vencida até a data.');
    }
    function rCalculos() {
        var d = S.d, linhas = [];
        $.each(d.reajuste.calculos, function (cid, ls) { var c = sel1(d.contratos, cid); $.each(ls, function (i, l) { linhas.push({c: c, l: l}); }); });
        return sec('Reajustes calculados (vigentes)', '') + '<div class="tz-sub" style="margin-bottom:8px">Cada cálculo é uma linha nova; ao recalcular, o anterior permanece no histórico (não vigente). O valor original da parcela nunca é alterado.</div>' + tabela(['Contrato', 'Parcela', 'Referência', 'Regra', 'Fase', 'Original', 'Fator', 'Correção', 'Juros', 'Multa + mora', 'Atualizado', ''], $.map(linhas, function (x) {
            var l = x.l; return '<tr><td>' + esc(x.c ? x.c.numero : '') + '</td><td>' + l.ordem + '</td><td class="tz-nw">' + fmtData(l.data_referencia) + '</td><td>v' + l.regra_versao + '</td><td>' + esc(l.fase) + '</td><td class="tz-nw">' + brl(l.valor_original) + '</td><td>' + dec(l.fator, 6) + '</td><td class="tz-nw">' + brl(l.correcao) + '</td><td class="tz-nw">' + brl(l.juros) + '</td><td class="tz-nw">' + brl(Number(l.multa) + Number(l.mora)) + '</td><td class="tz-nw"><b>' + brl(l.valor_atualizado) + '</b></td><td class="tz-ib">' + btn('data-mem="' + l.id + '"', 'Memória') + '</td></tr>';
        }), 'Nenhum reajuste calculado em definitivo.');
    }
    $(document).on('click', '[data-mem]', function () {
        req('GET', eu(S.id, '/reajuste/memoria/' + $(this).data('mem'))).then(function (r) {
            var m = r.memoria;
            modal('Memória de cálculo — parcela ' + m.ordem, '<pre style="white-space:pre-wrap;font-size:11px;max-height:60vh;overflow:auto">' + esc(JSON.stringify(m, null, 2)) + '</pre><div class="tz-sub">Gravado por ' + esc(r.calculo.usuario || '') + ' em ' + fmtDH(r.calculo.created_at) + ' · chave ' + esc(String(r.calculo.chave).substr(0, 16)) + '…</div>', {botoes: [{t: 'Fechar', fn: function (mm) { mm.close(); }}]});
        }, erro);
    });
    function rIndices() {
        var d = S.d, ed = P('indices'), sel = S.idx ? sel1(d.indices, S.idx) : d.indices[0]; if (sel) S.idx = sel.id;
        var h = sec('Índices econômicos', ed ? btn('data-ix="novo"', 'Índice', 'primary sm', 'fa-plus') : '') + tabela(['Código', 'Nome', 'Formato', 'Entidade', 'Última competência', 'Situação', ''], $.map(d.indices, function (i) {
            return '<tr' + (sel && i.id == sel.id ? ' style="background:#eaf3ff"' : '') + '><td><b>' + esc(i.codigo) + '</b></td><td>' + esc(i.nome) + '</td><td>' + esc(C.formatosIndice[i.formato]) + '</td><td>' + esc(i.entidade || '—') + '</td><td>' + (i.ultima ? esc(i.ultima.competencia) + ' (' + (i.formato === 'VALOR' ? dec(i.ultima.valor, 2) : dec(i.ultima.percentual, 4) + '%') + ')' : (i.legado ? 'legado: ' + i.legado + ' competências' : '—')) + '</td><td>' + (i.ativo == 1 ? badge('Ativo', 'green') : badge('Inativo')) + '</td><td class="tz-ib">' + btn('data-ix="ver:' + i.id + '"', 'Valores') + (ed ? btn('data-ix="val:' + i.id + '"', 'Lançar') + btn('data-ix="imp:' + i.id + '"', 'Importar CSV') + btn('data-ix="ed:' + i.id + '"', 'Editar') : '') + '</td></tr>';
        }), 'Nenhum índice.');
        if (sel) h += '<div style="margin-top:14px">' + sec('Valores de ' + sel.codigo, '') + tabela(['Competência', 'Revisão', 'Valor', 'Variação', 'Publicação', 'Situação', 'Fonte', 'Quem'], $.map(sel.valores, function (v) { return '<tr><td><b>' + esc(v.competencia) + '</b></td><td>' + v.revisao + '</td><td>' + (v.valor === null ? '—' : dec(v.valor, 2)) + '</td><td>' + (v.percentual === null ? '—' : dec(v.percentual, 4) + '%') + '</td><td>' + fmtData(v.publicacao) + '</td><td>' + badge(v.situacao, v.situacao === 'VIGENTE' ? 'green' : (v.situacao === 'ESTIMADO' ? 'orange' : '')) + (v.justificativa ? '<div class="tz-sub">' + esc(v.justificativa) + '</div>' : '') + '</td><td>' + esc(v.fonte || '') + '</td><td>' + esc(v.usuario || '') + '</td></tr>'; }), 'Sem valores lançados.') + '</div>';
        return h;
    }
    $(document).on('click', '[data-ix]', function () {
        var p = String($(this).data('ix')).split(':'), a = p[0], i = p[1] ? sel1(S.d.indices, p[1]) : null;
        if (a === 'ver') { S.idx = i.id; refaz(); return; }
        if (a === 'novo' || a === 'ed') formIndice(i);
        else if (a === 'val') formValorIndice(i);
        else if (a === 'imp') formImportIndice(i);
    });
    function formIndice(i) {
        formModal(i ? 'Editar índice ' + i.codigo : 'Novo índice', [{n: 'codigo', l: 'Código', c: 'code', max: 20, ro: !!i}, {n: 'nome', l: 'Nome', c: 'desc', max: 100}, {n: 'formato', l: 'Formato', c: 'half', t: 'select', o: tiposO(C.formatosIndice), vazio: false}, {n: 'entidade', l: 'Entidade publicadora', c: 'half', max: 100}, {n: 'fonte', l: 'Fonte', c: 'full', max: 150}, {n: 'ativo', l: 'Situação', c: 'mid', t: 'check', txt: 'Ativo'}], i || {formato: 'VARIACAO', ativo: 1},
            function (x) { if (i) x.id = i.id; return req('POST', eu(S.id, '/indices'), x); });
    }
    function formValorIndice(i) {
        formModal('Lançar valor — ' + i.codigo, [{n: 'competencia', l: 'Competência (AAAA-MM)', c: 'mid', max: 7}].concat(i.formato === 'VALOR' ? [{n: 'valor', l: 'Valor do índice', c: 'mid', t: 'dec'}] : [{n: 'percentual', l: 'Variação do período (%)', c: 'mid', t: 'dec'}]).concat([{n: 'publicacao', l: 'Data de publicação', c: 'mid', t: 'date'}, {n: 'fonte', l: 'Fonte', c: 'half', max: 200}, {n: 'estimado', l: 'Estimativa', c: 'mid', t: 'check', txt: 'Valor estimado (nunca entra em cálculo definitivo)'}, {n: 'justificativa', l: 'Justificativa (correção ou estimativa)', c: 'full', max: 255}]), {fonte: i.fonte},
            function (x) { return req('POST', eu(S.id, '/indices/' + i.id + '/valores'), x); }, {aviso: 'Competência já publicada não é sobrescrita: a correção gera nova revisão (com justificativa) e preserva a anterior.'});
    }
    function formImportIndice(i) {
        formModal('Importar ' + i.codigo, [{n: 'arquivo', l: 'Arquivo CSV (competencia;valor;percentual;publicacao)', c: 'full', t: 'file'}], {}, function (x, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo CSV.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); return req('POST', eu(S.id, '/indices/' + i.id + '/importar'), null, fd);
        }, {sm: true, ok: 'Importar', aviso: 'Competências que já existem são preservadas (não sobrescritas); linhas inválidas são rejeitadas e contadas. O arquivo fica registrado (nome e hash) na fonte e na auditoria.'});
    }


    /* ------------------------------------------------------------------ ETAPA 6: permutas */
    var COR_PMT = {OFERECIDO: '', DOCUMENTOS: '', EM_AVALIACAO: 'blue', ANALISE_JURIDICA: 'blue', AGUARDA_APROVACAO: 'orange', APROVADA: 'green', TRANSFERENCIA: 'purple', RECEBIDA: 'green', LIQUIDADA: 'green', RECUSADA: 'red', CANCELADA: 'red'};
    var PMT_PASSOS = ['OFERECIDO', 'EM_AVALIACAO', 'ANALISE_JURIDICA', 'AGUARDA_APROVACAO', 'APROVADA', 'TRANSFERENCIA', 'RECEBIDA', 'LIQUIDADA'];
    function tPermutas() {
        var d = S.d, ed = can('permutar'), k = d.kpis;
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr);margin-bottom:12px"><div><span>Bens em andamento</span><b>' + (k.permutas_andamento || 0) + '</b></div><div><span>Valor aprovado em permuta</span><b>' + brl(k.permutas_aprovadas_valor || 0) + '</b></div><div><span>Regra</span><b style="font-size:12px">Só o valor aprovado compõe o preço</b></div></div>';
        return h + sec('Bens recebidos em permuta', ed ? btn('data-pmt="novo"', 'Registrar bem', 'primary sm', 'fa-exchange-alt') : '') + tabela(['Permuta', 'Proposta / unidade', 'Bem', 'Informado', 'Avaliado', 'Aprovado', 'Diferença', 'Transferência', 'Situação', ''], $.map(d.permutas, function (p) {
            return '<tr><td><b>' + esc(p.numero) + '</b>' + (p.contrato_numero ? '<div class="tz-sub">' + esc(p.contrato_numero) + '</div>' : '') + '</td><td>' + esc(p.proposta_numero) + '<div class="tz-sub">unid. ' + esc(p.unidade_numero) + '</div></td><td>' + esc(C.tiposBemPermuta[p.tipo_bem]) + '<div class="tz-sub">' + esc(p.descricao) + '</div></td><td class="tz-nw">' + brl(p.valor_informado) + '</td><td class="tz-nw">' + (p.valor_avaliado === null ? '—' : brl(p.valor_avaliado)) + '</td><td class="tz-nw"><b>' + (p.valor_aprovado === null ? '—' : brl(p.valor_aprovado)) + '</b></td><td>' + (p.diferenca === null ? '—' : brl(p.diferenca) + ' (' + dec(p.diferenca_pct, 2) + '%)') + '</td><td>' + esc(C.condicoesTransferencia[p.condicao_transferencia]) + '</td><td>' + badge(C.situacoesPermuta[p.situacao], COR_PMT[p.situacao]) + '</td><td class="tz-ib">' + btn('data-pmt="ver:' + p.id + '"', 'Abrir') + '</td></tr>';
        }), 'Nenhuma permuta. Registre o bem em uma proposta em rascunho ou calculada.');
    }
    $(document).on('click', '[data-pmt]', function () { var p = String($(this).data('pmt')).split(':'); if (p[0] === 'novo') formPermuta(null); else abrirPermuta(Number(p[1])); });
    function camposPermuta() {
        return [{n: 'tipo_bem', l: 'Tipo do bem', c: 'half', t: 'select', o: tiposO(C.tiposBemPermuta), vazio: false}, {n: 'valor_informado', l: 'Valor informado pelo cliente (R$)', c: 'mid', t: 'money'}, {n: 'descricao', l: 'Descrição do bem', c: 'full', max: 255}, {n: 'proprietario', l: 'Proprietário', c: 'half', max: 150}, {n: 'identificacao', l: 'Matrícula / placa / registro', c: 'half', max: 120}, {n: 'localizacao', l: 'Localização', c: 'full', max: 200},
            {n: 'onus', l: 'Ônus e gravames conhecidos', c: 'full', t: 'textarea', rows: 2}, {n: 'condicao_transferencia', l: 'Condição de transferência', c: 'half', t: 'select', o: tiposO(C.condicoesTransferencia), vazio: false}, {n: 'prazo_transferencia', l: 'Prazo', c: 'mid', t: 'date'}, {n: 'condicao_suspensiva', l: 'Condição suspensiva (se houver)', c: 'full', max: 255}, {n: 'despesas', l: 'Despesas (R$)', c: 'mid', t: 'money'}, {n: 'tributos', l: 'Tributos (R$)', c: 'mid', t: 'money'}];
    }
    function formPermuta(p) {
        var props = $.map($.grep(S.d.propostas, function (x) { return ['RASCUNHO', 'CALCULADA'].indexOf(x.situacao) >= 0; }), function (x) { return {id: x.id, nome: x.numero + ' — unidade ' + x.unidade_numero + ' — permuta ' + brl(x.permuta_valor)}; });
        var campos = (p ? [] : [{n: 'proposta_id', l: 'Proposta (rascunho ou calculada)', c: 'full', t: 'select', o: props, vazio: false}]).concat(camposPermuta());
        formModal(p ? 'Editar bem ' + p.numero : 'Registrar bem em permuta', campos, p || {tipo_bem: 'IMOVEL', condicao_transferencia: 'NA_ASSINATURA'}, function (x) { if (p) { x.versao = p.versao; return req('POST', eu(S.id, '/permutas/' + p.id), x); } return req('POST', eu(S.id, '/permutas'), x); },
            {aviso: 'O valor informado pelo cliente <b>não</b> é aceito automaticamente: só o valor aprovado, depois da avaliação e da análise jurídica, entra no preço da proposta.'});
    }
    function abrirPermuta(pid) {
        var p = sel1(S.d.permutas, pid); if (!p) return; var sit = p.situacao, pr = function (a) { return P(a); };
        var idx = PMT_PASSOS.indexOf(sit);
        var curto = {OFERECIDO: 'Oferecido', EM_AVALIACAO: 'Avaliação', ANALISE_JURIDICA: 'Jurídico', AGUARDA_APROVACAO: 'Aprovação', APROVADA: 'Aprovada', TRANSFERENCIA: 'Transferência', RECEBIDA: 'Recebido', LIQUIDADA: 'Liquidada'};
        var fora = ['RECUSADA', 'CANCELADA'].indexOf(sit) >= 0;
        var passos = '<ol class="cm-pstep' + (fora ? ' fora' : '') + '">' + $.map(PMT_PASSOS, function (s, i) { var st = sit === 'LIQUIDADA' || idx > i ? 'done' : (idx === i ? 'cur' : ''); return '<li class="' + st + '"><i>' + (st === 'done' ? '✓' : i + 1) + '</i><span>' + esc(curto[s] || C.situacoesPermuta[s]) + '</span></li>'; }).join('') + '</ol>';
        var proximo = {OFERECIDO: 'Anexe os documentos obrigatórios e envie à avaliação.', DOCUMENTOS: 'Complete os documentos obrigatórios e envie à avaliação.', EM_AVALIACAO: 'Anexe o laudo e registre o valor avaliado.', ANALISE_JURIDICA: 'Registre o parecer jurídico (ônus, gravames e titularidade).', AGUARDA_APROVACAO: 'Aprove o valor (até o avaliado) ou recuse.', APROVADA: 'Aguardando a ativação do contrato para seguir à transferência.',
            TRANSFERENCIA: p.data_transferencia ? 'Transferência registrada. Confirme o recebimento do bem.' : 'Anexe a escritura ou o registro e clique em Registrar transferência.', RECEBIDA: 'Bem recebido. Liquide a parcela de permuta do contrato.', LIQUIDADA: 'Concluída: a parcela de permuta foi quitada.', RECUSADA: 'Permuta recusada.', CANCELADA: 'Permuta cancelada.'}[sit] || '';
        var conta = $.grep(C.contasSaida || [], function (o) { return String(o.id) === String(p.conta_saida_id); })[0];
        var dd = function (rot, val, larga) { return '<div class="cm-dd' + (larga ? ' l' : '') + '"><span>' + rot + '</span><b>' + (val === '' || val === null || val === undefined ? '<em>—</em>' : val) + '</b></div>'; };
        var corpo = passos +
            '<div class="cm-phead"><div><small>' + esc(C.tiposBemPermuta[p.tipo_bem] || p.tipo_bem) + (p.contrato_numero ? ' · contrato ' + esc(p.contrato_numero) : '') + ' · unidade ' + esc(p.unidade_numero || '') + '</small><h4>' + esc(p.descricao) + '</h4></div>' + badge(C.situacoesPermuta[sit], COR_PMT[sit]) + '</div>' +
            (proximo ? '<div class="cm-pnext"><b>Próximo passo</b><span>' + esc(proximo) + '</span></div>' : '') +
            '<div class="cm-pvals"><div><span>Informado pelo cliente</span><b>' + brl(p.valor_informado) + '</b></div><div><span>Avaliado</span><b>' + (p.valor_avaliado === null ? '—' : brl(p.valor_avaliado)) + '</b></div><div class="apr"><span>Aprovado (compõe o preço)</span><b>' + (p.valor_aprovado === null ? '—' : brl(p.valor_aprovado)) + '</b></div></div>' +
            '<div class="cm-psec"><h5>Dados do bem</h5><div class="cm-dgrid">' + dd('Matrícula / placa', esc(p.identificacao || '')) + dd('Cartório / identificação', esc(p.cartorio || '')) + dd('Proprietário atual', esc(p.proprietario || '')) + dd('Situação do bem', esc(p.situacao_bem || '')) +
                dd('Endereço / localização', esc(p.localizacao || ''), true) + dd('Referência da venda', esc(p.referencia || ''), true) + dd('Ônus', esc(p.onus || 'não informado'), true) + dd('Observações', esc(p.observacoes || ''), true) + '</div></div>' +
            '<div class="cm-psec"><h5>Aprovação, transferência e financeiro</h5><div class="cm-dgrid">' +
                dd('Avaliação', p.avaliador ? esc(p.avaliador) + ' em ' + fmtData(p.data_avaliacao) : '') + dd('Parecer jurídico', esc(p.parecer_juridico || '') + (p.juridico_por ? '<div class="tz-sub">' + esc(p.juridico_por) + '</div>' : '')) +
                dd('Diferença', p.diferenca !== null ? brl(p.diferenca) + ' (' + dec(p.diferenca_pct, 2) + '%)' + (p.decidido_por ? '<div class="tz-sub">aprovado por ' + esc(p.decidido_por) + '</div>' : '') : '') + dd('Despesas · tributos', brl(p.despesas) + ' · ' + brl(p.tributos)) +
                dd('Transferência', esc(C.condicoesTransferencia[p.condicao_transferencia] || '') + (p.prazo_transferencia ? '<div class="tz-sub">entrega prevista ' + fmtData(p.prazo_transferencia) + '</div>' : '') + (p.data_transferencia ? '<div class="tz-sub">transferido em ' + fmtData(p.data_transferencia) + '</div>' : '')) +
                dd('Conta de saída', conta ? esc(conta.nome) : (p.conta_saida_id ? esc(p.conta_saida_id) : '')) + dd('Patrimônio', p.legado_permuta_id ? 'Cadastro de permutas #' + esc(p.legado_permuta_id) + (p.data_recebimento ? '<div class="tz-sub">recebido em ' + fmtData(p.data_recebimento) + '</div>' : '') : '') + (p.motivo ? dd('Motivo', esc(p.motivo), true) : '') + '</div></div>' +
            '<div class="cm-psec"><h5>Documentos</h5>' + tabela(['Tipo', 'Arquivo', 'SHA-256', 'Quem'], $.map(p.documentos, function (x) { return '<tr><td>' + esc(C.tiposDocPermuta[x.tipo] || x.tipo) + '</td><td><a target="_blank" rel="noopener" href="' + eu(S.id, '/permutas/documentos/' + x.id) + '">' + esc(x.nome_arquivo) + '</a></td><td><span class="prj-hash">' + esc(String(x.hash_sha256).substr(0, 14)) + '…</span></td><td>' + esc(x.usuario || '') + '</td></tr>'; }), 'Nenhum documento anexado.') +
            (['OFERECIDO', 'DOCUMENTOS'].indexOf(sit) >= 0 ? '<div class="tz-sub" style="margin-top:6px">Obrigatórios para enviar à avaliação: ' + esc($.map(C.docsObrigatoriosPermuta, function (t) { return C.tiposDocPermuta[t]; }).join('; ')) + '.</div>' : '') + '</div>';
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}], url = eu(S.id, '/permutas/' + p.id + '/acao'), ac = function (a, extra) { return agir(req('POST', url, $.extend({acao: a}, extra))); };
        var fim = ['LIQUIDADA', 'RECUSADA', 'CANCELADA'].indexOf(sit) >= 0;
        if (!fim && pr('permutar')) bt.push({t: 'Anexar documento', fn: function (m) { m.close(); formDocPermuta(p); }});
        if (pr('permutar') && ['OFERECIDO', 'DOCUMENTOS'].indexOf(sit) >= 0) bt.push({t: 'Editar bem', fn: function (m) { m.close(); formPermuta(p); }}, {t: 'Enviar à avaliação', cls: 'primary', fn: function (m) { m.close(); ac('enviar_avaliacao'); }});
        if (pr('avaliar_permuta') && sit === 'EM_AVALIACAO') bt.push({t: 'Registrar avaliação', cls: 'primary', fn: function (m) { m.close(); formModal('Avaliação — ' + p.numero, [{n: 'valor_avaliado', l: 'Valor avaliado (R$)', c: 'mid', t: 'money'}, {n: 'avaliador', l: 'Avaliador', c: 'half', max: 120}, {n: 'data_avaliacao', l: 'Data da avaliação', c: 'mid', t: 'date'}], {data_avaliacao: S.d.hoje}, function (x) { return req('POST', url, $.extend({acao: 'avaliar'}, x)); }, {sm: true, aviso: 'O laudo de avaliação precisa estar anexado.'}); }});
        if (pr('analisar_permuta') && sit === 'ANALISE_JURIDICA') bt.push({t: 'Parecer favorável', cls: 'primary', fn: function (m) { m.close(); pedirTexto('Parecer jurídico favorável', 'Parecer (inclua ônus, gravames e titularidade)', 10).then(function (j) { if (j) ac('juridico_aprovar', {parecer: j}); }); }}, {t: 'Parecer contrário', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Parecer jurídico contrário', 'Motivo', 10).then(function (j) { if (j) ac('juridico_reprovar', {parecer: j}); }); }});
        if (pr('aprovar_permuta') && sit === 'AGUARDA_APROVACAO') bt.push({t: 'Aprovar', cls: 'primary', fn: function (m) { m.close(); formModal('Aprovar permuta ' + p.numero, [{n: 'valor_aprovado', l: 'Valor aprovado (até o avaliado, R$)', c: 'mid', t: 'money'}, {n: 'justificativa', l: 'Justificativa (obrigatória se menor que o informado)', c: 'full', t: 'textarea', rows: 2}], {valor_aprovado: p.valor_avaliado}, function (x) { return req('POST', url, $.extend({acao: 'aprovar'}, x)); }, {sm: true, aviso: 'Valor informado: ' + brl(p.valor_informado) + ' · avaliado: ' + brl(p.valor_avaliado) + '. A diferença exige alçada de "diferença entre valor informado e avaliado".'}); }});
        if (pr('aprovar_permuta') && ['AGUARDA_APROVACAO', 'ANALISE_JURIDICA', 'EM_AVALIACAO', 'OFERECIDO', 'DOCUMENTOS'].indexOf(sit) >= 0) bt.push({t: 'Recusar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Recusar permuta', 'Motivo da recusa', 10).then(function (j) { if (j) ac('recusar', {motivo: j}); }); }});
        if (pr('receber_permuta') && sit === 'TRANSFERENCIA') {
            if (p.condicao_transferencia === 'CONDICAO_SUSPENSIVA' && p.suspensiva_cumprida != 1) bt.push({t: 'Condição suspensiva cumprida', fn: function (m) { m.close(); pedirTexto('Condição suspensiva cumprida', 'Como foi cumprida', 10).then(function (j) { if (j) ac('cumprir_suspensiva', {observacao: j}); }); }});
            bt.push({t: 'Registrar transferência', fn: function (m) { m.close(); formModal('Transferência — ' + p.numero, [{n: 'data_transferencia', l: 'Data da transferência', c: 'mid', t: 'date'}], {data_transferencia: S.d.hoje}, function (x) { return req('POST', url, $.extend({acao: 'transferir'}, x)); }, {sm: true, aviso: 'Anexe antes a escritura ou o registro que comprova a transferência.'}); }});
            if (p.data_transferencia) bt.push({t: 'Confirmar recebimento', cls: 'primary', fn: function (m) { m.close(); formModal('Recebimento — ' + p.numero, [{n: 'data_recebimento', l: 'Data do recebimento', c: 'mid', t: 'date'}], {data_recebimento: S.d.hoje}, function (x) { return req('POST', url, $.extend({acao: 'receber'}, x)); }, {sm: true, aviso: 'O bem é registrado no cadastro de permutas (patrimônio) com o valor aprovado.'}); }});
        }
        if (pr('receber_permuta') && sit === 'RECEBIDA') bt.push({t: 'Liquidar parcela de permuta', cls: 'primary', fn: function (m) { m.close(); confirmar('Liquidar', 'Quita a parcela de permuta do contrato com o valor aprovado do bem (há comprovação da transferência).', 'Liquidar').then(function (s) { if (s) ac('liquidar'); }); }});
        if (pr('permutar') && !fim && ['RECEBIDA'].indexOf(sit) < 0) bt.push({t: 'Cancelar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Cancelar permuta', 'Motivo do cancelamento', 10).then(function (j) { if (j) ac('cancelar', {motivo: j}); }); }});
        modal('Permuta ' + p.numero, corpo, {botoes: bt, reabrir: function () { abrirPermuta(p.id); }});
    }
    function formDocPermuta(p) {
        formModal('Documento — ' + p.numero, [{n: 'tipo', l: 'Tipo', c: 'half', t: 'select', o: tiposO(C.tiposDocPermuta), vazio: false}, {n: 'arquivo', l: 'Arquivo (PDF, JPG ou PNG, até 20 MB)', c: 'full', t: 'file'}], {tipo: 'PROPRIEDADE'}, function (x, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); fd.append('tipo', x.tipo); return req('POST', eu(S.id, '/permutas/' + p.id + '/documentos'), null, fd);
        }, {sm: true, ok: 'Enviar', aviso: 'Cada arquivo recebe SHA-256 e fica preservado. Escritura e registro só entram quando a permuta está em transferência.'});
    }


    /* ------------------------------------------------------------------ ETAPA 7: renegociacoes */
    function hojeIso() { var x = new Date(); return x.getFullYear() + '-' + ('0' + (x.getMonth() + 1)).slice(-2) + '-' + ('0' + x.getDate()).slice(-2); }
    var COR_RNG = {SIMULADA: '', AGUARDA_APROVACAO: 'orange', APROVADA: 'blue', APLICADA: 'green', RECUSADA: 'red', CANCELADA: 'red'};
    var RNG_PASSOS = ['SIMULADA', 'AGUARDA_APROVACAO', 'APROVADA', 'APLICADA'];
    function rotParcela(t) { return (C.tiposParcelaReneg && C.tiposParcelaReneg[t]) || (C.tiposParcela && C.tiposParcela[t]) || t; }
    function tRenegociacoes() {
        var d = S.d, ed = can('renegociar'), k = d.kpis, lista = d.renegociacoes || [];
        var aplic = $.grep(lista, function (x) { return x.situacao === 'APLICADA'; });
        var desc = 0; $.each(aplic, function (i, x) { desc += Number(x.desconto); });
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr);margin-bottom:12px"><div><span>Em andamento</span><b>' + (k.renegociacoes_andamento || 0) + '</b></div><div><span>Aplicadas</span><b>' + aplic.length + '</b></div><div><span>Desconto concedido (aplicadas)</span><b>' + brl(desc) + '</b></div></div>';
        return h + sec('Renegociações de contratos ativos', ed ? btn('data-rng="novo"', 'Nova renegociação', 'primary sm', 'fa-handshake') : '') + tabela(['Renegociação', 'Contrato / unidade', 'Tipo', 'Saldo antes → depois', 'Desconto', 'Juros/encargos', 'Parcelas', 'Situação', ''], $.map(lista, function (g) {
            return '<tr><td><b>' + esc(g.numero) + '</b><div class="tz-sub">' + esc(g.criado_por || '') + ' · ' + fmtDH(g.created_at) + '</div></td><td>' + esc(g.contrato_numero) + '<div class="tz-sub">unid. ' + esc(g.unidade_numero) + '</div></td><td>' + esc(C.tiposRenegociacao[g.tipo]) + '</td><td class="tz-nw">' + brl(g.saldo_antes) + ' → <b>' + brl(g.saldo_depois) + '</b></td><td class="tz-nw">' + brl(g.desconto) + '</td><td class="tz-nw">' + brl(g.acrescimos) + '</td><td>' + g.qtd_antes + ' → ' + g.qtd_depois + '</td><td>' + badge(C.situacoesRenegociacao[g.situacao], COR_RNG[g.situacao]) + '</td><td class="tz-ib">' + btn('data-rng="ver:' + g.id + '"', 'Abrir') + '</td></tr>';
        }), 'Nenhuma renegociação. Só contratos ativos podem ser renegociados.');
    }
    $(document).on('click', '[data-rng]', function () { var p = String($(this).data('rng')).split(':'); if (p[0] === 'novo') formReneg(null); else abrirReneg(Number(p[1])); });

    function camposRenegTipo(tipo, v) {
        v = v || {};
        if (tipo === 'REPARCELAMENTO') return [{n: 'n_parcelas', l: 'Nº de parcelas', c: 'code', t: 'num', v: 12}, {n: 'periodicidade', l: 'Intervalo (meses)', c: 'code', t: 'num', v: 1}, {n: 'primeiro_vencimento', l: 'Primeiro vencimento', c: 'mid', t: 'date'}, {n: 'juros_mensal_pct', l: 'Juros (% a.m.)', c: 'mid', t: 'money', v: '0'}, {n: 'encargos', l: 'Encargos negociados (R$)', c: 'mid', t: 'money', v: '0'}];
        if (tipo === 'CARENCIA') return [{n: 'meses', l: 'Meses de carência', c: 'code', t: 'num', v: 3}, {n: 'juros_carencia_pct', l: 'Juros da carência (% a.m., simples)', c: 'mid', t: 'money', v: '0'}];
        if (tipo === 'ANTECIPACAO') return [{n: 'data_pagamento', l: 'Data do pagamento', c: 'mid', t: 'date'}, {n: 'taxa_desconto_pct', l: 'Taxa de desconto (% a.m.)', c: 'mid', t: 'money', v: '1'}];
        return [{n: 'data_pagamento', l: 'Data do pagamento', c: 'mid', t: 'date'}, {n: 'desconto_pct', l: 'Desconto de quitação (%)', c: 'mid', t: 'money', v: '0'}, {n: 'encargos', l: 'Encargos negociados (R$)', c: 'mid', t: 'money', v: '0'}];
    }
    function formReneg(g) {
        var ativos = $.grep(S.d.contratos, function (c) { return c.situacao === 'ATIVO'; });
        if (!ativos.length) { erro(['Não há contrato ativo para renegociar.']); return; }
        var P0 = g ? g.parametros : {}, sels = {};
        if (g) { $.each(g.antes, function (i, a) { sels[a.recebivel_id] = 1; }); }
        var cs = $.map(ativos, function (c) { return {id: c.id, nome: c.numero + ' — unidade ' + c.unidade_numero}; });
        var fixos = [{n: 'contrato_id', l: 'Contrato ativo', c: 'desc', t: 'select', o: cs, vazio: false, ro: !!g}, {n: 'data_base', l: 'Data-base do cálculo', c: 'mid', t: 'date'}];
        var DESC_TIPO = {REPARCELAMENTO: ['↻', 'Divide o saldo escolhido em novas parcelas'], ANTECIPACAO: ['⇤', 'Antecipa parcelas com desconto'], CARENCIA: ['⏸', 'Adia o vencimento das parcelas'], QUITACAO: ['✓', 'Quita todo o saldo em aberto']};
        var vals = g ? $.extend({contrato_id: g.contrato_id, tipo: g.tipo, data_base: g.data_base, motivo: g.motivo}, P0) : {contrato_id: ativos[0].id, tipo: 'REPARCELAMENTO', data_base: hojeIso()};
        var corpo = '<div class="cm-rng">' +
            '<div class="cm-rng-flow"><span class="on">1 Simulação</span><i>›</i><span>2 Aprovação por alçada</span><i>›</i><span>3 Termo / aditivo</span><i>›</i><span>4 Aplicação</span><small>Nada muda no contrato nem no financeiro até a aplicação; as parcelas antigas são substituídas <b>sem serem apagadas</b>.</small></div>' +
            '<section class="cm-rng-sec"><h4><b>1</b> Contrato e tipo</h4><div class="tz-fg">' + $.map(fixos, function (f) { return campo(f, vals); }).join('') + '</div>' +
                '<input type="hidden" name="tipo" value="' + esc(vals.tipo) + '"><div class="cm-rng-tipos">' + $.map(C.tiposRenegociacao, function (nm, k) { var d = DESC_TIPO[k] || ['•', '']; return '<button type="button" class="cm-rng-tipo' + (k === vals.tipo ? ' on' : '') + '" data-rtipo="' + k + '"' + (g ? ' disabled' : '') + '><i>' + d[0] + '</i><b>' + esc(nm) + '</b><small>' + esc(d[1]) + '</small></button>'; }).join('') + '</div></section>' +
            '<section class="cm-rng-sec"><h4><b>2</b> Condições</h4><div class="tz-fg" id="rngPar"></div></section>' +
            '<section class="cm-rng-sec"><h4><b>3</b> <span id="rngTitParc">Parcelas a renegociar</span></h4><div id="rngParc"></div><div class="cm-rng-tot" id="rngTot"></div></section>' +
            '<section class="cm-rng-sec"><h4><b>4</b> Motivo</h4><div class="tz-fg">' + campo({n: 'motivo', l: 'Por que o contrato está sendo renegociado?', c: 'full', t: 'textarea', rows: 2}, vals) + '</div></section></div>';
        var m = modal(g ? 'Refazer simulação ' + g.numero : 'Nova renegociação', corpo, {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: g ? 'Recalcular' : 'Simular', cls: 'primary', fn: function (mm) {
            var x = coletar(mm.$el), rb = [];
            mm.$el.find('#rngParc tbody input[type=checkbox]:checked').each(function () { rb.push(Number(this.value)); });
            x.recebiveis = rb; if (g) { x.versao = g.versao; delete x.contrato_id; delete x.tipo; }
            else { x.contrato_id = mm.$el.find('[name=contrato_id]').val(); x.tipo = mm.$el.find('[name=tipo]').val(); }
            submeter(mm, g ? req('POST', eu(S.id, '/renegociacoes/' + g.id), x) : req('POST', eu(S.id, '/renegociacoes'), x), function (r) { return carregar(S.id).then(function () { if (!g && r && r.id) abrirReneg(r.id); }); });
        }}]});
        function pinta() {
            var tipo = g ? g.tipo : m.$el.find('[name=tipo]').val(), cid = g ? g.contrato_id : m.$el.find('[name=contrato_id]').val();
            m.$el.find('#rngPar').html($.map(camposRenegTipo(tipo), function (f) { return campo(f, g ? P0 : {}); }).join(''));
            var el = (S.d.reneg_elegiveis || {})[cid] || [], quit = tipo === 'QUITACAO';
            if (g) { $.each(g.antes, function (i, a) { if (!$.grep(el, function (e) { return e.id == a.recebivel_id; }).length) el.push({id: a.recebivel_id, ordem: a.ordem, tipo: a.tipo, vencimento: a.vencimento, valor: Number(a.valor), motivo: null}); }); }
            var ids = $.map(el, function (e) { return e.motivo && !(g && sels[e.id]) ? null : e.id; });
            m.$el.find('#rngTitParc').text(quit ? 'Parcelas abrangidas (a quitação inclui todo o saldo em aberto)' : 'Parcelas a renegociar');
            var TPC = {ENTRADA: 'ent', SINAL: 'ent', REFORCO: 'ref', MENSAL: 'men', CHAVES: 'chv', FINANCIAMENTO: 'fin'};
            m.$el.find('#rngParc').html(tabela([quit ? '' : '<input type="checkbox" id="rngTodas" title="Marcar todas as disponíveis">', 'Nº', 'Tipo', 'Vencimento', 'Valor', 'Situação'], $.map(el, function (e) {
                var liv = !e.motivo || (g && sels[e.id]);
                return '<tr class="' + (liv ? '' : 'cm-rng-bloq') + '" data-v="' + Number(e.valor) + '"><td><input type="checkbox" value="' + e.id + '"' + (liv ? '' : ' disabled') + (quit ? ' checked disabled' : (sels[e.id] ? ' checked' : '')) + '></td><td>' + e.ordem + '</td><td><span class="cm-tp tp-' + (TPC[e.tipo] || 'men') + '">' + esc(rotParcela(e.tipo)) + '</span></td><td>' + fmtData(e.vencimento) + '</td><td class="tz-nw">' + brl(e.valor) + '</td><td>' + (e.motivo ? '<span class="cm-rng-mot">' + esc(e.motivo) + '</span>' : '<span class="cm-rng-ok">disponível</span>') + '</td></tr>';
            }), 'Sem parcelas em aberto neste contrato.'));
            somaSel();
            if (quit) { m.$el.find('#rngParc input[type=checkbox]').prop('disabled', false).on('click', function (ev) { ev.preventDefault(); }); }
        }
        function somaSel() {
            var n = 0, t = 0; m.$el.find('#rngParc tbody input[type=checkbox]:checked').each(function () { n++; t += Number($(this).closest('tr').data('v')) || 0; });
            var tot = m.$el.find('#rngParc tbody input[type=checkbox]:not(:disabled)').length;
            m.$el.find('#rngTot').html('<span><b>' + n + '</b> de ' + tot + ' parcela(s) selecionada(s)</span><strong>' + brl(t) + '</strong>').toggleClass('vazio', !n);
        }
        m.$el.on('change', '[name=contrato_id]', function () { sels = {}; pinta(); });
        m.$el.on('click', '[data-rtipo]', function () { if (g) return; m.$el.find('[data-rtipo]').removeClass('on'); $(this).addClass('on'); m.$el.find('[name=tipo]').val($(this).data('rtipo')); sels = {}; pinta(); });
        m.$el.on('change', '#rngParc tbody input[type=checkbox]', somaSel);
        m.$el.on('change', '#rngTodas', function () { m.$el.find('#rngParc tbody input[type=checkbox]:not(:disabled)').prop('checked', this.checked); somaSel(); });
        pinta();
    }
    function abrirReneg(id) {
        var g = sel1(S.d.renegociacoes, id); if (!g) return; var sit = g.situacao, idx = RNG_PASSOS.indexOf(sit), cp = g.comparativo || {antes: {}, depois: {}}, pr = function (a) { return P(a); };
        var passos = '<div class="tz-flow" style="padding:8px 0;border:0">' + $.map(RNG_PASSOS, function (s, i) { return '<div class="tz-step ' + (idx > i || sit === 'APLICADA' ? 'done' : (idx === i ? 'current' : '')) + '">' + esc(C.situacoesRenegociacao[s]) + '</div>'; }).join('') + '</div>';
        var parc = function (l) { return tabela(['#', 'Tipo', 'Vencimento', 'Valor'], $.map(l, function (a) { return '<tr><td>' + a.ordem + '</td><td>' + esc(rotParcela(a.tipo)) + '</td><td>' + fmtData(a.vencimento) + '</td><td class="tz-nw">' + brl(a.valor) + '</td></tr>'; }), '—'); };
        var resumo = function (r) { return r && r.qtd !== undefined ? r.qtd + ' parcela(s) · ' + brl(r.total) + ' · ' + fmtData(r.primeiro) + ' a ' + fmtData(r.ultimo) + ' · prazo ' + r.prazo_meses + ' mes(es) · média ' + brl(r.media) : '—'; };
        var termo = g.termo_versao ? '<a target="_blank" rel="noopener" href="' + eu(S.id, '/contratos/' + g.contrato_id + '/minuta/' + g.termo_versao) + '">Aditivo nº ' + g.termo_versao + '</a> <span class="prj-hash">' + esc(String(g.termo_hash).substr(0, 16)) + '…</span>' : '—';
        var corpo = passos + '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesRenegociacao[sit], COR_RNG[sit]) + '</b></div><div><span>Saldo antes</span><b>' + brl(g.saldo_antes) + '</b></div><div><span>Saldo depois</span><b>' + brl(g.saldo_depois) + '</b></div><div><span>Alçada exigida</span><b style="font-size:12px">' + esc(C.tiposAlcada ? C.tiposAlcada[g.alcada_tipo] : g.alcada_tipo) + ': ' + (g.alcada_tipo === 'QUITACAO' ? dec(g.alcada_valor, 2) + '%' : brl(g.alcada_valor)) + '</b></div></div>' +
            '<table class="tz-tbl" style="margin-top:10px"><tbody><tr><td>Contrato</td><td>' + esc(g.contrato_numero) + ' · unid. ' + esc(g.unidade_numero) + '</td><td>Tipo</td><td>' + esc(C.tiposRenegociacao[g.tipo]) + '</td></tr><tr><td>Desconto</td><td>' + brl(g.desconto) + '</td><td>Juros/encargos</td><td>' + brl(g.acrescimos) + '</td></tr>' +
            '<tr><td>Motivo</td><td colspan="3">' + esc(g.motivo || '—') + '</td></tr>' + (g.parecer ? '<tr><td>Decisão</td><td colspan="3">' + esc(g.parecer) + '<div class="tz-sub">' + esc(g.decidido_por || '') + ' · ' + fmtDH(g.decidido_em) + '</div></td></tr>' : '') + '<tr><td>Termo/aditivo</td><td>' + termo + '</td><td>Hash da simulação</td><td><span class="prj-hash">' + esc(String(g.hash_simulacao || '').substr(0, 16)) + '…</span></td></tr></tbody></table>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Comparativo antes × depois</h3><div class="tz-sub" style="margin-bottom:6px"><b>Antes:</b> ' + esc(resumo(cp.antes)) + '<br><b>Depois:</b> ' + esc(resumo(cp.depois)) + '<br><b>Variação do total:</b> ' + brl(cp.variacao_total || 0) + '</div>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px"><div><div class="tz-sub"><b>Parcelas substituídas</b></div>' + parc(g.antes) + '</div><div><div class="tz-sub"><b>Novas parcelas</b></div>' + parc(g.depois) + '</div></div>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Documentos</h3>' + tabela(['Tipo', 'Arquivo', 'Assinado em', 'SHA-256', 'Quem', ''], $.map(g.documentos, function (x) { return '<tr><td>' + esc(C.tiposDocReneg[x.tipo] || x.tipo) + '</td><td><a target="_blank" rel="noopener" href="' + eu(S.id, '/renegociacoes/documentos/' + x.id) + '">' + esc(x.nome_arquivo) + '</a></td><td>' + fmtData(x.assinado_em) + '</td><td><span class="prj-hash">' + esc(String(x.hash_sha256).substr(0, 16)) + '…</span></td><td>' + esc(x.usuario || '') + '</td><td></td></tr>'; }), 'Nenhum documento.');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}], url = eu(S.id, '/renegociacoes/' + g.id + '/acao'), ac = function (a, extra) { return agir(req('POST', url, $.extend({acao: a}, extra))); };
        var vivo = sit === 'SIMULADA' || sit === 'AGUARDA_APROVACAO' || sit === 'APROVADA', assinado = $.grep(g.documentos, function (x) { return x.tipo === 'TERMO_ASSINADO'; }).length > 0;
        if (vivo && pr('renegociar')) bt.push({t: 'Anexar documento', fn: function (m) { m.close(); formDocReneg(g); }});
        if (sit === 'SIMULADA' && pr('renegociar')) bt.push({t: 'Refazer simulação', fn: function (m) { m.close(); formReneg(g); }}, {t: 'Enviar à aprovação', cls: 'primary', fn: function (m) { m.close(); ac('enviar_aprovacao'); }});
        if (sit === 'AGUARDA_APROVACAO' && pr('aprovar_renegociacao')) bt.push({t: 'Aprovar', cls: 'primary', fn: function (m) { m.close(); pedirTexto('Aprovar renegociação ' + g.numero, 'Justificativa da aprovação', 10).then(function (j) { if (j) ac('aprovar', {justificativa: j}); }); }});
        if (sit === 'APROVADA' && pr('renegociar') && !g.termo_versao) bt.push({t: 'Gerar termo/aditivo', cls: 'primary', fn: function (m) { m.close(); confirmar('Gerar termo', 'O termo vira uma versão imutável do contrato (tipo aditivo) com hash. Não poderá ser alterado.', 'Gerar').then(function (r) { if (r) ac('gerar_termo'); }); }});
        if (sit === 'APROVADA' && pr('renegociar') && g.termo_versao && !assinado) bt.push({t: 'Anexar termo assinado', cls: 'primary', fn: function (m) { m.close(); formDocReneg(g, 'TERMO_ASSINADO'); }});
        if (sit === 'APROVADA' && pr('aplicar_renegociacao') && g.termo_versao && assinado) bt.push({t: 'Aplicar ao contrato', cls: 'primary', fn: function (m) { m.close(); confirmar('Aplicar renegociação', 'As parcelas listadas serão substituídas (não são apagadas) e os novos títulos serão lançados no financeiro. Esta ação não se repete.', 'Aplicar').then(function (r) { if (r) ac('aplicar'); }); }});
        if (vivo && pr('aprovar_renegociacao')) bt.push({t: 'Recusar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Recusar renegociação', 'Motivo da recusa', 10).then(function (j) { if (j) ac('recusar', {motivo: j}); }); }});
        if ((sit === 'SIMULADA' || sit === 'AGUARDA_APROVACAO' || sit === 'RECUSADA' || sit === 'CANCELADA') && !g.termo_versao && pr('renegociar')) bt.push({t: 'Excluir', cls: 'danger', fn: function (m) { m.close(); confirmar('Excluir renegociação', 'A renegociação ' + g.numero + ' e seus anexos serão apagados definitivamente. Só é possível antes da aprovação.', 'Excluir').then(function (ok1) { if (ok1) ac('excluir'); }); }});
        if (vivo && pr('renegociar')) bt.push({t: 'Cancelar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Cancelar renegociação', 'Motivo do cancelamento', 10).then(function (j) { if (j) ac('cancelar', {motivo: j}); }); }});
        modal('Renegociação ' + g.numero, corpo, {botoes: bt});
    }
    function formDocReneg(g, tipo) {
        formModal('Documento — ' + g.numero, [{n: 'tipo', l: 'Tipo', c: 'half', t: 'select', o: tiposO(C.tiposDocReneg), vazio: false, ro: !!tipo}, {n: 'assinado_em', l: 'Data da assinatura (termo assinado)', c: 'mid', t: 'date'}, {n: 'arquivo', l: 'Arquivo (PDF, JPG ou PNG, até 20 MB)', c: 'full', t: 'file'}], {tipo: tipo || 'COMPROVANTE', assinado_em: hojeIso()}, function (x, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); fd.append('tipo', tipo || x.tipo); fd.append('assinado_em', x.assinado_em || ''); return req('POST', eu(S.id, '/renegociacoes/' + g.id + '/documentos'), null, fd);
        }, {sm: true, ok: 'Enviar', depois: function () { return carregar(S.id).then(function () { abrirReneg(g.id); }); }, aviso: 'Cada arquivo recebe SHA-256 e fica preservado. O termo assinado só entra depois de gerado o termo/aditivo e da aprovação.'});
    }

    /* ------------------------------------------------------------------ ETAPA 8: carteira, comissoes, relatorios e auditoria */
    var COR_COM = {PREVISTA: '', LIBERADA: 'blue', PAGA: 'green', CANCELADA: 'red'};
    var COR_PGC = {SOLICITADO: 'orange', APROVADO: 'blue', PAGO: 'green', CANCELADO: 'red'};
    function hojeIso8() { var x = new Date(); return x.getFullYear() + '-' + ('0' + (x.getMonth() + 1)).slice(-2) + '-' + ('0' + x.getDate()).slice(-2); }
    function pct8(v) { return dec(v, 2) + '%'; }

    /* ---------------- carteira */
    function tCarteira() {
        var d = S.d, c = d.carteira || {contratos: [], totais: null, aging: []}, t = c.totais || {total: 0, recebido: 0, saldo: 0, a_vencer: 0, vencido: 0, inadimplencia_pct: 0};
        var fx = C.agingFaixas || [[1, 30], [31, 60], [61, 90], [91, 99999]];
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(5,1fr);margin-bottom:12px"><div><span>Total financeiro</span><b>' + brl(t.total) + '</b></div><div><span>Recebido</span><b>' + brl(t.recebido) + '</b></div><div><span>Saldo a receber</span><b>' + brl(t.saldo) + '</b></div><div><span>Vencido</span><b style="color:' + (t.vencido > 0 ? '#c0392b' : 'inherit') + '">' + brl(t.vencido) + '</b></div><div><span>Inadimplência</span><b>' + pct8(t.inadimplencia_pct || 0) + '</b></div></div>';
        h += sec('Vencido por faixa de atraso', '') + tabela($.map(fx, function (f, i) { return f[1] >= 99999 ? 'Mais de ' + (f[0] - 1) + ' dias' : f[0] + ' a ' + f[1] + ' dias'; }), [('<tr>' + $.map(c.aging || [], function (v) { return '<td class="tz-nw">' + brl(v) + '</td>'; }).join('') + '</tr>')], '');
        return h + sec('Carteira por contrato', can('carteira') ? btn('id="comSincBaixas"', 'Sincronizar baixas do financeiro', 'primary sm', 'fa-sync') : '') + tabela(['Contrato / unidade', 'Cliente', 'Total', 'Recebido', 'Saldo', 'A vencer', 'Vencido', 'Inadimpl.', 'Próx. vencimento'], $.map(c.contratos, function (x) {
            return '<tr><td><b>' + esc(x.contrato_numero) + '</b><div class="tz-sub">unid. ' + esc(x.unidade_numero) + '</div></td><td>' + esc(x.cliente) + '</td><td class="tz-nw">' + brl(x.total) + '</td><td class="tz-nw">' + brl(x.recebido) + '</td><td class="tz-nw">' + brl(x.saldo) + '</td><td class="tz-nw">' + brl(x.a_vencer) + '</td><td class="tz-nw">' + (x.vencido > 0 ? '<b style="color:#c0392b">' + brl(x.vencido) + '</b>' : brl(0)) + '</td><td>' + pct8(x.inadimplencia_pct) + '</td><td>' + fmtData(x.proximo_vencimento) + '</td></tr>';
        }), 'Nenhum contrato ativo.');
    }
    $(document).on('click', '#comSincBaixas', function () {
        confirmar('Sincronizar baixas', 'Traz para a carteira os títulos já baixados no financeiro (somente leitura do financeiro; idempotente).', 'Sincronizar').then(function (r) { if (r) agir(req('POST', eu(S.id, '/carteira/sincronizar'))); });
    });

    /* ---------------- comissoes */
    function tComissoes() {
        var d = S.d, k = d.kpis, lista = d.comissoes || [], prev = 0, lib = 0, pg = 0;
        $.each(lista, function (i, x) { prev += x.posicao.previsto; lib += x.posicao.liberado; pg += x.posicao.pago; });
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-bottom:12px"><div><span>Previsto</span><b>' + brl(prev) + '</b></div><div><span>Liberado (cliente pagou)</span><b>' + brl(lib) + '</b></div><div><span>Pago</span><b>' + brl(pg) + '</b></div><div><span>Liberado a pagar</span><b>' + brl(k.comissao_a_pagar || 0) + '</b></div></div>';
        return h + sec('Comissões dos contratos', '') + tabela(['Contrato / unidade', 'Corretor', 'Base', '% recebido', 'Previsto', 'Liberado', 'Pago', 'Situação', ''], $.map(lista, function (x) {
            var p = x.posicao;
            return '<tr><td><b>' + esc(x.contrato_numero) + '</b><div class="tz-sub">unid. ' + esc(x.unidade_numero) + '</div></td><td>' + esc(x.corretor || '—') + '</td><td class="tz-nw">' + brl(x.base_valor) + '</td><td>' + pct8(p.razao_pct) + '</td><td class="tz-nw">' + brl(p.previsto) + '</td><td class="tz-nw">' + brl(p.liberado) + '</td><td class="tz-nw">' + brl(p.pago) + '</td><td>' + badge(C.situacoesComissao[x.situacao] || x.situacao, COR_COM[x.situacao]) + '</td><td class="tz-ib">' + btn('data-cms="ver:' + x.contrato_id + '"', 'Abrir') + '</td></tr>';
        }), 'Nenhuma comissão. Ela nasce na ativação do contrato.');
    }
    $(document).on('click', '[data-cms]', function () { var p = String($(this).data('cms')).split(':'); abrirComissao(Number(p[1])); });
    function abrirComissao(cid) {
        var x = $.grep(S.d.comissoes, function (c) { return c.contrato_id == cid; })[0]; if (!x) return; var p = x.posicao, pr = function (a) { return P(a); };
        var nomeB = function (id) { var b = $.grep(p.beneficiarios, function (y) { return y.id == id; })[0]; return b ? b.nome : '#' + id; };
        var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Previsto</span><b>' + brl(p.previsto) + '</b></div><div><span>Cliente já pagou</span><b>' + pct8(p.razao_pct) + '</b></div><div><span>Liberado</span><b>' + brl(p.liberado) + '</b></div><div><span>Pago (líquido)</span><b>' + brl(p.pago) + '</b></div></div>' +
            '<div class="tz-sub" style="margin:8px 0">A comissão é liberada em proporção ao que o cliente efetivamente pagou (' + brl(p.recebido) + ' de ' + brl(p.total_financeiro) + '), sem a permuta e sem parcelas substituídas. Base ' + brl(x.base_valor) + ' × ' + dec(x.percentual, 2) + '%' + (x.base_original !== null && Number(x.base_original) !== Number(x.base_valor) ? ' (base original ' + brl(x.base_original) + ' menos descontos de renegociação)' : '') + '.</div>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Beneficiários e rateio</h3>' + tabela(['Beneficiário', 'Tipo', '%', 'Previsto', 'Liberado', 'Pago', 'Em andamento', 'Disponível', ''], $.map(p.beneficiarios, function (b) {
                return '<tr><td>' + esc(b.nome) + (b.documento ? '<div class="tz-sub">' + esc(b.documento) + '</div>' : '') + '</td><td>' + esc(C.tiposBeneficiario[b.tipo] || b.tipo) + '</td><td>' + dec(b.percentual, 2) + '%</td><td class="tz-nw">' + brl(b.previsto) + '</td><td class="tz-nw">' + brl(b.liberado) + '</td><td class="tz-nw">' + brl(b.pago) + '</td><td class="tz-nw">' + brl(b.reservado) + '</td><td class="tz-nw"><b>' + brl(b.disponivel) + '</b></td><td class="tz-ib">' + (pr('comissionar') && x.contrato_situacao === 'ATIVO' && b.disponivel > 0 ? btn('data-cmsp="' + b.id + '"', 'Solicitar pagamento') : '') + '</td></tr>';
            }), 'Defina o rateio entre corretor, imobiliária e demais beneficiários.') +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Pagamentos</h3>' + tabela(['#', 'Beneficiário', 'Tipo', 'Valor', 'Situação', 'Solicitado por', 'Aprovado por', 'Pago em / referência', ''], $.map(x.pagamentos, function (g) {
                var ac = '';
                if (g.tipo === 'PAGAMENTO' && g.situacao === 'SOLICITADO' && pr('aprovar_comissao')) ac += btn('data-cmsa="aprovar:' + g.id + '"', 'Aprovar');
                if (g.tipo === 'PAGAMENTO' && g.situacao === 'APROVADO' && pr('pagar_comissao')) ac += btn('data-cmsa="pagar:' + g.id + '"', 'Registrar pagamento', 'primary sm');
                if (g.tipo === 'PAGAMENTO' && ['SOLICITADO', 'APROVADO'].indexOf(g.situacao) >= 0 && pr('comissionar')) ac += btn('data-cmsa="cancelar:' + g.id + '"', 'Cancelar', 'danger sm');
                if (g.tipo === 'PAGAMENTO' && g.situacao === 'PAGO' && pr('aprovar_comissao') && !$.grep(x.pagamentos, function (z) { return z.estorno_de == g.id; }).length) ac += btn('data-cmsa="estornar:' + g.id + '"', 'Estornar', 'danger sm');
                return '<tr><td>' + g.id + '</td><td>' + esc(nomeB(g.beneficiario_id)) + '</td><td>' + (g.tipo === 'ESTORNO' ? badge('Estorno', 'red') : 'Pagamento') + '</td><td class="tz-nw">' + brl(g.valor) + '</td><td>' + badge(C.situacoesPagamentoComissao[g.situacao] || g.situacao, COR_PGC[g.situacao]) + '</td><td>' + esc(g.solicitado_por || '') + '</td><td>' + esc(g.aprovado_por || '—') + '</td><td>' + (g.pago_em ? fmtData(g.pago_em) + ' · ' + esc(g.forma || '') + ' · ' + esc(g.referencia || '') : '—') + (g.motivo ? '<div class="tz-sub">' + esc(g.motivo) + '</div>' : '') + '</td><td class="tz-ib">' + ac + '</td></tr>';
            }), 'Nenhum pagamento.');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}];
        if (pr('comissionar')) bt.push({t: 'Definir rateio', fn: function (m) { m.close(); formRateio(x); }}, {t: 'Recalcular (renegociações)', fn: function (m) { m.close(); pedirTexto('Recalcular comissão', 'Justificativa do recálculo', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/comissoes/' + x.contrato_id + '/recalcular'), {justificativa: j})).then(function () { abrirComissao(cid); }); }); }});
        modal('Comissão — ' + x.contrato_numero + ' (unid. ' + x.unidade_numero + ')', corpo, {botoes: bt});
    }
    function formRateio(x) {
        var bs = x.posicao.beneficiarios.slice(); while (bs.length < 4) bs.push({tipo: bs.length ? 'IMOBILIARIA' : 'CORRETOR', nome: '', documento: '', percentual: ''});
        var corpo = '<div class="tz-alert">O rateio deve somar 100% e só pode ser alterado enquanto não houver pagamento solicitado, aprovado ou pago. Linhas sem nome são ignoradas.</div>' + $.map(bs, function (b, i) {
            return '<div class="tz-fg" data-lin="' + i + '">' + campo({n: 'tipo' + i, l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposBeneficiario), vazio: false}, {['tipo' + i]: b.tipo}) + campo({n: 'nome' + i, l: 'Nome', c: 'half', t: 'text', max: 120}, {['nome' + i]: b.nome}) + campo({n: 'doc' + i, l: 'Documento', c: 'mid', t: 'text', max: 20}, {['doc' + i]: b.documento || ''}) + campo({n: 'pct' + i, l: '% rateio', c: 'code', t: 'money'}, {['pct' + i]: b.percentual === '' ? '' : b.percentual}) + '</div>';
        }).join('');
        var m = modal('Rateio da comissão — ' + x.contrato_numero, corpo, {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: 'Salvar', cls: 'primary', fn: function (mm) {
            var o = coletar(mm.$el), lista = [];
            for (var i = 0; i < 4; i++) { if (String(o['nome' + i] || '').trim()) lista.push({tipo: o['tipo' + i], nome: o['nome' + i], documento: o['doc' + i], percentual: o['pct' + i]}); }
            submeter(mm, req('POST', eu(S.id, '/comissoes/' + x.contrato_id + '/beneficiarios'), {beneficiarios: lista}), function () { return carregar(S.id).then(function () { abrirComissao(x.contrato_id); }); });
        }}]});
    }
    $(document).on('click', '[data-cmsp]', function () {
        var bid = Number($(this).data('cmsp')), x = null, b = null;
        $.each(S.d.comissoes, function (i, c) { $.each(c.posicao.beneficiarios, function (j, y) { if (y.id === bid) { x = c; b = y; } }); }); if (!b) return;
        $('.tz-modal-bg').last().remove();
        formModal('Solicitar pagamento — ' + b.nome, [{n: 'valor', l: 'Valor (disponível ' + brl(b.disponivel) + ')', c: 'mid', t: 'money'}, {n: 'observacao', l: 'Observação', c: 'full', t: 'textarea', rows: 2}], {valor: b.disponivel}, function (o) { o.beneficiario_id = bid; return req('POST', eu(S.id, '/comissoes/' + x.contrato_id + '/pagamentos'), o); }, {sm: true, ok: 'Solicitar', depois: function () { return carregar(S.id).then(function () { abrirComissao(x.contrato_id); }); }, aviso: 'O valor fica reservado até ser aprovado e pago (ou cancelado). Quem solicita não aprova.'});
    });
    $(document).on('click', '[data-cmsa]', function () {
        var p = String($(this).data('cmsa')).split(':'), acao = p[0], pid = Number(p[1]), cid = null;
        $.each(S.d.comissoes, function (i, c) { $.each(c.pagamentos, function (j, g) { if (g.id === pid) cid = c.contrato_id; }); });
        var url = eu(S.id, '/comissoes/pagamentos/' + pid + '/acao'), volta = function () { $('.tz-modal-bg').last().remove(); return carregar(S.id).then(function () { abrirComissao(cid); }); };
        var go = function (extra) { return req('POST', url, $.extend({acao: acao}, extra)).then(function (r) { ok(r.message); return volta(); }, function (xhr) { erro(xhr); }); };
        if (acao === 'aprovar') confirmar('Aprovar pagamento', 'Confirma o pagamento da comissão? O valor sai do liberado ao beneficiário.', 'Aprovar').then(function (r) { if (r) go(); });
        else if (acao === 'pagar') { $('.tz-modal-bg').last().remove(); formModal('Registrar pagamento', [{n: 'pago_em', l: 'Data do pagamento', c: 'mid', t: 'date'}, {n: 'forma', l: 'Forma', c: 'mid', t: 'select', o: tiposO(C.formasPagamentoComissao), vazio: false}, {n: 'referencia', l: 'Referência (comprovante, lote, nº da transferência)', c: 'full', t: 'text', max: 80}], {pago_em: hojeIso8(), forma: 'PIX'}, function (o) { return req('POST', url, $.extend({acao: 'pagar'}, o)); }, {sm: true, ok: 'Registrar', depois: function () { return carregar(S.id).then(function () { abrirComissao(cid); }); }}); }
        else pedirTexto(acao === 'estornar' ? 'Estornar pagamento' : 'Cancelar pagamento', 'Motivo', 10).then(function (j) { if (j) go({motivo: j}); });
    });

    /* ---------------- relatorios */
    function tRelatorios() {
        var f = S.relF = S.relF || {tipo: 'VENDAS', de: '', ate: ''}, r = S.rel;
        var h = sec('Relatórios gerenciais', '') + '<div class="tz-fg" id="comRelF">' + campo({n: 'tipo', l: 'Relatório', c: 'half', t: 'select', o: tiposO(C.relatorios), vazio: false}, f) + campo({n: 'de', l: 'De', c: 'mid', t: 'date'}, f) + campo({n: 'ate', l: 'Até', c: 'mid', t: 'date'}, f) + '</div><div class="tz-ib" style="margin:8px 0">' + btn('id="comRelGerar"', 'Gerar', 'primary sm', 'fa-chart-bar') + (can('relatorios') ? ' ' + btn('id="comRelCsv"', 'Exportar CSV', 'sm', 'fa-file-csv') : '') + '</div>';
        if (!r) return h + '<div class="tz-sub">Escolha o relatório e o período. Cada geração e exportação fica registrada (quem, quando, filtros e hash).</div>';
        var fmt = function (v, t) { if (v === null || v === undefined) return '—'; if (t === 'moeda') return brl(v); if (t === 'pct') return pct8(v); if (t === 'data') return fmtData(v); return esc(v); };
        var cab = $.map(r.colunas, function (c) { return c[1]; });
        var linhas = $.map(r.linhas.slice(0, 500), function (l) { return '<tr>' + $.map(r.colunas, function (c) { return '<td' + (c[2] === 'moeda' ? ' class="tz-nw"' : '') + '>' + fmt(l[c[0]], c[2]) + '</td>'; }).join('') + '</tr>'; });
        if (r.totais && r.linhas.length) linhas.push('<tr style="font-weight:800;background:#f4f7fb">' + $.map(r.colunas, function (c, i) { return '<td class="tz-nw">' + (i === 0 ? 'TOTAL' : (r.totais[c[0]] !== undefined ? fmt(r.totais[c[0]], c[2]) : '')) + '</td>'; }).join('') + '</tr>');
        return h + '<div class="tz-sub" style="margin-bottom:6px"><b>' + esc(r.titulo) + '</b> · ' + r.linhas.length + ' linha(s)' + (r.linhas.length > 500 ? ' (tela limitada a 500; o CSV traz todas)' : '') + ' · gerado em ' + fmtDH(r.gerado_em) + ' · hash <span class="prj-hash">' + esc(String(r.hash).substr(0, 16)) + '…</span></div>' + tabela(cab, linhas, 'Nenhum dado para os filtros informados.');
    }
    function lerRelF() { var $f = $('#comRelF'); S.relF = {tipo: $f.find('[name=tipo]').val(), de: $f.find('[name=de]').val(), ate: $f.find('[name=ate]').val()}; return S.relF; }
    $(document).on('click', '#comRelGerar', function () {
        var f = lerRelF(); req('GET', eu(S.id, '/relatorios/' + f.tipo), {de: f.de, ate: f.ate}).then(function (r) { S.rel = r.relatorio; render(); }, function (xhr) { erro(xhr); });
    });
    $(document).on('click', '#comRelCsv', function () { var f = lerRelF(); window.location.href = eu(S.id, '/relatorios/' + f.tipo + '/csv') + '?' + $.param({de: f.de, ate: f.ate}); });

    /* ---------------- auditoria */
    function tAuditoria() {
        var f = S.audF = S.audF || {entidade: '', usuario: '', acao: '', de: '', ate: ''}, a = S.aud;
        var h = sec('Trilha de auditoria e integridade', (P('auditar') ? btn('id="comAudConf"', 'Conferir integridade', 'primary sm', 'fa-shield-alt') + ' ' + (can('relatorios') ? btn('id="comAudCsv"', 'Exportar CSV', 'sm', 'fa-file-csv') : '') : '')) + '<div class="tz-fg" id="comAudF">' + campo({n: 'entidade', l: 'Entidade', c: 'mid', t: 'select', o: (a && a.entidades) || [], vazio: true}, f) + campo({n: 'usuario', l: 'Usuário', c: 'mid', t: 'text'}, f) + campo({n: 'acao', l: 'Ação contém', c: 'mid', t: 'text'}, f) + campo({n: 'de', l: 'De', c: 'mid', t: 'date'}, f) + campo({n: 'ate', l: 'Até', c: 'mid', t: 'date'}, f) + '</div><div class="tz-ib" style="margin:8px 0">' + (P('auditar') ? btn('id="comAudBuscar"', 'Consultar', 'sm', 'fa-search') : '') + '</div>';
        if (!P('auditar')) return h + '<div class="tz-sub">Sem permissão de auditoria. A trilha completa do empreendimento continua na aba Histórico.</div>';
        if (!a) return h + '<div class="tz-sub">Use Consultar para listar a trilha (últimos 300 registros) ou Conferir integridade para cruzar hashes, arquivos, recebíveis, renegociações e comissões.</div>';
        return h + tabela(['Quando', 'Entidade', 'Ação', 'Usuário', 'Origem', 'Justificativa'], $.map(a.itens, function (x) { return '<tr><td class="tz-nw">' + fmtDH(x.created_at) + '</td><td>' + esc(x.entidade || '—') + (x.entidade_id ? ' #' + x.entidade_id : '') + '</td><td>' + esc(x.acao) + '</td><td>' + esc(x.usuario || '—') + '</td><td>' + esc(x.origem || '') + '</td><td>' + esc(x.justificativa || '') + '</td></tr>'; }), 'Sem registros para os filtros.');
    }
    function lerAudF() { var $f = $('#comAudF'); S.audF = {entidade: $f.find('[name=entidade]').val(), usuario: $f.find('[name=usuario]').val(), acao: $f.find('[name=acao]').val(), de: $f.find('[name=de]').val(), ate: $f.find('[name=ate]').val()}; return S.audF; }
    $(document).on('click', '#comAudBuscar', function () { req('GET', eu(S.id, '/auditoria'), lerAudF()).then(function (r) { S.aud = {itens: r.itens, entidades: r.entidades}; render(); }, function (xhr) { erro(xhr); }); });
    $(document).on('click', '#comAudCsv', function () { var f = lerAudF(); window.location.href = eu(S.id, '/relatorios/AUDITORIA/csv') + '?' + $.param(f); });
    $(document).on('click', '#comAudConf', function () {
        confirmar('Conferir integridade', 'Cruza hashes de minutas e aditivos, arquivos anexados (SHA-256), recebíveis, unidades, renegociações e comissões. Somente leitura; a execução fica na trilha.', 'Conferir').then(function (ok1) {
            if (!ok1) return;
            req('POST', eu(S.id, '/auditoria/conferir')).then(function (r) {
                var c = r.conferencia, corpo = '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr)"><div><span>Verificações</span><b>' + c.verificacoes + '</b></div><div><span>Arquivos conferidos</span><b>' + c.arquivos + '</b></div><div><span>Problemas</span><b style="color:' + (c.problemas.length ? '#c0392b' : '#1e8e3e') + '">' + c.problemas.length + '</b></div></div>' + (c.problemas.length ? tabela(['Área', 'Referência', 'Problema'], $.map(c.problemas, function (p) { return '<tr><td>' + esc(p.area) + '</td><td>' + esc(p.ref) + '</td><td>' + esc(p.mensagem) + '</td></tr>'; }), '') : '<div class="tz-alert" style="margin-top:10px">Nenhuma divergência encontrada.</div>');
                modal('Conferência de integridade — ' + fmtDH(c.executada_em), corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); carregar(S.id); }}]});
            }, function (xhr) { erro(xhr); });
        });
    });

    /* ------------------------------------------------------------------ ETAPA 5: carteira de vendas do cadastro antigo */
    var COR_LEG = {VENDIDA: 'green', DISPONIVEL: '', RESERVADA: 'orange', OUTRA: 'red'}, NOME_LEG = {VENDIDA: 'Vendida', DISPONIVEL: 'Disponível', RESERVADA: 'Reservada', OUTRA: 'Outra'};
    var LEG = {abertas: 0};
    $(document).on('click', '#comLegado', function () { abrirLegado(); });
    function fecharLegado() { $('.tz-modal-bg').remove(); }
    function abrirLegado() {
        req('GET', C.base + '/legado/dados').then(function (d) { telaLegado(d); }, function (xhr) { erro(xhr); });
    }
    function telaLegado(d) {
        var t = d.totais, pode = d.pode_importar, ex = (d.execucoes || [])[0];
        var corpo = '<div class="tz-alert">Esta carteira é uma <b>cópia organizada</b> das reservas do cadastro antigo (unidades, histórico e títulos). Importar não altera o cadastro antigo nem o financeiro, pode ser repetido sem duplicar, e o que mudar na origem aparece na conferência.</div>' +
            '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-bottom:10px"><div><span>Empreendimentos</span><b>' + d.empreendimentos.length + '</b></div><div><span>Unidades</span><b>' + t.unidades + '</b></div><div><span>Vendidas</span><b>' + t.vendidas + '</b></div><div><span>A receber (títulos em aberto)</span><b>' + brl(t.a_receber) + '</b></div></div>' +
            '<div class="tz-ib" style="margin-bottom:10px">' + btn('id="comLegSim"', 'Simular importação', 'sm', 'fa-flask') + ' ' + (pode ? btn('id="comLegImp"', 'Importar do cadastro antigo', 'primary sm', 'fa-download') + ' ' + btn('id="comLegTit"', 'Atualizar retrato dos títulos', 'sm', 'fa-sync') + ' ' : '') + btn('id="comLegConf"', 'Conferir divergências', 'sm', 'fa-clipboard-check') + '</div>' +
            (ex ? '<div class="tz-sub" style="margin-bottom:8px">Última execução: ' + esc(ex.tipo === 'TITULOS' ? 'retrato dos títulos' : 'importação') + ' em ' + fmtDH(ex.created_at) + ' por ' + esc(ex.usuario || '—') + '</div>' : '<div class="tz-sub" style="margin-bottom:8px">Nada foi importado ainda.</div>') +
            tabela(['Empreendimento (centro de custo)', 'Unidades', 'Vendidas', 'Disponíveis', 'VGV vendido', 'A receber', ''], $.map(d.empreendimentos, function (e) {
                return '<tr class="clk" data-legemp="' + e.id + '"><td><b>' + esc(e.nome) + '</b><div class="tz-sub">centro ' + e.ca_cod + (e.cidade ? ' · ' + esc(e.cidade) + '/' + esc(e.uf || '') : '') + (e.emp_id ? ' · ' + badge('na Estruturação', 'blue') : '') + '</div></td><td>' + e.unidades + '</td><td>' + e.vendidas + '</td><td>' + e.disponiveis + (Number(e.reservadas) ? ' <span class="tz-sub">(+' + e.reservadas + ' reservada)</span>' : '') + '</td><td class="tz-nw">' + brl(e.vgv_vendido) + '</td><td class="tz-nw">' + brl(e.a_receber) + '<div class="tz-sub">' + e.titulos + ' título(s)</div></td><td class="tz-ib">' + btn('data-legemp="' + e.id + '"', 'Unidades') + '</td></tr>';
            }), 'Nada importado. Use “Simular importação” e depois “Importar do cadastro antigo”.');
        modal('Carteira de vendas do cadastro antigo', corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
    }
    $(document).on('click', '#comLegSim', function () {
        req('GET', C.base + '/legado/simular').then(function (r) {
            var s = r.simulacao;
            modal('Simulação da importação (nada foi gravado)', '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Unidades no cadastro antigo</span><b>' + s.unidades_legado + '</b></div><div><span>A criar</span><b>' + s.criar + '</b></div><div><span>A atualizar</span><b>' + s.atualizar + '</b></div><div><span>Sem mudança</span><b>' + s.inalteradas + '</b></div></div><div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-top:8px"><div><span>Centros de custo</span><b>' + s.centros + '</b></div><div><span>Ausentes na origem</span><b>' + s.ausentes + '</b></div><div><span>Movimentos novos</span><b>' + s.movimentos_novos + '</b></div><div><span>Movimentos órfãos (não importados)</span><b>' + s.movimentos_orfaos + '</b></div></div>', {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        }, function (xhr) { erro(xhr); });
    });
    $(document).on('click', '#comLegImp', function () {
        confirmar('Importar do cadastro antigo', 'Cria o que falta e atualiza o que mudou na carteira. O cadastro antigo e o financeiro não são alterados.', 'Importar').then(function (c) {
            if (!c) return; req('POST', C.base + '/legado/importar').then(function (r) { fecharLegado(); ok(r.message); abrirLegado(); }, function (xhr) { erro(xhr); });
        });
    });
    $(document).on('click', '#comLegTit', function () {
        req('POST', C.base + '/legado/titulos').then(function (r) { fecharLegado(); ok(r.message); abrirLegado(); }, function (xhr) { erro(xhr); });
    });
    var COR_NIV = {ERRO: 'red', AVISO: 'orange', INFO: 'blue'};
    $(document).on('click', '#comLegConf', function () {
        req('GET', C.base + '/legado/conferir').then(function (r) {
            var dv = r.divergencias, c = {ERRO: 0, AVISO: 0, INFO: 0}; $.each(dv, function (i, x) { c[x.nivel]++; });
            var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr);margin-bottom:10px"><div><span>Erros</span><b style="color:' + (c.ERRO ? '#b91c1c' : 'inherit') + '">' + c.ERRO + '</b></div><div><span>Avisos</span><b>' + c.AVISO + '</b></div><div><span>Informações</span><b>' + c.INFO + '</b></div></div>' +
                (c.ERRO ? '<div class="tz-alert">Há erro: a carteira não bate com o cadastro antigo. Importe de novo e confira outra vez antes de usar os números.</div>' : '<div class="tz-alert">Sem erros: unidades, valores, movimentos e títulos batem com o cadastro antigo. Os avisos são dados suspeitos da origem.</div>') +
                tabela(['Nível', 'Área', 'Referência', 'Mensagem'], $.map(dv, function (x) { return '<tr><td>' + badge(x.nivel, COR_NIV[x.nivel]) + '</td><td>' + esc(x.area) + '</td><td class="tz-nw">' + esc(x.ref) + '</td><td>' + esc(x.mensagem) + '</td></tr>'; }), 'Nenhuma divergência.');
            modal('Conferência da carteira × cadastro antigo', corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        }, function (xhr) { erro(xhr); });
    });
    $(document).on('click', '[data-legemp]', function (e) {
        e.stopPropagation(); var id = $(this).data('legemp');
        req('GET', C.base + '/legado/empreendimentos/' + id + '/unidades').then(function (r) {
            var corpo = tabela(['Unidade', 'Situação', 'Cliente', 'Reserva', 'Valor negociado', 'A receber', ''], $.map(r.unidades, function (u) {
                return '<tr' + (u.ausente_em ? ' style="opacity:.55"' : '') + '><td><b>' + esc(u.numero) + '</b><div class="tz-sub">' + esc(u.descricao || '') + '</div></td><td>' + badge(NOME_LEG[u.situacao] || u.situacao, COR_LEG[u.situacao]) + (u.ausente_em ? '<div class="tz-sub">ausente na origem</div>' : '') + '</td><td>' + esc(u.cliente_nome || '—') + '</td><td class="tz-nw">' + fmtData(u.dt_reserva) + '</td><td class="tz-nw">' + brl(u.valor_negociado) + '</td><td class="tz-nw">' + brl(u.a_receber) + '<div class="tz-sub">' + u.titulos + ' título(s)</div></td><td class="tz-ib">' + btn('data-legun="' + u.id + '"', 'Detalhe') + '</td></tr>';
            }), 'Sem unidades.');
            modal('Unidades do cadastro antigo', corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        }, function (xhr) { erro(xhr); });
    });
    $(document).on('click', '[data-legun]', function () {
        req('GET', C.base + '/legado/unidades/' + $(this).data('legun')).then(function (d) {
            var u = d.unidade, ex = {}; try { ex = JSON.parse(u.extras || '{}') || {}; } catch (e) { ex = {}; }
            var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(NOME_LEG[u.situacao] || u.situacao, COR_LEG[u.situacao]) + '</b><small class="tz-sub">antigo: ' + esc(u.status_legado || '—') + '</small></div><div><span>Valor negociado</span><b>' + brl(u.valor_negociado) + '</b></div><div><span>Área</span><b>' + dec(u.area_m2) + ' m²</b></div><div><span>Vagas</span><b>' + u.vagas + '</b></div></div>' +
                '<div class="tz-sub" style="margin:8px 0">Cliente: ' + esc(u.cliente_nome || '—') + (u.cli_cod ? ' (cód. ' + u.cli_cod + ')' : '') + ' · reserva antiga nº ' + u.reserva_id + ' · versão ' + u.versao + ' · origem SHA-256 ' + esc(String(u.hash_origem).slice(0, 12)) + '…' + ($.isEmptyObject(ex) ? '' : '<br>Outros dados: ' + esc($.map(ex, function (v, k) { return k + ': ' + v; }).join(' · '))) + '</div>' +
                '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Movimentação</h3>' + tabela(['Data', 'Status', 'Cliente', 'Indicador', 'Observação', 'Usuário'], $.map(d.movimentos, function (m) { return '<tr><td class="tz-nw">' + fmtData(m.dt_movimento) + '</td><td>' + esc(m.status || '—') + '</td><td>' + esc(m.cliente_nome || '—') + '</td><td>' + esc(m.indicador || '—') + '</td><td>' + esc(m.obs || '') + '</td><td>' + esc(m.usuario || '') + '</td></tr>'; }), 'Sem movimentação.') +
                '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Títulos no financeiro (retrato)</h3>' + tabela(['Título', 'Tipo', 'Vencimento', 'Valor', 'Situação'], $.map(d.titulos, function (t) { return '<tr' + (t.ausente_em ? ' style="opacity:.55"' : '') + '><td>' + esc(t.doc || '#' + t.fluxo_n) + '</td><td>' + esc(t.tipo || '') + '</td><td class="tz-nw">' + fmtData(t.vencimento) + '</td><td class="tz-nw">' + brl(t.valor) + '</td><td>' + badge(t.situacao === 'PAGA' ? 'Paga' : 'Em aberto', t.situacao === 'PAGA' ? 'green' : 'orange') + (t.ausente_em ? '<div class="tz-sub">ausente no financeiro</div>' : '') + '</td></tr>'; }), 'Sem títulos ligados a esta reserva.') +
                '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Histórico da importação</h3>' + tabela(['Quando', 'O que'], $.map(d.historico, function (h) { return '<tr><td class="tz-nw">' + fmtDH(h.created_at) + '</td><td>' + esc(h.acao) + (h.acao === 'ATUALIZADA' || h.acao === 'REAPARECEU' ? '<div class="tz-sub">' + esc(h.antes || '') + ' → ' + esc(h.depois || '') + '</div>' : '') + '</td></tr>'; }), '');
            modal('Unidade ' + u.numero, corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        }, function (xhr) { erro(xhr); });
    });

    /* ------------------------------------------------------------------ permissoes (administracao) */
    var PERM_GRUPOS = [
        {t: 'Consulta', i: 'fa-folder-open', a: ['visualizar']},
        {t: 'Tabelas de venda', i: 'fa-tags', a: ['precificar', 'submeter', 'aprovar', 'excecao', 'publicar']},
        {t: 'Espelho e complementos', i: 'fa-building', a: ['espelho', 'complementos']},
        {t: 'CRM e propostas', i: 'fa-handshake', a: ['crm', 'propor', 'aprovar_proposta', 'alcadas']},
        {t: 'Reservas', i: 'fa-lock', a: ['reservar', 'autorizar_reserva', 'analisar_reserva']},
        {t: 'Contratos', i: 'fa-file-signature', a: ['contratar', 'ativar_contrato']},
        {t: 'Índices e reajustes', i: 'fa-chart-line', a: ['indices', 'reajustar', 'validar_juridico']},
        {t: 'Permutas', i: 'fa-exchange-alt', a: ['permutar', 'avaliar_permuta', 'analisar_permuta', 'aprovar_permuta', 'receber_permuta']},
        {t: 'Renegociações', i: 'fa-handshake', a: ['renegociar', 'aprovar_renegociacao', 'aplicar_renegociacao']},
        {t: 'Comissões, carteira e auditoria', i: 'fa-coins', a: ['comissionar', 'aprovar_comissao', 'pagar_comissao', 'carteira', 'relatorios', 'auditar']},
        {t: 'Carteira do cadastro antigo', i: 'fa-archive', a: ['consultar_legado', 'importar_legado']},
        {t: 'Exclusão', i: 'fa-trash', a: ['excluir']}
    ];
    var PERM_PERFIS = {
        'Consulta': ['visualizar'], 'Comercial': ['visualizar', 'precificar', 'submeter', 'espelho', 'complementos', 'crm', 'propor', 'reservar', 'contratar', 'reajustar', 'permutar', 'renegociar', 'comissionar', 'carteira', 'relatorios'],
        'Diretoria': ['visualizar', 'aprovar', 'excecao', 'publicar', 'aprovar_proposta', 'alcadas', 'analisar_reserva', 'autorizar_reserva', 'ativar_contrato', 'validar_juridico', 'indices', 'reajustar', 'aprovar_permuta', 'analisar_permuta', 'aprovar_renegociacao', 'aplicar_renegociacao', 'aprovar_comissao', 'pagar_comissao', 'auditar'], 'Gestor': ['visualizar', 'precificar', 'submeter', 'aprovar', 'publicar', 'espelho', 'complementos', 'crm', 'propor', 'aprovar_proposta']
    };
    var PERM = {usuarios: [], resumo: {}, acoes: {}, emps: [], uid: '', sujo: false};
    function permMoeda(v) { var n = parseFloat(String(v).replace(/\./g, '').replace(',', '.')); return isNaN(n) ? '' : n.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function permSujo(s) { PERM.sujo = s; $('#tzPermSujo').toggleClass('tz-hide', !s); }
    function permLista() {
        var q = ($('#tzPermBusca').val() || '').toLowerCase();
        var h = $.map(PERM.usuarios, function (u) {
            if (q && u.name.toLowerCase().indexOf(q) < 0) return null;
            var r = PERM.resumo[u.id], n = r ? r.n : 0;
            return '<div class="tz-pu' + (String(u.id) === String(PERM.uid) ? ' on' : '') + '" data-id="' + u.id + '"><span class="av">' + esc(u.name.substr(0, 1).toUpperCase()) + '</span><span class="nm">' + esc(u.name) + '<small>' + (n ? n + ' ação(ões)' + (r.lim !== null && r.lim !== undefined ? ' · alçada R$ ' + permMoeda(r.lim) : '') : 'sem permissões') + '</small></span><span class="tz-badge ' + (n ? 'green' : '') + '">' + n + '</span></div>';
        }).join('');
        $('#tzPermLista').html(h || '<div class="tz-sub" style="padding:14px">Nenhum usuário encontrado.</div>');
    }
    function permEditor(atual, lim, acessos) {
        var u = $.grep(PERM.usuarios, function (x) { return String(x.id) === String(PERM.uid); })[0];
        if (!u) return '<div class="tz-pvazio"><i class="fas fa-user-lock"></i><p>Selecione um usuário ao lado para definir o que ele pode fazer em Comercial e Vendas.</p></div>';
        var h = '<div class="tz-phead"><div><h3>' + esc(u.name) + '</h3><span class="tz-sub">Permissões nesta empresa</span></div><span id="tzPermSujo" class="tz-badge orange tz-hide">Alterações não salvas</span></div><div class="tz-pperfis"><span class="tz-sub">Perfis rápidos:</span>' +
            $.map(PERM_PERFIS, function (v, k) { return '<button type="button" class="tz-chip" data-perfil="' + esc(k) + '">' + esc(k) + '</button>'; }).join('') + '<button type="button" class="tz-chip" data-perfil="__todas">Marcar todas</button><button type="button" class="tz-chip" data-perfil="__nenhuma">Limpar</button></div>';
        $.each(PERM_GRUPOS, function (i, g) { h += '<div class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas ' + g.i + '"></i> ' + esc(g.t) + '</span><a href="#" class="tz-pgall">alternar grupo</a></div><div class="tz-perm">' + $.map(g.a, function (k) { return PERM.acoes[k] ? '<label><input type="checkbox" class="tz-pa" value="' + k + '"' + (atual[k] ? ' checked' : '') + '> ' + esc(PERM.acoes[k]) + '</label>' : ''; }).join('') + '</div></div>'; });
        h += '<div id="tzPermAlcada" class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas fa-coins"></i> Alçada de aprovação</span></div><div class="tz-fg"><div class="tz-f mid"><label>Valor máximo que pode aprovar (R$)</label><input class="tz-in" id="tzPermLim" value="' + esc(lim) + '" placeholder="Em branco = sem limite" inputmode="decimal"></div></div><div class="tz-sub" style="margin-top:6px">Contratos e aditivos acima desse valor precisam ser aprovados por outro usuário.</div></div>' +
            '<div class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas fa-building"></i> Empreendimentos que o usuário enxerga</span></div><div class="tz-perm">' + (PERM.emps.length ? $.map(PERM.emps, function (e) { return '<label><input type="checkbox" class="tz-pe" value="' + e.id + '"' + (acessos.indexOf(Number(e.id)) >= 0 ? ' checked' : '') + '> ' + esc(e.codigo + ' — ' + e.nome) + '</label>'; }).join('') : '<span class="tz-sub">Nenhum empreendimento.</span>') + '</div><div class="tz-sub" style="margin-top:6px">Sem nenhum marcado, o usuário enxerga todos.</div></div>' +
            '<div style="margin-top:16px;display:flex;gap:8px;align-items:center"><button type="button" class="tz-btn primary" id="tzPermSalvar"><i class="fas fa-save"></i> Salvar permissões</button><button type="button" class="tz-btn" id="tzPermDesfazer">Descartar alterações</button></div>';
        return h;
    }
    function permAtualizar() { $('#tzPermAlcada').toggleClass('tz-hide', !$('.tz-pa[value="aprovar"]').is(':checked')); }
    function carregarPermissoes(uid) {
        req('GET', C.base + '/permissoes/dados', {usuario_id: uid || ''}).then(function (r) {
            PERM.usuarios = r.usuarios; PERM.resumo = r.resumo || {}; PERM.acoes = r.acoes; PERM.emps = r.empreendimentos || []; PERM.uid = uid || '';
            var atual = {}, lim = ''; $.each(r.atuais, function (i, a) { atual[a.acao] = true; if (a.acao === 'aprovar' && a.valor_limite !== null) lim = permMoeda(a.valor_limite); });
            $('#comPermCorpo').html('<div class="tz-pm"><div class="tz-pml"><input class="tz-in" id="tzPermBusca" placeholder="Buscar usuário"><div id="tzPermLista"></div></div><div class="tz-pme" id="tzPermEd">' + permEditor(atual, lim, $.map(r.acessos || [], Number)) + '</div></div>');
            permLista(); permAtualizar(); permSujo(false);
        }, erro);
    }
    function permTrocar(uid) { if (!PERM.sujo) { carregarPermissoes(uid); return; } confirmar('Descartar alterações?', 'Há alterações não salvas para este usuário.', 'Descartar').then(function (sim) { if (sim) carregarPermissoes(uid); }); }
    $(document).on('click', '.tz-pu', function () { permTrocar($(this).data('id')); });
    $(document).on('input', '#tzPermBusca', permLista);
    $(document).on('change', '.tz-pa, .tz-pe', function () { permSujo(true); permAtualizar(); });
    $(document).on('input', '#tzPermLim', function () { permSujo(true); });
    $(document).on('blur', '#tzPermLim', function () { this.value = permMoeda(this.value); });
    $(document).on('click', '.tz-pgall', function (e) { e.preventDefault(); var cks = $(this).closest('.tz-pgrupo').find('.tz-pa'), todos = cks.length === cks.filter(':checked').length; cks.prop('checked', !todos); permSujo(true); permAtualizar(); });
    $(document).on('click', '[data-perfil]', function () { var p = $(this).data('perfil'), l = p === '__todas' ? Object.keys(PERM.acoes) : (p === '__nenhuma' ? [] : PERM_PERFIS[p]); $('.tz-pa').each(function () { $(this).prop('checked', l.indexOf(this.value) >= 0); }); permSujo(true); permAtualizar(); });
    $(document).on('click', '#tzPermDesfazer', function () { carregarPermissoes(PERM.uid); });
    $(document).on('click', '#tzPermSalvar', function () {
        var uid = PERM.uid, acoes = $('.tz-pa:checked').map(function () { return this.value; }).get(), lim = acoes.indexOf('aprovar') >= 0 ? $('#tzPermLim').val() : '', emps = $('.tz-pe:checked').map(function () { return this.value; }).get();
        var $b = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');
        req('POST', C.base + '/permissoes', {usuario_id: uid, acoes: acoes, valor_limite: lim, empreendimentos: emps}).then(function (r) { carregarPermissoes(uid); ok((r && r.message) || 'Permissões salvas.'); }, function (xhr) { $b.prop('disabled', false).html('<i class="fas fa-save"></i> Salvar permissões'); erro(xhr); });
    });

    if (C.abrirPermissoes) carregarPermissoes('');
    else if (C.abrirId) abrir(C.abrirId);
})(jQuery);
