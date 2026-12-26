@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/empreendimentos/estruturacao.css') }}?v={{ @filemtime(public_path('css/empreendimentos/estruturacao.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/projetos/projetos.css') }}?v={{ @filemtime(public_path('css/projetos/projetos.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/comercial/comercial.css') }}?v={{ @filemtime(public_path('css/comercial/comercial.css')) }}" rel="stylesheet">

    <div class="tz emp prj com">
        {{-- ================= PAINEL ================= --}}
        <div id="comPainel" class="{{ $abrirPermissoes ? 'tz-hide' : '' }}">
            <div class="tz-head">
                <div>
                    <h1>Comercial e Vendas</h1>
                    <p>Tabelas de venda, espelho de unidades e, nas próximas etapas, CRM, propostas, reservas, contratos e recebíveis.</p>
                </div>
                <div class="tz-actions">
                    @if ($podeLegado)
                        <button type="button" class="tz-btn" id="comLegado"><i class="fas fa-archive"></i> Carteira do cadastro antigo</button>
                    @endif
                    @if ($admin)
                        <a class="tz-btn" href="{{ route('com.permissoes') }}"><i class="fas fa-user-lock"></i> Permissões</a>
                    @endif
                </div>
            </div>

            <div class="tz-kpis">
                <div class="tz-card tz-kpi"><div class="l">VGV total</div><div class="v" style="font-size:22px">R$ {{ number_format($ind['vgv_total'], 2, ',', '.') }}</div><div class="n">{{ $ind['empreendimentos'] }} empreendimento(s)</div></div>
                <div class="tz-card tz-kpi"><div class="l">VGV vendido</div><div class="v" style="font-size:22px">R$ {{ number_format($ind['vgv_vendido'], 2, ',', '.') }}</div><div class="n">{{ $ind['vgv_total'] > 0 ? number_format($ind['vgv_vendido'] / $ind['vgv_total'] * 100, 1, ',', '.') : '0,0' }}% comercializado</div></div>
                <div class="tz-card tz-kpi"><div class="l">Unidades disponíveis</div><div class="v">{{ $ind['disponiveis'] }}</div><div class="n warn">{{ $ind['bloqueadas'] }} bloqueada(s)</div></div>
                <div class="tz-card tz-kpi"><div class="l">Unidades sem preço</div><div class="v">{{ $ind['sem_preco'] }}</div><div class="n {{ $ind['sem_preco'] ? 'red' : '' }}">Complete a tabela de vendas</div></div>
            </div>

            <div class="tz-card" style="margin-top:15px">
                <div class="tz-sec"><h3>Empreendimentos</h3></div>
                <div class="tz-tw">
                    <table class="tz-tbl">
                        <thead><tr><th>Empreendimento</th><th>Comercial</th><th>Tabela</th><th>VGV total</th><th>Disponíveis</th><th>Reservadas</th><th>Vendidas</th><th>Bloqueadas</th><th>Margem média</th></tr></thead>
                        <tbody>
                        @forelse ($lista as $e)
                            <tr class="clk" data-id="{{ $e->id }}">
                                <td><b>{{ $e->codigo }}</b><div class="tz-sub">{{ $e->nome }}</div></td>
                                <td><span class="tz-badge {{ $e->liberado ? 'green' : 'red' }}">{{ $e->liberado ? 'Liberado' : 'Não liberado' }}</span></td>
                                <td>@if ($e->tabela)<span class="tz-badge {{ $e->tabela['vigente'] ? 'green' : '' }}">V{{ $e->tabela['versao'] }} {{ $cfg['situacoesTabela'][$e->tabela['situacao']] ?? '' }}</span>@else — @endif</td>
                                <td class="tz-nw">R$ {{ number_format($e->k['vgv_total'], 2, ',', '.') }}</td>
                                <td>{{ $e->k['situacoes']['DISPONIVEL'] }}</td>
                                <td>{{ $e->k['situacoes']['RESERVADA'] + $e->k['situacoes']['EM_PROPOSTA'] }}</td>
                                <td>{{ $e->k['situacoes']['VENDIDA'] + $e->k['situacoes']['PERMUTADA'] }}</td>
                                <td>{{ $e->k['situacoes']['BLOQ_COMERCIAL'] + $e->k['situacoes']['BLOQ_TECNICO'] + $e->k['situacoes']['INDISPONIVEL'] }}</td>
                                <td>{{ $e->k['margem_media'] !== null ? number_format($e->k['margem_media'], 2, ',', '.') . '%' : '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="tz-sub" style="text-align:center;padding:26px">Nenhum empreendimento com unidades estruturadas. Estruture e libere o produto na Estruturação do Empreendimento.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- ================= DETALHE (renderizado pelo JS) ================= --}}
        <div id="comDetalhe" class="tz-hide"></div>

        {{-- ================= PERMISSOES ================= --}}
        @if ($admin)
            <div id="comPerm" class="{{ $abrirPermissoes ? '' : 'tz-hide' }}">
                <div class="tz-head">
                    <div><h1>Permissões do Comercial</h1><p>Ações liberadas por usuário e empreendimentos que ele enxerga, nesta empresa. A alçada limita o VGV de tabela que o usuário pode aprovar.</p></div>
                    <div class="tz-actions"><a class="tz-btn" href="{{ route('com.index') }}"><i class="fas fa-arrow-left"></i> Voltar ao painel</a></div>
                </div>
                <div class="tz-card"><div class="tz-body" id="comPermCorpo"><div class="tz-sub">Carregando...</div></div></div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    window.COM = {
        base: @json(url('comercial')),
        minutaCss: @json(asset('css/comercial/minuta-editor.css') . '?v=' . @filemtime(public_path('css/comercial/minuta-editor.css'))),
        situacoesUnidade: @json($cfg['situacoesUnidade']),
        situacoesTabela: @json($cfg['situacoesTabela']),
        finalidades: @json($cfg['finalidades']),
        tiposRegra: @json($cfg['tiposRegra']),
        modosRegra: @json($cfg['modosRegra']),
        tiposComplemento: @json($cfg['tiposComplemento']),
        tiposBemPermuta: @json($cfg['tiposBemPermuta']),
        tiposRenegociacao: @json($cfg['tiposRenegociacao']),
        situacoesRenegociacao: @json($cfg['situacoesRenegociacao']),
        tiposParcelaReneg: @json($cfg['tiposParcelaReneg']),
        tiposDocReneg: @json($cfg['tiposDocReneg']),
        situacoesPermuta: @json($cfg['situacoesPermuta']),
        contasSaida: @json($cfg['contasSaida'] ?? []),
        tiposDocPermuta: @json($cfg['tiposDocPermuta']),
        docsObrigatoriosPermuta: @json($cfg['docsObrigatoriosPermuta']),
        condicoesTransferencia: @json($cfg['condicoesTransferencia']),
        formatosIndice: @json($cfg['formatosIndice']),
        periodicidadesReajuste: @json($cfg['periodicidadesReajuste']),
        proporcionalidades: @json($cfg['proporcionalidades']),
        arredondamentos: @json($cfg['arredondamentos']),
        tratamentosPendente: @json($cfg['tratamentosPendente']),
        modalidadesJuros: @json($cfg['modalidadesJuros']),
        basesJuros: @json($cfg['basesJuros']),
        saldosSujeitos: @json($cfg['saldosSujeitos']),
        situacoesContrato: @json($cfg['situacoesContrato']),
        eventosTransicao: @json($cfg['eventosTransicao']),
        situacoesRecebivel: @json($cfg['situacoesRecebivel']),
        situacoesReserva: @json($cfg['situacoesReserva']),
        docsReserva: @json($cfg['docsReserva']),
        destinosSinal: @json($cfg['destinosSinal']),
        formasSinal: @json($cfg['formasSinal']),
        funil: @json($cfg['funil']),
        temperaturas: @json($cfg['temperaturas']),
        tiposContato: @json($cfg['tiposContato']),
        motivosPerda: @json($cfg['motivosPerda']),
        origensLead: @json($cfg['origensLead']),
        canais: @json($cfg['canais']),
        situacoesProposta: @json($cfg['situacoesProposta']),
        indices: @json($cfg['indices']),
        tiposParcela: @json($cfg['tiposParcela']),
        papeis: @json($cfg['papeis']),
        tiposAlcada: @json($cfg['tiposAlcada']),
        situacoesComissao: @json($cfg['situacoesComissao']),
        tiposBeneficiario: @json($cfg['tiposBeneficiario']),
        situacoesPagamentoComissao: @json($cfg['situacoesPagamentoComissao']),
        formasPagamentoComissao: @json($cfg['formasPagamentoComissao']),
        agingFaixas: @json($cfg['agingFaixas']),
        relatorios: @json($cfg['relatorios']),
        tiposAlcadaE2: @json($cfg['tiposAlcadaE2']),
        situacoesComplemento: @json($cfg['situacoesComplemento']),
        transicoes: @json($cfg['transicoes']),
        bloqueadores: @json($cfg['bloqueadores']),
        permissoes: @json($permissoes),
        abrirPermissoes: @json($abrirPermissoes),
        nfeabi: @json($nfeabi ?? null),
        abrirId: @json(request()->filled('id') ? (int) request('id') : null)
    };
</script>
<script src="{{ asset('js/comercial/comercial.js') }}?v={{ @filemtime(public_path('js/comercial/comercial.js')) }}"></script>
@endpush
