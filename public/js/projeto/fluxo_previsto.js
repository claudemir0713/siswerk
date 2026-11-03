/* Fluxo de Caixa Previsto (referencia visual: previa V5). */
(function ($, FV) {
    'use strict';

    var $raiz = $('#fv-fluxo');
    if (!$raiz.length) return;

    var urls = {dados: $raiz.data('dados'), detalhe: $raiz.data('detalhe'), opcoes: $raiz.data('opcoes'), exportar: $raiz.data('exportar')};
    var esc = FV.esc, brl = FV.brl, curto = FV.curto;
    var empresas = $raiz.data('empresas') || [];
    var contas = $raiz.data('contas') || [];
    var obras = $raiz.data('obras') || [];
    var atual = String($raiz.data('atual') || 'todas');
    var selEmpresas = {}, selContas = {}, selObras = {};
    var prov = true, reqDados = 0, reqDet = 0, detEstado = null, timerBusca = null;
    // quebra temporal: ano > mes > dia (o servidor devolve o estado valido e o JS se sincroniza com ele)
    var nivel = 'mes', ano = '', mesSel = '';
    // estado visual preservado entre recargas
    var recolhido = {in: false, out: false}, aberto = {}, bancosAbertos = true;
    var PROV = {prev_receber: true, prev_pagar: true};
    var IN = ['atraso_receber', 'receber', 'prev_receber'], OUT = ['atraso_pagar', 'pagar', 'prev_pagar', 'pedidos'];

    /* ---------- multi-selecao (empresas e bancos/contas) ---------- */
    function itensEmpresas() {
        return empresas.map(function (e) { return {valor: e.base, rotulo: e.nome}; });
    }

    function itensContas() {
        var varias = lista(selEmpresas).length > 1;
        return contas.map(function (c) { return {valor: c.valor, rotulo: c.nome, tipo: c.tipo, sub: varias ? c.empresa : ''}; });
    }

    function linhaItem(i, sel) {
        var pill = i.tipo ? '<span class="typepill ' + (i.tipo === 'APLICACAO' ? 'aplicacao">APLICAÇÃO' : 'corrente">CONTA') + '</span>' : '';
        return '<label class="mi" title="' + esc(i.rotulo + (i.sub ? ' · ' + i.sub : '')) + '"><input type="checkbox" value="' + esc(i.valor) + '"' + (sel[i.valor] ? ' checked' : '') + '>' +
            '<span class="mt">' + esc(i.rotulo) + (i.sub ? '<small>' + esc(i.sub) + '</small>' : '') + '</span>' + pill + '</label>';
    }

    /** Menu: cabecalho fixo (busca + selecionar todas) e lista; itens com `tipo` saem em grupos (contas correntes x aplicacoes). */
    function montarMulti($m, itens, sel, nomeTodos, nomeUnidade) {
        var lista = '';
        if (itens.some(function (i) { return i.tipo; })) {
            [['CONTA', 'Contas correntes'], ['APLICACAO', 'Aplicações financeiras']].forEach(function (g) {
                var grupo = itens.filter(function (i) { return i.tipo === g[0]; });
                if (!grupo.length) return;
                lista += '<div class="mg" data-tipo="' + g[0] + '"><label class="multiGrupo"><input type="checkbox" class="multiGrp" data-tipo="' + g[0] + '"><span>' + g[1] + '</span><em>' + grupo.length + '</em></label>' +
                    grupo.map(function (i) { return linhaItem(i, sel); }).join('') + '</div>';
            });
        } else {
            lista = itens.map(function (i) { return linhaItem(i, sel); }).join('');
        }
        $m.find('.multiMenu').html(
            '<div class="mm-head"><input type="search" class="multiSearch" placeholder="Buscar..." autocomplete="off"' + (itens.length > 7 ? '' : ' style="display:none"') + '>' +
            '<label class="multiTodas"><input type="checkbox" class="multiAll"><span>Selecionar todas</span><em class="mm-cont"></em></label></div>' +
            '<div class="mm-list">' + (lista || '<div class="fv-vazio">Nenhum item.</div>') + '<div class="mm-nada fv-vazio" style="display:none">Nada encontrado.</div></div>');
        rotuloMulti($m, itens, sel, nomeTodos, nomeUnidade);
    }

    function rotuloMulti($m, itens, sel, nomeTodos, nomeUnidade) {
        var marcados = itens.filter(function (i) { return sel[i.valor]; }), n = marcados.length;
        var txt = n === itens.length ? nomeTodos : (n === 1 ? marcados[0].rotulo : n + ' ' + nomeUnidade);
        $m.find('.multiBtn').html('<span class="mb-txt">' + esc(txt) + '</span><span class="mb-count">' + n + '/' + itens.length + '</span><i class="mb-seta"></i>');
        $m.find('.mm-cont').text(n + ' de ' + itens.length);
        $m.find('.multiAll').prop('checked', n === itens.length && n > 0).prop('indeterminate', n > 0 && n < itens.length);
        ['CONTA', 'APLICACAO'].forEach(function (tp) {
            var g = itens.filter(function (i) { return i.tipo === tp; }), m = g.filter(function (i) { return sel[i.valor]; }).length;
            $m.find('.multiGrp[data-tipo="' + tp + '"]').prop('checked', m === g.length && m > 0).prop('indeterminate', m > 0 && m < g.length);
        });
    }

    function itensObras() {
        var varias = lista(selEmpresas).length > 1;
        return obras.map(function (o) { return {valor: o.valor, rotulo: o.nome, sub: varias ? o.empresa : ''}; });
    }

    function todos(itens) {
        var s = {};
        itens.forEach(function (i) { s[i.valor] = true; });
        return s;
    }

    function lista(sel) { return Object.keys(sel).filter(function (k) { return sel[k]; }); }

    function filtros() {
        var ie = itensEmpresas(), ic = itensContas(), le = lista(selEmpresas), lc = lista(selContas), io = itensObras(), lo = lista(selObras);
        return {
            empresa: le.length === ie.length ? 'todas' : le.join(','),
            contas: lc.length === ic.length ? '' : (lc.length ? lc.join(',') : '-'),
            obras: lo.length === io.length ? '' : (lo.length ? lo.join(',') : '-'),
            periodo: $('#periodo').val(), prov: prov ? 1 : 0,
            nivel: nivel, ano: ano, mes: mesSel
        };
    }

    /* ---------- tabela (hierarquia da previa: nivel 1 grupo, 2 grupos financeiros, 3 contas) ---------- */
    function celula(v, cls, ym, sinal) {
        return v ? '<td class="num ' + cls + '" data-ym="' + ym + '">' + brl(v * sinal) + '</td>' : '<td data-ym="' + ym + '">-</td>';
    }

    function linhaNivel2(d, k, grupo) {
        var cls = grupo === 'in' ? 'blue' : 'neg', sinal = grupo === 'in' ? 1 : -1, filhos = (d.filhos && d.filhos[k]) || [];
        var pai = k, temFilhos = filhos.length > 0;
        var h = '<tr class="click ' + (grupo === 'in' ? 'inrow' : 'outrow') + (temFilhos ? ' account-parent' : '') + (PROV[k] ? ' prov' : '') + '" data-linha="' + k + '"' + (temFilhos ? ' data-child="' + pai + '"' : '') + '><td>' +
            (temFilhos ? '<span class="drill">' + (aberto[pai] ? '⌄' : '›') + '</span> ' + esc(d.rotulos[k]) : '<span class="level-parent"></span>◉ ' + esc(d.rotulos[k])) + '</td>' +
            d.meses.map(function (m) { return celula(d.linhas[k][m.ym], cls, m.ym, sinal); }).join('') + '</tr>';
        if (temFilhos) {
            filhos.forEach(function (f) {
                h += '<tr class="child ' + pai + ' click" data-linha="' + k + '" data-filho="' + esc(f.nome) + '"><td><span class="level-guide"></span>' + esc(f.nome) + '</td>' +
                    d.meses.map(function (m) { return celula(f.meses[m.ym], cls, m.ym, sinal); }).join('') + '</tr>';
            });
        }
        return h;
    }

    function pill(tipo) {
        return '<span class="typepill ' + (tipo === 'APLICACAO' ? 'aplicacao">APLICAÇÃO' : 'corrente">CONTA') + '</span>';
    }

    /** Saldo dos bancos: so no periodo corrente (coluna que contem hoje); "-" nos demais. Nao entra no saldo do periodo. */
    function linhasBancos(d) {
        var sel = d.contas.filter(function (c) { return c.sel; });
        var noMes = function (v, cls) {
            return d.meses.map(function (m) {
                return m.ym === d.hojeChave ? '<td class="num bank-value ' + (v < 0 ? 'neg' : '') + '"' + (cls ? ' style="color:' + cls + '"' : '') + '>' + brl(v) + '</td>' : '<td class="num">-</td>';
            }).join('');
        };
        var fora = d.hojeChave ? '' : ' (hoje fora desta visão)';
        var h = '<tr class="bank-balance-row bank-parent click"><td><span class="drill" id="bankDrill">' + (bancosAbertos ? '⌄' : '›') + '</span> SALDO DOS BANCOS <span style="display:block;font-size:10px;font-weight:500;color:#7a8598;padding-left:20px">Posição no período corrente' + fora + '</span></td>' + noMes(d.saldoInicial, '#6a4c93') + '</tr>';
        sel.forEach(function (c) {
            h += '<tr class="bank-child' + (bancosAbertos ? '' : ' hidden') + '" data-bank-row="' + esc(c.valor) + '"><td><span class="level-guide"></span>' + esc(c.nome) + ' ' + pill(c.tipo) + '</td>' +
                noMes(c.saldo, c.tipo === 'APLICACAO' ? '#6a4c93' : '#245f9d') + '</tr>';
        });
        return h;
    }

    function renderTabela(d) {
        $('#fv-thead').html('<tr><th>Movimento / Tipo</th>' + d.meses.map(function (m) {
            var s = d.acumulado[m.ym], v = Math.abs(s) >= 1e6 ? (s / 1e6).toFixed(2).replace('.', ',') + ' mi' : curto(s);
            return '<th data-key="' + esc(m.ym) + '" class="' + (m.atual ? 'current ' : '') + (m.drill ? 'period-click' : '') + '"' + (m.drill ? ' title="Clique para abrir ' + (m.drill === 'mes' ? 'os meses' : 'os dias') + '"' : '') + '>' + esc(m.label) + (m.atual ? ' <em class="hoje">HOJE</em>' : '') +
                '<br><span class="' + (s < 0 ? 'neg' : 'pos') + '">' + (nivel === 'ano' ? 'Saldo final ' : 'Saldo ') + v + '</span></th>';
        }).join('') + '</tr>');

        var h = '<tr class="groupin click group-toggle" data-group="in"><td>' + (recolhido.in ? '›' : '⌄') + ' ENTRADAS</td>' +
            d.meses.map(function (m) { return '<td class="num">' + brl(d.entradas[m.ym]) + '</td>'; }).join('') + '</tr>';
        IN.forEach(function (k) { h += linhaNivel2(d, k, 'in'); });
        h += '<tr class="groupout click group-toggle" data-group="out"><td>' + (recolhido.out ? '›' : '⌄') + ' SAÍDAS</td>' +
            d.meses.map(function (m) { return '<td class="num">' + brl(-d.saidas[m.ym]) + '</td>'; }).join('') + '</tr>';
        OUT.forEach(function (k) { h += linhaNivel2(d, k, 'out'); });
        h += linhasBancos(d);
        h += '<tr class="month"><td>SALDO DO PERÍODO</td>' + d.meses.map(function (m) {
            return '<td class="num ' + (d.saldoMes[m.ym] < 0 ? 'neg' : 'pos') + '">' + brl(d.saldoMes[m.ym]) + '</td>';
        }).join('') + '</tr>';
        h += '<tr class="acc"><td>SALDO ACUMULADO</td>' + d.meses.map(function (m) {
            return '<td class="num ' + (d.acumulado[m.ym] < 0 ? 'neg' : 'pos') + '">' + brl(d.acumulado[m.ym]) + '</td>';
        }).join('') + '</tr>';
        $('#flowbody').html(h);
        aplicarVisibilidade();
    }

    /** Linhas escondidas = grupo recolhido, provisao fora do cenario ou pai de nivel 3 fechado. */
    function aplicarVisibilidade() {
        $('#flowbody tr.inrow, #flowbody tr.outrow').each(function () {
            var $r = $(this), g = $r.hasClass('inrow') ? 'in' : 'out';
            $r.toggleClass('hidden', recolhido[g] || (!!PROV[$r.data('linha')] && !prov));
        });
        $('#flowbody tr.child').each(function () {
            var $r = $(this), k = $r.data('linha'), g = IN.indexOf(k) >= 0 ? 'in' : 'out';
            $r.toggleClass('hidden', recolhido[g] || !aberto[k] || (!!PROV[k] && !prov));
        });
    }

    function renderCards(d) {
        var c = d.cards;
        function card(cls, k, v) {
            return '<div class="card ' + cls + '"><div class="k">' + k + '</div><div class="v">' + esc(v) + '</div></div>';
        }
        $('#fv-cards').html(
            card('violet', 'SALDO DOS BANCOS', brl(d.saldoInicial)) + card('', 'CONTA CORRENTE', brl(d.saldoCorrente)) + card('violet', 'APLICAÇÕES', brl(d.saldoAplicacao)) +
            card('', 'CONTAS A RECEBER', brl(c.receber)) + card('red', 'CONTAS A PAGAR', brl(c.pagar)) + card('green', 'SALDO FINAL PROJETADO', brl(c.saldoFinal)));
    }

    /** Barra "Quebra": botoes ANO/MES/DIA, selects de ano e mes, voltar e trilha de navegacao (V7). */
    function renderTools(d) {
        nivel = d.nivel; ano = d.ano || ''; mesSel = d.mes;
        $('.tools [data-mode]').each(function () { $(this).toggleClass('active', $(this).data('mode') === nivel); });
        $('#year').html(d.anos.map(function (a) { return '<option value="' + a + '">' + a + '</option>'; }).join('')).val(ano || (nivel === 'dia' ? String(mesSel).slice(0, 4) : d.anos[0]));
        $('#month').html(d.opcoesMes.map(function (m) { return '<option value="' + m.ym + '">' + esc(m.label) + '</option>'; }).join('')).val(mesSel);
        var $b = $('#back');
        if (nivel === 'dia') $b.text('‹ Voltar ao mês').removeClass('hide');
        else if (nivel === 'mes' && ano) $b.text('‹ Voltar ao ano').removeClass('hide');
        else $b.addClass('hide');
        var info;
        if (nivel === 'ano') info = 'Visão anual • clique em um ano para abrir os meses';
        else if (nivel === 'mes') info = ano ? '<span class="crumb">' + esc(ano) + '</span> › clique em qualquer mês para abrir os dias' : 'Visão mensal • clique em qualquer mês para abrir os dias';
        else info = '<span class="crumb">' + esc(((d.opcoesMes.filter(function (m) { return m.ym === mesSel; })[0]) || {}).label || mesSel) + '</span> › visão diária • clique em um valor para detalhar';
        $('#info').html(info);
    }

    function sum(o) { return Object.keys(o).reduce(function (a, k) { return a + o[k]; }, 0); }

    /** Passo "redondo" (1, 2, 5 x 10^n) para o eixo Y. */
    function passo(r) {
        var p = Math.pow(10, Math.floor(Math.log(r) / Math.LN10)), f = r / p;
        return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 5 ? 5 : 10) * p;
    }

    /**
     * Grafico em SVG com tamanho real (sem distorcer o texto): eixo Y com valores, barras de entradas e saidas por mes,
     * linha + area do saldo projetado com marcadores e rotulos, e dica (tooltip) ao passar o mouse.
     */
    function renderGrafico(d) {
        ultimo = d;
        var $c = $('#fv-grafico'), W = Math.max(520, Math.floor($c.width() || 900)), H = 310, m = {l: 74, r: 22, t: 22, b: 36};
        var n = d.meses.length, ym = d.meses.map(function (x) { return x.ym; });
        var sal = ym.map(function (k) { return d.acumulado[k]; }), ent = ym.map(function (k) { return d.entradas[k]; }), sai = ym.map(function (k) { return d.saidas[k]; });
        var vmin = Math.min.apply(null, sal.concat(ent, sai, [0])), vmax = Math.max.apply(null, sal.concat(ent, sai, [0]));
        if (vmax === vmin) vmax = vmin + 1;
        var st = passo((vmax - vmin) / 5), ini = Math.floor(vmin / st) * st, fim = Math.ceil(vmax / st) * st;
        var ph = H - m.t - m.b, band = (W - m.l - m.r) / n;
        var y = function (v) { return m.t + (fim - v) / (fim - ini) * ph; };
        var x = function (i) { return m.l + band * (i + 0.5); };
        var bw = Math.max(6, Math.min(24, band * 0.22)), y0 = y(0);

        var s = '<svg class="fvchart" width="' + W + '" height="' + H + '" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="Evolução do caixa projetado">' +
            '<defs><linearGradient id="fvArea" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#2f7f7b" stop-opacity=".28"/><stop offset="100%" stop-color="#2f7f7b" stop-opacity=".02"/></linearGradient></defs>';
        for (var v = ini; v <= fim + st / 2; v += st) {
            var zero = Math.abs(v) < st / 2;
            s += '<line x1="' + m.l + '" y1="' + y(v).toFixed(1) + '" x2="' + (W - m.r) + '" y2="' + y(v).toFixed(1) + '" stroke="' + (zero ? '#b9c0cc' : '#e9edf3') + '" stroke-width="1"' + (zero ? '' : ' stroke-dasharray="3 4"') + '/>' +
                '<text x="' + (m.l - 10) + '" y="' + (y(v) + 4).toFixed(1) + '" text-anchor="end" font-size="11" fill="#6c788a">' + (zero ? '0' : curto(v)) + '</text>';
        }
        // entradas (azul) e saidas (vermelho) tambem em linha, com marcadores
        var pontos = function (serie) { return serie.map(function (vv, i) { return x(i).toFixed(1) + ',' + y(vv).toFixed(1); }).join(' '); };
        var serieLinha = function (serie, cor) {
            return '<polyline points="' + pontos(serie) + '" fill="none" stroke="' + cor + '" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>' +
                serie.map(function (vv, i) { return '<circle cx="' + x(i).toFixed(1) + '" cy="' + y(vv).toFixed(1) + '" r="3.5" fill="#fff" stroke="' + cor + '" stroke-width="2"/>'; }).join('');
        };
        // saldo projetado: area + linha + marcadores
        var linha = sal.map(function (vv, i) { return x(i).toFixed(1) + ',' + y(vv).toFixed(1); }).join(' ');
        s += '<polygon points="' + x(0).toFixed(1) + ',' + y0.toFixed(1) + ' ' + linha + ' ' + x(n - 1).toFixed(1) + ',' + y0.toFixed(1) + '" fill="url(#fvArea)"/>' +
            '<polyline points="' + linha + '" fill="none" stroke="#2f7f7b" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>';
        s += serieLinha(ent, '#3a6ea5') + serieLinha(sai, '#eb5757');
        sal.forEach(function (vv, i) {
            s += '<circle cx="' + x(i).toFixed(1) + '" cy="' + y(vv).toFixed(1) + '" r="4.5" fill="#fff" stroke="#2f7f7b" stroke-width="2.5"/>';
            if (n <= 12) s += '<text x="' + x(i).toFixed(1) + '" y="' + (y(vv) - 11).toFixed(1) + '" text-anchor="middle" font-size="10.5" font-weight="800" fill="#1f5f5c" paint-order="stroke" stroke="#fff" stroke-width="3">' + curto(vv) + '</text>';
        });
        var passoX = Math.ceil(n / 14);
        d.meses.forEach(function (mm, i) {
            s += ((i % passoX === 0 || i === n - 1) ? '<text x="' + x(i).toFixed(1) + '" y="' + (H - 12) + '" text-anchor="middle" font-size="11.5" fill="' + (mm.atual ? '#a27d00' : '#6c788a') + '"' + (mm.atual ? ' font-weight="800"' : '') + '>' + esc(mm.label) + '</text>' : '') +
                '<rect class="fv-hit" data-i="' + i + '" x="' + (m.l + band * i).toFixed(1) + '" y="' + m.t + '" width="' + band.toFixed(1) + '" height="' + ph + '" fill="transparent"/>';
        });
        s += '<line id="fvGuia" x1="0" y1="' + m.t + '" x2="0" y2="' + (m.t + ph) + '" stroke="#2f7f7b" stroke-opacity=".35" stroke-dasharray="4 4" style="display:none"/></svg><div class="fv-dica" style="display:none"></div>';
        $c.html(s);

        var $dica = $c.find('.fv-dica'), $guia = $c.find('#fvGuia');
        $c.find('.fv-hit').on('mousemove mouseenter', function (ev) {
            var i = +$(this).data('i'), mm = d.meses[i], k = ym[i];
            $guia.attr({x1: x(i), x2: x(i)}).show();
            $dica.html('<b>' + esc(mm.label) + '</b><div><i style="background:#2f7f7b"></i>Saldo projetado <strong>' + brl(sal[i]) + '</strong></div>' +
                '<div><i style="background:#3a6ea5"></i>Entradas <strong>' + brl(ent[i]) + '</strong></div><div><i style="background:#eb5757"></i>Saídas <strong>' + brl(-sai[i]) + '</strong></div>' +
                '<div class="fv-dica-mes">Saldo do mês <strong class="' + (d.saldoMes[k] < 0 ? 'neg' : 'pos') + '">' + brl(d.saldoMes[k]) + '</strong></div>').show();
            var off = $c.offset(), left = ev.pageX - off.left + 16;
            if (left + $dica.outerWidth() > $c.width()) left = ev.pageX - off.left - $dica.outerWidth() - 16;
            $dica.css({left: Math.max(0, left), top: Math.max(0, ev.pageY - off.top - 20)});
        }).on('mouseleave', function () { $dica.hide(); $guia.hide(); });
    }

    var ultimo = null, timerResize = null;
    $(window).on('resize', function () {
        clearTimeout(timerResize);
        timerResize = setTimeout(function () { if (ultimo) renderGrafico(ultimo); }, 150);
    });

    function render(d) {
        $('#fv-avisos').html((d.avisos || []).map(function (a) { return '<div class="fv-aviso">' + esc(a) + '</div>'; }).join(''));
        renderTools(d); renderCards(d); renderGrafico(d); renderTabela(d);
    }

    function carregar() {
        var n = ++reqDados;
        $raiz.addClass('fv-carregando');
        FV.post(urls.dados, filtros()).done(function (d) {
            if (n === reqDados) render(d);
        }).fail(function (xhr) {
            if (n === reqDados) FV.erro(FV.msgErro(xhr));
        }).always(function () {
            if (n === reqDados) $raiz.removeClass('fv-carregando');
        });
    }

    /* ---------- detalhamento lateral ---------- */
    function parametrosDetalhe() {
        var e = detEstado;
        return $.extend(filtros(), {linha: e.linha || '', ym: e.ym || '', filho: e.filho || '', q: $('#search').val()});
    }

    function consultaDetalhe() {
        var n = ++reqDet;
        FV.post(urls.detalhe, parametrosDetalhe()).done(function (d) {
            if (n !== reqDet) return;
            $('#dt tbody').html(d.linhas.length ? d.linhas.map(function (l) {
                return '<tr><td>' + FV.data(l.dt) + '</td><td>' + esc(l.empresa) + '</td><td>' + esc(l.conta) + '</td><td>' + esc(l.pessoa) + '</td><td>' + esc(l.doc) + '</td><td>' + esc(l.tipo) +
                    '</td><td class="num ' + (l.valor < 0 ? 'neg' : 'blue') + '">' + FV.brl2(l.valor) + '</td></tr>';
            }).join('') : '<tr><td colspan="7">Nenhum lançamento encontrado.</td></tr>');
            $('#dt tfoot').html('<tr><td colspan="6"><b>Total (' + d.n.toLocaleString('pt-BR') + ' lançamentos)</b></td><td class="num ' + (d.total < 0 ? 'neg' : 'pos') + '">' + FV.brl2(d.total) + '</td></tr>');
            $('#dnota').text(d.truncado ? 'Exibindo os primeiros 1.000 lançamentos. Use a pesquisa ou exporte para o Excel para ver todos.' : '');
        }).fail(function (xhr) {
            if (n === reqDet) FV.erro(FV.msgErro(xhr));
        });
    }

    function abrirDetalhe(e) {
        detEstado = e;
        $('#dtitle').text(e.titulo);
        $('#search').val('');
        $('#dt tbody').html('<tr><td colspan="7">Carregando…</td></tr>');
        $('#dt tfoot').empty();
        $('#dnota').empty();
        $('#drawer').addClass('open');
        consultaDetalhe();
    }

    function tituloDetalhe($tr, $td) {
        var nome = $tr.children().first().text().replace('◉', '').replace(/[›⌄]/, '').trim();
        var ym = $td ? $td.data('ym') || '' : '';
        if ($tr.hasClass('child')) nome = $('#flowbody tr.account-parent[data-child="' + $tr.data('linha') + '"]').children().first().text().replace(/[›⌄]/, '').trim() + ' › ' + nome;
        return nome + (ym ? ' — ' + $('#fv-thead th').eq($td.index()).contents().first().text() : '');
    }

    /* ---------- eventos ---------- */
    $('#flowbody').on('click', 'tr.click:not(.group-toggle):not(.bank-parent)', function (ev) {
        var $tr = $(this), $td = $(ev.target).closest('td'), ym = $td.data('ym') || '';
        var valor = $td.hasClass('num');
        if ($tr.hasClass('account-parent') && !valor) {
            var k = $tr.data('child');
            aberto[k] = !aberto[k];
            var $d = $tr.find('.drill');
            $d.text(aberto[k] ? '⌄' : '›');
            aplicarVisibilidade();
            return;
        }
        abrirDetalhe({linha: $tr.data('linha'), ym: valor ? ym : '', filho: $tr.data('filho') || '', titulo: tituloDetalhe($tr, valor ? $td : null)});
    });

    $('#flowbody').on('click', 'tr.group-toggle', function () {
        var g = $(this).data('group');
        recolhido[g] = !recolhido[g];
        aplicarVisibilidade();
        var $c = $(this).children().first();
        $c.text((recolhido[g] ? '›' : '⌄') + $c.text().slice(1));
    });

    $('#flowbody').on('click', 'tr.bank-parent', function () {
        bancosAbertos = !bancosAbertos;
        $('#flowbody tr.bank-child').toggleClass('hidden', !bancosAbertos);
        $('#bankDrill').text(bancosAbertos ? '⌄' : '›');
    });

    // cenario: com ou sem provisoes
    $('#cenario').on('change', function () {
        prov = this.value === '1';
        carregar();
    });

    // drill-down: clicar no cabecalho abre o nivel seguinte (ano > meses, mes > dias)
    $('#fv-thead').on('click', 'th.period-click', function () {
        var k = String($(this).data('key'));
        if (nivel === 'ano') { nivel = 'mes'; ano = k; }
        else if (nivel === 'mes') { nivel = 'dia'; mesSel = k; }
        carregar();
    });

    // barra de quebra (V7)
    $('.tools').on('click', '[data-mode]', function () {
        var m = $(this).data('mode');
        nivel = m;
        if (m !== 'dia') ano = '';
        carregar();
    });
    $('#year').on('change', function () { nivel = 'ano'; ano = ''; carregar(); });
    $('#month').on('change', function () { nivel = 'dia'; mesSel = this.value; carregar(); });
    $('#back').on('click', function () {
        if (nivel === 'dia') nivel = 'mes';
        else if (nivel === 'mes') { nivel = 'ano'; ano = ''; }
        carregar();
    });

    // busca dentro do menu: filtra itens e esconde grupos vazios
    $raiz.on('input', '.multiSearch', function () {
        var q = this.value.trim().toLowerCase(), $m = $(this).closest('.multiMenu'), achou = 0;
        $m.find('label.mi').each(function () {
            var ok = !q || $(this).text().toLowerCase().indexOf(q) !== -1;
            $(this).toggleClass('mm-oculto', !ok);
            if (ok) achou++;
        });
        $m.find('.mg').each(function () { $(this).toggleClass('mm-oculto', $(this).find('label.mi:not(.mm-oculto)').length === 0); });
        $m.find('.mm-nada').toggle(achou === 0);
    });
    $raiz.on('click', '.multiMenu', function (ev) { ev.stopPropagation(); });

    // multi-selecao: abre/fecha e fecha ao clicar fora
    $raiz.on('click', '.multiBtn', function (ev) {
        ev.stopPropagation();
        var $m = $(this).closest('.multi');
        $('.multi').not($m).removeClass('open');
        $m.toggleClass('open');
    });
    $(document).on('click', function (ev) {
        if (!$(ev.target).closest('.multi').length) $('.multi').removeClass('open');
    });

    $('#bankMulti').on('change', '.multiGrp', function () {
        var tp = $(this).data('tipo'), marcar = this.checked;
        itensContas().forEach(function (i) { if (i.tipo === tp) selContas[i.valor] = marcar; });
        $('#bankMulti .multiMenu input[type=checkbox]:not(.multiAll):not(.multiGrp)').each(function () { this.checked = !!selContas[this.value]; });
        rotuloMulti($('#bankMulti'), itensContas(), selContas, 'Todas as contas', 'conta(s) selecionada(s)');
        carregar();
    });

    $('#bankMulti').on('change', 'input[type=checkbox]:not(.multiAll):not(.multiGrp)', function () {
        selContas[this.value] = this.checked;
        rotuloMulti($('#bankMulti'), itensContas(), selContas, 'Todas as contas', 'conta(s) selecionada(s)');
        carregar();
    });

    $('#empresaMulti').on('change', 'input[type=checkbox]:not(.multiAll):not(.multiGrp)', function () {
        selEmpresas[this.value] = this.checked;
        if (!lista(selEmpresas).length) { selEmpresas[this.value] = true; this.checked = true; return; }   // ao menos uma empresa
        empresasMudaram();
    });

    /** Recarrega a lista de bancos das empresas marcadas e depois o fluxo (uma unica vez). */
    function empresasMudaram() {
        rotuloMulti($('#empresaMulti'), itensEmpresas(), selEmpresas, 'Todas as empresas', 'empresa(s) selecionada(s)');
        var n = ++reqDados;
        $raiz.addClass('fv-carregando');
        FV.post(urls.opcoes, {empresa: lista(selEmpresas).join(',')}).done(function (o) {
            var antigas = selContas, novas = {};
            contas = o.contas;
            contas.forEach(function (c) { novas[c.valor] = antigas[c.valor] !== false; });   // contas novas entram marcadas
            selContas = novas;
            montarMulti($('#bankMulti'), itensContas(), selContas, 'Todas as contas', 'conta(s) selecionada(s)');
            var antO = selObras, novasO = {};
            obras = o.obras;
            obras.forEach(function (x) { novasO[x.valor] = antO[x.valor] !== false; });   // obras novas entram marcadas
            selObras = novasO;
            montarMulti($('#obraMulti'), itensObras(), selObras, 'Todas as obras', 'obra(s) selecionada(s)');
            if (n === reqDados) { reqDados--; carregar(); }
        }).fail(function (xhr) {
            $raiz.removeClass('fv-carregando');
            FV.erro(FV.msgErro(xhr));
        });
    }

    $('#bankMulti').on('change', '.multiAll', function () {
        var marcar = this.checked;
        itensContas().forEach(function (i) { selContas[i.valor] = marcar; });
        $('#bankMulti .multiMenu input[type=checkbox]:not(.multiAll):not(.multiGrp)').prop('checked', marcar);
        rotuloMulti($('#bankMulti'), itensContas(), selContas, 'Todas as contas', 'conta(s) selecionada(s)');
        carregar();
    });

    $('#empresaMulti').on('change', '.multiAll', function () {
        // empresas: ao menos uma; desmarcar tudo mantem so a empresa ativa
        var ie = itensEmpresas(), marcar = this.checked;
        ie.forEach(function (i) { selEmpresas[i.valor] = marcar || i.valor === (atual !== 'todas' ? atual : ie[0].valor); });
        $('#empresaMulti .multiMenu input:not(.multiAll)').each(function () { this.checked = !!selEmpresas[this.value]; });
        empresasMudaram();
    });

    // obras: mesma mecanica das contas (marcar uma, todas ou nenhuma)
    $('#obraMulti').on('change', 'input[type=checkbox]:not(.multiAll)', function () {
        selObras[this.value] = this.checked;
        rotuloMulti($('#obraMulti'), itensObras(), selObras, 'Todas as obras', 'obra(s) selecionada(s)');
        carregar();
    });

    $('#obraMulti').on('change', '.multiAll', function () {
        var marcar = this.checked;
        itensObras().forEach(function (i) { selObras[i.valor] = marcar; });
        $('#obraMulti .multiMenu input[type=checkbox]:not(.multiAll)').prop('checked', marcar);
        rotuloMulti($('#obraMulti'), itensObras(), selObras, 'Todas as obras', 'obra(s) selecionada(s)');
        carregar();
    });

    $('#periodo').on('change', carregar);

    $('#search').on('input', function () {
        clearTimeout(timerBusca);
        timerBusca = setTimeout(consultaDetalhe, 300);
    });
    $('#drawer .close').on('click', function () { $('#drawer').removeClass('open'); });
    $('#drawer').on('click', function (ev) { if (ev.target === this) $(this).removeClass('open'); });
    // tela cheia do mapa (cobre a janela; o painel de detalhes continua abrindo por cima)
    function telaCheia(ligar) {
        $('#fv-mapa').toggleClass('fv-tela-cheia', ligar);
        $('html, body').toggleClass('fv-sem-rolagem', ligar);   // trava a rolagem da pagina (e a barra) enquanto o mapa cobre a janela
        $('#fv-tela').text(ligar ? '✕ Sair da tela cheia' : '⛶ Tela cheia');
    }
    $('#fv-tela').on('click', function () { telaCheia(!$('#fv-mapa').hasClass('fv-tela-cheia')); });
    // Esc fecha primeiro o painel de detalhes; so depois sai da tela cheia
    $(document).on('keydown', function (ev) {
        if (ev.key !== 'Escape') return;
        if ($('#drawer').hasClass('open')) $('#drawer').removeClass('open');
        else if ($('#fv-mapa').hasClass('fv-tela-cheia')) telaCheia(false);
    });

    $('#fv-exportar').on('click', function () { window.location.href = urls.exportar + '?' + $.param(filtros()); });
    $('#dexportar').on('click', function () { if (detEstado) window.location.href = urls.exportar + '?' + $.param(parametrosDetalhe()); });

    // estado inicial: empresa ativa do sistema (ou todas) e todas as contas marcadas
    var ie = itensEmpresas();
    ie.forEach(function (i) { selEmpresas[i.valor] = atual === 'todas' || atual === i.valor; });
    if (!lista(selEmpresas).length) selEmpresas = todos(ie);
    selContas = todos(itensContas());
    montarMulti($('#empresaMulti'), ie, selEmpresas, 'Todas as empresas', 'empresa(s) selecionada(s)');
    montarMulti($('#bankMulti'), itensContas(), selContas, 'Todas as contas', 'conta(s) selecionada(s)');
    selObras = todos(itensObras());
    montarMulti($('#obraMulti'), itensObras(), selObras, 'Todas as obras', 'obra(s) selecionada(s)');
    carregar();
})(jQuery, window.FV);
