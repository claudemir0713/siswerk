@extends('layouts.model')
@section('content')
<div class="nfm cmp">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-cogs"></i></span>
        <div class="cmp-txt">
            <h1>Requisição</h1>
            <p>Materiais transferidos entre centros de custo.</p>
        </div>
        <div class="nfm-actions">
            <a class="nfm-btn primary" href="{{ route('requisicao.formAddRequisicao') }}"><i class="fas fa-plus"></i> Nova requisição</a>
        </div>
    </div>

    @if (session()->get('success'))
        <div class="alert alert-success">{{ session()->get('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="nfm-cards">
        <div class="nfm-card nfm-metric"><div><small>Requisições</small><strong>{{ number_format($requisicoes->total(), 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-cogs"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Quantidade nesta página</small><strong>{{ number_format($requisicoes->sum('Qtd_baixada'), 2, ',', '.') }}</strong></div><span class="nfm-icon ambar"><i class="fas fa-boxes"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Valor nesta página</small><strong>R$ {{ number_format($requisicoes->sum('Valor'), 2, ',', '.') }}</strong></div><span class="nfm-icon verde"><i class="fas fa-dollar-sign"></i></span></div>
    </div>

    <form method="get" action="{{ route('requisicao.listAll') }}" class="nfm-card nfm-filters">
        @csrf
        <div class="cmp-grade">
            <div class="nfm-field cmp-2"><label>Empreendimento</label><input type="text" name="ca" value=""></div>
            <button class="nfm-btn primary" type="submit"><i class="fas fa-filter"></i> Filtrar</button>
        </div>
    </form>

    <div class="nfm-card">
        <div class="nfm-table-title">
            <h3>Requisições registradas</h3>
            <span>{{ $requisicoes->total() }} registro(s) · página {{ $requisicoes->currentPage() }} de {{ $requisicoes->lastPage() }}</span>
        </div>
        {{-- sem nfm-table-wrap: a rolagem cortaria o menu "Ação" --}}
        <div>
            <table class="nfm-table curta">
                <thead>
                    <tr><th>#</th><th>Material</th><th>Despesa</th><th>Origem</th><th>Destino</th><th class="r">Qtd</th><th class="r">Valor</th><th>Ação</th></tr>
                </thead>
                <tbody>
                    @forelse ($requisicoes as $requisicao)
                        <tr>
                            <td><span class="cmp-num">{{ $requisicao->Id }}</span></td>
                            <td class="nfm-forn">{{ $requisicao->produto }}</td>
                            <td>{{ $requisicao->Conta }}</td>
                            <td>{{ $requisicao->origem }}</td>
                            <td>{{ $requisicao->destino }}</td>
                            <td class="r">{{ number_format($requisicao->Qtd_baixada, 2, ',', '.') }}</td>
                            <td class="r"><b>{{ number_format($requisicao->Valor, 2, ',', '.') }}</b></td>
                            <td>
                                <div class="btn-group">
                                    <button type="button" class="nfm-btn light sm dropdown-toggle" data-toggle="dropdown" data-boundary="viewport"><i class="fas fa-cogs"></i> Ação</button>
                                    <div class="dropdown-menu dropdown-menu-right cmp-menu">
                                        <a class="dropdown-item" href="{{ route('requisicao.formEditRequisicao', $requisicao->Id) }}">
                                            <i class="far fa-edit"></i><span>Editar</span>
                                        </a>
                                        <a class="dropdown-item" href="#">
                                            <form action="{{ route('requisicao.destroy', ['requisicao' => $requisicao->Id]) }}" method="POST">
                                                @csrf
                                                @method('delete')
                                                <input type="hidden" name="ca" value="{{ $requisicao->Id }}">
                                                <i class="far fa-trash-alt"></i>
                                                <input type="submit" class="btn btn-default delete" value="Eliminar">
                                            </form>
                                        </a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="nfm-vazio"><i class="fas fa-inbox"></i>Nenhuma requisição encontrada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="nfm-footer">{{ $requisicoes->links() }}</div>
    </div>
</div>
@include('compras._assets')
@endsection
