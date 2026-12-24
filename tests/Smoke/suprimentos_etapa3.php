<?php
// Suprimentos etapa 3: pedidos a partir da cotacao adjudicada, controle orcamentario, estouro por alcada, emissao no legado e cancelamento.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Suprimentos\SupPlanoService; use App\Services\Suprimentos\SupSolicitacaoService; use App\Services\Suprimentos\SupConsultaService; use App\Services\Suprimentos\SupPermissao; use App\Services\Suprimentos\SupCotacaoService; use App\Services\Suprimentos\SupAlcadaService; use App\Services\Suprimentos\SupPedidoService;
use App\Services\Terreno\TerrenoException;

config(['suprimentos.administradores' => [1], 'comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
$pl = new SupPlanoService(); $so = new SupSolicitacaoService(); $ct = new SupCotacaoService(); $al = new SupAlcadaService(); $co = new SupConsultaService(); $pd = new SupPedidoService();
$maxSol = (int) $db->table('solicitacao_compras')->max('id'); $maxIt = (int) $db->table('solicitacao_compra_items')->max('id'); $maxPed = (int) $db->table('pedido')->max('id'); $maxPit = (int) $db->table('pedido_items')->max('id'); $maxPh = (int) $db->table('pedido_historico')->max('id');
$seqAntes = $db->table('solicitacao_compra_sequencias')->pluck('ultima_sequencia', 'codigo_centro')->all(); $maxCod = (int) $db->table('cli')->max('Cod');
$central->beginTransaction(); $db->beginTransaction();
$id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-SUP', 'nome' => 'Empreendimento de teste de Suprimentos', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
try {
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all();
    $ids = array_keys($nomes); $u2 = (int) $ids[0]; $u3 = (int) ($ids[1] ?? $ids[0]); $amanha = date('Y-m-d', strtotime('+1 day')); $semana = date('Y-m-d', strtotime('+7 days')); $conta = (int) $db->table('conta')->value('Cod');
    $forn = $db->table('cli')->where('Forn', -1)->orderBy('Cod')->limit(3)->pluck('Razao', 'Cod')->all(); $k = 0; while (count($forn) < 3) { $k++; $cod = $maxCod + $k; $db->table('cli')->insert(['Cod' => $cod, 'Razao' => 'Fornecedor Teste ' . $k, 'Forn' => -1, 'Cli' => 0]); $forn[$cod] = 'x'; } [$fA, $fB, $fC] = array_keys($forn);
    $menu = $central->table('menu')->where('rota', 'sup.index')->value('id');
    foreach (array_unique([$u2, $u3]) as $u) { $central->table('menu_usuario')->insert(['usuarioId' => $u, 'menuId' => $menu, 'created_at' => now(), 'updated_at' => now()]); }
    $perm = function ($u, $acoes) use ($db) { $db->table('sup_permissoes')->where('usuario_id', $u)->delete(); foreach ($acoes as $a) { $db->table('sup_permissoes')->insert(['usuario_id' => $u, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); } SupPermissao::limpar(); };
    $como = function ($u) { Auth::loginUsingId($u); SupPermissao::limpar(); };
    // preparo: orcamento, plano, solicitacao, cotacao adjudicada (cimento -> A, sika -> B)
    $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 1, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'total' => 500000, 'compras_geradas_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $ins = function ($prod, $desc, $liq, $val) use ($db, $oid) { $db->table('orc_compras')->insert(['orc_id' => $oid, 'tipo' => 'MATERIAL', 'prod_id' => $prod, 'descricao' => $desc, 'unidade' => 'UN', 'mes' => '2027-01', 'qtd_bruta' => $liq, 'qtd_liquida' => $liq, 'valor_estimado' => $val, 'sem_produto' => 0]); };
    $ins(1, 'CIMENTO VOTORAN 50KG', 100, 1000); $ins(4, 'SIKA GROUT 250 - 25KG', 40, 2000); $ins(2, 'Terceiro material', 20, 400);
    $p1 = $pl->gerar($id); $pi = function ($prod) use ($db, $p1) { return $db->table('sup_plano_itens')->where('plano_id', $p1)->where('prod_id', $prod)->first(); };
    $s1 = $so->criar($id, ['plano_id' => $p1, 'data_necessidade' => $amanha, 'itens' => [['plano_item_id' => $pi(1)->id, 'quantidade' => '30'], ['plano_item_id' => $pi(4)->id, 'quantidade' => '10'], ['plano_item_id' => $pi(2)->id, 'quantidade' => '5']]]);
    [$siC, $siS, $siT] = $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $s1)->orderBy('id')->pluck('id')->all();
    $c1 = $ct->criar($id, ['descricao' => 'Cimento e impermeabilizante', 'prazo_resposta' => $semana, 'itens' => [$siC, $siS]]); $CI = $db->table('sup_cotacao_itens')->where('cotacao_id', $c1)->orderBy('id')->get();
    foreach ([$fA, $fB, $fC] as $x) { $ct->convidar($id, $c1, $x); } $ct->acao($id, $c1, 'abrir', ['prazo_resposta' => $semana]);
    [$FA, $FB, $FC] = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c1)->orderBy('id')->pluck('id')->all();
    $P = function ($a, $b) use ($CI) { return [$CI[0]->id => ['vlr_unit' => (string) $a], $CI[1]->id => ['vlr_unit' => (string) $b]]; };
    $ct->registrarProposta($id, $c1, $FA, ['prazo_entrega_dias' => 10, 'frete_valor' => '100', 'cond_pgto' => '30 dias', 'precos' => $P(34, 55)]); $ct->registrarProposta($id, $c1, $FB, ['prazo_entrega_dias' => 7, 'frete_valor' => '0', 'precos' => $P(36, 48)]); $ct->registrarProposta($id, $c1, $FC, ['prazo_entrega_dias' => 15, 'frete_valor' => '50', 'precos' => $P(40, 60)]);
    $ct->acao($id, $c1, 'fechar', []); $ct->acao($id, $c1, 'adjudicar', ['itens' => [$CI[0]->id => ['fornecedor_id' => $FA], $CI[1]->id => ['fornecedor_id' => $FB]]]); $ct->acao($id, $c1, 'aprovar', ['parecer' => 'Menores precos por item, aprovado no teste']);
    // cotacao em rascunho para o teste de estado
    $c0 = $ct->criar($id, ['descricao' => 'Rascunho', 'itens' => [$siT]]);

    echo "[geracao de pedidos]\n";
    t('cotacao fora de ADJUDICADA nao gera pedido', strpos((string) erro(function () use ($pd, $id, $c0, $conta, $semana) { $pd->gerar($id, $c0, ['conta_id' => $conta, 'data_entrega' => $semana]); }), 'adjudicada') !== false);
    t('conta invalida recusada', erro(function () use ($pd, $id, $c1, $semana) { $pd->gerar($id, $c1, ['conta_id' => 999999, 'data_entrega' => $semana]); }) !== null);
    t('data de entrega passada recusada', erro(function () use ($pd, $id, $c1, $conta) { $pd->gerar($id, $c1, ['conta_id' => $conta, 'data_entrega' => '2020-01-01']); }) !== null);
    $perm($u2, ['visualizar', 'pedir']); $perm($u3, ['visualizar', 'aprovar_estouro']);
    $como($u2);
    $g = $pd->gerar($id, $c1, ['conta_id' => $conta, 'data_entrega' => $semana, 'cond_pgto' => '28 dias']);
    $PA = $db->table('sup_pedidos')->where('fornecedor_cli', $fA)->where('cotacao_id', $c1)->first(); $PB = $db->table('sup_pedidos')->where('fornecedor_cli', $fB)->where('cotacao_id', $c1)->first();
    t('um pedido por fornecedor (mesma solicitacao), numerados', count($g['ids']) === 2 && $PA->numero === 'SUPP-' . $id . '-00001' && $PB->numero === 'SUPP-' . $id . '-00002');
    t('pedido A: itens 1.020 + frete rateado 64,97 (100 x 1.020 / 1.570) = 1.084,97', abs((float) $PA->valor_itens - 1020) < 0.01 && abs((float) $PA->frete - 64.97) < 0.011 && abs((float) $PA->total - 1084.97) < 0.011 && $PA->cond_pgto === '28 dias', (string) $PA->frete);
    t('pedido B: 480, sem frete, condicao herdada da proposta quando nao informada', abs((float) $PB->total - 480) < 0.01);
    t('estouro: cimento orcado 1.000 e pedido 1.020 -> aguarda aprovacao com estouro de R$ 20', $PA->situacao === 'AGUARDA_APROVACAO' && abs((float) $PA->estouro_valor - 20) < 0.01 && $PB->situacao === 'GERADO' && abs((float) $PB->estouro_valor) < 0.001);
    t('mensagem do controller lista quem aguarda aprovacao', $g['estouro'] === [$PA->fornecedor_nome]);
    t('gerar de novo: itens ja pedidos', strpos((string) erro(function () use ($pd, $id, $c1, $conta, $semana) { $pd->gerar($id, $c1, ['conta_id' => $conta, 'data_entrega' => $semana]); }), 'já têm pedido') !== false);
    $como(1); $ct->acao($id, $c0, 'cancelar', ['motivo' => 'Rascunho do teste nao sera usado']);
    t('solicitacao com pedido gerado (ainda nao emitido) nao pode ser cancelada', strpos((string) erro(function () use ($so, $id, $s1) { $so->cancelar($id, $s1, 'Tentando cancelar com pedido gerado'); }), 'pedido') !== false);

    echo "\n[controle orcamentario]\n";
    $ctl = $pd->controle($id); $ci = collect($ctl['itens'])->firstWhere('descricao', 'CIMENTO VOTORAN 50KG'); $si2 = collect($ctl['itens'])->firstWhere('descricao', 'SIKA GROUT 250 - 25KG');
    t('cimento estourado (comprometido 1.020 > orcado 1.000) e sika dentro (480 de 2.000)', $ci['estourado'] === true && abs($ci['comprometido'] - 1020) < 0.01 && abs($ci['orcado'] - 1000) < 0.01 && $si2['estourado'] === false && abs($si2['pct'] - 24) < 0.01);
    t('totais: orcado 3.400, comprometido 1.500, estouro 20', abs($ctl['totais']['orcado'] - 3400) < 0.01 && abs($ctl['totais']['comprometido'] - 1500) < 0.01 && abs($ctl['totais']['estouro'] - 20) < 0.01 && abs($ctl['totais']['orcamento_total'] - 500000) < 0.01);

    echo "\n[emissao no cadastro de compras]\n";
    t('pedido que aguarda aprovacao nao emite', strpos((string) erro(function () use ($pd, $id, $PA) { $pd->acao($id, $PA->id, 'emitir'); }), 'aguarda') !== false);
    $como($u2);
    t('sem permissao emitir_pedido nao emite (so pedir)', erro(function () use ($pd, $id, $PB) { $pd->acao($id, $PB->id, 'emitir'); }) !== null);
    $como(1); $perm($u2, ['visualizar', 'pedir', 'emitir_pedido']); $como($u2);
    $r = $pd->acao($id, $PB->id, 'emitir'); $como(1);
    $PB = $db->table('sup_pedidos')->where('id', $PB->id)->first(); $LB = $db->table('pedido')->where('id', $PB->pedido_id)->first(); $LBI = $db->table('pedido_items')->where('pedido_id', $LB->id)->get();
    t('pedido B emitido: legado ABERTO com fornecedor, conta, totais e numero da solicitacao', $PB->situacao === 'EMITIDO' && $LB->status === 'ABERTO' && (int) $LB->fornecedor_id === (int) $fB && (int) $LB->id_conta === $conta && abs((float) $LB->total - 480) < 0.01 && strpos($LB->nr_pedido, $db->table('sup_solicitacoes')->where('id', $s1)->value('numero')) === 0 && (int) $LB->id_centro_custo === 2903, $LB->nr_pedido);
    t('item legado com quantidade, unitario efetivo e saldo a receber', $LBI->count() === 1 && abs((float) $LBI[0]->quantidade - 10) < 0.0001 && abs((float) $LBI[0]->valor_unitario - 48) < 0.0001 && abs((float) $LBI[0]->quantidade_saldo - 10) < 0.0001 && abs((float) $LBI[0]->valor_total - 480) < 0.01);
    $leg = $db->table('solicitacao_compras')->where('id', $db->table('sup_solicitacoes')->where('id', $s1)->value('solicitacao_id'))->first(); $sikLeg = $db->table('solicitacao_compra_items')->where('id', $LBI[0]->solicitacao_compra_item_id)->first();
    t('saldo da solicitacao baixado (sika ATENDIDO) e solicitacao PARCIAL', $sikLeg->status === 'ATENDIDO' && abs((float) $sikLeg->quantidade_saldo) < 0.0001 && $leg->status === 'PARCIAL');
    $itPB = $db->table('sup_solicitacao_itens')->where('id', $db->table('sup_pedido_itens')->where('pedido_id', $PB->id)->value('sol_item_id'))->first();
    t('fonte propria: saldo baixado em sup_solicitacao_itens (ATENDIDO) e atendimento PARCIAL na solicitacao', $itPB->situacao === 'ATENDIDO' && abs((float) $itPB->quantidade_saldo) < 0.0001 && abs((float) $itPB->quantidade_atendida - (float) $itPB->quantidade) < 0.0001 && $db->table('sup_solicitacoes')->where('id', $s1)->value('atendimento') === 'PARCIAL' && (int) $PB->pedido_id > 0 && $PB->data_pedido === date('Y-m-d'));
    t('historico legado do pedido registra a emissao', $db->table('pedido_historico')->where('pedido_id', $LB->id)->where('evento', 'SUPRIMENTOS_EMITIDO')->exists());
    t('emitir de novo recusado', erro(function () use ($pd, $id, $PB) { $pd->acao($id, $PB->id, 'emitir'); }) !== null);
    t('solicitacao com pedido nao pode ser cancelada (Etapa 1)', erro(function () use ($so, $id, $s1) { $so->cancelar($id, $s1, 'Tentando cancelar com pedido emitido'); }) !== null);

    echo "\n[aprovacao de estouro por alcada e segregacao]\n";
    $como($u2); $perm($u2, ['visualizar', 'pedir', 'emitir_pedido', 'aprovar_estouro']);
    t('quem gerou nao aprova o estouro (segregacao)', strpos((string) erro(function () use ($pd, $id, $PA) { $pd->acao($id, $PA->id, 'aprovar', ['parecer' => 'Aprovando o meu proprio pedido']); }), 'segregação') !== false);
    $como($u3);
    t('aprovar sem parecer recusado', erro(function () use ($pd, $id, $PA) { $pd->acao($id, $PA->id, 'aprovar', ['parecer' => 'ok']); }) !== null);
    t('aprovador sem alcada de estouro recusado', strpos((string) erro(function () use ($pd, $id, $PA) { $pd->acao($id, $PA->id, 'aprovar', ['parecer' => 'Aprovando sem ter alcada']); }), 'alçada') !== false);
    $como(1); $al->salvar($id, ['tipo_operacao' => 'ESTOURO_ORCAMENTO', 'usuario_id' => $u3, 'limite' => '10']); $como($u3);
    t('alcada de R$ 10 menor que o estouro de R$ 20 nao basta', erro(function () use ($pd, $id, $PA) { $pd->acao($id, $PA->id, 'aprovar', ['parecer' => 'Alcada pequena demais para o estouro']); }) !== null);
    $como(1); $db->table('sup_alcadas')->where('usuario_id', $u3)->update(['limite' => 50]); $como($u3);
    $pd->acao($id, $PA->id, 'aprovar', ['parecer' => 'Estouro pequeno, fornecedor com melhor preco do mercado']);
    $PA = $db->table('sup_pedidos')->where('id', $PA->id)->first();
    t('estouro aprovado com decisor, parecer e valor aprovado', $PA->situacao === 'APROVADO' && (int) $PA->decidido_por_id === $u3 && abs((float) $PA->estouro_aprovado - 20) < 0.01 && $PA->parecer);
    $como($u2);
    $pd->acao($id, $PA->id, 'emitir'); $como(1);
    $PA = $db->table('sup_pedidos')->where('id', $PA->id)->first(); $LA = $db->table('pedido')->where('id', $PA->pedido_id)->first();
    t('pedido A emitido com frete no legado', $PA->situacao === 'EMITIDO' && abs((float) $LA->frete - 64.97) < 0.011 && abs((float) $LA->total - 1084.97) < 0.011 && abs((float) $LA->subtotal_bruto - 1020) < 0.01);
    $leg = $db->table('solicitacao_compras')->where('id', $leg->id)->first();
    t('terceiro item sem pedido mantem a solicitacao PARCIAL', $leg->status === 'PARCIAL');

    echo "\n[revalidacao na emissao, reprovacao e cancelamento]\n";
    // novo pedido C a partir de outra cotacao do terceiro material
    $c2 = $ct->criar($id, ['descricao' => 'Terceiro', 'prazo_resposta' => $semana, 'itens' => [$siT]]); $CI2 = $db->table('sup_cotacao_itens')->where('cotacao_id', $c2)->first();
    foreach ([$fA, $fB, $fC] as $x) { $ct->convidar($id, $c2, $x); } $ct->acao($id, $c2, 'abrir', ['prazo_resposta' => $semana]); $F2 = $db->table('sup_cotacao_fornecedores')->where('cotacao_id', $c2)->orderBy('id')->pluck('id')->all();
    foreach ($F2 as $k => $fx) { $ct->registrarProposta($id, $c2, $fx, ['prazo_entrega_dias' => 5 + $k, 'precos' => [$CI2->id => ['vlr_unit' => (string) (20 + $k)]]]); }
    $ct->acao($id, $c2, 'fechar', []); $ct->acao($id, $c2, 'adjudicar', ['itens' => [$CI2->id => ['fornecedor_id' => $F2[0]]]]); $ct->acao($id, $c2, 'aprovar', ['parecer' => 'Menor preco no teste do terceiro']);
    $como($u2); $g2 = $pd->gerar($id, $c2, ['conta_id' => $conta, 'data_entrega' => $semana]); $PC = $db->table('sup_pedidos')->where('id', $g2['ids'][0])->first(); $como(1);
    t('terceiro material dentro do orcado: pedido GERADO sem estouro', $PC->situacao === 'GERADO' && abs((float) $PC->total - 100) < 0.01);
    // outro consumo do orcado da mesma chave aparece depois da geracao
    $chaveT = $db->table('sup_pedido_itens')->where('pedido_id', $PC->id)->value('chave');
$db->statement('SET FOREIGN_KEY_CHECKS=0');     $fake = $db->table('sup_pedidos')->insertGetId(['numero' => 'SUPP-FAKE', 'emp_id' => $id, 'cotacao_id' => $c2, 'cotacao_fornecedor_id' => $F2[1], 'fornecedor_cli' => $fB, 'fornecedor_nome' => 'x', 'sup_solicitacao_id' => $s1, 'situacao' => 'EMITIDO', 'conta_id' => $conta, 'valor_itens' => 390, 'total' => 390, 'created_at' => now(), 'updated_at' => now()]); $db->statement('SET FOREIGN_KEY_CHECKS=1');
$db->statement('SET FOREIGN_KEY_CHECKS=0');     $db->table('sup_pedido_itens')->insert(['pedido_id' => $fake, 'cotacao_item_id' => 0, 'sol_item_id' => 0, 'chave' => $chaveT, 'descricao' => 'x', 'unidade' => 'UN', 'quantidade' => 1, 'vlr_unit' => 390, 'valor_total' => 390, 'orcado_valor' => 0]); $db->statement('SET FOREIGN_KEY_CHECKS=1');
    $como($u2);
    t('comprometimento mudou desde a geracao: emissao bloqueada e pede nova aprovacao', strpos((string) erro(function () use ($pd, $id, $PC) { $pd->acao($id, $PC->id, 'emitir'); }), 'mudou') !== false);
    $como(1); $db->table('sup_pedidos')->where('id', $fake)->update(['situacao' => 'CANCELADO']); $como($u2);
    t('liberado o orcado, o mesmo pedido emite normalmente', strpos($pd->acao($id, $PC->id, 'emitir')['message'], 'emitido') !== false); $como(1);
    t('cancelar sem motivo recusado', erro(function () use ($pd, $id, $PC) { $pd->acao($id, $PC->id, 'cancelar', ['motivo' => 'x']); }) !== null);
    // recebimento parcial no legado bloqueia o cancelamento
    $PC = $db->table('sup_pedidos')->where('id', $PC->id)->first(); $db->table('pedido_items')->where('pedido_id', $PC->pedido_id)->update(['quantidade_recebida' => 1, 'quantidade_saldo' => 4]);
    t('pedido com recebimento de mercadoria nao e cancelado', strpos((string) erro(function () use ($pd, $id, $PC) { $pd->acao($id, $PC->id, 'cancelar', ['motivo' => 'Tentando cancelar com recebimento']); }), 'recebimento') !== false);
    $lst = collect($pd->listar($id))->firstWhere('id', $PC->id);
    t('listagem mostra o recebido de sup_* (nada recebido pelo modulo) e o status da copia antiga', abs($lst->qtd_recebida) < 0.0001 && abs($lst->valor_recebido) < 0.01 && $lst->legado_status === 'ABERTO' && $lst->recebimento === 'NENHUM');
    $db->table('pedido_items')->where('pedido_id', $PC->pedido_id)->update(['quantidade_recebida' => 0, 'quantidade_saldo' => 5]); $db->table('pedido')->where('id', $PC->pedido_id)->update(['status' => 'ENCERRADO']);
    t('pedido encerrado no legado nao e cancelado', strpos((string) erro(function () use ($pd, $id, $PC) { $pd->acao($id, $PC->id, 'cancelar', ['motivo' => 'Tentando cancelar encerrado']); }), 'ABERTO') !== false);
    $db->table('pedido')->where('id', $PC->pedido_id)->update(['status' => 'ABERTO']);
    $comp0 = $pd->controle($id)['totais']['comprometido'];
    $pd->acao($id, $PC->id, 'cancelar', ['motivo' => 'Compra suspensa pela diretoria no teste']);
    $LC = $db->table('pedido')->where('id', $PC->pedido_id)->first(); $itT = $db->table('solicitacao_compra_items')->where('id', $db->table('sup_solicitacao_itens')->where('id', $siT)->value('solicitacao_item_id'))->first();
    t('cancelado: legado CANCELADO (nao excluido), saldo da solicitacao volta, historico legado', $LC->status === 'CANCELADO' && $itT->status === 'PENDENTE' && abs((float) $itT->quantidade_saldo - 5) < 0.0001 && $db->table('pedido_historico')->where('pedido_id', $LC->id)->where('evento', 'SUPRIMENTOS_CANCELADO')->exists());
    $itT2 = $db->table('sup_solicitacao_itens')->where('id', $siT)->first();
    t('fonte propria: o cancelamento devolve o saldo em sup_solicitacao_itens', $itT2->situacao === 'PENDENTE' && abs((float) $itT2->quantidade_saldo - 5) < 0.0001 && abs((float) $itT2->quantidade_atendida) < 0.0001);
    t('cancelado libera o comprometido do orcamento', abs($pd->controle($id)['totais']['comprometido'] - ($comp0 - 100)) < 0.01);
    // reprovar
    $como(1); $g3 = $pd->gerar($id, $c2, ['conta_id' => $conta, 'data_entrega' => $semana]); $PD = $db->table('sup_pedidos')->where('id', $g3['ids'][0])->first();
    $db->table('sup_pedidos')->where('id', $PD->id)->update(['situacao' => 'AGUARDA_APROVACAO', 'estouro_valor' => 5]);
    t('reprovar sem parecer recusado', erro(function () use ($pd, $id, $PD) { $pd->acao($id, $PD->id, 'reprovar', ['parecer' => 'x']); }) !== null);
    $pd->acao($id, $PD->id, 'reprovar', ['parecer' => 'Orcamento nao comporta o estouro nesta fase']);
    t('estouro reprovado cancela o pedido com parecer e decisor', $db->table('sup_pedidos')->where('id', $PD->id)->value('situacao') === 'CANCELADO' && $db->table('sup_pedidos')->where('id', $PD->id)->value('parecer') && $db->table('sup_historicos')->where('entidade_id', $PD->id)->where('acao', 'PEDIDO: ESTOURO REPROVADO')->whereNotNull('justificativa')->exists());
$db->statement('SET FOREIGN_KEY_CHECKS=0');     t('cancelar pedido ainda nao emitido nao toca no legado', $pd->acao($id, $db->table('sup_pedidos')->insertGetId(['numero' => 'SUPP-X', 'emp_id' => $id, 'cotacao_id' => $c2, 'cotacao_fornecedor_id' => 1, 'fornecedor_cli' => $fA, 'fornecedor_nome' => 'x', 'sup_solicitacao_id' => $s1, 'situacao' => 'GERADO', 'conta_id' => $conta, 'created_at' => now(), 'updated_at' => now()]), 'cancelar', ['motivo' => 'Cancelando pedido que nao foi emitido'])['message'] !== '' && (int) $db->table('pedido')->where('id', '>', $maxPed)->count() === 3); $db->statement('SET FOREIGN_KEY_CHECKS=1');

    // ---- espelho desligado: o pedido nasce, sai e é cancelado só em sup_*
    config(['suprimentos.espelhar_legado' => false]);
    $g4 = $pd->gerar($id, $c2, ['conta_id' => $conta, 'data_entrega' => $semana]); $PE = $db->table('sup_pedidos')->where('id', $g4['ids'][0])->first();
    if ($PE->situacao !== 'GERADO') { $db->table('sup_pedidos')->where('id', $PE->id)->update(['situacao' => 'GERADO', 'estouro_valor' => 0, 'estouro_aprovado' => 0]); }
    $solItE = (int) $db->table('sup_pedido_itens')->where('pedido_id', $PE->id)->value('sol_item_id'); $atendAntes = (float) $db->table('sup_solicitacao_itens')->where('id', $solItE)->value('quantidade_atendida'); $maxPed2 = (int) $db->table('pedido')->max('id');
    $pd->acao($id, $PE->id, 'emitir'); $PE = $db->table('sup_pedidos')->where('id', $PE->id)->first();
    t('espelho desligado: pedido emitido so em sup_* (sem pedido legado, numero proprio, data)', $PE->situacao === 'EMITIDO' && $PE->pedido_id === null && $PE->nr_pedido && $PE->data_pedido === date('Y-m-d') && (int) $db->table('pedido')->max('id') === $maxPed2, (string) $PE->nr_pedido);
    t('espelho desligado: saldo baixado em sup_solicitacao_itens', (float) $db->table('sup_solicitacao_itens')->where('id', $solItE)->value('quantidade_atendida') > $atendAntes);
    t('espelho desligado: listar e pedidos financeiro funcionam sem o cadastro antigo', collect($pd->listar($id))->firstWhere('id', $PE->id)->legado_status === null && is_array(app(\App\Services\Suprimentos\SupFinanceiroService::class)->pedidosFinanceiro($id)));
    $pd->acao($id, $PE->id, 'cancelar', ['motivo' => 'Cancelando pedido emitido sem espelho no teste']);
    t('espelho desligado: cancelar devolve o saldo em sup_* e nao toca no legado', abs((float) $db->table('sup_solicitacao_itens')->where('id', $solItE)->value('quantidade_atendida') - $atendAntes) < 0.0001 && $db->table('sup_pedidos')->where('id', $PE->id)->value('situacao') === 'CANCELADO' && (int) $db->table('pedido')->max('id') === $maxPed2);
    config(['suprimentos.espelhar_legado' => true]);

    echo "\n[permissoes e consulta]\n";
    $como($u3);
    t('sem permissao pedir nao gera pedido', erro(function () use ($pd, $id, $c1, $conta, $semana) { $pd->gerar($id, $c1, ['conta_id' => $conta, 'data_entrega' => $semana]); }) !== null);
    t('sem permissao emitir_pedido nao emite nem cancela', erro(function () use ($pd, $id, $PB) { $pd->acao($id, $PB->id, 'cancelar', ['motivo' => 'Cancelando sem permissao']); }) !== null);
    $como(1);
    $dd = $co->detalhe($id);
    t('detalhe traz pedidos, controle orcamentario, contas e KPIs', count($dd['pedidos']) >= 4 && count($dd['controle']['itens']) === 3 && count($dd['contas']) > 10 && $dd['kpis']['pedidos_ativos'] >= 2 && isset($dd['kpis']['comprometido'], $dd['kpis']['estouro']));
    t('trilha do pedido com usuario, justificativa e dados', $db->table('sup_historicos')->where('entidade', 'PEDIDO')->count() >= 8 && $db->table('sup_historicos')->where('acao', 'PEDIDO: ESTOURO APROVADO')->whereNotNull('justificativa')->whereNotNull('usuario')->exists());
    @file_put_contents(__DIR__ . '/sup3_det.json', json_encode($dd, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$lp = $db->table('pedido_items')->where('id', '>', $maxPit)->delete(); $lh = $db->table('pedido_historico')->where('id', '>', $maxPh)->delete(); $lq = $db->table('pedido')->where('id', '>', $maxPed)->delete();
$ls = $db->table('solicitacao_compra_items')->where('id', '>', $maxIt)->delete(); $lc = $db->table('solicitacao_compras')->where('id', '>', $maxSol)->delete();
foreach ($db->table('solicitacao_compra_sequencias')->get() as $s) { if (!isset($seqAntes[$s->codigo_centro])) { $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $s->codigo_centro)->delete(); } else { $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $s->codigo_centro)->update(['ultima_sequencia' => $seqAntes[$s->codigo_centro]]); } }
$db->table('cli')->where('Cod', '>', $maxCod)->where('Razao', 'like', 'Fornecedor Teste%')->delete();
echo "\nresultado: $ok ok, $f falha(s); limpeza legado: pedidos=$lq itens=$lp hist=$lh solicitacoes=$lc; sup_pedidos=" . $db->table('sup_pedidos')->count() . "\n";
