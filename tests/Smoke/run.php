<?php
/**
 * Executa os smokes de regra de negócio dos módulos (Comercial, Suprimentos, Execução) um a um, em processos separados.
 *
 * Uso:  php tests/Smoke/run.php            (todos)
 *       php tests/Smoke/run.php suprimentos (só os que contêm o texto)
 *
 * Cada smoke trabalha DENTRO de transações que são desfeitas no final (nada fica gravado) e usa a base "financeiro" com o
 * usuário administrador id 1. Só roda com APP_ENV=local: recusa qualquer outro ambiente. Saída: 0 se tudo passou, 1 se algo falhou.
 */
$raiz = dirname(__DIR__, 2);
$env = @file_get_contents($raiz . '/.env') ?: '';
if (!preg_match('/^APP_ENV=local\s*$/m', $env)) {
    fwrite(STDERR, "Recusado: os smokes só rodam com APP_ENV=local.\n");
    exit(2);
}
$filtro = $argv[1] ?? '';
$arquivos = glob(__DIR__ . '/*_etapa*.php');
sort($arquivos);
$falhou = false; $totOk = 0; $totFalha = 0;
foreach ($arquivos as $f) {
    $nome = basename($f, '.php');
    if ($filtro !== '' && strpos($nome, $filtro) === false) {
        continue;
    }
    $saida = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($f) . ' 2>&1', $saida, $cod);
    $txt = implode("\n", $saida);
    $ok = preg_match_all('/^\s*OK\s/m', $txt); $falha = preg_match_all('/FALHA|EXCECAO|Fatal error/', $txt);
    $totOk += $ok; $totFalha += $falha;
    $situ = $falha === 0 && $ok > 0 ? 'ok   ' : 'FALHA';
    if ($situ === 'FALHA') { $falhou = true; }
    printf("%s %-24s verificações ok=%d falhas=%d\n", $situ, $nome, $ok, $falha);
    if ($falha > 0) {
        foreach ($saida as $l) { if (preg_match('/FALHA|EXCECAO|Fatal error/', $l)) { echo '      ' . mb_substr($l, 0, 260) . "\n"; } }
    }
}
echo "\nTotal: $totOk verificações ok, $totFalha falha(s).\n";
exit($falhou ? 1 : 0);
