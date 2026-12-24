<?php
// Etapa Compra de um terreno ja ligado a um centro de custo que JA tem os lancamentos da aquisicao (Lugano, ca 2014):
// a conclusao nao pode gerar lancamentos no fluxo (duplicaria R$ 8.150.000). Tambem prova que a aquisicao nova comum continua gerando.
// SO roda em COPIA ISOLADA (nome com "smoke") com a migration 2026_12_31_100000 aplicada:
// DB_DATABASE_FINANCEIRO=werk_smoke_terreno_YYYYMMDD php tests/Smoke/terreno_compra_vinculada.php
// Bloco A (vinculado) roda numa transacao desfeita e prova que o legado MyISAM fica identico. Bloco B/C grava no fluxo da COPIA (MyISAM, sem rollback) e so conta linhas.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Terreno\TerrenoException; use App\Services\Terreno\TerrenoService; use App\Services\Terreno\TerrenoFechamentoService;
use App\Services\Empreendimento\EmpreendimentoService;

config(['terreno.administradores' => [1], 'empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke.\n"); exit(2); }
if (!$db->getSchemaBuilder()->hasColumn('terreno_oportunidades', 'modalidade')) { fwrite(STDERR, "RECUSADO: migration 2026_12_31_100000 ausente.\n"); exit(2); }
echo 'base: ' . $db->getDatabaseName() . "\n";
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }

$ts = new TerrenoService(); $fe = new TerrenoFechamentoService();
$tipo = (array) config('terreno.tipos_preco'); $tipo = $tipo[0] ?? 'PARCELA';
$myisam = ['fluxo', 'cli', 'ca', 'reservas', 'rec_parcelas'];
$ret = function () use ($db, $myisam) { $r = []; foreach ($myisam as $t) { $r[$t] = [(int) $db->table($t)->count(), (string) $db->selectOne("checksum table `$t`")->Checksum]; } return $r; };

/** Aquisicao nova pronta para a etapa Compra: contrato assinado, 2 pagamentos que fecham o valor, escritura/registro/imissao, documentos ok. */
function preparar($db, $ts, $nome, $caCod, $propComCli) {
    global $tipo;
    $id = (int) $ts->criar(['nome' => $nome, 'municipio' => 'Rio do Sul', 'uf' => 'SC', 'area_total' => '1.000,00', 'valor_pedido' => '1.000.000,00'])['id'];
    $db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => 'FECHAMENTO', 'ca_cod' => $caCod ?: null]);
    $db->table('terreno_contratos')->insert(['oportunidade_id' => $id, 'valor' => 1000000, 'status' => 'ASSINADO', 'data_assinatura' => '2025-03-27', 'created_at' => now(), 'updated_at' => now()]);
    foreach ([[400000, '2025-04-04'], [600000, '2025-05-04']] as $p) {
        $db->table('terreno_pagamentos')->insert(['oportunidade_id' => $id, 'tipo' => $tipo, 'valor' => $p[0], 'vencimento' => $p[1], 'status' => 'PLANEJADO', 'created_at' => now(), 'updated_at' => now()]);
    }
    $db->table('terreno_fechamento')->insert(['oportunidade_id' => $id, 'escritura_data' => '2025-03-27', 'registro_data' => '2025-04-10', 'registro_matricula' => '63752', 'imissao_data' => '2025-04-12', 'created_at' => now(), 'updated_at' => now()]);
    $db->table('terreno_documentos')->where('oportunidade_id', $id)->where('bloqueador', 1)->update(['situacao' => 'Recebido']);
    $db->table('terreno_proprietarios')->insert(['oportunidade_id' => $id, 'nome' => 'Proprietario de teste', 'percentual' => 100, 'principal' => 1, 'cli_cod' => $propComCli ? 1828 : null, 'created_at' => now(), 'updated_at' => now()]);
    return $id;
}

$ret0 = $ret(); $caN0 = $db->table('ca')->count();
$leg = $fe->lancamentosAquisicao(2014);
echo "\n[A. terreno ligado ao centro 2014 (Lugano), que ja tem os lancamentos]\n";
t('lancamentosAquisicao(2014): 9 lancamentos, R$ 8.150.000,00', $leg['n'] === 9 && abs($leg['v'] - 8150000) < 0.01, $leg['n'] . ' / ' . $leg['v']);
$db->beginTransaction();
try {
    // proprietario SEM cadastro em cli: no modo vinculado isso nao pode bloquear (nao ha contas a pagar a gerar)
    $a = preparar($db, $ts, 'Lugano vinculado (smoke)', 2014, false);
    $cv = $ts->detalhe($a)['centro_vinculado'];
    t('detalhe(): centro_vinculado traz codigo, nome, lancamentos, total e sem_geracao = true', $cv && $cv['cod'] === 2014 && $cv['nome'] === 'LUGANO' && $cv['lancamentos'] === 9 && $cv['sem_geracao'] === true && abs($cv['total'] - 8150000) < 0.01, json_encode($cv));
    $pend = $fe->pendenciasConclusao($a);
    t('pendencias: nao exige pagamentos para gerar nem proprietario em cli', $pend === [], implode(' | ', $pend));
    $r = $fe->concluir($a, ['ca_cod' => 9999, 'criar_empreendimento' => 1, 'conta_id' => 0, 'nome_empreendimento' => 'NAO DEVE CRIAR']);
    $o = $db->table('terreno_oportunidades')->where('id', $a)->first();
    t('concluir(): modo VINCULADO_AO_LEGADO, 0 lancamentos', $r['modo'] === 'VINCULADO_AO_LEGADO' && $r['lancamentos'] === 0, json_encode($r));
    t('concluir(): ignora o centro e o "criar empreendimento" informados: fica no 2014', (int) $o->ca_cod === 2014 && $o->status === 'CONCLUIDA' && $db->table('ca')->count() === $caN0);
    t('concluir(): nenhuma linha nova no fluxo; legado identico', $ret() === $ret0);
    t('concluir(): pagamentos marcados VINCULADO e sem fluxo_id', $db->table('terreno_pagamentos')->where('oportunidade_id', $a)->where('status', 'VINCULADO')->whereNull('fluxo_id')->count() === 2 && $db->table('terreno_pagamentos')->where('oportunidade_id', $a)->where('status', '<>', 'VINCULADO')->count() === 0);
    $at = $db->table('terreno_ativos')->where('oportunidade_id', $a)->first();
    t('concluir(): ativo Terreno criado no centro 2014 com o valor do contrato', $at && (int) $at->ca_cod === 2014 && abs((float) $at->valor_aquisicao - 1000000) < 0.001 && $at->status === 'ATIVO');
    $h = $db->table('terreno_historicos')->where('oportunidade_id', $a)->where('acao', 'AQUISIÇÃO CONCLUÍDA')->first();
    $hn = json_decode($h->dados_novos, true);
    t('historico: modo, 0 lancamentos no financeiro e quantos o centro ja tinha', $hn['modo'] === 'VINCULADO_AO_LEGADO' && $hn['lancamentos_no_financeiro'] === 0 && $hn['ja_existentes_no_centro']['n'] === 9, json_encode($hn['ja_existentes_no_centro']));
    $e = erro(function () use ($fe, $a) { $fe->concluir($a, []); });
    t('concluir de novo: recusado', $e !== null, $e ?? '');
    $cv2 = $ts->detalhe($a)['centro_vinculado'];
    t('depois de concluida, centro_vinculado.sem_geracao continua true (esconde o "Converter")', $cv2 && $cv2['sem_geracao'] === true);
    $e = erro(function () use ($fe, $a) { $fe->converter($a, null); });
    t('converter() recusado: usar "Constituir empreendimento"', $e !== null && strpos($e, 'Constituir empreendimento') !== false && $db->table('ca')->count() === $caN0, $e ?? '');
    // o 2014 ja esta vinculado a um terreno da propria copia (pratica de tela): libera so para este teste
    $db->table('terreno_oportunidades')->where('id', '<>', $a)->where('ca_cod', 2014)->update(['ca_cod' => null]);
    $em = (new EmpreendimentoService())->constituir($a);
    $emp = $db->table('emp_empreendimentos')->where('id', $em['id'])->first();
    t('constituir(): empreendimento nasce no centro 2014, ligado ao terreno', (int) $emp->ca_cod === 2014 && (int) $emp->oportunidade_id === $a, $emp->codigo);
    t('legado identico depois de tudo', $ret() === $ret0);
    // centro com lancamentos mas escolhido so na conclusao (sem vinculo previo): comportamento antigo preservado, mas o guard nao se aplica
    $b = preparar($db, $ts, 'Sem vinculo (smoke)', 0, true);
    t('terreno sem centro vinculado: centro_vinculado = null', $ts->detalhe($b)['centro_vinculado'] === null);
} catch (\Throwable $e) {
    $f++; echo '  FALHA excecao: ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}
$db->rollBack();
t('rollback: terrenos criados pelo smoke nao ficaram', $db->table('terreno_oportunidades')->where('nome', 'like', '%(smoke)')->count() === 0);
t('legado ainda identico apos o rollback', $ret() === $ret0);

echo "\n[B e C. centro SEM lancamentos de aquisicao: a conclusao gera no fluxo como sempre (grava no fluxo da COPIA)]\n";
$contas = array_map('intval', (array) config('terreno.regularizacao.contas_aquisicao'));
$livre = $db->table('ca')->where('tipo_ca', 'D')->whereNotIn('Cod', $db->table('terreno_oportunidades')->whereNotNull('ca_cod')->select('ca_cod'))
    ->whereNotIn('Cod', function ($q) use ($contas) { $q->select('CodCa')->from('fluxo')->whereIn('Desp', $contas); })->orderBy('Cod')->value('Cod');
$conta = (int) $db->table('conta')->orderBy('Cod')->value('Cod');
t('existe um centro de obra sem lancamentos de aquisicao e uma conta para o teste', $livre && $conta, "centro $livre, conta $conta");
$db->beginTransaction();
try {
    $n0 = $db->table('fluxo')->count();
    // B: ligado previamente, centro sem lancamentos -> gera no centro vinculado (e nao no que veio no formulario)
    $b = preparar($db, $ts, 'Ligado sem lancamentos (smoke)', (int) $livre, true);
    $cvb = $ts->detalhe($b)['centro_vinculado'];
    t('B detalhe(): sem_geracao = false (o centro nao tem lancamentos)', $cvb && $cvb['lancamentos'] === 0 && $cvb['sem_geracao'] === false);
    $rb = $fe->concluir($b, ['ca_cod' => 2014, 'conta_id' => $conta]);
    $ids = $db->table('terreno_pagamentos')->where('oportunidade_id', $b)->whereNotNull('fluxo_id')->pluck('fluxo_id')->all();
    t('B concluir(): gerou 2 lancamentos, no centro vinculado e nao no 2014', $rb['modo'] === 'GERADO_NO_FLUXO' && $rb['lancamentos'] === 2 && count($ids) === 2 && $db->table('fluxo')->whereIn('N', $ids)->where('CodCa', $livre)->count() === 2);
    // C: aquisicao comum, sem vinculo previo -> escolhe o centro na conclusao, como antes
    $c = preparar($db, $ts, 'Aquisicao comum (smoke)', 0, true);
    $rc = $fe->concluir($c, ['ca_cod' => (int) $livre, 'conta_id' => $conta]);
    $idc = $db->table('terreno_pagamentos')->where('oportunidade_id', $c)->whereNotNull('fluxo_id')->pluck('fluxo_id')->all();
    t('C concluir(): aquisicao comum gera 2 lancamentos no centro escolhido (comportamento antigo)', $rc['modo'] === 'GERADO_NO_FLUXO' && $rc['lancamentos'] === 2 && count($idc) === 2 && $db->table('terreno_pagamentos')->where('oportunidade_id', $c)->where('status', 'GERADO')->count() === 2);
    $e = erro(function () use ($fe, $c) { $fe->converter($c, null); });
    t('C converter(): continua permitido na aquisicao comum (nao e bloqueado pelo novo guard)', $e === null || strpos((string) $e, 'vinculada ao centro de custo') === false, $e ?? 'convertido');
    echo '  linhas novas no fluxo da COPIA: ' . ($db->table('fluxo')->count() - $n0) . " (4 de teste esperadas)\n";
} catch (\Throwable $e) {
    $f++; echo '  FALHA excecao: ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}
$db->rollBack();
t('rollback InnoDB: terrenos de teste nao ficaram', $db->table('terreno_oportunidades')->where('nome', 'like', '%(smoke)')->count() === 0);
echo "\nRESULTADO: $ok ok, $f falhas\n";
exit($f ? 1 : 0);
