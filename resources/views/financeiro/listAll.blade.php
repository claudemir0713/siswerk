@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    @push('styles')<link href="{{ asset('css/financeiro-listagem.css?v='.$version_css.'-v35-'.@filemtime(public_path('css/financeiro-listagem.css'))) }}" rel="stylesheet">@endpush
    @push('scripts')
        <script src="{{ asset('js/projeto/financeiro.js?v='.$version_js.'-financeiro-cub-20-'.@filemtime(public_path('js/projeto/financeiro.js'))) }}"></script>
    @endpush

    <div class="financeiro-werk">
    <table class="">
        <tr>
            <td width="90%">
                <h6>
                    <i class="fas fa-hand-holding-usd"></i> Financeiro
                    {{ (array_key_exists('transferencia', $dateForm) ? $dateForm['transferencia'] : '') != 'S' ? 'Duplicatas' : 'Transferências' }}
                </h6>
            </td>
        </tr>
    </table>
    <div class="collapse" id="collapseExample">
        <div class="card card-body">
            <form method="get" name="fluxo" id="fluxo" action="{{ route('financeiro.listAll') }}">
                @csrf
                <input type="hidden" name="Destino" id="Destino" value="N">
                <div class="row">
                    <div class="form-group col-md-2">
                        Tipo:
                        <select id="Tipo" name="Tipo">
                            <option value="">Todos</option>
                            <option value="Débito"
                                {{ (array_key_exists('Tipo', $dateForm) ? $dateForm['Tipo'] : '') == 'Débito' ? 'selected' : '' }}>
                                Débito</option>
                            <option value="Crédito"
                                {{ (array_key_exists('Tipo', $dateForm) ? $dateForm['Tipo'] : '') == 'Crédito' ? 'selected' : '' }}>
                                Crédito</option>
                        </select>
                    </div>
                    <div class="form-group col-md-4">
                        Pessoa:
                        <select id="Cli" name="Cli">
                            <option value="">Todos</option>
                            @foreach ($cli as $item)
                                <option value="{{ $item->Cod }}"
                                    {{ array_key_exists('Conta', $dateForm) ? ($dateForm['Cli'] != null ? ($dateForm['Cli'] == $item->Cod ? 'selected' : '') : '') : '' }}>
                                    {{ $item->Razao }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        Conta:
                        <select id="Conta" name="Conta">
                            <option value="">Todos</option>
                            @foreach ($conta as $item)
                                <option value="{{ $item->Cod }}"
                                    {{ (array_key_exists('Conta', $dateForm) ? $dateForm['Conta'] : '') == $item->Cod ? 'selected' : '' }}>
                                    {{ $item->Conta }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        Centro Custo:
                        <select id="Ca" name="Ca">
                            <option value="">Todos</option>
                            @foreach ($Ca as $item)
                                <option value="{{ $item->Cod }}"
                                    {{ (array_key_exists('Ca', $dateForm) ? $dateForm['Ca'] : '') == $item->Cod ? 'selected' : '' }}>
                                    {{ $item->Ca }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-2">
                        Data Inicial:
                        <input type="date" class="form-control" id="dtI" name="dtI"
                            value="{{ array_key_exists('dtI', $dateForm) ? $dateForm['dtI'] : '' }}">
                    </div>
                    <div class="form-group col-md-2">
                        Data Final:
                        <input type="date" class="form-control" id="dtF" name="dtF"
                            value="{{ array_key_exists('dtF', $dateForm) ? $dateForm['dtF'] : '' }}">
                    </div>
                    <div class="form-group col-md-2">
                        Tipo:
                        <select id="TipoDataF" name="TipoDataF">
                            <option value="DataCom"
                                {{ (array_key_exists('TipoDataF', $dateForm) ? $dateForm['TipoDataF'] : '') == 'DataCom' ? 'selected' : '' }}>
                                Emissao</option>
                            <option value="DataVenc"
                                {{ (array_key_exists('TipoDataF', $dateForm) ? $dateForm['TipoDataF'] : '') == 'DataVenc' ? 'selected' : '' }}>
                                Vencimento</option>
                            <option value="DataPagto"
                                {{ (array_key_exists('TipoDataF', $dateForm) ? $dateForm['TipoDataF'] : '') == 'DataPagto' ? 'selected' : '' }}>
                                Baixa</option>
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        Situação:
                        <select id="situacao" name="situacao">
                            <option value="">Todos</option>
                            <option value="abertos"
                                {{ (array_key_exists('situacao', $dateForm) ? $dateForm['situacao'] : '') == 'abertos' ? 'selected' : '' }}>
                                Aberto</option>
                            <option value="pagos"
                                {{ (array_key_exists('situacao', $dateForm) ? $dateForm['situacao'] : '') == 'pagos' ? 'selected' : '' }}>
                                Pagos</option>
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        Sèrie:
                        <select id="serie" name="serie">
                            <option value="">Todos</option>
                            @foreach ($serie as $itemS)
                                <option value="{{ $itemS->Cod }}"
                                    {{ (array_key_exists('serie', $dateForm) ? $dateForm['serie'] : '') == $itemS->Cod ? 'selected' : '' }}>
                                    {{ $itemS->Serie }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        NF:
                        <input type="text" class="form-control" id="nf" name="nf"
                            value="{{ array_key_exists('nf', $dateForm) ? $dateForm['nf'] : '' }}">
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-2">
                        Dpl:
                        <input type="text" class="form-control" id="dpl" name="dpl"
                            value="{{ array_key_exists('dpl', $dateForm) ? $dateForm['dpl'] : '' }}">
                    </div>
                    <div class="form-group col-md-2" title="Traz todos os títulos da unidade da nota, em qualquer data">
                        NF-e ABI nº:
                        <input type="text" class="form-control" id="nfeabi" name="nfeabi" inputmode="numeric" autocomplete="off"
                            value="{{ $dateForm['nfeabi'] ?? '' }}">
                    </div>
                    <div class="form-group col-md-2" title="Traz todos os títulos da unidade, em qualquer data. Escolha o Centro Custo se o número se repete em outro empreendimento.">
                        Unidade:
                        <input type="text" class="form-control" id="unidade" name="unidade" autocomplete="off"
                            value="{{ $dateForm['unidade'] ?? '' }}">
                    </div>
                    <div class="form-group col-md-2" title="Traz todos os títulos do contrato do Comercial (parcelas, permuta, renegociações e entrega das chaves), em qualquer data">
                        Contrato:
                        <input type="text" class="form-control" id="contrato" name="contrato" autocomplete="off" placeholder="CTR-153-00001"
                            value="{{ $dateForm['contrato'] ?? '' }}">
                    </div>
                    <div class="form-group col-md-2" title="Tipo da parcela pelo documento: entrada (E), reforço (R), mensal (número), permuta (PMT-E / PMT-S), sinal (S), chaves (CH), financiamento (F)">
                        Tipo da parcela:
                        <select id="tipo_parcela" name="tipo_parcela">
                            @foreach (['' => 'Todos', 'ENTRADA' => 'Entrada', 'REFORCO' => 'Reforço', 'MENSAL' => 'Mensal', 'PERMUTA' => 'Permuta', 'SINAL' => 'Sinal', 'CHAVES' => 'Chaves', 'FINANCIAMENTO' => 'Financiamento'] as $k => $v)
                                <option value="{{ $k }}" {{ ($dateForm['tipo_parcela'] ?? '') === $k ? 'selected' : '' }}>{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        Moeda:
                        <select id="moeda" name="moeda">
                            <option value="">Todos</option>
                            @foreach ($moedas as $itemM)
                                <option value="{{ $itemM->id }}"
                                    {{ (array_key_exists('moeda', $dateForm) ? $dateForm['moeda'] : '') == $itemM->id ? 'selected' : '' }}>
                                    {{ $itemM->moeda }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        Autorização do diretor:
                        <select id="autorizacao" name="autorizacao" title="Vale para títulos de notas de compra do Suprimentos">
                            @php $aut = $dateForm['autorizacao'] ?? ''; @endphp
                            <option value="">Todos</option>
                            <option value="autorizados" {{ $aut == 'autorizados' ? 'selected' : '' }}>Autorizados</option>
                            <option value="nao" {{ $aut == 'nao' ? 'selected' : '' }}>Não autorizados (todos)</option>
                            <option value="aguardando" {{ $aut == 'aguardando' ? 'selected' : '' }}>Aguardando o diretor</option>
                            <option value="recusados" {{ $aut == 'recusados' ? 'selected' : '' }}>Recusados / vencidos</option>
                            <option value="sem" {{ $aut == 'sem' ? 'selected' : '' }}>Sem pedido de autorização</option>
                            <option value="naoenviados" {{ $aut == 'naoenviados' ? 'selected' : '' }}>Ainda não enviados para autorização</option>
                        </select>
                    </div>
                </div>
                <div class="row">
                    <div class="form-group col-md-2">
                        Transferência:
                        <select id="transferencia" name="transferencia">
                            <option value="N"
                                {{ (array_key_exists('transferencia', $dateForm) ? $dateForm['transferencia'] : '') == 'N' ? 'selected' : '' }}>
                                Não</option>
                            <option value="S"
                                {{ (array_key_exists('transferencia', $dateForm) ? $dateForm['transferencia'] : '') == 'S' ? 'selected' : '' }}>
                                Sim</option>
                        </select>
                    </div>
                    <div class="form-group col-md-3">
                        CPF/CNPJ:
                        <input type="text" class="form-control cnpj" id="Cnpj" name="Cnpj"
                            value="{{ array_key_exists('Cnpj', $dateForm) ? $dateForm['Cnpj'] : '' }}">
                    </div>
                    <div class="form-group col-md-4">
                        Obs:
                        <input type="text" class="form-control" id="Obs" name="Obs"
                            value="{{ array_key_exists('Obs', $dateForm) ? $dateForm['Obs'] : '' }}">
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" type="submit">
                    <span class="fas fa-play"></span> Filtrar
                </button>
            </form>
        </div>
    </div>
    <table class="table table-condensed fonte-8">
        <tr>
            <td width="5%" align="center">
                <button class="btn btn-outline-primary btn-sm btn-block fonte-12" type="button" data-toggle="collapse"
                    data-target="#collapseExample" aria-expanded="false" aria-controls="collapseExample"
                    title="Filtros">
                    <span class="fas fa-filter"></span>
                </button>
            </td>
            <td width="5%" align="center">
                <a class="btn btn-outline-secondary btn-sm btn-block addFinanceiro fonte-12" href="#"
                    title="Novo">
                    <i class="fas fa-plus-circle"></i>
                </a>
            </td>
            <td width="5%" align="center">
                <button class="btn btn-outline-success btn-sm btn-block fonte-12 atualizaTransferencia" type="button"
                    title="Transferência">
                    <span class="fas fa-map-signs"></span>
                </button>
            </td>
            <td width="5%" align="center">
                <button class="btn btn-outline-danger btn-sm btn-block fonte-12 exportaFluxo" type="submit"
                    name="exportaFluxo" id='exportaFluxo' title="Exporta Excel">
                    <span class="far fa-file-excel"></span>
                </button>
            </td>
            <td width="5%" align="center">
                <button class="btn btn-outline-warning btn-sm btn-block fonte-12 imprimirFluxo" type="submit"
                    title="Imprimir">
                    <span class="fa fa-print"></span>
                </button>
            </td>
            <td width="5%" align="center">
                <button class="btn btn-outline-info btn-sm btn-block fonte-12 baixaSelecionados" type="button"
                    title="Baixar selecionados">
                    <span class="fas fa-donate"></span>
                </button>
            </td>
            <td width="5%" align="center">
                <button class="btn btn-outline-danger btn-sm btn-block fonte-12 deletarSelecionados" type="button"
                    title="Deletar selecionados">
                    <span class="far fa-trash-alt"></span>
                </button>
            </td>
            <td width="5%" align="center">
                <button class="btn btn-outline-success btn-sm btn-block fonte-12 geraFatura" type="button"
                    title="Gera Fatura" {{ $pessoaSelecionada != 'S' ? 'disabled' : '' }}>
                    <span class="fas fa-file-invoice-dollar"></span>
                </button>

            </td>
            <td width="5%" align="center">
                <button class="btn btn-outline-secondary btn-sm btn-block fonte-12 imprimeAutorizacoes" type="button"
                    title="Imprimir as autorizações de pagamento dos títulos marcados (para anexar ao fechamento de caixa)" data-url="{{ route('sup.autorizacoes.imprimir.lote') }}">
                    <span class="fas fa-file-signature"></span>
                </button>
            </td>
            <td width="5%" align="center"></td>
            <td width="5%" align="center"></td>
            <td width="5%" align="center"></td>
            <td width="5%" align="center"></td>
            <td width="5%" align="center">
                <button class="btn btn-outline-primary btn-sm btn-block fonte-12 enviaAutorizacao" type="button"
                    title="Enviar os títulos marcados para autorização do diretor (link/e-mail ou folha para assinar)"
                    data-url="{{ route('sup.autorizacoes.titulos') }}" data-dir="{{ url('/suprimentos/0/autorizacoes/diretores') }}">
                    <span class="fas fa-paper-plane"></span>
                </button>
            </td>
            <td class="td-ampliar">
                <button type="button" id="btnAmpliarGrade" class="fin-ampliar-btn" title="Ampliar / reduzir a grade">
                    <i class="fas fa-expand-arrows-alt"></i> <span>Ampliar grade</span>
                </button>
            </td>
        </tr>
    </table>

@if(isset($titulosOutrasNfs) && $titulosOutrasNfs->count() > 0)

    @php
        $quantidadeOutrosTitulos = $titulosOutrasNfs->count();
        $valorOutrosTitulos = 0;

        foreach ($titulosOutrasNfs as $tituloAberto) {
            $valorTitulo = $tituloAberto->Valor !== null
                ? $tituloAberto->Valor
                : 0;

            $valorPago = $tituloAberto->ValorPagto !== null
                ? $tituloAberto->ValorPagto
                : 0;

            $valorOutrosTitulos += $valorTitulo - $valorPago;
        }
    @endphp

    <div class="alert alert-warning">
        <div>
            <strong>
                <i class="fas fa-exclamation-triangle"></i>
                Atenção!
            </strong>

            Foram encontrados

            <strong>
                {{ $quantidadeOutrosTitulos }}
            </strong>

            título(s) aberto(s) dos fornecedores relacionados,
            vinculados a outras notas fiscais.

            Valor total em aberto:

            <strong>
                R$ {{ number_format(
                    $valorOutrosTitulos,
                    2,
                    ',',
                    '.'
                ) }}
            </strong>
        </div>

        <div class="mt-2">
            <button
                class="btn btn-outline-warning btn-sm"
                type="button"
                data-toggle="collapse"
                data-target="#outrasNotasFornecedor"
                aria-expanded="false"
                aria-controls="outrasNotasFornecedor"
            >
                <i class="fas fa-eye"></i>
                Visualizar outras notas
            </button>
        </div>

        <div
            class="collapse mt-2"
            id="outrasNotasFornecedor"
        >
            <div class="card card-body">
                <table class="table table-bordered table-condensed fonte-9">
                    <thead>
                        <tr>
                            <th>Cliente/Fornecedor</th>
                            <th width="100px">NF</th>
                            <th width="130px">Título</th>
                            <th width="120px">Vencimento</th>
                            <th width="150px">Valor em aberto</th>
                            <th>Observação</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($titulosOutrasNfs as $outroTitulo)
                            @php
                                $valorTitulo = $outroTitulo->Valor !== null
                                    ? $outroTitulo->Valor
                                    : 0;

                                $valorPago = $outroTitulo->ValorPagto !== null
                                    ? $outroTitulo->ValorPagto
                                    : 0;

                                $valorAbertoTitulo =
                                    $valorTitulo - $valorPago;
                            @endphp

                            <tr>
                                <td>
                                    {{ $outroTitulo->Razao }}
                                </td>

                                <td align="center">
                                    {{ $outroTitulo->NF }}
                                </td>

                                <td align="center">
                                    {{ $outroTitulo->Dpl }}
                                </td>

                                <td align="center">
                                    @if($outroTitulo->DataVenc)
                                        {{ date(
                                            'd/m/Y',
                                            strtotime($outroTitulo->DataVenc)
                                        ) }}
                                    @endif
                                </td>

                                <td align="right">
                                    R$ {{ number_format(
                                        $valorAbertoTitulo,
                                        2,
                                        ',',
                                        '.'
                                    ) }}
                                </td>

                                <td>
                                    {{ $outroTitulo->Obs }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>

                    <tfoot>
                        <tr>
                            <th colspan="2" style="text-align: right;">
                                Total:
                            </th>

                            <th style="text-align: center;">
                                {{ $quantidadeOutrosTitulos }} título(s)
                            </th>

                            <th></th>

                            <th style="text-align: right;">
                                R$ {{ number_format(
                                    $valorOutrosTitulos,
                                    2,
                                    ',',
                                    '.'
                                ) }}
                            </th>

                            <th></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
@endif

    <div class="scroll" id="gradeFinanceiro">
        <table class="table table-bordered table-condensed fonte-9 tabela-ordenavel">
            <thead>
                <tr>
                    <th width="1px"><input type="checkbox" id="checkAll" title="selecinar todos"></th>
                    <th width="1px"></th>
                    <th width="1px"></th>
                    <th width="1px"></th>
                    <th width="20px">Série <i class="fas fa-caret-down icone-ordem"></i></th>
                    <th width="50px">Nf <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="50px">Dpl <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="500px">Cliente/Fornecedor <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="400px">Conta <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="400px">Centro Custo <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="80px">Unidade <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="90px" title="Série/número da NF-e ABI autorizada da unidade">NF-e ABI <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="100px">DtEmissão <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="150px">R$ Emissão <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="150px">Moeda <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="150px">Saldo Moeda <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="150px">Cotação <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="150px">R$ Atualizado <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="100px">Vencimento <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="100px">Dt Baixa <i class="fas fa-caret-down icone-ordem"></th>
                    <th width="150px">R$ Baixa <i class="fas fa-caret-down icone-ordem"></th>
                </tr>
            </thead>
            @php
                $D_juros = 0;
                $C_juros = 0;
                $T_jurosEnc = 0; $T_correcao = 0;   // juros/encargos e correção da moeda gravados na baixa
                $D_descontos = 0;
                $C_descontos = 0;
                $D_aberto = 0;
                $C_aberto = 0;
                $D_emissao = 0;
                $C_emissao = 0;
                $D_baixa = 0;
                $C_baixa = 0;
                $D_aberto_atu = 0;
                $C_aberto_atu = 0;
                $D_emissao_atu = 0;
                $C_emissao_atu = 0;
                $D_baixa_atu = 0;
                $C_baixa_atu = 0;
                $semIdx_qtd = 0;
                $semIdx_valor = 0;
                $semIdx_docs = [];
                $fundPgto = '';
            @endphp

            <tbody>
                @foreach ($fluxo as $item)
                    @php
                        if ($item->Valor < 0) {
                            $fonte = 'fonte-vermelha negrito';
                            $D_juros += $item->descontos;
                            $D_descontos += $item->juros;
                            $D_emissao += $item->Valor;
                            $D_baixa += $item->ValorPagto;
                            $D_aberto += $item->ValorVenc - $item->ValorPagto;
                        } else {
                            $fonte = '';
                            $C_juros += $item->juros;
                            $T_jurosEnc += abs((float) ($item->valor_juros ?? 0));
                            $T_correcao += (float) ($item->valor_correcao ?? 0);
                            $C_descontos += $item->descontos;
                            $C_emissao += $item->Valor;
                            $C_baixa += $item->ValorPagto;
                            $C_aberto += $item->ValorVenc - $item->ValorPagto;
                        }

                        // Valores atualizados (vlr_atualizado vem em módulo): aplica o sinal do título
                        $sinalAtu = $item->Valor < 0 ? -1 : 1;
                        // vlr_atualizado_total = valor atualizado; sem moeda/cotação mantém o valor original
                        $emissaoAtu = $sinalAtu * (float) $item->vlr_atualizado_total;
                        if ($item->atualizado_sem_indice) {
                            $semIdx_qtd++;
                            $semIdx_valor += $emissaoAtu;
                            $semIdx_docs[] = $item->Dpl ?: $item->N;
                        }
                        $abertoNom = abs((float) $item->ValorVenc);
                        $proporcaoAberto = $abertoNom > 0
                            ? max(0, min(1, ($abertoNom - abs((float) $item->ValorPagto)) / $abertoNom))
                            : ($item->ValorPagto ? 0 : 1);
                        $abertoAtu = $emissaoAtu * $proporcaoAberto;
                        $baixaAtu = $emissaoAtu - $abertoAtu;
                        if ($sinalAtu < 0) {
                            $D_emissao_atu += $emissaoAtu;
                            $D_aberto_atu += $abertoAtu;
                            $D_baixa_atu += $baixaAtu;
                        } else {
                            $C_emissao_atu += $emissaoAtu;
                            $C_aberto_atu += $abertoAtu;
                            $C_baixa_atu += $baixaAtu;
                        }

                        $item->ValorPagto ? ($fundPgto = ' bg-white') : ($fundPgto = ' bg-azul');
                    @endphp
                    <tr class="{{ $fonte }}{{ $fundPgto }} linha-principal-financeiro" data-financeiro-grupo="{{ $item->N }}">
                        @if ($item->Conta != 'Transferência')
                            <td align="center">
                                <input class="checkboxVlr" type="checkbox" id="N{{ $item->N }}" name="N[]"
                                    N={{ $item->N }} idVlr={{ $item->Valor }} value="{{ $item->N }}"
                                    {{ $item->DataPagto ? 'disabled' : '' }}>
                            </td>
                            <td align="center">
                                <a class="btn btn-outline-info btn-sm btn-block fonte-8 atualizaFinanceiro"
                                    N={{ $item->N }} href="#" title="Alterar">
                                    <i class="fas fa-marker"></i>
                                </a>
                            </td>
                            <td align="center">
                                @if ($item->ValorPagto != 0 || $item->DataPagto)
                                    {{-- título já baixado: no lugar da lixeira (que não vale para baixado) fica o estorno direto na grade --}}
                                    <button class="btn btn-outline-warning btn-sm btn-block fonte-8 estornaBaixa" type="button"
                                        N="{{ $item->N }}" title="Estornar a baixa (limpa pagamento, banco e conciliação; o valor do título não muda)">
                                        <span class="fas fa-undo"></span>
                                    </button>
                                @else
                                    <a class="" href="#">
                                        <button class="btn btn-outline-danger delete btn-sm btn-block fonte-8" type="submit"
                                            route="/financeiro/destroy" id="{{ $item->N }}" origem="financeiro"
                                            title="Eliminar">
                                            <span class="far fa-trash-alt"></span>
                                        </button>
                                    </a>
                                @endif
                            </td>
                        @else
                            <td align="center" colspan="3">
                                <a class="" href="#">
                                    <button class="btn btn-outline-danger delete btn-sm btn-block fonte-8" type="submit"
                                        route="/financeiro/destroyTransf" id="{{ $item->N }}" origem="financeiro"
                                        title="Estornar">
                                        <span class="fas fa-undo"></span>
                                    </button>
                                </a>
                            </td>
                        @endif
                        <td>
                            <button class="btn btn-outline-warning btn-sm btn-block fonte-8 imprimeRecibo" type="button"
                                N={{ $item->N }} title="Recibo">
                                <span class="fas fa-receipt"></span>
                            </button>
                        </td>
                        <td align="center">{{ substr((string) $item->Serie, 10) }} </td>
                        <td align="center">{{ $item->NF }}
                            @if (isset($autDigital[$item->N]))
                                @php $ad = $autDigital[$item->N]; $adCor = ['APROVADA' => 'success', 'PENDENTE' => 'warning', 'VENCIDA' => 'danger', 'RECUSADA' => 'danger', 'CANCELADA' => 'secondary', 'SEM' => ($autExigida ? 'danger' : 'secondary')][$ad['situacao']] ?? 'secondary'; $adTxt = ['APROVADA' => (($ad['via'] ?? '') === 'PAPEL' ? 'Aut. impressa' : 'Aut. digital'), 'PENDENTE' => (($ad['via'] ?? '') === 'PAPEL' ? 'Aguarda assinatura' : 'Aguarda aut.'), 'VENCIDA' => 'Aut. vencida', 'RECUSADA' => 'Recusada', 'CANCELADA' => 'Sem aut.', 'SEM' => 'Sem aut.'][$ad['situacao']] ?? ''; @endphp
                                @php
                                    $adDados = ['sit' => $ad['situacao'], 'nota' => $ad['nota'] ?? '', 'por' => $ad['por'] ?? '', 'em' => $ad['em'] ?? '', 'via' => $ad['via'] ?? '', 'cod' => $ad['codigo'] ?? '', 'exp' => $ad['expira_em'] ?? '', 'dest' => $ad['destinatario'] ?? '', 'mot' => $ad['motivo'] ?? '', 'sol' => $ad['sol_por'] ?? '', 'solem' => $ad['sol_em'] ?? '', 'emp' => $ad['emp_id'] ?? 0, 'nid' => $ad['nota_id'] ?? 0, 'exigida' => (bool) $autExigida, 'forn' => (string) $item->Razao, 'nf' => (string) $item->NF];
                                @endphp
                                <br><button type="button" class="aut-pill aut-{{ $ad['situacao'] }}" data-aut='@json($adDados, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)' title="Clique para ver a autorização">{!! ['APROVADA' => (($ad['via'] ?? '') === 'PAPEL' ? '<i class="fas fa-print"></i>' : '<i class="fas fa-check-circle"></i>'), 'PENDENTE' => '<i class="far fa-clock"></i>', 'VENCIDA' => '<i class="fas fa-hourglass-end"></i>', 'RECUSADA' => '<i class="fas fa-times-circle"></i>', 'CANCELADA' => '<i class="fas fa-ban"></i>', 'SEM' => '<i class="fas fa-exclamation-circle"></i>'][$ad['situacao']] ?? '' !!} {{ $adTxt }}</button>
                            @endif
                            @if (!empty($anexosTitulo[$item->N]))
                                <br><button type="button" class="anx-pill" data-anx='@json($anexosTitulo[$item->N], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)' data-anx-tit="{{ $item->Dpl }} · {{ $item->Razao }}" title="Ver os anexos para conferir"><i class="fas fa-paperclip"></i> Anexos ({{ count($anexosTitulo[$item->N]) }})</button>
                            @endif </td>
                        <td align="center">{{ $item->Dpl }} </td>
                        <td align="" class="cel-corta" title="{{ $item->Razao }}">{{ $item->Razao }}</td>
                        <td align="" class="cel-corta" title="{{ $item->Conta }}">{{ $item->Conta }}</td>
                        <td align="" class="cel-corta" title="{{ $item->Ca }}">{{ $item->Ca }}</td>
                        <td align="center">{{ $item->unidade }} </td>
                        <td align="center" class="text-nowrap">{{ $item->nfeabi }} </td>
                        <td align="center">{{ date('d/m/Y', strtotime($item->DataCom)) }} </td>
                        <td align="right">{{ number_format($item->Valor, 2, ',', '.') }} </td>
                        <td align="center">{{ $item->moeda }} </td>
                        <td align="right">{{ number_format((float) $item->saldo_cub, 6, ',', '.') }} </td>
                        <td align="right">{{ number_format((float) $item->vlr_moeda, 2, ',', '.') }} </td>
                        <td align="right">{{ number_format((float) $item->vlr_atualizado, 2, ',', '.') }}
                        </td>
                        <td align="center">{{ date('d/m/Y', strtotime($item->DataVenc)) }} </td>
                        <td align="center">{{ $item->ValorPagto == 0 ? '' : date('d/m/Y', strtotime($item->DataPagto)) }}
                        </td>
                        <td align="right">{{ number_format((float) $item->ValorPagto, 2, ',', '.') }} </td>
                    </tr>
                    @if (trim((string) $item->Obs) !== '')
                        <tr class="linha-observacao-financeiro {{ $fonte }}{{ $fundPgto }}" data-financeiro-grupo="{{ $item->N }}">
                            <td colspan="21">
                                <div class="observacao-financeiro" title="{{ $item->Obs }}">
                                    <i class="far fa-sticky-note"></i>
                                    <strong>Observação:</strong>
                                    <span class="observacao-financeiro-texto">{{ $item->Obs }}</span>
                                </div>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
    <hr>
    {{-- Resumo financeiro (cards) — somente apresentação; usa as variáveis calculadas acima --}}
    @php
        $wfMoney = function ($v) {
            $v = round((float) $v, 2);
            return ($v < 0 ? '- ' : '') . 'R$ ' . number_format(abs($v), 2, ',', '.');
        };
        $wfZero = function ($v) {
            return round((float) $v, 2) == 0 ? 'zero' : '';
        };
        $wfPct = function ($dif, $orig) {
            return abs((float) $orig) > 0 ? ((float) $dif / abs((float) $orig)) * 100 : 0;
        };

        $wfCards = [
            [
                'titulo' => 'EM ABERTO',
                'accent' => '#e9a23b',
                'icone' => '◷',
                'cred' => $C_aberto,
                'deb' => $D_aberto,
                'credAtu' => $C_aberto_atu,
                'debAtu' => $D_aberto_atu,
                'difLabel' => 'Atualização',
            ],
            [
                'titulo' => 'EMISSÃO',
                'accent' => '#16a7c4',
                'icone' => '▣',
                'cred' => $C_emissao,
                'deb' => $D_emissao,
                'credAtu' => $C_emissao_atu,
                'debAtu' => $D_emissao_atu,
                'difLabel' => 'Atualização',
            ],
            [
                'titulo' => 'BAIXAS',
                'accent' => '#2d9a70',
                'icone' => '✓',
                'cred' => $C_baixa,
                'deb' => $D_baixa,
                'credAtu' => $C_baixa_atu,
                'debAtu' => $D_baixa_atu,
                'difLabel' => 'Diferença',
            ],
        ];

        $wfAcrescimos = $C_juros + $D_juros;
        $wfDescontos = $C_descontos + $D_descontos;
    @endphp

    <section id="wfResumo">
        <div class="wf-head">
            <div>
                <h2>Resumo financeiro</h2>
                <p>Visão consolidada dos registros filtrados</p>
            </div>
            <div class="wf-toggle">
                <button type="button" id="wfCompactBtn" class="active" onclick="wfSetMode(false)">Resumo</button>
                <button type="button" id="wfDetailBtn" onclick="wfSetMode(true)">Crédito e débito</button>
            </div>
        </div>

        <div class="wf-cards">
            {{-- CONTAS --}}
            <article class="wf-card" style="--accent:#2878ae">
                <div class="wf-title"><h3>CONTAS</h3><div class="wf-icon">▤</div></div>
                <div class="wf-main {{ $wfZero($C_baixa) }}">{{ $wfMoney($C_baixa) }}</div>
                <div class="wf-caption">Total recebido no período</div>
                <div class="wf-account">
                    <div class="wf-mini"><span>Recebidas</span><strong class="{{ $wfZero($C_baixa) }}">{{ $wfMoney($C_baixa) }}</strong></div>
                    <div class="wf-mini"><span>Pagas</span><strong class="{{ $wfZero($D_baixa) }}">{{ $wfMoney($D_baixa) }}</strong></div>
                </div>
                <div class="wf-divider"></div>
                @php $wfOutros = round($wfAcrescimos - $T_jurosEnc - $T_correcao, 2); @endphp
                <div class="wf-metric"><span>Juros e encargos</span><strong class="{{ $wfZero($T_jurosEnc) }}">{{ $wfMoney($T_jurosEnc) }}</strong></div>
                <div class="wf-metric"><span>Correção da moeda</span><strong class="{{ $wfZero($T_correcao) }}">{{ $wfMoney($T_correcao) }}</strong></div>
                @if (abs($wfOutros) >= 0.01)
                    <div class="wf-metric"><span>Outros acréscimos</span><strong class="{{ $wfZero($wfOutros) }}">{{ $wfMoney($wfOutros) }}</strong></div>
                @endif
                <div class="wf-metric"><span>Descontos</span><strong class="{{ $wfZero($wfDescontos) }}">{{ $wfMoney($wfDescontos) }}</strong></div>
            </article>

            @foreach ($wfCards as $wfc)
                @php
                    $wfOrig = $wfc['cred'] + $wfc['deb'];
                    $wfAtu = $wfc['credAtu'] + $wfc['debAtu'];
                    $wfDif = $wfAtu - $wfOrig;
                    $wfVar = $wfPct($wfDif, $wfOrig);
                    $wfVarZero = round($wfVar, 2) == 0;
                @endphp
                <article class="wf-card" style="--accent:{{ $wfc['accent'] }}">
                    <div class="wf-title"><h3>{{ $wfc['titulo'] }}</h3><div class="wf-icon">{{ $wfc['icone'] }}</div></div>
                    <div class="wf-compact">
                        <div class="wf-main {{ $wfZero($wfAtu) }}">{{ $wfMoney($wfAtu) }}</div>
                        <div class="wf-caption">Total atualizado</div>
                        <div class="wf-divider"></div>
                        <div class="wf-metric"><span>Valor original</span><strong class="{{ $wfZero($wfOrig) }}">{{ $wfMoney($wfOrig) }}</strong></div>
                        <div class="wf-metric"><span>{{ $wfc['difLabel'] }}</span><strong class="{{ $wfZero($wfDif) }}">{{ $wfMoney($wfDif) }}</strong></div>
                        <div class="wf-metric"><span>Variação</span>
                            <strong class="wf-variation {{ $wfVarZero ? 'zero' : ($wfVar < 0 ? 'negative' : '') }}">{{ $wfVarZero ? '' : ($wfVar < 0 ? '↓ ' : '↑ ') }}{{ number_format(abs($wfVar), 2, ',', '.') }}%</strong>
                        </div>
                        @if ($wfc['titulo'] == 'EMISSÃO' && $semIdx_qtd > 0)
                            <div class="wf-note" title="Títulos: {{ implode(', ', array_slice($semIdx_docs, 0, 40)) }}{{ count($semIdx_docs) > 40 ? '…' : '' }}">
                                {{ $semIdx_qtd }} {{ $semIdx_qtd == 1 ? 'título sem moeda/cotação mantido' : 'títulos sem moeda/cotação mantidos' }} pelo valor original ({{ $wfMoney($semIdx_valor) }})
                            </div>
                        @endif
                    </div>
                    <div class="wf-details">
                        <div class="wf-detail-title">Movimento</div>
                        <div class="wf-metric"><span>Crédito</span><strong class="{{ $wfZero($wfc['cred']) }}">{{ $wfMoney($wfc['cred']) }}</strong></div>
                        <div class="wf-metric"><span>Débito</span><strong class="{{ $wfZero($wfc['deb']) }}">{{ $wfMoney($wfc['deb']) }}</strong></div>
                        <div class="wf-metric"><span>Saldo</span><strong class="{{ $wfZero($wfOrig) }}">{{ $wfMoney($wfOrig) }}</strong></div>
                        <div class="wf-detail-title">Atualizado</div>
                        <div class="wf-metric"><span>Crédito</span><strong class="{{ $wfZero($wfc['credAtu']) }}">{{ $wfMoney($wfc['credAtu']) }}</strong></div>
                        <div class="wf-metric"><span>Débito</span><strong class="{{ $wfZero($wfc['debAtu']) }}">{{ $wfMoney($wfc['debAtu']) }}</strong></div>
                    </div>
                </article>
            @endforeach
        </div>
    </section>
    <script>
        function wfSetMode(detail) {
            document.getElementById('wfResumo').classList.toggle('show-details', detail);
            document.getElementById('wfCompactBtn').classList.toggle('active', !detail);
            document.getElementById('wfDetailBtn').classList.toggle('active', detail);
        }
    </script>

    </div>

    @include('financeiro.modalEdita')
    @include('financeiro.modalAdd')
    @include('financeiro.modalTransf')
    @include('financeiro.modalBaixaCheque')
    @include('financeiro.modalBaixaChequePagto')
    @include('financeiro.modalBaixaSelecionados')

@endsection
