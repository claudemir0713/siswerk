@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    @push('scripts')
        <script src="{{ asset('js/projeto/financeiro.js?v='.$version_js.'-financeiro-jquery-fix-1') }}"></script>
        <script src="{{ asset('js/projeto/recebimento-unidade.js?v='.$version_js.'-v9') }}"></script>
        <link rel="stylesheet" href="{{ asset('css/recebimento-unidade.css?v='.$version_css.'-v9') }}">
    @endpush
    <table class="">
        <tr>
            <td width="90%">
                <h6>
                    <i class="fas fa-hand-holding-usd"></i> Controle de recebimentos
                </h6>
            </td>
        </tr>
    </table>
    <div class="card">
        <div class="card-body">
            <div class="row">
                <div class="form-group col-md-3">
                    <sup>Empreendimento:</sup>
                    <select class="form-control" id="listaRecebimentoCa" name="listaRecebimentoCa">
                        <option value="">Selecione</option>
                        @foreach ($empreendimento as $item )
                            <option value="{{$item->Cod}}">{{$item->Ca}}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group col-md-2">
                    <sup>Ano:</sup>
                    <input class="form-control" type="number" step="1" id="ano" id="ano" name="ano" inputmode="numeric" pattern="\d{4}" min="1900" max="2100"  value="{{date('Y')}}">
                </div>
                <div class="form-group col-md-2">
                    <sup>Mês:</sup>
                    <input class="form-control" type="number" step="1" id="mes" name="mes" inputmode="numeric" min="1" max="12"  value="{{date('m')}}">
                </div>
                <div class="form-group col-md-2">
                    <br>
                    <button class="btn btn-info btn-blocked fas fa-search geraListalistaRecebimento"></button>
                </div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body">
            <div class="row">
                <div class="form-group col-md-12">
                    <table class="table table-bordered table-condesed fonte-10">
                        <thead>
                            <tr>
                                <th>Vencimento</th>
                                <th>Unidade</th>
                                <th>Cliente</th>
                                <th>Envio</th>
                                <th>Qtd Moeda</th>
                                <th>R$ Valor</th>
                                <th>Parcela</th>
                                <th>Data pgto</th>
                            </tr>
                        </thead>
                        <tbody id="tbodyParcelas"></tbody>
                        <tfoot id="tfootParcelas"></tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="ru-modal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title"><i class="fas fa-table"></i> Controle de recebimentos da unidade</h6>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Fechar"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div id="ru-planilha"><p class="text-muted">Carregando...</p></div>
                </div>
                <div class="modal-footer">
                    <a href="#" target="_blank" class="btn btn-outline-primary btn-sm" id="ru-cadastro" style="display:none"><i class="fas fa-external-link-alt"></i> Abrir cadastro da unidade</a>
                    <a href="#" class="btn btn-success btn-sm" id="ru-excel" style="display:none"><i class="fas fa-file-excel"></i> Exportar Excel</a>
                    <a href="#" target="_blank" class="btn btn-outline-danger btn-sm" id="ru-imprimir" style="display:none"><i class="fas fa-file-pdf"></i> PDF / Imprimir</a>
                    <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>
@endsection


