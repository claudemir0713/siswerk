@extends('layouts.model')
@push('styles')<link href="{{ asset('css/nova_base.css?v='.env('VERSAO_CSS', time())) }}" rel="stylesheet">@endpush
@section('content')
<div class="nb-page" id="nova-base"
     data-validar="{{ route('baseNova.validar') }}"
     data-preparar="{{ route('baseNova.preparar') }}"
     data-executar="{{ route('baseNova.executar') }}"
     data-andamento="{{ route('baseNova.andamento') }}"
     data-etapas='@json($etapas, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)'>

    <div class="nb-headrow">
        <div><div class="nb-eyebrow">Cadastros</div><h1 class="nb-title">Criar nova base</h1><p class="nb-subtitle">Gera um banco MySQL novo copiando somente a estrutura de uma base modelo.</p></div>
    </div>

    <div class="nb-aviso"><i class="fas fa-shield-alt"></i><div><b>As bases existentes não são alteradas</b><small>A base modelo é aberta só para leitura. Antes de criar, o sistema faz backup completo do modelo e do banco de acesso. Nenhum banco existente é sobrescrito.</small></div></div>

    <ol class="nb-steps" id="nb-steps">
        <li class="active" data-step="1"><span>1</span> Identificação</li>
        <li data-step="2"><span>2</span> Conteúdo inicial</li>
        <li data-step="3"><span>3</span> Usuários</li>
        <li data-step="4"><span>4</span> Revisão e execução</li>
    </ol>

    <div class="nb-erros" id="nb-erros" style="display:none"></div>

    {{-- Etapa 1 --}}
    <section class="nb-panel active" data-step="1">
        <div class="nb-box">
            <div class="nb-grid">
                <div class="nb-field nb-w6"><label for="nb-nome">Nome de exibição</label><input type="text" id="nb-nome" maxlength="120" autocomplete="off" placeholder="Ex.: Schmitt Incorporações"></div>
                <div class="nb-field nb-w2"><label for="nb-codigo">Código curto</label><input type="text" id="nb-codigo" maxlength="20" autocomplete="off" placeholder="ex.: sinc"></div>
                <div class="nb-field nb-w4"><label for="nb-banco">Nome técnico do banco</label><input type="text" id="nb-banco" maxlength="48" autocomplete="off" placeholder="ex.: schmitt_sinc"><small>Somente minúsculas, números e sublinhado.</small></div>
                <div class="nb-field nb-w6">
                    <label for="nb-modelo">Base modelo (somente leitura)</label>
                    <select id="nb-modelo">
                        <option value="">Selecione…</option>
                        @foreach ($modelos as $m)<option value="{{ $m['base'] }}">{{ $m['nome'] }} ({{ $m['base'] }}) — {{ $m['tabelas'] }} tabelas, {{ $m['charset'] }}</option>@endforeach
                    </select>
                </div>
            </div>
        </div>
    </section>

    {{-- Etapa 2 --}}
    <section class="nb-panel" data-step="2">
        <div class="nb-box">
            <label class="nb-check is-fixo"><input type="checkbox" checked disabled> <b>Copiar a estrutura completa</b> <small>tabelas, índices, chaves, views, triggers, routines e events — sem dados.</small></label>
            <label class="nb-check is-fixo"><input type="checkbox" checked disabled> <b>Copiar os dados-padrão essenciais</b> <small>lista fechada e auditável:</small></label>
            <ul class="nb-tabelas">@foreach ($classificacao['dados_padrao'] as $t => $motivo)<li><code>{{ $t }}</code> {{ $motivo }}</li>@endforeach</ul>
            <label class="nb-check is-fixo"><input type="checkbox" checked disabled> <b>Validar estrutura e migrations</b> <small>compara origem e destino; nenhuma migration é executada.</small></label>
            <hr>
            <label class="nb-check"><input type="checkbox" id="nb-basicos"> <b>Copiar também cadastros básicos autorizados</b> <small>opcional; desmarcado por padrão:</small></label>
            <ul class="nb-tabelas">@foreach ($classificacao['cadastros_basicos'] as $t => $motivo)<li><code>{{ $t }}</code> {{ $motivo }}</li>@endforeach</ul>
            <div class="nb-nota"><i class="fas fa-ban"></i> Nunca são copiados: clientes, fornecedores, financeiro, notas, pedidos, solicitações, reservas, permutas, tokens, logs, auditorias, empresa, parâmetros, séries e credenciais.</div>
        </div>
    </section>

    {{-- Etapa 3 --}}
    <section class="nb-panel" data-step="3">
        <div class="nb-box">
            <div class="nb-userbar">
                <input type="search" id="nb-busca-user" placeholder="Pesquisar usuário" autocomplete="off">
                <label class="nb-check"><input type="checkbox" id="nb-todos-user"> Selecionar todos</label>
                <span class="nb-count" id="nb-user-count">0 selecionados</span>
            </div>
            <div class="nb-users" id="nb-users">
                @foreach ($usuarios as $u)
                <label class="nb-user {{ $u['ativo'] === 'S' ? '' : 'is-inativo' }}" data-texto="{{ mb_strtolower($u['name'].' '.$u['email']) }}">
                    <input type="checkbox" class="nb-user-check" value="{{ $u['id'] }}" data-nome="{{ $u['name'] }}"> <b>{{ $u['name'] }}</b> <small>{{ $u['email'] }}{{ $u['ativo'] === 'S' ? '' : ' — inativo' }}</small>
                </label>
                @endforeach
            </div>
            <div class="nb-nota"><i class="fas fa-link"></i> Menus e permissões são únicos por usuário. A seleção abaixo apenas permite que o usuário acesse a nova base. As liberações de menu existentes não serão alteradas.</div>
        </div>
    </section>

    {{-- Etapa 4 --}}
    <section class="nb-panel" data-step="4">
        <div class="nb-box" id="nb-revisao"></div>
        <div class="nb-box nb-confirmar" id="nb-confirmar">
            <label class="nb-check"><input type="checkbox" id="nb-ciente"> Revisei as escolhas e entendo que será criado um novo banco, com backup prévio.</label>
            <div class="nb-field"><label for="nb-confirma-texto">Para confirmar, digite o nome técnico do novo banco: <b id="nb-confirma-alvo"></b></label><input type="text" id="nb-confirma-texto" autocomplete="off"></div>
        </div>
        <div class="nb-box" id="nb-andamento" style="display:none">
            <h6 class="nb-sub">Andamento</h6>
            <ul class="nb-progresso" id="nb-progresso"></ul>
        </div>
        <div class="nb-box" id="nb-relatorio" style="display:none"></div>
    </section>

    <div class="nb-acoes">
        <button type="button" class="nb-btn nb-btn-limpar" id="nb-voltar" style="display:none"><i class="fas fa-arrow-left"></i> Voltar</button>
        <button type="button" class="nb-btn nb-btn-run" id="nb-avancar">Avançar <i class="fas fa-arrow-right"></i></button>
        <button type="button" class="nb-btn nb-btn-perigo" id="nb-executar" style="display:none" disabled><i class="fas fa-database"></i> Criar base</button>
        <button type="button" class="nb-btn nb-btn-run" id="nb-reiniciar" style="display:none"><i class="fas fa-redo"></i> Nova criação</button>
    </div>
</div>
@endsection
@push('scripts')<script src="{{ asset('js/projeto/nova_base.js?v='.env('VERSAO_JS', time())) }}"></script>@endpush
