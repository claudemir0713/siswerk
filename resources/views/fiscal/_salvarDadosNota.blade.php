<style>
    /* acima do cabeçalho e do menu lateral fixos (até 1200); o fundo escuro logo abaixo e o aviso (SweetAlert) por cima */
    .modal.modal-dados-nota { z-index: 1310 !important; }
    body.nota-aberta .modal-backdrop { z-index: 1300 !important; }
    body.nota-aberta .modal-backdrop.show { opacity: .55 !important; background: #0b1f31 !important; backdrop-filter: blur(3px); }
    .swal2-container { z-index: 1400 !important; }

    .modal-dados-nota .modal-content { background: #fff !important; border: 0 !important; border-radius: 18px !important; box-shadow: 0 30px 80px rgba(8,28,45,.35); }
    .modal-dados-nota .modal-header { display: flex; align-items: center; gap: 14px; padding: 18px 24px !important; border-radius: 18px 18px 0 0; background: #fff !important; border-bottom: 1px solid #eef2f6; }
    .modal-dados-nota .nota-icone { flex: 0 0 46px; height: 46px; display: flex; align-items: center; justify-content: center; border-radius: 13px; background: linear-gradient(135deg, #12a5a0, #0d6f80); color: #fff; font-size: 19px; box-shadow: 0 8px 18px rgba(13,127,128,.28); }
    .modal-dados-nota .nota-cabecalho { min-width: 0; }
    .modal-dados-nota .modal-title { margin: 0; color: #122f48; font-size: 18px; font-weight: 700; line-height: 1.25; }
    .modal-dados-nota .modal-header small { display: block; margin-top: 3px; color: #718399; font-size: 12px; }
    .modal-dados-nota .modal-header .close { flex: 0 0 36px; height: 36px; margin: 0 0 0 auto; padding: 0; border-radius: 10px; background: #f1f5f9; color: #5b7186; font-size: 22px; line-height: 1; opacity: 1; text-shadow: none; transition: .15s; }
    .modal-dados-nota .modal-header .close:hover { background: #fdecec; color: #c0392b; }

    .modal-dados-nota .modal-body { padding: 18px 24px; background: #f6f8fb; }
    .modal-dados-nota .nota-bloco { margin-bottom: 12px; padding: 16px 18px; background: #fff; border: 1px solid #e7edf3; border-radius: 14px; box-shadow: 0 2px 8px rgba(23,63,95,.04); }
    .modal-dados-nota .nota-bloco:last-child { margin-bottom: 0; }
    .modal-dados-nota .nota-bloco > .row:only-child { margin-bottom: -1rem; }
    .modal-dados-nota h6 { color: #122f48; font-size: 14px; }
    .modal-dados-nota h6 b::before { content: ''; display: inline-block; width: 4px; height: 14px; margin-right: 9px; border-radius: 3px; background: #0d7f80; vertical-align: -2px; }
    .modal-dados-nota label { margin-bottom: 5px; color: #51677c; font-size: 12px; font-weight: 700; }
    .modal-dados-nota thead th { border: 0; border-bottom: 1px solid #e7edf3; color: #718399; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
    .modal-dados-nota td { border-top: 0; vertical-align: middle; }

    .modal-dados-nota .form-control { height: 42px !important; min-height: 42px; padding: 8px 13px; border: 1px solid #d5e0ea; border-radius: 10px; background: #fff; color: #1f3448; font-size: 14px; transition: border-color .15s, box-shadow .15s; }
    .modal-dados-nota .form-control:hover { border-color: #b5c8d9; }
    .modal-dados-nota .form-control:focus { border-color: #0d8f8c; box-shadow: 0 0 0 4px rgba(13,143,140,.14); }
    .modal-dados-nota .input-group .form-control { border-radius: 10px 0 0 10px; }
    .modal-dados-nota .input-group-append .btn { border-radius: 0 10px 10px 0; }
    .modal-dados-nota .chosen-container { font-size: 14px; text-align: left; }
    .modal-dados-nota .chosen-single { height: 42px !important; line-height: 40px !important; padding-left: 13px; border: 1px solid #d5e0ea !important; border-radius: 10px !important; background: #fff !important; box-shadow: none !important; }
    .modal-dados-nota .chosen-single div b { background-position-y: 10px; }
    .modal-dados-nota .chosen-drop { border-radius: 0 0 10px 10px; }

    .modal-dados-nota .nota-add, .modal-dados-nota .nota-remover { border-radius: 9px; }
    .modal-dados-nota .nota-total { color: #41586d; font-size: 13px; }

    .modal-dados-nota .modal-footer { padding: 14px 24px; border-radius: 0 0 18px 18px; background: #fff; border-top: 1px solid #eef2f6; }
    .modal-dados-nota .modal-footer .btn { min-width: 120px; height: 42px; display: inline-flex; align-items: center; justify-content: center; gap: 7px; border-radius: 10px; font-size: 14px; font-weight: 700; }
    .modal-dados-nota .modal-footer .btn-secondary { background: #fff; border: 1px solid #d5e0ea; color: #41586d; }
    .modal-dados-nota .modal-footer .btn-secondary:hover { background: #f1f5f9; }
    .modal-dados-nota .modal-footer .btn-success { border: 0; background: linear-gradient(135deg, #12a5a0, #0d7f80); box-shadow: 0 8px 18px rgba(13,127,128,.25); }
    .modal-dados-nota .modal-footer .btn-success:hover { filter: brightness(1.07); }

    @media (max-width: 575px) {
        .modal-dados-nota .modal-header, .modal-dados-nota .modal-body, .modal-dados-nota .modal-footer { padding-left: 14px !important; padding-right: 14px !important; }
        .modal-dados-nota .modal-footer .btn { flex: 1; min-width: 0; }
    }
</style>
<script>
    // modais "Dados para a nota fiscal": linhas dinâmicas e envio com indicador de processando
    $(function () {
        var $modal = $('.modal-dados-nota').appendTo('body');
        var proximo = 1000; // índice das linhas novas, sem repetir os já montados

        function prepararClientes($onde) {
            $onde.find('select.nota-cliente, select.nota-busca').chosen({ search_contains: true, width: '100%' });
        }
        function numero(texto) {
            var t = $.trim(texto || '');
            if (t.indexOf(',') >= 0) { t = t.replace(/\./g, '').replace(',', '.'); }
            return parseFloat(t);
        }
        function moeda(valor) {
            return 'R$ ' + valor.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
        function somar() {
            var soma = 0, total = 0;
            $modal.find('.nota-percentual').each(function () { soma += numero(this.value) || 0; });
            $modal.find('.nota-valor').each(function () { total += numero(this.value) || 0; });
            var certo = Math.abs(soma - 100) <= 0.001;
            $modal.find('.nota-soma')
                .text(soma.toLocaleString('pt-BR', { maximumFractionDigits: 4 }) + '%')
                .toggleClass('text-success', certo)
                .toggleClass('text-danger', soma > 0 && !certo);

            // conferência com o valor negociado (o do formulário, se já foi alterado); só avisa, não impede salvar
            var $negociado = $('#vl_negociado');
            var negociado = $negociado.length ? numero($negociado.val()) || 0 : Number($modal.find('form').data('negociado')) || 0;
            var diferenca = total - negociado, bate = Math.abs(diferenca) < 0.005;
            $modal.find('.nota-soma-valor').text(moeda(total));
            $modal.find('.nota-diferenca')
                .text(!total || !negociado ? '' : bate ? '(igual ao negociado)' : '(' + moeda(Math.abs(diferenca)) + (diferenca > 0 ? ' acima' : ' abaixo') + ' do negociado)')
                .toggleClass('text-success', bate)
                .toggleClass('text-danger', !bate);
        }

        $modal.on('show.bs.modal', function () { $('body').addClass('nota-aberta'); });
        $modal.on('hidden.bs.modal', function () { $('body').removeClass('nota-aberta'); });
        $modal.on('shown.bs.modal', function () { somar(); });
        prepararClientes($modal);

        $modal.on('click', '.nota-add', function () {
            var alvo = $(this).data('alvo');
            var $linha = $($.trim($('#nota-modelo-' + alvo).html().replace(/__I__/g, proximo++)));
            $modal.find('.nota-' + alvo).append($linha);
            prepararClientes($linha);
            $linha.find('input, select').first().focus();
        });
        $modal.on('click', '.nota-remover', function () {
            $(this).closest('tr').remove();
            somar();
        });
        $modal.on('input', '.nota-percentual, .nota-valor', somar);
        $modal.on('change', '.nota-numero', function () {
            var n = numero(this.value), casas = Number($(this).data('casas'));
            if (!isNaN(n)) { this.value = n.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: casas }); }
            somar();
        });

        // o que está gravado, para saber se há alteração antes de sair para a emissão
        var $formulario = $modal.find('form.form-dados-nota');
        var salvo = $formulario.data('pendente') == 1 ? null : $formulario.serialize();

        function salvar($form, depois) {
            var $botao = $form.find('button[type="submit"]').prop('disabled', true);
            var enviado = $form.serialize();
            Swal({ title: 'Salvando...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
            Swal.showLoading();
            $.ajax({ url: $form.attr('action'), type: 'POST', data: enviado, dataType: 'json' })
                .done(function (r) { salvo = enviado; depois(r); })
                .fail(function (x) {
                    var msg = (x.responseJSON && x.responseJSON.message) || 'Não foi possível salvar.';
                    Swal({ title: 'Não salvou', text: msg, type: 'error' });
                })
                .always(function () { $botao.prop('disabled', false); });
        }

        $modal.on('click', '.nota-emitir', function (e) {
            e.preventDefault();
            var destino = this.href;
            function abrir() {
                Swal({ title: 'Abrindo a emissão...', allowOutsideClick: false, showConfirmButton: false });
                Swal.showLoading();
                window.location.href = destino;
            }
            if ($formulario.serialize() === salvo) { abrir(); return; }
            Swal({ title: 'Salvar antes de emitir?', text: 'Os dados desta janela ainda não foram salvos.', type: 'warning', showCancelButton: true, confirmButtonText: 'Salvar e emitir', cancelButtonText: 'Cancelar' })
                .then(function (r) { if (r.value) { salvar($formulario, abrir); } });
        });

        $modal.find('form.form-dados-nota').on('submit', function (e) {
            e.preventDefault();
            salvar($(this), function (r) {
                $modal.modal('hide');
                $(document).trigger('nota:salva', [r]);
                Swal({ title: r.message, type: 'success', timer: 1500, showConfirmButton: false });
            });
        });
    });
</script>
