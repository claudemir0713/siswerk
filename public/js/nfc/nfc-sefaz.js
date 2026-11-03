/* /nfc: certificado digital A1 e "Buscar na SEFAZ" (jQuery/AJAX, SweetAlert acima dos modais). */
jQuery(function ($) {
    var $btnCert = $('#btnSefazCert'), $btnBusca = $('#btnSefazBusca');
    if (!$btnCert.length) { return; }
    var BASE = (typeof url !== 'undefined' && url) ? url : '';
    var $mc = $('#modalNfcCert'), $ms = $('#modalNfcSefaz'), STATUS = null, ocupado = false;

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function brl(v) { return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function dt(s) { return s ? s.substr(8, 2) + '/' + s.substr(5, 2) + '/' + s.substr(0, 4) : ''; }
    function dth(s) { return s ? dt(s) + ' ' + s.substr(11, 5) : ''; }
    function cnpj(c) { return c && c.length === 14 ? c.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5') : (c || ''); }
    function erros(xhr) { var j = xhr && xhr.responseJSON; return (j && j.erros) ? j.erros : ['Falha de comunicação com o servidor.']; }
    function swalErro(t, m) { return Swal.fire({ title: t, type: 'error', icon: 'error', html: '<div style="text-align:left">' + $.map(m, function (x) { return '<div>' + esc(x) + '</div>'; }).join('') + '</div>' }); }
    function ok(r) { return r && (r.value || r.isConfirmed); }
    function get(rota, dados) { return $.ajax({ url: BASE + rota, type: 'GET', dataType: 'json', data: dados || {} }); }
    function post(rota, d, extra) { return $.ajax($.extend({ url: BASE + rota, type: 'POST', dataType: 'json', data: d }, extra || {})); }

    /* ------------------------- estado dos botoes ------------------------- */
    function aplicaStatus(s) {
        STATUS = s;
        var pode = s.configurado && s.valido;
        // sem certificado valido o botao continua clicavel: leva ao cadastro do certificado (botao morto confunde)
        $btnBusca.toggleClass('nfm-inativo', !pode).attr('title', pode ? 'Consultar documentos recebidos na SEFAZ' : ((s.motivo || 'Nenhum certificado A1 válido.') + ' Clique para cadastrar o certificado.'));
        $btnCert.html('<i class="fas fa-' + (pode ? 'lock' : 'unlock') + '"></i> Certificado A1' + (s.configurado && !s.valido ? ' (vencido)' : ''));
        $btnCert.toggleClass('nfm-btn-ok', pode);
    }
    function carregaStatus() { return get('/nfc/sefaz/status').done(aplicaStatus); }
    carregaStatus();

    function cartao(s) {
        if (!s.configurado) { return '<div class="sf-status aviso"><b>Nenhum certificado cadastrado.</b><small>Envie o certificado A1 (e-CNPJ) da empresa para consultar a SEFAZ.</small></div>'; }
        var cls = !s.valido ? 'erro' : (s.dias_restantes <= 30 ? 'aviso' : 'ok');
        return '<div class="sf-status ' + cls + '"><b>' + esc(s.titular) + '</b>' +
            '<small>CNPJ ' + esc(cnpj(s.cnpj)) + ' · ' + (s.ambiente === 2 ? 'Homologação' : 'Produção') + '</small>' +
            '<small>Válido até ' + dt(s.valido_ate) + (s.valido ? ' (' + s.dias_restantes + ' dia(s) restantes)' : ' — <b>VENCIDO</b>') + '</small></div>';
    }

    /* ------------------------- certificado ------------------------- */
    $btnCert.on('click', function () { $mc.modal('show'); });
    $mc.on('show.bs.modal', function () {
        $('#cxArquivo').val(''); $('#cxSenha').val('');
        carregaStatus().done(function (s) {
            $('#cxStatus').html(cartao(s));
            $('#cxRemover').toggle(!!s.configurado);
            if (s.configurado) { $('#cxAmbiente').val(String(s.ambiente)); }
        });
    });
    $('#cxSalvar').on('click', function () {
        if (ocupado) { return; }
        var arq = $('#cxArquivo')[0].files[0], senha = $('#cxSenha').val();
        if (!arq) { swalErro('Certificado', ['Selecione o arquivo .pfx ou .p12.']); return; }
        if (!senha) { swalErro('Certificado', ['Informe a senha do certificado.']); return; }
        var fd = new FormData(); fd.append('certificado', arq); fd.append('senha', senha); fd.append('ambiente', $('#cxAmbiente').val());
        ocupado = true; var $b = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Validando...');
        post('/nfc/sefaz/certificado', fd, { processData: false, contentType: false })
            .done(function (s) {
                $('#cxSenha').val(''); $('#cxArquivo').val(''); aplicaStatus(s); $('#cxStatus').html(cartao(s)); $('#cxRemover').show();
                schmittSwalAposModal($mc, { type: 'success', icon: 'success', title: 'Certificado validado', html: esc(s.titular) + '<br>Válido até ' + dt(s.valido_ate) + ' (' + s.dias_restantes + ' dias).' });
            })
            .fail(function (xhr) { $('#cxSenha').val(''); swalErro('Certificado não aceito', erros(xhr)); })
            .always(function () { ocupado = false; $b.prop('disabled', false).html('<i class="fas fa-check"></i> Validar e salvar'); });
    });
    $('#cxRemover').on('click', function () {
        Swal.fire({ title: 'Remover o certificado?', text: 'A consulta à SEFAZ ficará indisponível até cadastrar outro certificado. Os XMLs já recebidos continuam salvos.', type: 'warning', icon: 'warning', showCancelButton: true, confirmButtonText: 'Remover', cancelButtonText: 'Voltar' }).then(function (r) {
            if (!ok(r)) { return; }
            post('/nfc/sefaz/certificado/remover', {}).done(function (s) { aplicaStatus(s); $('#cxStatus').html(cartao(s)); $('#cxRemover').hide(); });
        });
    });

    /* ------------------------- documentos da SEFAZ ------------------------- */
    var PAG = { pagina: 1, paginas: 1, total: 0 }, DOCS = [], SEL = {}, timerBusca = null;

    $btnBusca.on('click', function () {
        if (!STATUS) { carregaStatus().done(function () { $btnBusca.trigger('click'); }); return; }   // clique antes do status chegar: espera e repete
        if (STATUS.configurado && STATUS.valido) { $ms.modal('show'); return; }
        Swal.fire({ title: STATUS.configurado ? 'Certificado vencido' : 'Certificado A1 necessário', text: (STATUS.motivo || '') + ' Cadastre o certificado A1 da empresa para consultar a SEFAZ.', type: 'info', icon: 'info', confirmButtonText: 'Cadastrar certificado', showCancelButton: true, cancelButtonText: 'Agora não' }).then(function (r) {
            if (ok(r)) { $mc.modal('show'); }
        });
    });
    $ms.on('show.bs.modal', function () { SEL = {}; PAG.pagina = 1; $('#sfDocs').html('<tr><td colspan="7" class="sf-vazio"><i class="fas fa-spinner fa-spin"></i> Carregando…</td></tr>'); atualizaSel(); lista(); });

    function filtros() {
        return { busca: $.trim($('#sfBusca').val()), de: $('#sfDe').val(), ate: $('#sfAte').val(), ocultar: String($('#sfOcultar').attr('data-ocultar')) === '1' ? 1 : 0 };
    }
    function statusSefaz(s) {
        var h;
        if (!s || !s.configurado) { h = '<div class="sf-status aviso"><b>Certificado não cadastrado.</b></div>'; }
        else if (!s.valido) { h = '<div class="sf-status erro"><b>' + esc(s.motivo) + '</b></div>'; }
        else {
            h = '<div class="sf-status ' + (s.liberada ? 'ok' : 'aviso') + '"><b>' + (s.liberada ? 'Consulta liberada' : 'Próxima consulta às ' + dth(s.proxima_consulta)) + '</b>' +
                '<small>Último NSU ' + esc(s.ultimo_nsu) + ' de ' + esc(s.max_nsu) + (s.ultima_consulta ? ' · última consulta ' + dth(s.ultima_consulta) : ' · nunca consultado') + (s.ultimo_status ? ' · ' + esc(s.ultimo_status) : '') + '</small></div>';
        }
        $('#sfStatus').html(h);
        $('#sfConsultar').prop('disabled', !(s && s.configurado && s.valido && s.liberada)).attr('title', s && !s.liberada ? 'A SEFAZ limita a frequência das consultas' : '');
    }
    var reqLista = 0;
    function lista() {
        var q = $.extend({ pagina: PAG.pagina, por_pagina: 50 }, filtros()), minha = ++reqLista;   // resposta antiga nao sobrescreve a mais recente
        return get('/nfc/sefaz/documentos', q).done(function (r) {
            if (minha !== reqLista) { return; }
            DOCS = r.documentos; PAG = { pagina: r.pagina, paginas: r.paginas, total: r.total };
            statusSefaz(r.status_cert); aplicaStatus(r.status_cert); renderLista();
        }).fail(function (xhr) { $('#sfDocs').html('<tr><td colspan="7" class="sf-vazio">' + esc(erros(xhr)[0]) + '</td></tr>'); });
    }
    /* a SEFAZ so aceita a ciencia ate 10 dias apos a emissao (rejeicao 596) */
    function vencida(d) {
        var t = d.emissao ? Date.parse(String(d.emissao).replace(' ', 'T')) : NaN;
        return !isNaN(t) && (Date.now() - t) > 10 * 86400000;
    }
    function selecionavel(d) { return !d.completo && !d.manifestacao && !d.nfc_id && d.chave && !vencida(d); }
    function renderLista() {
        $('#sfDocs').html(DOCS.length ? $.map(DOCS, function (d) {
            var sit = d.nfc_id ? '<span class="sf-badge ok">Importada</span>' : (d.completo ? '<span class="sf-badge info">XML completo</span>' : '<span class="sf-badge manual">Resumo</span>' + (d.manifestacao && !vencida(d) ? ' <span class="sf-badge warn">Ciência registrada</span>' : ''));
            var acao = d.nfc_id ? '<a class="btn btn-outline-secondary btn-sm sf-mini" href="' + BASE + '/nfc/editar/' + d.nfc_id + '" title="Abrir a nota"><i class="far fa-edit"></i> Nota</a>'
                : (d.completo ? '<button type="button" class="btn btn-success btn-sm sf-mini sf-importar" data-chave="' + d.chave + '" title="Importar para Notas de Compra"><i class="fa fa-file-import"></i> Importar</button>'
                    : (vencida(d) && !d.completo ? '<small class="text-muted" title="A SEFAZ só aceita a ciência até 10 dias após a emissão. Baixe o XML no Portal da NF-e ou peça ao fornecedor e use Importar XML.">Prazo da ciência expirado (10 dias)</small>'
                    : d.manifestacao ? '<small class="text-muted">Aguardando XML</small> <button type="button" class="btn btn-outline-primary btn-sm sf-mini sf-buscar" data-chave="' + d.chave + '" title="Pedir este XML à SEFAZ pela chave"><i class="fas fa-download"></i> Buscar XML</button>' : '<button type="button" class="btn btn-outline-primary btn-sm sf-mini sf-ciencia" data-chave="' + d.chave + '" title="Registrar ciência da operação"><i class="fas fa-eye"></i> Ciência</button>'));
            var chk = selecionavel(d) ? '<input type="checkbox" class="sf-sel" data-chave="' + d.chave + '"' + (SEL[d.chave] ? ' checked' : '') + '>' : '';
            return '<tr><td class="sf-chk">' + chk + '</td><td>' + dt(d.emissao) + '</td><td><b>' + esc(d.emitente || '—') + '</b><small class="sf-chave">' + esc(cnpj(d.cnpj)) + '</small></td>' +
                '<td>' + esc(d.numero || '') + '<small class="sf-chave">' + esc(d.chave || '') + '</small></td><td class="r">' + brl(d.valor) + '</td><td>' + sit + '</td><td class="sf-acao">' + acao + '</td></tr>';
        }).join('') : '<tr><td colspan="7" class="sf-vazio">Nenhum documento para os filtros. Use “Consultar SEFAZ” para buscar novos.</td></tr>');
        $('#sfPager').html(PAG.total ? '<span>' + PAG.total.toLocaleString('pt-BR') + ' documento(s) · página ' + PAG.pagina + ' de ' + PAG.paginas + '</span>' +
            '<span class="sf-pag-btns"><button type="button" class="btn btn-outline-secondary btn-sm" id="sfPrev"' + (PAG.pagina <= 1 ? ' disabled' : '') + '><i class="fas fa-chevron-left"></i></button> ' +
            '<button type="button" class="btn btn-outline-secondary btn-sm" id="sfNext"' + (PAG.pagina >= PAG.paginas ? ' disabled' : '') + '><i class="fas fa-chevron-right"></i></button></span>' : '');
        var pagSel = $('.sf-sel'), marcados = pagSel.filter(':checked').length;
        $('#sfSelPagina').prop('checked', pagSel.length > 0 && marcados === pagSel.length).prop('disabled', !pagSel.length);
        atualizaSel();
    }
    $ms.on('click', '#sfPrev', function () { PAG.pagina--; lista(); });
    $ms.on('click', '#sfNext', function () { PAG.pagina++; lista(); });

    /* filtros: busca com atraso, datas e botao de ocultar/mostrar importadas */
    $('#sfBusca').on('input', function () { clearTimeout(timerBusca); timerBusca = setTimeout(function () { PAG.pagina = 1; lista(); }, 350); });
    $('#sfDe, #sfAte').on('change', function () { PAG.pagina = 1; lista(); });
    $('#sfOcultar').on('click', function () {
        var oculta = String($(this).attr('data-ocultar')) !== '1';
        $(this).attr('data-ocultar', oculta ? '1' : '0').html('<i class="far fa-' + (oculta ? 'check-' : '') + 'square"></i> ' + (oculta ? 'Ocultando já importadas' : 'Mostrando todas'));
        PAG.pagina = 1; lista();
    });
    $('#sfLimpar').on('click', function () { $('#sfBusca, #sfDe, #sfAte').val(''); PAG.pagina = 1; lista(); });

    /* ------------------------- selecao em lote ------------------------- */
    function qtdSel() { return Object.keys(SEL).length; }
    function atualizaSel() {
        var n = qtdSel();
        $('#sfLote').toggle(n > 0 || $('.sf-sel').length > 0);
        $('#sfSelInfo').text(n ? n + ' nota(s) selecionada(s)' : 'Marque os resumos para registrar a ciência em lote');
        $('#sfSelLimpar').toggle(n > 0);
        $('#sfCienciaLote').prop('disabled', !n).html('<i class="fas fa-eye"></i> Registrar ciência nas selecionadas' + (n ? ' (' + n + ')' : ''));
    }
    $ms.on('change', '.sf-sel', function () {
        var c = $(this).data('chave'); if (this.checked) { SEL[c] = 1; } else { delete SEL[c]; }
        var pagSel = $('.sf-sel'); $('#sfSelPagina').prop('checked', pagSel.length === pagSel.filter(':checked').length);
        atualizaSel(); ofereceFiltro();
    });
    $('#sfSelPagina').on('change', function () {
        var marca = this.checked;
        $('.sf-sel').each(function () { this.checked = marca; var c = $(this).data('chave'); if (marca) { SEL[c] = 1; } else { delete SEL[c]; } });
        atualizaSel(); ofereceFiltro();
    });
    /* "selecionar todos do filtro": busca no servidor as chaves de todos os resumos pendentes do filtro (ate 1000) */
    function ofereceFiltro() {
        var pagSel = $('.sf-sel');
        if (!(pagSel.length && pagSel.length === pagSel.filter(':checked').length && PAG.paginas > 1)) { $('#sfSelFiltro').hide(); return; }
        $('#sfSelFiltro').text('Selecionar todos os resumos pendentes do filtro (' + PAG.total.toLocaleString('pt-BR') + ' documentos, até 1.000)').show();
    }
    $('#sfSelFiltro').on('click', function (e) {
        e.preventDefault();
        get('/nfc/sefaz/documentos', $.extend({ so_chaves: 1 }, filtros())).done(function (r) {
            $.each(r.chaves, function (i, c) { SEL[c] = 1; });
            $('.sf-sel').prop('checked', true); atualizaSel(); $('#sfSelFiltro').hide();
            if (r.total_chaves > r.chaves.length) { Swal.fire({ type: 'info', icon: 'info', title: 'Limite de 1.000', text: r.chaves.length + ' de ' + r.total_chaves + ' resumos foram selecionados. Refine o filtro ou repita depois.' }); }
        });
    });
    $('#sfSelLimpar').on('click', function (e) { e.preventDefault(); SEL = {}; $('.sf-sel, #sfSelPagina').prop('checked', false); atualizaSel(); $('#sfSelFiltro').hide(); });

    /* ciencia em lote: confirma, envia em blocos de 10 com progresso e resume o resultado */
    $('#sfCienciaLote').on('click', function () {
        var chaves = Object.keys(SEL), n = chaves.length;
        if (!n || ocupado) { return; }
        Swal.fire({ title: 'Registrar ciência em ' + n + ' nota(s)?', type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Registrar ciência', cancelButtonText: 'Voltar',
            html: 'A ciência da operação é enviada à SEFAZ, uma nota por vez, assinada com o certificado da empresa.<br>Depois consulte a SEFAZ novamente para receber os XMLs completos.' }).then(function (r) {
            if (!ok(r)) { return; }
            ocupado = true;
            var feitas = [], falhas = {}, ignoradas = 0, interrompido = null, i = 0;
            Swal.fire({ title: 'Registrando ciência…', html: '<span id="sfProg">0 / ' + n + '</span>', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); } });
            (function proximo() {
                if (i >= n || interrompido) { fim(); return; }
                var bloco = chaves.slice(i, i + 10);
                post('/nfc/sefaz/manifestar-lote', { chaves: bloco }).done(function (res) {
                    feitas = feitas.concat(res.registradas); ignoradas += res.ignoradas.length; $.extend(falhas, res.falhas); interrompido = res.interrompido;
                    i += bloco.length; $('#sfProg').text(Math.min(i, n) + ' / ' + n); proximo();
                }).fail(function (xhr) { interrompido = erros(xhr)[0]; fim(); });
            })();
            function fim() {
                ocupado = false;
                $.each(feitas, function (k, c) { delete SEL[c]; });
                var nf = Object.keys(falhas).length;
                var h = '<b>' + feitas.length + '</b> ciência(s) registrada(s)' + (ignoradas ? ', ' + ignoradas + ' já registrada(s)' : '') + (nf ? ', <b>' + nf + '</b> rejeitada(s)' : '') + '.';
                if (nf) { h += '<div style="text-align:left;max-height:160px;overflow:auto;font-size:12px;margin-top:8px">' + $.map(falhas, function (m, c) { return '<div><code>' + esc(c.substr(25, 9).replace(/^0+/, '')) + '</code> ' + esc(m) + '</div>'; }).join('') + '</div>'; }
                if (interrompido) { h += '<div style="margin-top:8px;color:#a8323d">Interrompido: ' + esc(interrompido) + '</div>'; }
                else if (feitas.length) { h += '<div style="margin-top:8px">Consulte a SEFAZ novamente para receber os XMLs completos.</div>'; }
                Swal.fire({ title: interrompido ? 'Lote interrompido' : 'Lote concluído', html: h, type: interrompido || nf ? 'warning' : 'success', icon: interrompido || nf ? 'warning' : 'success' });
                lista();
            }
        });
    });

    /* ------------------------- consultar / ciencia unica / importar ------------------------- */
    /* a SEFAZ entrega ate ~300 documentos por rodada; enquanto houver NSU pendente (ultimo < maximo) a consulta continua sozinha */
    $('#sfConsultar').on('click', function () {
        if (ocupado) { return; }
        ocupado = true; var $b = $(this).prop('disabled', true);
        var tot = { resNFe: 0, procNFe: 0, eventos: 0 }, rodada = 0, ultimo = null, falhou = false;
        function rotulo() { $b.html('<i class="fas fa-spinner fa-spin"></i> Consultando… ' + (rodada ? '(rodada ' + rodada + ')' : '')); }
        function fim(r) {
            ocupado = false; $b.html('<i class="fas fa-cloud-download-alt"></i> Consultar SEFAZ');
            PAG.pagina = 1; lista();
            if (falhou) { return; }
            var n = tot.resNFe + tot.procNFe + tot.eventos, pendente = ultimo && ultimo.max_nsu > ultimo.ultimo_nsu;
            var html = (n ? tot.resNFe + ' resumo(s), ' + tot.procNFe + ' XML(s) completo(s), ' + tot.eventos + ' evento(s) (cancelamentos, cartas de correção etc.).<br>' : '') + esc((ultimo && (ultimo.aviso || ultimo.status)) || '');
            if (pendente) { html += '<br><b>Ainda há documentos pendentes na SEFAZ</b> (NSU ' + esc(ultimo.ultimo_nsu) + ' de ' + esc(ultimo.max_nsu) + '). Clique em Consultar novamente.'; }
            else if (tot.procNFe === 0) { html += '<br><small>Se você registrou ciência há pouco, a SEFAZ pode levar de alguns minutos a algumas horas para liberar o XML completo.</small>'; }
            Swal.fire({ type: n ? 'success' : 'info', icon: n ? 'success' : 'info', title: n ? 'Consulta concluída' : 'Nada novo', html: html });
        }
        (function passo() {
            rodada++; rotulo();
            post('/nfc/sefaz/consultar', {}).done(function (r) {
                tot.resNFe += r.novos.resNFe; tot.procNFe += r.novos.procNFe; tot.eventos += r.novos.eventos; ultimo = r;
                var maisDocs = !r.aviso && String(r.max_nsu) > String(r.ultimo_nsu) && (r.novos.resNFe + r.novos.procNFe + r.novos.eventos) > 0;
                if (maisDocs && rodada < 8) { passo(); } else { fim(r); }
            }).fail(function (xhr) {
                falhou = true;
                if (xhr.responseJSON && xhr.responseJSON.status_cert) { statusSefaz(xhr.responseJSON.status_cert); }
                swalErro('Consulta à SEFAZ', erros(xhr)); fim();
            });
        })();
    });

    $ms.on('click', '.sf-ciencia', function () {
        var chave = $(this).data('chave');
        Swal.fire({ title: 'Registrar ciência da operação?', html: 'Informa à SEFAZ que a empresa tem ciência desta NF-e e libera o download do XML completo.<br><small>' + esc(chave) + '</small>', type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Registrar ciência', cancelButtonText: 'Voltar' }).then(function (r) {
            if (!ok(r)) { return; }
            post('/nfc/sefaz/manifestar', { chave: chave }).done(function () {
                Swal.fire({ type: 'success', icon: 'success', title: 'Ciência registrada', text: 'Consulte a SEFAZ novamente para receber o XML completo.' });
                lista();
            }).fail(function (xhr) { swalErro('Manifestação não registrada', erros(xhr)); });
        });
    });

    $ms.on('click', '.sf-buscar', function () {
        var chave = $(this).data('chave'), $b = $(this).prop('disabled', true);
        post('/nfc/sefaz/buscar-chave', { chave: chave }).done(function (r) {
            $b.prop('disabled', false);
            if (r.xml) {
                Swal.fire({ type: 'success', icon: 'success', title: 'XML recebido', text: 'Use "Importar" na nota para conferir e lançar.' });
            } else {
                Swal.fire({ type: 'info', icon: 'info', title: 'A SEFAZ ainda não liberou o XML', html: 'Resposta da SEFAZ: <b>' + esc(r.cStat + ' - ' + r.motivo) + '</b><br><small>Documentos devolvidos: ' + esc((r.recebidos && r.recebidos.length) ? r.recebidos.join(', ') : 'nenhum') + '</small><br><br>A SEFAZ devolveu só o resumo, ou seja, não considera a ciência válida. Reenviar a ciência desta nota e ver a resposta dela?', showCancelButton: true, confirmButtonText: 'Reenviar ciência', cancelButtonText: 'Fechar' }).then(function (x) {
                    if (!ok(x)) { return; }
                    post('/nfc/sefaz/manifestar', { chave: chave }).done(function (m) {
                        Swal.fire({ type: 'info', icon: 'info', title: 'Resposta ao evento de ciência', html: '<b>' + esc(m.cStat + ' - ' + m.motivo) + '</b>' });
                    }).fail(function (xhr2) { swalErro('Ciência não aceita pela SEFAZ', erros(xhr2)); });
                });
            }
            lista();
        }).fail(function (xhr) { $b.prop('disabled', false); swalErro('Busca do XML', erros(xhr)); });
    });

    $ms.on('click', '.sf-importar', function () {
        var chave = $(this).data('chave'), $b = $(this).prop('disabled', true);
        post('/nfc/sefaz/importar', { chave: chave }).done(function (r) {
            // o script de empilhamento de modais limpa backdrops em setTimeout 0 depois do hidden: abre o proximo so depois disso
            $ms.one('hidden.bs.modal', function () { setTimeout(function () { if (window.nfcXmlAbrirComResposta) { window.nfcXmlAbrirComResposta(r); } }, 80); });
            $ms.modal('hide');
        }).fail(function (xhr) { $b.prop('disabled', false); swalErro('XML não pôde ser importado', erros(xhr)); });
    });
});
