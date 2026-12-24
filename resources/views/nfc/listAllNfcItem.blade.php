@extends('layouts.model')
@section('content')
<div class="nfm cmp">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-search"></i></span>
        <div class="cmp-txt">
            <h1>Consulta de Compras</h1>
            <p>Itens comprados por período, fornecedor, produto e empreendimento.</p>
        </div>
    </div>

    @if (session()->get('success'))
        <div class="alert alert-success">{{ session()->get('success') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="nfm-cards">
        <div class="nfm-card nfm-metric"><div><small>Itens no filtro</small><strong>{{ number_format($itens->count(), 0, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-list"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Valor dos itens</small><strong>R$ {{ number_format($itens->sum('total'), 2, ',', '.') }}</strong></div><span class="nfm-icon"><i class="fas fa-coins"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Frete / despesas</small><strong>R$ {{ number_format($itens->sum('vl_despesa_rateada'), 2, ',', '.') }}</strong></div><span class="nfm-icon ambar"><i class="fas fa-truck"></i></span></div>
        <div class="nfm-card nfm-metric"><div><small>Custo da operação</small><strong>R$ {{ number_format($itens->sum('vl_custo_operacao'), 2, ',', '.') }}</strong></div><span class="nfm-icon verde"><i class="fas fa-hand-holding-usd"></i></span></div>
    </div>

    <form method="get" action="{{ route('nfc.listAllNfcItem') }}" class="nfm-card nfm-filters">
        @csrf
        <div class="cmp-grade">
            <div class="nfm-field"><label>Chegada de</label><input type="date" name="dtI" value="{{ $filtroDtI }}"></div>
            <div class="nfm-field"><label>Chegada até</label><input type="date" name="dtF" value="{{ $filtroDtF }}"></div>
            <div class="nfm-field cmp-2"><label>Fornecedor</label><input type="text" name="fornecedor" value="{{ $filtroFornecedor }}"></div>
            <div class="nfm-field"><label>Nota</label><input type="text" name="Nota" value="{{ $filtroNota }}"></div>
            <div class="nfm-field cmp-2"><label>Produto</label><input type="text" name="produto" value="{{ $filtroProduto }}"></div>
            <div class="nfm-field cmp-2"><label>Empreendimento</label><input type="text" name="cc" value="{{ $filtroCC }}"></div>
            <button class="nfm-btn primary" type="submit"><i class="fas fa-filter"></i> Filtrar</button>
        </div>
    </form>

    <div class="nfm-card">
        <div class="nfm-table-title"><h3>Itens comprados</h3><span>{{ $itens->count() }} item(ns)</span></div>
        <div class="nfm-table-wrap">
    <table class="nfm-table compacta">
        <thead>
            <tr>
                <th width="10%">Empreendimento</th>
                <th width="5%">Código</th>
                <th width="10%">Produto</th>
                <th width="5%">Nota</th>
                <th width="20%">Fornecedor</th>
                <th width="10%">Conta</th>
                <th width="5%">Data</th>
                <th width="5%">Qtd</th>
                <th width="5%">Und</th>
                <th width="5%">Unt</th>
                <th width="5%">Total</th>
                <th width="5%">Frete</th>
                <th width="5%">Custo</th>
            </tr>
        </thead>
        <tbody>
            @php
                $qtd_total = 0;
                $vlr_total = 0;
                $vlr_desp  = 0;
                $vlr_custo = 0;

            @endphp
            @foreach ($itens as $item)
                @php
                    $qtd_total += $item->qtd;
                    $vlr_total += $item->total;
                    $vlr_desp  += $item->vl_despesa_rateada;
                    $vlr_custo += $item->vl_custo_operacao;
                @endphp
                <tr>
                    <td>{{$item->Ca}}</td>
                    <td>{{$item->id_prod}}</td>
                    <td>{{$item->descricao}}</td>
                    <td>{{$item->nr_nota}}</td>
                    <td>{{$item->Razao}}</td>
                    <td>{{$item->Conta}}</td>
                    <td class="c">{{date('d/m/Y',strtotime($item->dt_chegada))}}</td>
                    <td class="r">{{number_format($item->qtd,2,',','.')}}</td>
                    <td class="c">{{$item->und}}</td>
                    <td class="r">{{number_format($item->vl_unt,2,',','.')}}</td>
                    <td class="r">{{number_format($item->total,2,',','.')}}</td>
                    <td class="r">{{number_format($item->vl_despesa_rateada,2,',','.')}}</td>
                    <td class="r">{{number_format($item->vl_custo_operacao,2,',','.')}}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="7">Total</td>
                <td class="r">{{ number_format($qtd_total,2,',','.') }}</td>
                <td></td>
                <td></td>
                <td class="r">{{ number_format($vlr_total,2,',','.') }}</td>
                <td class="r">{{ number_format($vlr_desp,2,',','.') }}</td>
                <td class="r">{{ number_format($vlr_custo,2,',','.') }}</td>
            </tr>
        </tfoot>
    </table>
        </div>
    </div>

    <div class="nfm-card">
        <div class="nfm-table-title"><h3>Resumo por produto</h3></div>
        <div class="nfm-table-wrap">
    <table class="nfm-table compacta curta">
        <thead>
            <tr>
                <th>Produto</th>
                <th>Qtd</th>
                <th>R$ unt</th>
                <th>R$ Total</th>
                <th width="5%">Frete</th>
                <th width="5%">Custo</th>
            </tr>
        </thead>
        <tbody>
            @php
                $qtd_total = 0;
                $vlr_total = 0;
                $vlr_desp  = 0;
                $vlr_custo = 0;
            @endphp
            @foreach ($agrupados as $item)
                @php
                    $qtd_total += $item->qtd;
                    $vlr_total += $item->vl_total;
                    $vlr_desp += $item->desp;
                    $vlr_custo += $item->custo_operacao;
                @endphp

                <tr>
                    <td>{{$item->descricao}}</td>
                    <td class="r">{{number_format($item->qtd,2,',','.')}}</td>
                    <td class="r">{{number_format($item->vl_total/$item->qtd,2,',','.')}}</td>
                    <td class="r">{{number_format($item->vl_total,2,',','.')}}</td>
                    <td class="r">{{number_format($item->desp,2,',','.')}}</td>
                    <td class="r">{{number_format($item->custo_operacao,2,',','.')}}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>Total</td>
                <td class="r">{{ number_format($qtd_total,2,',','.') }}</td>
                <td></td>
                <td class="r">{{ number_format($vlr_total,2,',','.') }}</td>
                <td class="r">{{ number_format($vlr_desp,2,',','.') }}</td>
                <td class="r">{{ number_format($vlr_custo,2,',','.') }}</td>
            </tr>
        </tfoot>

    </table>
        </div>
    </div>
</div>
@include('compras._assets')
@endsection
