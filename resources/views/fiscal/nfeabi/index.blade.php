@extends('layouts.model')

@section('content')
<div class="container-fluid py-3 nfe-page">
    <div class="nfe-topo">
        <div class="nfe-topo-icone"><span class="fas fa-file-invoice"></span></div>
        <div class="nfe-topo-texto">
            <small>Venda de imóveis</small>
            <h4>NF-e ABI</h4>
            <div class="nfe-topo-sub">Gere o rascunho pela unidade; o envio assina, valida e transmite à SEFAZ.</div>
        </div>
        <span class="nfe-ambiente {{ $config->ambiente == 1 ? 'nfe-ambiente-producao' : '' }}">{{ $config->ambiente == 1 ? 'Ambiente de produção' : 'Ambiente de homologação' }}</span>
        <a class="btn nfe-btn-topo nfeabi-abrir" data-titulo="Configuração" href="{{ route('nfeabi.config') }}"><span class="fas fa-cog mr-1"></span> Configuração</a>
    </div>

    <div class="nfe-guias" role="tablist">
        <button type="button" class="active" role="tab" aria-selected="true" aria-controls="nfeabi-aba-emitir" data-aba="emitir"><span class="fas fa-plus"></span> Notas a emitir</button>
        <button type="button" role="tab" aria-selected="false" aria-controls="nfeabi-aba-notas" data-aba="notas"><span class="fas fa-list"></span> Notas <b id="nfeabi-aba-total">{{ count($notas) }}</b></button>
        <button type="button" role="tab" aria-selected="false" aria-controls="nfeabi-aba-recebimentos" data-aba="recebimentos"><span class="fas fa-hand-holding-usd"></span> Recebimentos a informar <b id="nfeabi-aba-receb" style="display:none"></b></button>
    </div>

    <section class="nfe-card" id="nfeabi-aba-emitir" role="tabpanel">
        <header>
            <span class="nfe-ico"><span class="fas fa-plus"></span></span>
            <div><h6>Notas a emitir</h6><small>Escolha o empreendimento para ver as unidades vendidas.</small></div>
            <span class="nfe-tag nfe-contador" id="nfeabi-contador" style="display:none"></span>
            <button type="button" class="nfe-info" id="nfeabi-ajuda" title="Como a unidade chega aqui" aria-label="Como a unidade chega aqui"><span class="fas fa-info"></span></button>
        </header>
        <div class="nfe-escolha">
            <label for="nfeabi-empreendimento">Empreendimento</label>
            <select id="nfeabi-empreendimento" class="form-control sem-chosen" data-placeholder="Selecione o empreendimento">
                <option value=""></option>
                @foreach ($empreendimentos as $e)
                    <option value="{{ $e->id }}">{{ $e->nome }} — {{ $e->vendidas }} {{ $e->vendidas == 1 ? 'vendida' : 'vendidas' }}</option>
                @endforeach
            </select>
        </div>
        <div id="nfeabi-unidades" data-url="{{ route('nfeabi.unidades') }}" aria-live="polite">
            <div class="nfe-vazio"><span class="fas fa-building"></span> {{ $empreendimentos->isEmpty() ? 'Nenhuma unidade vendida.' : 'Selecione um empreendimento para começar.' }}</div>
        </div>
    </section>

    <section class="nfe-card" id="nfeabi-aba-recebimentos" role="tabpanel" style="display:none">
        <header>
            <span class="nfe-ico"><span class="fas fa-hand-holding-usd"></span></span>
            <div><h6>Recebimentos a informar</h6><small>Parcelas recebidas das unidades com nota emitida (caixa não entra). Marque e informe tudo de uma vez.</small></div>
            <span class="nfe-tag nfe-contador" id="nfeabi-receb-total"></span>
        </header>
        <div class="nfe-filtros" id="nfeabi-receb-filtros" style="display:none">
            <div class="nfe-grupos" role="group" aria-label="Recebimentos com ou sem nota">
                <input type="hidden" id="nfeabi-r-nota" value="com">
                <button type="button" class="btn active" data-nota="com">Com nota: a informar <b></b></button>
                <button type="button" class="btn" data-nota="informado">Com nota: já informados <b></b></button>
                <button type="button" class="btn" data-nota="sem">Sem nota <b></b></button>
                <button type="button" class="btn" data-nota="">Todos <b></b></button>
            </div>
            <div class="nfe-busca">
                <span class="fas fa-search"></span>
                <input type="search" id="nfeabi-r-busca" class="form-control" placeholder="Buscar por unidade, parcela ou observação" aria-label="Buscar nos recebimentos" autocomplete="off">
            </div>
            <div class="nfe-filtro nfe-filtro-largo">
                <select id="nfeabi-r-ca" class="form-control sem-chosen" aria-label="Empreendimento"><option value="">Todos os empreendimentos</option></select>
            </div>
            <div class="nfe-periodo" title="Meses do recebimento; vazio não limita">
                <label for="nfeabi-r-de">De</label>
                <input type="month" id="nfeabi-r-de" class="form-control">
                <label for="nfeabi-r-ate">até</label>
                <input type="month" id="nfeabi-r-ate" class="form-control" value="{{ now()->format('Y-m') }}">
            </div>
            <div class="nfe-filtro">
                <select id="nfeabi-r-situacao" class="form-control sem-chosen" aria-label="Situação">
                    <option value="">Todas as situações</option>
                    <option value="informar">Pronto para informar</option>
                    <option value="semresposta">Sem resposta</option>
                    <option value="falta">Falta dado</option>
                </select>
            </div>
            <button type="button" class="btn btn-link" id="nfeabi-r-limpar" style="display:none">Limpar filtros</button>
        </div>
        <div id="nfeabi-pendentes" data-url="{{ route('nfeabi.pendentesPagamento') }}"><div class="nfe-carregando"><span class="fas fa-circle-notch fa-spin"></span> Carregando recebimentos...</div></div>
    </section>

    <section class="nfe-card" id="nfeabi-aba-notas" role="tabpanel" style="display:none">
        <header>
            <span class="nfe-ico"><span class="fas fa-list"></span></span>
            <div><h6>Notas</h6><small>Rascunhos e notas enviadas à SEFAZ.</small></div>
            <span class="nfe-tag nfe-contador" id="nfeabi-total">{{ count($notas) }} {{ count($notas) === 1 ? 'nota' : 'notas' }}</span>
        </header>
        <div class="nfe-filtros" id="nfeabi-filtros" @if (! count($notas)) style="display:none" @endif>
            <div class="nfe-busca">
                <span class="fas fa-search"></span>
                <input type="search" id="nfeabi-f-busca" class="form-control" placeholder="Buscar por número, unidade, imóvel ou matrícula" aria-label="Buscar nas notas" autocomplete="off">
            </div>
            <div class="nfe-filtro nfe-filtro-largo">
                <select id="nfeabi-f-ca" class="form-control sem-chosen" aria-label="Empreendimento"><option value="">Todos os empreendimentos</option></select>
            </div>
            <div class="nfe-filtro">
                <select id="nfeabi-f-situacao" class="form-control sem-chosen" aria-label="Situação">
                    <option value="">Todas as situações</option>
                    <option value="RASCUNHO">Rascunho</option>
                    <option value="ENVIADA">Enviada</option>
                    <option value="AUTORIZADA">Autorizada</option>
                    <option value="CANCELANDO">Cancelando</option>
                    <option value="CANCELADA">Cancelada</option>
                </select>
            </div>
            <div class="nfe-filtro">
                <select id="nfeabi-f-ambiente" class="form-control sem-chosen" aria-label="Ambiente">
                    <option value="">Todos os ambientes</option>
                    <option value="1">Produção</option>
                    <option value="2">Homologação</option>
                </select>
            </div>
            <button type="button" class="btn btn-link" id="nfeabi-f-limpar" style="display:none">Limpar filtros</button>
        </div>
        <div id="nfeabi-notas" data-url="{{ route('nfeabi.notas') }}">@include('fiscal.nfeabi._notas')</div>
    </section>
</div>

<div class="modal fade nfe-modal nfe-modal-envios" id="nfeabi-envios-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><span class="fas fa-list-alt mr-2"></span><span class="nfe-envios-titulo"></span></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body nfe-page"></div>
        </div>
    </div>
</div>

<div class="modal fade nfe-modal" id="nfeabi-modal" tabindex="-1" role="dialog" aria-hidden="true" data-backdrop="static" data-keyboard="false">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"></h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="nfe-modal-carregando"><span class="fas fa-circle-notch fa-spin"></span> Abrindo a emissão...</div>
                <iframe title="Emissão da NF-e ABI"></iframe>
            </div>
        </div>
    </div>
</div>
@endsection

@include('fiscal.nfeabi._estilo')

@push('scripts')
    @include('fiscal.nfeabi._ajax')
    <script>
        $(function () {
            var $select = $('#nfeabi-empreendimento'), $area = $('#nfeabi-unidades'), filtro = 'aberta', pedido = null;

            function aviso(tipo, texto) {
                Swal({ toast: true, position: 'top-end', type: tipo, title: texto, showConfirmButton: false, timer: 3000 });
            }
            function filtrar() {
                var termo = ($('#nfeabi-busca').val() || '').toLowerCase().trim(), visiveis = 0;
                $area.find('.nfe-unidade').each(function () {
                    var $u = $(this);
                    var ok = (filtro === 'todas' || (filtro === 'emitidas') === ($u.data('estado') === 'emitida')) && (!termo || String($u.data('busca')).indexOf(termo) !== -1);
                    $u.toggle(ok);
                    if (ok) visiveis++;
                });
                $area.find('.nfeabi-nada').toggle(visiveis === 0);
            }
            function carregar(avisar) {
                var ca = $select.val();
                if (!ca) return;
                if (pedido) pedido.abort();
                localStorage.setItem('nfeabi.empreendimento', ca);
                filtro = 'aberta';
                $('#nfeabi-contador').hide();
                $area.html('<div class="nfe-carregando"><span class="fas fa-circle-notch fa-spin"></span> Carregando unidades...</div>'
                    + '<div class="nfe-grade">' + new Array(7).join('<div class="nfe-esqueleto"></div>') + '</div>');
                pedido = $.ajax({ url: $area.data('url'), data: { ca: ca }, dataType: 'html' })
                    .done(function (html) {
                        $area.html(html);
                        var n = $area.find('.nfe-unidades').data('aguardando');
                        $('#nfeabi-contador').text(n + ' aguardando nota').show();
                        filtrar();
                        if (avisar) aviso('success', $area.find('.nfe-unidade').length + ' unidades carregadas');
                    })
                    .fail(function (x, status) {
                        if (status === 'abort') return;
                        $area.html('<div class="nfe-vazio"><span class="fas fa-exclamation-triangle"></span> Não foi possível carregar as unidades. '
                            + '<button type="button" class="btn btn-link p-0 nfeabi-repetir">Tentar de novo</button></div>');
                        aviso('error', 'Falha ao carregar as unidades');
                    });
            }
            // filtros da tabela de notas: feitos na própria tela, sem nova consulta
            var $notas = $('#nfeabi-notas'), $filtros = $('#nfeabi-filtros'), $fCa = $('#nfeabi-f-ca');
            function filtrarNotas() {
                var termo = $.trim($('#nfeabi-f-busca').val()).toLowerCase(), ca = $fCa.val(),
                    situacao = $('#nfeabi-f-situacao').val(), ambiente = $('#nfeabi-f-ambiente').val(),
                    $linhas = $notas.find('.nfe-linha'), total = $linhas.length, visiveis = 0;
                $linhas.each(function () {
                    var $l = $(this);
                    var ok = (!ca || $l.attr('data-ca') === ca) && (!situacao || $l.attr('data-situacao') === situacao)
                        && (!ambiente || $l.attr('data-ambiente') === ambiente) && (!termo || $l.attr('data-busca').indexOf(termo) !== -1);
                    $l.toggleClass('nfe-oculta', !ok);
                    // nota escondida não pode seguir marcada para o envio em lote
                    if (!ok) $l.find('.nfeabi-marcar').prop('checked', false);
                    if (ok) visiveis++;
                });
                $notas.find('.nfe-sem-resultado').toggleClass('nfe-oculta', visiveis > 0);
                $notas.find('.nfeabi-marcar').first().trigger('change');
                var filtrando = !!(termo || ca || situacao || ambiente);
                $('#nfeabi-f-limpar').toggle(filtrando);
                $filtros.toggle(total > 0);
                $('#nfeabi-aba-total').text(total);
                $('#nfeabi-total').text((filtrando ? visiveis + ' de ' : '') + total + (total === 1 ? ' nota' : ' notas'));
            }
            // a lista de empreendimentos acompanha as notas da tabela
            function listarEmpreendimentos() {
                var atual = $fCa.val(), nomes = [];
                $notas.find('.nfe-linha').each(function () {
                    var nome = $(this).attr('data-ca');
                    if (nome && nomes.indexOf(nome) === -1) nomes.push(nome);
                });
                $fCa.find('option:gt(0)').remove();
                $.each(nomes.sort(), function (i, nome) { $fCa.append(new Option(nome, nome)); });
                $fCa.val(nomes.indexOf(atual) === -1 ? '' : atual).trigger('chosen:updated');
            }
            // depois de enviar, consultar, cancelar ou excluir: atualiza as duas listas sem recarregar a tela
            window.nfeabiAtualizar = function () {
                if (typeof carregarPendentes === 'function') carregarPendentes();
                $.get($notas.data('url')).done(function (html) {
                    $notas.html(html);
                    listarEmpreendimentos();
                    filtrarNotas();
                }).fail(function () { location.reload(); });
                carregar(false);
            };

            // abas da tela: a escolhida continua na próxima visita
            var $guias = $('.nfe-guias button');
            function abrirAba(aba) {
                $guias.each(function () {
                    var ativa = $(this).data('aba') === aba;
                    $(this).toggleClass('active', ativa).attr('aria-selected', ativa);
                    $('#nfeabi-aba-' + $(this).data('aba')).toggle(ativa);
                });
                localStorage.setItem('nfeabi.aba', aba);
            }
            $guias.on('click', function () { abrirAba($(this).data('aba')); });
            var abaSalva = localStorage.getItem('nfeabi.aba');
            if ($guias.filter('[data-aba="' + abaSalva + '"]').length) abrirAba(abaSalva);

            listarEmpreendimentos();
            $filtros.find('select').chosen({ search_contains: true, width: '100%', no_results_text: 'Nada encontrado para' }).on('change', filtrarNotas);
            $('#nfeabi-f-busca').on('input', filtrarNotas);
            $('#nfeabi-f-limpar').on('click', function () {
                $('#nfeabi-f-busca').val('');
                $filtros.find('select').val('').trigger('chosen:updated');
                filtrarNotas();
            });
            $select.chosen({ search_contains: true, width: '100%', no_results_text: 'Nada encontrado para' }).on('change', function () { carregar(true); });
            $area.on('input', '#nfeabi-busca', filtrar)
                .on('click', '.nfeabi-repetir', function () { carregar(true); })
                .on('click', '.nfe-abas .btn', function () {
                    $area.find('.nfe-abas .btn').removeClass('active');
                    filtro = $(this).addClass('active').data('filtro');
                    filtrar();
                });
            // emissão em modal; com Ctrl ou botão do meio continua abrindo em outra aba
            var $modal = $('#nfeabi-modal').appendTo('body'), $quadro = $modal.find('iframe');
            $(document).on('click', '.nfeabi-abrir', function (e) {
                if (e.ctrlKey || e.metaKey || e.shiftKey) return;
                e.preventDefault();
                // na tabela de notas a unidade pode ser de outro empreendimento: só os cartões usam o nome escolhido
                var nome = $(this).closest('#nfeabi-unidades').length ? $.trim($select.find('option:selected').text().split(' — ')[0]) + ', ' : '';
                $modal.find('.modal-title').text('NF-e ABI — ' + nome + $(this).data('titulo'));
                $modal.find('.nfe-modal-carregando').removeClass('d-none');
                $quadro.attr('src', this.href);
                $('body').addClass('nfe-modal-aberto');
                $modal.modal('show');
            });
            $quadro.on('load', function () { if ($quadro.attr('src')) $modal.find('.nfe-modal-carregando').addClass('d-none'); });
            // ao fechar, a lista reflete o que foi feito na janela
            $modal.on('hidden.bs.modal', function () { $('body').removeClass('nfe-modal-aberto'); $quadro.removeAttr('src'); window.nfeabiAtualizar(); });

            // recebimentos a informar: todas as unidades numa lista, envio em lote um por um
            var $pend = $('#nfeabi-pendentes'), $rFiltros = $('#nfeabi-receb-filtros'), $rCa = $('#nfeabi-r-ca'), $rDe = $('#nfeabi-r-de'), $rAte = $('#nfeabi-r-ate');
            // a tela abre sempre no mês corrente; campo vazio mostra todos os meses
            var mesAtual = '{{ now()->format('Y-m') }}';
            // o navegador pode devolver o valor da visita anterior
            $rDe.val(''); $rAte.val(mesAtual);
            function nomeDoMes(v) {
                return ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'][v.substr(5, 2) - 1] + ' de ' + v.substr(0, 4);
            }
            // os recebimentos pendentes vêm todos de uma vez; os filtros atuam na própria tela
            function carregarPendentes() {
                return $.get($pend.data('url')).done(function (html) {
                    $pend.html(html);
                    var n = $pend.children('[data-total]').data('total');
                    $('#nfeabi-aba-receb').text(n).show();
                    $rFiltros.toggle($pend.find('.nfeabi-receb-linha').length > 0);
                    opcoesPendentes($rCa, 'data-ca', function (v) { return v; });
                    filtrarPendentes();
                }).fail(function () { $pend.html('<div class="nfe-vazio"><span class="fas fa-exclamation-triangle"></span> Não foi possível carregar os recebimentos.</div>'); });
            }
            // cada lista traz só o que existe nos pendentes, mantendo a escolha
            function opcoesPendentes($campo, atributo, rotulo) {
                var atual = $campo.val(), valores = [];
                $pend.find('.nfeabi-receb-linha').each(function () {
                    var v = $(this).attr(atributo);
                    if (v && valores.indexOf(v) === -1) valores.push(v);
                });
                $campo.find('option:gt(0)').remove();
                $.each(valores.sort(), function (i, v) { $campo.append(new Option(rotulo(v), v)); });
                $campo.val(valores.indexOf(atual) === -1 ? '' : atual).trigger('chosen:updated');
            }
            function filtrarPendentes() {
                var termo = $.trim($('#nfeabi-r-busca').val()).toLowerCase(), ca = $rCa.val(), de = $rDe.val(), ate = $rAte.val(), situacao = $('#nfeabi-r-situacao').val(),
                    nota = $('#nfeabi-r-nota').val(), $linhas = $pend.find('.nfeabi-receb-linha'), total = 0, visiveis = 0, soma = 0;
                $linhas.each(function () {
                    var $l = $(this);
                    var doGrupo = !nota || $l.attr('data-nota') === nota;
                    if (doGrupo) total++;
                    var ok = doGrupo && (!ca || $l.attr('data-ca') === ca) && (!de || $l.attr('data-mes') >= de) && (!ate || $l.attr('data-mes') <= ate)
                        && (!situacao || $l.attr('data-situacao') === situacao) && (!termo || $l.attr('data-busca').indexOf(termo) !== -1);
                    $l.toggleClass('nfe-oculta', !ok);
                    // recebimento escondido não pode seguir marcado para o envio
                    if (!ok) $l.find('.nfeabi-lote-item').prop('checked', false);
                    if (ok) { visiveis++; soma += parseFloat($l.attr('data-total')) || 0; }
                });
                $pend.find('.nfeabi-receb-nada').toggleClass('nfe-oculta', visiveis > 0 || !$linhas.length);
                var periodo = de && ate ? (de === ate ? 'em ' + nomeDoMes(de) : 'de ' + nomeDoMes(de) + ' até ' + nomeDoMes(ate))
                    : de ? 'a partir de ' + nomeDoMes(de) : ate ? 'até ' + nomeDoMes(ate) : '';
                $pend.find('.nfeabi-nada-texto').text('Nenhum recebimento ' + (periodo ? periodo + ' ' : '') + 'com esses filtros.');
                $pend.find('.nfeabi-todos-meses').toggle(!!periodo);
                var filtrando = visiveis !== total,
                    quantos = (filtrando ? visiveis + ' de ' : '') + total + (nota === 'com' ? ' a informar' : nota === 'informado' ? (total === 1 ? ' informado' : ' informados')
                        : (total === 1 ? ' recebimento' : ' recebimentos') + (nota ? ' sem nota' : ''));
                // cada botão mostra quantos recebimentos há no grupo e marca o escolhido
                $rFiltros.find('.nfe-grupos .btn').each(function () {
                    var grupo = String($(this).data('nota'));
                    $(this).toggleClass('active', grupo === nota).find('b').text(grupo ? $linhas.filter('[data-nota="' + grupo + '"]').length : $linhas.length);
                });
                $('#nfeabi-r-limpar').toggle(!!(termo || ca || situacao) || nota !== 'com' || de !== '' || ate !== mesAtual);
                $('#nfeabi-receb-total').text(quantos);
                $pend.find('.nfe-lote-total').text(quantos + ' · R$ ' + soma.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
                contarLote();
            }
            function contarLote() {
                var $itens = $pend.find('tr:not(.nfe-oculta) .nfeabi-lote-item'), n = $itens.filter(':checked').length;
                $('#nfeabi-informar-lote').prop('disabled', !n).find('b').text(n);
                $('#nfeabi-todos').prop('disabled', !$itens.length).prop('checked', n > 0 && n === $itens.length).prop('indeterminate', n > 0 && n < $itens.length);
            }
            $rFiltros.find('select').chosen({ search_contains: true, width: '100%', no_results_text: 'Nada encontrado para' }).on('change', filtrarPendentes);
            $('#nfeabi-r-busca').on('input', filtrarPendentes);
            $rFiltros.on('click', '.nfe-grupos .btn', function () { $('#nfeabi-r-nota').val($(this).data('nota')); filtrarPendentes(); });
            // passou o "de" para depois do "até" (ou o contrário): o outro campo acompanha
            $rDe.on('change', function () { if (this.value && $rAte.val() && this.value > $rAte.val()) $rAte.val(this.value); filtrarPendentes(); });
            $rAte.on('change', function () { if (this.value && $rDe.val() && this.value < $rDe.val()) $rDe.val(this.value); filtrarPendentes(); });
            $('#nfeabi-r-limpar').on('click', function () {
                $('#nfeabi-r-busca').val('');
                $rFiltros.find('select').val('');
                $('#nfeabi-r-nota').val('com');
                $rDe.val(''); $rAte.val(mesAtual);
                $rFiltros.find('select').trigger('chosen:updated');
                filtrarPendentes();
            });
            $pend.on('click', '.nfeabi-todos-meses', function () {
                $rDe.val(''); $rAte.val('');
                filtrarPendentes();
            });
            // regime do empreendimento: corrige aqui mesmo, sem sair da lista
            $pend.on('click', '.nfeabi-regime', function () {
                var url = $(this).data('url'), nome = $(this).data('nome');
                // três opções: cartões para clicar, cada um dizendo o que muda no imposto
                var regimes = {{ \Illuminate\Support\Js::from(collect(\App\Services\Nfeabi\NfeAbiService::regimes())->map(fn ($r) => [
                    'nome' => $r['nome'], 'codigos' => 'CST '.$r['cst'].' · cClassTrib '.$r['cclass'],
                    'texto' => \App\Services\Nfeabi\NfeAbiService::descricaoRegime($r),
                ])) }};
                var cartoes = $.map(regimes, function (r, codigo) {
                    return '<label class="nfe-opcao"><input type="radio" name="nfe-regime" value="' + codigo + '">'
                        + '<span class="nfe-opcao-corpo"><b>' + $('<div>').text(r.nome).html() + '</b>'
                        + '<span>' + $('<div>').text(r.texto).html() + '</span><small>' + r.codigos + '</small></span>'
                        + '<span class="fas fa-check-circle nfe-opcao-marca"></span></label>';
                }).join('');
                Swal({
                    title: 'Regime do IBS/CBS', width: 560, showCancelButton: true, confirmButtonText: 'Salvar', cancelButtonText: 'Voltar',
                    html: '<p class="nfe-opcao-intro"><b>' + $('<div>').text(nome).html() + '</b> · vale para todos os recebimentos deste empreendimento. Confirme com o contador.</p>'
                        + '<div class="nfe-opcoes">' + cartoes + '</div>',
                    preConfirm: function () {
                        var v = $('input[name="nfe-regime"]:checked').val();
                        if (!v) { (Swal.showValidationMessage || Swal.showValidationError)('Escolha um dos regimes.'); return false; }
                        return v;
                    }
                }).then(function (r) {
                    if (!r.value) return;
                    Swal({ title: 'Salvando...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                    Swal.showLoading();
                    $.ajax({ url: url, type: 'POST', data: { _token: '{{ csrf_token() }}', grupo: 'regime', nfeabi_regime: r.value }, dataType: 'json' })
                        .done(function () {
                            carregarPendentes().done(function () { Swal({ toast: true, position: 'top-end', type: 'success', title: 'Regime salvo', showConfirmButton: false, timer: 3000 }); });
                        })
                        .fail(function (x) { Swal({ title: (x.responseJSON && x.responseJSON.titulo) || 'Atenção', text: (x.responseJSON && x.responseJSON.message) || 'Não foi possível salvar.', type: 'warning' }); });
                });
            });
            $pend.on('change', '#nfeabi-todos', function () { $pend.find('tr:not(.nfe-oculta) .nfeabi-lote-item').prop('checked', this.checked); contarLote(); })
                .on('change', '.nfeabi-lote-item', contarLote)
                .on('click', '#nfeabi-informar-lote', function () {
                    var itens = $pend.find('.nfeabi-lote-item:checked').map(function () { return $(this).data(); }).get();
                    var soma = itens.reduce(function (s, i) { return s + parseFloat(i.valor); }, 0);
                    Swal({ title: 'Informar ' + itens.length + (itens.length === 1 ? ' recebimento' : ' recebimentos') + ' à SEFAZ?',
                        text: 'Total R$ ' + soma.toLocaleString('pt-BR', { minimumFractionDigits: 2 }) + ' · ' + @json($config->ambiente == 1 ? 'Ambiente de PRODUÇÃO' : 'Ambiente de homologação (teste)'),
                        type: 'question', showCancelButton: true, confirmButtonText: 'Informar', cancelButtonText: 'Voltar' }).then(function (r) {
                        if (!r.value) return;
                        var ok = 0, erros = [];
                        function proximo(i) {
                            if (i >= itens.length) {
                                Swal({ title: ok + ' de ' + itens.length + ' informados', type: erros.length ? 'warning' : 'success',
                                    html: erros.length ? '<div class="text-left small">' + erros.map(function (e) { return $('<div>').text(e).html(); }).join('<br>') + '</div>' : '' });
                                carregarPendentes();
                                return;
                            }
                            Swal({ title: 'Informando ' + (i + 1) + ' de ' + itens.length, text: itens[i].nome, allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                            Swal.showLoading();
                            $.ajax({ url: itens[i].url, type: 'POST', data: { _token: '{{ csrf_token() }}' }, dataType: 'json' })
                                .done(function () { ok++; })
                                .fail(function (x) { erros.push(itens[i].nome + ': ' + ((x.responseJSON && x.responseJSON.message) || 'não foi possível concluir.')); })
                                .always(function () { proximo(i + 1); });
                        }
                        proximo(0);
                    });
                });
            carregarPendentes();

            // envios vinculados à nota: lista num modal, cada um com impressão
            var $envios = $('#nfeabi-envios-modal').appendTo('body');
            $(document).on('click', '.nfeabi-envios', function () {
                $envios.find('.nfe-envios-titulo').text('Envios à SEFAZ · ' + $(this).data('titulo'));
                $envios.find('.modal-body').html('<div class="nfe-carregando p-4"><span class="fas fa-circle-notch fa-spin"></span> Carregando os envios...</div>');
                $('body').addClass('nfe-modal-aberto');
                $envios.modal('show');
                $.get($(this).data('url')).done(function (html) { $envios.find('.modal-body').html(html); })
                    .fail(function () { $envios.find('.modal-body').html('<div class="nfe-vazio"><span class="fas fa-exclamation-triangle"></span> Não foi possível carregar os envios.</div>'); });
            });
            $envios.on('hidden.bs.modal', function () { $('body').removeClass('nfe-modal-aberto'); });
            // filtros dos envios: atuam na própria janela; o total e o "Imprimir" seguem o que está visível
            function filtrarEnvios() {
                var f = {};
                $envios.find('.nfe-f-envio').each(function () { f[$(this).data('f')] = $.trim($(this).val() || '').toLowerCase(); });
                var $linhas = $envios.find('.nfe-envio'), ids = [], visiveis = 0, total = 0, imposto = 0;
                $linhas.each(function () {
                    var $l = $(this);
                    var ok = (!f.busca || String($l.attr('data-busca')).indexOf(f.busca) !== -1)
                        && (!f.mes || $l.attr('data-mes') === f.mes) && (!f.tipo || $l.attr('data-tipo') === f.tipo);
                    $l.toggle(ok);
                    if (!ok) return;
                    visiveis++;
                    if ($l.attr('data-tipo') === '112310') { ids.push($l.attr('data-id')); total += parseFloat($l.attr('data-total')); imposto += parseFloat($l.attr('data-imposto')); }
                });
                var filtrado = !!(f.busca || f.mes || f.tipo), dinheiro = function (v) { return 'R$ ' + v.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
                $envios.find('.nfe-envios-nada').toggle(!visiveis);
                $envios.find('.nfe-envios-limpar').toggle(filtrado);
                $envios.find('.nfe-envios-conta').text(filtrado ? visiveis + ' de ' + $linhas.length : '');
                $envios.find('.nfe-envios-soma').text(dinheiro(total));
                $envios.find('.nfe-envios-imposto').text(dinheiro(imposto));
                var $todos = $envios.find('.nfe-envios-todos');
                $todos.toggle(ids.length > 0).attr('href', $todos.data('url') + (filtrado ? '?ids=' + ids.join(',') : ''));
                $todos.find('.nfe-envios-todos-texto').text(filtrado ? 'Imprimir filtrados (' + ids.length + ')' : 'Imprimir todos');
            }
            $envios.on('input change', '.nfe-f-envio', filtrarEnvios)
                .on('click', '.nfe-envios-limpar', function () { $envios.find('.nfe-f-envio').val(''); filtrarEnvios(); });

            $('#nfeabi-ajuda').on('click', function () {
                var passo = function (numero, titulo, texto) {
                    return '<li><span class="nfe-passo-num">' + numero + '</span><div class="nfe-passo-caixa"><strong>' + titulo + '</strong>' + texto + '</div></li>';
                };
                // Swal.fire: é por ele que o schmitt-swal.js coloca a janela acima de menus e modais
                Swal.fire({
                    customClass: 'nfe-ajuda', width: 520, showCloseButton: true,
                    buttonsStyling: false, confirmButtonClass: 'nfe-ajuda-ok', confirmButtonText: 'Entendi',
                    html: '<div class="nfe-ajuda-topo"><span class="nfe-ajuda-icone"><span class="fas fa-route"></span></span>'
                        + '<div><h3>Como a unidade chega aqui</h3><p>Três passos até a nota de venda.</p></div></div>'
                        + '<ol class="nfe-passos">'
                        + passo(1, 'Marque a venda', 'Em <b>Comercial &gt; Unidades</b>, a unidade precisa estar com o status <span class="nfe-chip nfe-chip-vendido">Vendido</span>')
                        + passo(2, 'Emita a nota', 'Aqui, escolha o <b>empreendimento</b> e clique em <span class="nfe-chip nfe-chip-emitir">Emitir nota</span> na unidade.')
                        + passo(3, 'Complete o que faltar', 'Na tela de emissão, clique em <span class="nfe-chip nfe-chip-preencher">Preencher</span> no aviso amarelo.')
                        + '</ol>'
                });
            });

            // volta da tela de emissão: reabre o último empreendimento escolhido
            var ultimo = localStorage.getItem('nfeabi.empreendimento');
            if (ultimo && $select.find('option[value="' + ultimo + '"]').length) {
                $select.val(ultimo).trigger('chosen:updated');
                carregar(false);
            }
        });
    </script>
@endpush
