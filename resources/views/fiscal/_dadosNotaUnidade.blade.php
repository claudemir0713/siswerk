{{-- Modal próprio, com gravação própria: fica fora do formulário principal da unidade. Espera $projetos. --}}
@php
    $conexaoNota = \DB::connection(session('base') ?: config('database.default'));
    $registros = $conexaoNota->table('reservas_registro')->where('id_reserva', $projetos->Id)->orderBy('id')->get();
    $compradores = $conexaoNota->table('reservas_comprador')->where('id_reserva', $projetos->Id)->orderBy('id')->get();
    $clientesNota = $conexaoNota->table('cli')->orderBy('Razao')->pluck('Razao', 'Cod');
    $tiposRegistro = ['Apartamento', 'Garagem', 'Box', 'Sala', 'Lote', 'Casa', 'Outro'];

    // sem nada gravado: já traz uma linha de cada, com o cliente da unidade como comprador de 100%
    $linhasRegistro = $registros->isNotEmpty() ? $registros : collect([(object) ['descricao' => '', 'matricula' => '', 'inscricao_imobiliaria' => '', 'cib' => '', 'area' => null]]);
    $linhasComprador = $compradores->isNotEmpty() ? $compradores
        : collect([(object) ['cod_cli' => $projetos->cod_cli, 'percentual' => $projetos->cod_cli ? 100 : null]]);
    $empreendimentoNota = $conexaoNota->table('ca')->where('Cod', $projetos->centro_custo)->value('Ca');
    // o comprador sugerido na tela ainda não está no banco: precisa salvar antes de emitir
    $notaPendente = $compradores->isEmpty();

    // um imóvel só: o que estiver vazio vem do cadastro da unidade (tipo, M² e valor negociado)
    if ($linhasRegistro->count() === 1) {
        $linha = clone $linhasRegistro->first();
        $doCadastro = [
            'descricao' => ['APARTAMENTO' => 'Apartamento', 'SALA' => 'Sala', 'BOX' => 'Box', 'CASA' => 'Casa', 'LOTE' => 'Lote'][$projetos->tipo_imovel] ?? null,
            'area' => (float) $projetos->m2 ?: ((float) $projetos->m2_total ?: null),
            'valor' => (float) $projetos->vl_negociado ?: null,
        ];
        foreach ($doCadastro as $campo => $valor) {
            if ($valor && empty($linha->{$campo})) {
                $linha->{$campo} = $valor;
                $notaPendente = true;
            }
        }
        $linhasRegistro = collect([$linha]);
    }
@endphp
<div class="modal fade modal-dados-nota schmitt-sem-financeiro" id="modalDadosNota" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl" role="document">
        <form class="form-dados-nota modal-content" action="{{ route('dadosNota.unidade', ['id' => $projetos->Id]) }}" method="post" data-pendente="{{ $notaPendente ? 1 : 0 }}" data-negociado="{{ (float) $projetos->vl_negociado }}">
            @csrf
            <div class="modal-header">
                <span class="nota-icone"><i class="fas fa-file-invoice"></i></span>
                <div class="nota-cabecalho">
                    <h5 class="modal-title">Dados para a nota fiscal — unidade {{ $projetos->no_apto }}</h5>
                    <small>{{ $empreendimentoNota ?: 'Sem empreendimento' }} · {{ $clientesNota[$projetos->cod_cli] ?? 'Sem cliente' }} · Negociado R$ {{ number_format((float) $projetos->vl_negociado, 2, ',', '.') }}</small>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <section class="nota-bloco">
                <div class="row">
                    <div class="form-group col-md-4">
                        <label>Tipo da unidade</label>
                        <select class="form-control nota-busca sem-chosen" name="tipo_imovel">
                            <option value="">Escolha</option>
                            @foreach (['APARTAMENTO' => 'Apartamento', 'SALA' => 'Sala', 'BOX' => 'Box / vaga', 'CASA' => 'Casa', 'LOTE' => 'Lote', 'OUTRO' => 'Outro'] as $valor => $nome)
                                <option value="{{ $valor }}" {{ $projetos->tipo_imovel === $valor ? 'selected' : '' }}>{{ $nome }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        <label>Uso</label>
                        <select class="form-control nota-busca sem-chosen" name="uso_imovel">
                            <option value="">Escolha</option>
                            @foreach (['RESIDENCIAL' => 'Residencial', 'COMERCIAL' => 'Comercial'] as $valor => $nome)
                                <option value="{{ $valor }}" {{ $projetos->uso_imovel === $valor ? 'selected' : '' }}>{{ $nome }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                </section>

                <section class="nota-bloco">
                <h6 class="mb-1"><b>Imóveis e matrículas</b></h6>
                <small class="d-block text-muted mb-2">Uma linha para cada imóvel: apartamento, garagem, box... Com um imóvel só, área e valor vêm do cadastro da unidade.</small>
                <div class="table-responsive-md"><table class="table table-sm mb-2">
                    <thead><tr><th style="width:18%">Tipo</th><th>Matrícula</th><th>Inscrição imobiliária</th><th>CIB</th><th style="width:11%">Área m²</th><th style="width:13%">Valor</th><th style="width:44px"></th></tr></thead>
                    <tbody class="nota-registros">
                    @foreach ($linhasRegistro as $i => $r)
                        @include('fiscal._linhaRegistro', ['i' => $i, 'r' => $r])
                    @endforeach
                    </tbody>
                </table></div>
                <div class="d-flex flex-wrap justify-content-between align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-primary nota-add" data-alvo="registros"><span class="fas fa-plus"></span> Adicionar imóvel</button>
                    <span class="nota-total">Soma dos imóveis: <b class="nota-soma-valor"></b> <small class="nota-diferenca"></small></span>
                </div>
                </section>

                <section class="nota-bloco">
                <h6 class="mb-1"><b>Compradores</b></h6>
                <small class="d-block text-muted mb-2">A soma dos percentuais precisa ser 100%.</small>
                <table class="table table-sm mb-1">
                    <thead><tr><th>Cliente</th><th style="width:150px">Percentual %</th><th style="width:44px"></th></tr></thead>
                    <tbody class="nota-compradores">
                    @foreach ($linhasComprador as $i => $c)
                        @include('fiscal._linhaComprador', ['i' => $i, 'c' => $c])
                    @endforeach
                    </tbody>
                </table>
                <div class="d-flex justify-content-between align-items-center">
                    <button type="button" class="btn btn-sm btn-outline-primary nota-add" data-alvo="compradores"><span class="fas fa-plus"></span> Adicionar comprador</button>
                    <span class="nota-total">Soma: <b class="nota-soma"></b></span>
                </div>
                </section>
            </div>
            <div class="modal-footer">
                @unless (request()->routeIs('nfeabi.unidade'))
                    <a class="btn btn-outline-primary mr-auto nota-emitir" href="{{ route('nfeabi.unidade', ['id' => $projetos->Id]) }}"><span class="fas fa-file-invoice"></span> Emitir NF-e ABI</a>
                @endunless
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                <button type="submit" class="btn btn-success"><span class="fas fa-save"></span> Salvar dados da nota</button>
            </div>
        </form>
    </div>
</div>
<template id="nota-modelo-registros">@include('fiscal._linhaRegistro', ['i' => '__I__', 'r' => null])</template>
<template id="nota-modelo-compradores">@include('fiscal._linhaComprador', ['i' => '__I__', 'c' => null])</template>
@push('scripts')
    @include('fiscal._salvarDadosNota')
@endpush
