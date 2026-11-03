{{-- modal localiza produto --}}
<div class="modal fade schmitt-managed-modal" id="modalLocalizaProd" tabindex="-1" role="dialog" aria-labelledby="modalLocalizaProd" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" style="width:1250px;" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Cadastro de produtos</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="form-group col-md-12">
                        Descrição:
                        <input class="form-control" type="text" name="ProDescModal" id="ProDescModal" autocomplete="off">
                        <input class="form-control" type="hidden" name="origemModal" id="origemModal">
                        <input class="form-control" type="hidden" name="keyModal" id="keyModal">

                        <input class="form-control" type="hidden" name="ProdutoId_modal" id="ProdutoId_modal">
                        <input class="form-control" type="hidden" name="codfor" id="codfor">
                        <input class="form-control" type="hidden" name="pro_cod_xml" id="pro_cod_xml">

                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-12">
                        <table class="table table-bordered">
                            <tbody class="returnProduto"></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
            </div>
        </div>
    </div>
</div>
