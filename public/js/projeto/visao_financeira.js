/* Visao Financeira: Visao, Contas a Receber e Contas a Pagar. */
(function ($, FV) {
    'use strict';

    var $raiz = $('#fv-visao');
    if (!$raiz.length) return;

    var urls = {dados: $raiz.data('dados'), detalhe: $raiz.data('detalhe'), opcoes: $raiz.data('opcoes'), exportar: $raiz.data('exportar')};
    var obras = $raiz.data('obras') || [];
    var periodos = $raiz.data('periodos') || {};
    var esc = FV.esc, brl = FV.brl, curto = FV.curto;
    var reqDados = 0, reqDet = 0, detEstado = null, timerBusca = null;
    var CORES = ['#3a6ea5', '#2f7f7b', '#6a4c93', '#e39a2e', '#fce966'];

    function filtros() {
        return {empresa: $('#fv-empresa').val(), obra: $('#fv-obra').val() || '', periodo: $('#fv-periodo').val() || ''};
    }

    /* ---------- filtros dependentes (empresa -> obra e periodo) ---------- */
    function montarObras(lista) {
        var grupos = {}, ordem = [], multi = false;
        lista.forEach(function (o) {
            if (!grupos[o.empresa]) { grupos[o.empresa] = []; ordem.push(o.empresa); }
            grupos[o.empresa].push(o);
        });
        multi = ordem.length > 1;
        var html = '<option value="">Todas as obras</option>';
        ordem.forEach(function (emp) {
            var itens = grupos[emp].map(function (o) { return '<option value="' + esc(o.valor) + '">' + esc(o.nome) + '</option>'; }).join('');
            html += multi ? '<optgroup label="' + esc(emp) + '">' + itens + '</optgroup>' : itens;
        });
        FV.opcoes($('#fv-obra'), html);
    }

    function montarPeriodos(anos) {
        var html = '<option value="">Todos os períodos</option>';
        Object.keys(anos).sort().forEach(function (ano) {
            html += '<optgroup label="' + esc(ano) + '"><option value="' + ano + '">Ano ' + ano + ' (inteiro)</option>' +
                anos[ano].map(function (ym) { return '<option value="' + ym + '">' + esc(FV.mesAno(ym)) + '</option>'; }).join('') + '</optgroup>';
        });
        FV.opcoes($('#fv-periodo'), html);
    }

    /* ---------- componentes visuais (mesma marcacao da previa) ---------- */
    function card(cls, k, v, s) {
        return '<div class="card ' + cls + '"><div class="k">' + esc(k) + '</div><div class="v" title="' + esc(v) + '">' + esc(v) + '</div>' + (s ? '<div class="s">' + esc(s) + '</div>' : '') + '</div>';
    }

    function vazio() { return '<div class="fv-vazio">Sem títulos em aberto para os filtros selecionados.</div>'; }

    function linhaBarra(nome, largura, vermelho, valor, i, dim, tipo) {
        var tip = i ? ' title="' + esc(nome + ' — ' + FV.pct(i.pct) + ' do total, ' + FV.pct(i.acum) + ' acumulado (Pareto ' + i.classe + ')') + '"' : '';
        return '<div class="barrow fv-click" data-dim="' + dim + '" data-tipo="' + tipo + '" data-chave="' + esc(i ? i.chave : '') + '" data-nome="' + esc(nome) + '"' + tip + '>' +
            '<b>' + esc(nome) + '</b><div class="track"><div class="fill' + (vermelho ? ' red' : '') + '" style="width:' + largura.toFixed(1) + '%"></div></div><span>' + valor + '</span></div>';
    }

    function barras(lista, campo, vermelho, dim, tipo) {
        if (!lista.length) return vazio();
        var max = Math.max.apply(null, lista.map(function (i) { return i[campo]; })) || 1;
        return lista.map(function (i) { return linhaBarra(i.nome, i[campo] / max * 100, vermelho, curto(i[campo]), i, dim, tipo); }).join('');
    }

    function barrasObra(lista) {
        if (!lista.length) return vazio();
        var max = Math.max.apply(null, lista.slice(0, 4).map(function (o) { return Math.max(o.receber, o.pagar); })) || 1;
        return lista.slice(0, 4).map(function (o) {
            return '<div class="barrow fv-click" data-dim="obra" data-tipo="todos" data-chave="' + esc(o.chave) + '" data-nome="' + esc(o.nome) + '"><b>' + esc(o.nome) + '</b><div>' +
                '<div class="track"><div class="fill" style="width:' + (o.receber / max * 100).toFixed(1) + '%"></div></div>' +
                '<div class="track" style="margin-top:4px"><div class="fill red" style="width:' + (o.pagar / max * 100).toFixed(1) + '%"></div></div></div>' +
                '<span><span class="blue">' + curto(o.receber) + '</span><br><span class="neg">' + curto(o.pagar) + '</span></span></div>';
        }).join('');
    }

    function tabelaSaldo(lista) {
        if (!lista.length) return '<tr><td colspan="4">' + vazio() + '</td></tr>';
        return lista.map(function (o) {
            return '<tr><td title="' + esc(o.nome) + '">' + esc(o.nome.length > 22 ? o.nome.slice(0, 21) + '…' : o.nome) + '</td><td class="num blue">' + curto(o.receber) + '</td><td class="num neg">' + curto(o.pagar) +
                '</td><td class="num ' + (o.saldo < 0 ? 'neg' : 'pos') + '">' + curto(o.saldo) + '</td></tr>';
        }).join('');
    }

    function rosca(carteira, total) {
        if (!carteira.length || total <= 0) return vazio();
        var acum = 0, partes = [], tip = [];
        carteira.forEach(function (f, i) {
            var ini = acum, p = f.valor / total * 100;
            acum += p;
            partes.push(CORES[i % CORES.length] + ' ' + ini.toFixed(2) + '% ' + (i === carteira.length - 1 ? 100 : acum).toFixed(2) + '%');
            tip.push(f.nome + ': ' + FV.pct(p));
        });
        return '<div style="width:185px;height:185px;border-radius:50%;background:conic-gradient(' + partes.join(',') + ');position:relative" title="' + esc(tip.join('\n')) + '">' +
            '<div style="position:absolute;inset:45px;border-radius:50%;background:white;display:grid;place-items:center;font-weight:900;font-size:' + (curto(total).length > 7 ? 14 : 16) + 'px">R$ ' + curto(total) + '</div></div>';
    }

    /* ---------- carga dos dados ---------- */
    function render(d) {
        var v = d.visao, r = d.receber, p = d.pagar;
        $('#fv-avisos').html((d.avisos || []).map(function (a) { return '<div class="fv-aviso">' + esc(a) + '</div>'; }).join(''));

        $('#fv-cards-visao').html(
            card('', 'Total a receber', brl(v.receber)) + card('red', 'Total a pagar', brl(v.pagar)) + card('green', 'Saldo potencial', brl(v.saldo)) +
            card('yellow', 'Índice receber/pagar', v.indice == null ? '—' : v.indice.toLocaleString('pt-BR', {minimumFractionDigits: 2})) +
            card('violet', 'Maior carteira a receber', v.maiorReceber ? v.maiorReceber.nome : '—', v.maiorReceber ? brl(v.maiorReceber.valor) : '') +
            card('red', 'Maior carteira a pagar', v.maiorPagar ? v.maiorPagar.nome : '—', v.maiorPagar ? brl(v.maiorPagar.valor) : ''));
        $('#fv-obras').html(barrasObra(v.obras));
        $('#fv-categorias').html(barras(v.categorias.slice(0, 4), 'pagar', true, 'categoria', 'pagar'));
        $('#fv-fornecedores').html(barras(v.fornecedores.slice(0, 3), 'pagar', true, 'pessoa', 'pagar'));
        $('#fv-clientes').html(barras(v.clientes.slice(0, 3), 'receber', false, 'pessoa', 'receber'));
        $('#fv-saldo-obra').html(tabelaSaldo(v.obras.slice(0, 4)));

        $('#fv-cards-receber').html(
            card('', 'Total a receber', brl(r.total)) + card('yellow', 'Títulos a receber', r.titulos.toLocaleString('pt-BR')) +
            card('violet', 'Clientes', r.pessoas.toLocaleString('pt-BR')) + card('green', 'Ticket médio', brl(r.ticket)) +
            card('', 'Principal cliente', r.principal ? r.principal.nome : '—', r.principal ? brl(r.principal.receber) : '') +
            card('yellow', 'Concentração', FV.pct(r.concentracao)));
        $('#fv-clientes2').html(barras(r.clientes.slice(0, 3), 'receber', false, 'pessoa', 'receber'));
        $('#fv-rosca').html(rosca(r.carteira, r.total));

        $('#fv-cards-pagar').html(
            card('red', 'Total a pagar', brl(p.total)) + card('yellow', 'Títulos a pagar', p.titulos.toLocaleString('pt-BR')) +
            card('violet', 'Fornecedores', p.pessoas.toLocaleString('pt-BR')) + card('red', 'Ticket médio', brl(p.ticket)) +
            card('red', 'Principal fornecedor', p.principal ? p.principal.nome : '—', p.principal ? brl(p.principal.pagar) : '') +
            card('yellow', 'Concentração', FV.pct(p.concentracao)));
        $('#fv-fornecedores2').html(barras(p.fornecedores.slice(0, 3), 'pagar', true, 'pessoa', 'pagar'));
        $('#fv-categorias2').html(barras(p.categorias.slice(0, 3), 'pagar', true, 'categoria', 'pagar'));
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
    function rotuloFiltros() {
        var f = filtros();
        return [$('#fv-empresa option:selected').text(), f.obra ? $('#fv-obra option:selected').text() : 'Todas as obras',
            f.periodo ? $('#fv-periodo option:selected').text().replace(/^Ano (\d+).*/, 'Ano $1') : 'Todos os períodos'].join(' • ');
    }

    function paretoHtml(par, tipo, dim) {
        if (!par || !par.length) return '';
        var nome = {obra: 'obra', categoria: 'categoria', pessoa: tipo === 'receber' ? 'cliente' : (tipo === 'pagar' ? 'fornecedor' : 'cliente / fornecedor')}[dim];
        return '<h6 class="fv-sub">Pareto por ' + nome + ' <small>(clique para detalhar o item)</small></h6><table class="fv-par"><thead><tr><th>' + nome.charAt(0).toUpperCase() + nome.slice(1) +
            '</th><th>Valor</th><th>%</th><th>% acum.</th><th>Classe</th></tr></thead><tbody>' +
            par.slice(0, 50).map(function (i) {
                return '<tr class="fv-click" data-dim="' + dim + '" data-tipo="' + tipo + '" data-chave="' + esc(i.chave) + '" data-nome="' + esc(i.nome) + '"><td>' + esc(i.nome) + '</td><td class="num">' + FV.brl2(i.valor) +
                    '</td><td class="num">' + FV.pct(i.pct) + '</td><td class="num">' + FV.pct(i.acum) + '</td><td class="num">' + i.classe + '</td></tr>';
            }).join('') + '</tbody></table><h6 class="fv-sub">Lançamentos</h6>';
    }

    function consultaDetalhe() {
        var n = ++reqDet, e = detEstado;
        var dados = $.extend(filtros(), {tipo: e.tipo, dim: e.dim || '', chave: e.chave || '', q: $('#search').val()});
        FV.post(urls.detalhe, dados).done(function (d) {
            if (n !== reqDet) return;
            $('#dpareto').html(paretoHtml(d.pareto, e.tipo, e.dim));
            $('#dt tbody').html(d.linhas.length ? d.linhas.map(function (l) {
                return '<tr><td>' + FV.data(l.dt) + '</td><td title="' + esc(l.empresa) + '">' + esc(l.obra) + '</td><td>' + esc(l.pessoa) + '</td><td>' + esc(l.conta) + '</td><td>' + esc(l.doc) +
                    '</td>' + (l.entrada != null ? '<td class="num blue">' + FV.brl2(l.entrada) + '</td>' : '<td class="num neutro">-</td>') + (l.saida != null ? '<td class="num neg">' + FV.brl2(l.saida) + '</td>' : '<td class="num neutro">-</td>') + '</tr>';
            }).join('') : '<tr><td colspan="7">Nenhum lançamento encontrado.</td></tr>');
            $('#dt tfoot').html('<tr><td colspan="5"><b>Total (' + d.total.n.toLocaleString('pt-BR') + ' lançamentos)</b></td><td class="num blue">' + FV.brl2(d.total.entrada) + '</td><td class="num neg">' + FV.brl2(d.total.saida) + '</td></tr>');
            $('#dnota').text(d.truncado ? 'Exibindo os primeiros 1.000 lançamentos. Use a pesquisa ou exporte para o Excel para ver todos.' : '');
        }).fail(function (xhr) {
            if (n === reqDet) FV.erro(FV.msgErro(xhr));
        });
    }

    function abrirDetalhe(e) {
        detEstado = e;
        $('#dtitle').text(e.titulo);
        $('#dsub').text(rotuloFiltros());
        $('#search').val('');
        $('#dpareto').empty();
        $('#dt tbody').html('<tr><td colspan="7">Carregando…</td></tr>');
        $('#dt tfoot').empty();
        $('#dnota').empty();
        $('#drawer').addClass('open');
        consultaDetalhe();
    }

    var TITULOS = {
        'obra:todos': 'Recebíveis e obrigações por obra', 'categoria:pagar': 'Obrigações por categoria',
        'pessoa:pagar': 'Obrigações por fornecedor', 'pessoa:receber': 'Recebíveis por cliente'
    };

    function parametrosExport(e) {
        return $.extend(filtros(), e ? {tipo: e.tipo, dim: e.dim || '', chave: e.chave || '', q: $('#search').val()} : {});
    }

    /* ---------- eventos ---------- */
    $('.tab').on('click', function () {
        $('.tab').removeClass('active');
        $(this).addClass('active');
        $('.page').addClass('hidden');
        $('#' + $(this).data('page')).removeClass('hidden');
    });

    $('#fv-empresa').on('change', function () {
        var n = ++reqDados;
        $raiz.addClass('fv-carregando');
        FV.post(urls.opcoes, {empresa: $(this).val()}).done(function (o) {
            obras = o.obras; periodos = o.periodos;
            montarObras(obras); montarPeriodos(periodos);
            if (n === reqDados) { reqDados--; carregar(); }
        }).fail(function (xhr) {
            $raiz.removeClass('fv-carregando');
            FV.erro(FV.msgErro(xhr));
        });
    });
    $('#fv-obra, #fv-periodo').on('change', carregar);

    $raiz.on('click', '.detail', function () {
        var dim = $(this).data('dim'), tipo = $(this).data('tipo');
        abrirDetalhe({dim: dim, tipo: tipo, chave: '', titulo: TITULOS[dim + ':' + tipo] || 'Detalhamento dos lançamentos'});
    });
    $raiz.on('click', '.fv-click', function () {
        var $e = $(this);
        abrirDetalhe({dim: $e.data('dim'), tipo: $e.data('tipo'), chave: $e.data('chave'), titulo: $e.data('nome')});
    });
    $('#search').on('input', function () {
        clearTimeout(timerBusca);
        timerBusca = setTimeout(consultaDetalhe, 300);
    });
    $('#drawer .close').on('click', function () { $('#drawer').removeClass('open'); });
    $('#drawer').on('click', function (ev) { if (ev.target === this) $(this).removeClass('open'); });
    $(document).on('keydown', function (ev) { if (ev.key === 'Escape') $('#drawer').removeClass('open'); });

    $('#fv-exportar').on('click', function () { window.location.href = urls.exportar + '?' + $.param(parametrosExport(null)); });
    $('#dexportar').on('click', function () { if (detEstado) window.location.href = urls.exportar + '?' + $.param(parametrosExport(detEstado)); });

    montarObras(obras);
    montarPeriodos(periodos);
    carregar();
})(jQuery, window.FV);
