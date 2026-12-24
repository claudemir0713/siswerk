<?php
// Validacao da estrutura com o LUGANO: pendencias, areas em lote, quadro (0,5%), conclusao e bloqueio do avanco.
// SO roda em COPIA ISOLADA (nome com "smoke"). DB_DATABASE_FINANCEIRO=werk_smoke_terreno_YYYYMMDD php tests/Smoke/estrutura_validacao.php
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Empreendimento\EstruturaValidacaoService; use App\Services\Empreendimento\EmpreendimentoService; use App\Services\Terreno\TerrenoException;
config(['empreendimento.administradores' => [1]]); session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0; $ID = 153;
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: nao e copia smoke\n"); exit(2); }
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK    $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
$v = new EstruturaValidacaoService(); $emp = new EmpreendimentoService();
$foto = function () use ($db, $ID) { return md5(json_encode([$db->table('emp_unidades')->where('emp_id', $ID)->orderBy('id')->get(), $db->table('emp_tipologias')->where('emp_id', $ID)->orderBy('id')->get()])); };
$leg = function () use ($db) { $r = []; foreach (['fluxo', 'cli', 'ca', 'reservas'] as $x) { $r[$x] = $db->select("CHECKSUM TABLE `$x`")[0]->Checksum; } return $r; };
$u0 = $foto(); $l0 = $leg();
$r = $v->validar($ID); foreach ($v->textos($r['pendencias']) as $p) { echo "     - $p\n"; }
t('estrutura atual aparece como gerada com pendencias', $r['situacao'] === 'GERADA_COM_PENDENCIAS');
t('avancar de etapa e bloqueado', erro(function () use ($emp, $ID) { $emp->mudarEtapa($ID, 'avancar'); }) !== null);
$linhas = []; foreach ($db->table('emp_estrutura')->where('emp_id', $ID)->whereNotNull('nivel')->get() as $n) { $linhas[] = ['pai_id' => $n->pai_id, 'de' => $n->nivel, 'ate' => $n->nivel, 'area_construida' => '1415,40', 'area_computavel' => $n->classe === 'GARAGEM' ? '0' : '300,00']; }
$q = $v->salvarAreas($ID, $linhas);
t('areas gravadas em lote', $q === count($linhas), "$q pavimentos");
$total = (float) $db->table('emp_estrutura')->where('emp_id', $ID)->sum('area_construida');
$db->table('emp_areas')->insert(['emp_id' => $ID, 'grupo' => 'Total (smoke)', 'area_construida' => $total, 'area_privativa' => 0, 'area_comum' => 0]);
$r = $v->validar($ID); foreach ($v->textos($r['pendencias']) as $p) { echo "     - $p\n"; }
t('com areas e quadro, sem pendencias', $r['situacao'] === 'GERADA_PRONTA', $r['situacao']);
t('ainda nao validada: avanco bloqueado', erro(function () use ($emp, $ID) { $emp->mudarEtapa($ID, 'avancar'); }) !== null);
t('validar e concluir', erro(function () use ($v, $ID) { $v->concluirEstrutura($ID); }) === null && $v->validar($ID)['situacao'] === 'VALIDADA');
$d = $emp->detalhe($ID); $p = collect($d['pendencias'])->firstWhere('chave', 'ESTRUTURA_VALIDADA');
t('liberacao mostra a estrutura validada', $p && $p['ok'] === true);
t('unidades, tipologias e fracoes inalteradas', $foto() === $u0);
t('fluxo, cli, ca e reservas intactos', $leg() === $l0);
t('avanco liberado apos validar', erro(function () use ($emp, $ID) { $emp->mudarEtapa($ID, 'avancar'); }) === null);
// deixa a copia como estava
$db->table('emp_areas')->where('emp_id', $ID)->delete(); $db->table('emp_estrutura')->where('emp_id', $ID)->update(['area_construida' => 0, 'area_computavel' => null, 'computavel' => 1]);
$db->table('emp_empreendimentos')->where('id', $ID)->update(['etapa' => 'ESTRUTURA', 'estrutura_validada_em' => null, 'estrutura_validada_por' => null, 'estrutura_validada_hash' => null]);
echo "resultado: $ok ok, $f falha(s)\n"; exit($f ? 1 : 0);
