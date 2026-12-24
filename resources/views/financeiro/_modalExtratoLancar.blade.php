{{-- Importar extrato (OFX/PDF) na tela Saldo Bancário. Rotas extrato.analisar / extrato.conciliar / extrato.lancar. --}}
<style>
    /* A lista de resultados dos selects com busca (Chosen) abre por cima do rodapé, sem ser cortada pelo corpo do modal. */
    #modalExtratoLancar .modal-content,
    #modalExtratoLancar .modal-body { overflow: visible !important; max-height: none !important; }
    #modalExtratoLancar .modal-footer { position: relative; z-index: 0; }
    #modalExtratoLancar .chosen-container .chosen-drop { z-index: 1060; }
    #modalExtratoLancar .chosen-container .chosen-results { max-height: 260px; }
    #modalExtratoLancar .ml-resumo { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border: 1px solid #d4dee5; border-left: 4px solid #6c757d; border-radius: 8px; background: #f7fafc; margin-bottom: 16px; }
    #modalExtratoLancar .ml-resumo.entrada { border-left-color: #28a745; }
    #modalExtratoLancar .ml-resumo.saida { border-left-color: #dc3545; }
    #modalExtratoLancar .ml-desc { font-weight: 600; font-size: 13px; line-height: 1.3; word-break: break-word; }
    #modalExtratoLancar .ml-meta { font-size: 11px; color: #708596; margin-top: 2px; }
    #modalExtratoLancar .ml-valor { font-size: 20px; font-weight: 700; white-space: nowrap; text-align: right; }
    #modalExtratoLancar .ml-valor.entrada { color: #218838; }
    #modalExtratoLancar .ml-valor.saida { color: #c82333; }
    #modalExtratoLancar .ml-valor small { display: block; font-size: 10px; font-weight: 600; letter-spacing: .5px; text-transform: uppercase; }
    #modalExtratoLancar .form-group { margin-bottom: 12px; }
    #modalExtratoLancar .form-group > label { font-size: 12px; font-weight: 600; margin-bottom: 4px; }
    #modalExtratoLancar .ml-dica { font-size: 11px; color: #708596; background: #f7fafc; border-radius: 6px; padding: 8px 10px; margin: 4px 0 0; }
</style>
<div class="modal fade schmitt-managed-modal" id="modalExtratoLancar" tabindex="-1" role="dialog" aria-labelledby="modalExtratoLancarTitulo" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog" role="document" style="width:760px; max-width:100%">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalExtratoLancarTitulo"><i class="fas fa-plus-circle"></i> Lançar no sistema</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="ml-resumo" id="meLancarTitulo">
                    <div><div class="ml-desc" id="mlResumoDesc"></div><div class="ml-meta" id="mlResumoMeta"></div></div>
                    <div class="ml-valor" id="mlResumoValor"></div>
                </div>

                <div class="form-row">
                    <div class="form-group col-md-6">
                        <label for="mlDesp">Conta*</label>
                        <select id="mlDesp">
                            <option value="">Selecione</option>
                            @foreach ($conta as $item)
                                <option value="{{ $item->Cod }}" data-credito="{{ (int) $item->Credito !== 0 ? 1 : 0 }}" data-debito="{{ (int) $item->Debito !== 0 ? 1 : 0 }}">{{ $item->Cod }} - {{ trim($item->Conta) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-6">
                        <label for="mlCodCa">Centro de custo*</label>
                        <select id="mlCodCa">
                            <option value="">Selecione</option>
                            @foreach ($Ca as $item)
                                <option value="{{ $item->Cod }}">{{ $item->Cod }} - {{ trim($item->Ca) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-8">
                        <label for="mlFornecedor">Pessoa*</label>
                        <select id="mlFornecedor">
                            <option value="">Selecione</option>
                            @foreach ($cli as $item)
                                <option value="{{ $item->Cod }}">{{ trim($item->Razao) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label for="mlCodSerie">Série*</label>
                        <select id="mlCodSerie">
                            <option value="">Selecione</option>
                            @foreach ($serie as $item)
                                <option value="{{ $item->Cod }}">{{ trim($item->Serie) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group col-md-12" id="mlObsBox">
                        <label for="mlObs">Observação</label>
                        <input type="text" class="form-control" id="mlObs" maxlength="200" placeholder="Descrição do extrato">
                    </div>
                </div>

                <div class="ml-dica">
                    <span class="fas fa-info-circle"></span>
                    Entra como lançamento já baixado neste banco e conciliado na data do extrato.
                    <span id="mlDicaVarias">Com várias linhas, todas recebem a mesma conta, centro, pessoa e série, e a observação de cada uma é a descrição do extrato.</span>
                    Os campos ficam guardados para a próxima vez.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" id="mlSalvar" class="btn btn-success salvar"><span class="fas fa-save"></span> Lançar e conciliar</button>
                <button type="button" id="mlCancelar" class="btn btn-danger sair" data-dismiss="modal"><span class="fa fa-door-open"></span> Cancelar</button>
            </div>
        </div>
    </div>
</div>
