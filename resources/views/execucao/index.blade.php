@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/empreendimentos/estruturacao.css') }}?v={{ @filemtime(public_path('css/empreendimentos/estruturacao.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/projetos/projetos.css') }}?v={{ @filemtime(public_path('css/projetos/projetos.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/execucao/execucao.css') }}?v={{ @filemtime(public_path('css/execucao/execucao.css')) }}" rel="stylesheet">

    <div class="tz emp prj exe">
        {{-- ================= PAINEL ================= --}}
        <div id="exePainel" class="{{ $abrirPermissoes ? 'tz-hide' : '' }}">
            <div class="tz-head">
                <div>
                    <h1>Execução e Diário de Obra</h1>
                    <p>Linha de base do orçamento aprovado, plano mensal e atividades liberadas por projeto aprovado. Planejamento semanal, apontamentos, diário e avanço físico entram nas próximas etapas.</p>
                </div>
                <div class="tz-actions">
                    @if ($admin)
                        <a class="tz-btn" href="{{ route('exe.permissoes') }}"><i class="fas fa-user-lock"></i> Permissões</a>
                    @endif
                </div>
            </div>

            <div class="tz-kpis">
                <div class="tz-card tz-kpi"><div class="l">Empreendimentos</div><div class="v">{{ $ind['empreendimentos'] }}</div><div class="n">{{ $ind['com_base'] }} com linha de base</div></div>
                <div class="tz-card tz-kpi"><div class="l">Atividades na linha de base</div><div class="v">{{ $ind['atividades'] }}</div><div class="n">linhas de base vigentes</div></div>
                <div class="tz-card tz-kpi"><div class="l">Liberadas para execução</div><div class="v">{{ $ind['liberadas'] }}</div><div class="n">com projeto aprovado</div></div>
                <div class="tz-card tz-kpi"><div class="l">Orçamento sem linha de base</div><div class="v">{{ $ind['sem_base'] }}</div><div class="n {{ $ind['sem_base'] ? 'red' : '' }}">gere a linha de base</div></div>
            </div>

            <div class="tz-card" style="margin-top:15px">
                <div class="tz-sec"><h3>Empreendimentos</h3></div>
                <div class="tz-tw">
                    <table class="tz-tbl">
                        <thead><tr><th>Empreendimento</th><th>Orçamento aprovado</th><th>Linha de base</th><th>Término previsto</th><th>Liberadas</th></tr></thead>
                        <tbody>
                        @forelse ($lista as $e)
                            <tr class="clk" data-id="{{ $e->id }}">
                                <td><b>{{ $e->codigo }}</b><div class="tz-sub">{{ $e->nome }}</div></td>
                                <td>@if ($e->orcamento)<span class="tz-badge green">V{{ $e->orcamento['versao'] }}</span>@else<span class="tz-badge red">Sem orçamento aprovado</span>@endif</td>
                                <td>@if ($e->linha_base)<span class="tz-badge {{ $e->desatualizada ? 'orange' : 'green' }}">V{{ $e->linha_base['versao'] }}{{ $e->desatualizada ? ' desatualizada' : '' }}</span> <span class="tz-sub">{{ $e->linha_base['atividades'] }} atividades</span>@else<span class="tz-sub">—</span>@endif</td>
                                <td class="tz-nw">{{ $e->linha_base && $e->linha_base['fim'] ? date('d/m/Y', strtotime($e->linha_base['fim'])) : '—' }}</td>
                                <td>{{ $e->liberadas }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="tz-sub" style="text-align:center;padding:26px">Nenhum empreendimento disponível para você.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= DETALHE (renderizado pelo JS) ================= --}}
        <div id="exeDetalhe" class="tz-hide"></div>

        {{-- ================= PERMISSOES ================= --}}
        @if ($admin)
            <div id="exePerm" class="{{ $abrirPermissoes ? '' : 'tz-hide' }}">
                <div class="tz-head">
                    <div><h1>Permissões de Execução</h1><p>Ações liberadas por usuário e empreendimentos que ele enxerga, nesta empresa.</p></div>
                    <div class="tz-actions"><a class="tz-btn" href="{{ route('exe.index') }}"><i class="fas fa-arrow-left"></i> Voltar ao painel</a></div>
                </div>
                <div class="tz-card"><div class="tz-body" id="exePermCorpo"><div class="tz-sub">Carregando...</div></div></div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    window.EXE = {
        base: @json(url('execucao')),
        situacoesLinhaBase: @json($cfg['situacoesLinhaBase']),
        situacoesAtividade: @json($cfg['situacoesAtividade']),
        tiposLocal: @json($cfg['tiposLocal']),
        projetoObrigatorio: @json($cfg['projetoObrigatorio']),
        tiposRestricao: @json($cfg['tiposRestricao']),
        situacoesRestricao: @json($cfg['situacoesRestricao']),
        situacoesSemana: @json($cfg['situacoesSemana']),
        tiposEquipe: @json($cfg['tiposEquipe']),
        posses: @json($cfg['posses']),
        tiposIndisp: @json($cfg['tiposIndisp']),
        situacoesAlocacao: @json($cfg['situacoesAlocacao']),
        climas: @json($cfg['climas']),
        situacoesDiario: @json($cfg['situacoesDiario']),
        tiposOcorrencia: @json($cfg['tiposOcorrencia']),
        situacoesImpedimento: @json($cfg['situacoesImpedimento']),
        prioridades: @json($cfg['prioridades']),
        origensAlteracao: @json($cfg['origensAlteracao']),
        cobrancas: @json($cfg['cobrancas']),
        situacoesAlteracao: @json($cfg['situacoesAlteracao']),
        situacoesReprogramacao: @json($cfg['situacoesReprogramacao']),
        causasReprogramacao: @json($cfg['causasReprogramacao']),
        relatorios: @json($cfg['relatorios']),
        permissoes: @json($permissoes),
        abrirPermissoes: @json($abrirPermissoes),
        abrirId: @json(request()->filled('id') ? (int) request('id') : null)
    };
</script>
<script src="{{ asset('js/execucao/execucao.js') }}?v={{ @filemtime(public_path('js/execucao/execucao.js')) }}"></script>
@endpush
