/* Financeiro > Contas a Pagar: parcelas a pagar por empreendimento, baixas totais/parciais/múltiplas, estornos, captura do que o legado
 * já baixou, conferência e recuperação de baixa interrompida. Tudo via jQuery/AJAX, mensagens e processamento em SweetAlert.
 * A baixa efetiva só aparece com FIN_BAIXA_EFETIVA ligada; o financeiro (fluxo) continua dono da movimentação bancária e da conciliação. */
(function ($) {
    'use strict';
    var C = window.FPG;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var P = C.permissoes || {}, SIT = C.cfg.situacoes || {}, ORIG = C.cfg.origens || {};
    var S = {emp: null, bancos: [], lista: null, sel: {}, ocupado: false, chave: null, timer: null};

    /* ------------------------------------------------------------------ utilidades */
    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function dec(n) { return (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function brl(n) { return n === null || n === undefined || n === '' ? '—' : 'R$ ' + dec(n); }
    function fmtData(d) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? m[3] + '/' + m[2] + '/' + m[1] : '—'; }
    function badge(t, cor) { return '<span class="tz-badge ' + (cor || '') + '">' + esc(t) + '</span>'; }
    function corSit(s) { return {ABERTA: 'orange', PARCIAL: 'blue', QUITADA: 'green', CANCELADA: ''}[s] || ''; }
    function btn(attr, txt, cls, ic) { return '<button type="button" class="tz-btn ' + (cls || 'sm') + '" ' + attr + '>' + (ic ? '<i class="fas ' + ic + '"></i> ' : '') + txt + '</button>'; }
    function hoje() { var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function num(v) { var n = parseFloat(String(v).replace(',', '.')); return isNaN(n) ? 0 : n; }
    function centavos(n) { return Math.round(num(n) * 100); }
    function novaChave() { return 'W' + Date.now().toString(36) + Math.random().toString(36).slice(2, 8); }

    /* ------------------------------------------------------------------ AJAX + SweetAlert */
    function errosDe(xhr) {
        var j = xhr.responseJSON || {};
        if (j.erros) return j.erros;
        if (j.errors) { var l = []; $.each(j.errors, function (k, v) { l = l.concat(v); }); return l; }
        if (xhr.status === 403) return ['Você não tem permissão para esta ação.'];
        if (xhr.status === 419) return ['Sua sessão expirou. Recarregue a página e tente novamente.'];
        if (xhr.status === 429) return ['Muitas requisições. Aguarde alguns segundos.'];
        return ['Não foi possível concluir a operação. Tente novamente.'];
    }
    function erro(xhr, depois) {
        var l = $.isArray(xhr) ? xhr : errosDe(xhr);
        var html = l.length > 1 ? '<div style="text-align:left"><b>' + esc(l[0]) + '</b><ul style="margin:8px 0 0 18px">' + l.slice(1).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' : esc(l[0]);
        return Swal.fire({title: 'Atenção', html: html, type: 'error', icon: 'error', confirmButtonText: 'Entendi'}).then(function () { if (depois) depois(); });
    }
    function ok(msg, html, alerta) {   // alerta: o servidor concluiu, mas deixou itens com falha ou para conferência manual
        var t = alerta ? 'warning' : 'success';
        if (html) return Swal.fire({title: alerta ? 'Concluído com pendências' : 'Concluído', html: '<div class="fpg-sw">' + html + '</div>', type: t, icon: t, confirmButtonText: 'Fechar', customClass: 'fpg-pop'});
        return Swal.fire({title: 'Sucesso', text: msg || 'Registrado.', type: 'success', icon: 'success', timer: 1800, showConfirmButton: false});
    }
    function processando(txt) {
        Swal.fire({title: txt || 'Processando…', text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
            onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
    }
    function post(url, dados) {
        return $.ajax({url: url, type: 'POST', dataType: 'json', headers: {'X-CSRF-TOKEN': token}, data: dados});
    }
    /** Depois de gravar, atualiza só a contagem de obrigações no seletor, sem trocar a seleção nem recarregar a lista. */
    function atualizarRotulos() {
        return post(C.urls.dados).then(function (r) {
            (r.empreendimentos || []).forEach(function (e) { $('#fpgEmp option[value="' + e.id + '"]').text((e.codigo ? e.codigo + ' - ' : '') + e.nome + ' (' + e.obrigacoes + ' obrigações)'); });
            if ($.fn.chosen) { $('#fpgEmp').trigger('chosen:updated'); }
        });
    }
    /** Ação que grava: mostra "Processando", trata o erro e recarrega a lista. depois(r) devolve o HTML do resumo (opcional). */
    function executar(url, dados, txt, resumo) {
        if (S.ocupado) return $.Deferred().reject().promise();
        S.ocupado = true;
        processando(txt);
        return post(url, dados).then(function (r) {
            S.ocupado = false;
            return carregarLista(true).then(function () { atualizarRotulos(); return ok(r && r.message, resumo ? resumo(r) : null, !!(r && ((r.falhas && r.falhas.length) || (r.manuais && r.manuais.length)))); });
        }, function (xhr) { S.ocupado = false; return erro(xhr, function () { carregarLista(true); }); });
    }

    /* ------------------------------------------------------------------ cabeçalho: empreendimentos, avisos e ações */
    function aviso() {
        var h = '', l = S.lista;
        if (!C.cfg.baixa_efetiva) {
            h += '<div class="a">Baixa efetiva <b>desligada</b>: as baixas continuam sendo feitas no financeiro legado. Use "Capturar baixas do legado" para trazê-las para cá; nada é escrito no fluxo por esta tela.</div>';
        }
        if (l && l.instalada === false) { h += '<div class="a erro">' + esc(l.message || 'O Contas a Pagar ainda não foi instalado nesta base (migration pendente).') + '</div>'; }
        $('#fpgAviso').html(h);
    }
    function acoes() {
        var h = '', tem = S.emp && S.lista && S.lista.instalada !== false;
        if (P.fin_pagar_sync && tem) h += btn('data-a="sinc"', 'Sincronizar obrigações', 'sm', 'fa-sync') + btn('data-a="capt"', 'Capturar baixas do legado', 'sm', 'fa-download');
        if (P.fin_pagar_ver && tem) h += btn('data-a="conf"', 'Conferir', 'sm', 'fa-check-double');
        if (P.fin_pagar_recuperar && tem && C.cfg.baixa_efetiva) h += btn('data-a="rec"', 'Recuperar baixa interrompida', 'sm', 'fa-life-ring');
        if (P.fin_pagar_baixar && tem && C.cfg.baixa_efetiva) h += btn('data-a="baixar" id="fpgBaixar"', 'Baixar selecionadas (' + Object.keys(S.sel).length + ')', 'sm primary', 'fa-money-check-alt');
        $('#fpgAcoes').html(h);
    }
    function carregarDados() {
        return post(C.urls.dados).then(function (r) {
            S.bancos = r.bancos || [];
            var h = '<option value="">Selecione…</option>' + (r.empreendimentos || []).map(function (e) { return '<option value="' + e.id + '">' + esc((e.codigo ? e.codigo + ' - ' : '') + e.nome) + ' (' + e.obrigacoes + ' obrigações)</option>'; }).join('');
            $('#fpgEmp').html(h);
            var ativos = (r.empreendimentos || []).filter(function (e) { return e.obrigacoes > 0; });
            var ini = ativos.length === 1 ? ativos[0].id : ((r.empreendimentos || []).length === 1 ? r.empreendimentos[0].id : '');
            if (ini) $('#fpgEmp').val(ini);
            if ($.fn.chosen) {   // o layout pode já ter iniciado o Chosen neste select: então só atualiza a lista exibida
                var $s = $('#fpgEmp');
                if ($s.data('chosen')) { $s.trigger('chosen:updated'); } else { $s.chosen({search_contains: true, width: '100%', no_results_text: 'Nada encontrado para'}); }
            }
            if (ini) { S.emp = ini; carregarLista(); }
        }, function (xhr) { erro(xhr); });
    }

    /* ------------------------------------------------------------------ lista */
    function filtros() { return {emp_id: S.emp, situacao: $('#fpgSituacao').val(), origem: $('#fpgOrigem').val(), de: $('#fpgDe').val(), ate: $('#fpgAte').val(), q: $.trim($('#fpgBusca').val())}; }
    function carregarLista(silencioso) {
        if (!S.emp) return $.Deferred().resolve().promise();
        if (!silencioso) $('#fpgTabela').html('<div class="fpg-vazio"><i class="fas fa-spinner fa-spin"></i> Carregando…</div>');
        return post(C.urls.lista, filtros()).then(function (r) {
            S.lista = r; S.sel = {};
            aviso(); acoes(); renderKpis(); renderLista();
        }, function (xhr) { $('#fpgTabela').html('<div class="fpg-vazio">Não foi possível carregar as parcelas.</div>'); if (!silencioso) erro(xhr); });
    }
    function renderKpis() {
        var t = (S.lista && S.lista.totais) || {};
        function k(r, v, cls) { return '<div class="tz-kpi"><div class="r">' + r + '</div><div class="v ' + (cls || '') + '">' + v + '</div></div>'; }
        $('#fpgKpis').html(k('Parcelas', t.parcelas || 0) + k('Devido', brl(t.devido)) + k('Pago', brl(t.pago)) + k('Saldo em aberto', brl(t.saldo)) + k('Vencido', brl(t.vencido), Number(t.vencido) > 0 ? 'neg' : ''));
    }
    function selecionavel(i) { return C.cfg.baixa_efetiva && P.fin_pagar_baixar && (i.situacao === 'ABERTA' || i.situacao === 'PARCIAL') && i.fluxo_n; }
    function renderLista() {
        var l = S.lista; if (!l || l.instalada === false) { $('#fpgTabela').html('<div class="fpg-vazio">Sem dados.</div>'); return; }
        if (!l.itens.length) { $('#fpgTabela').html('<div class="fpg-vazio">Nenhuma parcela a pagar para este filtro. Use "Sincronizar obrigações" para trazer o que Suprimentos e Projetos já lançaram.</div>'); return; }
        var cab = (C.cfg.baixa_efetiva && P.fin_pagar_baixar ? ['<input type="checkbox" id="fpgTodas">'] : []).concat(['Origem', 'Parcela', 'Fornecedor', 'Vencimento', 'Devido', 'Pago', 'Saldo', 'Situação', '']);
        var linhas = l.itens.map(function (i) {
            var c = (C.cfg.baixa_efetiva && P.fin_pagar_baixar) ? '<td>' + (selecionavel(i) ? '<input type="checkbox" class="fpg-sel" data-id="' + i.id + '">' : '') + '</td>' : '';
            return '<tr class="' + (i.vencida ? 'venc' : '') + '">' + c + '<td>' + esc(ORIG[i.origem] || i.origem) + '</td><td class="tit"><b>' + esc(i.origem_chave) + '</b><br><small>' + esc(i.descricao || i.obrigacao || '') + '</small></td><td>' + esc(i.fornecedor || '—') +
                '</td><td>' + fmtData(i.vencimento) + '</td><td class="num">' + brl(i.valor_devido) + '</td><td class="num">' + brl(i.total_pago) + '</td><td class="num"><b>' + brl(i.saldo) + '</b></td><td>' + badge(SIT[i.situacao] || i.situacao, corSit(i.situacao)) +
                '</td><td>' + btn('data-a="det" data-id="' + i.id + '"', 'Detalhe', 'sm', 'fa-search') + '</td></tr>';
        });
        var html = '<div class="tz-tw"><table class="tz-tbl fpg-tbl"><thead><tr>' + cab.map(function (x) { return '<th>' + x + '</th>'; }).join('') + '</tr></thead><tbody>' + linhas.join('') + '</tbody></table></div>';
        if (l.limite) html += '<p style="color:#7a8899;font-size:12px;margin:8px 2px">Mostrando as 500 primeiras parcelas: refine o filtro para ver as demais.</p>';
        $('#fpgTabela').html(html);
    }

    /* ------------------------------------------------------------------ detalhe da parcela */
    function detalhe(id) {
        processando('Carregando…');
        post(C.urls.detalhe, {emp_id: S.emp, parcela_id: id}).then(function (r) {
            var p = r.parcela, fl = r.fluxo || {};
            var h = '<div class="fpg-sw"><div class="kv">' +
                kv('Origem', esc((ORIG[p.o_tipo] || p.o_tipo) + ' #' + p.o_id)) + kv('Parcela', esc(p.origem_chave)) + kv('Vencimento', fmtData(p.vencimento)) + kv('Situação', esc(SIT[p.situacao] || p.situacao)) +
                kv('Valor original', brl(p.valor_original)) + kv('Valor devido', brl(p.valor_devido)) + kv('Principal quitado', brl(p.valor_quitado)) + kv('Total pago', brl(p.total_pago)) + kv('Saldo', brl(p.saldo)) +
                kv('Título no financeiro', p.fluxo_n ? '#' + p.fluxo_n : '—') + '</div>';
            h += '<b>Baixas</b><table><thead><tr><th>Baixa</th><th>Data</th><th>Tipo</th><th class="num">Principal</th><th class="num">Correção</th><th class="num">Juros</th><th class="num">Multa</th><th class="num">Desconto</th><th class="num">Total</th><th>Título pago</th><th></th></tr></thead><tbody>';
            if (!r.baixas.length) h += '<tr><td colspan="11" style="text-align:center;color:#7a8899">Nenhuma baixa registrada.</td></tr>';
            r.baixas.forEach(function (b) {
                var f = fl[b.fluxo_n_pago] || {}; var ativo = Number(b.ativo) === 1;
                var pode = ativo && b.tipo === 'BAIXA' && b.baixa_origem === 'MANUAL' && b.modo === 'EFETIVA' && b.baixa_situacao === 'CONFIRMADA' && P.fin_pagar_estornar && C.cfg.baixa_efetiva;
                h += '<tr><td>' + b.baixa_id + '<br><small>' + esc(b.baixa_origem === 'LEGADO_FLUXO' ? 'capturada do legado' : (b.modo === 'EFETIVA' ? 'efetiva' : b.modo)) + '</small></td><td>' + fmtData(b.data_pagamento) + '</td><td>' + esc(b.tipo) + (ativo ? '' : ' <small>(inativa)</small>') +
                    '</td><td class="num">' + brl(b.principal) + '</td><td class="num">' + brl(b.correcao) + '</td><td class="num">' + brl(b.juros) + '</td><td class="num">' + brl(b.multa) + '</td><td class="num">' + brl(b.desconto) + '</td><td class="num"><b>' + brl(b.valor_total) +
                    '</b></td><td>#' + (b.fluxo_n_pago || '—') + (f.DataConc ? '<br><small>conciliado ' + fmtData(f.DataConc) + '</small>' : '') + '</td><td>' + (pode ? btn('data-a="est" data-b="' + b.baixa_id + '"', 'Estornar', 'sm', 'fa-undo') : '') + '</td></tr>';
            });
            h += '</tbody></table></div>';
            Swal.fire({title: 'Parcela ' + esc(p.origem_chave), html: h, showConfirmButton: true, confirmButtonText: 'Fechar', customClass: 'fpg-pop', width: 860});
        }, function (xhr) { erro(xhr); });
    }
    function kv(k, v) { return '<div><div class="k">' + esc(k) + '</div><div class="v">' + v + '</div></div>'; }

    /* ------------------------------------------------------------------ baixar selecionadas */
    function baixar() {
        var ids = Object.keys(S.sel);
        if (!ids.length) { return erro(['Marque ao menos uma parcela para baixar.']); }
        if (!S.chave) S.chave = novaChave();   // a mesma chave vale enquanto a baixa não conclui: repetir não grava duas vezes
        var itens = S.lista.itens.filter(function (i) { return S.sel[i.id]; });
        var bancos = '<option value="">Selecione…</option>' + S.bancos.map(function (b) { return '<option value="' + b.cod + '">' + esc(b.nome) + '</option>'; }).join('');
        var h = '<div class="fpg-sw"><div class="lin"><label>Data do pagamento<input type="date" class="f" id="fpgData" value="' + hoje() + '"></label><label>Conta bancária<select class="f" id="fpgBanco">' + bancos + '</select></label></div>' +
            '<table><thead><tr><th>Parcela</th><th class="num">Saldo</th><th class="num">Principal</th><th class="num">Correção</th><th class="num">Juros</th><th class="num">Multa</th><th class="num">Desconto</th><th class="num">Total</th></tr></thead><tbody>' +
            itens.map(function (i) {
                return '<tr data-id="' + i.id + '"><td>' + esc(i.origem_chave) + '</td><td class="num">' + brl(i.saldo) + '</td>' +
                    ['principal', 'correcao', 'juros', 'multa', 'desconto'].map(function (c) { return '<td class="num"><input class="f v" data-c="' + c + '" value="' + (c === 'principal' ? i.saldo : '0.00') + '"></td>'; }).join('') + '<td class="num t">—</td></tr>';
            }).join('') + '</tbody></table><div class="tot">Total da baixa: <span id="fpgTotal">R$ 0,00</span></div>' +
            '<label style="display:block;font-size:11px;font-weight:700;color:#5b6b7d">Observação<textarea class="f" id="fpgObs" maxlength="500"></textarea></label></div>';
        Swal.fire({title: 'Baixar ' + itens.length + ' parcela(s)', html: h, showCancelButton: true, confirmButtonText: 'Confirmar baixa', cancelButtonText: 'Cancelar', customClass: 'fpg-pop', width: 860,
            onOpen: totalizar, didOpen: totalizar,
            preConfirm: function () {
                var d = $('#fpgData').val(), b = $('#fpgBanco').val();
                if (!d) { Swal.showValidationMessage('Informe a data do pagamento.'); return false; }
                if (!b) { Swal.showValidationMessage('Escolha a conta bancária.'); return false; }
                var its = [];
                $('.fpg-sw tbody tr[data-id]').each(function () {
                    var tr = $(this), it = {parcela_id: tr.data('id')};
                    tr.find('input.v').each(function () { it[$(this).data('c')] = num($(this).val()).toFixed(2); });
                    its.push(it);
                });
                for (var k = 0; k < its.length; k++) { if (num(its[k].principal) <= 0) { Swal.showValidationMessage('Informe o principal de cada parcela (maior que zero).'); return false; } }
                return {emp_id: S.emp, chave: S.chave, data_pagamento: d, conta_banco: b, observacao: $('#fpgObs').val(), itens: its};
            }
        }).then(function (res) {
            if (!res || !res.value) { S.chave = null; return; }
            var total = 0; res.value.itens.forEach(function (i) { total += centavos(i.principal) + centavos(i.correcao) + centavos(i.juros) + centavos(i.multa) - centavos(i.desconto); });
            Swal.fire({title: 'Confirmar a baixa?', html: 'Será gravada a baixa de <b>R$ ' + dec(total / 100) + '</b> em ' + res.value.itens.length + ' parcela(s), com saída no financeiro em ' + fmtData(res.value.data_pagamento) + '.', type: 'question', icon: 'question',
                showCancelButton: true, confirmButtonText: 'Sim, baixar', cancelButtonText: 'Voltar'}).then(function (c) {
                if (!c || !c.value) return;
                executar(C.urls.baixar, res.value, 'Registrando a baixa…').then(function () { S.chave = null; });
            });
        });
    }
    function totalizar() {
        function calc() {
            var geral = 0;
            $('.fpg-sw tbody tr[data-id]').each(function () {
                var tr = $(this), v = function (c) { return centavos(tr.find('input[data-c="' + c + '"]').val()); };
                var t = v('principal') + v('correcao') + v('juros') + v('multa') - v('desconto');
                tr.find('td.t').text('R$ ' + dec(t / 100)); geral += t;
            });
            $('#fpgTotal').text('R$ ' + dec(geral / 100));
        }
        $(document).off('input.fpg', '.fpg-sw input.v').on('input.fpg', '.fpg-sw input.v', calc); calc();
    }

    /* ------------------------------------------------------------------ estorno, sincronização, captura, conferência, recuperação */
    function estornar(baixaId) {
        Swal.fire({title: 'Estornar a baixa ' + baixaId + '?', html: 'O título volta ao estado anterior no financeiro e a parcela volta ao saldo de antes. A baixa e o estorno continuam no histórico.<br><br>' +
            '<textarea id="fpgJust" class="swal2-textarea" maxlength="500" placeholder="Justificativa (mínimo de 5 caracteres)"></textarea>', showCancelButton: true, confirmButtonText: 'Estornar', cancelButtonText: 'Voltar',
            preConfirm: function () { var j = $.trim($('#fpgJust').val()); if (j.length < 5) { Swal.showValidationMessage('Informe a justificativa do estorno (mínimo de 5 caracteres).'); return false; } return j; }
        }).then(function (r) {
            if (!r || !r.value) return;
            executar(C.urls.estornar, {emp_id: S.emp, baixa_id: baixaId, justificativa: r.value}, 'Estornando a baixa…');
        });
    }
    function lista(itens, f) { return itens && itens.length ? '<ul style="margin:6px 0 0 18px">' + itens.map(function (x) { return '<li>' + esc(f(x)) + '</li>'; }).join('') + '</ul>' : ''; }
    function sincronizar() {
        Swal.fire({title: 'Sincronizar obrigações?', text: 'Traz para o Contas a Pagar as parcelas que Suprimentos e Projetos já lançaram no financeiro. Não altera o fluxo nem as origens.', type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Sincronizar', cancelButtonText: 'Voltar'})
            .then(function (c) { if (c && c.value) executar(C.urls.sincronizar, {emp_id: S.emp}, 'Sincronizando…', function (r) { return esc(r.message) + lista(r.falhas, function (x) { return x.chave + ': ' + x.motivo; }); }); });
    }
    function capturar() {
        Swal.fire({title: 'Capturar baixas do legado?', text: 'Registra aqui os títulos que o financeiro legado já baixou. Não escreve no fluxo. Títulos divididos pelo legado não são capturados sozinhos.', type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Capturar', cancelButtonText: 'Voltar'})
            .then(function (c) { if (c && c.value) executar(C.urls.capturar, {emp_id: S.emp}, 'Capturando…', function (r) {
                return esc(r.message) + lista(r.divergentes, function (x) { return x.motivo; }) + lista(r.falhas, function (x) { return 'Parcela ' + x.parcela_id + ': ' + x.motivo; });
            }); });
    }
    function recuperar() {
        Swal.fire({title: 'Recuperar baixa interrompida?', text: 'Confere cada baixa PENDENTE com o plano gravado e devolve o financeiro ao estado anterior. O que não bater com o plano não é tocado.', type: 'warning', icon: 'warning', showCancelButton: true, confirmButtonText: 'Recuperar', cancelButtonText: 'Voltar'})
            .then(function (c) { if (c && c.value) executar(C.urls.recuperar, {emp_id: S.emp}, 'Recuperando…', function (r) { return esc(r.message) + lista(r.manuais, function (x) { return 'Baixa ' + x.baixa_id + ': ' + x.motivo; }); }); });
    }
    function conferir() {
        processando('Conferindo…');
        post(C.urls.conferir, {emp_id: S.emp}).then(function (r) {
            var c = r.conciliacao || {};
            var h = '<div class="fpg-sw"><p>' + (r.ok ? '<b class="pos">Nenhum erro.</b>' : '<b class="neg">Há divergências que precisam de conferência.</b>') + ' ' + r.parcelas + ' parcela(s) conferida(s); ' + (c.conciliadas || 0) + ' baixa(s) conciliada(s) e ' + (c.a_conciliar || 0) + ' a conciliar.</p>' +
                (r.divergencias.length ? '<table><thead><tr><th>Gravidade</th><th>Tipo</th><th>Detalhe</th></tr></thead><tbody>' + r.divergencias.map(function (d) { return '<tr><td>' + esc(d.gravidade) + '</td><td>' + esc(d.tipo) + '</td><td>' + esc(d.detalhe) + '</td></tr>'; }).join('') + '</tbody></table>' : '<p>Sem divergências.</p>') + '</div>';
            Swal.fire({title: 'Conferência do Contas a Pagar', html: h, type: r.ok ? 'success' : 'warning', icon: r.ok ? 'success' : 'warning', confirmButtonText: 'Fechar', customClass: 'fpg-pop', width: 860});
        }, function (xhr) { erro(xhr); });
    }

    /* ------------------------------------------------------------------ eventos */
    function trocouEmp() { S.emp = $('#fpgEmp').val() || null; S.lista = null; if (S.emp) carregarLista(); else { $('#fpgTabela').html('<div class="fpg-vazio">Escolha o empreendimento.</div>'); $('#fpgAcoes,#fpgKpis').empty(); } }
    $(function () {
        $('#fpgEmp').on('change', trocouEmp);
        $('#fpgSituacao,#fpgOrigem,#fpgDe,#fpgAte').on('change', function () { carregarLista(); });
        $('#fpgBusca').on('input', function () { clearTimeout(S.timer); S.timer = setTimeout(function () { carregarLista(true); }, 350); });
        $('#fpgLimpar').on('click', function () { $('#fpgSituacao,#fpgOrigem,#fpgDe,#fpgAte,#fpgBusca').val(''); carregarLista(); });
        $('#fpg').on('click', '[data-a]', function () {
            var a = $(this).data('a');
            if (a === 'sinc') sincronizar(); else if (a === 'capt') capturar(); else if (a === 'conf') conferir(); else if (a === 'rec') recuperar(); else if (a === 'baixar') baixar(); else if (a === 'det') detalhe($(this).data('id'));
        });
        $('#fpg').on('change', '.fpg-sel', function () { var id = $(this).data('id'); if (this.checked) S.sel[id] = 1; else delete S.sel[id]; acoes(); });
        $('#fpg').on('change', '#fpgTodas', function () { var on = this.checked; S.sel = {}; $('.fpg-sel').each(function () { this.checked = on; if (on) S.sel[$(this).data('id')] = 1; }); acoes(); });
        $(document).on('click', '.swal2-container [data-a="est"]', function () { var b = $(this).data('b'); Swal.close(); estornar(b); });
        carregarDados();
    });
})(jQuery);
