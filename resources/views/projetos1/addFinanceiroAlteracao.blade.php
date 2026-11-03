@extends('layouts.model')
@section('content')
    @if (session()->get('success'))
        <div class="alert alert-success">
            {{ session()->get('success') }}
        </div>
        <br/>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
        <br/>
    @endif
    {{-- {{dd($alteracao)}} --}}
    <form action=""  id="cadastro-financeiro-alteracao"  method="post">
        @csrf
        <input type="hidden" name="route" id="route" value="/projetos/gravaFinanceiroAlteracao">
        <input type="hidden" name="type" id="type" value="POST">
        <input type="hidden" name="codCli" id="codCli" value="{{$alteracao[0]->codCli}}">
        <input type="hidden" name="Status" id="Status" value="{{$alteracao[0]->status}}">
        <input type="hidden" name="Ca" id="Ca" value="{{$alteracao[0]->Cod}}">

        <div class="row">
            <div class="form-group col-md-12" align=""><h5><i class="fa fa-credit-card"></i>  Financeiro</h5></div>
        </div>
        <div class="row">
            <div class="form-group col-md-12" align="">
                <i>
                    <h5>{{$alteracao[0]->Razao}} - {{$alteracao[0]->Ca}}</h5>
                </i>
            </div>
        </div><hr>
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
                <input type="date" class="form-control" id="dtEmissao" name="dtEmissao" value="{{date('Y-m-d')}}">
            </div>

            <div class="form-group col-md-2">
                Nota*:
                <input type="text" class="form-control" id="nrNota" value="{{$NumNf[0]->NumNf}}" >
            </div>
            <div class="form-group col-md-2">
                Valor*:
                <input type="text" class="form-control" id="total_geral_fin" name="total_geral_fin" value="{{number_format($Valor,2,',','.')}}">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-3">Vencimento*</div>
            <div class="form-group col-md-2">Dpl*</div>
            <div class="form-group col-md-2">Valor*</div>
            <div class="form-group col-md-3">Obs</div>
        </div>
        <div id="sectionFin">
            <div class="sectionFin">
                <div class="row">
                    <div class="form-group col-md-3">
                        <input type="date" class="form-control vencimento" id="vencimento" name="vencimento[]" >
                    </div>
                    <div class="form-group col-md-2">
                        <input type="text" class="form-control" id="dpl" name="dpl[]" autocomplete="off">
                    </div>
                    <div class="form-group col-md-2">
                        <input type="number" class="form-control valorDpl" id="valorDpl" name="valorDpl[]" step="any" autocomplete="off">
                    </div>
                    <div class="form-group col-md-3">
                        <textarea type="text" class="form-control" id="obsDpl" name="obsDpl[]"  maxlength="199" autocomplete="off"></textarea>
                    </div>
                    <div class="form-group col-md-2">
                        <button type="button" name="add-Servico[]" id="addItem" value="" class="btn btn-outline-primary addsectionFin fas">
                            <span class="fas fa-plus"></span>
                        </button>
                        &nbsp;
                        <button type="button" name="delServico" id="minusItem" value="" class="btn btn-outline-danger removeFin fas">
                            <span class="fas fa-minus"></span>
                    </div>

                </div>
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-4">
                <h5>Total das parcelas -></h5>
            </div>
            <div class="form-group col-md-2">
                <h3><b><div class="form-control" id="total-geral-div-fin"></div></b></h3>
            </div>
        </div><hr>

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
    </form>



<script>
    $(document).ready(function(){
        var codCli = $('#codCli').val();
        $('button#sair').click(function(){
            $(location).attr('href',url+'/projetos/alteracaoFinanceiro?cliente=&centroCusto=&nr=&Status=Concluído&Financeiro=N');
        })
    })
/******************************** clone Item ******************************/
    var templateItem = $('#sectionItem .sectionItem:first').clone();
    //clear inputs
    templateItem.find("select").val('');
    templateItem.find("input").val('');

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

@endsection



