@extends('layouts.model')
@push('styles')
<link href="{{ asset('css/nfse/recebidas.css') }}?v={{ @filemtime(public_path('css/nfse/recebidas.css')) }}" rel="stylesheet">
<link href="{{ asset('css/nfse/recebidas-modal.css') }}?v={{ @filemtime(public_path('css/nfse/recebidas-modal.css')) }}" rel="stylesheet">
@endpush

@section('content')
<div class="nfr-pagina">
    <div class="nfr-topo">
        <div class="nfr-topo-ico"><i class="fas fa-file-invoice-dollar"></i></div>
        <div class="nfr-topo-txt">
            <h1>NFS-e recebidas</h1>
            <p>Notas de serviço emitidas contra o CNPJ da empresa, obtidas no Ambiente Nacional com o certificado A1. A busca é somente leitura.</p>
            @if ($instalado)<span class="nfr-sinc"><i></i><span id="nfrControle">Consultando…</span></span>@endif
        </div>
        <div class="nfr-topo-acoes">
            <a href="{{ route('nfse.index') }}" class="nfr-bt vidro"><i class="fas fa-arrow-left"></i> NFS-e emitidas</a>
            @if ($instalado)<button type="button" class="nfr-bt claro" id="nfrBuscar"><i class="fas fa-cloud-download-alt"></i> Buscar novas notas</button>@endif
        </div>
    </div>

    @unless ($instalado)
        <div class="alert alert-warning">As NFS-e recebidas ainda não estão instaladas nesta empresa. Rode a migration e recarregue.</div>
    @else
        <div class="nfr-kpis" id="nfrKpis"></div>

        <div class="nfr-card">
            <div class="nfr-filtro">
                <label class="nfr-busca"><i class="fas fa-search"></i><input id="fBusca" placeholder="Buscar por prestador, CNPJ, número ou serviço" autocomplete="off"></label>
                <div class="nfr-periodo"><input type="date" id="fDe" title="Emissão de" aria-label="Emissão de"><span>até</span><input type="date" id="fAte" title="Emissão até" aria-label="Emissão até"></div>
                <div class="nfr-atalhos" id="nfrAtalhos"><button type="button" data-p="mes">Este mês</button><button type="button" data-p="anterior">Mês anterior</button><button type="button" data-p="tudo">Tudo</button></div>
                <label class="nfr-chave-sw"><input type="checkbox" id="fAtivas"><span></span> Ocultar canceladas</label>
                <button type="button" class="nfr-bt escuro" id="fFiltrar"><i class="fas fa-filter"></i> Filtrar</button>
            </div>
            <div class="table-responsive">
                <table class="nfr-tabela">
                    <thead><tr><th>Nota</th><th>Prestador</th><th>Serviço</th><th class="num">Valor</th><th class="num">Líquido</th><th class="num">CBS</th><th class="num">Situação</th></tr></thead>
                    <tbody id="nfrLista"></tbody>
                </table>
            </div>
            <div class="nfr-pe"><span id="nfrResumo"></span><span class="nfr-pager"><button type="button" id="nfrAnt" aria-label="Página anterior"><i class="fas fa-chevron-left"></i></button><b id="nfrPag"></b><button type="button" id="nfrProx" aria-label="Próxima página"><i class="fas fa-chevron-right"></i></button></span></div>
        </div>

        <div class="modal fade schmitt-managed-modal schmitt-sem-financeiro nfr-modal" id="mNota" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
                <div class="modal-header"><h6 class="modal-title" id="mNotaTitulo"></h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                <div class="modal-body fonte-12" id="mNotaCorpo"></div>
                <div class="modal-footer"><a class="btn btn-outline-primary btn-sm mr-auto" id="mNotaXml" href="#"><i class="fas fa-file-code"></i> Baixar XML</a><button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Fechar</button><button type="button" class="btn btn-primary btn-sm" id="mNotaEntrada" hidden><i class="fas fa-sign-in-alt"></i> Dar entrada</button><button type="button" class="btn btn-primary btn-sm" id="eAbrir" hidden><i class="fas fa-arrow-right"></i> Abrir a nota para conferir e salvar</button></div>
            </div></div>
        </div>
    @endunless
</div>
@endsection

@push('scripts')
<script>
    window.NFR = { instalado: @json($instalado), url: { dados: @json(route('nfse.recebidas.dados')), buscar: @json(route('nfse.recebidas.buscar')), base: @json(url('nfse/recebidas')) } };
</script>
<script src="{{ asset('js/cobranca/ui.js') }}?v={{ @filemtime(public_path('js/cobranca/ui.js')) }}"></script>
<script src="{{ asset('js/nfse/recebidas.js') }}?v={{ @filemtime(public_path('js/nfse/recebidas.js')) }}"></script>
@endpush
