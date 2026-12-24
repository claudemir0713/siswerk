@push('styles')
<style>
.nfe-page { max-width: 1400px; }
.nfe-page .nfe-topo { display: flex; align-items: center; flex-wrap: wrap; gap: 14px; padding: 18px 22px; margin-bottom: 16px; border-radius: 16px; color: #fff; background: linear-gradient(120deg, #123d5c 0%, #1b5f8a 100%); box-shadow: 0 8px 24px rgba(18, 61, 92, .18); }
.nfe-page .nfe-topo-icone { width: 48px; height: 48px; border-radius: 13px; display: flex; align-items: center; justify-content: center; font-size: 20px; background: rgba(255, 255, 255, .14); }
.nfe-page .nfe-topo-texto { flex: 1; min-width: 220px; }
.nfe-page .nfe-topo small { display: block; text-transform: uppercase; letter-spacing: .09em; font-size: 11px; font-weight: 600; opacity: .75; }
.nfe-page .nfe-topo h4 { margin: 2px 0 0; color: #fff; font-weight: 700; }
.nfe-page .nfe-topo h4 span { display: inline-block; margin-left: 8px; padding: 3px 11px; border-radius: 20px; font-size: 13px; font-weight: 600; vertical-align: middle; background: rgba(255, 255, 255, .16); }
.nfe-page .nfe-btn-topo { color: #fff; border: 1px solid rgba(255, 255, 255, .35); border-radius: 10px; font-weight: 600; }
.nfe-page .nfe-btn-topo:hover { color: #123d5c; background: #fff; }

.nfe-page .nfe-aviso { display: flex; align-items: center; gap: 12px; padding: 12px 16px; margin-bottom: 12px; border: 1px solid #cfe4f7; border-radius: 12px; background: #eef7fe; color: #1d4f75; }
.nfe-page .nfe-aviso > .fas { font-size: 18px; color: #2b87c8; }

.nfe-page .nfe-nota { --cor: #1a9b62; display: flex; align-items: center; flex-wrap: wrap; gap: 16px; padding: 16px 20px; margin-bottom: 16px; background: #fff; border: 1px solid #e3eaf1; border-left: 5px solid var(--cor); border-radius: 14px; box-shadow: 0 4px 16px rgba(27, 43, 61, .06); }
.nfe-page .nfe-nota-cancelada { --cor: #7b8794; }
.nfe-page .nfe-nota-rascunho { --cor: #d89016; }
.nfe-page .nfe-nota-erro { --cor: #d94752; }
.nfe-page .nfe-nota-selo { width: 42px; height: 42px; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: #fff; background: var(--cor); }
.nfe-page .nfe-nota-info { flex: 1; min-width: 260px; }
.nfe-page .nfe-nota-titulo { font-size: 16px; font-weight: 700; color: var(--cor); }
.nfe-page .nfe-tag { display: inline-block; margin-left: 6px; padding: 2px 9px; border-radius: 20px; font-size: 11px; font-weight: 600; color: #506276; background: #eef2f6; }
.nfe-page .nfe-tag-teste { color: #8a5a00; background: #fdf0d5; }
.nfe-page .nfe-chave { display: flex; align-items: center; gap: 6px; margin-top: 3px; font-family: SFMono-Regular, Consolas, monospace; font-size: 12.5px; color: #6f7f90; word-break: break-word; }
.nfe-page .nfe-copiar { border: 0; background: none; color: #6f7f90; padding: 2px 6px; border-radius: 6px; cursor: pointer; }
.nfe-page .nfe-copiar:hover { background: #eef2f6; color: #123d5c; }
.nfe-page .nfe-nota-acoes { display: flex; flex-wrap: wrap; gap: 8px; }
.nfe-page .nfe-nota-acoes .btn { border-radius: 9px; font-weight: 600; font-size: 13px; }
.nfe-page .nfe-btn-claro { color: #2c4258; background: #f2f5f9; border: 1px solid #dce4ec; }
.nfe-page .nfe-btn-claro:hover { background: #e6edf4; }
.nfe-page .nfe-btn-perigo { color: #c43843; background: #fff; border: 1px solid #f1c4c8; }
.nfe-page .nfe-btn-perigo:hover { color: #fff; background: #d94752; border-color: #d94752; }

.nfe-page .nfe-card { background: #fff; border: 1px solid #e3eaf1; border-radius: 14px; padding: 20px 22px; margin-bottom: 16px; box-shadow: 0 4px 16px rgba(27, 43, 61, .05); }
.nfe-page .nfe-card > header { display: flex; align-items: center; gap: 12px; padding-bottom: 14px; margin-bottom: 16px; border-bottom: 1px solid #eef2f6; }
.nfe-page .nfe-card > header h6 { margin: 0; font-weight: 700; color: #1b2b3d; }
.nfe-page .nfe-card > header small { color: #6f7f90; }
.nfe-page .nfe-ico { width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; color: #1b6fa8; background: #e8f3fc; }
.nfe-page label { font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #5d6e80; }
.nfe-page .form-control, .nfe-page .input-group-text { height: 42px; border-color: #dce4ec; border-radius: 9px; }
.nfe-page .form-control:focus { border-color: #2b87c8; box-shadow: 0 0 0 3px rgba(43, 135, 200, .15); }
.nfe-page .input-group-text { background: #f2f5f9; color: #5d6e80; font-weight: 700; border-radius: 9px 0 0 9px; }
.nfe-page .input-group .form-control { border-radius: 0 9px 9px 0; }
.nfe-page .nfe-valor { font-weight: 700; font-size: 17px; color: #123d5c; }
.nfe-page .chosen-container-single .chosen-single { height: 42px; line-height: 40px; border: 1px solid #dce4ec; border-radius: 9px; background: #fff; box-shadow: none; }
.nfe-page .chosen-container-single .chosen-single div b { background-position-y: 10px; }
.nfe-page .chosen-container-active.chosen-with-drop .chosen-single div b { background-position: -18px 10px; }

.nfe-page .nfe-parcelas { margin-bottom: 10px; min-width: 620px; }
.nfe-page .nfe-parcelas thead th { border: 0; background: #f5f8fb; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #5d6e80; padding: 10px; }
.nfe-page .nfe-parcelas thead th:first-child { border-radius: 9px 0 0 9px; }
.nfe-page .nfe-parcelas thead th:last-child { border-radius: 0 9px 9px 0; }
.nfe-page .nfe-parcelas td { padding: 7px 6px; vertical-align: middle; border-top: 0; border-bottom: 1px solid #eef2f6; }
.nfe-page .nfe-parcelas .form-control { height: 38px; font-size: 14px; }
.nfe-page .nfe-remover { color: #a7b4c2; border-radius: 9px; }
.nfe-page .nfe-remover:hover { color: #d94752; background: #fdecee; }
.nfe-page .nfe-add { width: 100%; color: #1b6fa8; font-weight: 600; border: 1px dashed #b9d4ea; border-radius: 10px; }
.nfe-page .nfe-add:hover { background: #eef7fe; }

.nfe-page .nfe-barra { position: sticky; bottom: 0; z-index: 5; display: flex; justify-content: flex-end; padding: 12px 16px; background: rgba(255, 255, 255, .94); border: 1px solid #e3eaf1; border-radius: 14px; box-shadow: 0 -4px 16px rgba(27, 43, 61, .07); }
.nfe-page .nfe-gerar { padding: 10px 26px; border-radius: 10px; font-weight: 700; }
.nfe-page .nfe-contador { margin-left: auto; }
.nfe-page .nfe-tabela { margin: 0; }
.nfe-page .nfe-tabela thead th { border: 0; background: #f5f8fb; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #5d6e80; padding: 10px 12px; white-space: nowrap; }
.nfe-page .nfe-tabela thead th:first-child { border-radius: 9px 0 0 9px; }
.nfe-page .nfe-tabela thead th:last-child { border-radius: 0 9px 9px 0; }
.nfe-page .nfe-tabela td { padding: 13px 12px; vertical-align: middle; border-top: 0; border-bottom: 1px solid #eef2f6; }
.nfe-page .nfe-tabela tbody tr:last-child td { border-bottom: 0; }
.nfe-page .nfe-tabela tbody tr:hover { background: #f8fbfe; }
.nfe-page .nfe-sub { display: block; font-size: 12px; color: #6f7f90; }
.nfe-page .nfe-tabela .nfe-tag { margin-left: 0; }
.nfe-page .nfe-situacao { white-space: nowrap; display: inline-flex; align-items: center; gap: 6px; padding: 4px 11px; border-radius: 20px; font-size: 12px; font-weight: 700; color: #13794b; background: #e3f6ec; }
.nfe-page .nfe-situacao-cancelada { color: #5d6875; background: #eceff2; }
.nfe-page .nfe-situacao-rascunho { color: #8a5a00; background: #fdf0d5; }
.nfe-page .nfe-situacao-erro { color: #b4303b; background: #fdecee; }
.nfe-page .nfe-acoes { display: flex; justify-content: flex-end; gap: 6px; white-space: nowrap; }
.nfe-page .nfe-acoes .btn { min-width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; border-radius: 9px; font-size: 13px; font-weight: 600; }
.nfe-page .nfe-vazio { text-align: center; color: #6f7f90; padding: 28px 12px; }
.nfe-page .nfe-vazio .fas { display: block; font-size: 30px; margin-bottom: 8px; color: #b9c7d5; }
.nfe-page .nfe-secao { margin: 8px 0 12px; font-size: 13px; font-weight: 700; color: #1b2b3d; }
.nfe-page .nfe-secao small { color: #6f7f90; margin-left: 6px; }
.nfe-page .nfe-rodape { display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; padding-top: 16px; border-top: 1px solid #eef2f6; }
.nfe-page .nfe-rodape .btn { border-radius: 10px; font-weight: 700; padding: 9px 20px; }
.nfe-page .nfe-filtros { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-bottom: 12px; }
.nfe-page .nfe-busca { position: relative; flex: 1; min-width: 260px; max-width: 520px; }
.nfe-page .nfe-busca > .fas { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #9aabbc; }
.nfe-page .nfe-busca .form-control { padding-left: 38px; }
.nfe-page .nfe-abas .btn { height: 42px; color: #2c4258; background: #f2f5f9; border: 1px solid #dce4ec; font-weight: 600; font-size: 13px; }
.nfe-page .nfe-abas .btn b { margin-left: 6px; padding: 1px 8px; border-radius: 20px; font-size: 11px; background: #dce4ec; }
.nfe-page .nfe-abas .btn.active { color: #fff; background: #1b5f8a; border-color: #1b5f8a; }
.nfe-page .nfe-abas .btn.active b { background: rgba(255, 255, 255, .22); }
.nfe-page .nfe-abas .btn:first-child { border-radius: 9px 0 0 9px; }
.nfe-page .nfe-abas .btn:last-child { border-radius: 0 9px 9px 0; }
.nfe-page .nfe-lista-unidades { max-height: 460px; overflow-y: auto; }
.nfe-page .nfe-topo-sub { margin-top: 3px; font-size: 13px; opacity: .8; }
.nfe-page .nfe-ambiente { padding: 6px 14px; border-radius: 20px; font-size: 12px; font-weight: 700; color: #6b4600; background: #fde3a7; }
.nfe-page .nfe-ambiente-producao { color: #0d5c38; background: #c9f0dc; }
.nfe-page .nfe-info { width: 26px; height: 26px; margin-left: auto; flex: 0 0 auto; border: 1px solid #dce4ec; border-radius: 50%; background: #fff; color: #8496a8; font-size: 11px; cursor: pointer; }
.nfe-page .nfe-info:hover, .nfe-page .nfe-info:focus { color: #fff; background: #1b5f8a; border-color: #1b5f8a; outline: 0; }
.nfe-page .nfe-contador ~ .nfe-info { margin-left: 4px; }
/* janela de ajuda (Swal fica no body, fora de .nfe-page) */
.swal2-popup.nfe-ajuda { padding: 0; overflow: hidden; border-radius: 20px; box-shadow: 0 24px 60px rgba(11, 34, 54, .28); }
.swal2-popup.nfe-ajuda .swal2-header { display: none; }
.swal2-popup.nfe-ajuda .swal2-content, .swal2-popup.nfe-ajuda #swal2-content { display: block; margin: 0; padding: 0; text-align: left; font-weight: 400; }
.swal2-popup.nfe-ajuda .swal2-close { z-index: 2; top: 14px; right: 14px; width: 32px; height: 32px; border-radius: 50%; font-size: 24px; line-height: 32px; color: #fff; background: rgba(255, 255, 255, .14); }
.swal2-popup.nfe-ajuda .swal2-close:hover { color: #123d5c; background: #fff; }
.nfe-ajuda .nfe-ajuda-topo { display: flex; align-items: center; gap: 16px; padding: 24px 62px 24px 28px; color: #fff; background: linear-gradient(120deg, #123d5c 0%, #1b5f8a 100%); }
.nfe-ajuda .nfe-ajuda-icone { flex: 0 0 auto; width: 50px; height: 50px; border-radius: 14px; display: flex; align-items: center; justify-content: center; font-size: 21px; background: rgba(255, 255, 255, .15); }
.nfe-ajuda .nfe-ajuda-topo h3 { text-align: left; margin: 0; color: #fff; font-size: 20px; font-weight: 700; line-height: 1.25; }
.nfe-ajuda .nfe-ajuda-topo p { text-align: left; margin: 3px 0 0; font-size: 13px; opacity: .8; }
.nfe-ajuda .nfe-passos { list-style: none; margin: 0; padding: 24px 28px 4px; }
.nfe-ajuda .nfe-passos li { position: relative; display: flex; gap: 16px; padding-bottom: 14px; }
.nfe-ajuda .nfe-passos li:not(:last-child)::before { content: ""; position: absolute; left: 18px; top: 40px; bottom: 2px; width: 2px; border-radius: 2px; background: #dce8f3; }
.nfe-ajuda .nfe-passo-num { flex: 0 0 auto; width: 38px; height: 38px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 15px; font-weight: 700; color: #1b6fa8; background: #e8f3fc; }
.nfe-ajuda .nfe-passo-caixa { flex: 1; padding: 11px 16px; border: 1px solid #e3eaf1; border-radius: 12px; background: #f8fbfe; font-size: 13.5px; line-height: 1.55; color: #506276; }
.nfe-ajuda .nfe-passo-caixa strong { display: block; margin-bottom: 2px; font-size: 14.5px; font-weight: 700; color: #1b2b3d; }
.nfe-ajuda .nfe-passo-caixa b { color: #1b2b3d; }
.nfe-ajuda .nfe-chip { display: inline-block; padding: 0 9px; border-radius: 20px; font-size: 12px; font-weight: 700; white-space: nowrap; }
.nfe-ajuda .nfe-chip-vendido { color: #13794b; background: #e3f6ec; }
.nfe-ajuda .nfe-chip-emitir { color: #fff; background: #12a89d; }
.nfe-ajuda .nfe-chip-preencher { color: #8a5a00; background: #fdf0d5; }
.swal2-popup.nfe-ajuda .swal2-actions { margin: 0; padding: 8px 28px 24px; }
.swal2-popup.nfe-ajuda .nfe-ajuda-ok { width: 100%; height: 46px; border: 0; border-radius: 12px; font-size: 15px; font-weight: 700; color: #fff; background: linear-gradient(120deg, #1b5f8a 0%, #2b87c8 100%); box-shadow: 0 8px 18px rgba(27, 95, 138, .25); cursor: pointer; }
.swal2-popup.nfe-ajuda .nfe-ajuda-ok:hover { filter: brightness(1.08); }
.swal2-popup.nfe-ajuda .nfe-ajuda-ok:focus { outline: 0; box-shadow: 0 0 0 3px rgba(43, 135, 200, .35); }
@media (max-width: 480px) {
    .nfe-ajuda .nfe-ajuda-topo { padding-left: 18px; }
    .nfe-ajuda .nfe-ajuda-icone { display: none; }
    .nfe-ajuda .nfe-passos { padding-left: 18px; padding-right: 18px; }
    .swal2-popup.nfe-ajuda .swal2-actions { padding-left: 18px; padding-right: 18px; }
}
.nfe-page .nfe-filtro { flex: 0 1 210px; min-width: 180px; }
.nfe-page .nfe-filtro-largo { flex-basis: 270px; }
.nfe-page .nfe-tabela tr.nfe-oculta { display: none; }
.nfe-page .nfe-guias { display: flex; flex-wrap: wrap; gap: 6px; padding: 6px; margin-bottom: 16px; background: #fff; border: 1px solid #e3eaf1; border-radius: 14px; box-shadow: 0 4px 16px rgba(27, 43, 61, .05); }
.nfe-page .nfe-guias button { flex: 1; display: inline-flex; align-items: center; justify-content: center; gap: 8px; height: 46px; border: 0; border-radius: 10px; background: transparent; color: #506276; font-size: 14.5px; font-weight: 700; cursor: pointer; }
.nfe-page .nfe-guias button:hover { background: #f2f5f9; }
.nfe-page .nfe-guias button.active { color: #fff; background: #1b5f8a; }
.nfe-page .nfe-guias button b { padding: 1px 9px; border-radius: 20px; font-size: 12px; color: #2c4258; background: #e6edf4; }
.nfe-page .nfe-guias button.active b { color: #fff; background: rgba(255, 255, 255, .22); }
.nfe-page label .text-none { text-transform: none; }
.nfe-page .nfe-aviso-falta { border-color: #f3ddae; background: #fdf6e6; color: #6b4a06; }
.nfe-page .nfe-aviso-falta > .fas { color: #d89016; }
.nfe-page .nfe-aviso-falta .btn { border-radius: 9px; font-weight: 600; font-size: 13px; white-space: nowrap; }
.nfe-page .nfe-btn-corrigir { border: 1px solid #f3ddae; border-radius: 9px; background: #fdf0d5; color: #8a5a00; font-weight: 700; white-space: nowrap; }
.nfe-page .nfe-btn-corrigir:hover { background: #f7e2ae; color: #6b4600; }
.nfe-page .nfe-escolha { max-width: 520px; margin-bottom: 16px; }
.nfe-page .nfe-lote { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 12px; margin-bottom: 12px; border: 1px solid #e3eaf1; border-radius: 12px; background: #f8fbfe; }
.nfe-page .nfe-lote-resumo { font-size: 13px; color: #506276; }
.nfe-page .nfe-lote .btn { border-radius: 9px; font-weight: 600; font-size: 13px; }
.nfe-page .nfe-lote .btn:disabled { opacity: .45; cursor: default; }
.nfe-page .nfe-tabela .nfe-marca { width: 42px; text-align: center; }
.nfe-page .nfe-marca input { width: 17px; height: 17px; vertical-align: middle; cursor: pointer; }
.swal2-popup .nfe-lote-falhas { max-height: 260px; overflow-y: auto; margin: 12px 0 0; padding: 0; list-style: none; text-align: left; font-size: 13px; line-height: 1.5; }
.swal2-popup .nfe-lote-falhas li { padding: 8px 12px; margin-bottom: 6px; border-radius: 9px; background: #fdf3e1; color: #5d4a1f; }
.swal2-popup .nfe-lote-falhas b { display: block; color: #1b2b3d; }
.nfe-page .nfe-carregando { color: #1b5f8a; font-weight: 600; font-size: 13px; margin-bottom: 12px; }
.nfe-page .nfe-grade { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 12px; max-height: 560px; overflow-y: auto; padding: 2px; }
.nfe-page .nfe-esqueleto { height: 148px; border-radius: 12px; background: linear-gradient(90deg, #f1f4f8 25%, #e6ecf3 40%, #f1f4f8 55%); background-size: 300% 100%; animation: nfe-brilho 1.2s linear infinite; }
@keyframes nfe-brilho { from { background-position: 100% 0; } to { background-position: 0 0; } }
.nfe-page .nfe-unidade { --cor: #d94752; display: flex; flex-direction: column; padding: 14px 16px; background: #fff; border: 1px solid #e3eaf1; border-top: 3px solid var(--cor); border-radius: 12px; transition: box-shadow .15s, transform .15s; }
.nfe-page .nfe-unidade:hover { transform: translateY(-2px); box-shadow: 0 8px 20px rgba(27, 43, 61, .1); }
.nfe-page .nfe-unidade-rascunho { --cor: #d89016; }
.nfe-page .nfe-unidade-ok { --cor: #1a9b62; }
.nfe-page .nfe-unidade-topo { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.nfe-page .nfe-unidade-topo b { font-size: 16px; color: #1b2b3d; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.nfe-page .nfe-unidade-nome { font-size: 13.5px; color: #2c4258; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.nfe-page .nfe-unidade-botoes { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.nfe-page .nfe-unidade-botoes .btn { flex: 1; white-space: nowrap; border-radius: 9px; font-weight: 600; font-size: 13px; }
html.nfe-janela .schmitt-topbar, html.nfe-janela .schmitt-sidebar, html.nfe-janela .schmitt-overlay, html.nfe-janela .nfe-so-pagina { display: none !important; }
html.nfe-janela .schmitt-body { padding-top: 0 !important; }
html.nfe-janela .schmitt-main { margin-left: 0 !important; min-height: 100vh; }
html.nfe-janela .schmitt-wrapper { min-height: 100vh; padding: 4px 8px !important; }
/* acima da barra (1200) e do menu (1100) do sistema */
.nfe-modal.modal { z-index: 1310 !important; }
body.nfe-modal-aberto .modal-backdrop { z-index: 1300 !important; }
.nfe-modal .modal-dialog { max-width: min(1300px, 96vw); margin: 2vh auto; }
.nfe-modal .modal-content { height: 96vh; border: 0; border-radius: 16px; overflow: hidden; }
.nfe-modal .modal-header { align-items: center; padding: 10px 18px; border-bottom: 1px solid #e3eaf1; }
.nfe-modal .modal-title { font-size: 15px; font-weight: 700; color: #1b2b3d; }
.nfe-modal .modal-body { position: relative; padding: 0; background: #f3f6f9; }
.nfe-modal iframe { width: 100%; height: 100%; border: 0; display: block; }
.nfe-modal .nfe-modal-carregando { position: absolute; top: 0; right: 0; bottom: 0; left: 0; display: flex; align-items: center; justify-content: center; gap: 10px; color: #1b5f8a; font-weight: 600; background: #f3f6f9; }
.nfe-modal .nfe-modal-carregando.d-none { display: none !important; }
.nfe-page .nfe-unidade-falta { margin-top: 8px; text-align: center; font-size: 12px; font-weight: 600; color: #8a5a00; cursor: help; }
.nfe-page .nfe-abas-nota .btn { padding: 0 18px; }
.nfe-page .nfe-resumo { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 14px; }
.nfe-page .nfe-resumo > div { --cor: #1b5f8a; padding: 14px 16px; background: #fff; border: 1px solid #e3eaf1; border-left: 4px solid var(--cor); border-radius: 12px; }
.nfe-page .nfe-resumo small { display: block; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #6f7f90; }
.nfe-page .nfe-resumo b { display: block; margin: 2px 0; font-size: 19px; color: #1b2b3d; }
.nfe-page .nfe-resumo span { font-size: 12px; color: #6f7f90; }
.nfe-page .nfe-resumo .nfe-resumo-ok { --cor: #1a9b62; }
.nfe-page .nfe-resumo .nfe-resumo-aberto { --cor: #d89016; }
.nfe-page .nfe-tabela-recebimentos { background: #fff; }
.nfe-page .nfe-mes { width: 170px; flex: 0 0 auto; }
.nfe-page .nfe-lote { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; margin-bottom: 12px; }
.nfe-page .nfe-lote label { font-size: 13px; text-transform: none; letter-spacing: 0; color: #2c4258; cursor: pointer; }
.nfe-page .nfe-lote-total { flex: 1; font-size: 13px; color: #6f7f90; }
.nfe-page .nfe-lote .btn { border-radius: 9px; font-weight: 600; }
.nfe-page .nfe-lote .btn b { margin-left: 6px; padding: 1px 8px; border-radius: 20px; font-size: 11px; background: rgba(255, 255, 255, .25); }
.swal2-popup .nfe-opcao-intro { margin: 0 0 14px; font-size: 14px; color: #5d6e80; }
.swal2-popup .nfe-opcoes { display: grid; gap: 10px; text-align: left; }
.swal2-popup .nfe-opcao { position: relative; display: block; margin: 0; cursor: pointer; }
.swal2-popup .nfe-opcao input { position: absolute; opacity: 0; }
.swal2-popup .nfe-opcao-corpo { display: block; padding: 12px 44px 12px 16px; border: 1.5px solid #dce4ec; border-radius: 12px; background: #fff; transition: border-color .15s, background .15s, box-shadow .15s; }
.swal2-popup .nfe-opcao:hover .nfe-opcao-corpo { border-color: #9bc2e0; }
.swal2-popup .nfe-opcao-corpo b { display: block; font-size: 15px; color: #1b2b3d; }
.swal2-popup .nfe-opcao-corpo span { display: block; margin-top: 2px; font-size: 13px; color: #44586c; }
.swal2-popup .nfe-opcao-corpo small { display: block; margin-top: 4px; font-size: 11.5px; color: #8496a8; }
.swal2-popup .nfe-opcao-marca { position: absolute; top: 50%; right: 14px; transform: translateY(-50%); font-size: 20px; color: #dce4ec; }
.swal2-popup .nfe-opcao input:checked + .nfe-opcao-corpo { border-color: #1b5f8a; background: #eef7fe; box-shadow: 0 0 0 3px rgba(43, 135, 200, .15); }
.swal2-popup .nfe-opcao input:checked ~ .nfe-opcao-marca { color: #1b5f8a; }
.swal2-popup .nfe-opcao input:focus-visible + .nfe-opcao-corpo { outline: 2px solid #2b87c8; }
.nfe-page .nfe-informado { display: flex; align-items: center; gap: 10px; }
.nfe-page .nfe-informado .nfe-sub { margin-top: 3px; white-space: nowrap; }
.nfe-page .nfe-badge { margin-left: 4px; padding: 1px 7px; border-radius: 20px; font-size: 11px; background: rgba(255, 255, 255, .25); }
.nfe-modal-envios .modal-content { height: auto; max-height: 92vh; }
.nfe-modal-envios .modal-body { padding: 18px 20px; overflow-y: auto; background: #fff; max-width: none; }
.nfe-envios-cab { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; }
.nfe-envios-cab .btn { border-radius: 9px; font-weight: 600; }
/* botões da tabela Notas: mesma altura, mesma largura por linha, ícones num grupo só */
.nfe-page .nfe-ambiente-nota { margin-top: 3px; padding-left: 2px; }
.nfe-page .nfe-tabela .nfe-col-acoes { position: sticky; right: 0; width: 1%; white-space: nowrap; background: #fff; }
.nfe-page .nfe-tabela thead th.nfe-col-acoes { background: #f5f8fb; }
.nfe-page .nfe-tabela tbody tr:hover td.nfe-col-acoes { background: #f8fbfe; }
.nfe-page .nfe-acoes-notas { align-items: center; gap: 10px; }
.nfe-page .nfe-principal { display: flex; gap: 8px; width: 238px; }
.nfe-page .nfe-acoes-notas .btn { height: 34px; border-radius: 8px; box-shadow: none; transition: background .15s, color .15s, border-color .15s; }
.nfe-page .nfe-acoes-notas .nfe-b { flex: 1; padding: 0 10px; font-size: 12.5px; font-weight: 600; white-space: nowrap; }
.nfe-page .nfe-b-enviar { color: #fff; background: #1b5f8a; border: 1px solid #1b5f8a; }
.nfe-page .nfe-b-enviar:hover { color: #fff; background: #144a6d; border-color: #144a6d; }
.nfe-page .nfe-b-suave { color: #1b5f8a; background: #eef6fc; border: 1px solid #cfe2f1; }
.nfe-page .nfe-b-suave:hover { color: #fff; background: #1b5f8a; border-color: #1b5f8a; }
.nfe-page .nfe-b-suave .nfe-badge { padding: 0 7px; border-radius: 20px; font-size: 11px; line-height: 17px; color: #1b5f8a; background: #d6e9f7; }
.nfe-page .nfe-b-suave:hover .nfe-badge { color: #fff; background: rgba(255, 255, 255, .22); }
.nfe-page .nfe-icones { display: flex; padding: 2px; gap: 2px; border: 1px solid #e3eaf1; border-radius: 10px; background: #fff; }
.nfe-page .nfe-acoes-notas .nfe-icones .btn { width: 32px; min-width: 32px; height: 30px; padding: 0; font-size: 12.5px; color: #5d6e80; background: transparent; border: 0; border-radius: 7px; }
.nfe-page .nfe-acoes-notas .nfe-icones .btn:hover { color: #1b5f8a; background: #eef6fc; }
.nfe-page .nfe-acoes-notas .nfe-icones .nfe-perigo:hover { color: #c43843; background: #fdecee; }
.nfe-page .nfe-acoes-notas .nfe-icones .nfe-vaga, .nfe-page .nfe-acoes-notas .nfe-icones .nfe-vaga:hover { visibility: hidden; }
.nfe-envios-filtros { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-bottom: 12px; }
.nfe-envios-filtros .form-control { height: 36px; border: 1px solid #dce4ec; border-radius: 9px; font-size: 13px; }
.nfe-envios-filtros .nfe-busca { position: relative; flex: 1; min-width: 240px; }
.nfe-envios-filtros .nfe-busca > .fas { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: #9aabbc; }
.nfe-envios-filtros .nfe-busca .form-control { padding-left: 36px; }
.nfe-envios-filtros select.form-control { width: auto; }
.nfe-envios-mes { display: flex; align-items: center; gap: 8px; margin: 0; white-space: nowrap; font-size: 12px; color: #6f7f90; }
.nfe-envios-mes .form-control { width: 165px; }
.nfe-envios-filtros .btn { height: 36px; border-radius: 9px; font-size: 13px; font-weight: 600; }
.nfe-envios-conta { font-size: 12.5px; color: #6f7f90; white-space: nowrap; }
/* filtros dos recebimentos: busca e período na primeira linha, listas na segunda */
.nfe-page #nfeabi-receb-filtros { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)) auto; gap: 10px 12px; }
.nfe-page #nfeabi-receb-filtros .nfe-busca { grid-column: 1 / 3; min-width: 0; max-width: none; }
.nfe-page #nfeabi-receb-filtros .nfe-periodo { grid-column: 3 / -1; grid-row: 1; justify-self: start; display: flex; align-items: center; height: 42px; padding: 0 6px 0 14px; border: 1px solid #dce4ec; border-radius: 9px; background: #fff; }
.nfe-page #nfeabi-receb-filtros .nfe-periodo:focus-within { border-color: #2b87c8; box-shadow: 0 0 0 3px rgba(43, 135, 200, .15); }
.nfe-page #nfeabi-receb-filtros .nfe-periodo label { margin: 0; font-size: 11px; font-weight: 700; color: #8496a8; }
.nfe-page #nfeabi-receb-filtros .nfe-periodo .form-control { width: 205px; height: 36px; border: 0; box-shadow: none; background: transparent; padding: 0 8px; }
.nfe-page #nfeabi-receb-filtros .nfe-periodo .form-control + label { padding: 0 2px 0 12px; border-left: 1px solid #e3eaf1; line-height: 24px; }
.nfe-page #nfeabi-receb-filtros .nfe-filtro { min-width: 0; max-width: none; }
@media (max-width: 1100px) {
    .nfe-page #nfeabi-receb-filtros { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .nfe-page #nfeabi-receb-filtros .nfe-busca, .nfe-page #nfeabi-receb-filtros .nfe-periodo { grid-column: 1 / -1; grid-row: auto; }
    .nfe-page #nfeabi-receb-filtros .nfe-periodo .form-control { flex: 1; width: auto; min-width: 0; }
    .nfe-page #nfeabi-receb-filtros .nfe-periodo { justify-self: stretch; }
}
.nfe-page .nfe-grupos { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 4px; justify-self: start; padding: 4px; background: #f2f5f9; border-radius: 11px; }
.nfe-page .nfe-grupos .btn { height: 34px; padding: 0 14px; border: 0; border-radius: 8px; font-size: 13px; font-weight: 600; color: #506276; background: transparent; box-shadow: none; }
.nfe-page .nfe-grupos .btn:hover { color: #1b5f8a; background: #e4ecf4; }
.nfe-page .nfe-grupos .btn.active { color: #fff; background: #1b5f8a; }
.nfe-page .nfe-grupos .btn b { margin-left: 6px; padding: 0 8px; border-radius: 20px; font-size: 11px; line-height: 17px; display: inline-block; color: #506276; background: #dce4ec; }
.nfe-page .nfe-grupos .btn.active b { color: #fff; background: rgba(255, 255, 255, .24); }
.nfe-page #nfeabi-receb-filtros .nfe-busca, .nfe-page #nfeabi-receb-filtros .nfe-periodo { grid-row: 2; }
@media (max-width: 1100px) { .nfe-page #nfeabi-receb-filtros .nfe-busca, .nfe-page #nfeabi-receb-filtros .nfe-periodo { grid-row: auto; } }
.nfe-page label.nfe-check { display: inline-flex; align-items: center; gap: 6px; text-transform: none; letter-spacing: 0; font-size: 13.5px; font-weight: 600; color: #2c4258; cursor: pointer; }
</style>
@endpush

