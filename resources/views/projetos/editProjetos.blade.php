@extends('layouts.model')
@section('content')
@php
    $version_js = env('VERSAO_JS');
    $version_css = env('VERSAO_CSS');
@endphp
    <div class="row">
        <div class="form-group col-md-8">
            <h3 class=""><i class="fa fa-pencil-ruler"></i> Unidade</h3>
        </div>
        <div class="form-group col-md-4">
            <div id="vlr_cub"> valor do cub para {{ str_pad($cubs['mes'], 2, '0', STR_PAD_LEFT) . '/' . $cubs['ano'] . ' -> ' . number_format((float) $cubs['vlrCub'], 2, ',', '.') }}</div>
        </div>
    </div>
    <form id="cadastro-projetos" method="post" onsubmit="return false;" action="{{ route('projetos.edit', ['projeto' => $projetos->Id]) }}" data-lista-url="{{ route('projetos.listAll') }}">
        @csrf
        @method('PATCH')
        <input type="hidden" id="route" value="{{ route('projetos.edit', ['projeto' => $projetos->Id]) }}">
        <input type="hidden" id="type" value="PATCH">
        <input type="hidden" id="origem" value="projetos">
        <input type="hidden" id="usuario" value="{{ Auth::user()->usuario }}">
        <input type="hidden" id="vlrCub" value="{{ $cubs['vlrCub'] }}">
        <input type="hidden" id="filtroCliente" value="{{ $dataForm['cliente'] ?? '' }}">
        <input type="hidden" id="filtroCentroCusto" value="{{ $dataForm['centroCusto'] ?? '' }}">
        <input type="hidden" id="filtroNr" value="{{ $dataForm['nr'] ?? '' }}">
        <input type="hidden" id="cod_cli_conf" value="{{ $projetos->cod_cli }}">
        <input type="hidden" id="projeto_id" value="{{ $projetos->Id }}">
        <input type="hidden" name="recalculo_modo" id="recalculo_modo" value="">

        <div class="row">
            <div class="form-grouo col-md-12">
                <div class="card">
                    <div class="card-header" align="center"><b>Dados da Unidade</b></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="form-group col-md-3">
                                *Empreendimento:
                                <select id="centro_custo" name="centro_custo" class="form-control">
                                    <option value="">Selecione</option>
                                    @foreach ($centroCustos as $centroCusto)
                                        <option value="{{ trim($centroCusto['id']) }}" {{ $projetos->centro_custo == trim($centroCusto['id']) ? 'selected' : '' }}>{{ $centroCusto['nome'] }} </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-2">
                                *Apto:
                                <input class="form-control" type="text" name="no_apto" id="no_apto" value="{{ $projetos->no_apto }}">
                            </div>
                            <div class="form-group col-md-3">
                                Descrição:
                                <input class="form-control" type="text" name="Desc_apto" id="Desc_apto" value="{{ $projetos->Desc_apto }}">
                            </div>
                            <div class="form-group col-md-2">
                                *Vagas Garagem:
                                <input class="form-control" type="text" inputmode="numeric" data-mascara="inteiro" name="no_vagas_garagem" id="no_vagas_garagem" value="{{ number_format((float) $projetos->no_vagas_garagem, 0, '', '') }}">
                            </div>
                            <div class="form-group col-md-2">
                                *M²:
                                <input class="form-control moeda" type="text" inputmode="decimal" data-mascara="decimal" data-casas="3" name="m2" id="m2" value="{{ number_format((float) $projetos->m2, 3, ',', '.') }}">
                            </div>
                            <div class="form-group col-md-2">
                                M² total:
                                <input class="form-control moeda" type="text" inputmode="decimal" data-mascara="decimal" data-casas="3" name="m2_total" id="m2_total" value="{{ number_format((float) $projetos->m2_total, 3, ',', '.') }}">
                            </div>
                            <div class="form-group col-md-2">
                                Data da reserva:
                                <input class="form-control" type="date" name="dt_reserva" id="dt_reserva" value="{{ $projetos->dt_reserva }}">
                            </div>
                            <div class="form-group col-md-2">
                                *Status:
                                <select id="Status" name="Status" class="form-control">
                                    <option value="Disponivel" {{ $projetos->Status == 'Disponivel' ? 'selected' : '' }}>Disponível</option>
                                    <option value="Reservado" {{ $projetos->Status == 'Reservado' ? 'selected' : '' }}>Reservado</option>
                                    <option value="Vendido" {{ $projetos->Status == 'Vendido' ? 'selected' : '' }}>Vendido</option>
                                    <option value="Disponivel_cliente" {{ $projetos->Status == 'Disponivel_cliente' ? 'selected' : '' }}>Disponível pelo Cliente</option>
                                    <option value="Indisponivel" {{ $projetos->Status == 'Indisponivel' ? 'selected' : '' }}>Indisponível</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <br>
        <div class="row">
            <div class="form-grouo col-md-12">
                <div class="card">
                    <div class="card-header" align="center"><b>Dados de venda</b></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="form-group col-md-4">
                                Cliente:
                                <select id="cod_cli" name="cod_cli" class="form-control">
                                    <option value="">Selecione</option>
                                    @foreach ($clientes as $item)
                                        @php
                                            $idCliente = is_array($item) ? $item['id'] : $item->Cod;
                                            $nomeCliente = is_array($item) ? $item['nome'] : $item->Razao;
                                        @endphp
                                        <option value="{{ trim($idCliente) }}" {{ (string) $projetos->cod_cli === (string) trim($idCliente) ? 'selected' : '' }}>{{ $nomeCliente }} </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                Indicador:
                                <input class="form-control" type="text" name="indicador" id="indicador" value="{{ $movimentacoes[0]['indicador'] ?? '' }}">
                            </div>
                            <div class="form-group col-md-2">
                                R$ Comissão:
                                <input class="form-control moeda" type="text" inputmode="decimal" data-mascara="moeda" data-casas="2" name="Vlr_comissao" id="Vlr_comissao" value="{{ number_format((float) $projetos->Vlr_comissao, 2, ',', '.') }}">
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-2">
                                Data base p/Índices:
                                <input class="form-control" type="date" name="data_base" id="data_base" value="{{ $dataBaseInfo['data'] ?? '' }}" data-alterada="{{ !empty($dataBaseInfo['alterada']) ? '1' : '0' }}" data-sugerida="{{ $dataBaseInfo['data'] ?? '' }}">
                                <small id="data_base_origem" style="display:block;margin-top:4px;font-size:11px;font-weight:700;color:{{ !empty($dataBaseInfo['data']) ? '#258a64' : '#c94444' }}">{{ !empty($dataBaseInfo['data']) ? $dataBaseInfo['texto'] : 'Nenhuma data de venda foi encontrada no cadastro da unidade.' }}</small>
                            </div>
                            <div class="form-group col-md-2">
                                R$ Negociado:
                                <input class="form-control moeda" type="text" inputmode="decimal" data-mascara="moeda" data-casas="2" name="vl_negociado" id="vl_negociado" value="{{ number_format((float) $projetos->vl_negociado, 2, ',', '.') }}">
                            </div>
                            <div class="form-group col-md-2">
                                Cubs:
                                <input class="form-control right moeda" type="text" inputmode="decimal" data-mascara="decimal" data-casas="4" name="cubs" id="cubs" value="{{ number_format((float) $projetos->cubs, 3, ',', '.') }}">
                            </div>
                            <div class="form-group col-md-2">
                                R$ Permuta:
                                <input class="form-control moeda" type="text" inputmode="decimal" data-mascara="moeda" data-casas="2" name="vlrPermuta" id="vlrPermuta" value="{{ number_format((float) $projetos->vlrPermuta, 2, ',', '.') }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <br>
        <div class="row">
            <div class="form-grouo col-md-6">
                <div class="card">
                    <div class="card-header" align="center"><b>Índice de correção do contrato</b></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="form-group col-md-4">
                                Índice:
                                <select class="form-control" id="moeda_id" name="moeda_id">
                                    <option value="">Escolha</option>
                                    @foreach ($moeda as $item)
                                        <option value="{{ $item->id }}" {{ (string) $projetos->moeda_id === (string) $item->id ? 'selected' : '' }}>{{ $item->moeda }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                Cotação da moeda:
                                <input class="form-control moeda" type="text" inputmode="decimal" data-mascara="decimal" data-casas="4" name="valor_cotacao" id="valor_cotacao" value="{{ number_format((float) $projetos->valor_cotacao, 4, ',', '.') }}">
                                <small id="cotacao_competencia" style="display:block;margin-top:4px;font-size:11px;font-weight:700;color:#258a64"></small>
                            </div>
                            <div class="form-group col-md-4">
                                <span id="reservaNomeMoeda">Valor em ...:</span>
                                <input class="form-control moeda" type="text" inputmode="decimal" data-mascara="decimal" data-casas="2" name="valor_convertido" id="valor_convertido" value="{{ number_format((float) $projetos->valor_convertido, 2, ',', '.') }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-grouo col-md-6">
                <div class="card">
                    <div class="card-header" align="center"><b>Índice após a entrega</b></div>
                    <div class="card-body">
                        <div class="row">
                            <div class="form-group col-md-4">
                                Índice:
                                <select class="form-control" id="entrega_moeda_id" name="entrega_moeda_id">
                                    <option value="">Escolha</option>
                                    @foreach ($moeda as $item)
                                        <option value="{{ $item->id }}" {{ (string) $projetos->entrega_moeda_id === (string) $item->id ? 'selected' : '' }}>{{ $item->moeda }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                Data entrega:
                                <input class="form-control" type="date" name="entrega_data" id="entrega_data" value="{{ $projetos->entrega_data }}">
                            </div>
                            <div class="form-group col-md-4">
                                Acréscimo:
                                <input class="form-control moeda" type="text" inputmode="decimal" data-mascara="decimal" data-casas="2" name="entrega_acrescimo" id="entrega_acrescimo" value="{{ number_format((float) $projetos->entrega_acrescimo, 2, ',', '.') }}">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div id="financeiro-unidade" data-projeto="{{ $projetos->Id }}" data-original-moeda="{{ $projetos->moeda_id }}" data-original-cotacao="{{ (float) $projetos->valor_cotacao }}" data-original-data-base="{{ $dataBaseInfo['salva'] ?? $projetos->data_base }}" data-original-convertido="{{ (float) $projetos->valor_convertido }}" data-total="{{ $financeiroUnidade['total'] }}">
            @if($financeiroUnidade['total'] > 0)
                @include('projetos._financeiroUnidadeBloco', ['f' => $financeiroUnidade])
            @endif
        </div>
        <hr>
        <div class="row">
            <div class="form-group col-md-3">
                <button type="button" class="btn btn-success btn-block" id="btn-salvar-unidade">
                    <span class="fas fa-save"></span> Salvar
                </button>
            </div>
            <div class="form-group col-md-3">
                <button type="button" name="sair" id="sair" value="" class="btn btn-danger btn-block" data-href="{{ route('projetos.listAll') }}">
                    <span class="fa fa-door-open"></span> Sair
                </button>
            </div>
        </div>
    </form>
    @include('projetos._financeiroUnidadeModais')
    @push('styles')<link rel="stylesheet" href="{{ asset('css/unidade-financeiro.css?v='.$version_css) }}">@endpush
    @push('scripts')<script src="{{ asset('js/projeto/unidade-financeiro.js?v='.$version_js) }}"></script>@endpush
    <script>
        $(document).ready(function () {
            $('button#sair').click(function () {
                var cliente = $('#filtroCliente').val();
                var centroCusto = $('#filtroCentroCusto').val();
                var nr = $('#filtroNr').val();
                $(location).attr('href', $(this).data('href') + '?cliente=' + encodeURIComponent(cliente) + '&centroCusto=' + encodeURIComponent(centroCusto) + '&nr=' + encodeURIComponent(nr) + '&Status=');
            });
        });
    </script>
<script src="{{ asset('js/projeto/projeto-loader.js?v='.$version_js) }}" data-versao="{{ $version_js }}"></script>
@endsection
