@extends('layouts.model')

@section('content')
{{-- aberta dentro do modal do Comercial (iframe): sem barra superior e sem menu --}}
<script>if (window.self !== window.top) document.documentElement.classList.add('nfe-janela');</script>
@php
    $nomeAmbiente = $ambiente == 1 ? 'PRODUÇÃO' : 'homologação (teste)';
    $vale = $nota && $nota->situacao !== 'CANCELADA' ? $nota : null;
    $editavel = ! $vale || $vale->situacao === 'RASCUNHO';
@endphp
<div class="container-fluid py-3 nfe-page nfe-contrato">
    <div class="ct-faixa">
        <div class="ct-id"><span class="fas fa-building"></span><div><b>{{ $empreendimento }}</b><small>Unidade {{ $unidade->no_apto }} · {{ $c->numero }}</small></div></div>
        <div class="ct-item"><small>Comprador</small><b title="{{ $compradores }}">{{ $compradores ?: '—' }}</b></div>
        <div class="ct-item ct-valor"><small>Valor da venda</small><b>R$ {{ number_format($registro->valor, 2, ',', '.') }}</b></div>
        <div class="ct-item"><small>Nota</small><b class="ct-sit ct-sit-{{ $vale ? strtolower($vale->situacao) : 'nova' }}">{{ $vale ? ucfirst(strtolower($vale->situacao)).' · nº '.$vale->numero : 'Não emitida' }}</b></div>
        <span class="nfe-tag {{ $ambiente == 1 ? '' : 'nfe-tag-teste' }}">{{ $ambiente == 1 ? 'Produção' : 'Homologação' }}</span>
    </div>

    <div id="nfeabi-pendencias">
        @if ($itens && $editavel)
            <div class="alert alert-warning">
                <b>Falta para emitir:</b>
                <ul class="mb-0">
                    @foreach ($itens as $i)
                        <li>{{ $i['texto'] }}
                            @if ($i['modal'])
                                <a href="#" class="alert-link ml-1" data-toggle="modal" data-target="#{{ $i['modal'] }}"><span class="fas fa-pen"></span> Preencher</a>
                            @elseif ($i['url'])
                                <a href="{{ $i['url'] }}" class="alert-link ml-1 nfeabi-config"><span class="fas fa-cog"></span> Abrir configuração</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
    @if ($editavel && count($avisos))
        <details class="ct-avisos">
            <summary><span class="fas fa-info-circle"></span> {{ count($avisos) }} {{ count($avisos) === 1 ? 'aviso' : 'avisos' }} sobre esta nota <small>(clique para ver)</small></summary>
            <ul>@foreach ($avisos as $a)<li>{{ $a }}</li>@endforeach</ul>
        </details>
    @endif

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
                    @if ($nota->situacao === 'CANCELADA')<span class="nfe-tag">Pode emitir outra abaixo</span>@endif
                </div>
                <div class="nfe-chave">
                    <span>{{ trim(chunk_split($nota->chave, 4, ' ')) }}</span>
                    <button type="button" class="nfe-copiar" data-chave="{{ $nota->chave }}" title="Copiar chave"><span class="far fa-copy"></span></button>
                </div>
            </div>
            <div class="nfe-nota-acoes">
                @if ($nota->situacao === 'AUTORIZADA')
                    <a class="btn btn-primary" href="{{ route('nfeabi.danfe', ['id' => $nota->id]) }}" target="_blank"><span class="fas fa-print"></span> DANFE</a>
                @endif
                @if ($nota->situacao !== 'CANCELADA')
                    <button type="button" class="btn nfe-btn-claro nfeabi-consultar" data-url="{{ route('nfeabi.consultar', ['id' => $nota->id]) }}"><span class="fas fa-sync-alt"></span> Consultar na SEFAZ</button>
                @endif
                <a class="btn nfe-btn-claro" href="{{ route('nfeabi.xml', ['id' => $nota->id]) }}"><span class="fas fa-download"></span> XML</a>
                @if ($nota->situacao === 'AUTORIZADA')
                    <button type="button" class="btn nfe-btn-perigo nfeabi-cancelar" data-url="{{ route('nfeabi.cancelar', ['id' => $nota->id]) }}" data-ambiente="Ambiente de {{ $nota->ambiente == 1 ? 'PRODUÇÃO' : 'homologação (teste)' }}"><span class="fas fa-times"></span> Cancelar nota</button>
                @elseif ($nota->situacao === 'RASCUNHO')
                    <button type="button" class="btn nfe-btn-perigo nfeabi-excluir" data-url="{{ route('nfeabi.excluir', ['id' => $nota->id]) }}"><span class="fas fa-trash-alt"></span> Excluir rascunho</button>
                @endif
            </div>
        </div>
    @endif

    @if ($vale && $vale->situacao === 'AUTORIZADA')
        <div class="btn-group nfe-abas nfe-abas-nota mb-3" role="tablist">
            <button type="button" class="btn active" data-aba="recebimentos"><span class="fas fa-hand-holding-usd mr-1"></span> Recebimentos a informar</button>
        </div>
        <div id="nfeabi-aba-recebimentos" data-url="{{ route('nfeabi.recebimentos', ['id' => $vale->id]) }}"></div>
    @endif

    @if ($editavel)
    <form class="form-nfeabi-contrato" action="{{ route('nfeabi.contrato.gerar', ['id' => $c->id]) }}">
        @csrf
        <section class="nfe-card ct-dados">
            <div class="ct-sub"><span class="fas fa-building"></span> Imóvel <small>vem do contrato; matrícula, inscrição e CIB são opcionais</small></div>
            <div class="row">
                <div class="form-group col-6 col-md-2">
                    <label>Tipo</label>
                    <select class="form-control form-control-sm sem-chosen" name="tipo_imovel">
                        @foreach ($tiposImovel as $t)
                            <option value="{{ $t }}" {{ $registro->descricao === $t ? 'selected' : '' }}>{{ $t }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-6 col-md-2">
                    <label>Uso</label>
                    <select class="form-control form-control-sm sem-chosen" name="uso_imovel">
                        @foreach ($usos as $codigo => $nome)
                            <option value="{{ $codigo }}" {{ $unidade->uso_imovel === $codigo ? 'selected' : '' }}>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-3">
                    <label>Matrícula</label>
                    <input class="form-control form-control-sm" name="matricula" maxlength="40" value="{{ $registro->matricula }}">
                </div>
                <div class="form-group col-md-3">
                    <label>Inscrição imobiliária (IPTU)</label>
                    <input class="form-control form-control-sm" name="inscricao_imobiliaria" maxlength="60" value="{{ $registro->inscricao_imobiliaria }}">
                </div>
                <div class="form-group col-md-2">
                    <label>CIB da unidade</label>
                    <input class="form-control form-control-sm" name="cib" maxlength="20" value="{{ $registro->cib }}">
                </div>
            </div>
            <div class="ct-sub"><span class="fas fa-file-signature"></span> Contrato <small>a data é a da última assinatura registrada</small></div>
            <div class="row">
                <div class="form-group col-md-2">
                    <label>Data do contrato</label>
                    <input class="form-control form-control-sm" type="date" name="dt_contrato" value="{{ $unidade->dt_contrato }}">
                </div>
                <div class="form-group col-md-3">
                    <label>Tipo de instrumento</label>
                    <select class="form-control form-control-sm sem-chosen" name="tp_instrumento">
                        @foreach ($instrumentos as $codigo => $nome)
                            <option value="{{ $codigo }}" {{ $unidade->tp_instrumento === $codigo ? 'selected' : '' }}>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-3">
                    <label>Detalhamento</label>
                    <select class="form-control form-control-sm sem-chosen" name="det_operacao">
                        @foreach ($detalhamentos as $codigo => $nome)
                            <option value="{{ $codigo }}" {{ $unidade->det_operacao === $codigo ? 'selected' : '' }}>{{ $nome }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <label title="Usados só nos eventos de pagamento (regime regular). Em branco se não houver.">Redutor de ajuste (R$)</label>
                    <input class="form-control form-control-sm text-right" name="redutor_ajuste" inputmode="decimal" value="{{ $unidade->redutor_ajuste === null ? '' : number_format($unidade->redutor_ajuste, 2, ',', '.') }}">
                </div>
                <div class="form-group col-md-2">
                    <label title="Usados só nos eventos de pagamento (regime regular). Em branco se não houver.">Redutor social (R$)</label>
                    <input class="form-control form-control-sm text-right" name="redutor_social" inputmode="decimal" value="{{ $unidade->redutor_social === null ? '' : number_format($unidade->redutor_social, 2, ',', '.') }}">
                </div>
            </div>
        </section>

        <details class="nfe-card nfe-dobra">
            <summary><span class="nfe-ico"><span class="fas fa-wallet"></span></span><div><h6>Pagamento previsto <span class="nfe-tag">{{ collect($parcelas)->sum(fn ($p) => (int) ($p['quantidade'] ?? 0)) }} parcelas</span></h6><small>{{ collect($parcelas)->filter(fn ($p) => ($p['tipo'] ?? '') !== '')->map(fn ($p) => $p['quantidade'].' '.mb_strtolower($p['tipo']).(($p['observacao'] ?? '') !== '' ? ' ('.mb_strtolower($p['observacao']).')' : ''))->implode(' · ') }} — abra só para ajustar</small></div></summary>
            <div class="table-responsive mt-2">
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
        </details>

        <div class="nfe-barra">
            <button type="button" class="btn nfe-btn-claro nfe-salvar" data-enviar="0"><span class="fas fa-save mr-1"></span> Só salvar rascunho</button>
            <button type="button" class="btn btn-success nfe-gerar nfe-emitir" data-enviar="1" @if ($c->situacao !== 'ATIVO') disabled title="Só contrato ativo emite a nota" @endif><span class="fas fa-paper-plane mr-1"></span> Emitir NF-e ABI</button>
        </div>
    </form>
    @endif
</div>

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
    @include('fiscal._estiloDadosNota')
    <style>
        html.nfe-janela body, html.nfe-janela .schmitt-main { background: #f3f6f9 !important; }
        .nfe-contrato { font-size: 13px; padding: 10px 14px !important; }
        /* faixa única: quem, quanto e em que situação está a nota */
        .nfe-contrato .ct-faixa { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 22px; margin-bottom: 10px; padding: 10px 16px; background: linear-gradient(135deg, #14456a, #1b5f8a); border-radius: 12px; color: #fff; }
        .nfe-contrato .ct-id { display: flex; align-items: center; gap: 10px; margin-right: auto; }
        .nfe-contrato .ct-id > .fas { display: flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 10px; background: rgba(255,255,255,.14); }
        .nfe-contrato .ct-id b { display: block; font-size: 16px; line-height: 1.1; }
        .nfe-contrato .ct-id small, .nfe-contrato .ct-item small { display: block; font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; opacity: .7; }
        .nfe-contrato .ct-item b { display: block; max-width: 260px; font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .nfe-contrato .ct-valor b { font-size: 16px; }
        .nfe-contrato .ct-sit { padding: 1px 9px; border-radius: 999px; background: rgba(255,255,255,.18); font-size: 12px !important; }
        .nfe-contrato .ct-sit-autorizada { background: #1a9b62; }
        .nfe-contrato .ct-sit-rascunho { background: #d89016; }
        .nfe-contrato .ct-sit-cancelada { background: #d94752; }
        /* pendências e avisos compactos */
        .nfe-contrato #nfeabi-pendencias .alert { margin-bottom: 8px; padding: 8px 12px; font-size: 12.5px; border-radius: 10px; }
        .nfe-contrato #nfeabi-pendencias ul { padding-left: 18px; columns: 2; column-gap: 24px; }
        .nfe-contrato #nfeabi-pendencias li { break-inside: avoid; }
        .nfe-contrato .ct-avisos { margin-bottom: 8px; padding: 6px 12px; background: #eaf4fb; border: 1px solid #cfe3f2; border-radius: 10px; color: #14456a; font-size: 12.5px; }
        .nfe-contrato .ct-avisos summary { cursor: pointer; font-weight: 600; }
        .nfe-contrato .ct-avisos summary small { font-weight: 400; opacity: .7; }
        .nfe-contrato .ct-avisos ul { margin: 6px 0 2px; padding-left: 20px; }
        /* dados do imóvel e do contrato num cartão só */
        .nfe-contrato .nfe-card { margin-bottom: 8px; padding: 10px 14px; border-radius: 12px; }
        .nfe-contrato .ct-sub { margin: 0 0 6px; color: #14456a; font-size: 11.5px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
        .nfe-contrato .ct-sub .fas { margin-right: 5px; color: #1b5f8a; }
        .nfe-contrato .ct-sub small { margin-left: 6px; font-size: 11px; font-weight: 400; letter-spacing: 0; text-transform: none; color: #6f7f90; }
        .nfe-contrato .ct-dados .row + .ct-sub { margin-top: 4px; padding-top: 10px; border-top: 1px dashed #dde6ee; }
        .nfe-contrato .nfe-card label { margin-bottom: 2px; font-size: 11px; text-transform: none; letter-spacing: 0; }
        .nfe-contrato .nfe-card .form-group { margin-bottom: 8px; }
        .nfe-contrato .row { margin-left: -6px; margin-right: -6px; }
        .nfe-contrato .row > [class*="col-"] { padding-left: 6px; padding-right: 6px; }
        .nfe-contrato details.nfe-dobra { padding: 8px 14px; }
        .nfe-contrato details.nfe-dobra > summary { display: flex; align-items: center; gap: 10px; cursor: pointer; list-style: none; }
        .nfe-contrato details.nfe-dobra > summary::-webkit-details-marker { display: none; }
        .nfe-contrato details.nfe-dobra > summary .nfe-ico { width: 28px; height: 28px; font-size: 12px; }
        .nfe-contrato details.nfe-dobra > summary h6 { margin: 0; font-size: 13px; }
        .nfe-contrato details.nfe-dobra > summary small { color: #6f7f90; font-size: 11.5px; }
        .nfe-contrato details.nfe-dobra > summary::after { content: '\f078'; font-family: 'Font Awesome 5 Free'; font-weight: 900; margin-left: auto; color: #8a9bb0; transition: transform .15s; }
        .nfe-contrato details.nfe-dobra[open] > summary::after { transform: rotate(180deg); }
        /* campos e cartão da nota no tamanho dos demais formulários compactos */
        .nfe-contrato .form-control, .nfe-contrato select.form-control { height: 32px !important; min-height: 32px; padding: 3px 9px; border-radius: 7px; font-size: 13px; }
        .nfe-contrato .nfe-nota { gap: 12px; margin-bottom: 8px; padding: 8px 14px; border-radius: 12px; }
        .nfe-contrato .nfe-nota-selo { flex: 0 0 34px; width: 34px; height: 34px; font-size: 14px; }
        .nfe-contrato .nfe-nota-titulo { font-size: 14px; }
        .nfe-contrato .nfe-chave { margin-top: 1px; font-size: 11.5px; }
        .nfe-contrato .nfe-nota-acoes .btn { height: 32px; padding: 0 12px; border-radius: 8px; font-size: 12.5px; }
        .nfe-contrato .nfe-parcelas td, .nfe-contrato .nfe-parcelas th { padding: 4px 6px; }
        /* botões sempre à vista */
        .nfe-contrato .nfe-barra { position: sticky; bottom: 0; z-index: 5; display: flex; justify-content: flex-end; gap: 8px; margin: 0 -14px -10px; padding: 10px 14px; background: rgba(243,246,249,.94); border-top: 1px solid #e3eaf1; backdrop-filter: blur(4px); }
        .nfe-contrato .nfe-barra .btn { height: 34px; padding: 0 16px; border-radius: 8px; font-size: 13px; font-weight: 700; }
        .nfe-contrato .nfe-barra { padding: 8px 14px; }
    </style>
    @include('fiscal.nfeabi._ajax')
    @include('fiscal.nfeabi._pendenciasJs')
    @include('fiscal.nfeabi._modalConfig')
    <script>
        $(function () {
            var proximo = 1000, ambiente = @json('Ambiente de '.$nomeAmbiente);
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

            // um clique: grava o imóvel, gera o XML e (em "Emitir") já transmite; a resposta da SEFAZ fica na tela até confirmar
            function gravar(enviar) {
                var $form = $('.form-nfeabi-contrato');
                Swal({ title: enviar ? 'Emitindo a nota...' : 'Salvando...', text: enviar ? 'Conferindo, assinando e enviando à SEFAZ.' : '', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                Swal.showLoading();
                $.ajax({ url: $form.attr('action'), type: 'POST', data: $form.serialize() + '&enviar=' + (enviar ? 1 : 0), dataType: 'json' })
                    .done(function (r) { Swal({ title: enviar ? 'Resposta da SEFAZ' : r.message, text: enviar ? r.message : '', type: 'success' }).then(function () { location.reload(); }); })
                    .fail(function (x) {
                        var j = x.responseJSON || {};
                        Swal({ title: j.titulo || 'Atenção', text: j.message || 'Não foi possível concluir.', type: 'warning' }).then(function () { if (j.recarregar || j.parar) location.reload(); });
                    });
            }
            $('.nfe-salvar').on('click', function () { gravar(false); });
            $('.nfe-emitir').on('click', function () {
                Swal({ title: 'Emitir a NF-e ABI?', text: ambiente + '. Contrato {{ $c->numero }}, unidade {{ $unidade->no_apto }}, R$ {{ number_format($registro->valor, 2, ',', '.') }}.', type: 'question', showCancelButton: true, confirmButtonText: 'Emitir', cancelButtonText: 'Voltar' })
                    .then(function (r) { if (r.value) gravar(true); });
            });

            // recebimentos da nota autorizada: carregam na hora, sem recarregar a tela
            var $receb = $('#nfeabi-aba-recebimentos');
            function carregarRecebimentos() {
                if (!$receb.length) return;
                $receb.html('<div class="nfe-carregando"><span class="fas fa-circle-notch fa-spin"></span> Carregando recebimentos...</div>');
                return $.get($receb.data('url')).done(function (html) { $receb.html(html); })
                    .fail(function () { $receb.html('<div class="nfe-vazio"><span class="fas fa-exclamation-triangle"></span> Não foi possível carregar os recebimentos.</div>'); });
            }
            carregarRecebimentos();
            $receb.on('click', '.nfeabi-pagamento', function () {
                var url = $(this).data('url');
                Swal({ title: 'Informar este pagamento à SEFAZ?', text: $(this).data('resumo'), type: 'question', showCancelButton: true, confirmButtonText: 'Informar', cancelButtonText: 'Voltar' })
                    .then(function (r) {
                        if (!r.value) return;
                        Swal({ title: 'Informando à SEFAZ...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                        Swal.showLoading();
                        $.ajax({ url: url, type: 'POST', data: { _token: '{{ csrf_token() }}' }, dataType: 'json' })
                            .done(function (x) { Swal({ title: 'Resposta da SEFAZ', text: x.message, type: 'success' }); })
                            .fail(function (x) { Swal({ title: (x.responseJSON && x.responseJSON.titulo) || 'Atenção', text: (x.responseJSON && x.responseJSON.message) || 'Não foi possível concluir.', type: 'warning' }); })
                            .always(carregarRecebimentos);
                    });
            });
        });
    </script>
@endpush
