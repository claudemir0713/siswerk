<!-- Modal -->
<div class="modal fade" id="modalImagem" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md" role="document">
        <div class="modal-content">
            <div class="panel panel-primary">
                <div class="panel-heading bg-primary text-white">
                    <div class="">
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                        <h4 class="modal-title" id="ModalInsercaoLabel">Carregar imagem:</h4>
                    </div>
                </div>
            </div>
            <div class="modal-body">
                <form id="formUploadImagem">
                    <input type="hidden" name="mdficha_id" id="mdficha_id" value="">
                    <div class="mb-3">
                        <label for="arquivoImagem" class="btn btn-outline-info btn-sm">
                            <span class="fas fa-camera"></span>
                            Selecione a imagem
                        </label>
                        <input type="file" id="arquivoImagem" name="imagem" accept="image/*">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Preview</label>
                        <div class="border rounded p-2 text-center">
                        <img id="previewImagem" src="" alt="Preview" style="max-width:100%; display:none;">
                        </div>
                    </div>

                    {{-- <div class="mb-3">
                        <label for="tituloImagem" class="form-label">Título (opcional)</label>
                        <input type="text" class="form-control" id="tituloImagem" name="titulo" maxlength="100">
                    </div> --}}

                    <div class="progress mb-3" style="height:8px; display:none;">
                        <div class="progress-bar" role="progressbar" style="width:0%"></div>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <div class="form-group col-md-4">
                    <button type="button" class="btn  btn-sm btn-danger btn-block" id="" data-dismiss="modal">
                        <i class="fa fa-times"></i>  Sair
                    </button>
                </div>
                <div class="form-group col-md-4">
                    <button type="button" class="btn btn-sm btn-success btn-block" id="btnSalvarImagem">
                        <span class="fas fa-upload"></span>
                        Salvar
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
