@extends('layouts.model')
@push('styles')
<style>
    .cbs-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
    .cbs-kpi { background: #fff; border: 1px solid #dbe3ea; border-left: 4px solid #3a6ea5; border-radius: 10px; padding: 10px 16px; }
    .cbs-kpi small { display: block; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: #708596; }
    .cbs-kpi b { display: block; font-size: 20px; line-height: 1.2; color: #123f60; font-variant-numeric: tabular-nums; }
    .cbs-kpi.verd { border-left-color: #28a745; } .cbs-kpi.amar { border-left-color: #e39a2e; } .cbs-kpi.verm { border-left-color: #dc3545; }
    .cbs-card { background: #fff; border: 1px solid #dbe3ea; border-radius: 10px; margin-bottom: 14px; overflow: hidden; }
    .cbs-filtro { display: flex; flex-wrap: wrap; gap: 8px; padding: 10px 14px; border-bottom: 1px solid #e1e8ee; align-items: center; }
    .cbs-filtro .form-control { height: 32px; font-size: 12px; width: auto; min-width: 140px; }
    .cbs-tab table { margin: 0; font-size: 12px; }
    .cbs-tab thead th { font-size: 10px; text-transform: uppercase; letter-spacing: .4px; color: #52687c; background: #f4f7fa; white-space: nowrap; }
    .cbs-tab td, .cbs-tab th { padding: 8px 10px; vertical-align: middle; }
    .cbs-tab .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .cbs-tab .pagar { font-weight: 700; } .cbs-tab .pagar.pos { color: #b02a37; } .cbs-tab .pagar.neg { color: #1e6b3a; }
    .cbs-st { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 10px; font-weight: 700; white-space: nowrap; }
    .cbs-st.azul { background: #eaf2fb; color: #245f9d; } .cbs-st.verd { background: #e8f6ec; color: #1e6b3a; } .cbs-st.amar { background: #fff5df; color: #8a6d1a; } .cbs-st.verm { background: #fdecee; color: #b02a37; } .cbs-st.cinza { background: #eef1f4; color: #7b8a97; }
    .cbs-mono { font-family: Consolas, monospace; font-size: 11px; }
    .cbs-form label { font-size: 11px; font-weight: 600; color: #3d5368; margin-bottom: 2px; } .cbs-form .form-control { font-size: 12px; height: 32px; }
    .cbs-vazio { padding: 28px; text-align: center; color: #8a9aa8; font-size: 12px; }
    .fonte-12 { font-size: 12px; }
    #cbsItens tr[data-id] { cursor: pointer; }
    /* acima da barra do topo (1200), senão o cabeçalho do modal fica escondido atrás dela; o Swal continua acima (schmitt-swal.css) */
    .modal.cbs-modal { z-index: 1300 !important; }
    .cbs-modal .modal-header { flex-shrink: 0; align-items: center; padding: 12px 20px; background: #fff; }
    .cbs-modal .modal-footer { flex-shrink: 0; padding: 8px 20px; }
    .cbs-modal .modal-body { overflow-y: auto; max-height: calc(100vh - 140px); padding: 16px 20px; }
    .cbs-modal .modal-title { margin: 0; font-size: 16px; font-weight: 700; color: #123f60; }
    .cbs-modal .modal-title .cbs-st { vertical-align: middle; margin-right: 4px; }
    .cbs-modal h6.sec { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: #123f60; margin: 20px 0 8px; padding-bottom: 6px; border-bottom: 1px solid #e1e8ee; }
    .cbs-modal h6.sec i { color: #3a6ea5; margin-right: 4px; } .cbs-modal h6.sec span { font-weight: 400; text-transform: none; letter-spacing: 0; color: #8a9aa8; margin-left: 6px; }
    .cbs-dados { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px 16px; } .cbs-dados small, .cbs-chave small, .cbs-valor small { display: block; font-size: 10px; text-transform: uppercase; letter-spacing: .4px; color: #708596; }
    .cbs-emit { display: flex; gap: 12px; align-items: center; margin-bottom: 14px; }
    .cbs-emit .ico { flex: 0 0 42px; height: 42px; border-radius: 10px; background: #eaf2fb; color: #245f9d; display: flex; align-items: center; justify-content: center; font-size: 17px; }
    .cbs-emit .quem { min-width: 0; } .cbs-emit b { display: block; font-size: 15px; color: #123f60; } .cbs-emit b.sem { color: #708596; font-style: italic; font-weight: 600; } .cbs-emit em { font-style: normal; margin-left: 6px; }
    .cbs-chave { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 12px; padding: 8px 12px; background: #f4f7fa; border: 1px solid #e1e8ee; border-radius: 8px; }
    .cbs-chave .cbs-mono { font-size: 13px; color: #123f60; word-break: break-word; }
    .cbs-copiar { border: 0; background: transparent; color: #3a6ea5; padding: 2px 7px; border-radius: 6px; cursor: pointer; } .cbs-copiar:hover { background: #e3edf7; } .cbs-copiar.ok { color: #1e6b3a; }
    .cbs-valor em { display: block; font-style: normal; font-size: 10px; color: #8a9aa8; }
    .cbs-valores { display: grid; grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); gap: 8px; }
    .cbs-valor { border: 1px solid #dbe3ea; border-left: 3px solid #3a6ea5; border-radius: 8px; padding: 8px 12px; } .cbs-valor b { display: block; font-size: 17px; color: #123f60; font-variant-numeric: tabular-nums; } .cbs-valor b i { font-style: normal; font-size: 11px; font-weight: 600; color: #708596; }
    .cbs-valor.zero { border-left-color: #cfd8e0; } .cbs-valor.zero b { color: #8a9aa8; }
    .cbs-aviso { display: flex; gap: 12px; align-items: flex-start; padding: 10px 14px; background: #fff9ec; border: 1px solid #f3e2b8; border-radius: 8px; color: #6b5a24; } .cbs-aviso > i { margin-top: 3px; color: #e39a2e; } .cbs-aviso b { display: block; }
    .cbs-drop { display: block; margin: 10px 0 0; padding: 20px 14px; text-align: center; border: 2px dashed #b9cbdc; border-radius: 10px; background: #fafcfe; cursor: pointer; transition: background .15s, border-color .15s; }
    .cbs-drop:hover, .cbs-drop.sobre, .cbs-drop:focus-within { background: #eaf2fb; border-color: #3a6ea5; } .cbs-drop.enviando { pointer-events: none; opacity: .6; }
    .cbs-drop i { display: block; font-size: 24px; color: #3a6ea5; margin-bottom: 6px; } .cbs-drop b { display: block; color: #123f60; } .cbs-drop small { display: block; color: #708596; }
    @media (max-width: 992px) { .cbs-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 576px) { .cbs-dados { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
@endpush

@section('content')
    <h6 class="mb-1"><i class="fas fa-balance-scale"></i> Apuração CBS</h6>
    <p class="text-muted fonte-12">Débitos e créditos de CBS apurados pela Receita Federal (API de Apuração Assistida), por competência. A consulta é assíncrona: a Receita pode levar até 4 horas e permite poucas consultas por dia.</p>

    @unless ($instalado)
        <div class="alert alert-warning">A apuração CBS ainda não está instalada nesta empresa. Rode a migration e recarregue:
            <br><code>php artisan migrate</code></div>
    @else
        <div class="cbs-kpis" id="cbsKpis"></div>

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap:8px">
            <ul class="nav nav-pills" id="cbsAbas">
                <li class="nav-item"><a class="nav-link active" data-aba="resumo" href="#">Por competência</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="itens" href="#">Documentos</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="solicitacoes" href="#">Consultas</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="credencial" href="#">Credenciais</a></li>
            </ul>
            <div>
                <button class="btn btn-outline-secondary btn-sm mr-1" id="btnAtualizar" title="Acompanha as consultas pendentes e importa as concluídas (não gasta cota)"><i class="fas fa-sync-alt"></i> Atualizar</button>
                <button class="btn btn-primary btn-sm" id="btnConsultar"><i class="fas fa-cloud-download-alt"></i> Consultar Receita</button>
            </div>
        </div>

        <div class="cbs-pane" id="pane-resumo">
            <div class="cbs-card cbs-tab"><div class="table-responsive">
                <table class="table table-hover">
                    <thead><tr><th>Competência</th><th class="num">Débitos apurados</th><th class="num">Saldo devedor</th><th class="num">Créditos apurados</th><th class="num">Saldo credor</th><th class="num">CBS a pagar</th></tr></thead>
                    <tbody id="cbsResumo"></tbody>
                </table></div>
            </div>
            <p class="text-muted fonte-12">CBS a pagar = saldo devedor dos débitos menos saldo credor dos créditos, na competência. Valores vindos da Receita; conferir antes de usar para recolhimento.</p>
        </div>

        <div class="cbs-pane" id="pane-itens" hidden>
            <div class="cbs-card cbs-tab">
                <div class="cbs-filtro">
                    <select class="form-control sem-chosen" id="fTipo"><option value="">Débitos e créditos</option><option value="debito">Débitos</option><option value="credito">Créditos</option></select>
                    <input class="form-control" id="fPa" placeholder="Competência mm/aaaa" maxlength="7" style="max-width:170px">
                    <input class="form-control" id="fBusca" placeholder="Chave do documento">
                    <label class="mb-0 fonte-12"><input type="checkbox" id="fSaldo"> só com saldo</label>
                    <button class="btn btn-outline-primary btn-sm" id="fBuscar"><i class="fas fa-search"></i> Filtrar</button>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead><tr><th>Tipo</th><th>Comp.</th><th>Documento</th><th>Origem</th><th>Emitente / nº</th><th>Emissão</th><th class="num">Apurado</th><th class="num">Suspenso</th><th class="num">Extinto / utilizado</th><th class="num">Saldo</th><th></th></tr></thead>
                        <tbody id="cbsItens"></tbody>
                    </table></div>
            </div>
        </div>

        <div class="cbs-pane" id="pane-solicitacoes" hidden>
            <div class="cbs-card cbs-tab"><div class="table-responsive">
                <table class="table table-hover">
                    <thead><tr><th>#</th><th>Consulta</th><th>Situação</th><th>Enviada em</th><th class="num">Itens</th><th>Erro</th><th>Arquivo</th></tr></thead>
                    <tbody id="cbsSolic"></tbody>
                </table></div>
            </div>
        </div>

        <div class="cbs-pane" id="pane-credencial" hidden>
            <div class="cbs-card p-3 cbs-form" style="max-width:720px">
                <div class="alert alert-info fonte-12">A API da Receita <b>não usa o certificado A1</b>. Com o e-CNPJ da matriz, gere a credencial no serviço <b>"Gerar Credencial de Acesso para API"</b>
                    (Portal de Serviços da Receita Federal ou consumo.tributos.gov.br) e cadastre aqui o <code>client_id</code> e o <code>client_secret</code>. O secret é gravado criptografado e nunca é exibido.</div>
                <div id="cbsCredAtual" class="fonte-12 mb-2"></div>
                <div class="form-row">
                    <div class="form-group col-md-4"><label>CNPJ da matriz *</label><input class="form-control" id="kCnpj" maxlength="18"></div>
                    <div class="form-group col-md-8"><label>client_id *</label><input class="form-control" id="kId" autocomplete="off"></div>
                    <div class="form-group col-md-12"><label>client_secret *</label><input type="password" class="form-control" id="kSecret" autocomplete="new-password"></div>
                </div>
                <div>
                    <button class="btn btn-primary btn-sm" id="kSalvar"><i class="fas fa-save"></i> Salvar e validar</button>
                    <button class="btn btn-outline-primary btn-sm" id="kSalvarSv" title="Troca a credencial sem consultar a Receita (use quando a validação estiver bloqueada pelo limite de tokens)"><i class="fas fa-exchange-alt"></i> Salvar sem validar</button>
                    <button class="btn btn-outline-secondary btn-sm" id="kTestar"><i class="fas fa-plug"></i> Testar credencial atual</button>
                </div>
            </div>
        </div>
        <div class="modal fade schmitt-managed-modal cbs-modal" id="mDoc" tabindex="-1" role="dialog" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document"><div class="modal-content">
                <div class="modal-header"><h6 class="modal-title" id="mDocTitulo"></h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
                <div class="modal-body fonte-12" id="mDocCorpo"></div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Fechar</button></div>
            </div></div>
        </div>
    @endunless
@endsection

@push('scripts')
<script>
    window.CBS = {
        instalado: @json($instalado), situacoes: @json($situacoes),
        url: { documentos: @json(url('cbs/documentos')), solicitacoes: @json(url('cbs/solicitacoes')), dados: @json(url('cbs/dados')), credencial: @json(route('cbs.credencial.salvar')), testar: @json(route('cbs.credencial.testar')), consultar: @json(route('cbs.consultar')), atualizar: @json(route('cbs.atualizar')) }
    };
</script>
<script src="{{ asset('js/cobranca/ui.js') }}?v={{ @filemtime(public_path('js/cobranca/ui.js')) }}"></script>
<script src="{{ asset('js/cbs/cbs.js') }}?v={{ @filemtime(public_path('js/cbs/cbs.js')) }}"></script>
@endpush
