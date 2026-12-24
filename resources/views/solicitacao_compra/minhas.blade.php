@extends('layouts.model')
@section('content')
@include('solicitacao_compra._status_css')
@include('compras._assets')
@include('solicitacao_compra._minhas_css')
<div class="nfm cmp">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-clipboard-list"></i></span>
        <div class="cmp-txt">
            <h1>Solicitações da Engenharia</h1>
            <p>Consulte e acompanhe as solicitações cadastradas.</p>
        </div>
        <div class="nfm-actions">
            <a class="nfm-btn primary" href="{{ route('solicitacaoCompra.create', ['origem'=>'minhas', 'return_url'=>request()->fullUrl()]) }}"><i class="fas fa-plus"></i> Nova solicitação</a>
        </div>
    </div>

    <div class="nfm-cards">
        <div class="nfm-card nfm-metric"><div><small>Solicitações no filtro</small><strong>{{ number_format($solicitacoes->total(), 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-clipboard-list"></i></span></div>
    </div>

    <form id="form-filtros-solicitacao" method="GET" autocomplete="off" action="{{ route('solicitacaoCompra.minhas') }}" class="nfm-card nfm-filters">
        <div class="cmp-grade">
            <div class="nfm-field"><label>Nº Solicitação</label><input name="nr_solicitacao" value="{{ request('nr_solicitacao') }}"></div>
            <div class="nfm-field"><label>Data</label><input type="date" name="data_solicitacao" value="{{ request('data_solicitacao') }}"></div>
            <div class="nfm-field"><label>Status</label><select name="status" class="sem-chosen"><option value="">Todos</option>@foreach(['SOLICITADO','EM ANALISE','PARCIAL','PEDIDO GERADO','CANCELADO'] as $status)<option value="{{ $status }}" {{ request('status') == $status ? 'selected' : '' }}>{{ \App\Support\StatusSolicitacao::rotulo($status) }}</option>@endforeach</select></div>
            <div class="nfm-field cmp-2"><label>Obra</label><select name="id_centro_custo" class="sem-chosen cmp-busca"><option value="">Todas</option>@foreach($obras as $obra)<option value="{{ $obra->Cod }}" {{ request('id_centro_custo') == $obra->Cod ? 'selected' : '' }}>{{ $obra->Cod }} - {{ $obra->Ca }}</option>@endforeach</select></div>
            <div class="nfm-field"><label>Observação</label><input name="obs" value="{{ request('obs') }}"></div>
            <button type="submit" class="nfm-btn primary"><i class="fas fa-filter"></i> Filtrar</button>
            <button type="button" id="limpar-filtros" class="nfm-btn light"><i class="fas fa-eraser"></i> Limpar filtros</button>
        </div>
    </form>

    <div class="nfm-card">
        <div class="nfm-table-title"><h3>Solicitações</h3><span>{{ $solicitacoes->total() }} registro(s) · página {{ $solicitacoes->currentPage() }} de {{ $solicitacoes->lastPage() }}</span></div>
<div class="minhas-scroll">
<table class="nfm-table compacta tabela-minhas table-striped">
<thead><tr><th class="mi-cod">Cód.</th><th class="mi-nr">N. Solicitação</th><th class="mi-data">Data</th><th class="mi-nec">Necessidade</th><th class="mi-nec">Entrega</th><th class="mi-cc">Centro de Custo</th><th class="mi-itens">Itens</th><th class="mi-status">Status</th><th class="mi-acao">Ação</th></tr></thead>
@forelse($solicitacoes as $item)
<tbody class="mi-grupo">
<tr>
<td class="mi-cod">{{ $item->id }}</td><td class="mi-nr">{{ $item->nr_solicitacao }}</td><td class="mi-data">{{ $item->data_solicitacao ? date('d/m/Y', strtotime($item->data_solicitacao)) : '' }}</td><td class="mi-nec">{{ $item->data_necessidade ? date('d/m/Y', strtotime($item->data_necessidade)) : '' }}</td><td class="mi-nec">{{ $item->entrega_geral ? date('d/m/Y', strtotime($item->entrega_geral)) : '-' }}</td><td class="mi-cc">{{ $item->id_centro_custo }} - {{ $item->centro_custo_nome }}</td><td class="mi-itens">{{ $item->qtd_itens }}</td><td class="mi-status">{!! \App\Support\StatusSolicitacao::badge($item->status) !!}</td><td class="mi-acao"><div class="acoes-minhas"><a href="{{ route('solicitacaoCompra.relatorio', ['id'=>$item->id, 'return_url'=>request()->fullUrl()]) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print"></i> Imprimir</a> @if(!$item->tem_pedido)<a href="{{ route('solicitacaoCompra.edit', ['id'=>$item->id, 'return_url'=>request()->fullUrl()]) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit"></i> Editar</a> <button type="button" class="btn btn-outline-danger btn-sm excluir-solicitacao" data-id="{{ $item->id }}" data-nr="{{ $item->nr_solicitacao }}" data-url="{{ route('solicitacaoCompra.destroy', ['id'=>$item->id]) }}"><i class="fas fa-trash"></i> Excluir</button>@endif</div></td>
</tr>
@if(trim((string) $item->obs) !== '')<tr class="mi-obs-linha"><td colspan="9"><strong>Observação:</strong> {{ trim($item->obs) }}</td></tr>@endif
</tbody>
@empty<tbody><tr><td colspan="9" class="text-center">Nenhuma solicitação da Engenharia encontrada.</td></tr></tbody>@endforelse
</table>
</div>
<div class="nfm-footer">{{ $solicitacoes->links() }}</div>
    </div>
</div>
@endsection

@push('scripts')
@include('solicitacao_compra._filtros_js', ['chaveFiltros'=>'filtros_solicitacao_compra_minhas'])
@include('solicitacao_compra._excluir_js')
@endpush
