@extends('layouts.model')
@section('content')
@php
    $version_js = env('VERSAO_JS');
    $version_css = env('VERSAO_CSS');
@endphp
<link rel="stylesheet" href="{{ asset('css/projetos-anexos.css?v='.$version_css) }}">

<div class="anexos-reserva-page">
    <div class="anexos-topo">
        <div>
            <span class="anexos-eyebrow"><i class="fas fa-paperclip"></i> Documentos da reserva</span>
            <h2>Anexos da unidade</h2>
            <p>Gerencie documentos, contratos, propostas e arquivos relacionados à reserva.</p>
        </div>
        <div class="anexos-contexto">
            <div><small>Empreendimento</small><strong>{{ $reserva->Ca }}</strong></div>
            <div><small>Unidade</small><strong>{{ $reserva->no_apto }}</strong></div>
            <div><small>Reserva</small><strong>#{{ $reserva->Id }}</strong></div>
        </div>
    </div>

    <div class="anexos-grid">
        <section class="anexos-card anexos-upload-card">
            <div class="anexos-card-head">
                <div><i class="fas fa-cloud-upload-alt"></i></div>
                <div><h4>Novo anexo</h4><p>Informe uma descrição e selecione o arquivo.</p></div>
            </div>
            <form id="form-upload-reserva" action="{{ route('uploadReserva') }}" method="post" enctype="multipart/form-data" onsubmit="return false;">
                @csrf
                <input type="hidden" name="reserva_id" value="{{ $reserva->Id }}">
                <input type="hidden" name="nomeAnexo" value="{{ $reserva->Id }}">
                <input type="hidden" name="codCa" value="{{ $reserva->centro_custo }}">
                <div class="form-group">
                    <label for="nomeArquivo">Descrição do arquivo*</label>
                    <input type="text" name="nomeArquivo" id="nomeArquivo" class="form-control" maxlength="150" autocomplete="off" required placeholder="Ex.: Contrato assinado">
                </div>
                <div class="form-group">
                    <label for="arquivo">Arquivo*</label>
                    <label class="anexos-dropzone" for="arquivo" id="anexos-dropzone">
                        <i class="fas fa-file-upload"></i>
                        <strong id="arquivo-nome">Clique para selecionar</strong>
                        <span>PDF, imagens ou documentos, até 20 MB</span>
                        <input type="file" name="arquivo" id="arquivo" required accept=".pdf,.png,.jpg,.jpeg,.doc,.docx,.xls,.xlsx,.txt">
                    </label>
                </div>
                <div class="anexos-progress-wrap d-none" id="anexos-progress-wrap"><div class="anexos-progress" id="anexos-progress"></div></div>
                <button type="button" class="btn btn-primary btn-block" id="btn-upload-reserva"><i class="fas fa-upload"></i> Enviar arquivo</button>
            </form>
        </section>

        <section class="anexos-card anexos-lista-card">
            <div class="anexos-lista-head">
                <div><h4>Arquivos vinculados</h4><p>{{ $anexos->count() }} {{ $anexos->count() == 1 ? 'arquivo' : 'arquivos' }} nesta reserva</p></div>
                <span class="anexos-contador">{{ $anexos->count() }}</span>
            </div>
            <div class="anexos-lista">
                @forelse ($anexos as $anexo)
                    @php
                        $arquivo = basename($anexo->anexo);
                        $extensao = strtolower(pathinfo($arquivo, PATHINFO_EXTENSION));
                        $urlArquivo = asset('storage/reservas/anexo/'.rawurlencode($arquivo));
                    @endphp
                    <article class="anexo-item" id="anexo-item-{{ $anexo->id }}">
                        <div class="anexo-icone anexo-{{ $extensao }}"><i class="{{ $extensao === 'pdf' ? 'fas fa-file-pdf' : (in_array($extensao, ['jpg','jpeg','png']) ? 'fas fa-file-image' : 'fas fa-file-alt') }}"></i></div>
                        <div class="anexo-info">
                            <strong>{{ $anexo->titulo }}</strong>
                            <a href="{{ $urlArquivo }}" target="_blank" rel="noopener">{{ $arquivo }}</a>
                            <small>{{ strtoupper($extensao ?: 'ARQUIVO') }}</small>
                        </div>
                        <div class="anexo-acoes">
                            <a href="{{ $urlArquivo }}" target="_blank" rel="noopener" class="btn btn-light btn-sm" title="Visualizar"><i class="fas fa-eye"></i></a>
                            <a href="{{ $urlArquivo }}" download class="btn btn-light btn-sm" title="Baixar"><i class="fas fa-download"></i></a>
                            <button type="button" class="btn btn-outline-danger btn-sm btn-excluir-anexo" data-id="{{ $anexo->id }}" data-nome="{{ $anexo->titulo }}" data-url="{{ route('projetos.destroyAnexoReserva') }}" title="Excluir"><i class="far fa-trash-alt"></i></button>
                        </div>
                    </article>
                @empty
                    <div class="anexos-vazio"><i class="far fa-folder-open"></i><h5>Nenhum anexo cadastrado</h5><p>Use o formulário ao lado para incluir o primeiro documento.</p></div>
                @endforelse
            </div>
        </section>
    </div>
</div>
<script src="{{ asset('js/projeto/anexos-reserva.js?v='.$version_js) }}"></script>
@endsection
