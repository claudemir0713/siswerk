@extends('layouts.model')

@section('content')
@php
    $producao = $config->ambiente == 1;
    $percentual = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
    $dias = $cert['dias_restantes'] ?? 0;
    $itens = [
        [
            'ok' => ! $faltasEmpresa, 'titulo' => 'Empresa emitente',
            'texto' => $faltasEmpresa ? 'Falta: '.implode(', ', $faltasEmpresa).'.' : trim($empresa->razao),
            'url' => route('empresa.edit'), 'link' => 'Dados da empresa',
        ],
        [
            'ok' => $cert['valido'], 'atencao' => $cert['valido'] && $dias <= 30, 'titulo' => 'Certificado A1',
            'texto' => $cert['valido']
                ? 'Válido até '.date('d/m/Y', strtotime($cert['valido_ate'])).' ('.$dias.($dias == 1 ? ' dia' : ' dias').').'
                : $cert['motivo'],
            'url' => route('nfc.listAll'), 'link' => 'Notas de Compra > Certificado A1',
        ],
        [
            'ok' => (bool) $respOk, 'titulo' => 'Responsável técnico',
            'texto' => $respOk ? $config->resp_contato : 'Preencha o quadro abaixo e salve.',
            'url' => '#responsavel', 'link' => $respOk ? 'Editar' : 'Preencher',
        ],
    ];
    $pendentes = count(array_filter($itens, fn ($i) => ! $i['ok']));
@endphp
<div class="container-fluid py-3 nfe-page">
    {{-- dentro do modal da lista (iframe): sem barra superior e sem menu --}}
    <script>if (window.self !== window.top) document.documentElement.classList.add('nfe-janela');</script>
    <div class="nfe-topo">
        <div class="nfe-topo-icone"><span class="fas fa-cog"></span></div>
        <div class="nfe-topo-texto">
            <small>NF-e ABI</small>
            <h4>Configuração fiscal <span>{{ $producao ? 'Produção' : 'Homologação' }}</span></h4>
        </div>
        <a class="btn nfe-btn-topo nfe-so-pagina" href="{{ route('nfeabi.index') }}"><span class="fas fa-list mr-1"></span> Notas</a>
    </div>

    <section class="nfe-card">
        <header>
            <span class="nfe-ico {{ $pendentes ? 'nfe-ico-pendente' : 'nfe-ico-ok' }}"><span class="fas {{ $pendentes ? 'fa-exclamation' : 'fa-check' }}"></span></span>
            <div class="flex-grow-1">
                <h6>{{ $pendentes ? ($pendentes == 1 ? 'Falta 1 item para emitir' : "Faltam $pendentes itens para emitir") : 'Pronto para emitir' }}</h6>
                <small>Conferência do que vale para todas as notas.</small>
            </div>
            <button type="button" class="btn nfe-btn-claro" id="nfeabi-testar" data-url="{{ route('nfeabi.testar') }}"><span class="fas fa-plug mr-1"></span> Testar conexão com a SEFAZ</button>
        </header>
        <div class="row">
            @foreach ($itens as $i)
                <div class="col-lg-4 mb-2">
                    <div class="nfe-check {{ ! $i['ok'] ? 'nfe-check-falta' : (($i['atencao'] ?? false) ? 'nfe-check-atencao' : '') }}">
                        <span class="nfe-check-selo fas {{ ! $i['ok'] ? 'fa-times' : (($i['atencao'] ?? false) ? 'fa-clock' : 'fa-check') }}"></span>
                        <div>
                            <b>{{ $i['titulo'] }}</b>
                            <p>{{ $i['texto'] }}</p>
                            <a href="{{ $i['url'] }}" @unless (str_starts_with($i['url'], '#')) target="_top" @endunless>{{ $i['link'] }} <span class="fas fa-arrow-right"></span></a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="nfe-teste" id="nfeabi-teste" role="status" hidden></div>
    </section>

    <form class="form-nfeabi" action="{{ route('nfeabi.configuracao') }}" data-aguarde="Salvando..." id="nfeabi-config" data-ambiente="{{ $config->ambiente }}">
        @csrf
        <section class="nfe-card">
            <header><span class="nfe-ico"><span class="fas fa-server"></span></span><div><h6>Ambiente de emissão</h6><small>Para onde as próximas notas serão enviadas.</small></div></header>
            <div class="row">
                <div class="col-md-6 mb-2">
                    <label class="nfe-opcao">
                        <input type="radio" name="ambiente" value="2" {{ $producao ? '' : 'checked' }}>
                        <span><b><span class="fas fa-flask mr-1"></span> Homologação (teste)</b><small>Para conferir os dados. A nota não tem valor fiscal.</small></span>
                    </label>
                </div>
                <div class="col-md-6 mb-2">
                    <label class="nfe-opcao nfe-opcao-producao">
                        <input type="radio" name="ambiente" value="1" {{ $producao ? 'checked' : '' }}>
                        <span><b><span class="fas fa-bolt mr-1"></span> Produção</b><small>Nota com valor fiscal.{{ $semProducao ? ' A SEFAZ ainda não publicou o endereço de envio.' : '' }}</small></span>
                    </label>
                </div>
            </div>
        </section>

        <section class="nfe-card">
            <header><span class="nfe-ico"><span class="fas fa-hashtag"></span></span><div><h6>Numeração</h6><small>O número avança sozinho a cada nota nova.</small></div></header>
            <div class="row">
                <div class="form-group col-sm-4 col-lg-2">
                    <label for="serie">Série</label>
                    <input class="form-control" id="serie" type="number" min="0" max="999" name="serie" value="{{ $config->serie }}" required>
                </div>
                <div class="form-group col-sm-4 col-lg-2">
                    <label for="proximo_numero">Próximo número</label>
                    <input class="form-control" id="proximo_numero" type="number" min="1" max="999999999" name="proximo_numero" value="{{ $config->proximo_numero }}" required>
                </div>
                <div class="col-lg-8 nfe-usados">
                    Maior número já usado na série {{ $config->serie }}:
                    <span class="nfe-tag nfe-tag-teste">Homologação: {{ $usados[2] ?? 'nenhum' }}</span>
                    <span class="nfe-tag">Produção: {{ $usados[1] ?? 'nenhum' }}</span>
                </div>
            </div>
        </section>

        <section class="nfe-card" id="responsavel">
            <header><span class="nfe-ico"><span class="fas fa-user-cog"></span></span><div><h6>Responsável técnico pelo sistema</h6><small>Vai dentro do XML de todas as notas. É quem responde pelo programa emissor.</small></div></header>
            <div class="row">
                <div class="form-group col-md-6 col-xl-3">
                    <label for="resp_cnpj">CNPJ</label>
                    <input class="form-control nfe-mascara-cnpj" id="resp_cnpj" name="resp_cnpj" inputmode="numeric" maxlength="18" placeholder="00.000.000/0000-00" value="{{ $config->resp_cnpj }}">
                </div>
                <div class="form-group col-md-6 col-xl-3">
                    <label for="resp_contato">Nome do contato</label>
                    <input class="form-control" id="resp_contato" name="resp_contato" maxlength="60" value="{{ $config->resp_contato }}">
                </div>
                <div class="form-group col-md-6 col-xl-4">
                    <label for="resp_email">E-mail</label>
                    <input class="form-control" id="resp_email" type="email" name="resp_email" maxlength="60" value="{{ $config->resp_email }}">
                </div>
                <div class="form-group col-md-6 col-xl-2">
                    <label for="resp_fone">Telefone com DDD</label>
                    <input class="form-control nfe-mascara-fone" id="resp_fone" name="resp_fone" inputmode="tel" maxlength="20" placeholder="(00) 0000-0000" value="{{ $config->resp_fone }}">
                </div>
            </div>
        </section>

        <section class="nfe-card">
            <header><span class="nfe-ico"><span class="fas fa-percentage"></span></span><div><h6>Alíquotas de referência do IBS e da CBS</h6><small>Não saem na nota de venda. São usadas nos pagamentos das parcelas; no RET servem para dividir o percentual fixo entre os três tributos.</small></div></header>
            <div class="row">
                @foreach (['aliq_ibs_uf' => 'IBS estadual', 'aliq_ibs_mun' => 'IBS municipal', 'aliq_cbs' => 'CBS'] as $campo => $rotulo)
                    <div class="form-group col-sm-6 col-lg-3">
                        <label for="{{ $campo }}">{{ $rotulo }}</label>
                        <div class="input-group nfe-percentual">
                            <input class="form-control text-right" id="{{ $campo }}" inputmode="decimal" maxlength="10" name="{{ $campo }}" value="{{ $percentual($config->{$campo}) }}">
                            <div class="input-group-append"><span class="input-group-text">%</span></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="nfe-aviso mb-0"><span class="fas fa-info-circle"></span>
                <div>O CST, a classificação (cClassTrib) e a redução saem do <b>regime de cada empreendimento</b>, escolhido no cadastro do empreendimento (<b>Cadastros &gt; Centro de Atividade</b>, campo "Regime do IBS/CBS"):
                    <br><a href="{{ route('nfeabi.regimes') }}" target="_top"><span class="fas fa-percentage"></span> Cadastrar regimes</a>
                </div>
            </div>
            <div class="row" hidden>
                <div class="form-group col-sm-6 col-lg-3">
                    <label for="pag_cst">Situação tributária (CST)</label>
                    <input class="form-control" id="pag_cst" name="pag_cst" inputmode="numeric" maxlength="3" placeholder="3 números" value="{{ $config->pag_cst ?? '' }}">
                </div>
                <div class="form-group col-sm-6 col-lg-3">
                    <label for="pag_cclasstrib">Classificação tributária <span class="text-none">(cClassTrib)</span></label>
                    <input class="form-control" id="pag_cclasstrib" name="pag_cclasstrib" inputmode="numeric" maxlength="6" placeholder="6 números" value="{{ $config->pag_cclasstrib ?? '' }}">
                </div>
                <div class="col-lg-6 d-flex align-items-center"><small class="text-muted">Códigos do pagamento, enviados no evento "Pagamento de Parcela" de cada recebimento. Confirme com o contador.</small></div>
            </div>
        </section>

        <div class="nfe-barra">
            <span class="nfe-alterado" hidden><span class="fas fa-circle mr-1"></span> Há alterações não salvas</span>
            <button type="submit" class="btn btn-success nfe-gerar"><span class="fas fa-save mr-1"></span> Salvar configuração</button>
        </div>
    </form>
</div>
@endsection

@include('fiscal.nfeabi._estilo')

@push('styles')
<style>
.nfe-page .nfe-ico-ok { color: #1a9b62; background: #e3f6ec; }
.nfe-page .nfe-ico-pendente { color: #b97708; background: #fdf0d5; }
.nfe-page .nfe-check { --cor: #1a9b62; display: flex; gap: 12px; height: 100%; padding: 14px 16px; border: 1px solid #e3eaf1; border-left: 4px solid var(--cor); border-radius: 12px; }
.nfe-page .nfe-check-falta { --cor: #d94752; background: #fffafa; }
.nfe-page .nfe-check-atencao { --cor: #d89016; }
.nfe-page .nfe-check-selo { flex: none; width: 26px; height: 26px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 12px; color: #fff; background: var(--cor); }
.nfe-page .nfe-check b { color: #1b2b3d; }
.nfe-page .nfe-check p { margin: 2px 0 4px; font-size: 13px; color: #5d6e80; }
.nfe-page .nfe-check a { font-size: 12.5px; font-weight: 600; }
.nfe-page .nfe-teste { margin-top: 8px; padding: 11px 16px; border-radius: 10px; font-weight: 600; color: #146c45; background: #e3f6ec; }
.nfe-page .nfe-teste.nfe-teste-erro { color: #9b2c35; background: #fdecee; }
.nfe-page label.nfe-opcao { display: flex; align-items: flex-start; gap: 12px; height: 100%; margin: 0; padding: 14px 16px; text-transform: none; letter-spacing: 0; font-size: 14px; font-weight: 400; border: 2px solid #e3eaf1; border-radius: 12px; cursor: pointer; }
.nfe-page .nfe-opcao input { margin-top: 4px; }
.nfe-page .nfe-opcao b { display: block; color: #1b2b3d; }
.nfe-page .nfe-opcao small { display: block; color: #6f7f90; }
.nfe-page .nfe-opcao.ativa { border-color: #2b87c8; background: #eef7fe; }
.nfe-page .nfe-opcao-producao.ativa { border-color: #1a9b62; background: #effaf4; }
.nfe-page .nfe-usados { align-self: center; font-size: 13px; color: #6f7f90; }
.nfe-page .nfe-percentual .form-control { border-radius: 9px 0 0 9px; }
.nfe-page .nfe-percentual .input-group-text { border-radius: 0 9px 9px 0; }
.nfe-page .nfe-barra { align-items: center; gap: 16px; }
.nfe-page .nfe-alterado { font-size: 13px; font-weight: 600; color: #b97708; }
.nfe-page #responsavel { scroll-margin-top: 80px; }
</style>
@endpush

@push('scripts')
    <script>
        $(function () {
            var $form = $('#nfeabi-config'), alterado = false;

            // trocar para Produção pede confirmação (registrado antes do envio do _ajax, para poder segurá-lo)
            $form.on('submit', function (e) {
                if ($form.find('[name="ambiente"]:checked').val() !== '1' || String($form.data('ambiente')) === '1') return;
                e.preventDefault();
                e.stopImmediatePropagation();
                Swal({ title: 'Passar para Produção?', text: 'As próximas notas terão valor fiscal.', type: 'warning', showCancelButton: true, confirmButtonText: 'Passar para Produção', cancelButtonText: 'Voltar' })
                    .then(function (r) {
                        if (r.value) { $form.data('ambiente', 1); $form.trigger('submit'); }
                    });
            });

            function marcarAmbiente() {
                $form.find('.nfe-opcao').each(function () { $(this).toggleClass('ativa', $(this).find('input').is(':checked')); });
            }
            $form.on('change', '[name="ambiente"]', marcarAmbiente);
            marcarAmbiente();

            function formatar(digitos, modelo) {
                var saida = '', i = 0;
                for (var p = 0; p < modelo.length && i < digitos.length; p++) saida += modelo[p] === '0' ? digitos[i++] : modelo[p];
                return saida;
            }
            $('.nfe-mascara-cnpj').on('input', function () {
                this.value = formatar(this.value.replace(/\D/g, '').substring(0, 14), '00.000.000/0000-00');
            }).trigger('input');
            $('.nfe-mascara-fone').on('input', function () {
                var d = this.value.replace(/\D/g, '').substring(0, 11);
                this.value = formatar(d, d.length > 10 ? '(00) 00000-0000' : '(00) 0000-0000');
            }).trigger('input');

            $form.on('input change', 'input', function () {
                alterado = true;
                $form.find('.nfe-alterado').prop('hidden', false);
            });

            // o teste usa o que está gravado, não o que está digitado
            $('#nfeabi-testar').on('click', function () {
                if (alterado) { Swal({ title: 'Salve antes de testar', text: 'O teste usa a configuração gravada.', type: 'info' }); return; }
                var $res = $('#nfeabi-teste').prop('hidden', true).removeClass('nfe-teste-erro');
                Swal({ title: 'Consultando a SEFAZ...', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false });
                Swal.showLoading();
                $.ajax({ url: $(this).data('url'), type: 'POST', data: { _token: '{{ csrf_token() }}' }, dataType: 'json' })
                    .done(function (r) { Swal.close(); $res.text(r.message).prop('hidden', false); })
                    .fail(function (x) {
                        Swal.close();
                        $res.addClass('nfe-teste-erro').text((x.responseJSON && x.responseJSON.message) || 'Não foi possível testar.').prop('hidden', false);
                    });
            });
        });
    </script>
    @include('fiscal.nfeabi._ajax')
@endpush
