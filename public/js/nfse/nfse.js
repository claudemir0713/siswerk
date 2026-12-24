/* NFS-e (padrão nacional): notas, serviços e configuração do prestador. Tudo por AJAX (jQuery); avisos em SweetAlert (UI.aviso/UI.confirmar).
 * Toda ação que chama o servidor mostra o indicador "processando" e bloqueia clique duplo. Regras e validações são do servidor. */
(function ($) {
    'use strict';

    var N = window.NFS;
    if (!N || !N.instalado) { return; }

    function esc(s) { return $('<div>').text(s == null ? '' : s).html(); }
    function br(n) { return n == null || n === '' ? '' : Number(n).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function dt(iso) { return iso ? String(iso).slice(8, 10) + '/' + String(iso).slice(5, 7) + '/' + String(iso).slice(0, 4) : ''; }
    function val(id) { return $.trim($(id).val()); }
    function cnpjFmt(d) { d = String(d || '').replace(/\D/g, ''); return d.length === 14 ? d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/, '$1.$2.$3/$4-$5') : d; }

    var CLASSE = { rascunho: 'cinza', enviando: 'amar', emitida: 'verd', rejeitada: 'verm', cancelada: 'cinza' };
    var NOMES = { rascunho: 'Rascunho', enviando: 'Enviando', emitida: 'Emitida', rejeitada: 'Rejeitada', cancelada: 'Cancelada' };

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
    /** Mostra "processando" (sem fechar por clique fora), roda a chamada e fecha o indicador ao terminar. */
    function processando(texto, promessa) {
        Swal.fire({ title: texto, text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); } });
        return promessa.always(function () { /* quem chama decide o aviso final */ });
    }
    function falha(xhr) {
        var j = xhr.responseJSON || {}, html = '';
        if (j.erros && j.erros.length) {
            html = '<div style="text-align:left;font-size:12px;margin-top:8px;max-height:200px;overflow:auto">' + $.map(j.erros, function (e) {
                return '<div>• ' + (e.Codigo ? '<b>' + esc(e.Codigo) + '</b> ' : '') + esc(e.Descricao || e) + '</div>';
            }).join('') + '</div>';
        }
        return Swal.fire({ type: 'error', title: 'Não foi possível concluir', html: '<div>' + esc(msgErro(xhr)) + '</div>' + html, confirmButtonColor: '#163a5f' });
    }
    function sucesso(texto) { return UI.aviso('success', 'Pronto', texto); }

    /* ---------- estado ---------- */
    var ST = { configs: [], servicos: [], resumo: null };

    /* ---------- abas ---------- */
    function abrirAba(aba) {
        $('#nfsAbas .nav-link').removeClass('active').filter('[data-aba="' + aba + '"]').addClass('active');
        $('.nfs-pane').prop('hidden', true);
        $('#pane-' + aba).prop('hidden', false);
        if (aba === 'notas') {
            $('#nfsAcoes').html('<button class="btn btn-outline-secondary btn-sm mr-1" id="btnAuditar" title="Confere o cadastro de clientes: CPF/CNPJ, endereço e município (IBGE)"><i class="fas fa-user-check"></i> Auditar clientes</button>' +
                '<button class="btn btn-primary btn-sm" id="btnNovaNota"><i class="fas fa-plus"></i> Nova NFS-e</button>');
            carregarNotas();
        } else {
            $('#nfsAcoes').empty();
            if (aba === 'servicos') { carregarServicos(); } else if (aba === 'auditoria') { carregarAuditoria(1); } else { carregarConfigs(); }
        }
    }
    $('#nfsAbas').on('click', '.nav-link', function (e) { e.preventDefault(); abrirAba($(this).data('aba')); });

    /* ---------- resumo / avisos ---------- */
    function carregarResumo() {
        chamar('GET', N.url.dados + '/resumo').done(function (r) {
            ST.resumo = r;
            var c = r.certificado || {}, av = [];
            if (!c.configurado) {
                av.push('<div class="alert alert-warning py-2 fonte-12"><b>Certificado A1 não cadastrado.</b> Cadastre em <a href="' + N.url.certificado + '">Notas de Compra &gt; Certificado A1</a>; a NFS-e usa o mesmo certificado.</div>');
            } else if (!c.valido) {
                av.push('<div class="alert alert-danger py-2 fonte-12"><b>Certificado A1 vencido.</b> ' + esc(c.motivo || '') + '</div>');
            } else if (c.dias_restantes <= 30) {
                av.push('<div class="alert alert-warning py-2 fonte-12">O certificado A1 vence em <b>' + c.dias_restantes + ' dia(s)</b>.</div>');
            }
            if (!r.configurado) {
                av.push('<div class="alert alert-info py-2 fonte-12"><b>Falta configurar o prestador.</b> Abra a aba <a href="#" class="ir-config">Configuração</a> e cadastre CNPJ, município, ambiente e série.</div>');
            } else if (!r.servicos) {
                av.push('<div class="alert alert-info py-2 fonte-12"><b>Nenhum serviço cadastrado.</b> Abra a aba <a href="#" class="ir-servicos">Serviços</a> e cadastre o código de tributação e a alíquota.</div>');
            }
            if (r.ambiente === 1 && !r.producao_liberada) {
                av.push('<div class="alert alert-warning py-2 fonte-12">A configuração está em <b>Produção</b>, mas a emissão está bloqueada: edite a configuração e escolha <b>Emissão em produção: Liberada</b>.</div>');
            }
            $('#nfsAvisos').html(av.join(''));
            var k = function (rot, v, cl) { return '<div class="nfs-kpi ' + (cl || '') + '"><small>' + rot + '</small><b>' + v + '</b></div>'; };
            $('#nfsKpis').html(k('Emitidas', r.emitida, 'verd') + k('Valor emitido', 'R$ ' + br(r.valor_emitido), 'verd') + k('Rascunhos', r.rascunho, 'cinza') +
                k('Rejeitadas', r.rejeitada, r.rejeitada ? 'verm' : 'cinza') + k('Enviando', r.enviando, r.enviando ? 'amar' : 'cinza'));
        });
    }
    $(document).on('click', '.ir-config', function (e) { e.preventDefault(); abrirAba('config'); });
    $(document).on('click', '.ir-servicos', function (e) { e.preventDefault(); abrirAba('servicos'); });

    /* ---------- notas ---------- */
    function ambBadge(a) { return '<span class="nfs-amb ' + (a === 1 ? 'prod' : '') + '">' + (a === 1 ? 'PRODUÇÃO' : 'HOMOLOG.') + '</span>'; }
    function acoesNota(n) {
        var b = function (cls, ic, tip) { return '<button class="btn btn-sm btn-outline-secondary ' + cls + '" title="' + tip + '" data-id="' + n.id + '"><i class="fas ' + ic + '"></i></button> '; };
        var h = b('n-det', 'fa-search', 'Detalhes');
        if (n.status === 'rascunho' || n.status === 'rejeitada') { h += b('n-previa', 'fa-file-code', 'Prévia do XML') + '<button class="btn btn-sm btn-primary n-emitir" data-id="' + n.id + '"><i class="fas fa-paper-plane"></i> Emitir</button> '; }
        if (n.status === 'rascunho') { h += b('n-excluir', 'fa-trash', 'Excluir rascunho'); }
        if (n.status === 'enviando') { h += '<button class="btn btn-sm btn-outline-primary n-reconciliar" data-id="' + n.id + '"><i class="fas fa-sync-alt"></i> Conferir na Sefin</button> '; }
        if (n.status === 'emitida') { h += '<button class="btn btn-sm btn-outline-danger n-cancelar" data-id="' + n.id + '"><i class="fas fa-ban"></i> Cancelar</button> '; }
        return h;
    }
    function carregarNotas() {
        carregarResumo();
        chamar('GET', N.url.dados + '/notas', { status: $('#fStatus').val(), busca: val('#fBusca') }).done(function (r) {
            var h = $.map(r.notas, function (n) {
                return '<tr><td>' + esc(n.dps) + '</td><td>' + esc(n.tomador) + '<br><small class="text-muted">' + esc(cnpjFmt(n.documento)) + '</small></td><td>' + esc(n.servico || '') + '</td>' +
                    '<td>' + dt(n.competencia) + '</td><td class="num">' + br(n.valor) + '</td><td>' + esc(n.numero || '') + '</td><td>' + ambBadge(n.ambiente) + '</td>' +
                    '<td><span class="nfs-st ' + (CLASSE[n.status] || 'cinza') + '">' + esc(NOMES[n.status] || n.status) + '</span></td><td class="text-right" style="white-space:nowrap">' + acoesNota(n) + '</td></tr>';
            }).join('');
            $('#nfsNotas').html(h || '<tr><td colspan="9" class="text-center text-muted py-4">Nenhuma NFS-e. Use "Nova NFS-e" para criar o primeiro rascunho.</td></tr>');
        }).fail(falha);
    }
    $('#fFiltrar').on('click', carregarNotas);
    $('#fBusca').on('keydown', function (e) { if (e.which === 13) { carregarNotas(); } });
    $('#fStatus').on('change', carregarNotas);

    /** Acao sobre uma nota: sufixo '/emitir', '/reconciliar' ou '' (DELETE na propria nota). */
    function executaNota(id, titulo, sufixo, metodo) {
        processando(titulo, chamar(metodo, N.url.base + '/notas/' + id + sufixo)).done(function (r) {
            carregarNotas();
            Swal.fire({ type: r.ok === false ? (r.aviso ? 'warning' : 'error') : 'success', title: r.ok === false ? 'Atenção' : 'Pronto', text: r.mensagem, confirmButtonColor: '#163a5f' });
        }).fail(function (xhr) { carregarNotas(); falha(xhr); });
    }

    $(document).on('click', '.n-emitir', function () {
        var id = $(this).data('id');
        var prod = ST.resumo && ST.resumo.ambiente === 1;
        UI.confirmar('Emitir esta NFS-e?', prod ? 'Atenção: ambiente de PRODUÇÃO. A nota terá validade fiscal.' : 'Ambiente de homologação (produção restrita): a nota não tem validade fiscal.', 'Emitir').then(function (ok) {
            if (ok) { executaNota(id, 'Emitindo NFS-e…', '/emitir', 'POST'); }
        });
    });
    $(document).on('click', '.n-reconciliar', function () { executaNota($(this).data('id'), 'Conferindo na Sefin Nacional…', '/reconciliar', 'POST'); });
    $(document).on('click', '.n-excluir', function () {
        var id = $(this).data('id');
        UI.confirmar('Excluir o rascunho?', 'O número da DPS reservado não é reaproveitado.', 'Excluir').then(function (ok) {
            if (ok) { executaNota(id, 'Excluindo…', '', 'DELETE'); }
        });
    });
    $(document).on('click', '.n-cancelar', function () { $('#xId').val($(this).data('id')); $('#xCod').val('1'); $('#xMotivo').val(''); $('#mCancelar').modal('show'); });
    $('#xConfirmar').on('click', function () {
        var id = $('#xId').val(), motivo = val('#xMotivo');
        if (motivo.length < 15) { return UI.aviso('warning', 'Justificativa curta', 'Informe de 15 a 255 caracteres.'); }
        $('#mCancelar').modal('hide');
        processando('Cancelando NFS-e…', chamar('POST', N.url.base + '/notas/' + id + '/cancelar', { motivo_codigo: $('#xCod').val(), motivo: motivo })).done(function (r) {
            carregarNotas(); sucesso(r.mensagem);
        }).fail(function (xhr) { carregarNotas(); falha(xhr); });
    });

    /* ---------- detalhe / prévia ---------- */
    $(document).on('click', '.n-det', function () {
        var id = $(this).data('id');
        $('#dTitulo').text('#' + id); $('#dCorpo').html('<p class="text-muted">Carregando…</p>'); $('#mDetalhe').modal('show');
        chamar('GET', N.url.base + '/notas/' + id).done(function (n) {
            var h = '<p class="mb-1"><span class="nfs-st ' + (CLASSE[n.status] || 'cinza') + '">' + esc(NOMES[n.status] || n.status) + '</span></p>';
            if (n.chave) { h += '<p class="fonte-12 mb-1"><b>Chave de acesso:</b> <code>' + esc(n.chave) + '</code></p>'; }
            if (n.numero) { h += '<p class="fonte-12 mb-1"><b>Número da NFS-e:</b> ' + esc(n.numero) + '</p>'; }
            if (n.erros && n.erros.length) {
                h += '<div class="nfs-erros mb-2"><b>Erros</b>' + $.map(n.erros, function (e) { return '<div>• ' + (e.Codigo ? '<b>' + esc(e.Codigo) + '</b> ' : '') + esc(e.Descricao) + '</div>'; }).join('') + '</div>';
            }
            if (n.eventos && n.eventos.length) {
                h += '<h6 class="mt-3">Eventos</h6>' + $.map(n.eventos, function (e) {
                    return '<div class="fonte-12 border-bottom py-1">' + (e.tipo === '101101' ? 'Cancelamento' : esc(e.tipo)) + ' — <b>' + esc(e.status) + '</b> — ' + esc(e.motivo || '') + '</div>';
                }).join('');
            }
            h += '<div class="mt-3">';
            if (n.tem_dps) { h += '<a class="btn btn-sm btn-outline-secondary mr-1" href="' + N.url.base + '/notas/' + id + '/xml/dps"><i class="fas fa-download"></i> XML da DPS</a>'; }
            if (n.tem_nfse) { h += '<a class="btn btn-sm btn-outline-secondary" href="' + N.url.base + '/notas/' + id + '/xml/nfse"><i class="fas fa-download"></i> XML da NFS-e</a>'; }
            $('#dCorpo').html(h + '</div>');
        }).fail(function (xhr) { $('#dCorpo').html('<div class="nfs-erros">' + esc(msgErro(xhr)) + '</div>'); });
    });
    $(document).on('click', '.n-previa', function () {
        var id = $(this).data('id');
        $('#dTitulo').text('#' + id + ' — prévia'); $('#dCorpo').html('<p class="text-muted">Gerando prévia…</p>'); $('#mDetalhe').modal('show');
        chamar('GET', N.url.base + '/notas/' + id + '/previa').done(function (r) { pintarPrevia(r); }).fail(function (xhr) {
            if (xhr.responseJSON && xhr.responseJSON.mensagem) { $('#dCorpo').html('<div class="nfs-erros">' + esc(xhr.responseJSON.mensagem) + '</div>'); } else { $('#dCorpo').html('<div class="nfs-erros">' + esc(msgErro(xhr)) + '</div>'); }
        });
    });
    function pintarPrevia(r) {
        var h = '<div class="alert ' + (r.ok ? 'alert-success' : 'alert-warning') + ' py-2 fonte-12">' + esc(r.mensagem) + '</div>';
        if (r.erros && r.erros.length) { h += '<div class="nfs-erros mb-2">' + $.map(r.erros, function (e) { return '<div>• ' + esc(e) + '</div>'; }).join('') + '</div>'; }
        $('#dCorpo').html(h + '<div class="nfs-xml">' + esc(r.xml) + '</div>');
    }

    /* ---------- nova nota ---------- */
    function opcoesConfig(sel) {
        var h = $.map($.grep(ST.configs, function (c) { return +c.ativo === 1; }), function (c) {
            return '<option value="' + c.id + '">' + esc(cnpjFmt(c.cnpj)) + ' — ' + (+c.ambiente === 1 ? 'Produção' : 'Homologação') + ' — série ' + esc(c.serie) + '</option>';
        }).join('');
        $(sel).html(h);
    }
    function opcoesServico() {
        var cfg = +$('#nConfig').val();
        var lista = $.grep(ST.servicos, function (s) { return +s.ativo === 1 && +s.config_id === cfg; });
        $('#nServico').html($.map(lista, function (s) { return '<option value="' + s.id + '">' + esc(s.codigo) + ' — ' + esc(s.descricao) + '</option>'; }).join('') || '<option value="">(nenhum serviço ativo)</option>');
        infoServico();
    }
    function infoServico() {
        var s = $.grep(ST.servicos, function (x) { return +x.id === +$('#nServico').val(); })[0];
        $('#nServInfo').text(s ? 'cTribNac ' + s.c_trib_nac + (s.aliquota_iss != null ? ' • ISS ' + br(s.aliquota_iss) + '%' : '') : '');
    }
    $('#nConfig').on('change', opcoesServico);
    $('#nServico').on('change', infoServico);

    $(document).on('click', '#btnNovaNota', function () {
        chamar('GET', N.url.dados + '/servicos').done(function (r) {
            ST.configs = r.configuracoes; ST.servicos = r.servicos;
            if (!$.grep(ST.configs, function (c) { return +c.ativo === 1; }).length) { return UI.aviso('info', 'Configuração pendente', 'Cadastre antes a configuração do prestador (aba Configuração).'); }
            opcoesConfig('#nConfig'); opcoesServico();
            if (!$('#nServico').val()) { return UI.aviso('info', 'Serviço pendente', 'Cadastre antes um serviço ativo (aba Serviços).'); }
            $('#mNota input').val(''); $('#nCompet').val(N.hoje); $('#nSug').prop('hidden', true).empty();
            $('#mNota').modal('show');
        }).fail(falha);
    });

    var timerCli = null;
    $('#nBusca').on('input', function () {
        var q = val('#nBusca'); clearTimeout(timerCli);
        if (q.length < 2) { return $('#nSug').prop('hidden', true).empty(); }
        timerCli = setTimeout(function () {
            chamar('GET', N.url.clientes, { q: q }).done(function (l) {
                $('#nSug').html($.map(l, function (c) {
                    return '<div data-c=\'' + esc(JSON.stringify(c)) + '\'>' + esc(c.nome) + ' <small>' + esc(cnpjFmt(c.documento)) + '</small></div>';
                }).join('') || '<div class="text-muted">Nenhum cliente encontrado</div>').prop('hidden', false);
            });
        }, 250);
    });
    /** Preenche o tomador da nota com o cadastro do cliente (já separado em logradouro/número/complemento e com o IBGE do município). */
    function preencherTomador(c) {
        var set = function (id, v) { $(id).val(v == null ? '' : v); };
        set('#nDoc', c.documento); set('#nNome', c.nome); set('#nEmail', c.email); set('#nFone', c.fone);
        set('#nLogr', c.logradouro); set('#nNro', c.numero); set('#nCpl', c.complemento); set('#nBairro', c.bairro); set('#nCep', c.cep); set('#nMun', c.cod_municipio);
        $('#nMunNome').text(c.cod_municipio ? (c.municipio || '') + (c.uf ? '/' + c.uf : '') : (c.municipio ? c.municipio + ' — não encontrado no IBGE' : ''));
        $('#nBusca').val(c.nome);
        pintarPendNota(c);
    }
    function pintarPendNota(c) {
        var p = c.pendencias || [], tem = function (g) { return $.grep(p, function (x) { return x.gravidade === g; }).length; };
        var $b = $('#nPend');
        if (!p.length) { return $b.html('<div class="nfs-pendbox ok"><i class="fas fa-check-circle"></i> Cadastro completo: o endereço sai na nota.</div>').prop('hidden', false); }
        var msg = tem('erro') ? '<b>A nota não pode ser emitida:</b> corrija o cadastro (CPF/CNPJ ou nome).' : '<b>A nota sai sem endereço</b> (o endereço do tomador é opcional): o cadastro está incompleto.';
        $b.html('<div class="nfs-pendbox ' + (tem('erro') ? 'erro' : 'aviso') + '">' + msg + '<div class="mt-1">' + chips(p) + '</div>' +
            '<button type="button" class="btn btn-sm btn-outline-primary mt-1 k-abrir" data-cod="' + c.id + '" data-origem="nota"><i class="fas fa-user-edit"></i> Corrigir cadastro</button></div>').prop('hidden', false);
    }
    $('#nSug').on('click', 'div[data-c]', function () {
        preencherTomador(JSON.parse($(this).attr('data-c')));
        $('#nSug').prop('hidden', true).empty();
    });
    // digitar à mão no tomador solta o vínculo com o cadastro: some o aviso de pendências do cliente anterior
    $('#nBusca').on('input', function () { $('#nPend').prop('hidden', true).empty(); });
    $('#nSalvar').on('click', function () {
        var d = {
            config_id: $('#nConfig').val(), servico_id: $('#nServico').val(), competencia: val('#nCompet'), valor: val('#nValor'),
            tomador: { documento: val('#nDoc'), nome: val('#nNome'), email: val('#nEmail'), fone: val('#nFone'), logradouro: val('#nLogr'), numero: val('#nNro'),
                complemento: val('#nCpl'), bairro: val('#nBairro'), cep: val('#nCep'), cod_municipio: val('#nMun') }
        };
        if (!d.valor || !d.competencia || !d.tomador.documento || !d.tomador.nome) { return UI.aviso('warning', 'Campos obrigatórios', 'Informe competência, valor, CPF/CNPJ e nome do tomador.'); }
        $('#mNota').modal('hide');
        processando('Criando rascunho…', chamar('POST', N.url.notas, d)).done(function (r) { carregarNotas(); sucesso(r.mensagem); }).fail(function (xhr) { $('#mNota').modal('show'); falha(xhr); });
    });

    /* ---------- serviços ---------- */
    function carregarServicos() {
        chamar('GET', N.url.dados + '/servicos').done(function (r) {
            ST.configs = r.configuracoes; ST.servicos = r.servicos;
            var h = $.map(r.servicos, function (s) {
                var fed = [];
                if (s.ret_irrf_pct != null) { fed.push('IRRF ' + br(s.ret_irrf_pct) + '%'); }
                if (s.ret_csll_pct != null) { fed.push('CSLL ' + br(s.ret_csll_pct) + '%'); }
                if (s.ret_cp_pct != null) { fed.push('CP ' + br(s.ret_cp_pct) + '%'); }
                if (s.pis_cofins_cst) { fed.push('PIS/COFINS CST ' + esc(s.pis_cofins_cst)); }
                return '<tr><td>' + esc(s.codigo) + '</td><td>' + esc(s.descricao) + '</td><td>' + esc(s.c_trib_nac) + '</td><td class="num">' + (s.aliquota_iss != null ? br(s.aliquota_iss) : '') + '</td>' +
                    '<td>' + ({ 1: 'Não retido', 2: 'Pelo tomador', 3: 'Pelo intermediário' }[s.tp_ret_issqn] || '') + '</td><td>' + (fed.join(', ') || '—') + '</td><td>' + (s.ibscbs ? 'sim' : '—') + '</td>' +
                    '<td><span class="nfs-st ' + (+s.ativo ? 'verd' : 'cinza') + '">' + (+s.ativo ? 'Ativo' : 'Inativo') + '</span></td>' +
                    '<td class="text-right" style="white-space:nowrap"><button class="btn btn-sm btn-outline-secondary s-editar" data-id="' + s.id + '"><i class="fas fa-edit"></i></button> ' +
                    (+s.ativo ? '<button class="btn btn-sm btn-outline-danger s-inativar" data-id="' + s.id + '"><i class="fas fa-ban"></i></button>' : '') + '</td></tr>';
            }).join('');
            $('#nfsServicos').html(h || '<tr><td colspan="9" class="text-center text-muted py-4">Nenhum serviço. Use "Novo serviço".</td></tr>');
        }).fail(falha);
    }
    function abreServico(s) {
        if (!ST.configs.length) { return UI.aviso('info', 'Configuração pendente', 'Cadastre antes a configuração do prestador (aba Configuração).'); }
        $('#sConfig').html($.map(ST.configs, function (c) { return '<option value="' + c.id + '">' + esc(cnpjFmt(c.cnpj)) + ' — ' + (+c.ambiente === 1 ? 'Produção' : 'Homologação') + ' — série ' + esc(c.serie) + '</option>'; }).join(''));
        s = s || { ativo: 1, trib_issqn: 1, tp_ret_issqn: 1 };
        var set = function (id, v) { $(id).val(v == null ? '' : v); };
        set('#sId', s.id); set('#sConfig', s.config_id || ST.configs[0].id); set('#sCodigo', s.codigo); set('#sDescricao', s.descricao); set('#sTribNac', s.c_trib_nac); set('#sTribMun', s.c_trib_mun); set('#sNbs', s.c_nbs);
        set('#sAtivo', +s.ativo ? 1 : 0); set('#sTexto', s.x_desc_serv); set('#sTrib', s.trib_issqn); set('#sRet', s.tp_ret_issqn); set('#sAliq', s.aliquota_iss);
        set('#sCst', s.pis_cofins_cst); set('#sPis', s.pis_aliq); set('#sCofins', s.cofins_aliq); set('#sPcRet', s.pis_cofins_ret); set('#sIrrf', s.ret_irrf_pct); set('#sCsll', s.ret_csll_pct); set('#sCp', s.ret_cp_pct);
        set('#sIbs', s.ibscbs ? JSON.stringify(JSON.parse(s.ibscbs), null, 2) : '');
        $('#sIbsBox').prop('open', !!s.ibscbs);
        $('#mServico').modal('show');
    }
    $(document).on('click', '#btnNovoServico', function () { abreServico(null); });
    $(document).on('click', '.s-editar', function () { abreServico($.grep(ST.servicos, function (s) { return +s.id === +$(this).data('id'); }.bind(this))[0]); });
    $(document).on('click', '.s-inativar', function () {
        var id = $(this).data('id');
        UI.confirmar('Inativar este serviço?', 'Notas já criadas continuam com ele; só deixa de aparecer para novas notas.', 'Inativar').then(function (ok) {
            if (!ok) { return; }
            processando('Inativando…', chamar('DELETE', N.url.servicos + '/' + id)).done(function (r) { carregarServicos(); sucesso(r.mensagem); }).fail(falha);
        });
    });
    $('#sSalvar').on('click', function () {
        var d = {
            id: val('#sId') || null, config_id: $('#sConfig').val(), codigo: val('#sCodigo'), descricao: val('#sDescricao'), c_trib_nac: val('#sTribNac'), c_trib_mun: val('#sTribMun'), c_nbs: val('#sNbs'),
            x_desc_serv: val('#sTexto'), trib_issqn: $('#sTrib').val(), tp_ret_issqn: $('#sRet').val(), aliquota_iss: val('#sAliq'), pis_cofins_cst: val('#sCst'), pis_aliq: val('#sPis'),
            cofins_aliq: val('#sCofins'), pis_cofins_ret: $('#sPcRet').val(), ret_irrf_pct: val('#sIrrf'), ret_csll_pct: val('#sCsll'), ret_cp_pct: val('#sCp'), ibscbs: val('#sIbs'), ativo: +$('#sAtivo').val()
        };
        $('#mServico').modal('hide');
        processando('Salvando serviço…', chamar('POST', N.url.servicos, d)).done(function (r) { carregarServicos(); sucesso(r.mensagem); }).fail(function (xhr) { $('#mServico').modal('show'); falha(xhr); });
    });

    /* ---------- configuração ---------- */
    function carregarConfigs() {
        chamar('GET', N.url.dados + '/config').done(function (r) {
            ST.configs = r.configuracoes;
            var h = $.map(r.configuracoes, function (c) {
                return '<tr><td>' + esc(cnpjFmt(c.cnpj)) + '</td><td>' + esc(c.razao || '') + '</td><td>' + esc(c.cod_municipio) + '</td><td>' + ambBadge(+c.ambiente) + '</td><td>' + esc(c.serie) + '</td>' +
                    '<td class="num">' + esc(c.proximo_numero) + '</td><td><span class="nfs-st ' + (+c.ativo ? 'verd' : 'cinza') + '">' + (+c.ativo ? 'Ativa' : 'Inativa') + '</span></td>' +
                    '<td class="text-right" style="white-space:nowrap"><button class="btn btn-sm btn-outline-primary c-testar" data-id="' + c.id + '" title="Testa o certificado e a conexão com a Sefin Nacional (só leitura)"><i class="fas fa-plug"></i> Testar conexão</button> ' +
                    '<button class="btn btn-sm btn-outline-secondary c-editar" data-id="' + c.id + '"><i class="fas fa-edit"></i></button></td></tr>';
            }).join('');
            $('#nfsConfigs').html(h || '<tr><td colspan="8" class="text-center text-muted py-4">Nenhuma configuração. Use "Nova configuração".</td></tr>');
        }).fail(falha);
    }
    function abreConfig(c) {
        var novo = !c, e = N.empresa || {}, p = N.padroes || {};
        c = c || { cnpj: e.cnpj || '', razao: e.razao || '', cod_municipio: p.cod_municipio, ambiente: p.ambiente, serie: '1', op_simp_nac: p.op_simp_nac, reg_esp_trib: p.reg_esp_trib, ativo: 1 };
        var set = function (id, v) { $(id).val(v == null ? '' : v); };
        set('#cId', novo ? '' : c.id); set('#cCnpj', c.cnpj); set('#cRazao', c.razao); set('#cIm', c.im); set('#cMun', c.cod_municipio); set('#cSimp', c.op_simp_nac); set('#cReg', c.reg_esp_trib);
        set('#cAmb', c.ambiente); set('#cSerie', c.serie); set('#cProx', novo ? 1 : c.proximo_numero); set('#cAtivo', +c.ativo ? 1 : 0); set('#cInfo', c.info_complementar);
        set('#cIbs', c.ibscbs_padrao ? JSON.stringify(JSON.parse(c.ibscbs_padrao), null, 2) : '');
        set('#cProdLib', +c.producao_liberada ? 1 : 0); $('#cProdLib').data('antes', +c.producao_liberada ? 1 : 0);
        $('#cProdBox').toggle(+c.ambiente === 1);
        $('#cSerie, #cCnpj').prop('disabled', !novo);   // CNPJ e serie definem o Id da DPS: nao mudam depois de criada (o ambiente pode, sem notas emitidas)
        $('#mConfig').modal('show');
    }
    $(document).on('click', '#btnNovaConfig', function () { abreConfig(null); });
    $(document).on('click', '.c-editar', function () { abreConfig($.grep(ST.configs, function (c) { return +c.id === +$(this).data('id'); }.bind(this))[0]); });
    /** Teste de conexão: só leitura (certificado + consulta do convênio do município). Mostra cada etapa com ✓ ou ✗. */
    $(document).on('click', '.c-testar', function () {
        var id = $(this).data('id');
        processando('Testando conexão com a Sefin Nacional…', chamar('POST', N.url.configuracao + '/' + id + '/testar')).done(function (r) {
            var html = '<div style="text-align:left;font-size:13px">' + $.map(r.etapas || [], function (e) {
                return '<div style="margin:6px 0"><span style="color:' + (e.ok ? '#1e6b3a' : '#b02a37') + ';font-weight:700">' + (e.ok ? '✓' : '✗') + '</span> <b>' + esc(e.nome) + '</b><br><span style="color:#52687c;font-size:12px;word-break:break-word">' + esc(e.detalhe) + '</span></div>';
            }).join('') + '</div>';
            Swal.fire({ type: r.ok ? 'success' : 'error', title: r.ok ? 'Conexão funcionando' : 'Conexão não concluída', html: '<div>' + esc(r.mensagem) + '</div>' + html, confirmButtonColor: '#163a5f' });
        }).fail(falha);
    });
    $(document).on('change', '#cAmb', function () { $('#cProdBox').toggle(+$(this).val() === 1); if (+$(this).val() !== 1) { $('#cProdLib').val(0); } });
    $('#cSalvar').on('click', function () {
        var liberar = +$('#cAmb').val() === 1 && +$('#cProdLib').val() === 1;
        if (liberar && !$(this).data('ok') && +$('#cProdLib').data('antes') !== 1) {   // confirma so ao ligar (nao a cada salvamento)
            var $b = $(this);
            Swal.fire({ title: 'Liberar emissão em PRODUÇÃO?', text: 'As notas emitidas e canceladas terão efeito fiscal real.', type: 'warning', icon: 'warning', showCancelButton: true, confirmButtonText: 'Liberar', cancelButtonText: 'Cancelar' })
                .then(function (r) { if (r && (r.value || r.isConfirmed)) { $b.data('ok', 1).trigger('click'); } });
            return;
        }
        $(this).removeData('ok');
        var d = {
            id: val('#cId') || null, cnpj: $('#cCnpj').val(), razao: val('#cRazao'), im: val('#cIm'), cod_municipio: val('#cMun'), op_simp_nac: $('#cSimp').val(), reg_esp_trib: $('#cReg').val(),
            ambiente: $('#cAmb').val(), serie: $('#cSerie').val(), proximo_numero: val('#cProx') || null, ativo: +$('#cAtivo').val(), info_complementar: val('#cInfo'), ibscbs_padrao: val('#cIbs'), producao_liberada: liberar ? 1 : 0
        };
        $('#mConfig').modal('hide');
        processando('Salvando configuração…', chamar('POST', N.url.configuracao, d)).done(function (r) { carregarConfigs(); carregarResumo(); sucesso(r.mensagem); }).fail(function (xhr) { $('#mConfig').modal('show'); falha(xhr); });
    });

    /* ---------- auditoria do cadastro de clientes ---------- */
    var AU = { pagina: 1, paginas: 1, origem: 'auditoria', opcoes: false };
    function chips(p) {
        return $.map(p, function (x) { return '<span class="nfs-chip ' + x.gravidade + '" title="' + esc(x.mensagem) + '">' + esc(x.mensagem) + '</span>'; }).join('');
    }
    function carregarAuditoria(pagina) {
        AU.pagina = pagina || 1;
        // a análise percorre o cadastro inteiro: mostra "processando" para não parecer travado
        Swal.fire({ title: 'Analisando o cadastro de clientes…', text: 'Conferindo CPF/CNPJ, endereço e município (IBGE).', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onOpen: function () { Swal.showLoading(); } });
        return chamar('GET', N.url.base + '/auditoria/clientes', { q: val('#auBusca'), situacao: $('#auSituacao').val(), pendencia: $('#auPendencia').val(), escopo: $('#auEscopo').val(), pagina: AU.pagina }).done(function (r) {
            Swal.close();
            var c = r.contadores;
            var k = function (rot, v, cl) { return '<div class="nfs-kpi ' + (cl || '') + '"><small>' + rot + '</small><b>' + v + '</b></div>'; };
            $('#auKpis').html(k('Clientes analisados', c.clientes, 'cinza') + k('Sem pendências', c.ok, 'verd') + k('Com erro (não emite)', c.erro, c.erro ? 'verm' : 'cinza') + k('Só avisos (sem endereço)', c.aviso, c.aviso ? 'amar' : 'cinza'));
            var sel = $('#auPendencia').val();
            $('#auPendencia').html('<option value="">Qualquer pendência</option>' + $.map(r.pendencias, function (rot, cod) {
                return '<option value="' + cod + '">' + esc(rot) + ' (' + (c.por_pendencia[cod] || 0) + ')</option>';
            }).join('')).val(sel || '');
            var h = $.map(r.itens, function (t) {
                var mun = t.municipio ? esc(t.municipio) + (t.uf ? '/' + esc(t.uf) : '') + (t.cod_municipio ? '<br><small class="text-muted">IBGE ' + esc(t.cod_municipio) + '</small>' : '') : '<span class="text-muted">—</span>';
                return '<tr><td>' + esc(t.nome || '(sem nome)') + '<br><small class="text-muted">#' + t.id + '</small></td><td>' + (t.documento ? esc(cnpjFmt(t.documento)) : '<span class="text-muted">—</span>') + '</td><td>' + mun + '</td>' +
                    '<td>' + (t.pendencias.length ? chips(t.pendencias) : '<span class="nfs-chip ok">Completo</span>') + '</td>' +
                    '<td class="text-right"><button class="btn btn-sm btn-outline-primary k-abrir" data-cod="' + t.id + '" data-origem="auditoria"><i class="fas fa-user-edit"></i> Corrigir</button></td></tr>';
            }).join('');
            $('#auLista').html(h || '<tr><td colspan="5" class="text-center text-muted py-4">Nenhum cliente neste filtro.</td></tr>');
            AU.paginas = r.paginas;
            $('#auResumo').text(r.total + ' cliente(s) neste filtro');
            $('#auPag').text('Página ' + r.pagina + ' de ' + r.paginas);
            $('#auAnt').prop('disabled', r.pagina <= 1); $('#auProx').prop('disabled', r.pagina >= r.paginas);
        }).fail(falha);
    }
    $('#auFiltrar').on('click', function () { carregarAuditoria(1); });
    $('#auBusca').on('keydown', function (e) { if (e.which === 13) { carregarAuditoria(1); } });
    $('#auSituacao, #auPendencia, #auEscopo').on('change', function () { carregarAuditoria(1); });
    $('#auAnt').on('click', function () { if (AU.pagina > 1) { carregarAuditoria(AU.pagina - 1); } });
    $('#auProx').on('click', function () { if (AU.pagina < AU.paginas) { carregarAuditoria(AU.pagina + 1); } });
    $(document).on('click', '#btnAuditar', function () { abrirAba('auditoria'); });

    /* ---------- correção do cadastro do cliente ---------- */
    $(document).on('click', '.k-abrir', function () { abrirCorrecao($(this).data('cod'), $(this).data('origem')); });
    function abrirCorrecao(cod, origem) {
        AU.origem = origem;
        processando('Abrindo cadastro…', chamar('GET', N.url.base + '/auditoria/clientes/' + cod)).done(function (c) {
            Swal.close();
            var set = function (id, v) { $(id).val(v == null ? '' : v); };
            $('#kCod').val(c.id); $('#kTitulo').text('#' + c.id + ' — ' + (c.nome || ''));
            var cad = c.cadastro || {};
            $('#kAntes').text([cad.Cnpj, cad.Ender, cad.Bairro, [cad.Mun, cad.Uf].filter(Boolean).join('/'), cad.Cep].filter(function (x) { return x && String(x).trim(); }).join(' • ') || '(vazio)');
            $('#kPend').html(c.pendencias.length ? '<div class="nfs-pendbox ' + (c.situacao === 'erro' ? 'erro' : 'aviso') + '"><b>Pendências:</b> ' + chips(c.pendencias) + '</div>' : '<div class="nfs-pendbox ok"><i class="fas fa-check-circle"></i> Cadastro completo.</div>');
            set('#kDoc', c.documento ? cnpjFmt(c.documento) : ''); set('#kEmail', c.email); set('#kFone', c.fone);
            set('#kCep', c.cep); set('#kLogr', c.logradouro); set('#kNro', c.numero); set('#kCpl', c.complemento); set('#kBairro', c.bairro);
            set('#kMun', c.cod_municipio ? c.municipio + '/' + c.uf : (c.municipio || '')); set('#kMunCod', c.cod_municipio);
            $('#kMunInfo').text(c.cod_municipio ? 'IBGE ' + c.cod_municipio : (c.municipio ? 'Não encontrei "' + c.municipio + '" no IBGE: escolha na lista.' : ''));
            $('#kMunSug').prop('hidden', true).empty();
            $('#mCorrigir').modal('show');
        }).fail(falha);
    }
    var timerMun = null;
    $('#kMun').on('input', function () {
        var q = val('#kMun'); clearTimeout(timerMun);
        $('#kMunCod').val(''); $('#kMunInfo').text(q ? 'Escolha o município na lista.' : '');
        if (q.length < 2) { return $('#kMunSug').prop('hidden', true).empty(); }
        timerMun = setTimeout(function () {
            chamar('GET', N.url.base + '/municipios', { q: q }).done(function (l) {
                $('#kMunSug').html($.map(l, function (m) { return '<div data-cod="' + m.codigo + '" data-txt="' + esc(m.nome + '/' + m.uf) + '">' + esc(m.nome) + ' <small>' + esc(m.uf) + ' • ' + m.codigo + '</small></div>'; }).join('') || '<div class="text-muted">Nenhum município encontrado</div>').prop('hidden', false);
            });
        }, 250);
    });
    $('#kMunSug').on('click', 'div[data-cod]', function () {
        $('#kMun').val($(this).data('txt')); $('#kMunCod').val($(this).data('cod')); $('#kMunInfo').text('IBGE ' + $(this).data('cod')); $('#kMunSug').prop('hidden', true).empty();
    });
    /** CEP → endereço (ViaCEP, consulta pública feita pelo navegador). Só ajuda a preencher: o que vale é o que for salvo. */
    $('#kBuscaCep').on('click', function () {
        var cep = val('#kCep').replace(/\D/g, '');
        if (cep.length !== 8) { return UI.aviso('warning', 'CEP incompleto', 'Informe os 8 dígitos do CEP.'); }
        var $b = $(this).prop('disabled', true);
        $.ajax({ url: 'https://viacep.com.br/ws/' + cep + '/json/', dataType: 'json', timeout: 8000 }).done(function (r) {
            if (r.erro) { return UI.aviso('info', 'CEP não encontrado', 'O ViaCEP não conhece esse CEP. Preencha o endereço à mão.'); }
            if (r.logradouro) { $('#kLogr').val(r.logradouro); }
            if (r.bairro) { $('#kBairro').val(r.bairro); }
            if (r.ibge) { $('#kMunCod').val(r.ibge); $('#kMun').val(r.localidade + '/' + r.uf); $('#kMunInfo').text('IBGE ' + r.ibge); }
            if (r.complemento && !val('#kCpl')) { $('#kCpl').val(r.complemento); }
        }).fail(function () { UI.aviso('error', 'Não foi possível consultar o CEP', 'O serviço de CEP não respondeu. Preencha o endereço à mão.'); }).always(function () { $b.prop('disabled', false); });
    });
    $('#kSalvar').on('click', function () {
        var cod = $('#kCod').val();
        var d = { documento: val('#kDoc'), email: val('#kEmail'), fone: val('#kFone'), logradouro: val('#kLogr'), numero: val('#kNro'), complemento: val('#kCpl'), bairro: val('#kBairro'), cep: val('#kCep'), cod_municipio: val('#kMunCod') };
        if (val('#kMun') && !d.cod_municipio) { return UI.aviso('warning', 'Escolha o município', 'Digite o nome e escolha o município na lista, para gravar o código correto.'); }
        $('#mCorrigir').modal('hide');
        processando('Salvando correção no cadastro…', chamar('POST', N.url.base + '/auditoria/clientes/' + cod, d)).done(function (r) {
            if (AU.origem === 'nota' && r.cliente && String($('#nBusca').val()) !== '') { preencherTomador(r.cliente); }
            var fim = function () { sucesso(r.mensagem); };
            // recarrega a lista primeiro e só então mostra o aviso (senão o fechamento do "processando" apagaria a mensagem)
            if (!$('#pane-auditoria').prop('hidden')) { carregarAuditoria(AU.pagina).done(fim); } else { fim(); }
        }).fail(function (xhr) { $('#mCorrigir').modal('show'); falha(xhr); });
    });
    // dois modais empilhados (nota + correção): ao fechar o de cima, o Bootstrap tira a rolagem do de baixo
    $('#mCorrigir').on('hidden.bs.modal', function () { if ($('#mNota').hasClass('show')) { $('body').addClass('modal-open'); } });

    /* ---------- início ---------- */
    abrirAba('notas');
})(jQuery);
