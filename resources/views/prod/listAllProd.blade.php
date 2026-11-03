@extends('layouts.model')
@push('styles')
<link href="{{ asset('css/produto.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">
@endpush
@section('content')
<div class="prod-page">
    <div class="prod-page-header">
        <div><div class="prod-eyebrow">Cadastros</div><h1 class="prod-title">Produtos</h1><p class="prod-subtitle">Consulte e gerencie os produtos utilizados nas operações.</p></div>
        <div class="prod-actions"><a class="prod-btn prod-btn-primary" href="{{ route('prod.formAddProd') }}"><i class="fas fa-plus"></i> Novo produto</a></div>
    </div>
    <div class="prod-card">
        <div class="prod-card-header"><div class="prod-card-title-wrap"><div class="prod-card-icon"><i class="fas fa-search"></i></div><div><h2 class="prod-card-title">Filtros de pesquisa</h2><div class="prod-card-desc">Localize pelo código ou pela descrição</div></div></div></div>
        <div class="prod-card-body">
            <form method="get" action="{{ route('prod.listAll') }}">
                <div class="prod-filter-grid">
                    <div class="prod-field"><label for="codigo">Código</label><input class="form-control" id="codigo" type="text" name="codigo" value="{{ $filtroCodigo }}" placeholder="Ex.: 4"></div>
                    <div class="prod-field"><label for="descricao">Descrição</label><input class="form-control" id="descricao" type="text" name="descricao" value="{{ $filtroProduto }}" placeholder="Digite parte da descrição"></div>
                    <div class="prod-actions"><button class="prod-btn prod-btn-primary" type="submit"><i class="fas fa-search"></i> Pesquisar</button><a class="prod-btn prod-btn-light" href="{{ route('prod.listAll') }}">Limpar</a></div>
                </div>
            </form>
        </div>
        <div class="prod-result-bar"><span><strong>{{ $prod->total() }} produtos</strong> encontrados</span><span>Ordenação: descrição</span></div>
        <div class="prod-table-wrap">
            <table class="prod-table"><thead><tr><th style="width:120px">Código</th><th>Descrição</th><th style="width:160px">Unidade</th><th style="width:120px;text-align:right">Ações</th></tr></thead><tbody>
            @forelse ($prod as $item)
                <tr><td>{{ str_pad($item->Id, 6, '0', STR_PAD_LEFT) }}</td><td><div class="prod-name">{{ $item->descricao }}</div><div class="prod-code">Produto cadastrado</div></td><td><span class="prod-badge">{{ $item->und }}</span></td><td class="prod-table-actions">
                    <div class="dropdown"><button type="button" class="prod-btn prod-btn-light prod-btn-sm dropdown-toggle" data-toggle="dropdown"><i class="fas fa-cog"></i> Ações</button>
                        <div class="dropdown-menu dropdown-menu-right"><a class="dropdown-item" href="{{ route('prod.formEditprod', $item->Id) }}"><i class="far fa-edit mr-2"></i> Editar</a>
                            <form action="{{ route('prod.destroy', ['prod' => $item->Id]) }}" method="POST" class="m-0">@csrf @method('DELETE')<button type="submit" class="dropdown-item delete"><i class="far fa-trash-alt mr-2"></i> Eliminar</button></form>
                        </div>
                    </div>
                </td></tr>
            @empty
                <tr><td colspan="4"><div class="prod-empty"><i class="fas fa-box-open fa-2x mb-3"></i><br>Nenhum produto encontrado.</div></td></tr>
            @endforelse
            </tbody></table>
        </div>
        <div>{{ $prod->appends(request()->query())->links() }}</div>
    </div>
</div>
@endsection