<?php

/**
 * Cliente HTTP minimo (curl) com sessao propria: um por base, como um usuario
 * com uma aba aberta. Nao segue redirect sozinho, para que o redirect apareca
 * no registro como resposta (status + Location).
 */
class Cliente
{
    private string $url;
    private string $cookies;
    private ?string $token = null;

    public function __construct(string $url, string $pastaTmp)
    {
        $this->url = rtrim($url, '/');
        @mkdir($pastaTmp, 0777, true);
        $this->cookies = tempnam($pastaTmp, 'cookies-');
    }

    public function __destruct()
    {
        @unlink($this->cookies);
    }

    public function token(): ?string
    {
        return $this->token;
    }

    public function get(string $caminho, array $query = [], array $cabecalhos = []): Resposta
    {
        $url = $this->montarUrl($caminho, $query);
        return $this->executar('GET', $url, null, $cabecalhos);
    }

    /** POST de formulario (application/x-www-form-urlencoded ou multipart se houver arquivo). */
    public function post(string $caminho, array $dados = [], array $cabecalhos = []): Resposta
    {
        return $this->enviar('POST', $caminho, $dados, $cabecalhos);
    }

    /** Requisicao como o jQuery das telas faz: X-Requested-With + X-CSRF-TOKEN. */
    public function ajax(string $metodo, string $caminho, array $dados = [], bool $json = false): Resposta
    {
        $cab = [
            'X-Requested-With: XMLHttpRequest',
            'Accept: application/json, text/javascript, */*; q=0.01',
        ];
        if ($metodo === 'GET') {
            return $this->get($caminho, $dados, $cab);
        }
        if ($json) {
            $dados['_token'] = $dados['_token'] ?? $this->token;
            $cab[] = 'Content-Type: application/json';
            $cab[] = 'X-CSRF-TOKEN: ' . $this->token;
            return $this->executar($metodo, $this->montarUrl($caminho), json_encode($dados), $cab);
        }
        $cab[] = 'X-CSRF-TOKEN: ' . $this->token;
        return $this->enviar($metodo, $caminho, $dados, $cab);
    }

    /**
     * Formularios com PATCH/DELETE vao como POST + _method, igual ao
     * `@method('PATCH')` das blades.
     */
    public function enviar(string $metodo, string $caminho, array $dados, array $cabecalhos = []): Resposta
    {
        $dados['_token'] = $dados['_token'] ?? $this->token;
        if ($metodo !== 'POST' && $metodo !== 'GET') {
            $dados['_method'] = $metodo;
        }
        $temArquivo = false;
        array_walk_recursive($dados, function ($v) use (&$temArquivo) {
            if ($v instanceof CURLFile) {
                $temArquivo = true;
            }
        });
        $corpo = $temArquivo ? $this->achatar($dados) : http_build_query($dados);
        return $this->executar('POST', $this->montarUrl($caminho), $corpo, $cabecalhos);
    }

    /** Corpo cru (ex.: JSON do webhook do Telegram), sem token nem cabecalhos do jQuery. */
    public function bruto(string $metodo, string $caminho, string $corpo, array $cabecalhos = []): Resposta
    {
        return $this->executar($metodo, $this->montarUrl($caminho), $corpo, $cabecalhos);
    }

    public function login(string $email, string $senha, string $base): Resposta
    {
        $this->get('/login');
        return $this->post('/login', ['email' => $email, 'password' => $senha, 'base' => $base]);
    }

    private function montarUrl(string $caminho, array $query = []): string
    {
        $url = preg_match('#^https?://#', $caminho) ? $caminho : $this->url . '/' . ltrim($caminho, '/');
        if ($query) {
            $url .= (strpos($url, '?') === false ? '?' : '&') . http_build_query($query);
        }
        return $url;
    }

    /** multipart com arrays: a[b][c] => valor */
    private function achatar(array $dados, string $prefixo = ''): array
    {
        $saida = [];
        foreach ($dados as $k => $v) {
            $chave = $prefixo === '' ? (string) $k : $prefixo . '[' . $k . ']';
            if (is_array($v)) {
                $saida += $this->achatar($v, $chave);
            } else {
                $saida[$chave] = $v;
            }
        }
        return $saida;
    }

    private function executar(string $metodo, string $url, $corpo, array $cabecalhos): Resposta
    {
        $ch = curl_init($url);
        $cabecalhosResposta = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->cookies,
            CURLOPT_COOKIEFILE => $this->cookies,
            CURLOPT_HTTPHEADER => array_merge(['Accept-Language: pt-BR,pt;q=0.9'], $cabecalhos),
            CURLOPT_TIMEOUT => 300,
            CURLOPT_USERAGENT => 'regressao-dschmitt/1.0',
            CURLOPT_HEADERFUNCTION => function ($ch, $linha) use (&$cabecalhosResposta) {
                $partes = explode(':', $linha, 2);
                if (count($partes) === 2) {
                    $cabecalhosResposta[strtolower(trim($partes[0]))][] = trim($partes[1]);
                }
                return strlen($linha);
            },
        ]);
        if ($corpo !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $corpo);
        }
        $inicio = microtime(true);
        $corpoResposta = curl_exec($ch);
        if ($corpoResposta === false) {
            $erro = curl_error($ch);
            throw new RuntimeException("Falha HTTP em $metodo $url: $erro");
        }
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        $resposta = new Resposta($metodo, $url, $status, $cabecalhosResposta, $corpoResposta, microtime(true) - $inicio);
        $antes = $this->token;
        if ($t = $resposta->csrf()) {
            $this->token = $t;
        }
        // Tokens da sessao que podem aparecer em qualquer lugar do corpo
        // (scripts, JSON): o Registro troca todos por <CSRF>.
        $resposta->tokens = array_values(array_unique(array_filter([$antes, $this->token])));
        return $resposta;
    }
}

class Resposta
{
    public array $tokens = [];

    public function __construct(
        public string $metodo,
        public string $url,
        public int $status,
        public array $cabecalhos,
        public string $corpo,
        public float $tempo
    ) {
    }

    public function cabecalho(string $nome): ?string
    {
        return $this->cabecalhos[strtolower($nome)][0] ?? null;
    }

    public function tipo(): string
    {
        return strtolower(trim(explode(';', (string) $this->cabecalho('content-type'))[0]));
    }

    public function location(): ?string
    {
        return $this->cabecalho('location');
    }

    public function csrf(): ?string
    {
        if (strpos($this->tipo(), 'html') === false) {
            return null;
        }
        if (preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $this->corpo, $m)) {
            return $m[1];
        }
        if (preg_match('/name="_token"\s+value="([^"]+)"/i', $this->corpo, $m)) {
            return $m[1];
        }
        return null;
    }

    public function json()
    {
        return json_decode($this->corpo, true);
    }
}
