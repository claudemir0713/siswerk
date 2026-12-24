<?php
// Integridade (etapa 1): chaves estrangeiras dos módulos e bloqueios amigáveis de exclusão de estrutura, unidade e projeto.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Empreendimento\EmpreendimentoService; use App\Services\Terreno\TerrenoException;

config(['empreendimento.administradores' => [1]]);
session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $central = DB::connection(config('database.default')); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }
function sql(callable $fn) { try { $fn(); return null; } catch (\Illuminate\Database\QueryException $e) { return (string) ($e->errorInfo[1] ?? 0); } }

echo "[chaves estrangeiras no banco]\n";
$n = (int) $db->selectOne("SELECT COUNT(*) n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME LIKE 'fk\\_%'")->n;
t('pelo menos 290 chaves estrangeiras dos módulos', $n >= 290, $n);
foreach (['fk_com_propostas_unidade_id', 'fk_sup_pedidos_cotacao_id', 'fk_exe_atividades_linha_base_id', 'fk_orc_eap_orc_id', 'fk_emp_unidades_estrutura_id', 'fk_terreno_pagamentos_oportunidade_id'] as $nome) {
    t('existe ' . $nome, (int) $db->selectOne("SELECT COUNT(*) n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = ?", [$nome])->n === 1);
}
t('nenhuma FK em tabela legada (fluxo, cli, reservas, pedido)', (int) $db->selectOne("SELECT COUNT(*) n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME LIKE 'fk\_%' AND TABLE_NAME IN ('fluxo', 'cli', 'ca', 'reservas', 'pedido', 'nfc', 'nfc_itens')")->n === 0);

$db->beginTransaction();
try {
    $svc = new EmpreendimentoService();
    $id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-INT', 'nome' => 'Empreendimento de teste de integridade', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);

    echo "[o banco recusa filho sem pai]\n";
    $e1 = sql(function () use ($db) { $db->table('com_complementos')->insert(['emp_id' => 987654321, 'tipo' => 'VAGA', 'codigo' => 'X', 'situacao' => 'DISPONIVEL', 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]); });
    t('complemento de empreendimento inexistente é recusado (1452)', $e1 === '1452', (string) $e1);
    $estB = (int) $db->table('emp_estrutura')->insertGetId(['emp_id' => $id, 'tipo' => 'BLOCO', 'nome' => 'Bloco A', 'ordem' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $e2 = sql(function () use ($db, $id) { $db->table('emp_unidades')->insert(['emp_id' => $id, 'estrutura_id' => 987654321, 'numero' => '999', 'situacao' => 'DISPONIVEL', 'created_at' => now(), 'updated_at' => now()]); });
    t('unidade em estrutura inexistente é recusada (1452)', $e2 === '1452', (string) $e2);
    $u = function ($num) use ($db, $id, $estB) { return (int) $db->table('emp_unidades')->insertGetId(['emp_id' => $id, 'estrutura_id' => $estB, 'numero' => $num, 'situacao' => 'DISPONIVEL', 'created_at' => now(), 'updated_at' => now()]); };
    $mirror = function ($uid, $situ) use ($db, $id) { $db->table('com_unidades')->insert(['emp_id' => $id, 'unidade_id' => $uid, 'situacao' => $situ, 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]); };

    echo "[unidade com vínculo comercial não é excluída]\n";
    $uA = $u('101');
    $db->table('com_complementos')->insert(['emp_id' => $id, 'tipo' => 'DEPOSITO', 'codigo' => 'D-1', 'situacao' => 'VINCULADO', 'unidade_id' => $uA, 'versao' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $m = erro(function () use ($svc, $id, $uA) { $svc->excluirItem($id, 'unidades', $uA); });
    t('excluir unidade com complemento vinculado: mensagem amigável', $m !== null && strpos($m, 'complemento') !== false, (string) $m);
    t('a unidade continua existindo', $db->table('emp_unidades')->where('id', $uA)->exists());
    $m = erro(function () use ($svc, $id, $estB) { $svc->excluirEstrutura($id, $estB); });
    t('excluir o bloco inteiro também é barrado, com a lista', $m !== null && strpos($m, 'vínculos com outros módulos') !== false && strpos($m, 'complemento') !== false, (string) $m);
    t('nada foi apagado na tentativa', $db->table('emp_unidades')->where('id', $uA)->exists() && $db->table('emp_estrutura')->where('id', $estB)->exists());

    echo "[espelho comercial]\n";
    $uB = $u('102'); $mirror($uB, 'RESERVADA');
    $m = erro(function () use ($svc, $id, $uB) { $svc->excluirItem($id, 'unidades', $uB); });
    t('unidade com situação comercial RESERVADA não é excluída', $m !== null && strpos($m, 'situação comercial') !== false, (string) $m);
    $uC = $u('103'); $mirror($uC, 'DISPONIVEL');
    $svc->excluirItem($id, 'unidades', $uC);
    t('unidade DISPONÍVEL sem vínculos é excluída junto com o espelho', !$db->table('emp_unidades')->where('id', $uC)->exists() && !$db->table('com_unidades')->where('unidade_id', $uC)->exists());
    $uD = $u('104');
    $svc->excluirItem($id, 'unidades', $uD);
    t('unidade sem nenhum vínculo é excluída', !$db->table('emp_unidades')->where('id', $uD)->exists());

    echo "[estrutura sem vínculos]\n";
    $db->table('com_complementos')->where('unidade_id', $uA)->delete();
    $db->table('com_unidades')->where('unidade_id', $uB)->delete();
    $r = $svc->excluirEstrutura($id, $estB);
    t('com os vínculos desfeitos a estrutura sai com as unidades', $r['unidades'] === 2 && !$db->table('emp_estrutura')->where('id', $estB)->exists(), json_encode($r));

    echo "[projeto com atividade de execução]\n";
    $pj = (int) $db->table('emp_projetos')->insertGetId(['emp_id' => $id, 'disciplina' => 'Estrutural', 'situacao' => 'Aprovado', 'created_at' => now(), 'updated_at' => now()]);
    $semV = erro(function () use ($svc, $id, $pj) { $svc->excluirItem($id, 'projetos', $pj); });
    t('projeto sem vínculos é excluído', $semV === null && !$db->table('emp_projetos')->where('id', $pj)->exists(), (string) $semV);
} catch (\Throwable $e) {
    $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}
$db->rollBack();
echo "\nresultado: $ok ok, $f falha(s)\n";
exit($f ? 1 : 0);
