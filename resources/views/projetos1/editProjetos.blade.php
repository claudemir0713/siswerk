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
    <form action="" id="cadastro-projetos" nome="cadastro-projetos" method="post">
        @csrf
        @method('patch')
        <div class="row">
            <div class="form-group col-md-4">
                {{-- {{dd($dataForm)}} --}}
                *Empreendimento:
                <input type="hidden" name="route" id="route" value="/projetos/edit/{{$projetos->Id}}">
                <input type="hidden" name="type" id="type" value="PATCH">
                <input type="hidden" id="usuario"  value="{{ Auth::user()->usuario }}">
                <input type="hidden" name="vlrCub" id="vlrCub" value="{{$cubs['vlrCub']}}">
                <input type="hidden" name="origem" id="origem" value="projetos?cliente={{$dataForm['cliente']}}&centroCusto={{$dataForm['centroCusto']}}&nr={{$dataForm['nr']}}&Status={{$dataForm['Status']}}">

                <input type="hidden" id="filtroCliente"  value="{{$dataForm['cliente']}}">
                <input type="hidden" id="filtroCentroCusto"  value="{{$dataForm['centroCusto']}}">
                <input type="hidden" id="filtroNr"  value="{{$dataForm['nr']}}">

                <select id="centro_custo" name="centro_custo" class="form-control">
                    <option value="">Selecione</option>
                    @foreach ($centroCustos as $centroCusto)
                        {{$projetos->centro_custo == (trim($centroCusto['id'])) ? $selected='selected' : $selected=''}}
                        <option value="{{ trim($centroCusto['id']) }}" {{$selected}}>{{ $centroCusto['nome'] }} </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-2">
                *Apto:
                <input class="form-control" type="text" name="no_apto" id="no_apto" value="{{$projetos->no_apto}}">
            </div>
            <div class="form-group col-md-6">
                *Descrição:
                <input class="form-control" type="text" name="Desc_apto" id="Desc_apto" value="{{$projetos->Desc_apto}}">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-4">
                Cliente:
                <select id="cod_cli" name="cod_cli" class="form-control">
                    <option value="">Selecione</option>
                    @foreach ($clientes as $cliente)
                        {{  $projetos->cod_cli == (trim($cliente['id'])) ? $selected='selected' : $selected=''  }}
                        <option value="{{ trim($cliente['id']) }} "  {{$selected}}>{{ $cliente['nome'] }} </option>
                    @endforeach

                </select>
            </div>
            <div class="form-group col-md-2">
                *Vagas Garagem:
                <input class="form-control" type="text" name="no_vagas_garagem" id="no_vagas_garagem" value="{{number_format($projetos->no_vagas_garagem,0,'','')}}">
            </div>
            <div class="form-group col-md-2">
                *M²:
                <input class="form-control" type="text" name="m2" id="m2"  value="{{number_format($projetos->m2,3,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                R$ Negociado:
                <input class="form-control" type="text" name="vl_negociado" id="vl_negociado"  value="{{number_format($projetos->vl_negociado,2,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                Cubs:
                <input class="form-control" type="text" name="cubs" id="cubs"  value="{{number_format($projetos->cubs,3,',','.')}}">
            </div>
        </div>
        <div class="row">
            <div class="form-group col-md-4">
                Indicador:
                <input class="form-control" type="text" name="indicador" id="indicador" value="{{$movimentacoes[0]['indicador']}}" >
            </div>
            <div class="form-group col-md-2">
                R$ Comissão:
                <input class="form-control" type="text" name="Vlr_comissao" id="Vlr_comissao"  value="{{number_format($projetos->Vlr_comissao,2,',','.')}}">
            </div>
            <div class="form-group col-md-2">
                Data da reserva:
                <input class="form-control" type="date" name="dt_reserva" id="dt_reserva"  value="{{$projetos->dt_reserva}}">
            </div>
            <div class="form-group col-md-2">
                *Status:
                <select id="Status" name="Status" class="form-control">
                    <option value="Disponivel"  {{$projetos->Status == "Disponivel" ? 'selected' : ''  }}>Disponível</option>
                    <option value="Reservado" {{$projetos->Status == "Reservado" ? 'selected' : ''  }}>Reservado</option>
                    <option value="Vendido" {{$projetos->Status == "Vendido" ? 'selected' : ''  }}>Vendido</option>
                    <option value="Disponivel_cliente" {{$projetos->Status == "Disponivel_cliente" ? 'selected' : ''  }}>Disponível pelo Cliente</option>
                    <option value="Indisponivel" {{$projetos->Status == "Indisponivel" ? 'selected' : ''  }}>Indisponível</option>
                </select>
            </div>
            <div class="form-group col-md-2">
                R$ Permuta:
                <input class="form-control" type="text" name="vlrPermuta" id="vlrPermuta" value="{{number_format($projetos->vlrPermuta,2,',','.')}}">
            </div>
        </div>
        <hr>
        <div class="row">
            <div class="form-group col-md-4">
                Arquiteto:
                <input class="form-control" type="text" name="arquiteto" id="arquiteto"  value="{{$projetos->arquiteto}}">
            </div>
            <div class="form-group col-md-4">
                Contato:
                <input class="form-control" type="text" name="arquiteto_contato" id="arquiteto_contato"  value="{{$projetos->arquiteto_contato}}">
            </div>
            <div class="form-group col-md-4">
                Telefone:
                <input class="form-control" type="text" name="arquiteto" id="arquiteto_fone"  value="{{$projetos->arquiteto_fone}}">
            </div>
        </div>
        <hr>
        <div class="row">
            <div class="form-group col-md-4">
                Designer:
                <input class="form-control" type="text" name="designer" id="designer"  value="{{$projetos->designer}}">
            </div>
            <div class="form-group col-md-4">
                Contato:
                <input class="form-control" type="text" name="designer_contato" id="designer_contato"  value="{{$projetos->designer_contato}}">
            </div>
            <div class="form-group col-md-4">
                Telefone:
                <input class="form-control" type="text" name="designer_fone" id="designer_fone"  value="{{$projetos->designer_fone}}">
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
        </div>
        <div id="sectionServico">
            @forelse($SevicosCadastrados as $key=> $SevicoCadastrado)
                <div class="sectionServico">
                    <div class="row">
                        <div class="form-group col-md-2">
                            <select class="form-control" name="Servico[]" id="Servico{{$key}}" >
                                <option value="">Selecione</option>
                                @foreach ($servicosArr as $servico)
                                    {{$servico['id'] == ($SevicoCadastrado['id_reserva_alteracao_servico']) ? $selected='selected' : $selected=''}}
                                    <option value="{{ trim($servico['id']) }} " {{ $selected }}>{{ $servico['servico'] }} </option>
                                @endforeach

                            </select>
                        </div>
                        <div class="form-group col-md-2">
                            <input type="date" class="form-control" name="DataEnvio[]" id="DataEnvio{{$key}}" value="{{ $SevicoCadastrado['data_envio'] }}">
                        </div>
                        <div class="form-group col-md-2">
                            <input type="text" class="form-control" name="TipoEnvio[]" id="TipoEnvio{{$key}}" value="{{ $SevicoCadastrado['tipo_envio'] }}">
                        </div>
                        <div class="form-group col-md-2">
                            <input type="date" class="form-control" name="DataRetorno[]" id="DataRetorno{{$key}}" value="{{ $SevicoCadastrado['data_recebimento'] }}">
                        </div>
                        <div class="form-group col-md-2">
                            {{-- <input type="text" class="form-control" name="obs[]" id="obs{{$key}}" placeholder="Obs...." value="{{ $SevicoCadastrado['obs'] }}"> --}}
                            <textarea class="form-control" name="obs[]" id="obs{{$key}}"  rows="2">{{ $SevicoCadastrado['obs'] }}</textarea>
                        </div>
                        <div class="form-group col-md-2">
                            <button type="button" name="add-Servico[]" id="addServico{{$key}}" value="" class="btn btn-outline-primary addsectionServico fas">
                                <span class="fas fa-plus"></span>
                            </button>
                            &nbsp;
                            <button type="button" name="delServico" id="minusServico{{$key}}" value="" class="btn btn-outline-danger removeServico fas">
                                <span class="fas fa-minus"></span>
                        </div>
                    </div><hr>
                </div>
            @empty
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

            @endforelse
        </div>
        <div class="row">
            <div class="form-group col-md-3">
                <button type="submit" name=""  class="btn btn-success btn-block salvar">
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
                var nr=$('#filtroNr').val();
                $(location).attr('href',url+'/projetos?cliente='+cliente+'&centroCusto='+centroCusto+'&nr='+nr+'&Status=');
            })


        })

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
