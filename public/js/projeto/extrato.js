/* Saldo Bancário — importar extrato (OFX/PDF): analisa, concilia o que já existe e lança (tarifas...) o que falta, sem sair da tela.
 * A regra mora no servidor; aqui só envio do arquivo, filtros, conferência na tela e mensagens. Valores entram por .text/.value, nunca por HTML. */
(function ($) {
    'use strict';

    if (!window.EXTRATO || !document.getElementById('modalExtrato')) { return; }

    /* Avisos, confirmação e POST sobre o SweetAlert e o fetch deste projeto. */
    var UI = {
        aviso: function (tipo, titulo, texto) { Swal({ type: tipo, title: titulo, text: texto || '' }); },
        confirmar: function (titulo, texto, botao) {
            return Swal({ title: titulo, text: texto, type: 'question', showCancelButton: true, confirmButtonColor: 'green', cancelButtonColor: 'red',
                cancelButtonText: 'Não', confirmButtonText: botao || 'Sim' }).then(function (r) { return !!r.value; });
        },
        post: function (url, dados) {
            return fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify(dados)
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok) {
                        var primeiro = j.errors ? Object.keys(j.errors).map(function (k) { return j.errors[k][0]; })[0] : null;
                        return Promise.reject({ mensagem: j.mensagem || primeiro || j.message || 'Erro inesperado.' });
                    }
                    return j;
                });
            });
        }
    };

    var num = new Intl.NumberFormat('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function $id(id) { return document.getElementById(id); }
    function dataBr(iso) { var p = iso.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; }
    var TEXTO_ZONA = 'Arraste o extrato aqui ou clique para escolher';
    var DICA_ZONA = 'OFX (recomendado) ou PDF, até 8 MB. A análise começa assim que o arquivo é escolhido.';

    var linhas = [];              // linhas analisadas (com 'situacao', 'n', 'sistema'...)
    var filtro = 'todas';         // todas | encontrado | sem_lancamento | tarifa | conciliado
    var aLancar = [];             // linhas do painel "Lançar"
    var houveMudanca = false;
    var chave = 'extrato_lancar_' + window.EXTRATO.banco;

    /* ---------------- tabela ---------------- */

    function td(texto, classe) { return $('<td>').addClass(classe || '').text(texto); }

    function passaNoFiltro(l) {
        if (filtro === 'todas') { return true; }
        if (filtro === 'tarifa') { return l.situacao === 'sem_lancamento' && l.tarifa; }
        return l.situacao === filtro;
    }

    function celulaSistema(l) {
        var c = $('<td>');
        if (l.situacao === 'conciliado') { return c.append($('<span class="meSit ok">').text('Já conciliado' + (l.n ? ' · lançamento ' + l.n : ''))); }
        if (l.situacao === 'encontrado') {
            var s = l.sistema;
            c.append($('<span class="meSit ach">').text('Lançamento ' + s.n));
            c.append(document.createTextNode(' ' + (s.pessoa || s.obs || 'sem pessoa') + (s.dias ? ' · baixa em ' + dataBr(s.data) + ' (' + s.dias + ' dia(s) de diferença)' : '')));
            return c;
        }
        c.append($('<span class="meSit' + (l.tarifa ? ' tar' : '') + '">').text(l.tarifa ? 'Não lançado · parece tarifa' : 'Não lançado'));
        if (l.regra) { c.append(document.createTextNode(' ')).append($('<span class="meSit ach" title="Conta, centro de custo, pessoa e série já usados neste histórico">').text('Regra salva · ' + l.regra.usos + 'x')); }
        return c;
    }

    function pintar() {
        var corpo = $('#meTabela tbody').empty();
        linhas.forEach(function (l, i) {
            if (!passaNoFiltro(l)) { return; }
            var marcavel = l.situacao === 'encontrado' || (l.situacao === 'sem_lancamento' && window.EXTRATO.podeLancar);
            var tr = $('<tr>').toggleClass('l-conc', l.situacao === 'conciliado').toggleClass('l-tar', l.situacao === 'sem_lancamento' && l.tarifa);
            var chk = $('<input type="checkbox" class="meChk">').attr('data-i', i).prop('disabled', !marcavel)
                .prop('checked', l.marcado === undefined ? (l.situacao === 'encontrado' && !(l.sistema && l.sistema.dias)) : !!l.marcado);
            tr.append($('<td align="center">').append(chk));
            tr.append(td(dataBr(l.data), 'text-center'));
            tr.append(td(l.descricao));
            tr.append(td(l.doc));
            tr.append(td(num.format(l.valor), 'text-right ' + (l.valor < 0 ? 'fonte-vermelha' : '')));
            tr.append(celulaSistema(l));

            var acao = $('<td align="center">');
            if (l.situacao === 'sem_lancamento' && window.EXTRATO.podeLancar) {
                acao.append($('<button type="button" class="btn btn-outline-success btn-sm fonte-8 meLancarBtn">').attr('data-i', i).attr('title', 'Lançar esta linha no sistema').html('<span class="fas fa-plus-circle"></span> Lançar'));
            }
            tr.append(acao);
            corpo.append(tr);
        });
        if (!corpo.children().length) { corpo.append($('<tr>').append($('<td colspan="7" class="text-center text-muted">').text('Nenhuma linha neste filtro.'))); }
        atualizarBotoes();
    }

    function filtros() {
        var c = function (s) { return linhas.filter(function (l) { return l.situacao === s; }).length; };
        var tar = linhas.filter(function (l) { return l.situacao === 'sem_lancamento' && l.tarifa; }).length;
        var entradas = 0, saidas = 0;
        linhas.forEach(function (l) { if (l.valor > 0) { entradas += l.valor; } else { saidas += l.valor; } });

        var box = $('#meFiltros').empty().show();
        [['todas', 'Todas as linhas', linhas.length, ''], ['encontrado', 'Encontradas', c('encontrado'), 'c-ach'], ['sem_lancamento', 'Sem lançamento', c('sem_lancamento'), 'c-sem'],
            ['tarifa', 'Parecem tarifa', tar, 'c-tar'], ['conciliado', 'Já conciliadas', c('conciliado'), 'c-ok']].forEach(function (x) {
            var b = $('<button type="button" class="meChip ' + x[3] + (filtro === x[0] ? ' ativo' : '') + '">').attr('data-f', x[0]);
            b.append($('<small>').text(x[1])).append($('<b>').text(x[2]));
            box.append(b);
        });
        box.append($('<div class="meChip fixo">').append($('<small>').text('Entradas')).append($('<b>').text(num.format(entradas))));
        box.append($('<div class="meChip fixo">').append($('<small>').text('Saídas')).append($('<b class="fonte-vermelha">').text(num.format(saidas))));
    }

    function marcados(situacao) {
        return $('.meChk:checked:not(:disabled)').map(function () { return linhas[parseInt($(this).attr('data-i'), 10)]; }).get().filter(function (l) { return l.situacao === situacao; });
    }

    function atualizarBotoes() {
        var nc = marcados('encontrado').length, nl = marcados('sem_lancamento').length;
        $id('meConciliar').disabled = nc === 0;
        $id('meConciliar').innerHTML = '<span class="fas fa-thumbs-up"></span> Conciliar marcados' + (nc ? ' (' + nc + ')' : '');
        if ($id('meLancarMarcados')) {
            $id('meLancarMarcados').disabled = nl === 0;
            $id('meLancarMarcados').innerHTML = '<span class="fas fa-plus-circle"></span> Lançar marcados' + (nl ? ' (' + nl + ')' : '');
        }
    }

    function guardarMarcas() {
        $('.meChk').each(function () { linhas[parseInt($(this).attr('data-i'), 10)].marcado = this.checked; });
    }

    function avisos(lista) {
        var box = $('#meAvisos').empty();
        (lista || []).forEach(function (a) { box.append($('<div class="alert alert-warning fonte-10 py-1">').text(a)); });
    }

    function redesenhar() { filtros(); pintar(); }

    /* ---------------- analisar ---------------- */

    function arquivoEscolhido() {
        var f = $id('meArquivo').files[0];
        $('#meZona').toggleClass('com-arquivo', !!f);
        $('#meZonaTitulo').text(f ? f.name : TEXTO_ZONA);
        $('#meZonaDica').text(f ? (Math.round(f.size / 1024) + ' KB · clique para trocar o arquivo') : DICA_ZONA);
        $id('meAnalisar').style.display = f ? '' : 'none';
        if (f) { analisar(); }
    }

    function analisar() {
        var f = $id('meArquivo').files[0];
        if (!f) { UI.aviso('warning', 'Confira os dados', 'Escolha o arquivo do extrato (OFX ou PDF).'); return; }

        var form = new FormData();
        form.append('arquivo', f);
        form.append('CodBancoMov', window.EXTRATO.banco);
        var botao = $id('meAnalisar');
        botao.disabled = true;
        $('#meInfo').empty().append($('<span class="meCarregando">')).append(document.createTextNode('Lendo e comparando com o sistema...'));

        fetch(window.EXTRATO.analisar, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' },
            body: form
        }).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) {
                    var primeiro = j.errors ? Object.keys(j.errors).map(function (k) { return j.errors[k][0]; })[0] : null;
                    return Promise.reject({ mensagem: j.mensagem || primeiro || j.message || 'Não foi possível ler o arquivo.' });
                }
                return j;
            });
        }).then(function (r) {
            linhas = r.linhas;
            filtro = 'todas';
            $('#meInfo').text(r.formato + ' · ' + r.arquivo + ' · ' + r.resumo.total + ' linha(s)');
            avisos(r.avisos);
            $('#meTabelaBox').toggle(linhas.length > 0);
            $('#meZona').addClass('compacta');
            fecharLancar();
            redesenhar();
            if (!linhas.length) { UI.aviso('info', 'Nada encontrado', 'Nenhum lançamento foi reconhecido neste arquivo.'); }
        }).catch(function (e) {
            $('#meInfo').text('');
            UI.aviso('error', 'Não foi possível analisar', e.mensagem || 'Erro inesperado.');
        }).then(function () { botao.disabled = false; });
    }

    /* ---------------- conciliar ---------------- */

    function conciliar() {
        var sel = marcados('encontrado');
        if (!sel.length) { return; }
        var itens = sel.map(function (l) { return { n: l.n, data: l.data }; });
        UI.confirmar('Conciliar ' + itens.length + ' lançamento(s)?', 'Cada lançamento é conciliado na data que consta no extrato.', 'Conciliar').then(function (sim) {
            if (!sim) { return; }
            guardarMarcas();
            var botao = $id('meConciliar');
            botao.disabled = true;
            UI.post(window.EXTRATO.conciliar, { CodBancoMov: window.EXTRATO.banco, itens: itens })
                .then(function (r) {
                    var ok = {};
                    (r.conciliados || []).forEach(function (n) { ok[n] = true; });
                    linhas.forEach(function (l) { if (l.situacao === 'encontrado' && ok[l.n]) { l.situacao = 'conciliado'; l.sistema = null; l.marcado = false; } });
                    houveMudanca = true;
                    redesenhar();
                    var ign = r.ignorados && r.ignorados.length ? r.ignorados.map(function (i) { return i.n + ': ' + i.motivo; }).join('\n') : '';
                    UI.aviso(ign ? 'warning' : 'success', r.mensagem, ign);
                })
                .catch(function (e) { botao.disabled = false; UI.aviso('error', 'Não foi possível conciliar', e.mensagem || 'Erro inesperado.'); });
        });
    }

    /* ---------------- lançar (tarifa etc.) ---------------- */

    function lembrar() { try { return JSON.parse(localStorage.getItem(chave) || '{}'); } catch (e) { return {}; } }
    function guardar(d) { try { localStorage.setItem(chave, JSON.stringify(d)); } catch (e) { /* sem armazenamento */ } }

    function abrirLancar(lista) {
        if (!lista.length) { return; }
        var entrada = lista[0].valor >= 0;
        if (lista.some(function (l) { return (l.valor >= 0) !== entrada; })) {
            UI.aviso('warning', 'Confira a seleção', 'Marque só saídas ou só entradas de cada vez: a conta do lançamento depende disso.');
            return;
        }
        aLancar = lista;
        var l = lista[0], lem = lembrar();

        // só as contas que aceitam débito (ou crédito), conforme o sinal
        var attr = entrada ? 'credito' : 'debito';
        Array.prototype.forEach.call($id('mlDesp').options, function (o) {
            if (!o.value) { return; }
            var ok = o.getAttribute('data-' + attr) === '1';
            o.hidden = !ok;
            o.disabled = !ok;
        });

        // sugestão: o que foi usado da última vez; senão, uma conta com "TARIFA" no nome
        var regra = lista.map(function (x) { return x.regra; }).filter(Boolean)[0] || null;
        var conta = regra ? String(regra.Desp) : (lem[attr + 'Desp'] || '');
        if (!conta && lista.every(function (x) { return x.tarifa; })) {
            Array.prototype.forEach.call($id('mlDesp').options, function (o) { if (!conta && o.value && !o.disabled && /tarifa/i.test(o.textContent)) { conta = o.value; } });
        }
        $id('mlDesp').value = conta;
        $id('mlCodCa').value = regra ? String(regra.CodCa) : (lem.CodCa || '');
        $id('mlFornecedor').value = regra ? String(regra.Fornecedor) : (lem.Fornecedor || '');
        $id('mlCodSerie').value = regra ? String(regra.CodSerie) : lem.CodSerie || (function () { var s = ''; Array.prototype.forEach.call($id('mlCodSerie').options, function (o) { if (!s && /diversos/i.test(o.textContent)) { s = o.value; } }); return s; })();
        $id('mlObs').value = (l.descricao || '').slice(0, 200);
        $('#mlObsBox').toggle(lista.length === 1);
        $('#modalExtratoLancar select').trigger('chosen:updated');

        var total = lista.reduce(function (t, x) { return t + x.valor; }, 0);
        // resumo em destaque: descrição do extrato, data, valor e se é entrada ou saída (cor)
        var um = lista.length === 1, cls = entrada ? 'entrada' : 'saida';
        $('#meLancarTitulo').removeClass('entrada saida').addClass(cls);
        $('#mlResumoDesc').text(um ? ((l.descricao || '').trim() || 'Linha do extrato') : lista.length + ' linhas do extrato');
        $('#mlResumoMeta').text(um ? dataBr(l.data) : 'de ' + dataBr(lista[0].data) + (lista[lista.length - 1].data !== lista[0].data ? ' a ' + dataBr(lista[lista.length - 1].data) : ''));
        $('#mlResumoValor').attr('class', 'ml-valor ' + cls).empty().append($('<small>').text(entrada ? 'Entrada' : 'Saída'), document.createTextNode('R$ ' + num.format(um ? l.valor : total)));
        $('#mlDicaVarias').toggle(!um);
        $('#modalExtratoLancar').modal('show');
    }

    /* Linhas com regra salva são lançadas direto (conta, centro, pessoa e série do último lançamento igual); as demais abrem o formulário. */
    function lancarMarcados() {
        var todas = marcados('sem_lancamento');
        var comRegra = todas.filter(function (l) { return l.regra; });
        var semRegra = todas.filter(function (l) { return !l.regra; });
        if (!comRegra.length) { abrirLancar(todas); return; }

        UI.confirmar('Lançar ' + comRegra.length + ' linha(s) com a regra salva?',
            'Cada uma entra com a conta, centro de custo, pessoa e série usados antes para o mesmo histórico.' + (semRegra.length ? ' As outras ' + semRegra.length + ' abrem o formulário em seguida.' : ''), 'Lançar').then(function (sim) {
            if (!sim) { return; }
            guardarMarcas();
            var feitos = 0;
            comRegra.reduce(function (p, l) {
                return p.then(function () {
                    var r = l.regra;
                    return UI.post(window.EXTRATO.lancar, { CodBancoMov: window.EXTRATO.banco, data: l.data, valor: l.valor, doc: l.doc || '', historico: l.descricao || '',
                        descricao: l.descricao, Desp: r.Desp, CodCa: r.CodCa, Fornecedor: r.Fornecedor, CodSerie: r.CodSerie }).then(function (res) {
                        l.situacao = 'conciliado'; l.n = res.n; l.marcado = false; feitos++; houveMudanca = true;
                    });
                });
            }, Promise.resolve()).then(function () {
                redesenhar();
                Swal.fire({ toast: true, position: 'top-end', type: 'success', title: feitos + ' lançamento(s) criado(s) e conciliado(s).', showConfirmButton: false, timer: 2200 });
                if (semRegra.length) { abrirLancar(semRegra); }
            }).catch(function (e) {
                redesenhar();
                UI.aviso('error', 'Não foi possível lançar' + (feitos ? ' (' + feitos + ' de ' + comRegra.length + ' lançadas)' : ''), e.mensagem || 'Erro inesperado.');
            });
        });
    }

    function fecharLancar() { aLancar = []; $('#modalExtratoLancar').modal('hide'); }

    function lancar() {
        var lista = aLancar.slice();
        if (!lista.length) { return; }
        var base = { Desp: $id('mlDesp').value, CodCa: $id('mlCodCa').value, Fornecedor: $id('mlFornecedor').value, CodSerie: $id('mlCodSerie').value };
        var falta = [];
        if (!base.Desp) { falta.push('conta'); }
        if (!base.CodCa) { falta.push('centro de custo'); }
        if (!base.Fornecedor) { falta.push('pessoa'); }
        if (!base.CodSerie) { falta.push('série'); }
        if (falta.length) { UI.aviso('warning', 'Confira os dados', 'Preencha: ' + falta.join(', ') + '.'); return; }

        var botao = $id('mlSalvar');
        botao.disabled = true;
        guardarMarcas();
        var feitos = 0;

        // uma por vez: cada lançamento tem a sua trava e a sua nota
        var cadeia = lista.reduce(function (p, l) {
            return p.then(function () {
                var d = $.extend({ CodBancoMov: window.EXTRATO.banco, data: l.data, valor: l.valor, doc: l.doc || '', historico: l.descricao || '',
                    descricao: lista.length === 1 ? $id('mlObs').value : l.descricao }, base);
                return UI.post(window.EXTRATO.lancar, d).then(function (r) {
                    l.situacao = 'conciliado';
                    l.n = r.n;
                    l.marcado = false;
                    feitos++;
                    houveMudanca = true;
                });
            });
        }, Promise.resolve());

        cadeia.then(function () {
            var lem = lembrar();
            lem[(lista[0].valor < 0 ? 'debito' : 'credito') + 'Desp'] = base.Desp;
            lem.CodCa = base.CodCa; lem.Fornecedor = base.Fornecedor; lem.CodSerie = base.CodSerie;
            guardar(lem);
            fecharLancar();
            redesenhar();
            Swal.fire({ toast: true, position: 'top-end', type: 'success', title: feitos === 1 ? 'Lançamento criado e conciliado.' : feitos + ' lançamentos criados e conciliados.', showConfirmButton: false, timer: 2200 });
        }).catch(function (e) {
            redesenhar();
            UI.aviso('error', 'Não foi possível lançar' + (feitos ? ' (' + feitos + ' de ' + lista.length + ' lançadas)' : ''), e.mensagem || 'Erro inesperado.');
        }).then(function () { botao.disabled = false; });
    }

    /* ---------------- ligação ---------------- */

    $(function () {
        // Os modais nascem dentro do container da página (stacking context/overflow); no body ficam centralizados e acima do backdrop.
        $('#modalExtrato, #modalExtratoLancar').appendTo('body');
        if ($.fn.chosen) {
            $('#modalExtratoLancar select').chosen({ width: '100%', no_results_text: 'Nada encontrado', search_contains: true });
            if ($.fn.chosenTolerante) { $('#modalExtratoLancar select').chosenTolerante(); }   // acha "BANCO BRADESCO" mesmo digitando "brede"
        }

        $id('meAnalisar').addEventListener('click', analisar);
        $id('meArquivo').addEventListener('change', arquivoEscolhido);
        $id('meConciliar').addEventListener('click', conciliar);

        var zona = $id('meZona');
        ['dragenter', 'dragover'].forEach(function (ev) { zona.addEventListener(ev, function (e) { e.preventDefault(); $(zona).addClass('arrastando'); }); });
        ['dragleave', 'drop'].forEach(function (ev) { zona.addEventListener(ev, function (e) { e.preventDefault(); $(zona).removeClass('arrastando'); }); });
        zona.addEventListener('drop', function (e) {
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                $id('meArquivo').files = e.dataTransfer.files;
                arquivoEscolhido();
            }
        });

        $('#meFiltros').on('click', '.meChip:not(.fixo)', function () { guardarMarcas(); filtro = $(this).attr('data-f'); redesenhar(); });
        $('#meTabela').on('change', '.meChk', function () { guardarMarcas(); atualizarBotoes(); });
        $('#meTabela').on('click', '.meLancarBtn', function () { abrirLancar([linhas[parseInt($(this).attr('data-i'), 10)]]); });
        $id('meTodos').addEventListener('change', function () { $('.meChk:not(:disabled)').prop('checked', this.checked); guardarMarcas(); atualizarBotoes(); });
        if ($id('mlSalvar')) {
            $id('mlSalvar').addEventListener('click', lancar);
            $('#modalExtratoLancar').on('shown.bs.modal', function () { if ($id('mlDesp').value) { $id('mlSalvar').focus(); } else { $('#mlDesp').trigger('chosen:activate'); } });
            $('#modalExtratoLancar').on('hidden.bs.modal', function () { aLancar = []; $('body').addClass('modal-open'); });   // o modal de baixo continua aberto
            $id('meLancarMarcados').addEventListener('click', lancarMarcados);
        }

        $('#modalExtrato').on('show.bs.modal', function () {
            // janela limpa a cada abertura (o texto fixo não muda, para o script de modais não reclassificá-la)
            linhas = []; filtro = 'todas'; houveMudanca = false; fecharLancar();
            $id('meArquivo').value = '';
            $('#meZona').removeClass('com-arquivo compacta');
            $('#meZonaTitulo').text(TEXTO_ZONA);
            $('#meZonaDica').text(DICA_ZONA);
            $id('meAnalisar').style.display = 'none';
            $('#meTabela tbody').empty();
            $('#meTabelaBox, #meFiltros').hide().filter('#meFiltros').empty();
            $('#meAvisos').empty();
            $('#meInfo').text('');
            atualizarBotoes();
        });
        // quando algo foi conciliado ou lançado, a lista de trás precisa ser atualizada
        $('#modalExtrato').on('hidden.bs.modal', function () { if (houveMudanca) { window.location.reload(); } });
    });
})(jQuery);
