/* Orcamento Executivo: EAP recursiva, modelos de EAP, quantitativos, SINAPI x EAP, matriz EAP x Local e validacoes.
 * Registra as abas em ORC_UI.abas (consultado por orcamento.js). Tudo via AJAX; mensagens em SweetAlert. */
window.ORC_EAP = function (UI) {
    'use strict';
    var $ = UI.$, S = UI.S, C = UI.C, esc = UI.esc, brl = UI.brl, dec = UI.dec, badge = UI.badge, sec = UI.sec, btn = UI.btn, tabela = UI.tabela, sel1 = UI.sel1, req = UI.req, agir = UI.agir, erro = UI.erro, ok = UI.ok;
    var ou = UI.ou, can = UI.can, modal = UI.modal, formModal = UI.formModal, confirmar = UI.confirmar, pedirTexto = UI.pedirTexto;
    var ESTRUTURAIS = ['OBRA', 'BLOCO', 'PAVIMENTO', 'UNIDADE', 'AREA_COMUM'];
    S.sub.eap = 'estrutura'; S.eapCol = {}; S.eapBusca = ''; S.eapNivel = ''; S.eapFiltro = 'todos'; S.eapFoco = null; S.eapSel = null; S.qFiltro = {sit: '', origem: '', q: ''}; S.vFiltro = 'todas';

    function sem(s) { return String(s === null || s === undefined ? '' : s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function pn(v) { v = String(v === null || v === undefined ? '' : v).replace(/[^0-9,.\-]/g, ''); if (v.indexOf(',') !== -1) v = v.replace(/\./g, '').replace(',', '.'); return parseFloat(v) || 0; }
    function porId() { var m = {}; $.each(S.d.eap, function (i, n) { m[n.id] = n; }); return m; }
    function servicos() { return $.grep(S.d.eap, function (n) { return n.tipo === 'SERVICO' && Number(n.ativo) === 1; }); }
    function opcoesServ() { return $.map(servicos(), function (n) { return {id: n.id, nome: n.codigo + ' ' + n.nome + (n.und ? ' (' + n.und + ')' : '')}; }); }
    function pendDe(id) {
        var r = {b: 0, i: 0, lista: []};
        $.each(S.d.validacoes || [], function (k, v) { if (v.eap_id == id) { if (v.severidade === 'BLOQUEADOR') r.b++; else r.i++; r.lista.push(v.problema); } });
        return r;
    }
    function ehDesc(n, foco, mapa) { var x = n, g = 0; while (x && g++ < 20) { if (x.id == foco) return true; x = x.pai_id ? mapa[x.pai_id] : null; } return false; }
    function filhosPermitidos(pai) {
        var tipos = C.eapFilhos[pai.tipo] || [], r = [];
        $.each(C.naturezas, function (k, nome) { if (tipos.indexOf(C.naturezaTipo[k]) >= 0) r.push({id: k, nome: nome}); });
        $.each(tipos, function (i, t) { if (ESTRUTURAIS.indexOf(t) >= 0) r.push({id: 'T:' + t, nome: C.eapTipos[t] + ' (estrutura física)'}); });
        return r;
    }
    function rotuloNat(n) { return ESTRUTURAIS.indexOf(n.tipo) >= 0 ? C.eapTipos[n.tipo] : (C.naturezas[n.natureza] || n.natureza); }
    function nomeEst(id) { var e = sel1(S.d.estrutura, id); return e ? e.nome : ''; }

    /* ================================================================== EAP recursiva */
    function eapLinhas() {
        var d = S.d.eap, mapa = porId(), termo = sem(S.eapBusca), nmax = Number(S.eapNivel) || 99, filtrando = !!termo || S.eapFiltro !== 'todos';
        var casa = {}, mostrar = {};
        $.each(d, function (i, n) {
            var o = true;
            if (termo) o = sem(n.codigo + ' ' + n.nome).indexOf(termo) >= 0;
            if (o && S.eapFiltro === 'pend') o = pendDe(n.id).b + pendDe(n.id).i > 0;
            if (o && S.eapFiltro === 'inativos') o = Number(n.ativo) !== 1;
            if (o && S.eapFiltro === 'servicos') o = n.tipo === 'SERVICO';
            if (o && S.eapFoco) o = ehDesc(n, S.eapFoco, mapa);
            if (o) casa[n.id] = true;
        });
        $.each(d, function (i, n) {
            if (!filtrando) { if (!S.eapFoco || ehDesc(n, S.eapFoco, mapa)) mostrar[n.id] = true; return; }
            if (casa[n.id]) { var x = n, g = 0; while (x && g++ < 20) { mostrar[x.id] = true; x = x.pai_id ? mapa[x.pai_id] : null; } }
        });
        return $.grep(d, function (n) {
            if (!mostrar[n.id] || n.nivel > nmax) return false;
            if (filtrando) return true;
            var x = n.pai_id ? mapa[n.pai_id] : null, g = 0;
            while (x && g++ < 20) { if (S.eapCol[x.id] && !(S.eapFoco && x.id == S.eapFoco && false)) return false; x = x.pai_id ? mapa[x.pai_id] : null; }
            return true;
        });
    }
    function eapBreadcrumb() {
        var mapa = porId(), n = S.eapSel ? mapa[S.eapSel] : null;
        if (!n) return '<div class="ne-bc tz-sub">Clique em um item para ver o caminho completo, o item-pai e a regra de totalização.</div>';
        var cadeia = [], x = n, g = 0; while (x && g++ < 20) { cadeia.unshift(x); x = x.pai_id ? mapa[x.pai_id] : null; }
        var pai = n.pai_id ? mapa[n.pai_id] : null;
        return '<div class="ne-bc">' + $.map(cadeia, function (c) { return '<a href="#" data-nefoco="' + c.id + '">' + esc(c.codigo + ' ' + c.nome) + '</a>'; }).join(' › ') + (S.eapFoco ? ' <a href="#" data-nefoco="0" class="ne-lim">× limpar foco</a>' : '') +
            '<div class="tz-sub">Código <b>' + esc(n.codigo) + '</b> · nível <b>' + n.nivel + '</b> de ' + C.nivelMax + ' · ' + esc(rotuloNat(n)) + ' · item-pai: ' + esc(pai ? pai.codigo + ' ' + pai.nome : '—') + ' · totalização: <b>' + esc(C.totalizacoes[n.totalizacao] || n.totalizacao) + '</b>' + (Number(n.conta) || n.tipo !== 'SERVICO' ? '' : ' · ' + badge('não soma no total', 'orange')) + '</div></div>';
    }
    function eapTabela() {
        var ed = can('estruturar'), linhas = eapLinhas();
        var corpo = $.map(linhas, function (n) {
            var ativo = Number(n.ativo) === 1, p = pendDe(n.id), filhos = Number(n.qtd_filhos) > 0, it = n.item || {};
            var ve = n.estrutura_id ? nomeEst(n.estrutura_id) : (n.unidade_id ? 'Unid. física ' + ((sel1(S.d.unidades, n.unidade_id) || {}).numero || '') : '');
            var semVinc = !ve && C.eapExige.indexOf(n.tipo) >= 0;
            var pode = ed && ativo, base = n.tipo !== 'EMPREENDIMENTO' && !!n.pai_id, estr = ESTRUTURAIS.indexOf(n.tipo) >= 0;
            return '<tr class="ne-r' + (ativo ? '' : ' ne-off') + (S.eapSel == n.id ? ' ne-sel' : '') + '" data-neid="' + n.id + '"><td class="tz-nw"><b>' + esc(n.codigo) + '</b></td>' +
                '<td style="padding-left:' + (6 + (n.nivel - 1) * 16) + 'px">' + (filhos ? '<a href="#" class="ne-car" data-necar="' + n.id + '">' + (S.eapCol[n.id] ? '▸' : '▾') + '</a> ' : '<span class="ne-car"></span> ') +
                '<a href="#" data-nesel="' + n.id + '" class="ne-nome' + (n.tipo === 'SERVICO' ? '' : ' b') + '">' + esc(n.nome) + '</a>' + (ve ? ' <span class="tz-sub">' + esc(ve) + '</span>' : '') + (semVinc ? ' ' + badge('Sem vínculo físico', 'red') : '') + (ativo ? '' : ' ' + badge('Inativo')) +
                (p.b ? ' <span title="' + esc(p.lista.join('; ')) + '">' + badge(p.b + ' bloqueio(s)', 'red') + '</span>' : (p.i ? ' <span title="' + esc(p.lista.join('; ')) + '">' + badge(p.i + ' aviso(s)', 'orange') + '</span>' : '')) + '</td>' +
                '<td>' + n.nivel + '</td><td>' + badge(rotuloNat(n)) + '</td><td class="tz-sub">' + (n.tipo === 'EMPREENDIMENTO' ? '—' : esc(C.totalizacoes[n.totalizacao] || '')) + (n.tipo === 'SERVICO' && !Number(n.conta) && ativo ? ' ' + badge('não soma', 'orange') : '') + '</td>' +
                '<td>' + esc(n.und || '—') + '</td><td class="tz-nw">' + (n.tipo === 'SERVICO' ? dec(it.quantidade, 2) : '—') + '</td><td class="tz-nw"><b>' + brl(n.total) + '</b></td><td class="tz-nw">' +
                (pode && n.nivel < C.nivelMax && filhosPermitidos(n).length ? btn('data-neadd="' + n.id + '"', '+ Filho') : '') + (ed && n.tipo !== 'EMPREENDIMENTO' ? btn('data-need="' + n.id + '"', 'Editar') : '') +
                (pode && base ? btn('data-neord="' + n.id + ':up"', '▲') + btn('data-neord="' + n.id + ':down"', '▼') : '') + (pode && base && !estr ? btn('data-nemov="' + n.id + '"', 'Mover') : '') +
                (ed && base ? btn('data-neina="' + n.id + ':' + (ativo ? 1 : 0) + '"', ativo ? 'Inativar' : 'Reativar') : '') + (can('excluir') && base ? btn('data-nedel="' + n.id + '"', '✕', 'sm danger') : '') + (can('excluir') && n.tipo === 'EMPREENDIMENTO' && filhos ? btn('id="neLimpar"', 'Limpar EAP', 'sm danger') : '') + '</td></tr>';
        });
        return eapBreadcrumb() + tabela(['Código', 'Item <a href="#" class="ne-hd" data-neexp="1" title="Expandir tudo">⊞ expandir</a> <a href="#" class="ne-hd" data-nerec="1" title="Recolher tudo">⊟ recolher</a>', 'Nível', 'Natureza', 'Totalização', 'Und. medida', 'Qtd', 'Total', ''], corpo, 'Nenhum item encontrado.');
    }
    function tEap() {
        var ed = can('estruturar'), niv = '<option value="">Todos os níveis</option>';
        for (var i = 1; i <= C.nivelMax; i++) niv += '<option value="' + i + '"' + (String(S.eapNivel) === String(i) ? ' selected' : '') + '>Até nível ' + i + '</option>';
        var res = S.d.validacao_resumo || {bloqueadores: 0, informativas: 0};
        return sec('Estrutura analítica do projeto', (ed ? btn('id="orcEapGerar"', 'Gerar da estrutura física', '', 'fa-sitemap') + btn('data-sub-aba="modelos"', 'Aplicar modelo de EAP', 'primary sm', 'fa-layer-group') : '')) +
            '<div class="tz-chips"><input id="neBusca" class="tz-in" style="max-width:260px" placeholder="Pesquisar código ou item" value="' + esc(S.eapBusca) + '"> <select id="neNivel" class="tz-sel sem-chosen" style="max-width:170px">' + niv + '</select> ' +
            $.map([['todos', 'Todos'], ['servicos', 'Somente serviços'], ['pend', 'Com pendência'], ['inativos', 'Inativos']], function (f) { return '<button type="button" class="tz-chip' + (S.eapFiltro === f[0] ? ' active' : '') + '" data-nefil="' + f[0] + '">' + f[1] + '</button>'; }).join('') +
            ' <button type="button" class="tz-btn sm" id="neExp">Expandir tudo</button> <button type="button" class="tz-btn sm" id="neRec">Recolher tudo</button></div>' +
            '<div class="tz-mini" style="margin-bottom:10px"><div><span>Itens</span><b>' + S.d.eap.length + '</b></div><div><span>Serviços</span><b>' + servicos().length + '</b></div><div><span>Nível máximo</span><b>' + Math.max.apply(null, $.map(S.d.eap, function (n) { return n.nivel; }).concat([1])) + ' / ' + C.nivelMax + '</b></div><div><span>Bloqueadores</span><b>' + res.bloqueadores + '</b></div><div><span>Avisos</span><b>' + res.informativas + '</b></div></div>' +
            '<div id="neTab">' + eapTabela() + '</div>';
    }
    function refTab() { $('#neTab').html(eapTabela()); }
    $(document).on('input', '#neBusca', function () { S.eapBusca = this.value; refTab(); });
    $(document).on('change', '#neNivel', function () { S.eapNivel = $(this).val(); refTab(); });
    $(document).on('click', '[data-nefil]', function () { S.eapFiltro = $(this).data('nefil'); UI.refaz(); });
    function expandirTudo() { S.eapCol = {}; S.eapNivel = ''; }
    function recolherTudo() { S.eapCol = {}; $.each(S.d.eap, function (i, n) { if (Number(n.qtd_filhos) > 0 && n.pai_id) S.eapCol[n.id] = true; }); S.eapNivel = ''; }   // mantem a raiz aberta: mostra as etapas
    $(document).on('click', '#neExp', function () { expandirTudo(); UI.refaz(); });
    $(document).on('click', '#neRec', function () { recolherTudo(); UI.refaz(); });
    $(document).on('click', '[data-neexp]', function (e) { e.preventDefault(); expandirTudo(); refTab(); });
    $(document).on('click', '[data-nerec]', function (e) { e.preventDefault(); recolherTudo(); refTab(); });
    $(document).on('click', '[data-necar]', function (e) { e.preventDefault(); var id = $(this).data('necar'); S.eapCol[id] = !S.eapCol[id]; refTab(); });
    $(document).on('click', '[data-nesel]', function (e) { e.preventDefault(); S.eapSel = $(this).data('nesel'); refTab(); });
    $(document).on('click', '[data-nefoco]', function (e) { e.preventDefault(); var id = Number($(this).data('nefoco')); S.eapFoco = id || null; S.eapSel = id || S.eapSel; refTab(); });
    $(document).on('click', '[data-sub-aba]', function () { S.sub.eap = $(this).data('sub-aba'); UI.refaz(); });
    function tEapAba() {
        var sub = S.sub.eap || 'estrutura';
        var chips = '<div class="tz-chips">' + $.map([['estrutura', 'Estrutura (EAP)'], ['locais', 'Locais (EAP × Local)'], ['modelos', 'Modelos de EAP']], function (s) { return '<button type="button" class="tz-chip' + (sub === s[0] ? ' active' : '') + '" data-sub="eap:' + s[0] + '">' + s[1] + '</button>'; }).join('') + '</div>';
        var dica = {locais: 'EAP = o que; estrutura física = onde. Vincule o serviço a obra, bloco, pavimentos, tipologias, unidades, garagem, áreas comuns ou infraestrutura sem duplicá-lo.', modelos: 'Modelos só trazem estrutura (etapas, subetapas e serviços com unidade). A aplicação reaproveita o que existe, mostra a prévia e pode ser desfeita.'}[sub];
        return chips + (dica ? '<div class="tz-sub" style="margin-bottom:10px">' + dica + '</div>' : '') + ({estrutura: tEap, locais: tLocal, modelos: tModelo}[sub] || tEap)();
    }

    function formNo(no, pai) {
        var mapa = porId(), p = no ? (no.pai_id ? mapa[no.pai_id] : null) : pai, nat;
        if (no) { nat = no.tipo === 'SERVICO' ? ['SERVICO', 'ITEM'] : (no.tipo === 'ETAPA' ? ['AGRUPADOR', 'PACOTE'] : null); }
        var opcNat = no ? (nat ? $.map(nat, function (k) { return {id: k, nome: C.naturezas[k]}; }) : [{id: no.natureza, nome: rotuloNat(no)}]) : filhosPermitidos(pai);
        var nivel = no ? no.nivel : pai.nivel + 1;
        var campos = [{n: 'natureza', l: 'Natureza', c: 'half', t: 'select', o: opcNat, vazio: false, ro: !!no && !nat}, {n: 'nome', l: 'Descrição', c: 'desc', max: 150}, {n: 'codigo', l: 'Código', c: 'code', max: 30, ph: 'auto'},
            {n: 'und', l: 'Unidade de medida', c: 'code', max: 10, ph: 'm3', dica: 'Unidade do serviço (m², m³, kg, un...). Não é a unidade física (apartamento) do empreendimento.'},
            {n: 'totalizacao', l: 'Totalização', c: 'half', t: 'select', o: UI.tiposO(C.totalizacoes), vazio: false, dica: 'Somente filhos: soma os subitens. Valor próprio: usa o preço do item e ignora os filhos. Próprio + filhos: soma os dois. Evita dupla contagem.'},
            {n: 'estrutura_id', l: 'Estrutura física (onde)', c: 'half', t: 'select', o: $.map(S.d.estrutura, function (x) { return {id: x.id, nome: x.nome + ' (' + (C.eapTipos[x.tipo] || x.tipo) + ')'}; })},
            {n: 'unidade_id', l: 'Unidade física (nº)', c: 'mid', t: 'select', o: $.map(S.d.unidades, function (u) { return {id: u.id, nome: u.numero}; })}];
        if (no) campos.push({n: 'justificativa', l: 'Justificativa da alteração', c: 'full', t: 'textarea', rows: 2});
        var vals = no ? $.extend({}, no) : {natureza: opcNat.length ? opcNat[0].id : '', totalizacao: C.totalizacaoPadrao[opcNat.length ? opcNat[0].id : 'AGRUPADOR'] || 'SOMENTE_FILHOS'};
        var aviso = 'Item-pai: <b>' + esc(p ? p.codigo + ' ' + p.nome : '—') + '</b> · nível <b>' + nivel + '</b> de ' + C.nivelMax + (p ? '<br>Caminho: ' + esc(p.caminho) : '');
        var m = formModal(no ? 'Editar ' + no.codigo : 'Novo item sob ' + pai.codigo, campos, vals, function (d) {
            if (String(d.natureza).indexOf('T:') === 0) { d.tipo = d.natureza.substr(2); d.natureza = ''; }
            return req('POST', ou('/eap'), $.extend(d, no ? {id: no.id} : {pai_id: pai.id}));
        }, {aviso: aviso});
        if (!no) m.$el.find('[name=natureza]').on('change', function () { var k = $(this).val(); if (C.totalizacaoPadrao[k]) m.$el.find('[name=totalizacao]').val(C.totalizacaoPadrao[k]).trigger('change'); });
    }
    $(document).on('click', '[data-neadd]', function () { formNo(null, sel1(S.d.eap, $(this).data('neadd'))); });
    $(document).on('click', '[data-need]', function () { formNo(sel1(S.d.eap, $(this).data('need'))); });
    $(document).on('click', '[data-neord]', function () { var p = String($(this).data('neord')).split(':'); agir(req('POST', ou('/eap/' + p[0] + '/ordenar'), {sentido: p[1]}), true); });
    $(document).on('click', '[data-neina]', function () {
        var p = String($(this).data('neina')).split(':'), n = sel1(S.d.eap, p[0]), inat = p[1] === '1';
        pedirTexto((inat ? 'Inativar ' : 'Reativar ') + n.codigo + ' ' + n.nome, 'Justificativa (fica na auditoria)', 10).then(function (j) { if (j) agir(req('POST', ou('/eap/' + p[0] + '/inativar'), {inativar: inat ? 1 : 0, justificativa: j})); });
    });
    $(document).on('click', '[data-nedel]', function () {
        var id = $(this).data('nedel'), n = sel1(S.d.eap, id), sub = Number(n.qtd_filhos) || 0;
        pedirTexto('Excluir ' + n.codigo + ' ' + n.nome + (sub ? ' e seus subitens' : ''), 'Justificativa. A exclusão só é permitida sem vínculos; se houver, o sistema informa onde o item é usado.', 10).then(function (j) { if (j) agir(req('DELETE', ou('/eap/' + id), {justificativa: j, cascata: sub ? 1 : 0})); });
    });
    $(document).on('click', '#neLimpar', function () {
        pedirTexto('Limpar toda a EAP', 'Exclui TODOS os itens abaixo do empreendimento (' + (S.d.eap.length - 1) + '). Só é permitido se nenhum tiver quantitativo, preço, cronograma ou vínculo. Informe a justificativa.', 10).then(function (j) { if (j) agir(req('POST', ou('/eap-limpar'), {justificativa: j})); });
    });
    $(document).on('click', '[data-nemov]', function () {
        var n = sel1(S.d.eap, $(this).data('nemov')), mapa = porId(), prof = 0;
        $.each(S.d.eap, function (i, x) { if (ehDesc(x, n.id, mapa)) prof = Math.max(prof, x.nivel - n.nivel); });
        var opc = $.map(S.d.eap, function (p) {
            if (Number(p.ativo) !== 1 || ehDesc(p, n.id, mapa) || p.id == n.pai_id || (C.eapFilhos[p.tipo] || []).indexOf(n.tipo) < 0 || p.nivel + 1 + prof > C.nivelMax) return null;
            return {id: p.id, nome: p.codigo + ' ' + p.nome + ' (nível ' + p.nivel + ')'};
        });
        if (!opc.length) { erro(['Não há outro item que possa receber "' + n.nome + '" (tipo ou limite de ' + C.nivelMax + ' níveis).']); return; }
        formModal('Mover ' + n.codigo + ' ' + n.nome, [{n: 'pai_id', l: 'Novo item-pai', c: 'full', t: 'select', o: opc, vazio: false}, {n: 'justificativa', l: 'Justificativa', c: 'full', t: 'textarea', rows: 2}],
            {}, function (d) { return req('POST', ou('/eap/' + n.id + '/mover'), d); }, {ok: 'Mover', aviso: 'O código do item e dos subitens é regerado a partir do novo pai. Vínculos, quantitativos e preços acompanham o item.'});
    });

    /* ================================================================== Modelo de EAP */
    function tModelo() {
        var ed = can('estruturar'), d = S.d;
        var h = sec('Modelos de EAP', '') + '<div class="tz-two">' + $.map(d.modelos, function (m) {
            return '<div class="tz-card"><div class="tz-body"><b>' + esc(m.nome) + '</b><div class="tz-sub" style="margin:6px 0">' + esc(m.descricao || '') + '</div>' + badge(m.resumo.etapas + ' etapas') + ' ' + badge(m.resumo.pacotes + ' subetapas') + ' ' + badge(m.resumo.servicos + ' serviços') + ' ' + badge(m.resumo.opcionais + ' opcionais', 'orange') +
                '<div style="margin-top:10px">' + (ed ? btn('data-modapl="' + m.id + '"', 'Aplicar modelo', 'primary sm') : '') + '</div></div></div>';
        }).join('') + '</div>';
        h += '<div style="margin-top:14px">' + sec('Aplicações anteriores (desfazer em lote)') + tabela(['Data', 'Modelo', 'Criados', 'Reutilizados', 'Usuário', 'Situação', ''], $.map(d.lotes, function (l) {
            return '<tr><td>' + UI.fmtDH(l.created_at) + '</td><td>' + esc(l.modelo) + '</td><td>' + l.criados + '</td><td>' + l.reutilizados + '</td><td>' + esc(l.usuario || '') + '</td><td>' + (l.desfeito_em ? badge('Desfeito ' + UI.fmtDH(l.desfeito_em)) + '<div class="tz-sub">' + esc(l.desfeito_just || '') + '</div>' : badge(l.itens_atuais + ' item(ns) ativos', 'green')) + '</td><td>' +
                (!l.desfeito_em && can('excluir') ? btn('data-moddes="' + l.id + '"', 'Desfazer', 'sm danger') : '') + '</td></tr>';
        }), 'Nenhum modelo aplicado neste orçamento.') + '</div>';
        return h;
    }
    function abrirAplicar(mod) {
        var destinos = $.map(S.d.eap, function (n) { return Number(n.ativo) === 1 && (C.eapFilhos[n.tipo] || []).indexOf('ETAPA') >= 0 && n.nivel < C.nivelMax ? {id: n.id, nome: n.codigo + ' ' + n.nome} : null; });
        var corpo = '<div class="tz-alert">Aplicação complementar e idempotente: itens que já existem (mesmo nome sob o mesmo pai) são reutilizados; só o que falta é criado. O modelo não traz quantidades, composições nem preços.</div><div class="tz-fg"><div class="tz-f full"><label>Aplicar em</label><select id="neModDest" class="tz-sel sem-chosen">' +
            $.map(destinos, function (o) { return '<option value="' + o.id + '">' + esc(o.nome) + '</option>'; }).join('') + '</select></div></div><div id="neModPrev" class="tz-sub" style="margin-top:8px">Clique em “Gerar prévia” para ver o impacto.</div>';
        var m = modal('Aplicar: ' + mod.nome, corpo, {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: 'Gerar prévia', fn: function (mm) { prev(mm); }}, {t: 'Aplicar ao orçamento', cls: 'primary ne-aplicar', fn: function (mm) { aplicar(mm); }}]});
        m.$el.find('.ne-aplicar').hide();
        function dados(mm) { return {modelo_id: mod.id, pai_id: mm.$el.find('#neModDest').val(), opcionais: mm.$el.find('.neOpc:checked').map(function () { return $(this).val(); }).get()}; }
        function prev(mm) {
            req('POST', ou('/modelos/previa'), dados(mm)).then(function (r) {
                var c = r.contagem;
                mm.$el.find('#neModPrev').html('<div class="tz-mini"><div><span>Criar</span><b>' + c.CRIAR + '</b></div><div><span>Reutilizar</span><b>' + c.REUTILIZAR + '</b></div><div><span>Omitidos (opcionais)</span><b>' + c.OMITIR + '</b></div></div><div class="tz-sub" style="margin:6px 0">Destino: ' + esc(r.destino) + '. Marque os opcionais que deseja incluir.</div><div style="max-height:320px;overflow:auto">' +
                    tabela(['', 'Código', 'Item', 'Natureza', 'Und', 'Ação'], $.map(r.linhas, function (l) {
                        return '<tr' + (l.omitido ? ' class="ne-off"' : '') + '><td>' + (l.opcional ? '<input type="checkbox" class="neOpc" value="' + l.id + '"' + (l.omitido ? '' : ' checked') + '>' : '') + '</td><td class="tz-nw">' + esc(l.codigo || '—') + '</td><td style="padding-left:' + (6 + (l.nivel - 2) * 14) + 'px">' + esc(l.nome) + (l.opcional ? ' ' + badge('opcional', 'orange') : '') + '</td><td>' + esc(C.naturezas[l.natureza]) + '</td><td>' + esc(l.und || '') + '</td><td>' + badge(l.acao === 'CRIAR' ? 'Criar' : (l.acao === 'REUTILIZAR' ? 'Reutilizar' : 'Omitir'), l.acao === 'CRIAR' ? 'green' : (l.acao === 'REUTILIZAR' ? 'blue' : '')) + '</td></tr>';
                    })) + '</div>');
                mm.$el.find('.ne-aplicar').toggle(c.CRIAR > 0);
                mm.$el.find('.neOpc').off('change').on('change', function () { prev(mm); });
            }, erro);
        }
        function aplicar(mm) { var dd = dados(mm); mm.close(); agir(req('POST', ou('/modelos/aplicar'), dd)); }
    }
    $(document).on('click', '[data-modapl]', function () { abrirAplicar(sel1(S.d.modelos, $(this).data('modapl'))); });
    $(document).on('click', '[data-moddes]', function () {
        var id = $(this).data('moddes');
        pedirTexto('Desfazer aplicação do modelo', 'Justificativa. Só é possível se nenhum item criado tiver quantitativo, preço, cronograma, vínculo ou filhos incluídos depois.', 10).then(function (j) { if (j) agir(req('POST', ou('/modelos/lotes/' + id + '/desfazer'), {justificativa: j})); });
    });

    /* ================================================================== Quantitativos */
    function somaPorEap() { var m = {}; $.each(S.d.quantitativos, function (i, q) { if (q.situacao !== 'SUBSTITUIDO') m[q.eap_id] = (m[q.eap_id] || 0) + Number(q.quantidade); }); return m; }
    function corSit(s) { return {VALIDADO: 'green', CONGELADO: 'blue', EM_REVISAO: 'orange', SUBSTITUIDO: '', ESTIMADO: ''}[s] || ''; }
    function qLinhas() {
        var f = S.qFiltro, termo = sem(f.q), vistos = {}, soma = somaPorEap(), ant = S.d.quant_anterior || {};
        return $.map($.grep(S.d.quantitativos, function (q) {
            if (f.sit ? q.situacao !== f.sit : q.situacao === 'SUBSTITUIDO') return false;
            if (f.origem && q.origem !== f.origem) return false;
            if (termo && sem(noNome(q.eap_id) + ' ' + q.descricao).indexOf(termo) < 0) return false;
            return true;
        }), function (q) {
            var n = sel1(S.d.eap, q.eap_id) || {}, bloq = q.situacao === 'CONGELADO' || q.situacao === 'SUBSTITUIDO', ed = can('estruturar') && !bloq;
            var dif = '—';
            if (!vistos[q.eap_id] && n.codigo && ant[n.codigo] > 0) { var df = (soma[q.eap_id] - ant[n.codigo]) / ant[n.codigo] * 100; dif = '<span style="color:' + (df > 0 ? '#c0392b' : '#12815b') + ';font-weight:700">' + (df > 0 ? '+' : '') + dec(df, 1) + '%</span>'; }
            else if (!vistos[q.eap_id] && n.codigo && S.d.orcamento.base_id) dif = 'Nova';
            vistos[q.eap_id] = true;
            var pv = q.versao_id ? UI.optVersoes().filter(function (o) { return o.id == q.versao_id; })[0] : null;
            return '<tr' + (q.situacao === 'SUBSTITUIDO' ? ' class="ne-off"' : '') + '><td>' + (ed ? '<input type="checkbox" class="neQsel" value="' + q.id + '">' : '') + '</td><td class="tz-nw"><b>' + esc(n.codigo || '') + '</b></td><td>' + esc(n.nome || '') + '<div class="tz-sub">' + esc(q.descricao) + '</div></td><td>' + esc(q.localizacao || '—') + '</td><td>' + esc(q.und) + '</td>' +
                '<td class="tz-nw">' + dec(q.qtd_base === null ? q.quantidade : q.qtd_base, 2) + '</td><td>' + dec(q.perda_pct, 2) + '%</td><td class="tz-nw"><b>' + dec(q.quantidade, 2) + '</b></td><td>' + esc(C.origens[q.origem] || q.origem) + (pv ? '<div class="tz-sub">' + esc(pv.nome) + '</div>' : '') + (q.arquivo_origem ? '<div class="tz-sub">' + esc(q.arquivo_origem) + '</div>' : '') + '</td><td>' + esc(q.revisao_doc || '—') + '</td>' +
                '<td>' + badge(C.situacoesQuant[q.situacao] || q.situacao, corSit(q.situacao)) + '</td><td>' + dif + '</td><td><span title="' + esc((q.formula ? q.formula + ' — ' : '') + (q.memoria || '')) + '">' + esc((q.memoria || '').substr(0, 40)) + ((q.memoria || '').length > 40 ? '…' : '') + '</span><div class="tz-sub">' + esc(q.usuario || '') + ' · ' + UI.fmtData(q.updated_at) + '</div></td><td class="tz-nw">' +
                (ed ? btn('data-qed2="' + q.id + '"', q.situacao === 'EM_REVISAO' ? 'Revisar' : 'Editar') : '') + (can('excluir') && !bloq ? btn('data-qdel2="' + q.id + '"', '✕', 'sm danger') : '') + '</td></tr>';
        });
    }
    function tQuant() {
        var d = S.d, ed = can('estruturar'), srv = servicos(), soma = somaPorEap(), ativos = $.grep(d.quantitativos, function (q) { return q.situacao !== 'SUBSTITUIDO'; });
        var com = $.grep(srv, function (n) { return soma[n.id] > 0; }).length, cont = function (s) { return $.grep(ativos, function (q) { return q.situacao === s; }).length; };
        var semQ = $.grep(srv, function (n) { return !(soma[n.id] > 0); });
        var h = sec('Quantitativos', ed ? btn('data-qadd2="1"', 'Novo quantitativo', 'primary sm', 'fa-plus') + btn('id="neQImp"', 'Importar planilha', '', 'fa-file-import') + btn('id="neQRegra"', 'Regra paramétrica', '', 'fa-calculator') : '');
        h += '<div class="tz-mini" style="margin-bottom:10px"><div><span>Serviços</span><b>' + srv.length + '</b></div><div><span>Com quantitativo</span><b>' + com + '</b></div><div><span>Sem quantitativo</span><b>' + (srv.length - com) + '</b></div><div><span>Em revisão</span><b>' + cont('EM_REVISAO') + '</b></div><div><span>Validados</span><b>' + cont('VALIDADO') + '</b></div><div><span>Congelados</span><b>' + cont('CONGELADO') + '</b></div></div>';
        if (semQ.length) h += '<div class="tz-alert">Serviços sem quantitativo: ' + esc($.map(semQ, function (n) { return n.codigo + ' ' + n.nome; }).slice(0, 8).join('; ')) + (semQ.length > 8 ? ' e mais ' + (semQ.length - 8) : '') + '</div>';
        h += '<div class="tz-chips"><select id="neQSit" class="tz-sel sem-chosen" style="max-width:170px"><option value="">Todas as situações</option>' + $.map(C.situacoesQuant, function (n, k) { return '<option value="' + k + '"' + (S.qFiltro.sit === k ? ' selected' : '') + '>' + n + '</option>'; }).join('') + '</select> <select id="neQOri" class="tz-sel sem-chosen" style="max-width:200px"><option value="">Todas as origens</option>' +
            $.map(C.origens, function (n, k) { return '<option value="' + k + '"' + (S.qFiltro.origem === k ? ' selected' : '') + '>' + esc(n) + '</option>'; }).join('') + '</select> <input id="neQBusca" class="tz-in" style="max-width:220px" placeholder="Pesquisar serviço" value="' + esc(S.qFiltro.q) + '">' +
            (ed ? ' <button class="tz-btn sm" data-qlote="validar">Validar selecionados</button> <button class="tz-btn sm" data-qlote="revisar">Enviar para revisão</button> <button class="tz-btn sm primary" data-qlote="congelar">Congelar validados</button>' : '') + '</div>';
        return h + '<div id="neQTab">' + qTabela() + '</div><div class="tz-sub" style="margin-top:8px">Quantidade final = quantidade-base × (1 + perda%). O SINAPI não fornece quantidade. Quantitativo congelado só muda em nova revisão; nada aqui altera cronograma, compras, contratos ou medições.</div>';
    }
    function qTabela() { return tabela(['<input type="checkbox" id="neQAll">', 'EAP', 'Serviço', 'Local', 'Und', 'Qtd. base', 'Perda', 'Qtd. final', 'Origem', 'Revisão', 'Situação', 'Dif.', 'Memória', ''], qLinhas(), 'Nenhum quantitativo.'); }
    function noNome(id) { return UI.noNome(id); }
    $(document).on('change', '#neQSit', function () { S.qFiltro.sit = $(this).val(); $('#neQTab').html(qTabela()); });
    $(document).on('change', '#neQOri', function () { S.qFiltro.origem = $(this).val(); $('#neQTab').html(qTabela()); });
    $(document).on('input', '#neQBusca', function () { S.qFiltro.q = this.value; $('#neQTab').html(qTabela()); });
    $(document).on('change', '#neQAll', function () { $('.neQsel').prop('checked', this.checked); });
    $(document).on('click', '[data-qlote]', function () {
        var acao = $(this).data('qlote'), ids = $('.neQsel:checked').map(function () { return this.value; }).get();
        if (!ids.length) { erro(['Selecione ao menos um quantitativo.']); return; }
        confirmar({validar: 'Validar quantitativos?', revisar: 'Enviar para revisão?', congelar: 'Congelar quantitativos?'}[acao], acao === 'congelar' ? 'Somente os validados serão congelados. Depois disso só mudam por nova revisão do orçamento.' : ids.length + ' item(ns) selecionado(s). Fica registrado na auditoria.', 'Confirmar').then(function (s) { if (s) agir(req('POST', ou('/quantitativos/lote'), {acao: acao, ids: ids})); });
    });
    function localOpc() { return $.map(S.d.locais, function (l) { var n = sel1(S.d.eap, l.eap_id) || {}; return {id: l.id, nome: (n.codigo || '') + ' — ' + (C.locais[l.tipo_local] || l.tipo_local) + ': ' + localNome(l)}; }); }
    function formQuant(q) {
        var nos = $.map(S.d.eap, function (n) { return n.tipo === 'EMPREENDIMENTO' || Number(n.ativo) !== 1 ? null : {id: n.id, nome: n.codigo + ' ' + n.nome + (n.tipo === 'SERVICO' ? '' : ' (' + (C.eapTipos[n.tipo] || n.tipo) + ')')}; });
        var sits = $.map({ESTIMADO: 1, EM_REVISAO: 1, VALIDADO: 1}, function (v, k) { return {id: k, nome: C.situacoesQuant[k]}; });
        var campos = [{n: 'eap_id', l: 'Item da EAP', c: 'full', t: 'select', o: nos, vazio: false}, {n: 'descricao', l: 'Descrição', c: 'desc', max: 150}, {n: 'und', l: 'Und', c: 'code', max: 10},
            {n: 'qtd_base', l: 'Quantidade-base', c: 'mid', t: 'dec'}, {n: 'perda_pct', l: 'Perda (%)', c: 'code', t: 'money'}, {n: '_final', l: 'Quantidade final', c: 'mid', ro: true},
            {n: 'origem', l: 'Origem', c: 'half', t: 'select', o: UI.tiposO(C.origens), vazio: false}, {n: 'situacao', l: 'Situação', c: 'half', t: 'select', o: sits, vazio: false},
            {n: 'revisao_doc', l: 'Revisão do documento', c: 'code', max: 30, ph: 'R2'}, {n: 'arquivo_origem', l: 'Arquivo / documento de origem', c: 'desc', max: 255, ph: 'obrigatório para BIM, Revit, Eberick, QiBuilder e planilha'},
            {n: 'versao_id', l: 'Versão do projeto (origem projeto técnico)', c: 'full', t: 'select', o: UI.optVersoes()}, {n: 'tipologia_id', l: 'Tipologia', c: 'half', t: 'select', o: $.map(S.d.tipologias, function (t) { return {id: t.id, nome: t.codigo + ' — ' + t.descricao}; })},
            {n: 'local_id', l: 'Local (matriz EAP × Local)', c: 'half', t: 'select', o: localOpc()}, {n: 'referencia', l: 'Referência', c: 'half', t: 'select', o: [{id: '', nome: 'Nenhuma'}, {id: 'AREA_CONSTRUIDA', nome: 'Área construída (confronta a estrutura)'}], vazio: false},
            {n: 'localizacao', l: 'Localização (texto)', c: 'half', max: 150, ph: 'Bloco A, pavimentos 2 a 10'}, {n: 'formula', l: 'Fórmula', c: 'full', max: 500, ph: 'Ex.: área privativa × 2,80'}, {n: 'memoria', l: 'Memória de cálculo', c: 'full', t: 'textarea', rows: 3, ph: 'Premissas, fórmula, prancha ou referência'}];
        var v = q ? $.extend({}, q, {qtd_base: q.qtd_base === null ? q.quantidade : q.qtd_base, situacao: q.situacao === 'CONGELADO' ? 'VALIDADO' : q.situacao}) : {origem: 'MANUAL', situacao: 'EM_REVISAO', referencia: '', perda_pct: 0};
        var m = formModal(q ? 'Editar quantitativo' : 'Novo quantitativo', campos, v, function (d) { d.projeto_id = d.versao_id ? UI.projDeVersao(d.versao_id) : ''; if (q) d.id = q.id; return req('POST', ou('/quantitativos'), d); });
        function calc() { var b = pn(m.$el.find('[name=qtd_base]').val()), p = pn(m.$el.find('[name=perda_pct]').val()); m.$el.find('[name=_final]').val(dec(Math.round(b * (1 + p / 100) * 10000) / 10000, 2)); }
        m.$el.find('[name=qtd_base],[name=perda_pct]').on('input blur', calc); calc();
        m.$el.find('[name=eap_id]').on('change', function () { var n = sel1(S.d.eap, $(this).val()); if (n && n.und && !m.$el.find('[name=und]').val()) m.$el.find('[name=und]').val(n.und); });
    }
    $(document).on('click', '[data-qadd2]', function () { formQuant(null); });
    $(document).on('click', '[data-qed2]', function () { formQuant(sel1(S.d.quantitativos, $(this).data('qed2'))); });
    $(document).on('click', '[data-qdel2]', function () { var id = $(this).data('qdel2'); confirmar('Excluir quantitativo?', 'A exclusão é definitiva e fica registrada na auditoria.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', ou('/quantitativos/' + id))); }); });

    // --- regra parametrica
    $(document).on('click', '#neQRegra', function () {
        var campos = [{n: 'eap_id', l: 'Serviço', c: 'full', t: 'select', o: [{id: 'TODOS', nome: '★ TODOS os serviços compatíveis com a regra'}].concat(opcoesServ()), vazio: false}, {n: 'regra', l: 'Base da regra', c: 'full', t: 'select', o: UI.tiposO(C.regras), vazio: false},
            {n: 'tipologia_id', l: 'Tipologia (regra por tipologia)', c: 'half', t: 'select', o: $.map(S.d.tipologias, function (t) { return {id: t.id, nome: t.codigo + ' — ' + t.descricao}; })}, {n: 'fator', l: 'Fator', c: 'code', t: 'dec'}, {n: 'perda_pct', l: 'Perda (%)', c: 'code', t: 'money'}];
        var m = formModal('Regra paramétrica de quantitativo', campos, {regra: 'UNIDADES_TOTAL', fator: '1', perda_pct: 0}, function (d) { return req('POST', ou('/quantitativos/regra'), d); },
            {ok: 'Gerar quantitativo', aviso: 'Calcula sobre os dados reais do empreendimento (estrutura física, unidades e tipologias). O resultado fica como <b>Estimado</b> até a validação com o projeto.'});
        var $i = $('<div class="tz-sub" id="neRegraInfo" style="margin-top:8px"></div>'); m.$el.find('.tz-fg').after($i);
        function info() {
            var d = {}; m.$el.find('[name]').each(function () { d[this.name] = $(this).val(); });
            if (!d.regra) {
                var nn = sel1(S.d.eap, d.eap_id);
                $i.html(nn ? '<span style="color:#b9770e">O serviço <b>' + esc(nn.und || '') + '</b> não tem regra paramétrica compatível (as regras produzem UN ou M²). Lance o quantitativo manualmente ou ajuste a unidade do serviço na EAP.</span>' : '');
                return;
            }
            req('POST', UI.eu(S.id, '/quantitativos/regra-previa'), d).then(function (r) { $i.html('Base lida: <b>' + dec(r.base, 2) + ' ' + esc(r.und) + '</b> (' + esc(r.rotulo) + ') × fator = ' + dec(r.base_x_fator, 2) + ' → final com perda: <b>' + dec(r.final, 2) + '</b>'); }, function (x) { $i.text(UI.errosDe ? '' : '').html('<span style="color:#c0392b">' + esc(((x.responseJSON || {}).erros || ['—'])[0]) + '</span>'); });
        }
        // mostra só as regras cuja unidade é a do serviço escolhido (sem unidade na EAP = todas)
        function canon(u) { u = String(u || '').toUpperCase().replace(/[. ]/g, ''); return (C.unidadesAlias || {})[u] || u; }
        function filtraRegras() {
            var n = sel1(S.d.eap, m.$el.find('[name=eap_id]').val()), uc = n && n.und ? canon(n.und) : '', $r = m.$el.find('[name=regra]'), atual = $r.val(), ok = [];
            $.each(C.regras, function (k, nome) { if (!uc || canon((C.regrasUnd || {})[k]) === uc || (k === 'VERBA' && uc === 'VB')) ok.push({id: k, nome: nome}); });
            $r.html(ok.length ? $.map(ok, function (o) { return '<option value="' + o.id + '">' + esc(o.nome) + '</option>'; }).join('') : '<option value="">Nenhuma regra compatível com ' + esc(n ? n.und : '') + '</option>');
            $r.prop('disabled', !ok.length); m.$el.find('.modal-footer .primary, .tz-foot .primary, button.primary').last().prop('disabled', !ok.length);
            if ($.grep(ok, function (o) { return o.id === atual; }).length) { $r.val(atual); }
            $r.trigger('chosen:updated');
        }
        m.$el.find('[name=eap_id]').on('change', function () { filtraRegras(); info(); });
        m.$el.find('select,input').on('change blur', info); filtraRegras(); info();
    });

    // --- importacao
    $(document).on('click', '#neQImp', function () {
        var origens = $.map(C.origens, function (n, k) { return k === 'PROJETO' ? null : {id: k, nome: n}; });
        var corpo = '<div class="tz-alert">Colunas aceitas (cabeçalho na 1ª linha): <b>código EAP</b>, serviço/descrição, local, <b>unidade</b>, <b>quantidade</b>, perda, memória, fórmula. CSV, TXT ou XLSX (até 3.000 linhas). Nada é gravado antes da confirmação.</div><div class="tz-fg"><div class="tz-f half"><label>Origem</label><select name="origem" class="tz-sel sem-chosen">' +
            $.map(origens, function (o) { return '<option value="' + o.id + '"' + (o.id === 'PLANILHA_PROJETISTA' ? ' selected' : '') + '>' + esc(o.nome) + '</option>'; }).join('') + '</select></div><div class="tz-f code"><label>Revisão</label><input class="tz-in" name="revisao" maxlength="30" placeholder="R2"></div><div class="tz-f full"><label>Arquivo</label><input type="file" class="tz-in" name="arquivo" accept=".csv,.txt,.xlsx" style="height:auto;padding:8px"></div></div><div id="neImpPrev" style="margin-top:10px"></div>';
        var token = null;
        var m = modal('Importar quantitativos', corpo, {botoes: [{t: 'Cancelar', fn: function (mm) { mm.close(); }}, {t: 'Analisar planilha', cls: 'primary ne-analisar', fn: function (mm, $b) { analisar(mm); }}, {t: 'Confirmar importação', cls: 'primary ne-confirma', fn: function (mm) { confirmarImp(mm); }}]});
        m.$el.find('.ne-confirma').hide();
        function analisar(mm) {
            var f = mm.$el.find('[name=arquivo]')[0].files[0]; if (!f) { erro(['Escolha o arquivo.']); return; }
            var fd = new FormData(); fd.append('arquivo', f); fd.append('origem', mm.$el.find('[name=origem]').val()); fd.append('revisao', mm.$el.find('[name=revisao]').val());
            req('POST', ou('/quantitativos/importar-previa'), null, fd).then(function (r) {
                token = r.token;
                var c = r.contagem, srvOpc = '<option value="">Mapear para...</option>' + $.map(opcoesServ(), function (o) { return '<option value="' + o.id + '">' + esc(o.nome) + '</option>'; }).join('');
                mm.$el.find('#neImpPrev').html('<div class="tz-mini"><div><span>Linhas</span><b>' + r.linhas.length + '</b></div><div><span>Novas (OK)</span><b>' + (c.OK || 0) + '</b></div><div><span>Substituem</span><b>' + (c.SUBSTITUI || 0) + '</b></div><div><span>A mapear</span><b>' + (c.MAPEAR || 0) + '</b></div><div><span>Com erro</span><b>' + (c.ERRO || 0) + '</b></div></div><div style="max-height:320px;overflow:auto;margin-top:8px">' +
                    tabela(['Lin.', 'Código', 'Serviço', 'Local', 'Und', 'Base', 'Perda', 'Final', 'Atual', 'Rev. anterior', 'Dif.', 'Situação'], $.map(r.linhas, function (l) {
                        return '<tr><td>' + l.n + '</td><td>' + esc(l.codigo) + '</td><td>' + esc(l.descricao) + '</td><td>' + esc(l.local) + '</td><td>' + esc(l.und) + '</td><td>' + dec(l.qtd_base, 2) + '</td><td>' + dec(l.perda) + '%</td><td><b>' + dec(l.final, 2) + '</b></td><td>' + (l.atual === null ? '—' : dec(l.atual, 2)) + '</td><td>' + (l.anterior === null ? '—' : dec(l.anterior, 2)) + '</td><td>' + (l.dif_pct === null ? '—' : dec(l.dif_pct, 1) + '%') + '</td><td>' +
                            badge({OK: 'OK', SUBSTITUI: 'Substitui', MAPEAR: 'Mapear', ERRO: 'Erro'}[l.status], {OK: 'green', SUBSTITUI: 'orange', MAPEAR: 'blue', ERRO: 'red'}[l.status]) + (l.status === 'MAPEAR' ? '<select class="tz-sel sem-chosen" data-nemap="' + esc(l.codigo) + '">' + srvOpc + '</select>' : '') + (l.msg.length ? '<div class="tz-sub">' + esc(l.msg.join(' ')) + '</div>' : '') + '</td></tr>';
                    })) + '</div>');
                mm.$el.find('.ne-confirma').toggle((c.OK || 0) + (c.SUBSTITUI || 0) + (c.MAPEAR || 0) > 0);
            }, erro);
        }
        function confirmarImp(mm) {
            var mapa = {}; mm.$el.find('[data-nemap]').each(function () { if ($(this).val()) mapa['' + $(this).data('nemap')] = $(this).val(); });
            mm.close(); agir(req('POST', ou('/quantitativos/importar'), {token: token, mapa: mapa}));
        }
    });

    /* ================================================================== Composicoes SINAPI x EAP */
    function tSinapi() {
        var d = S.d, ed = can('precificar'), o = d.orcamento;
        var h = '<div class="tz-mini" style="margin-bottom:10px"><div><span>Competência</span><b>' + esc(o.competencia || '—') + '</b></div><div><span>UF</span><b>' + esc(o.uf) + '</b></div><div><span>Regime</span><b>' + esc(C.regimes[o.regime] || o.regime) + '</b></div><div><span>Revisão SINAPI</span><b>' + (o.sinapi_revisao || 0) + '</b></div><div><span>BDI</span><b>' + dec(o.bdi) + '%</b></div></div>';
        h += '<div>' + sec('Mapa: família SINAPI → caminho sugerido na EAP', ed ? btn('data-fam="0"', 'Nova família', 'primary sm', 'fa-plus') : '') + tabela(['Família SINAPI', 'Caminho sugerido na EAP', 'Palavras-chave', 'Situação', ''], $.map(d.familias, function (f) {
            return '<tr><td><b>' + esc(f.familia) + '</b></td><td>' + esc(f.caminho_eap) + '</td><td class="tz-sub">' + esc(f.palavras || '') + '</td><td>' + badge(Number(f.ativo) ? 'Ativa' : 'Inativa', Number(f.ativo) ? 'green' : '') + '</td><td>' + (ed ? btn('data-fam="' + f.id + '"', 'Editar') : '') + (can('excluir') ? btn('data-famdel="' + f.id + '"', '✕', 'sm danger') : '') + '</td></tr>';
        }), 'Nenhuma família mapeada.') + '</div>';
        return h;
    }
    $(document).on('click', '[data-fam]', function () {
        var id = Number($(this).data('fam')), f = id ? sel1(S.d.familias, id) : {};
        formModal(id ? 'Editar família SINAPI' : 'Nova família SINAPI', [{n: 'familia', l: 'Família SINAPI', c: 'half', max: 60}, {n: 'caminho_eap', l: 'Item da EAP (nome da etapa/pacote)', c: 'half', max: 200}, {n: 'palavras', l: 'Palavras-chave (separadas por espaço, sem acento)', c: 'full', max: 300}, {n: 'inativo', l: 'Situação', c: 'full', t: 'check', txt: 'Inativa'}],
            f.id ? $.extend({}, f, {inativo: Number(f.ativo) ? 0 : 1}) : {}, function (d) { if (id) d.id = id; return req('POST', UI.eu(S.id, '/sinapi-familias'), d); }, {aviso: 'A sugestão procura a família pelo nome dos itens superiores do serviço na EAP.'});
    });
    $(document).on('click', '[data-famdel]', function () { var id = $(this).data('famdel'); confirmar('Excluir família?', 'O mapa deixa de sugerir composições para este caminho.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', UI.eu(S.id, '/sinapi-familias/' + id))); }); });
    $(document).on('click', '[data-sug]', function () {
        var n = sel1(S.d.eap, $(this).data('sug'));
        req('POST', ou('/sinapi-sugestao'), {eap_id: n.id}).then(function (r) {
            var corpo = '<div class="tz-alert">' + esc(r.aviso) + '</div><div class="tz-sub" style="margin-bottom:8px">Serviço: <b>' + esc(n.codigo + ' ' + n.nome) + '</b> (' + esc(n.und || 'sem unidade') + ') · família: <b>' + esc(r.familia || 'não mapeada') + '</b>' + (r.caminho ? ' · caminho: ' + esc(r.caminho) : '') + '</div>' +
                tabela(['Código', 'Composição SINAPI', 'Und', 'Preço', 'Compatível', ''], $.map(r.sugestoes, function (s) {
                    return '<tr><td class="tz-nw">' + esc(s.codigo) + '</td><td>' + esc(s.descricao) + '</td><td>' + esc(s.unidade) + '</td><td class="tz-nw">' + brl(s.preco) + '</td><td>' + badge(s.unidade_ok ? 'Unidade confere' : 'Unidade diverge', s.unidade_ok ? 'green' : 'red') + '</td><td>' + (s.unidade_ok ? btn('data-sugusar="' + n.id + '|' + esc(s.codigo) + '"', 'Confirmar uso', 'sm primary') : '') + '</td></tr>';
                }), 'Nenhuma composição compatível encontrada. Busque manualmente em “Definir preço”.');
            modal('Sugestões SINAPI — ' + n.codigo, corpo, {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}, {t: 'Definir preço próprio', cls: 'primary', fn: function (m) { m.close(); $('[data-preco="' + n.id + '"]').first().trigger('click'); }}]});
        }, erro);
    });
    $(document).on('click', '[data-sugusar]', function () {
        var p = String($(this).data('sugusar')).split('|'), n = sel1(S.d.eap, p[0]), i = n.item || {}, $m = $(this).closest('.tz-modal-bg');
        confirmar('Confirmação técnica', 'Confirmo que a composição SINAPI ' + p[1] + ' (' + ((S.d.orcamento.competencia || '') + '/' + S.d.orcamento.uf) + ') é adequada ao serviço ' + n.codigo + ' ' + n.nome + '. O preço atual do item será substituído.', 'Confirmar e usar').then(function (s) {
            if (!s) return; $m.remove();
            agir(req('POST', ou('/itens'), {eap_id: n.id, fonte: 'SINAPI', sinapi_codigo: p[1], bdi_pct: i.bdi_pct === null || i.bdi_pct === undefined ? '' : i.bdi_pct}));
        });
    });

    /* ================================================================== EAP x Local */
    function localNome(l) {
        if (l.tipo_local === 'PAVIMENTOS') return nomeEst(l.pav_ini_id) + (l.pav_fim_id && l.pav_fim_id != l.pav_ini_id ? ' a ' + nomeEst(l.pav_fim_id) : '');
        if (l.tipo_local === 'TIPOLOGIA') { var t = sel1(S.d.tipologias, l.tipologia_id); return t ? t.codigo : ''; }
        if (l.tipo_local === 'UNIDADES') return $.map(l.unidades || [], function (u) { return (sel1(S.d.unidades, u) || {}).numero || u; }).join(', ');
        return l.estrutura_id ? nomeEst(l.estrutura_id) : 'Todas';
    }
    function tLocal() {
        var ed = can('estruturar'), tipos = $.map(C.locais, function (n, k) { return k; });
        var h = sec('Matriz EAP × Local', '') + tabela(['Serviço'].concat($.map(tipos, function (k) { return esc(C.locais[k]); })).concat(['']), $.map(servicos(), function (n) {
            var cel = $.map(tipos, function (t) {
                var ls = $.grep(S.d.locais, function (l) { return l.eap_id == n.id && l.tipo_local === t; });
                return '<td>' + $.map(ls, function (l) { return '<div class="ne-cel">' + esc(localNome(l)) + ' <span class="tz-sub">' + (l.cobertura === 'PARCIAL' ? 'parcial' : 'integral') + '</span>' + (ed ? ' <a href="#" data-neloced="' + l.id + '" title="Editar">✎</a> <a href="#" data-nelocdel="' + l.id + '" title="Excluir">✕</a>' : '') + '</div>'; }).join('') + (ed ? '<a href="#" class="ne-mais" data-neloc="' + n.id + ':' + t + '">+</a>' : '') + '</td>';
            }).join('');
            return '<tr><td class="tz-nw"><b>' + esc(n.codigo) + '</b> ' + esc(n.nome) + '</td>' + cel + '<td></td></tr>';
        }), 'Nenhum serviço na EAP.');
        return h + '<div class="tz-sub" style="margin-top:8px">O serviço aparece uma única vez na EAP e é vinculado aos locais por esta matriz. Itens dentro de uma obra, bloco, pavimento, unidade ou área comum da EAP já têm vínculo físico implícito.</div>';
    }
    function formLocal(l, eapId, tipo) {
        var est = function (tipos) { return $.map(S.d.estrutura, function (e) { return tipos.indexOf(e.tipo) >= 0 ? {id: e.id, nome: e.nome} : null; }); };
        var pavs = $.map(S.d.estrutura, function (e) { if (e.tipo !== 'PAVIMENTO') return null; var b = e.pai_id ? sel1(S.d.estrutura, e.pai_id) : null; return {id: e.id, nome: (b ? b.nome + ' › ' : '') + e.nome}; });
        var campos = [{n: 'eap_id', l: 'Serviço', c: 'full', t: 'select', o: opcoesServ(), vazio: false}, {n: 'tipo_local', l: 'Tipo de local', c: 'half', t: 'select', o: UI.tiposO(C.locais), vazio: false}, {n: 'cobertura', l: 'Cobertura', c: 'half', t: 'select', o: UI.tiposO(C.coberturas), vazio: false},
            {n: 'e_OBRA', l: 'Obra', c: 'full', t: 'select', o: est(['OBRA'])}, {n: 'e_BLOCO', l: 'Bloco', c: 'full', t: 'select', o: est(['BLOCO'])}, {n: 'e_GARAGEM', l: 'Garagem (opcional)', c: 'full', t: 'select', o: est(['GARAGEM'])}, {n: 'e_AREAS_COMUNS', l: 'Área comum (opcional)', c: 'full', t: 'select', o: est(['AREA_COMUM'])}, {n: 'e_INFRA', l: 'Infraestrutura externa (opcional)', c: 'full', t: 'select', o: est(['INFRA'])},
            {n: 'pav_ini_id', l: 'Pavimento inicial', c: 'half', t: 'select', o: pavs}, {n: 'pav_fim_id', l: 'Pavimento final', c: 'half', t: 'select', o: pavs}, {n: 'tipologia_id', l: 'Tipologia', c: 'full', t: 'select', o: $.map(S.d.tipologias, function (t) { return {id: t.id, nome: t.codigo + ' — ' + t.descricao}; })},
            {n: 'unidades_txt', l: 'Unidades físicas (números separados por vírgula)', c: 'full', ph: '101, 102, 103'}, {n: 'observacao', l: 'Observação', c: 'full', max: 200}];
        var v = l ? $.extend({}, l, {unidades_txt: $.map(l.unidades || [], function (u) { return (sel1(S.d.unidades, u) || {}).numero || u; }).join(', '), ['e_' + l.tipo_local]: l.estrutura_id}) : {eap_id: eapId, tipo_local: tipo || 'OBRA', cobertura: 'INTEGRAL'};
        var m = formModal(l ? 'Editar vínculo de local' : 'Vincular serviço a um local', campos, v, function (d) {
            var t = d.tipo_local; d.estrutura_id = d['e_' + t] || '';
            var nums = String(d.unidades_txt || '').split(/[,;\s]+/).filter(Boolean), ids = [], falt = [];
            $.each(nums, function (i, x) { var u = $.grep(S.d.unidades, function (y) { return String(y.numero) === x; })[0]; if (u) ids.push(u.id); else falt.push(x); });
            if (t === 'UNIDADES' && falt.length) return $.Deferred().reject({responseJSON: {erros: ['Unidade(s) inexistente(s): ' + falt.join(', ')]}}).promise();
            d.unidades = ids; if (l) d.id = l.id; return req('POST', ou('/locais'), d);
        }, {aviso: 'Escolha o tipo de local; só os campos correspondentes são usados.'});
        function sync() {
            var t = m.$el.find('[name=tipo_local]').val(), mostrar = {};
            $.each(['OBRA', 'BLOCO', 'GARAGEM', 'AREAS_COMUNS', 'INFRA'], function (i, k) { mostrar['e_' + k] = t === k; });
            mostrar.pav_ini_id = mostrar.pav_fim_id = t === 'PAVIMENTOS'; mostrar.tipologia_id = t === 'TIPOLOGIA'; mostrar.unidades_txt = t === 'UNIDADES';
            $.each(mostrar, function (k, v) { m.$el.find('[name=' + k + ']').closest('.tz-f').toggle(!!v); });
        }
        m.$el.find('[name=tipo_local]').on('change', sync); sync();
    }
    $(document).on('click', '[data-neloc]', function (e) { e.preventDefault(); var p = String($(this).data('neloc')).split(':'); formLocal(null, p[0], p[1]); });
    $(document).on('click', '[data-neloced]', function (e) { e.preventDefault(); formLocal(sel1(S.d.locais, $(this).data('neloced'))); });
    $(document).on('click', '[data-nelocdel]', function (e) { e.preventDefault(); var id = $(this).data('nelocdel'); confirmar('Excluir vínculo de local?', 'Não é permitido se algum quantitativo usa este local.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', ou('/locais/' + id))); }); });

    /* ================================================================== Validacoes */
    function tValidacao() {
        var v = S.d.validacoes || [], r = S.d.validacao_resumo || {bloqueadores: 0, informativas: 0, proxima: null}, f = S.vFiltro;
        var lista = $.grep(v, function (x) { return f === 'todas' || (f === 'bloq' ? x.severidade === 'BLOQUEADOR' : x.severidade !== 'BLOQUEADOR'); });
        return '<div class="tz-mini" style="margin-bottom:10px"><div><span>Bloqueadoras</span><b>' + r.bloqueadores + '</b></div><div><span>Informativas</span><b>' + r.informativas + '</b></div></div>' +
            (r.proxima ? '<div class="tz-alert"><b>Próxima ação:</b> ' + esc(r.proxima) + '</div>' : '<div class="tz-alert" style="border-color:#12815b">Nenhuma pendência bloqueadora na EAP e nos quantitativos.</div>') +
            '<div class="tz-chips">' + $.map([['todas', 'Todas'], ['bloq', 'Bloqueadoras'], ['info', 'Informativas']], function (x) { return '<button type="button" class="tz-chip' + (f === x[0] ? ' active' : '') + '" data-vfil="' + x[0] + '">' + x[1] + '</button>'; }).join('') + '</div>' +
            tabela(['Severidade', 'Item', 'Problema', 'Ação', ''], $.map(lista, function (x) {
                return '<tr><td>' + badge(x.severidade === 'BLOQUEADOR' ? 'Bloqueador' : 'Informativa', x.severidade === 'BLOQUEADOR' ? 'red' : 'orange') + '</td><td>' + esc(x.item) + '</td><td>' + esc(x.problema) + '</td><td class="tz-sub">' + esc(x.acao) + '</td><td>' + btn('data-vir="' + x.aba + ':' + (x.eap_id || '') + '"', 'Corrigir') + '</td></tr>';
            }), 'Nenhuma pendência.') + '<div class="tz-sub" style="margin-top:8px">Enquanto houver bloqueador, o orçamento não pode ser submetido nem ter a linha de base congelada.</div>';
    }
    $(document).on('click', '[data-vfil]', function () { S.vFiltro = $(this).data('vfil'); UI.refaz(); });
    $(document).on('click', '[data-vir]', function () { var p = String($(this).data('vir')).split(':'); if (p[1]) S.eapSel = Number(p[1]); if (p[0] === 'local') { S.sub.eap = 'locais'; p[0] = 'eap'; } else if (p[0] === 'eap') { S.sub.eap = 'estrutura'; } else if (p[0] === 'precos') { S.sub.precos = 'servicos'; } S.tab = p[0]; $('.tz-tab[data-tab=' + p[0] + ']').trigger('click'); });

    UI.abas.eap = tEapAba; UI.abas.quant = tQuant; UI.abas.sinapi = tSinapi; UI.abas.validacao = tValidacao;
};
