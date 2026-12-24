<?php

namespace App\Services\Nfse;

/**
 * Monta o XML da DPS (leiaute 1.01, XSD oficial) e o pedido de registro de evento de cancelamento (e101101).
 * Recebe so arrays: nao le banco nem configuracao fiscal. Quem chama (NfseService) resolve o que e configuravel.
 * A ordem dos elementos segue o XSD (sequence); campos opcionais vazios nao saem no XML.
 *
 * Estrutura de $d (todos os valores ja prontos, sem formatacao):
 *  ambiente (1|2), data_emissao (DateTimeInterface), ver_aplic, serie, n_dps, competencia (Y-m-d), cod_municipio,
 *  prestador{cnpj, im?, op_simp_nac, reg_esp_trib, razao?},
 *  tomador{cnpj|cpf, nome, email?, fone?, endereco{logradouro, numero, complemento?, bairro, cod_municipio, cep}?},
 *  servico{local_prestacao?, c_trib_nac, c_trib_mun?, c_nbs?, descricao, info_complementar?},
 *  valores{servico, trib_issqn, tp_ret_issqn, aliquota_iss?, pis_cofins{cst, base?, aliq_pis?, aliq_cofins?, v_pis?, v_cofins?, tp_ret?}?,
 *          ret_cp?, ret_irrf?, ret_csll?},
 *  ibscbs? (array aninhado na ordem do XSD, repassado como esta).
 */
class DpsBuilder
{
    const NS = 'http://www.sped.fazenda.gov.br/nfse';

    /** Tipo de inscricao federal no Id da DPS: 1 = CPF, 2 = CNPJ (CONFIRMAR no anexo I). */
    const TIPO_INSCR_CPF = '1';
    const TIPO_INSCR_CNPJ = '2';

    public static function dig($v): string
    {
        return preg_replace('/\D/', '', (string) $v);
    }

    /** Valor monetario/percentual no padrao do XSD: "0" ou ate 2 casas, ponto decimal. */
    public static function dec($v): string
    {
        $n = round((float) $v, 2);
        if ($n == 0.0) {
            return '0';
        }

        return number_format($n, 2, '.', '');
    }

    /** "DPS" + municipio(7) + tipo de inscricao(1) + CNPJ(14) + serie(5) + numero(15) = 45 posicoes. */
    public static function idDps(string $codMunicipio, string $cnpj, string $serie, $nDps): string
    {
        return 'DPS'.str_pad(self::dig($codMunicipio), 7, '0', STR_PAD_LEFT).self::TIPO_INSCR_CNPJ
            .str_pad(self::dig($cnpj), 14, '0', STR_PAD_LEFT)
            .str_pad(self::dig($serie), 5, '0', STR_PAD_LEFT)
            .str_pad(self::dig((string) $nDps), 15, '0', STR_PAD_LEFT);
    }

    /** @return array{0:string,1:string} [xml, idDps] */
    public function dps(array $d): array
    {
        $versao = $d['versao'] ?? config('nfse.versao_leiaute', '1.01');
        $cMun = self::dig($d['cod_municipio']);
        $id = self::idDps($cMun, $d['prestador']['cnpj'], (string) $d['serie'], $d['n_dps']);

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = false;
        $dps = $doc->createElementNS(self::NS, 'DPS');
        $dps->setAttribute('versao', $versao);
        $doc->appendChild($dps);
        $inf = $this->el($doc, $dps, 'infDPS');
        $inf->setAttribute('Id', $id);

        $emissao = \DateTimeImmutable::createFromInterface($d['data_emissao'])->setTimezone(new \DateTimeZone(config('nfse.fuso', 'America/Sao_Paulo')));
        $this->el($doc, $inf, 'tpAmb', (string) $d['ambiente']);
        $this->el($doc, $inf, 'dhEmi', $emissao->format('Y-m-d\TH:i:sP'));
        $this->el($doc, $inf, 'verAplic', (string) ($d['ver_aplic'] ?? config('nfse.ver_aplic')));
        $this->el($doc, $inf, 'serie', ltrim((string) $d['serie'], '0') === '' ? '0' : ltrim((string) $d['serie'], '0'));
        $this->el($doc, $inf, 'nDPS', (string) $d['n_dps']);
        $this->el($doc, $inf, 'dCompet', substr((string) $d['competencia'], 0, 10));
        $this->el($doc, $inf, 'tpEmit', '1');
        $rtc = ! empty($d['rtc']);                                    // leiaute novo (producao restrita 24/11/2026): finNFSe e indDest obrigatorios na DPS
        if ($rtc) {
            $this->el($doc, $inf, 'finNFSe', (string) ($d['fin_nfse'] ?? '0'));   // 0 = NFS-e regular
        }
        $this->el($doc, $inf, 'cLocEmi', $cMun);

        $p = $d['prestador'];
        $prest = $this->el($doc, $inf, 'prest');
        $this->el($doc, $prest, 'CNPJ', self::dig($p['cnpj']));
        $this->opcional($doc, $prest, 'IM', $p['im'] ?? null);
        $reg = $this->el($doc, $prest, 'regTrib');
        $this->el($doc, $reg, 'opSimpNac', (string) $p['op_simp_nac']);
        $this->el($doc, $reg, 'regEspTrib', (string) $p['reg_esp_trib']);

        if (!empty($d['tomador'])) {
            $this->pessoa($doc, $inf, 'toma', $d['tomador']);
        }
        if ($rtc) {
            $this->el($doc, $inf, 'indDest', (string) ($d['ind_dest'] ?? '0'));   // 0 = o destinatario e o proprio tomador
        }

        $s = $d['servico'];
        $serv = $this->el($doc, $inf, 'serv');
        $loc = $this->el($doc, $serv, 'locPrest');
        $this->el($doc, $loc, 'cLocPrestacao', self::dig($s['local_prestacao'] ?? $cMun));
        $c = $this->el($doc, $serv, 'cServ');
        $this->el($doc, $c, 'cTribNac', self::dig($s['c_trib_nac']));
        $this->opcional($doc, $c, 'cTribMun', $s['c_trib_mun'] ?? null);
        $this->el($doc, $c, 'xDescServ', (string) $s['descricao']);
        $this->opcional($doc, $c, 'cNBS', isset($s['c_nbs']) ? self::dig($s['c_nbs']) : null);
        if (!empty($s['info_complementar'])) {
            $this->el($doc, $this->el($doc, $serv, 'infoCompl'), 'xInfComp', (string) $s['info_complementar']);
        }

        $v = $d['valores'];
        $val = $this->el($doc, $inf, 'valores');
        $this->el($doc, $this->el($doc, $val, 'vServPrest'), 'vServ', self::dec($v['servico']));
        $trib = $this->el($doc, $val, 'trib');
        $mun = $this->el($doc, $trib, 'tribMun');
        $this->el($doc, $mun, 'tribISSQN', (string) $v['trib_issqn']);
        $this->el($doc, $mun, 'tpRetISSQN', (string) $v['tp_ret_issqn']);
        if ((int) $v['trib_issqn'] === 1 && isset($v['aliquota_iss']) && $v['aliquota_iss'] !== '') {
            $this->el($doc, $mun, 'pAliq', self::dec($v['aliquota_iss']));
        }
        $fed = $this->federal($doc, $v);
        if ($fed) {
            $trib->appendChild($fed);
        }
        $this->el($doc, $this->el($doc, $trib, 'totTrib'), 'indTotTrib', '0');

        if (!empty($d['ibscbs'])) {
            $ib = $this->el($doc, $inf, 'IBSCBS');
            $this->arvore($doc, $ib, $d['ibscbs']);
        }

        return [self::serializar($doc), $id];
    }

    /**
     * XML com a declaracao <?xml version="1.0" encoding="UTF-8"?>. A Sefin recusa sem ela (E1229 "Xml nao esta utilizando codificacao UTF-8"):
     * saveXML() do elemento raiz sozinho nao escreve a declaracao. Ela nao entra na assinatura (a canonicalizacao ignora a declaracao).
     */
    public static function serializar(\DOMDocument $doc): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'.$doc->saveXML($doc->documentElement);
    }

    /** Pedido de registro de evento de cancelamento de NFS-e (e101101). cMotivo: 1 erro de emissao, 2 servico nao prestado, 9 outros. */
    public function cancelamento(array $e): array
    {
        $chave = self::dig($e['chave']);
        if (strlen($chave) !== 50) {
            throw new NfseException('Chave de acesso da NFS-e inválida (50 dígitos).');
        }
        $tipo = '101101';
        $id = 'PRE'.$chave.$tipo;
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $ped = $doc->createElementNS(self::NS, 'pedRegEvento');
        $ped->setAttribute('versao', $e['versao'] ?? config('nfse.versao_leiaute', '1.01'));
        $doc->appendChild($ped);
        $inf = $this->el($doc, $ped, 'infPedReg');
        $inf->setAttribute('Id', $id);
        $this->el($doc, $inf, 'tpAmb', (string) $e['ambiente']);
        $this->el($doc, $inf, 'verAplic', (string) ($e['ver_aplic'] ?? config('nfse.ver_aplic')));
        $quando = \DateTimeImmutable::createFromInterface($e['data_evento'])->setTimezone(new \DateTimeZone(config('nfse.fuso', 'America/Sao_Paulo')));
        $this->el($doc, $inf, 'dhEvento', $quando->format('Y-m-d\TH:i:sP'));
        $this->el($doc, $inf, 'CNPJAutor', self::dig($e['cnpj_autor']));
        $this->el($doc, $inf, 'chNFSe', $chave);
        $x = $this->el($doc, $inf, 'e101101');
        $this->el($doc, $x, 'xDesc', 'Cancelamento de NFS-e');
        $this->el($doc, $x, 'cMotivo', (string) $e['motivo_codigo']);
        $this->el($doc, $x, 'xMotivo', (string) $e['motivo']);

        return [self::serializar($doc), $id];
    }

    /* ------------------------------------------------------------------ partes */

    private function pessoa(\DOMDocument $doc, \DOMElement $pai, string $nome, array $p): void
    {
        $n = $this->el($doc, $pai, $nome);
        $docto = self::dig($p['cnpj'] ?? $p['cpf'] ?? '');
        if (strlen($docto) === 14) {
            $this->el($doc, $n, 'CNPJ', $docto);
        } elseif (strlen($docto) === 11) {
            $this->el($doc, $n, 'CPF', $docto);
        } else {
            throw new NfseException('Tomador sem CPF/CNPJ válido.');
        }
        $this->el($doc, $n, 'xNome', (string) $p['nome']);
        if (!empty($p['endereco'])) {
            $e = $p['endereco'];
            $end = $this->el($doc, $n, 'end');
            $nac = $this->el($doc, $end, 'endNac');
            $this->el($doc, $nac, 'cMun', self::dig($e['cod_municipio']));
            $this->el($doc, $nac, 'CEP', str_pad(self::dig($e['cep']), 8, '0', STR_PAD_LEFT));
            $this->el($doc, $end, 'xLgr', (string) $e['logradouro']);
            $this->el($doc, $end, 'nro', (string) ($e['numero'] !== '' ? $e['numero'] : 'S/N'));
            $this->opcional($doc, $end, 'xCpl', $e['complemento'] ?? null);
            $this->el($doc, $end, 'xBairro', (string) $e['bairro']);
        }
        $this->opcional($doc, $n, 'fone', isset($p['fone']) ? self::dig($p['fone']) : null);
        $this->opcional($doc, $n, 'email', $p['email'] ?? null);
    }

    /** Grupo tribFed so sai quando ha PIS/COFINS ou retencao federal informados. */
    private function federal(\DOMDocument $doc, array $v): ?\DOMElement
    {
        $pc = $v['pis_cofins'] ?? null;
        $temRet = false;
        foreach (['ret_cp', 'ret_irrf', 'ret_csll'] as $k) {
            if (isset($v[$k]) && (float) $v[$k] > 0) {
                $temRet = true;
            }
        }
        if (empty($pc) && !$temRet) {
            return null;
        }
        $fed = $doc->createElementNS(self::NS, 'tribFed');
        if (!empty($pc)) {
            $g = $this->el($doc, $fed, 'piscofins');
            $this->el($doc, $g, 'CST', (string) $pc['cst']);
            foreach ([['base', 'vBCPisCofins'], ['aliq_pis', 'pAliqPis'], ['aliq_cofins', 'pAliqCofins'], ['v_pis', 'vPis'], ['v_cofins', 'vCofins']] as [$k, $tag]) {
                if (isset($pc[$k]) && $pc[$k] !== '') {
                    $this->el($doc, $g, $tag, self::dec($pc[$k]));
                }
            }
            $this->opcional($doc, $g, 'tpRetPisCofins', isset($pc['tp_ret']) ? (string) $pc['tp_ret'] : null);
        }
        foreach ([['ret_cp', 'vRetCP'], ['ret_irrf', 'vRetIRRF'], ['ret_csll', 'vRetCSLL']] as [$k, $tag]) {
            if (isset($v[$k]) && (float) $v[$k] > 0) {
                $this->el($doc, $fed, $tag, self::dec($v[$k]));
            }
        }

        return $fed;
    }

    /** Repassa uma arvore [tag => valor|array] na ordem informada (grupo IBSCBS, que depende da orientacao fiscal). */
    private function arvore(\DOMDocument $doc, \DOMElement $pai, array $dados): void
    {
        foreach ($dados as $tag => $valor) {
            if (is_array($valor)) {
                $this->arvore($doc, $this->el($doc, $pai, (string) $tag), $valor);
            } elseif ($valor !== null && $valor !== '') {
                $this->el($doc, $pai, (string) $tag, (string) $valor);
            }
        }
    }

    private function el(\DOMDocument $doc, \DOMElement $pai, string $nome, ?string $texto = null): \DOMElement
    {
        $e = $doc->createElementNS(self::NS, $nome);
        if ($texto !== null) {
            $e->appendChild($doc->createTextNode($texto));
        }
        $pai->appendChild($e);

        return $e;
    }

    private function opcional(\DOMDocument $doc, \DOMElement $pai, string $nome, $texto): void
    {
        if ($texto !== null && $texto !== '') {
            $this->el($doc, $pai, $nome, (string) $texto);
        }
    }
}
