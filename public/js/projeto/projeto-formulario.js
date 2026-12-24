(function (iniciar) {
    if (window.jQuery) {
        iniciar(window.jQuery);
        return;
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (window.jQuery) {
            iniciar(window.jQuery);
        } else {
            console.error('jQuery nao foi carregado antes do formulario de unidades.');
        }
    });
})(function ($) {
    $(document).ready(function () {
    function numeroParaMascara(valor) {
        valor = String(valor == null ? '' : valor).trim();
        if (!valor) return null;

        valor = valor.replace(/[^0-9,.-]/g, '');
        if (!valor) return null;

        if (valor.indexOf(',') >= 0) {
            valor = valor.replace(/\./g, '').replace(',', '.');
        }

        var numero = parseFloat(valor);
        return isNaN(numero) ? null : numero;
    }

    function formatarNumeroBr(numero, casas) {
        return Number(numero).toLocaleString('pt-BR', {
            minimumFractionDigits: casas,
            maximumFractionDigits: casas
        });
    }

    function aplicarMascaraCampo($campo) {
        var tipo = $campo.data('mascara');
        var valor = $campo.val();

        if (tipo === 'inteiro') {
            $campo.val(String(valor || '').replace(/\D/g, ''));
            return;
        }

        var numero = numeroParaMascara(valor);
        if (numero === null) {
            $campo.val('');
            return;
        }

        var casas = parseInt($campo.data('casas'), 10);
        if (isNaN(casas)) casas = 2;
        $campo.val(formatarNumeroBr(numero, casas));
    }

    function iniciarMascarasUnidade() {
        var $campos = $('form#cadastro-projetos [data-mascara]');

        $campos.each(function () {
            aplicarMascaraCampo($(this));
        });

        $(document).off('input.unidadeInteiro', 'form#cadastro-projetos [data-mascara="inteiro"]');
        $(document).on('input.unidadeInteiro', 'form#cadastro-projetos [data-mascara="inteiro"]', function () {
            this.value = this.value.replace(/\D/g, '');
        });

        $(document).off('focus.unidadeMascara', 'form#cadastro-projetos [data-mascara="moeda"], form#cadastro-projetos [data-mascara="decimal"]');
        $(document).on('focus.unidadeMascara', 'form#cadastro-projetos [data-mascara="moeda"], form#cadastro-projetos [data-mascara="decimal"]', function () {
            var numero = numeroParaMascara($(this).val());
            if (numero !== null) {
                $(this).val(String(numero).replace('.', ','));
            }
            this.select();
        });

        $(document).off('blur.unidadeMascara change.unidadeMascara', 'form#cadastro-projetos [data-mascara="moeda"], form#cadastro-projetos [data-mascara="decimal"]');
        $(document).on('blur.unidadeMascara change.unidadeMascara', 'form#cadastro-projetos [data-mascara="moeda"], form#cadastro-projetos [data-mascara="decimal"]', function () {
            aplicarMascaraCampo($(this));
        });
    }

    function normalizarSelectsUnidade() {
        $('form#cadastro-projetos select.unidade-select-nativo').each(function () {
            var $select = $(this);

            if ($select.data('chosen') || $select.hasClass('chosen-done')) {
                try {
                    $select.chosen('destroy');
                } catch (e) {
                    $select.removeData('chosen');
                }
            }

            $select.next('.chosen-container').remove();
            $select.siblings('.chosen-container').remove();
            $select.removeClass('chosen-done')
                .removeAttr('style')
                .css('display', 'block');
        });
    }

    normalizarSelectsUnidade();
    window.setTimeout(normalizarSelectsUnidade, 50);
    window.setTimeout(normalizarSelectsUnidade, 250);
    iniciarMascarasUnidade();
    window.setTimeout(iniciarMascarasUnidade, 300);

    $(document).off('salvar.unidade', 'form#cadastro-projetos');
    $(document).on('salvar.unidade', 'form#cadastro-projetos', function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();

        var $form = $(this);
        var route = $form.find('#route').val() || $form.attr('action');
        var type = ($form.find('#type').val() || 'POST').toUpperCase();
        var listaUrl = $form.data('lista-url');
        var vagasOriginal = $form.find('#no_vagas_garagem').val();

        if (!$form.find('#centro_custo').val() ||
            !$form.find('#no_apto').val() ||
            !$form.find('#Desc_apto').val() ||
            vagasOriginal === '' ||
            !$form.find('#m2').val() ||
            !$form.find('#Status').val()) {
            Swal({
                title: 'Preencha os campos obrigatórios',
                type: 'error',
                timer: 3000
            });
            return false;
        }

        function numeroBr(valor) {
            valor = valor || '';
            valor = String(valor).replace(/[^0-9,.-]+/g, '');
            if (valor.indexOf(',') >= 0) {
                valor = valor.replace(/\./g, '').replace(',', '.');
            }
            return valor === '' ? '0' : valor;
        }

        var dados = {
            _token: $form.find('input[name="_token"]').val(),
            centro_custo: $form.find('#centro_custo').val(),
            no_apto: $form.find('#no_apto').val(),
            Desc_apto: $form.find('#Desc_apto').val(),
            cod_cli: $form.find('#cod_cli').val(),
            nome_cliente: $form.find('#cod_cli option:selected').text(),
            no_vagas_garagem: numeroBr(vagasOriginal),
            m2: numeroBr($form.find('#m2').val()),
            m2_total: numeroBr($form.find('#m2_total').val()),
            vl_negociado: numeroBr($form.find('#vl_negociado').val()),
            vlrPermuta: numeroBr($form.find('#vlrPermuta').val()),
            Vlr_comissao: numeroBr($form.find('#Vlr_comissao').val()),
            cubs: numeroBr($form.find('#cubs').val()),
            dt_reserva: $form.find('#dt_reserva').val(),
            Status: $form.find('#Status').val(),
            indicador: $form.find('#indicador').val(),
            usuario: $form.find('#usuario').val(),
            tipo_envio: $form.find('#tipo_envio').val(),
            cliente: $form.find('#filtroCliente').val(),
            centroCusto: $form.find('#filtroCentroCusto').val(),
            nr: $form.find('#filtroNr').val(),
            data_base: $form.find('#data_base').val(),
            moeda_id: $form.find('#moeda_id').val(),
            valor_cotacao: numeroBr($form.find('#valor_cotacao').val()),
            valor_convertido: numeroBr($form.find('#valor_convertido').val()),
            entrega_moeda_id: $form.find('#entrega_moeda_id').val(),
            entrega_data: $form.find('#entrega_data').val(),
            entrega_acrescimo: numeroBr($form.find('#entrega_acrescimo').val()),
            recalculo_modo: $form.find('#recalculo_modo').val() || ''
        };

        Swal({
            title: 'Confirma o salvamento da unidade?',
            type: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#159b25',
            cancelButtonColor: '#e31313',
            cancelButtonText: 'Cancelar',
            confirmButtonText: 'Sim, salvar'
        }).then(function (result) {
            if (!result.value) return;

            var $botao = $form.find('#btn-salvar-unidade');
            $botao.prop('disabled', true);

            $.ajax({
                url: route,
                type: type,
                dataType: 'json',
                data: dados,
                success: function (result) {
                    var tipo = result.type || (result.message === 'Success' ? 'success' : 'error');
                    Swal({
                        title: result.title || (tipo === 'success' ? 'Sucesso' : 'Atenção'),
                        type: tipo,
                        html: result.html || result.message || 'Operação concluída.',
                        timer: result.timer || 1800
                    }).then(function () {
                        if (tipo === 'success') {
                            var query = $.param({
                                cliente: dados.cliente || '',
                                centroCusto: dados.centroCusto || '',
                                nr: dados.nr || '',
                                Status: ''
                            });
                            window.location.href = listaUrl + (query ? '?' + query : '');
                        }
                    });
                },
                error: function (xhr) {
                    var mensagem = 'Não foi possível salvar a unidade.';
                    if (xhr.responseJSON && xhr.responseJSON.message) mensagem = xhr.responseJSON.message;
                    Swal({ title: 'Erro', type: 'error', html: mensagem });
                },
                complete: function () { $botao.prop('disabled', false); }
            });
        });

        return false;
    });

    $(document).off('click.unidadeSalvar', '#btn-salvar-unidade');
    $(document).on('click.unidadeSalvar', '#btn-salvar-unidade', function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        $('form#cadastro-projetos').trigger('salvar.unidade');
        return false;
    });

    });
});
