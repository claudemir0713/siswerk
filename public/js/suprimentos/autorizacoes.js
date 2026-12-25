/* Autorizações de pagamento (sistema): lista leve por AJAX com filtros, detalhe em modal com abas, decisão com senha. */
(function ($) {
    'use strict';
    var C = window.AU; if (!C) return;
    var token = $('meta[name="csrf-token"]').attr('content');
    var S = {sit: ['PENDENTE'], linhas: [], sel: {}, t: null, ocupado: false, req: 0};

    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function brl(n) { return 'R$ ' + (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function dt(d, hora) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T]?(\d{2})?:?(\d{2})?/); return m ? m[3] + '/' + m[2] + '/' + m[1] + (hora && m[4] ? ' ' + m[4] + ':' + m[5] : '') : '—'; }
    function post(url, dados) { return $.ajax({url: url, type: 'POST', dataType: 'json', data: dados || {}, headers: {'X-CSRF-TOKEN': token}}); }
    function msgErro(xhr) { var j = xhr && xhr.responseJSON || {}; return (j.erros && j.erros.join(' ')) || j.message || 'Não foi possível concluir a operação. Tente novamente.'; }
    function erro(t) { return Swal.fire({title: 'Atenção', html: esc(t), icon: 'error', type: 'error', confirmButtonText: 'Entendi'}); }
    function aguarde(t) { Swal.fire({title: t || 'Processando...', allowOutsideClick: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }}); }
    function ok(t, ms) { return Swal.fire({title: t, icon: 'success', type: 'success', timer: ms || 1500, showConfirmButton: false}); }

    // ---------------------------------------------------------------- lista
    function filtros() {
        return {sit: S.sit.join(','), q: $('#auQ').val(), de: $('#auDe').val(), ate: $('#auAte').val(), emp: $('#auEmp').val() || ''};
    }
    function carregar(silencioso) {
        var n = ++S.req;
        if (!silencioso) $('#auTab').addClass('au-carregando').css('opacity', .55);
        $.getJSON(C.dados, filtros()).done(function (r) {
            if (n !== S.req) return;
            S.linhas = r.linhas || []; S.sel = {};
            $.each(r.contagem || {}, function (k, v) { $('#auChips [data-s="' + k + '"] i').text(v); });
            desenhar(); lote();
            $('#auTot').text(S.linhas.length ? S.linhas.length + ' registro(s) · ' + brl(S.linhas.reduce(function (a, l) { return a + l.valor; }, 0)) : '');
        }).fail(function (x) { $('#auTab').html('<div class="au-vazio">' + esc(msgErro(x)) + '</div>'); })
          .always(function () { if (n === S.req) $('#auTab').css('opacity', 1); });
    }
    function badge(l) { var m = {PENDENTE: 'Pendente', APROVADA: 'Autorizada', RECUSADA: 'Recusada', VENCIDA: 'Vencida', CANCELADA: 'Cancelada'}; return '<span class="au-bd ' + l.sit + '">' + (m[l.sit] || l.sit) + '</span>'; }
    function ib(acao, id, titulo, icone, cls) { return '<button type="button" class="au-ib ' + (cls || '') + '" data-a="' + acao + '" data-id="' + id + '" title="' + esc(titulo) + '"><i class="fas ' + icone + '"></i></button>'; }
    function desenhar() {
        if (!S.linhas.length) {
            $('#auTab').html('<div class="au-vazio">' + (S.sit.length === 1 && S.sit[0] === 'PENDENTE' ? '<i class="far fa-check-circle" style="font-size:26px;color:#16a34a;display:block;margin-bottom:6px"></i>Nenhuma autorização pendente. Use os filtros acima para ver as já decididas.' : 'Nada encontrado com esses filtros.') + '</div>');
            return;
        }
        var pend = S.sit.indexOf('PENDENTE') >= 0 && C.podeDecidir;
        var h = '<table><thead><tr>' + (pend ? '<th style="width:26px"><input type="checkbox" class="au-ck" id="auTodas" title="Selecionar todas as pendentes"></th>' : '') +
            '<th>Nota</th><th>Fornecedor</th><th>Empreendimento</th><th class="d">Valor</th><th>Solicitado</th><th>Diretor</th><th>Situação</th><th></th></tr></thead><tbody>';
        S.linhas.forEach(function (l) {
            var p = l.sit === 'PENDENTE', dec = l.sit === 'APROVADA' || l.sit === 'RECUSADA';
            var dir = dec ? esc(l.dec_por || l.dest) + '<small>' + dt(l.dec_em, true) + (l.codigo ? ' · ' + esc(l.codigo) : '') + '</small>' :
                esc(l.dest) + '<small>' + (p ? 'vale até ' + dt(l.expira, true) : (l.sit === 'VENCIDA' ? 'venceu em ' + dt(l.expira, true) : esc(l.motivo || ''))) + '</small>';
            var ac = ib('det', l.id, 'Ver detalhes (DANFE, itens, pedido, orçamento)', 'fa-eye');
            if (p && C.podeDecidir) ac += ' ' + ib('ok', l.id, 'Autorizar pagamento', 'fa-check', 'ok') + ' ' + ib('no', l.id, 'Recusar', 'fa-times', 'no');
            if (p && l.via === 'PAPEL' && C.podeSolicitar) ac += ' ' + ib('assin', l.id, 'Registrar a folha assinada pelo diretor (libera o pagamento)', 'fa-file-signature', 'ok');
            if (l.sit !== 'CANCELADA') ac += ' <a class="au-ib" target="_blank" rel="noopener" title="Imprimir a autorização" href="' + C.base.replace('/autorizacoes', '') + '/' + l.emp_id + '/notas/' + l.nota_id + '/autorizacao"><i class="fas fa-print"></i></a>';
            h += '<tr data-id="' + l.id + '">' + (pend ? '<td class="c-ck">' + (p ? '<input type="checkbox" class="au-ck au-sel" value="' + l.id + '">' : '') + '</td>' : '') +
                '<td class="nf"><b>' + esc(l.rotulo || ('NF ' + l.numero)) + '</b><small>emissão ' + dt(l.emissao) + '</small></td>' +
                '<td class="forn" title="' + esc(l.fornecedor) + '"><b>' + esc(l.fornecedor) + '</b></td>' +
                '<td class="emp c-emp" title="' + esc(l.emp) + '">' + esc(l.emp) + '</td>' +
                '<td class="d val">' + brl(l.valor) + '</td>' +
                '<td class="c-sol">' + esc(l.sol_por || '—') + '<small>' + dt(l.sol_em, true) + '</small></td>' +
                '<td class="c-dir">' + dir + '</td><td>' + badge(l) + '</td><td class="ac c-ac">' + ac + '</td></tr>';
        });
        $('#auTab').html(h + '</tbody></table>');
    }
    function marcadas() { return $('#auTab .au-sel:checked').map(function () { return this.value; }).get(); }
    function lote() {
        var ids = marcadas(), tot = 0;
        ids.forEach(function (id) { S.linhas.forEach(function (l) { if (String(l.id) === id) tot += l.valor; }); });
        $('#auLote').prop('hidden', !ids.length); $('#auLoteQt').text(ids.length + (ids.length === 1 ? ' selecionada' : ' selecionadas')); $('#auLoteVl').text('· ' + brl(tot));
        $('#auTab tbody tr').each(function () { $(this).toggleClass('sel', $(this).find('.au-sel').is(':checked')); });
        var t = $('#auTodas'); if (t.length) t.prop('checked', ids.length > 0 && ids.length === $('#auTab .au-sel').length);
    }
    $(document).on('change', '#auTab .au-sel', lote);
    $(document).on('change', '#auTodas', function () { $('#auTab .au-sel').prop('checked', this.checked); lote(); });
    $(document).on('click', '#auLoteLimpa', function () { $('#auTab .au-sel, #auTodas').prop('checked', false); lote(); });

    // filtros
    $(document).on('click', '#auChips .au-chip', function () {
        var s = String($(this).data('s')), i = S.sit.indexOf(s);
        if (i >= 0) { if (S.sit.length > 1) S.sit.splice(i, 1); } else S.sit.push(s);
        $('#auChips .au-chip').each(function () { $(this).toggleClass('on', S.sit.indexOf(String($(this).data('s'))) >= 0); });
        carregar();
    });
    $(document).on('input', '#auQ', function () { clearTimeout(S.t); S.t = setTimeout(function () { carregar(true); }, 280); });
    $(document).on('change', '#auDe, #auAte, #auEmp', function () { carregar(); });
    $(document).on('click', '#auLimpar', function () { $('#auQ, #auDe, #auAte, #auEmp').val(''); S.sit = ['PENDENTE']; $('#auChips .au-chip').each(function () { $(this).toggleClass('on', $(this).data('s') === 'PENDENTE'); }); carregar(); });

    // ---------------------------------------------------------------- ações
    function linhaDe(id) { var r = null; S.linhas.forEach(function (l) { if (String(l.id) === String(id)) r = l; }); return r; }
    function pedirSenha(rec, titulo, texto, enviar) {
        return Swal.fire({
            title: titulo, icon: rec ? 'warning' : 'question', type: rec ? 'warning' : 'question', showCancelButton: true, confirmButtonText: rec ? 'Confirmar recusa' : 'Confirmar autorização', cancelButtonText: 'Cancelar',
            confirmButtonColor: rec ? '#b91c1c' : '#15803d', showLoaderOnConfirm: true, allowOutsideClick: function () { return !Swal.isLoading(); },
            html: '<div style="text-align:left;font-size:13px;color:#64748b;margin-bottom:10px">' + texto + '<br>Para confirmar que é você, digite a sua senha do sistema.</div>' +
                (rec ? '<textarea id="auMot" class="swal2-textarea" placeholder="Motivo da recusa (obrigatório)" style="margin:0 0 8px;width:100%"></textarea>' : '') +
                '<input id="auSenha" type="password" class="swal2-input" placeholder="Sua senha" autocomplete="current-password" style="margin:0;width:100%">',
            onOpen: function () { var e = document.getElementById(rec ? 'auMot' : 'auSenha'); if (e) e.focus(); }, didOpen: function () { var e = document.getElementById(rec ? 'auMot' : 'auSenha'); if (e) e.focus(); },
            preConfirm: function () {
                var mot = rec ? $('#auMot').val().trim() : '', senha = $('#auSenha').val();
                if (rec && mot.length < 5) { Swal.showValidationMessage('Informe o motivo da recusa (mínimo de 5 caracteres).'); return false; }
                if (!senha) { Swal.showValidationMessage('Digite a sua senha.'); return false; }
                return enviar(senha, mot).then(function (j) { return j; }, function (x) { Swal.showValidationMessage(msgErro(x)); return false; });
            }
        });
    }
    function decidir(id, dec) {
        var l = linhaDe(id); if (!l) return; var rec = dec === 'RECUSADA';
        pedirSenha(rec, (rec ? 'Recusar' : 'Autorizar') + ' ' + (l.rotulo || ('NF ' + l.numero)), '<b>' + esc(l.fornecedor) + '</b> · ' + brl(l.valor) + '.', function (senha, mot) {
            return post(C.base + '/' + id + '/decidir', {decisao: dec, motivo: mot, senha: senha});
        }).then(function (r) {
            if (r && r.value) { ok(rec ? 'Pagamento recusado.' : 'Pagamento autorizado. Código ' + (r.value.resultado && r.value.resultado.codigo || '') + '.', 1800); carregar(true); fecharModal(); }
        });
    }
    function decidirLote(dec) {
        var ids = marcadas(); if (!ids.length) return; var rec = dec === 'RECUSADA';
        pedirSenha(rec, (rec ? 'Recusar ' : 'Autorizar ') + ids.length + (ids.length === 1 ? ' pagamento' : ' pagamentos'), 'A mesma senha vale para todas as notas marcadas.', function (senha, mot) {
            return post(C.lote, {decisao: dec, motivo: mot, senha: senha, ids: ids});
        }).then(function (r) {
            if (!r || !r.value) return; var j = r.value;
            Swal.fire({title: j.feitas + ' de ' + ids.length + (rec ? ' recusada(s)' : ' autorizada(s)'), html: j.erros && j.erros.length ? '<div style="text-align:left;font-size:13px">Não foi possível:<br>' + j.erros.map(esc).join('<br>') + '</div>' : '', icon: j.erros && j.erros.length ? 'warning' : 'success', type: j.erros && j.erros.length ? 'warning' : 'success', confirmButtonText: 'Ok'});
            carregar(true);
        });
    }
    $(document).on('click', '[data-lote]', function () { decidirLote(String($(this).data('lote'))); });

    function mostrarLink(res, reenvio) {
        var wa = 'https://wa.me/?text=' + encodeURIComponent(res.texto);
        var info = res.email ? '<div style="margin:0 0 10px;padding:8px 12px;border-radius:10px;font-size:12.5px;text-align:left;background:' + (res.email.ok ? '#effbf3' : '#fff4f4') + '">' + esc(res.email.msg) + '</div>' : '';
        Swal.fire({
            title: reenvio ? 'Pedido reenviado' : 'Link gerado', icon: res.email && !res.email.ok ? 'warning' : 'success', type: 'success', showConfirmButton: false, showCloseButton: true, width: 560,
            html: info + '<div style="font-size:12.5px;color:#64748b;margin-bottom:8px">Para <b>' + esc(res.diretor) + '</b> · ' + res.notas.length + ' nota(s)</div>' +
                '<input id="auLink" readonly class="swal2-input" value="' + esc(res.link) + '" onclick="this.select()" style="margin:0;width:100%;font-family:Consolas,monospace;font-size:12px">' +
                '<div style="display:flex;gap:8px;justify-content:center;margin-top:12px"><button type="button" class="au-btn au-btn sec" id="auCopiar"><i class="far fa-copy"></i> Copiar link</button><a class="au-btn sec" target="_blank" rel="noopener" href="' + wa + '" style="text-decoration:none"><i class="fab fa-whatsapp"></i> WhatsApp</a></div>' +
                '<div style="font-size:11.5px;color:#7a8899;margin-top:10px">Quem tem o link consegue aprovar: envie só ao diretor. O link enviado antes deixa de valer.</div>'
        });
        $('#auCopiar').on('click', function () { var t = document.getElementById('auLink'); t.select(); var f = function () { $('#auCopiar').html('<i class="fas fa-check"></i> Copiado'); }; if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t.value).then(f); } else { try { document.execCommand('copy'); f(); } catch (e) {} } });
    }
    function reenviar(id) {
        var l = linhaDe(id); if (!l) return;
        if (l.sit === 'VENCIDA') { erro('Este pedido venceu. Para pedir de novo, abra Suprimentos e Contratos › Recebimento e notas e use "Pedir autorização ao diretor" na nota.'); return; }
        Swal.fire({
            title: 'Reenviar pedido', icon: 'question', type: 'question', showCancelButton: true, confirmButtonText: 'Reenviar', cancelButtonText: 'Cancelar', showLoaderOnConfirm: true, allowOutsideClick: function () { return !Swal.isLoading(); },
            html: '<div style="text-align:left;font-size:13px;color:#64748b;margin-bottom:10px">' + esc(l.rotulo || ('NF ' + l.numero)) + ' · ' + esc(l.fornecedor) + '<br>Gera um <b>link novo</b> para <b>' + esc(l.dest) + '</b>; o link enviado antes deixa de valer.</div>' +
                '<label style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:700;margin-bottom:8px">Validade (dias) <input id="auDias" class="swal2-input" value="7" inputmode="numeric" style="margin:0;width:80px;height:34px"></label>' +
                '<label style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:700"><input type="checkbox" id="auMail" checked> Enviar por e-mail ao diretor</label>',
            preConfirm: function () {
                return post(C.base + '/' + id + '/reenviar', {dias: $('#auDias').val(), enviar_email: $('#auMail').is(':checked') ? 1 : 0}).then(function (j) { return j; }, function (x) { Swal.showValidationMessage(msgErro(x)); return false; });
            }
        }).then(function (r) { if (r && r.value) { mostrarLink(r.value, true); carregar(true); } });
    }
    function assinada(id) {
        var l = linhaDe(id); if (!l) return;
        Swal.fire({
            title: 'Registrar a folha assinada?', icon: 'question', type: 'question', showCancelButton: true, confirmButtonText: 'Registrar e liberar', cancelButtonText: 'Voltar', showLoaderOnConfirm: true,
            html: '<div style="font-size:13px;color:#64748b;margin-bottom:8px">' + esc(l.rotulo || ('NF ' + l.numero)) + ' · ' + esc(l.fornecedor) + ' · ' + brl(l.valor) + '.<br>Confirme que a folha impressa voltou <b>assinada por ' + esc(l.dest) + '</b>. O pagamento será liberado.</div><input id="auObsA" class="swal2-input" placeholder="Observação (opcional)" style="margin:0;width:100%">',
            preConfirm: function () { return post(C.base + '/' + id + '/assinada', {obs: $('#auObsA').val()}).then(function (j) { return j; }, function (x) { Swal.showValidationMessage(msgErro(x)); return false; }); }
        }).then(function (r) { if (r && r.value) { ok('Folha assinada registrada: pagamento autorizado.'); carregar(true); } });
    }
    function cancelar(id) {
        var l = linhaDe(id); if (!l) return;
        Swal.fire({
            title: 'Cancelar o pedido?', icon: 'warning', type: 'warning', showCancelButton: true, confirmButtonText: 'Cancelar pedido', cancelButtonText: 'Voltar', confirmButtonColor: '#b91c1c', showLoaderOnConfirm: true,
            html: '<div style="font-size:13px;color:#64748b;margin-bottom:8px">' + esc(l.rotulo || ('NF ' + l.numero)) + ' · ' + esc(l.fornecedor) + '. O link enviado ao diretor deixa de valer.</div><input id="auMotC" class="swal2-input" placeholder="Motivo (opcional)" style="margin:0;width:100%">',
            preConfirm: function () { return post(C.base + '/' + id + '/cancelar', {motivo: $('#auMotC').val()}).then(function (j) { return j; }, function (x) { Swal.showValidationMessage(msgErro(x)); return false; }); }
        }).then(function (r) { if (r && r.value) { ok('Pedido cancelado.'); carregar(true); } });
    }

    // ---------------------------------------------------------------- detalhe em modal
    function fecharModal() { $('#auModal').removeClass('on'); $('#auMB').empty(); }
    function abrirDetalhe(id) {
        var l = linhaDe(id); if (!l) return;
        $('#auMTit').html('<div class="t">' + esc(l.rotulo || ('NF ' + l.numero)) + ' · ' + esc(l.fornecedor) + '</div><div class="s">' + esc(l.emp) + ' · ' + brl(l.valor) + ' · ' + badge(l) + '</div>');
        $('#auAbas').empty(); $('#auMF').empty(); $('#auMB').html('<div class="au-vazio">Carregando...</div>'); $('#auModal').addClass('on');
        $.getJSON(C.base + '/' + id + '/detalhe').done(function (r) {
            var $h = $('<div>').html(r.html), abas = [], p = l.sit === 'PENDENTE';
            var hist = '<div class="au-hist"><b>Pedido</b> feito por ' + esc(l.sol_por || '—') + ' em ' + dt(l.sol_em, true) + ' para <b>' + esc(l.dest) + '</b>' +
                (p ? ' · vale até ' + dt(l.expira, true) : '') + (l.sit === 'VENCIDA' ? ' · venceu em ' + dt(l.expira, true) : '') +
                (l.dec_em ? '<br><b>' + (l.sit === 'APROVADA' ? 'Autorizada' : 'Recusada') + '</b> por ' + esc(l.dec_por) + ' em ' + dt(l.dec_em, true) + (l.via ? ' (' + (l.via === 'LINK' ? 'pelo link' : (l.via === 'PAPEL' ? 'por impressão, assinada em papel' : 'pelo sistema')) + ')' : '') + (l.codigo ? ' · código <b>' + esc(l.codigo) + '</b>' : '') : '') +
                (l.motivo ? '<br>Motivo: ' + esc(l.motivo) : '') + '</div>';
            abas.push({t: 'Resumo', html: $h.find('.resumo').prop('outerHTML') + hist});
            $h.find('.docs > details').each(function () {
                var $d = $(this), $s = $d.children('summary'), nome = $s.clone().children().remove().end().text().trim(), cont = $s.find('small').text().replace(/[()]/g, '').trim();
                var num = /^\d+$/.test(cont) ? cont : '', url = $d.attr('data-danfe') || '';
                var corpo = $d.children('.conteudo').html() || '';
                if (url) corpo += '<div style="margin:8px 0"><a class="btn" target="_blank" rel="noopener" href="' + esc(url) + '"><i class="fas fa-external-link-alt"></i> Abrir o DANFE em outra aba</a></div><iframe data-src="' + esc(url) + '"></iframe>';
                abas.push({t: nome, n: num, html: corpo});
            });
            var tabs = abas.map(function (a, i) { return '<button type="button" class="au-aba' + (i === 0 ? ' on' : '') + (a.n === '0' ? ' zero' : '') + '" data-i="' + i + '">' + esc(a.t) + (a.n !== undefined && a.n !== '' ? '<em>' + a.n + '</em>' : '') + '</button>'; }).join('');
            $('#auAbas').html(tabs);
            function mostra(i) {
                $('#auAbas .au-aba').removeClass('on').eq(i).addClass('on');
                $('#auMB').html(abas[i].html);
                $('#auMB table').each(function () { var ths = $(this).find('tr:first-child th').map(function () { return $(this).text().trim(); }).get(); $(this).find('tr').each(function () { $(this).find('td').each(function (k) { if (ths[k]) $(this).attr('data-l', ths[k]); }); }); });
                $('#auMB iframe').each(function () { this.src = $(this).data('src'); });
            }
            $('#auAbas').off('click').on('click', '.au-aba', function () { mostra(Number($(this).data('i'))); });
            mostra(0);
            var f = '';
            if (p && C.podeDecidir) f += '<button type="button" class="au-btn ok" data-a="ok" data-id="' + id + '"><i class="fas fa-check"></i> Autorizar pagamento</button><button type="button" class="au-btn no" data-a="no" data-id="' + id + '"><i class="fas fa-times"></i> Recusar</button>';
            $('#auMF').html(f);
        }).fail(function (x) { $('#auMB').html('<div class="au-vazio">' + esc(msgErro(x)) + '</div>'); });
    }
    $(document).on('click', '#auMX', fecharModal);
    $(document).on('click', '#auModal', function (e) { if (e.target === this) fecharModal(); });
    $(document).on('keydown', function (e) { if (e.key === 'Escape' && $('#auModal').hasClass('on') && !$('.swal2-container').length) fecharModal(); });

    $(document).on('click', '[data-a]', function () {
        var a = String($(this).data('a')), id = $(this).data('id');
        if (a === 'det') abrirDetalhe(id); else if (a === 'ok') decidir(id, 'APROVADA'); else if (a === 'no') decidir(id, 'RECUSADA'); else if (a === 'reenv') { fecharModal(); reenviar(id); } else if (a === 'canc') cancelar(id); else if (a === 'assin') assinada(id);
    });
    $(document).on('dblclick', '#auTab tbody tr', function (e) { if (!$(e.target).closest('button,a,input').length) abrirDetalhe($(this).data('id')); });

    // bloqueio de pagamento + ajuda
    $(document).on('change', '#auParam', function () {
        var box = this, lig = this.checked;
        aguarde('Salvando...');
        post(C.param, {ligado: lig ? 1 : 0}).done(function () { ok(lig ? 'Bloqueio ligado: o pagamento só sai depois da autorização.' : 'Bloqueio desligado.', 1800); })
            .fail(function (x) { box.checked = !lig; erro(msgErro(x)); });
    });
    $(document).on('click', '#auInfo', function () {
        Swal.fire({title: 'Como funciona', icon: 'info', type: 'info', confirmButtonText: 'Entendi', width: 560, html: '<div style="text-align:left;font-size:13px;line-height:1.6">' +
            '1. Em <b>Suprimentos e Contratos › Recebimento e notas</b>, peça a autorização ao diretor: ele recebe um link (e e-mail).<br>' +
            '2. Aqui o diretor vê o que <b>aguarda a decisão</b> e decide, uma nota ou várias de uma vez (marque as caixas).<br>' +
            '3. Autorizadas, recusadas e vencidas ficam no histórico, nos botões de situação.<br>' +
            '4. Com o <b>bloqueio de pagamento</b> ligado, o título só é liberado depois da autorização.<br>' +
            '<span style="color:#7a8899">Dica: duplo clique na linha abre o detalhe.</span></div>'});
    });

    $(function () { carregar(); });
})(jQuery);
