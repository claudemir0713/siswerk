/* Execução e Diário de Obra (etapa 1): linha de base, atividades e plano mensal, via jQuery/AJAX.
 * Mensagens em SweetAlert; reaproveita o visual e os padrões de Estruturação, Projetos e Suprimentos. */
(function ($) {
    'use strict';
    var C = window.EXE;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var S = {id: null, d: null, tab: 'painel', ocupado: false};
    S.dicas = (function () { try { return localStorage.getItem('exeDicas2') === '1'; } catch (e) { return false; } })();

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
    function tiposO(o) { return $.map(o, function (n, k) { return {id: k, nome: n}; }); }
    function carregar(id) {
        return req('GET', eu(id, '/dados')).then(function (r) { S.id = id; S.d = r; render(); }, function (xhr) { erro(xhr); });
    }
    function abrir(id) { $('#exePainel,#exePerm').addClass('tz-hide'); $('#exeDetalhe').removeClass('tz-hide').html('<div class="tz-sub" style="padding:30px">Carregando...</div>'); S.tab = 'painel'; carregar(id); }
    function voltar() { window.location.href = C.base; }
    var ABAS = [['painel', 'Painel'], ['atividades', 'Atividades'], ['restricoes', 'Restrições'], ['lookahead', 'Lookahead'], ['semanal', 'Plano semanal'], ['equipes', 'Equipes'], ['equipamentos', 'Equipamentos'], ['alocacoes', 'Alocações'], ['diario', 'Diário de obra'], ['avanco', 'Avanço e PPC'], ['produtividade', 'Produtividade'], ['impedimentos', 'Impedimentos'], ['fotos', 'Fotos'], ['alteracoes', 'Alterações de projeto'], ['reprogramacao', 'Reprogramação'], ['plano', 'Plano mensal'], ['base', 'Linha de base'], ['relatorios', 'Relatórios'], ['auditoria', 'Auditoria'], ['historico', 'Histórico']];
    var HELP = {
        painel: 'Situação da linha de base (fotografia imutável do orçamento aprovado) e das atividades: só atividade liberada, com responsável e projeto de versão aprovada, poderá receber execução.',
        atividades: 'Atividades nascidas da EAP e do cronograma físico do orçamento aprovado. Defina local, responsável e o projeto (disciplina) que libera a atividade; as datas e quantidades da linha de base não são editáveis.',
        restricoes: 'Restrições de projeto, material, equipe, equipamento, frente de serviço e segurança. Restrição bloqueadora aberta impede a atividade de entrar no plano semanal; eliminar exige a tratativa registrada.',
        lookahead: 'Visão das próximas semanas: o que começa, o que está pronto (liberado e sem restrição bloqueadora) e o que ainda precisa de liberação ou de eliminar restrições.',
        semanal: 'Compromissos de quantidade por atividade e dia, de segunda a domingo. Só atividade liberada e sem restrição bloqueadora entra; a soma das semanas não passa do previsto. Comprometer congela a semana (base do PPC).',
        equipes: 'Equipes próprias e terceirizadas (fornecedor regular em Suprimentos, contrato ativo opcional). O efetivo limita as alocações no mesmo período.',
        equipamentos: 'Equipamentos próprios e locados, com indisponibilidades (manutenção, quebra, aguardando peça). Equipamento indisponível não é alocado; alocações já feitas ficam sinalizadas em conflito.',
        alocacoes: 'Alocação de equipes e equipamentos a atividades liberadas, por período, com horas por dia e jornada. Sem sobre-alocação da equipe e sem equipamento em dois lugares ao mesmo tempo.',
        diario: 'Diário de obra: rascunho, envio, conferência e aprovação (quem elaborou não confere nem aprova). Os apontamentos de quantidade, horas, equipe e equipamento só viram avanço físico quando o diário é aprovado; acima do previsto exige justificativa e alçada.',
        avanco: 'Avanço físico ponderado pelo valor, vindo só de diários aprovados: planejado × realizado, desvio, atraso estimado, PPC semanal e fechamento por competência (fotografia imutável que alimentará as Medições).',
        produtividade: 'Produtividade realizada (quantidade por hora-homem apontada) contra a meta definida na atividade, com variação e desvio de horas.',
        impedimentos: 'Impedimentos com causa, impacto (dias, horas, caminho crítico), responsável, prazo e ação corretiva. Fluxo: registrado, em tratamento, validação e encerramento; quem trata não valida.',
        fotos: 'Fotos e evidências vinculadas a diário, atividade, impedimento e localização (bloco, pavimento, unidade), com SHA-256 e coordenadas opcionais. Foto de diário enviado é evidência e não é removida.',
        alteracoes: 'Alterações de projeto na execução: análise de prazo e custo, aprovação por alçada (quem solicita não decide), nova versão de projeto aprovada para liberar e cobrança ao cliente quando for o caso.',
        reprogramacao: 'Reprogramação do cronograma preservando a linha de base original: nova versão do plano mensal a cada reprogramação aprovada (quem solicita não aprova).',
        relatorios: 'Relatórios gerenciais do módulo (tela e CSV). Cada geração e exportação fica registrada com quem, quando, filtros e hash.',
        auditoria: 'Trilha de auditoria filtrável e conferência de integridade (somente leitura): recalcula hashes da linha de base, planos semanais, diários, fechamentos e reprogramações e confere fotos, segregação e vínculos.',
        plano: 'Plano mensal derivado da linha de base: distribuição proporcional aos dias corridos de cada atividade, ponderada pelo valor previsto. É a meta de avanço físico mês a mês.',
        base: 'Versões da linha de base. Cada geração cria uma versão nova e imutável (hash); a anterior fica superada. Com atividade em execução, a linha de base só muda por reprogramação (etapa futura), preservando a original.',
        historico: 'Auditoria: quem fez o quê, quando, com qual origem e justificativa.'
    };
    function mesFmt(m) { var p = String(m || '').split('-'); return p.length === 2 ? p[1] + '/' + p[0] : (m || '—'); }
    function q4(v) { return dec(v, 4).replace(/,?0+$/, '').replace(/,$/, ''); }
    var COR_AT = {PLANEJADA: '', LIBERADA: 'green', EM_EXECUCAO: 'blue', CONCLUIDA: 'green', CANCELADA: 'red'};

    function render() {
        var d = S.d, e = d.empreendimento;
        var h = '<div class="tz-head"><div><h1>' + esc(e.codigo) + ' • ' + esc(e.nome) + '</h1><p>' + esc(e.endereco || '') + '</p></div><div class="tz-actions">' + btn('id="exeVoltar"', 'Painel', '', 'fa-arrow-left') + '</div></div>';
        h += '<div class="tz-card tz-flow">' + $.map(passos(), function (p, i) { return '<div class="tz-step ' + (p.feito ? 'done' : (p.atual ? 'current' : '')) + '"' + (p.aba ? ' data-aba="' + p.aba + '" style="cursor:pointer"' : '') + '>' + (i + 1) + '. ' + esc(p.nome) + '</div>'; }).join('<span class="tz-arrow">→</span>') + '</div>';
        h += '<div class="tz-card"><div class="tz-tabs">' + $.map(ABAS, function (a) { return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</div><div class="tz-body" id="exeAba"></div></div>';
        $('#exeDetalhe').html(h); $('#exeAba').html(aba());
    }
    function passos() {
        var d = S.d, k = d.kpis, p = [{nome: 'Linha de base', feito: !!d.linha_vigente, aba: 'base'}, {nome: 'Plano mensal', feito: !!d.linha_vigente, aba: 'plano'}, {nome: 'Planejamento semanal', feito: k.semanas_comprometidas > 0, aba: 'semanal'}, {nome: 'Liberação de restrições', feito: k.liberadas + k.em_execucao + k.concluidas > 0, aba: 'atividades'}, {nome: 'Execução diária', feito: k.diarios_aprovados > 0, aba: 'diario'}, {nome: 'Apontamentos e diário', feito: k.diarios_aprovados > 0, aba: 'diario'}, {nome: 'Avanço físico', feito: k.avanco_fisico > 0, aba: 'diario'}, {nome: 'Medição', feito: false}, {nome: 'Reprogramação', feito: false}];
        var a = false; $.each(p, function (i, x) { x.atual = false; if (!x.feito && !a) { x.atual = true; a = true; } }); return p;
    }
    function ajuda() {
        var t = HELP[S.tab]; if (!t) return '';
        return S.dicas ? '<div class="tz-dica"><i class="fas fa-info-circle"></i><div>' + esc(t) + ' <a href="#" data-dicas="0">ocultar dicas</a></div></div>' : '<div style="text-align:right;margin-bottom:6px"><a href="#" class="tz-dica-link" data-dicas="1"><i class="fas fa-question-circle"></i> mostrar dicas</a></div>';
    }
    function aba() { var f = {painel: tPainel, atividades: tAtividades, restricoes: tRestricoes, lookahead: tLookahead, semanal: tSemanal, equipes: tEquipes, equipamentos: tEquipamentos, alocacoes: tAlocacoes, diario: tDiario, avanco: tAvanco, produtividade: tProdutividade, impedimentos: tImpedimentos, fotos: tFotos, alteracoes: tAlteracoes, reprogramacao: tReprogramacao, relatorios: tRelatorios, auditoria: tAuditoria, plano: tPlano, base: tBase, historico: tHistorico}[S.tab]; return f ? ajuda() + f() : ''; }
    function refaz() { $('#exeAba').html(aba()); }
    $(document).on('click', '[data-dicas]', function (e) { e.preventDefault(); S.dicas = String($(this).data('dicas')) === '1'; try { localStorage.setItem('exeDicas2', S.dicas ? '1' : '0'); } catch (x) {} refaz(); });
    $(document).on('click', '#exePainel tr.clk', function () { abrir($(this).data('id')); });
    $(document).on('click', '#exeVoltar', voltar);
    $(document).on('click', '.tz-tab', function () { S.tab = $(this).data('tab'); render(); });
    $(document).on('click', '.tz-step[data-aba]', function () { S.tab = $(this).data('aba'); render(); });

    /* ------------------------------------------------------------------ painel */
    function tPainel() {
        var d = S.d, k = d.kpis, o = d.orcamento, v = $.grep(d.linhas_base, function (l) { return l.id == d.linha_vigente; })[0];
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(5,1fr);margin-bottom:12px"><div><span>Orçamento aprovado</span><b>' + (o ? 'V' + o.versao : '—') + '</b><small class="tz-sub">' + (o ? brl(o.total) : 'Sem orçamento aprovado') + '</small></div><div><span>Linha de base</span><b>' + (v ? 'V' + v.versao : '—') + '</b><small class="tz-sub">' + (v ? fmtData(v.inicio) + ' a ' + fmtData(v.fim) : '') + '</small></div><div><span>Atividades</span><b>' + k.atividades + '</b><small class="tz-sub">' + k.liberadas + ' liberadas</small></div><div><span>Previsto até hoje</span><b>' + (k.previsto_hoje === null ? '—' : dec(k.previsto_hoje) + '%') + '</b><small class="tz-sub">avanço físico ponderado</small></div><div><span>Cobertura do cronograma</span><b>' + (k.cobertura === null ? '—' : dec(k.cobertura) + '%') + '</b><small class="tz-sub">do valor do orçamento</small></div></div>';
        var bl = [];
        if (!o) bl.push(['Sem orçamento aprovado', 'A linha de base nasce do orçamento executivo aprovado (módulo Orçamento).']);
        $.each(d.pendencias_base || [], function (i, m) { bl.push(['Linha de base não pode ser gerada', m]); });
        if (d.desatualizada) bl.push(['Linha de base desatualizada', 'Há orçamento aprovado mais novo que o usado na linha de base vigente. Gere uma nova linha de base.']);
        if (v && k.sem_responsavel) bl.push([k.sem_responsavel + ' atividade(s) sem responsável', 'Defina o responsável na aba Atividades.']);
        if (v && k.sem_projeto && C.projetoObrigatorio) bl.push([k.sem_projeto + ' atividade(s) sem projeto vinculado', 'Sem projeto (disciplina) aprovado a atividade não pode ser liberada.']);
        if (k.projeto_desatualizado) bl.push([k.projeto_desatualizado + ' atividade(s) liberada(s) com versão de projeto superada', 'A versão aprovada mudou depois da liberação: revise antes de executar.']);
        h += sec('Situação e alertas', can('planejar') ? btn('id="exeGerarBase"', v ? 'Gerar nova linha de base' : 'Gerar linha de base', 'primary sm', 'fa-layer-group') : '') + '<div class="tz-list">' + (bl.length ? $.map(bl, function (b) { return '<div class="tz-item"><div class="tz-mark x">!</div><div><b>' + esc(b[0]) + '</b><div class="tz-sub">' + esc(b[1]) + '</div></div></div>'; }).join('') : '<div class="tz-sub" style="padding:10px">Nenhuma pendência.</div>') + '</div>';
        if (v) {
            var n = {}; $.each(d.atividades, function (i, a) { n[a.situacao] = (n[a.situacao] || 0) + 1; });
            h += sec('Atividades por situação', '') + '<div class="tz-mini" style="grid-template-columns:repeat(5,1fr)">' + $.map(C.situacoesAtividade, function (nm, c) { return '<div><span>' + esc(nm) + '</span><b>' + (n[c] || 0) + '</b></div>'; }).join('') + '</div>';
        }
        return h;
    }
    $(document).on('click', '#exeGerarBase', function () {
        var d = S.d;
        formModal('Gerar linha de base', [{n: 'motivo', l: 'Motivo / observação (opcional)', c: 'full', t: 'textarea', rows: 2}], {}, function (x) { return req('POST', eu(S.id, '/linha-base'), x); }, {sm: true, ok: 'Gerar', aviso: 'Cria uma fotografia imutável do orçamento aprovado' + (d.orcamento ? ' (V' + d.orcamento.versao + ')' : '') + ': EAP, cronograma físico, quantidades e plano mensal. A linha de base vigente, se houver, passa a superada. Responsável, projeto e local já definidos são mantidos pelo código da EAP; a liberação precisa ser refeita.', depois: function () { return carregar(S.id); }});
    });

    /* ------------------------------------------------------------------ atividades */
    function localTxt(a) {
        var t = C.tiposLocal[a.local_tipo] || a.local_tipo, es = a.estrutura_id ? sel1(S.d.estruturas, a.estrutura_id) : null, un = a.unidade_id ? sel1(S.d.unidades, a.unidade_id) : null;
        return esc(t) + (a.local_descricao ? ' • ' + esc(a.local_descricao) : '') + (es && es.nome !== a.local_descricao ? ' (' + esc(es.nome) + ')' : '') + (un ? ' • un. ' + esc(un.numero) : '');
    }
    function tAtividades() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para criar as atividades.</div>';
        var f = S.fAt = S.fAt || {sit: '', q: ''};
        var l = $.grep(d.atividades, function (a) { return (!f.sit || a.situacao === f.sit) && (!f.q || (a.codigo + ' ' + a.nome).toLowerCase().indexOf(f.q.toLowerCase()) >= 0); });
        var h = sec('Atividades da linha de base vigente', '') + '<div class="tz-fg" id="exeFAt">' + campo({n: 'sit', l: 'Situação', c: 'mid', t: 'select', o: tiposO(C.situacoesAtividade)}, f) + campo({n: 'q', l: 'Buscar', c: 'mid', t: 'text'}, f) + '</div><div class="tz-ib" style="margin:6px 0">' + btn('id="exeFiltrar"', 'Filtrar', 'sm', 'fa-filter') + '</div>';
        return h + tabela(['EAP', 'Atividade', 'Local', 'Previsto', 'Executado', 'Início', 'Fim', 'Responsável', 'Projeto', 'Situação', ''], $.map(l.slice(0, 600), function (a) {
            var pj = a.projeto_id ? sel1(d.projetos, a.projeto_id) : null;
            var acoes = '';
            if (can('planejar') && (a.situacao === 'PLANEJADA' || a.situacao === 'LIBERADA')) acoes += btn('data-atedit="' + a.id + '"', 'Editar');
            if (can('liberar_atividade') && a.situacao === 'PLANEJADA') acoes += ' ' + btn('data-atacao="liberar:' + a.id + '"', 'Liberar', 'primary sm');
            if (can('liberar_atividade') && a.situacao === 'LIBERADA') acoes += ' ' + btn('data-atacao="revogar:' + a.id + '"', 'Revogar');
            if (can('cancelar_atividade') && (a.situacao === 'PLANEJADA' || a.situacao === 'LIBERADA')) acoes += ' ' + btn('data-atacao="cancelar:' + a.id + '"', 'Cancelar', 'danger sm');
            return '<tr><td class="tz-nw">' + esc(a.codigo) + (a.folha == 1 ? '' : ' <span class="tz-sub">(grupo)</span>') + '</td><td>' + esc(a.nome) + '</td><td>' + localTxt(a) + '</td><td class="tz-nw">' + (a.und === '%' ? '100%' : q4(a.qtd_prevista) + ' ' + esc(a.und)) + '</td><td class="tz-nw">' + dec(a.perc_exec) + '%</td><td class="tz-nw">' + fmtData(a.inicio_vigente || a.inicio_base) + ((a.inicio_vigente && a.inicio_vigente !== a.inicio_base) ? '<div class="tz-sub">orig. ' + fmtData(a.inicio_base) + '</div>' : '') + '</td><td class="tz-nw">' + fmtData(a.fim_vigente || a.fim_base) + ((a.fim_vigente && a.fim_vigente !== a.fim_base) ? '<div class="tz-sub">orig. ' + fmtData(a.fim_base) + '</div>' : '') + '</td><td>' + esc(a.responsavel || '—') + '</td><td>' + (pj ? esc(pj.disciplina) + (pj.versao_aprovada ? ' <span class="tz-sub">V' + pj.versao_aprovada + ' aprovada</span>' : ' ' + badge('sem versão aprovada', 'orange')) : '—') + (a.projeto_desatualizado ? ' ' + badge('versão superada', 'red') : '') + '</td><td>' + badge(C.situacoesAtividade[a.situacao], COR_AT[a.situacao]) + '</td><td class="tz-ib">' + acoes + '</td></tr>';
        }), 'Nenhuma atividade para o filtro.') + (l.length > 600 ? '<div class="tz-sub">Exibindo 600 de ' + l.length + ' atividades: refine o filtro.</div>' : '');
    }
    $(document).on('click', '#exeFiltrar', function () { var $f = $('#exeFAt'); S.fAt = {sit: $f.find('[name=sit]').val(), q: $f.find('[name=q]').val()}; refaz(); });
    $(document).on('click', '[data-atedit]', function () {
        var d = S.d, a = sel1(d.atividades, $(this).data('atedit')); if (!a) return;
        var estO = $.map(d.estruturas, function (e) { return {id: e.id, nome: e.tipo + ' — ' + e.nome}; }), unO = $.map(d.unidades, function (u) { return {id: u.id, nome: 'Unidade ' + u.numero}; });
        var pjO = $.map(d.projetos, function (p) { return {id: p.id, nome: p.disciplina + (p.versao_aprovada ? ' (V' + p.versao_aprovada + ' aprovada)' : ' (sem versão aprovada)')}; });
        var usO = $.map(d.usuarios, function (u) { return {id: u.id, nome: u.name}; });
        formModal('Atividade ' + a.codigo + ' — ' + a.nome, [
            {n: 'local_tipo', l: 'Tipo de local', c: 'mid', t: 'select', o: tiposO(C.tiposLocal), vazio: false}, {n: 'estrutura_id', l: 'Bloco / pavimento', c: 'mid', t: 'select', o: estO},
            {n: 'unidade_id', l: 'Unidade (quando o local é unidade)', c: 'mid', t: 'select', o: unO}, {n: 'local_descricao', l: 'Descrição do local', c: 'mid', t: 'text', max: 200},
            {n: 'responsavel_id', l: 'Responsável', c: 'mid', t: 'select', o: usO}, {n: 'projeto_id', l: 'Projeto (disciplina) que libera', c: 'mid', t: 'select', o: pjO},
            {n: 'observacao', l: 'Observação', c: 'full', t: 'textarea', rows: 2}
        ], a, function (x) { x.versao = a.versao; return req('PUT', eu(S.id, '/atividades/' + a.id), x); }, {ok: 'Salvar', aviso: a.situacao === 'LIBERADA' ? 'Alterar responsável ou projeto revoga a liberação: a atividade volta a planejada.' : '', depois: function () { return carregar(S.id).then(function () { S.tab = 'atividades'; render(); }); }});
    });
    $(document).on('click', '[data-atacao]', function () {
        var p = String($(this).data('atacao')).split(':'), acao = p[0], a = sel1(S.d.atividades, Number(p[1])); if (!a) return;
        var depois = function () { return carregar(S.id).then(function () { S.tab = 'atividades'; render(); }); };
        var go = function (extra) { return req('POST', eu(S.id, '/atividades/' + a.id + '/acao'), $.extend({acao: acao, versao: a.versao}, extra)).then(function (r) { ok(r.message); return depois(); }, function (xhr) { erro(xhr); }); };
        if (acao === 'liberar') confirmar('Liberar atividade', 'Libera ' + a.codigo + ' — ' + a.nome + ' para execução? Exige responsável e projeto com versão aprovada.', 'Liberar').then(function (r) { if (r) go({}); });
        else pedirTexto(acao === 'revogar' ? 'Revogar liberação' : 'Cancelar atividade', 'Justificativa', 10).then(function (j) { if (j) go({justificativa: j}); });
    });

    /* ------------------------------------------------------------------ plano mensal */
    function tPlano() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para ver o plano mensal.</div>';
        var pm = d.plano_mensal;
        var h = sec('Meta de avanço físico por mês (linha de base)', '') + tabela(['Mês', 'Valor previsto', '% no mês', '% acumulado'], $.map(pm, function (m) { return '<tr><td>' + mesFmt(m.competencia) + '</td><td class="tz-nw">' + brl(m.valor) + '</td><td>' + dec(m.perc) + '%</td><td><div style="background:#e9eef4;border-radius:4px;height:8px;width:160px;display:inline-block;vertical-align:middle"><span style="display:block;height:8px;border-radius:4px;background:#2678d4;width:' + Math.min(100, m.perc_acum) + '%"></span></div> ' + dec(m.perc_acum) + '%</td></tr>'; }), 'Sem plano mensal.');
        var meses = $.map(pm, function (m) { return m.competencia; });
        var ativ = $.grep(d.atividades, function (a) { return a.situacao !== 'CANCELADA'; }).slice(0, 300);
        h += sec('Previsto por atividade (% da atividade no mês)', '') + '<div class="tz-tw"><table class="tz-tbl"><thead><tr><th>EAP</th><th>Atividade</th>' + $.map(meses, function (m) { return '<th>' + mesFmt(m) + '</th>'; }).join('') + '</tr></thead><tbody>' + $.map(ativ, function (a) {
            var mp = {}; $.each(a.plano, function (i, p) { mp[p.competencia] = p.perc; });
            return '<tr><td class="tz-nw">' + esc(a.codigo) + '</td><td>' + esc(a.nome) + '</td>' + $.map(meses, function (m) { return '<td>' + (mp[m] !== undefined ? dec(mp[m], 1) + '%' : '') + '</td>'; }).join('') + '</tr>';
        }).join('') + '</tbody></table></div>';
        return h;
    }

    /* ------------------------------------------------------------------ linha de base */
    function tBase() {
        var d = S.d;
        return sec('Versões da linha de base', '') + tabela(['Versão', 'Orçamento', 'Atividades', 'Valor do orçamento', 'Programado', 'Período', 'Gerada', 'Situação', 'Hash'], $.map(d.linhas_base, function (l) {
            return '<tr><td><b>V' + l.versao + '</b></td><td>V' + l.orc_versao + '</td><td>' + l.atividades_qtd + '</td><td class="tz-nw">' + brl(l.valor_total) + '</td><td class="tz-nw">' + brl(l.valor_programado) + '</td><td class="tz-nw">' + fmtData(l.inicio) + ' a ' + fmtData(l.fim) + '</td><td>' + fmtDH(l.created_at) + '<div class="tz-sub">' + esc(l.usuario || '') + '</div></td><td>' + badge(C.situacoesLinhaBase[l.situacao], l.situacao === 'VIGENTE' ? 'green' : '') + '</td><td><span class="prj-hash">' + esc(String(l.hash_conteudo).substr(0, 16)) + '…</span></td></tr>';
        }), 'Nenhuma linha de base gerada ainda.');
    }

    /* ------------------------------------------------------------------ historico */
    function tHistorico() {
        var d = S.d;
        if (!P('auditar')) return '<div class="tz-sub" style="padding:20px">Sem permissão para ver a trilha de auditoria.</div>';
        return tabela(['Quando', 'Entidade', 'Ação', 'Quem', 'Origem', 'Justificativa'], $.map(d.historico, function (x) { return '<tr><td class="tz-nw">' + fmtDH(x.created_at) + '</td><td>' + esc(x.entidade || '—') + (x.entidade_id ? ' #' + x.entidade_id : '') + '</td><td>' + esc(x.acao) + '</td><td>' + esc(x.usuario || '—') + '</td><td>' + esc(x.origem || '') + '</td><td>' + esc(x.justificativa || '') + '</td></tr>'; }), 'Sem registros.');
    }


    /* ------------------------------------------------------------------ ETAPA 2: restricoes, lookahead e planejamento semanal */
    var COR_RES = {ABERTA: 'orange', ELIMINADA: 'green', CANCELADA: ''};
    var COR_SEM = {RASCUNHO: 'orange', COMPROMETIDA: 'green', ENCERRADA: ''};
    var DIAS = ['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'];
    function addDias(iso, n) { var p = String(iso).split('-'), d = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]) + n); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function ativLabel(a) { return a.codigo + ' — ' + a.nome; }
    function depoisAba(tab) { return function () { return carregar(S.id).then(function () { S.tab = tab; render(); }); }; }

    /* ---------------- restricoes */
    function tRestricoes() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para registrar restrições.</div>';
        var f = S.fRes = S.fRes || {sit: 'ABERTA', tipo: ''};
        var l = $.grep(d.restricoes, function (r) { return (!f.sit || r.situacao === f.sit) && (!f.tipo || r.tipo === f.tipo); });
        var h = sec('Restrições das atividades', can('gerir_restricoes') ? btn('id="exeNovaRes"', 'Nova restrição', 'primary sm', 'fa-ban') : '') + '<div class="tz-fg" id="exeFRes">' + campo({n: 'sit', l: 'Situação', c: 'mid', t: 'select', o: tiposO(C.situacoesRestricao)}, f) + campo({n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposRestricao)}, f) + '</div><div class="tz-ib" style="margin:6px 0">' + btn('id="exeFiltrarRes"', 'Filtrar', 'sm', 'fa-filter') + '</div>';
        return h + tabela(['Atividade', 'Tipo', 'Descrição', 'Bloqueia', 'Prazo', 'Responsável', 'Situação', ''], $.map(l, function (r) {
            var a = sel1(d.atividades, r.atividade_id), vencida = r.situacao === 'ABERTA' && r.prazo && r.prazo < new Date().toISOString().slice(0, 10);
            var ac = (r.situacao === 'ABERTA' && can('gerir_restricoes')) ? btn('data-resac="eliminar:' + r.id + '"', 'Eliminar', 'primary sm') + ' ' + btn('data-resac="cancelar:' + r.id + '"', 'Cancelar') : '';
            return '<tr><td>' + (a ? esc(ativLabel(a)) : '—') + '</td><td>' + esc(C.tiposRestricao[r.tipo] || r.tipo) + '</td><td>' + esc(r.descricao) + (r.tratativa ? '<div class="tz-sub">' + esc(r.tratativa) + '</div>' : '') + '</td><td>' + (r.bloqueadora == 1 ? badge('sim', 'red') : badge('não', '')) + '</td><td class="tz-nw">' + fmtData(r.prazo) + (vencida ? ' ' + badge('vencida', 'red') : '') + '</td><td>' + esc(r.responsavel || '—') + '</td><td>' + badge(C.situacoesRestricao[r.situacao], COR_RES[r.situacao]) + '</td><td class="tz-ib">' + ac + '</td></tr>';
        }), 'Nenhuma restrição para o filtro.');
    }
    $(document).on('click', '#exeFiltrarRes', function () { var $f = $('#exeFRes'); S.fRes = {sit: $f.find('[name=sit]').val(), tipo: $f.find('[name=tipo]').val()}; refaz(); });
    function formRestricao(aid) {
        var d = S.d, ats = $.map($.grep(d.atividades, function (a) { return a.situacao !== 'CANCELADA' && a.situacao !== 'CONCLUIDA'; }), function (a) { return {id: a.id, nome: ativLabel(a)}; });
        var us = $.map(d.usuarios, function (u) { return {id: u.id, nome: u.name}; });
        formModal('Nova restrição', [{n: 'atividade_id', l: 'Atividade', c: 'full', t: 'select', o: ats}, {n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposRestricao)}, {n: 'prazo', l: 'Prazo para eliminar', c: 'mid', t: 'date'}, {n: 'responsavel_id', l: 'Responsável', c: 'mid', t: 'select', o: us}, {n: 'bloqueadora', l: 'Impacto', c: 'mid', t: 'check', txt: 'Bloqueia a atividade (não entra no plano semanal)', v: 1}, {n: 'descricao', l: 'Descrição da restrição', c: 'full', t: 'textarea', rows: 3}],
            {atividade_id: aid || ''}, function (x) { return req('POST', eu(S.id, '/restricoes'), x); }, {ok: 'Registrar', depois: depoisAba('restricoes')});
    }
    $(document).on('click', '#exeNovaRes', function () { formRestricao(null); });
    $(document).on('click', '[data-novares]', function () { formRestricao($(this).data('novares')); });
    $(document).on('click', '[data-resac]', function () {
        var p = String($(this).data('resac')).split(':'), acao = p[0], r = sel1(S.d.restricoes, Number(p[1])); if (!r) return;
        pedirTexto(acao === 'eliminar' ? 'Eliminar restrição' : 'Cancelar restrição', acao === 'eliminar' ? 'Como a restrição foi eliminada (evidência da tratativa)' : 'Justificativa do cancelamento', 10).then(function (t) {
            if (!t) return;
            req('POST', eu(S.id, '/restricoes/' + r.id + '/acao'), {acao: acao, versao: r.versao, tratativa: t, justificativa: t}).then(function (x) { ok(x.message); return depoisAba('restricoes')(); }, function (xhr) { erro(xhr); });
        });
    });

    /* ---------------- lookahead */
    function tLookahead() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para ver o lookahead.</div>';
        var l = d.lookahead, grupos = {}, ordem = [];
        $.each(l, function (i, x) { if (!grupos[x.semana]) { grupos[x.semana] = []; ordem.push(x.semana); } grupos[x.semana].push(x); });
        var h = sec('Lookahead — próximas ' + (d.lookahead_semanas || 6) + ' semanas', '') + '<div class="tz-sub" style="margin-bottom:8px">Atividades que começam ou estão em curso, agrupadas pela semana de início. "Pronta" = liberada e sem restrição bloqueadora aberta.</div>';
        if (!l.length) return h + '<div class="tz-sub" style="padding:14px">Nenhuma atividade no horizonte.</div>';
        return h + $.map(ordem, function (sm) {
            return '<div class="tz-sub" style="margin:10px 0 4px"><b>Semana de ' + fmtData(sm) + '</b></div>' + tabela(['Atividade', 'Início', 'Fim', 'Situação', 'Restrições', 'Prontidão', ''], $.map(grupos[sm], function (x) {
                return '<tr><td>' + esc(x.codigo) + ' — ' + esc(x.nome) + '</td><td class="tz-nw">' + fmtData(x.inicio) + '</td><td class="tz-nw">' + fmtData(x.fim) + '</td><td>' + badge(C.situacoesAtividade[x.situacao], COR_AT[x.situacao]) + '</td><td>' + (x.restricoes_abertas ? badge(x.restricoes_abertas + ' aberta(s)' + (x.bloqueios ? ', ' + x.bloqueios + ' bloqueia' : ''), x.bloqueios ? 'red' : 'orange') : '—') + '</td><td>' + (x.pronta ? badge('Pronta', 'green') : badge(x.situacao === 'PLANEJADA' ? 'Aguarda liberação' : 'Bloqueada', 'orange')) + (x.atrasada ? ' ' + badge('início atrasado', 'red') : '') + '</td><td class="tz-ib">' + (can('gerir_restricoes') ? btn('data-novares="' + x.atividade_id + '"', 'Restrição') : '') + '</td></tr>';
            }), '');
        }).join('');
    }

    /* ---------------- plano semanal */
    function semSel() { var d = S.d; return sel1(d.semanas, S.semId) || d.semanas[0]; }
    function tSemanal() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para planejar a semana.</div>';
        var s = semSel();
        var h = sec('Plano semanal', can('planejar_semana') ? btn('id="exeNovaSem"', 'Nova semana', 'primary sm', 'fa-calendar-plus') : '');
        h += '<div style="margin-bottom:10px">' + $.map(d.semanas, function (x) { return '<button type="button" class="tz-chip' + (s && x.id == s.id ? ' on' : '') + '" data-sem="' + x.id + '">' + fmtData(x.inicio) + ' ' + (x.situacao === 'RASCUNHO' ? '✎' : (x.situacao === 'COMPROMETIDA' ? '✔' : '■')) + '</button> '; }).join('') + '</div>';
        if (!s) return h + '<div class="tz-sub" style="padding:14px">Nenhuma semana planejada.</div>';
        var ed = s.situacao === 'RASCUNHO';
        h += '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-bottom:10px"><div><span>Período</span><b style="font-size:13px">' + fmtData(s.inicio) + ' a ' + fmtData(s.fim) + '</b></div><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesSemana[s.situacao], COR_SEM[s.situacao]) + '</b></div><div><span>Atividades comprometidas</span><b>' + s.itens_qtd + '</b></div><div><span>Comprometida por</span><b style="font-size:13px">' + esc(s.comprometida_por || '—') + '</b>' + (s.hash_conteudo ? '<small class="tz-sub">hash ' + esc(String(s.hash_conteudo).substr(0, 12)) + '…</small>' : '') + '</div></div>';
        var ac = '';
        if (ed && can('planejar_semana')) ac += btn('id="exeAddItem"', 'Adicionar atividade', 'primary sm', 'fa-plus') + ' ' + btn('data-semacao="excluir"', 'Excluir semana', 'danger sm');
        if (ed && can('comprometer_semana')) ac += ' ' + btn('data-semacao="comprometer"', 'Comprometer semana', 'success sm', 'fa-check');
        if (s.situacao === 'COMPROMETIDA' && can('comprometer_semana')) ac += btn('data-semacao="encerrar"', 'Encerrar semana', 'sm');
        h += '<div class="tz-ib" style="margin-bottom:8px">' + ac + '</div>';
        var cab = ['Atividade'].concat($.map(DIAS, function (n, i) { return n + ' ' + addDias(s.inicio, i).substr(8, 2); })).concat(['Total', 'Restrição', '']);
        h += tabela(cab, $.map(s.itens, function (it) {
            var a = sel1(d.atividades, it.atividade_id); if (!a) return '';
            var cels = $.map(DIAS, function (n, i) { var q = it.dias[addDias(s.inicio, i)]; return '<td class="tz-nw">' + (q ? q4(q) : '') + '</td>'; }).join('');
            return '<tr><td>' + esc(ativLabel(a)) + ' <span class="tz-sub">' + esc(a.und === '%' ? '%' : a.und) + '</span></td>' + cels + '<td class="tz-nw"><b>' + q4(it.total) + '</b></td><td>' + (a.bloqueios ? badge('bloqueada', 'red') : '—') + '</td><td class="tz-ib">' + (ed && can('planejar_semana') ? btn('data-edtitem="' + it.atividade_id + '"', 'Editar') + ' ' + btn('data-rmitem="' + it.atividade_id + '"', 'Retirar') : '') + '</td></tr>';
        }), 'Nenhuma atividade comprometida nesta semana.');
        return h;
    }
    $(document).on('click', '[data-sem]', function () { S.semId = Number($(this).data('sem')); refaz(); });
    $(document).on('click', '#exeNovaSem', function () {
        var d = S.d, prox = d.semanas.length ? addDias(d.semanas[0].inicio, 7) : new Date().toISOString().slice(0, 10);
        formModal('Nova semana', [{n: 'inicio', l: 'Qualquer data da semana (usa a segunda-feira)', c: 'mid', t: 'date'}], {inicio: prox}, function (x) { return req('POST', eu(S.id, '/semanas'), x); }, {sm: true, ok: 'Criar', depois: function () { return carregar(S.id).then(function () { S.tab = 'semanal'; S.semId = S.d.semanas.length ? S.d.semanas[0].id : null; render(); }); }});
    });
    function formItem(aid) {
        var d = S.d, s = semSel(); if (!s) return;
        var it = aid ? $.grep(s.itens, function (x) { return x.atividade_id == aid; })[0] : null;
        var ats = $.map($.grep(d.atividades, function (a) { return (a.situacao === 'LIBERADA' || a.situacao === 'EM_EXECUCAO') && !a.bloqueios; }), function (a) { return {id: a.id, nome: ativLabel(a) + ' (' + (a.und === '%' ? '100%' : q4(a.qtd_prevista) + ' ' + a.und) + ')'}; });
        var campos = [{n: 'atividade_id', l: 'Atividade (liberada e sem restrição bloqueadora)', c: 'full', t: 'select', o: ats, vazio: !aid, ro: !!aid}];
        $.each(DIAS, function (i, n) { campos.push({n: 'd' + i, l: n + ' ' + fmtData(addDias(s.inicio, i)).substr(0, 5), c: 'code', t: 'num'}); });
        var v = {atividade_id: aid || ''}; if (it) $.each(DIAS, function (i) { var q = it.dias[addDias(s.inicio, i)]; if (q) v['d' + i] = q4(q); });
        var m = formModal(aid ? 'Compromissos da atividade' : 'Adicionar atividade à semana', campos, v, function (x) { if (aid) x.atividade_id = aid; x.versao = s.versao; return req('POST', eu(S.id, '/semanas/' + s.id + '/itens'), x); }, {ok: 'Salvar', aviso: 'Informe a quantidade comprometida por dia. A soma de todas as semanas não pode passar da quantidade prevista da atividade.', depois: depoisAba('semanal')});
    }
    $(document).on('click', '#exeAddItem', function () { formItem(null); });
    $(document).on('click', '[data-edtitem]', function () { formItem($(this).data('edtitem')); });
    $(document).on('click', '[data-rmitem]', function () {
        var s = semSel(), aid = $(this).data('rmitem'); var x = {atividade_id: aid, versao: s.versao};
        confirmar('Retirar atividade', 'Retira os compromissos desta atividade na semana?', 'Retirar').then(function (r) { if (r) req('POST', eu(S.id, '/semanas/' + s.id + '/itens'), x).then(function (z) { ok(z.message); return depoisAba('semanal')(); }, function (xhr) { erro(xhr); }); });
    });
    $(document).on('click', '[data-semacao]', function () {
        var s = semSel(), acao = String($(this).data('semacao'));
        var go = function (j) { return req('POST', eu(S.id, '/semanas/' + s.id + '/acao'), {acao: acao, versao: s.versao, justificativa: j || ''}).then(function (r) { ok(r.message); return depoisAba('semanal')(); }, function (xhr) { erro(xhr); }); };
        var txt = {comprometer: ['Comprometer semana', 'Congela os compromissos da semana. Atividades sem liberação ou com restrição bloqueadora impedem a operação.', 'Comprometer'], excluir: ['Excluir semana', 'Exclui a semana em elaboração e seus compromissos?', 'Excluir'], encerrar: ['Encerrar semana', 'Encerra a semana comprometida (já terminada)?', 'Encerrar']}[acao];
        confirmar(txt[0], txt[1], txt[2]).then(function (r) { if (r) go(''); });
    });


    /* ------------------------------------------------------------------ ETAPA 3: equipes, equipamentos e alocacoes */
    var COR_AL = {ATIVA: 'green', ENCERRADA: '', CANCELADA: 'red'};
    function fornNome(cod) {
        var n = null; $.each((S.d.equipes || []).concat(S.d.equipamentos || []), function (i, x) { if (String(x.fornecedor_cli) === String(cod) && x.fornecedor_nome) n = x.fornecedor_nome; });
        return n || ('Cód. ' + cod);
    }
    function contratosO(cli) { return $.map($.grep(S.d.contratos_ativos, function (c) { return !cli || String(c.fornecedor_cli) === String(cli); }), function (c) { return {id: c.id, nome: c.numero + ' — ' + c.fornecedor_nome}; }); }

    /* ---------------- equipes */
    function tEquipes() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para organizar equipes.</div>';
        var h = sec('Equipes da obra', can('gerir_equipes') ? btn('id="exeNovaEq"', 'Nova equipe', 'primary sm', 'fa-users') : '');
        return h + tabela(['Equipe', 'Tipo', 'Fornecedor / contrato', 'Efetivo', 'Encarregado', 'Alocações', 'Situação', ''], $.map(d.equipes, function (e) {
            var ct = e.contrato_id ? sel1(d.contratos_ativos, e.contrato_id) : null;
            var ac = '';
            if (can('gerir_equipes')) ac += btn('data-eqed="' + e.id + '"', 'Editar') + ' ' + (e.ativa == 1 ? btn('data-ativ="equipe:' + e.id + ':desativar"', 'Desativar') : btn('data-ativ="equipe:' + e.id + ':reativar"', 'Reativar'));
            return '<tr><td><b>' + esc(e.nome) + '</b><div class="tz-sub">' + esc(e.especialidade || '') + ((e.funcionarios || []).length ? ' · ' + e.funcionarios.length + ' funcionário(s) cadastrado(s)' : '') + '</div></td><td>' + esc(C.tiposEquipe[e.tipo]) + '</td><td>' + (e.fornecedor_nome ? esc(e.fornecedor_nome) : '—') + (ct ? '<div class="tz-sub">' + esc(ct.numero) + '</div>' : '') + '</td><td>' + e.efetivo + '</td><td>' + esc(e.encarregado || '—') + '</td><td>' + e.alocacoes_ativas + '</td><td>' + badge(e.ativa == 1 ? 'Ativa' : 'Inativa', e.ativa == 1 ? 'green' : '') + '</td><td class="tz-ib">' + ac + '</td></tr>';
        }), 'Nenhuma equipe cadastrada.');
    }
    function formEquipe(e) {
        var d = S.d, us = $.map(d.usuarios, function (u) { return {id: u.id, nome: u.name}; });
        var campos = [{n: 'nome', l: 'Nome da equipe', c: 'mid', t: 'text'}, {n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposEquipe), vazio: false}, {n: 'efetivo', l: 'Efetivo (pessoas)', c: 'code', t: 'num'}, {n: 'especialidade', l: 'Especialidade', c: 'mid', t: 'text'}, {n: 'encarregado_id', l: 'Encarregado', c: 'mid', t: 'select', o: us}, {n: 'fornecedor_cli', l: 'Fornecedor (equipe terceirizada)', c: 'full', t: 'text'}, {n: 'contrato_id', l: 'Contrato ativo (opcional)', c: 'mid', t: 'select', o: contratosO(null)}, {n: 'funcionarios', l: 'Funcionários próprios (opcional)', c: 'full', t: 'select', o: $.map(d.funcionarios, function (f) { return {id: f.Cod, nome: f.nome}; })}, {n: 'observacao', l: 'Observação', c: 'full', t: 'textarea', rows: 2}];
        var v = e ? $.extend({}, e, {funcionarios: ((e.funcionarios || [])[0] || {}).cod || ''}) : {tipo: 'PROPRIA'};
        var m = formModal(e ? 'Equipe — ' + e.nome : 'Nova equipe', campos, v, function (x) {
            x.funcionarios = x.funcionarios ? [x.funcionarios] : []; if (e) x.versao = e.versao;
            return req('POST', eu(S.id, '/equipes' + (e ? '/' + e.id : '')), x);
        }, {ok: 'Salvar', busca: true, depois: depoisAba('equipes')});
    }
    $(document).on('click', '#exeNovaEq', function () { formEquipe(null); });
    $(document).on('click', '[data-eqed]', function () { formEquipe(sel1(S.d.equipes, $(this).data('eqed'))); });

    /* ---------------- equipamentos */
    function tEquipamentos() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para organizar equipamentos.</div>';
        var h = sec('Equipamentos', can('gerir_equipamentos') ? btn('id="exeNovoEqp"', 'Novo equipamento', 'primary sm', 'fa-truck-monster') : '');
        h += tabela(['Equipamento', 'Posse', 'Fornecedor / contrato', 'Diária', 'Alocações', 'Situação', ''], $.map(d.equipamentos, function (q) {
            var ac = '';
            if (can('gerir_equipamentos')) ac += btn('data-eqped="' + q.id + '"', 'Editar') + ' ' + btn('data-indisp="' + q.id + '"', 'Indisponibilidade') + ' ' + (q.ativo == 1 ? btn('data-ativ="equipamento:' + q.id + ':desativar"', 'Desativar') : btn('data-ativ="equipamento:' + q.id + ':reativar"', 'Reativar'));
            return '<tr><td><b>' + esc(q.nome) + '</b><div class="tz-sub">' + esc(q.codigo || '') + '</div></td><td>' + esc(C.posses[q.posse]) + '</td><td>' + (q.fornecedor_nome ? esc(q.fornecedor_nome) : '—') + '</td><td class="tz-nw">' + (q.custo_diario !== null ? brl(q.custo_diario) : '—') + '</td><td>' + q.alocacoes_ativas + '</td><td>' + (q.ativo == 1 ? (q.indisponivel_hoje ? badge('Indisponível', 'red') : badge('Operacional', 'green')) : badge('Inativo', '')) + '</td><td class="tz-ib">' + ac + '</td></tr>';
        }), 'Nenhum equipamento cadastrado.');
        h += sec('Indisponibilidades', '') + tabela(['Equipamento', 'Tipo', 'Início', 'Fim', 'Motivo', 'Registrada por', ''], $.map(d.indisponibilidades, function (i) {
            var q = sel1(d.equipamentos, i.equipamento_id);
            return '<tr><td>' + esc(q ? q.nome : '—') + '</td><td>' + esc(C.tiposIndisp[i.tipo]) + '</td><td class="tz-nw">' + fmtData(i.inicio) + '</td><td class="tz-nw">' + (i.fim ? fmtData(i.fim) : badge('em aberto', 'orange')) + '</td><td>' + esc(i.motivo) + '</td><td>' + esc(i.criada_por || '—') + '</td><td class="tz-ib">' + (!i.fim && can('gerir_equipamentos') ? btn('data-indfim="' + i.id + '"', 'Encerrar') : '') + '</td></tr>';
        }), 'Nenhuma indisponibilidade registrada.');
        return h;
    }
    function formEquipamento(q) {
        var d = S.d;
        formModal(q ? 'Equipamento — ' + q.nome : 'Novo equipamento', [{n: 'nome', l: 'Nome', c: 'mid', t: 'text'}, {n: 'codigo', l: 'Patrimônio / tag', c: 'code', t: 'text'}, {n: 'posse', l: 'Posse', c: 'code', t: 'select', o: tiposO(C.posses), vazio: false}, {n: 'fornecedor_cli', l: 'Fornecedor (locador, se locado)', c: 'full', t: 'text'}, {n: 'contrato_id', l: 'Contrato ativo (opcional)', c: 'mid', t: 'select', o: contratosO(null)}, {n: 'custo_diario', l: 'Custo diário (R$)', c: 'mid', t: 'money'}, {n: 'observacao', l: 'Observação', c: 'full', t: 'textarea', rows: 2}],
            q || {posse: 'PROPRIO'}, function (x) { if (q) x.versao = q.versao; return req('POST', eu(S.id, '/equipamentos' + (q ? '/' + q.id : '')), x); }, {ok: 'Salvar', busca: true, depois: depoisAba('equipamentos')});
    }
    $(document).on('click', '#exeNovoEqp', function () { formEquipamento(null); });
    $(document).on('click', '[data-eqped]', function () { formEquipamento(sel1(S.d.equipamentos, $(this).data('eqped'))); });
    $(document).on('click', '[data-indisp]', function () {
        var q = sel1(S.d.equipamentos, $(this).data('indisp'));
        formModal('Indisponibilidade — ' + q.nome, [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposIndisp), vazio: false}, {n: 'inicio', l: 'Início', c: 'mid', t: 'date'}, {n: 'fim', l: 'Fim previsto (opcional)', c: 'mid', t: 'date'}, {n: 'motivo', l: 'Motivo', c: 'full', t: 'textarea', rows: 2}], {inicio: new Date().toISOString().slice(0, 10)}, function (x) { return req('POST', eu(S.id, '/equipamentos/' + q.id + '/indisponibilidades'), x); }, {sm: true, ok: 'Registrar', aviso: 'Alocações ativas que se sobrepõem a este período ficam sinalizadas como conflito.', depois: depoisAba('equipamentos')});
    });
    $(document).on('click', '[data-indfim]', function () {
        var id = $(this).data('indfim');
        formModal('Encerrar indisponibilidade', [{n: 'fim', l: 'Data de fim', c: 'mid', t: 'date'}], {fim: new Date().toISOString().slice(0, 10)}, function (x) { return req('POST', eu(S.id, '/indisponibilidades/' + id + '/encerrar'), x); }, {sm: true, ok: 'Encerrar', depois: depoisAba('equipamentos')});
    });
    $(document).on('click', '[data-ativ]', function () {
        var p = String($(this).data('ativ')).split(':'), tipo = p[0], id = p[1], acao = p[2];
        var go = function (j) { return req('POST', eu(S.id, '/recursos/' + tipo + '/' + id + '/ativacao'), {acao: acao, justificativa: j || ''}).then(function (r) { ok(r.message); return depoisAba(tipo === 'equipe' ? 'equipes' : 'equipamentos')(); }, function (xhr) { erro(xhr); }); };
        if (acao === 'desativar') pedirTexto('Desativar', 'Justificativa', 10).then(function (j) { if (j) go(j); }); else go('');
    });

    /* ---------------- alocacoes */
    function tAlocacoes() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para alocar recursos.</div>';
        var f = S.fAl = S.fAl || {sit: 'ATIVA'};
        var l = $.grep(d.alocacoes, function (a) { return !f.sit || a.situacao === f.sit; });
        var h = sec('Alocação de equipes e equipamentos', can('alocar_recursos') ? btn('id="exeNovaAl"', 'Nova alocação', 'primary sm', 'fa-people-carry') : '') + '<div class="tz-fg" id="exeFAl">' + campo({n: 'sit', l: 'Situação', c: 'mid', t: 'select', o: tiposO(C.situacoesAlocacao)}, f) + '</div><div class="tz-ib" style="margin:6px 0">' + btn('id="exeFiltrarAl"', 'Filtrar', 'sm', 'fa-filter') + '</div>';
        return h + tabela(['Atividade', 'Recurso', 'Período', 'Qtd', 'Horas/dia', 'Jornada', 'Situação', ''], $.map(l, function (a) {
            var at = sel1(d.atividades, a.atividade_id), rc = a.recurso === 'EQUIPE' ? sel1(d.equipes, a.equipe_id) : sel1(d.equipamentos, a.equipamento_id);
            var ac = a.situacao === 'ATIVA' && can('alocar_recursos') ? btn('data-alac="encerrar:' + a.id + '"', 'Encerrar') + ' ' + btn('data-alac="cancelar:' + a.id + '"', 'Cancelar', 'danger sm') : '';
            return '<tr><td>' + (at ? esc(ativLabel(at)) : '—') + '</td><td>' + esc(a.recurso === 'EQUIPE' ? 'Equipe' : 'Equip.') + ': ' + esc(rc ? rc.nome : '—') + '</td><td class="tz-nw">' + fmtData(a.inicio) + ' a ' + fmtData(a.fim) + '</td><td>' + a.quantidade + '</td><td>' + dec(a.horas_dia, 1) + '</td><td>' + esc(a.jornada || '—') + '</td><td>' + badge(C.situacoesAlocacao[a.situacao], COR_AL[a.situacao]) + (a.conflito ? ' ' + badge('indisponível no período', 'red') : '') + '</td><td class="tz-ib">' + ac + '</td></tr>';
        }), 'Nenhuma alocação para o filtro.');
    }
    $(document).on('click', '#exeFiltrarAl', function () { S.fAl = {sit: $('#exeFAl').find('[name=sit]').val()}; refaz(); });
    $(document).on('click', '#exeNovaAl', function () {
        var d = S.d, ats = $.map($.grep(d.atividades, function (a) { return a.situacao === 'LIBERADA' || a.situacao === 'EM_EXECUCAO'; }), function (a) { return {id: a.id, nome: ativLabel(a)}; });
        var eqs = $.map($.grep(d.equipes, function (e) { return e.ativa == 1; }), function (e) { return {id: e.id, nome: e.nome + ' (efetivo ' + e.efetivo + ')'}; });
        var qps = $.map($.grep(d.equipamentos, function (q) { return q.ativo == 1; }), function (q) { return {id: q.id, nome: q.nome}; });
        formModal('Nova alocação', [{n: 'atividade_id', l: 'Atividade (liberada)', c: 'full', t: 'select', o: ats}, {n: 'recurso', l: 'Recurso', c: 'mid', t: 'select', o: [{id: 'EQUIPE', nome: 'Equipe'}, {id: 'EQUIPAMENTO', nome: 'Equipamento'}], vazio: false}, {n: 'equipe_id', l: 'Equipe', c: 'mid', t: 'select', o: eqs}, {n: 'equipamento_id', l: 'Equipamento', c: 'mid', t: 'select', o: qps}, {n: 'quantidade', l: 'Pessoas (equipe)', c: 'code', t: 'num'}, {n: 'inicio', l: 'Início', c: 'code', t: 'date'}, {n: 'fim', l: 'Fim', c: 'code', t: 'date'}, {n: 'horas_dia', l: 'Horas/dia', c: 'code', t: 'num'}, {n: 'jornada', l: 'Jornada (ex.: 07:30–17:30)', c: 'mid', t: 'text'}],
            {recurso: 'EQUIPE', horas_dia: '8'}, function (x) { return req('POST', eu(S.id, '/alocacoes'), x); }, {ok: 'Alocar', aviso: 'A equipe não pode passar do efetivo no período; o equipamento não pode estar indisponível nem alocado em outra atividade.', depois: depoisAba('alocacoes')});
    });
    $(document).on('click', '[data-alac]', function () {
        var p = String($(this).data('alac')).split(':'), acao = p[0], a = sel1(S.d.alocacoes, Number(p[1])); if (!a) return;
        var go = function (j) { return req('POST', eu(S.id, '/alocacoes/' + a.id + '/acao'), {acao: acao, versao: a.versao, justificativa: j || ''}).then(function (r) { ok(r.message); return depoisAba('alocacoes')(); }, function (xhr) { erro(xhr); }); };
        if (acao === 'cancelar') pedirTexto('Cancelar alocação', 'Justificativa', 10).then(function (j) { if (j) go(j); }); else confirmar('Encerrar alocação', 'Encerra a alocação com fim efetivo hoje (ou o fim previsto, se anterior)?', 'Encerrar').then(function (r) { if (r) go(''); });
    });


    /* ------------------------------------------------------------------ ETAPA 4: diario de obra e apontamentos */
    var COR_DI = {RASCUNHO: 'orange', ENVIADO: 'blue', CONFERIDO: 'blue', APROVADO: 'green'};
    function diSel() { var d = S.d; return sel1(d.diarios, S.diId) || d.diarios[0]; }
    function dataLonga(iso) { return fmtData(iso); }
    function tDiario() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para elaborar o diário de obra.</div>';
        var g = diSel(), k = d.kpis;
        var h = sec('Diário de obra', can('elaborar_diario') ? btn('id="exeNovoDia"', 'Novo diário', 'primary sm', 'fa-book') : '');
        h += '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-bottom:10px"><div><span>Avanço físico (aprovado)</span><b>' + (k.avanco_fisico === null ? '—' : dec(k.avanco_fisico) + '%') + '</b><small class="tz-sub">somente de diários aprovados</small></div><div><span>Diários</span><b style="font-size:13px">' + k.diarios_rascunho + ' em elaboração · ' + k.diarios_enviados + ' enviados · ' + k.diarios_conferidos + ' conferidos · ' + k.diarios_aprovados + ' aprovados</b></div><div><span>Horas apontadas (aprovadas)</span><b>' + dec(k.horas_apontadas, 1) + '</b></div><div><span>Apontamentos aprovados</span><b>' + k.apontamentos_aprovados + '</b></div></div>';
        h += '<div style="margin-bottom:10px">' + $.map(d.diarios, function (x) { return '<button type="button" class="tz-chip' + (g && x.id == g.id ? ' on' : '') + '" data-dia="' + x.id + '">' + dataLonga(x.data) + ' ' + ({RASCUNHO: '✎', ENVIADO: '➤', CONFERIDO: '☑', APROVADO: '✔'})[x.situacao] + '</button> '; }).join('') + '</div>';
        if (!g) return h + '<div class="tz-sub" style="padding:14px">Nenhum diário elaborado.</div>';
        var ed = g.situacao === 'RASCUNHO' && can('elaborar_diario');
        h += '<div class="tz-mini" style="grid-template-columns:repeat(5,1fr);margin-bottom:8px"><div><span>Data</span><b style="font-size:13px">' + dataLonga(g.data) + '</b></div><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesDiario[g.situacao], COR_DI[g.situacao]) + (g.devolucoes > 0 ? ' <small class="tz-sub">' + g.devolucoes + ' devolução(ões)</small>' : '') + '</b></div><div><span>Clima</span><b style="font-size:13px">' + esc(C.climas[g.clima_manha] || '—') + ' / ' + esc(C.climas[g.clima_tarde] || '—') + (g.temperatura !== null ? ' · ' + dec(g.temperatura, 1) + '°C' : '') + '</b></div><div><span>Efetivo</span><b style="font-size:13px">' + g.efetivo_proprio + ' próprio · ' + g.efetivo_terceiros + ' terceiros · ' + g.equipamentos_ativos + ' equip.</b></div><div><span>Horas improdutivas</span><b>' + dec(g.horas_improdutivas, 1) + '</b></div></div>';
        h += '<div class="tz-sub" style="margin-bottom:8px">Elaborado por <b>' + esc(g.elaborado_por || '—') + '</b>' + (g.enviado_em ? ' · enviado ' + fmtDH(g.enviado_em) : '') + (g.conferido_por ? ' · conferido por <b>' + esc(g.conferido_por) + '</b> ' + fmtDH(g.conferido_em) : '') + (g.aprovado_por ? ' · aprovado por <b>' + esc(g.aprovado_por) + '</b> ' + fmtDH(g.aprovado_em) : '') + (g.hash_conteudo ? ' · hash <span class="prj-hash">' + esc(String(g.hash_conteudo).substr(0, 16)) + '…</span>' : '') + '</div>';
        var ac = '';
        if (ed) ac += btn('id="exeDiaCab"', 'Cabeçalho', 'sm', 'fa-edit') + ' ' + btn('id="exeDiaAp"', 'Apontamento', 'primary sm', 'fa-plus') + ' ' + btn('id="exeDiaVis"', 'Visita', 'sm', 'fa-user-friends') + ' ' + btn('id="exeDiaOc"', 'Ocorrência', 'sm', 'fa-exclamation-triangle') + ' ' + btn('data-diacao="enviar"', 'Enviar para conferência', 'success sm', 'fa-paper-plane') + ' ' + btn('data-diacao="excluir"', 'Excluir', 'danger sm');
        if (g.situacao === 'ENVIADO' && can('conferir_diario')) ac += btn('data-diacao="conferir"', 'Conferir', 'primary sm', 'fa-check') + ' ' + btn('data-diacao="devolver"', 'Devolver', 'sm');
        if (g.situacao === 'CONFERIDO' && can('aprovar_diario')) ac += btn('data-diacao="aprovar"', 'Aprovar', 'success sm', 'fa-check-double') + ' ' + btn('data-diacao="devolver"', 'Devolver', 'sm');
        h += '<div class="tz-ib" style="margin-bottom:8px">' + ac + '</div>';
        if (g.resumo) h += '<div class="tz-alert" style="margin-bottom:8px"><b>Serviços executados:</b> ' + esc(g.resumo) + (g.observacoes ? '<br><b>Observações:</b> ' + esc(g.observacoes) : '') + '</div>';
        h += sec('Apontamentos', '') + tabela(['Atividade', 'Quantidade', 'Horas', 'Equipe / equipamento', 'Local', 'Situação', ''], $.map(g.apontamentos, function (a) {
            var at = sel1(d.atividades, a.atividade_id), eq = a.equipe_id ? sel1(d.equipes, a.equipe_id) : null, qp = a.equipamento_id ? sel1(d.equipamentos, a.equipamento_id) : null;
            return '<tr><td>' + (at ? esc(ativLabel(at)) : '—') + '</td><td class="tz-nw">' + q4(a.quantidade) + ' ' + esc(at ? at.und : '') + (a.excedente_qtd > 0 ? ' ' + badge('+' + q4(a.excedente_qtd) + ' acima', 'red') : '') + (a.excedente_pct !== null && a.excedente_pct !== undefined ? '<div class="tz-sub">autorizado ' + dec(a.excedente_pct) + '% por ' + esc(a.excedente_autorizado_por || '') + '</div>' : '') + (a.justificativa_excedente ? '<div class="tz-sub">' + esc(a.justificativa_excedente) + '</div>' : '') + '</td><td>' + dec(a.horas, 1) + '</td><td>' + esc([eq ? eq.nome : '', qp ? qp.nome : ''].filter(Boolean).join(' · ') || '—') + '</td><td>' + esc(a.local_descricao || '—') + '</td><td>' + badge(({RASCUNHO: 'Rascunho', ENVIADO: 'Enviado', APROVADO: 'Aprovado'})[a.situacao], COR_DI[a.situacao]) + '</td><td class="tz-ib">' + (ed ? btn('data-apedit="' + a.id + '"', 'Editar') + ' ' + btn('data-diarem="apontamento:' + a.id + '"', 'Remover') : '') + '</td></tr>';
        }), 'Nenhum apontamento neste diário.');
        h += sec('Visitas', '') + tabela(['Visitante', 'Empresa', 'Finalidade', 'Entrada', 'Saída', ''], $.map(g.visitas, function (v) { return '<tr><td>' + esc(v.nome) + '</td><td>' + esc(v.empresa || '—') + '</td><td>' + esc(v.finalidade || '—') + '</td><td>' + esc(v.entrada || '—') + '</td><td>' + esc(v.saida || '—') + '</td><td class="tz-ib">' + (ed ? btn('data-diarem="visita:' + v.id + '"', 'Remover') : '') + '</td></tr>'; }), 'Sem visitas.');
        h += sec('Ocorrências', '') + tabela(['Tipo', 'Descrição', 'Atividade', 'Horas improdutivas', ''], $.map(g.ocorrencias, function (o) { var at = o.atividade_id ? sel1(d.atividades, o.atividade_id) : null; return '<tr><td>' + esc(C.tiposOcorrencia[o.tipo] || o.tipo) + '</td><td>' + esc(o.descricao) + '</td><td>' + (at ? esc(at.codigo) : '—') + '</td><td>' + dec(o.horas_improdutivas, 1) + '</td><td class="tz-ib">' + (ed ? btn('data-diarem="ocorrencia:' + o.id + '"', 'Remover') : '') + '</td></tr>'; }), 'Sem ocorrências.');
        return h;
    }
    function diDepois() { return carregar(S.id).then(function () { S.tab = 'diario'; render(); }); }
    $(document).on('click', '[data-dia]', function () { S.diId = Number($(this).data('dia')); refaz(); });
    $(document).on('click', '#exeNovoDia', function () {
        formModal('Novo diário de obra', [{n: 'data', l: 'Data do diário', c: 'mid', t: 'date'}], {data: new Date().toISOString().slice(0, 10)}, function (x) { return req('POST', eu(S.id, '/diarios'), x); }, {sm: true, ok: 'Criar', depois: function () { return carregar(S.id).then(function () { S.diId = S.d.diarios.length ? S.d.diarios[0].id : null; S.tab = 'diario'; render(); }); }});
    });
    $(document).on('click', '#exeDiaCab', function () {
        var g = diSel();
        formModal('Diário de ' + dataLonga(g.data), [{n: 'clima_manha', l: 'Clima manhã', c: 'code', t: 'select', o: tiposO(C.climas)}, {n: 'clima_tarde', l: 'Clima tarde', c: 'code', t: 'select', o: tiposO(C.climas)}, {n: 'temperatura', l: 'Temperatura (°C)', c: 'code', t: 'num'}, {n: 'efetivo_proprio', l: 'Efetivo próprio', c: 'code', t: 'num'}, {n: 'efetivo_terceiros', l: 'Terceiros', c: 'code', t: 'num'}, {n: 'equipamentos_ativos', l: 'Equipamentos ativos', c: 'code', t: 'num'}, {n: 'resumo', l: 'Resumo dos serviços executados', c: 'full', t: 'textarea', rows: 4}, {n: 'observacoes', l: 'Observações', c: 'full', t: 'textarea', rows: 3}],
            g, function (x) { x.versao = g.versao; return req('POST', eu(S.id, '/diarios/' + g.id), x); }, {ok: 'Salvar', depois: diDepois});
    });
    function formApontamento(ap) {
        var d = S.d, g = diSel();
        var ats = $.map($.grep(d.atividades, function (a) { return a.situacao === 'LIBERADA' || a.situacao === 'EM_EXECUCAO'; }), function (a) { return {id: a.id, nome: ativLabel(a) + ' — previsto ' + (a.und === '%' ? '100%' : q4(a.qtd_prevista) + ' ' + a.und) + ', executado ' + q4(a.acum_aprovado)}; });
        var eqs = $.map($.grep(d.equipes, function (e) { return e.ativa == 1; }), function (e) { return {id: e.id, nome: e.nome}; }), qps = $.map($.grep(d.equipamentos, function (q) { return q.ativo == 1; }), function (q) { return {id: q.id, nome: q.nome}; });
        formModal(ap ? 'Editar apontamento' : 'Novo apontamento', [{n: 'atividade_id', l: 'Atividade (liberada)', c: 'full', t: 'select', o: ats, ro: !!ap}, {n: 'quantidade', l: 'Quantidade executada no dia', c: 'mid', t: 'num'}, {n: 'horas', l: 'Horas trabalhadas (hh)', c: 'mid', t: 'num'}, {n: 'equipe_id', l: 'Equipe', c: 'mid', t: 'select', o: eqs}, {n: 'equipamento_id', l: 'Equipamento', c: 'mid', t: 'select', o: qps}, {n: 'local_descricao', l: 'Local', c: 'full', t: 'text'}, {n: 'observacao', l: 'Observação', c: 'full', t: 'textarea', rows: 2}, {n: 'justificativa_excedente', l: 'Justificativa (obrigatória se o acumulado passar do previsto)', c: 'full', t: 'textarea', rows: 2}],
            ap ? $.extend({}, ap, {quantidade: q4(ap.quantidade)}) : {}, function (x) { if (ap) { x.apontamento_id = ap.id; x.atividade_id = ap.atividade_id; } return req('POST', eu(S.id, '/diarios/' + g.id + '/apontamentos'), x); }, {ok: 'Salvar', aviso: 'Acima do quantitativo previsto (acumulado) exige justificativa agora e alçada de quem aprovar o diário.', depois: diDepois});
    }
    $(document).on('click', '#exeDiaAp', function () { formApontamento(null); });
    $(document).on('click', '[data-apedit]', function () { var g = diSel(); formApontamento(sel1(g.apontamentos, $(this).data('apedit'))); });
    $(document).on('click', '#exeDiaVis', function () {
        var g = diSel(); formModal('Visita', [{n: 'nome', l: 'Visitante', c: 'mid', t: 'text'}, {n: 'empresa', l: 'Empresa', c: 'mid', t: 'text'}, {n: 'finalidade', l: 'Finalidade', c: 'full', t: 'text'}, {n: 'entrada', l: 'Entrada (HH:MM)', c: 'code', t: 'text'}, {n: 'saida', l: 'Saída (HH:MM)', c: 'code', t: 'text'}], {}, function (x) { return req('POST', eu(S.id, '/diarios/' + g.id + '/visitas'), x); }, {sm: true, ok: 'Registrar', depois: diDepois});
    });
    $(document).on('click', '#exeDiaOc', function () {
        var g = diSel(), ats = $.map(S.d.atividades, function (a) { return {id: a.id, nome: ativLabel(a)}; });
        formModal('Ocorrência', [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposOcorrencia)}, {n: 'horas_improdutivas', l: 'Horas improdutivas', c: 'mid', t: 'num'}, {n: 'atividade_id', l: 'Atividade afetada (opcional)', c: 'full', t: 'select', o: ats}, {n: 'descricao', l: 'Descrição, impacto e ação imediata', c: 'full', t: 'textarea', rows: 3}], {}, function (x) { return req('POST', eu(S.id, '/diarios/' + g.id + '/ocorrencias'), x); }, {ok: 'Registrar', depois: diDepois});
    });
    $(document).on('click', '[data-diarem]', function () {
        var p = String($(this).data('diarem')).split(':'), g = diSel();
        confirmar('Remover', 'Remove este item do diário em elaboração?', 'Remover').then(function (r) { if (r) req('DELETE', eu(S.id, '/diarios/' + g.id + '/' + p[0] + '/' + p[1])).then(function () { return diDepois(); }, function (xhr) { erro(xhr); }); });
    });
    $(document).on('click', '[data-diacao]', function () {
        var acao = String($(this).data('diacao')), g = diSel();
        var go = function (j) { return req('POST', eu(S.id, '/diarios/' + g.id + '/acao'), {acao: acao, versao: g.versao, justificativa: j || '', parecer: j || ''}).then(function (r) { ok(r.message); if (acao === 'excluir') S.diId = null; return diDepois(); }, function (xhr) { erro(xhr); }); };
        var msg = {enviar: ['Enviar diário', 'Envia para conferência? Depois do envio o diário não aceita alterações.', 'Enviar'], conferir: ['Conferir diário', 'Confirma a conferência dos apontamentos?', 'Conferir'], aprovar: ['Aprovar diário', 'Aprova o diário? Os apontamentos viram avanço físico e o diário fica imutável.', 'Aprovar'], excluir: ['Excluir diário', 'Exclui o diário em elaboração e seus itens?', 'Excluir']}[acao];
        if (acao === 'devolver') pedirTexto('Devolver para elaboração', 'Motivo da devolução', 10).then(function (j) { if (j) go(j); });
        else confirmar(msg[0], msg[1], msg[2]).then(function (r) { if (r) go(''); });
    });


    /* ------------------------------------------------------------------ ETAPA 5: avanco fisico, PPC e produtividade */
    function pctTxt(v) { return v === null || v === undefined ? '—' : dec(v) + '%'; }
    function barra(p, cor) { return '<div style="background:#e9eef4;border-radius:4px;height:8px;width:120px;display:inline-block;vertical-align:middle"><span style="display:block;height:8px;border-radius:4px;background:' + (cor || '#2678d4') + ';width:' + Math.max(0, Math.min(100, p || 0)) + '%"></span></div>'; }
    function corDesvio(v) { return v === null || v === undefined ? '' : (v < -0.005 ? 'style="color:#c0392b;font-weight:700"' : (v > 0.005 ? 'style="color:#1e8e3e;font-weight:700"' : '')); }
    function tAvanco() {
        var d = S.d; if (!d.linha_vigente || !d.avanco) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para acompanhar o avanço físico.</div>';
        var a = d.avanco, k = d.kpis;
        var h = sec('Avanço físico (somente apontamentos de diários aprovados)', can('fechar_avanco') ? btn('id="exeFechaAv"', 'Fechar competência', 'primary sm', 'fa-lock') : '');
        h += '<div class="tz-mini" style="grid-template-columns:repeat(5,1fr);margin-bottom:10px"><div><span>Planejado até hoje</span><b>' + pctTxt(a.planejado_pct) + '</b></div><div><span>Realizado</span><b>' + pctTxt(a.realizado_pct) + '</b></div><div><span>Desvio físico</span><b ' + corDesvio(a.desvio_pp) + '>' + (a.desvio_pp > 0 ? '+' : '') + dec(a.desvio_pp) + ' p.p.</b></div><div><span>Atraso estimado</span><b>' + (a.atraso_dias > 0 ? '+' + dec(a.atraso_dias, 1) + ' dias' : 'sem atraso') + '</b></div><div><span>Valor executado</span><b style="font-size:14px">' + brl(a.valor_executado) + '</b><small class="tz-sub">de ' + brl(a.valor_programado) + '</small></div></div>';
        h += sec('Avanço por macroetapa', '') + tabela(['Macroetapa', 'Valor', 'Planejado', 'Realizado', 'Desvio'], $.map(a.macroetapas, function (m) { return '<tr><td>' + esc(m.codigo) + ' — ' + esc(m.nome) + '</td><td class="tz-nw">' + brl(m.valor) + '</td><td>' + barra(m.planejado, '#9fb3c8') + ' ' + dec(m.planejado) + '%</td><td>' + barra(m.realizado) + ' ' + dec(m.realizado) + '%</td><td ' + corDesvio(m.desvio) + '>' + (m.desvio > 0 ? '+' : '') + dec(m.desvio) + ' p.p.</td></tr>'; }), 'Sem macroetapas.');
        h += sec('Planejado × realizado por mês (acumulado)', '') + tabela(['Mês', 'Planejado', 'Realizado', 'Desvio', 'Fechamento'], $.map(d.avanco_mensal, function (m) { return '<tr><td>' + mesFmt(m.competencia) + '</td><td>' + barra(m.planejado_acum, '#9fb3c8') + ' ' + dec(m.planejado_acum) + '%</td><td>' + (m.realizado_acum === null ? '—' : barra(m.realizado_acum) + ' ' + dec(m.realizado_acum) + '%') + '</td><td ' + corDesvio(m.desvio) + '>' + (m.desvio === null ? '—' : (m.desvio > 0 ? '+' : '') + dec(m.desvio) + ' p.p.') + '</td><td>' + (m.fechada ? badge('Fechada V' + m.versao_fechamento, 'green') : '—') + '</td></tr>'; }), 'Sem plano mensal.');
        h += sec('PPC semanal (percentual do plano concluído)', '') + '<div class="tz-sub" style="margin-bottom:6px">Atividade cumprida = executado aprovado na semana ≥ comprometido. Meta mínima sugerida: 80%.</div>' + tabela(['Semana', 'Atividades', 'Cumpridas', 'PPC', 'PPC por quantidade', 'Principais causas'], $.map(d.ppc, function (p) {
            return '<tr><td class="tz-nw">' + fmtData(p.inicio) + ' a ' + fmtData(p.fim) + (p.em_andamento ? ' ' + badge('em andamento', 'orange') : '') + '</td><td>' + p.atividades + '</td><td>' + p.cumpridas + '</td><td><b ' + (p.ppc < 80 ? 'style="color:#c0392b"' : 'style="color:#1e8e3e"') + '>' + dec(p.ppc, 1) + '%</b></td><td>' + dec(p.ppc_qtd, 1) + '%</td><td>' + (p.causas.length ? $.map(p.causas, function (c) { return esc(C.tiposOcorrencia[c.tipo] || c.tipo) + ' (' + c.qtd + ', ' + dec(c.horas, 1) + ' h)'; }).join(' · ') : '—') + '</td></tr>';
        }), 'Nenhuma semana comprometida.');
        h += sec('Fechamentos de avanço (base das medições)', '') + tabela(['Competência', 'Versão', 'Corte', 'Planejado', 'Realizado', 'Valor executado', 'Fechado por', 'Situação', ''], $.map(d.fechamentos, function (f) {
            return '<tr><td>' + mesFmt(f.competencia) + '</td><td>V' + f.versao + '</td><td class="tz-nw">' + fmtData(f.data_corte) + '</td><td>' + dec(f.planejado_pct) + '%</td><td>' + dec(f.realizado_pct) + '%</td><td class="tz-nw">' + brl(f.valor_executado) + '</td><td>' + esc(f.fechado_por || '—') + '<div class="tz-sub">' + fmtDH(f.created_at) + '</div></td><td>' + badge(f.situacao === 'FECHADO' ? 'Fechado' : 'Superado', f.situacao === 'FECHADO' ? 'green' : '') + ' <span class="prj-hash">' + esc(String(f.hash_conteudo).substr(0, 10)) + '…</span></td><td class="tz-ib">' + btn('data-avit="' + f.id + '"', 'Itens') + '</td></tr>';
        }), 'Nenhuma competência fechada.');
        return h;
    }
    $(document).on('click', '#exeFechaAv', function () {
        var d = S.d, hoje = new Date().toISOString().slice(0, 7);
        var opts = $.map($.grep(d.avanco_mensal, function (m) { return m.competencia <= hoje; }), function (m) { return {id: m.competencia, nome: mesFmt(m.competencia) + (m.fechada ? ' (já fechada V' + m.versao_fechamento + ')' : '')}; });
        formModal('Fechar avanço da competência', [{n: 'competencia', l: 'Competência', c: 'mid', t: 'select', o: opts, vazio: false}, {n: 'justificativa', l: 'Justificativa (obrigatória para refazer um fechamento)', c: 'full', t: 'textarea', rows: 2}], {competencia: hoje}, function (x) { return req('POST', eu(S.id, '/avancos'), x); }, {sm: true, ok: 'Fechar', aviso: 'Grava uma fotografia imutável do avanço físico até o fim da competência (ou hoje). Exige todos os diários do mês aprovados.', depois: function () { return carregar(S.id).then(function () { S.tab = 'avanco'; render(); }); }});
    });
    $(document).on('click', '[data-avit]', function () {
        req('GET', eu(S.id, '/avancos/' + $(this).data('avit'))).then(function (r) {
            modal('Fechamento ' + mesFmt(r.avanco.competencia) + ' V' + r.avanco.versao, tabela(['EAP', 'Atividade', 'Previsto', 'Acumulado', '% real', '% plan.', 'Valor executado'], $.map(r.itens, function (i) { return '<tr><td>' + esc(i.codigo) + '</td><td>' + esc(i.nome) + '</td><td>' + q4(i.qtd_prevista) + ' ' + esc(i.und) + '</td><td>' + q4(i.qtd_acumulada) + '</td><td>' + dec(i.perc_realizado) + '%</td><td>' + dec(i.perc_planejado) + '%</td><td class="tz-nw">' + brl(i.valor_executado) + '</td></tr>'; }), ''), {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        }, function (xhr) { erro(xhr); });
    });

    /* ---------------- produtividade */
    function tProdutividade() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para acompanhar a produtividade.</div>';
        var h = sec('Produtividade: meta × realizado (quantidade por hora-homem)', '') + '<div class="tz-sub" style="margin-bottom:6px">Realizado = quantidade aprovada ÷ horas apontadas. Defina a meta de cada atividade para ver variação e desvio de horas.</div>';
        h += tabela(['Atividade', 'Quantidade', 'Horas (hh)', 'Meta', 'Realizado', 'Variação', 'hh previsto', 'Desvio hh', ''], $.map(d.produtividade, function (p) {
            return '<tr><td>' + esc(p.codigo) + ' — ' + esc(p.nome) + '</td><td class="tz-nw">' + q4(p.qtd) + ' ' + esc(p.und) + '</td><td>' + dec(p.horas, 1) + '</td><td>' + (p.meta !== null ? q4(p.meta) + ' ' + esc(p.und) + '/hh' : '—') + '</td><td>' + (p.realizado !== null ? dec(p.realizado, 3) + ' ' + esc(p.und) + '/hh' : '—') + '</td><td ' + corDesvio(p.variacao_pct) + '>' + (p.variacao_pct === null ? '—' : (p.variacao_pct > 0 ? '+' : '') + dec(p.variacao_pct, 1) + '%') + '</td><td>' + (p.hh_previsto === null ? '—' : dec(p.hh_previsto, 1)) + '</td><td ' + (p.desvio_hh > 0 ? 'style="color:#c0392b"' : '') + '>' + (p.desvio_hh === null ? '—' : (p.desvio_hh > 0 ? '+' : '') + dec(p.desvio_hh, 1)) + '</td><td class="tz-ib">' + (can('planejar') ? btn('data-meta="' + p.atividade_id + '"', 'Meta') : '') + '</td></tr>';
        }), 'Sem apontamentos aprovados ainda. Defina metas na tabela de atividades (botão Meta aparece após os primeiros apontamentos).');
        var sem = $.grep(d.atividades, function (a) { return a.situacao !== 'CANCELADA' && !$.grep(d.produtividade, function (p) { return p.atividade_id === a.id; }).length; });
        if (sem.length && can('planejar')) h += sec('Atividades sem apontamento (definir meta antecipada)', '') + tabela(['Atividade', 'Unidade', 'Meta atual', ''], $.map(sem.slice(0, 200), function (a) { return '<tr><td>' + esc(ativLabel(a)) + '</td><td>' + esc(a.und) + '</td><td>' + (a.meta_prod !== null && a.meta_prod !== undefined ? q4(a.meta_prod) + ' ' + esc(a.und) + '/hh' : '—') + '</td><td class="tz-ib">' + btn('data-meta="' + a.id + '"', 'Meta') + '</td></tr>'; }), '');
        return h;
    }
    $(document).on('click', '[data-meta]', function () {
        var aid = Number($(this).data('meta')), a = sel1(S.d.atividades, aid), p = sel1($.map(S.d.produtividade, function (x) { return $.extend({id: x.atividade_id}, x); }), aid);
        formModal('Meta de produtividade — ' + a.codigo, [{n: 'meta', l: 'Meta (' + a.und + ' por hora-homem; vazio remove)', c: 'mid', t: 'num'}], {meta: (p && p.meta !== null) ? q4(p.meta) : (a.meta_prod ? q4(a.meta_prod) : '')}, function (x) { return req('POST', eu(S.id, '/atividades/' + aid + '/meta'), x); }, {sm: true, ok: 'Salvar', depois: function () { return carregar(S.id).then(function () { S.tab = 'produtividade'; render(); }); }});
    });


    /* ------------------------------------------------------------------ ETAPA 6: impedimentos, fotos e alteracoes de projeto */
    var COR_IMP = {REGISTRADO: 'red', EM_TRATAMENTO: 'orange', VALIDACAO: 'blue', ENCERRADO: 'green', CANCELADO: ''};
    var COR_PRI = {CRITICA: 'red', ALTA: 'orange', MEDIA: 'blue', BAIXA: ''};
    var COR_ALT = {SOLICITADA: 'orange', EM_ANALISE: 'orange', EM_APROVACAO: 'blue', APROVADA: 'blue', LIBERADA: 'green', REPROVADA: 'red', CANCELADA: ''};
    function recarregaAba(tab) { return carregar(S.id).then(function () { S.tab = tab; render(); }); }

    /* ---------------- impedimentos */
    function tImpedimentos() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para registrar impedimentos.</div>';
        var f = S.fImp = S.fImp || {sit: ''}, k = d.kpis;
        var l = $.grep(d.impedimentos, function (i) { return !f.sit || i.situacao === f.sit; });
        var h = sec('Ocorrências e impedimentos', can('gerir_impedimentos') ? btn('id="exeNovoImp"', 'Novo impedimento', 'primary sm', 'fa-exclamation-triangle') : '');
        h += '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr);margin-bottom:10px"><div><span>Abertos</span><b>' + k.impedimentos_abertos + '</b></div><div><span>Críticos / caminho crítico</span><b style="color:' + (k.impedimentos_criticos ? '#c0392b' : 'inherit') + '">' + k.impedimentos_criticos + '</b></div><div><span>Com prazo vencido</span><b style="color:' + (k.impedimentos_vencidos ? '#c0392b' : 'inherit') + '">' + k.impedimentos_vencidos + '</b></div></div>';
        h += '<div class="tz-fg" id="exeFImp">' + campo({n: 'sit', l: 'Situação', c: 'mid', t: 'select', o: tiposO(C.situacoesImpedimento)}, f) + '</div><div class="tz-ib" style="margin:6px 0">' + btn('id="exeFiltrarImp"', 'Filtrar', 'sm', 'fa-filter') + '</div>';
        return h + tabela(['Código', 'Descrição / causa', 'Atividade', 'Prioridade', 'Impacto', 'Responsável / prazo', 'Situação', ''], $.map(l, function (i) {
            var a = i.atividade_id ? sel1(d.atividades, i.atividade_id) : null, ac = '';
            if (can('gerir_impedimentos')) {
                if (i.situacao === 'REGISTRADO' || i.situacao === 'EM_TRATAMENTO') ac += btn('data-impac="tratar:' + i.id + '"', i.situacao === 'REGISTRADO' ? 'Tratar' : 'Replanejar', 'primary sm');
                if (i.situacao === 'EM_TRATAMENTO') ac += ' ' + btn('data-impac="enviar_validacao:' + i.id + '"', 'Enviar p/ validação');
                if (i.situacao !== 'ENCERRADO' && i.situacao !== 'CANCELADO') ac += ' ' + btn('data-impac="cancelar:' + i.id + '"', 'Cancelar', 'danger sm');
            }
            if (i.situacao === 'VALIDACAO' && can('validar_impedimento')) ac += btn('data-impac="validar:' + i.id + '"', 'Validar', 'success sm') + ' ' + btn('data-impac="rejeitar:' + i.id + '"', 'Rejeitar');
            return '<tr><td class="tz-nw"><b>' + esc(i.codigo) + '</b><div class="tz-sub">' + esc(C.tiposOcorrencia[i.tipo] || i.tipo) + '</div></td><td>' + esc(i.descricao) + '<div class="tz-sub">Causa: ' + esc(i.causa) + '</div>' + (i.acao ? '<div class="tz-sub">Ação: ' + esc(i.acao) + '</div>' : '') + (i.solucao ? '<div class="tz-sub">Solução: ' + esc(i.solucao) + '</div>' : '') + '</td><td>' + (a ? esc(a.codigo) : '—') + '</td><td>' + badge(C.prioridades[i.prioridade], COR_PRI[i.prioridade]) + (i.caminho_critico == 1 ? ' ' + badge('caminho crítico', 'red') : '') + '</td><td class="tz-nw">' + dec(i.impacto_dias, 1) + ' dia(s)<div class="tz-sub">' + dec(i.impacto_horas, 1) + ' h</div></td><td>' + esc(i.responsavel || '—') + '<div class="tz-sub">' + (i.prazo ? fmtData(i.prazo) : '') + (i.vencido ? ' ' + badge('vencido', 'red') : '') + '</div></td><td>' + badge(C.situacoesImpedimento[i.situacao], COR_IMP[i.situacao]) + (i.dias_aberto !== null ? '<div class="tz-sub">' + i.dias_aberto + ' dia(s)</div>' : '') + '</td><td class="tz-ib">' + ac + '</td></tr>';
        }), 'Nenhum impedimento para o filtro.');
    }
    $(document).on('click', '#exeFiltrarImp', function () { S.fImp = {sit: $('#exeFImp').find('[name=sit]').val()}; refaz(); });
    $(document).on('click', '#exeNovoImp', function () {
        var d = S.d, ats = $.map(d.atividades, function (a) { return {id: a.id, nome: ativLabel(a)}; });
        formModal('Novo impedimento', [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposOcorrencia)}, {n: 'prioridade', l: 'Prioridade', c: 'mid', t: 'select', o: tiposO(C.prioridades), vazio: false}, {n: 'atividade_id', l: 'Atividade afetada', c: 'full', t: 'select', o: ats}, {n: 'impacto_dias', l: 'Impacto no prazo (dias)', c: 'code', t: 'num'}, {n: 'impacto_horas', l: 'Horas improdutivas', c: 'code', t: 'num'}, {n: 'caminho_critico', l: 'Caminho crítico', c: 'mid', t: 'check', txt: 'Afeta o caminho crítico'}, {n: 'causa', l: 'Causa', c: 'full', t: 'text'}, {n: 'descricao', l: 'Descrição e impacto', c: 'full', t: 'textarea', rows: 3}],
            {prioridade: 'MEDIA'}, function (x) { return req('POST', eu(S.id, '/impedimentos'), x); }, {ok: 'Registrar', depois: function () { return recarregaAba('impedimentos'); }});
    });
    $(document).on('click', '[data-impac]', function () {
        var p = String($(this).data('impac')).split(':'), acao = p[0], i = sel1(S.d.impedimentos, Number(p[1])); if (!i) return;
        var depois = function () { return recarregaAba('impedimentos'); };
        var go = function (extra) { return req('POST', eu(S.id, '/impedimentos/' + i.id + '/acao'), $.extend({acao: acao, versao: i.versao}, extra)).then(function (r) { ok(r.message); return depois(); }, function (xhr) { erro(xhr); }); };
        if (acao === 'tratar') {
            var us = $.map(S.d.usuarios, function (u) { return {id: u.id, nome: u.name}; });
            formModal('Tratar ' + i.codigo, [{n: 'responsavel_id', l: 'Responsável', c: 'mid', t: 'select', o: us}, {n: 'prazo', l: 'Prazo', c: 'mid', t: 'date'}, {n: 'acao_corretiva', l: 'Ação corretiva', c: 'full', t: 'textarea', rows: 3}], {responsavel_id: i.responsavel_id || '', prazo: i.prazo || '', acao_corretiva: i.acao || ''}, function (x) { x.acao = 'tratar'; x.versao = i.versao; return req('POST', eu(S.id, '/impedimentos/' + i.id + '/acao'), x); }, {sm: true, ok: 'Salvar', depois: depois});
        } else if (acao === 'enviar_validacao') {
            pedirTexto('Solução aplicada', 'Descreva a solução para validação', 10).then(function (t) { if (t) go({solucao: t}); });
        } else if (acao === 'validar') confirmar('Validar encerramento', 'Confirma que o impedimento foi resolvido? Quem trata não valida.', 'Encerrar').then(function (r) { if (r) go({}); });
        else pedirTexto(acao === 'rejeitar' ? 'Rejeitar solução' : 'Cancelar impedimento', 'Justificativa', 10).then(function (t) { if (t) go({justificativa: t}); });
    });

    /* ---------------- fotos */
    function tFotos() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para registrar evidências.</div>';
        var h = sec('Fotos e evidências', can('anexar_fotos') ? btn('id="exeNovaFoto"', 'Enviar foto', 'primary sm', 'fa-camera') : '');
        if (!d.fotos.length) return h + '<div class="tz-sub" style="padding:14px">Nenhuma foto enviada.</div>';
        return h + '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px">' + $.map(d.fotos, function (f) {
            var a = f.atividade_id ? sel1(d.atividades, f.atividade_id) : null, un = f.unidade_id ? sel1(d.unidades, f.unidade_id) : null;
            return '<div class="tz-card" style="padding:8px"><a href="' + eu(S.id, '/fotos/' + f.id + '/arquivo') + '" target="_blank" rel="noopener"><img src="' + eu(S.id, '/fotos/' + f.id + '/arquivo') + '" alt="' + esc(f.legenda) + '" loading="lazy" style="width:100%;height:120px;object-fit:cover;border-radius:6px"></a><div style="font-weight:700;margin-top:4px">' + esc(f.legenda) + '</div><div class="tz-sub">' + fmtData(f.data) + ' · ' + esc(f.enviada_por || '') + '</div><div class="tz-sub">' + (a ? esc(a.codigo) + ' ' : '') + (un ? 'un. ' + esc(un.numero) + ' ' : '') + esc(f.local_descricao || '') + (f.latitude !== null ? ' · ' + dec(f.latitude, 4) + ', ' + dec(f.longitude, 4) : '') + '</div><div class="tz-sub prj-hash">' + esc(String(f.hash_sha256).substr(0, 14)) + '…</div>' + (can('anexar_fotos') ? '<div class="tz-ib" style="margin-top:4px">' + btn('data-fotorem="' + f.id + '"', 'Remover') + '</div>' : '') + '</div>';
        }).join('') + '</div>';
    }
    $(document).on('click', '#exeNovaFoto', function () {
        var d = S.d, ats = $.map(d.atividades, function (a) { return {id: a.id, nome: ativLabel(a)}; }), ests = $.map(d.estruturas, function (e) { return {id: e.id, nome: e.tipo + ' — ' + e.nome}; }), uns = $.map(d.unidades, function (u) { return {id: u.id, nome: 'Unidade ' + u.numero}; });
        var dias = $.map($.grep(d.diarios, function (g) { return g.situacao === 'RASCUNHO'; }), function (g) { return {id: g.id, nome: 'Diário de ' + fmtData(g.data)}; }), imps = $.map($.grep(d.impedimentos, function (i) { return i.situacao !== 'ENCERRADO' && i.situacao !== 'CANCELADO'; }), function (i) { return {id: i.id, nome: i.codigo + ' — ' + i.descricao.substr(0, 40)}; });
        var campos = [{n: 'foto', l: 'Foto (jpg, png ou webp, até 10 MB)', c: 'full', t: 'file'}, {n: 'legenda', l: 'Legenda', c: 'mid', t: 'text'}, {n: 'data', l: 'Data', c: 'mid', t: 'date'}, {n: 'atividade_id', l: 'Atividade', c: 'full', t: 'select', o: ats}, {n: 'diario_id', l: 'Diário (em elaboração)', c: 'mid', t: 'select', o: dias}, {n: 'impedimento_id', l: 'Impedimento', c: 'mid', t: 'select', o: imps}, {n: 'estrutura_id', l: 'Bloco / pavimento', c: 'mid', t: 'select', o: ests}, {n: 'unidade_id', l: 'Unidade', c: 'mid', t: 'select', o: uns}, {n: 'local_descricao', l: 'Local (descrição)', c: 'full', t: 'text'}, {n: 'latitude', l: 'Latitude (opcional)', c: 'mid', t: 'text'}, {n: 'longitude', l: 'Longitude (opcional)', c: 'mid', t: 'text'}];
        var m = modal('Enviar foto', '<div class="tz-fg">' + $.map(campos, function (f) { return campo(f, {data: new Date().toISOString().slice(0, 10)}); }).join('') + '</div>', {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: 'Enviar', cls: 'primary', fn: function (mm) {
            var x = coletar(mm.$el), fd = new FormData(), arq = mm.$el.find('[name=foto]')[0].files[0];
            if (!arq) { erro(['Selecione a foto.']); return; }
            $.each(x, function (k, v) { if (v !== null && v !== undefined) fd.append(k, v); }); fd.append('foto', arq);
            submeter(mm, req('POST', eu(S.id, '/fotos'), null, fd), function () { return recarregaAba('fotos'); });
        }}]});
    });
    $(document).on('click', '[data-fotorem]', function () {
        var id = $(this).data('fotorem');
        pedirTexto('Remover foto', 'Justificativa', 10).then(function (j) { if (j) req('DELETE', eu(S.id, '/fotos/' + id), {justificativa: j}).then(function (r) { ok(r.message); return recarregaAba('fotos'); }, function (xhr) { erro(xhr); }); });
    });

    /* ---------------- alteracoes de projeto */
    function tAlteracoes() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para registrar alterações.</div>';
        var h = sec('Alterações de projeto na execução', can('solicitar_alteracao') ? btn('id="exeNovaAlt"', 'Nova alteração', 'primary sm', 'fa-drafting-compass') : '') + '<div class="tz-alert" style="margin-bottom:8px">Nenhuma alteração pode ser executada sem análise de prazo e custo, aprovação conforme alçada e nova versão de projeto aprovada. Enquanto não liberada, a atividade vinculada fica bloqueada.</div>';
        return h + tabela(['Alteração', 'Atividade / projeto', 'Impacto', 'Cobrança', 'Situação', ''], $.map(d.alteracoes, function (a) {
            var at = a.atividade_id ? sel1(d.atividades, a.atividade_id) : null, pj = a.projeto_id ? sel1(d.projetos, a.projeto_id) : null, un = a.unidade_id ? sel1(d.unidades, a.unidade_id) : null, ac = '';
            if (can('analisar_alteracao') && (a.situacao === 'SOLICITADA' || a.situacao === 'EM_ANALISE')) ac += btn('data-altac="analisar:' + a.id + '"', 'Analisar', 'primary sm');
            if (can('analisar_alteracao') && a.situacao === 'EM_ANALISE') ac += ' ' + btn('data-altac="enviar_aprovacao:' + a.id + '"', 'Enviar p/ aprovação');
            if (can('aprovar_alteracao') && a.situacao === 'EM_APROVACAO') ac += btn('data-altac="aprovar:' + a.id + '"', 'Aprovar', 'success sm') + ' ' + btn('data-altac="reprovar:' + a.id + '"', 'Reprovar');
            if (can('liberar_alteracao') && a.situacao === 'APROVADA') ac += btn('data-altac="liberar:' + a.id + '"', 'Liberar execução', 'success sm');
            if (can('solicitar_alteracao') && C.situacoesAlteracao && (a.situacao === 'SOLICITADA' || a.situacao === 'EM_ANALISE' || a.situacao === 'EM_APROVACAO' || a.situacao === 'APROVADA')) ac += ' ' + btn('data-altac="cancelar:' + a.id + '"', 'Cancelar', 'danger sm');
            return '<tr><td><b>' + esc(a.codigo) + '</b> ' + esc(a.titulo) + '<div class="tz-sub">' + esc(C.origensAlteracao[a.origem] || a.origem) + ' · ' + esc(a.solicitada_por || '') + '</div><div class="tz-sub">' + esc(a.descricao) + '</div></td><td>' + (at ? esc(a.bloqueia_execucao == 1 ? '🔒 ' + at.codigo : at.codigo) : '—') + '<div class="tz-sub">' + (pj ? esc(pj.disciplina) : '') + (un ? ' · un. ' + esc(un.numero) : '') + '</div></td><td class="tz-nw">' + (a.impacto_prazo_dias !== null ? dec(a.impacto_prazo_dias, 1) + ' dia(s)' : '—') + '<div class="tz-sub">' + (a.impacto_custo !== null ? brl(a.impacto_custo) : '') + '</div></td><td>' + (a.cobranca ? esc(C.cobrancas[a.cobranca]) + (a.cobranca_valor ? '<div class="tz-sub">' + brl(a.cobranca_valor) + '</div>' : '') : '—') + '</td><td>' + badge(C.situacoesAlteracao[a.situacao], COR_ALT[a.situacao]) + '</td><td class="tz-ib">' + ac + '</td></tr>';
        }), 'Nenhuma alteração registrada.');
    }
    $(document).on('click', '#exeNovaAlt', function () {
        var d = S.d, ats = $.map(d.atividades, function (a) { return {id: a.id, nome: ativLabel(a)}; }), pjs = $.map(d.projetos, function (p) { return {id: p.id, nome: p.disciplina}; }), uns = $.map(d.unidades, function (u) { return {id: u.id, nome: 'Unidade ' + u.numero}; });
        formModal('Nova alteração de projeto', [{n: 'titulo', l: 'Título', c: 'full', t: 'text'}, {n: 'origem', l: 'Origem', c: 'mid', t: 'select', o: tiposO(C.origensAlteracao)}, {n: 'projeto_id', l: 'Projeto (disciplina)', c: 'mid', t: 'select', o: pjs}, {n: 'atividade_id', l: 'Atividade afetada', c: 'full', t: 'select', o: ats}, {n: 'unidade_id', l: 'Unidade (se cobrável ao cliente)', c: 'mid', t: 'select', o: uns}, {n: 'bloqueia_execucao', l: 'Execução', c: 'mid', t: 'check', txt: 'Bloqueia a atividade até a liberação', v: 1}, {n: 'descricao', l: 'Descrição', c: 'full', t: 'textarea', rows: 3}], {}, function (x) { return req('POST', eu(S.id, '/alteracoes'), x); }, {ok: 'Solicitar', depois: function () { return recarregaAba('alteracoes'); }});
    });
    $(document).on('click', '[data-altac]', function () {
        var p = String($(this).data('altac')).split(':'), acao = p[0], a = sel1(S.d.alteracoes, Number(p[1])); if (!a) return;
        var depois = function () { return recarregaAba('alteracoes'); };
        var go = function (extra) { return req('POST', eu(S.id, '/alteracoes/' + a.id + '/acao'), $.extend({acao: acao, versao: a.versao}, extra)).then(function (r) { ok(r.message); return depois(); }, function (xhr) { erro(xhr); }); };
        if (acao === 'analisar') {
            var pjs = $.map(S.d.projetos, function (x) { return {id: x.id, nome: x.disciplina}; }), uns = $.map(S.d.unidades, function (u) { return {id: u.id, nome: 'Unidade ' + u.numero}; });
            formModal('Análise de ' + a.codigo, [{n: 'impacto_prazo_dias', l: 'Impacto no prazo (dias)', c: 'code', t: 'num'}, {n: 'impacto_custo', l: 'Impacto no custo (R$)', c: 'mid', t: 'money'}, {n: 'cobranca', l: 'Cobrança', c: 'mid', t: 'select', o: tiposO(C.cobrancas)}, {n: 'cobranca_valor', l: 'Valor a cobrar (R$)', c: 'mid', t: 'money'}, {n: 'projeto_id', l: 'Projeto (nova versão)', c: 'mid', t: 'select', o: pjs}, {n: 'unidade_id', l: 'Unidade (cobrança ao cliente)', c: 'mid', t: 'select', o: uns}, {n: 'parecer', l: 'Parecer da análise', c: 'full', t: 'textarea', rows: 3}], a, function (x) { x.acao = 'analisar'; x.versao = a.versao; return req('POST', eu(S.id, '/alteracoes/' + a.id + '/acao'), x); }, {ok: 'Salvar análise', depois: depois});
        } else if (acao === 'enviar_aprovacao') confirmar('Enviar para aprovação', 'Envia a alteração analisada para aprovação por alçada?', 'Enviar').then(function (r) { if (r) go({}); });
        else if (acao === 'aprovar') pedirTexto('Aprovar alteração', 'Parecer da decisão', 10).then(function (t) { if (t) go({parecer: t}); });
        else if (acao === 'liberar') confirmar('Liberar execução', 'Libera a execução? Exige uma nova versão aprovada do projeto.', 'Liberar').then(function (r) { if (r) go({}); });
        else pedirTexto(acao === 'reprovar' ? 'Reprovar alteração' : 'Cancelar alteração', 'Justificativa', 10).then(function (t) { if (t) go({justificativa: t}); });
    });


    /* ------------------------------------------------------------------ ETAPA 7: reprogramacao, relatorios e auditoria */
    var COR_REP = {RASCUNHO: 'orange', APROVADA: 'green', REJEITADA: 'red', CANCELADA: ''};
    function tReprogramacao() {
        var d = S.d; if (!d.linha_vigente) return '<div class="tz-sub" style="padding:20px">Gere a linha de base para reprogramar.</div>';
        var h = sec('Reprogramação do cronograma', can('reprogramar') ? btn('id="exeNovaRep"', 'Nova reprogramação', 'primary sm', 'fa-calendar-alt') : '') + '<div class="tz-alert" style="margin-bottom:8px">A linha de base original é <b>preservada</b>: datas, quantidades, valores e plano mensal V1 nunca mudam. A reprogramação aprovada atualiza só a programação vigente e cria uma nova versão completa do plano mensal (V' + (d.plano_versao + 1) + ' será a próxima). Quem solicita não aprova.</div>';
        h += tabela(['Plano', 'Causa', 'Motivo', 'Atividades', 'Atraso do término', 'Solicitada por', 'Situação', ''], $.map(d.reprogramacoes, function (r) {
            var ac = '';
            if (r.situacao === 'RASCUNHO') { if (can('reprogramar')) ac += btn('data-repac="editar:' + r.id + '"', 'Editar') + ' ' + btn('data-repac="cancelar:' + r.id + '"', 'Cancelar', 'danger sm'); if (can('aprovar_reprogramacao')) ac += ' ' + btn('data-repac="aprovar:' + r.id + '"', 'Aprovar', 'success sm') + ' ' + btn('data-repac="rejeitar:' + r.id + '"', 'Rejeitar'); }
            var det = $.map(r.itens, function (i) { var a = sel1(d.atividades, i.atividade_id); return esc(a ? a.codigo : i.atividade_id) + ': ' + fmtData(i.inicio_anterior) + '–' + fmtData(i.fim_anterior) + ' → ' + fmtData(i.inicio_novo) + '–' + fmtData(i.fim_novo); }).join('<br>');
            return '<tr><td><b>V' + (r.versao + 1) + '</b></td><td>' + esc(C.causasReprogramacao[r.causa] || r.causa) + '</td><td>' + esc(r.motivo) + '<div class="tz-sub">' + det + '</div>' + (r.parecer ? '<div class="tz-sub">Parecer: ' + esc(r.parecer) + '</div>' : '') + '</td><td>' + r.itens_qtd + '</td><td ' + corDesvio(-r.atraso_termino_dias) + '>' + (r.atraso_termino_dias > 0 ? '+' : '') + dec(r.atraso_termino_dias, 1) + ' dia(s)</td><td>' + esc(r.solicitada_por || '—') + '<div class="tz-sub">' + fmtDH(r.created_at) + '</div></td><td>' + badge(C.situacoesReprogramacao[r.situacao], COR_REP[r.situacao]) + (r.decidida_por ? '<div class="tz-sub">' + esc(r.decidida_por) + '</div>' : '') + '</td><td class="tz-ib">' + ac + '</td></tr>';
        }), 'Nenhuma reprogramação registrada. O plano mensal vigente é a linha de base original (V1).');
        var dif = $.grep(d.atividades, function (a) { return a.inicio_vigente !== a.inicio_base || a.fim_vigente !== a.fim_base; });
        h += sec('Linha de base original × programação vigente (plano mensal V' + d.plano_versao + ')', '') + tabela(['Atividade', 'Original', 'Vigente', 'Desvio do fim'], $.map(dif, function (a) { var dd = Math.round((new Date(a.fim_vigente) - new Date(a.fim_base)) / 86400000); return '<tr><td>' + esc(ativLabel(a)) + '</td><td class="tz-nw">' + fmtData(a.inicio_base) + ' a ' + fmtData(a.fim_base) + '</td><td class="tz-nw">' + fmtData(a.inicio_vigente) + ' a ' + fmtData(a.fim_vigente) + '</td><td ' + corDesvio(-dd) + '>' + (dd > 0 ? '+' : '') + dd + ' dia(s)</td></tr>'; }), 'Nenhuma atividade reprogramada: a programação vigente é igual à original.');
        return h;
    }
    function formReprogramacao(r) {
        var d = S.d, ats = $.grep(d.atividades, function (a) { return a.situacao !== 'CANCELADA' && a.situacao !== 'CONCLUIDA'; }), ex = {}; if (r) $.each(r.itens, function (i, x) { ex[x.atividade_id] = x; });
        var linhas = $.map(ats, function (a) { var x = ex[a.id]; return '<tr><td>' + esc(ativLabel(a)) + '</td><td class="tz-nw">' + fmtData(a.inicio_vigente) + ' a ' + fmtData(a.fim_vigente) + '</td><td><input type="date" class="tz-in" data-rpi="' + a.id + '" value="' + (x ? x.inicio_novo : a.inicio_vigente) + '"></td><td><input type="date" class="tz-in" data-rpf="' + a.id + '" value="' + (x ? x.fim_novo : a.fim_vigente) + '"></td></tr>'; });
        var corpo = '<div class="tz-fg">' + campo({n: 'causa', l: 'Causa', c: 'mid', t: 'select', o: tiposO(C.causasReprogramacao)}, r || {}) + campo({n: 'motivo', l: 'Motivo', c: 'full', t: 'textarea', rows: 2}, r || {}) + '</div><div class="tz-sub" style="margin:6px 0">Altere só as datas das atividades que mudam (as demais ficam iguais). O saldo a executar é redistribuído a partir de hoje.</div>' + tabela(['Atividade', 'Vigente', 'Novo início', 'Novo fim'], linhas, '');
        modal(r ? 'Editar reprogramação' : 'Nova reprogramação', corpo, {botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Salvar', cls: 'primary', fn: function (m) {
            var x = coletar(m.$el), it = [];
            $.each(ats, function (i, a) { var ini = m.$el.find('[data-rpi=' + a.id + ']').val(), fim = m.$el.find('[data-rpf=' + a.id + ']').val(); if (ini && fim && (ini !== a.inicio_vigente || fim !== a.fim_vigente)) it.push({atividade_id: a.id, inicio: ini, fim: fim}); });
            x.itens = it; if (r) { x.reprogramacao_id = r.id; x.v = r.v; }
            submeter(m, req('POST', eu(S.id, '/reprogramacoes'), x), function () { return recarregaAba('reprogramacao'); });
        }}]});
    }
    $(document).on('click', '#exeNovaRep', function () { formReprogramacao(null); });
    $(document).on('click', '[data-repac]', function () {
        var p = String($(this).data('repac')).split(':'), acao = p[0], r = sel1(S.d.reprogramacoes, Number(p[1])); if (!r) return;
        if (acao === 'editar') { formReprogramacao(r); return; }
        var go = function (j) { return req('POST', eu(S.id, '/reprogramacoes/' + r.id + '/acao'), {acao: acao, v: r.v, justificativa: j || '', parecer: j || ''}).then(function (x) { ok(x.message); return recarregaAba('reprogramacao'); }, function (xhr) { erro(xhr); }); };
        if (acao === 'aprovar') confirmar('Aprovar reprogramação', 'Aprova? A programação vigente muda e nasce uma nova versão do plano mensal; a linha de base original é preservada.', 'Aprovar').then(function (c) { if (c) go(''); });
        else pedirTexto(acao === 'rejeitar' ? 'Rejeitar reprogramação' : 'Cancelar reprogramação', 'Justificativa', 10).then(function (j) { if (j) go(j); });
    });
    function pct2(v) { return v === null || v === undefined ? '—' : dec(v, 2) + '%'; }
    /* ---------------- relatorios */
    function tRelatorios() {
        var f = S.relF = S.relF || {tipo: 'ATIVIDADES', de: '', ate: ''}, r = S.rel;
        var h = sec('Relatórios gerenciais', '') + '<div class="tz-fg" id="exeRelF">' + campo({n: 'tipo', l: 'Relatório', c: 'half', t: 'select', o: tiposO(C.relatorios), vazio: false}, f) + campo({n: 'de', l: 'De', c: 'mid', t: 'date'}, f) + campo({n: 'ate', l: 'Até', c: 'mid', t: 'date'}, f) + '</div><div class="tz-ib" style="margin:8px 0">' + btn('id="exeRelGerar"', 'Gerar', 'primary sm', 'fa-chart-bar') + (can('relatorios') ? ' ' + btn('id="exeRelCsv"', 'Exportar CSV', 'sm', 'fa-file-csv') : '') + '</div>';
        if (!r) return h + '<div class="tz-sub">Escolha o relatório e o período. Cada geração e exportação fica registrada (quem, quando, filtros e hash).</div>';
        var fmt = function (v, t) { if (v === null || v === undefined) return '—'; if (t === 'moeda') return brl(v); if (t === 'pct') return pct2(v); if (t === 'data') return fmtData(v); return esc(v); };
        var cab = $.map(r.colunas, function (c) { return c[1]; });
        var linhas = $.map(r.linhas.slice(0, 500), function (l) { return '<tr>' + $.map(r.colunas, function (c) { return '<td' + (c[2] === 'moeda' ? ' class="tz-nw"' : '') + '>' + fmt(l[c[0]], c[2]) + '</td>'; }).join('') + '</tr>'; });
        if (r.totais && r.linhas.length) linhas.push('<tr style="font-weight:800;background:#f4f7fb">' + $.map(r.colunas, function (c, i) { return '<td class="tz-nw">' + (i === 0 ? 'TOTAL' : (r.totais[c[0]] !== undefined ? fmt(r.totais[c[0]], c[2]) : '')) + '</td>'; }).join('') + '</tr>');
        return h + '<div class="tz-sub" style="margin-bottom:6px"><b>' + esc(r.titulo) + '</b> · ' + r.linhas.length + ' linha(s)' + (r.linhas.length > 500 ? ' (tela limitada a 500; o CSV traz todas)' : '') + ' · gerado em ' + fmtDH(r.gerado_em) + ' · hash <span class="prj-hash">' + esc(String(r.hash).substr(0, 16)) + '…</span></div>' + tabela(cab, linhas, 'Nenhum dado para os filtros informados.');
    }
    function lerRelF() { var $f = $('#exeRelF'); S.relF = {tipo: $f.find('[name=tipo]').val(), de: $f.find('[name=de]').val(), ate: $f.find('[name=ate]').val()}; return S.relF; }
    $(document).on('click', '#exeRelGerar', function () {
        var f = lerRelF(); req('GET', eu(S.id, '/relatorios/' + f.tipo), {de: f.de, ate: f.ate}).then(function (r) { S.rel = r.relatorio; render(); }, function (xhr) { erro(xhr); });
    });
    $(document).on('click', '#exeRelCsv', function () { var f = lerRelF(); window.location.href = eu(S.id, '/relatorios/' + f.tipo + '/csv') + '?' + $.param({de: f.de, ate: f.ate}); });

    /* ---------------- auditoria */
    function tAuditoria() {
        var f = S.audF = S.audF || {entidade: '', usuario: '', acao: '', de: '', ate: ''}, a = S.aud;
        var h = sec('Trilha de auditoria e integridade', (P('auditar') ? btn('id="exeAudConf"', 'Conferir integridade', 'primary sm', 'fa-shield-alt') + ' ' + (can('relatorios') ? btn('id="exeAudCsv"', 'Exportar CSV', 'sm', 'fa-file-csv') : '') : '')) + '<div class="tz-fg" id="exeAudF">' + campo({n: 'entidade', l: 'Entidade', c: 'mid', t: 'select', o: (a && a.entidades) || [], vazio: true}, f) + campo({n: 'usuario', l: 'Usuário', c: 'mid', t: 'text'}, f) + campo({n: 'acao', l: 'Ação contém', c: 'mid', t: 'text'}, f) + campo({n: 'de', l: 'De', c: 'mid', t: 'date'}, f) + campo({n: 'ate', l: 'Até', c: 'mid', t: 'date'}, f) + '</div><div class="tz-ib" style="margin:8px 0">' + (P('auditar') ? btn('id="exeAudBuscar"', 'Consultar', 'sm', 'fa-search') : '') + '</div>';
        if (!P('auditar')) return h + '<div class="tz-sub">Sem permissão de auditoria.</div>';
        if (!a) return h + '<div class="tz-sub">Use Consultar para listar a trilha (últimos 300 registros) ou Conferir integridade para recalcular hashes, conferir fotos, segregação e vínculos.</div>';
        return h + tabela(['Quando', 'Entidade', 'Ação', 'Usuário', 'Origem', 'Justificativa'], $.map(a.itens, function (x) { return '<tr><td class="tz-nw">' + fmtDH(x.created_at) + '</td><td>' + esc(x.entidade || '—') + (x.entidade_id ? ' #' + x.entidade_id : '') + '</td><td>' + esc(x.acao) + '</td><td>' + esc(x.usuario || '—') + '</td><td>' + esc(x.origem || '') + '</td><td>' + esc(x.justificativa || '') + '</td></tr>'; }), 'Sem registros para os filtros.');
    }
    function lerAudF() { var $f = $('#exeAudF'); S.audF = {entidade: $f.find('[name=entidade]').val(), usuario: $f.find('[name=usuario]').val(), acao: $f.find('[name=acao]').val(), de: $f.find('[name=de]').val(), ate: $f.find('[name=ate]').val()}; return S.audF; }
    $(document).on('click', '#exeAudBuscar', function () { req('GET', eu(S.id, '/auditoria'), lerAudF()).then(function (r) { S.aud = {itens: r.itens, entidades: r.entidades}; render(); }, function (xhr) { erro(xhr); }); });
    $(document).on('click', '#exeAudCsv', function () { var f = lerAudF(); window.location.href = eu(S.id, '/relatorios/AUDITORIA/csv') + '?' + $.param(f); });
    $(document).on('click', '#exeAudConf', function () {
        confirmar('Conferir integridade', 'Cruza linha de base, planos semanais, diários aprovados, fechamentos de avanço, reprogramações, fotos (SHA-256), segregação de funções, excedentes e alterações de projeto. Somente leitura; a execução fica na trilha.', 'Conferir').then(function (ok1) {
            if (!ok1) return;
            req('POST', eu(S.id, '/auditoria/conferir')).then(function (r) {
                var c = r.conferencia, corpo = '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr)"><div><span>Verificações</span><b>' + c.verificacoes + '</b></div><div><span>Arquivos conferidos</span><b>' + c.arquivos + '</b></div><div><span>Problemas</span><b style="color:' + (c.problemas.length ? '#c0392b' : '#1e8e3e') + '">' + c.problemas.length + '</b></div></div>' + (c.problemas.length ? tabela(['Área', 'Referência', 'Problema'], $.map(c.problemas, function (p) { return '<tr><td>' + esc(p.area) + '</td><td>' + esc(p.ref) + '</td><td>' + esc(p.mensagem) + '</td></tr>'; }), '') : '<div class="tz-alert" style="margin-top:10px">Nenhuma divergência encontrada.</div>');
                modal('Conferência de integridade — ' + fmtDH(c.executada_em), corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); carregar(S.id); }}]});
            }, function (xhr) { erro(xhr); });
        });
    });

    /* ------------------------------------------------------------------ permissoes (administracao) */
    var PERM_GRUPOS = [
        {t: 'Consulta', i: 'fa-folder-open', a: ['visualizar', 'auditar']},
        {t: 'Planejamento', i: 'fa-layer-group', a: ['planejar']},
        {t: 'Atividades', i: 'fa-tasks', a: ['liberar_atividade', 'cancelar_atividade']},
        {t: 'Semana e restrições', i: 'fa-calendar-week', a: ['planejar_semana', 'comprometer_semana', 'gerir_restricoes']},
        {t: 'Recursos', i: 'fa-truck-monster', a: ['gerir_equipes', 'gerir_equipamentos', 'alocar_recursos']},
        {t: 'Diário de obra', i: 'fa-book', a: ['elaborar_diario', 'conferir_diario', 'aprovar_diario', 'autorizar_excedente']},
        {t: 'Avanço físico', i: 'fa-chart-line', a: ['fechar_avanco']},
        {t: 'Impedimentos e fotos', i: 'fa-camera', a: ['gerir_impedimentos', 'validar_impedimento', 'anexar_fotos']},
        {t: 'Alterações de projeto', i: 'fa-drafting-compass', a: ['solicitar_alteracao', 'analisar_alteracao', 'aprovar_alteracao', 'liberar_alteracao']},
        {t: 'Reprogramação, relatórios', i: 'fa-calendar-alt', a: ['reprogramar', 'aprovar_reprogramacao', 'relatorios']}
    ];
    var PERM_PERFIS = {
        'Consulta': ['visualizar'], 'Planejamento': ['visualizar', 'planejar'],
        'Gestor': ['visualizar', 'auditar', 'planejar', 'liberar_atividade', 'cancelar_atividade', 'planejar_semana', 'comprometer_semana', 'gerir_restricoes', 'gerir_equipes', 'gerir_equipamentos', 'alocar_recursos', 'elaborar_diario', 'conferir_diario', 'aprovar_diario', 'autorizar_excedente', 'fechar_avanco', 'gerir_impedimentos', 'validar_impedimento', 'anexar_fotos', 'solicitar_alteracao', 'analisar_alteracao', 'aprovar_alteracao', 'liberar_alteracao', 'reprogramar', 'aprovar_reprogramacao', 'relatorios']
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
        if (!u) return '<div class="tz-pvazio"><i class="fas fa-user-lock"></i><p>Selecione um usuário ao lado para definir o que ele pode fazer em Execução e Diário de Obra.</p></div>';
        var h = '<div class="tz-phead"><div><h3>' + esc(u.name) + '</h3><span class="tz-sub">Permissões nesta empresa</span></div><span id="tzPermSujo" class="tz-badge orange tz-hide">Alterações não salvas</span></div><div class="tz-pperfis"><span class="tz-sub">Perfis rápidos:</span>' +
            $.map(PERM_PERFIS, function (v, k) { return '<button type="button" class="tz-chip" data-perfil="' + esc(k) + '">' + esc(k) + '</button>'; }).join('') + '<button type="button" class="tz-chip" data-perfil="__todas">Marcar todas</button><button type="button" class="tz-chip" data-perfil="__nenhuma">Limpar</button></div>';
        $.each(PERM_GRUPOS, function (i, g) { h += '<div class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas ' + g.i + '"></i> ' + esc(g.t) + '</span><a href="#" class="tz-pgall">alternar grupo</a></div><div class="tz-perm">' + $.map(g.a, function (k) { return PERM.acoes[k] ? '<label><input type="checkbox" class="tz-pa" value="' + k + '"' + (atual[k] ? ' checked' : '') + '> ' + esc(PERM.acoes[k]) + '</label>' : ''; }).join('') + '</div></div>'; });
        h += '<div id="tzPermAlcada" class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas fa-coins"></i> Limite de excedente</span></div><div class="tz-fg"><div class="tz-f mid"><label>Valor máximo que pode aprovar (R$)</label><input class="tz-in" id="tzPermLim" value="' + esc(lim) + '" placeholder="Em branco = sem limite" inputmode="decimal"></div></div><div class="tz-sub" style="margin-top:6px">Contratos e aditivos acima desse valor precisam ser aprovados por outro usuário.</div></div>' +
            '<div class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas fa-building"></i> Empreendimentos que o usuário enxerga</span></div><div class="tz-perm">' + (PERM.emps.length ? $.map(PERM.emps, function (e) { return '<label><input type="checkbox" class="tz-pe" value="' + e.id + '"' + (acessos.indexOf(Number(e.id)) >= 0 ? ' checked' : '') + '> ' + esc(e.codigo + ' — ' + e.nome) + '</label>'; }).join('') : '<span class="tz-sub">Nenhum empreendimento.</span>') + '</div><div class="tz-sub" style="margin-top:6px">Sem nenhum marcado, o usuário enxerga todos.</div></div>' +
            '<div style="margin-top:16px;display:flex;gap:8px;align-items:center"><button type="button" class="tz-btn primary" id="tzPermSalvar"><i class="fas fa-save"></i> Salvar permissões</button><button type="button" class="tz-btn" id="tzPermDesfazer">Descartar alterações</button></div>';
        return h;
    }
    function permAtualizar() { $('#tzPermAlcada').toggleClass('tz-hide', !$('.tz-pa[value="autorizar_excedente"]').is(':checked')); }
    function carregarPermissoes(uid) {
        req('GET', C.base + '/permissoes/dados', {usuario_id: uid || ''}).then(function (r) {
            PERM.usuarios = r.usuarios; PERM.resumo = r.resumo || {}; PERM.acoes = r.acoes; PERM.emps = r.empreendimentos || []; PERM.uid = uid || '';
            var atual = {}, lim = ''; $.each(r.atuais, function (i, a) { atual[a.acao] = true; if (a.acao === 'autorizar_excedente' && a.valor_limite !== null) lim = permMoeda(a.valor_limite); });
            $('#exePermCorpo').html('<div class="tz-pm"><div class="tz-pml"><input class="tz-in" id="tzPermBusca" placeholder="Buscar usuário"><div id="tzPermLista"></div></div><div class="tz-pme" id="tzPermEd">' + permEditor(atual, lim, $.map(r.acessos || [], Number)) + '</div></div>');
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
        var uid = PERM.uid, acoes = $('.tz-pa:checked').map(function () { return this.value; }).get(), lim = acoes.indexOf('autorizar_excedente') >= 0 ? $('#tzPermLim').val() : '', emps = $('.tz-pe:checked').map(function () { return this.value; }).get();
        var $b = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');
        req('POST', C.base + '/permissoes', {usuario_id: uid, acoes: acoes, valor_limite: lim, empreendimentos: emps}).then(function (r) { carregarPermissoes(uid); ok((r && r.message) || 'Permissões salvas.'); }, function (xhr) { $b.prop('disabled', false).html('<i class="fas fa-save"></i> Salvar permissões'); erro(xhr); });
    });

    if (C.abrirPermissoes) carregarPermissoes('');
    else if (C.abrirId) abrir(C.abrirId);
})(jQuery);
