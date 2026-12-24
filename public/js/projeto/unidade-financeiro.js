/* Financeiro da unidade: previa, confirmacao e vinculo de moeda/CUB (edicao da unidade). */
(function ($) {
    'use strict';
    var $bloco = $('#financeiro-unidade');
    if (!$bloco.length) return;
    var projetoId = $bloco.data('projeto');
    var token = function () { return $('meta[name="csrf-token"]').attr('content'); };

    function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }
    function brl(v) { return Number(v || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function dataBr(d) { return d ? String(d).substr(0, 10).split('-').reverse().join('/') : '-'; }
    function linha(r, v) { return '<div class="fu-resumo-linha"><span>' + r + '</span><b>' + v + '</b></div>'; }
    function mini(n, rotulo) { return '<div class="fu-mini"><b>' + n + '</b><span>' + rotulo + '</span></div>'; }
    function aviso(msg) { return Swal.fire({type: 'error', title: 'Atenção', html: msg}); }

    // Mesma composicao do bloco do Werk (fu-card horizontal)
    function renderBloco(f) {
        var semMoeda = f.sem_moeda > 0, pendente = semMoeda || f.cub_pendentes > 0;
        var desc = semMoeda
            ? f.total + (f.total == 1 ? ' título financeiro existente' : ' títulos financeiros existentes') + ', mas sem moeda vinculada.'
            : f.total + (f.total == 1 ? ' título financeiro' : ' títulos financeiros') + ((f.simbolo || f.moeda) ? ' com ' + esc(f.simbolo || f.moeda) + ' vinculado' : '') + '.';
        var badges = '';
        if (semMoeda) badges += '<span class="fu-badge fu-badge--amarelo">FINANCEIRO SEM MOEDA</span>';
        else if (!f.cub_pendentes) badges += '<span class="fu-badge fu-badge--verde">MOEDA VINCULADA</span>';
        if (f.cub_pendentes > 0) badges += '<span class="fu-badge fu-badge--cub">CUB pendente em ' + f.cub_pendentes + (f.cub_pendentes == 1 ? ' título' : ' títulos') + '</span>';
        if (f.preservados > 0) badges += '<span class="fu-badge fu-badge--cub">' + f.preservados + (f.preservados == 1 ? ' título com baixa/conciliação preservado' : ' títulos com baixa/conciliação preservados') + (f.preservados_sem_moeda > 0 ? ', ' + f.preservados_sem_moeda + ' sem moeda' : '') + '</span>';
        $bloco.html(
            '<div class="fu-card ' + (pendente ? 'fu-card--alerta' : 'fu-card--ok') + '">' +
              '<div class="fu-icone">$</div>' +
              '<div class="fu-texto"><div class="fu-titulo">Financeiro da unidade</div><div class="fu-descricao">' + desc + '</div>' + badges + '</div>' +
              '<div class="fu-acoes">' + (pendente ? '<button type="button" class="btn fu-btn-principal" id="btn-vincular-moeda"><i class="fas fa-link"></i> Vincular moeda ao Financeiro</button>' : '') + '</div>' +
            '</div>');
    }

    $(document).on('click', '#btn-vincular-moeda', function () {
        var $btn = $(this).prop('disabled', true);
        $.ajax({type: 'POST', dataType: 'json', url: url + '/projetos/vincularMoeda/' + projetoId + '/previa', data: {_token: token()}})
        .done(function (p) {
            var e = p.entrega || {};
            $('#vm-resumo').html(
                linha('Unidade', esc(p.unidade)) +
                linha('Cliente', esc(p.cliente || '-')) +
                linha('Moeda / índice aplicado', esc(p.moeda) + (p.simbolo ? ' (' + esc(p.simbolo) + ')' : '')) +
                linha('Cotação-base', brl(p.cotacao_base)) +
                linha('Data-base utilizada', dataBr(p.data_base) + ' (' + esc(p.data_base_origem) + ')') +
                linha('Títulos encontrados', p.encontrados) +
                linha('Serão atualizados', p.atualizar) +
                linha('Preservados (baixa/conciliação)', p.preservados) +
                linha('Preservados que receberão só a moeda', p.preservados_moeda) +
                linha('Ignorados', p.ignorados) +
                linha('Valor negociado', 'R$ ' + brl(p.vl_negociado)) +
                linha('Valor de permuta', 'R$ ' + brl(p.vlr_permuta)) +
                linha('CUBs da unidade', Number(p.cubs || 0).toLocaleString('pt-BR', {minimumFractionDigits: 4})) +
                linha('Índice após a entrega', e.indice ? esc(e.indice) + ' · entrega ' + dataBr(e.data) + ' · acréscimo ' + brl(e.acrescimo) + '%' : '-')
            );
            var m = (p.motivos || []).map(function (x) {
                return '<div class="fu-motivo"><b>' + x.qtd + '</b> · ' + esc(x.motivo) + '<small>Títulos: ' + x.titulos.join(', ') + (x.qtd > x.titulos.length ? '…' : '') + '</small></div>';
            }).join('');
            if ((p.cub_sem_cotacao || []).length) {
                m += '<div class="fu-motivo"><b>' + p.cub_sem_cotacao.length + '</b> · CUB não encontrado para a emissão (campo de CUB fica vazio).<small>' +
                     p.cub_sem_cotacao.slice(0, 25).map(function (c) { return c.titulo + ' (' + esc(c.emissao) + ')'; }).join(', ') + '</small></div>';
            }
            $('#vm-motivos').html(m ? '<div class="fu-modal-texto" style="margin-bottom:6px">Registros ignorados e motivo</div>' + m : '');
            $('#vm-confirmar').prop('disabled', p.atualizar < 1);
            $('#modal-vincular-moeda').modal('show');
        })
        .fail(function (x) {
            var r = x.responseJSON || {};
            var msg = (r.bloqueio && r.bloqueio.mensagem) || r.message || 'Não foi possível carregar a prévia do financeiro.';
            aviso(esc(msg));
        })
        .always(function () { $btn.prop('disabled', false); });
    });

    $(document).on('click', '#vm-confirmar', function () {
        var $ok = $(this), $cancel = $('#vm-cancelar');
        if ($ok.data('busy')) return;
        $ok.data('busy', true).prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Processando...');
        $cancel.prop('disabled', true);
        $.ajax({type: 'POST', dataType: 'json', url: url + '/projetos/vincularMoeda/' + projetoId, data: {_token: token(), confirmar: 'S'}})
        .done(function (r) {
            // fecha o modal antes do Swal de retorno
            $('#modal-vincular-moeda').one('hidden.bs.modal', function () {
                renderBloco(r.resumo);
                var h = r.atualizados + (r.atualizados == 1 ? ' título atualizado.' : ' títulos atualizados.') + (r.auditoria ? '<br>Auditoria nº ' + r.auditoria + '.' : '');
                var sem = r.cub_sem_cotacao || [];
                if (sem.length) h += '<br><b>CUB não encontrado em ' + sem.length + ' título(s).</b>';
                Swal.fire({type: sem.length ? 'warning' : 'success', title: r.atualizados ? 'Moeda vinculada!' : 'Nada a atualizar', html: h});
            }).modal('hide');
        })
        .fail(function (x) {
            var m = (x.responseJSON && x.responseJSON.message) || 'Não foi possível vincular a moeda ao financeiro.';
            $('#modal-vincular-moeda').one('hidden.bs.modal', function () { aviso(esc(m)); }).modal('hide');
        })
        .always(function () {
            $ok.data('busy', false).prop('disabled', false).html('<i class="fas fa-link"></i> Confirmar e vincular');
            $cancel.prop('disabled', false);
        });
    });

    $(document).on('click', '#vm-cancelar', function () { $('#modal-vincular-moeda').modal('hide'); });

    /* ---------- Cotacao historica da competencia da data-base (Cotacao e Valor convertido) ---------- */
    function numBr(v) { v = String(v == null ? '' : v).trim(); if (v.indexOf(',') > -1) v = v.replace(/\./g, '').replace(',', '.'); v = parseFloat(v); return isNaN(v) ? 0 : v; }
    function fmt(n, d) { return Number(n || 0).toLocaleString('pt-BR', {minimumFractionDigits: d, maximumFractionDigits: d}); }

    function calculo_pela_moeda(moedaId, opts) {
        opts = opts || {};
        var dataBase = $('#data_base').val(), negociado = numBr($('#vl_negociado').val()), $rot = $('#cotacao_competencia');
        if (!moedaId) { $rot.text(''); return; }
        if (!dataBase) {
            if (!opts.soRotulo) {
                $('#valor_cotacao, #valor_convertido').val('');
                $rot.text('');
                Swal.fire({type: 'warning', title: 'Atenção!', html: 'Informe a data-base (data da venda) para buscar a cotação histórica.'});
            }
            return;
        }
        if (!opts.soRotulo) {
            $('#valor_cotacao, #valor_convertido').val('').prop('readonly', true);
            $rot.css('color', '#718496').text('Buscando cotação histórica...');
        }
        $.ajax({type: 'POST', dataType: 'json', url: url + '/projetos/cotacaoCompetencia', data: {_token: token(), moeda_id: moedaId, data_base: dataBase}})
        .done(function (r) {
            if (r.status === 'success') {
                $rot.css('color', '#258a64').text('Cotação histórica de ' + r.competencia);
                if (opts.soRotulo) return;
                $('#valor_cotacao').val(fmt(r.valor, 4));
                recalcularConvertido();
            } else {
                $rot.css('color', '#c94444').text('Sem cotação histórica' + (r.competencia ? ' de ' + r.competencia : ''));
                if (!opts.soRotulo) Swal.fire({type: 'warning', title: 'Cotação não encontrada', html: 'Não existe cotação de <b>' + esc(r.moeda || '') + '</b> para a competência <b>' + esc(r.competencia || '') + '</b>. Ajuste a data-base ou cadastre a cotação.'});
            }
        })
        .fail(function () { if (!opts.soRotulo) $rot.css('color', '#c94444').text('Não foi possível buscar a cotação.'); })
        .always(function () { $('#valor_cotacao, #valor_convertido').prop('readonly', false); });
    }
    window.calculo_pela_moeda = calculo_pela_moeda;

    // Valor em <moeda> = R$ negociado / cotacao (recalcula ao editar negociado ou cotacao)
    function recalcularConvertido() {
        var neg = numBr($('#vl_negociado').val()), cot = numBr($('#valor_cotacao').val());
        var conv = neg > 0 && cot > 0 ? neg / cot : 0;
        $('#valor_convertido').val(conv ? fmt(conv, 2) : '');
        // Indice CUB: o quadro "Cubs" fecha com a cotacao historica da data-base (nao com o CUB do mes atual)
        if (conv && /cub/i.test($('#moeda_id option:selected').text())) $('#cubs').val(fmt(conv, 4));
    }
    function rotuloMoeda() {
        var t = $.trim($('#moeda_id option:selected').text());
        $('#reservaNomeMoeda').text('Valor em ' + ($('#moeda_id').val() && t ? t : '...') + ':');
    }
    $(document).on('input keyup change blur', '#vl_negociado, #valor_cotacao', recalcularConvertido);

    $(document).on('change', '#moeda_id', function () { rotuloMoeda(); calculo_pela_moeda($(this).val()); });
    // Ao digitar a data o navegador dispara change com valor vazio/incompleto: so busca quando a data estiver completa (ano com 4 digitos)
    var tData;
    $(document).on('change input', '#data_base', function () {
        clearTimeout(tData);
        var v = $(this).val(), m = $('#moeda_id').val();
        if (!m || !/^\d{4}-\d{2}-\d{2}$/.test(v) || parseInt(v.substr(0, 4), 10) < 1990) return;
        tData = setTimeout(function () { calculo_pela_moeda(m); }, 400);
    });
    $(function () {
        rotuloMoeda();
        var db = document.getElementById('data_base'), moeda = document.getElementById('moeda_id');
        if (!db || !moeda || !moeda.value) return;
        // data-base corrigida (a salva era vazia/data atual): recalcula; senao so exibe a competencia da cotacao
        calculo_pela_moeda(moeda.value, {soRotulo: db.getAttribute('data-alterada') !== '1' || !db.value});
    });

    /* ---------- Alteracao do indice da unidade (ao salvar) ---------- */
    var decidido = false;
    function indicadorAlterado() {
        var o = $bloco.data();
        return String($('#moeda_id').val() || '') !== String(o.originalMoeda || '')
            || Math.abs(numBr($('#valor_cotacao').val()) - parseFloat(o.originalCotacao || 0)) > 0.000001
            || Math.abs(numBr($('#valor_convertido').val()) - parseFloat(o.originalConvertido || 0)) > 0.000001
            || String($('#data_base').val() || '') !== String(o.originalDataBase || '');
    }

    // Fase de captura: roda antes do handler de gravacao do projeto-formulario.js
    document.addEventListener('click', function (e) {
        var alvo = e.target.closest ? e.target.closest('#btn-salvar-unidade') : null;
        if (!alvo) return;
        if (decidido) { decidido = false; return; }
        if (!(parseInt($bloco.attr('data-total'), 10) > 0) || !indicadorAlterado()) { $('#recalculo_modo').val(''); return; }
        e.preventDefault();
        e.stopImmediatePropagation();
        $.getJSON(url + '/projetos/resumoFinanceiro/' + projetoId).done(function (f) {
            var abertos = Math.max(0, f.total - f.preservados);
            var cards = [['Total', f.total], ['Abertos', abertos], ['Preservados', f.preservados]];
            if (f.sem_moeda > 0) cards.push(['Sem moeda', f.sem_moeda]);
            $('#ai-resumo').html(cards.map(function (c) { return mini(c[1], c[0]); }).join(''));
            $('#modal-alteracao-indice').modal('show');
        }).fail(function () { aviso('Não foi possível carregar o resumo do financeiro.'); });
    }, true);

    function escolher(modo) {
        $('#recalculo_modo').val(modo === 'nao' ? '' : modo);
        $('#modal-alteracao-indice').modal('hide');
        decidido = true;
        $('#btn-salvar-unidade').trigger('click');
    }
    $(document).on('click', '#modal-alteracao-indice .fu-opcao', function () { escolher($(this).data('modo')); });
    $(document).on('keydown', '#modal-alteracao-indice .fu-opcao', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); escolher($(this).data('modo')); } });
    $(document).on('click', '#ai-cancelar', function () { $('#modal-alteracao-indice').modal('hide'); });
})(jQuery);
