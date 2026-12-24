{{-- Modais de preenchimento rápido. Usam o visual de "modal-dados-nota", carregado pelo modal da unidade. --}}
@foreach ($modais as $m)
    <div class="modal fade modal-dados-nota schmitt-sem-financeiro" id="{{ $m['id'] }}" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
            <form class="form-pendencia modal-content" action="{{ route('nfeabi.pendencia', ['id' => $unidade->Id]) }}" method="post">
                @csrf
                <input type="hidden" name="grupo" value="{{ $m['grupo'] }}">
                <input type="hidden" name="cod" value="{{ $m['cod'] }}">
                <div class="modal-header">
                    <span class="nota-icone"><i class="fas fa-{{ ['cli' => 'user', 'ca' => 'building', 'empresa' => 'briefcase'][$m['grupo']] ?? 'pen' }}"></i></span>
                    <div class="nota-cabecalho">
                        <h5 class="modal-title">{{ $m['titulo'] }}</h5>
                        <small>Preencha o que falta para gerar o XML da nota.</small>
                    </div>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <section class="nota-bloco">
                    <div class="row">
                        @foreach ($m['campos'] as $nome => $c)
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
                                @else
                                    <input class="form-control" type="text" name="{{ $nome }}" maxlength="{{ $c['max'] }}" value="{{ $c['valor'] }}">
                                @endif
                            </div>
                        @endforeach
                    </div>
                    </section>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                    <button type="submit" class="btn btn-success"><span class="fas fa-save"></span> Salvar</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
