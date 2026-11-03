@extends('layouts.model')
@section('content')
<div class="schmitt-page-head">
    <div class="schmitt-breadcrumb">Início / Visão executiva</div>
    <h1>Visão executiva</h1>
    <p>Resumo consolidado de <span class="js-schmitt-company-name">{{ session('empresa_nome') ?: session('base', 'empresa atual') }}</span></p>
</div>
<div class="schmitt-empty-home"></div>
@endsection
