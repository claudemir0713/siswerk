<script>
$(function () {
    // Eliminar pedido: confirmacao SweetAlert + AJAX (sem submit tradicional).
    $(document).on('click', '.eliminar-pedido', function (event) {
        event.preventDefault();
        let link = $(this);
        if (link.data('processando')) return;

        Swal.fire({
            title: 'Eliminar pedido aberto?',
            text: 'O pedido e seus itens serão eliminados. As quantidades correspondentes retornarão para a solicitação de origem.',
            type: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Sim, eliminar',
            cancelButtonText: 'Cancelar'
        }).then(function (resultado) {
            if (!resultado.value || link.data('processando')) return;
            link.data('processando', true).addClass('disabled');

            Swal.fire({
                title: 'Eliminando...',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                onBeforeOpen: function () { Swal.showLoading(); }
            });

            $.ajax({
                url: link.data('url'),
                type: 'POST',
                dataType: 'json',
                data: {id: link.data('id'), _token: $('meta[name="csrf-token"]').attr('content')}
            }).done(function (r) {
                link.closest('tr').fadeOut(250, function () { $(this).remove(); });
                Swal.fire({type: 'success', title: 'Sucesso', text: r.message, timer: 2500, showConfirmButton: false});
            }).fail(function (xhr) {
                let r = xhr.responseJSON || {};
                link.data('processando', false).removeClass('disabled');
                Swal.fire({
                    type: xhr.status === 422 ? 'warning' : 'error',
                    title: xhr.status === 422 ? 'Atenção' : 'Erro',
                    text: r.message || 'Não foi possível eliminar o pedido. Tente novamente.'
                });
            });
        });
    });
});
</script>
