@extends('layouts.model')
@push('styles')
<link href="{{ asset('css/serie.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">
@endpush
@section('content')
<div class="serie-page">
    <div class="serie-page-header">
        <div><div class="serie-eyebrow">Cadastros</div><h1 class="serie-title">Séries</h1><p class="serie-subtitle">Consulte e gerencie as séries utilizadas nos lançamentos.</p></div>
        <div class="serie-actions"><a class="serie-btn serie-btn-primary" href="{{ route('serie.formAdd') }}"><i class="fas fa-plus"></i> Nova série</a></div>
    </div>
    <div class="serie-card">
        <div class="serie-card-header"><div class="serie-card-title-wrap"><div class="serie-card-icon"><i class="fas fa-search"></i></div><div><h2 class="serie-card-title">Filtros de pesquisa</h2><div class="serie-card-desc">Localize pelo código, série ou último número</div></div></div></div>
        <div class="serie-card-body">
            <form method="get" action="{{ route('serie.listAll') }}">
                <div class="serie-filter-grid">
                    <div class="serie-field"><label for="codigo">Código</label><input class="form-control" id="codigo" type="text" name="codigo" value="{{ $filtroCodigo }}" placeholder="Ex.: 1"></div>
                    <div class="serie-field"><label for="serie">Série</label><input class="form-control" id="serie" type="text" name="serie" value="{{ $filtroSerie }}" placeholder="Digite parte da descrição"></div>
                    <div class="serie-field"><label for="numero">Última nota</label><input class="form-control" id="numero" type="text" name="numero" value="{{ $filtroNumero }}" placeholder="Ex.: 116"></div>
                    <div class="serie-actions"><button class="serie-btn serie-btn-primary" type="submit"><i class="fas fa-search"></i> Pesquisar</button><a class="serie-btn serie-btn-light" href="{{ route('serie.listAll') }}">Limpar</a></div>
                </div>
            </form>
        </div>
        <div class="serie-result-bar"><span><strong>{{ $series->total() }} séries</strong> encontradas</span><span>Ordenação: descrição</span></div>
        <div class="serie-table-wrap">
            <table class="serie-table"><thead><tr><th style="width:150px">Código</th><th>Série</th><th style="width:180px">Última nota</th><th style="width:140px;text-align:right">Ações</th></tr></thead><tbody>
            @forelse($series as $item)
                <tr><td>{{ $item->Cod }}</td><td><strong>{{ $item->Serie }}</strong></td><td>{{ number_format((int) $item->NumNf, 0, ',', '.') }}</td><td><div class="serie-row-actions"><a class="serie-action-btn" href="{{ route('serie.formEdit', ['id'=>$item->Cod]) }}" title="Editar"><i class="fas fa-pen"></i></a><button class="serie-action-btn serie-action-danger delete" type="button" id="{{ $item->Cod }}" route="{{ route('serie.destroy') }}" origem="serie" title="Excluir"><i class="fas fa-trash"></i></button></div></td></tr>
            @empty
                <tr><td colspan="4"><div class="serie-empty"><i class="fas fa-inbox"></i><strong>Nenhuma série encontrada</strong><span>Revise os filtros ou cadastre uma nova série.</span></div></td></tr>
            @endforelse
            </tbody></table>
        </div>
        @if($series->hasPages())<div class="serie-pagination">{{ $series->links() }}</div>@endif
    </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/projeto/serie.js?v='.env('VERSAO_JS', time())) }}"></script>
@endpush
