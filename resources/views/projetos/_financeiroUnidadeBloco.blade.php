@php
    // Mesma regra do Werk: sem moeda -> alerta; CUB pendente informado a parte; titulos com baixa/conciliacao
    // preservados sao informados separadamente e nao mascaram pendencias.
    $semMoeda = $f['sem_moeda'] > 0;
    $pendente = $semMoeda || $f['cub_pendentes'] > 0;
@endphp
<div class="fu-card {{ $pendente ? 'fu-card--alerta' : 'fu-card--ok' }}">
    <div class="fu-icone">$</div>
    <div class="fu-texto">
        <div class="fu-titulo">Financeiro da unidade</div>
        <div class="fu-descricao">
            @if($semMoeda)
                {{ $f['total'] }} {{ $f['total'] == 1 ? 'título financeiro existente' : 'títulos financeiros existentes' }}, mas sem moeda vinculada.
            @else
                {{ $f['total'] }} {{ $f['total'] == 1 ? 'título financeiro' : 'títulos financeiros' }}{{ ($f['simbolo'] || $f['moeda']) ? ' com ' . ($f['simbolo'] ?: $f['moeda']) . ' vinculado' : '' }}.
            @endif
        </div>
        @if($semMoeda)
            <span class="fu-badge fu-badge--amarelo">FINANCEIRO SEM MOEDA</span>
        @elseif(!$f['cub_pendentes'])
            <span class="fu-badge fu-badge--verde">MOEDA VINCULADA</span>
        @endif
        @if($f['cub_pendentes'] > 0)
            <span class="fu-badge fu-badge--cub">CUB pendente em {{ $f['cub_pendentes'] }} {{ $f['cub_pendentes'] == 1 ? 'título' : 'títulos' }}</span>
        @endif
        @if($f['preservados'] > 0)
            <span class="fu-badge fu-badge--cub">{{ $f['preservados'] }} {{ $f['preservados'] == 1 ? 'título com baixa/conciliação preservado' : 'títulos com baixa/conciliação preservados' }}{{ $f['preservados_sem_moeda'] > 0 ? ', ' . $f['preservados_sem_moeda'] . ' sem moeda' : '' }}</span>
        @endif
    </div>
    <div class="fu-acoes">
        @if($pendente)
            <button type="button" class="btn fu-btn-principal" id="btn-vincular-moeda">
                <i class="fas fa-link"></i> Vincular moeda ao Financeiro
            </button>
        @endif
    </div>
</div>
