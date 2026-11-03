@extends('layouts.model')
@section('content')
@include('solicitacao_compra._status_css')
@include('solicitacao_compra._filtro_botoes_css')
@include('solicitacao_compra._minhas_css')
<div class="row">
    <div class="col-md-8"><h3><i class="fas fa-clipboard-list"></i> Solicitações da Engenharia</h3></div>
    <div class="col-md-4 text-right"><a href="{{ route('solicitacaoCompra.create', ['origem'=>'minhas', 'return_url'=>request()->fullUrl()]) }}" class="btn btn-success btn-sm"><i class="fas fa-plus"></i> Nova Solicitação</a></div>
</div>
<hr>
<div class="alert alert-info fonte-10">Consulte e acompanhe as solicitações cadastradas.</div>
<form id="form-filtros-solicitacao" method="GET" autocomplete="off" action="{{ route('solicitacaoCompra.minhas') }}" class="card card-body fonte-10 mb-3">
    <div class="row">
        <div class="form-group col-md-2">N. Solicitação:<input name="nr_solicitacao" class="form-control fonte-10" value="{{ request('nr_solicitacao') }}"></div>
        <div class="form-group col-md-2">Data:<input type="date" name="data_solicitacao" class="form-control fonte-10" value="{{ request('data_solicitacao') }}"></div>
        <div class="form-group col-md-2">Status:<select name="status" class="form-control fonte-10"><option value="">Todos</option>@foreach(['SOLICITADO','EM ANALISE','PARCIAL','PEDIDO GERADO','CANCELADO'] as $status)<option value="{{ $status }}" {{ request('status') == $status ? 'selected' : '' }}>{{ \App\Support\StatusSolicitacao::rotulo($status) }}</option>@endforeach</select></div>
        <div class="form-group col-md-2">Obra:<select name="id_centro_custo" class="form-control fonte-10"><option value="">Todas</option>@foreach($obras as $obra)<option value="{{ $obra->Cod }}" {{ request('id_centro_custo') == $obra->Cod ? 'selected' : '' }}>{{ $obra->Cod }} - {{ $obra->Ca }}</option>@endforeach</select></div><div class="form-group col-md">Observação:<input name="obs" class="form-control fonte-10" value="{{ request('obs') }}"></div>
        <div class="form-group col-md-auto">&nbsp;<br><div class="filtro-botoes"><button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-play"></i> Filtrar</button><button type="button" id="limpar-filtros" class="btn btn-outline-secondary btn-sm btn-limpar-filtros"><i class="fas fa-eraser"></i> Limpar filtros</button></div></div>
    </div>
</form>
<div class="minhas-scroll">
<table class="table table-bordered table-condensed table-striped fonte-10 tabela-minhas">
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
{{ $solicitacoes->links() }}
@endsection

@push('scripts')
@include('solicitacao_compra._filtros_js', ['chaveFiltros'=>'filtros_solicitacao_compra_minhas'])
@include('solicitacao_compra._excluir_js')
@endpush
