<?php

/**
 * Executa a rede contra um app no ar e grava tudo em --saida.
 * Normalmente chamado pelo rede.sh, que sobe o ambiente antes.
 *
 * php rodar.php --url=http://127.0.0.1:8088 --saida=saida/l8 --compose=docker-compose.yaml [--so=varredura|fluxos]
 */

require __DIR__ . '/lib/Cliente.php';
require __DIR__ . '/lib/Registro.php';
require __DIR__ . '/lib/Banco.php';

$o = getopt('', ['url:', 'saida:', 'compose:', 'so::']);
$url = $o['url'] ?? 'http://127.0.0.1:8088';
$saida = $o['saida'] ?? exit("--saida obrigatorio\n");
$compose = $o['compose'] ?? __DIR__ . '/docker-compose.yaml';
$so = $o['so'] ?? 'tudo';

$cred = parse_ini_file(__DIR__ . '/saida/credenciais.env');
$cfg = require __DIR__ . '/rotas.php';
// "agora" do app, gravado pelo rede.sh (relogio: 2026-08-27 10:00:00 -03)
$relogio = preg_match('/^relogio: (.+)$/m', (string) @file_get_contents("$saida/versao.txt"), $m) ? $m[1] : null;
// Hashes de senha do snapshot: os que nao mudaram ficam no dump como estao;
// um hash novo (senha trocada ou refeita no login) aparece como <HASH NOVO>.
preg_match_all('/\$2[aby]\$\d\d\$[.\/A-Za-z0-9]{53}/', (string) file_get_contents(__DIR__ . '/saida/snapshot.sql'), $hashes);
$reg = new Registro($saida, $relogio, array_unique($hashes[0]));
$banco = new Banco();

$rotas = json_decode(file_get_contents("$saida/rotas.json"), true);
if (!is_array($rotas)) {
    exit("rotas.json invalido\n");
}
$gets = [];
foreach ($rotas as $r) {
    if (in_array('GET', explode('|', $r['method']), true)) {
        $gets[$r['uri']] = $r;
    }
}
ksort($gets);

function info(string $m): void
{
    fwrite(STDERR, '[rodar] ' . $m . "\n");
}

function caminho(string $uri, array $valores): string
{
    $i = 0;
    return preg_replace_callback('/\{\w+\??\}/', function () use (&$i, $valores) {
        return rawurlencode((string) ($valores[$i++] ?? ''));
    }, $uri);
}

function restaurarSnapshot(string $compose): void
{
    $cmd = sprintf(
        'docker compose -f %s exec -T mariadb mariadb -uroot -pregressao < %s',
        escapeshellarg($compose),
        escapeshellarg(__DIR__ . '/saida/snapshot.sql')
    );
    exec($cmd, $out, $rc);
    if ($rc !== 0) {
        throw new RuntimeException("falha ao restaurar snapshot ($rc)");
    }
}

function caiuSessao(Resposta $r): bool
{
    return $r->status === 302 && preg_match('#/login$#', (string) $r->location());
}

// ---------------------------------------------------------------------------
// Varredura GET
// ---------------------------------------------------------------------------
function varredura(string $url, array $gets, array $cfg, array $cred, Registro $reg, Banco $banco, string $prefixo = 'varredura'): void
{
    // 1. Sem login: todo GET deve mandar para o login (ou ser publico), igual nas duas versoes.
    if ($prefixo === 'varredura') {
        $anon = new Cliente($url, $reg->pastaTmp());
        foreach ($gets as $uri => $rota) {
            if ($uri === 'logout') {
                continue;
            }
            $r = $anon->get(caminho($uri, array_fill(0, 6, '1')));
            $reg->registrar("anonimo/GET $uri", $r);
        }
    }

    // 2. Logado, em cada base.
    foreach (Banco::BASES as $base) {
        info("$prefixo em $base");
        $c = new Cliente($url, $reg->pastaTmp());
        $reg->registrar("$prefixo/$base/login", $c->login($cred['REGRESSAO_EMAIL'], $cred['REGRESSAO_SENHA'], $base));

        foreach ($gets as $uri => $rota) {
            if (isset($cfg['FORA'][$uri])) {
                continue;
            }
            $chamadas = [];
            if (preg_match_all('/\{(\w+)\??\}/', $uri, $m) && $m[1]) {
                if (!isset($cfg['PARAMETROS'][$uri])) {
                    $reg->anotar("$prefixo/$base/GET $uri", ['situacao' => 'parametro sem mapa']);
                    continue;
                }
                [$onde, $sql] = $cfg['PARAMETROS'][$uri];
                try {
                    $linhas = $banco->linhas($onde === 'acesso' ? 'schmitt_acesso' : $base, $sql);
                } catch (PDOException $e) {
                    $reg->anotar("$prefixo/$base/GET $uri", ['situacao' => 'erro na consulta do mapa', 'erro' => $e->getMessage()]);
                    continue;
                }
                if (!$linhas) {
                    $reg->anotar("$prefixo/$base/GET $uri", ['situacao' => 'sem dados para o parametro']);
                    continue;
                }
                foreach ($linhas as $linha) {
                    $valores = array_values($linha);
                    $chamadas["GET $uri [" . implode(',', $valores) . ']'] = [caminho($uri, $valores), []];
                }
            } else {
                $chamadas["GET $uri"] = [$uri, []];
                $variantes = $cfg['VARIANTES'][$uri] ?? [];
                if (is_string($variantes)) {
                    [$onde, $sql] = $cfg['VARIANTES_SQL'][$variantes];
                    $variantes = $banco->linhas($onde === 'acesso' ? 'schmitt_acesso' : $base, $sql);
                }
                foreach ($variantes as $q) {
                    $chamadas["GET $uri ?" . http_build_query($q)] = [$uri, $q];
                }
            }
            foreach ($chamadas as $id => [$caminho, $query]) {
                $r = $c->get($caminho, $query);
                $reg->registrar("$prefixo/$base/$id", $r);
                if (caiuSessao($r)) {
                    $reg->anotar("$prefixo/$base/$id", ['situacao' => 'sessao caiu; novo login']);
                    $c->login($cred['REGRESSAO_EMAIL'], $cred['REGRESSAO_SENHA'], $base);
                }
            }
        }
    }
}

$inicio = microtime(true);
if ($so === 'tudo' || $so === 'varredura') {
    varredura($url, $gets, $cfg, $cred, $reg, $banco);
    info('despejando banco apos a varredura');
    $banco->despejar("$saida/banco-varredura", $reg->normalizador(), $compose);
}

if ($so === 'tudo' || $so === 'fluxos') {
    info('restaurando snapshot para os fluxos');
    restaurarSnapshot($compose);
    require __DIR__ . '/fluxos.php';
    $fluxos = new Fluxos($url, $cred, $reg, $banco, __DIR__ . '/fixtures', $rotas);
    $fluxos->executar();
    // De novo todas as telas, agora com o que os fluxos gravaram (solicitacao,
    // pedido, carimbo...): rotas com parametro que antes ficaram sem dados.
    varredura($url, $gets, $cfg, $cred, $reg, $banco, 'pos-fluxos');
    info('post vazio em cada rota de escrita');
    $fluxos->postVazio();
    info('despejando banco apos os fluxos');
    $banco->despejar("$saida/banco-fluxos", $reg->normalizador(), $compose);
}

file_put_contents("$saida/duracao.txt", round(microtime(true) - $inicio) . "s\n");
info('fim');
