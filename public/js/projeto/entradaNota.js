$(document).ready(function () {
    $(document).off('submit.entradaNota', '#entrada-nota').on('submit.entradaNota', '#entrada-nota', function (e) {
        e.preventDefault();
        /*************************pegando a url do servidor**************************************/

        var url = $('input#appurl').val() || '';

        /**********************gravar ca com ajax **************************************************/

        var form = $(this);

        var route = form.attr('action') || (url + ($('#route').val() || ''));
        var type = $('#type').val();

        if (!route) {
            alertaEntrada('Atenção', 'Rota de gravação não informada.', 'warning');
            return false;
        }

        if (!type) {
            type = 'POST';
        }

        var nrNota = $.trim($('input[name="nr_nota"]').val());
        var dtChegada = $.trim($('input[name="dt_chegada"]').val());

        if (!nrNota) {
            alertaEntrada('Atenção', 'Informe o número da nota.', 'warning');
            return false;
        }

        if (!dtChegada) {
            alertaEntrada('Atenção', 'Informe a data de chegada.', 'warning');
            return false;
        }

        /*
         * Ponto principal:
         * monta um JSON com as parcelas visíveis antes do serialize.
         */
        prepararParcelasJson();

        var btn = $('#btnSalvarEntradaNota');
        var textoOriginal = btn.html();

        btn.prop('disabled', true);
        btn.html('<i class="fas fa-spinner fa-spin"></i>&nbsp;&nbsp; Salvando...');

        $.ajax({
            url: route,
            type: type,
            data: form.serialize(),
            dataType: 'json',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            success: function (retorno) {
                if (retorno.status === 'success') {
                    alertaEntrada('Sucesso', retorno.message || 'Entrada de nota registrada com sucesso.', 'success');

                    if (retorno.redirect) {
                        setTimeout(function () {
                            window.location.href = retorno.redirect;
                        }, 800);
                    } else {
                        btn.prop('disabled', false);
                        btn.html(textoOriginal);
                    }

                    return false;
                }

                alertaEntrada('Atenção', retorno.message || 'Não foi possível concluir a operação.', 'warning');

                btn.prop('disabled', false);
                btn.html(textoOriginal);

                return false;
            },
            error: function (xhr) {
                var mensagem = tratarErroAjax(xhr);

                alertaEntrada('Atenção', mensagem, 'error');

                btn.prop('disabled', false);
                btn.html(textoOriginal);

                return false;
            }
        });

        return false;
    });
});

function prepararParcelasJson() {
    var parcelas = [];

    $('#tbodyParcelas tr').each(function (index) {
        var linha = $(this);

        var parcela = index + 1;
        var dias = 0;
        var dataVencimento = '';
        var valor = '';

        var inputParcela = linha.find('input[name^="parcelas"][name$="[parcela]"]');
        var inputDias = linha.find('input[name^="parcelas"][name$="[dias]"]');
        var inputData = linha.find('input[name^="parcelas"][name$="[data_vencimento]"]');
        var inputValor = linha.find('input[name^="parcelas"][name$="[valor]"]');

        if (inputParcela.length) {
            parcela = inputParcela.val();
        }

        if (inputDias.length) {
            dias = inputDias.val();
        }

        if (inputData.length) {
            dataVencimento = inputData.val();
        }

        if (inputValor.length) {
            valor = inputValor.val();
        }

        /*
         * Se o navegador devolver a data em formato brasileiro,
         * converte para yyyy-mm-dd.
         */
        dataVencimento = normalizarDataParaBanco(dataVencimento);

        if (dataVencimento && valor) {
            parcelas.push({
                parcela: parcela,
                dias: dias,
                data_vencimento: dataVencimento,
                valor: valor
            });
        }
    });

    $('#parcelas_json').remove();

    $('#entrada-nota').append(
        '<input type="hidden" name="parcelas_json" id="parcelas_json" value="">'
    );

    $('#parcelas_json').val(JSON.stringify(parcelas));

    console.log('PARCELAS JSON ENVIADAS:', parcelas);
}

function normalizarDataParaBanco(data) {
    if (!data) {
        return '';
    }

    data = $.trim(data);

    /*
     * Já está em yyyy-mm-dd.
     */
    if (/^\d{4}-\d{2}-\d{2}$/.test(data)) {
        return data;
    }

    /*
     * Veio em dd/mm/yyyy.
     */
    if (/^\d{2}\/\d{2}\/\d{4}$/.test(data)) {
        var partes = data.split('/');
        return partes[2] + '-' + partes[1] + '-' + partes[0];
    }

    return data;
}

function tratarErroAjax(xhr) {
    var mensagem = 'Erro ao salvar entrada da nota.';

    if (xhr.responseJSON) {
        if (xhr.responseJSON.message) {
            return xhr.responseJSON.message;
        }

        if (xhr.responseJSON.errors) {
            var mensagens = [];

            $.each(xhr.responseJSON.errors, function (campo, erros) {
                $.each(erros, function (index, erro) {
                    mensagens.push(erro);
                });
            });

            if (mensagens.length > 0) {
                return mensagens.join('\n');
            }
        }
    }

    if (xhr.status === 419) {
        return 'Sessão expirada ou token CSRF inválido. Atualize a página e tente novamente.';
    }

    if (xhr.status === 405) {
        return 'Método da rota inválido. Verifique se a rota está como POST.';
    }

    if (xhr.status === 404) {
        return 'Rota não encontrada. Verifique o valor do campo route no formulário.';
    }

    if (xhr.status === 500) {
        if (xhr.responseText) {
            var texto = removerTagsHtml(xhr.responseText);

            if (texto.length > 600) {
                texto = texto.substring(0, 600);
            }

            return 'Erro interno no servidor.\n\n' + texto;
        }

        return 'Erro interno no servidor. Verifique o log do Laravel.';
    }

    if (xhr.responseText) {
        var resposta = removerTagsHtml(xhr.responseText);

        if (resposta.length > 600) {
            resposta = resposta.substring(0, 600);
        }

        return resposta;
    }

    return mensagem;
}

function removerTagsHtml(texto) {
    return String(texto || '')
        .replace(/<script[\s\S]*?>[\s\S]*?<\/script>/gi, '')
        .replace(/<style[\s\S]*?>[\s\S]*?<\/style>/gi, '')
        .replace(/<[^>]*>/g, '')
        .replace(/\s+/g, ' ')
        .trim();
}

function alertaEntrada(titulo, mensagem, tipo) {
    if (window.Swal && typeof window.Swal.fire === 'function') {
        return window.Swal.fire({ title: titulo, text: mensagem, type: tipo, icon: tipo });
    }
    if (typeof window.swal === 'function') {
        return window.swal(titulo, mensagem, tipo);
    }
    window.alert(titulo + ': ' + mensagem);
}
