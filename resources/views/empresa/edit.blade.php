@extends('layouts.model')
@push('styles')<link href="{{ asset('css/empresa.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">@endpush
@section('content')
<div class="emp-page">
    <div class="emp-page-header">
        <div>
            <div class="emp-eyebrow">Cadastros</div>
            <h1 class="emp-title">Dados da empresa</h1>
            <p class="emp-subtitle">Usados nos documentos em PDF (contratos), autorizações e relatórios.</p>
        </div>
    </div>

    <form action="{{ route('empresa.update') }}" id="cadastro-empresa" method="post" enctype="multipart/form-data" data-voltar="{{ route('empresa.edit') }}">
        @csrf
        @method('PATCH')
        <div class="emp-card">
            <div class="emp-card-header">
                <div class="emp-card-icon"><i class="fas fa-building"></i></div>
                <div>
                    <h2 class="emp-card-title">Identificação</h2>
                    <div class="emp-card-desc">Campos marcados com <span class="emp-required">*</span> são obrigatórios</div>
                </div>
            </div>
            <div class="emp-card-body">
                <div class="emp-grid">
                    <div class="emp-field emp-col-6">
                        <label for="razao">Razão social <span class="emp-required">*</span></label>
                        <input class="form-control" type="text" name="razao" id="razao" maxlength="255" value="{{ $empresa->razao }}" autofocus>
                    </div>
                    <div class="emp-field emp-col-6">
                        <label for="fantasia">Nome fantasia</label>
                        <input class="form-control" type="text" name="fantasia" id="fantasia" maxlength="255" value="{{ $empresa->fantasia }}">
                    </div>

                    <div class="emp-field emp-col-3">
                        <label for="cnpj">CNPJ</label>
                        <input class="form-control" type="text" name="cnpj" id="cnpj" maxlength="20" value="{{ $empresa->cnpj }}">
                    </div>
                    <div class="emp-field emp-col-3">
                        <label for="insc_est">Inscrição estadual</label>
                        <input class="form-control" type="text" name="insc_est" id="insc_est" maxlength="20" value="{{ $empresa->insc_est }}">
                    </div>
                    <div class="emp-field emp-col-3">
                        <label for="telefone">Telefone</label>
                        <input class="form-control" type="text" name="telefone" id="telefone" maxlength="100" value="{{ $empresa->telefone }}">
                    </div>
                    <div class="emp-field emp-col-3">
                        <label for="email">E-mail</label>
                        <input class="form-control" type="text" name="email" id="email" maxlength="255" value="{{ $empresa->email }}">
                    </div>

                    <div class="emp-field emp-col-2">
                        <label for="cep">CEP</label>
                        <input class="form-control" type="text" name="cep" id="cep" maxlength="15" value="{{ $empresa->cep }}">
                    </div>
                    <div class="emp-field emp-col-5">
                        <label for="endereco">Endereço</label>
                        <input class="form-control" type="text" name="endereco" id="endereco" maxlength="255" value="{{ str_replace(["\r", "\n"], ' ', (string) $empresa->endereco) }}">
                    </div>
                    <div class="emp-field emp-col-2">
                        <label for="numero">Número</label>
                        <input class="form-control" type="text" name="numero" id="numero" maxlength="20" value="{{ $empresa->numero }}">
                    </div>
                    <div class="emp-field emp-col-4">
                        <label for="complemento">Complemento</label>
                        <input class="form-control" type="text" name="complemento" id="complemento" maxlength="60" value="{{ $empresa->complemento }}">
                    </div>
                    <div class="emp-field emp-col-3">
                        <label for="cod_municipio_ibge">Código IBGE do município</label>
                        <input class="form-control" type="text" name="cod_municipio_ibge" id="cod_municipio_ibge" maxlength="7" value="{{ $empresa->cod_municipio_ibge }}">
                    </div>
                    <div class="emp-field emp-col-3">
                        <label for="bairro">Bairro</label>
                        <input class="form-control" type="text" name="bairro" id="bairro" maxlength="50" value="{{ $empresa->bairro }}">
                    </div>
                    <div class="emp-field emp-col-2">
                        <label for="pais">País</label>
                        <input class="form-control" type="text" name="pais" id="pais" maxlength="50" value="{{ $empresa->pais }}">
                    </div>

                    <div class="emp-field emp-col-5">
                        <label for="cidade">Cidade</label>
                        <input class="form-control" type="text" name="cidade" id="cidade" maxlength="100" value="{{ $empresa->cidade }}">
                    </div>
                    <div class="emp-field emp-col-2">
                        <label for="uf">UF</label>
                        <input class="form-control text-uppercase" type="text" name="uf" id="uf" maxlength="2" value="{{ $empresa->uf }}">
                    </div>
                </div>
            </div>

            <div class="emp-card-header emp-card-header-sep">
                <div class="emp-card-icon"><i class="fas fa-file-signature"></i></div>
                <div>
                    <h2 class="emp-card-title">Documentos</h2>
                    <div class="emp-card-desc">Representante nas assinaturas e logo do cabeçalho dos PDFs</div>
                </div>
            </div>
            <div class="emp-card-body">
                <div class="emp-grid">
                    <div class="emp-field emp-col-6">
                        <label for="representante_legal">Representante legal</label>
                        <input class="form-control" type="text" name="representante_legal" id="representante_legal" maxlength="255" value="{{ $empresa->representante_legal }}">
                        <small class="emp-help">Aparece nas tags #empresa_representante_legal# e #vendedora_assinatura#.</small>
                    </div>
                    @if(\Illuminate\Support\Facades\Schema::connection($empresa->getConnectionName())->hasColumn('empresa', 'cbs_aliquota'))
                    <div class="emp-field emp-col-3">
                        <label for="cbs_aliquota">Alíquota da CBS (%)</label>
                        <input class="form-control" type="text" inputmode="decimal" name="cbs_aliquota" id="cbs_aliquota" maxlength="7" value="{{ rtrim(rtrim(number_format((float) ($empresa->cbs_aliquota ?? 8.8), 3, ',', ''), '0'), ',') }}">
                        <small class="emp-help">Usada na tela de cotação de compras.</small>
                    </div>
                    <div class="emp-field emp-col-3">
                        <label for="cbs_credita">A empresa se credita da CBS?</label>
                        <select class="form-control" name="cbs_credita" id="cbs_credita">
                            <option value="1" {{ ($empresa->cbs_credita ?? 1) ? 'selected' : '' }}>Sim, aproveita o crédito</option>
                            <option value="0" {{ ($empresa->cbs_credita ?? 1) ? '' : 'selected' }}>Não, a CBS é custo</option>
                        </select>
                        <small class="emp-help">Sim: o custo na cotação sai sem a CBS.</small>
                    </div>
                    @endif
                    <div class="emp-field emp-col-6">
                        <label for="logo">Logo (PNG ou JPG, até 2 MB)</label>
                        <input class="form-control emp-file" type="file" name="logo" id="logo" accept=".png,.jpg,.jpeg">
                        @if ($logoOk)
                            <div class="emp-logo-atual">
                                <img src="{{ route('empresa.logo') }}?v={{ time() }}" alt="Logo atual">
                                <label class="emp-check"><input type="checkbox" name="remover_logo" value="1"> Remover logo</label>
                            </div>
                        @elseif ($empresa->logo)
                            <small class="emp-help emp-help-erro">Arquivo da logo não encontrado. Envie uma nova.</small>
                        @endif
                    </div>
                </div>
            </div>

            <div class="emp-card-footer">
                <button type="submit" class="emp-btn emp-btn-primary"><i class="fas fa-save"></i> Salvar</button>
            </div>
        </div>
    </form>
</div>
@endsection
@push('scripts')<script src="{{ asset('js/projeto/empresa.js?v='.env('VERSAO_JS', time())) }}"></script>@endpush
