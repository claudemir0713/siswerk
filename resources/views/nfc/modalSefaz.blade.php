{{-- Certificado digital A1 e documentos recebidos da SEFAZ (/nfc). Regra no servidor: SefazDistribuicaoService. --}}
@php
    $sfJs = 'js/nfc/nfc-sefaz.js';
    $sfCss = 'css/nfc/nfc-sefaz.css';
@endphp
<link href="{{ asset($sfCss) }}?v={{ @filemtime(public_path($sfCss)) }}" rel="stylesheet">

{{-- ============ certificado ============ --}}
<div class="modal fade schmitt-managed-modal" id="modalNfcCert" tabindex="-1" role="dialog" aria-labelledby="cxTitulo" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cxTitulo"><i class="fas fa-lock"></i> Certificado digital A1</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div id="cxStatus" class="sf-status"></div>
                <form id="cxForm" autocomplete="off" novalidate>
                    <div class="sf-grid">
                        <div class="sf-f sf-full">
                            <label for="cxArquivo">Arquivo do certificado (.pfx / .p12)</label>
                            <input type="file" id="cxArquivo" class="form-control-file" accept=".pfx,.p12">
                        </div>
                        <div class="sf-f">
                            <label for="cxSenha">Senha do certificado</label>
                            <input type="password" id="cxSenha" class="form-control" autocomplete="new-password" placeholder="Informe a senha">
                        </div>
                        <div class="sf-f">
                            <label for="cxAmbiente">Ambiente</label>
                            <select id="cxAmbiente" class="form-control sem-chosen">
                                <option value="1">Produção</option>
                                <option value="2">Homologação</option>
                            </select>
                        </div>
                    </div>
                    <p class="sf-nota"><i class="fas fa-shield-alt"></i> O arquivo fica fora da pasta pública e a senha é gravada criptografada. O CNPJ do certificado precisa ser o da empresa desta base.</p>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger mr-auto" id="cxRemover" style="display:none"><i class="fas fa-trash"></i> Remover certificado</button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-success" id="cxSalvar"><i class="fas fa-check"></i> Validar e salvar</button>
            </div>
        </div>
    </div>
</div>

{{-- ============ busca na SEFAZ ============ --}}
<div class="modal fade schmitt-managed-modal" id="modalNfcSefaz" tabindex="-1" role="dialog" aria-labelledby="sfTitulo" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="sfTitulo"><i class="fas fa-sync-alt"></i> Documentos recebidos da SEFAZ</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="sf-barra">
                    <div id="sfStatus" class="sf-status"></div>
                    <div class="sf-acoes">
                        <button type="button" class="btn btn-primary" id="sfConsultar"><i class="fas fa-cloud-download-alt"></i> Consultar SEFAZ</button>
                    </div>
                </div>

                <div class="sf-filtros">
                    <div class="sf-f sf-busca"><label for="sfBusca">Buscar</label><input type="search" id="sfBusca" class="form-control form-control-sm" placeholder="Emitente, CNPJ, nº da NF ou chave" autocomplete="off"></div>
                    <div class="sf-f"><label for="sfDe">Emissão de</label><input type="date" id="sfDe" class="form-control form-control-sm"></div>
                    <div class="sf-f"><label for="sfAte">até</label><input type="date" id="sfAte" class="form-control form-control-sm"></div>
                    <div class="sf-f sf-btns">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="sfOcultar" data-ocultar="1" title="Alterna entre ocultar e mostrar as notas já importadas"><i class="far fa-check-square"></i> Ocultando já importadas</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="sfLimpar" title="Limpar filtros"><i class="fas fa-eraser"></i></button>
                    </div>
                </div>

                <div class="sf-lote" id="sfLote" style="display:none">
                    <span id="sfSelInfo"></span>
                    <a href="#" id="sfSelFiltro" style="display:none"></a>
                    <button type="button" class="btn btn-link btn-sm" id="sfSelLimpar">Limpar seleção</button>
                    <button type="button" class="btn btn-primary btn-sm ml-auto" id="sfCienciaLote"><i class="fas fa-eye"></i> Registrar ciência nas selecionadas</button>
                </div>

                <div class="sf-rolagem">
                    <table class="table table-sm sf-tabela">
                        <thead><tr><th class="sf-chk"><input type="checkbox" id="sfSelPagina" title="Selecionar os resumos desta página"></th><th>Emissão</th><th>Emitente</th><th>NF / chave</th><th class="r">Valor</th><th>Situação</th><th class="sf-acao">Ação</th></tr></thead>
                        <tbody id="sfDocs"></tbody>
                    </table>
                </div>
                <div class="sf-pager" id="sfPager"></div>
                <p class="sf-nota">Resumo = a SEFAZ só entregou o cabeçalho. Registre a <b>ciência da operação</b> (uma a uma ou nas selecionadas) para receber o XML completo na próxima consulta; depois use <b>Importar</b> (mesmas validações do upload manual).</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button></div>
        </div>
    </div>
</div>

@push('scripts')
    <script src="{{ asset($sfJs) }}?v={{ @filemtime(public_path($sfJs)) }}"></script>
@endpush
