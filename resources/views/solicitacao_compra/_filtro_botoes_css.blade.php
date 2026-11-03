<style>
/* Botoes Filtrar / Limpar filtros das listagens de solicitacoes (classes proprias). */
.filtro-botoes{display:flex;align-items:center;gap:6px;flex-wrap:nowrap;white-space:nowrap;position:relative;top:-5px}
.filtro-botoes .btn{display:inline-flex;align-items:center;justify-content:center;height:38px;padding:6px 10px;font-size:13px;line-height:1;white-space:nowrap}
.filtro-botoes .btn .fas{margin-right:4px}
.filtro-botoes .btn-limpar-filtros{background:#fff;border:1px solid #6c757d;color:#495057}
.filtro-botoes .btn-limpar-filtros:hover,.filtro-botoes .btn-limpar-filtros:focus{background:#f1f3f5;color:#212529}
/* Lista do Chosen dentro dos filtros (ex.: Obra): mesma escala de fonte dos campos e largura que acompanha o texto. */
#form-filtros-solicitacao .chosen-container{font-size:11px}
#form-filtros-solicitacao .chosen-container .chosen-drop{width:max-content!important;min-width:100%;max-width:340px;box-shadow:0 6px 18px rgba(0,0,0,.12)}
#form-filtros-solicitacao .chosen-container .chosen-search input[type=text]{height:26px;font-size:11px;padding:2px 24px 2px 6px}
#form-filtros-solicitacao .chosen-container .chosen-results{max-height:220px}
#form-filtros-solicitacao .chosen-container .chosen-results li{font-size:11px;line-height:1.35;padding:5px 9px;white-space:nowrap}
</style>
