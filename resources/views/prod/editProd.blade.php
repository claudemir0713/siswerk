@extends('layouts.model')
@push('styles')
<link href="{{ asset('css/produto.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">
@endpush
@section('content')
<div class="prod-page">
    <div class="prod-page-header"><div><div class="prod-eyebrow">Produtos</div><h1 class="prod-title">Editar produto</h1><p class="prod-subtitle">Atualize as informações do produto selecionado.</p></div></div>
    <form action="{{ route('prod.edit', ['prod' => $prod->Id]) }}" id="cadastro-prod" method="post">@csrf
        @method('PATCH')
        <div class="prod-card">
            <div class="prod-card-header"><div class="prod-card-title-wrap"><div class="prod-card-icon"><i class="fas fa-box"></i></div><div><h2 class="prod-card-title">Dados do produto</h2><div class="prod-card-desc">Informações principais utilizadas nas movimentações</div></div></div></div>
            <div class="prod-card-body"><div class="prod-grid">
                <div class="prod-field prod-col-6"><label for="grupo">Grupo <span class="prod-required">*</span></label><select class="form-control" name="grupo" id="grupo"><option value="">Selecione</option>@foreach ($proGrupo as $item)<option value="{{ $item->gru_cod }}" {{ $item->gru_cod == $prod->gru_cod ? 'selected' : '' }}>{{ $item->gru_des }}</option>@endforeach</select></div>
                <div class="prod-field prod-col-6"><label for="SubGrupo">Subgrupo <span class="prod-required">*</span></label><select class="form-control SubGrupo" name="SubGrupo" id="SubGrupo"><option value="">Selecione</option>@foreach ($proSubGrupo as $item)<option value="{{ $item->sub_cod }}" {{ $item->sub_cod == $prod->sub_cod ? 'selected' : '' }}>{{ $item->sub_des }}</option>@endforeach</select></div>
                <div class="prod-field prod-col-6"><label for="descricao">Descrição <span class="prod-required">*</span></label><input class="form-control" type="text" name="descricao" id="descricao" value="{{ $prod->descricao }}" placeholder="Informe a descrição do produto"></div>
                <div class="prod-field prod-col-2"><label for="und">Unidade <span class="prod-required">*</span></label><select class="form-control" id="und" name="und"><option value="">Selecione</option>@foreach ($und_medida as $item)<option value="{{ $item->und }}" {{ $item->und == $prod->und ? 'selected' : '' }}>{{ $item->descricao }}</option>@endforeach</select></div>
                <div class="prod-field prod-col-2"><label for="tipo">Tipo <span class="prod-required">*</span></label><select class="form-control" id="tipo" name="tipo"><option value="">Selecione</option><option value="Consumo" {{ $prod->tipo == 'Consumo' ? 'selected' : '' }}>Consumo</option><option value="Epi" {{ $prod->tipo == 'Epi' ? 'selected' : '' }}>EPI</option><option value="Servico" {{ $prod->tipo == 'Servico' ? 'selected' : '' }}>Serviço</option><option value="Imobilizado" {{ $prod->tipo == 'Imobilizado' ? 'selected' : '' }}>Imobilizado</option></select></div>
                <div class="prod-field prod-col-2"><label for="mov_estoque">Movimenta estoque <span class="prod-required">*</span></label><select class="form-control" id="mov_estoque" name="mov_estoque"><option value="Sim" {{ $prod->mov_estoque == 'Sim' ? 'selected' : '' }}>Sim</option><option value="Nao" {{ $prod->mov_estoque == 'Nao' ? 'selected' : '' }}>Não</option></select></div>
            </div></div>
        </div>
        <div class="prod-card">
            <div class="prod-card-header"><div class="prod-card-title-wrap"><div class="prod-card-icon"><i class="fas fa-exchange-alt"></i></div><div><h2 class="prod-card-title">Conversões de unidade</h2><div class="prod-card-desc">Cadastre unidades alternativas de compra ou movimentação</div></div></div><button type="button" class="prod-btn prod-btn-light prod-btn-sm addsectionItem"><i class="fas fa-plus"></i> Adicionar conversão</button></div>
            <div class="prod-card-body"><div class="prod-note"><i class="fas fa-info-circle"></i><span>Configure esta seção somente quando o produto utilizar uma unidade diferente da unidade principal.</span></div><div class="prod-conversion-head"><span>Unidade convertida</span><span>Fator</span><span>Operação</span><span></span></div><div id="sectionItem">@forelse ($proConversao as $conv)
                    <div class="prod-conversion-row sectionItem"><select class="form-control" name="und_conv[]">@foreach ($und_medida as $item_med)<option value="{{ $item_med->und }}" {{ $item_med->und == $conv->und ? 'selected' : '' }}>{{ $item_med->descricao }}</option>@endforeach</select><input class="form-control" type="number" step="any" name="conversao[]" value="{{ $conv->fator }}"><select class="form-control" name="operador[]"><option value="*" {{ $conv->operador == '*' ? 'selected' : '' }}>Multiplicador</option><option value="/" {{ $conv->operador == '/' ? 'selected' : '' }}>Divisor</option></select><button type="button" class="prod-btn prod-btn-danger removeItem" title="Remover"><i class="fas fa-minus"></i></button></div>
                @empty
                    <div class="prod-conversion-row sectionItem"><select class="form-control" name="und_conv[]"><option value="">Selecione</option>@foreach ($und_medida as $item_med)<option value="{{ $item_med->und }}">{{ $item_med->descricao }}</option>@endforeach</select><input class="form-control" type="number" step="any" name="conversao[]" value="1"><select class="form-control" name="operador[]"><option value="*">Multiplicador</option><option value="/">Divisor</option></select><button type="button" class="prod-btn prod-btn-danger removeItem" title="Remover"><i class="fas fa-minus"></i></button></div>
                @endforelse</div></div>
            <div class="prod-card-footer"><a href="{{ route('prod.listAll') }}" class="prod-btn prod-btn-light">Cancelar</a><button type="submit" class="prod-btn prod-btn-blue salvar"><i class="fas fa-save"></i> Salvar alterações</button></div>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/projeto/produto.js?v='.env('VERSAO_JS', time())) }}"></script>
@endpush