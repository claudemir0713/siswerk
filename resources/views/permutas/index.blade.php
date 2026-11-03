@extends('layouts.model')
@section('content')
    @php
        $brl = function ($v) { return 'R$ ' . number_format((float) $v, 2, ',', '.'); };
        $classeSituacao = [
            'Pendente de recebimento' => 'b-pending', 'Recebido' => 'b-neutral', 'Em regularização' => 'b-doc',
            'Disponível para venda' => 'b-ready', 'Disponível' => 'b-ready', 'Em negociação' => 'b-nego',
            'Vendido' => 'b-sold', 'Encerrado' => 'b-closed', 'Cancelado' => 'b-cancel',
        ];
        $classeTitulacao = [
            'Não iniciada' => 'b-neutral', 'Documentos pendentes' => 'b-pending', 'Em conferência' => 'b-doc',
            'Em transferência' => 'b-nego', 'Registrada' => 'b-ready', 'Dispensada' => 'b-closed',
        ];
        $url = function ($nome) { return route($nome, ['id' => '__ID__']); };
    @endphp
    <link href="{{ asset('css/permutas/gestao-permutas.css') }}?v={{ @filemtime(public_path('css/permutas/gestao-permutas.css')) }}" rel="stylesheet">

    <div class="pmx">
        <div class="px-heading">
            <div class="px-title">
                <h1><i class="fas fa-exchange-alt"></i> Gestão de Permutas</h1>
                <p>Recebimento, regularização, disponibilidade e venda dos bens recebidos em permuta.</p>
            </div>
            <button type="button" class="px-btn primary" id="pxNova"><i class="fas fa-plus"></i> Nova permuta manual</button>
        </div>

        <div class="px-cards">
            <div class="px-kpi"><label>BENS CONTROLADOS</label><strong>{{ number_format($ind['bens'], 0, ',', '.') }}</strong></div>
            <div class="px-kpi orange"><label>VALOR DE ENTRADA</label><strong>{{ $brl($ind['entrada']) }}</strong></div>
            <div class="px-kpi blue"><label>VALOR ATUAL</label><strong>{{ $brl($ind['atual']) }}</strong></div>
            <div class="px-kpi purple"><label>EM REGULARIZAÇÃO</label><strong>{{ number_format($ind['regularizacao'], 0, ',', '.') }}</strong></div>
            <div class="px-kpi green"><label>DISPONÍVEIS PARA VENDA</label><strong>{{ number_format($ind['disponiveis'], 0, ',', '.') }}</strong></div>
        </div>

        <div class="px-panel">
            <form class="px-filters" method="get" action="{{ route('permutas.index') }}">
                <div class="px-field"><input type="text" name="busca" value="{{ request('busca') }}" placeholder="Código, cliente, bem ou identificação"></div>
                <div class="px-field">
                    <select name="situacao" class="sem-chosen">
                        <option value="">Todas as situações</option>
                        @foreach ($situacoes as $s)
                            <option value="{{ $s }}" {{ request('situacao') === $s ? 'selected' : '' }}>{{ $s }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="px-field">
                    <select name="tipo_bem" class="sem-chosen">
                        <option value="">Todos os tipos de bem</option>
                        @foreach ($tiposBem as $t)
                            <option value="{{ $t }}" {{ request('tipo_bem') === $t ? 'selected' : '' }}>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="px-btn primary"><i class="fas fa-search"></i> Filtrar</button>
            </form>

            <div class="px-table-wrap">
                <table class="px-table">
                    <thead>
                        <tr><th>CÓDIGO</th><th>BEM</th><th>ORIGEM</th><th>CLIENTE ORIGINAL</th><th>VALOR ENTRADA</th><th>VALOR ATUAL</th><th>SITUAÇÃO</th><th>TITULAÇÃO</th><th>AÇÕES</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($permutas as $p)
                            @php
                                $titulacao = $p->situacao_titulacao ?: 'Não iniciada';
                                $liberada = in_array($p->situacao, $liberadas, true) && !$p->venda_id;
                            @endphp
                            <tr>
                                <td><span class="px-code">{{ $p->codigo }}</span></td>
                                <td><b>{{ $p->descricao }}</b><div class="px-sub">{{ trim($p->tipo_bem . ' ' . $p->identificacao) }}</div></td>
                                <td>
                                    {{ $p->empreendimento ?: 'Cadastro manual' }}
                                    @if ($p->nf || $p->id_reserva)
                                        <div class="px-sub">{{ $p->nf ? 'NF ' . $p->nf : '' }}{{ $p->nf && $p->id_reserva ? ' · ' : '' }}{{ $p->id_reserva ? 'Reserva ' . $p->id_reserva : '' }}</div>
                                    @endif
                                </td>
                                <td>{{ $p->cliente ?: '—' }}</td>
                                <td class="px-money">{{ $brl($p->valor) }}</td>
                                <td class="px-money">{{ $brl($p->valor_atual ?? $p->valor) }}</td>
                                <td><span class="px-badge {{ $classeSituacao[$p->situacao] ?? 'b-neutral' }}">{{ $p->situacao }}</span></td>
                                <td><span class="px-badge {{ $classeTitulacao[$titulacao] ?? 'b-neutral' }}">{{ $titulacao }}</span></td>
                                <td>
                                    <div class="px-actions" data-id="{{ $p->id }}">
                                        <button type="button" class="px-iconbtn" title="Detalhes" data-acao="general"><i class="fas fa-eye"></i></button>
                                        @if ($liberada)
                                            <button type="button" class="px-iconbtn" title="Gerar venda" data-acao="sale"><i class="fas fa-dollar-sign"></i></button>
                                        @endif
                                        @if (!in_array($p->situacao, ['Cancelado'], true) && !in_array($titulacao, ['Registrada', 'Dispensada'], true))
                                            <button type="button" class="px-iconbtn" title="Titulação" data-acao="title"><i class="fas fa-file-signature"></i></button>
                                        @endif
                                        <button type="button" class="px-iconbtn" title="Documentos" data-acao="docs"><i class="fas fa-paperclip"></i></button>
                                        @if ($p->venda_id)
                                            <button type="button" class="px-iconbtn" title="Financeiro da venda" data-acao="sale" data-financeiro="1"><i class="fas fa-hand-holding-usd"></i></button>
                                        @endif
                                        <button type="button" class="px-iconbtn" title="Histórico" data-acao="history"><i class="fas fa-history"></i></button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="px-vazio">Nenhuma permuta encontrada para os filtros informados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($permutas->hasPages())
                <div class="px-footer">{{ $permutas->links() }}</div>
            @endif
        </div>
    </div>

    <div class="px-overlay" id="pxOverlay"></div>
    <aside class="px-drawer" id="pxDrawer" aria-hidden="true">
        <div class="px-drawer-head">
            <div><small id="pxCodigo"></small><h2 id="pxTitulo">Detalhes da permuta</h2></div>
            <button type="button" class="px-close" id="pxFechar" aria-label="Fechar">&times;</button>
        </div>
        <div class="px-tabs" id="pxTabs">
            <button type="button" class="px-tab active" data-tab="general">Dados gerais</button>
            <button type="button" class="px-tab" data-tab="origin">Origem</button>
            <button type="button" class="px-tab" data-tab="title">Titulação</button>
            <button type="button" class="px-tab" data-tab="docs">Documentos</button>
            <button type="button" class="px-tab" data-tab="history">Histórico</button>
            <button type="button" class="px-tab" data-tab="sale">Venda</button>
        </div>
        <div class="px-drawer-body">
            <div class="px-tabview active" id="pxT-general"></div>
            <div class="px-tabview" id="pxT-origin"></div>
            <div class="px-tabview" id="pxT-title"></div>
            <div class="px-tabview" id="pxT-docs"></div>
            <div class="px-tabview" id="pxT-history"></div>
            <div class="px-tabview" id="pxT-sale"></div>
        </div>
        <div class="px-drawer-foot">
            <button type="button" class="px-btn ghost" id="pxBtnFechar">Fechar</button>
            <div>
                <button type="button" class="px-btn ghost" id="pxBtnSalvar">Salvar alterações</button>
                <button type="button" class="px-btn blue" id="pxBtnConfirmar" style="display:none" disabled>Confirmar venda e gerar financeiro</button>
            </div>
        </div>
    </aside>
@endsection

@push('scripts')
<script>
    window.PMX = {
        urls: {
            dados: @json($url('permutas.dados')),
            update: @json($url('permutas.update')),
            titulacao: @json($url('permutas.titulacao')),
            anexar: @json($url('permutas.anexar')),
            documento: @json(route('permutas.documento', ['id' => '__ID__', 'doc' => '__DOC__'])),
            removerDocumento: @json(route('permutas.removerDocumento', ['id' => '__ID__', 'doc' => '__DOC__'])),
            conferirVenda: @json($url('permutas.conferirVenda')),
            gerarVenda: @json($url('permutas.gerarVenda')),
            cancelarVenda: @json($url('permutas.cancelarVenda')),
            store: @json(route('permutas.store'))
        },
        opcoes: @json($formOpcoes),
        tiposBem: @json(\App\Services\Permuta\PermutaService::TIPOS_BEM),
        situacoes: @json(\App\Services\Permuta\PermutaService::SITUACOES_MANUAIS),
        hoje: @json(date('Y-m-d'))
    };
</script>
<script src="{{ asset('js/permutas/gestao-permutas.js') }}?v={{ @filemtime(public_path('js/permutas/gestao-permutas.js')) }}"></script>
@endpush
