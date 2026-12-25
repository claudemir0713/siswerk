(function iniciarFinanceiroQuandoJQueryEstiverPronto(tentativa) {
    tentativa = tentativa || 0;

    if (!window.jQuery || !window.jQuery.ajax) {
        if (tentativa < 400) {
            window.setTimeout(function () {
                iniciarFinanceiroQuandoJQueryEstiverPronto(tentativa + 1);
            }, 25);
            return;
        }

        console.error('Financeiro nao foi inicializado porque o jQuery nao esta disponivel.');
        return;
    }

    (function ($) {
$(document).ready(function () {
    $(document).find('select').chosen();
    function colocaChosen(){
        $(document).find('select').chosen();
    }


    // ---- Estilo simples para destacar campos ----
    /* adicione no seu CSS global
    .is-invalid { border: 1px solid #e74c3c !important; background: #fff6f6; }
    */

    // ---- Funções auxiliares ----
    const isEmptyValue = (v) => {
        if (v === null || v === undefined) return true;
        if (Array.isArray(v)) return v.length === 0;
        if (typeof v === 'string') return v.trim() === '';
        return false;
    };

    const getVal = ($el) => {
        if (!$el.length) return '';
        const type = ($el.attr('type') || '').toLowerCase();
        if (type === 'checkbox') return $el.is(':checked') ? '1' : '';
        if (type === 'radio') {
            const name = $el.attr('name');
            const $checked = $(`input[name="${name}"]:checked`);
            return $checked.length ? $checked.val() : '';
        }
        return $el.val();
    };

    // Marca / desmarca erros visualmente
    const markInvalid = (ids) => {
        ids.forEach(id => $(`#${id}`).addClass('is-invalid'));
        if (ids.length) $(`#${ids[0]}`).focus();
        };
        const clearInvalid = (ids) => {
        ids.forEach(id => $(`#${id}`).removeClass('is-invalid'));
    };

    /********************calculaJuros******************************************************************************/
        function calculaJuros(capital,taxaJuros,tempoAplicacao){
            //Com as variáveis criadas e definidas, tá na hora da gente definer o montante, usando as variáveis acima
            let montante = capital * Math.pow((1 + (taxaJuros/100)), tempoAplicacao);
            let Fv = montante.toString(); //Converte o total para string
            return Fv

        }

        function taxaEqui(taxa,novoPeriodo,atualPeriodo){
            // taxa equivalente = (1 + taxa de juros)período da taxa equivalente/período da taxa atual
            let equivalente = ((Math.pow((1+(taxa/100)),(novoPeriodo/atualPeriodo))-1)*100);
            return equivalente
        }
    /*************************click na tabela financeiro******************************************/
        $(document).on('click','.atualizaFinanceiro',function(){
            let N = $(this).attr('N')

            let route = '/financeiro/consultaTitulo';
            let dados = {
                N : N
            }
            $.ajax({
                data : dados,
                type : 'POST',
                dataType : 'JSON',
                semSalvando : true,   // só consulta o título para abrir o modal: não é gravação
                url : url+route,
                success: function(val){
                    /*********Autorização digital de pagamento (título de nota de compra do Suprimentos)*/
                        (function(){
                            let ad = val.autorizacao_digital; $('#mAutDigital').remove();
                            if(!ad){ return; }
                            let cores = {APROVADA:['#effbf3','#15803d','Aprovado digitalmente'],PENDENTE:['#fff7ea','#b45309',ad.via==='PAPEL'?'Autorização impressa: aguardando a folha assinada pelo diretor':'Aguardando a autorização do diretor'],VENCIDA:['#fff1f1','#b91c1c','O pedido de autorização venceu'],RECUSADA:['#fff1f1','#b91c1c','Autorização recusada pelo diretor'],CANCELADA:['#f3f4f6','#5b6b80','Pedido de autorização cancelado'],SEM:['#f3f4f6','#5b6b80','Nota ainda não enviada para autorização digital']};
                            let c = cores[ad.situacao] || cores.SEM, txt = c[2];
                            if(ad.situacao==='APROVADA' && ad.via==='PAPEL'){ txt = 'Autorizado por impressão (assinado em papel)'; }
                            if(ad.situacao==='APROVADA'){ txt += ' por '+(ad.por||'')+' em '+String(ad.em||'').replace(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2}).*$/,'$3/$2/$1 $4')+' · código '+(ad.codigo||''); }
                            if(val.autorizacao_exigida && ad.situacao!=='APROVADA'){ txt += ' — pagamento BLOQUEADO até a aprovação'; }
                            $('#modalEditaFinanceiro .modal-body').first().prepend('<div id="mAutDigital" style="margin:0 0 10px;padding:8px 12px;border-radius:8px;border:1px solid '+c[1]+';background:'+c[0]+';color:'+c[1]+';font-weight:700;font-size:12px"><i class="fas fa-file-signature"></i> NF '+ad.nota+': '+txt+'</div>');
                        })();
                    /*********Calculo juros e multas************************************************/
                        let novoPeriodo = 1
                        let atualPeriodo = 30;

                        let taxaJuros = taxaEqui(val.taxaJuros,novoPeriodo,atualPeriodo)
                        let tempoAplicacao = val.diasAtraso
                        let fv          = '0';
                        let multa       = '0';
                        let juros       = '0';
                        let multa_juros = '0';
                        let Tmulta      = '0';
                        let TmultaJuros = '0';
                        let Tcub        = '0';
                        let Valor       = val.Valor;
                        let ValorPagto  = val.ValorPagto;
                        let vlr_cub     = val.vlr_cub
                        let valor_em_cub= val.valor_em_cub
                        // Memória de cálculo e CUB: títulos com saldo em CUB abrem a baixa já em modo CUB
                        window.schmittTituloCub={valor:Math.abs(Number(val.Valor||0)),cub:Math.abs(Number(valor_em_cub||0)),cotacao:Number(vlr_cub||0),dataCadastro:val.DataCom};
                        $('#mUsarBaixaCub').prop('checked',Number(valor_em_cub)>0).trigger('change');

                        if(Valor<0){Valor = Valor*-1}
                        if(ValorPagto<0){ValorPagto = ValorPagto*-1}


                        let capital = (Valor - ValorPagto)? Valor - ValorPagto : 0;

                        if(capital!=0 && tempoAplicacao>0){
                            fv = calculaJuros(capital,taxaJuros,tempoAplicacao)
                            juros =  fv - Valor
                            multa = Valor * (val.Multa/100)
                            multa_juros = multa+juros
                            Tmulta = multa
                        }
                        Tmulta      = multa + Valor
                        fv          = juros + Valor
                        TmultaJuros = multa_juros + Valor
                        Tcub        = valor_em_cub * vlr_cub

                        Tmulta      = formCurrency.format(Tmulta).replaceAll('R$','')
                        fv          = formCurrency.format(fv).replaceAll('R$','')
                        juros       = formCurrency.format(juros).replaceAll('R$','')
                        multa       = formCurrency.format(multa).replaceAll('R$','')
                        multa_juros = formCurrency.format(multa_juros).replaceAll('R$','')
                        TmultaJuros = formCurrency.format(TmultaJuros).replaceAll('R$','')
                        Tcub        = formCurrency.format(Tcub).replaceAll('R$','')

                        $(document).find('.mMulta').html(multa)
                        $(document).find('.mJuros').html(juros)
                        $(document).find('.mMulta_Juros').html(multa_juros)

                        $(document).find('.mTMulta').html(Tmulta)
                        $(document).find('.mTJuros').html(fv)
                        $(document).find('.mTMultaJuros').html(TmultaJuros)
                        $(document).find('.mTCub').html(Tcub)
                    /*********************************************************************************/
                    /****************verificando se a data de fechamento é menor que a baixa**********/
                        let DataFechamento
                        let DtPgto
                        let status
                        DataFechamento = (val.DataFechamento)? val.DataFechamento : '1900-01-01'
                        DataFechamento = new Date(DataFechamento)
                        if(val.DataPagto){
                            DtPgto  = new Date(val.DataPagto)
                        }else{
                            DtPgto =  new Date(today)
                        }
                        DataFechamento >= DtPgto ? status = true : status = false

                        $(document).find('#mSalvar').attr('disabled',status);

                    /*********************************************************************************/
                    $(document).find('#mTipo').val(val.Tipo);
                    $(document).find('#mNF').val(val.NF);
                    $(document).find('#mN').val(val.N);
                    $(document).find('#mCodSerie').val(val.CodSerie);
                    $(document).find('#mFornecedor').val(val.Fornecedor).change();
                    $(document).find('#mDesp').val(val.Desp).change();
                    $(document).find('#mCodCa').val(val.CodCa).change();
                    $(document).find('#mObs').val(val.Obs);

                    $(document).find('#mValor').val(formCurrency.format(Valor).replaceAll('R$',''));

                    $(document).find('#mLanc').val(val.Lanc).change();
                    $(document).find('#mBoleto').val(val.Boleto).change();
                    $(document).find('#mDataCom').val(val.DataCom);
                    $(document).find('#mDataVenc').val(val.DataVenc);
                    $(document).find('#mDpl').val(val.Dpl);
                    $(document).find('#mDataPagto').val(val.DataPagto);
                    $(document).find('#mDataConc').val(val.DataConc);
                    $(document).find('#mDataFechamento').val(val.DataFechamento);

                    if(val.DataConc){
                        $('#mConciliado').attr("checked", true)
                        // $("#mDataConc").show()
                    }else{
                        $('#mConciliado').attr("checked", false)
                        // $("#mDataConc").hide()
                    }

                    $(document).find('#mValorPagtoConf').val(ValorPagto)
                    ValorPagto = formCurrency.format(ValorPagto).replaceAll('R$','');
                    $(document).find('#mValorPagto').val(ValorPagto);
                    $(document).find('#mDoc').val((val.Doc!='Em Aberto')?val.Doc:'');
                    $(document).find('#mCodBancoMov').val(val.CodBancoMov).change();

                    $('select').trigger("chosen:updated");

                    // botão de estorno só aparece quando o título possui baixa
                    $('#mEstornar').toggle(!!(val.CodBancoMov || Number(val.ValorPagto)));

                    $(document).find('#Tipo').val()
                    $('#modalEditaFinanceiro').modal('toggle');
                    $('#modalEditaFinanceiro').modal('show');
                }
            })
        })
    /**********************estorno da baixa*********************************************/
        $(document).on('click','#mEstornar',function(){
            let N = $('#mN').val();
            Swal.fire({
                title: 'Estornar baixa?',
                html: 'Serão limpos: data de pagamento, valor pago, banco e conciliação. O valor do título não será alterado.',
                type: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Estornar',
                cancelButtonText: 'Cancelar'
            }).then((r) => {
                if(!r.value) return;
                $.ajax({
                    data : {N:N},
                    type : 'POST',
                    dataType : 'JSON',
                    url : url+'/financeiro/estorna',
                    success: function(result){
                        $('#modalEditaFinanceiro').modal('hide');
                        Swal.fire({title:result.title,type:result.type,html:result.html,timer:result.timer}).then(() => { fluxoAtualizar(); });
                    },
                    error:function(x){
                        let r = x.responseJSON||{};
                        Swal.fire({title:r.title||'Estorno não realizado',type:'error',html:r.html||r.message||'Não foi possível estornar.'});
                    }
                });
            });
        })

    /**********************mValorPagto**************************************************/
        $(document).on('click','.atmValorPagto',function(){
            let valor = $(this).html();
            valor = valor.replace(/[^0-9.,]/g, '');
            $(document).find('#mValorPagto').val(valor);
        })

    /**********************mDataPagto**************************************************/
        $(document).on('blur','#mDataPagto',function(){
            let DataPagto = new Date($(this).val())
            let status = $(document).find('#mSalvar').is(':disabled');
            let DataFechamento = new Date($(document).find('#mDataFechamento').val());
            // let ValorPagtoConf = $(document).find('#mValorPagtoConf').val()
            status=false
            if(status==false){
                if(DataFechamento>=DataPagto){
                    status = true;
                    Swal({
                        title: 'Período já encerrado!',
                        type: 'error',
                        text: 'Não é permitido baixar, reabra o período primeiro',
                        // timer:2000
                    })
                }
            }
            $(document).find('#mSalvar').attr('disabled',status);
        })

    /*************************verifica o valor da baixa****************************/
        $(document).on('change','#mValorPagto',function(){
            if($('#mBaixaCub').val()==='S'){ schmittRecalculaCub(); return; }
            let ValorPagto      = $(document).find('#mValorPagto').val()
            let mTipo           = $(document).find('#mTipo').val()
            let Valor           = $(document).find('#mValor').val()
            Valor       = parseFloat(Valor.replaceAll('.','').replaceAll(',','.'))
            ValorPagto  = parseFloat(ValorPagto.replaceAll('.','').replaceAll(',','.'))
            $(document).find('#mNovaParcela').val('N');

            // a pergunta sobre a diferença é feita ao clicar em Salvar (ver #mSalvar)
        })

    /*************************Enter avança para o próximo campo no modal de baixa*****/
        $(document).on('keydown','#modalEditaFinanceiro input',function(e){
            if(e.key!=='Enter' || e.shiftKey || e.ctrlKey || e.altKey) return;
            let $atual = $(this);
            if($atual.closest('.chosen-container').length || $atual.is('[type=hidden],[type=checkbox],[type=submit],[type=button]')) return;
            e.preventDefault();
            // dispara o change (ex.: valor da baixa) antes de sair do campo
            $atual.trigger('change');
            setTimeout(function(){
                if($('.swal2-container').length && $('.swal2-container').is(':visible')) return; // aviso aberto: não avança
                let campos = $('#modalEditaFinanceiro').find('input,select,textarea,#mSalvar').filter(function(){
                    let $t = $(this);
                    if($t.closest('.chosen-container').length) return false;
                    if($t.is('[type=hidden],[type=checkbox],[readonly],:disabled')) return false;
                    if($t.is('select')) return $t.next('.chosen-container').is(':visible') || $t.is(':visible');
                    return $t.is(':visible');
                });
                let prox = campos.eq(campos.index($atual)+1);
                if(!prox.length) return;
                if(prox.is('select') && prox.next('.chosen-container').length){
                    prox.trigger('chosen:activate');
                }else{
                    prox.focus();
                    if(prox.is('input[type=text],input[type=number]')) prox.select();
                }
            },0);
        });

    /*************************Baixa Fluxo******************************************/
        $(document).on('click','#mSalvar',function(event){
            var $btn=$(document).find('#mSalvar');
            var cubAtivo=$('#mUsarBaixaCub').is(':checked') || $('#mBaixaCub').val()==='S';
            if(cubAtivo && !$btn.data('schmittCubConfirmado')){
                event.preventDefault();event.stopImmediatePropagation();
                $('#mBaixaCub').val('S');schmittRecalculaCub();
                var pago=parseBRNumber($('#mValorPagto').val()),cot=parseBRNumber($('#mCubValor').val()),orig=parseBRNumber($('#mCubOriginalCard').text().replace('CUB','')),baix=parseBRNumber($('#mCubBaixadoCard').text().replace('CUB','')),saldo=parseBRNumber($('#mCubSaldoCard').text().replace('CUB',''));
                if(!pago){Swal({title:'Informe o valor da baixa',type:'warning'});return false;}
                if(!$('#mCodBancoMov').val()){Swal({title:'Selecione o banco',type:'warning'});return false;}
                var descontoReais=saldo*cot;
                var html='<div style="text-align:left;line-height:1.65"><div><b>Valor recebido:</b> R$ '+schmittCubFmt(pago,2)+'</div><div><b>Referência:</b> '+String($('#mCubMes').val()).padStart(2,'0')+'/'+$('#mCubAno').val()+'</div><div><b>Cotação:</b> R$ '+schmittCubFmt(cot,4)+'</div><div><b>CUB original:</b> '+schmittCubFmt(orig,6)+'</div><div><b>CUB liquidado:</b> '+schmittCubFmt(baix,6)+'</div><div><b>Diferença:</b> '+schmittCubFmt(saldo,6)+' CUB (R$ '+schmittCubFmt(descontoReais,2)+')</div><hr><label style="display:block;margin:8px 0"><input type="radio" name="schmittCubTratamento" value="saldo" checked> <b>Gerar nova parcela</b> com o saldo em CUB</label><label style="display:block;margin:8px 0"><input type="radio" name="schmittCubTratamento" value="desconto"> <b>Lançar a diferença como desconto</b> e quitar o título</label></div>';
                Swal({title:'Confirmar baixa em CUB?',html:html,type:'question',showCancelButton:true,confirmButtonColor:'#28a745',cancelButtonColor:'#dc3545',confirmButtonText:'Confirmar baixa',cancelButtonText:'Voltar e corrigir',preConfirm:function(){var escolha=$('input[name="schmittCubTratamento"]:checked').val();if(!escolha){Swal.showValidationMessage('Selecione como tratar a diferença.');return false;}return escolha;}}).then(function(result){if(result.value){$('#mCubTratamento').val(result.value);$btn.data('schmittCubConfirmado',true).trigger('click');}});
                return false;
            }
            $btn.removeData('schmittCubConfirmado');
            // Baixa normal com valor menor que o título: pergunta como tratar a diferença ao gravar
            var difOk=$btn.data('schmittDifConfirmado'); $btn.removeData('schmittDifConfirmado');
            if(!cubAtivo && !difOk && $('#mCodBancoMov').val()){
                var vTit=parseBRNumber($('#mValor').val()), vPag=parseBRNumber($('#mValorPagto').val());
                if(vPag>0 && vPag<vTit-0.004){
                    event.preventDefault();event.stopImmediatePropagation();
                    var fmtR=function(n){return 'R$ '+Number(n).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});};
                    var htmlDif='<div class="sch-dif"><div><span>Valor do título</span><b>'+fmtR(vTit)+'</b></div><div><span>Valor da baixa</span><b>'+fmtR(vPag)+'</b></div><div class="sch-dif-saldo"><span>Diferença</span><b>'+fmtR(vTit-vPag)+'</b></div></div>'
                        +'<p class="sch-dif-pergunta">Como deseja tratar a diferença?</p>'
                        +'<div class="sch-dif-acoes">'
                        +'<button type="button" class="btn btn-success sch-dif-op" data-op="parcela"><i class="fas fa-plus-circle"></i> Gerar nova parcela com o saldo</button>'
                        +'<button type="button" class="btn btn-warning sch-dif-op" data-op="desconto"><i class="fas fa-percent"></i> Baixar com desconto</button>'
                        +'<button type="button" class="btn btn-secondary sch-dif-op" data-op="voltar"><i class="fas fa-undo"></i> Voltar e corrigir</button>'
                        +'</div>';
                    // SweetAlert 7: Swal.close() não resolve a promessa, então a ação é feita direto no clique.
                    Swal.fire({title:'Valor da baixa menor que o título',html:htmlDif,type:'warning',showConfirmButton:false,showCancelButton:false,allowOutsideClick:false,
                        onOpen:function(){
                            $('.sch-dif-op').off('click').on('click',function(){
                                var op=$(this).data('op');
                                Swal.close();
                                if(op==='parcela' || op==='desconto'){
                                    $('#mNovaParcela').val(op==='parcela'?'S':'N');
                                    setTimeout(function(){ $btn.data('schmittDifConfirmado',true).trigger('click'); },50);
                                }
                            });
                        }
                    });
                    return false;
                }
            }
            $(document).find('#mSalvar').attr('disabled',true);

            let N               = $(document).find('#mN').val()
            let Fornecedor      = $(document).find('#mFornecedor').val()
            let Desp            = $(document).find('#mDesp').val()
            let CodCa           = $(document).find('#mCodCa').val()
            let Obs             = $(document).find('#mObs').val()
            let Dpl             = $(document).find('#mDpl').val()
            let Doc             = $(document).find('#mDoc').val()
            let Valor           = $(document).find('#mValor').val()
            let ValorVenc       = $(document).find('#mValor').val()
            let DataCom         = $(document).find('#mDataCom').val()
            let DataVenc        = $(document).find('#mDataVenc').val()
            let DataVencBaixa   = $(document).find('#mDataVenc').val()
            let DataPagto       = $(document).find('#mDataPagto').val()
            let ValorPagto      = $(document).find('#mValorPagto').val()
            let CodBancoMov     = $(document).find('#mCodBancoMov').val()
            let NovaParcela     = $(document).find('#mNovaParcela').val();
            let Lanc            = $(document).find('#mLanc').val();
            let Tipo            = $(document).find('#mTipo').val();
            let Boleto          = $(document).find('#mBoleto').val();

            let DataConc        = null;
            if ($(document).find('#mConciliado').is(':checked')) {
                DataConc = DataPagto
            }


            Valor       = parseFloat(Valor.replaceAll('.','').replaceAll(',','.'))
            ValorVenc   = parseFloat(ValorVenc.replaceAll('.','').replaceAll(',','.'))
            ValorPagto  = parseFloat(ValorPagto.replaceAll('.','').replaceAll(',','.'))

            let chequePre = $(document).find('#mCodBancoMov option:selected').attr('chp');
            if(chequePre==-1 && Tipo=="CRÉDITO"){
                $('#modalEditaFinanceiro').modal('hide');
                $(document).find('#mchN').val(N);
                $(document).find('#mchFornecedor').val(Fornecedor);
                $(document).find('#mchDesp').val(Desp);
                $(document).find('#mchCodCa').val(CodCa);
                $(document).find('#mchObs').val(Obs);
                $(document).find('#mchDpl').val(Dpl);
                $(document).find('#mchDoc').val(Doc);
                $(document).find('#mchValor').val(Valor);
                $(document).find('#mchValor1').val(formCurrency.format(Valor));
                $(document).find('#mchDataCom').val(DataCom);
                $(document).find('#mchDataVenc').val(DataVenc);
                $(document).find('#mchDataVenc').val(DataVencBaixa);
                $(document).find('#mchDataPagto').val(DataPagto);
                $(document).find('#mchValorPagto1').val(formCurrency.format(ValorPagto));
                $(document).find('#mchValorPagto').val(ValorPagto);
                $(document).find('#ValorVenc').val(ValorPagto);
                $(document).find('#mchCodBancoMov').val(CodBancoMov);
                $(document).find('#mchCodBanco').val(CodBancoMov);
                $(document).find('#mchDataConc').val(DataConc);
                $(document).find('#mchNovaParcela').val(NovaParcela);
                $(document).find('#mchLanc').val(Lanc);
                $(document).find('#mchTipo').val(Tipo);
                $(document).find('#mchBoleto').val(Boleto);
                $(document).find('#mchSaldo').val(ValorPagto)
                $(document).find('#mchSaldo1').val(formCurrency.format(ValorPagto))

                if(NovaParcela=='S'){
                    $(document).find('#mchDiferenca').val(Valor-ValorPagto)
                }else{
                    $(document).find('#mchDiferenca').val(0)
                }

                $('#modalBaixaChequePre').modal('show');
                $(document).find('#Cedente').focus();
            }else if(chequePre==-1 && Tipo=="DÉBITO"){
                $('#modalEditaFinanceiro').modal('hide');

                $(document).find('#mchpN').val(N);
                $(document).find('#mchpFornecedor').val(Fornecedor);
                $(document).find('#mchpDesp').val(Desp);
                $(document).find('#mchpCodCa').val(CodCa);
                $(document).find('#mchpObs').val(Obs);
                $(document).find('#mchpDpl').val(Dpl);
                $(document).find('#mchpDoc').val(Doc);
                $(document).find('#mchpValor').val(Valor);
                $(document).find('#mchpValor1').val(formCurrency.format(Valor));
                $(document).find('#mchpDataCom').val(DataCom);
                $(document).find('#mchpDataVenc').val(DataVenc);
                $(document).find('#mchpDataVenc').val(DataVencBaixa);
                $(document).find('#mchpDataPagto').val(DataPagto);
                $(document).find('#mchpValorPagto1').val(formCurrency.format(ValorPagto));
                $(document).find('#mchpValorPagto').val(ValorPagto);
                $(document).find('#ValorVenc').val(ValorPagto);
                $(document).find('#mchpCodBancoMov').val(CodBancoMov);
                $(document).find('#mchpCodBanco').val(CodBancoMov);
                $(document).find('#mchpDataConc').val(DataConc);
                $(document).find('#mchpNovaParcela').val(NovaParcela);
                $(document).find('#mchpLanc').val(Lanc);
                $(document).find('#mchpTipo').val(Tipo);
                $(document).find('#mchpBoleto').val(Boleto);
                $(document).find('#mchpSaldo').val(ValorPagto)
                $(document).find('#mchpSaldo1').val(formCurrency.format(ValorPagto))

                if(NovaParcela=='S'){
                    $(document).find('#mchpDiferenca').val(Valor-ValorPagto)
                }else{
                    $(document).find('#mchpDiferenca').val(0)
                }


                $('#modalBaixaChequePrePgto').modal('show');
            }else{
                let dados ={
                    'N'             : N
                    ,'Fornecedor'   : Fornecedor
                    ,'Desp'         : Desp
                    ,'CodCa'        : CodCa
                    ,'Obs'          : Obs
                    ,'Dpl'          : Dpl
                    ,'Doc'          : Doc
                    ,'Valor'        : Valor
                    ,'ValorVenc'    : ValorVenc
                    ,'DataCom'      : DataCom
                    ,'DataVenc'     : DataVenc
                    ,'DataVencBaixa': DataVencBaixa
                    ,'DataPagto'    : DataPagto
                    ,'ValorPagto'   : (ValorPagto)  ? ValorPagto    : null
                    ,'CodBancoMov'  : (CodBancoMov) ? CodBancoMov   : null
                    ,'DataConc'     : (DataConc)    ? DataConc      : null
                    ,'NovaParcela'  : NovaParcela
                    ,'Lanc'         : Lanc
                    ,'Boleto'       : Boleto
                    ,'Tipo'         : Tipo
                    ,'Cedente'      : null
                    ,'CPFCedente'   : null
                    ,'BaixaCub'     : $('#mBaixaCub').val()
                    ,'CubAno'       : $('#mCubAno').val()
                    ,'CubMes'       : $('#mCubMes').val()
                    ,'CubValor'     : parseBRNumber($('#mCubValor').val())
                    ,'CubManual'    : $('#mCubManual').is(':checked')?'S':'N'
                    ,'CubMotivo'    : $('#mCubMotivo').val()
                    ,'CubTratamento': $('#mCubTratamento').val() || 'saldo'

                }
                $.ajax({
                    data : dados,
                    type : 'POST',
                    dataType : 'JSON',
                    url : url+'/financeiro/baixa',
                    success: function(result){
                        Swal.fire({
                            title   : result.title,
                            type    : result.type,
                            html    : result.html,
                            timer   : result.timer,
                        }).then(() => {
                                if(result.acao=="voltar"){
                                    $('#modalEditaFinanceiro').modal('hide');
                                    fluxoAtualizar();
                                }else if(result.acao=="atualizar"){
                    fluxoAtualizar({manterModais: true});   // grava e fica no modal: só atualiza a lista por trás, sem recarregar
                }else if(result.acao=="limpar"){
                                    $('.limpar').val('');
                                    $('select').trigger("chosen:updated");
                                }

                        });
                    },
                    error:function(x){
                        var r=x.responseJSON||{};
                        var msg=r.html||r.message||'Não foi possível realizar a baixa.';
                        if(r.errors){msg=$.map(r.errors,function(v){return v[0];}).join('<br>');}
                        Swal.fire({title:r.title||'Baixa não realizada',type:r.type||'error',html:msg});
                    },
                    complete:function(){
                        $(document).find('#mSalvar').attr('disabled',false);
                    }
                })
            }

        })

    /**************************click mbcSalvar salvar baixaCheque*************************/
        $(document).on('click','#mbcSalvar',function(){

            let N               = $(document).find('#mchN').val()
            let Fornecedor      = $(document).find('#mchFornecedor').val()
            let Desp            = $(document).find('#mchDesp').val()
            let CodCa           = $(document).find('#mchCodCa').val()
            let Obs             = $(document).find('#mchObs').val()
            let Doc             = $(document).find('#mchDoc').val()
            let DataVenc        = $(document).find('#mchDataVenc').val()
            let DataVencBaixa   = $(document).find('#mchDataPagto').val()
            let DataPagto       = $(document).find('#mchDataPagto').val()
            let DataCom         = $(document).find('#mchDataCom').val()
            let DataConc        = $(document).find('#mchDataConc').val()
            let CodBancoMov     = $(document).find('#mchCodBancoMov').val()
            let CodBancoCh      = $(document).find('#mchCodBanco').val()
            let NovaParcela     = $(document).find('#mchNovaParcela').val();
            let Lanc            = $(document).find('#mchLanc').val();
            let Tipo            = $(document).find('#mchTipo').val();
            let Boleto          = $(document).find('#mchBoleto').val();

            let Dpl         = [];
            $(document).find('input[name="mbcDpl[]"]').each(function(index){
                Dpl.push($(this).val());
            })

            let Valor            = [];
            $(document).find('input[name="mbcValor[]"]').each(function(index){
                Valor.push($(this).val());
            })

            let ValorVenc        = [];
            $(document).find('input[name="mbcValorVenc[]"]').each(function(index){
                ValorVenc.push($(this).val());
            })

            let VenctoCh         = [];
            $(document).find('input[name="mbcVenctoCh[]"]').each(function(index){
                VenctoCh.push($(this).val());
            })

            let ValorPagto       = [];
            $(document).find('input[name="mbcValorVenc[]"]').each(function(index){
                ValorPagto.push($(this).val());
            })

            let Cedente       = [];
            $(document).find('input[name="mbcCedente[]"]').each(function(index){
                Cedente.push($(this).val());
            })

            let CPFCedente       = [];
            $(document).find('input[name="mbcCPFCedente[]"]').each(function(index){
                CPFCedente.push($(this).val());
            })


            let dados ={
                'N'             : N
                ,'Fornecedor'   : Fornecedor
                ,'Desp'         : Desp
                ,'CodCa'        : CodCa
                ,'Obs'          : Obs
                ,'Dpl'          : Dpl
                ,'Doc'          : Doc
                ,'Valor'        : Valor
                ,'ValorVenc'    : ValorVenc
                ,'DataCom'      : DataCom
                ,'DataVenc'     : DataVenc
                ,'VenctoCh'     : (VenctoCh)  ? VenctoCh        : null
                ,'DataVencBaixa': DataVencBaixa
                ,'DataPagto'    : DataPagto
                ,'ValorPagto'   : (ValorPagto)  ? ValorPagto    : null
                ,'CodBancoMov'  : (CodBancoMov) ? CodBancoMov   : null
                ,'CodBancoCh'   : (CodBancoCh)  ? CodBancoCh    : null
                ,'DataConc'     : (DataConc)    ? DataConc      : null
                ,'NovaParcela'  : NovaParcela
                ,'Lanc'         : Lanc
                ,'Boleto'       : Boleto
                ,'Tipo'         : Tipo
                ,'Cedente'      : (Cedente)     ? Cedente       : null
                ,'CPFCedente'   : (CPFCedente)  ? CPFCedente    : null
            }

            $.ajax({
                data : dados,
                type : 'POST',
                dataType : 'JSON',
                url : url+'/financeiro/baixaComCheque',
                success: function(){
                    $('#modalBaixaChequePre').modal('hide');
                    fluxoAtualizar();
                },
                complete:function(){
                    // $(document).find('#mbcSalvar').attr('disabled',false);
                }
            })

        })

    /**************************click addCheque********************************************/
        $(document).on('click','.mbcAddCheque',function(){
            let seq = parseInt($(this).attr('seq'))+1;

            let novaParcela     = $(document).find('#mchNovaParcela').val()
            let valorDplTotal   = $(document).find('#mchValor').val()
            let valorPgtoTotal  = $(document).find('#mchValorPagto').val()
            let somaParcelas    = 0;
            let ValorTotal      = parseFloat($(document).find('#mchValorPagto').val())
            let Cedente         = $(document).find('#Cedente').val()
            let CPFCedente      = $(document).find('#CPFCedente').val()
            let Dpl             = $(document).find('#Dpl').val()
            let VenctoCh        = $(document).find('#VenctoCh').val()
            let ValorVenc       = parseFloat($(document).find('#ValorVenc').val())
            let Valor           = 0

            /********************calcula o desconto***************************************/
            let percRat         = (ValorVenc/ValorTotal)
            let valorDescontoTotal   = valorDplTotal - valorPgtoTotal
            if(novaParcela=='N' && (valorDplTotal!=valorPgtoTotal)){
                valorDesconto   = parseFloat((valorDescontoTotal * percRat).toFixed(2))
                Valor           = valorDesconto+ValorVenc
            }else{
                valorDesconto   = 0
                Valor           = ValorVenc
            }

            let linha = ''
            linha+='<tr>'
                linha+='<td align="center">'
                    linha+=Cedente
                    linha+='<input class="semBorda " type="hidden" id="mbcCedente'+seq+'" name="mbcCedente[]" value="'+Cedente+'">'
                linha+='</td>'
                linha+='<td align="center">'
                    linha+=CPFCedente
                    linha+='<input class="semBorda " type="hidden" id="mbcCPFCedente'+seq+'" name="mbcCPFCedente[]" value="'+CPFCedente+'">'
                linha+='</td>'
                linha+='<td align="center">'
                    linha+=Dpl
                    linha+='<input class="semBorda " type="hidden" id="mbcDpl'+seq+'" name="mbcDpl[]" value="'+Dpl+'">'
                linha+='</td>'
                linha+='<td align="center">'
                    linha+= (VenctoCh.split('-'))[2]+'/'+(VenctoCh.split('-'))[1]+'/'+(VenctoCh.split('-'))[0]
                    linha+='<input class="semBorda direita" type="hidden" id="mbcVenctoCh'+seq+'" name="mbcVenctoCh[]" value="'+VenctoCh+'">'
                linha+='</td>'
                linha+='<td align="right" colspan="0">'
                    linha+=formCurrency.format(ValorVenc)
                    linha+='<input class="semBorda direita maValorCheque" type="hidden" id="mbcValorVenc'+seq+'" name="mbcValorVenc[]" value="'+ValorVenc+'">'
                    linha+='<input class="semBorda direita " type="hidden" id="maValorChequeDesconto'+seq+'" name="maValorChequeDesconto[]" value="'+valorDesconto+'">'
                    linha+='<input class="semBorda direita " type="hidden" id="mbcValor'+seq+'" name="mbcValor[]" value="'+Valor+'">'
                linha+='</td>'
                linha+='<td align="center">'
                        linha+='<button class="btn btn-outline-danger btn-sm fonte-6 btn-blocked eliminaCheque" >'
                            linha+='<span class="fas fa-minus"></span>'
                        linha+='</button>'
                linha+='</td>'
            linha+='</tr>'
            $("#tabelaCheque tbody").before(linha);

            $('.maValorCheque').each(function(){
                somaParcelas = somaParcelas + parseFloat($(this).val());
            })
            let saldo = ValorTotal - somaParcelas;
            $(document).find('#mchSaldo1').val(formCurrency.format(saldo))
            $(document).find('#mchSaldo').val(saldo)
            $(document).find('.mchSomaCheques').html(formCurrency.format(somaParcelas))

            if(saldo<=1) {
                $(document).find('#mbcAddCheque').attr('disabled',true)
                $(document).find('#mbcSalvar').attr('disabled',false)
                $(document).find('#mbcSalvar').focus();
            }else{
                $(document).find('#mbcAddCheque').attr('disabled',false);
                $(document).find('#mbcSalvar').attr('disabled',true)
                $(document).find('#Cedente').focus();
            }
        })


    /**************************click mbChpSalvar salvar baixaChequePré********************/
        $(document).on('click','#mbChpSalvar',function(){
            let N               = $(document).find('#mchpN').val()
            let DataVencBaixa   = $(document).find('#mchpDataVencBaixa').val()
            let DataPagto       = $(document).find('#mchpDataPagto').val()
            let DataConc        = $(document).find('#mchpDataConc').val()
            let CodBancoMov     = $(document).find('#mchpCodBancoMov').val()
            let CodBancoCh      = $(document).find('#mchpCodBanco').val()
            let NovaParcela     = $(document).find('#mchpNovaParcela').val();
            let BaixaCh         = $(document).find('#mchpDataPagto').val()
            let ValorPagto      = $(document).find('#mchpValorPagto').val()
            let Saldo           = $(document).find('#mchpSaldo').val()

            if(Saldo<0)
                Swal({
                    title: 'Atenção',
                    html: '',
                    type: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: 'Green',
                    cancelButtonColor: 'Red',
                    confirmButtonText: 'Gerar',
                    cancelButtonText: 'Cancelar'
                }).then((result) => {
                    if (result.value) {
                    }
                });



            let NChp         = [];
            $(document).find('input[name="N[]"]').each(function(index){
                if($(this).is(':checked')){
                    NChp.push($(this).attr('N'));
                }
            })


            let dados ={
                'N'             : N
                ,'DataVencBaixa': DataVencBaixa
                ,'DataPagto'    : DataPagto
                ,'ValorPagto'   : (ValorPagto)  ? ValorPagto    : null
                ,'CodBancoMov'  : (CodBancoMov) ? CodBancoMov   : null
                ,'CodBancoCh'   : (CodBancoCh)  ? CodBancoCh    : null
                ,'DataConc'     : (DataConc)    ? DataConc      : null
                ,'NovaParcela'  : NovaParcela
                ,'NChp'         : NChp
                ,'BaixaCh'      : (BaixaCh)     ? BaixaCh       : null
                ,'Saldo'        : Saldo
            }
            $.ajax({
                data : dados,
                type : 'POST',
                dataType : 'JSON',
                url : url+'/financeiro/pagtoComCheque',
                success: function(){
                    $('#modalBaixaChequePre').modal('hide');
                    fluxoAtualizar();
                },
                complete:function(){
                    // $(document).find('#mbcSalvar').attr('disabled',false);
                }
            })


        })
    /*************************elimna linha da tabela parcela inclusao manunal*************/
        $(document).on('click','.eliminaCheque',function(){
            let somaParcelas = 0;
            let ValorTotal = parseFloat($(document).find('#mchValorPagto').val())
            let tr = $(this).closest('tr');
            tr.fadeOut(100, function() {
                tr.remove();
            });
            setTimeout(function () {
                $('.maValorCheque').each(function(){
                    somaParcelas = somaParcelas + parseFloat($(this).val());
                })
                let saldo = ValorTotal - somaParcelas;
                $(document).find('#mchSaldo1').val(formCurrency.format(saldo))
                $(document).find('#mchSaldo').val(saldo)
                $(document).find('.mchSomaCheques').html(formCurrency.format(somaParcelas))

                if(saldo<=1) {
                    $(document).find('#mbcAddCheque').attr('disabled',true)
                    $(document).find('#mbcSalvar').attr('disabled',false)
                    $(document).find('#mbcSalvar').focus();
                }else{
                    $(document).find('#mbcAddCheque').attr('disabled',false);
                    $(document).find('#mbcSalvar').attr('disabled',true)
                    $(document).find('#Cedente').focus();
                }
            }, 200);
        })


    /*************************click addFinanceiro*****************************************/
        $(document).on('click','.addFinanceiro',function(){
            $('#modalAddFinanceiro').modal('toggle');
            $('#modalAddFinanceiro').modal('show');
        })

        $(document).on('change','#maCodSerie',function(){
            let Tipo = $(document).find('#maTipo').val();
            if(Tipo=='CRÉDITO'){
                geraNrNotaFin();
            }
        })
        $(document).on('change','#maTipo',function(){
            let Tipo = $(document).find('#maTipo').val();
            if(Tipo=='CRÉDITO'){
                geraNrNotaFin();
            }else{
                $(document).find('#maNF').val('');
            }
        })

        $(document).on('change','#maCondicao',function(){
            let div = $(this).val();
            if(div=='mensal'){
                $(document).find('.mensal1').show();
                $(document).find('.aPrazo1').hide();
            }else if(div=='aPrazo'){
                $(document).find('.mensal1').hide();
                $(document).find('.aPrazo1').show();
            }
            $(document).find('.cond').hide()
            $(document).find('.'+div).show()
        })

        $(document).on('change','#maValorTotal',function(){
            let ValorTotal = $(this).val();
            let NF = $(document).find('#maNF').val()
            let parcela = '01'
            $(document).find('#maValor').val(ValorTotal)
            $(document).find('#maDpl').val(NF+'/'+parcela)
        })
        $(document).on('change','#maValor',function(){
            let Valor = $(this).val();
        })

        $(document).on('click','#maAddParcela',function(){
            let ValorTotal = parseFloat($(document).find('#maValorTotal').val())
            let Dpl = $(document).find('#maDpl').val()
            let DataVenc = $(document).find('#maDataVenc').val()
            let Valor =  parseFloat($(document).find('#maValor').val())
            ValorDiv = formCurrency.format(Valor)
            let somaParcelas = 0;
            let novaParcelaArr = Dpl.split('/')
            let seq = parseInt($(this).attr('seq'))+1;
            $(this).attr('seq',seq)
            let novaParcela = novaParcelaArr[0]+'/'+('00'+seq).slice(-2)

            let linha = ''
            linha+='<tr>'
                linha+='<td align="center">'
                    linha+='<i>'+Dpl+'</i>'
                    linha+='<input class="semBorda direita" type="hidden" id="maDplParc'+seq+'" name="maDplParc[]" value="'+Dpl+'" readonly>'
                linha+='</td>'
                linha+='<td align="center">'
                linha+='<input class="semBorda direita" type="date" value="'+DataVenc+'" disabled>'
                linha+='<input class="semBorda direita" type="hidden" id="maDataVencParc'+seq+'" name="maDataVencParc[]" value="'+DataVenc+'" readonly>'
                linha+='</td>'
                linha+='<td align="right">'
                linha+='<i>'+ValorDiv+'</i>'
                linha+='<input class="semBorda direita maValorParc" type="hidden"  id="maValorParc'+seq+'" name="maValorParc[]"  value="'+Valor+'" readonly>'
                linha+='</td>'
                linha+='<td align="center">'
                        linha+='<button class="btn btn-outline-danger btn-sm btn-blocked fonte-12 eliminaParcela" >'
                            linha+='<span class="far fa-trash-alt fonte"></span>'
                        linha+='</button>'
                linha+='</td>'
            linha+='</tr>'
            $("#tabelaParcelas tbody").before(linha);

            $('.maValorParc').each(function(){
                somaParcelas = somaParcelas + parseFloat($(this).val());
            })
            let saldo = ValorTotal - somaParcelas;
            $(document).find('#maValor').val(saldo);
            $(document).find('#maDpl').val(novaParcela);

            if(saldo<=1) {
                $(document).find('#maAddParcela').attr('disabled',true)
                $(document).find('#maSalvar').attr('disabled',false)
                $(document).find('#maSalvar').focus();
            }else{
                $(document).find('#maAddParcela').attr('disabled',false);
                $(document).find('#maSalvar').attr('disabled',true)
                $(document).find('#maDpl').focus();
            }
        })

        $(document).on('change','#maCodBancoMov',function(){
            $(document).find('#maSalvar').attr('disabled',false);
        })
    /*************************elimna linha da tabela parcela inclusçao manunal********/
        $(document).on('click','.eliminaParcela',function(){
            let somaParcelas = 0;
            let ValorTotal = parseFloat($(document).find('#maValorTotal').val())
            let tr = $(this).closest('tr');
            tr.fadeOut(100, function() {
                tr.remove();
            });
            setTimeout(function () {
                $('.maValorParc').each(function(){
                    somaParcelas = somaParcelas + parseFloat($(this).val());
                })
                let saldo = ValorTotal - somaParcelas;
                $(document).find('#maValor').val(saldo);

                if(saldo<=1) {
                    $(document).find('#maAddParcela').attr('disabled',true)
                    $(document).find('#maSalvar').attr('disabled',false)
                    $(document).find('#maSalvar').focus();
                }else{
                    $(document).find('#maAddParcela').attr('disabled',false);
                    $(document).find('#maSalvar').attr('disabled',true)
                    $(document).find('#maDpl').focus();
                }
            }, 200);
        })

    /*************************seleciona conta ao sair do campo Debito/Credito*********/
        $(document).on('change','#maTipo',function(){
            let route = '/financeiro/buscaDespesa'
            let maTipo = $(this).val()

            let dados ={
                'Tipo'   : maTipo
            }
            $.ajax({
                data : dados,
                type : 'POST',
                dataType : 'JSON',
                url : url+route,
                success: function(result){
                    if (result != null) {
                        let selectbox = $('#maDesp');
                        selectbox.find('option').remove();
                        $('<option>').val('').text('Selecione').appendTo(selectbox);
                        $.each(result, function (i, d) {
                            $('<option>').val(d.Cod).text(d.Conta).appendTo(selectbox);
                        });
                    }
                    $('select').trigger("chosen:updated");
                }
            })

        })

    // /*************************click maSalvar******************************************/
    $(document).on('click', '#maSalvar', function () {
        let route = '/financeiro/fluxoNovo'
        let type = 'POST'

        let Tipo = $('#maTipo').val()
        let NF = $('#maNF').val()
        let CodSerie = $('#maCodSerie').val()
        let Boleto = 'Não'
        let Imprimir = 'Sim'
        let Lanc = $('#maLanc').val()
        let Doc = $('#maDoc').val()
        let Fornecedor = $('#maFornecedor').val()
        let CodCa = $('#maCodCa').val()
        let Desp = $('#maDesp').val()
        let DataCom = $('#maDataCom').val()
        let Obs = $('#maObs').val()
        let Condicao = $('#maCondicao').val()
        let maTipoVenc = ($('#maTipoVenc').val())?? null
        let emissao_vencimento = 'N'


        let Dpl = null
        let DataVenc = null
        let Valor = null
        let ValorVenc = null
        let DataVencBaixa = null
        let DataConc = null
        let DataPagto = null
        let ValorPagto = null
        let CodBancoMov = null

        if (Condicao == 'aVista') {
            DataPagto = DataCom
            DataVenc = DataCom
            DataVencBaixa = DataCom
            Valor = $('#maValorTotal').val()
            ValorVenc = Valor
            ValorPagto = Valor
            CodBancoMov = $('#maCodBancoMov').val()
            Dpl = NF
        } else {
            Dpl = []
            $('input[name="maDplParc[]"]').each(function () { Dpl.push($(this).val()) })

            DataVenc = []
            $('input[name="maDataVencParc[]"]').each(function () { DataVenc.push($(this).val()) })

            Valor = []
            $('input[name="maValorParc[]"]').each(function () { Valor.push($(this).val()) })
        }
        if ($('#maConciliado').is(":checked")) {
            DataConc = DataCom
        }

        if ($('#maTipoVenc').is(":checked")) {
            emissao_vencimento = 'S'
        }

        // ===================== VALIDAÇÃO =====================
        // Mapa de rótulos p/ mensagem amigável
        const labels = {
            maTipo: 'Tipo',
            maNF: 'NF',
            maCodSerie: 'Cód. Série',
            maFornecedor: 'Fornecedor',
            maCodCa: 'Centro de Custo',
            maDesp: 'Despesa',
            maDataCom: 'Data da Competência',
            // à vista
            maValorTotal: 'Valor Total',
            maCodBancoMov: 'Conta/Banco (Mov.)',
        };

        // IDs base a validar (independe de condição)
        const idsBaseObrig = ['maTipo', 'maNF', 'maCodSerie', 'maFornecedor', 'maCodCa', 'maDesp', 'maDataCom'];

        // Limpa marcações antigas
        clearInvalid([
            ...idsBaseObrig,
            'maValorTotal', 'maCodBancoMov'
        ]);
        $('input[name="maDplParc[]"], input[name="maDataVencParc[]"], input[name="maValorParc[]"]').removeClass('is-invalid');

        const faltando = [];
        const faltandoIds = [];

        // 1) Campos base
        idsBaseObrig.forEach(id => {
            const v = getVal($(`#${id}`));
            if (isEmptyValue(v)) {
            faltando.push(labels[id] || id);
            faltandoIds.push(id);
            }
        });

        // 2) Regras por condição
        if (Condicao === 'aVista') {
            // à vista: ValorTotal e CodBancoMov obrigatórios
            if (isEmptyValue($('#maValorTotal').val())) {
            faltando.push(labels['maValorTotal']);
            faltandoIds.push('maValorTotal');
            }
            if ($('#maConciliado').is(":checked")) {
            // se marcado conciliado, já temos DataConc = DataCom (ok)
            // se quiser exigir banco quando conciliado, já estamos exigindo maCodBancoMov
            }
            if (isEmptyValue($('#maCodBancoMov').val())) {
            faltando.push(labels['maCodBancoMov']);
            faltandoIds.push('maCodBancoMov');
            }

        } else {
            // Parcelado: validar todas as parcelas (Dpl, DataVenc, Valor)
            const $dpls = $('input[name="maDplParc[]"]');
            const $vencs = $('input[name="maDataVencParc[]"]');
            const $vals = $('input[name="maValorParc[]"]');

            // Pelo menos 1 parcela?
            if ($dpls.length === 0 || $vencs.length === 0 || $vals.length === 0) {
            faltando.push('Parcelas (DPL/Data Vencimento/Valor)');
            }

            // Linha a linha
            const max = Math.max($dpls.length, $vencs.length, $vals.length);
            for (let i = 0; i < max; i++) {
            const $d = $($dpls[i]);
            const $dv = $($vencs[i]);
            const $vl = $($vals[i]);
            const dVal = getVal($d);
            const dvVal = getVal($dv);
            const vlVal = getVal($vl);

            // Se a linha existir, validar
            if ($d.length && isEmptyValue(dVal)) { $d.addClass('is-invalid'); }
            if ($dv.length && isEmptyValue(dvVal)) { $dv.addClass('is-invalid'); }
            if ($vl.length && isEmptyValue(vlVal)) { $vl.addClass('is-invalid'); }

            if (($d.length && isEmptyValue(dVal)) ||
                ($dv.length && isEmptyValue(dvVal)) ||
                ($vl.length && isEmptyValue(vlVal))) {
                // Monta um rótulo da linha para mensagem
                faltando.push(`Parcela #${i + 1} (DPL/Data/Valor)`);
            }
            }
        }

        if (faltando.length) {
            // Marcar visuais
            markInvalid(faltandoIds);

            // Mensagem formatada
            const lista = faltando
            .map(txt => `<li><strong>${txt}</strong></li>`)
            .join('');

            // Compatível com SweetAlert2 (.fire). Se estiver usando a sintaxe antiga, ajuste.
            Swal.fire({
            title: 'Preencha todos os campos obrigatórios',
            icon: 'error',
            html: `<p>Campos que faltam preenchimento:</p><ul>${lista}</ul>`,
            timer: 6000
            });

            return; // não prossegue
        }
        // =================== FIM VALIDAÇÃO ===================

        let dados = {
            'Tipo': Tipo,
            'NF': NF,
            'CodSerie': CodSerie,
            'Dpl': Dpl,
            'Boleto': Boleto,
            'Imprimir': Imprimir,
            'Lanc': Lanc,
            'Doc': Doc,
            'Fornecedor': Fornecedor,
            'CodCa': CodCa,
            'Desp': Desp,
            'Valor': Valor,
            'DataCom': DataCom,
            'DataVenc': DataVenc,
            'ValorVenc': ValorVenc,
            'DataVencBaixa': DataVencBaixa,
            'DataPagto': DataPagto,
            'ValorPagto': ValorPagto,
            'Obs': Obs,
            'CodBancoMov': CodBancoMov,
            'DataConc': DataConc,
            'Condicao': Condicao,
            'emissao_vencimento':emissao_vencimento
        }

        console.log(maTipoVenc,dados)

        $.ajax({
            data: dados,
            type: type,
            dataType: 'JSON',
            url: url + route,
            error: function () {
            Swal({
                title: 'Registro não foi Salvo!',
                type: 'error',
                timer: 2000
            })
            },
            success: function (result) {
            $('#modalAddFinanceiro').modal('hide');
            Swal.fire({
                title: result.title,
                type: result.type,
                html: result.html,
                timer: result.timer,
            }).then(() => {
                if (result.acao == "voltar") {
                fluxoAtualizar();
                } else if (result.acao == "atualizar") {
                    fluxoAtualizar({manterModais: true});   // grava e fica no modal: só atualiza a lista por trás, sem recarregar
                } else if (result.acao == "limpar") {
                $('.limpar').val('');
                $('select').trigger("chosen:updated");
                }
            });
            }
        })
    });


    /*************************click transferencia******************************************/
        $(document).on('click','.atualizaTransferencia',function(){

            $('#modalTransf').modal('toggle');
            $('#modalTransf').modal('show');
        })

    /*********************transferencia preenche obs ao sair do campo banco****************/
        $(document).on('change','#tCodBancoMovD',function(){
            let bancoD = $('#tCodBancoMovD option:selected').text()
            let bancoC = $('#tCodBancoMovC option:selected').text()
            let text = 'Transf. de: '+bancoD+' para: '+bancoC
            $(document).find('#tObs').html(text);
        })
        $(document).on('change','#tCodBancoMovC',function(){
            let bancoD = $('#tCodBancoMovD option:selected').text()
            let bancoC = $('#tCodBancoMovC option:selected').text()
            let text = 'Transf. de: '+bancoD+' para: '+bancoC
            $(document).find('#tObs').html(text);

        })

    /************************grava transferencia********************************************/
    $(document).on('submit', 'form#cadastro-transferencia', function(event){
        event.preventDefault()
        var route = $(this).find('input#route').val();
        var type = $(this).find('input#type').val();

        var tCodBancoMovD = $(this).find('#tCodBancoMovD').val();
        var tCodBancoMovC = $(this).find('#tCodBancoMovC').val();
        var tDataPagto = $(this).find('#tDataPagto').val();
        var tValorPagto = $(this).find('#tValorPagto').val();
        var tDoc = $(this).find('#tDoc').val();
        var tObs = $(this).find('#tObs').val();


        if(!tCodBancoMovD || !tCodBancoMovC){
            Swal({
                title: 'Banco de origem e destino devem ser informados!',
                type: 'error',
                timer:2000
            })
        }else{
            var dados= {
                'tCodBancoMovD'     : tCodBancoMovD
                ,'tCodBancoMovC'    : tCodBancoMovC
                ,'tDataPagto'       : tDataPagto
                ,'tValorPagto'      : tValorPagto
                ,'tDoc'             : tDoc
                ,'tObs'             : tObs
            }
            $.ajax({
                data : dados,
                type : type,
                dataType : 'JSON',
                url : url+route,
                error: function(){
                    Swal({
                        title: 'Transferência não registrada!',
                        type: 'error',
                        timer:2000
                    })
                },
                success: function(result){
                    Swal.fire({
                        title   : result.title,
                        type    : result.type,
                        html    : result.html,
                        timer   : result.timer,
                    }).then(() => {
                            if(result.acao=="voltar"){
                                fluxoAtualizar();
                                $('#modalTransf').modal('hide');
                            }else if(result.acao=="atualizar"){
                    fluxoAtualizar({manterModais: true});   // grava e fica no modal: só atualiza a lista por trás, sem recarregar
                }else if(result.acao=="limpar"){
                                $('.limpar').val('');
                                $('select').trigger("chosen:updated");
                            }
                    });

                }
            })
        }
    })

    /****************************conciliar/desconciliar*****************************************/
        $(document).on('click','.desconciliar',function(){
            let id = $(this).attr('id');
            let DataConc = null;
            let dados={
                id          : id
                ,DataConc   : DataConc
            }
            Swal({
                title: 'Deseja Desconciliar o registro?',
                type: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'green',
                cancelButtonColor: 'red',
                cancelButtonText: 'Não',
                confirmButtonText: 'Sim'
            }).then((result) => {
                if (result.value) {
                    $.ajax({
                        data : dados,
                        type : 'POST',
                        dataType : 'JSON',
                        url : url+'/financeiro/conciliar',
                        success:function(){
                            fluxoAtualizar();
                        }
                    })
                }
            });

        })
        $(document).on('click','.conciliar',function(){
            let id = $(this).attr('id')
            let DataConc = $(document).find('#DataConciliar').val()
            let dados={
                id          : id
                ,DataConc   : DataConc
            }
            $.ajax({
                data : dados,
                type : 'POST',
                dataType : 'JSON',
                url : url+'/financeiro/conciliar',
                success:function(){
                    fluxoAtualizar();
                }
            })
        })

        $(document).on('click','#btnCociliarSelecionado',function(){
            let checkConc = []
            let DataConc = $(document).find('#DataConciliar').val()
            $(document).find('input[name="checkConc[]"]').each(function(index){
                if($(this).is(":checked")){
                    checkConc.push($(this).val());
                }
            })
            let dados={
                id          : checkConc
                ,DataConc   : DataConc
            }
            Swal({
                title: 'Deseja conciliar os registros selecionados?',
                type: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'green',
                cancelButtonColor: 'red',
                cancelButtonText: 'Não',
                confirmButtonText: 'Sim'
            }).then((result) => {
                if (result.value) {
                    $.ajax({
                        data : dados,
                        type : 'POST',
                        dataType : 'JSON',
                        url : url+'/financeiro/conciliarVarios',
                        success:function(){
                            fluxoAtualizar();
                        }
                    })
                }
            })

        })
    /****************************imprimir saldo bancos*****************************************/
        $(document).on('click','#btnImprimir',function(){
            let CodBancoMov = $(document).find('#CodBancoMov').val()
            let dtI        = $(document).find('#dtI').val()
            let dtF        = $(document).find('#dtF').val()
            let TipoData   = $(document).find('#TipoData').val()
            let origem     = 'S'
            window.open(url+"/financeiro/saldoBancario?CodBancoMov="+CodBancoMov+'&dtI='+dtI+'&dtF='+dtF+'&TipoData='+TipoData+'&origem='+origem,'_blank');
        })
        $(document).on('click','#btnExportaSaldo',function(){
            let CodBancoMov = $(document).find('#CodBancoMov').val()
            let dtI        = $(document).find('#dtI').val()
            let dtF        = $(document).find('#dtF').val()
            let TipoData   = $(document).find('#TipoData').val()
            let origem     = 'E'
            window.open(url+"/financeiro/saldoBancario?CodBancoMov="+CodBancoMov+'&dtI='+dtI+'&dtF='+dtF+'&TipoData='+TipoData+'&origem='+origem);
        })

    /****************************imprimeRecibor*****************************************/
        $(document).on('click','.imprimeRecibo',function(){
            let N = $(this).attr('n');
            window.open(url+"/financeiro/imprimeRecibo/"+N,'_blank');
        })

    /****************************exportaFluxo*****************************************/
        $(document).on('click','.exportaFluxo',function(){
            $(document).find('#Destino').val('E');
            $(document).find('form#fluxo').submit();
            $(document).find('#Destino').val('N');
        })
        $(document).on('click','.imprimirFluxo',function(){
            $(document).find('#Destino').val('I');
            $(document).find('form#fluxo').attr('target', '_blank')
            $(document).find('form#fluxo').submit();
            $(document).find('#Destino').val('N');
            $(document).find('form#fluxo').removeAttr("target")
        })


    /**************************baixa Selecionados***********************************/
        $(document).on('click','.baixaSelecionados',function(){
            let somaValor = 0
            $('input:checkbox:checked').each(function(){
                valor = parseFloat($(this).attr('idvlr'));
                somaValor = somaValor+valor
            })
            $(document).find('#mbvValor').val(somaValor.toFixed(2));
            $('#modalBaixaSelecionados').modal('show');
        })

    /***********************gravarBaixaAgrupado mbvSalvar****************************/
        $(document).on('click','.sair',function(){
            fluxoAtualizar();
        })

        $(document).on('click','#mbvSalvar',function(){
            // $(document).find('#mbvSalvar').attr('disabled',true);
            let mbvValor = $(document).find('#mbvValor').val();
            let mbvDatBaixa = $(document).find('#mbvDatBaixa').val();
            let mbvCodBancoMov = $(document).find('#mbvCodBancoMov').val();

            let DataConc        = null;
            if ($(document).find('#mbvConciliado').is(':checked')) {
                DataConc = mbvDatBaixa
            }
            let N = []
            $('input.checkboxVlr:checked').each(function (){
                N.push($(this).val());
                console.log()
            })

            let route   = '/financeiro/baixaVarios';
            let type    = 'POST'
            let origem  = ''
            let dados   = {
                'mbvValor'          : mbvValor
                ,'mbvDatBaixa'      : mbvDatBaixa
                ,'DataConc'         : DataConc
                ,'mbvCodBancoMov'   : mbvCodBancoMov
                ,'N'                : N
            }
            cadastrar(dados,route,type,origem)
        })

    /*******************************btnGeraFatura************************************/
        $(document).on('click','.geraFatura',function(){
            Swal({
                title: 'Deseja gerar Fatura dos items Selecionados?',
                type: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'Green',
                cancelButtonColor: 'Red',
                confirmButtonText: 'Gerar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.value) {
                    $(document).find('.geraFatura').attr('disabled',true);
                    let N = []
                    $('input:checkbox:checked').each(function(){
                        N.push($(this).val());
                    })
                    gerarFatura(N)
                }
            });
        })

    /****************************consultaChp***************************************/
        $('#modalBaixaChequePrePgto').on('shown.bs.modal', function (e) {
            localStorage.removeItem('itemChek1');
            consultaChp()
        })
        $(document).on('change','.consultaChp',function(){
            consultaChp()
        })

    /***************************soma chp selecionado everifica saldo***************/
        const itemChek =[]
        var somaValor = 0
        var saldo = 0
        $(document).on('click','.checkboxVlr',function(){
            // $('input:checkbox:checked').each(function(){
            //     valor = parseFloat($(this).attr('idvlr'));
            //     somaValor = somaValor+valor
            // })
            let ValorPagto = parseFloat($(document).find('#mchpValorPagto').val())
            let valor = parseFloat($(this).attr('idvlr'));
            if($(this).is(':checked')){
                itemChek.push(parseInt($(this).attr('N')))
                somaValor = somaValor+valor
            }else{
                itemChek.splice( itemChek.indexOf(parseInt($(this).attr('N'),1)))
                somaValor = somaValor-valor
            }
            saldo = ValorPagto - somaValor
            localStorage.setItem('itemChek1', itemChek)

            $(document).find('#mchpSaldo1').val(formCurrency.format(saldo).replace('R$',''));
            $(document).find('#mchpSaldo').val(saldo);
        })

        $('input#vl_negociado').on('keyup',function(){
            calculo_cub();
        })

    /************************deletar selecionados************************************/
        $(document).on('click','.deletarSelecionados',function(event){
            Swal({
                title: 'Deseja eliminar os registos selecionados?',
                type: 'warning',
                showCancelButton: true,
                confirmButtonColor: 'green',
                cancelButtonColor: 'red',
                cancelButtonText: 'Não',
                confirmButtonText: 'Sim'
            }).then((result) => {
                if (result.value) {
                    var N=[];
                    $('.checkboxVlr:checked').each(function(){
                        N.push($(this).attr('n'));
                    });
                    let dados ={'N' : N}
                    let route = '/financeiro/destroyVario'
                    let type = 'POST'
                    let origem = 'financeiro'
                    cadastrar(dados,route,type,origem)
                }
            });
        })


    // Marcar/desmarcar tudo ao clicar no checkbox mestre
        $(document).on('change', '#checkAll', function () {
            const marcado = this.checked;
            $('.checkboxVlr:enabled').prop('checked', marcado).trigger('change');
        })

    /********************listaRecebimento****************************************************/
        $(document).on('click','.geraListalistaRecebimento',function(event){
            let ca   = $(document).find('#listaRecebimentoCa').val();
            let ano  = $(document).find('#ano').val();
            let mes  = $(document).find('#mes').val();
            console.log(ca,ano,mes);
            listaRecebimentoDados(ca,ano,mes);
        })


    /********************Gera parcelas****************************************************/

        $('#maTipoVenc').on('change', function () {
            $('#tabelaParcelas tbody').empty();
        });


        $(document).on('change','#maQtd, #maDpl, #maDataVenc',function () {
            gerarParcelas();
        });

})

function gerarParcelas() {

    let qtd = parseInt($('#maQtd').val());
    let dplInput = $('#maDpl').val();
    let valor = $('#maValor').val();

    let dataStr = $('#maDataVenc').val();
    let dataInicial;

    // ✅ Detecta formato da data
    if (dataStr.includes('-')) {
        // yyyy-mm-dd (input type="date")
        let [y, m, d] = dataStr.split('-');
        dataInicial = new Date(y, m - 1, d);
    } else if (dataStr.includes('/')) {
        // dd/mm/yyyy
        let [d, m, y] = dataStr.split('/');
        dataInicial = new Date(y, m - 1, d);
    } else {
        // alert('Data inválida');
        return;
    }

    let diaOriginal = dataInicial.getDate();

    let dplBase = dplInput.split('/')[0];

    let tbody = $('#tabelaParcelas tbody');
    tbody.empty();

    $('#maSalvar').prop('disabled', false);

    for (let i = 1; i <= qtd; i++) {

        let data = new Date(dataInicial);

        // ✅ evita estouro de mês
        data.setDate(1);
        data.setMonth(data.getMonth() + (i - 1));

        let ultimoDiaMes = new Date(
            data.getFullYear(),
            data.getMonth() + 1,
            0
        ).getDate();

        data.setDate(Math.min(diaOriginal, ultimoDiaMes));

        // ✅ Formato compatível com input type="date"
        let yyyy = data.getFullYear();
        let mm = String(data.getMonth() + 1).padStart(2, '0');
        let dd = String(data.getDate()).padStart(2, '0');
        let dataFormatada = `${yyyy}-${mm}-${dd}`;

        let sequencial = String(i).padStart(2, '0');
        let dpl = `${dplBase}/${sequencial}`;

        let linha = `
            <tr>
                <td align="center">
                    <i>${dpl}</i>
                    <input type="hidden" name="maDplParc[]" value="${dpl}">
                </td>

                <td align="center">
                    <input type="date" class="semBorda direita" disabled value="${dataFormatada}">
                    <input type="hidden" name="maDataVencParc[]" value="${dataFormatada}">
                </td>

                <td align="right">
                    <i>R$ ${parseFloat(valor).toLocaleString('pt-BR', { minimumFractionDigits: 2 })}</i>
                    <input type="hidden" name="maValorParc[]" value="${valor}">
                </td>

                <td align="center">
                    <button type="button" class="btn btn-outline-danger btn-sm eliminaParcela">
                        <span class="far fa-trash-alt"></span>
                    </button>
                </td>
            </tr>
        `;

        tbody.append(linha);
    }
}

/************************* Memória de cálculo e CUB (baixa) *************************/
function schmittCubFmt(n,d){return Number(n||0).toLocaleString('pt-BR',{minimumFractionDigits:d,maximumFractionDigits:d});}
function schmittBuscaCub(){return $.ajax({url:url+'/financeiro/cotacaoCub',type:'POST',dataType:'JSON',data:{ano:$('#mCubAno').val(),mes:$('#mCubMes').val()},success:function(r){$('#mCubValor').val(schmittCubFmt(r.valor,4));$('#mCubAno').val(r.ano);$('#mCubMes').val(r.mes);schmittRecalculaCub();},error:function(x){Swal({title:'Cotação não encontrada',html:(x.responseJSON&&x.responseJSON.html)||'Verifique ano e mês.',type:'error'});}});}
function schmittRecalculaCub(){
    if($('#mBaixaCub').val()!=='S')return;
    var t=window.schmittTituloCub||{},orig=Number(t.cub||0),cot=parseBRNumber($('#mCubValor').val()),pago=parseBRNumber($('#mValorPagto').val());
    if(!orig&&t.valor&&t.cotacao)orig=t.valor/t.cotacao;
    var baix=cot?pago/cot:0,saldo=Math.max(0,orig-baix),integral=saldo<=.000001;
    if(integral){saldo=0;baix=orig}
    $('#mCubOriginalCard').text(schmittCubFmt(orig,6)+' CUB');
    $('#mCubCotacaoCard').text('R$ '+schmittCubFmt(cot,4));
    $('#mCubBaixadoCard').text(schmittCubFmt(baix,6)+' CUB');
    $('#mCubSaldoCard').text(schmittCubFmt(saldo,6)+' CUB');
    $('#mNovaParcela').val(integral?'N':'S');
    $('#mStatusCub').text(integral?'BAIXA INTEGRAL':'BAIXA PARCIAL');
    $('#mCubResumo').html(integral?'O valor informado liquida o saldo em CUB. Nenhuma parcela será criada.':'Será criada nova parcela com <b>'+schmittCubFmt(saldo,6)+' CUB</b>. A diferença não será lançada como juros.');
}
function schmittDefinePeriodoCubAtual(){var d=new Date();$('#mCubAno').val(d.getFullYear());$('#mCubMes').val(d.getMonth()+1);}
$(document).on('change','#mUsarBaixaCub',function(){
    var a=$(this).is(':checked');
    $('#mBaixaCub').val(a?'S':'N');
    $('#mPainelCub').toggle(a);
    if(!a){$('#mStatusCub').text('MODO DISPONÍVEL');return}
    schmittDefinePeriodoCubAtual();
    schmittBuscaCub();
});
$(document).on('change','#mCubAno,#mCubMes',function(){if($('#mBaixaCub').val()==='S'&&!$('#mCubManual').is(':checked'))schmittBuscaCub();});
$(document).on('change','#mCubManual',function(){var a=$(this).is(':checked');$('#mCubValor').prop('readonly',!a);$('#mCubMotivoBox').toggle(a);if(!a)schmittBuscaCub();});
$(document).on('input change','#mCubValor,#mValorPagto',schmittRecalculaCub);
$(document).on('shown.bs.modal','#modalEditaFinanceiro',function(){if(!$('#mCubTratamento').length){$('<input>',{type:'hidden',id:'mCubTratamento',value:'saldo'}).appendTo('#modalEditaFinanceiro .modal-body');}else{$('#mCubTratamento').val('saldo');}});
    })(window.jQuery);
})(0);

/* Detalhe da autorização do diretor (selo na coluna NF) */
(function () {
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function dh(d) { var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T]?(\d{2})?:?(\d{2})?/); return m ? m[3] + '/' + m[2] + '/' + m[1] + (m[4] ? ' ' + m[4] + ':' + m[5] : '') : ''; }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.aut-pill'); if (!b) return;
        e.preventDefault(); e.stopPropagation();
        var d = JSON.parse(b.getAttribute('data-aut') || '{}');
        var t = {APROVADA: d.via === 'PAPEL' ? ['fa-print', 'Pagamento autorizado por impressão', 'Folha impressa e assinada pelo diretor'] : ['fa-check-circle', 'Pagamento autorizado', 'Aprovado pelo diretor'], PENDENTE: d.via === 'PAPEL' ? ['fa-print', 'Aguardando a folha assinada', 'A autorização foi impressa e falta registrar a folha assinada pelo diretor'] : ['fa-clock', 'Aguardando o diretor', 'O pedido foi enviado e ainda não foi decidido'], VENCIDA: ['fa-hourglass-end', 'Pedido vencido', 'O prazo do link acabou sem decisão'], RECUSADA: ['fa-times-circle', 'Pagamento recusado', 'O diretor recusou a autorização'], CANCELADA: ['fa-ban', 'Pedido cancelado', 'O pedido foi cancelado por quem pediu'], SEM: ['fa-exclamation-circle', 'Sem pedido de autorização', 'Esta nota ainda não foi enviada ao diretor']}[d.sit] || ['fa-info-circle', d.sit, ''];
        var l = function (k, v) { return v ? '<span>' + k + '</span><div>' + v + '</div>' : ''; };
        var h = '<div class="aut-det"><div class="aut-top ' + d.sit + '"><i class="fas ' + t[0] + '"></i><div>' + t[1] + '<small>' + t[2] + '</small></div></div><div class="aut-lin">' +
            l('Nota', 'NF ' + esc(d.nota || d.nf) + (d.forn ? ' · ' + esc(d.forn) : '')) + l('Diretor', esc(d.dest)) + l('Pedido feito por', d.sol ? esc(d.sol) + (d.solem ? ' em ' + dh(d.solem) : '') : '') +
            (d.sit === 'APROVADA' || d.sit === 'RECUSADA' ? l(d.sit === 'APROVADA' ? 'Autorizado por' : 'Recusado por', esc(d.por) + (d.em ? ' em ' + dh(d.em) : '') + (d.via ? ' (' + (d.via === 'LINK' ? 'pelo link' : (d.via === 'PAPEL' ? 'por impressão, assinada em papel' : 'pelo sistema')) + ')' : '')) + l('Código', d.cod ? '<b>' + esc(d.cod) + '</b>' : '') : '') +
            (d.sit === 'PENDENTE' ? l('Vale até', dh(d.exp)) : '') + (d.sit === 'VENCIDA' ? l('Venceu em', dh(d.exp)) : '') + l('Motivo', esc(d.mot)) + '</div>' +
            (d.exigida && d.sit !== 'APROVADA' ? '<div class="aut-aviso"><i class="fas fa-lock"></i> O pagamento deste título está bloqueado até o diretor autorizar.</div>' : '') + '</div>';
        var imp = d.emp && d.nid && d.sit !== 'SEM' ? '/suprimentos/' + d.emp + '/notas/' + d.nid + '/autorizacao' : '';
        // o botão de imprimir é um link comum (abre em outra aba sem ser barrado pelo bloqueador de pop-up)
        var lnk = imp ? '<div class="aut-acts" style="margin-top:14px;text-align:right"><a class="aut-bt aut-bt-p" target="_blank" rel="noopener" href="' + imp + '" style="display:inline-block;text-decoration:none"><i class="fas fa-print"></i> ' + (d.sit === 'APROVADA' || d.via === 'PAPEL' ? 'Imprimir novamente' : 'Imprimir autorização') + '</a></div>' : '';
        Swal.fire({title: '', html: h + lnk, showConfirmButton: false, showCancelButton: true, cancelButtonText: 'Fechar', showCloseButton: true, focusConfirm: false, width: 540, buttonsStyling: false, customClass: 'aut-pop', cancelButtonClass: 'aut-bt aut-bt-s'});   // SweetAlert2 7.x: customClass é só texto
    }, true);
})();

/* Imprimir de uma vez as autorizações dos títulos marcados (fechamento de caixa) */
$(document).on('click', '.imprimeAutorizacoes', function () {
    var ns = [];
    $('.checkboxVlr:checked').each(function () { ns.push($(this).attr('n')); });
    if (!ns.length) { Swal.fire({title: 'Marque os títulos', text: 'Marque na grade os títulos cujas autorizações você quer imprimir. Vale para notas de compra do Suprimentos.', icon: 'info', type: 'info', confirmButtonText: 'Ok'}); return; }
    // formulário próprio, fora de qualquer outro <form>, que abre em outra aba (esta tela não recarrega nem mostra "Salvando...")
    var $f = $('<form method="post" target="_blank" data-sem-salvando style="display:none"></form>').attr('action', $(this).data('url')).appendTo('body');
    $f.append($('<input type="hidden" name="_token">').val($('meta[name="csrf-token"]').attr('content')));
    ns.forEach(function (n) { $f.append($('<input type="hidden" name="ns[]">').val(n)); });
    $f[0].submit(); $f.remove();
});

/* Atualiza a lista sem recarregar a página: busca o resultado por AJAX e troca só a grade, o resumo e a barra de botões */
(function () {
    var req = null;
    function trocar(html, urlFinal, rolagem) {
        var $novo = $('<div>').append($.parseHTML(html, document, false)).find('.financeiro-werk').first();
        var $atual = $('.financeiro-werk').first();
        if (!$novo.length || !$atual.length) { window.location.href = urlFinal; return; }   // resposta inesperada (ex.: sessão expirada): segue o caminho normal
        $atual.children('table').first().html($novo.children('table').first().html());       // título (Duplicatas/Transferências)
        $atual.children('#collapseExample').nextAll().remove();
        $atual.append($novo.children('#collapseExample').nextAll());
        $atual.find('.scroll').scrollTop(rolagem || 0);
        if (window.history && history.replaceState) { history.replaceState(null, '', urlFinal); }
    }
    function fechaModais() {
        $('.modal.show').each(function () { $(this).find('form').each(function () { if (!$(this).is('#fluxo')) { try { this.reset(); } catch (e) {} } }); $(this).find('select').trigger('chosen:updated'); $(this).modal('hide'); });
    }
    /** Busca de novo a lista com os filtros atuais. Sem a tela de filtros (outra página), recarrega como antes. */
    window.fluxoAtualizar = function (opts) {
        opts = opts || {};
        var $f = $('form#fluxo');
        if (!$f.length) { window.location.reload(); return; }
        if (!opts.manterModais) { fechaModais(); }
        if (req) { req.abort(); }
        var url = $f.attr('action') + '?' + $f.serialize(), $res = $f.closest('.financeiro-werk').find('#collapseExample').nextAll(), $btn = $f.find('button[type=submit]'), rol = $f.closest('.financeiro-werk').find('.scroll').scrollTop();
        $res.css({opacity: .45, pointerEvents: 'none', transition: 'opacity .15s'});
        if (opts.botao !== false) { $btn.prop('disabled', true).data('h', $btn.html()).html('<span class="fas fa-spinner fa-spin"></span> Atualizando...'); }
        req = $.ajax({url: url, type: 'GET', dataType: 'html'}).done(function (html) { trocar(html, url, rol); if (opts.fechaFiltros) { $('#collapseExample').collapse('hide'); } })
            .fail(function (x, st) { if (st !== 'abort') { Swal.fire({title: 'Atenção', text: 'Não foi possível atualizar a lista. Tente novamente.', icon: 'error', type: 'error', confirmButtonText: 'Entendi'}); $res.css({opacity: 1, pointerEvents: ''}); } })
            .always(function () { $btn.prop('disabled', false).html($btn.data('h') || '<span class="fas fa-play"></span> Filtrar'); req = null; });
    };
    $(document).on('submit', 'form#fluxo', function (e) {
        var f = this, dest = $(f).find('#Destino').val();
        if ((dest && dest !== 'N') || (f.target && f.target !== '_self')) { return; }     // Excel / impressão seguem o caminho normal (outra aba ou download)
        e.preventDefault();
        window.fluxoAtualizar({fechaFiltros: true});   // depois de filtrar, recolhe os filtros para dar espaço à lista
    });
})();
