/* Regra visual Schmitt para SweetAlert:
 *  1. todo Swal recebe a classe schmitt-swal-container (z-index acima de tudo, ver css/schmitt-swal.css);
 *  2. schmittSwalAposModal fecha o modal (e o backdrop) ANTES de abrir o Swal. */
(function ($, Swal) {
    'use strict';
    if (!Swal || !$) return;

    var CLASSE = 'schmitt-swal-container';
    var fireOriginal = Swal.fire;

    Swal.fire = function () {
        var args = Array.prototype.slice.call(arguments);
        var opcoes = args[0];

        // Formato Swal.fire('titulo', 'texto', 'tipo') vira objeto para receber o hook.
        if (typeof opcoes !== 'object' || opcoes === null) {
            opcoes = {title: args[0], html: args[1], type: args[2]};
            args = [opcoes];
        } else {
            opcoes = $.extend({}, opcoes);
            args[0] = opcoes;
        }

        var antes = opcoes.onBeforeOpen;
        opcoes.onBeforeOpen = function (elemento) {
            var container = Swal.getContainer();
            if (container) container.classList.add(CLASSE);
            if (typeof antes === 'function') return antes.apply(this, arguments);
        };

        return fireOriginal.apply(Swal, args);
    };

    /** Remove backdrops sobrando e so tira modal-open se nao houver outro modal aberto. */
    function limparBackdrops() {
        var abertos = $('.modal.show:visible, .modal.in:visible').length;
        var $backdrops = $('.modal-backdrop');

        if (!abertos) {
            $backdrops.remove();
            $('body').removeClass('modal-open').css('padding-right', '');
            return;
        }
        while ($backdrops.length > abertos) {
            $backdrops.last().remove();
            $backdrops = $('.modal-backdrop');
        }
        $('body').addClass('modal-open');
    }

    /**
     * Fecha o modal, espera ele sumir de vez (modal e backdrop) e so entao abre o Swal.
     * @param {jQuery|string} modal    modal a fechar (null/vazio: so abre o Swal)
     * @param {object}        opcoes   opcoes do Swal.fire
     * @param {function}      aoConfirmar chamada depois do OK (ex.: atualizar a tela)
     * @param {jQuery|string} foco     elemento que recebe o foco depois (opcional)
     */
    window.schmittSwalAposModal = function (modal, opcoes, aoConfirmar, foco) {
        var $modal = modal ? $(modal) : $();
        var $foco = foco ? $(foco) : $(document.activeElement);

        function abrir() {
            limparBackdrops();
            Swal.fire(opcoes).then(function (resultado) {
                if (typeof aoConfirmar === 'function') aoConfirmar(resultado);
                if ($foco.length && $.contains(document, $foco[0])) {
                    try { $foco[0].focus(); } catch (e) {}
                }
            });
        }

        if (!$modal.length || !$modal.hasClass('show')) {
            abrir();
            return;
        }

        var aberto = false;
        function seguir() {
            if (aberto) return;
            aberto = true;
            // O script de empilhamento (v47) tambem limpa backdrops em setTimeout 0.
            setTimeout(abrir, 10);
        }
        $modal.one('hidden.bs.modal', seguir);
        $modal.modal('hide');
        setTimeout(seguir, 700); // rede de seguranca: animacao do modal interrompida
    };
})(window.jQuery, window.Swal);
