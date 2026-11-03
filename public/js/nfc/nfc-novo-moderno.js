/* /nfc/novo: abas, resumo em tempo real, validacao e conferencia.
 * Nao altera names, ids nem o submit AJAX (custom.js -> cadastrarNota): so le os campos e,
 * quando algo nao fecha, impede o envio antes do handler existente. */
jQuery(function ($) {
    var $f = $('form#cadastro-nfc');
    if (!$f.length) { return; }

    var tentou = false, tocados = {}, timer = null;
    var EDICAO = $f.data('modo') === 'edicao'; // notas antigas: divergencia de totais so avisa
    var CAMPOS = { fornecedor: 'dados', nrNota: 'dados', dtEmissao: 'dados', dtChegada: 'dados', Ca: 'dados', Conta: 'dados', vlrTotalNf: 'dados' };

    function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function cent(v) { return Math.round(num(v) * 100); }
    function brl(c) { return 'R$ ' + (c / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function esc(s) { return $('<div>').text(s === undefined || s === null ? '' : s).html(); }
    function txt($sel) { return $sel.val() ? $.trim($sel.find('option:selected').text()) : ''; }

    /* ---------------------------- abas ---------------------------- */
    function mostra(pane) {
        $f.find('.nfn-tab').removeClass('on').filter('[data-pane="' + pane + '"]').addClass('on');
        $f.find('.nfn-pane').removeClass('on').filter('[data-pane="' + pane + '"]').addClass('on');
        recalcula();
        if (pane === 'conferencia') { renderConferencia(); }
        window.scrollTo(0, 0);
    }
    $f.on('click', '.nfn-tab', function () { mostra($(this).data('pane')); });

    /* ---------------------------- leitura dos dados ---------------------------- */
    function itens() {
        var lista = [];
        $f.find('#sectionItem .sectionItem').each(function (i) {
            var $r = $(this), $u = $r.find('input.UndNota');
            var pro = $.trim($r.find('input[name="Produto[]"]').val());
            var total = $r.find('input[name="total[]"]').val(), qtd = $r.find('input[name="qtd[]"]').val();
            if (!pro && !cent(total) && !num($r.find('input[name="qtdXml[]"]').val())) { return; }
            lista.push({
                $r: $r, n: i + 1, pro: pro, desc: $r.find('input[name="prodes[]"]').val(), undNota: $u.val(), qtdNota: $r.find('input[name="qtdXml[]"]').val(),
                fator: $u.attr('fatorund'), op: $u.attr('operadorund'), und: $r.find('input[name="und[]"]').val(), qtd: num(qtd), total: cent(total)
            });
        });
        return lista;
    }
    function parcelas() {
        var lista = [];
        $f.find('#sectionFin .sectionFin').each(function () {
            var $r = $(this), v = $r.find('input[name="vencimento[]"]').val(), val = cent($r.find('input[name="valorDpl[]"]').val());
            if (!v && !val) { return; }
            lista.push({ $r: $r, venc: v, dpl: $r.find('input[name="dpl[]"]').val(), valor: val });
        });
        return lista;
    }

    /* ---------------------------- calculo / validacao ---------------------------- */
    function calculo() {
        var its = itens(), ps = parcelas();
        var A = 0, P = 0;
        $.each(its, function (i, x) { A += x.total; });
        $.each(ps, function (i, x) { P += x.valor; });
        var B = cent($f.find('#vlrDespesas').val()), C = cent($f.find('#vlrDesconto').val());
        var calc = A + B - C, info = cent($f.find("#vlrTotalNf").val()) + B - C;
        return { its: its, ps: ps, A: A, B: B, C: C, calc: calc, info: info, dif: calc - info, P: P, difP: P - calc };
    }

    function validar() {
        var c = calculo(), e = [];
        function req(id, msg) { if (!$.trim($f.find('#' + id).val())) { e.push({ campo: id, pane: 'dados', msg: msg }); } }
        req('fornecedor', 'Selecione o fornecedor.');
        req('nrNota', 'Informe o número da nota.');
        req('dtEmissao', 'Informe a data de emissão.');
        req('dtChegada', 'Informe a data de chegada.');
        req('Ca', 'Selecione o centro de custo.');
        req('Conta', 'Selecione a conta do cabeçalho.');
        if (!c.its.length) { e.push({ campo: 'itens', pane: 'itens', msg: 'Inclua ao menos um item.' }); }
        $.each(c.its, function (i, x) {
            var nome = 'Item ' + x.n + (x.desc ? ' (' + x.desc + ')' : '');
            if (!x.pro || x.pro === 'error') { e.push({ campo: 'item' + x.n, pane: 'itens', msg: nome + ': sem produto vinculado.', item: x }); }
            else if (x.qtd <= 0) { e.push({ campo: 'item' + x.n, pane: 'itens', msg: nome + ': quantidade de estoque zerada (confira a conversão).', item: x }); }
            else if (x.total <= 0) { e.push({ campo: 'item' + x.n, pane: 'itens', msg: nome + ': valor total zerado.', item: x }); }
        });
        if (c.its.length && c.dif !== 0) {
            e.push({ soft: EDICAO, campo: 'vlrTotalNf', pane: 'dados', msg: 'Valor informado (' + brl(c.info) + ') difere do total calculado (' + brl(c.calc) + ') em ' + brl(c.dif) + '.' });
        }
        if (!c.ps.length) { e.push({ campo: 'parcelas', pane: 'financeiro', msg: 'Inclua ao menos uma parcela.' }); }
        var emissao = $f.find('#dtEmissao').val();
        $.each(c.ps, function (i, p) {
            if (!p.venc) { e.push({ campo: 'parc' + i, pane: 'financeiro', msg: 'Parcela ' + (i + 1) + ': informe o vencimento.' }); }
            else if (emissao && p.venc < emissao) { e.push({ campo: 'parc' + i, pane: 'financeiro', msg: 'Parcela ' + (i + 1) + ': vencimento anterior à emissão.' }); }
            if (p.valor <= 0) { e.push({ campo: 'parc' + i, pane: 'financeiro', msg: 'Parcela ' + (i + 1) + ': informe o valor.' }); }
        });
        if (c.ps.length && c.difP !== 0) {
            e.push({ soft: EDICAO, campo: 'parcelas', pane: 'financeiro', msg: 'Parcelas (' + brl(c.P) + ') diferem do total da nota (' + brl(c.calc) + ') em ' + brl(c.difP) + '.' });
        }
        return { c: c, erros: e, bloqueios: $.grep(e, function (x) { return !x.soft; }) };
    }

    /* ---------------------------- exibicao ---------------------------- */
    function marcaFatores() {
        $f.find('#sectionItem .sectionItem').each(function () {
            var $r = $(this), $u = $r.find('input.UndNota'), f = $u.attr('fatorund'), op = $u.attr('operadorund');
            $r.find('.nfn-fator').val(f ? (op === '/' ? '÷ ' : '× ') + f : '');
        });
    }

    function recalcula() {
        marcaFatores();
        var v = validar(), c = v.c, e = v.erros;
        $('#nfnQtdItens').text(c.its.length || '');
        $('#nfnQtdParc').text(c.ps.length || '');
        $('#nfnQtdPend').text(e.length || '');

        $('#nfnSumItens').text(brl(c.A));
        $('#nfnCalcCampo').val(brl(c.calc));
        $('#nfnSumDesp').text(brl(c.B));
        $('#nfnSumDesc').text(brl(c.C));
        $('#nfnSumCalc').text(brl(c.calc));
        $('#nfnSumInfo').text(brl(c.info));
        $('#nfnSumDif').text(brl(c.dif)).toggleClass('neg', c.dif !== 0);
        $('#nfnSumParc').text(brl(c.P));
        $('#nfnSumParcDif').text(brl(c.difP)).toggleClass('neg', c.difP !== 0);
        $('#nfnParcDif').text(c.difP === 0 && c.ps.length ? 'Parcelas fecham' : 'Diferença ' + brl(c.difP)).toggleClass('ok', c.difP === 0 && c.ps.length > 0).toggleClass('erro', !(c.difP === 0 && c.ps.length > 0));

        $('#nfnBarForn').text(txt($f.find('#fornecedor')) || '—');
        $('#nfnBarNota').text($f.find('#nrNota').val() || '—');
        $('#nfnBarTotal').text(brl(c.calc));
        $('#nfnBarStatus').text(e.length ? e.length + ' pendência(s)' : 'Pronta para salvar').toggleClass('ok', !v.bloqueios.length).toggleClass('erro', !!v.bloqueios.length);

        /* alertas laterais, clicaveis */
        $('#nfnAlertas').html(e.length ? $.map(e.slice(0, 8), function (x, i) {
            return '<li class="' + (x.soft ? 'aviso' : 'erro') + '" data-i="' + i + '"><i class="fas fa-exclamation-circle"></i> ' + esc(x.msg) + '</li>';
        }).join('') + (e.length > 8 ? '<li class="mais">+ ' + (e.length - 8) + ' pendência(s)</li>' : '') : '<li class="ok"><i class="fas fa-check-circle"></i> Tudo conferido</li>');
        $('#nfnAlertas').data('erros', e);

        var $s = $('#nfnSalvar');
        var bl = v.bloqueios.length;
        $s.prop('disabled', !!bl).attr('title', bl ? 'Resolva as pendências para salvar' : 'Salvar nota');

        /* itens com problema */
        $f.find('.sectionItem').removeClass('nfn-erro').removeAttr('data-erro');
        $.each(e, function (i, x) { if (x.item) { x.item.$r.addClass('nfn-erro').attr('data-erro', x.msg); } });

        /* mensagens junto aos campos */
        $f.find('.nfn-msg').each(function () {
            var id = $(this).data('for'), hit = null;
            $.each(e, function (i, x) { if (x.campo === id) { hit = x; return false; } });
            var mostrar = hit && (tentou || tocados[id]);
            $(this).text(mostrar ? hit.msg : '');
            $f.find('#' + id).toggleClass('nfn-invalid', !!mostrar);
            $f.find('#' + id + '_chosen .chosen-single').toggleClass('nfn-invalid', !!mostrar);
        });
        $f.find('#sectionFin .sectionFin').removeClass('nfn-erro');
        if (tentou) { $.each(e, function (i, x) { if (/^parc\d+$/.test(x.campo)) { var p = c.ps[+x.campo.substr(4)]; if (p) { p.$r.addClass('nfn-erro'); } } }); }
        return v;
    }
    function agenda() { clearTimeout(timer); timer = setTimeout(recalcula, 120); }

    function renderConferencia() {
        var v = validar(), c = v.c, h = '';
        var origem = $('#nfnOrigem').val(), chave = $('#nfnChave').val();
        h += '<div class="nfn-resumo">' +
            '<div><small>Fornecedor</small><b>' + esc(txt($f.find('#fornecedor')) || '—') + '</b></div>' +
            '<div><small>Nota</small><b>' + esc($f.find('#nrNota').val() || '—') + '</b></div>' +
            '<div><small>Origem</small><b>' + esc(origem) + '</b></div>' +
            '<div><small>Emissão / Chegada</small><b>' + esc($f.find('#dtEmissao').val() || '—') + ' / ' + esc($f.find('#dtChegada').val() || '—') + '</b></div>' +
            '<div><small>Centro de custo</small><b>' + esc(txt($f.find('#Ca')) || '—') + '</b></div>' +
            '<div><small>Conta (cabeçalho)</small><b>' + esc(txt($f.find('#Conta')) || '—') + '</b></div>' +
            '<div><small>Tipo</small><b>' + esc(txt($f.find('#nr_serie')) || '—') + '</b></div>' +
            (chave ? '<div style="grid-column:span 2"><small>Chave da NF-e</small><b class="nfn-chave">' + esc(chave) + '</b></div>' : '') +
            '</div>';
        h += '<h5 class="nfn-h5">Itens (' + c.its.length + ')</h5><div class="nfn-tabela-rolagem"><table class="nfn-tab-conf"><thead><tr><th>#</th><th>Produto</th><th>Nota</th><th class="r">Qtd estoque</th><th class="r">Total</th></tr></thead><tbody>' +
            $.map(c.its, function (x) {
                var ruim = !x.pro || x.pro === 'error' || x.qtd <= 0 || x.total <= 0;
                return '<tr class="' + (ruim ? 'ruim' : '') + '"><td>' + x.n + '</td><td>' + esc(x.pro) + ' — ' + esc(x.desc || 'sem produto') + '</td><td>' + esc(x.qtdNota) + ' ' + esc(x.undNota) +
                    (x.fator ? ' ' + (x.op === '/' ? '÷' : '×') + ' ' + esc(x.fator) : '') + '</td><td class="r">' + esc(x.qtd) + ' ' + esc(x.und) + '</td><td class="r">' + brl(x.total) + '</td></tr>';
            }).join('') + '</tbody></table></div>';
        h += '<h5 class="nfn-h5">Totais</h5><table class="nfn-totais">' +
            '<tr><td>Total dos itens</td><td class="r">' + brl(c.A) + '</td></tr><tr><td>+ Despesas</td><td class="r">' + brl(c.B) + '</td></tr><tr><td>− Descontos</td><td class="r">' + brl(c.C) + '</td></tr>' +
            '<tr class="t"><td>Total calculado</td><td class="r">' + brl(c.calc) + '</td></tr><tr><td>Valor informado (valor total + despesas − descontos)</td><td class="r">' + brl(c.info) + '</td></tr>' +
            '<tr class="t"><td>Diferença</td><td class="r ' + (c.dif ? 'neg' : '') + '">' + brl(c.dif) + '</td></tr></table>';
        h += '<h5 class="nfn-h5">Parcelas (' + c.ps.length + ')</h5><table class="nfn-tab-conf"><thead><tr><th>Vencimento</th><th>Duplicata</th><th class="r">Valor</th></tr></thead><tbody>' +
            $.map(c.ps, function (p) { return '<tr><td>' + esc(p.venc) + '</td><td>' + esc(p.dpl) + '</td><td class="r">' + brl(p.valor) + '</td></tr>'; }).join('') +
            '<tr class="t"><td colspan="2">Total das parcelas</td><td class="r ' + (c.difP ? 'neg' : '') + '">' + brl(c.P) + '</td></tr></tbody></table>';
        h += '<h5 class="nfn-h5">Alertas</h5><ul class="nfn-checks">' + (v.erros.length ? $.map(v.erros, function (x) {
            return '<li class="' + (x.soft ? 'aviso' : 'erro') + '" data-campo="' + x.campo + '" data-pane="' + x.pane + '"><i class="fas fa-exclamation-circle"></i> ' + esc(x.msg) + '</li>';
        }).join('') : '<li class="ok"><i class="fas fa-check-circle"></i> Nenhuma pendência: a nota pode ser salva.</li>') + '</ul>';
        $('#nfnConferencia').html(h);
    }

    /* ir ao campo da pendencia */
    function vaiPara(x) {
        mostra(x.pane);
        var $alvo = x.item ? x.item.$r.find('input').first() : $f.find('#' + x.campo);
        if (!$alvo.length) { $alvo = $f.find('.nfn-pane.on :input:visible').first(); }
        setTimeout(function () { try { $alvo[0].focus(); $alvo[0].scrollIntoView({ block: 'center' }); } catch (e) {} }, 60);
    }
    $(document).on('click', '#nfnAlertas li.erro, #nfnAlertas li.aviso', function () { var e = $('#nfnAlertas').data('erros') || []; var x = e[+$(this).data('i')]; if (x) { tentou = true; vaiPara(x); recalcula(); } });
    $(document).on('click', '#nfnConferencia li.erro, #nfnConferencia li.aviso', function () {
        var campo = String($(this).data('campo')), e = validar().erros, x = null;
        $.each(e, function (i, y) { if (y.campo === campo) { x = y; return false; } });
        if (x) { tentou = true; vaiPara(x); }
    });

    /* ---------------------------- conversao de unidade (atalhos F2 / Insert existentes) ---------------------------- */
    $f.on('click', '.nfn-und-lista', function () {
        var $u = $(this).closest('.nfn-inline').find('input.UndNota');
        $u.trigger($.Event('keyup', { keyCode: 113, which: 113 }));
    });

    /* ---------------------------- bloqueio do envio ---------------------------- */
    $f.on('submit', function (ev) {
        var v = recalcula();
        if (!v.bloqueios.length) { return window.nfnPedidoGuard ? window.nfnPedidoGuard(ev) : undefined; }
        ev.preventDefault();
        ev.stopImmediatePropagation();
        tentou = true;
        recalcula();
        Swal.fire({
            title: 'A nota não pode ser salva ainda',
            html: '<div style="text-align:left"><ul style="padding-left:18px;margin:0">' + $.map(v.erros.slice(0, 10), function (x) { return '<li>' + esc(x.msg) + '</li>'; }).join('') + '</ul></div>',
            type: 'error', icon: 'error'
        });
        vaiPara(v.erros[0]);
    });

    /* ---------------------------- gatilhos de recalculo ---------------------------- */
    $f.on('input change keyup blur', 'input, select, textarea', function (ev) {
        var id = this.id; if (id && CAMPOS[id] && ev.type === 'blur') { tocados[id] = true; }
        if (ev.type !== 'blur' || id) { $(this).removeClass('nfn-xml'); }
        agenda();
    });
    $f.on('click', 'button', agenda);
    $(document).on('ajaxComplete', function () { setTimeout(recalcula, 250); });
    $f.find('select').on('chosen:updated', agenda);
    if (window.MutationObserver) {
        var mo = new MutationObserver(agenda);
        ['#sectionItem', '#sectionFin'].forEach(function (s) { var el = document.querySelector(s); if (el) { mo.observe(el, { childList: true, subtree: false }); } });
    }
    $f.find('select').on('change', agenda);
    setTimeout(recalcula, 400);
    setInterval(marcaFatores, 1500);

    /* ---------------------------- dados vindos do XML ---------------------------- */
    $(document).on('nfc:xml-preenchido', function (ev, d) {
        $('#nfnOrigem').val('XML');
        $('#nfnBarOrigem').html('<span class="nfm-badge info">XML</span>');
        if (d && d.chave) { $('#nfnChave').val(d.chave); $('#nfnBoxChave').show(); }
        $f.find('#fornecedor, #nrNota, #dtEmissao, #Ca, #Conta, #vlrTotalNf, #vlrDespesas').addClass('nfn-xml');
        $f.find('#fornecedor_chosen .chosen-single, #Ca_chosen .chosen-single, #Conta_chosen .chosen-single').addClass('nfn-xml');
        $f.find('#sectionItem .sectionItem, #sectionFin .sectionFin').addClass('nfn-xml-row');
        $f.find('#sectionItem input, #sectionFin input').addClass('nfn-xml');
        tocados = {}; tentou = false;
        recalcula();
        mostra('conferencia');
    });
});

/* apos salvar uma conversao (modal Insert), recalcula a quantidade de estoque da linha */
jQuery(document).on('ajaxComplete', function (ev, xhr, opts) {
    if (!/\/nfc\/conversaoPrdNf$/.test(opts.url || '')) { return; }
    var key = jQuery('#UndkeyModal').val() || '';
    setTimeout(function () { jQuery('#qtdXml' + key).trigger('blur'); }, 150);
});

/* ===== Cadastro de produto pela nota: pergunta se grava em todas as bases e devolve o codigo =====
 * Mesmo servico das solicitacoes (prod.validarBases / prod.store -> ProdutoSincronizadoService).
 * Substitui o handler antigo do #btnSalvaProduto, que gravava o objeto de resposta no campo (“[object Object]”). */
(function ($) {
    var salvando = false;
    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function msg(xhr) {
        var r = (xhr && xhr.responseJSON) || {};
        if (xhr && xhr.status === 422 && r.errors) { return Object.keys(r.errors).map(function (k) { return r.errors[k].join('<br>'); }).join('<br>'); }
        return r.html || r.message || 'Não foi possível concluir a operação.';
    }
    function aviso(t, h, tipo) { return Swal.fire({ title: t, html: h, type: tipo || 'warning', icon: tipo || 'warning' }); }
    function post(rota, d) { return $.ajax({ url: (typeof url !== 'undefined' ? url : '') + rota, type: 'POST', dataType: 'json', data: d }); }

    function selecionar(codigo, key, texto) {
        var $campo = $('#Produto' + key);
        $campo.val(codigo);
        if (typeof ConsultarProduto === 'function') { ConsultarProduto(codigo, key); }
        $campo.trigger('change'); // se a linha veio de XML, o handler existente grava o vinculo fornecedor-produto
        window.schmittSwalAposModal($('#modalProd'), { type: 'success', icon: 'success', title: 'Produto selecionado', html: texto }, null, $campo);
    }

    function cadastrar() {
        if (salvando) { return; }
        var key = $('#KeyModalCadastro').val() || '';
        var d = {
            descricao: $.trim($('#descricaoModalCadastro').val()), und: $('#undModal').val(), tipo: $('#tipoModal').val(),
            mov_estoque: $('#mov_estoqueModal').val(), grupo: $('#grupo').val(), SubGrupo: $('#SubGrupo').val()
        };
        if (!d.descricao || !d.und || !d.tipo || !d.mov_estoque || !d.grupo || !d.SubGrupo) {
            aviso('Campos obrigatórios', 'Informe grupo, subgrupo, descrição, unidade, tipo e movimentação de estoque.', 'warning');
            return;
        }
        var baseAtual = String($('form#cadastro-nfc').data('base') || '');
        salvando = true;
        $('#btnSalvaProduto').prop('disabled', true);
        function liberar() { salvando = false; $('#btnSalvaProduto').prop('disabled', false); }

        post('/prod/validar-bases', $.extend({ todas_bases: 1 }, d)).then(function (r) {
            var nomes = $.map(r.bases || [], function (b) { return b.nome; }).join(', ') || 'todas as bases';
            return Swal.fire({
                title: 'Cadastrar em todas as bases?',
                html: 'O produto <b>' + esc(d.descricao) + '</b> será gravado com o <b>mesmo código</b> em: ' + esc(nomes) + '.<br><br>Para gravar apenas na empresa atual, escolha “Somente esta base”.',
                type: 'question', icon: 'question', showCancelButton: true, showCloseButton: true,
                confirmButtonText: 'Todas as bases', cancelButtonText: 'Somente esta base'
            }).then(function (res) {
                if (res && (res.value || res.isConfirmed)) { return 1; }
                if (res && (res.dismiss === 'cancel' || res.dismiss === Swal.DismissReason.cancel)) { return 0; }
                return null; // fechou: nao cadastra
            });
        }, function (xhr) { liberar(); aviso('Erro', msg(xhr), 'error'); return null; }).then(function (todas) {
            if (todas === null || todas === undefined) { liberar(); return; }
            var dados = $.extend({ todas_bases: todas }, d);
            post('/prod/validar-bases', dados).then(function (r) {
                var dup = null;
                $.each(r.bases || [], function (i, b) { if (b.duplicado && (todas === 0 || b.base === baseAtual || !baseAtual)) { if (b.base === baseAtual || !dup) { dup = b; } } });
                if (dup) {
                    liberar();
                    Swal.fire({
                        title: 'Produto já cadastrado', type: 'warning', icon: 'warning',
                        html: 'Já existe <b>' + esc(d.descricao) + '</b> com o código <b>' + esc(dup.duplicado) + '</b> (' + esc(dup.nome) + ').<br>Nenhum cadastro foi feito.',
                        showCancelButton: true, confirmButtonText: 'Usar produto ' + dup.duplicado, cancelButtonText: 'Voltar'
                    }).then(function (res) { if (res && (res.value || res.isConfirmed)) { selecionar(dup.duplicado, key, 'Código <b>' + esc(dup.duplicado) + '</b> - ' + esc(d.descricao)); } });
                    return;
                }
                if (!r.pronto) { liberar(); aviso('Cadastro bloqueado', $.map(r.erros || [], esc).join('<br>') || 'Confira os dados informados.', 'warning'); return; }
                post('/prod/store', dados).then(function (res) {
                    liberar();
                    var p = res.produto || {};
                    selecionar(p.codigo, key, 'Código <b>' + esc(p.codigo) + '</b> - ' + esc(p.descricao) + '<br>' + (todas ? 'Gravado em todas as bases.' : 'Gravado somente nesta base.'));
                }, function (xhr) { liberar(); aviso((xhr.responseJSON && xhr.responseJSON.title) || 'Erro', msg(xhr), xhr.status === 422 ? 'warning' : 'error'); });
            }, function (xhr) { liberar(); aviso('Erro', msg(xhr), 'error'); });
        });
    }

    document.addEventListener('click', function (e) {
        var b = e.target && e.target.closest ? e.target.closest('#btnSalvaProduto') : null;
        if (!b) { return; }
        e.preventDefault(); e.stopImmediatePropagation();
        cadastrar();
    }, true);
})(jQuery);

/* ===== Enter passa para o proximo campo (nao envia o formulario) ===== */
(function ($) {
    function ativo($el) {
        if ($el.is('[type=hidden],[readonly],[disabled],button,[type=button],[type=submit],[tabindex="-1"]')) { return false; }
        if ($el.is('select')) { return $el.is(':visible') || $el.next('.chosen-container').is(':visible'); }
        return $el.is(':visible');
    }
    function foco($el) {
        if (!$el || !$el.length) { return; }
        if ($el.is('select') && $el.next('.chosen-container').length) { $el.trigger('chosen:activate'); return; }
        $el[0].focus();
        if ($el.is('input:not([type=date])')) { try { $el[0].select(); } catch (e) {} }
    }
    function proximo($escopo, $atual) {
        var lista = $escopo.find('input, select, textarea').filter(function () { return ativo($(this)); });
        var i = lista.index($atual);
        return i >= 0 && i < lista.length - 1 ? lista.eq(i + 1) : null;
    }

    /* telas de nota (/nfc/novo e edicao): proximo campo da aba; no fim da aba, abre a proxima */
    $(document).on('keydown', 'form#cadastro-nfc', function (e) {
        if (e.which !== 13 || e.shiftKey || e.ctrlKey) { return; }
        var $t = $(e.target);
        if ($t.closest('.chosen-container').length) { return; }            // Enter dentro do Chosen escolhe a opcao
        if ($t.is('button, [type=button], [type=submit], a')) { return; }   // botoes seguem o comportamento normal
        if (!$t.is('input, select, textarea')) { return; }
        e.preventDefault();
        var $pane = $t.closest('.nfn-pane'), prox = proximo($pane, $t);
        if (prox) { foco(prox); return; }
        var ordem = ['dados', 'itens', 'financeiro', 'conferencia'], atual = $pane.data('pane'), n = ordem.indexOf(atual);
        if (n >= 0 && n < ordem.length - 1) {
            $(this).find('.nfn-tab[data-pane="' + ordem[n + 1] + '"]').trigger('click');
            var $novo = $(this).find('.nfn-pane[data-pane="' + ordem[n + 1] + '"]').find('input, select, textarea').filter(function () { return ativo($(this)); }).first();
            setTimeout(function () { if ($novo.length) { foco($novo); } else { $('#nfnSalvar').trigger('focus'); } }, 80);
        } else { $('#nfnSalvar').trigger('focus'); }
    });
    /* Enter no Chosen aberto ja seleciona; depois segue para o proximo campo */
    $(document).on('chosen:hiding_dropdown', 'form#cadastro-nfc select', function () { /* mantem foco no select */ });
})(jQuery);

/* ===== Varias notas por pedido: vinculo por item, validacao de saldo/preco, anexos PDF ===== */
(function ($) {
    var $f = $('form#cadastro-nfc');
    if (!$f.length) { return; }
    var BASE = (typeof url !== 'undefined' && url) ? url : '';
    var NFC_ID = $f.data('nfc') || null;

    function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
    function n3(v) { return Number(v || 0).toLocaleString('pt-BR', { maximumFractionDigits: 3 }); }
    function brl(v) { return 'R$ ' + Number(v || 0).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function post(rota, d) { return $.ajax({ url: BASE + rota, type: 'POST', dataType: 'json', data: d }); }
    function ok(r) { return r && (r.value || r.isConfirmed); }
    function msg(xhr) { var j = (xhr && xhr.responseJSON) || {}; return j.erros || [j.message || 'Falha de comunicação com o servidor.']; }
    function swalLista(titulo, lista, tipo) {
        return Swal.fire({ title: titulo, type: tipo || 'error', icon: tipo || 'error', html: '<div style="text-align:left"><ul style="padding-left:18px;margin:0">' + $.map(lista, function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></div>' });
    }

    /* ------- etiqueta do pedido na linha ------- */
    function etiqueta($row) {
        var $tag = $row.find('.nfn-ped-tag'), pi = $row.find('.nfn-pi').val(), raw = $tag.attr('data-ped');
        $row.find('.nfn-ped').toggleClass('on', !!pi);
        if (!pi) { $tag.text('').removeClass('exc'); return; }
        var d = {}; try { d = raw ? JSON.parse(raw) : {}; } catch (e) { d = {}; }
        var qtd = parseFloat($row.find('input[name="qtd[]"]').val()) || 0, t = 'PC ' + (d.nr || ('item ' + pi));
        var exc = false, tot = parseFloat($row.find('input[name="total[]"]').val()) || 0;
        if (d.pedida != null) { t += ' · pedida ' + n3(d.pedida); }
        if (d.saldo_anterior != null) {
            var pos = d.saldo_anterior - qtd; exc = pos < -0.0005;
            t += ' · saldo ' + n3(d.saldo_anterior) + ' → ' + n3(pos);
        }
        if (d.unit != null && qtd > 0 && Math.abs(tot / qtd - d.unit) > 0.01) { t += ' · valor unit. ' + brl(tot / qtd) + ' ≠ ' + brl(d.unit); exc = true; }
        $tag.text(t).toggleClass('exc', exc).attr('title', t);
    }
    function etiquetas() { $f.find('#sectionItem .sectionItem').each(function () { etiqueta($(this)); }); }
    $f.on('input change blur', 'input[name="qtd[]"], input[name="total[]"], input[name="qtdXml[]"]', function () { etiqueta($(this).closest('.sectionItem')); });
    $(document).on('nfc:xml-preenchido', function () { setTimeout(etiquetas, 150); });
    setTimeout(etiquetas, 300);

    /* ------- escolha explicita do item de pedido ------- */
    $f.on('click', '.nfn-ped', function () {
        var $row = $(this).closest('.sectionItem'), prod = $.trim($row.find('.Produto').val()), forn = $('#fornecedor').val();
        if (!forn) { Swal.fire({ title: 'Selecione o fornecedor', text: 'O vínculo usa pedidos do mesmo fornecedor da nota.', type: 'info', icon: 'info' }); return; }
        if (!prod || prod === 'error') { Swal.fire({ title: 'Informe o produto do item', text: 'O item do pedido precisa ser do mesmo produto.', type: 'info', icon: 'info' }); return; }
        var atual = $row.find('.nfn-pi').val();
        post('/nfc/pedido/candidatos', { fornecedor: forn, produtos: [prod], ca: $('#Ca').val(), nfc_id: NFC_ID }).done(function (r) {
            var lista = (r.candidatos && r.candidatos[prod]) || [], opcoes = {};
            $.each(lista, function (i, c) {
                opcoes[c.pedido_item_id] = 'Pedido ' + c.nr_pedido + (c.obra ? ' · ' + c.obra : '') + ' — pedida ' + n3(c.qtd_pedida) + ' ' + c.und + ', recebida ' + n3(c.qtd_recebida) + ', saldo ' + n3(c.saldo_anterior) + ' · R$ ' + Number(c.valor_unit).toFixed(2) + (c.cc_confere === false ? ' · outro centro de custo' : '');
            });
            if (!lista.length && !atual) { Swal.fire({ title: 'Nenhum pedido compatível', text: 'Não há pedido deste fornecedor com este produto e saldo disponível.', type: 'info', icon: 'info' }); return; }
            opcoes['0'] = 'Sem pedido (desvincular este item)';
            Swal.fire({ title: 'Vincular a item de pedido', input: 'radio', inputOptions: opcoes, inputValue: atual || '', showCancelButton: true, confirmButtonText: 'Vincular', cancelButtonText: 'Voltar',
                inputValidator: function (v) { return !v ? 'Escolha uma opção.' : null; } }).then(function (res) {
                if (!ok(res) || !res.value) { return; }
                var id = String(res.value);
                if (id === '0') { $row.find('.nfn-pi').val(''); $row.find('.nfn-pj').val(''); $row.find('.nfn-ped-tag').removeAttr('data-ped'); etiqueta($row); return; }
                var c = null; $.each(lista, function (i, x) { if (String(x.pedido_item_id) === id) { c = x; } });
                if (!c) { return; }
                $row.find('.nfn-pi').val(c.pedido_item_id); $row.find('.nfn-pj').val('');
                $row.find('.nfn-ped-tag').attr('data-ped', JSON.stringify({ id: c.pedido_item_id, nr: c.nr_pedido, pedida: c.qtd_pedida, saldo_anterior: c.saldo_anterior, unit: c.valor_unit }));
                etiqueta($row);
            });
        }).fail(function (xhr) { swalLista('Não foi possível consultar pedidos', msg(xhr)); });
    });

    /* ------- validacao antes de enviar (saldo, justificativa, preco) ------- */
    function dadosValidar() {
        var d = { fornecedor: $('#fornecedor').val(), Ca: $('#Ca').val(), nfc_id: NFC_ID, Produto: [], qtd: [], qtdXml: [], total: [], pedido_item_id: [], justificativa_excesso: [] };
        $f.find('#sectionItem .sectionItem').each(function () {
            var $r = $(this);
            d.Produto.push($r.find('input[name="Produto[]"]').val()); d.qtd.push($r.find('input[name="qtd[]"]').val()); d.qtdXml.push($r.find('input[name="qtdXml[]"]').val());
            d.total.push($r.find('input[name="total[]"]').val()); d.pedido_item_id.push($r.find('.nfn-pi').val()); d.justificativa_excesso.push($r.find('.nfn-pj').val());
        });
        return d;
    }
    function validarPedido() {
        post('/nfc/pedido/validar', dadosValidar()).done(function (r) {
            var fatais = $.grep(r.erros || [], function (e) { return !/justificativa/i.test(e); });
            if (fatais.length) { swalLista('Vínculo com o pedido inválido', fatais); return; }
            var faltam = $.grep(r.excessos || [], function (x) { return !$.trim($f.find('#sectionItem .sectionItem').eq(x.pos - 1).find('.nfn-pj').val()); });
            if (faltam.length) {
                var det = $.map(faltam, function (x) { return 'Item ' + x.pos + ' (pedido ' + x.pedido + '): ' + n3(x.qtd) + ' acima do saldo ' + n3(x.saldo) + ' (excesso ' + n3(x.excesso) + ')'; }).join('<br>');
                Swal.fire({ title: 'Quantidade acima do saldo do pedido', html: '<div style="text-align:left;font-size:13px">' + det + '</div>', input: 'textarea', inputPlaceholder: 'Justificativa (obrigatória)',
                    showCancelButton: true, confirmButtonText: 'Registrar justificativa e continuar', cancelButtonText: 'Voltar',
                    inputValidator: function (v) { return !$.trim(v) ? 'Informe a justificativa para receber acima do saldo.' : null; } }).then(function (res) {
                    if (!ok(res) || !$.trim(res.value)) { return; }
                    $.each(faltam, function (i, x) { $f.find('#sectionItem .sectionItem').eq(x.pos - 1).find('.nfn-pj').val($.trim(res.value)); });
                    validarPedido();
                });
                return;
            }
            if ((r.precos || []).length && !$f.data('precoOk')) {
                var p = $.map(r.precos, function (x) { return 'Item ' + x.pos + ' (pedido ' + x.pedido + '): pedido ' + brl(x.unit_pedido) + ' × nota ' + brl(x.unit_nota); }).join('<br>');
                Swal.fire({ title: 'Valor unitário divergente do pedido', html: '<div style="text-align:left;font-size:13px">' + p + '<br><br>A nota será gravada e o pedido ficará marcado como <b>Divergente</b>.</div>', type: 'warning', icon: 'warning',
                    showCancelButton: true, confirmButtonText: 'Gravar mesmo assim', cancelButtonText: 'Voltar' }).then(function (res) {
                    if (ok(res)) { $f.data('precoOk', true); enviar(); }
                });
                return;
            }
            enviar();
        }).fail(function (xhr) { swalLista('Falha ao validar o vínculo com o pedido', msg(xhr)); });
    }
    function enviar() { $f.data('pedOk', true); $f.trigger('submit'); }
    window.nfnPedidoGuard = function (ev) {
        if ($f.data('pedOk')) { $f.removeData('pedOk').removeData('precoOk'); return; }
        var temVinculo = $f.find('.nfn-pi').filter(function () { return $(this).val(); }).length > 0;
        if (!temVinculo) { return; }
        ev.preventDefault(); ev.stopImmediatePropagation();
        validarPedido();
    };

    /* erros devolvidos pelo servidor ao gravar */
    $(document).ajaxError(function (e, xhr, opts) {
        if (!/\/nfc\/(store|edit)/.test(opts.url || '')) { return; }
        var j = xhr.responseJSON;
        if (j && j.erros) { swalLista('A nota não foi gravada', j.erros); }
    });

    /* ------- anexos PDF/DANFE (nota ja gravada) ------- */
    var $ax = $('#nfnAnexos');
    if ($ax.length && NFC_ID) {
        var carregar = function () {
            $.getJSON(BASE + '/nfc/anexos/' + NFC_ID).done(function (r) {
                $('#nfnAnexosLista').html(r.anexos.length ? $.map(r.anexos, function (a) {
                    return '<div class="nfn-anexo"><i class="far fa-file-pdf"></i> <a href="' + BASE + '/nfc/anexo/baixar/' + a.id + '" target="_blank">' + esc(a.nome_original) + '</a> <small>' + Math.round(a.tamanho / 1024) + ' KB</small>' +
                        '<button type="button" class="nfn-anexo-x" data-id="' + a.id + '" title="Remover"><i class="fas fa-times"></i></button></div>';
                }).join('') : '<div class="nfn-dica">Nenhum PDF anexado. O XML fiscal é importado em "Importar XML", não como anexo.</div>');
            });
        };
        $('#nfnAnexoBtn').on('click', function () { $('#nfnAnexoFile').val('').trigger('click'); });
        $('#nfnAnexoFile').on('change', function () {
            if (!this.files.length) { return; }
            var fd = new FormData(); $.each(this.files, function (i, f) { fd.append('arquivos[]', f); });
            $.ajax({ url: BASE + '/nfc/anexos/' + NFC_ID, type: 'POST', data: fd, processData: false, contentType: false, dataType: 'json' }).done(function (r) {
                carregar();
                if (r.erros && r.erros.length) { swalLista(r.salvos + ' PDF(s) anexado(s)', r.erros, 'warning'); }
                else { Swal.fire({ title: r.salvos + ' PDF(s) anexado(s)', type: 'success', icon: 'success', timer: 1500 }); }
            }).fail(function (xhr) { swalLista('Anexo não enviado', msg(xhr)); });
        });
        $ax.on('click', '.nfn-anexo-x', function () {
            var id = $(this).data('id');
            Swal.fire({ title: 'Remover o PDF?', text: 'O XML fiscal e a nota não são afetados.', type: 'question', icon: 'question', showCancelButton: true, confirmButtonText: 'Remover', cancelButtonText: 'Voltar' }).then(function (r) {
                if (ok(r)) { post('/nfc/anexo/excluir', { id: id }).done(carregar); }
            });
        });
        carregar();
    }
})(jQuery);
