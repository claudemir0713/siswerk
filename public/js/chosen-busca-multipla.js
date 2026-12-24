/* Chosen: busca por varias palavras, em qualquer ordem, sem acento e sem maiuscula.
   Ex.: "venda garagem" acha "RECEITA DE VENDA DE BOX/GARAGEM". Vale para todos os selects com Chosen do sistema.
   Uma palavra so: destaca o trecho como o Chosen normal. Varias: filtra sem destaque (o trecho nao e continuo). */
(function ($) {
    'use strict';
    if (!$) return;

    function semAcento(t) { return String(t).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); }

    function casar(texto) {
        var termos = semAcento(this.get_search_text()).split(/\s+/).filter(Boolean), alvo = semAcento(texto), primeiro = -1;
        if (!termos.length) return { index: 0 };
        for (var i = 0; i < termos.length; i++) {
            var pos = alvo.indexOf(termos[i]);
            if (pos < 0) return null;
            if (i === 0) primeiro = pos;
        }
        return { index: termos.length === 1 ? primeiro : String(texto).length };
    }

    function aplicar(ch) {
        if (ch && !ch.__buscaMultipla) { ch.search_string_match = casar; ch.__buscaMultipla = true; }
    }

    // todo Chosen novo avisa quando fica pronto
    $(document).on('chosen:ready', function (e, p) { aplicar(p && p.chosen); });
    // os que ja nasceram antes deste arquivo
    $(function () { $('select').each(function () { aplicar($(this).data('chosen')); }); });
})(window.jQuery);
