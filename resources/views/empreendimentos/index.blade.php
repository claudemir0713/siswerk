@extends('layouts.model')
@section('content')
    @php
        $cores = ['CONSTITUICAO' => 'blue', 'PRODUTO' => 'blue', 'ESTRUTURA' => 'blue', 'PROJETOS' => 'orange', 'LICENCAS' => 'orange', 'VIABILIDADE' => 'orange', 'LIBERACAO' => 'blue', 'LIBERADO' => 'green'];
        $etapas = $cfg['etapas'];
    @endphp
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/empreendimentos/estruturacao.css') }}?v={{ @filemtime(public_path('css/empreendimentos/estruturacao.css')) }}" rel="stylesheet">

    <div class="tz emp">
        {{-- ================= PAINEL ================= --}}
        <div id="empPainel" class="{{ $abrirPermissoes ? 'tz-hide' : '' }}">
            <div class="tz-head">
                <div>
                    <h1>Estruturação do Empreendimento</h1>
                    <p>Do terreno adquirido à liberação para orçamento, planejamento e comercial.</p>
                </div>
                <div class="tz-actions">
                    @if ($admin)
                        <a class="tz-btn" href="{{ route('emp.permissoes') }}"><i class="fas fa-user-lock"></i> Permissões</a>
                    @endif
                    @if (!empty($permissoes['estruturar']))
                        <button type="button" class="tz-btn primary" id="empNovo"><i class="fas fa-plus"></i> Estruturar terreno adquirido</button>
                    @endif
                </div>
            </div>

            <div class="tz-kpis">
                <div class="tz-card tz-kpi"><div class="l">Em estruturação</div><div class="v">{{ $ind['em_estruturacao'] }}</div><div class="n">{{ $ind['liberados'] }} liberado(s)</div></div>
                <div class="tz-card tz-kpi"><div class="l">Unidades cadastradas</div><div class="v">{{ number_format($ind['unidades'], 0, ',', '.') }}</div><div class="n">{{ count($candidatos) }} terreno(s) aguardando estruturação</div></div>
                <div class="tz-card tz-kpi"><div class="l">Projetos pendentes</div><div class="v">{{ $ind['projetos_pend'] }}</div><div class="n warn">Ainda não aprovados</div></div>
                <div class="tz-card tz-kpi"><div class="l">Licenças críticas</div><div class="v">{{ $ind['licencas_crit'] }}</div><div class="n {{ $ind['licencas_crit'] ? 'red' : '' }}">Bloqueadoras não aprovadas</div></div>
            </div>

            <div class="tz-card tz-flow">
                @php $i = 0; $ult = count($etapas); @endphp
                @foreach ($etapas as $k => $nome)
                    <div class="tz-step">{{ ++$i }}. {{ $nome }}</div>@if ($i < $ult)<span class="tz-arrow">→</span>@endif
                @endforeach
            </div>

            <div class="tz-card">
                <div class="tz-sec"><h3>Empreendimentos</h3></div>
                <div class="tz-tw">
                    <table class="tz-tbl">
                        <thead><tr><th>Empreendimento</th><th>Origem</th><th>Tipo</th><th>Unidades</th><th>Progresso</th><th>Etapa</th></tr></thead>
                        <tbody>
                        @forelse ($lista as $e)
                            <tr class="clk" data-id="{{ $e->id }}">
                                <td><b>{{ $e->codigo }}</b><div class="tz-sub">{{ $e->nome }}</div></td>
                                <td>{{ $e->origem_codigo ?: '—' }}</td>
                                <td>{{ $e->tipo ?: '—' }}</td>
                                <td>{{ $e->unidades }}</td>
                                <td style="min-width:130px"><div class="tz-prog" style="margin:0"><span style="width:{{ $e->progresso }}%"></span></div></td>
                                <td>
                                    @if ($e->status === 'CANCELADO')
                                        <span class="tz-badge red">Cancelado</span>
                                    @elseif ($e->status === 'LIBERADO')
                                        <span class="tz-badge green">Liberado</span>
                                    @else
                                        <span class="tz-badge {{ $cores[$e->etapa] ?? '' }}">{{ $etapas[$e->etapa] ?? $e->etapa }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="tz-sub" style="text-align:center;padding:26px">Nenhum empreendimento em estruturação. Use "Estruturar terreno adquirido" para começar.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= DETALHE (renderizado pelo JS) ================= --}}
        <div id="empDetalhe" class="tz-hide"></div>

        {{-- ================= PERMISSOES ================= --}}
        @if ($admin)
            <div id="empPerm" class="{{ $abrirPermissoes ? '' : 'tz-hide' }}">
                <div class="tz-head">
                    <div><h1>Permissões de Estruturação do Empreendimento</h1><p>Ações liberadas por usuário, nesta empresa. A alçada limita o custo total que o usuário pode aprovar.</p></div>
                    <div class="tz-actions"><a class="tz-btn" href="{{ route('emp.index') }}"><i class="fas fa-arrow-left"></i> Voltar ao painel</a></div>
                </div>
                <div class="tz-card"><div class="tz-body" id="empPermCorpo"><div class="tz-sub">Carregando...</div></div></div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    window.EMP = {
        base: @json(url('empreendimentos')),
        etapas: @json($cfg['etapas']),
        tipos: @json($cfg['tipos']),
        padroes: @json($cfg['padroes']),
        indices: @json($cfg['indices']),
        tiposEstrutura: @json($cfg['tiposEstrutura']),
        classesPav: @json($cfg['classesPavimento']),
        classesPavUn: @json($cfg['classesPavimentoUnidades']),
        situacoesUnidade: @json($cfg['situacoesUnidade']),
        posicoesSolares: @json($cfg['posicoesSolares']),
        situacoesProjeto: @json($cfg['situacoesProjeto']),
        situacoesArt: @json($cfg['situacoesArt']),
        situacoesLicenca: @json($cfg['situacoesLicenca']),
        bloqueadores: @json($cfg['bloqueadores']),
        destinos: @json($cfg['destinos']),
        cenarios: @json($cfg['cenarios']),
        candidatos: @json($candidatos),
        permissoes: @json($permissoes),
        abrirPermissoes: @json($abrirPermissoes),
        abrirId: @json(request()->filled('id') ? (int) request('id') : null)
    };
</script>
<script src="{{ asset('js/empreendimentos/estruturacao.js') }}?v={{ @filemtime(public_path('js/empreendimentos/estruturacao.js')) }}"></script>
@endpush
