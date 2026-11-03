@extends('layouts.model')

@section('content')
    @if (session()->get('success'))
        <div class="alert alert-success">
            {{ session()->get('success') }}
        </div>
        <br/>
    @endif

    <div class="row">
        <div class="form-group col-md-8">
            <h3 class=""><i class="fa fa-pencil-ruler"></i> Unidade</h3>
        </div>
        <div class="form-group col-md-4">
            <div id="vlr_cub"> valor do cub para {{str_pad($cubs['mes'],2,'0',STR_PAD_LEFT).'/'.$cubs['ano'].' -> '.number_format($cubs['vlrCub'],2,',','.')}}</div>
        </div>
    </div>
    <form action=""  id="cadastro-projetos"  method="post">
        @csrf
        <div class="row">
            <div class="form-group col-md-4">
                *Empreendimento:
                <input type="hidden" name="route" id="route" value="/projetos/store">
                <input type="hidden" name="vlrCub" id="vlrCub" value="{{$cubs['vlrCub']}}">
                <input type="hidden" name="type" id="type" value="POST">
                <input type="hidden" id="usuario"  value="{{ Auth::user()->usuario }}">
                <input type="hidden" name="origem" id="origem" value="projetos?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}">

                <input type="hidden" id="filtroCliente"  value="{{$dataForm['cliente']}}">
                <input type="hidden" id="filtroCentroCusto"  value="{{$dataForm['centroCusto']}}">
                <input type="hidden" id="filtroNr"  value="{{$dataForm['nr']}}">
                <input type="hidden" id="filtroStatus"  value="{{$dataForm['Status']}}">


                <select id="centro_custo" name="centro_custo" class="form-control">
                    <option value="">Selecione</option>
                    @foreach ($centroCustos as $centroCusto)
                        <option value="{{ trim($centroCusto['id']) }} ">{{ $centroCusto['nome'] }} </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2">
                *Apto:
                <input class="form-control" type="text" name="no_apto" id="no_apto">
            </div>
            <div class="form-group col-md-6">
                Descrição:
                <input class="form-control" type="text" name="Desc_apto" id="Desc_apto">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-4">
                Cliente:
                <select id="cod_cli" name="cod_cli" class="form-control">
                    <option value="">Selecione</option>
                    @foreach ($clientes as $cliente)
                        <option value="{{ trim($cliente['id']) }} ">{{ $cliente['nome'] }} </option>
                    @endforeach

                </select>
            </div>
            <div class="form-group col-md-2">
                *Vagas Garagem:
                <input class="form-control" type="text" name="no_vagas_garagem" id="no_vagas_garagem">
            </div>
            <div class="form-group col-md-2">
                *M²:
                <input class="form-control" type="text" name="m2" id="m2">
            </div>
            <div class="form-group col-md-2">
                R$ Negociado:
                <input class="form-control" type="text" name="vl_negociado" id="vl_negociado">
            </div>
            <div class="form-group col-md-2">
                Cubs:
                <input class="form-control" type="text" name="cubs" id="cubs">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-4">
                Indicador:
                <input class="form-control" type="text" name="indicador" id="indicador" >
            </div>
            <div class="form-group col-md-2">
                R$ Comissão:
                <input class="form-control" type="text" name="Vlr_comissao" id="Vlr_comissao" >
            </div>
            <div class="form-group col-md-2">
                Data da reserva:
                <input class="form-control" type="date" name="dt_reserva" id="dt_reserva">
            </div>
            <div class="form-group col-md-2">
                *Status:
                <select id="Status" name="Status" class="form-control">
                    <option value="Disponivel">Disponível</option>
                    <option value="Reservado">Reservado</option>
                    <option value="Vendido">Vendido</option>
                    <option value="Disponivel_cliente">Disponível pelo Cliente</option>
                    <option value="Indisponivel">Indisponível</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                R$ Permuta:
                <input class="form-control" type="text" name="vlrPermuta" id="vlrPermuta" >
            </div>
        </div>
        <hr>
        <div class="row">
            <div class="form-group col-md-4">
                Arquiteto:
                <input class="form-control" type="text" name="arquiteto" id="arquiteto"  >
            </div>
            <div class="form-group col-md-4">
                Contato:
                <input class="form-control" type="text" name="arquiteto_contato" id="arquiteto_contato" >
            </div>
            <div class="form-group col-md-4">
                Telefone:
                <input class="form-control" type="text" name="arquiteto" id="arquiteto_fone">
            </div>
        </div>
        <hr>
        <div class="row">
            <div class="form-group col-md-4">
                Designer:
                <input class="form-control" type="text" name="designer" id="designer" >
            </div>
            <div class="form-group col-md-4">
                Contato:
                <input class="form-control" type="text" name="designer_contato" id="designer_contato" >
            </div>
            <div class="form-group col-md-4">
                Telefone:
                <input class="form-control" type="text" name="designer_fone" id="designer_fone" >
            </div>
        </div>
        <hr>
        <div class="row">
            <h4  class="col-md-12" align="center"><b><i>Documentos</i></b></h4>
        </div>
        <div class="row">
            <div class="form-group col-md-2" align="center">Serviço</div>
            <div class="form-group col-md-2" align="center">Data Envio</div>
            <div class="form-group col-md-2" align="center">Tipo Envio</div>
            <div class="form-group col-md-2" align="center">Data Retorno</div>
            <div class="form-group col-md-2" align="center">Obs</div>
        </div>
        <div id="sectionServico">
            <div class="sectionServico">
                <div class="row">
                    <div class="form-group col-md-2">
                        <select class="form-control" name="Servico[]" id="Servico" >
                            <option value="">Selecione</option>
                            @foreach ($servicosArr as $servico)
                                <option value="{{ trim($servico['id']) }} ">{{ $servico['servico'] }} </option>
                            @endforeach

                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        <input type="date" class="form-control" name="DataEnvio[]" id="DataEnvio" >
                    </div>
                    <div class="form-group col-md-2">
                        <input type="text" class="form-control" name="TipoEnvio[]" id="TipoEnvio" >
                    </div>
                    <div class="form-group col-md-2">
                        <input type="date" class="form-control" name="DataRetorno[]" id="DataRetorno" >
                    </div>
                    <div class="form-group col-md-2">
                        {{-- <input type="text" class="form-control" name="obs[]" id="obs" placeholder="Obs..." > --}}
                        <textarea class="form-control" name="obs[]" rows="2" id="obs" ></textarea>
                    </div>
                    <div class="form-group col-md-2">
                        <button type="button" name="add-Servico[]" id="addServico" value="" class="btn btn-outline-primary addsectionServico fas">
                            <span class="fas fa-plus"></span>
                        </button>
                        &nbsp;
                        <button type="button" name="delServico" id="minusServico" value="" class="btn btn-outline-danger removeServico fas">
                            <span class="fas fa-minus"></span>
                    </div>
                </div><hr>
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
    </form>



<script>
    $(document).ready(function(){
        $('button#sair').click(function(){
            var cliente = $('#filtroCliente').val();
            var centroCusto = $('#filtroCentroCusto').val();
            var nr=$('#filtroNr').val();;
            var Status = $('#filtroStatus');
            $(location).attr('href',url+'/projetos?cliente='+cliente+'&centroCusto='+centroCusto+'&nr='+nr+'&Status'+Status);
        })

        // $('input#vl_negociado').on('keyup',function(){
        //     calculo_cub();
        // })

    })

    // function calculo_cub(){
    //     var vlrNegociado = $('input#vl_negociado').val().replace('.','').replace(',','.');
    //     var vlrCub = $('input#vlrCub').val();
    //     var Cubs = ((vlrNegociado/vlrCub).toLocaleString("pt-BR", { style: "decimal" , currency:"BRL"})).replace('R$ ','');

    //     $('input#cubs').val(Cubs);

    // }

/******************************** clone Servico ******************************/
    var templateServico = $('#sectionServico .sectionServico:first').clone();
    //clear inputs
    templateServico.find("input[name='vencimento[]']").val('');

    //define counter
    var sectionsCountServico = $(document).find('.sectionServico').length;
    //add new section
    $('body').on('click', '.addsectionServico', function() {
        //increment
        sectionsCountServico++;
        //loop through each input
        var section = templateServico.clone().find(':input').each(function(){
            //set id to store the updated section number
            var newIdServico = this.id + sectionsCountServico;
            //update for label
            $(this).prev().attr('for', newIdServico);
            //update id
            this.id = newIdServico;

        }).end()

        //inject new section
        .appendTo('#sectionServico');
        return false;
    });

    //remove section
    $('#sectionServico').on('click', '.removeServico', function() {
        var id = $(this).attr("id").replace(/[^\d]+/g,'');
        var  acao = 'del';
        if($(document).find('.sectionServico').length>1){
            $(this).parent().fadeOut(300, function(){
                //remove parent element (main section)
                $(this).parent().parent().remove();
                somaTotalServico();
                return false;
            })
        }
        return false;
    });

</script>


@endsection
