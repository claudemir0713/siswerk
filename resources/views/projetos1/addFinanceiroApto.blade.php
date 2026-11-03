@extends('layouts.model')
@section('content')
    <form action=""  id="cadastro-gravaFinanceiroApto"  method="post">

        @csrf
        <input type="hidden" name="route" id="route" value="/projetos/gravaFinanceiroApto">
        <input type="hidden" name="type" id="type" value="POST">
        <input type="hidden"  name="centro_custo" id="centro_custo" value="{{$centro_custo}}">
        <input type="hidden"  name="cod_cli" id="cod_cli" value="{{$cod_cli}}">
        <input type="hidden"  name="grupo_id" id="grupo_id" value="{{$grupo_id}}">
        <input type="hidden"  name="unidade" id="unidade" value="{{$unidade}}">
        <input type="hidden"  name="empreendimento" id="empreendimento" value="{{$empreendimento}}">
        <div class="row">
            <div class="form-group col-md-6" align="">
                <h5><i class="fa fa-credit-card"></i>
                    Financeiro -
                    <sub><sup><b><i><u>{{$empreendimento}} - {{$unidade}} - {{$cliente}}</u></i></b></sup></sub>
                </h5>
            </div>
            <div class="form-group col-md-1" align="">
                Ano Cub
                <input type="text" class="form-control buscaVlrCub fonte-10" name="anoCub" id="anoCub" value="{{$cubs->ano}}">
            </div>
            <div class="form-group col-md-1" align="">
                Mês Cub
                <input type="text" class="form-control buscaVlrCub fonte-10" name="mesCub" id="mesCub" max="12" min="1" value="{{$cubs->mes}}">
            </div>
            <div class="form-group col-md-4" align="">
                <h5><b><i>   ( Valor do Cub R$ <span id="mostraValorCub">{{number_format($cubs->valor_cub,2,',','.')}}</span>  em <span id="mostraMesCub">{{$cubs->mes}}</span>/<span id="mostraAnoCub">{{$cubs->ano}}</span> ) </i></b></h5>
                <input type="hidden" name="vlr_cub" id="vlr_cub" value="{{$cubs->valor_cub}}">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-3">
                Conta*:
                <select class="form-control" id="Conta" name="Conta">
                    <option value="">Selecione</option>
                    @foreach ($Contas as  $conta)
                        <option value="{{$conta['Cod']}}">{{$conta['Conta']}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-3">
                Data*:
                <input type="date" class="form-control dtEmissaoFinanceiro" id="dtEmissao" name="dtEmissao" value="{{date('Y-m-d')}}">
            </div>

            <div class="form-group col-md-2">
                Nota*:
                <input type="text" class="form-control" id="nrNota" value="{{$NumNf[0]->NumNf}}" >
            </div>
            <div class="form-group col-md-2">
                R$ Negociado*:
                <input type="text" class="form-control right" id="total_geral_fin" name="total_geral_fin" value="{{number_format($vl_negociado,2,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                Cubs*:
                <input type="text" class="form-control right" id="total_geral_cub" name="total_geral_cub" value="{{number_format(($vl_negociado)/$cubs->valor_cub,4,',','.')}}">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-2">
                R$ Entrada:
                <input type="text" class="form-control right" id="valor_entrada" name="valor_entrada" value="0,00">
            </div>
            <div class="form-group col-md-2">
                R$ Reforços:
                <input type="text" class="form-control right" id="valor_reforcos" name="valor_reforcos" value="0,00">
            </div>
            <div class="form-group col-md-2">
                R$ Permuta:
                <input type="text" class="form-control right" id="vlrPermuta" name="vlrPermuta" value="{{number_format($vlrPermuta,2,',','.')}}">
            </div>

            <div class="form-group col-md-2">
                R$ Saldo:
                <input type="text" class="form-control right" id="valor_saldo" name="valor_saldo" value="{{number_format($vl_negociado - $vlrPermuta,2,',','.')}}">
            </div>
            <div class="form-group col-md-3">
                Primeiro Vencimento*:
                <input type="date" class="form-control dtEmissaoFinanceiro" id="primeiroVencimento" name="primeiroVencimento" value="{{date('Y-m-d')}}">
            </div>
            <div class="form-group col-md-1">
                Parcelas*:
                <input type="number" class="form-control right" id="qtd_parcelas" name="qtd_parcelas" value="1" min="1">
            </div>

        </div>
        <div class="row">
            <div class="form-group col-md-3">
                <button type="submit" name="sair"  class="btn btn-success btn-block salvar">
                    <span class="fas fa-save"></span> Salvar
                </button>
            </div>
                <div class="form-group col-md-3">
                    <button type="button" name="sair" id="sair" value="" class="btn btn-danger btn-block">
                        <span class="fa fa-door-open"></span> Sair
                    </button>
                </div>
            </div>
        </div>

        <hr>
        <div class="row">
            <div class="form-group col-md-12">
                <div class="card">
                    <button class="btn card-header" type="button" data-toggle="collapse" data-target="#collapseEntrada" aria-expanded="true" aria-controls="collapseEntrada">
                        <h6><b><i>Entrada</i></b></h6>
                    </button>
                    <div class="collapse" id="collapseEntrada">
                        <div class="card-body">
                            <div class="row">
                                <div class="form-group col-md-2 fonte-10">Vencimento*</div>
                                <div class="form-group col-md-1 fonte-10">Dpl*</div>
                                <div class="form-group col-md-2 fonte-10">Valor*</div>
                                <div class="form-group col-md-1 fonte-10">Cubs*</div>
                                <div class="form-group col-md-1 fonte-10">Tipo*</div>
                                <div class="form-group col-md-3 fonte-10">Obs</div>
                            </div>
                            <div id="sectionFinEntrada">
                                <div class="sectionFinEntrada" >
                                    <div class="row Entrada">
                                        <div class="form-group col-md-2">
                                            <input type="date" class="form-control fonte-10" id="vencimentoEntrada" name="vencimento[]" value="{{ date('Y-m-d') }}">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <input type="text" class="form-control fonte-10 dpl" id="dplEntrada" name="dpl[]" value="{{$NumNf[0]->NumNf}}/E1" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-2">
                                            <input type="number" class="form-control fonte-10 right valorDplEntrada" id="valorDplEntrada" name="valorDpl[]" step="any" value="" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <input type="number" class="form-control fonte-10 right valor_em_cub vlrCubEntrada" id="valor_em_cubEntrada" name="valor_em_cub[]" step="any" value="" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <select class="form-control fonte-10" id="Lanc" name="Lanc[]">
                                                <option value="CONTA">CONTA</option>
                                                <option value="CAIXA">CAIXA</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-3">
                                            <textarea type="text" class="form-control fonte-10" id="obsDpl" name="obsDpl[]"  maxlength="199" autocomplete="off"></textarea>
                                        </div>
                                        <div class="form-group col-md-2">
                                            <button type="button" name="add-Servico[]" id="addItemEntrada" value="" class="btn btn-outline-primary btn-sm addsectionFinEntrada">
                                                <span class="fas fa-plus"></span>
                                            </button>
                                            &nbsp;
                                            <button type="button" name="delServico" id="minusItemEntrada" value="" class="btn btn-outline-danger btn-sm removeFinEntrada">
                                                <span class="fas fa-minus"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="form-group col-md-12">
                <div class="card">
                    <button class="btn card-header" type="button" data-toggle="collapse" data-target="#collapseReforco" aria-expanded="true" aria-controls="collapseReforco">
                        <h6><b><i>Reforço</i></b></h6>
                    </button>
                    <div class="collapse" id="collapseReforco">
                        <div class="card-body">
                            <div class="row">
                                <div class="form-group col-md-2 fonte-10">Vencimento*</div>
                                <div class="form-group col-md-1 fonte-10">Dpl*</div>
                                <div class="form-group col-md-2 fonte-10">Valor*</div>
                                <div class="form-group col-md-1 fonte-10">Cubs*</div>
                                <div class="form-group col-md-1 fonte-10">Tipo*</div>
                                <div class="form-group col-md-3 fonte-10">Obs</div>
                            </div>
                            <div id="sectionFinReforco">
                                <div class="sectionFinReforco" >
                                    <div class="row reforco">
                                        <div class="form-group col-md-2">
                                            <input type="date" class="form-control fonte-10" id="vencimentoReforco" name="vencimento[]" value="{{ date('Y-m-d') }}">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <input type="text" class="form-control fonte-10 dpl" id="dplReforco" name="dpl[]" value="{{$NumNf[0]->NumNf}}/R1" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-2">
                                            <input type="number" class="form-control fonte-10 right valorDplReforco" id="valorDplReforco" name="valorDpl[]" step="any" value="{{$vlrPermuta}}" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <input type="number" class="form-control fonte-10 right valor_em_cub vlrCubReforco" id="valor_em_cubReforco" name="valor_em_cub[]" step="any" value="" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <select class="form-control fonte-10" id="Lanc" name="Lanc[]">
                                                <option value="CONTA">CONTA</option>
                                                <option value="CAIXA">CAIXA</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-3">
                                            <textarea type="text" class="form-control fonte-10" id="obsDpl" name="obsDpl[]"  maxlength="199" autocomplete="off"></textarea>
                                        </div>
                                        <div class="form-group col-md-2">
                                            <button type="button" name="add-Servico[]" id="addItemReforco" value="" class="btn btn-outline-primary btn-sm addsectionFinReforco">
                                                <span class="fas fa-plus"></span>
                                            </button>
                                            &nbsp;
                                            <button type="button" name="delServico" id="minusItemReforco" value="" class="btn btn-outline-danger btn-sm removeFinReforco">
                                                <span class="fas fa-minus"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="form-group col-md-12">
                <div class="card">
                    <button class="btn card-header" type="button" data-toggle="collapse" data-target="#collapseParcelas" aria-expanded="true" aria-controls="collapseParcelas">
                        <h6><b><i>Parcelas</i></b></h6>
                    </button>
                    <div class="collapse" id="collapseParcelas" >
                        <div class="card-body">
                            <div class="row">
                                <div class="form-group col-md-2 fonte-10">Vencimento*</div>
                                <div class="form-group col-md-1 fonte-10">Dpl*</div>
                                <div class="form-group col-md-2 fonte-10">Valor*</div>
                                <div class="form-group col-md-1 fonte-10">Cubs*</div>
                                <div class="form-group col-md-1 fonte-10">Tipo*</div>
                                <div class="form-group col-md-3 fonte-10">Obs</div>
                            </div>
                            <div id="sectionFin">
                                <div class="sectionFin" >
                                    <div class="row parcelas">
                                        <div class="form-group col-md-2">
                                            <input type="date" class="form-control fonte-10" id="vencimento" name="vencimento[]" value="{{ date('Y-m-d') }}">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <input type="text" class="form-control fonte-10 dpl" id="dpl" name="dpl[]" value="{{$NumNf[0]->NumNf}}/1" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-2">
                                            <input type="number" class="form-control fonte-10 right valorDpl" id="valorDpl" name="valorDpl[]" step="any" value="{{$vl_negociado - $vlrPermuta}}" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <input type="number" class="form-control fonte-10 right valor_em_cub" id="valor_em_cub" name="valor_em_cub[]" step="any" value="" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <select class="form-control fonte-10" id="Lanc" name="Lanc[]">
                                                <option value="CONTA">CONTA</option>
                                                <option value="CAIXA">CAIXA</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-3">
                                            <textarea type="text" class="form-control fonte-10" id="obsDpl" name="obsDpl[]"  maxlength="199" autocomplete="off"></textarea>
                                        </div>
                                        <div class="form-group col-md-2">
                                            <button type="button" name="add-Servico[]" id="addItem" value="" class="btn btn-outline-primary btn-sm addsectionFin">
                                                <span class="fas fa-plus"></span>
                                            </button>
                                            &nbsp;
                                            <button type="button" name="delServico" id="minusItem" value="" class="btn btn-outline-danger btn-sm removeFin">
                                                <span class="fas fa-minus"></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="form-group col-md-8">
                                    <h5>Total das parcelas -></h5>
                                </div>
                                <div class="form-group col-md-2">
                                    <h3><b><div class="form-control right total-geral-div-fin1" id="total-geral-div-fin"></div></b></h3>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>



<script>
    $(document).ready(function(){
        let codCli = $('#cod_cli').val();
        let projeto = $('#grupo_id').val();
        let empreendimento = $('#centro_custo').val();

        $('button#sair').click(function(){
            $(location).attr('href',url+'/projetos/formListFinanceiroApto/projeto/empreendimento/cliente_id?projeto='+projeto+'&empreendimento='+empreendimento+'&cliente_id='+codCli);
        })
    })


/*****************************************************************************/

    function getMaxIdNumber(prefix) {
        let maxNum = 0;
        $('[id^="' + prefix + '"]').each(function() {
            let num = parseInt(this.id.replace(/\D/g, ''), 10);
            if (!isNaN(num) && num > maxNum) {
                maxNum = num;
            }
        });
        return maxNum;
    }


/******************************** clone parcela ******************************/
    let templateFin = $('#sectionFin .sectionFin:first').clone();
    // Limpa os inputs
    templateFin.find(".limpar").val('');
    let sectionsCountFin = $(document).find('.sectionFin').length;

    // Adicionar nova seção
    $('body').on('click', '.addsectionFin', function() {
        let nrDlp = $(document).find('#dpl' + sectionsCountFin).val();
        sectionsCountFin++;
        let section = templateFin.clone().find(':input').each(function() {
            // Exemplo de uso:
            let maxId = getMaxIdNumber('addItem'); // pega maior número dos IDs que começam com 'vencimento'
            let newIdFin = this.id.replace(/\d+$/, '') + (maxId + 1)

            $(this).prev().attr('for', newIdFin);
            this.id = newIdFin;

            if (newIdFin === 'vencimento' + sectionsCountFin) {
                let qtdMeses;
                if (nrDlp) {
                    const myArray = nrDlp.split('/');
                    qtdMeses = myArray[1];
                } else {
                    qtdMeses = 1;
                }
                let data = new Date($(this).val());
                data = new Date(data.setMonth(data.getMonth() + parseInt(qtdMeses)));
                data = data.toLocaleDateString();
                const myArray = data.split('/');
                data = (myArray[2] + '-' + myArray[1] + '-' + myArray[0]);
                $(this).val(data);
            }

            if (newIdFin === 'dpl' + sectionsCountFin) {
                if (!nrDlp) {
                    nrDlp = $(document).find('#dpl').val();
                }
                const myArray = nrDlp.split('/');
                $(this).val(myArray[0] + '/' + (parseInt(myArray[1]) + 1));
            }
        }).end().appendTo('#sectionFin');

        return false;
    });

    // Remover seção
    $('#sectionFin').on('click', '.removeFin', function() {
        if ($(document).find('.sectionFin').length > 1) {
            $(this).closest('.sectionFin').fadeOut(300, function() {
                $(this).remove();
                somaTotalFin();
            });
        }
        return false;
    });

/******************************** clone Reforço ******************************/
    let templateReforco = $('#sectionFinReforco .sectionFinReforco:first').clone();
    //clear inputs
    templateReforco.find(".limpar").val('');
    let sectionsCountReforco= $(document).find('.sectionFinReforco').length;
    $('body').on('click', '.addsectionFinReforco', function() {
        let nrDlp = $(document).find('#dplReforco'+sectionsCountReforco).val();
        sectionsCountReforco++;
        let section = templateReforco.clone().find(':input').each(function(){
            let newIdFin = this.id + sectionsCountReforco;
            $(this).prev().attr('for', newIdFin);
            this.id = newIdFin;
            if(newIdFin=='vencimentoReforco'+sectionsCountReforco){
                if(nrDlp){
                    const myArray = nrDlp.split('/');
                    qtdMeses = myArray[1];
                }else{
                    qtdMeses = 1;
                }
                let data = new Date($(this).val());
                data = new Date(data.setMonth(data.getMonth() + parseInt(qtdMeses)))
                data = data.toLocaleDateString()
                const myArray = data.split('/');
                data = (myArray[2]+'-'+myArray[1]+'-'+myArray[0]);
                $(this).val(data)
            };
            console.log(newIdFin)
            if(newIdFin=='dplReforco'+sectionsCountReforco){
                if(!nrDlp){
                    nrDlp  = $(document).find('#dplReforco').val();
                }
                const myArray = nrDlp.split('/R');
                $(this).val(myArray[0]+'/R'+ (parseInt(myArray[1])+1))
            };

        }).end()

        .appendTo('#sectionFinReforco');
        return false;
    });

    //remove section
    $('#sectionFinReforco').on('click', '.removeFinReforco', function() {
        let id = $(this).attr('id').replace(/[^\d]+/g,'');
        let  acao = 'del';
        if($(document).find('.sectionFinReforco').length>1){
            $(this).parent().fadeOut(300, function(){
                //remove parent element (main section)
                $(this).parent().parent().remove();
                somaTotalFin();
                return false;
            })
        }
        return false;
    });

/******************************** clone Entrada ******************************/
    let templateEntrada = $('#sectionFinEntrada .sectionFinEntrada:first').clone();
    //clear inputs
    templateEntrada.find(".limpar").val('');
    let sectionsCountEntrada = $(document).find('.sectionFinEntrada').length;
    $('body').on('click', '.addsectionFinEntrada', function() {
        let nrDlp = $(document).find('#dplEntrada'+sectionsCountEntrada).val();
        sectionsCountEntrada++;
        let section = templateEntrada.clone().find(':input').each(function(){
            let newIdFin = this.id + sectionsCountEntrada;
            $(this).prev().attr('for', newIdFin);
            this.id = newIdFin;
            if(newIdFin=='vencimentoEntrada'+sectionsCountEntrada){
                if(nrDlp){
                    const myArray = nrDlp.split('/');
                    qtdMeses = myArray[1];
                }else{
                    qtdMeses = 1;
                }
                let data = new Date($(this).val());
                data = new Date(data.setMonth(data.getMonth() + parseInt(qtdMeses)))
                data = data.toLocaleDateString()
                const myArray = data.split('/');
                data = (myArray[2]+'-'+myArray[1]+'-'+myArray[0]);
                $(this).val(data)
            };
            if(newIdFin=='dplEntrada'+sectionsCountEntrada){
                if(!nrDlp){
                    nrDlp  = $(document).find('#dplEntrada').val();
                }
                const myArray = nrDlp.split('/E');
                $(this).val(myArray[0]+'/E'+ (parseInt(myArray[1])+1))
            };

        }).end()

        .appendTo('#sectionFinEntrada');
        return false;
    });

    //remove section
    $('#sectionFinEntrada').on('click', '.removeFinEntrada', function() {
        let id = $(this).attr('id').replace(/[^\d]+/g,'');
        let  acao = 'del';
        if($(document).find('.sectionFinEntrada').length>1){
            $(this).parent().fadeOut(300, function(){
                //remove parent element (main section)
                $(this).parent().parent().remove();
                somaTotalFin();
                return false;
            })
        }
        return false;
    });


</script>

@endsection



