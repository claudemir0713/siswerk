(function (boot) {
    if (window.jQuery) boot(window.jQuery);
    else document.addEventListener('DOMContentLoaded', function () { if (window.jQuery) boot(window.jQuery); });
})(function ($) {
    $(function () {
        var quantidadeReforcosManual = null;
        var quantidadeParcelasManual = null;
        var dataEntradaManual = null;
        var dataReforcoManual = null;
        var dataParcelasManual = null;
        function br(valor) {
            valor = String(valor || '').replace(/[^0-9,.-]/g, '');
            if (valor.indexOf(',') >= 0) valor = valor.replace(/\./g, '').replace(',', '.');
            return parseFloat(valor) || 0;
        }
        function fmt(valor) {
            return Number(valor || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }
        function contar(classe) { return Math.max(1, $(classe).length); }
        function dataMaisMeses(dataIso, meses) {
            if (!dataIso) return '';
            var partes = dataIso.split('-'), data = new Date(parseInt(partes[0],10), parseInt(partes[1],10)-1, parseInt(partes[2],10));
            var dia = data.getDate(); data.setDate(1); data.setMonth(data.getMonth() + meses);
            var ultimoDia = new Date(data.getFullYear(), data.getMonth()+1, 0).getDate(); data.setDate(Math.min(dia, ultimoDia));
            return data.getFullYear()+'-'+String(data.getMonth()+1).padStart(2,'0')+'-'+String(data.getDate()).padStart(2,'0');
        }
        function ajustarQuantidadeReforcos(qtd) {
            qtd = Math.max(0, parseInt(qtd,10) || 0);
            var $container = $('#sectionFinReforco');
            var $modelo = $container.find('.sectionFinReforco').first();
            if (!$modelo.length) return;

            $container.find('.sectionFinReforco').slice(1).remove();
            if (qtd === 0) {
                $modelo.hide().find('input[name="valorDpl[]"]').val(0);
                return;
            }

            $modelo.show();
            for (var indice = 2; indice <= qtd; indice++) {
                var $nova = $modelo.clone(false, false);
                $nova.find('[id]').each(function () {
                    var baseId = String(this.id || '').replace(/\d+$/, '');
                    this.id = baseId + indice;
                });
                $container.append($nova);
            }
        }
        function distribuirReforcos() {
            var qtd = Math.max(0, parseInt($('#planoReforcoQtd').val(),10) || 0), total = br($('#planoReforco').val());
            quantidadeReforcosManual = qtd;
            ajustarQuantidadeReforcos(qtd);
            var intervalo = parseInt($('#planoReforcoPeriodicidade').val(),10) || 0;
            var primeira = $('#planoReforcoVencimento').val();
            var unitario = qtd ? total/qtd : 0;
            $('#sectionFinReforco .sectionFinReforco').each(function(i){
                if (i >= qtd) return false;
                var $linha = $(this);
                $linha.show();
                $linha.find('input[name="valorDpl[]"]').val(unitario.toFixed(2));
                if (primeira && intervalo) $linha.find('input[name="vencimento[]"]').val(dataMaisMeses(primeira, i*intervalo));
                else if (primeira) $linha.find('input[name="vencimento[]"]').val(primeira);
                var nota = $('#nrNota').val() || '';
                $linha.find('input[name="dpl[]"]').val(nota+'/R'+(i+1));
                var cub = br($('#vlr_cub').val()) || br($('#cub_cotacao').val());
                var moeda = br($('#moeda_cotacao').val());
                $linha.find('input[name="valor_em_cub[]"]').val(cub ? (unitario/cub).toFixed(4) : '');
                $linha.find('input[name="valor_em_moeda[]"]').val(moeda ? (unitario/moeda).toFixed(4) : '');
            });
            $('#sectionFinReforco .valorDplReforco').last().trigger('blur');
        }
        function ajustarQuantidadeParcelas(qtd) {
            qtd = Math.max(1, parseInt(qtd, 10) || 1);
            var $container = $('#sectionFin');
            var $modelo = $container.find('.sectionFin').first();
            if (!$modelo.length) return;

            $container.find('.sectionFin').slice(1).remove();
            for (var indice = 2; indice <= qtd; indice++) {
                var $nova = $modelo.clone(false, false);
                $nova.find('[id]').each(function () {
                    var baseId = String(this.id || '').replace(/\d+$/, '');
                    this.id = baseId + indice;
                });
                $container.append($nova);
            }
        }
        function gerarParcelasNormais() {
            var saldo = recalcularSaldoParcelas();
            var qtdInformada = Math.max(0, parseInt($('#planoParcelasQtd').val(), 10) || 0);
            var qtd = saldo > 0 ? Math.max(1, qtdInformada) : 0;
            $('#planoParcelasQtd').val(qtd);
            $('#badgeParcelas').text(qtd+' parcela'+(qtd === 1 ? '' : 's'));
            if (qtd === 0) {
                ajustarQuantidadeParcelas(0);
                $('#sectionFin .sectionFin').hide().find('input[name="valorDpl[]"]').val(0);
                $('#planoParcelaUnitario').text('R$ 0,00');
                $('#qtd_parcelas').val(0);
                return;
            }
            var primeira = $('#planoParcelasVencimento').val();
            var nota = $('#nrNota').val() || '';
            var cub = br($('#vlr_cub').val()) || br($('#cub_cotacao').val());
            var moeda = br($('#moeda_cotacao').val());
            var valorBase = Math.floor((saldo / qtd) * 100) / 100;
            var acumulado = 0;

            ajustarQuantidadeParcelas(qtd);
            $('#sectionFin .sectionFin').each(function (indice) {
                if (indice >= qtd) return false;
                var valor = indice === qtd - 1 ? Math.round((saldo - acumulado) * 100) / 100 : valorBase;
                acumulado += valor;
                var $linha = $(this);
                $linha.find('input[name="vencimento[]"]').val(dataMaisMeses(primeira, indice));
                $linha.find('input[name="dpl[]"]').val(nota + '/' + (indice + 1));
                $linha.find('input[name="valorDpl[]"]').val(valor.toFixed(2));
                $linha.find('input[name="valor_em_cub[]"]').val(cub ? (valor / cub).toFixed(4) : '');
                $linha.find('input[name="valor_em_moeda[]"]').val(moeda ? (valor / moeda).toFixed(4) : '');
            });
            $('#sectionFin .valorDpl').last().trigger('blur');
            $('#qtd_parcelas').val(qtd);
            $('#primeiroVencimento').val(primeira);
        }
        function montarPlano() {
            var $mount = $('#financeiroPlanoFinal');
            if (!$mount.length || $mount.data('montado')) return;
            $mount.data('montado', true);
            $mount.html('<section class="financeiro-plano-card">'+
                '<div class="financeiro-plano-head"><h4>3. Composição do plano</h4><span>Entrada, reforços e parcelas normais são configurados separadamente</span></div>'+
                '<div class="financeiro-plano-grid">'+
                  '<article class="financeiro-plano-item financeiro-plano-entrada"><h4>Entrada <span class="financeiro-plano-badge" id="badgeEntrada">0 parcelas</span></h4><div class="financeiro-plano-campos"><div><label>Valor total</label><input id="planoEntrada" class="right" value="0,00"></div><div><label>Qtd.</label><input id="planoEntradaQtd" value="0" readonly></div><div><label>Vencimento</label><input type="date" id="planoEntradaVencimento"></div><div><label>Documento</label><input id="planoEntradaDpl" readonly></div></div><div class="financeiro-plano-total"><span>Total</span><strong id="planoEntradaTotal">R$ 0,00</strong></div></article>'+
                  '<article class="financeiro-plano-item financeiro-plano-reforco"><h4>Reforços <span class="financeiro-plano-badge" id="badgeReforco">1 parcela</span></h4><div class="financeiro-plano-campos"><div><label>Valor total</label><input id="planoReforco" class="right" value="0,00"></div><div><label>Qtd.</label><input type="number" min="0" id="planoReforcoQtd"></div><div><label>Primeiro vencimento</label><input type="date" id="planoReforcoVencimento"></div><div><label>Periodicidade</label><select id="planoReforcoPeriodicidade" class="financeiro-select-nativo"><option value="0">Definida nas linhas</option><option value="1">Mensal</option><option value="2">Bimestral</option><option value="3">Trimestral</option><option value="4">Quadrimestral</option><option value="6">Semestral</option><option value="12">Anual</option></select></div></div><div class="financeiro-plano-total"><span>Valor por reforço</span><strong id="planoReforcoUnitario">R$ 0,00</strong></div></article>'+
                  '<article class="financeiro-plano-item financeiro-plano-parcelas"><h4>Parcelas normais <span class="financeiro-plano-badge" id="badgeParcelas">0 parcelas</span></h4><div class="financeiro-plano-campos"><div><label>Saldo</label><input id="planoParcelas" class="right" value="0,00" readonly></div><div><label>Qtd.</label><input id="planoParcelasQtd"></div><div><label>Primeiro vencimento</label><input type="date" id="planoParcelasVencimento"></div><div><label>Periodicidade</label><select><option>Mensal</option></select></div></div><div class="financeiro-plano-total"><span>Valor por parcela</span><strong id="planoParcelaUnitario">R$ 0,00</strong></div></article>'+
                '</div><div class="financeiro-plano-acoes"><button type="button" class="btn btn-gerar-plano" id="btnGerarPlanoFinal"><i class="fas fa-cog"></i> Gerar plano financeiro</button></div></section>');
            var $periodicidade = $('#planoReforcoPeriodicidade');
            if ($periodicidade.data('chosen') || $periodicidade.hasClass('chosen-done')) {
                try { $periodicidade.chosen('destroy'); } catch (e) { $periodicidade.removeData('chosen'); }
            }
            $periodicidade.next('.chosen-container').remove();
            $periodicidade.removeClass('chosen-done').removeAttr('style').css('display','block');
            sincronizarDoFormulario();
        }
        function recalcularSaldoParcelas() {
            var negociado = br($('#total_geral_fin').val());
            var entrada = br($('#valor_entrada').val());
            var reforcos = br($('#valor_reforcos').val());
            var permuta = br($('#vlrPermuta').val());
            var saldo = negociado - entrada - reforcos - permuta;

            if (Math.abs(saldo) < 0.005) saldo = 0;
            $('#valor_saldo').val(fmt(saldo));
            $('#planoParcelas').val(fmt(saldo));
            $('#resumoParcelas').text('R$ '+fmt(saldo));

            var qtd = quantidadeParcelasManual === null ? Math.max(0, parseInt($('#qtd_parcelas').val(), 10) || 0) : quantidadeParcelasManual;
            $('#planoParcelaUnitario').text('R$ '+fmt(qtd ? saldo/qtd : 0));
            return saldo;
        }

        function sincronizarDoFormulario() {
            var entrada = br($('#valor_entrada').val()), reforco = br($('#valor_reforcos').val()), saldo = recalcularSaldoParcelas();
            var qtdReforcoDom = contar('.sectionFinReforco');
            var qtdParcelasDom = parseInt($('#qtd_parcelas').val(), 10) || contar('.sectionFin');
            var qtdReforco = quantidadeReforcosManual === null ? qtdReforcoDom : quantidadeReforcosManual;
            var qtdParcelas = saldo > 0 ? (quantidadeParcelasManual === null ? Math.max(1, qtdParcelasDom) : Math.max(1, quantidadeParcelasManual)) : 0;
            $('#planoEntrada').val(fmt(entrada)); $('#planoEntradaTotal').text('R$ '+fmt(entrada));
            $('#planoReforco').val(fmt(reforco));
            if ($('#planoReforcoQtd').val() === '' || quantidadeReforcosManual === null) $('#planoReforcoQtd').val(qtdReforco);
            $('#planoReforcoUnitario').text('R$ '+fmt(qtdReforco ? reforco/qtdReforco : 0));
            $('#planoParcelas').val(fmt(saldo)); if ($('#planoParcelasQtd').val() === '' || quantidadeParcelasManual === null) $('#planoParcelasQtd').val(qtdParcelas); $('#planoParcelaUnitario').text('R$ '+fmt(qtdParcelas ? saldo/qtdParcelas : 0));
            var qtdEntrada = entrada > 0 ? 1 : 0;
            $('#planoEntradaQtd').val(qtdEntrada);
            $('#badgeEntrada').text(qtdEntrada+' parcela'+(qtdEntrada === 1 ? '' : 's'));
            var $entradaLinha = $('#sectionFinEntrada .sectionFinEntrada').first();
            if (qtdEntrada === 0) {
                $entradaLinha.hide().find('input[name="valorDpl[]"]').val(0);
            } else {
                $entradaLinha.show();
            }
            $('#badgeReforco').text(qtdReforco+' parcela'+(qtdReforco>1?'s':'')); $('#badgeParcelas').text(qtdParcelas+' parcela'+(qtdParcelas>1?'s':''));
            if (dataEntradaManual === null) $('#planoEntradaVencimento').val($('#vencimentoEntrada').val() || $('#dtEmissao').val());
            if (dataReforcoManual === null) $('#planoReforcoVencimento').val($('#vencimentoReforco').val() || $('#primeiroVencimento').val());
            if (dataParcelasManual === null) $('#planoParcelasVencimento').val($('#primeiroVencimento').val());
            $('#planoEntradaDpl').val($('#dplEntrada').val() || '');
            $('#resumoEntrada').text('R$ '+fmt(entrada)); $('#resumoReforco').text('R$ '+fmt(reforco)); $('#resumoParcelas').text('R$ '+fmt(saldo));
        }
        function preencherLinhaEntrada() {
            var valorEntrada = br($('#planoEntrada').val());
            var $linha = $('#sectionFinEntrada .sectionFinEntrada').first();
            var cub = br($('#vlr_cub').val()) || br($('#cub_cotacao').val());
            var moeda = br($('#moeda_cotacao').val());
            if (!$linha.length) return;
            if (valorEntrada <= 0) {
                $linha.hide();
                $linha.find('input[name="valorDpl[]"]').val(0);
                $linha.find('input[name="valor_em_cub[]"],input[name="valor_em_moeda[]"]').val('');
                return;
            }
            $linha.show();
            $linha.find('input[name="vencimento[]"]').val($('#planoEntradaVencimento').val() || $('#dtEmissao').val());
            $linha.find('input[name="dpl[]"]').val($('#planoEntradaDpl').val() || (($('#nrNota').val() || '') + '/E1'));
            $linha.find('input[name="valorDpl[]"]').val(valorEntrada.toFixed(2));
            $linha.find('input[name="valor_em_cub[]"]').val(cub ? (valorEntrada / cub).toFixed(4) : '');
            $linha.find('input[name="valor_em_moeda[]"]').val(moeda ? (valorEntrada / moeda).toFixed(4) : '');
        }
        function sincronizarParaFormulario() {
            $('#valor_entrada').val($('#planoEntrada').val()).trigger('change'); $('#valor_reforcos').val($('#planoReforco').val()).trigger('change');
            preencherLinhaEntrada();
            recalcularSaldoParcelas();
            $('#primeiroVencimento').val($('#planoParcelasVencimento').val()).trigger('change');
            if ($('#vencimentoEntrada').length) $('#vencimentoEntrada').val($('#planoEntradaVencimento').val());
            if ($('#vencimentoReforco').length) $('#vencimentoReforco').val($('#planoReforcoVencimento').val());
        }
        montarPlano();
        $(document).on('input change', '#total_geral_fin,#valor_entrada,#valor_reforcos,#vlrPermuta,#qtd_parcelas,#primeiroVencimento,.sectionFin input,.sectionFinEntrada input,.sectionFinReforco input', sincronizarDoFormulario);
        $(document).on('input change', '#planoReforcoQtd', function () {
            quantidadeReforcosManual = Math.max(0, parseInt($(this).val(), 10) || 0);
            var total = br($('#planoReforco').val());
            $('#badgeReforco').text(quantidadeReforcosManual+' parcela'+(quantidadeReforcosManual === 1 ? '' : 's'));
            $('#planoReforcoUnitario').text('R$ '+fmt(quantidadeReforcosManual ? total/quantidadeReforcosManual : 0));
        });
        $(document).on('input change', '#planoParcelasQtd', function () {
            var saldo = recalcularSaldoParcelas();
            quantidadeParcelasManual = saldo > 0 ? Math.max(1, parseInt($(this).val(), 10) || 1) : 0;
            $(this).val(quantidadeParcelasManual);
            $('#badgeParcelas').text(quantidadeParcelasManual+' parcela'+(quantidadeParcelasManual === 1 ? '' : 's'));
            $('#planoParcelaUnitario').text('R$ '+fmt(quantidadeParcelasManual ? saldo/quantidadeParcelasManual : 0));
        });
        $(document).on('input change', '#planoEntrada', function () {
            var valorEntrada = br($(this).val());
            var qtdEntrada = valorEntrada > 0 ? 1 : 0;
            $('#planoEntradaQtd').val(qtdEntrada);
            $('#badgeEntrada').text(qtdEntrada+' parcela'+(qtdEntrada === 1 ? '' : 's'));
            var $linhaEntrada = $('#sectionFinEntrada .sectionFinEntrada').first();
            if (qtdEntrada === 0) {
                $linhaEntrada.hide().find('input[name="valorDpl[]"]').val(0);
            } else {
                $linhaEntrada.show();
            }
            sincronizarParaFormulario();
        });
        $(document).on('input change', '#planoReforco,#planoReforcoPeriodicidade', sincronizarParaFormulario);
        $(document).on('change input', '#planoEntradaVencimento', function(){ dataEntradaManual = $(this).val(); $('#vencimentoEntrada').val(dataEntradaManual); });
        $(document).on('change input', '#planoReforcoVencimento', function(){ dataReforcoManual = $(this).val(); $('#vencimentoReforco').val(dataReforcoManual); });
        $(document).on('change input', '#planoParcelasVencimento', function(){ dataParcelasManual = $(this).val(); $('#primeiroVencimento').val(dataParcelasManual); });
        $(document).on('click', '#btnGerarPlanoFinal', function () {
            sincronizarParaFormulario();
            var saldoPlano = recalcularSaldoParcelas();
            quantidadeParcelasManual = saldoPlano > 0 ? Math.max(1, parseInt($('#planoParcelasQtd').val(), 10) || 1) : 0;
            $('#planoParcelasQtd').val(quantidadeParcelasManual);
            $('#badgeParcelas').text(quantidadeParcelasManual+' parcela'+(quantidadeParcelasManual === 1 ? '' : 's'));
            $('#qtd_parcelas').val(quantidadeParcelasManual);
            recalcularSaldoParcelas();
            distribuirReforcos();
            preencherLinhaEntrada();
            if (br($('#planoEntrada').val()) > 0) { $('#sectionFinEntrada .sectionFinEntrada').show(); $('#collapseEntrada').collapse('show'); } else { $('#sectionFinEntrada .sectionFinEntrada').hide().find('input[name="valorDpl[]"]').val(0); $('#collapseEntrada').collapse('hide'); }
            $('#collapseReforco').collapse('show');
            if (quantidadeParcelasManual > 0) { $('#collapseParcelas').collapse('show'); } else { $('#sectionFin .sectionFin').hide().find('input[name="valorDpl[]"]').val(0); $('#collapseParcelas').collapse('hide'); }
            var reforcosGerados = 0;
            $('#sectionFinReforco .sectionFinReforco').each(function () {
                if (Math.abs(br($(this).find('input[name="valorDpl[]"]').val())) >= 0.005) reforcosGerados++;
            });
            if (reforcosGerados !== quantidadeReforcosManual) {
                Swal({title:'Não foi possível gerar os reforços',type:'error',html:'Esperado: '+quantidadeReforcosManual+' reforços. Gerado: '+reforcosGerados+'.'});
                return;
            }
            gerarParcelasNormais();
            var quantidadeGerada = 0;
            $('#sectionFin .sectionFin').each(function () {
                if (Math.abs(br($(this).find('input[name="valorDpl[]"]').val())) >= 0.005) quantidadeGerada++;
            });
            if (quantidadeGerada !== quantidadeParcelasManual) {
                Swal({title:'Não foi possível gerar as parcelas',type:'error',html:'Esperado: '+quantidadeParcelasManual+' parcelas. Gerado: '+quantidadeGerada+'.'});
                return;
            }
            Swal({title:'Plano financeiro atualizado',type:'success',html:'Entrada, '+reforcosGerados+' reforços e '+quantidadeGerada+' parcelas normais foram gerados para conferência.',timer:1600});
            window.setTimeout(sincronizarDoFormulario, 150);
        });
        $(document).on('click', '.addsectionFin,.removeFin,.addsectionFinEntrada,.removeFinEntrada,.addsectionFinReforco,.removeFinReforco', function(){window.setTimeout(sincronizarDoFormulario,120);});
    });
});

(function (boot) {
    if (window.jQuery) boot(window.jQuery);
    else document.addEventListener('DOMContentLoaded', function(){ if (window.jQuery) boot(window.jQuery); });
})(function ($) {
    $(function () {
        if (!$('#resumoPermutaInput').length) return;
        var lock = false;
        function brCard(v){v=String(v||'0').replace(/[^0-9,.-]/g,'');if(v.indexOf(',')>=0)v=v.replace(/\./g,'').replace(',','.');return parseFloat(v)||0;}
        function fmtCard(v){return Number(v||0).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});}
        function atualizarConferencia(){
            var negociado=brCard($('#total_geral_fin').val()),permuta=brCard($('#resumoPermutaInput').val()),entrada=brCard($('#resumoEntradaInput').val()),reforco=brCard($('#resumoReforcoInput').val()),parcelas=brCard($('#resumoParcelasInput').val());
            var composto=permuta+entrada+reforco+parcelas,dif=negociado-composto;
            if(Math.abs(dif)<0.005)dif=0;
            $('#financeiroCompostoTexto').text('R$ '+fmtCard(composto)+' de R$ '+fmtCard(negociado));
            $('#financeiroDiferencaTexto').text('Diferença R$ '+fmtCard(dif));
            $('#financeiroConferenciaComposicao').toggleClass('erro',Math.abs(dif)>=0.01);
        }
        function cardsParaFormulario(origem){
            if(lock)return;lock=true;
            $('#valor_saldo').val($('#resumoParcelasInput').val());
            $('#planoParcelas').val($('#resumoParcelasInput').val());
            $('#vlrPermuta').val($('#resumoPermutaInput').val()).trigger('change');
            $('#valor_entrada').val($('#resumoEntradaInput').val()).trigger('change');
            $('#valor_reforcos').val($('#resumoReforcoInput').val()).trigger('change');
            $('#planoEntrada').val($('#resumoEntradaInput').val()).trigger('change');
            $('#planoReforco').val($('#resumoReforcoInput').val()).trigger('change');
            $('#resumoEntrada').text('R$ '+fmtCard(brCard($('#resumoEntradaInput').val())));
            $('#resumoReforco').text('R$ '+fmtCard(brCard($('#resumoReforcoInput').val())));
            $('#resumoParcelas').text('R$ '+fmtCard(brCard($('#resumoParcelasInput').val())));
            atualizarConferencia();lock=false;
        }
        function formularioParaCards(){
            if(lock)return;lock=true;
            $('#resumoPermutaInput').val(fmtCard(brCard($('#vlrPermuta').val())));
            $('#resumoEntradaInput').val(fmtCard(brCard($('#valor_entrada').val())));
            $('#resumoReforcoInput').val(fmtCard(brCard($('#valor_reforcos').val())));
            $('#resumoParcelasInput').val(fmtCard(brCard($('#valor_saldo').val())));
            atualizarConferencia();lock=false;
        }
        $(document).on('input change','#resumoPermutaInput,#resumoEntradaInput,#resumoReforcoInput,#resumoParcelasInput',function(){cardsParaFormulario(this.id==='resumoParcelasInput'?'parcelas':'outro');});
        $(document).on('blur','#resumoPermutaInput,#resumoEntradaInput,#resumoReforcoInput,#resumoParcelasInput',function(){$(this).val(fmtCard(brCard($(this).val())));cardsParaFormulario();});
        $(document).on('input change','#vlrPermuta,#valor_entrada,#valor_reforcos,#valor_saldo',formularioParaCards);
        $(document).on('submit','#cadastro-gravaFinanceiroApto',function(e){var d=brCard($('#total_geral_fin').val())-(brCard($('#resumoPermutaInput').val())+brCard($('#resumoEntradaInput').val())+brCard($('#resumoReforcoInput').val())+brCard($('#resumoParcelasInput').val()));if(Math.abs(d)>=0.01){e.preventDefault();e.stopImmediatePropagation();Swal({title:'Composição divergente',type:'error',html:'A diferença precisa ser R$ 0,00 antes de confirmar.'});return false;}});
        formularioParaCards();
    });
});
