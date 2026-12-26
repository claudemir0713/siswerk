<script>
    // envio das telas de NF-e ABI: sempre com o aviso de processando; ao terminar atualiza as listas (ou recarrega a tela)
    $(function () {
        function atualizar() { if (window.nfeabiAtualizar) window.nfeabiAtualizar(); else location.reload(); }
        function enviar(url, dados, titulo, recarregar) {
            Swal({ title: titulo, allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
            Swal.showLoading();
            $.ajax({ url: url, type: 'POST', data: dados, dataType: 'json' })
                .done(function (r) {
                    Swal({ title: r.message, type: 'success', timer: 1500, showConfirmButton: false });
                    setTimeout(atualizar, 1500);
                })
                .fail(function (x) {
                    var msg = (x.responseJSON && x.responseJSON.message) || 'Não foi possível concluir.';
                    Swal({ title: (x.responseJSON && x.responseJSON.titulo) || 'Atenção', text: msg, type: 'warning' }).then(function () { if (recarregar) atualizar(); });
                });
        }
        $('form.form-nfeabi').on('submit', function (e) {
            e.preventDefault();
            enviar($(this).attr('action'), $(this).serialize(), $(this).data('aguarde'));
        });
        // envio e consulta de nota: a resposta da SEFAZ fica na tela até o usuário confirmar
        function sefaz(url, titulo) {
            Swal({ title: titulo, allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
            Swal.showLoading();
            $.ajax({ url: url, type: 'POST', data: { _token: '{{ csrf_token() }}' }, dataType: 'json' })
                .done(function (r) { Swal({ title: 'Resposta da SEFAZ', text: r.message, type: 'info' }).then(atualizar); })
                .fail(function (x) {
                    var msg = (x.responseJSON && x.responseJSON.message) || 'Não foi possível concluir.';
                    Swal({ title: (x.responseJSON && x.responseJSON.titulo) || 'Atenção', text: msg, type: 'warning' }).then(atualizar);
                });
        }
        $(document).on('click', '.nfeabi-consultar', function () { sefaz($(this).data('url'), 'Consultando a SEFAZ...'); });
        $(document).on('click', '.nfeabi-enviar', function () {
            var url = $(this).data('url');
            Swal({ title: 'Enviar à SEFAZ?', text: $(this).data('ambiente'), type: 'question', showCancelButton: true, confirmButtonText: 'Enviar', cancelButtonText: 'Voltar' })
                .then(function (r) { if (r.value) sefaz(url, 'Enviando à SEFAZ...'); });
        });
        // envio em lote: uma nota por vez, na ordem da numeração, usando o mesmo envio do botão de cada linha
        function marcadas() { return $('.nfeabi-marcar:checked'); }
        function filtradas() { return $('tr:not(.nfe-oculta) .nfeabi-marcar'); }
        function reais(v) { return 'R$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
        function somar($m) { var t = 0; $m.each(function () { t += Number($(this).data('valor')) || 0; }); return t; }
        function quantas(n) { return n + (n === 1 ? ' nota' : ' notas'); }
        function resumirLote() {
            var $m = marcadas(), total = filtradas().length;
            $('.nfe-lote-resumo').text($m.length ? quantas($m.length) + (($m.length === 1) ? ' marcada' : ' marcadas') + ' · ' + reais(somar($m)) : 'Marque os rascunhos para enviar vários de uma vez.');
            $('.nfeabi-lote-enviar').prop('disabled', !$m.length);
            $('.nfeabi-marcar-todas').prop('checked', total > 0 && $m.length === total).prop('indeterminate', $m.length > 0 && $m.length < total);
        }
        function segurarSaida(e) { e.preventDefault(); e.returnValue = ''; }
        function enviarLote(fila) {
            var total = fila.length, ok = 0, falhas = [];
            window.addEventListener('beforeunload', segurarSaida);
            Swal.fire({ title: 'Enviando à SEFAZ...', html: '<span id="nfeabi-andamento"></span>', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
            Swal.showLoading();
            function terminar(naoEnviadas) {
                window.removeEventListener('beforeunload', segurarSaida);
                var lista = falhas.map(function (f) { return '<li><b>' + $('<i>').text(f.nome).html() + '</b>' + $('<i>').text(f.msg).html() + '</li>'; }).join('');
                Swal.fire({
                    title: ok + ' de ' + total + (ok === 1 ? ' autorizada' : ' autorizadas'), type: ok === total ? 'success' : 'warning', width: 560,
                    html: (naoEnviadas ? '<div>O envio foi interrompido. ' + quantas(naoEnviadas) + (naoEnviadas === 1 ? ' não foi enviada.' : ' não foram enviadas.') + '</div>' : '')
                        + (lista ? '<ul class="nfe-lote-falhas">' + lista + '</ul>' : '')
                }).then(atualizar);
            }
            (function proxima(i) {
                if (i >= total) return terminar(0);
                var nota = fila[i];
                $('#nfeabi-andamento').text((i + 1) + ' de ' + total + ': ' + nota.nome);
                $.ajax({ url: nota.url, type: 'POST', data: { _token: '{{ csrf_token() }}' }, dataType: 'json' })
                    .done(function () { ok++; proxima(i + 1); })
                    .fail(function (x) {
                        falhas.push({ nome: nota.nome, msg: (x.responseJSON && x.responseJSON.message) || 'Não foi possível concluir.' });
                        // recusa da própria nota: segue a fila. Sem resposta da SEFAZ, sessão ou servidor com problema: para
                        if (x.status !== 422 || (x.responseJSON && x.responseJSON.parar)) return terminar(total - i - 1);
                        proxima(i + 1);
                    });
            })(0);
        }
        $(document).on('change', '.nfeabi-marcar', resumirLote);
        $(document).on('change', '.nfeabi-marcar-todas', function () { filtradas().prop('checked', this.checked); resumirLote(); });
        $(document).on('click', '.nfeabi-lote-enviar', function () {
            var $m = marcadas(), producao = $m.filter('[data-producao="1"]').length;
            if (!$m.length) return;
            var fila = $m.map(function () { return { url: $(this).data('url'), nome: $(this).data('nome') }; }).get().reverse();
            Swal.fire({
                title: 'Enviar ' + quantas(fila.length) + ' à SEFAZ?', type: 'question', showCancelButton: true, confirmButtonText: 'Enviar', cancelButtonText: 'Voltar',
                html: 'Total de <b>' + reais(somar($m)) + '</b><br>'
                    + (producao ? '<b style="color:#c43843">' + quantas(producao) + ' em PRODUÇÃO</b>' : 'Ambiente de homologação (teste)')
            }).then(function (r) { if (r.value) enviarLote(fila); });
        });
        // cancelamento: pede a justificativa (15 a 255 caracteres) e envia com o aviso de processando
        $(document).on('click', '.nfeabi-cancelar', function () {
            var url = $(this).data('url'), ambiente = $(this).data('ambiente');
            Swal({
                title: 'Cancelar a nota na SEFAZ?', html: ambiente + '<br><small>Não dá para desfazer. Informe o motivo:</small>', type: 'warning',
                input: 'textarea', inputAttributes: { maxlength: 255 }, showCancelButton: true, confirmButtonText: 'Cancelar nota', cancelButtonText: 'Voltar',
                inputValidator: function (v) { return $.trim(v).length < 15 ? 'O motivo precisa ter ao menos 15 caracteres.' : null; }
            }).then(function (r) {
                if (!r.value) return;
                Swal({ title: 'Cancelando na SEFAZ...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                Swal.showLoading();
                $.ajax({ url: url, type: 'POST', data: { _token: '{{ csrf_token() }}', justificativa: r.value }, dataType: 'json' })
                    .done(function (x) { Swal({ title: 'Resposta da SEFAZ', text: x.message, type: 'info' }).then(atualizar); })
                    .fail(function (x) {
                        Swal({ title: (x.responseJSON && x.responseJSON.titulo) || 'Atenção', text: (x.responseJSON && x.responseJSON.message) || 'Não foi possível concluir.', type: 'warning' }).then(atualizar);
                    });
            });
        });
        $(document).on('click', '.nfeabi-excluir', function () {
            var url = $(this).data('url');
            Swal({ title: 'Excluir o rascunho?', type: 'question', showCancelButton: true, confirmButtonText: 'Excluir', cancelButtonText: 'Voltar' })
                .then(function (r) {
                    if (r.value) enviar(url, { _token: '{{ csrf_token() }}', _method: 'DELETE' }, 'Excluindo...');
                });
        });
    });
</script>
