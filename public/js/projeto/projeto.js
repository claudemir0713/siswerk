(function iniciarProjetoQuandoJQueryEstiverPronto(){if(!window.jQuery){window.setTimeout(iniciarProjetoQuandoJQueryEstiverPronto,25);return;}var $=window.jQuery;
$(document).ready(function () {
    function colocaChosen(){
        if ($.fn.chosen) {
            $(document).find('select').not('.sem-chosen').chosen();
        }
    }

    colocaChosen();

/**********************gravar projetos com ajax **************************************************/
    $(document).on('submit', 'form#cadastro-projetos', function(event){
        event.preventDefault()
        var route = $(this).find('input#route').val();
        var type = $(this).find('input#type').val();
        var origem =  $(this).find('input#origem').val();

        var centro_custo    			= $(this).find('select#centro_custo').val();
        var usuario         			= $(this).find('input#usuario').val();
        var indicador         			= $(this).find('input#indicador').val();
        var no_apto         			= $(this).find('input#no_apto').val();
        var Desc_apto       			= $(this).find('input#Desc_apto').val();
        var cod_cli         			= $(this).find('select#cod_cli').val();
        var nome_cliente       			= $(this).find('select#cod_cli option:selected').text();
        var no_vagas_garagem  			= $(this).find('input#no_vagas_garagem').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var m2              			= $(this).find('input#m2').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var m2_total          			= $(this).find('input#m2_total').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var vl_negociado    			= $(this).find('input#vl_negociado').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var vlrPermuta    			    = $(this).find('input#vlrPermuta').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var Vlr_comissao    			= $(this).find('input#Vlr_comissao').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var cubs      			        = $(this).find('input#cubs').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var dt_reserva      			= $(this).find('input#dt_reserva').val();
        var Status          			= $(this).find('select#Status').val();

        var cliente                     = $(this).find('input#filtroCliente').val();
        var centroCusto                 = $(this).find('input#filtroCentroCusto').val();
        var nr                          = $(this).find('input#filtroNr').val();

        var data_base                   = $(this).find('#data_base').val();
        var moeda_id                    = $(this).find('#moeda_id').val();
        var valor_cotacao               = $(this).find('#valor_cotacao').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var valor_convertido            = $(this).find('#valor_convertido').val().replace(/[^0-9\,-]+/g,"").replace(',','.');
        var entrega_moeda_id            = $(this).find('#entrega_moeda_id').val();
        var entrega_data                = $(this).find('#entrega_data').val();
        var entrega_acrescimo           = $(this).find('#entrega_acrescimo').val();


        if(!vl_negociado){vl_negociado=0;};
        if(!vlrPermuta){vlrPermuta=0;};
        if(!Vlr_comissao){Vlr_comissao=0;};
        if(!no_vagas_garagem){no_vagas_garagem=0;};
        if(!cubs){cubs=0;};
        if(!m2){m2=0;};

        if(!valor_cotacao){valor_cotacao=0;};
        if(!valor_convertido){valor_convertido=0;};
        if(!entrega_acrescimo){entrega_acrescimo=0;};


        /**********************  documentos ****************************************************/
            var Servico=[];
            $(this).find('select[name="Servico[]"]').each(function(index){
                Servico.push($(this).val());
            })
            var DataEnvio=[];
            $(this).find('input[name="DataEnvio[]"]').each(function(index){
                DataEnvio.push($(this).val());
            })
            var TipoEnvio=[];
            $(this).find('input[name="TipoEnvio[]"]').each(function(index){
                TipoEnvio.push($(this).val());
            })
            var DataRetorno=[];
            $(this).find('input[name="DataRetorno[]"]').each(function(index){
                DataRetorno.push($(this).val());
            })
            var obs=[];
            $(this).find('textarea[name="obs[]"]').each(function(index){
                obs.push($(this).val());
            })
        /********************************************************************************************* */
        if(!centro_custo || !no_apto || !Desc_apto || !no_vagas_garagem || !m2 || !Status ){
            Swal({
                title: 'Preencha todos os campos obrigatório',
                type: 'error',
                timer:3000
            })
        }else{
            var dados= {
                'centro_custo'  	: centro_custo
                ,'no_apto'          : no_apto
                ,'Desc_apto'        : Desc_apto
                ,'cod_cli'          : cod_cli
                ,'no_vagas_garagem' : no_vagas_garagem
                ,'m2'               : m2
                ,'m2_total'         : m2_total
                ,'vl_negociado'     : vl_negociado
                ,'vlrPermuta'       : vlrPermuta
                ,'Vlr_comissao'     : Vlr_comissao
                ,'cubs'             : cubs
                ,'dt_reserva'       : dt_reserva
                ,'Status'           : Status
                ,'indicador'        : indicador
                ,'usuario'          : usuario
                ,'nome_cliente'     : nome_cliente
                ,'cliente'          : cliente
                ,'centroCusto'      : centroCusto
                ,'nr'               : nr
                ,'data_base'        : data_base
                ,'moeda_id'         : moeda_id
                ,'valor_cotacao'    : valor_cotacao
                ,'valor_convertido' : valor_convertido
                ,'entrega_moeda_id' : entrega_moeda_id
                ,'entrega_data'     : entrega_data
                ,'entrega_acrescimo': entrega_acrescimo
            }
            console.log(dados);
            cadastrar(dados,route,type,origem);
        }
    })


/**********somaValores venda permuta e comissão para gerar financeiro************/
    var vl_negociado_total    = parseFloat(0);
    var vlr_comissao_total    = parseFloat(0);
    var vlrpermuta_total      = parseFloat(0);
    var dadosReserva = [];
    var dados = [];

    $(document).on('click','.reserva_item',function(){
        var vl_negociado= parseFloat($(this).attr('vl_negociado'));
        var vlr_comissao= parseFloat($(this).attr('vlr_comissao'));
        var vlrpermuta= parseFloat($(this).attr('vlrpermuta'));
        var cod_cli = $(this).attr('cod_cli');
        var reserva_id = $(this).attr('reserva_id');
        var centro_custo = $(this).attr('centro_custo');
        var dados = [];
        var route = url+'/projetos/gravaGrupo'
        var grupo_id = 0;

        if( $(this).is(':checked') ){
            vl_negociado_total  = vl_negociado_total+vl_negociado
            vlr_comissao_total  = vlr_comissao_total+vlr_comissao
            vlrpermuta_total    = vlrpermuta_total+vlrpermuta
        }else{
            vl_negociado_total  = vl_negociado_total-vl_negociado
            vlr_comissao_total  = vlr_comissao_total-vlr_comissao
            vlrpermuta_total    = vlrpermuta_total-vlrpermuta
        }

        $(document).find('.totalVenda').html(formCurrency.format(vl_negociado_total).replace('R$',''));
        $(document).find('.totalComissao').html(formCurrency.format(vlr_comissao_total).replace('R$',''));
        $(document).find('.totalPermuta').html(formCurrency.format(vlrpermuta_total).replace('R$',''));

        $('.reserva_item').each(function(){
            if( $(this).is(':checked') ){
                if(grupo_id==''|| grupo_id>$(this).attr('reserva_id')){
                    grupo_id =$(this).attr('reserva_id')
                }
            }
            dados.push({
                    'id'        : $(this).attr('reserva_id')
                    ,'grupo_id' : ( $(this).is(':checked')) ? grupo_id : null
                })

        })
        $(document).find('#btn_grava_financeiro_reserva').attr('cod_cli',cod_cli);
        $(document).find('#btn_grava_financeiro_reserva').attr('centro_custo',centro_custo);
        $(document).find('#btn_grava_financeiro_reserva').attr('grupo_id',grupo_id);
        $(document).find('#btn_grava_financeiro_reserva').attr('reserva_id',reserva_id);
        var dados1=[];
        dados1={
            'dados' : dados
        }
        $.ajax({
            data: dados1,
            type: 'POST',
            dataType: 'JSON',
            url:route,
        })

    })
    $(document).on('click','#btn_grava_financeiro_reserva', function(){
        var cod_cli = $(this).attr('cod_cli');
        var centro_custo = $(this).attr('centro_custo');
        var grupo_id = $(this).attr('grupo_id');
        var reserva_id = $(this).attr('reserva_id');
        Swal({
            title: 'Deseja Gerar esse financeiro?',
            type: 'warning',
            showCancelButton: true,
            confirmButtonColor: 'green',
            cancelButtonColor: '#3085d6',
            cancelButtonText: 'Cancelar',
            confirmButtonText: 'Sim'
        }).then((result) => {
            if (result.value) {
                window. window.location.href = url+'/projetos/formFinanceiroApto/'+cod_cli+'/'+centro_custo+'/'+grupo_id+'/'+reserva_id
            }
        });
    })

    $(document).on('submit', 'form#cadastro-gravaFinanceiroApto', function(event){
        event.preventDefault()
        let route = $(document).find('input#route').val();
        let type = $(document).find('input#type').val();

        let moeda_id                = $(document).find('input#moeda_id').val();

        let fornecedor    			= $(document).find('input#cod_cli').val();
        let nrNota         			= $(document).find('input#nrNota').val();
        let dtEmissao         		= $(document).find('input#dtEmissao').val();
        let dtChegada         		= $(document).find('input#dtEmissao').val();
        let Ca         				= $(document).find('input#centro_custo').val();
        let Conta      				= $(document).find('select#Conta').val();

        let	vlrTotalNf				= $(document).find('input#total_geral_fin').val();
        let	vlrPermuta				= $(document).find('input#vlrPermuta').val();
        let	total_geral_cub		    = $(document).find('input#total_geral_cub').val();

        let	valor_entrada		    = $(document).find('input#valor_entrada').val();
        let	valor_reforcos		    = $(document).find('input#valor_reforcos').val();

        let vlrTotalFin             = $(document).find('div.total-geral-div-fin1').html();
        let	Status                  = $(document).find('#Status').val();
        let	projeto                 = $(document).find('#grupo_id').val();
        let id_reserva              = projeto
        let	empreendimento          = Ca
        let	codCli                  = fornecedor
        let valor_do_cub            = $(document).find('#cub_cotacao').val();
        let valor_da_moeda          = $(document).find('#moeda_cotacao').val();

        let vlrTotalConf            =0;

        if(!vlrTotalNf){vlrTotalNf=0;};
        if(!vlrTotalFin){vlrTotalFin=0;};
        if(!valor_entrada){valor_entrada=0;};
        if(!valor_reforcos){valor_reforcos=0;};
        if(!vlrPermuta){vlrPermuta=0;};
        if(!total_geral_cub){total_geral_cub=0;};


        vlrTotalNf      = vlrTotalNf.replace(/[^0-9\,-]+/g,"").replace(',','.');
        vlrPermuta      = vlrPermuta.replace(/[^0-9\,-]+/g,"").replace(',','.');
        valor_entrada   = valor_entrada.replace(/[^0-9\,-]+/g,"").replace(',','.');
        valor_reforcos  = valor_reforcos.replace(/[^0-9\,-]+/g,"").replace(',','.');
        vlrTotalFin     = vlrTotalFin.replace(/[^0-9\,-]+/g,"").replace(',','.');
        total_geral_cub = total_geral_cub.replace(/[^0-9\,-]+/g,"").replace(',','.');

        vlrTotalConf    = vlrTotalNf - valor_entrada - valor_reforcos - vlrPermuta


        /**********************  financeiro ****************************************************/
            let vencimento=[];
            $(document).find('input[name="vencimento[]"]').each(function(index){
                vencimento.push($(this).val());
            })
            let dpl=[];
            $(document).find('input[name="dpl[]"]').each(function(index){
                dpl.push($(this).val());
            })

            let valorDpl=[];
            $(document).find('input[name="valorDpl[]"]').each(function(index){
                valorDpl.push($(this).val());
            })

            let valor_em_cub=[];
            $(document).find('input[name="valor_em_cub[]"]').each(function(index){
                valor_em_cub.push($(this).val());
            })

            let valor_em_moeda=[];
            $(document).find('input[name="valor_em_moeda[]"]').each(function(index){
                valor_em_moeda.push($(this).val());
            })

            let Lanc=[];
            $(document).find('select[name="Lanc[]"]').each(function(index){
                Lanc.push($(this).val());
            })


            let obsDpl=[];
            $(document).find('textarea[name="obsDpl[]"]').each(function(index){
                obsDpl.push($(this).val());
            })

            vlrTotalFin = parseFloat(vlrTotalFin).toFixed(2);
            vlrTotalNf = parseFloat(vlrTotalNf).toFixed(2);
            vlrTotalConf = parseFloat(vlrTotalConf).toFixed(2);


            if(vlrTotalFin!=vlrTotalConf){
                    Swal({
                        title: 'Valor das parcelas difere do valor a ser cobrado',
                        type: 'error',
                        timer:3000
                    })
            }else{
                let camposPendentes = [];
                if(!fornecedor){camposPendentes.push('Cliente');}
                if(!nrNota){camposPendentes.push('Nota');}
                if(!dtEmissao){camposPendentes.push('Data');}
                if(!Ca){camposPendentes.push('Centro de custo');}
                if(!Conta){camposPendentes.push('Conta');}
                if(!vlrTotalNf || parseFloat(vlrTotalNf) <= 0){camposPendentes.push('Valor negociado');}

                let linhaInvalida = false;
                $(document).find('input[name="vencimento[]"]:visible').each(function(){if(!$(this).val()){linhaInvalida=true;}});
                $(document).find('input[name="dpl[]"]:visible').each(function(){if(!$(this).val()){linhaInvalida=true;}});
                $(document).find('input[name="valorDpl[]"]:visible').each(function(){if(!$(this).val() || parseFloat(String($(this).val()).replaceAll('.','').replaceAll(',','.')) <= 0){linhaInvalida=true;}});
                if(linhaInvalida){camposPendentes.push('Vencimento, documento ou valor de algum lançamento');}

                if(camposPendentes.length){
                    Swal({
                        title: 'Revise os campos obrigatórios',
                        type: 'error',
                        html: '<div style="text-align:left"><b>Campos pendentes:</b><br>'+camposPendentes.join('<br>')+'</div>',
                    })
                }else{
                    let dados= {
                        'fornecedor'    : fornecedor
                        ,'nrNota'       : nrNota
                        ,'dtEmissao'    : dtEmissao
                        ,'dtChegada'    : dtChegada
                        ,'Ca'         	: Ca
                        ,'Conta'        : Conta
                        ,'vlrTotalNf'	: vlrTotalNf
                        ,'vlrPermuta'   : vlrPermuta
                        ,'total_geral_cub':total_geral_cub
                        ,'vencimento'   : vencimento
                        ,'dpl'          : dpl
                        ,'valorDpl'     : valorDpl
                        ,'obsDpl'       : obsDpl
                        ,'Status'       : Status
                        ,'id_reserva'   : projeto
                        ,'Lanc'         : Lanc
                        ,'valor_do_cub' : valor_do_cub
                        ,'valor_em_cub' : valor_em_cub
                        ,'valor_da_moeda' : valor_da_moeda
                        ,'valor_em_moeda':valor_em_moeda
                        ,'moeda_id'     : moeda_id
                        ,'permuta_tipo_bem': $('#permuta_tipo_bem').val()
                        ,'permuta_descricao': $('#permuta_descricao').val()
                        ,'permuta_conta_saida': $('#permuta_conta_saida').val()
                        ,'permuta_identificacao': $('#permuta_identificacao').val()
                        ,'permuta_cartorio': $('#permuta_cartorio').val()
                        ,'permuta_data_entrega': $('#permuta_data_entrega').val()
                        ,'permuta_situacao': $('#permuta_situacao').val()
                        ,'permuta_endereco': $('#permuta_endereco').val()
                        ,'permuta_referencia': $('#permuta_referencia').val()
                        ,'permuta_observacoes': $('#permuta_observacoes').val()
                    }
                    Swal({
                        title: 'Cofirma a inclusão?',
                        type: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#159b25',
                        cancelButtonColor: '#e31313',
                        cancelButtonText: 'Cancelar',
                        confirmButtonText: 'Sim'
                    }).then((result) => {
                        if (result.value) {
                            cadastrarFinanceiroApto(dados,route,type,Status,projeto,empreendimento,codCli);
                        }
                    });


                    // console.log(dados,route,type,Status,projeto,empreendimento,codCli);
                }
            }

    })
    /*----------------------financeiro unidade----------------------------------------*/
        /***********************buscaVlrCub************************************************/
        $(document).on('change','.buscaVlrCub',function(event){
            buscaVlrCub();
        })

        /************************atualiza Cubs e moedas formFinanceiroApto****************/
        $(document).on('change','#total_geral_fin',function(event){
            let total_geral_fin = $(this).val()
            let cub_cotacao     = $(document).find('#cub_cotacao').val()
            let moeda_cotacao   = $(document).find('#moeda_cotacao').val()
            let valor_entrada   = $(document).find('#valor_entrada').val()
            let valor_reforcos  = $(document).find('#valor_reforcos').val()
            let vlrPermuta      = $(document).find('#vlrPermuta').val()

            total_geral_fin = parseFloat(total_geral_fin.replaceAll('.','').replaceAll(',','.'));
            valor_entrada   = parseFloat(valor_entrada.replaceAll('.','').replaceAll(',','.'));
            valor_reforcos  = parseFloat(valor_reforcos.replaceAll('.','').replaceAll(',','.'));
            vlrPermuta      = parseFloat(vlrPermuta.replaceAll('.','').replaceAll(',','.'));

            let valor_saldo     = total_geral_fin - valor_entrada - valor_reforcos - vlrPermuta

            total_geral_cub   = total_geral_fin/cub_cotacao
            $(document).find('#total_geral_cub').val(formCurrency.format(total_geral_cub).replace('R$',''))

            total_geral_moeda = total_geral_fin/moeda_cotacao
            $(document).find('#total_geral_moeda').val(formCurrency.format(total_geral_moeda).replace('R$',''))

            $(document).find('#valor_saldo').val(formCurrency.format(valor_saldo).replace('R$',''))
            $(document).find('#total_geral_fin').val(formCurrency.format(total_geral_fin).replace('R$',''))
        })

        /***********************saldo para parcelas****************************************/
        $(document).on('blur','#valor_entrada, #valor_reforcos, #vlrPermuta',function(event){
            // vlrPermuta tambem e utilizado em outros formularios. O calculo
            // financeiro somente deve ocorrer quando o formulario completo existir.
            if(!$(document).find('#total_geral_fin').length){
                return;
            }

            var valor = valorMonetarioParaNumero($(this).val(),0);
            $(this).val(formCurrency.format(valor).replace('R$',''));
            calculaSaldoFinUnidade();
        })
        /***********************gera qtd parcelas fiannceiro*******************************/
        $(document).on('blur','#qtd_parcelas', function(event){
            var nrNota = $(document).find('#nrNota').val();
            var qtd_parcelas = $(this).val();
            var total_geral_fin = $(document).find('#valor_saldo').val();
            total_geral_fin = parseFloat(total_geral_fin.replaceAll('.','').replaceAll(',','.'));
            var vlr_parcela =total_geral_fin/qtd_parcelas
            geraPercelasFinanceiro(qtd_parcelas,total_geral_fin,vlr_parcela,nrNota)
        })

        /***********************atauliza parcela pelo novo cub*******************************/
        $(document).on('blur','#vlr_cub', function(event){
            let vlr_cub = $(this).val();

            $('.valor_em_cub').each(function(){
                let id = $(this).attr('id');
                id = parseInt(id.replace(/[^0-9]/g,''));
                if(isNaN(id)){id=''};
                let valorDpl =$(document).find('#valorDpl'+id).val()
                let valor_em_cub = valorDpl/vlr_cub


                $(document).find('#valor_em_cub'+id).val(valor_em_cub);
            })
        })

        $(document).on('blur','.valorDpl', function(event){
            let vlr_cub = $(document).find('#vlr_cub').val();
            let vlr_moeda = $(document).find('#moeda_cotacao').val();

            let id = $(this).attr('id');
            id = parseInt(id.replace(/[^0-9]/g,''));
            if(isNaN(id)){id=''};
            let valorDpl =$(this).val()
            let valor_em_cub = valorDpl/vlr_cub
            let valor_em_moeda = valorDpl/vlr_moeda
            $(document).find('#valor_em_cub'+id).val(valor_em_cub);
            $(document).find('#valor_em_moeda'+id).val(valor_em_moeda);
        })

        $(document).on('blur','.valorDplEntrada', function(event){
            let vlr_cub  = $(document).find('#vlr_cub').val();
            let vlr_moeda= $(document).find('#moeda_cotacao').val();

            let id = $(this).attr('id');
            id = parseInt(id.replace(/[^0-9]/g,''));
            if(isNaN(id)){id=''};
            let valorDpl =$(this).val()
            let valor_em_cub = valorDpl/vlr_cub
            let valor_em_moeda = valorDpl/vlr_moeda
            $(document).find('#valor_em_cubEntrada'+id).val(valor_em_cub);
            $(document).find('#valor_em_MoedaEntrada'+id).val(valor_em_moeda);
        })
        $(document).on('blur','.valorDplReforco', function(event){
            let vlr_cub = $(document).find('#vlr_cub').val();
            let vlr_moeda= $(document).find('#moeda_cotacao').val();

            let id = $(this).attr('id');
            id = parseInt(id.replace(/[^0-9]/g,''));
            if(isNaN(id)){id=''};
            let valorDpl =$(this).val()
            let valor_em_cub = valorDpl/vlr_cub
            let valor_em_moeda = valorDpl/vlr_moeda
            $(document).find('#valor_em_cubReforco'+id).val(valor_em_cub);
            $(document).find('#valor_em_moedaReforco'+id).val(valor_em_moeda);
        })

        /****************************Converto valor negociado em cub***************************************/
            $('input#vl_negociado').on('keyup',function(){
                calculo_cub();
            })

            $('#data_base').on('blur',function(){
                let dataBase = $(this).val();
                let partes = dataBase.split('-');
                let ano = partes[0];
                let mes = partes[1];
                let route= '/projetos/buscaValorCub'
                let dados = {
                    'ano'   : ano
                    ,'mes'  : mes
                }

                $.ajax({
                    data: dados,
                    type: 'POST',
                    dataType: 'JSON',
                    url:url+route,
                    success: function(result)
                    {
                        if(result !='error'){

                            let novoValor = 'valor do cub para'+ mes+'/'+ano +' ->'+formCurrency.format(result.valor_cub).replace('R$','');
                            $(document).find('#vlrCub').val(result.valor_cub)
                            $(document).find('#vlr_cub').html(novoValor)
                        }else{
                            Swal({
                                title: 'Atenção!',
                                type: 'warning',
                                html: 'Não existe cub cadastrado para o período selecionado',
                                timer:2000
                            })
                        }
                    }
                })
            })
    /***************converte valor negociado pela moeda selecionado**************************/
        $(document).on('change','#moeda_id',function(){
            let moeda_id = $(this).val();
            let dataBase = $(document).find('#data_base').val();
            let partes = dataBase.split('-');
            let ano = partes[0];
            let mes = partes[1];
            let route= '/projetos/buscaValorMoeda'
            let dados = {
                'ano'       : ano
                ,'mes'      : mes
                ,'moeda_id' : moeda_id
            }
            $.ajax({
                data: dados,
                type: 'POST',
                dataType: 'JSON',
                url:url+route,
                success: function(result)
                {
                    if(result.success==true){
                        let vl_negociado = parseBRNumber($(document).find('#vl_negociado').val())
                        let moeda =  result.moeda
                        let novoValor = vl_negociado / moeda
                        console.log(vl_negociado,moeda,novoValor)
                        $(document).find('#valor_cotacao').val(formatBRNumber(moeda))
                        $(document).find('#valor_convertido').val(formatBRNumber(novoValor))
                    }else{
                        Swal({
                            title: 'Atenção!',
                            type: 'warning',
                            html: 'Não existe cub cadastrado para o período selecionado',
                            timer:2000
                        })
                    }
                }
            })

        })


    /********************ccontroleRecebimento****************************************************/
        $(document).on('blur','#controleRecebimentoApto',function(event){
            let ca    = $(document).find('#controleRecebimentoCa').val();
            let apto  = $(this).val();
            controleRecebimento(ca,apto);
        })

})

})();
