@extends('layouts.model')
@section('content')
    @php
        $version_js = env('VERSAO_JS');
        $version_css = env('VERSAO_CSS');
    @endphp
    @push('scripts')
        <script src="{{ asset('js/projeto/financeiro.js?v='.$version_js.'-financeiro-jquery-fix-1') }}"></script>
    @endpush

    <table class="">
        <tr>
            <td width="90%">
                <h6>
                    <i class="fas fa-donate"></i> Saldo Bancário
                </h6>
            </td>
        </tr>
    </table>
    <div class="collapse1" id="collapseExample1">
        <div class="card card-body">
            <form method="get" action="{{ route('financeiro.listAllsaldoBancario') }}">
                @csrf
                <div class="row">
                    <div class="form-group col-md-2">
                        Banco:
                        <select id="CodBancoMov" name="CodBancoMov">
                            @foreach ($banco as $item )
                                <option value="{{$item->Cod}}" {{ ((array_key_exists('CodBancoMov',$dateForm) ? $dateForm['CodBancoMov'] : '')==$item->Cod)?'selected': ''}}>{{$item->Banco}}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-2">
                        Data Inicial:
                        <input type="date" class="form-control" id="dtI" name="dtI" value="{{(array_key_exists('dtI',$dateForm) ? $dateForm['dtI'] : '')}}">
                    </div>
                    <div class="form-group col-md-2">
                        Data Final:
                        <input type="date" class="form-control" id="dtF" name="dtF" value="{{(array_key_exists('dtF',$dateForm) ? $dateForm['dtF'] : '')}}">
                    </div>
                    <div class="form-group col-md-2">
                        Tipo:
                        <select id="TipoData" name="TipoData">
                            <option value="DataPagto" {{ ((array_key_exists('TipoData',$dateForm) ? $dateForm['TipoData'] : '')=='DataPagto')?'selected': ''}}>Baixa</option>
                            <option value="DataConc" {{ ((array_key_exists('TipoData',$dateForm) ? $dateForm['TipoData'] : '')=='DataConc')?'selected': ''}}>Conciliado</option>
                        </select>
                    </div>
                    <div class="form-group col-md-1">
                        <br>
                        <button class="btn btn-outline-success btn-sm btn-block" type="submit" id="btnConsultar" title="Consultar">
                            <span class="fa fa-search"></span>
                        </button>
                    </div>
                    <div class="form-group col-md-1">
                        <br>
                        <button class="btn btn-outline-warning btn-sm btn-block" type="button" id="btnImprimir" title="Imprimir" >
                            <span class="fa fa-print"></span>
                        </button>
                    </div>
                    <div class="form-group col-md-1">
                        <br>
                        <button class="btn btn-outline-danger btn-sm btn-block fonte-12" type="button" name="btnExportaSaldo" id='btnExportaSaldo'  title="Exporta Excel">
                            <span class="far fa-file-excel"></span>
                        </button>
                    </div>
                    <div class="form-group col-md-1">
                        <br>
                        <button class="btn btn-outline-primary btn-sm btn-block fonte-12" type="button" id="btnImportarExtrato" {{ empty($dateForm["CodBancoMov"]) ? "disabled" : "" }} title="Importar extrato do banco (OFX/PDF) para conciliar" data-toggle="modal" data-target="#modalExtrato">
                            <span class="fas fa-file-import"></span>
                        </button>
                    </div>
                </div>
            </form >
        </div>
    </div>
    <div class="scroll">
        <table class="table table-bordered table-condensed fonte-10" id="extrato">
            <thead>
                <tr>
                    <th width="2%">#</th>
                    <th width="10%" >Cod.Banco</th>
                    <th width="10%" >Banco</th>
                    <th width="10%" >Identificador</th>
                    <th width="10%" >Valor Baixa</th>
                    <th width="10%" >Saldo</th>
                    <th width="10%" >Data Baixa</th>
                    <th width="10%" colspan="2">Conciliação</th>
                    <th width="30%" >Cliente/Fornecedor</th>
                </tr>
            </thead>
            <tbody>
                @php
                    $saldo = $saldoInicial;
                    $movC = 0;
                    $movD = 0;
                @endphp
                @foreach ($fluxo as $item )
                    @php
                        ($item->ValorVenc>0)? $fonte ='': $fonte ='fonte-vermelha';
                        $saldo += $item->ValorVenc;
                        ($saldo>0)? $fonteSaldo ='': $fonteSaldo ='fonte-vermelha';

                        $movC += ($item->ValorVenc>0)? $item->ValorVenc :0 ;
                        $movD += ($item->ValorVenc<0)? $item->ValorVenc :0 ;

                        if($item->DataConc){
                            $btn_img_con = 'far fa-thumbs-down';
                            $btn_cor_con = 'btn-outline-danger desconciliar' ;
                        }else{
                            $btn_img_con = 'far fa-thumbs-up';
                            $btn_cor_con = 'btn-outline-success conciliar';
                        }

                    @endphp
                    <tr id="{{$item->N}}">
                        <td align="center">
                            @if ((!$item->DataConc))
                                <input type="checkbox" id="checkConc{{$item->N}}" name="checkConc[]" value="{{$item->N}}" >
                            @endif
                        </td>
                        <td align="center">{{$item->CodBancoMov}}</td>
                        <td align="center">{{$item->Banco}}</td>
                        <td align="center">{{$item->Doc}}</td>
                        <td align="right" class="{{$fonte}}">{{number_format($item->ValorVenc,2,',','.')}}</td>
                        <td align="right" class="{{$fonteSaldo}}">{{number_format($saldo,2,',','.')}}</td>
                        <td align="center">{{date('d/m/Y', strtotime($item->DataPagto))}}</td>
                        <td align="center" width="5%">
                            <span class="dtCon{{$item->N}}">
                                {{($item->DataConc) ?  date('d/m/Y', strtotime($item->DataConc)) : ''}}
                            </span>
                        </td>
                        <td align="center" width="5%">
                            <button class="btn btn-sm {{$btn_cor_con}}" id="{{$item->N}}">
                                <span class="{{$btn_img_con}}"></span>
                            </button>
                        </td>
                        <td align="">{{$item->Razao}}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div><hr>
    <div class="row">
        <div class="form-group col-md-4">
        </div>
        <div class="form-group col-md-3">
            <div class="card">
                {{-- <h6 class="card-header">Resumo</h6> --}}
                <div class="card-body">
                    <table class="table1 fonte-12"  width="100%">
                        <tr>
                            <td><b><i>Saldo Inicial</i></b></td>
                            <td align="right" class={{($saldoInicial<0)? "fonte-vermelha":""}}><b>{{number_format($saldoInicial,2,',','.')}}</b></td>
                        </tr>
                        <tr>
                            <td>Total de Créditos</td>
                            <td align="right">{{number_format($movC,2,',','.')}}</td>
                        </tr>
                        <tr>
                            <td>Total de Débitos</td>
                            <td align="right" class="fonte-vermelha">{{number_format($movD,2,',','.')}}</td>
                        </tr>
                        <tr >
                            <td>Total de Mov.</td>
                            <td align="right" class={{($movC+$movD<0)? "fonte-vermelha":""}}>{{number_format($movC+$movD,2,',','.')}}</td>
                        </tr>
                        <tr >
                            <td><b><i>Saldo Final</i></b></td>
                            <td align="right" class={{($saldo<0)? "fonte-vermelha":""}}><b>{{number_format($saldo,2,',','.')}}</b></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        <div class="form-group col-md-3">
            <div class="card">
                {{-- <h6 class="card-header">Resumo</h6> --}}
                <div class="card-body">
                    <table class="table1 fonte-12"  width="100%">
                        <tr>
                            <td><b><i>Saldo Inicial a Conciliar</i></b></td>
                            <td align="right" class={{($saldoInicialAc<0)? "fonte-vermelha":""}}><b>{{number_format($saldoInicialAc,2,',','.')}}</b></td>
                        </tr>
                        <tr>
                            <td>Créditos a Conciliar no período</td>
                            <td align="right">{{number_format($movAcC,2,',','.')}}</td>
                        </tr>
                        <tr>
                            <td>Débitos a Conciliar no período</td>
                            <td align="right" class="fonte-vermelha">{{number_format($movAcD,2,',','.')}}</td>
                        </tr>
                        <tr >
                            <td>Mov. a Conciliar no período</td>
                            <td align="right" class={{(($movAcC+$movAcD)<0)? "fonte-vermelha":""}}>{{number_format($movAcC+$movAcD,2,',','.')}}</td>
                        </tr>
                        <tr >
                            <td><b><i>Saldo Real</i></b></td>
                            <td align="right" class={{($saldoRel<0)? "fonte-vermelha":""}}><b>{{number_format($saldoRel,2,',','.')}}</b></td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        <div class="form-group col-md-2">
            <div class="row">
                <div class="form-group col-md-12">
                    Data para conciliação
                    <input class="form-control" type="date" id="DataConciliar" name="DataConciliar" value="{{date('Y-m-d')}}">
                </div>
            </div>
            <div class="row">
                <div class="form-group col-md-12">
                    <button class="btn btn-sm btn-outline-success btn-block" id="btnCociliarSelecionado">
                        <span class="far fa-thumbs-up"></span> Conciliar selecionados
                    </button>
                </div>
            </div>
        </div>
    </div>

    @php
        $bancoSel = collect($banco)->firstWhere('Cod', $dateForm['CodBancoMov'] ?? null);
        $nomeBanco = $bancoSel ? $bancoSel->Banco : '';
        $podeLancar = true;
    @endphp
    @if (!empty($dateForm['CodBancoMov']))
        @include('financeiro._modalExtrato')
        @include('financeiro._modalExtratoLancar')
        @push('scripts')
            <script>
                window.EXTRATO = {
                    banco: {{ (int) $dateForm['CodBancoMov'] }},
                    podeLancar: true,
                    analisar: @json(route('extrato.analisar')),
                    conciliar: @json(route('extrato.conciliar')),
                    lancar: @json(route('extrato.lancar'))
                };
            </script>
            <script src="{{ asset('js/projeto/extrato.js?v='.$version_js.'-extrato-2') }}"></script>
        @endpush
    @endif
@endsection


