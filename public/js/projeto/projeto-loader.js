(function iniciarProjetoQuandoDependenciasEstiveremProntas(){
    'use strict';

    var scriptAtual = document.currentScript;
    var versao = scriptAtual ? scriptAtual.getAttribute('data-versao') || '' : '';
    var raiz = scriptAtual && scriptAtual.src ? scriptAtual.src.split('/js/projeto/')[0] : '';
    var tentativas = 0;

    function carregar(caminho, callback){
        var existente = document.querySelector('script[data-projeto-arquivo="' + caminho + '"]');
        if(existente){
            if(typeof callback === 'function'){
                if(existente.getAttribute('data-carregado') === '1'){
                    callback();
                }else{
                    existente.addEventListener('load', callback, {once:true});
                }
            }
            return;
        }

        var script = document.createElement('script');
        script.src = raiz + caminho + (versao ? '?v=' + encodeURIComponent(versao) : '');
        script.async = false;
        script.setAttribute('data-projeto-arquivo', caminho);
        script.onload = function(){
            script.setAttribute('data-carregado','1');
            if(typeof callback === 'function') callback();
        };
        script.onerror = function(){
            if(window.console && console.error) console.error('Nao foi possivel carregar ' + caminho);
        };
        document.body.appendChild(script);
    }

    function iniciar(){
        if(window.jQuery && window.jQuery.ajax){
            carregar('/js/projeto/projeto.js', function(){
                carregar('/js/projeto/projeto-formulario.js');
            });
            return;
        }

        tentativas++;
        if(tentativas < 200){
            window.setTimeout(iniciar,25);
        }else if(window.console && console.error){
            console.error('jQuery nao ficou disponivel para inicializar o modulo de projetos.');
        }
    }

    if(document.readyState === 'loading'){
        document.addEventListener('DOMContentLoaded', iniciar);
    }else{
        iniciar();
    }
})();
