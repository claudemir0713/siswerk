{{-- Modais de pendência (fiscal.nfeabi._pendencias): salvar sem recarregar a tela, CEP pelo ViaCEP e CNPJ pela consulta do cadastro. --}}
<script>
    $(function () {
        // modais de pendência: salva e atualiza só o aviso, sem perder o que foi digitado na tela
        $(document).on('submit', 'form.form-pendencia', function (e) {
            e.preventDefault();
            var $form = $(this);
            Swal({ title: 'Salvando...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
            Swal.showLoading();
            $.ajax({ url: $form.attr('action'), type: 'POST', data: $form.serialize(), dataType: 'json' })
                .done(function (r) {
                    $.get(location.href).done(function (html) {
                        $('#nfeabi-pendencias').html($('<div>').append($.parseHTML(html)).find('#nfeabi-pendencias').html());
                        $form.closest('.modal').modal('hide');
                        Swal({ title: r.message, type: 'success', timer: 1200, showConfirmButton: false });
                    }).fail(function () { location.reload(); });
                })
                .fail(function (x) {
                    Swal({ title: 'Não salvou', text: (x.responseJSON && x.responseJSON.message) || 'Não foi possível salvar.', type: 'error' });
                });
        });
        // endereço digitado com número e complemento juntos ("RUA RUY BARBOSA, 505 SALA 02"): separa ao abrir o modal
        // e ao alterar o campo. Só separa depois de vírgula ou "Nº" (não mexe em "RUA 7 DE SETEMBRO"); número já
        // preenchido com outro valor fica como está. Não grava: o usuário confere e clica em "Salvar".
        function avisarAjuste($form) {
            if (!$form.find('.pend-aviso-endereco').length) {
                $form.find('.modal-body').prepend('<div class="alert alert-info py-2 small pend-aviso-endereco"><span class="fas fa-magic mr-1"></span> Alguns campos foram completados automaticamente (em amarelo). Confira e clique em <b>Salvar</b>.</div>');
            }
        }
        function separarEndereco($form) {
            var $end = $form.find('[name="endereco"], [name="Ender"]').first(),
                $num = $form.find('[name="numero"], [name="end_numero"]').first(),
                $cpl = $form.find('[name="complemento"]').first();
            if (!$end.length || !$num.length) return;
            var m = $.trim($end.val()).match(/^(.+?)\s*(?:,\s*(?:N[º°O.]*\s*)?|\s+N[º°O.]+\s*)(\d+[A-Z]?|S\/?N)\b\s*[-,/]?\s*(.*)$/i);
            if (!m) return;
            var rua = $.trim(m[1]), numero = m[2].toUpperCase(), resto = $.trim(m[3]), atualNum = $.trim($num.val()).toUpperCase();
            if (atualNum && atualNum !== numero) return;
            var mudou = [$end];
            $end.val(rua);
            if (!atualNum) { $num.val(numero); mudou.push($num); }
            if (resto && $cpl.length) {
                var atualCpl = $.trim($cpl.val());
                if (!atualCpl) { $cpl.val(resto.substring(0, $cpl.attr('maxlength') || 60)); mudou.push($cpl); }
                else if (atualCpl.toUpperCase() !== resto.toUpperCase()) { $end.val(rua + ' ' + resto); }
            }
            $.each(mudou, function (_, $c) { $c.addClass('pend-ajustado'); });
            avisarAjuste($form);
        }
        $(document).on('show.bs.modal', '.modal-dados-nota', function () {
            var $form = $(this).find('form.form-pendencia');
            if (!$form.length) return;
            separarEndereco($form);
            if ($form.find('.pend-sugerido').length) avisarAjuste($form);
        });
        $(document).on('change', 'form.form-pendencia [name="endereco"], form.form-pendencia [name="Ender"]', function () { separarEndereco($(this).closest('form')); });
        $(document).on('input', '.pend-ajustado', function () { $(this).removeClass('pend-ajustado'); });
        // CEP → endereço (ViaCEP, como na NFS-e). Só preenche os campos: grava quando clicar em "Salvar"
        function buscarCep($form) {
            var cep = String($form.find('.pend-cep').val() || '').replace(/\D/g, '');
            if (cep.length !== 8) { Swal({ title: 'CEP incompleto', text: 'O CEP tem 8 números.', type: 'info' }); return; }
            Swal({ title: 'Buscando o CEP...', allowOutsideClick: false, showConfirmButton: false });
            Swal.showLoading();
            $.ajax({ url: 'https://viacep.com.br/ws/' + cep + '/json/', dataType: 'json', timeout: 8000 })
                .done(function (r) {
                    if (r.erro) { Swal({ title: 'CEP não encontrado', text: 'Preencha o endereço à mão.', type: 'info' }); return; }
                    var destinos = { logradouro: ['endereco', 'Ender'], bairro: ['bairro', 'Bairro'], localidade: ['cidade', 'Mun'], uf: ['uf', 'Uf'], ibge: ['cod_municipio_ibge'] };
                    $.each(destinos, function (origem, nomes) {
                        if (!r[origem]) return; // CEP geral de cidade não traz rua nem bairro: mantém o que está
                        $.each(nomes, function (_, nome) {
                            var $campo = $form.find('[name="' + nome + '"]');
                            if ($campo.length) $campo.val(String(r[origem]).toUpperCase().substring(0, $campo.attr('maxlength') || 255)).addClass('pend-ajustado');
                        });
                    });
                    Swal.close();
                })
                .fail(function () { Swal({ title: 'Não foi possível buscar o CEP', text: 'Preencha o endereço à mão.', type: 'warning' }); });
        }
        // CNPJ → dados (mesma consulta do cadastro de clientes). Só preenche os campos: grava quando clicar em "Salvar"
        function buscarCnpj($form) {
            var cnpj = String($form.find('.pend-cnpj').val() || '').replace(/\D/g, '');
            if (cnpj.length !== 14) { Swal({ title: 'Informe o CNPJ', text: 'O CNPJ tem 14 números. CPF não tem consulta.', type: 'info' }); return; }
            Swal({ title: 'Consultando o CNPJ...', allowOutsideClick: false, showConfirmButton: false });
            Swal.showLoading();
            function falhou(x) { Swal({ title: 'Não foi possível consultar o CNPJ', text: (x && x.responseJSON && x.responseJSON.erro) || 'Tente de novo ou preencha à mão.', type: 'warning' }); }
            $.ajax({ url: @json(route('clientes.buscaCnpj')), type: 'POST', data: { cnpj: cnpj, _token: $form.find('[name="_token"]').val() }, dataType: 'json', timeout: 10000 })
                .done(function (r) {
                    if (!r || !r.razao_social) { falhou(); return; }
                    var destinos = {
                        razao_social: ['razao', 'Razao'], logradouro: ['endereco', 'Ender'], numero: ['numero', 'end_numero'], complemento: ['complemento'],
                        bairro: ['bairro', 'Bairro'], municipio: ['cidade', 'Mun'], uf: ['uf', 'Uf'], cep: ['cep', 'Cep']
                    };
                    var vazios = [], diferentes = [];
                    $.each(destinos, function (origem, nomes) {
                        var valor = $.trim(String(r[origem] || '')).toUpperCase();
                        if (!valor) return;
                        $.each(nomes, function (_, nome) {
                            var $campo = $form.find('[name="' + nome + '"]');
                            if (!$campo.length) return;
                            var novo = valor.substring(0, $campo.attr('maxlength') || 255), atual = $.trim($campo.val()).toUpperCase();
                            if (atual === novo || (nome.toLowerCase() === 'cep' && atual.replace(/\D/g, '') === novo.replace(/\D/g, ''))) return;
                            (atual ? diferentes : vazios).push({ campo: $campo, valor: novo });
                        });
                    });
                    function preencher(lista) { $.each(lista, function (_, i) { i.campo.val(i.valor); }); }
                    // o código IBGE não vem na consulta do CNPJ: sai do CEP que ficou no formulário, sem mexer no resto
                    function completarIbge() {
                        var $ibge = $form.find('[name="cod_municipio_ibge"]');
                        var cep = String($form.find('.pend-cep').val() || '').replace(/\D/g, '');
                        if (!$ibge.length || cep.length !== 8) return;
                        $.ajax({ url: 'https://viacep.com.br/ws/' + cep + '/json/', dataType: 'json', timeout: 8000 })
                            .done(function (v) { if (v.ibge) $ibge.val(v.ibge); });
                    }
                    preencher(vazios);
                    if (!diferentes.length) { completarIbge(); Swal({ title: 'Dados completados', type: 'success', timer: 1200, showConfirmButton: false }); return; }
                    // o endereço da obra pode ser diferente do cadastrado na Receita: só troca o que já está preenchido se confirmar
                    Swal({
                        title: 'Substituir o que já está preenchido?',
                        html: $.map(diferentes, function (i) { return $('<div>').text(i.campo.val() + ' → ' + i.valor).html(); }).join('<br>'),
                        type: 'question', showCancelButton: true, confirmButtonText: 'Substituir', cancelButtonText: 'Manter como está'
                    }).then(function (resposta) {
                        if (resposta.value) preencher(diferentes);
                        completarIbge();
                    });
                })
                .fail(falhou);
        }
        $(document).on('click', '.pend-buscar-cnpj', function () { buscarCnpj($(this).closest('form')); });
        $(document).on('change', '.pend-cnpj', function () {
            if (this.value.replace(/\D/g, '').length === 14) buscarCnpj($(this).closest('form'));
        });
        $(document).on('click', '.pend-buscar-cep', function () { buscarCep($(this).closest('form')); });
        $(document).on('change', '.pend-cep', function () { buscarCep($(this).closest('form')); });
    });
</script>
