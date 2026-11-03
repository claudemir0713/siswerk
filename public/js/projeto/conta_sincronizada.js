// Cadastro de conta nova sincronizado nas tres bases (conta/novo).
// O conta.js cuida do "Voltar" para a listagem e da caixa alta; aqui ficam a previa
// (codigo comum e duplicidade) e o salvar via AJAX.
$(function () {
    var $form = $('#cadastro-conta-sync');
    if (!$form.length) return;

    var CHAVE_RETORNO = 'schmitt.conta.listagem.url';
    var temporizador = null;
    var requisicao = null;

    function escapar(texto) {
        return $('<div>').text(texto == null ? '' : String(texto)).html();
    }

    function dados() {
        return {
            _token: $form.find('[name="_token"]').val(),
            Conta: $('#Conta').val(),
            Debito: $('#Debito').is(':checked') ? -1 : 0,
            Credito: $('#Credito').is(':checked') ? -1 : 0,
            adiantamento: $('#adiantamento').is(':checked') ? 'S' : 'N'
        };
    }

    function configuracao() {
        var d = $('#Debito').is(':checked'), c = $('#Credito').is(':checked'), partes = [];
        if (d && c) partes.push('Débito e crédito');
        else if (d) partes.push('Débito');
        else if (c) partes.push('Crédito');
        else partes.push('Sem débito/crédito');
        if ($('#adiantamento').is(':checked')) partes.push('adiantamento');
        return partes.join(' + ');
    }

    function status(check, classe, html) {
        var $c = $('[data-check="' + check + '"]').removeClass('is-ok is-erro').addClass(classe || '');
        $c.find('.conta-sync-status').html(html);
    }

    function pintar(r) {
        var temConta = r.conta !== '';
        var codigoLivre = r.bases.every(function (b) { return b.codigo_livre; });
        var duplicados = r.bases.filter(function (b) { return b.duplicado; });

        $('#Cod').val(r.codigo);
        status('codigo', codigoLivre ? 'is-ok' : 'is-erro', codigoLivre
            ? '<i class="fas fa-check"></i> ' + r.codigo + ' disponível nas 3 bases'
            : '<i class="fas fa-times"></i> ' + r.codigo + ' já usado em alguma base');
        status('duplicidade', !temConta ? '' : duplicados.length ? 'is-erro' : 'is-ok', !temConta
            ? 'Aguardando descrição'
            : duplicados.length ? '<i class="fas fa-times"></i> Descrição já cadastrada' : '<i class="fas fa-check"></i> Descrição não localizada');
        status('configuracoes', temConta ? 'is-ok' : '', temConta
            ? '<i class="fas fa-check"></i> Prontas para replicação'
            : 'Aguardando descrição');

        $.each(r.bases, function (_, b) {
            $('[data-base="' + b.base + '"][data-col="codigo"]').text(r.codigo);
            $('[data-base="' + b.base + '"][data-col="conta"]').html(!temConta ? '—' : b.duplicado
                ? '<span class="conta-sync-falta"><i class="fas fa-times"></i> já existe (cód. ' + escapar(b.duplicado) + ')</span>'
                : escapar(r.conta));
        });
        $('[data-col="config"]').text(configuracao());

        var $erros = $('#conta-sync-erros');
        if (r.erros.length) $erros.html('<i class="fas fa-exclamation-triangle"></i> ' + r.erros.map(escapar).join('<br>')).show();
        else $erros.hide().empty();

        var $situacao = $('#conta-sync-situacao').removeClass('is-ok is-erro');
        if (r.erros.length) {
            $situacao.addClass('is-erro').text('Bloqueado');
            $('#conta-sync-feedback').text('Corrija as pendências indicadas antes de salvar.');
        } else if (r.pronto) {
            $situacao.addClass('is-ok').text('Pronto para salvar');
            $('#conta-sync-feedback').text('Código, duplicidade e configurações validados nas três bases.');
        } else {
            $situacao.text('Pendente');
            $('#conta-sync-feedback').text('Informe a descrição da conta para validar nas três bases.');
        }
    }

    function validar(avisar) {
        if (requisicao) requisicao.abort();
        requisicao = $.ajax({
            url: $form.data('validar'),
            type: 'POST',
            data: dados(),
            dataType: 'json',
            success: function (r) {
                if (!r || !r.bases) {
                    if (avisar) Swal.fire({type: (r && r.type) || 'error', title: (r && r.title) || 'Erro', html: (r && r.html) || 'Não foi possível validar.'});
                    return;
                }
                pintar(r);
                if (!avisar) return;
                if (r.erros.length) Swal.fire({type: 'warning', title: 'Cadastro bloqueado', html: r.erros.map(escapar).join('<br>')});
                else if (r.pronto) Swal.fire({type: 'success', title: 'Tudo certo', html: 'Validação concluída nas três bases.', timer: 1800});
                else Swal.fire({type: 'info', title: 'Atenção', html: 'Informe a descrição da conta.'});
            },
            error: function (x, situacao) {
                if (situacao !== 'abort' && avisar) Swal.fire({type: 'error', title: 'Erro', html: 'Não foi possível validar nas três bases.'});
            },
            complete: function () { requisicao = null; }
        });
    }

    function agendar() {
        clearTimeout(temporizador);
        temporizador = setTimeout(function () { validar(false); }, 450);
    }

    $form.on('input', '#Conta', agendar);
    $form.on('change', 'input[type="checkbox"]', function () { $('[data-col="config"]').text(configuracao()); });
    $('#conta-sync-validar').on('click', function () { validar(true); });
    validar(false);

    $form.on('submit', function (e) {
        e.preventDefault();
        var $btn = $form.find('.salvar'), original = $btn.html();
        $.ajax({
            url: $form.attr('action'),
            type: 'POST',
            data: dados(),
            dataType: 'json',
            beforeSend: function () { $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando nas 3 bases...'); },
            success: function (r) {
                if (r.message === 'Success') {
                    Swal.fire({type: 'success', title: r.title, html: r.html, confirmButtonText: 'Concluir'}).then(function () {
                        var retorno = null;
                        try { retorno = sessionStorage.getItem(CHAVE_RETORNO); } catch (x) {}
                        window.location.href = retorno || (($('#appurl').val() || '') + '/conta');
                    });
                    return;
                }
                Swal.fire({type: r.type || 'error', title: r.title || 'Erro', html: r.html || 'Não foi possível salvar a conta.'});
                validar(false);
            },
            error: function (x) {
                var r = x.responseJSON || {};
                Swal.fire({type: r.type || 'error', title: r.title || 'Erro', html: r.html || 'Não foi possível salvar a conta.'});
            },
            complete: function () { $btn.prop('disabled', false).html(original); }
        });
    });
});
