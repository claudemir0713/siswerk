@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    <link rel="stylesheet" href="{{ asset('css/projetos-financeiro.css?v='.$version_css) }}">
    <link rel="stylesheet" href="{{ asset('css/projetos-financeiro-revisao.css?v='.$version_css.'-202609302100') }}">

    <form action="" id="cadastro-gravaFinanceiroApto" class="financeiro-unidade-form" method="post" onsubmit="return false;">

        @csrf
        <div class="financeiro-etapas"><span class="ativo"><i>✓</i> 1. Unidades selecionadas</span><span class="ativo"><i>✓</i> 2. Compor valores</span><span class="ativo"><i>3</i> 3. Montar e revisar parcelas</span></div>
        <div class="financeiro-resumo financeiro-resumo-editavel">
            <div class="venda"><small>Valor negociado</small><strong>R$ {{ number_format($vl_negociado,2,',','.') }}</strong><em>Valor total da negociação</em></div>
            <div class="permuta"><small>Permuta <b>✎ editável</b></small><label><span>R$</span><input id="resumoPermutaInput" value="{{number_format($vlrPermuta,2,',','.')}}" inputmode="decimal"></label><em>Pode ser ajustada antes da geração</em></div>
            <div class="entrada"><small>Entrada <b>✎ editável</b></small><label><span>R$</span><input id="resumoEntradaInput" value="0,00" inputmode="decimal"></label><em>Atualiza o card Entrada</em></div>
            <div class="reforco"><small>Reforços <b>✎ editável</b></small><label><span>R$</span><input id="resumoReforcoInput" value="0,00" inputmode="decimal"></label><em>Redistribui entre os reforços</em></div>
            <div class="parcelas"><small>Parcelas normais <b>✎ editável</b></small><label><span>R$</span><input id="resumoParcelasInput" value="{{number_format($vl_negociado-$vlrPermuta,2,',','.')}}" inputmode="decimal"></label><em>Atualiza o saldo parcelado</em></div>
        </div>
        <div id="financeiroConferenciaComposicao" class="financeiro-conferencia-composicao"><div><b>Conferência da composição</b><small>Negociado = Permuta + Entrada + Reforços + Parcelas</small></div><div><small id="financeiroCompostoTexto"></small><b id="financeiroDiferencaTexto">Diferença R$ 0,00</b></div></div>
        <input type="hidden" name="route" id="route" value="/projetos/gravaFinanceiroApto">
        <input type="hidden" name="type" id="type" value="POST">
        <input type="hidden"  name="centro_custo" id="centro_custo" value="{{$centro_custo}}">
        <input type="hidden"  name="cod_cli" id="cod_cli" value="{{$cod_cli}}">
        <input type="hidden"  name="grupo_id" id="grupo_id" value="{{$grupo_id}}">
        <input type="hidden"  name="moeda_id" id="moeda_id" value="{{$moeda->id}}">
        <input type="hidden"  name="moeda_cotacao" id="moeda_cotacao" value="{{$moedaPtax->valor}}">
        <input type="hidden"  name="cub_cotacao" id="cub_cotacao" value="{{$cubs->valor_cub,}}">

        <div class="row">
            <div class="form-group col-md-6" align="">
                <h5><i class="fa fa-credit-card"></i>
                    Financeiro -
                    <sub><sup><b><i><u>{{$empreendimento}} - {{$unidade}} - {{$cliente}}</u></i></b></sup></sub>
                </h5>
            </div>
            <div class="form-group col-md-1" align="">
                Ano
                <input type="text" class="form-control buscaVlrCub fonte-10" name="anoCub" id="anoCub" value="{{$cubs->ano}}">
            </div>
            <div class="form-group col-md-1" align="">
                Mês
                <input type="text" class="form-control buscaVlrCub fonte-10" name="mesCub" id="mesCub" max="12" min="1" value="{{$cubs->mes}}">
            </div>
            <div class="form-group col-md-4" align="">
                <h5 class="financeiro-cub-texto"><b><i>   ( Valor do Cub R$ <span id="mostraValorCub">{{number_format($cubs->valor_cub,2,',','.')}}</span>  em <span id="mostraMesCub">{{$cubs->mes}}</span>/<span id="mostraAnoCub">{{$cubs->ano}}</span> ) </i></b></h5>
                <input type="hidden" name="vlr_cub" id="vlr_cub" value="{{$cubs->valor_cub}}">

                <h5 class="financeiro-cub-texto"><b><i>   ( Valor <span id="mostrarmoeda">{{$moeda->moeda}}</span> R$ <span id="mostraValorMoeda">{{number_format($moedaPtax->valor,2,',','.')}}</span>  em <span id="mostraMesMoeda">{{$moedaPtax->mes}}</span>/<span id="mostraAnoMoeda">{{$moedaPtax->ano}}</span> ) </i></b></h5>
                <input type="hidden" name="vlr_cub" id="vlr_cub" value="{{$cubs->valor_cub}}">
            </div>
        </div>
        <div class="row financeiro-campos-principais">
            <div class="form-group col-md-2 conta-select-nativo-unico">
                Conta*:
                <select class="form-control fonte-10 sem-chosen" id="Conta" name="Conta">
                    <option value="">Selecione</option>
                    @foreach ($Contas as  $conta)
                        <option value="{{$conta['Cod']}}">{{$conta['Conta']}}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2">
                Data*:
                <input type="date" class="form-control fonte-10 dtEmissaoFinanceiro" id="dtEmissao" name="dtEmissao" value="{{date('Y-m-d')}}">
            </div>

            <div class="form-group col-md-2">
                Nota*:
                <input type="text" class="form-control fonte-10" id="nrNota" value="{{$NumNf[0]->NumNf}}" >
            </div>
            <div class="form-group col-md-2">
                R$ Negociado*:
                <input type="text" class="form-control fonte-10 right" id="total_geral_fin" name="total_geral_fin" value="{{number_format($vl_negociado,2,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                Cubs*:
                <input type="text" class="form-control fonte-10 right" id="total_geral_cub" name="total_geral_cub" value="{{number_format(($vl_negociado)/$cubs->valor_cub,4,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                {{$moeda->moeda}}*:
                <input type="text" class="form-control fonte-10 right" id="total_geral_moeda" name="total_geral_moeda" value="{{number_format(($vl_negociado)/$moedaPtax->valor,4,',','.')}}">
            </div>
        </div>
        <div class="row financeiro-valores-legado">
            <div class="form-group col-md-2">
                R$ Entrada:
                <input type="text" class="form-control fonte-10 right" id="valor_entrada" name="valor_entrada" value="0,00">
            </div>
            <div class="form-group col-md-2">
                R$ Reforços:
                <input type="text" class="form-control fonte-10 right" id="valor_reforcos" name="valor_reforcos" value="0,00">
            </div>
            <div class="form-group col-md-2">
                R$ Permuta:
                <input type="text" class="form-control fonte-10 right" id="vlrPermuta" name="vlrPermuta" value="{{number_format($vlrPermuta,2,',','.')}}">
            </div>

            <div class="form-group col-md-2">
                R$ Saldo:
                <input type="text" class="form-control fonte-10 right" id="valor_saldo" name="valor_saldo" value="{{number_format($vl_negociado - $vlrPermuta,2,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                Primeiro Vencimento*:
                <input type="date" class="form-control fonte-10 dtEmissaoFinanceiro" id="primeiroVencimento" name="primeiroVencimento" value="{{date('Y-m-d')}}">
            </div>
            <input type="hidden" id="qtd_parcelas" name="qtd_parcelas" value="1">

        </div>
        <div class="row">
            <div class="form-group col-md-3">
                <button type="submit" name="sair" class="btn btn-success btn-block salvar">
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

        <div id="financeiroPlanoFinal"></div>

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
                                <div class="form-group col-md-1 fonte-10">Moeda*</div>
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
                                            <input type="number" class="form-control fonte-10 right valor_em_moeda vlrMoedaEntrada" id="valor_em_MoedaEntrada" name="valor_em_moeda[]" step="any" value="" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <select class="form-control fonte-10" id="Lanc" name="Lanc[]">
                                                <option value="CONTA">CONTA</option>
                                                <option value="CAIXA">CAIXA</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-2">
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
                                <div class="form-group col-md-1 fonte-10">Moeda*</div>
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
                                            <input type="number" class="form-control fonte-10 right valor_em_moeda vlrMoedaReforco" id="valor_em_moedaReforco" name="valor_em_moeda[]" step="any" value="" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1">
                                            <select class="form-control fonte-10" id="Lanc" name="Lanc[]">
                                                <option value="CONTA">CONTA</option>
                                                <option value="CAIXA">CAIXA</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-2">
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
                                <div class="form-group col-md-1 fonte-10">Moeda*</div>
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
                                            <input type="number" class="form-control fonte-10 right valor_em_moeda" id="valor_em_moeda" name="valor_em_moeda[]" step="any" value="" autocomplete="off">
                                        </div>
                                        <div class="form-group col-md-1 fonte-10">
                                            <select class="form-control fonte-10" id="Lanc" name="Lanc[]">
                                                <option value="CONTA">CONTA</option>
                                                <option value="CAIXA">CAIXA</option>
                                            </select>
                                        </div>
                                        <div class="form-group col-md-2">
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
                            <div class="row total-parcelas-compacto">
                                <div class="form-group col-md-8">
                                    <h5>Total das parcelas <span aria-hidden="true">→</span></h5>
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
    
<div id="permutaBemCard" class="card mt-3 border-warning" style="display:{{ $vlrPermuta > 0 ? 'block' : 'none' }}"><div class="card-header bg-warning-light"><b><i class="fas fa-exchange-alt"></i> Dados do bem recebido em permuta</b><small class="d-block text-muted">Origem: financeiro desta venda. Estes dados gerarão a entrada, a saída e o controle do bem.</small></div><div class="card-body"><div class="row"><div class="form-group col-md-3 permuta-select-nativo-unico"><label>Tipo do bem*</label><select id="permuta_tipo_bem" class="form-control"><option value="">Selecione</option><option>Sala Comercial</option><option>Imóvel residencial</option><option>Terreno</option><option>Veículo</option><option>Máquina/Equipamento</option><option>Outro</option></select></div><div class="form-group col-md-6"><label>Descrição*</label><input id="permuta_descricao" class="form-control" maxlength="255"></div><div class="form-group col-md-3"><label>Conta de saída*</label><select id="permuta_conta_saida" class="form-control"><option value="">Selecione</option>@foreach($ContasDebito as $contaDebito)<option value="{{ $contaDebito->Cod }}" {{ $contaDebito->Cod == 104 ? 'selected' : '' }}>{{ $contaDebito->Cod }} - {{ $contaDebito->Conta }}</option>@endforeach</select></div><div class="form-group col-md-3"><label>Matrícula/Placa</label><input id="permuta_identificacao" class="form-control"></div><div class="form-group col-md-3"><label>Cartório/Identificação</label><input id="permuta_cartorio" class="form-control"></div><div class="form-group col-md-3"><label>Data de entrega</label><input id="permuta_data_entrega" type="date" class="form-control" value="{{ date('Y-m-d') }}"></div><div class="form-group col-md-3 permuta-select-nativo-unico"><label>Situação</label><select id="permuta_situacao" class="form-control"><option>Pendente de recebimento</option><option>Recebido</option><option>Disponível</option></select></div><div class="form-group col-md-8"><label>Endereço/Localização</label><input id="permuta_endereco" class="form-control"></div><div class="form-group col-md-4"><label>Referência da venda</label><input id="permuta_referencia" class="form-control" value="{{ $empreendimento }} - {{ $unidade }}"></div><div class="form-group col-md-12"><label>Observações</label><textarea id="permuta_observacoes" class="form-control" maxlength="1000"></textarea></div></div></div></div>
</form>



@endsection

@push('scripts')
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
<script src="{{ asset('js/projeto/projeto-loader.js?v='.$version_js) }}" data-versao="{{ $version_js }}"></script>
<script src="{{ asset('js/projeto/financeiro-unidade.js?v='.$version_js) }}"></script>
<script src="{{ asset('js/projeto/financeiro-revisao-layout.js?v='.$version_js.'-202609302100') }}"></script>
@endpush



