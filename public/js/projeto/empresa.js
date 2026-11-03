$(document).ready(function () {
    // UF sempre em maiusculas
    $(document).on('input', '#uf', function () { this.value = this.value.toUpperCase(); });

    $(document).on('submit', '#cadastro-empresa', function (e) {
        e.preventDefault();
        var f = $(this), b = f.find('button[type="submit"]'), h = b.html();
        if (f.data('enviando')) return;
        f.data('enviando', true);
        b.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');

        $.ajax({
            url: f.attr('action'),
            type: 'POST', // o PATCH segue no campo _method
            data: new FormData(f[0]),
            processData: false,
            contentType: false,
            dataType: 'json',
            success: function (r) {
                var opcoes = {type: r.type, title: r.title, html: r.html, showConfirmButton: r.type !== 'success'};
                if (r.timer) opcoes.timer = r.timer;
                Swal.fire(opcoes).then(function () {
                    if (r.message === 'Success') window.location.href = f.data('voltar');
                });
                if (r.message !== 'Success') f.data('enviando', false);
            },
            error: function (x) {
                var r = x.responseJSON || {};
                var msg = r.html || r.message || 'Não foi possível salvar os dados da empresa.';
                if (r.errors) msg = $.map(r.errors, function (v) { return v[0]; }).join('<br>');
                Swal.fire({type: 'error', title: 'Erro', html: msg});
                f.data('enviando', false);
            },
            complete: function () { b.prop('disabled', false).html(h); }
        });
    });
});
