$(document).ready(function () {
    var serieFiltroKey = 'schmitt.serie.listagem.url';
    var caminhoAtual = window.location.pathname.replace(/\/$/, '');

    if (caminhoAtual === '/serie') {
        sessionStorage.setItem(serieFiltroKey, window.location.href);
    }

    var urlRetorno = sessionStorage.getItem(serieFiltroKey);
    if (urlRetorno) {
        $('.js-serie-voltar').attr('href', urlRetorno);
    }
    $(document).on('input', '#Serie', function () {
        this.value = this.value.toUpperCase();
    });

    $(document).on('submit', '#cadastro-serie', function (e) {
        e.preventDefault();

        var form = $(this);
        var botao = form.find('button[type="submit"]');
        var textoOriginal = botao.html();

        botao.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');

        $.ajax({
            url: form.attr('action'),
            type: form.attr('method'),
            data: form.serialize(),
            dataType: 'json',
            success: function (retorno) {
                Swal.fire({
                    type: retorno.type,
                    title: retorno.title,
                    html: retorno.html,
                    timer: retorno.timer,
                    showConfirmButton: retorno.type !== 'success'
                }).then(function () {
                    if (retorno.message === 'Success' && retorno.acao === 'voltar') {
                        window.location.href = sessionStorage.getItem(serieFiltroKey) || '/serie';
                    }
                });
            },
            error: function (xhr) {
                var retorno = xhr.responseJSON || {};
                Swal.fire({
                    type: retorno.type || 'error',
                    title: retorno.title || 'Erro',
                    html: retorno.html || 'Não foi possível salvar o cadastro.',
                    showConfirmButton: true
                });
            },
            complete: function () {
                botao.prop('disabled', false).html(textoOriginal);
            }
        });
    });

    $(document).on('click', '.serie-page .delete', function (e) {
        e.preventDefault();
        var botao = $(this);

        Swal.fire({
            type: 'warning',
            title: 'Excluir cadastro?',
            html: 'Esta operação não poderá ser desfeita.',
            showCancelButton: true,
            confirmButtonText: 'Sim, excluir',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#d33'
        }).then(function (result) {
            if (!result.value) return;

            $.ajax({
                url: botao.attr('route'),
                type: 'POST',
                data: { id: botao.attr('id'), _token: $('meta[name="csrf-token"]').attr('content') },
                dataType: 'json',
                success: function (retorno) {
                    Swal.fire({ type: retorno.type, title: retorno.title, html: retorno.html, timer: retorno.timer, showConfirmButton: retorno.type !== 'success' }).then(function () {
                        if (retorno.message === 'Success') window.location.reload();
                    });
                },
                error: function () {
                    Swal.fire({ type: 'error', title: 'Erro', html: 'Não foi possível excluir o cadastro.' });
                }
            });
        });
    });
});
