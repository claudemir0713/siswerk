/* Enter passa para o proximo campo em todas as telas (comportamento de Tab).
 * - Textarea (quebra de linha), botoes, links, SweetAlert e campos com data-enter="off" mantem o Enter nativo.
 * - No ultimo campo do formulario/janela o Enter nao e interceptado (um formulario ainda e enviado normalmente).
 * - Campos "chosen" (select pesquisavel): Enter escolhe o item destacado e segue para o proximo campo. */
(function () {
    'use strict';

    var TIPOS_IGNORADOS = ['submit', 'button', 'reset', 'image', 'file', 'hidden'];

    function visivel(el) {
        return !!(el.offsetWidth || el.offsetHeight || el.getClientRects().length);
    }

    /* componente visual que substitui o select nativo: chosen ou o select pesquisavel das janelas de Terrenos (.tz-ss) */
    function chosenDe(select) {
        var c = select.nextElementSibling;
        return c && c.classList && (c.classList.contains('chosen-container') || c.classList.contains('tz-ss')) ? c : null;
    }

    function escopo(el) {
        return el.closest('[data-enter-escopo]') || el.closest('form') || el.closest('.modal, .tz-modal') || document.body;
    }

    /** Campos navegaveis do escopo, na ordem do documento (selects com chosen entram pelo select original). */
    function campos(raiz) {
        var lista = [];
        var todos = raiz.querySelectorAll('input, select, textarea');
        for (var i = 0; i < todos.length; i++) {
            var el = todos[i];
            if (el.disabled || el.readOnly || el.tabIndex < 0) continue;
            if (el.closest('.chosen-container, .tz-ss, .tz-ss-pop')) continue;
            if (el.closest('[data-enter="off"]')) continue;
            if (el.tagName === 'INPUT' && TIPOS_IGNORADOS.indexOf((el.type || 'text').toLowerCase()) >= 0) continue;
            var ch = el.tagName === 'SELECT' ? chosenDe(el) : null;
            if (!(ch ? visivel(ch) : visivel(el))) continue;
            lista.push(el);
        }
        return lista;
    }

    function focar(el) {
        var visual = el.tagName === 'SELECT' ? chosenDe(el) : null;
        if (visual && visual.classList.contains('tz-ss')) {
            var b = visual.querySelector('.tz-ss-btn');
            if (b) b.focus();
            return;
        }
        if (visual && window.jQuery) {
            window.jQuery(el).trigger('chosen:activate');
            return;
        }
        el.focus();
        if (el.tagName === 'INPUT' && /^(text|search|tel|url|email|number|password)$/i.test(el.type || 'text') && el.select) {
            try { el.select(); } catch (e) { /* alguns tipos nao permitem selecao */ }
        }
    }

    /** Move o foco para o campo seguinte a "atual" (elemento original). Retorna false se nao ha proximo. */
    function proximo(atual) {
        var lista = campos(escopo(atual));
        var i = lista.indexOf(atual);
        if (i < 0 || i >= lista.length - 1) return false;
        focar(lista[i + 1]);
        return true;
    }

    window.schmittEnterProximo = proximo; /* usado pelo select pesquisavel das janelas */

    function selectDoChosen(container) {
        var s = container.previousElementSibling;
        return s && s.tagName === 'SELECT' ? s : null;
    }

    /* Fase de captura: o chosen trata o Enter no proprio container, entao registramos antes se a lista estava aberta. */
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.shiftKey || e.ctrlKey || e.altKey || e.metaKey || e.isComposing) return;
        var alvo = e.target;
        if (!alvo || !alvo.closest) return;
        var container = alvo.closest('.chosen-container');
        if (!container || alvo.closest('.swal2-container') || container.closest('[data-enter="off"]')) return;
        var select = selectDoChosen(container);
        if (!select) return;
        if (container.classList.contains('chosen-with-drop')) {
            /* lista aberta: o chosen escolhe o item; depois seguimos para o proximo campo */
            setTimeout(function () { proximo(select); }, 0);
        } else if (proximo(select)) {
            e.preventDefault();
            e.stopPropagation();
        }
    }, true);

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || e.defaultPrevented || e.shiftKey || e.ctrlKey || e.altKey || e.metaKey || e.isComposing) return;
        var el = e.target;
        if (!el || !el.tagName) return;
        var tag = el.tagName;
        if (tag !== 'INPUT' && tag !== 'SELECT') return; /* textarea, botoes, links e conteudo editavel ficam como estao */
        if (tag === 'INPUT' && TIPOS_IGNORADOS.indexOf((el.type || 'text').toLowerCase()) >= 0) return;
        if (el.closest('.chosen-container, .tz-ss, .tz-ss-pop, .swal2-container, [data-enter="off"]')) return;
        if (el.readOnly || el.disabled) return;
        if (proximo(el)) e.preventDefault();
    });
})();
