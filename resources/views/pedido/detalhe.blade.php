@extends('layouts.model')
@section('content')
    @php
        $prcCss = 'css/pedido/pedido-recebimentos.css';
        $nfmCss = 'css/nfc/nfc-moderno.css';
        $prcJs = 'js/pedido/pedido-recebimentos.js';
    @endphp
    <link href="{{ asset($nfmCss) }}?v={{ @filemtime(public_path($nfmCss)) }}" rel="stylesheet">
    <link href="{{ asset($prcCss) }}?v={{ @filemtime(public_path($prcCss)) }}" rel="stylesheet">

    <div class="nfm prc" id="prc" data-id="{{ $pedidoId }}" data-url-dados="{{ route('pedido.recebimentos', ['id' => $pedidoId]) }}"
        data-url-encerrar="{{ route('pedido.encerrar', ['id' => $pedidoId]) }}" data-url-reabrir="{{ route('pedido.reabrir', ['id' => $pedidoId]) }}"
        data-url-nota="{{ url('nfc/editar') }}" data-url-anexos="{{ url('nfc/anexos') }}" data-url-baixar="{{ url('nfc/anexo/baixar') }}"
        data-url-excluir-anexo="{{ route('nfc.anexos.excluir') }}">
        <div class="nfm-head">
            <div>
                <h1>Pedido <span id="prcNr">—</span> <span id="prcStatus" class="prc-status"></span></h1>
                <p id="prcSub">Carregando…</p>
            </div>
            <div class="nfm-actions">
                <a class="nfm-btn light" href="{{ route('pedido.listAll') }}"><i class="fas fa-list"></i> Pedidos</a>
                <a class="nfm-btn light" href="{{ route('pedidoEntradaNota.index') }}"><i class="fas fa-truck-loading"></i> Receber por pedido</a>
                <a class="nfm-btn primary" href="{{ route('nfc.formAddNfc') }}"><i class="fas fa-plus"></i> Nova nota</a>
                <button type="button" class="nfm-btn light" id="prcEncerrar" style="display:none"><i class="fas fa-lock"></i> Encerrar pedido</button>
                <button type="button" class="nfm-btn light" id="prcReabrir" style="display:none"><i class="fas fa-lock-open"></i> Reabrir pedido</button>
            </div>
        </div>

        <div class="nfm-cards" id="prcCards"></div>

        <div class="nfm-card prc-card">
            <div class="nfn-tabs prc-tabs">
                <button type="button" class="nfn-tab on" data-aba="pedido"><i class="fas fa-file-invoice"></i> Pedido e itens</button>
                <button type="button" class="nfn-tab" data-aba="notas"><i class="fas fa-receipt"></i> Notas e recebimentos <span class="nfn-count" id="prcQtdNotas"></span></button>
            </div>

            <div class="prc-aba on" data-aba="pedido">
                <div class="prc-kv" id="prcDados"></div>
                <div class="prc-tabela"><table class="nfm-table" id="prcTabPedido"></table></div>
            </div>

            <div class="prc-aba" data-aba="notas">
                <h5 class="prc-h">Itens faturados e saldo</h5>
                <div class="prc-tabela"><table class="nfm-table" id="prcTabItens"></table></div>

                <h5 class="prc-h">Notas vinculadas <small>XML, DANFE/PDF, parcelas e financeiro ficam separados em cada nota</small></h5>
                <div id="prcNotas"></div>

                <h5 class="prc-h">Divergências</h5>
                <div id="prcDiverg"></div>

                <h5 class="prc-h">Histórico completo</h5>
                <ul class="prc-hist" id="prcHist"></ul>
            </div>
        </div>
        <input type="file" id="prcArquivo" accept="application/pdf,.pdf" multiple style="display:none">
    </div>
    @push('scripts')
        <script src="{{ asset($prcJs) }}?v={{ @filemtime(public_path($prcJs)) }}"></script>
    @endpush
@endsection
