@extends('layouts.model')
@section('content')
@php
    $version_js = env('VERSAO_JS');
    $version_css = env('VERSAO_CSS');
@endphp
<link rel="stylesheet" href="{{ asset('css/projetos-form.css?v='.$version_css) }}">
<div class="unidade-form-page"><div class="unidade-form-header"><div><h3><i class="fa fa-pencil-ruler"></i> Nova unidade</h3><p>Preencha somente os dados disponíveis nesta etapa do cadastro.</p></div><a class="btn unidade-btn-light" href="{{ route('projetos.listAll', $dataForm ?? []) }}"><i class="fas fa-arrow-left"></i> Voltar</a></div>
<form id="cadastro-projetos" method="post" onsubmit="return false;" action="{{ route('projetos.store') }}" data-lista-url="{{ route('projetos.listAll') }}">@csrf 
<input type="hidden" id="route" value="{{ route('projetos.store') }}"><input type="hidden" id="type" value="POST"><input type="hidden" id="origem" value="projetos"><input type="hidden" id="usuario" value="{{ Auth::user()->usuario }}"><input type="hidden" id="filtroCliente" value="{{ $dataForm['cliente'] ?? '' }}"><input type="hidden" id="filtroCentroCusto" value="{{ $dataForm['centroCusto'] ?? '' }}"><input type="hidden" id="filtroNr" value="{{ $dataForm['nr'] ?? '' }}"><input type="hidden" id="vlrCub" value="{{ $cubs['vlrCub'] }}">

    <section class="unidade-form-card">
        <div class="unidade-form-card-title">Dados da unidade</div>
        <div class="unidade-form-cub">Valor do CUB para {{ str_pad($cubs['mes'], 2, '0', STR_PAD_LEFT).'/'.$cubs['ano'] }}: <strong>R$ {{ number_format((float)$cubs['vlrCub'], 2, ',', '.') }}</strong></div>
        <div class="unidade-form-grid">
            <div class="form-group unidade-col-5"><label class="is-required">Empreendimento</label><select class="form-control unidade-select-nativo" id="centro_custo" name="centro_custo"><option value="">Selecione</option>@foreach($centroCustos as $item)<option value="{{ $item['id'] }}" {{ isset($projetos) && (string)$projetos->centro_custo === (string)$item['id'] ? 'selected' : '' }}>{{ $item['nome'] }}</option>@endforeach</select></div>
            <div class="form-group unidade-col-2"><label class="is-required">Apto / unidade</label><input class="form-control" id="no_apto" name="no_apto" value="{{ isset($projetos) ? $projetos->no_apto : '' }}"></div>
            <div class="form-group unidade-col-5"><label class="is-required">Descrição</label><input class="form-control" id="Desc_apto" name="Desc_apto" value="{{ isset($projetos) ? $projetos->Desc_apto : '' }}"></div>
            <div class="form-group unidade-col-2"><label class="is-required">Vagas</label><input class="form-control" id="no_vagas_garagem" inputmode="numeric" data-mascara="inteiro" name="no_vagas_garagem" value="{{ isset($projetos) ? $projetos->no_vagas_garagem : '0' }}"></div>
            <div class="form-group unidade-col-2"><label class="is-required">M² privativa</label><input class="form-control moeda" id="m2" inputmode="decimal" data-mascara="decimal" data-casas="3" name="m2" value="{{ isset($projetos) ? number_format((float)$projetos->m2, 3, ',', '.') : '' }}"></div>
            <div class="form-group unidade-col-2"><label>M² total</label><input class="form-control moeda" id="m2_total" inputmode="decimal" data-mascara="decimal" data-casas="3" name="m2_total" value="{{ isset($projetos) ? number_format((float)$projetos->m2_total, 3, ',', '.') : '' }}"></div>
            <div class="form-group unidade-col-3"><label>Data da reserva</label><input class="form-control" type="date" id="dt_reserva" name="dt_reserva" value="{{ isset($projetos) ? $projetos->dt_reserva : '' }}"></div>
            <div class="form-group unidade-col-3"><label class="is-required">Status</label><select class="form-control unidade-select-nativo" id="Status" name="Status"><option value="Disponivel" {{ isset($projetos) && $projetos->Status === 'Disponivel' ? 'selected' : '' }}>Disponível</option><option value="Reservado" {{ isset($projetos) && $projetos->Status === 'Reservado' ? 'selected' : '' }}>Reservado</option><option value="Vendido" {{ isset($projetos) && $projetos->Status === 'Vendido' ? 'selected' : '' }}>Vendido</option><option value="Disponivel_cliente" {{ isset($projetos) && $projetos->Status === 'Disponivel_cliente' ? 'selected' : '' }}>Disponível pelo Cliente</option><option value="Indisponivel" {{ isset($projetos) && $projetos->Status === 'Indisponivel' ? 'selected' : '' }}>Indisponível</option></select></div>
        </div>
    </section>
    <section class="unidade-form-card"><div class="unidade-form-card-title">Dados da venda</div><div class="unidade-form-grid">
        <div class="form-group unidade-col-5"><label>Cliente</label><select class="form-control unidade-select-nativo" id="cod_cli" name="cod_cli"><option value="">Selecione</option>@foreach($clientes as $item)@php $idCliente=is_array($item)?$item['id']:$item->Cod; $nomeCliente=is_array($item)?$item['nome']:$item->Razao; @endphp<option value="{{ $idCliente }}" {{ isset($projetos) && (string)$projetos->cod_cli === (string)$idCliente ? 'selected' : '' }}>{{ $nomeCliente }}</option>@endforeach</select></div>
        <div class="form-group unidade-col-3"><label>Indicador</label><input class="form-control" id="indicador" name="indicador" value="{{ isset($movimentacoes) ? ($movimentacoes[0]['indicador'] ?? '') : '' }}"></div>
        <div class="form-group unidade-col-2 unidade-money"><label>Comissão</label><input class="form-control moeda" id="Vlr_comissao" inputmode="decimal" data-mascara="moeda" data-casas="2" name="Vlr_comissao" value="{{ isset($projetos) ? number_format((float)$projetos->Vlr_comissao, 2, ',', '.') : '' }}"></div>
        <div class="form-group unidade-col-2"><label>Data-base</label><input class="form-control" type="date" id="data_base" name="data_base" value="{{ isset($projetos) ? $projetos->data_base : '' }}"></div>
        <div class="form-group unidade-col-4 unidade-money"><label>Valor negociado</label><input class="form-control moeda" id="vl_negociado" inputmode="decimal" data-mascara="moeda" data-casas="2" name="vl_negociado" value="{{ isset($projetos) ? number_format((float)$projetos->vl_negociado, 2, ',', '.') : '' }}"></div>
        <div class="form-group unidade-col-2"><label>CUBs</label><input class="form-control moeda" id="cubs" inputmode="decimal" data-mascara="decimal" data-casas="4" name="cubs" value="{{ isset($projetos) ? number_format((float)$projetos->cubs, 3, ',', '.') : '' }}"></div>
        <div class="form-group unidade-col-4 unidade-money"><label>Permuta</label><input class="form-control moeda" id="vlrPermuta" inputmode="decimal" data-mascara="moeda" data-casas="2" name="vlrPermuta" value="{{ isset($projetos) ? number_format((float)$projetos->vlrPermuta, 2, ',', '.') : '' }}"></div>
    </div></section>
    <section class="unidade-form-card"><div class="unidade-form-card-title">Índice de correção do contrato</div><div class="unidade-form-grid">
        <div class="form-group unidade-col-4"><label>Índice</label><select class="form-control unidade-select-nativo" id="moeda_id" name="moeda_id"><option value="">Escolha</option>@foreach($moeda as $item)<option value="{{ $item->id }}" {{ isset($projetos) && (string)$projetos->moeda_id === (string)$item->id ? 'selected' : '' }}>{{ $item->moeda }}</option>@endforeach</select></div>
        <div class="form-group unidade-col-4"><label>Cotação</label><input class="form-control moeda" id="valor_cotacao" inputmode="decimal" data-mascara="decimal" data-casas="4" name="valor_cotacao" value="{{ isset($projetos) ? number_format((float)$projetos->valor_cotacao, 4, ',', '.') : '' }}"></div>
        <div class="form-group unidade-col-4"><label>Valor convertido</label><input class="form-control moeda" id="valor_convertido" inputmode="decimal" data-mascara="decimal" data-casas="2" name="valor_convertido" value="{{ isset($projetos) ? number_format((float)$projetos->valor_convertido, 2, ',', '.') : '' }}" readonly></div>
    </div><div class="unidade-form-note">Campos opcionais. A cotação é consultada conforme a data-base e o índice selecionados.</div></section>
    <section class="unidade-form-card"><div class="unidade-form-card-title">Índice após a entrega</div><div class="unidade-form-grid">
        <div class="form-group unidade-col-4"><label>Índice</label><select class="form-control unidade-select-nativo" id="entrega_moeda_id" name="entrega_moeda_id"><option value="">Escolha</option>@foreach($moeda as $item)<option value="{{ $item->id }}" {{ isset($projetos) && (string)$projetos->entrega_moeda_id === (string)$item->id ? 'selected' : '' }}>{{ $item->moeda }}</option>@endforeach</select></div>
        <div class="form-group unidade-col-4"><label>Data de entrega</label><input class="form-control" type="date" id="entrega_data" name="entrega_data" value="{{ isset($projetos) ? $projetos->entrega_data : '' }}"></div>
        <div class="form-group unidade-col-4"><label>Acréscimo (%)</label><input class="form-control moeda" id="entrega_acrescimo" inputmode="decimal" data-mascara="decimal" data-casas="2" name="entrega_acrescimo" value="{{ isset($projetos) ? number_format((float)$projetos->entrega_acrescimo, 2, ',', '.') : '' }}"></div>
    </div></section>
<div class="unidade-form-actions"><a class="btn unidade-btn-light" href="{{ route('projetos.listAll', $dataForm ?? []) }}">Cancelar</a><button class="btn unidade-btn-primary" type="button" id="btn-salvar-unidade"><i class="fas fa-save"></i> Salvar unidade</button></div></form>

</div>
<script src="{{ asset('js/projeto/projeto-loader.js?v='.$version_js) }}" data-versao="{{ $version_js }}"></script>
@endsection
