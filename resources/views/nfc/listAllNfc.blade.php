@extends('layouts.model')
@section('content')
    @php
        $dateForm = $dateForm ?? [];
        $f = function ($k) use ($dateForm) { return array_key_exists($k, $dateForm) ? $dateForm[$k] : ''; };
        $stats = $stats ?? ['notas' => 0, 'valor' => 0, 'xml' => 0, 'sem_pedido' => 0];
        $fmtValor = function ($v) {
            return $v >= 1000000 ? 'R$ ' . number_format($v / 1000000, 2, ',', '.') . ' mi'
                : ($v >= 100000 ? 'R$ ' . number_format($v / 1000, 0, ',', '.') . ' mil' : 'R$ ' . number_format($v, 2, ',', '.'));
        };
    @endphp
    <div class="nfm cmp">
        <div class="nfm-head">
            <span class="cmp-ico"><i class="fas fa-shopping-cart"></i></span>
            <div class="cmp-txt">
                <h1>Notas de Compra</h1>
                <p>Entrada manual, importação de XML e consulta de documentos fiscais.</p>
            </div>
            <div class="nfm-actions">
                <button type="button" class="nfm-btn light" id="btnSefazCert" title="Certificado digital A1 da empresa">
                    <i class="fas fa-lock"></i> Certificado A1
                </button>
                <button type="button" class="nfm-btn light" data-toggle="modal" data-target="#modalNfcXml">
                    <i class="fa fa-file-code"></i> Importar XML
                </button>
                <button type="button" class="nfm-btn teal" id="btnSefazBusca" title="Verificando certificado…">
                    <i class="fas fa-sync-alt"></i> Buscar na SEFAZ
                </button>
                <button type="button" class="nfm-btn light" data-toggle="modal" data-target="#modalAutorizacao">
                    <i class="fas fa-print"></i> Imprimir
                </button>
                <a class="nfm-btn primary" href="{{ route('nfc.formAddNfc') }}">
                    <i class="fas fa-plus"></i> Nova nota
                </a>
            </div>
        </div>

        <div class="nfm-cards">
            <div class="nfm-card nfm-metric"><div><small>Notas {{ ($f('dtI') || $f('dtF') || $f('fornecedor') || $f('Nota') || $f('tipo')) ? 'filtradas' : 'registradas' }}</small><strong id="nfmNotas">{{ number_format($stats['notas'], 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-file-invoice"></i></span></div>
            <div class="nfm-card nfm-metric"><div><small>Valor líquido total</small><strong title="R$ {{ number_format($stats['valor'], 2, ',', '.') }}">{{ $fmtValor($stats['valor']) }}</strong></div><span class="nfm-icon"><i class="fas fa-dollar-sign"></i></span></div>
            <div class="nfm-card nfm-metric"><div><small>Importadas por XML</small><strong>{{ number_format($stats['xml'], 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fa fa-file-code"></i></span></div>
            <div class="nfm-card nfm-metric"><div><small>Sem pedido vinculado</small><strong>{{ number_format($stats['sem_pedido'], 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-unlink"></i></span></div>
        </div>

        <form method="get" action="{{ route('nfc.listAll') }}" class="nfm-card nfm-filters">
            @csrf
            <div class="nfm-filter-grid">
                <div class="nfm-field"><label>Chegada de</label><input type="date" name="dtI" value="{{ $f('dtI') }}"></div>
                <div class="nfm-field"><label>Chegada até</label><input type="date" name="dtF" value="{{ $f('dtF') }}"></div>
                <div class="nfm-field nfm-wide"><label>Fornecedor</label><input type="text" name="fornecedor" value="{{ $f('fornecedor') }}" placeholder="Nome do fornecedor"></div>
                <div class="nfm-field"><label>Nota</label><input type="text" name="Nota" value="{{ $f('Nota') }}"></div>
                <div class="nfm-field">
                    <label>Tipo</label>
                    <select name="tipo" class="sem-chosen">
                        <option value="">Todos</option>
                        <option value="Compra" {{ $f('tipo') == 'Compra' ? 'selected' : '' }}>Compra</option>
                        <option value="Devolução" {{ $f('tipo') == 'Devolução' ? 'selected' : '' }}>Devolução</option>
                    </select>
                </div>
                <div class="nfm-filter-btns">
                    <button class="nfm-btn primary" type="submit"><i class="fas fa-search"></i> Filtrar</button>
                    <a class="nfm-btn light" href="{{ route('nfc.listAll') }}">Limpar</a>
                </div>
            </div>
        </form>

        <div class="nfm-card">
            <div class="nfm-table-title">
                <h3>Notas registradas</h3>
                <span>{{ $nfcs->total() }} registro(s) · página {{ $nfcs->currentPage() }} de {{ $nfcs->lastPage() }}</span>
            </div>
            <div class="nfm-table-wrap">
                <table class="nfm-table">
                    <thead>
                        <tr>
                            <th>Data</th><th>NF</th><th>Fornecedor</th><th>Tipo</th><th>Origem</th><th>Situação</th><th>Pedido</th><th class="r">Bruto</th><th class="r">Desconto</th><th class="r">Líquido</th><th>Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($nfcs as $nfc)
                            <tr class="{{ $nfc->tipo_nota == 'Devolução' ? 'nfm-devolucao' : '' }}">
                                <td>{{ $nfc->dt_chegada ? date('d/m/Y', strtotime($nfc->dt_chegada)) : '' }}</td>
                                <td><b>{{ $nfc->nr_nota }}</b></td>
                                <td class="nfm-forn">{{ $nfc->Razao }}</td>
                                <td>{{ $nfc->tipo_nota }}</td>
                                <td><span class="nfm-badge {{ $nfc->origem == 'XML' ? 'info' : 'manual' }}">{{ $nfc->origem }}</span></td>
                                <td>
                                    @if ($nfc->Baixa == 'S')
                                        <span class="nfm-badge ok">Título baixado</span>
                                    @else
                                        <span class="nfm-badge warn">Em aberto</span>
                                    @endif
                                </td>
                                <td>{{ $nfc->nr_pedido ?: '—' }}</td>
                                <td class="r">{{ number_format($nfc->vl_total, 2, ',', '.') }}</td>
                                <td class="r" @if ((float) $nfc->vl_desconto > 0) style="color:#c0392b" @endif>{{ (float) $nfc->vl_desconto > 0 ? '- ' . number_format($nfc->vl_desconto, 2, ',', '.') : '—' }}</td>
                                <td class="r" title="Bruto + despesas ({{ number_format($nfc->vl_despesas, 2, ',', '.') }}) - desconto"><b>{{ number_format($nfc->vl_total + $nfc->vl_despesas - $nfc->vl_desconto, 2, ',', '.') }}</b></td>
                                <td>
                                    <div class="btn-group">
                                        <button type="button" class="nfm-btn light sm dropdown-toggle" data-toggle="dropdown" data-boundary="viewport">
                                            <i class="fas fa-cogs"></i> Ação
                                        </button>
                                        <div class="dropdown-menu dropdown-menu-right cmp-menu">
                                            @if ($nfc->Baixa != 'S')
                                                <a class="dropdown-item" href="{{ route('nfc.formEditNfc', $nfc->Id) }}">
                                                    <i class="far fa-edit"></i><span>Editar</span>
                                                </a>
                                                <a class="dropdown-item delete perigo" href="#" id="{{ $nfc->Id }}" route="/nfc/destroy" origem="nfc">
                                                    <i class="far fa-trash-alt"></i><span>Eliminar</span>
                                                </a>
                                            @else
                                                <div class="cmp-aviso"><i class="fas fa-lock"></i><div><b>Título com baixa</b><small>Não permite editar nem eliminar.</small></div></div>
                                            @endif
                                            <a class="dropdown-item" href="{{ route('nfc.autorizacaoPdf', ['nfc' => $nfc->nr_nota, 'codFor' => $nfc->id_fornecedor]) }}" target="_blank">
                                                <i class="fa fa-print"></i><span>Imprimir autorização</span>
                                            </a>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="nfm-vazio">Nenhuma nota encontrada para os filtros informados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="nfm-footer">
                @if (isset($dateForm))
                    {{ $nfcs->appends($dateForm)->links() }}
                @else
                    {{ $nfcs->links() }}
                @endif
            </div>
        </div>
    </div>

    <div class="modal fade schmitt-managed-modal" id="modalAutorizacao" tabindex="-1" role="dialog" aria-labelledby="modalAutorizacao" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exampleModalLabel">Imprime Autorizações</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <form>
                <div class="form-group">
                    <label for="recipient-name" class="col-form-label">Data inicial:</label>
                    <input type="date" class="form-control" id="dataI">
                </div>
                <div class="form-group">
                    <label for="message-text" class="col-form-label">Data final:</label>
                    <input type="date" class="form-control" id="dataF">
                </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-primary" id="btn-autorizacao"><i class="fa fa-print"></i> Imprimir</button>
            </div>
            </div>
        </div>
    </div>
    @include('nfc.modalXmlImport')
    @include('nfc.modalSefaz')
    @include('nfc.nfcModernoAssets')
    @include('compras._assets')
@endsection
