{{-- modal localiza produto --}}
<div class="modal fade schmitt-sem-financeiro schmitt-managed-modal" id="modalBaixaChequePre" tabindex="-1" role="dialog" aria-labelledby="modalBaixaChequePre" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog modal-xl"  role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-money-check-alt"></i> Cheques</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="mchCodBanco"     name="mchCodBanco" >
                <input type="hidden" id="mchN"            name="mchN" >
                <input type="hidden" id="mchFornecedor"   name="mchFornecedor" >
                <input type="hidden" id="mchDesp"         name="mchDesp" >
                <input type="hidden" id="mchCodCa"        name="mchCodCa" >
                <input type="hidden" id="mchObs"          name="mchObs" >
                <input type="hidden" id="mchDoc"          name="mchDoc" >
                <input type="hidden" id="mchValorVenc"    name="mchValorVenc" >
                <input type="hidden" id="mchDataCom"      name="mchDataCom" >
                <input type="hidden" id="mchDataVenc"     name="mchDataVenc" >
                <input type="hidden" id="mchDataVencBaixa"name="mchDataVencBaixa" >
                <input type="hidden" id="mchDataPagto"    name="mchDataPagto" >
                <input type="hidden" id="mchCodBancoMov"  name="mchCodBancoMov" >
                <input type="hidden" id="mchDataConc"     name="mchDataConc" >
                <input type="hidden" id="mchNovaParcela"  name="mchNovaParcela" >
                <input type="hidden" id="mchLanc"         name="mchLanc" >
                <input type="hidden" id="mchTipo"         name="mchTipo" >
                <input type="hidden" id="mchBoleto"       name="mchBoleto" >
                <input type="hidden" id="mchDiferenca"   name="mchDiferenca" >

                <div class="row fonte-10">
                    <div class="form-group col-md-2">
                        Dpl:
                        <input type="text" class="form-control input-sm fonte-10" id="mchDpl" name="mchDpl" readonly>
                    </div>

                    <div class="form-group col-md-2">
                        Valor Dpl:
                        <input type="text"  class="form-control direita input-sm fonte-10" id="mchValor1"  readonly>
                        <input type="hidden"  class="form-control direita" id="mchValor" name="mchValor">
                    </div>
                    <div class="form-group col-md-2">
                        Valor Pago:
                        <input type="text"  class="form-control direita input-sm fonte-10" id="mchValorPagto1" readonly>
                        <input type="hidden"  class="form-control direita" id="mchValorPagto" name="mchValorPagto">
                    </div>
                    <div class="form-group col-md-2">
                        Saldo:
                        <input type="text"  class="form-control direita input-sm fonte-10" id="mchSaldo1" readonly>
                        <input type="hidden"  class="form-control direita" id="mchSaldo" name="mchSaldo">
                    </div>
                    <div class="form-group col-md-2"></div>
                    <div class="form-group col-md-1" align="right">
                        <br>
                        <button type="submit" name="mbcSalvar" value="" id="mbcSalvar" class="btn btn-outline-success btn-sm " title="Salvar" disabled>
                            <span class="fas fa-save"></span>
                        </button>
                    </div>
                    <div class="form-group col-md-1" align="right">
                        <br>
                        <button type="button" class="btn btn-outline-danger btn-sm sair" data-dismiss="modal" title="Sair">
                            <span class="fa fa-door-open"></span>
                        </button>
                    </div>
                </div>
                <div class="row fonte-10">
                    <div class="form-group col-md-2">
                        Cendente:
                        <input type="text" class="form-control input-sm fonte-12" id="Cedente" name="Cedente" >
                    </div>
                    <div class="form-group col-md-2">
                        Cpf/Cnpj Cendente:
                        <input type="text"  class="form-control input-sm fonte-12" id="CPFCedente" name="CPFCedente" >
                    </div>
                    <div class="form-group col-md-2">
                        Nr.Cheque:
                        <input type="text"  class="form-control input-sm fonte-12" id="Dpl" name="Dpl" >
                    </div>
                    <div class="form-group col-md-2">
                        Vencimento:
                        <input type="date"  class="form-control input-sm fonte-12" id="VenctoCh" name="VenctoCh" >
                    </div>
                    <div class="form-group col-md-2">
                        Valor:
                        <input type="number" step="any" class="form-control direita input-sm fonte-12" id="ValorVenc" name="ValorVenc" >
                    </div>
                    <div class="form-group col-md-2">
                        <br>
                        <button type="button" name="mbcAddCheque" value="" id="mbcAddCheque" seq=1 class="btn btn-success btn-sm btn-blocked mbcAddCheque">
                            <span class="fas fa-plus-circle"></span>
                        </button>
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-12">
                        <table class="table table-brodered table-condensed fonte-10" id="tabelaCheque">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="middle">Cedente</th>
                                    <th rowspan="2" class="middle">Cpf/Cnpj</th>
                                    <th rowspan="2" class="middle">Cheque</th>
                                    <th rowspan="2" class="middle">Vcto</th>
                                    <th>Valor</th>
                                    <th rowspan="2" class="middle"></th>
                                </tr>
                                <tr>
                                    <th ><div class="mchSomaCheques direita"></div></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
