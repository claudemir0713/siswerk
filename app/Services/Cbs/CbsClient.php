<?php

namespace App\Services\Cbs;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Cache;

/**
 * Cliente HTTP da API de Apuracao Assistida da CBS (Receita Federal). Nao grava nada no banco.
 * Fluxo: token OAuth2 (client credentials, 1 h, maximo 2 por hora => cache) -> POST da consulta (tiquete) -> situacao -> download (urlAssinada).
 * A urlAssinada e um segredo temporario: nunca e logada nem devolvida a quem chama alem do JSON baixado.
 */
class CbsClient
{
    /** @var callable|null function(string $metodo, string $url, array $opcoes): array{0:int,1:string} (testes) */
    public $transporte = null;

    /** Conteudo bruto do ultimo arquivo de retorno baixado (para quem chama guardar o original). */
    public ?string $ultimoBruto = null;

    public function token(string $clientId, string $secret): string
    {
        $chave = 'cbs_token_'.sha1($clientId);
        $guardado = Cache::get($chave);
        if (is_string($guardado) && $guardado !== '') {
            return $guardado;
        }

        $opcoes = ['form_params' => ['grant_type' => 'client_credentials'], 'headers' => ['Accept' => 'application/json']];
        if (config('cbs.token_modo') === 'body') {
            $opcoes['form_params'] += ['client_id' => $clientId, 'client_secret' => $secret];
        } else {
            $opcoes['auth'] = [$clientId, $secret];
        }
        [$http, $corpo] = $this->chamar('POST', (string) config('cbs.token_url'), $opcoes);
        $j = json_decode($corpo, true);
        if ($http === 429) {
            throw new CbsException('A Receita limita a 2 tokens por hora por credencial e esse limite foi atingido. Aguarde cerca de 1 hora e tente de novo (não clique repetidas vezes).', 'TOKEN_LIMITE', 429);
        }
        if ($http !== 200 || empty($j['access_token'])) {
            throw new CbsException($http === 401 || $http === 400
                ? 'A Receita recusou as credenciais (client_id/client_secret). Gere a credencial novamente no portal e cadastre aqui.'
                : 'Não foi possível obter o token da Receita (HTTP '.$http.').', 'TOKEN', $http);
        }
        $ttl = max(60, min(3300, (int) ($j['expires_in'] ?? 3600) - 120));
        Cache::put($chave, $j['access_token'], $ttl);

        return $j['access_token'];
    }

    public function esquecerToken(string $clientId): void
    {
        Cache::forget('cbs_token_'.sha1($clientId));
    }

    /** @return array{tiquete:string,tea:int} */
    public function solicitar(string $tipo, string $ni, string $token): array
    {
        $rota = config("cbs.tipos.$tipo");
        if (!$rota) {
            throw new CbsException('Tipo de consulta inválido.');
        }
        // sem webhook: urlRetorno vazia, a situacao e consultada por polling (nao expoe rota publica)
        [$http, $corpo] = $this->chamar('POST', config('cbs.api')."/$rota/$ni", ['headers' => $this->cab($token), 'json' => ['urlRetorno' => '']]);
        $j = json_decode($corpo, true) ?: [];
        if ($http !== 201 || empty($j['tiqueteSolicitacao'])) {
            throw $this->erroApi($http, $j, 'Não foi possível enviar a consulta à Receita');
        }

        return ['tiquete' => (string) $j['tiqueteSolicitacao'], 'tea' => (int) ($j['tEASegundos'] ?? -1)];
    }

    /** @return array{situacao:string,codigo_erro:?string,mensagem_erro:?string} */
    public function situacao(string $tiquete, string $token): array
    {
        [$http, $corpo] = $this->chamar('GET', config('cbs.api').'/situacao/'.rawurlencode($tiquete), ['headers' => $this->cab($token)]);
        $j = json_decode($corpo, true) ?: [];
        if ($http !== 200 || empty($j['situacao'])) {
            throw $this->erroApi($http, $j, 'Não foi possível consultar a situação na Receita');
        }

        return ['situacao' => (string) $j['situacao'], 'codigo_erro' => $j['codigoErro'] ?? null, 'mensagem_erro' => $j['mensagemErro'] ?? null];
    }

    /** Baixa o JSON de retorno (2 passos: urlAssinada com Bearer, depois GET na URL assinada SEM Bearer). */
    public function baixar(string $tiquete, string $token): array
    {
        $this->ultimoBruto = null;
        [$http, $corpo] = $this->chamar('GET', config('cbs.api').'/download/'.rawurlencode($tiquete), ['headers' => $this->cab($token)]);
        $j = json_decode($corpo, true) ?: [];
        if ($http !== 200 || empty($j['urlAssinada'])) {
            throw $this->erroApi($http, $j, 'Arquivo de retorno indisponível');
        }
        [$http2, $dados] = $this->chamar('GET', (string) $j['urlAssinada'], ['headers' => ['Accept' => 'application/json']]);
        if ($http2 === 200) {
            $this->ultimoBruto = $dados;
        }
        $arquivo = json_decode($dados, true);
        if ($http2 !== 200 || !is_array($arquivo)) {
            throw new CbsException('Não foi possível baixar o arquivo de retorno da Receita (HTTP '.$http2.').', 'DOWNLOAD', $http2);
        }

        return $arquivo;
    }

    private function cab(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
    }

    private function erroApi(int $http, array $j, string $prefixo): CbsException
    {
        $cod = $j['codigoErro'] ?? null;
        $msg = $j['mensagemErro'] ?? null;
        $txt = match (true) {
            $http === 401 => 'não autorizado (token ou credencial sem acesso a este CNPJ)',
            $http === 429 => 'limite de chamadas da Receita atingido',
            default => $msg ?: 'HTTP '.$http,
        };

        return new CbsException($prefixo.': '.$txt.($cod && $cod !== 'NAO_AUTORIZADO' ? " [$cod]" : '').'.', $cod, $http);
    }

    /** @return array{0:int,1:string} */
    private function chamar(string $metodo, string $url, array $opcoes): array
    {
        if ($this->transporte) {
            return ($this->transporte)($metodo, $url, $opcoes);
        }
        try {
            $r = (new Client(['timeout' => (int) config('cbs.http_timeout'), 'http_errors' => false, 'verify' => true]))->request($metodo, $url, $opcoes);

            return [$r->getStatusCode(), (string) $r->getBody()];
        } catch (\Throwable $e) {
            // a mensagem do Guzzle pode conter a URL (inclusive a assinada): nao repassar
            throw new CbsException('Falha de comunicação com a Receita Federal. Tente novamente.', 'REDE');
        }
    }
}
