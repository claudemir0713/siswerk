/**
 * Indicador global de "Salvando..." (todas as telas, exceto kanban).
 *
 * - Toda requisicao AJAX nao-GET disparada por uma acao do usuario (clique/Enter) abre um Swal com spinner,
 *   que bloqueia a tela (impede clique duplo) e fecha sozinho ao terminar. Se o codigo da tela abrir o proprio
 *   Swal (sucesso, erro, loading proprio), ele prevalece: so fechamos o nosso.
 * - Formularios enviados do jeito tradicional (recarregam a pagina) mostram o mesmo aviso e nao deixam enviar duas vezes.
 *
 * Opt-out: $.ajax({..., semSalvando: true}), <form data-sem-salvando> ou qualquer elemento dentro de [class*="kanban"].
 */
(function ($) {
    'use strict';
    if (!$ || typeof Swal === 'undefined') { return; }

    var TITULO = 'Salvando...';
    var JANELA_GESTO = 1500;      // ms: requisicao so conta como "acao do usuario" se vier logo apos clique/Enter
    var gesto = {t: 0, kanban: false};
    var pendentes = 0;
    var naPaginaKanban = /kanban/i.test(location.pathname);

    function noKanban(el) { try { return naPaginaKanban || !!$(el).closest('[class*="kanban"]').length; } catch (e) { return false; } }
    function marca(e) { gesto = {t: Date.now(), kanban: noKanban(e.target)}; }

    $(document).on('mousedown touchstart', 'button, a, input[type=submit], input[type=button], .btn, [role=button], [data-acao], [class*="btn"]', marca);
    $(document).on('keydown', function (e) { if (e.key === 'Enter') { marca(e); } });

    // ícone de informação menor, para o aviso não ficar alto demais
    // aviso compacto e moderno em todas as telas: sem ícone, sem o botão que vira círculo, só um spinner próprio
    $('<style>'
        + '.sch-salvando.swal2-popup{width:22em!important;padding:32px 28px 28px!important;border-radius:18px!important;box-shadow:0 24px 60px rgba(16,35,63,.28)!important}'
        + '.sch-salvando .swal2-icon,.sch-salvando .swal2-actions,.sch-salvando .swal2-confirm,.sch-salvando .swal2-cancel,.sch-salvando .swal2-loader{display:none!important}'
        + '.sch-salvando .swal2-title{font-size:18px!important;font-weight:800!important;color:#16263a!important;margin:0 0 4px!important;padding:0!important}'
        + '.sch-salvando .swal2-content,.sch-salvando .swal2-html-container{font-size:13px!important;color:#7a8a9e!important;margin:0!important}'
        + '.sch-salvando.swal2-popup::after{content:"";display:block;width:38px;height:38px;margin:20px auto 0;border-radius:50%;border:4px solid #e3ecf8;border-top-color:#2477d4;border-right-color:#5aa3f0;animation:schSpin .8s linear infinite}'
        + '@keyframes schSpin{to{transform:rotate(360deg)}}'
        + '</style>').appendTo('head');

    function nosso() {
        try { return Swal.isVisible() && $(Swal.getTitle()).text() === TITULO; } catch (e) { return false; }
    }
    function ocupadoPorOutro() {
        try { return Swal.isVisible() && Swal.isLoading() && !nosso(); } catch (e) { return false; }
    }
    function mostrar(texto) {
        try {
            Swal.fire({
                title: TITULO, text: texto || 'Aguarde, não feche esta janela.', type: 'info', icon: 'info', customClass: 'sch-salvando' + (document.querySelector('script[src*="comercial/comercial.js"]') ? ' cm-swal' : ''), allowOutsideClick: false, allowEscapeKey: false,
                showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }
            });
        } catch (e) { /* sem Swal: segue sem aviso */ }
    }

    $(document).ajaxSend(function (ev, xhr, opts) {
        var m = String(opts.type || opts.method || 'GET').toUpperCase();
        if (m === 'GET' || m === 'HEAD' || opts.semSalvando || opts.global === false) { return; }
        if (Date.now() - gesto.t > JANELA_GESTO || gesto.kanban) { return; }
        xhr.__salvando = true;
        pendentes++;
        if (!nosso() && !ocupadoPorOutro()) { mostrar(); }
    });

    $(document).ajaxComplete(function (ev, xhr) {
        if (!xhr || !xhr.__salvando) { return; }
        pendentes = Math.max(0, pendentes - 1);
        if (pendentes === 0 && nosso()) { Swal.close(); }
    });

    /* Envio tradicional de formulario (recarrega a pagina): avisa e impede duplo envio. */
    $(document).on('submit', 'form', function (e) {
        var f = this, $f = $(f);
        if (e.isDefaultPrevented()) { return; }                          // formularios AJAX tratam por conta propria
        if (String(f.method || 'get').toLowerCase() === 'get') { return; }
        if (f.target && f.target !== '_self') { return; }                // abre em outra aba/janela
        if ($f.is('[data-sem-salvando]') || noKanban(f)) { return; }
        if (f.__enviando) { e.preventDefault(); return; }
        f.__enviando = true;
        $f.find('button[type=submit], input[type=submit]').prop('disabled', true);
        mostrar();
        /* se a resposta for um download (a pagina nao recarrega), libera depois de um tempo */
        setTimeout(function () {
            f.__enviando = false;
            $f.find('button[type=submit], input[type=submit]').prop('disabled', false);
            if (nosso()) { Swal.close(); }
        }, 20000);
    });
    $(window).on('pageshow', function () { if (nosso()) { Swal.close(); } });
})(window.jQuery);
