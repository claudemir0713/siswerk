@extends('layouts.model')
@push('styles')
<style>
    .cbb-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
    .cbb-kpis.tres { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .cbb-kpi { background: #fff; border: 1px solid #dbe3ea; border-left: 4px solid #3a6ea5; border-radius: 10px; padding: 10px 16px; }
    .cbb-kpi small { display: block; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: #708596; }
    .cbb-kpi b { display: block; font-size: 22px; line-height: 1.2; color: #123f60; font-variant-numeric: tabular-nums; }
    .cbb-kpi span { font-size: 11px; color: #708596; }
    .cbb-kpi.verd { border-left-color: #28a745; } .cbb-kpi.amar { border-left-color: #e39a2e; } .cbb-kpi.verm { border-left-color: #dc3545; } .cbb-kpi.verm b { color: #b02a37; }
    .cbb-card { background: #fff; border: 1px solid #dbe3ea; border-radius: 10px; margin-bottom: 14px; overflow: hidden; }
    .cbb-card > h6 { margin: 0; padding: 10px 14px; border-bottom: 1px solid #e1e8ee; font-size: 13px; }
    .cbb-card .corpo { padding: 12px 14px; }
    .cbb-filtro { display: flex; flex-wrap: wrap; gap: 8px; padding: 10px 14px; border-bottom: 1px solid #e1e8ee; align-items: center; }
    .cbb-filtro .form-control { height: 32px; font-size: 12px; width: auto; min-width: 130px; }
    .cbb-tab table { margin: 0; font-size: 12px; }
    .cbb-tab thead th { font-size: 10px; text-transform: uppercase; letter-spacing: .4px; color: #52687c; background: #f4f7fa; white-space: nowrap; }
    .cbb-tab td, .cbb-tab th { padding: 8px 10px; vertical-align: middle; }
    .cbb-tab .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .cbb-st { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 10px; font-weight: 700; white-space: nowrap; }
    .cbb-st.azul { background: #eaf2fb; color: #245f9d; } .cbb-st.verd { background: #e8f6ec; color: #1e6b3a; } .cbb-st.amar { background: #fff5df; color: #8a6d1a; }
    .cbb-st.verm { background: #fdecee; color: #b02a37; } .cbb-st.cinza { background: #eef1f4; color: #7b8a97; }
    .cbb-barras { display: flex; align-items: flex-end; gap: 12px; height: 150px; padding: 18px 8px 22px; }
    .cbb-barra { flex: 1; background: linear-gradient(180deg, #3a6ea5, #163a5f); border-radius: 5px 5px 0 0; position: relative; min-width: 22px; }
    .cbb-barra span { position: absolute; bottom: -18px; width: 100%; text-align: center; font-size: 11px; color: #708596; }
    .cbb-barra b { position: absolute; top: -16px; width: 100%; text-align: center; font-size: 10px; }
    .cbb-elegivel { cursor: pointer; } .cbb-elegivel:hover { background: #f4f8fc; } .cbb-elegivel.sel { background: #eaf2fb; }
    .cbb-previa { border: 1px dashed #aeb7c5; border-radius: 8px; padding: 12px; background: #fbfcfe; font-size: 12px; }
    .cbb-previa .linha { display: flex; justify-content: space-between; border-bottom: 1px solid #eef1f4; padding: 3px 0; }
    .cbb-erros { background: #fdecee; border: 1px solid #f3c2c8; border-radius: 8px; padding: 8px 12px; color: #8f2230; font-size: 12px; }
    .cbb-json { background: #0f1b2a; color: #cfe3f5; border-radius: 8px; padding: 10px; font-size: 11px; max-height: 260px; overflow: auto; white-space: pre-wrap; word-break: break-all; }
    .cbb-modal-form label { font-size: 11px; font-weight: 600; color: #3d5368; margin-bottom: 2px; }
    .cbb-modal-form .form-control { font-size: 12px; height: 32px; }
    .cbb-modal-form textarea.form-control { height: auto; }
    /* modais longos: so o corpo rola; cabecalho e rodape (botoes) ficam sempre visiveis */
    .modal.schmitt-managed-modal.cbb-modal .modal-content { max-height: calc(100vh - var(--schmitt-topbar-h, 0px) - 64px) !important; display: flex; flex-direction: column; overflow: hidden !important; }
    .modal.schmitt-managed-modal.cbb-modal .modal-header, .modal.schmitt-managed-modal.cbb-modal .modal-footer { flex: 0 0 auto; }
    .modal.schmitt-managed-modal.cbb-modal .modal-body { flex: 1 1 auto; min-height: 0; overflow-y: auto !important; }
    .cbb-hist { font-size: 11px; color: #52687c; border-left: 3px solid #dbe3ea; padding-left: 8px; margin-bottom: 4px; }
    .cbb-banco { display: inline-block; padding: 1px 7px; border-radius: 4px; font-size: 9px; font-weight: 700; letter-spacing: .3px; text-transform: uppercase; }
    .cbb-banco.bradesco { background: #fdecee; color: #b02a37; } .cbb-banco.itau { background: #fff0e0; color: #c25400; } .cbb-banco.caixa { background: #e4f0fb; color: #0b5cab; } .cbb-banco.inter { background: #fff1e0; color: #b35c00; }
    .cbb-arq { border: 1px dashed #c3cfdb; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px; background: #fbfcfe; }
    .cbb-card tr.sb-pend > td { background: #fff8e8; }
    .sb-filtro { align-items: flex-end; }
    .sb-f label { display: block; margin: 0 0 2px; font-size: 11px; font-weight: 600; color: #3d5368; }
    .sb-f .form-control { height: 31px; }
    .sb-ver.active { background: #163a5f; border-color: #163a5f; color: #fff; }
    #sbResumo { margin-left: 10px; font-size: 12px; font-weight: 400; color: #5a6c7d; }
    #sbResumo .apt { color: #1e6b3a; } #sbResumo .pen { color: #a65f00; }
    .sb-acao { text-align: right; white-space: nowrap; width: 1%; } .sb-acao .btn { min-width: 92px; margin-left: 6px; }
    #sbCard table td { vertical-align: middle; }
    .sb-chip { display: inline-block; margin: 2px 4px 0 0; padding: 1px 7px; border-radius: 10px; font-size: 10px; font-weight: 700; background: #fde8c4; color: #8a5300; }
    .cbb-arq-t { font-size: 12px; font-weight: 600; color: #3d5368; } .cbb-arq-t small { font-weight: 400; color: #708596; }
    .cbb-arq-l { display: flex; align-items: center; gap: 10px; margin-top: 4px; flex-wrap: wrap; }
    .cbb-arq-s { font-size: 11px; font-weight: 600; color: #7b8a97; } .cbb-arq-s.ok { color: #1e6b3a; } .cbb-arq-s.env { color: #245f9d; } .cbb-arq-s.err { color: #b02a37; }
    .cbb-qr { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; } .cbb-qr .qr { background: #fff; padding: 6px; border: 1px solid #dbe3ea; border-radius: 8px; }
    @media (max-width: 992px) { .cbb-kpis, .cbb-kpis.tres { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .fonte-12 { font-size: 12px; }
</style>
@endpush

@section('content')
    <h6 class="mb-1"><i class="fas fa-barcode"></i> Cobrança bancária</h6>
    <p class="text-muted fonte-12">Emissão, acompanhamento e liquidação de boletos por API (Inter, Itaú, Bradesco e Caixa). O título a receber continua sendo o do Financeiro; o boleto só fica vinculado a ele. <a href="{{ route('cobranca.ajuda') }}">Ajuda</a></p>

    @unless ($instalado)
        <div class="alert alert-warning">A cobrança bancária ainda não está instalada nesta empresa. Rode a migration e recarregue:
            <br><code>php artisan migrate</code></div>
    @else
        @foreach ($contas as $ct)
            @if (! empty($ct['faltando']) && $ct['ativo'])
                <div class="alert alert-warning py-2 fonte-12"><b>{{ $ct['rotulo'] }}{{ $ct['apelido'] ? ' ('.$ct['apelido'].')' : '' }} ainda não pronto.</b> Falta configurar: {{ implode('; ', $ct['faltando']) }}. Veja a aba <b>Configuração bancária</b>.</div>
            @endif
            @if (isset($ct['certificado_vence_em_dias']) && $ct['certificado_vence_em_dias'] <= 30)
                <div class="alert {{ $ct['certificado_vence_em_dias'] < 0 ? 'alert-danger' : 'alert-warning' }} py-2 fonte-12"><b>{{ $ct['rotulo'] }}:</b> o certificado de cliente {{ $ct['certificado_vence_em_dias'] < 0 ? 'VENCEU' : 'vence' }} em {{ $ct['certificado_valido_ate'] }}. Renove no portal do banco e envie o novo arquivo em Configuração bancária.</div>
            @endif
        @endforeach
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap:8px">
            <ul class="nav nav-pills" id="cbbAbas">
                <li class="nav-item"><a class="nav-link active" data-aba="resumo" href="#">Visão geral</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="boletos" href="#">Boletos</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="pendencias" href="#">Pendências <span class="badge badge-danger" id="cbbBadgePend" hidden></span></a></li>
                <li class="nav-item"><a class="nav-link" data-aba="liquidacoes" href="#">Liquidações</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="config" href="#">Configuração bancária</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="auditoria" href="#">Auditoria</a></li>
            </ul>
            <div>
                @if ($pode['liquidar'])<button class="btn btn-outline-secondary btn-sm" id="cbbSincronizar"><i class="fas fa-sync-alt"></i> Sincronizar</button>@endif
                @if ($pode['gerar'])<button class="btn btn-primary btn-sm" id="cbbGerar"><i class="fas fa-plus"></i> Gerar boleto</button>@endif
            </div>
        </div>

        {{-- Visão geral --}}
        <div class="cbb-pane" id="pane-resumo">
            <div class="cbb-kpis" id="rsKpis"></div>
            <div class="row">
                <div class="col-lg-6"><div class="cbb-card"><h6>Recebimentos dos últimos 6 meses</h6><div class="corpo"><div class="cbb-barras" id="rsMeses"></div></div></div></div>
                <div class="col-lg-6"><div class="cbb-card"><h6>Atividade recente</h6><div class="corpo" id="rsAtividade"></div></div></div>
            </div>
            <div class="cbb-card cbb-tab"><h6>Próximos vencimentos</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Cliente</th><th>Título</th><th>Nosso número</th><th>Vencimento</th><th class="num">Valor</th></tr></thead><tbody id="rsProximos"></tbody></table></div></div>
        </div>

        {{-- Boletos --}}
        <div class="cbb-pane" id="pane-boletos" hidden>
            @if ($pode['gerar'])
            <div class="cbb-card cbb-tab" id="sbCard">
                <h6>A receber, sem boleto <span id="sbResumo"></span></h6>
                <div class="cbb-filtro sb-filtro">
                    <div class="sb-f"><label for="sbBusca">Buscar</label><input class="form-control" id="sbBusca" placeholder="Cliente, duplicata ou NF"></div>
                    <div class="sb-f"><label for="sbDe">Vencimento de</label><input class="form-control" type="date" id="sbDe"></div>
                    <div class="sb-f"><label for="sbAte">até</label><input class="form-control" type="date" id="sbAte"></div>
                    <div class="sb-f"><label>&nbsp;</label><div class="btn-group btn-group-sm"><button type="button" class="btn btn-outline-secondary" id="sbSemana" title="Vencimentos da semana atual">Esta semana</button><button type="button" class="btn btn-outline-secondary" id="sbTodosVenc" title="Sem filtro de data">Qualquer data</button></div></div>
                    <div class="sb-f"><label for="sbConta">Conta bancária</label><select class="form-control sem-chosen" id="sbConta"></select></div>
                    <div class="sb-f"><label>Mostrar</label><div class="btn-group btn-group-sm" id="sbVer"><button type="button" class="btn btn-outline-secondary sb-ver active" data-ver="todos">Todos</button><button type="button" class="btn btn-outline-secondary sb-ver" data-ver="aptos">Aptos</button><button type="button" class="btn btn-outline-secondary sb-ver" data-ver="pend">Com pendência</button></div></div>
                    <div class="sb-f ml-auto"><label>&nbsp;</label><button class="btn btn-primary btn-sm" id="sbGerar" disabled><i class="fas fa-barcode"></i> Gerar selecionados</button></div>
                </div>
                <div class="table-responsive"><table class="table table-sm table-hover"><thead><tr><th style="width:28px"><input type="checkbox" id="sbTodos" title="Marcar todos"></th><th>Cliente</th><th>NF / Dupl.</th><th>Vencimento</th><th class="num">Valor</th><th class="text-right">Ações</th></tr></thead>
                    <tbody id="sbCorpo"><tr><td colspan="6" class="text-muted text-center">Buscando…</td></tr></tbody></table></div>
                <div class="px-3 py-2 text-muted fonte-12"><b>Gerar</b> usa a conta escolhida e as regras padrão dela. <b>Ajustar</b> abre o boleto completo (vencimento, juros, desconto, endereço). <span class="sb-chip">Amarelo</span> = faltam dados no cadastro do cliente; use <b>Corrigir</b> para completar só neste boleto.</div>
            </div>
            @endif
            <div class="cbb-card cbb-tab">
                <div class="cbb-filtro">
                    <select class="form-control sem-chosen" id="bqProv"><option value="">Todos os bancos</option>@foreach ($provedores as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input class="form-control" id="bqQ" placeholder="Cliente, título ou Nosso Número">
                    <select class="form-control sem-chosen" id="bqStatus"><option value="">Todas as situações</option><option value="registrado">Registrado</option><option value="vencido">Vencido</option><option value="liquidado">Liquidado</option><option value="cancelado">Cancelado</option><option value="processando">Processando (Inter)</option><option value="pendente">Pendente de envio / sem resposta</option><option value="erro">Recusado</option></select>
                    <input class="form-control" type="date" id="bqDe" title="Vencimento de"><input class="form-control" type="date" id="bqAte" title="Vencimento até">
                    <button class="btn btn-outline-secondary btn-sm" id="bqFiltrar"><i class="fas fa-search"></i> Filtrar</button>
                    @if ($pode['cancelar'])<button class="btn btn-outline-danger btn-sm" id="bqExcluir" hidden><i class="fas fa-trash"></i> Excluir selecionados</button>@endif
                </div>
                <div class="table-responsive"><table class="table table-sm table-hover"><thead><tr><th style="width:28px"><input type="checkbox" id="bqTodos" title="Marcar os que podem ser excluídos"></th><th>Cliente</th><th>Título</th><th>Nosso número</th><th>Emissão</th><th>Vencimento</th><th class="num">Valor</th><th>Situação</th><th></th></tr></thead><tbody id="bqCorpo"></tbody></table></div>
                <div class="px-3 py-2 text-muted fonte-12" id="bqRodape"></div>
            </div>
        </div>

        {{-- Pendências --}}
        <div class="cbb-pane" id="pane-pendencias" hidden>
            <div class="alert alert-warning py-2 fonte-12">Pendências <b>não alteram o financeiro</b>. Resolva a divergência e escolha: reprocessar, baixar com justificativa ou descartar.</div>
            <div class="cbb-card cbb-tab">
                <div class="cbb-filtro">
                    <select class="form-control sem-chosen" id="pdProv"><option value="">Todos os bancos</option>@foreach ($provedores as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <select class="form-control sem-chosen" id="pdStatus"><option value="aberta">Abertas</option><option value="resolvida">Resolvidas</option><option value="descartada">Descartadas</option><option value="todas">Todas</option></select>
                    <select class="form-control sem-chosen" id="pdTipo"><option value="">Todos os tipos</option>@foreach ($tipos as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input class="form-control" id="pdQ" placeholder="Nosso Número ou motivo">
                    <button class="btn btn-outline-secondary btn-sm" id="pdFiltrar"><i class="fas fa-search"></i> Filtrar</button>
                </div>
                <div class="table-responsive"><table class="table table-sm table-hover"><thead><tr><th>Ocorrência</th><th>Cliente / título</th><th>Nosso número</th><th class="num">Banco</th><th class="num">Financeiro</th><th class="num">Diferença</th><th>Pagamento</th><th></th></tr></thead><tbody id="pdCorpo"></tbody></table></div>
            </div>
        </div>

        {{-- Liquidações --}}
        <div class="cbb-pane" id="pane-liquidacoes" hidden>
            <div class="cbb-kpis tres" id="lqKpis"></div>
            <div class="cbb-card cbb-tab">
                <div class="cbb-filtro">
                    <select class="form-control sem-chosen" id="lqProv"><option value="">Todos os bancos</option>@foreach ($provedores as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input class="form-control" id="lqQ" placeholder="Nosso Número">
                    <select class="form-control sem-chosen" id="lqStatus"><option value="">Todos</option><option value="processado">Baixado</option><option value="pendente">Pendente</option><option value="erro">Com erro</option></select>
                    <button class="btn btn-outline-secondary btn-sm" id="lqFiltrar"><i class="fas fa-search"></i> Filtrar</button>
                </div>
                <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Recebido em</th><th>Pagamento</th><th>Cliente / título</th><th>Nosso número</th><th class="num">Valor</th><th>Origem</th><th>Processamento</th></tr></thead><tbody id="lqCorpo"></tbody></table></div>
            </div>
        </div>


        {{-- Configuração --}}
        <div class="cbb-pane" id="pane-config" hidden>
            <div class="alert alert-info py-2 fonte-12">Configuração desta empresa: contrato, credenciais e webhook são independentes por empresa. <b>Credenciais e certificado são gravados cifrados e nunca voltam para esta tela.</b></div>
            <div class="d-flex mb-2" style="gap:8px"><select class="form-control form-control-sm sem-chosen" id="cfBanco" style="max-width:260px">@foreach ($provedores as $k => $r)<option value="{{ $k }}">{{ $r }}</option>@endforeach</select></div>
            <div id="cfAlerta"></div>
            <div class="d-flex flex-wrap mb-2" style="gap:8px">
                <select class="form-control form-control-sm sem-chosen" id="cfConta" style="max-width:320px"></select>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="cfNova"><i class="fas fa-plus"></i> <span id="cfNovaTxt">Nova conta</span></button>
            </div>
            <form id="cfForm" class="cbb-modal-form" autocomplete="off" @unless ($pode['configurar']) inert @endunless>
                <div class="row">
                    <div class="col-lg-8">
                        <div class="cbb-card"><h6 id="cfTitulo">Conta</h6><div class="corpo"><div class="form-row" id="cfCampos"></div><small class="text-muted" id="cfAjudas"></small></div></div>
                        <div class="cbb-card" id="cfCardUrls" hidden><h6>URLs (configuráveis, sem padrão)</h6><div class="corpo"><div class="form-row" id="cfUrls"></div></div></div>
                        <div class="cbb-card"><h6>Regras financeiras padrão</h6><div class="corpo"><div class="form-row">
                            <div class="form-group col-md-3"><label>Multa %</label><input class="form-control" id="cfMultaP" type="number" step="0.01" min="0" max="99.99"></div>
                            <div class="form-group col-md-3"><label>Juros % ao mês</label><input class="form-control" id="cfJurosP" type="number" step="0.01" min="0" max="99.99"></div>
                            <div class="form-group col-md-6"><label>Banco do cadastro (baixa financeira)</label><select class="form-control sem-chosen" id="cfBancoCod"><option value="">Escolha…</option>@foreach ($bancos as $b)<option value="{{ $b['cod'] }}">{{ $b['nome'] }}</option>@endforeach</select></div>
                        </div></div></div>
                        <div class="cbb-card" id="cfCardOpcoes" hidden><h6>Opções</h6><div class="corpo"><div class="form-row" id="cfOpcoes"></div></div></div>
                    </div>
                    <div class="col-lg-4">
                        <div class="cbb-card"><h6>Credenciais e conectividade</h6><div class="corpo">
                            <div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="cfAtivo"><label class="custom-control-label" for="cfAtivo">Conta ativa</label></div>
                            <div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="cfBaixaAuto"><label class="custom-control-label" for="cfBaixaAuto">Baixa automática após liquidação validada</label></div>
                            <div class="custom-control custom-switch mb-2"><input type="checkbox" class="custom-control-input" id="cfConsulta"><label class="custom-control-label" for="cfConsulta">Consulta agendada (a cada 15 min)</label></div>
                            <div id="cfMtls"></div>
                            <div id="cfCredenciais" hidden><hr><div class="small text-muted mb-2">Deixe em branco para manter o que está gravado</div><div id="cfCred"></div>
                                <div class="small text-muted mb-3" id="cfArqAviso" hidden>O arquivo é enviado ao salvar a conta, fica em pasta privada do servidor e nunca volta para a tela.</div></div>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="cfTestar"><i class="fas fa-plug"></i> Testar autenticação</button>
                        </div></div>
                        <div class="cbb-card" id="cfWebhookCard"><h6>Webhook de liquidações</h6><div class="corpo">
                            <p class="small text-muted mb-2" id="cfWebhookTxt">O aviso só faz o sistema consultar o boleto no banco; a baixa só acontece depois da confirmação.</p>
                            <button type="button" class="btn btn-outline-secondary btn-sm mb-2" id="cfWebhookSegredo"><i class="fas fa-key"></i> Gerar endereço secreto</button>
                        </div></div>
                    </div>
                </div>
                @if ($pode['configurar'])<div class="text-right mb-4"><button type="submit" class="btn btn-primary" id="cfSalvar"><i class="fas fa-save"></i> Salvar conta</button></div>@endif
            </form>
        </div>

        {{-- Auditoria --}}
        <div class="cbb-pane" id="pane-auditoria" hidden>
            <div class="cbb-card cbb-tab">
                <div class="cbb-filtro">
                    <select class="form-control sem-chosen" id="auProv"><option value="">Todos os bancos</option>@foreach ($provedores as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input class="form-control" id="auQ" placeholder="Mensagem, usuário, identificador ou nº do boleto">
                    <select class="form-control sem-chosen" id="auOperacao"><option value="">Todas as operações</option><option value="registro">Registro</option><option value="consulta">Consulta</option><option value="alteracao">Alteração</option><option value="baixa">Cancelamento</option><option value="liquidacao">Liquidação</option><option value="webhook">Webhook</option><option value="teste">Teste</option></select>
                    <select class="form-control sem-chosen" id="auResultado"><option value="">Todos os resultados</option><option value="sucesso">Sucesso</option><option value="erro">Erro</option><option value="pendente">Pendente</option></select>
                    <input class="form-control" type="date" id="auData">
                    <button class="btn btn-outline-secondary btn-sm" id="auFiltrar"><i class="fas fa-search"></i> Filtrar</button>
                </div>
                <div class="table-responsive"><table class="table table-sm table-hover"><thead><tr><th>Data / hora</th><th>Operação</th><th>Boleto</th><th>Usuário / origem</th><th>Resultado</th><th>HTTP</th><th>Mensagem</th><th></th></tr></thead><tbody id="auCorpo"></tbody></table></div>
            </div>
        </div>
    @endunless

    {{-- Gerar boleto --}}
    <div class="modal fade schmitt-managed-modal cbb-modal" id="mGerar" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-barcode"></i> Gerar cobrança bancária</h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body cbb-modal-form">
                <div id="gPasso1">
                    <div class="d-flex mb-2" style="gap:6px"><input class="form-control form-control-sm" id="gBusca" placeholder="Buscar cliente, NF ou duplicata (títulos a receber em aberto, sem boleto)"><button class="btn btn-sm btn-outline-secondary" id="gBuscar"><i class="fas fa-search"></i></button></div>
                    <div class="table-responsive" style="max-height:300px"><table class="table table-sm mb-0"><thead><tr><th>Cliente</th><th>NF / Dpl</th><th>Vencimento</th><th class="text-right">Valor</th></tr></thead><tbody id="gLista"></tbody></table></div>
                </div>
                <div id="gPasso2" hidden>
                    <div class="mb-2"><b id="gTitulo"></b> <a href="#" id="gTrocar" class="small ml-2">trocar título</a> <a href="#" target="_blank" rel="noopener" class="small ml-2 g-cad" hidden><i class="fas fa-external-link-alt"></i> abrir cadastro do cliente</a></div>
                    <div class="alert alert-warning py-2 fonte-12" id="gAvisoCad" hidden><b>Faltam dados no cadastro do cliente:</b> <span id="gFaltas"></span><div class="mt-1">Preencha os campos marcados abaixo (vale só para este boleto) ou <b>corrija na fonte</b>: <a href="#" target="_blank" rel="noopener" class="g-cad"><i class="fas fa-external-link-alt"></i> abrir cadastro do cliente</a>, salve lá e volte aqui em <button type="button" class="btn btn-outline-primary btn-sm py-0" id="gRecarregar"><i class="fas fa-sync-alt"></i> Recarregar do cadastro</button>.</div><div class="mt-1" id="gDocNota" hidden>O CPF/CNPJ só pode ser corrigido no cadastro do cliente.</div></div>
                    <div class="form-row"><div class="form-group col-md-6"><label>Conta bancária</label><select class="form-control sem-chosen" id="gConta"></select></div><div class="col-md-6 pt-4 small text-muted" id="gContaNota"></div></div>
                    <div class="form-row">
                        <div class="form-group col-md-3"><label>Vencimento do boleto</label><input type="date" class="form-control" id="gVenc"></div>
                        <div class="form-group col-md-3"><label>Seu número</label><input class="form-control" id="gSeu" maxlength="25"></div>
                        <div class="form-group col-md-3"><label>Multa %</label><input type="number" step="0.01" class="form-control" id="gMultaP"></div>
                        <div class="form-group col-md-3"><label>Juros % ao mês</label><input type="number" step="0.01" class="form-control" id="gJurosP"></div>
                        <div class="form-group col-md-2"><label>Desconto</label><select class="form-control sem-chosen" id="gDescTipo"><option value="valor">R$</option><option value="percentual">%</option></select></div>
                        <div class="form-group col-md-2"><label>&nbsp;</label><input type="number" step="0.01" min="0" class="form-control" id="gDescVal" placeholder="0,00"></div>
                        <div class="form-group col-md-3"><label>Desconto até</label><input type="date" class="form-control" id="gDescData"></div>
                        <div class="form-group col-md-2"><label>Abatimento R$</label><input type="number" step="0.01" min="0" class="form-control" id="gAbat"></div>
                        <div class="form-group col-md-12"><label>Instrução ao pagador (sem acentos, até 80)</label><input class="form-control" id="gMsg" maxlength="80"></div>
                    </div>
                    <details class="mb-2"><summary class="small font-weight-bold">Endereço do pagador (vale só para este boleto; o cadastro do cliente não é alterado)</summary>
                        <div class="form-row mt-2">
                            <div class="form-group col-md-6"><label>Logradouro</label><input class="form-control" id="gLogr" maxlength="100"></div>
                            <div class="form-group col-md-2"><label>Número</label><input class="form-control" id="gNum" maxlength="10"></div>
                            <div class="form-group col-md-4"><label>Complemento</label><input class="form-control" id="gComp" maxlength="30"></div>
                            <div class="form-group col-md-3"><label>CEP</label><input class="form-control" id="gCep" maxlength="10"></div>
                            <div class="form-group col-md-4"><label>Bairro</label><input class="form-control" id="gBairro" maxlength="50"></div>
                            <div class="form-group col-md-3"><label>Município</label><input class="form-control" id="gMun" maxlength="50"></div>
                            <div class="form-group col-md-2"><label>UF</label><input class="form-control" id="gUf" maxlength="2"></div>
                        </div>
                    </details>
                    <div id="gErros" class="cbb-erros mb-2" hidden></div>
                    <div id="gPrevia" class="cbb-previa" hidden></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-outline-primary" id="gConferir" hidden><i class="fas fa-eye"></i> Conferir</button>
                <button type="button" class="btn btn-primary" id="gRegistrar" hidden><i class="fas fa-paper-plane"></i> Registrar no banco</button></div>
        </div></div>
    </div>

    {{-- Detalhe do boleto --}}
    <div class="modal fade schmitt-managed-modal cbb-modal" id="mBoleto" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-file-invoice-dollar"></i> Boleto <span id="dNosso"></span></h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body" id="dCorpo"></div>
            <div class="modal-footer" id="dRodape"></div>
        </div></div>
    </div>

    {{-- Tratar pendência --}}
    <div class="modal fade schmitt-managed-modal cbb-modal" id="mPend" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-exclamation-triangle"></i> Tratar pendência <span id="pId"></span></h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body cbb-modal-form"><div id="pInfo"></div>
                <div class="form-group mt-2"><label>Justificativa (obrigatória para baixar ou descartar)</label><textarea class="form-control" id="pTexto" rows="2" maxlength="200"></textarea></div>
                <div class="small text-muted">Reprocessar roda as regras de novo (use depois de reabrir o período ou corrigir o vínculo). Baixar usa o valor do financeiro pelo serviço de baixa do sistema. Descartar não baixa nada.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-outline-primary cbb-trata" data-acao="reprocessar">Reprocessar</button>
                <button type="button" class="btn btn-success cbb-trata" data-acao="baixar">Baixar no financeiro</button>
                <button type="button" class="btn btn-outline-danger cbb-trata" data-acao="descartar">Descartar</button></div>
        </div></div>
    </div>

    {{-- Evento da auditoria --}}
    <div class="modal fade schmitt-managed-modal cbb-modal" id="mEvento" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-search"></i> Detalhe do evento <span id="eId"></span></h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body" id="eCorpo"></div>
        </div></div>
    </div>
@endsection

@push('scripts')
<script>
    window.CBB = {
        abaInicial: @json($abaInicial ?? 'resumo'), instalado: @json($instalado), pode: @json($pode), config: {}, hoje: @json(now()->toDateString()),
        url: { cliente: @json(route('clientes.formEditClientes', '__ID__')), dados: @json(url('cobranca/dados')), base: @json(url('cobranca')), elegiveis: @json(route('cobranca.elegiveis')), previa: @json(route('cobranca.previa')),
            registrar: @json(route('cobranca.registrar')), sincronizar: @json(route('cobranca.sincronizar')), configuracao: @json(route('cobranca.configuracao')) },
        encargos: {}, contasItau: [], contasCaixa: [], contasInter: [], provedores: @json($provedores), contasAtivas: @json($contasAtivas)
    };
</script>
<script src="{{ asset('js/qrcode.min.js') }}"></script>
<script src="{{ asset('js/cobranca/ui.js') }}?v={{ @filemtime(public_path('js/cobranca/ui.js')) }}"></script>
<script src="{{ asset('js/cobranca/cobranca_bancaria.js') }}?v={{ @filemtime(public_path('js/cobranca/cobranca_bancaria.js')) }}"></script>
@endpush
