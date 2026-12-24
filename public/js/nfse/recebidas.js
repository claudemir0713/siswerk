/* NFS-e recebidas: lista, detalhe e busca no Ambiente Nacional. Toda ação no servidor mostra "processando". */
(function ($) {
    'use strict';

    var N = window.NFR;
    if (!N || !N.instalado) { return; }

    var pagina = 1, paginas = 1, notas = [], buscando = false;

    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    function br(n) { return Number(n || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function dt(s) { return s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) + '/' + String(s).slice(0, 4) : ''; }
    function cnpj(d) { d = String(d || ''); return d.length === 14 ? d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5') : d; }
    function msgErro(x) {
        var j = x.responseJSON || {};
        if (j.mensagem) { return j.mensagem; }
        if (x.status === 403) { return 'Você não tem permissão para esta operação.'; }
        if (x.status === 419) { return 'Sessão expirada. Atualize a página.'; }
        return 'Erro inesperado (HTTP ' + x.status + ').';
    }

    /* ---------- lista ---------- */
    function kpi(icone, rotulo, valor, cls) { return '<div class="nfr-kpi ' + (cls || '') + '"><i class="fas ' + icone + '"></i><div><small>' + rotulo + '</small><b title="' + valor + '">' + valor + '</b></div></div>'; }
    function indicadores(r) {
        var v = function (x) { return r ? 'R$ ' + br(x) : '—'; };
        $('#nfrKpis').html(kpi('fa-file-alt', 'Notas no filtro', r ? Number(r.total).toLocaleString('pt-BR') : '—') + kpi('fa-coins', 'Valor dos serviços', v(r && r.soma)) +
            kpi('fa-percentage', 'Retenções e descontos', v(r && Math.max(0, r.soma - r.soma_liquido)), 'ambar') + kpi('fa-hand-holding-usd', 'Valor líquido', v(r && r.soma_liquido), 'verde') + kpi('fa-balance-scale', 'CBS', v(r && r.soma_cbs), 'roxo'));
    }
    function cor(texto) { var s = 0; String(texto || '').split('').forEach(function (c) { s += c.charCodeAt(0); }); return 'c' + (s % 6); }
    function situacao(n) {
        if (Number(n.cancelada) === 1) { return '<span class="nfr-st ruim"><i class="fas fa-ban"></i> Cancelada</span>'; }
        if (n.lancamento) { return '<span class="nfr-st ok" title="' + (n.lancamento.onde === 'nota' ? 'Nota de compra ID ' : 'Lançamento no financeiro nº ') + esc(n.lancamento.id) + '"><i class="fas fa-check"></i> ' + (n.lancamento.onde === 'nota' ? 'Lançada' : 'No financeiro') + '</span>'; }
        return n.lancamento === null ? '<button type="button" class="nfr-entrar nfr-entrada" data-id="' + n.id + '" title="Gerar a nota de compra e o financeiro"><i class="fas fa-sign-in-alt"></i> Dar entrada</button>' : '';
    }
    function linha(n, i) {
        var retido = Math.round((Number(n.valor_servico || 0) - Number(n.valor_liquido || 0)) * 100) / 100, obra = numeroObra(n.descricao);
        return '<tr data-i="' + i + '" tabindex="0" title="Ver detalhes" class="' + (Number(n.cancelada) === 1 ? 'cancelada' : '') + '">' +
            '<td><span class="nfr-num">' + esc(n.numero) + '</span><span class="nfr-sub">' + dt(n.dh_emissao) + '</span></td>' +
            '<td><div class="nfr-prest"><span class="nfr-bola ' + cor(n.prestador_cnpj) + '">' + esc(iniciais(n.prestador_nome)) + '</span><div><b>' + esc(n.prestador_nome || 'Prestador não identificado') + '</b><span class="nfr-sub">' + esc(cnpj(n.prestador_cnpj)) + '</span></div></div></td>' +
            '<td><div class="nfr-desc">' + esc(n.descricao) + '</div><div class="nfr-tags">' + (n.municipio ? '<span class="nfr-tag"><i class="fas fa-map-marker-alt"></i> ' + esc(n.municipio) + '</span>' : '') + (obra ? '<span class="nfr-tag obra"><i class="fas fa-hard-hat"></i> CNO ' + esc(obra) + '</span>' : '') + '</div></td>' +
            '<td class="num"><span class="nfr-v">' + br(n.valor_servico) + '</span></td>' +
            '<td class="num"><span class="nfr-liq">' + br(n.valor_liquido) + '</span>' + (retido > 0 ? '<span class="nfr-ret">retido ' + br(retido) + '</span>' : '') + '</td>' +
            '<td class="num">' + (Number(n.valor_cbs) ? '<span class="nfr-v">' + br(n.valor_cbs) + '</span>' : '<span class="nfr-nada">—</span>') + '</td>' +
            '<td><div class="nfr-acoes">' + situacao(n) + '<a class="nfr-ico nfr-xml" href="' + N.url.base + '/' + n.id + '/xml" title="Baixar o XML" aria-label="Baixar o XML"><i class="fas fa-file-code"></i></a></div></td></tr>';
    }
    function mensagem(icone, texto, cls) { return '<tr><td colspan="7" class="nfr-vazio ' + (cls || '') + '"><i class="fas ' + icone + '"></i>' + texto + '</td></tr>'; }
    function esqueleto() {
        var h = '';
        for (var i = 0; i < 6; i++) { h += '<tr>' + new Array(8).join('<td><span class="nfr-osso"></span></td>') + '</tr>'; }
        return h;
    }

    var pedido = 0;
    function carregar() {
        var meu = ++pedido, $f = $('#fFiltrar');
        $f.prop('disabled', true).find('i').attr('class', 'fas fa-spinner fa-spin');
        $('#nfrLista').html(esqueleto());
        marcarAtalho();
        $.getJSON(N.url.dados, { busca: $.trim($('#fBusca').val()), de: $('#fDe').val(), ate: $('#fAte').val(), ativas: $('#fAtivas').is(':checked') ? 1 : 0, pagina: pagina })
            .done(function (r) {
                if (meu !== pedido) { return; }
                notas = r.notas; pagina = r.pagina; paginas = r.paginas;
                indicadores(r);
                $('#nfrLista').html($.map(notas, function (n, i) { return linha(n, i); }).join('') || mensagem('fa-inbox', 'Nenhuma nota encontrada. Ajuste os filtros ou use "Buscar novas notas".'));
                $('#nfrResumo').text(r.total ? 'Mostrando ' + ((pagina - 1) * 50 + 1) + '–' + ((pagina - 1) * 50 + notas.length) + ' de ' + r.total + ' nota(s) · totais sem as canceladas' : '');
                $('#nfrPag').text(pagina + ' / ' + paginas);
                $('#nfrAnt').prop('disabled', pagina <= 1);
                $('#nfrProx').prop('disabled', pagina >= paginas);
                var c = r.controle;
                $('#nfrControle').text(c ? 'Última busca ' + dt(c.ultima_consulta) + ' às ' + String(c.ultima_consulta).slice(11, 16) + ' · NSU ' + c.ultimo_nsu : 'Nunca consultado');
            })
            .fail(function (x) { if (meu === pedido) { indicadores(null); $('#nfrLista').html(mensagem('fa-exclamation-triangle', esc(msgErro(x)), 'erro')); } })
            .always(function () { if (meu === pedido) { $f.prop('disabled', false).find('i').attr('class', 'fas fa-filter'); } });
    }

    /* ---------- atalhos de período ---------- */
    function iso(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function periodo(p) {
        if (p === 'tudo') { return ['', '']; }
        var h = new Date(), m = h.getMonth() - (p === 'anterior' ? 1 : 0);
        return [iso(new Date(h.getFullYear(), m, 1)), iso(new Date(h.getFullYear(), m + 1, 0))];
    }
    function marcarAtalho() {
        $('#nfrAtalhos button').each(function () { var p = periodo($(this).data('p')); $(this).toggleClass('on', p[0] === $('#fDe').val() && p[1] === $('#fAte').val()); });
    }

    function buscar() {
        if (buscando) { return; }
        buscando = true;
        $('#nfrBuscar').prop('disabled', true);
        var total = 0, inicio = Date.now();
        function fim() { buscando = false; $('#nfrBuscar').prop('disabled', false); pagina = 1; carregar(); }
        Swal.fire({ title: 'Buscando no Ambiente Nacional…', text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); } });
        (function passo() {
            $.ajax({ url: N.url.buscar, method: 'POST', dataType: 'json', headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } })
                .done(function (r) {
                    total += r.notas;
                    if (r.mais) {
                        var c = Swal.getContent();
                        if (c) { $(c).find('#swal2-content').addBack('#swal2-content').text(total + ' nota(s) recebida(s) · NSU ' + r.ultimo_nsu + ' · ' + Math.round((Date.now() - inicio) / 1000) + ' s'); }
                        setTimeout(passo, 1500);
                        return;
                    }
                    UI.aviso('success', 'Pronto', total ? total + ' nota(s) recebida(s).' : 'Nenhuma nota nova.');
                    fim();
                })
                .fail(function (x) { UI.aviso('error', 'A busca parou', (total ? total + ' nota(s) já gravada(s). ' : '') + msgErro(x)); fim(); });
        })();
    }

    /* ---------- detalhe ---------- */
    function numeroObra(texto) { var m = /\bCNO\b\D{0,20}(\d{2}\.\d{3}\.\d{5}\/\d{2})/i.exec(texto || ''); return m ? m[1] : null; }
    function btnCopiar(texto, rotulo) { return '<button type="button" class="nfr-copiar" data-copiar="' + esc(texto) + '" title="' + rotulo + '" aria-label="' + rotulo + '"><i class="far fa-copy"></i></button>'; }
    function chip(icone, rotulo, valor, extra) { return '<div class="nfr-chip"><i class="fas ' + icone + '"></i><div><span class="nfr-rot">' + rotulo + '</span><b>' + esc(valor || '—') + '</b></div>' + (extra || '') + '</div>'; }
    function cartao(rotulo, valor, nota, cls) { return '<div class="nfr-valor ' + (cls || '') + '"><span class="nfr-rot">' + rotulo + '</span><b><i>R$</i>' + br(valor) + '</b><em>' + nota + '</em></div>'; }
    function pct(parte, total) { return Number(total) ? br(Number(parte || 0) * 100 / Number(total)) + '%' : '—'; }
    function iniciais(nome) { var p = $.trim(String(nome || '')).split(/\s+/); return ((p[0] || '?').charAt(0) + (p.length > 1 ? p[1].charAt(0) : '')).toUpperCase(); }
    /* só muda a quebra de linha: "RÓTULO ........ R$ 1,00" vira uma linha "RÓTULO: R$ 1,00"; o texto é o da nota */
    function organizar(texto) {
        return $.trim(String(texto || '').replace(/\s*\.{4,}\s*((?:R\$\s*)?\d[\d.]*(?:,\d+)?\s*%?)\s*/g, ': $1\n').replace(/\s*\|\s*|[ \t]{2,}/g, '\n'));
    }
    function detalhe(n) {
        var bruto = Number(n.valor_servico || 0), liquido = Number(n.valor_liquido || 0), retido = Math.max(0, Math.round((bruto - liquido) * 100) / 100);
        var obra = numeroObra(n.descricao);
        var h = Number(n.cancelada) === 1 ? '<div class="nfr-aviso ruim"><i class="fas fa-ban"></i> Esta nota está cancelada.</div>' : '';
        if (n.lancamento) {
            h += '<div class="nfr-aviso ok"><i class="fas fa-check-circle"></i> ' + (n.lancamento.onde === 'nota' ? 'Lançada em Notas de Compra (ID ' : 'Lançada no Financeiro (nº ') + esc(n.lancamento.id) + ')</div>';
        }
        h += '<div class="nfr-bloco"><div class="nfr-emit"><div class="nfr-avatar">' + esc(iniciais(n.prestador_nome)) + '</div><div class="quem"><span class="nfr-rot">Prestador</span><b>' + esc(n.prestador_nome || 'Prestador não identificado') + '</b>' +
            '<span>' + (n.prestador_cnpj ? 'CNPJ ' + esc(cnpj(n.prestador_cnpj)) + btnCopiar(n.prestador_cnpj, 'Copiar CNPJ') : 'CNPJ não informado') + '</span></div></div>' +
            '<div class="nfr-chips">' + chip('fa-calendar-day', 'Emissão', $.trim(dt(n.dh_emissao) + ' ' + String(n.dh_emissao || '').slice(11, 16))) + chip('fa-calendar-check', 'Competência', dt(n.competencia)) + chip('fa-map-marker-alt', 'Município', n.municipio) +
            (obra ? chip('fa-hard-hat', 'CNO da obra', obra, btnCopiar(obra, 'Copiar CNO')) : '') + '</div></div>';
        h += '<div class="nfr-resumo">' + cartao('Valor do serviço', bruto, 'bruto da nota') + cartao('Retenções e descontos', retido, retido ? pct(retido, bruto) + ' do serviço' : 'nada retido', retido ? 'ret' : 'zero') + cartao('Valor líquido', liquido, 'a pagar ao prestador', 'liq') + '</div>';
        h += '<div class="nfr-bloco">' + (bruto ? '<div class="nfr-barra"><span class="l" style="width:' + Math.min(100, liquido * 100 / bruto) + '%"></span><span class="r" style="width:' + Math.min(100, retido * 100 / bruto) + '%"></span></div>' : '') +
            '<div class="nfr-legenda"><span><i style="background:#22a06b"></i>Líquido ' + pct(liquido, bruto) + ' &nbsp; <i style="background:#eaa23a"></i>Retido ' + pct(retido, bruto) + '</span>' +
            '<span class="cbs">CBS R$ ' + br(n.valor_cbs) + (Number(n.valor_cbs) && bruto ? ' · ' + pct(n.valor_cbs, bruto) : '') + '</span></div></div>';
        h += '<div class="nfr-bloco"><span class="nfr-rot">Descrição do serviço</span><div class="nfr-texto">' + esc(organizar(n.descricao) || 'Sem descrição.') + '</div></div>';
        return h + '<div class="nfr-bloco nfr-chave"><div><span class="nfr-rot">Chave de acesso</span><div class="mono">' + esc(String(n.chave || '').replace(/(.{4})(?=.)/g, '$1 ')) + '</div></div>' + btnCopiar(n.chave, 'Copiar chave de acesso') + '</div>';
    }
    function titulo(texto, sub) { $('#mNotaTitulo').html('<span class="ico"><i class="fas fa-file-invoice-dollar"></i></span><span>' + esc(texto) + '<small>' + esc(sub) + '</small></span>'); }
    /* rodapé do modal: o XML é sempre o da nota aberta; "Dar entrada" só no detalhe de nota ainda não lançada */
    function rodape(id, podeEntrar) {
        $('#mNotaXml').attr('href', N.url.base + '/' + id + '/xml');
        $('#mNotaEntrada').data('id', id).prop('hidden', !podeEntrar);
        $('#eAbrir').data('id', id).prop('hidden', true);
    }
    $('#nfrLista').on('click', 'tr[data-i]', function (e) {
        if ($(e.target).closest('a, button').length) { return; }
        var n = notas[$(this).data('i')];
        titulo('NFS-e nº ' + n.numero, 'Nota de serviço recebida');
        $('#mNotaCorpo').html(detalhe(n)).scrollTop(0);
        rodape(n.id, Number(n.cancelada) !== 1 && n.lancamento === null);
        $('#mNota').modal('show');
    });
    $('#nfrLista').on('keydown', 'tr[data-i]', function (e) { if (e.which === 13 && e.target === this) { $(this).trigger('click'); } });
    $('#mNotaCorpo').on('click', '.nfr-copiar', function () { UI.copiar($(this)); });
    /* ---------- dar entrada ---------- */
    function processando(titulo) {
        Swal.fire({ title: titulo, text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); } });
    }
    function opcoes(lista, sel) {
        return '<option value=""></option>' + $.map(lista, function (o) { return '<option value="' + o.id + '"' + (Number(sel) === Number(o.id) ? ' selected' : '') + '>' + esc(o.descricao) + '</option>'; }).join('');
    }
    function campo(id, rotulo, lista, sel, cls) {
        return '<div class="nfe-campo ' + (cls || '') + '"><label class="nfr-rot" for="' + id + '">' + rotulo + ' *</label><select class="form-control form-control-sm sem-chosen" id="' + id + '" data-placeholder="Selecione ou digite para buscar">' + opcoes(lista, sel) + '</select></div>';
    }
    function parcela(p) {
        return '<div class="nfe-linha nfe-parc"><span class="nfe-n"></span>' +
            '<input class="form-control form-control-sm p-dpl" maxlength="13" aria-label="Duplicata" value="' + esc(p.dpl) + '">' +
            '<input type="date" class="form-control form-control-sm p-venc" aria-label="Vencimento" min="' + esc($('#eEmissao').val()) + '" value="' + esc(p.vencimento) + '">' +
            '<input type="number" step="0.01" min="0" class="form-control form-control-sm p-valor" aria-label="Valor" value="' + Number(p.valor || 0).toFixed(2) + '">' +
            '<button type="button" class="p-del" title="Remover parcela" aria-label="Remover parcela"><i class="fas fa-trash-alt"></i></button></div>';
    }
    function centavos() {
        var s = 0;
        $('#eParcelas .p-valor').each(function () { s += Math.round(Number(this.value || 0) * 100); });
        return { soma: s, total: Math.round(Number($('#eTotal').val()) * 100) };
    }
    function soma() {
        var c = centavos(), dif = c.total - c.soma;
        $('#eParcelas .nfe-n').each(function (i) { $(this).text(i + 1); });
        $('#eParcelas .p-del').prop('disabled', $('#eParcelas .nfe-parc').length < 2);
        $('#eSoma').attr('class', 'nfe-soma ' + (dif ? 'ruim' : 'ok')).html('<span><i class="fas ' + (dif ? 'fa-exclamation-triangle' : 'fa-check-circle') + '"></i> ' +
            (dif ? (dif > 0 ? 'Faltam R$ ' : 'Sobram R$ ') + br(Math.abs(dif) / 100) : 'Parcelas conferem com a nota') + '</span><b>R$ ' + br(c.soma / 100) + ' <small>de R$ ' + br(c.total / 100) + '</small></b>');
        $('#eAbrir').prop('disabled', dif !== 0);
    }
    /* parcela nova: já vem com o que falta, 30 dias depois da última */
    function novaParcela() {
        var c = centavos(), qtd = $('#eParcelas .nfe-parc').length, ultimo = $('#eParcelas .p-venc').last().val(), venc = '';
        if (ultimo) { var d = new Date(ultimo + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + 30); venc = d.toISOString().slice(0, 10); }
        $('#eParcelas').append(parcela({ dpl: ($('#eNumero').val() + '/' + (qtd + 1)).slice(0, 13), vencimento: venc, valor: Math.max(0, c.total - c.soma) / 100 }));
        soma();
    }
    function montarEntrada(r) {
        var n = r.nota, f = r.fornecedor, s = r.sugestao, bruto = Number(n.total || 0), liquido = Number(n.liquido || 0), retido = Math.max(0, Math.round((bruto - liquido) * 100) / 100);
        var aviso = r.lancamento ? '<div class="nfr-aviso ruim"><i class="fas fa-exclamation-circle"></i> Esta nota já tem lançamento (' + (r.lancamento.onde === 'nota' ? 'nota de compra ID ' : 'financeiro nº ') + esc(r.lancamento.id) + ').</div>' : '';
        var forn = f && f.eh_fornecedor ? '<div class="nfe-forn ok"><i class="fas fa-check-circle"></i> <span>Fornecedor cadastrado: <b>' + esc(f.razao) + '</b></span></div>'
            : '<label class="nfe-forn pend"><input type="checkbox" id="eCad"> <span>' + (f ? 'Marcar o cadastro existente como fornecedor' : 'Cadastrar o prestador como fornecedor') + ' *</span></label>';
        titulo('Dar entrada · NFS-e nº ' + n.numero, 'Gera a nota de compra e o financeiro');
        $('#mNotaCorpo').html(aviso +
            '<input type="hidden" id="eTotal" value="' + bruto + '"><input type="hidden" id="eNumero" value="' + esc(n.numero) + '"><input type="hidden" id="eEmissao" value="' + esc(n.emissao) + '">' +
            '<div class="nfr-bloco"><div class="nfr-emit"><div class="nfr-avatar">' + esc(iniciais(n.prestador)) + '</div><div class="quem"><span class="nfr-rot">Prestador · emissão ' + dt(n.emissao) + '</span><b>' + esc(n.prestador || 'Prestador não identificado') + '</b><span>CNPJ ' + esc(cnpj(n.cnpj)) + '</span></div></div>' +
            forn + (n.descricao ? '<div class="nfr-texto nfe-desc">' + esc(organizar(n.descricao)) + '</div>' : '') + '</div>' +
            '<div class="nfr-resumo">' + cartao('Valor do serviço', bruto, 'total a lançar') + cartao('Retenções e descontos', retido, retido ? pct(retido, bruto) + ' do serviço' : 'nada retido', retido ? 'ret' : 'zero') + cartao('Valor líquido', liquido, 'a pagar ao prestador', 'liq') + '</div>' +
            '<div class="nfr-bloco"><h6 class="nfe-sec"><i class="fas fa-tags"></i> Classificação</h6><div class="nfe-campos">' + campo('eProd', 'Produto (serviço)', r.servicos, s.produto, 'largo') + campo('eCa', 'Centro de custo', r.centros, s.ca) + campo('eConta', 'Conta', r.contas, s.conta) + '</div></div>' +
            '<div class="nfr-bloco"><h6 class="nfe-sec"><i class="fas fa-calendar-alt"></i> Parcelas<button type="button" id="eMais"><i class="fas fa-plus"></i> Adicionar parcela</button></h6>' +
            '<div class="nfe-linha nfe-cab"><span>#</span><span>Duplicata</span><span>Vencimento</span><span>Valor (R$)</span><span></span></div>' +
            '<div id="eParcelas"></div><div id="eSoma"></div>' +
            (retido && liquido > 0 ? '<div class="nfe-dica"><i class="fas fa-info-circle"></i> A parcela "RET" é a diferença entre o valor e o líquido (retenções). Confira o vencimento dela.</div>' : '') + '</div>').scrollTop(0);
        $('#eParcelas').html($.map(r.parcelas, parcela).join(''));
        $('#eProd, #eCa, #eConta').chosen({ width: '100%', search_contains: true, no_results_text: 'Nada encontrado para' });
        rodape(n.id, false);
        $('#eAbrir').prop('hidden', !!r.lancamento || !!n.cancelada);
        soma();
    }
    function abrirEntrada() {
        var id = $(this).data('id');
        processando('Preparando a entrada…');
        $.getJSON(N.url.base + '/' + id + '/entrada').done(function (r) { Swal.close(); montarEntrada(r); $('#mNota').modal('show'); })
            .fail(function (x) { UI.aviso('error', 'Não foi possível', msgErro(x)); });
    }
    $('#nfrLista').on('click', '.nfr-entrada', abrirEntrada);
    $('#mNotaEntrada').on('click', abrirEntrada);
    $('#mNotaCorpo').on('input', '.p-valor', soma)
        .on('click', '#eMais', novaParcela)
        .on('click', '.p-del', function () { if ($('#eParcelas .nfe-parc').length > 1) { $(this).closest('.nfe-parc').remove(); soma(); } })
        .on('change', '.nfe-campo select, #eCad', function () { $(this).closest('.nfe-campo, .nfe-forn').removeClass('falta'); });
    $('#eAbrir').on('click', function () {
        var $b = $(this), id = $b.data('id');
        var dados = { produto: $('#eProd').val(), ca: $('#eCa').val(), conta: $('#eConta').val(), cadastrar_fornecedor: $('#eCad').is(':checked') ? 1 : 0,
            parcelas: $('#eParcelas .nfe-parc').map(function () { return { dpl: $(this).find('.p-dpl').val(), vencimento: $(this).find('.p-venc').val(), valor: $(this).find('.p-valor').val() }; }).get() };
        $('.nfe-campo').each(function () { $(this).toggleClass('falta', !$(this).find('select').val()); });
        $('.nfe-forn.pend').toggleClass('falta', !dados.cadastrar_fornecedor);
        if ($('#mNotaCorpo .falta').length) { UI.aviso('warning', 'Preencha os campos', 'Confira os campos destacados em vermelho.'); return; }
        $b.prop('disabled', true);
        processando('Abrindo a nota de compra…');
        $.ajax({ url: N.url.base + '/' + id + '/entrada', method: 'POST', dataType: 'json', contentType: 'application/json', data: JSON.stringify(dados), headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } })
            .done(function (r) { window.location.href = r.url; })
            .fail(function (x) {
                var j = x.responseJSON || {};
                UI.aviso('error', 'Não foi possível', j.errors ? j.errors[Object.keys(j.errors)[0]][0] : msgErro(x));
                $b.prop('disabled', false);
            });
    });

    $('#nfrBuscar').on('click', buscar);
    $('#fFiltrar').on('click', function () { pagina = 1; carregar(); });
    $('#fBusca').on('keydown', function (e) { if (e.which === 13) { pagina = 1; carregar(); } });
    $('#nfrAnt').on('click', function () { pagina--; carregar(); });
    $('#nfrProx').on('click', function () { pagina++; carregar(); });
    $('#fDe, #fAte, #fAtivas').on('change', function () { pagina = 1; carregar(); });
    $('#nfrAtalhos').on('click', 'button', function () { var p = periodo($(this).data('p')); $('#fDe').val(p[0]); $('#fAte').val(p[1]); pagina = 1; carregar(); });

    /* a tela abre no mês corrente */
    var mes = periodo('mes');
    $('#fDe').val(mes[0]);
    $('#fAte').val(mes[1]);

    indicadores(null);
    carregar();
})(jQuery);
