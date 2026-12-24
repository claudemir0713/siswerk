<?php
// Suprimentos etapa 5: liberacao de parcela (alcada, segregacao), titulo no fluxo idempotente, retencao, sincronizacao e leitura de pedidos.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth; use Illuminate\Support\Facades\Storage; use Illuminate\Http\UploadedFile;
use App\Services\Suprimentos\SupPlanoService; use App\Services\Suprimentos\SupConsultaService; use App\Services\Suprimentos\SupPermissao; use App\Services\Suprimentos\SupAlcadaService; use App\Services\Suprimentos\SupContratoService; use App\Services\Suprimentos\SupFinanceiroService;
use App\Services\Terreno\TerrenoException;

config(['suprimentos.administradores' => [1], 'comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function arq($n, $c) { $p = sys_get_temp_dir() . '/' . uniqid('fin_') . '_' . $n; file_put_contents($p, $c); return new UploadedFile($p, $n, 'application/pdf', null, true); }
$pl = new SupPlanoService(); $al = new SupAlcadaService(); $co = new SupConsultaService(); $ct = new SupContratoService(); $fi = new SupFinanceiroService();
$maxCod = (int) $db->table('cli')->max('Cod'); $maxFluxo = (int) $db->table('fluxo')->max('N'); $maxPed = (int) $db->table('pedido')->max('id'); $maxPit = (int) $db->table('pedido_items')->max('id'); $maxRec = (int) $db->table('pedido_recebimentos')->max('id');
$disco = Storage::disk('local'); $antesR = $disco->exists('empreendimentos/financeiro') ? $disco->allFiles('empreendimentos/financeiro') : [];
$central->beginTransaction(); $db->beginTransaction();
$id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-SUP', 'nome' => 'Empreendimento de teste de Suprimentos', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
try {
    $nomes = $central->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->orderBy('users.id')->pluck('users.name', 'users.id')->all();
    $ids = array_keys($nomes); $u2 = (int) $ids[0]; $u3 = (int) ($ids[1] ?? $ids[0]); $hoje = date('Y-m-d'); $conta = (int) $db->table('conta')->value('Cod');
    $fA = (int) $db->table('cli')->where('Forn', -1)->orderBy('Cod')->value('Cod'); if (!$fA) { $fA = $maxCod + 1; $db->table('cli')->insert(['Cod' => $fA, 'Razao' => 'Empreiteira Teste', 'Forn' => -1, 'Cli' => 0]); }
    $menu = $central->table('menu')->where('rota', 'sup.index')->value('id'); foreach (array_unique([$u2, $u3]) as $u) { $central->table('menu_usuario')->insert(['usuarioId' => $u, 'menuId' => $menu, 'created_at' => now(), 'updated_at' => now()]); }
    $perm = function ($u, $acoes) use ($db) { $db->table('sup_permissoes')->where('usuario_id', $u)->delete(); foreach ($acoes as $a) { $db->table('sup_permissoes')->insert(['usuario_id' => $u, 'acao' => $a, 'valor_limite' => null, 'created_at' => now(), 'updated_at' => now()]); } SupPermissao::limpar(); };
    $como = function ($u) { Auth::loginUsingId($u); SupPermissao::limpar(); };
    $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 1, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'total' => 900000, 'compras_geradas_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $ins = function ($desc, $liq, $val) use ($db, $oid) { $db->table('orc_compras')->insert(['orc_id' => $oid, 'tipo' => 'CONTRATACAO', 'prod_id' => null, 'descricao' => $desc, 'unidade' => 'M2', 'mes' => '2027-02', 'qtd_bruta' => $liq, 'qtd_liquida' => $liq, 'valor_estimado' => $val, 'sem_produto' => 0]); };
    $ins('Alvenaria — empreiteira', 500, 30000); $ins('Reboco interno', 300, 12000);
    $p1 = $pl->gerar($id); $alv = $db->table('sup_plano_itens')->where('plano_id', $p1)->where('descricao', 'like', 'Alvenaria%')->first(); $reb = $db->table('sup_plano_itens')->where('plano_id', $p1)->where('descricao', 'like', 'Reboco%')->first();
    $dados = function ($extra = []) use ($fA, $conta, $alv, $reb) { return $extra + ['tipo' => 'EMPREITADA', 'fornecedor_cli' => $fA, 'objeto' => 'Execução de alvenaria e reboco interno do bloco A', 'retencao_pct' => '5', 'garantia_pct' => '5', 'prazo_inicio' => date('Y-m-d', strtotime('+10 days')), 'prazo_fim' => date('Y-m-d', strtotime('+120 days')), 'conta_id' => $conta,
        'itens' => [['plano_item_id' => $alv->id, 'quantidade' => '500', 'vlr_unit' => '58'], ['plano_item_id' => $reb->id, 'quantidade' => '100', 'vlr_unit' => '40']],
        'parcelas' => [['descricao' => 'Mobilização', 'percentual' => '30', 'vencimento' => date('Y-m-d', strtotime('+15 days'))], ['descricao' => 'Medição intermediária', 'percentual' => '40', 'vencimento' => date('Y-m-d', strtotime('+60 days'))], ['descricao' => 'Entrega final', 'percentual' => '30', 'vencimento' => date('Y-m-d', strtotime('+120 days'))]]]; };
    $ativa = function ($cid) use ($ct, $db, $id, $hoje) { $ct->acao($id, $cid, 'enviar_aprovacao'); $ct->acao($id, $cid, 'aprovar', ['parecer' => 'Aprovado para o teste financeiro']); $ct->acao($id, $cid, 'minuta'); $ct->acao($id, $cid, 'enviar_assinatura'); foreach ($db->table('sup_contrato_assinaturas')->where('contrato_id', $cid)->whereNull('aditivo_id')->get() as $a) { $ct->registrarAssinatura($id, $a->id, arq('s' . $a->id . '.pdf', 's' . $a->id), $hoje); } $ct->acao($id, $cid, 'ativar'); };
    $perm($u2, ['visualizar', 'contratar', 'liberar_pagamento', 'liberar_retencao']); $perm($u3, ['visualizar', 'liberar_pagamento', 'liberar_retencao', 'sincronizar_financeiro']);
    $como($u2); $cA = $ct->criar($id, $dados()); $cB = $ct->criar($id, $dados()); $como(1); $ativa($cA);
    $PA = function () use ($db, $cA) { return $db->table('sup_contrato_parcelas')->where('contrato_id', $cA)->orderBy('ordem')->get(); };

    echo "[liberacao de parcela: regras]\n";
    t('contrato que nao esta ativo nao libera parcela', strpos((string) erro(function () use ($fi, $id, $cB) { $fi->liberarParcela($id, $cB, 1, ['condicao_cumprida' => 'Servicos iniciados no canteiro']); }), 'contrato ativo') !== false);
    $como($u2);
    t('quem preparou o contrato nao libera seus pagamentos (segregacao)', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Servicos iniciados no canteiro']); }), 'segregação') !== false);
    $como($u3);
    t('sem alcada de pagamento recusado', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Servicos iniciados no canteiro']); }), 'alçada') !== false);
    $como(1); $al->salvar($id, ['tipo_operacao' => 'PAGAMENTO', 'usuario_id' => $u3, 'limite' => '5000']); $como($u3);
    t('alcada de R$ 5.000 nao cobre a parcela de R$ 9.900', erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Servicos iniciados no canteiro']); }) !== null);
    $como(1); $db->table('sup_alcadas')->where('usuario_id', $u3)->update(['limite' => 20000]); $como($u3);
    t('condicao cumprida curta recusada', erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'ok']); }) !== null);
    t('parcela posterior antes da anterior recusada', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 2, ['condicao_cumprida' => 'Medicao de 50% do avanco fisico']); }), 'anteriores') !== false);
    t('parcela inexistente recusada', erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 99, ['condicao_cumprida' => 'Marco qualquer do contrato']); }) !== null);
    t('vencimento invalido recusado', erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Servicos iniciados no canteiro', 'vencimento' => '31/12/2027']); }) !== null);
    t('retencao antes de liberar tudo recusada', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarRetencao($id, $cA, ['valor' => '10', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'Tentando liberar cedo demais']); }), 'encerrado ou') !== false);

    echo "\n[titulo no financeiro, retencao e idempotencia]\n";
    $nF = (int) $db->table('fluxo')->count();
    $r1 = $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Servicos iniciados no canteiro, ordem de servico assinada']);
    $p1r = $PA()[0]; $fx = $db->table('fluxo')->where('N', $p1r->fluxo_n)->first();
    t('parcela 1 liberada: bruto 9.900, retencao 495, liquido 9.405', $p1r->situacao === 'LIBERADA' && abs((float) $p1r->retencao_valor - 495) < 0.005 && abs((float) $p1r->valor_liquido - 9405) < 0.005 && $p1r->chave === 'SC' . $cA . '-1' && $p1r->liberada_por && $p1r->condicao_cumprida, $r1['message']);
    t('titulo no fluxo: DEBITO negativo e liquido, fornecedor, conta, centro de custo, contrato e doc em aberto', $fx && $fx->Tipo === 'DÉBITO' && abs((float) $fx->Valor + 9405) < 0.005 && abs((float) $fx->ValorVenc + 9405) < 0.005 && (int) $fx->Fornecedor === $fA && (int) $fx->Desp === $conta && (int) $fx->CodCa === 2903 && (int) $fx->NF === $cA && $fx->Doc === 'Em Aberto' && $fx->Dpl === 'SC' . $cA . '/1' && strpos($fx->Obs, 'SUPCT-') === 0);
    $rt = $db->table('sup_retencoes')->where('contrato_id', $cA)->where('tipo', 'RETENCAO')->first();
    t('retencao registrada no livro com chave unica', $rt && abs((float) $rt->valor - 495) < 0.005 && $rt->chave === 'RT' . $cA . '-1' && (int) $rt->parcela_ordem === 1);
    t('liberar de novo nao duplica (idempotente) e informa o titulo existente', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Servicos iniciados no canteiro, ordem de servico assinada']); }), 'já foi liberada') !== false && (int) $db->table('fluxo')->count() === $nF + 1 && (int) $db->table('sup_retencoes')->where('contrato_id', $cA)->count() === 1);
    $fi->liberarParcela($id, $cA, 2, ['condicao_cumprida' => 'Medicao de 50% do avanco fisico atestada', 'vencimento' => date('Y-m-d', strtotime('+45 days'))]);
    t('vencimento informado na liberacao vale para o titulo', substr($db->table('fluxo')->where('N', $PA()[1]->fluxo_n)->value('DataVenc'), 0, 10) === date('Y-m-d', strtotime('+45 days')) && abs((float) $PA()[1]->valor_liquido - 12540) < 0.005);
    t('retencao ainda nao liberada com parcela pendente', erro(function () use ($fi, $id, $cA) { $fi->liberarRetencao($id, $cA, ['valor' => '10', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'Ainda ha parcela prevista']); }) !== null);
    $fi->liberarParcela($id, $cA, 3, ['condicao_cumprida' => 'Termo de recebimento provisorio assinado']);
    $sr = $fi->saldoRetencao($cA);
    t('retencao total = 5% do contrato (1.650) e saldo igual', abs($sr['retido'] - 1650) < 0.005 && abs($sr['saldo'] - 1650) < 0.005 && abs($PA()->sum('valor_liquido') - 31350) < 0.005);

    echo "\n[painel, previsao e sincronizacao de pagamentos]\n";
    $pn = $fi->painel($id); $c0 = $pn['contratos'][0];
    t('painel: contratado 33.000, liberado 33.000, a pagar 31.350, retido 1.650, previsto 0', abs($pn['totais']['contratado'] - 33000) < 0.01 && abs($pn['totais']['liberado'] - 33000) < 0.01 && abs($pn['totais']['a_pagar'] - 31350) < 0.01 && abs($pn['totais']['retido'] - 1650) < 0.01 && abs($pn['totais']['previsto']) < 0.01 && abs($c0['retencao']['saldo'] - 1650) < 0.01);
    t('fluxo mensal por vencimento com a pagar', count($pn['fluxo_mensal']) >= 2 && abs(array_sum(array_column($pn['fluxo_mensal'], 'a_pagar')) - 31350) < 0.01);
    $como(1);
    t('sincronizar sem baixas no financeiro nao muda nada', $fi->sincronizar($id)['baixados'] === 0);
    $db->table('fluxo')->where('N', $PA()[0]->fluxo_n)->update(['DataPagto' => $hoje, 'ValorPagto' => -9405]);
    $s = $fi->sincronizar($id); $pp = $PA()[0];
    t('pagamento no financeiro vira parcela PAGA (valor, data)', $s['baixados'] === 1 && $pp->situacao === 'PAGA' && abs((float) $pp->valor_pago - 9405) < 0.005 && $pp->pago_em === $hoje, $s['message']);
    t('sincronizar de novo e idempotente', $fi->sincronizar($id)['baixados'] === 0);
    $pn = $fi->painel($id);
    t('painel passa a mostrar pago 9.405 e a pagar 21.945', abs($pn['totais']['pago'] - 9405) < 0.01 && abs($pn['totais']['a_pagar'] - 21945) < 0.01);
    t('parcela paga nao pode ser liberada de novo', erro(function () use ($fi, $id, $cA) { $fi->liberarParcela($id, $cA, 1, ['condicao_cumprida' => 'Tentando liberar parcela ja paga']); }) !== null);
    $como($u2);
    t('sem a permissao sincronizar_financeiro recusado', erro(function () use ($fi, $id) { $fi->sincronizar($id); }) !== null);
    $como(1);

    echo "\n[liberacao da retencao]\n";
    $como($u2);
    t('quem preparou o contrato nao libera a retencao (segregacao)', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarRetencao($id, $cA, ['valor' => '1650', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'Termo de recebimento definitivo']); }), 'segregação') !== false);
    $como($u3);
    t('sem alcada de liberacao de retencao recusado', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarRetencao($id, $cA, ['valor' => '1650', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'Termo de recebimento definitivo']); }), 'alçada') !== false);
    $como(1); $al->salvar($id, ['tipo_operacao' => 'LIBERACAO_RETENCAO', 'usuario_id' => $u3, 'limite' => '5000']); $como($u3);
    t('valor acima do saldo retido recusado', strpos((string) erro(function () use ($fi, $id, $cA) { $fi->liberarRetencao($id, $cA, ['valor' => '2000', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'Termo de recebimento definitivo']); }), 'saldo retido') !== false);
    t('motivo curto e vencimento invalido recusados', erro(function () use ($fi, $id, $cA) { $fi->liberarRetencao($id, $cA, ['valor' => '100', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'x']); }) !== null && erro(function () use ($fi, $id, $cA) { $fi->liberarRetencao($id, $cA, ['valor' => '100', 'vencimento' => 'xx', 'motivo' => 'Termo de recebimento definitivo']); }) !== null);
    $r = $fi->liberarRetencao($id, $cA, ['valor' => '1.000,00', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'Termo de recebimento definitivo da obra assinado']);
    $rl = $db->table('sup_retencoes')->where('contrato_id', $cA)->where('tipo', 'LIBERACAO')->first(); $fxr = $db->table('fluxo')->where('N', $rl->fluxo_n)->first();
    t('liberacao parcial de R$ 1.000: titulo DEBITO no fluxo e saldo 650', $rl->chave === 'RL' . $cA . '-1' && $fxr->Tipo === 'DÉBITO' && abs((float) $fxr->Valor + 1000) < 0.005 && $fxr->Dpl === 'RL' . $cA . '/1' && abs($fi->saldoRetencao($cA)['saldo'] - 650) < 0.005, $r['message']);
    $fi->liberarRetencao($id, $cA, ['valor' => '650', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'Saldo final da retencao liberado no encerramento']);
    t('saldo zerado e nova liberacao recusada', abs($fi->saldoRetencao($cA)['saldo']) < 0.005 && erro(function () use ($fi, $id, $cA) { $fi->liberarRetencao($id, $cA, ['valor' => '1', 'vencimento' => date('Y-m-d', strtotime('+30 days')), 'motivo' => 'Retencao ja totalmente liberada']); }) !== null);
    $como(1);

    echo "\n[aditivo depois da liberacao]\n";
    $itR = $db->table('sup_contrato_itens')->where('contrato_id', $cA)->where('descricao', 'like', 'Reboco%')->first(); $itA = $db->table('sup_contrato_itens')->where('contrato_id', $cA)->where('descricao', 'like', 'Alvenaria%')->first();
    $adit = function ($tipo, $delta, $item, $extra = []) use ($ct, $id, $cA, $db, $hoje) { $a = $ct->criarAditivo($id, $cA, ['tipo' => 'VALOR', 'motivo' => 'Aditivo de teste financeiro', 'delta_valor' => $delta, 'contrato_item_id' => $item->id] + $extra); $ct->acaoAditivo($id, $a, 'enviar_aprovacao'); $ct->acaoAditivo($id, $a, 'aprovar', ['parecer' => 'Aprovado no teste financeiro']); $ct->acaoAditivo($id, $a, 'gerar_termo'); foreach ($db->table('sup_contrato_assinaturas')->where('aditivo_id', $a)->get() as $s) { $ct->registrarAssinatura($id, $s->id, arq('a' . $s->id . '.pdf', 'a' . $s->id), $hoje); } return $a; };
    $aR = $adit('VALOR', '-1000', $itA);
    t('reducao que so poderia sair de parcelas ja liberadas e bloqueada', strpos((string) erro(function () use ($ct, $id, $aR) { $ct->acaoAditivo($id, $aR, 'aplicar'); }), 'não liberadas') !== false && abs((float) $db->table('sup_contratos')->where('id', $cA)->value('valor') - 33000) < 0.01);
    $aA = $adit('VALOR', '500', $itR, ['vencimento_parcela' => date('Y-m-d', strtotime('+140 days'))]); $ct->acaoAditivo($id, $aA, 'aplicar');
    $p4 = $PA()[3];
    t('acrescimo do aditivo vira parcela nova PREVISTA, ainda sem titulo', (int) $p4->ordem === 4 && $p4->situacao === 'PREVISTA' && !$p4->fluxo_n && abs((float) $p4->valor - 500) < 0.005 && (int) $p4->aditivo_id === $aA);
    $como($u3); $fi->liberarParcela($id, $cA, 4, ['condicao_cumprida' => 'Area adicional de reboco medida e aceita']); $como(1);
    $p4 = $PA()[3];
    t('parcela do aditivo liberada: retencao de 5% (25) e titulo liquido de 475', abs((float) $p4->retencao_valor - 25) < 0.005 && abs((float) $p4->valor_liquido - 475) < 0.005 && $p4->situacao === 'LIBERADA' && abs($fi->saldoRetencao($cA)['saldo'] - 25) < 0.005);

    echo "\n[pedidos: leitura do recebido e das notas no financeiro]\n";
    $pedId = (int) $db->table('pedido')->insertGetId(['solicitacao_compra_id' => null, 'fornecedor_id' => $fA, 'id_centro_custo' => 2903, 'id_conta' => $conta, 'nr_pedido' => 'TESTE-FIN-1', 'data_pedido' => $hoje, 'status' => 'ABERTO', 'total' => 300, 'created_at' => now(), 'updated_at' => now()]);
    $piId = (int) $db->table('pedido_items')->insertGetId(['pedido_id' => $pedId, 'descricao' => 'Cimento', 'und' => 'UN', 'quantidade' => 10, 'valor_unitario' => 30, 'valor_total' => 300, 'quantidade_recebida' => 4, 'quantidade_saldo' => 6, 'created_at' => now(), 'updated_at' => now()]);
    $db->table('pedido_recebimentos')->insert(['pedido_id' => $pedId, 'pedido_item_id' => $piId, 'nfc_id' => 777777, 'qtd_pedida' => 10, 'qtd_saldo_anterior' => 10, 'qtd_nota' => 4, 'qtd_saldo_posterior' => 6, 'created_at' => now(), 'updated_at' => now()]);
    $db->table('fluxo')->insert(['id_nfc' => 777777, 'Dpl' => 'NF777', 'Fornecedor' => $fA, 'Desp' => $conta, 'Valor' => -120, 'DataCom' => $hoje, 'DataVenc' => $hoje, 'DataPagto' => $hoje, 'ValorPagto' => -120, 'CodCa' => 2903, 'Tipo' => 'DÉBITO', 'Lanc' => 'CONTA', 'CodSerie' => 1]);
$db->statement('SET FOREIGN_KEY_CHECKS=0');     $db->table('sup_pedidos')->insert(['numero' => 'SUPP-FIN', 'emp_id' => $id, 'cotacao_id' => 1, 'cotacao_fornecedor_id' => 1, 'fornecedor_cli' => $fA, 'fornecedor_nome' => 'Fornecedor X', 'sup_solicitacao_id' => 1, 'situacao' => 'EMITIDO', 'conta_id' => $conta, 'pedido_id' => $pedId, 'nr_pedido' => 'TESTE-FIN-1', 'total' => 300, 'created_at' => now(), 'updated_at' => now()]); $db->statement('SET FOREIGN_KEY_CHECKS=1');
$db->statement('SET FOREIGN_KEY_CHECKS=0');     $db->table('sup_pedido_itens')->insert(['pedido_id' => $db->table('sup_pedidos')->where('numero', 'SUPP-FIN')->value('id'), 'cotacao_item_id' => 0, 'sol_item_id' => 0, 'chave' => 'x', 'descricao' => 'Cimento', 'unidade' => 'UN', 'quantidade' => 10, 'vlr_unit' => 30, 'valor_total' => 300, 'orcado_valor' => 0, 'pedido_item_id' => $piId, 'quantidade_recebida' => 4]); $db->statement('SET FOREIGN_KEY_CHECKS=1');
    $pf = collect($fi->painel($id)['pedidos'])->firstWhere('numero', 'SUPP-FIN');
    t('pedido emitido: recebido 120 (4 x 30), 1 nota, 1 titulo de R$ 120 ja pago', abs($pf['recebido'] - 120) < 0.01 && $pf['notas'] === 1 && $pf['titulos'] === 1 && abs($pf['titulos_valor'] - 120) < 0.01 && abs($pf['pago'] - 120) < 0.01);

    echo "\n[consulta e auditoria]\n";
    $dd = $co->detalhe($id);
    t('detalhe traz financeiro, parcelas com situacao e KPIs de a pagar e retido', isset($dd['financeiro']['totais']['a_pagar'], $dd['kpis']['a_pagar'], $dd['kpis']['retido']) && count($dd['financeiro']['contratos'][0]['parcelas']) === 4 && $dd['financeiro']['contratos'][0]['parcelas'][0]->situacao === 'PAGA');
    t('trilha: liberacoes de parcela e de retencao com usuario e condicao como justificativa', $db->table('sup_historicos')->where('acao', 'CONTRATO: PARCELA LIBERADA E TÍTULO LANÇADO')->whereNotNull('justificativa')->whereNotNull('usuario')->count() === 4 && $db->table('sup_historicos')->where('acao', 'CONTRATO: RETENÇÃO LIBERADA E TÍTULO LANÇADO')->count() === 2 && $db->table('sup_historicos')->where('acao', 'FINANCEIRO: PAGAMENTOS SINCRONIZADOS')->exists());
    t('titulos gerados no fluxo no total: 4 parcelas + 2 liberacoes de retencao', (int) $db->table('fluxo')->where('N', '>', $maxFluxo)->where(function ($w) { $w->where('Dpl', 'like', 'SC%')->orWhere('Dpl', 'like', 'RL%'); })->count() === 6);
    @file_put_contents(__DIR__ . '/sup5_det.json', json_encode($dd, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$db->table('pedido_recebimentos')->where('id', '>', $maxRec)->delete(); $db->table('pedido_items')->where('id', '>', $maxPit)->delete(); $db->table('pedido')->where('id', '>', $maxPed)->delete();
$lf = $db->table('fluxo')->where('N', '>', $maxFluxo)->count();
$ap = 0; foreach (array_diff($disco->exists('empreendimentos/financeiro') ? $disco->allFiles('empreendimentos/financeiro') : [], $antesR) as $n) { $disco->delete($n); $ap++; }
$db->table('cli')->where('Cod', '>', $maxCod)->where('Razao', 'like', 'Empreiteira Teste%')->delete();
echo "\nresultado: $ok ok, $f falha(s); fluxo restante=$lf arquivos limpos=$ap; sup_retencoes=" . $db->table('sup_retencoes')->count() . "\n";
