@extends('layouts.model')
@section('content')
@php
    $version_js = env('VERSAO_JS');
    $version_css = env('VERSAO_CSS');
    $filtrosAtivos = collect(['cliente', 'centroCusto', 'nr', 'alteracao', 'Status'])->contains(function ($campo) use ($dateForm) {
        return array_key_exists($campo, $dateForm) && $dateForm[$campo] !== '' && $dateForm[$campo] !== null && $dateForm[$campo] !== '0';
    });
    $queryAtual = [
        'cliente' => $dateForm['cliente'] ?? '',
        'centroCusto' => $dateForm['centroCusto'] ?? '',
        'nr' => $dateForm['nr'] ?? '',
        'alteracao' => $dateForm['alteracao'] ?? '',
        'Status' => $dateForm['Status'] ?? ''
    ];
@endphp
<link rel="stylesheet" href="{{ asset('css/projetos.css?v='.$version_css) }}">
<script src="{{ asset('js/projeto/projeto-loader.js?v='.$version_js) }}" data-versao="{{ $version_js }}"></script>
<script src="{{ asset('js/projeto/projeto-listagem.js?v='.$version_js) }}"></script>

<div class="unidades-page">
    <div class="unidades-header">
        <div>
            <h3><i class="fa fa-pencil-ruler"></i> Unidades</h3>
            <p>Consulte e gerencie as unidades dos empreendimentos.</p>
        </div>
        <a class="btn unidades-btn-primary" href="{{ route('projetos.formAddProjetos', $queryAtual) }}">
            <i class="fas fa-plus"></i> Nova unidade
        </a>
    </div>

    <div class="unidades-card">
        <div class="unidades-toolbar">
            <div class="unidades-toolbar-left">
                <button class="btn unidades-btn-filter" type="button" data-toggle="collapse" data-target="#filtrosUnidades" aria-expanded="{{ $filtrosAtivos ? 'true' : 'false' }}" aria-controls="filtrosUnidades">
                    <i class="fas fa-chevron-{{ $filtrosAtivos ? 'up' : 'down' }} unidades-filter-icon"></i>
                    <span>{{ $filtrosAtivos ? 'Esconder filtros' : 'Mostrar filtros' }}</span>
                </button>
                <small>{{ $projetos->total() }} {{ $projetos->total() === 1 ? 'unidade encontrada' : 'unidades encontradas' }}</small>
            </div>
            <a class="btn unidades-btn-light" href="{{ route('projetos.listAll', $queryAtual) }}"><i class="fas fa-sync-alt"></i> Atualizar</a>
        </div>

        <div class="collapse {{ $filtrosAtivos ? 'show' : '' }}" id="filtrosUnidades">
            <div class="unidades-filtros">
                <form method="get" action="{{ route('projetos.listAll') }}">
                    <div class="unidades-filter-grid">
                        <div class="form-group unidades-field-cliente">
                            <label>Cliente</label>
                            <input class="form-control" type="text" name="cliente" value="{{ $dateForm['cliente'] ?? '' }}" placeholder="Nome do cliente">
                        </div>
                        <div class="form-group unidades-field-empreendimento">
                            <label>Empreendimento</label>
                            <select class="form-control" name="centroCusto" id="centroCusto">
                                <option value="">Todos</option>
                                @foreach ($centroCusto as $item)
                                    <option value="{{ $item->Cod }}" {{ (string)($dateForm['centroCusto'] ?? '') === (string)$item->Cod ? 'selected' : '' }}>{{ $item->Ca }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group unidades-field-apto">
                            <label>Apto</label>
                            <input class="form-control" type="text" name="nr" value="{{ $dateForm['nr'] ?? '' }}" placeholder="Ex.: 302">
                        </div>
                        <div class="form-group unidades-field-alteracao">
                            <label>Alteração</label>
                            <select class="form-control" name="alteracao">
                                <option value="">Todas</option>
                                @foreach ($servicos as $servico)
                                    <option value="{{ $servico->Id }}" {{ (string)($dateForm['alteracao'] ?? '') === (string)$servico->Id ? 'selected' : '' }}>{{ $servico->servico }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-group unidades-field-status">
                            <label>Status</label>
                            <select id="Status" name="Status" class="form-control">
                                <option value="">Todos</option>
                                <option value="Disponivel" {{ ($dateForm['Status'] ?? '') === 'Disponivel' ? 'selected' : '' }}>Disponível</option>
                                <option value="Reservado" {{ ($dateForm['Status'] ?? '') === 'Reservado' ? 'selected' : '' }}>Reservado</option>
                                <option value="Vendido" {{ ($dateForm['Status'] ?? '') === 'Vendido' ? 'selected' : '' }}>Vendido</option>
                                <option value="Disponivel_cliente" {{ ($dateForm['Status'] ?? '') === 'Disponivel_cliente' ? 'selected' : '' }}>Disponível pelo Cliente</option>
                                <option value="Indisponivel" {{ ($dateForm['Status'] ?? '') === 'Indisponivel' ? 'selected' : '' }}>Indisponível</option>
                            </select>
                        </div>
                        <div class="unidades-filter-actions">
                            <a class="btn unidades-btn-light" href="{{ route('projetos.listAll') }}">Limpar</a>
                            <button class="btn unidades-btn-primary" type="submit"><i class="fas fa-search"></i> Filtrar</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="table-responsive unidades-table-wrap">
            <table class="table unidades-table">
                <thead><tr>
                    <th class="col-id text-center">ID</th><th class="col-empreendimento">Empreendimento</th><th class="col-apto">Apto</th><th class="col-cliente">Cliente</th><th class="col-vagas text-center">Vagas</th><th class="col-valor text-right">R$ negociado</th><th class="col-cubs text-right">CUBs</th><th class="col-status">Status</th><th class="col-area text-right">M² priv.</th><th class="col-area text-right">M² total</th><th class="col-acoes text-center">Ações</th>
                </tr></thead>
                <tbody>
                    @forelse ($projetos as $projeto)
                        @php
                            $statusClasse = 'status-neutro';
                            if ($projeto->Status === 'Disponivel') $statusClasse = 'status-disponivel';
                            elseif ($projeto->Status === 'Reservado') $statusClasse = 'status-reservado';
                            elseif ($projeto->Status === 'Vendido') $statusClasse = 'status-vendido';
                            elseif ($projeto->Status === 'Disponivel_cliente') $statusClasse = 'status-cliente';
                            elseif ($projeto->Status === 'Indisponivel') $statusClasse = 'status-indisponivel';
                            $statusTexto = str_replace(['Disponivel_cliente', 'Disponivel', 'Indisponivel'], ['Disponível pelo Cliente', 'Disponível', 'Indisponível'], $projeto->Status ?? '');
                        @endphp
                        <tr>
                            <td class="text-center">{{ $projeto->Id }}</td>
                            <td>{{ $projeto->Ca }}</td>
                            <td title="{{ $projeto->Desc_apto }}"><strong>{{ $projeto->no_apto }}</strong></td>
                            <td>{{ $projeto->Razao ?: 'Sem cliente' }}</td>
                            <td class="text-center">{{ (int)($projeto->no_vagas_garagem ?? 0) }}</td>
                            <td class="text-right">{{ number_format((float)($projeto->vl_negociado ?? 0), 2, ',', '.') }}</td>
                            <td class="text-right">{{ number_format((float)($projeto->cubs ?? 0), 3, ',', '.') }}</td>
                            <td><span class="unidades-status {{ $statusClasse }}">{{ $statusTexto }}</span></td>
                            <td class="text-right">{{ number_format((float)($projeto->m2 ?? 0), 3, ',', '.') }}</td>
                            <td class="text-right">{{ number_format((float)($projeto->m2_total ?? 0), 3, ',', '.') }}</td>
                            <td class="text-center">
                                <div class="dropdown unidades-actions">
                                    <button class="btn unidades-action-toggle" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" title="Ações"><i class="fas fa-ellipsis-v"></i></button>
                                    <div class="dropdown-menu dropdown-menu-right">
                                        <a class="dropdown-item" href="{{ route('projetos.formEditProjetos', array_merge(['projeto' => $projeto->Id], $queryAtual)) }}"><i class="far fa-edit"></i><span>Editar</span></a>
                                        <a class="dropdown-item" href="{{ route('projetos.formListAlteracaoApto', array_merge(['idProjeto' => $projeto->Id], $queryAtual)) }}"><i class="far fa-building"></i><span>Alterações</span></a>
                                        @if ($projeto->Razao && $projeto->Status === 'Vendido')
                                            @if ((int)$projeto->financeiro === 0)
                                                <a class="dropdown-item" href="{{ route('projetos.formListFinanceiroApto', array_merge(['projeto' => $projeto->Id, 'empreendimento' => $projeto->cod_cc, 'cliente_id' => $projeto->cod_cli], $queryAtual)) }}" target="_blank"><i class="fas fa-money-bill-alt"></i><span>Financeiro</span></a>
                                            @else
                                                <a class="dropdown-item" href="{{ route('projetos.formListComissao', array_merge(['projeto' => $projeto->Id, 'empreendimento' => $projeto->cod_cc, 'cliente_id' => $projeto->cod_cli], $queryAtual)) }}" target="_blank"><i class="fas fa-percentage"></i><span>Comissão</span></a>
                                                <a class="dropdown-item" href="{{ route('pdf.generate', ['modelo' => 1, 'id' => $projeto->Id]) }}" target="_blank"><i class="fa fa-print"></i><span>Contrato</span></a>
                                            @endif
                                        @endif
                                        <a class="dropdown-item" href="{{ route('projetos.projetoAnexo', ['reserva_id' => $projeto->Id]) }}" target="_blank"><i class="fa fa-upload"></i><span>Anexos</span></a>
                                        <div class="dropdown-divider"></div>
                                        @if ($projeto->Status === 'Vendido')
                                            @if ((int)$projeto->financeiro > 0)
                                                <a class="dropdown-item unidades-refazer-financeiro" href="#" data-id="{{ $projeto->Id }}"><i class="fas fa-redo-alt"></i><span>Refazer financeiro e permutas</span></a>
                                            @endif
                                        @else
                                            <a class="dropdown-item delete unidades-delete" href="#" id="{{ $projeto->Id }}" route="/projetos/destroy" origem="projetos"><i class="far fa-trash-alt"></i><span>Excluir</span></a>
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="11"><div class="unidades-empty"><i class="fas fa-building"></i><strong>Nenhuma unidade encontrada</strong><span>Revise os filtros ou cadastre uma nova unidade.</span></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="unidades-footer">
            <span>Exibindo {{ $projetos->firstItem() ?? 0 }} a {{ $projetos->lastItem() ?? 0 }} de {{ $projetos->total() }} unidades</span>
            <div>{{ $projetos->links() }}</div>
        </div>
    </div>
</div>

<link rel="stylesheet" href="{{ asset('css/desfazer-venda.css?v='.$version_css) }}">
<div class="dv-overlay" id="dvOverlay" aria-hidden="true">
    <div class="dv-modal" role="dialog" aria-modal="true" aria-labelledby="dvTitulo">
        <div class="dv-topo"><div class="dv-alerta">!</div><div><h2 id="dvTitulo">Refazer financeiro e permutas?</h2><p>A venda e os dados da negociação serão mantidos. Somente o financeiro gerado e as permutas serão removidos.</p></div></div>
        <div class="dv-unidade"><div><span>UNIDADE</span><b id="dvUnidade"></b><span id="dvCliente"></span></div><div class="dv-direita"><span>VALOR NEGOCIADO (mantido)</span><b id="dvValor"></b></div></div>
        <div class="dv-checagem">✓ Nenhuma baixa, pagamento, recebimento ou conciliação foi encontrada. A operação está liberada.</div>
        <div class="dv-lista"><h3>Registros que serão removidos</h3><div id="dvItens"></div></div>
        <div class="dv-resultado"><b>Depois da operação:</b> a unidade continua <b>Vendida</b>, com cliente, valor, CUBs, contrato, anexos, alterações e comissão intactos. O formulário financeiro volta a ficar disponível, preenchido com os dados da negociação.</div>
        <div class="dv-confirmacao"><label for="dvTexto">Digite REFAZER para confirmar</label><input id="dvTexto" autocomplete="off" placeholder="REFAZER"></div>
        <div class="dv-rodape"><button type="button" class="dv-btn dv-cancelar" id="dvCancelar">Cancelar</button><button type="button" class="dv-btn dv-perigo" id="dvConfirmar" disabled>Remover financeiro e permutas</button></div>
    </div>
</div>
<script src="{{ asset('js/projeto/desfazer-venda.js?v='.$version_js) }}"></script>
@endsection
