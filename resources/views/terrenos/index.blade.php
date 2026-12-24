@extends('layouts.model')
@section('content')
    @php
        $brl = function ($v) { return 'R$ ' . number_format((float) $v, 2, ',', '.'); };
        $cores = ['OPORTUNIDADE' => 'blue', 'TRIAGEM' => 'blue', 'DUE_DILIGENCE' => 'blue', 'VIABILIDADE' => 'orange', 'APROVACAO' => 'orange', 'NEGOCIACAO' => 'blue', 'CONTRATO' => 'blue', 'FECHAMENTO' => 'green', 'CONCLUIDA' => 'green'];
        $url = function ($nome) { return route($nome, ['id' => '__ID__']); };
    @endphp
    <link href="{{ asset('css/terrenos/aquisicao-terreno.css') }}?v={{ @filemtime(public_path('css/terrenos/aquisicao-terreno.css')) }}" rel="stylesheet">

    <div class="tz">
        {{-- ================= PAINEL ================= --}}
        <div id="tzPainel" class="{{ $abrirPermissoes ? 'tz-hide' : '' }}">
            <div class="tz-head">
                <div>
                    <h1>Aquisição de Terrenos</h1>
                    <p>Controle da prospecção até a incorporação do terreno ao empreendimento.</p>
                </div>
                <div class="tz-actions">
                    @if ($admin)
                        <a class="tz-btn" href="{{ route('terrenos.permissoes') }}"><i class="fas fa-user-lock"></i> Permissões</a>
                    @endif
                    @if (!empty($permissoes['criar']))
                        <button type="button" class="tz-btn primary" id="tzNova"><i class="fas fa-plus"></i> Nova oportunidade</button>
                        <button type="button" class="tz-btn" id="tzExistente" title="Terreno que a empresa já possui: vincula a um centro de custo existente e regulariza, sem negociação, contrato ou compra"><i class="fas fa-link"></i> Terreno já adquirido</button>
                    @endif
                </div>
            </div>

            <div class="tz-kpis">
                <div class="tz-card tz-kpi"><div class="l">Oportunidades ativas</div><div class="v">{{ $ind['ativas'] }}</div><div class="n">{{ $ind['em_analise'] }} em due diligence</div></div>
                <div class="tz-card tz-kpi"><div class="l">Valor potencial</div><div class="v">{{ $brl($ind['valor']) }}</div><div class="n">Área total de {{ number_format($ind['area'], 0, ',', '.') }} m²</div></div>
                <div class="tz-card tz-kpi"><div class="l">Aguardando decisão</div><div class="v">{{ $ind['aguardando'] }}</div><div class="n warn">{{ $brl($ind['valor_aguardando']) }} em propostas</div></div>
                <div class="tz-card tz-kpi"><div class="l">Documentos pendentes</div><div class="v">{{ $ind['docs_pendentes'] }}</div><div class="n {{ $ind['docs_criticos'] ? 'red' : '' }}">{{ $ind['docs_criticos'] }} pendência(s) crítica(s)</div></div>
            </div>

            <div class="tz-card tz-flow">
                @php $i = 0; $ult = count($etapas) - 1; @endphp
                @foreach ($etapas as $k => $nome)
                    @if ($k !== 'CONCLUIDA')
                        <div class="tz-step">{{ ++$i }}. {{ $nome }}</div>@if ($i < $ult)<span class="tz-arrow">→</span>@endif
                    @endif
                @endforeach
            </div>

            <div class="tz-card">
                <div class="tz-sec"><h3>Pipeline de oportunidades</h3></div>
                <form class="tz-filters" method="get" action="{{ route('terrenos.index') }}">
                    <input class="tz-in" type="text" name="busca" value="{{ request('busca') }}" placeholder="Buscar código, terreno, município ou proprietário">
                    <select class="tz-sel sem-chosen" name="etapa">
                        <option value="">Todas as etapas</option>
                        @foreach ($etapas as $k => $nome)
                            <option value="{{ $k }}" {{ request('etapa') === $k ? 'selected' : '' }}>{{ $nome }}</option>
                        @endforeach
                    </select>
                    <select class="tz-sel sem-chosen" name="status">
                        <option value="">Somente ativas</option>
                        @foreach (config('terreno.status') as $s)
                            <option value="{{ $s }}" {{ request('status') === $s ? 'selected' : '' }}>{{ ucfirst(strtolower($s)) }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="tz-btn primary"><i class="fas fa-search"></i> Filtrar</button>
                </form>
                <div class="tz-tw">
                    <table class="tz-tbl">
                        <thead><tr><th>Oportunidade</th><th>Localização</th><th>Proprietário</th><th>Área</th><th>Valor pedido</th><th>Score</th><th>Etapa</th></tr></thead>
                        <tbody>
                        @forelse ($lista as $o)
                            @php $sc = (int) $o->score; @endphp
                            <tr class="clk" data-id="{{ $o->id }}">
                                <td><b>{{ $o->codigo }}</b>@if (($o->modalidade ?? 'NOVA') === 'EXISTENTE') <span class="tz-badge" style="margin-left:4px">Já adquirido</span>@endif<div class="tz-sub">{{ $o->nome }}</div></td>
                                <td>{{ trim($o->municipio . ($o->uf ? '/' . $o->uf : '')) ?: '—' }}</td>
                                <td>{{ $o->proprietario ?: '—' }}</td>
                                <td class="tz-nw">{{ number_format($o->area_total, 0, ',', '.') }} m²</td>
                                <td class="tz-nw">{{ $brl($o->valor_pedido) }}</td>
                                <td>@if ($o->score !== null)<span class="tz-score {{ $sc >= 75 ? '' : ($sc >= 50 ? 'mid' : 'low') }}">{{ $sc }}</span>@else — @endif</td>
                                <td>
                                    @if ($o->status !== 'ATIVA')
                                        <span class="tz-badge {{ $o->status === 'CONCLUIDA' ? 'green' : 'red' }}">{{ ucfirst(strtolower($o->status)) }}</span>
                                    @else
                                        <span class="tz-badge {{ $cores[$o->etapa] ?? '' }}">{{ $etapas[$o->etapa] ?? (config('terreno.etapas_existente')[$o->etapa] ?? $o->etapa) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="tz-sub" style="text-align:center;padding:26px">Nenhuma oportunidade encontrada.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="tz-body">{{ $lista->links() }}</div>
            </div>
        </div>

        {{-- ================= DETALHE (renderizado pelo JS) ================= --}}
        <div id="tzDetalhe" class="tz-hide"></div>

        {{-- ================= PERMISSOES ================= --}}
        @if ($admin)
            <div id="tzPerm" class="{{ $abrirPermissoes ? '' : 'tz-hide' }}">
                <div class="tz-head">
                    <div><h1>Permissões de Aquisição de Terreno</h1><p>Ações liberadas por usuário, nesta empresa. A alçada limita o valor máximo que o usuário pode aprovar.</p></div>
                    <div class="tz-actions"><a class="tz-btn" href="{{ route('terrenos.index') }}"><i class="fas fa-arrow-left"></i> Voltar ao painel</a></div>
                </div>
                <div class="tz-card"><div class="tz-body" id="tzPermCorpo"><div class="tz-sub">Carregando...</div></div></div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<link rel="stylesheet" href="https://unpkg.com/@geoman-io/leaflet-geoman-free@2.17.0/dist/leaflet-geoman.css">
<script src="https://unpkg.com/@geoman-io/leaflet-geoman-free@2.17.0/dist/leaflet-geoman.min.js"></script>
<script src="https://unpkg.com/@turf/turf@6.5.0/turf.min.js"></script>
<script>
    window.TZ = {
        margemMinima: @json((float) config('terreno.margem_minima')),
        urls: {
            dados: @json($url('terrenos.dados')),
            store: @json(route('terrenos.store')),
            update: @json($url('terrenos.update')),
            destroy: @json($url('terrenos.destroy')),
            proprietario: @json($url('terrenos.proprietario')),
            proprietarioRemover: @json(route('terrenos.proprietario.remover', ['id' => '__ID__', 'pid' => '__SUB__'])),
            cadastros: @json(route('terrenos.cadastros')),
            proprietarioCadastro: @json(route('terrenos.proprietario.cadastro', ['id' => '__ID__', 'pid' => '__SUB__'])),
            avancar: @json($url('terrenos.avancar')),
            retornar: @json($url('terrenos.retornar')),
            encerrar: @json($url('terrenos.encerrar')),
            analiseNova: @json($url('terrenos.analise.nova')),
            analiseSalvar: @json(route('terrenos.analise.salvar', ['id' => '__ID__', 'aid' => '__SUB__'])),
            documentoNovo: @json($url('terrenos.documento.novo')),
            documentoSalvar: @json(route('terrenos.documento.salvar', ['id' => '__ID__', 'doc' => '__SUB__'])),
            documentoAnexar: @json(route('terrenos.documento.anexar', ['id' => '__ID__', 'doc' => '__SUB__'])),
            documento: @json(route('terrenos.documento', ['id' => '__ID__', 'doc' => '__SUB__'])),
            documentoRemover: @json(route('terrenos.documento.remover', ['id' => '__ID__', 'doc' => '__SUB__'])),
            viabilidade: @json($url('terrenos.viabilidade')),
            viabilidadeCongelar: @json(route('terrenos.viabilidade.congelar', ['id' => '__ID__', 'vid' => '__SUB__'])),
            parecer: @json($url('terrenos.parecer')),
            parecerAreaNova: @json(route('terrenos.parecer.area.nova')),
            parecerAreaSalvar: @json(route('terrenos.parecer.area.salvar', ['aid' => '__ID__'])),
            parecerItemNovo: @json($url('terrenos.parecer.item.novo')),
            parecerItemSalvar: @json(route('terrenos.parecer.item.salvar', ['id' => '__ID__', 'iid' => '__SUB__'])),
            parecerItemAnexar: @json(route('terrenos.parecer.item.anexar', ['id' => '__ID__', 'iid' => '__SUB__'])),
            parecerItemArquivo: @json(route('terrenos.parecer.item.arquivo', ['id' => '__ID__', 'iid' => '__SUB__'])),
            parecerItemRemover: @json(route('terrenos.parecer.item.remover', ['id' => '__ID__', 'iid' => '__SUB__'])),
            aprovPreparar: @json($url('terrenos.aprovacao.preparar')),
            aprovDecidir: @json($url('terrenos.aprovacao.decidir')),
            condicao: @json(route('terrenos.condicao', ['id' => '__ID__', 'cid' => '__SUB__'])),
            proposta: @json($url('terrenos.proposta')),
            propostaDecidir: @json(route('terrenos.proposta.decidir', ['id' => '__ID__', 'pid' => '__SUB__'])),
            contrato: @json($url('terrenos.contrato')),
            contratoEnviar: @json($url('terrenos.contrato.enviar')),
            contratoAssinar: @json($url('terrenos.contrato.assinar')),
            pagamento: @json($url('terrenos.pagamento')),
            pagamentoRemover: @json(route('terrenos.pagamento.remover', ['id' => '__ID__', 'pid' => '__SUB__'])),
            cronograma: @json($url('terrenos.cronograma')),
            fechamento: @json($url('terrenos.fechamento')),
            concluir: @json($url('terrenos.concluir')),
            regCentros: @json(route('terrenos.regularizacao.centros')),
            regLegado: @json(route('terrenos.regularizacao.legado', ['ca' => '__ID__'])),
            regVincular: @json(route('terrenos.regularizacao.vincular')),
            regSalvar: @json($url('terrenos.regularizacao.salvar')),
            regConcluir: @json($url('terrenos.regularizacao.concluir')),
            converter: @json($url('terrenos.converter')),
            empreendimentos: @json(route('emp.index')),
            permDados: @json(route('terrenos.permissoes.dados')),
            permSalvar: @json(route('terrenos.permissoes.salvar'))
        },
        etapas: @json($etapas),
        etapasExistente: @json(config('terreno.etapas_existente')),
        docsBloqueadoresReg: @json(config('terreno.regularizacao.documentos_bloqueadores')),
        opcoes: @json($opcoes),
        permissoes: @json($permissoes),
        acoes: @json(config('terreno.acoes')),
        areasParecer: @json(config('terreno.pareceres_areas')),
        origens: @json(config('terreno.origens')),
        prioridades: @json(config('terreno.prioridades')),
        tiposNegocio: @json(config('terreno.tipos_negocio')),
        situacoesAnalise: @json(config('terreno.situacoes_analise')),
        tiposPagamento: @json(config('terreno.tipos_pagamento')),
        validadeDias: @json(config('terreno.validade_aprovacao_dias')),
        hoje: @json(date('Y-m-d')),
        segregacao: @json((bool) config('terreno.segregacao_aprovacao')),
        abrirPermissoes: @json($abrirPermissoes)
    };
</script>
<script src="{{ asset('js/terrenos/aquisicao-terreno.js') }}?v={{ @filemtime(public_path('js/terrenos/aquisicao-terreno.js')) }}"></script>
@endpush
