/* Controle de recebimentos por unidade (planilha mes x ano). Somente leitura. */
(function ($) {
    'use strict';
    var MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
    var token = function () { return $('meta[name="csrf-token"]').attr('content'); };
    function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }
    function fmt(n, d) { return Number(n || 0).toLocaleString('pt-BR', {minimumFractionDigits: d, maximumFractionDigits: d}); }

    function celula(c, ano, mes) {
        if (!c) return '<td class="ru-vazio"></td><td class="ru-vazio"></td><td class="ru-vazio"></td>';
        var cls = (c.quitado ? 'ru-pago' : '') + ' ru-clic';
        var at = ' data-ano="' + ano + '" data-mes="' + mes + '"';
        var tit = 'Abrir o financeiro da parcela (' + String(mes).padStart(2, '0') + '/' + ano + ')';
        return '<td class="num ' + cls + (c.estimada ? ' ru-est' : '') + '"' + at + ' title="' + (c.estimada ? 'Cotação estimada (última disponível). ' : '') + tit + '">' + (c.cotacao != null ? fmt(c.cotacao, 2) : '') + '</td>' +
               '<td class="num ' + cls + '"' + at + ' title="' + tit + '">' + fmt(c.qtd, 4) + '</td>' +
               '<td class="num ' + cls + '"' + at + ' title="' + tit + '">' + fmt(c.valor, 2) + '</td>';
    }
    function card(rot, val) { return val == null || val === '' ? '' : '<div class="ru-card-i"><span>' + rot + '</span><b>' + val + '</b></div>'; }
    function contrato(k) {
        if (!k) return '';
        return '<div class="ru-contrato">' +
            card('Situação', esc(k.status)) + card('Data da venda', esc(k.data_venda)) + card('Data base', esc(k.data_base)) +
            card('Valor do contrato', 'R$ ' + fmt(k.valor, 2)) + (k.permuta ? card('Permuta', 'R$ ' + fmt(k.permuta, 2)) : '') +
            card('Moeda / índice', esc(k.moeda)) + card('Cotação base', k.cotacao_base ? 'R$ ' + fmt(k.cotacao_base, 2) : null) +
            card('Qtd moeda', k.qtd_moeda ? fmt(k.qtd_moeda, 4) : null) + card('Comissão', k.comissao ? 'R$ ' + fmt(k.comissao, 2) : null) +
            card('M²', k.m2 ? fmt(k.m2, 2) : null) + card('Vagas', k.vagas) +
        '</div>' + (k.descricao ? '<div class="ru-desc">' + esc(k.descricao) + '</div>' : '');
    }
    var atual = null;

    function monta(r) {
        atual = r.unidade;
        var anos = r.anos, h = '';
        h += '<div class="ru-titulo"><b>' + esc(r.unidade.empreendimento) + ' - Apto ' + esc(r.unidade.apto) + '</b> &nbsp; ' + esc(r.unidade.cliente || '') + '</div>' + contrato(r.contrato);
        h += '<div class="ru-scroll"><table class="ru-tabela"><thead><tr><th rowspan="2" class="ru-mes">Mês</th>';
        $.each(anos, function (i, a) { h += '<th colspan="3" class="ru-ano">' + a + '</th>'; });
        h += '</tr><tr>';
        $.each(anos, function () { h += '<th>Cotação</th><th>Qtd moeda</th><th>Valor real</th>'; });
        h += '</tr></thead><tbody>';
        for (var m = 1; m <= 12; m++) {
            h += '<tr><th class="ru-mes">' + MESES[m - 1] + '</th>';
            $.each(anos, function (i, a) { h += celula((r.celulas[a] || {})[m], a, m); });
            h += '</tr>';
        }
        h += '</tbody><tfoot><tr><th class="ru-mes">Total</th>';
        $.each(anos, function (i, a) { h += '<td></td><td class="num">' + fmt(r.totais[a].qtd, 4) + '</td><td class="num">R$ ' + fmt(r.totais[a].valor, 2) + '</td>'; });
        h += '</tr></tfoot></table></div>';
        h += '<div class="ru-geral"><span>Total geral</span> <b>' + fmt(r.geral.qtd, 4) + '</b> moeda &nbsp;|&nbsp; <b>R$ ' + fmt(r.geral.valor, 2) + '</b>' +
             ' <span class="ru-legenda"><i class="ru-pago"></i> pago</span> <span class="ru-legenda"><i class="ru-est-l">it.</i> cotação estimada (última disponível)</span></div>';
        return h;
    }

    // acima do menu lateral/topo (que usam z-index altos) e de qualquer outro modal
    $(document).on('shown.bs.modal', '#ru-modal', function () {
        $(this).css('z-index', 300000);
        $('.modal-backdrop').last().css('z-index', 299990);
    });

    // link da lista: abre a planilha da unidade num modal
    $(document).on('click', '.ru-abrir-planilha', function (e) {
        e.preventDefault();
        var id = $(this).data('reserva');
        $('#ru-planilha').html('<p class="text-muted">Carregando...</p>');
        $('#ru-excel, #ru-imprimir, #ru-cadastro').hide();
        $('#ru-modal').appendTo('body').modal('show'); // fora do container da pagina, para ficar acima do backdrop
        $.ajax({type: 'POST', dataType: 'json', url: url + '/financeiro/listaRecebimentoUnidadeDados', data: {_token: token(), reserva: id}})
        .done(function (r) {
            if (!r.anos.length) {
                $('#ru-planilha').html('<p class="text-muted">Esta unidade não possui títulos de receita lançados.</p>');
                return;
            }
            $('#ru-planilha').html(monta(r));
            $('#ru-cadastro').attr('href', url + '/projetos/editar/' + id).show();
            $('#ru-excel').attr('href', url + '/financeiro/listaRecebimentoUnidadeExcel/' + id).show();
            $('#ru-imprimir').attr('href', url + '/financeiro/listaRecebimentoUnidadePdf/' + id).show();
        })
        .fail(function () {
            $('#ru-modal').one('hidden.bs.modal', function () { Swal.fire({type: 'error', title: 'Atenção', text: 'Não foi possível carregar o controle da unidade.'}); }).modal('hide');
        });
    });
    // clique na parcela: abre o Financeiro filtrado (empreendimento, cliente e vencimento do mês) em outra aba
    $(document).on('click', '#ru-planilha td.ru-clic', function () {
        if (!atual) return;
        var ano = Number($(this).data('ano')), mes = Number($(this).data('mes'));
        var p = $.param({Ca: atual.ca, Cli: atual.cod_cli, TipoDataF: 'DataVenc',
            dtI: ano + '-' + String(mes).padStart(2, '0') + '-01',
            dtF: ano + '-' + String(mes).padStart(2, '0') + '-' + String(new Date(ano, mes, 0).getDate()).padStart(2, '0')});
        window.open(url + '/financeiro?' + p, '_blank');
    });
})(jQuery);
