{{--
    Modais de preenchimento rápido. Usam o visual de "modal-dados-nota" (fiscal._estiloDadosNota), em versão compacta
    (pend-modal): cabem na janela da nota, com o corpo rolando e os botões sempre à vista. $pendenciaUrl: nota de contrato.
--}}
@php
    // campos de identificação; o resto é endereço
    $identificacao = ['razao', 'cnpj', 'Razao', 'Cnpj', 'cnpj_ca', 'indicador_incorporacao', 'cno', 'cib', 'nfeabi_regime'];
    $blocos = [
        'empresa' => ['Identificação', 'Endereço'], 'cli' => ['Identificação', 'Endereço'],
        'ca' => ['Obra', 'Endereço da obra'], 'regime' => ['Regime', ''],
    ];
@endphp
@foreach ($modais as $m)
    @php
        $partes = [
            collect($m['campos'])->filter(fn ($c, $nome) => in_array($nome, $identificacao, true)),
            collect($m['campos'])->reject(fn ($c, $nome) => in_array($nome, $identificacao, true)),
        ];
        [$titulo1, $titulo2] = $blocos[$m['grupo']] ?? ['Dados', 'Endereço'];
    @endphp
    <div class="modal fade modal-dados-nota pend-modal schmitt-sem-financeiro" id="{{ $m['id'] }}" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" role="document">
            <form class="form-pendencia modal-content" action="{{ $pendenciaUrl ?? route('nfeabi.pendencia', ['id' => $unidade->Id]) }}" method="post">
                @csrf
                <input type="hidden" name="grupo" value="{{ $m['grupo'] }}">
                <input type="hidden" name="cod" value="{{ $m['cod'] }}">
                <div class="modal-header">
                    <span class="nota-icone"><i class="fas fa-{{ ['cli' => 'user', 'ca' => 'building', 'empresa' => 'briefcase'][$m['grupo']] ?? 'pen' }}"></i></span>
                    <div class="nota-cabecalho">
                        <h5 class="modal-title">{{ $m['titulo'] }}</h5>
                        <small>Preencha o que falta para emitir a nota.</small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    @foreach ($partes as $i => $campos)
                        @continue($campos->isEmpty())
                        <section class="nota-bloco">
                            <div class="pend-bloco-titulo"><span class="fas fa-{{ $i === 0 ? 'id-card' : 'map-marker-alt' }}"></span> {{ $i === 0 ? $titulo1 : $titulo2 }}</div>
                            <div class="row">
                                @foreach ($campos as $nome => $c)
                                    <div class="form-group col-md-{{ $c['col'] }}">
                                        <label>{{ $c['rotulo'] }}</label>
                                        @if ($nome === 'indicador_incorporacao')
                                            <select class="form-control nota-busca sem-chosen" name="{{ $nome }}">
                                                <option value="">Escolha</option>
                                                @foreach ([1 => 'Sim, incorporação (na planta)', 2 => 'Sim, loteamento', 0 => 'Não'] as $v => $rotulo)
                                                    <option value="{{ $v }}" {{ (string) $c['valor'] === (string) $v ? 'selected' : '' }}>{{ $rotulo }}</option>
                                                @endforeach
                                            </select>
                                        @elseif (in_array(strtolower($nome), ['cnpj', 'cnpj_ca']))
                                            <div class="input-group">
                                                <input class="form-control pend-cnpj" type="text" name="{{ $nome }}" maxlength="{{ $c['max'] }}" value="{{ $c['valor'] }}">
                                                <div class="input-group-append">
                                                    <button type="button" class="btn btn-outline-primary pend-buscar-cnpj" title="Completar os dados pelo CNPJ"><span class="fas fa-search"></span></button>
                                                </div>
                                            </div>
                                        @elseif (strtolower($nome) === 'cep')
                                            <div class="input-group">
                                                <input class="form-control pend-cep" type="text" name="{{ $nome }}" maxlength="{{ $c['max'] }}" value="{{ $c['valor'] }}">
                                                <div class="input-group-append">
                                                    <button type="button" class="btn btn-outline-primary pend-buscar-cep" title="Preencher o endereço pelo CEP (ViaCEP)"><span class="fas fa-search"></span></button>
                                                </div>
                                            </div>
                                        @elseif (! empty($c['sugerido']))
                                            {{-- preenchido pela cidade e UF; o aviso de "confira e salve" aparece ao abrir --}}
                                            <input class="form-control pend-ajustado pend-sugerido" type="text" name="{{ $nome }}" maxlength="{{ $c['max'] }}" value="{{ $c['sugerido'] }}" title="Preenchido pela cidade e UF">
                                        @else
                                            <input class="form-control" type="text" name="{{ $nome }}" maxlength="{{ $c['max'] }}" value="{{ $c['valor'] }}">
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                    <button type="submit" class="btn btn-success"><span class="fas fa-save"></span> Salvar</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
@once
<style>
    /* versão compacta: cabe na janela da nota (iframe), corpo com rolagem e rodapé sempre visível */
    .modal-dados-nota.pend-modal .modal-dialog { max-width: min(880px, 96vw); margin: 10px auto; min-height: calc(100% - 20px); }
    .modal-dados-nota.pend-modal .modal-content { max-height: calc(100vh - 20px); display: flex; flex-direction: column; border-radius: 14px !important; }
    .modal-dados-nota.pend-modal .modal-header { flex: 0 0 auto; gap: 10px; padding: 10px 16px !important; border-radius: 14px 14px 0 0; }
    .modal-dados-nota.pend-modal .nota-icone { flex-basis: 34px; height: 34px; border-radius: 10px; font-size: 15px; box-shadow: none; }
    .modal-dados-nota.pend-modal .modal-title { font-size: 15px; }
    .modal-dados-nota.pend-modal .modal-header small { margin-top: 1px; font-size: 11.5px; }
    .modal-dados-nota.pend-modal .modal-header .close { flex-basis: 30px; height: 30px; font-size: 19px; border-radius: 8px; }
    .modal-dados-nota.pend-modal .modal-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; padding: 10px 16px; }
    .modal-dados-nota.pend-modal .nota-bloco { margin-bottom: 8px; padding: 10px 12px 2px; border-radius: 10px; box-shadow: none; }
    .modal-dados-nota.pend-modal .nota-bloco > .row { margin-bottom: 0; }
    .modal-dados-nota.pend-modal .pend-bloco-titulo { margin-bottom: 6px; color: #0d6f80; font-size: 11px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
    .modal-dados-nota.pend-modal .pend-bloco-titulo .fas { margin-right: 4px; opacity: .8; }
    .modal-dados-nota.pend-modal .row { margin-left: -6px; margin-right: -6px; }
    .modal-dados-nota.pend-modal .row > [class*="col-"] { padding-left: 6px; padding-right: 6px; }
    .modal-dados-nota.pend-modal .form-group { margin-bottom: 8px; }
    .modal-dados-nota.pend-modal label { margin-bottom: 2px; font-size: 11px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 100%; }
    .modal-dados-nota.pend-modal .form-control { height: 32px !important; min-height: 32px; padding: 4px 9px; border-radius: 7px; font-size: 13px; }
    .modal-dados-nota.pend-modal .input-group .form-control { border-radius: 7px 0 0 7px; }
    .modal-dados-nota.pend-modal .input-group-append .btn { height: 32px; padding: 0 9px; border-radius: 0 7px 7px 0; font-size: 12px; }
    .modal-dados-nota.pend-modal .pend-aviso-endereco { margin-bottom: 8px; padding: 6px 10px !important; border-radius: 8px; font-size: 12px; }
    .modal-dados-nota.pend-modal .modal-footer { flex: 0 0 auto; padding: 8px 16px; border-radius: 0 0 14px 14px; }
    .modal-dados-nota.pend-modal .modal-footer .btn { min-width: 100px; height: 34px; border-radius: 8px; font-size: 13px; }
</style>
@endonce
