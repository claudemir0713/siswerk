{{-- Visual dos modais de dados da nota (unidade e pendências da NF-e ABI). --}}
<style>
    /* acima do cabeçalho e do menu lateral fixos (até 1200); o fundo escuro logo abaixo e o aviso (SweetAlert) por cima */
    .modal.modal-dados-nota { z-index: 1310 !important; }
    body.nota-aberta .modal-backdrop { z-index: 1300 !important; }
    body.nota-aberta .modal-backdrop.show { opacity: .55 !important; background: #0b1f31 !important; backdrop-filter: blur(3px); }
    .swal2-container { z-index: 1400 !important; }

    .modal-dados-nota .modal-content { background: #fff !important; border: 0 !important; border-radius: 18px !important; box-shadow: 0 30px 80px rgba(8,28,45,.35); }
    .modal-dados-nota .modal-header { display: flex; align-items: center; gap: 14px; padding: 18px 24px !important; border-radius: 18px 18px 0 0; background: #fff !important; border-bottom: 1px solid #eef2f6; }
    .modal-dados-nota .nota-icone { flex: 0 0 46px; height: 46px; display: flex; align-items: center; justify-content: center; border-radius: 13px; background: linear-gradient(135deg, #12a5a0, #0d6f80); color: #fff; font-size: 19px; box-shadow: 0 8px 18px rgba(13,127,128,.28); }
    .modal-dados-nota .nota-cabecalho { min-width: 0; }
    .modal-dados-nota .modal-title { margin: 0; color: #122f48; font-size: 18px; font-weight: 700; line-height: 1.25; }
    .modal-dados-nota .modal-header small { display: block; margin-top: 3px; color: #718399; font-size: 12px; }
    .modal-dados-nota .modal-header .close { flex: 0 0 36px; height: 36px; margin: 0 0 0 auto; padding: 0; border-radius: 10px; background: #f1f5f9; color: #5b7186; font-size: 22px; line-height: 1; opacity: 1; text-shadow: none; transition: .15s; }
    .modal-dados-nota .modal-header .close:hover { background: #fdecec; color: #c0392b; }

    .modal-dados-nota .modal-body { padding: 18px 24px; background: #f6f8fb; }
    .modal-dados-nota .nota-bloco { margin-bottom: 12px; padding: 16px 18px; background: #fff; border: 1px solid #e7edf3; border-radius: 14px; box-shadow: 0 2px 8px rgba(23,63,95,.04); }
    .modal-dados-nota .nota-bloco:last-child { margin-bottom: 0; }
    .modal-dados-nota .nota-bloco > .row:only-child { margin-bottom: -1rem; }
    .modal-dados-nota h6 { color: #122f48; font-size: 14px; }
    .modal-dados-nota h6 b::before { content: ''; display: inline-block; width: 4px; height: 14px; margin-right: 9px; border-radius: 3px; background: #0d7f80; vertical-align: -2px; }
    .modal-dados-nota label { margin-bottom: 5px; color: #51677c; font-size: 12px; font-weight: 700; }
    .modal-dados-nota thead th { border: 0; border-bottom: 1px solid #e7edf3; color: #718399; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
    .modal-dados-nota td { border-top: 0; vertical-align: middle; }

    .modal-dados-nota .form-control { height: 42px !important; min-height: 42px; padding: 8px 13px; border: 1px solid #d5e0ea; border-radius: 10px; background: #fff; color: #1f3448; font-size: 14px; transition: border-color .15s, box-shadow .15s; }
    .modal-dados-nota .form-control:hover { border-color: #b5c8d9; }
    .modal-dados-nota .form-control:focus { border-color: #0d8f8c; box-shadow: 0 0 0 4px rgba(13,143,140,.14); }
    .modal-dados-nota .form-control.pend-ajustado { border-color: #e0a526; background: #fff8e6; }
    .modal-dados-nota .input-group .form-control { border-radius: 10px 0 0 10px; }
    .modal-dados-nota .input-group-append .btn { border-radius: 0 10px 10px 0; }
    .modal-dados-nota .chosen-container { font-size: 14px; text-align: left; }
    .modal-dados-nota .chosen-single { height: 42px !important; line-height: 40px !important; padding-left: 13px; border: 1px solid #d5e0ea !important; border-radius: 10px !important; background: #fff !important; box-shadow: none !important; }
    .modal-dados-nota .chosen-single div b { background-position-y: 10px; }
    .modal-dados-nota .chosen-drop { border-radius: 0 0 10px 10px; }

    .modal-dados-nota .nota-add, .modal-dados-nota .nota-remover { border-radius: 9px; }
    .modal-dados-nota .nota-total { color: #41586d; font-size: 13px; }

    .modal-dados-nota .modal-footer { padding: 14px 24px; border-radius: 0 0 18px 18px; background: #fff; border-top: 1px solid #eef2f6; }
    .modal-dados-nota .modal-footer .btn { min-width: 120px; height: 42px; display: inline-flex; align-items: center; justify-content: center; gap: 7px; border-radius: 10px; font-size: 14px; font-weight: 700; }
    .modal-dados-nota .modal-footer .btn-secondary { background: #fff; border: 1px solid #d5e0ea; color: #41586d; }
    .modal-dados-nota .modal-footer .btn-secondary:hover { background: #f1f5f9; }
    .modal-dados-nota .modal-footer .btn-success { border: 0; background: linear-gradient(135deg, #12a5a0, #0d7f80); box-shadow: 0 8px 18px rgba(13,127,128,.25); }
    .modal-dados-nota .modal-footer .btn-success:hover { filter: brightness(1.07); }

    @media (max-width: 575px) {
        .modal-dados-nota .modal-header, .modal-dados-nota .modal-body, .modal-dados-nota .modal-footer { padding-left: 14px !important; padding-right: 14px !important; }
        .modal-dados-nota .modal-footer .btn { flex: 1; min-width: 0; }
    }
</style>
