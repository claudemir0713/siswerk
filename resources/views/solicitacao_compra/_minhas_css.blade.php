<style>
/* Somente a tela /solicitacao-compra/minhas (classes proprias; nao altera estilos globais). */
.minhas-scroll{width:100%;max-width:100%;overflow-x:hidden}
.tabela-minhas{width:100%;max-width:100%;min-width:0;table-layout:fixed;border-collapse:collapse}
.tabela-minhas th{font-size:11px;padding:12px 5px;white-space:nowrap;line-height:1.15;vertical-align:middle}
.tabela-minhas th.mi-nr{white-space:normal}
.tabela-minhas td{padding:12px 6px;vertical-align:middle}
.tabela-minhas .mi-cod{width:5%;text-align:center}
.tabela-minhas .mi-nr{width:8%;text-align:center}
.tabela-minhas .mi-data{width:9%;text-align:center;white-space:nowrap}
.tabela-minhas .mi-nec{width:10%;text-align:center;white-space:nowrap}
.tabela-minhas .mi-cc{width:20%;text-align:left;white-space:nowrap;font-size:11px;overflow:visible}
.tabela-minhas .mi-itens{width:5%;text-align:center}
.tabela-minhas .mi-status{width:13%;text-align:center;white-space:nowrap}
.tabela-minhas .mi-acao{width:16%;text-align:left;white-space:nowrap}
.tabela-minhas .status-badge{display:inline-flex;align-items:center;justify-content:center;gap:3px;padding:4px 6px;font-size:8px;font-weight:700;line-height:1;white-space:nowrap;border-radius:12px}
.tabela-minhas .status-badge .fas{font-size:8px;margin-right:0}
.tabela-minhas .acoes-minhas{display:flex;align-items:center;justify-content:flex-start;flex-wrap:nowrap;gap:3px;width:100%;white-space:nowrap}
.tabela-minhas .acoes-minhas .btn{padding:5px 7px;font-size:12px;line-height:1;white-space:nowrap}
.tabela-minhas .acoes-minhas .btn .fas{font-size:11px;margin-right:3px}
/* Abaixo de 1800px o conteudo util e menor (menu lateral): Acao precisa de ~245px para os 3 botoes, entao os percentuais sao redistribuidos. */
@media (max-width:1799px){
  .tabela-minhas .mi-cod{width:4.5%}
  .tabela-minhas .mi-nr{width:7%}
  .tabela-minhas .mi-data{width:8.5%}
  .tabela-minhas .mi-nec{width:9.5%}
  .tabela-minhas .mi-cc{width:17.5%;font-size:10px}
  .tabela-minhas .mi-itens{width:4.5%}
  .tabela-minhas .mi-status{width:12%}
  .tabela-minhas .mi-acao{width:24%}
}
/* Ate 1399px (ex.: 1280): Acao ~27% e Centro de Custo 21,5%; Observacao encolhe (reticencias + title); cabecalho em 10px. */
@media (max-width:1399px){
  .tabela-minhas th{font-size:10px;padding:12px 3px}
  .tabela-minhas .mi-cod{width:4%}
  .tabela-minhas .mi-nr{width:7.5%}
  .tabela-minhas .mi-data{width:8%}
  .tabela-minhas .mi-nec{width:9%}
  .tabela-minhas .mi-cc{width:21.5%}
  .tabela-minhas .mi-itens{width:4%}
  .tabela-minhas .mi-status{width:11.5%}
  .tabela-minhas .mi-acao{width:27%}
}
/* Observacao em linha propria abaixo da solicitacao; listras por grupo (tbody) para nao quebrar com a linha extra. */
.tabela-minhas.table-striped tbody tr{background:#fff}
.tabela-minhas.table-striped tbody.mi-grupo:nth-of-type(odd) tr{background:rgba(0,0,0,.05)}
.tabela-minhas tr.mi-obs-linha td{background:#eef2f5;padding:6px 10px;font-size:11px;text-align:left;white-space:normal;word-break:break-word;overflow-wrap:anywhere;border-top:0;border-bottom:16px solid #fff}
@media (max-width:1199px){
  .minhas-scroll{overflow-x:auto}
  .tabela-minhas{min-width:1100px}
}
</style>
