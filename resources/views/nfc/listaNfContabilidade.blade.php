@extends('layouts.model')
@section('content')
<div class="nfm cmp">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-calculator"></i></span>
        <div class="cmp-txt">
            <h1>Notas para a Contabilidade</h1>
            <p>Escolha o período de chegada e o tipo de lançamento para gerar a lista em uma nova aba.</p>
        </div>
    </div>

    <form method="get" action="{{ route('nfc.gerarNfContabilidade') }}" target="blanck" class="nfm-card nfm-filters">
        @csrf
        <div class="cmp-grade">
            <div class="nfm-field"><label>Chegada de</label><input type="date" name="dtI" value=""></div>
            <div class="nfm-field"><label>Chegada até</label><input type="date" name="dtF" value=""></div>
            <div class="nfm-field">
                <label>Tipo</label>
                <select id="Lanc" name="Lanc" class="sem-chosen">
                    <option value="CONTA">Conta</option>
                    <option value="CAIXA">Caixa</option>
                </select>
            </div>
            <button class="nfm-btn primary" type="submit"><i class="fas fa-play"></i> Gerar</button>
        </div>
    </form>
</div>
@include('compras._assets')
@endsection
