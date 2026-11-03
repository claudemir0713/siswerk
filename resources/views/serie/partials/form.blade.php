<div class="container-fluid serie-page py-4">
    <div class="serie-hero mb-4"><span class="serie-eyebrow">Cadastros financeiros</span><h1 class="mb-1">{{ $titulo }}</h1><p class="mb-0">{{ $subtitulo }}</p></div>
    <div class="row justify-content-center"><div class="col-xl-8"><div class="card serie-card"><div class="card-body p-4 p-lg-5">
        @if($errors->any())<div class="alert alert-danger serie-alert"><strong>Revise os dados informados.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach</ul></div>@endif
        <form method="POST" action="{{ $action }}" class="js-serie-form" novalidate>@csrf @if($method !== 'POST') @method($method) @endif
            <div class="form-row">
                <div class="form-group col-md-4"><label for="Cod">Código <span>*</span></label><input type="number" min="1" class="form-control @error('Cod') is-invalid @enderror" id="Cod" name="Cod" value="{{ $codigo }}" required><small class="form-text text-muted">Identificador usado nas integrações.</small></div>
                <div class="form-group col-md-8"><label for="Serie">Descrição da série <span>*</span></label><input type="text" maxlength="50" class="form-control text-uppercase @error('Serie') is-invalid @enderror" id="Serie" name="Serie" value="{{ old('Serie', $registro ? $registro->Serie : '') }}" required autofocus placeholder="Ex.: NOTA FISCAL"></div>
            </div>
            <div class="form-group"><label for="NumNf">Último número da nota <span>*</span></label><input type="number" min="0" class="form-control @error('NumNf') is-invalid @enderror" id="NumNf" name="NumNf" value="{{ old('NumNf', $registro ? $registro->NumNf : 0) }}" required><small class="form-text text-muted">O próximo lançamento poderá usar a sequência posterior a este número.</small></div>
            <div class="serie-form-actions"><a href="{{ route('serie.listAll') }}" class="btn btn-light"><i class="bi bi-arrow-left mr-2"></i>Voltar</a><button type="submit" class="btn btn-serie-primary js-submit"><i class="bi bi-check2-circle mr-2"></i>Salvar série</button></div>
        </form>
    </div></div></div></div>
</div>
