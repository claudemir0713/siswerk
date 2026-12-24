<?php

namespace App\Services\Sinapi;

use Illuminate\Support\Facades\Http;

/**
 * Fonte oficial: pagina(s) publica(s) da CAIXA configurada(s) em config/sinapi.php. Le somente a lista de arquivos mensais publicada
 * (HTML estatico) e baixa o ZIP/XLSX. NAO usa API, endpoint interno nem scraping da consulta de precos. Apenas HTTPS e dominios permitidos,
 * inclusive em redirecionamentos. A URL do arquivo nunca e fixa: vem do que a pagina publica no momento.
 */
class SinapiArquivoCaixaService implements SinapiFonteInterface
{
    public function urlPermitida(string $url): bool
    {
        $p = parse_url($url);
        if (!$p || strtolower($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass'])) {
            return false;
        }
        $host = strtolower($p['host']);
        foreach ((array) config('sinapi.fonte.dominios') as $d) {
            $d = strtolower(ltrim($d, '.'));
            if ($d !== '' && ($host === $d || substr($host, -strlen($d) - 1) === '.' . $d)) {
                return true;
            }
        }
        return false;
    }

    private function cliente(int $timeout)
    {
        $max = (int) config('sinapi.fonte.redirecionamentos_max', 5);
        $self = $this;
        return Http::timeout($timeout)->connectTimeout(30)->withHeaders(['User-Agent' => config('sinapi.fonte.user_agent')])->withOptions([
            'verify' => true,
            'allow_redirects' => [
                'max' => $max, 'strict' => true, 'protocols' => ['https'], 'track_redirects' => true,
                'on_redirect' => function ($request, $response, $uri) use ($self) {
                    if (!$self->urlPermitida((string) $uri)) {
                        throw new \RuntimeException('Redirecionamento para domínio não permitido: ' . $uri->getHost());
                    }
                },
            ],
        ]);
    }

    /**
     * Estrategia 1 (modo "sharepoint", autorizada): a CAIXA monta a lista de downloads por JavaScript a partir de listas do SharePoint do proprio
     * site; consultamos somente a categoria dos relatorios mensais (leitura). Estrategia 2 (modo "html" ou como reserva): links no HTML da pagina.
     */
    public function listar(): array
    {
        $erros = [];
        if ((string) config('sinapi.fonte.modo', 'sharepoint') === 'sharepoint') {
            try {
                $l = $this->listarSharepoint();
                if ($l) {
                    return $l;
                }
                $erros[] = 'A lista de downloads da CAIXA veio vazia.';
            } catch (\Throwable $e) {
                $erros[] = 'Lista do SharePoint da CAIXA: ' . $e->getMessage();
            }
        }
        return $this->listarHtml($erros);
    }

    private function listarSharepoint(): array
    {
        $cfg = (array) config('sinapi.fonte.sharepoint');
        $p = parse_url((string) config('sinapi.fonte.pagina_url'));
        $raiz = 'https://' . ($p['host'] ?? '');
        if (empty($p['host']) || !$this->urlPermitida($raiz . '/')) {
            throw new \RuntimeException('domínio da fonte não permitido ou sem HTTPS.');
        }
        $cli = $this->cliente((int) config('sinapi.fonte.timeout_pagina', 60))->withHeaders(['Accept' => 'application/json;odata=verbose']);
        $id = (int) ($cfg['categoria_id'] ?? 0);
        $titulo = (string) ($cfg['categoria_titulo'] ?? '');
        if ($titulo !== '') {                                       // resolve pelo titulo: o ID pode mudar
            $rc = $cli->get($raiz . "/_api/web/lists/getbytitle('" . ($cfg['lista_categorias'] ?? 'LT_T077_Downloads_Categorias') . "')/Items", [
                '$select' => 'ID,Title', '$filter' => "Title eq '" . str_replace("'", "''", $titulo) . "'", '$top' => 5,
            ]);
            if ($rc->successful()) {
                $achadas = $rc->json('d.results') ?? [];
                if (count($achadas) === 1) {
                    $id = (int) $achadas[0]['ID'];
                }
            }
        }
        if ($id <= 0) {
            throw new \RuntimeException('categoria dos relatórios mensais não encontrada.');
        }
        $r = $cli->get($raiz . "/_api/web/lists/getbytitle('" . ($cfg['lista_arquivos'] ?? 'Downloads') . "')/Items", [
            '$select' => 'Title,Modified,File_x0020_Type,FileLeafRef,EncodedAbsUrl,FileSizeDisplay,Categoria/ID', '$expand' => 'Categoria',
            '$filter' => 'Categoria/ID eq ' . $id . ' and FSObjType eq 0 and OData__ModerationStatus eq 0', '$top' => (int) ($cfg['max_itens'] ?? 300), '$orderby' => 'Modified desc',
        ]);
        if (!$r->successful()) {
            throw new \RuntimeException('a lista respondeu HTTP ' . $r->status() . '.');
        }
        $itens = $r->json('d.results');
        if (!is_array($itens)) {
            throw new \RuntimeException('resposta inesperada da lista.');
        }
        $exts = (array) config('sinapi.fonte.extensoes');
        $porComp = [];
        foreach ($itens as $it) {
            $nome = (string) ($it['FileLeafRef'] ?? '');
            $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
            if ($nome === '' || !in_array($ext, $exts, true) || preg_match('/pdf|csv/i', $nome)) {
                continue;
            }
            $url = preg_replace('~^http://~i', 'https://', (string) ($it['EncodedAbsUrl'] ?? ''));
            $comp = $this->competenciaDoNome($nome);
            if ($comp === null || !$this->urlPermitida($url)) {
                continue;
            }
            // lista ordenada do mais novo para o mais antigo: a primeira ocorrencia da competencia vence (prefere ZIP)
            if (!isset($porComp[$comp]) || ($ext === 'zip' && $porComp[$comp]['ext'] !== 'zip')) {
                $porComp[$comp] = ['competencia' => $comp, 'nome' => mb_substr($nome, 0, 200), 'url' => $url, 'ext' => $ext,
                    'assinatura' => trim((string) ($it['Modified'] ?? '') . '|' . (string) ($it['FileSizeDisplay'] ?? ''), '|') ?: null];
            }
        }
        ksort($porComp);
        return array_values(array_map(function ($l) {
            return ['competencia' => $l['competencia'], 'nome' => $l['nome'], 'url' => $l['url'], 'assinatura' => $l['assinatura']];
        }, $porComp));
    }

    private function listarHtml(array $errosAnteriores = []): array
    {
        $paginas = array_merge([config('sinapi.fonte.pagina_url')], (array) config('sinapi.fonte.paginas_extra'));
        $achados = [];
        $erros = $errosAnteriores;
        foreach (array_filter($paginas) as $pg) {
            if (!$this->urlPermitida($pg)) {
                $erros[] = 'Página fora dos domínios permitidos ou sem HTTPS: ' . $pg;
                continue;
            }
            try {
                $r = $this->cliente((int) config('sinapi.fonte.timeout_pagina', 60))->get($pg);
                if (!$r->successful()) {
                    $erros[] = 'A página ' . $pg . ' respondeu HTTP ' . $r->status() . '.';
                    continue;
                }
                $html = substr($r->body(), 0, 5 * 1024 * 1024);
                foreach ($this->extrairLinks($html, $pg) as $l) {
                    $achados[$l['competencia'] . '|' . $l['url']] = $l;
                }
            } catch (\Throwable $e) {
                $erros[] = 'Falha ao consultar ' . $pg . ': ' . $e->getMessage();
            }
        }
        if (!$achados && $erros) {
            throw new \RuntimeException(implode(' ', $erros));
        }
        // um arquivo por competencia: prefere ZIP
        $porComp = [];
        foreach ($achados as $l) {
            $c = $l['competencia'];
            if (!isset($porComp[$c]) || ($l['ext'] === 'zip' && $porComp[$c]['ext'] !== 'zip')) {
                $porComp[$c] = $l;
            }
        }
        ksort($porComp);
        return array_values(array_map(function ($l) {
            return ['competencia' => $l['competencia'], 'nome' => $l['nome'], 'url' => $l['url']];
        }, $porComp));
    }

    /** Extrai links de arquivo do HTML e resolve a competencia pelo nome. Publico para teste. */
    public function extrairLinks(string $html, string $base): array
    {
        $dom = new \DOMDocument();
        $uso = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($uso);
        $exts = (array) config('sinapi.fonte.extensoes');
        $rx = (string) config('sinapi.fonte.link_regex');
        $out = [];
        foreach ($dom->getElementsByTagName('a') as $a) {
            $href = trim((string) $a->getAttribute('href'));
            if ($href === '') {
                continue;
            }
            $url = $this->resolver($href, $base);
            if (!$url || !$this->urlPermitida($url)) {
                continue;
            }
            $path = parse_url($url, PHP_URL_PATH) ?: '';
            $nome = rawurldecode(basename($path));
            $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
            if (!in_array($ext, $exts, true)) {
                continue;
            }
            $alvo = strtolower($nome . ' ' . $a->textContent);
            if ($rx !== '') {
                if (!@preg_match('~' . str_replace('~', '\~', $rx) . '~i', $url . ' ' . $a->textContent)) {
                    continue;
                }
            } elseif (strpos($alvo, 'sinapi') === false) {
                continue;
            }
            if (preg_match('/pdf|csv/i', $nome)) {
                continue;
            }
            $comp = $this->competenciaDoNome($nome);
            if ($comp === null) {
                continue;
            }
            $out[] = ['competencia' => $comp, 'nome' => mb_substr($nome, 0, 200), 'url' => $url, 'ext' => $ext];
        }
        return $out;
    }

    /** AAAA-MM ou MMAAAA no nome do arquivo; valida faixa plausivel (nunca alem do proximo mes). */
    public function competenciaDoNome(string $nome): ?string
    {
        $nome = pathinfo($nome, PATHINFO_FILENAME);
        $ano = $mes = null;
        if (preg_match('/(20\d{2})[-_.]?(0[1-9]|1[0-2])(?!\d)/', $nome, $m)) {
            $ano = (int) $m[1]; $mes = (int) $m[2];
        } elseif (preg_match('/(?<!\d)(0[1-9]|1[0-2])[-_.]?(20\d{2})(?!\d)/', $nome, $m)) {
            $mes = (int) $m[1]; $ano = (int) $m[2];
        }
        if (!$ano) {
            return null;
        }
        $limite = (int) date('Y') * 12 + (int) date('n') + 1;
        if ($ano < 2020 || $ano * 12 + $mes > $limite) {
            return null;
        }
        return sprintf('%04d-%02d', $ano, $mes);
    }

    private function resolver(string $href, string $base): ?string
    {
        if (preg_match('~^https://~i', $href)) {
            return $href;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $href) || strpos($href, '//') === 0) {
            return null;                                   // http:, javascript:, mailto:, //host ... nunca aceitos
        }
        $p = parse_url($base);
        if (!$p || empty($p['host'])) {
            return null;
        }
        $raiz = 'https://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if ($href[0] === '/') {
            return $raiz . $href;
        }
        $dir = rtrim(dirname($p['path'] ?? '/'), '/');
        return $raiz . $dir . '/' . $href;
    }

    public function assinatura(string $url): ?string
    {
        if (!$this->urlPermitida($url)) {
            return null;
        }
        try {
            $r = $this->cliente(60)->head($url);
            if (!$r->successful()) {
                return null;
            }
            $s = trim($r->header('Content-Length') . '|' . $r->header('ETag') . '|' . $r->header('Last-Modified'), '|');
            return $s === '' || $s === '||' ? null : $s;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function baixar(string $url, string $destino, int $timeout, int $maxBytes): array
    {
        if (!$this->urlPermitida($url)) {
            throw new \RuntimeException('URL fora dos domínios permitidos ou sem HTTPS.');
        }
        $parcial = $destino . '.parcial';
        @unlink($parcial);
        try {
            $r = $this->cliente($timeout)->withOptions([
                'sink' => $parcial,
                'progress' => function ($total, $baixado) use ($maxBytes) {
                    if ($baixado > $maxBytes) {
                        throw new \RuntimeException('O arquivo excede o tamanho máximo permitido de ' . round($maxBytes / 1048576) . ' MB.');
                    }
                },
            ])->get($url);
            if (!$r->successful()) {
                throw new \RuntimeException('O servidor respondeu HTTP ' . $r->status() . ' ao baixar o arquivo.');
            }
            $tam = (int) filesize($parcial);
            if ($tam <= 0 || $tam > $maxBytes) {
                throw new \RuntimeException($tam <= 0 ? 'O arquivo baixado está vazio.' : 'O arquivo excede o tamanho máximo permitido.');
            }
            $mime = $this->mime($parcial) ?: strtolower(trim(explode(';', (string) $r->header('Content-Type'))[0]));
            rename($parcial, $destino);
            return ['tamanho' => $tam, 'mime' => $mime, 'sha256' => hash_file('sha256', $destino), 'nome' => mb_substr(rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))), 0, 200)];
        } catch (\Throwable $e) {
            @unlink($parcial);
            throw $e;
        }
    }

    public static function mime(string $arq): string
    {
        if (!function_exists('finfo_open')) {
            return '';
        }
        $f = finfo_open(FILEINFO_MIME_TYPE);
        $m = $f ? (string) finfo_file($f, $arq) : '';
        if ($f) {
            finfo_close($f);
        }
        return $m;
    }
}
