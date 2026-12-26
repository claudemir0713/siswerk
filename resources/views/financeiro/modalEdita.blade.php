{{-- modal localiza produto --}}
<div class="modal fade" id="modalEditaFinanceiro" tabindex="-1" role="dialog" aria-labelledby="modalEditaFinanceiro" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog-centered modal-xl sch-financeiro-modal" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-hand-holding-usd"></i> Financeiro - Baixa/Edição</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="form-group col-md-2">
                        Débito/Crédito:
                        <input type="text" class="form-control" id="mTipo" name="mTipo" value="" readonly>
                        <input type="hidden" class="form-control" id="mN" name="mN" value="">
                    </div>
                    <div class="form-group col-md-2">
                        NFº:
                        <input type="text" class="form-control" id="mNF" name="mNF" value="" readonly>
                    </div>
                    <div class="form-group col-md-2">
                        Série:
                        <input type="text" class="form-control" id="mCodSerie" name="mCodSerie" value="" readonly>
                    </div>
                    <div class="form-group col-md-6">
                        Pessoa:
                        <select id="mFornecedor" name="mFornecedor">
                            @foreach ($cli as $item )
                                <option value="{{$item->Cod}}">{{$item->Razao}}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row sch-layout-principal">
                    <div class="form-group col-md-6 fonte-10 sch-coluna-cub">
                        <div class="row">
                            <div class="form-group col-md-12">
                                Despesa:
                                <select id="mDesp" name="mDesp">
                                    @foreach ($conta as $item )
                                        <option value="{{$item->Cod}}">{{$item->Conta}}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-12">
                                Centro Custo:
                                <select id="mCodCa" name="mCodCa">
                                    @foreach ($Ca as $item )
                                        <option value="{{$item->Cod}}">{{$item->Ca}}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-6">
                                Dt. Emissão:
                                <input type="date" class="form-control" id="mDataCom" name="mDataCom" value="">
                            </div>
                            <div class="form-group col-md-6">
                                Dt. Vcto:
                                <input type="date" class="form-control" id="mDataVenc" name="mDataVenc" value="">
                            </div>
                        </div>
                        <style>
#modalEditaFinanceiro .sch-financeiro-modal{width:min(1460px,calc(100vw - var(--schmitt-sidebar-open,220px) - 52px))!important;max-width:none!important;margin:0 auto 12px!important}
.schmitt-sidebar-collapsed #modalEditaFinanceiro .sch-financeiro-modal{width:min(1460px,calc(100vw - var(--schmitt-sidebar-closed,72px) - 52px))!important}
#modalEditaFinanceiro .modal-content{width:100%!important}
#modalEditaFinanceiro .modal-body{padding:18px 20px!important;overflow-x:hidden}
#modalEditaFinanceiro .sch-layout-principal{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;gap:24px!important;margin:0!important;align-items:start!important}
#modalEditaFinanceiro .sch-layout-principal:before,#modalEditaFinanceiro .sch-layout-principal:after,#modalEditaFinanceiro .sch-cub-cards-grid:before,#modalEditaFinanceiro .sch-cub-cards-grid:after{display:none!important;content:none!important}
#modalEditaFinanceiro .sch-layout-principal>.sch-coluna-cub,#modalEditaFinanceiro .sch-layout-principal>.sch-coluna-baixa{float:none!important;width:auto!important;max-width:none!important;min-width:0!important;flex:none!important;padding:0!important;margin:0!important}
#modalEditaFinanceiro .sch-cub-cards-grid{display:grid!important;grid-template-columns:minmax(0,1fr) minmax(0,1fr)!important;gap:14px!important;margin:0!important}
#modalEditaFinanceiro .sch-cub-cards-grid>.sch-cub-column{grid-column:1/-1!important}
#modalEditaFinanceiro .sch-cub-cards-grid>.form-group{display:block!important;float:none!important;width:auto!important;max-width:none!important;min-width:0!important;flex:none!important;padding:0!important;margin:0!important}
#modalEditaFinanceiro .sch-coluna-baixa>.row{margin-left:-7px!important;margin-right:-7px!important}
#modalEditaFinanceiro .sch-coluna-baixa>.row>[class*=col-]{padding-left:7px!important;padding-right:7px!important}
.sch-valor-card{border:1px solid #d7dde2;border-radius:5px;background:#fff;margin:0;min-height:145px}.sch-valor-card .card-header{height:40px;background:#fafbfc;padding:9px 12px}.sch-valor-card .card-body{padding:10px 12px}.sch-valor-card table td{padding:4px 2px}.sch-valor-card .atmValorPagto{display:block;color:#1685ee;font-weight:700;text-decoration:none;padding:2px 5px;border-radius:3px}.sch-valor-card .atmValorPagto:hover{background:#eaf4ff;color:#086fc7}
.sch-cub-lateral{border:1px solid #d7dde2;border-radius:5px;background:#fff;margin:0}.sch-cub-head{padding:11px 13px;border-bottom:1px solid #d7dde2;background:#fafbfc;display:flex;align-items:center}.sch-badge{margin-left:8px;padding:4px 9px;border-radius:12px;background:#fff3d9;color:#8a641e;font-size:11px;font-weight:700}.sch-ref{display:grid;grid-template-columns:120px 170px minmax(220px,1fr);gap:8px;padding:11px;align-items:end}.sch-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;padding:0 11px 10px}.sch-metric{border:1px solid #d8dfe5;border-left:4px solid #1685ee;border-radius:4px;padding:8px;background:#f9fafb}.sch-metric:nth-child(2){border-left-color:#c7922f}.sch-metric:nth-child(3){border-left-color:#25a847}.sch-metric:nth-child(4){border-left-color:#dc3545}.sch-metric small{display:block;color:#727c84}.sch-metric strong{white-space:nowrap;font-size:15px}.sch-cub-lateral .form-control{min-width:0}.sch-info{margin:0 11px 11px;padding:8px 10px;background:#edf6ff;border:1px solid #bfddfa;color:#41647f;border-radius:4px}.sch-manual{padding:0 11px 10px}.sch-manual-motivo{display:none;margin-top:8px}.sch-total-linha td{border-top:1px solid #cfe0f4;padding-top:7px!important}.sch-total-linha small{color:#7a8a9e;font-size:10.5px}.sch-total-linha .mTTotal{background:#1f6fd1!important;color:#fff!important}
@media(max-width:1050px){#modalEditaFinanceiro .sch-layout-principal{grid-template-columns:1fr!important}#modalEditaFinanceiro .sch-financeiro-modal,.schmitt-sidebar-collapsed #modalEditaFinanceiro .sch-financeiro-modal{width:calc(100vw - var(--schmitt-sidebar-open,220px) - 24px)!important}.sch-ref,.sch-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}}

/* ---- layout moderno da baixa ---- */
#modalEditaFinanceiro .sch-cub-lateral{border:1px solid #e1e8f0;border-radius:14px;overflow:hidden;box-shadow:0 2px 10px rgba(20,40,70,.05)}
#modalEditaFinanceiro .sch-cub-head{padding:12px 16px;background:linear-gradient(180deg,#f8fbff,#f1f6fc);border-bottom:1px solid #e1e8f0}
#modalEditaFinanceiro .sch-cub-head strong{font-size:13px;letter-spacing:.3px;text-transform:uppercase;color:#16263a}
#modalEditaFinanceiro .sch-badge{border-radius:99px;padding:3px 10px;font-size:10.5px;letter-spacing:.3px}
#modalEditaFinanceiro .sch-ref{padding:14px 16px 6px;gap:12px}
#modalEditaFinanceiro .sch-ref label,#modalEditaFinanceiro .sch-manual label{font-size:10.5px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;color:#6b7c92}
#modalEditaFinanceiro .sch-manual{padding:4px 16px 12px}
#modalEditaFinanceiro .sch-metrics{padding:0 16px 12px;gap:10px}
#modalEditaFinanceiro .sch-metric{border:1px solid #e3e9f1;border-left-width:4px;border-radius:10px;padding:10px 12px;background:#fff}
#modalEditaFinanceiro .sch-metric small{font-size:10px;font-weight:800;letter-spacing:.4px;text-transform:uppercase}
#modalEditaFinanceiro .sch-metric strong{display:block;margin-top:4px;font-size:16px;color:#16263a}
#modalEditaFinanceiro .sch-info{margin:0 16px 16px;padding:12px 14px;border-radius:12px;background:#f4f8fd;border:1px solid #d6e4f5;color:#2b4a6f;font-size:12px;font-weight:700}
#modalEditaFinanceiro .sch-mov{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:10px}
#modalEditaFinanceiro .sch-mov-it{padding:10px 12px;border-radius:10px;background:#fff;border:1px solid #e1e8f0}
#modalEditaFinanceiro .sch-mov-it small{display:block;font-size:10px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;color:#7a8a9e}
#modalEditaFinanceiro .sch-mov-it b{display:block;margin-top:3px;font-size:16px;color:#14589f;font-variant-numeric:tabular-nums}
#modalEditaFinanceiro .sch-mov-it b.neg{color:#b7354a}
#modalEditaFinanceiro .sch-mov-it.jur b{color:#8a97a8}
#modalEditaFinanceiro .sch-mov-it.jur.on{background:#fff8ec;border-color:#f3d8a8}#modalEditaFinanceiro .sch-mov-it.jur.on b{color:#a5610a}
#modalEditaFinanceiro .sch-mov-it.tot{background:#effaf4;border-color:#bfe6d0}#modalEditaFinanceiro .sch-mov-it.tot b{color:#1d7a4c}
#modalEditaFinanceiro .sch-valor-card{border:1px solid #e1e8f0!important;border-radius:14px!important;overflow:hidden;box-shadow:0 2px 10px rgba(20,40,70,.05);min-height:0!important}
#modalEditaFinanceiro .sch-valor-card .card-header{height:auto!important;padding:11px 14px!important;background:linear-gradient(180deg,#f8fbff,#f1f6fc)!important;border-bottom:1px solid #e1e8f0!important}
#modalEditaFinanceiro .sch-valor-card .card-body{padding:6px 8px 8px!important}
#modalEditaFinanceiro .sch-valor-card table{border-collapse:separate;border-spacing:0 3px}
#modalEditaFinanceiro .sch-valor-card table td{padding:7px 8px!important;font-size:12.5px;font-weight:700;color:#3b4d63}
#modalEditaFinanceiro .sch-valor-card .atmValorPagto{display:inline-block;min-width:110px;text-align:right;padding:4px 10px!important;border-radius:8px!important;background:#eef5ff;color:#1f62b4!important;font-size:13.5px;font-variant-numeric:tabular-nums;transition:background .15s,color .15s}
#modalEditaFinanceiro .sch-valor-card .atmValorPagto:hover{background:#1f6fd1!important;color:#fff!important}
#modalEditaFinanceiro .sch-valor-card tr.sch-sel td{background:#eef5ff}
#modalEditaFinanceiro .sch-valor-card tr.sch-sel td:first-child{border-radius:8px 0 0 8px;box-shadow:inset 3px 0 0 #1f6fd1}#modalEditaFinanceiro .sch-valor-card tr.sch-sel td:last-child{border-radius:0 8px 8px 0}
#modalEditaFinanceiro .sch-valor-card tr.sch-sel .atmValorPagto{background:#1f6fd1;color:#fff!important}
#modalEditaFinanceiro .sch-total-linha td{border-top:1px solid #d6e4f5!important;padding-top:10px!important}
#modalEditaFinanceiro .sch-total-linha small{display:block;font-size:10.5px;font-weight:600;color:#7a8a9e}
#modalEditaFinanceiro .sch-total-linha .mTTotal{background:linear-gradient(180deg,#3a8fee,#1f6fd1)!important;color:#fff!important;font-size:14.5px;box-shadow:0 3px 8px rgba(31,111,209,.3)}
#modalEditaFinanceiro .sch-metrics{gap:8px!important}
#modalEditaFinanceiro .sch-metric{padding:8px 10px!important;min-width:0}
#modalEditaFinanceiro .sch-metric small{font-size:9px!important;white-space:nowrap;letter-spacing:.3px!important}
#modalEditaFinanceiro .sch-metric strong{font-size:12.5px!important;white-space:nowrap;letter-spacing:-.2px}
#modalEditaFinanceiro .sch-info{font-size:11px!important}
#modalEditaFinanceiro .sch-mov-it{padding:8px 10px!important;min-width:0}
#modalEditaFinanceiro .sch-mov-it small{font-size:9px!important;white-space:nowrap}
#modalEditaFinanceiro .sch-mov-it b{font-size:13px!important;white-space:nowrap}
#modalEditaFinanceiro .sch-mov-it em{display:block;margin-top:2px;font-style:normal;font-size:10px;font-weight:700;color:#a5610a;white-space:nowrap}
#modalEditaFinanceiro .sch-valor-card .atmValorPagto{font-size:12.5px!important;min-width:96px;white-space:nowrap}
#modalEditaFinanceiro .sch-valor-card table td{font-size:11.5px!important;white-space:nowrap}
/* ---- ajuste fino: nada corta nem estoura ---- */
#modalEditaFinanceiro .sch-cub-cards-grid>.form-group{min-width:0!important;overflow:hidden}
#modalEditaFinanceiro .sch-valor-card,#modalEditaFinanceiro .sch-valor-card .card-body{max-width:100%}
#modalEditaFinanceiro .sch-valor-card table{width:100%!important;table-layout:fixed}
#modalEditaFinanceiro .sch-valor-card table td{white-space:normal!important;overflow:hidden;line-height:1.2}
#modalEditaFinanceiro .sch-valor-card table td:first-child{width:56%!important}
#modalEditaFinanceiro .sch-valor-card table td:last-child{width:44%!important;text-align:right}
#modalEditaFinanceiro .sch-valor-card .atmValorPagto{display:block!important;min-width:0!important;width:100%;margin-left:auto;text-align:right;box-sizing:border-box}
#modalEditaFinanceiro .sch-total-linha small{white-space:normal!important;font-size:10px!important;text-transform:none;letter-spacing:0;margin-top:2px}
#modalEditaFinanceiro .sch-mov{grid-template-columns:repeat(3,minmax(0,1fr))!important}
#modalEditaFinanceiro .sch-mov-it{overflow:hidden}
#modalEditaFinanceiro .sch-mov-it em{white-space:normal!important;font-size:10px!important;line-height:1.25;text-transform:none;letter-spacing:0}
#modalEditaFinanceiro .sch-metric strong{overflow:hidden;text-overflow:ellipsis}
@media(max-width:1300px){#modalEditaFinanceiro .sch-mov{grid-template-columns:1fr!important}#modalEditaFinanceiro .sch-metrics{grid-template-columns:repeat(2,minmax(0,1fr))!important}}
@media(max-width:1050px){#modalEditaFinanceiro .sch-mov{grid-template-columns:1fr}}
</style>
                        <div class="row sch-cub-cards-grid">
                            <div class="form-group col-md-12 sch-cub-column">
                                <div class="sch-cub-lateral">
                                    <div class="sch-cub-head"><strong>Memória de cálculo e CUB</strong><span class="sch-badge" id="mStatusCub">MODO DISPONÍVEL</span><div class="custom-control custom-switch ml-auto"><input type="checkbox" class="custom-control-input" id="mUsarBaixaCub"><label class="custom-control-label" for="mUsarBaixaCub">Usar CUB</label></div><input type="hidden" id="mBaixaCub" value="N"></div>
                                    <div id="mPainelCub" style="display:none"><div class="sch-ref"><div><label>Ano</label><input type="number" id="mCubAno" class="form-control" value="{{date('Y')}}"></div><div><label>Mês</label><select id="mCubMes" class="form-control">@foreach(range(1,12) as $mes)<option value="{{$mes}}">{{str_pad($mes,2,'0',STR_PAD_LEFT)}}</option>@endforeach</select></div><div><label>Valor do CUB</label><input type="text" id="mCubValor" class="form-control alinhaDireita" readonly></div></div><div class="sch-manual"><div class="custom-control custom-switch"><input type="checkbox" class="custom-control-input" id="mCubManual"><label class="custom-control-label" for="mCubManual">Informar cotação manualmente</label></div><div class="sch-manual-motivo" id="mCubMotivoBox"><label>Justificativa da cotação manual (opcional)</label><input type="text" id="mCubMotivo" class="form-control"></div></div><div class="sch-metrics"><div class="sch-metric"><small>CUB original</small><strong id="mCubOriginalCard">0,000000 CUB</strong></div><div class="sch-metric"><small>Cotação utilizada</small><strong id="mCubCotacaoCard">R$ 0,0000</strong></div><div class="sch-metric"><small>CUB baixado</small><strong id="mCubBaixadoCard">0,000000 CUB</strong></div><div class="sch-metric"><small>Saldo em CUB</small><strong id="mCubSaldoCard">0,000000 CUB</strong></div></div><div class="sch-info" id="mCubResumo">Informe ano/mês ou uma cotação manual.</div></div>
                                </div>
                            </div>
                            <div class="form-group col-md-6">
                                <div class="card sch-valor-card">
                                    <h6 class="card-header">&nbsp;</h6>
                                    <div class="card-body">
                                        <table width="100%" class="fonte-10">
                                            <tr>
                                                <td width="50%">R$ Multa</td>
                                                <td width="50%" align="right">
                                                    <i class="mMulta"></i>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">R$ Juros</td>
                                                <td width="50%" align="right">
                                                    <i class="mJuros"></i>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">R$ Multa+Juros</td>
                                                <td width="50%" align="right">
                                                    <i class="mMulta_Juros"></i>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                            </div>
                            <div class="form-group col-md-6">
                                <div class="card sch-valor-card">
                                    <h6 class="card-header">&nbsp;</h6>
                                    <div class="card-body">
                                        <table width="100%" class="fonte-10">
                                            <tr>
                                                <td width="60%">R$ Multa</td>
                                                <td width="40%" align="right">
                                                    <a class="mTMulta atmValorPagto" href="#" title="Clique no valor desejado para lança-lo no campo Valor da Baixa"></a>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td >R$ Juros</td>
                                                <td  align="right">
                                                    <a class="mTJuros atmValorPagto" href="#" title="Clique no valor desejado para lança-lo no campo Valor da Baixa"></a>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td >R$ Multa+Juros</td>
                                                <td  align="right">
                                                    <a class="mTMultaJuros atmValorPagto" href="#" title="Clique no valor desejado para lança-lo no campo Valor da Baixa"></a>
                                                </td>
                                            </tr>
                                            <tr>
                                                <td width="50%">R$ Atualizado Cub</td>
                                                <td width="50%" align="right">
                                                    <a class="mTCub atmValorPagto" href="#" title="Clique no valor desejado para lança-lo no campo Valor da Baixa"></a>
                                                </td>
                                            </tr>
                                            <tr class="sch-total-linha">
                                                <td width="50%"><b>R$ Total</b><small>variação do CUB + multa + juros</small></td>
                                                <td width="50%" align="right">
                                                    <a class="mTTotal atmValorPagto" href="#" title="Variação da moeda + multa + juros: clique para lançar no campo Valor da Baixa"></a>
                                                </td>
                                            </tr>

                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group col-md-6 fonte-10 sch-coluna-baixa">
                        <div class="row">
                            <div class="form-group col-md-12">
                                Obs
                                <textarea id="mObs" name="mObs" class="form-control fonte-10" rows="2" maxlength="199"></textarea>
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-3">
                                Nº Dpl:
                                <input type="text" class="form-control" id="mDpl" name="mDpl" value="">
                            </div>
                            <div class="form-group col-md-4">
                                Valor Emissão:
                                <input type="text" class="form-control alinhaDireita" id="mValor" name="mValor" value="">
                            </div>
                            <div class="form-group col-md-3">
                                Lançamento:
                                <select id="mLanc" name="mLanc" >
                                    <option value="CONTA">CONTA</option>
                                    <option value="CAIXA">CAIXA</option>
                                </select>
                            </div>
                            <div class="form-group col-md-2">
                                Boleto:
                                <select id="mBoleto" name="mBoleto">
                                    <option value="Não">Não</option>
                                    <option value="Sim">Sim</option>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="form-group col-md-12 fonte-10">
                                <div class="card">
                                    <b class="card-header">Baixa</b>
                                    <div class="card-body">
                                        <div class="row">
                                            <div class="form-group col-md-4">
                                                Data Baixa:
                                                <input type="date" class="form-control" id="mDataPagto" name="mDataPagto" value="">
                                            </div>
                                            <div class="form-group col-md-4">
                                                Valor Baixa:
                                                <input type="text" class="form-control alinhaDireita" id="mValorPagto" name="mValorPagto" value="">
                                                <input type="hidden" class="form-control " id="mValorPagtoConf" name="mValorPagtoConf" value="">
                                            </div>
                                            <div class="form-group col-md-4">
                                                Identificador:
                                                <input type="text" class="form-control alinhaDireita" id="mDoc" name="mDoc" value="" maxlength="14">
                                            </div>
                                        </div>
                                        <div class="row">
                                            <div class="form-group col-md-8">
                                                Banco:
                                                <select id="mCodBancoMov" name="mCodBancoMov">
                                                    <option value="">Selecione</option>
                                                    @foreach ( $banco as $item )
                                                        <option value="{{$item->Cod}}" chp="{{$item->ChequePre}}" >{{$item->Banco}}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="form-group col-md-4">
                                                Conciliado:
                                                <div class="custom-control custom-switch">
                                                    <input type="checkbox" class="custom-control-input" id="mConciliado">
                                                    <label class="custom-control-label" for="mConciliado"></label>
                                                </div>
                                                {{-- <input type="checkbox" class="" id="mConciliado" name="mConciliado" value=""> Conciliado --}}
                                                <input type="date" class="form-control semBorda" readonly id="mDataConc" name="mDataConc" style="display: none;" value="">
                                                <input type="hidden" class="form-control semBorda" readonly id="mDataFechamento" name="mDataFechamento" value="">
                                                <input type="hidden" class="form-control semBorda" readonly id="mNovaParcela" name="mNovaParcela" value="N">
                                            </div>
                                        </div>
                                        <style>
#modalEditaFinanceiro .sch-acoes-baixa{display:flex!important;gap:10px;margin-top:6px;width:100%}
#modalEditaFinanceiro .sch-acoes-baixa .btn{flex:1 1 0!important;width:auto!important;max-width:none!important;height:40px;font-weight:600;display:flex;align-items:center;justify-content:center;gap:6px;margin:0!important}
#modalEditaFinanceiro .sch-acoes-baixa #mEstornar{background:#fff;color:#b26a00;border:1px solid #f0ad4e}
#modalEditaFinanceiro .sch-acoes-baixa #mEstornar:hover{background:#f0ad4e;color:#fff}
</style>
                                        <div class="sch-acoes-baixa">
                                            <button type="button" id="mEstornar" class="btn btn-warning" style="display:none" title="Limpa data, valor pago, banco e conciliação da baixa">
                                                <span class="fas fa-undo"></span> Estornar baixa
                                            </button>
                                            <button type="submit" name="salvar" value="" id="mSalvar" class="btn btn-success salvar">
                                                <span class="fas fa-save"></span> Salvar
                                            </button>
                                            <button type="button" class="btn btn-danger sair" data-dismiss="modal">
                                                <span class="fa fa-door-open"></span> Sair
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
