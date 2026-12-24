@extends('layouts.model')
@section('content')
@include('compras._assets')
@php
    $urlsCl = ['lista' => route('prod.classificarLista'), 'aplicar' => route('prod.classificarAplicar')];
@endphp
<div class="nfm cmp">
    <div class="nfm-head">
        <span class="cmp-ico"><i class="fas fa-tags"></i></span>
        <div class="cmp-txt">
            <h1>Classificar produtos</h1>
            <p>Busque os produtos, marque e aplique o grupo e o subgrupo de uma vez.</p>
        </div>
        <a href="{{ route('prod.grupoConta') }}" style="margin-left:auto;align-self:center;color:#fff;background:rgba(255,255,255,.16);border-radius:10px;padding:6px 12px;font-size:12px;font-weight:700;text-decoration:none"><i class="fas fa-sitemap"></i> Grupos e subgrupos</a>
    </div>
    @include('prod._classificar')
</div>
@endsection
