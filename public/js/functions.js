/**********************formata numero **************************************************/
const formCurrency = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
    minimumFractionDigits: 2
})


function dataBrasil(dataISO) {
    if (!dataISO) return "";
    const [ano, mes, dia] = dataISO.split("-");
    return `${dia}/${mes}/${ano}`;
}



// Converte "1.000.000,00" -> 1000000.00 (Number)
function parseBRNumber(str) {
    if (str == null) return NaN;
    const s = String(str).trim();
    if (!s) return NaN;
    // remove TODOS os pontos de milhar e troca vírgula por ponto
    const normalized = s.replace(/\./g, '').replace(',', '.');
    const n = Number(normalized);
    return isNaN(n) ? NaN : n;
}

// Formata número -> "1.234,56" (sem prefixo R$)
function formatBRNumber(n, minFrac = 2, maxFrac = 2) {
    if (typeof n !== 'number' || isNaN(n)) return '';
    return n.toLocaleString('pt-BR', {
        minimumFractionDigits: minFrac,
        maximumFractionDigits: maxFrac
    });
}


/********************* busca cep cliente *****************************************/
function buscaCep(cep){
    $.ajax({
        data: {cep:cep},
        type: 'POST',
        dataType: 'JSON',
        url:url+'/clientes/buscaCep',
        beforeSend: function(){

        },
        success: function(result)
        {
            $('#Mun').val(result.localidade);
            $('#Ender').val(result.logradouro);
            $('#Bairro').val(result.bairro);
            $('#Uf').val(result.uf);
        }
    });

}

/*****************************busca cnpj*****************************************/
function buscaCnpj(cnpj){
    $.ajax({
        data: {cnpj:cnpj},
        type: 'POST',
        dataType: 'JSON',
        url:url+'/clientes/buscaCnpj',
        beforeSend: function(){
            Swal({
                title: 'Aguarde consultado dados!',
                type: 'warning'
            })
        },
        success: function(result)
        {
            console.log(result)
            if(result){
                $('input#Razao').val(result.razao_social);
                $('input#Cep').val(result.cep);
                $('input#Ender').val(result.logradouro+','+result.numero);
                $('input#Bairro').val(result.bairro);
                $('input#Mun').val(result.municipio);
                $('input#Uf').val(result.uf);
                if(result.telefones){
                    $('input#Fone').val(result.telefones[0].ddd+'' +result.telefones[0].numero);
                }
                if(result.QSA){
                    $('input#Cont').val(result.QSA[0].nome_socio);
                }
                $('input#Email').val(result.email.toLowerCase());
            }
        },
        complete:function(){
            Swal.close();
        }
    });
}

function atualizaCards(){
    $.ajax({
        data: '',
        type: 'post',
        url:url+'/projetos/atualizaCard',
        dataType: 'JSON',
        error: function(result){
            // console.log(result)
        },
        success: function(result)
        {
            $('#span-nrOrcamento').html(0);
            $('#span-nrAprovado').html(0);
            $('#span-nrFinanceiro').html(0);
            $('#span-nrExecucao').html(0);
            $('#span-nrConcluido').html(0);
            $('#span-nrAgendamento').html(0);

            $.each(result, function(i, val){
                if(val.status=='Orçamento'){
                    $('#span-nrOrcamento').html(val.qtd)
                }else if(val.status=='Em Aprovação'){
                    $('#span-nrAprovado').html(val.qtd)
                }else if(val.status=="Financeiro"){
                    $('#span-nrFinanceiro').html(val.qtd)
                }else if(val.status=='Agendamento'){
                    $('#span-nrAgendamento').html(val.qtd)
                }else if(val.status=='Execução'){
                    $('#span-nrExecucao').html(val.qtd)
                }else if(val.status=='Concluído'){
                    $('#span-nrConcluido').html(val.qtd)
                }
            });
        }

    })
}


/***********************************Menu************************************ */
function cadastrarMenu(dados, route, type) {
    var title = 'Cadastro alterado com sucesso!';
    if (type == 'POST') {
        title = 'Cadastro efetuado com sucesso!';
    }
    var tipo = 'success';
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url: url + route,
        beforeSend:function(){
            $(document).find('.salvar').prop('disabled', true)
        },
        success: function (result) {
            if (result != "success") {
                title = "Cadastro não efetuado";
                tipo = 'error';
            }
            $('input').val('');
            Swal({
                title: title,
                type: tipo,
                timer: 3000
            })

            if (tipo == 'success') {
                window.location.replace(url + '/menu');
            };
        },
        complete:function(){
            $(document).find('.salvar').prop('disabled', false)
        }
    })
}
function liberaMenuDisponivel()
{
    var usuario = $(document).find('#usuario').val();
    var dados = {
        'usuario': usuario
    };
    var route = '/menu/disponivel'
    var linhas = '';
    $.ajax({
        data: dados,
        type: 'post',
        dataType: 'JSON',
        url: url + route,
        beforeSend : function(){
            linhas = '';
            $('#menuDisponivel').html('');
            swal({
                title: 'Aguarde!',
                type: 'warning',
                html: '<strong>Efetuando busca</strong>',
                onOpen: () => {
                    swal.showLoading()
                }
            })
        },
        success: function (result) {
            linhas = '';
            classe = '';
            $.each(result, function (i, val) {
                if(val.tipo=='Título'){
                    classe='negrito';
                }else{
                    classe='paragrafo';
                };
                var id = 0;
                (val.selecionado=="checked")?id = val.selecionadoId : id=val.disponivelId
                linhas += '<tr>';
                    linhas += '<td class="'+classe+'"><button class="btn btn-link" value="'+val.disponivelId+'">'+val.ordem+'-'+val.descricao+'</button></td>';
                    linhas += '<td>';
                        linhas += '<label class="switch" >';
                            linhas += '<input type="checkbox" class="disponivel" id="protrang" name="protrang" '+val.selecionado+' value="'+id+'">';
                            linhas += '<span class="slider round"></span>';
                        linhas += '</label>';
                    linhas += '</td>';
                linhas += '</tr>';
            })

        },
        complete:function(){
            $('#menuDisponivel').html(linhas);
            swal.close();
        }
    })
}

function removeMenuLiberado()
{
    var usuario = $(document).find('#usuario').val();
    var dados = {
        'usuario': usuario
    };
    var route = '/menu/menuLiberado'
    var linhas = '';
    $.ajax({
        data: dados,
        type: 'post',
        dataType: 'JSON',
        url: url + route,
        beforeSend : function(){
            linhas = '';
            $('#menuLiberado').html('');
            swal({
                title: 'Aguarde!',
                type: 'warning',
                html: '<strong>Efetuando busca</strong>',
                onOpen: () => {
                    swal.showLoading()
                }
            })
        },
        success: function (result) {
        },
        complete:function(){
            $('#menuLiberado').html(linhas);
            swal.close();
        }
    })
}

function addMenuUsuario(disponivelId,usuario){
    var dados = {
        'usuario': usuario,
        'disponivelId' : disponivelId
    };
    var route = '/menu/addMenuUsuario'
    $.ajax({
        data: dados,
        type: 'post',
        dataType: 'JSON',
        url: url + route,
        complete:function(){
            liberaMenuDisponivel();
            removeMenuLiberado();
        }
    })
}
function removeMenuUsuario(liberadoId){
    var dados = {
        'liberadoId' : liberadoId
    };
    var route = '/menu/removeMenuUsuario'
    $.ajax({
        data: dados,
        type: 'post',
        dataType: 'JSON',
        url: url + route,
        complete:function(){
            liberaMenuDisponivel();
            removeMenuLiberado();
        }
    })
}


/***********************************cadastrar************************************ */
function cadastrar(dados,route,type,origem){
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend:function(){
            $(document).find('.salvar').prop('disabled', true)
        },
        success: function(result)
        {
            console.log(result);
            Swal.fire({
                title   : result.title,
                type    : result.type,
                html    : result.html,
                timer   : result.timer,
            }).then(() => {
                    if(result.acao=="voltar"){
                        if(dados.page){
                            origem = origem+'?page='+dados.page
                        }
                        window.location.replace(url+'/'+origem);

                    }else if(result.acao=="atualizar"){
                        window.location.reload();
                    }else if(result.acao=="limpar"){
                        $('.limpar').val('');
                        $('select').trigger("chosen:updated");
                    }

            });
        },
        complete: function(result){
            $(document).find('.salvar').prop("disabled",false);
        }
    })
}


/***********************************clientes************************************ */
function cadastrarCliente(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){

        },
        error: function(result)
        {
           // console.log(result)
        },
        success: function(result)
        {
            if(result=='success' || result.success===true){
                $('input').val('');
                Swal({
                    title: title,
                    type: 'success',
                    timer:3000
                })
                if(type!='POST'){
                    window.location.replace(url+'/clientes');
                };
            }
        }
    })
}
/***********************************Projetos************************************ */
function cadastrarProjeto(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }
    var centroCustoFiltro = dados['centroCusto'];
    var clienteFiltro = dados['cliente'];
    var nrFiltro = dados['nr'];

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){

        },
        error: function(result)
        {
            console.log(result)
        },
        success: function(result)
        {
            if(result!="success"){
                title="Cadastro não efetuado";
                tipo = 'error';
            }
            $('#no_apto').val('');
            $('#Desc_apto').val('');
            $('#cod_cli').val('');
            $('#no_vagas_garagem').val('');
            $('#m2').val('');
            $('#vl_negociado').val('');
            $('#vlrPermuta').val('');
            $('#cubs').val('');
            $('#indicador').val('');
            $('#Vlr_comissao').val('');
            $('#dt_reserva').val('');
            $('#vlrPermuta').val('');
            $('#Status').val('');
            $('#arquiteto').val('');
            $('#arquiteto_contato').val('');
            $('#arquiteto_fone').val('');
            $('#designer').val('');
            $('#designer_contato').val('');
            $('#designer_fone').val('');
            $('#Servico').val('');
            $('#DataEnvio').val('');
            $('#TipoEnvio').val('');
            $('#DataRetorno').val('');
            $('#obs').html('');

            Swal({
                title: title,
                type: 'success',
                timer:1000
            })
            if(type!='POST'){
                window.location.replace(url+'/projetos?cliente='+clienteFiltro+'&centroCusto='+centroCustoFiltro+'&nr='+nrFiltro);
            };
        }
    })
}
/***********************************ca************************************ */
function cadastrarCa(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){

        },
        error: function(result)
        {
            console.log(result)
        },
        success: function(result)
        {
            // console.log(result);
            $('input').val('');

            Swal({
                title: title,
                type: 'success',
                timer:3000
            })
            if(type!='POST'){
                window.location.replace(url+'/ca');
            };
        }
    })
}

/***********************************prod************************************ */
function cadastrarProd(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        success: function(result)
        {
            if(result!='error'){
                Swal({
                    title: title,
                    type: 'success',
                    timer:1500
                })
                // $('input').val('');
                // $('select').val('');

                if(type!='POST'){
                    window.location.replace(url+'/prod');
                };
            }else{
                console.log(result);
            }
        }
    })
}

/***********************************prodNF************************************ */
function cadastrarProdNF(dados,route,type,Key){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        success: function(result)
        {
            $('#modalProd').modal('hide');
            $(document).find('#Produto'+Key).val(result);
            if(result!='error'){
                Swal({
                    title: title,
                    type: 'success',
                    timer:500
                })
            }
        },
        complete: function(){
            ConsultarTodosProduto();
        }
    })
}


/***********************************ConsultarProduto************************************ */
function ConsultarTodosProduto(){
    var route = url+'/nfc/ConsultaTodosProduto'
    var dados={
        };
    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:route,
        success: function(result)
        {
            $('select.Produto').html('');
            $.each(result, function(i, value) {
                $('select.Produto').append($('<option>').text(value.Produto).attr('value', value.Id));
            });
            $(this).trigger('chosen:updated');
        Swal({
                title: "Aguarde atualizando!",
                type: 'warning',
                timer:2500
            })

        }
    })
}

/***********************************ConsultarProdutoFornecedor************************************ */
function ConsultarProdutoFornecedor(ProdutoId,codfor,pro_cod_xml){
    var route = url+'/nfc/ConsultaProdutoFornecedor'
    var dados={
            'ProdutoId' : ProdutoId
            ,'codfor'   : codfor
            ,'pro_cod_xml':pro_cod_xml
        };

    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:route,
        success: function(result)
        {

        }
    })

}

/***********************************cub************************************ */
function cadastrarCub(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){

        },
        error: function(result)
        {
            // console.log(result)
        },
        success: function(result)
        {
            // console.log(result);
            $('input').val('');

            Swal({
                title: title,
                type: 'success',
                timer:3000
            })
            window.location.replace(url+'/cub');
        }
    })
}

/***********************************servico************************************ */
function cadastrarServico(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){

        },
        error: function(result)
        {
            // console.log(result)
        },
        success: function(result)
        {
            // console.log(result);
            $('input').val('');

            Swal({
                title: title,
                type: 'success',
                timer:3000
            })
            window.location.replace(url+'/servico');
        }
    })
}

/***********************************Alteracao************************************ */
function cadastrarAlteracao(dados,route,type,idProjeto){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }
    var centroCustoFiltro = dados['centroCusto'];
    var clienteFiltro = dados['cliente'];
    var nrFiltro = dados['nr'];
    var Statusfiltro = dados['Status'];
    var tipo = 'success';

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        success: function(result)
        {
            var status = 'Orçamento';
            var orcamento = result['id_reserva'];
            enviaEmail(orcamento,status);


            if(result['success']!="success"){
                title="Cadastro não efetuado";
                tipo = 'error';
            }else{
                $('input').val('');
                $('select').val('');
                $('textarea').html('');
            }

            Swal({
                title: title,
                type: tipo,
                timer:3000
            })

            if(Statusfiltro){
                window.location.replace(url+'/projetos/alteracao?cliente='+clienteFiltro+'&centroCusto='+centroCustoFiltro+'&nr='+nrFiltro+'&Status='+Statusfiltro);
            }else{
                window.location.replace(url+'/projetos/alteracaoApto/'+idProjeto+'?cliente='+clienteFiltro+'&centroCusto='+centroCustoFiltro+'&nr='+nrFiltro)+'&Status=';
            }
        }
    })
}

function cadastrarAlteracaoCusto(dados,route,type,idProjeto,idAlteracao,idCusto){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }
    var centroCustoFiltro = dados['centroCusto'];
    var clienteFiltro = dados['cliente'];
    var nrFiltro = dados['nr'];
    var StatusFiltro = dados['Status'];

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        error: function(result)
        {
            console.log(result)
        },
        success: function(result)
        {
            if(type!='POST'){
                Swal({
                    title: title,
                    type: 'success',
                    timer:1000
                })
                setTimeout(function(){
                    if(StatusFiltro){
                        window.location.replace(url+'/projetos/custo/'+idAlteracao+'/'+idProjeto+'?cliente='+clienteFiltro+'&centroCusto='+centroCustoFiltro+'&nr='+nrFiltro+'&Status='+Status);
                    }else{
                        window.location.replace(url+'/projetos/custo/'+idAlteracao+'/'+idProjeto+'?cliente='+clienteFiltro+'&centroCusto='+centroCustoFiltro+'&nr='+nrFiltro+'&Status=');
                    }
                },1000)
            }else{
                $('#produto').val('');
                $('#qtd').val('');
                $('#und').val('');
                $('#qtd').val('');
                $('#total').val('');
                Swal({
                    title: title,
                    type: 'success',
                    timer:1000
                })
                location.reload();
            }
        }
    })
}

/***********************************consulta se ja existe nota de Compra*************** */
function consultaNfFornecedor(fornecedor,nota){
    var dados= {
        'fornecedor' :fornecedor,
        'nota':nota
    }
    var route = '/nfc/consultaNotaCompra'

    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:url+route,
        success: function(result)
        {
            if(result>=1){
                Swal({
                    title: 'Atenção',
                    type: 'warning',
                    text: 'Nota já cadastrada para esse fornecedor',
                    timer:2000
                })

            }
        }
    })
}

/***********************************Notas de Compras************************************ */
function cadastrarNota(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    var $btn = $('.salvar');

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){
            // bloqueia o botão
            $btn.prop('disabled', true)
                .text('Salvando...');
        },
        error: function(result)
        {
            console.log(result)
        },
        success: function(result)
        {
            console.log(result);
            $('input').val('');
            $('select').val('');
            if(result!=1){
                Swal({
                    title: title,
                    type: 'success',
                    timer:2000
                })
                setTimeout(function(){
                    window.open(url+'/nfc/autorizacaoPdf/'+dados['nrNota']+'/'+dados['fornecedor'], '_blank');
                    window.location.replace(url+'/nfc');
                },2000)
            }else{
                Swal({
                    title: 'Erro no cadastro',
                    type: 'error',
                    timer:3000
                })

            }
        },

        complete: function(){
            // libera o botão novamente
            $btn.prop('disabled', false)
                .text('Salvar');
        }

    })
}

/***********************************ConsultarProduto************************************ */
function ConsultarProduto(ProdutoId,Key){
    var route = url+'/nfc/ConsultaProduto'
    var dados={
        'ProdutoId':ProdutoId
        ,'Key':Key
        };

    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:route,
        success: function(result)
        {
            vl_unt = result[0].vl_unt;
            vl_unt=formCurrency.format(vl_unt).replace('R$','');
            $('#und'+Key).val(result[0].und);
            $('#ultimo'+Key).val(vl_unt);
            $('.ultimoVlr'+Key).val(vl_unt);
            $('#prodes'+Key).val(result[0].Produto);
        }
    })
}

function somaTotalItens(){
    /****************  preenche total *******************************/
    var totalGeral = 0;
    var vlrTotalNf =$('#vlrTotalNf').val();
    var vlrDesconto =$('#vlrDesconto').val();
    var vlrDespesas =$('#vlrDespesas').val();


    if(!vlrTotalNf){vlrTotalNf='0,00';};
    if(!vlrDesconto){vlrDesconto='0,00';};
    if(!vlrDespesas){vlrDespesas='0,00';};

    vlrTotalNf  = parseFloat(vlrTotalNf);
    vlrDesconto = parseFloat(vlrDesconto);
    vlrDespesas = parseFloat(vlrDespesas);


    vlrTotalNf+=(vlrDesconto);

    $('input.total').each(function(){
        var valorTotal =$(this).val();
        if(!valorTotal){valorTotal='0,00';};
        valorTotal = parseFloat(valorTotal);

        totalGeral+=valorTotal
    });

    if(vlrTotalNf!=totalGeral){
        $("#total-geral-div").css("background-color","#dc3545ab");
    }else{
        $("#total-geral-div").css("background-color","#00800082");

    }

    totalGeral=formCurrency.format(totalGeral).replace('R$','');
    $('div#total-geral-div').html(totalGeral);
    $('input#total_geral').val(totalGeral);


}

function somaTotalFin(){
    /****************  preenche total *******************************/
    let total_geral = $('#valor_saldo').val();// busca valo da soma da função somaTotalItens()
    let total_geral_fin = $('#total_geral_fin').val(); // busca valor da tela do financeiro campo total_geral_fin
    if(!total_geral){total_geral=total_geral_fin;}; // verifica se não tem valor na função então pega o valor do campo
    if(!total_geral){total_geral='0,00'}; // se não achar nada coloca 0,00
    total_geral = parseFloat(total_geral.replace(/\./g,'').replace(',','.') ) ;
    let totalGeralFin =0;
    let valorTotalFin = 0;
    $('input.valorDpl').each(function(){
        let valorTotalFin =$(this).val();
        if(!valorTotalFin){
            $(this).val(total_geral-totalGeralFin);
            valorTotalFin='0.00';
        };
        // valorTotalFin = parseFloat(valorTotalFin.replace(/\./g,'').replace(',','.') );
        valorTotalFin = parseFloat(valorTotalFin);
        totalGeralFin+=valorTotalFin
    });

    if(totalGeralFin!=total_geral){
        $("#total-geral-div-fin").css("background-color","#dc3545ab");
    }else{
        $("#total-geral-div-fin").css("background-color","#00800082");

    }
    totalGeralFin=formCurrency.format(totalGeralFin).replace('R$','');
    $('div#total-geral-div-fin').html(totalGeralFin);
}

function colocaChosen(){
    $(document).find('select').not('.sem-chosen').chosen();
}

/***********************************BDI************************************ */
function atualizaBDI(dados,type,route){
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
    })
}

/***********************************BDI************************************ */
function atualizaImposto(dados,type,route){
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
    })
}


/***********************************Status************************************ */
function atualizaStatus(dados,type,route){
    var status = '';
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        success:function(result){
            orcamento = result.orcamento
            status = result.status
            enviaEmail(orcamento,status);
            location.reload();
        }
    })

}
/***********************************enviaEmail************************************ */
function enviaEmail(orcamento,status){
    var route = '/projetos/email'
    var type = 'POST'

    if(status=='Orçamento' || status=='Agendamento'){
        email = 'regiane@werkempreendimentos.com.br;claudemir@plannersolucoes.com.br';
        // email = 'claudemir@plannersolucoes.com.br';
        nome = 'Engenheira Regiane';
    }else if(status=='Em Aprovação' || status=='Execução'){
        email = 'projetos2@werkempreendimentos.com.br;projetos3@werkempreendimentos.com.br;claudemir@plannersolucoes.com.br';
        // email = 'claudemir@plannersolucoes.com.br;claudemir@plannersolucoes.com.br';
        nome = 'Arquiteta Stefanie;Arquiteta Thatiane'
    }else if(status=='Financeiro' || status=='Concluído sem Financeiro'){
        email = 'financeiro@werkempreendimentos.com.br;claudemir@plannersolucoes.com.br';
        // email = 'claudemir@plannersolucoes.com.br';
        nome = 'Financeiro';
    }

    var dados= {
        'email'     : email
        ,'nome'     : nome
        ,'status'   : status
        ,'orcamento':orcamento
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
    })

}


/**************************calculo saldo custo ********************************* */
function atualizaSaldoCusto(){
    var sumCusto=0;
    var valor = 0;
    var link = $('.linkNovoSaldo').attr('href');
    $('input:checkbox:checked').each(function(){
        valor = $(this).parent().parent().find('.custo').html();
        if(valor === undefined){ return; } // checkbox que nao e de custo (ex.: filtros de modais) nao pode abortar o script da pagina
        valor = parseFloat(valor.replace('.','').replace(',','.'))
        sumCusto+= valor;
    })
    link+='&Valor='+sumCusto
    $('.novoSaldo').html(formCurrency.format(sumCusto).replace('R$',''));
    $('.linkNovoSaldo').attr('href',link);

}

/*********************************** Financeiro Alteração ************************************ */
function cadastrarFinanceiroAlteracao(dados,route,type,Status){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        error: function(result)
        {
            console.log(result)
        },
        success: function(result)
        {
            // console.log(result);
            var status = 'Agendamento';
            var orcamento = '';
            enviaEmail(orcamento,status);
            if(result=='success'){
                $('input').val('');
                $('select').val('');
                Swal({
                    title: title,
                    type: 'success',
                    timer:2000
                })
                setTimeout(function(){
                    // window.open(url+'/nfc/autorizacaoPdf/'+dados['nrNota']+'/'+dados['fornecedor'], '_blank');
                        window.location.replace(url+'/projetos/alteracaoFinanceiro?cliente=&centroCusto=&nr=&Status='+Status+'&Financeiro=N');
                },0)
            }
        }
    })
}

/*********************************** copiarAlteracao(nrAlteracao); ************************************ */
function copiarAlteracao(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){

        },
        error: function(result)
        {
        },
        success: function(result)
        {
            location.reload();
            $('input#nrAlteracao').val('');
            Swal({
                title: title,
                type: 'success',
                timer:2000
            })
        }
    })
}

/*********************************** Busca Produto ************************************ */
var buscaProdutoSeq = 0;
function BuscaProduto(dados,route,type){
    var minhaBusca = ++buscaProdutoSeq; // resposta antiga (tecla anterior) nao sobrescreve nem soma na lista

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function()
        {
            linhas='';
            // $('.returnProduto').html(linhas);

        },
        success: function(result)
        {
            if(minhaBusca !== buscaProdutoSeq){ return; }
            var linhas = '';
            $.each(result, function(i,val){
                linhas+='<tr>';
                linhas+='<td><button type="button" class="btn btn-info fa fa-check selecionaProduto" value="'+val.Id+'"></button></td>';
                linhas+='<td>'+val.Id+'</td>';
                    linhas+='<td>'+val.descricao+' ( '+val.und+' )</td>';
                linhas+='</tr>';
            })
            $('.returnProduto').html(linhas)
        }
    })
}

function BuscaUndNota(dados){
    var route = '/nfc/consultaUndModal'
    var type = 'POST'

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function()
        {
            linhas='';

        },
        success: function(result)
        {
            var linhas = '';
            $.each(result, function(i,val){
                linhas+='<tr>';
                linhas+='<td><button type="button" class="btn btn-info fa fa-check selecionaUnd" undId="'+val.und+'" fatorUnd="'+val.fator+'" operadorUnd="'+val.operador+'"  value="'+val.und+'"></button></td>';
                linhas+='<td>'+val.Id+'</td>';
                    linhas+='<td>'+val.und+'</td>';
                linhas+='</tr>';
            })
            $('.returnUnd').html(linhas)
        }
    })
}

function conversaoNfEntrada(dados,route,type,id_prod,und,fator,operador,Key){
    console.log(dados,route,type);
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        complete: function()
        {
            $('#modalConversao').modal('hide');
            $(document).find('#UndNota'+Key).attr('idundnota',id_prod);
            $(document).find('#UndNota'+Key).attr('fatorund',fator);
            $(document).find('#UndNota'+Key).attr('operadorund',operador);
            $(document).find('#UndNota'+Key).val(und);
        }
    })
}


function consultaDiario(route,type)
{
    var cc = $(document).find('#cc').val();
    var apto = $(document).find('#apto').val();
    var linhas = '';
    var dados = {
        'cc' : cc
        ,'apto' :apto
    }
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        success: function (result) {
            linhas = '';
            $.each(result, function (i, val) {
                data = new Date(val.data);
                dataFormatada = data.toLocaleDateString('pt-BR', {timeZone: 'UTC'});
                linhas += '<tr>';
                    linhas += '<td align="center">'+dataFormatada+'</td>';
                    linhas += '<td>'+val.texto+'</td>';
                    linhas += '<td>'+val.anexo+'</td>';
                linhas += '</tr>';
            })
            $('.returnDados').html(linhas);
        }
    })
}

/***********************************requisicao************************************ */
function cadastrarRequisicao(dados,route,type){
    var title = 'Cadastro alterado com sucesso!';
    if(type == 'POST'){
        title = 'Cadastro efetuado com sucesso!';
    }

    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){

        },
        error: function(result)
        {
            console.log(result)
        },
        success: function(result)
        {
            if(result=="Success"){
                $('.limpar').val('');
                $('#data').focus();
                Swal({
                    title: title,
                    type: 'success',
                    timer:1000
                })
            }else{
                Swal({
                    title: 'Erro ao cadastrar',
                    type: 'error',
                    timer:3000
                })

            }
        }
    })
}


function  servicoObra(origem)
{
    var empreendimento = $(document).find('#cc').val();
    var servico = $(document).find('#servico').val();
    var unidade = $(document).find('#unidade').val();
    let status = $(document).find('#status').val();
    var dados = {
        'empreendimento': empreendimento
        ,'servico'      : servico
        ,'unidade'      : unidade
        ,'origem'       : origem
        ,'status'       : status
    }
    var route = '/projetos/servicosObra'
    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){
            swal({
                title: 'Aguarde!',
                type: 'warning',
                html: '<strong>Efetuando busca</strong>',
                onOpen: () => {
                    swal.showLoading()
                }
            })
        },
        success: function (result) {
            linhas = '';
            $.each(result, function (i, val) {
                var riscado = '';
                if(val.status=="Cancelado"){
                    riscado="riscado";
                };
                let obs = val.obs.replace(/(?:\r\n|\r|\n)/g, '<br />');
                // console.log(obs)

                linhas += '<tr class="'+riscado+'">';
                    linhas += '<td>'+val.Id+'</td>';
                    linhas += '<td>'+val.Ca+'</td>';
                    linhas += '<td>'+val.no_apto+'</td>';
                    linhas += '<td>'+val.cliente+'</td>';
                    linhas += '<td>'+val.Tipo+'</td>';
                    linhas += '<td>'+val.servico+'</td>';
                    linhas += '<td><b><i>'+val.descricao+'</i></b></br>'+obs+'</td>';
                    linhas += '<td>'+val.status+'</td>';
                    linhas += '<td align="right">'+formCurrency.format(val.vlr_alteracao)+'</td>';
                    if(val.status!="Cancelado"){
                        linhas += '<td align="center">';
                            linhas += '<a class="cor-digiliza" href="'
                                linhas +="orcamentoAnexo/"+val.Id+"/"+val.CodCa+""
                                linhas +='" target="_blank">'
                                linhas += '<i class="fa fa-download"></i>&nbsp;&nbsp;&nbsp;'
                            linhas += '</a>'
                        linhas += '</td>';
                    }else{
                        linhas +='<td></td>'
                    }
                    linhas += '<td align="center">'+val.cobranca_gerada+'</td>';
                linhas += '</tr>';
            })
            $('.returnDados').html(linhas);
        },
        complete:function(){
            swal.close();
        }

    })
}

function grupo_sub_grupo()
{
    var grupo = $(document).find('#grupo').val()

    var route = url+'/prod/grupo_subGrupo'
    var dados={
            'grupo' : grupo
        };
    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:route,
        success: function(result)
        {
            $('select.SubGrupo').html('');
            $.each(result, function(i, value) {
                $('select.SubGrupo').append($('<option>').text(value.sub_des).attr('value', value.sub_cod));
            });
            $(document).find('.SubGrupo').trigger('chosen:updated');
        },
        complete: function()
        {
            // swal.close();
        }
    })

}

function geraPercelasFinanceiro(qtd_parcelas,total_geral_fin,vlr_parcela,nrNota)
{
    // let d = new Date(2019, 3, 3); // ou new Date() para a data atual
    let primeiroVencimento =  $(document).find('#primeiroVencimento').val();
    let date= new Date(primeiroVencimento+' 00:00:00');

    $(document).find('.sectionFin').html('');
    var html = '';
    var mNew = 0;
    var vlr_cub = $(document).find('#vlr_cub').val();
    var vlr_moeda = $(document).find('#moeda_cotacao').val();
    for (let i = 0; i <= qtd_parcelas-1; i++) {
        (i==0)?mNew=0:mNew=1;
        console.log(i,mNew);
        let futureDate = new Date(date.setMonth(date.getMonth() +mNew ));
        let novaData=futureDate.toLocaleDateString().split('/');

        futureDate = novaData[2]+'-'+novaData[1]+'-'+novaData[0]
        var parcela = nrNota+'/'+(i+1) ;
        var vl_parcela = (total_geral_fin/qtd_parcelas).toFixed(2)
        var vl_parcela_cub = vl_parcela / vlr_cub
        var vl_parcela_moeda = vl_parcela / vlr_moeda

        html +='<div class="sectionFin" >'
            html +='<div class="row parcelas">'
                html +='<div class="form-group col-md-2 fonte-10">'
                    html +='<input type="date" class="form-control fonte-10" id="vencimento'+i+'" name="vencimento[]" value="'+futureDate+'">'
                html +='</div>'
                html +='<div class="form-group col-md-1 fonte-10">'
                    html +='<input type="text" class="form-control fonte-10 dpl" id="dpl'+i+'" name="dpl[]" value="'+parcela+'" autocomplete="off">'
                html +='</div>'
                html +='<div class="form-group col-md-2 fonte-10">'
                    html +='<input type="number" class="form-control fonte-10 right valorDpl" id="valorDpl'+i+'" name="valorDpl[]" step="any" value="'+vl_parcela+'" autocomplete="off">'
                html +='</div>'
                html +='<div class="form-group col-md-1 fonte-10">'
                    html +='<input type="number" class="form-control fonte-10 right valor_em_cub" id="valor_em_cub'+i+'" name="valor_em_cub[]" step="any" value="'+vl_parcela_cub+'" autocomplete="off">'
                html +='</div>'
                html +='<div class="form-group col-md-1 fonte-10">'
                    html +='<input type="number" class="form-control fonte-10 right valor_em_moeda" id="valor_em_moeda'+i+'" name="valor_em_moeda[]" step="any" value="'+vl_parcela_moeda+'" autocomplete="off">'
                html +='</div>'

                html +='<div class="form-group col-md-1 fonte-10">'
                    html +='<select class="form-control fonte-10" id="Lanc" name="Lanc[]">'
                        html +='<option value="CONTA">CONTA</option>'
                        html +='<option value="CAIXA">CAIXA</option>'
                    html +='</select>'
                html +='</div>'
                html +='<div class="form-group col-md-2">'
                    html +='<textarea type="text" class="form-control fonte-10" id="obsDpl'+i+'" name="obsDpl[]"  maxlength="199" autocomplete="off">Parcela '+(i+1)+'/'+qtd_parcelas+'</textarea>'
                html +='</div>'
                html +='<div class="form-group col-md-2 fonte-10">'
                    html +='<button type="button" name="add-Servico[]" id="addItem'+i+'" value="" class="btn btn-outline-primary btn-sm addsectionFin fas">'
                        html +='<span class="fas fa-plus"></span>'
                    html +='</button>'
                        html +='&nbsp;'
                    html +='<button type="button" name="delServico" id="minusItem'+i+'" value="" class="btn btn-outline-danger btn-sm removeFin fas">'
                    html +='<span class="fas fa-minus"></span>'
                html +='</div>'
            html +='</div>'
        html +='</div>'
    }
    $(document).find('.sectionFin').html(html);
}

function cadastrarFinanceiroApto(dados,route,type,Status,projeto,empreendimento,codCli){
    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:url+route,
        success: function(result)
        {
            if(result=='success'){
                Swal({
                    title: result.permuta_codigo ? 'Financeiro e permuta cadastrados!' : 'Parcelas Cadastradas!',
                    html: result.permuta_codigo ? ('Controle: '+result.permuta_codigo+'<br>Entrada: #'+result.entrada_id+'<br>Saída: #'+result.saida_id) : '',
                    type: 'success',
                    timer:1500
                }).then(function() {
                    window.close();
                    window.opener.location.reload();
                })
            }
        }
    })
}

function valorMonetarioParaNumero(valor, padrao){
    if(typeof padrao === 'undefined'){
        padrao = 0;
    }

    if(valor === null || typeof valor === 'undefined' || valor === ''){
        return padrao;
    }

    if(typeof valor === 'number'){
        return isFinite(valor) ? valor : padrao;
    }

    valor = String(valor).trim().replace(/\./g,'').replace(',','.');
    var numero = parseFloat(valor);

    return isFinite(numero) ? numero : padrao;
}

function calculaSaldoFinUnidade(){
    var $totalGeralFin = $(document).find('#total_geral_fin');

    // O id vlrPermuta existe em outras telas. Sem o total financeiro,
    // este nao e o formulario de parcelamento da unidade.
    if(!$totalGeralFin.length){
        return;
    }

    var total_geral_fin = valorMonetarioParaNumero($totalGeralFin.val(),0);
    var valor_entrada   = valorMonetarioParaNumero($(document).find('#valor_entrada').val(),0);
    var valor_reforcos  = valorMonetarioParaNumero($(document).find('#valor_reforcos').val(),0);
    var vlrPermuta      = valorMonetarioParaNumero($(document).find('#vlrPermuta').val(),0);
    var vlr_cub         = valorMonetarioParaNumero($(document).find('#vlr_cub').val(),0);
    var vlr_moeda       = valorMonetarioParaNumero($(document).find('#moeda_cotacao').val(),0);

    var vlrCubEntrada   = vlr_cub > 0 ? valor_entrada/vlr_cub : 0;
    var vlrCubReforco   = vlr_cub > 0 ? valor_reforcos/vlr_cub : 0;
    var vlrMoedaEntrada = vlr_moeda > 0 ? valor_entrada/vlr_moeda : 0;
    var vlrMoedaReforco = vlr_moeda > 0 ? valor_reforcos/vlr_moeda : 0;
    var saldo = total_geral_fin-valor_entrada-valor_reforcos-vlrPermuta;

    $(document).find('.valorDpl').val(saldo);
    $(document).find('.valorDplEntrada').val(valor_entrada);
    $(document).find('.vlrCubEntrada').val(vlrCubEntrada);
    $(document).find('.vlrMoedaEntrada').val(vlrMoedaEntrada);
    $(document).find('.valorDplReforco').val(valor_reforcos);
    $(document).find('.vlrCubReforco').val(vlrCubReforco);
    $(document).find('.vlrMoedaReforco').val(vlrMoedaReforco);

    saldo = formCurrency.format(saldo).replace('R$','');
    $(document).find('#valor_saldo').val(saldo);
}

function localizaNfDevolucao(dtI,dtF,fornecedor,Nota){
    var route = url+'/nfc/localizaNfDevolucao'
    var dados={
            'dtI'           : dtI
            ,'dtF'          : dtF
            ,'fornecedor'   : fornecedor
            ,'Nota'         : Nota

        };
    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:route,
        beforeSend: function(){
            $(document).find('tbNfDevolucao >tbody').html('');
            Swal({ title: 'Localizando a nota…', text: 'Aguarde.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); } });
        },
        error: function(){
            Swal({ title: 'Não foi possível localizar a nota', type: 'error' });
        },
        success: function(result)
        {
            Swal.close();
            let linha = '';
            $.each(result, function(i,val){
                if(val.itemDevolvido=="N"){
                    let qtd  = val.qtd;
                    let unt = val.vl_unt
                    qtd = formCurrency.format(qtd).replace('R$','');
                    unt = formCurrency.format(unt).replace('R$','');
                    linha +='<tr>'
                            linha +='<td>'+val.produto+'</td>'
                        linha +='<td align="right">'+qtd+'</td>'
                        linha +='<td align="right">'+unt+'</td>'
                        linha +='<td align="right"><input class="semBorda right calcVlrDevItem" step="any" type="number" nf_id="'+val.Id+'" id="qtdDev'+val.item_id+'" name="qtdDev[]" valUnt="'+val.vl_unt+'"  value="" min="0"></td>'
                        linha +='<td align="right"><input class="semBorda right soma-valor" type="number" step="any" id="vlrDev'+val.item_id+'" name="vlrDev[]" value="" min="0"></td>'
                    linha +='</tr>'
                }
            })
            linha +='<tr bgcolor="#F3F3F3">'
                linha +='<td colspan="3">TOTAL</td>'
                linha +='<td></td>'
                linha +='<td  align="right"><input class="semBorda right" type="number" step="any" id="somaValor" name="somaValor" value="" min="0" readonly></td>'
            linha +='</tr>'
            $(document).find('#tbNfDevolucao >tbody').html(linha);
        }
    })
}

function devolverNfDevolucao(dados){
    let type = 'POST'
    let route= '/nfc/devolucaoStore'
    Swal({ title: 'Gerando a devolução…', text: 'Aguarde.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); } });
    $.ajax({
        data: dados,
        type: type,
        dataType: 'JSON',
        url:url+route,
        success: function(result)
        {
            if(result=='success'){
                Swal({
                    title: 'Dados gerados com sucesso!',
                    type: 'success',
                    timer:5000
                })
            }else{
                Swal({
                    title: 'Atenção',
                    type: 'error',
                    html: result
                })

            }
        },
        error:function(){
            Swal({ title: 'Não foi possível gerar a devolução', type: 'error' });
        },
        complete:function(xhr, status){
            if(status !== 'success'){ return; }
            window.location.reload();
            $(document).find('tbNfDevolucao >tbody').html('');
        }
    })
}

function localizaVeririfcaNfDevolucao(dados){
    let route= '/nfc/veririfcaNfDevolucao'

    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){
            $(document).find('tbNfDevolucao >tbody').html('');
        },
        success: function(result)
        {
            console.log(result);
            let linha = '';
            $.each(result, function(i,val){
                let vl_total  = val.vl_total;
                vl_total = formCurrency.format(vl_total).replace('R$','');
                linha +='<tr>'
                    linha +='<td>'+val.Razao+'</td>'
                    linha +='<td>'+val.Ca+'</td>'
                    linha +='<td align="center">'+val.nr_nota+'</td>'
                    linha +='<td align="right">'+vl_total+'</td>'
                    linha +='<td  align="center"><button class="btn btn-warning btn-sm fonte-10 baixaDevolucao" nf_id="'+val.Id+'"><span class="fas fa-check"></span> Baixar</button></td>';
                linha +='</tr>'
            })
            $(document).find('#tbNfDevolucao >tbody').html(linha);
        }
    })
}

function calculo_cub(){
    // Lê os campos
    const vlrNegociadoStr = $(document).find('#vl_negociado').val(); // ex.: "1.000.000,00"
    const vlrCub          = $(document).find('#vlrCub').val();        // pode vir "3.250,00" ou "3250.00"

    const vlrNegociado = parseBRNumber(vlrNegociadoStr);
    // const vlrCub       = parseBRNumber(vlrCubStr);

    // Validações
    if (isNaN(vlrNegociado) || isNaN(vlrCub)) {
        // Se algum for inválido, limpa o resultado
        $(document).find('input#cubs').val('');
        return;
    }
    if (vlrCub === 0) {
        // Evita divisão por zero
        $(document).find('input#cubs').val('');
        return;
    }

    const cubs = vlrNegociado / vlrCub;
    console.log(vlrNegociado , vlrCub)

    // Defina quantas casas deseja exibir (ex.: 2 casas)
    const cubsFmt = formatBRNumber(cubs, 4, 4); // altere para (0, 2) ou (2, 4) se preferir

    $(document).find('input#cubs').val(cubsFmt);

}$

function buscaVlrCub(){
    let ano             = $(document).find('#anoCub').val();
    let mes             = $(document).find('#mesCub').val();
    let moeda_id        = $(document).find('#moeda_id').val();
    let total_geral_fin = $(document).find('#total_geral_fin').val();
    let total_geral_cub = $(document).find('#total_geral_cub').val();
    total_geral_fin = total_geral_fin.replaceAll('.','').replaceAll(',','.');

    let route= '/projetos/buscaValorCub'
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
        beforeSend: function(){
        },
        success: function(result)
        {
            if(result.success == true){
                $(document).find('#vlr_cub').val(result.valor_cub)
                $(document).find('#moeda_cotacao').val(result.moeda)
                $(document).find('#cub_cotacao').val(result.valor_cub)

                $(document).find('#mostraValorCub').html(formCurrency.format(result.valor_cub).replace('R$',''))
                $(document).find('#mostraMesCub').html(result.mes)
                $(document).find('#mostraAnoCub').html(result.ano)

                total_geral_cub   = total_geral_fin/result.valor_cub
                $(document).find('#total_geral_cub').val(formCurrency.format(total_geral_cub).replace('R$',''))

                total_geral_moeda = total_geral_fin/result.moeda
                $(document).find('#total_geral_moeda').val(formCurrency.format(total_geral_moeda).replace('R$',''))


                $(document).find('#mostraValorMoeda').html(formCurrency.format(result.moeda).replace('R$',''))
                $(document).find('#mostraMesMoeda').html(result.mes)
                $(document).find('#mostraAnoMoeda').html(result.ano)


            }else{
                Swal({
                    title: 'Atenção!',
                    type: 'warning',
                    html: result.message,
                    timer:2000
                })
            }
        }
    })

}

function controleRecebimento(ca,apto){
    let route= '/financeiro/controleRecebimentoDados'
    let dados = {
        'ca'    : ca
        ,'apto' : apto
    }

    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){
            $("#tbodyParcelas").html('');
            Swal({
                title: 'Aguarde consultado dados!',
                type: 'warning',
            })
        },
        success: function(result)
        {
            Swal.close();
            console.log(result);
            if(result){
                $(document).find('.controleRecebimentoCliente').html(result.reserva.Razao)
                $(document).find('.controleRecebimentoCorretor').html()
                $(document).find('.controleRecebimentoApto').html(result.reserva.Desc_apto)
                $(document).find('.controleRecebimentoGaragem').html(result.reserva.no_vagas_garagem)
                $(document).find('.controleRecebimentoCub').html(result.valorCub)
                $(document).find('.controleRecebimentoBaseCub').html(result.dataCub)
                $(document).find('.controleRecebimentoValor').html(result.valor)
                $(document).find('.controleRecebimentoValorMoeda').html(result.valorEmCub)
            }
            if(result.fluxo){
                let linhas = "";

                // Percorre o array 'fluxo'
                $.each(result.fluxo, function (i, item) {

                    linhas += `
                        <tr>
                            <td>${item.Dpl}</td>
                            <td align="center">${dataBrasil(item.DataVenc)}</td>
                            <td align="right"></td>
                            <td align="right">${item.valor_em_cub.toLocaleString('pt-BR', {minimumFractionDigits: 4})}</td>
                            <td align="right">${item.Valor.toLocaleString('pt-BR', {minimumFractionDigits: 2})}</td>
                            <td align="center">${dataBrasil(item.DataPagto)}</td>
                            <td align="right">${item.valor_do_cub.toLocaleString('pt-BR', {minimumFractionDigits: 4})}</td>
                        </tr>
                    `;
                });

                // Insere as linhas no tbody
                $("#tbodyParcelas").html(linhas);
            }
        }
    })

}

function listaRecebimentoDados(ca,ano,mes){
    let route= '/financeiro/listaRecebimentoDados'
    let dados = {
        'ca'   : ca
        ,'ano' : ano
        ,'mes' : mes
    }

    $.ajax({
        data: dados,
        type: 'POST',
        dataType: 'JSON',
        url:url+route,
        beforeSend: function(){
            $("#tbodyParcelas").html('');
            Swal({
                title: 'Aguarde consultado dados!',
                type: 'warning',
            })
        },
        success: function(result)
        {
            Swal.close();
            console.log(result.fluxo);

            if(result.fluxo){
                let linhas = "";
                $.each(result.fluxo, function (i, item) {
                    linhas += `
                        <tr>
                            <td align="center">${item.DataVenc.split('-').reverse().join('/')}</td>
                            <td align="center">${item.id_reserva ? `<a href="#" class="ru-abrir-planilha" data-ca="${ca}" data-reserva="${item.id_reserva}" title="Abrir planilha da unidade"><i class="fas fa-table"></i> ${item.no_apto ?? '-'}</a> <a href="${url}/projetos/editar/${item.id_reserva}" target="_blank" title="Abrir cadastro da unidade"><i class="fas fa-external-link-alt"></i></a>` : '-'}</td>
                            <td align="">${item.Razao}</td>
                            <td align="center">${(item.tipo_envio)??''}</td>
                            <td align="right">${(item.valor_em_cub ?? 0).toLocaleString('pt-BR', {minimumFractionDigits: 3})}</td>
                            <td align="right">${(item.Valor??0).toLocaleString('pt-BR', {minimumFractionDigits: 2})}</td>
                            <td align="right">${item.Dpl.split('/')[1]}/${item.maxDpl.split('/')[1]}</td>
                            <td align="center">${dataBrasil(item.DataPagto)}</td>
                        </tr>
                    `;
                });

                // Insere as linhas no tbody
                $("#tbodyParcelas").html(linhas);
                let totQtd = 0, totVlr = 0;
                $.each(result.fluxo, function (i, item) { totQtd += Number(item.valor_em_cub || 0); totVlr += Number(item.Valor || 0); });
                $("#tfootParcelas").html(`<tr><th colspan="4" style="text-align:right">Total (${result.fluxo.length} parcelas)</th><th style="text-align:right">${totQtd.toLocaleString('pt-BR', {minimumFractionDigits: 3})}</th><th style="text-align:right">${totVlr.toLocaleString('pt-BR', {minimumFractionDigits: 2})}</th><th colspan="2"></th></tr>`);
            }
        }
    })
}
