<?php

/**
 * Compara duas rodadas da rede e escreve um relatorio em Markdown.
 * O relatorio traz so identificadores (rota, base, tabela) e status: nenhum
 * conteudo de pagina ou de banco. Os diffs de conteudo ficam em arquivos ao
 * lado, dentro de saida/ (ignorada pelo Git), para investigacao local.
 *
 * php comparar.php saida/l8 saida/l13 [--relatorio=arquivo.md]
 */

require __DIR__ . '/lib/Registro.php';

$args = array_values(array_filter(array_slice($argv, 1), fn($a) => strpos($a, '--') !== 0));
$opts = getopt('', ['relatorio::']);
[$dirA, $dirB] = [$args[0] ?? exit("uso: comparar.php <saidaA> <saidaB>\n"), $args[1] ?? exit("falta saidaB\n")];
$dirA = rtrim($dirA, '/');
$dirB = rtrim($dirB, '/');
$nomeA = basename($dirA);
$nomeB = basename($dirB);
$pastaDiff = dirname($dirA) . "/comparacao-$nomeA-$nomeB";
exec('rm -rf ' . escapeshellarg($pastaDiff));
@mkdir($pastaDiff, 0777, true);
$relatorio = $opts['relatorio'] ?? "$pastaDiff/RELATORIO.md";

function indice(string $dir): array
{
    $saida = [];
    foreach (file("$dir/indice.jsonl", FILE_IGNORE_NEW_LINES) as $l) {
        $x = json_decode($l, true);
        $saida[$x['id']] = $x;
    }
    return $saida;
}

function slug(string $s): string
{
    $s = trim(preg_replace('/[^A-Za-z0-9._-]+/', '_', $s), '_');
    return strlen($s) > 150 ? substr($s, 0, 110) . '_' . substr(sha1($s), 0, 12) : $s;
}

function diffArquivos(string $a, string $b, string $destino): int
{
    $cmdA = escapeshellarg($a);
    $cmdB = escapeshellarg($b);
    if (substr($a, -4) === '.pdf' && trim((string) shell_exec('command -v qpdf'))) {
        // PDF: descomprime para que o diff mostre o conteudo.
        $tA = tempnam(sys_get_temp_dir(), 'qa');
        $tB = tempnam(sys_get_temp_dir(), 'qb');
        exec("qpdf --qdf --object-streams=disable $cmdA $tA 2>/dev/null; qpdf --qdf --object-streams=disable $cmdB $tB 2>/dev/null");
        $cmdA = escapeshellarg($tA);
        $cmdB = escapeshellarg($tB);
    }
    exec("diff -u --text $cmdA $cmdB > " . escapeshellarg($destino), $o, $rc);
    return (int) trim((string) shell_exec('grep -c "^[-+][^-+]" ' . escapeshellarg($destino)));
}

/**
 * O conteudo como multiconjunto, sem ordem: as linhas do texto, ou os textos
 * desenhados no PDF (operadores Tj, sem coordenadas). Serve para separar
 * "mesmas linhas em outra ordem" de diferenca real. Algumas consultas ordenam
 * por uma coluna com empates (ex.: so pela razao social) e o MariaDB devolve
 * os empatados em ordem variavel, ja no L8, de uma rodada para outra.
 */
function multiconjunto(string $arquivo, ?string $texto = null): string
{
    if (substr($arquivo, -4) === '.pdf') {
        $t = tempnam(sys_get_temp_dir(), 'qm');
        exec('qpdf --qdf --object-streams=disable ' . escapeshellarg($arquivo) . ' ' . escapeshellarg($t) . ' 2>/dev/null');
        preg_match_all('/(<[0-9a-fA-F]*>|\((?:[^()\\\\]|\\\\.)*\))\s*Tj/', (string) file_get_contents($t), $m);
        @unlink($t);
        $itens = $m[1];
    } else {
        $itens = explode("\n", rtrim($texto ?? (string) file_get_contents($arquivo), "\n"));
    }
    sort($itens);
    return sha1(implode("\n", $itens));
}

/**
 * Chamadas cujo conteudo ja muda entre duas rodadas do proprio L8, com o mesmo
 * banco e o mesmo relogio. Para elas so o status e o tipo contam; o conteudo
 * diferente vai para uma secao propria do relatorio.
 */
const INSTAVEIS = [
    '#GET nfc/gerarNfContabilidade#' => 'GROUP BY sem nfc.tipo_nota (o MariaDB devolve um valor qualquer do grupo) e ORDER BY so pela data',
    '#POST financeiro/pagtoComCheque$#' => 'dd($request) esquecido no controller: o dump traz cookie, sessao e porta do cliente',
];

/**
 * Diferencas entre versoes ja entendidas e sem efeito visivel. Cada regra e
 * aplicada aos dois lados; se depois disso ficam iguais, a chamada vai para a
 * secao "diferenca explicada" com o motivo, e nao conta como diferenca.
 */
const EXPLICADAS = [
    ['#@keyframes  #', '@keyframes ', 'Blade do Laravel 9+ nao insere mais um espaco extra depois de @keyframes no CSS das paginas de erro (sem efeito visual)'],
    ['#(<input type="hidden" name="_token" value="<CSRF>") autocomplete="off">#', '$1>', 'Laravel 10+: o campo oculto do @csrf ganha autocomplete="off" (invisivel; evita o Firefox restaurar token velho ao voltar a pagina)'],
    ['#^<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4\.01//EN" "http://www\.w3\.org/TR/html4/strict\.dtd">(?=\n<html><head>\n<title>\d{3} )#m', '<!DOCTYPE HTML PUBLIC "-//IETF//DTD HTML 2.0//EN">', 'Apache mais novo na imagem php:8.4: a pagina automatica do redirect 301/302 do Apache tem outro DOCTYPE (o navegador segue o redirect e nao mostra esse corpo)'],
    ['#(?<=</html>|</html>\n)<!DOCTYPE html>\n<html lang="en">\n(?:(?!</html>).)*<title>Server Error</title>(?:(?!</html>).)*</html>\n?$#s', '', 'Laravel 13 (Symfony 8): a rota /usuario ja da 500 (middleware nivel nunca registrado, DEPLOY.md secao 6). Ate o 12 o erro se repetia no terminate e uma segunda pagina "500 Server Error" saia grudada no fim da resposta; no 13 ela nao sai mais'],
    ['#,"connectionName":"[a-z_]+"(,"readWriteType":"[a-z]+")?\}$#m', '}', 'Laravel 10+: a QueryException ganhou as propriedades publicas connectionName (10) e readWriteType (12); os controllers que devolvem a excecao inteira em JSON passam a ter essas chaves a mais (o JS dessas telas so confere "Success" e mostra uma mensagem fixa)'],
];

/**
 * Aplica EXPLICADAS aos dois lados.
 *
 * @return array{0: string[], 1: string, 2: string} motivos das regras que mudaram algo e os dois textos ja com as regras aplicadas
 */
function explicada(string $a, string $b): array
{
    $ta = (string) file_get_contents($a);
    $tb = (string) file_get_contents($b);
    $motivos = [];
    foreach (EXPLICADAS as [$padrao, $troca, $motivo]) {
        $na = preg_replace($padrao, $troca, $ta);
        $nb = preg_replace($padrao, $troca, $tb);
        if ($na !== $ta || $nb !== $tb) {
            $motivos[] = $motivo;
        }
        [$ta, $tb] = [$na, $nb];
    }
    return [$motivos, $ta, $tb];
}

function instavel(string $id): ?string
{
    foreach (INSTAVEIS as $padrao => $motivo) {
        if (preg_match($padrao, $id)) {
            return $motivo;
        }
    }
    return null;
}

$A = indice($dirA);
$B = indice($dirB);
$ids = array_unique(array_merge(array_keys($A), array_keys($B)));
sort($ids);

$soA = $soB = $status = $conteudo = $ordem = $instaveis = $explicadas = $iguais = [];
foreach ($ids as $id) {
    $a = $A[$id] ?? null;
    $b = $B[$id] ?? null;
    if (!$b) { $soA[] = $id; continue; }
    if (!$a) { $soB[] = $id; continue; }
    if ($a['metodo'] === 'NOTA' || $b['metodo'] === 'NOTA') {
        if ($a['sha1'] === $b['sha1']) { $iguais[] = $id; } else { $status[] = [$id, $a['situacao'] ?? 'nota', $b['situacao'] ?? 'nota']; }
        continue;
    }
    $sa = $a['status'] . ($a['location'] ? ' -> ' . $a['location'] : '');
    $sb = $b['status'] . ($b['location'] ? ' -> ' . $b['location'] : '');
    if ($sa !== $sb || $a['tipo'] !== $b['tipo'] || ($a['disposition'] ?? null) !== ($b['disposition'] ?? null)) {
        $status[] = [$id, "$sa ({$a['tipo']})", "$sb ({$b['tipo']})"];
        continue;
    }
    if ($a['sha1'] === $b['sha1']) {
        $iguais[] = $id;
        continue;
    }
    $destino = "$pastaDiff/respostas/" . slug($id) . '.diff';
    @mkdir(dirname($destino), 0777, true);
    $linhas = diffArquivos("$dirA/{$a['arquivo']}", "$dirB/{$b['arquivo']}", $destino);
    $linha = [$id, $a['status'], $linhas, substr($destino, strlen(dirname($dirA)) + 1)];
    [$motivos, $ta, $tb] = explicada("$dirA/{$a['arquivo']}", "$dirB/{$b['arquivo']}");
    if ($motivos && $ta === $tb) {
        $explicadas[] = [$id, $a['status'], implode('; ', $motivos), $linha[3]];
    } elseif (multiconjunto("$dirA/{$a['arquivo']}", $ta) === multiconjunto("$dirB/{$b['arquivo']}", $tb)) {
        $ordem[] = $linha;
    } elseif ($motivo = instavel($id)) {
        $instaveis[] = [$id, $a['status'], $motivo, $linha[3]];
    } else {
        $conteudo[] = $linha;
    }
}

// Rotas registradas
const MOTIVO_QUERY = 'Laravel 13: Route::any passa a aceitar tambem o verbo HTTP QUERY (navegador e jQuery nao mandam QUERY; as telas nao mudam)';

/** @param string[] $comQuery recebe as rotas em que o verbo QUERY foi tirado */
function rotas(string $dir, array &$comQuery = []): array
{
    $r = [];
    foreach (json_decode(file_get_contents("$dir/rotas.json"), true) as $x) {
        $metodos = str_replace('|HEAD', '', $x['method']);
        $rota = ' ' . $x['uri'] . ($x['name'] ? " ({$x['name']})" : '');
        if (strpos($metodos, '|QUERY') !== false) {
            $metodos = str_replace('|QUERY', '', $metodos);
            $comQuery[] = $metodos . $rota;
        }
        $r[] = $metodos . $rota;
    }
    sort($r);
    return $r;
}
$queryA = $queryB = [];
$rotasA = rotas($dirA, $queryA);
$rotasB = rotas($dirB, $queryB);
$rotasQuery = array_values(array_unique(array_merge(array_diff($queryA, $queryB), array_diff($queryB, $queryA))));
$rotasSoA = array_values(array_diff($rotasA, $rotasB));
$rotasSoB = array_values(array_diff($rotasB, $rotasA));

// Banco
$bancos = [];
foreach (['banco-varredura' => 'apos a varredura', 'banco-fluxos' => 'apos os fluxos'] as $pasta => $rotulo) {
    if (!is_dir("$dirA/$pasta") && !is_dir("$dirB/$pasta")) {
        continue;
    }
    $arqs = array_unique(array_merge(
        array_map('basename', glob("$dirA/$pasta/*.sql") ?: []),
        array_map('basename', glob("$dirB/$pasta/*.sql") ?: [])
    ));
    sort($arqs);
    $dif = [];
    $ig = 0;
    foreach ($arqs as $f) {
        $fa = "$dirA/$pasta/$f";
        $fb = "$dirB/$pasta/$f";
        if (!is_file($fa) || !is_file($fb)) {
            $dif[] = [$f, is_file($fa) ? "so em $GLOBALS[nomeA]" : "so em $GLOBALS[nomeB]", ''];
            continue;
        }
        if (sha1_file($fa) === sha1_file($fb)) {
            $ig++;
            continue;
        }
        $destino = "$pastaDiff/$pasta/" . slug($f) . '.diff';
        @mkdir(dirname($destino), 0777, true);
        $n = diffArquivos($fa, $fb, $destino);
        $dif[] = [$f, "$n linhas", substr($destino, strlen(dirname($dirA)) + 1)];
    }
    $bancos[$rotulo] = ['total' => count($arqs), 'iguais' => $ig, 'dif' => $dif];
}

// Erros no log do app
/**
 * Erros que o proprio app registrou (Laravel ERROR e acima, e PHP Fatal/Warning
 * do Apache), contados por classe de excecao. A mensagem pode ter dado (SQL com
 * valores), entao ela nunca vai para o relatorio: so serve para casar com
 * EXPLICADAS_LOG.
 */
const EXPLICADAS_LOG = [
    ['#Cannot modify header information - headers already sent by \(output started at /var/www/html/vendor/symfony/http-foundation/Response\.php:\d+\)#', 'Laravel 13 (Symfony 8): a rota /usuario ja da 500 (middleware nivel nunca registrado, DEPLOY.md secao 6) e o erro se repete no terminate. Ate o 12 a segunda pagina de erro saia grudada na primeira; no 13 o Symfony tenta mandar cabecalho de novo e o PHP registra um erro fatal. Na tela: uma pagina de erro em vez de duas'],
];

function errosDoLog(string $dir): array
{
    $n = [];
    foreach (@file("$dir/app.log", FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        if (preg_match('/production\.(ERROR|CRITICAL|ALERT|EMERGENCY): /', $l, $m)) {
            $classe = preg_match('/"exception":"\[object\] \(([A-Za-z\\\\]+)\(code/', $l, $c) ? stripslashes($c[1]) : '(sem excecao)';
            $chave = "Laravel $m[1]: $classe";
        } elseif (strpos($l, 'PHP Fatal error') !== false) {
            $chave = 'PHP Fatal error';
        } elseif (strpos($l, 'PHP Warning') !== false) {
            $chave = 'PHP Warning';
        } else {
            continue;
        }
        foreach (EXPLICADAS_LOG as [$padrao, $motivo]) {
            if (preg_match($padrao, $l)) {
                $chave = "explicado: $motivo";
                break;
            }
        }
        $n[$chave] = ($n[$chave] ?? 0) + 1;
    }
    return $n;
}
$logA = errosDoLog($dirA);
$logB = errosDoLog($dirB);
$logLinhas = $logDif = [];
$chavesLog = array_unique(array_merge(array_keys($logA), array_keys($logB)));
sort($chavesLog);
foreach ($chavesLog as $k) {
    $a = $logA[$k] ?? 0;
    $b = $logB[$k] ?? 0;
    $explicado = strpos($k, 'explicado: ') === 0;
    $logLinhas[] = [$k, $a, $b, $a === $b ? 'igual' : ($explicado ? 'diferenca explicada' : 'DIFERENTE')];
    if ($a !== $b && !$explicado) {
        $logDif[] = $k;
    }
}

// Relatorio
$md = [];
$md[] = "# Rede de regressao: `$nomeA` x `$nomeB`";
$md[] = '';
$md[] = "| | `$nomeA` | `$nomeB` |";
$md[] = '|---|---|---|';
$va = parse_ini_string(str_replace(': ', '=', @file_get_contents("$dirA/versao.txt") ?: ''), false, INI_SCANNER_RAW) ?: [];
$vb = parse_ini_string(str_replace(': ', '=', @file_get_contents("$dirB/versao.txt") ?: ''), false, INI_SCANNER_RAW) ?: [];
foreach (['laravel', 'php', 'commit', 'imagem'] as $k) {
    if (isset($va[$k]) || isset($vb[$k])) {
        $md[] = "| $k | " . ($va[$k] ?? '') . ' | ' . ($vb[$k] ?? '') . ' |';
    }
}
$md[] = '';
$md[] = '## Resumo';
$md[] = '';
$md[] = '| | total | identicas | diferenca explicada | so a ordem muda | instavel ja no L8 | status diferente | conteudo diferente | so em ' . $nomeA . ' | so em ' . $nomeB . ' |';
$md[] = '|---|---|---|---|---|---|---|---|---|---|';
$md[] = sprintf('| respostas e notas | %d | %d | %d | %d | %d | %d | %d | %d | %d |', count($ids), count($iguais), count($explicadas), count($ordem), count($instaveis), count($status), count($conteudo), count($soA), count($soB));
foreach ($bancos as $rotulo => $b) {
    $md[] = sprintf('| tabelas %s | %d | %d | | | | | %d | | |', $rotulo, $b['total'], $b['iguais'], count($b['dif']));
}
$md[] = sprintf('| rotas registradas | %d / %d | %d | %d | | | | | %d | %d |', count($rotasA), count($rotasB), count(array_intersect($rotasA, $rotasB)) - count($rotasQuery), count($rotasQuery), count($rotasSoA), count($rotasSoB));
$md[] = sprintf('| tipos de erro no log do app | %d | %d | | | | | %d | | |', count($chavesLog), count($chavesLog) - count($logDif), count($logDif));
$md[] = '';

$secao = function (string $titulo, array $linhas, string $cab) use (&$md) {
    if (!$linhas) {
        return;
    }
    $md[] = "## $titulo";
    $md[] = '';
    $md[] = $cab;
    $md[] = preg_replace('/[^|]+/', '---', $cab);
    foreach ($linhas as $l) {
        $md[] = '| ' . implode(' | ', array_map(fn($c) => str_replace('|', '\\|', (string) $c), (array) $l)) . ' |';
    }
    $md[] = '';
};
$secao('Rotas so em ' . $nomeA, array_map(fn($r) => [$r], $rotasSoA), '| rota |');
$secao('Rotas so em ' . $nomeB, array_map(fn($r) => [$r], $rotasSoB), '| rota |');
$secao('Status diferente', $status, "| chamada | $nomeA | $nomeB |");
$secao('Mesmo status, conteudo diferente', $conteudo, '| chamada | status | linhas alteradas | diff |');
$porMotivo = [];
foreach ($explicadas as [$id, $st, $motivo]) {
    $porMotivo[$motivo][] = $id;
}
if ($rotasQuery) {
    $porMotivo[MOTIVO_QUERY] = array_map(fn($r) => "rota $r", $rotasQuery);
}
$secao('Diferenca explicada (sem efeito visivel; nao conta como diferenca)', array_map(fn($m, $l) => [$m, count($l), implode('<br>', array_slice($l, 0, 5)) . (count($l) > 5 ? '<br>...' : '')], array_keys($porMotivo), $porMotivo), '| motivo | chamadas | exemplos |');
$secao('Mesmas linhas em outra ordem (ORDER BY com empate: o MariaDB devolve os empatados em ordem variavel, ja no L8; nao conta como diferenca)', $ordem, '| chamada | status | linhas alteradas | diff |');
$secao('Instavel ja no L8 (mesmo status; o conteudo muda entre duas rodadas do L8; nao conta como diferenca)', $instaveis, '| chamada | status | motivo | diff |');
$secao('Chamadas so em ' . $nomeA, array_map(fn($r) => [$r], $soA), '| chamada |');
$secao('Chamadas so em ' . $nomeB, array_map(fn($r) => [$r], $soB), '| chamada |');
foreach ($bancos as $rotulo => $b) {
    $secao("Tabelas diferentes $rotulo", $b['dif'], '| tabela | diferenca | diff |');
}
$secao('Erros no log do app (contagem por classe de excecao; a mensagem nao entra no relatorio)', $logLinhas, "| erro | $nomeA | $nomeB | |");
$md[] = '## Normalizacoes aplicadas antes de comparar';
$md[] = '';
foreach (Normalizador::REGRAS as $r) {
    $md[] = "- $r";
}
$md[] = '';

file_put_contents($relatorio, implode("\n", $md));
$total = count($status) + count($conteudo) + count($soA) + count($soB) + count($rotasSoA) + count($rotasSoB)
    + array_sum(array_map(fn($b) => count($b['dif']), $bancos)) + count($logDif);
fwrite(STDERR, sprintf("[comparar] %d diferencas (fora da conta: %d explicadas, %d so de ordem, %d instaveis ja no L8). Relatorio: %s\n", $total, count($explicadas), count($ordem), count($instaveis), $relatorio));
exit($total === 0 ? 0 : 1);
