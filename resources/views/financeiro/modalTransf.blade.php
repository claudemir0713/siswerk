{{-- modal localiza produto --}}
<div class="modal fade" id="modalTransf" tabindex="-1" role="dialog" aria-labelledby="modalTransf" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-lg" style="width:1900px;" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-hand-holding-usd"></i> Financeiro - Transferências</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form action="" id="cadastro-transferencia" nome="cadastro-transferencia" method="post">
                    @csrf
                    @method('patch')
                    <input type="hidden" name="route" id="route" value="/financeiro/transferencia">
                    <input type="hidden" name="type" id="type" value="POST">
                    <input type="hidden" name="retornoUrl" id="retornoUrl" value="/ca?Ca={{session('dateForm.Ca')}}">

                    <div class="row">
                        <div class="form-group col-md-3">
                            Banco Debitado
                            <select id="tCodBancoMovD" name="tCodBancoMovD">
                                <option value="">Selecione</option>
                                @foreach ( $banco as $item )
                                    <option value="{{$item->Cod}}">{{$item->Banco}}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group col-md-3">
                            Banco Creditado
                            <select id="tCodBancoMovC" name="tCodBancoMovC">
                                <option value="">Selecione</option>
                                @foreach ( $banco as $item )
                                    <option value="{{$item->Cod}}">{{$item->Banco}}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group col-md-3">
                            Data:
                            <input type="date" class="form-control" id="tDataPagto" name="tDataPagto" value="{{date('Y-m-d')}}" required>
                        </div>
                        <div class="form-group col-md-3">
                            Valor Baixa:
                            <input type="text" inputmode="decimal" data-money="2" autocomplete="off" class="form-control alinhaDireita" id="tValorPagto" name="tValorPagto" value="" placeholder="0,00" required>
                        </div>

                    </div>
                    <div class="row">
                        <div class="form-group col-md-3">
                            Identificador:
                            <input type="text" class="form-control alinhaDireita" id="tDoc" name="tDoc" value="">
                        </div>
                        <div class="form-group col-md-6">
                            Obs
                            <textarea id="tObs" name="tObs" class="form-control fonte-10" rows="4" maxlength="199"></textarea>
                        </div>
                    </div><hr>

                    <div class="row">
                        <div class="form-group col-md-6">
                            <button type="submit" name="salvar" value="" id="tSalvar" class="btn btn-success btn-block salvar">
                                <span class="fas fa-save"></span> Salvar
                            </button>
                        </div>
                        <div class="form-group col-md-6">
                            <button type="button" class="btn btn-danger btn-block sair" data-dismiss="modal">
                                <span class="fa fa-door-open"></span> Sair
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
