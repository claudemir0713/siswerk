@extends('layouts.model')

@section('content')
    @include('pedido._status_css')
    @php
        $dateForm = $dateForm ?? [];
        $f = function ($k) use ($dateForm) { return array_key_exists($k, $dateForm) ? $dateForm[$k] : ''; };
        $stats = $stats ?? ['pedidos' => 0, 'valor' => 0, 'abertos' => 0, 'divergentes' => 0];
        $filtrado = $f('id') || $f('nr_pedido') || $f('fornecedor') || $f('data_pedido') || $f('status') || $f('obs');
        $fmtValor = function ($v) {
            return $v >= 1000000 ? 'R$ ' . number_format($v / 1000000, 2, ',', '.') . ' mi'
                : ($v >= 100000 ? 'R$ ' . number_format($v / 1000, 0, ',', '.') . ' mil' : 'R$ ' . number_format($v, 2, ',', '.'));
        };
        $statusOpcoes = ['ABERTO' => 'Aberto', 'PARCIAL' => 'Parcialmente atendido', 'ATENDIDO' => 'Atendido', 'DIVERGENTE' => 'Divergente', 'CANCELADO' => 'Cancelado', 'ENCERRADO' => 'Encerrado'];
    @endphp
    <div class="nfm">
        <div class="nfm-head">
            <div>
                <h1>Pedidos de Compra</h1>
                <p>Acompanhe pedidos, notas vinculadas e recebimentos.</p>
            </div>
            <div class="nfm-actions">
                <a class="nfm-btn light" href="{{ route('pedido.importar') }}">
                    <i class="fas fa-file-excel"></i> Importar
                </a>
                <a class="nfm-btn primary" href="{{ route('pedido.create') }}">
                    <i class="fas fa-plus"></i> Novo pedido
                </a>
            </div>
        </div>

        <div class="nfm-cards">
            <div class="nfm-card nfm-metric"><div><small>Pedidos {{ $filtrado ? 'filtrados' : 'registrados' }}</small><strong>{{ number_format($stats['pedidos'], 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-dolly"></i></span></div>
            <div class="nfm-card nfm-metric"><div><small>Valor total</small><strong title="R$ {{ number_format($stats['valor'], 2, ',', '.') }}">{{ $fmtValor($stats['valor']) }}</strong></div><span class="nfm-icon"><i class="fas fa-dollar-sign"></i></span></div>
            <div class="nfm-card nfm-metric"><div><small>Em aberto / parciais</small><strong>{{ number_format($stats['abertos'], 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-hourglass-half"></i></span></div>
            <div class="nfm-card nfm-metric"><div><small>Divergentes</small><strong>{{ number_format($stats['divergentes'], 0, ',', '.') }}</strong></div><span class="nfm-icon pdm-icon-red"><i class="fas fa-exclamation-triangle"></i></span></div>
        </div>

        <form method="get" action="{{ route('pedido.listAll') }}" class="nfm-card nfm-filters">
            <div class="nfm-filter-grid pdm-filter-grid">
                <div class="nfm-field"><label>Código</label><input type="text" name="id" value="{{ $f('id') }}"></div>
                <div class="nfm-field"><label>Nº Pedido</label><input type="text" name="nr_pedido" value="{{ $f('nr_pedido') }}"></div>
                <div class="nfm-field nfm-wide"><label>Fornecedor</label><input type="text" name="fornecedor" value="{{ $f('fornecedor') }}" placeholder="Código ou nome do fornecedor"></div>
                <div class="nfm-field"><label>Data do pedido</label><input type="date" name="data_pedido" value="{{ $f('data_pedido') }}"></div>
                <div class="nfm-field">
                    <label>Status</label>
                    <select name="status" class="sem-chosen">
                        <option value="">Todos</option>
                        @foreach ($statusOpcoes as $valor => $rotulo)
                            <option value="{{ $valor }}" {{ strtoupper((string) $f('status')) === $valor ? 'selected' : '' }}>{{ $rotulo }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="nfm-field nfm-wide"><label>Observação</label><input type="text" name="obs" value="{{ $f('obs') }}"></div>
                <div class="nfm-filter-btns">
                    <button class="nfm-btn primary" type="submit"><i class="fas fa-search"></i> Filtrar</button>
                    <a class="nfm-btn light" href="{{ route('pedido.listAll') }}">Limpar</a>
                </div>
            </div>
        </form>

        <div class="nfm-card">
            <div class="nfm-table-title">
                <h3>Pedidos registrados</h3>
                <span>{{ $pedidos->total() }} registro(s) · página {{ $pedidos->currentPage() }} de {{ $pedidos->lastPage() }}</span>
            </div>
            <div class="nfm-table-wrap">
                <table class="nfm-table tabela-pedidos">
                    <thead>
                        <tr>
                            <th>Cód.</th><th>Nº Pedido</th><th>Fornecedor</th><th>Pedido</th><th>Entrega</th><th>Status</th><th>Cond. Pgto.</th><th class="r">Total</th><th>Observação</th><th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pedidos as $item)
                            <tr>
                                <td>{{ $item->id }}</td>
                                <td><b>{{ $item->nr_pedido }}</b></td>
                                <td class="nfm-forn">
                                    @if (!empty($item->fornecedor_nome))
                                        {{ $item->fornecedor_cod }} - {{ $item->fornecedor_nome }}
                                    @else
                                        <span class="text-muted">Sem fornecedor</span>
                                    @endif
                                </td>
                                <td>{{ $item->data_pedido ? date('d/m/Y', strtotime($item->data_pedido)) : '' }}</td>
                                <td>{{ $item->data_entrega ? date('d/m/Y', strtotime($item->data_entrega)) : '' }}</td>
                                <td class="col-status">{!! \App\Support\StatusPedido::badge($item->status) !!}</td>
                                <td>{{ $item->cond_pgto ?: '—' }}</td>
                                <td class="r"><b>{{ number_format($item->total ?? 0, 2, ',', '.') }}</b></td>
                                <td class="pdm-obs" title="{{ $item->obs }}">{{ $item->obs }}</td>
                                <td>
                                    <div class="btn-group">
                                        <button type="button" class="nfm-btn light sm dropdown-toggle" data-toggle="dropdown">
                                            <i class="fas fa-cogs"></i> Ação
                                        </button>
                                        <div class="dropdown-menu">
                                            <a class="dropdown-item" href="{{ route('pedido.formEdit', ['id' => $item->id]) }}">
                                                <i class="far fa-edit"></i>&nbsp;&nbsp;&nbsp;<span>Notas e recebimentos</span>
                                            </a>
                                            @if ((string) $item->status === 'ABERTO')
                                                <a class="dropdown-item eliminar-pedido" href="#" data-id="{{ $item->id }}"
                                                    data-url="{{ route('pedido.destroy') }}">
                                                    <i class="far fa-trash-alt"></i>&nbsp;&nbsp;&nbsp;<span>Eliminar</span>
                                                </a>
                                            @endif
                                            <a class="dropdown-item" href="{{ route('pedido.relatorioFornecedor', ['id' => $item->id]) }}" target="_blank">
                                                <i class="fas fa-print"></i>&nbsp;&nbsp;&nbsp;<span>Relatório do fornecedor</span>
                                            </a>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="nfm-vazio">Nenhum pedido encontrado para os filtros informados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="nfm-footer">
                {{ $pedidos->links() }}
            </div>
        </div>
    </div>

    @php $nfmCss = 'css/nfc/nfc-moderno.css'; @endphp
    <link href="{{ asset($nfmCss) }}?v={{ @filemtime(public_path($nfmCss)) }}" rel="stylesheet">
    <style>
        .pdm-filter-grid { grid-template-columns: .6fr .8fr 1.6fr .9fr 1fr 1.2fr auto; }
        .pdm-icon-red { background: #fdecee; color: #d94752; }
        .pdm-obs { max-width: 220px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #6f7f90; }
        .nfm-table td.col-status { white-space: nowrap; }
        .nfm .pedido-status { padding: 5px 10px; font-size: 10.5px; }
        @media (max-width: 1100px) { .pdm-filter-grid { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 720px) { .pdm-filter-grid { grid-template-columns: 1fr; } }
    </style>
@endsection

@push('scripts')
@include('pedido._eliminar_js')
@endpush
