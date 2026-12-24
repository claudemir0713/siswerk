@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/empreendimentos/estruturacao.css') }}?v={{ @filemtime(public_path('css/empreendimentos/estruturacao.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/projetos/projetos.css') }}?v={{ @filemtime(public_path('css/projetos/projetos.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/suprimentos/suprimentos.css') }}?v={{ @filemtime(public_path('css/suprimentos/suprimentos.css')) }}" rel="stylesheet">

    <link href="{{ asset('css/compras/compras.css') }}?v={{ @filemtime(public_path('css/compras/compras.css')) }}" rel="stylesheet">

    <div class="tz emp prj sup cmp-sup">
        {{-- ================= PAINEL ================= --}}
        <div id="supPainel" class="{{ $abrirPermissoes ? 'tz-hide' : '' }}">
            <div class="tz-head">
                <span class="cmp-ico"><i class="fas fa-truck-loading"></i></span>
                <div class="cmp-txt">
                    <h1>Suprimentos e Contratos</h1>
                    <p>Plano de compras do orçamento aprovado e solicitações de compra com controle de saldo. Cotação, pedidos, contratos e fornecedores entram nas próximas etapas.</p>
                </div>
                <div class="tz-actions">
                    @if ($admin)
                        <a class="tz-btn" href="{{ route('sup.permissoes') }}"><i class="fas fa-user-lock"></i> Permissões</a>
                    @endif
                </div>
            </div>


        </div>

        {{-- ================= DETALHE (renderizado pelo JS) ================= --}}
        <div id="supDetalhe" class="tz-hide"></div>

        {{-- ================= PERMISSOES ================= --}}
        @if ($admin)
            <div id="supPerm" class="{{ $abrirPermissoes ? '' : 'tz-hide' }}">
                <div class="tz-head">
                    <div><h1>Permissões de Suprimentos</h1><p>Ações liberadas por usuário e empreendimentos que ele enxerga, nesta empresa. O limite de excedente é o percentual máximo acima da quantidade orçada que o usuário pode autorizar.</p></div>
                    <div class="tz-actions"><a class="tz-btn" href="{{ route('sup.autorizacoes') }}" title="Pedidos de autorização de pagamento das notas, histórico e bloqueio de pagamento"><i class="fas fa-file-signature"></i> Autorizações</a><a class="tz-btn" href="{{ route('sup.index') }}"><i class="fas fa-arrow-left"></i> Voltar ao painel</a></div>
                </div>
                <div class="tz-card"><div class="tz-body" id="supPermCorpo"><div class="tz-sub">Carregando...</div></div></div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<script>
    window.SUP = {
        base: @json(url('suprimentos')),
        situacoesPlano: @json($cfg['situacoesPlano']),
        tiposItem: @json($cfg['tiposItem']),
        situacoesSolicitacao: @json($cfg['situacoesSolicitacao']),
        situacoesCotacao: @json($cfg['situacoesCotacao']),
        situacoesPedido: @json($cfg['situacoesPedido']),
        tiposContrato: @json($cfg['tiposContrato']),
        situacoesContrato: @json($cfg['situacoesContrato']),
        tiposAditivo: @json($cfg['tiposAditivo']),
        situacoesAditivo: @json($cfg['situacoesAditivo']),
        situacoesFornecedorCotacao: @json($cfg['situacoesFornecedorCotacao']),
        tiposAlcada: @json($cfg['tiposAlcada']),
        situacoesFornecedor: @json($cfg['situacoesFornecedor']),
        documentosFornecedor: @json($cfg['documentosFornecedor']),
        criteriosAvaliacao: @json($cfg['criteriosAvaliacao']),
        relatorios: @json($cfg['relatorios']),
        permissoes: @json($permissoes),
        abrirPermissoes: @json($abrirPermissoes),
        empreendimentos: @json(collect($lista)->map(function ($e) { return ['id' => $e->id, 'codigo' => $e->codigo, 'nome' => $e->nome]; })->values()),
        abrirId: @json(request()->filled('id') ? (int) request('id') : null),
        abrirAba: @json(request()->filled('tab') ? preg_replace('/[^a-z_]/', '', (string) request('tab')) : null)
    };
</script>
<script src="{{ asset('js/suprimentos/suprimentos.js') }}?v={{ @filemtime(public_path('js/suprimentos/suprimentos.js')) }}"></script>
@endpush
