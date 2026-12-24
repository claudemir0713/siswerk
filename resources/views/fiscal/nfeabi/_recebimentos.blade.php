@php
    $informado = fn ($t) => $t->evento && $t->evento->cstat !== 'ENV';
    $faltasConfig = collect($titulos->first()->calculo['faltas'] ?? [])->filter(fn ($f) => str_starts_with($f, 'Configuração:'));
    $soma = fn ($lista) => $lista->sum(fn ($t) => $t->calculo['total']);
    $feitos = $titulos->filter($informado);
    $abertos = $titulos->reject($informado);
    $brl = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.');
@endphp
<div class="nfe-recebimentos">
    @if ($feitos->isNotEmpty())
        <div class="text-right mb-2">
            <a class="btn btn-primary" href="{{ route('nfeabi.recebimentosPdf', ['id' => $nota->id]) }}" target="_blank"><span class="fas fa-file-pdf mr-1"></span> Extrato dos informados (PDF)</a>
        </div>
    @endif
    <div class="nfe-resumo">
        <div><small>Recebido</small><b>{{ $brl($soma($titulos)) }}</b><span>{{ $titulos->count() }} {{ $titulos->count() === 1 ? 'título' : 'títulos' }}</span></div>
        <div class="nfe-resumo-ok"><small>Informado à SEFAZ</small><b>{{ $brl($soma($feitos)) }}</b><span>{{ $feitos->count() }} {{ $feitos->count() === 1 ? 'título' : 'títulos' }}</span></div>
        <div class="nfe-resumo-aberto"><small>A informar</small><b>{{ $brl($soma($abertos)) }}</b><span>{{ $abertos->count() }} {{ $abertos->count() === 1 ? 'título' : 'títulos' }}</span></div>
    </div>

    @if ($faltasConfig->isNotEmpty())
        <div class="alert alert-warning">
            <b>Falta na configuração para informar os pagamentos:</b> {{ $faltasConfig->map(fn ($f) => trim(str_replace('Configuração:', '', $f), ' .'))->implode(', ') }}.
            <a href="{{ route('nfeabi.config') }}" target="_top" class="alert-link ml-1"><span class="fas fa-cog"></span> Abrir configuração</a>
        </div>
    @endif

    <div class="nfe-aviso"><span class="fas fa-info-circle"></span>
        <div>Só aparecem os créditos baixados desta unidade; lançamentos de <b>caixa</b> ficam de fora. Os acréscimos são o que foi recebido além do valor do título.
            Redutores do contrato entram rateados pelo valor de cada parcela. Confira a base e os valores com o contador antes de informar.</div>
    </div>

    @if ($titulos->isEmpty())
        <div class="nfe-vazio"><span class="fas fa-inbox"></span> Nenhum recebimento desta unidade (fora caixa).</div>
    @else
        <div class="table-responsive">
            <table class="table nfe-tabela nfe-tabela-recebimentos">
                <thead><tr>
                    <th>Parcela</th><th>Recebido em</th><th class="text-right">Principal</th><th class="text-right">Acréscimos</th>
                    <th class="text-right">Total</th><th class="text-right">Base</th><th class="text-right">IBS + CBS</th><th>Situação</th><th class="text-right">Ação</th>
                </tr></thead>
                <tbody>
                @foreach ($titulos as $t)
                    @php $c = $t->calculo; $e = $t->evento; @endphp
                    <tr>
                        <td><b>{{ $t->Dpl ?: $t->N }}</b><span class="nfe-sub" title="{{ $t->Obs }}">{{ \Illuminate\Support\Str::limit(trim((string) $t->Obs), 40) ?: 'Venc. '.date('d/m/Y', strtotime($t->DataVenc)) }}</span></td>
                        <td class="text-nowrap">{{ date('d/m/Y', strtotime($t->DataPagto)) }}</td>
                        <td class="text-right text-nowrap">{{ number_format($c['principal'], 2, ',', '.') }}</td>
                        <td class="text-right text-nowrap">{{ number_format($c['acrescimos'], 2, ',', '.') }}</td>
                        <td class="text-right text-nowrap"><b>{{ number_format($c['total'], 2, ',', '.') }}</b></td>
                        <td class="text-right text-nowrap" title="Redutor de ajuste {{ number_format($c['red_ajuste'], 2, ',', '.') }} · redutor social {{ number_format($c['red_social'], 2, ',', '.') }}">{{ number_format($c['bc'], 2, ',', '.') }}</td>
                        <td class="text-right text-nowrap" title="IBS estadual {{ number_format($c['ibs_uf']['valor'], 2, ',', '.') }} · IBS municipal {{ number_format($c['ibs_mun']['valor'], 2, ',', '.') }} · CBS {{ number_format($c['cbs']['valor'], 2, ',', '.') }}">{{ $c['faltas'] ? '—' : number_format($c['imposto'], 2, ',', '.') }}</td>
                        <td>
                            @if ($informado($t))
                                <span class="nfe-situacao nfe-situacao-ok"><span class="fas fa-check"></span> Informado</span>
                                <span class="nfe-sub">{{ $e->protocolo ? 'Prot. '.$e->protocolo : 'Já constava na SEFAZ' }}</span>
                            @elseif ($e)
                                <span class="nfe-situacao nfe-situacao-rascunho" title="O envio não teve resposta"><span class="fas fa-question"></span> Sem resposta</span>
                            @else
                                <span class="nfe-situacao nfe-situacao-erro"><span class="fas fa-clock"></span> A informar</span>
                            @endif
                        </td>
                        <td>
                            <div class="nfe-acoes">
                                @if ($informado($t))
                                    <a class="btn nfe-btn-claro" href="{{ route('nfeabi.eventoPdf', ['evento' => $e->id]) }}" target="_blank" title="Comprovante em PDF" aria-label="Comprovante em PDF"><span class="fas fa-file-pdf"></span></a>
                                    <a class="btn nfe-btn-claro" href="{{ route('nfeabi.eventoXml', ['evento' => $e->id]) }}" title="Baixar XML do evento" aria-label="Baixar XML do evento"><span class="fas fa-download"></span></a>
                                @elseif ($c['faltas'])
                                    <span class="nfe-sub" title="{{ implode(' ', $c['faltas']) }}"><span class="fas fa-exclamation-triangle"></span> Falta dado</span>
                                @else
                                    <button type="button" class="btn btn-success nfeabi-pagamento" data-url="{{ route('nfeabi.pagamento', ['id' => $nota->id, 'titulo' => $t->N]) }}"
                                        data-resumo="Parcela {{ $t->Dpl ?: $t->N }} · recebida em {{ date('d/m/Y', strtotime($t->DataPagto)) }} · total R$ {{ number_format($c['total'], 2, ',', '.') }} · IBS + CBS R$ {{ number_format($c['imposto'], 2, ',', '.') }} · Ambiente de {{ $nota->ambiente == 1 ? 'PRODUÇÃO' : 'homologação (teste)' }}">
                                        <span class="fas fa-paper-plane"></span> {{ $e ? 'Tentar de novo' : 'Informar' }}
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($registrados->isNotEmpty())
        <div class="nfe-secao mt-4">Eventos registrados na SEFAZ <small>o que voltou no XML de cada envio</small></div>
        <div class="table-responsive">
            <table class="table nfe-tabela nfe-tabela-recebimentos">
                <thead><tr><th>Evento</th><th>Seq.</th><th>Parcela / motivo</th><th class="text-right">Valor</th><th>Protocolo</th><th>Registrado em</th><th>Retorno da SEFAZ</th><th class="text-right">Arquivos</th></tr></thead>
                <tbody>
                @foreach ($registrados as $r)
                    <tr>
                        <td class="text-nowrap"><b>{{ ['112310' => 'Pagamento de parcela', '110111' => 'Cancelamento'][$r->tipo] ?? $r->tipo }}</b><span class="nfe-sub">{{ $r->tipo }}</span></td>
                        <td>{{ $r->sequencia }}</td>
                        <td>{{ $r->parcela ?: \Illuminate\Support\Str::limit((string) $r->justificativa, 50) }}@if ($r->tipo === '112310')<span class="nfe-sub">pago em {{ $r->dataPag }}</span>@endif</td>
                        <td class="text-right text-nowrap">{{ $r->valor !== null ? number_format((float) $r->valor, 2, ',', '.') : '—' }}</td>
                        <td class="text-nowrap">{{ $r->protocolo ?: '—' }}</td>
                        <td class="text-nowrap">{{ $r->dhRegistro ?: '—' }}</td>
                        <td>{{ $r->cStat ? $r->cStat.' – '.$r->xMotivo : '—' }}</td>
                        <td>
                            <div class="nfe-acoes">
                                @if ($r->tipo === '112310')
                                    <a class="btn nfe-btn-claro" href="{{ route('nfeabi.eventoPdf', ['evento' => $r->id]) }}" target="_blank" title="Comprovante em PDF" aria-label="Comprovante em PDF"><span class="fas fa-file-pdf"></span></a>
                                @endif
                                <a class="btn nfe-btn-claro" href="{{ route('nfeabi.eventoXml', ['evento' => $r->id]) }}" title="Baixar XML" aria-label="Baixar XML"><span class="fas fa-download"></span></a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
