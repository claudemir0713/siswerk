@extends('layouts.model')
@section('content')
    <div class="nfn">
    <div class="nfm-head">
        <div>
            <h1>Nova nota de compra</h1>
            <p>Entrada manual ou importada de XML. A conta fica somente no cabeçalho da nota.</p>
        </div>
        <div class="nfm-actions">
            <button type="button" class="nfm-btn light" data-toggle="modal" data-target="#modalNfcXml">
                <i class="fa fa-file-code"></i> Importar XML
            </button>
            <a class="nfm-btn light" href="{{ route('nfc.listAll') }}"><i class="fas fa-list"></i> Notas</a>
        </div>
    </div>
    <form action=""  id="cadastro-nfc"  method="post" class="nfm-card nfn-form" data-base="{{ session('base') }}">
        @csrf
        <input type="hidden" name="route" id="route" value="/nfc/store">
        <input type="hidden" name="type" id="type" value="POST">
        <input type="hidden" name="type" id="dtFechamento" value="{{session('fechamento')}}">

        <div class="nfn-bar" id="nfnBar">
            <div class="nfn-bar-item"><small>Fornecedor</small><b id="nfnBarForn">—</b></div>
            <div class="nfn-bar-item"><small>Nota</small><b id="nfnBarNota">—</b></div>
            <div class="nfn-bar-item"><small>Origem</small><b id="nfnBarOrigem"><span class="nfm-badge manual">Manual</span></b></div>
            <div class="nfn-bar-item"><small>Total a pagar</small><b id="nfnBarTotal">R$ 0,00</b></div>
            <div class="nfn-bar-item"><span class="nfn-status ok" id="nfnBarStatus">—</span></div>
        </div>

        <div class="nfn-tabs">
            <button type="button" class="nfn-tab on" data-pane="dados"><i class="fas fa-file-alt"></i> Dados da nota</button>
            <button type="button" class="nfn-tab" data-pane="itens"><i class="fas fa-boxes"></i> Produtos e itens <span class="nfn-count" id="nfnQtdItens"></span></button>
            <button type="button" class="nfn-tab" data-pane="financeiro"><i class="fas fa-credit-card"></i> Financeiro <span class="nfn-count" id="nfnQtdParc"></span></button>
            <button type="button" class="nfn-tab" data-pane="conferencia"><i class="fas fa-clipboard-check"></i> Conferência <span class="nfn-count warn" id="nfnQtdPend"></span></button>
        </div>

        <div class="nfn-layout">
        <div class="nfn-main">

        <div class="nfn-pane on" data-pane="dados">
            <div class="nfn-g">
                <div class="nfn-f nfn-s4">
                    <label for="fornecedor">Fornecedor</label>
                    <select class="form-control fonte-10" id="fornecedor" name="fornecedor">
                        <option value="">Selecione</option>
                        @foreach ($fornecedores as  $fornecedor)
                            <option value="{{$fornecedor['Cod']}}" {{ ($Cod==$fornecedor['Cod'])? 'selected' : '' }}>{{$fornecedor['Razao']}}</option>
                        @endforeach
                    </select>
                    <small class="nfn-msg" data-for="fornecedor"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="nrNota">Nr nota</label>
                    <input type="text" class="form-control fonte-10" id="nrNota" name="nrNota" value="{{$nf_nr}}">
                    <small class="nfn-msg" data-for="nrNota"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="dtEmissao">Data emissão</label>
                    <input type="date" class="form-control fonte-10" id="dtEmissao" name="dtEmissao" value="{{$dt_emissa}}">
                    <small class="nfn-msg" data-for="dtEmissao"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="dtChegada">Data chegada</label>
                    <input type="date" class="form-control fonte-10" id="dtChegada" name="dtChegada">
                    <small class="nfn-msg" data-for="dtChegada"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="nr_serie">Tipo</label>
                    <select class="form-control fonte-10" id="nr_serie" name="nr_serie">
                        <option value="">Selecione</option>
                        <option value="CONTA">Conta</option>
                        <option value="CAIXA">Caixa</option>
                    </select>
                </div>

                <div class="nfn-f nfn-s4">
                    <label for="Ca">Centro de custo</label>
                    <select class="form-control fonte-10" id="Ca" name="Ca">
                        <option value="">Selecione</option>
                        @foreach ($Cas as  $ca)
                            <option value="{{$ca['Cod']}}">{{$ca['Ca']}}</option>
                        @endforeach
                    </select>
                    <small class="nfn-msg" data-for="Ca"></small>
                </div>
                <div class="nfn-f nfn-s4">
                    <label for="Conta">Conta padrão (cabeçalho)</label>
                    <select class="form-control fonte-10" id="Conta" name="Conta">
                        <option value="">Selecione</option>
                        @foreach ($Contas as  $conta)
                            <option value="{{$conta['Cod']}}">{{$conta['Conta']}}</option>
                        @endforeach
                    </select>
                    <small class="nfn-msg" data-for="Conta"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="nfnOrigem">Origem</label>
                    <input type="text" class="form-control fonte-10" id="nfnOrigem" value="Manual" readonly tabindex="-1">
                </div>
                <div class="nfn-f nfn-s4" style="display:none" id="nfnBoxChave">
                    <label for="nfnChave">Chave da NF-e</label>
                    <input type="text" class="form-control fonte-10" id="nfnChave" readonly tabindex="-1">
                </div>

                <div class="nfn-f nfn-s3">
                    <label for="vlrTotalNf">Valor total dos itens</label>
                    <input type="number" step="any" class="form-control fonte-10 right" id="vlrTotalNf" name="vlrTotalNf" value="{{$Vlr}}">
                    <small class="nfn-msg" data-for="vlrTotalNf"></small>
                </div>
                <div class="nfn-f nfn-s3">
                    <label for="vlrDesconto">Valor descontos</label>
                    <input type="number" step="any" class="form-control fonte-10 right" id="vlrDesconto" name="vlrDesconto" value="{{$Vlr_desconto}}">
                </div>
                <div class="nfn-f nfn-s3">
                    <label for="vlrDespesas">Valor despesas</label>
                    <input type="number" step="any" class="form-control fonte-10 right" id="vlrDespesas" name="vlrDespesas">
                </div>
                <div class="nfn-f nfn-s3">
                    <label for="nfnCalcCampo">Total a pagar (calculado)</label>
                    <input type="text" class="form-control fonte-10 right nfn-calc" id="nfnCalcCampo" value="R$ 0,00" readonly tabindex="-1">
                </div>
            </div>
        </div>

        <div class="nfn-pane" data-pane="itens">
            <div class="nfn-tabela-rolagem">
            <div class="nfn-item-head nfn-item-grid">
                <div>Cód.</div><div>Produto</div><div>Und nota</div><div class="r">Qtd nota</div><div class="r">Fator</div><div>Und est.</div><div class="r">Qtd est.</div><div class="r">R$ unit.</div><div class="r">R$ total</div><div class="r">R$ último</div><div></div>
            </div>
            <div id="sectionItem">
                @if ($pro_cod)
                    @foreach ($pro_cod as $key=>$item)
                        @include('nfc.partials.nfcItemRow', ['k' => $key, 'd' => [
                            'pro' => $item, 'codfor' => $Cod, 'xml' => $pro_cod_xml[$key], 'desc' => $produto[$key],
                            'undXml' => $undXml[$key], 'undId' => ($conversao) ? $conversao->und : '', 'fator' => ($conversao) ? $conversao->fator : '', 'op' => ($conversao) ? $conversao->operador : '',
                            'qtdXml' => $qtdXml[$key], 'und' => $und[$key], 'qtd' => $qtd[$key], 'unt' => $unt[$key], 'total' => $total[$key],
                        ]])
                    @endforeach
                @else
                    @include('nfc.partials.nfcItemRow', ['k' => '', 'd' => []])
                @endif
            </div>
            </div>
            <div class="nfn-dica"><i class="fas fa-keyboard"></i> Produto: <b>F2</b> localiza, <b>Insert</b> cadastra · Und nota: <b>F2</b> lista conversões, <b>Insert</b> cria conversão (quando a quantidade de estoque está zerada).</div>
        </div>

        <div class="nfn-pane" data-pane="financeiro">
            <div class="nfn-parc-head nfn-parc-grid"><div>Vencimento</div><div>Duplicata</div><div class="r">Valor</div><div>Observação</div><div></div></div>
            <div id="sectionFin">
                @if ($nDup)
                    @foreach ($nDup as $key=>$item )
                        @include('nfc.partials.nfcParcelaRow', ['k' => $key, 'd' => ['venc' => $dVenc[$key], 'dpl' => $nDup[$key], 'valor' => $vDup[$key]]])
                    @endforeach
                @else
                    @include('nfc.partials.nfcParcelaRow', ['k' => '', 'd' => []])
                @endif
            </div>
            <div class="nfn-parc-total">
                <span>Total das parcelas</span>
                <div class="form-control fonte-10 right" id="total-geral-div-fin"></div>
                <span id="nfnParcDif" class="nfn-status ok">—</span>
            </div>
            <div style="display:none">
                <input type="hidden" name="total_geral" id="total_geral" value="">
                <div id="total-geral-div"></div>
            </div>
        </div>

        <div class="nfn-pane" data-pane="conferencia">
            <p class="nfm-sub">Confira os dados abaixo antes de salvar. Nada é gravado até clicar em <b>Salvar</b>.</p>
            <div id="nfnConferencia"></div>
        </div>

        </div>{{-- /nfn-main --}}

        <aside class="nfn-aside" id="nfnAside">
            <div class="nfn-aside-card">
                <div class="nfn-aside-btns">
                <button type="submit" name="sair" class="nfm-btn green salvar nfn-salvar-aside" id="nfnSalvar">
                    <span class="fas fa-save"></span> Salvar
                </button>
                <button type="button" name="sair" id="sair" value="" class="nfm-btn light nfn-sair-aside">
                    <span class="fa fa-door-open"></span> Sair
                </button>
                </div>
                <h4>Resumo da nota</h4>
                <table class="nfn-totais">
                    <tr><td>Total dos itens</td><td class="r" id="nfnSumItens">R$ 0,00</td></tr>
                    <tr><td>+ Despesas</td><td class="r" id="nfnSumDesp">R$ 0,00</td></tr>
                    <tr><td>− Descontos</td><td class="r" id="nfnSumDesc">R$ 0,00</td></tr>
                    <tr class="t"><td>Total calculado</td><td class="r" id="nfnSumCalc">R$ 0,00</td></tr>
                    <tr><td>Valor informado</td><td class="r" id="nfnSumInfo">R$ 0,00</td></tr>
                    <tr class="t"><td>Diferença</td><td class="r" id="nfnSumDif">R$ 0,00</td></tr>
                    <tr><td>Parcelas</td><td class="r" id="nfnSumParc">R$ 0,00</td></tr>
                    <tr class="t"><td>Dif. parcelas</td><td class="r" id="nfnSumParcDif">R$ 0,00</td></tr>
                </table>
                <ul class="nfn-alertas" id="nfnAlertas"></ul>
            </div>
        </aside>
        </div>{{-- /nfn-layout --}}
    </form>
    </div>{{-- /nfn --}}
    @include('nfc.modalProcProduto')
    @include('nfc.modalProcUndNota')
    @include('nfc.modalConversao')
    @include('nfc.modalCadastroProduto')
    @include('nfc.modalXmlImport')
    @include('nfc.nfcModernoAssets')
    @php $nfnJs = 'js/nfc/nfc-novo-moderno.js'; @endphp
    @push('scripts')
        <script src="{{ asset($nfnJs) }}?v={{ @filemtime(public_path($nfnJs)) }}"></script>
    @endpush

@push('scripts')
<script>
    $(document).ready(function(){
        $('button#sair').click(function(){
            $(location).attr('href',url+'/nfc');
        })

        $(document).on('blur','#nrNota',function(){
            let fornecedor = $(document).find('#fornecedor').val();
            if($(this).val()!="" && fornecedor!=""){
                $(document).find('.divXml').show()
            }else{
                $(document).find('.divXml').hide()
            }
        })
    })
/******************************** clone Item ******************************/
    var templateItem = $('#sectionItem .sectionItem:first').clone();
    //clear inputs
    templateItem.find("select").val('');
    templateItem.find("input").val('');
    templateItem.find('input.UndNota').attr({idundnota:'', fatorund:'', operadorund:''}); // linha nova nao herda conversao
    templateItem.find('.nfn-erro').removeClass('nfn-erro'); templateItem.find('.nfn-ped-tag').text('').removeAttr('data-ped'); templateItem.find('.nfn-pi,.nfn-pj').val(''); templateItem.find('.fundoVermelho').removeClass('fundoVermelho');

    //define counter
    var sectionsCountItem = $(document).find('.sectionItem').length;
    //add new section
    $('body').on('click', '.addsectionItem', function() {
        //increment
        sectionsCountItem++;
        //loop through each input
        var section = templateItem.clone().find(':input').each(function(){
            //set id to store the updated section number
            var newIdItem = this.id + sectionsCountItem;
            //update for label
            $(this).prev().attr('for', newIdItem);
            //update id
            this.id = newIdItem;

        }).end()

        //inject new section
        .appendTo('#sectionItem');
        colocaChosen();

        var Key = parseInt($(this).attr("id").replace(/\D/g, ''));
        if(isNaN(Key)){
            Key=1
        };
        Key ++;
        $(document).find('#Produto'+Key).focus();


        return false;
    });

    //remove section
    $('#sectionItem').on('click', '.removeItem', function() {
        var id = $(this).attr("id").replace(/[^\d]+/g,'');
        var  acao = 'del';
        if($(document).find('.sectionItem').length>1){
            $(this).parent().fadeOut(300, function(){
                //remove parent element (main section)
                $(this).parent().parent().remove();
                somaTotalItens();
                somaTotalFin();
                return false;
            })
        }
        return false;
    });


/******************************** clone parcela ******************************/
    var templateFin = $('#sectionFin .sectionFin:first').clone();
    //clear inputs
    templateFin.find("input").val('');
    templateFin.find('textarea').val('');
    var sectionsCountFin = $(document).find('.sectionFin').length;
    $('body').on('click', '.addsectionFin', function() {
        sectionsCountFin++;
        var section = templateFin.clone().find(':input').each(function(){
            var newIdFin = this.id + sectionsCountFin;
            $(this).prev().attr('for', newIdFin);
            this.id = newIdFin;
        }).end()
        .appendTo('#sectionFin');
        return false;
    });

    //remove section
    $('#sectionFin').on('click', '.removeFin', function() {
        var id = $(this).attr("id").replace(/[^\d]+/g,'');
        var  acao = 'del';
        if($(document).find('.sectionFin').length>1){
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
@endpush

@endsection
