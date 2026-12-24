/* Projetos, Compatibilizacao e Licencas: painel por empreendimento + area de trabalho (abas), tudo via jQuery/AJAX.
 * Mensagens em SweetAlert; arrastar cartoes (kanban) e silencioso. Reaproveita o visual e os padroes do modulo de Estruturacao. */
(function ($) {
    'use strict';
    var C = window.PRJ;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var S = {id: null, d: null, tab: 'painel', sub: {contratacao: 'contratos', licencas: 'protocolos'}, vp: null, vv: null, ocupado: false};
    S.dicas = (function () { try { return localStorage.getItem('prjDicas2') === '1'; } catch (e) { return false; } })();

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
    function btn(attr, txt, cls, ic) { return '<button type="button" class="tz-btn ' + (cls || 'sm') + '" ' + attr + '>' + (ic ? '<i class="fas ' + ic + '"></i> ' : '') + txt + '</button>'; }
    function tabela(cab, linhas, vazio) { return '<div class="tz-tw"><table class="tz-tbl"><thead><tr>' + cab.map(function (c) { return '<th>' + c + '</th>'; }).join('') + '</tr></thead><tbody>' + (linhas.length ? linhas.join('') : '<tr><td colspan="' + cab.length + '" class="tz-sub">' + esc(vazio || 'Nenhum registro.') + '</td></tr>') + '</tbody></table></div>'; }
    function sel1(arr, id) { return $.grep(arr || [], function (x) { return x.id == id; })[0]; }
    function projNome(id) { var p = sel1(S.d.projetos, id); return p ? p.disciplina : '—'; }
    function fornNome(cod) { return cod ? ((S.d.fornecedores || {})[cod] || 'Cód. ' + cod) : '—'; }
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
    function erro(xhr) {
        var l = $.isArray(xhr) ? xhr : errosDe(xhr);
        var html = l.length > 1 ? '<div style="text-align:left"><b>' + esc(l[0]) + '</b><ul style="margin:8px 0 0 18px">' + l.slice(1).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' : esc(l[0]);
        return Swal.fire({title: 'Atenção', html: html, type: 'error', icon: 'error', confirmButtonText: 'Entendi'});
    }
    function ok(msg) { return Swal.fire({title: 'Sucesso', text: msg, type: 'success', icon: 'success', timer: 1600, showConfirmButton: false}); }
    function confirmar(t, txt, b) { return Swal.fire({title: t, text: txt, type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: b || 'Confirmar', cancelButtonText: 'Cancelar'}).then(function (r) { return !!(r && (r.value || r.isConfirmed)); }); }
    function pedirTexto(t, rotulo, min) {
        return Swal.fire({title: t, input: 'textarea', inputPlaceholder: rotulo, showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Cancelar',
            inputValidator: function (v) { return (!v || v.trim().length < (min || 10)) ? 'Informe ao menos ' + (min || 10) + ' caracteres.' : null; }
        }).then(function (r) { return (r && (r.value || r.isConfirmed) && r.value) ? String(r.value).trim() : null; });
    }
    /** Executa a chamada e recarrega o empreendimento aberto. silencioso = sem aviso de sucesso (arrastes do kanban). */
    function agir(promessa, silencioso) {
        if (S.ocupado) return $.Deferred().reject().promise();
        S.ocupado = true;
        return promessa.then(function (r) {
            S.ocupado = false;
            return carregar(S.id).then(function () { return silencioso ? undefined : ok(r && r.message); });
        }, function (xhr) { S.ocupado = false; erro(xhr); });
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
    function modal(titulo, corpo, opts) {
        opts = opts || {};
        var $bg = $('<div class="tz-modal-bg"><div class="tz-modal' + (opts.sm ? ' sm' : '') + '"><div class="tz-mh"><b>' + esc(titulo) + '</b><button type="button" class="tz-btn sm" data-x>✕</button></div><div class="tz-mb">' + corpo + '</div><div class="tz-mf"></div></div></div>');
        var $f = $bg.find('.tz-mf'), m = {$el: $bg, close: function () { $bg.remove(); pilha.pop(); }};
        $bg.on('click', '[data-x]', m.close);
        $.each(opts.botoes || [], function (i, b) { var $b = $('<button type="button" class="tz-btn ' + (b.cls || '') + '">' + b.t + '</button>'); $b.on('click', function () { b.fn(m, $b); }); $f.append($b); });
        if (!(opts.botoes || []).length) $f.hide();
        $bg.appendTo('body'); $bg.find('select').each(function () { selectPesquisavel(this); }); pilha.push(m);
        return m;
    }
    $(document).on('keydown', function (e) { if (e.key === 'Escape' && pilha.length && !$('.swal2-container').length && !$('.tz-ss-pop').length) pilha[pilha.length - 1].close(); });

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
        } else if (f.t === 'textarea') { h += '<textarea class="tz-ta" rows="' + (f.rows || 3) + '"' + (f.max ? ' maxlength="' + f.max + '"' : '') + ' name="' + f.n + '" placeholder="' + esc(f.ph || '') + '">' + esc(val) + '</textarea>'; }
        else if (f.t === 'check') { h += '<label style="font-weight:600;text-transform:none;font-size:12px"><input type="checkbox" name="' + f.n + '" value="1"' + (val && val !== '0' ? ' checked' : '') + '> ' + esc(f.txt || '') + '</label>'; }
        else if (f.t === 'file') { h += '<input type="file" class="tz-in" name="' + f.n + '" style="height:auto;padding:8px">'; }
        else {
            if (f.t === 'money' && val !== '' && !isNaN(Number(val))) val = dec(val);
            if (f.t === 'date') val = String(val).slice(0, 10);
            h += '<input class="tz-in" type="' + (f.t === 'date' ? 'date' : 'text') + '" name="' + f.n + '" value="' + esc(val) + '" placeholder="' + esc(f.ph || '') + '"' + (f.t === 'money' ? ' inputmode="decimal" data-money' : (f.t === 'num' ? ' inputmode="numeric"' : '')) + (f.max ? ' maxlength="' + f.max + '"' : '') + (f.ro ? ' readonly' : '') + '>';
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
        chamada.then(function (r) {
            S.ocupado = false; m.close();
            $.when(depois ? depois(r) : (S.id ? carregar(S.id) : null)).then(function () { ok(r && r.message); });
        }, function (xhr) { S.ocupado = false; erro(xhr); });
    }
    function formModal(titulo, campos, valores, enviar, opts) {
        opts = opts || {};
        var corpo = (opts.aviso ? '<div class="tz-alert">' + opts.aviso + '</div>' : '') + '<div class="tz-fg">' + $.map(campos, function (f) { return campo(f, valores || {}); }).join('') + '</div>';
        var m = modal(titulo, corpo, {sm: opts.sm, botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: opts.ok || 'Salvar', cls: opts.cls || 'primary', fn: function (mm) { submeter(mm, enviar(coletar(mm.$el), mm), opts.depois); }}]});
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
    function carregar(id) {
        return req('GET', eu(id, '/dados')).then(function (r) { S.id = id; S.d = r; render(); }, function (xhr) { erro(xhr); });
    }
    function abrir(id) { $('#prjPainel,#prjPerm').addClass('tz-hide'); $('#prjDetalhe').removeClass('tz-hide').html('<div class="tz-sub" style="padding:30px">Carregando...</div>'); S.tab = 'painel'; S.vp = null; S.vv = null; carregar(id); }
    function voltar() { window.location.href = C.base; }
    var ABAS = [['painel', 'Painel'], ['plano', 'Plano de projetos'], ['contratacao', 'Contratações'], ['cronograma', 'Cronograma'], ['versoes', 'Documentos e versões'], ['compat', 'Compatibilização'], ['art', 'ART e RRT'], ['licencas', 'Licenças e protocolos'], ['pacote', 'Pacote executivo'], ['historico', 'Histórico']];
    var PASSO_ABA = ['painel', 'plano', 'versoes', 'compat', 'versoes', 'licencas', 'licencas', 'pacote'];
    function render() {
        var d = S.d, e = d.empreendimento;
        var h = '<div class="tz-head"><div><h1>' + esc(e.codigo) + ' • ' + esc(e.nome) + '</h1><p>' + esc(e.endereco || '') + '</p></div><div class="tz-actions">' + btn('id="prjVoltar"', 'Painel', '', 'fa-arrow-left') + '</div></div>';
        h += '<div class="tz-card tz-flow">' + $.map(d.fluxo.passos, function (p, i) { return '<div class="tz-step ' + (p.feito ? 'done' : (p.atual ? 'current' : '')) + '" data-aba="' + PASSO_ABA[i] + '" style="cursor:pointer">' + (i + 1) + '. ' + esc(p.nome) + '</div>' + (i < d.fluxo.passos.length - 1 ? '<span class="tz-arrow">→</span>' : ''); }).join('') + '</div>';
        h += '<div class="tz-card"><div class="tz-tabs">' + $.map(ABAS, function (a) { return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</div><div class="tz-body" id="prjAba"></div></div>';
        $('#prjDetalhe').html(h); $('#prjAba').html(aba());
    }
    function ajuda() {
        var t = HELP[S.tab]; if (!t) return '';
        return S.dicas ? '<div class="tz-dica"><i class="fas fa-info-circle"></i><div>' + esc(t) + ' <a href="#" data-dicas="0">ocultar dicas</a></div></div>' : '<div style="text-align:right;margin-bottom:6px"><a href="#" class="tz-dica-link" data-dicas="1"><i class="fas fa-question-circle"></i> mostrar dicas</a></div>';
    }
    function aba() {
        var f = {painel: tPainel, plano: tPlano, contratacao: tContratacao, cronograma: tCronograma, versoes: tVersoes, compat: tCompat, art: tArt, licencas: tLicencas, pacote: tPacote, historico: tHistorico}[S.tab];
        return f ? ajuda() + f() : '';
    }
    $(document).on('click', '[data-dicas]', function (e) { e.preventDefault(); S.dicas = String($(this).data('dicas')) === '1'; try { localStorage.setItem('prjDicas2', S.dicas ? '1' : '0'); } catch (x) {} $('#prjAba').html(aba()); });
    $(document).on('click', '#prjPainel tr.clk', function () { abrir($(this).data('id')); });
    $(document).on('click', '#prjVoltar', voltar);
    $(document).on('click', '.tz-tab', function () { S.tab = $(this).data('tab'); render(); });
    $(document).on('click', '.tz-step[data-aba]', function () { S.tab = $(this).data('aba'); render(); });
    $(document).on('click', '[data-sub]', function () { var p = String($(this).data('sub')).split(':'); S.sub[p[0]] = p[1]; $('#prjAba').html(aba()); });

    /* ------------------------------------------------------------------ opcoes e formularios */
    function optProj() { return $.map(S.d.projetos, function (p) { return {id: p.id, nome: p.disciplina}; }); }
    function optVersoes() { var o = []; $.each(S.d.projetos, function (i, p) { $.each(p.versoes, function (j, v) { o.push({id: v.id, nome: p.disciplina + ' V' + v.versao + ' (' + v.status + ')'}); }); }); return o; }
    function optContratos(so) { return $.map($.grep(S.d.contratos, function (c) { return !so || c.situacao === so; }), function (c) { return {id: c.id, nome: c.numero + ' — ' + projNome(c.projeto_id)}; }); }
    function optEstrutura() { var n = {}; $.each(S.d.estrutura, function (i, x) { n[x.id] = x; }); return $.map(S.d.estrutura, function (x) { return {id: x.id, nome: (x.pai_id && n[x.pai_id] ? n[x.pai_id].nome + ' › ' : '') + x.nome}; }); }
    function tiposO(o) { return $.map(o, function (n, k) { return {id: k, nome: n}; }); }
    var FORMS = {
        projetos: function () { return [{n: 'disciplina', l: 'Disciplina', c: 'half', max: 80}, {n: 'fase', l: 'Fase', c: 'mid', t: 'select', o: tiposO(C.fases), vazio: false}, {n: 'minimo', l: 'Obrigatória', c: 'mid', t: 'check', txt: 'Para o orçamento'},
            {n: 'escopo', l: 'Escopo', c: 'full', t: 'textarea', rows: 2, max: 255}, {n: 'entregaveis', l: 'Entregáveis', c: 'full', t: 'textarea', rows: 4, max: 2000}, {n: 'responsavel', l: 'Responsável', c: 'half', max: 120}, {n: 'cli_cod', l: 'Cód. do projetista', c: 'code', t: 'num'},
            {n: 'progresso', l: 'Progresso (%)', c: 'code', t: 'num'}, {n: 'inicio_previsto', l: 'Início previsto', c: 'mid', t: 'date'}, {n: 'fim_previsto', l: 'Fim previsto', c: 'mid', t: 'date'}]; },
        propostas: function () { return [{n: 'projeto_id', l: 'Disciplina', c: 'half', t: 'select', o: optProj()}, {n: 'fornecedor_cli', l: 'Proponente', c: 'half', t: 'num'}, {n: 'valor', l: 'Valor (R$)', c: 'mid', t: 'money'}, {n: 'prazo_dias', l: 'Prazo (dias)', c: 'mid', t: 'num'},
            {n: 'revisoes', l: 'Revisões incluídas', c: 'mid', t: 'num'}, {n: 'nota_tecnica', l: 'Nota técnica (0-10)', c: 'mid', t: 'money'}, {n: 'escopo', l: 'Escopo', c: 'full', max: 255}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}]; },
        contratos: function () { return [{n: 'projeto_id', l: 'Disciplina', c: 'half', t: 'select', o: optProj()}, {n: 'fornecedor_cli', l: 'Projetista', c: 'half', t: 'num'}, {n: 'valor', l: 'Valor (R$)', c: 'mid', t: 'money'}, {n: 'prazo', l: 'Prazo', c: 'mid', t: 'date'},
            {n: 'conta_id', l: 'Cód. da conta', c: 'code', t: 'num'}, {n: 'solicitacao_id', l: 'Solicitação (opc.)', c: 'mid', t: 'num'}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}]; },
        etapas: function () { return [{n: 'contrato_id', l: 'Contrato', c: 'half', t: 'select', o: optContratos('Rascunho'), vazio: false}, {n: 'descricao', l: 'Etapa', c: 'half', max: 120}, {n: 'percentual', l: '% do contrato', c: 'mid', t: 'money'}, {n: 'valor', l: 'Valor (R$)', c: 'mid', t: 'money'},
            {n: 'vencimento', l: 'Vencimento', c: 'mid', t: 'date'}, {n: 'condicao', l: 'Condição', c: 'half', max: 120, ph: 'Ex.: Aprovação interna'}, {n: 'versao_id', l: 'Entrega vinculada', c: 'full', t: 'select', o: optVersoes()}]; },
        aditivos: function () { return [{n: 'contrato_id', l: 'Contrato', c: 'half', t: 'select', o: $.grep(optContratos(), function (o) { var c = sel1(S.d.contratos, o.id); return c && (c.situacao === 'Aprovado' || c.situacao === 'Em execução'); }), vazio: false}, {n: 'valor', l: 'Valor (R$)', c: 'mid', t: 'money'}, {n: 'prazo_dias', l: 'Prazo (dias)', c: 'mid', t: 'num'},
            {n: 'descricao', l: 'Descrição', c: 'full', max: 255}]; },
        compat: function () { return [{n: 'prioridade', l: 'Prioridade', c: 'mid', t: 'select', o: C.prioridades, vazio: false}, {n: 'prazo', l: 'Prazo', c: 'mid', t: 'date'}, {n: 'responsavel', l: 'Responsável', c: 'mid', max: 120},
            {n: 'projeto_origem_id', l: 'Disciplina de origem', c: 'half', t: 'select', o: optProj()}, {n: 'projeto_id', l: 'Disciplina afetada', c: 'half', t: 'select', o: optProj()}, {n: 'estrutura_id', l: 'Bloco / pavimento', c: 'half', t: 'select', o: optEstrutura()},
            {n: 'unidade_id', l: 'Unidade', c: 'mid', t: 'select', o: $.map(S.d.unidades, function (u) { return {id: u.id, nome: u.numero}; })}, {n: 'local', l: 'Local', c: 'mid', max: 120}, {n: 'descricao', l: 'Descrição do conflito', c: 'full', max: 255},
            {n: 'solucao', l: 'Solução proposta', c: 'full', t: 'textarea', rows: 3, max: 2000}, {n: 'versao_corretiva_id', l: 'Versão corretiva', c: 'full', t: 'select', o: optVersoes()}]; },
        art: function () { return [{n: 'projeto_id', l: 'Disciplina', c: 'half', t: 'select', o: optProj()}, {n: 'contrato_id', l: 'Contrato', c: 'half', t: 'select', o: optContratos()}, {n: 'tipo', l: 'Tipo', c: 'code', t: 'select', o: C.tiposArt, vazio: false}, {n: 'conselho', l: 'Conselho', c: 'code', t: 'select', o: C.conselhos},
            {n: 'responsavel_tecnico', l: 'Responsável técnico', c: 'half', max: 120}, {n: 'numero', l: 'Número', c: 'mid', max: 40}, {n: 'emissao', l: 'Emissão', c: 'mid', t: 'date'}, {n: 'pagamento', l: 'Pagamento', c: 'mid', t: 'select', o: ['Pendente', 'Pago'], vazio: false},
            {n: 'pagamento_data', l: 'Data do pagamento', c: 'mid', t: 'date'}, {n: 'validade', l: 'Validade', c: 'mid', t: 'date'}]; },
        licencas: function () { return [{n: 'nome', l: 'Licença / aprovação', c: 'desc', max: 120}, {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: C.situacoesLicenca, vazio: false}, {n: 'orgao', l: 'Órgão', c: 'mid', max: 80}, {n: 'municipio', l: 'Município', c: 'mid', max: 80}, {n: 'tipo', l: 'Tipo', c: 'mid', max: 40},
            {n: 'protocolo', l: 'Protocolo', c: 'mid', max: 40}, {n: 'data_protocolo', l: 'Data do protocolo', c: 'mid', t: 'date'}, {n: 'previsao', l: 'Previsão', c: 'mid', t: 'date'}, {n: 'validade', l: 'Validade', c: 'mid', t: 'date'},
            {n: 'bloqueia', l: 'Bloqueia', c: 'mid', t: 'select', o: [{id: '', nome: 'Nada'}].concat($.map(C.bloqueia, function (b) { return {id: b, nome: b}; })), vazio: false}, {n: 'bloqueio', l: 'Chave da Estruturação', c: 'half', t: 'select', o: [{id: '', nome: 'Nenhuma'}, {id: 'ALVARA_CONSTRUCAO', nome: 'Alvará de Construção'}, {id: 'REGISTRO_INCORPORACAO', nome: 'Registro da Incorporação'}], vazio: false},
            {n: 'responsavel_interno', l: 'Responsável interno', c: 'half', max: 100}, {n: 'pendencias', l: 'Pendências', c: 'full', max: 255}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}]; },
        exigencias: function () { return [{n: 'licenca_id', l: 'Licença', c: 'half', t: 'select', o: $.map(S.d.licencas, function (l) { return {id: l.id, nome: l.nome}; }), vazio: false}, {n: 'projeto_id', l: 'Disciplina', c: 'half', t: 'select', o: optProj()}, {n: 'responsavel', l: 'Responsável', c: 'half', max: 120},
            {n: 'prazo', l: 'Prazo', c: 'mid', t: 'date'}, {n: 'impeditiva', l: 'Impeditiva', c: 'mid', t: 'check', txt: 'Impede o prosseguimento'}, {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: C.situacoesExigencia, vazio: false}, {n: 'descricao', l: 'Exigência', c: 'full', max: 255}]; },
        modelos: function () { return [{n: 'nome', l: 'Licença', c: 'desc', max: 120}, {n: 'ordem', l: 'Ordem', c: 'code', t: 'num'}, {n: 'orgao', l: 'Órgão', c: 'mid', max: 80}, {n: 'municipio', l: 'Município', c: 'mid', max: 80}, {n: 'uf', l: 'UF', c: 'code', max: 2},
            {n: 'tipo_empreendimento', l: 'Tipo de empreendimento', c: 'mid', max: 40}, {n: 'bloqueia', l: 'Bloqueia', c: 'mid', t: 'select', o: [{id: '', nome: 'Nada'}].concat($.map(C.bloqueia, function (b) { return {id: b, nome: b}; })), vazio: false}, {n: 'ativo', l: 'Ativo', c: 'code', t: 'check', txt: 'Sim'}]; }
    };
    var LISTAS = {projetos: 'projetos', propostas: 'propostas', contratos: 'contratos', etapas: null, aditivos: null, compat: 'compat', art: 'art', licencas: 'licencas', exigencias: 'exigencias', modelos: 'modelos'};
    var TITULOS = {projetos: 'disciplina', propostas: 'proposta', contratos: 'contrato', etapas: 'etapa de pagamento', aditivos: 'aditivo', compat: 'conflito', art: 'ART/RRT', licencas: 'licença', exigencias: 'exigência', modelos: 'modelo de licença'};
    function itemDe(ent, id) {
        if (ent === 'etapas') { var r = null; $.each(S.d.contratos, function (i, c) { var x = sel1(c.etapas, id); if (x) r = x; }); return r; }
        if (ent === 'aditivos') { var a = null; $.each(S.d.contratos, function (i, c) { var x = sel1(c.aditivos, id); if (x) a = x; }); return a; }
        return sel1(S.d[LISTAS[ent]], id);
    }
    /* sugestoes automaticas do plano: dependencias usuais por disciplina e inicio = fim da(s) anterior(es) */
    var DEP_USUAL = [[/estrutur/, [/arquitet/]], [/fundac|geotec/, [/arquitet/]], [/hidro|sanit/, [/arquitet/, /estrutur/]], [/eletric/, [/arquitet/, /estrutur/]], [/preventiv|incend/, [/arquitet/, /estrutur/]], [/climat|ar.?cond/, [/arquitet/, /estrutur/]], [/paisag/, [/arquitet/]]];
    function norm(t) { return String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); }
    function depsSugeridas(p) {
        var lista = S.d.projetos, nome = norm(p.disciplina), ids = [];
        $.each(DEP_USUAL, function (i, r) {
            if (!r[0].test(nome)) return;
            $.each(r[1], function (j, rx) { $.each(lista, function (k, x) { if (x.id != p.id && rx.test(norm(x.disciplina))) ids.push(Number(x.id)); }); });
            return false;
        });
        if (!ids.length) { /* sem regra para o nome: todas as disciplinas listadas antes no plano */
            for (var i = 0; i < lista.length; i++) { if (lista[i].id == p.id) break; ids.push(Number(lista[i].id)); }
        }
        return ids;
    }
    function inicioSugerido(p, deps) {
        var fim = '';
        $.each(deps, function (i, id) { var x = sel1(S.d.projetos, id); if (x && x.fim_previsto && String(x.fim_previsto).substr(0, 10) > fim) fim = String(x.fim_previsto).substr(0, 10); });
        return fim;
    }
    function formItem(ent, item, padrao) {
        var base = item || padrao || {};
        if (ent === 'projetos' && !base.inicio_previsto) {
            var ref = item ? item : {id: 0, disciplina: base.disciplina || ''}, deps = item && item.dependencias && item.dependencias.length ? $.map(item.dependencias, Number) : (item ? depsSugeridas(item) : $.map(S.d.projetos.slice(-1), function (x) { return Number(x.id); }));
            var ini = inicioSugerido(ref, deps);
            if (ini) base = $.extend({}, base, {inicio_previsto: ini});
        }
        formModal((item ? 'Editar ' : 'Nova(o) ') + TITULOS[ent], FORMS[ent](), base, function (d) { if (item) d.id = item.id; return req('POST', eu(S.id, '/itens/' + ent), d); }, {busca: ent === 'propostas' || ent === 'contratos'});
    }
    $(document).on('click', '[data-add]', function () { var p = String($(this).data('add')).split(':'); formItem(p[0], null, p[1] ? {projeto_id: p[1]} : {}); });
    $(document).on('click', '[data-ed]', function () { var p = String($(this).data('ed')).split(':'), it = itemDe(p[0], p[1]); if (it) formItem(p[0], it); });
    $(document).on('click', '[data-del]', function () {
        var p = String($(this).data('del')).split(':');
        confirmar('Excluir ' + TITULOS[p[0]] + '?', 'A exclusão é definitiva e só é permitida sem vínculos. Fica registrada na auditoria.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', eu(S.id, '/itens/' + p[0] + '/' + p[1]))); });
    });
    function acoesItem(ent, id, area, extra) { return (extra || '') + (can(area) ? btn('data-ed="' + ent + ':' + id + '"', 'Editar') : '') + (can('excluir') ? btn('data-del="' + ent + ':' + id + '"', 'Excluir', 'sm danger') : ''); }
    function upload(titulo, url, campos, extra) {
        formModal(titulo, campos.concat([{n: 'arquivo', l: 'Arquivo', c: 'full', t: 'file'}]), extra || {}, function (d, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); $.each(d, function (k, v) { fd.append(k, v); }); return req('POST', url, null, fd);
        }, {sm: true, ok: 'Enviar'});
    }

    /* ------------------------------------------------------------------ aba: painel */
    function corBloq(ok) { return ok ? 'green' : 'red'; }
    function tPainel() {
        var d = S.d, k = d.kpis;
        var h = '<div class="tz-mini"><div><span>Disciplinas</span><b>' + k.disciplinas + '</b><small class="tz-sub">' + k.contratadas + ' contratadas</small></div><div><span>Entregas em atraso</span><b>' + k.atrasos + '</b><small class="tz-sub">' + k.atrasos_criticos + ' no caminho crítico</small></div>' +
            '<div><span>Conflitos abertos</span><b>' + k.conflitos + '</b><small class="tz-sub">' + k.conflitos_altos + ' de prioridade alta/crítica</small></div><div><span>Licenças em andamento</span><b>' + k.licencas_andamento + '</b><small class="tz-sub">' + k.protocolos + ' protocolada(s)</small></div></div>';
        h += '<div class="tz-two" style="margin-top:14px"><div>' + sec('Situação das disciplinas', can('planejar') ? btn('data-add="projetos"', 'Disciplina', 'primary sm', 'fa-plus') : '') + '<div class="prj-disc">' + lista(d.projetos, function (p) {
            var atraso = p.cron && p.cron.atraso_dias > 0, aprov = p.fase === 'APROVADO' || p.versao_vigente;
            return '<div class="prj-d" data-vp="' + p.id + '"><div class="top"><h4>' + esc(p.disciplina) + '</h4>' + (atraso ? badge('Atraso', 'red') : (p.versao_vigente ? badge('V' + p.versao_vigente, 'green') : (p.versao_atual ? badge('V' + p.versao_atual, 'blue') : badge(C.fases[p.fase] || p.fase)))) + '</div><p>' +
                esc(atraso ? p.cron.atraso_dias + ' dia(s) de atraso' : (p.minimo == 1 ? 'Obrigatória · ' : '') + (C.fases[p.fase] || p.fase)) + '</p><div class="tz-prog" style="margin:0"><span style="width:' + p.progresso + '%;' + (atraso ? 'background:#d84b61' : (aprov ? 'background:#1d9969' : '')) + '"></span></div></div>';
        }) + '</div></div><div>' + sec('Bloqueadores do pacote') + '<div class="tz-list">' + lista(d.bloqueadores, function (b) {
            return '<div class="tz-item"><div class="tz-mark ' + (b.ok ? '' : 'x') + '">' + (b.ok ? '✓' : '!') + '</div><div><b>' + esc(b.rotulo) + '</b><small>' + esc(b.detalhe) + '</small></div><div>' + badge(b.ok ? 'OK' : 'Bloqueador', corBloq(b.ok)) + '</div></div>';
        }) + '</div></div></div>';
        return h;
    }
    $(document).on('click', '[data-vp]', function () { S.vp = $(this).data('vp'); S.vv = null; S.tab = 'versoes'; render(); });

    /* ------------------------------------------------------------------ aba: plano */
    function tPlano() {
        var d = S.d;
        return sec('Plano de projetos', (can('planejar') && d.projetos.length > 1 ? '<span class="tz-sub" style="margin-right:10px"><i class="fas fa-grip-vertical"></i> Arraste pela alça para reordenar</span>' : '') + (can('planejar') ? btn('data-add="projetos"', 'Disciplina', 'primary sm', 'fa-plus') : '')) + tabela(['Disciplina', 'Escopo', 'Dependências', 'Responsável', 'Contrato', 'Progresso', 'Fase', ''], $.map(d.projetos, function (p) {
            var ct = $.grep(d.contratos, function (c) { return c.projeto_id == p.id && c.situacao !== 'Cancelado'; })[0];
            return '<tr class="prj-pl-row" data-pid="' + p.id + '"><td>' + (can('planejar') ? '<span class="prj-grip" title="Arraste para reordenar"><i class="fas fa-grip-vertical"></i></span>' : '') + '<b>' + esc(p.disciplina) + '</b> ' + (p.minimo == 1 ? badge('Obrigatória', 'orange') : '') + (p.entregaveis ? '<div class="tz-sub" title="' + esc(p.entregaveis) + '">Entregáveis: ' + esc(p.entregaveis.substr(0, 60)) + (p.entregaveis.length > 60 ? '…' : '') + '</div>' : '') + '</td><td>' + esc(p.escopo || '—') + '</td><td>' +
                (p.dependencias.length ? esc($.map(p.dependencias, projNome).join(', ')) : '—') + '</td><td>' + esc(p.responsavel || '—') + '</td><td>' + (ct ? esc(ct.numero) : '—') + '</td><td style="min-width:90px"><div class="tz-prog" style="margin:0"><span style="width:' + p.progresso + '%"></span></div></td><td>' + badge(C.fases[p.fase] || p.fase, p.fase === 'APROVADO' ? 'green' : 'blue') + '</td><td class="tz-ib">' +
                (can('planejar') ? btn('data-dep="' + p.id + '"', 'Dependências') : '') + acoesItem('projetos', p.id, 'planejar') + '</td></tr>';
        }), 'Nenhuma disciplina no plano.');
    }
    /* reordenar disciplinas arrastando a alca */
    var prjArrasto = null;
    $(document).on('mousedown touchstart', '.prj-grip', function () { $(this).closest('tr').attr('draggable', 'true'); });
    $(document).on('mouseup', '.prj-grip', function () { $(this).closest('tr').removeAttr('draggable'); });
    $(document).on('dragstart', '.prj-pl-row', function (e) {
        prjArrasto = $(this); $(this).addClass('prj-arrasto');
        if (e.originalEvent.dataTransfer) { e.originalEvent.dataTransfer.effectAllowed = 'move'; e.originalEvent.dataTransfer.setData('text/plain', String($(this).data('pid'))); }
    });
    $(document).on('dragover', '.prj-pl-row', function (e) {
        if (!prjArrasto) return;
        e.preventDefault();
        var $t = $(this), antes = (e.originalEvent.clientY - this.getBoundingClientRect().top) < this.offsetHeight / 2;
        $('.prj-pl-row').removeClass('prj-alvo-cima prj-alvo-baixo');
        if ($t[0] !== prjArrasto[0]) $t.addClass(antes ? 'prj-alvo-cima' : 'prj-alvo-baixo');
    });
    $(document).on('dragend', '.prj-pl-row', function () { prjArrasto = null; $('.prj-pl-row').removeClass('prj-arrasto prj-alvo-cima prj-alvo-baixo').removeAttr('draggable'); });
    $(document).on('drop', '.prj-pl-row', function (e) {
        if (!prjArrasto) return;
        e.preventDefault();
        var $t = $(this), $a = prjArrasto, antes = $t.hasClass('prj-alvo-cima');
        prjArrasto = null; $('.prj-pl-row').removeClass('prj-arrasto prj-alvo-cima prj-alvo-baixo').removeAttr('draggable');
        if ($t[0] === $a[0]) return;
        var ant = $.map($('.prj-pl-row'), function (r) { return String($(r).data('pid')); }).join(',');
        if (antes) $a.insertBefore($t); else $a.insertAfter($t);
        var ids = $.map($('.prj-pl-row'), function (r) { return Number($(r).data('pid')); });
        if (ids.join(',') === ant || S.ocupado) return;
        Swal.fire({title: 'Salvando ordem...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
        S.ocupado = true;
        req('POST', eu(S.id, '/projetos/reordenar'), {ids: ids}).then(function () {
            S.ocupado = false;
            return carregar(S.id).then(function () { Swal.close(); });
        }, function (xhr) { S.ocupado = false; carregar(S.id); erro(xhr); });
    });

    $(document).on('click', '[data-dep]', function () {
        var pid = $(this).data('dep'), p = sel1(S.d.projetos, pid), atuais = $.map(p.dependencias || [], Number), sugerido = !atuais.length;
        if (sugerido) atuais = depsSugeridas(p);
        var outros = $.grep(S.d.projetos, function (x) { return x.id != pid; });
        /* disciplinas que ja dependem (direta ou indiretamente) desta: marcá-las criaria dependencia circular */
        var bloq = {}, fila = [Number(pid)];
        while (fila.length) {
            var cur = fila.shift();
            $.each(S.d.projetos, function (i, x) {
                if (bloq[x.id] || $.inArray(cur, $.map(x.dependencias || [], Number)) < 0) return;
                bloq[x.id] = true; fila.push(Number(x.id));
            });
        }
        var itens = lista(outros, function (x) {
            var ck = atuais.indexOf(Number(x.id)) >= 0, off = !!bloq[x.id];
            return '<label class="prj-dep-it' + (off ? ' off' : '') + '" data-q="' + esc(String(x.disciplina).toLowerCase()) + '"><input type="checkbox" class="prj-dep" value="' + x.id + '"' + (ck ? ' checked' : '') + (off ? ' disabled' : '') + '>' +
                '<span class="prj-dep-n"><b>' + esc(x.disciplina) + '</b><small>' + (off ? 'Já depende de ' + esc(p.disciplina) + ' (criaria ciclo)' : esc(x.responsavel || 'Sem responsável')) + '</small></span>' +
                badge(C.fases[x.fase] || x.fase, x.fase === 'APROVADO' ? 'green' : 'blue') + '</label>';
        });
        var corpo = (sugerido && atuais.length ? '<div class="tz-alert ok" style="margin-bottom:10px"><i class="fas fa-magic"></i> Já marquei as disciplinas que costumam vir antes. Ajuste se precisar e salve.</div>' : '') + '<p class="prj-dep-help">Marque as disciplinas que precisam estar prontas <b>antes</b> de <b>' + esc(p.disciplina) + '</b>. Isso define o caminho crítico e quem precisa dar ciência quando uma versão mudar.</p>' +
            '<div class="prj-dep-bar">' + (outros.length > 6 ? '<input type="search" class="prj-dep-busca" placeholder="Buscar disciplina...">' : '<span></span>') +
            '<span class="prj-dep-cont"><b class="prj-dep-n-sel">0</b> de ' + outros.length + ' selecionada(s)</span><button type="button" class="tz-btn sm" data-dep-todas="1">Marcar todas</button><button type="button" class="tz-btn sm" data-dep-limpar="1">Limpar</button></div>' +
            '<div class="prj-dep-list" style="grid-template-rows:repeat(' + Math.max(1, Math.ceil(outros.length / 2)) + ', auto)">' + (itens || '<div class="tz-sub">Não há outras disciplinas no plano.</div>') + '</div>';
        var m = modal('Dependências • ' + p.disciplina, corpo, {botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Salvar', cls: 'primary', fn: function (m) {
            submeter(m, req('POST', eu(S.id, '/projetos/' + pid + '/dependencias'), {ids: m.$el.find('.prj-dep:checked').map(function () { return this.value; }).get()}));
        }}]});
        var cont = function () { m.$el.find('.prj-dep-n-sel').text(m.$el.find('.prj-dep:checked').length); };
        m.$el.on('change', '.prj-dep', cont);
        m.$el.on('click', '[data-dep-todas]', function () { m.$el.find('.prj-dep:not(:disabled):visible').prop('checked', true); cont(); });
        m.$el.on('click', '[data-dep-limpar]', function () { m.$el.find('.prj-dep:not(:disabled)').prop('checked', false); cont(); });
        m.$el.on('input', '.prj-dep-busca', function () { var q = $(this).val().toLowerCase(); m.$el.find('.prj-dep-it').each(function () { $(this).toggle(String($(this).data('q')).indexOf(q) >= 0); }); });
        cont();
    });

    /* ------------------------------------------------------------------ aba: contratacao */
    var COR_CT = {'Rascunho': '', 'Aprovado': 'blue', 'Em execução': 'blue', 'Concluído': 'green', 'Cancelado': 'red'};
    function tContratacao() {
        var d = S.d, k = d.kpis, sub = S.sub.contratacao, ed = can('contratar');
        var semContrato = $.grep(d.projetos, function (p) { return !$.grep(d.contratos, function (c) { return c.projeto_id == p.id && c.situacao !== 'Cancelado'; }).length; }).length;
        var h = '<div class="tz-mini"><div><span>Contratado</span><b>' + brl(k.contratado) + '</b></div><div><span>Pago</span><b>' + brl(k.pago) + '</b><small class="tz-sub">' + (k.contratado ? dec(k.pago / k.contratado * 100, 1) : '0,0') + '% do contratado</small></div><div><span>Contratos</span><b>' + d.contratos.length + '</b></div><div><span>A contratar</span><b>' + semContrato + '</b><small class="tz-sub">disciplinas sem contrato</small></div></div>';
        h += '<div class="tz-chips" style="margin-top:12px">' + $.map([['contratos', 'Contratos e aditivos'], ['comparativo', 'Propostas e comparativo'], ['etapas', 'Etapas e pagamentos']], function (s) { return '<button type="button" class="tz-chip' + (sub === s[0] ? ' active' : '') + '" data-sub="contratacao:' + s[0] + '">' + s[1] + '</button>'; }).join('') + '</div>';
        if (sub === 'contratos') {
            h += sec('Contratos', ed ? btn('data-add="contratos"', 'Contrato', 'primary sm', 'fa-plus') + btn('data-add="aditivos"', 'Aditivo', 'sm', 'fa-plus') : '') + tabela(['Contrato', 'Disciplina', 'Projetista', 'Valor', 'Total c/ aditivos', 'Prazo', 'Situação', ''], $.map(d.contratos, function (c) {
                var acoes = '';
                if (c.situacao === 'Rascunho') acoes = (P('aprovar') ? btn('data-cacao="aprovar:' + c.id + '"', 'Aprovar', 'sm primary') : '') + acoesItem('contratos', c.id, 'contratar');
                if (c.situacao === 'Aprovado') acoes = btn('data-cacao="assinar:' + c.id + '"', 'Registrar assinatura', 'sm primary');
                if (c.situacao === 'Em execução') acoes = btn('data-cacao="concluir:' + c.id + '"', 'Concluir', 'sm primary');
                if (ed && (c.situacao === 'Aprovado' || c.situacao === 'Em execução' || c.situacao === 'Rascunho')) acoes += btn('data-cacao="cancelar:' + c.id + '"', 'Cancelar', 'sm danger');
                return '<tr><td><b>' + esc(c.numero) + '</b></td><td>' + esc(projNome(c.projeto_id)) + '</td><td>' + esc(fornNome(c.fornecedor_cli)) + '</td><td class="tz-nw">' + brl(c.valor) + '</td><td class="tz-nw">' + brl(c.total) + '</td><td class="tz-nw">' + fmtData(c.prazo) + '</td><td>' + badge(c.situacao, COR_CT[c.situacao]) + '</td><td class="tz-ib">' + acoes + '</td></tr>';
            }), 'Nenhum contrato. Escolha uma proposta no comparativo ou cadastre o contrato.');
            var ad = []; $.each(d.contratos, function (i, c) { $.each(c.aditivos, function (j, a) { ad.push({c: c, a: a}); }); });
            h += '<div style="margin-top:16px">' + sec('Aditivos') + tabela(['Contrato', 'Descrição', 'Valor', 'Prazo', 'Situação', ''], $.map(ad, function (x) {
                return '<tr><td>' + esc(x.c.numero) + '</td><td>' + esc(x.a.descricao) + '</td><td class="tz-nw">' + brl(x.a.valor) + '</td><td>' + (x.a.prazo_dias ? x.a.prazo_dias + ' dias' : '—') + '</td><td>' + badge(x.a.situacao, x.a.situacao === 'Aprovado' ? 'green' : (x.a.situacao === 'Recusado' ? 'red' : 'orange')) + '</td><td class="tz-ib">' +
                    (x.a.situacao === 'Proposto' ? (P('aprovar') ? btn('data-adit="aprovar:' + x.a.id + '"', 'Aprovar', 'sm primary') + btn('data-adit="recusar:' + x.a.id + '"', 'Recusar', 'sm danger') : '') + acoesItem('aditivos', x.a.id, 'contratar') : '') + '</td></tr>';
            }), 'Nenhum aditivo.') + '</div>';
        } else if (sub === 'comparativo') {
            h += sec('Propostas e comparativo', ed ? btn('data-add="propostas"', 'Proposta', 'primary sm', 'fa-plus') : '') + '<div class="tz-sub" style="margin-bottom:8px">Recomendada = maior nota técnica; em empate, menor valor.</div>';
            var grupos = {}; $.each(d.propostas, function (i, p) { (grupos[p.projeto_id] = grupos[p.projeto_id] || []).push(p); });
            var ids = Object.keys(grupos);
            h += ids.length ? $.map(ids, function (pid) {
                var ps = grupos[pid].slice().sort(function (a, b) { return (b.nota_tecnica - a.nota_tecnica) || (a.valor - b.valor); }), melhor = ps[0].id;
                return '<div class="prj-pk"><b>' + esc(projNome(pid)) + '</b>' + tabela(['Proponente', 'Valor', 'Prazo', 'Revisões', 'Nota', 'Resultado', ''], $.map(ps, function (p) {
                    var res = p.situacao === 'Escolhida' ? badge('Escolhida', 'green') : (p.situacao === 'Descartada' ? badge('Descartada') : (p.id === melhor ? badge('Recomendada', 'green') : badge('Recebida', 'orange')));
                    return '<tr><td>' + esc(fornNome(p.fornecedor_cli)) + '</td><td class="tz-nw">' + brl(p.valor) + '</td><td>' + p.prazo_dias + ' dias</td><td>' + p.revisoes + '</td><td>' + dec(p.nota_tecnica, 1) + '</td><td>' + res + '</td><td class="tz-ib">' +
                        (ed && (p.situacao === 'Recebida' || p.situacao === 'Recomendada') ? btn('data-esc="' + p.id + '"', 'Escolher', 'sm primary') + acoesItem('propostas', p.id, 'contratar') : '') + '</td></tr>';
                })) + '</div>';
            }).join('') : '<div class="tz-sub">Nenhuma proposta. Registre as propostas recebidas de cada disciplina para compará-las.</div>';
        } else {
            var et = []; $.each(d.contratos, function (i, c) { $.each(c.etapas, function (j, x) { et.push({c: c, x: x}); }); });
            h += sec('Etapas e pagamentos', ed ? btn('data-add="etapas"', 'Etapa', 'primary sm', 'fa-plus') : '') + tabela(['Contrato', 'Etapa', '%', 'Valor', 'Condição', 'Vencimento', 'Entrega', 'Situação', ''], $.map(et, function (y) {
                var x = y.x, v = x.versao_id ? optVersoes().filter(function (o) { return o.id == x.versao_id; })[0] : null, sit = x.paga ? badge('Paga', 'green') : badge(x.situacao, x.situacao === 'Lançada' ? 'blue' : (x.situacao === 'Liberada' ? 'orange' : (x.situacao === 'Cancelada' ? 'red' : '')));
                return '<tr><td>' + esc(y.c.numero) + '</td><td>' + esc(x.descricao) + '</td><td>' + (Number(x.percentual) ? dec(x.percentual) + '%' : '—') + '</td><td class="tz-nw">' + brl(x.valor) + '</td><td>' + esc(x.condicao || '—') + '</td><td class="tz-nw">' + fmtData(x.vencimento) + '</td><td>' + esc(v ? v.nome : '—') + '</td><td>' + sit + '</td><td class="tz-ib">' +
                    (ed && x.situacao === 'Prevista' ? btn('data-eacao="liberar:' + x.id + '"', 'Liberar', 'sm primary') : '') + (ed && x.situacao === 'Liberada' ? btn('data-eacao="lancar:' + x.id + '"', 'Lançar no financeiro', 'sm primary') : '') + (ed && x.situacao !== 'Lançada' && x.situacao !== 'Cancelada' ? btn('data-eacao="cancelar:' + x.id + '"', 'Cancelar', 'sm danger') : '') + (x.situacao === 'Prevista' ? acoesItem('etapas', x.id, 'contratar') : '') + '</td></tr>';
            }), 'Nenhuma etapa. Cadastre as etapas de pagamento de cada contrato (devem somar 100%).');
        }
        return h;
    }
    $(document).on('click', '[data-esc]', function () {
        var id = $(this).data('esc'); confirmar('Escolher proposta', 'O contrato será criado em rascunho e as demais propostas da disciplina serão descartadas.', 'Escolher').then(function (s) { if (s) agir(req('POST', eu(S.id, '/propostas/' + id + '/escolher'))); });
    });
    $(document).on('click', '[data-cacao]', function () {
        var p = String($(this).data('cacao')).split(':'), acao = p[0], cid = p[1], url = eu(S.id, '/contratos/' + cid + '/acao');
        if (acao === 'aprovar') { var c = sel1(S.d.contratos, cid); confirmar('Aprovar contrato ' + c.numero, 'Valor de ' + brl(c.valor) + ' com ' + c.etapas.length + ' etapa(s). O contrato precisa de conta e etapas que somem 100% e estará sujeito à sua alçada.', 'Aprovar').then(function (s) { if (s) agir(req('POST', url, {acao: 'aprovar'})); }); }
        else if (acao === 'assinar') { formModal('Registrar assinatura', [{n: 'data_assinatura', l: 'Data da assinatura', c: 'mid', t: 'date', v: S.d.hoje}], {}, function (d) { return req('POST', url, {acao: 'assinar', data_assinatura: d.data_assinatura}); }, {sm: true}); }
        else if (acao === 'concluir') { confirmar('Concluir contrato', 'Todas as etapas devem estar lançadas ou canceladas.', 'Concluir').then(function (s) { if (s) agir(req('POST', url, {acao: 'concluir'})); }); }
        else { pedirTexto('Cancelar contrato', 'Justificativa do cancelamento', 10).then(function (j) { if (j) agir(req('POST', url, {acao: 'cancelar', justificativa: j})); }); }
    });
    $(document).on('click', '[data-adit]', function () {
        var p = String($(this).data('adit')).split(':'), url = eu(S.id, '/aditivos/' + p[1] + '/decidir');
        if (p[0] === 'aprovar') confirmar('Aprovar aditivo', 'O valor acrescido vira uma etapa de pagamento própria e o prazo do contrato é estendido.', 'Aprovar').then(function (s) { if (s) agir(req('POST', url, {decisao: 'aprovar'})); });
        else pedirTexto('Recusar aditivo', 'Motivo da recusa', 10).then(function (j) { if (j) agir(req('POST', url, {decisao: 'recusar', justificativa: j})); });
    });
    $(document).on('click', '[data-eacao]', function () {
        var p = String($(this).data('eacao')).split(':'), acao = p[0], eid = p[1], url = eu(S.id, '/etapas/' + eid + '/acao'), x = itemDe('etapas', eid);
        if (acao === 'lancar') formModal('Lançar no financeiro', [{n: 'vencimento', l: 'Vencimento do pagamento', c: 'mid', t: 'date', v: x.vencimento || ''}], {}, function (d) { return req('POST', url, {acao: 'lancar', vencimento: d.vencimento}); }, {sm: true, ok: 'Lançar', aviso: 'Cria a conta a pagar de <b>' + brl(x.valor) + '</b> no financeiro, com o fornecedor do contrato e o centro de custo do empreendimento.'});
        else agir(req('POST', url, {acao: acao}));
    });

    /* ------------------------------------------------------------------ aba: cronograma */
    function tCronograma() {
        var d = S.d, ed = can('planejar'), ps = $.grep(d.projetos, function (p) { return p.inicio_previsto && p.fim_previsto; });
        var h = '', atr = $.grep(d.projetos, function (p) { return p.cron && p.cron.atraso_dias > 0 && p.cron.critico; });
        if (atr.length) h += '<div class="tz-alert"><b>Atraso no caminho crítico:</b> ' + esc($.map(atr, function (p) { return p.disciplina + ' (' + p.cron.atraso_dias + ' dia(s))'; }).join('; ')) + '. Isso atrasa as disciplinas que dependem dela e o pacote.</div>';
        if (ps.length) {
            var ini = ps.reduce(function (m, p) { return p.inicio_previsto < m ? p.inicio_previsto : m; }, ps[0].inicio_previsto), fim = ps.reduce(function (m, p) { return p.fim_previsto > m ? p.fim_previsto : m; }, ps[0].fim_previsto);
            var a = new Date(ini.slice(0, 8) + '01T00:00:00'), z = new Date(fim + 'T00:00:00'), meses = [], c0 = new Date(a);
            while (c0 <= z && meses.length < 36) { meses.push(new Date(c0)); c0.setMonth(c0.getMonth() + 1); }
            var t0 = a.getTime(), t1 = new Date(meses[meses.length - 1].getFullYear(), meses[meses.length - 1].getMonth() + 1, 1).getTime(), tot = t1 - t0;
            var pos = function (s) { return (new Date(s + 'T00:00:00').getTime() - t0) / tot * 100; };
            var nomes = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'], hoje = pos(d.hoje);
            h += '<div class="prj-gantt" style="--m:' + meses.length + '"><div class="prj-g-h"><div>Disciplina</div><div class="meses">' + $.map(meses, function (m) { return '<span>' + nomes[m.getMonth()] + '/' + String(m.getFullYear()).slice(2) + '</span>'; }).join('') + '</div></div>' +
                lista(d.projetos, function (p) {
                    var b = '';
                    if (p.inicio_previsto && p.fim_previsto) { var l = pos(p.inicio_previsto), w = Math.max(0.6, pos(p.fim_previsto) - l + 100 / tot * 86400000); b = '<div class="prj-bar ' + (p.cron.atraso_dias > 0 ? 'atraso' : (p.cron.critico ? 'crit' : (p.fase === 'APROVADO' ? 'ok' : ''))) + '" style="left:' + l + '%;width:' + w + '%" title="' + fmtData(p.inicio_previsto) + ' a ' + fmtData(p.fim_previsto) + '"></div>'; }
                    return '<div class="prj-g-l"><div>' + esc(p.disciplina) + '</div><div class="trilha">' + b + (hoje >= 0 && hoje <= 100 ? '<span class="prj-hoje" style="left:' + hoje + '%"></span>' : '') + '</div></div>';
                }) + '</div><div class="tz-sub" style="margin:6px 0 14px">Azul = previsto · vermelho = caminho crítico · laranja = atraso · verde = aprovado · linha roxa = hoje.</div>';
        }
        h += sec('Disciplinas', '') + tabela(['Disciplina', 'Início', 'Fim', 'Duração', 'Dependências', 'Folga', 'Atraso', ''], $.map(d.projetos, function (p) {
            var c = p.cron || {};
            return '<tr><td><b>' + esc(p.disciplina) + '</b> ' + (c.critico ? badge('Crítico', 'red') : '') + (c.conflito_datas ? '<div class="tz-sub" style="color:#b7354a">' + esc(c.conflito_datas) + '</div>' : '') + '</td><td class="tz-nw">' + fmtData(p.inicio_previsto) + '</td><td class="tz-nw">' + fmtData(p.fim_previsto) + '</td><td>' + (c.duracao ? c.duracao + ' d' : '—') + '</td><td>' +
                (p.dependencias.length ? esc($.map(p.dependencias, projNome).join(', ')) : '—') + '</td><td>' + (!p.inicio_previsto || !p.fim_previsto || c.folga === null || c.folga === undefined ? '—' : c.folga + ' d') + '</td><td>' + (c.atraso_dias > 0 ? badge(c.atraso_dias + ' dia(s)', 'red') : '—') + '</td><td class="tz-ib">' + (ed ? btn('data-rep="' + p.id + '"', 'Reprogramar') + btn('data-dep="' + p.id + '"', 'Dependências') : '') + '</td></tr>';
        }), 'Nenhuma disciplina.');
        h += '<div style="margin-top:16px">' + sec('Reprogramações') + tabela(['Disciplina', 'De', 'Para', 'Motivo', 'Quem'], $.map(d.reprogramacoes, function (r) {
            return '<tr><td>' + esc(projNome(r.projeto_id)) + '</td><td class="tz-nw">' + fmtData(r.inicio_anterior) + ' → ' + fmtData(r.fim_anterior) + '</td><td class="tz-nw">' + fmtData(r.inicio_novo) + ' → ' + fmtData(r.fim_novo) + '</td><td>' + esc(r.motivo) + '</td><td>' + esc(r.usuario || '') + '<br><small class="tz-sub">' + fmtDH(r.created_at) + '</small></td></tr>';
        }), 'Nenhuma reprogramação.') + '</div>';
        return h;
    }
    $(document).on('click', '[data-rep]', function () {
        var pid = $(this).data('rep'), p = sel1(S.d.projetos, pid);
        formModal('Reprogramar • ' + p.disciplina, [{n: 'inicio_novo', l: 'Novo início', c: 'mid', t: 'date', v: p.inicio_previsto}, {n: 'fim_novo', l: 'Novo fim', c: 'mid', t: 'date', v: p.fim_previsto}, {n: 'motivo', l: 'Motivo da reprogramação', c: 'full', t: 'textarea', rows: 3}], {},
            function (d) { return req('POST', eu(S.id, '/projetos/' + pid + '/reprogramar'), d); }, {sm: true, aviso: 'Fica registrado quem reprogramou, quando e por quê.'});
    });

    /* ------------------------------------------------------------------ aba: documentos e versoes */
    var COR_V = {'Em análise': 'blue', 'Aprovada': 'green', 'Superada': '', 'Rejeitada': 'red'};
    function tVersoes() {
        var d = S.d, ed = can('versionar');
        if (!d.projetos.length) return '<div class="tz-sub">Nenhuma disciplina no plano.</div>';
        var vp = (S.vp && sel1(d.projetos, S.vp)) || $.grep(d.projetos, function (p) { return p.versoes.length; })[0] || d.projetos[0];
        S.vp = vp.id;
        var v = (S.vv && sel1(vp.versoes, S.vv)) || vp.versoes[0] || null;
        var h = '<div class="tz-chips">' + $.map(d.projetos, function (p) { return '<button type="button" class="tz-chip' + (p.id == vp.id ? ' active' : '') + '" data-vp2="' + p.id + '">' + esc(p.disciplina) + (p.versoes.length ? ' · V' + p.versoes[0].versao : '') + '</button>'; }).join('') + '</div>';
        h += '<div class="tz-two"><div>' + sec(vp.disciplina, ed ? btn('data-nv="' + vp.id + '"', 'Enviar nova versão', 'primary sm', 'fa-upload') : '') + (vp.versoes.length ? lista(vp.versoes, function (x) {
            var pend = $.grep(x.ciencias, function (c) { return c.situacao === 'Pendente'; }).length;
            return '<div class="prj-v' + (v && x.id == v.id ? ' on' : '') + '" data-vv="' + x.id + '"><div class="ver">V' + x.versao + '</div><div><b>' + esc(x.descricao || 'Sem descrição') + '</b><small>' + fmtDH(x.created_at) + ' · ' + esc(x.usuario || '') + ' · ' + x.arquivos.length + ' arquivo(s)' + (pend ? ' · ' + pend + ' ciência(s) pendente(s)' : '') + '</small></div><div>' + badge(x.status, COR_V[x.status]) + '</div></div>';
        }) : '<div class="tz-sub">Nenhuma versão enviada. Cada envio cria uma versão nova e imutável.</div>') + '</div>';
        h += '<div>' + sec('Detalhes' + (v ? ' da V' + v.versao : ''), '');
        if (v) {
            h += '<div class="tz-mini" style="grid-template-columns:1fr 1fr"><div><span>Arquivos</span><b>' + v.arquivos.length + '</b></div><div><span>Revisão</span><b>' + esc(v.revisao || '—') + '</b></div></div>';
            var flags = $.grep([['afeta_projeto', 'outras disciplinas'], ['afeta_areas', 'quadro de áreas'], ['afeta_memorial', 'memorial'], ['afeta_viabilidade', 'viabilidade']], function (f) { return v[f[0]] == 1; });
            if (flags.length) h += '<div class="tz-alert" style="margin-top:10px">Esta versão altera: ' + esc($.map(flags, function (f) { return f[1]; }).join(', ')) + '.</div>';
            if (v.aprovada_por) h += '<p class="tz-sub">' + (v.status === 'Rejeitada' ? 'Rejeitada' : 'Decidida') + ' por <b>' + esc(v.aprovada_por) + '</b> em ' + fmtDH(v.aprovada_em) + '</p>';
            h += '<div class="tz-list">' + (v.arquivos.length ? lista(v.arquivos, function (a) {
                var mem = (a.tipo === 'MEMORIAL' || a.tipo === 'ESPECIFICACAO');
                return '<div class="tz-item"><div class="tz-mark">⎘</div><div><b><a href="' + eu(S.id, '/arquivo/versao/' + a.id) + '" target="_blank" rel="noopener">' + esc(a.nome_arquivo) + '</a></b><small>' + esc(C.tiposArquivo[a.tipo] || a.tipo) + ' · ' + dec(a.tamanho / 1024, 0) + ' KB<br><span class="prj-hash" title="SHA-256">' + esc(String(a.hash_sha256).substr(0, 20)) + '…</span></small></div><div class="tz-ib">' +
                    (mem ? (a.memorial_compat ? badge(a.memorial_compat, a.memorial_compat === 'Compatível' ? 'green' : 'red') : badge('Sem parecer', 'orange')) + (ed ? btn('data-mem="' + a.id + '"', 'Parecer') : '') : '') + '</div></div>';
            }) : '<div class="tz-sub">Sem arquivos (versão enviada pela Estruturação).</div>') + '</div>';
            if (v.ciencias.length) h += '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Ciência das áreas afetadas</h3><div class="tz-list">' + lista(v.ciencias, function (c) {
                var nome = c.area === 'PROJETO' ? projNome(c.projeto_id) : (c.area === 'VIABILIDADE' ? 'Viabilidade econômica' : 'Memorial');
                return '<div class="tz-item"><div class="tz-mark ' + (c.situacao === 'Ciente' ? '' : 'p') + '">' + (c.situacao === 'Ciente' ? '✓' : '!') + '</div><div><b>' + esc(nome) + '</b><small>' + (c.situacao === 'Ciente' ? esc(c.ciente_por) + ' · ' + fmtDH(c.ciente_em) : 'Aguardando ciência') + '</small></div><div class="tz-ib">' + (c.situacao === 'Pendente' && ed ? btn('data-ci="' + c.id + '"', 'Registrar ciência', 'sm primary') : '') + '</div></div>';
            }) + '</div>';
            if (v.status === 'Em análise' && ed) h += '<div class="tz-ib" style="justify-content:flex-start;margin-top:12px">' + btn('data-vd="aprovar:' + v.id + '"', 'Aprovar versão', 'primary', 'fa-check') + btn('data-vd="rejeitar:' + v.id + '"', 'Rejeitar', 'danger') + '</div>';
        } else h += '<div class="tz-sub">Selecione uma versão.</div>';
        return h + '</div></div>';
    }
    $(document).on('click', '[data-vp2]', function () { S.vp = $(this).data('vp2'); S.vv = null; $('#prjAba').html(aba()); });
    $(document).on('click', '[data-vv]', function () { S.vv = $(this).data('vv'); $('#prjAba').html(aba()); });
    $(document).on('click', '[data-ci]', function () { var id = $(this).data('ci'); pedirTexto('Registrar ciência', 'Observação (ex.: ajustes já considerados)', 3).then(function (t) { if (t) agir(req('POST', eu(S.id, '/ciencias/' + id + '/ciente'), {observacao: t})); }); });
    $(document).on('click', '[data-vd]', function () {
        var p = String($(this).data('vd')).split(':'), url = eu(S.id, '/versoes/' + p[1] + '/decidir');
        if (p[0] === 'aprovar') confirmar('Aprovar versão', 'A versão aprovada supera a vigente anterior (que continua no histórico). Projeto obrigatório exige ART/RRT válida.', 'Aprovar').then(function (s) { if (s) agir(req('POST', url, {decisao: 'aprovar'})); });
        else pedirTexto('Rejeitar versão', 'Motivo da rejeição', 10).then(function (j) { if (j) agir(req('POST', url, {decisao: 'rejeitar', justificativa: j})); });
    });
    $(document).on('click', '[data-mem]', function () {
        var id = $(this).data('mem');
        formModal('Parecer do memorial', [{n: 'compat', l: 'O memorial é compatível com o projeto?', c: 'full', t: 'select', o: ['Compatível', 'Incompatível'], vazio: false}, {n: 'justificativa', l: 'Observação', c: 'full', max: 255}], {}, function (d) { return req('POST', eu(S.id, '/arquivos/' + id + '/memorial'), d); }, {sm: true});
    });
    $(document).on('click', '[data-nv]', function () {
        var pid = $(this).data('nv'), p = sel1(S.d.projetos, pid);
        var linha = function () { return '<div class="prj-arq" style="display:flex;gap:8px;margin-bottom:6px"><input type="file" class="tz-in" style="height:auto;padding:7px"><select class="tz-sel sem-chosen" style="max-width:150px">' + $.map(C.tiposArquivo, function (n, k) { return '<option value="' + k + '">' + esc(n) + '</option>'; }).join('') + '</select></div>'; };
        var corpo = '<div class="tz-alert">A nova versão <b>não substitui</b> nenhum arquivo anterior. Descreva o que mudou: isso é obrigatório e fica no histórico.</div><div class="tz-fg">' +
            campo({n: 'descricao', l: 'Descrição das alterações', c: 'full', t: 'textarea', rows: 3}, {}) + campo({n: 'revisao', l: 'Revisão', c: 'code', max: 20, ph: 'R1'}, {}) + campo({n: 'entrega_data', l: 'Data de entrega', c: 'mid', t: 'date'}, {}) +
            campo({n: 'afeta_projeto', l: 'Impacto', c: 'full', t: 'check', txt: 'Altera o projeto (pede ciência das disciplinas dependentes)'}, {afeta_projeto: 1}) + campo({n: 'afeta_areas', l: '', c: 'full', t: 'check', txt: 'Altera o quadro de áreas (pede ciência da viabilidade)'}, {}) +
            campo({n: 'afeta_memorial', l: '', c: 'full', t: 'check', txt: 'Altera o memorial'}, {}) + campo({n: 'afeta_viabilidade', l: '', c: 'full', t: 'check', txt: 'Altera custos ou premissas da viabilidade'}, {}) +
            '<div class="tz-f full"><label>Arquivos da versão</label><div id="prjArqs">' + linha() + '</div><button type="button" class="tz-btn sm" id="prjArqMais"><i class="fas fa-plus"></i> Outro arquivo</button></div></div>';
        var m = modal('Nova versão • ' + p.disciplina, corpo, {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: 'Registrar versão', cls: 'primary', fn: function (mm) {
            var d = coletar(mm.$el), fd = new FormData(), n = 0;
            $.each(d, function (k, v) { fd.append(k, v); });
            mm.$el.find('.prj-arq').each(function () { var f = $(this).find('input[type=file]')[0].files[0]; if (f) { fd.append('arquivos[' + n + ']', f); fd.append('tipos[' + n + ']', $(this).find('select').val()); n++; } });
            if (!n) { erro(['Anexe ao menos um arquivo da versão.']); return; }
            submeter(mm, req('POST', eu(S.id, '/projetos/' + pid + '/versoes'), null, fd));
        }}]});
        m.$el.on('click', '#prjArqMais', function () { m.$el.find('#prjArqs').append(linha()); });
    });

    /* ------------------------------------------------------------------ aba: compatibilizacao (kanban) */
    var COR_PRI = {'Crítica': 'red', 'Alta': 'orange', 'Média': 'blue', 'Baixa': ''};
    function tCompat() {
        var d = S.d, ed = can('compatibilizar');
        var h = sec('Conflitos entre disciplinas', ed ? btn('data-add="compat"', 'Registrar conflito', 'primary sm', 'fa-plus') : '') + (ed ? '<p class="tz-sub" style="margin:0 0 10px">Arraste os cartões entre as colunas.</p>' : '');
        h += '<div class="tz-kbw"><div class="tz-kb n5">' + $.map(C.etapasCompat, function (et) {
            var col = $.grep(d.compat, function (c) { return c.etapa === et; });
            return '<div class="tz-kcol" data-kind="cp" data-sit="' + et + '"><div class="tz-kh">' + badge(et, et === 'Encerrado' ? 'green' : (et === 'Identificado' ? 'orange' : 'blue')) + '<span class="tz-sub">' + col.length + '</span></div><div class="tz-kbody">' + (col.length ? lista(col, function (c) {
                var venc = c.prazo && c.prazo < d.hoje && c.etapa !== 'Encerrado';
                return '<div class="tz-kcard" data-kind="cp" data-id="' + c.id + '"' + (ed ? ' draggable="true"' : '') + '><b>' + esc(c.numero || '#' + c.id) + ' • ' + esc(c.descricao) + '</b><div class="tz-sub">' + esc([c.local, c.estrutura_id ? (sel1(d.estrutura, c.estrutura_id) || {}).nome : null].filter(Boolean).join(' · ') || '—') + '</div>' +
                    '<div class="prj-meta"><span>' + badge(c.prioridade, COR_PRI[c.prioridade]) + '</span><span>' + esc(projNome(c.projeto_origem_id)) + ' → ' + esc(projNome(c.projeto_id)) + '</span></div>' + (c.prazo ? '<div class="prj-meta"><span' + (venc ? ' style="color:#b7354a;font-weight:700"' : '') + '>Prazo ' + fmtData(c.prazo) + '</span><span>' + esc(c.responsavel || '') + '</span></div>' : '') + (c.evidencias.length ? '<div class="tz-sub">' + c.evidencias.length + ' evidência(s)</div>' : '') +
                    '<div class="tz-ib">' + (ed ? btn('data-ed="compat:' + c.id + '"', 'Editar') + btn('data-evid="' + c.id + '"', 'Evidência') : '') + (can('excluir') ? btn('data-del="compat:' + c.id + '"', '✕', 'sm danger') : '') + '</div></div>';
            }) : '<div class="tz-sub" style="text-align:center;padding:10px">Nenhum</div>') + '</div></div>';
        }).join('') + '</div></div>';
        return h;
    }
    $(document).on('click', '[data-evid]', function () {
        var cid = $(this).data('evid'), c = sel1(S.d.compat, cid), lis = $.map(c.evidencias, function (e) { return '<a href="' + eu(S.id, '/arquivo/evidencia/' + e.id) + '" target="_blank" rel="noopener">' + esc(e.nome_arquivo) + '</a> <span class="tz-sub">' + esc(e.descricao || '') + '</span>'; }).join('<br>');
        upload('Evidência • ' + (c.numero || '#' + c.id), eu(S.id, '/compat/' + cid + '/evidencia'), [{n: 'descricao', l: 'Descrição', c: 'full', max: 255}]);
        if (lis) $('.tz-modal-bg:last .tz-mb').prepend('<div class="tz-alert">Evidências anexadas:<br>' + lis + '</div>');
    });
    var kbArrasto = null;
    $(document).on('dragstart', '.tz-kcard[draggable]', function (e) { kbArrasto = {kind: $(this).data('kind'), id: $(this).data('id')}; $(this).addClass('arrasto'); if (e.originalEvent.dataTransfer) { e.originalEvent.dataTransfer.effectAllowed = 'move'; e.originalEvent.dataTransfer.setData('text/plain', String(kbArrasto.id)); } });
    $(document).on('dragend', '.tz-kcard', function () { kbArrasto = null; $(this).removeClass('arrasto'); $('.tz-kcol').removeClass('sobre'); });
    $(document).on('dragover', '.tz-kcol', function (e) { if (!kbArrasto || kbArrasto.kind !== $(this).data('kind')) return; e.preventDefault(); $(this).addClass('sobre'); });
    $(document).on('dragleave', '.tz-kcol', function (e) { if (!$.contains(this, e.relatedTarget)) $(this).removeClass('sobre'); });
    $(document).on('drop', '.tz-kcol', function (e) {
        e.preventDefault();
        var a = kbArrasto, et = $(this).data('sit'); kbArrasto = null; $('.tz-kcol').removeClass('sobre');
        if (!a || a.kind !== 'cp') return;
        var c = sel1(S.d.compat, a.id); if (!c || c.etapa === et) return;
        moverCompat(c, et);
    });
    /** Move o conflito; quando a etapa exige um dado que falta, abre o formulario com apenas o que falta (sem aviso de sucesso no arrastar). */
    function moverCompat(c, et) {
        var url = eu(S.id, '/compat/' + c.id + '/mover'), campos = [];
        if (et === 'Em correção' && !c.responsavel) campos.push({n: 'responsavel', l: 'Responsável pela correção', c: 'full', max: 120});
        if (et === 'Validação' && (!c.solucao || c.solucao.length < 10)) campos.push({n: 'solucao', l: 'Solução (mínimo de 10 caracteres)', c: 'full', t: 'textarea', rows: 3});
        if (et === 'Encerrado' && !c.versao_corretiva_id && (!c.motivo_encerramento || c.motivo_encerramento.length < 10)) campos.push({n: 'versao_corretiva_id', l: 'Versão corretiva', c: 'full', t: 'select', o: optVersoes()}, {n: 'motivo_encerramento', l: 'Ou o motivo do encerramento sem solução', c: 'full', t: 'textarea', rows: 2});
        if (!campos.length) { agir(req('POST', url, {etapa: et}), true); return; }
        formModal('Mover para "' + et + '"', campos, c, function (d) { return req('POST', url, $.extend({etapa: et}, d)); }, {sm: true, ok: 'Mover', depois: function () { return carregar(S.id); }});
    }

    /* ------------------------------------------------------------------ aba: ART e RRT */
    function tArt() {
        var d = S.d, ed = can('licenciar');
        return '<div class="tz-alert">Disciplina obrigatória não recebe aprovação final sem ART/RRT válida (número e emissão informados, dentro da validade).</div>' + sec('ART e RRT', ed ? btn('data-add="art"', 'ART/RRT', 'primary sm', 'fa-plus') : '') + tabela(['Disciplina', 'Responsável técnico', 'Conselho', 'Número', 'Emissão', 'Pagamento', 'Validade', 'Arquivo', 'Situação', ''], $.map(d.art, function (a) {
            var cor = a.situacao_efetiva === 'Válida' ? 'green' : (a.situacao_efetiva === 'Pendente' ? 'orange' : 'red');
            return '<tr><td><b>' + esc(projNome(a.projeto_id)) + '</b></td><td>' + esc(a.responsavel_tecnico) + '</td><td>' + esc((a.tipo || '') + ' ' + (a.conselho || '')) + '</td><td>' + esc(a.numero || '—') + '</td><td class="tz-nw">' + fmtData(a.emissao) + '</td><td>' + esc(a.pagamento) + '</td><td class="tz-nw">' + fmtData(a.validade) + '</td><td class="tz-ib">' +
                (a.caminho ? '<a class="tz-btn sm" target="_blank" rel="noopener" href="' + eu(S.id, '/arquivo/art/' + a.id) + '">Abrir</a>' : '') + (ed ? btn('data-artf="' + a.id + '"', a.caminho ? 'Trocar' : 'Anexar') : '') + '</td><td>' + badge(a.situacao_efetiva, cor) + '</td><td class="tz-ib">' + acoesItem('art', a.id, 'licenciar') + '</td></tr>';
        }), 'Nenhuma ART/RRT registrada.');
    }
    $(document).on('click', '[data-artf]', function () { var id = $(this).data('artf'); upload('Arquivo da ART/RRT', eu(S.id, '/art/' + id + '/arquivo'), []); });

    /* ------------------------------------------------------------------ aba: licencas */
    var COR_LIC = {'Aprovada': 'green', 'Reprovada': 'red', 'Não iniciada': '', 'Pendente': 'orange', 'Em análise': 'orange', 'Protocolada': 'blue', 'Preparação': 'blue'};
    function tLicencas() {
        var d = S.d, sub = S.sub.licencas, ed = can('licenciar');
        var h = '<div class="tz-chips">' + $.map([['protocolos', 'Protocolos'], ['exigencias', 'Exigências'], ['calendario', 'Prazos e validades'], ['catalogo', 'Catálogo de licenças']], function (s) { return '<button type="button" class="tz-chip' + (sub === s[0] ? ' active' : '') + '" data-sub="licencas:' + s[0] + '">' + s[1] + '</button>'; }).join('') + '</div>';
        if (sub === 'protocolos') {
            h += sec('Licenças e protocolos', ed ? btn('id="prjAplicar"', 'Aplicar catálogo', '', 'fa-clone') + btn('data-add="licencas"', 'Licença', 'primary sm', 'fa-plus') : '') + tabela(['Licença', 'Órgão', 'Protocolo', 'Previsão / validade', 'Bloqueia', 'Documentos', 'Situação', ''], $.map(d.licencas, function (l) {
                return '<tr><td><b>' + esc(l.nome) + '</b>' + (l.municipio ? '<div class="tz-sub">' + esc(l.municipio) + '</div>' : '') + (l.pendencias ? '<div class="tz-sub">' + esc(l.pendencias) + '</div>' : '') + '</td><td>' + esc(l.orgao || '—') + '</td><td>' + esc(l.protocolo || '—') + (l.data_protocolo ? '<div class="tz-sub">' + fmtData(l.data_protocolo) + '</div>' : '') + '</td><td class="tz-nw">' + fmtData(l.previsao) + ' / ' + fmtData(l.validade) + '</td><td>' + (l.bloqueia ? badge(l.bloqueia, 'red') : '—') + '</td><td>' +
                    (l.documentos.length ? $.map(l.documentos, function (x) { return '<a href="' + eu(S.id, '/arquivo/licenca/' + x.id) + '" target="_blank" rel="noopener">' + esc(x.nome_arquivo) + '</a>'; }).join('<br>') : '—') + '</td><td>' + badge(l.situacao, COR_LIC[l.situacao]) + '</td><td class="tz-ib">' + (ed ? btn('data-ldoc="' + l.id + '"', 'Anexar') : '') + acoesItem('licencas', l.id, 'licenciar') + '</td></tr>';
            }), 'Nenhuma licença. Use "Aplicar catálogo" para criar as do município.');
        } else if (sub === 'exigencias') {
            h += sec('Exigências dos órgãos', ed ? btn('data-add="exigencias"', 'Exigência', 'primary sm', 'fa-plus') : '') + tabela(['Exigência', 'Licença', 'Disciplina', 'Responsável', 'Prazo', 'Resposta', 'Situação', ''], $.map(d.exigencias, function (x) {
                var l = sel1(d.licencas, x.licenca_id), venc = x.prazo && x.prazo < d.hoje && x.situacao !== 'Atendida', v = x.versao_resposta_id ? optVersoes().filter(function (o) { return o.id == x.versao_resposta_id; })[0] : null;
                return '<tr><td><b>' + esc(x.numero || '#' + x.id) + '</b> ' + esc(x.descricao) + (x.impeditiva == 1 ? ' ' + badge('Impeditiva', 'red') : '') + '</td><td>' + esc(l ? l.nome : '—') + '</td><td>' + esc(x.projeto_id ? projNome(x.projeto_id) : '—') + '</td><td>' + esc(x.responsavel || '—') + '</td><td class="tz-nw"' + (venc ? ' style="color:#b7354a;font-weight:700"' : '') + '>' + fmtData(x.prazo) + '</td><td>' + (x.resposta ? '<span title="' + esc(x.resposta) + '">' + esc(x.resposta.substr(0, 40)) + (x.resposta.length > 40 ? '…' : '') + '</span>' + (v ? '<div class="tz-sub">' + esc(v.nome) + '</div>' : '') + (x.reenvio_data ? '<div class="tz-sub">Reenviada em ' + fmtData(x.reenvio_data) + '</div>' : '') : '—') + '</td><td>' + badge(x.situacao, x.situacao === 'Atendida' ? 'green' : (x.situacao === 'Aberta' ? 'orange' : 'blue')) + '</td><td class="tz-ib">' +
                    (ed ? (x.situacao !== 'Atendida' ? btn('data-xacao="responder:' + x.id + '"', 'Responder', 'sm primary') : '') + (x.situacao === 'Respondida' ? btn('data-xacao="reenviar:' + x.id + '"', 'Reenviar') : '') + ((x.situacao === 'Respondida' || x.situacao === 'Reenviada') ? btn('data-xacao="atender:' + x.id + '"', 'Atendida') : '') + (x.situacao === 'Atendida' ? btn('data-xacao="reabrir:' + x.id + '"', 'Reabrir') : '') : '') + acoesItem('exigencias', x.id, 'licenciar') + '</td></tr>';
            }), 'Nenhuma exigência registrada.');
        } else if (sub === 'calendario') {
            var ev = [];
            $.each(d.exigencias, function (i, x) { if (x.situacao !== 'Atendida' && x.prazo) ev.push({d: x.prazo, t: 'Exigência ' + (x.numero || '') + ': ' + x.descricao, o: 'Órgão'}); });
            $.each(d.licencas, function (i, l) { if (l.situacao !== 'Aprovada' && l.previsao) ev.push({d: l.previsao, t: 'Previsão: ' + l.nome, o: l.orgao || ''}); if (l.validade) ev.push({d: l.validade, t: 'Validade: ' + l.nome, o: l.orgao || ''}); });
            $.each(d.art, function (i, a) { if (a.validade) ev.push({d: a.validade, t: 'Validade da ' + a.tipo + ' ' + (a.numero || '') + ' — ' + projNome(a.projeto_id), o: a.conselho || ''}); });
            $.each(d.compat, function (i, c) { if (c.etapa !== 'Encerrado' && c.prazo) ev.push({d: c.prazo, t: 'Conflito ' + (c.numero || '') + ': ' + c.descricao, o: c.responsavel || ''}); });
            ev.sort(function (a, b) { return a.d < b.d ? -1 : 1; });
            h += sec('Prazos e validades') + '<div class="tz-list">' + (ev.length ? lista(ev, function (e) {
                var dias = Math.round((new Date(e.d + 'T00:00:00') - new Date(d.hoje + 'T00:00:00')) / 86400000);
                return '<div class="tz-item"><div class="tz-mark ' + (dias < 0 ? 'x' : (dias <= 14 ? 'p' : '')) + '">' + e.d.substr(8, 2) + '</div><div><b>' + esc(e.t) + '</b><small>' + fmtData(e.d) + (e.o ? ' · ' + esc(e.o) : '') + '</small></div><div>' + badge(dias < 0 ? Math.abs(dias) + ' dia(s) vencido' : (dias === 0 ? 'Hoje' : dias + ' dia(s)'), dias < 0 ? 'red' : (dias <= 14 ? 'orange' : 'blue')) + '</div></div>';
            }) : '<div class="tz-sub">Sem prazos em aberto.</div>') + '</div>';
        } else {
            h += sec('Catálogo de licenças (vale para qualquer empreendimento)', ed ? btn('data-add="modelos"', 'Modelo', 'primary sm', 'fa-plus') : '') + '<div class="tz-sub" style="margin-bottom:8px">Cada modelo pode valer para um município e tipo de empreendimento; em branco vale para todos. "Aplicar catálogo" cria as licenças que faltam.</div>' + tabela(['Ordem', 'Licença', 'Órgão', 'Município / UF', 'Tipo de empreendimento', 'Bloqueia', 'Ativo', ''], $.map(d.modelos, function (m) {
                return '<tr><td>' + m.ordem + '</td><td><b>' + esc(m.nome) + '</b></td><td>' + esc(m.orgao || '—') + '</td><td>' + esc([m.municipio, m.uf].filter(Boolean).join('/') || 'Todos') + '</td><td>' + esc(m.tipo_empreendimento || 'Todos') + '</td><td>' + (m.bloqueia ? badge(m.bloqueia, 'orange') : '—') + '</td><td>' + (m.ativo == 1 ? badge('Sim', 'green') : badge('Não')) + '</td><td class="tz-ib">' + acoesItem('modelos', m.id, 'licenciar') + '</td></tr>';
            }), 'Catálogo vazio.');
        }
        return h;
    }
    $(document).on('click', '#prjAplicar', function () {
        formModal('Aplicar catálogo de licenças', [{n: 'municipio', l: 'Município do empreendimento', c: 'full', max: 80, ph: 'Ex.: Rio do Sul'}], {}, function (d) { return req('POST', eu(S.id, '/licencas/aplicar-modelos'), d); }, {sm: true, ok: 'Aplicar', aviso: 'Cria as licenças do catálogo que valem para este município e tipo de empreendimento e que ainda não existem. As existentes não são alteradas.'});
    });
    $(document).on('click', '[data-ldoc]', function () { var id = $(this).data('ldoc'); upload('Documento da licença', eu(S.id, '/licencas/' + id + '/documentos'), [{n: 'tipo', l: 'Tipo do documento', c: 'full', max: 60, ph: 'Ex.: Protocolo, parecer, alvará'}]); });
    $(document).on('click', '[data-xacao]', function () {
        var p = String($(this).data('xacao')).split(':'), acao = p[0], xid = p[1], x = itemDe('exigencias', xid), url = eu(S.id, '/exigencias/' + xid + '/responder');
        if (acao === 'responder') formModal('Responder exigência ' + (x.numero || ''), [{n: 'resposta', l: 'Resposta ao órgão', c: 'full', t: 'textarea', rows: 4, v: x.resposta}, {n: 'versao_resposta_id', l: 'Nova versão que responde', c: 'full', t: 'select', o: optVersoes(), v: x.versao_resposta_id}], {}, function (d) { return req('POST', url, $.extend({acao: 'responder'}, d)); });
        else if (acao === 'reenviar') formModal('Reenviar ao órgão', [{n: 'reenvio_data', l: 'Data do reenvio', c: 'mid', t: 'date', v: S.d.hoje}], {}, function (d) { return req('POST', url, {acao: 'reenviar', reenvio_data: d.reenvio_data}); }, {sm: true});
        else agir(req('POST', url, {acao: acao}));
    });

    /* ------------------------------------------------------------------ aba: pacote */
    function tPacote() {
        var d = S.d, pend = $.grep(d.bloqueadores, function (b) { return !b.ok; }), ok1 = d.bloqueadores.length - pend.length, perc = Math.round(ok1 / d.bloqueadores.length * 100);
        var ultimo = d.pacotes[0], podeLiberar = can('liberar') && ultimo && (ultimo.situacao === 'RASCUNHO' || ultimo.situacao === 'BLOQUEADO');
        var h = '<div class="tz-two"><div>' + sec('Checklist de liberação', badge(perc + '% pronto', pend.length ? 'orange' : 'green')) + '<div class="tz-prog" style="margin-bottom:12px"><span style="width:' + perc + '%"></span></div><div class="tz-list">' + lista(d.bloqueadores, function (b) {
            return '<div class="tz-item"><div class="tz-mark ' + (b.ok ? '' : 'x') + '">' + (b.ok ? '✓' : '!') + '</div><div><b>' + esc(b.rotulo) + '</b><small>' + esc(b.detalhe) + '</small></div><div>' + badge(b.ok ? 'OK' : 'Bloqueador', corBloq(b.ok)) + '</div></div>';
        }) + '</div><div class="tz-alert" style="margin-top:12px">Pendências em aberto avisam, mas não impedem: o pacote pode ser liberado com ressalvas, que ficam registradas. Um pacote liberado pode ser reaberto.</div></div>';
        h += '<div>' + sec('Pacotes de orçamento executivo', (can('pacote') ? btn('id="prjGerarPacote"', 'Gerar pacote V' + ((ultimo ? ultimo.versao : 0) + 1), 'primary sm', 'fa-box') : '') + (podeLiberar ? btn('data-plib="' + ultimo.id + '"', 'Liberar V' + ultimo.versao, 'sm success', 'fa-unlock') : '') + (can('liberar') && ultimo && ultimo.situacao === 'LIBERADO' ? btn('data-preab="' + ultimo.id + '"', 'Reabrir V' + ultimo.versao, 'sm', 'fa-lock-open') : '')) + (d.pacotes.length ? lista(d.pacotes, function (p) {
            var cor = p.situacao === 'LIBERADO' ? 'green' : (p.situacao === 'BLOQUEADO' ? 'red' : (p.situacao === 'SUPERADO' ? '' : 'blue')), bl = []; try { bl = JSON.parse(p.bloqueios || '[]'); } catch (x) {}
            return '<div class="prj-pk"><div style="display:flex;justify-content:space-between;align-items:center"><b>Pacote V' + p.versao + '</b>' + badge(p.situacao, cor) + '</div><div class="tz-sub">Data-base ' + fmtData(p.data_base) + ' · gerado por ' + esc(p.gerado_por || '') + ' em ' + fmtDH(p.created_at) + (p.liberado_em ? '<br>Liberado por ' + esc(p.liberado_por) + ' em ' + fmtDH(p.liberado_em) : '') + '</div>' +
                (bl.length ? '<div class="tz-sub" style="color:' + (p.situacao === 'LIBERADO' ? '#a05a00' : '#b7354a') + '">' + (p.situacao === 'LIBERADO' ? 'Liberado com ressalvas: ' : 'Pendências na geração: ') + esc($.map(bl, function (b) { return b.rotulo; }).join('; ')) + '</div>' : '') + '<div class="tz-ib" style="justify-content:flex-start;margin-top:8px">' + btn('data-pitens="' + p.id + '"', p.itens.length + ' item(ns) congelado(s)') + '</div></div>';
        }) : '<div class="tz-sub">Nenhum pacote gerado. O pacote congela as versões aprovadas, memoriais, quadro de áreas, ART/RRT e premissas na data-base.</div>') + '</div></div>';
        return h;
    }
    $(document).on('click', '#prjGerarPacote', function () {
        formModal('Gerar pacote de orçamento executivo', [{n: 'data_base', l: 'Data-base', c: 'mid', t: 'date', v: S.d.hoje}, {n: 'premissas', l: 'Premissas e pendências aceitas', c: 'full', t: 'textarea', rows: 4, ph: 'Registre premissas, exclusões e pendências formalmente aceitas...'}], {}, function (d) { return req('POST', eu(S.id, '/pacotes'), d); },
            {ok: 'Gerar pacote', aviso: 'Congela agora: a versão aprovada de cada projeto, os memoriais vigentes, o quadro de áreas, as ART/RRT e as premissas. Com bloqueadores abertos o pacote nasce como rascunho bloqueado.'});
    });
    $(document).on('click', '[data-plib]', function () {
        var id = $(this).data('plib'), pend = $.grep(S.d.bloqueadores, function (b) { return !b.ok; });
        var txt = pend.length ? 'Há ' + pend.length + ' pendência(s) em aberto: ' + $.map(pend, function (b) { return b.rotulo; }).join('; ') + '. O pacote será liberado ao Orçamento Executivo mesmo assim, com essas ressalvas registradas.' : 'Libera o pacote ao próximo módulo (Orçamento Executivo).';
        confirmar(pend.length ? 'Liberar com ressalvas?' : 'Liberar pacote', txt, pend.length ? 'Liberar mesmo assim' : 'Liberar').then(function (s) { if (s) agir(req('POST', eu(S.id, '/pacotes/' + id + '/liberar'))); });
    });
    $(document).on('click', '[data-preab]', function () {
        var id = $(this).data('preab');
        pedirTexto('Reabrir pacote', 'Justificativa da reabertura (fica na auditoria). O Orçamento Executivo fica sem pacote liberado até nova liberação.', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/pacotes/' + id + '/reabrir'), {justificativa: j})); });
    });
    $(document).on('click', '[data-pitens]', function () {
        var p = sel1(S.d.pacotes, $(this).data('pitens'));
        modal('Pacote V' + p.versao + ' — itens congelados', tabela(['Tipo', 'Descrição', 'SHA-256'], $.map(p.itens, function (i) { return '<tr><td>' + esc(i.tipo) + '</td><td>' + esc(i.descricao) + '</td><td><span class="prj-hash">' + esc(i.hash_sha256 ? String(i.hash_sha256).substr(0, 16) + '…' : '—') + '</span></td></tr>'; }), 'Sem itens.'), {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
    });

    /* ------------------------------------------------------------------ aba: historico */
    function tHistorico() {
        var d = S.d;
        return '<div class="tz-time">' + (d.historico.length ? $.map(d.historico, function (x, i) {
            var det = ''; try { var n = x.dados_novos ? JSON.parse(x.dados_novos) : null; if (n && typeof n === 'object') det = Object.keys(n).slice(0, 6).map(function (k) { var v = n[k]; return k + ': ' + (typeof v === 'object' ? JSON.stringify(v) : v); }).join(' · '); } catch (e) {}
            return '<div class="tz-ti"><div class="tz-tl"><span class="tz-dot"></span>' + (i < d.historico.length - 1 ? '<span class="tz-stem"></span>' : '') + '</div><div class="tz-tc"><b>' + esc(x.acao) + '</b><p>' + esc(x.usuario || '') + ' · ' + fmtDH(x.created_at) + (x.ip ? ' · ' + esc(x.ip) : '') + '</p>' + (x.justificativa ? '<p><b>Justificativa:</b> ' + esc(x.justificativa) + '</p>' : '') + (det ? '<p>' + esc(det.substring(0, 300)) + '</p>' : '') + '</div></div>';
        }).join('') : '<div class="tz-sub">Sem registros.</div>') + '</div>';
    }

    /* ------------------------------------------------------------------ permissoes (administracao) */
    var PERM_GRUPOS = [
        {t: 'Consulta', i: 'fa-folder-open', a: ['visualizar']},
        {t: 'Planejamento e contratação', i: 'fa-calendar-alt', a: ['planejar', 'contratar']},
        {t: 'Execução técnica', i: 'fa-drafting-compass', a: ['versionar', 'compatibilizar', 'licenciar']},
        {t: 'Decisão e liberação', i: 'fa-gavel', a: ['aprovar', 'pacote', 'liberar', 'excluir']}
    ];
    var PERM_PERFIS = {
        'Consulta': ['visualizar'], 'Coordenação': ['visualizar', 'planejar', 'versionar', 'compatibilizar', 'licenciar', 'pacote'],
        'Compras': ['visualizar', 'contratar'], 'Diretoria': ['visualizar', 'aprovar', 'liberar'],
        'Gestor': ['visualizar', 'planejar', 'contratar', 'versionar', 'compatibilizar', 'licenciar', 'pacote', 'liberar']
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
        if (!u) return '<div class="tz-pvazio"><i class="fas fa-user-lock"></i><p>Selecione um usuário ao lado para definir o que ele pode fazer em Projetos e Licenças.</p></div>';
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
            $('#prjPermCorpo').html('<div class="tz-pm"><div class="tz-pml"><input class="tz-in" id="tzPermBusca" placeholder="Buscar usuário"><div id="tzPermLista"></div></div><div class="tz-pme" id="tzPermEd">' + permEditor(atual, lim, $.map(r.acessos || [], Number)) + '</div></div>');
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
