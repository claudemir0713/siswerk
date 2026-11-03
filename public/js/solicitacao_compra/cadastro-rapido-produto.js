// Cadastro rapido de produto na Nova Solicitacao de Compra.
// Usa as rotas do cadastro existente (prod.validarBases / prod.store / prod.grupo_subGrupo):
// validacao, duplicidade e sincronizacao Schmitt/DMA/DSZ continuam no ProdutoSincronizadoService.
// A selecao final reaproveita window.schmittSelecionarProduto (modal-pesquisa-fix.js).
(function ($) {
    'use strict';
    var $modal = $('#modalCadastroRapidoProduto');
    if (!$modal.length) return;

    var URL_VALIDAR = $modal.data('validar'),
        URL_STORE = $modal.data('store'),
        URL_SUBGRUPO = $modal.data('subgrupo'),
        URL_PESQUISA = $modal.data('pesquisa'),
        TOKEN = $('meta[name="csrf-token"]').attr('content') || $modal.data('token'),
        $grupo = $('#crp-grupo'), $sub = $('#crp-subgrupo'), $desc = $('#crp-descricao'),
        $und = $('#crp-und'), $tipo = $('#crp-tipo'), $mov = $('#crp-mov'),
        $status = $('#crp-status'), $salvar = $('#crp-salvar'),
        input = null,       // campo de descricao da linha de origem
        salvando = false,   // impede duplo clique / cadastros repetidos
        seq = 0, timer = null, ultimaAnalise = null;

    // Selects podem estar com Chosen (aplicado globalmente): avisa o plugin depois de mudar opcoes/valor.
    function atualizarSelects() { $modal.find('select').trigger('chosen:updated').trigger('liszt:updated'); }

    function escapar(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }

    function dados() {
        return {
            _token: TOKEN,
            grupo: $grupo.val(), SubGrupo: $sub.val(), descricao: $.trim($desc.val()),
            und: $und.val(), tipo: $tipo.val(), mov_estoque: $mov.val()
        };
    }

    function obrigatorios(d) { return d.grupo && d.SubGrupo && d.descricao && d.und && d.tipo && d.mov_estoque; }

    function mensagemErro(xhr) {
        var r = xhr.responseJSON || {};
        if (xhr.status === 422 && r.errors) {
            return Object.keys(r.errors).map(function (c) { return r.errors[c].join('<br>'); }).join('<br>');
        }
        return r.html || r.message || 'Nao foi possivel concluir a operacao. Verifique os dados e tente novamente.';
    }

    function statusBox(classe, html) {
        $status.removeClass('is-pendente is-erro').addClass(classe || '').html(html);
    }

    // Duplicidade: codigos achados nas bases (null quando nao ha).
    function duplicados(analise) {
        var achados = [];
        (analise.bases || []).forEach(function (b) {
            if (b.duplicado) achados.push({nome: b.nome, codigo: b.duplicado});
        });
        return achados;
    }

    function analisar() {
        var d = dados(), atual = ++seq;
        if (!obrigatorios(d)) {
            ultimaAnalise = null;
            statusBox('is-pendente', 'Informe grupo, subgrupo, descrição, unidade e tipo para validar nas três bases.');
            return $.Deferred().resolve(null).promise();
        }
        statusBox('is-pendente', '<i class="fas fa-spinner fa-spin"></i> Validando nas três bases...');
        return $.ajax({url: URL_VALIDAR, type: 'POST', dataType: 'json', data: d}).then(function (r) {
            if (atual !== seq) return null;
            ultimaAnalise = r;
            if (r.pronto) {
                statusBox('', '✓ Descrição disponível nas três bases. Nenhuma duplicidade localizada.');
            } else {
                statusBox('is-erro', (r.erros || []).map(escapar).join('<br>'));
            }
            return r;
        }, function (xhr) {
            if (atual !== seq) return null;
            ultimaAnalise = null;
            statusBox('is-erro', mensagemErro(xhr));
            return null;
        });
    }

    function agendar() {
        clearTimeout(timer);
        timer = setTimeout(analisar, 450);
    }

    function carregarSubgrupos(selecionado) {
        var g = $grupo.val();
        $sub.html('<option value="">Selecione</option>');
        atualizarSelects();
        if (!g) return $.Deferred().resolve().promise();
        return $.ajax({url: URL_SUBGRUPO, type: 'POST', dataType: 'json', data: {grupo: g, _token: TOKEN}}).then(function (lista) {
            $.each(lista, function (_, s) { $sub.append($('<option>', {value: s.sub_cod, text: s.sub_des})); });
            if (selecionado) $sub.val(selecionado);
            atualizarSelects();
        }, function (xhr) {
            Swal.fire({type: 'error', title: 'Erro', html: mensagemErro(xhr)});
        });
    }

    $grupo.on('change', function () { carregarSubgrupos().always(agendar); });
    $sub.add($und).add($tipo).add($mov).on('change', agendar);
    $desc.on('input', agendar);

    function abrir(campo, termo) {
        input = campo;
        salvando = false;
        $salvar.prop('disabled', false).html('✓ Salvar e selecionar produto');
        $desc.val($.trim(termo || campo.value).substring(0, 100));

        // Unidade da linha (se existir no cadastro) vem marcada; senao, a primeira opcao real fica por escolha do usuario.
        var undLinha = $.trim($(campo).closest('tr').find('.und').val() || '').toUpperCase();
        $und.val('');
        if (undLinha) {
            $und.find('option').each(function () {
                if ($.trim(this.value).toUpperCase() === undLinha) { $und.val(this.value); return false; }
            });
        }
        $grupo.val(''); $sub.html('<option value="">Selecione</option>');
        $tipo.val('Consumo'); $mov.val('Sim');
        atualizarSelects();
        statusBox('is-pendente', 'Informe grupo, subgrupo, descrição, unidade e tipo para validar nas três bases.');
        ultimaAnalise = null;
        $modal.modal('show');
    }

    $modal.on('shown.bs.modal', function () { $desc.trigger('focus'); agendar(); });
    $modal.on('hidden.bs.modal', function () { clearTimeout(timer); seq++; });

    $(document).on('schmitt:cadastrar-produto', function (e, campo, termo) { abrir(campo, termo); });

    function fechar() { $modal.modal('hide'); }
    $('#crp-fechar, #crp-cancelar').on('click', function () { if (!salvando) fechar(); });

    // Duplicidade: nao cadastra; se o produto existe na base atual, permite seleciona-lo.
    function avisarDuplicidade(achados, descricao) {
        var lista = achados.map(function (a) { return escapar(a.nome) + ': código ' + escapar(a.codigo); }).join('<br>');
        $.get(URL_PESQUISA, {termo: descricao}).then(function (r) {
            var alvo = descricao.toUpperCase(), existente = null;
            (r.produtos || []).forEach(function (p) {
                if (!existente && $.trim(p.Descricao).toUpperCase() === alvo) existente = p;
            });
            var opcoes = {
                type: 'warning', title: 'Produto já cadastrado',
                html: 'Já existe o produto <b>' + escapar(descricao) + '</b>.<br>' + lista + '<br><br>Nenhum cadastro foi feito.',
                showConfirmButton: !!existente, confirmButtonText: 'Selecionar produto existente',
                showCancelButton: true, cancelButtonText: 'Voltar'
            };
            // Aviso sobre o modal aberto (Swal fica acima); so fecha o modal se for selecionar o existente.
            Swal.fire(opcoes).then(function (res) {
                if (!existente || !res || !res.value || !input) return;
                $modal.one('hidden.bs.modal', function () {
                    window.schmittSelecionarProduto(input, {Id: existente.Id, Descricao: $.trim(existente.Descricao), und: $.trim(existente.und || '')});
                });
                $modal.modal('hide');
            });
        });
    }

    $salvar.on('click', function () {
        if (salvando) return;
        var d = dados();
        if (!obrigatorios(d)) {
            Swal.fire({type: 'warning', title: 'Campos obrigatórios', html: 'Informe grupo, subgrupo, descrição, unidade, tipo e movimentação de estoque.'});
            return;
        }
        salvando = true;
        $salvar.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');
        var liberar = function () { salvando = false; $salvar.prop('disabled', false).html('✓ Salvar e selecionar produto'); };

        // Confere duplicidade/correspondencias antes de gravar (o service revalida dentro do lock).
        analisar().then(function (r) {
            if (!r) { liberar(); return; }
            var dup = duplicados(r);
            if (dup.length) { liberar(); avisarDuplicidade(dup, d.descricao); return; }
            if (!r.pronto) { liberar(); return; }

            $.ajax({url: URL_STORE, type: 'POST', dataType: 'json', data: d}).then(function (res) {
                var p = res.produto || {};
                var unidade = $.trim(d.und);
                // Seleciona na linha de origem sem recarregar: codigo, descricao e unidade.
                window.schmittSelecionarProduto(input, {Id: p.codigo, Descricao: p.descricao, und: unidade});
                window.schmittSwalAposModal($modal, {
                    type: 'success', title: 'Produto cadastrado', timer: 2000, showConfirmButton: false,
                    html: 'Código <b>' + escapar(p.codigo) + '</b> - ' + escapar(p.descricao) + '<br>Gravado nas três bases e selecionado na solicitação.'
                }, null, input);
            }, function (xhr) {
                liberar();
                Swal.fire({type: xhr.status === 422 ? 'warning' : 'error', title: (xhr.responseJSON && xhr.responseJSON.title) || 'Erro', html: mensagemErro(xhr)});
            });
        }, liberar);
    });
})(window.jQuery);
