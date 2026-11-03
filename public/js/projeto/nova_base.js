// Criar nova base: assistente em 4 etapas. Tudo via AJAX; nenhum submit tradicional.
(function ($) {
    'use strict';
    var $p = $('#nova-base');
    if (!$p.length) return;

    var etapaAtual = 1, operacao = null, executando = false, finalizado = false, timer = null;
    var ETAPAS = $p.data('etapas') || {};

    function token() { return $('meta[name="csrf-token"]').attr('content'); }
    function esc(t) { return $('<div>').text(t == null ? '' : t).html(); }
    function lista(erros) { return '<ul class="nb-swal-lista">' + (erros || []).map(function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>'; }
    function errosDe(xhr, padrao) {
        var j = xhr.responseJSON || {};
        return j.erros && j.erros.length ? j.erros : [j.message || padrao];
    }
    function mostrarErros(erros) {
        $('#nb-erros').html('<ul>' + erros.map(function (e) { return '<li>' + esc(e) + '</li>'; }).join('') + '</ul>').show();
        $('html,body').animate({scrollTop: $p.offset().top - 80}, 150);
    }
    function limparErros() { $('#nb-erros').hide().empty(); }
    function post(url, dados) { return $.ajax({url: url, type: 'POST', data: dados, headers: {'X-CSRF-TOKEN': token()}, dataType: 'json'}); }

    function dadosIdentificacao() {
        return {
            nome_exibicao: $.trim($('#nb-nome').val()),
            codigo: $.trim($('#nb-codigo').val()),
            banco_novo: $.trim($('#nb-banco').val()),
            base_modelo: $('#nb-modelo').val()
        };
    }
    function usuariosMarcados() { return $('.nb-user-check:checked').map(function () { return this.value; }).get(); }

    function irPara(n) {
        etapaAtual = n;
        $('.nb-panel').removeClass('active').filter('[data-step="' + n + '"]').addClass('active');
        $('#nb-steps li').each(function () {
            var s = +$(this).data('step');
            $(this).toggleClass('active', s === n).toggleClass('done', s < n);
        });
        $('#nb-voltar').toggle(n > 1 && !executando && !finalizado);
        $('#nb-avancar').toggle(n < 4);
        $('#nb-executar').toggle(n === 4 && !finalizado);
        limparErros();
    }

    /* Etapa 1 -> 2 */
    function avancar1() {
        var $b = $('#nb-avancar').prop('disabled', true);
        post($p.data('validar'), dadosIdentificacao())
            .done(function () { irPara(2); })
            .fail(function (xhr) { mostrarErros(errosDe(xhr, 'Não foi possível validar a identificação.')); })
            .always(function () { $b.prop('disabled', false); });
    }

    /* Etapa 3 -> 4 */
    function avancar3() {
        var $b = $('#nb-avancar').prop('disabled', true);
        var dados = $.extend(dadosIdentificacao(), {usuarios: usuariosMarcados(), cadastros_basicos: $('#nb-basicos').is(':checked') ? 1 : 0});
        post($p.data('preparar'), dados)
            .done(function (r) { operacao = r.operacao || r.resumo.operacao; montarRevisao(r.resumo); irPara(4); })
            .fail(function (xhr) { mostrarErros(errosDe(xhr, 'Não foi possível preparar a solicitação.')); })
            .always(function () { $b.prop('disabled', false); });
    }

    function montarRevisao(r) {
        var i = r.identificacao;
        var usuarios = r.usuarios.length ? r.usuarios.map(function (u) { return esc(u.name); }).join(', ') : '<i>nenhum</i>';
        var tabelas = r.dados_padrao.concat(r.cadastros_basicos).map(function (t) { return '<code>' + esc(t) + '</code>'; }).join(', ');
        $('#nb-revisao').html(
            '<h6 class="nb-sub">Revise todas as escolhas</h6><table class="nb-resumo">' +
            '<tr><th>Nome de exibição</th><td>' + esc(i.nome_exibicao) + '</td></tr>' +
            '<tr><th>Código curto</th><td>' + esc(i.codigo) + '</td></tr>' +
            '<tr><th>Novo banco</th><td><code>' + esc(i.banco_novo) + '</code></td></tr>' +
            '<tr><th>Base modelo (leitura)</th><td><code>' + esc(i.base_modelo) + '</code> — ' + r.tabelas_modelo + ' tabelas (somente estrutura)</td></tr>' +
            '<tr><th>Dados copiados</th><td>' + tabelas + '</td></tr>' +
            '<tr><th>Validar estrutura e migrations</th><td>Sim</td></tr>' +
            '<tr><th>Usuários a vincular</th><td>' + usuarios + '</td></tr>' +
            '<tr><th>Menus e permissões</th><td>Não são alterados (únicos por usuário, no banco de acesso).</td></tr>' +
            '<tr><th>Backups prévios</th><td>Base modelo e banco central (pasta protegida do servidor).</td></tr>' +
            '</table>'
        );
        $('#nb-confirma-alvo').text(i.banco_novo);
        $('#nb-ciente').prop('checked', false);
        $('#nb-confirma-texto').val('').data('alvo', i.banco_novo);
        atualizarConfirmacao();
    }

    function atualizarConfirmacao() {
        var ok = $('#nb-ciente').is(':checked') && $('#nb-confirma-texto').val() === $('#nb-confirma-texto').data('alvo');
        $('#nb-executar').prop('disabled', !ok || executando || finalizado);
    }

    /* Andamento */
    var ICONES = {pendente: 'far fa-circle', andamento: 'fas fa-spinner fa-spin', ok: 'fas fa-check-circle', erro: 'fas fa-times-circle'};
    function desenharProgresso(etapas) {
        if (!etapas || !etapas.length) {
            etapas = Object.keys(ETAPAS).map(function (k) { return {chave: k, titulo: ETAPAS[k], status: 'pendente'}; });
        }
        $('#nb-progresso').html(etapas.map(function (e) {
            return '<li class="is-' + esc(e.status) + '"><i class="' + (ICONES[e.status] || ICONES.pendente) + '"></i><div>' + esc(e.titulo) +
                (e.detalhe ? '<small>' + esc(e.detalhe) + '</small>' : '') + '</div></li>';
        }).join(''));
    }
    function consultarAndamento() {
        $.getJSON($p.data('andamento'), {operacao: operacao}).done(function (r) { desenharProgresso(r.etapas); });
    }

    /* Execucao: uma unica vez por solicitacao */
    function executar() {
        if (executando || finalizado) return;
        executando = true;
        $('#nb-executar,#nb-voltar').prop('disabled', true).hide();
        $('#nb-confirmar input').prop('disabled', true);
        $('#nb-andamento').show();
        desenharProgresso();
        timer = setInterval(consultarAndamento, 1500);

        post($p.data('executar'), {operacao: operacao, confirmacao: $('#nb-confirma-texto').val()})
            .done(function (r) {
                finalizado = true;
                clearInterval(timer);
                desenharProgresso(r.relatorio.etapas);
                montarRelatorio(r.relatorio);
                $('#nb-reiniciar').show();
                Swal.fire({type: 'success', title: 'Base criada', html: 'O banco <b>' + esc(r.relatorio.banco_novo) + '</b> foi criado e validado.'});
            })
            .fail(function (xhr) {
                finalizado = true;
                clearInterval(timer);
                consultarAndamento();
                $('#nb-reiniciar').show();
                Swal.fire({type: 'error', title: 'A criação foi cancelada', html: lista(errosDe(xhr, 'Falha ao criar a base.'))});
            })
            .always(function () { executando = false; });
    }

    function montarRelatorio(r) {
        var bk = (r.backups || []).map(function (b) {
            return '<tr><td>' + esc(b.tipo) + '</td><td>' + esc(b.arquivo) + '</td><td>' + Number(b.bytes).toLocaleString('pt-BR') + '</td><td>' + esc(b.sha256) + '</td></tr>';
        }).join('');
        var dados = (r.dados || []).map(function (d) { return '<tr><td><code>' + esc(d.tabela) + '</code></td><td>' + d.linhas + '</td><td>' + esc(d.grupo) + '</td></tr>'; }).join('');
        var cmp = Object.keys(r.comparacao || {}).map(function (k) { return '<tr><td>' + esc(k) + '</td><td>' + r.comparacao[k].modelo + '</td><td>' + r.comparacao[k].novo + '</td></tr>'; }).join('');
        var vinc = (r.usuarios_vinculados || []).map(function (u) { return esc(u.name); }).join(', ') || '<i>nenhum novo vínculo</i>';
        var m = r.migrations || {};
        var avisos = (r.avisos || []).map(function (a) { return '<li>' + esc(a) + '</li>'; }).join('');
        $('#nb-relatorio').html(
            '<h6 class="nb-sub">Relatório final</h6>' +
            '<table class="nb-resumo"><tr><th>Banco criado</th><td><code>' + esc(r.banco_novo) + '</code> (base id ' + r.base_id + ')</td></tr>' +
            '<tr><th>Duração</th><td>' + (r.duracao_ms / 1000).toFixed(1).replace('.', ',') + ' s</td></tr>' +
            '<tr><th>Usuários vinculados</th><td>' + vinc + '</td></tr>' +
            '<tr><th>Migrations</th><td>' + m.aplicadas + ' aplicadas (' + m.arquivos + ' arquivos no código); nada foi executado.</td></tr></table>' +
            (avisos ? '<ul class="nb-swal-lista">' + avisos + '</ul>' : '') +
            '<h6 class="nb-sub">Comparação modelo × novo</h6><table class="nb-tab"><tr><th>Objeto</th><th>Modelo</th><th>Novo</th></tr>' + cmp + '</table>' +
            '<h6 class="nb-sub">Dados copiados</h6><table class="nb-tab"><tr><th>Tabela</th><th>Linhas</th><th>Grupo</th></tr>' + dados + '</table>' +
            '<h6 class="nb-sub">Backups (não são apagados)</h6><table class="nb-tab"><tr><th>Tipo</th><th>Arquivo</th><th>Bytes</th><th>SHA-256</th></tr>' + bk + '</table>'
        ).show();
    }

    /* Eventos */
    $('#nb-avancar').on('click', function () {
        if (etapaAtual === 1) avancar1();
        else if (etapaAtual === 2) irPara(3);
        else if (etapaAtual === 3) avancar3();
    });
    $('#nb-voltar').on('click', function () { if (!executando && !finalizado && etapaAtual > 1) irPara(etapaAtual - 1); });
    $('#nb-executar').on('click', executar);
    $('#nb-reiniciar').on('click', function () { window.location.reload(); });
    $('#nb-ciente,#nb-confirma-texto').on('input change', atualizarConfirmacao);

    $('#nb-banco,#nb-codigo').on('input', function () { this.value = this.value.toLowerCase().replace(/[^a-z0-9_]/g, ''); });
    $('#nb-codigo').on('input', function () {
        var $b = $('#nb-banco');
        if (!$b.data('manual')) $b.val(this.value ? 'schmitt_' + this.value : '');
    });
    $('#nb-banco').on('input', function () { $(this).data('manual', this.value !== ''); });

    function contar() { $('#nb-user-count').text($('.nb-user-check:checked').length + ' selecionados'); }
    $('#nb-users').on('change', '.nb-user-check', contar);
    $('#nb-todos-user').on('change', function () { $('.nb-user:visible .nb-user-check').prop('checked', this.checked); contar(); });
    $('#nb-busca-user').on('input', function () {
        var t = this.value.toLowerCase();
        $('.nb-user').each(function () { $(this).toggle(String($(this).data('texto')).indexOf(t) !== -1); });
    });
    contar();
})(jQuery);
