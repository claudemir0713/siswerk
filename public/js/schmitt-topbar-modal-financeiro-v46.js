(function ($) {
    'use strict';
    function markFinanceModal(scope) {
        $(scope).find('.modal').addBack('.modal').each(function () {
            var $modal = $(this);
            if ($modal.hasClass('schmitt-sem-financeiro')) { return; }
            var text = $.trim($modal.text()).toLowerCase();
            if (/financeiro|baixa\/edi[cç][aã]o|d[eé]bito\/cr[eé]dito|valor baixa|n[ºo] dpl|vencimento/.test(text)) {
                $modal.addClass('schmitt-finance-modal');
            }
        });
    }
    $(function () {
        markFinanceModal(document);
        $(document).on('show.bs.modal shown.bs.modal', '.modal', function () { markFinanceModal(this); });
        new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) { markFinanceModal(node); }
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    });
})(jQuery);
