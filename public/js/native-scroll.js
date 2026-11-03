(function (window, document, $) {
    'use strict';

    function removerNiceScrollDoConteudo() {
        if (!$ || !$.fn) {
            return;
        }

        var seletores = ['html', 'body', '#container', '#main-content', '#wrapper', '#wrapper-col-12'];

        seletores.forEach(function (seletor) {
            var $elemento = $(seletor);

            if (!$elemento.length || typeof $elemento.getNiceScroll !== 'function') {
                return;
            }

            try {
                var instancias = $elemento.getNiceScroll();

                if (instancias && instancias.length) {
                    instancias.remove();
                }
            } catch (erro) {
                if (window.console && console.warn) {
                    console.warn('Nao foi possivel remover o NiceScroll de ' + seletor + '.', erro);
                }
            }
        });
    }

    function removerTrilhosDoConteudo() {
        var trilhos = document.querySelectorAll('.nicescroll-rails');

        Array.prototype.forEach.call(trilhos, function (trilho) {
            if (trilho.closest && trilho.closest('#sidebar')) {
                return;
            }

            if (trilho.parentNode) {
                trilho.parentNode.removeChild(trilho);
            }
        });
    }

    function aplicarRolagemNativa() {
        removerNiceScrollDoConteudo();
        removerTrilhosDoConteudo();

        document.documentElement.classList.add('rolagem-nativa-ativa');

        if (document.body) {
            document.body.classList.add('rolagem-nativa-ativa');
        }
    }

    function observarNovosTrilhos() {
        if (!window.MutationObserver || !document.body) {
            return;
        }

        var observador = new MutationObserver(function (mutacoes) {
            var encontrouTrilho = mutacoes.some(function (mutacao) {
                return Array.prototype.some.call(mutacao.addedNodes || [], function (node) {
                    return node.nodeType === 1 && (
                        node.classList.contains('nicescroll-rails') ||
                        (node.querySelector && node.querySelector('.nicescroll-rails'))
                    );
                });
            });

            if (encontrouTrilho) {
                removerNiceScrollDoConteudo();
                removerTrilhosDoConteudo();
            }
        });

        observador.observe(document.body, { childList: true, subtree: true });
    }

    function iniciar() {
        aplicarRolagemNativa();
        observarNovosTrilhos();

        window.setTimeout(aplicarRolagemNativa, 100);
        window.setTimeout(aplicarRolagemNativa, 500);

        window.addEventListener('resize', aplicarRolagemNativa);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
}(window, document, window.jQuery));
