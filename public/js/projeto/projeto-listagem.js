(function iniciarListagemQuandoJQueryEstiverPronto(){
    'use strict';

    if(!window.jQuery){
        window.setTimeout(iniciarListagemQuandoJQueryEstiverPronto,25);
        return;
    }

    var $ = window.jQuery;

    $(function(){
        var $filtros = $('#filtrosUnidades');
        if(!$filtros.length) return;

        $filtros.off('.unidadesListagem');
        $filtros.on('shown.bs.collapse.unidadesListagem hidden.bs.collapse.unidadesListagem', function(){
            var aberto = $(this).hasClass('show');
            var $botao = $('[data-target="#filtrosUnidades"]');

            $botao.find('.unidades-filter-icon')
                .toggleClass('fa-chevron-down',!aberto)
                .toggleClass('fa-chevron-up',aberto);

            $botao.find('span').text(aberto ? 'Esconder filtros' : 'Mostrar filtros');
        });
    });
})();
