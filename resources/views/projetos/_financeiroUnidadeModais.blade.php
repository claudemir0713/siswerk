{{-- Modal: previa e confirmacao do vinculo de moeda ao Financeiro da unidade --}}
<div class="modal fade fu-modal" id="modal-vincular-moeda" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <div class="fu-modal-icone fu-modal-icone--verde">$</div>
                <h5 class="modal-title">Vincular moeda ao Financeiro?</h5>
            </div>
            <div class="modal-body">
                <p class="fu-modal-texto">Confira a prévia. Os títulos existentes receberão o índice desta unidade e nenhum título novo será gerado.</p>
                <div class="fu-resumo" id="vm-resumo"></div>
                <div id="vm-motivos"></div>
                <div class="fu-aviso"><i class="fas fa-shield-alt"></i> Serão preenchidos apenas campos vazios de moeda, cotação e CUB. Valores, vencimentos, baixas, conciliações, documentos e dados bancários são preservados; em títulos com baixa ou conciliação só o campo moeda vazio é preenchido. A operação fica registrada em auditoria e pode ser repetida sem duplicar nada.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn fu-btn-cancelar" id="vm-cancelar">Cancelar</button>
                <button type="button" class="btn fu-btn-principal" id="vm-confirmar"><i class="fas fa-link"></i> Confirmar e vincular</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal: Alteração do índice da unidade (ao salvar com títulos vinculados) --}}
<div class="modal fade fu-modal" id="modal-alteracao-indice" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <div class="fu-modal-icone fu-modal-icone--aviso"><i class="fas fa-exclamation-triangle"></i></div>
                <h5 class="modal-title">Alteração do índice da unidade</h5>
            </div>
            <div class="modal-body">
                <p class="fu-modal-texto">Esta unidade possui títulos financeiros vinculados. Como deseja tratar os títulos após a alteração do índice ou da cotação-base?</p>
                <div class="fu-cards-resumo" id="ai-resumo"></div>
                <div class="fu-opcoes">
                    <div class="fu-opcao" data-modo="tudo" role="button" tabindex="0">
                        <b>Recalcular tudo</b>
                        <small>Atualiza a moeda contratual de todos os títulos. CUB já preenchido, valores pagos e dados bancários serão preservados.</small>
                    </div>
                    <div class="fu-opcao fu-opcao--recomendada" data-modo="abertos" role="button" tabindex="0">
                        <span class="fu-badge">RECOMENDADO</span>
                        <b>Somente títulos abertos</b>
                        <small>Atualiza títulos abertos. Títulos pagos serão preservados.</small>
                    </div>
                    <div class="fu-opcao" data-modo="nao" role="button" tabindex="0">
                        <b>Não recalcular</b>
                        <small>Salva a alteração da unidade e mantém os títulos existentes sem modificações.</small>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="fu-rodape-obs">Nenhum título novo será gerado, em qualquer das opções.</span>
                <button type="button" class="btn fu-btn-cancelar" id="ai-cancelar">Cancelar</button>
            </div>
        </div>
    </div>
</div>
