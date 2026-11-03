{{-- Importacao de XML da NF-e em 4 etapas. Usado em /nfc e /nfc/novo. Nada e gravado aqui: o resultado preenche /nfc/novo. --}}
@php
    $nxContas = \App\Models\conta::orderBy('Conta')->get(['Cod', 'Conta']);
    $nxCas = \App\Models\ca::orderBy('Ca')->get(['Cod', 'Ca']);
    $nxGrupos = \App\Models\proGrupo::orderBy('gru_des')->get();
    $nxUnds = \App\Models\und_medida::orderBy('descricao')->get();
    $nxJs = 'js/nfc/nfc-xml-import.js';
    $nxCss = 'css/nfc/nfc-xml-import.css';
@endphp
<link href="{{ asset($nxCss) }}?v={{ @filemtime(public_path($nxCss)) }}" rel="stylesheet">

<div class="modal fade schmitt-managed-modal" id="modalNfcXml" tabindex="-1" role="dialog" aria-labelledby="nxTitulo" aria-hidden="true" data-backdrop="static" data-keyboard="false">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="nxTitulo"><i class="fa fa-file-code"></i> Importar XML da NF-e</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>

            <ol class="nx-passos">
                <li data-passo="1"><span>1</span> XML</li>
                <li data-passo="2"><span>2</span> Nota e fornecedor</li>
                <li data-passo="3"><span>3</span> Itens e produtos</li>
                <li data-passo="4"><span>4</span> Financeiro</li>
            </ol>

            <div class="modal-body">
                {{-- 1: selecionar e validar --}}
                <div class="nx-pane" data-passo="1">
                    <p class="nx-ajuda">Selecione o XML autorizado da NF-e (arquivo <b>nfeProc</b>, com protocolo). O arquivo original fica arquivado sem alteração.</p>
                    <div class="row">
                        <div class="form-group col-md-8">
                            <input type="file" class="form-control-file" id="nxArquivo" accept=".xml,text/xml,application/xml">
                        </div>
                        <div class="form-group col-md-4">
                            <button type="button" class="btn btn-primary btn-block" id="nxValidar"><i class="fa fa-check-circle"></i> Validar XML</button>
                        </div>
                    </div>
                    <ul class="nx-regras">
                        <li>Somente NF-e modelo 55 com situação <b>autorizada</b> (cStat 100/150).</li>
                        <li>Chave de 44 dígitos com dígito verificador e protocolo conferidos.</li>
                        <li>Destinatário diferente da empresa (nota em nome de obra) gera apenas aviso.</li>
                        <li>Itens + despesas − descontos precisam fechar com o total da NF-e.</li>
                        <li>A mesma chave não pode ser importada duas vezes.</li>
                    </ul>
                    <div id="nxErros" class="nx-erros" style="display:none"></div>
                </div>

                {{-- 2: cabecalho / fornecedor / totais --}}
                <div class="nx-pane" data-passo="2" style="display:none"><div id="nxResumo"></div></div>

                {{-- 3: itens --}}
                <div class="nx-pane" data-passo="3" style="display:none">
                    <p class="nx-ajuda" id="nxAjuda3">Vincule cada item do XML a um produto interno. A conversão leva a quantidade da nota para a unidade de estoque.</p>
                    <div class="nx-cc3" id="nxBoxCa3">
                        <label for="nxCa3">Centro de custo / empreendimento</label>
                        <select id="nxCa3" class="form-control form-control-sm sem-chosen">
                            <option value="">Selecione</option>
                            @foreach ($nxCas as $c)
                                <option value="{{ $c->Cod }}">{{ strtoupper($c->Ca) }}</option>
                            @endforeach
                        </select>
                        <small>Usado para localizar pedidos do mesmo empreendimento. O vínculo com o pedido é sempre escolhido por item.</small>
                    </div>
                    <div class="nx-tabela-rolagem" id="nxTabItens">
                        <table class="table table-sm nx-itens">
                            <thead>
                                <tr>
                                    <th>#</th><th>Item do XML</th><th class="nx-r">Qtd nota</th><th class="nx-r">R$ Item</th>
                                    <th>Produto interno</th><th>Unidade / conversão</th><th>Pedido de compra</th><th>Salvar</th>
                                </tr>
                            </thead>
                            <tbody id="nxItens"></tbody>
                        </table>
                    </div>
                    <input type="hidden" id="nxBaseAtual" value="{{ session('base') }}">
                    <div id="nxCadProd" style="display:none">
                        <h6 class="nx-cp-titulo"><i class="fas fa-box-open"></i> Cadastrar novo produto <small id="nxCpItem"></small></h6>
                        <div class="row">
                            <div class="form-group col-md-4"><label for="nxCpGrupo">Grupo *</label>
                                <select id="nxCpGrupo" class="form-control sem-chosen"><option value="">Selecione</option>@foreach ($nxGrupos as $g)<option value="{{ $g->gru_cod }}">{{ $g->gru_des }}</option>@endforeach</select></div>
                            <div class="form-group col-md-4"><label for="nxCpSub">Subgrupo *</label>
                                <select id="nxCpSub" class="form-control sem-chosen"><option value="">Selecione</option></select></div>
                            <div class="form-group col-md-4"><label for="nxCpUnd">Unidade de estoque *</label>
                                <select id="nxCpUnd" class="form-control sem-chosen"><option value="">Selecione</option>@foreach ($nxUnds as $u)<option value="{{ $u->und }}">{{ $u->descricao }}</option>@endforeach</select></div>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-6"><label for="nxCpDesc">Descrição *</label><input id="nxCpDesc" type="text" maxlength="100" class="form-control" autocomplete="off"></div>
                            <div class="form-group col-md-3"><label for="nxCpTipo">Tipo *</label>
                                <select id="nxCpTipo" class="form-control sem-chosen"><option value="Consumo">Consumo</option><option value="Epi">EPI</option><option value="Servico">Serviço</option><option value="Imobilizado">Imobilizado</option></select></div>
                            <div class="form-group col-md-3"><label for="nxCpMov">Movimenta estoque *</label>
                                <select id="nxCpMov" class="form-control sem-chosen"><option value="Sim">Sim</option><option value="Nao">Não</option></select></div>
                        </div>
                        <div class="text-right">
                            <button type="button" class="btn btn-secondary btn-sm" id="nxCpCancelar">Voltar aos itens</button>
                            <button type="button" class="btn btn-success btn-sm" id="nxCpSalvar"><i class="fa fa-check"></i> Cadastrar e vincular</button>
                        </div>
                    </div>
                </div>

                {{-- 4: financeiro --}}
                <div class="nx-pane" data-passo="4" style="display:none">
                    <div class="row">
                        <div class="form-group col-md-6">
                            <label for="nxConta">Conta padrão (cabeçalho da nota)</label>
                            <select id="nxConta" class="form-control sem-chosen">
                                <option value="">Selecione</option>
                                @foreach ($nxContas as $c)
                                    <option value="{{ $c->Cod }}">{{ strtoupper(trim($c->Conta)) }}</option>
                                @endforeach
                            </select>
                            <small class="nx-dica" id="nxDicaConta"></small>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="nxCa">Centro de custo</label>
                            <select id="nxCa" class="form-control sem-chosen">
                                <option value="">Selecione</option>
                                @foreach ($nxCas as $c)
                                    <option value="{{ $c->Cod }}">{{ strtoupper($c->Ca) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="nx-tabela-rolagem">
                        <table class="table table-sm nx-parcelas">
                            <thead><tr><th>Duplicata</th><th>Vencimento</th><th class="nx-r">Valor</th><th></th></tr></thead>
                            <tbody id="nxParcelas"></tbody>
                        </table>
                    </div>
                    <button type="button" class="btn btn-outline-primary btn-sm" id="nxAddParcela"><i class="fa fa-plus"></i> Parcela</button>
                    <div class="nx-fechamento" id="nxFechamento"></div>
                </div>
            </div>

            <div class="modal-footer">
                <span class="nx-pendencia" id="nxPendencia"></span>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-outline-secondary" id="nxVoltar" style="display:none"><i class="fa fa-arrow-left"></i> Voltar</button>
                <button type="button" class="btn btn-success" id="nxAvancar" style="display:none">Avançar <i class="fa fa-arrow-right"></i></button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script src="{{ asset($nxJs) }}?v={{ @filemtime(public_path($nxJs)) }}"></script>
@endpush
