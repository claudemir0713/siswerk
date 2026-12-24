/* Estruturacao do Empreendimento: painel + area de trabalho do empreendimento (abas), tudo via jQuery/AJAX.
 * Mensagens de erro e confirmacoes em SweetAlert (o schmitt-swal.js coloca o Swal acima de qualquer modal).
 * Reaproveita o visual (tz-*) e os padroes do modulo de Aquisicao de Terreno. */
(function ($) {
    'use strict';
    var C = window.EMP;
    if (!C) return;

    var token = $('meta[name="csrf-token"]').attr('content');
    var ORDEM = Object.keys(C.etapas);
    var S = {id: null, d: null, tab: 'dados', sub: 'tipologias', node: null, viab: null, ocupado: false};
    var COR_SIT = {'Planejada': '', 'Configurada': 'green', 'Reservada': 'orange', 'Bloqueada': 'red'};
    /* dicas de ajuda: ligadas por padrao; o usuario pode ocultar (preferencia guardada no navegador) */
    S.dicas = (function () { try { return localStorage.getItem('empDicas2') === '1'; } catch (e) { return false; } })();

    /* texto de ajuda no topo de cada aba */
    var HELP = {
        dados: 'Identificação do empreendimento, herdada do terreno adquirido. Confirme nome, tipo, empresa ou SPE, prazos e os parâmetros que valem para toda a estruturação (margem e TIR mínimas, BDI e índice). Os dados do terreno de origem ficam somente para leitura.',
        tipologias: 'Tipologia é um modelo de unidade que se repete (ex.: Apartamento Tipo A, 2 quartos). Cadastre cada modelo com área, quartos, vagas, preço e quantidade. O VGV preliminar é a soma de preço × quantidade, e as unidades são geradas a partir daqui, na aba Estrutura física.',
        areas: 'Quadro de áreas calculado pela estrutura física (unidades, garagens, áreas comuns e infraestrutura), comparado com o quadro informado pela arquitetura. Cadastre abaixo os números da arquitetura e vincule cada um ao grupo calculado: o sistema diz se confere (tolerância de 0,5%).',
        diferenciais: 'O que diferencia o produto (lazer, infraestrutura, acabamentos) e em que situação está: incluído no escopo, premissa da viabilidade, a analisar ou descartado. Ajuda a medir o impacto em custo e preço.',
        premissas: 'Premissas comerciais: preço médio, ritmo de vendas e condições de pagamento (entrada, parcelas durante a obra e saldo nas chaves). Alimentam a viabilidade e o futuro módulo Comercial.',
        estrutura: 'Monte a hierarquia física (obra › bloco › pavimento) e as unidades. O "Assistente da estrutura" classifica os pavimentos por intervalo (De / Até), distribui as tipologias e gera tudo em lote, com prévia, e o lote pode ser desfeito. Ele cria as unidades das tipologias e "Calcular frações ideais" distribui 100% pela área. A soma das frações precisa fechar em 100% para liberar o empreendimento.',
        projetos: 'Controle cada disciplina de projeto: responsável, versão, entrega, ART/RRT e compatibilização. Cada envio gera uma nova versão e as anteriores são preservadas. Os projetos marcados como "mínimos" precisam estar aprovados e com ART/RRT para a liberação.',
        licencas: 'Acompanhe licenças e aprovações por órgão (protocolo, previsão, validade e documentos). As bloqueadoras, como o Alvará de Construção e o Registro da Incorporação, impedem a liberação enquanto não forem aprovadas.',
        viabilidade: 'Consolida o VGV e os custos (terreno, construção, projetos, licenças, comercial, tributos e financeiro) e calcula margem e TIR nos cenários conservador, provável e otimista, comparando com a viabilidade da compra. Congele a versão para enviá-la à aprovação final.',
        liberacao: 'Reúne o que falta para liberar o empreendimento: o checklist de bloqueadores. Com tudo ok, "Liberar empreendimento" abre Orçamento e Planejamento, Comercial, Engenharia e Financeiro.',
        historico: 'Auditoria: quem fez o quê, quando e com qual justificativa.'
    };
    /* dica sob o campo, pelo nome do campo; DICAS_ENT sobrepoe por cadastro quando o mesmo nome significa outra coisa */
    var DICAS = {
        tipo: 'Regime do produto: residencial vertical ou horizontal, comercial, uso misto ou loteamento.',
        padrao: 'Padrão de acabamento; orienta o custo de construção.',
        ca_cod: 'Centro de custo criado na aquisição do terreno. Não é editável.',
        modelo_societario: 'Empresa atual: o empreendimento fica na própria empresa. Nova SPE: sociedade criada só para ele.',
        patrimonio_afetacao: 'Regime que separa o terreno e os recursos do empreendimento do patrimônio da incorporadora (Lei 10.931/2004), protegendo compradores e a obra. "Previsto" = será adotado.',
        spe_razao: 'Preencha só se o modelo for Nova SPE.', spe_cnpj: 'Pode ficar vazio até a constituição da SPE.',
        prev_lancamento: 'Data em que as vendas serão lançadas.', inicio_previsto: 'Início da obra. Com a conclusão, define o prazo usado na viabilidade.',
        conclusao_prevista: 'Entrega prevista da obra.', inicio_vendas: 'Quando as vendas começam (pode ser diferente do lançamento).',
        moeda: 'Moeda-base dos valores do empreendimento.', indice: 'Índice que corrige os valores ao longo do tempo (ex.: CUB-SC para obra).',
        competencia: 'Mês de referência dos valores, no formato AAAA-MM.', bdi: 'Benefícios e despesas indiretas: percentual somado ao custo direto da obra.',
        margem_minima: 'Margem sobre o VGV abaixo da qual a aprovação final exige justificativa.', tir_minima: 'TIR anual mínima aceitável; abaixo dela a aprovação final exige justificativa.',
        preco_m2: 'Preço médio de venda por m² privativo.', vendas_mes: 'Quantas unidades se espera vender por mês; define em quantos meses a receita entra.',
        entrada_pct: 'Percentual do preço pago na assinatura.', parcelas_obra: 'Número de parcelas mensais que o comprador paga durante a obra, entre a entrada e a entrega das chaves.',
        saldo_chaves_pct: 'Percentual do preço pago na entrega das chaves.',
        funcao: 'Papel no empreendimento (ex.: Arquitetura, Engenharia, Jurídico).', cli_cod: 'Código do cadastro de clientes/fornecedores, se já existir.', registro: 'Número do registro no conselho (CREA/CAU).',
        area_privativa: 'Área de uso exclusivo, em m².', area_comum: 'Rateio de área comum da unidade; somada à privativa forma a área total.', area_construida: 'Área construída do grupo, incluindo paredes e circulação.',
        quartos: 'Herdado pelas unidades geradas a partir deste modelo.', preco: 'Preço de venda previsto de uma unidade; o VGV é preço × quantidade.', quantidade: 'Quantas unidades deste modelo o empreendimento terá.',
        grupo: 'Agrupamento do quadro (ex.: Unidades residenciais, Garagens, Lazer).', validacao: 'Preliminar, Revisar ou Conferida (validada pela arquitetura).',
        estrutura_id: 'Bloco ou pavimento onde a unidade fica.', tipologia_id: 'Modelo que define áreas, quartos e vagas iniciais.', fracao_ideal: 'Parcela do terreno e das áreas comuns que cabe à unidade, em %. A soma de todas deve fechar em 100%.',
        vaga_ident: 'Identificação da(s) vaga(s) de garagem da unidade.', posicao_solar: 'Orientação da unidade em relação ao sol.',
        pai_id: 'Em qual item este fica (um pavimento fica dentro de um bloco).', ordem: 'Posição na lista; o menor aparece primeiro.',
        disciplina: 'Ex.: Arquitetônico, Estrutural, Hidrossanitário.', minimo: 'Projeto mínimo precisa estar aprovado e com ART/RRT para liberar o empreendimento.',
        art_rrt_numero: 'Número da ART (CREA) ou RRT (CAU) do responsável técnico.', art_rrt_situacao: 'Fica Pendente até o recebimento do documento.', proxima_entrega: 'Data prevista da próxima entrega.',
        projeto_id: 'Projeto em que o conflito foi encontrado; deixe vazio para uma pendência geral.',
        orgao: 'Órgão que emite a licença (ex.: Prefeitura, CBMSC).', protocolo: 'Número do protocolo no órgão.', data_protocolo: 'Data em que o pedido foi protocolado.',
        previsao: 'Data esperada para a emissão.', validade: 'Fim da validade da licença.', bloqueio: 'Marque se a liberação do empreendimento depende desta licença.', pendencias: 'O que falta para o órgão aprovar.',
        vgv: 'Receita total projetada com a venda de todas as unidades.', custo_terreno: 'Terreno incorporado na aquisição; quando herdado, não é editável.', custo_construcao: 'Custo direto da obra (já com BDI, se aplicável).',
        custo_projetos: 'Projetos e consultorias técnicas.', custo_licencas: 'Taxas e licenças (alvará, incorporação, ambiental...).', custo_comercial: 'Corretagem, marketing, estande e demais despesas de venda.',
        tributos: 'Impostos sobre a receita (ex.: RET).', custo_financeiro: 'Juros e custos do financiamento da obra.', prazo_meses: 'Duração da obra em meses; é a base do cálculo da TIR.',
        alcada: 'Instância que vai decidir (ex.: Diretoria).', data_alvo: 'Data em que se espera a decisão.',
        bloco: 'Letra ou nome do bloco (ex.: A).', pavimentos: 'Quantidade de pavimentos onde as unidades serão distribuídas.',
        decisao: 'Aprovar libera a continuidade; Retornar devolve para ajustes; Recusar encerra a solicitação.'
    };
    var DICAS_ENT = {
        tipologias: {codigo: 'Identificador do modelo (ex.: TIP-A).', descricao: 'Nome do modelo (ex.: Apartamento 2 quartos).'},
        diferenciais: {situacao: 'Incluído: já no escopo. Premissa: assumido na viabilidade. Analisar: falta avaliar custo e preço. Descartado: fora do produto.'},
        estrutura: {tipo: 'Nível da hierarquia: obra, bloco, pavimento, garagem, área comum ou infraestrutura.', nome: 'Ex.: Bloco B, Pavimento 03, Subsolo.',
            area_construida: 'Área construída do pavimento ou item (obra e bloco não recebem). Obrigatória para concluir a estrutura.',
            computavel: 'Desmarque para áreas que não contam no índice de aproveitamento do plano diretor (ex.: subsolo, pilotis).'},
        areas: {vinculo: 'Escolha o grupo da estrutura que este número da arquitetura deve conferir. O sistema compara e mostra se confere.'},
        unidades: {numero: 'Identificação única da unidade (ex.: A-101).', situacao: 'Planejada, Configurada (dados completos), Reservada (pelo Comercial) ou Bloqueada.'},
        projetos: {situacao: 'Estágio do projeto; só Aprovado e Entregue contam para a liberação.'},
        licencas: {situacao: 'Só "Aprovada" libera uma licença bloqueadora.'}
    };

    /* ------------------------------------------------------------------ utilidades */
    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
        });
    }
    function brl(n) { return 'R$ ' + (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function dec(n, c) { return (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: c === undefined ? 2 : c, maximumFractionDigits: c === undefined ? 2 : c}); }
    function dec6(n) { return (Number(n) || 0).toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 6}); }
    function pct(n) { return n === null || n === undefined || n === '' ? '—' : dec(n) + '%'; }
    function fmtData(d) {
        var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
        return m ? m[3] + '/' + m[2] + '/' + m[1] : '—';
    }
    function fmtDH(d) {
        var m = String(d || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        return m ? m[3] + '/' + m[2] + '/' + m[1] + ' ' + m[4] + ':' + m[5] : (d || '');
    }
    function eu(id, path) { return C.base + '/' + id + (path || ''); }
    function P(a) { return !!(S.d && S.d.permissoes && S.d.permissoes[a]); }
    function aberto() { return S.d && S.d.empreendimento.status === 'ATIVO'; }
    function can(a) { return P(a) && aberto(); }
    function badge(txt, cor) { return '<span class="tz-badge ' + (cor || '') + '">' + esc(txt) + '</span>'; }
    function lin(k, v) { return '<tr><td class="tz-sub tz-nw" style="width:210px">' + esc(k) + '</td><td>' + (v === null || v === undefined || v === '' ? '—' : esc(v)) + '</td></tr>'; }
    function sec(titulo, acoes) { return '<div class="tz-sec" style="padding:0 0 10px;border:0"><h3>' + esc(titulo) + '</h3><div class="tz-ib">' + (acoes || '') + '</div></div>'; }
    function btn(attr, txt, cls, icone) { return '<button type="button" class="tz-btn ' + (cls || 'sm') + '" ' + attr + '>' + (icone ? '<i class="fas ' + icone + '"></i> ' : '') + txt + '</button>'; }
    function tabela(cab, linhas, vazio, cols) {
        return '<div class="tz-tw"><table class="tz-tbl"><thead><tr>' + cab.map(function (c) { return '<th>' + c + '</th>'; }).join('') + '</tr></thead><tbody>' +
            (linhas.length ? linhas.join('') : '<tr><td colspan="' + (cols || cab.length) + '" class="tz-sub">' + esc(vazio || 'Nenhum registro.') + '</td></tr>') + '</tbody></table></div>';
    }
    function sel1(arr, id) { return $.grep(arr || [], function (x) { return x.id == id; })[0]; }

    function req(metodo, endereco, dados, fd) {
        var o = {url: endereco, type: metodo === 'GET' ? 'GET' : 'POST', dataType: 'json', headers: {'X-CSRF-TOKEN': token}};
        if (fd) {
            if (metodo !== 'POST') fd.append('_method', metodo);
            o.data = fd; o.processData = false; o.contentType = false;
        } else if (metodo === 'GET') {
            o.data = dados;
        } else {
            o.data = $.extend({_method: metodo}, dados);
        }
        return $.ajax(o);
    }
    function errosDe(xhr) {
        var j = xhr.responseJSON || {};
        if (j.erros) return j.erros;
        if (j.errors) { var l = []; $.each(j.errors, function (k, v) { l = l.concat(v); }); return l; }
        if (xhr.status === 403) return ['Você não tem permissão para esta ação.'];
        if (xhr.status === 419) return ['Sua sessão expirou. Recarregue a página e tente novamente.'];
        if (xhr.status === 429) return ['Muitas requisições. Aguarde alguns segundos.'];
        if (xhr.status === 413) return ['O arquivo é maior que o limite aceito pelo servidor.'];
        return ['Não foi possível concluir a operação. Tente novamente.'];
    }
    function erro(xhr) {
        var l = $.isArray(xhr) ? xhr : errosDe(xhr);
        var html = l.length > 1 ? '<div style="text-align:left"><b>' + esc(l[0]) + '</b><ul style="margin:8px 0 0 18px">' + l.slice(1).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' : esc(l[0]);
        return Swal.fire({title: 'Atenção', html: html, type: 'error', icon: 'error', confirmButtonText: 'Entendi'});
    }
    function ok(msg) { return Swal.fire({title: 'Sucesso', text: msg, type: 'success', icon: 'success', timer: 1600, showConfirmButton: false}); }
    function confirmar(titulo, texto, botao) {
        return Swal.fire({title: titulo, text: texto, type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: botao || 'Confirmar', cancelButtonText: 'Cancelar'})
            .then(function (r) { return !!(r && (r.value || r.isConfirmed)); });
    }
    function pedirTexto(titulo, rotulo, min) {
        return Swal.fire({
            title: titulo, input: 'textarea', inputPlaceholder: rotulo, showCancelButton: true, confirmButtonText: 'Confirmar', cancelButtonText: 'Cancelar',
            inputValidator: function (v) { return (!v || v.trim().length < (min || 10)) ? 'Informe ao menos ' + (min || 10) + ' caracteres.' : null; }
        }).then(function (r) { return (r && (r.value || r.isConfirmed) && r.value) ? String(r.value).trim() : null; });
    }
    /** Executa a chamada e recarrega o empreendimento aberto. */
    function agir(promessa) {
        if (S.ocupado) return $.Deferred().reject().promise();
        S.ocupado = true;
        return promessa.then(function (r) {
            S.ocupado = false;
            return carregar(S.id).then(function () { return ok(r && r.message); });
        }, function (xhr) { S.ocupado = false; erro(xhr); });
    }

    /* ------------------------------------------------------------------ select pesquisavel (mesmo componente do modulo de Terrenos) */
    var ssSeq = 0;
    function semAcento(s) { return String(s === null || s === undefined ? '' : s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
    function destacar(texto, termos) {
        var chars = Array.from(texto), n = chars.map(function (c) { var r = semAcento(c); return r.length === 1 ? r : c.toLowerCase(); }), marc = [], base = n.join('');
        if (base.length !== chars.length || !termos.length) return esc(texto);
        $.each(termos, function (i, t) { var p = base.indexOf(t); while (p >= 0) { for (var k = p; k < p + t.length; k++) marc[k] = true; p = base.indexOf(t, p + t.length); } });
        return chars.map(function (c, i) { return marc[i] ? '<mark>' + esc(c) + '</mark>' : esc(c); }).join('').replace(/<\/mark><mark>/g, '');
    }
    function selectPesquisavel(sel) {
        var $sel = $(sel);
        if ($sel.data('ss') || $sel.prop('multiple')) return;
        var id = ++ssSeq, ns = '.tzss' + id;
        var opts = $sel.find('option').map(function () { return {v: this.value, t: $.trim(this.text)}; }).get();
        var comBusca = opts.length > 7;
        var $w = $('<div class="tz-ss"><button type="button" class="tz-ss-btn"><span class="tz-ss-txt"></span></button></div>');
        $sel.data('ss', 1).hide().after($w);
        var $btn = $w.find('.tz-ss-btn'), $txt = $w.find('.tz-ss-txt'), $pop = null, filtrado = [], ativo = 0, termos = [], onScroll = null;
        if (sel.disabled) $btn.prop('disabled', true);
        function rotulo() {
            var v = String($sel.val() === null ? '' : $sel.val()), o = opts.filter(function (x) { return x.v === v; })[0];
            $txt.text(o && o.t ? o.t : 'Selecione').toggleClass('vazio', !o || v === '');
        }
        function fechar(foco) {
            if (!$pop) return;
            $pop.remove(); $pop = null; $(document).off(ns); $(window).off(ns);
            if (onScroll) { document.removeEventListener('scroll', onScroll, true); onScroll = null; }
            $btn.removeClass('aberto');
            if (foco) $btn.focus();
        }
        function escolher(i, avancar) {
            var o = filtrado[i];
            if (!o) return;
            $sel.val(o.v).trigger('change');
            fechar(true);
            if (avancar && window.schmittEnterProximo) window.schmittEnterProximo(sel);
        }
        function desenhar(q) {
            termos = semAcento(q).split(/\s+/).filter(Boolean);
            filtrado = opts.filter(function (o) {
                if (termos.length && o.v === '') return false;
                var n = semAcento(o.t);
                return termos.every(function (t) { return n.indexOf(t) >= 0; });
            });
            var atual = String($sel.val() === null ? '' : $sel.val());
            ativo = 0;
            if (!termos.length) { $.each(filtrado, function (i, o) { if (o.v === atual) ativo = i; }); }
            $pop.find('.tz-ss-n').text(comBusca ? (termos.length ? filtrado.length + ' de ' + opts.length : opts.length + ' itens') : '');
            $pop.find('.tz-ss-list').html(filtrado.length ? filtrado.map(function (o, i) {
                return '<div class="tz-ss-it' + (i === ativo ? ' on' : '') + (o.v === atual && o.v !== '' ? ' sel' : '') + (o.v === '' ? ' vazio' : '') + '" data-i="' + i + '">' + (o.t ? destacar(o.t, termos) : 'Selecione') + '</div>';
            }).join('') : '<div class="tz-ss-vz">Nada encontrado para "' + esc(q) + '"</div>');
            rolar();
        }
        function rolar() {
            var $l = $pop.find('.tz-ss-list'), $it;
            $l.find('.tz-ss-it').removeClass('on'); $it = $l.find('.tz-ss-it').eq(ativo).addClass('on');
            if ($it.length) { var t = $it.position().top + $l.scrollTop(), b = t + $it.outerHeight(); if (t < $l.scrollTop()) $l.scrollTop(t); else if (b > $l.scrollTop() + $l.innerHeight()) $l.scrollTop(b - $l.innerHeight()); }
        }
        function abrir(inicial) {
            if ($pop || sel.disabled) return;
            $pop = $('<div class="tz-ss-pop"><div class="tz-ss-sb"' + (comBusca ? '' : ' style="display:none"') + '><input class="tz-ss-q" type="text" placeholder="Pesquisar..." autocomplete="off"><span class="tz-ss-n"></span></div><div class="tz-ss-list" tabindex="-1"></div></div>').appendTo('body');
            var r = $btn[0].getBoundingClientRect(), largura = Math.max(r.width, 240), abaixo = window.innerHeight - r.bottom, estilo = {left: Math.min(r.left, Math.max(8, window.innerWidth - largura - 8)), width: largura};
            if (abaixo < 300 && r.top > abaixo) { estilo.bottom = window.innerHeight - r.top + 4; $pop.find('.tz-ss-list').css('max-height', Math.min(260, r.top - 70)); }
            else { estilo.top = r.bottom + 4; $pop.find('.tz-ss-list').css('max-height', Math.min(260, Math.max(120, abaixo - 70))); }
            $pop.css(estilo);
            $btn.addClass('aberto');
            var $q = $pop.find('.tz-ss-q');
            if (inicial) $q.val(inicial);
            desenhar($q.val());
            (comBusca ? $q : $pop.find('.tz-ss-list')).focus();
            $q.on('input', function () { desenhar(this.value); });
            $pop.on('mousedown', '.tz-ss-it', function (e) { e.preventDefault(); escolher(Number($(this).data('i')), false); });
            $pop.on('mousemove', '.tz-ss-it', function () { var i = Number($(this).data('i')); if (i !== ativo) { ativo = i; rolar(); } });
            $pop.on('keydown', function (e) {
                var k = e.key;
                if (k === 'ArrowDown') { ativo = Math.min(filtrado.length - 1, ativo + 1); rolar(); }
                else if (k === 'ArrowUp') { ativo = Math.max(0, ativo - 1); rolar(); }
                else if (k === 'PageDown') { ativo = Math.min(filtrado.length - 1, ativo + 8); rolar(); }
                else if (k === 'PageUp') { ativo = Math.max(0, ativo - 8); rolar(); }
                else if (k === 'Home' && !comBusca) { ativo = 0; rolar(); }
                else if (k === 'End' && !comBusca) { ativo = Math.max(0, filtrado.length - 1); rolar(); }
                else if (k === 'Enter') { escolher(ativo, true); }
                else if (k === 'Escape') { fechar(true); }
                else if (k === 'Tab') { escolher(ativo, false); }
                else return;
                e.preventDefault(); e.stopPropagation();
            });
            $(document).on('mousedown' + ns, function (e) { if (!$.contains($pop[0], e.target) && !$.contains($w[0], e.target)) fechar(false); });
            $(window).on('resize' + ns, function () { fechar(false); });
            onScroll = function (e) { if ($pop && !$.contains($pop[0], e.target) && e.target !== $pop[0]) fechar(false); };
            document.addEventListener('scroll', onScroll, true);
        }
        $btn.on('click', function () { if ($pop) fechar(true); else abrir(''); });
        $btn.on('keydown', function (e) {
            var k = e.key;
            if (k === 'Enter') { if (e.shiftKey || e.ctrlKey || e.altKey || e.metaKey) return; e.preventDefault(); if (window.schmittEnterProximo) window.schmittEnterProximo(sel); }
            else if (k === 'ArrowDown' || k === 'ArrowUp' || k === ' ') { e.preventDefault(); abrir(''); }
            else if (k.length === 1 && !e.ctrlKey && !e.altKey && !e.metaKey) { e.preventDefault(); abrir(k); }
        });
        $sel.on('change', rotulo);
        rotulo();
    }

    /* ------------------------------------------------------------------ modal e formularios */
    var pilha = [];
    function modal(titulo, corpo, opts) {
        opts = opts || {};
        var $bg = $('<div class="tz-modal-bg"><div class="tz-modal' + (opts.sm ? ' sm' : '') + (opts.lg ? ' lg' : '') + (opts.cls ? ' ' + opts.cls : '') + '"><div class="tz-mh"><b>' + esc(titulo) + '</b><button type="button" class="tz-btn sm" data-x>✕</button></div><div class="tz-mb">' + corpo + '</div><div class="tz-mf"></div></div></div>');
        var $f = $bg.find('.tz-mf');
        var m = {$el: $bg, close: function () { $bg.remove(); pilha.pop(); if (opts.aoFechar) opts.aoFechar(); }};
        $bg.on('click', '[data-x]', m.close);
        $.each(opts.botoes || [], function (i, b) {
            var $b = $('<button type="button" class="tz-btn ' + (b.cls || '') + '">' + b.t + '</button>');
            $b.on('click', function () { b.fn(m, $b); });
            $f.append($b);
        });
        if (!(opts.botoes || []).length) $f.hide();
        $bg.appendTo('body');
        $bg.find('select').each(function () { selectPesquisavel(this); });
        pilha.push(m);
        return m;
    }
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape' && pilha.length && !$('.swal2-container').length && !$('.tz-ss-pop').length) pilha[pilha.length - 1].close();
    });

    /** Campo: {n, l, t: text|money|num|dec6|date|select|textarea|check|file, c: code|mid|desc|half|w10|full, o: [..], ro, ph, max, v} */
    function dicaCampo(f, ent) {
        if (!S.dicas || ent === '-') return '';
        var t = f.dica || (DICAS_ENT[ent] && DICAS_ENT[ent][f.n]) || DICAS[f.n];
        return t ? '<small class="tz-dica-campo">' + esc(t) + '</small>' : '';
    }
    function campo(f, v, ent) {
        if (f.sep) return '<div class="tz-sep">' + esc(f.sep) + '</div>';
        var val = v[f.n] === undefined || v[f.n] === null ? (f.v === undefined ? '' : f.v) : v[f.n];
        var h = '<div class="tz-f ' + (f.c || '') + '"><label>' + esc(f.l) + '</label>';
        if (f.t === 'select') {
            h += '<select class="tz-sel sem-chosen" name="' + f.n + '"' + (f.ro ? ' disabled' : '') + '>' + (f.vazio === false ? '' : '<option value="">Selecione</option>') + $.map(f.o, function (o) {
                var id = typeof o === 'object' ? o.id : o, nm = typeof o === 'object' ? o.nome : o;
                return '<option value="' + esc(id) + '"' + (String(id) === String(val) ? ' selected' : '') + '>' + esc(nm) + '</option>';
            }).join('') + '</select>';
        } else if (f.t === 'textarea') {
            h += '<textarea class="tz-ta" rows="' + (f.rows || 3) + '" name="' + f.n + '" placeholder="' + esc(f.ph || '') + '">' + esc(val) + '</textarea>';
        } else if (f.t === 'check') {
            h += '<label style="font-weight:600;text-transform:none;font-size:12px"><input type="checkbox" name="' + f.n + '" value="1"' + (val && val !== '0' ? ' checked' : '') + '> ' + esc(f.txt || '') + '</label>';
        } else if (f.t === 'file') {
            h += '<input type="file" class="tz-in" name="' + f.n + '" style="height:auto;padding:8px">';
        } else {
            var tipo = f.t === 'date' ? 'date' : 'text';
            var extra = f.t === 'money' ? ' inputmode="decimal" data-money' : (f.t === 'num' ? ' inputmode="numeric"' : (f.t === 'dec6' ? ' inputmode="decimal"' : ''));
            if (f.t === 'money' && val !== '' && !isNaN(Number(val))) val = dec(val);
            if (f.t === 'dec6' && val !== '' && !isNaN(Number(val))) val = dec6(val);
            if (f.t === 'date') val = String(val).slice(0, 10);
            h += '<input class="tz-in" type="' + tipo + '" name="' + f.n + '" value="' + esc(val) + '" placeholder="' + esc(f.ph || '') + '"' + extra + (f.max ? ' maxlength="' + f.max + '"' : '') + (f.ro ? ' readonly' : '') + '>';
        }
        return h + dicaCampo(f, ent) + '</div>';
    }
    /* Quadro de áreas: área construída = privativa + comum, calculada ao digitar. Se o usuário digitar um valor próprio na construída, ele é respeitado. */
    function numBR(v) {
        var t = String(v || '').replace(/[^0-9,.\-]/g, '');
        if (!t) return 0;
        if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.');
        else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
        return parseFloat(t) || 0;
    }
    $(document).on('input blur', '.tz-modal [name=area_privativa], .tz-modal [name=area_comum]', function () {
        var $m = $(this).closest('.tz-modal'), $c = $m.find('[name=area_construida]');
        if (!$c.length || !$m.find('[name=grupo]').length) return;
        var atual = $.trim($c.val());
        if (atual !== '' && atual !== $c.data('auto')) return; /* valor digitado pelo usuário: não sobrescreve */
        var soma = numBR($m.find('[name=area_privativa]').val()) + numBR($m.find('[name=area_comum]').val());
        var txt = soma > 0 ? dec(soma) : '';
        $c.val(txt).data('auto', txt);
    });
    $(document).on('blur', '.tz-modal [data-money]', function () {
        var t = String(this.value || '').replace(/[^0-9,.\-]/g, '');
        if (!t) return;
        if (t.indexOf(',') !== -1) t = t.replace(/\./g, '').replace(',', '.');
        else if ((t.match(/\./g) || []).length > 1) t = t.replace(/\./g, '');
        var n = parseFloat(t);
        if (!isNaN(n)) this.value = dec(n);
    });
    function coletar($m) {
        var o = {};
        $m.find('[name]').each(function () {
            if (this.type === 'file') return;
            if (this.type === 'checkbox') { o[this.name] = this.checked ? 1 : 0; return; }
            o[this.name] = $(this).val();
        });
        return o;
    }
    /** Modal de formulario padrao. enviar(dados, modal) -> promessa; sucesso fecha, recarrega o empreendimento aberto e (opcional) chama depois(). */
    function formModal(titulo, campos, valores, enviar, opts) {
        opts = opts || {};
        var corpo = (opts.aviso ? '<div class="tz-alert">' + opts.aviso + '</div>' : '') + '<div class="tz-fg">' + $.map(campos, function (f) { return campo(f, valores || {}, opts.ent); }).join('') + '</div>';
        return modal(titulo, corpo, {
            sm: opts.sm,
            botoes: [{t: 'Cancelar', fn: function (m) { m.close(); }}, {t: opts.ok || 'Salvar', cls: opts.cls || 'primary', fn: function (m) {
                if (S.ocupado) return; /* bloqueia clique duplo: a requisicao nem chega a ser enviada */
                S.ocupado = true;
                var chamada = enviar(coletar(m.$el), m);
                if (!chamada) { S.ocupado = false; return; }
                Swal.fire({title: 'Salvando...', text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
                chamada.then(function (r) {
                    S.ocupado = false; m.close();
                    $.when(opts.depois ? opts.depois(r) : (S.id ? carregar(S.id) : null)).then(function () { ok(r && r.message); });
                }, function (xhr) { S.ocupado = false; erro(xhr); });
            }}]
        });
    }

    /* ------------------------------------------------------------------ carga */
    function carregar(id) {
        return req('GET', eu(id, '/dados')).then(function (r) {
            S.id = id; S.d = r; render();
        }, function (xhr) { erro(xhr); });
    }
    function abrir(id) {
        $('#empPainel,#empPerm').addClass('tz-hide');
        $('#empDetalhe').removeClass('tz-hide').html('<div class="tz-sub" style="padding:30px">Carregando...</div>');
        S.tab = 'dados'; S.sub = 'tipologias'; S.node = null; S.viab = null;
        carregar(id).then(irParaEtapa, voltar);
    }
    function voltar() {
        S.id = null; S.d = null;
        window.location.href = C.base;
    }

    /* ------------------------------------------------------------------ render geral */
    var ABAS = [['dados', 'Dados'], ['produto', 'Produto'], ['estrutura', 'Estrutura física'], ['projetos', 'Projetos'], ['licencas', 'Licenças'], ['viabilidade', 'Viabilidade'], ['liberacao', 'Liberação'], ['historico', 'Histórico']];
    /* aba que corresponde a cada etapa: ao abrir, avancar ou retornar, a aba acompanha o cartao de etapas */
    var ETAPA_ABA = {CONSTITUICAO: 'dados', PRODUTO: 'produto', ESTRUTURA: 'estrutura', PROJETOS: 'projetos', LICENCAS: 'licencas', VIABILIDADE: 'viabilidade', LIBERACAO: 'liberacao', LIBERADO: 'liberacao'};
    function irParaEtapa() {
        if (!S.d) return;
        var a = ETAPA_ABA[S.d.empreendimento.etapa];
        if (a) { S.tab = a; render(); }
    }
    function statusBadge(e) { return e.status === 'LIBERADO' ? badge('Liberado', 'green') : (e.status === 'CANCELADO' ? badge('Cancelado', 'red') : badge(C.etapas[e.etapa], 'blue')); }

    function render() {
        var d = S.d, e = d.empreendimento, i = ORDEM.indexOf(e.etapa);
        var h = '<div class="tz-head"><div><h1>' + esc(e.codigo) + ' • ' + esc(e.nome) + '</h1><p>' + esc(e.endereco || '') + ' · ' + statusBadge(e) + (e.oportunidade_id && d.origem && d.origem.oportunidade ? ' · Origem ' + esc(d.origem.oportunidade.codigo) : '') + '</p></div><div class="tz-actions">' + botoesTopo() + '</div></div>';
        h += '<div class="tz-card tz-flow">' + $.map(ORDEM, function (k, n) {
            var cls = e.status === 'LIBERADO' || n < i ? 'done' : (n === i ? 'current' : '');
            return '<div class="tz-step ' + cls + '" data-aba="' + (ETAPA_ABA[k] || '') + '" style="cursor:pointer" title="Abrir a aba desta etapa">' + (n + 1) + '. ' + esc(C.etapas[k]) + '</div>' + (n < ORDEM.length - 1 ? '<span class="tz-arrow">→</span>' : '');
        }).join('') + '</div>';
        h += '<div class="tz-card"><div class="tz-tabs">' + $.map(ABAS, function (a) { return '<button type="button" class="tz-tab' + (S.tab === a[0] ? ' active' : '') + '" data-tab="' + a[0] + '">' + a[1] + '</button>'; }).join('') + '</div><div class="tz-body" id="empAba"></div></div>';
        $('#empDetalhe').html(h);
        if (S.modalAba && $('#empAbaModal').length) {
            S.tab = 'liberacao'; $('#empAba').html(aba()); /* a tela atras do modal continua na Liberacao */
            S.tab = S.modalAba; $('#empAbaModal').html(aba());
        } else {
            $('#empAba').html(aba());
        }
    }
    function botoesTopo() {
        var e = S.d.empreendimento, b = btn('id="empVoltar"', 'Painel', '', 'fa-arrow-left');
        if (!aberto()) return b;
        var i = ORDEM.indexOf(e.etapa), limite = ORDEM.indexOf('LIBERACAO');
        if (P('estruturar') && i < limite) b += ' ' + btn('id="empAvancar"', 'Avançar para ' + esc(C.etapas[ORDEM[i + 1]]), 'primary', 'fa-arrow-right');
        if (P('estruturar') && i > 0) b += ' ' + btn('id="empRetornar"', 'Retornar', '', 'fa-undo');
        if (P('liberar')) b += ' ' + btn('id="empCancelar"', 'Cancelar', 'danger', 'fa-ban');
        return b;
    }
    /** Caixa de ajuda no topo da aba (ou da sub-aba do Produto); pode ser ocultada. */
    function ajuda() {
        var chave = S.tab === 'produto' ? S.sub : S.tab, t = HELP[chave];
        if (!t) return '';
        return S.dicas
            ? '<div class="tz-dica"><i class="fas fa-info-circle"></i><div>' + esc(t) + ' <a href="#" data-dicas="0">ocultar dicas</a></div></div>'
            : '<div style="text-align:right;margin-bottom:6px"><a href="#" class="tz-dica-link" data-dicas="1"><i class="fas fa-question-circle"></i> mostrar dicas</a></div>';
    }
    function $aba() { var $m = $('#empAbaModal'); return $m.length ? $m : $('#empAba'); }
    function aba() {
        var f = {dados: tDados, produto: tProduto, estrutura: tEstrutura, projetos: tProjetos, licencas: tLicencas, viabilidade: tViab, liberacao: tLiberacao, historico: tHistorico}[S.tab];
        return f ? ajuda() + f() : '';
    }
    $(document).on('click', '[data-dicas]', function (e) {
        e.preventDefault();
        S.dicas = String($(this).data('dicas')) === '1';
        try { localStorage.setItem('empDicas2', S.dicas ? '1' : '0'); } catch (x) { /* sem armazenamento: vale so nesta tela */ }
        $aba().html(aba());
    });

    /* ------------------------------------------------------------------ formularios */
    function dadosCampos() {
        return [
            {sep: 'Identificação'},
            {n: 'codigo', l: 'Código', c: 'code', ro: true}, {n: 'nome', l: 'Nome do empreendimento', c: 'w10', max: 160},
            {n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: C.tipos, vazio: false}, {n: 'padrao', l: 'Padrão construtivo', c: 'mid', t: 'select', o: C.padroes, vazio: false},
            {n: 'ca_cod', l: 'Centro de custo', c: 'code', ro: true}, {n: 'endereco', l: 'Endereço', c: 'half', max: 255},
            {sep: 'Empresa e SPE'},
            {n: 'empresa_responsavel', l: 'Empresa responsável', c: 'half', max: 160}, {n: 'modelo_societario', l: 'Modelo societário', c: 'mid', t: 'select', o: [{id: 'EMPRESA', nome: 'Empresa atual'}, {id: 'SPE', nome: 'Nova SPE'}], vazio: false},
            {n: 'patrimonio_afetacao', l: 'Patrimônio de afetação', c: 'mid', t: 'select', o: ['Previsto', 'Não aplicável']},
            {n: 'spe_razao', l: 'Razão social da SPE', c: 'half', max: 160, ph: 'Preencher se aplicável'}, {n: 'spe_cnpj', l: 'CNPJ da SPE', c: 'mid', max: 20},
            {sep: 'Prazos'},
            {n: 'prev_lancamento', l: 'Previsão de lançamento', c: 'mid', t: 'date'}, {n: 'inicio_previsto', l: 'Início previsto da obra', c: 'mid', t: 'date'},
            {n: 'conclusao_prevista', l: 'Conclusão prevista', c: 'mid', t: 'date'}, {n: 'inicio_vendas', l: 'Início das vendas', c: 'mid', t: 'date'},
            {sep: 'Parâmetros'},
            {n: 'moeda', l: 'Moeda-base', c: 'code', max: 5}, {n: 'indice', l: 'Índice de correção', c: 'mid', t: 'select', o: C.indices}, {n: 'competencia', l: 'Competência inicial', c: 'mid', max: 7, ph: 'AAAA-MM'},
            {n: 'bdi', l: 'BDI preliminar (%)', c: 'mid', t: 'money'}, {n: 'margem_minima', l: 'Margem mínima (%)', c: 'mid', t: 'money'}, {n: 'tir_minima', l: 'TIR mínima (%)', c: 'mid', t: 'money'},
            {sep: 'Premissas comerciais'}
        ].concat(premissasCampos()).concat([{n: 'observacao', l: 'Observações', c: 'full', t: 'textarea', rows: 3, max: 2000}]);
    }
    function premissasCampos() {
        return [
            {n: 'preco_m2', l: 'Preço médio por m² (R$)', c: 'mid', t: 'money'}, {n: 'vendas_mes', l: 'Velocidade de vendas (un./mês)', c: 'mid', t: 'money'},
            {n: 'entrada_pct', l: 'Entrada média (%)', c: 'mid', t: 'money'}, {n: 'parcelas_obra', l: 'Parcelas durante a obra', c: 'mid', t: 'num'}, {n: 'saldo_chaves_pct', l: 'Saldo nas chaves (%)', c: 'mid', t: 'money'}
        ];
    }
    var CAMPOS_DADOS = ['nome', 'tipo', 'padrao', 'empresa_responsavel', 'modelo_societario', 'spe_razao', 'spe_cnpj', 'patrimonio_afetacao', 'endereco', 'prev_lancamento', 'inicio_previsto', 'conclusao_prevista', 'inicio_vendas',
        'moeda', 'indice', 'competencia', 'bdi', 'margem_minima', 'tir_minima', 'preco_m2', 'vendas_mes', 'entrada_pct', 'parcelas_obra', 'saldo_chaves_pct', 'observacao'];
    /** O servidor grava o conjunto completo dos dados: ao editar so uma parte, envia o resto como esta. */
    function dadosAtuais() {
        var e = S.d.empreendimento, o = {};
        $.each(CAMPOS_DADOS, function (i, k) { o[k] = e[k] === null || e[k] === undefined ? '' : e[k]; });
        return o;
    }
    function nosOpcoes(tipos) {
        var nomes = {};
        $.each(S.d.estrutura, function (i, n) { nomes[n.id] = n; });
        return $.map(S.d.estrutura, function (n) {
            if (tipos && tipos.indexOf(n.tipo) < 0) return null;
            var pai = n.pai_id && nomes[n.pai_id] ? nomes[n.pai_id].nome + ' › ' : '';
            return {id: n.id, nome: pai + n.nome};
        });
    }
    function tiposOpc(o) { return $.map(o, function (n, k) { return {id: k, nome: n}; }); }
    var FORMS = {
        responsaveis: function () { return [{n: 'funcao', l: 'Função', c: 'half', max: 80, ph: 'Ex.: Arquitetura'}, {n: 'nome', l: 'Nome / razão social', c: 'half', max: 120}, {n: 'cli_cod', l: 'Cód. cadastro', c: 'code', t: 'num'},
            {n: 'registro', l: 'Conselho/registro', c: 'mid', max: 60}, {n: 'inicio', l: 'Início', c: 'mid', t: 'date'}, {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: ['Ativo', 'Inativo'], vazio: false}]; },
        tipologias: function () { return [{n: 'codigo', l: 'Código', c: 'code', max: 20}, {n: 'descricao', l: 'Descrição', c: 'w10', max: 120}, {n: 'area_privativa', l: 'Área privativa (m²)', c: 'mid', t: 'money'},
            {n: 'quartos', l: 'Quartos', c: 'code', t: 'num'}, {n: 'suites', l: 'Suítes', c: 'code', t: 'num'}, {n: 'vagas', l: 'Vagas', c: 'code', t: 'num'}, {n: 'preco', l: 'Preço estimado (R$)', c: 'mid', t: 'money'},
            {n: 'quantidade', l: 'Quantidade projetada', c: 'mid', t: 'num', v: 1}, {n: 'diferenciais', l: 'Diferenciais e acabamento', c: 'full', t: 'textarea', rows: 3, max: 500}]; },
        areas: function () { return [{n: 'grupo', l: 'Grupo (informado pela arquitetura)', c: 'half', max: 80, ph: 'Ex.: Unidades residenciais'},
            {n: 'vinculo', l: 'Compara com o grupo calculado', c: 'half', t: 'select', o: [{id: '', nome: 'Não comparar'}, {id: 'UNIDADES', nome: 'Unidades'}, {id: 'GARAGEM', nome: 'Garagens'}, {id: 'AREA_COMUM', nome: 'Áreas comuns'}, {id: 'INFRA', nome: 'Infraestrutura externa'}], vazio: false},
            {n: 'validacao', l: 'Validação', c: 'mid', t: 'select', o: ['Preliminar', 'Revisar', 'Conferida'], vazio: false},
            {n: 'area_privativa', l: 'Área privativa (m²)', c: 'mid', t: 'money'}, {n: 'area_comum', l: 'Área comum (m²)', c: 'mid', t: 'money'}, {n: 'area_construida', l: 'Área construída (m²)', c: 'mid', t: 'money'}]; },
        diferenciais: function () { return [{n: 'descricao', l: 'Diferencial', c: 'desc', max: 160}, {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: ['Incluído', 'Premissa', 'Analisar', 'Descartado'], vazio: false}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}]; },
        estrutura: function () { return [{n: 'tipo', l: 'Tipo', c: 'mid', t: 'select', o: tiposOpc(C.tiposEstrutura), vazio: false}, {n: 'nome', l: 'Nome', c: 'desc', max: 80, ph: 'Ex.: Bloco B'},
            {n: 'pai_id', l: 'Dentro de', c: 'desc', t: 'select', o: nosOpcoes()}, {n: 'ordem', l: 'Ordem', c: 'code', t: 'num'},
            {n: 'area_construida', l: 'Área construída (m²)', c: 'mid', t: 'money'}, {n: 'computavel', l: 'Área computável', c: 'mid', t: 'check', txt: 'Conta no índice de aproveitamento'}]; },
        unidades: function () { return [{n: 'numero', l: 'Número', c: 'mid', max: 20, ph: 'Ex.: A-101'}, {n: 'estrutura_id', l: 'Bloco / pavimento', c: 'desc', t: 'select', o: nosOpcoes(['BLOCO', 'PAVIMENTO', 'GARAGEM', 'AREA_COMUM', 'INFRA'])},
            {n: 'tipologia_id', l: 'Tipologia', c: 'mid', t: 'select', o: $.map(S.d.tipologias, function (t) { return {id: t.id, nome: t.codigo + ' — ' + t.descricao}; })}, {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: C.situacoesUnidade, vazio: false},
            {n: 'area_privativa', l: 'Área privativa (m²)', c: 'mid', t: 'money'}, {n: 'area_comum', l: 'Área comum (m²)', c: 'mid', t: 'money'}, {n: 'fracao_ideal', l: 'Fração ideal (%)', c: 'mid', t: 'dec6'},
            {n: 'quartos', l: 'Quartos', c: 'code', t: 'num'}, {n: 'suites', l: 'Suítes', c: 'code', t: 'num'}, {n: 'vagas', l: 'Vagas', c: 'code', t: 'num'},
            {n: 'vaga_ident', l: 'Vaga vinculada', c: 'mid', max: 60}, {n: 'posicao_solar', l: 'Posição solar', c: 'mid', t: 'select', o: C.posicoesSolares}]; },
        projetos: function () { return [{n: 'disciplina', l: 'Disciplina', c: 'half', max: 80}, {n: 'responsavel', l: 'Responsável', c: 'half', max: 120}, {n: 'cli_cod', l: 'Cód. cadastro', c: 'code', t: 'num'},
            {n: 'minimo', l: 'Projeto mínimo', c: 'mid', t: 'check', txt: 'Bloqueia a liberação'}, {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: C.situacoesProjeto, vazio: false}, {n: 'proxima_entrega', l: 'Próxima entrega', c: 'mid', t: 'date'},
            {n: 'art_rrt_numero', l: 'Nº ART/RRT', c: 'mid', max: 40}, {n: 'art_rrt_situacao', l: 'Situação ART/RRT', c: 'mid', t: 'select', o: C.situacoesArt, vazio: false}]; },
        compatibilizacoes: function () { return [{n: 'projeto_id', l: 'Projeto', c: 'half', t: 'select', o: $.map(S.d.projetos, function (p) { return {id: p.id, nome: p.disciplina}; })}, {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: ['Aberta', 'Resolvida'], vazio: false},
            {n: 'descricao', l: 'Descrição da pendência', c: 'full', max: 255}]; },
        licencas: function () { return [{n: 'nome', l: 'Licença / aprovação', c: 'desc', max: 120}, {n: 'orgao', l: 'Órgão', c: 'mid', max: 80}, {n: 'protocolo', l: 'Protocolo', c: 'mid', max: 40},
            {n: 'data_protocolo', l: 'Data do protocolo', c: 'mid', t: 'date'}, {n: 'previsao', l: 'Previsão', c: 'mid', t: 'date'}, {n: 'validade', l: 'Validade', c: 'mid', t: 'date'},
            {n: 'situacao', l: 'Situação', c: 'mid', t: 'select', o: C.situacoesLicenca, vazio: false},
            {n: 'bloqueio', l: 'Bloqueador da liberação', c: 'half', t: 'select', o: [{id: '', nome: 'Nenhum'}, {id: 'ALVARA_CONSTRUCAO', nome: 'Alvará de Construção'}, {id: 'REGISTRO_INCORPORACAO', nome: 'Registro da Incorporação'}], vazio: false},
            {n: 'pendencias', l: 'Pendências', c: 'full', max: 255}, {n: 'observacao', l: 'Observação', c: 'full', max: 255}]; }
    };
    var TITULOS = {responsaveis: 'responsável', tipologias: 'tipologia', areas: 'grupo do quadro de áreas', diferenciais: 'diferencial', estrutura: 'item da estrutura', unidades: 'unidade', projetos: 'projeto', compatibilizacoes: 'compatibilização', licencas: 'licença'};
    var LISTAS = {responsaveis: 'responsaveis', tipologias: 'tipologias', areas: 'areas', diferenciais: 'diferenciais', estrutura: 'estrutura', unidades: 'unidades', projetos: 'projetos', compatibilizacoes: 'compatibilizacoes', licencas: 'licencas'};

    /** Proxima posicao livre entre os irmaos (itens com o mesmo "Dentro de"): maior ordem + 1. */
    function proximaOrdem(paiId) {
        var max = 0;
        $.each(S.d.estrutura, function (i, n) { if ((n.pai_id || '') == (paiId || '')) max = Math.max(max, parseInt(n.ordem, 10) || 0); });
        return max + 1;
    }
    function formItem(ent, item, padrao) {
        var campos = FORMS[ent]();
        if (ent === 'estrutura' && !item) { padrao = padrao || {}; if (padrao.ordem === undefined) padrao.ordem = proximaOrdem(padrao.pai_id); }
        var m = formModal((item ? 'Editar ' : 'Nova(o) ') + TITULOS[ent], campos, item || padrao || {}, function (d) {
            if (item) d.id = item.id;
            return req('POST', eu(S.id, '/itens/' + ent), d);
        }, {ent: ent});
        /* item novo: ao trocar "Dentro de", a ordem sugerida acompanha, desde que o usuário não tenha digitado uma própria */
        if (ent === 'estrutura' && !item && m && m.$el) {
            var $o = m.$el.find('[name=ordem]');
            $o.data('auto', String($o.val()));
            m.$el.on('change', '[name=pai_id]', function () { if (String($o.val()) === String($o.data('auto'))) { var n = proximaOrdem($(this).val()); $o.val(n).data('auto', String(n)); } });
        }
    }
    function botoesItem(ent, id, area) {
        return (can(area) ? btn('data-ed="' + ent + ':' + id + '"', 'Editar') : '') + (can('excluir') ? btn('data-del="' + ent + ':' + id + '"', 'Excluir', 'sm danger') : '');
    }

    /* ------------------------------------------------------------------ aba: dados */
    function tDados() {
        var d = S.d, e = d.empreendimento, o = d.origem || {}, op = o.oportunidade, at = o.ativo, vc = o.viabilidade_compra;
        var h = sec('Dados do empreendimento', can('estruturar') ? btn('id="empEditarDados"', 'Editar', '', 'fa-pen') : '');
        h += '<div class="tz-tw"><table class="tz-tbl"><tbody>' +
            lin('Tipo / padrão', [e.tipo, e.padrao].filter(Boolean).join(' · ')) + lin('Centro de custo', e.ca_cod) + lin('Empresa responsável', e.empresa_responsavel) +
            lin('Modelo societário', e.modelo_societario === 'SPE' ? 'SPE: ' + (e.spe_razao || '—') + (e.spe_cnpj ? ' · ' + e.spe_cnpj : '') : 'Empresa atual') + lin('Patrimônio de afetação', e.patrimonio_afetacao) +
            lin('Lançamento / início / conclusão', [fmtData(e.prev_lancamento), fmtData(e.inicio_previsto), fmtData(e.conclusao_prevista)].join(' · ')) +
            lin('Moeda / índice / competência', [e.moeda, e.indice, e.competencia].filter(Boolean).join(' · ')) + lin('BDI / margem mínima / TIR mínima', [pct(e.bdi), pct(e.margem_minima), pct(e.tir_minima)].join(' · ')) +
            lin('Observações', e.observacao) + '</tbody></table></div>';

        h += '<div style="margin-top:18px">' + sec('Responsáveis', can('estruturar') ? btn('data-add="responsaveis"', 'Responsável', 'primary sm', 'fa-plus') : '') + tabela(['Função', 'Responsável', 'Cadastro', 'Registro', 'Início', 'Situação', ''],
            $.map(d.responsaveis, function (r) { return '<tr><td>' + esc(r.funcao) + '</td><td><b>' + esc(r.nome) + '</b></td><td>' + (r.cli_cod ? 'Cód. ' + esc(r.cli_cod) : '—') + '</td><td>' + esc(r.registro || '—') + '</td><td>' + fmtData(r.inicio) + '</td><td>' + badge(r.situacao, r.situacao === 'Ativo' ? 'green' : '') + '</td><td class="tz-ib">' + botoesItem('responsaveis', r.id, 'estruturar') + '</td></tr>'; }), 'Nenhum responsável cadastrado.') + '</div>';

        h += '<div style="margin-top:18px">' + sec('Terreno de origem (somente leitura)') + '<div class="tz-alert">Os valores e documentos do terreno vêm da Aquisição de Terreno. Correções devem ocorrer no dossiê da aquisição, com auditoria.</div>';
        if (op) {
            h += '<div class="tz-mini"><div><span>Terreno</span><b>' + esc(op.codigo) + '</b></div><div><span>Área total</span><b>' + dec(op.area_total) + ' m²</b></div><div><span>Valor adquirido</span><b>' + (at ? brl(at.valor_aquisicao) : '—') + '</b></div><div><span>Custo total incorporado</span><b>' + (at ? brl(at.valor_total) : '—') + '</b></div></div>';
            h += '<div class="tz-tw"><table class="tz-tbl"><tbody>' + lin('Matrícula / cartório', [op.matricula, op.cartorio].filter(Boolean).join(' · ')) + lin('Endereço', [op.endereco, op.bairro, op.municipio ? op.municipio + '/' + op.uf : ''].filter(Boolean).join(' - ')) +
                lin('Viabilidade da compra', vc ? 'V' + vc.versao + ' congelada · VGV ' + brl(vc.vgv) + ' · margem ' + pct(vc.margem) + ' · TIR ' + pct(vc.tir_anual) : 'Sem versão congelada') + '</tbody></table></div>';
            h += '<div style="margin-top:12px">' + tabela(['Documento herdado', 'Versão', 'Validade', 'Situação', ''], $.map(o.documentos || [], function (x) {
                return '<tr><td>' + esc(x.tipo) + '</td><td>' + (x.versao > 0 ? 'V' + x.versao : '—') + '</td><td class="tz-nw">' + (x.validade ? fmtData(x.validade) : '—') + '</td><td>' + badge(x.situacao, /Recebido|Válido|Dispensado/.test(x.situacao) ? 'green' : 'orange') + '</td><td class="tz-ib">' +
                    (x.tem_arquivo ? '<a class="tz-btn sm" target="_blank" rel="noopener" href="' + eu(S.id, '/arquivo/origem/' + x.id) + '">Abrir</a>' : '') + '</td></tr>';
            }), 'Sem documentos no dossiê.') + '</div>';
        } else {
            h += '<div class="tz-sub">Este empreendimento não tem terreno de origem vinculado.</div>';
        }
        return h + '</div>';
    }

    /* ------------------------------------------------------------------ aba: produto */
    function nomeGrupoCalc(k) { return k === 'UNIDADES' ? 'Unidades' : (C.tiposEstrutura[k] || k); }
    /** Quadro de areas calculado pela estrutura, com a conferencia contra o informado pela arquitetura. */
    function quadroCalculadoHtml() {
        var q = S.d.quadro_calculado || {grupos: [], total: 0, computavel: 0};
        var cor = {'Conferida': 'green', 'Revisar': 'orange', 'Sem informado': ''};
        return '<div class="tz-mini" style="margin-bottom:12px"><div><span>Área total construída</span><b>' + dec(q.total) + ' m²</b></div><div><span>Área computável</span><b>' + dec(q.computavel) + ' m²</b></div></div>' +
            '<p class="tz-sub" style="margin:-4px 0 12px">Área total = área privativa das unidades + áreas dos itens da estrutura (Garagem, Área comum e Infraestrutura). A área comum rateada nas unidades não é somada duas vezes.</p>' +
            sec('Quadro calculado pela estrutura', '') + tabela(['Grupo', 'Itens', 'Área privativa', 'Área comum', 'Área construída', 'Computável', 'Informado (arquitetura)', 'Diferença', 'Situação'], $.map(q.grupos, function (g) {
                return '<tr><td><b>' + esc(g.nome) + '</b></td><td>' + g.itens + '</td><td class="tz-nw">' + (g.chave === 'UNIDADES' ? dec(g.privativa) + ' m²' : '—') + '</td><td class="tz-nw">' + (g.chave === 'UNIDADES' ? dec(g.comum) + ' m²' : '—') + '</td><td class="tz-nw"><b>' + dec(g.construida) + ' m²</b></td><td class="tz-nw">' + dec(g.computavel) + ' m²</td><td class="tz-nw">' +
                    (g.informado === null ? '—' : dec(g.informado) + ' m²') + '</td><td class="tz-nw">' + (g.diferenca === null ? '—' : (g.diferenca > 0 ? '+' : '') + dec(g.diferenca) + ' m²') + '</td><td>' + badge(g.situacao, cor[g.situacao]) + '</td></tr>';
            }), 'Sem dados.');
    }
    function tProduto() {
        var d = S.d, k = d.indicadores, h = '<div class="tz-mini"><div><span>Unidades projetadas</span><b>' + k.unidades_projetadas + '</b></div><div><span>Área privativa cadastrada</span><b>' + dec(k.area_privativa) + ' m²</b></div><div><span>Vagas</span><b>' + k.vagas + '</b></div><div><span>VGV preliminar</span><b>' + brl(k.vgv_preliminar) + '</b></div></div>';
        var subs = [['tipologias', 'Tipologias'], ['areas', 'Quadro de áreas'], ['diferenciais', 'Diferenciais'], ['premissas', 'Premissas comerciais']];
        h += '<div class="tz-chips">' + $.map(subs, function (s) { return '<button type="button" class="tz-chip' + (S.sub === s[0] ? ' active' : '') + '" data-sub="' + s[0] + '">' + s[1] + '</button>'; }).join('') + '</div>';
        var ed = can('estruturar');
        if (S.sub === 'tipologias') {
            h += sec('Tipologias', ed ? btn('data-add="tipologias"', 'Tipologia', 'primary sm', 'fa-plus') : '') + tabela(['Tipologia', 'Qtd.', 'Área privativa', 'Quartos', 'Suítes', 'Vagas', 'Preço estimado', 'VGV', ''], $.map(d.tipologias, function (t) {
                return '<tr><td><b>' + esc(t.codigo) + '</b> • ' + esc(t.descricao) + '</td><td>' + t.quantidade + '</td><td class="tz-nw">' + dec(t.area_privativa) + ' m²</td><td>' + t.quartos + '</td><td>' + t.suites + '</td><td>' + t.vagas + '</td><td class="tz-nw">' + brl(t.preco) + '</td><td class="tz-nw">' + brl(t.preco * t.quantidade) + '</td><td class="tz-ib">' + botoesItem('tipologias', t.id, 'estruturar') + '</td></tr>';
            }), 'Nenhuma tipologia cadastrada. Clique em "+ Tipologia" para começar: é ela que forma o VGV e gera as unidades.');
        } else if (S.sub === 'areas') {
            var tot = {p: 0, c: 0, a: 0};
            $.each(d.areas, function (i, a) { tot.p += +a.area_privativa; tot.c += +a.area_comum; tot.a += +a.area_construida; });
            h += quadroCalculadoHtml() + '<div style="margin-top:18px">' + sec('Quadro informado pela arquitetura', ed ? btn('data-add="areas"', 'Grupo', 'primary sm', 'fa-plus') : '') + tabela(['Grupo', 'Área privativa', 'Área comum', 'Área construída', '%', 'Validação', ''], $.map(d.areas, function (a) {
                return '<tr><td>' + esc(a.grupo) + (a.vinculo ? '<div class="tz-sub">compara com: ' + esc(nomeGrupoCalc(a.vinculo)) + '</div>' : '') + '</td><td class="tz-nw">' + dec(a.area_privativa) + ' m²</td><td class="tz-nw">' + dec(a.area_comum) + ' m²</td><td class="tz-nw">' + dec(a.area_construida) + ' m²</td><td>' + (tot.a ? dec(a.area_construida / tot.a * 100, 1) + '%' : '—') + '</td><td>' + badge(a.validacao, a.validacao === 'Conferida' ? 'green' : (a.validacao === 'Revisar' ? 'orange' : 'blue')) + '</td><td class="tz-ib">' + botoesItem('areas', a.id, 'estruturar') + '</td></tr>';
            }).concat(d.areas.length ? ['<tr><td><b>Total</b></td><td class="tz-nw"><b>' + dec(tot.p) + ' m²</b></td><td class="tz-nw"><b>' + dec(tot.c) + ' m²</b></td><td class="tz-nw"><b>' + dec(tot.a) + ' m²</b></td><td></td><td></td><td></td></tr>'] : []), 'Nenhum grupo informado. Cadastre os números da arquitetura para conferir com o quadro calculado.') + '</div>';
        } else if (S.sub === 'diferenciais') {
            h += sec('Diferenciais', ed ? btn('data-add="diferenciais"', 'Diferencial', 'primary sm', 'fa-plus') : '') + '<div class="tz-list">' + ($.map(d.diferenciais, function (x) {
                var cor = x.situacao === 'Incluído' ? 'green' : (x.situacao === 'Analisar' ? 'orange' : (x.situacao === 'Descartado' ? 'red' : 'blue'));
                return '<div class="tz-item"><div class="tz-mark ' + (x.situacao === 'Incluído' ? '' : 'p') + '">' + (x.situacao === 'Incluído' ? '✓' : '!') + '</div><div><b>' + esc(x.descricao) + '</b><small>' + esc(x.observacao || '') + '</small></div><div class="tz-ib">' + badge(x.situacao, cor) + botoesItem('diferenciais', x.id, 'estruturar') + '</div></div>';
            }).join('') || '<div class="tz-sub">Nenhum diferencial cadastrado.</div>') + '</div>';
        } else {
            var e = d.empreendimento;
            h += sec('Premissas comerciais', ed ? btn('id="empEditarPremissas"', 'Editar', '', 'fa-pen') : '') + '<div class="tz-mini"><div><span>Preço médio por m²</span><b>' + brl(e.preco_m2) + '</b></div><div><span>Velocidade de vendas</span><b>' + dec(e.vendas_mes) + ' un./mês</b></div><div><span>Início das vendas</span><b>' + fmtData(e.inicio_vendas) + '</b></div><div><span>Entrada média</span><b>' + pct(e.entrada_pct) + '</b></div></div>' +
                '<div class="tz-mini" style="margin-top:10px"><div><span>Parcelas durante a obra</span><b>' + e.parcelas_obra + '</b></div><div><span>Saldo nas chaves</span><b>' + pct(e.saldo_chaves_pct) + '</b></div></div>';
        }
        return h;
    }

    /* ------------------------------------------------------------------ aba: estrutura fisica */
    function filhos(id) { return $.grep(S.d.estrutura, function (n) { return (n.pai_id || null) == (id || null); }); }
    function descendentes(id) {
        var ids = {}; ids[id] = true;
        (function rec(p) { $.each(filhos(p), function (i, n) { ids[n.id] = true; rec(n.id); }); })(id);
        return ids;
    }
    function tEstrutura() {
        var d = S.d, ed = can('estruturar'), k = d.indicadores, soma = k.soma_fracao, fechou = d.unidades.length && Math.abs(soma - 100) <= 0.0005;
        var h = '<div class="tz-mini"><div><span>Unidades cadastradas</span><b>' + k.unidades_cadastradas + ' / ' + k.unidades_projetadas + '</b></div><div><span>Área privativa</span><b>' + dec(k.area_privativa) + ' m²</b></div><div><span>Soma das frações ideais</span><b style="color:' + (fechou ? '#147651' : '#b7354a') + '">' + dec6(soma) + '%</b></div><div><span>Itens da estrutura</span><b>' + d.estrutura.length + '</b></div></div>';
        h = painelValidacao(d, ed) + h;
        if (d.unidades.length && !fechou) h += '<div class="tz-alert emp-alerta"><span>A soma das frações ideais é <b>' + dec6(soma) + '%</b>. A liberação fica bloqueada até o fechamento em 100%. Distribua pela área total.</span>' + (ed ? btn('id="empFracoes"', 'Calcular frações ideais', 'primary sm', 'fa-percent') : '') + '</div>';
        /* barra de ações em grupos: montar (gerar/cadastrar) · calcular (áreas e frações) · perigo */
        var grupo = function (tit, conteudo) { return conteudo ? '<div class="emp-bar-g"><span>' + tit + '</span><div class="tz-ib">' + conteudo + '</div></div>' : ''; };
        h += '<div class="emp-bar">' +
            grupo('Montar a estrutura', ed ? btn('id="empGerar"', 'Assistente da estrutura', 'primary', 'fa-magic') + ((d.lotes || []).length ? btn('id="empLotes"', 'Lotes gerados', '', 'fa-history') : '') + btn('data-add="estrutura"', 'Item da estrutura', '', 'fa-sitemap') + btn('data-add="unidades"', 'Unidade', '', 'fa-plus') : '') +
            grupo('Calcular', ed ? btn('id="empRatear"', 'Ratear áreas comuns', '', 'fa-share-alt') + btn('id="empFracoes"', 'Calcular frações ideais', '', 'fa-percent') : '') +
            (can('excluir') && (d.estrutura.length || d.unidades.length) ? '<div class="emp-bar-g emp-bar-d">' + btn('id="empExcluirTudo"', 'Excluir toda a estrutura', 'danger sm', 'fa-trash') + '</div>' : '') + '</div>';
        var ids = S.node ? descendentes(S.node) : null;
        var unidades = $.grep(d.unidades, function (u) { return !ids || ids[u.estrutura_id]; });
        var contar = function (n) { var s = descendentes(n.id), c = 0; $.each(d.unidades, function (i, u) { if (s[u.estrutura_id]) c++; }); return c; };
        var arvore = '<div class="emp-node' + (S.node ? '' : ' on') + '" data-node="">▾ Todo o empreendimento <small>' + d.unidades.length + '</small></div>' + (function rec(pai, nivel) {
            return $.map(filhos(pai), function (n) { return '<div class="emp-node' + (S.node == n.id ? ' on' : '') + '" data-node="' + n.id + '" style="padding-left:' + (10 + nivel * 16) + 'px">' + (filhos(n.id).length ? '▾ ' : '• ') + esc(n.nome) + ' <small>' + (C.tiposEstrutura[n.tipo] || n.tipo) + ' · ' + (Number(n.area_construida) > 0 ? dec(n.area_construida) + ' m²' : contar(n)) + '</small>' + (ed ? '<i class="fas fa-pen emp-node-ed" data-ed="estrutura:' + n.id + '" title="Editar item"></i>' : '') + '</div>' + rec(n.id, nivel + 1); }).join('');
        })(null, 0);
        var no = S.node ? $.grep(d.estrutura, function (n) { return n.id == S.node; })[0] : null;
        /* ordem natural: pela posicao do pavimento/bloco na arvore e depois pelo numero da unidade (101, 102, ... 1001) */
        var pos = {}, seq = 0;
        (function rec(pai) { $.each(filhos(pai), function (i, n) { pos[n.id] = seq++; rec(n.id); }); })(null);
        var coll = (typeof Intl !== 'undefined' && Intl.Collator) ? new Intl.Collator('pt-BR', {numeric: true, sensitivity: 'base'}) : null;
        var cmp = function (x, y) { x = String(x); y = String(y); return coll ? coll.compare(x, y) : (x < y ? -1 : (x > y ? 1 : 0)); };
        unidades = unidades.slice().sort(function (x, y) {
            var px = pos[x.estrutura_id] === undefined ? 1e9 : pos[x.estrutura_id], py = pos[y.estrutura_id] === undefined ? 1e9 : pos[y.estrutura_id];
            return px - py || cmp(x.numero, y.numero);
        });
        /* resumo por tipologia + unidades agrupadas por pavimento (uma faixa por pavimento) */
        var porTip = {}; $.each(unidades, function (i, u) { var t = sel1(d.tipologias, u.tipologia_id), c = t ? t.codigo : '—'; porTip[c] = (porTip[c] || 0) + 1; });
        var resumo = $.map(porTip, function (q, c) { return '<span class="emp-chip"><b>' + esc(c) + '</b> ' + q + '</span>'; }).join('');
        var grupos = [], idx = {};
        $.each(unidades, function (i, u) { var k = u.estrutura_id || 0; if (idx[k] === undefined) { idx[k] = grupos.length; grupos.push({id: k, itens: []}); } grupos[idx[k]].itens.push(u); });
        var cards = '<div class="emp-resumo-tip">' + resumo + '</div><div class="emp-grupos">' + $.map(grupos, function (g) {
            var n = sel1(d.estrutura, g.id), at = 0; $.each(g.itens, function (i, u) { at += Number(u.area_total) || Number(u.area_privativa) || 0; });
            return '<div class="emp-grp"><div class="emp-grp-t"><b>' + esc(n ? n.nome : 'Sem pavimento') + '</b><small>' + g.itens.length + ' un. · ' + dec(at) + ' m²</small></div><div class="emp-grp-u">' + $.map(g.itens, function (u) {
                var t = sel1(d.tipologias, u.tipologia_id);
                return '<div class="emp-u emp-' + (COR_SIT[u.situacao] || 'neutra') + '" data-ed="unidades:' + u.id + '" title="' + esc(u.numero + ' • ' + (t ? t.codigo : '—') + ' • ' + dec(u.area_privativa) + ' m² • ' + u.situacao) + '"><b>' + esc(u.numero) + (u.estrutura_sup_id ? ' ↕' : '') + '</b><span>' + esc(t ? t.codigo : '—') + ' · ' + dec(u.area_privativa, 0) + ' m²</span></div>';
            }).join('') + '</div></div>';
        }).join('') + '</div>';
        h += '<div class="emp-split"><div class="emp-tree">' + arvore + '</div><div class="emp-work"><div class="emp-work-t"><div class="tz-sub"><b>' + esc(no ? no.nome : 'Todo o empreendimento') + '</b>' + (no ? ' · ' + esc(C.tiposEstrutura[no.tipo] || no.tipo) + (Number(no.area_construida) > 0 ? ' · ' + dec(no.area_construida) + ' m²' : '') : '') + ' · ' + unidades.length + ' unidade(s). Clique em uma unidade para editar a ficha.</div>' +
                (no && ed ? '<div class="tz-ib">' + btn('data-ed="estrutura:' + no.id + '"', 'Editar item', 'primary sm', 'fa-pen') + (can('excluir') ? btn('data-excluir-no="' + no.id + '"', 'Excluir', 'sm danger') : '') + '</div>' : '') + '</div>' + (unidades.length ? cards : '') +
            '<div style="margin-top:14px">' + tabela(['Unidade', 'Tipologia', 'Privativa', 'Comum', 'Total', 'Fração ideal', 'Planta', 'Situação', ''], $.map(unidades, function (u) {
                var t = sel1(d.tipologias, u.tipologia_id), n = sel1(d.estrutura, u.estrutura_id);
                return '<tr><td><b>' + esc(u.numero) + '</b>' + (n ? '<br><small class="tz-sub">' + esc(n.nome) + (u.estrutura_sup_id ? ' · duplex, até ' + esc((sel1(S.d.estrutura, u.estrutura_sup_id) || {nome: '?'}).nome) : '') + '</small>' : '') + '</td><td>' + esc(t ? t.codigo : '—') + '</td><td class="tz-nw">' + dec(u.area_privativa) + ' m²</td><td class="tz-nw">' + dec(u.area_comum) + ' m²</td><td class="tz-nw">' + dec(u.area_total) + ' m²</td><td class="tz-nw">' + dec6(u.fracao_ideal) + '%</td><td class="tz-ib">' +
                    (u.planta_caminho ? '<a class="tz-btn sm" target="_blank" rel="noopener" href="' + eu(S.id, '/arquivo/planta/' + u.id) + '">Abrir</a>' : '') + (ed ? btn('data-planta="' + u.id + '"', u.planta_caminho ? 'Trocar' : 'Anexar') : '') + '</td><td>' + badge(u.situacao, COR_SIT[u.situacao]) + '</td><td class="tz-ib">' + botoesItem('unidades', u.id, 'estruturar') + '</td></tr>';
            }), 'Nenhuma unidade neste nível. Cadastre as tipologias e use o "Assistente da estrutura".') + '</div></div></div>';
        return h;
    }

    /* ------------------------------------------------------------------ aba: projetos */
    /* Projetos: quadro (kanban, padrão) ou lista. As colunas são as situações do projeto; arrastar o cartão muda a situação. */
    var PRJ_COR = {'Não iniciado': '#8a98aa', 'Em desenvolvimento': '#2478d4', 'Em revisão': '#d98a1c', 'Compatibilização': '#8b5cf6', 'Aprovado': '#147651', 'Entregue': '#0f766e'};
    function prjOk(p) { return $.inArray(p.situacao, ['Aprovado', 'Entregue']) >= 0; }
    function hojeISO() { var t = new Date(); return t.getFullYear() + '-' + ('0' + (t.getMonth() + 1)).slice(-2) + '-' + ('0' + t.getDate()).slice(-2); }
    function prjAtrasado(p) { return !prjOk(p) && !!p.proxima_entrega && String(p.proxima_entrega).slice(0, 10) < hojeISO(); }
    function prjCompat(p) { return $.grep(S.d.compatibilizacoes, function (c) { return c.projeto_id == p.id && c.situacao === 'Aberta'; }).length; }
    function prjView() {
        if (!S.prjView) { try { S.prjView = localStorage.getItem('empPrjView') || 'quadro'; } catch (e) { S.prjView = 'quadro'; } }
        return S.prjView === 'lista' ? 'lista' : 'quadro';
    }
    function prjKpis() {
        var d = S.d, abertas = $.grep(d.compatibilizacoes, function (c) { return c.situacao === 'Aberta'; }).length;
        var pend = $.grep(d.projetos, function (p) { return !prjOk(p); }).length, art = $.grep(d.projetos, function (p) { return p.art_rrt_situacao === 'Pendente'; }).length;
        return '<div class="tz-mini"><div><span>Disciplinas</span><b>' + d.projetos.length + '</b></div><div><span>Pendentes de aprovação</span><b>' + pend + '</b></div><div><span>Compatibilizações abertas</span><b>' + abertas + '</b></div><div><span>ART/RRT pendentes</span><b>' + art + '</b></div></div>';
    }
    function prjFiltrar(lista) {
        var f = S.prjF || '';
        return $.grep(lista, function (p) {
            if (f === 'minimo') return p.minimo == 1;
            if (f === 'atrasado') return prjAtrasado(p);
            if (f === 'art') return p.art_rrt_situacao === 'Pendente';
            if (f === 'compat') return prjCompat(p) > 0;
            return true;
        });
    }
    function prjCard(p, ed) {
        var ca = prjCompat(p), at = prjAtrasado(p), ver = p.versao_atual ? 'V' + p.versao_atual + (p.versoes[0].revisao ? ' (' + esc(p.versoes[0].revisao) + ')' : '') : 'sem versão';
        return '<div class="emp-kb-card' + (at ? ' atraso' : '') + '" data-pid="' + p.id + '"' + (ed ? ' draggable="true"' : '') + '>' +
            '<div class="emp-kb-t"><b>' + esc(p.disciplina) + '</b>' + (p.minimo == 1 ? badge('Mínimo', 'orange') : '') + '</div>' +
            '<div class="emp-kb-m"><span><i class="fas fa-user"></i> ' + esc(p.responsavel || 'Sem responsável') + '</span></div>' +
            '<div class="emp-kb-i"><span><i class="fas fa-code-branch"></i> ' + ver + '</span>' + (p.proxima_entrega ? '<span class="' + (at ? 'atr' : '') + '"><i class="fas fa-calendar"></i> ' + fmtData(p.proxima_entrega) + (at ? ' · atrasado' : '') + '</span>' : '') + '</div>' +
            '<div class="emp-kb-b">' + badge('ART/RRT: ' + p.art_rrt_situacao, p.art_rrt_situacao === 'Pendente' ? 'orange' : 'green') + (ca ? badge(ca + ' compat. aberta(s)', 'orange') : '') + '</div>' +
            '<div class="emp-kb-a">' + (ed ? '<button type="button" class="tz-btn sm" data-prjmv="' + p.id + ':-1" title="Mover para a etapa anterior"><i class="fas fa-chevron-left"></i></button><button type="button" class="tz-btn sm" data-prjmv="' + p.id + ':1" title="Mover para a próxima etapa"><i class="fas fa-chevron-right"></i></button>' + btn('data-ver="' + p.id + '"', 'Nova versão', 'sm primary') : '') +
            (p.versoes.length ? btn('data-verlista="' + p.id + '"', 'Versões (' + p.versoes.length + ')') : '') + botoesItem('projetos', p.id, 'projetar') + '</div></div>';
    }
    function prjQuadro() {
        var ed = can('projetar'), lista = prjFiltrar(S.d.projetos), f = S.prjF || '';
        var chip = function (k, t) { return '<button type="button" class="emp-kb-chip' + (f === k ? ' on' : '') + '" data-prjf="' + k + '">' + t + '</button>'; };
        var h = '<div class="emp-kb-filtros">' + chip('', 'Todos') + chip('minimo', 'Só mínimos') + chip('atrasado', 'Atrasados') + chip('art', 'ART/RRT pendente') + chip('compat', 'Com compatibilização aberta') + '</div>';
        h += '<div class="emp-kb emp-kanban">' + $.map(C.situacoesProjeto, function (sit) {
            var cards = $.grep(lista, function (p) { return p.situacao === sit; });
            return '<div class="emp-kb-col" data-sit="' + esc(sit) + '"><div class="emp-kb-h" style="border-top-color:' + (PRJ_COR[sit] || '#8a98aa') + '"><b>' + esc(sit) + '</b><span>' + cards.length + '</span></div><div class="emp-kb-l">' +
                (cards.length ? $.map(cards, function (p) { return prjCard(p, ed); }).join('') : '<div class="emp-kb-vazio">' + (ed ? 'Arraste um projeto para cá' : 'Nenhum projeto') + '</div>') + '</div></div>';
        }).join('') + '</div>';
        return h + (ed ? '<div class="tz-sub" style="margin-top:8px">Arraste os cartões entre as colunas (ou use as setas) para mudar a situação do projeto. Projetos com compatibilização aberta não podem ir para Aprovado ou Entregue.</div>' : '');
    }
    function prjLista() {
        var d = S.d, ed = can('projetar');
        return tabela(['Disciplina', 'Responsável', 'Versão', 'Próxima entrega', 'Compat. abertas', 'ART/RRT', 'Situação', ''], $.map(d.projetos, function (p) {
            var ca = prjCompat(p), ok = prjOk(p);
            return '<tr><td><b>' + esc(p.disciplina) + '</b> ' + (p.minimo == 1 ? badge('Mínimo', 'orange') : '') + '</td><td>' + esc(p.responsavel || '—') + '</td><td>' + (p.versao_atual ? 'V' + p.versao_atual + (p.versoes[0].revisao ? ' (' + esc(p.versoes[0].revisao) + ')' : '') : '—') + '</td><td class="tz-nw">' + fmtData(p.proxima_entrega) + '</td><td>' + (ca ? badge(ca + ' aberta(s)', 'orange') : '—') + '</td><td>' + badge(p.art_rrt_situacao + (p.art_rrt_numero ? ' · ' + p.art_rrt_numero : ''), p.art_rrt_situacao === 'Pendente' ? 'orange' : 'green') + '</td><td>' + badge(p.situacao, ok ? 'green' : (p.situacao === 'Não iniciado' ? '' : 'blue')) + '</td><td class="tz-ib">' +
                (p.versoes.length ? btn('data-verlista="' + p.id + '"', 'Versões (' + p.versoes.length + ')') : '') + (ed ? btn('data-ver="' + p.id + '"', 'Nova versão', 'sm primary') : '') + botoesItem('projetos', p.id, 'projetar') + '</td></tr>';
        }), 'Nenhum projeto cadastrado.');
    }
    function prjConteudo() { return prjView() === 'lista' ? prjLista() : prjQuadro(); }
    function tProjetos() {
        var d = S.d, ed = can('projetar'), v = prjView();
        var alterna = '<div class="emp-kb-vis"><button type="button" class="' + (v === 'quadro' ? 'on' : '') + '" data-prjview="quadro"><i class="fas fa-columns"></i> Quadro</button><button type="button" class="' + (v === 'lista' ? 'on' : '') + '" data-prjview="lista"><i class="fas fa-list"></i> Lista</button></div>';
        var h = '<div id="empPrjKpi">' + prjKpis() + '</div>';
        h += sec('Projetos por disciplina', alterna + (ed ? btn('data-add="projetos"', 'Projeto', 'primary sm', 'fa-plus') : '')) + '<div id="empPrjConteudo">' + prjConteudo() + '</div>';
        h += '<div class="tz-alert" style="margin-top:12px">Toda revisão preserva a versão anterior e seu arquivo. Nenhum arquivo aprovado é substituído: cada envio gera uma nova versão.</div>';
        h += '<div style="margin-top:12px">' + sec('Compatibilização', ed ? btn('data-add="compatibilizacoes"', 'Pendência', 'sm', 'fa-plus') : '') + tabela(['Projeto', 'Descrição', 'Situação', ''], $.map(d.compatibilizacoes, function (c) {
            var p = sel1(d.projetos, c.projeto_id);
            return '<tr><td>' + esc(p ? p.disciplina : 'Geral') + '</td><td>' + esc(c.descricao) + '</td><td>' + badge(c.situacao, c.situacao === 'Resolvida' ? 'green' : 'orange') + '</td><td class="tz-ib">' + botoesItem('compatibilizacoes', c.id, 'projetar') + '</td></tr>';
        }), 'Nenhuma pendência de compatibilização.') + '</div>';
        return h;
    }

    /* ------------------------------------------------------------------ aba: licencas */
    /* Licenças: quadro (kanban, padrão) ou lista; as colunas são as situações da licença. */
    var LIC_COR = {'Não iniciada': '#8a98aa', 'Preparação': '#2478d4', 'Protocolada': '#8b5cf6', 'Pendente': '#d98a1c', 'Aprovada': '#147651', 'Reprovada': '#d6455d'};
    function licView() {
        if (!S.licView) { try { S.licView = localStorage.getItem('empLicView') || 'quadro'; } catch (e) { S.licView = 'quadro'; } }
        return S.licView === 'lista' ? 'lista' : 'quadro';
    }
    function licAtrasada(l) { return l.situacao !== 'Aprovada' && l.situacao !== 'Reprovada' && !!l.previsao && String(l.previsao).slice(0, 10) < hojeISO(); }
    function licVencida(l) { return l.situacao === 'Aprovada' && !!l.validade && String(l.validade).slice(0, 10) < hojeISO(); }
    function licFiltrar(lista) {
        var f = S.licF || '';
        return $.grep(lista, function (l) {
            if (f === 'bloqueio') return !!l.bloqueio;
            if (f === 'atrasada') return licAtrasada(l) || licVencida(l);
            if (f === 'semdoc') return !l.documentos.length;
            return true;
        });
    }
    function licKpis() {
        var d = S.d, bl = $.grep(d.licencas, function (l) { return l.bloqueio && l.situacao !== 'Aprovada'; }).length;
        return '<div class="tz-mini"><div><span>Licenças</span><b>' + d.licencas.length + '</b></div><div><span>Aprovadas</span><b>' + $.grep(d.licencas, function (l) { return l.situacao === 'Aprovada'; }).length + '</b></div><div><span>Bloqueadoras pendentes</span><b style="color:' + (bl ? '#b7354a' : '#147651') + '">' + bl + '</b></div><div><span>Atrasadas / vencidas</span><b>' + $.grep(d.licencas, function (l) { return licAtrasada(l) || licVencida(l); }).length + '</b></div></div>';
    }
    function licCard(l, ed) {
        var at = licAtrasada(l) || licVencida(l);
        return '<div class="emp-kb-card' + (at ? ' atraso' : '') + '" data-pid="' + l.id + '"' + (ed ? ' draggable="true"' : '') + '>' +
            '<div class="emp-kb-t"><b>' + esc(l.nome) + '</b>' + (l.bloqueio ? badge('Bloqueador', 'red') : '') + '</div>' +
            '<div class="emp-kb-m"><span><i class="fas fa-landmark"></i> ' + esc(l.orgao || 'Sem órgão') + '</span></div>' +
            (l.protocolo ? '<div class="emp-kb-m"><span><i class="fas fa-hashtag"></i> ' + esc(l.protocolo) + (l.data_protocolo ? ' · ' + fmtData(l.data_protocolo) : '') + '</span></div>' : '') +
            '<div class="emp-kb-i">' + (l.previsao ? '<span class="' + (licAtrasada(l) ? 'atr' : '') + '"><i class="fas fa-calendar"></i> Previsão ' + fmtData(l.previsao) + (licAtrasada(l) ? ' · atrasada' : '') + '</span>' : '') +
            (l.validade ? '<span class="' + (licVencida(l) ? 'atr' : '') + '"><i class="fas fa-hourglass-half"></i> Validade ' + fmtData(l.validade) + (licVencida(l) ? ' · vencida' : '') + '</span>' : '') + '</div>' +
            (l.pendencias ? '<div class="emp-kb-m" style="color:#b7354a"><span><i class="fas fa-exclamation-circle"></i> ' + esc(l.pendencias) + '</span></div>' : '') +
            '<div class="emp-kb-b">' + (l.documentos.length ? $.map(l.documentos, function (x) { return '<a class="tz-badge blue" href="' + eu(S.id, '/arquivo/licenca/' + x.id) + '" target="_blank" rel="noopener" title="' + esc(x.nome_arquivo) + '"><i class="fas fa-paperclip"></i> ' + esc(x.nome_arquivo.length > 22 ? x.nome_arquivo.slice(0, 20) + '…' : x.nome_arquivo) + '</a>'; }).join('') : badge('Sem documentos', '')) + '</div>' +
            '<div class="emp-kb-a">' + (ed ? '<button type="button" class="tz-btn sm" data-licmv="' + l.id + ':-1" title="Mover para a etapa anterior"><i class="fas fa-chevron-left"></i></button><button type="button" class="tz-btn sm" data-licmv="' + l.id + ':1" title="Mover para a próxima etapa"><i class="fas fa-chevron-right"></i></button>' + btn('data-licdoc="' + l.id + '"', 'Anexar') : '') + botoesItem('licencas', l.id, 'projetar') + '</div></div>';
    }
    function licQuadro() {
        var ed = can('projetar'), lista = licFiltrar(S.d.licencas), f = S.licF || '';
        var chip = function (k, t) { return '<button type="button" class="emp-kb-chip' + (f === k ? ' on' : '') + '" data-licf="' + k + '">' + t + '</button>'; };
        var h = '<div class="emp-kb-filtros">' + chip('', 'Todas') + chip('bloqueio', 'Só bloqueadoras') + chip('atrasada', 'Atrasadas / vencidas') + chip('semdoc', 'Sem documentos') + '</div>';
        h += '<div class="emp-kb emp-kanban" data-ent="lic">' + $.map(C.situacoesLicenca, function (sit) {
            var cards = $.grep(lista, function (l) { return l.situacao === sit; });
            return '<div class="emp-kb-col" data-sit="' + esc(sit) + '"><div class="emp-kb-h" style="border-top-color:' + (LIC_COR[sit] || '#8a98aa') + '"><b>' + esc(sit) + '</b><span>' + cards.length + '</span></div><div class="emp-kb-l">' +
                (cards.length ? $.map(cards, function (l) { return licCard(l, ed); }).join('') : '<div class="emp-kb-vazio">' + (ed ? 'Arraste uma licença para cá' : 'Nenhuma licença') + '</div>') + '</div></div>';
        }).join('') + '</div>';
        return h + (ed ? '<div class="tz-sub" style="margin-top:8px">Arraste os cartões entre as colunas (ou use as setas) para mudar a situação da licença.</div>' : '');
    }
    function licLista() {
        var d = S.d, ed = can('projetar');
        return tabela(['Licença', 'Órgão', 'Protocolo', 'Previsão / validade', 'Documentos', 'Situação', ''], $.map(d.licencas, function (l) {
            var cor = l.situacao === 'Aprovada' ? 'green' : (l.situacao === 'Reprovada' ? 'red' : (l.situacao === 'Não iniciada' ? '' : 'blue'));
            return '<tr><td><b>' + esc(l.nome) + '</b> ' + (l.bloqueio ? badge('Bloqueador', 'red') : '') + (l.pendencias ? '<div class="tz-sub">' + esc(l.pendencias) + '</div>' : '') + '</td><td>' + esc(l.orgao || '—') + '</td><td>' + esc(l.protocolo || '—') + (l.data_protocolo ? '<div class="tz-sub">' + fmtData(l.data_protocolo) + '</div>' : '') + '</td><td class="tz-nw">' + fmtData(l.previsao) + ' / ' + fmtData(l.validade) + '</td><td>' +
                $.map(l.documentos, function (x) { return '<a href="' + eu(S.id, '/arquivo/licenca/' + x.id) + '" target="_blank" rel="noopener">' + esc(x.nome_arquivo) + '</a>'; }).join('<br>') + (l.documentos.length ? '' : '—') + '</td><td>' + badge(l.situacao, cor) + '</td><td class="tz-ib">' + (ed ? btn('data-licdoc="' + l.id + '"', 'Anexar') : '') + botoesItem('licencas', l.id, 'projetar') + '</td></tr>';
        }), 'Nenhuma licença cadastrada.');
    }
    function licConteudo() { return licView() === 'lista' ? licLista() : licQuadro(); }
    function tLicencas() {
        var ed = can('projetar'), v = licView();
        var alterna = '<div class="emp-kb-vis"><button type="button" class="' + (v === 'quadro' ? 'on' : '') + '" data-licview="quadro"><i class="fas fa-columns"></i> Quadro</button><button type="button" class="' + (v === 'lista' ? 'on' : '') + '" data-licview="lista"><i class="fas fa-list"></i> Lista</button></div>';
        var h = '<div id="empLicKpi">' + licKpis() + '</div><div class="tz-alert">O Alvará de Construção e o Registro da Incorporação são bloqueadores da liberação (configuráveis na aba Liberação).</div>';
        h += sec('Licenças e aprovações', alterna + (ed ? btn('data-add="licencas"', 'Licença', 'primary sm', 'fa-plus') : '')) + '<div id="empLicConteudo">' + licConteudo() + '</div>';
        return h;
    }

    /* ------------------------------------------------------------------ aba: viabilidade */
    function deltaBadge(atual, base, inverso) {
        if (base === null || base === undefined || base === '') return '<span class="tz-sub">—</span>';
        var d = Number(atual) - Number(base);
        if (Math.abs(d) < 0.005) return badge('igual', '');
        var ruim = inverso ? d < 0 : d > 0;
        return badge((d > 0 ? '+' : '−') + brl(Math.abs(d)).replace('R$ ', 'R$ '), ruim ? 'red' : 'green');
    }
    function tViab() {
        var d = S.d, e = d.empreendimento, vs = d.viabilidades, ed = can('viabilizar');
        if (!vs.length) return '<div class="tz-alert">Ainda não há viabilidade consolidada. A primeira versão parte do VGV das tipologias, do custo do terreno incorporado e da viabilidade congelada da compra.</div>' + (ed ? btn('id="empViabNova"', 'Criar versão V1', 'primary', 'fa-plus') : '');
        var v = (S.viab && sel1(vs, S.viab)) || vs[0], c = d.origem && d.origem.viabilidade_compra;
        var h = '<div class="tz-chips">' + $.map(vs, function (x) { return '<button type="button" class="tz-chip' + (x.id == v.id ? ' active' : '') + '" data-viab="' + x.id + '">V' + x.versao + (x.congelada == 1 ? ' 🔒' : '') + '</button>'; }).join('') + '</div>';
        var margemOk = Number(v.margem) >= Number(e.margem_minima), tirOk = v.tir_anual !== null && Number(v.tir_anual) >= Number(e.tir_minima);
        h += '<div class="tz-mini"><div><span>VGV projetado</span><b>' + brl(v.vgv) + '</b></div><div><span>Custo total</span><b>' + brl(v.custo_total) + '</b></div><div><span>Margem projetada</span><b style="color:' + (margemOk ? '#147651' : '#b7354a') + '">' + pct(v.margem) + '</b></div><div><span>TIR projetada</span><b style="color:' + (tirOk ? '#147651' : '#b7354a') + '">' + pct(v.tir_anual) + '</b></div></div>';
        h += '<div class="tz-ib" style="justify-content:flex-start;margin:12px 0">' + (ed && v.congelada != 1 ? btn('id="empViabEditar" data-id="' + v.id + '"', 'Editar versão', 'primary', 'fa-pen') + btn('id="empViabCongelar" data-id="' + v.id + '"', 'Congelar versão', '', 'fa-lock') : '') +
            (ed && vs[0].congelada == 1 ? btn('id="empViabNova"', 'Nova versão', '', 'fa-plus') : '') +
            (ed && v.congelada == 1 ? btn('id="empViabReabrir" data-id="' + v.id + '"', 'Reabrir versão', '', 'fa-lock-open') : '') + '</div>';
        if (v.congelada == 1) h += '<div class="tz-alert ok">Versão congelada por ' + esc(v.congelada_por || '') + ' em ' + fmtDH(v.congelada_em) + '. Para alterar, reabra esta versão (com justificativa) ou crie uma nova.</div>';
        if (c && ed) h += '<div class="tz-ib" style="justify-content:flex-start;margin:0 0 8px">' + btn('id="empCompraRetificar"', 'Corrigir terreno da compra', '', 'fa-edit') + '</div>';
        var lin2 = function (rot, a, b) { return '<tr><td>' + rot + '</td><td class="tz-nw">' + brl(a) + '</td><td>' + (v.vgv > 0 ? dec(a / v.vgv * 100) + '%' : '—') + '</td><td class="tz-nw">' + (c ? brl(b) : '—') + '</td><td>' + (c ? deltaBadge(a, b) : '—') + '</td></tr>'; };
        var soma = function (o, ks) { var s = 0; $.each(ks, function (i, k) { s += Number(o[k]) || 0; }); return s; };
        h += '<div class="tz-two"><div>' + sec('Composição econômica e comparação com a compra') + tabela(['Componente', 'Valor', '% VGV', 'Viabilidade da compra', 'Variação'], [
            lin2('Terreno e aquisição', v.custo_terreno, c ? c.custo_terreno : 0), lin2('Construção', v.custo_construcao, c ? c.custo_construcao : 0), lin2('Projetos e licenças', soma(v, ['custo_projetos', 'custo_licencas']), c ? c.custo_projetos : 0),
            lin2('Comercial, tributos e financeiro', soma(v, ['custo_comercial', 'tributos', 'custo_financeiro']), c ? c.custo_comercial : 0), lin2('<b>Custo total</b>', v.custo_total, c ? c.custo_total : 0),
            '<tr><td><b>VGV</b></td><td class="tz-nw">' + brl(v.vgv) + '</td><td></td><td class="tz-nw">' + (c ? brl(c.vgv) : '—') + '</td><td>' + (c ? deltaBadge(v.vgv, c.vgv, true) : '—') + '</td></tr>',
            '<tr><td><b>Margem / TIR</b></td><td>' + pct(v.margem) + ' / ' + pct(v.tir_anual) + '</td><td></td><td>' + (c ? pct(c.margem) + ' / ' + pct(c.tir_anual) : '—') + '</td><td></td></tr>'], '') +
            '<p class="tz-sub" style="margin-top:8px">Prazo de ' + v.prazo_meses + ' meses · vendas ' + dec(v.vendas_mes) + ' un./mês · margem mínima ' + pct(e.margem_minima) + ' · TIR mínima ' + pct(e.tir_minima) + (v.premissas ? '<br>Premissas: ' + esc(v.premissas) : '') + '</p></div>';
        var cons = $.grep(v.cenarios, function (x) { return x.cenario === 'CONSERVADOR'; })[0];
        h += '<div>' + sec('Cenários') + '<div class="tz-list">' + $.map(v.cenarios, function (cn) {
            var ok = Number(cn.margem) >= Number(e.margem_minima);
            return '<div class="tz-item"><div class="tz-mark ' + (ok ? '' : 'p') + '">' + esc(cn.cenario.charAt(0)) + '</div><div><b>' + esc(cn.cenario.charAt(0) + cn.cenario.slice(1).toLowerCase().replace('avel', 'ável')) + '</b><small>' + esc(C.cenarios[cn.cenario] || '') + '<br>VGV ' + brl(cn.vgv) + ' · custo ' + brl(cn.custo_total) + ' · TIR ' + pct(cn.tir_anual) + '</small></div><div class="tz-ib">' + badge('Margem ' + pct(cn.margem), ok ? 'green' : 'orange') + '</div></div>';
        }).join('') + '</div>' + (cons && Number(cons.margem) < Number(e.margem_minima) ? '<div class="tz-alert" style="margin-top:10px">A margem mínima é ' + pct(e.margem_minima) + '. O cenário conservador está abaixo e exige decisão formal da Diretoria.</div>' : '') + '</div></div>';
        return h;
    }

    /* ------------------------------------------------------------------ aba: liberacao */
    var PEND_ABA = {FRACAO_IDEAL: ['estrutura', 'Estrutura física'], PROJETOS_MINIMOS: ['projetos', 'Projetos'], ALVARA_CONSTRUCAO: ['licencas', 'Licenças'], REGISTRO_INCORPORACAO: ['licencas', 'Licenças'], VIABILIDADE_APROVADA: ['viabilidade', 'Viabilidade']};
    $(document).on('click', '[data-solicitar]', function () { $('#empSolicitar').first().trigger('click'); });
    $(document).on('click', '[data-ir-aba]', function () {
        var k = $(this).attr('data-ir-aba'), t = (PEND_ABA[$(this).attr('data-chave')] || [k, k])[1];
        S.modalAba = k; S.tab = k;
        modal('Corrigir • ' + t, '<div id="empAbaModal" class="tz-body"></div>', {lg: true, aoFechar: function () { S.modalAba = null; S.tab = 'liberacao'; if (S.id) carregar(S.id); else if (S.d) render(); }});
        $('#empAbaModal').html(aba());
    });
    function tLiberacao() {
        var d = S.d, e = d.empreendimento, ap = d.aprovacao, pend = d.pendencias, ok = $.grep(pend, function (p) { return p.ok; }).length;
        var bloqueando = $.grep(pend, function (p) { return p.bloqueador && !p.ok; }).length, perc = pend.length ? Math.round(ok / pend.length * 100) : 0;
        var h = '<div class="tz-two"><div>' + sec('Checklist de liberação', can('liberar') ? btn('id="empBloqueadores"', 'Bloqueadores', '', 'fa-sliders-h') : '') + '<div class="tz-prog" style="margin-bottom:12px"><span style="width:' + perc + '%"></span></div><div class="tz-list">' + $.map(pend, function (p) {
            return '<div class="tz-item"><div class="tz-mark ' + (p.ok ? '' : 'p') + '">' + (p.ok ? '✓' : '!') + '</div><div><b>' + esc(p.rotulo) + '</b><small>' + esc(p.detalhe) + '</small>' + (p.aviso ? '<small style="color:#a05a00;font-weight:600"><i class="fas fa-exclamation-triangle"></i> ' + esc(p.aviso) + '</small>' : '') + '</div><div class="tz-ib">' + (p.ok ? badge('OK', 'green') : badge(p.bloqueador ? 'Bloqueador' : 'Pendente (não bloqueia)', p.bloqueador ? 'red' : 'orange') + (p.chave === 'VIABILIDADE_APROVADA' && can('liberar') && (!d.aprovacao || ['RETORNADA', 'RECUSADA', 'SUPERADA'].indexOf(d.aprovacao.status) >= 0) && $.grep(d.viabilidades, function (v) { return v.congelada == 1; }).length ? btn('data-solicitar="1"', 'Solicitar aprovação', 'sm', 'fa-paper-plane') : PEND_ABA[p.chave] ? btn('data-ir-aba="' + PEND_ABA[p.chave][0] + '" data-chave="' + p.chave + '" title="Abrir ' + PEND_ABA[p.chave][1] + '"', 'Corrigir', 'sm', 'fa-arrow-right') : '')) + '</div></div>';
        }).join('') + '</div>';
        h += '<div class="tz-ib" style="justify-content:flex-start;margin-top:14px">' + (can('liberar') ? btn('id="empLiberar"', 'Liberar empreendimento', 'success', 'fa-unlock') : '') + '</div>' + (e.status === 'ATIVO' && bloqueando ? '<div class="tz-alert" style="margin-top:10px">' + bloqueando + ' bloqueador(es) impedem a liberação. A solicitação de aprovação final pode ser registrada, mas as liberações dependentes ficam indisponíveis.</div>' : '') + '</div>';
        h += '<div>';
        h += '<div style="margin-top:16px">' + sec('Liberações geradas') + '<div class="tz-time">' + $.map(d.liberacoes, function (l, i) {
            return '<div class="tz-ti"><div class="tz-tl"><span class="tz-dot" style="' + (l.situacao === 'LIBERADA' ? '' : 'background:#cbd5df') + '"></span>' + (i < d.liberacoes.length - 1 ? '<span class="tz-stem"></span>' : '') + '</div><div class="tz-tc"><b>' + esc(C.destinos[l.destino] || l.destino) + '</b> ' + badge(l.situacao === 'LIBERADA' ? 'Liberada' : 'Bloqueada', l.situacao === 'LIBERADA' ? 'green' : 'orange') + '<p>' + (l.liberado_em ? esc(l.usuario || '') + ' · ' + fmtDH(l.liberado_em) : 'Disponível após eliminar os bloqueadores.') + '</p></div></div>';
        }).join('') + '</div></div></div></div>';
        return h;
    }

    /* ------------------------------------------------------------------ aba: historico */
    function tHistorico() {
        var d = S.d;
        return '<div class="tz-time">' + (d.historico.length ? $.map(d.historico, function (x, i) {
            var det = '';
            try { var n = x.dados_novos ? JSON.parse(x.dados_novos) : null; if (n && typeof n === 'object') det = Object.keys(n).slice(0, 6).map(function (k) { var v = n[k]; return k + ': ' + (typeof v === 'object' ? JSON.stringify(v) : v); }).join(' · '); } catch (e) {}
            return '<div class="tz-ti"><div class="tz-tl"><span class="tz-dot"></span>' + (i < d.historico.length - 1 ? '<span class="tz-stem"></span>' : '') + '</div><div class="tz-tc"><b>' + esc(x.acao) + '</b>' + (x.etapa_anterior || x.etapa_nova ? ' <span class="tz-sub">' + esc((C.etapas[x.etapa_anterior] || x.etapa_anterior || '') + (x.etapa_nova ? ' → ' + (C.etapas[x.etapa_nova] || x.etapa_nova) : '')) + '</span>' : '') +
                '<p>' + esc(x.usuario || '') + ' · ' + fmtDH(x.created_at) + (x.ip ? ' · ' + esc(x.ip) : '') + '</p>' + (x.justificativa ? '<p><b>Justificativa:</b> ' + esc(x.justificativa) + '</p>' : '') + (det ? '<p>' + esc(det.substring(0, 300)) + '</p>' : '') + '</div></div>';
        }).join('') : '<div class="tz-sub">Sem registros.</div>') + '</div>';
    }

    /* ------------------------------------------------------------------ eventos: painel */
    $(document).on('click', '#empNovo', function () {
        if (!C.candidatos.length) { Swal.fire({title: 'Nenhum terreno disponível', text: 'Só é possível estruturar terrenos com a aquisição concluída e o centro de custo definido que ainda não foram estruturados.', type: 'info', icon: 'info', confirmButtonText: 'Entendi'}); return; }
        formModal('Estruturar terreno adquirido', [{n: 'oportunidade_id', l: 'Terreno adquirido', c: 'full', t: 'select', o: $.map(C.candidatos, function (x) { return {id: x.id, nome: x.codigo + ' — ' + x.nome + (x.municipio ? ' (' + x.municipio + '/' + x.uf + ')' : '') + ' · CC ' + x.ca_cod}; }), vazio: false}], {},
            function (d) { return req('POST', C.base + '/constituir', d); }, {sm: true, ok: 'Constituir empreendimento', aviso: 'Os dados, documentos, matrícula, custos e a viabilidade aprovada do terreno são reaproveitados automaticamente, sem redigitação.', depois: function (r) { abrir(r.id); }});
    });
    $(document).on('click', '#empPainel tr.clk', function () { abrir($(this).data('id')); });
    $(document).on('click', '#empVoltar', voltar);
    $(document).on('click', '.tz-tab', function () { S.tab = $(this).data('tab'); render(); });
    $(document).on('click', '[data-sub]', function () { S.sub = $(this).data('sub'); $aba().html(aba()); });
    $(document).on('click', '[data-viab]', function () { S.viab = $(this).data('viab'); $aba().html(aba()); });
    /* troca de pavimento/bloco: atualiza só a árvore e o painel da direita, sem recarregar a aba (mantém a rolagem da árvore e da página) */
    $(document).on('dblclick', '.emp-node[data-node!=""]', function () { var id = $(this).attr('data-node'); if (id && can('estruturar')) { var it = sel1(S.d.estrutura, id); if (it) formItem('estrutura', it); } });
    $(document).on('click', '[data-node]', function (e) {
        if ($(e.target).closest('[data-ed]').length) return; /* o lapis abre a edição sem trocar de nível */
        var n = $(this).attr('data-node'); S.node = n === '' ? null : n;
        var $novo = $('<div>').html(aba()), $tree = $aba().find('.emp-tree'), $work = $aba().find('.emp-work');
        if (!$tree.length || !$work.length || !$novo.find('.emp-tree').length) { $aba().html(aba()); return; }
        var st = $tree.scrollTop(), sw = $work.scrollTop();
        $tree.html($novo.find('.emp-tree').html()).scrollTop(st);
        $work.html($novo.find('.emp-work').html()).scrollTop(sw);
    });

    /* ------------------------------------------------------------------ eventos: empreendimento */
    $(document).on('click', '#empEditarDados', function () {
        formModal('Dados do empreendimento', dadosCampos(), $.extend({}, S.d.empreendimento), function (d) { return req('PATCH', eu(S.id), d); });
    });
    $(document).on('click', '#empEditarPremissas', function () {
        formModal('Premissas comerciais', premissasCampos(), S.d.empreendimento, function (d) { return req('PATCH', eu(S.id), $.extend(dadosAtuais(), d)); }, {sm: true});
    });
    function mudarEtapa(acao) {
        if (S.ocupado) return;
        S.ocupado = true;
        req('POST', eu(S.id, '/etapa'), {acao: acao}).then(function (r) {
            S.ocupado = false;
            return carregar(S.id).then(function () { irParaEtapa(); ok(r && r.message); });
        }, function (xhr) { S.ocupado = false; erro(xhr); });
    }
    $(document).on('click', '#empAvancar', function () { mudarEtapa('avancar'); });
    $(document).on('click', '#empRetornar', function () { mudarEtapa('retornar'); });
    $(document).on('click', '.tz-step[data-aba]', function () { var a = $(this).data('aba'); if (a && S.d) { S.tab = a; render(); } });
    $(document).on('click', '#empCancelar', function () {
        pedirTexto('Cancelar empreendimento', 'Justificativa do cancelamento', 10).then(function (j) { if (j) agir(req('POST', eu(S.id, '/cancelar'), {justificativa: j})); });
    });

    /* cadastros simples */
    $(document).on('click', '[data-add]', function () {
        var ent = $(this).data('add'), padrao = {};
        if (ent === 'estrutura') {
            /* sugere o nivel abaixo do item selecionado: obra > bloco > pavimento (> area comum) */
            var sel = S.node ? sel1(S.d.estrutura, S.node) : null;
            if (sel) { padrao.pai_id = S.node; padrao.tipo = {OBRA: 'BLOCO', BLOCO: 'PAVIMENTO', PAVIMENTO: 'AREA_COMUM'}[sel.tipo] || 'AREA_COMUM'; }
            else padrao.tipo = $.grep(S.d.estrutura, function (n) { return n.tipo === 'OBRA'; }).length ? 'BLOCO' : 'OBRA';
        }
        if (ent === 'unidades' && S.node) padrao.estrutura_id = S.node;
        formItem(ent, null, padrao);
    });
    $(document).on('click', '[data-ed]', function () {
        var p = String($(this).data('ed')).split(':'), ent = p[0], id = p[1], item = sel1(S.d[LISTAS[ent]], id);
        if (item) formItem(ent, item);
    });
    $(document).on('click', '[data-del]', function () {
        var p = String($(this).data('del')).split(':'), ent = p[0], id = p[1];
        confirmar('Excluir ' + TITULOS[ent] + '?', 'A exclusão é definitiva e só é permitida sem vínculos. Fica registrada na auditoria.', 'Excluir').then(function (s) { if (s) agir(req('DELETE', eu(S.id, '/itens/' + ent + '/' + id))); });
    });

    /* estrutura */
    /* ------------------------------------------------------------------ Estrutura fisica: assistente por intervalos (DE/ATE)
     * Substitui o gerador antigo. Configura obra, bloco e pavimentos; classifica os pavimentos; distribui as tipologias por intervalo;
     * mostra a previa (calculada pelo servidor, a unica fonte da verdade) e so entao gera em lote. O lote pode ser desfeito com justificativa. */
    var EF = null, lotesM = null;
    var EF_PASSOS = ['1. Edifício', '2. Pavimentos', '3. Unidades', '4. Prévia', '5. Conferir'];
    var EF_NOME = ['Edifício', 'Pavimentos', 'Unidades', 'Prévia', 'Conferir'];
    var EF_DESC = ['Defina obra, bloco e total de pavimentos.',
        'Classifique os pavimentos por intervalo (De / Até): térreo, garagem, lazer, residencial, técnico... Não é preciso cadastrar andar por andar.',
        'Distribua cada tipologia por intervalo de pavimentos e unidades por andar. Tipologias diferentes podem dividir o mesmo pavimento; o duplex ocupa 2 níveis.',
        'Confira o mapa que será gerado. Nada é salvo nesta etapa.',
        'Valide quantidades, áreas e vagas e gere a estrutura em lote. O lote pode ser desfeito depois, com justificativa.'];

    function efFalta(t) {
        var c = 0;
        $.each(S.d.unidades, function (i, u) { if (u.tipologia_id == t.id) c++; });
        return Math.max(0, Number(t.quantidade) - c);
    }
    function efPadrao() {
        var N = 10, obra = $.grep(S.d.estrutura, function (n) { return n.tipo === 'OBRA' && !n.pai_id; })[0];
        return {
            obra: obra ? obra.nome : 'Obra principal', bloco: 'A', pavimentos: N, vagas_total: '', prefixo_bloco: 1,
            faixas: [{classe: '', de: 1, ate: N}],
            regras: $.map($.grep(S.d.tipologias, function (t) { return efFalta(t) > 0; }), function (t) {
                var falta = efFalta(t), por = Math.max(1, Math.ceil(falta / N));
                /* o intervalo encolhe para a quantidade fechar exatamente (ex.: 18 un. com 2 por andar = andares 1 a 9) */
                return {tipologia_id: t.id, de: 1, ate: Math.min(N, Math.ceil(falta / por)), por: por, niveis: 1};
            })
        };
    }
    function efCampo(rotulo, html, dica) { return '<div class="ef-f"><label>' + esc(rotulo) + '</label>' + html + (dica ? '<small>' + esc(dica) + '</small>' : '') + '</div>'; }
    /* ------------------------------------------------ validação da estrutura: situação, pendências e áreas em lote */
    var TIPOS_PAV = ['PAVIMENTO', 'GARAGEM', 'AREA_COMUM', 'INFRA'];
    function painelValidacao(d, ed) {
        var v = d.validacao; if (!v || v.situacao === 'SEM_ESTRUTURA') return '';
        var r = v.resumo, sit = {VALIDADA: ['Validada e concluída', 'green'], GERADA_PRONTA: ['Gerada, pronta para validar', 'blue'], GERADA_COM_PENDENCIAS: ['Gerada, com pendências', 'red']}[v.situacao];
        var h = '<div class="tz-alert emp-alerta" style="display:block"><div><b>Situação da estrutura:</b> ' + badge(sit[0], sit[1]) + (v.validada_em ? ' <span class="tz-sub">por ' + esc(v.validada_por) + ' em ' + esc(fmtDH(v.validada_em)) + '</span>' : '') +
            '<div class="tz-sub">Construída ' + dec(r.construida) + ' m²' + (r.computavel !== null ? ' · computável ' + dec(r.computavel) + ' m²' : '') + ' · quadro da arquitetura ' + (r.quadro ? dec(r.quadro) + ' m²' : 'não informado') + ' · ' + r.vagas + ' vagas</div></div>';
        if (v.pendencias.length) {
            h += '<ul style="margin:8px 0 8px 18px;padding:0">' + $.map(v.pendencias, function (p) {
                var b = {areas: ['data-val="areas"', 'Preencher áreas'], quadro: ['data-add="areas"', 'Informar quadro'], unidades: ['id="empGerar"', 'Abrir assistente'], tipologias: ['id="empGerar"', 'Abrir assistente'], fracoes: ['id="empFracoes"', 'Calcular frações']}[p.acao];
                return '<li style="margin-bottom:4px">' + esc(p.motivo) + (p.pavimentos ? ' <b>Pavimento(s): ' + esc(p.pavimentos) + '.</b>' : '') + (ed ? ' <a href="#" class="ef-lnk" ' + b[0].replace('id="empGerar"', 'data-val="assistente"').replace('id="empFracoes"', 'data-val="fracoes"') + '>→ ' + b[1] + '</a>' : '') + '</li>';
            }).join('') + '</ul>';
        }
        if (ed) h += '<div class="tz-ib">' + btn('data-val="areas"', 'Áreas por pavimento (em lote)', '', 'fa-ruler-combined') +
            (v.instalado && v.situacao !== 'VALIDADA' ? btn('data-val="concluir"' + (v.pendencias.length ? ' disabled' : ''), 'Validar e concluir estrutura', 'primary', 'fa-check') : '') + '</div>';
        if (!v.instalado) h += '<div class="tz-sub">Falta aplicar a migration da validação (área computável e conclusão).</div>';
        return h + '</div>';
    }
    /* Sugestão das áreas por pavimento, sem digitação:
       - pavimentos com unidades: soma da área total das unidades do pavimento (duplex: metade em cada nível);
       - garagem / lazer / técnico: total do grupo no Quadro de áreas (Produto), pelo vínculo, repartido entre os pavimentos da classe.
       Só vale para quem ainda está em branco; nada do que já foi informado é trocado. */
    function sugestaoAreas(nos) {
        var porNo = {}, tot = {}, cont = {}, out = {};
        $.each(S.d.unidades || [], function (i, u) {
            var t = Number(u.area_total) || ((Number(u.area_privativa) || 0) + (Number(u.area_comum) || 0));
            if (!t || !u.estrutura_id) return;
            if (u.estrutura_sup_id) { porNo[u.estrutura_id] = (porNo[u.estrutura_id] || 0) + t / 2; porNo[u.estrutura_sup_id] = (porNo[u.estrutura_sup_id] || 0) + t / 2; }
            else porNo[u.estrutura_id] = (porNo[u.estrutura_id] || 0) + t;
        });
        $.each(S.d.areas || [], function (i, a) { if (a.vinculo && a.vinculo !== 'UNIDADES') tot[a.vinculo] = (tot[a.vinculo] || 0) + (Number(a.area_construida) || 0); });
        $.each(nos, function (i, n) { var v = VINC_CLASSE[n.classe]; if (v && v !== 'UNIDADES' && !porNo[n.id]) cont[v] = (cont[v] || 0) + 1; });
        $.each(nos, function (i, n) {
            if (Number(n.area_construida) > 0) return;
            if (porNo[n.id]) { out[n.id] = {c: Math.round(porNo[n.id] * 100) / 100, p: Math.round(porNo[n.id] * 100) / 100}; return; }
            var v = VINC_CLASSE[n.classe];
            if (v && v !== 'UNIDADES' && tot[v] > 0 && cont[v]) out[n.id] = {c: Math.round(tot[v] / cont[v] * 100) / 100, p: 0};
        });
        return out;
    }
    function linhasAreas() {
        var nos = $.grep(S.d.estrutura, function (n) { return TIPOS_PAV.indexOf(n.tipo) >= 0; }), sug = sugestaoAreas(nos);
        nos.sort(function (a, b) { return (a.pai_id - b.pai_id) || ((Number(a.nivel) || 9999) - (Number(b.nivel) || 9999)) || (a.id - b.id); });
        var out = [], ult = null;
        $.each(nos, function (i, n) {
            var sg = sug[n.id], c = Number(n.area_construida) > 0 ? dec(n.area_construida) : (sg ? dec(sg.c) : ''), p = n.area_computavel === null || n.area_computavel === undefined ? (sg ? dec(sg.p) : '') : dec(n.area_computavel);
            var chave = [n.pai_id, n.classe || n.tipo, c, p].join('|');
            if (n.nivel && ult && ult.chave === chave && ult.ate === Number(n.nivel) - 1) { ult.ate = Number(n.nivel); ult.auto = ult.auto || !!sg; return; }
            var rot = n.classe && C.classesPav[n.classe] ? C.classesPav[n.classe] : n.nome;
            ult = n.nivel ? {pai_id: n.pai_id, de: Number(n.nivel), ate: Number(n.nivel), chave: chave, rot: rot, c: c, p: p, auto: !!sg, classe: n.classe} : {id: n.id, chave: chave, rot: n.nome, c: c, p: p, auto: !!sg, classe: n.classe};
            out.push(ult);
        });
        return out;
    }
    function areasModal() {
        var linhas = linhasAreas(), inst = S.d.validacao && S.d.validacao.instalado;
        var COR = {TERREO: '#60a5fa', GARAGEM: '#9ca3af', LAZER: '#fbbf24', RESIDENCIAL: '#34d399', COMERCIAL: '#f472b6', COBERTURA: '#a78bfa', TECNICO: '#94a3b8', OUTRO: '#fb923c'};
        function tr(l, i) {
            var pav = l.id ? '<td class="ar-pav"><span class="ar-unico">item único</span></td>' : '<td class="ar-pav"><input class="ar-in ar-n" type="number" min="1" data-a="de" value="' + l.de + '"><span class="ar-a">a</span><input class="ar-in ar-n" type="number" min="1" data-a="ate" value="' + l.ate + '"><span class="ar-q" data-q></span></td>';
            return '<tr data-i="' + i + '"><td><span class="ar-tipo"><i style="background:' + (COR[l.classe] || '#cbd5e1') + '"></i>' + esc(l.rot) + (l.auto ? '<em class="ar-sug" title="Preenchido a partir do que já está cadastrado">sugerido</em>' : '') + '</span></td>' + pav +
                '<td><div class="ar-m"><input class="ar-in" type="text" inputmode="decimal" placeholder="0,00" data-a="c" value="' + esc(l.c) + '"><span>m²</span></div></td>' +
                '<td><div class="ar-m"><input class="ar-in" type="text" inputmode="decimal" placeholder="0,00" data-a="p" value="' + esc(l.p) + '"' + (inst ? '' : ' disabled') + '><span>m²</span></div></td>' +
                '<td class="ar-sub" data-sub>—</td></tr>';
        }
        var temAuto = $.grep(linhas, function (l) { return l.auto; }).length > 0;
        var corpo = '<div class="ar-kpis"><div class="ar-kpi"><span>Total construída</span><b id="arC">0,00 m²</b></div>' +
            (inst ? '<div class="ar-kpi"><span>Total computável</span><b id="arP">0,00 m²</b></div><div class="ar-kpi"><span>Não computável</span><b id="arN">0,00 m²</b></div>' : '') +
            '<div class="ar-kpi"><span>Pavimentos</span><b id="arQ">0</b></div></div>' +
            '<div class="ar-bar" id="arBar"></div><div class="ar-leg" id="arLeg"></div>' +
            '<div class="ar-intro">Informe a área <b>por pavimento</b>; ela vale para todos os pavimentos do intervalo. Em computável use 0 quando o pavimento não computa. Campo vazio não altera.' + (temAuto ? ' Os valores <em class="ar-sug">sugeridos</em> vêm das unidades e do Quadro de áreas: confira e salve.' : '') + '</div>' +
            '<div class="ar-card"><table class="ar-t"><thead><tr><th>Tipo</th><th>Pavimentos</th><th>Construída por pav.</th><th>Computável por pav.</th><th class="ar-r">Subtotal</th></tr></thead><tbody>' + $.map(linhas, tr).join('') + '</tbody></table></div>' +
            '<div class="ar-foot"><span>Unidades, tipologias e frações não mudam.</span><button type="button" class="tz-btn primary" data-a="salvar">Salvar áreas</button></div>';
        var m = modal('Áreas por pavimento (em lote)', corpo, {lg: true, cls: 'ar-modal'});
        var sujas = {};
        $.each(linhas, function (i, l) { if (l.auto) sujas[i] = true; }); /* linhas sugeridas já entram no Salvar */
        function num(v) { v = String(v || '').replace(/[^0-9,.\-]/g, ''); if (v.indexOf(',') >= 0) v = v.replace(/\./g, '').replace(',', '.'); return parseFloat(v) || 0; }
        /* totais em m²: valor por pavimento × pavimentos do intervalo; atualiza subtotais, cartões e a barra por tipo */
        function totais() {
            var porTipo = {}, ordem = [], gc = 0, gp = 0, gq = 0;
            m.$el.find('tbody tr').each(function () {
                var $t = $(this), l = linhas[$t.attr('data-i')]; if (!l) return;
                var de = parseInt($t.find('[data-a=de]').val(), 10), ate = parseInt($t.find('[data-a=ate]').val(), 10);
                var q = l.id ? 1 : (de && ate && ate >= de ? ate - de + 1 : 0);
                var c = num($t.find('[data-a=c]').val()) * q, pc = num($t.find('[data-a=p]').val()) * q, k = l.rot;
                $t.find('[data-q]').text(q + (q === 1 ? ' pav.' : ' pavs.'));
                $t.find('[data-sub]').text(c > 0 ? dec(c) + ' m²' : '—');
                if (!porTipo[k]) { porTipo[k] = {c: 0, q: 0, cor: COR[l.classe] || '#cbd5e1'}; ordem.push(k); }
                porTipo[k].c += c; porTipo[k].q += q; gc += c; gp += pc; gq += q;
            });
            m.$el.find('#arC').text(dec(gc) + ' m²'); m.$el.find('#arP').text(dec(gp) + ' m²'); m.$el.find('#arN').text(dec(Math.max(0, gc - gp)) + ' m²'); m.$el.find('#arQ').text(gq);
            m.$el.find('#arBar').html(gc > 0 ? $.map(ordem, function (k) { var t = porTipo[k]; return t.c > 0 ? '<span style="width:' + (t.c / gc * 100) + '%;background:' + t.cor + '" title="' + esc(k) + ': ' + dec(t.c) + ' m²"></span>' : ''; }).join('') : '');
            m.$el.find('#arLeg').html($.map(ordem, function (k) {
                var t = porTipo[k];
                return '<span class="ar-lg"><i style="background:' + t.cor + '"></i>' + esc(k) + ' <b>' + (t.c > 0 ? dec(t.c) + ' m² · ' + dec(t.c / gc * 100, 1) + '%' : '<u class="bad">sem área</u>') + '</b></span>';
            }).join(''));
        }
        totais();
        m.$el.on('input change', '[data-a]', function () { sujas[$(this).closest('tr').attr('data-i')] = true; totais(); });
        m.$el.on('click', '[data-a=salvar]', function () {
            var env = $.map(Object.keys(sujas), function (i) {
                var l = linhas[i], $t = m.$el.find('tr[data-i="' + i + '"]'), x = {area_construida: $.trim($t.find('[data-a=c]').val()), area_computavel: inst ? $.trim($t.find('[data-a=p]').val()) : ''};
                if (l.id) x.id = l.id; else { x.pai_id = l.pai_id; x.de = $t.find('[data-a=de]').val(); x.ate = $t.find('[data-a=ate]').val(); }
                return x;
            });
            if (!env.length || S.ocupado) return;
            S.ocupado = true;
            req('POST', eu(S.id, '/estrutura-validacao/areas'), {linhas: JSON.stringify(env)}).then(function (r) {
                S.ocupado = false; m.close(); carregar(S.id).then(function () { ok(r && r.message); });
            }, function (xhr) { S.ocupado = false; erro(xhr); });
        });
    }
    $(document).on('click', '[data-val]', function (e) {
        e.preventDefault();
        var a = $(this).attr('data-val');
        if (a === 'areas') { areasModal(); return; }
        if (a === 'assistente') { abrirAssistente(); return; }
        if (a === 'fracoes') { $('#empFracoes').first().trigger('click'); return; }
        if (a === 'concluir' && !S.ocupado) {
            confirmar('Validar e concluir a estrutura?', 'As áreas, unidades, vagas e frações serão conferidas novamente. Se algo mudar depois, a estrutura volta a "gerada".', 'Validar e concluir').then(function (s) {
                if (!s) return;
                S.ocupado = true;
                req('POST', eu(S.id, '/estrutura-validacao/concluir'), {}).then(function (r) { S.ocupado = false; carregar(S.id).then(function () { ok(r && r.message); }); }, function (xhr) { S.ocupado = false; erro(xhr); });
            });
        }
    });

    function efNum(attrs, v, min, max) { return '<input class="ef-in" type="number" min="' + min + '" max="' + max + '" ' + attrs + ' value="' + esc(v) + '">'; }
    /* texto sob 'Un. por pavimento': no duplex o numero vale para o PAR de pavimentos; mostra tambem a area privativa que isso ocupa por andar */
    function efDicaPor(r, t) {
        var por = Number(r.por) || 0, area = t ? Number(t.area_privativa) || 0 : 0;
        if (Number(r.niveis) === 2) {
            var porAndar = area ? por * area / 2 : 0;
            var ref = 0;
            $.each(EF.cfg.regras, function (i, o) { var tt = sel1(S.d.tipologias, o.tipologia_id); if (tt && Number(o.niveis) !== 2) ref = Math.max(ref, (Number(o.por) || 0) * (Number(tt.area_privativa) || 0)); });
            var alerta = porAndar && ref && porAndar > ref * 1.25 ? '<br><b class="bad">⚠ andar bem maior que os dos apartamentos (≈ ' + dec(ref, 0) + ' m²). Confira se não é metade disso.</b>' : '';
            return 'por par de pavimentos (cada duplex ocupa 2)' + (porAndar ? '<br>≈ ' + dec(porAndar, 0) + ' m² privativos por andar' : '') + alerta;
        }
        return 'por pavimento' + (area && por ? '<br>≈ ' + dec(por * area, 0) + ' m² privativos por andar' : '');
    }
    function efEstimativa(r) {
        var de = Number(r.de) || 0, ate = Number(r.ate) || 0, por = Number(r.por) || 0, n = ate >= de && de >= 1 ? ate - de + 1 : 0;
        return (Number(r.niveis) === 2 ? Math.floor(n / 2) : n) * por;
    }
    function efMarcarCnt() {
        if (!EF || EF.step !== 2) return;
        var soma = {};
        $.each(EF.cfg.regras, function (i, r) { soma[r.tipologia_id] = (soma[r.tipologia_id] || 0) + efEstimativa(r); });
        $.each(EF.cfg.regras, function (i, r) {
            var t = sel1(S.d.tipologias, r.tipologia_id), certo = t && soma[r.tipologia_id] === efFalta(t);
            EF.m.$el.find('[data-ef-est="' + i + '"]').toggleClass('bad', !certo).toggleClass('good', !!certo).attr('title', t ? (certo ? 'Fecha com as ' + efFalta(t) + ' previstas' : 'Distribuídas ' + soma[r.tipologia_id] + ' de ' + efFalta(t) + ' previstas') : '');
        });
    }
    /* Áreas dos pavimentos vêm do Quadro de áreas (Produto), pelo vínculo do grupo: Unidades, Garagem e Áreas comuns.
       Cada total é repartido igualmente entre os pavimentos da classe correspondente. Sem quadro cadastrado, as áreas ficam em branco. */
    var VINC_CLASSE = {TERREO: 'UNIDADES', RESIDENCIAL: 'UNIDADES', COMERCIAL: 'UNIDADES', COBERTURA: 'UNIDADES', OUTRO: 'UNIDADES', GARAGEM: 'GARAGEM', LAZER: 'AREA_COMUM', TECNICO: 'AREA_COMUM'};
    var VINC_ROT = {UNIDADES: 'Unidades', GARAGEM: 'Garagem', AREA_COMUM: 'Áreas comuns'};
    function efAreasAuto() {
        var N = Number(EF.cfg.pavimentos) || 0, mapa = efMapa(), cont = {}, tot = {}, linhas = [];
        for (var n = 1; n <= N; n++) { var v = VINC_CLASSE[mapa[n]]; if (v) cont[v] = (cont[v] || 0) + 1; }
        $.each(S.d.areas || [], function (i, a) { if (a.vinculo && cont[a.vinculo]) tot[a.vinculo] = (tot[a.vinculo] || 0) + (Number(a.area_construida) || 0); });
        var por = {};
        $.each(['UNIDADES', 'GARAGEM', 'AREA_COMUM'], function (i, v) {
            if (!cont[v]) return;
            por[v] = tot[v] > 0 ? tot[v] / cont[v] : 0;
            linhas.push({v: v, total: tot[v] || 0, q: cont[v], por: por[v]});
        });
        $.each(EF.cfg.faixas, function (i, f) {
            var v = VINC_CLASSE[f.classe];
            if (!v || !por[v]) { f.area_construida = ''; f.area_computavel = ''; return; }
            f.area_construida = dec(por[v]).replace(/\./g, '');
            f.area_computavel = v === 'UNIDADES' ? f.area_construida : '0';
        });
        return linhas;
    }
    function efAreasUI() {
        var $c = EF.m.$el.find('#efAreas'); if (!$c.length) return;
        var linhas = efAreasAuto(), com = $.grep(linhas, function (l) { return l.total > 0; }), h;
        if (!com.length) {
            h = '<div class="ef-note">Áreas dos pavimentos: ainda não há <b>Quadro de áreas</b> com vínculo (Produto → Quadro de áreas). Sem ele a estrutura é gerada com as áreas em branco, e elas podem ser completadas depois.</div>';
        } else {
            h = '<div class="ef-note">Áreas dos pavimentos preenchidas pelo <b>Quadro de áreas</b> (Produto), repartidas igualmente:<br>' + $.map(com, function (l) {
                return VINC_ROT[l.v] + ': ' + dec(l.total) + ' m² ÷ ' + l.q + ' pav. = <b>' + dec(l.por) + ' m²</b> por pavimento';
            }).join('<br>') + '</div>';
        }
        $c.html(h);
    }
    function efClasses(sel) {
        return '<option value=""' + (sel ? '' : ' selected') + '>Selecione</option>' + $.map(C.classesPav, function (rot, k) { return '<option value="' + k + '"' + (k === sel ? ' selected' : '') + '>' + esc(rot) + '</option>'; }).join('');
    }

    function efErros(p) {
        return '<div class="ef-erro"><b>' + p.erros.length + ' pendência(s) a corrigir antes de gerar:</b><ul>' + $.map(p.erros, function (e) {
            return '<li>' + esc(e.m) + ' <a href="#" class="ef-lnk" data-ef-passo="' + e.p + '">→ Ir para ' + esc(EF_NOME[e.p - 1]) + '</a></li>';
        }).join('') + '</ul></div>';
    }
    /* quais classes de pavimento aceitam unidade (vem do servidor) e mapa pavimento -> classe */
    function efMapa() {
        var m = {}, N = Number(EF.cfg.pavimentos) || 0;
        $.each(EF.cfg.faixas, function (i, f) { for (var n = Number(f.de); n <= Number(f.ate); n++) { if (n >= 1 && n <= N && !m[n]) m[n] = f.classe; } });
        return m;
    }
    function efFmtRuns(ns) {
        var out = [], ini = null, fim = null;
        $.each(ns, function (i, n) { if (ini === null) { ini = fim = n; } else if (n === fim + 1) { fim = n; } else { out.push(ini === fim ? '' + ini : ini + ' a ' + fim); ini = fim = n; } });
        if (ini !== null) out.push(ini === fim ? '' + ini : ini + ' a ' + fim);
        return out.join(', ');
    }
    /* passo 2: faixa visual com os pavimentos coloridos + botao que classifica o que falta */
    function efLacunasUI() {
        if (!EF || EF.step !== 1) return;
        efAreasUI();
        var $c = EF.m.$el.find('#efLac'); if (!$c.length) return;
        var N = Number(EF.cfg.pavimentos) || 0, m = efMapa(), falta = [], h = '<div class="ef-strip">';
        for (var n = 1; n <= N; n++) {
            if (!m[n]) falta.push(n);
            h += '<span class="ef-pv ' + (m[n] ? 'c-' + m[n] : 'c-nada') + '" title="Pavimento ' + n + ': ' + esc(m[n] ? C.classesPav[m[n]] : 'sem classificação') + '">' + n + '</span>';
        }
        h += '</div>';
        if (falta.length) {
            h += '<div class="ef-aviso">Faltam classificar os pavimentos <b>' + esc(efFmtRuns(falta)) + '</b>. Classificar todos como <select class="ef-in" id="efFechaClasse" style="width:auto;display:inline-block">' + efClasses('') + '</select> <button type="button" class="tz-btn sm primary" data-ef="fechar">Classificar</button></div>';
        } else if (N) h += '<div class="ef-info">✓ Todos os ' + N + ' pavimentos estão classificados.</div>';
        $c.html(h);
    }
    function efSugerir() {
        var N = Number(EF.cfg.pavimentos) || 0, un = C.classesPavUn || [], m = efMapa(), comerc = /sala|comerc|loja|conjunto/i;
        var preferC = [], preferR = [], preferK = [], resto = [];
        for (var n = 1; n <= N; n++) {
            if (!m[n] || un.indexOf(m[n]) < 0) continue;
            if (m[n] === 'TERREO' || m[n] === 'COMERCIAL') preferC.push(n); else if (m[n] === 'COBERTURA') preferK.push(n); else if (m[n] === 'RESIDENCIAL' || m[n] === 'OUTRO') preferR.push(n); else resto.push(n);
        }
        function runs(ns) { var r = [], cur = null; $.each(ns, function (i, x) { if (cur && x === cur[cur.length - 1] + 1) cur.push(x); else { cur = [x]; r.push(cur); } }); return r; }
        var poolC = runs(preferC), poolK = runs(preferK), poolR = runs(preferR.length ? preferR : (preferK.length ? [] : resto)), regras = [], problemas = [];
        /* sem tipologia duplex, os pavimentos de cobertura entram no pool residencial; com duplex, ficam reservados para ele */
        var temDup = false; $.each(S.d.tipologias, function (i, t) { if (efFalta(t) > 0 && /dup/i.test(t.codigo + ' ' + t.descricao)) temDup = true; });
        if (!temDup && preferK.length) poolR = runs(preferR.concat(preferK).sort(function (a, b) { return a - b; }));
        var tips = $.grep(S.d.tipologias, function (t) { return efFalta(t) > 0; });
        /* ordem: comerciais, depois apartamentos e por último o duplex, que fica com os andares que sobrarem (inclusive a cobertura) */
        function peso(t) { var x = t.codigo + ' ' + t.descricao; return comerc.test(x) ? 0 : (/dup/i.test(x) ? 2 : 1); }
        tips.sort(function (a, b) { return peso(a) - peso(b); });
        var poolD = null, ref = 0; /* ref: maior área privativa por andar dos apartamentos já distribuídos (limite de bom senso para o duplex) */
        $.each(tips, function (i, t) {
            var F = efFalta(t), txt = t.codigo + ' ' + t.descricao, dup = /dup/i.test(txt), com = comerc.test(txt), area = Number(t.area_privativa) || 0, niv = dup ? 2 : 1, pool;
            if (dup) {
                if (!poolD) { var flat = []; $.each(poolK.concat(poolR), function (k, r) { flat = flat.concat(r); }); flat.sort(function (x, y) { return x - y; }); poolD = runs(flat); }
                pool = poolD;
            } else pool = (com && poolC.length) ? poolC : poolR;
            var divs = []; for (var d = 1; d <= F; d++) if (F % d === 0) divs.push(d);
            if (com) divs.sort(function (a, b) { return b - a; }); else divs.sort(function (a, b) { var pa = a === 2 ? 0 : (a === 1 ? 99 : a), pb = b === 2 ? 0 : (b === 1 ? 99 : b); return pa - pb; });
            var feito = false;
            /* duplex: 1ª tentativa só com andar de tamanho plausível; se nada servir, aceita o primeiro que couber (o aviso da tela alerta) */
            $.each(dup && ref ? [true, false] : [false], function (x, estrito) {
                if (feito) return false;
                $.each(divs, function (j, por) {
                    if (estrito && por * area / 2 > ref * 1.25) return;
                    var andares = (F / por) * niv;
                    for (var k = 0; k < pool.length; k++) {
                        if (pool[k].length >= andares) {
                            var bloco = pool[k].splice(0, andares);
                            regras.push({tipologia_id: t.id, de: bloco[0], ate: bloco[bloco.length - 1], por: por, niveis: niv});
                            if (!dup && !com) ref = Math.max(ref, por * area);
                            feito = true; return false;
                        }
                    }
                });
            });
            if (!feito) problemas.push(t.codigo + ' (' + F + ' un.)');
        });
        return {regras: regras, problemas: problemas};
    }
    function efErrosPasso() {
        if (!EF) return;
        var $c = EF.m.$el.find('#efErrStep'), p = EF.prev;
        if (!$c.length) return;
        if (!p || p.falha || !p.erros || !p.erros.length) { $c.empty(); return; }
        var aqui = $.grep(p.erros, function (e) { return e.p === EF.step + 1 && !(EF.step === 1 && /^Pavimento\(s\) sem classificação/.test(e.m)); }), fora = $.grep(p.erros, function (e) { return e.p !== EF.step + 1; }), h = '';
        if (aqui.length) h += '<div class="ef-erro"><b>Corrija neste passo:</b><ul>' + $.map(aqui, function (e) { return '<li>' + esc(e.m) + '</li>'; }).join('') + '</ul></div>';
        if (fora.length && !aqui.length) {
            var por = {}; $.each(fora, function (i, e) { por[e.p] = (por[e.p] || 0) + 1; });
            h += '<div class="ef-aviso">Também há ' + $.map(por, function (q, p) { return q + ' pendência(s) em <a href="#" class="ef-lnk" data-ef-passo="' + p + '">' + esc(EF_NOME[p - 1]) + '</a>'; }).join(' e ') + '.</div>';
        } else if (fora.length) {
            h += '<div class="ef-note">Resolva primeiro este passo: as outras pendências costumam sumir sozinhas.</div>';
        }
        $c.html(h);
    }
    function efStage() {
        var c = EF.cfg, p = EF.prev, h = '';
        if (EF.step < 3) h += '<div id="efErrStep"></div>';
        if (EF.step === 0) {
            var jaObra = $.grep(S.d.estrutura, function (n) { return n.tipo === 'OBRA' && !n.pai_id; })[0];
            h += '<div class="ef-grid">' +
                efCampo('Nome da obra', '<input class="ef-in" type="text" maxlength="80" data-g="obra" value="' + esc(c.obra) + '"' + (jaObra ? ' readonly' : '') + '>', jaObra ? 'A obra já existe e será reaproveitada.' : '') +
                efCampo('Bloco', '<input class="ef-in" type="text" maxlength="10" data-g="bloco" value="' + esc(c.bloco) + '">') +
                efCampo('Total de pavimentos', efNum('data-g="pavimentos"', c.pavimentos, 1, 120), 'Do térreo ao último, incluindo garagens, lazer e técnicos.') +
                efCampo('Vagas da garagem (opcional)', efNum('data-g="vagas_total"', c.vagas_total, 0, 9999), 'Se informar, o total de vagas das unidades não pode passar disso.') +
                efCampo('Número da unidade', '<select class="ef-in" data-g="prefixo_bloco"><option value="1"' + (Number(c.prefixo_bloco) ? ' selected' : '') + '>Com o bloco (ex.: ' + esc(c.bloco || 'A') + '-1701)</option><option value="0"' + (Number(c.prefixo_bloco) ? '' : ' selected') + '>Só o andar (ex.: 1701)</option></select>') +
                '</div><div class="ef-info">Os pavimentos são classificados na próxima etapa. Garagem, lazer e técnicos não precisam ter unidades, e o total de pavimentos não é o de pavimentos residenciais.</div>';
        } else if (EF.step === 1) {
            h += '<div class="ef-info">Classifique por intervalos. Exemplo: garagem do 2º ao 4º. Não é necessário cadastrar andar por andar.</div><div id="efLac"></div><div class="ef-tw"><table class="ef-t"><thead><tr><th>Tipo de pavimento</th><th>De</th><th>Até</th><th>Quantidade</th><th></th></tr></thead><tbody>' +
                $.map(c.faixas, function (f, i) {
                    return '<tr><td><select class="ef-in" data-l="faixas" data-i="' + i + '" data-p="classe">' + efClasses(f.classe) + '</select></td><td>' + efNum('data-l="faixas" data-i="' + i + '" data-p="de"', f.de, 1, 120) + '</td><td>' + efNum('data-l="faixas" data-i="' + i + '" data-p="ate"', f.ate, 1, 120) +
                        '</td><td>' + Math.max(0, (Number(f.ate) || 0) - (Number(f.de) || 0) + 1) + '</td><td><button type="button" class="tz-btn sm" data-ef-rem="faixas:' + i + '" title="Remover intervalo">✕</button></td></tr>';
                }).join('') + '</tbody></table></div><div style="margin-top:12px"><button type="button" class="tz-btn sm" data-ef="addfaixa">+ Adicionar intervalo</button></div><div id="efAreas"></div>' +
                '<div class="ef-note">Total de ' + esc(c.pavimentos) + ' pavimentos. Os intervalos devem cobrir todos os pavimentos, sem sobreposição.</div>';
        } else if (EF.step === 2) {
            h += '<div class="ef-info">Use De e Até. O total é calculado automaticamente. Para <b>duplex</b>, escolha "2 níveis": o intervalo é o conjunto de pavimentos ocupados (número par) e as unidades são contadas por par de pavimentos.</div><div style="margin:10px 0"><button type="button" class="tz-btn sm primary" data-ef="sugerir">✨ Sugerir distribuição automática</button> <span class="ef-mut">Preenche tudo sobre os pavimentos que recebem unidade. Depois é só ajustar o que for diferente.</span></div><div class="ef-tw"><table class="ef-t"><thead><tr><th>Tipologia</th><th>Previstas</th><th>Un. por pavimento<br><small>(duplex: por par)</small></th><th>De</th><th>Até</th><th>Níveis</th><th>Distribuídas</th><th></th></tr></thead><tbody>' +
                (c.regras.length ? $.map(c.regras, function (r, i) {
                    var t = sel1(S.d.tipologias, r.tipologia_id);
                    return '<tr><td><select class="ef-in" data-l="regras" data-i="' + i + '" data-p="tipologia_id"><option value="">Selecione</option>' + $.map(S.d.tipologias, function (x) {
                        return '<option value="' + x.id + '"' + (x.id == r.tipologia_id ? ' selected' : '') + '>' + esc(x.codigo + ' — ' + x.descricao) + '</option>';
                    }).join('') + '</select></td><td>' + (t ? efFalta(t) : '—') + '</td><td>' + efNum('data-l="regras" data-i="' + i + '" data-p="por"', r.por, 1, 30) + '<small class="ef-mut" style="display:block;margin-top:3px">' + efDicaPor(r, t) + '</small></td><td>' + efNum('data-l="regras" data-i="' + i + '" data-p="de"', r.de, 1, 120) + '</td><td>' + efNum('data-l="regras" data-i="' + i + '" data-p="ate"', r.ate, 1, 120) +
                        '</td><td><select class="ef-in" data-l="regras" data-i="' + i + '" data-p="niveis"><option value="1"' + (Number(r.niveis) === 2 ? '' : ' selected') + '>1 nível</option><option value="2"' + (Number(r.niveis) === 2 ? ' selected' : '') + '>2 níveis (duplex)</option></select></td><td class="ef-cnt" data-ef-est="' + i + '">' + efEstimativa(r) +
                        '</td><td><button type="button" class="tz-btn sm" data-ef-rem="regras:' + i + '" title="Remover distribuição">✕</button></td></tr>';
                }).join('') : '<tr><td colspan="8" class="ef-vazio">Nenhuma distribuição. Use "+ Adicionar distribuição".</td></tr>') + '</tbody></table></div><div style="margin-top:12px"><button type="button" class="tz-btn sm" data-ef="addregra">+ Adicionar distribuição</button></div>' +
                '<div class="ef-aviso">Os intervalos iniciais são só uma sugestão. Ajuste-os conforme o projeto arquitetônico.</div>';
        } else if (EF.step === 3) {
            if (!p) h = '<div class="ef-vazio">Calculando…</div>';
            else if (p.falha) h = '<div class="ef-erro">' + esc(p.falha[0]) + '</div>';
            else {
                var cores = {}, ci = 0;
                $.each(S.d.tipologias, function (i, t) { cores[t.codigo] = 'ef-c' + (ci++ % 4); });
                h = (p.valido ? '' : efErros(p)) + '<div class="ef-floors">' + $.map(p.andares, function (a) {
                    return '<div class="ef-floor"><div><b>' + (a.n < 10 ? '0' : '') + a.n + ' · ' + esc(a.rotulo) + '</b><div class="ef-mut">' + a.unidades.length + ' unidade(s)' + (a.existente ? ' · pavimento já existe' : '') + '</div></div><div class="ef-chips">' +
                        (a.unidades.length ? $.map(a.unidades, function (u) { return '<span class="ef-chip ' + (u.sup ? 'ef-dup' : (cores[u.codigo] || '')) + '" title="' + (u.sup ? 'Duplex: ocupa os pavimentos ' + a.n + ' e ' + u.sup : '') + '">' + esc(u.numero) + ' · ' + esc(u.codigo) + (u.sup ? ' ↕' : '') + '</span>'; }).join('') : '<span class="ef-vazio">Sem unidade imobiliária</span>') + '</div></div>';
                }).join('') + '</div>';
            }
        } else {
            if (!p) h = '<div class="ef-vazio">Calculando…</div>';
            else if (p.falha) h = '<div class="ef-erro">' + esc(p.falha[0]) + '</div>';
            else {
                var k = p.kpis;
                h = '<div class="ef-two"><div class="ef-mini"><small>Unidades planejadas</small><strong>' + k.unidades + ' / ' + k.previstas + '</strong></div><div class="ef-mini"><small>Área privativa</small><strong>' + dec(k.area_privativa) + ' m²</strong></div><div class="ef-mini"><small>Vagas das unidades</small><strong>' + k.vagas + (k.vagas_total !== null ? ' / ' + k.vagas_total : '') + '</strong></div></div>';
                if (!p.instalado) h += '<div class="ef-erro"><b>Gerador ainda não instalado nesta base.</b> Falta aplicar a migration 2026_12_31_110000_create_estrutura_fisica_lotes. A prévia funciona, mas a geração fica bloqueada.</div>';
                if (!p.aberto) h += '<div class="ef-erro">Este empreendimento não está mais aberto à estruturação. A geração está bloqueada.</div>';
                h += p.erros.length ? efErros(p) : '<div class="ef-info">✓ As quantidades estão consistentes com as tipologias, não há unidade em garagem ou pavimento técnico e nenhum intervalo se sobrepõe.</div>';
                if (p.avisos.length) h += '<div class="ef-aviso"><b>Atenção (não bloqueia):</b><ul>' + $.map(p.avisos, function (a) { return '<li>' + esc(a) + '</li>'; }).join('') + '</ul></div>';
                h += '<div class="ef-aviso">Nada foi gravado ainda. Ao gerar, tudo entra como um único lote, que pode ser desfeito em "Lotes gerados", com justificativa e auditoria.</div>';
            }
        }
        return h;
    }

    /* painel de resumo (lado direito) */
    function efPainel() {
        var $m = EF.m.$el, p = EF.prev, k = p && p.kpis;
        if (!k) {
            $m.find('#efKU,#efKP,#efKA,#efKV').text('—');
            $m.find('#efKT').empty();
            $m.find('#efKS').html(p && p.falha ? '<span class="bad">' + esc(p.falha[0]) + '</span>' : '<span class="ef-mut">Calculando…</span>');
            return;
        }
        $m.find('#efKU').text(k.unidades + ' / ' + k.previstas).toggleClass('good', k.unidades === k.previstas && k.unidades > 0).toggleClass('bad', k.unidades !== k.previstas);
        $m.find('#efKP').text(k.pavimentos);
        $m.find('#efKA').text(dec(k.area_privativa) + ' m²');
        $m.find('#efKV').text(k.vagas + (k.vagas_total !== null ? ' / ' + k.vagas_total : ''));
        $m.find('#efKT').html($.map(p.tipologias, function (t) { return esc(t.codigo) + ': <b class="' + (t.ok ? 'good' : 'bad') + '">' + t.distribuidas + '/' + t.previstas + '</b>'; }).join('<br>') || '<span class="ef-mut">—</span>');
        $m.find('#efKS').html(p.valido ? '<span class="good">✓ Quantidades consistentes</span>' : '<span class="bad">' + p.erros.length + ' pendência(s)</span>');
    }
    /* botoes do rodape do assistente */
    function efBotoes() {
        var $m = EF.m.$el, ult = EF.step === 4, p = EF.prev, pode = !!(p && p.valido && p.instalado && p.aberto);
        $m.find('[data-ef=voltar]').prop('disabled', EF.step === 0);
        $m.find('[data-ef=proximo]').toggle(!ult);
        $m.find('[data-ef=gerar]').toggle(ult).prop('disabled', !pode);
    }
    function efOcupado(sim) {
        EF.m.$el.find('[data-ef=proximo]').html(sim ? '<i class="fas fa-spinner fa-spin"></i> Calculando…' : 'Continuar →');
    }
    function efTela() {
        if (!EF) return;
        efOcupado(false);
        efPainel();
        efBotoes();
        efErrosPasso();
        efLacunasUI();
        if (EF.step >= 3) EF.m.$el.find('#efStage').html(efStage());
    }
    function efRender() {
        var $m = EF.m.$el;
        $m.find('#efSteps').html($.map(EF_PASSOS, function (x, i) { return '<button type="button" class="ef-step ' + (i === EF.step ? 'active' : (i < EF.step ? 'done' : '')) + '" data-ef-ir="' + i + '">' + x + '</button>'; }).join(''));
        $m.find('#efTitulo').text(EF_PASSOS[EF.step]);
        $m.find('#efDesc').text(EF_DESC[EF.step]);
        $m.find('#efStage').html(efStage());
        efPainel();
        efBotoes();
        efMarcarCnt();
        efErrosPasso();
        efLacunasUI();
    }
    function efPrevia() {
        if (!EF) return;
        var mine = ++EF.seq;
        efAreasAuto();
        /* a prévia só calcula, não grava: não abre o aviso global "Salvando..." (semSalvando) */
        /* indicador discreto no próprio botão, sem travar a tela; a prévia anterior, ainda pendente, é descartada */
        if (EF.xhr && EF.xhr.readyState !== 4) { EF.xhr.abort(); }
        efOcupado(true);
        EF.xhr = $.ajax({url: eu(S.id, '/estrutura-fisica/previa'), type: 'POST', dataType: 'json', headers: {'X-CSRF-TOKEN': token}, data: {cfg: JSON.stringify(EF.cfg)}, semSalvando: true});
        return EF.xhr.then(function (r) {
            if (EF && mine === EF.seq) { EF.prev = r; efTela(); }
        }, function (xhr) {
            if (xhr && xhr.statusText === 'abort') return;
            if (EF && mine === EF.seq) { EF.prev = {falha: errosDe(xhr)}; efTela(); }
        });
    }
    function efAgendar() {
        if (!EF) return;
        clearTimeout(EF.timer);
        EF.m.$el.find('#efKS').html('<span class="ef-mut">Calculando…</span>');
        EF.timer = setTimeout(efPrevia, 280);
    }

    function abrirAssistente() {
        if (!S.d.tipologias.length) { erro(['Cadastre as tipologias (com quantidade) na aba Produto antes de montar a estrutura.']); return; }
        var corpo = '<div class="ef-wrap"><div class="ef-steps" id="efSteps"></div><div class="ef-layout"><section class="ef-card"><div class="ef-head"><h3 id="efTitulo"></h3><div class="ef-mut" id="efDesc"></div></div><div class="ef-body"><div id="efStage"></div>' +
            '<div class="ef-actions"><button type="button" class="tz-btn" data-ef="voltar">← Voltar</button><div><button type="button" class="tz-btn" data-ef="reiniciar">Reiniciar</button> <button type="button" class="tz-btn primary" data-ef="proximo">Continuar →</button><button type="button" class="tz-btn primary" data-ef="gerar"><i class="fas fa-magic"></i> Gerar estrutura</button></div></div></div></section>' +
            '<aside class="ef-card ef-side"><div class="ef-head"><h3>Resumo</h3><div class="ef-mut">Totais calculados pelo sistema</div></div>' +
            '<div class="ef-kpi"><small>Unidades distribuídas / previstas</small><strong id="efKU">—</strong></div><div class="ef-kpi"><small>Pavimentos no edifício</small><strong id="efKP">—</strong></div><div class="ef-kpi"><small>Área privativa distribuída</small><strong id="efKA">—</strong></div>' +
            '<div class="ef-kpi"><small>Vagas das unidades</small><strong id="efKV">—</strong></div><div class="ef-kpi"><small>Unidades por tipologia</small><div id="efKT" class="ef-kt"></div></div><div class="ef-kpi"><small>Validação</small><div id="efKS" class="ef-ks"></div></div>' +
            '<div class="ef-body"><div class="ef-aviso">Distribuição inicial sugerida. Confirme os pavimentos no projeto antes de gerar.</div><div class="ef-note">Prévia sem gravação.</div></div></aside></div></div>';
        var m = modal('Assistente da estrutura física · ' + S.d.empreendimento.nome, corpo, {cls: 'ef', aoFechar: function () {
            if (EF) { if (!EF.limpar) S.fisicaCfg = EF.cfg; clearTimeout(EF.timer); }
            EF = null;
        }});
        EF = {m: m, cfg: S.fisicaCfg || efPadrao(), step: 0, prev: null, seq: 0, timer: null, limpar: false};
        efRender();
        efPrevia();
        var $m = m.$el;
        $m.on('input change', '[data-g],[data-l]', function () {
            var $e = $(this), g = $e.attr('data-g'), v = $e.val();
            if (g) {
                if (g === 'pavimentos') {
                    var antes = Number(EF.cfg.pavimentos) || 0, novo = parseInt(v, 10) || 0;
                    EF.cfg.pavimentos = novo;
                    /* a faixa que ia até o último andar acompanha o novo total (evita pavimentos sem classificação) */
                    $.each(EF.cfg.faixas, function (i, fx) { if (antes && Number(fx.ate) === antes && novo > 0) fx.ate = novo; });
                }
                else if (g === 'vagas_total') EF.cfg[g] = v === '' ? '' : (parseInt(v, 10) || 0);
                else if (g === 'prefixo_bloco') EF.cfg[g] = parseInt(v, 10) ? 1 : 0;
                else EF.cfg[g] = v;
            } else {
                var l = $e.attr('data-l'), i = parseInt($e.attr('data-i'), 10), pr = $e.attr('data-p'), row = EF.cfg[l][i];
                row[pr] = (pr === 'classe' || pr.indexOf('area_') === 0) ? v : (parseInt(v, 10) || 0);
                if (l === 'faixas') efLacunasUI();
                if (l === 'faixas' && (pr === 'de' || pr === 'ate')) $e.closest('tr').find('td').eq(3).text(Math.max(0, (Number(row.ate) || 0) - (Number(row.de) || 0) + 1));
                if (l === 'regras') { $m.find('[data-ef-est="' + i + '"]').text(efEstimativa(row)); efMarcarCnt(); if (pr === 'niveis' || pr === 'por' || pr === 'tipologia_id') $e.closest('tr').find('td').eq(2).find('small').html(efDicaPor(row, sel1(S.d.tipologias, row.tipologia_id))); }
                if (l === 'regras' && pr === 'tipologia_id' && !EF.cfg.regras[i].por) row.por = 1;
            }
            efAgendar();
        });
        $m.on('click', '[data-ef-ir]', function () { EF.step = parseInt($(this).attr('data-ef-ir'), 10); efRender(); });
        $m.on('click', '[data-ef-passo]', function (e) { e.preventDefault(); EF.step = parseInt($(this).attr('data-ef-passo'), 10) - 1; efRender(); });
        $m.on('click', '[data-ef=voltar]', function () { EF.step = Math.max(0, EF.step - 1); efRender(); });
        $m.on('click', '[data-ef=proximo]', function () { EF.step = Math.min(4, EF.step + 1); efRender(); });
        $m.on('click', '[data-ef=fechar]', function () {
            var cl = $m.find('#efFechaClasse').val(); if (!cl) { erro(['Escolha o tipo de pavimento antes de classificar.']); return; }
            EF.cfg.faixas = $.grep(EF.cfg.faixas, function (f) { return f.classe; }); /* intervalos ainda em "Selecione" são substituídos */
            var N = Number(EF.cfg.pavimentos) || 0, mapa = efMapa(), ini = null;
            for (var n = 1; n <= N + 1; n++) {
                var falta = n <= N && !mapa[n];
                if (falta && ini === null) ini = n;
                if (!falta && ini !== null) { EF.cfg.faixas.push({classe: cl, de: ini, ate: n - 1}); ini = null; }
            }
            EF.cfg.faixas.sort(function (a, b) { return Number(a.de) - Number(b.de); });
            efRender(); efAgendar();
        });
        $m.on('click', '[data-ef=sugerir]', function () {
            var r = efSugerir();
            if (r.problemas.length) { erro(['Não coube em pavimentos que recebem unidade: ' + r.problemas.join(', ') + '. Volte ao passo Pavimentos e classifique mais pavimentos como Residencial.']); return; }
            EF.cfg.regras = r.regras; efRender(); efAgendar();
        });
        $m.on('click', '[data-ef=addfaixa]', function () {
            var ult = EF.cfg.faixas.length ? EF.cfg.faixas[EF.cfg.faixas.length - 1].ate : 0, N = Number(EF.cfg.pavimentos) || 1;
            EF.cfg.faixas.push({classe: '', de: Math.min(N, ult + 1), ate: N});
            efRender(); efAgendar();
        });
        $m.on('click', '[data-ef=addregra]', function () {
            var N = Number(EF.cfg.pavimentos) || 1;
            EF.cfg.regras.push({tipologia_id: '', de: 1, ate: N, por: 1, niveis: 1});
            efRender(); efAgendar();
        });
        $m.on('click', '[data-ef-rem]', function () {
            var x = $(this).attr('data-ef-rem').split(':');
            EF.cfg[x[0]].splice(parseInt(x[1], 10), 1);
            efRender(); efAgendar();
        });
        $m.on('click', '[data-ef=reiniciar]', function () {
            confirmar('Reiniciar o assistente?', 'Tudo o que foi digitado volta à sugestão inicial. Nada foi gravado.', 'Reiniciar').then(function (s) {
                if (!s || !EF) return;
                EF.cfg = efPadrao(); EF.step = 0; EF.prev = null; S.fisicaCfg = null;
                efRender(); efPrevia();
            });
        });
        $m.on('click', '[data-ef=gerar]', function () {
            var p = EF.prev;
            if (!p || !p.valido || !p.instalado || !p.aberto || S.ocupado) return;
            confirmar('Gerar a estrutura física?', p.kpis.unidades + ' unidade(s) em ' + p.kpis.pavimentos + ' pavimento(s) do Bloco ' + EF.cfg.bloco + '. Tudo entra como um único lote, registrado na auditoria, que pode ser desfeito depois.', 'Gerar estrutura').then(function (s) {
                if (!s || !EF || S.ocupado) return;
                S.ocupado = true;
                efAreasAuto();
                Swal.fire({title: 'Gerando a estrutura...', text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
                req('POST', eu(S.id, '/estrutura-fisica/gerar'), {cfg: JSON.stringify(EF.cfg)}).then(function (r) {
                    S.ocupado = false; S.fisicaCfg = null;
                    if (EF) { EF.limpar = true; EF.m.close(); }
                    carregar(S.id).then(function () { ok(r && r.message); });
                }, function (xhr) { S.ocupado = false; erro(xhr); });
            });
        });
    }
    $(document).on('click', '#empGerar', abrirAssistente);

    /* lotes gerados: lista e desfazer (com justificativa, auditado) */
    function lotesModal() {
        var d = S.d, pode = can('excluir');
        var linhas = $.map(d.lotes || [], function (l) {
            var r = l.resumo || {}, desf = l.situacao === 'DESFEITO';
            return '<tr><td><b>#' + l.id + '</b></td><td class="tz-nw">' + esc(fmtDH(l.created_at)) + '</td><td>' + esc(l.usuario || '—') + '</td><td>Bloco ' + esc(l.bloco) + '</td><td class="tz-nw">' + (r.unidades || 0) + ' un. · ' + (r.pavimentos_novos || 0) + ' pav. novos</td><td class="tz-nw">' + l.unidades_atuais + '</td><td>' +
                badge(desf ? 'Desfeito' : 'Gerado', desf ? 'red' : 'green') + (desf ? '<br><small class="tz-sub">' + esc(l.desfeito_por || '') + ' · ' + esc(fmtDH(l.desfeito_em)) + ' — ' + esc(l.desfeito_justificativa || '') + '</small>' : '') + '</td><td>' +
                (!desf && pode ? btn('data-ef-desfazer="' + l.id + '"', 'Desfazer', 'sm danger') : '') + '</td></tr>';
        });
        lotesM = modal('Lotes da estrutura física', '<div class="tz-sub" style="margin-bottom:10px">Cada geração do assistente é um lote. Desfazer remove as unidades e os pavimentos criados por ele (os que já existiam antes, ou foram cadastrados depois à mão, ficam). Exige justificativa e fica na auditoria.</div>' +
            tabela(['Lote', 'Gerado em', 'Por', 'Bloco', 'Gerou', 'Existem hoje', 'Situação', ''], linhas, 'Nenhum lote gerado.'), {aoFechar: function () { lotesM = null; }});
    }
    $(document).on('click', '#empLotes', lotesModal);
    $(document).on('click', '[data-ef-desfazer]', function () {
        var id = parseInt($(this).attr('data-ef-desfazer'), 10);
        pedirTexto('Desfazer o lote #' + id + '?', 'Justificativa (obrigatória): por que esta estrutura será removida', 10).then(function (j) {
            if (!j || S.ocupado) return;
            S.ocupado = true;
            Swal.fire({title: 'Desfazendo o lote...', text: 'Aguarde, não feche esta janela.', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, onBeforeOpen: function () { Swal.showLoading(); }, didOpen: function () { Swal.showLoading(); }});
            req('POST', eu(S.id, '/estrutura-fisica/' + id + '/desfazer'), {justificativa: j}).then(function (r) {
                S.ocupado = false;
                if (lotesM) lotesM.close();
                carregar(S.id).then(function () { ok(r && r.message); });
            }, function (xhr) { S.ocupado = false; erro(xhr); });
        });
    });
    /* exclusao em cascata: um item com tudo dentro ou toda a estrutura. Pede confirmacao com as quantidades. */
    function excluirEstrutura(noId) {
        var ids = noId ? descendentes(noId) : null, nos = $.grep(S.d.estrutura, function (n) { return !ids || ids[n.id]; }).length;
        var un = $.grep(S.d.unidades, function (u) { return !ids || ids[u.estrutura_id]; }).length;
        var nome = noId ? '"' + sel1(S.d.estrutura, noId).nome + '"' : 'toda a estrutura do empreendimento';
        confirmar('Excluir ' + nome + '?', 'Serão excluídos ' + nos + ' item(ns) da estrutura e ' + un + ' unidade(s), com tudo o que há dentro. A exclusão é definitiva e fica registrada na auditoria.', 'Excluir tudo').then(function (s) {
            if (s) { S.node = null; agir(req('POST', eu(S.id, '/estrutura/excluir'), noId ? {no_id: noId} : {})); }
        });
    }
    $(document).on('click', '[data-excluir-no]', function () { excluirEstrutura($(this).data('excluir-no')); });
    $(document).on('click', '#empExcluirTudo', function () { excluirEstrutura(null); });
    /* rateio das areas comuns entre as unidades (proporcional a area privativa) */
    var ratearModal = null;
    function avisoSemArea(faltam, m) {
        ratearModal = m;
        var li = $.map(faltam, function (k) {
            var nome = C.tiposEstrutura[k] || k, itens = $.grep(S.d.estrutura, function (n) { return n.tipo === k; }).length;
            return '<li><b>' + esc(nome) + '</b>: ' + (itens ? itens + ' item(ns) cadastrado(s), mas sem área construída' : 'nenhum item cadastrado na estrutura') +
                ' &rarr; <a href="#" data-ir-estrutura="' + k + '">' + (itens ? 'informar a área agora' : 'cadastrar o item agora') + '</a></li>';
        }).join('');
        Swal.fire({title: 'Faltam áreas para ratear', type: 'warning', icon: 'warning', confirmButtonText: 'Entendi',
            html: '<div style="text-align:left;font-size:14px">Os grupos marcados abaixo estão com <b>0,00 m²</b>, então não há o que ratear entre as unidades:<ul style="margin:10px 0 10px 18px">' + li + '</ul>' +
                '<span style="color:#667">Onde informar: aba <b>Estrutura física</b> &rarr; selecione o item (Garagem, Área comum ou Infraestrutura) &rarr; campo <b>Área construída</b>. Ou desmarque o grupo sem área e rateie só os demais.</span></div>'});
    }
    $(document).on('click', '[data-ir-estrutura]', function (e) {
        e.preventDefault();
        var k = $(this).attr('data-ir-estrutura'), n = $.grep(S.d.estrutura, function (x) { return x.tipo === k; })[0];
        Swal.close();
        if (ratearModal) { ratearModal.close(); ratearModal = null; }
        S.tab = 'estrutura'; S.node = n ? n.id : null; render();
        if (!n) { $('[data-add="estrutura"]').first().trigger('click'); }
    });
    $(document).on('click', '#empRatear', function () {
        var q = S.d.quadro_calculado || {grupos: []}, area = {};
        $.each(q.grupos, function (i, g) { area[g.chave] = g.construida; });
        formModal('Ratear áreas comuns entre as unidades', [
            {n: 'g_AREA_COMUM', l: 'Áreas comuns (' + dec(area.AREA_COMUM || 0) + ' m²)', c: 'full', t: 'check', txt: 'Ratear'},
            {n: 'g_GARAGEM', l: 'Garagens (' + dec(area.GARAGEM || 0) + ' m²)', c: 'full', t: 'check', txt: 'Ratear'},
            {n: 'g_INFRA', l: 'Infraestrutura externa (' + dec(area.INFRA || 0) + ' m²)', c: 'full', t: 'check', txt: 'Ratear'}
        ], {g_AREA_COMUM: 1, g_GARAGEM: 0, g_INFRA: 1}, function (d, m) {
            var grupos = []; $.each(['AREA_COMUM', 'GARAGEM', 'INFRA'], function (i, k) { if (d['g_' + k]) grupos.push(k); });
            if (!grupos.length) { erro(['Marque ao menos um grupo para ratear (Áreas comuns, Garagens ou Infraestrutura externa).']); return null; }
            var faltam = $.grep(grupos, function (k) { return !(area[k] > 0); });
            if (faltam.length) { avisoSemArea(faltam, m); return null; }
            return req('POST', eu(S.id, '/unidades/ratear'), {grupos: grupos});
        }, {sm: true, ok: 'Ratear', ent: '-', aviso: 'O total das áreas escolhidas é dividido entre as unidades proporcionalmente à área privativa. A área comum e a área total de cada unidade são atualizadas e as frações ideais são recalculadas. Padrão: áreas comuns e infraestrutura externa marcadas; garagens só entram se forem áreas de uso comum.'});
    });
    $(document).on('click', '#empFracoes', function () {
        confirmar('Calcular frações ideais', 'As frações serão redistribuídas proporcionalmente à área total de cada unidade, fechando em 100%.', 'Calcular').then(function (s) { if (s) agir(req('POST', eu(S.id, '/unidades/fracoes'))); });
    });
    $(document).on('click', '[data-planta]', function () {
        var uid = $(this).data('planta');
        formModal('Planta da unidade', [{n: 'arquivo', l: 'Arquivo (pdf, imagem, dwg...)', c: 'full', t: 'file'}], {}, function (d, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0];
            if (!f) { erro(['Selecione o arquivo da planta.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f);
            return req('POST', eu(S.id, '/unidades/' + uid + '/planta'), null, fd);
        }, {sm: true, ok: 'Enviar'});
    });

    /* projetos */
    function novaVersaoModal(pid) {
        formModal('Nova versão do projeto', [{n: 'revisao', l: 'Revisão', c: 'code', max: 20, ph: 'R1'}, {n: 'entrega_data', l: 'Data de entrega', c: 'mid', t: 'date'}, {n: 'descricao', l: 'Descrição', c: 'full', max: 255},
            {n: 'justificativa', l: 'Justificativa da revisão', c: 'full', max: 255}, {n: 'arquivo', l: 'Arquivo do projeto', c: 'full', t: 'file'}], {}, function (d, m) {
            var fd = new FormData(); $.each(d, function (k, v) { fd.append(k, v); });
            var f = m.$el.find('[name=arquivo]')[0].files[0]; if (f) fd.append('arquivo', f);
            return req('POST', eu(S.id, '/projetos/' + pid + '/versoes'), null, fd);
        }, {ok: 'Registrar versão', aviso: 'Cada envio gera uma nova versão; as anteriores e seus arquivos são preservados.'});
    }
    $(document).on('click', '[data-ver]', function () { novaVersaoModal($(this).data('ver')); });

    /* quadro de projetos: sem Swal de "Salvando" (kanban); atualiza o cartão na hora e desfaz se o servidor recusar */
    function prjRedesenhar() {
        var sl = $('#empPrjConteudo .emp-kb').scrollLeft();
        $('#empPrjKpi').html(prjKpis()); $('#empPrjConteudo').html(prjConteudo());
        $('#empPrjConteudo .emp-kb').scrollLeft(sl);
    }
    function prjMover(id, sit) {
        var p = sel1(S.d.projetos, id);
        if (!p || p.situacao === sit || !can('projetar') || $.inArray(sit, C.situacoesProjeto) < 0) return;
        if ($.inArray(sit, ['Aprovado', 'Entregue']) >= 0 && prjCompat(p) > 0) { erro(['O projeto ' + p.disciplina + ' tem ' + prjCompat(p) + ' compatibilização(ões) aberta(s). Resolva as pendências antes de movê-lo para ' + sit + '.']); return; }
        var antes = p.situacao; p.situacao = sit; prjRedesenhar();
        req('POST', eu(S.id, '/itens/projetos'), {id: id, situacao: sit}).then(null, function (xhr) { p.situacao = antes; prjRedesenhar(); erro(xhr); });
    }
    $(document).on('click', '[data-prjmv]', function () {
        var pr = String($(this).data('prjmv')).split(':'), p = sel1(S.d.projetos, pr[0]); if (!p) return;
        var i = $.inArray(p.situacao, C.situacoesProjeto) + parseInt(pr[1], 10);
        if (i >= 0 && i < C.situacoesProjeto.length) prjMover(pr[0], C.situacoesProjeto[i]);
    });
    /* quadro de licenças (mesmo comportamento do quadro de projetos) */
    function licRedesenhar() {
        var sl = $('#empLicConteudo .emp-kb').scrollLeft();
        $('#empLicKpi').html(licKpis()); $('#empLicConteudo').html(licConteudo());
        $('#empLicConteudo .emp-kb').scrollLeft(sl);
    }
    function licMover(id, sit) {
        var l = sel1(S.d.licencas, id);
        if (!l || l.situacao === sit || !can('projetar') || $.inArray(sit, C.situacoesLicenca) < 0) return;
        var antes = l.situacao; l.situacao = sit; licRedesenhar();
        req('POST', eu(S.id, '/itens/licencas'), {id: id, situacao: sit}).then(null, function (xhr) { l.situacao = antes; licRedesenhar(); erro(xhr); });
    }
    $(document).on('click', '[data-licmv]', function () {
        var pr = String($(this).data('licmv')).split(':'), l = sel1(S.d.licencas, pr[0]); if (!l) return;
        var i = $.inArray(l.situacao, C.situacoesLicenca) + parseInt(pr[1], 10);
        if (i >= 0 && i < C.situacoesLicenca.length) licMover(pr[0], C.situacoesLicenca[i]);
    });
    $(document).on('click', '[data-licf]', function () { S.licF = $(this).data('licf'); $('#empLicConteudo').html(licConteudo()); });
    $(document).on('click', '[data-licview]', function () {
        S.licView = $(this).data('licview'); try { localStorage.setItem('empLicView', S.licView); } catch (e) {}
        $('[data-licview]').removeClass('on').filter('[data-licview="' + S.licView + '"]').addClass('on'); $('#empLicConteudo').html(licConteudo());
    });
    $(document).on('click', '[data-prjf]', function () { S.prjF = $(this).data('prjf'); $('#empPrjConteudo').html(prjConteudo()); });
    $(document).on('click', '[data-prjview]', function () {
        S.prjView = $(this).data('prjview'); try { localStorage.setItem('empPrjView', S.prjView); } catch (e) {}
        $('[data-prjview]').removeClass('on').filter('[data-prjview="' + S.prjView + '"]').addClass('on'); $('#empPrjConteudo').html(prjConteudo());
    });
    $(document).on('dragstart', '.emp-kb-card', function (e) {
        var oe = e.originalEvent; oe.dataTransfer.setData('text/plain', String($(this).data('pid'))); oe.dataTransfer.effectAllowed = 'move'; $(this).addClass('arrastando');
    });
    $(document).on('dragend', '.emp-kb-card', function () { $(this).removeClass('arrastando'); $('.emp-kb-col').removeClass('alvo'); });
    $(document).on('dragover', '.emp-kb-col', function (e) { e.preventDefault(); e.originalEvent.dataTransfer.dropEffect = 'move'; $(this).addClass('alvo'); });
    $(document).on('dragleave', '.emp-kb-col', function (e) { if (!$(e.relatedTarget).closest(this).length) $(this).removeClass('alvo'); });
    $(document).on('drop', '.emp-kb-col', function (e) {
        e.preventDefault(); $('.emp-kb-col').removeClass('alvo');
        var id = e.originalEvent.dataTransfer.getData('text/plain'), sit = String($(this).attr('data-sit'));
        if (id) { if ($(this).closest('.emp-kb').attr('data-ent') === 'lic') licMover(id, sit); else prjMover(id, sit); }
    });
    $(document).on('click', '[data-verlista]', function () {
        var p = sel1(S.d.projetos, $(this).data('verlista'));
        modal('Versões • ' + p.disciplina, tabela(['Versão', 'Revisão', 'Entrega', 'Arquivo', 'Enviado por', 'Justificativa'], $.map(p.versoes, function (v) {
            return '<tr><td><b>V' + v.versao + '</b></td><td>' + esc(v.revisao || '—') + '</td><td class="tz-nw">' + fmtData(v.entrega_data) + '</td><td>' + (v.caminho ? '<a href="' + eu(S.id, '/arquivo/versao/' + v.id) + '" target="_blank" rel="noopener">' + esc(v.nome_arquivo) + '</a>' : 'Sem arquivo') + '</td><td>' + esc(v.usuario || '') + '<br><small class="tz-sub">' + fmtDH(v.created_at) + '</small></td><td>' + esc(v.justificativa || v.descricao || '—') + '</td></tr>';
        })), {botoes: [{t: 'Fechar', fn: function (m) { m.close(); }}]});
    });

    /* licencas */
    $(document).on('click', '[data-licdoc]', function () {
        var lid = $(this).data('licdoc');
        formModal('Anexar documento à licença', [{n: 'tipo', l: 'Tipo do documento', c: 'full', max: 60, ph: 'Ex.: Protocolo, parecer, alvará'}, {n: 'arquivo', l: 'Arquivo', c: 'full', t: 'file'}], {}, function (d, m) {
            var f = m.$el.find('[name=arquivo]')[0].files[0];
            if (!f) { erro(['Selecione o arquivo a anexar.']); return null; }
            var fd = new FormData(); fd.append('arquivo', f); fd.append('tipo', d.tipo);
            return req('POST', eu(S.id, '/licencas/' + lid + '/documentos'), null, fd);
        }, {sm: true, ok: 'Enviar', ent: '-'});
    });

    /* viabilidade */
    $(document).on('click', '#empViabNova', function () { agir(req('POST', eu(S.id, '/viabilidade'))); });
    $(document).on('click', '#empViabEditar', function () {
        var v = sel1(S.d.viabilidades, $(this).data('id')), ativo = S.d.origem && S.d.origem.ativo;
        formModal('Viabilidade consolidada • V' + v.versao, [
            {sep: 'Receita'}, {n: 'vgv', l: 'VGV projetado (R$)', c: 'mid', t: 'money'},
            {sep: 'Custos'}, {n: 'custo_terreno', l: ativo ? 'Terreno e aquisição (herdado)' : 'Terreno e aquisição (R$)', c: 'mid', t: 'money', ro: !!ativo}, {n: 'custo_construcao', l: 'Construção (R$)', c: 'mid', t: 'money'},
            {n: 'custo_projetos', l: 'Projetos (R$)', c: 'mid', t: 'money'}, {n: 'custo_licencas', l: 'Licenças (R$)', c: 'mid', t: 'money'},
            {n: 'custo_comercial', l: 'Despesas comerciais (R$)', c: 'mid', t: 'money'}, {n: 'tributos', l: 'Tributos (R$)', c: 'mid', t: 'money'}, {n: 'custo_financeiro', l: 'Custo financeiro (R$)', c: 'mid', t: 'money'},
            {sep: 'Premissas'}, {n: 'prazo_meses', l: 'Prazo da obra (meses)', c: 'mid', t: 'num'}, {n: 'vendas_mes', l: 'Vendas (un./mês)', c: 'mid', t: 'money'}, {n: 'premissas', l: 'Premissas e observações', c: 'full', t: 'textarea', rows: 3, max: 3000}
        ], v, function (d) { return req('POST', eu(S.id, '/viabilidade/' + v.id), d); }, {aviso: 'Margem, TIR e os cenários conservador, provável e otimista são recalculados ao salvar.'});
    });
    $(document).on('click', '#empViabCongelar', function () {
        var id = $(this).data('id');
        confirmar('Congelar versão', 'Após congelar, esta versão não pode mais ser alterada (só uma nova versão). Ela poderá ser enviada para aprovação final.', 'Congelar').then(function (s) { if (s) agir(req('POST', eu(S.id, '/viabilidade/' + id + '/congelar'))); });
    });

    $(document).on('click', '#empCompraRetificar', function () {
        var c = S.d.origem && S.d.origem.viabilidade_compra;
        if (!c) return;
        formModal('Corrigir terreno da viabilidade da compra (V' + c.versao + ')', [
            {n: 'custo_terreno', l: 'Terreno + despesas (R$)', c: 'full', t: 'money'},
            {n: 'justificativa', l: 'Justificativa (fica na auditoria)', c: 'full', t: 'textarea', rows: 3, max: 500}
        ], {custo_terreno: c.custo_terreno}, function (d) {
            if (!d.justificativa || d.justificativa.trim().length < 10) { erro(['Informe a justificativa (mínimo de 10 caracteres).']); return null; }
            return req('POST', eu(S.id, '/viabilidade-compra/retificar'), d);
        }, {aviso: 'Altera o custo do terreno na versão congelada da compra (base de comparação). Custo total, margem e TIR da compra são recalculados.'});
    });
    $(document).on('click', '#empViabReabrir', function () {
        var id = $(this).data('id');
        pedirTexto('Reabrir versão da viabilidade', 'Justificativa da reabertura (fica na auditoria)', 10).then(function (j) {
            if (j) { agir(req('POST', eu(S.id, '/viabilidade/' + id + '/reabrir'), {justificativa: j})); }
        });
    });

    /* liberacao e aprovacao final */
    $(document).on('click', '#empBloqueadores', function () {
        var ativos = {};
        $.each(S.d.pendencias, function (i, p) { ativos[p.chave] = p.bloqueador ? 1 : 0; });
        var campos = $.map(C.bloqueadores, function (rot, k) { return {n: 'b_' + k, l: rot, c: 'full', t: 'check', txt: 'Bloqueia a liberação'}; }).concat([{n: 'justificativa', l: 'Justificativa (obrigatória ao desativar um bloqueador)', c: 'full', t: 'textarea', rows: 3}]);
        var vals = {}; $.each(ativos, function (k, v) { vals['b_' + k] = v; });
        formModal('Bloqueadores da liberação', campos, vals, function (d) {
            var lista = []; $.each(C.bloqueadores, function (k) { if (d['b_' + k]) lista.push(k); });
            return req('POST', eu(S.id, '/bloqueadores'), {ativos: lista, justificativa: d.justificativa});
        }, {sm: true, aviso: 'Marque o que deve impedir a liberação deste empreendimento. As alterações ficam na auditoria.'});
    });
    $(document).on('click', '#empSolicitar', function () {
        var cong = $.grep(S.d.viabilidades, function (v) { return v.congelada == 1; });
        if (!cong.length) { erro(['Congele uma versão da viabilidade consolidada antes de solicitar a aprovação final.']); return; }
        var pend = $.grep(S.d.pendencias, function (p) { return p.bloqueador && !p.ok; }).length;
        formModal('Solicitar aprovação final', [{n: 'viabilidade_id', l: 'Versão da viabilidade', c: 'mid', t: 'select', o: $.map(cong, function (v) { return {id: v.id, nome: 'V' + v.versao + ' • margem ' + dec(v.margem) + '% • TIR ' + (v.tir_anual === null ? '—' : dec(v.tir_anual) + '%')}; }), vazio: false},
            {n: 'alcada', l: 'Alçada final', c: 'mid', max: 40, v: 'Diretoria'}, {n: 'data_alvo', l: 'Data alvo', c: 'mid', t: 'date'}, {n: 'observacoes', l: 'Observações e condições aceitas', c: 'full', t: 'textarea', rows: 4}], {},
            function (d) { return req('POST', eu(S.id, '/aprovacao'), d); }, {ok: 'Enviar para aprovação', aviso: pend ? 'Existem ' + pend + ' bloqueador(es) em aberto. A solicitação registra a situação atual para auditoria, mas as liberações dependentes só ficam disponíveis após resolvê-los.' : 'Sem bloqueadores em aberto.'});
    });
    $(document).on('click', '#empDecidir', function () {
        var lim = S.d.limite_alcada, ap = S.d.aprovacao;
        formModal('Decisão da aprovação final', [{n: 'decisao', l: 'Decisão', c: 'mid', t: 'select', o: [{id: 'APROVAR', nome: 'Aprovar liberação'}, {id: 'RETORNAR', nome: 'Retornar para ajustes'}, {id: 'RECUSAR', nome: 'Recusar'}], vazio: false},
            {n: 'justificativa', l: 'Justificativa (obrigatória para retorno, recusa ou aprovação com alerta)', c: 'full', t: 'textarea', rows: 3}, {n: 'condicoes', l: 'Condições da aprovação (uma por linha; só para Aprovar)', c: 'full', t: 'textarea', rows: 3}], {decisao: 'APROVAR'},
            function (d) { return req('POST', eu(S.id, '/aprovacao/decidir'), d); }, {ok: 'Confirmar decisão', aviso: 'Custo total: <b>' + brl(ap.valor_custo) + '</b>. Sua alçada: ' + (lim === null || lim === undefined ? 'sem limite' : brl(lim)) + '. Margem ou TIR abaixo do mínimo, ou cenário conservador abaixo da margem mínima, exigem justificativa.'});
    });
    $(document).on('click', '[data-cond]', function () {
        var cid = $(this).data('cond');
        pedirTexto('Atender condição', 'Evidência do atendimento', 3).then(function (t) { if (t) agir(req('POST', eu(S.id, '/aprovacao/condicao/' + cid), {evidencia: t})); });
    });
    $(document).on('click', '#empLiberar', function () {
        confirmar('Liberar empreendimento', 'Libera Orçamento e Planejamento, Comercial, Engenharia e Financeiro do empreendimento. Após a liberação, a estruturação não aceita mais alterações.', 'Liberar').then(function (s) { if (s) agir(req('POST', eu(S.id, '/liberar'))); });
    });

    /* ------------------------------------------------------------------ permissoes (administracao) */
    var PERM_GRUPOS = [
        {t: 'Consulta', i: 'fa-folder-open', a: ['visualizar']},
        {t: 'Estruturação', i: 'fa-drafting-compass', a: ['estruturar', 'projetar', 'viabilizar']},
        {t: 'Decisão e liberação', i: 'fa-gavel', a: ['liberar', 'aprovar', 'excluir']}
    ];
    var PERM_PERFIS = {
        'Consulta': ['visualizar'],
        'Engenharia': ['visualizar', 'estruturar', 'projetar'],
        'Financeiro': ['visualizar', 'viabilizar'],
        'Diretoria': ['visualizar', 'aprovar'],
        'Gestor': ['visualizar', 'estruturar', 'projetar', 'viabilizar', 'liberar']
    };
    var PERM = {usuarios: [], resumo: {}, acoes: {}, uid: '', sujo: false};
    function permMoeda(v) { var n = parseFloat(String(v).replace(/\./g, '').replace(',', '.')); return isNaN(n) ? '' : n.toLocaleString('pt-BR', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function permSujo(s) { PERM.sujo = s; $('#tzPermSujo').toggleClass('tz-hide', !s); }
    function permLista() {
        var q = ($('#tzPermBusca').val() || '').toLowerCase();
        var h = $.map(PERM.usuarios, function (u) {
            if (q && u.name.toLowerCase().indexOf(q) < 0) { return null; }
            var r = PERM.resumo[u.id], n = r ? r.n : 0;
            return '<div class="tz-pu' + (String(u.id) === String(PERM.uid) ? ' on' : '') + '" data-id="' + u.id + '"><span class="av">' + esc(u.name.substr(0, 1).toUpperCase()) + '</span>' +
                '<span class="nm">' + esc(u.name) + '<small>' + (n ? n + ' ação(ões)' + (r.lim !== null && r.lim !== undefined ? ' · alçada R$ ' + permMoeda(r.lim) : '') : 'sem permissões') + '</small></span>' +
                '<span class="tz-badge ' + (n ? 'green' : '') + '">' + n + '</span></div>';
        }).join('');
        $('#tzPermLista').html(h || '<div class="tz-sub" style="padding:14px">Nenhum usuário encontrado.</div>');
    }
    function permEditor(atual, lim) {
        var u = $.grep(PERM.usuarios, function (x) { return String(x.id) === String(PERM.uid); })[0];
        if (!u) { return '<div class="tz-pvazio"><i class="fas fa-user-lock"></i><p>Selecione um usuário ao lado para definir o que ele pode fazer em Estruturação do Empreendimento.</p></div>'; }
        var h = '<div class="tz-phead"><div><h3>' + esc(u.name) + '</h3><span class="tz-sub">Permissões nesta empresa</span></div><span id="tzPermSujo" class="tz-badge orange tz-hide">Alterações não salvas</span></div>' +
            '<div class="tz-pperfis"><span class="tz-sub">Perfis rápidos:</span>' + $.map(PERM_PERFIS, function (v, k) { return '<button type="button" class="tz-chip" data-perfil="' + esc(k) + '">' + esc(k) + '</button>'; }).join('') +
            '<button type="button" class="tz-chip" data-perfil="__todas">Marcar todas</button><button type="button" class="tz-chip" data-perfil="__nenhuma">Limpar</button></div>';
        $.each(PERM_GRUPOS, function (i, g) {
            h += '<div class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas ' + g.i + '"></i> ' + esc(g.t) + '</span><a href="#" class="tz-pgall">alternar grupo</a></div><div class="tz-perm">' +
                $.map(g.a, function (k) { return PERM.acoes[k] ? '<label><input type="checkbox" class="tz-pa" value="' + k + '"' + (atual[k] ? ' checked' : '') + '> ' + esc(PERM.acoes[k]) + '</label>' : ''; }).join('') + '</div></div>';
        });
        h += '<div id="tzPermAlcada" class="tz-pgrupo"><div class="tz-pgt"><span><i class="fas fa-coins"></i> Alçada de aprovação</span></div>' +
            '<div class="tz-fg"><div class="tz-f mid"><label>Custo total máximo que pode aprovar (R$)</label><input class="tz-in" id="tzPermLim" value="' + esc(lim) + '" placeholder="Em branco = sem limite" inputmode="decimal"></div></div>' +
            '<div class="tz-sub" style="margin-top:6px">Empreendimentos com custo total acima desse valor precisam ser decididos por outro usuário.</div></div>' +
            '<div style="margin-top:16px;display:flex;gap:8px;align-items:center"><button type="button" class="tz-btn primary" id="tzPermSalvar"><i class="fas fa-save"></i> Salvar permissões</button><button type="button" class="tz-btn" id="tzPermDesfazer">Descartar alterações</button></div>';
        return h;
    }
    function permAtualizar() { $('#tzPermAlcada').toggleClass('tz-hide', !$('.tz-pa[value="aprovar"]').is(':checked')); }
    function carregarPermissoes(uid) {
        req('GET', C.base + '/permissoes/dados', {usuario_id: uid || ''}).then(function (r) {
            PERM.usuarios = r.usuarios; PERM.resumo = r.resumo || {}; PERM.acoes = r.acoes; PERM.uid = uid || '';
            var atual = {}, lim = '';
            $.each(r.atuais, function (i, a) { atual[a.acao] = true; if (a.acao === 'aprovar' && a.valor_limite !== null) { lim = permMoeda(a.valor_limite); } });
            $('#empPermCorpo').html('<div class="tz-pm"><div class="tz-pml"><input class="tz-in" id="tzPermBusca" placeholder="Buscar usuário"><div id="tzPermLista"></div></div><div class="tz-pme" id="tzPermEd">' + permEditor(atual, lim) + '</div></div>');
            permLista(); permAtualizar(); permSujo(false);
        }, erro);
    }
    function permTrocar(uid) {
        if (!PERM.sujo) { carregarPermissoes(uid); return; }
        confirmar('Descartar alterações?', 'Há alterações não salvas para este usuário.', 'Descartar').then(function (sim) { if (sim) { carregarPermissoes(uid); } });
    }
    $(document).on('click', '.tz-pu', function () { permTrocar($(this).data('id')); });
    $(document).on('input', '#tzPermBusca', permLista);
    $(document).on('change', '.tz-pa', function () { permSujo(true); permAtualizar(); });
    $(document).on('input', '#tzPermLim', function () { permSujo(true); });
    $(document).on('blur', '#tzPermLim', function () { this.value = permMoeda(this.value); });
    $(document).on('click', '.tz-pgall', function (e) {
        e.preventDefault();
        var cks = $(this).closest('.tz-pgrupo').find('.tz-pa'), todos = cks.length === cks.filter(':checked').length;
        cks.prop('checked', !todos); permSujo(true); permAtualizar();
    });
    $(document).on('click', '[data-perfil]', function () {
        var p = $(this).data('perfil'), lista = p === '__todas' ? Object.keys(PERM.acoes) : (p === '__nenhuma' ? [] : PERM_PERFIS[p]);
        $('.tz-pa').each(function () { $(this).prop('checked', lista.indexOf(this.value) >= 0); });
        permSujo(true); permAtualizar();
    });
    $(document).on('click', '#tzPermDesfazer', function () { carregarPermissoes(PERM.uid); });
    $(document).on('click', '#tzPermSalvar', function () {
        var uid = PERM.uid, acoes = $('.tz-pa:checked').map(function () { return this.value; }).get();
        var lim = acoes.indexOf('aprovar') >= 0 ? $('#tzPermLim').val() : '';
        var $b = $(this).prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Salvando...');
        req('POST', C.base + '/permissoes', {usuario_id: uid, acoes: acoes, valor_limite: lim}).then(function (r) {
            carregarPermissoes(uid);
            ok((r && r.message) || 'Permissões salvas.');
        }, function (xhr) { $b.prop('disabled', false).html('<i class="fas fa-save"></i> Salvar permissões'); erro(xhr); });
    });

    if (C.abrirPermissoes) { carregarPermissoes(''); }
    else if (C.abrirId) { abrir(C.abrirId); }
})(jQuery);
