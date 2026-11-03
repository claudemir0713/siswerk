/* Pedido de compra: abas "Pedido e itens" e "Notas e recebimentos" (jQuery/AJAX). */
jQuery(function ($) {
    var $p = $('#prc');
    if (!$p.length) { return; }
    var D = $p.data(), dados = null;

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function n3(v) { return Number(v || 0).toLocaleString('pt-BR', { maximumFractionDigits: 3 }); }
    function brl(v) { return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function dt(s) { return s && s.length >= 10 ? s.substr(8, 2) + '/' + s.substr(5, 2) + '/' + s.substr(0, 4) : (s || ''); }
    function dth(s) { return s ? dt(s) + ' ' + s.substr(11, 5) : ''; }
    function erros(xhr) { var j = xhr && xhr.responseJSON; return (j && j.erros) ? j.erros : ['Falha de comunicação com o servidor.']; }
    function swalErro(t, m) { Swal.fire({ title: t, html: '<div style="text-align:left">' + $.map(m, function (x) { return '<div>' + esc(x) + '</div>'; }).join('') + '</div>', type: 'error', icon: 'error' }); }

    $p.on('click', '.prc-tabs .nfn-tab', function () { aba($(this).data('aba')); });
    function aba(a) {
        $p.find('.prc-tabs .nfn-tab').removeClass('on').filter('[data-aba="' + a + '"]').addClass('on');
        $p.find('.prc-aba').removeClass('on').filter('[data-aba="' + a + '"]').addClass('on');
    }

    function carregar() {
        return $.getJSON(D.urlDados).done(function (r) { dados = r; render(r); }).fail(function (xhr) { swalErro('Pedido', erros(xhr)); });
    }

    function render(r) {
        var p = r.pedido, s = r.resumo;
        $('#prcNr').text(p.nr_pedido || p.id);
        $('#prcStatus').attr('class', 'prc-status ' + p.status).text(p.rotulo);
        $('#prcSub').text((p.fornecedor || '') + (p.centro_custo ? ' · ' + p.centro_custo : '') + (p.obra ? ' · ' + p.obra : ''));
        $('#prcEncerrar').toggle(p.status !== 'ENCERRADO');
        $('#prcReabrir').toggle(p.status === 'ENCERRADO');
        $('#prcQtdNotas').text(s.notas || '');

        $('#prcCards').html(
            card('Notas vinculadas', s.notas, 'fa-receipt') + card('Faturado', brl(s.faturado), 'fa-dollar-sign') +
            card('Saldo a faturar', brl(s.saldo_valor), 'fa-hourglass-half') + card('Recebido (itens)', s.percentual + '%', 'fa-boxes') +
            card('Divergências', s.divergencias, 'fa-exclamation-triangle'));

        $('#prcDados').html(
            kv('Fornecedor', p.fornecedor) + kv('Centro de custo', p.centro_custo) + kv('Obra / etapa', [p.obra, p.etapa].filter(Boolean).join(' / ')) +
            kv('Data do pedido', dt(p.data_pedido)) + kv('Total do pedido', brl(p.total)) + (p.obs ? kv('Observações', p.obs) : ''));

        $('#prcTabPedido').html('<thead><tr><th>Produto</th><th>Und</th><th class="r">Qtd pedida</th><th class="r">Valor unit.</th><th class="r">Total</th></tr></thead><tbody>' +
            $.map(r.itens, function (i) { return '<tr><td><b>' + i.produto_id + '</b> ' + esc(i.descricao) + '</td><td>' + esc(i.und) + '</td><td class="r">' + n3(i.pedida) + '</td><td class="r">' + brl(i.valor_unit) + '</td><td class="r">' + brl(i.valor_total) + '</td></tr>'; }).join('') + '</tbody>');

        $('#prcTabItens').html('<thead><tr><th>Produto</th><th>Und</th><th class="r">Pedida</th><th class="r">Recebida</th><th class="r">Saldo</th><th>Atendimento</th><th>Notas</th></tr></thead><tbody>' +
            $.map(r.itens, function (i) {
                var pct = i.pedida > 0 ? Math.min(100, i.recebida / i.pedida * 100) : 0;
                var cls = i.excesso > 0 ? 'exc' : (i.saldo <= 0 && i.recebida > 0 ? 'ok' : '');
                return '<tr><td><b>' + i.produto_id + '</b> ' + esc(i.descricao) + '</td><td>' + esc(i.und) + '</td><td class="r">' + n3(i.pedida) + '</td><td class="r">' + n3(i.recebida) +
                    (i.excesso > 0 ? ' <span class="nfm-badge warn">+' + n3(i.excesso) + '</span>' : '') + '</td><td class="r"><b>' + n3(i.saldo) + '</b></td>' +
                    '<td><div class="prc-barra ' + cls + '"><i style="width:' + pct + '%"></i></div></td><td>' +
                    (i.notas.length ? $.map(i.notas, function (x) { return '<a href="' + D.urlNota + '/' + x.nfc_id + '">NF ' + esc(x.nr_nota) + '</a> (' + n3(x.qtd) + ')'; }).join(', ') : '<span class="prc-vazio">sem nota</span>') + '</td></tr>';
            }).join('') + '</tbody>');

        $('#prcNotas').html(r.notas.length ? $.map(r.notas, notaHtml).join('') : '<div class="prc-vazio">Nenhuma nota vinculada a este pedido ainda.</div>');

        $('#prcDiverg').html(r.divergencias.length ? $.map(r.divergencias, function (d) {
            return '<div class="prc-diverg"><b>' + esc(d.tipo) + '</b> — NF ' + esc(d.nr_nota) + ' · ' + esc(d.descricao) + '<br>' + esc(d.detalhe) + (d.justificativa ? '<br><i>Justificativa: ' + esc(d.justificativa) + '</i>' : '') + '</div>';
        }).join('') : '<div class="prc-vazio">Nenhuma divergência registrada.</div>');

        $('#prcHist').html(r.historico.length ? $.map(r.historico, function (h) {
            return '<li class="' + esc(h.evento) + '"><b>' + esc(rotuloEvento(h.evento)) + '</b> — ' + esc(h.descricao) + '<small>' + dth(h.data) + (h.usuario ? ' · ' + esc(h.usuario) : '') + '</small></li>';
        }).join('') : '<li><span class="prc-vazio">Sem eventos ainda.</span></li>');
    }

    function rotuloEvento(e) {
        return { NF_VINCULADA: 'Nota vinculada', NF_EDITADA: 'Nota editada', NF_EXCLUIDA: 'Nota excluída', NF_DESVINCULADA: 'Nota desvinculada', STATUS: 'Situação', ENCERRADO: 'Encerrado', REABERTO: 'Reaberto', ANEXO: 'Anexo' }[e] || e;
    }
    function card(t, v, ic) { return '<div class="nfm-card nfm-metric"><div><small>' + t + '</small><strong>' + v + '</strong></div><span class="nfm-icon"><i class="fas ' + ic + '"></i></span></div>'; }
    function kv(k, v) { return '<div><small>' + k + '</small>' + esc(v || '—') + '</div>'; }

    function notaHtml(n) {
        var parc = n.financeiro.parcelas.length ? '<table class="prc-mini">' + $.map(n.financeiro.parcelas, function (x) {
            return '<tr><td>' + esc(x.dpl) + '</td><td>' + dt(x.vencimento) + '</td><td class="r">' + brl(x.valor) + '</td><td>' + (x.pago ? '<span class="nfm-badge ok">paga</span>' : '<span class="nfm-badge warn">aberta</span>') + '</td></tr>';
        }).join('') + '<tr><td colspan="2"><b>Total</b></td><td class="r"><b>' + brl(n.financeiro.total) + '</b></td><td></td></tr></table>' : '<div class="prc-vazio">Sem lançamentos financeiros.</div>';
        var anexos = n.anexos.length ? $.map(n.anexos, function (a) {
            return '<div class="prc-anexo"><i class="far fa-file-pdf"></i><a href="' + D.urlBaixar + '/' + a.id + '" target="_blank">' + esc(a.nome) + '</a><small>' + Math.round(a.tamanho / 1024) + ' KB</small><button type="button" class="x" data-anexo="' + a.id + '" title="Remover PDF"><i class="fas fa-times"></i></button></div>';
        }).join('') : '<div class="prc-vazio">Nenhum PDF/DANFE anexado.</div>';
        return '<div class="prc-nota"><div class="prc-nota-topo">' +
            '<div><small>Nota</small><b>NF ' + esc(n.nr_nota) + '</b></div><div><small>Emissão</small>' + dt(n.dt_emissao) + '</div><div><small>Chegada</small>' + dt(n.dt_chegada) + '</div>' +
            '<div><small>Valor da nota</small><b>' + brl(n.vl_total) + '</b></div><div><small>Neste pedido</small><b>' + brl(n.valor_do_pedido) + '</b> (' + n.itens_vinculados + ' item(ns))</div>' +
            '<div><small>Origem</small><span class="nfm-badge ' + (n.origem === 'XML' ? 'info' : 'manual') + '">' + n.origem + '</span></div>' +
            (n.outros_pedidos.length ? '<div><small>Também atende</small>' + esc(n.outros_pedidos.join(', ')) + '</div>' : '') +
            '<div class="gap"><a class="nfm-btn light sm" href="' + D.urlNota + '/' + n.id + '"><i class="far fa-edit"></i> Abrir nota</a><button type="button" class="nfm-btn light sm prc-add-pdf" data-nfc="' + n.id + '"><i class="fas fa-paperclip"></i> Anexar PDF</button></div></div>' +
            '<div class="prc-nota-corpo"><div><h6>Financeiro desta nota</h6>' + parc + '</div><div><h6>XML e DANFE/PDF</h6>' +
            (n.chave ? '<div class="prc-anexo"><i class="fas fa-file-code"></i> XML fiscal arquivado · <small style="word-break:break-all">' + esc(n.chave) + '</small></div>' : '<div class="prc-vazio">Nota sem XML (lançamento manual).</div>') + anexos + '</div></div></div>';
    }

    /* anexos PDF */
    var nfcAnexo = null;
    $p.on('click', '.prc-add-pdf', function () { nfcAnexo = $(this).data('nfc'); $('#prcArquivo').val('').trigger('click'); });
    $('#prcArquivo').on('change', function () {
        if (!this.files.length || !nfcAnexo) { return; }
        var fd = new FormData();
        $.each(this.files, function (i, f) { fd.append('arquivos[]', f); });
        $.ajax({ url: D.urlAnexos + '/' + nfcAnexo, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' })
            .done(function (r) {
                carregar().done(function () { aba('notas'); });
                var msg = r.erros && r.erros.length ? r.erros : null;
                Swal.fire({ title: r.salvos + ' PDF(s) anexado(s)', html: msg ? $.map(msg, esc).join('<br>') : '', type: msg ? 'warning' : 'success', icon: msg ? 'warning' : 'success' });
            })
            .fail(function (xhr) { var j = xhr.responseJSON || {}; swalErro('Anexo não enviado', j.erros || ['Falha no envio.']); });
    });
    $p.on('click', '.prc-anexo .x', function () {
        var id = $(this).data('anexo');
        Swal.fire({ title: 'Remover o PDF?', text: 'O XML fiscal e a nota não são afetados.', type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Remover', cancelButtonText: 'Voltar' }).then(function (r) {
            if (!(r && (r.value || r.isConfirmed))) { return; }
            $.post(D.urlExcluirAnexo, { id: id }).done(function () { carregar().done(function () { aba('notas'); }); });
        });
    });

    /* encerrar / reabrir (justificativa obrigatoria) */
    function pedeJustificativa(titulo, url) {
        Swal.fire({ title: titulo, input: 'textarea', inputPlaceholder: 'Justificativa (obrigatória)', showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Voltar',
            inputValidator: function (v) { return !$.trim(v) ? 'Informe a justificativa.' : null; } })
            .then(function (r) {
                if (!(r && (r.value || r.isConfirmed)) || !$.trim(r.value)) { return; }
                $.post(url, { justificativa: r.value }).done(function () { carregar(); }).fail(function (xhr) { swalErro('Não foi possível concluir', erros(xhr)); });
            });
    }
    $('#prcEncerrar').on('click', function () { pedeJustificativa('Encerrar o pedido?', D.urlEncerrar); });
    $('#prcReabrir').on('click', function () { pedeJustificativa('Reabrir o pedido?', D.urlReabrir); });

    carregar().done(function () { if (/[?&]aba=notas/.test(location.search)) { aba('notas'); } });
});
