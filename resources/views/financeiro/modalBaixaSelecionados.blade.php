{{-- modal localiza produto --}}
<div class="modal fade schmitt-sem-financeiro schmitt-managed-modal" id="modalBaixaSelecionados" tabindex="-1" role="dialog" aria-labelledby="modalBaixaSelecionados" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog modal-dialog-centered mbv-dialog"  role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><span class="mbv-ico"><i class="fas fa-donate"></i></span> Baixa dos selecionados</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="mbv-resumo">
                    <div><span>Títulos selecionados</span><b id="mbvQtd">0</b></div>
                    <div><span>Valor total da baixa</span><b id="mbvTotalTxt">R$ 0,00</b></div>
                </div>
                <div class="row">
                    <div class="form-group col-md-6" style="display:none">
                        Valor:
                        <input class="form-control direita" type="number" step="any" id="mbvValor" name="mbvValor" readonly >
                    </div>
                    <div class="form-group col-md-5">
                        Data da baixa:
                        <input class="form-control" type="date"  id="mbvDatBaixa" name="mbvDatBaixa" value="{{date('Y-m-d')}}" autofocus >
                    </div>
                    <div class="form-group col-md-7">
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
                    <div class="form-group col-md-12 mbv-conc">
                        <span>Conciliado</span>
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="mbvConciliado">
                            <label class="custom-control-label" for="mbvConciliado">Marcar as baixas como conciliadas</label>
                        </div>
                        {{-- <input type="checkbox" class="" id="mConciliado" name="mConciliado" value=""> Conciliado --}}
                        <input type="date" class="form-control semBorda" readonly id="mbvDataConc" name="mbvDataConc" style="display: none;"   value="">
                        <input type="hidden" class="form-control semBorda" readonly id="mDataFechamento" name="mDataFechamento" value="">
                    </div>

                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" name="salvar" value="" id="mbvSalvar" class="btn btn-success salvar">
                    <span class="fas fa-save"></span> Baixar selecionados
                </button>
                <button type="button" class="btn btn-danger sair" id="mbvSair" data-dismiss="modal">
                    <span class="fa fa-times"></span> Cancelar
                </button>
            </div>

        </div>
    </div>
</div>

<style>
#modalBaixaSelecionados .mbv-dialog{max-width:560px}
#modalBaixaSelecionados .modal-content{border:0;border-radius:18px;overflow:hidden;box-shadow:0 24px 60px rgba(15,40,65,.35)}
#modalBaixaSelecionados .modal-header{background:linear-gradient(135deg,#173e5d,#2f80d6);color:#fff;border:0;padding:16px 22px}
#modalBaixaSelecionados .modal-title{display:flex;align-items:center;gap:10px;font-size:17px;font-weight:800}
#modalBaixaSelecionados .mbv-ico{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:rgba(255,255,255,.18)}
#modalBaixaSelecionados .close{color:#fff;opacity:.85;text-shadow:none}
#modalBaixaSelecionados .modal-body{padding:20px 22px 6px;background:#fff}
#modalBaixaSelecionados .mbv-resumo{display:grid;grid-template-columns:1fr 1.4fr;gap:12px;margin-bottom:16px}
#modalBaixaSelecionados .mbv-resumo div{background:#f3f7fb;border:1px solid #e1e9f1;border-radius:12px;padding:10px 14px}
#modalBaixaSelecionados .mbv-resumo span{display:block;font-size:10.5px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;color:#6b7a8c}
#modalBaixaSelecionados .mbv-resumo b{font-size:22px;font-weight:800;color:#173e5d;letter-spacing:-.4px}
#modalBaixaSelecionados .form-group{font-size:10.5px;font-weight:800;letter-spacing:.4px;text-transform:uppercase;color:#6b7a8c;margin-bottom:14px}
#modalBaixaSelecionados .form-group .form-control,#modalBaixaSelecionados .form-group select{display:block;width:100%;height:40px;margin-top:5px;padding:0 12px;font-size:14px;font-weight:500;text-transform:none;letter-spacing:0;color:#1b2a3d;border:1px solid #d5deea;border-radius:10px;background:#fff}
#modalBaixaSelecionados .form-group .form-control:focus,#modalBaixaSelecionados .form-group select:focus{outline:0;border-color:#1769d8;box-shadow:0 0 0 3px rgba(23,105,216,.14)}
#modalBaixaSelecionados .chosen-container{margin-top:5px;width:100%!important}
#modalBaixaSelecionados .chosen-container-single .chosen-single{height:40px;line-height:38px;border:1px solid #d5deea;border-radius:10px;background:#fff;box-shadow:none;font-size:14px;text-transform:none;letter-spacing:0;color:#1b2a3d}
#modalBaixaSelecionados .mbv-conc .custom-control-label{font-size:13px;font-weight:600;text-transform:none;letter-spacing:0;color:#1b2a3d;cursor:pointer;margin-top:4px}
#modalBaixaSelecionados .mbv-conc span{display:block;margin-bottom:2px}
#modalBaixaSelecionados .modal-footer{border:0;padding:8px 22px 20px;background:#fff;gap:8px}
#modalBaixaSelecionados .modal-footer .btn{height:42px;padding:0 20px;border:0;border-radius:11px!important;font-size:14px;font-weight:700}
#modalBaixaSelecionados .modal-footer .btn-success{background:linear-gradient(135deg,#14b8a6,#0d9488);box-shadow:0 4px 12px rgba(13,148,136,.28)}
#modalBaixaSelecionados .modal-footer .btn-danger{background:#eef1f5;color:#44546a}
#modalBaixaSelecionados .modal-footer .btn-danger:hover{background:#e0e5ec}
</style>
