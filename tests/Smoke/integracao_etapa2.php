<?php
// Integração financeira (etapa 2): ponte única para o fluxo (FluxoPonte) e razão int_fluxo_lancamentos.
$raiz = dirname(__DIR__, 2); chdir($raiz);
require $raiz . '/vendor/autoload.php';
$app = require $raiz . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB; use Illuminate\Support\Facades\Auth;
use App\Services\Integracao\FluxoPonte; use App\Services\Terreno\TerrenoException;

session(['base' => 'financeiro']); Auth::loginUsingId(1);
$db = DB::connection('financeiro'); $ok = 0; $f = 0;
function t($n, $c, $x = '') { global $ok, $f; if ($c) { $ok++; echo "  OK   $n " . ($x !== '' ? "($x)" : '') . "\n"; } else { $f++; echo "  FALHA $n " . ($x !== '' ? "($x)" : '') . "\n"; } }
function erro(callable $fn) { try { $fn(); return null; } catch (TerrenoException $e) { return implode(' | ', $e->erros()); } }

echo "[arquitetura: nenhum módulo novo acessa o fluxo direto]\n";
$proibidos = ['/table\(\s*[\'"]fluxo[\'"]\s*\)/', '/\bfluxo::/', '/join\(\s*[\'"]fluxo\b/', '/from\s+`?fluxo`?\b/i', '/[\'"]fluxo as /'];
$violacoes = [];
foreach (['Terreno', 'Empreendimento', 'Projetos', 'Orcamento', 'Sinapi', 'Comercial', 'Suprimentos', 'Execucao'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz . '/app/Services/' . $dir)) as $arq) {
        if (!$arq->isFile() || $arq->getExtension() !== 'php') { continue; }
        $src = file_get_contents($arq->getPathname());
        foreach ($proibidos as $re) { if (preg_match($re, $src)) { $violacoes[] = $dir . '/' . $arq->getFilename(); break; } }
    }
}
t('serviços dos módulos novos não tocam em fluxo (só a ponte)', !$violacoes, implode(', ', $violacoes));

$db->beginTransaction();
try {
    $id = (int) $db->table('emp_empreendimentos')->insertGetId(['codigo' => 'EMP-TESTE-PONTE', 'nome' => 'Empreendimento de teste da ponte', 'ca_cod' => 2903, 'status' => 'ATIVO', 'created_at' => now(), 'updated_at' => now()]);
    $ponte = FluxoPonte::de($db);
    $comp = []; $desfazer = function ($fn) use (&$comp) { $comp[] = $fn; };
    $titulo = function ($valor = 1500.00, $tipo = 'CRÉDITO') { return ['NF' => 1, 'Dpl' => 'TP/1', 'Fornecedor' => 1, 'Desp' => 132, 'Valor' => $valor, 'DataCom' => date('Y-m-d'), 'DataVenc' => date('Y-m-d', strtotime('+30 days')), 'DataVencBaixa' => date('Y-m-d', strtotime('+30 days')), 'ValorVenc' => $valor,
        'CodCa' => 2903, 'Obs' => 'Título de teste da ponte', 'Lanc' => 'CONTA', 'Tipo' => $tipo, 'Doc' => 'Em Aberto', 'CodSerie' => 1]; };

    echo "[lançar]\n";
    $n1 = $ponte->lancar('TESTE_PONTE', 'A1', $titulo(), $desfazer, $id);
    t('título criado no fluxo', $n1 > 0 && (float) $db->table('fluxo')->where('N', $n1)->value('Valor') === 1500.0, (string) $n1);
    $l = $db->table('int_fluxo_lancamentos')->where('chave', 'TESTE_PONTE:A1')->first();
    t('razão registrou origem, operação, N, hash e usuário', $l && $l->operacao === 'CRIAR' && (int) $l->fluxo_n === $n1 && strlen($l->hash_payload) === 64 && (int) $l->usuario_id === 1 && (int) $l->emp_id === $id);
    $n2 = $ponte->lancar('TESTE_PONTE', 'A1', $titulo(), $desfazer, $id);
    t('repetir a mesma chave não duplica (devolve o mesmo N)', $n2 === $n1 && (int) $db->table('fluxo')->where('Dpl', 'TP/1')->where('Obs', 'Título de teste da ponte')->count() === 1);
    t('a data de competência não entra na identidade', $ponte->lancar('TESTE_PONTE', 'A1', ['DataCom' => '2001-01-01'] + $titulo(), $desfazer, $id) === $n1);
    t('mesma chave com valor diferente é recusada', (bool) erro(function () use ($ponte, $titulo, $desfazer, $id) { $ponte->lancar('TESTE_PONTE', 'A1', $titulo(999.99), $desfazer, $id); }));
    t('compensação registrada para o desfazer', count($comp) === 1);
    $db->table('fluxo')->where('N', $n1)->delete();
    $n3 = $ponte->lancar('TESTE_PONTE', 'A1', $titulo(), $desfazer, $id);
    $l = $db->table('int_fluxo_lancamentos')->where('chave', 'TESTE_PONTE:A1')->first();
    t('título excluído no financeiro é reemitido com histórico', $n3 !== $n1 && $l->situacao === 'REEMITIDO' && (int) $l->tentativas === 2 && strpos((string) $l->antes, (string) $n1) !== false && (int) $db->table('int_fluxo_lancamentos')->where('chave', 'TESTE_PONTE:A1')->count() === 1);

    echo "[validações]\n";
    t('débito com valor positivo é recusado', (bool) erro(function () use ($ponte, $titulo, $desfazer) { $ponte->lancar('TESTE_PONTE', 'B1', $titulo(100, 'DÉBITO'), $desfazer); }));
    t('crédito com valor negativo é recusado', (bool) erro(function () use ($ponte, $titulo, $desfazer) { $ponte->lancar('TESTE_PONTE', 'B2', $titulo(-100, 'CRÉDITO'), $desfazer); }));
    t('título sem vencimento é recusado', (bool) erro(function () use ($ponte, $titulo, $desfazer) { $x = $titulo(); unset($x['DataVenc']); $ponte->lancar('TESTE_PONTE', 'B3', $x, $desfazer); }));
    t('chave vazia é recusada', (bool) erro(function () use ($ponte, $titulo, $desfazer) { $ponte->lancar('TESTE_PONTE', '', $titulo(), $desfazer); }));
    t('nada foi gravado pelas recusas', (int) $db->table('int_fluxo_lancamentos')->where('chave', 'like', 'TESTE_PONTE:B%')->count() === 0);
    $nd = $ponte->lancar('TESTE_PONTE', 'D1', $titulo(-800, 'DÉBITO'), $desfazer, $id);
    t('débito negativo é aceito', (float) $db->table('fluxo')->where('N', $nd)->value('Valor') === -800.0);

    echo "[atualizar]\n";
    $comp = [];
    $antes = $ponte->atualizar('TESTE_PONTE', 'U1', $n3, ['Valor' => 0, 'ValorVenc' => 0, 'Doc' => 'Renegociado'], $desfazer, $id);
    t('devolve o estado anterior', (float) $antes['Valor'] === 1500.0 && $antes['Doc'] === 'Em Aberto');
    t('altera só o pedido', (float) $db->table('fluxo')->where('N', $n3)->value('Valor') === 0.0 && $db->table('fluxo')->where('N', $n3)->value('Obs') === 'Título de teste da ponte');
    $lu = $db->table('int_fluxo_lancamentos')->where('chave', 'TESTE_PONTE:U1')->first();
    t('razão guarda o antes', $lu && $lu->operacao === 'ATUALIZAR' && json_decode($lu->antes, true)['Doc'] === 'Em Aberto');
    $rep = $ponte->atualizar('TESTE_PONTE', 'U1', $n3, ['Valor' => 0, 'ValorVenc' => 0, 'Doc' => 'Renegociado'], $desfazer, $id);
    t('repetir não reaplica e devolve o mesmo antes', (float) $rep['Valor'] === 1500.0 && count($comp) === 1);
    t('coluna não permitida (DataPagto) é recusada', (bool) erro(function () use ($ponte, $n3, $desfazer) { $ponte->atualizar('TESTE_PONTE', 'U2', $n3, ['DataPagto' => '2026-01-01'], $desfazer); }));
    t('título inexistente é recusado', (bool) erro(function () use ($ponte, $desfazer) { $ponte->atualizar('TESTE_PONTE', 'U3', 999999999, ['Doc' => 'x'], $desfazer); }));
    foreach (array_reverse($comp) as $fn) { $fn(); }
    t('o desfazer restaura o título', (float) $db->table('fluxo')->where('N', $n3)->value('Valor') === 1500.0 && $db->table('fluxo')->where('N', $n3)->value('Doc') === 'Em Aberto');

    echo "[leituras]\n";
    $db->table('fluxo')->where('N', $nd)->update(['DataPagto' => date('Y-m-d'), 'ValorPagto' => -800]);
    t('titulo() e existe()', $ponte->existe($n3) && !$ponte->existe(999999999) && (float) $ponte->titulo($n3, ['Valor'])->Valor === 1500.0);
    $ts = $ponte->titulos([$n3, $nd, 0, 999999999], ['Valor']);
    t('titulos() indexa por N e ignora o que não existe', $ts->count() === 2 && isset($ts[$n3], $ts[$nd]));
    $bx = $ponte->baixados([$n3, $nd], ['ValorPagto', 'DataPagto']);
    t('baixados() devolve só os pagos', $bx->count() === 1 && isset($bx[$nd]));
    $ab = $ponte->abertos([$n3, $nd], ['N']);
    t('abertos() devolve só os não pagos', count($ab) === 1 && (int) $ab[0]->N === $n3);
    t('listas vazias não consultam nada', $ponte->titulos([])->isEmpty() && $ponte->baixados([])->isEmpty() && $ponte->abertos([]) === [] && $ponte->porNfc([])->isEmpty());

    echo "[conferência]\n";
    $limpo = array_filter($ponte->conferir($id), function ($p) { return strpos($p['chave'], 'TESTE_PONTE:A1') === 0; });
    t('razão confere com o fluxo', !$limpo, json_encode($limpo));
    $db->table('fluxo')->where('N', $n3)->update(['Valor' => 1.23]);
    $c1 = array_values(array_filter($ponte->conferir($id), function ($p) { return $p['chave'] === 'TESTE_PONTE:A1'; }));
    t('valor adulterado no financeiro é apontado', count($c1) === 1 && strpos($c1[0]['problema'], 'valor') !== false, json_encode($c1));
    $db->table('fluxo')->where('N', $n3)->delete();
    $c2 = array_values(array_filter($ponte->conferir($id), function ($p) { return $p['chave'] === 'TESTE_PONTE:A1'; }));
    t('título sumido é apontado', count($c2) === 1 && strpos($c2[0]['problema'], 'não existe') !== false);
    $e = null; try { $db->table('int_fluxo_lancamentos')->insert(['chave' => 'X:1', 'origem' => 'X', 'operacao' => 'CRIAR', 'emp_id' => 987654321, 'hash_payload' => str_repeat('a', 64), 'payload' => '{}', 'created_at' => now(), 'updated_at' => now()]); } catch (\Illuminate\Database\QueryException $q) { $e = (string) ($q->errorInfo[1] ?? ''); }
    t('o razão tem FK com o empreendimento (1452)', $e === '1452', (string) $e);
} catch (\Throwable $e) {
    $f++; echo 'EXCECAO: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
}
$db->rollBack();
echo "\nresultado: $ok ok, $f falha(s)\n";
exit($f ? 1 : 0);
