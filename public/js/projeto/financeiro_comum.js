/* Funcoes comuns da Visao Financeira e do Fluxo de Caixa Previsto (jQuery/AJAX, sem recarregar a pagina). */
window.FV = (function ($) {
    'use strict';

    var MESES = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }

    function inteiro(v) { return Math.round(Math.abs(Number(v) || 0)); }

    /** R$ 1.234 (sem centavos, como nas previas); negativo = -R$ 1.234. */
    function brl(v) {
        v = Number(v) || 0;
        return (v < 0 && inteiro(v) > 0 ? '-' : '') + 'R$ ' + inteiro(v).toLocaleString('pt-BR');
    }

    /** Com centavos (detalhamento, onde o valor exato importa). */
    function brl2(v) {
        v = Number(v) || 0;
        return (v < 0 ? '-' : '') + 'R$ ' + Math.abs(v).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function curto(v) {
        var a = Math.abs(Number(v) || 0), s = v < 0 ? '-' : '';
        if (a >= 1e6) return s + (a / 1e6).toFixed(2).replace('.', ',') + ' mi';
        if (a >= 1e3) return s + Math.round(a / 1e3) + ' mil';
        return s + Math.round(a);
    }

    function pct(v) { return (Number(v) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 1, maximumFractionDigits: 1}) + '%'; }

    function data(iso) {
        var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
        return m ? m[3] + '/' + m[2] + '/' + m[1] : '';
    }

    function mesAno(ym) {
        var m = /^(\d{4})-(\d{2})$/.exec(ym || '');
        return m ? MESES[Number(m[2]) - 1] + ' / ' + m[1] : '';
    }

    function erro(msg) {
        Swal.fire({type: 'error', icon: 'error', title: 'Não foi possível concluir', text: msg || 'Tente novamente.'});
    }

    function post(url, dados) {
        return $.ajax({
            url: url, method: 'POST', dataType: 'json',
            data: $.extend({_token: $('meta[name="csrf-token"]').attr('content')}, dados || {})
        });
    }

    function msgErro(xhr) {
        if (xhr && xhr.status === 403) return 'Você não tem permissão para esta tela.';
        if (xhr && xhr.status === 419) return 'Sessão expirada. Atualize a página.';
        return 'Falha ao consultar os dados.';
    }

    /** Preenche um <select> mantendo o valor atual quando ainda existir. */
    function opcoes($sel, html) {
        var atual = $sel.val();
        $sel.html(html);
        if (atual !== null && $sel.find('option').filter(function () { return this.value === atual; }).length) $sel.val(atual);
    }

    return {esc: esc, brl: brl, brl2: brl2, curto: curto, pct: pct, data: data, mesAno: mesAno, erro: erro, post: post, msgErro: msgErro, opcoes: opcoes, MESES: MESES};
})(jQuery);
