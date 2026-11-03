@extends('layouts.model')
@push('styles')
<link href="{{ asset('css/serie.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">
@endpush
@section('content')
<div class="serie-page">
    <div class="serie-page-header"><div><div class="serie-eyebrow">Séries</div><h1 class="serie-title">Editar série</h1><p class="serie-subtitle">SUBEditar série</p></div></div>
    <form action="{{ route('serie.edit', ['id'=>$serie->Cod]) }}" id="cadastro-serie" method="post">@csrf
        @method('PATCH')
        <div class="serie-card">
            <div class="serie-card-header"><div class="serie-card-title-wrap"><div class="serie-card-icon"><i class="fas fa-file-invoice"></i></div><div><h2 class="serie-card-title">Dados da série</h2><div class="serie-card-desc">Informações utilizadas na numeração dos documentos</div></div></div></div>
            <div class="serie-card-body"><div class="serie-grid">
                <div class="serie-field serie-col-3"><label for="Cod">Código <span class="serie-required">*</span></label><input class="form-control" type="number" min="1" name="Cod" id="Cod" value="{{ old('Cod', $serie->Cod) }}" placeholder="Código"></div>
                <div class="serie-field serie-col-6"><label for="Serie">Série <span class="serie-required">*</span></label><input class="form-control text-uppercase" type="text" maxlength="50" name="Serie" id="Serie" value="{{ old('Serie', $serie->Serie) }}" placeholder="Informe a série"></div>
                <div class="serie-field serie-col-3"><label for="NumNf">Última nota <span class="serie-required">*</span></label><input class="form-control" type="number" min="0" name="NumNf" id="NumNf" value="{{ old('NumNf', $serie->NumNf) }}" placeholder="Último número"></div>
            </div></div>
            <div class="serie-card-footer"><a class="serie-btn serie-btn-light js-serie-voltar" href="{{ route('serie.listAll') }}"><i class="fas fa-arrow-left"></i> Voltar</a><button class="serie-btn serie-btn-primary" type="submit"><i class="fas fa-save"></i> Salvar</button></div>
        </div>
    </form>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/projeto/serie.js?v='.env('VERSAO_JS', time())) }}"></script>
@endpush
