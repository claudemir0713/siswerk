@php
    $prontas = $linhas->filter(fn ($t) => ! $t->calculo['faltas']);
    $temFalta = fn ($t, $inicio) => collect($t->calculo['faltas'])->contains(fn ($f) => str_starts_with($f, $inicio));
    $faltasConfig = collect($linhas->first()->calculo['faltas'] ?? [])->filter(fn ($f) => str_starts_with($f, 'Configuração:'));
    // um aviso por empreendimento sem regime; qualquer unidade dele serve para gravar
    $semRegime = $linhas->filter(fn ($t) => $temFalta($t, 'Empreendimento '))->unique(fn ($t) => $t->nota->empreendimento);
@endphp
<div data-total="{{ $linhas->count() }}">
    @foreach ($semRegime as $t)
        <div class="nfe-aviso nfe-aviso-falta">
            <span class="fas fa-exclamation-triangle"></span>
            <div class="flex-grow-1"><b>{{ $t->nota->empreendimento }}</b> está sem o regime do IBS/CBS. Sem ele não dá para informar os recebimentos.</div>
            <button type="button" class="btn btn-warning nfeabi-regime" data-url="{{ ($t->nota->contrato_id ? route('nfeabi.contrato.pendencia', ['id' => $t->nota->contrato_id]) : route('nfeabi.pendencia', ['id' => $t->nota->id_reserva])) }}" data-nome="{{ $t->nota->empreendimento }}"><span class="fas fa-pen mr-1"></span> Escolher regime</button>
        </div>
    @endforeach
    @if ($faltasConfig->isNotEmpty())
        <div class="nfe-aviso nfe-aviso-falta">
            <span class="fas fa-exclamation-triangle"></span>
            <div class="flex-grow-1"><b>Falta na configuração:</b> {{ $faltasConfig->map(fn ($f) => trim(str_replace('Configuração:', '', $f), ' .'))->implode(', ') }}.</div>
            <a href="{{ route('nfeabi.config') }}" class="btn btn-warning nfeabi-abrir" data-titulo="Configuração"><span class="fas fa-cog mr-1"></span> Abrir configuração</a>
        </div>
    @endif
    @if ($linhas->isEmpty() && $semNota->isEmpty() && $informados->isEmpty())
        <div class="nfe-vazio"><span class="fas fa-check-circle"></span> {{ $mes ? 'Nenhum recebimento a informar neste mês.' : 'Tudo informado. Nenhum recebimento pendente.' }}</div>
    @else
        <div class="nfe-lote">
            <label class="mb-0"><input type="checkbox" id="nfeabi-todos" {{ $prontas->isEmpty() ? 'disabled' : '' }}> Marcar todos</label>
            <span class="nfe-lote-total">{{ $linhas->count() }} a informar · R$ {{ number_format($linhas->sum(fn ($t) => $t->calculo['total']), 2, ',', '.') }}</span>
            <button type="button" class="btn btn-success" id="nfeabi-informar-lote" disabled><span class="fas fa-paper-plane mr-1"></span> Informar selecionados <b>0</b></button>
        </div>
        <div class="table-responsive nfe-lista-unidades">
            <table class="table nfe-tabela">
                <thead><tr><th style="width:30px"></th><th>Empreendimento / unidade</th><th>Parcela</th><th>Recebido em</th><th class="text-right">Total</th><th class="text-right">IBS + CBS</th><th>Situação</th></tr></thead>
                <tbody>
                @foreach ($linhas as $t)
                    @php $c = $t->calculo; @endphp
                    <tr class="nfeabi-receb-linha" data-nota="com" data-ca="{{ $t->nota->empreendimento }}" data-mes="{{ date('Y-m', strtotime($t->DataPagto)) }}"
                        data-situacao="{{ $c['faltas'] ? 'falta' : ($t->pendente ? 'semresposta' : 'informar') }}" data-total="{{ (float) $c['total'] }}"
                        data-busca="{{ mb_strtolower($t->nota->empreendimento.' unidade '.$t->nota->no_apto.' nota '.$t->nota->serie.'/'.$t->nota->numero.' '.($t->Dpl ?: $t->N).' '.trim((string) $t->Obs)) }}">
                        <td>
                            @unless ($c['faltas'])
                                <input type="checkbox" class="nfeabi-lote-item" data-url="{{ route('nfeabi.pagamento', ['id' => $t->nota->id, 'titulo' => $t->N]) }}"
                                    data-nome="{{ $t->nota->empreendimento }} {{ $t->nota->no_apto }} · {{ $t->Dpl ?: $t->N }}" data-valor="{{ $c['total'] }}">
                            @endunless
                        </td>
                        <td><b>{{ $t->nota->empreendimento }}</b><span class="nfe-sub">Unidade {{ $t->nota->no_apto }} · nota {{ $t->nota->serie }}/{{ $t->nota->numero }}</span></td>
                        <td><b>{{ $t->Dpl ?: $t->N }}</b><span class="nfe-sub" title="{{ $t->Obs }}">{{ \Illuminate\Support\Str::limit(trim((string) $t->Obs), 40) }}</span></td>
                        <td class="text-nowrap">{{ date('d/m/Y', strtotime($t->DataPagto)) }}</td>
                        <td class="text-right text-nowrap"><b>{{ number_format($c['total'], 2, ',', '.') }}</b>
                            @if ($c['acrescimos'] > 0)<span class="nfe-sub">acréscimos {{ number_format($c['acrescimos'], 2, ',', '.') }}</span>@endif</td>
                        <td class="text-right text-nowrap">{{ $c['faltas'] ? '—' : number_format($c['imposto'], 2, ',', '.') }}</td>
                        <td>
                            @if ($c['faltas'])
                                @if ($temFalta($t, 'Empreendimento '))
                                    <button type="button" class="btn btn-sm nfe-btn-corrigir nfeabi-regime" title="{{ implode(' ', $c['faltas']) }}" data-url="{{ ($t->nota->contrato_id ? route('nfeabi.contrato.pendencia', ['id' => $t->nota->contrato_id]) : route('nfeabi.pendencia', ['id' => $t->nota->id_reserva])) }}" data-nome="{{ $t->nota->empreendimento }}"><span class="fas fa-pen"></span> Corrigir</button>
                                @elseif ($temFalta($t, 'Configuração:'))
                                    <a class="btn btn-sm nfe-btn-corrigir nfeabi-abrir" title="{{ implode(' ', $c['faltas']) }}" data-titulo="Configuração" href="{{ route('nfeabi.config') }}"><span class="fas fa-pen"></span> Corrigir</a>
                                @else
                                    <span class="nfe-sub" title="{{ implode(' ', $c['faltas']) }}"><span class="fas fa-exclamation-triangle"></span> Falta dado</span>
                                @endif
                            @elseif ($t->pendente)
                                <span class="nfe-situacao nfe-situacao-rascunho" title="O último envio ficou sem resposta"><span class="fas fa-question"></span> Sem resposta</span>
                            @else
                                <span class="nfe-situacao nfe-situacao-erro"><span class="fas fa-clock"></span> A informar</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                @foreach ($semNota as $t)
                    <tr class="nfeabi-receb-linha nfe-oculta" data-nota="sem" data-ca="{{ $t->empreendimento }}" data-mes="{{ date('Y-m', strtotime($t->DataPagto)) }}"
                        data-situacao="semnota" data-total="{{ (float) $t->ValorPagto }}"
                        data-busca="{{ mb_strtolower($t->empreendimento.' unidade '.$t->no_apto.' '.($t->Dpl ?: $t->N).' '.trim((string) $t->Obs)) }}">
                        <td></td>
                        <td><b>{{ $t->empreendimento }}</b><span class="nfe-sub">Unidade {{ $t->no_apto }} · sem nota</span></td>
                        <td><b>{{ $t->Dpl ?: $t->N }}</b><span class="nfe-sub" title="{{ $t->Obs }}">{{ \Illuminate\Support\Str::limit(trim((string) $t->Obs), 40) }}</span></td>
                        <td class="text-nowrap">{{ date('d/m/Y', strtotime($t->DataPagto)) }}</td>
                        <td class="text-right text-nowrap"><b>{{ number_format($t->ValorPagto, 2, ',', '.') }}</b></td>
                        <td class="text-right">—</td>
                        <td><a class="btn btn-sm nfe-btn-claro text-nowrap nfeabi-abrir" data-titulo="Unidade {{ $t->no_apto }}" href="{{ $t->contrato_id ? route('nfeabi.contrato', ['id' => $t->contrato_id]) : route('nfeabi.unidade', ['id' => $t->id_reserva]) }}"><span class="fas fa-file-invoice"></span> Emitir nota</a></td>
                    </tr>
                @endforeach
                @foreach ($informados as $t)
                    @php $e = $t->evento; @endphp
                    <tr class="nfeabi-receb-linha nfe-oculta" data-nota="informado" data-ca="{{ $t->nota->empreendimento }}" data-mes="{{ date('Y-m', strtotime($t->DataPagto)) }}"
                        data-situacao="informado" data-total="{{ (float) $e->valor }}"
                        data-busca="{{ mb_strtolower($t->nota->empreendimento.' unidade '.$t->nota->no_apto.' nota '.$t->nota->serie.'/'.$t->nota->numero.' '.($t->Dpl ?: $t->N).' '.trim((string) $t->Obs).' '.$e->protocolo) }}">
                        <td></td>
                        <td><b>{{ $t->nota->empreendimento }}</b><span class="nfe-sub">Unidade {{ $t->nota->no_apto }} · nota {{ $t->nota->serie }}/{{ $t->nota->numero }}</span></td>
                        <td><b>{{ $t->Dpl ?: $t->N }}</b><span class="nfe-sub" title="{{ $t->Obs }}">{{ \Illuminate\Support\Str::limit(trim((string) $t->Obs), 40) }}</span></td>
                        <td class="text-nowrap">{{ date('d/m/Y', strtotime($t->DataPagto)) }}</td>
                        <td class="text-right text-nowrap"><b>{{ number_format((float) $e->valor, 2, ',', '.') }}</b></td>
                        <td class="text-right text-nowrap">{{ number_format($t->imposto, 2, ',', '.') }}</td>
                        <td>
                            <div class="nfe-informado">
                                <div>
                                    <span class="nfe-situacao nfe-situacao-ok"><span class="fas fa-check"></span> Informado</span>
                                    <span class="nfe-sub" title="Resposta da SEFAZ: {{ $e->cstat }}">{{ $e->protocolo ? 'Prot. '.$e->protocolo : 'Já constava na SEFAZ' }} · {{ date('d/m/Y H:i', strtotime($e->updated_at)) }}</span>
                                </div>
                                <a class="btn btn-sm nfe-btn-claro" href="{{ route('nfeabi.eventoPdf', ['evento' => $e->id]) }}" target="_blank" title="Comprovante em PDF" aria-label="Comprovante em PDF"><span class="fas fa-file-pdf"></span></a>
                                <a class="btn btn-sm nfe-btn-claro" href="{{ route('nfeabi.eventoXml', ['evento' => $e->id]) }}" title="Baixar o XML do evento com a resposta da SEFAZ" aria-label="Baixar XML"><span class="fas fa-download"></span></a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                    <tr class="nfeabi-receb-nada nfe-oculta"><td colspan="7" class="nfe-vazio"><span class="fas fa-filter"></span> <div class="nfeabi-nada-texto"></div><button type="button" class="btn btn-link nfeabi-todos-meses">Ver todos os meses</button></td></tr>
                </tbody>
            </table>
        </div>
    @endif
</div>
