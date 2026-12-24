@extends('layouts.model')
@section('content')
<form id="form-analise" onsubmit="return false;" action="{{ route('solicitacaoCompra.gerarPedidos', ['id'=>$solicitacao->id]) }}" method="POST" class="fonte-10">@csrf
<div class="row align-items-center">
<div class="col-md-4"><h3><i class="fas fa-clipboard-check"></i> Analise da Solicitacao {{ $solicitacao->nr_solicitacao }}</h3></div>
<div class="col-md-2"><a href="{{ route('solicitacaoCompra.relatorio', ['id'=>$solicitacao->id]) }}" target="_blank" class="btn btn-outline-secondary btn-sm btn-block"><i class="fas fa-print"></i> Imprimir</a></div>
<div class="col-md-2"><a href="{{ \App\Support\RetornoListagem::url(request('return_url'), route('solicitacaoCompra.index')) }}" class="btn btn-secondary btn-sm btn-block"><i class="fas fa-arrow-left"></i> Voltar</a></div>
<div class="col-md-2">@if(!in_array($solicitacao->status,['PEDIDO GERADO','NOTA GERADA','CANCELADO']))<button type="submit" id="btn-gerar-pedidos" class="btn btn-success btn-sm btn-block"><i class="fas fa-shopping-cart"></i> Gerar Pedidos</button>@else<button type="button" class="btn btn-success btn-sm btn-block" disabled><i class="fas fa-check"></i> Concluida</button>@endif</div>
<div class="col-md-2">@if($pedidosGerados->count()>0 && !in_array($solicitacao->status,['NOTA GERADA','CANCELADO']))<button type="button" class="btn btn-info btn-sm btn-block receber-nota-solicitacao" data-pedidos='@json($pedidosGerados->pluck("id")->values())' data-fornecedores="{{ $pedidosGerados->pluck('fornecedor_id')->unique()->count() }}" data-contas="{{ $pedidosGerados->pluck('id_conta')->unique()->count() }}"><i class="fas fa-file-invoice-dollar"></i> Receber Nota + Financeiro</button>@else<button type="button" class="btn btn-info btn-sm btn-block" disabled title="Gere o pedido antes de registrar a entrada da nota."><i class="fas fa-file-invoice-dollar"></i> Receber Nota + Financeiro</button>@endif</div>
</div><hr>

<div class="row"><div class="col-md-7"><div class="card card-body resumo-card"><div class="row"><div class="col-md-4"><strong>Status:</strong><br><span class="badge badge-info">{{ $solicitacao->status }}</span></div><div class="col-md-4"><strong>Centro de Custo:</strong><br>{{ $solicitacao->id_centro_custo }} - {{ $solicitacao->centro_custo_nome }}</div><div class="col-md-4"><strong>Conta:</strong><br>@if($solicitacao->id_conta){{ $solicitacao->id_conta }} - {{ $solicitacao->conta_nome }}@else<span class="text-warning">A definir na compra</span>@endif</div></div><br><div class="row"><div class="col-md-4"><strong>Data:</strong><br>{{ date('d/m/Y',strtotime($solicitacao->data_solicitacao)) }}</div><div class="col-md-4"><strong>Necessidade:</strong><br>{{ date('d/m/Y',strtotime($solicitacao->data_necessidade)) }}</div><div class="col-md-4"><strong>Observacao:</strong><br>{!! $solicitacao->obs ? nl2br(e($solicitacao->obs)) : 'Sem observacao' !!}</div></div><hr class="my-2"><strong>Dados gerais do pedido</strong><div class="row mt-2"><div class="col-md-4">Entrega geral:<input type="date" id="entrega_geral" name="entrega_geral" class="form-control fonte-10" value="{{ substr((string) $solicitacao->data_necessidade, 0, 10) }}"></div><div class="col-md-4">Frete total (R$):<input type="text" id="frete_total" name="frete_total" class="form-control fonte-10 text-right" value="{{ number_format((float) ($freteGerado ?? 0), 2, ',', '.') }}" inputmode="decimal" autocomplete="off"></div><div class="col-md-4">Desconto total (R$):<input type="text" id="desconto_total" class="form-control fonte-10 text-right" value="0,00" inputmode="decimal" autocomplete="off" title="Informe o desconto total: o sistema distribui nos itens selecionados, proporcionalmente ao valor de cada um"></div></div></div></div>
<div class="col-md-5"><div class="card card-body resumo-card"><div class="row text-center"><div class="col-md-4"><span class="resumo-numero">{{ $itens->count() }}</span><br>Itens</div><div class="col-md-4"><span class="resumo-numero">{{ $itens->where('quantidade_saldo','>',0)->count() }}</span><br>Pendentes</div><div class="col-md-4"><span class="resumo-numero">{{ $pedidosGerados->count() }}</span><br>Pedidos</div></div><div class="form-group mt-3">Fornecedor padrao:<select name="fornecedor_padrao_id" id="fornecedor_padrao_id" class="form-control fonte-10"><option value="">Selecione</option>@foreach($fornecedores as $fornecedor)<option value="{{ $fornecedor->Cod }}" {{ (string) ($fornecedorPadraoGerado ?? '') === (string) $fornecedor->Cod ? 'selected' : '' }}>{{ $fornecedor->Cod }} - {{ $fornecedor->Razao }}</option>@endforeach</select><small class="text-muted">Usado quando o item estiver sem fornecedor especifico.@if(($fornecedoresGerados ?? collect())->count() > 1) Pedidos gerados com {{ $fornecedoresGerados->count() }} fornecedores (veja a coluna Fornecedor).@endif</small></div><div class="form-group">Conta padrao:<select name="conta_padrao_id" id="conta_padrao_id" class="form-control fonte-10"><option value="">Selecione</option>@foreach($contas as $conta)<option value="{{ $conta->Cod }}" {{ (string)($solicitacao->id_conta ?: ($contaPadraoGerada ?: $contaSugerida))===(string)$conta->Cod?'selected':'' }}>{{ $conta->Cod }} - {{ $conta->Conta }}</option>@endforeach</select><input type="hidden" name="conta_padrao_manual" id="conta_padrao_manual" value="0"><small class="text-muted">Opcional: em branco, cada item usa a conta do subgrupo do produto. Preenchida, vale para todos os itens.</small></div><div class="form-group mb-0">Cond. Pagamento:<input type="text" name="cond_pgto" class="form-control fonte-10" placeholder="Ex: 30/60/90"></div></div></div></div><br>
<div class="card"><div class="card-header"><strong>Definicao da Compra</strong></div><div class="card-body"><div class="table-responsive area-analise"><table class="table table-bordered table-striped fonte-10"><thead><tr><th class="text-center col-sel"><input type="checkbox" id="selecionar-todos"></th><th class="col-item">Item</th><th class="col-desc">Descricao</th><th class="col-und">Und</th><th class="col-num">Solicitada</th><th class="col-num">Atendida</th><th class="col-num">Saldo</th><th class="col-qtd">Qtd Compra</th><th class="col-valor">Valor Unit.</th><th class="col-desconto">Desconto</th><th class="col-entrega">Entrega</th>@if($itensPedido->isNotEmpty())<th class="col-entrega-inf text-center">Entrega informada</th>@endif<th class="col-liquido text-right">Total liquido</th><th class="col-fornecedor">Fornecedor</th><th class="col-anexo text-center">Anexo</th></tr></thead><tbody>
@foreach($itens as $index=>$item)@php($ip = isset($itensPedido[$item->id]) ? $itensPedido[$item->id] : collect())<tr class="linha-item {{ $item->quantidade_saldo <= 0 ? 'item-atendido' : '' }}"><td class="text-center">@if($item->quantidade_saldo>0)<input type="checkbox" name="itens[{{ $item->id }}][selecionado]" value="1" class="selecionar-item">@else @php($ipn = $ip->where('quantidade_saldo','>',0)->first()) @if($ipn && !in_array($solicitacao->status,['NOTA GERADA','CANCELADO']))<input type="checkbox" class="sel-nota" data-pi="{{ $ipn->id }}" data-pedido="{{ $ipn->pedido_id }}" data-saldo="{{ (float)$ipn->quantidade_saldo }}" title="Marcar para receber a nota">@else<i class="fas fa-check-circle text-success"></i>@endif @endif</td><td class="text-center">{{ $index+1 }}</td><td class="celula-produto" data-item="{{ $item->id }}"><strong class="item-descricao">{{ $item->descricao }}</strong><br><span class="item-codigo">@if($item->produto_id)<span class="badge badge-success">Cod. {{ $item->produto_id }}</span>@else<span class="badge badge-warning">Sem codigo</span>@endif</span>@if($item->quantidade_saldo>0)@if(isset($contaDoItem[$item->id]))<span class="badge badge-light item-conta" title="Conta pelo subgrupo/grupo do produto. Cadastre em Compras > Conta por grupo.">Conta {{ $contaDoItem[$item->id]['cod'] }} - {{ \Illuminate\Support\Str::limit($contaDoItem[$item->id]['nome'], 22) }}</span>@else<span class="badge badge-light item-conta sem" title="Sem conta no subgrupo nem no grupo do produto. Cadastre em Compras > Conta por grupo ou informe a Conta padrao.">Sem conta</span>@endif @endif <span class="item-sep"></span>@if((float)$item->quantidade_atendida<=0 && !in_array($solicitacao->status,['PEDIDO GERADO','CANCELADO'])) <button type="button" class="btn btn-link btn-sm p-0 definir-produto" data-item="{{ $item->id }}" data-descricao="{{ $item->descricao }}" data-und="{{ $item->und }}" data-quantidade="{{ (float)$item->quantidade }}">{{ $item->produto_id ? 'Trocar' : 'Definir codigo' }}</button>@endif<small class="text-muted d-block item-obs">{!! nl2br(e($item->obs)) !!}</small></td><td class="text-center item-und">{{ $item->und }}</td><td class="text-right item-qtd">{{ number_format($item->quantidade,3,',','.') }}</td><td class="text-right">{{ number_format($item->quantidade_atendida,3,',','.') }}</td><td class="text-right"><strong class="item-saldo">{{ number_format($item->quantidade_saldo,3,',','.') }}</strong></td><td>@if($item->quantidade_saldo>0)<input type="text" name="itens[{{ $item->id }}][quantidade]" class="form-control fonte-10 qtd-compra text-right" value="{{ number_format($item->quantidade_saldo,3,',','.') }}" data-saldo="{{ $item->quantidade_saldo }}">@else @if(isset($ipn) && $ipn && !in_array($solicitacao->status,['NOTA GERADA','CANCELADO']))<input type="text" class="form-control fonte-10 qtd-nota text-right" value="{{ number_format($ipn->quantidade_saldo,3,',','.') }}" data-saldo="{{ (float)$ipn->quantidade_saldo }}" title="Quantidade a receber na nota (saldo do pedido)">@else<span class="d-block text-right">{{ $ip->count() ? number_format($ip->sum('quantidade'),3,',','.') : '' }}</span>@endif @endif</td><td>@if($item->quantidade_saldo>0)<input type="text" name="itens[{{ $item->id }}][valor_unitario]" class="form-control fonte-10 valor-unitario text-right" value="0,00">@else<span class="d-block text-right">{{ $ip->count() ? number_format($ip->first()->valor_unitario,2,',','.') : '' }}</span>@endif</td><td>@if($item->quantidade_saldo>0)<div class="discount-wrap" style="display:flex!important;flex-wrap:nowrap!important;width:100%!important"><select name="itens[{{ $item->id }}][desconto_tipo]" class="form-control fonte-10 discount-type desconto-tipo sem-chosen" aria-label="Tipo de desconto" style="flex:0 0 46px!important;width:46px!important;min-width:46px!important;max-width:46px!important;padding:4px 0 4px 4px!important;margin:0!important;border-right:0!important;border-radius:.25rem 0 0 .25rem!important"><option value="V">R$</option><option value="P">%</option></select><input type="text" name="itens[{{ $item->id }}][desconto_valor]" class="form-control fonte-10 text-right discount-value desconto-valor" value="0,00" inputmode="decimal" autocomplete="off" style="flex:1 1 auto!important;width:auto!important;min-width:0!important;max-width:none!important;margin:0!important;border-radius:0 .25rem .25rem 0!important"></div>@else<span class="d-block text-right">@if($ip->count()){{ number_format($ip->sum('desconto_calculado'),2,',','.') }}@if($ip->first()->desconto_tipo==='P' && $ip->count()===1) ({{ number_format($ip->first()->desconto_valor,2,',','.') }}%)@endif @endif</span>@endif</td><td>@if($item->quantidade_saldo>0)<input type="date" name="itens[{{ $item->id }}][data_entrega]" class="form-control fonte-10 entrega-item" value="{{ substr((string) ($item->data_necessidade ?: $solicitacao->data_necessidade), 0, 10) }}">@else<span class="d-block text-center">{{ $ip->count() && $ip->max('data_entrega') ? date('d/m/Y', strtotime($ip->max('data_entrega'))) : '' }}</span>@endif</td>@if($itensPedido->isNotEmpty())<td class="text-center">@if($item->quantidade_saldo>0)<span class="text-muted">-</span>@else{{ $ip->count() && $ip->map(function($r){ return $r->data_entrega_informada ?: $r->pedido_entrega; })->filter()->max() ? date('d/m/Y', strtotime($ip->map(function($r){ return $r->data_entrega_informada ?: $r->pedido_entrega; })->filter()->max())) : '-' }}@endif</td>@endif<td class="text-right">@if($item->quantidade_saldo>0)<strong class="total-liquido">0,00</strong>@else<strong>{{ $ip->count() ? number_format($ip->sum('valor_total'),2,',','.') : '' }}</strong>@endif</td><td>@if($item->quantidade_saldo>0)<select name="itens[{{ $item->id }}][fornecedor_id]" class="form-control fonte-10 fornecedor-item"><option value="">Usar fornecedor padrao</option>@foreach($fornecedores as $fornecedor)<option value="{{ $fornecedor->Cod }}">{{ $fornecedor->Cod }} - {{ $fornecedor->Razao }}</option>@endforeach</select>@else<span class="text-muted">Item atendido</span>@endif</td><td class="text-center col-anexo">@if(isset($imagens[$item->id]))@if($imagens[$item->id]->mime === 'application/pdf')<a href="{{ route('solicitacaoCompra.imagemItem', $imagens[$item->id]->id) }}" target="_blank" rel="noopener" class="text-danger" title="Abrir PDF"><i class="fas fa-file-pdf"></i></a>@else<a href="#" class="text-info ver-anexo-imagem" data-url="{{ route('solicitacaoCompra.imagemItem', $imagens[$item->id]->id) }}" title="Ver imagem"><i class="fas fa-image"></i></a>@endif @else<span class="text-muted">-</span>@endif</td></tr>@endforeach
</tbody></table></div><div class="row mt-3"><div class="col-md-7"><small class="text-muted">Pedidos serao agrupados automaticamente por fornecedor, todos com a conta padrao. O frete e rateado entre os pedidos proporcionalmente ao total liquido.</small></div><div class="col-md-5"><table class="table table-sm table-bordered fonte-10 mb-0 resumo-financeiro"><tbody><tr><td>Subtotal bruto</td><td class="text-right" id="subtotal-bruto">{{ number_format($resumoGerado['bruto'],2,',','.') }}</td></tr><tr><td>Descontos</td><td class="text-right text-danger" id="total-descontos">{{ number_format($resumoGerado['desconto'],2,',','.') }}</td></tr><tr><td>Frete total</td><td class="text-right" id="total-frete">{{ number_format($resumoGerado['frete'],2,',','.') }}</td></tr><tr class="table-active"><td><strong>Total do pedido</strong></td><td class="text-right"><strong id="total-selecionado">{{ number_format($resumoGerado['total'],2,',','.') }}</strong></td></tr></tbody></table></div></div></div></div>
@if($pedidosGerados->count()>0)<br><div class="card"><div class="card-header"><strong>Pedidos ja gerados</strong></div><div class="card-body"><table class="table table-bordered table-sm fonte-10"><thead><tr><th>Pedido</th><th>Fornecedor</th><th>Conta</th><th>Status</th><th class="text-right">Total</th><th>Acao</th></tr></thead><tbody>@foreach($pedidosGerados as $p)<tr><td>{{ $p->nr_pedido }}</td><td>{{ $p->fornecedor_id }} - {{ $p->fornecedor_nome }}</td><td>{{ $p->id_conta ? $p->id_conta.' - '.$p->conta_nome : '' }}</td><td>{{ $p->status }}</td><td class="text-right">{{ number_format($p->total,2,',','.') }}</td><td><a href="{{ route('pedido.relatorioFornecedor',['id'=>$p->id]) }}" target="_blank" class="btn btn-outline-info btn-sm"><i class="fas fa-file-pdf"></i> Relatorio</a> <button type="button" class="btn btn-info btn-sm receber-nota-pedido" data-pedido="{{ $p->id }}"><i class="fas fa-file-invoice-dollar"></i> Receber Nota</button></td></tr>@endforeach</tbody></table></div></div>@endif
<div class="espaco-final-pagina"></div></form>
{{-- Fora do form: Enter na busca nao pode disparar o Gerar Pedidos. --}}
<div class="modal fade" id="modalProduto" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content fonte-10">
<div class="modal-header"><h5 class="modal-title">Definir codigo do item</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body">
<p class="mb-2">Pedido: <strong id="mp-pedido"></strong></p>
<div class="input-group mb-2"><input type="text" id="mp-termo" class="form-control fonte-10" placeholder="Codigo ou descricao"><div class="input-group-append"><button type="button" id="mp-pesquisar" class="btn btn-info btn-sm"><i class="fas fa-search"></i> Pesquisar</button></div></div>
<div class="mp-resultados"><table class="table table-sm table-hover table-bordered mb-1"><thead><tr><th width="10%">Cod.</th><th>Descricao</th><th width="12%">Und</th><th width="12%"></th></tr></thead><tbody id="mp-resultado"></tbody></table></div>
<small><a href="{{ route('prod.formAddProd') }}" id="mp-cadastrar" data-url="{{ route('prod.formAddProd') }}" target="_blank" rel="noopener">Nao achou? Cadastrar produto</a> (abre em outra aba; depois pesquise de novo aqui)</small>
<div id="mp-escolha" class="card card-body mt-3" style="display:none">
<p class="mb-2">Produto: <strong id="mp-produto"></strong></p>
<div class="row"><div class="col-md-6">Unidade:<select id="mp-und" class="form-control fonte-10">@foreach($unidades as $u)<option value="{{ trim($u->und) }}">{{ trim($u->und) }} - {{ $u->descricao }}</option>@endforeach</select></div><div class="col-md-6">Quantidade:<input type="text" id="mp-quantidade" class="form-control fonte-10 text-right"></div></div>
<div id="mp-aviso-und" class="alert alert-warning mt-2 mb-0" style="display:none"></div>
</div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancelar</button><button type="button" id="mp-salvar" class="btn btn-success btn-sm" disabled><i class="fas fa-check"></i> Salvar codigo</button></div>
</div></div></div>
<div class="modal fade" id="modalAnexo" tabindex="-1" role="dialog"><div class="modal-dialog modal-lg" role="document"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Anexo do item</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body text-center"><img id="anexo-ampliado" alt="Imagem do item" style="max-width:100%;max-height:70vh;object-fit:contain"></div></div></div></div>
<style>html,body{overflow-y:auto!important;height:auto!important}#form-analise{padding-bottom:80px}.resumo-card{min-height:145px}.resumo-numero{font-size:22px;line-height:1;font-weight:bold;color:#0aa89e}.resumo-card .row.text-center{margin-top:-2px;margin-bottom:-5px}.resumo-card .form-group.mt-3{margin-top:8px!important}.area-analise{width:100%;min-height:300px;height:45vh;max-height:520px;overflow-y:auto;overflow-x:hidden;border:1px solid #dee2e6;border-radius:4px}.area-analise table{width:100%!important;max-width:100%!important;min-width:0!important;table-layout:fixed;margin-bottom:0}.area-analise thead th{position:sticky;top:0;z-index:20;background:#fff;vertical-align:middle;padding:7px 4px;font-size:9px;line-height:1.1;white-space:normal}.area-analise tbody td{vertical-align:middle;padding:7px 4px;font-size:10px;overflow:hidden;text-overflow:ellipsis}.col-sel{width:3%}.col-item{width:4%}.col-desc{width:22%}.col-und{width:5%}.col-num{width:8%;text-align:right}.col-qtd{width:9%}.col-valor{width:9%}.col-fornecedor{width:24%;background:#eaf8f7!important;color:#087f77}.area-analise td:last-child{background:#f8fcfc}.area-analise .form-control{width:100%!important;min-width:0!important;max-width:100%!important;height:32px!important;padding:4px!important;font-size:10px!important;box-sizing:border-box}.area-analise .chosen-container{width:100%!important;min-width:0!important;max-width:100%!important;font-size:10px}.area-analise .chosen-container-single .chosen-single{height:32px!important;line-height:30px!important;padding-left:5px!important}.area-analise .chosen-container-single .chosen-single div{top:3px}.card:has(.area-analise){margin-top:-10px}.card:has(.area-analise) .card-body{padding:10px 12px}.item-atendido{opacity:.7;background:#edf8ef!important}.pedidos-gerados-acoes{white-space:nowrap}.espaco-final-pagina{height:120px}@media(max-width:768px){.area-analise{height:60vh;min-height:350px}}/* SCHMITT_ANALISE_CARD_COMPACTO_V1 */
.resumo-card{min-height:118px!important}
.resumo-card .card-body{padding:10px 18px!important}
.resumo-card .row.text-center{margin-top:-4px!important;margin-bottom:-8px!important}
.resumo-card .resumo-numero{font-size:20px!important;line-height:1!important;margin-bottom:1px!important}
.resumo-card .text-muted,.resumo-card small{font-size:9px!important;line-height:1.05!important}
.resumo-card .form-group{margin-bottom:7px!important}
.resumo-card .form-group.mt-3{margin-top:5px!important}
.resumo-card label{font-size:10px!important;margin-bottom:2px!important;line-height:1.05!important}
.resumo-card .form-control{height:31px!important;padding:4px 8px!important;font-size:10px!important}
.resumo-card .chosen-container-single .chosen-single{height:31px!important;line-height:29px!important;font-size:10px!important}
.resumo-card .chosen-container-single .chosen-single div{top:2px!important}
.resumo-card p,.resumo-card .form-text{font-size:8px!important;line-height:1.05!important;margin-top:2px!important;margin-bottom:0!important}
.card:has(.area-analise){margin-top:-22px!important}
.card:has(.area-analise) .card-header{padding-top:9px!important;padding-bottom:9px!important}
/* SCHMITT_AJUSTE_VALOR_FORNECEDOR_V1 */
.col-desc{width:21%!important}
.col-qtd{width:9%!important}
.col-valor{width:11%!important}
.col-fornecedor{width:23%!important;overflow:visible!important}
.area-analise td.col-valor{padding-left:6px!important;padding-right:6px!important}
.area-analise td.col-valor .form-control{padding-left:7px!important;padding-right:9px!important;text-align:right!important}
.area-analise td.col-fornecedor{padding-left:5px!important;padding-right:5px!important;overflow:visible!important}
.area-analise td.col-fornecedor .chosen-container{position:relative!important;z-index:30!important;width:100%!important;min-width:0!important;max-width:100%!important}
.area-analise td.col-fornecedor .chosen-container.chosen-with-drop{z-index:999!important}
.area-analise td.col-fornecedor .chosen-drop{left:0!important;right:auto!important;width:100%!important;min-width:100%!important;box-sizing:border-box!important}
.area-analise td.col-fornecedor .chosen-search{padding:4px!important}
.area-analise td.col-fornecedor .chosen-search input{width:100%!important;min-width:0!important;box-sizing:border-box!important;padding-right:24px!important}
/* SCHMITT_FORNECEDOR_DROPDOWN_COMPACTO_V1 */
.area-analise td.col-fornecedor{overflow:visible!important;position:relative!important}
.area-analise td.col-fornecedor .chosen-container{width:100%!important;min-width:0!important;max-width:100%!important;position:relative!important}
.area-analise td.col-fornecedor .chosen-container.chosen-with-drop{z-index:1000!important}
.area-analise td.col-fornecedor .chosen-drop{position:absolute!important;top:100%!important;left:0!important;right:auto!important;width:100%!important;min-width:100%!important;max-width:100%!important;box-sizing:border-box!important;z-index:1001!important}
.area-analise td.col-fornecedor .chosen-search{display:none!important}
.area-analise td.col-fornecedor .chosen-results{margin:0!important;padding:3px 0!important;max-height:180px!important;overflow-y:auto!important}
.area-analise td.col-fornecedor .chosen-results li{padding:6px 8px!important;font-size:10px!important;line-height:1.2!important;white-space:normal!important}
.area-analise td.col-fornecedor .chosen-single{overflow:hidden!important;text-overflow:ellipsis!important;white-space:nowrap!important}
/* SCHMITT_FORNECEDOR_SEM_PESQUISA_V2 */
.area-analise tbody td:nth-child(10){position:relative!important;overflow:visible!important}
.area-analise tbody td:nth-child(10) .chosen-container{position:relative!important;width:100%!important;min-width:0!important;max-width:100%!important}
.area-analise tbody td:nth-child(10) .chosen-container.chosen-with-drop{z-index:2000!important}
.area-analise tbody td:nth-child(10) .chosen-drop{position:absolute!important;top:100%!important;left:0!important;width:100%!important;min-width:100%!important;max-width:100%!important;z-index:2001!important;box-sizing:border-box!important}
.area-analise tbody td:nth-child(10) .chosen-search{display:none!important;height:0!important;padding:0!important;margin:0!important;border:0!important;overflow:hidden!important}
.area-analise tbody td:nth-child(10) .chosen-results{margin:0!important;padding:3px 0!important;max-height:180px!important;overflow-y:auto!important}
.area-analise tbody td:nth-child(10) .chosen-results li{padding:6px 8px!important;font-size:10px!important;line-height:1.2!important}
/* BOT_COMPRAS_CONTA_POR_ITEM */
.celula-produto .item-obs{font-size:9px;line-height:1.15;white-space:normal}.celula-produto .definir-produto{font-size:10px;vertical-align:baseline}.mp-resultados{max-height:300px;overflow-y:auto}#modalProduto,#modalAnexo{z-index:1300!important}#modalAnexo .modal-content{background:#fff!important}#modalProduto .modal-content{background:#fff!important}
.col-desc{width:15%!important}.col-num{width:7%!important}.col-fornecedor{width:15%!important}.col-anexo{width:4%!important;text-align:center}.area-analise table{min-width:1500px}.col-desconto{width:170px!important}.col-entrega{width:130px!important}.col-entrega-inf{width:110px!important}.col-liquido{width:100px!important}.area-analise .discount-wrap{display:flex!important;flex-wrap:nowrap;align-items:stretch;width:100%}.area-analise .discount-wrap .discount-type{flex:0 0 46px!important;width:46px!important;min-width:46px!important;max-width:46px!important;margin:0!important;padding:4px 0 4px 5px!important;border-right:0!important;border-radius:.25rem 0 0 .25rem!important;box-shadow:none!important}.area-analise .discount-wrap .discount-value{flex:1 1 0!important;width:auto!important;min-width:0!important;max-width:none!important;margin:0!important;border-radius:0 .25rem .25rem 0!important;box-shadow:none!important}</style>
<style>
/* ===== visual moderno da analise ===== */
#form-analise{--az:#0f4c81;--vd:#0aa89e;--bd:#e5eaf1;--tx:#1e293b;--mt:#64748b;color:var(--tx)}
#form-analise>.row.align-items-center{background:linear-gradient(120deg,#0b3a63 0%,#0f6a9a 60%,#0aa89e 100%);border-radius:16px;margin:0 0 18px;padding:16px 10px;box-shadow:0 10px 26px -12px rgba(11,58,99,.55);position:relative;overflow:hidden}
#form-analise>.row.align-items-center:after{content:"";position:absolute;right:-60px;top:-80px;width:240px;height:240px;border-radius:50%;background:rgba(255,255,255,.08);pointer-events:none}
#form-analise>.row.align-items-center h3{color:#fff;font-size:22px;font-weight:700;margin:0;letter-spacing:.2px}
#form-analise>.row.align-items-center h3 i{background:rgba(255,255,255,.18);border-radius:12px;padding:10px;margin-right:8px;font-size:18px}
#form-analise>.row.align-items-center .btn{border-radius:10px;font-weight:600;border:0;padding:9px 10px;transition:transform .15s,box-shadow .15s,background .15s}
#form-analise>.row.align-items-center .btn:not(:disabled):hover{transform:translateY(-2px);box-shadow:0 8px 16px -8px rgba(0,0,0,.5)}
#form-analise>.row.align-items-center .btn-outline-secondary{background:rgba(255,255,255,.14);color:#fff}
#form-analise>.row.align-items-center .btn-secondary{background:rgba(255,255,255,.14);color:#fff}
#form-analise>.row.align-items-center .btn-success{background:#16c79a;color:#fff}
#form-analise>.row.align-items-center .btn-success:disabled{background:rgba(255,255,255,.22);color:#d9fff3;opacity:1}
#form-analise>.row.align-items-center .btn-info{background:#fff;color:#0f4c81}
#form-analise>.row.align-items-center .btn-info:disabled{background:rgba(255,255,255,.22);color:#cfe6f5;opacity:1}
#form-analise>hr{display:none}
#form-analise .resumo-card,#form-analise .card{border:1px solid var(--bd)!important;border-radius:16px!important;box-shadow:0 6px 20px -14px rgba(15,23,42,.35)!important;background:#fff}
#form-analise .resumo-card{padding:18px 22px!important}
#form-analise .resumo-card strong{display:block;font-size:10px;letter-spacing:.8px;text-transform:uppercase;color:var(--mt);font-weight:700;margin-bottom:2px}
#form-analise .resumo-card .badge{font-size:11px;padding:6px 12px;border-radius:999px;font-weight:700;letter-spacing:.3px}
#form-analise .badge-info{background:#e0f2fe;color:#0369a1}
#form-analise .resumo-card .row.text-center{display:flex;gap:10px;margin:0 0 14px!important}
#form-analise .resumo-card .row.text-center>div{flex:1;background:linear-gradient(160deg,#f1f7fc,#e8f6f4);border-radius:12px;padding:10px 6px;font-size:11px;color:var(--mt);font-weight:600;max-width:none}
#form-analise .resumo-card .resumo-numero{display:block;font-size:26px!important;color:var(--az)!important;margin-bottom:2px!important}
#form-analise .form-control{border:1.5px solid var(--bd);border-radius:10px;height:auto;padding:8px 12px;background:#f8fafc;transition:border .15s,box-shadow .15s,background .15s}
#form-analise .form-control:focus{border-color:#38a3e8;background:#fff;box-shadow:0 0 0 4px rgba(56,163,232,.16)}
#form-analise .resumo-card .form-group{margin-bottom:10px}
#form-analise .resumo-card .text-muted,#form-analise small.text-muted{color:#94a3b8!important;font-size:10.5px}
#form-analise .card-header{background:linear-gradient(90deg,#f1f7fc,#fff);border-bottom:1px solid var(--bd);border-radius:16px 16px 0 0!important;padding:14px 20px}
#form-analise .card-header strong{font-size:13px;color:var(--az);letter-spacing:.2px}
#form-analise .card-header strong:before{content:"";display:inline-block;width:4px;height:14px;border-radius:2px;background:var(--vd);margin-right:9px;vertical-align:-2px}
#form-analise .area-analise{border:1px solid var(--bd);border-radius:12px}
#form-analise .area-analise thead th{background:#f1f5f9;color:#475569;text-transform:uppercase;font-size:9px;letter-spacing:.5px;border-bottom:2px solid #dbe4ee}
#form-analise .table-bordered td,#form-analise .table-bordered th{border-color:#eef2f7}
#form-analise .table-striped tbody tr:nth-of-type(odd){background:#fcfdff}
#form-analise .linha-item{transition:background .12s}
#form-analise .linha-item:hover{background:#f0f7ff!important}
#form-analise .item-atendido{background:#f0fbf7!important}
#form-analise .item-atendido td{color:#475569}
#form-analise .badge-success{background:#dcfce7;color:#15803d;border-radius:6px;font-weight:700}
#form-analise .badge-warning{background:#fef3c7;color:#b45309;border-radius:6px;font-weight:700}
#form-analise .item-conta{background:#eef2ff;color:#3730a3;border-radius:6px;font-weight:600;font-size:9px;margin-left:3px}#form-analise .item-conta.sem{background:#fee2e2;color:#b91c1c}
#form-analise .resumo-financeiro{border-radius:12px;overflow:hidden;border:1px solid var(--bd)}
#form-analise .resumo-financeiro td{border-color:#eef2f7;padding:8px 12px}
#form-analise .resumo-financeiro .table-active{background:linear-gradient(90deg,#e0f2fe,#dcfce7)!important;font-size:13px}
#form-analise .btn-info.btn-sm,#form-analise .btn-outline-info.btn-sm{border-radius:8px;font-weight:600}
#form-analise .table-sm thead th{background:#f1f5f9;text-transform:uppercase;font-size:9px;letter-spacing:.5px;color:#475569}
</style>
@endsection

@push('scripts')
<script>

(function iniciarScriptsAnalise(){
if(typeof window.jQuery === 'undefined'){setTimeout(iniciarScriptsAnalise, 50);return;}
$(function(){if($.fn.chosen)$('#fornecedor_padrao_id,.fornecedor-item').chosen({width:'100%',search_contains:true,allow_single_deselect:true,no_results_text:'Fornecedor nao encontrado'});$('#conta_padrao_id').chosen({width:'100%',search_contains:true,allow_single_deselect:true,no_results_text:'Conta nao encontrada'});$('#conta_padrao_id').on('change',function(){$('#conta_padrao_manual').val('1');});$('#selecionar-todos').change(function(){var on=$(this).is(':checked');$('.selecionar-item').prop('checked',on);$('.sel-nota').prop('checked',on).trigger('change');total();});$(document).on('input change','.qtd-compra,.valor-unitario,.selecionar-item,.desconto-valor,.desconto-tipo,#frete_total',total);$('#entrega_geral').on('change',function(){$('.entrega-item').val($(this).val());});$('#form-analise').submit(function(e){e.preventDefault();let f=this;if(!$('.selecionar-item:checked').length){Swal.fire({type:'warning',title:'Nenhum item',text:'Selecione ao menos um item.'});return false;}let erro='';$('.selecionar-item:checked').each(function(){let l=$(this).closest('tr'),fp=$('#fornecedor_padrao_id').val(),fi=l.find('.fornecedor-item').val(),q=num(l.find('.qtd-compra').val()),s=parseFloat(l.find('.qtd-compra').data('saldo')||0),v=num(l.find('.valor-unitario').val());if(!fi&&!fp)erro='Informe o fornecedor padrao ou especifico.';else if(q<=0||q>s)erro='Quantidade invalida.';else if(v<=0)erro='Informe o valor unitario.';else{let t=linhaTotais(l);if(l.find('.desconto-tipo').val()==='P'&&num(l.find('.desconto-valor').val())>100)erro='Desconto percentual maior que 100%.';else if(t.desc>t.bruto)erro='Desconto maior que o valor do item.';}if(erro)return false;});if(erro){Swal.fire({type:'warning',title:'Verifique os dados',text:erro});return false;}Swal.fire({type:'question',title:'Gerar pedidos?',showCancelButton:true,confirmButtonText:'Sim, gerar',cancelButtonText:'Cancelar'}).then(function(r){if(!r.value)return;let btn=$('#btn-gerar-pedidos');$.ajax({url:f.action,type:'POST',dataType:'json',data:new FormData(f),processData:false,contentType:false,beforeSend:function(){btn.prop('disabled',true);Swal.fire({type:'info',title:'Gerando pedidos...',allowOutsideClick:false,onOpen:function(){Swal.showLoading();}});},success:function(r){Swal.fire({type:r.type,title:r.title,html:r.html,timer:r.timer,showConfirmButton:!r.timer}).then(function(){if(r.acao==='recarregar'){location.reload();return;}btn.prop('disabled',false);});},error:function(xhr){btn.prop('disabled',false);let r=xhr.responseJSON||{};Swal.fire({type:'error',title:r.title||'Erro',html:r.html||r.message||'Erro ao gerar pedidos.'});}});});return false;});function num(v){v=String(v||'').replace(/\./g,'').replace(',','.');v=parseFloat(v);return isNaN(v)?0:v;}function brl(x){return x.toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});}function linhaTotais(l){let b=Math.round(num(l.find('.qtd-compra').val())*num(l.find('.valor-unitario').val())*100)/100,dv=num(l.find('.desconto-valor').val()),d=l.find('.desconto-tipo').val()==='P'?b*dv/100:dv;d=Math.round(d*100)/100;return {bruto:b,desc:d,liq:b-d};}function total(){if(!$('.qtd-compra').length)return;let sb=0,sd=0,marc=$('.selecionar-item:checked').length;$('.linha-item').each(function(){let l=$(this);if(!l.find('.qtd-compra').length)return;let t=linhaTotais(l);l.find('.total-liquido').text(brl(t.liq));if(!marc||l.find('.selecionar-item').is(':checked')){sb+=t.bruto;sd+=t.desc;}});let fr=Math.max(0,num($('#frete_total').val()));$('#subtotal-bruto').text(brl(sb));$('#total-descontos').text(brl(sd));$('#total-frete').text(brl(fr));$('#total-selecionado').text(brl(sb-sd+fr));if(!alvoDesc&&document.activeElement!==$('#desconto_total')[0])$('#desconto_total').val(brl(sd));}function distribuirDesconto(v){let ls=[],tb=0,marc=$('.selecionar-item:checked').length;$('.linha-item').each(function(){let l=$(this);if(!l.find('.qtd-compra').length)return;if(marc&&!l.find('.selecionar-item').is(':checked'))return;let b=linhaTotais(l).bruto;if(b>0){ls.push({l:l,b:b});tb+=b;}});tb=Math.round(tb*100)/100;v=Math.min(Math.round(v*100)/100,tb);let ac=0;ls.forEach(function(x,k){let d=k===ls.length-1?Math.round((v-ac)*100)/100:Math.round(v*x.b/tb*100)/100;d=Math.min(Math.max(d,0),x.b);ac+=d;x.l.find('.desconto-tipo').val('V');x.l.find('.desconto-valor').val(brl(d));});total();}var alvoDesc=0;$(document).on('input change','#desconto_total',function(){alvoDesc=Math.max(0,num($(this).val()));distribuirDesconto(alvoDesc);});$(document).on('change','.valor-unitario,.qtd-compra,.selecionar-item,#selecionar-todos',function(){if(alvoDesc>0)distribuirDesconto(alvoDesc);});$(document).on('input change','.desconto-valor,.desconto-tipo',function(){alvoDesc=0;total();});$('body').removeClass('modal-open');$('.modal-backdrop').remove();$('html,body').css({'overflow-y':'auto','height':'auto','padding-right':'0'});
function abrirEntradaNota(pedidos,filtro){
    pedidos=Array.isArray(pedidos)?pedidos:[];
    if(!pedidos.length){Swal.fire({type:'warning',title:'Pedido nao encontrado',text:'Nenhum pedido com saldo foi localizado para recebimento.'});return;}
    // Nota manual em modal (AJAX): uma nota por pedido, em sequencia; notas parciais ate zerar o saldo.
    window.SchmittNotaManual.abrir({pedido_ids:pedidos,filtro:filtro||null,grupos_entrada:pedidos.map(function(id){return {pedido_ids:[id]};})});
}
$(document).on('click','.receber-nota-pedido',function(){abrirEntradaNota([$(this).data('pedido')]);});
$(document).on('click','.receber-nota-solicitacao',function(){
    // Itens marcados na tabela: a nota leva so eles, com as quantidades digitadas. Sem marcacao, leva tudo que tem saldo.
    var marcados=$('.sel-nota:checked');
    if(!marcados.length){abrirEntradaNota($(this).data('pedidos')||[]);return;}
    var filtro={},peds=[];
    marcados.each(function(){var l=$(this).closest('tr'),q=parseFloat(String(l.find('.qtd-nota').val()||'0').replace(/\./g,'').replace(',','.'))||0,s=parseFloat($(this).data('saldo'))||0,p=parseInt($(this).data('pedido'),10);
        if(q>s)q=s;if(q<=0)return;filtro[$(this).data('pi')]=q;if(peds.indexOf(p)<0)peds.push(p);});
    if(!peds.length){Swal.fire({type:'warning',title:'Informe a quantidade',text:'Digite a quantidade a receber dos itens marcados.'});return;}
    abrirEntradaNota(peds,filtro);
});
$(document).on('change','.sel-nota',function(){var b=$('.receber-nota-solicitacao'),n=$('.sel-nota:checked').length;b.html('<i class="fas fa-file-invoice-dollar"></i> '+(n?'Receber Nota ('+n+' iten'+(n>1?'s':'')+')':'Receber Nota + Financeiro'));});
});
})();
</script>
<script>
// Codigo do produto por item: quem compra escolhe no cadastro o que foi pedido em texto livre.
(function iniciarCodigoProduto(){
if(typeof window.jQuery === 'undefined'){setTimeout(iniciarCodigoProduto, 50);return;}
$(function(){
    let atual=null,escolhido=null;
    // O layout tem camadas proprias (barra do topo em 1200, fundo escuro na altura do modal):
    // o modal vai direto no body e acima dos dois.
    $('#modalProduto').appendTo('body').on('show.bs.modal',function(){setTimeout(function(){$('.modal-backdrop').last().css('z-index',1250);},0);});
    const urlSalvar="{{ route('solicitacaoCompra.definirProduto', ['id'=>$solicitacao->id, 'item'=>'999999999']) }}";
    function fmt(v){return Number(v).toLocaleString('pt-BR',{minimumFractionDigits:3,maximumFractionDigits:3});}
    function curto(v){return Number(v).toLocaleString('pt-BR',{maximumFractionDigits:3});}
    function num(v){v=String(v||'').trim();if(v.indexOf(',')>=0)v=v.replace(/\./g,'').replace(',','.');else if(/^\d{1,3}(\.\d{3})+$/.test(v))v=v.replace(/\./g,'');v=parseFloat(v);return isNaN(v)?0:v;}
    function opcaoUnd(und){return $('#mp-und option').filter(function(){return this.value.toUpperCase()===und;}).first();}
    function avisoUnidade(){
        let und=$('#mp-und').val();
        if(atual&&und.toUpperCase()!==atual.und){$('#mp-aviso-und').text('Foi pedido em '+atual.und+' e voce escolheu '+und+'. Confira a quantidade (ex.: 2.000 UN de tijolo = 2 MILHEI).').show();}
        else $('#mp-aviso-und').hide();
    }
    function pesquisar(){
        $('#mp-resultado').html('<tr><td colspan="4" class="text-center">Pesquisando...</td></tr>');
        $.get("{{ route('solicitacaoCompra.pesquisarProdutos') }}",{termo:$('#mp-termo').val()},function(r){
            let corpo=$('#mp-resultado').empty();
            (r.produtos||[]).forEach(function(p){
                let botao=$('<button type="button" class="btn btn-primary btn-sm py-0">Escolher</button>').data('produto',p);
                corpo.append($('<tr>').append($('<td>').text(p.Id),$('<td>').text(p.Descricao),$('<td>').text(p.und||''),$('<td class="text-center">').append(botao)));
            });
            if(!corpo.children().length)corpo.html('<tr><td colspan="4" class="text-center">Nenhum produto encontrado.</td></tr>');
        });
    }
    $(document).on('click','.definir-produto',function(){
        let b=$(this);
        atual={id:b.attr('data-item'),descricao:String(b.data('descricao')),und:String(b.data('und')).trim().toUpperCase(),quantidade:parseFloat(b.data('quantidade'))};
        escolhido=null;
        $('#mp-pedido').text(atual.descricao+' - '+curto(atual.quantidade)+' '+atual.und);
        $('#mp-termo').val(atual.descricao);$('#mp-escolha').hide();$('#mp-salvar').prop('disabled',true);
        // Cadastro abre em outra aba ja com descricao e unidade do item; grupo, subgrupo e tipo ficam para quem cadastra.
        $('#mp-cadastrar').attr('href',$('#mp-cadastrar').data('url')+'?'+$.param({descricao:atual.descricao,unidade:atual.und}));
        $('#modalProduto').modal('show');pesquisar();
    });
    $('#mp-pesquisar').click(pesquisar);
    $('#mp-termo').keydown(function(e){if(e.key==='Enter'){e.preventDefault();pesquisar();}});
    $(document).on('click','#mp-resultado .btn',function(){
        escolhido=$(this).data('produto');
        let und=String(escolhido.und||'').trim().toUpperCase();
        if(!opcaoUnd(und).length)und=atual.und;
        $('#mp-produto').text(escolhido.Id+' - '+escolhido.Descricao+(escolhido.und?' ('+escolhido.und+')':''));
        $('#mp-und').val(opcaoUnd(und).val()).trigger('chosen:updated');
        $('#mp-quantidade').val(curto(atual.quantidade));
        $('#mp-escolha').show();$('#mp-salvar').prop('disabled',false);avisoUnidade();$('#mp-quantidade').focus();
    });
    $('#mp-und').change(avisoUnidade);
    $('#mp-salvar').click(function(){
        if(!atual||!escolhido)return;
        let q=num($('#mp-quantidade').val());
        if(q<=0){Swal.fire({type:'warning',title:'Quantidade invalida'});return;}
        let btn=$(this).prop('disabled',true);
        $.post(urlSalvar.replace('999999999',atual.id),{_token:$('meta[name="csrf-token"]').attr('content')||$('input[name="_token"]').first().val(),produto_id:escolhido.Id,und:$('#mp-und').val(),quantidade:q},function(r){
            btn.prop('disabled',false);
            if(r.type!=='success'){Swal.fire({type:'error',title:r.title||'Erro',html:r.html});return;}
            let i=r.item,celula=$('.celula-produto[data-item="'+i.id+'"]'),linha=celula.closest('tr');
            // Modal e backdrop fecham primeiro; o Swal abre acima de tudo e a tela so atualiza no OK.
            schmittSwalAposModal('#modalProduto',{type:'success',title:'Codigo definido',html:'Produto <b>'+$('<div>').text(i.produto_id).html()+'</b> vinculado ao item.'},function(){
                celula.find('.item-descricao').text(i.descricao);
                celula.find('.item-codigo').empty().append($('<span class="badge badge-success">').text('Cod. '+i.produto_id));
                celula.find('.item-obs').html($('<div>').text(i.obs||'').html().replace(/\n/g,'<br>'));
                celula.find('.definir-produto').text('Trocar').data({descricao:i.descricao,und:i.und,quantidade:i.quantidade});
                linha.find('.item-und').text(i.und);linha.find('.item-qtd').text(fmt(i.quantidade));linha.find('.item-saldo').text(fmt(i.quantidade));
                linha.find('.qtd-compra').val(fmt(i.quantidade)).data('saldo',i.quantidade).trigger('change');
            },celula.find('.definir-produto'));
        },'json').fail(function(){btn.prop('disabled',false);Swal.fire({type:'error',title:'Erro',text:'Nao foi possivel salvar o codigo.'});});
    });
});
})();
</script>
<script>
$(function(){
    var $m=$('#modalAnexo').appendTo('body');
    $m.on('show.bs.modal',function(){setTimeout(function(){$('.modal-backdrop').last().css('z-index',1250);},0);});
    $m.on('hidden.bs.modal',function(){
        $('#anexo-ampliado').removeAttr('src');
        if(!$('.modal.show:visible').length){$('.modal-backdrop').remove();$('body').removeClass('modal-open').css('padding-right','');$('html,body').css({'overflow-y':'auto','height':'auto'});}
    });
    $(document).on('keydown','.valor-unitario',function(e){
        if((e.key==='Tab'&&!e.shiftKey)||e.key==='Enter'){
            var tipo=$(this).closest('tr').find('select.desconto-tipo')[0];
            if(tipo){e.preventDefault();tipo.focus();}
        }
    });
    $(document).on('keydown','select.desconto-tipo',function(e){
        if((e.key==='Tab'&&!e.shiftKey)||e.key==='Enter'){
            var valor=$(this).closest('tr').find('input.desconto-valor')[0];
            if(valor){e.preventDefault();valor.focus();valor.select();}
        }
    });
    $(document).on('click','.ver-anexo-imagem',function(e){e.preventDefault();$('#anexo-ampliado').attr('src',$(this).data('url'));$m.modal('show');});
});
</script>
@endpush

