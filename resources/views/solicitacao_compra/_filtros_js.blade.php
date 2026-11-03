<script>
$(function () {
    // Filtros da listagem: a query string (GET) e a fonte principal; o sessionStorage (chave da propria
    // tela) so restaura quando a tela abre sem filtros na URL. "Limpar filtros" apaga so a chave desta tela.
    var CHAVE = {!! json_encode($chaveFiltros) !!};
    var CAMPOS = ['nr_solicitacao', 'data_solicitacao', 'status', 'id_centro_custo', 'obs'];
    var $form = $('#form-filtros-solicitacao');
    var params = new URLSearchParams(location.search);

    function lerStorage() { try { return JSON.parse(sessionStorage.getItem(CHAVE) || 'null'); } catch (e) { return null; } }
    function salvarStorage(o) { try { sessionStorage.setItem(CHAVE, JSON.stringify(o)); } catch (e) {} }
    function limparStorage() { try { sessionStorage.removeItem(CHAVE); } catch (e) {} }
    function temFiltro(o) { return !!o && CAMPOS.some(function (c) { return !!o[c]; }); }
    function montarUrl(o, pagina) {
        var p = new URLSearchParams();
        CAMPOS.forEach(function (c) { if (o[c]) p.set(c, o[c]); });
        if (pagina && parseInt(pagina, 10) > 1) p.set('page', pagina);
        var q = p.toString();
        return location.pathname + (q ? '?' + q : '');
    }

    var daUrl = {};
    CAMPOS.forEach(function (c) { if (params.get(c)) daUrl[c] = params.get(c); });

    if (temFiltro(daUrl)) {
        salvarStorage($.extend({}, daUrl, {page: params.get('page') || ''}));
    } else {
        var guardado = lerStorage();
        if (temFiltro(guardado)) { // abriu sem filtros: reconstroi a URL GET com os filtros desta tela
            location.replace(montarUrl(guardado, params.get('page') || guardado.page));
            return;
        }
    }

    // Reaplica os valores da URL nos campos (cobre o F5 do navegador, que restaura valores antigos do formulario).
    CAMPOS.forEach(function (c) {
        var $campo = $form.find('[name="' + c + '"]');
        $campo.val(daUrl[c] || '');
        if ($campo.is('select')) { // o layout aplica Chosen em todo select: atualiza o widget visivel (e Select2, se houver)
            $campo.trigger('chosen:updated');
            if ($.fn.select2) $campo.trigger('change.select2');
        }
    });

    $form.on('submit', function (e) {
        e.preventDefault();
        var o = {};
        CAMPOS.forEach(function (c) { var v = $.trim($form.find('[name="' + c + '"]').val() || ''); if (v) o[c] = v; });
        if (temFiltro(o)) salvarStorage(o); else limparStorage();
        location.href = montarUrl(o, 1); // so parametros preenchidos, sempre na pagina 1
    });

    $('#limpar-filtros').on('click', function () {
        limparStorage();
        location.href = location.pathname;
    });
});
</script>
