@extends('layouts.model')

@section('content')
{{-- dentro do modal da lista (iframe): sem barra superior e sem menu --}}
<script>if (window.self !== window.top) document.documentElement.classList.add('nfe-janela');</script>
<div class="container-fluid py-3 nfe-page">
    <div class="nfe-topo">
        <div class="nfe-topo-icone"><span class="fas fa-file-invoice"></span></div>
        <div class="nfe-topo-texto">
            <small>Emitir NF-e ABI</small>
            <h4>{{ $empreendimento }} <span>Unidade {{ $unidade->no_apto }}</span></h4>
        </div>
        <a class="btn nfe-btn-topo nfe-so-pagina" href="{{ route('nfeabi.index') }}"><span class="fas fa-list mr-1"></span> Notas</a>
    </div>

    <div id="nfeabi-pendencias">
        @if ($itens)
            <div class="alert alert-warning">
                <b>Falta para gerar o XML:</b>
                <ul class="mb-0">
                    @foreach ($itens as $i)
                        <li>{{ $i['texto'] }}
                            @if ($i['modal'])
                                <a href="#" class="alert-link ml-1" data-toggle="modal" data-target="#{{ $i['modal'] }}"><span class="fas fa-pen"></span> Preencher</a>
                            @elseif ($i['url'])
                                <a href="{{ $i['url'] }}" class="alert-link ml-1" target="_top"><span class="fas fa-cog"></span> Abrir configuração</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
    @foreach ($avisos as $a)
        <div class="nfe-aviso"><span class="fas fa-info-circle"></span><div>{{ $a }}</div></div>
    @endforeach
    @if ($nota)
        @php
            $estado = ['AUTORIZADA' => ['ok', 'fa-check'], 'CANCELADA' => ['cancelada', 'fa-ban'], 'RASCUNHO' => ['rascunho', 'fa-pencil-alt']][$nota->situacao] ?? ['erro', 'fa-exclamation'];
        @endphp
        <div class="nfe-nota nfe-nota-{{ $estado[0] }}">
            <div class="nfe-nota-selo"><span class="fas {{ $estado[1] }}"></span></div>
            <div class="nfe-nota-info">
                <div class="nfe-nota-titulo">
                    {{ ucfirst(strtolower($nota->situacao)) }}
                    <span class="nfe-tag">Série {{ $nota->serie }} · Nº {{ $nota->numero }}</span>
                    <span class="nfe-tag {{ $nota->ambiente == 1 ? '' : 'nfe-tag-teste' }}">{{ $nota->ambiente == 1 ? 'Produção' : 'Homologação' }}</span>
                </div>
                <div class="nfe-chave">
                    <span>{{ trim(chunk_split($nota->chave, 4, ' ')) }}</span>
                    <button type="button" class="nfe-copiar" data-chave="{{ $nota->chave }}" title="Copiar chave"><span class="far fa-copy"></span></button>
                </div>
            </div>
            <div class="nfe-nota-acoes">
                @if ($nota->situacao === 'RASCUNHO')
                    <button type="button" class="btn btn-success nfeabi-enviar" data-url="{{ route('nfeabi.enviar', ['id' => $nota->id]) }}" data-ambiente="Ambiente de {{ $nota->ambiente == 1 ? 'PRODUÇÃO' : 'homologação (teste)' }}"><span class="fas fa-paper-plane"></span> Enviar à SEFAZ</button>
                @endif
                @if ($nota->situacao === 'AUTORIZADA')
                    <a class="btn btn-primary" href="{{ route('nfeabi.danfe', ['id' => $nota->id]) }}" target="_blank"><span class="fas fa-print"></span> DANFE</a>
                @endif
                <button type="button" class="btn nfe-btn-claro nfeabi-consultar" data-url="{{ route('nfeabi.consultar', ['id' => $nota->id]) }}"><span class="fas fa-sync-alt"></span> Consultar na SEFAZ</button>
                <a class="btn nfe-btn-claro" href="{{ route('nfeabi.xml', ['id' => $nota->id]) }}"><span class="fas fa-download"></span> Baixar XML</a>
                @if ($nota->situacao === 'AUTORIZADA')
                    <button type="button" class="btn nfe-btn-perigo nfeabi-cancelar" data-url="{{ route('nfeabi.cancelar', ['id' => $nota->id]) }}" data-ambiente="Ambiente de {{ $nota->ambiente == 1 ? 'PRODUÇÃO' : 'homologação (teste)' }}"><span class="fas fa-times"></span> Cancelar nota</button>
                @endif
            </div>
        </div>
    @endif

    @if ($nota && $nota->situacao === 'AUTORIZADA')
        <div class="btn-group nfe-abas nfe-abas-nota mb-3" role="tablist">
            <button type="button" class="btn active" data-aba="nota"><span class="fas fa-file-invoice mr-1"></span> Nota</button>
            <button type="button" class="btn" data-aba="recebimentos"><span class="fas fa-hand-holding-usd mr-1"></span> Recebimentos</button>
        </div>
        <div id="nfeabi-aba-recebimentos" data-url="{{ route('nfeabi.recebimentos', ['id' => $nota->id]) }}" style="display:none"></div>
    @endif
    <div id="nfeabi-aba-nota">
    <form class="form-nfeabi" action="{{ route('nfeabi.gerar', ['id' => $unidade->Id]) }}" data-aguarde="Conferindo e gerando...">
        @csrf
        <section class="nfe-card">
            <header><span class="nfe-ico"><span class="fas fa-building"></span></span><div><h6>Imóvel e contrato</h6><small>O que está sendo vendido e por qual instrumento.</small></div></header>
            <div class="row">
                <div class="form-group col-md-4">
                    <label>Imóvel desta nota</label>
                    <select class="form-control" name="registro" id="nfeabi-registro">
                        @foreach ($registros as $g)
                            <option value="{{ $g->id }}" {{ $registro && $registro->id == $g->id ? 'selected' : '' }}>{{ $g->descricao ?: 'Imóvel' }}{{ $g->matricula ? ', matrícula '.$g->matricula : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-4">
                    <label>Valor deste imóvel</label>
                    <div class="input-group">
                        <div class="input-group-prepend"><span class="input-group-text">R$</span></div>
                        <input class="form-control text-right nfe-valor" name="valor" inputmode="decimal" value="{{ $valor > 0 ? number_format($valor, 2, ',', '.') : '' }}">
                    </div>
                </div>
                <div class="form-group col-md-4">
                    <label>Data do contrato</label>
                    <input class="form-control" type="date" name="dt_contrato" value="{{ $unidade->dt_contrato }}" {{ $unidade->data_da_unidade ? 'readonly' : '' }}>
                    @if ($unidade->data_da_unidade)
                        <small class="text-muted">Data da venda no cadastro da unidade.</small>
                    @endif
                </div>
                <div class="form-group col-md-4">
                    <label>Tipo de instrumento</label>
                    <select class="form-control" name="tp_instrumento">
                        <option value="">Escolha</option>
                        @foreach ($instrumentos as $codigo => $nome)
                            <option value="{{ $codigo }}" {{ $unidade->tp_instrumento === $codigo ? 'selected' : '' }}>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-4">
                    <label>Detalhamento</label>
                    <select class="form-control" name="det_operacao">
                        <option value="">Escolha</option>
                        @foreach ($detalhamentos as $codigo => $nome)
                            <option value="{{ $codigo }}" {{ $unidade->det_operacao === $codigo ? 'selected' : '' }}>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <label title="Usado nos eventos de pagamento">Redutor de ajuste</label>
                    <input class="form-control text-right" name="redutor_ajuste" inputmode="decimal" value="{{ $unidade->redutor_ajuste === null ? '' : number_format($unidade->redutor_ajuste, 2, ',', '.') }}">
                </div>
                <div class="form-group col-md-2">
                    <label title="Usado nos eventos de pagamento">Redutor social</label>
                    <input class="form-control text-right" name="redutor_social" inputmode="decimal" value="{{ $unidade->redutor_social === null ? '' : number_format($unidade->redutor_social, 2, ',', '.') }}">
                </div>
            </div>

        </section>

        <section class="nfe-card">
            <header><span class="nfe-ico"><span class="fas fa-wallet"></span></span><div><h6>Pagamento previsto</h6><small>A sugestão vem dos títulos da unidade; confira com o contrato.</small></div></header>
            <div class="table-responsive">
            <table class="table nfe-parcelas">
                <thead><tr><th style="width:30%">Tipo de parcela</th><th style="width:15%">Quantidade</th><th>Observação</th><th style="width:44px"></th></tr></thead>
                <tbody id="nfeabi-parcelas">
                @foreach ($parcelas as $i => $p)
                    <tr>
                        <td>
                            <select class="form-control form-control-sm sem-chosen" name="parcela[{{ $i }}][tipo]">
                                <option value="">Escolha</option>
                                @foreach ($tiposParcela as $t)
                                    <option value="{{ $t }}" {{ ($p['tipo'] ?? '') === $t ? 'selected' : '' }}>{{ $t }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input class="form-control form-control-sm" type="number" min="0" max="999" name="parcela[{{ $i }}][quantidade]" value="{{ $p['quantidade'] ?? '' }}"></td>
                        <td><input class="form-control form-control-sm" maxlength="60" name="parcela[{{ $i }}][observacao]" value="{{ $p['observacao'] ?? '' }}"></td>
                        <td><button type="button" class="btn nfe-remover nfeabi-remover" title="Remover linha"><span class="fas fa-trash"></span></button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            <button type="button" class="btn nfe-add" id="nfeabi-add"><span class="fas fa-plus"></span> Adicionar parcela</button>
        </section>

        <div class="nfe-barra">
            <button type="submit" class="btn btn-success nfe-gerar" {{ $registro ? '' : 'disabled' }}><span class="fas fa-file-code mr-1"></span> Salvar e gerar XML</button>
        </div>
    </form>
    </div>
</div>

@include('fiscal._dadosNotaUnidade', ['projetos' => $unidade])
@include('fiscal.nfeabi._pendencias')

<template id="nfeabi-modelo">
    <tr>
        <td><select class="form-control form-control-sm sem-chosen" name="parcela[__I__][tipo]"><option value="">Escolha</option>@foreach ($tiposParcela as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select></td>
        <td><input class="form-control form-control-sm" type="number" min="0" max="999" name="parcela[__I__][quantidade]"></td>
        <td><input class="form-control form-control-sm" maxlength="60" name="parcela[__I__][observacao]"></td>
        <td><button type="button" class="btn nfe-remover nfeabi-remover" title="Remover linha"><span class="fas fa-trash"></span></button></td>
    </tr>
</template>
@endsection

@include('fiscal.nfeabi._estilo')

@push('scripts')
    @include('fiscal.nfeabi._ajax')
    <script>
        $(function () {
            var proximo = 1000;
            // navigator.clipboard não existe em http fora do localhost: copia por um campo temporário
            $('.nfe-copiar').on('click', function () {
                var $ico = $(this).find('span'), $tmp = $('<textarea>').val($(this).data('chave').toString()).appendTo('body');
                $tmp[0].select();
                if (document.execCommand('copy')) {
                    $ico.attr('class', 'fas fa-check');
                    setTimeout(function () { $ico.attr('class', 'far fa-copy'); }, 1500);
                }
                $tmp.remove();
            });
            $('#nfeabi-add').on('click', function () {
                $('#nfeabi-parcelas').append($.trim($('#nfeabi-modelo').html().replace(/__I__/g, proximo++)));
            });
            $('#nfeabi-parcelas').on('click', '.nfeabi-remover', function () { $(this).closest('tr').remove(); });
            // modais de pendência: salva e atualiza só o aviso, sem perder o que foi digitado na tela
            $(document).on('submit', 'form.form-pendencia', function (e) {
                e.preventDefault();
                var $form = $(this);
                Swal({ title: 'Salvando...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                Swal.showLoading();
                $.ajax({ url: $form.attr('action'), type: 'POST', data: $form.serialize(), dataType: 'json' })
                    .done(function (r) {
                        $.get(location.href).done(function (html) {
                            $('#nfeabi-pendencias').html($('<div>').append($.parseHTML(html)).find('#nfeabi-pendencias').html());
                            $form.closest('.modal').modal('hide');
                            Swal({ title: r.message, type: 'success', timer: 1200, showConfirmButton: false });
                        }).fail(function () { location.reload(); });
                    })
                    .fail(function (x) {
                        Swal({ title: 'Não salvou', text: (x.responseJSON && x.responseJSON.message) || 'Não foi possível salvar.', type: 'error' });
                    });
            });
            // CEP → endereço (ViaCEP, como na NFS-e). Só preenche os campos: grava quando clicar em "Salvar"
            function buscarCep($form) {
                var cep = String($form.find('.pend-cep').val() || '').replace(/\D/g, '');
                if (cep.length !== 8) { Swal({ title: 'CEP incompleto', text: 'O CEP tem 8 números.', type: 'info' }); return; }
                Swal({ title: 'Buscando o CEP...', allowOutsideClick: false, showConfirmButton: false });
                Swal.showLoading();
                $.ajax({ url: 'https://viacep.com.br/ws/' + cep + '/json/', dataType: 'json', timeout: 8000 })
                    .done(function (r) {
                        if (r.erro) { Swal({ title: 'CEP não encontrado', text: 'Preencha o endereço à mão.', type: 'info' }); return; }
                        var destinos = { logradouro: ['endereco', 'Ender'], bairro: ['bairro', 'Bairro'], localidade: ['cidade', 'Mun'], uf: ['uf', 'Uf'], ibge: ['cod_municipio_ibge'] };
                        $.each(destinos, function (origem, nomes) {
                            if (!r[origem]) return; // CEP geral de cidade não traz rua nem bairro: mantém o que está
                            $.each(nomes, function (_, nome) {
                                var $campo = $form.find('[name="' + nome + '"]');
                                if ($campo.length) $campo.val(String(r[origem]).toUpperCase().substring(0, $campo.attr('maxlength') || 255));
                            });
                        });
                        Swal.close();
                    })
                    .fail(function () { Swal({ title: 'Não foi possível buscar o CEP', text: 'Preencha o endereço à mão.', type: 'warning' }); });
            }
            // CNPJ → dados (mesma consulta do cadastro de clientes). Só preenche os campos: grava quando clicar em "Salvar"
            function buscarCnpj($form) {
                var cnpj = String($form.find('.pend-cnpj').val() || '').replace(/\D/g, '');
                if (cnpj.length !== 14) { Swal({ title: 'Informe o CNPJ', text: 'O CNPJ tem 14 números. CPF não tem consulta.', type: 'info' }); return; }
                Swal({ title: 'Consultando o CNPJ...', allowOutsideClick: false, showConfirmButton: false });
                Swal.showLoading();
                function falhou(x) { Swal({ title: 'Não foi possível consultar o CNPJ', text: (x && x.responseJSON && x.responseJSON.erro) || 'Tente de novo ou preencha à mão.', type: 'warning' }); }
                $.ajax({ url: @json(route('clientes.buscaCnpj')), type: 'POST', data: { cnpj: cnpj, _token: $form.find('[name="_token"]').val() }, dataType: 'json', timeout: 10000 })
                    .done(function (r) {
                        if (!r || !r.razao_social) { falhou(); return; }
                        var destinos = {
                            razao_social: ['razao', 'Razao'], logradouro: ['endereco', 'Ender'], numero: ['numero', 'end_numero'], complemento: ['complemento'],
                            bairro: ['bairro', 'Bairro'], municipio: ['cidade', 'Mun'], uf: ['uf', 'Uf'], cep: ['cep', 'Cep']
                        };
                        var vazios = [], diferentes = [];
                        $.each(destinos, function (origem, nomes) {
                            var valor = $.trim(String(r[origem] || '')).toUpperCase();
                            if (!valor) return;
                            $.each(nomes, function (_, nome) {
                                var $campo = $form.find('[name="' + nome + '"]');
                                if (!$campo.length) return;
                                var novo = valor.substring(0, $campo.attr('maxlength') || 255), atual = $.trim($campo.val()).toUpperCase();
                                if (atual === novo || (nome.toLowerCase() === 'cep' && atual.replace(/\D/g, '') === novo.replace(/\D/g, ''))) return;
                                (atual ? diferentes : vazios).push({ campo: $campo, valor: novo });
                            });
                        });
                        function preencher(lista) { $.each(lista, function (_, i) { i.campo.val(i.valor); }); }
                        // o código IBGE não vem na consulta do CNPJ: sai do CEP que ficou no formulário, sem mexer no resto
                        function completarIbge() {
                            var $ibge = $form.find('[name="cod_municipio_ibge"]');
                            var cep = String($form.find('.pend-cep').val() || '').replace(/\D/g, '');
                            if (!$ibge.length || cep.length !== 8) return;
                            $.ajax({ url: 'https://viacep.com.br/ws/' + cep + '/json/', dataType: 'json', timeout: 8000 })
                                .done(function (v) { if (v.ibge) $ibge.val(v.ibge); });
                        }
                        preencher(vazios);
                        if (!diferentes.length) { completarIbge(); Swal({ title: 'Dados completados', type: 'success', timer: 1200, showConfirmButton: false }); return; }
                        // o endereço da obra pode ser diferente do cadastrado na Receita: só troca o que já está preenchido se confirmar
                        Swal({
                            title: 'Substituir o que já está preenchido?',
                            html: $.map(diferentes, function (i) { return $('<div>').text(i.campo.val() + ' → ' + i.valor).html(); }).join('<br>'),
                            type: 'question', showCancelButton: true, confirmButtonText: 'Substituir', cancelButtonText: 'Manter como está'
                        }).then(function (resposta) {
                            if (resposta.value) preencher(diferentes);
                            completarIbge();
                        });
                    })
                    .fail(falhou);
            }
            $(document).on('click', '.pend-buscar-cnpj', function () { buscarCnpj($(this).closest('form')); });
            $(document).on('change', '.pend-cnpj', function () {
                if (this.value.replace(/\D/g, '').length === 14) buscarCnpj($(this).closest('form'));
            });
            $(document).on('click', '.pend-buscar-cep', function () { buscarCep($(this).closest('form')); });
            $(document).on('change', '.pend-cep', function () { buscarCep($(this).closest('form')); });
            // o modal da unidade muda imóvel, valor e compradores: recarrega a tela
            $(document).on('nota:salva', function () { setTimeout(function () { location.reload(); }, 1200); });
            // aba Recebimentos: carrega na primeira vez e depois de cada envio, sem recarregar a tela
            var $receb = $('#nfeabi-aba-recebimentos');
            function carregarRecebimentos() {
                $receb.html('<div class="nfe-carregando"><span class="fas fa-circle-notch fa-spin"></span> Carregando recebimentos...</div>');
                return $.get($receb.data('url')).done(function (html) { $receb.html(html); })
                    .fail(function () { $receb.html('<div class="nfe-vazio"><span class="fas fa-exclamation-triangle"></span> Não foi possível carregar os recebimentos.</div>'); });
            }
            $('.nfe-abas-nota .btn').on('click', function () {
                var aba = $(this).data('aba');
                $('.nfe-abas-nota .btn').removeClass('active');
                $(this).addClass('active');
                $('#nfeabi-aba-nota').toggle(aba === 'nota');
                $receb.toggle(aba === 'recebimentos');
                if (aba === 'recebimentos' && !$receb.children().length) carregarRecebimentos();
            });
            $receb.on('click', '.nfeabi-pagamento', function () {
                var url = $(this).data('url');
                Swal({ title: 'Informar este pagamento à SEFAZ?', text: $(this).data('resumo'), type: 'question', showCancelButton: true, confirmButtonText: 'Informar', cancelButtonText: 'Voltar' })
                    .then(function (r) {
                        if (!r.value) return;
                        Swal({ title: 'Informando à SEFAZ...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                        Swal.showLoading();
                        $.ajax({ url: url, type: 'POST', data: { _token: '{{ csrf_token() }}' }, dataType: 'json' })
                            .done(function (x) { Swal({ title: 'Resposta da SEFAZ', text: x.message, type: 'success' }); })
                            .fail(function (x) { Swal({ title: 'Atenção', text: (x.responseJSON && x.responseJSON.message) || 'Não foi possível concluir.', type: 'warning' }); })
                            .always(carregarRecebimentos);
                    });
            });
            // aberta pelo botão "Recebimentos" do cartão: já entra na aba
            if (new URLSearchParams(location.search).get('aba') === 'recebimentos') $('.nfe-abas-nota [data-aba="recebimentos"]').trigger('click');
            $('#nfeabi-registro').on('change', function () {
                location.search = 'registro=' + this.value;
            });
        });
    </script>
@endpush
