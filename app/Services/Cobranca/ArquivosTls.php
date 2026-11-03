<?php

namespace App\Services\Cobranca;

use App\Models\Cobranca\ConfiguracaoCobranca;

/**
 * Certificado e chave ficam DENTRO das credenciais cifradas (nada de arquivo permanente em disco). Para o cURL (mTLS) eles
 * sao gravados em arquivos temporarios 0600 fora da pasta publica, usados na chamada e apagados em seguida.
 */
class ArquivosTls
{
    /** @var string[] */
    private array $temporarios = [];

    public function __destruct()
    {
        $this->limpar();
    }

    private function gravar(string $conteudo): string
    {
        $dir = storage_path('app/tmp_cobranca');
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $arq = $dir.DIRECTORY_SEPARATOR.bin2hex(random_bytes(12)).'.pem';
        file_put_contents($arq, $conteudo);
        @chmod($arq, 0600);
        $this->temporarios[] = $arq;

        return $arq;
    }

    /**
     * Opcoes do Guzzle para mTLS. Chaves lidas de $c->cred(): certificado_pem, chave_pem, senha_chave, cadeia_pem.
     * Sem certificado devolve [] (o chamador decide se isso e erro).
     */
    public function opcoes(ConfiguracaoCobranca $c): array
    {
        $cert = (string) $c->cred('certificado_pem', '');
        $chave = (string) $c->cred('chave_pem', '');
        if ($cert === '' || $chave === '') {
            return [];
        }
        $senha = (string) $c->cred('senha_chave', '');
        $o = ['cert' => $this->gravar($cert), 'ssl_key' => $senha !== '' ? [$this->gravar($chave), $senha] : $this->gravar($chave)];
        if (($cadeia = (string) $c->cred('cadeia_pem', '')) !== '') {
            $o['verify'] = $this->gravar($cadeia);
        }

        return $o;
    }

    public function limpar(): void
    {
        foreach ($this->temporarios as $a) {
            @unlink($a);
        }
        $this->temporarios = [];
    }

    /** Validade do certificado (para aviso de vencimento na tela). */
    public static function validade(string $pem): ?\DateTimeImmutable
    {
        $i = @openssl_x509_parse($pem);

        return $i && isset($i['validTo_time_t']) ? (new \DateTimeImmutable())->setTimestamp((int) $i['validTo_time_t']) : null;
    }
}
