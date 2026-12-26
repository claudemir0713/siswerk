<div data-total="{{ count($notas) }}">
        @php $rascunhos = collect($notas)->where('situacao', 'RASCUNHO')->count(); @endphp
        @if ($rascunhos)
            <div class="nfe-lote">
                <span class="nfe-lote-resumo">Marque os rascunhos para enviar vários de uma vez.</span>
                <button type="button" class="btn btn-success nfeabi-lote-enviar" disabled><span class="fas fa-paper-plane"></span> Enviar selecionadas</button>
            </div>
        @endif
        <div class="table-responsive">
            <table class="table nfe-tabela">
                <thead><tr>@if ($rascunhos)<th class="nfe-marca"><input type="checkbox" class="nfeabi-marcar-todas" title="Marcar todos os rascunhos" aria-label="Marcar todos os rascunhos"></th>@endif<th>Série / número</th><th>Empreendimento / unidade</th><th>Imóvel</th><th class="text-right">Valor</th><th>Situação</th><th class="text-right nfe-col-acoes">Ações</th></tr></thead>
                <tbody>
                @forelse ($notas as $n)
                    @php
                        $estado = ['AUTORIZADA' => ['ok', 'fa-check'], 'CANCELADA' => ['cancelada', 'fa-ban'], 'RASCUNHO' => ['rascunho', 'fa-pencil-alt']][$n->situacao] ?? ['erro', 'fa-exclamation'];
                    @endphp
                    <tr class="nfe-linha" data-ca="{{ $n->empreendimento }}" data-situacao="{{ $n->situacao }}" data-ambiente="{{ $n->ambiente == 1 ? 1 : 2 }}"
                        data-busca="{{ mb_strtolower($n->serie.'/'.$n->numero.' '.$n->serie.' / '.$n->numero.' '.$n->empreendimento.' unidade '.$n->no_apto.' '.$n->imovel.' '.$n->matricula) }}">
                        @if ($rascunhos)
                            <td class="nfe-marca">
                                @if ($n->situacao === 'RASCUNHO')
                                    <input type="checkbox" class="nfeabi-marcar" aria-label="Marcar a nota {{ $n->serie }} / {{ $n->numero }}"
                                        data-url="{{ route('nfeabi.enviar', ['id' => $n->id]) }}" data-valor="{{ (float) $n->valor }}" data-producao="{{ $n->ambiente == 1 ? 1 : 0 }}"
                                        data-nome="{{ $n->serie }} / {{ $n->numero }} — {{ $n->empreendimento }}, unidade {{ $n->no_apto }}">
                                @endif
                            </td>
                        @endif
                        <td class="text-nowrap"><b>{{ $n->serie }} / {{ $n->numero }}</b></td>
                        <td><b>{{ $n->empreendimento }}</b><span class="nfe-sub">Unidade {{ $n->no_apto }}{{ $n->contrato_id ? ' · contrato '.$n->contrato_numero : '' }}</span></td>
                        <td>{{ $n->imovel }}@if ($n->matricula)<span class="nfe-sub">Matrícula {{ $n->matricula }}</span>@endif</td>
                        <td class="text-right text-nowrap"><b>R$ {{ number_format($n->valor, 2, ',', '.') }}</b></td>
                        <td class="text-nowrap"><span class="nfe-situacao nfe-situacao-{{ $estado[0] }}"><span class="fas {{ $estado[1] }}"></span> {{ ucfirst(strtolower($n->situacao)) }}</span>
                            <span class="nfe-sub nfe-ambiente-nota">{{ $n->ambiente == 1 ? 'Produção' : 'Homologação' }}</span></td>
                        <td class="nfe-col-acoes">
                            {{-- mesma largura em toda linha: ação principal à esquerda, ícones agrupados à direita --}}
                            <div class="nfe-acoes nfe-acoes-notas">
                                <div class="nfe-principal">
                                    @if ($n->situacao === 'RASCUNHO')
                                        <button type="button" class="btn nfe-b nfe-b-enviar nfeabi-enviar" title="Enviar à SEFAZ" data-url="{{ route('nfeabi.enviar', ['id' => $n->id]) }}" data-ambiente="Ambiente de {{ $n->ambiente == 1 ? 'PRODUÇÃO' : 'homologação (teste)' }}"><span class="fas fa-paper-plane"></span> Enviar à SEFAZ</button>
                                    @elseif ($n->situacao === 'AUTORIZADA')
                                        <a class="btn nfe-b nfe-b-suave" href="{{ route('nfeabi.danfe', ['id' => $n->id]) }}" target="_blank"><span class="fas fa-print"></span> DANFE</a>
                                        <button type="button" class="btn nfe-b nfe-b-suave nfeabi-envios" data-url="{{ route('nfeabi.envios', ['id' => $n->id]) }}" data-titulo="Nota {{ $n->serie }}/{{ $n->numero }} · {{ trim($n->empreendimento) }} {{ $n->no_apto }}" title="Envios à SEFAZ vinculados a esta nota"><span class="fas fa-list-alt"></span> Envios <b class="nfe-badge">{{ $n->informados }}</b></button>
                                    @endif
                                </div>
                                <div class="nfe-icones" role="group" aria-label="Ações da nota">
                                    <a class="btn nfeabi-abrir" data-titulo="Unidade {{ $n->no_apto }}{{ $n->contrato_id ? ' · contrato '.$n->contrato_numero : '' }}" href="{{ $n->contrato_id ? route('nfeabi.contrato', ['id' => $n->contrato_id]) : route('nfeabi.unidade', ['id' => $n->id_reserva]) }}" title="Abrir" aria-label="Abrir"><span class="fas fa-pen"></span></a>
                                    <button type="button" class="btn nfeabi-consultar" data-url="{{ route('nfeabi.consultar', ['id' => $n->id]) }}" title="Consultar na SEFAZ" aria-label="Consultar na SEFAZ"><span class="fas fa-sync-alt"></span></button>
                                    <a class="btn" href="{{ route('nfeabi.xml', ['id' => $n->id]) }}" title="Baixar XML" aria-label="Baixar XML"><span class="fas fa-download"></span></a>
                                    @if ($n->situacao === 'AUTORIZADA')
                                        <button type="button" class="btn nfe-perigo nfeabi-cancelar" data-url="{{ route('nfeabi.cancelar', ['id' => $n->id]) }}" data-ambiente="Ambiente de {{ $n->ambiente == 1 ? 'PRODUÇÃO' : 'homologação (teste)' }}" title="Cancelar nota" aria-label="Cancelar nota"><span class="fas fa-ban"></span></button>
                                    @elseif ($n->situacao === 'RASCUNHO')
                                        <button type="button" class="btn nfe-perigo nfeabi-excluir" data-url="{{ route('nfeabi.excluir', ['id' => $n->id]) }}" title="Excluir rascunho" aria-label="Excluir rascunho"><span class="fas fa-trash-alt"></span></button>
                                    @else
                                        <span class="btn nfe-vaga" aria-hidden="true"></span>
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="nfe-vazio"><span class="fas fa-inbox"></span> Nenhuma nota.</td></tr>
                @endforelse
                @if (count($notas))
                    <tr class="nfe-sem-resultado nfe-oculta"><td colspan="{{ $rascunhos ? 7 : 6 }}" class="nfe-vazio"><span class="fas fa-filter"></span> Nenhuma nota com esses filtros.</td></tr>
                @endif
                </tbody>
            </table>
        </div>
</div>
