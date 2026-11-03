@extends('layouts.model')
@section('content')
<div class="row">
    <div class="col-md-6">
        <h3><i class="fas fa-stamp"></i> Lote {{ $lote->id }}</h3>
        <small class="text-muted">{{ $lote->created_at->format('d/m/Y H:i') }}{{ $usuario ? ' · ' . $usuario->name : '' }} · {{ $notas->count() }} nota(s)</small>
    </div>
    <div class="col-md-6 text-right">
        <a href="{{ route('carimbo.index') }}" class="btn btn-secondary btn-sm">Voltar</a>
        <a href="{{ route('carimbo.create') }}" class="btn btn-outline-primary btn-sm"><i class="fas fa-plus"></i> Novo lote</a>
        @if ($notas->count())
            <a href="{{ route('carimbo.zip', $lote->id) }}" class="btn btn-outline-success btn-sm"><i class="fas fa-file-archive"></i> Baixar ZIP</a>
            <a href="{{ route('carimbo.pdfUnico', $lote->id) }}" target="_blank" class="btn btn-success btn-sm"><i class="fas fa-print"></i> PDF único para imprimir</a>
        @endif
    </div>
</div>
<hr>
@include('carimbo.partials.tabela', ['notas' => $notas, 'mostrarLote' => false])
@endsection
