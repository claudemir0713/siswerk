@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/financeiro/conferencia.css') }}?v={{ @filemtime(public_path('css/financeiro/conferencia.css')) }}" rel="stylesheet">

    <div class="tz fcf" id="fcf">
        {{-- ================= LISTA ================= --}}
        <div id="fcfLista">
            <div class="tz-head">
                <div>
                    <h1>Conferência Financeira</h1>
                    <p>Divergências do cadastro de recebíveis para decidir: análise, proposta de correção e aprovação por outra pessoa.
                        Esta tela só registra e aprova decisões; não altera contratos, parcelas, índices nem o fluxo.</p>
                </div>
            </div>

            <div class="tz-kpis" id="fcfKpis"></div>

            <div class="tz-card" style="padding:14px 16px">
                <div class="fcf-filtros">
                    <label>Tipo
                        <select id="fcfTipo"><option value="">Todos</option>
                            @foreach ($cfg['tipos'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </label>
                    <label>Situação
                        <select id="fcfSituacao"><option value="">Todas</option>
                            @foreach ($cfg['situacoes'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                        </select>
                    </label>
                    <label class="fcf-busca">Buscar
                        <input type="text" id="fcfBusca" maxlength="60" placeholder="Cliente, unidade, contrato, reserva ou título">
                    </label>
                    <button type="button" class="tz-btn sm" id="fcfLimpar"><i class="fas fa-eraser"></i> Limpar</button>
                </div>
                <div id="fcfTabela" class="fcf-tabela"><div class="fcf-vazio"><i class="fas fa-spinner fa-spin"></i> Carregando…</div></div>
            </div>
        </div>

        {{-- ================= DETALHE ================= --}}
        <div id="fcfDetalhe" class="tz-hide"></div>
    </div>
@endsection

@push('scripts')
<script>
    window.FCF = {
        urls: {
            lista: @json(route('conferenciaFinanceira.lista')),
            detalhe: @json(route('conferenciaFinanceira.detalhe')),
            acao: @json(route('conferenciaFinanceira.acao')),
            documento: @json(route('conferenciaFinanceira.documento'))
        },
        cfg: @json($cfg),
        permissoes: @json($permissoes)
    };
</script>
<script src="{{ asset('js/financeiro/conferencia.js') }}?v={{ @filemtime(public_path('js/financeiro/conferencia.js')) }}"></script>
@endpush
