@extends('layouts.model')
@push('styles')
<style>
    .nfs-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 14px; }
    .nfs-kpi { background: #fff; border: 1px solid #dbe3ea; border-left: 4px solid #3a6ea5; border-radius: 10px; padding: 10px 16px; }
    .nfs-kpi small { display: block; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; color: #708596; }
    .nfs-kpi b { display: block; font-size: 22px; line-height: 1.2; color: #123f60; font-variant-numeric: tabular-nums; }
    .nfs-kpi.verd { border-left-color: #28a745; } .nfs-kpi.amar { border-left-color: #e39a2e; } .nfs-kpi.verm { border-left-color: #dc3545; } .nfs-kpi.cinza { border-left-color: #9aa8b5; }
    .nfs-card { background: #fff; border: 1px solid #dbe3ea; border-radius: 10px; margin-bottom: 14px; overflow: hidden; }
    .nfs-card > h6 { margin: 0; padding: 10px 14px; border-bottom: 1px solid #e1e8ee; font-size: 13px; display: flex; justify-content: space-between; align-items: center; }
    .nfs-filtro { display: flex; flex-wrap: wrap; gap: 8px; padding: 10px 14px; border-bottom: 1px solid #e1e8ee; align-items: center; }
    .nfs-filtro .form-control { height: 32px; font-size: 12px; width: auto; min-width: 140px; }
    .nfs-tab table { margin: 0; font-size: 12px; }
    .nfs-tab thead th { font-size: 10px; text-transform: uppercase; letter-spacing: .4px; color: #52687c; background: #f4f7fa; white-space: nowrap; }
    .nfs-tab td, .nfs-tab th { padding: 8px 10px; vertical-align: middle; }
    .nfs-tab .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .nfs-st { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 10px; font-weight: 700; white-space: nowrap; }
    .nfs-st.azul { background: #eaf2fb; color: #245f9d; } .nfs-st.verd { background: #e8f6ec; color: #1e6b3a; } .nfs-st.amar { background: #fff5df; color: #8a6d1a; }
    .nfs-st.verm { background: #fdecee; color: #b02a37; } .nfs-st.cinza { background: #eef1f4; color: #7b8a97; }
    .nfs-amb { font-size: 9px; font-weight: 700; padding: 1px 6px; border-radius: 4px; background: #fff0e0; color: #c25400; } .nfs-amb.prod { background: #e8f6ec; color: #1e6b3a; }
    .nfs-form label { font-size: 11px; font-weight: 600; color: #3d5368; margin-bottom: 2px; }
    .nfs-form .form-control { font-size: 12px; height: 32px; } .nfs-form textarea.form-control { height: auto; }
    .nfs-form fieldset { border: 1px solid #e1e8ee; border-radius: 8px; padding: 8px 12px 2px; margin-bottom: 12px; } .nfs-form legend { font-size: 11px; font-weight: 700; color: #52687c; width: auto; padding: 0 6px; margin: 0; text-transform: uppercase; }
    .nfs-form fieldset { background: #fbfcfd; } .nfs-form legend i { margin-right: 4px; color: #6b8299; }
    .nfs-hint { font-weight: 400; font-size: 10px; color: #8a9aa8; text-transform: none; }
    .nfs-form .input-group-sm > .form-control { height: 32px; font-size: 12px; } .nfs-form .input-group-text { font-size: 11px; padding: 0 8px; background: #f1f5f9; }
    .nfs-adv { border: 1px dashed #c9d3de; border-radius: 8px; padding: 8px 12px; margin-bottom: 8px; } .nfs-adv summary { cursor: pointer; font-size: 11px; font-weight: 700; color: #52687c; text-transform: uppercase; }
    .nfs-mono { font-family: Consolas, monospace; font-size: 11px !important; }
    .nfs-erros { background: #fdecee; border: 1px solid #f3c2c8; border-radius: 8px; padding: 8px 12px; color: #8f2230; font-size: 12px; }
    .nfs-xml { background: #0f1b2a; color: #cfe3f5; border-radius: 8px; padding: 10px; font-size: 11px; max-height: 300px; overflow: auto; white-space: pre-wrap; word-break: break-all; }
    .nfs-sug { position: absolute; z-index: 1060; left: 0; right: 0; background: #fff; border: 1px solid #c9d3de; border-radius: 6px; box-shadow: 0 8px 22px rgba(22,58,95,.2); max-height: 240px; overflow-y: auto; }
    .nfs-sug div { padding: 7px 12px; font-size: 12px; cursor: pointer; } .nfs-sug div:hover { background: #e3effc; } .nfs-sug small { color: #708596; }
    .modal.schmitt-managed-modal.nfs-modal .modal-content { max-height: calc(100vh - var(--schmitt-topbar-h, 0px) - 64px) !important; display: flex; flex-direction: column; overflow: hidden !important; }
    .modal.schmitt-managed-modal.nfs-modal .modal-header, .modal.schmitt-managed-modal.nfs-modal .modal-footer { flex: 0 0 auto; }
    .modal.schmitt-managed-modal.nfs-modal .modal-body { flex: 1 1 auto; min-height: 0; overflow-y: auto !important; }
    @media (max-width: 992px) { .nfs-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .nfs-kpis-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .nfs-chip { display: inline-block; margin: 1px 4px 1px 0; padding: 1px 8px; border-radius: 10px; font-size: 10px; font-weight: 700; white-space: nowrap; }
    .nfs-chip.erro { background: #fdecee; color: #b02a37; } .nfs-chip.aviso { background: #fff5df; color: #8a6d1a; } .nfs-chip.ok { background: #e8f6ec; color: #1e6b3a; }
    .nfs-antes { background: #f4f7fa; border: 1px dashed #c9d3de; border-radius: 8px; padding: 8px 12px; font-size: 12px; color: #3d5368; word-break: break-word; }
    .nfs-pendbox { border-radius: 8px; padding: 8px 12px; font-size: 12px; margin-bottom: 8px; } .nfs-pendbox.erro { background: #fdecee; border: 1px solid #f3c2c8; color: #8f2230; } .nfs-pendbox.aviso { background: #fff8e6; border: 1px solid #f0dca8; color: #7a5d12; } .nfs-pendbox.ok { background: #e8f6ec; border: 1px solid #bfe3c9; color: #1e6b3a; }
    .fonte-12 { font-size: 12px; }
</style>
@endpush

@section('content')
    <a href="{{ route('nfse.recebidas') }}" class="btn btn-outline-primary btn-sm float-right"><i class="fas fa-file-download"></i> NFS-e recebidas</a>
    <h6 class="mb-1"><i class="fas fa-file-invoice"></i> NFS-e</h6>
    <p class="text-muted fonte-12">Emissão de Nota Fiscal de Serviço eletrônica pelo padrão nacional. Os dados fiscais (código de tributação, alíquota, retenções, IBS/CBS) ficam nos <b>Serviços</b> e na <b>Configuração</b>, editáveis sem mexer no sistema.</p>

    @unless ($instalado)
        <div class="alert alert-warning">A NFS-e ainda não está instalada nesta empresa. Rode a migration e recarregue:
            <br><code>php artisan migrate</code></div>
    @else
        <div id="nfsAvisos"></div>
        <div class="nfs-kpis" id="nfsKpis"></div>

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2" style="gap:8px">
            <ul class="nav nav-pills" id="nfsAbas">
                <li class="nav-item"><a class="nav-link active" data-aba="notas" href="#">Notas</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="servicos" href="#">Serviços</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="config" href="#">Configuração</a></li>
                <li class="nav-item"><a class="nav-link" data-aba="auditoria" href="#"><i class="fas fa-user-check"></i> Auditoria de clientes</a></li>
            </ul>
            <div id="nfsAcoes"></div>
        </div>

        {{-- Notas --}}
        <div class="nfs-pane" id="pane-notas">
            <div class="nfs-card nfs-tab">
                <div class="nfs-filtro">
                    <select class="form-control sem-chosen" id="fStatus"><option value="">Todos os status</option>@foreach ($status as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                    <input class="form-control" id="fBusca" placeholder="Tomador, nº da nota, chave ou DPS">
                    <button class="btn btn-sm btn-outline-secondary" id="fFiltrar"><i class="fas fa-search"></i> Filtrar</button>
                </div>
                <div class="table-responsive"><table class="table table-sm"><thead><tr><th>DPS</th><th>Tomador</th><th>Serviço</th><th>Competência</th><th class="num">Valor</th><th>Nº NFS-e</th><th>Ambiente</th><th>Status</th><th></th></tr></thead><tbody id="nfsNotas"></tbody></table></div>
            </div>
        </div>

        {{-- Serviços --}}
        <div class="nfs-pane" id="pane-servicos" hidden>
            <div class="nfs-card nfs-tab">
                <h6>Catálogo de serviços <button class="btn btn-primary btn-sm" id="btnNovoServico"><i class="fas fa-plus"></i> Novo serviço</button></h6>
                <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Código</th><th>Descrição</th><th>cTribNac</th><th class="num">ISS %</th><th>Retenção ISS</th><th>Retenções federais</th><th>IBS/CBS</th><th>Status</th><th></th></tr></thead><tbody id="nfsServicos"></tbody></table></div>
            </div>
        </div>

        {{-- Configuração --}}
        <div class="nfs-pane" id="pane-config" hidden>
            <div class="nfs-card nfs-tab">
                <h6>Prestador, ambiente e numeração <button class="btn btn-primary btn-sm" id="btnNovaConfig"><i class="fas fa-plus"></i> Nova configuração</button></h6>
                <div class="table-responsive"><table class="table table-sm"><thead><tr><th>CNPJ</th><th>Razão social</th><th>Município</th><th>Ambiente</th><th>Série</th><th class="num">Próximo nº</th><th>Status</th><th></th></tr></thead><tbody id="nfsConfigs"></tbody></table></div>
            </div>
        </div>

        {{-- Auditoria do cadastro de clientes --}}
        <div class="nfs-pane" id="pane-auditoria" hidden>
            <div class="nfs-kpis nfs-kpis-4" id="auKpis"></div>
            <div class="nfs-card nfs-tab">
                <h6>Cadastro de clientes para a NFS-e <small class="text-muted font-weight-normal">O endereço do tomador sai na nota só quando está completo e com o município no IBGE.</small></h6>
                <div class="nfs-filtro">
                    <input class="form-control" id="auBusca" placeholder="Nome ou CPF/CNPJ">
                    <select class="form-control sem-chosen" id="auSituacao"><option value="pendente">Com pendências</option><option value="erro">Só com erro (impede emitir)</option><option value="aviso">Só com aviso</option><option value="ok">Sem pendências</option><option value="">Todos</option></select>
                    <select class="form-control sem-chosen" id="auPendencia"><option value="">Qualquer pendência</option></select>
                    <select class="form-control sem-chosen" id="auEscopo"><option value="clientes">Só clientes</option><option value="todos">Clientes e fornecedores</option></select>
                    <button class="btn btn-sm btn-outline-secondary" id="auFiltrar"><i class="fas fa-search"></i> Filtrar</button>
                </div>
                <div class="table-responsive"><table class="table table-sm"><thead><tr><th>Cliente</th><th>CPF/CNPJ</th><th>Município</th><th>Pendências</th><th></th></tr></thead><tbody id="auLista"></tbody></table></div>
                <div class="d-flex justify-content-between align-items-center p-2 border-top fonte-12"><span id="auResumo" class="text-muted"></span><span><button class="btn btn-sm btn-outline-secondary" id="auAnt">&laquo; Anterior</button> <span id="auPag" class="mx-2"></span> <button class="btn btn-sm btn-outline-secondary" id="auProx">Próxima &raquo;</button></span></div>
            </div>
        </div>
    @endunless

    {{-- Nova nota --}}
    <div class="modal fade schmitt-managed-modal nfs-modal" id="mNota" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-file-invoice"></i> Nova NFS-e</h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body nfs-form">
                <fieldset><legend>Serviço</legend>
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Configuração do prestador</label><select class="form-control sem-chosen" id="nConfig"></select></div>
                        <div class="form-group col-md-6"><label>Serviço</label><select class="form-control sem-chosen" id="nServico"></select></div>
                        <div class="form-group col-md-4"><label>Competência</label><input type="date" class="form-control" id="nCompet"></div>
                        <div class="form-group col-md-4"><label>Valor do serviço (R$)</label><input type="number" step="0.01" min="0.01" class="form-control" id="nValor"></div>
                        <div class="form-group col-md-4 pt-4 small text-muted" id="nServInfo"></div>
                    </div>
                </fieldset>
                <fieldset><legend>Tomador</legend>
                    <div class="form-group position-relative"><label>Buscar no cadastro de clientes</label><input class="form-control" id="nBusca" autocomplete="off" placeholder="Nome ou CPF/CNPJ (opcional: dá para preencher à mão)"><div class="nfs-sug" id="nSug" hidden></div></div>
                    <div id="nPend" hidden></div>
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>CPF/CNPJ *</label><input class="form-control" id="nDoc"></div>
                        <div class="form-group col-md-8"><label>Nome / razão social *</label><input class="form-control" id="nNome" maxlength="150"></div>
                        <div class="form-group col-md-6"><label>E-mail</label><input type="email" class="form-control" id="nEmail"></div>
                        <div class="form-group col-md-6"><label>Telefone</label><input class="form-control" id="nFone"></div>
                    </div>
                    <p class="small text-muted mb-1">Endereço (opcional): só entra na nota quando logradouro, bairro, CEP e código IBGE do município estão preenchidos.</p>
                    <div class="form-row">
                        <div class="form-group col-md-6"><label>Logradouro</label><input class="form-control" id="nLogr" autocomplete="off"></div>
                        <div class="form-group col-md-2"><label>Número</label><input class="form-control" id="nNro" autocomplete="off"></div>
                        <div class="form-group col-md-4"><label>Complemento</label><input class="form-control" id="nCpl" autocomplete="off"></div>
                        <div class="form-group col-md-4"><label>Bairro</label><input class="form-control" id="nBairro" autocomplete="off"></div>
                        <div class="form-group col-md-4"><label>CEP</label><input class="form-control" id="nCep" autocomplete="off"></div>
                        <div class="form-group col-md-4"><label>Município <span class="nfs-hint">código IBGE (7 dígitos)</span></label><input class="form-control" id="nMun" maxlength="7" autocomplete="off"><small class="text-muted" id="nMunNome"></small></div>
                    </div>
                </fieldset>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button><button type="button" class="btn btn-primary" id="nSalvar"><i class="fas fa-save"></i> Criar rascunho</button></div>
        </div></div>
    </div>

    {{-- Corrigir cadastro do cliente (grava no cadastro de clientes) --}}
    <div class="modal fade schmitt-managed-modal nfs-modal" id="mCorrigir" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-user-edit"></i> Corrigir cadastro do cliente <small class="text-muted ml-2" id="kTitulo"></small></h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body nfs-form">
                <input type="hidden" id="kCod">
                <div id="kPend" class="mb-2"></div>
                <div class="nfs-antes mb-3"><b>Como está no cadastro hoje:</b> <span id="kAntes"></span></div>
                <fieldset><legend><i class="fas fa-id-card"></i> Identificação e contato</legend>
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>CPF/CNPJ</label><input class="form-control" id="kDoc" autocomplete="off"></div>
                        <div class="form-group col-md-5"><label>E-mail</label><input type="email" class="form-control" id="kEmail" autocomplete="off"></div>
                        <div class="form-group col-md-3"><label>Telefone</label><input class="form-control" id="kFone" autocomplete="off"></div>
                    </div>
                </fieldset>
                <fieldset><legend><i class="fas fa-map-marker-alt"></i> Endereço <span class="nfs-hint">precisa estar completo para sair na nota</span></legend>
                    <div class="form-row">
                        <div class="form-group col-md-3"><label>CEP</label><div class="input-group input-group-sm"><input class="form-control" id="kCep" maxlength="9" autocomplete="off" inputmode="numeric"><div class="input-group-append"><button class="btn btn-outline-secondary" type="button" id="kBuscaCep" title="Preenche logradouro, bairro e município pelo CEP (consulta o ViaCEP)"><i class="fas fa-search"></i></button></div></div></div>
                        <div class="form-group col-md-6"><label>Logradouro</label><input class="form-control" id="kLogr" autocomplete="off"></div>
                        <div class="form-group col-md-3"><label>Número</label><input class="form-control" id="kNro" autocomplete="off" placeholder="ou S/N"></div>
                        <div class="form-group col-md-4"><label>Complemento</label><input class="form-control" id="kCpl" autocomplete="off"></div>
                        <div class="form-group col-md-4"><label>Bairro</label><input class="form-control" id="kBairro" autocomplete="off"></div>
                        <div class="form-group col-md-4 position-relative"><label>Município <span class="nfs-hint">digite e escolha</span></label><input class="form-control" id="kMun" autocomplete="off" placeholder="ex.: Rio do Sul"><input type="hidden" id="kMunCod"><div class="nfs-sug" id="kMunSug" hidden></div><small class="text-muted" id="kMunInfo"></small></div>
                    </div>
                </fieldset>
                <div class="small text-muted">A correção é gravada no <b>cadastro de clientes</b> (vale para todo o sistema) e fica registrada com o valor anterior.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button><button type="button" class="btn btn-primary" id="kSalvar"><i class="fas fa-save"></i> Salvar correção</button></div>
        </div></div>
    </div>

    {{-- Serviço --}}
    <div class="modal fade schmitt-managed-modal nfs-modal" id="mServico" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-list"></i> Serviço <small class="text-muted ml-2">Item do catálogo usado na emissão da nota</small></h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body nfs-form">
                <input type="hidden" id="sId">
                <fieldset><legend><i class="fas fa-id-card"></i> Identificação</legend>
                    <div class="form-row">
                        <div class="form-group col-lg-5 col-md-12"><label>Configuração do prestador *</label><select class="form-control sem-chosen" id="sConfig"></select></div>
                        <div class="form-group col-lg-2 col-md-4"><label>Código interno *</label><input class="form-control" id="sCodigo" maxlength="30"></div>
                        <div class="form-group col-lg-5 col-md-8"><label>Descrição *</label><input class="form-control" id="sDescricao" maxlength="150" placeholder="Nome do serviço no catálogo"></div>
                        <div class="form-group col-lg-3 col-md-4"><label>cTribNac * <span class="nfs-hint">6 dígitos</span></label><input class="form-control" id="sTribNac" maxlength="6" inputmode="numeric" placeholder="ex.: 170101"></div>
                        <div class="form-group col-lg-3 col-md-4"><label>cTribMun <span class="nfs-hint">3 dígitos</span></label><input class="form-control" id="sTribMun" maxlength="3" inputmode="numeric"></div>
                        <div class="form-group col-lg-3 col-md-4"><label>NBS <span class="nfs-hint">9 dígitos</span></label><input class="form-control" id="sNbs" maxlength="9" inputmode="numeric"></div>
                        <div class="form-group col-lg-3 col-md-4"><label>Situação</label><select class="form-control sem-chosen" id="sAtivo"><option value="1">Ativo</option><option value="0">Inativo</option></select></div>
                        <div class="form-group col-md-12"><label>Texto do serviço na nota * <span class="nfs-hint">até 2000 caracteres</span></label><textarea class="form-control" rows="3" id="sTexto" maxlength="2000" placeholder="Descrição que sai impressa na NFS-e"></textarea></div>
                    </div>
                </fieldset>
                <div class="row">
                    <div class="col-lg-5">
                        <fieldset><legend><i class="fas fa-city"></i> ISS</legend>
                            <div class="form-row">
                                <div class="form-group col-md-12"><label>Tributação do ISSQN</label><select class="form-control sem-chosen" id="sTrib"><option value="1">1 - Operação tributável</option><option value="2">2 - Imunidade</option><option value="3">3 - Exportação</option><option value="4">4 - Não incidência</option></select></div>
                                <div class="form-group col-md-8"><label>Retenção do ISS</label><select class="form-control sem-chosen" id="sRet"><option value="1">1 - Não retido</option><option value="2">2 - Retido pelo tomador</option><option value="3">3 - Retido pelo intermediário</option></select></div>
                                <div class="form-group col-md-4"><label>Alíquota</label><div class="input-group input-group-sm"><input type="number" min="0" max="9.99" step="0.01" class="form-control" id="sAliq"><div class="input-group-append"><span class="input-group-text">%</span></div></div></div>
                            </div>
                        </fieldset>
                    </div>
                    <div class="col-lg-7">
                        <fieldset><legend><i class="fas fa-landmark"></i> Tributos federais <span class="nfs-hint">% sobre o valor do serviço</span></legend>
                            <div class="form-row">
                                <div class="form-group col-md-4"><label>CST PIS/COFINS</label><input class="form-control" id="sCst" maxlength="2" placeholder="ex.: 01"></div>
                                <div class="form-group col-md-4"><label>PIS</label><div class="input-group input-group-sm"><input type="number" step="0.01" class="form-control" id="sPis"><div class="input-group-append"><span class="input-group-text">%</span></div></div></div>
                                <div class="form-group col-md-4"><label>COFINS</label><div class="input-group input-group-sm"><input type="number" step="0.01" class="form-control" id="sCofins"><div class="input-group-append"><span class="input-group-text">%</span></div></div></div>
                                <div class="form-group col-md-6"><label>Retenção PIS/COFINS</label><select class="form-control sem-chosen" id="sPcRet"><option value="">Não informa</option><option value="1">1 - Retido</option><option value="2">2 - Não retido</option></select></div>
                                <div class="form-group col-md-6"><label>Retenção IRRF</label><div class="input-group input-group-sm"><input type="number" step="0.0001" class="form-control" id="sIrrf"><div class="input-group-append"><span class="input-group-text">%</span></div></div></div>
                                <div class="form-group col-md-6"><label>Retenção CSLL</label><div class="input-group input-group-sm"><input type="number" step="0.0001" class="form-control" id="sCsll"><div class="input-group-append"><span class="input-group-text">%</span></div></div></div>
                                <div class="form-group col-md-6"><label>Retenção CP</label><div class="input-group input-group-sm"><input type="number" step="0.0001" class="form-control" id="sCp"><div class="input-group-append"><span class="input-group-text">%</span></div></div></div>
                            </div>
                            <div class="nfs-hint" style="margin:-4px 0 8px">Deixe o CST em branco para não informar PIS/COFINS na nota.</div>
                        </fieldset>
                    </div>
                </div>
                <details class="nfs-adv" id="sIbsBox"><summary><i class="fas fa-code"></i> IBS/CBS <span class="nfs-hint">avançado: JSON do grupo IBSCBS; vazio usa o padrão da configuração</span></summary>
                    <div class="form-group mt-2"><textarea class="form-control nfs-mono" rows="5" id="sIbs" spellcheck="false" placeholder='Exemplo (produção restrita, leiaute de 24/11/2026; os códigos são só ilustrativos): {"cIndOp":"000000","valores":{"trib":{"CST":"000","cClassTrib":"000001"}}}'></textarea></div>
                </details>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button><button type="button" class="btn btn-primary" id="sSalvar"><i class="fas fa-save"></i> Salvar</button></div>
        </div></div>
    </div>

    {{-- Configuração --}}
    <div class="modal fade schmitt-managed-modal nfs-modal" id="mConfig" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-cog"></i> Configuração do prestador</h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body nfs-form">
                <input type="hidden" id="cId">
                <fieldset><legend>Prestador</legend>
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>CNPJ *</label><input class="form-control" id="cCnpj"></div>
                        <div class="form-group col-md-5"><label>Razão social</label><input class="form-control" id="cRazao" maxlength="150"></div>
                        <div class="form-group col-md-3"><label>Inscrição municipal</label><input class="form-control" id="cIm" maxlength="30"></div>
                        <div class="form-group col-md-4"><label>Município (IBGE) *</label><input class="form-control" id="cMun" maxlength="7"></div>
                        <div class="form-group col-md-4"><label>Situação no Simples *</label><select class="form-control sem-chosen" id="cSimp"><option value="1">1 - Não optante</option><option value="2">2 - MEI</option><option value="3">3 - ME/EPP</option></select></div>
                        <div class="form-group col-md-4"><label>Regime especial *</label><select class="form-control sem-chosen" id="cReg"><option value="0">0 - Nenhum</option><option value="1">1 - Ato cooperado</option><option value="2">2 - Estimativa</option><option value="3">3 - Microempresa municipal</option><option value="4">4 - Notário/Registrador</option><option value="5">5 - Profissional autônomo</option><option value="6">6 - Sociedade de profissionais</option><option value="9">9 - Outros</option></select></div>
                    </div>
                </fieldset>
                <fieldset><legend>Ambiente e numeração da DPS</legend>
                    <div class="form-row">
                        <div class="form-group col-md-4"><label>Ambiente *</label><select class="form-control sem-chosen" id="cAmb">@foreach ($ambientes as $k => $v)<option value="{{ $k }}">{{ $k }} - {{ $v }}</option>@endforeach</select></div>
                        <div class="form-group col-md-4"><label>Série *</label><input class="form-control" id="cSerie" maxlength="5"></div>
                        <div class="form-group col-md-4"><label>Próximo nº da DPS</label><input type="number" min="1" class="form-control" id="cProx"></div>
                        <div class="col-12 small text-muted mb-2">Depois de emitir a primeira nota o número só pode avançar (voltar geraria Id de DPS repetido); antes disso pode ser reiniciado. Em <b>Produção</b>, as notas têm efeito fiscal real.</div>
                        <div class="form-group col-md-8" id="cProdBox" style="display:none"><label>Emissão em produção</label><select class="form-control sem-chosen" id="cProdLib"><option value="0">Bloqueada (só consulta e teste de conexão)</option><option value="1">Liberada (emite e cancela notas de verdade)</option></select></div>
                        <div class="form-group col-md-4"><label>Ativa</label><select class="form-control sem-chosen" id="cAtivo"><option value="1">Sim</option><option value="0">Não</option></select></div>
                    </div>
                </fieldset>
                <fieldset><legend>Padrões da nota</legend>
                    <div class="form-group"><label>Informações complementares (saem em todas as notas)</label><textarea class="form-control" rows="2" id="cInfo" maxlength="2000"></textarea></div>
                    <div class="form-group"><label>IBS/CBS padrão (JSON do grupo IBSCBS; usado quando o serviço não tem o seu)</label><textarea class="form-control" rows="3" id="cIbs"></textarea></div>
                </fieldset>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button><button type="button" class="btn btn-primary" id="cSalvar"><i class="fas fa-save"></i> Salvar</button></div>
        </div></div>
    </div>

    {{-- Detalhe / prévia --}}
    <div class="modal fade schmitt-managed-modal nfs-modal" id="mDetalhe" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-search"></i> NFS-e <span id="dTitulo"></span></h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body" id="dCorpo"></div>
        </div></div>
    </div>

    {{-- Cancelar --}}
    <div class="modal fade schmitt-managed-modal nfs-modal" id="mCancelar" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog" role="document"><div class="modal-content">
            <div class="modal-header"><h6 class="modal-title"><i class="fas fa-ban"></i> Cancelar NFS-e</h6><button type="button" class="close" data-dismiss="modal">&times;</button></div>
            <div class="modal-body nfs-form">
                <input type="hidden" id="xId">
                <div class="form-group"><label>Motivo</label><select class="form-control sem-chosen" id="xCod"><option value="1">1 - Erro na emissão</option><option value="2">2 - Serviço não prestado</option><option value="9">9 - Outros</option></select></div>
                <div class="form-group"><label>Justificativa (15 a 255 caracteres) *</label><textarea class="form-control" rows="3" id="xMotivo" maxlength="255"></textarea></div>
                <div class="alert alert-warning py-2 fonte-12 mb-0">O cancelamento é registrado na Sefin Nacional e não pode ser desfeito.</div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Voltar</button><button type="button" class="btn btn-danger" id="xConfirmar"><i class="fas fa-ban"></i> Cancelar NFS-e</button></div>
        </div></div>
    </div>
@endsection

@push('scripts')
<script>
    window.NFS = {
        instalado: @json($instalado), padroes: @json($padroes), empresa: @json($empresa), ambientes: @json($ambientes), hoje: @json(now()->toDateString()),
        url: { dados: @json(url('nfse/dados')), base: @json(url('nfse')), clientes: @json(route('nfse.clientes')), notas: @json(route('nfse.notas.criar')),
            configuracao: @json(route('nfse.configuracao.salvar')), servicos: @json(route('nfse.servicos.salvar')), certificado: @json(url('nfc')) }
    };
</script>
<script src="{{ asset('js/cobranca/ui.js') }}?v={{ @filemtime(public_path('js/cobranca/ui.js')) }}"></script>
<script src="{{ asset('js/nfse/nfse.js') }}?v={{ @filemtime(public_path('js/nfse/nfse.js')) }}"></script>
@endpush
