<?php
// "Converter em empreendimento" de uma aquisicao comum (a que gera lancamentos no fluxo): cria o centro de custo (ca), reaponta os
// lancamentos ainda nao pagos e registra no historico. fluxo e ca sao MyISAM: se algo falhar depois de gravar, o desfazer precisa restaurar.
// SO roda em COPIA ISOLADA (nome com "smoke"). Grava no fluxo e no ca da COPIA (MyISAM, sem rollback) e faz DDL (rename) so nela.
// DB_DATABASE_FINANCEIRO=werk_smoke_terreno_YYYYMMDD php tests/Smoke/terreno_converter.php
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Terreno\TerrenoException; use App\Services\Terreno\TerrenoService; use App\Services\Terreno\TerrenoFechamentoService;

config(['terreno.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke.\n"); exit(2); }
echo 'base: ' . $db->getDatabaseName() . "\n";
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }

$ts = new TerrenoService(); $fe = new TerrenoFechamentoService();
$tipo = (array) config('terreno.tipos_preco'); $tipo = $tipo[0] ?? 'PARCELA';
$contas = array_map('intval', (array) config('terreno.regularizacao.contas_aquisicao'));
$livre = (int) $db->table('ca')->where('tipo_ca', 'D')->whereNotIn('Cod', $db->table('terreno_oportunidades')->whereNotNull('ca_cod')->select('ca_cod'))
    ->whereNotIn('Cod', function ($q) use ($contas) { $q->select('CodCa')->from('fluxo')->whereIn('Desp', $contas); })->orderBy('Cod')->value('Cod');
$conta = (int) $db->table('conta')->orderBy('Cod')->value('Cod');
t('existe centro de obra livre e conta para o teste', $livre && $conta, "centro $livre, conta $conta");

// aquisicao comum concluida (gera 2 lancamentos no centro $livre)
$id = (int) $ts->criar(['nome' => 'Converter (smoke ' . date('His') . ')', 'municipio' => 'Rio do Sul', 'uf' => 'SC', 'area_total' => '1.000,00', 'valor_pedido' => '1.000.000,00'])['id'];
$db->table('terreno_oportunidades')->where('id', $id)->update(['etapa' => 'FECHAMENTO']);
$db->table('terreno_contratos')->insert(['oportunidade_id' => $id, 'valor' => 1000000, 'status' => 'ASSINADO', 'data_assinatura' => '2025-03-27', 'created_at' => now(), 'updated_at' => now()]);
foreach ([[400000, '2027-04-04'], [600000, '2027-05-04']] as $p) { $db->table('terreno_pagamentos')->insert(['oportunidade_id' => $id, 'tipo' => $tipo, 'valor' => $p[0], 'vencimento' => $p[1], 'status' => 'PLANEJADO', 'created_at' => now(), 'updated_at' => now()]); }
$db->table('terreno_fechamento')->insert(['oportunidade_id' => $id, 'escritura_data' => '2025-03-27', 'registro_data' => '2025-04-10', 'registro_matricula' => '63752', 'imissao_data' => '2025-04-12', 'created_at' => now(), 'updated_at' => now()]);
$db->table('terreno_documentos')->where('oportunidade_id', $id)->where('bloqueador', 1)->update(['situacao' => 'Recebido']);
$db->table('terreno_proprietarios')->insert(['oportunidade_id' => $id, 'nome' => 'Proprietario de teste', 'percentual' => 100, 'principal' => 1, 'cli_cod' => 1828, 'created_at' => now(), 'updated_at' => now()]);
$fe->concluir($id, ['ca_cod' => $livre, 'conta_id' => $conta]);
$ids = $db->table('terreno_pagamentos')->where('oportunidade_id', $id)->whereNotNull('fluxo_id')->pluck('fluxo_id')->all();
t('aquisicao comum concluida: 2 lancamentos no centro ' . $livre, count($ids) === 2 && $db->table('fluxo')->whereIn('N', $ids)->where('CodCa', $livre)->count() === 2);

$ca0 = $db->table('ca')->count(); $max0 = (int) $db->table('ca')->whereBetween('Cod', [2000, 2999])->max('Cod');
$cc = function () use ($db, $ids) { return $db->table('fluxo')->whereIn('N', $ids)->orderBy('N')->pluck('CodCa', 'N')->all(); };
$cc0 = $cc();

echo "\n[falha DEPOIS de gravar no legado: o desfazer precisa restaurar ca e fluxo]\n";
$db->statement('RENAME TABLE terreno_ativos TO terreno_ativos_smoke_x');   // o update do ativo vem depois de criar o ca e reapontar o fluxo
$e = null;
try { $fe->converter($id, null); } catch (\Throwable $x) { $e = $x; }
$db->statement('RENAME TABLE terreno_ativos_smoke_x TO terreno_ativos');
t('converter() falhou como o esperado (tabela do ativo indisponivel)', $e !== null, $e ? substr($e->getMessage(), 0, 80) : 'nao falhou');
t('compensacao: o ca criado foi removido', $db->table('ca')->count() === $ca0 && (int) $db->table('ca')->whereBetween('Cod', [2000, 2999])->max('Cod') === $max0, 'ca ' . $db->table('ca')->count());
t('compensacao: os lancamentos voltaram ao centro de antes', $cc() === $cc0, json_encode($cc()));
t('nenhum historico "EMPREENDIMENTO CRIADO" ficou', $db->table('terreno_historicos')->where('oportunidade_id', $id)->where('acao', 'EMPREENDIMENTO CRIADO')->count() === 0);
t('oportunidade e ativo seguem no centro de antes', (int) $db->table('terreno_oportunidades')->where('id', $id)->value('ca_cod') === $livre && (int) $db->table('terreno_ativos')->where('oportunidade_id', $id)->value('ca_cod') === $livre);

echo "\n[conversao normal]\n";
$e = erro(function () use ($fe, $id) { $fe->converter($id, 'EMPREENDIMENTO SMOKE ' . date('His')); });
t('converter() concluiu sem erro', $e === null, $e ?? '');
$o = $db->table('terreno_oportunidades')->where('id', $id)->first(); $novo = (int) $o->ca_cod;
t('criou 1 centro de custo novo, tipo D, na faixa 2000 a 2999', $novo === $max0 + 1 && $db->table('ca')->count() === $ca0 + 1 && $db->table('ca')->where('Cod', $novo)->where('tipo_ca', 'D')->exists(), (string) $novo);
t('oportunidade e ativo apontam para o novo centro', $novo !== $livre && (int) $db->table('terreno_ativos')->where('oportunidade_id', $id)->value('ca_cod') === $novo);
$cc1 = $cc();
t('os 2 lancamentos em aberto foram reapontados para o novo centro', count($cc1) === 2 && $novo !== $livre && count(array_unique(array_values($cc1))) === 1 && array_values($cc1)[0] === $novo, json_encode($cc1));
$h = $db->table('terreno_historicos')->where('oportunidade_id', $id)->where('acao', 'EMPREENDIMENTO CRIADO')->get();
$hn = $h->count() ? json_decode($h[0]->dados_novos, true) : [];
t('historico "EMPREENDIMENTO CRIADO" gravado com os lancamentos reapontados', $h->count() === 1 && $hn['ca_cod'] === $novo && count($hn['lancamentos_reapontados']) === 2, json_encode($hn));
$cas = $db->table('ca')->count(); $fl = $db->table('fluxo')->count();
$e = erro(function () use ($fe, $id) { $fe->converter($id, null); });
t('converter de novo: recusado, sem duplicar nada', $e !== null && strpos($e, 'já foi convertida') !== false && $db->table('ca')->count() === $cas && $db->table('fluxo')->count() === $fl, $e ?? '');
echo "\nRESULTADO: $ok ok, $f falhas\n";
exit($f ? 1 : 0);
