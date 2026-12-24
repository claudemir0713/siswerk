@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/sinapi/sinapi.css') }}?v={{ @filemtime(public_path('css/sinapi/sinapi.css')) }}" rel="stylesheet">

    <div class="tz sn">
        <div class="tz-head">
            <div>
                <h1>Automação SINAPI-{{ $uf }}</h1>
                <p>Verificação, download, validação, preparação e publicação das competências oficiais da CAIXA.</p>
            </div>
            <div class="tz-actions" id="snAcoes"></div>
        </div>
        <div class="tz-card" style="margin-bottom:15px"><div class="tz-tabs" id="snTabs"></div></div>
        <div id="snConteudo"><div class="tz-card"><div class="tz-body tz-sub">Carregando...</div></div></div>
    </div>
@endsection

@push('scripts')
<script>
    window.SN = {
        urls: {
            dados: @json(route('orc.sinapi.dados')),
            detalhe: @json(route('orc.sinapi.detalhe', ['pid' => '__ID__'])),
            diferencas: @json(route('orc.sinapi.diferencas', ['pid' => '__ID__'])),
            itens: @json(route('orc.sinapi.itens')),
            verificar: @json(route('orc.sinapi.verificar')),
            manual: @json(route('orc.sinapi.manual')),
            link: @json(route('orc.sinapi.link')),
            aprovar: @json(route('orc.sinapi.aprovar', ['pid' => '__ID__'])),
            cancelar: @json(route('orc.sinapi.cancelar', ['pid' => '__ID__'])),
            reprocessar: @json(route('orc.sinapi.reprocessar', ['pid' => '__ID__'])),
            excluir: @json(route('orc.sinapi.excluir', ['pid' => '__ID__'])),
            config: @json(route('orc.sinapi.config'))
        },
        perm: @json($perm),
        estados: @json($estados),
        async: @json($async),
        uf: @json($uf)
    };
</script>
<script src="{{ asset('js/orcamento/sinapi.js') }}?v={{ @filemtime(public_path('js/orcamento/sinapi.js')) }}"></script>
@endpush
