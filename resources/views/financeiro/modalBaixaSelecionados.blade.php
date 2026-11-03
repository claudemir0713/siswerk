{{-- modal localiza produto --}}
<div class="modal fade" id="modalBaixaSelecionados" tabindex="-1" role="dialog" aria-labelledby="modalBaixaSelecionados" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog-centered1 modal-xl"  role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-donate"></i> Baixa Selecionados</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="form-group col-md-3">
                        Valor:
                        <input class="form-control direita" type="number" step="any" id="mbvValor" name="mbvValor" readonly >
                    </div>
                    <div class="form-group col-md-3">
                        Data Baixa:
                        <input class="form-control" type="date"  id="mbvDatBaixa" name="mbvDatBaixa" value="{{date('Y-m-d')}}" autofocus >
                    </div>
                    <div class="form-group col-md-3">
                        Banco:
                        <select id="mbvCodBancoMov" name="mbvCodBancoMov">
                            <option value="">Selecione</option>
                            @foreach ( $banco as $item )
                                @if ($item->ChequePre==0)
                                    <option value="{{$item->Cod}}" chp="{{$item->ChequePre}}" >{{$item->Banco}}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        Conciliado:
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="mbvConciliado">
                            <label class="custom-control-label" for="mbvConciliado"></label>
                        </div>
                        {{-- <input type="checkbox" class="" id="mConciliado" name="mConciliado" value=""> Conciliado --}}
                        <input type="date" class="form-control semBorda" readonly id="mbvDataConc" name="mbvDataConc" style="display: none;"   value="">
                        <input type="hidden" class="form-control semBorda" readonly id="mDataFechamento" name="mDataFechamento" value="">
                    </div>

                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="salvar" value="" id="mbvSalvar" class="btn btn-success salvar">
                    <span class="fas fa-save"></span> Salvar
                </button>
                <button type="button" class="btn btn-danger sair" id="mbvSair" data-dismiss="modal">
                    <span class="fa fa-door-open"></span> Sair
                </button>
            </div>

        </div>
    </div>
</div>
