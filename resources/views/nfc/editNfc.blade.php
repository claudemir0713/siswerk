@extends('layouts.model')

@section('content')
    @php
        $nfnXml = null;
        try {
            if (\Illuminate\Support\Facades\Schema::connection(session('base'))->hasTable('nfc_xml')) {
                $nfnXml = \Illuminate\Support\Facades\DB::connection(session('base'))->table('nfc_xml')->where('id_nfc', $nfc->Id)->first();
            }
        } catch (\Throwable $e) { $nfnXml = null; }
        // itens ja vinculados a pedido: nr do pedido, quantidades e valor para a etiqueta da linha
        $nfnPedIds = collect($nfcItensCadastrados)->pluck('pedido_item_id')->filter()->unique()->values()->all();
        $nfnPedInfo = [];
        if ($nfnPedIds) {
            foreach (\Illuminate\Support\Facades\DB::connection(session('base'))->table('pedido_items as pi')->join('pedido as p', 'p.id', '=', 'pi.pedido_id')->whereIn('pi.id', $nfnPedIds)->get(['pi.id', 'pi.quantidade', 'pi.valor_total', 'p.nr_pedido']) as $x) {
                $nfnPedInfo[$x->id] = $x;
            }
        }
        // o banco guarda so o fator; o operador e deduzido de qtd (estoque) x qtd_xml (nota)
        $nfnOperador = function ($i) {
            $qx = (float) $i['qtd_xml']; $f = (float) $i['conversor']; $q = (float) $i['qtd'];
            if ($f > 0 && $qx > 0 && abs($qx / $f - $q) < 0.0001 && abs($qx * $f - $q) >= 0.0001) { return '/'; }
            return '*';
        };
    @endphp
    @if (session()->get('success'))
        <div class="alert alert-success">{{ session()->get('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="nfn">
    <div class="nfm-head">
        <div>
            <h1>Editar nota de compra</h1>
            <p>Nota {{ $nfc->nr_nota }} · a conta fica somente no cabeçalho da nota.</p>
        </div>
        <div class="nfm-actions">
            <a class="nfm-btn light" href="{{ route('nfc.listAll') }}"><i class="fas fa-list"></i> Notas</a>
        </div>
    </div>
    <form action="" id="cadastro-nfc" nome="cadastro-nfc" method="post" class="nfm-card nfn-form" data-modo="edicao" data-nfc="{{ $nfc->Id }}" data-base="{{ session('base') }}">
        @csrf
        @method('patch')
        <input type="hidden" name="route" id="route" value="/nfc/edit/{{$nfc->Id}}">
        <input type="hidden" name="type" id="type" value="PATCH">
        <input type="hidden" name="type" id="dtFechamento" value="{{session('fechamento')}}">

        <div class="nfn-bar" id="nfnBar">
            <div class="nfn-bar-item"><small>Fornecedor</small><b id="nfnBarForn">—</b></div>
            <div class="nfn-bar-item"><small>Nota</small><b id="nfnBarNota">—</b></div>
            <div class="nfn-bar-item"><small>Origem</small><b id="nfnBarOrigem"><span class="nfm-badge {{ $nfnXml ? 'info' : 'manual' }}">{{ $nfnXml ? 'XML' : 'Manual' }}</span></b></div>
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
                            <option value="{{$fornecedor['Cod']}}" {{ $nfc->id_fornecedor == trim($fornecedor['Cod']) ? 'selected' : '' }}>{{$fornecedor['Razao']}}</option>
                        @endforeach
                    </select>
                    <small class="nfn-msg" data-for="fornecedor"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="nrNota">Nr nota</label>
                    <input type="text" class="form-control fonte-10" id="nrNota" name="nrNota" value="{{ $nfc->nr_nota }}">
                    <small class="nfn-msg" data-for="nrNota"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="dtEmissao">Data emissão</label>
                    <input type="date" class="form-control fonte-10" id="dtEmissao" name="dtEmissao" value="{{ $nfc->dt_emissao }}">
                    <small class="nfn-msg" data-for="dtEmissao"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="dtChegada">Data chegada</label>
                    <input type="date" class="form-control fonte-10" id="dtChegada" name="dtChegada" value="{{ $nfc->dt_chegada }}">
                    <small class="nfn-msg" data-for="dtChegada"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="nr_serie">Tipo</label>
                    <select class="form-control fonte-10" id="nr_serie" name="nr_serie">
                        <option value="">Selecione</option>
                        <option value="CONTA" {{ $nfc->nr_serie == 'CONTA' ? 'selected' : '' }}>Conta</option>
                        <option value="CAIXA" {{ $nfc->nr_serie == 'CAIXA' ? 'selected' : '' }}>Caixa</option>
                    </select>
                </div>

                <div class="nfn-f nfn-s4">
                    <label for="Ca">Centro de custo</label>
                    <select class="form-control fonte-10" id="Ca" name="Ca">
                        <option value="">Selecione</option>
                        @foreach ($Cas as  $ca)
                            <option value="{{$ca['Cod']}}" {{ $nfc->id_centro_custo == trim($ca['Cod']) ? 'selected' : '' }}>{{$ca['Ca']}}</option>
                        @endforeach
                    </select>
                    <small class="nfn-msg" data-for="Ca"></small>
                </div>
                <div class="nfn-f nfn-s4">
                    <label for="Conta">Conta padrão (cabeçalho)</label>
                    <select class="form-control fonte-10" id="Conta" name="Conta">
                        <option value="">Selecione</option>
                        @foreach ($Contas as  $conta)
                            <option value="{{$conta['Cod']}}" {{ $nfc->id_conta == trim($conta['Cod']) ? 'selected' : '' }}>{{$conta['Conta']}}</option>
                        @endforeach
                    </select>
                    <small class="nfn-msg" data-for="Conta"></small>
                </div>
                <div class="nfn-f nfn-s2">
                    <label for="nfnOrigem">Origem</label>
                    <input type="text" class="form-control fonte-10" id="nfnOrigem" value="{{ $nfnXml ? 'XML' : 'Manual' }}" readonly tabindex="-1">
                </div>
                <div class="nfn-f nfn-s4" id="nfnBoxChave" style="{{ $nfnXml ? '' : 'display:none' }}">
                    <label for="nfnChave">Chave da NF-e</label>
                    <input type="text" class="form-control fonte-10" id="nfnChave" value="{{ $nfnXml->chave ?? '' }}" readonly tabindex="-1">
                </div>

                <div class="nfn-f nfn-s3">
                    <label for="vlrTotalNf">Valor total dos itens</label>
                    <input type="number" step="any" class="form-control fonte-10 right" id="vlrTotalNf" name="vlrTotalNf" value="{{ $nfc->vl_total }}">
                    <small class="nfn-msg" data-for="vlrTotalNf"></small>
                </div>
                <div class="nfn-f nfn-s3">
                    <label for="vlrDesconto">Valor descontos</label>
                    <input type="number" step="any" class="form-control fonte-10 right" id="vlrDesconto" name="vlrDesconto" value="{{ $nfc->vl_desconto }}">
                </div>
                <div class="nfn-f nfn-s3">
                    <label for="vlrDespesas">Valor despesas</label>
                    <input type="number" step="any" class="form-control fonte-10 right" id="vlrDespesas" name="vlrDespesas" value="{{ $nfc->vl_despesas }}">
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
                @forelse($nfcItensCadastrados as $key => $i)
                    @include('nfc.partials.nfcItemRow', ['k' => $key, 'd' => [
                        'pro' => $i['id_produto'], 'desc' => $i['produto'],
                        'undXml' => $i['und_xml'], 'undId' => $i['und_xml'],
                        'fator' => ((float) $i['conversor'] > 0) ? (float) $i['conversor'] : '', 'op' => ((float) $i['conversor'] > 0) ? $nfnOperador($i) : '',
                        'qtdXml' => $i['qtd_xml'], 'und' => $i['und'], 'qtd' => $i['qtd'], 'unt' => $i['vl_unt'], 'total' => $i['total'],
                        'pedido_item_id' => $i['pedido_item_id'] ?? '',
                        'pedido_tag' => isset($nfnPedInfo[$i['pedido_item_id'] ?? 0]) ? json_encode(['id' => (int) $i['pedido_item_id'], 'nr' => $nfnPedInfo[$i['pedido_item_id']]->nr_pedido, 'pedida' => (float) $nfnPedInfo[$i['pedido_item_id']]->quantidade, 'unit' => (float) $nfnPedInfo[$i['pedido_item_id']]->quantidade > 0 ? round($nfnPedInfo[$i['pedido_item_id']]->valor_total / $nfnPedInfo[$i['pedido_item_id']]->quantidade, 4) : 0], JSON_UNESCAPED_UNICODE) : '',
                    ]])
                @empty
                    @include('nfc.partials.nfcItemRow', ['k' => '', 'd' => []])
                @endforelse
            </div>
            </div>
            <div class="nfn-dica"><i class="fas fa-keyboard"></i> Produto: <b>F2</b> localiza, <b>Insert</b> cadastra · Und nota: <b>F2</b> lista conversões, <b>Insert</b> cria conversão (quando a quantidade de estoque está zerada).</div>
        </div>

        <div class="nfn-pane" data-pane="financeiro">
            <div class="nfn-parc-head nfn-parc-grid"><div>Vencimento</div><div>Duplicata</div><div class="r">Valor</div><div>Observação</div><div></div></div>
            <div id="sectionFin">
                @forelse($ContasPagar as $key => $ContaPagar)
                    @include('nfc.partials.nfcParcelaRow', ['k' => $key, 'd' => ['venc' => trim($ContaPagar['Vencimento']), 'dpl' => $ContaPagar['Dpl'], 'valor' => $ContaPagar['VlrDpl'], 'obs' => $ContaPagar['Obs']]])
                @empty
                    @include('nfc.partials.nfcParcelaRow', ['k' => '', 'd' => []])
                @endforelse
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
            <div class="nfn-anexos" id="nfnAnexos">
                <h5 class="nfn-h5"><i class="fas fa-paperclip"></i> DANFE / PDF da nota <small>(vários arquivos; não substituem o XML fiscal)</small></h5>
                <div id="nfnAnexosLista"></div>
                <button type="button" class="nfm-btn light sm" id="nfnAnexoBtn"><i class="fas fa-plus"></i> Anexar PDF</button>
                <input type="file" id="nfnAnexoFile" accept="application/pdf,.pdf" multiple style="display:none">
            </div>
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
            Key='0'
        };
        Key ++;
        Key='0'+Key;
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
    templateFin.find("textarea").val('');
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



