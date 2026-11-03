/* Gestao de Permutas: painel lateral (dados gerais, origem, titulacao, documentos, historico, venda).
 * Tudo salva via AJAX; mensagens em SweetAlert (o schmitt-swal.js ja coloca o Swal acima de qualquer overlay). */
(function ($) {
    'use strict';
    var C = window.PMX;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var $drawer = $('#pxDrawer'), $overlay = $('#pxOverlay');
    // o painel fica no body: dentro da coluna de conteudo o cabecalho fixo do sistema o cobriria
    $overlay.appendTo('body');
    $drawer.appendTo('body');

    var estado = {id: null, dados: null, modo: 'ver', tab: 'general', conferido: false, ocupado: false};

    /* ------------------------------------------------------------------ utilidades */
    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function brl(n) {
        return 'R$ ' + (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }
    function num(s) {
        if (typeof s === 'number') return s;
        var t = String(s || '').replace(/[^0-9,.-]/g, '').replace(/\./g, '').replace(',', '.');
        var n = parseFloat(t);
        return isNaN(n) ? 0 : n;
    }
    function fmtData(d) {
        if (!d) return '—';
        var m = String(d).match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? m[3] + '/' + m[2] + '/' + m[1] : d;
    }
    function fmtDataHora(d) {
        var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        return m ? m[3] + '/' + m[2] + '/' + m[1] + ' às ' + m[4] + ':' + m[5] : (d || '');
    }
    function url(tpl, id, doc) {
        return tpl.replace('__ID__', id).replace('__DOC__', doc);
    }
    function maisDias(dias) {
        var d = new Date();
        d.setDate(d.getDate() + dias);
        return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2);
    }
    function req(metodo, endereco, dados, extra) {
        var o = {url: endereco, type: 'POST', dataType: 'json', headers: {'X-CSRF-TOKEN': token}};
        if (metodo === 'GET') {
            o.type = 'GET';
            o.data = dados;
        } else {
            o.data = $.extend({_method: metodo}, dados);
        }
        return $.ajax($.extend(o, extra || {}));
    }
    function errosDe(xhr) {
        var j = xhr.responseJSON || {};
        if (j.erros) return j.erros;
        if (j.errors) return $.map(j.errors, function (v) { return v; });
        if (j.message) return [j.message];
        return ['Falha na comunicação com o servidor (' + xhr.status + ').'];
    }
    function swalErro(titulo, erros) {
        Swal.fire({
            title: titulo,
            html: '<div style="text-align:left">' + $.map(erros, function (e) { return '<div>' + esc(e) + '</div>'; }).join('') + '</div>',
            type: 'error', icon: 'error'
        });
    }
    /** Troca indicadores e tabela da pagina por uma versao atualizada, sem recarregar nem fechar o painel. */
    function atualizarLista() {
        $.get(location.href, null, null, 'html').done(function (html) {
            var $n = $('<div>').html(html);
            var $cards = $n.find('.px-cards'), $panel = $n.find('.px-panel');
            if ($cards.length) $('.px-cards').html($cards.html());
            if ($panel.length) $('.px-panel').html($panel.html());
        });
    }
    /** O painel NAO e modal: continua aberto, com o Swal por cima; so os dados dele e da lista sao atualizados. */
    function aposGravar(mensagem, titulo, tab, id) {
        Swal.fire({title: titulo || 'Sucesso', text: mensagem, type: 'success', icon: 'success', timer: 1800, showConfirmButton: false});
        atualizarLista();
        carregar(id || estado.id, tab);
    }

    /* ------------------------------------------------------------------ campos */
    function opt(lista, atual) {
        return $.map(lista, function (o) {
            var v = typeof o === 'object' ? o.id : o, n = typeof o === 'object' ? o.nome : o;
            return '<option value="' + esc(v) + '"' + (String(v) === String(atual) ? ' selected' : '') + '>' + esc(n) + '</option>';
        }).join('');
    }
    function campo(rotulo, interno, cls) {
        return '<div class="px-field ' + (cls || '') + '"><label>' + rotulo + '</label>' + interno + '</div>';
    }
    function input(nome, valor, extra) {
        return '<input type="text" name="' + nome + '" value="' + esc(valor) + '" ' + (extra || '') + '>';
    }
    function dinheiro(nome, valor, extra) {
        return '<input type="text" inputmode="decimal" class="px-in-money" name="' + nome + '" value="' + brl(valor) + '" ' + (extra || '') + '>';
    }
    function data(nome, valor) {
        return '<input type="date" name="' + nome + '" value="' + esc(valor || '') + '">';
    }
    function select(nome, lista, atual, extra, vazio) {
        return '<select name="' + nome + '" class="sem-chosen" ' + (extra || '') + '>' + (vazio ? '<option value="">' + vazio + '</option>' : '') + opt(lista, atual) + '</select>';
    }
    function leitura(valor) {
        return '<div class="px-readbox">' + (valor === null || valor === undefined || valor === '' ? '—' : esc(valor)) + '</div>';
    }
    function coletar($raiz) {
        var d = {};
        $raiz.find('[name]').each(function () {
            var $e = $(this);
            if ($e.is(':disabled') || $e.attr('type') === 'file') return;
            d[$e.attr('name')] = $e.hasClass('px-in-money') ? num($e.val()) : $e.val();
        });
        return d;
    }

    /* ------------------------------------------------------------------ render: dados gerais */
    function renderGeral(d) {
        var p = d.permuta, novo = estado.modo === 'novo';
        var tipos = C.tiposBem.slice();
        if (p.tipo_bem && tipos.indexOf(p.tipo_bem) < 0) tipos.unshift(p.tipo_bem);
        var situacao = p.situacao === 'Disponível' ? 'Disponível para venda' : p.situacao;
        var situacoes = C.situacoes.slice();
        if (d.situacao_travada) situacoes = [situacao];
        else if (situacoes.indexOf(situacao) < 0) situacoes.unshift(situacao);

        var html = '<h3 class="px-section-title">Identificação do bem</h3><div class="px-grid">' +
            campo('Tipo do bem', select('tipo_bem', tipos, p.tipo_bem, '', novo ? 'Selecione...' : '')) +
            campo('Situação', select('situacao', situacoes, situacao, d.situacao_travada ? 'disabled' : '')) +
            campo('Descrição', input('descricao', p.descricao, 'maxlength="255"'), 'c12') +
            campo('Identificação', input('identificacao', p.identificacao, 'maxlength="120"')) +
            campo('Data de recebimento', data('data_entrega', p.data_entrega));
        if (novo) {
            html += campo('Cliente original', select('cod_cliente', C.opcoes.clientes, '', '', 'Sem cliente vinculado'), 'c12');
            html += campo('Valor de entrada', dinheiro('valor', 0)) + campo('Valor atual', dinheiro('valor_atual', 0));
        } else {
            html += campo('Valor de entrada', '<input type="text" value="' + brl(p.valor) + '" disabled>') +
                campo('Valor atual', dinheiro('valor_atual', p.valor_atual === null ? p.valor : p.valor_atual));
        }
        html += campo('Observações', '<textarea name="observacoes" rows="3">' + esc(p.observacoes) + '</textarea>', 'c12') + '</div>';
        if (d.situacao_travada) {
            html = '<div class="px-alert">Situação "' + esc(p.situacao) + '": definida pelo sistema, não pode ser alterada manualmente.</div>' + html;
        }
        $('#pxT-general').html(html);
    }

    /* ------------------------------------------------------------------ render: origem */
    function renderOrigem(d) {
        var o = d.origem;
        $('#pxT-origin').html('<h3 class="px-section-title">Venda que originou a permuta</h3>' +
            '<div class="px-summary"><div>Cliente original<strong>' + esc(o.cliente || '—') + '</strong></div>' +
            '<div>Empreendimento<strong>' + esc(o.empreendimento || '—') + '</strong></div>' +
            '<div>Reserva<strong>' + (o.reserva ? '#' + esc(o.reserva) : '—') + '</strong></div></div>' +
            '<div class="px-grid">' +
            campo('Nota fiscal', leitura(o.nf ? 'NF ' + o.nf : null)) + campo('Contrato', leitura(o.contrato)) +
            campo('Fluxo de entrada', leitura(o.fluxo_entrada)) + campo('Fluxo de saída', leitura(o.fluxo_saida)) +
            campo('Conta de entrada', leitura(o.conta_entrada)) + campo('Conta de saída', leitura(o.conta_saida)) + '</div>');
    }

    /* ------------------------------------------------------------------ render: titulacao */
    function renderTitulacao(d) {
        var t = d.titulacao, p = d.permuta;
        $('#pxT-title').html('<h3 class="px-section-title">Titulação e regularização documental</h3><div class="px-grid">' +
            campo('Situação da titulação', select('situacao_titulacao', d.opcoes.titulacao, t.situacao_titulacao), 'c6') +
            campo('Proprietário atual', input('proprietario_atual', t.proprietario_atual, 'maxlength="160"'), 'c6') +
            campo('CPF/CNPJ do proprietário', input('cpf_cnpj', t.cpf_cnpj, 'maxlength="20"'), 'c4') +
            campo('Matrícula', input('matricula', t.matricula, 'maxlength="60"'), 'c4') +
            campo('Protocolo', input('protocolo', t.protocolo, 'maxlength="60"'), 'c4') +
            campo('Cartório', input('cartorio', p.cartorio, 'maxlength="160"'), 'c12') +
            campo('Livro', input('livro', t.livro, 'maxlength="30"'), 'c3') +
            campo('Folha', input('folha', t.folha, 'maxlength="30"'), 'c3') +
            campo('Inscrição imobiliária', input('inscricao_imobiliaria', t.inscricao_imobiliaria, 'maxlength="60"'), 'c6') +
            campo('Data da escritura', data('data_escritura', t.data_escritura), 'c4') +
            campo('Data do registro', data('data_registro', t.data_registro), 'c4') +
            campo('Data da transferência', data('data_transferencia', t.data_transferencia), 'c4') +
            campo('Valor da escritura', dinheiro('valor_escritura', t.valor_escritura), 'c4') +
            campo('ITBI', dinheiro('itbi', t.itbi), 'c4') +
            campo('Custos de escritura', dinheiro('custo_escritura', t.custo_escritura), 'c4') +
            campo('Custos de registro', dinheiro('custo_registro', t.custo_registro), 'c6') +
            campo('Outros custos', dinheiro('outros_custos', t.outros_custos), 'c6') +
            campo('Observações documentais', '<textarea name="observacoes_documentais" rows="3">' + esc(t.observacoes_documentais) + '</textarea>', 'c12') +
            '</div>');
    }

    /* ------------------------------------------------------------------ render: documentos */
    function renderDocumentos(d) {
        var linhas = $.map(d.documentos, function (x) {
            return '<tr><td>' + esc(x.tipo) + '</td><td><a href="' + url(C.urls.documento, estado.id, x.id) + '" target="_blank">' + esc(x.nome) + '</a>' +
                (x.observacao ? '<div class="px-sub">' + esc(x.observacao) + '</div>' : '') + '</td><td>' + fmtData(x.created_at) + '</td><td>' + esc(x.usuario || '—') +
                '</td><td><button type="button" class="px-iconbtn danger px-doc-del" data-doc="' + x.id + '" title="Remover"><i class="fas fa-trash-alt"></i></button></td></tr>';
        }).join('');
        $('#pxT-docs').html('<h3 class="px-section-title">Documentos da permuta</h3>' +
            '<div class="px-upload" id="pxUpload">' +
            campo('Tipo', select('tipo', d.opcoes.documentos, '', '', 'Selecione...')) +
            campo('Arquivo', '<input type="file" name="arquivo" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx">') +
            campo('Observação', input('observacao', '', 'maxlength="255"')) +
            '<button type="button" class="px-btn primary" id="pxAnexar"><i class="fas fa-plus"></i> Anexar documento</button></div>' +
            '<table class="px-mini-table"><thead><tr><th>TIPO</th><th>ARQUIVO</th><th>DATA</th><th>USUÁRIO</th><th>AÇÃO</th></tr></thead><tbody>' +
            (linhas || '<tr><td colspan="5" class="px-vazio">Nenhum documento anexado.</td></tr>') + '</tbody></table>');
    }

    /* ------------------------------------------------------------------ render: historico */
    var ROTULOS = {
        'CADASTRO AUTOMÁTICO PELO FINANCEIRO': 'Cadastro automático pelo financeiro', 'CADASTRO MANUAL': 'Cadastro manual', 'ATUALIZAÇÃO': 'Dados atualizados',
        'RECEBIMENTO': 'Bem recebido', 'ALTERAÇÃO DE SITUAÇÃO': 'Situação alterada', 'ALTERAÇÃO DE TITULAÇÃO': 'Titulação alterada',
        'DOCUMENTO ANEXADO': 'Documento anexado', 'DOCUMENTO REMOVIDO': 'Documento removido', 'VENDA INICIADA': 'Venda iniciada',
        'VENDA CONCLUÍDA': 'Venda concluída', 'FINANCEIRO GERADO': 'Financeiro gerado', 'VENDA CANCELADA': 'Venda cancelada', 'PERMUTA ENCERRADA': 'Permuta encerrada'
    };
    function resumoHistorico(json) {
        var o;
        try { o = JSON.parse(json || 'null'); } catch (e) { return ''; }
        if (!o || typeof o !== 'object') return '';
        if (o.justificativa) return o.justificativa;
        if (o.situacao) return 'Situação: ' + o.situacao;
        if (o.lancamentos) return 'Lançamentos ' + o.lancamentos.map(function (i) { return '#' + i; }).join(', ');
        if (o.entrada) return 'Fluxos #' + o.entrada + ' e #' + o.saida;
        if (o.nome) return (o.tipo ? o.tipo + ' · ' : '') + o.nome;
        if (o.valor_venda !== undefined) return 'Valor da venda ' + brl(o.valor_venda);
        if (o.codigo) return o.codigo;
        return $.map(Object.keys(o), function (k) { return k.replace(/_/g, ' '); }).join(', ');
    }
    function renderHistorico(d) {
        var ev = $.map(d.historico, function (h) {
            var r = resumoHistorico(h.dados_novos);
            return '<div class="px-event"><b>' + esc(ROTULOS[h.acao] || h.acao) + '</b><p>' + esc(fmtDataHora(h.created_at)) + (h.usuario ? ' · ' + esc(h.usuario) : '') +
                (r ? ' · ' + esc(r) : '') + '</p></div>';
        }).join('');
        $('#pxT-history').html('<h3 class="px-section-title">Histórico e auditoria</h3><div class="px-timeline">' + (ev || '<p class="px-note">Sem registros.</p>') + '</div>');
    }

    /* ------------------------------------------------------------------ render: venda */
    function linhaParcela(n, venc, valor) {
        return '<div class="px-parcel-row"><input type="text" value="' + ('00' + n).slice(-3) + '" disabled>' +
            '<input type="date" class="px-p-venc" value="' + esc(venc) + '">' +
            '<input type="text" inputmode="decimal" class="px-in-money px-p-valor" value="' + brl(valor) + '">' +
            '<button type="button" class="px-iconbtn px-p-del" title="Remover parcela"><i class="fas fa-times"></i></button></div>';
    }
    function renumerar() {
        $('#pxParcelas .px-parcel-row').each(function (i) { $(this).find('input:disabled').val(('00' + (i + 1)).slice(-3)); });
    }
    function badgeParcela(p) {
        if (p.integral) return '<span class="px-badge b-ready">Recebida</span>';
        if (p.paga) return '<span class="px-badge b-pending">Recebida parcialmente</span>';
        return '<span class="px-badge b-neutral">Em aberto</span>';
    }
    function blocoResultado(c, valorVenda) {
        var res = valorVenda - c.custo_total;
        return '<div class="px-res"><div><span>Valor original do bem</span><span>' + brl(c.valor_original) + '</span></div>' +
            '<div><span>+ Custos documentais</span><span>' + brl(c.custo_documental) + '</span></div>' +
            '<div><span>+ Outros custos</span><span>' + brl(c.outros_custos) + '</span></div>' +
            '<div class="t"><span>= Custo total</span><span>' + brl(c.custo_total) + '</span></div>' +
            '<div><span>Valor da venda</span><span>' + brl(valorVenda) + '</span></div>' +
            '<div><span>− Custo total</span><span>' + brl(c.custo_total) + '</span></div>' +
            '<div class="t"><span>= ' + (res >= 0 ? 'Ganho' : 'Perda') + '</span><span class="' + (res >= 0 ? 'px-profit' : 'px-loss') + '">' + brl(res) + '</span></div></div>';
    }
    function renderVenda(d) {
        var v = d.venda, $t = $('#pxT-sale');
        if (v) {
            var linhas = $.map(v.parcelas, function (p) {
                return '<tr><td>' + ('00' + p.numero).slice(-3) + '</td><td>' + fmtData(p.vencimento) + '</td><td class="px-money">' + brl(p.valor) + '</td><td>#' + esc(p.fluxo_id || '—') + '</td><td>' + badgeParcela(p) + '</td></tr>';
            }).join('');
            var imped = [];
            $.each(v.parcelas, function (i, p) {
                var n = ('00' + p.numero).slice(-3);
                if (p.paga) imped.push('Parcela ' + n + ': lançamento #' + p.fluxo_id + ' já recebido/baixado.');
                if (p.conciliada) imped.push('Parcela ' + n + ': lançamento #' + p.fluxo_id + ' conciliado.');
                if (p.movimento_bancario) imped.push('Parcela ' + n + ': lançamento #' + p.fluxo_id + ' vinculado a movimento bancário.');
            });
            var cancelar = '';
            if (v.status === 'ATIVA') {
                cancelar = (imped.length ? '<div class="px-alert"><b>Cancelamento bloqueado:</b><br>' + $.map(imped, esc).join('<br>') + '</div>' : '') +
                    '<button type="button" class="px-btn danger" id="pxCancelarVenda"' + (imped.length ? ' disabled' : '') + '><i class="fas fa-ban"></i> Cancelar venda</button>';
            } else {
                cancelar = '<div class="px-alert">Venda encerrada: todas as parcelas foram integralmente recebidas.</div>';
            }
            $t.html('<h3 class="px-section-title">Venda do bem</h3>' +
                '<div class="px-summary"><div>Comprador<strong>' + esc(v.comprador || '—') + '</strong></div><div>Valor da venda<strong>' + brl(v.valor_venda) + '</strong></div>' +
                '<div>Situação da venda<strong>' + (v.status === 'ATIVA' ? 'Ativa' : 'Encerrada') + '</strong></div></div>' +
                '<div class="px-grid">' + campo('Data da venda', leitura(fmtData(v.data_venda))) + campo('Documento/contrato', leitura(v.documento)) +
                campo('Conta de receita', leitura(v.conta)) + campo('Centro de custo', leitura(v.centro_custo)) +
                campo('Forma de pagamento', leitura(v.forma_pagamento)) + campo('Lançamento', leitura('PMT-V · ' + d.permuta.codigo)) + '</div>' +
                '<h3 class="px-section-title" style="margin-top:24px">Parcelas no financeiro</h3>' +
                '<table class="px-mini-table" style="margin-top:0"><thead><tr><th>Nº</th><th>VENCIMENTO</th><th>VALOR</th><th>LANÇAMENTO</th><th>SITUAÇÃO</th></tr></thead><tbody>' + linhas + '</tbody></table>' +
                '<h3 class="px-section-title" style="margin-top:24px">Resultado</h3>' +
                blocoResultado({valor_original: Number(v.valor_original), custo_documental: Number(v.custo_documental), outros_custos: Number(v.outros_custos), custo_total: Number(v.custo_total)}, Number(v.valor_venda)) +
                '<div style="margin-top:20px">' + cancelar + '</div>');
            return;
        }
        if (!d.pode_vender) {
            $t.html('<div class="px-alert">A venda só fica disponível quando a permuta está <b>Disponível para venda</b> ou <b>Em negociação</b>. Situação atual: <b>' + esc(d.permuta.situacao) + '</b>.</div>');
            return;
        }
        var p = d.permuta, c = d.custos, valorBase = c.valor_atual;
        $t.html('<div class="px-steps"><div class="px-step active" id="pxS1">1. Venda</div><div class="px-step" id="pxS2">2. Parcelas</div><div class="px-step" id="pxS3">3. Conferência</div></div>' +
            '<h3 class="px-section-title">Comprador e condições</h3><div id="pxVenda"><div class="px-grid">' +
            campo('Comprador', select('comprador_id', C.opcoes.clientes, '', '', 'Selecione...'), 'c12') +
            campo('Data da venda', data('data_venda', C.hoje), 'c4') + campo('Valor da venda', dinheiro('valor_venda', valorBase), 'c4') +
            campo('Documento/contrato', input('documento', 'VEN-' + p.codigo, 'maxlength="60"'), 'c4') +
            campo('Conta de receita', select('conta_id', C.opcoes.contas, '', '', 'Selecione...')) +
            campo('Centro de custo', select('centro_custo_id', C.opcoes.centros, p.centro_custo || '', '', 'Selecione...')) +
            campo('Série', select('serie_id', C.opcoes.series, '', '', 'Sem série')) +
            campo('Forma de pagamento', select('forma_pagamento', d.opcoes.formas, d.opcoes.formas[0])) +
            campo('Observações', '<textarea name="observacoes" rows="2"></textarea>', 'c12') + '</div></div>' +
            '<h3 class="px-section-title" style="margin-top:24px">Parcelas a gerar no financeiro</h3><div id="pxParcelas">' + linhaParcela(1, maisDias(30), valorBase) + '</div>' +
            '<button type="button" class="px-btn ghost" id="pxAddParcela"><i class="fas fa-plus"></i> Adicionar parcela</button>' +
            '<p class="px-note" id="pxSomaParcelas"></p>' +
            '<div class="px-summary" style="margin-top:20px"><div>Valor original<strong>' + brl(c.valor_original) + '</strong></div>' +
            '<div>Custos documentais<strong>' + brl(c.custo_documental + c.outros_custos) + '</strong></div>' +
            '<div>Resultado previsto<strong id="pxResultadoPrevisto"></strong></div></div>' +
            '<button type="button" class="px-btn ghost" id="pxConferir"><i class="fas fa-clipboard-check"></i> Conferir venda</button>' +
            '<div id="pxConferencia" style="margin-top:18px"></div>');
        atualizarVenda();
    }
    function dadosVenda() {
        var v = coletar($('#pxVenda'));
        v.parcelas = $('#pxParcelas .px-parcel-row').map(function () {
            return {vencimento: $(this).find('.px-p-venc').val(), valor: num($(this).find('.px-p-valor').val())};
        }).get();
        return v;
    }
    /** Qualquer alteracao invalida a conferencia: o botao de confirmar so volta apos nova validacao. */
    function atualizarVenda() {
        var v = dadosVenda(), soma = 0, custoTotal = estado.dados.custos.custo_total;
        $.each(v.parcelas, function (i, p) { soma += Math.round(p.valor * 100); });
        var dif = Math.round(v.valor_venda * 100) - soma;
        $('#pxSomaParcelas').html('Total das parcelas: <b>' + brl(soma / 100) + '</b> · ' + (dif === 0 ? '<span class="px-profit">confere com o valor da venda</span>' :
            '<span class="px-loss">diferença de ' + brl(dif / 100) + ' em relação ao valor da venda</span>'));
        var res = v.valor_venda - custoTotal;
        $('#pxResultadoPrevisto').text(brl(res)).attr('class', res >= 0 ? 'px-profit' : 'px-loss');
        $('#pxS2').toggleClass('active', v.parcelas.length > 0 && dif === 0);
        estado.conferido = false;
        $('#pxS3').removeClass('active');
        $('#pxConferencia').empty();
        sincronizarRodape();
    }
    function renderConferencia(r) {
        var res = r.resultado;
        $('#pxConferencia').html('<h3 class="px-section-title">Conferência da venda</h3><div class="px-summary">' +
            '<div>Permuta<strong>' + esc(r.permuta) + '</strong></div><div>Bem<strong>' + esc(r.bem) + '</strong></div><div>Comprador<strong>' + esc(r.comprador) + '</strong></div>' +
            '<div>Valor original<strong>' + brl(r.valor_original) + '</strong></div><div>Valor atual<strong>' + brl(r.valor_atual) + '</strong></div>' +
            '<div>Custos documentais<strong>' + brl(r.custo_documental + r.outros_custos) + '</strong></div>' +
            '<div>Valor da venda<strong>' + brl(r.valor_venda) + '</strong></div>' +
            '<div>' + (res >= 0 ? 'Ganho' : 'Perda') + '<strong class="' + (res >= 0 ? 'px-profit' : 'px-loss') + '">' + brl(res) + '</strong></div>' +
            '<div>Conta<strong>' + esc(r.conta) + '</strong></div><div>Centro de custo<strong>' + esc(r.centro_custo) + '</strong></div>' +
            '<div>Parcelas<strong>' + r.qtd_parcelas + '</strong></div><div>Total financeiro<strong>' + brl(r.total_financeiro) + '</strong></div></div>' +
            '<p class="px-note"><b>Vencimentos:</b> ' + $.map(r.vencimentos, fmtData).join(' · ') + '</p>');
    }

    /* ------------------------------------------------------------------ painel */
    function sincronizarRodape() {
        var ver = estado.modo === 'ver', tab = estado.tab, d = estado.dados;
        $('#pxBtnSalvar').toggle(tab === 'general' || tab === 'title').text(estado.modo === 'novo' ? 'Cadastrar permuta' : 'Salvar alterações');
        var form = ver && tab === 'sale' && d && d.pode_vender && !d.venda;
        $('#pxBtnConfirmar').toggle(!!form).prop('disabled', !estado.conferido || estado.ocupado);
    }
    function mostrarAba(tab) {
        estado.tab = tab;
        $('#pxTabs .px-tab').removeClass('active').filter('[data-tab="' + tab + '"]').addClass('active');
        $('.px-tabview').removeClass('active');
        $('#pxT-' + tab).addClass('active');
        sincronizarRodape();
    }
    function abrir() {
        $overlay.addClass('show');
        $drawer.addClass('open').attr('aria-hidden', 'false');
    }
    function fechar() {
        $drawer.removeClass('open').attr('aria-hidden', 'true');
        $overlay.removeClass('show');
    }
    function renderTudo(d, tab, financeiro) {
        estado.dados = d;
        $('#pxCodigo').text(d.permuta.codigo || 'NOVA PERMUTA');
        renderGeral(d);
        if (estado.modo === 'novo') {
            $('#pxTabs .px-tab').not('[data-tab="general"]').hide();
            $('#pxTitulo').text('Nova permuta manual');
            mostrarAba('general');
            return;
        }
        $('#pxTabs .px-tab').show();
        renderOrigem(d); renderTitulacao(d); renderDocumentos(d); renderHistorico(d); renderVenda(d);
        $('#pxTitulo').text(tab === 'sale' ? (d.venda || financeiro ? 'Financeiro da venda' : 'Gerar venda da permuta') : 'Detalhes da permuta');
        mostrarAba(tab);
    }
    function carregar(id, tab, financeiro) {
        estado.id = id;
        estado.modo = 'ver';
        return req('GET', url(C.urls.dados, id)).done(function (r) {
            renderTudo(r, tab, financeiro);
        }).fail(function (xhr) {
            fechar();
            swalErro('Permuta', errosDe(xhr));
        });
    }
    function abrirPermuta(id, tab, financeiro) {
        estado.dados = null;
        $('#pxCodigo').text('');
        $('#pxTitulo').text('Carregando…');
        $('.px-tabview').empty();
        abrir();
        carregar(id, tab, financeiro);
    }
    function novaPermuta() {
        estado.id = null;
        estado.modo = 'novo';
        $('.px-tabview').empty();
        abrir();
        renderTudo({
            permuta: {codigo: '', situacao: 'Pendente de recebimento', valor: 0, valor_atual: 0, data_entrega: C.hoje, tipo_bem: '', descricao: '', identificacao: '', observacoes: ''},
            situacao_travada: false
        }, 'general');
    }

    /* ------------------------------------------------------------------ acoes */
    function salvarAba() {
        if (estado.ocupado) return;
        var novo = estado.modo === 'novo';
        var endereco, metodo, $raiz;
        if (estado.tab === 'title') {
            endereco = url(C.urls.titulacao, estado.id); metodo = 'PUT'; $raiz = $('#pxT-title');
        } else {
            endereco = novo ? C.urls.store : url(C.urls.update, estado.id); metodo = novo ? 'POST' : 'PATCH'; $raiz = $('#pxT-general');
        }
        // a situacao fica desabilitada quando travada; o servidor ignora o campo ausente
        var payload = coletar($raiz);
        estado.ocupado = true;
        $('#pxBtnSalvar').prop('disabled', true);
        var tabAtual = estado.tab;
        req(metodo, endereco, payload).done(function (r) {
            aposGravar(r.message, 'Sucesso', novo ? 'general' : tabAtual, novo ? r.id : null);
        }).fail(function (xhr) {
            swalErro(novo ? 'Permuta não cadastrada' : 'Não foi possível salvar', errosDe(xhr));
        }).always(function () {
            estado.ocupado = false;
            $('#pxBtnSalvar').prop('disabled', false);
        });
    }
    function anexar() {
        var $r = $('#pxUpload'), arq = $r.find('[name="arquivo"]')[0].files[0];
        if (!arq) { swalErro('Documento', ['Selecione o arquivo a anexar.']); return; }
        var fd = new FormData();
        fd.append('_token', token);
        fd.append('tipo', $r.find('[name="tipo"]').val());
        fd.append('observacao', $r.find('[name="observacao"]').val());
        fd.append('arquivo', arq);
        $('#pxAnexar').prop('disabled', true);
        $.ajax({url: url(C.urls.anexar, estado.id), type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json', headers: {'X-CSRF-TOKEN': token}})
            .done(function (r) {
                Swal.fire({title: 'Sucesso', text: r.message, type: 'success', icon: 'success', timer: 1600, showConfirmButton: false});
                carregar(estado.id, 'docs');
            }).fail(function (xhr) {
                swalErro('Documento não anexado', errosDe(xhr));
            }).always(function () { $('#pxAnexar').prop('disabled', false); });
    }
    function removerDoc(doc) {
        Swal.fire({title: 'Remover o documento?', text: 'O arquivo será apagado e a remoção ficará registrada no histórico.', type: 'warning', icon: 'warning',
            showCancelButton: true, confirmButtonText: 'Remover', cancelButtonText: 'Voltar', confirmButtonColor: '#d33'}).then(function (r) {
            if (!r.value) return;
            req('DELETE', url(C.urls.removerDocumento, estado.id, doc)).done(function (resp) {
                Swal.fire({title: 'Sucesso', text: resp.message, type: 'success', icon: 'success', timer: 1500, showConfirmButton: false});
                carregar(estado.id, 'docs');
            }).fail(function (xhr) { swalErro('Documento não removido', errosDe(xhr)); });
        });
    }
    function conferir() {
        $('#pxConferir').prop('disabled', true);
        req('POST', url(C.urls.conferirVenda, estado.id), dadosVenda()).done(function (r) {
            renderConferencia(r.resumo);
            estado.conferido = true;
            $('#pxS3').addClass('active');
            sincronizarRodape();
        }).fail(function (xhr) {
            estado.conferido = false;
            sincronizarRodape();
            swalErro('A venda não pode ser concluída', errosDe(xhr));
        }).always(function () { $('#pxConferir').prop('disabled', false); });
    }
    function confirmarVenda() {
        if (!estado.conferido || estado.ocupado) return;
        var payload = dadosVenda();
        Swal.fire({title: 'Confirmar venda e gerar financeiro?', text: payload.parcelas.length + ' lançamento(s) de crédito serão gerados no financeiro.',
            type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Voltar'}).then(function (r) {
            if (!r.value) return;
            estado.ocupado = true;
            sincronizarRodape();
            req('POST', url(C.urls.gerarVenda, estado.id), payload).done(function (resp) {
                aposGravar(resp.message, 'Venda concluída', 'sale');
            }).fail(function (xhr) {
                swalErro('Venda não concluída — nada foi gravado', errosDe(xhr));
            }).always(function () { estado.ocupado = false; sincronizarRodape(); });
        });
    }
    function cancelarVenda() {
        Swal.fire({title: 'Cancelar a venda?', text: 'Os lançamentos PMT-V serão removidos do financeiro e a permuta volta para "Disponível para venda".', input: 'textarea',
            inputPlaceholder: 'Justificativa (obrigatória, mínimo de 10 caracteres)', type: 'warning', icon: 'warning', showCancelButton: true,
            confirmButtonText: 'Cancelar venda', cancelButtonText: 'Voltar', confirmButtonColor: '#d33',
            inputValidator: function (v) { return !v || v.trim().length < 10 ? 'Informe a justificativa (mínimo de 10 caracteres).' : null; }}).then(function (r) {
            if (!r.value) return;
            req('POST', url(C.urls.cancelarVenda, estado.id), {justificativa: r.value}).done(function (resp) {
                aposGravar(resp.message, 'Venda cancelada', 'sale');
            }).fail(function (xhr) { swalErro('Venda não cancelada', errosDe(xhr)); });
        });
    }

    /* ------------------------------------------------------------------ eventos */
    $('#pxNova').on('click', novaPermuta);
    // delegado: a tabela e substituida por atualizarLista() depois de cada gravacao
    $(document).on('click', '.px-actions .px-iconbtn', function () {
        var $b = $(this);
        abrirPermuta($b.closest('.px-actions').data('id'), $b.data('acao'), !!$b.data('financeiro'));
    });
    $('#pxTabs').on('click', '.px-tab', function () { mostrarAba($(this).data('tab')); });
    $('#pxFechar, #pxBtnFechar').on('click', fechar);
    $overlay.on('click', fechar);
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape' && !$('.swal2-container').length) fechar();
    });
    $('#pxBtnSalvar').on('click', salvarAba);
    $('#pxBtnConfirmar').on('click', confirmarVenda);

    // Enter passa para o proximo campo da aba ativa (textarea mantem a quebra de linha; no ultimo campo nao faz nada)
    $drawer.on('keydown', 'input:not([type=file]), select', function (e) {
        if (e.key !== 'Enter' || e.isComposing) return;
        e.preventDefault();
        var $campos = $drawer.find('.px-tabview.active').find('input:not([type=file]):not(:disabled), select:not(:disabled), textarea:not(:disabled)').filter(':visible');
        var i = $campos.index(this);
        if (i > -1 && i < $campos.length - 1) {
            var $prox = $campos.eq(i + 1).focus();
            if ($prox.is('input[type=text]')) $prox[0].select();
        }
    });
    $drawer.on('focus', '.px-in-money', function () { this.select(); });
    $drawer.on('blur', '.px-in-money', function () { $(this).val(brl(num($(this).val()))); });
    $drawer.on('click', '#pxAnexar', anexar);
    $drawer.on('click', '.px-doc-del', function () { removerDoc($(this).data('doc')); });
    $drawer.on('click', '#pxConferir', conferir);
    $drawer.on('click', '#pxCancelarVenda', cancelarVenda);
    $drawer.on('click', '#pxAddParcela', function () {
        $('#pxParcelas').append(linhaParcela($('#pxParcelas .px-parcel-row').length + 1, maisDias(30 * ($('#pxParcelas .px-parcel-row').length + 1)), 0));
        atualizarVenda();
    });
    $drawer.on('click', '.px-p-del', function () {
        if ($('#pxParcelas .px-parcel-row').length > 1) {
            $(this).closest('.px-parcel-row').remove();
            renumerar();
            atualizarVenda();
        }
    });
    $drawer.on('input change', '#pxT-sale input, #pxT-sale select, #pxT-sale textarea', function () {
        if ($('#pxVenda').length) atualizarVenda();
    });
})(jQuery);
