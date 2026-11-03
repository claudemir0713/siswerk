(function (boot) {
    if (window.jQuery) boot(window.jQuery);
    else document.addEventListener('DOMContentLoaded', function () { if (window.jQuery) boot(window.jQuery); });
})(function ($) {
    $(function () {
        var $form = $('#cadastro-gravaFinanceiroApto');
        if (!$form.length || $('#financeiroRevisaoModerna').length) return;

        /* Conta usa exclusivamente o select HTML original. */
        function normalizarSelectConta() {
            var $campo = $('#Conta');
            if (!$campo.length) return;
            var valor = $campo.val();
            // Se algum script global ja aplicou o Chosen, desfaz: Conta usa so o select original.
            if ($campo.data('chosen') || $campo.hasClass('chosen-done')) {
                try { $campo.chosen('destroy'); } catch (e) { $campo.removeData('chosen'); }
            }
            $campo.siblings('.chosen-container').remove();
            var $wrapper = $campo.closest('.bootstrap-select');
            if ($wrapper.length) {
                $campo.detach().insertBefore($wrapper);
                $wrapper.remove();
            }
            var $grupo = $campo.closest('.conta-select-nativo-unico');
            $grupo.children('.bootstrap-select,.select2-container,button.dropdown-toggle').remove();
            $campo.removeClass('selectpicker bs-select-hidden select2-hidden-accessible')
                .removeData('selectpicker').removeData('select2')
                .removeAttr('data-select2-id aria-hidden tabindex title')
                .prop('disabled', false).css({display:'block',visibility:'visible',opacity:'1',position:'static'}).val(valor);
        }
        normalizarSelectConta();
        window.setTimeout(normalizarSelectConta, 150);
        window.setTimeout(normalizarSelectConta, 700);

        function dinheiro(v) {
            v = String(v || '0').replace(/[^0-9,.-]/g, '');
            if (v.indexOf(',') >= 0) v = v.replace(/\./g, '').replace(',', '.');
            return parseFloat(v) || 0;
        }
        function moeda(v) { return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', {minimumFractionDigits:2, maximumFractionDigits:2}); }
        function linhas($tab) {
            var quantidade = 0;
            $tab.find('.sectionFinEntrada,.sectionFinReforco,.sectionFin').each(function () {
                var valor = dinheiro($(this).find('input[name="valorDpl[]"]').val());
                if (Math.abs(valor) >= 0.005) quantidade++;
            });
            return quantidade;
        }
        function soma($tab) {
            var total = 0;
            $tab.find('.sectionFinEntrada,.sectionFinReforco,.sectionFin').each(function () {
                var valor = dinheiro($(this).find('input[name="valorDpl[]"]').val());
                if (Math.abs(valor) >= 0.005) total += valor;
            });
            return total;
        }
        function modernizarLinhas($tab) {
            $tab.find('.card-header').hide();
            $tab.find('.collapse').addClass('show').show();
            $tab.find('.card').addClass('revisao-card-interno');
            $tab.find('.sectionFinEntrada,.sectionFinReforco,.sectionFin').addClass('revisao-registro');
            $tab.find('.sectionFinEntrada > .row,.sectionFinReforco > .row,.sectionFin > .row').addClass('revisao-linha');
            $tab.find('.card-body > .row').addClass('revisao-cabecalho-colunas');
        }
        /* Valor com mascara R$ somente na exibicao: o input number continua com o valor puro (calculos, validacao e envio nao mudam). */
        function marcarValores() {
            $('#financeiroRevisaoModerna input[name="valorDpl[]"]').each(function () {
                var $campo = $(this), $pai = $campo.parent(), $txt = $campo.siblings('.rev-moeda-txt');
                $pai.addClass('rev-moeda-campo');
                if (!$txt.length) $txt = $('<span class="rev-moeda-txt" aria-hidden="true"></span>').insertAfter($campo);
                $txt.text(moeda(dinheiro($campo.val()))).css('padding-right', $campo.css('padding-right'));
            });
        }
        $(document).on('input change blur', '#financeiroRevisaoModerna input[name="valorDpl[]"]', marcarValores);

        function atualizar() {
            var e = linhas($('#revEntrada')), r = linhas($('#revReforcos')), p = linhas($('#revParcelas'));
            $('#revCountEntrada').text('(' + e + ')'); $('#revCountReforcos').text('(' + r + ')'); $('#revCountParcelas').text('(' + p + ')');
            $('#revTotalEntrada').text(moeda(soma($('#revEntrada')))); $('#revTotalReforcos').text(moeda(soma($('#revReforcos')))); $('#revTotalParcelas').text(moeda(soma($('#revParcelas'))));
            var negociado = dinheiro($('#total_geral_fin').val()), permuta = dinheiro($('#vlrPermuta').val());
            var composicao = permuta + soma($('#revEntrada')) + soma($('#revReforcos')) + soma($('#revParcelas'));
            var diferenca = negociado - composicao;
            $('#revDiferenca').text(moeda(diferenca)).toggleClass('text-danger', Math.abs(diferenca) >= 0.01);
            $('#revPermutaValor,#revEntradaValor').text(moeda(permuta)); $('#revSaidaValor').text('- ' + moeda(permuta));
            var notaPmt = $.trim($('#nrNota').val() || ''); $('#revDocEntrada').text(notaPmt + '/PMT-E'); $('#revDocSaida').text(notaPmt + '/PMT-S');
            marcarValores();
            $('#revContaSaidaSelect').val($('#permuta_conta_saida').val());
        }

        var html = '<section id="financeiroRevisaoModerna" class="revisao-painel">'+
            '<div class="revisao-cabecalho"><div><h3>4. Conferência e ajuste das parcelas</h3><p>Revise vencimento, documento, valor, CUB, moeda, tipo e observação antes da gravação.</p></div><span>Alterações permitidas</span></div>'+
            '<div class="revisao-corpo"><div class="revisao-superior"><div class="revisao-aviso">✓ Plano gerado. Os valores abaixo ainda <b>não foram salvos</b>. Faça os ajustes necessários e confira os totais.</div><div class="revisao-tabs">'+
            '<button type="button" class="active" data-tab="revEntrada">Entrada <b id="revCountEntrada">(0)</b></button><button type="button" data-tab="revReforcos">Reforços <b id="revCountReforcos">(0)</b></button><button type="button" data-tab="revParcelas">Parcelas <b id="revCountParcelas">(0)</b></button><button type="button" data-tab="revPermuta">Permuta (2)</button></div></div>'+
            '<div id="revEntrada" class="revisao-tab active"></div><div id="revReforcos" class="revisao-tab"></div><div id="revParcelas" class="revisao-tab"></div>'+
            '<div id="revPermuta" class="revisao-tab"><div class="revisao-alerta">A permuta gera automaticamente dois lançamentos no fluxo. A conta da saída é selecionada no cadastro do bem.</div><div class="revisao-permuta"><div class="revisao-permuta-head"><div><h4>Permuta vinculada à venda</h4><small>'+($('.financeiro-plano-head h3').text() || 'Financeiro da venda')+'</small></div><b id="revPermutaValor">R$ 0,00</b></div><div class="revisao-fluxos"><div class="revisao-fluxo entrada"><h5>Entrada automática</h5><p><span>Documento</span><b id="revDocEntrada">/PMT-E</b></p><p><span>Valor</span><b id="revEntradaValor"></b></p></div><div class="revisao-seta">⇄</div><div class="revisao-fluxo saida"><h5>Saída automática</h5><div class="revisao-conta-campo"><label>Conta de saída*</label><select id="revContaSaidaSelect" class="form-control"></select></div><p><span>Documento</span><b id="revDocSaida">/PMT-S</b></p><p><span>Valor</span><b id="revSaidaValor"></b></p></div></div></div><div id="revBem"></div></div>'+
            '<div class="revisao-totais"><div><span>Entrada</span><b id="revTotalEntrada">R$ 0,00</b></div><div><span>Reforços</span><b id="revTotalReforcos">R$ 0,00</b></div><div><span>Parcelas</span><b id="revTotalParcelas">R$ 0,00</b></div><div class="diferenca"><span>Diferença do plano</span><b id="revDiferenca">R$ 0,00</b></div></div>'+
            '<div class="revisao-rodape"><div><b>Plano pronto para salvar</b><small>A gravação somente ocorrerá após a confirmação final.</small></div><div><button type="button" class="btn revisao-voltar">← Voltar à composição</button><button type="button" id="btnConfirmarRevisao" class="btn revisao-confirmar">✓ Confirmar parcelas e continuar para a permuta</button></div></div></div></section>';

        $('#financeiroPlanoFinal').after(html);
        var $entradaCard = $('#collapseEntrada').closest('.card');
        var $reforcoCard = $('#collapseReforco').closest('.card');
        var $parcelasCard = $('#collapseParcelas').closest('.card');
        $('#revEntrada').append($entradaCard); $('#revReforcos').append($reforcoCard); $('#revParcelas').append($parcelasCard);
        if ($('#permutaBemCard').length) $('#revBem').append($('#permutaBemCard').show());
        $('#permuta_conta_saida').closest('.form-group').addClass('permuta-conta-saida-oculta');

        /* Tipo do bem e Situacao usam exclusivamente o select nativo marcado no Blade. */
        $('#permuta_tipo_bem,#permuta_situacao').each(function(){
            var $campo = $(this);
            $campo.removeClass('selectpicker bs-select-hidden select2-hidden-accessible controle-nativo-oculto')
                .removeAttr('data-select2-id aria-hidden tabindex title')
                .prop('disabled', false).show();
            $campo.closest('.permuta-select-nativo-unico').children().not('label,select').remove();
        });
        $('#revContaSaidaSelect').html($('#permuta_conta_saida').html()).val($('#permuta_conta_saida').val());
        modernizarLinhas($('#financeiroRevisaoModerna'));
        $form.find('button.salvar').closest('.row').hide();
        atualizar();

        $(document).on('click', '.revisao-tabs button', function () {
            $('.revisao-tabs button,.revisao-tab').removeClass('active'); $(this).addClass('active'); $('#' + $(this).data('tab')).addClass('active'); atualizar();
        });
        /* ---- Confirmar parcelas (botao type=button, evento delegado) ----
         * Valida o plano, avanca para a aba Permuta quando faltam dados do bem e grava via AJAX
         * na mesma rota do formulario (projetos/gravaFinanceiroApto). */
        var enviandoPlano = false;
        function coletar(seletor) { var r = []; $(document).find(seletor).each(function () { r.push($(this).val()); }); return r; }
        function numeroBr(v) { v = String(v == null || v === '' ? '0' : v).replace(/[^0-9,-]+/g, '').replace(',', '.'); return v; }
        function avisoPlano(titulo, html, tipo) { return Swal.fire({type: tipo || 'warning', title: titulo, html: html}); }
        function textoSeguro(t) { return $('<div>').text(t == null ? '' : String(t)).html(); }

        function pendenciasPlano() {
            var p = [];
            if (!$('#cod_cli').val()) p.push('Cliente');
            if (!$('#nrNota').val()) p.push('Nota');
            if (!$('#dtEmissao').val()) p.push('Data');
            if (!$('#centro_custo').val()) p.push('Centro de custo');
            if (!$('#Conta').val()) p.push('Conta');
            if (dinheiro($('#total_geral_fin').val()) <= 0) p.push('Valor negociado');
            var linhaRuim = false;
            $('#financeiroRevisaoModerna').find('.sectionFinEntrada,.sectionFinReforco,.sectionFin').each(function () {
                var v = dinheiro($(this).find('input[name="valorDpl[]"]').val());
                if (Math.abs(v) < 0.005) return;
                if (!$(this).find('input[name="vencimento[]"]').val() || !$.trim($(this).find('input[name="dpl[]"]').val())) linhaRuim = true;
            });
            if (linhaRuim) p.push('Vencimento ou documento de algum lançamento');
            return p;
        }

        function permutaCompleta() {
            return !!($('#permuta_tipo_bem').val() && $.trim($('#permuta_descricao').val()) && $('#permuta_conta_saida').val());
        }

        function gravarPlano($btn, textoBtn) {
            var dados = {
                fornecedor: $('#cod_cli').val(), nrNota: $('#nrNota').val(), dtEmissao: $('#dtEmissao').val(), dtChegada: $('#dtEmissao').val(),
                Ca: $('#centro_custo').val(), Conta: $('#Conta').val(),
                vlrTotalNf: numeroBr($('#total_geral_fin').val()), vlrPermuta: numeroBr($('#vlrPermuta').val()),
                total_geral_cub: numeroBr($('#total_geral_cub').val()),
                vencimento: coletar('input[name="vencimento[]"]'), dpl: coletar('input[name="dpl[]"]'),
                valorDpl: coletar('input[name="valorDpl[]"]'), obsDpl: coletar('textarea[name="obsDpl[]"]'),
                Status: $('#Status').val(), id_reserva: $('#grupo_id').val(), Lanc: coletar('select[name="Lanc[]"]'),
                valor_do_cub: $('#cub_cotacao').val(), valor_em_cub: coletar('input[name="valor_em_cub[]"]'),
                valor_da_moeda: $('#moeda_cotacao').val(), valor_em_moeda: coletar('input[name="valor_em_moeda[]"]'),
                moeda_id: $('#moeda_id').val(),
                permuta_tipo_bem: $('#permuta_tipo_bem').val(), permuta_descricao: $('#permuta_descricao').val(),
                permuta_conta_saida: $('#permuta_conta_saida').val(), permuta_identificacao: $('#permuta_identificacao').val(),
                permuta_cartorio: $('#permuta_cartorio').val(), permuta_data_entrega: $('#permuta_data_entrega').val(),
                permuta_situacao: $('#permuta_situacao').val(), permuta_endereco: $('#permuta_endereco').val(),
                permuta_referencia: $('#permuta_referencia').val(), permuta_observacoes: $('#permuta_observacoes').val()
            };
            var rota = ($('#route').val() || '/projetos/gravaFinanceiroApto');
            var base = (typeof url !== 'undefined' ? url : '');
            enviandoPlano = true;
            $btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');
            Swal.fire({title: 'Processando...', text: 'Gravando o financeiro. Aguarde.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); }});

            function liberar() { enviandoPlano = false; $btn.prop('disabled', false).html(textoBtn); }

            $.ajax({url: base + rota, type: 'POST', dataType: 'json', data: dados,
                headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || ''}})
            .done(function (r) {
                if (r && r.success === false) {
                    liberar();
                    return avisoPlano('Não foi possível salvar', textoSeguro(r.message || 'Erro ao salvar.'), 'error');
                }
                var comPermuta = r && r.permuta_codigo;
                Swal.fire({type: 'success', title: comPermuta ? 'Financeiro e permuta cadastrados!' : 'Parcelas cadastradas!',
                    html: comPermuta ? ('Controle: ' + textoSeguro(r.permuta_codigo) + '<br>Entrada: #' + textoSeguro(r.entrada_id) + '<br>Saída: #' + textoSeguro(r.saida_id)) : '', timer: 1800
                }).then(function () {
                    if (window.opener && !window.opener.closed) { try { window.opener.location.reload(); } catch (e) {} window.close(); }
                    else { window.location.reload(); }
                });
            })
            .fail(function (xhr) {
                liberar();
                var j = xhr.responseJSON || {};
                var msg = j.message || (j.errors ? Object.keys(j.errors).map(function (k) { return j.errors[k].join(' '); }).join('<br>') : '') || 'Falha de comunicação com o servidor. Tente novamente.';
                avisoPlano(j.duplicidade ? 'Permuta já gerada' : 'Não foi possível salvar', textoSeguro(msg), 'error');
            });
        }

        $(document).on('click', '#financeiroRevisaoModerna .revisao-confirmar', function (e) {
            e.preventDefault(); e.stopImmediatePropagation();
            if (enviandoPlano) return;
            var $btn = $(this), textoBtn = $btn.html();
            atualizar();

            var pend = pendenciasPlano();
            if (pend.length) { avisoPlano('Revise os campos obrigatórios', '<div style="text-align:left"><b>Campos pendentes:</b><br>' + pend.join('<br>') + '</div>', 'error'); return; }

            var negociado = dinheiro($('#total_geral_fin').val()), permuta = dinheiro($('#vlrPermuta').val());
            var composicao = permuta + soma($('#revEntrada')) + soma($('#revReforcos')) + soma($('#revParcelas'));
            if (Math.abs(negociado - composicao) >= 0.01) {
                avisoPlano('Composição divergente', 'A diferença do plano precisa ser R$ 0,00 antes de confirmar. Diferença atual: ' + moeda(negociado - composicao), 'error');
                return;
            }

            // Com permuta, o bem precisa estar informado: avanca para a aba Permuta e a gravacao ocorre no proximo clique.
            if (permuta > 0 && !permutaCompleta()) {
                $('.revisao-tabs button[data-tab="revPermuta"]').trigger('click');
                $btn.html('✓ Salvar financeiro e permuta');
                var alvo = document.getElementById('revPermuta');
                if (alvo) alvo.scrollIntoView({behavior: 'smooth', block: 'start'});
                avisoPlano('Parcelas conferidas', 'Preencha os dados do bem recebido em permuta (tipo, descrição e conta de saída) e confirme para gravar.', 'info');
                return;
            }

            Swal.fire({type: 'question', title: 'Confirma a inclusão?', showCancelButton: true, confirmButtonText: 'Sim', cancelButtonText: 'Cancelar',
                confirmButtonColor: '#159b25', cancelButtonColor: '#e31313'}).then(function (res) {
                if (res.value) gravarPlano($btn, textoBtn);
            });
        });

        $(document).on('click', '.revisao-voltar', function () { document.getElementById('financeiroPlanoFinal').scrollIntoView({behavior:'smooth',block:'start'}); });
        $(document).on('click', '#btnGerarPlanoFinal', function () { $('#financeiroRevisaoModerna').show(); window.setTimeout(function(){ modernizarLinhas($('#financeiroRevisaoModerna')); atualizar(); document.getElementById('financeiroRevisaoModerna').scrollIntoView({behavior:'smooth',block:'start'}); }, 220); });
        $(document).on('change', '#revContaSaidaSelect', function(){ $('#permuta_conta_saida').val($(this).val()).trigger('change'); atualizar(); });
        $(document).on('change', '#Conta', atualizar);
        $(document).on('change', '#permuta_conta_saida', function(){ $('#revContaSaidaSelect').val($(this).val()); atualizar(); });
        $(document).on('input change', '#financeiroRevisaoModerna input,#financeiroRevisaoModerna select,#vlrPermuta,#total_geral_fin,#Conta,#nrNota', atualizar);
        $(document).on('click', '.addsectionFin,.removeFin,.addsectionFinEntrada,.removeFinEntrada,.addsectionFinReforco,.removeFinReforco', function(){window.setTimeout(function(){modernizarLinhas($('#financeiroRevisaoModerna'));atualizar();},150);});
        atualizar();
    });
});
