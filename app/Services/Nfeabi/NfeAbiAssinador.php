<?php

namespace App\Services\Nfeabi;

use RuntimeException;

/**
 * XMLDSig enveloped (C14N 1.0) de infNFeABI (nota) ou infEvento (evento). O XSD da NF-e ABI fixa RSA-SHA1 e SHA1.
 * A assinatura entra como último filho da raiz; vai no KeyInfo só o certificado do emitente.
 */
class NfeAbiAssinador
{
    private const DSIG = 'http://www.w3.org/2000/09/xmldsig#';
    private const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';
    private const NS = 'http://www.portalfiscal.inf.br/nfeabi';

    /** @param array{cert:string,pkey:string} $pem */
    public function assinar(string $xml, array $pem, string $elemento = 'infNFeABI'): string
    {
        $doc = new \DOMDocument();
        $doc->loadXML($xml);
        $alvo = $doc->getElementsByTagNameNS(self::NS, $elemento)->item(0);
        if (! $alvo instanceof \DOMElement || ! $alvo->hasAttribute('Id')) throw new RuntimeException("XML sem $elemento para assinar.");

        $el = function (\DOMElement $pai, string $nome, ?string $texto = null, array $atributos = []) use ($doc) {
            $no = $pai->appendChild($doc->createElementNS(self::DSIG, $nome));
            foreach ($atributos as $k => $v) $no->setAttribute($k, $v);
            if ($texto !== null) $no->appendChild($doc->createTextNode($texto));
            return $no;
        };

        $assinatura = $el($doc->documentElement, 'Signature');
        $si = $el($assinatura, 'SignedInfo');
        $el($si, 'CanonicalizationMethod', null, ['Algorithm' => self::C14N]);
        $el($si, 'SignatureMethod', null, ['Algorithm' => self::DSIG.'rsa-sha1']);
        $ref = $el($si, 'Reference', null, ['URI' => '#'.$alvo->getAttribute('Id')]);
        $transformacoes = $el($ref, 'Transforms');
        $el($transformacoes, 'Transform', null, ['Algorithm' => self::DSIG.'enveloped-signature']);
        $el($transformacoes, 'Transform', null, ['Algorithm' => self::C14N]);
        $el($ref, 'DigestMethod', null, ['Algorithm' => self::DSIG.'sha1']);
        $el($ref, 'DigestValue', base64_encode(sha1($alvo->C14N(false, false), true)));

        if (! openssl_sign($si->C14N(false, false), $valor, $pem['pkey'], OPENSSL_ALGO_SHA1)) {
            throw new RuntimeException('Falha ao assinar o XML com o certificado.');
        }
        $el($assinatura, 'SignatureValue', base64_encode($valor));
        $el($el($el($assinatura, 'KeyInfo'), 'X509Data'), 'X509Certificate', preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $pem['cert']));

        return $doc->saveXML($doc->documentElement);
    }

    /** Erros do XML assinado contra o XSD oficial (vazio = válido). */
    public function validar(string $xml, string $xsd = 'NFeABI_v1.00.xsd'): array
    {
        $antes = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $doc = new \DOMDocument();
        $erros = [];
        if (! $doc->loadXML($xml) || ! $doc->schemaValidate(config('nfeabi.xsd').'/'.$xsd)) {
            foreach (libxml_get_errors() as $e) $erros[] = trim(str_replace('{'.self::NS.'}', '', $e->message));
        }
        libxml_clear_errors();
        libxml_use_internal_errors($antes);

        return $erros;
    }
}
