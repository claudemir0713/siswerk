@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/empreendimentos/estruturacao.css') }}?v={{ @filemtime(public_path('css/empreendimentos/estruturacao.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/projetos/projetos.css') }}?v={{ @filemtime(public_path('css/projetos/projetos.css')) }}" rel="stylesheet">

    <div class="tz emp prj">
        {{-- ================= PAINEL ================= --}}
        <div id="prjPainel" class="{{ $abrirPermissoes ? 'tz-hide' : '' }}">
            <div class="tz-head">
                <div>
                    <h1>Projetos, Compatibilização e Licenças</h1>
                    <p>Controle operacional das disciplinas até o pacote aprovado para orçamento executivo.</p>
                </div>
                <div class="tz-actions">
                    @if ($admin)
                        <a class="tz-btn" href="{{ route('prj.permissoes') }}"><i class="fas fa-user-lock"></i> Permissões</a>
                    @endif
                </div>
            </div>

            <div class="tz-kpis">
                <div class="tz-card tz-kpi"><div class="l">Disciplinas</div><div class="v">{{ $ind['disciplinas'] }}</div><div class="n">{{ $ind['empreendimentos'] }} empreendimento(s)</div></div>
                <div class="tz-card tz-kpi"><div class="l">Entregas em atraso</div><div class="v">{{ $ind['atrasos'] }}</div><div class="n {{ $ind['atrasos'] ? 'red' : '' }}">Fim previsto vencido e sem aprovação</div></div>
                <div class="tz-card tz-kpi"><div class="l">Conflitos abertos</div><div class="v">{{ $ind['conflitos'] }}</div><div class="n warn">Compatibilização em andamento</div></div>
                <div class="tz-card tz-kpi"><div class="l">Licenças em andamento</div><div class="v">{{ $ind['licencas'] }}</div><div class="n {{ $ind['bloqueadores'] ? 'red' : '' }}">{{ $ind['bloqueadores'] }} bloqueador(es) no total</div></div>
            </div>

            <div class="tz-card" style="margin-top:15px">
                <div class="tz-sec"><h3>Empreendimentos</h3></div>
                <div class="tz-tw">
                    <table class="tz-tbl">
                        <thead><tr><th>Empreendimento</th><th>Disciplinas</th><th>Atrasos</th><th>Conflitos</th><th>Licenças</th><th>Bloqueadores</th><th>Pacote</th></tr></thead>
                        <tbody>
                        @forelse ($lista as $e)
                            <tr class="clk" data-id="{{ $e->id }}">
                                <td><b>{{ $e->codigo }}</b><div class="tz-sub">{{ $e->nome }}</div></td>
                                <td>{{ $e->contratadas }} / {{ $e->disciplinas }} contratadas</td>
                                <td>@if ($e->atrasos)<span class="tz-badge red">{{ $e->atrasos }}</span>@else — @endif</td>
                                <td>@if ($e->conflitos)<span class="tz-badge {{ $e->conflitos_criticos ? 'red' : 'orange' }}">{{ $e->conflitos }}</span>@else — @endif</td>
                                <td>{{ $e->licencas_andamento ?: '—' }}</td>
                                <td>@if ($e->bloqueadores)<span class="tz-badge red">{{ $e->bloqueadores }}</span>@else<span class="tz-badge green">0</span>@endif</td>
                                <td>@if ($e->pacote)<span class="tz-badge {{ $e->pacote === 'LIBERADO' ? 'green' : ($e->pacote === 'BLOQUEADO' ? 'red' : 'blue') }}">{{ $e->pacote }}</span>@else — @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="tz-sub" style="text-align:center;padding:26px">Nenhum empreendimento estruturado. Constitua um na Estruturação do Empreendimento.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= DETALHE (renderizado pelo JS) ================= --}}
        <div id="prjDetalhe" class="tz-hide"></div>

        {{-- ================= PERMISSOES ================= --}}
        @if ($admin)
            <div id="prjPerm" class="{{ $abrirPermissoes ? '' : 'tz-hide' }}">
                <div class="tz-head">
                    <div><h1>Permissões de Projetos e Licenças</h1><p>Ações liberadas por usuário e empreendimentos que ele enxerga, nesta empresa. A alçada limita o valor de contratos e aditivos que o usuário pode aprovar.</p></div>
                    <div class="tz-actions"><a class="tz-btn" href="{{ route('prj.index') }}"><i class="fas fa-arrow-left"></i> Voltar ao painel</a></div>
                </div>
                <div class="tz-card"><div class="tz-body" id="prjPermCorpo"><div class="tz-sub">Carregando...</div></div></div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    window.PRJ = {
        base: @json(url('projetos-licencas')),
        fases: @json($cfg['fases']),
        prioridades: @json($cfg['prioridades']),
        etapasCompat: @json($cfg['etapasCompat']),
        tiposArquivo: @json($cfg['tiposArquivo']),
        conselhos: @json($cfg['conselhos']),
        tiposArt: @json($cfg['tiposArt']),
        situacoesLicenca: @json($cfg['situacoesLicenca']),
        situacoesExigencia: @json($cfg['situacoesExigencia']),
        bloqueia: @json($cfg['bloqueia']),
        bloqueadores: @json($cfg['bloqueadores']),
        permissoes: @json($permissoes),
        abrirPermissoes: @json($abrirPermissoes),
        abrirId: @json(request()->filled('id') ? (int) request('id') : null)
    };
</script>
<script src="{{ asset('js/projetos/projetos.js') }}?v={{ @filemtime(public_path('js/projetos/projetos.js')) }}"></script>
@endpush
