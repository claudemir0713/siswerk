// Auditoria de sincronizacao de produtos e contas entre as tres bases.
// A checagem e somente leitura; o unico POST e "Gerar na base", sempre confirmado por Swal.
$(function () {
    var $raiz = $('#auditoria-sincronizacao');
    if (!$raiz.length) return;

    var URL_CHECAR = $raiz.data('checar'), URL_DETALHE = $raiz.data('detalhe'), URL_GERAR = $raiz.data('gerar');
    var URL_LOTE_PREVIA = $raiz.data('lote-previa'), URL_LOTE_GERAR = $raiz.data('lote-gerar');
    var BASES = $raiz.data('bases') || {}, SITUACOES = $raiz.data('situacoes') || {};
    var LIMITE_LINHAS = 500;
    var dados = {produtos: null, contas: null};
    var ativo = 'produtos';
    var $modal = $('#aud-modal-detalhe'), $modalLote = $('#aud-modal-lote');

    // O layout tem barra do topo em z-index 1200: modais no body, acima dela.
    $modal.add($modalLote).appendTo('body').on('show.bs.modal', function () {
        setTimeout(function () { $('.modal-backdrop').last().css('z-index', 1250); }, 0);
    });

    function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
    function nomeBase(base) { return BASES[base] || base; }
    function token() { return $('meta[name="csrf-token"]').attr('content'); }
    function painel(tipo) { return $('.aud-panel[data-tipo="' + tipo + '"]'); }
    function rotuloTipo(tipo) { return tipo === 'produtos' ? 'Produto' : 'Conta'; }

    function mensagemErro(xhr, padrao) {
        var r = xhr && xhr.responseJSON;
        if (r && r.errors) return Object.keys(r.errors).map(function (k) { return esc(r.errors[k].join(' ')); }).join('<br>');
        return (r && r.html) || padrao;
    }

    // ------------------------------------------------------------ checagem

    function checar(tipo) {
        var $p = painel(tipo);
        $p.find('tbody').html('<tr><td colspan="' + (4 + Object.keys(BASES).length) + '" class="aud-vazio"><i class="fas fa-spinner fa-spin"></i> Checando as três bases...</td></tr>');
        return $.getJSON(URL_CHECAR, {tipo: tipo}).done(function (r) {
            dados[tipo] = r;
            renderizar(tipo);
        }).fail(function (xhr) {
            $p.find('tbody').html('<tr><td colspan="' + (4 + Object.keys(BASES).length) + '" class="aud-vazio">Não foi possível executar a checagem.</td></tr>');
            Swal.fire({type: 'error', title: 'Erro', html: mensagemErro(xhr, 'Não foi possível executar a checagem.')});
        });
    }

    function checarTudo() {
        var $btn = $('#aud-executar').prop('disabled', true);
        $.when(checar('produtos'), checar('contas')).always(function () { $btn.prop('disabled', false); });
    }

    function resumo(tipo) {
        var r = {};
        Object.keys(SITUACOES).forEach(function (s) { r[s] = 0; });
        ((dados[tipo] && dados[tipo].linhas) || []).forEach(function (l) { r[l.status]++; });
        return r;
    }

    function atualizarResumo() {
        var r = resumo(ativo), filtroStatus = painel(ativo).find('.aud-f-status').val();
        $('.aud-card').each(function () {
            var s = $(this).data('status');
            $(this).toggleClass('selecionado', filtroStatus === s).find('.aud-num').text(dados[ativo] ? (r[s] || 0).toLocaleString('pt-BR') : '—');
        });
        ['produtos', 'contas'].forEach(function (tipo) {
            if (!dados[tipo]) return;
            var x = resumo(tipo), pend = x.divergente + x.faltando + x.duplicado + x.erro_leitura;
            $('.aud-tab[data-tipo="' + tipo + '"] .aud-tab-count').text(pend ? pend.toLocaleString('pt-BR') : '');
        });

        var erros = [];
        ['produtos', 'contas'].forEach(function (tipo) {
            var e = dados[tipo] && dados[tipo].erros_leitura;
            if (e) Object.keys(e).forEach(function (b) { if (erros.indexOf(esc(e[b])) === -1) erros.push(esc(e[b])); });
        });
        $('#aud-erros-leitura').toggle(erros.length > 0).html(erros.length ? '<i class="fas fa-exclamation-triangle"></i> <b>Erro de leitura:</b> ' + erros.join('<br>') : '');
    }

    function filtrar(tipo) {
        var $p = painel(tipo);
        var codigo = $.trim($p.find('.aud-f-codigo').val()).replace(/^0+(?=\d)/, '');
        var texto = $.trim($p.find('.aud-f-descricao').val()).toLowerCase();
        var status = $p.find('.aud-f-status').val();
        return dados[tipo].linhas.filter(function (l) {
            if (codigo && String(l.codigo).indexOf(codigo) === -1) return false;
            if (texto && String(l.descricao).toLowerCase().indexOf(texto) === -1) return false;
            if (status === 'pendencias') return l.status !== 'sincronizado';
            return !status || l.status === status;
        });
    }

    function celulaPresenca(l, base) {
        var p = l.presenca[base], dup = l.duplicados[base];
        var h = p === null ? '<span class="aud-leitura" title="Erro de leitura">?</span>' : p ? '<span class="aud-sim">✓</span>' : '<span class="aud-nao">—</span>';
        if (dup && dup.length) h += '<span class="aud-dup" title="Mesma descrição com outro código nesta base">+ cód. ' + dup.map(esc).join(', ') + '</span>';
        return h;
    }

    function botoesGerar(tipo, l, classeExtra) {
        if (l.status !== 'faltando') return '';
        return Object.keys(l.geracao).map(function (base) {
            var g = l.geracao[base];
            return '<button type="button" class="aud-action aud-gerar ' + (classeExtra || '') + '" data-tipo="' + tipo + '" data-codigo="' + l.codigo + '" data-base="' + esc(base) + '"' +
                (g.permitido ? '' : ' disabled title="' + esc(g.motivo) + '"') + '>Gerar na ' + esc(nomeBase(base)) + '</button>';
        }).join('');
    }

    function htmlLinha(tipo, l) {
        var cols = Object.keys(BASES).map(function (b) { return '<td class="aud-center">' + celulaPresenca(l, b) + '</td>'; }).join('');
        var situacao = l.status === 'faltando' ? 'Faltando na ' + l.faltando.map(nomeBase).join(' e ') : l.situacao;
        return '<tr data-codigo="' + l.codigo + '"><td>' + esc(l.codigo) + '</td><td>' + esc(l.descricao) + '</td>' + cols +
            '<td><span class="aud-status is-' + l.status + '">' + esc(situacao) + '</span></td>' +
            '<td class="aud-center aud-acoes"><button type="button" class="aud-action aud-ver" data-tipo="' + tipo + '" data-codigo="' + l.codigo + '">' +
            (l.status === 'sincronizado' ? 'Ver detalhes' : 'Ver diferenças') + '</button>' + botoesGerar(tipo, l) + '</td></tr>';
    }

    function renderizar(tipo) {
        var $p = painel(tipo);
        if (!dados[tipo]) return;
        var linhas = filtrar(tipo), visiveis = linhas.slice(0, LIMITE_LINHAS);
        $p.find('tbody').html(visiveis.length ? visiveis.map(function (l) { return htmlLinha(tipo, l); }).join('')
            : '<tr><td colspan="' + (4 + Object.keys(BASES).length) + '" class="aud-vazio">Nenhum registro para o filtro informado.</td></tr>');
        $p.find('.aud-contagem').text(linhas.length > LIMITE_LINHAS
            ? 'Mostrando ' + LIMITE_LINHAS + ' de ' + linhas.length.toLocaleString('pt-BR') + ' registros. Refine o filtro para ver os demais.'
            : 'Mostrando ' + linhas.length.toLocaleString('pt-BR') + ' de ' + dados[tipo].linhas.length.toLocaleString('pt-BR') + ' registros');
        $p.find('.aud-checado').text('Última checagem: ' + dados[tipo].checado_em);
        atualizarBarraLote(tipo);
        if (tipo === ativo) atualizarResumo();
    }

    function substituirLinha(tipo, linha) {
        if (!dados[tipo]) return;
        var lista = dados[tipo].linhas, i;
        for (i = 0; i < lista.length; i++) if (lista[i].codigo === linha.codigo) { lista[i] = linha; break; }
        renderizar(tipo);
        painel(tipo).find('tr[data-codigo="' + linha.codigo + '"]').addClass('aud-gerado');
    }

    // ------------------------------------------------------------ detalhes

    function htmlComparacao(d) {
        var bases = Object.keys(d.bases);
        var h = '<div class="aud-th">Campo</div>' + bases.map(function (b) { return '<div class="aud-th">' + esc(d.bases[b]) + '</div>'; }).join('');
        d.campos.forEach(function (c) {
            h += '<div>' + esc(c.rotulo) + '</div>';
            bases.forEach(function (b) {
                var v = c.valores[b];
                if (d.linha.presenca[b] === null) h += '<div class="aud-absent">Erro de leitura</div>';
                else if (v === null) h += '<div class="aud-absent">Não cadastrado</div>';
                else h += '<div class="' + (c.diferente ? 'aud-diff' : '') + '">' + esc(v) + '</div>';
            });
        });
        return h;
    }

    function notaDetalhe(d) {
        var l = d.linha, partes = [];
        if (l.status === 'duplicado') {
            partes.push('<b>Possível duplicado:</b> ' + Object.keys(l.duplicados).map(function (b) {
                return esc(nomeBase(b)) + ' tem a mesma descrição no código ' + l.duplicados[b].map(esc).join(', ');
            }).join('; ') + '. A geração fica bloqueada.');
        }
        if (l.status === 'divergente') partes.push('<b>Dados divergentes</b> nos campos destacados. A geração fica bloqueada até as bases ficarem iguais.');
        if (l.status === 'erro_leitura') partes.push('<b>Erro de leitura</b> em alguma base. A geração fica bloqueada.');
        if (l.status === 'faltando') {
            Object.keys(l.geracao).forEach(function (b) {
                var g = l.geracao[b];
                partes.push(g.permitido
                    ? 'Pode ser gerado na <b>' + esc(nomeBase(b)) + '</b> com os dados de <b>' + esc(nomeBase(l.origem)) + '</b>, porque as bases existentes são iguais.'
                    : esc(g.motivo));
            });
        }
        partes.push('A comparação é somente para consulta. Nenhum dado é alterado sem a sua confirmação.');
        return {html: partes.join('<br>'), bloqueio: l.status !== 'sincronizado' && l.status !== 'faltando'};
    }

    function abrirDetalhe(tipo, codigo) {
        $.getJSON(URL_DETALHE, {tipo: tipo, codigo: codigo}).done(function (d) {
            preencherModal(d);
            $modal.modal('show');
        }).fail(function (xhr) {
            Swal.fire({type: 'error', title: 'Erro', html: mensagemErro(xhr, 'Não foi possível carregar a comparação.')});
        });
    }

    function preencherModal(d) {
        var l = d.linha, nota = notaDetalhe(d);
        $modal.data('detalhe', d);
        $('#aud-modal-titulo').text(rotuloTipo(d.tipo) + ' ' + d.codigo + ' - Comparação');
        $modal.find('.aud-modal-status').html('<span class="aud-status is-' + l.status + '">' + esc(l.situacao) + '</span>');
        $modal.find('.aud-compare').html(htmlComparacao(d));
        $modal.find('.aud-modalnote').toggleClass('is-bloqueio', nota.bloqueio).html(nota.html);
        $modal.find('.aud-modal-acoes').html(botoesGerar(d.tipo, l, 'aud-gerar-modal'));
    }

    // ------------------------------------------------------------ geracao

    function opcoesConfirmacao(tipo, codigo, base) {
        var l = (dados[tipo] && dados[tipo].linhas.filter(function (x) { return x.codigo === codigo; })[0]) || ($modal.data('detalhe') || {}).linha;
        var descricao = l ? l.descricao : '', origem = l && l.origem ? nomeBase(l.origem) : '';
        return {
            type: 'question',
            title: 'Gerar cadastro na ' + esc(nomeBase(base)) + '?',
            html: 'O registro será criado <b>somente</b> na base em que está faltando. Nenhum dado existente será sobrescrito.' +
                '<table class="aud-swal-tabela"><tr><td>' + rotuloTipo(tipo) + '</td><td>' + esc(descricao) + '</td></tr>' +
                '<tr><td>Código</td><td>' + esc(codigo) + ' (mesmo código)</td></tr>' +
                '<tr><td>Origem dos dados</td><td>' + esc(origem) + '</td></tr>' +
                '<tr><td>Destino</td><td>' + esc(nomeBase(base)) + '</td></tr></table>',
            showCancelButton: true,
            confirmButtonText: 'Confirmar e gerar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#159447',
            focusCancel: true
        };
    }

    function executarGeracao(tipo, codigo, base) {
        Swal.fire({type: 'info', title: 'Gerando na ' + esc(nomeBase(base)) + '...', allowOutsideClick: false, onOpen: function () { Swal.showLoading(); }});
        $.ajax({
            url: URL_GERAR,
            type: 'POST',
            dataType: 'json',
            data: {_token: token(), tipo: tipo, codigo: codigo, base: base}
        }).done(function (r) {
            substituirLinha(tipo, r.linha);
            $modal.data('detalhe', r.detalhe);
            Swal.fire({type: 'success', title: r.title, html: r.html + '<br><br>Situação após a nova checagem: <b>' + esc(r.linha.situacao) + '</b>.'});
        }).fail(function (xhr) {
            var r = xhr.responseJSON || {};
            Swal.fire({type: r.type || 'error', title: r.title || 'Erro', html: mensagemErro(xhr, 'Não foi possível gerar o cadastro.')});
            // A situacao pode ter mudado desde a checagem: relê o registro.
            $.getJSON(URL_DETALHE, {tipo: tipo, codigo: codigo}).done(function (d) { substituirLinha(tipo, d.linha); });
        });
    }

    // ------------------------------------------------------------ geracao em lote
    // Previa (GET) -> selecao no modal -> confirmacao -> POST unico; o servidor grava um por vez
    // e revalida cada item, inclusive os bloqueados escolhidos "com aviso".

    var loteOcupado = false, previa = null, LIMITE_RESUMO = 300;
    var CATEGORIAS = {
        duplicado: 'Possível duplicado',
        divergente: 'Dados divergentes',
        dependencia: 'Dependência faltante',
        conversao_orfa: 'Conversões órfãs',
        erro_leitura: 'Erro de leitura'
    };

    function contarFaltantes(tipo) {
        var c = {liberados: 0, bloqueados: 0};
        ((dados[tipo] && dados[tipo].linhas) || []).forEach(function (l) {
            Object.keys(l.geracao || {}).forEach(function (b) {
                if (l.status === 'faltando' && l.geracao[b].permitido) c.liberados++; else c.bloqueados++;
            });
        });
        return c;
    }

    function atualizarBarraLote(tipo) {
        var $p = painel(tipo), c = contarFaltantes(tipo);
        $p.find('.aud-lote-info').html(!dados[tipo] ? '—' : (c.liberados + c.bloqueados)
            ? '<b>' + c.liberados.toLocaleString('pt-BR') + '</b> faltante(s) liberado(s) para gerar · <b>' + c.bloqueados.toLocaleString('pt-BR') + '</b> bloqueado(s).'
            : 'Nenhum registro faltando nesta aba.');
        $p.find('.aud-btn-lote').prop('disabled', loteOcupado || !dados[tipo] || !(c.liberados + c.bloqueados));
    }

    // Impede duplo clique: enquanto houver prévia carregando ou lote em andamento, nada dispara de novo.
    function travarLote(sim) {
        loteOcupado = sim;
        ['produtos', 'contas'].forEach(atualizarBarraLote);
        $('#aud-executar').prop('disabled', sim);
    }

    function abrirPreviaLote(tipo) {
        if (loteOcupado) return;
        var $btn = painel(tipo).find('.aud-btn-lote'), original = $btn.html();
        travarLote(true);
        $btn.html('<i class="fas fa-spinner fa-spin"></i> Montando prévia...');
        $.getJSON(URL_LOTE_PREVIA, {tipo: tipo}).done(function (r) {
            previa = r;
            preencherPreviaLote(r);
            $modalLote.modal('show');
        }).fail(function (xhr) {
            Swal.fire({type: 'error', title: 'Erro', html: mensagemErro(xhr, 'Não foi possível montar a prévia do lote.')});
        }).always(function () {
            $btn.html(original);
            travarLote(false);
        });
    }

    function htmlCategorias(categorias) {
        return categorias.map(function (c) { return '<span class="aud-lote-cat is-' + esc(c) + '">' + esc(CATEGORIAS[c] || c) + '</span>'; }).join(' ');
    }

    function htmlOrigemBloqueado(i, n) {
        if (!i.selecionavel) return '—';
        if (!i.exige_origem) return esc(i.origens[0].nome);
        return '<select class="aud-lote-origem" data-i="' + n + '"><option value="">Escolha a origem...</option>' + i.origens.map(function (o) {
            return '<option value="' + esc(o.base) + '"' + (o.permitido ? '' : ' disabled') + '>' + esc(o.nome) + (o.permitido ? '' : ' (falta dependência)') + '</option>';
        }).join('') + '</select>';
    }

    function preencherPreviaLote(r) {
        $('#aud-lote-titulo').text('Gerar todos os faltantes - ' + (r.tipo === 'produtos' ? 'Produtos' : 'Contas'));
        $modalLote.find('.aud-lote-rotulo').text(r.tipo === 'produtos' ? 'Descrição' : 'Conta');
        $modalLote.find('.aud-lote-liberados').html(r.liberados.length ? r.liberados.map(function (i, n) {
            return '<tr><td class="aud-center"><input type="checkbox" class="aud-lote-item" data-i="' + n + '" checked></td><td>' + esc(i.codigo) + '</td><td>' + esc(i.descricao) + '</td>' +
                '<td>' + esc(i.origem_nome) + '</td><td><b>' + esc(i.base_nome) + '</b></td></tr>';
        }).join('') : '<tr><td colspan="5" class="aud-vazio">Nenhum registro liberado para gerar.</td></tr>');
        $modalLote.find('.aud-lote-bloqueados').html(r.bloqueados.length ? r.bloqueados.map(function (i, n) {
            return '<tr class="' + (i.selecionavel ? 'aud-lote-aviso' : 'aud-lote-impedido') + '">' +
                '<td class="aud-center"><input type="checkbox" class="aud-lote-bloq" data-i="' + n + '"' + (i.selecionavel ? ' title="Gerar com aviso"' : ' disabled title="Não pode ser gerado: ' + esc(i.motivo) + '"') + '></td>' +
                '<td>' + esc(i.codigo) + '</td><td>' + esc(i.descricao) + '</td><td><b>' + esc(i.base_nome) + '</b></td>' +
                '<td>' + htmlOrigemBloqueado(i, n) + '</td>' +
                '<td>' + htmlCategorias(i.categorias) + (i.selecionavel ? '' : ' <span class="aud-lote-cat is-impede">Impede a geração</span>') + '<div class="aud-lote-motivo">' + esc(i.motivo) + '</div></td></tr>';
        }).join('') : '<tr><td colspan="6" class="aud-vazio">Nenhum registro bloqueado.</td></tr>');
        $modalLote.find('.aud-lote-cont-liberados').text(r.liberados.length.toLocaleString('pt-BR'));
        $modalLote.find('.aud-lote-cont-bloqueados').text(r.bloqueados.length.toLocaleString('pt-BR'));
        $modalLote.find('.aud-lote-erro').empty();
        atualizarSelecaoLote();
    }

    /** {normais, aviso, semOrigem}: itens do POST (com a referencia da previa em .ref). */
    function selecionadosLote() {
        var sel = {normais: [], aviso: [], semOrigem: []};
        if (!previa) return sel;
        $modalLote.find('.aud-lote-item:checked').each(function () {
            var i = previa.liberados[$(this).data('i')];
            sel.normais.push({codigo: i.codigo, base: i.base, origem: i.origem, com_aviso: false, ref: i});
        });
        $modalLote.find('.aud-lote-bloq:checked').each(function () {
            var n = $(this).data('i'), i = previa.bloqueados[n];
            var origem = i.exige_origem ? $modalLote.find('.aud-lote-origem[data-i="' + n + '"]').val() : i.origem;
            if (!origem) { sel.semOrigem.push(n); return; }
            sel.aviso.push({codigo: i.codigo, base: i.base, origem: origem, com_aviso: true, ref: i});
        });
        return sel;
    }

    function marcarTodos($todos, total, n) {
        $todos.prop({checked: total > 0 && n === total, indeterminate: n > 0 && n < total, disabled: !total});
    }

    function atualizarSelecaoLote() {
        var sel = selecionadosLote(), nAviso = sel.aviso.length + sel.semOrigem.length, n = sel.normais.length + nAviso;
        var $bloq = $modalLote.find('.aud-lote-bloq').not(':disabled');
        marcarTodos($modalLote.find('.aud-lote-todos'), previa ? previa.liberados.length : 0, sel.normais.length);
        marcarTodos($modalLote.find('.aud-lote-todos-bloq'), $bloq.length, nAviso);
        $modalLote.find('.aud-lote-bloq').each(function () { $(this).closest('tr').toggleClass('aud-lote-marcado', this.checked); });
        $modalLote.find('.aud-lote-selecionados').html(n.toLocaleString('pt-BR') + ' selecionado(s)' +
            (nAviso ? ': ' + sel.normais.length.toLocaleString('pt-BR') + ' liberado(s) + <b class="aud-lote-txt-aviso">' + nAviso.toLocaleString('pt-BR') + ' bloqueado(s) com aviso</b>' : ''));
        if (!sel.semOrigem.length) {
            $modalLote.find('.aud-lote-erro').empty();
            $modalLote.find('.aud-lote-origem').removeClass('is-invalid');
        }
        // Desabilitado somente com a seleção vazia.
        $modalLote.find('.aud-lote-confirmar').prop('disabled', !n).html('<i class="fas fa-play"></i> Gerar selecionados (' + n.toLocaleString('pt-BR') + ')');
    }

    function tabelaDestinos(itens) {
        var porBase = {};
        itens.forEach(function (i) { porBase[i.ref.base_nome] = (porBase[i.ref.base_nome] || 0) + 1; });
        return '<table class="aud-swal-tabela">' + Object.keys(porBase).map(function (b) {
            return '<tr><td>Destino ' + esc(b) + '</td><td>' + porBase[b].toLocaleString('pt-BR') + ' registro(s)</td></tr>';
        }).join('') + '</table>';
    }

    function confirmacaoLote(tipo, sel) {
        var itens = sel.normais.concat(sel.aviso), total = itens.length.toLocaleString('pt-BR');
        var opcoes = {
            showCancelButton: true,
            cancelButtonText: 'Voltar à prévia',
            focusCancel: true
        };
        if (!sel.aviso.length) {
            return $.extend(opcoes, {
                type: 'question',
                title: 'Gerar ' + total + ' registro(s)?',
                html: 'Cada ' + (tipo === 'produtos' ? 'produto' : 'conta') + ' será criado <b>somente</b> na base em que está faltando, com o mesmo código. Nenhum dado existente será sobrescrito.' + tabelaDestinos(itens),
                confirmButtonText: 'Confirmar e gerar',
                confirmButtonColor: '#159447'
            });
        }

        // Aviso reforçado: há registros bloqueados no lote.
        var conta = function (c) { return sel.aviso.filter(function (i) { return i.ref.categorias.indexOf(c) !== -1; }).length; };
        var dup = conta('duplicado'), div = conta('divergente');
        return $.extend(opcoes, {
            type: 'warning',
            title: 'Atenção: ' + sel.aviso.length.toLocaleString('pt-BR') + ' registro(s) bloqueado(s) selecionado(s)',
            html: 'Serão gerados <b>' + total + '</b> registro(s); <b class="aud-lote-txt-aviso">' + sel.aviso.length.toLocaleString('pt-BR') + '</b> estavam bloqueados e serão gerados <b>com aviso</b>.' +
                '<ul class="aud-swal-riscos">' +
                (dup ? '<li><b>' + dup.toLocaleString('pt-BR') + ' possível(is) duplicado(s):</b> a mesma descrição já existe com outro código. O cadastro pode ficar duplicado na base de destino.</li>' : '') +
                (div ? '<li><b>' + div.toLocaleString('pt-BR') + ' com dados divergentes:</b> os dados serão copiados exatamente da base de origem escolhida. As bases que já têm o código continuam diferentes entre si.</li>' : '') +
                '<li>Nenhum código existente no destino será sobrescrito. Dependência faltante e conversões órfãs continuam impedindo a geração.</li></ul>' +
                tabelaDestinos(itens),
            input: 'checkbox',
            inputValue: 0,
            inputPlaceholder: 'Entendo os riscos e quero gerar os registros bloqueados selecionados',
            inputValidator: function (marcado) { return marcado ? undefined : 'Marque a confirmação para continuar.'; },
            confirmButtonText: 'Gerar mesmo assim',
            confirmButtonColor: '#d97706'
        });
    }

    function executarLote(tipo, itens, retirados) {
        Swal.fire({
            type: 'info',
            title: 'Gerando ' + itens.length.toLocaleString('pt-BR') + ' registro(s)...',
            html: 'Os registros são gravados um por vez. Não feche esta página.',
            allowOutsideClick: false,
            allowEscapeKey: false,
            onOpen: function () { Swal.showLoading(); }
        });
        // JSON no corpo: lotes grandes nao esbarram no max_input_vars do PHP.
        $.ajax({
            url: URL_LOTE_GERAR,
            type: 'POST',
            dataType: 'json',
            contentType: 'application/json; charset=UTF-8',
            headers: {'X-CSRF-TOKEN': token()},
            data: JSON.stringify({tipo: tipo, itens: itens.map(function (i) { return {codigo: i.codigo, base: i.base, origem: i.origem || null, com_aviso: i.com_aviso}; })})
        }).done(function (r) {
            Swal.fire(resumoLote(r, retirados));
        }).fail(function (xhr) {
            var r = xhr.responseJSON || {};
            Swal.fire({type: r.type || 'error', title: r.title || 'Erro', html: mensagemErro(xhr, 'Não foi possível concluir a geração em lote.') + '<br><br>A auditoria foi atualizada; confira o que já foi gerado.'});
        }).always(function () {
            previa = null;
            travarLote(false);
            checar(tipo);
        });
    }

    function secaoResumo(titulo, classe, itens, linha) {
        if (!itens.length) return '';
        var h = itens.slice(0, LIMITE_RESUMO).map(function (i) { return '<li>' + linha(i) + '</li>'; }).join('');
        if (itens.length > LIMITE_RESUMO) h += '<li><i>... e mais ' + (itens.length - LIMITE_RESUMO).toLocaleString('pt-BR') + '.</i></li>';
        return '<div class="aud-lote-resumo ' + classe + '"><b>' + titulo + ' (' + itens.length.toLocaleString('pt-BR') + ')</b><ul>' + h + '</ul></div>';
    }

    function resumoLote(r, retirados) {
        var g = r.gerados.length, ga = r.gerados_aviso.length, ng = r.nao_gerados.length, ns = r.nao_selecionados.length, er = r.erros.length;
        var comMotivo = function (i) { return '<b>' + esc(i.codigo) + ' → ' + esc(i.base_nome) + ':</b> ' + esc(i.motivo); };
        var html = '<table class="aud-swal-tabela">' +
            '<tr><td>Gerados normalmente</td><td><b class="aud-sim">' + g.toLocaleString('pt-BR') + '</b></td></tr>' +
            '<tr><td>Gerados com aviso</td><td><b class="aud-lote-txt-aviso">' + ga.toLocaleString('pt-BR') + '</b></td></tr>' +
            '<tr><td>Não gerados (recusados na revalidação)</td><td><b>' + ng.toLocaleString('pt-BR') + '</b></td></tr>' +
            '<tr><td>Erros</td><td><b class="aud-nao">' + er.toLocaleString('pt-BR') + '</b></td></tr>' +
            (ns ? '<tr><td>Bloqueados não selecionados</td><td>' + ns.toLocaleString('pt-BR') + '</td></tr>' : '') +
            (retirados ? '<tr><td>Liberados retirados do lote</td><td>' + retirados.toLocaleString('pt-BR') + '</td></tr>' : '') + '</table>';
        html += secaoResumo('Erros e motivos (gravação desfeita)', 'is-erro', r.erros, comMotivo);
        html += secaoResumo('Não gerados e motivos', '', r.nao_gerados, comMotivo);
        html += secaoResumo('Gerados com aviso', 'is-aviso', r.gerados_aviso, function (i) {
            return esc(i.codigo) + ' - ' + esc(i.descricao) + ' → <b>' + esc(i.base_nome) + '</b> (origem ' + esc(i.origem_nome) + ') ' + htmlCategorias(i.avisos);
        });
        html += secaoResumo('Gerados normalmente', '', r.gerados, function (i) { return esc(i.codigo) + ' - ' + esc(i.descricao) + ' → <b>' + esc(i.base_nome) + '</b>'; });
        html += secaoResumo('Bloqueados não selecionados', '', r.nao_selecionados, comMotivo);
        return {
            type: er || ga ? 'warning' : (g ? 'success' : 'info'),
            title: er ? 'Geração concluída com erros' : (g + ga ? 'Geração concluída' : 'Nenhum registro gerado'),
            html: html,
            width: 800
        };
    }

    $(document).on('click', '.aud-btn-lote', function () { abrirPreviaLote($(this).data('tipo')); });
    $modalLote.on('change', '.aud-lote-item, .aud-lote-bloq', atualizarSelecaoLote);
    $modalLote.on('change', '.aud-lote-todos', function () {
        $modalLote.find('.aud-lote-item').prop('checked', this.checked);
        atualizarSelecaoLote();
    });
    $modalLote.on('change', '.aud-lote-todos-bloq', function () {
        $modalLote.find('.aud-lote-bloq').not(':disabled').prop('checked', this.checked);
        atualizarSelecaoLote();
    });
    // Escolher a origem já marca o registro.
    $modalLote.on('change', '.aud-lote-origem', function () {
        if ($(this).val()) $modalLote.find('.aud-lote-bloq[data-i="' + $(this).data('i') + '"]').prop('checked', true);
        $(this).removeClass('is-invalid');
        atualizarSelecaoLote();
    });
    $modalLote.on('click', '.aud-lote-confirmar', function () {
        if (loteOcupado || !previa) return;
        var sel = selecionadosLote(), itens = sel.normais.concat(sel.aviso), tipo = previa.tipo;
        if (!itens.length && !sel.semOrigem.length) return;

        // Divergente sem origem: avisa no próprio modal (sem Swal por cima dele).
        if (sel.semOrigem.length) {
            var $selects = $(sel.semOrigem.map(function (n) { return $modalLote.find('.aud-lote-origem[data-i="' + n + '"]')[0]; })).addClass('is-invalid');
            $modalLote.find('.aud-lote-erro').text('Escolha a base de origem para ' + sel.semOrigem.length + ' registro(s) com dados divergentes.');
            if ($selects[0]) $selects[0].scrollIntoView({block: 'center'});
            return;
        }

        var retirados = previa.liberados.length - sel.normais.length;
        travarLote(true);
        // Fecha o modal (e o backdrop) antes da confirmação: o Swal nunca fica atrás dele.
        schmittSwalAposModal($modalLote, confirmacaoLote(tipo, sel), function (resultado) {
            if (resultado && resultado.value) { executarLote(tipo, itens, retirados); return; }
            travarLote(false);
            $modalLote.modal('show'); // volta para a prévia com a mesma seleção
        });
    });

    // ------------------------------------------------------------ eventos

    $(document).on('click', '.aud-ver', function () {
        abrirDetalhe($(this).data('tipo'), parseInt($(this).data('codigo'), 10));
    });

    $(document).on('click', '.aud-gerar', function () {
        var $b = $(this), tipo = $b.data('tipo'), codigo = parseInt($b.data('codigo'), 10), base = String($b.data('base'));
        if ($b.prop('disabled')) return;
        var aoConfirmar = function (resultado) { if (resultado && resultado.value) executarGeracao(tipo, codigo, base); };

        // Dentro do modal: fecha o modal e o backdrop antes de abrir a confirmacao.
        if ($b.hasClass('aud-gerar-modal')) schmittSwalAposModal($modal, opcoesConfirmacao(tipo, codigo, base), aoConfirmar);
        else Swal.fire(opcoesConfirmacao(tipo, codigo, base)).then(aoConfirmar);
    });

    $('.aud-tab').on('click', function () {
        ativo = $(this).data('tipo');
        $('.aud-tab').removeClass('active');
        $(this).addClass('active');
        $('.aud-panel').removeClass('active');
        painel(ativo).addClass('active');
        atualizarResumo();
    });

    $('.aud-card').on('click', function () {
        var $s = painel(ativo).find('.aud-f-status'), status = $(this).data('status');
        $s.val($s.val() === status ? '' : status);
        renderizar(ativo);
    });

    $('.aud-filters').on('submit', function () { renderizar($(this).closest('.aud-panel').data('tipo')); });
    $('.aud-f-status').on('change', function () { renderizar($(this).closest('.aud-panel').data('tipo')); });
    $('.aud-btn-limpar').not('[data-dismiss]').on('click', function () {
        var $p = $(this).closest('.aud-panel');
        $p.find('.aud-f-codigo, .aud-f-descricao').val('');
        $p.find('.aud-f-status').val('');
        renderizar($p.data('tipo'));
    });
    $('#aud-executar').on('click', checarTudo);

    checarTudo();
});
