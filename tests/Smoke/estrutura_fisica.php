<?php
// Assistente da estrutura fisica (EstruturaFisicaService) com o LUGANO: previa, geracao em lote (30 pavimentos, 48 unidades, 4 tipologias),
// repeticao, desfazer com justificativa e auditoria. fluxo/cli/ca/reservas nao podem mudar. SO roda em COPIA ISOLADA (nome com "smoke").
// DB_DATABASE_FINANCEIRO=werk_smoke_terreno_YYYYMMDD php tests/Smoke/estrutura_fisica.php
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Empreendimento\EstruturaFisicaService; use App\Services\Terreno\TerrenoException;

config(['empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
if (stripos($db->getDatabaseName(), 'smoke') === false) { fwrite(STDERR, "RECUSADO: a base '" . $db->getDatabaseName() . "' nao e uma copia de smoke.\n"); exit(2); }
echo 'base: ' . $db->getDatabaseName() . "\n";
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }

$ID = (int) $db->table('emp_empreendimentos')->where('ca_cod', 2014)->value('id');
t('Lugano existe na copia (ca_cod 2014)', $ID > 0, "id $ID");
$tip = $db->table('emp_tipologias')->where('emp_id', $ID)->get()->keyBy('codigo');
t('4 tipologias, 48 unidades previstas', $tip->count() === 4 && (int) $tip->sum('quantidade') === 48);
$legado = function () use ($db) { $r = []; foreach (['fluxo', 'cli', 'ca', 'reservas'] as $t) { $r[$t] = $db->select("CHECKSUM TABLE `$t`")[0]->Checksum; } return $r; };
$leg0 = $legado();

$cfg = ['obra' => 'Obra principal - LUGANO', 'bloco' => 'A', 'pavimentos' => 30, 'vagas_total' => '', 'prefixo_bloco' => 1,
    'faixas' => [['classe' => 'TERREO', 'de' => 1, 'ate' => 1], ['classe' => 'GARAGEM', 'de' => 2, 'ate' => 4], ['classe' => 'LAZER', 'de' => 5, 'ate' => 5], ['classe' => 'RESIDENCIAL', 'de' => 6, 'ate' => 28], ['classe' => 'TECNICO', 'de' => 29, 'ate' => 30]],
    'regras' => [
        ['tipologia_id' => (int) $tip['TIP-SALA']->id, 'de' => 1, 'ate' => 1, 'por' => 6, 'niveis' => 1],
        ['tipologia_id' => (int) $tip['TIP-160']->id, 'de' => 6, 'ate' => 14, 'por' => 2, 'niveis' => 1],
        ['tipologia_id' => (int) $tip['TIP-175']->id, 'de' => 15, 'ate' => 22, 'por' => 2, 'niveis' => 1],
        ['tipologia_id' => (int) $tip['TIP-DUP']->id, 'de' => 23, 'ate' => 26, 'por' => 4, 'niveis' => 2],
    ]];
$svc = new EstruturaFisicaService();

echo "\n[previa: nao grava]\n";
$p = $svc->previa($ID, $cfg);
$ru = $db->table('emp_unidades')->where('emp_id', $ID)->count(); $re = $db->table('emp_estrutura')->where('emp_id', $ID)->count();
t('previa sem erros', $p['valido'] === true, $p['valido'] ? '' : json_encode(array_column($p['erros'], 'm'), JSON_UNESCAPED_UNICODE));
t('previa: 30 pavimentos e ' . ($p['kpis']['unidades'] ?? '?') . ' unidades', ($p['kpis']['pavimentos'] ?? 0) === 30 && ($p['kpis']['unidades'] ?? 0) === 48);
t('previa: migration instalada e empreendimento aberto', $p['instalado'] === true && $p['aberto'] === true);
t('previa nao gravou nada', $ru === 0 && $re === 0, "unidades $ru, estrutura $re");

echo "\n[validacoes]\n";
$c1 = $cfg; $c1['regras'][1]['ate'] = 7; $c1['regras'][2]['de'] = 6; $c1['regras'][2]['ate'] = 7;  // tipologias diferentes no mesmo pavimento seguem valendo, mas a quantidade quebra
t('quantidade diferente da prevista e bloqueada', !$svc->previa($ID, $c1)['valido']);
$c2 = $cfg; $c2['faixas'][1]['ate'] = 6;
t('intervalos sobrepostos sao bloqueados', !$svc->previa($ID, $c2)['valido']);
$c3 = $cfg; $c3['regras'][0]['de'] = 2; $c3['regras'][0]['ate'] = 2;
t('unidade em pavimento de garagem e bloqueada', !$svc->previa($ID, $c3)['valido']);
$c4 = $cfg; $c4['regras'][3]['ate'] = 25;
t('duplex em quantidade impar de pavimentos e bloqueado', !$svc->previa($ID, $c4)['valido']);

echo "\n[geracao em lote]\n";
$e = erro(function () use ($svc, $ID, $cfg, &$r1) { $r1 = $svc->gerar($ID, $cfg); });
t('gerar() concluiu sem erro', $e === null, $e ?? '');
$lote = (int) ($r1['lote'] ?? 0);
t('48 unidades gravadas, todas no lote', $db->table('emp_unidades')->where('emp_id', $ID)->count() === 48 && $db->table('emp_unidades')->where('lote_id', $lote)->count() === 48);
$porT = $db->table('emp_unidades')->where('emp_id', $ID)->selectRaw('tipologia_id, count(*) n')->groupBy('tipologia_id')->pluck('n', 'tipologia_id')->all();
t('unidades por tipologia = 18 / 16 / 8 / 6', ($porT[$tip['TIP-160']->id] ?? 0) === 18 && ($porT[$tip['TIP-175']->id] ?? 0) === 16 && ($porT[$tip['TIP-DUP']->id] ?? 0) === 8 && ($porT[$tip['TIP-SALA']->id] ?? 0) === 6, json_encode($porT));
t('30 pavimentos gravados (mais obra e bloco)', $db->table('emp_estrutura')->where('emp_id', $ID)->whereNotNull('nivel')->count() === 30, 'nos: ' . $db->table('emp_estrutura')->where('emp_id', $ID)->count());
t('8 duplex ocupam dois niveis (estrutura_sup_id)', $db->table('emp_unidades')->where('emp_id', $ID)->whereNotNull('estrutura_sup_id')->count() === 8);
t('numeros unicos', $db->table('emp_unidades')->where('emp_id', $ID)->distinct()->count('numero') === 48, $db->table('emp_unidades')->where('emp_id', $ID)->orderBy('id')->limit(3)->pluck('numero')->implode(', '));
t('historico "ESTRUTURA FISICA GERADA" registrado', $db->table('emp_historicos')->where('emp_id', $ID)->where('acao', 'like', 'ESTRUTURA F%GERADA%')->count() === 1);
t('com_unidades, fluxo, cli, ca e reservas intactos', $legado() === $leg0 && $db->table('com_unidades')->count() === 0);

echo "\n[repeticao nao duplica]\n";
$e = erro(function () use ($svc, $ID, $cfg) { $svc->gerar($ID, $cfg); });
t('repetir a geracao e recusado', $e !== null, substr((string) $e, 0, 90));
t('continua com 48 unidades e 1 lote', $db->table('emp_unidades')->where('emp_id', $ID)->count() === 48 && $db->table('emp_estrutura_lotes')->where('emp_id', $ID)->count() === 1);

echo "\n[desfazer]\n";
$e = erro(function () use ($svc, $ID, $lote) { $svc->desfazer($ID, $lote, 'curto'); });
t('justificativa curta e recusada', $e !== null && $db->table('emp_unidades')->where('emp_id', $ID)->count() === 48);
$e = erro(function () use ($svc, $ID, $lote, &$r2) { $r2 = $svc->desfazer($ID, $lote, 'Teste do smoke: refazer a estrutura do Lugano'); });
t('desfazer concluiu', $e === null, $e ?? '');
t('unidades e pavimentos do lote removidos', $db->table('emp_unidades')->where('emp_id', $ID)->count() === 0 && $db->table('emp_estrutura')->where('emp_id', $ID)->whereNotNull('nivel')->count() === 0, 'nos restantes: ' . $db->table('emp_estrutura')->where('emp_id', $ID)->count());
$l = $db->table('emp_estrutura_lotes')->where('id', $lote)->first() ?: (object) ['situacao' => '', 'desfeito_por' => '', 'desfeito_em' => '', 'desfeito_justificativa' => ''];
t('lote marcado DESFEITO com quem, quando e por que', $l->situacao === 'DESFEITO' && $l->desfeito_por && $l->desfeito_em && strlen((string) $l->desfeito_justificativa) >= 10);
t('historico "ESTRUTURA FISICA DESFEITA" registrado', $db->table('emp_historicos')->where('emp_id', $ID)->where('acao', 'like', 'ESTRUTURA F%DESFEITA%')->count() === 1);
$e = erro(function () use ($svc, $ID, $lote) { $svc->desfazer($ID, $lote, 'Desfazer de novo o mesmo lote'); });
t('desfazer de novo e recusado', $e !== null);
t('fluxo, cli, ca e reservas continuam intactos', $legado() === $leg0);

echo "\n[gerar de novo apos desfazer]\n";
$e = erro(function () use ($svc, $ID, $cfg, &$r3) { $r3 = $svc->gerar($ID, $cfg); });
t('nova geracao concluiu', $e === null && $db->table('emp_unidades')->where('emp_id', $ID)->count() === 48, $e ?? '');
$db->table('emp_unidades')->where('emp_id', $ID)->delete();   // deixa a copia limpa para quem rodar de novo
$db->table('emp_estrutura')->where('emp_id', $ID)->update(['pai_id' => null]);
$db->table('emp_estrutura')->where('emp_id', $ID)->delete();
$db->table('emp_estrutura_lotes')->where('emp_id', $ID)->delete();
$db->table('emp_historicos')->where('emp_id', $ID)->where('acao', 'like', 'ESTRUTURA F%')->delete();

echo "\nresultado: $ok ok, $f falha(s)\n"; exit($f ? 1 : 0);
