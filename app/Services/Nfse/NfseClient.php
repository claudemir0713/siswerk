<?php

namespace App\Services\Nfse;

use GuzzleHttp\Client;

/**
 * Cliente HTTP da Sefin Nacional (mTLS com o A1). Enderecos, caminhos e nomes dos campos do envelope vem de config/nfse.php.
 * Nao grava nada: devolve o resultado normalizado e quem chama (NfseService) persiste.
 *
 * Resultado: ['status'=>int, 'chave'=>?string, 'id_dps'=>?string, 'xml'=>?string, 'erros'=>[['Codigo','Descricao']], 'bruto'=>string]
 */
class NfseClient
{
    /** @var callable|null function(string $metodo, string $url, array $opcoes): array{0:int,1:string} (testes) */
    public $transporte = null;

    /** @var string[] */
    private array $temporarios = [];

    public function __destruct()
    {
        foreach ($this->temporarios as $a) {
            @unlink($a);
        }
    }

    public function base(int $ambiente): string
    {
        $url = config("nfse.ambientes.$ambiente.sefin");
        if (! $url) {
            throw new NfseException('Ambiente da NFS-e inválido.');
        }

        return rtrim((string) $url, '/');
    }

    public function emitir(string $dpsAssinado, int $ambiente, array $pem): array
    {
        $corpo = [config('nfse.envio.campo_dps') => $this->empacotar($dpsAssinado)];

        return $this->resposta($this->chamar('POST', $this->url($ambiente, 'emitir'), $pem, ['json' => $corpo]), 'campo_nfse');
    }

    public function consultar(string $chave, int $ambiente, array $pem): array
    {
        return $this->resposta($this->chamar('GET', $this->url($ambiente, 'consultar', ['chave' => $chave]), $pem), 'campo_nfse');
    }

    /** Recupera a chave de acesso pelo Id da DPS (so o certificado de um ator da nota recebe a chave). */
    public function consultarDps(string $idDps, int $ambiente, array $pem): array
    {
        // a Sefin espera so os 42 digitos (sem o prefixo "DPS" do atributo Id do XML): confirmado em homologacao (E2400 "deve conter 42 numeros")
        $idDps = preg_replace('/\D/', '', $idDps);

        return $this->resposta($this->chamar('GET', $this->url($ambiente, 'consultar_dps', ['id' => $idDps]), $pem), 'campo_nfse');
    }

    public function registrarEvento(string $chave, string $eventoAssinado, int $ambiente, array $pem): array
    {
        $corpo = [config('nfse.envio.campo_evento') => $this->empacotar($eventoAssinado)];

        return $this->resposta($this->chamar('POST', $this->url($ambiente, 'eventos', ['chave' => $chave]), $pem, ['json' => $corpo]), 'campo_evento');
    }

    /** Parametros do municipio (convenio): ajuda a conferir aliquota/servicos antes de emitir. */
    public function convenio(string $municipio, int $ambiente, array $pem): array
    {
        $r = $this->chamar('GET', $this->url($ambiente, 'convenio', ['municipio' => $municipio]), $pem);

        return ['status' => $r[0], 'dados' => json_decode($r[1], true), 'bruto' => $r[1]];
    }

    /* ------------------------------------------------------------------ interno */

    private function url(int $ambiente, string $caminho, array $vars = []): string
    {
        $c = (string) config("nfse.caminhos.$caminho");
        foreach ($vars as $k => $v) {
            $c = str_replace('{'.$k.'}', rawurlencode($v), $c);
        }

        return $this->base($ambiente).$c;
    }

    private function empacotar(string $xml): string
    {
        return config('nfse.envio.compactar', true) ? base64_encode(gzencode($xml, 9)) : $xml;
    }

    private function desempacotar(?string $valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (! config('nfse.envio.compactar', true) || str_starts_with(ltrim($valor), '<')) {
            return $valor;
        }
        $bin = base64_decode($valor, true);
        $xml = $bin === false ? false : @gzdecode($bin);

        return $xml === false ? null : $xml;
    }

    private function resposta(array $r, string $campoXml): array
    {
        [$status, $corpo] = $r;
        $j = json_decode($corpo, true);
        $j = is_array($j) ? $j : [];
        $erros = [];
        foreach ((array) ($j[config('nfse.resposta.campo_erros')] ?? $j['Erros'] ?? []) as $e) {
            $erros[] = ['Codigo' => (string) ($e['codigo'] ?? $e['Codigo'] ?? ''), 'Descricao' => (string) ($e['descricao'] ?? $e['Descricao'] ?? json_encode($e))];
        }
        if (! $erros && ($status < 200 || $status >= 300) && $corpo !== '') {
            $erros[] = ['Codigo' => 'HTTP'.$status, 'Descricao' => mb_substr(trim(strip_tags($corpo)), 0, 300)];
        }

        return [
            'status' => $status,
            'chave' => $j[config('nfse.resposta.campo_chave')] ?? null,
            'id_dps' => $j[config('nfse.resposta.campo_id_dps')] ?? null,
            'xml' => $this->desempacotar($j[config("nfse.resposta.$campoXml")] ?? null),
            'erros' => $erros,
            'bruto' => mb_substr($corpo, 0, 4000),
        ];
    }

    /** @return array{0:int,1:string} */
    private function chamar(string $metodo, string $url, array $pem, array $extra = []): array
    {
        $opcoes = $extra + [
            'timeout' => (int) config('nfse.timeout', 30),
            'http_errors' => false,
            'headers' => ['Accept' => 'application/json'],
        ] + $this->tls($pem);
        if ($this->transporte) {
            return ($this->transporte)($metodo, $url, $opcoes);
        }
        try {
            $r = (new Client())->request($metodo, $url, $opcoes);
        } catch (\Throwable $e) {
            throw new NfseException('Falha de comunicação com a Sefin Nacional: '.$e->getMessage());
        }

        return [$r->getStatusCode(), (string) $r->getBody()];
    }

    /**
     * Distribuicao de DF-e do Ambiente de Dados Nacional (somente leitura): documentos apos o NSU informado, em lotes.
     * Confirmado em producao: exige cnpjConsulta, TLS 1.2 e HTTP 1.1; o servidor as vezes derruba a conexao (repete ate 3 vezes).
     *
     * @return array{0:int,1:string}
     */
    public function distribuicao(int $nsu, string $cnpj, array $pem): array
    {
        $url = rtrim((string) config('nfse.adn_url'), '/')."/DFe/$nsu?cnpjConsulta=$cnpj&lote=true";
        $extra = ['version' => 1.1, 'timeout' => 60];
        if (defined('CURL_SSLVERSION_MAX_TLSv1_2')) {
            $extra['curl'] = [CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2 | CURL_SSLVERSION_MAX_TLSv1_2, CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1];
        }
        for ($t = 1; ; $t++) {
            try {
                return $this->chamar('GET', $url, $pem, $extra);
            } catch (NfseException $e) {
                if ($t >= 3) {
                    throw new NfseException('Falha de comunicação com o Ambiente Nacional da NFS-e. Tente novamente em alguns minutos.');
                }
                sleep(2 * $t);
            }
        }
    }

    /** Certificado e chave em arquivos temporarios 0600 (fora da pasta publica), apagados ao final do objeto. */
    private function tls(array $pem): array
    {
        if ($this->transporte && empty($pem['cert'])) {
            return [];
        }
        $dir = storage_path('app/tmp_nfse');
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $cert = $dir.DIRECTORY_SEPARATOR.bin2hex(random_bytes(12)).'.pem';
        file_put_contents($cert, $pem['cert'].implode('', $pem['extra'] ?? []));
        $chave = $dir.DIRECTORY_SEPARATOR.bin2hex(random_bytes(12)).'.pem';
        file_put_contents($chave, $pem['pkey']);
        @chmod($cert, 0600);
        @chmod($chave, 0600);
        $this->temporarios[] = $cert;
        $this->temporarios[] = $chave;

        return ['cert' => $cert, 'ssl_key' => $chave];
    }
}
