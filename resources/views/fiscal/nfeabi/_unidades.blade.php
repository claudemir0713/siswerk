@php
    $aguardando = $unidades->where('estado', '!=', 'emitida')->count();
@endphp
<div class="nfe-unidades" data-aguardando="{{ $aguardando }}">
    <div class="nfe-filtros">
        <div class="nfe-busca">
            <span class="fas fa-search"></span>
            <input type="search" id="nfeabi-busca" class="form-control" placeholder="Buscar por unidade ou comprador" autocomplete="off">
        </div>
        <div class="btn-group nfe-abas" role="group">
            <button type="button" class="btn active" data-filtro="aberta">Aguardando nota <b>{{ $aguardando }}</b></button>
            <button type="button" class="btn" data-filtro="emitidas">Emitidas <b>{{ $unidades->where('estado', 'emitida')->count() }}</b></button>
            <button type="button" class="btn" data-filtro="todas">Todas <b>{{ $unidades->count() }}</b></button>
        </div>
    </div>
    <div class="nfe-grade">
        @foreach ($unidades as $u)
            @php
                [$cor, $icone, $rotulo, $botao, $iconeBotao, $classe] = [
                    'pendente' => ['erro', 'fa-clock', 'Sem nota', 'Emitir nota', 'fa-file-invoice', 'btn-primary'],
                    'rascunho' => ['rascunho', 'fa-pencil-alt', 'Rascunho', 'Continuar', 'fa-pencil-alt', 'btn-warning'],
                    'emitida' => ['ok', 'fa-check', 'Emitida', 'Ver nota', 'fa-eye', 'nfe-btn-claro'],
                ][$u->estado];
            @endphp
            <article class="nfe-unidade nfe-unidade-{{ $cor }}" data-estado="{{ $u->estado }}" data-busca="{{ mb_strtolower($u->no_apto.' '.$u->comprador) }}">
                <div class="nfe-unidade-topo">
                    <b title="{{ $u->no_apto }}">{{ $u->no_apto }}</b>
                    <span class="nfe-situacao nfe-situacao-{{ $cor }}"><span class="fas {{ $icone }}"></span> {{ $rotulo }}</span>
                </div>
                <div class="nfe-unidade-nome" title="{{ $u->comprador }}">{{ $u->comprador ?: 'Sem comprador' }}</div>
                <div class="nfe-sub">{{ $u->venda ? 'Vendida em '.$u->venda : 'Sem data de venda' }}{{ $u->imoveis > 1 ? ' · '.$u->imoveis.' imóveis' : '' }}</div>
                <div class="nfe-unidade-botoes">
                    <a class="btn {{ $classe }} nfe-unidade-acao nfeabi-abrir" data-titulo="Unidade {{ $u->no_apto }}" href="{{ route('nfeabi.unidade', ['id' => $u->Id]) }}"><span class="fas {{ $iconeBotao }}"></span> {{ $botao }}</a>
                @if ($u->estado === 'emitida')
                    <a class="btn btn-success nfeabi-abrir" data-titulo="Unidade {{ $u->no_apto }} · Recebimentos" href="{{ route('nfeabi.unidade', ['id' => $u->Id, 'aba' => 'recebimentos']) }}"><span class="fas fa-hand-holding-usd"></span> Recebimentos</a>
                @endif
                @foreach ($u->prontas as $n)
                    <button type="button" class="btn btn-success nfe-unidade-enviar nfeabi-enviar" title="Enviar à SEFAZ" data-url="{{ route('nfeabi.enviar', ['id' => $n->id]) }}"
                        data-ambiente="Unidade {{ $u->no_apto }} · nota {{ $n->serie }}/{{ $n->numero }} · R$ {{ number_format($n->valor, 2, ',', '.') }} · Ambiente de {{ $n->ambiente == 1 ? 'PRODUÇÃO' : 'homologação (teste)' }}">
                        <span class="fas fa-paper-plane"></span> Enviar{{ $u->prontas->count() > 1 ? ' (nº '.$n->numero.')' : '' }}
                    </button>
                @endforeach
                </div>
                @if ($u->faltas)
                    <div class="nfe-unidade-falta" title="{{ implode(' ', array_unique($u->faltas)) }}"><span class="fas fa-exclamation-triangle"></span> Falta dado para enviar</div>
                @endif
            </article>
        @endforeach
    </div>
    <div class="nfe-vazio nfeabi-nada" style="display:none"><span class="fas fa-check-circle"></span> Nada para mostrar com este filtro.</div>
</div>
