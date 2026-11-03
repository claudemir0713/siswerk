$(function () {
    function iniciarChosen(contexto) {
        $(contexto || '#cadastro-prod').find('select').each(function () {
            var $select = $(this);
            if ($select.data('chosen')) {
                $select.trigger('chosen:updated');
            } else {
                $select.chosen({width: '100%'});
            }
        });
    }

    function mensagemErro(xhr) {
        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
            return Object.keys(xhr.responseJSON.errors).map(function (campo) {
                return xhr.responseJSON.errors[campo].join('<br>');
            }).join('<br>');
        }
        if (xhr.responseJSON && xhr.responseJSON.html) return xhr.responseJSON.html;
        if (xhr.responseJSON && xhr.responseJSON.message) return xhr.responseJSON.message;
        return 'Nao foi possivel salvar o produto. Verifique os dados e tente novamente.';
    }

    iniciarChosen();

    $(document).on('change', '#grupo', function () {
        var $subGrupo = $('#SubGrupo');
        var grupo = $(this).val();

        $subGrupo.empty().append($('<option>', {value: '', text: 'Selecione'})).trigger('chosen:updated');
        if (!grupo) return;

        $.ajax({
            url: $('#appurl').val() + '/prod/grupo_subGrupo',
            type: 'POST',
            dataType: 'json',
            data: {grupo: grupo, _token: $('meta[name="csrf-token"]').attr('content')},
            success: function (result) {
                $.each(result, function (_, item) {
                    $subGrupo.append($('<option>', {value: item.sub_cod, text: item.sub_des}));
                });
                $subGrupo.trigger('chosen:updated');
            },
            error: function (xhr) {
                Swal.fire({title: 'Erro', type: 'error', html: mensagemErro(xhr)});
            }
        });
    });

    $(document).on('click', '.addsectionItem', function () {
        var $modelo = $('#sectionItem .sectionItem:first');
        var $nova = $modelo.clone(false, false);
        $nova.find('.chosen-container').remove();
        $nova.find('select').removeAttr('style').removeClass('chosen-done').prop('selectedIndex', 0);
        $nova.find('input[name="conversao[]"]').val('1');
        $('#sectionItem').append($nova);
        iniciarChosen($nova);
    });

    $(document).on('click', '.removeItem', function () {
        var $linhas = $('#sectionItem .sectionItem');
        var $linha = $(this).closest('.sectionItem');
        if ($linhas.length > 1) {
            $linha.remove();
        } else {
            $linha.find('select').prop('selectedIndex', 0).trigger('chosen:updated');
            $linha.find('input[name="conversao[]"]').val('1');
        }
    });

    $(document).on('submit', '#cadastro-prod', function (event) {
        event.preventDefault();
        var $form = $(this);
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
                    html: result.html || 'Produto salvo com sucesso!',
                    timer: result.timer || 1200
                }).then(function () {
                    if (result.acao === 'voltar') window.location.replace($('#appurl').val() + '/prod');
                    else if (result.acao === 'atualizar') window.location.reload();
                });
            },
            error: function (xhr) {
                Swal.fire({title: 'Erro', type: 'error', html: mensagemErro(xhr)});
            },
            complete: function () {
                $botao.prop('disabled', false).html(textoOriginal);
            }
        });
    });
});
