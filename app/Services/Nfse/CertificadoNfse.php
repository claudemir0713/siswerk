<?php

namespace App\Services\Nfse;

use App\Services\Fiscal\SefazDistribuicaoService;

/**
 * Certificado A1 da NFS-e: usa o MESMO certificado ja cadastrado para a SEFAZ (tabela empresa_certificado, por base), sem segundo upload.
 * O ambiente (producao / producao restrita) da NFS-e e escolhido em nfse_configuracoes e nao depende do campo "ambiente" do certificado.
 */
class CertificadoNfse
{
    private SefazDistribuicaoService $sefaz;

    public function __construct(?SefazDistribuicaoService $sefaz = null)
    {
        $this->sefaz = $sefaz ?: new SefazDistribuicaoService();
    }

    /**
     * @param  string  $cnpjPrestador  quem emite: o certificado precisa ser do mesmo CNPJ raiz (8 primeiros digitos)
     * @return array{cert:string,pkey:string,extra:array,cnpj:?string,valido_ate:int}
     */
    public function carregar(string $cnpjPrestador): array
    {
        $linha = $this->sefaz->ativo();
        if (! $linha) {
            throw new NfseException('Cadastre o certificado A1 (Notas de Compra > Certificado A1) antes de emitir NFS-e.');
        }
        if (strtotime((string) $linha->valido_ate) <= time()) {
            throw new NfseException('O certificado A1 está vencido. Cadastre um certificado válido.');
        }
        $abs = storage_path('app/'.$linha->arquivo);
        if (! is_file($abs)) {
            throw new NfseException('Arquivo do certificado não encontrado. Cadastre o certificado novamente.');
        }
        try {
            $senha = \Illuminate\Support\Facades\Crypt::decryptString($linha->senha_cript);
            $info = $this->sefaz->lerPfx((string) file_get_contents($abs), $senha);
        } catch (\Throwable $e) {
            throw new NfseException('Não foi possível abrir o certificado A1: '.$e->getMessage());
        }
        $raizCert = substr(DpsBuilder::dig($info['cnpj'] ?? ''), 0, 8);
        $raizPrest = substr(DpsBuilder::dig($cnpjPrestador), 0, 8);
        if ($raizCert !== '' && $raizCert !== $raizPrest) {
            throw new NfseException('O certificado A1 cadastrado é de outro CNPJ ('.($info['cnpj'] ?? '?').'). Use o certificado do prestador.');
        }

        return ['cert' => $info['cert'], 'pkey' => $info['pkey'], 'extra' => $this->cadeia($info), 'cnpj' => $info['cnpj'] ?? null, 'valido_ate' => (int) $info['valido_ate']];
    }

    /** ACs do PFX + as do arquivo NFSE_CADEIA_PEM (quando existir), sem repetir o certificado do emitente. */
    private function cadeia(array $info): array
    {
        $extra = $info['extra'] ?? [];
        $arq = config('nfse.assinatura.cadeia_pem');
        if ($arq && is_file($arq) && preg_match_all('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', (string) file_get_contents($arq), $m)) {
            $der = fn (string $p) => preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $p);
            $ja = [$der($info['cert'])];
            foreach (array_merge($extra, $m[0]) as $c) {
                $ja[] = $der($c);
            }
            $extra = [];
            foreach (array_unique($ja) as $i => $d) {
                if ($i > 0) {
                    $extra[] = "-----BEGIN CERTIFICATE-----\n".chunk_split($d, 64, "\n")."-----END CERTIFICATE-----\n";
                }
            }
        }

        return $extra;
    }
}
