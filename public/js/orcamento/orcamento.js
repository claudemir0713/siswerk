/* Orcamento Executivo e Planejamento: painel por empreendimento + area de trabalho (abas), tudo via jQuery/AJAX.
 * Mensagens em SweetAlert; reaproveita o visual e os padroes de Estruturacao e Projetos. */
(function ($) {
    'use strict';
    var C = window.ORC;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var S = {id: null, oid: null, d: null, tab: 'painel', sub: {precos: 'servicos'}, ocupado: false};
    S.dicas = (function () { try { return localStorage.getItem('orcDicas2') === '1'; } catch (e) { return false; } })();

    /* ------------------------------------------------------------------ utilidades */
    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function brl(n) { return 'R$ ' + (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function dec(n, c) { return (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: c === undefined ? 2 : c, maximumFractionDigits: c === undefined ? 2 : c}); }
    function pct(n) { return n === null || n === undefined || n === '' ? '—' : dec(n) + '%'; }
    function fmtData(d) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? m[3] + '/' + m[2] + '/' + m[1] : '—'; }
    function fmtDH(d) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/); return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] : (d || ''); }
    function eu(id, path) { return C.base + '/' + id + (path || ''); }
    function P(a) { return !!(S.d && S.d.permissoes && S.d.permissoes[a]); }
    function aberto() { return S.d && S.d.orcamento && S.d.orcamento.situacao === 'RASCUNHO' && S.d.empreendimento.status !== 'CANCELADO'; }
    function can(a) { return P(a) && aberto(); }
    function badge(t, cor) { return '<span class="tz-badge ' + (cor || '') + '">' + esc(t) + '</span>'; }
    function sec(t, acoes) { return '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>' + esc(t) + '</h3><div class="tz-ib">' + (acoes || '') + '</div></div>'; }
    function btn(attr, txt, cls, ic) { return '<button type="button" class="tz-btn ' + (cls || 'sm') + '" ' + attr + '>' + (ic ? '<i class="fas ' + ic + '"></i> ' : '') + txt + '</button>'; }
    function tabela(cab, linhas, vazio) { return '<div class="tz-tw"><table class="tz-tbl"><thead><tr>' + cab.map(function (c) { return '<th>' + c + '</th>'; }).join('') + '</tr></thead><tbody>' + (linhas.length ? linhas.join('') : '<tr><td colspan="' + cab.length + '" class="tz-sub">' + esc(vazio || 'Nenhum registro.') + '</td></tr>') + '</tbody></table></div>'; }
    function sel1(arr, id) { return $.grep(arr || [], function (x) { return x.id == id; })[0]; }
    function projNome(id) { var p = sel1(S.d.projetos, id); return p ? p.disciplina : '—'; }
    var DICAS = {};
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
        } else if (f.t === 'textarea') { h += '<textarea class="tz-ta" rows="' + (f.rows || 3) + '" name="' + f.n + '" placeholder="' + esc(f.ph || '') + '">' + esc(val) + '</textarea>'; }
        else if (f.t === 'check') { h += '<label style="font-weight:600;text-transform:none;font-size:12px"><input type="checkbox" name="' + f.n + '" value="1"' + (val && val !== '0' ? ' checked' : '') + '> ' + esc(f.txt || '') + '</label>'; }
        else if (f.t === 'file') { h += '<input type="file" class="tz-in" name="' + f.n + '" style="height:auto;padding:8px">'; }
        else {
            if (f.t === 'money' && val !== '' && !isNaN(Number(val))) val = dec(val);
            if (f.t === 'dec' && val !== '' && !isNaN(Number(val))) val = String(Number(val)).replace('.', ',');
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
    function ou(path) { return eu(S.id, '/orcamentos/' + S.oid + (path || '')); }
    function carregar(id, oid) {
        return req('GET', eu(id, '/dados'), {orc: oid || S.oid || ''}).then(function (r) { S.id = id; S.d = r; S.oid = r.orcamento ? Number(r.orcamento.id) : null; render(); }, function (xhr) { erro(xhr); });
    }
    function abrir(id) { $('#orcPainel,#orcPerm').addClass('tz-hide'); $('#orcDetalhe').removeClass('tz-hide').html('<div class="tz-sub" style="padding:30px">Carregando...</div>'); S.tab = 'painel'; S.oid = null; carregar(id); }
    function voltar() { window.location.href = C.base; }
    var ABAS = [['painel', 'Painel'], ['eap', 'EAP'], ['quant', 'Quantitativos'], ['precos', 'Preços e SINAPI'], ['fisico', 'Cronograma físico'], ['financeiro', 'Cronograma financeiro'], ['compras', 'Compras e contratações'], ['versoes', 'Versões e comparação'], ['aprovacao', 'Aprovação'], ['historico', 'Histórico']];
    var PASSO_ABA = ['painel', 'eap', 'quant', 'precos', 'fisico', 'financeiro', 'compras', 'aprovacao'];
    var SIT = {RASCUNHO: '', EM_APROVACAO: 'orange', APROVADO: 'green', REPROVADO: 'red', SUPERADO: ''};
    function sitNome(s) { return C.situacoes[s] || s; }
    function render() {
        var d = S.d, e = d.empreendimento, o = d.orcamento;
        var h = '<div class="tz-head"><div><h1>' + esc(e.codigo) + ' • ' + esc(e.nome) + '</h1><p>' + esc(e.endereco || '') + '</p></div><div class="tz-actions">' +
            (o ? '<select id="orcVersao" class="tz-sel sem-chosen" style="min-width:210px">' + $.map(d.versoes, function (v) { return '<option value="' + v.id + '"' + (v.id == o.id ? ' selected' : '') + '>V' + v.versao + ' — ' + esc(sitNome(v.situacao)) + ' — ' + brl(v.total) + '</option>'; }).join('') + '</select>' : '') +
            (o && P('visualizar') ? '<a class="tz-btn" href="' + ou('/exportar/excel') + '" title="Excel: Resumo, EAP, Quantitativos, Composições, Insumos, EAP × Local e Validações"><i class="fas fa-file-excel"></i> Excel</a> <a class="tz-btn" href="' + ou('/exportar/pdf') + '" title="PDF com capa, parâmetros, EAP, quantitativos, custos, pendências e memória de cálculo"><i class="fas fa-file-pdf"></i> PDF</a> ' : '') + btn('id="orcVoltar"', 'Painel', '', 'fa-arrow-left') + '</div></div>';
        if (!o) { $('#orcDetalhe').html(h + '<div class="tz-card"><div class="tz-body">' + semOrcamento() + '</div></div>'); $('#orcDetalhe select').each(function () { selectPesquisavel(this); }); return; }
        if (d.alertas.length) {
            h += '<div class="tz-card" style="border-color:#ed9b19"><div class="tz-body"><b><i class="fas fa-exclamation-triangle"></i> Alerta do Pacote Executivo</b>' + $.map(d.alertas, function (a) { return '<p style="margin:6px 0 0">' + esc(a) + '</p>'; }).join('') +
                (o.situacao !== 'RASCUNHO' && o.situacao !== 'EM_APROVACAO' && P('revisar') ? '<div style="margin-top:8px">' + btn('data-revisar="' + o.id + '"', 'Criar nova revisão', 'primary sm', 'fa-code-branch') + '</div>' : '') + '</div></div>';
        }
        h += '<div class="tz-card tz-flow">' + $.map(d.fluxo.passos, function (p, i) { return '<div class="tz-step ' + (p.feito ? 'done' : '') + (PASSO_ABA[i] === S.tab ? ' current' : '') + '" data-aba="' + PASSO_ABA[i] + '" style="cursor:pointer">' + (i + 1) + '. ' + esc(p.nome) + '</div>' + (i < d.fluxo.passos.length - 1 ? '<span class="tz-arrow">→</span>' : ''); }).join('') + '</div>';
        h += '<div class="tz-card"><div class="tz-tabs">' + $.map(ABAS, function (a) { return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</div><div class="tz-body" id="orcAba"></div></div>';
        $('#orcDetalhe').html(h); $('#orcVersao').each(function () { selectPesquisavel(this); }); $('#orcAba').html(aba());
    }
    function ajuda() {
        var t = HELP[S.tab]; if (!t) return '';
        return S.dicas ? '<div class="tz-dica"><i class="fas fa-info-circle"></i><div>' + esc(t) + ' <a href="#" data-dicas="0">ocultar dicas</a></div></div>' : '<div style="text-align:right;margin-bottom:6px"><a href="#" class="tz-dica-link" data-dicas="1"><i class="fas fa-question-circle"></i> mostrar dicas</a></div>';
    }
    function aba() {
        var f = (UI.abas && UI.abas[S.tab]) || {painel: tPainel, eap: tEap, quant: tQuant, precos: tPrecos, fisico: tFisico, financeiro: tFinanceiro, compras: tCompras, versoes: tVersoes, aprovacao: tAprovacao, historico: tHistorico}[S.tab];
        return f ? ajuda() + f() : '';
    }
    function refaz() { $('#orcAba').html(aba()); }
    $(document).on('click', '[data-dicas]', function (e) { e.preventDefault(); S.dicas = String($(this).data('dicas')) === '1'; try { localStorage.setItem('orcDicas2', S.dicas ? '1' : '0'); } catch (x) {} refaz(); });
    $(document).on('click', '#orcPainel tr.clk', function () { abrir($(this).data('id')); });
    $(document).on('click', '#orcVoltar', voltar);
    $(document).on('change', '#orcVersao', function () { S.tab = 'painel'; carregar(S.id, $(this).val()); });
    $(document).on('click', '.tz-tab', function () { S.tab = $(this).data('tab'); render(); });
    $(document).on('click', '.tz-step[data-aba]', function () { S.tab = $(this).data('aba'); render(); });
    $(document).on('click', '[data-sub]', function () { var p = String($(this).data('sub')).split(':'); S.sub[p[0]] = p[1]; refaz(); });

    var HELP = {
        _modelo: 'Modelos reutilizáveis de EAP (só estrutura: etapas, subetapas e serviços com unidade — sem quantidade, composição ou preço). A aplicação é complementar: reaproveita o que já existe, mostra a prévia e pode ser desfeita.',
        _sinapi: 'O SINAPI não cria a EAP nem fornece quantidade: ele sugere famílias e composições compatíveis (nome, família e unidade). A escolha e a confirmação técnica são suas. Competência, UF, regime e revisão ficam presos ao orçamento.',
        _local: 'Matriz EAP × Local: vincula o serviço a obra, bloco, pavimentos, tipologias, unidades, garagem, áreas comuns ou infraestrutura sem duplicá-lo na EAP. EAP = o que; estrutura física = onde; quantitativo = quanto; composição = como o custo é calculado.',
        _validacao: 'Pendências da EAP e dos quantitativos. Bloqueadoras impedem submeter e congelar a linha de base; informativas orientam a revisão.',
        painel: 'Visão geral do orçamento-base: valor, custo por m², andamento do fluxo, bloqueadores e comparação com a viabilidade. O orçamento nasce de um Pacote Executivo liberado (somente leitura aqui).',
        eap: 'EAP recursiva (até 8 níveis): qualquer agrupador recebe filhos. O nível é a posição na árvore; a natureza (agrupador, pacote, serviço, atividade, item orçamentário) é o papel do item. O código é gerado pelo item-pai. A totalização define o que soma, sem dupla contagem.',
        quant: 'Quantidade final = quantidade-base × (1 + perda%). Cada quantitativo exige origem, unidade e memória de cálculo; congelado só muda em nova revisão. Os de projeto apontam a versão do projeto, que deve ser a do pacote aprovado. A referência de área construída é confrontada com a estrutura do projeto.',
        precos: 'Preço de cada serviço por composição própria (versionada), SINAPI-SC, última compra ou valor manual (com justificativa). O SINAPI importado é imutável: para personalizar, copie a composição.',
        fisico: 'Programe etapas, blocos, pavimentos ou serviços. Todo serviço com valor precisa estar coberto por uma programação. O valor é distribuído linearmente entre as datas.',
        financeiro: 'Gerado a partir do cronograma físico, do prazo de pagamento e da retenção definidos nos parâmetros. Precisa fechar com o total do orçamento.',
        compras: 'Calculado pelo cronograma: bruto da composição menos o recebido no centro de custo, pedidos a receber e o estoque/reserva informado. Mão de obra e serviços viram contratações.',
        versoes: 'Versões imutáveis: ao submeter, o conteúdo é bloqueado. Alterações geram nova revisão com justificativa; compare duas versões para ver o que mudou.',
        aprovacao: 'Submissão, decisão por alçada e congelamento da linha de base aprovada. Quem submeteu não aprova (segregação), salvo administrador.',
        historico: 'Auditoria: quem fez o quê, quando e com qual justificativa.'
    };

    function semOrcamento() {
        var d = S.d;
        if (!d.pacote_liberado) return '<div class="tz-alert">Este empreendimento ainda não tem Pacote de Orçamento Executivo liberado. Libere o pacote no módulo <b>Projetos, Compatibilização e Licenças</b> para iniciar o orçamento.</div>';
        return '<div class="tz-alert">Pacote Executivo <b>V' + d.pacote_liberado.versao + '</b> liberado (data-base ' + fmtData(d.pacote_liberado.data_base) + '). O orçamento será vinculado a esta versão congelada.</div>' + (P('revisar') ? btn('id="orcCriar"', 'Criar orçamento V1', 'primary', 'fa-plus') : '<div class="tz-sub">Você não tem permissão para criar orçamentos.</div>');
    }

    /* ------------------------------------------------------------------ parametros e criacao */
    function camposParametros(criar) {
        var comps = []; $.each(S.d.competencias, function (i, c) { if (comps.indexOf(c.competencia) < 0) comps.push(c.competencia); });
        return [{n: 'competencia', l: 'Competência SINAPI', c: 'mid', t: comps.length ? 'select' : 'text', o: comps, ph: 'AAAA-MM'}, {n: 'uf', l: 'UF', c: 'code', t: 'select', o: C.ufs, vazio: false}, {n: 'regime', l: 'Regime', c: 'mid', t: 'select', o: tiposO(C.regimes), vazio: false},
            {n: 'bdi', l: 'BDI (%)', c: 'code', t: 'money'}, {n: 'encargos_pct', l: 'Encargos (%)', c: 'code', t: 'money'}, {n: 'cond_pgto_dias', l: 'Prazo pgto (dias)', c: 'code', t: 'num'}, {n: 'retencao_pct', l: 'Retenção (%)', c: 'code', t: 'money'},
            {n: 'exige_vinculo', l: 'Vínculo SINAPI', c: 'mid', t: 'check', txt: 'Exigir vínculo com produto/unidade'}].concat(criar ? [{n: 'justificativa', l: 'Observação', c: 'full', max: 255}] : [{n: 'justificativa_viabilidade', l: 'Justificativa da diferença contra a viabilidade', c: 'full', t: 'textarea', rows: 3}]);
    }
    function tiposO(o) { return $.map(o, function (n, k) { return {id: k, nome: n}; }); }
    $(document).on('click', '#orcCriar', function () {
        formModal('Criar orçamento V1', camposParametros(true), {uf: 'SC', regime: 'NAO_DESONERADO', bdi: S.d.empreendimento.bdi, encargos_pct: 0, cond_pgto_dias: 30, retencao_pct: 0, exige_vinculo: 1}, function (d) { return req('POST', eu(S.id, '/orcamentos'), d); },
            {ok: 'Criar', depois: function (r) { return carregar(S.id, r.orc); }});
    });
    $(document).on('click', '#orcParam', function () {
        var o = S.d.orcamento;
        formModal('Parâmetros do orçamento V' + o.versao, camposParametros(false), o, function (d) { return req('POST', ou('/parametros'), d); }, {aviso: 'Alterar BDI, encargos ou competência recalcula todos os preços e exige refazer o cronograma, o financeiro e o plano de compras.'});
    });
    $(document).on('click', '[data-revisar]', function () {
        var id = $(this).data('revisar');
        formModal('Nova revisão do orçamento', [{n: 'justificativa', l: 'Justificativa da revisão', c: 'full', t: 'textarea', rows: 3}], {}, function (d) { return req('POST', eu(S.id, '/orcamentos/' + id + '/revisao'), d); },
            {ok: 'Criar revisão', aviso: 'Copia EAP, quantitativos, preços e cronograma da versão escolhida (que permanece intacta) e religa o orçamento ao Pacote Executivo liberado mais recente.', depois: function (r) { S.tab = 'painel'; return carregar(S.id, r.orc); }});
    });

    /* ------------------------------------------------------------------ painel */
    function corB(ok) { return ok ? 'green' : 'red'; }
    function tPainel() {
        var d = S.d, k = d.kpis, o = d.orcamento, c = d.comparativo;
        var h = '<div class="tz-mini orc-kpis"><div><span>Valor total</span><b>' + brl(k.total) + '</b></div><div><span>Custo por m²</span><b>' + (k.custo_m2 === null ? '—' : brl(k.custo_m2)) + '</b><small class="tz-sub">' + dec(k.area_ref) + ' m² do pacote</small></div><div><span>Concluído</span><b>' + k.pct + '%</b></div>' +
            '<div><span>Itens sem preço</span><b>' + k.sem_preco + '</b></div><div><span>Divergências</span><b>' + k.divergencias + '</b></div><div><span>Bloqueadores</span><b>' + k.bloqueadores + '</b></div></div>';
        h += '<div class="tz-two" style="margin-top:14px"><div>' + sec('Bloqueadores', '') + '<div class="tz-list">' + lista(d.bloqueadores, function (b) {
            return '<div class="tz-item"><div class="tz-mark ' + (b.ok ? '' : 'x') + '">' + (b.ok ? '✓' : '!') + '</div><div><b>' + esc(b.rotulo) + '</b><small>' + esc(b.detalhe) + '</small></div><div>' + badge(b.ok ? 'OK' : 'Bloqueador', corB(b.ok)) + '</div></div>';
        }) + '</div></div><div>' + sec('Parâmetros', can('revisar') ? btn('id="orcParam"', 'Editar', 'sm', 'fa-pen') : '') +
            '<table class="tz-tbl"><tbody><tr><td>SINAPI</td><td>' + esc(o.competencia || '—') + ' / ' + esc(o.uf) + ' / ' + esc(C.regimes[o.regime] || o.regime) + '</td></tr><tr><td>BDI · encargos</td><td>' + pct(o.bdi) + ' · ' + pct(o.encargos_pct) + '</td></tr><tr><td>Pagamento</td><td>' + o.cond_pgto_dias + ' dias · retenção ' + pct(o.retencao_pct) + '</td></tr>' +
            '<tr><td>Pacote Executivo</td><td>' + (d.pacote ? 'V' + d.pacote.versao + ' (' + esc(d.pacote.situacao) + ') · ' + fmtData(d.pacote.data_base) + ' <a href="#" data-pk="1">' + d.pacote.itens.length + ' itens congelados</a>' : '—') + '</td></tr><tr><td>Vínculo SINAPI</td><td>' + (o.exige_vinculo == 1 ? 'Exigido' : 'Não exigido') + '</td></tr></tbody></table></div></div>';
        h += '<div style="margin-top:14px">' + sec('Viabilidade x orçamento x comprometido') + tabela(['Referência', 'Valor', 'Diferença do orçamento atual'], [
            ['Viabilidade' + (c.viabilidade_versao ? ' V' + c.viabilidade_versao : '') + ' (custo de construção)', c.viabilidade], ['Orçamento anterior' + (c.anterior_versao ? ' V' + c.anterior_versao : ''), c.anterior], ['Orçamento atual V' + o.versao, c.atual],
            ['Comprometido (contratos de projeto + pedidos)', c.comprometido], ['Projeção final (comprometido + a comprometer)', c.projecao]].map(function (r) {
            var dif = (r[1] === null || r[1] === undefined) ? '—' : (c.atual - r[1] === 0 ? '—' : brl(c.atual - r[1]) + (r[1] ? ' (' + dec((c.atual - r[1]) / r[1] * 100, 1) + '%)' : ''));
            return '<tr><td>' + r[0] + '</td><td class="tz-nw">' + (r[1] === null || r[1] === undefined ? 'Sem referência' : brl(r[1])) + '</td><td class="tz-nw">' + dif + '</td></tr>';
        })) + '<div class="tz-sub" style="margin-top:6px">Comprometido: ' + brl(c.comprometido_projetos) + ' em contratos de projeto e ' + brl(c.comprometido_pedidos) + ' em pedidos do centro de custo.</div></div>';
        h += tIntegridade();
        return h + (UI.abas.validacao ? '<div style="margin-top:14px">' + sec('Pendências da EAP e dos quantitativos') + UI.abas.validacao() + '</div>' : '');
    }
    function tIntegridade() {
        var x = S.d.integridade_externa; if (!x) { return ''; }
        var h = '<div style="margin-top:14px">' + sec('Proteções de integridade (somente leitura — nada é corrigido automaticamente)');
        h += '<div class="tz-sub">Centro de custo: ' + (x.centro_custo.ok ? badge('Confirmado ' + esc(x.centro_custo.definitivo), 'green') : badge('Bloqueado', 'red')) + ' · Estrutura física: ' + (x.estrutura.ok ? badge('Consistente', 'green') : badge(x.estrutura.problemas.length + ' inconsistência(s)', 'red')) + ' · Custo do terreno: ' + (x.terreno.ok ? badge('Conferido', 'green') : badge('Divergente', 'red')) + '</div>';
        if (!x.centro_custo.ok) { h += tabela(['Origem do centro de custo', 'Código', 'Registro'], $.map(x.centro_custo.origens, function (o) { return '<tr><td>' + esc(o.fonte) + '</td><td>' + esc(o.ca_cod === null ? '—' : o.ca_cod) + '</td><td>' + esc(o.ref) + '</td></tr>'; })) + '<div class="tz-sub">' + esc(x.centro_custo.problemas.join(' ')) + '</div>'; }
        if (!x.estrutura.ok) { h += '<ul class="tz-sub">' + $.map(x.estrutura.problemas, function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul>'; }
        if (!x.terreno.ok) {
            h += tabela(['Origem do valor', 'Valor', 'Registro'], $.map(x.terreno.origens, function (o) { return '<tr><td>' + esc(o.rotulo) + '</td><td class="tz-nw">' + (o.valor === null ? '—' : brl(o.valor)) + '</td><td>' + esc(o.fonte) + '</td></tr>'; }));
            h += '<ul class="tz-sub">' + $.map(x.terreno.divergencias, function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul>';
            h += '<div class="tz-sub"><b>' + esc(x.consolidacao_economica.motivo) + '</b></div>';
        }
        return h + '</div>';
    }
    $(document).on('click', '[data-pk]', function (e) {
        e.preventDefault(); var p = S.d.pacote;
        modal('Pacote Executivo V' + p.versao + ' — itens congelados (somente leitura)', tabela(['Tipo', 'Descrição', 'SHA-256'], $.map(p.itens, function (i) { return '<tr><td>' + esc(i.tipo) + '</td><td>' + esc(i.descricao) + '</td><td><span class="prj-hash">' + esc(i.hash_sha256 ? String(i.hash_sha256).substr(0, 16) + '…' : '—') + '</span></td></tr>'; })), {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
    });

    /* ------------------------------------------------------------------ EAP */
    function nivel(n) { var l = 0, x = n, g = 0; while (x && x.pai_id && g++ < 20) { x = sel1(S.d.eap, x.pai_id); l++; } return l; }
    function tEap() {
        var d = S.d, ed = can('estruturar');
        return sec('Estrutura analítica do projeto', ed ? btn('id="orcEapGerar"', 'Gerar da estrutura física', '', 'fa-sitemap') : '') + tabela(['Código', 'Item', 'Tipo', 'Vínculo', 'Und', 'Qtd', 'Total', ''], $.map(d.eap, function (n) {
            var ve = n.estrutura_id ? (sel1(d.estrutura, n.estrutura_id) || {}).nome : (n.unidade_id ? 'Unid. ' + ((sel1(d.unidades, n.unidade_id) || {}).numero || '') : '');
            var filhos = (C.eapFilhos[n.tipo] || []).length;
            return '<tr><td class="tz-nw"><b>' + esc(n.codigo) + '</b></td><td style="padding-left:' + (10 + nivel(n) * 18) + 'px">' + (n.tipo === 'SERVICO' ? '' : '<b>') + esc(n.nome) + (n.tipo === 'SERVICO' ? '' : '</b>') + '</td><td>' + badge(C.eapTipos[n.tipo] || n.tipo) + '</td><td>' + esc(ve || (C.eapExige.indexOf(n.tipo) >= 0 ? '' : '—')) + (!ve && C.eapExige.indexOf(n.tipo) >= 0 ? badge('Sem vínculo', 'red') : '') + '</td><td>' + esc(n.und || '') + '</td><td class="tz-nw">' + (n.item ? dec(n.item.quantidade, 2) : '') + '</td><td class="tz-nw">' + (n.total ? brl(n.total) : '—') + '</td><td class="tz-ib">' +
                (ed && filhos ? btn('data-eapadd="' + n.id + '"', '+ Filho', 'sm') : '') + (ed ? btn('data-eaped="' + n.id + '"', 'Editar') : '') + (can('excluir') && n.tipo !== 'EMPREENDIMENTO' ? btn('data-eapdel="' + n.id + '"', '✕', 'sm danger') : '') + '</td></tr>';
        }), 'EAP vazia.');
    }
    C.eapExige = ['OBRA', 'BLOCO', 'PAVIMENTO'];
    function formNo(no, pai) {
        var tipos = no ? [] : $.map(C.eapFilhos[pai.tipo] || [], function (t) { return {id: t, nome: C.eapTipos[t]}; });
        var campos = (no ? [] : [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tipos, vazio: false}]).concat([{n: 'codigo', l: 'Código', c: 'code', max: 30, ph: 'auto'}, {n: 'nome', l: 'Item', c: 'desc', max: 150},
            {n: 'estrutura_id', l: 'Estrutura física', c: 'half', t: 'select', o: $.map(S.d.estrutura, function (x) { return {id: x.id, nome: x.nome + ' (' + (C.eapTipos[x.tipo] || x.tipo) + ')'}; })},
            {n: 'unidade_id', l: 'Unidade', c: 'mid', t: 'select', o: $.map(S.d.unidades, function (u) { return {id: u.id, nome: u.numero}; })}, {n: 'und', l: 'Und', c: 'code', max: 10, ph: 'm3'}]);
        formModal(no ? 'Editar ' + no.codigo : 'Novo item sob ' + pai.codigo, campos, no || {}, function (d) { return req('POST', ou('/eap'), $.extend(d, no ? {id: no.id} : {pai_id: pai.id})); }, {aviso: 'A unidade de medida vale para serviços. Obra, bloco e pavimento precisam do vínculo com a estrutura física.'});
    }
    $(document).on('click', '[data-eapadd]', function () { formNo(null, sel1(S.d.eap, $(this).data('eapadd'))); });
    $(document).on('click', '[data-eaped]', function () { formNo(sel1(S.d.eap, $(this).data('eaped'))); });
    $(document).on('click', '[data-eapdel]', function () {
        var id = $(this).data('eapdel'), n = sel1(S.d.eap, id), sub = 0, fila = [String(id)];
        while (fila.length) { var f = fila.shift(); $.each(S.d.eap, function (i, x) { if (x.pai_id !== null && String(x.pai_id) === f) { sub++; fila.push(String(x.id)); } }); }
        var txt = sub ? '"' + (n ? n.nome : '') + '" tem ' + sub + ' subitem(ns). Serão excluídos junto com ele. Só é permitido se nenhum deles tiver quantitativo, programação ou preço. Fica registrado na auditoria.' : 'Só é permitido sem quantitativos, programação ou preço. Fica registrado na auditoria.';
        confirmar(sub ? 'Excluir item e ' + sub + ' subitem(ns)?' : 'Excluir item da EAP?', txt, sub ? 'Excluir tudo' : 'Excluir').then(function (s) { if (s) agir(req('DELETE', ou('/eap/' + id), sub ? {cascata: 1} : undefined)); });
    });
    $(document).on('click', '#orcEapGerar', function () { confirmar('Gerar EAP da estrutura física', 'Cria itens para obra, blocos, pavimentos e áreas comuns já cadastrados, sem duplicar os já vinculados.', 'Gerar').then(function (s) { if (s) agir(req('POST', ou('/eap-estrutura'))); }); });

    /* ------------------------------------------------------------------ quantitativos */
    function noNome(id) { var n = sel1(S.d.eap, id); return n ? n.codigo + ' ' + n.nome : '—'; }
    function optVersoes() { var o = []; $.each(S.d.projetos, function (i, p) { $.each(p.versoes, function (j, v) { o.push({id: v.id, nome: p.disciplina + ' V' + v.versao + ' (' + v.status + ')'}); }); }); return o; }
    function projDeVersao(vid) { var r = null; $.each(S.d.projetos, function (i, p) { $.each(p.versoes, function (j, v) { if (v.id == vid) r = p.id; }); }); return r; }
    function tQuant() {
        var d = S.d, ed = can('estruturar');
        var semQ = $.grep(d.eap, function (n) { return n.tipo === 'SERVICO' && !$.grep(d.quantitativos, function (q) { return q.eap_id == n.id; }).length; });
        return (semQ.length ? '<div class="tz-alert">Serviços sem quantitativo: ' + esc($.map(semQ, function (n) { return n.codigo + ' ' + n.nome; }).slice(0, 8).join('; ')) + '</div>' : '') + sec('Quantitativos', ed ? btn('data-qadd="1"', 'Quantitativo', 'primary sm', 'fa-plus') : '') +
            tabela(['Item da EAP', 'Descrição', 'Quantidade', 'Origem', 'Projeto / versão', 'Localização', 'Memória de cálculo', ''], $.map(d.quantitativos, function (q) {
                var pv = q.versao_id ? optVersoes().filter(function (o) { return o.id == q.versao_id; })[0] : null;
                return '<tr><td>' + esc(noNome(q.eap_id)) + '</td><td>' + esc(q.descricao) + (q.referencia ? ' ' + badge('Área construída', 'blue') : '') + '</td><td class="tz-nw">' + dec(q.quantidade, 2) + ' ' + esc(q.und) + '</td><td>' + esc(C.origens[q.origem] || q.origem) + '</td><td>' + esc(pv ? pv.nome : '—') + '</td><td>' + esc(q.localizacao || '—') + '</td><td><span title="' + esc(q.memoria || '') + '">' + esc((q.memoria || '').substr(0, 50)) + ((q.memoria || '').length > 50 ? '…' : '') + '</span></td><td class="tz-ib">' +
                    (ed ? btn('data-qed="' + q.id + '"', 'Editar') : '') + (can('excluir') ? btn('data-qdel="' + q.id + '"', '✕', 'sm danger') : '') + '</td></tr>';
            }), 'Nenhum quantitativo.');
    }
    function formQuant(q) {
        var nos = $.map(S.d.eap, function (n) { return n.tipo === 'EMPREENDIMENTO' ? null : {id: n.id, nome: n.codigo + ' ' + n.nome + (n.tipo === 'SERVICO' ? '' : ' (' + (C.eapTipos[n.tipo] || n.tipo) + ')')}; });
        var campos = [{n: 'eap_id', l: 'Item da EAP', c: 'full', t: 'select', o: nos, vazio: false}, {n: 'descricao', l: 'Descrição', c: 'desc', max: 150}, {n: 'quantidade', l: 'Quantidade', c: 'mid', t: 'dec'}, {n: 'und', l: 'Und', c: 'code', max: 10},
            {n: 'origem', l: 'Origem', c: 'half', t: 'select', o: tiposO(C.origens), vazio: false}, {n: 'referencia', l: 'Referência', c: 'half', t: 'select', o: [{id: '', nome: 'Nenhuma'}, {id: 'AREA_CONSTRUIDA', nome: 'Área construída (confronta a estrutura)'}], vazio: false},
            {n: 'versao_id', l: 'Versão do projeto (origem projeto)', c: 'full', t: 'select', o: optVersoes()}, {n: 'localizacao', l: 'Localização', c: 'full', max: 150, ph: 'Bloco A, pavimentos 2 a 10'}, {n: 'memoria', l: 'Memória de cálculo', c: 'full', t: 'textarea', rows: 3, ph: 'Como o quantitativo foi obtido (fórmula, prancha, medição)'}];
        formModal(q ? 'Editar quantitativo' : 'Novo quantitativo', campos, q || {origem: 'LEVANTAMENTO', referencia: ''}, function (d) { d.projeto_id = d.versao_id ? projDeVersao(d.versao_id) : ''; if (q) d.id = q.id; return req('POST', ou('/quantitativos'), d); });
    }
    $(document).on('click', '[data-qadd]', function () { formQuant(null); });
    $(document).on('click', '[data-qed]', function () { formQuant(sel1(S.d.quantitativos, $(this).data('qed'))); });
    $(document).on('click', '[data-qdel]', function () { var id = $(this).data('qdel'); confirmar('Excluir quantitativo?', 'A exclusão é definitiva e fica registrada na auditoria.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', ou('/quantitativos/' + id))); }); });

    /* ------------------------------------------------------------------ busca (produto / SINAPI) nos formularios */
    function autoc(m, nome, cfg) {
        var $cod = m.$el.find('[name=' + nome + ']'); if (!$cod.length) return;
        var $w = $cod.closest('.tz-f').addClass('tz-busca'), t;
        var $q = $('<input class="tz-in" placeholder="' + esc(cfg.ph) + '" style="margin-bottom:6px">').val(cfg.inicial ? cfg.inicial($cod.val()) : ''); $cod.before($q);
        var $l = $('<div class="tz-busca-list tz-hide"></div>').appendTo($w);
        $q.on('input', function () { var v = this.value; clearTimeout(t); if (v.length < 2) { $l.addClass('tz-hide'); return; } t = setTimeout(function () { req('GET', cfg.url(), cfg.params(v)).then(function (r) { $l.html(r.itens.map(function (x, i) { return '<div data-i="' + i + '">' + esc(cfg.rotulo(x)) + '</div>'; }).join('')).toggleClass('tz-hide', !r.itens.length).data('itens', r.itens); }); }, 300); });
        $l.on('click', 'div', function () { var x = $l.data('itens')[$(this).data('i')]; $cod.val(cfg.valor(x)); $q.val(cfg.rotulo(x)); $l.addClass('tz-hide'); if (cfg.pick) cfg.pick(x, m); });
    }
    function autocProduto(m, nome) {
        autoc(m, nome, {ph: 'Buscar produto por nome ou código', url: function () { return eu(S.id, '/produtos/buscar'); }, params: function (v) { return {q: v}; }, rotulo: function (x) { return x.Id + ' — ' + x.descricao + (x.und ? ' (' + x.und + ')' : ''); }, valor: function (x) { return x.Id; }, inicial: function (v) { return v ? 'Produto ' + v : ''; },
            pick: function (x, mm) { var $u = mm.$el.find('[name=unidade_interna],[name=unidade]'); if ($u.length && !$u.first().val() && x.und) $u.first().val(x.und); }});
    }
    function autocSinapi(m, nome, tipoFn) {
        autoc(m, nome, {ph: 'Buscar no SINAPI por código ou descrição', url: function () { return eu(S.id, '/sinapi/buscar'); }, params: function (v) { var o = S.d.orcamento; return {q: v, tipo: tipoFn(m), competencia: o.competencia, uf: o.uf, regime: o.regime}; },
            rotulo: function (x) { return x.codigo + ' — ' + x.descricao + ' (' + (x.unidade || '') + ') ' + brl(x.preco); }, valor: function (x) { return x.codigo; }, inicial: function (v) { return v || ''; },
            pick: function (x, mm) { var $d = mm.$el.find('[name=descricao]'), $u = mm.$el.find('[name=unidade]'); if ($d.length && !$d.val()) $d.val(x.descricao); if ($u.length && !$u.val() && x.unidade) $u.val(x.unidade); }});
    }

    /* ------------------------------------------------------------------ composicoes e precos */
    function tPrecos() {
        var sub = S.sub.precos || 'servicos';
        var h = '<div class="tz-chips">' + $.map([['servicos', 'Preços dos serviços'], ['composicoes', 'Composições próprias'], ['sinapi', 'SINAPI: sugestões e vínculos'], ['comparacao', 'Comparação de preços']], function (s) { return '<button type="button" class="tz-chip' + (sub === s[0] ? ' active' : '') + '" data-sub="precos:' + s[0] + '">' + s[1] + '</button>'; }).join('') + '</div>';
        return h + ({servicos: pServicos, composicoes: pComposicoes, sinapi: function () { return (UI.abas.sinapi ? UI.abas.sinapi() : '') + '<div style="margin-top:16px">' + pSinapi() + '</div>'; }, comparacao: pComparacao}[sub] || pServicos)();
    }
    function itensServico() { return $.map($.grep(S.d.eap, function (n) { return n.tipo === 'SERVICO' && Number(n.ativo) === 1; }), function (n) { return n; }); }
    function pServicos() {
        var d = S.d, ed = can('precificar'), tot = {mat: 0, mo: 0, eq: 0, sv: 0, pd: 0, en: 0, bdi: 0};
        var linhas = $.map(itensServico(), function (n) {
            var i = n.item || {}, q = Number(i.quantidade || 0);
            tot.mat += q * i.custo_material; tot.mo += q * i.custo_mao_obra; tot.eq += q * i.custo_equipamento; tot.sv += q * i.custo_servico; tot.pd += q * i.custo_perdas; tot.en += q * i.custo_encargos; tot.bdi += q * i.custo_bdi;
            var comp = i.composicao_id ? sel1(d.composicoes, i.composicao_id) : null, semP = !(Number(i.preco_adotado) > 0);
            return '<tr><td class="tz-nw"><b>' + esc(n.codigo) + '</b></td><td>' + esc(n.nome) + (i.fonte === 'PROPRIA' && comp ? '<div class="tz-sub">' + esc(comp.codigo + ' V' + comp.versao) + '</div>' : '') + '</td><td class="tz-nw">' + dec(q, 2) + ' ' + esc(n.und || '') + '</td><td>' + esc(C.fontesItem[i.fonte] || '—') + '</td><td class="tz-nw">' + (semP ? badge('Sem preço', 'red') : brl(i.preco_adotado)) + '</td><td class="tz-nw">' + brl(i.preco_unit) + '</td><td class="tz-nw"><b>' + brl(i.total) + '</b></td><td class="tz-ib">' +
                (ed ? btn('data-preco="' + n.id + '"', 'Definir preço', 'sm primary') + btn('data-sug="' + n.id + '"', 'Sugerir SINAPI') : '') + btn('data-anal="' + n.id + '"', 'Analítico') + '</td></tr>';
        });
        return sec('Orçamento por serviço (sintético e analítico)', ed ? btn('id="orcRecalc"', 'Recalcular', '', 'fa-sync') : '') + tabela(['Código', 'Serviço', 'Quantidade', 'Fonte', 'Preço direto', 'Preço c/ BDI', 'Total', ''], linhas, 'Nenhum serviço na EAP.') +
            '<div class="tz-mini" style="margin-top:12px"><div><span>Materiais</span><b>' + brl(tot.mat) + '</b></div><div><span>Mão de obra + encargos</span><b>' + brl(tot.mo + tot.en) + '</b></div><div><span>Equipamentos</span><b>' + brl(tot.eq) + '</b></div><div><span>Serviços</span><b>' + brl(tot.sv) + '</b></div><div><span>Perdas</span><b>' + brl(tot.pd) + '</b></div><div><span>BDI</span><b>' + brl(tot.bdi) + '</b></div></div>';
    }
    $(document).on('click', '#orcRecalc', function () { agir(req('POST', ou('/recalcular'))); });
    $(document).on('click', '[data-preco]', function () {
        var n = sel1(S.d.eap, $(this).data('preco')), i = n.item || {};
        var comps = $.map($.grep(S.d.composicoes, function (c) { return c.situacao === 'VIGENTE' || c.id == i.composicao_id; }), function (c) { return {id: c.id, nome: c.codigo + ' V' + c.versao + ' — ' + c.nome + ' (' + c.unidade + ')' + (c.custo === null ? ' [incompleta]' : ' — ' + brl(c.custo))}; });
        var m = formModal('Preço de ' + n.codigo + ' ' + n.nome, [{n: 'fonte', l: 'Fonte do preço', c: 'half', t: 'select', o: tiposO(C.fontesItem), vazio: false}, {n: 'bdi_pct', l: 'BDI do item (%)', c: 'code', t: 'money', ph: 'padrão'},
            {n: 'composicao_id', l: 'Composição própria', c: 'full', t: 'select', o: comps}, {n: 'sinapi_codigo', l: 'Composição SINAPI (código)', c: 'mid', max: 20}, {n: 'prod_id', l: 'Produto (última compra)', c: 'mid', t: 'num'},
            {n: 'preco_manual', l: 'Valor manual (R$)', c: 'mid', t: 'money'}, {n: 'justificativa', l: 'Justificativa (obrigatória em valor manual ou última compra)', c: 'full', max: 255}], i, function (d) { d.eap_id = n.id; return req('POST', ou('/itens'), d); },
            {aviso: 'O valor adotado vem da fonte escolhida. Os demais preços ficam registrados para comparação.'});
        autocSinapi(m, 'sinapi_codigo', function () { return 'COMPOSICAO'; }); autocProduto(m, 'prod_id');
    });
    $(document).on('click', '[data-anal]', function () {
        var id = $(this).data('anal');
        req('GET', ou('/analitico/' + id)).then(function (r) {
            var cc = r.composicao, n = r.no, i = r.item;
            var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Quantidade</span><b>' + dec(i.quantidade, 2) + ' ' + esc(n.und || '') + '</b></div><div><span>SINAPI</span><b>' + (i.preco_sinapi === null ? '—' : brl(i.preco_sinapi)) + '</b></div><div><span>Composição própria</span><b>' + (i.preco_propria === null ? '—' : brl(i.preco_propria)) + '</b></div><div><span>Última compra</span><b>' + (i.preco_compra === null ? '—' : brl(i.preco_compra)) + '</b></div></div>' +
                (cc ? tabela(['Categoria', 'Insumo', 'Coef.', 'Perda', 'Origem do preço', 'Preço unit.', 'Qtd total', 'Custo total'], $.map(cc.linhas, function (l) { return '<tr><td>' + esc(C.categorias[l.categoria]) + '</td><td>' + esc(l.descricao) + '</td><td>' + dec(l.coeficiente, 4) + ' ' + esc(l.unidade) + '</td><td>' + pct(l.perda_pct) + '</td><td>' + esc(l.origem) + '</td><td class="tz-nw">' + (l.preco === null ? badge('Sem preço', 'red') : brl(l.preco)) + '</td><td>' + dec(l.qtd, 3) + '</td><td class="tz-nw">' + brl(l.total) + '</td></tr>'; })) +
                    '<div class="tz-sub" style="margin-top:6px">Encargos sobre mão de obra: ' + brl(cc.encargos) + ' por unidade · ' + (cc.completa ? 'composição completa' : 'composição incompleta: ' + esc(cc.faltas.join('; '))) + '</div>' : '<div class="tz-sub">Este serviço não usa composição própria (fonte: ' + esc(C.fontesItem[i.fonte] || '—') + ').</div>');
            modal('Analítico — ' + n.codigo + ' ' + n.nome, corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        }, erro);
    });

    // --- composicoes
    function pComposicoes() {
        var d = S.d, ed = can('precificar');
        return sec('Composições próprias (versionadas)', ed ? btn('data-comp="novo"', 'Composição', 'primary sm', 'fa-plus') + btn('id="orcCopiar"', 'Copiar do SINAPI', 'sm', 'fa-clone') : '') + tabela(['Código', 'Composição', 'Origem', 'Situação', 'Custo unit.', 'Usos', ''], $.map(d.composicoes, function (c) {
            return '<tr><td class="tz-nw"><b>' + esc(c.codigo) + '</b> V' + c.versao + '</td><td>' + esc(c.nome) + ' <span class="tz-sub">(' + esc(c.unidade) + ')</span>' + (c.justificativa ? '<div class="tz-sub">' + esc(c.justificativa) + '</div>' : '') + '</td><td>' + esc(c.origem === 'SINAPI_COPIA' ? 'Cópia SINAPI ' + (c.sinapi_codigo || '') : 'Própria') + '</td><td>' + badge(C.situacoesComp[c.situacao], c.situacao === 'VIGENTE' ? 'green' : (c.situacao === 'RASCUNHO' ? 'orange' : '')) + '</td><td class="tz-nw">' + (c.custo === null ? badge('Incompleta', 'red') : brl(c.custo)) + '</td><td>' + c.usos + '</td><td class="tz-ib">' + btn('data-comp="ver:' + c.id + '"', 'Insumos') + '</td></tr>';
        }), 'Nenhuma composição.');
    }
    C.situacoesComp = {RASCUNHO: 'Rascunho', VIGENTE: 'Vigente', SUPERADA: 'Superada'};
    $(document).on('click', '[data-comp]', function () {
        var p = String($(this).data('comp')).split(':');
        if (p[0] === 'novo') formModal('Nova composição', [{n: 'codigo', l: 'Código', c: 'code', max: 20}, {n: 'nome', l: 'Descrição', c: 'desc', max: 200}, {n: 'unidade', l: 'Und', c: 'code', max: 10}, {n: 'produtividade', l: 'Produtividade', c: 'mid', t: 'dec'}, {n: 'memoria', l: 'Memória de cálculo', c: 'full', t: 'textarea', rows: 3}], {}, function (d) { return req('POST', eu(S.id, '/composicoes'), d); }, {depois: function (r) { return carregar(S.id).then(function () { abrirComp(r.id); }); }});
        else abrirComp(Number(p[1]));
    });
    function abrirComp(cid) {
        var c = sel1(S.d.composicoes, cid); if (!c) return;
        var ed = can('precificar'), rasc = c.situacao === 'RASCUNHO';
        var corpo = '<div class="tz-sub" style="margin-bottom:8px">' + esc(c.nome) + ' (' + esc(c.unidade) + ') — ' + badge(C.situacoesComp[c.situacao]) + (c.produtividade ? ' · produtividade ' + dec(c.produtividade, 2) : '') + '<br>Memória: ' + esc(c.memoria || '—') + '</div>' +
            tabela(['Categoria', 'Insumo', 'Coef.', 'Perda', 'Fonte do preço', ''], $.map(c.itens, function (i) {
                return '<tr><td>' + esc(C.categorias[i.categoria]) + '</td><td>' + esc(i.descricao) + '</td><td>' + dec(i.coeficiente, 4) + ' ' + esc(i.unidade) + '</td><td>' + pct(i.perda_pct) + '</td><td>' + esc(C.fontesInsumo[i.fonte_preco]) + (i.sinapi_codigo ? ' ' + esc(i.sinapi_codigo) : '') + (i.prod_id ? ' #' + i.prod_id : '') + (i.preco_manual !== null && i.fonte_preco === 'MANUAL' ? ' ' + brl(i.preco_manual) : '') + '</td><td class="tz-ib">' +
                    (ed && rasc ? btn('data-ci="' + c.id + ':' + i.id + '"', 'Editar') + btn('data-cidel="' + c.id + ':' + i.id + '"', '✕', 'sm danger') : '') + '</td></tr>';
            }), 'Sem insumos.');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}];
        if (ed && rasc) bt.push({t: 'Dados da composição', fn: function (m) { m.close(); formCompCab(c); }}, {t: '+ Insumo', fn: function (m) { m.close(); formInsumo(c, null); }}, {t: 'Publicar', cls: 'primary', fn: function (m) { m.close(); agir(req('POST', eu(S.id, '/composicoes/' + c.id + '/publicar'))).then(function () { abrirComp(cid); }); }});
        if (ed && !rasc) bt.push({t: 'Nova versão', cls: 'primary', fn: function (m) { m.close(); pedirTexto('Nova versão de ' + c.codigo, 'Justificativa da nova versão', 10).then(function (j) { if (j) req('POST', eu(S.id, '/composicoes/' + c.id + '/versao'), {justificativa: j}).then(function (r) { return carregar(S.id).then(function () { ok(r.message); abrirComp(r.id); }); }, erro); }); }});
        if (can('excluir') && rasc) bt.push({t: 'Excluir', cls: 'danger', fn: function (m) { m.close(); confirmar('Excluir composição?', 'Só rascunhos sem uso podem ser excluídos.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', eu(S.id, '/composicoes/' + c.id))); }); }});
        modal('Composição ' + c.codigo + ' V' + c.versao, corpo, {botoes: bt});
    }
    function formCompCab(c) {
        formModal('Dados da composição ' + c.codigo, [{n: 'nome', l: 'Descrição', c: 'desc', max: 200}, {n: 'unidade', l: 'Und', c: 'code', max: 10}, {n: 'produtividade', l: 'Produtividade', c: 'mid', t: 'dec'}, {n: 'memoria', l: 'Memória de cálculo', c: 'full', t: 'textarea', rows: 4}], c, function (d) { d.id = c.id; return req('POST', eu(S.id, '/composicoes'), d); }, {depois: function () { return carregar(S.id).then(function () { abrirComp(c.id); }); }});
    }
    function formInsumo(c, i) {
        var m = formModal(i ? 'Editar insumo' : 'Novo insumo de ' + c.codigo, [{n: 'categoria', l: 'Categoria', c: 'mid', t: 'select', o: tiposO(C.categorias), vazio: false}, {n: 'fonte_preco', l: 'Fonte do preço', c: 'mid', t: 'select', o: tiposO(C.fontesInsumo), vazio: false}, {n: 'sinapi_tipo', l: 'Tipo SINAPI', c: 'mid', t: 'select', o: [{id: 'INSUMO', nome: 'Insumo'}, {id: 'COMPOSICAO', nome: 'Composição'}], vazio: false},
            {n: 'sinapi_codigo', l: 'Código SINAPI', c: 'mid', max: 20}, {n: 'prod_id', l: 'Produto (última compra)', c: 'mid', t: 'num'}, {n: 'preco_manual', l: 'Valor manual (R$)', c: 'mid', t: 'money'}, {n: 'descricao', l: 'Insumo', c: 'desc', max: 200}, {n: 'unidade', l: 'Und', c: 'code', max: 10},
            {n: 'coeficiente', l: 'Coeficiente', c: 'mid', t: 'dec'}, {n: 'perda_pct', l: 'Perda (%)', c: 'code', t: 'money'}], i || {categoria: 'MATERIAL', fonte_preco: 'SINAPI', sinapi_tipo: 'INSUMO', perda_pct: 0}, function (d) { if (i) d.id = i.id; return req('POST', eu(S.id, '/composicoes/' + c.id + '/itens'), d); },
            {depois: function () { return carregar(S.id).then(function () { abrirComp(c.id); }); }});
        autocSinapi(m, 'sinapi_codigo', function (mm) { return mm.$el.find('[name=sinapi_tipo]').val() || 'INSUMO'; }); autocProduto(m, 'prod_id');
    }
    $(document).on('click', '[data-ci]', function () { var p = String($(this).data('ci')).split(':'), c = sel1(S.d.composicoes, p[0]); $('.tz-modal-bg').last().remove(); pilha.pop(); formInsumo(c, sel1(c.itens, p[1])); });
    $(document).on('click', '[data-cidel]', function () {
        var p = String($(this).data('cidel')).split(':'); $('.tz-modal-bg').last().remove(); pilha.pop();
        agir(req('DELETE', eu(S.id, '/composicoes/' + p[0] + '/itens/' + p[1]))).then(function () { abrirComp(Number(p[0])); });
    });
    $(document).on('click', '#orcCopiar', function () {
        var comps = []; $.each(S.d.competencias, function (i, c) { comps.push({id: c.competencia + '|' + c.uf + '|' + c.regime, nome: c.competencia + ' / ' + c.uf + ' / ' + (C.regimes[c.regime] || c.regime)}); });
        var m = formModal('Copiar composição do SINAPI', [{n: 'base', l: 'Competência / UF / regime', c: 'full', t: 'select', o: comps, vazio: false}, {n: 'sinapi_codigo', l: 'Composição SINAPI (código)', c: 'mid', max: 20}, {n: 'codigo', l: 'Código próprio', c: 'code', max: 20}], {},
            function (d) { var b = String(d.base).split('|'); return req('POST', eu(S.id, '/composicoes/copiar-sinapi'), {competencia: b[0], uf: b[1], regime: b[2], sinapi_codigo: d.sinapi_codigo, codigo: d.codigo}); }, {ok: 'Copiar', aviso: 'A base SINAPI é imutável: a cópia vira composição própria em rascunho, com os coeficientes do SINAPI, para você revisar perdas e categorias. É necessário ter importado o arquivo de coeficientes.', depois: function (r) { return carregar(S.id).then(function () { abrirComp(r.id); }); }});
        autoc(m, 'sinapi_codigo', {ph: 'Buscar composição SINAPI', url: function () { return eu(S.id, '/sinapi/buscar'); }, params: function (v) { var b = String(m.$el.find('[name=base]').val() || '').split('|'); return {q: v, tipo: 'COMPOSICAO', competencia: b[0], uf: b[1], regime: b[2]}; }, rotulo: function (x) { return x.codigo + ' — ' + x.descricao; }, valor: function (x) { return x.codigo; }});
    });

    // --- SINAPI
    function pSinapi() {
        var d = S.d, imp = can('importar') || P('importar'), ed = P('precificar');
        var h = sec('Competências importadas (base imutável)', '<a class="tz-btn primary sm" href="' + C.base + '/sinapi"><i class="fas fa-sync"></i> Automação SINAPI</a>') + '<div class="tz-sub" style="margin-bottom:8px">A importação do SINAPI é feita pela <a href="' + C.base + '/sinapi">Automação SINAPI</a> (verificação, importação, aprovação e publicação da competência). Aqui você só consulta as competências publicadas, que ficam preservadas com arquivo de origem, hash, usuário e data.</div>' +
            tabela(['Competência', 'UF', 'Regime', 'Arquivos importados'], $.map(d.competencias, function (c) {
                return '<tr><td><b>' + esc(c.competencia) + '</b></td><td>' + esc(c.uf) + '</td><td>' + esc(C.regimes[c.regime] || c.regime) + '</td><td>' + $.map(c.arquivos, function (a) { return esc(C.tiposArquivo[a.tipo_arquivo] || a.tipo_arquivo) + ': <b>' + esc(a.arquivo) + '</b> · ' + a.linhas + ' linhas' + (a.rejeitadas ? ' (' + a.rejeitadas + ' rejeitadas)' : '') + '<br><span class="prj-hash">' + esc(String(a.hash_sha256).substr(0, 20)) + '…</span> · ' + esc(a.usuario || '') + ' · ' + fmtDH(a.created_at) + (a.ip ? ' · ' + esc(a.ip) : ''); }).join('<hr style="margin:6px 0">') + '</td></tr>';
            }), 'Nenhuma competência importada.');
        h += '<div style="margin-top:16px">' + sec('Vínculos SINAPI x produtos e unidades internas', ed ? btn('data-vinc="novo"', 'Vínculo', 'primary sm', 'fa-plus') : '') + tabela(['SINAPI', 'Tipo interno', 'Produto', 'Unidade', 'Fator', 'Situação', ''], $.map(d.vinculos, function (v) {
            return '<tr><td><b>' + esc(v.sinapi_codigo) + '</b> <span class="tz-sub">' + esc(v.sinapi_tipo) + '</span></td><td>' + esc(v.tipo_interno) + '</td><td>' + esc(v.produto ? v.prod_id + ' — ' + v.produto : '—') + '</td><td>' + esc(v.unidade_interna || '—') + '</td><td>' + dec(v.fator, 4) + '</td><td>' + (v.dispensado == 1 ? badge('Dispensado', 'orange') : badge('Vinculado', 'green')) + '</td><td class="tz-ib">' + (ed ? btn('data-vinc="ed:' + v.id + '"', 'Editar') : '') + (can('excluir') || P('excluir') ? btn('data-vinc="del:' + v.id + '"', '✕', 'sm danger') : '') + '</td></tr>';
        }), 'Nenhum vínculo.') + '</div>';
        return h;
    }
    $(document).on('click', '#orcImportar', function () {
        var comp = ''; try { comp = (S.d.orcamento && S.d.orcamento.competencia) || ''; } catch (e) {}
        formModal('Importar SINAPI', [{n: 'competencia', l: 'Competência (AAAA-MM)', c: 'mid', max: 7, ph: '2026-10'}, {n: 'uf', l: 'UF', c: 'code', t: 'select', o: C.ufs, vazio: false}, {n: 'regime', l: 'Regime', c: 'mid', t: 'select', o: tiposO(C.regimes), vazio: false},
            {n: 'tipo_arquivo', l: 'Conteúdo do arquivo', c: 'half', t: 'select', o: tiposO(C.tiposArquivo), vazio: false}, {n: 'arquivo', l: 'Arquivo CSV', c: 'full', t: 'file'}], {uf: 'SC', regime: 'NAO_DESONERADO', tipo_arquivo: 'INSUMO', competencia: comp},
            function (d, m) {
                var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo CSV.']); return null; }
                var fd = new FormData(); $.each(d, function (k, v) { fd.append(k, v); }); fd.append('arquivo', f); return req('POST', eu(S.id, '/sinapi/importar'), null, fd);
            }, {ok: 'Importar', aviso: 'Layout aceito: cabeçalho com <b>código; descrição; unidade; preço</b> (insumos e composições) ou <b>composição; item; coeficiente</b> (estrutura). Importação é definitiva e não substitui competências existentes.'});
    });
    $(document).on('click', '[data-vinc]', function () {
        var p = String($(this).data('vinc')).split(':');
        if (p[0] === 'del') { confirmar('Excluir vínculo?', 'O vínculo deixa de valer para novos orçamentos. Fica registrado na auditoria.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', eu(S.id, '/vinculos/' + p[1]))); }); return; }
        var v = p[0] === 'ed' ? sel1(S.d.vinculos, p[1]) : {sinapi_tipo: 'INSUMO', tipo_interno: 'PRODUTO', fator: 1};
        var m = formModal(v.id ? 'Editar vínculo ' + v.sinapi_codigo : 'Novo vínculo SINAPI', [{n: 'sinapi_tipo', l: 'Tipo SINAPI', c: 'mid', t: 'select', o: [{id: 'INSUMO', nome: 'Insumo'}, {id: 'COMPOSICAO', nome: 'Composição'}], vazio: false}, {n: 'sinapi_codigo', l: 'Código SINAPI', c: 'mid', max: 20}, {n: 'tipo_interno', l: 'Tipo interno', c: 'mid', t: 'select', o: [{id: 'PRODUTO', nome: 'Produto'}, {id: 'SERVICO', nome: 'Serviço'}, {id: 'UNIDADE', nome: 'Unidade'}], vazio: false},
            {n: 'prod_id', l: 'Produto interno', c: 'mid', t: 'num'}, {n: 'unidade_interna', l: 'Und interna', c: 'code', max: 10}, {n: 'fator', l: 'Fator', c: 'code', t: 'dec'}, {n: 'dispensado', l: 'Dispensa', c: 'mid', t: 'check', txt: 'Dispensar vínculo'}, {n: 'observacao', l: 'Observação', c: 'full', max: 200}], v, function (d) { return req('POST', eu(S.id, '/vinculos'), d); },
            {aviso: 'O fator converte a unidade do SINAPI para a unidade interna (preço interno = preço SINAPI ÷ fator).'});
        autocSinapi(m, 'sinapi_codigo', function (mm) { return mm.$el.find('[name=sinapi_tipo]').val() || 'INSUMO'; }); autocProduto(m, 'prod_id');
    });

    // --- comparacao de precos
    function pComparacao() {
        var d = S.d;
        return sec('SINAPI-SC x composição própria x última compra x preço adotado', '') + tabela(['Serviço', 'SINAPI-SC', 'Composição própria', 'Última compra', 'Adotado', 'Fonte', 'Adotado x SINAPI'], $.map(itensServico(), function (n) {
            var i = n.item || {}, f = function (v) { return v === null || v === undefined ? '—' : brl(v); };
            var dif = (i.preco_sinapi && i.preco_adotado) ? (i.preco_adotado - i.preco_sinapi) / i.preco_sinapi * 100 : null;
            return '<tr><td><b>' + esc(n.codigo) + '</b> ' + esc(n.nome) + '</td><td class="tz-nw">' + f(i.preco_sinapi) + '</td><td class="tz-nw">' + f(i.preco_propria) + '</td><td class="tz-nw">' + f(i.preco_compra) + '</td><td class="tz-nw"><b>' + f(i.preco_adotado) + '</b></td><td>' + esc(C.fontesItem[i.fonte] || '—') + '</td><td>' + (dif === null ? '—' : badge((dif > 0 ? '+' : '') + dec(dif, 1) + '%', Math.abs(dif) > 15 ? 'orange' : 'green')) + '</td></tr>';
        }), 'Nenhum serviço.');
    }

    /* ------------------------------------------------------------------ cronograma fisico */
    function cronAcao(acao, extra) { return req('POST', ou('/cronograma'), $.extend({acao: acao}, extra)); }
    function tFisico() {
        var d = S.d, o = d.orcamento, ed = can('planejar'), fechado = !!o.fisico_fechado_em, meses = d.cron_meses || {};
        var h = '<div class="tz-alert" style="background:' + (fechado ? '#e8f7ef' : '#fff8e6') + '">Cronograma físico: <b>' + (fechado ? 'fechado em ' + fmtDH(o.fisico_fechado_em) : 'aberto') + '</b>.' + (d.cron_descobertos.length ? ' Serviços sem programação: ' + esc(d.cron_descobertos.slice(0, 6).join('; ')) + (d.cron_descobertos.length > 6 ? ' e mais ' + (d.cron_descobertos.length - 6) : '') + '.' : '') + '</div>';
        h += sec('Programação', ed ? (!fechado ? btn('data-fis="novo"', 'Programar', 'primary sm', 'fa-plus') + btn('data-fis="fechar"', 'Fechar cronograma físico', 'sm', 'fa-lock') : btn('data-fis="reabrir"', 'Reabrir', 'sm', 'fa-unlock')) : '') + tabela(['Item', 'Início', 'Fim', 'Duração', 'Observação', ''], $.map(d.cron_fisico, function (c) {
            var dias = Math.round((new Date(c.fim + 'T00:00:00') - new Date(c.inicio + 'T00:00:00')) / 86400000) + 1;
            return '<tr><td>' + esc(noNome(c.eap_id)) + '</td><td class="tz-nw">' + fmtData(c.inicio) + '</td><td class="tz-nw">' + fmtData(c.fim) + '</td><td>' + dias + ' dias</td><td>' + esc(c.observacao || '') + '</td><td class="tz-ib">' + (ed && !fechado ? btn('data-fis="ed:' + c.id + '"', 'Editar') + (P('excluir') ? btn('data-fis="del:' + c.id + '"', '✕', 'sm danger') : '') : '') + '</td></tr>';
        }), 'Nenhuma programação.');
        var ks = Object.keys(meses);
        if (ks.length) { var mx = Math.max.apply(null, $.map(ks, function (k) { return meses[k]; })); h += '<div style="margin-top:14px">' + sec('Avanço físico mensal (valor)') + '<div class="tz-list">' + $.map(ks, function (k) { return '<div class="tz-item"><div><b>' + esc(k) + '</b></div><div style="flex:1"><div class="tz-prog" style="margin:0"><span style="width:' + (meses[k] / mx * 100) + '%"></span></div></div><div class="tz-nw">' + brl(meses[k]) + '</div></div>'; }).join('') + '</div></div>'; }
        return h;
    }
    $(document).on('click', '[data-fis]', function () {
        var p = String($(this).data('fis')).split(':'), d = S.d;
        if (p[0] === 'fechar') { confirmar('Fechar cronograma físico', 'Todos os serviços com valor precisam estar programados. Depois de fechado, só se altera reabrindo (com justificativa).', 'Fechar').then(function (s) { if (s) agir(cronAcao('fechar_fisico')); }); return; }
        if (p[0] === 'reabrir') { pedirTexto('Reabrir cronograma físico', 'Justificativa (o financeiro e o plano de compras precisarão ser refeitos)', 10).then(function (j) { if (j) agir(cronAcao('reabrir_fisico', {justificativa: j})); }); return; }
        if (p[0] === 'del') { confirmar('Excluir programação?', 'Fica registrado na auditoria.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', ou('/cronograma-fisico/' + p[1]))); }); return; }
        var c = p[0] === 'ed' ? sel1(d.cron_fisico, p[1]) : {};
        var nos = $.map($.grep(d.eap, function (n) { return n.tipo !== 'EMPREENDIMENTO'; }), function (n) { return {id: n.id, nome: n.codigo + ' ' + n.nome + ' (' + (C.eapTipos[n.tipo] || n.tipo) + ')'}; });
        formModal(c.id ? 'Editar programação' : 'Programar item', [{n: 'eap_id', l: 'Item da EAP (etapa, bloco, pavimento ou serviço)', c: 'full', t: 'select', o: nos, vazio: false}, {n: 'inicio', l: 'Início', c: 'mid', t: 'date'}, {n: 'fim', l: 'Fim', c: 'mid', t: 'date'}, {n: 'observacao', l: 'Observação', c: 'full', max: 200}], c,
            function (x) { return req('POST', ou('/cronograma-fisico'), x); }, {aviso: 'Uma programação em etapa, bloco ou pavimento vale para todos os serviços abaixo dele.'});
    });

    /* ------------------------------------------------------------------ cronograma financeiro */
    function tFinanceiro() {
        var d = S.d, o = d.orcamento, ed = can('planejar'), fechado = !!o.financeiro_fechado_em, fin = d.cron_financeiro;
        var h = '<div class="tz-alert" style="background:' + (fechado ? '#e8f7ef' : '#fff8e6') + '">Cronograma financeiro: <b>' + (fechado ? 'fechado em ' + fmtDH(o.financeiro_fechado_em) : 'aberto') + '</b> · prazo de pagamento ' + o.cond_pgto_dias + ' dias · retenção ' + pct(o.retencao_pct) + (!o.fisico_fechado_em ? ' · <b>feche o cronograma físico primeiro</b>' : '') + '</div>';
        h += sec('Fluxo mensal', ed ? btn('data-fin="gerar"', 'Gerar do cronograma físico', 'primary sm', 'fa-sync') + (!fechado ? btn('data-fin="fechar"', 'Fechar financeiro', 'sm', 'fa-lock') : btn('data-fin="reabrir"', 'Reabrir', 'sm', 'fa-unlock')) : '');
        var mx = Math.max.apply(null, [1].concat($.map(fin, function (x) { return Math.max(Number(x.valor_fisico), Number(x.valor_pagamento)); })));
        h += tabela(['Mês', 'Avanço físico', 'Pagamento previsto', 'Acumulado físico', 'Acumulado pagamento', ''], $.map(fin, function (x) {
            return '<tr><td><b>' + esc(x.mes) + '</b></td><td class="tz-nw">' + brl(x.valor_fisico) + '</td><td class="tz-nw">' + brl(x.valor_pagamento) + '</td><td class="tz-nw">' + brl(x.acum_fisico) + '</td><td class="tz-nw">' + brl(x.acum_pagamento) + '</td><td style="min-width:140px"><div class="tz-prog" style="margin:0 0 3px"><span style="width:' + (x.valor_fisico / mx * 100) + '%"></span></div><div class="tz-prog" style="margin:0"><span style="width:' + (x.valor_pagamento / mx * 100) + '%;background:#1d9969"></span></div></td></tr>';
        }), 'Cronograma financeiro ainda não gerado.');
        return h + (fin.length ? '<div class="tz-sub" style="margin-top:6px">Barra azul = avanço físico; verde = pagamento (deslocado pelo prazo de pagamento, com retenção liberada no fim).</div>' : '');
    }
    $(document).on('click', '[data-fin]', function () {
        var a = $(this).data('fin');
        if (a === 'gerar') agir(cronAcao('gerar_financeiro')); else if (a === 'fechar') agir(cronAcao('fechar_financeiro'));
        else pedirTexto('Reabrir cronograma financeiro', 'Justificativa da reabertura', 10).then(function (j) { if (j) agir(cronAcao('reabrir_financeiro', {justificativa: j})); });
    });

    /* ------------------------------------------------------------------ compras e contratacoes */
    function tCompras() {
        var d = S.d, o = d.orcamento, ed = can('planejar'), cp = d.compras;
        var tot = 0; $.each(cp, function (i, c) { tot += Number(c.valor_estimado); });
        var h = '<div class="tz-alert">O sistema não mantém saldo de estoque: o desconto usa o <b>recebido no centro de custo</b> (notas de entrada), os <b>pedidos a receber</b> e o <b>estoque/reserva informado</b> manualmente em cada linha.</div>';
        h += sec('Plano de compras e contratações', ed ? btn('data-comp2="gerar"', cp.length ? 'Gerar novamente' : 'Gerar plano', 'primary sm', 'fa-sync') : '') + (o.compras_geradas_em ? '<div class="tz-sub" style="margin-bottom:6px">Gerado em ' + fmtDH(o.compras_geradas_em) + ' · valor líquido estimado ' + brl(tot) + '</div>' : '');
        h += tabela(['Mês', 'Tipo', 'Item', 'Und', 'Bruto', 'Recebido', 'A receber', 'Estoque/reserva', 'A comprar', 'Valor estimado', ''], $.map(cp, function (c) {
            return '<tr><td>' + esc(c.mes) + '</td><td>' + badge(c.tipo === 'MATERIAL' ? 'Material' : 'Contratação', c.tipo === 'MATERIAL' ? 'blue' : 'orange') + '</td><td>' + esc(c.descricao) + (c.sem_produto == 1 ? ' ' + badge('Sem produto', 'red') : '') + (c.prod_id ? '<div class="tz-sub">Produto ' + c.prod_id + '</div>' : '') + '</td><td>' + esc(c.unidade) + '</td><td class="tz-nw">' + dec(c.qtd_bruta, 2) + '</td><td class="tz-nw">' + dec(c.qtd_estoque, 2) + '</td><td class="tz-nw">' + dec(c.qtd_receber, 2) + '</td><td class="tz-nw">' + dec(c.qtd_ajuste, 2) + '</td><td class="tz-nw"><b>' + dec(c.qtd_liquida, 2) + '</b></td><td class="tz-nw">' + brl(c.valor_estimado) + '</td><td class="tz-ib">' + (ed && c.tipo === 'MATERIAL' ? btn('data-ajc="' + c.id + '"', 'Estoque') : '') + '</td></tr>';
        }), 'Plano ainda não gerado. Feche o cronograma físico e gere o plano.');
        return h;
    }
    $(document).on('click', '[data-comp2]', function () { agir(cronAcao('gerar_compras')); });
    $(document).on('click', '[data-ajc]', function () {
        var c = sel1(S.d.compras, $(this).data('ajc'));
        formModal('Estoque/reserva — ' + c.descricao, [{n: 'qtd_ajuste', l: 'Quantidade em estoque ou reservada (' + c.unidade + ')', c: 'mid', t: 'dec'}], {qtd_ajuste: c.qtd_ajuste}, function (d) { return req('POST', ou('/compras/' + c.id + '/ajuste'), d); }, {sm: true, aviso: 'Informe o que já existe em estoque ou reservado para este item neste mês. O plano é recalculado.'});
    });

    /* ------------------------------------------------------------------ versoes */
    function tVersoes() {
        var d = S.d, o = d.orcamento;
        var h = sec('Versões do orçamento', '') + tabela(['Versão', 'Situação', 'Total', 'Pacote', 'Justificativa', 'Criada por', 'Aprovada', ''], $.map(d.versoes, function (v) {
            return '<tr><td><b>V' + v.versao + '</b></td><td>' + badge(sitNome(v.situacao), SIT[v.situacao]) + '</td><td class="tz-nw">' + brl(v.total) + '</td><td>#' + v.pacote_id + '</td><td>' + esc(v.justificativa || '—') + '</td><td>' + esc(v.usuario || '') + '<br><small class="tz-sub">' + fmtDH(v.created_at) + '</small></td><td>' + (v.aprovado_por ? esc(v.aprovado_por) + '<br><small class="tz-sub">' + fmtDH(v.aprovado_em) + '</small>' : '—') + '</td><td class="tz-ib">' +
                (v.id != o.id ? btn('data-vabrir="' + v.id + '"', 'Abrir') + btn('data-vcmp="' + v.id + '"', 'Comparar com a atual') : badge('Aberta', 'blue')) + (P('revisar') && ['APROVADO', 'SUPERADO', 'REPROVADO'].indexOf(v.situacao) >= 0 ? btn('data-revisar="' + v.id + '"', 'Nova revisão', 'sm primary') : '') + '</td></tr>';
        }), 'Sem versões.');
        return h;
    }
    $(document).on('click', '[data-vabrir]', function () { S.tab = 'painel'; carregar(S.id, $(this).data('vabrir')); });
    $(document).on('click', '[data-vcmp]', function () {
        var a = $(this).data('vcmp'), b = S.oid;
        req('GET', eu(S.id, '/comparar'), {a: a, b: b}).then(function (r) {
            modal('Comparação V' + r.a.versao + ' → V' + r.b.versao, '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr)"><div><span>V' + r.a.versao + '</span><b>' + brl(r.a.total) + '</b></div><div><span>V' + r.b.versao + '</span><b>' + brl(r.b.total) + '</b></div><div><span>Diferença</span><b>' + brl(r.b.total - r.a.total) + '</b></div></div><p class="tz-sub">Justificativa da V' + r.b.versao + ': ' + esc(r.b.justificativa || '—') + '</p>' +
                tabela(['Código', 'Item', 'V' + r.a.versao, 'V' + r.b.versao, 'Diferença', ''], $.map(r.linhas, function (l) { return '<tr><td>' + esc(l.codigo) + '</td><td>' + esc(l.nome) + '</td><td class="tz-nw">' + (l.a === null ? '—' : brl(l.a)) + '</td><td class="tz-nw">' + (l.b === null ? '—' : brl(l.b)) + '</td><td class="tz-nw">' + brl(l.dif) + '</td><td>' + badge(l.situacao, l.situacao === 'Novo' ? 'green' : (l.situacao === 'Removido' ? 'red' : 'orange')) + '</td></tr>'; }), 'As versões têm os mesmos valores.'), {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        }, erro);
    });

    /* ------------------------------------------------------------------ aprovacao */
    function tAprovacao() {
        var d = S.d, o = d.orcamento, ab = $.grep(d.bloqueadores, function (b) { return !b.ok; });
        var h = '<div class="tz-two"><div>' + sec('Checklist de aprovação', badge(ab.length ? ab.length + ' bloqueador(es)' : 'Sem bloqueadores', ab.length ? 'red' : 'green')) + '<div class="tz-list">' + lista(d.bloqueadores, function (b) {
            return '<div class="tz-item"><div class="tz-mark ' + (b.ok ? '' : 'x') + '">' + (b.ok ? '✓' : '!') + '</div><div><b>' + esc(b.rotulo) + '</b><small>' + esc(b.detalhe) + '</small></div><div>' + badge(b.ok ? 'OK' : 'Bloqueador', corB(b.ok)) + '</div></div>';
        }) + '</div></div><div>' + sec('Situação: ' + sitNome(o.situacao), '') + '<table class="tz-tbl"><tbody><tr><td>Valor</td><td>' + brl(o.total) + '</td></tr><tr><td>Submetido</td><td>' + (o.submetido_por ? esc(o.submetido_por) + ' · ' + fmtDH(o.submetido_em) : '—') + '</td></tr><tr><td>Aprovado</td><td>' + (o.aprovado_por ? esc(o.aprovado_por) + ' · ' + fmtDH(o.aprovado_em) : '—') + '</td></tr><tr><td>Sua alçada</td><td>' + (d.limite_alcada === null ? 'Sem limite' : brl(d.limite_alcada)) + '</td></tr>' +
            '<tr><td>SHA-256 do conteúdo</td><td><span class="prj-hash">' + esc(o.hash_conteudo ? String(o.hash_conteudo).substr(0, 24) + '…' : '—') + '</span> ' + (d.integridade === true ? badge('Íntegro', 'green') : (d.integridade === false ? badge('ALTERADO', 'red') : '')) + '</td></tr></tbody></table><div class="tz-ib" style="justify-content:flex-start;margin-top:12px">' +
            (o.situacao === 'RASCUNHO' && P('revisar') ? btn('id="orcSubmeter"', 'Submeter à aprovação', 'primary', 'fa-paper-plane') : '') + (o.situacao === 'EM_APROVACAO' && P('aprovar') ? btn('data-dec="aprovar"', 'Aprovar e congelar', 'primary', 'fa-check') + btn('data-dec="reprovar"', 'Reprovar', 'danger') : '') + '</div></div></div>';
        if (d.linha_base) { var lb = d.linha_base; h += '<div style="margin-top:16px">' + sec('Linha de base aprovada (congelada)') + '<div class="tz-mini"><div><span>Total</span><b>' + brl(lb.total) + '</b></div><div><span>Custo por m²</span><b>' + (lb.custo_m2 ? brl(lb.custo_m2) : '—') + '</b></div><div><span>SINAPI</span><b>' + esc(lb.sinapi.competencia || '—') + '</b></div><div><span>Pacote</span><b>#' + lb.pacote.id + '</b></div></div>' +
            tabela(['Código', 'Item', 'Tipo', 'Total'], $.map($.grep(lb.eap, function (n) { return ['EMPREENDIMENTO', 'OBRA', 'BLOCO', 'AREA_COMUM', 'ETAPA'].indexOf(n.tipo) >= 0 && n.total > 0; }), function (n) { return '<tr><td>' + esc(n.codigo) + '</td><td>' + esc(n.nome) + '</td><td>' + esc(C.eapTipos[n.tipo]) + '</td><td class="tz-nw">' + brl(n.total) + '</td></tr>'; })) + '</div>'; }
        h += '<div style="margin-top:16px">' + sec('Decisões') + tabela(['Data', 'Ação', 'Valor', 'Quem', 'Justificativa'], $.map(d.aprovacoes, function (a) { return '<tr><td class="tz-nw">' + fmtDH(a.created_at) + '</td><td>' + badge(a.acao, a.acao === 'APROVADO' ? 'green' : (a.acao === 'REPROVADO' ? 'red' : 'blue')) + '</td><td class="tz-nw">' + brl(a.valor) + '</td><td>' + esc(a.usuario || '') + '</td><td>' + esc(a.justificativa || '—') + '</td></tr>'; }), 'Sem decisões.') + '</div>';
        return h;
    }
    $(document).on('click', '#orcSubmeter', function () { confirmar('Submeter à aprovação', 'O conteúdo fica bloqueado para edição e recebe um SHA-256. Alterações só por nova revisão.', 'Submeter').then(function (s) { if (s) agir(req('POST', ou('/submeter'))); }); });
    $(document).on('click', '[data-dec]', function () {
        var dc = $(this).data('dec');
        if (dc === 'aprovar') formModal('Aprovar orçamento V' + S.d.orcamento.versao, [{n: 'justificativa', l: 'Observação da aprovação', c: 'full', t: 'textarea', rows: 3}], {}, function (d) { return req('POST', ou('/decidir'), {decisao: 'aprovar', justificativa: d.justificativa}); }, {ok: 'Aprovar e congelar', aviso: 'Confere os bloqueadores e a integridade, congela a linha de base e supera a versão aprovada anterior. Sujeito à sua alçada.'});
        else pedirTexto('Reprovar orçamento', 'Motivo da reprovação', 10).then(function (j) { if (j) agir(req('POST', ou('/decidir'), {decisao: 'reprovar', justificativa: j})); });
    });

    /* ------------------------------------------------------------------ historico */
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
        {t: 'EAP, quantitativos e preços', i: 'fa-sitemap', a: ['estruturar', 'precificar', 'importar']},
        {t: 'Planejamento e revisões', i: 'fa-calendar-alt', a: ['planejar', 'revisar']},
        {t: 'Decisão', i: 'fa-gavel', a: ['aprovar', 'excluir']}
    ];
    var PERM_PERFIS = {
        'Consulta': ['visualizar'], 'Orçamentista': ['visualizar', 'estruturar', 'precificar', 'importar', 'planejar', 'revisar'],
        'Suprimentos': ['visualizar', 'planejar'], 'Diretoria': ['visualizar', 'aprovar'],
        'Gestor': ['visualizar', 'estruturar', 'precificar', 'importar', 'planejar', 'revisar', 'aprovar']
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
        if (!u) return '<div class="tz-pvazio"><i class="fas fa-user-lock"></i><p>Selecione um usuário ao lado para definir o que ele pode fazer em Orçamento Executivo.</p></div>';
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
            $('#orcPermCorpo').html('<div class="tz-pm"><div class="tz-pml"><input class="tz-in" id="tzPermBusca" placeholder="Buscar usuário"><div id="tzPermLista"></div></div><div class="tz-pme" id="tzPermEd">' + permEditor(atual, lim, $.map(r.acessos || [], Number)) + '</div></div>');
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

    var UI = window.ORC_UI = {abas: {}, $: $, S: S, C: C, esc: esc, brl: brl, dec: dec, pct: pct, fmtData: fmtData, fmtDH: fmtDH, eu: eu, ou: ou, can: can, P: P, badge: badge, sec: sec, btn: btn, tabela: tabela, sel1: sel1, req: req, agir: agir, erro: erro, ok: ok, confirmar: confirmar, pedirTexto: pedirTexto,
        modal: modal, formModal: formModal, refaz: refaz, carregar: carregar, tiposO: tiposO, lista: lista, selectPesquisavel: selectPesquisavel, projDeVersao: projDeVersao, optVersoes: optVersoes, noNome: noNome};
    if (window.ORC_EAP) window.ORC_EAP(UI);

    if (C.abrirPermissoes) carregarPermissoes('');
    else if (C.abrirId) abrir(C.abrirId);
})(jQuery);
