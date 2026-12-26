{{-- modal localiza produto --}}
<div class="modal fade schmitt-sem-financeiro schmitt-managed-modal" id="modalAddFinanceiro" tabindex="-1" role="dialog" aria-labelledby="modalAddFinanceiro" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-xl" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-hand-holding-usd"></i> Financeiro - Novo</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="form-group col-md-2">
                        Débito/Crédito*:
                        <select class="form-control" id="maTipo" name="maTipo" >
                            <option value="">Selecione</option>
                            <option value="DÉBITO">DÉBITO</option>
                            <option value="CREDITO">CRÉDITO</option>
                        </select>
                        <input type="hidden" class="form-control" id="maN" name="maN" value="">
                    </div>
                    <div class="form-group col-md-2">
                        Série*:
                        <select class="form-control" id="maCodSerie" name="maCodSerie" >
                            <option value="">Selecione</option>
                            @foreach ( $serie as $item )
                                <option value="{{$item->Cod}}">{{$item->Serie}}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        NFº*:
                        <input type="text" class="form-control" id="maNF" name="maNF" value="" required>
                    </div>
                    <div class="form-group col-md-6">
                        Pessoa:
                        <select id="maFornecedor" name="maFornecedor">
                            <option value="">Selecione</option>
                            @foreach ($cli as $item )
                                <option value="{{$item->Cod}}">{{$item->Razao}} ({{$item->Cnpj}})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-6 fonte-10">
                        <div class="row">
                            <div class="form-group col-md-12">
                                Despesa*:
                                <select id="maDesp" name="maDesp">
                                    <option value="">Selecione</option>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-12">
                                Centro Custo*:
                                <select id="maCodCa" name="maCodCa">
                                    <option value="">Selecione</option>
                                    @foreach ($Ca as $item )
                                        <option value="{{$item->Cod}}">{{$item->Ca}} ({{$item->Cod}})</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="form-group col-md-6 fonte-10">
                        <div class="row">
                            <div class="form-group col-md-12">
                                Obs
                                <textarea id="maObs" name="maObs" class="form-control fonte-10" rows="2" maxlength="199"></textarea>
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-3">
                                Valor total*:
                                <input class="form-control direita" type="text" inputmode="decimal" data-money="2" autocomplete="off" id="maValorTotal" name="maValorTotal" placeholder="0,00">
                            </div>
                            <div class="form-group col-md-3">
                                Condição:
                                <select type="date" id="maCondicao" name="maCondicao">
                                    <option value="aPrazo">À Prazo</option>
                                    <option value="aVista">À Vista</option>
                                    <option value="mensal">Mensal</option>
                                    {{-- <option value="periodo">Período</option> --}}
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                Emissão*:
                                <input class="form-control" type="date" id="maDataCom" name="maDataCom" value="{{date('Y-m-d')}}">
                            </div>
                            <div class="form-group col-md-2">
                                Lançamento*:
                                <select id="maLanc" name="maLanc">
                                    <option value="CONTA">CONTA</option>
                                    <option value="CAIXA">CAIXA</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-6 fonte-10 painel">

                    </div>
                    <div class="form-group col-md-6 fonte-12">
                        <div class="aPrazo mensal cond">
                            <div class="row">
                                <div class="form-group col-md-2 mensal1" style="display: none" align="center">
                                    <div class="form-check">
                                        <label class="form-check-label" for="maTipoVenc">Emis/Vcto</label>
                                        <input class="form-check-input" type="checkbox" id="maTipoVenc" name="maTipoVenc" >
                                    </div>
                                </div>
                                <div class="form-group col-md-2 mensal1" style="display: none">
                                    Qtd*:
                                    <input class="form-control fonte-10 direita" type="text" inputmode="numeric" autocomplete="off" id="maQtd" name="maQtd">
                                </div>
                                <div class="form-group col-md-2">
                                    Dpl*:
                                    <input class="form-control fonte-10" type="text" id="maDpl" name="maDpl">
                                </div>
                                <div class="form-group col-md-3">
                                    Valor Parcela*:
                                    <input class="form-control fonte-10 direita" type="text" inputmode="decimal" data-money="2" autocomplete="off" id="maValor" name="maValor" placeholder="0,00">
                                </div>
                                <div class="form-group col-md-3">
                                    Vencimento*:
                                    <input class="form-control fonte-10" type="date" id="maDataVenc" name="maDataVenc" value="{{date('Y-m-d')}}">
                                </div>
                                <div class="aPrazo1">
                                    <div class="form-group col-md-2">
                                        <br>
                                        <button type="button" name="maAddParcela" value="" id="maAddParcela" seq=1 class="btn btn-success  btn-blocked btn-sm">
                                            <span class="fas fa-plus-circle"></span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="form-group col-md-12">
                                    <table class="table table-condensed table-bordered table-striped " id="tabelaParcelas">
                                        <thead>
                                            <tr>
                                                <th>Dpl</th>
                                                <th>Vcto</th>
                                                <th>R$</th>
                                                <th>#</th>
                                            </tr>
                                        </thead>
                                        <tbody></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        <div class="row aVista cond" style="display: none">
                            <div class="form-group col-md-4">
                                Banco:
                                <select id="maCodBancoMov" name="maCodBancoMov" >
                                    <option value="">Selecione</option>
                                    @foreach ( $banco as $item )
                                        <option value="{{$item->Cod}}">{{$item->Banco}}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group col-md-4">
                                Identificador:
                                <input type="text" class="form-control alinhaDireita" id="maDoc" name="maDoc" value="">
                            </div>
                            <div class="form-group col-md-4">
                                Conciliado:</br>
                                <div class="custom-control custom-switch">
                                    <input type="checkbox" class="custom-control-input" id="maConciliado">
                                    <label class="custom-control-label" for="maConciliado"></label>
                                </div>
                            </div>
                        </div>
                        <div class="row periodo cond" style="display: none">
                            <div class="form-group col-md-4">
                                periodo1
                            </div>
                            <div class="form-group col-md-4">
                                periodo2
                            </div>
                            <div class="form-group col-md-4">
                                periodo3
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="maSalvar" value="" id="maSalvar" class="btn btn-success btn-blocekd salvar" disabled>
                    <span class="fas fa-save"></span> Salvar
                </button>
                <button type="button" class="btn btn-danger btn-blocekd sair" data-dismiss="modal">
                    <span class="fa fa-door-open"></span> Sair
                </button>
            </div>
        </div>
    </div>
</div>
