<?php
// Suprimentos etapa 1: plano de compras do orcamento aprovado e solicitacoes. Tudo em transacao desfeita; legado MyISAM limpo manualmente.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Suprimentos\SupPlanoService; use App\Services\Suprimentos\SupSolicitacaoService; use App\Services\Suprimentos\SupConsultaService; use App\Services\Suprimentos\SupPermissao;
use App\Services\Terreno\TerrenoException;

config(['suprimentos.administradores' => [1], 'comercial.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
$id = 0; $emp = null;
$pl = new SupPlanoService(); $so = new SupSolicitacaoService(); $co = new SupConsultaService();
$maxSol = (int) $db->table('solicitacao_compras')->max('id'); $maxIt = (int) $db->table('solicitacao_compra_items')->max('id'); $seqAntes = $db->table('solicitacao_compra_sequencias')->pluck('ultima_sequencia', 'codigo_centro')->all();
$central->beginTransaction(); $db->beginTransaction();
$id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-SUP', 'nome' => 'Empreendimento de teste de Suprimentos', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]); $emp = $db->table('emp_empreendimentos')->where('id', $id)->first();
try {
    $nomes = DB::connection(config('database.default'))->table('users')->join('usuario_base', 'usuario_base.usuario_id', '=', 'users.id')->join('bases', 'bases.id', '=', 'usuario_base.base_id')->where('bases.base', 'financeiro')->where('users.id', '<>', 1)->pluck('users.name', 'users.id')->all();
    $u2 = (int) array_key_first($nomes); $hoje = date('Y-m-d'); $amanha = date('Y-m-d', strtotime('+1 day'));

    echo "[plano de compras]\n";
    t('sem orcamento aprovado nao gera plano', strpos((string) erro(function () use ($pl, $id) { $pl->gerar($id); }), 'orçamento aprovado') !== false);
    $oid = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 1, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'total' => 1000000, 'created_at' => now(), 'updated_at' => now()]);
    t('orcamento sem plano de compras gerado e bloqueado', strpos((string) erro(function () use ($pl, $id) { $pl->gerar($id); }), 'não tem plano de compras') !== false);
    $db->table('orc_orcamentos')->where('id', $oid)->update(['compras_geradas_em' => now()]);
    t('plano de compras vazio no orcamento e bloqueado', strpos((string) erro(function () use ($pl, $id) { $pl->gerar($id); }), 'vazio') !== false);
    $ins = function ($o, $tipo, $prod, $desc, $und, $mes, $liq, $val, $sem = 0) use ($db) { return (int) $db->table('orc_compras')->insertGetId(['orc_id' => $o, 'tipo' => $tipo, 'prod_id' => $prod, 'descricao' => $desc, 'unidade' => $und, 'mes' => $mes, 'qtd_bruta' => $liq, 'qtd_liquida' => $liq, 'valor_estimado' => $val, 'sem_produto' => $sem]); };
    $c1 = $ins($oid, 'MATERIAL', 1, 'CIMENTO VOTORAN 50KG', 'UN', '2027-01', 100, 3500); $c2 = $ins($oid, 'MATERIAL', 4, 'SIKA GROUT 250 - 25KG', 'UN', '2027-02', 40, 2000);
    $c3 = $ins($oid, 'MATERIAL', null, 'Material sem produto', 'UN', '2027-02', 10, 500, 1); $c4 = $ins($oid, 'CONTRATACAO', null, 'Alvenaria — empreiteira', 'M2', '2027-03', 500, 30000); $c5 = $ins($oid, 'MATERIAL', 1, 'Zerado (estoque cobre)', 'UN', '2027-03', 0, 0);
    $p1 = $pl->gerar($id, 'Primeira versao do plano');
    $P1 = $db->table('sup_planos')->where('id', $p1)->first(); $its = $db->table('sup_plano_itens')->where('plano_id', $p1)->get();
    t('plano V1 vigente, com hash, total e itens (linha zerada ignorada)', $P1->versao == 1 && $P1->situacao === 'VIGENTE' && strlen($P1->hash_conteudo) === 64 && (int) $P1->itens_qtd === 4 && (int) $P1->itens_ignorados === 1 && abs((float) $P1->total_estimado - 36000) < 0.01);
    t('itens com chave estavel e quantidade orcada', $its->count() === 4 && $its->every(function ($i) { return strlen($i->chave) === 40; }) && abs((float) $its->firstWhere('prod_id', 1)->qtd_orcada - 100) < 0.0001);
    t('gerar de novo sem mudanca no orcamento e recusado', strpos((string) erro(function () use ($pl, $id) { $pl->gerar($id); }), 'já reflete') !== false);
    t('historico registra a geracao', $db->table('sup_historicos')->where('entidade', 'PLANO')->where('entidade_id', $p1)->where('acao', 'PLANO DE COMPRAS GERADO')->exists());

    echo "\n[solicitacoes e saldo]\n";
    $it = function ($pid, $prod = null, $desc = null) use ($db) { $q = $db->table('sup_plano_itens')->where('plano_id', $pid); if ($prod) { $q->where('prod_id', $prod); } if ($desc) { $q->where('descricao', 'like', $desc . '%'); } return $q->first(); };
    $cim = $it($p1, 1, 'CIMENTO'); $sik = $it($p1, 4); $sem = $it($p1, null, 'Material sem'); $ctr = $it($p1, null, 'Alvenaria');
    $base = ['plano_id' => $p1, 'data_necessidade' => $amanha, 'obs' => 'Teste'];
    t('sem itens recusado', erro(function () use ($so, $id, $base) { $so->criar($id, $base + ['itens' => []]); }) !== null);
    t('data de necessidade passada recusada', erro(function () use ($so, $id, $base, $cim) { $so->criar($id, ['data_necessidade' => '2020-01-01', 'itens' => [['plano_item_id' => $cim->id, 'quantidade' => '10']]] + $base); }) !== null);
    t('servico (contratacao) nao vira solicitacao de compra', strpos((string) erro(function () use ($so, $id, $base, $ctr) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $ctr->id, 'quantidade' => '10']]]); }), 'contratos') !== false);
    t('material sem produto vinculado recusado', strpos((string) erro(function () use ($so, $id, $base, $sem) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $sem->id, 'quantidade' => '1']]]); }), 'sem produto') !== false);
    t('quantidade zero recusada', erro(function () use ($so, $id, $base, $cim) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '0']]]); }) !== null);
    t('item repetido recusado', erro(function () use ($so, $id, $base, $cim) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '1'], ['plano_item_id' => $cim->id, 'quantidade' => '2']]]); }) !== null);
    t('item de outro plano recusado', erro(function () use ($so, $id, $base) { $so->criar($id, $base + ['itens' => [['plano_item_id' => 99999999, 'quantidade' => '1']]]); }) !== null);
    $s1 = $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '30'], ['plano_item_id' => $sik->id, 'quantidade' => '10,5']]]);
    $S1 = $db->table('sup_solicitacoes')->where('id', $s1)->first(); $L1 = $db->table('solicitacao_compras')->where('id', $S1->solicitacao_id)->first(); $LI = $db->table('solicitacao_compra_items')->where('solicitacao_compra_id', $L1->id)->orderBy('id')->get();
    t('solicitacao nasce em sup_* com numeracao propria (S{centro}/seq) e a copia legada fica SOLICITADO', $S1->atendimento === 'PENDENTE' && strpos($S1->numero, 'S' . $emp->ca_cod . '/') === 0 && $S1->data_necessidade === $amanha && $L1->status === 'SOLICITADO' && $L1->nr_solicitacao === $S1->numero && $L1->codigo_centro === null && $L1->sequencia_centro === null && (int) $L1->id_centro_custo === (int) $emp->ca_cod && (int) $L1->usuario_id === 1, $S1->numero);
    t('itens legados PENDENTE com produto, quantidade e saldo', $LI->count() === 2 && $LI->every(function ($i) { return $i->status === 'PENDENTE' && abs((float) $i->quantidade - (float) $i->quantidade_saldo) < 0.0001 && $i->produto_id; }) && abs((float) $LI[1]->quantidade - 10.5) < 0.0001);
    t('vinculo sup_solicitacoes e itens', $S1->situacao === 'ATIVA' && (int) $S1->excedente === 0 && $S1->numero === $L1->nr_solicitacao && $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $s1)->count() === 2);
    $pls = $pl->listar($id); $ci = collect($pls[0]->itens)->firstWhere('prod_id', 1);
    t('saldo do plano cai pelo solicitado', abs($ci->solicitado - 30) < 0.0001 && abs($ci->saldo - 70) < 0.0001);
    $s2 = $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '20']]]);
    $seq = function ($n) { return (int) substr($n, strrpos($n, '/') + 1); }; t('numeracao sequencial propria por empreendimento (nao usa a sequencia do cadastro antigo)', $seq($db->table('sup_solicitacoes')->where('id', $s2)->value('numero')) === $seq($S1->numero) + 1 && (int) $db->table('sup_sequencias')->where('emp_id', $id)->where('tipo', 'SOLICITACAO')->value('ultima_sequencia') === $seq($S1->numero) + 1);

    echo "\n[excedente e permissoes]\n";
    $central->table('menu_usuario')->insert(['usuarioId' => $u2, 'menuId' => $central->table('menu')->where('rota', 'sup.index')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
    $perm = function ($acoes, $lim = null) use ($db, $u2) { $db->table('sup_permissoes')->where('usuario_id', $u2)->delete(); foreach ($acoes as $a) { $db->table('sup_permissoes')->insert(['usuario_id' => $u2, 'acao' => $a, 'valor_limite' => $a === 'autorizar_excedente' ? $lim : null, 'created_at' => now(), 'updated_at' => now()]); } SupPermissao::limpar(); };
    $perm(['visualizar']); Auth::loginUsingId($u2); SupPermissao::limpar();
    t('sem a permissao solicitar nada e criado', erro(function () use ($so, $id, $base, $cim) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '1']]]); }) !== null);
    t('sem planejar_compras nao gera plano', erro(function () use ($pl, $id) { $pl->gerar($id); }) !== null);
    $perm(['visualizar', 'solicitar']);
    t('saldo restante 50: pedir 60 sem autorizar_excedente e recusado', strpos((string) erro(function () use ($so, $id, $base, $cim) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '60']]]); }), 'autorizar excedente') !== false);
    $perm(['visualizar', 'solicitar', 'autorizar_excedente'], 10);
    t('excedente acima do limite de 10% do orcado recusado (pedir 70 = 20% a mais)', strpos((string) erro(function () use ($so, $id, $base, $cim) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '70', ]], 'justificativa' => 'Reposicao de perda na obra']); }), 'limite') !== false);
    t('excedente dentro do limite exige justificativa', strpos((string) erro(function () use ($so, $id, $base, $cim) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '55']]]); }), 'justificativa') !== false);
    $s3 = $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '55']], 'justificativa' => 'Reposicao de perda na concretagem']);
    $S3 = $db->table('sup_solicitacoes')->where('id', $s3)->first(); $I3 = $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $s3)->first();
    t('excedente autorizado fica marcado, com quantidade excedente e justificativa', (int) $S3->excedente === 1 && abs((float) $I3->excedente_qtd - 5) < 0.0001 && strpos($S3->justificativa, 'concretagem') !== false);
    t('trilha marca solicitacao com excedente', $db->table('sup_historicos')->where('entidade_id', $s3)->where('acao', 'SOLICITAÇÃO CRIADA COM EXCEDENTE')->whereNotNull('justificativa')->exists());
    // acesso por empreendimento
$db->statement('SET FOREIGN_KEY_CHECKS=0');     $db->table('sup_acessos')->insert(['usuario_id' => $u2, 'emp_id' => 999999, 'created_at' => now(), 'updated_at' => now()]); SupPermissao::limpar(); $db->statement('SET FOREIGN_KEY_CHECKS=1');
    t('usuario sem acesso ao empreendimento e bloqueado', erro(function () use ($so, $id, $base, $cim) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '1']]]); }) !== null && erro(function () use ($co, $id) { $co->detalhe($id); }) !== null);
    $db->table('sup_acessos')->where('usuario_id', $u2)->delete(); Auth::loginUsingId(1); SupPermissao::limpar();

    echo "\n[nova versao do plano mantem o saldo]\n";
    $db->table('orc_compras')->where('id', $c1)->update(['qtd_liquida' => 120, 'valor_estimado' => 4200]); $db->table('orc_orcamentos')->where('id', $oid)->update(['situacao' => 'SUPERADO']);
    $o2 = (int) $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 2, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'total' => 1100000, 'compras_geradas_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    foreach ($db->table('orc_compras')->where('orc_id', $oid)->get() as $x) { $db->table('orc_compras')->insert(['orc_id' => $o2, 'tipo' => $x->tipo, 'prod_id' => $x->prod_id, 'descricao' => $x->descricao, 'unidade' => $x->unidade, 'mes' => $x->mes, 'qtd_bruta' => $x->qtd_bruta, 'qtd_liquida' => $x->qtd_liquida, 'valor_estimado' => $x->valor_estimado, 'sem_produto' => $x->sem_produto]); }
    $itensV1 = $db->table('sup_plano_itens')->where('plano_id', $p1)->orderBy('id')->get(['chave', 'qtd_orcada', 'valor_estimado'])->toJson();
    $p2 = $pl->gerar($id, 'Orcamento V2 aprovado');
    t('plano V2 vigente e V1 superado (sem alterar seus itens)', $db->table('sup_planos')->where('id', $p2)->value('versao') == 2 && $db->table('sup_planos')->where('id', $p1)->value('situacao') === 'SUPERADO' && $db->table('sup_plano_itens')->where('plano_id', $p1)->orderBy('id')->get(['chave', 'qtd_orcada', 'valor_estimado'])->toJson() === $itensV1);
    $pls = $pl->listar($id); $v2 = collect($pls)->firstWhere('id', $p2); $ci2 = collect($v2->itens)->firstWhere('prod_id', 1);
    t('saldo da V2 considera o ja solicitado na V1 (30+20+55 = 105 de 120)', abs($ci2->solicitado - 105) < 0.0001 && abs($ci2->saldo - 15) < 0.0001);
    t('so o plano vigente aceita solicitacao', strpos((string) erro(function () use ($so, $id, $base, $cim) { $so->criar($id, $base + ['itens' => [['plano_item_id' => $cim->id, 'quantidade' => '1']]]); }), 'plano vigente') !== false);
    $cim2 = $it($p2, 1, 'CIMENTO');
    t('solicitar na V2 dentro do saldo', is_int($so->criar($id, ['plano_id' => $p2, 'data_necessidade' => $amanha, 'itens' => [['plano_item_id' => $cim2->id, 'quantidade' => '15']]])));

    echo "\n[cancelamento]\n";
    t('cancelar sem motivo recusado', erro(function () use ($so, $id, $s1) { $so->cancelar($id, $s1, 'x'); }) !== null);
    $db->table('solicitacao_compras')->where('id', $S1->solicitacao_id)->update(['status' => 'EM ANALISE']);
    t('legado ja em analise nao cancela', strpos((string) erro(function () use ($so, $id, $s1) { $so->cancelar($id, $s1, 'Cancelando depois da analise'); }), 'só se cancela enquanto está SOLICITADO') !== false);
    $db->table('solicitacao_compras')->where('id', $S1->solicitacao_id)->update(['status' => 'SOLICITADO']);
    $db->table('pedido')->insert(['solicitacao_compra_id' => $S1->solicitacao_id, 'id_centro_custo' => $emp->ca_cod, 'id_conta' => 1, 'nr_pedido' => 'TESTE-SUP', 'status' => 'ABERTO', 'created_at' => now(), 'updated_at' => now()]);
    t('solicitacao com pedido nao cancela', strpos((string) erro(function () use ($so, $id, $s1) { $so->cancelar($id, $s1, 'Cancelando com pedido gerado'); }), 'pedido') !== false);
    $db->table('pedido')->where('nr_pedido', 'TESTE-SUP')->delete();
    $antesSaldo = collect($pl->listar($id))->firstWhere('id', $p2); $sAntes = collect($antesSaldo->itens)->firstWhere('prod_id', 4)->saldo;
    $so->cancelar($id, $s1, 'Pedido feito por engano, quantidade errada');
    $L1b = $db->table('solicitacao_compras')->where('id', $S1->solicitacao_id)->first();
    t('cancelada: legado CANCELADO (nao excluido), itens cancelados, motivo e saldo devolvido', $L1b->status === 'CANCELADO' && $L1b->cancelada_em && $db->table('solicitacao_compra_items')->where('solicitacao_compra_id', $L1b->id)->where('status', 'CANCELADO')->count() === 2 && $db->table('sup_solicitacoes')->where('id', $s1)->value('situacao') === 'CANCELADA' && collect(collect($pl->listar($id))->firstWhere('id', $p2)->itens)->firstWhere('prod_id', 4)->saldo > $sAntes);
    t('cancelar de novo recusado', erro(function () use ($so, $id, $s1) { $so->cancelar($id, $s1, 'Tentando cancelar novamente'); }) !== null);
    t('historico do cancelamento com motivo e usuario', $db->table('sup_historicos')->where('acao', 'SOLICITAÇÃO CANCELADA')->where('entidade_id', $s1)->whereNotNull('justificativa')->whereNotNull('usuario')->exists());

    echo "\n[consulta]\n";
    $dd = $co->detalhe($id); $pn = $co->painel(); $emp4 = collect($pn)->firstWhere('id', $id);
    t('detalhe: orcamento, plano vigente, solicitacoes, KPIs e historico', $dd['orcamento']['versao'] === 2 && $dd['plano_vigente'] === $p2 && count($dd['solicitacoes']) === 4 && $dd['kpis']['itens'] === 4 && $dd['kpis']['sem_produto'] === 1 && $dd['kpis']['contratacoes'] === 1 && count($dd['historico']) >= 6 && $dd['kpis']['solicitacoes_ativas'] === 3);
    t('painel: empreendimento com orcamento, plano e solicitacoes ativas', $emp4->orcamento['versao'] === 2 && $emp4->plano['versao'] === 2 && $emp4->solicitacoes === 3 && !$emp4->desatualizado);
    $db->table('orc_orcamentos')->where('id', $o2)->update(['situacao' => 'SUPERADO']); $o3 = $db->table('orc_orcamentos')->insertGetId(['emp_id' => $id, 'versao' => 3, 'pacote_id' => (int) $db->table('prj_pacotes')->insertGetId(['emp_id' => $id, 'versao' => 1, 'data_base' => date('Y-m-d'), 'situacao' => 'LIBERADO', 'created_at' => now(), 'updated_at' => now()]), 'situacao' => 'APROVADO', 'compras_geradas_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    t('orcamento aprovado mais novo marca o plano como desatualizado', collect($co->painel())->firstWhere('id', $id)->desatualizado === true && $co->detalhe($id)['desatualizado'] === true);
    @file_put_contents(__DIR__ . '/sup1_det.json', json_encode($co->detalhe($id), JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
    echo "\n[fonte propria e espelho (etapa 3)]\n";
    $cim2 = $db->table('sup_plano_itens')->where('plano_id', $p2)->where('tipo', 'MATERIAL')->whereNotNull('prod_id')->orderBy('id')->first();
    $s4 = $so->criar($id, array_merge($base, ['plano_id' => $p2]) + ['itens' => [['plano_item_id' => $cim2->id, 'quantidade' => '1']], 'justificativa' => 'Teste do espelho do cadastro antigo']);
    $S4 = $db->table('sup_solicitacoes')->where('id', $s4)->first(); $I4 = $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $s4)->first();
    t('item nasce com saldo proprio (atendida 0, saldo = quantidade)', abs((float) $I4->quantidade_saldo - 1) < 0.0001 && (float) $I4->quantidade_atendida == 0.0 && $I4->situacao === 'PENDENTE');
    $db->table('solicitacao_compra_items')->where('id', $I4->solicitacao_item_id)->update(['quantidade_atendida' => 0.4, 'quantidade_saldo' => 0.6, 'status' => 'PARCIAL']);
    $db->table('solicitacao_compras')->where('id', $S4->solicitacao_id)->update(['status' => 'PARCIAL']);
    $notas = \App\Services\Suprimentos\SupLegadoEspelho::de($db)->reconciliar($s4); $I4b = $db->table('sup_solicitacao_itens')->where('id', $I4->id)->first();
    t('reconciliar adota o atendimento feito na tela antiga', abs((float) $I4b->quantidade_atendida - 0.4) < 0.0001 && abs((float) $I4b->quantidade_saldo - 0.6) < 0.0001 && $I4b->situacao === 'PARCIAL' && $db->table('sup_solicitacoes')->where('id', $s4)->value('atendimento') === 'PARCIAL' && count($notas) === 1, json_encode($notas));
    t('reconciliar de novo nao muda nada (idempotente)', count(\App\Services\Suprimentos\SupLegadoEspelho::de($db)->reconciliar($s4)) === 0);
    t('solicitacao atendida em parte no cadastro antigo nao cancela', strpos((string) erro(function () use ($so, $id, $s4) { $so->cancelar($id, $s4, 'Cancelando depois de atendida em parte'); }), 'só se cancela') !== false);
    $s5 = $so->criar($id, array_merge($base, ['plano_id' => $p2]) + ['itens' => [['plano_item_id' => $cim2->id, 'quantidade' => '1']], 'justificativa' => 'Teste de cancelamento no cadastro antigo']); $S5 = $db->table('sup_solicitacoes')->where('id', $s5)->first();
    $db->table('solicitacao_compras')->where('id', $S5->solicitacao_id)->update(['status' => 'CANCELADO']);
    $n5 = \App\Services\Suprimentos\SupLegadoEspelho::de($db)->reconciliar($s5);
    t('cancelamento feito no cadastro antigo e adotado (sem pedido)', $db->table('sup_solicitacoes')->where('id', $s5)->value('situacao') === 'CANCELADA' && $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $s5)->where('situacao', 'CANCELADO')->count() === 1 && count($n5) === 1);
    config(['suprimentos.espelhar_legado' => false]);
    $s6 = $so->criar($id, array_merge($base, ['plano_id' => $p2]) + ['itens' => [['plano_item_id' => $cim2->id, 'quantidade' => '1']], 'justificativa' => 'Teste sem espelho do cadastro antigo']); $S6 = $db->table('sup_solicitacoes')->where('id', $s6)->first(); $I6 = $db->table('sup_solicitacao_itens')->where('sup_solicitacao_id', $s6)->first();
    t('espelho desligado: solicitacao so em sup_* (sem id legado e sem linha no cadastro antigo)', $S6->solicitacao_id === null && $I6->solicitacao_item_id === null && !$db->table('solicitacao_compras')->where('nr_solicitacao', $S6->numero)->exists());
    t('espelho desligado: numeracao continua a sequencia propria', (int) substr($S6->numero, strrpos($S6->numero, '/') + 1) === (int) substr($S5->numero, strrpos($S5->numero, '/') + 1) + 1);
    $so->cancelar($id, $s6, 'Cancelando solicitacao sem copia no cadastro antigo');
    t('espelho desligado: cancela em sup_* e devolve o saldo', $db->table('sup_solicitacoes')->where('id', $s6)->value('situacao') === 'CANCELADA' && abs((float) $db->table('sup_solicitacao_itens')->where('id', $I6->id)->value('quantidade_saldo')) < 0.0001);
    t('espelho desligado: listar nao quebra e status legado vem vazio', collect($so->listar($id))->firstWhere('id', $s6)->status_legado === null);
    config(['suprimentos.espelhar_legado' => true]);
} catch (\Throwable $e) { $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; if ($e instanceof TerrenoException) echo implode(' | ', $e->erros()) . "\n"; }
Auth::loginUsingId(1);
$central->rollBack(); $db->rollBack();
$ls = $db->table('solicitacao_compra_items')->where('id', '>', $maxIt)->delete(); $lc = $db->table('solicitacao_compras')->where('id', '>', $maxSol)->delete();
foreach ($db->table('solicitacao_compra_sequencias')->get() as $s) { if (!isset($seqAntes[$s->codigo_centro])) { $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $s->codigo_centro)->delete(); } else { $db->table('solicitacao_compra_sequencias')->where('codigo_centro', $s->codigo_centro)->update(['ultima_sequencia' => $seqAntes[$s->codigo_centro]]); } }
echo "\nresultado: $ok ok, $f falha(s); limpeza legado: solicitacoes=$lc itens=$ls; sup_planos=" . $db->table('sup_planos')->count() . " sup_solicitacoes=" . $db->table('sup_solicitacoes')->count() . " orc=" . $db->table('orc_orcamentos')->count() . "\n";
