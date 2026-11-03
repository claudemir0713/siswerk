@extends('layouts.model')
@push('styles')
<link href="{{ asset('css/produto.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">
@endpush
@section('content')
<div class="prod-page prod-sync-page">
    <div class="prod-page-header"><div><div class="prod-eyebrow">Produtos</div><h1 class="prod-title">Novo produto</h1><p class="prod-subtitle">Cadastre o produto com os mesmos dados nas três bases.</p></div></div>

    <div class="prod-sync-bar">
        <div><b>Sincronização entre empresas ativada</b><small>O produto receberá o mesmo código nas três bases.</small></div>
        <div class="prod-sync-chips">@foreach ($basesSincronizadas as $nomeBase)<span class="prod-sync-chip"><i class="fas fa-check"></i> {{ $nomeBase }}</span>@endforeach</div>
    </div>

    <form action="{{ route('prod.store') }}" id="cadastro-prod-sync" data-validar="{{ route('prod.validarBases') }}" method="post">@csrf
        <div class="prod-card">
            <div class="prod-card-header"><div class="prod-card-title-wrap"><div class="prod-card-icon"><i class="fas fa-box"></i></div><div><h2 class="prod-card-title">Dados do produto</h2><div class="prod-card-desc">Informações principais utilizadas nas movimentações</div></div></div></div>
            <div class="prod-card-body"><div class="prod-grid">
                <div class="prod-field prod-col-6"><label for="grupo">Grupo <span class="prod-required">*</span></label><select class="form-control" name="grupo" id="grupo"><option value="">Selecione</option>@foreach ($proGrupo as $item)<option value="{{ $item->gru_cod }}" {{ old('grupo') == $item->gru_cod ? 'selected' : '' }}>{{ $item->gru_des }}</option>@endforeach</select></div>
                <div class="prod-field prod-col-6"><label for="SubGrupo">Subgrupo <span class="prod-required">*</span></label><select class="form-control SubGrupo" name="SubGrupo" id="SubGrupo"><option value="">Selecione</option></select></div>
                <div class="prod-field prod-col-6"><label for="descricao">Descrição <span class="prod-required">*</span></label><input class="form-control" type="text" name="descricao" id="descricao" maxlength="100" value="{{ old('descricao', $preDescricao) }}" placeholder="Informe a descrição do produto"></div>
                <div class="prod-field prod-col-2"><label for="und">Unidade <span class="prod-required">*</span></label><select class="form-control" id="und" name="und"><option value="">Selecione</option>@foreach ($und_medida as $item)<option value="{{ $item->und }}" {{ old('und', $preUnidade) == $item->und ? 'selected' : '' }}>{{ $item->descricao }}</option>@endforeach</select></div>
                <div class="prod-field prod-col-2"><label for="tipo">Tipo <span class="prod-required">*</span></label><select class="form-control" id="tipo" name="tipo"><option value="">Selecione</option><option value="Consumo" {{ old('tipo') == 'Consumo' ? 'selected' : '' }}>Consumo</option><option value="Epi" {{ old('tipo') == 'Epi' ? 'selected' : '' }}>EPI</option><option value="Servico" {{ old('tipo') == 'Servico' ? 'selected' : '' }}>Serviço</option><option value="Imobilizado" {{ old('tipo') == 'Imobilizado' ? 'selected' : '' }}>Imobilizado</option></select></div>
                <div class="prod-field prod-col-2"><label for="mov_estoque">Movimenta estoque <span class="prod-required">*</span></label><select class="form-control" id="mov_estoque" name="mov_estoque"><option value="Sim" {{ old('mov_estoque') == 'Sim' ? 'selected' : '' }}>Sim</option><option value="Nao" {{ old('mov_estoque') == 'Nao' ? 'selected' : '' }}>Não</option></select></div>
            </div>
            <div class="prod-sync-checks">
                <div class="prod-sync-check" data-check="grupo"><div class="prod-sync-check-name">Grupo e subgrupo</div><div class="prod-sync-status">Aguardando seleção</div></div>
                <div class="prod-sync-check" data-check="unidade"><div class="prod-sync-check-name">Unidades</div><div class="prod-sync-status">Aguardando seleção</div></div>
                <div class="prod-sync-check" data-check="duplicidade"><div class="prod-sync-check-name">Duplicidade</div><div class="prod-sync-status">Aguardando descrição</div></div>
            </div></div>
        </div>

        <div class="prod-card">
            <div class="prod-card-header"><div class="prod-card-title-wrap"><div class="prod-card-icon"><i class="fas fa-exchange-alt"></i></div><div><h2 class="prod-card-title">Conversões de unidade</h2><div class="prod-card-desc">As conversões também serão replicadas nas três bases</div></div></div><button type="button" class="prod-btn prod-btn-light prod-btn-sm addsectionItem"><i class="fas fa-plus"></i> Adicionar conversão</button></div>
            <div class="prod-card-body"><div class="prod-note"><i class="fas fa-info-circle"></i><span>Configure esta seção somente quando o produto utilizar uma unidade diferente da unidade principal.</span></div><div class="prod-conversion-head"><span>Unidade convertida</span><span>Fator</span><span>Operação</span><span></span></div><div id="sectionItem"><div class="prod-conversion-row sectionItem"><select class="form-control" name="und_conv[]"><option value="">Selecione</option>@foreach ($und_medida as $item_med)<option value="{{ $item_med->und }}">{{ $item_med->descricao }}</option>@endforeach</select><input class="form-control" type="number" step="any" name="conversao[]" value="1"><select class="form-control" name="operador[]"><option value="*">Multiplicador</option><option value="/">Divisor</option></select><button type="button" class="prod-btn prod-btn-danger removeItem" title="Remover"><i class="fas fa-minus"></i></button></div></div></div>
        </div>

        <div class="prod-card">
            <div class="prod-card-header"><div class="prod-card-title-wrap"><div class="prod-card-icon"><i class="fas fa-check-double"></i></div><div><h2 class="prod-card-title">Prévia da sincronização</h2><div class="prod-card-desc">Correspondências encontradas antes da gravação</div></div></div><span class="prod-sync-chip prod-sync-situacao" id="sync-situacao">Pendente</span></div>
            <div class="prod-card-body">
                <div class="prod-sync-summary">
                    <div class="prod-sync-head">Base</div><div class="prod-sync-head">Próximo código</div><div class="prod-sync-head">Grupo / Subgrupo</div><div class="prod-sync-head">Unidade</div>
                    @foreach ($basesSincronizadas as $base => $nomeBase)
                    <div class="prod-sync-cell">{{ $nomeBase }}</div><div class="prod-sync-cell prod-sync-code" data-base="{{ $base }}" data-col="codigo">—</div><div class="prod-sync-cell" data-base="{{ $base }}" data-col="grupo">—</div><div class="prod-sync-cell" data-base="{{ $base }}" data-col="unidade">—</div>
                    @endforeach
                </div>
                <div class="prod-sync-erros" id="sync-erros" style="display:none"></div>
            </div>
        </div>

        <div class="prod-sync-footer">
            <div class="prod-sync-feedback" id="sync-feedback">Preencha os campos obrigatórios para validar nas três bases.</div>
            <div class="prod-actions"><a href="{{ route('prod.listAll') }}" class="prod-btn prod-btn-light">Cancelar</a><button type="button" class="prod-btn prod-btn-blue" id="sync-validar"><i class="fas fa-search"></i> Validar nas 3 bases</button><button type="submit" class="prod-btn prod-btn-green salvar"><i class="fas fa-check"></i> Salvar nas 3 bases</button></div>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/projeto/produto.js?v='.env('VERSAO_JS', time())) }}"></script>
<script src="{{ asset('js/projeto/produto_sincronizado.js?v='.env('VERSAO_JS', time())) }}"></script>
@endpush
