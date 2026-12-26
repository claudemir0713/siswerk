{{-- modal localiza produto --}}
<div class="modal fade schmitt-sem-financeiro schmitt-managed-modal" id="modalBaixaChequePrePgto" tabindex="-1" role="dialog" aria-labelledby="modalBaixaChequePrePgto" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog modal-dialog-scrollable modal-xl"  role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-money-check-alt"></i> Cheques</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="mchpCodBanco"     name="mchpCodBanco" >
                <input type="hidden" id="mchpN"            name="mchpN" >
                <input type="hidden" id="mchpFornecedor"   name="mchpFornecedor" >
                <input type="hidden" id="mchpDesp"         name="mchpDesp" >
                <input type="hidden" id="mchpCodCa"        name="mchpCodCa" >
                <input type="hidden" id="mchpObs"          name="mchpObs" >
                <input type="hidden" id="mchpDoc"          name="mchpDoc" >
                <input type="hidden" id="mchpValorVenc"    name="mchpValorVenc" >
                <input type="hidden" id="mchpDataCom"      name="mchpDataCom" >
                <input type="hidden" id="mchpDataVenc"     name="mchpDataVenc" >
                <input type="hidden" id="mchpDataVencBaixa"name="mchpDataVencBaixa" >
                <input type="hidden" id="mchpDataPagto"    name="mchpDataPagto" >
                <input type="hidden" id="mchpCodBancoMov"  name="mchpCodBancoMov" >
                <input type="hidden" id="mchpDataConc"     name="mchpDataConc" >
                <input type="hidden" id="mchpNovaParcela"  name="mchpNovaParcela" >
                <input type="hidden" id="mchpLanc"         name="mchpLanc" >
                <input type="hidden" id="mchpTipo"         name="mchpTipo" >
                <input type="hidden" id="mchpBoleto"       name="mchpBoleto" >
                <input type="hidden" id="mchpDiferenca"   name="mchpDiferenca" >

                <div class="row fonte-10">
                    <div class="form-group col-md-2">
                        Dpl:
                        <input type="text" class="form-control input-sm fonte-10" id="mchpDpl" name="mchpDpl" readonly>
                    </div>

                    <div class="form-group col-md-2">
                        Valor Dpl:
                        <input type="text"  class="form-control direita input-sm fonte-10" id="mchpValor1"  readonly>
                        <input type="hidden"  class="form-control direita" id="mchpValor" name="mchpValor">
                    </div>
                    <div class="form-group col-md-2">
                        Valor Pago:
                        <input type="text"  class="form-control direita input-sm fonte-10" id="mchpValorPagto1" readonly>
                        <input type="hidden"  class="form-control direita" id="mchpValorPagto" name="mchpValorPagto">
                    </div>
                    <div class="form-group col-md-2">
                        Saldo:
                        <input type="text"  class="form-control direita input-sm fonte-10" id="mchpSaldo1" readonly>
                        <input type="hidden"  class="form-control direita" id="mchpSaldo" name="mchpSaldo">
                    </div>
                    <div class="form-group col-md-2"></div>
                    <div class="form-group col-md-1" align="right">
                        <br>
                        <button type="submit" name="mbChpSalvar" value="" id="mbChpSalvar" class="btn btn-outline-success btn-sm " title="Salvar">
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
                        Cedente:
                        <input type="text" class="form-control input-sm fonte-12 consultaChp" id="CedenteChp" name="CedenteChp" >
                    </div>
                    <div class="form-group col-md-2">
                        Cpf/Cnpj Cedente:
                        <input type="text"  class="form-control input-sm fonte-12 consultaChp" id="CPFCedenteChp" name="CPFCedenteChp" >
                    </div>
                    <div class="form-group col-md-2">
                        Nr.Cheque:
                        <input type="text"  class="form-control input-sm fonte-12 consultaChp" id="DplChp" name="Dpl"Chp >
                    </div>
                    <div class="form-group col-md-2">
                        Vencimento:Chp
                        <input type="date"  class="form-control input-sm fonte-12 consultaChp" id="VenctoChChp" name="VenctoCh" >
                    </div>
                    <div class="form-group col-md-2">
                        Valor:
                        <input type="number" step="any" class="form-control direita input-sm fonte-12 consultaChp" id="ValorVencChp" name="ValorVencChp" >
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-12">
                        <div class="scroll">
                            <table class="table table-brodered table-condensed fonte-10" id="tabelaChequePgto">
                                <thead>
                                    <tr>
                                        <th>Cedente</th>
                                        <th>CPF/CNPJ</th>
                                        <th>Cheque</th>
                                        <th>Vcto</th>
                                        <th colspan="2">Valor</th>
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
</div>
