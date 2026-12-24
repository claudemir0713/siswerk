@php $r = fn ($v) => 'R$ '.number_format((float) $v, 2, ',', '.'); @endphp
<div class="nfe-envios-cab">
    <div>
        <div class="nfe-sub">Chave {{ trim(chunk_split($nota->chave, 4, ' ')) }}</div>
        <div class="nfe-sub">Autorização da nota: protocolo {{ $nota->protocolo ?: '—' }}</div>
    </div>
    @if ($registrados->where('tipo', '112310')->isNotEmpty())
        <a class="btn btn-primary nfe-envios-todos" href="{{ route('nfeabi.recebimentosPdf', ['id' => $nota->id]) }}" data-url="{{ route('nfeabi.recebimentosPdf', ['id' => $nota->id]) }}" target="_blank"><span class="fas fa-print mr-1"></span> <span class="nfe-envios-todos-texto">Imprimir todos</span></a>
    @endif
</div>
@if ($registrados->isEmpty())
    <div class="nfe-vazio"><span class="fas fa-inbox"></span> Nenhum envio vinculado a esta nota ainda.<br><small>Os recebimentos são informados no bloco "Recebimentos a informar".</small></div>
@else
    <div class="nfe-envios-filtros">
        <div class="nfe-busca">
            <span class="fas fa-search"></span>
            <input type="search" class="form-control nfe-f-envio" data-f="busca" placeholder="Buscar por parcela, observação, protocolo ou valor" aria-label="Buscar nos envios" autocomplete="off">
        </div>
        <label class="nfe-envios-mes">Pago em <input type="month" class="form-control nfe-f-envio" data-f="mes"></label>
        @if ($registrados->pluck('tipo')->unique()->count() > 1)
            <select class="form-control nfe-f-envio sem-chosen" data-f="tipo" aria-label="Tipo de envio">
                <option value="">Todos os envios</option>
                <option value="112310">Pagamentos de parcela</option>
                <option value="110111">Cancelamento</option>
            </select>
        @endif
        <button type="button" class="btn nfe-btn-claro nfe-envios-limpar" style="display:none"><span class="fas fa-times mr-1"></span> Limpar</button>
        <span class="nfe-envios-conta"></span>
    </div>
    <div class="table-responsive">
        <table class="table nfe-tabela">
            <thead><tr>
                <th>Envio</th><th>Parcela</th><th>Pago em</th><th class="text-right">Valor</th><th class="text-right">IBS + CBS</th>
                <th>Protocolo</th><th>Registrado em</th><th>Retorno da SEFAZ</th><th class="text-right">Imprimir</th>
            </tr></thead>
            <tbody>
            @foreach ($registrados as $e)
                @php
                    $pag = $e->tipo === '112310';
                    $impostos = $pag ? $e->ibsUf['valor'] + $e->ibsMun['valor'] + $e->cbs['valor'] : 0;
                    $busca = mb_strtolower(implode(' ', [$e->parcela, $e->obs, $e->justificativa, $e->protocolo, $pag ? $e->dataPag : '', $pag ? number_format((float) $e->total, 2, ',', '.') : '', $pag ? number_format((float) $e->total, 2, ',', '') : '']));
                @endphp
                <tr class="nfe-envio" data-id="{{ $e->id }}" data-tipo="{{ $e->tipo }}" data-busca="{{ $busca }}" data-mes="{{ $pag && strlen((string) $e->dataPag) >= 10 ? substr($e->dataPag, 6, 4).'-'.substr($e->dataPag, 3, 2) : '' }}"
                    data-total="{{ $pag ? (float) $e->total : 0 }}" data-imposto="{{ $impostos }}">
                    <td class="text-nowrap"><b>{{ $pag ? 'Pagamento de parcela' : ($e->tipo === '110111' ? 'Cancelamento' : $e->tipo) }}</b><span class="nfe-sub">evento {{ $e->tipo }} · seq. {{ $e->sequencia }}</span></td>
                    <td>@if ($pag)<b>{{ $e->parcela }}</b><span class="nfe-sub" title="{{ $e->obs }}">{{ \Illuminate\Support\Str::limit($e->obs, 30) }}</span>@else<span class="nfe-sub" title="{{ $e->justificativa }}">{{ \Illuminate\Support\Str::limit((string) $e->justificativa, 40) }}</span>@endif</td>
                    <td class="text-nowrap">{{ $pag ? $e->dataPag : '—' }}</td>
                    <td class="text-right text-nowrap">{{ $pag ? $r($e->total) : '—' }}</td>
                    <td class="text-right text-nowrap">{{ $pag ? $r($e->ibsUf['valor'] + $e->ibsMun['valor'] + $e->cbs['valor']) : '—' }}</td>
                    <td class="text-nowrap">{{ $e->protocolo ?: '—' }}</td>
                    <td class="text-nowrap">{{ $e->dhRegistro ?: '—' }}</td>
                    <td><span class="nfe-situacao nfe-situacao-ok"><span class="fas fa-check"></span> {{ $e->cStat ?: '—' }}</span><span class="nfe-sub">{{ $e->xMotivo }}</span></td>
                    <td>
                        <div class="nfe-acoes">
                            @if ($pag)
                                <a class="btn btn-primary" href="{{ route('nfeabi.eventoPdf', ['evento' => $e->id]) }}" target="_blank" title="Imprimir o comprovante"><span class="fas fa-print"></span> Imprimir</a>
                            @endif
                            <a class="btn nfe-btn-claro" href="{{ route('nfeabi.eventoXml', ['evento' => $e->id]) }}" title="Baixar o XML com o retorno da SEFAZ" aria-label="Baixar XML"><span class="fas fa-download"></span></a>
                        </div>
                    </td>
                </tr>
            @endforeach
                <tr class="nfe-envios-nada" style="display:none"><td colspan="9" class="nfe-vazio"><span class="fas fa-filter"></span> Nenhum envio com esses filtros.</td></tr>
            </tbody>
            @if ($registrados->where('tipo', '112310')->count() > 1)
                <tfoot><tr>
                    <td colspan="3"><b>Total informado</b></td>
                    <td class="text-right text-nowrap"><b class="nfe-envios-soma">{{ $r($registrados->where('tipo', '112310')->sum('total')) }}</b></td>
                    <td class="text-right text-nowrap"><b class="nfe-envios-imposto">{{ $r($registrados->where('tipo', '112310')->sum(fn ($e) => $e->ibsUf['valor'] + $e->ibsMun['valor'] + $e->cbs['valor'])) }}</b></td>
                    <td colspan="4"></td>
                </tr></tfoot>
            @endif
        </table>
    </div>
@endif
