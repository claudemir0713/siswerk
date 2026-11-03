/* Cobrança bancária (Inter, Itaú, Bradesco e Caixa): abas, geração de boleto, detalhe, alteração, cancelamento, pendências, configuração e auditoria.
 * Tudo por AJAX (jQuery) sem recarregar a página; avisos em SweetAlert (UI.aviso), que fica acima dos modais.
 * Nenhuma credencial passa por aqui: a configuração só informa SE estão gravadas. Regras e validações são do servidor. */
(function ($) {
    'use strict';

    var C = window.CBB;
    if (!C || !C.instalado) { return; }

    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    function br(n) { return n == null || n === '' ? '' : Number(n).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function dt(iso) { return iso ? String(iso).slice(8, 10) + '/' + String(iso).slice(5, 7) + '/' + String(iso).slice(0, 4) : ''; }
    function val(id) { return $.trim($(id).val()); }

    var CLASSE = { registrado: 'azul', liquidado: 'verd', vencido: 'verm', cancelado: 'cinza', erro: 'verm', pendente_envio: 'amar', processando: 'azul', simulado: 'amar', indefinido: 'amar', enviando: 'amar', rascunho: 'cinza', liquidando: 'amar' };
    var CLASSE2 = { processando: 'azul' };
    function banco(p) { p = p || 'bradesco'; return '<span class="cbb-banco ' + p + '">' + esc((C.provedores && C.provedores[p]) || p) + '</span>'; }
    function sel(st, rotulo) { return '<span class="cbb-st ' + (CLASSE[st] || 'cinza') + '">' + esc(rotulo) + '</span>'; }

    /* ---------- AJAX ---------- */
    function msgErro(xhr) {
        var j = xhr.responseJSON || {};
        if (j.mensagem) { return j.mensagem; }
        if (j.errors) { return j.errors[Object.keys(j.errors)[0]][0]; }
        if (xhr.status === 403) { return 'Você não tem permissão para esta operação.'; }
        if (xhr.status === 419) { return 'Sessão expirada. Atualize a página.'; }
        if (xhr.status === 429) { return 'Muitas tentativas seguidas. Aguarde um instante.'; }
        return 'Erro inesperado (HTTP ' + xhr.status + ').';
    }
    function chamar(metodo, url, dados) {
        return $.ajax({
            url: url, method: metodo, dataType: 'json', data: metodo === 'GET' ? dados : JSON.stringify(dados || {}), contentType: metodo === 'GET' ? undefined : 'application/json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
        });
    }
    function falha(xhr) { return UI.aviso('error', 'Não foi possível concluir', msgErro(xhr)); }
    /** Mostra o resultado do servidor: sucesso, aviso (resultado incerto/pendente) ou erro. */
    function resultado(r) { return UI.aviso(r.ok ? 'success' : (r.aviso ? 'warning' : 'error'), r.ok ? 'Pronto' : (r.aviso ? 'Atenção' : 'Não concluído'), r.mensagem); }

    /* ---------- abas ---------- */
    var carregadas = {};
    function abrirAba(aba) {
        $('#cbbAbas .nav-link').removeClass('active').filter('[data-aba="' + aba + '"]').addClass('active');
        $('.cbb-pane').prop('hidden', true);
        $('#pane-' + aba).prop('hidden', false);
        carregar(aba);
    }
    function carregar(aba) {
        ({ resumo: carregarResumo, boletos: carregarBoletos, pendencias: carregarPendencias, liquidacoes: carregarLiquidacoes, auditoria: carregarAuditoria, config: pintarConfig }[aba] || $.noop)();
    }
    $('#cbbAbas').on('click', '.nav-link', function (e) { e.preventDefault(); abrirAba($(this).data('aba')); });

    function dados(aba, filtro) { return chamar('GET', C.url.dados + '/' + aba, filtro); }

    /* ---------- visão geral ---------- */
    function kpi(rot, valor, nota, cls) { return '<div class="cbb-kpi ' + (cls || '') + '"><small>' + rot + '</small><b>' + valor + '</b><span>' + nota + '</span></div>'; }
    function carregarResumo() {
        dados('resumo').done(function (r) {
            var k = r.kpis;
            $('#rsKpis').html(
                kpi('Em aberto', 'R$ ' + br(k.aberto.valor), k.aberto.qtd + ' boleto(s) registrado(s)') +
                kpi('Liquidados no mês', 'R$ ' + br(k.liquidado_mes.valor), k.liquidado_mes.qtd + ' recebimento(s)', 'verd') +
                kpi('Vencidos', 'R$ ' + br(k.vencidos.valor), k.vencidos.qtd + ' boleto(s) exigem atenção', 'amar') +
                kpi('Pendências', k.pendencias, k.pendentes_envio ? k.pendentes_envio + ' boleto(s) aguardando envio/confirmação' : 'Divergências para tratar', 'verm'));
            badge(k.pendencias);
            var max = Math.max.apply(null, r.meses.map(function (m) { return m.valor; }).concat([1]));
            $('#rsMeses').html(r.meses.map(function (m) {
                return '<div class="cbb-barra" style="height:' + Math.max(3, m.valor / max * 100) + '%"><b>' + (m.valor ? Math.round(m.valor / 1000) + ' mil' : '') + '</b><span>' + esc(m.rotulo) + '</span></div>';
            }).join(''));
            $('#rsAtividade').html(r.atividade.length ? r.atividade.map(function (e) {
                return '<div class="cbb-hist"><b>' + esc(e.operacao) + '</b> · ' + esc(e.mensagem || '') + '<br><small>' + esc(e.quando) + ' · ' + esc(e.usuario || e.origem) + '</small></div>';
            }).join('') : '<div class="text-muted">Sem atividade ainda.</div>');
            $('#rsProximos').html(r.proximos.length ? r.proximos.map(function (t) {
                return '<tr class="cbb-abrir" data-id="' + t.id + '" style="cursor:pointer"><td>' + esc(t.cliente) + '</td><td>' + t.fluxo_n + '</td><td>' + esc(t.nosso_numero) + '</td><td>' + dt(t.vencimento) + '</td><td class="num">R$ ' + br(t.valor) + '</td></tr>';
            }).join('') : '<tr><td colspan="5" class="text-muted text-center">Nenhum boleto a vencer.</td></tr>');
        }).fail(falha);
    }
    function badge(n) { $('#cbbBadgePend').text(n).prop('hidden', !n); }

    /* ---------- boletos ---------- */
    function carregarBoletos() {
        carregarSemBoleto();
        dados('boletos', { provedor: $('#bqProv').val(), q: val('#bqQ'), status: $('#bqStatus').val(), de: $('#bqDe').val(), ate: $('#bqAte').val() }).done(function (r) {
            $('#bqCorpo').html(r.itens.length ? r.itens.map(function (t) {
                return '<tr><td>' + (C.pode.cancelar && t.excluivel ? '<input type="checkbox" class="bq-marca" value="' + t.id + '">' : '') + '</td><td><b>' + esc(t.cliente) + '</b><br>' + banco(t.provedor) + '</td><td>' + t.fluxo_n + '</td><td>' + esc(t.nosso_numero || (t.codigo_externo ? 'aguardando o banco' : '')) + '</td><td>' + dt(t.emissao) + '</td><td>' + dt(t.vencimento) + '</td>' +
                    '<td class="num">R$ ' + br(t.valor) + '</td><td>' + sel(t.status, t.status_rotulo) + '</td><td class="text-right"><button class="btn btn-outline-primary btn-sm cbb-abrir" data-id="' + t.id + '"><i class="fas fa-search"></i> Abrir</button></td></tr>';
            }).join('') : '<tr><td colspan="9" class="text-muted text-center py-3">Nenhum boleto encontrado.</td></tr>');
            $('#bqTodos').prop('checked', false); bqMarcados();
            $('#bqRodape').text(r.total > r.itens.length ? 'Mostrando ' + r.itens.length + ' de ' + r.total + '. Refine os filtros.' : r.total + ' boleto(s).');
        }).fail(falha);
    }
    function bqMarcados() { var n = $('.bq-marca:checked').length; $('#bqExcluir').prop('hidden', !n).html('<i class="fas fa-trash"></i> Excluir selecionados (' + n + ')'); }
    $(document).on('change', '.bq-marca', bqMarcados);
    $('#bqTodos').on('change', function () { $('.bq-marca').prop('checked', this.checked); bqMarcados(); });
    $('#bqExcluir').on('click', function () {
        var ids = $('.bq-marca:checked').map(function () { return Number(this.value); }).get(), $b = $(this);
        UI.confirmar('Excluir ' + ids.length + ' boleto(s)?', 'Nenhum deles foi enviado ao banco. Os registros somem da lista e os títulos continuam em aberto para gerar outro boleto.', 'Excluir').then(function (ok) {
            if (!ok) { return; }
            $b.prop('disabled', true);
            chamar('POST', C.url.base + '/boletos/excluir-lote', { ids: ids }).done(function (r) { resultado(r).then(carregarBoletos); }).fail(falha).always(function () { $b.prop('disabled', false); });
        });
    });
    $('#bqFiltrar').on('click', carregarBoletos);
    $('#bqQ').on('keydown', function (e) { if (e.which === 13) { carregarBoletos(); } });

    /* ---------- detalhe ---------- */
    var atual = null;
    $(document).on('click', '.cbb-abrir', function () { abrirBoleto($(this).data('id')); });

    function abrirBoleto(id) {
        chamar('GET', C.url.base + '/boletos/' + id).done(function (r) {
            var b = r.boleto; atual = b;
            $('#dNosso').html(banco(b.provedor) + (b.provedor === 'inter' ? ' <span class="cbb-banco inter">BolePix</span> ' : ' ') + esc(b.nosso_numero || b.codigo_externo || ''));
            var rg = b.regras || {}, p = b.pagador || {};
            var h = '<div class="row"><div class="col-md-6"><div class="cbb-previa">' +
                lin('Situação', sel(b.status, b.status_rotulo) + (b.status_banco ? ' <small class="text-muted">' + esc(b.status_banco) + '</small>' : '')) +
                lin('Cliente', esc(b.cliente)) + lin('Título financeiro', b.fluxo_n) + lin('Seu número', esc(b.seu_numero || '')) + lin('Emissão', dt(b.emissao)) + lin('Vencimento', dt(b.vencimento)) +
                lin('Valor', 'R$ ' + br(b.valor)) + (b.valor_pago ? lin('Pago', 'R$ ' + br(b.valor_pago) + ' em ' + dt(b.data_pagamento)) : '') + lin('Tentativas de envio', b.tentativas) + '</div></div>' +
                '<div class="col-md-6"><div class="cbb-previa">' + lin('Multa', rg.multa ? br(rg.multa.percentual) + '% após ' + rg.multa.dias + ' dia(s)' : '—') + lin('Juros', rg.juros ? br(rg.juros.percentual) + '% a.m. após ' + rg.juros.dias + ' dia(s)' : '—') +
                lin('Desconto', rg.desconto ? (rg.desconto.tipo === 'percentual' ? br(rg.desconto.valor) + '%' : 'R$ ' + br(rg.desconto.valor)) + ' até ' + dt(rg.desconto.data) : '—') + lin('Abatimento', rg.abatimento ? 'R$ ' + br(rg.abatimento) : '—') +
                lin('Endereço', esc([p.logradouro, p.numero, p.bairro, p.municipio, p.uf].filter(Boolean).join(', '))) + '</div></div></div>' +
                (b.linha_digitavel ? '<div class="mt-2"><label class="small font-weight-bold mb-0">Linha digitável</label><div class="input-group input-group-sm"><input class="form-control" id="dLinha" readonly value="' + esc(b.linha_digitavel) + '"><div class="input-group-append"><button class="btn btn-outline-secondary" id="dCopiar"><i class="fas fa-copy"></i> Copiar</button></div></div></div>' : '') +
                '<h6 class="mt-3 mb-1 small font-weight-bold">Histórico</h6>' + (b.eventos.length ? b.eventos.map(function (e) {
                    return '<div class="cbb-hist"><b>' + esc(e.operacao) + '</b> ' + sel(e.resultado === 'sucesso' ? 'liquidado' : (e.resultado === 'erro' ? 'erro' : 'indefinido'), e.resultado) + ' ' + esc(e.mensagem || '') + '<br><small>' + esc(e.quando) + ' · ' + esc(e.usuario || e.origem) + (e.http ? ' · HTTP ' + e.http : '') + '</small></div>';
                }).join('') : '<div class="text-muted small">Sem eventos.</div>');
            $('#dCorpo').html(h);
            if (b.pix_copia_cola) {
                $('#dCorpo').append('<div class="cbb-qr mt-3"><div class="qr" id="dQr"></div><div style="flex:1;min-width:220px"><label class="small font-weight-bold mb-0">Pix Copia e Cola</label><div class="input-group input-group-sm"><input class="form-control" id="dPix" readonly value="' + esc(b.pix_copia_cola).replace(/"/g, '&quot;') + '"><div class="input-group-append"><button class="btn btn-outline-secondary" id="dCopiarPix"><i class="fas fa-copy"></i> Copiar Pix</button></div></div><small class="text-muted">QR Code Pix da cobrança</small></div></div>');
                if (window.QRCode) { try { new QRCode(document.getElementById('dQr'), { text: b.pix_copia_cola, width: 150, height: 150, correctLevel: QRCode.CorrectLevel.M }); } catch (e) { $('#dQr').remove(); } }
            }
            var inter = b.provedor === 'inter', itau = b.provedor === 'itau';

            var st = b.status, ativo = st === 'registrado', pend = ['pendente_envio', 'indefinido', 'enviando'].indexOf(st) >= 0, f = '';
            var rotuloCancelar = inter ? 'Cancelar cobrança' : 'Cancelar boleto';
            if (C.pode.consultar && (ativo || pend || st === 'liquidado' || st === 'processando')) { f += '<button class="btn btn-outline-secondary btn-sm cbb-op" data-op="consultar"><i class="fas fa-sync-alt"></i> Consultar' + (inter ? '' : ' / 2ª via') + '</button>'; }
            if (C.pode.imprimir && (inter ? (ativo || st === 'liquidado') : (b.linha_digitavel && (ativo || st === 'liquidado' || (itau && st === 'simulado'))))) { f += '<a class="btn btn-outline-secondary btn-sm" target="_blank" href="' + C.url.base + '/boletos/' + b.id + '/imprimir"><i class="fas fa-print"></i> ' + (inter ? 'PDF do Inter' : (itau ? 'Ficha de compensação' : 'Imprimir')) + '</a>'; }
            if (C.pode.liquidar && inter && ativo && (C.contasInter || []).some(function (x) { return x.id === b.config_id && x.ambiente === 'sandbox'; })) { f += '<button class="btn btn-outline-warning btn-sm cbb-simular"><i class="fas fa-vial"></i> Simular pagamento (sandbox)</button>'; }
            if (C.pode.gerar && (st === 'pendente_envio' || st === 'indefinido')) { f += '<button class="btn btn-outline-primary btn-sm cbb-op" data-op="reenviar"><i class="fas fa-redo"></i> Reenviar</button>'; }
            if (C.pode.alterar && ativo && !itau && b.provedor !== 'caixa') { f += '<button class="btn btn-outline-primary btn-sm" id="dAlterar"><i class="fas fa-edit"></i> Alterar</button>'; }
            if (C.pode.cancelar && (ativo || st === 'pendente_envio' || st === 'processando')) { f += '<button class="btn btn-outline-danger btn-sm cbb-op" data-op="cancelar"><i class="fas fa-ban"></i> ' + rotuloCancelar + '</button>'; }
            if (C.pode.cancelar && b.excluivel) { f += '<button class="btn btn-outline-danger btn-sm" id="dExcluir"><i class="fas fa-trash"></i> Excluir</button>'; }
            $('#dRodape').html(f + '<button class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Fechar</button>');
            $('#mBoleto').modal('show');
        }).fail(falha);
    }
    function lin(a, b) { return '<div class="linha"><span class="text-muted">' + a + '</span><span>' + b + '</span></div>'; }

    $(document).on('click', '#dCopiar', function () {
        var t = $('#dLinha').val();
        (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).catch(function () { $('#dLinha').trigger('select'); document.execCommand('copy'); });
        Swal.fire({ toast: true, position: 'top-end', type: 'success', title: 'Linha digitável copiada', showConfirmButton: false, timer: 1600 });
    });

    $(document).on('click', '#dExcluir', function () {
        var b = atual, $btn = $(this);
        UI.confirmar('Excluir este boleto?', 'Ele nunca foi enviado ao banco. O registro some da lista e o título continua em aberto para gerar outro boleto.', 'Excluir').then(function (ok) {
            if (!ok) { return; }
            $btn.prop('disabled', true);
            chamar('DELETE', C.url.base + '/boletos/' + b.id).done(function (r) { resultado(r).then(function () { $('#mBoleto').modal('hide'); recarregarAtual(); }); })
                .fail(falha).always(function () { $btn.prop('disabled', false); });
        });
    });
    $(document).on('click', '.cbb-op', function () {
        var op = $(this).data('op'), b = atual, $btn = $(this);
        var rodar = function () {
            $btn.prop('disabled', true);
            chamar('POST', C.url.base + '/boletos/' + b.id + '/' + op).done(function (r) { resultado(r).then(function () { $('#mBoleto').modal('hide'); recarregarAtual(); }); })
                .fail(falha).always(function () { $btn.prop('disabled', false); });
        };
        if (op === 'cancelar') {
            UI.confirmar('Cancelar o boleto?', 'É um CANCELAMENTO BANCÁRIO: o boleto deixa de poder ser pago no banco. O título continua em aberto no financeiro (nenhuma baixa é feita). Para cobrar de novo, gere outro boleto.', 'Cancelar boleto').then(function (ok) { if (ok) { rodar(); } });
        } else { rodar(); }
    });


    $(document).on('click', '#dCopiarPix', function () {
        var t = $('#dPix').val();
        (navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).catch(function () { $('#dPix').trigger('select'); document.execCommand('copy'); });
        Swal.fire({ toast: true, position: 'top-end', type: 'success', title: 'Pix Copia e Cola copiado', showConfirmButton: false, timer: 1600 });
    });
    $(document).on('click', '.cbb-simular', function () {
        var $b = $(this).prop('disabled', true), id = atual.id;
        UI.confirmar('Simular pagamento no sandbox?', 'O sandbox do Inter marca a cobrança como paga e dispara o callback. O sistema confirma no Inter e baixa o título pelo serviço financeiro (ou abre pendência).', 'Simular').then(function (ok) {
            if (!ok) { $b.prop('disabled', false); return; }
            chamar('POST', C.url.base + '/boletos/' + id + '/simular-pagamento', { com: 'BOLETO' }).done(function (r) { resultado(r).then(function () { $('#mBoleto').modal('hide'); recarregarAtual(); }); }).fail(falha).always(function () { $b.prop('disabled', false); });
        });
    });
    function recarregarAtual() { var a = $('#cbbAbas .nav-link.active').data('aba'); carregar(a); }

    /* ---------- alterar ---------- */
    $(document).on('click', '#dAlterar', function () {
        var b = atual, rg = b.regras || {};
        $('#aNosso').text(b.nosso_numero);
        $('#aVenc').val(b.vencimento); $('#aAbat').val(rg.abatimento || ''); $('#aMultaP').val(rg.multa ? rg.multa.percentual : ''); $('#aJurosP').val(rg.juros ? rg.juros.percentual : '');
        $('#aDescTipo').val(rg.desconto ? rg.desconto.tipo : 'valor'); $('#aDescVal').val(rg.desconto ? rg.desconto.valor : ''); $('#aDescData').val(rg.desconto ? rg.desconto.data : '');
        $('#aAbat,#aMultaP,#aJurosP,#aDescTipo,#aDescVal,#aDescData').prop('disabled', b.provedor === 'inter');
        $('#mBoleto').modal('hide');
        $('#mBoleto').one('hidden.bs.modal', function () { $('#mAlterar').modal('show'); });
    });
    $('#aSalvar').on('click', function () {
        var b = atual, rg = b.regras || {}, d = {};
        if (val('#aVenc') && val('#aVenc') !== b.vencimento) { d.vencimento = val('#aVenc'); }
        if (val('#aAbat') !== '' && Number(val('#aAbat')) !== Number(rg.abatimento || 0)) { d.abatimento = Number(val('#aAbat')); }
        if (val('#aMultaP') !== '' && (!rg.multa || Number(val('#aMultaP')) !== Number(rg.multa.percentual))) { d.multa = { percentual: Number(val('#aMultaP')), dias: rg.multa ? rg.multa.dias : 1 }; }
        if (val('#aJurosP') !== '' && (!rg.juros || Number(val('#aJurosP')) !== Number(rg.juros.percentual))) { d.juros = { percentual: Number(val('#aJurosP')), dias: rg.juros ? rg.juros.dias : 1 }; }
        if (val('#aDescVal') !== '' && Number(val('#aDescVal')) > 0) { d.desconto = { tipo: $('#aDescTipo').val(), valor: Number(val('#aDescVal')), data: val('#aDescData') || null }; }
        if (!Object.keys(d).length) { return UI.aviso('info', 'Nada a alterar', 'Mude ao menos um campo.'); }
        var $b = $(this).prop('disabled', true);
        chamar('PUT', C.url.base + '/boletos/' + b.id, d).done(function (r) { resultado(r).then(function () { $('#mAlterar').modal('hide'); recarregarAtual(); }); }).fail(falha).always(function () { $b.prop('disabled', false); });
    });

    /* ---------- gerar boleto ---------- */
    var escolhido = null, elegiveis = {};
    $('#cbbGerar').on('click', function () {
        escolhido = null; $('#gPasso1').prop('hidden', false); $('#gPasso2').prop('hidden', true); $('#gConferir,#gRegistrar').prop('hidden', true);
        $('#gBusca').val(''); buscarElegiveis(); $('#mGerar').modal('show');
    });
    function buscarElegiveis() {
        $('#gLista').html('<tr><td colspan="4" class="text-muted text-center">Buscando…</td></tr>');
        chamar('GET', C.url.elegiveis, { q: val('#gBusca') }).done(function (r) {
            elegiveis = {};
            $('#gLista').html(r.itens.length ? r.itens.map(function (t) {
                elegiveis[t.n] = t;
                return '<tr class="cbb-elegivel" data-n="' + t.n + '"><td>' + esc(t.cliente) + '</td><td>' + esc(t.nf || '') + ' / ' + esc(t.dpl || '') + '</td><td>' + dt(t.vencimento) + '</td><td class="text-right">R$ ' + br(t.valor) + '</td></tr>';
            }).join('') : '<tr><td colspan="4" class="text-muted text-center">Nenhum título a receber em aberto sem boleto.</td></tr>');
        }).fail(falha);
    }
    $('#gBuscar').on('click', buscarElegiveis);
    $('#gBusca').on('keydown', function (e) { if (e.which === 13) { e.preventDefault(); buscarElegiveis(); } });

    $(document).on('click', '.cbb-elegivel', function () {
        escolhido = elegiveis[$(this).data('n')];
        var c = C.config || {};
        $('#gTitulo').text(escolhido.cliente + ' · título ' + escolhido.n + ' · R$ ' + br(escolhido.valor));
        $('#gVenc').val(escolhido.vencimento >= C.hoje ? escolhido.vencimento : C.hoje); $('#gSeu').val(escolhido.dpl || escolhido.nf || '');
        $('#gMultaP,#gJurosP').val(''); $('#gMsg').val(c.instrucao_padrao || '');
        $('#gDescVal,#gDescData,#gAbat,#gLogr,#gNum,#gComp,#gCep,#gBairro,#gMun,#gUf').val(''); $('#gDescTipo').val('valor');
        $('#gErros,#gPrevia').prop('hidden', true).empty();
        popularContas(); avisoCadastro();
        $('#gPasso1').prop('hidden', true); $('#gPasso2').prop('hidden', false); $('#gConferir').prop('hidden', false); $('#gRegistrar').prop('hidden', true);
        conferir(true);
    });
    $('#gTrocar').on('click', function (e) { e.preventDefault(); $('#gPasso1').prop('hidden', false); $('#gPasso2').prop('hidden', true); $('#gConferir,#gRegistrar').prop('hidden', true); });

    var FALTAS = { 'Sem endereço': ['#gLogr'], 'Sem número': ['#gNum'], 'CEP inválido': ['#gCep'], 'Sem bairro': ['#gBairro'], 'Sem cidade/UF': ['#gMun', '#gUf'] }, CAMPOS_END = '#gLogr,#gNum,#gCep,#gBairro,#gMun,#gUf';
    function urlCadastro(t) { return t && t.cliente_id && C.url.cliente ? C.url.cliente.replace('__ID__', t.cliente_id) : ''; }
    /** Marca no modal o que ainda falta (campo vazio) e mostra o aviso com o caminho para corrigir no cadastro. */
    function avisoCadastro() {
        var p = (escolhido && escolhido.problemas) || [], u = urlCadastro(escolhido);
        $('.g-cad').attr('href', u || '#').prop('hidden', !u);
        $(CAMPOS_END).removeClass('is-invalid');
        var abertos = p.filter(function (x) { return !FALTAS[x] || FALTAS[x].some(function (s) { return !val(s); }); });
        abertos.forEach(function (x) { (FALTAS[x] || []).forEach(function (s) { if (!val(s)) { $(s).addClass('is-invalid'); } }); });
        $('#gFaltas').html(abertos.map(function (x) { return '<span class="sb-chip">' + esc(x) + '</span>'; }).join(''));
        $('#gDocNota').prop('hidden', abertos.indexOf('CPF/CNPJ inválido') < 0);
        $('#gAvisoCad').prop('hidden', !abertos.length);
    }
    $(document).on('input change', CAMPOS_END, function () { if (escolhido) { avisoCadastro(); } });
    /** Le o cadastro de novo. `limpar` descarta o que foi digitado no modal; sem limpar, o digitado vale e so os campos vazios recebem o cadastro. */
    function recarregarCadastro(limpar) {
        var $b = $('#gRecarregar').prop('disabled', true);
        if (limpar) { $(CAMPOS_END).val(''); }
        chamar('GET', C.url.elegiveis, { q: escolhido.dpl || escolhido.nf || '' }).done(function (r) {
            var novo = (r.itens || []).filter(function (x) { return x.n === escolhido.n; })[0];
            if (novo) { escolhido.problemas = novo.problemas; }
            conferir(true); avisoCadastro();
        }).fail(falha).always(function () { $b.prop('disabled', false); });
    }
    $('#gRecarregar').on('click', function () { recarregarCadastro(true); });
    /* Depois de corrigir o cadastro em outra aba, ao voltar para esta a tela se atualiza sozinha (modal aberto: recarrega o endereço; senao: a lista). */
    var abriuCadastro = false;
    $(document).on('click', '.g-cad', function () { abriuCadastro = true; });
    var ultimaVolta = 0;
    function voltouDoCadastro() {
        var pend = sbLista.some(function (t) { return (t.problemas || []).length; });
        if (document.hidden || (!abriuCadastro && !pend) || Date.now() - ultimaVolta < 1500) { return; }   // focus e visibilitychange disparam juntos
        ultimaVolta = Date.now();
        var veioDoLink = abriuCadastro; abriuCadastro = false;
        if ($('#mGerar').hasClass('show')) { if (veioDoLink && escolhido) { recarregarCadastro(false); } } else if (!$('#pane-boletos').prop('hidden')) { carregarSemBoleto(); }
    }
    $(window).on('focus', voltouDoCadastro); $(document).on('visibilitychange', voltouDoCadastro);
    $('#mGerar').on('hidden.bs.modal', function () { if (!$('#pane-boletos').prop('hidden')) { carregarSemBoleto(); } });   // o que foi corrigido no cadastro some da lista de pendentes
    function popularContas() {
        var l = C.contasAtivas || [];
        $('#gConta').html(l.map(function (c) { return '<option value="' + c.id + '" data-prov="' + c.provedor + '">' + esc(c.rotulo) + (c.ambiente === 'sandbox' || c.ambiente === 'homologacao' ? ' — teste' : '') + '</option>'; }).join(''));
        $('#gContaNota').html(l.length ? '' : '<span class="text-danger">Nenhuma conta bancária ativa. Configure e ative uma na aba Configuração bancária.</span>');
        notaConta();
    }
    function notaConta() {
        var p = $('#gConta option:selected').data('prov');
        $('#gContaNota').html(p ? banco(p) + (p === 'inter' ? ' <span class="cbb-banco inter">BolePix</span> boleto + Pix; emissão assíncrona' : (p === 'itau' ? ' ficha gerada pelo sistema; baixa por consulta agendada' : (p === 'caixa' ? ' registro na hora; baixa financeira depende do retorno CNAB' : ' boleto registrado na hora'))) : $('#gContaNota').html());
    }
    $(document).on('change', '#gConta', function () { notaConta(); $('#gRegistrar').prop('hidden', true); if (escolhido) { conferir(true); } });
    function entradaGerar() {
        var d = { n: escolhido.n, config_id: $('#gConta').val() || null, vencimento: val('#gVenc') || null, seu_numero: val('#gSeu') || null, multa_percentual: val('#gMultaP') || 0, juros_percentual: val('#gJurosP') || 0, abatimento: val('#gAbat') || 0, mensagem: val('#gMsg') || null };
        if (val('#gDescVal') !== '' && Number(val('#gDescVal')) > 0) { d.desconto = { tipo: $('#gDescTipo').val(), valor: Number(val('#gDescVal')), data: val('#gDescData') || null }; }
        var p = { logradouro: val('#gLogr'), numero: val('#gNum'), complemento: val('#gComp'), cep: val('#gCep'), bairro: val('#gBairro'), municipio: val('#gMun'), uf: val('#gUf') };
        d.pagador = {}; Object.keys(p).forEach(function (k) { if (p[k]) { d.pagador[k] = p[k]; } });
        return d;
    }
    function conferir(silencioso) {
        chamar('POST', C.url.previa, entradaGerar()).done(function (r) {
            var pg = r.pagador || {}, pl = r.payload || {};
            if (silencioso && r.regras) { $('#gMultaP').val(r.regras.multa.percentual); $('#gJurosP').val(r.regras.juros.percentual); }
            if (silencioso) { // primeira abertura: só preenche o endereço do cadastro para o usuário conferir
                $('#gLogr').val(pg.logradouro || ''); $('#gNum').val(pg.numero || ''); $('#gComp').val(pg.complemento || ''); $('#gCep').val(pg.cep || ''); $('#gBairro').val(pg.bairro || ''); $('#gMun').val(pg.municipio || ''); $('#gUf').val(pg.uf || '');
                avisoCadastro();
            }
            var erros = (r.erros || []).slice();
            $('#gErros').prop('hidden', !erros.length).html(erros.length ? '<b>Corrija antes de registrar:</b><ul class="mb-0 pl-3">' + erros.map(function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>' : '');
            if (silencioso) { $('#gErros').prop('hidden', true); return; }
            if (r.provedor === 'caixa') {
                var tx = (pl.TITULO || {}), px = tx.PAGADOR || {};
                $('#gPrevia').prop('hidden', false).html('<b>Prévia (o que será enviado à Caixa) <span class="cbb-banco caixa">Webservice XML</span></b>' +
                    lin('Pagador', esc(px.NOME || px.RAZAO_SOCIAL)) + lin('CPF/CNPJ', esc(px.CPF || px.CNPJ)) + lin('Número do documento', esc(tx.NUMERO_DOCUMENTO)) + lin('Vencimento', dt(tx.DATA_VENCIMENTO)) +
                    lin('Valor', esc(tx.VALOR)) + lin('Espécie', esc(tx.TIPO_ESPECIE)) + lin('Nosso número', '<i>' + (tx.NOSSO_NUMERO === '0' ? 'gerado pela Caixa' : 'reservado ao emitir (17 dígitos, inicia em 14)') + '</i>') +
                    (r.configuracao_pendente && r.configuracao_pendente.length ? '<div class="text-danger small mt-1">Configuração incompleta: ' + esc(r.configuracao_pendente.join('; ')) + '</div>' : ''));
                $('#gRegistrar').prop('hidden', !!erros.length);
                return;
            }
            if (r.provedor === 'itau') {
                var db = ((pl.data || {}).dado_boleto) || {}, ind = (db.dados_individuais_boleto || [{}])[0], pe = ((db.pagador || {}).pessoa) || {}, tp = pe.tipo_pessoa || {};
                $('#gPrevia').prop('hidden', false).html('<b>Prévia (o que será enviado ao Itaú) <span class="cbb-banco itau">API Boletos</span></b>' +
                    (r.etapa === 'validacao' ? '<div class="text-warning small">Etapa VALIDAÇÃO: é uma simulação, o boleto não será registrado.</div>' : '') +
                    lin('Pagador', esc(pe.nome_pessoa)) + lin('CPF/CNPJ', esc(tp.numero_cadastro_nacional_pessoa_juridica || tp.numero_cadastro_pessoa_fisica)) +
                    lin('Seu número', esc(ind.texto_seu_numero)) + lin('Vencimento', dt(ind.data_vencimento)) + lin('Valor (15+2)', esc(ind.valor_titulo)) + lin('Carteira / espécie', esc(db.codigo_carteira + ' / ' + db.codigo_especie)) +
                    lin('Beneficiário (agência+conta+DAC)', esc(((pl.data || {}).beneficiario || {}).id_beneficiario)) +
                    lin('Nosso número / código de barras', '<i>o nosso número é reservado ao emitir; linha digitável e código de barras vêm do Itaú</i>') +
                    (r.configuracao_pendente && r.configuracao_pendente.length ? '<div class="text-danger small mt-1">Configuração incompleta: ' + esc(r.configuracao_pendente.join('; ')) + '</div>' : ''));
                $('#gRegistrar').prop('hidden', !!erros.length);
                return;
            }
            if (r.provedor === 'inter') {
                var pg2 = pl.pagador || {};
                $('#gPrevia').prop('hidden', false).html('<b>Prévia (o que será enviado ao Inter) <span class="cbb-banco inter">BolePix</span></b>' +
                    lin('Pagador', esc(pg2.nome)) + lin('CPF/CNPJ', esc(pg2.cpfCnpj)) + lin('Endereço', esc([pg2.endereco, pg2.numero, pg2.bairro, pg2.cidade, pg2.uf].filter(Boolean).join(' · '))) + lin('CEP', esc(pg2.cep)) +
                    lin('Seu número', esc(pl.seuNumero)) + lin('Vencimento', dt(pl.dataVencimento)) + lin('Valor', 'R$ ' + br(pl.valorNominal)) + lin('Formas de recebimento', esc((pl.formasRecebimento || []).join(' + '))) +
                    lin('Multa', pl.multa ? pl.multa.taxa + '%' : '—') + lin('Juros (mora) a.m.', pl.mora ? pl.mora.taxa + '%' : '—') + lin('Desconto', pl.desconto ? pl.desconto.taxa + '% (' + pl.desconto.quantidadeDias + ' dia(s) antes)' : '—') +
                    lin('Nosso Número / código de barras / Pix', '<i>o Inter processa a emissão e devolve depois; a cobrança fica "Processando"</i>') +
                    (r.configuracao_pendente && r.configuracao_pendente.length ? '<div class="text-danger small mt-1">Configuração incompleta: ' + esc(r.configuracao_pendente.join('; ')) + '</div>' : ''));
                $('#gRegistrar').prop('hidden', !!erros.length);
                return;
            }
            $('#gPrevia').prop('hidden', false).html('<b>Prévia (o que será enviado ao Bradesco, já normalizado)</b>' +
                lin('Pagador', esc(pl.nomePagador)) + lin('Documento', esc(pl.nuCpfcnpjPagador)) + lin('Endereço', esc([pl.logradouroPagador, pl.nuLogradouroPagador, pl.bairroPagador, pl.municipioPagador, pl.ufPagador].join(' · '))) +
                lin('CEP', esc(pl.cepPagador + '-' + String(pl.complementoCepPagador).padStart(3, '0'))) + lin('Emissão / vencimento', esc(pl.dtEmissaoTitulo + ' → ' + pl.dtVencimentoTitulo)) + lin('Valor', 'R$ ' + br(pl.vlNominalTitulo)) +
                lin('Multa', pl.percentualMulta ? pl.percentualMulta + '% (dias enviados: ' + pl.qtdeDiasMulta + ')' : '—') + lin('Juros a.m.', pl.percentualJuros ? pl.percentualJuros + '% (dias enviados: ' + pl.qtdeDiasJuros + ')' : '—') +
                lin('Desconto', pl.vlDesconto1 || pl.percentualDesconto1 ? (pl.vlDesconto1 ? 'R$ ' + br(pl.vlDesconto1) : pl.percentualDesconto1 + '%') + ' até ' + esc(pl.dataLimiteDesconto1) : '—') +
                lin('Nosso Número / linha digitável', '<i>gerados pelo banco no registro</i>') + (r.configuracao_pendente && r.configuracao_pendente.length ? '<div class="text-danger small mt-1">Configuração incompleta: ' + esc(r.configuracao_pendente.join('; ')) + '</div>' : ''));
            $('#gRegistrar').prop('hidden', !!erros.length);
        }).fail(falha);
    }
    $('#gConferir').on('click', function () { conferir(false); });
    $('#gPasso2').on('input change', 'input,select', function () { $('#gRegistrar').prop('hidden', true); });

    $('#gRegistrar').on('click', function () {
        var $b = $(this).prop('disabled', true);   // evita clique repetido (o servidor também é idempotente)
        chamar('POST', C.url.registrar, entradaGerar()).done(function (r) {
            resultado(r).then(function () { $('#mGerar').modal('hide'); abrirAba('boletos'); });
        }).fail(falha).always(function () { $b.prop('disabled', false); });
    });


    /* ---------- a receber sem boleto: gerar direto da aba, um ou vários ---------- */
    var semBoleto = {}, sbLista = [], sbVer = 'todos', LIMITE_LOTE = 15;
    function linhaSemBoleto(t) {
        var pend = (t.problemas || []).length;
        return '<tr class="' + (pend ? 'sb-pend' : '') + '"><td>' + (pend ? '<i class="fas fa-exclamation-triangle text-warning" title="Faltam dados no cadastro do cliente"></i>' : '<input type="checkbox" class="sb-marca" value="' + t.n + '">') + '</td><td>' + esc(t.cliente) +
            (pend ? '<br>' + t.problemas.map(function (p) { return '<span class="sb-chip">' + esc(p) + '</span>'; }).join('') : '') + '</td><td>' + esc(t.nf || '') + ' / ' + esc(t.dpl || '') + '</td><td>' + dt(t.vencimento) + '</td><td class="num">R$ ' + br(t.valor) + '</td>' +
            '<td class="sb-acao">' + (pend ? '<button class="btn btn-warning btn-sm sb-ajustar" data-n="' + t.n + '" title="Completar os dados só neste boleto"><i class="fas fa-edit"></i> Corrigir</button>' : '<button class="btn btn-primary btn-sm sb-um" data-n="' + t.n + '"><i class="fas fa-barcode"></i> Gerar</button>') + '<button class="btn btn-outline-secondary btn-sm sb-ajustar" data-n="' + t.n + '" title="Abrir o boleto completo para ajustar vencimento, juros, desconto ou endereço"><i class="fas fa-sliders-h"></i> Ajustar</button>' + '</td></tr>';
    }
    function pintarSemBoleto() {
        var l = sbLista.filter(function (t) { var p = (t.problemas || []).length; return sbVer === 'todos' || (sbVer === 'aptos' ? !p : !!p); });
        $('#sbCorpo').html(l.length ? l.map(linhaSemBoleto).join('') : '<tr><td colspan="6" class="text-muted text-center py-3">' + (sbLista.length ? 'Nenhum título neste filtro.' : 'Nenhum título a receber sem boleto neste período. Use <b>Qualquer data</b> para ver sem filtro de data.') + '</td></tr>');
        $('#sbTodos').prop('checked', false); marcados();
    }
    function carregarSemBoleto() {
        if (!$('#sbCard').length) { return; }
        var l = C.contasAtivas || [], atual = $('#sbConta').val();
        $('#sbConta').html(l.length ? l.map(function (c) { return '<option value="' + c.id + '">' + esc(c.rotulo) + (c.ambiente === 'sandbox' || c.ambiente === 'homologacao' ? ' — teste' : '') + '</option>'; }).join('') : '<option value="">Nenhuma conta ativa</option>');
        if (atual) { $('#sbConta').val(atual); }
        chamar('GET', C.url.elegiveis, { q: val('#sbBusca'), de: val('#sbDe') || null, ate: val('#sbAte') || null }).done(function (r) {
            sbLista = r.itens; semBoleto = {};
            var aptos = 0, soma = 0;
            r.itens.forEach(function (t) { semBoleto[t.n] = t; if (!(t.problemas || []).length) { aptos++; soma += t.valor; } });
            $('#sbResumo').html(r.itens.length ? '<b>' + r.itens.length + '</b> título(s) · <span class="apt"><b>' + aptos + '</b> apto(s), R$ ' + br(soma) + '</span>' + (r.itens.length - aptos ? ' · <span class="pen"><b>' + (r.itens.length - aptos) + '</b> com pendência</span>' : '') : '');
            pintarSemBoleto();
        }).fail(falha);
    }
    $(document).on('click', '.sb-ver', function () { sbVer = $(this).data('ver'); $('.sb-ver').removeClass('active'); $(this).addClass('active'); pintarSemBoleto(); });
    function iso(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
    function semanaAtual() {   // segunda a domingo da semana de hoje
        var h = new Date(C.hoje + 'T12:00:00'), seg = new Date(h), dom = new Date(h);
        seg.setDate(h.getDate() - ((h.getDay() + 6) % 7)); dom.setDate(seg.getDate() + 6);
        $('#sbDe').val(iso(seg)); $('#sbAte').val(iso(dom));
    }
    $('#sbSemana').on('click', function () { semanaAtual(); carregarSemBoleto(); });
    $('#sbTodosVenc').on('click', function () { $('#sbDe,#sbAte').val(''); carregarSemBoleto(); });
    $('#sbDe,#sbAte').on('change', carregarSemBoleto);
    semanaAtual();   // por padrao: vencimentos da semana
    function marcados() {
        var $m = $('.sb-marca:checked'), n = $m.length, total = 0;
        $m.each(function () { total += (semBoleto[this.value] || {}).valor || 0; });
        $('#sbGerar').prop('disabled', !n).html('<i class="fas fa-barcode"></i> Gerar selecionados' + (n ? ' (' + n + ') · R$ ' + br(total) : ''));
    }
    $(document).on('change', '.sb-marca', marcados);
    $('#sbTodos').on('change', function () { $('.sb-marca').prop('checked', this.checked); marcados(); });
    $('#sbBuscar').on('click', carregarSemBoleto);
    $('#sbBusca').on('keydown', function (e) { if (e.which === 13) { e.preventDefault(); carregarSemBoleto(); } });
    $(document).on('click', '.sb-ajustar', function () {   // abre o modal completo já no título escolhido
        $('#cbbGerar').trigger('click');
        var n = $(this).data('n'), espera = setInterval(function () { var $l = $('.cbb-elegivel[data-n="' + n + '"]'); if ($l.length) { clearInterval(espera); $l.trigger('click'); } }, 150);
        setTimeout(function () { clearInterval(espera); }, 5000);
    });
    /** "Corrija antes de emitir: - a - b" vira titulo + lista; mensagem simples fica como titulo. */
    function problemaHtml(m) {
        var x = /^(.*?:)\s+-\s+(.*)$/.exec(String(m || '')), itens = x ? x[2].split(/\s+-\s+/) : [];
        return '<div class="font-weight-bold">' + esc(x ? x[1] : m) + '</div>' + (itens.length ? '<ul class="mb-1 pl-3">' + itens.map(function (i) { return '<li>' + esc(i) + '</li>'; }).join('') + '</ul>' : '');
    }
    /** Resumo do lote: o que deu certo e os problemas agrupados por motivo (o mesmo erro em varios titulos aparece uma vez, com os clientes). */
    function resumoLote(ok, total, avisos, erros, nao) {
        nao = nao || [];
        var grupo = function (lista, cor, icone) {
            var por = {}, ordem = [];
            lista.forEach(function (e) { if (!por[e.msg]) { por[e.msg] = []; ordem.push(e.msg); } por[e.msg].push(e.cliente); });
            return ordem.map(function (m) {
                return '<div class="border rounded p-2 mb-2" style="border-left:4px solid ' + cor + ' !important"><div class="mb-1"><i class="fas ' + icone + '" style="color:' + cor + '"></i> ' + problemaHtml(m) + '</div>' +
                    '<div class="text-muted">' + por[m].length + ' título(s): ' + por[m].map(esc).join(' · ') + '</div></div>';
            }).join('');
        };
        var h = '<div style="text-align:left;font-size:13px;max-height:55vh;overflow-y:auto">' +
            (ok ? '<div class="mb-2 text-success"><i class="fas fa-check-circle"></i> <b>' + ok + '</b> boleto(s) enviado(s) ao banco.</div>' : '') +
            grupo(avisos, '#d99100', 'fa-exclamation-triangle') + grupo(erros, '#c0392b', 'fa-times-circle') +
            (nao.length ? '<div class="border rounded p-2 mb-2 bg-light"><div class="mb-1"><i class="fas fa-pause-circle text-secondary"></i> <b>Envio interrompido:</b> o problema é da conta bancária e se repetiria nos demais, então eles nem foram tentados.</div>' +
                '<div class="text-muted">' + nao.length + ' título(s) sem tentar: ' + nao.map(esc).join(' · ') + '</div><div class="mt-1">Resolva o problema da conta (aba <b>Configuração bancária</b>, ou aguarde o limite do banco passar) e gere de novo: eles continuam na lista.</div></div>' : '') +
            (erros.some(function (e) { return /^Corrija/.test(e.msg); }) ? '<div class="text-muted">Para completar endereço ou outro dado, use <b>Ajustar</b> no título e registre por lá.</div>' : '') + '</div>';
        return Swal.fire({ type: erros.length ? (ok ? 'warning' : 'error') : (avisos.length ? 'warning' : 'success'), title: ok + ' de ' + total + ' boleto(s) enviado(s)', html: h, width: 640, confirmButtonColor: '#163a5f' });
    }
    function gerarLote(ns) {
        var conta = $('#sbConta').val();
        if (!conta) { return UI.aviso('error', 'Sem conta bancária', 'Configure e ative uma conta na aba Configuração bancária.'); }
        if (ns.length > LIMITE_LOTE) { return UI.aviso('warning', 'Lote grande', 'Gere até ' + LIMITE_LOTE + ' boletos por vez (limite de segurança do servidor). Marque menos títulos.'); }
        var ok = 0, avisos = [], erros = [], nao = [], i = 0;
        Swal.fire({
            title: 'Enviando ao banco…', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
            html: '<div id="sbProg" class="mb-2 text-muted">Preparando…</div><div class="progress" style="height:8px"><div class="progress-bar" id="sbBarra" style="width:0%"></div></div><small class="text-muted d-block mt-2">Não feche esta tela até terminar.</small>',
            onOpen: function () { Swal.showLoading(); }
        });
        // erro da conta/banco (credencial recusada, limite de token...) se repete em todos: para e avisa, em vez de queimar o limite do banco
        function parar(msg) {
            if (/^Corrija/.test(msg || '') || !/autentica|token|Limite de chamadas|limita a \d|Configuração incompleta|Confira Client|não está pronta/i.test(msg || '')) { return; }
            nao = ns.slice(i).map(function (n) { return semBoleto[n].cliente; }); i = ns.length;
        }
        (function proximo() {
            if (i >= ns.length) { resumoLote(ok, ns.length, avisos, erros, nao).then(function () { carregarBoletos(); }); return; }
            var t = semBoleto[ns[i]];
            $('#sbProg').text('Boleto ' + (i + 1) + ' de ' + ns.length + ' — ' + t.cliente); $('#sbBarra').css('width', Math.round(i / ns.length * 100) + '%');
            i++;
            chamar('POST', C.url.registrar, { n: t.n, config_id: conta, vencimento: t.vencimento >= C.hoje ? t.vencimento : C.hoje, seu_numero: t.dpl || t.nf || null }).done(function (r) {
                if (r.ok) { ok++; if (r.aviso) { avisos.push({ cliente: t.cliente, msg: r.mensagem }); } } else { erros.push({ cliente: t.cliente, msg: r.mensagem }); parar(r.mensagem); }
            }).fail(function (xhr) { var m = msgErro(xhr); erros.push({ cliente: t.cliente, msg: m }); parar(m); }).always(proximo);
        }());
    }
    $('#sbGerar').on('click', function () { gerarLote($('.sb-marca:checked').map(function () { return Number(this.value); }).get()); });
    $(document).on('click', '.sb-um', function () { gerarLote([Number($(this).data('n'))]); });

    /* ---------- pendências ---------- */
    var pendencias = {}, pendAtual = null;
    function carregarPendencias() {
        dados('pendencias', { provedor: $('#pdProv').val(), status: $('#pdStatus').val(), tipo: $('#pdTipo').val(), q: val('#pdQ') }).done(function (r) {
            badge(r.abertas); pendencias = {};
            $('#pdCorpo').html(r.itens.length ? r.itens.map(function (p) {
                pendencias[p.id] = p;
                var dif = p.diferenca == null ? '—' : (p.diferenca > 0 ? '+ ' : '') + 'R$ ' + br(p.diferenca);
                return '<tr><td>' + banco(p.provedor) + ' ' + sel(p.status === 'aberta' ? 'pendente_envio' : 'cancelado', p.tipo_rotulo) + '<br><small class="text-muted">' + esc(p.motivo) + '</small></td><td><b>' + esc(p.cliente || '—') + '</b><br><small>' + esc(p.titulo || '') + '</small></td><td>' + esc(p.nosso_numero || '') + '</td>' +
                    '<td class="num">' + (p.valor_banco == null ? '—' : 'R$ ' + br(p.valor_banco)) + '</td><td class="num">' + (p.valor_financeiro == null ? '—' : 'R$ ' + br(p.valor_financeiro)) + '</td><td class="num">' + dif + '</td><td>' + dt(p.data_pagamento) + '</td>' +
                    '<td class="text-right"><button class="btn btn-primary btn-sm cbb-tratar" data-id="' + p.id + '"' + (p.status === 'aberta' && C.pode.pendencias ? '' : (p.status === 'aberta' ? ' disabled title="Sem permissão"' : '')) + '>' + (p.status === 'aberta' ? 'Tratar' : 'Ver') + '</button></td></tr>';
            }).join('') : '<tr><td colspan="8" class="text-muted text-center py-3">Nenhuma pendência.</td></tr>');
        }).fail(falha);
    }
    $('#pdFiltrar').on('click', carregarPendencias);
    $(document).on('click', '.cbb-tratar', function () {
        var p = pendAtual = pendencias[$(this).data('id')];
        $('#pId').text('#' + p.id);
        $('#pInfo').html('<div class="cbb-previa">' + lin('Ocorrência', esc(p.tipo_rotulo)) + lin('Motivo', esc(p.motivo)) + lin('Cliente / título', esc((p.cliente || '—') + ' ' + (p.titulo || ''))) +
            lin('Valor no banco', p.valor_banco == null ? '—' : 'R$ ' + br(p.valor_banco)) + lin('Valor no financeiro', p.valor_financeiro == null ? '—' : 'R$ ' + br(p.valor_financeiro)) + '</div>' +
            '<h6 class="mt-2 mb-1 small font-weight-bold">Histórico</h6>' + (p.historico || []).map(function (h) { return '<div class="cbb-hist"><b>' + esc(h.acao) + '</b> · ' + esc(h.texto) + '<br><small>' + esc(h.em) + ' · ' + esc(h.por) + '</small></div>'; }).join(''));
        $('#pTexto').val('');
        $('.cbb-trata').prop('hidden', p.status !== 'aberta');
        $('#mPend').modal('show');
    });
    $('.cbb-trata').on('click', function () {
        var acao = $(this).data('acao'), $b = $(this).prop('disabled', true);
        var rodar = function () {
            chamar('POST', C.url.base + '/pendencias/' + pendAtual.id + '/tratar', { acao: acao, texto: val('#pTexto') }).done(function (r) { resultado(r).then(function () { if (r.ok) { $('#mPend').modal('hide'); } carregarPendencias(); }); })
                .fail(falha).always(function () { $b.prop('disabled', false); });
        };
        if (acao === 'baixar') {
            UI.confirmar('Baixar no financeiro?', 'O título será baixado pelo valor do financeiro (R$ ' + br(pendAtual.valor_financeiro) + '), pelo serviço de baixa do sistema. A conciliação segue em Saldo Bancos.', 'Baixar').then(function (ok) { if (ok) { rodar(); } else { $b.prop('disabled', false); } });
        } else { rodar(); }
    });

    /* ---------- liquidações ---------- */
    var ROT = { processado: ['verd', 'Baixado'], pendente: ['amar', 'Aguardando tratamento'], erro: ['verm', 'Erro'], processando: ['azul', 'Processando'] };
    function carregarLiquidacoes() {
        dados('liquidacoes', { provedor: $('#lqProv').val(), q: val('#lqQ'), status: $('#lqStatus').val() }).done(function (r) {
            var k = r.kpis;
            $('#lqKpis').html(kpi('Recebido hoje', 'R$ ' + br(k.hoje.valor), k.hoje.qtd + ' aviso(s)', 'verd') + kpi('Baixado automaticamente', 'R$ ' + br(k.baixados.valor), k.baixados.qtd + ' título(s) hoje') + kpi('Aguardando tratamento', 'R$ ' + br(k.pendentes.valor), k.pendentes.qtd + ' pendência(s)', 'amar'));
            $('#lqCorpo').html(r.itens.length ? r.itens.map(function (w) {
                var s = ROT[w.status] || ['cinza', w.status];
                return '<tr><td>' + esc(String(w.recebido_em || '').replace('T', ' ').slice(0, 16)) + '</td><td>' + dt(w.data_pagamento) + '</td><td>' + banco(w.provedor) + '<br><b>' + esc(w.cliente || '—') + '</b><br><small>' + esc(w.titulo || '') + '</small></td><td>' + esc(w.nosso_numero) + '</td><td class="num">R$ ' + br(w.valor) + '</td><td>' + esc(w.origem) + '</td><td><span class="cbb-st ' + s[0] + '">' + s[1] + '</span><br><small class="text-muted">' + esc(w.mensagem || '') + '</small></td></tr>';
            }).join('') : '<tr><td colspan="7" class="text-muted text-center py-3">Nenhuma liquidação recebida.</td></tr>');
        }).fail(falha);
    }
    $('#lqFiltrar').on('click', carregarLiquidacoes);

    $('#cbbSincronizar').on('click', function () {
        var $b = $(this).prop('disabled', true);
        chamar('POST', C.url.sincronizar).done(function (r) { resultado(r).then(recarregarAtual); }).fail(falha).always(function () { $b.prop('disabled', false); });
    });

    /* ---------- auditoria ---------- */
    function carregarAuditoria() {
        dados('auditoria', { provedor: $('#auProv').val(), q: val('#auQ'), operacao: $('#auOperacao').val(), resultado: $('#auResultado').val(), data: $('#auData').val() }).done(function (r) {
            $('#auCorpo').html(r.itens.length ? r.itens.map(function (e) {
                return '<tr><td>' + esc(e.quando) + '</td><td>' + banco(e.provedor) + ' ' + esc(e.operacao) + '</td><td>' + (e.titulo_id || '') + '</td><td>' + esc(e.usuario || e.origem) + '</td><td>' + sel(e.resultado === 'sucesso' ? 'liquidado' : (e.resultado === 'erro' ? 'erro' : 'indefinido'), e.resultado) + '</td><td>' + (e.http || '') + '</td><td>' + esc(e.mensagem || '') + '</td>' +
                    '<td><button class="btn btn-outline-secondary btn-sm cbb-evento" data-id="' + e.id + '"><i class="fas fa-search"></i></button></td></tr>';
            }).join('') : '<tr><td colspan="8" class="text-muted text-center py-3">Nenhum evento.</td></tr>');
        }).fail(falha);
    }
    $('#auFiltrar').on('click', carregarAuditoria);
    $(document).on('click', '.cbb-evento', function () {
        chamar('GET', C.url.base + '/eventos/' + $(this).data('id')).done(function (r) {
            var e = r.evento;
            $('#eId').text('#' + e.id);
            $('#eCorpo').html('<div class="cbb-previa">' + lin('Operação', esc(e.operacao)) + lin('Endpoint', esc((e.metodo || '') + ' ' + (e.endpoint || ''))) + lin('HTTP / código', esc((e.http || '') + ' ' + (e.codigo || ''))) + lin('Identificador', esc(e.identificador || '')) + lin('Tentativa', e.tentativa) + lin('Mensagem', esc(e.mensagem || '')) + '</div>' +
                '<div class="small text-muted mt-2">Segredos, tokens e certificados são ocultados antes de gravar.</div>' +
                '<h6 class="mt-2 small font-weight-bold">Requisição</h6><pre class="cbb-json">' + esc(JSON.stringify(e.requisicao, null, 2)) + '</pre><h6 class="small font-weight-bold">Resposta</h6><pre class="cbb-json">' + esc(JSON.stringify(e.resposta, null, 2)) + '</pre>');
            $('#mEvento').modal('show');
        }).fail(falha);
    });


    /* ---------- configuração (uma tela para os quatro bancos; os campos vêm do adaptador de cada banco) ---------- */
    var cfg = null;
    function pintarConfig() {
        if (cfg) { pintarConfigConta(); return; }
        chamar('GET', C.url.configuracao).done(function (r) { cfg = r; trocarBanco(); }).fail(falha);
    }
    function contasDoBanco() { return (cfg.contas || []).filter(function (c) { return c.provedor === $('#cfBanco').val(); }); }
    var novaConta = false;
    var ALERTAS = {
        inter: 'Contas <b>Inter (BolePix)</b>: pode haver mais de uma por empresa. Em <b>Credenciais</b> informe o Client ID e o Client Secret da integração e <b>envie o certificado (.crt) e a chave (.key)</b> baixados do Internet Banking do Inter. Os arquivos ficam em pasta privada do servidor. Se o <b>mTLS</b> estiver ligado, certificado e chave vão em todas as chamadas, inclusive a do token. <b>Client Secret, certificado e chave nunca voltam para esta tela.</b>',
        itau: 'Contas <b>Itaú</b> (API Boletos): pode haver mais de uma por empresa. A API <b>não tem webhook nem PDF</b>: a baixa é feita pela <b>consulta agendada</b> (título a título) e a ficha de compensação é gerada pelo sistema. A emissão real fica <b>bloqueada</b>: só a <b>simulação (validação)</b> está liberada. Certificado, chaves e client_id ficam cifrados/em arquivo privado e nunca voltam para esta tela.',
        caixa: 'Contas <b>Caixa</b> (webservice XML). Nesta etapa só há <b>emissão e consulta</b>. A Caixa <b>não tem webhook, PDF nem listagem de pagos</b> e a consulta não traz valor/data de pagamento: a <b>baixa financeira depende do retorno CNAB</b>; uma liquidação vista na consulta vira <b>pendência</b>. Alterar, baixar e consultar só funcionam em dias úteis das 8h às 22h e sábados das 8h às 20h. Não há segredo nem certificado: a autenticação é um hash calculado pelo sistema.',
        bradesco: 'Contas <b>Bradesco</b>: pode haver mais de uma por empresa. Informe o contrato, o Client ID e o Client Secret do Portal Bradesco Developers. Segredos e certificado ficam cifrados e nunca voltam para esta tela.'
    };
    var BADGES = { inter: 'BolePix', itau: 'API Boletos', caixa: 'Webservice XML', bradesco: 'Bradesco' };
    function trocarBanco(selecionar) {
        var l = contasDoBanco(), prov = $('#cfBanco').val(), nome = (C.provedores || {})[prov] || prov;
        novaConta = !l.length;
        $('#cfAlerta').html(ALERTAS[prov] ? '<div class="alert alert-info py-2 fonte-12">' + ALERTAS[prov] + '</div>' : '');
        $('#cfNovaTxt').text('Nova conta ' + nome.split(' ')[0]);
        listarContas(l, selecionar);
        pintarConfigConta();
    }
    function listarContas(l, selecionar) {
        $('#cfConta').html(l.map(function (c) { return '<option value="' + c.id + '">' + esc((c.apelido || ('Conta ' + c.id)) + ' — ' + (c.ambiente === 'producao' ? 'PRODUÇÃO' : 'teste') + (c.ativo ? '' : ' (inativa)')) + '</option>'; }).join('') + (novaConta ? '<option value="">Nova conta (ainda não salva)</option>' : ''));
        if (selecionar) { $('#cfConta').val(String(selecionar)); }
    }
    function campoHtml(f, c) {
        var n = f.nome, v = '', def = false;
        if (c) {
            if (f.grupo === 'coluna') { v = c[n]; } else if (f.grupo === 'opcao') { v = (c.opcoes || {})[n]; } else { def = (c.credenciais_definidas || []).indexOf(n) >= 0; }
        }
        v = v == null ? '' : v;
        var ok = def ? ' <span class="text-success">(gravado)</span>' : '', rot = esc(f.rotulo) + ok;
        var lateral = f.grupo === 'cred' || n === 'usa_mtls';
        var col = 'col-md-4';
        if (f.tipo === 'bool') {
            var sw = '<div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input cf-campo" data-nome="' + n + '" data-tipo="bool" id="cf_' + n + '"' + (v === true || v === 1 || v === '1' ? ' checked' : '') + '><label class="custom-control-label" for="cf_' + n + '">' + rot + '</label></div>';
            return lateral ? sw : '<div class="form-group col-12 mb-1">' + sw + '</div>';
        }
        if (f.tipo === 'select') { return '<div class="form-group ' + col + '"><label>' + rot + '</label><select class="form-control sem-chosen cf-campo" data-nome="' + n + '">' + Object.keys(f.opcoes).map(function (k) { return '<option value="' + esc(k) + '"' + (String(v) === k ? ' selected' : '') + '>' + esc(f.opcoes[k]) + '</option>'; }).join('') + '</select></div>'; }
        if (f.tipo === 'arquivo') {
            return '<div class="cbb-arq"><div class="cbb-arq-t"><i class="fas fa-certificate"></i> ' + esc(f.rotulo) + '</div><div class="cbb-arq-l"><label class="btn btn-outline-primary btn-sm mb-0"><i class="fas fa-upload"></i> <span>Escolher arquivo</span>' +
                '<input type="file" class="cf-campo" data-nome="' + n + '" data-tipo="arquivo" accept=".pem,.crt,.cer,.key,.txt" hidden></label><span class="cbb-arq-s' + (def ? ' ok' : '') + '">' + (def ? 'gravado' : '') + '</span></div></div>';
        }
        var input = '<input class="form-control cf-campo" data-nome="' + n + '" ' + (f.tipo === 'secreto' || f.grupo === 'cred' ? 'type="password" autocomplete="new-password"' : '') + ' value="' + (f.grupo === 'cred' ? '' : esc(v)) + '">';
        return lateral ? '<div class="form-group"><label>' + rot + '</label>' + input + '</div>' : '<div class="form-group ' + col + '"><label>' + rot + '</label>' + input + '</div>';
    }
    function pintarConfigConta() {
        var id = $('#cfConta').val(), prov = $('#cfBanco').val(), campos = (cfg.campos || {})[prov] || [];
        var c = (cfg.contas || []).filter(function (x) { return String(x.id) === String(id); })[0] || null;
        var lat = function (f) { return f.grupo === 'cred' || f.nome === 'usa_mtls'; };
        var cred = campos.filter(function (f) { return f.grupo === 'cred'; });
        $('#cfTitulo').html('Conta ' + esc(((C.provedores || {})[prov] || prov).split(' ')[0]) + ' <span class="cbb-banco ' + prov + '">' + esc(BADGES[prov] || '') + '</span>' + (c ? ' #' + c.id : ' — nova'));
        // mesmos cartoes da tela do Financeiro Planner: Conta, URLs, Regras financeiras, Opcoes
        var ehUrl = function (f) { return f.grupo === 'opcao' && /^url|escopo|^ip/.test(f.nome); }, ehOpcao = function (f) { return f.grupo === 'opcao' && !ehUrl(f) && f.nome !== 'etapa'; };
        var html = function (lista) { return lista.map(function (f) { return campoHtml(f, c); }).join(''); };
        var urls = campos.filter(ehUrl), opcoes = campos.filter(function (f) { return !lat(f) && ehOpcao(f); });
        $('#cfCampos').html('<div class="form-group col-md-6"><label>Nome da conta (na tela)</label><input class="form-control" id="cfApelido" maxlength="60" value="' + esc(c ? c.apelido : '') + '"></div>' + html(campos.filter(function (f) { return !lat(f) && !ehUrl(f) && !ehOpcao(f); })));
        $('#cfUrls').html(html(urls)); $('#cfCardUrls').prop('hidden', !urls.length);
        $('#cfOpcoes').html(html(opcoes)); $('#cfCardOpcoes').prop('hidden', !opcoes.length);
        $('#cfMtls').html(campos.filter(function (f) { return f.nome === 'usa_mtls'; }).map(function (f) { return campoHtml(f, c); }).join(''));
        $('#cfCred').html(cred.map(function (f) { return campoHtml(f, c); }).join(''));
        $('#cfCredenciais').prop('hidden', !cred.length); $('#cfArqAviso').prop('hidden', !cred.some(function (f) { return f.tipo === 'arquivo'; }));
        $('#cfAjudas').html(campos.filter(function (f) { return f.ajuda; }).map(function (f) { return '<div><b>' + esc(f.rotulo) + ':</b> ' + esc(f.ajuda) + '</div>'; }).join(''));
        $('#cfMultaP').val(c ? c.multa_percentual : 0); $('#cfJurosP').val(c ? c.juros_percentual : 0); $('#cfBancoCod').val(c && c.banco_cod ? c.banco_cod : '');
        $('#cfAtivo').prop('checked', c ? !!c.ativo : false); $('#cfBaixaAuto').prop('checked', c ? !!c.baixa_automatica : true); $('#cfConsulta').prop('checked', c ? !!c.consulta_agendada : true);
        $('#cfTestar,#cfWebhookSegredo').prop('disabled', !c);
        $('#cfWebhookCard').prop('hidden', prov !== 'inter' && prov !== 'bradesco');
        $('#cfWebhookTxt').text(c && c.webhook_ativo ? 'Webhook ativo. Gerar outro endereço invalida o anterior.' : 'O aviso só faz o sistema consultar o boleto no banco; a baixa só acontece depois da confirmação.');
    }
    $('#cfNova').on('click', function () { novaConta = true; listarContas(contasDoBanco()); $('#cfConta').val(''); pintarConfigConta(); });
    $('#cfForm').on('change', 'input[type=file].cf-campo', function () { $(this).closest('.cbb-arq-l').find('.cbb-arq-s').attr('class', 'cbb-arq-s env').text(this.files.length ? this.files[0].name : ''); });
    $('#cfBanco').on('change', function () { trocarBanco(); });
    $('#cfConta').on('change', pintarConfigConta);
    $('#cfForm').on('submit', function (e) {
        e.preventDefault();
        var fd = new FormData(), id = $('#cfConta').val();
        fd.append('provedor', $('#cfBanco').val()); if (id) { fd.append('id', id); }
        fd.append('apelido', val('#cfApelido')); fd.append('multa_percentual', val('#cfMultaP') || 0); fd.append('juros_percentual', val('#cfJurosP') || 0); fd.append('banco_cod', $('#cfBancoCod').val() || '');
        fd.append('ativo', $('#cfAtivo').is(':checked') ? 1 : 0); fd.append('baixa_automatica', $('#cfBaixaAuto').is(':checked') ? 1 : 0); fd.append('consulta_agendada', $('#cfConsulta').is(':checked') ? 1 : 0);
        $('#cfForm .cf-campo').each(function () {
            var n = $(this).data('nome'), t = $(this).data('tipo');
            if (t === 'bool') { fd.append(n, this.checked ? 1 : 0); } else if (t === 'arquivo') { if (this.files.length) { fd.append(n, this.files[0]); } } else { fd.append(n, $(this).val()); }
        });
        var $b = $('#cfSalvar').prop('disabled', true);
        $.ajax({ url: C.url.configuracao, method: 'POST', data: fd, processData: false, contentType: false, dataType: 'json', headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } })
            .done(function (r) { C.contasAtivas = r.contasAtivas || C.contasAtivas; cfg = null; resultado(r).then(function () { chamar('GET', C.url.configuracao).done(function (x) { cfg = x; trocarBanco(r.id); }); }); })
            .fail(falha).always(function () { $b.prop('disabled', false); });
    });
    $('#cfTestar').on('click', function () {
        var $b = $(this).prop('disabled', true);
        chamar('POST', C.url.base + '/configuracao/' + $('#cfConta').val() + '/testar').done(resultado).fail(falha).always(function () { $b.prop('disabled', false); });
    });
    $('#cfWebhookSegredo').on('click', function () {
        var $b = $(this).prop('disabled', true);
        UI.confirmar('Gerar endereço do webhook?', 'O endereço aparece uma única vez e o anterior (se houver) deixa de valer. Cadastre-o no banco.', 'Gerar').then(function (ok) {
            if (!ok) { $b.prop('disabled', false); return; }
            chamar('POST', C.url.base + '/configuracao/' + $('#cfConta').val() + '/webhook').done(function (r) {
                Swal.fire({ type: 'success', title: 'Endereço do webhook', html: '<input class="form-control" readonly onclick="this.select()" value="' + esc(r.url) + '"><small>Copie agora: não será mostrado de novo.</small>', confirmButtonColor: '#163a5f' });
                cfg = null;
            }).fail(falha).always(function () { $b.prop('disabled', false); });
        });
    });

    /* ---------- início ---------- */
    abrirAba(C.abaInicial && $('#pane-' + C.abaInicial).length ? C.abaInicial : 'resumo');
    dados('pendencias', { status: 'aberta' }).done(function (r) { badge(r.abertas); });
}(jQuery));
