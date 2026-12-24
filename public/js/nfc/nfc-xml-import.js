/* Importacao de XML da NF-e em 4 etapas (/nfc e /nfc/novo).
 * Nada e gravado em nfc/nfc_itens/fluxo aqui: ao concluir, /nfc/novo e preenchido para conferencia
 * e a gravacao segue pelo submit AJAX ja existente (form#cadastro-nfc). */
(function ($) {
    'use strict';

    var BASE = (typeof url !== 'undefined' && url) ? url : ($('#appurl').val() || '');
    var $modal = $('#modalNfcXml');
    var ST = { passo: 1, token: null, dados: null, itens: [], parcelas: [] };
    var chavePendente = null; // token a vincular a nota depois que /nfc/store gravar

    /* ----------------------------- utilidades ----------------------------- */
    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function brl(n) { return Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function cent(n) { return Math.round((parseFloat(n) || 0) * 100); }
    function dataBr(iso) { return iso && iso.length >= 10 ? iso.substr(8, 2) + '/' + iso.substr(5, 2) + '/' + iso.substr(0, 4) : ''; }
    function badge(tipo, txt) { return '<span class="nx-badge ' + tipo + '">' + esc(txt) + '</span>'; }

    function mensagensDoErro(xhr) {
        var j = xhr && xhr.responseJSON;
        if (j && j.erros) { return j.erros; }
        if (j && j.message) { return [j.message]; }
        return ['Falha de comunicação com o servidor (' + (xhr ? xhr.status : '?') + ').'];
    }
    function swalErro(titulo, msgs) {
        var html = '<div style="text-align:left"><ul style="padding-left:18px;margin:0">' +
            $.map(msgs, function (m) { return '<li>' + esc(m) + '</li>'; }).join('') + '</ul></div>';
        Swal.fire({ title: titulo, html: html, type: 'error', icon: 'error' });
    }
    function post(rota, dados, opts) {
        return $.ajax($.extend({ url: BASE + rota, type: 'POST', data: dados, dataType: 'json' }, opts || {}));
    }

    /* ----------------------------- navegacao ----------------------------- */
    function ir(n) {
        ST.passo = n;
        $modal.find('.nx-pane').hide().filter('[data-passo="' + n + '"]').show();
        $modal.find('.nx-passos li').each(function () {
            var p = +$(this).data('passo');
            $(this).toggleClass('ativo', p === n).toggleClass('feito', p < n);
        });
        $('#nxVoltar').toggle(n > 1);
        $('#nxAvancar').toggle(n > 1).html(n === 4 ? '<i class="fa fa-check"></i> Concluir e preencher a nota' : 'Avançar <i class="fa fa-arrow-right"></i>');
        $modal.find('.modal-body').scrollTop(0);
        atualizaBotao();
    }

    function atualizaBotao() {
        var ok = true, msg = '';
        if (ST.passo === 2) {
            var f = ST.dados.fornecedor;
            ok = f.encontrado && f.eh_fornecedor;
            if (!ok) { msg = 'Cadastre/habilite o fornecedor para avançar.'; }
        } else if (ST.passo === 3) {
            var pend = pendentesItens();
            ok = pend === 0;
            if (!ok) { msg = pend + ' item(ns) sem vínculo ou conversão. Não é possível avançar.'; }
            var pp = pendenciasPedido();
            if (ok && pp) { ok = false; msg = pp + ' item(ns) acima do saldo do pedido sem justificativa.'; }
        } else if (ST.passo === 4) {
            var v = validaFinanceiro();
            ok = v.ok;
            msg = v.ok ? '' : v.msg;
        }
        $('#nxAvancar').prop('disabled', !ok);
        $('#nxPendencia').text(msg);
    }

    /* ----------------------------- etapa 1 ----------------------------- */
    $modal.on('show.bs.modal', function () {
        ST = { passo: 1, token: null, dados: null, itens: [], parcelas: [], cands: {}, ca: '' };
        $('#nxArquivo').val('');
        $('#nxErros').hide().empty();
        ir(1);
    });

    $('#nxValidar').on('click', function () {
        var arq = $('#nxArquivo')[0].files[0];
        $('#nxErros').hide().empty();
        if (!arq) {
            $('#nxErros').html('Selecione um arquivo XML.').show();
            return;
        }
        var fd = new FormData();
        fd.append('arquivo', arq);
        var $b = $(this).prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Validando...');
        post('/nfc/xml/validar', fd, { processData: false, contentType: false })
            .done(function (r) { aplicaResumo(r); renderResumo(); ir(2); })
            .fail(function (xhr) {
                var m = mensagensDoErro(xhr);
                $('#nxErros').html('<b>XML recusado:</b><ul>' + $.map(m, function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>').show();
                swalErro('XML recusado', m);
            })
            .always(function () { $b.prop('disabled', false).html('<i class="fa fa-check-circle"></i> Validar XML'); });
    });

    function aplicaResumo(r) {
        var primeira = !ST.dados;
        ST.token = r.token;
        ST.dados = r;
        if (primeira || !ST.itens.length) {
            ST.itens = $.map(r.itens, function (it) {
                var p = it.produto, c = it.conversao;
                return {
                    x: it, produto: p,
                    fator: c ? c.fator : '', operador: c ? c.operador : '*', origem: c ? c.origem : null,
                    sv: false, sc: false
                };
            });
            ST.parcelas = $.map(r.parcelas, function (p) { return { dpl: p.dpl, vencimento: p.vencimento, valor: p.valor }; });
        } else {
            /* so o fornecedor mudou: recalcula vinculos pre-existentes sem perder escolhas */
            $.each(r.itens, function (i, it) {
                if (!ST.itens[i].produto && it.produto) {
                    var c = it.conversao;
                    ST.itens[i] = { x: it, produto: it.produto, fator: c ? c.fator : '', operador: c ? c.operador : '*', origem: c ? c.origem : null, sv: false, sc: false };
                }
            });
        }
    }

    /* ----------------------------- etapa 2 ----------------------------- */
    function linhaCheck(rotulo, valor, ok) {
        return '<tr class="nx-linha-total"><td>' + rotulo + '</td><td class="nx-r">R$ ' + brl(valor) + '</td><td>' + (ok === null ? '' : (ok ? badge('ok', 'fecha') : badge('erro', 'não fecha'))) + '</td></tr>';
    }

    function renderResumo() {
        var d = ST.dados, n = d.nota, t = d.totais, f = d.fornecedor, h = '';

        if (d.avisos && d.avisos.length) {
            h += '<div class="nx-avisos"><ul>' + $.map(d.avisos, function (a) { return '<li>' + esc(a) + '</li>'; }).join('') + '</ul></div>';
        }

        h += '<div class="nx-card"><h6>Cabeçalho da NF-e</h6><div class="nx-kv">' +
            '<div><small>Número / série</small>' + esc(n.numero) + ' / ' + esc(n.serie) + '</div>' +
            '<div><small>Emissão</small>' + dataBr(n.emissao) + '</div>' +
            '<div><small>Natureza da operação</small>' + esc(n.natOp) + '</div>' +
            '<div><small>Situação</small>' + badge('ok', n.cstat + ' - ' + n.situacao) + '</div>' +
            '<div><small>Protocolo</small>' + esc(n.protocolo) + '</div>' +
            '<div style="flex-basis:100%"><small>Chave de acesso</small><span class="nx-chave">' + esc(n.chave) + '</span></div>' +
            '</div></div>';

        h += '<div class="nx-card"><h6>Fornecedor (emitente)</h6><div class="nx-kv">' +
            '<div><small>Razão social</small>' + esc(d.emitente.razao) + '</div>' +
            '<div><small>CNPJ/CPF</small>' + esc(d.emitente.doc) + '</div>' +
            '<div><small>Destinatário</small>' + esc(d.destinatario.doc) + ' ' + (d.destinatario.confere ? badge('ok', 'confere') : badge('aviso', 'diferente da empresa (obra)')) + '</div></div><div style="margin-top:8px">';
        if (!f.encontrado) {
            h += badge('erro', 'Fornecedor não cadastrado') + ' <button type="button" class="btn btn-warning btn-sm" id="nxCadastraForn"><i class="fa fa-user-plus"></i> Cadastrar com os dados do XML</button>';
        } else if (!f.eh_fornecedor) {
            h += badge('aviso', 'Cadastrado como "' + f.razao + '", mas não marcado como fornecedor') + ' <button type="button" class="btn btn-warning btn-sm" id="nxMarcaForn"><i class="fa fa-check"></i> Marcar como fornecedor</button>';
        } else {
            h += badge('ok', 'Fornecedor localizado: ' + f.razao + ' (cód. ' + f.cod + ')');
        }
        h += '</div></div>';

        h += '<div class="nx-card"><h6>Totais</h6><table class="table table-sm mb-0" style="max-width:520px">' +
            linhaCheck('Itens (produtos)', t.vProd, null) +
            linhaCheck('+ Despesas (frete, seguro, outras, ST, IPI, II)', t.despesas, null) +
            linhaCheck('− Descontos (e desoneração)', t.descontos, null) +
            linhaCheck('= Itens + despesas − descontos', t.calculado, t.fecha) +
            linhaCheck('Total da NF-e', t.vNF, t.fecha) +
            linhaCheck('Parcelas do XML', t.parcelas, t.parcelas_fecham) +
            '</table>' + (t.parcelas_fecham ? '' : '<small class="nx-dica">As parcelas poderão ser ajustadas na etapa 4.</small>') + '</div>';

        $('#nxResumo').html(h);
    }

    $modal.on('click', '#nxCadastraForn, #nxMarcaForn', function () {
        var acao = this.id === 'nxCadastraForn' ? 'cadastrar' : 'marcar';
        Swal.fire({
            title: acao === 'cadastrar' ? 'Cadastrar fornecedor?' : 'Marcar como fornecedor?',
            text: acao === 'cadastrar' ? 'Será criado um cadastro com os dados do emitente do XML.' : 'O cadastro existente passará a aparecer na lista de fornecedores.',
            type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Sim', cancelButtonText: 'Não'
        }).then(function (r) {
            if (!(r && (r.value || r.isConfirmed))) { return; }
            post('/nfc/xml/fornecedor', { token: ST.token, acao: acao })
                .done(function (res) { aplicaResumo(res); renderResumo(); atualizaBotao(); })
                .fail(function (xhr) { swalErro('Não foi possível atualizar o fornecedor', mensagensDoErro(xhr)); });
        });
    });

    /* ----------------------------- etapa 3 ----------------------------- */
    function mesmaUnidade(i) {
        return i.produto && String(i.produto.und).toUpperCase().trim() === String(i.x.uCom).toUpperCase().trim();
    }
    function itemOk(i) {
        if (!i.produto) { return false; }
        return mesmaUnidade(i) || parseFloat(i.fator) > 0;
    }
    function pendentesItens() {
        var n = 0;
        $.each(ST.itens, function (k, i) { if (!itemOk(i)) { n++; } });
        return n;
    }
    function qtdEstoque(i) {
        var q = parseFloat(i.x.qCom) || 0;
        if (mesmaUnidade(i)) { return q; }
        var f = parseFloat(i.fator) || 0;
        if (f <= 0) { return 0; }
        return i.operador === '/' ? q / f : q * f;
    }

    function celulaProduto(i) {
        var v = i.produto ? i.produto.id + ' - ' + i.produto.descricao : '';
        return '<input type="text" class="form-control form-control-sm nx-busca" autocomplete="off" placeholder="Digite parte do nome ou o código" value="' + esc(v) + '">' +
            '<ul class="nx-sugestoes" style="display:none"></ul>' +
            (i.produto ? '' : '<a href="#" class="nx-cad"><i class="fas fa-plus"></i> cadastrar novo produto</a>');
    }
    function celulaConversao(i) {
        if (!i.produto) { return '<small class="nx-dica">Escolha o produto</small>'; }
        var h = '<small class="nx-dica">Estoque: <b>' + esc(i.produto.und) + '</b> · Nota: <b>' + esc(i.x.uCom) + '</b></small><br>';
        if (mesmaUnidade(i)) { return h + badge('ok', 'mesma unidade (1:1)'); }
        h += '<select class="form-control form-control-sm nx-op sem-chosen"><option value="*"' + (i.operador === '*' ? ' selected' : '') + '>×</option><option value="/"' + (i.operador === '/' ? ' selected' : '') + '>÷</option></select> ' +
            '<input type="number" step="any" min="0" class="form-control form-control-sm nx-fator" placeholder="fator" value="' + esc(i.fator) + '"> ' +
            '<small>= <b class="nx-qtd">' + (qtdEstoque(i) ? qtdEstoque(i).toLocaleString('pt-BR', { maximumFractionDigits: 4 }) : '—') + '</b> ' + esc(i.produto.und) + '</small>';
        if (!itemOk(i)) { h += '<br>' + badge('aviso', 'informe o fator'); }
        return h;
    }
    function celulaOpcoes(i) {
        if (!i.produto) { return ''; }
        var h = '<label><input type="checkbox" class="nx-sv"' + (i.sv ? ' checked' : '') + '> vínculo fornecedor-produto</label>';
        if (!mesmaUnidade(i)) { h += '<label><input type="checkbox" class="nx-sc"' + (i.sc ? ' checked' : '') + '> conversão ' + esc(i.x.uCom) + '</label>'; }
        return h;
    }

    function linhaItem(k) {
        var i = ST.itens[k], x = i.x;
        return '<td class="nx-c">' + x.nItem + '</td>' +
            '<td><b>' + esc(x.cProd) + '</b> ' + esc(x.xProd) + '<br><small class="nx-dica">NCM ' + esc(x.NCM) + (x.cEAN && x.cEAN !== 'SEM GTIN' ? ' · EAN ' + esc(x.cEAN) : '') + '</small></td>' +
            '<td class="nx-r">' + Number(x.qCom).toLocaleString('pt-BR', { maximumFractionDigits: 4 }) + ' ' + esc(x.uCom) + '<br><small class="nx-dica">R$ ' + brl(x.vUnCom) + '</small></td>' +
            '<td class="nx-r">' + brl(x.vProd - x.vDesc) + '</td>' +
            '<td class="nx-vinc">' + celulaProduto(i) + '</td>' +
            '<td class="nx-conv">' + celulaConversao(i) + '</td>' +
            '<td class="nx-ped">' + celulaPedido(i) + '</td>' +
            '<td class="nx-opts">' + celulaOpcoes(i) + '</td>';
    }

    /* ----------------------------- pedido de compra por item (selecao explicita) ----------------------------- */
    ST.cands = {}; ST.ca = '';
    function n3(v) { return Number(v || 0).toLocaleString('pt-BR', { maximumFractionDigits: 3 }); }
    function unitNota(i) { var q = qtdEstoque(i); return q > 0 ? (i.x.vProd - i.x.vDesc) / q : 0; }
    function infoPedido(i) {
        var c = i.ped; if (!c) { return null; }
        var q = Math.round(qtdEstoque(i) * 1000) / 1000, sp = Math.round((c.saldo_anterior - q) * 1000) / 1000;
        var un = unitNota(i), div = q > 0 && Math.abs(un - c.valor_unit) > 0.01;
        return { q: q, sp: sp, excesso: sp < -0.0005, div: div, un: un };
    }
    function celulaPedido(i) {
        if (!i.produto) { return '<small class="nx-dica">Vincule o produto</small>'; }
        var lista = ST.cands[i.produto.id] || [];
        if (!lista.length) { return '<small class="nx-dica">Sem pedido compatível (fornecedor + produto + saldo)</small>'; }
        var h = '<select class="form-control form-control-sm nx-ped-sel sem-chosen"><option value="">Sem pedido</option>' + $.map(lista, function (c) {
            return '<option value="' + c.pedido_item_id + '"' + (i.ped && i.ped.pedido_item_id === c.pedido_item_id ? ' selected' : '') + '>PC ' + esc(c.nr_pedido) + ' · saldo ' + n3(c.saldo_anterior) + ' ' + esc(c.und) + (c.cc_confere === false ? ' · outro centro de custo' : '') + '</option>';
        }).join('') + '</select>';
        var f = infoPedido(i);
        if (f) {
            h += '<table class="nx-ped-det"><tr><td>Pedido</td><td>' + esc(i.ped.nr_pedido) + (i.ped.obra ? ' · ' + esc(i.ped.obra) : '') + '</td></tr>' +
                '<tr><td>Pedida / recebida</td><td>' + n3(i.ped.qtd_pedida) + ' / ' + n3(i.ped.qtd_recebida) + '</td></tr>' +
                '<tr><td>Saldo anterior</td><td>' + n3(i.ped.saldo_anterior) + '</td></tr><tr><td>Qtd desta NF</td><td><b>' + n3(f.q) + '</b></td></tr>' +
                '<tr><td>Saldo posterior</td><td class="' + (f.excesso ? 'neg' : '') + '"><b>' + n3(f.sp) + '</b></td></tr></table>';
            if (f.div) { h += '<span class="nx-chip aviso">valor unit. NF ' + brl(f.un) + ' ≠ pedido ' + brl(i.ped.valor_unit) + '</span>'; }
            if (f.excesso) { h += '<span class="nx-chip erro">acima do saldo</span><textarea class="form-control form-control-sm nx-just" rows="2" placeholder="Justificativa (obrigatória)">' + esc(i.pj || '') + '</textarea>'; }
        }
        return h;
    }
    function pendenciasPedido() {
        var n = 0;
        $.each(ST.itens, function (k, i) { var f = infoPedido(i); if (f && f.excesso && !$.trim(i.pj || '')) { n++; } });
        return n;
    }
    var timerCand = null;
    function carregaCandidatos() {
        clearTimeout(timerCand);
        timerCand = setTimeout(function () {
            var prods = []; $.each(ST.itens, function (k, i) { if (i.produto) { prods.push(i.produto.id); } });
            if (!prods.length || !ST.dados || !ST.dados.fornecedor.cod) { return; }
            post('/nfc/pedido/candidatos', { fornecedor: ST.dados.fornecedor.cod, produtos: prods, ca: ST.ca || '' }).done(function (r) {
                ST.cands = r.candidatos || {};
                $.each(ST.itens, function (k, i) {
                    if (i.ped && i.produto) {
                        var ach = null; $.each(ST.cands[i.produto.id] || [], function (x, c) { if (c.pedido_item_id === i.ped.pedido_item_id) { ach = c; } });
                        i.ped = ach;
                    }
                    $('#nxItens > tr').eq(k).find('td.nx-ped').html(celulaPedido(i)); // so a celula do pedido: nao apaga a busca em andamento nas outras celulas
                });
                atualizaBotao();
            });
        }, 120);
    }
    $modal.on('change', '.nx-ped-sel', function () {
        var k = $(this).closest('tr').data('k'), i = ST.itens[k], id = parseInt($(this).val(), 10) || 0, ach = null;
        $.each(ST.cands[i.produto.id] || [], function (x, c) { if (c.pedido_item_id === id) { ach = c; } });
        i.ped = ach; i.pj = '';
        renderLinha(k); atualizaBotao();
    });
    $modal.on('input', '.nx-just', function () { ST.itens[$(this).closest('tr').data('k')].pj = $(this).val(); atualizaBotao(); });
    $('#nxCa3').on('change', function () { ST.ca = $(this).val(); $('#nxCa').val(ST.ca); carregaCandidatos(); });
    $('#nxCa').on('change', function () { ST.ca = $(this).val(); $('#nxCa3').val(ST.ca); });

    function renderLinha(k) {
        var $tr = $('#nxItens > tr').eq(k);
        $tr.html(linhaItem(k)).toggleClass('nx-ok', itemOk(ST.itens[k])).toggleClass('nx-pendente', !itemOk(ST.itens[k]));
    }
    function renderItens() {
        var h = '';
        $.each(ST.itens, function (k) { h += '<tr data-k="' + k + '"></tr>'; });
        $('#nxItens').html(h);
        $.each(ST.itens, function (k) { renderLinha(k); });
    }

    /* Lista de sugestoes: position:fixed ancorada no campo, para nao ser cortada pela rolagem da tabela. */
    function posicionaSugestoes($inp, $ul) {
        var r = $inp[0].getBoundingClientRect(), vw = window.innerWidth, vh = window.innerHeight;
        var larg = Math.min(Math.max(r.width, 460), vw - 16);
        var esq = Math.max(8, Math.min(r.left, vw - larg - 8));
        var abaixo = vh - r.bottom - 12, acima = r.top - 12;
        var sobe = abaixo < 200 && acima > abaixo;
        var css = { left: esq, width: larg, maxHeight: Math.max(120, Math.min(340, sobe ? acima : abaixo)) };
        if (sobe) { css.top = 'auto'; css.bottom = vh - r.top + 2; } else { css.bottom = 'auto'; css.top = r.bottom + 2; }
        $ul.css(css);
    }
    function abreSugestoes($inp, $ul) {
        $ul.show();
        posicionaSugestoes($inp, $ul);
        $ul.scrollTop(0).find('li[data-id]').removeClass('ativo').first().addClass('ativo');
    }
    function fechaSugestoes() { $('.nx-sugestoes').hide(); }
    function destaca(texto, termo) {
        var t = esc(texto);
        if (!termo || (/^\d+$/.test(termo) && termo.length < 2)) { return t; }
        var re = new RegExp('(' + esc(termo).replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'ig');
        return t.replace(re, '<mark>$1</mark>');
    }
    $modal.on('scroll', '.nx-tabela-rolagem', fechaSugestoes);
    $modal.find('.modal-body').on('scroll', fechaSugestoes);
    $(window).on('resize', fechaSugestoes);
    $modal.on('keydown', '.nx-busca', function (e) {
        var $ul = $(this).siblings('.nx-sugestoes');
        if (e.which === 27 && $ul.is(':visible')) { e.stopPropagation(); $ul.hide(); return; }
        if (e.which !== 38 && e.which !== 40) { return; }
        var $lis = $ul.find('li[data-id]');
        if (!$lis.length) { return; }
        e.preventDefault();
        if (!$ul.is(':visible')) { abreSugestoes($(this), $ul); return; }
        var i = $lis.index($lis.filter('.ativo'));
        i = e.which === 40 ? Math.min(i + 1, $lis.length - 1) : Math.max(i - 1, 0);
        $lis.removeClass('ativo').eq(i).addClass('ativo');
        var li = $lis[i], ul = $ul[0];
        if (li.offsetTop < ul.scrollTop) { ul.scrollTop = li.offsetTop; }
        else if (li.offsetTop + li.offsetHeight > ul.scrollTop + ul.clientHeight) { ul.scrollTop = li.offsetTop + li.offsetHeight - ul.clientHeight; }
    });
    $modal.on('mouseenter', '.nx-sugestoes li[data-id]', function () { $(this).addClass('ativo').siblings().removeClass('ativo'); });

    var timerBusca = null;
    $modal.on('input', '.nx-busca', function () {
        var $inp = $(this), termo = $.trim($inp.val()), $ul = $inp.siblings('.nx-sugestoes');
        clearTimeout(timerBusca);
        if (termo.length < 2 && !/^\d+$/.test(termo)) { $ul.hide().empty(); return; }
        $ul.html('<li class="nx-msg">Buscando…</li>'); abreSugestoes($inp, $ul);
        timerBusca = setTimeout(function () {
            post('/nfc/xml/produtos', { termo: termo }).done(function (lista) {
                if (!lista.length) { $ul.html('<li class="nx-msg">Nenhum produto encontrado</li><li class="nx-cad"><i class="fas fa-plus"></i> Cadastrar novo produto</li>'); abreSugestoes($inp, $ul); return; }
                $ul.html($.map(lista, function (p) {
                    return '<li data-id="' + p.id + '" data-und="' + esc(p.und) + '" data-desc="' + esc(p.descricao) + '"><span class="nx-cod">' + p.id + '</span><span class="nx-desc">' + destaca(p.descricao, termo) + '</span><small>' + esc(p.und) + '</small></li>';
                }).join('')); abreSugestoes($inp, $ul);
            });
        }, 250);
    });

    function selecionaProduto(k, novo) {
        var i = ST.itens[k];
        var mudou = !i.produto || i.produto.id !== novo.id;
        i.produto = novo;
        if (mudou) { i.sv = true; i.fator = ''; i.operador = '*'; i.origem = null; i.sc = false; }
        if (mudou) { i.ped = null; i.pj = ''; }
        carregaCandidatos();
        post('/nfc/xml/conversao', { produto: novo.id, und: i.x.uCom }).done(function (r) {
            if (r.conversao) {
                i.fator = r.conversao.fator; i.operador = r.conversao.operador; i.origem = r.conversao.origem; i.sc = false;
            } else {
                i.sc = true; // conversao nova: por padrao salva
            }
        }).always(function () { renderLinha(k); atualizaBotao(); });
        renderLinha(k);
        atualizaBotao();
    }
    $modal.on('click', '.nx-sugestoes li[data-id]', function () {
        var $li = $(this);
        selecionaProduto($li.closest('tr').data('k'), { id: +$li.data('id'), descricao: String($li.data('desc')), und: String($li.data('und')) });
    });

    $modal.on('input change', '.nx-fator, .nx-op', function () {
        var $tr = $(this).closest('tr'), i = ST.itens[$tr.data('k')];
        if ($(this).hasClass('nx-fator')) { i.fator = $(this).val(); } else { i.operador = $(this).val(); }
        i.sc = i.sc || !i.origem;
        $tr.find('.nx-qtd').text(qtdEstoque(i) ? qtdEstoque(i).toLocaleString('pt-BR', { maximumFractionDigits: 4 }) : '—');
        $tr.toggleClass('nx-ok', itemOk(i)).toggleClass('nx-pendente', !itemOk(i));
        atualizaBotao();
    });
    $modal.on('change', '.nx-sv', function () { ST.itens[$(this).closest('tr').data('k')].sv = this.checked; });
    $modal.on('change', '.nx-sc', function () { ST.itens[$(this).closest('tr').data('k')].sc = this.checked; });
    $modal.on('click', function (e) { if (!$(e.target).closest('.nx-vinc, .nx-sugestoes').length) { $('.nx-sugestoes').hide(); } });

    /* ----------------------------- cadastro de produto pelo XML ----------------------------- */
    var cadItem = null, cadSalvando = false;
    function abrirCadastro(k) {
        cadItem = k;
        var x = ST.itens[k].x;
        $('#nxCpItem').text('— item ' + x.nItem + ' (' + x.cProd + ')');
        $('#nxCpDesc').val($.trim(x.xProd).substring(0, 100));
        $('#nxCpGrupo').val(''); $('#nxCpSub').html('<option value="">Selecione</option>');
        var und = String(x.uCom).toUpperCase().trim();
        $('#nxCpUnd').val('');
        $('#nxCpUnd option').each(function () { if ($.trim(this.value).toUpperCase() === und) { $('#nxCpUnd').val(this.value); return false; } });
        $('#nxCpTipo').val('Consumo'); $('#nxCpMov').val('Sim');
        $('#nxTabItens, #nxAjuda3').hide(); $('#nxCadProd').show();
        $('#nxAvancar').prop('disabled', true);
    }
    function fecharCadastro() { $('#nxCadProd').hide(); $('#nxTabItens, #nxAjuda3').show(); atualizaBotao(); }
    $modal.on('click', '.nx-cad', function (e) { e.preventDefault(); abrirCadastro($(this).closest('tr').data('k')); });
    $('#nxCpCancelar').on('click', fecharCadastro);
    $('#nxCpGrupo').on('change', function () {
        var g = $(this).val();
        $('#nxCpSub').html('<option value="">Selecione</option>');
        if (!g) { return; }
        post('/prod/grupo_subGrupo', { grupo: g }).done(function (l) {
            $.each(l, function (_, s) { $('#nxCpSub').append($('<option>', { value: s.sub_cod, text: s.sub_des })); });
        });
    });
    function prodMsg(xhr) {
        var r = (xhr && xhr.responseJSON) || {};
        if (xhr && xhr.status === 422 && r.errors) { return $.map(r.errors, function (v) { return v.join(' '); }); }
        return [r.html || r.message || 'Não foi possível concluir a operação.'];
    }

    $('#nxCpSalvar').on('click', function () {
        if (cadSalvando) { return; }
        var d = { descricao: $.trim($('#nxCpDesc').val()), und: $('#nxCpUnd').val(), tipo: $('#nxCpTipo').val(), mov_estoque: $('#nxCpMov').val(), grupo: $('#nxCpGrupo').val(), SubGrupo: $('#nxCpSub').val() };
        if (!d.descricao || !d.und || !d.grupo || !d.SubGrupo) { swalErro('Campos obrigatórios', ['Informe grupo, subgrupo, descrição e unidade.']); return; }
        var k = cadItem, baseAtual = String($('#nxBaseAtual').val() || '');
        cadSalvando = true;
        var $b = $(this).prop('disabled', true);
        function liberar() { cadSalvando = false; $b.prop('disabled', false); }
        function usar(p) { fecharCadastro(); selecionaProduto(k, p); }

        post('/prod/validar-bases', $.extend({ todas_bases: 1 }, d)).then(function (r) {
            var nomes = $.map(r.bases || [], function (b) { return b.nome; }).join(', ') || 'todas as bases';
            return Swal.fire({
                title: 'Cadastrar em todas as bases?', type: 'question', icon: 'question', showCancelButton: true, showCloseButton: true,
                confirmButtonText: 'Todas as bases', cancelButtonText: 'Somente esta base',
                html: 'O produto <b>' + esc(d.descricao) + '</b> será gravado com o <b>mesmo código</b> em: ' + esc(nomes) + '.<br><br>Para gravar apenas na empresa atual, escolha “Somente esta base”.'
            }).then(function (res) {
                if (res && (res.value || res.isConfirmed)) { return 1; }
                if (res && (res.dismiss === 'cancel' || res.dismiss === Swal.DismissReason.cancel)) { return 0; }
                return null;
            });
        }, function (xhr) { liberar(); swalErro('Erro', prodMsg(xhr)); return null; }).then(function (todas) {
            if (todas === null || todas === undefined) { liberar(); return; }
            var dados = $.extend({ todas_bases: todas }, d);
            post('/prod/validar-bases', dados).then(function (r) {
                var dup = null;
                $.each(r.bases || [], function (i, b) { if (b.duplicado && (!dup || b.base === baseAtual)) { dup = b; } });
                if (dup) {
                    liberar();
                    Swal.fire({
                        title: 'Produto já cadastrado', type: 'warning', icon: 'warning', showCancelButton: true,
                        confirmButtonText: 'Usar produto ' + dup.duplicado, cancelButtonText: 'Voltar',
                        html: 'Já existe <b>' + esc(d.descricao) + '</b> com o código <b>' + esc(dup.duplicado) + '</b> (' + esc(dup.nome) + ').<br>Nenhum cadastro foi feito.'
                    }).then(function (res) { if (res && (res.value || res.isConfirmed)) { usar({ id: +dup.duplicado, descricao: d.descricao, und: d.und }); } });
                    return;
                }
                if (!r.pronto) { liberar(); swalErro('Cadastro bloqueado', (r.erros && r.erros.length) ? r.erros : ['Confira os dados informados.']); return; }
                post('/prod/store', dados).then(function (res) {
                    liberar();
                    var p = res.produto || {};
                    usar({ id: +p.codigo, descricao: p.descricao, und: d.und });
                    Swal.fire({
                        type: 'success', icon: 'success', title: 'Produto cadastrado',
                        html: 'Código <b>' + esc(p.codigo) + '</b> - ' + esc(p.descricao) + '<br>' + (todas ? 'Gravado em todas as bases.' : 'Gravado somente nesta base.') + '<br>Vinculado ao item do XML.'
                    });
                }, function (xhr) { liberar(); swalErro((xhr.responseJSON && xhr.responseJSON.title) || 'Erro', prodMsg(xhr)); });
            }, function (xhr) { liberar(); swalErro('Erro', prodMsg(xhr)); });
        });
    });

    /* ----------------------------- etapa 4 ----------------------------- */
    function renderFinanceiro() {
        var d = ST.dados;
        if (d.sugestao.conta && !$('#nxConta').val()) { $('#nxConta').val(d.sugestao.conta); }
        if (ST.ca) { $('#nxCa').val(ST.ca); } else if (d.sugestao.ca && !$('#nxCa').val()) { $('#nxCa').val(d.sugestao.ca); }
        $('#nxDicaConta').text(d.sugestao.conta ? 'Sugerida pela última nota deste fornecedor. A conta vale para a nota inteira, não por item.' : 'A conta vale para a nota inteira, não por item.');
        renderParcelas();
    }
    function renderParcelas() {
        var h = '';
        $.each(ST.parcelas, function (k, p) {
            h += '<tr data-k="' + k + '">' +
                '<td><input type="text" class="form-control form-control-sm px-dpl" maxlength="30" value="' + esc(p.dpl) + '"></td>' +
                '<td><input type="date" class="form-control form-control-sm px-venc" value="' + esc(p.vencimento) + '"></td>' +
                '<td><input type="number" step="0.01" min="0" class="form-control form-control-sm px-valor nx-r" value="' + esc(p.valor) + '"></td>' +
                '<td class="nx-c"><button type="button" class="btn btn-outline-danger btn-sm px-del"' + (ST.parcelas.length < 2 ? ' disabled' : '') + '><i class="fa fa-minus"></i></button></td></tr>';
        });
        $('#nxParcelas').html(h);
        atualizaFechamento();
    }
    function validaFinanceiro() {
        var d = ST.dados, soma = 0, msg = '';
        $.each(ST.parcelas, function (k, p) {
            soma += cent(p.valor);
            if (!p.vencimento) { msg = msg || 'Informe todos os vencimentos.'; }
            else if (p.vencimento < d.nota.emissao) { msg = msg || 'Há vencimento anterior à emissão.'; }
            if (cent(p.valor) <= 0) { msg = msg || 'Há parcela sem valor.'; }
        });
        var total = cent(d.totais.vNF);
        if (!$('#nxConta').val()) { msg = msg || 'Selecione a Conta.'; }
        if (!$('#nxCa').val()) { msg = msg || 'Selecione o Centro de Custo.'; }
        if (soma !== total) { msg = msg || 'As parcelas não fecham com o total da NF-e.'; }
        return { ok: !msg, msg: msg, soma: soma, total: total };
    }
    function atualizaFechamento() {
        var v = validaFinanceiro(), dif = v.soma - v.total;
        $('#nxFechamento').toggleClass('ok', v.soma === v.total).toggleClass('erro', v.soma !== v.total)
            .html('Total da NF-e: <b>R$ ' + brl(v.total / 100) + '</b> · Parcelas: <b>R$ ' + brl(v.soma / 100) + '</b> · ' +
                (dif === 0 ? 'fecha' : 'diferença de <b>R$ ' + brl(dif / 100) + '</b>'));
        atualizaBotao();
    }
    $modal.on('input change', '.px-dpl, .px-venc, .px-valor', function () {
        var $tr = $(this).closest('tr'), p = ST.parcelas[$tr.data('k')];
        p.dpl = $tr.find('.px-dpl').val(); p.vencimento = $tr.find('.px-venc').val(); p.valor = $tr.find('.px-valor').val();
        atualizaFechamento();
    });
    $modal.on('click', '.px-del', function () { ST.parcelas.splice($(this).closest('tr').data('k'), 1); renderParcelas(); });
    $('#nxAddParcela').on('click', function () {
        var d = ST.dados, soma = 0;
        $.each(ST.parcelas, function (k, p) { soma += cent(p.valor); });
        var falta = Math.max(0, cent(d.totais.vNF) - soma) / 100;
        ST.parcelas.push({ dpl: d.nota.numero + '/' + (ST.parcelas.length + 1), vencimento: d.nota.emissao, valor: falta ? falta.toFixed(2) : '' });
        renderParcelas();
    });
    $('#nxConta, #nxCa').on('change', atualizaFechamento);

    /* ----------------------------- rodape ----------------------------- */
    $('#nxVoltar').on('click', function () { ir(ST.passo - 1); });
    $('#nxAvancar').on('click', function () {
        if (ST.passo === 2) { $('#nxCadProd').hide(); $('#nxTabItens, #nxAjuda3').show(); if (!ST.ca) { ST.ca = ST.dados.sugestao.ca || ''; } $('#nxCa3').val(ST.ca); renderItens(); ir(3); carregaCandidatos(); }
        else if (ST.passo === 3) { renderFinanceiro(); ir(4); }
        else if (ST.passo === 4) { concluir(); }
    });

    function concluir() {
        var v = validaFinanceiro();
        if (!v.ok) { swalErro('Confira o financeiro', [v.msg]); return; }
        var itens = $.map(ST.itens, function (i) {
            return { nItem: i.x.nItem, produto: i.produto.id, fator: mesmaUnidade(i) ? 1 : i.fator, operador: i.operador, salvar_vinculo: i.sv ? 1 : 0, salvar_conversao: i.sc ? 1 : 0, pedido_item_id: i.ped ? i.ped.pedido_item_id : '', justificativa: i.pj || '' };
        });
        var parcelas = $.map(ST.parcelas, function (p) { return { dpl: p.dpl, vencimento: p.vencimento, valor: p.valor }; });
        var $b = $('#nxAvancar').prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i> Processando...');
        post('/nfc/xml/concluir', { token: ST.token, conta: $('#nxConta').val(), ca: $('#nxCa').val(), itens: itens, parcelas: parcelas })
            .done(function (r) {
                schmittSwalAposModal($modal, {
                    title: 'XML importado',
                    text: 'Os dados foram levados para a nota. Nada foi gravado ainda: confira e salve.',
                    type: 'success', icon: 'success'
                }, function () {
                    if ($('form#cadastro-nfc').length) {
                        carregaPayload(r.token);
                    } else {
                        window.location.href = BASE + '/nfc/novo?xml=' + encodeURIComponent(r.token);
                    }
                });
            })
            .fail(function (xhr) { swalErro('Não foi possível concluir a importação', mensagensDoErro(xhr)); $b.prop('disabled', false); ir(4); });
    }

    /* ----------------------------- preencher /nfc/novo ----------------------------- */
    function recria($container, seletorLinha, n, preenche) {
        var $modelo = $container.find(seletorLinha).first().clone();
        $container.empty();
        for (var k = 0; k < n; k++) {
            var $c = $modelo.clone();
            $c.find(':input').each(function () {
                if (this.id) { this.id = this.id.replace(/\d+$/, '') + k; }
                if (this.tagName !== 'BUTTON') { $(this).val(''); }
            });
            preenche($c, k);
            $container.append($c);
        }
    }

    function preencheNota(d) {
        var $f = $('form#cadastro-nfc');
        $f.find('#fornecedor').val(d.fornecedor);
        $f.find('#nrNota').val(d.nrNota);
        $f.find('#dtEmissao').val(d.dtEmissao);
        $f.find('#dtChegada').val(d.dtChegada);
        $f.find('#Ca').val(d.ca);
        $f.find('#Conta').val(d.conta);
        $f.find('#vlrTotalNf').val(d.vlrTotalNf);
        $f.find('#vlrDesconto').val(d.vlrDesconto);
        $f.find('#vlrDespesas').val(d.vlrDespesas);

        recria($f.find('#sectionItem'), '.sectionItem', d.itens.length, function ($c, k) {
            var it = d.itens[k];
            $c.find('input[name="Produto[]"]').val(it.produto).attr({ codfor: d.fornecedor, pro_cod_xml: it.cProd });
            $c.find('input[name="prodes[]"]').val(it.descricao);
            $c.find('input[name="UndNota[]"]').val(it.und_nota).attr({ idundnota: it.und_nota, fatorund: it.fator, operadorund: it.operador });
            $c.find('input[name="qtdXml[]"]').val(it.qtd_nota);
            $c.find('input[name="und[]"]').val(it.und_estoque);
            $c.find('input[name="qtd[]"]').val(it.qtd_estoque).removeClass('fundoVermelho');
            $c.find('input[name="vl_unt[]"]').val(it.vl_unt);
            $c.find('input[name="total[]"]').val(it.total);
            $c.find('.nfn-pi').val(it.pedido_item_id || '');
            $c.find('.nfn-pj').val(it.justificativa || '');
            if (it.pedido_tag) { $c.find('.nfn-ped-tag').attr('data-ped', JSON.stringify(it.pedido_tag)); } else { $c.find('.nfn-ped-tag').removeAttr('data-ped').text(''); }
        });
        recria($f.find('#sectionFin'), '.sectionFin', d.parcelas.length, function ($c, k) {
            var p = d.parcelas[k];
            $c.find('input[name="vencimento[]"]').val(p.vencimento);
            $c.find('input[name="dpl[]"]').val(p.dpl);
            $c.find('input[name="valorDpl[]"]').val(p.valor);
            $c.find('textarea[name="obsDpl[]"]').val('');
        });
        /* contadores usados pelo clone de linhas da propria tela */
        window.sectionsCountItem = d.itens.length;
        window.sectionsCountFin = d.parcelas.length;

        $f.find('#fornecedor, #Ca, #Conta').trigger('chosen:updated');
        $.each(d.itens, function (k, it) {
            if (typeof ConsultarProduto === 'function') { ConsultarProduto(it.produto, k); } // preenche "R$ ultimo"
        });
        if (typeof somaTotalItens === 'function') { somaTotalItens(); }
        if (typeof somaTotalFin === 'function') { somaTotalFin(); }

        $('.nx-banner-importacao').remove();
        $f.before('<div class="nx-banner-importacao"><i class="fa fa-file-code"></i> <b>Dados importados do XML da ' + (d.origem === 'nfse' ? 'NFS-e ' : 'NF-e ') + esc(d.nrNota) +
            '.</b> Confira fornecedor, itens, conversões e parcelas — a nota só será gravada quando você clicar em Salvar.</div>');
        chavePendente = d.token;
        $(document).trigger("nfc:xml-preenchido", [d]);
    }

    function carregaPayload(token) {
        $.ajax({ url: BASE + '/nfc/xml/payload/' + encodeURIComponent(token), type: 'GET', dataType: 'json' })
            .done(function (r) { preencheNota(r.dados); })
            .fail(function (xhr) { swalErro('Importação indisponível', mensagensDoErro(xhr)); });
    }

    /* abre o importador ja na etapa 2 com um XML vindo da SEFAZ (resposta igual a de /nfc/xml/validar) */
    window.nfcXmlAbrirComResposta = function (r) {
        $modal.one('shown.bs.modal', function () { aplicaResumo(r); renderResumo(); ir(2); });
        $modal.modal('show');
    };

    /* depois que /nfc/store grava, amarra a chave a nota para bloquear reimportacao */
    $(document).ajaxSuccess(function (ev, xhr, opts, resp) {
        if (!chavePendente || opts.type !== 'POST' || !/\/nfc\/store$/.test(opts.url || '') || resp === 1) { return; }
        var p = new URLSearchParams(typeof opts.data === 'string' ? opts.data : '');
        post('/nfc/xml/vincularNota', { token: chavePendente, fornecedor: p.get('fornecedor'), nrNota: p.get('nrNota') });
        chavePendente = null;
    });

    $(function () {
        var m = /[?&]xml=([^&]+)/.exec(window.location.search);
        if (m && $('form#cadastro-nfc').length) {
            carregaPayload(decodeURIComponent(m[1]));
            if (window.history && history.replaceState) { history.replaceState(null, '', window.location.pathname); }
        }
    });
})(jQuery);

/* ===== Enter no modal do XML: escolhe o 1o produto da busca / vai para o proximo campo ===== */
(function ($) {
    $(document).on('keydown', '#modalNfcXml', function (e) {
        if (e.which !== 13 || e.shiftKey) { return; }
        var $t = $(e.target);
        if ($t.is('button, [type=button], [type=file], a')) { return; }
        if (!$t.is('input, select, textarea')) { return; }
        e.preventDefault();
        if ($t.is('.nx-busca')) {
            var $ls = $t.siblings('.nx-sugestoes').find('li[data-id]'), $li = $ls.filter('.ativo').first();
            if (!$li.length) { $li = $ls.first(); }
            if ($li.length) { $li.trigger('click'); setTimeout(function () { $t.closest('tr').find('.nx-fator').first().trigger('focus'); }, 300); }
            return;
        }
        var $campos = $t.closest('.nx-pane, #nxCadProd').find('input, select').filter(function () {
            return $(this).is(':visible') && !$(this).is('[readonly],[disabled],[type=hidden],[type=file],[type=checkbox]');
        });
        var i = $campos.index($t);
        if (i >= 0 && i < $campos.length - 1) { $campos.eq(i + 1).trigger('focus'); }
        else if ($t.closest('#nxCadProd').length) { $('#nxCpSalvar').trigger('focus'); }
        else if (!$('#nxAvancar').prop('disabled')) { $('#nxAvancar').trigger('focus'); }
    });
})(jQuery);
