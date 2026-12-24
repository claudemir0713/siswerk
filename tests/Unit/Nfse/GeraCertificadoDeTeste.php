<?php

namespace Tests\Unit\Nfse;

/** Certificado A1 autoassinado so para teste: nunca toca no certificado real do cliente. */
trait GeraCertificadoDeTeste
{
    /** @return array{cert:string,pkey:string} */
    private function certificadoDeTeste(): array
    {
        $cfg = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        foreach ([getenv('OPENSSL_CONF'), 'C:/xampp82/apache/conf/openssl.cnf', 'C:/xampp/apache/conf/openssl.cnf'] as $c) {
            if ($c && is_file($c)) {
                $cfg['config'] = $c;
                break;
            }
        }
        $chave = openssl_pkey_new($cfg);
        if (! $chave) {
            $this->markTestSkipped('OpenSSL do PHP não consegue gerar chave de teste neste ambiente.');
        }
        $csr = openssl_csr_new(['commonName' => 'EMPRESA TESTE:11444777000161'], $chave, $cfg);
        $x509 = openssl_csr_sign($csr, null, $chave, 1, $cfg);
        openssl_x509_export($x509, $cert);
        openssl_pkey_export($chave, $pkey, null, $cfg);

        return ['cert' => $cert, 'pkey' => $pkey, 'extra' => []];
    }
}
