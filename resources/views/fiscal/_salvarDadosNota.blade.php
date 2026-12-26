@include('fiscal._estiloDadosNota')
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
