@extends('layouts.model')
@section('content')
<div class="row">
    <div class="col-md-8"><h3><i class="fas fa-stamp"></i> Notas carimbadas</h3></div>
    <div class="col-md-4 text-right"><a href="{{ route('carimbo.create') }}" class="btn btn-success btn-sm"><i class="fas fa-plus"></i> Carimbar notas</a></div>
</div>
<hr>
<form method="GET" action="{{ route('carimbo.index') }}" class="card card-body fonte-10 mb-3">
    <div class="row align-items-end">
        <div class="form-group col-md-3">Obra:
            <select name="obra" class="form-control fonte-10">
                <option value="">Todas</option>
                @foreach ($obras as $obra)
                    <option value="{{ $obra->Cod }}" {{ (string) $filtros['obra'] === (string) $obra->Cod ? 'selected' : '' }}>{{ $obra->Ca }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-group col-md-2">Data de:<input type="date" name="de" class="form-control fonte-10" value="{{ $filtros['de'] }}"></div>
        <div class="form-group col-md-2">Até:<input type="date" name="ate" class="form-control fonte-10" value="{{ $filtros['ate'] }}"></div>
        <div class="form-group col-md-2">Arquivo:<input name="arquivo" class="form-control fonte-10" value="{{ $filtros['arquivo'] }}"></div>
        <div class="form-group col-md-1">
            <div class="form-check"><input type="checkbox" name="nc" value="1" id="filtro-nc" class="form-check-input" {{ $filtros['nc'] ? 'checked' : '' }}>
                <label for="filtro-nc" class="form-check-label">Só NC</label></div>
        </div>
        <div class="form-group col-md-2"><button class="btn btn-primary btn-sm btn-block"><i class="fas fa-search"></i> Filtrar</button></div>
    </div>
</form>
@include('carimbo.partials.tabela', ['notas' => $notas, 'mostrarLote' => true])
{{ $notas->links() }}
@endsection
