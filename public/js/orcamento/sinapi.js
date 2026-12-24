/* Automacao SINAPI: painel de monitoramento (jQuery/AJAX). Mensagens e confirmacoes em SweetAlert (o schmitt-swal.js coloca o Swal acima dos modais).
 * Reaproveita o visual tz-* do modulo de Aquisicao de Terreno. A previa aprovada define as 8 areas: Painel, Publicacoes, Execucoes, Validacao,
 * Comparacao, Aprovacao, Logs e Configuracoes. */
(function ($) {
    'use strict';
    var C = window.SN, token = $('meta[name="csrf-token"]').attr('content');
    var S = {d: null, tab: 'painel', pub: null, det: null, sub: 'ativos', dif: {tipo: '', regime: '', alerta: 0, busca: '', pagina: 1}, difRes: null, it: {comp: '', regime: '', tipo: '', classe: '', busca: '', pagina: 1}, itRes: null, timer: null, ocupado: false};
    var ABAS = [['painel', 'Painel do job'], ['publicacoes', 'Publicações detectadas'], ['execucoes', 'Execuções e filas'], ['validacao', 'Validação dos arquivos'],
        ['comparacao', 'Comparação mensal'], ['aprovacao', 'Aprovação e publicação'], ['itens', 'Itens publicados'], ['logs', 'Logs e auditoria'], ['config', 'Configurações']];
    var PASSOS = ['1. Verificar publicação', '2. Detectar competência', '3. Baixar ZIP', '4. Validar arquivo', '5. Preparar SC', '6. Aprovação humana', '7. Importar', '8. Publicar'];
    var PASSO_DA_ETAPA = {verificar: 0, baixar: 2, validar: 3, preparar: 4, importar: 6, publicar: 7};
    // estado -> [quantos concluidos, indice do passo atual, classe do atual]
    var FLUXO = {DETECTADA: [2, 2, 'current'], RETIFICACAO_DETECTADA: [2, 2, 'current'], DOWNLOAD_EM_ANDAMENTO: [2, 2, 'current'], ARQUIVO_BAIXADO: [3, 3, 'current'], EM_VALIDACAO: [3, 3, 'current'],
        ARQUIVO_INVALIDO: [3, 3, 'err'], PREPARANDO: [4, 4, 'current'], AGUARDANDO_APROVACAO: [5, 5, 'wait'], IMPORTANDO: [6, 6, 'current'], IMPORTADA: [7, 7, 'current'], PUBLICADA: [8, -1, ''], CANCELADA: [0, -1, ''], ERRO: [0, -1, 'err']};
    var EM_ANDAMENTO = ['DETECTADA', 'RETIFICACAO_DETECTADA', 'DOWNLOAD_EM_ANDAMENTO', 'ARQUIVO_BAIXADO', 'EM_VALIDACAO', 'PREPARANDO', 'IMPORTANDO', 'IMPORTADA'];
    var JOBS = [['SinapiVerificarPublicacaoJob', 'Verificar publicação', 'Consulta a página oficial e identifica novidade ou retificação.'],
        ['SinapiBaixarArquivoJob', 'Baixar arquivo', 'HTTPS, domínio permitido, limite de tamanho e SHA-256.'],
        ['SinapiValidarArquivoJob', 'Validar ZIP/XLSX', 'Estrutura, cabeçalhos, competência e proteção de extração.'],
        ['SinapiPrepararImportacaoJob', 'Preparar Santa Catarina', 'Filtra SC e cria staging sem alterar a base publicada.'],
        ['SinapiImportarDadosJob', 'Importar dados', 'Transação, idempotência e validação de duplicidades.'],
        ['SinapiPublicarCompetenciaJob', 'Publicar competência', 'Libera a base para novos orçamentos sem recalcular os atuais.']];

    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function dec(n, c) { c = c === undefined ? 2 : c; return (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: c, maximumFractionDigits: c}); }
    function brl(n) { return n === null || n === undefined ? '—' : 'R$ ' + dec(n, 2); }
    function mb(b) { return b ? dec(b / 1048576, 1) + ' MB' : '—'; }
    function dh(s) { if (!s) { return '—'; } var m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}:\d{2})/.exec(s); return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] : s; }
    function comp(c, r) { var m = /^(\d{4})-(\d{2})$/.exec(c || ''); return (m ? m[2] + '/' + m[1] : (c || '—')) + (r ? ' R' + r : ''); }
    function url(u, id) { return u.replace('__ID__', id); }
    function estadoNome(e) { return C.estados[e] || e; }
    function corEstado(e) { return {PUBLICADA: 'green', IMPORTADA: 'green', AGUARDANDO_APROVACAO: 'orange', ARQUIVO_INVALIDO: 'red', ERRO: 'red', CANCELADA: '', RETIFICACAO_DETECTADA: 'orange'}[e] === undefined ? 'blue' : {PUBLICADA: 'green', IMPORTADA: 'green', AGUARDANDO_APROVACAO: 'orange', ARQUIVO_INVALIDO: 'red', ERRO: 'red', CANCELADA: '', RETIFICACAO_DETECTADA: 'orange'}[e]; }
    function badge(txt, cls) { return '<span class="tz-badge ' + (cls || '') + '">' + esc(txt) + '</span>'; }
    function btn(attr, txt, cls, ic) { return '<button type="button" class="tz-btn ' + (cls || 'sm') + '" ' + attr + '>' + (ic ? '<i class="fas ' + ic + '"></i> ' : '') + txt + '</button>'; }
    function tabela(cab, linhas, vazio) {
        return '<div class="tz-tw"><table class="tz-tbl"><thead><tr>' + cab.map(function (c) { return '<th>' + c + '</th>'; }).join('') + '</tr></thead><tbody>' +
            (linhas.length ? linhas.join('') : '<tr><td colspan="' + cab.length + '" class="tz-sub">' + esc(vazio || 'Nenhum registro.') + '</td></tr>') + '</tbody></table></div>';
    }

    /* ------------------------------------------------------------------ ajax e mensagens */
    function req(metodo, endereco, dados, fd) {
        var o = {url: endereco, type: metodo === 'GET' ? 'GET' : 'POST', dataType: 'json', headers: {'X-CSRF-TOKEN': token}};
        if (fd) { o.data = fd; o.processData = false; o.contentType = false; } else { o.data = dados; }
        return $.ajax(o);
    }
    function errosDe(xhr) {
        var j = xhr.responseJSON || {};
        if (j.erros) { return j.erros; }
        if (j.errors) { var l = []; $.each(j.errors, function (k, v) { l = l.concat(v); }); return l; }
        if (xhr.status === 403) { return ['Você não tem permissão para esta ação.']; }
        if (xhr.status === 419) { return ['Sua sessão expirou. Recarregue a página e tente novamente.']; }
        if (xhr.status === 429) { return ['Muitas requisições. Aguarde alguns segundos.']; }
        return ['Não foi possível concluir a operação. Tente novamente.'];
    }
    function erro(xhr) {
        var l = $.isArray(xhr) ? xhr : errosDe(xhr);
        var html = l.length > 1 ? '<div style="text-align:left"><b>' + esc(l[0]) + '</b><ul style="margin:8px 0 0 18px">' + l.slice(1).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' : esc(l[0]);
        return Swal.fire({title: 'Atenção', html: html, type: 'error', icon: 'error', confirmButtonText: 'Entendi'});
    }
    function processando(titulo, texto) {
        return Swal.fire({title: titulo, text: texto || 'Aguarde, isso pode levar alguns minutos...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
    }
    // Swal de acompanhamento: enquanto a requisicao roda, mostra a etapa atual, a ultima mensagem do log e o tempo decorrido
    function acompanhar(titulo, promessa, aviso) {
        var ini = S.d && S.d.logs && S.d.logs.length ? S.d.logs[0].id : 0, t0 = Date.now(), tick, rel;
        Swal.fire({title: titulo, html: '<div class="sn-acomp"><div class="sn-acomp-et" id="snAcEt">Iniciando…</div><div class="sn-acomp-lg" id="snAcLg"></div><div class="sn-acomp-av">' + esc(aviso || 'Não feche esta tela. Isso pode levar alguns minutos.') + ' <span id="snAcTp"></span></div></div>',
            allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
        rel = setInterval(function () { var s = Math.floor((Date.now() - t0) / 1000); $('#snAcTp').text('Tempo: ' + Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2)); }, 1000);
        tick = setInterval(function () {
            req('GET', C.urls.dados, {}).then(function (r) {
                var novos = $.grep(r.logs || [], function (l) { return l.id > ini; });
                if (!novos.length) { return; }
                var ult = novos[0], pub = $.grep(r.publicacoes || [], function (x) { return x.id == ult.publicacao_id; })[0];
                $('#snAcEt').text(pub ? 'Etapa atual: ' + estadoNome(pub.estado) + (pub.progresso ? ' (' + pub.progresso + '%)' : '') : 'Em andamento');
                $('#snAcLg').text(ult.mensagem);
            });
        }, 3000);
        var fim = function () { clearInterval(tick); clearInterval(rel); };
        promessa.then(fim, fim);
        return promessa;
    }
    // Resultado final: diz claramente se deu certo, deu erro ou o que fazer agora
    function concluir(msg, usarAtiva) {
        var a = usarAtiva && S.d ? S.d.ativa : null;
        if (a && a.estado === 'AGUARDANDO_APROVACAO') {
            return Swal.fire({title: 'Concluído com sucesso', html: esc(msg || '') + '<br><b>A competência ' + esc(comp(a.competencia, a.revisao)) + ' está pronta e aguarda a sua aprovação.</b>', icon: 'success', type: 'success', showCancelButton: true, confirmButtonText: 'Revisar e aprovar', cancelButtonText: 'Fechar'})
                .then(function (r) { if (r && (r.value || r.isConfirmed)) { S.tab = 'aprovacao'; render(); } });
        }
        if (a && (a.estado === 'ARQUIVO_INVALIDO' || a.estado === 'ERRO')) {
            return Swal.fire({title: a.estado === 'ARQUIVO_INVALIDO' ? 'Arquivo inválido' : 'O processamento falhou', html: '<div style="text-align:left">' + esc(a.erro || msg || '') + '</div>', icon: 'error', type: 'error', showCancelButton: true, confirmButtonText: 'Ver detalhes', cancelButtonText: 'Fechar'})
                .then(function (r) { if (r && (r.value || r.isConfirmed)) { S.tab = 'validacao'; render(); } });
        }
        return Swal.fire({title: 'Processo concluído', text: msg || '', icon: 'info', type: 'info', confirmButtonText: 'Entendi'});
    }
    function ok(msg) { return Swal.fire({title: 'Sucesso', text: msg, type: 'success', icon: 'success', timer: 1800, showConfirmButton: false}); }
    function confirmar(titulo, texto, botao) {
        return Swal.fire({title: titulo, text: texto, type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: botao || 'Confirmar', cancelButtonText: 'Cancelar'})
            .then(function (r) { return !!(r && (r.value || r.isConfirmed)); });
    }
    function pedirTexto(titulo, rotulo, min) {
        return Swal.fire({title: titulo, input: 'textarea', inputPlaceholder: rotulo, showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Cancelar',
            inputValidator: function (v) { return (!v || v.trim().length < (min || 10)) ? 'Informe ao menos ' + (min || 10) + ' caracteres.' : null; }
        }).then(function (r) { return (r && (r.value || r.isConfirmed) && r.value) ? String(r.value).trim() : null; });
    }
    function agir(promessa, depois, titulo, simples) {
        if (S.ocupado) { return; }
        S.ocupado = true;
        if (titulo && !simples) { acompanhar(titulo, promessa); } else { processando(titulo || 'Processando...', 'Aguarde, não feche esta tela.'); }
        promessa.then(function (r) { S.ocupado = false; return carregar().then(function () { if (depois) { depois(r); } return (titulo && !simples) ? concluir(r && r.message, true) : ok(r && r.message); }); }, function (xhr) { S.ocupado = false; erro(xhr); });
    }

    /* ------------------------------------------------------------------ dados */
    function pubAtual() { var id = S.pub || (S.d && S.d.ativa && S.d.ativa.id); return id || null; }
    function carregar() {
        return req('GET', C.urls.dados, S.pub ? {pub: S.pub} : {}).then(function (r) {
            S.d = r;
            var id = pubAtual();
            return id ? req('GET', url(C.urls.detalhe, id)).then(function (x) { S.det = x; render(); }, function () { S.det = null; render(); }) : (S.det = null, render());
        }, erro);
    }
    function temAndamento() {
        return S.d && ((S.d.ativa && EM_ANDAMENTO.indexOf(S.d.ativa.estado) >= 0) || (S.d.execucoes && S.d.execucoes.ativos.length));
    }
    function agendarAtualizacao() {
        clearInterval(S.timer);
        S.timer = setInterval(function () {
            if (document.hidden || S.ocupado || $('.tz-modal-bg').length || $('.swal2-container').length) { return; }
            if (temAndamento()) { carregar(); }
        }, 6000);
    }

    /* ------------------------------------------------------------------ estrutura */
    function render() {
        $('#snTabs').html($.map(ABAS, function (a) { return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join(''));
        var acoes = '';
        if (C.perm.executar) {
            acoes += btn('id="snManual"', 'Importação manual', '', 'fa-upload') + ' ' + btn('id="snLink"', 'Colar link do ZIP', 'primary', 'fa-link') + ' ' + btn('id="snVerificar"', 'Verificar a CAIXA agora', '', 'fa-sync-alt');
        }
        $('#snAcoes').html(acoes);
        var f = {painel: pgPainel, publicacoes: pgPublicacoes, execucoes: pgExecucoes, validacao: pgValidacao, comparacao: pgComparacao, aprovacao: pgAprovacao, itens: pgItens, logs: pgLogs, config: pgConfig}[S.tab];
        $('#snConteudo').html(f());
        if ($.fn.chosen) { $('#snConteudo select.sn-chosen').chosen({width: '100%', search_contains: true, allow_single_deselect: true, disable_search_threshold: 0, no_results_text: 'Nada encontrado para', placeholder_text_single: 'Selecione'}); }
        agendarAtualizacao();
    }

    function kpis(d) {
        var k = d.kpis, p = k.publicada, a = k.ultimo_arquivo;
        function card(l, v, n, cls) { return '<div class="tz-card tz-kpi"><div class="l">' + l + '</div><div class="v">' + v + '</div><div class="n ' + (cls || '') + '">' + n + '</div></div>'; }
        return '<div class="tz-kpis">' + card('Competência publicada', p ? comp(p.competencia, p.revisao) : '—', p ? (p.manual ? 'Importação manual' : 'Automação') + ' · SC' : 'Nenhuma publicada ainda') +
            card('Verificação', k.proxima.ativo ? k.proxima.faltam : 'Manual', (k.proxima.ativo ? 'Diária às ' + k.proxima.horario + ' (' + k.proxima.em + ')' : 'Sem agendamento: use "Executar verificação agora"'), '') +
            card('Último arquivo', a ? mb(a.tamanho) : '—', a ? 'SHA-256 ' + esc(a.hash) + '…' : 'Nenhum baixado') +
            card('Pendências', k.pendencias, 'Variações acima do limite para revisar', k.pendencias ? 'warn' : '') + '</div>';
    }

    function fluxo(a) {
        var cfg = a ? (FLUXO[a.estado] || [0, -1, '']) : [0, -1, ''], falha = a && a.estado === 'ERRO' ? PASSO_DA_ETAPA[a.falha_etapa] : null;
        var h = '<div class="tz-card sn-flowbox"><div class="tz-flow">';
        $.each(PASSOS, function (i, p) {
            var cls = '';
            if (a && a.estado === 'ERRO' && falha !== undefined && falha !== null) { cls = i < falha ? 'done' : (i === falha ? 'err' : ''); }
            else if (i < cfg[0]) { cls = 'done'; } else if (i === cfg[1]) { cls = cfg[2]; }
            h += '<div class="tz-step ' + cls + '">' + esc(p) + '</div>' + (i < PASSOS.length - 1 ? '<span class="tz-arrow">→</span>' : '');
        });
        return h + '</div></div>';
    }

    var DESC_ETAPA = {DETECTADA: 'Arquivo detectado. Aguardando o download.', RETIFICACAO_DETECTADA: 'Retificação detectada. Aguardando o download.', DOWNLOAD_EM_ANDAMENTO: 'Baixando o ZIP oficial da CAIXA.',
        ARQUIVO_BAIXADO: 'Download concluído. Iniciando a validação do arquivo.', EM_VALIDACAO: 'Validando estrutura, cabeçalhos e competência do arquivo.', PREPARANDO: 'Filtrando Santa Catarina e comparando com a competência anterior (etapa mais demorada, 3 a 5 minutos).',
        IMPORTANDO: 'Importando os dados para a base.', IMPORTADA: 'Importação concluída. Publicando a competência.'};
    function statusCard(a, d) {
        var cls, ic, tit, txt, acao = '', barra = '';
        if (!a) { cls = ''; ic = 'fa-info-circle'; tit = 'Nenhum processo em andamento'; txt = 'Use "Verificar a CAIXA agora", "Colar link do ZIP" ou "Importação manual" para iniciar.'; }
        else {
            var nome = comp(a.competencia, a.revisao), e = a.estado;
            if (EM_ANDAMENTO.indexOf(e) >= 0) { cls = 'run'; ic = 'fa-spinner fa-spin'; tit = 'Em execução · ' + estadoNome(e) + ' · ' + nome; txt = DESC_ETAPA[e] + ' A tela atualiza sozinha a cada poucos segundos.'; barra = '<div class="sn-bar"><span style="width:' + (a.progresso || 5) + '%"></span></div>'; }
            else if (e === 'AGUARDANDO_APROVACAO') { cls = 'wait'; ic = 'fa-user-check'; tit = 'Pronta para aprovação · ' + nome; txt = 'Validação e preparação concluídas com sucesso. Nada foi publicado: falta a sua decisão.'; acao = btn('data-tab="aprovacao"', 'Revisar e aprovar', 'primary'); }
            else if (e === 'PUBLICADA') { cls = 'ok'; ic = 'fa-check-circle'; tit = 'Concluída e publicada · ' + nome; txt = 'A competência está disponível para novos orçamentos.'; }
            else if (e === 'ARQUIVO_INVALIDO') { cls = 'err'; ic = 'fa-times-circle'; tit = 'Arquivo inválido · ' + nome; txt = (a.erro || 'O arquivo não passou na validação.') + ' Corrija e importe novamente.'; acao = btn('data-tab="validacao"', 'Ver checklist', 'primary'); }
            else if (e === 'ERRO') { cls = 'err'; ic = 'fa-times-circle'; tit = 'Falhou · ' + nome; txt = (a.erro || 'Houve um erro no processamento.'); acao = C.perm.executar ? btn('data-reproc="' + a.id + '"', 'Reprocessar etapa com falha', 'primary') : ''; }
            else if (e === 'CANCELADA') {
                var lg = $.grep(d.logs, function (l) { return l.publicacao_id == a.id && /^Cancelada/.test(l.mensagem); })[0];
                cls = ''; ic = 'fa-ban'; tit = 'Cancelada · ' + nome; txt = lg ? lg.mensagem + ' Nada foi publicado.' : 'Esta publicação foi cancelada. Nada foi publicado.';
            }
            else { cls = ''; ic = 'fa-info-circle'; tit = estadoNome(e) + ' · ' + nome; txt = ''; }
        }
        return '<div class="sn-status ' + cls + '"><i class="fas ' + ic + '"></i><div class="sn-status-tx"><b>' + esc(tit) + '</b><span>' + esc(txt) + '</span>' + barra + '</div>' + (acao ? '<div>' + acao + '</div>' : '') + '</div>';
    }

    function pgPainel() {
        var d = S.d, a = d.ativa, h = '';
        if (d.fila && d.fila.erro) {
            h += '<div class="tz-alert err">A fila "sinapi" não pôde ser consultada (' + esc(d.fila.erro) + '). Rode a migration das tabelas jobs/failed_jobs.</div>';
        } else if (d.fila && d.fila.pendentes > 0 && d.fila.parado_seg > 90) {
            h += '<div class="tz-alert err"><b>O worker da fila "sinapi" não está rodando.</b> Há ' + d.fila.pendentes + ' job(s) parado(s) há ' + Math.ceil(d.fila.parado_seg / 60) + ' min. Inicie no servidor: <code>php artisan queue:work sinapi --queue=sinapi --timeout=1850 --tries=3</code></div>';
        }
        h += statusCard(a, d) + kpis(d) + fluxo(a);
        var porJob = {}; $.each(d.jobs, function (i, j) { porJob[j.job] = j; });
        var cards = $.map(JOBS, function (j) {
            var e = porJob[j[0]], b;
            if (!e) { b = badge('Pendente'); } else if (e.estado === 'EXECUTANDO') { b = badge('Executando', 'blue'); } else if (e.estado === 'SUCESSO') { b = badge('Concluído', 'green'); } else { b = badge('Falhou', 'red'); }
            var ft = e ? (e.estado === 'EXECUTANDO' ? e.progresso + '%' : dh(e.fim).slice(-5)) : '—';
            return '<div class="sn-job"><h4>' + j[1] + '</h4><p>' + j[2] + '</p><div class="ft">' + b + '<span>' + esc(ft) + '</span></div></div>';
        }).join('');
        var linha = '';
        if (d.logs.length) {
            var daPub = $.grep(d.logs, function (l) { return !a || l.publicacao_id == a.id; }).slice(0, 6).reverse();
            linha = $.map(daPub, function (l) { return '<div class="tz-ti"><div class="tz-tl"><span class="tz-dot" style="background:' + (l.nivel === 'ERRO' ? 'var(--red)' : (l.nivel === 'WARN' ? 'var(--orange)' : 'var(--green)')) + '"></span><span class="tz-stem"></span></div><div class="tz-tc"><b>' + esc(l.mensagem) + '</b><p>' + dh(l.created_at) + '</p></div></div>'; }).join('');
        }
        h += '<div class="sn-two"><div class="tz-card"><div class="tz-sec"><h3>Jobs da automação</h3>' + badge('Fila ' + d.config.fila + (C.async ? ' operacional' : ' (execução imediata)'), C.async ? 'green' : 'orange') + '</div><div class="sn-jobs">' + cards + '</div></div>' +
            '<div class="tz-card"><div class="tz-sec"><h3>Última execução</h3>' + (a ? badge(estadoNome(a.estado), corEstado(a.estado)) : '') + '</div><div class="tz-body">' +
            (a ? '<p class="tz-sub" style="margin:0 0 10px">Competência <b>' + comp(a.competencia, a.revisao) + '</b>' + (a.retificacao ? ' (retificação)' : '') + (a.origem === 'MANUAL' ? ' · importação manual' : '') + '</p>' + (a.erro ? '<div class="tz-alert err">' + esc(a.erro) + '</div>' : '') : '') +
            (linha || '<div class="tz-sub">Nenhuma execução registrada ainda. Use "Executar verificação agora".</div>') + '</div></div></div>';
        return h;
    }

    function pgPublicacoes() {
        var l = $.map(S.d.publicacoes, function (p) {
            var ac = btn('data-ver="' + p.id + '"', 'Detalhar');
            if (C.perm.executar && p.estado === 'ERRO') { ac += ' ' + btn('data-reproc="' + p.id + '"', 'Reprocessar'); }
            if (C.perm.aprovar && ['IMPORTANDO', 'IMPORTADA', 'PUBLICADA', 'CANCELADA'].indexOf(p.estado) < 0) { ac += ' ' + btn('data-cancelar="' + p.id + '" class="danger"', 'Cancelar', 'danger'); }
            if (C.perm.aprovar && p.pode_excluir) { ac += ' ' + btn('data-excluir="' + p.id + '"', 'Excluir', 'danger', 'fa-trash'); }
            return '<tr><td><b>' + comp(p.competencia) + '</b></td><td>' + esc(p.arquivo || '—') + (p.origem === 'MANUAL' ? ' ' + badge('manual') : (p.origem === 'LINK' ? ' ' + badge('link') : '')) + '</td><td>' + dh(p.detectada_em) + '</td><td>' + esc(p.hash || '—') + '</td><td>' + (p.revisao ? 'R' + p.revisao + (p.retificacao ? ' (retificação)' : '') : 'Original') + '</td><td>' + badge(estadoNome(p.estado), corEstado(p.estado)) + '</td><td class="tz-nw">' + ac + '</td></tr>';
        });
        return '<div class="tz-card"><div class="tz-body">' + tabela(['Competência', 'Arquivo', 'Descoberta', 'SHA-256', 'Revisão', 'Situação', 'Ação'], l, 'Nenhuma publicação detectada ainda.') + '</div></div>';
    }

    function pgExecucoes() {
        var sub = S.sub, e = S.d.execucoes;
        var tabs = [['ativos', 'Ativos'], ['historico', 'Histórico'], ['falhas', 'Falhas']];
        var h = '<div class="tz-card"><div class="tz-tabs">' + $.map(tabs, function (t) { return '<button type="button" class="tz-tab' + (sub === t[0] ? ' active' : '') + '" data-sub="' + t[0] + '">' + t[1] + (e[t[0]].length ? ' (' + e[t[0]].length + ')' : '') + '</button>'; }).join('') + '</div><div class="tz-body">';
        var lin = function (x) {
            return '<tr><td>' + esc(x.job) + '</td><td>' + esc(x.fila) + '</td><td>' + comp(x.competencia) + '</td><td>' + dh(x.inicio) + '</td><td>' + x.tentativa + '/' + (S.d.config.tentativas || 3) + '</td><td><div class="sn-bar"><span style="width:' + x.progresso + '%"></span></div></td><td>' + badge(x.estado === 'EXECUTANDO' ? 'Executando' : (x.estado === 'SUCESSO' ? 'Sucesso' : 'Falha'), x.estado === 'EXECUTANDO' ? 'blue' : (x.estado === 'SUCESSO' ? 'green' : 'red')) + '</td><td class="tz-sub">' + esc(x.mensagem || '') + '</td></tr>';
        };
        h += tabela(['Job', 'Fila', 'Competência', 'Início', 'Tentativa', 'Progresso', 'Status', 'Mensagem'], $.map(e[sub], lin), sub === 'falhas' ? 'Nenhuma falha aberta. Jobs com erro permanecem preservados para diagnóstico e reprocessamento controlado.' : 'Nenhum registro.');
        return h + '</div></div>';
    }

    function selPub() {
        var opts = $.map(S.d.publicacoes, function (p) { return '<option value="' + p.id + '"' + (p.id == pubAtual() ? ' selected' : '') + '>' + comp(p.competencia, p.revisao) + ' — ' + esc(estadoNome(p.estado)) + '</option>'; }).join('');
        return '<div class="sn-sel"><span class="tz-sub">Publicação:</span><select class="tz-sel sem-chosen" id="snPub" style="max-width:340px">' + opts + '</select></div>';
    }
    function semPub() { return '<div class="tz-card"><div class="tz-body tz-sub">Nenhuma publicação para exibir. Execute a verificação ou use a importação manual.</div></div>'; }

    function pgValidacao() {
        if (!S.d.publicacoes.length || !S.det) { return semPub(); }
        var v = S.det.validacoes, r = S.det.resumo, c = (r.contagens || {});
        var lista = v.length ? $.map(v, function (x) {
            var mk = x.status === 'OK' ? '<div class="sn-mk">✓</div>' : (x.status === 'ALERTA' ? '<div class="sn-mk p">!</div>' : '<div class="sn-mk x">✕</div>');
            return '<div class="sn-check">' + mk + '<div><b>' + esc(x.titulo) + '</b><small>' + esc(x.detalhe || '') + '</small></div>' + badge(x.status === 'OK' ? 'OK' : (x.status === 'ALERTA' ? 'Revisar' : 'Erro'), x.status === 'OK' ? 'green' : (x.status === 'ALERTA' ? 'orange' : 'red')) + '</div>';
        }).join('') : '<div class="tz-sub">A validação ainda não foi executada para esta publicação.</div>';
        var tot = {INSUMO: 0, COMPOSICAO: 0, COEFICIENTE: 0};
        $.each(c, function (reg, t) { $.each(t, function (k, n) { tot[k] = Math.max(tot[k] || 0, n); }); });
        var cont = '<div class="tz-mini" style="grid-template-columns:1fr 1fr"><div><span>Insumos SC</span><b>' + dec(tot.INSUMO, 0) + '</b></div><div><span>Composições SC</span><b>' + dec(tot.COMPOSICAO, 0) + '</b></div><div><span>Coeficientes</span><b>' + dec(tot.COEFICIENTE, 0) + '</b></div><div><span>Linhas rejeitadas</span><b>' + dec(r.rejeitadas || 0, 0) + '</b></div></div>';
        var temErro = $.grep(v, function (x) { return x.status === 'ERRO'; }).length;
        return selPub() + '<div class="sn-two"><div class="tz-card"><div class="tz-sec"><h3>Checklist técnico</h3>' + (v.length ? badge(temErro ? 'Reprovado' : 'Aprovado', temErro ? 'red' : 'green') : '') + '</div><div class="tz-body">' + lista + '</div></div>' +
            '<div class="tz-card"><div class="tz-sec"><h3>Conteúdo identificado</h3></div><div class="tz-body">' + cont + '<div class="tz-alert">Os dados ficam em staging até a aprovação. A base oficial publicada continua inalterada.</div>' +
            (S.det.publicacao.erro ? '<div class="tz-alert err">' + esc(S.det.publicacao.erro) + '</div>' : '') + '</div></div></div>';
    }

    var TIPOS_DIF = {'': 'Todos', PRECO: 'Preço alterado', NOVO: 'Código novo', REMOVIDO: 'Removido', UNIDADE: 'Unidade alterada', SEM_COMPONENTES: 'Composição sem componentes', DIVERGENCIA_TOTAL: 'Divergência de total', COEFICIENTE: 'Coeficientes alterados'};
    function pgComparacao() {
        if (!S.d.publicacoes.length || !S.det) { return semPub(); }
        var c = (S.det.resumo.comparacao || null);
        if (!c) { return selPub() + '<div class="tz-card"><div class="tz-body tz-sub">A comparação é gerada na preparação dos dados. Ainda não há resultado para esta publicação.</div></div>'; }
        function k(l, v, n, cls) { return '<div class="tz-card tz-kpi"><div class="l">' + l + '</div><div class="v">' + dec(v, 0) + '</div><div class="n ' + (cls || '') + '">' + n + '</div></div>'; }
        var h = selPub() + (c.sem_anterior ? '<div class="tz-alert">Não há competência anterior publicada: a comparação mostra apenas as verificações internas (composições sem componentes e divergência de totais).</div>' : '<p class="tz-sub" style="margin:0 0 10px">Comparando com <b>' + esc(c.anterior) + '</b>.</p>');
        h += '<div class="tz-kpis">' + k('Preços alterados', c.precos_alterados, c.itens_comuns ? dec(c.precos_alterados / c.itens_comuns * 100, 1) + '% dos itens comuns' : '—') + k('Variações acima de ' + dec(c.limite_variacao_pct, 0) + '%', c.acima_limite, 'Exigem ciência', c.acima_limite ? 'warn' : '') +
            k('Códigos novos', c.novos, 'Insumos e composições') + k('Itens removidos', c.removidos, dec(c.removidos_pct, 1) + '% da base anterior', c.removidos ? 'red' : '') + '</div>';
        h += '<div class="tz-mini"><div><span>Unidade alterada</span><b>' + dec(c.unidade_alterada, 0) + '</b></div><div><span>Composição sem componentes</span><b>' + dec(c.sem_componentes, 0) + '</b></div><div><span>Divergência de totais</span><b>' + dec(c.divergencia_total, 0) + '</b></div><div><span>Coeficientes alterados</span><b>' + dec(c.coef_alterados, 0) + ' comp.</b></div></div>';
        var f = S.dif;
        h += '<div class="tz-card"><div class="tz-body"><div class="tz-filters"><input class="tz-in" id="snDifBusca" placeholder="Código ou descrição" value="' + esc(f.busca) + '"><select class="tz-sel sem-chosen" id="snDifTipo">' +
            $.map(TIPOS_DIF, function (n, t) { return '<option value="' + t + '"' + (f.tipo === t ? ' selected' : '') + '>' + n + '</option>'; }).join('') + '</select><select class="tz-sel sem-chosen" id="snDifReg"><option value="">Todos os regimes</option><option value="NAO_DESONERADO"' + (f.regime === 'NAO_DESONERADO' ? ' selected' : '') + '>Não desonerado</option><option value="DESONERADO"' + (f.regime === 'DESONERADO' ? ' selected' : '') + '>Desonerado</option></select>' +
            '<label style="display:flex;gap:6px;align-items:center;margin:0;font-size:12px"><input type="checkbox" id="snDifAlerta"' + (f.alerta ? ' checked' : '') + '> Só alertas</label>' + btn('id="snDifBuscar"', 'Filtrar', 'primary', 'fa-search') + '</div><div id="snDifTab">' + difTabela() + '</div></div></div>';
        if (!S.difRes) { carregarDif(); }
        return h;
    }
    function difTabela() {
        var r = S.difRes;
        if (!r) { return '<div class="tz-sub">Carregando...</div>'; }
        var l = $.map(r.linhas, function (x) {
            var imp = x.impacto ? x.impacto + ' composição(ões)' : '—';
            var var_ = x.variacao_pct === null ? (x.detalhe ? esc(x.detalhe) : '—') : badge((x.variacao_pct > 0 ? '+' : '') + dec(x.variacao_pct, 1) + '%', x.alerta ? 'orange' : 'green');
            return '<tr><td>' + esc(x.codigo) + '</td><td>' + esc(x.descricao || '') + '</td><td>' + esc(TIPOS_DIF[x.tipo] || x.tipo) + '</td><td class="tz-nw">' + (x.anterior === null ? '—' : brl(x.anterior)) + '</td><td class="tz-nw">' + (x.novo === null ? '—' : brl(x.novo)) + '</td><td>' + var_ + '</td><td>' + imp + '</td><td>' + (x.alerta ? badge('Revisar', 'orange') : badge('Normal', 'green')) + '</td></tr>';
        });
        var ult = Math.max(1, Math.ceil(r.total / 50));
        return tabela(['Código', 'Descrição', 'Tipo', 'Anterior', 'Nova', 'Variação', 'Impacto', 'Situação'], l, 'Nenhuma diferença para o filtro.') +
            '<div class="sn-pager"><span class="tz-sub">' + dec(r.total, 0) + ' registro(s)</span>' + btn('data-pag="-1"' + (r.pagina <= 1 ? ' disabled' : ''), '‹ Anterior') + '<span>' + r.pagina + ' / ' + ult + '</span>' + btn('data-pag="1"' + (r.pagina >= ult ? ' disabled' : ''), 'Próxima ›') + '</div>';
    }
    function carregarDif() {
        var id = pubAtual(); if (!id) { return; }
        req('GET', url(C.urls.diferencas, id), S.dif).then(function (r) { S.difRes = r; $('#snDifTab').html(difTabela()); }, erro);
    }

    function pgItens() {
        var r = S.itRes, f = S.it, h = '<p class="tz-sub" style="margin:0 0 10px">Itens (insumos e composições) já importados e <b>publicados</b> na base, disponíveis para novos orçamentos.</p>';
        if (!r) { carregarItens(); return h + '<div class="tz-card"><div class="tz-body tz-sub"><i class="fas fa-spinner fa-spin"></i> Carregando itens publicados...</div></div>'; }
        if (!r.competencias.length) { return h + '<div class="tz-card"><div class="tz-body tz-sub">Nenhuma competência publicada ainda. Aprove uma publicação na aba "Aprovação e publicação".</div></div>'; }
        var selc = r.selecionada.competencia + '|' + r.selecionada.revisao;
        var opt = function (v, t, atual) { return '<option value="' + esc(v) + '"' + (String(atual) === String(v) ? ' selected' : '') + '>' + esc(t) + '</option>'; };
        h += '<div class="tz-card"><div class="tz-body"><div class="sn-itfiltros">' +
            '<select class="sn-chosen" id="snItComp" data-placeholder="Competência">' + $.map(r.competencias, function (c) { return opt(c.competencia + '|' + c.revisao, comp(c.competencia, c.revisao), selc); }).join('') + '</select>' +
            '<input class="tz-in" id="snItBusca" placeholder="Código ou descrição (ex.: tijolo, concreto, pedreiro)" value="' + esc(f.busca) + '">' +
            '<select class="sn-chosen" id="snItTipo" data-placeholder="Tipo">' + opt('', 'Insumos e composições', f.tipo) + opt('INSUMO', 'Insumos', f.tipo) + opt('COMPOSICAO', 'Composições', f.tipo) + '</select>' +
            '<select class="sn-chosen sn-classe" id="snItClasse" data-placeholder="Todas as classes">' + opt('', 'Todas as classes', f.classe) + $.map(r.classes, function (c) { return opt(c, c, f.classe); }).join('') + '</select>' +
            '<select class="sn-chosen" id="snItReg" data-placeholder="Regime">' + opt('', 'Todos os regimes', f.regime) + opt('NAO_DESONERADO', 'Não desonerado', f.regime) + opt('DESONERADO', 'Desonerado', f.regime) + '</select>' +
            btn('id="snItBuscar"', 'Filtrar', 'primary', 'fa-search') + '</div><div id="snItTab">' + itensTabela() + '</div></div></div>';
        return h;
    }
    function itensTabela() {
        var r = S.itRes;
        if (!r) { return '<div class="tz-sub"><i class="fas fa-spinner fa-spin"></i> Carregando...</div>'; }
        var l = $.map(r.linhas, function (x) {
            return '<tr><td>' + esc(x.codigo) + '</td><td>' + esc(x.descricao) + '</td><td>' + badge(x.tipo === 'INSUMO' ? 'Insumo' : 'Composição', x.tipo === 'INSUMO' ? 'blue' : '') + '</td><td>' + esc(x.classe || '—') + '</td><td>' + esc(x.unidade || '—') + '</td><td>' + esc(x.regime === 'DESONERADO' ? 'Desonerado' : 'Não desonerado') + '</td><td class="tz-nw"><b>' + brl(x.preco) + '</b></td></tr>';
        });
        var ult = Math.max(1, Math.ceil(r.total / 50));
        return tabela(['Código', 'Descrição', 'Tipo', 'Classe', 'Un.', 'Regime', 'Preço'], l, 'Nenhum item para o filtro.') +
            '<div class="sn-pager"><span class="tz-sub">' + dec(r.total, 0) + ' item(ns)</span>' + btn('data-itpag="-1"' + (r.pagina <= 1 ? ' disabled' : ''), '‹ Anterior') + '<span>' + r.pagina + ' / ' + ult + '</span>' + btn('data-itpag="1"' + (r.pagina >= ult ? ' disabled' : ''), 'Próxima ›') + '</div>';
    }
    function carregarItens() {
        req('GET', C.urls.itens, S.it).then(function (r) {
            S.itRes = r;
            if (S.tab !== 'itens') { return; }
            if ($('#snItTab').length) { $('#snItTab').html(itensTabela()); } else { render(); }
        }, function (x) { S.itRes = {competencias: [], classes: [], total: 0, pagina: 1, linhas: []}; erro(x); if (S.tab === 'itens') { render(); } });
    }

    function pgAprovacao() {
        if (!S.d.publicacoes.length || !S.det) { return semPub(); }
        var p = S.det.publicacao, r = S.det.resumo, c = r.comparacao || {}, alertas = c.variacoes_alerta || 0, aguardando = p.estado === 'AGUARDANDO_APROVACAO';
        var topo = '';
        if (C.perm.aprovar && aguardando) { topo = btn('id="snAprovar"', 'Aprovar competência', 'success', 'fa-check') + ' ' + btn('data-cancelar="' + p.id + '" class="danger"', 'Cancelar publicação', 'danger'); }
        var pend = '<div class="sn-check"><div class="sn-mk' + (alertas ? ' p' : '') + '">' + (alertas ? '!' : '✓') + '</div><div><b>' + alertas + ' variação(ões) acima de ' + dec(c.limite_variacao_pct || 20, 0) + '%</b><small>' + (alertas ? 'Exigem ciência do aprovador' : 'Nenhuma exige ciência') + '</small></div>' + badge(alertas ? 'Ciência' : 'OK', alertas ? 'orange' : 'green') + '</div>' +
            '<div class="sn-check"><div class="sn-mk' + (c.removidos ? ' p' : '') + '">' + (c.removidos ? '!' : '✓') + '</div><div><b>' + (c.removidos || 0) + ' item(ns) removido(s), ' + (c.sem_componentes || 0) + ' composição(ões) sem componentes</b><small>Revise na aba Comparação mensal</small></div>' + badge(c.removidos || c.sem_componentes ? 'Revisar' : 'OK', c.removidos || c.sem_componentes ? 'orange' : 'green') + '</div>' +
            '<div class="sn-check"><div class="sn-mk">✓</div><div><b>Integridade da carga</b><small>Staging reconciliado com a importação (transação única)</small></div>' + badge('OK', 'green') + '</div>';
        var hist = $.map(S.det.aprovacoes, function (a) { return '<tr><td>' + dh(a.created_at) + '</td><td>' + esc(a.decisao === 'APROVADA' ? 'Aprovada' : 'Cancelada') + '</td><td>' + esc(a.usuario || '') + '</td><td>' + esc(a.justificativa || '—') + '</td><td>' + esc((a.hash_sha256 || '').slice(0, 12)) + '</td></tr>'; });
        return selPub() + '<div class="tz-head" style="margin-bottom:12px"><div></div><div class="tz-actions">' + topo + '</div></div><div class="sn-two"><div class="tz-card"><div class="tz-sec"><h3>Resumo da competência ' + comp(p.competencia, p.revisao) + '</h3>' + badge(estadoNome(p.estado), corEstado(p.estado)) + '</div><div class="tz-body">' +
            '<div class="tz-mini"><div><span>UF</span><b>' + esc(p.uf || C.uf) + '</b></div><div><span>Regimes</span><b>' + esc((p.regimes || '—').replace(/NAO_DESONERADO/g, 'Não deson.').replace(/DESONERADO/g, 'Deson.')) + '</b></div><div><span>Revisão</span><b>' + (p.revisao ? 'R' + p.revisao : 'Original') + '</b></div><div><span>Hash</span><b>' + (p.hash_sha256 ? 'Validado' : '—') + '</b></div></div>' +
            '<div class="tz-alert">Publicar esta competência não recalcula orçamentos existentes. Cada orçamento continua vinculado à competência, ao regime e à revisão já utilizados.</div>' +
            (p.retificacao ? '<div class="tz-alert">Retificação: o arquivo é diferente da revisão anterior desta competência. Compare as revisões e informe a justificativa ao aprovar.</div>' : '') +
            '<h4 style="font-size:12px;margin:12px 0 8px">Histórico de decisões</h4>' + tabela(['Data', 'Decisão', 'Usuário', 'Justificativa', 'Hash'], hist, 'Nenhuma decisão registrada.') + '</div></div>' +
            '<div class="tz-card"><div class="tz-sec"><h3>Pendências</h3></div><div class="tz-body">' + pend + '</div></div></div>';
    }

    function pgLogs() {
        var l = S.d.logs.slice().reverse();
        var h = $.map(l, function (x) { return '<span class="' + x.nivel + '">[' + dh(x.created_at) + '] ' + x.nivel + '</span> ' + esc(x.mensagem) + (x.usuario && x.usuario !== 'sistema' ? ' <i>(' + esc(x.usuario) + ')</i>' : '') + (x.publicacao_id ? ' <small>#' + x.publicacao_id + '</small>' : ''); }).join('<br>');
        return '<div class="tz-card"><div class="tz-body"><div class="sn-log">' + (h || 'Nenhum log registrado.') + '</div></div></div>';
    }

    function pgConfig() {
        var c = S.d.config, ro = C.perm.configurar ? '' : ' readonly';
        function f(l, v, attr, cls) { return '<div class="' + (cls || '') + '"><label>' + l + '</label><input ' + (attr || 'readonly') + ' value="' + esc(v) + '"></div>'; }
        return '<div class="tz-card"><div class="tz-sec"><h3>Configurações da automação</h3>' + (C.perm.configurar ? btn('id="snSalvarCfg"', 'Salvar configurações', 'primary', 'fa-save') : '') + '</div><div class="tz-body"><div class="sn-cfg">' +
            f('Horário da verificação', c.horario + ' (definido em SINAPI_HORARIO)') + f('Frequência', c.frequencia) + f('Fila', c.fila + ' · conexão ' + c.queue_conexao) +
            f('Tentativas / backoff (s)', c.tentativas + ' · ' + c.backoff) + f('Limite do arquivo (MB)', c.max_mb, 'id="cfgMax" inputmode="numeric"' + ro) + f('Alerta de variação (%)', dec(c.limite_variacao_pct, 2), 'id="cfgLim" inputmode="decimal"' + ro) +
            f('UF', c.uf) + f('Publicação automática', c.publicacao_automatica) + f('Notificar por e-mail (separe por vírgula)', c.notificar, 'id="cfgNot" placeholder="nome@empresa.com.br"' + ro) +
            f('Fonte oficial configurada', c.fonte, 'readonly', 'full') + f('Domínios permitidos', c.dominios, 'readonly', 'full') + '</div></div></div>';
    }

    /* ------------------------------------------------------------------ modais proprios (abaixo do SweetAlert) */
    function modal(titulo, corpo, botoes) {
        var $bg = $('<div class="tz-modal-bg"><div class="tz-modal sm"><div class="tz-mh"><b>' + esc(titulo) + '</b><button type="button" class="tz-btn sm" data-x>✕</button></div><div class="tz-mb">' + corpo + '</div><div class="tz-mf"></div></div></div>');
        var m = {$el: $bg, close: function () { $bg.remove(); }};
        $bg.on('click', '[data-x]', m.close);
        $.each(botoes, function (i, b) { var $b = $('<button type="button" class="tz-btn ' + (b.cls || '') + '">' + b.t + '</button>'); $b.on('click', function () { b.fn(m); }); $bg.find('.tz-mf').append($b); });
        $bg.appendTo('body');
        return m;
    }

    /* ------------------------------------------------------------------ eventos */
    $(document).on('click', '[data-tab]', function () { S.tab = $(this).data('tab'); render(); });
    $(document).on('click', '[data-sub]', function () { S.sub = $(this).data('sub'); render(); });
    $(document).on('change', '#snPub', function () { S.pub = parseInt(this.value, 10); S.difRes = null; S.dif.pagina = 1; carregar(); });
    $(document).on('click', '[data-ver]', function () { S.pub = parseInt($(this).data('ver'), 10); S.difRes = null; S.tab = 'validacao'; carregar(); });
    $(document).on('click', '#snVerificar', function () {
        confirmar('Verificar a CAIXA agora?', 'Consulta a lista oficial de relatórios mensais e, se houver competência nova ou retificação, baixa, valida e prepara o arquivo. ' + (C.async ? 'Será enviado para a fila "sinapi".' : 'Roda agora, dentro do clique: o ZIP completo leva cerca de 1 a 2 minutos.') + ' A publicação só acontece depois da sua aprovação.', 'Verificar').then(function (s) { if (s) { agir(req('POST', C.urls.verificar, {}), null, 'Verificando a CAIXA...'); } });
    });
    $(document).on('click', '[data-reproc]', function () {
        var id = $(this).data('reproc');
        confirmar('Reprocessar a etapa com falha?', 'Somente a etapa que falhou será executada de novo; nada é duplicado.', 'Reprocessar').then(function (s) { if (s) { agir(req('POST', url(C.urls.reprocessar, id), {}), null, 'Reprocessando a etapa com falha...'); } });
    });
    $(document).on('click', '[data-cancelar]', function () {
        var id = $(this).data('cancelar');
        pedirTexto('Cancelar a publicação', 'Justificativa do cancelamento (fica na auditoria)', 10).then(function (j) { if (j) { agir(req('POST', url(C.urls.cancelar, id), {justificativa: j}), null, 'Cancelando a publicação...', true); } });
    });
    $(document).on('click', '[data-excluir]', function () {
        var id = $(this).data('excluir');
        var ehPub = !!$.grep(S.d.publicacoes, function (x) { return x.id == id && ['PUBLICADA', 'IMPORTADA'].indexOf(x.estado) >= 0; }).length;
        pedirTexto('Excluir o processo todo', 'Justificativa da exclusão (fica no log de auditoria)', 10).then(function (jst) {
            if (!jst) { return; }
            confirmar('Excluir definitivamente?', (ehPub ? 'ATENÇÃO: esta competência já está importada na base. Serão apagados também os preços e coeficientes importados (novos orçamentos deixam de usá-la). ' : '') + 'Serão apagados o registro, a validação, a comparação, os dados em staging e os arquivos baixados desta publicação. Não é possível desfazer.', 'Excluir').then(function (s) {
                if (!s) { return; }
                agir(req('POST', url(C.urls.excluir, id), {justificativa: jst}), function () { if (S.pub == id) { S.pub = null; } }, 'Excluindo o processo e os arquivos...', true);
            });
        });
    });
    $(document).on('click', '#snLink', function () {
        modal('Colar o link do ZIP da CAIXA', '<div class="tz-alert">No site da CAIXA (SINAPI → Relatórios Mensais → "Relatórios a partir de 2025"), clique com o botão direito no <b>ZIP em formato XLSX</b> do mês e escolha "Copiar endereço do link". Cole abaixo. O sistema baixa, valida e prepara; a publicação só acontece depois da sua aprovação.</div>' +
            '<div class="tz-fg"><div class="tz-f full"><label>Link do ZIP (https://…caixa.gov.br/…)</label><input class="tz-in" name="url" maxlength="500" placeholder="https://www.caixa.gov.br/Downloads/..."></div>' +
            '<div class="tz-f mid"><label>Competência (opcional)</label><input class="tz-in" type="month" name="competencia"></div><div class="tz-f desc"><label>&nbsp;</label><span class="tz-sub">Deixe em branco para o sistema ler a competência do nome do arquivo.</span></div></div>',
            [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Baixar e validar', cls: 'primary', fn: function (m) {
                var url = $.trim(m.$el.find('[name=url]').val());
                if (!url) { erro(['Cole o link do ZIP.']); return; }
                if (S.ocupado) { return; } S.ocupado = true;
                var pr = req('POST', C.urls.link, {url: url, competencia: m.$el.find('[name=competencia]').val()});
                acompanhar('Baixando e validando o ZIP...', pr, 'Download, validação e preparação (3 a 5 minutos). Não feche esta tela.');
                pr.then(function (r) { S.ocupado = false; m.close(); S.pub = r.id; S.tab = 'painel'; carregar().then(function () { concluir(r.message, true); }); }, function (x) { S.ocupado = false; erro(x); });
            }}]);
    });
    $(document).on('click', '#snManual', function () {
        var d = new Date(), mes = d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2);
        modal('Importação manual de contingência', '<div class="tz-fg"><div class="tz-f mid"><label>Competência</label><input class="tz-in" type="month" name="competencia" value="' + mes + '"></div><div class="tz-f"><label>UF</label><input class="tz-in" value="' + C.uf + '" readonly></div>' +
            '<div class="tz-f full"><label>Arquivo ZIP/XLSX oficial</label><input class="tz-in" type="file" name="arquivo" accept=".zip,.xlsx"></div></div><div class="tz-alert" style="margin-top:12px">O upload passa pelas mesmas validações do job automático e não publica nada sem aprovação humana.</div>',
            [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Enviar e validar', cls: 'primary', fn: function (m) {
                var f = m.$el.find('[name=arquivo]')[0].files[0];
                if (!f) { erro(['Selecione o arquivo.']); return; }
                var fd = new FormData(); fd.append('competencia', m.$el.find('[name=competencia]').val()); fd.append('arquivo', f);
                if (S.ocupado) { return; } S.ocupado = true;
                var pr = req('POST', C.urls.manual, null, fd);
                acompanhar('Enviando e validando o arquivo...', pr, 'Upload, validação e preparação (3 a 5 minutos). Não feche esta tela.');
                pr.then(function (r) { S.ocupado = false; m.close(); S.pub = r.id; S.tab = 'painel'; carregar().then(function () { concluir(r.message, true); }); }, function (x) { S.ocupado = false; erro(x); });
            }}]);
    });
    $(document).on('click', '#snAprovar', function () {
        var p = S.det.publicacao, c = (S.det.resumo.comparacao || {}), al = c.variacoes_alerta || 0;
        modal('Aprovar e publicar ' + comp(p.competencia, p.revisao), (al ? '<div class="tz-alert">Confirme a ciência sobre <b>' + al + '</b> variação(ões) acima do limite de ' + dec(c.limite_variacao_pct || 20, 0) + '%. A publicação será restrita a novos orçamentos.</div>' : '<div class="tz-alert ok">Nenhuma variação acima do limite. A publicação será restrita a novos orçamentos.</div>') +
            '<div class="tz-fg"><div class="tz-f full"><label>Justificativa' + (al || p.retificacao ? ' (obrigatória)' : '') + '</label><textarea class="tz-in" name="justificativa" rows="3" maxlength="1000"></textarea></div>' +
            (al ? '<div class="tz-f full"><label style="display:flex;gap:8px;align-items:center;margin:0"><input type="checkbox" name="ciente" value="1"> Li o relatório e estou ciente das variações acima do limite</label></div>' : '') + '</div>',
            [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: 'Aprovar e publicar', cls: 'success', fn: function (m) {
                var dados = {justificativa: m.$el.find('[name=justificativa]').val(), ciente: m.$el.find('[name=ciente]').is(':checked') ? 1 : 0};
                if (S.ocupado) { return; } S.ocupado = true;
                processando('Aprovando e publicando...', 'Importando os dados para a base. Não feche esta tela.');
                req('POST', url(C.urls.aprovar, p.id), dados).then(function (r) { S.ocupado = false; m.close(); carregar().then(function () { ok(r.message); }); }, function (x) { S.ocupado = false; erro(x); });
            }}]);
    });
    $(document).on('click', '#snDifBuscar', function () {
        S.dif = {tipo: $('#snDifTipo').val(), regime: $('#snDifReg').val(), alerta: $('#snDifAlerta').is(':checked') ? 1 : 0, busca: $.trim($('#snDifBusca').val()), pagina: 1};
        S.difRes = null; $('#snDifTab').html('<div class="tz-sub">Carregando...</div>'); carregarDif();
    });
    $(document).on('keydown', '#snDifBusca', function (e) { if (e.key === 'Enter') { $('#snDifBuscar').trigger('click'); } });
    $(document).on('click', '#snItBuscar', function () {
        S.it = {comp: $('#snItComp').val(), regime: $('#snItReg').val(), tipo: $('#snItTipo').val(), classe: $('#snItClasse').val(), busca: $.trim($('#snItBusca').val()), pagina: 1};
        $('#snItTab').html('<div class="tz-sub"><i class="fas fa-spinner fa-spin"></i> Carregando...</div>'); carregarItens();
    });
    $(document).on('change', '#snItComp', function () { $('#snItClasse').val('').trigger('chosen:updated'); $('#snItBuscar').trigger('click'); });
    $(document).on('keydown', '#snItBusca', function (e) { if (e.key === 'Enter') { $('#snItBuscar').trigger('click'); } });
    $(document).on('click', '[data-itpag]', function () {
        if ($(this).prop('disabled')) { return; }
        S.it.pagina = Math.max(1, S.it.pagina + parseInt($(this).data('itpag'), 10)); $('#snItTab').html('<div class="tz-sub"><i class="fas fa-spinner fa-spin"></i> Carregando...</div>'); carregarItens();
    });
    $(document).on('click', '[data-pag]', function () {
        if ($(this).prop('disabled')) { return; }
        S.dif.pagina = Math.max(1, S.dif.pagina + parseInt($(this).data('pag'), 10)); S.difRes = null; carregarDif();
    });
    $(document).on('click', '#snSalvarCfg', function () {
        agir(req('POST', C.urls.config, {limite_variacao_pct: $('#cfgLim').val(), max_mb: $('#cfgMax').val(), notificar: $('#cfgNot').val()}), null, 'Salvando configurações...', true);
    });

    carregar();
})(jQuery);
