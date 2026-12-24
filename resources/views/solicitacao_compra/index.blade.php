@extends('layouts.model')
@section('content')
@include('solicitacao_compra._status_css')
@include('compras._assets')
@include('solicitacao_compra._listagem_css')
<div class="nfm cmp">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-clipboard-list"></i></span>
        <div class="cmp-txt">
            <h1>Solicitações da Engenharia</h1>
            <p>Acompanhe, analise e conclua os pedidos de material vindos das obras.</p>
        </div>
        <div class="nfm-actions">
            <a class="nfm-btn primary" href="{{ route('solicitacaoCompra.create', ['return_url'=>request()->fullUrl()]) }}"><i class="fas fa-plus"></i> Nova solicitação</a>
        </div>
    </div>

    @if(session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif

    <div class="nfm-cards">
        <div class="nfm-card nfm-metric"><div><small>Solicitações no filtro</small><strong>{{ number_format($solicitacoes->total(), 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-clipboard-list"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Aguardando conclusão por Compras</small><strong>{{ $qtdAguardando }}</strong></div><span class="nfm-icon ambar"><i class="fas fa-hourglass-half"></i></span></div>
    </div>

    <form id="form-filtros-solicitacao" method="GET" autocomplete="off" action="{{ route('solicitacaoCompra.index') }}" class="nfm-card nfm-filters">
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
<div class="table-responsive"><table class="nfm-table compacta tabela-solicitacoes"><thead><tr><th class="col-cod">Cód.</th><th class="col-nr">N. Solicitação</th><th class="col-data">Data</th><th class="col-data">Necessidade</th><th class="col-data">Entrega</th><th class="col-cc">Centro de Custo</th><th class="col-itens">Itens</th><th class="col-itens">Pendentes</th><th class="col-status">Status</th><th>Observação</th><th class="col-acao">Ação</th></tr></thead><tbody>
@forelse($solicitacoes as $item)<tr><td>{{ $item->id }}</td><td>{{ $item->nr_solicitacao }}</td><td>{{ $item->data_solicitacao ? date('d/m/Y', strtotime($item->data_solicitacao)) : '' }}</td><td>{{ $item->data_necessidade ? date('d/m/Y', strtotime($item->data_necessidade)) : '' }}</td><td>{{ $item->entrega_geral ? date('d/m/Y', strtotime($item->entrega_geral)) : '-' }}</td><td class="col-cc">{{ $item->id_centro_custo }} - {{ $item->centro_custo_nome }}</td><td class="text-center">{{ $item->qtd_itens }}</td><td class="text-center">{{ $item->qtd_pendentes }}</td><td class="col-status">{!! \App\Support\StatusSolicitacao::badge($item->status) !!}</td><td>{{ $item->obs }}</td><td class="col-acao"><div class="acoes-solicitacao"><a href="{{ route('solicitacaoCompra.relatorio', ['id'=>$item->id, 'return_url'=>request()->fullUrl()]) }}" target="_blank" class="btn btn-outline-secondary btn-sm"><i class="fas fa-print"></i> Imprimir</a> @if(in_array($item->status, ['SOLICITADO','EM ANALISE','PARCIAL'], true))<a href="{{ route('solicitacaoCompra.cotacao', ['id'=>$item->id]) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-balance-scale"></i> Cotar</a> @endif<a href="{{ route('solicitacaoCompra.analise', ['id'=>$item->id, 'return_url'=>request()->fullUrl()]) }}" class="btn btn-info btn-sm"><i class="fas fa-cart-plus"></i> {{ $item->status == 'SOLICITADO' ? 'Pedido direto' : 'Ver pedido' }}</a> @if(!$item->tem_pedido)<a href="{{ route('solicitacaoCompra.edit', ['id'=>$item->id, 'origem'=>'geral', 'return_url'=>request()->fullUrl()]) }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit"></i> Editar</a> <button type="button" class="btn btn-outline-danger btn-sm excluir-solicitacao" data-id="{{ $item->id }}" data-nr="{{ $item->nr_solicitacao }}" data-url="{{ route('solicitacaoCompra.destroy', ['id'=>$item->id]) }}"><i class="fas fa-trash"></i> Excluir</button>@endif</div></td></tr>
@empty<tr><td colspan="11" class="text-center">Nenhuma solicitação encontrada.</td></tr>@endforelse
</tbody></table></div><div class="nfm-footer">{{ $solicitacoes->links() }}</div>
    </div>
</div>
@endsection

@push('scripts')
@include('solicitacao_compra._filtros_js', ['chaveFiltros'=>'filtros_solicitacao_compra_geral'])
@include('solicitacao_compra._excluir_js')
@endpush
