@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/empreendimentos/estruturacao.css') }}?v={{ @filemtime(public_path('css/empreendimentos/estruturacao.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/projetos/projetos.css') }}?v={{ @filemtime(public_path('css/projetos/projetos.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/orcamento/orcamento.css') }}?v={{ @filemtime(public_path('css/orcamento/orcamento.css')) }}" rel="stylesheet">

    <div class="tz emp prj orc">
        {{-- ================= PAINEL ================= --}}
        <div id="orcPainel" class="{{ $abrirPermissoes ? 'tz-hide' : '' }}">
            <div class="tz-head">
                <div>
                    <h1>Orçamento Executivo e Planejamento</h1>
                    <p>Do Pacote Executivo aprovado ao orçamento-base e aos cronogramas físico e financeiro aprovados.</p>
                </div>
                <div class="tz-actions">
                    @if ($admin)
                        <a class="tz-btn" href="{{ route('orc.permissoes') }}"><i class="fas fa-user-lock"></i> Permissões</a>
                    @endif
                </div>
            </div>

            <div class="tz-kpis">
                <div class="tz-card tz-kpi"><div class="l">Valor orçado</div><div class="v" style="font-size:22px">R$ {{ number_format($ind['total'], 2, ',', '.') }}</div><div class="n">{{ $ind['empreendimentos'] }} empreendimento(s) · {{ $ind['aprovados'] }} aprovado(s)</div></div>
                <div class="tz-card tz-kpi"><div class="l">Itens sem preço</div><div class="v">{{ $ind['sem_preco'] }}</div><div class="n {{ $ind['sem_preco'] ? 'red' : '' }}">Serviços da EAP sem preço adotado</div></div>
                <div class="tz-card tz-kpi"><div class="l">Divergências</div><div class="v">{{ $ind['divergencias'] }}</div><div class="n warn">Projeto x orçamento</div></div>
                <div class="tz-card tz-kpi"><div class="l">Bloqueadores</div><div class="v">{{ $ind['bloqueadores'] }}</div><div class="n {{ $ind['alertas'] ? 'red' : '' }}">{{ $ind['alertas'] }} alerta(s) do pacote executivo</div></div>
            </div>

            <div class="tz-card" style="margin-top:15px">
                <div class="tz-sec"><h3>Empreendimentos</h3></div>
                <div class="tz-tw">
                    <table class="tz-tbl">
                        <thead><tr><th>Empreendimento</th><th>Pacote executivo</th><th>Orçamento</th><th>Valor total</th><th>R$/m²</th><th>Concluído</th><th>Sem preço</th><th>Diverg.</th><th>Bloqueadores</th></tr></thead>
                        <tbody>
                        @forelse ($lista as $e)
                            <tr class="clk" data-id="{{ $e->id }}">
                                <td><b>{{ $e->codigo }}</b><div class="tz-sub">{{ $e->nome }}</div></td>
                                <td>@if ($e->pacote)<span class="tz-badge {{ $e->pacote['situacao'] === 'LIBERADO' ? 'green' : '' }}">V{{ $e->pacote['versao'] }} {{ $e->pacote['situacao'] }}</span>@else — @endif</td>
                                @if ($e->orc)
                                    <td><span class="tz-badge {{ $e->orc['situacao'] === 'APROVADO' ? 'green' : ($e->orc['situacao'] === 'EM_APROVACAO' ? 'orange' : '') }}">V{{ $e->orc['versao'] }} {{ $cfg['situacoes'][$e->orc['situacao']] ?? $e->orc['situacao'] }}</span>@if ($e->orc['alertas'])<span class="tz-badge red" title="Pacote executivo alterado">alerta</span>@endif</td>
                                    <td class="tz-nw">R$ {{ number_format($e->orc['total'], 2, ',', '.') }}</td>
                                    <td class="tz-nw">{{ $e->orc['custo_m2'] !== null ? 'R$ ' . number_format($e->orc['custo_m2'], 2, ',', '.') : '—' }}</td>
                                    <td><div class="tz-prog" style="margin:0 0 2px"><span style="width:{{ $e->orc['pct'] }}%"></span></div>{{ $e->orc['pct'] }}%</td>
                                    <td>@if ($e->orc['sem_preco'])<span class="tz-badge red">{{ $e->orc['sem_preco'] }}</span>@else — @endif</td>
                                    <td>@if ($e->orc['divergencias'])<span class="tz-badge orange">{{ $e->orc['divergencias'] }}</span>@else — @endif</td>
                                    <td>@if ($e->orc['bloqueadores'])<span class="tz-badge red">{{ $e->orc['bloqueadores'] }}</span>@else<span class="tz-badge green">0</span>@endif</td>
                                @else
                                    <td colspan="7" class="tz-sub">Sem orçamento — pacote liberado, clique para criar.</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="9" class="tz-sub" style="text-align:center;padding:26px">Nenhum empreendimento com Pacote Executivo liberado. Libere o pacote no módulo Projetos, Compatibilização e Licenças.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= DETALHE (renderizado pelo JS) ================= --}}
        <div id="orcDetalhe" class="tz-hide"></div>

        {{-- ================= PERMISSOES ================= --}}
        @if ($admin)
            <div id="orcPerm" class="{{ $abrirPermissoes ? '' : 'tz-hide' }}">
                <div class="tz-head">
                    <div><h1>Permissões de Orçamento Executivo</h1><p>Ações liberadas por usuário e empreendimentos que ele enxerga, nesta empresa. A alçada limita o valor do orçamento que o usuário pode aprovar.</p></div>
                    <div class="tz-actions"><a class="tz-btn" href="{{ route('orc.index') }}"><i class="fas fa-arrow-left"></i> Voltar ao painel</a></div>
                </div>
                <div class="tz-card"><div class="tz-body" id="orcPermCorpo"><div class="tz-sub">Carregando...</div></div></div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    window.ORC = {
        base: @json(url('orcamento')),
        situacoes: @json($cfg['situacoes']),
        eapTipos: @json($cfg['eapTipos']),
        eapFilhos: @json($cfg['eapFilhos']),
        origens: @json($cfg['origens']),
        categorias: @json($cfg['categorias']),
        fontesInsumo: @json($cfg['fontesInsumo']),
        fontesItem: @json($cfg['fontesItem']),
        regimes: @json($cfg['regimes']),
        ufs: @json($cfg['ufs']),
        tiposArquivo: @json($cfg['tiposArquivo']),
        bloqueadores: @json($cfg['bloqueadores']),
        naturezas: @json($cfg['naturezas']),
        naturezaTipo: @json($cfg['naturezaTipo']),
        totalizacoes: @json($cfg['totalizacoes']),
        totalizacaoPadrao: @json($cfg['totalizacaoPadrao']),
        nivelMax: @json($cfg['nivelMax']),
        locais: @json($cfg['locais']),
        coberturas: @json($cfg['coberturas']),
        situacoesQuant: @json($cfg['situacoesQuant']),
        regras: @json($cfg['regras']),
        regrasUnd: @json($cfg['regrasUnd']),
        unidadesAlias: @json($cfg['unidadesAlias']),
        origensArquivo: @json($cfg['origensArquivo']),
        permissoes: @json($permissoes),
        abrirPermissoes: @json($abrirPermissoes),
        abrirId: @json(request()->filled('id') ? (int) request('id') : null)
    };
</script>
<script src="{{ asset('js/orcamento/orcamento-eap.js') }}?v={{ @filemtime(public_path('js/orcamento/orcamento-eap.js')) }}"></script>
<script src="{{ asset('js/orcamento/orcamento.js') }}?v={{ @filemtime(public_path('js/orcamento/orcamento.js')) }}"></script>
@endpush
