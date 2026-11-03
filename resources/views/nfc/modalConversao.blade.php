{{-- modal localiza und --}}
<div class="modal fade schmitt-managed-modal" id="modalConversao" tabindex="-1" role="dialog" aria-labelledby="modalConversao" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" style="width:600px;" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Conversão</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="form-group col-md-2">
                        Produto:
                        <input type="text" class="form-control" id="conversaoProdutoId" name="conversaoProdutoId" value="" readonly>
                    </div>
                    <div class="form-group col-md-2">
                        Und:
                        <input type="text" class="form-control" id="conversaoundId" name="conversaoundId" value="">
                    </div>
                    <div class="form-group col-md-3">
                        Fator:
                        <input class="form-control" type="number" step="any" id="fator" name="fator" value="1">
                    </div>
                    <div class="form-group col-md-3">
                        Operador:
                        <select class="form-control" id="operador" name="operador" >
                            <option value="*">Multiplicador</option>
                            <option value="/">Divisor</option>
                        </select>
                    </div>
                </div>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-success" id="btnSalvaConversao">Salvar</button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>

            </div>
        </div>
    </div>
</div>
