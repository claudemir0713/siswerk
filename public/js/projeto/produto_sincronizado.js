// Cadastro de produto novo sincronizado nas tres bases (prod/novo).
// O produto.js cuida do chosen, do subgrupo e das linhas de conversao; aqui ficam
// a previa das correspondencias e o salvar via AJAX.
$(function () {
    var $form = $('#cadastro-prod-sync');
    if (!$form.length) return;

    var urlValidar = $form.data('validar');
    var temporizador = null;
    var requisicao = null;

    $form.find('select').each(function () {
        if (!$(this).data('chosen')) $(this).chosen({width: '100%'});
    });

    function escapar(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function mensagemErro(xhr) {
        if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
            return Object.keys(xhr.responseJSON.errors).map(function (campo) {
                return xhr.responseJSON.errors[campo].join('<br>');
            }).join('<br>');
        }
        if (xhr.responseJSON && xhr.responseJSON.html) return xhr.responseJSON.html;
        return 'Nao foi possivel concluir a operacao. Verifique os dados e tente novamente.';
    }

    function status($check, classe, texto) {
        $check.removeClass('is-ok is-erro').addClass(classe || '');
        $check.find('.prod-sync-status').html(texto);
    }

    // Junta o resultado das tres bases: null = pendente, false em alguma = falta.
    function resumo(bases, campos) {
        var pendente = false;
        for (var i = 0; i < bases.length; i++) {
            for (var j = 0; j < campos.length; j++) {
                var valor = bases[i][campos[j]];
                if (valor === false) return false;
                if (valor === null) pendente = true;
            }
        }
        return pendente ? null : true;
    }

    function pintarChecks(dados) {
        var ok = '<i class="fas fa-check"></i> Correspondência nas 3 bases';
        var grupo = resumo(dados.bases, ['grupo', 'subgrupo']);
        status($('[data-check="grupo"]'), grupo === true ? 'is-ok' : grupo === false ? 'is-erro' : '',
            grupo === true ? ok : grupo === false ? '<i class="fas fa-times"></i> Falta cadastro em alguma base' : 'Aguardando seleção');

        // Unidade principal e unidades das conversoes precisam existir nas tres bases.
        var und = resumo(dados.bases.map(function (b) {
            return {v: b.unidade === null ? null : (b.unidade && b.conversoes !== false)};
        }), ['v']);
        status($('[data-check="unidade"]'), und === true ? 'is-ok' : und === false ? 'is-erro' : '',
            und === true ? ok : und === false ? '<i class="fas fa-times"></i> Falta cadastro em alguma base' : 'Aguardando seleção');

        var duplicados = dados.bases.filter(function (b) { return b.duplicado; });
        var semDescricao = dados.bases.every(function (b) { return b.duplicado === null; });
        status($('[data-check="duplicidade"]'), semDescricao ? '' : duplicados.length ? 'is-erro' : 'is-ok',
            semDescricao ? 'Aguardando descrição' : duplicados.length ? '<i class="fas fa-times"></i> Produto já existe' : '<i class="fas fa-check"></i> Produto não localizado');
    }

    function marca(valor, texto) {
        if (valor === null) return '—';
        return valor ? escapar(texto) : '<span class="prod-sync-falta"><i class="fas fa-times"></i> não cadastrado</span>';
    }

    function pintarResumo(dados) {
        var grupo = $('#grupo').val(), sub = $('#SubGrupo').val(), und = $('#und').val();
        $.each(dados.bases, function (_, b) {
            var gs = b.grupo === null ? null : (b.grupo && b.subgrupo !== false);
            $('[data-base="' + b.base + '"][data-col="codigo"]').text(dados.codigo);
            $('[data-base="' + b.base + '"][data-col="grupo"]').html(marca(gs, grupo + (sub ? ' / ' + sub : '')));
            $('[data-base="' + b.base + '"][data-col="unidade"]').html(marca(b.unidade, und));
        });

        var $erros = $('#sync-erros');
        if (dados.erros.length) {
            $erros.html('<i class="fas fa-exclamation-triangle"></i> ' + dados.erros.map(escapar).join('<br>')).show();
        } else {
            $erros.hide().empty();
        }

        var $situacao = $('#sync-situacao').removeClass('is-ok is-erro');
        if (dados.erros.length) {
            $situacao.addClass('is-erro').text('Bloqueado');
            $('#sync-feedback').text('Corrija as pendências indicadas antes de salvar.');
        } else if (dados.pronto) {
            $situacao.addClass('is-ok').text('Pronto para salvar');
            $('#sync-feedback').text('Todos os campos obrigatórios e correspondências foram validados.');
        } else {
            $situacao.text('Pendente');
            $('#sync-feedback').text('Preencha os campos obrigatórios para validar nas três bases.');
        }
    }

    function validar(avisar) {
        if (requisicao) requisicao.abort();
        requisicao = $.ajax({
            url: urlValidar,
            type: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            success: function (dados) {
                pintarChecks(dados);
                pintarResumo(dados);
                if (!avisar) return;
                if (dados.erros.length) {
                    Swal.fire({title: 'Cadastro bloqueado', type: 'warning', html: dados.erros.map(escapar).join('<br>')});
                } else if (dados.pronto) {
                    Swal.fire({title: 'Tudo certo', type: 'success', html: 'Correspondências validadas nas três bases.', timer: 1800});
                } else {
                    Swal.fire({title: 'Atenção', type: 'info', html: 'Preencha todos os campos obrigatórios.'});
                }
            },
            error: function (xhr, situacao) {
                if (situacao !== 'abort' && avisar) Swal.fire({title: 'Erro', type: 'error', html: mensagemErro(xhr)});
            },
            complete: function () { requisicao = null; }
        });
    }

    function agendarValidacao() {
        clearTimeout(temporizador);
        temporizador = setTimeout(function () { validar(false); }, 450);
    }

    $form.on('change', 'select, input', agendarValidacao);
    $form.on('input', '#descricao', agendarValidacao);
    $(document).on('click', '.removeItem', agendarValidacao);
    $('#sync-validar').on('click', function () { validar(true); });
    validar(false);

    $form.on('submit', function (event) {
        event.preventDefault();
        var $botao = $form.find('.salvar');
        var textoOriginal = $botao.html();

        $.ajax({
            url: $form.attr('action'),
            type: 'POST',
            data: $form.serialize(),
            dataType: 'json',
            headers: {'X-Requested-With': 'XMLHttpRequest'},
            beforeSend: function () {
                $botao.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando nas 3 bases...');
            },
            success: function (result) {
                Swal.fire({
                    title: result.title || 'Sucesso',
                    type: result.type || 'success',
                    html: result.html,
                    confirmButtonText: 'Concluir'
                }).then(function () {
                    window.location.replace($('#appurl').val() + '/prod');
                });
            },
            error: function (xhr) {
                var dados = xhr.responseJSON || {};
                Swal.fire({title: dados.title || 'Erro', type: dados.type || 'error', html: mensagemErro(xhr)});
                validar(false);
            },
            complete: function () {
                $botao.prop('disabled', false).html(textoOriginal);
            }
        });
    });
});
