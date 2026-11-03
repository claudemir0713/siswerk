<div class="modal fade schmitt-managed-modal" id="modalProd" tabindex="-1" role="dialog" aria-labelledby="modalProd" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Cadastro de produtos</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="form-group col-md-4">
                        Grupo:
                        <select class="form-control" name="grupo" id="grupo">
                            <option value="">Selecione</option>
                            @foreach ($proGrupo as $item )
                                <option value="{{$item->gru_cod}}">{{$item->gru_des}}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        Sub-Grupo:
                        <select class="form-control SubGrupo" name="SubGrupo" id="SubGrupo">
                            <option value="">Selecione</option>
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="form-group col-md-5">
                        Descrição:
                        <input class="form-control" type="text" name="descricaoModalCadastro" id="descricaoModalCadastro">
                        <input class="form-control" type="hidden" name="KeyModalCadastro" id="KeyModalCadastro">

                    </div>
                    <div class="form-group col-md-3">
                        Und:
                        <select id="undModal">
                            @foreach ($und_medida as $x)
                                <option value="{{$x->und}}">{{$x->descricao}}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        Tipo:
                        <select id="tipoModal">
                            <option value="">Selecione</option>
                            <option value="Consumo">Consumo</option>
                            <option value="Epi">Epi</option>
                            <option value="Servico">Servico</option>
                            <option value="Imobilizado">Imobilizado</option>
                            <option value="Acabado">Acabado</option>
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        Movi.Estoque:
                        <select id="mov_estoqueModal">
                            <option value="S">Sim</option>
                            <option value="N">Não</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-success" id="btnSalvaProduto">Salvar</button>
            </div>
        </div>
    </div>
</div>
