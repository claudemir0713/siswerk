<script>
$(function () {
    $(document).on('click', '.excluir-solicitacao', function () {
        let botao = $(this);
        Swal.fire({
            type: 'warning',
            title: 'Excluir solicitação?',
            html: 'A solicitação ' + botao.data('nr') + ' e todos os seus itens serão excluídos.',
            showCancelButton: true,
            confirmButtonText: 'Sim, excluir',
            cancelButtonText: 'Cancelar'
        }).then(function (resultado) {
            if (!resultado.value) return;
            $.ajax({
                url: botao.data('url'),
                type: 'POST',
                data: {_method: 'DELETE', _token: $('meta[name="csrf-token"]').attr('content')},
                dataType: 'json'
            }).done(function (r) {
                // Recarrega so a listagem, na mesma URL (filtros + pagina). Se a pagina ficar vazia, volta uma pagina.
                let restantes = botao.closest('tbody').find('tr').filter(function () { return !$(this).children('td').first().is('[colspan]'); }).length - 1;
                let recarregar = function () {
                    if (r.type !== 'success') return;
                    let params = new URLSearchParams(location.search), pagina = parseInt(params.get('page') || '1', 10);
                    if (restantes <= 0 && pagina > 1) {
                        if (pagina - 1 > 1) params.set('page', pagina - 1); else params.delete('page');
                        let q = params.toString();
                        location.href = location.pathname + (q ? '?' + q : '');
                    } else {
                        location.reload();
                    }
                };
                Swal.fire({type: r.type, title: r.title, html: r.html, timer: r.timer || undefined, showConfirmButton: !r.timer}).then(recarregar);
            }).fail(function (xhr) {
                let r = xhr.responseJSON || {};
                Swal.fire({type: 'error', title: r.title || 'Erro', html: r.html || r.message || 'Erro ao excluir solicitação.'});
                if (xhr.status === 422) botao.closest('td').find('.excluir-solicitacao, .btn-outline-primary').remove();
            });
        });
    });
});
</script>
