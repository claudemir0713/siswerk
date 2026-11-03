@extends('layouts.model')
@push('styles')<link href="{{ asset('css/auditoria_sincronizacao.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">@endpush
@section('content')
<div class="aud-page" id="auditoria-sincronizacao"
     data-checar="{{ route('auditoriaSincronizacao.checar') }}"
     data-detalhe="{{ route('auditoriaSincronizacao.detalhe') }}"
     data-gerar="{{ route('auditoriaSincronizacao.gerar') }}"
     data-lote-previa="{{ route('auditoriaSincronizacao.lote.previa') }}"
     data-lote-gerar="{{ route('auditoriaSincronizacao.lote.gerar') }}"
     data-bases='@json($basesSincronizadas, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'
     data-situacoes='@json($situacoes, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'>

    <div class="aud-headrow">
        <div><div class="aud-eyebrow">Auditoria</div><h1 class="aud-title">Sincronização entre bases</h1><p class="aud-subtitle">Compare produtos e contas cadastrados nas três empresas.</p></div>
        <button type="button" class="aud-btn aud-btn-run" id="aud-executar"><i class="fas fa-sync-alt"></i> Executar nova checagem</button>
    </div>

    <div class="aud-bases">
        <div><b>Comparação somente para leitura</b><small>Nenhum registro é alterado na checagem. Só os botões "Gerar na base" e "Gerar todos os faltantes" gravam, e apenas na base em que o cadastro falta.</small></div>
        <div class="aud-pills">@foreach ($basesSincronizadas as $nomeBase)<span class="aud-pill"><i class="fas fa-check"></i> {{ $nomeBase }}</span>@endforeach</div>
    </div>

    <div class="aud-erros-leitura" id="aud-erros-leitura" style="display:none"></div>

    <div class="aud-cards">
        <button type="button" class="aud-card is-sincronizado" data-status="sincronizado"><span class="aud-num">—</span><small>Sincronizados</small></button>
        <button type="button" class="aud-card is-divergente" data-status="divergente"><span class="aud-num">—</span><small>Dados divergentes</small></button>
        <button type="button" class="aud-card is-faltando" data-status="faltando"><span class="aud-num">—</span><small>Faltando em uma base</small></button>
        <button type="button" class="aud-card is-duplicado" data-status="duplicado"><span class="aud-num">—</span><small>Possíveis duplicados</small></button>
        <button type="button" class="aud-card is-erro_leitura" data-status="erro_leitura"><span class="aud-num">—</span><small>Erros de leitura</small></button>
    </div>

    <div class="aud-tabs" role="tablist">
        <button type="button" class="aud-tab active" data-tipo="produtos" role="tab"><i class="fas fa-box"></i> Produtos <span class="aud-tab-count"></span></button>
        <button type="button" class="aud-tab" data-tipo="contas" role="tab"><i class="fas fa-bookmark"></i> Contas <span class="aud-tab-count"></span></button>
    </div>

    @foreach (['produtos' => ['Descrição', 'Pesquisar produto', 'Ex.: 987'], 'contas' => ['Conta', 'Pesquisar conta', 'Ex.: 185']] as $tipo => [$rotulo, $placeholder, $exemplo])
    <section class="aud-panel {{ $tipo === 'produtos' ? 'active' : '' }}" data-tipo="{{ $tipo }}">
        <div class="aud-box">
            <form class="aud-filters" onsubmit="return false;">
                <div class="aud-field"><label>Código</label><input type="text" class="aud-f-codigo" inputmode="numeric" placeholder="{{ $exemplo }}"></div>
                <div class="aud-field"><label>{{ $rotulo }}</label><input type="text" class="aud-f-descricao" placeholder="{{ $placeholder }}"></div>
                <div class="aud-field"><label>Situação</label><select class="aud-f-status"><option value="">Todas</option><option value="pendencias">Somente pendências</option>@foreach ($situacoes as $chave => $nome)<option value="{{ $chave }}">{{ $nome }}</option>@endforeach</select></div>
                <button type="submit" class="aud-btn aud-btn-filtrar"><i class="fas fa-filter"></i> Filtrar</button>
                <button type="button" class="aud-btn aud-btn-limpar">Limpar</button>
            </form>
            <div class="aud-lote-bar">
                <span class="aud-lote-info">—</span>
                <button type="button" class="aud-btn aud-btn-lote" data-tipo="{{ $tipo }}" disabled><i class="fas fa-layer-group"></i> Gerar todos os faltantes</button>
            </div>
            <div class="aud-tablewrap">
                <table class="aud-table">
                    <thead><tr><th>Código</th><th>{{ $rotulo }}</th>@foreach ($basesSincronizadas as $nomeBase)<th class="aud-center">{{ $nomeBase }}</th>@endforeach<th>Situação</th><th class="aud-center">Ação</th></tr></thead>
                    <tbody><tr><td colspan="{{ 4 + count($basesSincronizadas) }}" class="aud-vazio">Carregando checagem...</td></tr></tbody>
                </table>
            </div>
            <div class="aud-footerline"><span class="aud-contagem">—</span><span class="aud-checado">—</span></div>
        </div>
    </section>
    @endforeach
</div>

{{-- Fora do conteudo: o modal vai para o body (acima da barra do topo). --}}
<div class="modal fade aud-modal" id="aud-modal-detalhe" tabindex="-1" role="dialog" aria-labelledby="aud-modal-titulo">
    <div class="modal-dialog modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="aud-modal-titulo">Detalhes da comparação</h5><button type="button" class="close" data-dismiss="modal" aria-label="Fechar">&times;</button></div>
        <div class="modal-body">
            <div class="aud-modal-status"></div>
            <div class="aud-compare"></div>
            <div class="aud-modalnote"></div>
        </div>
        <div class="modal-footer"><div class="aud-modal-acoes"></div><button type="button" class="aud-btn aud-btn-limpar" data-dismiss="modal">Fechar</button></div>
    </div></div>
</div>

{{-- Previa de "Gerar todos os faltantes": liberados (com checkbox) e bloqueados com o motivo. --}}
<div class="modal fade aud-modal" id="aud-modal-lote" tabindex="-1" role="dialog" aria-labelledby="aud-lote-titulo" data-backdrop="static">
    <div class="modal-dialog modal-xl aud-lote-dialog" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="aud-lote-titulo">Gerar todos os faltantes</h5><button type="button" class="close" data-dismiss="modal" aria-label="Fechar">&times;</button></div>
        <div class="modal-body">
            <div class="aud-modalnote">Somente registros com situação <b>Faltando em uma base</b> e liberados pelas validações entram no lote. Cada registro é gravado um por vez; se um falhar, somente a gravação dele é desfeita e os demais continuam.<br>Registros <b>bloqueados</b> por possível duplicado ou dados divergentes podem ser escolhidos <b>com aviso</b> (em amarelo); divergentes exigem a base de origem. Dependência faltante, conversões órfãs e erro de leitura continuam impedindo a geração.</div>
            <h6 class="aud-lote-sub"><span class="aud-status is-sincronizado">Liberados</span> <span class="aud-lote-cont-liberados"></span></h6>
            <div class="aud-lote-tabwrap">
                <table class="aud-table aud-lote-tabela">
                    <thead><tr><th class="aud-center"><input type="checkbox" class="aud-lote-todos" title="Selecionar todos"></th><th>Código</th><th class="aud-lote-rotulo">Descrição</th><th>Origem dos dados</th><th>Base de destino</th></tr></thead>
                    <tbody class="aud-lote-liberados"></tbody>
                </table>
            </div>
            <h6 class="aud-lote-sub"><span class="aud-status is-erro_leitura">Bloqueados</span> <span class="aud-lote-cont-bloqueados"></span></h6>
            <div class="aud-lote-tabwrap">
                <table class="aud-table aud-lote-tabela">
                    <thead><tr><th class="aud-center"><input type="checkbox" class="aud-lote-todos-bloq" title="Selecionar todos os bloqueados permitidos (com aviso)"></th><th>Código</th><th class="aud-lote-rotulo">Descrição</th><th>Base de destino</th><th>Origem dos dados</th><th>Motivo</th></tr></thead>
                    <tbody class="aud-lote-bloqueados"></tbody>
                </table>
            </div>
        </div>
        <div class="modal-footer"><div><span class="aud-lote-selecionados"></span><div class="aud-lote-erro"></div></div><div class="aud-lote-botoes"><button type="button" class="aud-btn aud-btn-limpar" data-dismiss="modal">Cancelar</button> <button type="button" class="aud-btn aud-btn-run aud-lote-confirmar" disabled><i class="fas fa-play"></i> Gerar selecionados</button></div></div>
    </div></div>
</div>
@endsection
@push('scripts')<script src="{{ asset('js/projeto/auditoria_sincronizacao.js?v='.env('VERSAO_JS', time())) }}"></script>@endpush
