@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/suprimentos/suprimentos.css') }}?v={{ @filemtime(public_path('css/suprimentos/suprimentos.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/compras/compras.css') }}?v={{ @filemtime(public_path('css/compras/compras.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/suprimentos/autorizacoes.css') }}?v={{ @filemtime(public_path('css/suprimentos/autorizacoes.css')) }}" rel="stylesheet">

    <div class="au" id="au">
        <div class="au-head">
            <span class="au-ico"><i class="fas fa-file-signature"></i></span>
            <div class="au-tit">
                <h1>Autorizações de pagamento
                    <button type="button" class="au-info" id="auInfo" title="Como funciona"><i class="fas fa-info"></i></button>
                </h1>
                <p>Notas de compra aguardando a decisão do diretor, com o histórico de quem autorizou ou recusou.</p>
            </div>
            @if ($podeConfigurar && $disponivel)
                <label class="au-switch" title="Quando ligado, o pagamento das notas só é liberado depois da autorização">
                    <input type="checkbox" id="auParam" {{ $param ? 'checked' : '' }}>
                    <span class="au-sw"></span><b>Bloquear pagamento sem autorização</b>
                </label>
            @endif
        </div>

        @if (!$disponivel)
            <div class="au-vazio">As tabelas de autorização ainda não foram criadas nesta empresa.</div>
        @else
            <div class="au-barra">
                <div class="au-busca"><i class="fas fa-search"></i><input type="search" id="auQ" placeholder="Buscar por nota, fornecedor, empreendimento, solicitante ou diretor" autocomplete="off"></div>
                <label class="au-campo">De <input type="date" id="auDe"></label>
                <label class="au-campo">Até <input type="date" id="auAte"></label>
                @if ($emps->count() > 1)
                    <select id="auEmp" class="au-sel"><option value="">Todos os empreendimentos</option>
                        @foreach ($emps as $e)<option value="{{ $e->id }}">{{ $e->codigo }} · {{ $e->nome }}</option>@endforeach
                    </select>
                @endif
                <button type="button" class="au-link" id="auLimpar">Limpar filtros</button>
            </div>
            <div class="au-chips" id="auChips">
                <span class="au-rot">Situação</span>
                <button type="button" class="au-chip on" data-s="PENDENTE">Pendentes <i>0</i></button>
                <button type="button" class="au-chip" data-s="APROVADA">Autorizadas <i>0</i></button>
                <button type="button" class="au-chip" data-s="RECUSADA">Recusadas <i>0</i></button>
                <button type="button" class="au-chip" data-s="VENCIDA">Vencidas <i>0</i></button>
                <button type="button" class="au-chip" data-s="CANCELADA">Canceladas <i>0</i></button>
                <span class="au-esp"></span>
                <span class="au-tot" id="auTot"></span>
            </div>

            @if ($podeDecidir)
                <div class="au-lote" id="auLote" hidden>
                    <b id="auLoteQt">0 selecionadas</b><span id="auLoteVl"></span>
                    <span class="au-esp"></span>
                    <button type="button" class="au-btn ok" data-lote="APROVADA"><i class="fas fa-check"></i> Autorizar selecionadas</button>
                    <button type="button" class="au-btn no" data-lote="RECUSADA"><i class="fas fa-times"></i> Recusar selecionadas</button>
                    <button type="button" class="au-link" id="auLoteLimpa">Limpar seleção</button>
                </div>
            @endif

            <div class="au-tab" id="auTab"><div class="au-vazio">Carregando...</div></div>
        @endif
    </div>

    <div class="au-modal" id="auModal"><div class="au-box">
        <div class="au-mh"><div id="auMTit"></div><button type="button" id="auMX" title="Fechar"><i class="fas fa-times"></i></button></div>
        <div class="au-abas" id="auAbas"></div>
        <div class="au-mb" id="auMB"></div>
        <div class="au-mf" id="auMF"></div>
    </div></div>

@endsection

@push('scripts')
    <script>
        window.AU = {
            dados: @json(route('sup.autorizacoes.dados')), base: @json(url('suprimentos/autorizacoes')), lote: @json(route('sup.autorizacoes.lote')), param: @json(route('sup.autorizacoes.parametro')),
            podeDecidir: @json((bool) $podeDecidir), podeSolicitar: @json((bool) $podeSolicitar), podeConfigurar: @json((bool) $podeConfigurar),
        };
    </script>
    <script src="{{ asset('js/suprimentos/autorizacoes.js') }}?v={{ @filemtime(public_path('js/suprimentos/autorizacoes.js')) }}"></script>
@endpush
