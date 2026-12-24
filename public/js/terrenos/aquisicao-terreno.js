/* Aquisicao de Terreno: painel + area de trabalho da oportunidade (abas), tudo via jQuery/AJAX.
 * Mensagens em SweetAlert (o schmitt-swal.js coloca o Swal acima de qualquer modal/overlay). */
(function ($) {
    'use strict';
    var C = window.TZ;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var ORDEM = Object.keys(C.etapas);
    var S = {id: null, d: null, tab: 'resumo', analise: 'JURIDICA', ocupado: false};
    var TIPOS_ANALISE = {JURIDICA: 'Jurídico', URBANISTICA: 'Urbanístico', AMBIENTAL: 'Ambiental', TECNICA: 'Técnico'};
    var AREAS = {DIRETORIA: 'Diretoria'};
    /** Reconstroi o mapa chave => nome a partir do cadastro de areas da empresa (so as ativas), com a Diretoria por ultimo. */
    function atualizarAreas(lista) {
        $.each(Object.keys(AREAS), function (i, k) { delete AREAS[k]; });
        $.each(lista || [], function (i, a) { if (a.ativa == 1) AREAS[a.chave] = a.nome; });
        AREAS.DIRETORIA = 'Diretoria';
    }
    function permDaArea(k) { return k === 'DIRETORIA' ? 'aprovar' : (('parecer_' + k.toLowerCase()) in C.acoes ? 'parecer_' + k.toLowerCase() : 'analisar'); }
    var PARECERES = ['Favorável', 'Favorável com ressalva', 'Desfavorável'];

    /* ------------------------------------------------------------------ utilidades */
    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function brl(n) { return 'R$ ' + (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function dec(n, c) { return (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: c === undefined ? 2 : c, maximumFractionDigits: c === undefined ? 2 : c}); }
    function fmtData(d) {
        var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? m[3] + '/' + m[2] + '/' + m[1] : '—';
    }
    function fmtDH(d) {
        var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] : (d || '');
    }
    function url(tpl, id, sub) { return tpl.replace('__ID__', id).replace('__SUB__', sub === undefined ? '' : sub); }
    function maisDias(n) {
        var d = new Date(); d.setDate(d.getDate() + n);
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }
    function P(a) { return !!(S.d && S.d.permissoes && S.d.permissoes[a]); }
    function ativa() { return S.d && S.d.oportunidade.status === 'ATIVA'; }
    function etapa() { return S.d.oportunidade.etapa; }
    function EXI() { return !!(S.d && S.d.modalidade === 'EXISTENTE'); }
    function nomeEtapa(e) { return C.etapas[e] || (C.etapasExistente && C.etapasExistente[e]) || e; }
    function badge(txt, cor) { return '<span class="tz-badge ' + (cor || '') + '">' + esc(txt) + '</span>'; }

    function req(metodo, endereco, dados, fd) {
        var o = {url: endereco, type: metodo === 'GET' ? 'GET' : 'POST', dataType: 'json', headers: {'X-CSRF-TOKEN': token}};
        if (fd) {
            if (metodo !== 'POST') fd.append('_method', metodo);
            o.data = fd; o.processData = false; o.contentType = false;
        } else if (metodo === 'GET') {
            o.data = dados;
        } else {
            o.data = $.extend({_method: metodo}, dados);
        }
        return $.ajax(o);
    }
    function errosDe(xhr) {
        var j = xhr.responseJSON || {};
        if (j.erros) return j.erros;
        if (j.errors) { var l = []; $.each(j.errors, function (k, v) { l = l.concat(v); }); return l; }
        if (xhr.status === 403) return ['Você não tem permissão para esta ação.'];
        if (xhr.status === 419) return ['Sua sessão expirou. Recarregue a página e tente novamente.'];
        if (xhr.status === 429) return ['Muitas requisições. Aguarde alguns segundos.'];
        return ['Não foi possível concluir a operação. Tente novamente.'];
    }
    /* Destino de cada pendencia/erro: a aba onde ele se resolve. Nunca deixar o usuario procurando. */
    function alvoDe(m) {
        var t = String(m || '').toLowerCase();
        if (/constituir empreendimento/.test(t)) return {url: (C.urls && C.urls.empreendimentos) || '/empreendimentos', rotulo: 'Estruturação do Empreendimento'};
        var R = EXI() ? [
            [/valor de aquisi|despesas|data da aquisi|fonte do valor|declarad/, 'valores', 'Valores'],
            [/documento|certid|matr[íi]cula atualizada|ônus/, 'documentos', 'Documentos'],
            [/propriet[áa]rio|percentual|cadastro de clientes/, 'cadastro', 'Proprietários'],
            [/matr[íi]cula|[áa]rea|endere|munic[íi]pio|\buf\b|cart[óo]rio|nome do terreno|mapa/, 'resumo', 'Regularização']
        ] : [
            [/cl[áa]usula|revis[ãa]o jur|assinatura|minuta/, 'contrato', 'Contrato e pagamentos'],
            [/aba fechamento|concluir aquisi|escritura|registro em cart|imiss|matr[íi]cula resultante/, 'fechamento', 'Fechamento'],
            [/documento|dossi|certid|ônus/, 'documentos', 'Documentos'],
            [/pagamento|sinal|parcela|cronograma|permuta|contrato|cl[áa]usula|assinatura|minuta/, 'contrato', 'Contrato e pagamentos'],
            [/propriet[áa]rio|percentual|cadastro de clientes/, 'cadastro', 'Proprietários'],
            [/an[áa]lise|due diligence|checklist/, 'analises', 'Análises'],
            [/viabilidade|cen[áa]rio|premissa|margem|vgv/, 'viabilidade', 'Viabilidade'],
            [/parecer|aprova|al[çc]ada/, 'aprovacao', 'Pareceres e aprovação'],
            [/negocia|proposta/, 'negociacao', 'Negociação'],
            [/matr[íi]cula|[áa]rea|endere|munic[íi]pio|\buf\b|valor pedido|cart[óo]rio|nome do terreno/, 'resumo', 'Resumo']
        ];
        for (var i = 0; i < R.length; i++) if (R[i][0].test(t)) return {tab: R[i][1], rotulo: R[i][2]};
        return null;
    }
    function linkAlvo(m) {
        var a = alvoDe(m);
        if (a && a.url) return ' <a href="' + esc(a.url) + '" class="tz-lnk" style="margin-left:6px;font-weight:600;white-space:nowrap;text-decoration:underline">→ Abrir ' + esc(a.rotulo) + '</a>';
        if (!a || !S.d || (a.tab === S.tab && !pilha.length)) return '';
        return ' <a href="#" class="tz-lnk" data-irtab="' + a.tab + '" style="margin-left:6px;font-weight:600;white-space:nowrap;text-decoration:underline">→ Abrir ' + esc(a.rotulo) + '</a>';
    }
    function irPara(tab) {
        if (window.Swal && Swal.isVisible && Swal.isVisible()) Swal.close();
        while (pilha.length) pilha[pilha.length - 1].close();
        if (!S.d) return;
        S.tab = tab; render();
    }
    function erro(xhr) {
        var l = $.isArray(xhr) ? xhr : errosDe(xhr);
        var html = l.length > 1 ? '<div style="text-align:left"><b>' + esc(l[0]) + '</b><ul style="margin:8px 0 0 18px">' + l.slice(1).map(function (x) { return '<li>' + esc(x) + linkAlvo(x) + '</li>'; }).join('') + '</ul></div>' : '<div style="text-align:left">' + esc(l[0]) + linkAlvo(l[0]) + '</div>';
        return Swal.fire({title: 'Atenção', html: html, type: 'error', icon: 'error', confirmButtonText: 'Entendi'});
    }
    function ok(msg) { return Swal.fire({title: 'Sucesso', text: msg, type: 'success', icon: 'success', timer: 1600, showConfirmButton: false}); }
    function confirmar(titulo, texto, botao) {
        return Swal.fire({title: titulo, text: texto, type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: botao || 'Confirmar', cancelButtonText: 'Cancelar'})
            .then(function (r) { return !!(r && (r.value || r.isConfirmed)); });
    }
    function pedirTexto(titulo, rotulo, min) {
        return Swal.fire({
            title: titulo, input: 'textarea', inputPlaceholder: rotulo, showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Cancelar',
            inputValidator: function (v) { return (!v || v.trim().length < (min || 10)) ? 'Informe ao menos ' + (min || 10) + ' caracteres.' : null; }
        }).then(function (r) { return (r && (r.value || r.isConfirmed) && r.value) ? String(r.value).trim() : null; });
    }
    /** Executa a chamada, mostra o resultado e recarrega a oportunidade aberta. silencioso = sem aviso de sucesso (arrastes do kanban). */
    function agir(promessa, recarregar, silencioso) {
        if (S.ocupado) return $.Deferred().reject().promise();
        S.ocupado = true;
        return promessa.then(function (r) {
            S.ocupado = false;
            return (recarregar === false ? $.Deferred().resolve() : carregar(S.id)).then(function () { return silencioso ? undefined : ok(r.message); });
        }, function (xhr) { S.ocupado = false; erro(xhr); });
    }

    /* ------------------------------------------------------------------ select pesquisavel
     * Substitui o select nativo (que continua no DOM, oculto, com o valor sincronizado). Busca sem acento, por varias palavras,
     * em qualquer parte do texto, com destaque, setas/Enter/Esc e abertura para cima quando falta espaco. */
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
        function rotulo() {
            var v = String($sel.val() === null ? '' : $sel.val()), o = opts.filter(function (x) { return x.v === v; })[0];
            $txt.text(o && o.t ? o.t : 'Selecione').toggleClass('vazio', !o || v === '');
        }
        function fechar(foco) {
            if (!$pop) return;
            $pop.remove(); $pop = null; $(document).off(ns); $(window).off(ns);
            if (onScroll) { document.removeEventListener('scroll', onScroll, true); onScroll = null; }
            $btn.removeClass('aberto');
            if (foco) $btn.focus();
        }
        function escolher(i, avancar) {
            var o = filtrado[i];
            if (!o) return;
            $sel.val(o.v).trigger('change');
            fechar(true);
            if (avancar && window.schmittEnterProximo) window.schmittEnterProximo(sel);
        }
        function desenhar(q) {
            termos = semAcento(q).split(/\s+/).filter(Boolean);
            filtrado = opts.filter(function (o) {
                if (termos.length && o.v === '') return false;
                var n = semAcento(o.t);
                return termos.every(function (t) { return n.indexOf(t) >= 0; });
            });
            var atual = String($sel.val() === null ? '' : $sel.val());
            ativo = 0;
            if (!termos.length) { $.each(filtrado, function (i, o) { if (o.v === atual) ativo = i; }); }
            $pop.find('.tz-ss-n').text(comBusca ? (termos.length ? filtrado.length + ' de ' + opts.length : opts.length + ' itens') : '');
            $pop.find('.tz-ss-list').html(filtrado.length ? filtrado.map(function (o, i) {
                return '<div class="tz-ss-it' + (i === ativo ? ' on' : '') + (o.v === atual && o.v !== '' ? ' sel' : '') + (o.v === '' ? ' vazio' : '') + '" data-i="' + i + '">' + (o.t ? destacar(o.t, termos) : 'Selecione') + '</div>';
            }).join('') : '<div class="tz-ss-vz">Nada encontrado para "' + esc(q) + '"</div>');
            rolar();
        }
        function rolar() {
            var $l = $pop.find('.tz-ss-list'), $it = $l.find('.tz-ss-it.on');
            $l.find('.tz-ss-it').removeClass('on'); $it = $l.find('.tz-ss-it').eq(ativo).addClass('on');
            if ($it.length) { var t = $it.position().top + $l.scrollTop(), b = t + $it.outerHeight(); if (t < $l.scrollTop()) $l.scrollTop(t); else if (b > $l.scrollTop() + $l.innerHeight()) $l.scrollTop(b - $l.innerHeight()); }
        }
        function abrir(inicial) {
            if ($pop || sel.disabled) return;
            $pop = $('<div class="tz-ss-pop"><div class="tz-ss-sb"' + (comBusca ? '' : ' style="display:none"') + '><input class="tz-ss-q" type="text" placeholder="Pesquisar..." autocomplete="off"><span class="tz-ss-n"></span></div><div class="tz-ss-list" tabindex="-1"></div></div>').appendTo('body');
            var r = $btn[0].getBoundingClientRect(), largura = Math.max(r.width, 240), abaixo = window.innerHeight - r.bottom, estilo = {left: Math.min(r.left, Math.max(8, window.innerWidth - largura - 8)), width: largura};
            if (abaixo < 300 && r.top > abaixo) { estilo.bottom = window.innerHeight - r.top + 4; $pop.find('.tz-ss-list').css('max-height', Math.min(260, r.top - 70)); }
            else { estilo.top = r.bottom + 4; $pop.find('.tz-ss-list').css('max-height', Math.min(260, Math.max(120, abaixo - 70))); }
            $pop.css(estilo);
            $btn.addClass('aberto');
            var $q = $pop.find('.tz-ss-q');
            if (inicial) $q.val(inicial);
            desenhar($q.val());
            (comBusca ? $q : $pop.find('.tz-ss-list')).focus();
            $q.on('input', function () { desenhar(this.value); });
            $pop.on('mousedown', '.tz-ss-it', function (e) { e.preventDefault(); escolher(Number($(this).data('i')), false); });
            $pop.on('mousemove', '.tz-ss-it', function () { var i = Number($(this).data('i')); if (i !== ativo) { ativo = i; rolar(); } });
            $pop.on('keydown', function (e) {
                var k = e.key;
                if (k === 'ArrowDown') { ativo = Math.min(filtrado.length - 1, ativo + 1); rolar(); }
                else if (k === 'ArrowUp') { ativo = Math.max(0, ativo - 1); rolar(); }
                else if (k === 'PageDown') { ativo = Math.min(filtrado.length - 1, ativo + 8); rolar(); }
                else if (k === 'PageUp') { ativo = Math.max(0, ativo - 8); rolar(); }
                else if (k === 'Home' && !comBusca) { ativo = 0; rolar(); }
                else if (k === 'End' && !comBusca) { ativo = Math.max(0, filtrado.length - 1); rolar(); }
                else if (k === 'Enter') { escolher(ativo, true); }
                else if (k === 'Escape') { fechar(true); }
                else if (k === 'Tab') { escolher(ativo, false); }
                else return;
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
        $sel.on('change', rotulo);
        rotulo();
    }

    /* ------------------------------------------------------------------ modal e formularios */
    var pilha = [];
    function modal(titulo, corpo, opts) {
        opts = opts || {};
        var $bg = $('<div class="tz-modal-bg"><div class="tz-modal' + (opts.sm ? ' sm' : '') + (opts.wide ? ' wide' : '') + '"><div class="tz-mh"><b>' + esc(titulo) + '</b><button type="button" class="tz-btn sm" data-x>✕</button></div><div class="tz-mb">' + corpo + '</div><div class="tz-mf"></div></div></div>');
        var $f = $bg.find('.tz-mf');
        var m = {$el: $bg, close: function () { $bg.remove(); pilha.pop(); }};
        $bg.on('click', '[data-x]', m.close);
        $.each(opts.botoes || [], function (i, b) {
            var $b = $('<button type="button" class="tz-btn ' + (b.cls || '') + '">' + b.t + '</button>');
            $b.on('click', function () { b.fn(m, $b); });
            $f.append($b);
        });
        if (!(opts.botoes || []).length) $f.hide();
        $bg.appendTo('body');
        $bg.find('select').each(function () { selectPesquisavel(this); });
        pilha.push(m);
        return m;
    }
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape' && pilha.length && !$('.swal2-container').length && !$('.tz-ss-pop').length) pilha[pilha.length - 1].close();
    });

    /** Campo: {n, l, t: text|money|num|date|select|textarea|check|ro, c: code|mid|desc|full, o: [..], v: valor, ph} */
    function campo(f, v) {
        if (f.sep) return '<div class="tz-sep">' + esc(f.sep) + '</div>';
        var val = v[f.n] === undefined || v[f.n] === null ? (f.v === undefined ? '' : f.v) : v[f.n];
        var cls = 'tz-f ' + (f.c || '');
        var h = '<div class="' + cls + '"><label>' + esc(f.l) + '</label>';
        if (f.t === 'select') {
            h += '<select class="tz-sel sem-chosen" name="' + f.n + '"' + (f.ro ? ' disabled' : '') + '>' + (f.vazio === false ? '' : '<option value="">Selecione</option>') + $.map(f.o, function (o) {
                var id = typeof o === 'object' ? o.id : o, nm = typeof o === 'object' ? o.nome : o;
                return '<option value="' + esc(id) + '"' + (String(id) === String(val) ? ' selected' : '') + '>' + esc(nm) + '</option>';
            }).join('') + '</select>';
        } else if (f.t === 'textarea') {
            h += '<textarea class="tz-ta" rows="' + (f.rows || 3) + '" name="' + f.n + '" placeholder="' + esc(f.ph || '') + '">' + esc(val) + '</textarea>';
        } else if (f.t === 'check') {
            h += '<label style="font-weight:600;text-transform:none;font-size:12px"><input type="checkbox" name="' + f.n + '" value="1"' + (val && val !== '0' ? ' checked' : '') + '> ' + esc(f.txt || '') + '</label>';
        } else if (f.t === 'mapa') {
            h += '<div style="display:flex;gap:8px"><input class="tz-in" type="text" name="' + f.n + '" value="' + esc(val) + '" placeholder="' + esc(f.ph || '') + '"' + (f.max ? ' maxlength="' + f.max + '"' : '') + '>' +
                '<button type="button" class="tz-btn" data-mapa style="white-space:nowrap"><i class="fas fa-map-marker-alt"></i> Marcar no mapa</button></div>';
        } else {
            var tipo = f.t === 'date' ? 'date' : 'text';
            var extra = f.t === 'money' ? ' inputmode="decimal" data-money' : (f.t === 'num' ? ' inputmode="numeric"' : '');
            if (f.t === 'money' && val !== '' && !isNaN(Number(val))) val = dec(val);
            h += '<input class="tz-in" type="' + tipo + '" name="' + f.n + '" value="' + esc(val) + '" placeholder="' + esc(f.ph || '') + '"' + extra + (f.max ? ' maxlength="' + f.max + '"' : '') + (f.ro ? ' readonly' : '') + '>';
        }
        return h + '</div>';
    }
    $(document).on('blur', '.tz-modal [data-money]', function () {
        var t = String(this.value || '').replace(/[^0-9,.\-]/g, '');
        if (!t) return;
        if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.');
        else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
        var n = parseFloat(t);
        if (!isNaN(n)) this.value = dec(n);
    });
    function coletar($m) {
        var o = {};
        $m.find('[name]').each(function () {
            if (this.type === 'checkbox') { o[this.name] = this.checked ? 1 : 0; return; }
            o[this.name] = $(this).val();
        });
        return o;
    }
    /** Modal de formulario padrao. enviar(dados) -> promessa de req(); sucesso recarrega e confirma. */
    function formModal(titulo, campos, valores, enviar, opts) {
        opts = opts || {};
        var corpo = (opts.aviso ? '<div class="tz-alert">' + opts.aviso + '</div>' : '') + '<div class="tz-fg">' + $.map(campos, function (f) { return campo(f, valores || {}); }).join('') + '</div>';
        return modal(titulo, corpo, {
            sm: opts.sm,
            botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: opts.ok || 'Salvar', cls: opts.cls || 'primary', fn: function (m) {
                var dados = coletar(m.$el);
                var chamada = enviar(dados);
                if (!chamada) return;
                if (S.ocupado) return;
                S.ocupado = true;
                chamada.then(function (r) {
                    S.ocupado = false; m.close();
                    var depois = opts.depois ? opts.depois(r) : (S.id ? carregar(S.id) : $.Deferred().resolve());
                    $.when(depois).then(function () { ok(r.message); });
                }, function (xhr) { S.ocupado = false; erro(xhr); });
            }}]
        });
    }

    /* ------------------------------------------------------------------ mapa (Leaflet + Nominatim, sem chave de API) */
    function extrairCoord(t) {
        t = String(t || '');
        var m = t.match(/@(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)/) || t.match(/^\s*(-?\d+(?:[.,]\d+)?)\s*[;,]\s*(-?\d+(?:[.,]\d+)?)\s*$/);
        if (!m) return null;
        var la = parseFloat(String(m[1]).replace(',', '.')), ln = parseFloat(String(m[2]).replace(',', '.'));
        return (isFinite(la) && isFinite(ln) && Math.abs(la) <= 90 && Math.abs(ln) <= 180 && (Math.abs(la) > 1e-7 || Math.abs(ln) > 1e-7)) ? {lat: la, lng: ln} : null;
    }
    function linkMapa(v) {
        var c = extrairCoord(v);
        if (/^https?:/i.test(v)) return '<a href="' + esc(v) + '" target="_blank" rel="noopener noreferrer">' + esc(v) + '</a>';
        if (c) return esc(v) + ' · <a href="https://www.google.com/maps?q=' + c.lat + ',' + c.lng + '" target="_blank" rel="noopener noreferrer">Abrir no mapa</a>';
        return esc(v);
    }
    function nominatim(p) {
        return $.getJSON('https://nominatim.openstreetmap.org/search', $.extend({format: 'jsonv2', limit: 1, countrycodes: 'br', 'accept-language': 'pt-BR'}, p)).then(function (l) {
            return l.length ? {lat: Number(l[0].lat), lng: Number(l[0].lon)} : null;
        });
    }
    function abrirMapa($form, $input) {
        if (!window.L) { erro(['Não foi possível carregar a biblioteca do mapa. Verifique a conexão com a internet.']); return; }
        var ini = extrairCoord($input.val()), ponto = ini, marcador = null, mapa = null, poligono = null, areaM2 = null, linha = null, frenteM = null;
        var m = modal('Marcar localização no mapa',
            '<div class="tz-f full" style="margin-bottom:8px"><span id="tzMapaSt" class="tz-sub">Clique no mapa ou arraste o marcador para definir o ponto. Para medir a área, use a ferramenta de polígono ou retângulo (canto esquerdo do mapa).</span></div>' +
            '<div id="tzMapa" style="flex:1;min-height:300px;border-radius:8px;border:1px solid #cad7e2"></div>' +
            '<div class="tz-fg" style="margin-top:10px"><div class="tz-f code"><label>Latitude</label><input class="tz-in" id="tzMapaLat"></div><div class="tz-f code"><label>Longitude</label><input class="tz-in" id="tzMapaLng"></div><div class="tz-f mid"><label>Área do desenho (m²)</label><input class="tz-in" id="tzMapaArea" readonly placeholder="Desenhe o terreno"></div><div class="tz-f mid"><label>Frente (m)</label><input class="tz-in" id="tzMapaFrente" readonly placeholder="Trace a frente"></div></div>', {
                botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: 'Usar este ponto', cls: 'primary', fn: function (mm) {
                    if (!ponto) { erro(['Marque um ponto no mapa antes de continuar.']); return; }
                    $input.val(ponto.lat.toFixed(7) + ', ' + ponto.lng.toFixed(7)); mm.close();
                    var aplicar = function (campo, rotulo, valor, un) {
                        var $a = $form.find('[name="' + campo + '"]'), novo = dec(valor), atual = $.trim($a.val());
                        if (!$a.length) return $.Deferred().resolve();
                        if (!atual || atual === '0,00') { $a.val(novo); return $.Deferred().resolve(); }
                        return confirmar(rotulo, 'O desenho mede ' + novo + ' ' + un + '. Substituir o valor atual (' + atual + ' ' + un + ')?', 'Substituir').then(function (s) { if (s) $a.val(novo); });
                    };
                    $.when(areaM2 ? aplicar('area_total', 'Área total', areaM2, 'm²') : null).then(function () { return frenteM ? aplicar('frente', 'Frente', frenteM, 'm') : null; });
                }}]
            });
        m.$el.css({padding: '8px'}).find('.tz-modal').css({width: '100%', height: 'calc(100vh - 16px)', margin: 0, display: 'flex', 'flex-direction': 'column'});
        m.$el.find('.tz-mb').css({flex: 1, 'min-height': 0, display: 'flex', 'flex-direction': 'column', padding: '10px 18px'});
        m.$el.find('.tz-mh,.tz-mf').css('padding', '8px 18px');
        function st(t, e) { $('#tzMapaSt').text(t).css('color', e ? '#c0392b' : ''); }
        function mostrar(p) { ponto = p; $('#tzMapaLat').val(p.lat.toFixed(7)); $('#tzMapaLng').val(p.lng.toFixed(7)); }
        function colocar(p) {
            if (!marcador) { marcador = L.marker([p.lat, p.lng], {draggable: true}).addTo(mapa); marcador.on('dragend', function (e) { mostrar(e.target.getLatLng()); }); } else marcador.setLatLng([p.lat, p.lng]);
            mostrar({lat: p.lat, lng: p.lng});
        }
        mapa = L.map('tzMapa', {maxZoom: 20}).setView(ini ? [ini.lat, ini.lng] : [-27.25, -50], ini ? 16 : 7);
        var esri = 'https://server.arcgisonline.com/ArcGIS/rest/services/';
        var ruas = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {subdomains: ['a', 'b', 'c'], maxNativeZoom: 19, maxZoom: 20, attribution: '&copy; OpenStreetMap contributors'});
        var sat = L.layerGroup([L.tileLayer(esri + 'World_Imagery/MapServer/tile/{z}/{y}/{x}', {maxNativeZoom: 18, maxZoom: 20, attribution: 'Imagens &copy; Esri, Maxar'}), L.tileLayer(esri + 'Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}', {maxNativeZoom: 18, maxZoom: 20}), L.tileLayer(esri + 'Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', {maxNativeZoom: 18, maxZoom: 20})]);
        sat.addTo(mapa);
        L.control.layers({'Satélite com nomes': sat, 'Mapa de ruas': ruas}, null, {position: 'topright', collapsed: false}).addTo(mapa);
        mapa.on('click', function (e) { colocar(e.latlng); });
        if (mapa.pm && window.turf) {
            mapa.pm.setLang('pt_br');
            mapa.pm.addControls({position: 'topleft', drawMarker: false, drawCircleMarker: false, drawPolyline: true, drawCircle: false, drawText: false, drawRectangle: true, drawPolygon: true, cutPolygon: false, rotateMode: false, dragMode: false});
            var calcular = function () {
                if (!poligono) { areaM2 = null; $('#tzMapaArea').val(''); return; }
                var gj = poligono.toGeoJSON();
                areaM2 = Math.round(turf.area(gj) * 100) / 100;
                $('#tzMapaArea').val(dec(areaM2));
                if (!ponto) { var c = turf.centroid(gj).geometry.coordinates; colocar({lat: c[1], lng: c[0]}); }
                st('Área calculada pelo desenho. Ajuste os vértices se necessário.');
            };
            var medirLinha = function () {
                if (!linha) { frenteM = null; $('#tzMapaFrente').val(''); return; }
                frenteM = Math.round(turf.length(linha.toGeoJSON(), {units: 'kilometers'}) * 100000) / 100;
                $('#tzMapaFrente').val(dec(frenteM));
                linha.setTooltipContent(dec(frenteM) + ' m');
                st('Frente medida pelo traçado. Ajuste os vértices se necessário.');
            };
            mapa.on('pm:create', function (e) {
                if (e.shape === 'Line') {
                    if (linha) mapa.removeLayer(linha);
                    linha = e.layer;
                    linha.bindTooltip('', {permanent: true, direction: 'center'});
                    linha.on('pm:edit', medirLinha);
                    medirLinha();
                    return;
                }
                if (poligono) mapa.removeLayer(poligono);
                poligono = e.layer;
                poligono.on('pm:edit', calcular);
                calcular();
            });
            mapa.on('pm:remove', function (e) {
                if (e.layer === poligono) { poligono = null; calcular(); }
                if (e.layer === linha) { linha = null; medirLinha(); }
            });
        }
        setTimeout(function () { mapa.invalidateSize(true); }, 150);
        m.$el.on('change', '#tzMapaLat,#tzMapaLng', function () {
            var la = parseFloat(String($('#tzMapaLat').val()).replace(',', '.')), ln = parseFloat(String($('#tzMapaLng').val()).replace(',', '.'));
            var c = extrairCoord(la + ',' + ln);
            if (!c) { st('Coordenadas inválidas.', true); return; }
            colocar(c); mapa.setView([c.lat, c.lng], Math.max(mapa.getZoom(), 16));
        });
        if (ini) { colocar(ini); return; }
        var v = function (n) { return $.trim($form.find('[name="' + n + '"]').val() || ''); };
        var rua = v('endereco'), bai = v('bairro'), mun = v('municipio'), uf = v('uf'), tent = [];
        if (rua && mun) tent.push([16, {street: rua.replace(/\s*,\s*/, ' '), city: mun, state: uf}], [14, {q: [rua, bai, mun, uf, 'Brasil'].filter(Boolean).join(', ')}]);
        if (mun) tent.push([13, {city: mun, state: uf}]);
        if (!tent.length) return;
        st('Buscando endereço...');
        (function tenta(i) {
            if (i >= tent.length) { st('Endereço não encontrado. Clique no mapa para marcar o ponto.', true); return; }
            nominatim(tent[i][1]).then(function (p) {
                if (!p) return tenta(i + 1);
                mapa.setView([p.lat, p.lng], tent[i][0]); colocar(p);
                st(tent[i][0] >= 15 ? 'Endereço localizado. Ajuste o marcador se necessário.' : 'Localização aproximada. Ajuste o marcador.');
            }, function () { st('Não foi possível consultar o endereço agora. Clique no mapa para marcar o ponto.', true); });
        })(0);
    }
    $(document).on('click', '[data-mapa]', function () {
        var $f = $(this).closest('.tz-modal');
        abrirMapa($f, $(this).siblings('input'));
    });

    /* ------------------------------------------------------------------ carga */
    function carregar(id) {
        return req('GET', url(C.urls.dados, id)).then(function (r) {
            S.id = id; S.d = r; atualizarAreas(r.areas_parecer); render(); if (S.piModal) piModal(S.piArea);
        }, function (xhr) { erro(xhr); });
    }
    function abrir(id) {
        $('#tzPainel,#tzPerm').addClass('tz-hide');
        $('#tzDetalhe').removeClass('tz-hide').html('<div class="tz-sub" style="padding:30px">Carregando...</div>');
        S.tab = 'resumo';
        carregar(id).then(null, voltar);
    }
    function voltar() {
        S.id = null; S.d = null;
        window.location.href = window.location.pathname + window.location.search;
    }

    /* ------------------------------------------------------------------ render geral */
    function render() {
        var d = S.d, o = d.oportunidade, i = ORDEM.indexOf(o.etapa);
        var h = '<div class="tz-head"><div><h1>' + esc(o.codigo) + ' • ' + esc(o.nome) + '</h1><p>' + esc((o.municipio || '') + (o.uf ? '/' + o.uf : '')) + ' · ' +
            (o.status !== 'ATIVA' ? badge(o.status === 'CONCLUIDA' ? 'Concluída' : (o.status === 'RECUSADA' ? 'Recusada' : 'Cancelada'), o.status === 'CONCLUIDA' ? 'green' : 'red') : badge(nomeEtapa(o.etapa), 'blue')) + (EXI() ? ' ' + badge('Já adquirido') : '') + '</p></div><div class="tz-actions">' + botoesTopo() + '</div></div>';
        var ETAPAS = EXI() ? Object.keys(C.etapasExistente).slice(0, -1) : ORDEM.slice(0, -1), IDX = EXI() ? (o.status === 'CONCLUIDA' ? 9 : Math.max(0, ETAPAS.indexOf(o.etapa))) : i;
        h += '<div class="tz-card tz-flow">' + $.map(ETAPAS, function (e, k) {
            var cls = o.status === 'CONCLUIDA' || k < IDX ? 'done' : (k === IDX ? 'current' : '');
            return '<div class="tz-step ' + cls + '">' + (k + 1) + '. ' + esc(nomeEtapa(e)) + '</div>' + (k < ETAPAS.length - 1 ? '<span class="tz-arrow">→</span>' : '');
        }).join('') + '</div>';
        var abas = [['resumo', 'Resumo'], ['cadastro', 'Proprietários'], ['analises', 'Análises'], ['documentos', 'Documentos'], ['viabilidade', 'Viabilidade'], ['aprovacao', 'Pareceres e aprovação'], ['negociacao', 'Negociação'], ['contrato', 'Contrato e pagamentos'], ['fechamento', 'Fechamento'], ['historico', 'Histórico']];
        if (EXI()) abas = [['resumo', 'Regularização'], ['cadastro', 'Proprietários'], ['documentos', 'Documentos'], ['valores', 'Valores'], ['historico', 'Histórico']];
        abas = $.grep(abas, function (a) { return abaLiberada(a[0]); });
        if (!abaLiberada(S.tab)) S.tab = 'resumo';
        h += '<div class="tz-card"><div class="tz-tabs">' + $.map(abas, function (a) { return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</div><div class="tz-body" id="tzAba"></div></div>';
        $('#tzDetalhe').html(h);
        $('#tzAba').html(aba());
    }
    /** A aba so aparece quando a linha do tempo chega na etapa dela; se o terreno retornar, volta a ficar oculta (nada e apagado). */
    function abaLiberada(aba) {
        var regra = {analises: 'DUE_DILIGENCE', documentos: 'DUE_DILIGENCE', aprovacao: 'VIABILIDADE', viabilidade: 'VIABILIDADE', negociacao: 'NEGOCIACAO', contrato: 'CONTRATO', fechamento: 'FECHAMENTO'}[aba];
        return !regra || ORDEM.indexOf(etapa()) >= ORDEM.indexOf(regra);
    }
    function botoesTopo() {
        var d = S.d, o = d.oportunidade, b = '<button type="button" class="tz-btn" id="tzVoltar"><i class="fas fa-arrow-left"></i> Painel</button>';
        if (!ativa()) return b;
        if (EXI()) {
            if (P('fechar')) b += ' <button type="button" class="tz-btn success" id="tzRegConcluir"' + ((d.pendencias || []).length ? ' disabled title="Resolva as pendências para concluir"' : '') + '><i class="fas fa-check"></i> Concluir regularização</button>';
            if (P('avancar')) b += ' <button type="button" class="tz-btn danger" id="tzCancelar"><i class="fas fa-ban"></i> Cancelar</button>';
            return b;
        }
        var et = o.etapa;
        if (P('avancar') && ['OPORTUNIDADE', 'TRIAGEM', 'DUE_DILIGENCE', 'NEGOCIACAO', 'CONTRATO'].indexOf(et) >= 0) b += ' <button type="button" class="tz-btn primary" id="tzAvancar"><i class="fas fa-arrow-right"></i> Avançar para ' + esc(C.etapas[d.proxima]) + '</button>';
        if (P('preparar_aprovacao') && et === 'VIABILIDADE') b += ' <button type="button" class="tz-btn primary" id="tzPreparar"><i class="fas fa-paper-plane"></i> Enviar para aprovação</button>';
        if (P('aprovar') && et === 'APROVACAO') b += ' <button type="button" class="tz-btn success" id="tzDecidir"><i class="fas fa-check"></i> Decidir aprovação</button>';
        if (P('avancar') && ORDEM.indexOf(et) > 0 && ['FECHAMENTO', 'CONCLUIDA'].indexOf(et) < 0) b += ' <button type="button" class="tz-btn" id="tzRetornar"><i class="fas fa-undo"></i> Retornar</button>';
        if (P('avancar')) b += ' <button type="button" class="tz-btn danger" id="tzCancelar"><i class="fas fa-ban"></i> Cancelar</button>';
        return b;
    }
    function aba() {
        var f = {resumo: function () { return EXI() ? tRegularizacao() : tResumo(); }, valores: tValores, cadastro: tCadastro, analises: tAnalises, viabilidade: tViabilidade, documentos: tDocumentos, aprovacao: tAprovacao, negociacao: tNegociacao, contrato: tContrato, fechamento: tFechamento, historico: tHistorico}[S.tab];
        return f ? f() : '';
    }
    function pendenciasHtml() {
        var p = S.d.pendencias || [];
        if (!ativa()) return '';
        if (!p.length) return '<div class="tz-alert ok">' + (EXI() ? 'Sem pendências: a regularização pode ser concluída.' : 'Sem pendências para a etapa atual: a oportunidade pode avançar.') + '</div>';
        return '<div class="tz-alert"><b>Pendências da etapa ' + esc(nomeEtapa(etapa())) + ':</b><ul>' + p.map(function (x) { return '<li>' + esc(x) + linkAlvo(x) + '</li>'; }).join('') + '</ul></div>';
    }

    /* ------------------------------------------------------------------ abas */
    function tResumo() {
        var d = S.d, o = d.oportunidade, m2 = o.area_total > 0 ? o.valor_pedido / o.area_total : 0;
        var h = pendenciasHtml();
        h += '<div class="tz-mini"><div><span>Valor pedido</span><b>' + brl(o.valor_pedido) + '</b></div><div><span>Preço por m²</span><b>' + brl(m2) + '</b></div><div><span>Área total / aproveitável</span><b>' + dec(o.area_total, 0) + ' / ' + (o.area_aproveitavel ? dec(o.area_aproveitavel, 0) : '—') + ' m²</b></div><div><span>Score preliminar</span><b>' + (o.score !== null ? o.score + '/100' : '—') + '</b></div></div>';
        h += '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Dados da oportunidade</h3>' + (P('criar') && ativa() ? '<button type="button" class="tz-btn sm" id="tzEditar"><i class="fas fa-pen"></i> Editar</button>' : '') + '</div>';
        h += '<div class="tz-tw"><table class="tz-tbl"><tbody>' +
            lin('Origem', o.origem) + lin('Responsável', o.responsavel) + lin('Prioridade', o.prioridade) + lin('Endereço', [o.endereco, o.bairro].filter(Boolean).join(' - ')) +
            lin('Matrícula / cartório', [o.matricula, o.cartorio].filter(Boolean).join(' · ')) + lin('Tipo de negócio', o.tipo_negocio) + lin('Entrada proposta', o.entrada_proposta ? brl(o.entrada_proposta) : '') +
            lin('Parcelamento', o.parcelamento) + lin('Validade da oferta', o.validade_oferta ? fmtData(o.validade_oferta) : '') +
            lin('Mapa', o.mapa_url ? linkMapa(o.mapa_url) : '', true) +
            lin('Descrição', o.descricao) + (o.motivo_encerramento ? lin('Motivo do encerramento', o.motivo_encerramento) : '') + (o.ca_cod ? lin('Empreendimento (código)', o.ca_cod) : '') +
            '</tbody></table></div>';
        if (P('excluir') && ativa()) h += '<div style="margin-top:14px"><button type="button" class="tz-btn danger sm" id="tzExcluir"><i class="fas fa-trash"></i> Excluir oportunidade (somente sem vínculos)</button></div>';
        return h;
    }
    function lin(k, v, html) { return '<tr><td class="tz-sub tz-nw" style="width:210px">' + esc(k) + '</td><td>' + (v === null || v === undefined || v === '' ? '—' : (html ? v : esc(v))) + '</td></tr>'; }

    function tCadastro() {
        var d = S.d, h = '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Proprietários</h3>' + (P('criar') && ativa() ? '<button type="button" class="tz-btn primary sm" id="tzPropNovo"><i class="fas fa-plus"></i> Proprietário</button>' : '') + '</div>';
        h += '<div class="tz-tw"><table class="tz-tbl"><thead><tr><th>Nome / razão social</th><th>CPF/CNPJ</th><th>Contato</th><th>Representante</th><th>%</th><th>Cadastro</th><th></th></tr></thead><tbody>';
        h += d.proprietarios.length ? $.map(d.proprietarios, function (p) {
            return '<tr><td><b>' + esc(p.nome) + '</b> ' + (p.principal == 1 ? badge('Principal', 'blue') : '') + '</td><td class="tz-nw">' + esc(p.cpf_cnpj || '—') + '</td><td>' + esc([p.telefone, p.email].filter(Boolean).join(' · ') || '—') + '</td><td>' + esc(p.representante || '—') + '</td><td class="tz-nw">' + dec(p.percentual) + '%</td><td>' + (p.cli_cod ? 'Cód. ' + esc(p.cli_cod) : badge('Sem vínculo', 'orange')) + '</td><td class="tz-ib">' +
                (P('criar') && ativa() ? (p.cli_cod ? '' : '<button class="tz-btn sm primary" data-prop-cad="' + p.id + '" title="Cadastrar em clientes/fornecedores"><i class="fas fa-user-plus"></i> Cadastrar</button>') + '<button class="tz-btn sm" data-prop-ed="' + p.id + '">Editar</button><button class="tz-btn sm danger" data-prop-rm="' + p.id + '">Remover</button>' : '') + '</td></tr>';
        }).join('') : '<tr><td colspan="7" class="tz-sub">Nenhum proprietário cadastrado.</td></tr>';
        return h + '</tbody></table></div><p class="tz-sub" style="margin-top:10px">Vincule o proprietário ao cadastro de clientes/fornecedores: o vínculo do principal é exigido para gerar o contas a pagar.</p>';
    }

    function tAnalises() {
        var d = S.d, h = '<div class="tz-chips">' + $.map(TIPOS_ANALISE, function (nome, k) { return '<button type="button" class="tz-chip' + (S.analise === k ? ' active' : '') + '" data-an="' + k + '">' + nome + '</button>'; }).join('') + '</div>';
        if (!d.analises.length) return h + '<div class="tz-alert">O checklist de análises é gerado ao avançar da Triagem para a Due diligence.</div>';
        var itens = d.analises.filter(function (a) { return a.tipo === S.analise; });
        h += '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Análise ' + TIPOS_ANALISE[S.analise].toLowerCase() + '</h3>' + (P('analisar') && ativa() ? '<button type="button" class="tz-btn sm" id="tzAnNova"><i class="fas fa-plus"></i> Item</button>' : '') + '</div>';
        var edita = P('analisar') && ativa();
        h += (edita ? '<p class="tz-sub" style="margin:0 0 10px">Arraste os cartões entre as colunas para mudar a situação do item. A observação é opcional.</p>' : '') + '<div class="tz-kbw"><div class="tz-kb n6">';
        h += $.map(C.situacoesAnalise, function (sit) {
            var cor = sit === 'Conforme' || sit === 'Dispensado' ? 'green' : (sit === 'Não conforme' ? 'red' : (sit === 'Em análise' ? 'blue' : 'orange'));
            var col = itens.filter(function (a) { return a.situacao === sit; });
            return '<div class="tz-kcol" data-kind="an" data-sit="' + esc(sit) + '"><div class="tz-kh">' + badge(sit, cor) + '<span class="tz-sub">' + col.length + '</span></div><div class="tz-kbody">' + (col.length ? $.map(col, function (a) {
                return '<div class="tz-kcard" data-kind="an" data-id="' + a.id + '"' + (edita ? ' draggable="true"' : '') + '><b>' + esc(a.item) + '</b>' + (a.bloqueador == 1 ? '<div>' + badge('Bloqueador', 'red') + '</div>' : '') +
                    (a.resultado ? '<div class="tz-sub">' + esc(a.resultado) + '</div>' : '') + (a.responsavel || a.data_analise ? '<div class="tz-sub">' + esc([a.responsavel, a.data_analise ? fmtData(a.data_analise) : ''].filter(Boolean).join(' · ')) + '</div>' : '') +
                    (edita ? '<div class="tz-ib"><button class="tz-btn sm" data-an-ed="' + a.id + '">Editar</button></div>' : '') + '</div>';
            }).join('') : '<div class="tz-sub" style="text-align:center;padding:10px">Nenhum item</div>') + '</div></div>';
        }).join('') + '</div></div>';
        return h;
    }

    function tViabilidade() {
        var d = S.d, v = d.viabilidades[0], h = '';
        var pode = P('analisar') && ativa() && ['DUE_DILIGENCE', 'VIABILIDADE'].indexOf(etapa()) >= 0;
        if (v) {
            h += '<div class="tz-mini"><div><span>VGV (V' + v.versao + ')</span><b>' + brl(v.vgv) + '</b></div><div><span>Custo total projetado</span><b>' + brl(v.custo_total) + '</b></div><div><span>Margem projetada</span><b style="color:' + (v.margem >= 12 ? '#20976b' : '#d94c61') + '">' + dec(v.margem) + '%</b></div><div><span>TIR anual (prazo ' + v.prazo_meses + ' m)</span><b>' + (v.tir_anual !== null ? dec(v.tir_anual) + '%' : 'n/d') + '</b></div></div>';
            h += '<div class="tz-tw"><table class="tz-tbl"><thead><tr><th>Componente</th><th class="tz-r">Valor</th><th class="tz-r">% do VGV</th></tr></thead><tbody>' + [['Terreno + despesas', v.custo_terreno], ['Construção', v.custo_construcao], ['Projetos, licenças e administração', v.custo_projetos], ['Comercial, tributos e financeiro', v.custo_comercial]].map(function (r) {
                return '<tr><td>' + r[0] + '</td><td class="tz-r">' + brl(r[1]) + '</td><td class="tz-r">' + (v.vgv > 0 ? dec(r[1] / v.vgv * 100) : '0,00') + '%</td></tr>';
            }).join('') + '</tbody></table></div>';
            if (v.premissas) h += '<p class="tz-sub" style="margin-top:8px"><b>Premissas:</b> ' + esc(v.premissas) + '</p>';
            h += '<p class="tz-sub">Versão ' + v.versao + ' · ' + (v.congelada == 1 ? 'congelada por ' + esc(v.congelada_por) + ' em ' + fmtDH(v.congelada_em) : 'em elaboração') + '. TIR: terreno no mês 0, demais custos lineares no prazo e receita linear a partir de 1/3 do prazo.</p>';
        } else h += '<div class="tz-alert">Nenhum cenário de viabilidade elaborado.</div>';
        h += '<div class="tz-ib" style="justify-content:flex-start;margin:10px 0">' + (pode ? '<button class="tz-btn primary sm" id="tzVbSalvar"><i class="fas fa-calculator"></i> ' + (v && v.congelada != 1 ? 'Editar cenário' : (v ? 'Nova versão' : 'Elaborar cenário')) + '</button>' : '') +
            (pode && v && v.congelada != 1 ? '<button class="tz-btn sm" data-vb-cg="' + v.id + '"><i class="fas fa-snowflake"></i> Congelar V' + v.versao + '</button>' : '') + '</div>';
        if (d.viabilidades.length > 1) {
            h += '<h3 style="font-size:13px;font-weight:800;margin:14px 0 8px">Versões anteriores</h3><div class="tz-tw"><table class="tz-tbl"><thead><tr><th>Versão</th><th>VGV</th><th>Custo total</th><th>Margem</th><th>TIR</th><th>Situação</th></tr></thead><tbody>' + d.viabilidades.map(function (x) {
                return '<tr><td>V' + x.versao + '</td><td>' + brl(x.vgv) + '</td><td>' + brl(x.custo_total) + '</td><td>' + dec(x.margem) + '%</td><td>' + (x.tir_anual !== null ? dec(x.tir_anual) + '%' : 'n/d') + '</td><td>' + (x.congelada == 1 ? badge('Congelada', 'green') : badge('Rascunho', 'orange')) + '</td></tr>';
            }).join('') + '</tbody></table></div>';
        }
        return h;
    }

    function tDocumentos() {
        var d = S.d, h = '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Dossiê do terreno</h3>' + (P('analisar') && ativa() ? '<button type="button" class="tz-btn primary sm" id="tzDocNovo"><i class="fas fa-plus"></i> Documento</button>' : '') + '</div>';
        if (!d.documentos.length) return h + '<div class="tz-alert">O dossiê documental é gerado ao avançar da Triagem para a Due diligence.</div>';
        var edita = P('analisar') && ativa();
        var colunas = [['Pendente', 'orange'], ['Recebido', 'blue'], ['Válido', 'green'], ['Dispensado', 'green']];
        h += (edita ? '<p class="tz-sub" style="margin:0 0 10px">Arraste os cartões entre as colunas para mudar a situação do documento.</p>' : '') + '<div class="tz-kb">' + $.map(colunas, function (c) {
            var itens = d.documentos.filter(function (x) { return x.situacao === c[0]; });
            return '<div class="tz-kcol" data-sit="' + c[0] + '"><div class="tz-kh">' + badge(c[0], c[1]) + '<span class="tz-sub">' + itens.length + '</span></div><div class="tz-kbody">' + (itens.length ? $.map(itens, function (x) {
                var venc = x.situacao_efetiva === 'Vencido';
                return '<div class="tz-kcard" data-id="' + x.id + '"' + (edita ? ' draggable="true"' : '') + '><b>' + esc(x.tipo) + '</b><div>' +
                    (x.bloqueador == 1 ? badge('Bloqueador', 'red') : (x.obrigatorio == 1 ? badge('Obrigatório', 'orange') : '')) + (venc ? ' ' + badge('Vencido', 'red') : '') + (x.versao > 0 ? ' ' + badge('V' + x.versao) : '') + '</div>' +
                    (x.nome_arquivo ? '<div class="tz-sub">' + esc(x.nome_arquivo) + '</div>' : '') +
                    (x.validade ? '<div class="tz-sub">Validade: ' + fmtData(x.validade) + '</div>' : '') + (x.responsavel ? '<div class="tz-sub">Resp.: ' + esc(x.responsavel) + '</div>' : '') + (x.observacao ? '<div class="tz-sub">' + esc(x.observacao) + '</div>' : '') +
                    '<div class="tz-ib">' + (x.tem_arquivo ? '<a class="tz-btn sm" target="_blank" rel="noopener" href="' + url(C.urls.documento, S.id, x.id) + '">Abrir</a>' : '') +
                    (edita ? '<button class="tz-btn sm" data-doc-up="' + x.id + '">Anexar</button><button class="tz-btn sm" data-doc-ed="' + x.id + '">Editar</button>' + (!x.tem_arquivo && x.obrigatorio != 1 && x.bloqueador != 1 ? '<button class="tz-btn sm danger" data-doc-rm="' + x.id + '">Remover</button>' : '') : '') + '</div></div>';
            }).join('') : '<div class="tz-sub" style="text-align:center;padding:10px">Nenhum documento</div>') + '</div></div>';
        }).join('') + '</div>';
        return h;
    }

    function podeArea(area) {
        return !!((P(permDaArea(area)) || P('analisar')) && ativa() && ['DUE_DILIGENCE', 'VIABILIDADE', 'APROVACAO'].indexOf(etapa()) >= 0);
    }
    /** Incluir, anexar e remover documentos: parecer da area ou permissao de analise. */
    function gereArea(area) {
        return !!((P(permDaArea(area)) || P('analisar')) && ativa() && ['DUE_DILIGENCE', 'VIABILIDADE', 'APROVACAO'].indexOf(etapa()) >= 0);
    }
    function itensDaArea(area) { return (S.d.parecer_itens || []).filter(function (i) { return i.area === area; }); }

    /** Resumo no cartao do parecer: progresso + botao que abre o modal de conferencia. */
    function parecerResumoHtml(area, itens) {
        if (area === 'DIRETORIA' || (!itens.length && !gereArea(area))) return '';
        var conf = itens.filter(function (i) { return PI_OK.indexOf(i.situacao) >= 0; }).length;
        var pct = itens.length ? Math.round(conf * 100 / itens.length) : 0;
        return '<div style="margin-top:8px"><div class="tz-sub"><b>Documentos a analisar</b>' + (itens.length ? ' • ' + conf + '/' + itens.length : ' • nenhum') + '</div>' +
            (itens.length ? '<div style="height:6px;background:#e6ebf1;border-radius:4px;margin:4px 0 6px"><div style="height:6px;width:' + pct + '%;background:#16a34a;border-radius:4px"></div></div>' : '') +
            '<div class="tz-ib" style="justify-content:flex-start"><button class="tz-btn sm" data-pi-abrir="' + area + '"><i class="fas fa-folder-open"></i> ' + (gereArea(area) ? 'Conferir documentos' : 'Ver documentos') + '</button></div></div>';
    }

    /** Kanban dos documentos da area (corpo do modal): arrastar o cartao muda a situacao. */
    var PI_COLUNAS = [['Pendente', 'orange'], ['Favorável', 'green'], ['Favorável com ressalva', 'orange'], ['Desfavorável', 'red']];
    var PI_OK = ['Favorável', 'Favorável com ressalva'];
    /** Parecer favoravel sem arquivo e permitido; so avisa. */
    function avisarSemAnexo(it, sit, chamada) {
        if (chamada.state() === 'resolved' && it && !it.tem_arquivo && PI_OK.indexOf(sit) >= 0) Swal.fire({title: 'Atenção', text: '"' + it.item + '" ficou como ' + sit + ' sem documento anexado.', type: 'warning', icon: 'warning', confirmButtonText: 'Entendi'});
    }
    function parecerItensHtml(area, itens, pode) {
        var gere = gereArea(area);
        var h = '<div class="tz-kb" style="grid-template-columns:repeat(4,minmax(0,1fr))">' + $.map(PI_COLUNAS, function (c) {
            var col = itens.filter(function (i) { return i.situacao === c[0]; });
            return '<div class="tz-kcol" data-kind="pi" data-sit="' + c[0] + '"><div class="tz-kh">' + badge(c[0], c[1]) + '<span class="tz-sub">' + col.length + '</span></div><div class="tz-kbody">' + (col.length ? $.map(col, function (i) {
                return '<div class="tz-kcard" data-kind="pi" data-id="' + i.id + '"' + (pode ? ' draggable="true"' : '') + '><b>' + esc(i.item) + '</b><div>' +
                    (i.obrigatorio == 1 ? badge('Obrigatório', 'orange') : '') + (i.versao > 0 ? ' ' + badge('V' + i.versao) : '') + '</div>' +
                    (i.nome_arquivo ? '<div class="tz-sub">' + esc(i.nome_arquivo) + '</div>' : '') +
                    (i.observacao ? '<div class="tz-sub">' + esc(i.observacao) + '</div>' : '') +
                    (i.conferido_por ? '<div class="tz-sub">' + esc(i.conferido_por + ', ' + fmtDH(i.conferido_em)) + '</div>' : '') +
                    '<div class="tz-ib" style="justify-content:flex-start;flex-wrap:wrap">' + (i.tem_arquivo ? '<a class="tz-btn sm" target="_blank" rel="noopener" href="' + url(C.urls.parecerItemArquivo, S.id, i.id) + '">Abrir</a>' : '') +
                    (gere ? '<button class="tz-btn sm" data-pi-up="' + i.id + '">' + (i.tem_arquivo ? 'Substituir' : 'Anexar') + '</button>' +
                        (pode && i.situacao === 'Pendente' ? '<button class="tz-btn sm success" data-pi-sit="Favorável" data-id="' + i.id + '">Favorável</button>' : '') +
                        '<button class="tz-btn sm" data-pi-ed="' + i.id + '">Editar</button><button class="tz-btn sm danger" data-pi-rm="' + i.id + '">Remover</button>' : '') + '</div></div>';
            }).join('') : '<div class="tz-sub" style="text-align:center;padding:10px">Nenhum documento</div>') + '</div></div>';
        }).join('') + '</div>';
        return (pode ? '<p class="tz-sub" style="margin:0 0 10px">Arraste o documento para a coluna da situação. Parecer favorável sem arquivo anexado é aceito com aviso; ressalva e desfavorável exigem considerações.</p>' : '') + h +
            (gere ? '<div style="margin-top:12px"><button class="tz-btn sm" data-pi-novo="' + area + '"><i class="fas fa-plus"></i> Documento</button></div>' : '');
    }

    /** Abre (ou atualiza) o modal de documentos da area. */
    function piModal(area) {
        var itens = itensDaArea(area), conf = itens.filter(function (i) { return PI_OK.indexOf(i.situacao) >= 0; }).length;
        var titulo = 'Documentos • ' + AREAS[area] + ' (' + conf + '/' + itens.length + ')';
        if (S.piModal) { S.piModal.$el.find('.tz-mh b').text(titulo); S.piModal.$el.find('.tz-mb').html(parecerItensHtml(area, itens, podeArea(area))); return; }
        var m = modal(titulo, parecerItensHtml(area, itens, podeArea(area)), {wide: true, botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        var fechar = m.close;
        m.close = function () { S.piModal = null; S.piArea = null; fechar(); };
        m.$el.off('click', '[data-x]').on('click', '[data-x]', m.close);
        S.piModal = m; S.piArea = area;
    }
    $(document).on('click', '[data-pi-abrir]', function () { piModal($(this).data('pi-abrir')); });

    function tAprovacao() {
        var d = S.d, h = '<div>';
        var porArea = {};
        $.each(d.pareceres, function (i, p) { if (p.vigente == 1 && !porArea[p.area]) porArea[p.area] = p; });
        var etapaOk = ['DUE_DILIGENCE', 'VIABILIDADE', 'APROVACAO'].indexOf(etapa()) >= 0;
        var permArea = {};
        $.each(AREAS, function (k) { permArea[k] = permDaArea(k); });
        var itensPor = {};
        $.each(d.parecer_itens || [], function (i, it) { (itensPor[it.area] = itensPor[it.area] || []).push(it); });
        var algum = ativa() && etapaOk && $.map(permArea, function (pm) { return P(pm) ? 1 : null; }).length > 0;
        h += '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Pareceres</h3></div>' + (algum ? '<p class="tz-sub" style="margin:0 0 10px">Arraste a área para a coluna do parecer. As considerações são opcionais (use Registrar para incluí-las).</p>' : '') + '<div class="tz-kb">' +
            $.map([['Pendente', 'orange'], ['Favorável', 'green'], ['Favorável com ressalva', 'orange'], ['Desfavorável', 'red']], function (c) {
                var col = $.map(AREAS, function (nome, k) { var p = porArea[k], sit = p ? p.parecer : 'Pendente'; return sit === c[0] ? {k: k, nome: nome, p: p} : null; });
                return '<div class="tz-kcol" data-kind="pa" data-sit="' + esc(c[0]) + '"><div class="tz-kh">' + badge(c[0], c[1]) + '<span class="tz-sub">' + col.length + '</span></div><div class="tz-kbody">' + (col.length ? $.map(col, function (x) {
                    var perm = permArea[x.k], pode = !!(perm && P(perm) && ativa() && etapaOk);
                    return '<div class="tz-kcard" data-kind="pa" data-id="' + x.k + '"' + (pode ? ' draggable="true"' : '') + '><b>' + esc(x.nome) + '</b>' +
                        (x.p ? (x.p.texto ? '<div class="tz-sub">' + esc(x.p.texto) + '</div>' : '') + '<div class="tz-sub">' + esc(x.p.usuario + ', ' + fmtDH(x.p.created_at)) + '</div>' : '<div class="tz-sub">Sem parecer registrado</div>') +
                        parecerResumoHtml(x.k, itensPor[x.k] || []) +
                        ((pode || (x.k !== 'DIRETORIA' && ativa() && P('analisar'))) ? '<div class="tz-ib">' + (x.k !== 'DIRETORIA' && ativa() && P('analisar') ? '<button class="tz-btn sm" data-area-ed="' + x.k + '">Editar área</button>' : '') + (pode ? '<button class="tz-btn sm" data-parecer="' + x.k + '">Registrar</button>' : '') + '</div>' : '') + '</div>';
                }).join('') : '<div class="tz-sub" style="text-align:center;padding:10px">Nenhuma área</div>') + '</div></div>';
            }).join('') + '</div></div><div style="margin-top:18px">';
        var a = d.aprovacao;
        h += '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Aprovação por alçada</h3></div>' + avisoMargem();
        if (!a) h += '<div class="tz-alert">Nenhuma aprovação preparada. Ela é criada ao enviar a viabilidade congelada para aprovação.</div>';
        else {
            var cor = {PREPARADA: 'orange', APROVADA: 'green', RETORNADA: 'orange', RECUSADA: 'red', SUPERADA: ''}[a.status];
            h += '<div class="tz-mini" style="grid-template-columns:1fr 1fr"><div><span>Situação</span><b>' + badge(a.status, cor) + '</b></div><div><span>Valor recomendado</span><b>' + (a.valor_recomendado ? brl(a.valor_recomendado) : '—') + '</b></div>' +
                (a.status === 'APROVADA' ? '<div><span>Valor máximo autorizado</span><b>' + brl(a.valor_maximo) + '</b></div><div><span>Validade</span><b>' + fmtData(a.validade) + '</b></div><div><span>Entrada máx. / saldo mín.</span><b>' + dec(a.entrada_maxima_pct) + '% / ' + a.parcelas_minimas + 'x</b></div>' : '') + '</div>' +
                '<p class="tz-sub">Preparada por <b>' + esc(a.preparado_por) + '</b> em ' + fmtDH(a.preparado_em) + (a.decidido_por ? '<br>Decidida por <b>' + esc(a.decidido_por) + '</b> em ' + fmtDH(a.decidido_em) : '') + (a.justificativa ? '<br>Justificativa: ' + esc(a.justificativa) : '') + '</p>';
            if (C.segregacao && a.status === 'PREPARADA' && Number(a.preparado_por_id) === Number(d.usuario_id)) h += '<div class="tz-alert">Segregação de funções: você preparou esta aprovação e não poderá dar a decisão final.</div>';
            if (d.condicoes.length) {
                h += '<h3 style="font-size:13px;font-weight:800;margin:10px 0 6px">Condições obrigatórias</h3><div class="tz-list">' + $.map(d.condicoes, function (c) {
                    return '<div class="tz-item"><div class="tz-mark ' + (c.atendida == 1 ? '' : 'p') + '">' + (c.atendida == 1 ? '✓' : '!') + '</div><div><b>' + esc(c.texto) + '</b><small>' + (c.atendida == 1 ? esc(c.evidencia + ' — ' + c.atendida_por + ', ' + fmtDH(c.atendida_em)) : 'Pendente') + '</small></div><div class="tz-ib">' +
                        (c.atendida != 1 && P('contratar') && ativa() && ['NEGOCIACAO', 'CONTRATO'].indexOf(etapa()) >= 0 && a.status === 'APROVADA' ? '<button class="tz-btn sm" data-cond="' + c.id + '">Atender</button>' : '') + '</div></div>';
                }).join('') + '</div>';
            }
        }
        return h + '</div>';
    }

    function tNegociacao() {
        var d = S.d, a = d.aprovacao, h = '';
        if (a && a.status === 'APROVADA') h += '<div class="tz-alert ok">Alçada vigente: valor máximo <b>' + brl(a.valor_maximo) + '</b>, entrada até <b>' + dec(a.entrada_maxima_pct) + '%</b>, saldo em no mínimo <b>' + a.parcelas_minimas + '</b> parcelas, válida até <b>' + fmtData(a.validade) + '</b>.</div>';
        h += '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Rodadas de proposta</h3>' + (P('negociar') && ativa() && etapa() === 'NEGOCIACAO' ? '<button type="button" class="tz-btn primary sm" id="tzPropostaNova"><i class="fas fa-plus"></i> Nova rodada</button>' : '') + '</div>';
        h += '<div class="tz-tw"><table class="tz-tbl"><thead><tr><th>Rodada</th><th>Data</th><th>Proponente</th><th class="tz-r">Valor</th><th class="tz-r">Entrada</th><th>Saldo</th><th>Situação</th><th></th></tr></thead><tbody>' + (d.propostas.length ? $.map(d.propostas, function (p) {
            var cor = {ENVIADA: 'blue', CONTRAPROPOSTA: 'orange', ACEITA: 'green', RECUSADA: 'red', SUPERADA: ''}[p.status];
            var aberta = p.status === 'ENVIADA' || p.status === 'CONTRAPROPOSTA';
            return '<tr><td>' + String(p.rodada).padStart(2, '0') + '</td><td>' + fmtData(p.data_proposta) + '</td><td>' + (p.proponente === 'CONSTRUTORA' ? 'Construtora' : 'Proprietário') + '</td><td class="tz-r">' + brl(p.valor) + '</td><td class="tz-r">' + brl(p.entrada) + '</td><td>' + (p.parcelas > 0 ? p.parcelas + ' parcelas' : '—') + (Number(p.permuta) > 0 ? '<div class="tz-sub">Permuta ' + brl(p.permuta) + ': ' + esc(p.permuta_descricao || '') + '</div>' : '') + '</td><td>' + badge(p.status, cor) + '</td><td class="tz-ib">' +
                (aberta && P('negociar') && ativa() && etapa() === 'NEGOCIACAO' ? '<button class="tz-btn sm success" data-prop-ac="' + p.id + '">Aceitar</button><button class="tz-btn sm danger" data-prop-rc="' + p.id + '">Recusar</button>' : '') + '</td></tr>';
        }).join('') : '<tr><td colspan="8" class="tz-sub">Nenhuma rodada registrada.</td></tr>') + '</tbody></table></div>';
        return h;
    }

    function tContrato() {
        var d = S.d, c = d.contrato, h = '';
        if (!c) return '<div class="tz-alert">O contrato é criado a partir da proposta aceita, ao avançar da Negociação para o Contrato.</div>';
        var cor = {MINUTA: 'orange', EM_ASSINATURA: 'blue', ASSINADO: 'green'}[c.status];
        h += '<div class="tz-mini"><div><span>Valor do contrato</span><b>' + brl(c.valor) + '</b></div><div><span>Entrada</span><b>' + brl(c.entrada) + '</b></div><div><span>Saldo</span><b>' + (c.parcelas > 0 ? c.parcelas + ' parcelas' : '—') + '</b></div><div><span>Situação</span><b>' + badge(c.status.replace('_', ' '), cor) + (c.data_assinatura ? ' ' + fmtData(c.data_assinatura) : '') + '</b></div></div>';
        if (Number(c.permuta) > 0) h += '<div class="tz-alert">Permuta em apartamentos: <b>' + brl(c.permuta) + '</b> — ' + esc(c.permuta_descricao || '') + '. Parte em dinheiro: <b>' + brl(c.valor - c.permuta) + '</b>.</div>';
        var edit = P('contratar') && ativa() && etapa() === 'CONTRATO' && c.status !== 'ASSINADO';
        h += '<div class="tz-ib" style="justify-content:flex-start;margin-bottom:12px">' + (edit ? '<button class="tz-btn sm" id="tzCtEd"><i class="fas fa-pen"></i> Condições e cláusulas</button>' : '') +
            (edit && c.status === 'MINUTA' ? '<button class="tz-btn sm primary" id="tzCtEnv"><i class="fas fa-file-signature"></i> Enviar para assinatura</button>' : '') +
            (edit && c.status === 'EM_ASSINATURA' ? '<button class="tz-btn sm success" id="tzCtAss"><i class="fas fa-check"></i> Registrar assinatura</button>' : '') + '</div>';
        h += '<p class="tz-sub"><b>Condições suspensivas:</b> ' + esc(c.condicoes_suspensivas || '—') + '<br><b>Revisão jurídica das cláusulas:</b> ' + esc(c.clausulas_revisadas || '—') + '</p>';
        var podePag = P('contratar') && ativa() && ['CONTRATO', 'FECHAMENTO'].indexOf(etapa()) >= 0;
        h += '<div class="tz-sec" style="padding:10px 0;border:0"><h3>Cronograma de pagamentos</h3><div class="tz-ib">' + (podePag && etapa() === 'CONTRATO' ? '<button class="tz-btn sm" id="tzCron"><i class="fas fa-magic"></i> Gerar do contrato</button>' : '') + (podePag ? '<button class="tz-btn sm primary" id="tzPagNovo"><i class="fas fa-plus"></i> Pagamento</button>' : '') + '</div></div>';
        var tot = 0;
        h += '<div class="tz-tw"><table class="tz-tbl"><thead><tr><th>Tipo</th><th>Descrição</th><th>Vencimento</th><th class="tz-r">Valor</th><th>Situação</th><th></th></tr></thead><tbody>' + (d.pagamentos.length ? $.map(d.pagamentos, function (p) {
            if (p.tipo === 'SINAL' || p.tipo === 'PARCELA') tot += Number(p.valor);
            return '<tr><td>' + esc(p.tipo) + '</td><td>' + esc(p.descricao || '—') + '</td><td>' + fmtData(p.vencimento) + '</td><td class="tz-r">' + brl(p.valor) + '</td><td>' + badge(p.status, p.status === 'GERADO' ? 'green' : 'orange') + (p.fluxo_id ? ' <span class="tz-sub">fluxo ' + p.fluxo_id + '</span>' : '') + '</td><td class="tz-ib">' +
                (podePag && p.status === 'PLANEJADO' ? '<button class="tz-btn sm" data-pag-ed="' + p.id + '">Editar</button><button class="tz-btn sm danger" data-pag-rm="' + p.id + '">Remover</button>' : '') + '</td></tr>';
        }).join('') : '<tr><td colspan="6" class="tz-sub">Nenhum pagamento planejado.</td></tr>') + '</tbody></table></div>';
        h += '<p class="tz-sub" style="margin-top:8px">Sinal + parcelas: <b>' + brl(tot) + '</b> de <b>' + brl(c.valor - (c.permuta || 0)) + '</b> ' + (Math.round(tot * 100) === Math.round((c.valor - (c.permuta || 0)) * 100) ? badge('Fechado', 'green') : badge('Diferença ' + brl(c.valor - (c.permuta || 0) - tot), 'orange')) + '</p>';
        return h;
    }

    function tFechamento() {
        var d = S.d, f = d.fechamento, o = d.oportunidade, h = '';
        if (d.ativo) {
            var at = d.ativo;
            h += '<div class="tz-alert ok"><b>Aquisição concluída.</b> Ativo Terreno #' + at.id + ' — ' + esc(at.descricao) + '</div><div class="tz-mini"><div><span>Valor de aquisição</span><b>' + brl(at.valor_aquisicao) + '</b></div><div><span>Despesas acessórias</span><b>' + brl(at.despesas_acessorias) + '</b></div><div><span>Valor total do ativo</span><b>' + brl(at.valor_total) + '</b></div><div><span>Centro de custo/empreendimento</span><b>' + (at.ca_cod || '—') + '</b></div></div>';
        }
        if (!f) return h + '<div class="tz-alert">O fechamento é aberto após a assinatura do contrato.</div>';
        var edit = P('fechar') && ativa() && etapa() === 'FECHAMENTO';
        var cv = d.centro_vinculado;
        if (cv && cv.sem_geracao) h += '<div class="tz-alert ok"><b>Vinculado ao centro de custo ' + esc(cv.cod) + (cv.nome ? ' — ' + esc(cv.nome) : '') + '.</b> Esse centro já tem ' + cv.lancamentos + ' lançamento(s) de aquisição no financeiro (' + brl(cv.total) + '). ' + (o.status === 'CONCLUIDA' ? 'A conclusão <b>não gerou</b> lançamentos.' : 'Ao concluir, <b>nenhum lançamento é gerado</b>: só o ativo Terreno é criado.') + '</div>';
        /* [chave, titulo, concluido, detalhe, arrastavel] - contrato e pagamentos sao calculados pelo sistema */
        var passos = [
            ['contrato', 'Contrato assinado', !!(d.contrato && d.contrato.status === 'ASSINADO'), d.contrato && d.contrato.data_assinatura ? fmtData(d.contrato.data_assinatura) : '', P('contratar') && ativa() && ['CONTRATO', 'FECHAMENTO'].indexOf(etapa()) >= 0],
            ['pagamentos', 'Pagamentos planejados', d.pagamentos.length > 0 || !!(cv && cv.sem_geracao), (cv && cv.sem_geracao && !d.pagamentos.length) ? 'Não se aplica: já lançado no financeiro' : '', false],
            ['escritura', 'Escritura', !!f.escritura_data, (f.escritura_data ? fmtData(f.escritura_data) : '') + ' ' + [f.escritura_tabelionato, f.escritura_livro_folha].filter(Boolean).join(' · '), edit],
            ['registro', 'Registro em cartório', !!f.registro_data, (f.registro_data ? fmtData(f.registro_data) : '') + ' ' + [f.registro_matricula, f.registro_protocolo].filter(Boolean).join(' · '), edit],
            ['imissao', 'Imissão na posse', !!f.imissao_data, f.imissao_data ? fmtData(f.imissao_data) : '', edit]
        ];
        var feitos = passos.filter(function (p) { return p[2]; }).length;
        h += '<div class="tz-prog"><span style="width:' + (feitos / passos.length * 100) + '%"></span></div>' + (edit ? '<p class="tz-sub" style="margin:0 0 10px">Arraste Escritura, Registro e Imissão entre as colunas (a data de hoje é usada; ajuste em "Escritura, registro e imissão"). Contrato assinado também pode ser arrastado; Pagamentos planejados é calculado pelo cronograma.</p>' : '') +
            '<div class="tz-kb n2" style="margin-bottom:14px">' + $.map([['Pendente', 'orange'], ['Concluído', 'green']], function (c) {
                var col = passos.filter(function (p) { return (c[0] === 'Concluído') === !!p[2]; });
                return '<div class="tz-kcol" data-kind="fe" data-sit="' + c[0] + '"><div class="tz-kh">' + badge(c[0], c[1]) + '<span class="tz-sub">' + col.length + '</span></div><div class="tz-kbody">' + (col.length ? $.map(col, function (p) {
                    return '<div class="tz-kcard" data-kind="fe" data-id="' + p[0] + '"' + (p[4] ? ' draggable="true"' : '') + '><b>' + esc(p[1]) + '</b>' + ($.trim(p[3]) ? '<div class="tz-sub">' + esc($.trim(p[3])) + '</div>' : '') + (!p[4] && (p[0] === 'contrato' || p[0] === 'pagamentos') ? '<div class="tz-sub">Automático</div>' : '') + '</div>';
                }).join('') : '<div class="tz-sub" style="text-align:center;padding:10px">Nenhuma etapa</div>') + '</div></div>';
            }).join('') + '</div>';
        h += '<div class="tz-ib" style="justify-content:flex-start">' + (edit ? '<button class="tz-btn" id="tzFeEd"><i class="fas fa-pen"></i> Escritura, registro e imissão</button><button class="tz-btn success" id="tzConcluir"><i class="fas fa-flag-checkered"></i> Concluir aquisição</button>' : '') +
            (o.status === 'CONCLUIDA' && P('fechar') && !temEmpreendimento() && !(cv && cv.sem_geracao) ? '<button class="tz-btn primary" id="tzConverter"><i class="fas fa-building"></i> Converter em empreendimento</button>' : '') + '</div>';
        if (o.status === 'CONCLUIDA' && temEmpreendimento()) h += '<p class="tz-sub" style="margin-top:10px">Empreendimento criado (código ' + esc(o.ca_cod) + '); todo o histórico permanece vinculado a esta oportunidade.</p>';
        return h;
    }
    function temEmpreendimento() {
        return S.d.historico.some(function (x) { return x.acao === 'EMPREENDIMENTO CRIADO'; });
    }

    function tHistorico() {
        var h = '<div class="tz-time">' + (S.d.historico.length ? $.map(S.d.historico, function (x, i) {
            var det = '';
            try { var n = x.dados_novos ? JSON.parse(x.dados_novos) : null; if (n && typeof n === 'object') det = Object.keys(n).slice(0, 6).map(function (k) { var v = n[k]; return k + ': ' + (typeof v === 'object' ? JSON.stringify(v) : v); }).join(' · '); } catch (e) {}
            return '<div class="tz-ti"><div class="tz-tl"><span class="tz-dot"></span>' + (i < S.d.historico.length - 1 ? '<span class="tz-stem"></span>' : '') + '</div><div class="tz-tc"><b>' + esc(x.acao) + '</b>' + (x.etapa_anterior || x.etapa_nova ? ' <span class="tz-sub">' + esc((C.etapas[x.etapa_anterior] || x.etapa_anterior || '') + (x.etapa_nova ? ' → ' + (C.etapas[x.etapa_nova] || x.etapa_nova) : '')) + '</span>' : '') +
                '<p>' + esc(x.usuario || '') + ' · ' + fmtDH(x.created_at) + (x.ip ? ' · ' + esc(x.ip) : '') + '</p>' + (x.justificativa ? '<p><b>Justificativa:</b> ' + esc(x.justificativa) + '</p>' : '') + (det ? '<p>' + esc(det.substring(0, 300)) + '</p>' : '') + '</div></div>';
        }).join('') : '<div class="tz-sub">Sem registros.</div>') + '</div>';
        return h;
    }

    /* ------------------------------------------------------------------ campos dos formularios */
    function camposOportunidade(edicao) {
        return [
            {sep: 'Identificação'},
            {n: 'codigo', l: 'Código', c: 'code', ro: true, ph: 'Automático'},
            {n: 'nome', l: 'Nome da oportunidade', c: 'w10', ph: 'Ex.: Terreno Bairro Jardim América', max: 160},
            {n: 'prioridade', l: 'Prioridade', c: 'mid', t: 'select', o: C.prioridades, vazio: false},
            {n: 'origem', l: 'Origem', c: 'mid', t: 'select', o: C.origens},
            {n: 'responsavel', l: 'Responsável interno', max: 100},
            {n: 'corretor_cli', l: 'Corretor (cód.)', c: 'code', t: 'num', ph: 'Cód.'},
            {n: 'descricao', l: 'Descrição e potencial percebido', c: 'full', t: 'textarea', rows: 4},
            {sep: 'Localização e área'},
            {n: 'endereco', l: 'Endereço', c: 'desc', max: 255},
            {n: 'bairro', l: 'Bairro', max: 80},
            {n: 'municipio', l: 'Município', max: 80},
            {n: 'uf', l: 'UF', c: 'code', max: 2},
            {n: 'mapa_url', l: 'Coordenadas ou link do mapa', c: 'half', t: 'mapa', max: 255, ph: 'Ex.: -27.2000000, -50.0000000'},
            {n: 'area_total', l: 'Área total (m²)', c: 'mid', t: 'money'},
            {n: 'area_aproveitavel', l: 'Área aproveitável (m²)', c: 'mid', t: 'money'},
            {n: 'frente', l: 'Frente (m)', c: 'mid', t: 'money'},
            {n: 'matricula', l: 'Matrícula', c: 'mid', max: 60},
            {n: 'cartorio', l: 'Cartório', c: 'full', max: 120},
            {sep: 'Condições da oferta'},
            {n: 'valor_pedido', l: 'Valor pedido (R$)', t: 'money'},
            {n: 'tipo_negocio', l: 'Tipo de negócio', t: 'select', o: C.tiposNegocio},
            {n: 'entrada_proposta', l: 'Entrada proposta (R$)', t: 'money'},
            {n: 'parcelamento', l: 'Parcelamento', c: 'desc', max: 120, ph: 'Quantidade e condição'},
            {n: 'validade_oferta', l: 'Validade da oferta', t: 'date'}
        ];
    }

    /* ------------------------------------------------------------------ terreno ja adquirido (regularizacao)
     * Sem negociacao, contrato ou compra. Nada aqui gera lancamento: o financeiro e so consultado (somente leitura). */
    var REG = {legado: null};
    var REG_CAD = ['nome', 'endereco', 'bairro', 'municipio', 'uf', 'matricula', 'cartorio', 'mapa_url', 'descricao', 'area_total', 'area_aproveitavel', 'frente'];
    var REG_VAL = ['reg_valor_aquisicao', 'reg_despesas', 'reg_data_aquisicao', 'reg_valor_fonte'];
    function regBase() {
        var o = S.d.oportunidade, b = {};
        $.each(REG_CAD.concat(REG_VAL), function (i, k) { b[k] = (o[k] === null || o[k] === undefined) ? '' : o[k]; });
        return b;
    }
    function processando(titulo) {
        return Swal.fire({title: titulo || 'Processando...', allowOutsideClick: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
    }
    function tRegularizacao() {
        var d = S.d, o = d.oportunidade, c = (d.regularizacao || {}).centro || {}, bloq = (d.regularizacao || {}).documentos_bloqueadores || C.docsBloqueadoresReg || [];
        var h = pendenciasHtml();
        h += '<div class="tz-alert ok" style="margin-bottom:12px"><b>Terreno já adquirido.</b> Vinculado ao centro de custo <b>' + esc(o.ca_cod) + (c.Ca ? ' — ' + esc(c.Ca) : '') +
            '</b>. A regularização não repete negociação, contrato nem compra e <b>não gera lançamentos no financeiro</b>.</div>';
        h += '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Dados cadastrais</h3>' + (P('criar') && ativa() ? '<button type="button" class="tz-btn sm" id="tzRegEditar"><i class="fas fa-pen"></i> Editar dados</button>' : '') + '</div>';
        h += '<div class="tz-tw"><table class="tz-tbl"><tbody>' +
            lin('Nome', o.nome) + lin('Endereço', [o.endereco, o.bairro].filter(Boolean).join(' - ')) + lin('Município / UF', [o.municipio, o.uf].filter(Boolean).join(' / ')) +
            lin('Matrícula / cartório', [o.matricula, o.cartorio].filter(Boolean).join(' · ')) + lin('Área total / aproveitável / frente', (Number(o.area_total) > 0 ? dec(o.area_total) : '—') + ' / ' + (o.area_aproveitavel ? dec(o.area_aproveitavel) : '—') + ' / ' + (o.frente ? dec(o.frente) : '—') + ' m') +
            lin('Mapa', o.mapa_url ? linkMapa(o.mapa_url) : '', true) + lin('Observações', o.descricao) + lin('Centro de custo', o.ca_cod + (c.Ca ? ' — ' + c.Ca : '')) +
            '</tbody></table></div>';
        h += '<p class="tz-sub" style="margin-top:10px">Para concluir, precisam estar Recebidos, Válidos ou Dispensados (com justificativa): <b>' + esc(bloq.join(', ')) + '</b>. Proprietários e documentos ficam nas abas ao lado.</p>';
        if (P('excluir') && ativa()) h += '<div style="margin-top:14px"><button type="button" class="tz-btn danger sm" id="tzExcluir"><i class="fas fa-trash"></i> Excluir oportunidade (somente sem vínculos)</button></div>';
        return h;
    }
    function tValores() {
        var o = S.d.oportunidade, v = Number(o.reg_valor_aquisicao) || 0, dsp = Number(o.reg_despesas) || 0;
        var h = '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>Valores declarados</h3>' + (P('criar') && ativa() ? '<button type="button" class="tz-btn sm" id="tzRegValores"><i class="fas fa-pen"></i> Editar valores</button>' : '') + '</div>';
        h += '<div class="tz-mini"><div><span>Valor de aquisição</span><b>' + (o.reg_valor_aquisicao === null ? '—' : brl(v)) + '</b></div><div><span>Despesas de aquisição</span><b>' + brl(dsp) + '</b></div>' +
            '<div><span>Total declarado</span><b>' + brl(v + dsp) + '</b></div><div><span>Data da aquisição</span><b>' + (o.reg_data_aquisicao ? fmtData(o.reg_data_aquisicao) : '—') + '</b></div></div>';
        h += '<div class="tz-tw"><table class="tz-tbl"><tbody>' + lin('Em que se baseia o valor', o.reg_valor_fonte) + '</tbody></table></div>';
        h += '<div class="tz-sec" style="padding:16px 0 10px;border:0"><h3>Referência no financeiro (somente leitura)</h3><button type="button" class="tz-btn sm" id="tzRegLegadoBtn"><i class="fas fa-sync"></i> Atualizar</button></div>' +
            '<div id="tzRegLegado" class="tz-sub">Carregando...</div>';
        setTimeout(carregarLegado, 0);
        return h;
    }
    function carregarLegado() {
        if (!EXI() || !S.d.oportunidade.ca_cod || !$('#tzRegLegado').length) return;
        req('GET', url(C.urls.regLegado, S.d.oportunidade.ca_cod)).then(function (r) {
            REG.legado = r;
            $('#tzRegLegado').html(legadoHtml(r));
        }, function (xhr) { $('#tzRegLegado').html('<span style="color:#c0392b">' + esc(errosDe(xhr)[0]) + '</span>'); });
    }
    function legadoHtml(r) {
        var t = r.totais, o = S.d.oportunidade, declarado = (Number(o.reg_valor_aquisicao) || 0) + (Number(o.reg_despesas) || 0);
        var h = '<div class="tz-alert" style="background:#f3f7fd;border-color:#cfe0f5">' + esc(r.aviso) + '</div>';
        if (!r.lancamentos.length) return h + '<p class="tz-sub">Nenhum lançamento nas contas de aquisição (' + esc(r.contas.join(', ')) + ') para este centro de custo.</p>';
        h += '<div class="tz-mini"><div><span>Total lançado</span><b>' + brl(t.total) + '</b></div><div><span>Já pago</span><b>' + brl(t.pago) + '</b></div><div><span>Em aberto</span><b>' + brl(t.aberto) + '</b></div>' +
            '<div><span>Declarado − lançado</span><b>' + brl(declarado - t.total) + '</b></div></div>';
        if (declarado > 0 && Math.abs(declarado - t.total) > 0.009) h += '<div class="tz-alert">O total declarado (' + brl(declarado) + ') difere do lançado no financeiro (' + brl(t.total) + '). Confira a fonte antes de concluir; nada é corrigido automaticamente.</div>';
        h += '<div class="tz-tw"><table class="tz-tbl"><thead><tr><th>Nº</th><th>Conta</th><th>Fornecedor (cód.)</th><th>Documento</th><th>Vencimento</th><th>Pagamento</th><th>Valor</th><th>Observação</th></tr></thead><tbody>' +
            $.map(r.lancamentos, function (l) {
                return '<tr><td>' + l.n + '</td><td>' + l.conta + '</td><td>' + l.fornecedor + '</td><td>' + esc(l.doc || '—') + '</td><td class="tz-nw">' + fmtData(l.vencimento) + '</td><td class="tz-nw">' +
                    (l.paga ? fmtData(l.pagamento) : badge('Em aberto', 'orange')) + '</td><td class="tz-nw">' + brl(l.valor) + '</td><td class="tz-sub">' + esc(l.obs || '') + '</td></tr>';
            }).join('') + '</tbody></table></div>';
        if (r.limitado) h += '<p class="tz-sub">Lista limitada; há mais lançamentos no financeiro.</p>';
        if (r.fornecedores.length) {
            h += '<div class="tz-sec" style="padding:14px 0 6px;border:0"><h3>Fornecedores nesses lançamentos</h3></div><p class="tz-sub" style="margin:0 0 8px">Isto não prova a propriedade: confirme na matrícula e informe o percentual.</p>' +
                $.map(r.fornecedores, function (f, i) {
                    return '<div style="display:flex;gap:10px;align-items:center;margin-bottom:6px"><span><b>' + f.cod + '</b> — ' + esc(f.nome) + (f.cnpj ? ' (' + esc(f.cnpj) + ')' : '') + ' · ' + brl(f.total) + '</span>' +
                        (P('criar') && ativa() ? '<button type="button" class="tz-btn sm" data-reg-forn="' + i + '">Cadastrar como proprietário</button>' : '') + '</div>';
                }).join('');
        }
        return h;
    }

    /* ------------------------------------------------------------------ eventos: painel */
    $(document).on('click', '#tzNova', function () {
        formModal('Nova oportunidade de terreno', camposOportunidade(false), {prioridade: 'Normal'}, function (dados) { return req('POST', C.urls.store, dados); },
            {ok: 'Salvar oportunidade', depois: function (r) { abrir(r.id); return $.Deferred().resolve(); }});
    });
    $(document).on('click', '#tzPainel tr.clk', function () { abrir($(this).data('id')); });
    $(document).on('click', '#tzVoltar', voltar);
    $(document).on('click', '.tz-tab', function () { S.tab = $(this).data('tab'); render(); });
    $(document).on('click', '[data-irtab]', function (e) { e.preventDefault(); irPara($(this).data('irtab')); });
    $(document).on('click', '[data-an]', function () { S.analise = $(this).data('an'); $('#tzAba').html(aba()); });

    /* ---- eventos: terreno ja adquirido ---- */
    $(document).on('click', '#tzExistente', function () {
        processando('Carregando centros de custo...');
        req('GET', C.urls.regCentros).then(function (r) {
            Swal.close();
            var livres = $.grep(r.itens, function (x) { return !x.em_uso; });
            if (!livres.length) { erro(['Não há centro de custo de obra livre para vincular.', 'Todos já estão em uso por um terreno ou empreendimento.']); return; }
            var mapa = {}, ops = $.map(livres, function (x) { mapa[x.id] = x; return {id: x.id, nome: x.id + ' — ' + x.nome}; });
            var m = formModal('Terreno já adquirido', [
                {sep: 'Centro de custo'},
                {n: 'ca_cod', l: 'Centro de custo existente', c: 'full', t: 'select', o: ops},
                {sep: 'Terreno'},
                {n: 'nome', l: 'Nome do terreno', c: 'w10', max: 160, ph: 'Padrão: nome do centro de custo'},
                {n: 'municipio', l: 'Município', max: 80},
                {n: 'uf', l: 'UF', c: 'code', max: 2}
            ], {}, function (dados) {
                if (!dados.ca_cod) { erro(['Selecione o centro de custo.']); return null; }
                return req('POST', C.urls.regVincular, dados);
            }, {
                ok: 'Vincular e abrir',
                aviso: 'Só aparecem centros de custo de obra ainda livres. O vínculo <b>não gera lançamento no financeiro</b> e não repete negociação, contrato nem compra.',
                depois: function (r) { abrir(r.id); return $.Deferred().resolve(); }
            });
            m.$el.on('change', '[name=ca_cod]', function () {
                var x = mapa[$(this).val()];
                if (!x) return;
                var $n = m.$el.find('[name=nome]'), $c = m.$el.find('[name=municipio]'), $u = m.$el.find('[name=uf]');
                if (!$.trim($n.val())) $n.val(x.nome);
                if (!$.trim($c.val()) && x.cidade) $c.val(x.cidade);
                if (!$.trim($u.val()) && x.uf) $u.val(x.uf);
            });
        }, function (xhr) { Swal.close(); erro(xhr); });
    });
    $(document).on('click', '#tzRegEditar', function () {
        formModal('Dados cadastrais do terreno', [
            {sep: 'Identificação e localização'},
            {n: 'nome', l: 'Nome do terreno', c: 'w10', max: 160},
            {n: 'endereco', l: 'Endereço', c: 'desc', max: 255},
            {n: 'bairro', l: 'Bairro', max: 80},
            {n: 'municipio', l: 'Município', max: 80},
            {n: 'uf', l: 'UF', c: 'code', max: 2},
            {n: 'mapa_url', l: 'Coordenadas ou link do mapa', c: 'half', t: 'mapa', max: 255, ph: 'Ex.: -27.2000000, -50.0000000'},
            {sep: 'Registro e áreas'},
            {n: 'matricula', l: 'Matrícula', c: 'mid', max: 60},
            {n: 'cartorio', l: 'Cartório', c: 'full', max: 120},
            {n: 'area_total', l: 'Área total (m²)', c: 'mid', t: 'money'},
            {n: 'area_aproveitavel', l: 'Área aproveitável (m²)', c: 'mid', t: 'money'},
            {n: 'frente', l: 'Frente (m)', c: 'mid', t: 'money'},
            {n: 'descricao', l: 'Observações', c: 'full', t: 'textarea', rows: 3}
        ], S.d.oportunidade, function (dados) { return req('PATCH', url(C.urls.regSalvar, S.id), $.extend(regBase(), dados)); });
    });
    $(document).on('click', '#tzRegValores', function () {
        formModal('Valores declarados da aquisição', [
            {n: 'reg_valor_aquisicao', l: 'Valor de aquisição (R$)', t: 'money'},
            {n: 'reg_despesas', l: 'Despesas de aquisição (R$)', t: 'money'},
            {n: 'reg_data_aquisicao', l: 'Data da aquisição', t: 'date'},
            {n: 'reg_valor_fonte', l: 'Em que se baseia o valor', c: 'full', max: 120, ph: 'Ex.: escritura, contrato de permuta, lançamentos do financeiro'}
        ], S.d.oportunidade, function (dados) { return req('PATCH', url(C.urls.regSalvar, S.id), $.extend(regBase(), dados)); },
        {aviso: 'Valores <b>declarados</b>: não geram lançamento no financeiro e não alteram o que já está lançado.'});
    });
    $(document).on('click', '#tzRegLegadoBtn', function () { $('#tzRegLegado').text('Carregando...'); carregarLegado(); });
    $(document).on('click', '[data-reg-forn]', function () {
        var f = ((REG.legado || {}).fornecedores || [])[$(this).data('reg-forn')];
        if (f) formProp({cli_cod: f.cod, nome: f.nome, cpf_cnpj: f.cnpj || '', percentual: ''}, true);
    });
    $(document).on('click', '#tzRegConcluir', function () {
        var o = S.d.oportunidade;
        Swal.fire({
            title: 'Concluir a regularização?', icon: 'question', type: 'question', showCancelButton: true, confirmButtonText: 'Concluir', cancelButtonText: 'Cancelar',
            html: '<div style="text-align:left;font-size:13px"><b>Grava:</b> o ativo do terreno (' + brl((Number(o.reg_valor_aquisicao) || 0) + (Number(o.reg_despesas) || 0)) + ', centro de custo ' + esc(o.ca_cod) + '), a situação Concluída e o histórico.<br><br>' +
                '<b>Não toca:</b> fluxo, cadastro de clientes, centros de custo, reservas e recebíveis. Nenhum lançamento é gerado.</div>'
        }).then(function (r) {
            if (!(r && (r.value || r.isConfirmed))) return;
            processando('Concluindo a regularização...');
            agir(req('POST', url(C.urls.regConcluir, S.id)));
        });
    });

    /* ------------------------------------------------------------------ eventos: oportunidade e etapas */
    $(document).on('click', '#tzEditar', function () {
        formModal('Editar oportunidade', camposOportunidade(true), S.d.oportunidade, function (dados) { return req('PATCH', url(C.urls.update, S.id), dados); });
    });
    $(document).on('click', '#tzAvancar', function () {
        confirmar('Avançar etapa', 'Avançar para "' + C.etapas[S.d.proxima] + '"?' + ((S.d.pendencias || []).length ? ' Existem ' + S.d.pendencias.length + ' pendência(s) em aberto; elas serão registradas no histórico.' : ''), 'Avançar').then(function (s) { if (s) agir(req('POST', url(C.urls.avancar, S.id))); });
    });
    $(document).on('click', '#tzRetornar', function () {
        var i = ORDEM.indexOf(etapa()), opcoes = ORDEM.slice(0, i).filter(function (e) { return etapa() !== 'CONTRATO' || e === 'NEGOCIACAO'; }).map(function (e) { return {id: e, nome: C.etapas[e]}; });
        formModal('Retornar etapa', [{n: 'etapa', l: 'Retornar para', t: 'select', c: 'mid', o: opcoes, vazio: false}, {n: 'justificativa', l: 'Justificativa (opcional)', t: 'textarea', c: 'full', rows: 4}], {}, function (d) { return req('POST', url(C.urls.retornar, S.id), d); }, {sm: true, ok: 'Retornar',
            aviso: 'Ao voltar antes da Negociação, a aprovação e as propostas vigentes são marcadas como superadas e uma nova decisão será necessária.'});
    });
    $(document).on('click', '#tzCancelar', function () {
        var ops = [{id: 'CANCELADA', nome: 'Cancelar (desistência)'}];
        if (P('aprovar')) ops.push({id: 'RECUSADA', nome: 'Recusar oportunidade'});
        formModal('Encerrar oportunidade', [{n: 'status', l: 'Encerramento', t: 'select', c: 'mid', o: ops, vazio: false}, {n: 'justificativa', l: 'Motivo (opcional)', t: 'textarea', c: 'full', rows: 4}], {}, function (d) { return req('POST', url(C.urls.encerrar, S.id), d); }, {sm: true, ok: 'Encerrar', cls: 'danger',
            aviso: 'A oportunidade deixa de aceitar alterações. O histórico completo é mantido.'});
    });
    $(document).on('click', '#tzExcluir', function () {
        pedirTexto('Excluir oportunidade', 'Justificativa da exclusão', 10).then(function (j) {
            if (!j) return;
            S.ocupado = true;
            req('DELETE', url(C.urls.destroy, S.id), {justificativa: j}).then(function (r) { S.ocupado = false; Swal.fire({title: 'Sucesso', text: r.message, type: 'success', icon: 'success'}).then(voltar); }, function (xhr) { S.ocupado = false; erro(xhr); });
        });
    });

    /* proprietarios */
    function formProp(p, prefill) {
        var campos = [
            {n: 'cli_cod', l: 'Cód. cadastro', c: 'code', t: 'num', ph: 'Cód.'}, {n: 'nome', l: 'Nome ou razão social', c: 'desc', max: 160},
            {n: 'cpf_cnpj', l: 'CPF/CNPJ', c: 'mid', max: 20}, {n: 'telefone', l: 'Telefone', c: 'mid', max: 30}, {n: 'email', l: 'E-mail', c: 'mid', max: 120},
            {n: 'representante', l: 'Representado por', c: 'desc', max: 120}, {n: 'percentual', l: '% do imóvel', c: 'code', t: 'money', v: 100}, {n: 'principal', l: 'Principal', c: 'code', t: 'check', txt: 'Sim'}
        ];
        var m = formModal(p && !prefill ? 'Editar proprietário' : 'Novo proprietário', campos, p || {}, function (d) { if (p && !prefill) d.id = p.id; return req('POST', url(C.urls.proprietario, S.id), d); },
            {aviso: 'Informe o código do cadastro de clientes/fornecedores para preencher os dados, ou digite um nome para buscar.'});
        var $nome = m.$el.find('[name=nome]').parent().addClass('tz-busca'), $lista = $('<div class="tz-busca-list tz-hide"></div>').appendTo($nome), t;
        function buscar(q) {
            req('GET', C.urls.cadastros, {q: q}).then(function (r) {
                $lista.html(r.itens.map(function (x) { return '<div data-cli=\'' + esc(JSON.stringify(x)) + '\'>' + esc(x.Cod + ' — ' + x.Razao + (x.Cnpj ? ' (' + x.Cnpj + ')' : '')) + '</div>'; }).join('')).toggleClass('tz-hide', !r.itens.length);
            });
        }
        m.$el.find('[name=nome]').on('input', function () { var q = this.value; clearTimeout(t); if (q.length < 3) { $lista.addClass('tz-hide'); return; } t = setTimeout(function () { buscar(q); }, 300); });
        function preencher(x) {
            m.$el.find('[name=cli_cod]').val(x.Cod); m.$el.find('[name=nome]').val(x.Razao); m.$el.find('[name=cpf_cnpj]').val(x.Cnpj || ''); m.$el.find('[name=telefone]').val(x.Fone || ''); m.$el.find('[name=email]').val(x.Email || '');
            $lista.addClass('tz-hide');
        }
        $lista.on('click', 'div', function () { preencher(JSON.parse($(this).attr('data-cli'))); });
        // codigo digitado: preenche ao sair do campo ou no Enter
        m.$el.find('[name=cli_cod]').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); $(this).trigger('change'); } }).on('change', function () {
            var $c = $(this), cod = String($c.val()).trim();
            if (!/^\d+$/.test(cod)) return;
            Swal.fire({title: 'Buscando...', allowOutsideClick: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
            req('GET', C.urls.cadastros, {q: cod}).then(function (r) {
                var x = r.itens.filter(function (i) { return Number(i.Cod) === Number(cod); })[0];
                if ($c.val().trim() !== cod) { Swal.close(); return; }
                if (x) { preencher(x); Swal.close(); return; }
                Swal.fire({title: 'Atenção', text: 'Não existe cadastro com o código ' + cod + '.', type: 'warning', icon: 'warning', confirmButtonText: 'Entendi'});
            }, function () { Swal.fire({title: 'Atenção', text: 'Não foi possível buscar o cadastro. Tente novamente.', type: 'error', icon: 'error', confirmButtonText: 'Entendi'}); });
        });
    }
    $(document).on('click', '#tzPropNovo', function () { formProp(null); });
    $(document).on('click', '[data-prop-ed]', function () { var id = $(this).data('prop-ed'); formProp(S.d.proprietarios.filter(function (p) { return p.id == id; })[0]); });
    $(document).on('click', '[data-prop-cad]', function () {
        var id = $(this).data('prop-cad'), p = S.d.proprietarios.filter(function (x) { return x.id == id; })[0];
        if (!p) return;
        confirmar('Cadastrar em clientes/fornecedores', 'Cadastrar "' + p.nome + '"' + (p.cpf_cnpj ? ' (' + p.cpf_cnpj + ')' : '') + ' como fornecedor e vincular a este proprietário? Se já existir cadastro com o mesmo CPF/CNPJ, ele será apenas vinculado.', 'Cadastrar')
            .then(function (s) { if (s) agir(req('POST', url(C.urls.proprietarioCadastro, S.id, id))); });
    });
    $(document).on('click', '[data-prop-rm]', function () {
        var id = $(this).data('prop-rm');
        confirmar('Remover proprietário?', 'A remoção ficará registrada no histórico.', 'Remover').then(function (s) { if (s) agir(req('DELETE', url(C.urls.proprietarioRemover, S.id, id))); });
    });

    /* analises */
    $(document).on('click', '#tzAnNova', function () {
        formModal('Novo item de análise', [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: $.map(TIPOS_ANALISE, function (n, k) { return {id: k, nome: n}; }), vazio: false}, {n: 'item', l: 'Item', c: 'desc', max: 200}, {n: 'bloqueador', l: 'Bloqueia o avanço', c: 'mid', t: 'check', txt: 'Sim'}],
            {tipo: S.analise}, function (d) { return req('POST', url(C.urls.analiseNova, S.id), d); });
    });
    $(document).on('click', '[data-an-ed]', function () {
        var id = $(this).data('an-ed'), a = S.d.analises.filter(function (x) { return x.id == id; })[0];
        formModal('Registrar análise • ' + a.item, [{n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: C.situacoesAnalise, vazio: false}, {n: 'data_analise', l: 'Data', c: 'mid', t: 'date'}, {n: 'responsavel', l: 'Responsável', c: 'mid', max: 100},
            {n: 'resultado', l: 'Resultado / observação (opcional)', c: 'full', t: 'textarea', rows: 3, max: 255}], a, function (d) { return req('PATCH', url(C.urls.analiseSalvar, S.id, id), d); });
    });

    /* viabilidade */
    $(document).on('click', '#tzVbSalvar', function () {
        var v = S.d.viabilidades[0] || {}, o = S.d.oportunidade;
        if (!v.id) v = {custo_terreno: o.valor_pedido, prazo_meses: 36};
        else if (v.congelada == 1) v = $.extend({}, v);
        var m = formModal('Viabilidade econômica', [
            {sep: 'Receita e prazo'},
            {n: 'vgv', l: 'VGV preliminar (R$)', c: 'mid', t: 'money'}, {n: 'prazo_meses', l: 'Prazo (meses)', c: 'mid', t: 'num'},
            {sep: 'Custos (digite o valor ou um percentual do VGV, ex.: 6%)'},
            {n: 'custo_terreno', l: 'Terreno + despesas (R$)', c: 'mid', t: 'money'}, {n: 'custo_construcao', l: 'Construção (R$)', c: 'mid', t: 'money'},
            {n: 'custo_projetos', l: 'Projetos, licenças e adm. (R$)', c: 'mid', t: 'money'}, {n: 'custo_comercial', l: 'Comerc., tributos e financ. (R$)', c: 'mid', t: 'money', ph: 'Corretagem, impostos, juros'},
            {sep: 'Premissas'},
            {n: 'premissas', l: 'Origem dos valores', c: 'full', t: 'textarea', rows: 3}], v, function (d) { return req('POST', url(C.urls.viabilidade, S.id), d); });
        painelViabilidade(m);
    });
    /** Percentual do VGV em cada custo e resultado (custo total, lucro, margem) atualizados enquanto digita. */
    function painelViabilidade(m) {
        var CUSTOS = ['custo_terreno', 'custo_construcao', 'custo_projetos', 'custo_comercial'];
        function campoV(n) { return m.$el.find('[name=' + n + ']'); }
        function numero(n) {
            var t = String(campoV(n).val() || '').replace(/[^0-9,.\-]/g, '');
            if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.'); else if (/^\d{1,3}(\.\d{3})+$/.test(t)) t = t.replace(/\./g, '');
            return parseFloat(t) || 0;
        }
        $.each(CUSTOS, function (i, n) { campoV(n).after('<small class="tz-sub" data-pct="' + n + '"></small>'); });
        var $r = $('<div class="tz-mini" style="margin:14px 0 0"><div><span>Custo total</span><b data-r="total"></b></div><div><span>Lucro projetado</span><b data-r="lucro"></b></div><div><span>Margem' +
            (C.margemMinima !== undefined ? ' (mínima ' + dec(C.margemMinima) + '%)' : '') + '</span><b data-r="margem"></b></div><div><span>Lucro por mês</span><b data-r="mes"></b></div></div>').appendTo(m.$el.find('.tz-mb'));
        function atualizar() {
            var vgv = numero('vgv'), total = 0, prazo = parseInt(campoV('prazo_meses').val(), 10) || 0;
            $.each(CUSTOS, function (i, n) {
                var x = numero(n), pc = String(campoV(n).val()).indexOf('%') >= 0;
                if (!pc) total += x;
                m.$el.find('[data-pct=' + n + ']').text(!pc && vgv > 0 && x > 0 ? dec(x / vgv * 100) + '% do VGV' : '');
            });
            var lucro = vgv - total, margem = vgv > 0 ? lucro / vgv * 100 : null;
            var cor = margem === null ? '' : (margem < 0 || (C.margemMinima !== undefined && margem < C.margemMinima) ? '#c0392b' : '#1e8e5a');
            $r.find('[data-r=total]').text('R$ ' + dec(total));
            $r.find('[data-r=lucro]').text(vgv > 0 ? 'R$ ' + dec(lucro) : '—').css('color', cor);
            $r.find('[data-r=margem]').text(margem === null ? '—' : dec(margem) + '%').css('color', cor);
            $r.find('[data-r=mes]').text(vgv > 0 && prazo > 0 ? 'R$ ' + dec(lucro / prazo) : '—');
        }
        // "6%" vira o valor em reais ao sair do campo (antes da formatacao de moeda, que e delegada no document)
        $.each(CUSTOS, function (i, n) {
            campoV(n).on('blur', function () {
                var p = String(this.value).trim().match(/^(\d+(?:[.,]\d+)?)\s*%$/), vgv = numero('vgv');
                if (p) this.value = vgv > 0 ? dec(vgv * parseFloat(p[1].replace(',', '.')) / 100) : '';
                setTimeout(atualizar, 0);
            });
        });
        m.$el.on('input', '[name]', atualizar);
        m.$el.find('[name=vgv]').on('blur', function () { setTimeout(atualizar, 0); });
        atualizar();
    }
    $(document).on('click', '[data-vb-cg]', function () {
        var id = $(this).data('vb-cg');
        confirmar('Congelar versão?', 'Depois de congelada a versão não pode ser alterada; ajustes geram uma nova versão.', 'Congelar').then(function (s) { if (s) agir(req('POST', url(C.urls.viabilidadeCongelar, S.id, id))); });
    });

    /* documentos */
    $(document).on('click', '#tzDocNovo', function () {
        formModal('Novo documento no dossiê', [{n: 'tipo', l: 'Documento', c: 'desc', max: 80}, {n: 'responsavel', l: 'Responsável', c: 'mid', max: 100}, {n: 'obrigatorio', l: 'Obrigatório', c: 'mid', t: 'check', txt: 'Sim'}, {n: 'bloqueador', l: 'Bloqueia o avanço', c: 'mid', t: 'check', txt: 'Sim'}], {}, function (d) { return req('POST', url(C.urls.documentoNovo, S.id), d); });
    });
    $(document).on('click', '[data-doc-up]', function () {
        var id = $(this).data('doc-up');
        var m = modal('Anexar arquivo', '<div class="tz-f full"><label>Arquivo (pdf, imagem, office, dwg, kml)</label><input type="file" class="tz-in" name="arquivo" style="height:auto;padding:8px"></div>', {sm: true, botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Enviar', cls: 'primary', fn: function (m) {
            var arq = m.$el.find('[name=arquivo]')[0].files[0];
            if (!arq) { erro(['Selecione o arquivo a anexar.']); return; }
            var fd = new FormData(); fd.append('arquivo', arq);
            if (S.ocupado) return; S.ocupado = true;
            req('POST', url(C.urls.documentoAnexar, S.id, id), null, fd).then(function (r) { S.ocupado = false; m.close(); carregar(S.id).then(function () { ok(r.message); }); }, function (xhr) { S.ocupado = false; erro(xhr); });
        }}]});
    });
    /* kanban de documentos: arrastar o cartao muda a situacao (observacao opcional) */
    var kbArrasto = null; /* {kind: 'doc'|'an', id} */
    $(document).on('dragstart', '.tz-kcard[draggable]', function (e) {
        kbArrasto = {kind: $(this).data('kind') || 'doc', id: $(this).data('id')}; $(this).addClass('arrasto');
        if (e.originalEvent.dataTransfer) { e.originalEvent.dataTransfer.effectAllowed = 'move'; e.originalEvent.dataTransfer.setData('text/plain', String(kbArrasto.id)); }
    });
    $(document).on('dragend', '.tz-kcard', function () { kbArrasto = null; $(this).removeClass('arrasto'); $('.tz-kcol').removeClass('sobre'); });
    $(document).on('dragover', '.tz-kcol', function (e) { if (!kbArrasto || kbArrasto.kind !== ($(this).data('kind') || 'doc')) return; e.preventDefault(); $(this).addClass('sobre'); });
    $(document).on('dragleave', '.tz-kcol', function (e) { if (!$.contains(this, e.relatedTarget)) $(this).removeClass('sobre'); });
    $(document).on('drop', '.tz-kcol', function (e) {
        e.preventDefault();
        var a = kbArrasto, sit = $(this).data('sit'); kbArrasto = null; $('.tz-kcol').removeClass('sobre');
        if (!a || a.kind !== ($(this).data('kind') || 'doc')) return;
        if (a.kind === 'fe' && a.id === 'contrato') {
            agir(req('POST', url(C.urls.contratoAssinar, S.id), {data_assinatura: C.hoje, desfazer: sit === 'Pendente' ? 1 : 0}), true, true);
            return;
        }
        if (a.kind === 'fe') {
            var f =S.d.fechamento || {}, ks = ['escritura_data', 'registro_data', 'imissao_data'], i = ['escritura', 'registro', 'imissao'].indexOf(a.id);
            if (i < 0) return;
            var dados = {escritura_tabelionato: f.escritura_tabelionato, escritura_livro_folha: f.escritura_livro_folha, registro_matricula: f.registro_matricula, registro_protocolo: f.registro_protocolo, observacao: f.observacao};
            $.each(ks, function (j, k) { dados[k] = f[k] ? String(f[k]).slice(0, 10) : ''; });
            $.each(ks, function (j, k) {
                if (sit === 'Concluído' && j <= i && !dados[k]) dados[k] = C.hoje; /* respeita a ordem escritura -> registro -> imissao */
                if (sit === 'Pendente' && j >= i) dados[k] = '';
            });
            agir(req('POST', url(C.urls.fechamento, S.id), dados), true, true);
            return;
        }
        if (a.kind === 'pa') {
            var vig = S.d.pareceres.filter(function (p) { return p.vigente == 1 && p.area === a.id; })[0];
            if ((vig && vig.parecer === sit) || (!vig && sit === 'Pendente')) return;
            if (sit === 'Desfavorável') {
                pedirTexto('Justificativa • ' + AREAS[a.id], 'Justificativa do parecer desfavorável', 10).then(function (t) { if (t) agir(req('POST', url(C.urls.parecer, S.id), {area: a.id, parecer: sit, texto: t}), true, true); });
                return;
            }
            agir(req('POST', url(C.urls.parecer, S.id), {area: a.id, parecer: sit, texto: sit === 'Pendente' ? '' : (vig ? (vig.texto || '') : '')}), true, true);
            return;
        }
        if (a.kind === 'pi') {
            var it = (S.d.parecer_itens || []).filter(function (y) { return y.id == a.id; })[0];
            if (!it || it.situacao === sit) return;
            if (sit === 'Favorável com ressalva' || sit === 'Desfavorável') { pedirTexto('Considerações • ' + sit, 'Considerações sobre o documento', 5).then(function (t) { if (!t) return; var c = req('PATCH', url(C.urls.parecerItemSalvar, S.id, a.id), {situacao: sit, observacao: t}); agir(c, true, true).then(function () { avisarSemAnexo(it, sit, c); }); }); return; }
            var c = req('PATCH', url(C.urls.parecerItemSalvar, S.id, a.id), {situacao: sit}); agir(c, true, true).then(function () { avisarSemAnexo(it, sit, c); });
            return;
        }
        var lista = a.kind === 'an' ? S.d.analises : S.d.documentos;
        var x = lista.filter(function (y) { return y.id == a.id; })[0];
        if (!x || x.situacao === sit) return;
        agir(req('PATCH', url(a.kind === 'an' ? C.urls.analiseSalvar : C.urls.documentoSalvar, S.id, a.id), {situacao: sit}), true, true);
    });
    $(document).on('click', '[data-doc-ed]', function () {
        var id = $(this).data('doc-ed'), x = S.d.documentos.filter(function (y) { return y.id == id; })[0];
        formModal('Documento • ' + x.tipo, [{n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: ['Pendente', 'Recebido', 'Válido', 'Dispensado'], vazio: false}, {n: 'validade', l: 'Validade', c: 'mid', t: 'date'}, {n: 'responsavel', l: 'Responsável', c: 'mid', max: 100},
            {n: 'observacao', l: 'Observação (opcional)', c: 'full', t: 'textarea', rows: 3, max: 255}], x, function (d) { return req('PATCH', url(C.urls.documentoSalvar, S.id, id), d); });
    });
    $(document).on('click', '[data-doc-rm]', function () {
        var id = $(this).data('doc-rm');
        confirmar('Remover documento?', 'Somente itens sem arquivo e não obrigatórios podem ser removidos.', 'Remover').then(function (s) { if (s) agir(req('DELETE', url(C.urls.documentoRemover, S.id, id))); });
    });

    /* cadastro de areas de parecer */
    $(document).on('click', '#tzAreaNova', function () {
        formModal('Nova área de parecer', [{n: 'nome', l: 'Nome da área', c: 'full', max: 60}, {n: 'obrigatoria', l: 'Exigida antes da aprovação', c: 'mid', t: 'check', txt: 'Sim'}], {obrigatoria: 1},
            function (d) { return req('POST', C.urls.parecerAreaNova, d); }, {sm: true,
                aviso: 'A área aparece em todas as oportunidades da empresa. Quem tem a permissão de análise poderá registrar o parecer e os documentos dela.'});
    });
    $(document).on('click', '[data-area-ed]', function () {
        var k = $(this).data('area-ed'), a = (S.d.areas_parecer || []).filter(function (y) { return y.chave === k; })[0];
        if (!a) return;
        formModal('Editar área • ' + a.nome, [{n: 'nome', l: 'Nome da área', c: 'full', max: 60}, {n: 'obrigatoria', l: 'Exigida antes da aprovação', c: 'mid', t: 'check', txt: 'Sim'}, {n: 'ativa', l: 'Ativa', c: 'mid', t: 'check', txt: 'Sim'}], a,
            function (d) { return req('PATCH', url(C.urls.parecerAreaSalvar, a.id), d); }, {sm: true,
                aviso: 'Vale para todas as oportunidades da empresa. Desativar esconde a área, sem apagar pareceres e documentos já registrados.'});
    });

    /* documentos a conferir por area de parecer */
    $(document).on('click', '[data-pi-novo]', function () {
        var area = $(this).data('pi-novo');
        formModal('Documento a conferir • ' + AREAS[area], [{n: 'item', l: 'Documento', c: 'full', max: 200}, {n: 'obrigatorio', l: 'Obrigatório', c: 'mid', t: 'check', txt: 'Sim'}], {obrigatorio: 1},
            function (d) { d.area = area; return req('POST', url(C.urls.parecerItemNovo, S.id), d); }, {sm: true});
    });
    $(document).on('click', '[data-pi-up]', function () {
        var id = $(this).data('pi-up');
        modal('Anexar arquivo', '<div class="tz-f full"><label>Arquivo (pdf, imagem, office, dwg, kml)</label><input type="file" class="tz-in" name="arquivo" style="height:auto;padding:8px"></div>', {sm: true, botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Enviar', cls: 'primary', fn: function (m) {
            var arq = m.$el.find('[name=arquivo]')[0].files[0];
            if (!arq) { erro(['Selecione o arquivo a anexar.']); return; }
            var fd = new FormData(); fd.append('arquivo', arq);
            if (S.ocupado) return; S.ocupado = true;
            req('POST', url(C.urls.parecerItemAnexar, S.id, id), null, fd).then(function (r) { S.ocupado = false; m.close(); carregar(S.id).then(function () { ok(r.message); }); }, function (xhr) { S.ocupado = false; erro(xhr); });
        }}]});
    });
    $(document).on('click', '[data-pi-ed]', function () {
        var id = $(this).data('pi-ed'), it = (S.d.parecer_itens || []).filter(function (y) { return y.id == id; })[0];
        if (!it) return;
        formModal('Editar documento • ' + AREAS[it.area], [{n: 'item', l: 'Documento', c: 'full', max: 200}, {n: 'obrigatorio', l: 'Obrigatório', c: 'mid', t: 'check', txt: 'Sim'},
            {n: 'observacao', l: 'Observação / considerações', c: 'full', t: 'textarea', rows: 3, max: 255}], it, function (d) { return req('PATCH', url(C.urls.parecerItemSalvar, S.id, id), d); }, {sm: true});
    });
    $(document).on('click', '[data-pi-sit]', function () {
        var id = $(this).data('id'), sit = $(this).data('pi-sit'), it = (S.d.parecer_itens || []).filter(function (y) { return y.id == id; })[0];
        var c = req('PATCH', url(C.urls.parecerItemSalvar, S.id, id), {situacao: sit}); agir(c, true, true).then(function () { avisarSemAnexo(it, sit, c); });
    });
    $(document).on('click', '[data-pi-rm]', function () {
        var id = $(this).data('pi-rm');
        confirmar('Remover documento?', 'O item sairá da conferência (o arquivo anexado, se houver, continua guardado no histórico).', 'Remover').then(function (s) { if (s) agir(req('DELETE', url(C.urls.parecerItemRemover, S.id, id))); });
    });

    /* pareceres e aprovacao */
    $(document).on('click', '[data-parecer]', function () {
        var area = $(this).data('parecer');
        var vig = S.d.pareceres.filter(function (p) { return p.vigente == 1 && p.area === area; })[0] || {};
        formModal('Parecer • ' + AREAS[area], [{n: 'parecer', l: 'Parecer', c: 'full', t: 'select', o: ['Pendente'].concat(PARECERES), vazio: false}, {n: 'texto', l: 'Considerações (obrigatórias se Desfavorável)', c: 'full', t: 'textarea', rows: 4}], {parecer: vig.parecer, texto: vig.texto},
            function (d) { d.area = area; return req('POST', url(C.urls.parecer, S.id), d); }, {sm: true});
    });
    /** Margem abaixo do minimo nao impede o envio; so avisa quem envia e quem decide. */
    function avisoMargem() {
        var v = S.d.viabilidades[0];
        if (!v || C.margemMinima === undefined || Number(v.margem) >= C.margemMinima) return '';
        return '<div style="color:#c0392b;font-weight:700;margin-bottom:6px"><i class="fas fa-exclamation-triangle"></i> Margem projetada de ' + dec(v.margem) + '% abaixo do mínimo de ' + dec(C.margemMinima) + '%.</div>';
    }
    $(document).on('click', '#tzPreparar', function () {
        var a = S.d.viabilidades[0] || {};
        formModal('Enviar para aprovação', [{n: 'valor_recomendado', l: 'Valor recomendado (R$)', c: 'mid', t: 'money', v: S.d.oportunidade.valor_pedido}, {n: 'observacao', l: 'Observações para a alçada', c: 'full', t: 'textarea', rows: 3}], {},
            function (d) { return req('POST', url(C.urls.aprovPreparar, S.id), d); }, {sm: true, ok: 'Enviar',
                aviso: avisoMargem() + 'Exige viabilidade congelada (V' + (a.versao || '?') + ') e pareceres de ' + $.map(S.d.areas_parecer || [], function (a) { return a.ativa == 1 && a.obrigatoria == 1 ? a.nome : null; }).join(', ') + '. Você ficará registrado como o preparador e não poderá decidir.'});
    });
    $(document).on('click', '#tzDecidir', function () {
        var o = S.d.oportunidade, ap = S.d.aprovacao || {}, lim = S.d.limite_alcada;
        formModal('Decisão da aprovação • ' + o.codigo, [
            {n: 'decisao', l: 'Decisão', c: 'mid', t: 'select', o: [{id: 'APROVADA', nome: 'Aprovar para negociação'}, {id: 'RETORNADA', nome: 'Retornar para correção'}, {id: 'RECUSADA', nome: 'Recusar oportunidade'}], vazio: false},
            {n: 'valor_maximo', l: 'Valor máximo autorizado (R$)', c: 'mid', t: 'money', v: ap.valor_recomendado}, {n: 'validade', l: 'Validade da autorização', c: 'mid', t: 'date', v: maisDias(C.validadeDias)},
            {n: 'entrada_maxima_pct', l: 'Entrada máx. (%)', c: 'code', t: 'money', v: 20}, {n: 'parcelas_minimas', l: 'Saldo mín. (parc.)', c: 'code', t: 'num', v: 12},
            {n: 'condicoes', l: 'Condições obrigatórias (uma por linha)', c: 'full', t: 'textarea', rows: 5}, {n: 'justificativa', l: 'Observação da decisão (opcional)', c: 'full', t: 'textarea', rows: 3}], {},
            function (d) { return req('POST', url(C.urls.aprovDecidir, S.id), d); },
            {ok: 'Confirmar decisão', cls: 'success', aviso: 'Valor recomendado: <b>' + brl(ap.valor_recomendado) + '</b>. ' + (lim !== null && lim !== undefined ? 'Sua alçada: <b>' + brl(lim) + '</b>.' : 'Sua alçada: sem limite.') + ' Os campos de valor, validade e condições só valem para "Aprovar".'});
    });
    $(document).on('click', '[data-cond]', function () {
        var id = $(this).data('cond');
        pedirTexto('Condição atendida', 'Evidência (documento, protocolo, observação)', 5).then(function (t) { if (t) agir(req('POST', url(C.urls.condicao, S.id, id), {evidencia: t})); });
    });

    /* negociacao */
    $(document).on('click', '#tzPropostaNova', function () {
        formModal('Nova rodada de proposta', [{n: 'proponente', l: 'Proponente', c: 'mid', t: 'select', o: [{id: 'CONSTRUTORA', nome: 'Construtora'}, {id: 'PROPRIETARIO', nome: 'Proprietário (contraproposta)'}], vazio: false}, {n: 'data_proposta', l: 'Data', c: 'mid', t: 'date', v: C.hoje},
            {n: 'valor', l: 'Valor (R$)', c: 'mid', t: 'money'}, {n: 'entrada', l: 'Entrada em dinheiro (R$)', c: 'mid', t: 'money'}, {n: 'parcelas', l: 'Parcelas (0 = à vista)', c: 'code', t: 'num'},
            {n: 'permuta', l: 'Permuta em apartamentos (R$)', c: 'mid', t: 'money'}, {n: 'permuta_descricao', l: 'Apartamentos da permuta', c: 'full', max: 255, ph: 'Ex.: 4 apartamentos de 90 m², torre A, 10º andar'}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}], {},
            function (d) { return req('POST', url(C.urls.proposta, S.id), d); }, {aviso: 'Propostas da construtora não podem passar da alçada aprovada. Contrapropostas do proprietário podem ser registradas, mas só são aceitas dentro da alçada.'});
    });
    $(document).on('click', '[data-prop-ac]', function () {
        var id = $(this).data('prop-ac');
        confirmar('Aceitar proposta?', 'A proposta será conferida contra a alçada aprovada e as demais rodadas em aberto serão superadas.', 'Aceitar').then(function (s) { if (s) agir(req('POST', url(C.urls.propostaDecidir, S.id, id), {acao: 'ACEITAR'})); });
    });
    $(document).on('click', '[data-prop-rc]', function () {
        var id = $(this).data('prop-rc');
        pedirTexto('Recusar proposta', 'Motivo da recusa', 5).then(function (t) { if (t) agir(req('POST', url(C.urls.propostaDecidir, S.id, id), {acao: 'RECUSAR', justificativa: t})); });
    });

    /* contrato e pagamentos */
    $(document).on('click', '#tzCtEd', function () {
        formModal('Contrato', [{n: 'condicoes_suspensivas', l: 'Condições suspensivas', c: 'full', t: 'textarea', rows: 4, ph: 'Ambiental, sondagem, certidões, aprovação do projeto preliminar...'}, {n: 'clausulas_revisadas', l: 'Revisão jurídica das cláusulas (imissão na posse, tributos, escritura e registro)', c: 'full', t: 'textarea', rows: 4}], S.d.contrato,
            function (d) { return req('POST', url(C.urls.contrato, S.id), d); });
    });
    $(document).on('click', '#tzCtEnv', function () {
        confirmar('Enviar para assinatura?', 'O sistema registra o envio; a coleta das assinaturas é feita fora dele (não há integração com assinatura eletrônica).', 'Enviar').then(function (s) { if (s) agir(req('POST', url(C.urls.contratoEnviar, S.id))); });
    });
    $(document).on('click', '#tzCtAss', function () {
        formModal('Registrar assinatura', [{n: 'data_assinatura', l: 'Data da assinatura', c: 'mid', t: 'date', v: C.hoje}], {}, function (d) { return req('POST', url(C.urls.contratoAssinar, S.id), d); }, {sm: true,
            aviso: 'Anexe o contrato assinado em Documentos (item "Contrato assinado") — ele é exigido para avançar.'});
    });
    function formPag(p) {
        formModal(p ? 'Editar pagamento' : 'Novo pagamento', [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: C.tiposPagamento, vazio: false}, {n: 'vencimento', l: 'Vencimento', c: 'mid', t: 'date'}, {n: 'valor', l: 'Valor (R$)', c: 'mid', t: 'money'}, {n: 'descricao', l: 'Descrição', c: 'full', max: 160}], p || {},
            function (d) { if (p) d.id = p.id; return req('POST', url(C.urls.pagamento, S.id), d); }, {sm: true});
    }
    $(document).on('click', '#tzPagNovo', function () { formPag(null); });
    $(document).on('click', '[data-pag-ed]', function () { var id = $(this).data('pag-ed'); formPag(S.d.pagamentos.filter(function (p) { return p.id == id; })[0]); });
    $(document).on('click', '[data-pag-rm]', function () {
        var id = $(this).data('pag-rm');
        confirmar('Remover pagamento?', 'Somente lançamentos ainda não gerados no financeiro.', 'Remover').then(function (s) { if (s) agir(req('DELETE', url(C.urls.pagamentoRemover, S.id, id))); });
    });
    $(document).on('click', '#tzCron', function () {
        formModal('Gerar cronograma do contrato', [{n: 'primeiro_vencimento', l: 'Vencimento do sinal / 1ª parcela', c: 'mid', t: 'date', v: maisDias(7)}], {}, function (d) { return req('POST', url(C.urls.cronograma, S.id), d); }, {sm: true,
            aviso: 'Substitui o sinal e as parcelas ainda planejados por: entrada + saldo dividido em parcelas mensais, conforme o contrato.'});
    });

    /* fechamento */
    $(document).on('click', '#tzFeEd', function () {
        formModal('Escritura, registro e imissão na posse', [
            {sep: 'Escritura'}, {n: 'escritura_data', l: 'Data', c: 'mid', t: 'date'}, {n: 'escritura_tabelionato', l: 'Tabelionato', c: 'desc', max: 120}, {n: 'escritura_livro_folha', l: 'Livro / folha', c: 'mid', max: 60},
            {sep: 'Registro em cartório'}, {n: 'registro_data', l: 'Data', c: 'mid', t: 'date'}, {n: 'registro_matricula', l: 'Matrícula resultante', c: 'mid', max: 60}, {n: 'registro_protocolo', l: 'Protocolo', c: 'mid', max: 60},
            {sep: 'Imissão na posse'}, {n: 'imissao_data', l: 'Data', c: 'mid', t: 'date'}, {n: 'observacao', l: 'Observação', c: 'desc', max: 255}], S.d.fechamento, function (d) { return req('POST', url(C.urls.fechamento, S.id), d); });
    });
    $(document).on('click', '#tzConcluir', function () {
        var o = C.opcoes, cv = S.d.centro_vinculado;
        if (cv && cv.sem_geracao) {
            formModal('Concluir aquisição', [{sep: 'Centro de custo ' + cv.cod + (cv.nome ? ' — ' + cv.nome : '')}], {},
                function () { return req('POST', url(C.urls.concluir, S.id), {}); }, {ok: 'Concluir aquisição', cls: 'success', sm: true,
                    aviso: 'Este terreno já está vinculado ao centro de custo <b>' + esc(cv.cod) + '</b>, que já tem <b>' + cv.lancamentos + ' lançamento(s)</b> de aquisição no financeiro (' + brl(cv.total) + '). A conclusão <b>não gera lançamentos</b>: cria só o ativo Terreno e conclui a aquisição. Os pagamentos planejados ficam como referência.'});
            return;
        }
        formModal('Concluir aquisição', [
            {n: 'conta_id', l: 'Conta do plano de contas', c: 'desc', t: 'select', o: o.contas}, {n: 'serie_id', l: 'Série (opcional)', c: 'mid', t: 'select', o: o.series},
            {n: 'ca_cod', l: 'Centro de custo / empreendimento existente', c: 'desc', t: 'select', o: o.centros}, {n: 'criar_empreendimento', l: 'Ou criar novo', c: 'mid', t: 'check', txt: 'Criar empreendimento'},
            {n: 'nome_empreendimento', l: 'Nome do novo empreendimento', c: 'full', max: 255, ph: 'Em branco usa o nome da oportunidade'}], {criar_empreendimento: 0},
            function (d) { return req('POST', url(C.urls.concluir, S.id), d); }, {ok: 'Concluir aquisição', cls: 'success',
                aviso: 'Ao concluir: cria o ativo Terreno e gera os pagamentos planejados como contas a pagar (fluxo) para o proprietário principal. A operação é única e fica registrada no histórico.'});
    });
    $(document).on('click', '#tzConverter', function () {
        formModal('Converter em empreendimento', [{n: 'nome_empreendimento', l: 'Nome do empreendimento', c: 'full', max: 255, ph: 'Em branco usa o nome da oportunidade'}], {}, function (d) { return req('POST', url(C.urls.converter, S.id), d); }, {sm: true, ok: 'Converter',
            aviso: 'Cria o centro de custo/empreendimento e reaponta os lançamentos ainda não pagos. O dossiê, as premissas e a viabilidade aprovada permanecem no histórico.'});
    });

    /* ------------------------------------------------------------------ permissoes */
    var PERM_GRUPOS = [
        {t: 'Consulta e cadastro', i: 'fa-folder-open', a: ['visualizar', 'criar', 'avancar']},
        {t: 'Análise e pareceres', i: 'fa-clipboard-check', a: ['analisar', 'parecer_engenharia', 'parecer_arquitetura', 'parecer_prefeitura', 'parecer_juridico', 'parecer_financeiro']},
        {t: 'Decisão e negociação', i: 'fa-gavel', a: ['preparar_aprovacao', 'aprovar', 'negociar']},
        {t: 'Execução', i: 'fa-file-signature', a: ['contratar', 'fechar', 'excluir']}
    ];
    var PERM_PERFIS = {
        'Consulta': ['visualizar'],
        'Analista': ['visualizar', 'criar', 'avancar', 'analisar'],
        'Engenharia': ['visualizar', 'analisar', 'parecer_engenharia'],
        'Arquitetura': ['visualizar', 'analisar', 'parecer_arquitetura'],
        'Prefeitura': ['visualizar', 'analisar', 'parecer_prefeitura'],
        'Jurídico': ['visualizar', 'analisar', 'parecer_juridico'],
        'Financeiro': ['visualizar', 'analisar', 'parecer_financeiro', 'preparar_aprovacao'],
        'Diretoria': ['visualizar', 'aprovar'],
        'Gestor': ['visualizar', 'criar', 'avancar', 'analisar', 'preparar_aprovacao', 'negociar', 'contratar', 'fechar']
    };
    var PERM = {usuarios: [], resumo: {}, acoes: {}, uid: '', sujo: false};

    function permMoeda(v) { var n = parseFloat(String(v).replace(/\./g, '').replace(',', '.')); return isNaN(n) ? '' : n.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function permSujo(s) { PERM.sujo = s; $('#tzPermSujo').toggleClass('tz-hide', !s); }

    function permLista() {
        var q = ($('#tzPermBusca').val() || '').toLowerCase();
        var h = $.map(PERM.usuarios, function (u) {
            if (q && u.name.toLowerCase().indexOf(q) < 0) { return null; }
            var r = PERM.resumo[u.id], n = r ? r.n : 0;
            return '<div class="tz-pu' + (String(u.id) === String(PERM.uid) ? ' on' : '') + '" data-id="' + u.id + '"><span class="av">' + esc(u.name.substr(0, 1).toUpperCase()) + '</span>' +
                '<span class="nm">' + esc(u.name) + '<small>' + (n ? n + ' ação(ões)' + (r.lim !== null && r.lim !== undefined ? ' · alçada R$ ' + permMoeda(r.lim) : '') : 'sem permissões') + '</small></span>' +
                '<span class="tz-badge ' + (n ? 'green' : '') + '">' + n + '</span></div>';
        }).join('');
        $('#tzPermLista').html(h || '<div class="tz-sub" style="padding:14px">Nenhum usuário encontrado.</div>');
    }

    function permEditor(atual, lim) {
        var u = $.grep(PERM.usuarios, function (x) { return String(x.id) === String(PERM.uid); })[0];
        if (!u) { return '<div class="tz-pvazio"><i class="fas fa-user-lock"></i><p>Selecione um usuário ao lado para definir o que ele pode fazer em Aquisição de Terreno.</p></div>'; }
        var h = '<div class="tz-phead"><div><h3>' + esc(u.name) + '</h3><span class="tz-sub">Permissões nesta empresa</span></div><span id="tzPermSujo" class="tz-badge orange tz-hide">Alterações não salvas</span></div>' +
            '<div class="tz-pperfis"><span class="tz-sub">Perfis rápidos:</span>' + $.map(PERM_PERFIS, function (v, k) { return '<button type="button" class="tz-chip" data-perfil="' + esc(k) + '">' + esc(k) + '</button>'; }).join('') +
            '<button type="button" class="tz-chip" data-perfil="__todas">Marcar todas</button><button type="button" class="tz-chip" data-perfil="__nenhuma">Limpar</button></div>';
        $.each(PERM_GRUPOS, function (i, g) {
            h += '<div class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas ' + g.i + '"></i> ' + esc(g.t) + '</span><a href="#" class="tz-pgall">alternar grupo</a></div><div class="tz-perm">' +
                $.map(g.a, function (k) { return PERM.acoes[k] ? '<label><input type="checkbox" class="tz-pa" value="' + k + '"' + (atual[k] ? ' checked' : '') + '> ' + esc(PERM.acoes[k]) + '</label>' : ''; }).join('') + '</div></div>';
        });
        h += '<div id="tzPermAlcada" class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas fa-coins"></i> Alçada de aprovação</span></div>' +
            '<div class="tz-fg"><div class="tz-f mid"><label>Valor máximo que pode aprovar (R$)</label><input class="tz-in" id="tzPermLim" value="' + esc(lim) + '" placeholder="Em branco = sem limite" inputmode="decimal"></div></div>' +
            '<div class="tz-sub" style="margin-top:6px">Propostas e aquisições acima desse valor precisam ser decididas por outro usuário.</div></div>' +
            '<div id="tzPermSeg" class="tz-aviso tz-hide"><i class="fas fa-exclamation-triangle"></i> Este usuário prepara e também aprova. Com a segregação de funções ativa, ele não poderá decidir as aprovações que preparou.</div>' +
            '<div style="margin-top:16px;display:flex;gap:8px;align-items:center"><button type="button" class="tz-btn primary" id="tzPermSalvar"><i class="fas fa-save"></i> Salvar permissões</button><button type="button" class="tz-btn" id="tzPermDesfazer">Descartar alterações</button></div>';
        return h;
    }
    function permAtualizar() {
        var ap = $('.tz-pa[value="aprovar"]').is(':checked'), pr = $('.tz-pa[value="preparar_aprovacao"]').is(':checked');
        $('#tzPermAlcada').toggleClass('tz-hide', !ap);
        $('#tzPermSeg').toggleClass('tz-hide', !(C.segregacao && ap && pr));
    }

    function carregarPermissoes(uid) {
        req('GET', C.urls.permDados, {usuario_id: uid || ''}).then(function (r) {
            PERM.usuarios = r.usuarios; PERM.resumo = r.resumo || {}; PERM.acoes = r.acoes; PERM.uid = uid || '';
            var atual = {}, lim = '';
            $.each(r.atuais, function (i, a) { atual[a.acao] = true; if (a.acao === 'aprovar' && a.valor_limite !== null) { lim = permMoeda(a.valor_limite); } });
            $('#tzPermCorpo').html('<div class="tz-pm"><div class="tz-pml"><input class="tz-in" id="tzPermBusca" placeholder="Buscar usuário"><div id="tzPermLista"></div></div><div class="tz-pme" id="tzPermEd">' + permEditor(atual, lim) + '</div></div>');
            permLista(); permAtualizar(); permSujo(false);
        }, erro);
    }
    function permTrocar(uid) {
        if (!PERM.sujo) { carregarPermissoes(uid); return; }
        confirmar('Descartar alterações?', 'Há alterações não salvas para este usuário.', 'Descartar').then(function (sim) { if (sim) { carregarPermissoes(uid); } });
    }
    $(document).on('click', '.tz-pu', function () { permTrocar($(this).data('id')); });
    $(document).on('input', '#tzPermBusca', permLista);
    $(document).on('change', '.tz-pa', function () { permSujo(true); permAtualizar(); });
    $(document).on('input', '#tzPermLim', function () { permSujo(true); });
    $(document).on('blur', '#tzPermLim', function () { this.value = permMoeda(this.value); });
    $(document).on('click', '.tz-pgall', function (e) {
        e.preventDefault();
        var cks = $(this).closest('.tz-pgrupo').find('.tz-pa'), todos = cks.length === cks.filter(':checked').length;
        cks.prop('checked', !todos); permSujo(true); permAtualizar();
    });
    $(document).on('click', '[data-perfil]', function () {
        var p = $(this).data('perfil'), lista = p === '__todas' ? Object.keys(PERM.acoes) : (p === '__nenhuma' ? [] : PERM_PERFIS[p]);
        $('.tz-pa').each(function () { $(this).prop('checked', lista.indexOf(this.value) >= 0); });
        permSujo(true); permAtualizar();
    });
    $(document).on('click', '#tzPermDesfazer', function () { carregarPermissoes(PERM.uid); });
    $(document).on('click', '#tzPermSalvar', function () {
        var uid = PERM.uid, acoes = $('.tz-pa:checked').map(function () { return this.value; }).get();
        var lim = acoes.indexOf('aprovar') >= 0 ? $('#tzPermLim').val() : '';
        req('POST', C.urls.permSalvar, {usuario_id: uid, acoes: acoes, valor_limite: lim}).then(function (r) { ok(r.message); carregarPermissoes(uid); }, erro);
    });
    if (C.abrirPermissoes) { carregarPermissoes(''); }
})(jQuery);
