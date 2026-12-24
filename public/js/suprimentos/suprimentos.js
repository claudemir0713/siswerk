/* Suprimentos e Contratos (etapa 1): plano de compras do orcamento aprovado e solicitacoes de compra, via jQuery/AJAX.
 * Mensagens em SweetAlert; reaproveita o visual e os padroes de Estruturacao, Projetos e Comercial. */
(function ($) {
    'use strict';
    var C = window.SUP;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var S = {id: null, d: null, tab: 'painel', planoId: null, ocupado: false};
    S.dicas = (function () { try { return localStorage.getItem('supDicas2') === '1'; } catch (e) { return false; } })();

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
    // botao so com icone; o texto vira dica (tooltip) e rotulo de acessibilidade
    function ibtn(attr, tip, cls, ic) { return '<button type="button" class="tz-btn sl-ib ' + (cls || 'sm') + '" ' + attr + ' data-tip="' + esc(tip) + '" aria-label="' + esc(tip) + '"><i class="fas ' + ic + '"></i></button>'; }
    function btn(attr, txt, cls, ic) { return '<button type="button" class="tz-btn ' + (cls || 'sm') + '" ' + attr + '>' + (ic ? '<i class="fas ' + ic + '"></i> ' : '') + txt + '</button>'; }
    // Botões só com ícone (a dica fica no title): ib = botão, ia = link
    function ib(attr, tit, ic, cls) { return '<button type="button" class="tz-btn sm ico ' + (cls || '') + '" title="' + tit + '" aria-label="' + tit + '" ' + attr + '><i class="fas ' + ic + '"></i></button>'; }
    var LEG = 1000000000;   // notas do cadastro antigo entram na autorização com id LEG + id da nota (igual a SupAutorizacao::LEGADO)
    function ia(href, tit, ic, cls, extra) { return '<a class="tz-btn sm ico ' + (cls || '') + '" ' + (extra || '') + ' title="' + tit + '" aria-label="' + tit + '" href="' + href + '"><i class="fas ' + ic + '"></i></a>'; }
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
            h += '<input class="tz-in" type="' + (f.t === 'date' || f.t === 'month' ? f.t : 'text') + '" name="' + f.n + '" value="' + esc(val) + '" placeholder="' + esc(f.ph || '') + '"' + (f.t === 'money' ? ' inputmode="decimal" data-money' : (f.t === 'num' ? ' inputmode="numeric"' : '')) + (f.max ? ' maxlength="' + f.max + '"' : '') + (f.ro ? ' readonly' : '') + '>';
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
    function abrir(id) { if (S.inline) $('#supPerm').addClass('tz-hide'); else $('#supPainel,#supPerm').addClass('tz-hide'); $('#supDetalhe').removeClass('tz-hide').html('<div class="tz-sub" style="padding:30px">Carregando...</div>'); S.tab = 'painel'; carregar(id); }
    // Filtro por empreendimento no topo: troca o empreendimento mantendo a aba aberta.
    function seletorEmp() {
        var l = C.empreendimentos || [];
        if (!l.length) return '';
        return '<label class="tz-emp-f"><span>Empreendimento</span><select id="supEmpSel" class="tz-sel sem-chosen">' + $.map(l, function (x) { return '<option value="' + x.id + '"' + (String(x.id) === String(S.id) ? ' selected' : '') + '>' + esc(x.codigo + ' • ' + x.nome) + '</option>'; }).join('') + '</select></label>';
    }
    $(document).on('change', '#supEmpSel', function () {
        var id = Number($(this).val()), aba = S.tab;
        if (!id || String(id) === String(S.id)) return;
        $('#supAba').html('<div class="tz-sub" style="padding:30px">Carregando...</div>');
        req('GET', eu(id, '/dados')).then(function (r) { S.id = id; S.d = r; S.tab = aba; render(); }, function (xhr) { erro(xhr); render(); });
    });
    function voltar() { window.location.href = C.base; }
    var ABAS = [['painel', 'Painel'], ['plano', 'Plano de compras'], ['solicitacoes', 'Solicitações'], ['cotacoes', 'Cotações'], ['pedidos', 'Pedidos'], ['recebimento', 'Recebimento e notas'], ['contratos', 'Contratos'], ['financeiro', 'Financeiro'], ['fornecedores', 'Fornecedores'], ['controle', 'Controle orçamentário'], ['relatorios', 'Relatórios'], ['auditoria', 'Auditoria'], ['alcadas', 'Alçadas'], ['historico', 'Histórico']];
    var HELP = {
        painel: 'Origem e situação do plano de compras: o orçamento aprovado, o plano vigente (fotografia imutável) e o que está pendente. Cada plano novo supera o anterior sem alterá-lo.',
        plano: 'Itens do plano com quantidade orçada, já solicitada e saldo. A quantidade orçada é a líquida do orçamento (já descontados estoque e pedidos a receber na data da geração).',
        solicitacoes: 'Solicitações de compra geradas do plano, com numeração própria (S{centro}/{sequência}). O saldo de cada item é controlado aqui; o cadastro antigo recebe só uma cópia enquanto o recebimento antigo estiver em uso.',
        recebimento: 'Recebimento da mercadoria e nota fiscal de compra. Receba contra o pedido emitido (com ou sem nota) e lance a nota por XML ou manual: a nota gera os títulos a pagar no financeiro, um por parcela. Cancelar a nota (sem parcela paga) exclui os títulos e devolve o saldo do pedido.',
        cotacoes: 'Cotação a partir de itens das solicitações: convide fornecedores, registre as propostas (com documento), compare no mapa e adjudique por item. A adjudicação é aprovada por alçada, por quem não a propôs.',
        pedidos: 'Pedidos gerados da cotação adjudicada. Pedido que faz o comprometido passar do orçado do item aguarda aprovação de estouro por alçada. Emitido, vai ao cadastro de compras (recebimento e nota seguem lá).',
        contratos: 'Contratos de empreitada, serviço e fornecimento com itens do plano, cronograma físico-financeiro, retenção e garantia. Aprovação por alçada, minuta imutável, assinaturas registradas com hash e aditivos controlados.',
        financeiro: 'Parcelas dos contratos: liberação por condição cumprida e alçada, título a pagar no financeiro (líquido da retenção, sem duplicar), retenção e sua liberação, pagamentos sincronizados e leitura dos pedidos.',
        fornecedores: 'Qualificação de fornecedores: certidões com validade, aprovação, bloqueio e avaliação de desempenho. Fornecedor irregular não entra em cotação, pedido, contrato nem recebe pagamento liberado, salvo exceção justificada.',
        relatorios: 'Relatórios gerenciais do módulo: plano, solicitações, cotações, pedidos, contratos, financeiro, controle orçamentário, fornecedores e decisões fora do padrão. Cada geração e exportação CSV fica registrada com quem, quando, filtros e hash.',
        auditoria: 'Trilha de auditoria filtrável e conferência de integridade (somente leitura): hashes do plano, adjudicações, minutas e aditivos, arquivos, pedidos, contratos, títulos no financeiro, retenção, estouros e segregação de funções.',
        controle: 'Orçado do plano × solicitado × comprometido (pedidos) por item, com alerta de estouro.',
        alcadas: 'Quem pode aprovar cada exceção de compra (valor adjudicado, preço acima do orçado e vencedor acima do menor preço) e até quanto.',
        historico: 'Auditoria: quem fez o quê, quando, com qual origem e justificativa.'
    };
    function mil(v) { return v === null || v === undefined ? '—' : (v >= 1000000 ? 'R$ ' + dec(v / 1000000, 2) + ' mi' : 'R$ ' + dec(v / 1000, 0) + ' mil'); }
    function q4(v) { return dec(v, 4).replace(/,?0+$/, '').replace(/,$/, ''); }
    function mesFmt(m) { var p = String(m || '').split('-'); return p.length === 2 ? p[1] + '/' + p[0] : (m || '—'); }
    var COR_PL = {VIGENTE: 'green', SUPERADO: '', CANCELADO: 'red'};

    function render() {
        if (S.inline) {
            $('#supPainel .tz-tab').removeClass('active').filter('[data-tab="' + S.tab + '"]').addClass('active');
            $('#supDetalhe').removeClass('tz-hide').html('<div class="tz-card tz-conteudo"><div class="tz-body" id="supAba"></div></div>');
            $('#supAba').html(aba());
            return;
        }
        var d = S.d, e = d.empreendimento;
        var h = '<div class="tz-head"><div><h1>' + esc(e.codigo) + ' • ' + esc(e.nome) + '</h1><p>' + esc(e.endereco || '') + '</p></div><div class="tz-actions">' + seletorEmp() + btn('id="supVoltar"', 'Painel', '', 'fa-arrow-left') + '</div></div>';
        h += '<div class="tz-card tz-flow">' + $.map(passos(), function (p, i) { return '<div class="tz-step ' + (p.feito ? 'done' : (p.atual ? 'current' : '')) + '"' + (p.aba ? ' data-aba="' + p.aba + '" style="cursor:pointer"' : '') + '>' + (i + 1) + '. ' + esc(p.nome) + '</div>'; }).join('<span class="tz-arrow">→</span>') + '</div>';
        h += '<div class="tz-card"><div class="tz-tabs">' + $.map(ABAS, function (a) { return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</div><div class="tz-body" id="supAba"></div></div>';
        $('#supDetalhe').html(h); $('#supAba').html(aba());
        $('#supEmpSel').each(function () { selectPesquisavel(this); });
    }
    function passos() {
        var d = S.d, p = [{nome: 'Orçamento aprovado', feito: !!d.orcamento, aba: 'painel'}, {nome: 'Plano de compras gerado', feito: !!d.plano_vigente, aba: 'plano'}, {nome: 'Solicitações', feito: d.kpis.solicitacoes_ativas > 0, aba: 'solicitacoes'}, {nome: 'Cotação', feito: d.kpis.cotacoes_adjudicadas > 0, aba: 'cotacoes'}, {nome: 'Pedidos', feito: d.kpis.pedidos_ativos > 0, aba: 'pedidos'}, {nome: 'Contratos', feito: d.kpis.contratos_ativos > 0, aba: 'contratos'}];
        var a = false; $.each(p, function (i, x) { x.atual = false; if (!x.feito && !a) { x.atual = true; a = true; } }); return p;
    }
    function ajuda() {
        var t = HELP[S.tab]; if (!t) return '';
        return S.dicas ? '<div class="tz-dica"><i class="fas fa-info-circle"></i><div>' + esc(t) + ' <a href="#" data-dicas="0">ocultar dicas</a></div></div>' : '<div style="text-align:right;margin-bottom:6px"><a href="#" class="tz-dica-link" data-dicas="1"><i class="fas fa-question-circle"></i> mostrar dicas</a></div>';
    }
    function aba() { var f = {painel: tPainel, plano: tPlano, solicitacoes: tSolicitacoes, cotacoes: tCotacoes, pedidos: tPedidos, recebimento: tRecebimento, contratos: tContratos, financeiro: tFinanceiro, fornecedores: tFornecedores, controle: tControle, relatorios: tRelatorios, auditoria: tAuditoria, alcadas: tAlcadas, historico: tHistorico}[S.tab]; return f ? ajuda() + f() : ''; }
    function refaz() { $('#supAba').html(aba()); }
    $(document).on('click', '[data-dicas]', function (e) { e.preventDefault(); S.dicas = String($(this).data('dicas')) === '1'; try { localStorage.setItem('supDicas2', S.dicas ? '1' : '0'); } catch (x) {} refaz(); });
    $(document).on('click', '#supPainel tr.clk', function () { abrir($(this).data('id')); });
    $(document).on('click', '#supVoltar', voltar);
    $(document).on('click', '.tz-tab', function () { var t1 = $(this).data('tab'); S.tab = t1; if (S.inline && (!S.d || String(S.id) !== String($('#supEmpFiltro').val()))) { var id = Number($('#supEmpFiltro').val()); if (!id) { Swal.fire({title: 'Escolha o empreendimento', text: 'Selecione o empreendimento no filtro e clique na aba de novo.', type: 'info', icon: 'info'}); return; } abrir(id); S.tab = t1; return; } render(); });
    $(document).on('click', '.tz-step[data-aba]', function () { S.tab = $(this).data('aba'); render(); });

    /* ------------------------------------------------------------------ painel */
    function tPainel() {
        var d = S.d, k = d.kpis, o = d.orcamento, v = $.grep(d.planos, function (p) { return p.id == d.plano_vigente; })[0];
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(5,1fr);margin-bottom:12px"><div><span>Orçamento aprovado</span><b>' + (o ? 'V' + o.versao : '—') + '</b><small class="tz-sub">' + (o ? brl(o.total) : 'Sem orçamento aprovado') + '</small></div><div><span>Plano vigente</span><b>' + (v ? 'V' + v.versao : '—') + '</b></div><div><span>Itens do plano</span><b>' + k.itens + '</b><small class="tz-sub">' + k.com_saldo + ' com saldo</small></div><div><span>Estimado</span><b>' + mil(k.valor_plano) + '</b><small class="tz-sub">solicitado ' + mil(k.valor_solicitado) + '</small></div><div><span>Solicitações ativas</span><b>' + k.solicitacoes_ativas + '</b></div></div>';
        var bl = [];
        var manual = v && !v.orc_id, semOrc = !!(d.pendencias_plano || []).length;
        if (!o) bl.push(['Sem orçamento aprovado', manual ? 'O plano vigente não tem orçamento: os itens são digitados na aba Plano de compras.' : 'Você pode gerar o plano sem orçamento e digitar os itens.']);
        $.each(d.pendencias_plano || [], function (i, m) { if (o) bl.push(['Orçamento não está pronto', m]); });
        if (d.desatualizado) bl.push(manual ? ['Plano sem orçamento', 'Já há orçamento aprovado. Gerar novo plano substitui o plano digitado.'] : ['Plano desatualizado', 'Há orçamento aprovado mais novo que o usado no plano vigente. Gere um novo plano.']);
        if (k.sem_produto) bl.push([k.sem_produto + ' material(is) sem produto vinculado', 'Não podem ser solicitados. Vincule o produto no orçamento e gere o plano de novo.']);
        if (k.contratacoes) bl.push([k.contratacoes + ' item(ns) de contratação', 'Serviços não viram solicitação de compra: seguem para contratos (próximas etapas do módulo).']);
        h += sec('Situação e alertas', can('planejar_compras') && !(semOrc && v) ? btn('id="supGerarPlano"', v ? 'Gerar novo plano' : (semOrc ? 'Gerar plano sem orçamento' : 'Gerar plano de compras'), 'primary sm', 'fa-clipboard-list') : '') + '<div class="tz-list">' + (bl.length ? $.map(bl, function (b) { return '<div class="tz-item"><div class="tz-mark x">!</div><div><b>' + esc(b[0]) + '</b><div class="tz-sub">' + esc(b[1]) + '</div></div></div>'; }).join('') : '<div class="tz-sub" style="padding:10px">Nenhum alerta.</div>') + '</div>';
        return h;
    }
    $(document).on('click', '#supGerarPlano', function () {
        var d = S.d;
        if ((d.pendencias_plano || []).length) {
            formModal('Gerar plano sem orçamento', [{n: 'motivo', l: 'Motivo / observação (opcional)', c: 'full', t: 'textarea', rows: 2}], {}, function (x) { return processando(req('POST', eu(S.id, '/plano/sem-orcamento'), x)); }, {sm: true, ok: 'Gerar', aviso: 'Cria um plano vazio, sem vínculo com orçamento. Os itens são digitados por você na aba Plano de compras.', depois: function () { return carregar(S.id).then(function () { S.planoId = null; S.tab = 'plano'; render(); }); }});
            return;
        }
        formModal('Gerar plano de compras', [{n: 'motivo', l: 'Motivo / observação (opcional)', c: 'full', t: 'textarea', rows: 2}], {}, function (x) { return req('POST', eu(S.id, '/plano'), x); }, {sm: true, ok: 'Gerar', aviso: 'Cria uma fotografia imutável do plano de compras do orçamento aprovado' + (d.orcamento ? ' (V' + d.orcamento.versao + ')' : '') + '. O plano vigente, se houver, passa a superado; as solicitações já feitas continuam valendo.'});
    });

    /* ------------------------------------------------------------------ plano */
    function planoSel() { var d = S.d; return sel1(d.planos, S.planoId || d.plano_vigente) || d.planos[0]; }
    function tPlano() {
        var d = S.d, p = planoSel(); if (!p) return '<div class="tz-sub" style="padding:20px">Nenhum plano gerado ainda.</div>';
        var vig = p.id == d.plano_vigente, ed = can('solicitar') && vig, man = can('planejar_compras') && vig && !p.orc_id;
        var h = sec('Planos', '') + tabela(['Versão', 'Orçamento', 'Itens', 'Estimado', 'Gerado', 'Situação', ''], $.map(d.planos, function (x) {
            return '<tr' + (x.id == p.id ? ' style="background:#eaf3ff"' : '') + '><td><b>V' + x.versao + '</b></td><td>' + (x.orc_id ? 'V' + x.orc_versao : 'Sem orçamento') + '</td><td>' + x.itens_qtd + '</td><td class="tz-nw">' + brl(x.total_estimado) + '</td><td>' + fmtDH(x.created_at) + '<div class="tz-sub">' + esc(x.usuario || '') + '</div></td><td>' + badge(C.situacoesPlano[x.situacao], COR_PL[x.situacao]) + '</td><td class="tz-ib">' + btn('data-plano="' + x.id + '"', 'Abrir') + '</td></tr>';
        }), '');
        h += sec('Itens do plano V' + p.versao + (ed ? '' : ' (somente consulta)'), (man ? btn('id="supNovoItem"', 'Incluir item', 'sm', 'fa-plus') : '') + (ed ? btn('id="supNovaSol"', 'Nova solicitação', 'primary sm', 'fa-shopping-cart') : '')) +
            '<div class="tz-sub" style="margin-bottom:6px">Hash ' + esc(String(p.hash_conteudo).substr(0, 16)) + '…' + (p.orc_id ? ' · ' + p.itens_ignorados + ' linha(s) do orçamento sem quantidade a comprar não entraram.' : ' · plano sem orçamento, com itens digitados.') + '</div>' +
            tabela(['Mês', 'Tipo', 'Descrição', 'Un.', p.orc_id ? 'Orçado' : 'Quantidade', 'Solicitado', 'Saldo', 'Estimado'].concat(man ? [''] : []), $.map(p.itens, function (i) {
                return '<tr><td>' + mesFmt(i.mes) + '</td><td>' + esc(C.tiposItem[i.tipo] || i.tipo) + (i.sem_produto == 1 ? ' ' + badge('sem produto', 'red') : '') + '</td><td>' + esc(i.descricao) + '</td><td>' + esc(i.unidade) + '</td><td class="tz-nw">' + q4(i.qtd_orcada) + '</td><td class="tz-nw">' + q4(i.solicitado) + '</td><td class="tz-nw"><b' + (i.saldo <= 0 ? ' style="color:#c0392b"' : '') + '>' + q4(i.saldo) + '</b></td><td class="tz-nw">' + brl(i.valor_estimado) + '</td>' + (man ? '<td class="tz-ib">' + btn('data-delitem="' + i.id + '"', 'Excluir') + '</td>' : '') + '</tr>';
            }), man ? 'Plano sem itens. Use o botão Incluir item.' : 'Plano sem itens.');
        return h;
    }
    $(document).on('click', '[data-plano]', function () { S.planoId = Number($(this).data('plano')); refaz(); });
    /** Indicador de processando: o alerta de sucesso ou erro que vem depois substitui este. */
    function processando(chamada) {
        Swal.fire({title: 'Processando...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
        return chamada;
    }
    function recarregarPlano() { return carregar(S.id).then(function () { S.tab = 'plano'; render(); }); }
    $(document).on('click', '#supNovoItem', function () {
        var m = formModal('Incluir item no plano', [
            {n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposItem), vazio: false},
            {n: 'prod_id', l: 'Produto (obrigatório para material)', c: 'full', ro: true, ph: 'código do produto escolhido'},
            {n: 'descricao', l: 'Descrição', c: 'full', max: 200},
            {n: 'unidade', l: 'Unidade', c: 'mid', max: 10},
            {n: 'mes', l: 'Mês da necessidade', c: 'mid', t: 'month'},
            {n: 'quantidade', l: 'Quantidade', c: 'mid'},
            {n: 'valor_estimado', l: 'Valor estimado total (R$)', c: 'mid', t: 'money'}
        ], {tipo: 'MATERIAL', mes: String(S.d.hoje).slice(0, 7)}, function (x) { return processando(req('POST', eu(S.id, '/plano/itens'), x)); }, {ok: 'Incluir', depois: recarregarPlano});
        var $cod = m.$el.find('[name=prod_id]'), $w = $cod.closest('.tz-f').addClass('tz-busca'), t;
        var $q = $('<input class="tz-in" placeholder="Buscar produto por nome ou código" style="margin-bottom:6px">'); $cod.before($q);
        var $l = $('<div class="tz-busca-list tz-hide"></div>').appendTo($w);
        $q.on('input', function () { var v = this.value; clearTimeout(t); if (v.length < 2) { $l.addClass('tz-hide'); return; } t = setTimeout(function () { req('GET', eu(S.id, '/produtos'), {q: v}).then(function (r) { $l.html(r.itens.length ? r.itens.map(function (x) { return '<div data-cod="' + x.Id + '" data-nome="' + esc(x.descricao) + '" data-und="' + esc(x.und) + '">' + esc(x.Id + ' — ' + x.descricao + ' (' + (x.und || '') + ')') + '</div>'; }).join('') : '<div>Nenhum produto encontrado.</div>').removeClass('tz-hide'); }); }, 300); });
        $l.on('click', 'div[data-cod]', function () { $cod.val($(this).data('cod')); $q.val($(this).data('nome')); m.$el.find('[name=descricao]').val($(this).data('nome')); m.$el.find('[name=unidade]').val($(this).data('und')); $l.addClass('tz-hide'); });
        m.$el.find('[name=tipo]').on('change', function () { var mat = this.value === 'MATERIAL'; $w.toggleClass('tz-hide', !mat); if (!mat) { $cod.val(''); $q.val(''); } });
    });
    $(document).on('click', '[data-delitem]', function () {
        var id = $(this).data('delitem');
        confirmar('Excluir item', 'O item sai do plano de compras.', 'Excluir').then(function (sim) {
            if (sim) processando(req('DELETE', eu(S.id, '/plano/itens/' + id))).then(function (r) { recarregarPlano().then(function () { ok(r.message); }); }, erro);
        });
    });

    $(document).on('click', '#supNovaSol', function () {
        var d = S.d, p = planoSel(); if (!p) return;
        var linhas = $.grep(p.itens, function (i) { return i.tipo === 'MATERIAL' && i.sem_produto != 1 && i.prod_id; });
        var corpo = '<div class="tz-alert">Informe a quantidade só dos itens que quer solicitar. A solicitação é registrada aqui, com numeração própria, e o saldo é controlado neste módulo' + (d.limite_excedente !== undefined && P('autorizar_excedente') ? '. Você pode pedir acima do saldo (limite de excesso: ' + (d.limite_excedente === null ? 'sem limite' : dec(d.limite_excedente) + '% do orçado') + ') com justificativa' : '') + '.</div><div class="tz-fg">' + campo({n: 'data_necessidade', l: 'Data de necessidade', c: 'mid', t: 'date'}, {data_necessidade: d.hoje}) + campo({n: 'obs', l: 'Observação', c: 'half', t: 'text', max: 300}, {}) + campo({n: 'justificativa', l: 'Justificativa (obrigatória se houver excedente)', c: 'full', t: 'textarea', rows: 2}, {}) + '</div>' +
            tabela(['Mês', 'Descrição', 'Un.', 'Saldo', 'Quantidade'], $.map(linhas, function (i) { return '<tr><td>' + mesFmt(i.mes) + '</td><td>' + esc(i.descricao) + '</td><td>' + esc(i.unidade) + '</td><td class="tz-nw">' + q4(i.saldo) + '</td><td><input class="tz-in" style="width:110px" data-qtd="' + i.id + '" inputmode="decimal" placeholder="0"></td></tr>'; }), 'Nenhum material com produto vinculado neste plano.');
        modal('Nova solicitação de compra — plano V' + p.versao, corpo, {botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Criar solicitação', cls: 'primary', fn: function (m) {
            var x = coletar(m.$el), it = [];
            m.$el.find('[data-qtd]').each(function () { var v = String($(this).val() || '').trim(); if (v) it.push({plano_item_id: $(this).data('qtd'), quantidade: v}); });
            x.plano_id = p.id; x.itens = it;
            submeter(m, req('POST', eu(S.id, '/solicitacoes'), x), function () { return carregar(S.id).then(function () { S.tab = 'solicitacoes'; render(); }); });
        }}]});
    });

    /* ------------------------------------------------------------------ solicitacoes */
    // Pedido do almoxarifado: as duas saidas ficam na propria linha (cotar ou pedido direto).
    // endereco para onde as telas de cotacao/pedido devem voltar: este empreendimento, aba Solicitacoes
    function voltaUrl() { return location.origin + '/suprimentos?id=' + S.id + '&tab=solicitacoes'; }
    function acoesAlmox(s) {
        var u = '/solicitacao-compra/', rt = '?return_url=' + encodeURIComponent(voltaUrl()), abertas = ['SOLICITADO', 'EM ANALISE', 'PARCIAL'];
        if (s.situacao !== 'ATIVA') return '';
        if (abertas.indexOf(s.status_legado) >= 0 && !s.pedidos) {
            return ibtn('data-ir="' + u + 'cotacao/' + s.legacy_id + rt + '"', 'Cotar com fornecedores', 'sm', 'fa-balance-scale') + ' ' + ibtn('data-ir="' + u + 'analise/' + s.legacy_id + rt + '"', 'Pedido direto', 'primary sm', 'fa-cart-plus');
        }
        return ibtn('data-ir="' + u + 'analise/' + s.legacy_id + rt + '"', 'Ver pedido', 'sm', 'fa-eye');
    }
    // Tudo da antiga tela "Solicitacoes da Engenharia": imprimir, editar e excluir (editar/excluir so sem pedido e ativa)
    function acoesGerais(s) {
        if (!s.legacy_id) return '';
        var u = '/solicitacao-compra/', h = ibtn('data-abrir="' + u + 'relatorio/' + s.legacy_id + '"', 'Imprimir', 'sm', 'fa-print') + ' ';
        if (s.situacao === 'ATIVA' && !s.pedidos) {
            h += ibtn('data-ir="' + u + 'editar/' + s.legacy_id + '?origem=geral&return_url=' + encodeURIComponent(voltaUrl()) + '"', 'Editar', 'sm', 'fa-edit') + ' ';
        }
        return h;
    }
    // Excluir fica sempre como o ultimo icone da linha
    function acoesExcluir(s) {
        if (!s.legacy_id || s.situacao !== 'ATIVA' || s.pedidos) return '';
        return ibtn('data-excluirsol="' + s.legacy_id + '" data-nr="' + esc(s.numero) + '"', 'Excluir', 'danger sm', 'fa-trash') + ' ';
    }
    $(document).on('click', '[data-abrir]', function () { window.open($(this).attr('data-abrir'), '_blank'); });
    $(document).on('click', '[data-excluirsol]', function () {
        var id = $(this).data('excluirsol'), nr = $(this).data('nr');
        confirmar('Excluir solicitação ' + nr + '?', 'A solicitação e todos os seus itens serão excluídos.', 'Sim, excluir').then(function (sim) {
            if (!sim) return;
            processando($.ajax({url: '/solicitacao-compra/excluir/' + id, type: 'POST', dataType: 'json', data: {_method: 'DELETE', _token: $('meta[name="csrf-token"]').attr('content')}})).then(function (r) {
                if (r && r.type && r.type !== 'success') { Swal.fire({type: 'warning', icon: 'warning', title: r.title || 'Atenção', html: r.html || r.message || ''}); return; }
                carregar(S.id).then(function () { S.tab = 'solicitacoes'; render(); ok('Solicitação excluída.'); });
            }, erro);
        });
    });
    $(document).on('click', '[data-ir]', function () { window.location.href = $(this).attr('data-ir'); });
    var SEL = {};   // solicitações do almoxarifado marcadas (id legado => true)
    function almoxAberta(s) { return !!s.origem && s.situacao === 'ATIVA' && ['SOLICITADO', 'EM ANALISE', 'PARCIAL'].indexOf(s.status_legado) >= 0 && !s.pedidos; }
    function selIds() { return $.map(SEL, function (v, k) { return v ? k : null; }); }
    function slTexto(n) { return n ? 'Cotar / pedir (' + n + ')' : 'Cotar / pedir'; }
    // Filtro de status das solicitações: várias opções ao mesmo tempo. Padrão = só o que ainda precisa cotar ou gerar pedido.
    var SL_STATUS = ['SOLICITADO', 'EM ANALISE', 'PARCIAL', 'PEDIDO GERADO', 'CANCELADO'], SL_PEND = ['SOLICITADO', 'EM ANALISE', 'PARCIAL'];
    function slSel() { if (!S.slst) { S.slst = {}; $.each(SL_PEND, function (_, x) { S.slst[x] = true; }); } return S.slst; }
    function slPassa(st) { var m = slSel(), alguma = false; $.each(m, function (_, v) { if (v) alguma = true; }); return !alguma || !!m[st]; }
    function slChips(lista) {
        var m = slSel(), cont = {}; $.each(lista, function (_, s) { var k = s.status_legado || ''; cont[k] = (cont[k] || 0) + 1; });
        return '<span class="sl-lb">Status</span>' + $.map(SL_STATUS, function (x) { return '<button type="button" class="sl-chip' + (m[x] ? ' on' : '') + '" data-slst="' + x + '">' + x + ' <i>' + (cont[x] || 0) + '</i></button>'; }).join('') +
            '<button type="button" class="sl-pre" data-slpre="pend" title="Só o que ainda precisa cotar ou gerar pedido">Pendentes</button><button type="button" class="sl-pre" data-slpre="todos">Todos</button>';
    }
    function tSolicitacoes() {
        var d = S.d, ed = can('solicitar'), lista = d.solicitacoes || [];
        var abertas = $.grep(lista, almoxAberta), n = selIds().length;
        var topo = '<div class="sl-top"><label class="sl-all"><input type="checkbox" id="slTodos"' + (abertas.length && n === abertas.length ? ' checked' : '') + (abertas.length ? '' : ' disabled') + '> <span>Selecionar pedidos do almoxarifado em aberto' + (abertas.length ? ' (' + abertas.length + ')' : '') + '</span></label>' +
            '<button type="button" class="tz-btn primary" id="slAcao"' + (n ? '' : ' disabled') + ' title="Cotação com vários fornecedores ou, com um só fornecedor, pedido direto"><i class="fas fa-balance-scale"></i> <span>' + slTexto(n) + '</span></button></div>';
        var linhas = $.map(lista, function (s) {
            var abre = almoxAberta(s);
            var itens = s.itens || [], mostra = itens.slice(0, 3);
            var its = '<ul>' + $.map(mostra, function (i) { return '<li>' + esc(i.descricao) + ' <span>' + q4(i.quantidade) + ' ' + esc(i.unidade) + '</span></li>'; }).join('') + (itens.length > 3 ? '<li class="mais" title="' + esc($.map(itens, function (i) { return i.descricao; }).join('\n')) + '">+ ' + (itens.length - 3) + (itens.length - 3 === 1 ? ' item' : ' itens') + '</li>' : '') + '</ul>';
            var acoes = acoesGerais(s) + (s.origem ? acoesAlmox(s) : '') + acoesExcluir(s) + (ed && !s.origem && s.situacao === 'ATIVA' && s.status_legado === 'SOLICITADO' && !s.pedidos ? btn('data-supcancel="' + s.id + '"', 'Cancelar', 'danger sm') : '');
            return '<div data-st="' + esc(s.status_legado || '') + '" data-tx="' + esc((s.numero + ' ' + (s.usuario || '') + ' ' + $.map(itens, function (i) { return i.descricao; }).join(' ')).toLowerCase()) + '" class="sl-row' + (abre && SEL[s.legacy_id] ? ' on' : '') + (s.situacao !== 'ATIVA' ? ' off' : '') + '"' + (slPassa(s.status_legado || '') ? '' : ' style="display:none"') + '>' +
                '<div class="sl-ck">' + (abre ? '<input type="checkbox" data-sel="' + s.legacy_id + '"' + (SEL[s.legacy_id] ? ' checked' : '') + '>' : '') + '</div>' +
                '<div class="sl-id"><b>' + esc(s.numero) + '</b>' + (s.excedente == 1 ? ' ' + badge('excedente', 'orange') : '') + (s.origem ? ' ' + badge('almoxarifado', 'blue') : '') + '<div class="tz-sub">' + esc(s.usuario || '') + ' · ' + fmtDH(s.created_at) + '</div></div>' +
                '<div class="sl-it">' + its + '</div>' +
                '<div class="sl-mt"><div><span>Necessidade</span><b>' + fmtData(s.data_necessidade) + '</b></div>' + (s.origem ? '' : '<div><span>Estimado</span><b>' + brl(s.valor_estimado) + '</b></div><div><span>Plano</span><b>V' + s.plano_versao + '</b></div>') + '</div>' +
                '<div class="sl-st">' + badge(C.situacoesSolicitacao[s.situacao], s.situacao === 'ATIVA' ? 'green' : 'red') + '<div class="tz-sub">' + esc(s.status_legado || '') + (s.pedidos ? ' · ' + s.pedidos + ' pedido(s)' : '') + '</div>' + (s.motivo_cancelamento ? '<div class="tz-sub">' + esc(s.motivo_cancelamento) + '</div>' : '') + '</div>' +
                '<div class="sl-ac">' + acoes + '</div></div>';
        });
        var novaDireta = ed ? btn('data-ir="/solicitacao-compra/create?return_url=' + encodeURIComponent(location.href) + '"', 'Nova solicitação', 'primary sm', 'fa-plus') : '';
        var filtro = '<div class="sl-top" style="gap:8px"><input class="tz-in" id="slBusca" placeholder="Buscar por número, item ou solicitante" style="max-width:340px"><div class="sl-chips" id="slChips">' + slChips(lista) + '</div></div>';
        return sec('Solicitações de compra', novaDireta) + filtro + topo + '<div class="sl-list">' + (linhas.length ? linhas.join('') : '<div class="sl-vazio">Nenhuma solicitação. Crie uma a partir do plano de compras ou peça pela tela do almoxarifado.</div>') + '</div>';
    }
    function slAtualiza() {
        var n = selIds().length, total = $('.sl-row:visible .sl-ck input[data-sel]').length;
        $('#slAcao').prop('disabled', !n).find('span').text(slTexto(n));
        $('#slTodos').prop('checked', n > 0 && n === total);
        $('.sl-ck input[data-sel]').each(function () { $(this).closest('.sl-row').toggleClass('on', this.checked); });
    }
    function slFiltra() {
        var t = String($('#slBusca').val() || '').toLowerCase().trim();
        $('.sl-row').each(function () {
            var $r = $(this), ver = (!t || String($r.attr('data-tx')).indexOf(t) >= 0) && slPassa($r.attr('data-st') || '');
            $r.toggle(ver);
            if (!ver) { var $c = $r.find('input[data-sel]'); if ($c.length && $c[0].checked) { $c[0].checked = false; SEL[$c.data('sel')] = false; } }   // escondida não fica marcada
        });
        slAtualiza();
    }
    $(document).on('input', '#slBusca', slFiltra);
    $(document).on('click', '#slChips [data-slst]', function () { var m = slSel(), k = String($(this).data('slst')); m[k] = !m[k]; $('#slChips').html(slChips(S.d.solicitacoes || [])); slFiltra(); });
    $(document).on('click', '#slChips [data-slpre]', function () {
        var pend = $(this).data('slpre') === 'pend'; S.slst = {};
        $.each(pend ? SL_PEND : SL_STATUS, function (_, x) { S.slst[x] = true; });
        $('#slChips').html(slChips(S.d.solicitacoes || [])); slFiltra();
    });
    $(document).on('change', '.sl-ck input[data-sel]', function () { SEL[$(this).data('sel')] = this.checked; slAtualiza(); });
    $(document).on('change', '#slTodos', function () {
        var on = this.checked;
        $('.sl-row:visible .sl-ck input[data-sel]').each(function () { this.checked = on; SEL[$(this).data('sel')] = on; });
        slAtualiza();
    });
    $(document).on('click', '#slAcao', function () {
        var ids = selIds();
        if (ids.length) { window.location.href = '/solicitacao-compra/cotacao/' + ids[0] + '?ids=' + ids.join(',') + '&return_url=' + encodeURIComponent(voltaUrl()); }
    });
    $(document).on('click', '[data-supcancel]', function () {
        var sid = $(this).data('supcancel');
        pedirTexto('Cancelar solicitação', 'Motivo do cancelamento', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/solicitacoes/' + sid + '/cancelar'), {motivo: j})); });
    });

    /* ------------------------------------------------------------------ historico */
    function tHistorico() {
        var d = S.d;
        if (!P('auditar')) return '<div class="tz-sub" style="padding:20px">Sem permissão para ver a trilha de auditoria.</div>';
        return tabela(['Quando', 'Entidade', 'Ação', 'Quem', 'Origem', 'Justificativa'], $.map(d.historico, function (x) { return '<tr><td class="tz-nw">' + fmtDH(x.created_at) + '</td><td>' + esc(x.entidade || '—') + (x.entidade_id ? ' #' + x.entidade_id : '') + '</td><td>' + esc(x.acao) + '</td><td>' + esc(x.usuario || '—') + '</td><td>' + esc(x.origem || '') + '</td><td>' + esc(x.justificativa || '') + '</td></tr>'; }), 'Sem registros.');
    }

    /* ------------------------------------------------------------------ ETAPA 2: cotacoes, mapa comparativo e alcadas */
    var COR_COT = {RASCUNHO: '', ABERTA: 'blue', EM_ANALISE: 'purple', AGUARDA_APROVACAO: 'orange', ADJUDICADA: 'green', CANCELADA: 'red'};
    var COT_PASSOS = ['RASCUNHO', 'ABERTA', 'EM_ANALISE', 'AGUARDA_APROVACAO', 'ADJUDICADA'];
    function hojeIso2() { var x = new Date(); return x.getFullYear() + '-' + ('0' + (x.getMonth() + 1)).slice(-2) + '-' + ('0' + x.getDate()).slice(-2); }
    function pct2(v) { return v === null || v === undefined ? '—' : dec(v, 2) + '%'; }

    /* Cotacoes e pedidos da obra que nao nasceram do plano de compras (mapa de cotacao simples e pedidos do cadastro de compras): somente leitura. */
    // abre na mesma tela e o Voltar da tela aberta retorna para Suprimentos
    function voltaPara(u) {
        return u + (u.indexOf('?') < 0 ? '?' : '&') + 'return_url=' + encodeURIComponent('/suprimentos?id=' + S.id + '&tab=' + S.tab);
    }
    function foraCotacoes() {
        var l = (S.d.fora_plano || {}).cotacoes || []; if (!l.length) return '';
        return sec('Cotações fora do plano de compras', '') + '<div class="tz-sub" style="margin-bottom:6px">Mapas de cotação feitos direto pelas solicitações de compra (links enviados aos fornecedores). Só consulta.</div>' + tabela(['Solicitações', 'Itens', 'Fornecedores', 'Respostas', 'Situação', ''], $.map(l, function (c) {
            return '<tr><td><b>' + esc(c.solicitacoes) + '</b><div class="tz-sub">' + esc(c.nomes.join(', ')) + '</div></td><td>' + c.itens + '</td><td>' + c.fornecedores + '</td><td>' + c.responderam + ' de ' + c.fornecedores + ' <span class="tz-sub">com proposta</span>' + (c.recusaram ? '<div class="tz-sub">' + c.recusaram + ' não vai cotar</div>' : '') + '</td><td>' + badge(c.situacao === 'EM ABERTO' ? 'Em aberto' : 'Encerrada', c.situacao === 'EM ABERTO' ? 'blue' : 'green') + ' ' + badge('Fora do plano', 'orange') + '</td><td class="tz-ib">' + (c.url ? '<a class="tz-btn sm" href="' + esc(voltaPara(c.url)) + '">Abrir mapa</a>' : '') + '</td></tr>';
        }), '');
    }
    function foraPedidos() {
        var l = (S.d.fora_plano || {}).pedidos || []; if (!l.length) return '';
        return sec('Pedidos fora do plano de compras', '') + '<div class="tz-sub" style="margin-bottom:6px">Pedidos gerados direto pelas solicitações de compra, sem passar pela cotação do plano. Só consulta.</div>' + tabela(['Pedido', 'Fornecedor', 'Solicitação', 'Total', 'Recebimento', 'Situação', ''], $.map(l, function (p) {
            return '<tr><td><b>' + esc(p.numero) + '</b><div class="tz-sub">' + esc(p.data || '') + '</div></td><td>' + esc(p.fornecedor) + '</td><td>' + esc(p.solicitacao) + '</td><td class="tz-nw">' + brl(p.total) + (p.frete ? '<div class="tz-sub">frete ' + brl(p.frete) + '</div>' : '') + '</td><td>' + q4(p.qtd_recebida) + ' de ' + q4(p.qtd_pedida) + '</td><td>' + badge(p.status || '—', '') + ' ' + badge('Fora do plano', 'orange') + '</td><td class="tz-ib"><a class="tz-btn sm" href="' + esc(voltaPara(p.url)) + '">Abrir</a></td></tr>';
        }), '');
    }
    // Cotações: uma lista só (do plano e de fora do plano), com filtro por situação. Padrão = só as em aberto.
    var COT_ABERTA = {RASCUNHO: 1, ABERTA: 1, EM_ANALISE: 1, AGUARDA_APROVACAO: 1};
    function cotLinhas() {
        var d = S.d, fora = (d.fora_plano || {}).cotacoes || [], out = [];
        $.each(d.cotacoes || [], function (_, c) {
            var f = c.mapa.fornecedores.length, v = c.mapa.validas;
            out.push({aberta: !!COT_ABERTA[c.situacao], origem: 'plano', titulo: c.numero, sub: c.descricao, itens: c.mapa.itens.length, forn: f, resp: v, recusou: 0,
                valor: (c.situacao === 'ADJUDICADA' || c.situacao === 'AGUARDA_APROVACAO') ? '<b>' + brl(c.valor_adjudicado) + '</b><div class="tz-sub">adjudicado</div>' : '<span>' + brl(c.valor_orcado) + '</span><div class="tz-sub">orçado</div>',
                sit: badge(C.situacoesCotacao[c.situacao], COR_COT[c.situacao]), acao: btn('data-cot="' + c.id + '"', 'Abrir')});
        });
        $.each(fora, function (_, c) {
            var ab = c.situacao === 'EM ABERTO';
            out.push({aberta: ab, origem: 'fora', titulo: c.solicitacoes, sub: (c.nomes || []).join(', '), itens: c.itens, forn: c.fornecedores, resp: c.responderam, recusou: c.recusaram || 0, valor: '<span class="tz-sub">—</span>',
                sit: badge(ab ? 'Em aberto' : 'Encerrada', ab ? 'blue' : 'green') + ' ' + badge('Fora do plano', 'orange'),
                acao: c.url ? '<a class="tz-btn sm" href="' + esc(voltaPara(c.url)) + '">Abrir mapa</a>' : ''});
        });
        return out;
    }
    function cotChips(todas) {
        var f = S.cotf || 'abertas', n = {abertas: 0, encerradas: 0, todas: todas.length};
        $.each(todas, function (_, x) { if (x.aberta) n.abertas++; else n.encerradas++; });
        return '<span class="sl-lb">Mostrar</span>' + $.map([['abertas', 'Em aberto'], ['encerradas', 'Encerradas'], ['todas', 'Todas']], function (o) { return '<button type="button" class="sl-chip' + (f === o[0] ? ' on' : '') + '" data-cotf="' + o[0] + '">' + o[1] + ' <i>' + n[o[0]] + '</i></button>'; }).join('');
    }
    function tCotacoes() {
        var d = S.d, k = d.kpis, ed = can('cotar'), todas = cotLinhas(), f = S.cotf || 'abertas';
        var lista = $.grep(todas, function (x) { return f === 'todas' || (f === 'abertas' ? x.aberta : !x.aberta); });
        var h = '';
        var filtro = '<div class="sl-top" style="gap:8px"><div class="sl-chips" id="cotChips">' + cotChips(todas) + '</div></div>';
        return h + sec('Cotações', ed ? btn('id="supNovaCot"', 'Nova cotação', 'primary sm', 'fa-balance-scale') : '') + filtro + tabela(['Cotação', 'Itens', 'Propostas', 'Valor', 'Situação', ''], $.map(lista, function (x) {
            var pct = x.forn ? Math.round(100 * x.resp / x.forn) : 0;
            return '<tr><td><b>' + esc(x.titulo) + '</b><div class="tz-sub">' + esc(x.sub) + '</div></td><td>' + x.itens + '</td>' +
                '<td><div class="cot-prog"><div class="cot-bar"><i style="width:' + pct + '%"></i></div><span>' + x.resp + ' de ' + x.forn + '</span></div>' + (x.recusou ? '<div class="tz-sub">' + x.recusou + ' não vai cotar</div>' : '') + '</td>' +
                '<td class="tz-nw">' + x.valor + '</td><td>' + x.sit + '</td><td class="tz-ib">' + x.acao + '</td></tr>';
        }), f === 'abertas' && todas.length ? 'Nenhuma cotação em aberto. Use "Todas" para ver as encerradas.' : 'Nenhuma cotação. Crie uma a partir dos itens das solicitações.');
    }
    $(document).on('click', '#cotChips [data-cotf]', function () { S.cotf = String($(this).data('cotf')); $('#supAba').html(aba()); });
    $(document).on('click', '[data-cot]', function () { abrirCotacao(Number($(this).data('cot'))); });
    $(document).on('click', '#supNovaCot', function () {
        var d = S.d, livres = $.grep(d.itens_disponiveis || [], function (i) { return !i.cotacao; });
        if (!livres.length) {
            // Sem itens do plano: vai direto para a lista de solicitações, onde o pedido é gerado.
            window.location.href = '/solicitacao-compra';
            return;
        }
        var nomeCot = livres[0].descricao + (livres.length > 1 ? ' e mais ' + (livres.length - 1) + ' item(ns)' : '');
        var corpo = '<div class="tz-fg">' + campo({n: 'descricao', l: 'Descrição da cotação', c: 'full', t: 'text', max: 150}, {descricao: nomeCot.substring(0, 150)}) + campo({n: 'prazo_resposta', l: 'Prazo de resposta', c: 'mid', t: 'date'}, {}) + '</div>' +
            tabela(['', 'Solicitação', 'Item', 'Mês', 'Quantidade'], $.map(d.itens_disponiveis || [], function (i) { return '<tr><td><input type="checkbox" data-it="' + i.id + '"' + (i.cotacao ? ' disabled' : ' checked') + '></td><td>' + esc(i.solicitacao) + '</td><td>' + esc(i.descricao) + (i.cotacao ? ' ' + badge('em ' + i.cotacao, 'orange') : '') + '</td><td>' + mesFmt(i.mes) + '</td><td class="tz-nw">' + q4(i.quantidade) + ' ' + esc(i.unidade) + '</td></tr>'; }), 'Não há itens de solicitação disponíveis para cotar.');
        modal('Nova cotação', corpo, {botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Criar cotação', cls: 'primary', fn: function (m) {
            var x = coletar(m.$el); x.itens = m.$el.find('[data-it]:checked').map(function () { return Number($(this).data('it')); }).get();
            submeter(m, req('POST', eu(S.id, '/cotacoes'), x), function (r) { return carregar(S.id).then(function () { S.tab = 'cotacoes'; render(); if (r && r.id) abrirCotacao(r.id); }); });
        }}]});
    });

    function cotRecarrega(cid) { $('.tz-modal-bg').last().remove(); return carregar(S.id).then(function () { S.tab = 'cotacoes'; render(); abrirCotacao(cid); }); }
    function abrirCotacao(cid) {
        var c = sel1(S.d.cotacoes, cid); if (!c) return; var sit = c.situacao, m = c.mapa, pr = function (a) { return P(a); }, idx = COT_PASSOS.indexOf(sit);
        var passos = '<div class="tz-flow" style="padding:8px 0;border:0">' + $.map(COT_PASSOS, function (s, i) { return '<div class="tz-step ' + (idx > i || sit === 'ADJUDICADA' ? 'done' : (idx === i ? 'current' : '')) + '">' + esc(C.situacoesCotacao[s]) + '</div>'; }).join('') + '</div>';
        var fim = ['ADJUDICADA', 'CANCELADA'].indexOf(sit) >= 0;
        var corpo = passos + '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesCotacao[sit], COR_COT[sit]) + '</b></div><div><span>Orçado</span><b>' + brl(c.valor_orcado) + '</b></div><div><span>Propostas válidas</span><b>' + m.validas + ' (' + m.completas + ' completas)</b></div><div><span>Adjudicado</span><b>' + (c.valor_adjudicado > 0 ? brl(c.valor_adjudicado) : '—') + '</b></div></div>';
        if (c.dispensa_minimo) corpo += '<div class="tz-alert" style="margin-top:8px"><b>Mínimo de propostas dispensado:</b> ' + esc(c.dispensa_minimo) + '</div>';
        if (c.parecer) corpo += '<div class="tz-sub" style="margin-top:6px"><b>Decisão:</b> ' + esc(c.parecer) + ' — ' + esc(c.decidido_por || '') + ' · ' + fmtDH(c.decidido_em) + '</div>';
        // fornecedores
        corpo += '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Fornecedores</h3>' + tabela(['Fornecedor', 'Situação', 'Prazo', 'Condição', 'Frete', 'Total', 'Score', 'Documentos', ''], $.map(m.fornecedores, function (f) {
            var ac = '';
            if (sit === 'ABERTA' && pr('cotar')) ac += btn('data-cotprop="' + f.id + '"', f.situacao === 'RESPONDEU' ? 'Revisar proposta' : 'Registrar proposta') + btn('data-cotdoc="' + f.id + '"', 'Anexar');
            else if (sit === 'EM_ANALISE' && pr('cotar')) ac += btn('data-cotdoc="' + f.id + '"', 'Anexar');
            if (sit === 'RASCUNHO' && pr('cotar')) ac += btn('data-cotrem="' + f.id + '"', 'Remover', 'danger sm');
            return '<tr><td><b>' + esc(f.nome) + '</b></td><td>' + badge(C.situacoesFornecedorCotacao[f.situacao], f.situacao === 'RESPONDEU' ? 'green' : (f.situacao === 'DECLINOU' ? 'red' : '')) + (f.motivo_declinio ? '<div class="tz-sub">' + esc(f.motivo_declinio) + '</div>' : '') + '</td><td>' + (f.prazo_entrega_dias !== null && f.prazo_entrega_dias !== undefined ? f.prazo_entrega_dias + ' d' : '—') + '</td><td>' + esc(f.cond_pgto || '—') + '</td><td class="tz-nw">' + (f.situacao === 'RESPONDEU' ? brl(f.frete_valor) : '—') + '</td><td class="tz-nw">' + (f.situacao === 'RESPONDEU' ? '<b>' + brl(f.total) + '</b>' + (f.completo ? '' : '<div class="tz-sub">parcial (' + f.itens_cotados + ' itens)</div>') : '—') + '</td><td>' + (f.score !== null ? '#' + f.posicao + ' · ' + dec(f.score, 1) : '—') + '</td><td>' + $.map(f.documentos, function (x) { return '<a target="_blank" rel="noopener" href="' + eu(S.id, '/cotacoes/documentos/' + x.id) + '">' + esc(x.nome_arquivo) + '</a>'; }).join('<br>') + '</td><td class="tz-ib">' + ac + '</td></tr>';
        }), 'Nenhum fornecedor convidado.');
        // mapa
        var forn = $.grep(m.fornecedores, function (f) { return f.situacao === 'RESPONDEU'; });
        if (forn.length) {
            corpo += '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Mapa comparativo</h3><div class="tz-sub" style="margin-bottom:6px">Valores por item com desconto e IPI. Em verde, o menor preço do item; em vermelho, % acima do orçado. O score (preço ' + '70/prazo 30) apoia a análise, não decide.</div>' +
                tabela(['Item', 'Qtd', 'Orçado un.'].concat($.map(forn, function (f) { return esc(f.nome); })), $.map(m.itens, function (i) {
                    return '<tr><td>' + esc(i.descricao) + (i.ref_legado_unit ? '<div class="tz-sub">ref. cadastro antigo: ' + brl(i.ref_legado_unit) + ' (' + fmtData(i.ref_legado_data) + ')</div>' : '') + '</td><td class="tz-nw">' + q4(i.quantidade) + ' ' + esc(i.unidade) + '</td><td class="tz-nw">' + (i.orcado_unit ? brl(i.orcado_unit) : '—') + '</td>' + $.map(forn, function (f) {
                        var p = i.propostas[f.id]; if (!p) return '<td class="tz-sub">sem preço</td>';
                        return '<td class="tz-nw" style="' + (p.menor ? 'background:#e8f6ee;font-weight:700' : '') + '">' + brl(p.unit_efetivo) + '<div class="tz-sub">total ' + brl(p.total) + '</div>' + (p.acima_orcado_pct > 0 ? '<div style="color:#c0392b;font-size:11px">+' + dec(p.acima_orcado_pct, 1) + '% do orçado</div>' : '') + (!p.menor ? '<div class="tz-sub">+' + dec(p.acima_menor_pct, 1) + '% do menor</div>' : '') + '</td>';
                    }).join('') + '</tr>';
                }).concat(['<tr style="font-weight:800;background:#f4f7fb"><td colspan="3">Total (com frete)</td>' + $.map(forn, function (f) { return '<td class="tz-nw">' + brl(f.total) + '</td>'; }).join('') + '</tr>']), '');
        }
        // adjudicacao proposta / aprovada
        if (c.adjudicacoes.length) {
            corpo += '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Adjudicação' + (sit === 'AGUARDA_APROVACAO' ? ' proposta' : '') + '</h3>' + tabela(['Item', 'Fornecedor', 'Qtd', 'Unitário', 'Valor', 'Frete rateado', 'Total', 'Justificativa'], $.map(c.adjudicacoes, function (a) {
                var it = $.grep(m.itens, function (i) { return i.id == a.cotacao_item_id; })[0] || {}, f = $.grep(m.fornecedores, function (x) { return x.id == a.cotacao_fornecedor_id; })[0] || {};
                return '<tr><td>' + esc(it.descricao || '') + '</td><td>' + esc(f.nome || '') + '</td><td>' + q4(a.quantidade) + '</td><td class="tz-nw">' + brl(a.vlr_unit) + '</td><td class="tz-nw">' + brl(a.valor_item) + '</td><td class="tz-nw">' + brl(a.frete_rateado) + '</td><td class="tz-nw"><b>' + brl(a.valor_total) + '</b></td><td>' + esc(a.justificativa || '') + '</td></tr>';
            }), '') + '<div class="tz-sub" style="margin-top:6px"><b>Alçadas exigidas:</b> ' + $.map(c.alcadas, function (a) { return esc(C.tiposAlcada[a.tipo]) + ' ' + (a.tipo === 'VALOR' ? brl(a.valor) : dec(a.valor, 2) + '%'); }).join(' · ') + (c.adjudicada_por ? ' · proposta por ' + esc(c.adjudicada_por) : '') + (c.hash_adjudicacao ? ' · hash <span class="prj-hash">' + esc(String(c.hash_adjudicacao).substr(0, 16)) + '…</span>' : '') + '</div>';
        }
        var bt = [{t: 'Fechar', fn: function (mm) { mm.close(); }}], url = eu(S.id, '/cotacoes/' + c.id + '/acao'), ac = function (a, extra) { return req('POST', url, $.extend({acao: a}, extra)).then(function (r) { ok(r.message); return cotRecarrega(cid); }, function (xhr) { erro(xhr); }); };
        if (sit === 'RASCUNHO' && pr('cotar')) {
            bt.push({t: 'Convidar fornecedor', fn: function (mm) { mm.close(); formConvidar(c); }}, {t: 'Abrir aos fornecedores', cls: 'primary', fn: function (mm) {
                if (m.fornecedores.length < (S.d.min_propostas || 3)) { mm.close(); pedirTexto('Abrir com poucos fornecedores', 'Justificativa da dispensa do mínimo (exige permissão)', 10).then(function (j) { if (j) formAbrir(c, j); }); } else { mm.close(); formAbrir(c, ''); }
            }});
        }
        if (sit === 'ABERTA' && pr('cotar')) { bt.push({t: 'Convidar fornecedor', fn: function (mm) { mm.close(); formConvidar(c); }}, {t: 'Fechar propostas', cls: 'primary', fn: function (mm) { mm.close(); if (m.validas < (S.d.min_propostas || 3)) pedirTexto('Fechar com poucas propostas', 'Justificativa da dispensa do mínimo (exige permissão)', 10).then(function (j) { if (j) ac('fechar', {dispensa: j}); }); else ac('fechar'); }}); }
        if (sit === 'EM_ANALISE') {
            if (pr('cotar')) bt.push({t: 'Reabrir propostas', fn: function (mm) { mm.close(); pedirTexto('Reabrir cotação', 'Motivo', 10).then(function (j) { if (j) ac('reabrir', {motivo: j}); }); }});
            if (pr('adjudicar') && m.completas) bt.push({t: 'Propor adjudicação', cls: 'primary', fn: function (mm) { mm.close(); formAdjudicar(c); }});
        }
        if (sit === 'AGUARDA_APROVACAO' && pr('aprovar_cotacao')) bt.push({t: 'Aprovar', cls: 'primary', fn: function (mm) { mm.close(); pedirTexto('Aprovar adjudicação', 'Parecer da aprovação', 10).then(function (j) { if (j) ac('aprovar', {parecer: j}); }); }}, {t: 'Reprovar', cls: 'danger', fn: function (mm) { mm.close(); pedirTexto('Reprovar adjudicação', 'Parecer', 10).then(function (j) { if (j) ac('reprovar', {parecer: j}); }); }});
        if (sit === 'ADJUDICADA' && pr('pedir')) bt.push({t: 'Gerar pedidos', cls: 'primary', fn: function (mm) { mm.close(); formGerarPedidos(c); }});
        if (!fim && pr('cotar')) bt.push({t: 'Cancelar cotação', cls: 'danger', fn: function (mm) { mm.close(); pedirTexto('Cancelar cotação', 'Motivo do cancelamento', 10).then(function (j) { if (j) ac('cancelar', {motivo: j}); }); }});
        modal('Cotação ' + c.numero + ' — ' + c.descricao, corpo, {botoes: bt});
    }
    function formAbrir(c, dispensa) {
        formModal('Abrir cotação aos fornecedores', [{n: 'prazo_resposta', l: 'Prazo de resposta', c: 'mid', t: 'date'}], {prazo_resposta: c.prazo_resposta || ''}, function (x) { x.acao = 'abrir'; if (dispensa) x.dispensa = dispensa; return req('POST', eu(S.id, '/cotacoes/' + c.id + '/acao'), x); }, {sm: true, ok: 'Abrir', depois: function () { return carregar(S.id).then(function () { S.tab = 'cotacoes'; render(); abrirCotacao(c.id); }); }});
    }
    function formConvidar(c) {
        var corpo = '<div class="tz-fg"><div class="tz-f full"><label>Buscar fornecedor (nome, CNPJ ou código)</label><input class="tz-in" id="supFornQ" placeholder="Digite ao menos 2 letras"></div></div><div id="supFornRes" class="tz-list" style="margin-top:8px"></div>';
        var m = modal('Convidar fornecedor — ' + c.numero, corpo, {sm: true, botoes: [{t: 'Fechar', fn: function (mm) { mm.close(); abrirCotacao(c.id); }}]}), t;
        m.$el.on('input', '#supFornQ', function () {
            var v = this.value; clearTimeout(t); if (v.length < 2) { $('#supFornRes').html(''); return; }
            t = setTimeout(function () { req('GET', eu(S.id, '/fornecedores'), {q: v}).then(function (r) { $('#supFornRes').html(r.itens.length ? $.map(r.itens, function (x) { return '<div class="tz-item" style="cursor:pointer" data-forn="' + x.Cod + '"><div><b>' + esc(x.Razao) + '</b><div class="tz-sub">cód. ' + x.Cod + (x.Cnpj ? ' · ' + esc(x.Cnpj) : '') + '</div></div></div>'; }).join('') : '<div class="tz-sub">Nenhum fornecedor encontrado.</div>'); }, function (xhr) { erro(xhr); }); }, 300);
        });
        m.$el.on('click', '[data-forn]', function () {
            var cod = Number($(this).data('forn'));
            req('POST', eu(S.id, '/cotacoes/' + c.id + '/fornecedores'), {fornecedor_cli: cod}).then(function (r) { ok(r.message); m.close(); carregar(S.id).then(function () { S.tab = 'cotacoes'; render(); formConvidar(sel1(S.d.cotacoes, c.id)); }); }, function (xhr) { erro(xhr); });
        });
    }
    $(document).on('click', '[data-cotrem]', function () {
        var fid = $(this).data('cotrem'), cid = $.grep(S.d.cotacoes, function (c) { return $.grep(c.mapa.fornecedores, function (f) { return f.id == fid; }).length; })[0].id;
        $('.tz-modal-bg').last().remove(); req('DELETE', eu(S.id, '/cotacoes/' + cid + '/fornecedores/' + fid)).then(function (r) { ok(r.message); cotRecarrega(cid); }, function (xhr) { erro(xhr); });
    });
    $(document).on('click', '[data-cotprop]', function () {
        var fid = Number($(this).data('cotprop')), c = $.grep(S.d.cotacoes, function (x) { return $.grep(x.mapa.fornecedores, function (f) { return f.id == fid; }).length; })[0], f = $.grep(c.mapa.fornecedores, function (x) { return x.id == fid; })[0];
        $('.tz-modal-bg').last().remove();
        var corpo = '<div class="tz-fg">' + campo({n: 'prazo_entrega_dias', l: 'Prazo de entrega (dias)', c: 'mid', t: 'num'}, {prazo_entrega_dias: f.prazo_entrega_dias}) + campo({n: 'frete_valor', l: 'Frete (R$)', c: 'mid', t: 'money'}, {frete_valor: f.frete_valor || '0'}) + campo({n: 'validade_proposta', l: 'Validade da proposta', c: 'mid', t: 'date'}, {validade_proposta: f.validade_proposta || ''}) + campo({n: 'cond_pgto', l: 'Condição de pagamento', c: 'half', t: 'text', max: 120}, {cond_pgto: f.cond_pgto || ''}) + '</div>' +
            tabela(['Item', 'Qtd', 'Preço unit. (R$)', 'Desc. %', 'IPI %'], $.map(c.mapa.itens, function (i) { var p = i.propostas[fid] || {}; return '<tr><td>' + esc(i.descricao) + '<div class="tz-sub">orçado ' + (i.orcado_unit ? brl(i.orcado_unit) : '—') + '</div></td><td class="tz-nw">' + q4(i.quantidade) + ' ' + esc(i.unidade) + '</td><td><input class="tz-in" style="width:110px" data-pu="' + i.id + '" inputmode="decimal" value="' + (p.vlr_unit ? dec(p.vlr_unit, 4).replace(/0+$/, '').replace(/,$/, '') : '') + '"></td><td><input class="tz-in" style="width:70px" data-pd="' + i.id + '" inputmode="decimal" value="' + (p.desconto_pct ? dec(p.desconto_pct) : '') + '"></td><td><input class="tz-in" style="width:70px" data-pi="' + i.id + '" inputmode="decimal" value="' + (p.ipi_pct ? dec(p.ipi_pct) : '') + '"></td></tr>'; }), '');
        modal('Proposta — ' + f.nome, corpo, {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); abrirCotacao(c.id); }}, {t: 'Declinar', cls: 'danger', fn: function (mm) { mm.close(); pedirTexto('Fornecedor declinou', 'Motivo do declínio', 5).then(function (j) { if (j) req('POST', eu(S.id, '/cotacoes/' + c.id + '/fornecedores/' + fid + '/proposta'), {declinar: 1, motivo_declinio: j}).then(function (r) { ok(r.message); cotRecarrega(c.id); }, function (xhr) { erro(xhr); }); else abrirCotacao(c.id); }); }}, {t: 'Salvar proposta', cls: 'primary', fn: function (mm) {
            var x = coletar(mm.$el); x.precos = {};
            mm.$el.find('[data-pu]').each(function () { var iid = $(this).data('pu'); x.precos[iid] = {vlr_unit: $(this).val(), desconto_pct: mm.$el.find('[data-pd="' + iid + '"]').val(), ipi_pct: mm.$el.find('[data-pi="' + iid + '"]').val()}; });
            submeter(mm, req('POST', eu(S.id, '/cotacoes/' + c.id + '/fornecedores/' + fid + '/proposta'), x), function () { return carregar(S.id).then(function () { S.tab = 'cotacoes'; render(); abrirCotacao(c.id); }); });
        }}]});
    });
    $(document).on('click', '[data-cotdoc]', function () {
        var fid = Number($(this).data('cotdoc')), c = $.grep(S.d.cotacoes, function (x) { return $.grep(x.mapa.fornecedores, function (f) { return f.id == fid; }).length; })[0];
        $('.tz-modal-bg').last().remove();
        formModal('Documento da proposta', [{n: 'arquivo', l: 'Arquivo (PDF, JPG ou PNG, até 20 MB)', c: 'full', t: 'file'}], {}, function (x, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); return req('POST', eu(S.id, '/cotacoes/' + c.id + '/fornecedores/' + fid + '/documentos'), null, fd);
        }, {sm: true, ok: 'Enviar', depois: function () { return carregar(S.id).then(function () { S.tab = 'cotacoes'; render(); abrirCotacao(c.id); }); }, aviso: 'O arquivo recebe SHA-256 e fica preservado junto à proposta.'});
    });
    function formAdjudicar(c) {
        var forn = $.grep(c.mapa.fornecedores, function (f) { return f.situacao === 'RESPONDEU'; });
        var corpo = '<div class="tz-alert">Escolha o vencedor de cada item. Se não for o menor preço, a justificativa é obrigatória. A proposta vai para aprovação por alçada (valor, preço acima do orçado e acima do menor preço); quem propõe não aprova.</div>' + tabela(['Item', 'Vencedor', 'Justificativa (se não for o menor preço)'], $.map(c.mapa.itens, function (i) {
            var melhor = null; $.each(forn, function (k, f) { var p = i.propostas[f.id]; if (p && p.menor && !melhor) melhor = f.id; });
            return '<tr><td>' + esc(i.descricao) + '<div class="tz-sub">' + q4(i.quantidade) + ' ' + esc(i.unidade) + '</div></td><td><select class="tz-sel sem-chosen" data-av="' + i.id + '">' + $.map(forn, function (f) { var p = i.propostas[f.id]; return p ? '<option value="' + f.id + '"' + (f.id === melhor ? ' selected' : '') + '>' + esc(f.nome) + ' — ' + brl(p.total) + (p.menor ? ' (menor)' : '') + '</option>' : ''; }).join('') + '</select></td><td><input class="tz-in" data-aj="' + i.id + '" placeholder="Obrigatória se não for o menor"></td></tr>';
        }), '');
        modal('Propor adjudicação — ' + c.numero, corpo, {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); abrirCotacao(c.id); }}, {t: 'Propor', cls: 'primary', fn: function (mm) {
            var it = {}; mm.$el.find('[data-av]').each(function () { var iid = $(this).data('av'); it[iid] = {fornecedor_id: $(this).val(), justificativa: mm.$el.find('[data-aj="' + iid + '"]').val()}; });
            submeter(mm, req('POST', eu(S.id, '/cotacoes/' + c.id + '/acao'), {acao: 'adjudicar', itens: it}), function () { return carregar(S.id).then(function () { S.tab = 'cotacoes'; render(); abrirCotacao(c.id); }); });
        }}]});
    }

    /* ---------------- alcadas */
    function tAlcadas() {
        var d = S.d, ed = P('alcadas');
        return sec('Alçadas de compra', ed ? btn('id="supNovaAlc"', 'Nova alçada', 'primary sm', 'fa-plus') : '') + '<div class="tz-sub" style="margin-bottom:6px">Quem pode aprovar cada tipo de exceção e até quanto. Valor adjudicado em R$; preço acima do orçado e vencedor acima do menor preço em %. Administradores aprovam qualquer valor.</div>' + tabela(['Usuário', 'Tipo', 'Limite', 'Escopo', 'Situação', ''], $.map(d.alcadas || [], function (a) {
            return '<tr><td>' + esc(a.usuario_nome) + '</td><td>' + esc(C.tiposAlcada[a.tipo_operacao] || a.tipo_operacao) + '</td><td class="tz-nw">' + (a.tipo_operacao === 'VALOR' ? brl(a.limite) : dec(a.limite, 2) + '%') + '</td><td>' + (a.emp_id ? 'Este empreendimento' : 'Todos') + '</td><td>' + (a.ativo == 1 ? badge('Ativa', 'green') : badge('Inativa', '')) + '</td><td class="tz-ib">' + (ed ? btn('data-alcdel="' + a.id + '"', 'Excluir', 'danger sm') : '') + '</td></tr>';
        }), 'Nenhuma alçada cadastrada: só administradores aprovam adjudicações.');
    }
    $(document).on('click', '#supNovaAlc', function () {
        var us = $.map(S.d.usuarios || {}, function (n, id) { return {id: id, nome: n}; });
        formModal('Nova alçada de compra', [{n: 'usuario_id', l: 'Usuário', c: 'half', t: 'select', o: us}, {n: 'tipo_operacao', l: 'Tipo', c: 'half', t: 'select', o: tiposO(C.tiposAlcada), vazio: false}, {n: 'limite', l: 'Limite (R$ ou %, conforme o tipo)', c: 'mid', t: 'money'}, {n: 'perfil', l: 'Perfil (opcional)', c: 'mid', t: 'text', max: 60}], {tipo_operacao: 'VALOR'}, function (x) { return req('POST', eu(S.id, '/alcadas'), x); }, {sm: true, ok: 'Salvar'});
    });
    $(document).on('click', '[data-alcdel]', function () {
        var id = $(this).data('alcdel'); confirmar('Excluir alçada', 'O usuário deixa de poder aprovar este tipo de exceção.', 'Excluir').then(function (r) { if (r) agir(req('DELETE', eu(S.id, '/alcadas/' + id))); });
    });

    /* ------------------------------------------------------------------ ETAPA 3: pedidos e controle orcamentario */
    var COR_PED = {GERADO: '', AGUARDA_APROVACAO: 'orange', APROVADO: 'blue', EMITIDO: 'green', CANCELADO: 'red'};
    // Pedidos: uma lista só (do plano e de fora do plano), com filtro por situação. Padrão = só os em aberto.
    function pedLinhas() {
        var d = S.d, fora = (d.fora_plano || {}).pedidos || [], out = [];
        function recebido(pedida, rec) { return Number(pedida) > 0 && Number(rec) >= Number(pedida) - 0.0001; }
        $.each(d.pedidos || [], function (_, p) {
            var enc = p.situacao === 'CANCELADO' || (p.pedido_id && recebido(p.qtd_pedida, p.qtd_recebida));
            out.push({aberta: !enc, aprova: p.situacao === 'AGUARDA_APROVACAO', origem: 'plano', numero: p.numero, sub: p.nr_pedido ? 'compras: ' + p.nr_pedido : '', fornecedor: p.fornecedor_nome,
                orig: p.cotacao_numero, origsub: p.solicitacao_numero, total: p.total, frete: p.frete, estouro: p.estouro_valor > 0 ? p.estouro_valor : 0,
                pedida: p.pedido_id ? p.qtd_pedida : null, rec: p.qtd_recebida, st: p.pedido_id ? (p.legado_status || '') : '',
                sit: badge(C.situacoesPedido[p.situacao], COR_PED[p.situacao]), acao: btn('data-ped="' + p.id + '"', 'Abrir')});
        });
        $.each(fora, function (_, p) {
            var enc = String(p.status || '').toUpperCase() === 'CANCELADO' || recebido(p.qtd_pedida, p.qtd_recebida);
            out.push({aberta: !enc, aprova: false, origem: 'fora', numero: p.numero, sub: p.data || '', fornecedor: p.fornecedor, orig: p.solicitacao, origsub: '',
                total: p.total, frete: p.frete, estouro: 0, pedida: p.qtd_pedida, rec: p.qtd_recebida, st: '',
                sit: badge(p.status || '—', '') + ' ' + badge('Fora do plano', 'orange'), acao: '<a class="tz-btn sm" href="' + esc(voltaPara(p.url)) + '">Abrir</a>'});
        });
        return out;
    }
    function pedChips(todos) {
        var f = S.pedf || 'abertos', n = {abertos: 0, aprova: 0, encerrados: 0, todos: todos.length};
        $.each(todos, function (_, x) { if (x.aberta) n.abertos++; else n.encerrados++; if (x.aprova) n.aprova++; });
        return '<span class="sl-lb">Mostrar</span>' + $.map([['abertos', 'Em aberto'], ['aprova', 'Aguardam aprovação'], ['encerrados', 'Encerrados'], ['todos', 'Todos']], function (o) { return '<button type="button" class="sl-chip' + (f === o[0] ? ' on' : '') + '" data-pedf="' + o[0] + '">' + o[1] + ' <i>' + n[o[0]] + '</i></button>'; }).join('');
    }
    function tPedidos() {
        var todos = pedLinhas(), f = S.pedf || 'abertos';
        var lista = $.grep(todos, function (x) { return f === 'todos' || (f === 'abertos' ? x.aberta : (f === 'aprova' ? x.aprova : !x.aberta)); });
        var filtro = '<div class="sl-top" style="gap:8px"><div class="sl-chips" id="pedChips">' + pedChips(todos) + '</div></div>';
        return sec('Pedidos de compra', '') + filtro + tabela(['Pedido', 'Fornecedor', 'Cotação / solicitação', 'Total', 'Recebimento', 'Situação', ''], $.map(lista, function (x) {
            var pct = x.pedida ? Math.min(100, Math.round(100 * x.rec / x.pedida)) : 0;
            return '<tr><td><b>' + esc(x.numero) + '</b>' + (x.sub ? '<div class="tz-sub">' + esc(x.sub) + '</div>' : '') + '</td><td>' + esc(x.fornecedor) + '</td>' +
                '<td>' + esc(x.orig) + (x.origsub ? '<div class="tz-sub">' + esc(x.origsub) + '</div>' : '') + '</td>' +
                '<td class="tz-nw"><b>' + brl(x.total) + '</b>' + (x.frete ? '<div class="tz-sub">inclui frete ' + brl(x.frete) + '</div>' : '') + (x.estouro ? '<div class="tz-sub" style="color:#c0392b;font-weight:700">estouro ' + brl(x.estouro) + '</div>' : '') + '</td>' +
                '<td>' + (x.pedida ? '<div class="cot-prog"><div class="cot-bar"><i style="width:' + pct + '%"></i></div><span>' + q4(x.rec) + ' de ' + q4(x.pedida) + '</span></div>' + (x.st ? '<div class="tz-sub">' + esc(x.st) + '</div>' : '') : '<span class="tz-sub">—</span>') + '</td>' +
                '<td>' + x.sit + '</td><td class="tz-ib">' + x.acao + '</td></tr>';
        }), f === 'abertos' && todos.length ? 'Nenhum pedido em aberto. Use "Todos" para ver os encerrados.' : 'Nenhum pedido. Gere a partir de uma cotação adjudicada.');
    }
    $(document).on('click', '#pedChips [data-pedf]', function () { S.pedf = String($(this).data('pedf')); $('#supAba').html(aba()); });
    $(document).on('click', '[data-ped]', function () { abrirPedido(Number($(this).data('ped'))); });
    function pedRecarrega(pid) { $('.tz-modal-bg').last().remove(); return carregar(S.id).then(function () { S.tab = 'pedidos'; render(); abrirPedido(pid); }); }
    function abrirPedido(pid) {
        var p = sel1(S.d.pedidos, pid); if (!p) return; var sit = p.situacao, pr = function (a) { return P(a); };
        var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesPedido[sit], COR_PED[sit]) + '</b></div><div><span>Itens</span><b>' + brl(p.valor_itens) + '</b></div><div><span>Frete</span><b>' + brl(p.frete) + '</b></div><div><span>Total</span><b>' + brl(p.total) + '</b></div></div>' +
            '<table class="tz-tbl" style="margin-top:10px"><tbody><tr><td>Fornecedor</td><td>' + esc(p.fornecedor_nome) + '</td><td>Cotação</td><td>' + esc(p.cotacao_numero) + '</td></tr><tr><td>Solicitação</td><td>' + esc(p.solicitacao_numero) + '</td><td>Entrega prevista</td><td>' + fmtData(p.data_entrega) + '</td></tr><tr><td>Conta</td><td>' + p.conta_id + '</td><td>Condição</td><td>' + esc(p.cond_pgto || '—') + '</td></tr>' +
            (p.nr_pedido ? '<tr><td>Pedido no cadastro de compras</td><td>' + esc(p.nr_pedido) + ' <span class="tz-sub">(' + esc(p.legado_status || '') + ')</span></td><td>Recebido</td><td>' + q4(p.qtd_recebida) + ' de ' + q4(p.qtd_pedida) + ' · ' + brl(p.valor_recebido) + '</td></tr>' : '') +
            (p.parecer ? '<tr><td>Decisão</td><td colspan="3">' + esc(p.parecer) + '<div class="tz-sub">' + esc(p.decidido_por || '') + ' · ' + fmtDH(p.decidido_em) + '</div></td></tr>' : '') + (p.motivo ? '<tr><td>Motivo</td><td colspan="3">' + esc(p.motivo) + '</td></tr>' : '') + '</tbody></table>' +
            (p.estouro_valor > 0 ? '<div class="tz-alert" style="margin-top:8px"><b>Estouro do orçado:</b> ' + brl(p.estouro_valor) + (p.estouro_aprovado > 0 ? ' (aprovado ' + brl(p.estouro_aprovado) + ')' : ' — exige aprovação por alçada de quem não gerou o pedido.') + '</div>' : '') +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Itens e orçamento</h3>' + tabela(['Item', 'Qtd', 'Unitário', 'Total', 'Orçado do item', 'Comprometido (todos os pedidos)'], $.map(p.itens, function (i) { var est = i.comprometido_chave > i.orcado_chave + 0.004; return '<tr><td>' + esc(i.descricao) + '</td><td class="tz-nw">' + q4(i.quantidade) + ' ' + esc(i.unidade) + '</td><td class="tz-nw">' + brl(i.vlr_unit) + '</td><td class="tz-nw">' + brl(i.valor_total) + '</td><td class="tz-nw">' + brl(i.orcado_chave) + '</td><td class="tz-nw"' + (est ? ' style="color:#c0392b;font-weight:700"' : '') + '>' + brl(i.comprometido_chave) + '</td></tr>'; }), '');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}], url = eu(S.id, '/pedidos/' + p.id + '/acao'), ac = function (a, extra) { return req('POST', url, $.extend({acao: a}, extra)).then(function (r) { ok(r.message); return pedRecarrega(pid); }, function (xhr) { erro(xhr); }); };
        if (sit === 'AGUARDA_APROVACAO' && pr('aprovar_estouro')) bt.push({t: 'Aprovar estouro', cls: 'primary', fn: function (m) { m.close(); pedirTexto('Aprovar estouro do orçado', 'Parecer da aprovação', 10).then(function (j) { if (j) ac('aprovar', {parecer: j}); }); }}, {t: 'Reprovar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Reprovar estouro', 'Parecer', 10).then(function (j) { if (j) ac('reprovar', {parecer: j}); }); }});
        if (['GERADO', 'APROVADO'].indexOf(sit) >= 0 && pr('emitir_pedido')) bt.push({t: 'Emitir no cadastro de compras', cls: 'primary', fn: function (m) { m.close(); confirmar('Emitir pedido', 'O pedido será gravado no cadastro de compras e o saldo da solicitação será baixado.', 'Emitir').then(function (r) { if (r) ac('emitir'); else abrirPedido(pid); }); }});
        if (sit !== 'CANCELADO' && pr('emitir_pedido')) bt.push({t: 'Cancelar pedido', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Cancelar pedido', 'Motivo do cancelamento' + (sit === 'EMITIDO' ? ' (só sem recebimento)' : ''), 10).then(function (j) { if (j) ac('cancelar', {motivo: j}); }); }});
        modal('Pedido ' + p.numero, corpo, {botoes: bt});
    }
    function formGerarPedidos(c) {
        var contas = $.map(S.d.contas || [], function (x) { return {id: x.Cod, nome: x.Cod + ' — ' + x.Conta}; });
        formModal('Gerar pedidos — ' + c.numero, [{n: 'conta_id', l: 'Conta do plano de contas', c: 'full', t: 'select', o: contas}, {n: 'data_entrega', l: 'Entrega prevista', c: 'mid', t: 'date'}, {n: 'cond_pgto', l: 'Condição de pagamento (opcional)', c: 'half', t: 'text', max: 100}], {data_entrega: ''}, function (x) { return req('POST', eu(S.id, '/cotacoes/' + c.id + '/pedidos'), x); }, {sm: true, ok: 'Gerar', depois: function () { return carregar(S.id).then(function () { S.tab = 'pedidos'; render(); }); }, aviso: 'Sai um pedido por fornecedor (e por solicitação) com os valores adjudicados. Se o pedido fizer o comprometido passar do orçado do item, ele aguarda aprovação de estouro por alçada.'});
    }

    /* ------------------------------------------------------------------ ETAPA 4: recebimento de mercadoria e notas fiscais */
    var COR_REC = {NENHUM: '', PARCIAL: 'blue', TOTAL: 'green', DIVERGENTE: 'orange', ENCERRADO: ''};
    function recLabel(s) { return ((S.d.recebimento_cfg || {}).situacoes || {})[s] || s; }
    function contasO() { return $.map(S.d.contas || [], function (x) { return {id: x.Cod, nome: x.Cod + ' — ' + x.Conta}; }); }
    // Pedidos a receber: os emitidos pelo plano (recebimento no módulo) e os que vieram direto das solicitações de compra (recebimento pelo cadastro de compras).
    function recLinhas() {
        var d = S.d, out = [];
        $.each($.grep(d.pedidos || [], function (p) { return p.situacao === 'EMITIDO'; }), function (_, p) {
            out.push({tx: [p.numero, p.nr_pedido, p.fornecedor_nome, p.solicitacao_numero, p.cotacao_numero].join(' '), dt: String(p.data_pedido || p.emitido_em || '').substr(0, 10), origem: 'plano', id: p.id, numero: p.numero, sub: p.nr_pedido || '', fornecedor: p.fornecedor_nome, pedida: Number(p.qtd_pedida), rec: Number(p.qtd_recebida), valor: p.valor_recebido, rc: p.recebimento, motivo: p.encerramento_motivo,
                aberta: ['TOTAL', 'ENCERRADO'].indexOf(p.recebimento) < 0});
        });
        $.each((d.fora_plano || {}).pedidos || [], function (_, p) {
            var canc = String(p.status || '').toUpperCase() === 'CANCELADO', ped = Number(p.qtd_pedida), rec = Number(p.qtd_recebida);
            var rc = canc ? 'ENCERRADO' : (ped > 0 && rec >= ped - 0.0001 ? 'TOTAL' : (rec > 0 ? 'PARCIAL' : 'NENHUM'));
            out.push({tx: [p.numero, p.solicitacao, p.fornecedor].join(' '), dt: String(p.data || '').substr(0, 10), origem: 'fora', numero: p.numero, sub: p.solicitacao ? 'solicitação ' + p.solicitacao : '', fornecedor: p.fornecedor, pedida: ped, rec: rec, valor: null, total: p.total, rc: rc, aberta: ['TOTAL', 'ENCERRADO'].indexOf(rc) < 0, url: p.url});
        });
        return out;
    }
    function rcAttr(tx, dt, st, ab) { return ' data-tx="' + esc(String(tx || '').toLowerCase()) + '" data-dt="' + esc(dt || '') + '" data-st="' + esc(st || '') + '" data-ab="' + (ab ? 1 : 0) + '"'; }
    var RC_ST = [['NENHUM', 'Aguardando'], ['PARCIAL', 'Parcial'], ['TOTAL', 'Integral'], ['DIVERGENTE', 'Divergente'], ['ENCERRADO', 'Encerrado'], ['LANCADA', 'Nota lançada'], ['CANCELADA', 'Cancelada'], ['REGISTRADO', 'Recebimento registrado']];
    // Padrão: última semana (deixa a tela leve). Pedidos ainda a receber aparecem sempre, mesmo antigos.
    function recPadrao() {
        var h = new Date(), a = new Date(h.getFullYear(), h.getMonth(), h.getDate() - 7), p = function (n) { return (n < 10 ? '0' : '') + n; }, y = function (d) { return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()); };
        return {t: '', de: y(a), ate: y(h), st: {}, auto: true};
    }
    function recStChips() {
        var m = (S.rcq || {}).st || {};
        return '<span class="sl-lb">Situação</span>' + $.map(RC_ST, function (o) { return '<button type="button" class="sl-chip' + (m[o[0]] ? ' on' : '') + '" data-recst="' + o[0] + '">' + o[1] + '</button>'; }).join('');
    }
    function rcBarra() {
        var q = S.rcq = S.rcq || recPadrao();
        return '<div class="sl-top rc-barra" style="gap:8px"><input class="tz-in" id="recBusca" placeholder="Buscar por nota, fornecedor, solicitação ou pedido" value="' + esc(q.t || '') + '" style="max-width:330px">' +
            '<label class="rc-lb">De <input type="date" class="tz-in" id="recDe" value="' + esc(q.de || '') + '"></label><label class="rc-lb">Até <input type="date" class="tz-in" id="recAte" value="' + esc(q.ate || '') + '"></label>' +
            '<button type="button" class="sl-pre" id="recLimpa">Última semana</button><button type="button" class="sl-pre" id="recTodo">Todo o período</button>' + (q.auto ? '<span class="tz-sub">Mostrando a última semana (pedidos a receber aparecem sempre)</span>' : '') +
            '<div class="sl-chips" id="recStChips" style="flex-basis:100%">' + recStChips() + '</div></div>';
    }
    function recFiltra() {
        var q = S.rcq = S.rcq || recPadrao(), t = String(q.t || '').toLowerCase().trim().split(/\s+/).filter(Boolean), st = q.st || {}, nst = Object.keys(st).filter(function (k) { return st[k]; }).length, ativo = !!(t.length || (!q.auto && (q.de || q.ate)) || nst), f = S.recf || 'abertos';
        $('.rc-row[data-tx]').each(function () {
            var $r = $(this), tx = String($r.attr('data-tx')), dt = String($r.attr('data-dt') || ''), ver = true;
            $.each(t, function (_, w) { if (tx.indexOf(w) < 0) ver = false; });
            var semData = q.auto && $r.hasClass('rc-ped') && $r.attr('data-ab') === '1';
            if (!semData && q.de && (!dt || dt < q.de)) ver = false;
            if (!semData && q.ate && (!dt || dt > q.ate)) ver = false;
            if (nst && !st[String($r.attr('data-st'))]) ver = false;
            if (ver && $r.hasClass('rc-ped') && !ativo) { var ab = $r.attr('data-ab') === '1'; ver = f === 'todos' || (f === 'abertos' ? ab : !ab); }
            $r.toggle(ver);
        });
        $('.rc-list').each(function () {
            var $l = $(this), tem = $l.find('.rc-row[data-tx]').length, vis = $l.find('.rc-row[data-tx]:visible').length;
            $l.find('.rc-nada').remove();
            if (tem && !vis) $l.append('<div class="sl-vazio rc-nada">' + (ativo ? 'Nada encontrado com esses filtros.' : 'Nenhum pedido a receber. Use "Todos" para ver os já recebidos.') + '</div>');
        });
    }
    function recLe() { var q = S.rcq || recPadrao(), mudouData = ($('#recDe').val() || '') !== (q.de || '') || ($('#recAte').val() || '') !== (q.ate || ''); S.rcq = {t: $('#recBusca').val() || '', de: $('#recDe').val() || '', ate: $('#recAte').val() || '', st: q.st || {}, auto: q.auto && !mudouData}; recFiltra(); }
    $(document).on('input change', '#recBusca, #recDe, #recAte', recLe);
    $(document).on('click', '#recStChips [data-recst]', function () { var k = String($(this).data('recst')), q = S.rcq = S.rcq || {}; q.st = q.st || {}; q.st[k] = !q.st[k]; $(this).toggleClass('on', !!q.st[k]); recFiltra(); });
    $(document).on('click', '#recLimpa', function () { S.rcq = null; $('#supAba').html(aba()); });
    $(document).on('click', '#recTodo', function () { S.rcq = {t: $('#recBusca').val() || '', de: '', ate: '', st: (S.rcq || {}).st || {}, auto: false}; $('#supAba').html(aba()); });
    function recChips(todos) {
        var f = S.recf || 'abertos', n = {abertos: 0, recebidos: 0, todos: todos.length};
        $.each(todos, function (_, x) { if (x.aberta) n.abertos++; else n.recebidos++; });
        return '<span class="sl-lb">Mostrar</span>' + $.map([['abertos', 'A receber'], ['recebidos', 'Recebidos / encerrados'], ['todos', 'Todos']], function (o) { return '<button type="button" class="sl-chip' + (f === o[0] ? ' on' : '') + '" data-recf="' + o[0] + '">' + o[1] + ' <i>' + n[o[0]] + '</i></button>'; }).join('');
    }
    function tRecebimento() {
        var d = S.d, todos = recLinhas(), f = S.recf || 'abertos', recs = d.recebimentos || [], cfg = d.recebimento_cfg || {};
        var lista = todos;
        var notas = $.map(d.notas || [], function (n) {
            var abertas = $.grep(n.parcelas, function (x) { return x.situacao === 'ABERTA'; }).length, pagas = $.grep(n.parcelas, function (x) { return x.situacao === 'PAGA'; }).length;
            return {tx: [n.numero, n.fornecedor_nome].join(' '), origem: 'plano', id: n.id, numero: n.numero + (n.serie ? '/' + n.serie : ''), data: n.emissao, via: n.origem === 'XML' ? 'XML' : 'manual', fornecedor: n.fornecedor_nome, total: n.valor_total, np: n.parcelas.length, pagas: pagas, abertas: abertas, pedidos: '', lancada: n.situacao === 'LANCADA', sit: (cfg.situacoesNota || {})[n.situacao] || n.situacao, aut: n.autorizacao || null};
        });
        $.each((d.fora_plano || {}).notas || [], function (_, n) {
            notas.push({tx: [n.numero, n.fornecedor, n.pedidos].join(' '), origem: 'fora', id: n.id, aut: n.autorizacao || null, numero: n.numero + (n.serie ? '/' + n.serie : ''), data: n.emissao, via: 'solicitação', fornecedor: n.fornecedor, total: n.total, np: n.parcelas, pagas: 0, abertas: n.parcelas, pedidos: n.pedidos, lancada: true, sit: 'Lançada', url: n.url});
        });
        var h = '';
        var acoes = (can('lancar_nota') ? btn('id="supNotaSefaz"', 'Buscar na Receita', 'primary sm', 'fa-cloud-download-alt') + ' ' + btn('id="supNotaXml"', 'Lançar nota por XML', 'sm', 'fa-file-code') + ' ' + btn('id="supNotaManual"', 'Lançar nota manual', 'sm', 'fa-file-invoice') + ' ' : '') + (can('receber') ? btn('id="supRecSinc"', 'Sincronizar com o cadastro antigo', 'sm', 'fa-sync') + ' ' : '') + (can('sincronizar_financeiro') ? btn('id="supNotaSinc"', 'Sincronizar pagamentos', 'sm', 'fa-sync') : '');
        var prog = function (rec, ped, rc) { var pct = ped ? Math.min(100, Math.round(100 * rec / ped)) : 0; return '<div class="cot-prog"><div class="cot-bar"><i class="' + (rc === 'TOTAL' ? 'ok' : (rc === 'DIVERGENTE' ? 'warn' : '')) + '" style="width:' + pct + '%"></i></div><span>' + q4(rec) + ' de ' + q4(ped) + '</span></div>'; };
        var linhasPed = $.map(lista, function (p) {
            var ac = p.origem === 'plano' ? (can('receber') && p.rc !== 'ENCERRADO' ? ib('data-recpd="' + p.id + '"', 'Receber', 'fa-box-open', 'primary') + ' ' + ib('data-recenc="' + p.id + '"', 'Encerrar sem receber o restante', 'fa-lock', 'danger') : '') : ia(esc(voltaPara(p.url)), 'Abrir o pedido', 'fa-external-link-alt');
            return '<div class="rc-row rc-ped rc-' + esc(p.rc) + '"' + rcAttr(p.tx, p.dt, p.rc, p.aberta) + '><div class="rc-id"><b>' + esc(p.numero) + '</b><div class="tz-sub">' + esc(p.sub) + '</div></div><div class="rc-f">' + esc(p.fornecedor) + (p.origem === 'fora' ? '<div>' + badge('Fora do plano', 'orange') + '</div>' : '') + '</div>' +
                '<div>' + prog(p.rec, p.pedida, p.rc) + '</div><div class="rc-mt"><span>' + (p.valor !== null ? 'Recebido' : 'Total do pedido') + '</span><b>' + brl(p.valor !== null ? p.valor : p.total) + '</b></div>' +
                '<div>' + badge(recLabel(p.rc), COR_REC[p.rc]) + (p.motivo ? '<div class="tz-sub">' + esc(p.motivo) + '</div>' : '') + '</div><div class="rc-ac">' + ac + '</div></div>';
        });
        h += sec('Pedidos para receber', acoes) + rcBarra() + '<div class="sl-top" style="gap:8px"><div class="sl-chips" id="recChips">' + recChips(todos) + '</div></div>' +
            '<div class="rc-list" data-rcl="ped">' + (linhasPed.length ? linhasPed.join('') : '<div class="sl-vazio">' + (f === 'abertos' && todos.length ? 'Nenhum pedido a receber. Use "Todos" para ver os já recebidos.' : 'Nenhum pedido emitido. O recebimento começa no pedido emitido (aba Pedidos).') + '</div>') + '</div>';
        var linhasNota = $.map(notas, function (n) {
            var ac = n.origem === 'plano' ? ib('data-nota="' + n.id + '"', 'Ver itens, parcelas e chave da nota', 'fa-eye') + ' ' + ia(eu(S.id, '/notas/' + n.id + '/danfe'), (n.via === 'XML' ? 'Abrir o DANFE gerado do XML guardado' : 'Abrir o DANFE do lançamento manual'), 'fa-file-invoice', '', 'target="_blank" rel="noopener"') + (n.lancada && can('cancelar_nota') ? ' ' + ib('data-notacanc="' + n.id + '"', 'Cancelar a nota', 'fa-ban', 'danger') : '') : ia(esc(voltaPara(n.url)), 'Abrir a nota no cadastro antigo', 'fa-external-link-alt') + ' ' + ia(eu(S.id, '/notas/legado/' + n.id + '/danfe'), 'Abrir o DANFE da nota do cadastro antigo', 'fa-file-invoice', '', 'target="_blank" rel="noopener"');
            if (n.origem === 'plano' && n.lancada && (can('solicitar_autorizacao') || can('autorizar_pagamento'))) {
                ac += ' ' + ia(eu(S.id, '/notas/' + n.id + '/autorizacao'), 'Imprimir a autorização de pagamento', 'fa-print', '', 'target="_blank" rel="noopener"');
                var aSit = n.aut ? n.aut.situacao : '';
                if (can('solicitar_autorizacao') && aSit !== 'APROVADA' && aSit !== 'PENDENTE') ac += ' ' + ib('data-autsol="' + n.id + '"', aSit ? 'Pedir autorização de novo ao diretor' : 'Pedir autorização ao diretor', 'fa-paper-plane', 'primary');
                if (can('solicitar_autorizacao') && aSit === 'PENDENTE' && n.aut) ac += ' ' + ib('data-autreenv="' + n.aut.id + '"', 'Reenviar o pedido ao diretor (e-mail e novo link)', 'fa-redo', 'primary');
            }
            if (n.origem === 'fora' && n.lancada && (can('solicitar_autorizacao') || can('autorizar_pagamento'))) {
                var lid = LEG + n.id, aSit2 = n.aut ? n.aut.situacao : '';
                ac += ' ' + ia(eu(S.id, '/notas/' + lid + '/autorizacao'), 'Imprimir a autorização de pagamento', 'fa-print', '', 'target="_blank" rel="noopener"');
                if (can('solicitar_autorizacao') && aSit2 !== 'APROVADA' && aSit2 !== 'PENDENTE') ac += ' ' + ib('data-autsol="' + lid + '"', aSit2 ? 'Pedir autorização de novo ao diretor' : 'Pedir autorização ao diretor', 'fa-paper-plane', 'primary');
                if (can('solicitar_autorizacao') && aSit2 === 'PENDENTE' && n.aut) ac += ' ' + ib('data-autreenv="' + n.aut.id + '"', 'Reenviar o pedido ao diretor (e-mail e novo link)', 'fa-redo', 'primary');
            }
            var pct = n.np ? Math.round(100 * n.pagas / n.np) : 0;
            return '<div class="rc-row rc-not rc-' + (n.lancada ? 'TOTAL' : 'ENCERRADO') + '"' + rcAttr(n.tx, String(n.data || '').substr(0, 10), n.lancada ? 'LANCADA' : 'CANCELADA', true) + '><div class="rc-id"><b>NF ' + esc(n.numero) + '</b><div class="tz-sub">' + fmtData(n.data) + ' · ' + esc(n.via) + '</div></div><div class="rc-f">' + esc(n.fornecedor) + (n.pedidos ? '<div class="tz-sub">pedido ' + esc(n.pedidos) + '</div>' : '') + '</div>' +
                '<div><div class="cot-prog"><div class="cot-bar"><i class="ok" style="width:' + pct + '%"></i></div><span>' + n.np + ' parcela(s)</span></div><div class="tz-sub">' + n.abertas + ' a pagar · ' + n.pagas + ' paga(s)</div></div>' +
                '<div class="rc-mt"><span>Total da nota</span><b>' + brl(n.total) + '</b></div><div>' + badge(n.sit, n.lancada ? 'green' : 'red') + autBadge(n) + '</div><div class="rc-ac">' + ac + '</div></div>';
        });
        h += sec('Notas fiscais de compra', '') + '<div class="rc-list" data-rcl="not">' + (linhasNota.length ? linhasNota.join('') : '<div class="sl-vazio">Nenhuma nota lançada.</div>') + '</div>';
        var linhasRec = $.map(recs, function (r) {
            var det = $.map(r.itens, function (i) { return esc(i.descricao) + ': ' + q4(i.quantidade) + (Number(i.excesso) > 0 ? ' <b style="color:#c2410c">(+' + q4(i.excesso) + ' acima)</b>' : '') + (Number(i.divergencia_preco) ? ' <b style="color:#c2410c">(preço diferente)</b>' : ''); }).join('<br>');
            var ac = r.situacao === 'REGISTRADO' && !r.nota_id && r.origem === 'MODULO' && can('receber') ? btn('data-reccanc="' + r.id + '"', 'Cancelar', 'danger sm') : '';
            return '<div class="rc-row rc-rec rc-' + (r.situacao === 'REGISTRADO' ? 'TOTAL' : 'ENCERRADO') + '"' + rcAttr([r.numero, r.pedido_numero, r.fornecedor_nome, r.nota_numero].join(' '), String(r.data_recebimento || '').substr(0, 10), r.situacao === 'REGISTRADO' ? 'REGISTRADO' : 'CANCELADA', true) + '><div class="rc-id"><b>' + esc(r.numero) + '</b><div class="tz-sub">' + fmtData(r.data_recebimento) + (r.origem === 'LEGADO' ? ' · cadastro antigo' : '') + '</div></div><div class="rc-f">' + esc(r.pedido_numero) + '<div class="tz-sub">' + esc(r.fornecedor_nome) + '</div></div>' +
                '<div class="rc-it">' + det + '</div><div class="rc-mt"><span>Nota</span><b>' + (r.nota_numero ? esc(r.nota_numero) : '<span class="tz-sub">aguardando nota</span>') + '</b></div><div>' + badge(r.situacao === 'REGISTRADO' ? 'Registrado' : 'Cancelado', r.situacao === 'REGISTRADO' ? 'green' : 'red') + '</div><div class="rc-ac">' + ac + '</div></div>';
        });
        h += sec('Recebimentos de mercadoria', '') + '<div class="rc-list" data-rcl="rec">' + (linhasRec.length ? linhasRec.join('') : '<div class="sl-vazio">Nenhum recebimento registrado.</div>') + '</div>';
        setTimeout(recFiltra, 0);
        return h;
    }
    $(document).on('click', '#recChips [data-recf]', function () { S.recf = String($(this).data('recf')); $('#recChips').html(recChips(recLinhas())); recFiltra(); });
    // ---- autorização de pagamento (diretor): selo, pedido por link/e-mail e impressão
    function autBadge(n) {
        var a = n.aut; if (!n.lancada || !(can('solicitar_autorizacao') || can('autorizar_pagamento') || can('configurar_autorizacao'))) return '';
        if (!a) return '<div class="tz-sub" style="margin-top:3px"><i class="fas fa-file-signature"></i> sem autorização</div>';
        var m = {APROVADA: ['green', 'Autorizada'], PENDENTE: ['orange', 'Aguarda diretor'], VENCIDA: ['red', 'Pedido vencido'], RECUSADA: ['red', 'Recusada'], CANCELADA: ['', 'Pedido cancelado']}[a.situacao] || ['', a.situacao];
        var t = a.situacao === 'APROVADA' ? 'por ' + a.por + ' em ' + fmtDH(a.em) + ' · código ' + a.codigo : (a.situacao === 'PENDENTE' ? 'enviada a ' + a.destinatario + ' · vale até ' + fmtDH(a.expira_em) : (a.motivo || ''));
        return '<div style="margin-top:3px" title="' + esc(t) + '">' + badge(m[1], m[0]) + '</div>';
    }
    $(document).on('click', '[data-autsol]', function () {
        var pre = Number($(this).data('autsol'));
        var elegiveis = $.grep(S.d.notas || [], function (n) { var a = n.autorizacao; return n.situacao === 'LANCADA' && (!a || (a.situacao !== 'APROVADA' && a.situacao !== 'PENDENTE')); });
        elegiveis = elegiveis.concat($.map((S.d.fora_plano || {}).notas || [], function (n) {   // notas do cadastro antigo
            var a = n.autorizacao; if (a && (a.situacao === 'APROVADA' || a.situacao === 'PENDENTE')) return null;
            return {id: LEG + n.id, numero: n.numero, serie: n.serie, fornecedor_nome: n.fornecedor, valor_total: n.total};
        }));
        if (!elegiveis.length) { erro(['Não há nota lançada sem autorização.']); return; }
        req('GET', eu(S.id, '/autorizacoes/diretores')).then(function (r) {
            var dirs = r.diretores || [];
            if (!dirs.length) { erro(['Nenhum usuário tem a permissão "autorizar pagamento" nesta empresa. Para liberar: botão Permissões (no topo de Suprimentos), escolha o diretor na lista à esquerda, role até a seção "Recebimento e notas" e marque "Diretor: aprovar ou recusar a autorização de pagamento".']); return; }
            var corpo = '<div class="sf-nota" style="margin:0 0 10px"><i class="fas fa-info-circle"></i> O diretor recebe um link, vê o DANFE, o pedido, o orçamento e a solicitação e aprova ou recusa. O pagamento só é liberado depois da aprovação, se o bloqueio estiver ligado.</div>' +
                '<div class="tz-fg">' + campo({n: 'diretor_id', l: 'Diretor', c: 'full', t: 'select', o: $.map(dirs, function (u) { return {id: u.id, nome: u.name + (u.email ? ' — ' + u.email : ' — sem e-mail')}; })}, {diretor_id: dirs[0].id}) +
                '</div>' +
                '<div class="aut-opc"><div class="aut-dias"><label for="autDias">Validade (dias)</label><input class="tz-in" id="autDias" name="dias" value="7" inputmode="numeric"></div>' +
                '<label class="aut-email"><input type="checkbox" id="autEmail" checked> <i class="far fa-envelope"></i> Enviar também por e-mail ao diretor</label></div>' +
                '<div class="aut-cab"><div class="xp-tit"><i class="fas fa-file-invoice-dollar"></i> Notas neste pedido <small>(marque as que vão juntas no mesmo link)</small></div><span><button type="button" id="autTodas">Marcar todas</button><button type="button" id="autNenhuma">Limpar</button></span></div>' +
                (elegiveis.length > 6 ? '<input class="tz-in aut-busca" id="autBusca" placeholder="Buscar por nota ou fornecedor">' : '') +
                '<div class="aut-lista">' +
                $.map(elegiveis, function (n) { return '<label class="aut-item' + (n.id === pre ? ' on' : '') + '" data-tx="' + esc((n.numero + ' ' + n.fornecedor_nome).toLowerCase()) + '"><input type="checkbox" class="autNota" value="' + n.id + '" data-v="' + Number(n.valor_total || 0) + '"' + (n.id === pre ? ' checked' : '') + '><span><b class="nf">NF ' + esc(n.numero) + (n.serie ? '/' + esc(n.serie) : '') + '</b><span class="fn">' + esc(n.fornecedor_nome) + '</span></span><span class="vl">' + brl(n.valor_total) + '</span></label>'; }).join('') + '</div>' +
                '<div class="aut-rod"><span><b id="autQt">0</b> nota(s) selecionada(s)</span><span>Total: <b id="autTot">R$ 0,00</b></span></div>';
            var mAut = modal('Pedir autorização de pagamento', corpo, {sm: true, botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Gerar link', cls: 'primary', fn: function (m) {
                var ids = m.$el.find('.autNota:checked').map(function () { return this.value; }).get();
                if (!ids.length) { erro(['Marque ao menos uma nota.']); return; }
                var x = coletar(m.$el); x.nota_ids = ids; x.enviar_email = m.$el.find('#autEmail').is(':checked') ? 1 : 0;
                if (S.ocupado) return; S.ocupado = true;
                req('POST', eu(S.id, '/autorizacoes'), x).then(function (res) {
                    S.ocupado = false; m.close(); mostrarLinkAut(res);
                }, function (xhr) { S.ocupado = false; erro(xhr); });
            }}]});
            var $m = mAut.$el;
            function somar() { var qt = 0, tot = 0; $m.find('.autNota').each(function () { var on = this.checked; $(this).closest('.aut-item').toggleClass('on', on); if (on) { qt++; tot += Number($(this).data('v')) || 0; } }); $m.find('#autQt').text(qt); $m.find('#autTot').text(brl(tot)); }
            $m.on('change', '.autNota', somar);
            $m.on('click', '#autTodas', function () { $m.find('.aut-item:visible .autNota').prop('checked', true); somar(); });
            $m.on('click', '#autNenhuma', function () { $m.find('.autNota').prop('checked', false); somar(); });
            $m.on('input', '#autBusca', function () { var t = String(this.value || '').toLowerCase().trim(); $m.find('.aut-item').each(function () { $(this).toggle(!t || String($(this).data('tx')).indexOf(t) >= 0); }); });
            somar();
        }, function (xhr) { erro(xhr); });
    });
    function mostrarLinkAut(res) {
                    var wa = 'https://wa.me/?text=' + encodeURIComponent(res.texto);
                    var info = res.email ? '<div class="sf-nota" style="margin:0 0 8px;' + (res.email.ok ? '' : 'background:#fff4f4;border-color:#f3c4c4') + '"><i class="fas fa-envelope"></i> ' + esc(res.email.msg) + '</div>' : '';
                    modal(res.reenvio ? 'Pedido reenviado' : 'Link de autorização gerado', info + '<div class="tz-sub" style="margin-bottom:6px">Para <b>' + esc(res.diretor) + '</b> · ' + res.notas.length + ' nota(s): ' + esc($.map(res.notas, function (n) { return n.rotulo; }).join('; ')) + '</div>' +
                        '<input class="tz-in" id="autLink" readonly value="' + esc(res.link) + '" onclick="this.select()" style="font-family:Consolas,monospace;font-size:12px">' +
                        '<div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap"><button type="button" class="tz-btn primary sm" id="autCopiar"><i class="far fa-copy"></i> Copiar link</button><a class="tz-btn sm" target="_blank" rel="noopener" href="' + wa + '"><i class="fab fa-whatsapp"></i> Abrir no WhatsApp</a></div>' +
                        '<div class="tz-sub" style="margin-top:10px">Quem tem o link consegue aprovar: envie só ao diretor. O pedido pode ser cancelado em Autorizações.</div>', {sm: true, botoes: [{t: 'Fechar', fn: function (m2) { m2.close(); recVolta(); }}]})
                        .$el.on('click', '#autCopiar', function () { var i = this.querySelector('i'); var t = document.getElementById('autLink'); t.select(); var feito = function () { i.className = 'fas fa-check'; }; if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t.value).then(feito); } else { try { document.execCommand('copy'); feito(); } catch (e) {} } });
    }
    $(document).on('click', '[data-autreenv]', function () {
        var aid = Number($(this).data('autreenv'));
        var corpo = '<div class="sf-nota" style="margin:0 0 10px"><i class="fas fa-info-circle"></i> Gera um <b>link novo</b> para o mesmo diretor e renova a validade. O link enviado antes deixa de valer. Você pode mandar por e-mail e também copiar o link para o WhatsApp.</div>' +
            '<div class="aut-opc"><div class="aut-dias"><label for="autDias">Validade (dias)</label><input class="tz-in" id="autDias" name="dias" value="7" inputmode="numeric"></div>' +
            '<label class="aut-email"><input type="checkbox" id="autEmail" checked> <i class="far fa-envelope"></i> Enviar por e-mail ao diretor</label></div>';
        modal('Reenviar pedido de autorização', corpo, {sm: true, botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Reenviar', cls: 'primary', fn: function (m) {
            if (S.ocupado) return; S.ocupado = true;
            req('POST', C.base + '/autorizacoes/' + aid + '/reenviar', {dias: m.$el.find('#autDias').val(), enviar_email: m.$el.find('#autEmail').is(':checked') ? 1 : 0}).then(function (res) {
                S.ocupado = false; m.close(); res.reenvio = true; mostrarLinkAut(res);
            }, function (xhr) { S.ocupado = false; erro(xhr); });
        }}]});
    });
    function recVolta() { S.tab = 'recebimento'; return carregar(S.id); }
    $(document).on('click', '[data-recpd]', function () { formReceber(sel1(S.d.pedidos, $(this).data('recpd'))); });
    function formReceber(p) {
        if (!p) return;
        var linhas = $.map($.grep(p.itens, function (i) { return Number(i.quantidade) - Number(i.quantidade_recebida) > 0.0004; }), function (i) {
            var saldo = Number(i.quantidade) - Number(i.quantidade_recebida);
            return '<tr><td>' + esc(i.descricao) + '<div class="tz-sub">' + esc(i.unidade) + ' · pedido ' + q4(i.quantidade) + ' · já recebido ' + q4(i.quantidade_recebida) + '</div></td><td><input class="tz-in" data-rq="' + i.id + '" inputmode="decimal" placeholder="saldo ' + q4(saldo) + '" style="width:110px"></td><td><input class="tz-in" data-rj="' + i.id + '" placeholder="justificativa se passar do saldo"></td></tr>';
        });
        var corpo = '<div class="tz-alert">Informe só os itens que chegaram. Passar do saldo do pedido exige justificativa e a permissão de excesso.</div><div class="tz-fg">' + campo({n: 'data_recebimento', l: 'Data do recebimento', c: 'mid', t: 'date'}, {data_recebimento: S.d.hoje}) + campo({n: 'recebido_por', l: 'Conferido por', c: 'half', t: 'text', max: 100}, {}) + campo({n: 'observacao', l: 'Observação', c: 'full', t: 'text', max: 500}, {}) + '</div>' +
            tabela(['Item', 'Quantidade recebida', 'Justificativa do excesso'], linhas, 'Este pedido não tem mais saldo a receber.');
        modal('Receber mercadoria — ' + p.numero, corpo, {botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Registrar recebimento', cls: 'primary', fn: function (m) {
            var itens = []; m.$el.find('[data-rq]').each(function () { var v = String($(this).val() || '').trim(); if (v) itens.push({pedido_item_id: $(this).data('rq'), quantidade: v, justificativa: m.$el.find('[data-rj="' + $(this).data('rq') + '"]').val()}); });
            var x = coletar(m.$el); x.pedido_id = p.id; x.itens = itens;
            submeter(m, req('POST', eu(S.id, '/recebimentos'), x), recVolta);
        }}]});
    }
    $(document).on('click', '[data-recenc]', function () {
        var p = sel1(S.d.pedidos, $(this).data('recenc'));
        pedirTexto('Encerrar pedido ' + p.numero, 'Por que o que falta não será mais entregue?', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/pedidos/' + p.id + '/encerrar'), {motivo: j})); });
    });
    $(document).on('click', '[data-reccanc]', function () {
        var id = $(this).data('reccanc'); pedirTexto('Cancelar recebimento', 'Motivo do cancelamento', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/recebimentos/' + id + '/cancelar'), {motivo: j})); });
    });
    $(document).on('click', '#supRecSinc', function () { agir(req('POST', eu(S.id, '/recebimentos/sincronizar'))); });
    $(document).on('click', '#supNotaSinc', function () { agir(req('POST', eu(S.id, '/notas/sincronizar'))); });
    $(document).on('click', '[data-notacanc]', function () {
        var id = $(this).data('notacanc'), n = sel1(S.d.notas, id);
        pedirTexto('Cancelar nota ' + n.numero, 'Motivo do cancelamento (os títulos não pagos saem do financeiro)', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/notas/' + id + '/cancelar'), {motivo: j})); });
    });
    $(document).on('click', '[data-ntcopia]', function () {
        var $b = $(this), t = String($b.data('ntcopia')), ok = function () { var h = $b.html(); $b.html('<i class="fas fa-check"></i> Copiada'); setTimeout(function () { $b.html(h); }, 1500); };
        if (navigator.clipboard) { navigator.clipboard.writeText(t).then(ok); } else { var $t = $('<textarea>').val(t).appendTo('body').select(); document.execCommand('copy'); $t.remove(); ok(); }
    });
    $(document).on('click', '[data-nota]', function () {
        var n = sel1(S.d.notas, $(this).data('nota')); if (!n) return;
        var kpi = function (rot, val, cls) { return '<div class="nt-kpi ' + (cls || '') + '"><span>' + rot + '</span><b>' + val + '</b></div>'; };
        var fr = Number(n.frete) + Number(n.outras_despesas), desc = Number(n.desconto) || 0, cancelada = !!n.motivo_cancelamento;
        var somaParc = 0; $.each(n.parcelas || [], function (k, p) { if (p.situacao !== 'CANCELADA') somaParc += Number(p.valor) || 0; });
        var difParc = Math.abs(somaParc - Number(n.valor_total)) > 0.01 && !cancelada;
        var corpo = '<div class="nt-kpis">' + kpi('Total da nota', brl(n.valor_total), 'main') + kpi('Produtos', brl(n.valor_produtos)) + kpi('Frete e outras', brl(fr), fr ? '' : 'zero') + kpi('Desconto', desc ? '− ' + brl(desc) : brl(0), desc ? 'desc' : 'zero') + '</div>' +
            (cancelada ? '<div class="tz-alert" style="margin-top:10px"><i class="fas fa-ban"></i> Cancelada: ' + esc(n.motivo_cancelamento) + '</div>' : '') +
            (n.chave_acesso ? '<div class="nt-chave"><div class="nt-chave-t"><span>Chave de acesso</span><code id="ntChave">' + esc(String(n.chave_acesso).replace(/(\d{4})(?=\d)/g, '$1 ')) + '</code><small>SHA-256 do XML: ' + esc(String(n.xml_hash || '').slice(0, 12)) + '…</small></div>' +
                '<div class="nt-chave-a"><button type="button" class="tz-btn sm" data-ntcopia="' + esc(n.chave_acesso) + '"><i class="fas fa-copy"></i> Copiar chave</button>' +
                '<a class="tz-btn sm" href="' + eu(S.id, '/notas/' + n.id + '/xml') + '"><i class="fas fa-file-code"></i> Baixar XML</a>' +
                '<a class="tz-btn sm" target="_blank" rel="noopener" href="' + eu(S.id, '/notas/' + n.id + '/danfe') + '"><i class="fas fa-file-pdf"></i> Abrir DANFE</a></div></div>' : '') +
            '<h3 class="nt-h">Itens <small>' + (n.itens || []).length + '</small></h3>' + tabela(['Item', 'Qtd (pedido)', 'Unitário', 'Total', 'Na nota'], $.map(n.itens, function (i) {
                var cv = Number(i.conversor), nota = i.qtd_xml ? q4(i.qtd_xml) + ' ' + esc(i.und_xml) + (cv && cv !== 1 ? '<div class="tz-sub">conversão × ' + q4(i.conversor) + '</div>' : '') : '—';
                return '<tr><td>' + esc(i.descricao) + '</td><td class="tz-nw nt-r">' + q4(i.quantidade) + ' ' + esc(i.unidade) + '</td><td class="tz-nw nt-r">' + brl(i.vlr_unit) + '</td><td class="tz-nw nt-r"><b>' + brl(i.valor_total) + '</b></td><td class="tz-nw nt-r">' + nota + '</td></tr>'; }), '') +
            '<h3 class="nt-h">Parcelas <small>' + (n.parcelas || []).length + '</small></h3>' + tabela(['#', 'Vencimento', 'Valor', 'Título no financeiro', 'Situação'], $.map(n.parcelas, function (p) { return '<tr><td>' + p.ordem + '</td><td class="tz-nw">' + fmtData(p.vencimento) + '</td><td class="tz-nw nt-r"><b>' + brl(p.valor) + '</b></td><td>' + (p.fluxo_n ? '#' + p.fluxo_n : '—') + '</td><td>' + badge(p.situacao === 'PAGA' ? 'Paga' : (p.situacao === 'CANCELADA' ? 'Cancelada' : 'A pagar'), p.situacao === 'PAGA' ? 'green' : (p.situacao === 'CANCELADA' ? 'red' : 'orange')) + (p.pago_em ? '<span class="tz-sub"> em ' + fmtData(p.pago_em) + '</span>' : '') + '</td></tr>'; }), '') +
            ((n.parcelas || []).length ? '<div class="nt-soma' + (difParc ? ' alerta' : '') + '"><span>' + (difParc ? '<i class="fas fa-exclamation-triangle"></i> A soma das parcelas difere do total da nota' : 'Soma das parcelas') + '</span><b>' + brl(somaParc) + '</b></div>' : '');
        modal('Nota ' + n.numero + ' — ' + n.fornecedor_nome + (cancelada ? ' (cancelada)' : ''), corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
    });

    // ---- nota por XML: envio, pareamento com os itens do pedido e lançamento
    $(document).on('click', '#supNotaXml', function () {
        var corpo = '<div class="xml-passos"><div><i class="fas fa-key"></i><span>Confere a chave da nota</span></div><div><i class="fas fa-building"></i><span>Emitente precisa ser o fornecedor do pedido</span></div><div><i class="fas fa-copy"></i><span>Verifica se a nota já foi lançada</span></div></div>' +
            '<label class="xml-drop" id="xmlDrop"><input type="file" name="arquivo" accept=".xml,text/xml,application/xml"><i class="fas fa-file-code"></i><b>Arraste o XML da NF-e aqui</b><span>ou clique para escolher o arquivo</span></label>' +
            '<div class="xml-arq" id="xmlArq" style="display:none"></div>';
        var m = modal('Lançar nota por XML', corpo, {sm: true, botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: '<i class="fas fa-search"></i> Ler XML', cls: 'primary', fn: function (m, $b) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo XML.']); return; }
            var fd = new FormData(), rotulo = $b.html(); fd.append('arquivo', f);
            $b.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Lendo o XML...');
            req('POST', eu(S.id, '/notas/xml'), null, fd).then(function (r) { m.close(); previaXml(r.previa); }, function (xhr) { $b.prop('disabled', false).html(rotulo); erro(xhr); });
        }}]});
        var $ok = m.$el.find('.tz-mf .primary').prop('disabled', true), $in = m.$el.find('[name=arquivo]'), $arq = m.$el.find('#xmlArq'), $drop = m.$el.find('#xmlDrop');
        function tam(b) { return b > 1048576 ? (b / 1048576).toFixed(1).replace('.', ',') + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
        function limpa() { $in.val(''); $arq.hide().empty(); $drop.show(); $ok.prop('disabled', true); }
        function escolhe() {
            var a = $in[0].files[0]; if (!a) { limpa(); return; }
            if (!/\.xml$/i.test(a.name)) { limpa(); erro(['O arquivo precisa ser um XML de NF-e (.xml).']); return; }
            if (a.size > 5 * 1048576) { limpa(); erro(['O XML passa de 5 MB. Confira se é mesmo o arquivo da NF-e.']); return; }
            $drop.hide(); $arq.html('<i class="fas fa-file-code"></i><div><b>' + esc(a.name) + '</b><span>' + tam(a.size) + ' · pronto para ler</span></div><button type="button" class="tz-btn sm" data-xmlx title="Trocar arquivo">Trocar</button>').show(); $ok.prop('disabled', false);
        }
        $in.on('change', escolhe);
        m.$el.on('click', '[data-xmlx]', function () { limpa(); $in.trigger('click'); });
        $drop.on('dragover dragenter', function (e) { e.preventDefault(); $drop.addClass('on'); }).on('dragleave drop', function () { $drop.removeClass('on'); }).on('drop', function (e) {
            e.preventDefault(); var fs = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files; if (fs && fs.length) { $in[0].files = fs; escolhe(); }
        });
    });
    // ---- buscar notas direto da Receita (SEFAZ) com o certificado A1 já cadastrado em Compras > Notas
    $(document).on('click', '#supNotaSefaz', function () {
        var h = new Date(), a = new Date(h.getFullYear(), h.getMonth(), h.getDate() - 30), p2 = function (n) { return (n < 10 ? '0' : '') + n; }, ymd = function (d) { return d.getFullYear() + '-' + p2(d.getMonth() + 1) + '-' + p2(d.getDate()); };
        var corpo = '<div id="sfStatus" class="sf-st">Verificando o certificado...</div>' +
            '<div class="sf-filtros"><input class="tz-in" id="sfBusca" placeholder="Buscar por fornecedor, CNPJ, número ou chave">' +
            '<label class="rc-lb">De <input type="date" class="tz-in" id="sfDe" value="' + ymd(a) + '"></label><label class="rc-lb">Até <input type="date" class="tz-in" id="sfAte"></label>' +
            '<label class="rc-lb sf-oc"><input type="checkbox" id="sfOcultar" checked> ocultar já lançadas</label><span class="sf-sp"></span>' +
            '<button type="button" class="tz-btn primary sm" id="sfConsulta"><i class="fas fa-sync-alt"></i> Consultar a Receita agora</button></div>' +
            '<div class="sl-chips" id="sfChips" style="margin:8px 0"></div><div id="sfLote" class="sf-lote" style="display:none"></div>' +
            '<div id="sfLista"><div class="sl-vazio">Carregando...</div></div><div id="sfMais" style="text-align:center;margin-top:8px"></div>' +
            '<div class="sf-nota"><i class="fas fa-info-circle"></i> A Receita só entrega o XML completo depois da <b>ciência da operação</b>, e só aceita a ciência em até <b>10 dias</b> da emissão. Depois disso, peça o XML ao fornecedor e use <b>Enviar XML</b>.</div>';
        var m = modal('Buscar notas na Receita (SEFAZ)', corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
        var $e = m.$el, tmr = null, docs = [], pag = 1, total = 0, filtro = 'todas', SELC = {};
        function dt(v) { return v ? fmtData(String(v).substr(0, 10)) : '—'; }
        function status(st) {
            var $s = $e.find('#sfStatus');
            if (!st || !st.configurado) { $s.attr('class', 'sf-st ruim').html('<i class="fas fa-exclamation-triangle"></i> Nenhum certificado A1 cadastrado. <button type="button" class="tz-btn sm" data-sfcert><i class="fas fa-key"></i> Enviar certificado</button>'); $e.find('#sfConsulta').prop('disabled', true); return; }
            if (!st.valido) { $s.attr('class', 'sf-st ruim').html('<i class="fas fa-exclamation-triangle"></i> ' + esc(st.motivo || 'Certificado inválido.') + ' <button type="button" class="tz-btn sm" data-sfcert><i class="fas fa-key"></i> Enviar certificado</button>'); $e.find('#sfConsulta').prop('disabled', true); return; }
            $s.attr('class', 'sf-st ok').html('<i class="fas fa-shield-alt"></i> <b>' + esc(st.titular || 'Certificado A1') + '</b> · válido até ' + dt(st.valido_ate) + ' (' + st.dias_restantes + ' dias) · última consulta: ' + (st.ultima_consulta ? fmtDH(st.ultima_consulta) : 'nunca') +
                (st.liberada ? '' : ' · <b>próxima consulta liberada às ' + fmtDH(st.proxima_consulta) + '</b>') + ' <button type="button" class="tz-btn sm" data-sfcert><i class="fas fa-key"></i> Trocar certificado</button>');
            $e.find('#sfConsulta').prop('disabled', !st.liberada);
        }
        var SF_CH = [['todas', 'Todas'], ['prontas', 'Prontas para lançar'], ['ciencia', 'Podem receber ciência'], ['aguarda', 'Aguardando o XML'], ['vencidas', 'Prazo vencido'], ['lancadas', 'Já lançadas']];
        function classe(d) {
            if (d.nfc_id) return 'lancadas';
            if (d.completo) return 'prontas';
            if (d.manifestacao) return 'aguarda';
            var dias = d.emissao ? Math.floor((Date.now() - new Date(String(d.emissao).substr(0, 10) + 'T12:00:00').getTime()) / 86400000) : 0;
            return dias > 10 ? 'vencidas' : 'ciencia';
        }
        function diasDe(d) { return d.emissao ? Math.floor((Date.now() - new Date(String(d.emissao).substr(0, 10) + 'T12:00:00').getTime()) / 86400000) : 0; }
        function filtros() {
            var n = {todas: docs.length};
            $.each(docs, function (_, d) { var c = classe(d); n[c] = (n[c] || 0) + 1; });
            $e.find('#sfChips').html('<span class="sl-lb">Mostrar</span>' + $.map(SF_CH, function (o) {
                if (o[0] === 'lancadas' && $e.find('#sfOcultar').is(':checked')) return '';
                return '<button type="button" class="sl-chip' + (filtro === o[0] ? ' on' : '') + '" data-sfch="' + o[0] + '">' + o[1] + ' <i>' + (n[o[0]] || 0) + '</i></button>';
            }).join(''));
        }
        function lote() {
            var ch = $.map(SELC, function (v, k) { return v ? k : null; }), $l = $e.find('#sfLote');
            if (!ch.length) { $l.hide(); return; }
            $l.show().html('<b>' + ch.length + '</b> nota(s) selecionada(s) <button type="button" class="tz-btn primary sm" id="sfLoteBt"><i class="fas fa-check-double"></i> Dar ciência nas selecionadas</button> <button type="button" class="sl-pre" id="sfLoteNo">Limpar seleção</button>');
        }
        function desenha() {
            filtros();
            var vis = $.grep(docs, function (d) { return filtro === 'todas' || classe(d) === filtro; });
            var podem = $.grep(vis, function (d) { return classe(d) === 'ciencia'; }).length;
            var cab = ['<input type="checkbox" id="sfTodos" title="Selecionar todas que podem receber ciência"' + (podem ? '' : ' disabled') + '>', 'Fornecedor', 'Nota', 'Emissão', 'Valor', 'Situação', ''];
            $e.find('#sfLista').html(tabela(cab, $.map(vis, function (d) {
                var c = classe(d), dias = diasDe(d), restam = 10 - dias, sub = '', sit, ac;
                if (c === 'lancadas') { sit = badge('Já lançada', 'green'); ac = ''; }
                else if (c === 'prontas') { sit = badge('XML completo', 'blue'); ac = btn('data-sflanca="' + esc(d.chave) + '"', 'Lançar nota', 'primary sm'); }
                else if (c === 'aguarda') { sit = badge('Ciência dada', 'orange'); sub = 'aguardando a Receita liberar o XML'; ac = btn('data-sfbusca="' + esc(d.chave) + '"', 'Buscar XML'); }
                else if (c === 'vencidas') { sit = badge('Prazo vencido', 'red'); sub = 'ciência não é mais aceita'; ac = btn('data-sfxml="1"', 'Enviar XML'); }
                else { sit = badge('Só resumo', ''); sub = restam <= 0 ? 'ciência: último dia' : 'ciência: ' + restam + ' dia(s) restantes'; ac = btn('data-sfcien="' + esc(d.chave) + '"', 'Dar ciência'); }
                var ck = c === 'ciencia' ? '<input type="checkbox" data-sfsel="' + esc(d.chave) + '"' + (SELC[d.chave] ? ' checked' : '') + '>' : '';
                return '<tr' + (SELC[d.chave] ? ' class="sf-on"' : '') + '><td style="width:28px">' + ck + '</td><td><b>' + esc(d.emitente || '—') + '</b><div class="tz-sub">' + esc(d.cnpj || '') + '</div>' + (d.chave ? '<div class="sf-chave" data-sfcopia="' + esc(d.chave) + '" title="Clique para copiar a chave de acesso"><i class="far fa-copy"></i> ' + esc(String(d.chave).replace(/(\d{4})(?=\d)/g, '$1 ')) + '</div>' : '') + '</td><td class="tz-nw">NF ' + esc(d.numero || '—') + '</td><td class="tz-nw">' + dt(d.emissao) + '<div class="tz-sub">há ' + dias + ' dia(s)</div></td><td class="tz-nw"><b>' + brl(d.valor) + '</b></td><td>' + sit + (sub ? '<div class="tz-sub">' + sub + '</div>' : '') + '</td><td class="tz-ib">' + ac + '</td></tr>';
            }), docs.length ? 'Nenhuma nota nesta situação.' : 'Nenhuma nota neste período. Clique em "Consultar a Receita agora" para buscar as novas.'));
            $e.find('#sfMais').html(docs.length < total ? '<button type="button" class="tz-btn sm" id="sfMaisBt">Mostrar mais (' + docs.length + ' de ' + total + ')</button>' : (total ? '<span class="tz-sub">' + total + ' nota(s) no período</span>' : ''));
            lote();
        }
        function lista(mais) {
            if (!mais) { pag = 1; docs = []; SELC = {}; } else { pag++; }
            var q = {busca: $e.find('#sfBusca').val() || '', de: $e.find('#sfDe').val() || '', ate: $e.find('#sfAte').val() || '', ocultar: $e.find('#sfOcultar').is(':checked') ? 1 : 0, por_pagina: 50, pagina: pag};
            return req('GET', '/nfc/sefaz/documentos', q).then(function (r) {
                status(r.status_cert); total = r.total || 0; docs = docs.concat(r.documentos || []); desenha();
            }, function (xhr) { $e.find('#sfLista').html('<div class="sl-vazio">' + esc(errosDe(xhr)[0]) + '</div>'); });
        }
        function agora(bt, fn) { var $b = $(bt), r = $b.html(); $b.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>'); return fn().always(function () { $b.prop('disabled', false).html(r); }); }
        $e.on('input', '#sfBusca', function () { clearTimeout(tmr); tmr = setTimeout(function () { lista(); }, 350); });
        $e.on('change', '#sfDe, #sfAte', function () { lista(); });
        $e.on('change', '#sfOcultar', function () { if (filtro === 'lancadas') filtro = 'todas'; lista(); });
        $e.on('click', '[data-sfcopia]', function () {
            var ch = String($(this).data('sfcopia')), $i = $(this).find('i');
            function feito() { $i.attr('class', 'fas fa-check'); setTimeout(function () { $i.attr('class', 'far fa-copy'); }, 1500); }
            if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(ch).then(feito); return; }
            var t = $('<textarea style="position:fixed;opacity:0">').val(ch).appendTo('body'); t[0].select(); try { document.execCommand('copy'); feito(); } catch (x) {} t.remove();
        });
        $e.on('click', '[data-sfch]', function () { filtro = String($(this).data('sfch')); desenha(); });
        $e.on('click', '#sfMaisBt', function () { lista(true); });
        $e.on('change', '[data-sfsel]', function () { SELC[String($(this).data('sfsel'))] = this.checked; $(this).closest('tr').toggleClass('sf-on', this.checked); lote(); });
        $e.on('change', '#sfTodos', function () { var on = this.checked; $e.find('[data-sfsel]').each(function () { this.checked = on; SELC[String($(this).data('sfsel'))] = on; $(this).closest('tr').toggleClass('sf-on', on); }); lote(); });
        $e.on('click', '#sfLoteNo', function () { SELC = {}; desenha(); });
        $e.on('click', '#sfLoteBt', function () {
            var ch = $.map(SELC, function (v, k) { return v ? k : null; }); if (!ch.length) return;
            agora(this, function () { return req('POST', '/nfc/sefaz/manifestar-lote', {chaves: ch}).then(function (r) {
                var okn = (r.registradas || []).length, fal = Object.keys(r.falhas || {}).length;
                ok(okn + ' ciência(s) registrada(s)' + (fal ? ', ' + fal + ' recusada(s) pela Receita' : '') + (r.interrompido ? '. Interrompido: ' + r.interrompido : '') + '. Agora clique em "Consultar a Receita agora" para receber os XMLs.');
                return lista();
            }, function (xhr) { erro(xhr); }); });
        });
        $e.on('click', '#sfConsulta', function () {
            agora(this, function () { return req('POST', '/nfc/sefaz/consultar').then(function (r) { var nv = r.novos || {}, res = Number(nv.resNFe) || 0, cmp = Number(nv.procNFe) || 0, tot = res + cmp; ok(tot ? 'Consulta concluída: ' + tot + ' nota(s) nova(s) — ' + cmp + ' com XML completo e ' + res + ' só resumo (dê ciência para receber o XML).' + (r.aviso ? ' ' + r.aviso : '') : 'Consulta concluída: nenhuma nota nova.' + (r.status ? ' Receita: ' + r.status + '.' : '') + (r.aviso ? ' ' + r.aviso : '')); return lista(); }, function (xhr) { erro(xhr); lista(); }); });
        });
        $e.on('click', '[data-sflanca]', function () {
            agora(this, function () { return req('POST', eu(S.id, '/notas/sefaz'), {chave: $(this).data('sflanca')}).then(function (r) { m.close(); previaXml(r.previa); }, function (xhr) { erro(xhr); }); }.bind(this));
        });
        $e.on('click', '[data-sfcien]', function () {
            agora(this, function () { return req('POST', '/nfc/sefaz/manifestar', {chave: $(this).data('sfcien')}).then(function (r) { ok(r.mensagem || r.message || 'Ciência da operação registrada. Consulte a Receita em instantes para receber o XML completo.'); return lista(); }, function (xhr) { erro(xhr); }); }.bind(this));
        });
        $e.on('click', '[data-sfxml]', function () { m.close(); $('#supNotaXml').trigger('click'); });
        $e.on('click', '[data-sfbusca]', function () {
            agora(this, function () { return req('POST', '/nfc/sefaz/buscar-chave', {chave: $(this).data('sfbusca')}).then(function () { ok('XML recebido.'); return lista(); }, function (xhr) { erro(xhr); }); }.bind(this));
        });
        $e.on('click', '[data-sfcert]', function () {
            var corpo2 = '<div class="ct-seg" id="ctAmb"><label class="on"><input type="radio" name="ambiente" value="1" checked><i class="fas fa-industry"></i> Produção<small>notas reais</small></label><label><input type="radio" name="ambiente" value="2"><i class="fas fa-flask"></i> Homologação<small>apenas testes</small></label></div>' +
                '<label class="xml-drop" id="ctDrop"><input type="file" name="certificado" accept=".pfx,.p12"><i class="fas fa-id-card"></i><b>Arraste o certificado A1 aqui</b><span>arquivo .pfx ou .p12 da empresa, ou clique para escolher</span></label>' +
                '<div class="xml-arq" id="ctArq" style="display:none"></div>' +
                '<div class="ct-senha"><label>Senha do certificado</label><div><input type="password" name="senha" class="tz-in" autocomplete="new-password" placeholder="Senha definida ao emitir o certificado"><button type="button" class="tz-btn sm" id="ctOlho" title="Mostrar ou ocultar a senha"><i class="fas fa-eye"></i></button></div></div>' +
                '<div class="ct-seg-nota"><i class="fas fa-lock"></i> O arquivo fica guardado só neste servidor e a senha é gravada criptografada. O sistema confere a senha, a validade e se o CNPJ é o da empresa.</div>';
            var m2 = modal('Certificado digital A1', corpo2, {sm: true, botoes: [{t: 'Cancelar', fn: function (m2) { m2.close(); }}, {t: '<i class="fas fa-save"></i> Salvar certificado', cls: 'primary', fn: function (m2, $b) { enviar($b); }}]});
            var $c = m2.$el, $in = $c.find('[name=certificado]'), $sn = $c.find('[name=senha]'), $drop = $c.find('#ctDrop'), $arq = $c.find('#ctArq'), $go = $c.find('.tz-mf .primary').prop('disabled', true);
            function pronto() { $go.prop('disabled', !($in[0].files[0] && $sn.val())); }
            function tamC(b) { return Math.max(1, Math.round(b / 1024)) + ' KB'; }
            function limpaC() { $in.val(''); $arq.hide().empty(); $drop.show(); pronto(); }
            function escolheC() {
                var a = $in[0].files[0]; if (!a) { limpaC(); return; }
                if (!/\.(pfx|p12)$/i.test(a.name)) { limpaC(); erro(['O certificado A1 precisa ser um arquivo .pfx ou .p12.']); return; }
                if (a.size > 512 * 1024) { limpaC(); erro(['Arquivo grande demais para um certificado A1 (máximo 512 KB).']); return; }
                $drop.hide(); $arq.html('<i class="fas fa-id-card"></i><div><b>' + esc(a.name) + '</b><span>' + tamC(a.size) + ' · informe a senha abaixo</span></div><button type="button" class="tz-btn sm" data-ctx>Trocar</button>').show(); pronto(); $sn.trigger('focus');
            }
            function enviar($b) {
                var arq = $in[0].files[0], senha = $sn.val();
                if (!arq) { erro(['Selecione o arquivo do certificado (.pfx ou .p12).']); return; }
                if (!senha) { erro(['Informe a senha do certificado.']); return; }
                var fd = new FormData(), rot = $b.html(); fd.append('certificado', arq); fd.append('senha', senha); fd.append('ambiente', $c.find('[name=ambiente]:checked').val());
                $b.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Validando o certificado...');
                req('POST', '/nfc/sefaz/certificado', null, fd).then(function (r) { m2.close(); ok('Certificado cadastrado e validado.'); status(r); return lista(); }, function (xhr) { $b.prop('disabled', false).html(rot); $sn.val('').trigger('focus'); pronto(); erro(xhr); });
            }
            $in.on('change', escolheC);
            $sn.on('input', pronto).on('keydown', function (ev) { if (ev.key === 'Enter' && !$go.prop('disabled')) $go.trigger('click'); });
            $c.on('click', '[data-ctx]', function () { limpaC(); $in.trigger('click'); });
            $c.on('click', '#ctOlho', function () { var v = $sn.attr('type') === 'password'; $sn.attr('type', v ? 'text' : 'password'); $(this).find('i').toggleClass('fa-eye', !v).toggleClass('fa-eye-slash', v); });
            $c.on('change', '[name=ambiente]', function () { $c.find('#ctAmb label').removeClass('on'); $(this).closest('label').addClass('on'); });
            $drop.on('dragover dragenter', function (ev) { ev.preventDefault(); $drop.addClass('on'); }).on('dragleave drop', function () { $drop.removeClass('on'); }).on('drop', function (ev) {
                ev.preventDefault(); var fl = ev.originalEvent.dataTransfer && ev.originalEvent.dataTransfer.files; if (fl && fl.length) { $in[0].files = fl; escolheC(); }
            });
        });
        req('GET', '/nfc/sefaz/status').then(function (r) { status(r); }, function () { status(null); });
        lista();
    });
    // ---- vínculo por semelhança (mesmo método do cadastro de NF-e: índice de Dice sobre as palavras, sem acento, com abreviações)
    function simTokens(t) {
        t = String(t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ').trim();
        var ign = ['de', 'da', 'do', 'das', 'dos', 'com', 'sem', 'para', 'por', 'em', 'no', 'na', 'e', 'a', 'o', 'as', 'os', 'un', 'und', 'pc', 'pct', 'cx', 'kg', 'lt', 'tipo'], o = {};
        $.each(t.split(/\s+/), function (_, p) { if (!p || ign.indexOf(p) >= 0 || (p.length < 2 && !/^\d+$/.test(p))) return; o[p] = 1; });
        return Object.keys(o);
    }
    function simCasam(a, b) { if (a === b) return true; var m = Math.min(a.length, b.length); return m >= 4 && (a.indexOf(b) === 0 || b.indexOf(a) === 0); }
    function simDice(ta, tb) {
        if (!ta.length || !tb.length) return 0;
        var c = 0; $.each(ta, function (_, x) { for (var i = 0; i < tb.length; i++) { if (simCasam(x, tb[i])) { c++; break; } } });
        return 2 * c / (ta.length + tb.length);
    }
    // ---- item da NF-e fora do pedido: escolher (ou cadastrar na hora) o produto do cadastro ao qual o item será ligado
    var FP_OPC = null;
    function fpMsgProd(xhr) {
        var r = (xhr && xhr.responseJSON) || {};
        if (r.errors) { var l = []; $.each(r.errors, function (k, v) { l = l.concat(v); }); return l; }
        return [r.html || r.message || (r.erros && r.erros[0]) || 'Não foi possível concluir a operação.'];
    }
    function fpEscolher(xi, aoEscolher) {
        var corpo = '<div id="fpEscolha">' +
            '<div class="fp-xml"><i class="fas fa-file-invoice"></i><div><b>' + esc(xi.descricao) + '</b><span>' + q4(xi.qtd) + ' ' + esc(xi.und) + ' · ' + brl(xi.valor - xi.desconto) + ' na nota</span></div></div>' +
            '<div class="fp-tit">Parecidos no cadastro de produtos</div><div id="fpSim" class="fp-lista"><div class="tz-sub">Procurando...</div></div>' +
            '<div class="fp-tit">Buscar outro produto</div><input class="tz-in" id="fpBusca" placeholder="Digite parte do nome ou o código" autocomplete="off"><div id="fpRes" class="fp-lista"></div>' +
            '<div class="fp-novo">Não existe no cadastro? <button type="button" class="tz-btn primary sm" id="fpNovo"><i class="fas fa-plus"></i> Cadastrar novo produto</button></div></div>' +
            '<div id="fpCadastro" style="display:none"><div class="fp-xml"><i class="fas fa-box-open"></i><div><b>Cadastrar novo produto</b><span>Dados da NF-e: ' + esc(xi.descricao) + '</span></div></div>' +
            '<div class="tz-fg"><div class="tz-f half"><label>Grupo *</label><select class="tz-sel sem-chosen" id="npGrupo"><option value="">Selecione</option></select></div>' +
            '<div class="tz-f half"><label>Subgrupo *</label><div id="npSubW"><select class="tz-sel sem-chosen" id="npSub"><option value="">Selecione o grupo</option></select></div></div>' +
            '<div class="tz-f full"><label>Descrição *</label><input class="tz-in" id="npDesc" maxlength="100" autocomplete="off"></div>' +
            '<div class="tz-f mid"><label>Unidade de estoque *</label><select class="tz-sel sem-chosen" id="npUnd"><option value="">Selecione</option></select></div>' +
            '<div class="tz-f mid"><label>Tipo *</label><select class="tz-sel sem-chosen" id="npTipo"><option value="Consumo">Consumo</option><option value="Epi">EPI</option><option value="Servico">Serviço</option><option value="Ferramenta">Ferramenta</option><option value="Outros">Outros</option></select></div>' +
            '<div class="tz-f mid"><label>Movimenta estoque *</label><select class="tz-sel sem-chosen" id="npMov"><option value="Sim">Sim</option><option value="Nao">Não</option></select></div></div>' +
            '<div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px"><button type="button" class="tz-btn sm" id="npVolta">Voltar</button><button type="button" class="tz-btn primary sm" id="npSalva"><i class="fas fa-check"></i> Cadastrar e usar</button></div></div>';
        var m = modal('Item fora do pedido', corpo, {sm: true, botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}]});
        var $e = m.$el, tmr = null;
        function usa(p) { m.close(); aoEscolher({id: +p.id, descricao: p.descricao, und: p.und, conta_id: p.conta_id || null}); }
        function cartao(p) {
            return '<div class="fp-it" data-fpusa=\'' + esc(JSON.stringify({id: p.id, descricao: p.descricao, und: p.und, conta_id: p.conta_id || null})) + '\'><div><b>' + esc(p.id) + '</b> · ' + esc(p.descricao) + ' <small>(' + esc(p.und) + ')</small></div>' + (p.pct ? '<span class="fp-pct">' + p.pct + '%</span>' : '') + '<button type="button" class="tz-btn sm">Usar</button></div>';
        }
        $e.on('click', '[data-fpusa]', function () { usa(JSON.parse($(this).attr('data-fpusa'))); });
        // parecidos
        var itens = {}; itens[xi.n] = xi.descricao;
        req('POST', eu(S.id, '/notas/produtos-similares'), {itens: itens}).then(function (r) {
            var l = (r.similares || {})[xi.n] || [];
            $e.find('#fpSim').html(l.length ? $.map(l, cartao).join('') : '<div class="tz-sub">Nenhum produto parecido. Busque abaixo ou cadastre um novo.</div>');
        }, function () { $e.find('#fpSim').html('<div class="tz-sub">Não foi possível buscar os parecidos.</div>'); });
        // busca
        $e.on('input', '#fpBusca', function () {
            var t = $.trim($(this).val()); clearTimeout(tmr);
            if (t.length < 2 && !/^\d+$/.test(t)) { $e.find('#fpRes').empty(); return; }
            tmr = setTimeout(function () {
                req('POST', eu(S.id, '/notas/produtos'), {termo: t}).then(function (r) {
                    var l = r.produtos || [];
                    $e.find('#fpRes').html(l.length ? $.map(l, cartao).join('') : '<div class="tz-sub">Nenhum produto encontrado.</div>');
                });
            }, 300);
        });
        // cadastro rápido
        function opcoes() {
            if (FP_OPC) return $.Deferred().resolve(FP_OPC).promise();
            return req('GET', eu(S.id, '/notas/produtos-opcoes')).then(function (r) { FP_OPC = r; return r; });
        }
        function recriaSub(lista) {
            var $w = $e.find('#npSubW').empty();
            var $s = $('<select class="tz-sel sem-chosen" id="npSub"><option value="">Selecione</option></select>').appendTo($w);
            $.each(lista, function (_, o) { $s.append($('<option>', {value: o.sub_cod, text: o.sub_des})); });
            selectPesquisavel($s[0]);
        }
        $e.on('click', '#fpNovo', function () {
            opcoes().then(function (o) {
                var $g = $e.find('#npGrupo'), $u = $e.find('#npUnd');
                if (!$g.data('ss')) {
                    $.each(o.grupos, function (_, g) { $g.append($('<option>', {value: g.cod, text: g.nome})); });
                    var und = String(xi.und || '').toUpperCase().trim(), achou = '';
                    $.each(o.unidades, function (_, x) { $u.append($('<option>', {value: x.und, text: x.descricao})); if ($.trim(x.und).toUpperCase() === und) achou = x.und; });
                    $u.val(achou);
                    $e.find('#npDesc').val($.trim(xi.descricao).substring(0, 100));
                    $e.find('#npGrupo, #npUnd, #npTipo, #npMov').each(function () { selectPesquisavel(this); });
                    selectPesquisavel($e.find('#npSub')[0]);
                    $e.find('#npGrupo').on('change', function () {
                        var g = $(this).val(); recriaSub([]);
                        if (g) req('POST', '/prod/grupo_subGrupo', {grupo: g}).then(function (l) { recriaSub(l); });
                    });
                }
                $e.find('#fpEscolha').hide(); $e.find('#fpCadastro').show();
            }, function (xhr) { erro(xhr); });
        });
        $e.on('click', '#npVolta', function () { $e.find('#fpCadastro').hide(); $e.find('#fpEscolha').show(); });
        var salvando = false;
        $e.on('click', '#npSalva', function () {
            if (salvando) return;
            var d = {descricao: $.trim($e.find('#npDesc').val()), und: $e.find('#npUnd').val(), tipo: $e.find('#npTipo').val(), mov_estoque: $e.find('#npMov').val(), grupo: $e.find('#npGrupo').val(), SubGrupo: $e.find('#npSub').val()};
            if (!d.descricao || !d.und || !d.grupo || !d.SubGrupo) { erro(['Informe grupo, subgrupo, descrição e unidade.']); return; }
            salvando = true; var $b = $(this).prop('disabled', true);
            function livre() { salvando = false; $b.prop('disabled', false); }
            req('POST', '/prod/validar-bases', $.extend({todas_bases: 1}, d)).then(function (r) {
                var nomes = $.map(r.bases || [], function (b) { return b.nome; }).join(', ') || 'todas as bases';
                return Swal.fire({title: 'Cadastrar em todas as bases?', type: 'question', icon: 'question', showCancelButton: true, showCloseButton: true, confirmButtonText: 'Todas as bases', cancelButtonText: 'Somente esta base',
                    html: 'O produto <b>' + esc(d.descricao) + '</b> será gravado com o <b>mesmo código</b> em: ' + esc(nomes) + '.<br><br>Para gravar apenas na empresa atual, escolha “Somente esta base”.'
                }).then(function (res) { if (res && (res.value || res.isConfirmed)) return 1; if (res && (res.dismiss === 'cancel' || res.dismiss === Swal.DismissReason.cancel)) return 0; return null; });
            }, function (xhr) { livre(); erro(fpMsgProd(xhr)); return null; }).then(function (todas) {
                if (todas === null || todas === undefined) { livre(); return; }
                var dados = $.extend({todas_bases: todas}, d);
                req('POST', '/prod/validar-bases', dados).then(function (r) {
                    var dup = null, baseAtual = String(S.d && S.d.base || '');
                    $.each(r.bases || [], function (i, b) { if (b.duplicado && (!dup || b.base === baseAtual)) dup = b; });
                    if (dup) {
                        livre();
                        Swal.fire({title: 'Produto já cadastrado', type: 'warning', icon: 'warning', showCancelButton: true, confirmButtonText: 'Usar produto ' + dup.duplicado, cancelButtonText: 'Voltar',
                            html: 'Já existe <b>' + esc(d.descricao) + '</b> com o código <b>' + esc(dup.duplicado) + '</b> (' + esc(dup.nome) + ').<br>Nenhum cadastro foi feito.'
                        }).then(function (res) { if (res && (res.value || res.isConfirmed)) usa({id: +dup.duplicado, descricao: d.descricao, und: d.und}); });
                        return;
                    }
                    if (!r.pronto) { livre(); erro((r.erros && r.erros.length) ? r.erros : ['Confira os dados informados.']); return; }
                    req('POST', '/prod/store', dados).then(function (res) {
                        livre(); var p = res.produto || {};
                        var fim = function (cid) { usa({id: +p.codigo, descricao: p.descricao, und: d.und, conta_id: cid}); };
                        req('POST', eu(S.id, '/notas/produtos'), {termo: String(p.codigo)}).then(function (rr) { var x = $.grep(rr.produtos || [], function (z) { return +z.id === +p.codigo; })[0]; fim(x ? x.conta_id : null); }, function () { fim(null); });
                        ok('Produto ' + p.codigo + ' cadastrado' + (todas ? ' em todas as bases' : ' nesta base') + ' e ligado ao item da nota.');
                    }, function (xhr) { livre(); erro(fpMsgProd(xhr)); });
                }, function (xhr) { livre(); erro(fpMsgProd(xhr)); });
            });
        });
    }

    function previaXml(pv) {
        var foraProd = {};
        var d = pv.dados, cand = pv.candidatos || [];
        // semelhança: cada item do XML contra os itens de pedido com saldo; atribuição gulosa, sem repetir o item de pedido
        var tk = {}; $.each(cand, function (_, c) { tk[c.pedido_item_id] = simTokens(c.descricao); });
        var pontos = {}; $.each(d.itens, function (_, xi) { var tx = simTokens(xi.descricao), m = {}; $.each(cand, function (_, c) { m[c.pedido_item_id] = simDice(tx, tk[c.pedido_item_id]); }); pontos[xi.n] = m; });
        var pares = []; $.each(pontos, function (n, m) { $.each(m, function (cid, sc) { if (sc >= 0.5) pares.push({n: n, cid: cid, sc: sc}); }); });
        pares.sort(function (a, b) { return b.sc - a.sc; });
        var escolha = {}, usados = {}; $.each(pares, function (_, p) { if (escolha[p.n] || usados[p.cid]) return; escolha[p.n] = p; usados[p.cid] = 1; });
        var nAuto = Object.keys(escolha).length;
        var autoSc = {}; $.each(escolha, function (n, e) { autoSc[n] = e.sc; });
        var manual = {}, editando = {};
        var opt = function (xi) {
            var m = pontos[xi.n] || {}, e = escolha[xi.n];
            var ordem = cand.slice().sort(function (a, b) { return (m[b.pedido_item_id] || 0) - (m[a.pedido_item_id] || 0); });
            return '<select class="tz-sel sem-chosen" data-xp="' + xi.n + '"><option value="">— ligar a um item de pedido —</option>' + $.map(ordem, function (c) {
                var pc = Math.round((m[c.pedido_item_id] || 0) * 100);
                return '<option value="' + c.pedido_item_id + '"' + (e && String(e.cid) === String(c.pedido_item_id) ? ' selected' : '') + '>' + esc((pc >= 30 ? pc + '% · ' : '') + c.pedido + ' · ' + c.descricao + ' · saldo ' + q4(c.saldo) + ' ' + c.unidade) + '</option>';
            }).join('') + '</select>';
        };
        var avisos = $.map(pv.avisos || [], function (a) { return '<div class="tz-alert" style="margin-bottom:6px">' + esc(a) + '</div>'; }).join('') + (d.itens.length ? '<div class="sf-nota" style="margin:0 0 8px"><i class="fas fa-magic"></i> <b>' + nAuto + ' de ' + d.itens.length + '</b> item(ns) ligado(s) automaticamente por semelhança com o pedido. Confira antes de lançar' + (d.itens.length > nAuto ? '; os demais precisam ser escolhidos manualmente.' : '.') + '</div>' : '');
        var corpo = avisos + '<div class="xp-cab" id="xpCab"><div class="xp-forn"><span>Fornecedor</span><b>' + esc(pv.fornecedor ? pv.fornecedor.razao : d.emitente.nome) + '</b></div><div class="xp-chips"><div><span>Nota</span><b>' + esc(d.numero) + '/' + esc(d.serie) + '</b></div><div><span>Emissão</span><b>' + fmtData(d.emissao) + '</b></div><div class="xp-tot"><span>Total</span><b>' + brl(d.totais.nf) + '</b></div><a class="tz-btn sm xp-danfe" target="_blank" rel="noopener" href="' + eu(S.id, '/notas/xml/' + pv.token + '/danfe') + '" title="Abre o DANFE gerado do XML, em outra aba, para conferir os dados"><i class="fas fa-file-invoice"></i> Abrir DANFE</a></div></div><div class="xp-chave"><i class="fas fa-key"></i> ' + esc(String(d.chave).replace(/(\d{4})(?=\d)/g, '$1 ')) + '</div>' +
            '<div class="tz-fg">' + campo({n: 'conta_id', l: 'Conta do plano de contas', c: 'half', t: 'select', o: contasO()}, {}) + campo({n: 'entrada', l: 'Data de entrada', c: 'mid', t: 'date'}, {entrada: S.d.hoje}) + '</div>' +
            '<div class="xp-tit"><i class="fas fa-list"></i> Itens da nota <small>(' + d.itens.length + ')</small><span class="xp-prog" id="xpProg"></span></div><div class="xp-itens">' + $.map(d.itens, function (xi) {
                return '<div class="xp-it" data-xit="' + xi.n + '"><div class="xp-l"><b>' + esc(xi.descricao) + '</b><span>' + q4(xi.qtd) + ' ' + esc(xi.und) + ' · <strong>' + brl(xi.valor - xi.desconto) + '</strong></span></div><div class="xp-seta"><i class="fas fa-arrow-right"></i></div>' +
                    '<div class="xp-r"><div data-xps="' + xi.n + '">' + opt(xi) + '</div><div data-xpb="' + xi.n + '"></div>' +
                    (can('lancar_item_fora_pedido') ? '<div data-fpw="' + xi.n + '" class="xp-fora"><a href="#" data-fp="' + xi.n + '"><i class="fas fa-plus-circle"></i> Não está no pedido? Lançar como item fora do pedido</a></div>' : '') + '</div>' +
                    '<div class="xp-c"><label>Conversor</label><input class="tz-in" data-xc="' + xi.n + '" placeholder="se a unid. difere" title="Preencha só se a unidade da nota for diferente da do pedido"></div></div>';
            }).join('') + '</div>' +
            '<div id="fpMotivo" style="display:none;margin-top:10px"><div class="sf-nota" style="margin:0 0 6px"><i class="fas fa-info-circle"></i> Itens fora do pedido <b>não consomem saldo de pedido</b> e não entram no controle orçamentário do pedido.</div></div>' +
            '<div class="xp-tit"><i class="fas fa-calendar-alt"></i> Parcelas <small>(duplicatas do XML)</small></div><div class="xp-par">' + tabela(['#', 'Vencimento', 'Valor'], $.map(d.duplicatas.length ? d.duplicatas : [{numero: '1', vencimento: S.d.hoje, valor: d.totais.nf}], function (p, k) { return '<tr><td>' + (k + 1) + '</td><td class="tz-nw">' + fmtData(p.vencimento) + '</td><td class="tz-nw">' + brl(p.valor) + '</td></tr>'; }), '') + '</div>';
        var mp = modal('Nota ' + d.numero + ' — ' + d.emitente.nome, corpo, {botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Lançar nota', cls: 'primary', fn: function (m) {
            var itens = []; m.$el.find('[data-xp]').each(function () { var n = $(this).data('xp'); var fpx = foraProd[n]; itens.push({xml_n: n, pedido_item_id: fpx ? '' : $(this).val(), fora_prod_id: fpx ? fpx.id : '', conversor: m.$el.find('[data-xc="' + n + '"]').val()}); });
            var x = coletar(m.$el); x.xml_token = pv.token; x.itens = itens;
            if (Object.keys(foraProd).length) { x.justificativa_fora = ''; }
            submeter(m, req('POST', eu(S.id, '/notas'), x), recVolta);
        }}]});
        function xpEstado(n) {
            var fx = foraProd[n], $sel = mp.$el.find('[data-xp="' + n + '"]'), v = $sel.val(), $b = mp.$el.find('[data-xpb="' + n + '"]');
            var $s = mp.$el.find('[data-xps="' + n + '"]'), $f = mp.$el.find('[data-fpw="' + n + '"]'), $it = mp.$el.find('[data-xit="' + n + '"]');
            var ligado = true;
            if (fx) {
                $s.hide(); $f.hide();
                $b.html('<div class="xp-ok azul"><i class="fas fa-box-open"></i><div><b>Produto ' + esc(fx.id) + ' — ' + esc(fx.descricao) + ' (' + esc(fx.und) + ')</b><span>' + (fx.lembrado ? 'Vínculo de nota anterior · fora do pedido' : 'Fora do pedido · cadastro de produtos') + '</span></div><a href="#" data-fpdesf="' + n + '">desfazer</a></div>');
            } else if (v && !editando[n]) {
                var c = $.grep(cand, function (x) { return String(x.pedido_item_id) === String(v); })[0] || {};
                var sc = (!manual[n] && autoSc[n]) ? Math.round(autoSc[n] * 100) : null;
                $s.hide(); $f.hide();
                $b.html('<div class="xp-ok ' + (sc === null ? 'azul' : (sc >= 80 ? 'verde' : 'laranja')) + '"><i class="fas fa-link"></i><div><b>' + esc((c.pedido || '') + ' · ' + (c.descricao || '')) + '</b><span>' + (sc === null ? 'Escolhido manualmente' : 'Ligado por semelhança · ' + sc + '%') + ' · saldo ' + q4(c.saldo) + ' ' + esc(c.unidade || '') + '</span></div><a href="#" data-xptroca="' + n + '">trocar</a></div>');
            } else {
                ligado = false; $s.show(); $f.show();
                $b.html(cand.length ? '<div class="xp-sem"><i class="fas fa-exclamation-circle"></i> ' + (editando[n] ? 'Escolha o item do pedido' : 'Sem item ligado — escolha acima') + '</div>' : '');
            }
            $it.toggleClass('xp-feito', ligado);
            var tot = d.itens.length, ok = mp.$el.find('.xp-it.xp-feito').length;
            mp.$el.find('#xpProg').html(ok + ' de ' + tot + ' ligado(s)').toggleClass('tudo', ok === tot);
            mp.$el.find('#fpMotivo').toggle(Object.keys(foraProd).length > 0);
            xpContaSugerida();
        }
        // produto já ligado a este código do fornecedor em nota anterior: entra sozinho (se o item não casou com o pedido)
        var lembrados = 0;
        $.each(pv.vinculos || {}, function (n, p) {
            if (escolha[n] || !can('lancar_item_fora_pedido')) return;
            foraProd[n] = {id: p.id, descricao: p.descricao, und: p.und, conta_id: p.conta_id, conta_origem: p.conta_origem, lembrado: true}; lembrados++;
        });
        $.each(d.itens, function (_, xi) { if (foraProd[xi.n]) { mp.$el.find('[data-xp="' + xi.n + '"]').val('').prop('disabled', true); xpConversor(xi.n, ((pv.vinculos || {})[xi.n] || {}).conversor); } xpEstado(xi.n); });
        if (lembrados) { xpContaSugerida(); mp.$el.find('#xpCab').before('<div class="sf-nota" style="margin:0 0 8px"><i class="fas fa-history"></i> <b>' + lembrados + '</b> item(ns) ligado(s) ao produto pelo <b>vínculo de uma nota anterior</b> deste fornecedor. Confira antes de lançar.</div>'); }
        function xpConversor(n, v) {
            var $i = mp.$el.find('[data-xc="' + n + '"]');
            if (v && !$i.val()) { $i.val(String(+v).replace('.', ',')).attr('title', 'Conversor sugerido pelo cadastro ou por notas anteriores deste produto'); }
        }
        function xpContaSugerida() {
            var $c = mp.$el.find('[name="conta_id"]'), cid = null, origem = '';
            if ($c.val()) return;
            mp.$el.find('[data-xp]').each(function () {
                var v = $(this).val(); if (cid || !v || foraProd[$(this).data('xp')]) return;
                var c = $.grep(cand, function (x) { return String(x.pedido_item_id) === String(v); })[0];
                if (c && c.conta_id) { cid = c.conta_id; origem = 'pelo pedido ' + c.pedido; }
            });
            if (!cid) $.each(foraProd, function (_, p) { if (!cid && p.conta_id) { cid = p.conta_id; origem = p.conta_origem || 'pelo cadastro do produto'; } });
            if (cid && $c.find('option[value="' + cid + '"]').length) {
                $c.val(String(cid)).trigger('change').trigger('chosen:updated');
                $c.closest('.tz-f').find('.xp-dica').remove();
                $c.closest('.tz-f').append('<div class="tz-sub xp-dica" style="color:#15803d"><i class="fas fa-check-circle"></i> Conta sugerida ' + origem + '. Troque se precisar.</div>');
            }
        }
        function fpAtualiza(n) { var $sel = mp.$el.find('[data-xp="' + n + '"]'); if (foraProd[n]) { $sel.val('').prop('disabled', true); } else { $sel.prop('disabled', false); } xpEstado(n); }
        mp.$el.on('click', '[data-fp]', function (e) {
            e.preventDefault(); var n = $(this).data('fp'), xi = null;
            $.each(d.itens, function (_, i) { if (String(i.n) === String(n)) xi = i; });
            if (xi) fpEscolher(xi, function (p) {
                foraProd[n] = p; fpAtualiza(n);
                req('POST', eu(S.id, '/notas/produto-sugestao'), {prod_id: p.id, und_xml: xi.und, fornecedor_cli: pv.fornecedor ? pv.fornecedor.cod : ''}).then(function (r) {
                    var sg = r.sugestao || {};
                    if (foraProd[n] && foraProd[n].id === p.id) { foraProd[n].conta_id = sg.conta_id || foraProd[n].conta_id; foraProd[n].conta_origem = sg.conta_origem; xpConversor(n, sg.conversor); xpContaSugerida(); }
                });
            });
        });
        mp.$el.on('click', '[data-fpdesf]', function (e) { e.preventDefault(); var n = $(this).data('fpdesf'); delete foraProd[n]; fpAtualiza(n); });
        mp.$el.on('click', '[data-xptroca]', function (e) { e.preventDefault(); var n = $(this).data('xptroca'); editando[n] = true; xpEstado(n); });
        mp.$el.on('change', '[data-xp]', function () { var n = $(this).data('xp'); manual[n] = true; editando[n] = false; xpEstado(n); });
    }

    // ---- nota manual: itens com saldo do fornecedor escolhido
    $(document).on('click', '#supNotaManual', function () {
        // Fornecedores com pedido emitido ainda a receber, com quantos pedidos e quanto falta chegar.
        var forn = {};
        $.each(S.d.pedidos || [], function (i, p) {
            if (p.situacao !== 'EMITIDO' || p.recebimento === 'ENCERRADO') return;
            var x = forn[p.fornecedor_cli] = forn[p.fornecedor_cli] || {id: p.fornecedor_cli, nome: p.fornecedor_nome, peds: 0, saldo: 0};
            x.peds++; x.saldo += Math.max(0, Number(p.qtd_pedida) - Number(p.qtd_recebida));
        });
        var lista = $.map(forn, function (x) { return x; }).sort(function (a, b) { return String(a.nome).localeCompare(String(b.nome)); });
        var fora = $.grep(recLinhas(), function (x) { return x.origem === 'fora' && x.aberta; }).length;
        var avisoFora = fora ? '<div class="tz-sub" style="margin-top:10px"><i class="fas fa-info-circle"></i> ' + fora + ' pedido(s) vieram das solicitações de compra: a nota deles é lançada pela tela da solicitação (botão <b>Abrir</b> no cartão do pedido).</div>' : '';
        var corpo;
        if (!lista.length) {
            corpo = '<div class="nm-vazio"><i class="fas fa-inbox"></i><b>Nenhum pedido aguardando nota</b><span>A nota manual só pode ser lançada contra um pedido emitido e ainda não recebido por completo. Emita o pedido na aba <b>Pedidos</b> primeiro.</span></div>' + avisoFora;
        } else {
            corpo = '<div class="tz-sub" style="margin-bottom:8px">Escolha o fornecedor: a nota só pode tratar de pedidos dele.</div><div class="nm-forns">' + $.map(lista, function (x) {
                return '<label class="nm-forn"><input type="radio" name="nmForn" value="' + esc(x.id) + '"' + (lista.length === 1 ? ' checked' : '') + '><i class="fas fa-building"></i><div><b>' + esc(x.nome) + '</b><span>' + x.peds + ' pedido(s) a receber · faltam ' + q4(x.saldo) + ' un.</span></div><em class="fas fa-check-circle"></em></label>';
            }).join('') + '</div>' + avisoFora;
        }
        var m = modal('Lançar nota manual', corpo, {sm: true, botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}].concat(lista.length ? [{t: 'Continuar <i class="fas fa-arrow-right"></i>', cls: 'primary', fn: function (m) {
            var v = m.$el.find('[name=nmForn]:checked').val(); if (!v) { erro(['Escolha o fornecedor.']); return; } m.close(); formNotaManual(Number(v));
        }}] : [])});
        var $ok = m.$el.find('.tz-mf .primary').prop('disabled', !m.$el.find('[name=nmForn]:checked').length);
        m.$el.on('change', '[name=nmForn]', function () { $ok.prop('disabled', false); });
        m.$el.on('dblclick', '.nm-forn', function () { $ok.trigger('click'); });
    });
    function formNotaManual(forn) {
        var linhas = []; $.each(S.d.pedidos || [], function (i, p) { if (p.situacao !== 'EMITIDO' || p.recebimento === 'ENCERRADO' || Number(p.fornecedor_cli) !== forn) return; $.each(p.itens, function (k, it) { var saldo = Number(it.quantidade) - Number(it.quantidade_recebida); if (saldo > 0.0004) linhas.push({p: p, i: it, saldo: saldo}); }); });
        var corpo = '<div class="tz-alert">Informe só os itens que vieram na nota. O valor do item é o da nota (sem frete); o frete e outras despesas entram abaixo e são rateados.</div><div class="tz-fg">' + campo({n: 'numero', l: 'Número da nota', c: 'mid', t: 'text', max: 20}, {}) + campo({n: 'serie', l: 'Série', c: 'w10', t: 'text', max: 5}, {}) + campo({n: 'emissao', l: 'Emissão', c: 'mid', t: 'date'}, {}) + campo({n: 'entrada', l: 'Entrada', c: 'mid', t: 'date'}, {entrada: S.d.hoje}) + campo({n: 'conta_id', l: 'Conta do plano de contas', c: 'half', t: 'select', o: contasO()}, {}) + campo({n: 'frete', l: 'Frete', c: 'mid', t: 'money'}, {}) + campo({n: 'outras_despesas', l: 'Outras despesas', c: 'mid', t: 'money'}, {}) + '</div>' +
            tabela(['Pedido · item', 'Quantidade', 'Valor total', 'Desconto', 'Justificativa (excesso)'], $.map(linhas, function (l) { var id = l.i.id; return '<tr><td>' + esc(l.p.numero) + ' · ' + esc(l.i.descricao) + '<div class="tz-sub">saldo ' + q4(l.saldo) + ' ' + esc(l.i.unidade) + ' · pedido ' + dec(Number(l.i.valor_total) / Math.max(Number(l.i.quantidade), 0.0001), 4) + ' por ' + esc(l.i.unidade) + '</div></td><td><input class="tz-in" data-mq="' + id + '" style="width:100px"></td><td><input class="tz-in" data-mv="' + id + '" style="width:110px"></td><td><input class="tz-in" data-md="' + id + '" style="width:90px"></td><td><input class="tz-in" data-mj="' + id + '"></td></tr>'; }), 'Este fornecedor não tem pedido com saldo.') +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Parcelas (vazio = parcela única na data de entrada)</h3><div class="tz-fg">' + campo({n: 'p1v', l: '1ª parcela — vencimento', c: 'mid', t: 'date'}, {}) + campo({n: 'p1m', l: '1ª parcela — valor', c: 'mid', t: 'money'}, {}) + campo({n: 'p2v', l: '2ª parcela — vencimento', c: 'mid', t: 'date'}, {}) + campo({n: 'p2m', l: '2ª parcela — valor', c: 'mid', t: 'money'}, {}) + '</div>';
        modal('Nota manual — ' + (S.d.pedidos.filter(function (p) { return Number(p.fornecedor_cli) === forn; })[0] || {}).fornecedor_nome, corpo, {botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Lançar nota', cls: 'primary', fn: function (m) {
            var itens = []; m.$el.find('[data-mq]').each(function () { var id = $(this).data('mq'), q = String($(this).val() || '').trim(); if (q) itens.push({pedido_item_id: id, quantidade: q, valor_total: m.$el.find('[data-mv="' + id + '"]').val(), desconto: m.$el.find('[data-md="' + id + '"]').val(), justificativa: m.$el.find('[data-mj="' + id + '"]').val()}); });
            var x = coletar(m.$el), parcelas = []; if (x.p1v && x.p1m) parcelas.push({vencimento: x.p1v, valor: x.p1m}); if (x.p2v && x.p2m) parcelas.push({vencimento: x.p2v, valor: x.p2m});
            var corpoEnvio = {numero: x.numero, serie: x.serie, emissao: x.emissao, entrada: x.entrada, conta_id: x.conta_id, frete: x.frete, outras_despesas: x.outras_despesas, itens: itens}; if (parcelas.length) corpoEnvio.parcelas = parcelas;
            submeter(m, req('POST', eu(S.id, '/notas'), corpoEnvio), recVolta);
        }}]});
    }

    function tControle() {
        var d = S.d, c = d.controle || {itens: [], totais: {}}, t = c.totais;
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(5,1fr);margin-bottom:12px"><div><span>Orçado (plano)</span><b>' + brl(t.orcado) + '</b></div><div><span>Comprometido</span><b>' + brl(t.comprometido) + '</b><small class="tz-sub">' + dec(t.pct, 1) + '% do orçado</small></div><div><span>Saldo</span><b>' + brl(t.saldo) + '</b></div><div><span>Estouro</span><b style="color:' + (t.estouro > 0 ? '#c0392b' : 'inherit') + '">' + brl(t.estouro) + '</b></div><div><span>Orçamento total</span><b>' + brl(t.orcamento_total) + '</b></div></div>';
        return h + sec('Orçado × solicitado × comprometido por item', '') + '<div class="tz-sub" style="margin-bottom:6px">Comprometido = pedidos gerados, aguardando, aprovados e emitidos (cancelados saem). Vermelho = acima do orçado do item.</div>' + tabela(['Mês', 'Item', 'Orçado', 'Solicitado (est.)', 'Comprometido', 'Saldo', '% usado'], $.map(c.itens, function (i) {
            return '<tr><td>' + mesFmt(i.mes) + '</td><td>' + esc(i.descricao) + (i.tipo !== 'MATERIAL' ? ' ' + badge('contratação', '') : '') + '</td><td class="tz-nw">' + brl(i.orcado) + '</td><td class="tz-nw">' + brl(i.solicitado_valor) + '</td><td class="tz-nw"' + (i.estourado ? ' style="color:#c0392b;font-weight:700"' : '') + '>' + brl(i.comprometido) + '</td><td class="tz-nw">' + brl(i.saldo) + '</td><td>' + (i.pct === null ? '—' : '<div style="background:#e9eef5;border-radius:4px;height:8px;width:90px;display:inline-block;vertical-align:middle"><div style="background:' + (i.estourado ? '#c0392b' : '#1d9969') + ';height:8px;border-radius:4px;width:' + Math.min(100, i.pct) + '%"></div></div> ' + dec(i.pct, 0) + '%') + '</td></tr>';
        }), 'Sem plano de compras vigente.');
    }

    /* ------------------------------------------------------------------ ETAPA 4: contratos e aditivos */
    var COR_CTR = {RASCUNHO: '', AGUARDA_APROVACAO: 'orange', APROVADO: 'blue', AGUARDANDO_ASSINATURA: 'purple', ATIVO: 'green', ENCERRADO: '', CANCELADO: 'red'};
    var COR_ADT = {RASCUNHO: '', AGUARDA_APROVACAO: 'orange', APROVADO: 'blue', APLICADO: 'green', RECUSADO: 'red', CANCELADO: 'red'};
    var CTR_PASSOS = ['RASCUNHO', 'AGUARDA_APROVACAO', 'APROVADO', 'AGUARDANDO_ASSINATURA', 'ATIVO'];
    function tContratos() {
        var d = S.d, k = d.kpis, ed = can('contratar'), lista = d.contratos || [];
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(3,1fr);margin-bottom:12px"><div><span>Contratos ativos</span><b>' + (k.contratos_ativos || 0) + '</b></div><div><span>Valor dos contratos ativos</span><b>' + brl(k.contratos_valor || 0) + '</b></div><div><span>Em aprovação / assinatura</span><b>' + (k.contratos_pendentes || 0) + '</b></div></div>';
        return h + sec('Contratos de empreitada, serviço e fornecimento', ed ? btn('id="supNovoCtr"', 'Novo contrato', 'primary sm', 'fa-file-signature') : '') + tabela(['Contrato', 'Fornecedor', 'Tipo', 'Valor', 'Prazo', 'Aditivos', 'Situação', ''], $.map(lista, function (c) {
            return '<tr><td><b>' + esc(c.numero) + '</b><div class="tz-sub">' + esc(c.criado_por || '') + '</div></td><td>' + esc(c.fornecedor_nome) + '</td><td>' + esc(C.tiposContrato[c.tipo]) + '</td><td class="tz-nw"><b>' + brl(c.valor) + '</b>' + (Number(c.valor) !== Number(c.valor_original) ? '<div class="tz-sub">original ' + brl(c.valor_original) + '</div>' : '') + '</td><td>' + fmtData(c.prazo_inicio) + ' a ' + fmtData(c.prazo_fim) + '</td><td>' + c.aditivos.length + '</td><td>' + badge(C.situacoesContrato[c.situacao], COR_CTR[c.situacao]) + '</td><td class="tz-ib">' + btn('data-ctr="' + c.id + '"', 'Abrir') + '</td></tr>';
        }), 'Nenhum contrato.');
    }
    $(document).on('click', '[data-ctr]', function () { abrirContrato(Number($(this).data('ctr'))); });
    $(document).on('click', '#supNovoCtr', function () { formContrato(null); });
    function ctrRecarrega(cid) { $('.tz-modal-bg').last().remove(); return carregar(S.id).then(function () { S.tab = 'contratos'; render(); abrirContrato(cid); }); }

    function formContrato(c) {
        var vig = sel1(S.d.planos, S.d.plano_vigente); if (!vig) { erro(['Não há plano de compras vigente para montar o contrato.']); return; }
        var contas = $.map(S.d.contas || [], function (x) { return {id: x.Cod, nome: x.Cod + ' — ' + x.Conta}; });
        var itens = {}; if (c) $.each(c.itens, function (i, x) { itens[x.plano_item_id] = x; });
        var fixos = [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposO(C.tiposContrato), vazio: false}, {n: 'prazo_inicio', l: 'Início', c: 'mid', t: 'date'}, {n: 'prazo_fim', l: 'Término', c: 'mid', t: 'date'}, {n: 'retencao_pct', l: 'Retenção (%)', c: 'mid', t: 'money', v: '0'}, {n: 'garantia_pct', l: 'Garantia (%)', c: 'mid', t: 'money', v: '0'}, {n: 'conta_id', l: 'Conta', c: 'half', t: 'select', o: contas},
            {n: 'objeto', l: 'Objeto do contrato', c: 'full', t: 'textarea', rows: 2}, {n: 'garantias', l: 'Outras garantias', c: 'full', t: 'text', max: 400}];
        var vals = c ? $.extend({}, c, {retencao_pct: c.retencao_pct, garantia_pct: c.garantia_pct}) : {tipo: 'EMPREITADA'};
        var corpo = '<div class="tz-fg"><div class="tz-f full"><label>Fornecedor / prestador</label><input class="tz-in" id="supCtrFornQ" placeholder="Buscar por nome, CNPJ ou código" value="' + esc(c ? c.fornecedor_nome : '') + '"><input type="hidden" name="fornecedor_cli" value="' + (c ? c.fornecedor_cli : '') + '"><div id="supCtrFornRes" class="tz-list" style="margin-top:4px"></div></div>' + $.map(fixos, function (f) { return campo(f, vals); }).join('') + '</div>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Itens do plano contratados</h3>' + tabela(['', 'Item', 'Orçado un.', 'Quantidade', 'Valor unitário (R$)'], $.map($.grep(vig.itens, function (i) { return i.sem_produto != 1 || i.tipo !== 'MATERIAL'; }), function (i) {
                var u = Number(i.qtd_orcada) > 0 ? Number(i.valor_estimado) / Number(i.qtd_orcada) : 0, x = itens[i.id];
                return '<tr><td><input type="checkbox" data-ci="' + i.id + '"' + (x ? ' checked' : '') + '></td><td>' + esc(i.descricao) + '<div class="tz-sub">' + esc(C.tiposItem[i.tipo] || i.tipo) + ' · ' + mesFmt(i.mes) + ' · orçado ' + q4(i.qtd_orcada) + ' ' + esc(i.unidade) + '</div></td><td class="tz-nw">' + brl(u) + '</td><td><input class="tz-in" style="width:100px" data-cq="' + i.id + '" inputmode="decimal" value="' + (x ? q4(x.quantidade) : '') + '"></td><td><input class="tz-in" style="width:110px" data-cu="' + i.id + '" inputmode="decimal" value="' + (x ? q4(x.vlr_unit) : '') + '"></td></tr>';
            }), 'Plano sem itens.') +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Cronograma físico-financeiro <span class="tz-sub" id="supCtrSoma"></span></h3><div id="supCtrParc"></div>' + btn('id="supCtrAddParc"', 'Adicionar parcela', 'sm', 'fa-plus');
        var m = modal(c ? 'Editar contrato ' + c.numero : 'Novo contrato', corpo, {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); if (c) abrirContrato(c.id); }}, {t: 'Salvar', cls: 'primary', fn: function (mm) {
            var x = coletar(mm.$el); x.itens = []; x.parcelas = [];
            mm.$el.find('[data-ci]:checked').each(function () { var id = $(this).data('ci'); x.itens.push({plano_item_id: id, quantidade: mm.$el.find('[data-cq="' + id + '"]').val(), vlr_unit: mm.$el.find('[data-cu="' + id + '"]').val()}); });
            mm.$el.find('#supCtrParc .supp').each(function () { var $r = $(this); x.parcelas.push({descricao: $r.find('[data-pd]').val(), percentual: $r.find('[data-pp]').val(), vencimento: $r.find('[data-pv]').val(), condicao: $r.find('[data-pc]').val()}); });
            if (c) x.versao = c.versao;
            submeter(mm, req('POST', c ? eu(S.id, '/contratos/' + c.id) : eu(S.id, '/contratos'), x), function (r) { return carregar(S.id).then(function () { S.tab = 'contratos'; render(); abrirContrato(c ? c.id : r.id); }); });
        }}]});
        function linha(p) { return '<div class="tz-fg supp" style="margin-bottom:4px"><div class="tz-f half"><input class="tz-in" data-pd placeholder="Descrição da parcela" value="' + esc(p.descricao || '') + '"></div><div class="tz-f code"><input class="tz-in" data-pp placeholder="%" inputmode="decimal" value="' + (p.percentual ? dec(p.percentual, 2) : '') + '"></div><div class="tz-f mid"><input class="tz-in" type="date" data-pv value="' + String(p.vencimento || '').slice(0, 10) + '"></div><div class="tz-f mid"><input class="tz-in" data-pc placeholder="Condição / marco" value="' + esc(p.condicao || '') + '"></div><div class="tz-f code"><button type="button" class="tz-btn sm danger" data-pdel>✕</button></div></div>'; }
        function soma() { var s = 0; m.$el.find('[data-pp]').each(function () { var v = parseFloat(String($(this).val()).replace(/\./g, '').replace(',', '.')); if (!isNaN(v)) s += v; }); m.$el.find('#supCtrSoma').text('(soma ' + dec(s, 2) + '% — deve fechar 100%)').css('color', Math.abs(s - 100) < 0.0001 ? '#1d9969' : '#c0392b'); }
        var ps = c ? $.grep(c.parcelas, function (p) { return !p.aditivo_id; }) : [{descricao: 'Mobilização', percentual: 30}, {descricao: 'Medição intermediária', percentual: 40}, {descricao: 'Entrega final', percentual: 30}];
        m.$el.find('#supCtrParc').html($.map(ps, linha).join('')); soma();
        m.$el.on('click', '#supCtrAddParc', function () { m.$el.find('#supCtrParc').append(linha({})); });
        m.$el.on('click', '[data-pdel]', function () { $(this).closest('.supp').remove(); soma(); }); m.$el.on('input', '[data-pp]', soma);
        var t; m.$el.on('input', '#supCtrFornQ', function () { var v = this.value; m.$el.find('[name=fornecedor_cli]').val(''); clearTimeout(t); if (v.length < 2) { m.$el.find('#supCtrFornRes').html(''); return; } t = setTimeout(function () { req('GET', eu(S.id, '/fornecedores'), {q: v}).then(function (r) { m.$el.find('#supCtrFornRes').html($.map(r.itens, function (x) { return '<div class="tz-item" style="cursor:pointer" data-fn="' + x.Cod + '" data-nm="' + esc(x.Razao) + '"><div><b>' + esc(x.Razao) + '</b> <span class="tz-sub">cód. ' + x.Cod + '</span></div></div>'; }).join('')); }, function (xhr) { erro(xhr); }); }, 300); });
        m.$el.on('click', '[data-fn]', function () { m.$el.find('[name=fornecedor_cli]').val($(this).data('fn')); m.$el.find('#supCtrFornQ').val($(this).data('nm')); m.$el.find('#supCtrFornRes').html(''); });
    }

    function abrirContrato(cid) {
        var c = sel1(S.d.contratos, cid); if (!c) return; var sit = c.situacao, pr = function (a) { return P(a); }, idx = CTR_PASSOS.indexOf(sit);
        var passos = '<div class="tz-flow" style="padding:8px 0;border:0">' + $.map(CTR_PASSOS, function (s, i) { return '<div class="tz-step ' + (idx > i || sit === 'ATIVO' || sit === 'ENCERRADO' ? 'done' : (idx === i ? 'current' : '')) + '">' + esc(C.situacoesContrato[s]) + '</div>'; }).join('') + '</div>';
        var corpo = passos + '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesContrato[sit], COR_CTR[sit]) + '</b></div><div><span>Valor</span><b>' + brl(c.valor) + '</b></div><div><span>Retenção / garantia</span><b>' + dec(c.retencao_pct, 2) + '% / ' + dec(c.garantia_pct, 2) + '%</b></div><div><span>Orçado dos itens</span><b>' + brl(c.valor_orcado) + '</b></div></div>' +
            '<table class="tz-tbl" style="margin-top:10px"><tbody><tr><td>Fornecedor</td><td>' + esc(c.fornecedor_nome) + '</td><td>Tipo</td><td>' + esc(C.tiposContrato[c.tipo]) + '</td></tr><tr><td>Prazo</td><td>' + fmtData(c.prazo_inicio) + ' a ' + fmtData(c.prazo_fim) + '</td><td>Conta</td><td>' + c.conta_id + '</td></tr><tr><td>Objeto</td><td colspan="3">' + esc(c.objeto) + '</td></tr>' + (c.garantias ? '<tr><td>Garantias</td><td colspan="3">' + esc(c.garantias) + '</td></tr>' : '') + (c.parecer ? '<tr><td>Decisão</td><td colspan="3">' + esc(c.parecer) + '<div class="tz-sub">' + esc(c.decidido_por || '') + ' · ' + fmtDH(c.decidido_em) + '</div></td></tr>' : '') + (c.motivo ? '<tr><td>Motivo</td><td colspan="3">' + esc(c.motivo) + '</td></tr>' : '') + '</tbody></table>' +
            (c.estouro_valor > 0 ? '<div class="tz-alert" style="margin-top:8px"><b>Estouro do orçado:</b> ' + brl(c.estouro_valor) + (c.estouro_aprovado > 0 ? ' (aprovado ' + brl(c.estouro_aprovado) + ')' : ' — exige alçada de quem não preparou.') + '</div>' : '') +
            (c.alcadas.length && sit === 'AGUARDA_APROVACAO' ? '<div class="tz-sub" style="margin-top:6px"><b>Alçadas exigidas:</b> ' + $.map(c.alcadas, function (a) { return esc(C.tiposAlcada[a.tipo]) + ' ' + (a.tipo === 'ACIMA_ORCADO' ? dec(a.valor, 2) + '%' : brl(a.valor)); }).join(' · ') + '</div>' : '') +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Itens</h3>' + tabela(['Item', 'Qtd', 'Unitário', 'Total', 'Orçado'], $.map(c.itens, function (i) { return '<tr><td>' + esc(i.descricao) + '</td><td class="tz-nw">' + q4(i.quantidade) + ' ' + esc(i.unidade) + '</td><td class="tz-nw">' + brl(i.vlr_unit) + '</td><td class="tz-nw">' + brl(i.valor_total) + '</td><td class="tz-nw">' + brl(i.orcado_valor) + '</td></tr>'; }), '') +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Cronograma físico-financeiro</h3>' + tabela(['#', 'Descrição', '%', 'Valor', 'Vencimento', 'Condição'], $.map(c.parcelas, function (p) { return '<tr><td>' + p.ordem + '</td><td>' + esc(p.descricao) + (p.aditivo_id ? ' ' + badge('aditivo', 'blue') : '') + '</td><td>' + dec(p.percentual, 2) + '%</td><td class="tz-nw">' + brl(p.valor) + '</td><td>' + fmtData(p.vencimento) + '</td><td>' + esc(p.condicao || '') + '</td></tr>'; }), '') +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Minutas e termos (imutáveis)</h3>' + tabela(['Tipo', 'Versão', 'Quando', 'Quem', 'SHA-256', ''], $.map(c.versoes, function (v) { return '<tr><td>' + esc(v.tipo === 'ADITIVO' ? 'Termo de aditivo' : 'Minuta') + '</td><td>V' + v.versao + (c.minuta_versao == v.versao && v.tipo === 'MINUTA' ? ' ' + badge('vigente', 'green') : '') + '</td><td>' + fmtDH(v.created_at) + '</td><td>' + esc(v.usuario || '') + '</td><td><span class="prj-hash">' + esc(String(v.hash_sha256).substr(0, 16)) + '…</span></td><td><a target="_blank" rel="noopener" href="' + eu(S.id, '/contratos/' + c.id + '/minuta/' + v.versao) + (v.tipo === 'ADITIVO' ? '?tipo=ADITIVO' : '') + '">Abrir texto</a></td></tr>'; }), 'Nenhuma minuta gerada.') +
            (c.assinaturas.length ? '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Assinaturas (registro manual do documento assinado)</h3>' + tabela(['Parte', 'Situação', 'Assinado em', 'Arquivo', ''], $.map(c.assinaturas, function (a) { return assRow(a, c, pr('contratar') && sit === 'AGUARDANDO_ASSINATURA'); }), '') : '');
        // aditivos
        if (c.aditivos.length || sit === 'ATIVO') {
            corpo += '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Aditivos</h3>' + tabela(['Nº', 'Tipo', 'Alteração', 'Motivo', 'Situação', 'Ações'], $.map(c.aditivos, function (a) {
                var ac = '', ur = eu(S.id, '/aditivos/' + a.id + '/acao');
                if (a.situacao === 'RASCUNHO' && pr('contratar')) ac += btn('data-adac="enviar_aprovacao:' + a.id + '"', 'Enviar à aprovação', 'primary sm');
                if (a.situacao === 'AGUARDA_APROVACAO' && pr('aprovar_contrato')) ac += btn('data-adac="aprovar:' + a.id + '"', 'Aprovar', 'primary sm') + btn('data-adac="reprovar:' + a.id + '"', 'Recusar', 'danger sm');
                if (a.situacao === 'APROVADO' && pr('contratar') && !a.termo_versao) ac += btn('data-adac="gerar_termo:' + a.id + '"', 'Gerar termo', 'primary sm');
                if (a.situacao === 'APROVADO' && a.termo_versao && pr('ativar_contrato') && !$.grep(a.assinaturas, function (s) { return s.situacao !== 'ASSINADO'; }).length) ac += btn('data-adac="aplicar:' + a.id + '"', 'Aplicar ao contrato', 'primary sm');
                if (['RASCUNHO', 'AGUARDA_APROVACAO', 'APROVADO'].indexOf(a.situacao) >= 0 && pr('contratar')) ac += btn('data-adac="cancelar:' + a.id + '"', 'Cancelar', 'danger sm');
                var ass = a.assinaturas.length && a.situacao === 'APROVADO' ? $.map(a.assinaturas, function (s) { return assRow(s, c, pr('contratar')); }).join('') : '';
                return '<tr><td>' + a.numero + '</td><td>' + esc(C.tiposAditivo[a.tipo]) + '</td><td>' + (Number(a.delta_valor) ? (a.delta_valor > 0 ? '+' : '') + brl(a.delta_valor) : '') + (a.novo_prazo_fim ? ' prazo até ' + fmtData(a.novo_prazo_fim) : '') + '</td><td>' + esc(a.motivo) + (a.parecer ? '<div class="tz-sub">' + esc(a.parecer) + '</div>' : '') + '</td><td>' + badge(C.situacoesAditivo[a.situacao], COR_ADT[a.situacao]) + (a.alcadas.length && a.situacao === 'AGUARDA_APROVACAO' ? '<div class="tz-sub">' + $.map(a.alcadas, function (x) { return esc(C.tiposAlcada[x.tipo]) + ' ' + brl(x.valor); }).join(' · ') + '</div>' : '') + '</td><td class="tz-ib">' + ac + '</td></tr>' + (ass ? '<tr><td colspan="6"><table class="tz-tbl"><tbody>' + ass + '</tbody></table></td></tr>' : '');
            }), 'Nenhum aditivo.');
        }
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}], url = eu(S.id, '/contratos/' + c.id + '/acao'), ac = function (a, extra) { return req('POST', url, $.extend({acao: a}, extra)).then(function (r) { ok(r.message); return ctrRecarrega(cid); }, function (xhr) { erro(xhr); }); };
        if (sit === 'RASCUNHO' && pr('contratar')) bt.push({t: 'Editar', fn: function (m) { m.close(); formContrato(c); }}, {t: 'Enviar à aprovação', cls: 'primary', fn: function (m) { m.close(); ac('enviar_aprovacao'); }});
        if (sit === 'AGUARDA_APROVACAO' && pr('aprovar_contrato')) bt.push({t: 'Aprovar', cls: 'primary', fn: function (m) { m.close(); pedirTexto('Aprovar contrato', 'Parecer da aprovação', 10).then(function (j) { if (j) ac('aprovar', {parecer: j}); }); }}, {t: 'Reprovar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Reprovar contrato', 'Parecer', 10).then(function (j) { if (j) ac('reprovar', {parecer: j}); }); }});
        if (sit === 'APROVADO' && pr('contratar')) bt.push({t: 'Gerar minuta', fn: function (m) { m.close(); ac('minuta'); }}, {t: 'Enviar para assinatura', cls: 'primary', fn: function (m) { m.close(); confirmar('Enviar para assinatura', 'O conteúdo da minuta vigente fica congelado por hash.', 'Enviar').then(function (r) { if (r) ac('enviar_assinatura'); else abrirContrato(cid); }); }});
        if (sit === 'AGUARDANDO_ASSINATURA' && pr('ativar_contrato')) bt.push({t: 'Ativar contrato', cls: 'primary', fn: function (m) { m.close(); confirmar('Ativar contrato', 'Todas as assinaturas precisam estar registradas. Depois de ativo, só aditivos alteram o contrato.', 'Ativar').then(function (r) { if (r) ac('ativar'); else abrirContrato(cid); }); }});
        if (sit === 'ATIVO' && pr('contratar')) bt.push({t: 'Novo aditivo', fn: function (m) { m.close(); formAditivo(c); }});
        if (sit === 'ATIVO' && pr('ativar_contrato')) bt.push({t: 'Encerrar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Encerrar contrato', 'Motivo do encerramento', 10).then(function (j) { if (j) ac('encerrar', {motivo: j}); }); }});
        if (['RASCUNHO', 'AGUARDA_APROVACAO', 'APROVADO', 'AGUARDANDO_ASSINATURA'].indexOf(sit) >= 0 && pr('ativar_contrato')) bt.push({t: 'Cancelar contrato', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Cancelar contrato', 'Motivo do cancelamento', 10).then(function (j) { if (j) ac('cancelar', {motivo: j}); }); }});
        modal('Contrato ' + c.numero, corpo, {botoes: bt});
    }
    function assRow(a, c, pode) {
        return '<tr><td>' + esc(a.papel === 'CONTRATADA' ? 'Contratada: ' : 'Contratante: ') + esc(a.nome) + '</td><td>' + badge(a.situacao === 'ASSINADO' ? 'Assinado' : 'Pendente', a.situacao === 'ASSINADO' ? 'green' : 'orange') + '</td><td>' + fmtData(a.assinado_em) + '</td><td>' + (a.situacao === 'ASSINADO' ? '<a target="_blank" rel="noopener" href="' + eu(S.id, '/contratos/assinaturas/' + a.id + '/arquivo') + '">' + esc(a.nome_arquivo || 'arquivo') + '</a> <span class="prj-hash">' + esc(String(a.hash_sha256 || '').substr(0, 12)) + '…</span>' : '—') + '</td><td class="tz-ib">' + (a.situacao !== 'ASSINADO' && pode ? btn('data-ass="' + a.id + ':' + c.id + '"', 'Registrar assinatura', 'primary sm') : '') + '</td></tr>';
    }
    $(document).on('click', '[data-ass]', function () {
        var p = String($(this).data('ass')).split(':'), aid = p[0], cid = Number(p[1]); $('.tz-modal-bg').last().remove();
        formModal('Registrar assinatura', [{n: 'assinado_em', l: 'Data da assinatura', c: 'mid', t: 'date'}, {n: 'arquivo', l: 'Documento assinado (PDF, JPG ou PNG, até 20 MB)', c: 'full', t: 'file'}], {assinado_em: hojeIso()}, function (x, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Selecione o arquivo.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); fd.append('assinado_em', x.assinado_em); return req('POST', eu(S.id, '/contratos/assinaturas/' + aid), null, fd);
        }, {sm: true, ok: 'Registrar', depois: function () { return carregar(S.id).then(function () { S.tab = 'contratos'; render(); abrirContrato(cid); }); }, aviso: 'O arquivo recebe SHA-256 e a assinatura não poderá ser substituída.'});
    });
    $(document).on('click', '[data-adac]', function () {
        var p = String($(this).data('adac')).split(':'), acao = p[0], aid = Number(p[1]), cid = $.grep(S.d.contratos, function (c) { return $.grep(c.aditivos, function (a) { return a.id == aid; }).length; })[0].id, url = eu(S.id, '/aditivos/' + aid + '/acao');
        var go = function (extra) { return req('POST', url, $.extend({acao: acao}, extra)).then(function (r) { ok(r.message); return ctrRecarrega(cid); }, function (xhr) { erro(xhr); }); };
        if (acao === 'enviar_aprovacao' || acao === 'gerar_termo') go();
        else if (acao === 'aplicar') confirmar('Aplicar aditivo', 'O valor, o cronograma e o prazo do contrato serão alterados conforme o termo assinado. Não se repete.', 'Aplicar').then(function (r) { if (r) go(); });
        else pedirTexto(acao === 'aprovar' ? 'Aprovar aditivo' : (acao === 'reprovar' ? 'Recusar aditivo' : 'Cancelar aditivo'), acao === 'cancelar' ? 'Motivo' : 'Parecer', 10).then(function (j) { if (j) go(acao === 'cancelar' ? {motivo: j} : {parecer: j}); });
    });
    function formAditivo(c) {
        var its = $.map(c.itens, function (i) { return {id: i.id, nome: i.descricao + ' (' + brl(i.valor_total) + ')'}; });
        formModal('Novo aditivo — ' + c.numero, [{n: 'tipo', l: 'Tipo', c: 'half', t: 'select', o: tiposO(C.tiposAditivo), vazio: false}, {n: 'contrato_item_id', l: 'Item que recebe o acréscimo/redução', c: 'full', t: 'select', o: its}, {n: 'delta_valor', l: 'Valor (+ acréscimo, − redução) R$', c: 'mid', t: 'money'}, {n: 'vencimento_parcela', l: 'Vencimento da parcela do acréscimo', c: 'mid', t: 'date'}, {n: 'novo_prazo_fim', l: 'Novo prazo final (se prazo)', c: 'mid', t: 'date'}, {n: 'motivo', l: 'Motivo do aditivo', c: 'full', t: 'textarea', rows: 2}], {tipo: 'VALOR'}, function (x) { return req('POST', eu(S.id, '/contratos/' + c.id + '/aditivos'), x); }, {sm: true, ok: 'Criar', depois: function () { return carregar(S.id).then(function () { S.tab = 'contratos'; render(); abrirContrato(c.id); }); }, aviso: 'Acréscimo vira parcela nova; redução tira das parcelas finais. O aditivo passa por alçada, gera termo imutável e só vale depois de assinado.'});
    }

    /* ------------------------------------------------------------------ ETAPA 5: financeiro dos contratos */
    var COR_PAR = {PREVISTA: '', LIBERADA: 'orange', PAGA: 'green'};
    var SIT_PAR = {PREVISTA: 'Prevista', LIBERADA: 'Liberada (a pagar)', PAGA: 'Paga'};
    function mesLongo(m) { var p = String(m || '').split('-'); return p.length === 2 ? p[1] + '/' + p[0] : '—'; }
    function tFinanceiro() {
        var d = S.d, f = d.financeiro || {contratos: [], fluxo_mensal: [], totais: {}, pedidos: []}, t = f.totais;
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(5,1fr);margin-bottom:12px"><div><span>Contratado (ativos)</span><b>' + brl(t.contratado) + '</b></div><div><span>Liberado para pagamento</span><b>' + brl(t.liberado) + '</b></div><div><span>A pagar (líquido)</span><b style="color:' + (t.a_pagar > 0 ? '#c0392b' : 'inherit') + '">' + brl(t.a_pagar) + '</b></div><div><span>Pago</span><b>' + brl(t.pago) + '</b></div><div><span>Retenção retida</span><b>' + brl(t.retido) + '</b></div></div>';
        h += sec('Contratos no financeiro', can('sincronizar_financeiro') ? btn('id="supSincFin"', 'Sincronizar pagamentos do financeiro', 'primary sm', 'fa-sync') : '') + '<div class="tz-sub" style="margin-bottom:6px">A parcela só vira título a pagar quando é liberada (condição cumprida registrada, por alçada). O título já sai líquido da retenção.</div>' + tabela(['Contrato', 'Fornecedor', 'Valor', 'Liberado', 'A pagar', 'Pago', 'Previsto', 'Retenção (saldo)', ''], $.map(f.contratos, function (c) {
            return '<tr><td><b>' + esc(c.numero) + '</b><div class="tz-sub">' + esc(C.situacoesContrato[c.situacao]) + '</div></td><td>' + esc(c.fornecedor) + '</td><td class="tz-nw">' + brl(c.valor) + '</td><td class="tz-nw">' + brl(c.liberado) + '</td><td class="tz-nw">' + brl(c.a_pagar) + '</td><td class="tz-nw">' + brl(c.pago) + '</td><td class="tz-nw">' + brl(c.previsto) + '</td><td class="tz-nw">' + brl(c.retencao.saldo) + '</td><td class="tz-ib">' + btn('data-fin="' + c.id + '"', 'Abrir') + '</td></tr>';
        }), 'Nenhum contrato ativo ou encerrado.');
        h += sec('Fluxo de pagamentos por mês (vencimento)', '') + tabela(['Mês', 'Previsto (a liberar)', 'A pagar (liberado)', 'Pago'], $.map(f.fluxo_mensal, function (m) { return '<tr><td>' + mesLongo(m.mes) + '</td><td class="tz-nw">' + brl(m.previsto) + '</td><td class="tz-nw">' + brl(m.a_pagar) + '</td><td class="tz-nw">' + brl(m.pago) + '</td></tr>'; }), 'Sem parcelas.');
        h += sec('Pedidos emitidos: recebimento e notas no financeiro (leitura)', '') + tabela(['Pedido', 'Fornecedor', 'Total', 'Recebido', 'Notas', 'Títulos (valor)', 'Pago'], $.map(f.pedidos, function (p) { return '<tr><td><b>' + esc(p.numero) + '</b><div class="tz-sub">compras: ' + esc(p.nr_pedido || '') + '</div></td><td>' + esc(p.fornecedor) + '</td><td class="tz-nw">' + brl(p.total) + '</td><td class="tz-nw">' + brl(p.recebido) + '</td><td>' + p.notas + '</td><td class="tz-nw">' + p.titulos + ' (' + brl(p.titulos_valor) + ')</td><td class="tz-nw">' + brl(p.pago) + '</td></tr>'; }), 'Nenhum pedido emitido.');
        return h;
    }
    $(document).on('click', '#supSincFin', function () {
        confirmar('Sincronizar pagamentos', 'Traz para as parcelas os pagamentos já feitos no financeiro (somente leitura do financeiro; idempotente).', 'Sincronizar').then(function (r) { if (r) agir(req('POST', eu(S.id, '/financeiro/sincronizar'))); });
    });
    $(document).on('click', '[data-fin]', function () { abrirFinanceiro(Number($(this).data('fin'))); });
    function finRecarrega(cid) { $('.tz-modal-bg').last().remove(); return carregar(S.id).then(function () { S.tab = 'financeiro'; render(); abrirFinanceiro(cid); }); }
    function abrirFinanceiro(cid) {
        var c = $.grep(S.d.financeiro.contratos, function (x) { return x.id == cid; })[0]; if (!c) return; var r = c.retencao, pr = function (a) { return P(a); };
        var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Contrato</span><b>' + brl(c.valor) + '</b></div><div><span>Retenção retida</span><b>' + brl(r.retido) + '</b></div><div><span>Retenção liberada</span><b>' + brl(r.liberado) + '</b></div><div><span>Saldo retido</span><b>' + brl(r.saldo) + '</b></div></div>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Parcelas</h3>' + tabela(['#', 'Descrição / condição', 'Valor', 'Retenção', 'Líquido', 'Vencimento', 'Situação', 'Título', ''], $.map(c.parcelas, function (p) {
                return '<tr><td>' + p.ordem + '</td><td>' + esc(p.descricao) + (p.aditivo_id ? ' ' + badge('aditivo', 'blue') : '') + '<div class="tz-sub">' + esc(p.condicao || '') + '</div>' + (p.condicao_cumprida ? '<div class="tz-sub"><b>Cumprida:</b> ' + esc(p.condicao_cumprida) + ' (' + esc(p.liberada_por || '') + ')</div>' : '') + '</td><td class="tz-nw">' + brl(p.valor) + '</td><td class="tz-nw">' + (p.situacao === 'PREVISTA' ? '—' : brl(p.retencao_valor)) + '</td><td class="tz-nw">' + (p.valor_liquido !== null ? brl(p.valor_liquido) : '—') + '</td><td>' + fmtData(p.vencimento) + '</td><td>' + badge(SIT_PAR[p.situacao], COR_PAR[p.situacao]) + (p.pago_em ? '<div class="tz-sub">' + fmtData(p.pago_em) + ' · ' + brl(p.valor_pago) + '</div>' : '') + '</td><td>' + (p.fluxo_n ? '#' + p.fluxo_n : '—') + '</td><td class="tz-ib">' + (p.situacao === 'PREVISTA' && pr('liberar_pagamento') && c.situacao === 'ATIVO' ? btn('data-finlib="' + c.id + ':' + p.ordem + '"', 'Liberar pagamento', 'primary sm') : '') + '</td></tr>';
            }), '');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}];
        if (pr('liberar_retencao') && r.saldo > 0) bt.push({t: 'Liberar retenção', cls: 'primary', fn: function (m) { m.close(); formLiberarRetencao(c); }});
        modal('Financeiro — ' + c.numero, corpo, {botoes: bt});
    }
    $(document).on('click', '[data-finlib]', function () {
        var p = String($(this).data('finlib')).split(':'), cid = Number(p[0]), ordem = Number(p[1]), c = $.grep(S.d.financeiro.contratos, function (x) { return x.id == cid; })[0], par = $.grep(c.parcelas, function (x) { return x.ordem == ordem; })[0];
        $('.tz-modal-bg').last().remove();
        formModal('Liberar pagamento — parcela ' + ordem, [{n: 'condicao_cumprida', l: 'Condição cumprida que libera o pagamento', c: 'full', t: 'textarea', rows: 2}, {n: 'vencimento', l: 'Vencimento do título', c: 'mid', t: 'date'}], {vencimento: String(par.vencimento || '').slice(0, 10)}, function (x) { return req('POST', eu(S.id, '/contratos/' + cid + '/parcelas/' + ordem + '/liberar'), x); }, {sm: true, ok: 'Liberar e lançar', depois: function () { return carregar(S.id).then(function () { S.tab = 'financeiro'; render(); abrirFinanceiro(cid); }); }, aviso: 'Lança no financeiro um título a pagar de ' + brl(par.valor) + ' menos a retenção contratual de ' + dec(sel1(S.d.contratos, cid).retencao_pct, 2) + '%. Exige alçada de pagamento; quem preparou o contrato não libera. Não se repete.'});
    });
    function formLiberarRetencao(c) {
        formModal('Liberar retenção — ' + c.numero, [{n: 'valor', l: 'Valor (saldo ' + brl(c.retencao.saldo) + ')', c: 'mid', t: 'money'}, {n: 'vencimento', l: 'Vencimento do título', c: 'mid', t: 'date'}, {n: 'motivo', l: 'Condição da liberação (ex.: termo de recebimento definitivo)', c: 'full', t: 'textarea', rows: 2}], {valor: c.retencao.saldo}, function (x) { return req('POST', eu(S.id, '/contratos/' + c.id + '/retencao'), x); }, {sm: true, ok: 'Liberar e lançar', depois: function () { return carregar(S.id).then(function () { S.tab = 'financeiro'; render(); abrirFinanceiro(c.id); }); }, aviso: 'Só com o contrato encerrado ou com todas as parcelas já liberadas. Gera um título a pagar no financeiro e exige alçada de liberação de retenção.'});
    }

    /* ------------------------------------------------------------------ ETAPA 6: fornecedores (qualificacao, certidoes, avaliacao, bloqueio) */
    // Fornecedor irregular: quem tem permissao pode seguir com a mesma chamada informando a justificativa da excecao.
    var _reqBase = req, _erroBase = erro;
    req = function (metodo, endereco, dados, fd) { if (metodo !== 'GET' && !fd) { S.ult = {m: metodo, u: endereco, d: dados || {}}; } return _reqBase.apply(this, arguments); };
    function ehIrregular(xhr) { var e = xhr && xhr.responseJSON && xhr.responseJSON.erros; return !!(e && e.length && String(e[0]).indexOf('Fornecedor irregular') === 0); }
    erro = function (xhr) {
        if (ehIrregular(xhr) && P('excecao_fornecedor') && S.ult) {
            var ult = S.ult, pend = xhr.responseJSON.erros.slice(1, -1).join(' | ');
            pedirTexto(xhr.responseJSON.erros[0].replace(/:$/, ''), 'Justificativa da exceção. Pendências: ' + pend, 10).then(function (j) {
                if (!j) return;
                _reqBase(ult.m, ult.u, $.extend({}, ult.d, {justificativa_irregular: j})).then(function (r) { ok(r && r.message); if (S.id) carregar(S.id); }, _erroBase);
            });
            return;
        }
        return _erroBase(xhr);
    };

    var COR_FRN = {EM_ANALISE: 'orange', QUALIFICADO: 'green', REPROVADO: 'red', BLOQUEADO: 'red'};
    var COR_DOC = {VIGENTE: 'green', A_VENCER: 'orange', VENCIDO: 'red', SUBSTITUIDO: ''};
    var SIT_DOC = {VIGENTE: 'Vigente', A_VENCER: 'A vencer', VENCIDO: 'Vencido', SUBSTITUIDO: 'Substituído'};
    function tFornecedores() {
        var d = S.d, lista = d.fornecedores_qualif || [], ed = can('qualificar_fornecedor');
        var q = function (s) { return $.grep(lista, function (x) { return x.situacao === s; }).length; };
        var h = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr);margin-bottom:12px"><div><span>Qualificados</span><b>' + q('QUALIFICADO') + '</b></div><div><span>Em análise</span><b>' + q('EM_ANALISE') + '</b></div><div><span>Bloqueados / reprovados</span><b>' + (q('BLOQUEADO') + q('REPROVADO')) + '</b></div><div><span>Irregulares (não operam)</span><b style="color:' + (d.kpis.fornecedores_irregulares ? '#c0392b' : 'inherit') + '">' + (d.kpis.fornecedores_irregulares || 0) + '</b></div></div>';
        return h + sec('Fornecedores qualificados', ed ? btn('id="supNovoForn"', 'Qualificar fornecedor', 'primary sm', 'fa-user-check') : '') + '<div class="tz-sub" style="margin-bottom:6px">Irregular = bloqueado, reprovado, com certidão obrigatória vencida/ausente ou com a qualificação vencida. Irregular não entra em cotação, pedido, contrato nem recebe liberação de pagamento, salvo exceção justificada por quem tem permissão.</div>' + tabela(['Fornecedor', 'Situação', 'Categorias', 'Qualificação até', 'Nota', 'Pendências', ''], $.map(lista, function (f) {
            return '<tr><td><b>' + esc(f.nome) + '</b><div class="tz-sub">cód. ' + f.fornecedor_cli + '</div></td><td>' + badge(C.situacoesFornecedor[f.situacao], COR_FRN[f.situacao]) + ' ' + (f.regular ? badge('regular', 'green') : badge('irregular', 'red')) + '</td><td>' + esc(f.categorias || '—') + '</td><td>' + fmtData(f.validade_qualificacao) + '</td><td>' + (f.nota_media !== null ? dec(f.nota_media, 2) + ' <span class="tz-sub">(' + f.avaliacoes_qtd + ')</span>' + (f.atencao ? ' ' + badge('atenção', 'orange') : '') : '—') + '</td><td>' + (f.pendencias.length ? '<span class="tz-sub">' + esc(f.pendencias.join(' · ')) + '</span>' : '—') + '</td><td class="tz-ib">' + btn('data-frn="' + f.fornecedor_cli + '"', 'Abrir') + '</td></tr>';
        }), 'Nenhum fornecedor com qualificação cadastrada.');
    }
    $(document).on('click', '[data-frn]', function () { abrirFornecedor(Number($(this).data('frn'))); });
    function frnRecarrega(cli) { $('.tz-modal-bg').last().remove(); return carregar(S.id).then(function () { S.tab = 'fornecedores'; render(); abrirFornecedor(cli); }); }
    $(document).on('click', '#supNovoForn', function () {
        var corpo = '<div class="tz-fg"><div class="tz-f full"><label>Fornecedor (nome, CNPJ ou código)</label><input class="tz-in" id="supFqQ" placeholder="Digite ao menos 2 letras"></div></div><div id="supFqRes" class="tz-list" style="margin-top:6px"></div>';
        var m = modal('Qualificar fornecedor', corpo, {sm: true, botoes: [{t: 'Fechar', fn: function (mm) { mm.close(); }}]}), t;
        m.$el.on('input', '#supFqQ', function () { var v = this.value; clearTimeout(t); if (v.length < 2) { $('#supFqRes').html(''); return; } t = setTimeout(function () { req('GET', eu(S.id, '/fornecedores'), {q: v}).then(function (r) { $('#supFqRes').html(r.itens.length ? $.map(r.itens, function (x) { return '<div class="tz-item" style="cursor:pointer" data-fq="' + x.Cod + '"><div><b>' + esc(x.Razao) + '</b><div class="tz-sub">cód. ' + x.Cod + (x.Cnpj ? ' · ' + esc(x.Cnpj) : '') + '</div></div></div>'; }).join('') : '<div class="tz-sub">Nenhum fornecedor encontrado.</div>'); }, function (xhr) { erro(xhr); }); }, 300); });
        m.$el.on('click', '[data-fq]', function () { var cod = Number($(this).data('fq')); m.close(); formFornecedor({fornecedor_cli: cod, categorias: '', observacoes: ''}, true); });
    });
    function formFornecedor(f, novo) {
        formModal(novo ? 'Iniciar qualificação' : 'Editar cadastro de ' + f.nome, [{n: 'categorias', l: 'Categorias de fornecimento', c: 'full', t: 'text', max: 255}, {n: 'observacoes', l: 'Observações', c: 'full', t: 'textarea', rows: 2}], f, function (x) { x.fornecedor_cli = f.fornecedor_cli; if (!novo) x.versao = f.versao; return req('POST', eu(S.id, '/forn'), x); }, {sm: true, ok: 'Salvar', depois: function (r) { return carregar(S.id).then(function () { S.tab = 'fornecedores'; render(); abrirFornecedor(f.fornecedor_cli); }); }, aviso: novo ? 'Cria a ficha em análise. Depois anexe as certidões obrigatórias e qualifique.' : ''});
    }
    function abrirFornecedor(cli) {
        var f = $.grep(S.d.fornecedores_qualif, function (x) { return x.fornecedor_cli == cli; })[0]; if (!f) return; var pr = function (a) { return P(a); };
        var corpo = '<div class="tz-mini" style="grid-template-columns:repeat(4,1fr)"><div><span>Situação</span><b style="font-size:13px">' + badge(C.situacoesFornecedor[f.situacao], COR_FRN[f.situacao]) + ' ' + (f.regular ? badge('regular', 'green') : badge('irregular', 'red')) + '</b></div><div><span>Qualificação até</span><b>' + fmtData(f.validade_qualificacao) + '</b></div><div><span>Nota média</span><b>' + (f.nota_media !== null ? dec(f.nota_media, 2) : '—') + '</b></div><div><span>Avaliações</span><b>' + f.avaliacoes_qtd + '</b></div></div>' +
            (f.pendencias.length ? '<div class="tz-alert" style="margin-top:8px"><b>Pendências que impedem de operar:</b><br>' + $.map(f.pendencias, esc).join('<br>') + '</div>' : '') + (f.atencao ? '<div class="tz-alert" style="margin-top:8px"><b>Atenção:</b> média abaixo de 6 com 3 ou mais avaliações. Considere bloquear ou requalificar.</div>' : '') + (f.motivo ? '<div class="tz-sub" style="margin-top:6px"><b>Último motivo:</b> ' + esc(f.motivo) + '</div>' : '') +
            '<table class="tz-tbl" style="margin-top:10px"><tbody><tr><td>Categorias</td><td>' + esc(f.categorias || '—') + '</td><td>Qualificado por</td><td>' + esc(f.qualificado_por || '—') + ' ' + fmtData(f.qualificado_em) + '</td></tr><tr><td>Observações</td><td colspan="3">' + esc(f.observacoes || '—') + '</td></tr></tbody></table>' +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Certidões e documentos</h3>' + tabela(['Documento', 'Número', 'Emissão', 'Validade', 'Situação', 'Arquivo', 'SHA-256'], $.map(f.documentos, function (x) { return '<tr' + (x.substituido ? ' style="opacity:.55"' : '') + '><td>' + esc(x.nome) + (S.d.doc_tipos[x.tipo] && S.d.doc_tipos[x.tipo].obrigatorio ? ' <span class="tz-sub">(obrigatória)</span>' : '') + '</td><td>' + esc(x.numero || '—') + '</td><td>' + fmtData(x.emissao) + '</td><td>' + fmtData(x.validade) + '</td><td>' + badge(SIT_DOC[x.situacao], COR_DOC[x.situacao]) + '</td><td><a target="_blank" rel="noopener" href="' + eu(S.id, '/forn/documentos/' + x.id) + '">' + esc(x.nome_arquivo) + '</a></td><td><span class="prj-hash">' + esc(String(x.hash_sha256).substr(0, 12)) + '…</span></td></tr>'; }), 'Nenhum documento anexado.') +
            '<h3 style="font-size:13px;font-weight:800;margin:12px 0 6px">Avaliações de desempenho (imutáveis)</h3>' + tabela(['Referência', 'Prazo', 'Qualidade', 'Preço', 'Atendimento', 'Nota', 'Quem', 'Comentário'], $.map(f.avaliacoes, function (a) { return '<tr><td>' + esc(a.ref_tipo) + ' #' + a.ref_id + '</td><td>' + dec(a.nota_prazo, 1) + '</td><td>' + dec(a.nota_qualidade, 1) + '</td><td>' + dec(a.nota_preco, 1) + '</td><td>' + dec(a.nota_atendimento, 1) + '</td><td><b>' + dec(a.nota, 2) + '</b></td><td>' + esc(a.usuario || '') + '<div class="tz-sub">' + fmtDH(a.created_at) + '</div></td><td>' + esc(a.comentario || '') + '</td></tr>'; }), 'Nenhuma avaliação.');
        var bt = [{t: 'Fechar', fn: function (m) { m.close(); }}], url = eu(S.id, '/forn/' + cli + '/acao'), ac = function (a, extra) { return req('POST', url, $.extend({acao: a}, extra)).then(function (r) { ok(r.message); return frnRecarrega(cli); }, function (xhr) { erro(xhr); }); };
        if (pr('qualificar_fornecedor')) bt.push({t: 'Editar cadastro', fn: function (m) { m.close(); formFornecedor(f, false); }}, {t: 'Anexar certidão', fn: function (m) { m.close(); formDocFornecedor(f); }});
        if (pr('qualificar_fornecedor') && ['EM_ANALISE', 'QUALIFICADO', 'REPROVADO'].indexOf(f.situacao) >= 0) bt.push({t: f.situacao === 'QUALIFICADO' ? 'Requalificar' : 'Qualificar', cls: 'primary', fn: function (m) { m.close(); confirmar('Qualificar fornecedor', 'Exige as certidões obrigatórias vigentes. A qualificação vale por ' + (S.d.doc_tipos ? '12 meses' : '') + '.', 'Qualificar').then(function (r) { if (r) ac('qualificar'); else abrirFornecedor(cli); }); }});
        if (pr('qualificar_fornecedor') && ['EM_ANALISE', 'QUALIFICADO'].indexOf(f.situacao) >= 0) bt.push({t: 'Reprovar', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Reprovar fornecedor', 'Motivo da reprovação', 10).then(function (j) { if (j) ac('reprovar', {motivo: j}); else abrirFornecedor(cli); }); }});
        if (pr('bloquear_fornecedor') && f.situacao !== 'BLOQUEADO') bt.push({t: 'Bloquear', cls: 'danger', fn: function (m) { m.close(); pedirTexto('Bloquear fornecedor', 'Motivo do bloqueio', 10).then(function (j) { if (j) ac('bloquear', {motivo: j}); else abrirFornecedor(cli); }); }});
        if (pr('bloquear_fornecedor') && f.situacao === 'BLOQUEADO') bt.push({t: 'Desbloquear', cls: 'primary', fn: function (m) { m.close(); pedirTexto('Desbloquear fornecedor', 'Motivo (volta à análise; requalifique para operar)', 10).then(function (j) { if (j) ac('desbloquear', {motivo: j}); else abrirFornecedor(cli); }); }});
        if (pr('avaliar_fornecedor') && f.avaliaveis.length) bt.push({t: 'Avaliar desempenho', cls: 'primary', fn: function (m) { m.close(); formAvaliar(f); }});
        modal('Fornecedor — ' + f.nome, corpo, {botoes: bt});
    }
    function formDocFornecedor(f) {
        var tipos = $.map(S.d.doc_tipos, function (v, k) { return {id: k, nome: v.nome + (v.obrigatorio ? ' (obrigatória)' : '')}; });
        formModal('Anexar certidão/documento — ' + f.nome, [{n: 'tipo', l: 'Tipo', c: 'full', t: 'select', o: tipos, vazio: false}, {n: 'numero', l: 'Número', c: 'mid', t: 'text', max: 60}, {n: 'emissao', l: 'Emissão', c: 'mid', t: 'date'}, {n: 'validade', l: 'Validade', c: 'mid', t: 'date'}, {n: 'arquivo', l: 'Arquivo (PDF, JPG ou PNG, até 20 MB)', c: 'full', t: 'file'}], {tipo: 'CND_FEDERAL'}, function (x, m) {
            var a = m.$el.find('[name=arquivo]')[0].files[0]; if (!a) { erro(['Selecione o arquivo.']); return null; }
            var fd = new FormData(); fd.append('arquivo', a); $.each(['tipo', 'numero', 'emissao', 'validade'], function (i, k) { fd.append(k, x[k] || ''); }); return req('POST', eu(S.id, '/forn/' + f.fornecedor_cli + '/documentos'), null, fd);
        }, {sm: true, ok: 'Anexar', depois: function () { return carregar(S.id).then(function () { S.tab = 'fornecedores'; render(); abrirFornecedor(f.fornecedor_cli); }); }, aviso: 'Cada arquivo recebe SHA-256. A versão nova do mesmo tipo substitui a anterior sem apagá-la.'});
    }
    function formAvaliar(f) {
        var refs = $.map(f.avaliaveis, function (a) { return {id: a.tipo + ':' + a.id, nome: (a.tipo === 'CONTRATO' ? 'Contrato ' : 'Pedido ') + a.numero}; }), pes = S.d.criterios_avaliacao || C.criteriosAvaliacao || {};
        formModal('Avaliar desempenho — ' + f.nome, [{n: 'ref', l: 'Contrato ou pedido avaliado', c: 'full', t: 'select', o: refs, vazio: false}, {n: 'nota_prazo', l: 'Prazo (0 a 10)', c: 'code', t: 'money'}, {n: 'nota_qualidade', l: 'Qualidade (0 a 10)', c: 'code', t: 'money'}, {n: 'nota_preco', l: 'Preço (0 a 10)', c: 'code', t: 'money'}, {n: 'nota_atendimento', l: 'Atendimento (0 a 10)', c: 'code', t: 'money'}, {n: 'comentario', l: 'Comentário (obrigatório se alguma nota for 3 ou menos)', c: 'full', t: 'textarea', rows: 2}], {}, function (x) { var p = String(x.ref).split(':'); x.ref_tipo = p[0]; x.ref_id = p[1]; return req('POST', eu(S.id, '/forn/' + f.fornecedor_cli + '/avaliacoes'), x); }, {sm: true, ok: 'Registrar', depois: function () { return carregar(S.id).then(function () { S.tab = 'fornecedores'; render(); abrirFornecedor(f.fornecedor_cli); }); }, aviso: 'Pesos: prazo ' + (C.criteriosAvaliacao ? C.criteriosAvaliacao.prazo : 30) + ', qualidade ' + (C.criteriosAvaliacao ? C.criteriosAvaliacao.qualidade : 40) + ', preço ' + (C.criteriosAvaliacao ? C.criteriosAvaliacao.preco : 15) + ', atendimento ' + (C.criteriosAvaliacao ? C.criteriosAvaliacao.atendimento : 15) + '. A avaliação é imutável e uma por contrato/pedido.'});
    }

    /* ---------------- relatorios */
    function tRelatorios() {
        var f = S.relF = S.relF || {tipo: 'PLANO', de: '', ate: ''}, r = S.rel;
        var h = sec('Relatórios gerenciais', '') + '<div class="tz-fg" id="supRelF">' + campo({n: 'tipo', l: 'Relatório', c: 'half', t: 'select', o: tiposO(C.relatorios), vazio: false}, f) + campo({n: 'de', l: 'De', c: 'mid', t: 'date'}, f) + campo({n: 'ate', l: 'Até', c: 'mid', t: 'date'}, f) + '</div><div class="tz-ib" style="margin:8px 0">' + btn('id="supRelGerar"', 'Gerar', 'primary sm', 'fa-chart-bar') + (can('relatorios') ? ' ' + btn('id="supRelCsv"', 'Exportar CSV', 'sm', 'fa-file-csv') : '') + '</div>';
        if (!r) return h + '<div class="tz-sub">Escolha o relatório e o período. Cada geração e exportação fica registrada (quem, quando, filtros e hash).</div>';
        var fmt = function (v, t) { if (v === null || v === undefined) return '—'; if (t === 'moeda') return brl(v); if (t === 'pct') return pct2(v); if (t === 'data') return fmtData(v); return esc(v); };
        var cab = $.map(r.colunas, function (c) { return c[1]; });
        var linhas = $.map(r.linhas.slice(0, 500), function (l) { return '<tr>' + $.map(r.colunas, function (c) { return '<td' + (c[2] === 'moeda' ? ' class="tz-nw"' : '') + '>' + fmt(l[c[0]], c[2]) + '</td>'; }).join('') + '</tr>'; });
        if (r.totais && r.linhas.length) linhas.push('<tr style="font-weight:800;background:#f4f7fb">' + $.map(r.colunas, function (c, i) { return '<td class="tz-nw">' + (i === 0 ? 'TOTAL' : (r.totais[c[0]] !== undefined ? fmt(r.totais[c[0]], c[2]) : '')) + '</td>'; }).join('') + '</tr>');
        return h + '<div class="tz-sub" style="margin-bottom:6px"><b>' + esc(r.titulo) + '</b> · ' + r.linhas.length + ' linha(s)' + (r.linhas.length > 500 ? ' (tela limitada a 500; o CSV traz todas)' : '') + ' · gerado em ' + fmtDH(r.gerado_em) + ' · hash <span class="prj-hash">' + esc(String(r.hash).substr(0, 16)) + '…</span></div>' + tabela(cab, linhas, 'Nenhum dado para os filtros informados.');
    }
    function lerRelF() { var $f = $('#supRelF'); S.relF = {tipo: $f.find('[name=tipo]').val(), de: $f.find('[name=de]').val(), ate: $f.find('[name=ate]').val()}; return S.relF; }
    $(document).on('click', '#supRelGerar', function () {
        var f = lerRelF(); req('GET', eu(S.id, '/relatorios/' + f.tipo), {de: f.de, ate: f.ate}).then(function (r) { S.rel = r.relatorio; render(); }, function (xhr) { erro(xhr); });
    });
    $(document).on('click', '#supRelCsv', function () { var f = lerRelF(); window.location.href = eu(S.id, '/relatorios/' + f.tipo + '/csv') + '?' + $.param({de: f.de, ate: f.ate}); });

    /* ---------------- auditoria */
    function tAuditoria() {
        var f = S.audF = S.audF || {entidade: '', usuario: '', acao: '', de: '', ate: ''}, a = S.aud;
        var h = sec('Trilha de auditoria e integridade', (P('auditar') ? btn('id="supAudConf"', 'Conferir integridade', 'primary sm', 'fa-shield-alt') + ' ' + (can('relatorios') ? btn('id="supAudCsv"', 'Exportar CSV', 'sm', 'fa-file-csv') : '') : '')) + '<div class="tz-fg" id="supAudF">' + campo({n: 'entidade', l: 'Entidade', c: 'mid', t: 'select', o: (a && a.entidades) || [], vazio: true}, f) + campo({n: 'usuario', l: 'Usuário', c: 'mid', t: 'text'}, f) + campo({n: 'acao', l: 'Ação contém', c: 'mid', t: 'text'}, f) + campo({n: 'de', l: 'De', c: 'mid', t: 'date'}, f) + campo({n: 'ate', l: 'Até', c: 'mid', t: 'date'}, f) + '</div><div class="tz-ib" style="margin:8px 0">' + (P('auditar') ? btn('id="supAudBuscar"', 'Consultar', 'sm', 'fa-search') : '') + '</div>';
        if (!P('auditar')) return h + '<div class="tz-sub">Sem permissão de auditoria.</div>';
        if (!a) return h + '<div class="tz-sub">Use Consultar para listar a trilha (últimos 300 registros) ou Conferir integridade para cruzar hashes, arquivos, pedidos, contratos, financeiro e retenção.</div>';
        return h + tabela(['Quando', 'Entidade', 'Ação', 'Usuário', 'Origem', 'Justificativa'], $.map(a.itens, function (x) { return '<tr><td class="tz-nw">' + fmtDH(x.created_at) + '</td><td>' + esc(x.entidade || '—') + (x.entidade_id ? ' #' + x.entidade_id : '') + '</td><td>' + esc(x.acao) + '</td><td>' + esc(x.usuario || '—') + '</td><td>' + esc(x.origem || '') + '</td><td>' + esc(x.justificativa || '') + '</td></tr>'; }), 'Sem registros para os filtros.');
    }
    function lerAudF() { var $f = $('#supAudF'); S.audF = {entidade: $f.find('[name=entidade]').val(), usuario: $f.find('[name=usuario]').val(), acao: $f.find('[name=acao]').val(), de: $f.find('[name=de]').val(), ate: $f.find('[name=ate]').val()}; return S.audF; }
    $(document).on('click', '#supAudBuscar', function () { req('GET', eu(S.id, '/auditoria'), lerAudF()).then(function (r) { S.aud = {itens: r.itens, entidades: r.entidades}; render(); }, function (xhr) { erro(xhr); }); });
    $(document).on('click', '#supAudCsv', function () { var f = lerAudF(); window.location.href = eu(S.id, '/relatorios/AUDITORIA/csv') + '?' + $.param(f); });
    $(document).on('click', '#supAudConf', function () {
        confirmar('Conferir integridade', 'Cruza plano, adjudicações, minutas e aditivos, arquivos anexados (SHA-256), pedidos x cadastro de compras, contratos, títulos no financeiro, retenção, estouros e segregação de funções. Somente leitura; a execução fica na trilha.', 'Conferir').then(function (ok1) {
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
        {t: 'Plano de compras', i: 'fa-clipboard-list', a: ['planejar_compras']},
        {t: 'Solicitações', i: 'fa-shopping-cart', a: ['solicitar', 'autorizar_excedente']},
        {t: 'Cotação e adjudicação', i: 'fa-balance-scale', a: ['cotar', 'adjudicar', 'aprovar_cotacao', 'excecao_cotacao', 'alcadas']},
        {t: 'Pedidos e orçamento', i: 'fa-file-invoice', a: ['pedir', 'emitir_pedido', 'aprovar_estouro']},
        {t: 'Recebimento e notas', i: 'fa-truck-loading', a: ['receber', 'lancar_nota', 'lancar_item_fora_pedido', 'cancelar_nota', 'solicitar_autorizacao', 'autorizar_pagamento', 'configurar_autorizacao', 'autorizar_excesso_recebimento']},
        {t: 'Contratos', i: 'fa-file-signature', a: ['contratar', 'aprovar_contrato', 'ativar_contrato']},
        {t: 'Financeiro', i: 'fa-money-check-alt', a: ['liberar_pagamento', 'liberar_retencao', 'sincronizar_financeiro']},
        {t: 'Fornecedores', i: 'fa-user-check', a: ['qualificar_fornecedor', 'bloquear_fornecedor', 'avaliar_fornecedor', 'excecao_fornecedor']},
        {t: 'Relatórios e auditoria', i: 'fa-chart-bar', a: ['relatorios']}
    ];
    var PERM_PERFIS = {
        'Consulta': ['visualizar'], 'Compras': ['visualizar', 'planejar_compras', 'solicitar', 'cotar', 'adjudicar', 'pedir', 'emitir_pedido', 'contratar'],
        'Gestor': ['visualizar', 'auditar', 'relatorios', 'planejar_compras', 'solicitar', 'autorizar_excedente', 'cotar', 'adjudicar', 'aprovar_cotacao', 'excecao_cotacao', 'alcadas', 'pedir', 'emitir_pedido', 'aprovar_estouro', 'contratar', 'aprovar_contrato', 'ativar_contrato', 'liberar_pagamento', 'liberar_retencao', 'sincronizar_financeiro', 'qualificar_fornecedor', 'bloquear_fornecedor', 'avaliar_fornecedor', 'excecao_fornecedor', 'relatorios']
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
        if (!u) return '<div class="tz-pvazio"><i class="fas fa-user-lock"></i><p>Selecione um usuário ao lado para definir o que ele pode fazer em Suprimentos e Contratos.</p></div>';
        var h = '<div class="tz-phead"><div><h3>' + esc(u.name) + '</h3><span class="tz-sub">Permissões nesta empresa</span></div><span id="tzPermSujo" class="tz-badge orange tz-hide">Alterações não salvas</span></div><div class="tz-pperfis"><span class="tz-sub">Perfis rápidos:</span>' +
            $.map(PERM_PERFIS, function (v, k) { return '<button type="button" class="tz-chip" data-perfil="' + esc(k) + '">' + esc(k) + '</button>'; }).join('') + '<button type="button" class="tz-chip" data-perfil="__todas">Marcar todas</button><button type="button" class="tz-chip" data-perfil="__nenhuma">Limpar</button></div>';
        $.each(PERM_GRUPOS, function (i, g) { h += '<div class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas ' + g.i + '"></i> ' + esc(g.t) + '</span><a href="#" class="tz-pgall">alternar grupo</a></div><div class="tz-perm">' + $.map(g.a, function (k) { return PERM.acoes[k] ? '<label><input type="checkbox" class="tz-pa" value="' + k + '"' + (atual[k] ? ' checked' : '') + '> ' + esc(PERM.acoes[k]) + '</label>' : ''; }).join('') + '</div></div>'; });
        h += '<div id="tzPermAlcada" class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas fa-coins"></i> Limite de excedente</span></div><div class="tz-fg"><div class="tz-f mid"><label>Excesso máximo permitido (% da quantidade)</label><input class="tz-in" id="tzPermLim" value="' + esc(lim) + '" placeholder="Em branco = sem limite" inputmode="decimal"></div></div><div class="tz-sub" style="margin-top:6px">Vale para solicitar acima do saldo orçado e para receber acima do saldo do pedido: passar desse percentual exige outro usuário.</div></div>' +
            '<div class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas fa-building"></i> Empreendimentos que o usuário enxerga</span></div><div class="tz-perm">' + (PERM.emps.length ? $.map(PERM.emps, function (e) { return '<label><input type="checkbox" class="tz-pe" value="' + e.id + '"' + (acessos.indexOf(Number(e.id)) >= 0 ? ' checked' : '') + '> ' + esc(e.codigo + ' — ' + e.nome) + '</label>'; }).join('') : '<span class="tz-sub">Nenhum empreendimento.</span>') + '</div><div class="tz-sub" style="margin-top:6px">Sem nenhum marcado, o usuário enxerga todos.</div></div>' +
            '<div style="margin-top:16px;display:flex;gap:8px;align-items:center"><button type="button" class="tz-btn primary" id="tzPermSalvar"><i class="fas fa-save"></i> Salvar permissões</button><button type="button" class="tz-btn" id="tzPermDesfazer">Descartar alterações</button></div>';
        return h;
    }
    function permAtualizar() { $('#tzPermAlcada').toggleClass('tz-hide', !$('.tz-pa[value="autorizar_excedente"], .tz-pa[value="autorizar_excesso_recebimento"]').is(':checked')); }
    function carregarPermissoes(uid) {
        req('GET', C.base + '/permissoes/dados', {usuario_id: uid || ''}).then(function (r) {
            PERM.usuarios = r.usuarios; PERM.resumo = r.resumo || {}; PERM.acoes = r.acoes; PERM.emps = r.empreendimentos || []; PERM.uid = uid || '';
            var atual = {}, lim = ''; $.each(r.atuais, function (i, a) { atual[a.acao] = true; if ((a.acao === 'autorizar_excedente' || a.acao === 'autorizar_excesso_recebimento') && a.valor_limite !== null) lim = permMoeda(a.valor_limite); });
            $('#supPermCorpo').html('<div class="tz-pm"><div class="tz-pml"><input class="tz-in" id="tzPermBusca" placeholder="Buscar usuário"><div id="tzPermLista"></div></div><div class="tz-pme" id="tzPermEd">' + permEditor(atual, lim, $.map(r.acessos || [], Number)) + '</div></div>');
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
        var uid = PERM.uid, acoes = $('.tz-pa:checked').map(function () { return this.value; }).get(), lim = (acoes.indexOf('autorizar_excedente') >= 0 || acoes.indexOf('autorizar_excesso_recebimento') >= 0) ? $('#tzPermLim').val() : '', emps = $('.tz-pe:checked').map(function () { return this.value; }).get();
        var $b = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');
        req('POST', C.base + '/permissoes', {usuario_id: uid, acoes: acoes, valor_limite: lim, empreendimentos: emps}).then(function (r) { carregarPermissoes(uid); ok((r && r.message) || 'Permissões salvas.'); }, function (xhr) { $b.prop('disabled', false).html('<i class="fas fa-save"></i> Salvar permissões'); erro(xhr); });
    });

    // Tela inicial: filtro de empreendimento + abas na mesma tela; os dados da aba aparecem logo abaixo.
    (function () {
        var l = C.empreendimentos || [], $head = $('#supPainel .tz-head').first();
        if (!$head.length) return;
        if (!l.length) { $head.after('<div class="tz-card" style="margin-top:15px"><div class="tz-sub" style="text-align:center;padding:26px">Nenhum empreendimento disponível para você.</div></div>'); return; }
        S.inline = true;
        var h = '<div class="tz-card tz-nav"><div class="tz-nav-top"><label class="tz-emp-f tz-emp-lista"><span>Empreendimento</span><select id="supEmpFiltro" class="tz-sel sem-chosen">' + (l.length > 1 ? '<option value="">Selecione o empreendimento</option>' : '') + $.map(l, function (x) { return '<option value="' + x.id + '">' + esc(x.codigo + ' • ' + x.nome) + '</option>'; }).join('') + '</select></label></div>' +
            '<div class="tz-tabs">' + $.map(ABAS, function (a) { return '<button type="button" class="tz-tab" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</div></div>';
        $head.after(h);
        var ini = C.abrirId ? String(C.abrirId) : (l.length === 1 ? String(l[0].id) : '');
        if (ini) $('#supEmpFiltro').val(ini);
        selectPesquisavel($('#supEmpFiltro')[0]);
        $(document).on('change', '#supEmpFiltro', function () {
            var id = Number($(this).val());
            if (!id) { S.d = null; S.id = null; $('#supDetalhe').addClass('tz-hide').empty(); return; }
            $('#supDetalhe').removeClass('tz-hide').html('<div class="tz-sub" style="padding:30px">Carregando...</div>');
            var aba = S.tab || 'painel'; S.tab = aba; carregar(id);
        });
        if (ini && !C.abrirPermissoes) { var t0 = (C.abrirAba && $.grep(ABAS, function (a) { return a[0] === C.abrirAba; }).length) ? C.abrirAba : 'painel'; abrir(Number(ini)); S.tab = t0; }
    })();

    if (C.abrirPermissoes) carregarPermissoes('');
    else if (C.abrirId && !S.inline) {
        abrir(C.abrirId);
        if (C.abrirAba && $.grep(ABAS, function (a) { return a[0] === C.abrirAba; }).length) S.tab = C.abrirAba;   // volta direto para a aba de onde saiu
    }
})(jQuery);
