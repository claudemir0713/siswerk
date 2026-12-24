/* Gerar Pedido + Receber Nota: modal de nota manual (sem XML/SEFAZ). Tudo por AJAX.
 * modo "novo":      o pedido ainda NAO existe; e gerado junto com a nota ao clicar em "Gerar pedido e salvar nota".
 * modo "existente": nota (parcial ou total) de pedido ja gerado (botoes Receber Nota da analise). */
(function ($) {
    'use strict';
    if (!$) return;

    var filtro = null, modo = 'existente', grupos = [], posicao = 0, dados = null, mostrou = false, ctx = null, assinatura = '', $modal = null;

    function base() { return $('#appurl').val() || ''; }
    function token() { return $('meta[name="csrf-token"]').attr('content') || $('input[name="_token"]').first().val(); }
    function esc(v) { return $('<div>').text(v == null ? '' : v).html(); }
    function br(n, d) { d = d == null ? 2 : d; return Number(n).toLocaleString('pt-BR', { minimumFractionDigits: d, maximumFractionDigits: d }); }
    function hoje() { var d = new Date(); return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function numero(v) { v = parseFloat(String(v).replace(',', '.')); return isNaN(v) ? 0 : v; }
    function numeroBr(v) { v = parseFloat(String(v || '').replace(/\./g, '').replace(',', '.')); return isNaN(v) ? 0 : v; }
    function r2(v) { return Math.round(v * 100) / 100; }
    function ymd(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }

    var CSS = '#modalNotaManual{z-index:1300!important;overflow-y:auto!important;padding:0!important}' +
        '#modalNotaManual .modal-dialog,#modalNotaManual .modal-dialog.modal-xl{max-width:1100px!important;width:94vw!important;margin:60px auto 30px!important;position:relative;left:0;transform:none}' +
        '#modalNotaManual .modal-content{background:#fff!important;border:0;border-radius:10px;box-shadow:0 25px 70px rgba(0,0,0,.45);opacity:1!important}' +
        '#modalNotaManual .modal-header{background:#123f60;color:#fff;border-radius:10px 10px 0 0;padding:14px 20px}' +
        '#modalNotaManual .modal-header .text-muted,#modalNotaManual .modal-header .close{color:#cfe3f1!important;opacity:1;text-shadow:none}' +
        '#modalNotaManual .modal-body{padding:18px 20px;max-height:calc(100vh - 230px);overflow-y:auto;background:#fff}' +
        '#modalNotaManual .modal-footer{background:#f4f7f9;border-radius:0 0 10px 10px}' +
        '#modalNotaManual label{font-size:11px;margin-bottom:3px}' +
        '#modalNotaManual thead th{background:#f4f7f9;font-size:11px;vertical-align:middle}' +
        '#modalNotaManual .nm-qtd,#modalNotaManual .nm-unit{min-width:90px}' +
        '#modalNotaManual .nm-parcelas-box{border:1px solid #dee2e6;border-radius:6px;margin-top:10px;background:#fafcfd}' +
        '#modalNotaManual .nm-parcelas-box .titulo{padding:6px 10px;font-weight:700;background:#eef4f8;border-bottom:1px solid #dee2e6;display:flex;justify-content:space-between;align-items:center}' +
        '#modalNotaManual .nm-parcelas-box table{margin:0}#modalNotaManual .nm-parcelas-box input{height:28px;padding:2px 6px}' +
        '#modalNotaManual .nm-soma{padding:6px 10px;font-weight:700}#modalNotaManual .nm-soma.erro{color:#c0392b}#modalNotaManual .nm-soma.ok{color:#1e8449}';

    function montar() {
        if (!$('#nm-css').length) $('<style>').attr('id', 'nm-css').text(CSS).appendTo('head');
        if ($('#modalNotaManual').length) { $modal = $('#modalNotaManual'); return; }
        $('body').append(
            '<div class="modal fade" id="modalNotaManual" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false"><div class="modal-dialog modal-xl" role="document"><div class="modal-content fonte-10">' +
            '<div class="modal-header"><div><h5 class="modal-title mb-0">Gerar pedido e receber nota</h5><small class="text-muted nm-sub"></small></div><button type="button" class="close nm-cancelar">&times;</button></div>' +
            '<div class="modal-body">' +
            '<div class="nm-passos mb-3"><span class="badge badge-primary">1 Pedido</span> <span class="badge badge-primary">2 Nota manual</span> <span class="badge badge-secondary">3 Atualização</span> <span class="nm-grupo text-muted ml-2"></span></div>' +
            '<div class="alert alert-info py-2 nm-aviso"></div>' +
            '<div class="row">' +
            '<div class="col-md-4 form-group"><label class="font-weight-bold">Fornecedor</label><input type="text" id="nm-fornecedor" class="form-control fonte-10" disabled></div>' +
            '<div class="col-md-2 form-group"><label class="font-weight-bold">Número da nota *</label><input type="text" id="nm-nota" class="form-control fonte-10" maxlength="20" autocomplete="off"></div>' +
            '<div class="col-md-1 form-group"><label class="font-weight-bold">Série *</label><input type="text" id="nm-serie" class="form-control fonte-10" maxlength="5" value="1" autocomplete="off"></div>' +
            '<div class="col-md-2 form-group"><label class="font-weight-bold">Data de emissão *</label><input type="date" id="nm-emissao" class="form-control fonte-10"></div>' +
            '<div class="col-md-2 form-group"><label class="font-weight-bold">Data de entrada *</label><input type="date" id="nm-entrada" class="form-control fonte-10"></div>' +
            '<div class="col-md-3 form-group"><label class="font-weight-bold">Condição de pagamento</label><input type="text" id="nm-cond" class="form-control fonte-10" placeholder="Ex: 30/60/90" autocomplete="off"></div>' +
            '<div class="col-md-9 form-group"><label class="font-weight-bold">Observação</label><input type="text" id="nm-obs" class="form-control fonte-10" maxlength="500" autocomplete="off"></div>' +
            '</div>' +
            '<h6 class="mt-2">Itens recebidos nesta nota</h6>' +
            '<div class="table-responsive"><table class="table table-bordered table-sm fonte-10 mb-2"><thead><tr><th>Produto</th><th class="text-right">Qtd. do pedido</th><th class="text-right">Já recebida</th><th class="text-right" style="width:130px">Qtd. desta nota</th><th class="text-right">Saldo após nota</th><th class="text-right" style="width:120px">Valor unit.</th><th class="text-right">Total</th></tr></thead><tbody id="nm-itens"></tbody></table></div>' +
            '<div class="row"><div class="col-md-8"><div class="form-check mt-2"><input type="checkbox" class="form-check-input" id="nm-parcelas" checked><label class="form-check-label" for="nm-parcelas">Gerar parcelas financeiras da nota conforme condição informada</label></div>' +
            '<div class="nm-parcelas-box"><div class="titulo"><span>Parcelas financeiras desta nota <small class="text-muted font-weight-normal">(vencimento e valor editáveis)</small></span><button type="button" class="btn btn-outline-secondary btn-sm py-0" id="nm-recalcular"><i class="fas fa-sync-alt"></i> Recalcular</button></div>' +
            '<table class="table table-sm table-bordered fonte-10"><thead><tr><th>Parcela</th><th>Duplicata</th><th class="text-center">Dias</th><th class="text-center" style="width:150px">Vencimento</th><th class="text-right" style="width:130px">Valor</th></tr></thead><tbody id="nm-parcelas-corpo"></tbody></table><div class="nm-soma" id="nm-soma"></div></div></div>' +
            '<div class="col-md-4"><table class="table table-sm table-bordered mb-0"><tbody><tr><td>Subtotal</td><td class="text-right" id="nm-subtotal">R$ 0,00</td></tr><tr><td>Frete</td><td class="text-right" id="nm-frete">R$ 0,00</td></tr><tr class="table-active"><td><strong>Total da nota</strong></td><td class="text-right"><strong id="nm-total">R$ 0,00</strong></td></tr></tbody></table></div></div>' +
            '</div>' +
            '<div class="modal-footer"><span class="mr-auto text-muted nm-rodape"></span><button type="button" class="btn btn-secondary btn-sm nm-cancelar">Cancelar</button><button type="button" class="btn btn-success btn-sm" id="nm-salvar"><i class="fas fa-check"></i> Gerar pedido e salvar nota</button></div>' +
            '</div></div></div>'
        );
        $modal = $('#modalNotaManual').appendTo('body');
        $modal.on('show.bs.modal', function () { setTimeout(function () { $('.modal-backdrop').last().css('z-index', 1250); }, 0); });
        $modal.on('hidden.bs.modal', function () {
            if (!$('.modal.show:visible').length) { $('.modal-backdrop').remove(); $('body').removeClass('modal-open').css('padding-right', ''); $('html,body').css({ 'overflow-y': 'auto', 'height': 'auto' }); }
        });
        $modal.on('input change', '.nm-qtd, .nm-unit, #nm-cond, #nm-entrada, #nm-parcelas', calcular);
        $modal.on('input change', '.nm-pv, .nm-pd', somaParcelas);
        $modal.on('click', '#nm-recalcular', function () { assinatura = ''; calcular(); });
        $modal.on('click', '.nm-cancelar', fechar);
        $modal.on('click', '#nm-salvar', salvar);
    }

    function freteDaNota(subtotal, zera) {
        var restante = Math.max(dados.pedido.frete - dados.pedido.frete_cobrado, 0);
        if (zera) return restante;
        return dados.pedido.liquido > 0 ? Math.min(r2(dados.pedido.frete * subtotal / dados.pedido.liquido), restante) : 0;
    }

    function calcular() {
        var sub = 0, zera = true;
        $('#nm-itens tr').each(function () {
            var $l = $(this), saldo = parseFloat($l.data('saldo')), q = numero($l.find('.nm-qtd').val()), u = numero($l.find('.nm-unit').val());
            if (q > saldo) { q = saldo; $l.find('.nm-qtd').val(saldo); }
            if (q < 0) { q = 0; $l.find('.nm-qtd').val(0); }
            var total = r2(q * u);
            sub += total;
            $l.find('.nm-saldo').text(br(saldo - q, 3));
            $l.find('.nm-total').text(br(total));
            if (saldo - q > 0.0005) zera = false;
        });
        var frete = sub > 0 ? freteDaNota(sub, zera) : 0, total = r2(sub + frete);
        $('#nm-subtotal').text('R$ ' + br(sub));
        $('#nm-frete').text('R$ ' + br(frete));
        $('#nm-total').text('R$ ' + br(total));
        gerarParcelas(total);
    }

    // Mesma regra do servidor: partes iguais, a ultima leva a diferenca de centavos; vencimento conta da data de entrada.
    // So refaz as parcelas quando total, condicao, data ou o checkbox mudam; edicoes manuais ficam ate la.
    function gerarParcelas(total) {
        var $c = $('#nm-parcelas-corpo'), ligado = $('#nm-parcelas').is(':checked'), cond = $.trim($('#nm-cond').val()), entrada = $('#nm-entrada').val() || hoje();
        var sig = [total, cond, entrada, ligado].join('|');
        if (sig === assinatura) return;
        assinatura = sig;
        if (!ligado) { $c.html('<tr><td colspan="5" class="text-center text-muted">Parcelas desmarcadas: nenhum financeiro será gerado.</td></tr>'); $('#nm-soma').text('').removeClass('erro ok'); return; }
        if (total <= 0) { $c.html('<tr><td colspan="5" class="text-center text-muted">Informe a quantidade recebida.</td></tr>'); $('#nm-soma').text('').removeClass('erro ok'); return; }
        var dias = [];
        $.each(cond.split(/[\s\/,;\-]+/), function (_, d) { if (/^\d+$/.test(d)) dias.push(parseInt(d, 10)); });
        if (!dias.length) dias = [0];
        var n = dias.length, parte = Math.floor(total / n * 100) / 100, acum = 0, h = '', b = entrada.split('-'), nota = $.trim($('#nm-nota').val()) || 'NF';
        $.each(dias, function (k, d) {
            var v = k === n - 1 ? r2(total - acum) : parte, dt = new Date(+b[0], +b[1] - 1, +b[2] + d);
            acum += v;
            h += '<tr><td>' + (k + 1) + '/' + n + '</td><td>' + esc(nota) + '/' + (k + 1) + '</td><td class="text-center">' + d + '</td>' +
                '<td><input type="date" class="form-control fonte-10 nm-pd" value="' + ymd(dt) + '"></td>' +
                '<td><input type="number" step="0.01" min="0" class="form-control fonte-10 text-right nm-pv" value="' + v.toFixed(2) + '"></td></tr>';
        });
        $c.html(h);
        somaParcelas();
    }

    function somaParcelas() {
        var soma = 0, total = totalNota();
        $('#nm-parcelas-corpo .nm-pv').each(function () { soma += numero($(this).val()); });
        if (!$('#nm-parcelas-corpo .nm-pv').length) return;
        var dif = r2(total - soma), $s = $('#nm-soma');
        if (Math.abs(dif) < 0.005) $s.removeClass('erro').addClass('ok').text('Soma das parcelas: R$ ' + br(soma) + ' — confere com o total da nota.');
        else $s.removeClass('ok').addClass('erro').text('Soma das parcelas: R$ ' + br(soma) + ' — diferença de R$ ' + br(dif) + ' em relação ao total da nota.');
    }

    function totalNota() { return r2(numeroBr($('#nm-total').text().replace('R$', ''))); }

    function prepararTela(p, itens, avisoHtml) {
        var linhas = '', pendentes = 0;
        $.each(itens, function (_, i) {
            if (i.saldo <= 0) return;
            if (filtro && modo === 'existente') { if (!filtro[i.pedido_item_id]) return; i = $.extend({}, i, { qtdInicial: Math.min(filtro[i.pedido_item_id], i.saldo) }); }
            pendentes++;
            linhas += '<tr data-saldo="' + i.saldo + '" data-id="' + i.pedido_item_id + '"><td><strong>' + esc(i.descricao) + '</strong> <small class="text-muted">' + esc(i.und) + '</small></td>' +
                '<td class="text-right">' + br(i.qtd_pedido, 3) + '</td><td class="text-right">' + br(i.qtd_recebida, 3) + '</td>' +
                '<td><input type="number" class="form-control fonte-10 text-right nm-qtd" min="0" max="' + i.saldo + '" step="0.001" value="' + (i.qtdInicial || i.saldo) + '"></td>' +
                '<td class="text-right nm-saldo">' + br(0, 3) + '</td>' +
                '<td><input type="number" class="form-control fonte-10 text-right nm-unit" min="0" step="0.0001" value="' + i.valor_unitario + '"></td>' +
                '<td class="text-right nm-total">0,00</td></tr>';
        });
        $('#nm-itens').html(linhas);
        $('#nm-fornecedor').val(p.fornecedor);
        $('#nm-nota,#nm-obs').val('');
        $('#nm-serie').val('1');
        $('#nm-emissao,#nm-entrada').val(hoje());
        $('#nm-cond').val(p.cond_pgto || $.trim($('input[name="cond_pgto"]').val() || '') || '');
        $('#nm-parcelas').prop('checked', true);
        $('.nm-aviso').html(avisoHtml(pendentes));
        assinatura = '';
        calcular();
        $('#nm-salvar').prop('disabled', false).html('<i class="fas fa-check"></i> Gerar pedido e salvar nota');
        mostrou = true;
        if (!$modal.hasClass('show')) $modal.modal('show');
    }

    /* ---------- modo existente ---------- */

    function carregar() {
        var g = grupos[posicao], pedidoId = (g.pedido_ids || [])[0];
        $('.nm-grupo').text(grupos.length > 1 ? 'Nota ' + (posicao + 1) + ' de ' + grupos.length : '');
        $('.nm-sub').text('A nota manual ficará vinculada ao pedido. Não utiliza XML.');
        $('.nm-rodape').text('A nota parcial manterá o saldo pendente no pedido e na solicitação.');
        $('#nm-salvar').html('<i class="fas fa-check"></i> Salvar nota');
        $.getJSON(base() + '/pedido/entrada-nota/dados-manual', { pedido_id: pedidoId }).done(function (r) {
            dados = r;
            var pendentes = 0;
            $.each(r.itens, function (_, i) { if (i.saldo > 0 && (!filtro || filtro[i.pedido_item_id])) pendentes++; });
            if (!pendentes) { proximo(); return; }
            prepararTela(r.pedido, r.itens, function (n) { return '<b>Pedido ' + esc(r.pedido.nr_pedido) + ':</b> ' + n + ' item(ns) com saldo. O registro da nota pode ser parcial e não utiliza XML.'; });
            $('#nm-salvar').html('<i class="fas fa-check"></i> Salvar nota');
        }).fail(function () {
            Swal.fire({ type: 'error', title: 'Erro', text: 'Não foi possível carregar os dados do pedido.' });
        });
    }

    /* ---------- modo novo (pedido ainda nao existe) ---------- */

    function lerFormulario($form) {
        var itens = [], fornecedores = {}, erro = '';
        $('.selecionar-item:checked').each(function () {
            var $l = $(this).closest('tr'), m = String($(this).attr('name') || '').match(/itens\[(\d+)\]/), id = m ? m[1] : '';
            var q = numeroBr($l.find('.qtd-compra').val()), vu = numeroBr($l.find('.valor-unitario').val());
            var bruto = r2(q * vu), dv = numeroBr($l.find('.desconto-valor').val()), desc = r2($l.find('.desconto-tipo').val() === 'P' ? bruto * dv / 100 : dv);
            var forn = $l.find('.fornecedor-item').val() || $('#fornecedor_padrao_id').val();
            var fornTxt = $l.find('.fornecedor-item').val() ? $l.find('.fornecedor-item option:selected').text() : $('#fornecedor_padrao_id option:selected').text();
            fornecedores[forn] = fornTxt;
            itens.push({ pedido_item_id: id, descricao: $.trim($l.find('.item-descricao').text()), und: $.trim($l.find('.item-und').text()), qtd_pedido: q, qtd_recebida: 0, saldo: q, valor_unitario: q > 0 ? Math.round((bruto - desc) / q * 10000) / 10000 : 0, liquido: bruto - desc });
        });
        if (!itens.length) erro = 'Selecione ao menos um item.';
        else if (Object.keys(fornecedores).length > 1) erro = 'Para gerar o pedido e a nota juntos, todos os itens devem ser do mesmo fornecedor. Use <b>Gerar Pedidos</b> e depois <b>Receber Nota</b> em cada pedido.';
        return { itens: itens, fornecedor: fornecedores[Object.keys(fornecedores)[0]] || '', erro: erro };
    }

    function abrirNovo(opcoes) {
        var l = lerFormulario(opcoes.form);
        if (l.erro) { Swal.fire({ type: 'warning', title: 'Verifique os dados', html: l.erro }); return; }
        modo = 'novo'; filtro = null; ctx = opcoes; mostrou = false;
        montar();
        var liquido = 0;
        $.each(l.itens, function (_, i) { liquido += i.liquido; });
        dados = { pedido: { id: 0, nr_pedido: '', fornecedor: $.trim(l.fornecedor), cond_pgto: $('input[name="cond_pgto"]').val() || '', frete: Math.max(0, numeroBr($('#frete_total').val())), liquido: r2(liquido), frete_cobrado: 0 }, itens: l.itens };
        $('.nm-grupo').text('');
        $('.nm-sub').text('O pedido ainda não foi criado: ele será gerado junto com a nota ao salvar. Não utiliza XML.');
        $('.nm-rodape').text('O pedido e a nota só são gravados ao clicar em "Gerar pedido e salvar nota".');
        prepararTela(dados.pedido, dados.itens, function (n) { return '<b>Pedido a gerar:</b> 1 fornecedor, ' + n + ' item(ns). A nota pode ser parcial: o saldo continua pendente no pedido e na solicitação.'; });
    }

    /* ---------- validar / salvar ---------- */

    function validar() {
        if (!$.trim($('#nm-nota').val())) return 'Informe o número da nota.';
        if (!$.trim($('#nm-serie').val())) return 'Informe a série da nota.';
        if (!$('#nm-emissao').val()) return 'Informe a data de emissão.';
        if (!$('#nm-entrada').val()) return 'Informe a data de entrada.';
        var algum = false, erro = '';
        $('#nm-itens tr').each(function () {
            var q = numero($(this).find('.nm-qtd').val()), saldo = parseFloat($(this).data('saldo'));
            if (q > saldo + 0.0005) erro = 'Quantidade maior que o saldo do item.';
            else if (q > 0) { algum = true; if (numero($(this).find('.nm-unit').val()) <= 0) erro = 'Informe o valor unitário do item.'; }
        });
        if (erro) return erro;
        if (!algum) return 'Informe quantidade maior que zero em pelo menos um item.';
        if ($('#nm-parcelas').is(':checked')) {
            var soma = 0;
            $('#nm-parcelas-corpo tr').each(function () {
                var v = numero($(this).find('.nm-pv').val());
                if (!$(this).find('.nm-pd').val() || v <= 0) erro = 'Informe vencimento e valor em todas as parcelas.';
                soma += v;
            });
            if (erro) return erro;
            if (Math.abs(r2(soma) - totalNota()) >= 0.005) return 'A soma das parcelas (R$ ' + br(soma) + ') deve ser igual ao total da nota (R$ ' + br(totalNota()) + ').';
        }
        return '';
    }

    function coletar() {
        var itens = [], parcelas = [];
        $('#nm-itens tr').each(function () {
            itens.push({ pedido_item_id: $(this).data('id'), qtd: numero($(this).find('.nm-qtd').val()), valor_unitario: numero($(this).find('.nm-unit').val()) });
        });
        $('#nm-parcelas-corpo tr').each(function () {
            if ($(this).find('.nm-pv').length) parcelas.push({ data_vencimento: $(this).find('.nm-pd').val(), valor: numero($(this).find('.nm-pv').val()) });
        });
        return { itens: itens, parcelas: parcelas };
    }

    function salvar() {
        var erro = validar();
        if (erro) { Swal.fire({ type: 'warning', title: 'Verifique os dados', text: erro }); return; }
        var c = coletar(), $btn = $('#nm-salvar'), rotulo = $btn.html();
        $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');

        var comum = { nr_nota: $.trim($('#nm-nota').val()), nr_serie: $.trim($('#nm-serie').val()), dt_emissao: $('#nm-emissao').val(), dt_chegada: $('#nm-entrada').val(),
            obs: $.trim($('#nm-obs').val()), gerar_parcelas: $('#nm-parcelas').is(':checked') ? 1 : 0, id_conta: $('#conta_padrao_id').val() || '' };
        var req;
        if (modo === 'novo') {
            var fd = ctx.data;
            Array.from(fd.keys()).forEach(function (k) { if (/^(parcelas|itens_nota)\[/.test(k)) fd.delete(k); });
            $.each(comum, function (k, v) { fd.set(k, v); });
            fd.set('cond_pgto', $.trim($('#nm-cond').val()));
            fd.set('fluxo', 'receber_nota');
            fd.set('_token', token());
            $.each(c.itens, function (_, i) { fd.set('itens_nota[' + i.pedido_item_id + '][qtd]', i.qtd); fd.set('itens_nota[' + i.pedido_item_id + '][valor_unitario]', i.valor_unitario); });
            $.each(c.parcelas, function (k, p) { fd.set('parcelas[' + k + '][data_vencimento]', p.data_vencimento); fd.set('parcelas[' + k + '][valor]', p.valor); });
            req = $.ajax({ url: ctx.url, type: 'POST', dataType: 'json', data: fd, processData: false, contentType: false, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
        } else {
            req = $.ajax({ url: base() + '/pedido/entrada-nota/salvar-manual', type: 'POST', dataType: 'json', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                data: $.extend({ _token: token(), pedido_id: dados.pedido.id, cond_pagamento: $.trim($('#nm-cond').val()), itens: c.itens, parcelas: c.parcelas }, comum) });
        }
        req.done(function (r) {
            var ok = modo === 'novo' ? r.type === 'success' : r.status === 'success';
            if (!ok) { $btn.prop('disabled', false).html(rotulo); Swal.fire({ type: 'error', title: 'Nota não salva', html: r.html || r.message || 'Não foi possível salvar a nota.' }); return; }
            // Modal fecha antes; o Swal abre acima de tudo e a tela so atualiza no OK.
            schmittSwalAposModal($modal, { type: 'success', title: 'Processo concluído', html: r.html || esc(r.message) }, proximo);
        }).fail(function (xhr) {
            $btn.prop('disabled', false).html(rotulo);
            var r = xhr.responseJSON || {};
            Swal.fire({ type: 'error', title: 'Nota não salva', html: r.html || r.message || 'Não foi possível salvar a nota.' });
        });
    }

    function proximo() {
        if (modo === 'existente') {
            posicao++;
            if (posicao < grupos.length) { carregar(); return; }
            if (!mostrou) {
                Swal.fire({ type: 'info', title: 'Nada a receber', text: grupos.length > 1 ? 'Todos os pedidos desta solicitação já foram recebidos por completo.' : 'Este pedido já foi recebido por completo.' });
                return;
            }
        }
        location.reload();
    }

    function fechar() { $modal.modal('hide'); }

    window.SchmittNotaManual = {
        abrir: function (resposta) {
            modo = 'existente'; filtro = resposta.filtro || null;
            grupos = (resposta.grupos_entrada && resposta.grupos_entrada.length) ? resposta.grupos_entrada : [{ pedido_ids: resposta.pedido_ids || [] }];
            posicao = 0; mostrou = false;
            montar();
            carregar();
        },
        abrirNovo: abrirNovo
    };
})(window.jQuery);
