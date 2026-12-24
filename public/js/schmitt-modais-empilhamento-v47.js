(function ($) {
    'use strict';

    var baseModalZ = 1060;
    var step = 20;

    function modalText($modal) {
        return $.trim($modal.text()).toLowerCase();
    }

    function classify($modal) {
        /* modal com visual próprio: não é reclassificado pelo texto */
        if ($modal.hasClass('schmitt-sem-financeiro')) { return; }

        var text = modalText($modal);
        var id = String($modal.attr('id') || '').toLowerCase();

        if (/modalsenha|senha/.test(id) || /trocar senha|nova senha|confirma senha|confirmar senha/.test(text)) {
            $modal.addClass('schmitt-managed-modal schmitt-password-modal');
            $modal.removeClass('schmitt-finance-modal');
            return;
        }

        if (/financeiro|baixa\/edi[cç][aã]o|d[eé]bito\/cr[eé]dito|valor baixa|n[ºo] dpl|vencimento/.test(text)) {
            $modal.addClass('schmitt-managed-modal schmitt-finance-modal');
            $modal.removeClass('schmitt-password-modal');
        }
    }

    function classifyAll(scope) {
        $(scope).find('.modal').addBack('.modal').each(function () {
            classify($(this));
        });
    }

    function normalizeStack() {
        var $open = $('.modal.show:visible, .modal.in:visible').filter('.schmitt-managed-modal');
        $('.modal.schmitt-managed-modal').removeClass('schmitt-modal-top');

        $open.each(function (index) {
            var z = baseModalZ + (index * step);
            $(this).css('z-index', z);
        });

        var $backdrops = $('.modal-backdrop');
        $backdrops.each(function (index) {
            var ownerIndex = Math.min(index, Math.max($open.length - 1, 0));
            $(this).css('z-index', baseModalZ - 10 + (ownerIndex * step));
        });

        if ($open.length) {
            $open.last().addClass('schmitt-modal-top');
            $('body').addClass('modal-open');
        }
    }

    function removeOrphanBackdrops() {
        var openCount = $('.modal.show:visible, .modal.in:visible').length;
        var $backdrops = $('.modal-backdrop');

        if (openCount === 0) {
            $backdrops.remove();
            $('body').removeClass('modal-open');
            return;
        }

        while ($backdrops.length > openCount) {
            $backdrops.last().remove();
            $backdrops = $('.modal-backdrop');
        }

        $('body').addClass('modal-open');
    }

    $(function () {
        classifyAll(document);

        $(document).on('show.bs.modal', '.modal', function () {
            classify($(this));
        });

        $(document).on('shown.bs.modal', '.modal', function () {
            classify($(this));
            setTimeout(normalizeStack, 0);
        });

        $(document).on('hidden.bs.modal', '.modal', function () {
            setTimeout(function () {
                removeOrphanBackdrops();
                normalizeStack();
            }, 0);
        });

        new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) {
                        classifyAll(node);
                    }
                });
            });
            normalizeStack();
        }).observe(document.body, { childList: true, subtree: true });
    });
})(jQuery);
