/* Avisos e confirmações do sistema: sempre SweetAlert, nunca alert()/confirm().
 * ATENÇÃO: o sweetalert2.all.min.js é o do Schmitt, versão 7.33.1. Nesta versão o ícone
 * é `type` (não `icon`), o callback é `onOpen` (não `didOpen`) e o resultado traz `value`
 * (não `isConfirmed`). Usar a API nova aqui some com o ícone e quebra as confirmações. */
window.UI = (function () {
    'use strict';

    var azul = '#163a5f';

    function aviso(tipo, titulo, texto) {
        return Swal.fire({ type: tipo, title: titulo, text: texto || '', confirmButtonColor: azul });
    }

    /** Devolve Promise<boolean>. */
    function confirmar(titulo, texto, rotuloSim) {
        return Swal.fire({
            type: 'question',
            title: titulo,
            text: texto || '',
            showCancelButton: true,
            confirmButtonText: rotuloSim || 'Sim',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: azul,
            reverseButtons: true
        }).then(function (r) { return !!(r && r.value); });
    }

    /** POST/PUT/DELETE em JSON com CSRF. Rejeita com {mensagem} quando a resposta não é 2xx. */
    function requisicao(metodo, url, dados) {
        var token = document.querySelector('meta[name=csrf-token]').content;
        return fetch(url, {
            method: metodo,
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: dados ? JSON.stringify(dados) : null
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) {
                    var primeiro = j.errors ? Object.keys(j.errors).map(function (k) { return j.errors[k][0]; })[0] : null;
                    return Promise.reject({ mensagem: j.mensagem || primeiro || j.message || 'Não foi possível concluir a operação.' });
                }
                return j;
            });
        });
    }

    /** Copia o data-copiar do botão (jQuery) e troca o ícone por um "certo" por instantes. */
    function copiar($b) {
        var texto = String($b.attr('data-copiar'));
        function ok() {
            $b.addClass('ok').find('i').attr('class', 'fas fa-check');
            setTimeout(function () { $b.removeClass('ok').find('i').attr('class', 'far fa-copy'); }, 1500);
        }
        function manual() {
            /* o campo temporário fica ao lado do botão: fora do modal o Bootstrap rouba o foco */
            var campo = document.createElement('textarea');
            campo.value = texto;
            campo.style.cssText = 'position:absolute;opacity:0';
            $b[0].parentNode.appendChild(campo);
            campo.select();
            var feito = document.execCommand('copy');
            campo.parentNode.removeChild(campo);
            if (feito) { ok(); } else { aviso('warning', 'Não foi possível copiar', texto); }
        }
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(texto).then(ok, manual); } else { manual(); }
    }

    return {
        copiar: copiar,
        aviso: aviso,
        confirmar: confirmar,
        post: function (url, dados) { return requisicao('POST', url, dados); },
        put: function (url, dados) { return requisicao('PUT', url, dados); },
        excluir: function (url) { return requisicao('DELETE', url); }
    };
})();
