/* Apuração CBS (débitos e créditos). Tudo por AJAX (jQuery); avisos em SweetAlert (UI.aviso/UI.confirmar).
 * Toda ação que chama o servidor mostra o indicador "processando" e bloqueia clique duplo. Regras e validações são do servidor. */
(function ($) {
    'use strict';

    var C = window.CBS;
    if (!C || !C.instalado) { return; }

    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    function br(n) { return n == null || n === '' ? '' : Number(n).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function dt(s) { return s ? String(s).slice(8, 10) + '/' + String(s).slice(5, 7) + '/' + String(s).slice(0, 4) : ''; }
    function dth(s) { return s ? dt(s) + ' ' + String(s).slice(11, 16) : ''; }
    function val(id) { return $.trim($(id).val()); }
    function cnpjFmt(d) { d = String(d || '').replace(/\D/g, ''); return d.length === 14 ? d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5') : d; }

    var SIT = { ENVIADA: 'azul', PENDENTE: 'amar', EM_PROCESSAMENTO: 'amar', CONCLUIDA: 'azul', IMPORTADA: 'verd', ERRO: 'verm', EXPIRADA: 'cinza' };
    var timer = null;

    /* ---------- AJAX ---------- */
    function msgErro(xhr) {
        var j = xhr.responseJSON || {};
        if (j.mensagem) { return j.mensagem; }
        if (j.errors) { return j.errors[Object.keys(j.errors)[0]][0]; }
        if (xhr.status === 403) { return 'Você não tem permissão para esta operação.'; }
        if (xhr.status === 419) { return 'Sessão expirada. Atualize a página.'; }
        if (xhr.status === 429) { return 'Muitas tentativas seguidas. Aguarde um instante.'; }
        return 'Erro inesperado (HTTP ' + xhr.status + ').';
    }
    function chamar(metodo, url, dados) {
        return $.ajax({
            url: url, method: metodo, dataType: 'json', data: metodo === 'GET' ? dados : JSON.stringify(dados || {}), contentType: metodo === 'GET' ? undefined : 'application/json',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') }
        });
    }
    function processando(texto) {
        Swal.fire({ title: texto, text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); } });
    }
    function falha(xhr) { return Swal.fire({ type: 'error', title: 'Não foi possível concluir', text: msgErro(xhr), confirmButtonColor: '#163a5f' }); }
    /** Roda uma ação do servidor com "processando", bloqueia clique duplo no botão e mostra o resultado. */
    function acao($btn, texto, url, dados, aoConcluir) {
        if ($btn.prop('disabled')) { return; }
        $btn.prop('disabled', true);
        processando(texto);
        chamar('POST', url, dados).done(function (r) {
            UI.aviso('success', 'Pronto', r.mensagem || 'Concluído.');
            if (aoConcluir) { aoConcluir(r); }
            carregarAba(abaAtual());
        }).fail(falha).always(function () { $btn.prop('disabled', false); });
    }

    /* ---------- abas ---------- */
    function abaAtual() { return $('#cbsAbas .nav-link.active').data('aba'); }
    function abrirAba(aba) {
        $('#cbsAbas .nav-link').removeClass('active').filter('[data-aba="' + aba + '"]').addClass('active');
        $('.cbs-pane').prop('hidden', true);
        $('#pane-' + aba).prop('hidden', false);
        carregarAba(aba);
    }
    function carregarAba(aba) {
        if (aba === 'credencial') { return carregarResumo(); }
        if (aba === 'resumo') { return carregarResumo(); }
        if (aba === 'itens') { return carregarItens(); }
        if (aba === 'solicitacoes') { return carregarSolicitacoes(); }
    }

    /* ---------- resumo ---------- */
    function kpi(rotulo, valor, cls) { return '<div class="cbs-kpi ' + (cls || '') + '"><small>' + rotulo + '</small><b>' + valor + '</b></div>'; }
    function carregarResumo() {
        chamar('GET', C.url.dados + '/resumo').done(function (r) {
            var cred = r.credencial || {}, tot = { d: 0, c: 0 };
            $.each(r.competencias, function (_, l) { tot.d += l.debito.saldo; tot.c += l.credito.saldo; });
            $('#cbsKpis').html(
                kpi('Credencial Receita', cred.configurada ? 'Configurada' : 'Não cadastrada', cred.configurada ? 'verd' : 'verm') +
                kpi('Consultas hoje', 'Débitos ' + r.cota.debito + '/' + r.cota.limite + ' · Créditos ' + r.cota.credito + '/' + r.cota.limite, r.cota.debito >= r.cota.limite || r.cota.credito >= r.cota.limite ? 'amar' : '') +
                kpi('Em andamento', r.em_andamento + ' consulta(s)', r.em_andamento ? 'amar' : '') +
                kpi('Última importação', r.ultima_atualizacao ? dth(r.ultima_atualizacao) : '—'));
            var h = '';
            $.each(r.competencias, function (_, l) {
                h += '<tr><td><b>' + esc(l.pa) + '</b></td><td class="num">' + br(l.debito.apurado) + '</td><td class="num">' + br(l.debito.saldo) + '</td><td class="num">' + br(l.credito.apurado) +
                    '</td><td class="num">' + br(l.credito.saldo) + '</td><td class="num pagar ' + (l.a_pagar > 0 ? 'pos' : 'neg') + '">' + br(l.a_pagar) + '</td></tr>';
            });
            $('#cbsResumo').html(h || '<tr><td colspan="6" class="cbs-vazio">Nenhuma apuração importada ainda. Use "Consultar Receita".</td></tr>');
            if (cred.configurada) {
                $('#cbsCredAtual').html('Credencial atual: CNPJ <b>' + esc(cnpjFmt(cred.cnpj)) + '</b> · client_id <span class="cbs-mono">' + esc(cred.client_id) + '</span>');
            } else {
                $('#cbsCredAtual').html('<span class="text-danger">Nenhuma credencial cadastrada.</span>');
                if (!val('#kCnpj') && cred.cnpj_empresa) { $('#kCnpj').val(cnpjFmt(cred.cnpj_empresa)); }
            }
            agendar(r.em_andamento > 0);
        }).fail(function (x) { $('#cbsKpis').html('<div class="alert alert-danger" style="grid-column:1/-1">' + esc(msgErro(x)) + '</div>'); });
    }
    /* com consulta em andamento, reconfere a cada 2 min (so lê o estado local; quem fala com a Receita é o botão ou o agendador) */
    function agendar(ligar) {
        clearTimeout(timer);
        if (ligar) { timer = setTimeout(function () { if (abaAtual() !== 'credencial') { carregarAba(abaAtual()); } else { carregarResumo(); } }, 120000); }
    }

    /* ---------- documentos ---------- */
    function carregarItens() {
        chamar('GET', C.url.dados + '/itens', { tipo: $('#fTipo').val(), pa: val('#fPa'), busca: val('#fBusca'), so_saldo: $('#fSaldo').is(':checked') ? 1 : 0 }).done(function (r) {
            var h = '';
            $.each(r.itens, function (_, i) {
                h += '<tr data-id="' + i.id + '" title="Ver detalhes"><td><span class="cbs-st ' + (i.tipo === 'debito' ? 'verm' : 'verd') + '">' + (i.tipo === 'debito' ? 'Débito' : 'Crédito') + '</span></td><td>' + esc(i.pa) + '</td><td>' + esc(i.documento_nome) + '</td><td>' + esc(i.origem_nome) +
                    '</td><td>' + esc(i.emitente || cnpjFmt(i.cnpj) || '—') + (i.numero ? '<br><small class="text-muted">nº ' + esc(i.numero) + '</small>' : '') + '</td><td>' + dt(i.emissao) +'</td><td class="num">' + br(i.apurado) + '</td><td class="num">' + br(i.suspenso) + '</td><td class="num">' + br(i.extinto) + '</td><td class="num"><b>' + br(i.saldo) +
                    '</b></td><td><button class="btn btn-outline-primary btn-sm" title="Detalhes"><i class="fas fa-search-plus"></i></button></td></tr>';
            });
            $('#cbsItens').html(h || '<tr><td colspan="10" class="cbs-vazio">Nenhum documento encontrado.</td></tr>');
        }).fail(function (x) { $('#cbsItens').html('<tr><td colspan="10" class="text-danger p-3">' + esc(msgErro(x)) + '</td></tr>'); });
    }

    /* ---------- detalhe do documento ---------- */
    var CAMPOS = { 'apurado': 'Apurado', 'excedente': 'Excedente', 'inexigivel': 'Inexigível', 'suspenso': 'Suspenso', 'pgtoAntecipado': 'Pagamento antecipado', 'extinto': 'Extinto', 'saldoDevedor': 'Saldo devedor',
        'apropriacao.inapropriavel': 'Inapropriável', 'apropriacao.suspenso': 'Suspenso', 'apropriacao.prescrito': 'Prescrito', 'apropriacao.aApropriar': 'A apropriar', 'apropriacao.apropriado': 'Apropriado',
        'apropriacao.utilizacao.inutilizavel': 'Inutilizável', 'apropriacao.utilizacao.utilizado': 'Utilizado', 'apropriacao.utilizacao.restabelecido': 'Restabelecido',
        'apropriacao.utilizacao.naoUtilizado.saldoCredor': 'Saldo credor', 'apropriacao.utilizacao.naoUtilizado.pedidoRessarcimento': 'Pedido de ressarcimento' };
    function dado(rotulo, valor) { return '<div><small>' + rotulo + '</small>' + esc(valor || '—') + '</div>'; }
    function tabelaItens(itens, comCbs) {
        var h = '<div class="cbs-tab table-responsive"><table class="table table-sm"><thead><tr><th>Produto</th><th>Un.</th><th class="num">Qtd.</th><th class="num">Vl. unit.</th><th class="num">Total</th>' + (comCbs ? '<th>NCM</th><th>CFOP</th><th class="num">CBS</th>' : '') + '</tr></thead><tbody>';
        $.each(itens, function (_, p) {
            h += '<tr><td>' + esc(p.descricao || '(sem descrição)') + '</td><td>' + esc(p.und) + '</td><td class="num">' + Number(p.qtd).toLocaleString('pt-BR') + '</td><td class="num">' + br(p.vlr_unit) + '</td><td class="num">' + br(p.valor) + '</td>' +
                (comCbs ? '<td>' + esc(p.ncm) + '</td><td>' + esc(p.cfop) + '</td><td class="num">' + br(p.v_cbs) + '</td>' : '') + '</tr>';
        });
        return h + '</tbody></table></div>';
    }
    function secao(icone, titulo, extra) { return '<h6 class="sec"><i class="fas ' + icone + '"></i> ' + titulo + (extra ? ' <span>' + extra + '</span>' : '') + '</h6>'; }
    function btnCopiar(texto, rotulo) { return '<button type="button" class="cbs-copiar" data-copiar="' + esc(texto) + '" title="' + rotulo + '" aria-label="' + rotulo + '"><i class="far fa-copy"></i></button>'; }
    function vazio(icone, titulo, texto) { return '<div class="cbs-aviso"><i class="fas ' + icone + '"></i><div><b>' + titulo + '</b>' + texto + '</div></div>'; }

    function cabecalhoDoc(d, e) {
        var cnpj = cnpjFmt(e.cnpj);
        return '<div class="cbs-emit"><div class="ico"><i class="fas fa-building"></i></div><div class="quem">' +
            '<b class="' + (e.nome ? '' : 'sem') + '">' + esc(e.nome || 'Emitente não identificado') + '</b>' +
            '<span>' + (cnpj ? 'CNPJ ' + esc(cnpj) + btnCopiar(e.cnpj, 'Copiar CNPJ') : 'CNPJ não informado') +
            (e.cadastrado ? '' : ' <em class="cbs-st amar">Não cadastrado como fornecedor</em>') + '</span></div></div>';
    }
    function chaveDoc(d) {
        var grupos = String(d.chave || '').replace(/(.{4})(?=.)/g, '$1 ');
        return '<div class="cbs-chave"><div><small>Chave de acesso</small><div class="cbs-mono">' + esc(grupos) + '</div></div>' + btnCopiar(d.chave, 'Copiar chave de acesso') + '</div>';
    }
    /* agrupa pelo caminho do campo: há nomes repetidos (ex.: "Suspenso") em grupos diferentes */
    function valoresDoc(valores) {
        var h = '';
        $.each(valores, function (_, v) {
            var grupo = v.campo.indexOf('apropriacao.utilizacao.') === 0 ? 'Utilização' : (v.campo.indexOf('apropriacao.') === 0 ? 'Apropriação' : 'Apuração');
            h += '<div class="cbs-valor' + (Number(v.valor) ? '' : ' zero') + '"><em>' + grupo + '</em><small>' + esc(CAMPOS[v.campo] || v.campo) + '</small><b><i>R$</i> ' + br(v.valor) + '</b></div>';
        });
        return h ? '<div class="cbs-valores">' + h + '</div>' : '<div class="text-muted">A Receita não informou valores para este documento.</div>';
    }
    function areaXml(id, d) {
        return vazio('fa-box-open', 'Produtos indisponíveis', 'Peça o XML ao fornecedor ou baixe no portal da SEFAZ.' +
            (d.modelo === 55 ? ' <a href="https://www.nfe.fazenda.gov.br/portal/consultaRecaptcha.aspx?tipoConsulta=resumo" target="_blank" rel="noopener noreferrer">Abrir o portal da NF-e <i class="fas fa-external-link-alt"></i></a> (copie a chave acima).' : '')) +
            '<label class="cbs-drop" id="docDrop" data-id="' + id + '"><input type="file" accept=".xml" id="docXml" class="sr-only">' +
            '<i class="fas fa-cloud-upload-alt"></i><b>Arraste o XML aqui ou clique para escolher</b><small>Arquivo .xml de até 5 MB. O envio começa assim que o arquivo é escolhido.</small></label>';
    }
    function montarDetalhe(id, r) {
        var d = r.documento, h = cabecalhoDoc(d, r.emitente) +
            '<div class="cbs-dados">' + dado('Número / série', d.numero ? d.numero + (d.serie ? ' / ' + d.serie : '') : '') + dado('Emissão', dth(d.emissao)) + dado('Registro na Receita', dth(d.registro)) +
            dado('Competência', d.pa) + dado('UF', d.uf) + dado('Origem', d.origem) + '</div>' + chaveDoc(d);
        h += secao('fa-coins', 'Valores de CBS', 'informados pela Receita') + valoresDoc(r.valores);
        if (r.nota_compra) {
            var n = r.nota_compra;
            h += secao('fa-shopping-cart', 'Nota de compra no sistema') + '<div class="cbs-dados">' + dado('Nota', n.numero + (n.serie ? ' / ' + n.serie : '')) + dado('Emissão', dt(n.emissao)) + dado('Chegada', dt(n.chegada)) + dado('Total', br(n.total)) + '</div>' + tabelaItens(n.itens, false);
        } else if (d.tipo === 'credito') {
            h += secao('fa-shopping-cart', 'Nota de compra no sistema') + vazio('fa-unlink', 'Nenhuma nota vinculada', 'Não há nota de compra lançada para este documento.');
        }
        if (r.nfse_recebida) {
            var q = r.nfse_recebida;
            h += secao('fa-concierge-bell', 'NFS-e recebida', q.cancelada ? 'CANCELADA' : '') + '<div class="cbs-dados">' + dado('Prestador', q.prestador) + dado('Número', q.numero) + dado('Município', q.municipio) + dado('Competência', dt(q.competencia)) + dado('Valor', br(q.valor)) + dado('Líquido', br(q.liquido)) + '</div>' +
                '<div class="mt-2" style="white-space:pre-wrap">' + esc(q.descricao) + '</div>';
        }
        if (r.nfse) { h +=secao('fa-file-invoice', 'NFS-e emitida no sistema') + '<div class="cbs-dados">' + dado('Número', r.nfse.numero) + dado('Tomador', r.nfse.tomador) + dado('Valor', br(r.nfse.valor)) + dado('Competência', dt(r.nfse.competencia)) + '</div>'; }
        if (r.sefaz) {
            var s = r.sefaz;
            h += '<h6 class="sec">SEFAZ</h6><div class="text-muted mb-2">' + (s.ciencia ? 'Ciência da operação já registrada.' : (s.no_prazo ? 'Sem ciência. A SEFAZ aceita até 10 dias após a emissão.' : 'Sem ciência e o prazo de 10 dias já passou.')) + '</div>' +
                (s.pode_ciencia ? '<button class="btn btn-primary btn-sm mr-1 btn-sefaz" data-id="' + id + '" data-ciencia="1"><i class="fas fa-eye"></i> Dar ciência e baixar XML</button>' : '') +
                '<button class="btn btn-outline-secondary btn-sm btn-sefaz" data-id="' + id + '" data-ciencia="0"><i class="fas fa-cloud-download-alt"></i> Buscar XML na SEFAZ</button>';
        }
        if (r.xml) {
            h += secao('fa-boxes', 'Produtos do XML', esc(r.xml.origem)) + tabelaItens(r.xml.itens, true) + '<div class="text-right mt-2"><b>Total do documento: R$ ' + br(r.xml.totais.nf) + '</b></div>';
        } else if (r.aceita_xml) {
            h += secao('fa-boxes', 'Produtos') + areaXml(id, d);
        }
        $('#mDocTitulo').html('<span class="cbs-st ' + (d.tipo === 'debito' ? 'verm' : 'verd') + '">' + (d.tipo === 'debito' ? 'Débito' : 'Crédito') + '</span> ' + esc(d.modelo_nome + (d.numero ? ' nº ' + d.numero : '')));
        $('#mDocCorpo').html(h);
    }
    function copiar($b) {
        var texto = String($b.attr('data-copiar'));
        function ok() {
            $b.addClass('ok').find('i').attr('class', 'fas fa-check');
            setTimeout(function () { $b.removeClass('ok').find('i').attr('class', 'far fa-copy'); }, 1500);
        }
        function manual() {
            /* o campo temporário fica dentro do modal: fora dele o Bootstrap rouba o foco */
            var $t = $('<textarea readonly>').val(texto).css({ position: 'absolute', opacity: 0 }).appendTo($b.parent());
            $t[0].select();
            var feito = document.execCommand('copy');
            $t.remove();
            if (feito) { ok(); } else { UI.aviso('warning', 'Não foi possível copiar', texto); }
        }
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(texto).then(ok, manual); } else { manual(); }
    }
    function enviarXml(id, arq) {
        var $d = $('#docDrop');
        if (!arq || $d.hasClass('enviando')) { return; }
        if (!/\.xml$/i.test(arq.name)) { UI.aviso('warning', 'Arquivo inválido', 'Escolha o arquivo .xml do documento.'); return; }
        if (arq.size > 5 * 1024 * 1024) { UI.aviso('warning', 'Arquivo grande demais', 'O XML deve ter no máximo 5 MB.'); return; }
        var fd = new FormData();
        fd.append('arquivo', arq);
        $d.addClass('enviando');
        processando('Lendo o XML…');
        $.ajax({ url: C.url.documentos + '/' + id + '/xml', method: 'POST', data: fd, processData: false, contentType: false, dataType: 'json', headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } })
            .done(function (r) { UI.aviso('success', 'Pronto', r.mensagem); abrirDetalhe(id); carregarItens(); }).fail(falha).always(function () { $d.removeClass('enviando'); });
    }
    function abrirDetalhe(id) {
        $('#mDocTitulo').text('Carregando…');
        $('#mDocCorpo').html('<div class="cbs-vazio"><i class="fas fa-spinner fa-spin"></i> Buscando os dados do documento…</div>');
        $('#mDoc').modal('show');
        chamar('GET', C.url.documentos + '/' + id).done(function (r) { montarDetalhe(id, r); })
            .fail(function (x) { $('#mDocTitulo').text('Documento'); $('#mDocCorpo').html('<div class="text-danger">' + esc(msgErro(x)) + '</div>'); });
    }
    $('#cbsItens').on('click', 'tr[data-id]', function () { abrirDetalhe($(this).data('id')); });
    function chamarSefaz($b) {
        var id = $b.data('id'), ciencia = String($b.data('ciencia')) === '1';
        $b.prop('disabled', true);
        processando(ciencia ? 'Registrando a ciência e buscando o XML…' : 'Buscando o XML na SEFAZ…');
        chamar('POST', C.url.documentos + '/' + id + '/sefaz', { ciencia: ciencia })
            .done(function (r) { UI.aviso(r.xml ? 'success' : 'info', r.xml ? 'Pronto' : 'Aguardando a SEFAZ', r.mensagem); abrirDetalhe(id); carregarItens(); })
            .fail(function (x) { falha(x); abrirDetalhe(id); })
            .always(function () { $b.prop('disabled', false); });
    }
    $('#mDocCorpo').on('click', '.btn-sefaz', function () {
        var $b = $(this);
        if (String($b.data('ciencia')) !== '1') { chamarSefaz($b); return; }
        UI.confirmar('Registrar a ciência da operação?', 'O evento é enviado à SEFAZ em nome da empresa. Informa que você tomou conhecimento da nota, sem confirmar a compra. Se a operação não existir, registre depois o desconhecimento.', 'Dar ciência')
            .then(function (ok) { if (ok) { chamarSefaz($b); } });
    });
    $('#mDocCorpo')
        .on('click', '.cbs-copiar', function () { copiar($(this)); })
        .on('change', '#docXml', function () { var arq = this.files[0]; this.value = ''; enviarXml($('#docDrop').data('id'), arq); })
        /* soltar o arquivo fora da área não pode fazer o navegador abrir o XML e sair da tela */
        .on('dragover drop', function (e) { e.preventDefault(); })
        .on('dragover dragenter', '#docDrop', function (e) { e.preventDefault(); $(this).addClass('sobre'); })
        .on('dragleave drop', '#docDrop', function () { $(this).removeClass('sobre'); })
        .on('drop', '#docDrop', function (e) { e.preventDefault(); enviarXml($(this).data('id'), e.originalEvent.dataTransfer.files[0]); });

    /* ---------- consultas ---------- */
    function carregarSolicitacoes() {
        chamar('GET', C.url.dados + '/solicitacoes').done(function (r) {
            var h = '';
            $.each(r.solicitacoes, function (_, s) {
                h += '<tr><td>' + s.id + '</td><td>' + (s.tipo === 'debito' ? 'Débitos' : 'Créditos') + '</td><td><span class="cbs-st ' + (SIT[s.situacao] || 'cinza') + '">' + esc(s.situacao_nome) + '</span></td><td>' + dth(s.enviada_em) +
                    '</td><td class="num">' + s.itens + '</td><td class="fonte-12">' + esc(s.erro || '') + '</td><td class="text-nowrap">' +
                    (s.tem_arquivo ? '<a class="btn btn-outline-primary btn-sm mr-1" href="' + C.url.solicitacoes + '/' + s.id + '/arquivo" title="Salvar o arquivo original da Receita"><i class="fas fa-file-download"></i></a>' : '') +
                    (s.pode_baixar ? '<button class="btn btn-outline-secondary btn-sm btn-rebaixar" data-id="' + s.id + '" title="Baixar novamente da Receita (até 48 h) e reimportar"><i class="fas fa-redo"></i></button>' : '') +
                    '</td></tr>';
            });
            $('#cbsSolic').html(h || '<tr><td colspan="7" class="cbs-vazio">Nenhuma consulta enviada ainda.</td></tr>');
        }).fail(function (x) { $('#cbsSolic').html('<tr><td colspan="7" class="text-danger p-3">' + esc(msgErro(x)) + '</td></tr>'); });
    }

    /* ---------- eventos ---------- */
    $('#cbsAbas').on('click', '.nav-link', function (e) { e.preventDefault(); abrirAba($(this).data('aba')); });
    $('#fBuscar').on('click', carregarItens);
    $('#fBusca, #fPa').on('keydown', function (e) { if (e.which === 13) { carregarItens(); } });

    $('#btnConsultar').on('click', function () {
        var $b = $(this);
        UI.confirmar('Consultar a Receita?', 'Envia a consulta de débitos e de créditos. A Receita limita as consultas por dia e leva até 4 horas para responder.', 'Consultar').then(function (ok) {
            if (ok) { acao($b, 'Enviando consulta à Receita…', C.url.consultar, { tipo: 'ambos' }); }
        });
    });
    $('#btnAtualizar').on('click', function () { acao($(this), 'Atualizando consultas…', C.url.atualizar, {}); });
    $('#cbsSolic').on('click', '.btn-rebaixar', function () { acao($(this), 'Baixando o arquivo na Receita…', C.url.solicitacoes + '/' + $(this).data('id') + '/rebaixar', {}); });
    $('#kTestar').on('click', function () { acao($(this), 'Testando credencial…', C.url.testar, {}); });
    function salvarCredencial($b, validar) {
        if (!val('#kCnpj') || !val('#kId') || !$('#kSecret').val()) { UI.aviso('warning', 'Preencha os campos', 'Informe CNPJ, client_id e client_secret.'); return; }
        acao($b, validar ? 'Validando credenciais na Receita…' : 'Salvando credenciais…', C.url.credencial,
            { cnpj: val('#kCnpj'), client_id: val('#kId'), client_secret: $('#kSecret').val(), validar: validar ? 1 : 0 }, function () { $('#kSecret').val(''); $('#kId').val(''); });
    }
    $('#kSalvar').on('click', function () { salvarCredencial($(this), true); });
    $('#kSalvarSv').on('click', function () {
        var $b = $(this);
        UI.confirmar('Salvar sem validar?', 'A credencial será trocada sem confirmar na Receita se ela funciona. Depois use "Testar credencial atual".', 'Salvar mesmo assim').then(function (ok) { if (ok) { salvarCredencial($b, false); } });
    });

    carregarResumo();
})(jQuery);
