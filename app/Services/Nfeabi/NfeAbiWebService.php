<?php

namespace App\Services\Nfeabi;

use App\Services\Nfse\CertificadoNfse;
use App\Services\Nfse\NfseException;
use App\Support\BaseEmpresa;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Comunicação com a SEFAZ (NF-e ABI), SOAP 1.2 com o certificado A1 da empresa. Status, envio e consulta. */
class NfeAbiWebService
{
    private const NS = 'http://www.portalfiscal.inf.br/nfeabi';

    public function __construct(private CertificadoNfse $certificado)
    {
    }

    /** Certificado A1 da empresa da base, já conferido. */
    public function certificado(): array
    {
        $emp = DB::connection(BaseEmpresa::nome())->table('empresa')->first();
        try {
            return $this->certificado->carregar((string) ($emp->cnpj ?? ''));
        } catch (NfseException $e) {
            throw new RuntimeException(str_replace('antes de emitir NFS-e', 'antes de continuar', $e->getMessage()));
        }
    }

    /**
     * @return array{cStat:string, xMotivo:string, dhRecbto:?string, tMed:?string, xObs:?string}
     *
     * @throws RuntimeException com a mensagem para a tela
     */
    public function statusServico(int $ambiente): array
    {
        $emp = DB::connection(BaseEmpresa::nome())->table('empresa')->first();
        // cUF do emitente (41 = PR)
        $cUF = substr(NfeAbiService::dig($emp->cod_municipio_ibge ?? ''), 0, 2) ?: self::codigoUf($emp->uf ?? '');
        if (! $cUF) throw new RuntimeException('Informe a UF no cadastro em "Dados da empresa".');

        // a raiz é a do XSD (o manual on-line diz consStatServ e a SEFAZ responde 243 com esse nome)
        $d = $this->chamar('status', $ambiente, 'NFeABIStatusServico', 'nfeabiStatusServico',
            '<consStatServNFeABI xmlns="'.self::NS.'" versao="1.00"><tpAmb>'.$ambiente.'</tpAmb><cUF>'.$cUF.'</cUF><xServ>STATUS</xServ></consStatServNFeABI>');

        return ['cStat' => self::no($d, 'cStat'), 'xMotivo' => (string) self::no($d, 'xMotivo'), 'dhRecbto' => self::no($d, 'dhRecbto'),
            'tMed' => self::no($d, 'tMed'), 'xObs' => self::no($d, 'xObs')];
    }

    /** Envia a NF-e ABI assinada (serviço síncrono). */
    public function autorizar(int $ambiente, string $xmlAssinado): array
    {
        return $this->resultado($this->chamar('autorizacao', $ambiente, 'NFeABIAutorizacao', 'nfeabiAutorizacao', $xmlAssinado));
    }

    /** Situação atual de uma nota pela chave de acesso. */
    public function consultar(int $ambiente, string $chave): array
    {
        return $this->resultado($this->chamar('consulta', $ambiente, 'NFeABIConsulta', 'nfeabiConsulta',
            '<consSitNFeABI xmlns="'.self::NS.'" versao="1.00"><tpAmb>'.$ambiente.'</tpAmb><xServ>CONSULTAR</xServ><chNFeABI>'.$chave.'</chNFeABI></consSitNFeABI>'));
    }

    /**
     * Registra um evento assinado (cancelamento).
     *
     * @return array{cStat:string, xMotivo:string, registrado:bool, protocolo:?string, retorno:?string}
     */
    public function registrarEvento(int $ambiente, string $xmlAssinado): array
    {
        $d = $this->chamar('evento', $ambiente, 'NFeABIRecepcaoEvento', 'nfeabiRecepcaoEvento', $xmlAssinado);
        $ret = $d->getElementsByTagNameNS(self::NS, 'retEventoNFeABI')->item(0);
        $alvo = $ret ?: $d;
        $cStat = (string) self::no($alvo, 'cStat');

        return [
            'cStat' => $cStat,
            'xMotivo' => (string) self::no($alvo, 'xMotivo'),
            'registrado' => $ret !== null && in_array($cStat, ['135', '136', '155'], true),
            'protocolo' => $ret ? self::no($ret, 'nProt') : null,
            'retorno' => $ret ? $d->saveXML($ret) : null,
        ];
    }

    /**
     * cStat/xMotivo da resposta e, quando há protocolo, os da nota (infProt), que são os que valem.
     *
     * @return array{cStat:string, xMotivo:string, autorizada:bool, protocolo:?string, protNFeABI:?string}
     */
    private function resultado(\DOMDocument $d): array
    {
        $prot = $d->getElementsByTagNameNS(self::NS, 'protNFeABI')->item(0);
        $alvo = $prot ?: $d;
        $cStat = (string) self::no($alvo, 'cStat');

        // nota cancelada: a consulta traz 101/151 na resposta, embora o protocolo continue com 100
        $geral = null;
        foreach ($d->getElementsByTagNameNS(self::NS, 'cStat') as $no) {
            if ($no->parentNode->localName === 'retConsSitNFeABI') $geral = trim($no->textContent);
        }
        $cancelada = in_array($geral, ['101', '151'], true);
        if ($cancelada) {
            $cStat = $geral;
            $alvo = $d->documentElement;
            foreach ($d->getElementsByTagNameNS(self::NS, 'retConsSitNFeABI') as $r) $alvo = $r;
        }

        return [
            'cancelada' => $cancelada,
            'cStat' => $cStat,
            'xMotivo' => (string) self::no($alvo, 'xMotivo'),
            'autorizada' => $prot !== null && in_array($cStat, ['100', '150'], true),
            'protocolo' => $prot ? self::no($prot, 'nProt') : null,
            'protNFeABI' => $prot ? $prot->ownerDocument->saveXML($prot) : null,
        ];
    }

    private function chamar(string $chaveUrl, int $ambiente, string $servico, string $metodo, string $dados): \DOMDocument
    {
        $url = config("nfeabi.$chaveUrl.$ambiente");
        if (! $url) throw new RuntimeException('A SEFAZ ainda não publicou o endereço deste ambiente. Use Homologação.');

        $wsdl = self::NS.'/wsdl/'.$servico;
        $envelope = '<?xml version="1.0" encoding="utf-8"?><soap12:Envelope xmlns:soap12="http://www.w3.org/2003/05/soap-envelope">'
            .'<soap12:Body><nfeabiDadosMsg xmlns="'.$wsdl.'">'.$dados.'</nfeabiDadosMsg></soap12:Body></soap12:Envelope>';
        $resposta = $this->enviar($url, $wsdl.'/'.$metodo, $envelope, $this->certificado());

        $d = new \DOMDocument();
        $antes = libxml_use_internal_errors(true);
        $ok = $d->loadXML($resposta, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($antes);
        if (! $ok || self::no($d, 'cStat') === null) throw new RuntimeException('Resposta da SEFAZ ilegível.');

        return $d;
    }

    private static function no(\DOMNode $em, string $nome): ?string
    {
        $l = $em->getElementsByTagNameNS('*', $nome);

        return $l->length ? trim($l->item(0)->textContent) : null;
    }

    private function enviar(string $url, string $acao, string $envelope, array $cert): string
    {
        $dir = storage_path('app/tmp_sefaz');
        if (! is_dir($dir)) mkdir($dir, 0700, true);
        $base = $dir.'/'.bin2hex(random_bytes(8));
        [$fc, $fk] = [$base.'.crt.pem', $base.'.key.pem'];

        try {
            // PEM temporário: existe só durante a chamada
            file_put_contents($fc, $cert['cert'].implode('', $cert['extra']));
            file_put_contents($fk, $cert['pkey']);
            @chmod($fc, 0600);
            @chmod($fk, 0600);

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true, CURLOPT_POSTFIELDS => $envelope, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => (int) config('sefaz.timeout', 40),
                CURLOPT_SSLCERT => $fc, CURLOPT_SSLKEY => $fk,
                CURLOPT_HTTPHEADER => ['Content-Type: application/soap+xml; charset=utf-8; action="'.$acao.'"'],
            ]);
            // o servidor usa a cadeia ICP-Brasil: no Windows, vale o repositório de certificados do sistema
            if ($ca = config('sefaz.ca_bundle')) {
                curl_setopt($ch, CURLOPT_CAINFO, $ca);
            } elseif (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
                curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
            }
            $corpo = curl_exec($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $erro = curl_error($ch);
            $errno = curl_errno($ch);
            curl_close($ch);
        } finally {
            @unlink($fc);
            @unlink($fk);
        }

        // conexão que nem abriu (endereço, rede, TLS): a mensagem não saiu daqui
        if ($corpo === false && in_array($errno, [CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_CONNECT, CURLE_SSL_CONNECT_ERROR], true)) {
            throw new NfeAbiForaDoAr('Não foi possível conectar à SEFAZ ('.($erro ?: 'sem conexão').'). Verifique a internet e o certificado; nada foi enviado.');
        }
        // tempo esgotado ou queda no meio: pode ter chegado
        if ($corpo === false) throw new RuntimeException('Falha de comunicação com a SEFAZ: '.($erro ?: 'sem resposta'));
        // 503 do servidor da SEFAZ: serviço parado (manutenção ou instabilidade), recusado antes de processar
        if ($http === 503) {
            throw new NfeAbiForaDoAr('O serviço da NF-e ABI da SEFAZ está fora do ar neste momento (manutenção ou instabilidade do lado da SEFAZ). Nada foi recebido.');
        }
        if ($http < 200 || $http >= 300) throw new RuntimeException('A SEFAZ respondeu com erro HTTP '.$http.'.');

        return $corpo;
    }

    private static function codigoUf(string $uf): string
    {
        $codigos = ['RO' => 11, 'AC' => 12, 'AM' => 13, 'RR' => 14, 'PA' => 15, 'AP' => 16, 'TO' => 17, 'MA' => 21, 'PI' => 22, 'CE' => 23,
            'RN' => 24, 'PB' => 25, 'PE' => 26, 'AL' => 27, 'SE' => 28, 'BA' => 29, 'MG' => 31, 'ES' => 32, 'RJ' => 33, 'SP' => 35,
            'PR' => 41, 'SC' => 42, 'RS' => 43, 'MS' => 50, 'MT' => 51, 'GO' => 52, 'DF' => 53];

        return (string) ($codigos[strtoupper(trim($uf))] ?? '');
    }
}
