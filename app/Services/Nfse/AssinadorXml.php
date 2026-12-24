<?php

namespace App\Services\Nfse;

/**
 * XMLDSig enveloped (C14N 1.0) do elemento que carrega o atributo Id (infDPS na DPS, infPedReg no pedido de evento).
 * A assinatura entra como irma do elemento assinado (DPS/Signature e pedRegEvento/Signature), como pede o XSD.
 * Algoritmos vem de config('nfse.assinatura'): o XSD aceita qualquer algoritmo do xmldsig, entao e ajustavel sem mexer no codigo.
 */
class AssinadorXml
{
    const DSIG = 'http://www.w3.org/2000/09/xmldsig#';
    const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

    /**
     * @param  string  $xml  documento sem assinatura
     * @param  string  $tagAlvo  infDPS | infPedReg
     * @param  array{cert:string,pkey:string}  $pem  certificado e chave em PEM
     */
    public function assinar(string $xml, string $tagAlvo, array $pem): string
    {
        $digest = (string) config('nfse.assinatura.digest', 'sha256');
        $algo = (string) config('nfse.assinatura.algoritmo', 'rsa-sha256');
        $opensslAlgo = ['rsa-sha1' => OPENSSL_ALGO_SHA1, 'rsa-sha256' => OPENSSL_ALGO_SHA256][$algo] ?? null;
        if (! in_array($digest, ['sha1', 'sha256'], true) || $opensslAlgo === null) {
            throw new NfseException('Algoritmo de assinatura não suportado (use sha1/sha256).');
        }

        $doc = new \DOMDocument();
        $doc->preserveWhiteSpace = true;
        $doc->loadXML($xml);
        $alvo = $doc->getElementsByTagNameNS(DpsBuilder::NS, $tagAlvo)->item(0);
        if (! $alvo instanceof \DOMElement || ! $alvo->hasAttribute('Id')) {
            throw new NfseException("Elemento $tagAlvo com Id não encontrado para assinar.");
        }
        $pai = $alvo->parentNode;

        $sig = $doc->createElementNS(self::DSIG, 'Signature');
        $pai->appendChild($sig);
        $si = $doc->createElementNS(self::DSIG, 'SignedInfo');
        $sig->appendChild($si);
        $this->filho($doc, $si, 'CanonicalizationMethod', null, ['Algorithm' => self::C14N]);
        $this->filho($doc, $si, 'SignatureMethod', null, ['Algorithm' => self::DSIG.$algo]);
        $ref = $this->filho($doc, $si, 'Reference', null, ['URI' => '#'.$alvo->getAttribute('Id')]);
        $tr = $this->filho($doc, $ref, 'Transforms');
        $this->filho($doc, $tr, 'Transform', null, ['Algorithm' => self::DSIG.'enveloped-signature']);
        $this->filho($doc, $tr, 'Transform', null, ['Algorithm' => self::C14N]);
        $this->filho($doc, $ref, 'DigestMethod', null, ['Algorithm' => self::DSIG.$digest]);
        // o resumo e calculado sem a assinatura (ela e irma do alvo, entao a canonicalizacao do alvo nao a inclui)
        $this->filho($doc, $ref, 'DigestValue', base64_encode(hash($digest, $alvo->C14N(false, false), true)));

        if (! openssl_sign($si->C14N(false, false), $valor, $pem['pkey'], $opensslAlgo)) {
            throw new NfseException('Falha ao assinar o XML com o certificado.');
        }
        $this->filho($doc, $sig, 'SignatureValue', base64_encode($valor));
        $ki = $this->filho($doc, $sig, 'KeyInfo');
        $x509 = $this->filho($doc, $ki, 'X509Data');
        $this->filho($doc, $x509, 'X509Certificate', self::der($pem['cert']));
        if (config('nfse.assinatura.incluir_cadeia')) {                 // opcional: ACs depois do certificado do emitente (que continua sendo o primeiro)
            foreach ((array) ($pem['extra'] ?? []) as $ac) {
                $this->filho($doc, $x509, 'X509Certificate', self::der($ac));
            }
        }

        return DpsBuilder::serializar($doc);
    }

    /** Confere digest e assinatura de um XML assinado por este assinador (usado nos testes e na auditoria). */
    public function verificar(string $xml, string $tagAlvo, string $certPem): bool
    {
        $doc = new \DOMDocument();
        $doc->loadXML($xml);
        $alvo = $doc->getElementsByTagNameNS(DpsBuilder::NS, $tagAlvo)->item(0);
        $sig = $doc->getElementsByTagNameNS(self::DSIG, 'Signature')->item(0);
        if (! $alvo || ! $sig) {
            return false;
        }
        $get = fn (string $t) => $sig->getElementsByTagNameNS(self::DSIG, $t)->item(0);
        $digest = substr($get('DigestMethod')->getAttribute('Algorithm'), strlen(self::DSIG));
        $algo = substr($get('SignatureMethod')->getAttribute('Algorithm'), strlen(self::DSIG));
        $opensslAlgo = ['rsa-sha1' => OPENSSL_ALGO_SHA1, 'rsa-sha256' => OPENSSL_ALGO_SHA256][$algo] ?? null;
        if (! in_array($digest, ['sha1', 'sha256'], true) || $opensslAlgo === null) {
            return false;
        }
        $pai = $alvo->parentNode;
        $pai->removeChild($sig);                       // transformacao enveloped: o resumo e do alvo sem a assinatura
        $esperado = base64_encode(hash($digest, $alvo->C14N(false, false), true));
        $pai->appendChild($sig);
        if ($esperado !== trim($get('DigestValue')->textContent)) {
            return false;
        }

        return openssl_verify($get('SignedInfo')->C14N(false, false), base64_decode($get('SignatureValue')->textContent), $certPem, $opensslAlgo) === 1;
    }

    /** PEM => base64 do DER, sem cabecalho e sem quebras de linha. */
    private static function der(string $pem): string
    {
        return preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $pem);
    }

    private function filho(\DOMDocument $doc, \DOMElement $pai, string $nome, ?string $texto = null, array $attrs = []): \DOMElement
    {
        $e = $doc->createElementNS(self::DSIG, $nome);
        foreach ($attrs as $k => $v) {
            $e->setAttribute($k, $v);
        }
        if ($texto !== null) {
            $e->appendChild($doc->createTextNode($texto));
        }
        $pai->appendChild($e);

        return $e;
    }
}
