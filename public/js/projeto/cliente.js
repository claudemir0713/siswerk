$(function(){
    var chaveRetornoClientes = 'schmitt_clientes_retorno';

    function urlBase(path) {
        return $('#appurl').val().replace(/\/$/, '') + '/' + path.replace(/^\//, '');
    }

    function salvarRetornoClientes() {
        if ($('#clientes-lista-atual').length) {
            sessionStorage.setItem(chaveRetornoClientes, window.location.href);
        }
    }

    function retornoClientes() {
        var retorno = sessionStorage.getItem(chaveRetornoClientes);
        return retorno || urlBase('clientes');
    }

    function mensagemErro(xhr) {
        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
            return Object.keys(xhr.responseJSON.errors).map(function (campo) {
                return xhr.responseJSON.errors[campo].join('<br>');
            }).join('<br>');
        }

        if (xhr.responseJSON && xhr.responseJSON.message) {
            return xhr.responseJSON.message;
        }

        return 'Nao foi possivel concluir a operacao.';
    }

    function enviarFormulario($form, origem, manterRetorno) {
        var $botao = $form.find('.salvar');
        var textoOriginal = $botao.html();

        $.ajax({
            url: $form.attr('action'),
            type: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            beforeSend: function () {
                $botao.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');
            },
            success: function (result) {
                Swal.fire({
                    title: result.title || 'Sucesso',
                    type: result.type || 'success',
                    html: result.html || 'Cadastro salvo com sucesso!',
                    timer: result.timer || 1200
                }).then(function () {
                    if (result.acao === 'voltar') {
                        if (manterRetorno) {
                            window.location.replace(retornoClientes());
                        } else {
                            window.location.replace(urlBase(origem));
                        }
                    } else if (result.acao === 'atualizar') {
                        window.location.reload();
                    }
                });
            },
            error: function (xhr) {
                Swal.fire({title: 'Erro', type: 'error', html: mensagemErro(xhr)});
            },
            complete: function () {
                $botao.prop('disabled', false).html(textoOriginal);
            }
        });
    }

    salvarRetornoClientes();

    $(document).on('click', '.clientes-voltar-lista', function (event) {
        event.preventDefault();
        window.location.href = retornoClientes();
    });

    $(document).on('submit', '#cadastro-cliente', function (event) {
        event.preventDefault();
        enviarFormulario($(this), 'clientes', true);
    });

    $(document).on('submit', '#cadastro-complemento', function (event) {
        event.preventDefault();
        enviarFormulario($(this), 'clientes/complemento/' + $('#cod_cli').val(), false);
    });

    $(document).on('click', '.consulta-cep', function () {
        var cep = $('#Cep').val();
        if (!cep) return;

        $.ajax({
            url: urlBase('clientes/buscaCep'),
            type: 'POST',
            dataType: 'json',
            data: {cep: cep, _token: $('meta[name="csrf-token"]').attr('content')},
            success: function (result) {
                if (result.Ender) $('#Ender').val(result.Ender);
                if (result.Bairro) $('#Bairro').val(result.Bairro);
                if (result.Mun) $('#Mun').val(result.Mun);
                if (result.Uf) $('#Uf').val(result.Uf);
            },
            error: function (xhr) {
                Swal.fire({title: 'Erro', type: 'error', html: mensagemErro(xhr)});
            }
        });
    });

    $(document).on('click', '.consulta-cnpj', function () {
        $('#Cnpj').trigger('change');
    });

    $(document).on('change', '#Cnpj', function () {
        var cnpj = $(this).val();
        if (!cnpj) return;

        $.ajax({
            url: urlBase('cliente/verificaNaBase'),
            type: 'POST',
            dataType: 'json',
            data: {cnpj: cnpj, _token: $('meta[name="csrf-token"]').attr('content')},
            success: function (result) {
                if (result > 0) {
                    Swal.fire({title: 'Atencao', type: 'info', html: 'Documento ja cadastrado na base.'});
                }
            },
            error: function (xhr) {
                Swal.fire({title: 'Erro', type: 'error', html: mensagemErro(xhr)});
            }
        });
    });
});