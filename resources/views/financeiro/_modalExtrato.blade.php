{{-- Importar extrato (OFX/PDF) na tela Saldo Bancário. Rotas extrato.analisar / extrato.conciliar / extrato.lancar. --}}
{{-- Modal "Importar extrato": lê OFX/PDF do banco escolhido, concilia o que já existe no sistema e lança (tarifas...) o que falta, sem sair da tela.
     Rotas: POST saldo-bancario/extrato/{analisar,conciliar,lancar}. Evite neste texto as palavras que o script de modais usa para tratar a janela como "do financeiro". --}}
<div class="modal fade schmitt-managed-modal schmitt-finance-modal" id="modalExtrato" tabindex="-1" role="dialog" aria-labelledby="modalExtratoTitulo" aria-hidden="true" data-backdrop="static">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalExtratoTitulo"><i class="fas fa-file-import"></i> Importar extrato — {{ trim((string) $nomeBanco) }}</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body" style="max-height:calc(100vh - 190px); overflow-y:auto">
                <style>
                    #meZona { border: 2px dashed #9fb3c8; border-radius: 8px; background: #f7fafc; padding: 22px 16px; text-align: center; cursor: pointer; transition: background .15s, border-color .15s; margin: 0; display: block; }
                    #meZona:hover, #meZona.arrastando { background: #eaf3fb; border-color: #163a5f; }
                    #meZona .fas { font-size: 30px; color: #163a5f; }
                    #meZona b { display: block; margin-top: 6px; font-size: 15px; color: #18334a; }
                    #meZona small { color: #6c7a89; }
                    #meZona.com-arquivo { border-style: solid; background: #eef8f1; border-color: #5aa77a; }
                    #meZona.com-arquivo .fas { color: #2f8f5b; }
                    #meZona.compacta { padding: 8px 14px; display: flex; align-items: center; justify-content: center; gap: 10px; }
                    #meZona.compacta .fas { font-size: 18px; }
                    #meZona.compacta b { margin: 0; font-size: 13px; }
                    #meZona.compacta small { margin: 0; }
                    .meCarregando { display: inline-block; width: 1em; height: 1em; border: 2px solid #163a5f; border-right-color: transparent; border-radius: 50%; animation: meGira .7s linear infinite; vertical-align: -2px; margin-right: 6px; }
                    @keyframes meGira { to { transform: rotate(360deg); } }
                    #meFiltros { display: flex; flex-wrap: wrap; gap: 8px; margin: 4px 0 10px; }
                    .meChip { border: 1px solid #c9d4de; background: #fff; border-radius: 8px; padding: 6px 14px; text-align: left; line-height: 1.2; cursor: pointer; min-width: 120px; }
                    .meChip:hover { background: #f4f8fb; }
                    .meChip small { display: block; color: #6c7a89; font-size: 11px; }
                    .meChip b { font-size: 18px; color: #18334a; }
                    .meChip.ativo { border-color: #163a5f; box-shadow: 0 0 0 2px rgba(22, 58, 95, .18); background: #eef4fa; }
                    .meChip.c-ok b { color: #2f8f5b; } .meChip.c-ach b { color: #1f6fb2; } .meChip.c-sem b { color: #b7791f; } .meChip.c-tar b { color: #c05621; }
                    .meChip.fixo { cursor: default; background: #fafbfc; } .meChip.fixo:hover { background: #fafbfc; }
                    #meTabelaBox { max-height: 46vh; overflow: auto; border: 1px solid #dfe7ee; border-radius: 4px; }
                    #meTabela { margin: 0; }
                    #meTabela thead th { position: sticky; top: 0; z-index: 1; }
                    #meTabela tr.l-conc { background: #f1faf4; } #meTabela tr.l-tar { background: #fff8e8; }
                    .meSit { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 11px; background: #eef1f4; color: #52606d; }
                    .meSit.ok { background: #d9f2e3; color: #1f6b43; } .meSit.ach { background: #dbeafe; color: #1e56a0; } .meSit.tar { background: #ffe8c2; color: #9c4a0f; }
                </style>
                <label for="meArquivo" id="meZona">
                    <span class="fas fa-file-upload"></span>
                    <b id="meZonaTitulo">Arraste o extrato aqui ou clique para escolher</b>
                    <small id="meZonaDica">OFX (recomendado) ou PDF, até 8 MB. A análise começa assim que o arquivo é escolhido.</small>
                    <input type="file" id="meArquivo" accept=".ofx,.pdf,application/pdf" style="display:none">
                </label>
                <div class="d-flex justify-content-between align-items-center mt-2 mb-1 fonte-10">
                    <span class="text-muted" id="meInfo"></span>
                    <button type="button" id="meAnalisar" class="btn btn-outline-primary btn-sm" style="display:none"><span class="fas fa-sync-alt"></span> Analisar de novo</button>
                </div>

                <div id="meAvisos"></div>
                <div id="meFiltros" class="fonte-10" style="display:none"></div>

                <div id="meTabelaBox" style="display:none">
                    <table class="table table-bordered table-condensed fonte-10" id="meTabela">
                        <thead>
                            <tr>
                                <th width="2%"><input type="checkbox" id="meTodos" title="Marcar/desmarcar as linhas que aparecem"></th>
                                <th width="8%">Data</th>
                                <th>Descrição do extrato</th>
                                <th width="9%">Doc.</th>
                                <th width="11%" class="text-right">Valor</th>
                                <th width="30%">No sistema</th>
                                <th width="9%">Ação</th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

            </div>
            <div class="modal-footer">
                @if ($podeLancar)
                    <button type="button" id="meLancarMarcados" class="btn btn-outline-success" disabled><span class="fas fa-plus-circle"></span> Lançar marcados</button>
                @endif
                <button type="button" id="meConciliar" class="btn btn-success" disabled><span class="fas fa-thumbs-up"></span> Conciliar marcados</button>
                <button type="button" class="btn btn-danger sair" data-dismiss="modal"><span class="fa fa-door-open"></span> Sair</button>
            </div>
        </div>
    </div>
</div>
