/* Financeiro > Conferência Financeira: lista de divergências, detalhe (valores, índices, cálculos, pagamentos, histórico e documentos)
 * e o fluxo Pendente → Em análise → Proposta de correção → Aprovação → Aprovada. Tudo via jQuery/AJAX, mensagens em SweetAlert.
 * Esta etapa só registra e aprova decisões: nada aqui altera contratos, parcelas, índices ou o fluxo. */
(function ($) {
    'use strict';
    var C = window.FCF;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var SIT = C.cfg.situacoes, TIPOS = C.cfg.tipos, ORDEM = ['PENDENTE', 'EM_ANALISE', 'PROPOSTA', 'EM_APROVACAO', 'APROVADA'];
    var S = {filtro: {tipo: '', situacao: '', q: ''}, id: null, d: null, tab: 'resumo', ocupado: false, busca: null, buscaParc: ''};

    /* ------------------------------------------------------------------ utilidades */
    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function dec(n, c) { return (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: c === undefined ? 2 : c, maximumFractionDigits: c === undefined ? 2 : c}); }
    function brl(n) { return n === null || n === undefined || n === '' ? '—' : 'R$ ' + dec(n); }
    function qtd(n, c) { return n === null || n === undefined || n === '' ? '—' : dec(n, c === undefined ? 4 : c); }
    function fmtData(d) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})/); return m ? m[3] + '/' + m[2] + '/' + m[1] : '—'; }
    function fmtDH(d) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/); return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] : (d ? fmtData(d) : '—'); }
    function mes(m) { var x = String(m || '').match(/^(\d{4})-(\d{2})$/); return x ? x[2] + '/' + x[1] : (m || '—'); }
    function sinal(n) { n = Number(n) || 0; return '<span class="' + (n < 0 ? 'neg' : (n > 0 ? 'pos' : '')) + '">' + brl(n) + '</span>'; }
    function badge(t, cor) { return '<span class="tz-badge ' + (cor || '') + '">' + esc(t) + '</span>'; }
    function corSit(s) { return {PENDENTE: 'orange', EM_ANALISE: 'blue', PROPOSTA: 'blue', EM_APROVACAO: 'orange', APROVADA: 'green'}[s] || ''; }
    function badgeSit(s) { return badge(SIT[s] || s, corSit(s)); }
    function kv(k, v) { return '<div><div class="k">' + esc(k) + '</div><div class="v">' + (v === null || v === undefined || v === '' ? '—' : v) + '</div></div>'; }
    function btn(attr, txt, cls, ic) { return '<button type="button" class="tz-btn ' + (cls || 'sm') + '" ' + attr + '>' + (ic ? '<i class="fas ' + ic + '"></i> ' : '') + txt + '</button>'; }
    function tabela(cab, linhas, vazio, cls) {
        return '<div class="tz-tw"><table class="tz-tbl fcf-tbl ' + (cls || '') + '"><thead><tr>' + cab.map(function (c) { return '<th>' + c + '</th>'; }).join('') + '</tr></thead><tbody>' +
            (linhas.length ? linhas.join('') : '<tr><td colspan="' + cab.length + '" style="text-align:center;color:#7a8899;padding:18px">' + esc(vazio || 'Nada para mostrar.') + '</td></tr>') + '</tbody></table></div>';
    }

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
    function ok(msg) { return Swal.fire({title: 'Sucesso', text: msg || 'Registrado.', type: 'success', icon: 'success', timer: 1800, showConfirmButton: false}); }
    function processando(txt) {
        Swal.fire({title: txt || 'Processando…', text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
            onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
    }
    function post(url, dados) {
        return $.ajax({url: url, type: 'POST', dataType: 'json', headers: {'X-CSRF-TOKEN': token}, data: dados});
    }
    /** Ação que grava: mostra "Processando", trata o erro e recarrega lista e detalhe. */
    function executar(url, dados, txt) {
        if (S.ocupado) return $.Deferred().reject().promise();
        S.ocupado = true;
        processando(txt);
        return post(url, dados).then(function (r) {
            S.ocupado = false;
            return $.when(carregarLista(true), abrir(S.id, true)).then(function () { return ok(r && r.message); });
        }, function (xhr) { S.ocupado = false; return erro(xhr, function () { abrir(S.id, true); }); });
    }

    /* ------------------------------------------------------------------ lista */
    function carregarLista(silencioso) {
        if (!silencioso) $('#fcfTabela').html('<div class="fcf-vazio"><i class="fas fa-spinner fa-spin"></i> Carregando…</div>');
        return post(C.urls.lista, S.filtro).then(function (r) { S.lista = r; renderLista(); }, function (xhr) {
            $('#fcfTabela').html('<div class="fcf-vazio">Não foi possível carregar as pendências.</div>'); if (!silencioso) erro(xhr);
        });
    }
    function renderLista() {
        var r = S.lista, k = r.kpis;
        var h = '<div class="tz-card tz-kpi kp ' + (S.filtro.situacao === '' ? 'on' : '') + '" data-sit=""><div class="l">Total</div><div class="v">' + k.total + '</div><div class="n">pendência(s) importada(s)</div></div>';
        $.each(ORDEM, function (i, s) { h += '<div class="tz-card tz-kpi kp ' + (S.filtro.situacao === s ? 'on' : '') + '" data-sit="' + s + '"><div class="l">' + esc(SIT[s]) + '</div><div class="v">' + (k.situacoes[s] || 0) + '</div><div class="n">&nbsp;</div></div>'; });
        h += '<div class="tz-card tz-kpi"><div class="l">Diferença estimada (CUB)</div><div class="v" style="font-size:20px">' + sinal(k.diferenca) + '</div><div class="n">cotação do contrato × quantidade gravada</div></div>';
        $('#fcfKpis').html(h);
        var linhas = $.map(r.itens, function (i) {
            return '<tr><td class="tit"><b>' + esc(i.titulo) + '</b></td><td>' + badge(i.tipo_nome) + '</td><td>' + esc(i.cliente || '—') + '</td>' +
                '<td class="num">' + (i.tipo === 'CUB_COTACAO' ? i.parcelas_afetadas : '—') + '</td><td class="num">' + (i.tipo === 'CLIENTE_DIVERGENTE' ? '—' : brl(i.valor_afetado)) + '</td>' +
                '<td class="num">' + (i.tipo === 'CLIENTE_DIVERGENTE' ? '—' : sinal(i.diferenca)) + '</td><td>' + badgeSit(i.situacao) + '</td><td>' + esc(i.proposta_por || '—') + '</td>' +
                '<td>' + btn('data-abrir="' + i.id + '"', 'Abrir', 'sm primary', 'fa-folder-open') + '</td></tr>';
        });
        $('#fcfTabela').html(tabela(['Pendência', 'Tipo', 'Cliente', 'Parcelas', 'Valor afetado', 'Diferença', 'Situação', 'Proposta por', ''], linhas, 'Nenhuma pendência com esses filtros.'));
    }
    $(document).on('click', '#fcfKpis .kp', function () { S.filtro.situacao = String($(this).data('sit') || ''); $('#fcfSituacao').val(S.filtro.situacao); carregarLista(); });
    $('#fcfTipo').on('change', function () { S.filtro.tipo = this.value; carregarLista(); });
    $('#fcfSituacao').on('change', function () { S.filtro.situacao = this.value; carregarLista(); });
    $('#fcfBusca').on('input', function () { var v = this.value; clearTimeout(S.busca); S.busca = setTimeout(function () { S.filtro.q = v.trim(); carregarLista(); }, 350); });
    $('#fcfLimpar').on('click', function () { S.filtro = {tipo: '', situacao: '', q: ''}; $('#fcfTipo,#fcfSituacao').val(''); $('#fcfBusca').val(''); carregarLista(); });
    $(document).on('click', '[data-abrir]', function () { S.id = Number($(this).data('abrir')); S.tab = 'resumo'; S.buscaParc = ''; processando('Abrindo a pendência…'); abrir(S.id, false, true); });

    /* ------------------------------------------------------------------ detalhe */
    /** Carrega e mostra o detalhe. Com fechaLoading, fecha o "Processando" só se deu certo (no erro o próprio alerta de erro o substitui). */
    function abrir(id, silencioso, fechaLoading) {
        return post(C.urls.detalhe, {id: id}).then(function (r) {
            S.d = r; S.id = id; $('#fcfLista').addClass('tz-hide'); $('#fcfDetalhe').removeClass('tz-hide'); renderDetalhe();
            if (fechaLoading) { Swal.close(); }
        }, function (xhr) { return erro(xhr); });
    }
    function fechar() { S.d = null; S.id = null; $('#fcfDetalhe').addClass('tz-hide').empty(); $('#fcfLista').removeClass('tz-hide'); carregarLista(true); }
    $(document).on('click', '#fcfVoltar', fechar);

    var ABAS = [['resumo', 'Resumo'], ['parcelas', 'Parcelas'], ['indices', 'Índices'], ['calculos', 'Cálculos'], ['pagamentos', 'Pagamentos'], ['historico', 'Histórico'], ['documentos', 'Documentos'], ['decisao', 'Decisão']];
    function pode(a) { return $.inArray(a, S.d.acoes) >= 0; }

    function renderDetalhe() {
        var d = S.d, c = d.conferencia;
        var h = '<div class="tz-head"><div><h1 style="font-size:20px">' + esc(c.titulo) + '</h1><p>' + badge(c.tipo_nome) + ' ' + badgeSit(c.situacao) + ' <small style="color:#7a8899">versão ' + c.versao + ' · importada em ' + fmtDH(c.importado_em) + '</small></p></div>' +
            '<div class="tz-actions">' + btn('id="fcfVoltar"', 'Voltar à lista', '', 'fa-arrow-left') + '</div></div>';
        h += fluxo(c) + '<div class="fcf-acoes">' + botoesAcao(c) + '</div>';
        $.each(d.bloqueios || [], function (i, b) { h += '<div class="fcf-aviso"><i class="fas fa-user-lock"></i> ' + esc(b) + '</div>'; });
        h += '<div class="tz-card"><div class="tz-tabs">' + $.map(ABAS, function (a) {
            if (a[0] === 'parcelas' && !d.parcelas.length) return '';
            var n = a[0] === 'parcelas' ? ' (' + d.parcelas.length + ')' : (a[0] === 'documentos' ? ' (' + d.docs_pendentes + ' pend.)' : '');
            return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + n + '</button>';
        }).join('') + '</div><div class="tz-body" id="fcfAba" style="padding:14px 16px"></div></div>';
        $('#fcfDetalhe').html(h);
        renderAba();
    }
    $(document).on('click', '#fcfDetalhe .tz-tab', function () { S.tab = $(this).data('tab'); $('#fcfDetalhe .tz-tab').removeClass('active'); $(this).addClass('active'); renderAba(); });

    function fluxo(c) {
        var ix = $.inArray(c.situacao, ORDEM), h = '<div class="fcf-flow">';
        var sub = {PENDENTE: c.importado_em ? 'importada ' + fmtData(c.importado_em) : '', EM_ANALISE: c.analista ? esc(c.analista) : '', PROPOSTA: c.proposta_por ? esc(c.proposta_por) : '',
            EM_APROVACAO: c.submetida_por ? 'enviada por ' + esc(c.submetida_por) : '', APROVADA: c.decisao_por ? esc(c.decisao_por) : ''};
        $.each(ORDEM, function (i, s) { h += '<div class="p ' + (i < ix || c.situacao === 'APROVADA' ? 'done' : (i === ix ? 'now' : '')) + '">' + esc(SIT[s]) + '<small>' + (i <= ix ? (sub[s] || '&nbsp;') : '&nbsp;') + '</small></div>'; });
        return h + '</div>';
    }
    function botoesAcao(c) {
        var h = '';
        if (pode('iniciar')) h += btn('data-acao="iniciar"', 'Iniciar análise', 'primary', 'fa-play');
        if (pode('propor')) h += btn('data-acao="propor"', c.situacao === 'PROPOSTA' ? 'Alterar proposta' : 'Registrar proposta de correção', 'primary', 'fa-pen');
        if (pode('submeter')) h += btn('data-acao="submeter"', 'Enviar para aprovação', 'success', 'fa-paper-plane');
        if (pode('aprovar')) h += btn('data-acao="aprovar"', 'Aprovar', 'success', 'fa-check');
        if (pode('devolver')) h += btn('data-acao="devolver"', 'Devolver para análise', 'danger', 'fa-undo');
        return h || '<span style="color:#7a8899;font-size:12px">' + (c.situacao === 'APROVADA' ? 'Decisão aprovada e registrada. Nenhuma correção foi aplicada ao sistema.' : 'Nenhuma ação disponível para você nesta situação.') + '</span>';
    }

    function renderAba() {
        var f = {resumo: abaResumo, parcelas: abaParcelas, indices: abaIndices, calculos: abaCalculos, pagamentos: abaPagamentos, historico: abaHistorico, documentos: abaDocumentos, decisao: abaDecisao}[S.tab];
        $('#fcfAba').html(f());
    }

    /* ---- resumo */
    function legadoOk(x) { return x && !x.indisponivel; }
    function abaResumo() {
        var d = S.d, c = d.conferencia, r = d.resumo, h = '';
        var lc = legadoOk(d.legado.contrato) ? d.legado.contrato : {};
        var ct = lc.contrato || {}, rs = lc.reserva || {};
        h += '<div class="fcf-kv">' + kv('Contrato (recebíveis)', c.contrato_id) + kv('Reserva', c.reserva_id) + kv('Unidade', esc(c.unidade)) + kv('Empreendimento', esc(c.empreendimento)) +
            kv('Cliente', esc(c.cliente || '—') + (c.cli_cod ? ' <small>(cód. ' + c.cli_cod + ')</small>' : '')) + (rs.Status ? kv('Situação da reserva', esc(rs.Status)) : '') +
            (rs.vl_negociado !== undefined ? kv('Valor negociado', brl(rs.vl_negociado)) : '') + (rs.cubs !== undefined ? kv('Qtd. total de CUB da reserva', qtd(rs.cubs, 4)) : '') +
            (ct.data_base ? kv('Data-base do contrato', fmtData(ct.data_base)) : '') + (c.fluxo_n ? kv('Título (fluxo)', c.fluxo_n) : '') + '</div>';
        if (c.tipo === 'CUB_COTACAO') {
            var k = r.contrato, t = r.totais;
            h += '<div class="fcf-par"><div class="c"><h4>Cotação do contrato</h4><div class="g">' + brl(k.cotacao_contratual) + '</div><div class="s">por CUB · equivale ao CUB de <b>' + esc(mes(k.mes_cub_contratual)) + '</b></div></div>' +
                '<div class="c"><h4>Cotação utilizada na quantidade de CUB</h4><div class="g">' + brl(k.cotacao_utilizada) + '</div><div class="s">por CUB · equivale ao CUB de <b>' + esc(mes(k.mes_cub_utilizado)) + '</b>' +
                (k.diferenca_meses !== null && k.diferenca_meses !== undefined ? ' · ' + (k.diferenca_meses > 0 ? '+' : '') + k.diferenca_meses + ' mês(es)' : '') + '</div></div></div>';
            h += '<div class="fcf-kv">' + kv('Parcelas afetadas', t.afetadas + ' de ' + t.parcelas_cub_abertas + ' abertas em CUB') + kv('Valor original das afetadas', brl(t.nominal)) + kv('Desvio da cotação', dec(k.desvio_pct, 3) + '%') +
                kv('Diferença na data-base', sinal(t.dif_data_base)) + kv('Diferença estimada em ' + mes(t.mes_referencia), sinal(t.dif_referencia)) + kv('Parcelas ajustadas em 15–16/12', t.ajustadas) + '</div>';
            h += '<div class="fcf-nota">' + esc(r.sentido) + ' É estimativa de ordem de grandeza: usa o CUB de ' + esc(mes(t.mes_referencia)) + ' (R$ ' + dec(t.cub_referencia) + ') para todas as parcelas.</div>';
        } else if (c.tipo === 'RESIDUAL_BAIXA') {
            h += '<div class="fcf-bloco"><h3>Como o residual foi formado</h3>' + tabela(['Passo', 'Valor', 'Qtd. CUB', 'Fonte', 'Observação'], $.map(r.passos, function (p) {
                var dest = /DIFEREN|ESPERADO|GRAVADO/.test(p.rotulo);
                return '<tr' + (dest ? ' style="background:#fff6e0"' : '') + '><td class="tit">' + (dest ? '<b>' + esc(p.rotulo) + '</b>' : esc(p.rotulo)) + '</td><td class="num">' + brl(p.valor) + '</td><td class="num">' + qtd(p.qtd) + '</td><td>' + esc(p.fonte) + '</td><td class="tit">' + esc(p.obs) + '</td></tr>';
            })) + '</div>';
        } else if (c.tipo === 'CLIENTE_DIVERGENTE') {
            h += '<div class="fcf-par"><div class="c"><h4>Cliente do contrato de recebíveis</h4><div class="g">cód. ' + r.cliente_contrato.cod + '</div><div class="s">' + esc(r.cliente_contrato.nome || '(sem nome no cadastro)') + '</div></div>' +
                '<div class="c"><h4>Cliente da reserva</h4><div class="g">cód. ' + r.cliente_reserva.cod + '</div><div class="s">' + esc(r.cliente_reserva.nome || '(sem nome no cadastro)') + '</div></div></div>';
            h += '<div class="fcf-bloco"><h3>Títulos do fluxo desta reserva, por cliente</h3>' + tabela(['Cód. do cliente', 'Nome', 'Títulos'], $.map(r.titulos_por_cliente || [], function (g) {
                return '<tr><td>' + g.cod + '</td><td>' + esc(g.nome || '(sem nome no cadastro)') + '</td><td class="num">' + g.titulos + '</td></tr>';
            }), 'Nenhum título encontrado.') + '</div>';
        }
        if ((r.observacoes || []).length) h += '<div class="fcf-bloco"><h3>Observações do sistema</h3><ul style="margin:0 0 0 18px">' + $.map(r.observacoes, function (o) { return '<li>' + esc(o) + '</li>'; }).join('') + '</ul></div>';
        if (!legadoOk(d.legado.contrato)) h += '<div class="fcf-aviso">Os dados atuais do cadastro legado não puderam ser lidos; o resumo mostra o retrato da importação.</div>';
        return h;
    }

    /* ---- parcelas */
    function abaParcelas() {
        var d = S.d, termo = S.buscaParc.toLowerCase();
        var ps = $.grep(d.parcelas, function (p) { return !termo || (p.fluxo_n + ' ' + (p.duplicata || '') + ' ' + (p.tipo || '') + ' ' + fmtData(p.vencimento)).toLowerCase().indexOf(termo) >= 0; });
        var tot = {v: 0, b: 0, r: 0}; $.each(ps, function (i, p) { tot.v += Number(p.valor_original); tot.b += Number(p.dif_data_base); tot.r += Number(p.dif_referencia); });
        var linhas = $.map(ps, function (p) {
            return '<tr><td>' + p.fluxo_n + '</td><td>' + esc(p.duplicata) + '</td><td>' + esc(p.tipo) + '</td><td>' + fmtData(p.vencimento) + '</td><td class="num">' + brl(p.valor_original) + '</td><td class="num">' + qtd(p.qtd_cub_fluxo, 6) + '</td>' +
                '<td class="num">' + qtd(p.qtd_cub_rec, 6) + '</td><td class="num">' + brl(p.cotacao_implicita) + '</td><td>' + esc(p.mes_cub_implicito ? mes(p.mes_cub_implicito) : 'sem correspondência') + '</td><td class="num">' + brl(p.cotacao_contratual) + '</td>' +
                '<td class="num">' + sinal(p.dif_data_base) + '</td><td class="num">' + sinal(p.dif_referencia) + '</td><td>' + (Number(p.ajustada) ? badge('ajustada 15–16/12', 'orange') : '') + '</td></tr>';
        });
        if (ps.length) linhas.push('<tr style="font-weight:800;background:#f4f7fa"><td colspan="4">Total (' + ps.length + ')</td><td class="num">' + brl(tot.v) + '</td><td colspan="5"></td><td class="num">' + sinal(tot.b) + '</td><td class="num">' + sinal(tot.r) + '</td><td></td></tr>');
        return '<input type="text" class="fcf-busca-parc" id="fcfBuscaParc" placeholder="Filtrar por título, duplicata ou vencimento" value="' + esc(S.buscaParc) + '">' +
            '<div class="fcf-scroll">' + tabela(['Título', 'Duplicata', 'Tipo', 'Vencimento', 'Valor original', 'Qtd. CUB (fluxo)', 'Qtd. CUB (rec_parcelas)', 'Cotação implícita', 'Cotação = CUB de', 'Cotação contratual', 'Dif. data-base', 'Dif. estimada', ''], linhas, 'Nenhuma parcela.') + '</div>' +
            '<div class="fcf-nota">Retrato das parcelas na data da importação. Dif. data-base = valor original − (quantidade × cotação contratual).</div>';
    }
    $(document).on('input', '#fcfBuscaParc', function () { S.buscaParc = this.value; var p = this.selectionStart; $('#fcfAba').html(abaParcelas()); var i = $('#fcfBuscaParc').focus()[0]; if (i) i.setSelectionRange(p, p); });

    /* ---- índices */
    function abaIndices() {
        var d = S.d, h = '', ix = d.legado.indices, lc = d.legado.contrato;
        if (legadoOk(lc) && lc.moedas && lc.moedas.length) {
            var ct = lc.contrato || {};
            h += '<div class="fcf-bloco"><h3>Índices do contrato</h3>' + tabela(['Uso', 'Índice', 'Defasagem (meses)', 'Observação'], $.map(lc.moedas, function (m) {
                var uso = []; if (ct.moeda_id == m.id) uso.push('Antes das chaves'); if (ct.entrega_moeda_id == m.id) uso.push('Após as chaves');
                return '<tr><td>' + esc(uso.join(' e ')) + '</td><td>' + esc(m.moeda) + '</td><td class="num">' + m.defasagem + '</td><td>' + (ct.entrega_moeda_id == m.id && Number(ct.entrega_acrescimo) ? 'Acréscimo pós-chaves de ' + dec(ct.entrega_acrescimo) + '% a.m.' : '') + '</td></tr>';
            })) + '</div>';
        }
        if (legadoOk(ix) && ix.cub && ix.cub.length) {
            var meses = {}; if (S.d.resumo.contrato) { meses[S.d.resumo.contrato.mes_cub_contratual] = 'Cotação do contrato'; meses[S.d.resumo.contrato.mes_cub_utilizado] = 'Cotação utilizada'; }
            h += '<div class="fcf-bloco"><h3>CUB nos meses relacionados</h3>' + tabela(['Mês', 'CUB (R$)', 'Relação'], $.map(ix.cub, function (m) {
                var rel = meses[m.mes] || (S.d.resumo.totais && S.d.resumo.totais.mes_referencia === m.mes ? 'Referência da estimativa' : '');
                return '<tr' + (rel ? ' style="background:#eef5fc"' : '') + '><td>' + esc(mes(m.mes)) + '</td><td class="num">' + (m.valor === null ? '—' : brl(m.valor)) + '</td><td>' + esc(rel) + '</td></tr>';
            })) + '</div><div class="fcf-nota">Valores lidos agora da tabela <code>cub</code> do cadastro legado. Esta tela não altera índices.</div>';
        } else if (!h) { h = '<div class="fcf-vazio">Esta pendência não usa índices.</div>'; }
        if (!legadoOk(ix) && ix) h += '<div class="fcf-aviso">Não foi possível ler a tabela de índices do cadastro legado.</div>';
        return h;
    }

    /* ---- cálculos */
    function abaCalculos() {
        var c = S.d.conferencia, r = S.d.resumo, h = '';
        if (c.tipo === 'CUB_COTACAO') {
            var t = r.totais, k = r.contrato;
            h += tabela(['Item', 'Valor'], [
                '<tr><td>Parcelas afetadas</td><td class="num">' + t.afetadas + '</td></tr>',
                '<tr><td>Valor original das afetadas</td><td class="num">' + brl(t.nominal) + '</td></tr>',
                '<tr><td>Quantidade de CUB gravada (soma)</td><td class="num">' + qtd(t.qtd_cub) + '</td></tr>',
                '<tr><td>Cotação contratual</td><td class="num">' + brl(k.cotacao_contratual) + '</td></tr>',
                '<tr><td>Quantidade × cotação contratual</td><td class="num">' + brl(t.valor_pela_cotacao) + '</td></tr>',
                '<tr><td><b>Diferença na data-base</b></td><td class="num">' + sinal(t.dif_data_base) + '</td></tr>',
                '<tr><td>CUB de referência (' + esc(mes(t.mes_referencia)) + ')</td><td class="num">' + brl(t.cub_referencia) + '</td></tr>',
                '<tr><td><b>Diferença estimada em ' + esc(mes(t.mes_referencia)) + '</b></td><td class="num">' + sinal(t.dif_referencia) + '</td></tr>'
            ]) + '<div class="fcf-bloco"><h3>Fórmulas</h3><ul style="margin:0 0 0 18px"><li>Diferença na data-base = ' + esc(r.formulas.dif_data_base) + '</li><li>Diferença estimada = ' + esc(r.formulas.dif_referencia) + '</li></ul></div>' +
                '<div class="fcf-nota">' + esc(r.sentido) + '<br><b>Diferença na data-base:</b> positivo = o valor em reais é MAIOR que quantidade × cotação do contrato; negativo = é menor.' +
                '<br><b>Diferença estimada:</b> positivo = a quantidade gravada cobra MAIS que a cotação do contrato; negativo = cobra menos.</div>';
        } else if (c.tipo === 'RESIDUAL_BAIXA') {
            h += tabela(['Item', 'Valor'], [
                '<tr><td>Valor do título antes da baixa</td><td class="num">' + brl(r.valor_antes) + '</td></tr>',
                '<tr><td>Valor corrigido na data da baixa</td><td class="num">' + brl(r.corrigido) + '</td></tr>',
                '<tr><td>Valor pago</td><td class="num">' + brl(r.pago) + '</td></tr>',
                '<tr><td>Parcela paga proporcional = valor × pago ÷ corrigido</td><td class="num">' + brl(r.parcela_paga_proporcional) + '</td></tr>',
                '<tr><td>Residual esperado = valor − parcela paga proporcional</td><td class="num">' + brl(r.residual_esperado) + '</td></tr>',
                '<tr><td>Residual gravado</td><td class="num">' + brl(r.residual_gravado) + '</td></tr>',
                '<tr><td><b>Diferença (esperado − gravado)</b></td><td class="num">' + sinal(r.diferenca) + '</td></tr>'
            ]) + '<div class="fcf-nota">A parcela paga bate com a divisão proporcional; só o residual não bate. A origem da base usada no residual não está registrada no banco.</div>';
        } else { h = '<div class="fcf-vazio">Esta pendência não tem cálculo: é uma divergência de cadastro.</div>'; }
        return h;
    }

    /* ---- pagamentos */
    function abaPagamentos() {
        var p = S.d.legado.pagamentos;
        if (!legadoOk(p)) return '<div class="fcf-aviso">Não foi possível ler os pagamentos do cadastro legado.</div>';
        var h = '<div class="fcf-bloco"><h3>Recebimentos da reserva ' + esc(S.d.conferencia.reserva_id) + '</h3>' + tabela(['Nº', 'Data', 'Valor recebido', 'Crédito usado', 'Multa', 'Juros', 'Lançado por', 'Em', ''], $.map(p.recebimentos, function (r) {
            return '<tr><td>' + r.id + '</td><td>' + fmtData(r.data) + '</td><td class="num">' + brl(r.valor_recebido) + '</td><td class="num">' + brl(r.credito_usado) + '</td><td class="num">' + brl(r.multa) + '</td><td class="num">' + brl(r.juros) + '</td><td>' + esc(r.usuario) + '</td><td>' + fmtDH(r.created_at) + '</td><td>' + (r.estornado_em ? badge('estornado', 'red') : '') + '</td></tr>';
        }), 'Nenhum recebimento lançado para esta reserva.') + '</div>';
        if (p.itens.length) h += '<div class="fcf-bloco"><h3>Títulos baixados nesses recebimentos</h3><div class="fcf-scroll">' + tabela(['Recebimento', 'Título', 'Criado na baixa', 'Corrigido', 'Multa', 'Juros', 'Pago'], $.map(p.itens, function (i) {
            return '<tr><td>' + i.recebimento_id + '</td><td>' + i.fluxo_n + '</td><td>' + (Number(i.criado) ? 'sim (residual)' : '') + '</td><td class="num">' + brl(i.corrigido) + '</td><td class="num">' + brl(i.multa) + '</td><td class="num">' + brl(i.juros) + '</td><td class="num">' + brl(i.pago) + '</td></tr>';
        })) + '</div></div>';
        return h + '<div class="fcf-nota">Leitura do cadastro legado. Esta tela não lança nem estorna pagamentos.</div>';
    }

    /* ---- histórico */
    var CATS = {FLUXO: 'Decisão', AJUSTE_MANUAL: 'Ajuste manual', LEGADO: 'Cadastro legado', IMPORTACAO: 'Importação', DOCUMENTO: 'Documento'};
    function abaHistorico() {
        var hs = S.d.historico;
        if (!hs.length) return '<div class="fcf-vazio">Sem histórico.</div>';
        return '<ul class="fcf-tl">' + $.map(hs.slice().sort(function (a, b) { return String(a.ocorrido_em || a.created_at).localeCompare(String(b.ocorrido_em || b.created_at)) || a.id - b.id; }), function (x) {
            return '<li class="' + esc(x.categoria) + '"><div class="q">' + fmtDH(x.ocorrido_em || x.created_at) + ' · ' + badge(CATS[x.categoria] || x.categoria, x.categoria === 'AJUSTE_MANUAL' ? 'orange' : (x.categoria === 'FLUXO' ? 'blue' : '')) + (x.usuario ? ' · ' + esc(x.usuario) : '') + '</div>' +
                '<div class="a">' + esc(x.acao) + (x.de_situacao || x.para_situacao ? ' <small style="font-weight:500;color:#7a8899">(' + esc(SIT[x.de_situacao] || x.de_situacao || '—') + ' → ' + esc(SIT[x.para_situacao] || x.para_situacao || '—') + ')</small>' : '') + '</div>' +
                (x.detalhe ? '<div class="d">' + esc(x.detalhe) + '</div>' : '') + (x.justificativa ? '<div class="j">' + esc(x.justificativa) + '</div>' : '') + '</li>';
        }).join('') + '</ul>';
    }

    /* ---- documentos */
    function abaDocumentos() {
        var d = S.d, podeEd = pode('documento'), sd = C.cfg.situacoesDocumento;
        var corDoc = {PENDENTE: 'orange', RECEBIDO: 'green', NAO_EXISTE: 'red'};
        return tabela(['Documento', 'Motivo', 'Situação', 'Referência', 'Observação', 'Responsável', ''], $.map(d.documentos, function (x) {
            return '<tr><td class="tit"><b>' + esc(x.descricao) + '</b></td><td class="tit">' + esc(x.motivo) + '</td><td>' + badge(sd[x.situacao] || x.situacao, corDoc[x.situacao]) + '</td><td>' + esc(x.referencia || '—') + '</td><td class="tit">' + esc(x.observacao || '') + '</td>' +
                '<td>' + (x.responsavel ? esc(x.responsavel) + '<br><small>' + fmtDH(x.atualizado_em) + '</small>' : '—') + '</td><td>' + (podeEd ? btn('data-doc="' + x.id + '"', 'Registrar', 'sm', 'fa-edit') : '') + '</td></tr>';
        }), 'Nenhum documento.') + '<div class="fcf-nota">O checklist registra se o documento foi recebido e onde está arquivado. Esta tela não guarda o arquivo.</div>';
    }
    $(document).on('click', '[data-doc]', function () {
        var id = Number($(this).data('doc')), x = $.grep(S.d.documentos, function (d) { return d.id === id; })[0]; if (!x) return;
        var opts = $.map(C.cfg.situacoesDocumento, function (v, k) { return '<option value="' + k + '"' + (x.situacao === k ? ' selected' : '') + '>' + esc(v) + '</option>'; }).join('');
        Swal.fire({title: 'Documento', html: '<div class="fcf-swal"><b>' + esc(x.descricao) + '</b><label>Situação</label><select id="fcfDocSit">' + opts + '</select><label>Referência (número, pasta ou onde está arquivado)</label><input id="fcfDocRef" maxlength="200" value="' + esc(x.referencia || '') + '"><label>Observação</label><textarea id="fcfDocObs" maxlength="500" style="min-height:70px">' + esc(x.observacao || '') + '</textarea></div>',
            showCancelButton: true, confirmButtonText: 'Salvar', cancelButtonText: 'Cancelar', focusConfirm: false,
            preConfirm: function () {
                var s = $('#fcfDocSit').val(), r = $.trim($('#fcfDocRef').val());
                if (s === 'RECEBIDO' && !r) { Swal.showValidationMessage('Informe a referência do documento recebido.'); return false; }
                return {situacao: s, referencia: r, observacao: $.trim($('#fcfDocObs').val())};
            }}).then(function (r) {
            if (!(r && (r.value || r.isConfirmed) && r.value)) return;
            executar(C.urls.documento, $.extend({id: S.id, doc_id: id}, r.value), 'Registrando o documento…');
        });
    });

    /* ---- decisão */
    function descCorrecao(c) {
        if (!c.correcao_tipo) return '—';
        var v = c.correcao_valor;
        var extra = v === null || v === undefined ? '' : (c.tipo === 'CLIENTE_DIVERGENTE' ? ' (cód. ' + Math.round(v) + ')' : (c.tipo === 'CUB_COTACAO' ? ' (R$ ' + dec(v, 4) + ' por CUB)' : ' (' + brl(v) + ')'));
        return esc(c.correcao_rotulo || c.correcao_tipo) + extra;
    }
    function abaDecisao() {
        var c = S.d.conferencia, h = '';
        h += '<div class="fcf-kv">' + kv('Situação', badgeSit(c.situacao)) + kv('Analista', esc(c.analista) + (c.analise_em ? ' <small>' + fmtDH(c.analise_em) + '</small>' : '')) + '</div>';
        h += '<div class="fcf-bloco"><h3>Proposta de correção' + (c.proposta_versao ? ' <small style="color:#7a8899">(versão ' + c.proposta_versao + ')</small>' : '') + '</h3>';
        if (!c.correcao_tipo) h += '<div class="fcf-vazio">Nenhuma proposta registrada.</div>';
        else h += '<div class="fcf-kv">' + kv('Correção proposta', descCorrecao(c)) + kv('Registrada por', esc(c.proposta_por) + (c.proposta_em ? ' <small>' + fmtDH(c.proposta_em) + '</small>' : '')) +
            kv('Enviada para aprovação', c.submetida_por ? esc(c.submetida_por) + ' <small>' + fmtDH(c.submetida_em) + '</small>' : '—') + '</div><div class="fcf-bloco"><div class="k" style="font-size:10px;font-weight:800;color:#7a8899">JUSTIFICATIVA</div><div class="fcf-tl"><div class="j" style="background:#f4f7fa;padding:8px 10px;border-radius:6px;white-space:pre-wrap">' + esc(c.correcao_texto) + '</div></div></div>';
        h += '</div>';
        if (c.situacao === 'APROVADA') h += '<div class="fcf-bloco"><h3>Aprovação</h3><div class="fcf-kv">' + kv('Aprovada por', esc(c.decisao_por)) + kv('Em', fmtDH(c.decisao_em)) + '</div><div class="j" style="background:#d9f2e6;padding:8px 10px;border-radius:6px;white-space:pre-wrap;margin-top:6px">' + esc(c.decisao_texto) + '</div>' +
            '<div class="fcf-nota">Decisão registrada. <b>Nenhuma correção foi aplicada</b> a contratos, parcelas, índices ou ao fluxo: isso exige uma etapa própria.</div></div>';
        h += '<div class="fcf-nota"><i class="fas fa-user-shield"></i> Quem registra ou envia a proposta não pode aprová-la. Outra pessoa com permissão de aprovação precisa decidir.</div>';
        return h;
    }

    /* ------------------------------------------------------------------ ações do fluxo */
    $(document).on('click', '[data-acao]', function () {
        var a = $(this).data('acao'), c = S.d.conferencia, base = {id: S.id, acao: a, versao: c.versao};
        if (a === 'iniciar') return confirmar('Iniciar a análise?', 'A pendência passa para "Em análise" e você fica como analista.', 'Iniciar').then(function (sim) { if (sim) executar(C.urls.acao, base, 'Iniciando a análise…'); });
        if (a === 'submeter') return confirmar('Enviar para aprovação?', 'Depois de enviada, outra pessoa decide e você não poderá alterar a proposta.', 'Enviar').then(function (sim) { if (sim) executar(C.urls.acao, base, 'Enviando para aprovação…'); });
        if (a === 'propor') return dialogoProposta(base);
        if (a === 'aprovar') return dialogoDecisao(base, true);
        if (a === 'devolver') return dialogoDecisao(base, false);
    });
    function confirmar(t, txt, b) { return Swal.fire({title: t, text: txt, type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: b || 'Confirmar', cancelButtonText: 'Cancelar'}).then(function (r) { return !!(r && (r.value || r.isConfirmed)); }); }

    function dialogoProposta(base) {
        var c = S.d.conferencia, ops = S.d.opcoes, min = C.cfg.minimos.proposta;
        var sel = '<option value="">Escolha…</option>' + $.map(ops, function (o) { return '<option value="' + o.codigo + '"' + (c.correcao_tipo === o.codigo ? ' selected' : '') + '>' + esc(o.rotulo) + '</option>'; }).join('');
        var rotuloValor = c.tipo === 'CLIENTE_DIVERGENTE' ? 'Código do cliente' : (c.tipo === 'CUB_COTACAO' ? 'Cotação proposta (R$ por CUB)' : 'Valor proposto do residual (R$)');
        var html = '<div class="fcf-swal"><label>Correção proposta</label><select id="fcfPTipo">' + sel + '</select><div id="fcfPValorBox"></div>' +
            '<label>Justificativa (mínimo ' + min + ' caracteres)</label><textarea id="fcfPTexto" placeholder="Explique por que esta correção é a certa e em que documento ou fato se baseia.">' + esc(c.correcao_texto || '') + '</textarea>' +
            '<div class="ajuda">A proposta ainda não muda nada no sistema: só registra a decisão que será enviada para aprovação.</div></div>';
        Swal.fire({title: c.situacao === 'PROPOSTA' ? 'Alterar a proposta' : 'Proposta de correção', html: html, showCancelButton: true, confirmButtonText: 'Registrar proposta', cancelButtonText: 'Cancelar', focusConfirm: false,
            onBeforeOpen: ligar, didOpen: ligar,
            preConfirm: function () {
                var t = $('#fcfPTipo').val(), tx = $.trim($('#fcfPTexto').val()), o = $.grep(ops, function (x) { return x.codigo === t; })[0], v = $.trim($('#fcfPValor').val() || '');
                if (!o) { Swal.showValidationMessage('Escolha a correção proposta.'); return false; }
                if (o.valor === 'obrigatorio' && (!v || !(parseFloat(v.replace(/\./g, '').replace(',', '.')) > 0))) { Swal.showValidationMessage('Informe ' + rotuloValor.toLowerCase() + '.'); return false; }
                if (tx.length < min) { Swal.showValidationMessage('A justificativa precisa de ao menos ' + min + ' caracteres (' + tx.length + ' agora).'); return false; }
                return {correcao_tipo: t, correcao_valor: v, correcao_texto: tx};
            }}).then(function (r) {
            if (r && (r.value || r.isConfirmed) && r.value) executar(C.urls.acao, $.extend({}, base, r.value), 'Registrando a proposta…');
        });
        function ligar() {
            function mostrar() {
                var o = $.grep(ops, function (x) { return x.codigo === $('#fcfPTipo').val(); })[0], b = $('#fcfPValorBox');
                if (!o) { b.empty(); return; }
                if (o.valor === 'obrigatorio') b.html('<label>' + esc(rotuloValor) + '</label><input id="fcfPValor" inputmode="decimal" value="' + (c.correcao_tipo === o.codigo && c.correcao_valor ? esc(String(c.correcao_valor).replace('.', ',')) : '') + '">');
                else if (o.valor === 'auto') b.html('<div class="resumo">Valor da proposta: <b>' + (c.tipo === 'CLIENTE_DIVERGENTE' ? 'cód. ' + o.auto : brl(o.auto)) + '</b> (vem do cadastro atual)</div>');
                else b.empty();
            }
            $('#fcfPTipo').on('change', mostrar); mostrar();
        }
    }

    function dialogoDecisao(base, aprovar) {
        var c = S.d.conferencia, min = C.cfg.minimos[aprovar ? 'decisao' : 'devolucao'];
        var resumo = '<div class="resumo"><b>' + descCorrecao(c) + '</b><br><span style="color:#5b6b7d">Proposta v' + c.proposta_versao + ' de ' + esc(c.proposta_por) + '</span><div style="white-space:pre-wrap;margin-top:6px">' + esc(c.correcao_texto) + '</div></div>';
        var aviso = S.d.docs_pendentes ? '<div class="fcf-aviso" style="margin-top:8px">Há ' + S.d.docs_pendentes + ' documento(s) ainda pendente(s) no checklist.</div>' : '';
        Swal.fire({title: aprovar ? 'Aprovar a decisão' : 'Devolver para análise', html: '<div class="fcf-swal">' + resumo + aviso + '<label>' + (aprovar ? 'Justificativa da aprovação' : 'Motivo da devolução') + ' (mínimo ' + min + ' caracteres)</label><textarea id="fcfDTexto"></textarea>' +
            (aprovar ? '<div class="ajuda">A aprovação só registra a decisão. Nenhuma correção é aplicada a contratos, parcelas, índices ou ao fluxo.</div>' : '') + '</div>',
            showCancelButton: true, confirmButtonText: aprovar ? 'Aprovar' : 'Devolver', cancelButtonText: 'Cancelar', focusConfirm: false,
            preConfirm: function () {
                var tx = $.trim($('#fcfDTexto').val());
                if (tx.length < min) { Swal.showValidationMessage('Escreva ao menos ' + min + ' caracteres (' + tx.length + ' agora).'); return false; }
                return tx;
            }}).then(function (r) {
            if (r && (r.value || r.isConfirmed) && r.value) executar(C.urls.acao, $.extend({}, base, {decisao_texto: r.value, proposta_versao: c.proposta_versao}), aprovar ? 'Registrando a aprovação…' : 'Devolvendo…');
        });
    }

    carregarLista();
})(jQuery);
