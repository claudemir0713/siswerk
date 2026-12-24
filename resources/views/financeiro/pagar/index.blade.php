@extends('layouts.model')
@section('content')
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/financeiro/pagar.css') }}?v={{ @filemtime(public_path('css/financeiro/pagar.css')) }}" rel="stylesheet">

    <div class="tz fpg" id="fpg">
        <div class="tz-head">
            <div>
                <h1>Contas a Pagar</h1>
                <p>Obrigações e parcelas a pagar vindas de Suprimentos e Projetos, com baixas totais, parciais e estornos.
                    O financeiro (fluxo) continua dono da movimentação bancária e da conciliação.</p>
            </div>
        </div>

        <div id="fpgAviso" class="fpg-aviso"></div>

        <div class="tz-card" style="padding:14px 16px">
            <div class="fpg-filtros">
                <label class="fpg-emp">Empreendimento
                    <select id="fpgEmp"><option value="">Carregando…</option></select>
                </label>
                <label>Situação
                    <select id="fpgSituacao"><option value="">Todas</option>
                        @foreach ($cfg['situacoes'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </label>
                <label>Origem
                    <select id="fpgOrigem"><option value="">Todas</option>
                        @foreach ($cfg['origens'] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                    </select>
                </label>
                <label>Vencimento de <input type="date" id="fpgDe"></label>
                <label>até <input type="date" id="fpgAte"></label>
                <label class="fpg-busca">Buscar <input type="text" id="fpgBusca" maxlength="60" placeholder="Parcela, nota, contrato ou descrição"></label>
                <button type="button" class="tz-btn sm" id="fpgLimpar"><i class="fas fa-eraser"></i> Limpar</button>
            </div>
            <div class="fpg-acoes" id="fpgAcoes"></div>
        </div>

        <div class="tz-kpis" id="fpgKpis"></div>

        <div class="tz-card" style="padding:14px 16px">
            <div id="fpgTabela" class="fpg-tabela"><div class="fpg-vazio">Escolha o empreendimento.</div></div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    window.FPG = {
        urls: {
            dados: @json(route('pagarFinanceiro.dados')),
            lista: @json(route('pagarFinanceiro.lista')),
            detalhe: @json(route('pagarFinanceiro.detalhe')),
            conferir: @json(route('pagarFinanceiro.conferir')),
            sincronizar: @json(route('pagarFinanceiro.sincronizar')),
            capturar: @json(route('pagarFinanceiro.capturar')),
            recuperar: @json(route('pagarFinanceiro.recuperar')),
            baixar: @json(route('pagarFinanceiro.baixar')),
            estornar: @json(route('pagarFinanceiro.estornar'))
        },
        cfg: @json($cfg),
        permissoes: @json($permissoes)
    };
</script>
<script src="{{ asset('js/financeiro/pagar.js') }}?v={{ @filemtime(public_path('js/financeiro/pagar.js')) }}"></script>
@endpush
