@extends('layouts.model')
@push('styles')<link href="{{ asset('css/conta.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">@endpush
@section('content')
<div class="conta-page conta-sync-page">
    <div class="conta-page-header"><div><div class="conta-eyebrow">Contas</div><h1 class="conta-title">Nova conta</h1><p class="conta-subtitle">Cadastre a conta com os mesmos dados nas três bases.</p></div></div>

    <div class="conta-sync-bar">
        <div><b>Sincronização entre empresas ativada</b><small>A conta receberá o mesmo código e as mesmas configurações nas três bases.</small></div>
        <div class="conta-sync-chips">@foreach ($basesSincronizadas as $nomeBase)<span class="conta-sync-chip"><i class="fas fa-check"></i> {{ $nomeBase }}</span>@endforeach</div>
    </div>

    <form action="{{ route('conta.store') }}" id="cadastro-conta-sync" data-validar="{{ route('conta.validarBases') }}" method="post">@csrf
        <div class="conta-card conta-sync-card">
            <div class="conta-card-header"><div class="conta-card-title-wrap"><div class="conta-card-icon"><i class="fas fa-bookmark"></i></div><div><h2 class="conta-card-title">Dados da conta</h2><div class="conta-card-desc">Defina a descrição e o comportamento financeiro</div></div></div></div>
            <div class="conta-card-body">
                <div class="conta-grid">
                    <div class="conta-field conta-col-2"><label for="Cod">Código <span class="conta-required">*</span></label><input class="form-control conta-sync-readonly" id="Cod" value="{{ $novaConta }}" readonly tabindex="-1" title="Gerado pelo maior código das três bases"></div>
                    <div class="conta-field conta-col-10"><label for="Conta">Conta <span class="conta-required">*</span></label><input class="form-control text-uppercase" name="Conta" id="Conta" maxlength="50" value="{{ old('Conta') }}" autofocus></div>
                </div>
                <div class="conta-options">
                    <label class="conta-option"><input type="checkbox" id="Debito"><span><i class="fas fa-arrow-down"></i></span><div><strong>Permite débito</strong><small>Disponível em lançamentos de débito</small></div><i class="conta-switch"></i></label>
                    <label class="conta-option"><input type="checkbox" id="Credito"><span><i class="fas fa-arrow-up"></i></span><div><strong>Permite crédito</strong><small>Disponível em lançamentos de crédito</small></div><i class="conta-switch"></i></label>
                    <label class="conta-option"><input type="checkbox" id="adiantamento"><span><i class="fas fa-hand-holding-usd"></i></span><div><strong>Adiantamento</strong><small>Identifica conta de adiantamento</small></div><i class="conta-switch"></i></label>
                </div>
                <div class="conta-sync-checks">
                    <div class="conta-sync-check" data-check="codigo"><b>Código comum</b><div class="conta-sync-status">Verificando...</div></div>
                    <div class="conta-sync-check" data-check="duplicidade"><b>Duplicidade</b><div class="conta-sync-status">Aguardando descrição</div></div>
                    <div class="conta-sync-check" data-check="configuracoes"><b>Configurações</b><div class="conta-sync-status">Aguardando descrição</div></div>
                </div>
            </div>
        </div>

        <div class="conta-card conta-sync-card">
            <div class="conta-card-header"><div class="conta-card-title-wrap"><div class="conta-card-icon"><i class="fas fa-check-double"></i></div><div><h2 class="conta-card-title">Prévia da sincronização</h2><div class="conta-card-desc">Dados que serão gravados em cada base</div></div></div><span class="conta-sync-chip conta-sync-situacao" id="conta-sync-situacao">Pendente</span></div>
            <div class="conta-card-body">
                <div class="conta-sync-summary">
                    <div class="conta-sync-th">Base</div><div class="conta-sync-th">Código</div><div class="conta-sync-th">Conta</div><div class="conta-sync-th">Configuração</div>
                    @foreach ($basesSincronizadas as $base => $nomeBase)
                    <div>{{ $nomeBase }}</div><div class="conta-sync-code" data-base="{{ $base }}" data-col="codigo">{{ $novaConta }}</div><div data-base="{{ $base }}" data-col="conta">—</div><div data-col="config">—</div>
                    @endforeach
                </div>
                <div class="conta-sync-erros" id="conta-sync-erros" style="display:none"></div>
            </div>
        </div>

        <div class="conta-sync-footer">
            <div class="conta-sync-feedback" id="conta-sync-feedback">Informe a descrição da conta para validar nas três bases.</div>
            <div class="conta-actions"><a class="conta-btn conta-btn-light js-conta-voltar" href="{{ route('conta.listAll') }}"><i class="fas fa-arrow-left"></i> Voltar</a><button type="button" class="conta-btn conta-btn-blue" id="conta-sync-validar"><i class="fas fa-search"></i> Validar nas 3 bases</button><button type="submit" class="conta-btn conta-btn-green salvar"><i class="fas fa-check"></i> Salvar nas 3 bases</button></div>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/projeto/conta.js?v='.env('VERSAO_JS', time())) }}"></script>
<script src="{{ asset('js/projeto/conta_sincronizada.js?v='.env('VERSAO_JS', time())) }}"></script>
@endpush
