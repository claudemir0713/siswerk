<?php

namespace App\Services\Nfeabi;

use RuntimeException;

/**
 * Dados do DANFE-ABI (MOC, DANFE-ABI, NT 2026.001): tudo sai do XML autorizado (nfeabiProc), nada do cadastro.
 */
class NfeAbiDanfe
{
    private const TABELAS = [
        'tpNF' => ['0' => 'Simplificado', '1' => 'Completo', '2' => 'Transição'],
        'finNFe' => ['1' => 'NF-e normal', '2' => 'NF-e substituição'],
        'modOper' => ['01' => 'Alienação em geral', '02' => 'Arrematação judicial, adjudicação ou remição', '03' => 'Cessão ou transmissão de direitos', '04' => 'Permuta'],
        'natOper' => ['01' => 'Compra e venda', '02' => 'Dação em pagamento', '09' => 'Cessão de direitos relativos ao bem imóvel'],
        'tpEmit' => ['01' => 'Vendedor, transmitente ou cedente'],
        'indContrib' => ['0' => 'Não contribuinte', '1' => 'Regime regular', '2' => 'Simples Nacional'],
        'tipo' => ['1' => 'Urbano', '2' => 'Rural'],
        'espImovel' => ['01' => 'Terreno', '02' => 'Casa', '03' => 'Apartamento', '04' => 'Vaga de garagem', '05' => 'Laje', '06' => 'Sala',
            '07' => 'Conjunto de salas', '08' => 'Loja', '09' => 'Sobreloja', '10' => 'Estacionamento', '11' => 'Barraco', '12' => 'Galpão', '99' => 'Outros'],
        'enquadramento' => ['01' => 'Imóvel residencial novo', '02' => 'Imóvel residencial usado', '03' => 'Lote residencial', '04' => 'Não residencial'],
    ];

    public function dados(string $xml): array
    {
        $doc = new \DOMDocument();
        if (! $doc->loadXML($xml, LIBXML_NONET)) throw new RuntimeException('XML da nota ilegível.');
        $xp = new \DOMXPath($doc);
        $xp->registerNamespace('n', 'http://www.portalfiscal.inf.br/nfeabi');

        // caminho "a/b/c" relativo ao nó; "—" quando o XML não traz o campo
        $v = function (string $caminho, ?\DOMNode $em = null) use ($xp): string {
            $q = ($em ? './' : '//').implode('/', array_map(fn ($p) => str_starts_with($p, '@') ? $p : 'n:'.$p, explode('/', $caminho)));
            $no = $xp->query($q, $em)->item(0);

            return $no ? trim($no->textContent) : '';
        };
        $cod = fn (string $tabela, string $codigo) => $codigo === '' ? '' : $codigo.' – '.(self::TABELAS[$tabela][$codigo] ?? '');
        $todos = fn (string $nome) => iterator_to_array($xp->query('//n:'.$nome));
        $endereco = function (\DOMNode $em) use ($v): string {
            $linha = implode(', ', array_filter([$v('xLgr', $em), $v('nro', $em), $v('xCpl', $em), $v('xBairro', $em)]));
            $mun = trim($v('xMun', $em).' / '.$v('UF', $em), ' /');

            return implode(' – ', array_filter([$linha, $mun, $v('CEP', $em) !== '' ? 'CEP '.self::cep($v('CEP', $em)) : '']));
        };
        $emitente = $xp->query('//n:emit')->item(0);
        $imovel = $xp->query('//n:imovel')->item(0);
        $enderEmit = $xp->query('//n:emit/n:enderEmit')->item(0);
        $chave = substr((string) $xp->query('//n:infNFeABI/@Id')->item(0)?->nodeValue, 6);
        if (strlen($chave) !== 44 || ! $emitente || ! $imovel) throw new RuntimeException('XML da nota incompleto.');

        $pessoas = function (string $grupo, string $seq, string $proporcao) use ($todos, $v, $cod) {
            return array_map(fn ($p) => [
                'n' => $p->getAttribute($seq),
                'doc' => self::documento($v('CNPJ', $p) ?: $v('CPF', $p)),
                'nome' => $v('xNome', $p),
                'proporcao' => self::pct($v($proporcao, $p)),
                'contribuinte' => $cod('indContrib', $v('indContrib', $p)),
                'declarante' => ['1' => 'Sim', '0' => 'Não'][$v('indDeclarante', $p)] ?? '',
            ], $todos($grupo));
        };
        $detOper = $v('ide/gModNat/detOper');
        $instrumento = $v('instrumento/tpInstrumento');

        return [
            'chave' => $chave,
            'ambiente' => (int) $v('ide/tpAmb'),
            'emitente' => [
                'nome' => $v('xNome', $emitente), 'fantasia' => $v('xFant', $emitente), 'doc' => self::documento($v('CNPJ', $emitente) ?: $v('CPF', $emitente)),
                'endereco' => $enderEmit ? $endereco($enderEmit) : '', 'fone' => $enderEmit ? self::fone($v('fone', $enderEmit)) : '',
            ],
            'numero' => number_format((int) $v('ide/nNF'), 0, '', '.'),
            'serie' => sprintf('%03d', (int) $v('ide/serie')),
            'protocolo' => trim($v('infProt/nProt').' – '.self::dataHora($v('infProt/dhRecbto')), ' –'),
            'emissao' => self::dataHora($v('ide/dhEmi')),
            'tipo' => $cod('tpNF', $v('ide/tpNF')),
            'finalidade' => $cod('finNFe', $v('ide/finNFe')),
            'modalidade' => $cod('modOper', $v('ide/gModNat/modOper')),
            'detalhamento' => $detOper === '' ? '' : $detOper.' – '.(NfeAbiService::DETALHAMENTOS[$detOper] ?? ''),
            'natureza' => $cod('natOper', $v('ide/gModNat/natOper')),
            'tipoEmitente' => $cod('tpEmit', $v('tpEmit', $emitente)),
            'transmitentes' => $pessoas('transmit', 'nTransmit', 'pTransIndiv'),
            'adquirentes' => $pessoas('adquirente', 'nAdquir', 'pAquisicao'),
            'imovel' => [
                'tipo' => $cod('tipo', $v('tipo', $imovel)), 'especie' => $cod('espImovel', $v('espImovel', $imovel)),
                'outros' => $v('xOutrosEspecies', $imovel), 'enquadramento' => $cod('enquadramento', $v('enquadramento', $imovel)),
                'matricula' => $v('matricTransc', $imovel), 'cartorio' => $v('cartorioRegistro', $imovel),
                'cib' => $v('cadastro/cCIB', $imovel), 'iptu' => $v('cadastro/nIPTU', $imovel),
                'endereco' => ($e = $xp->query('./n:enderImovel', $imovel)->item(0)) ? $endereco($e) : '',
            ],
            'operacao' => [
                'proporcao' => self::pct($v('infOper/pTransImovel')), 'valor' => self::dinheiro($v('infOper/vTotalOperacao')),
                'instrumento' => $instrumento === '' ? '' : $instrumento.' – '.(NfeAbiService::INSTRUMENTOS[$instrumento] ?? ''),
                'data' => self::data($v('instrumento/dtInstrumento')),
                'incorporacao' => ['1' => 'Sim', '0' => 'Não'][$v('gIncorpLote/indIncorpLote')] ?? '',
                'cnpjEmpreendimento' => self::documento($v('gIncorpLote/CNPJempImob')),
                'cibObra' => $v('gIncorpLote/cCIBObra'), 'cno' => $v('gIncorpLote/CNO'),
                'intermediacao' => ['1' => 'Sim', '0' => 'Não'][$v('infOper/indIntermedCorret')] ?? '',
            ],
            'parcelas' => array_map(fn ($p) => [
                'n' => $p->getAttribute('nDetPag'), 'tipo' => $v('tParcela', $p), 'quantidade' => $v('nParcela', $p), 'obs' => $v('xParcela', $p),
            ], $todos('detPagIncorpLote')),
            'tributo' => ['cst' => $v('gInfTrib/IBSCBS/CST'), 'classe' => $v('gInfTrib/IBSCBS/cClassTrib')],
            'complementares' => $v('infAdic/infCpl'),
            'fisco' => $v('infAdic/infAdFisco'),
            'qrCode' => $v('infNFeSupl/qrCode'),
            'urlChave' => $v('infNFeSupl/urlChave'),
        ];
    }

    public static function documento(string $d): string
    {
        if (strlen($d) === 14) return vsprintf('%s.%s.%s/%s-%s', [substr($d, 0, 2), substr($d, 2, 3), substr($d, 5, 3), substr($d, 8, 4), substr($d, 12)]);
        if (strlen($d) === 11) return vsprintf('%s.%s.%s-%s', [substr($d, 0, 3), substr($d, 3, 3), substr($d, 6, 3), substr($d, 9)]);

        return $d;
    }

    private static function cep(string $c): string
    {
        return strlen($c) === 8 ? substr($c, 0, 5).'-'.substr($c, 5) : $c;
    }

    private static function fone(string $f): string
    {
        return preg_match('/^(\d{2})(\d{4,5})(\d{4})$/', $f, $m) ? "($m[1]) $m[2]-$m[3]" : $f;
    }

    /**
     * Evento de pagamento de parcela guardado (evento assinado + resposta da SEFAZ), para o comprovante.
     * Valores numéricos crus (float) para somar no extrato; datas já formatadas.
     */
    public static function evento(string $xml): array
    {
        $doc = new \DOMDocument();
        $doc->loadXML($xml);
        $xp = new \DOMXPath($doc);
        $v = function (string $caminho) use ($xp): string {
            $q = '//'.implode('/', array_map(fn ($p) => "*[local-name()='$p']", explode('/', $caminho)));
            return trim((string) ($xp->query($q)->item(0)?->textContent ?? ''));
        };
        $n = fn (string $c) => (float) $v($c);
        $tributo = fn (string $grupo, string $aliq, string $valor) => [
            'aliq' => $n("$grupo/$aliq"), 'reducao' => $n("$grupo/gRed/pRedAliq"), 'efetiva' => $n("$grupo/gRed/pAliqEfet"), 'valor' => $n("$grupo/$valor"),
        ];
        $ret = fn (string $c) => $v("retEventoNFeABI/infEvento/$c") ?: $v("retEventoNFeABI/$c");

        return [
            'chave' => $v('infEvento/chNFeABI'), 'sequencia' => (int) $v('infEvento/nSeqEvento'), 'ambiente' => (int) $v('infEvento/tpAmb'),
            'dhEvento' => self::dataHora($v('infEvento/dhEvento')), 'dataPag' => self::data($v('dataPag')),
            'principal' => $n('vParcela'), 'acrescimos' => $n('vAcrescimos'), 'total' => $n('vTotalParcela'),
            'cst' => $v('evPagParcelaNFeABI/CST'), 'cclass' => $v('evPagParcelaNFeABI/cClassTrib'),
            'operacao' => $n('gIBSCBS/vOperacIndiv'), 'redAjuste' => $n('gIBSCBS/vRedAjusteIndiv'), 'redSocial' => $n('gIBSCBS/vRedSocialIndiv'),
            'bc' => $n('gIBSCBS/vBC'),
            'ibsUf' => $tributo('gIBSUF', 'pIBSUF', 'vIBSUF'), 'ibsMun' => $tributo('gIBSMun', 'pIBSMun', 'vIBSMun'), 'cbs' => $tributo('gCBS', 'pCBS', 'vCBS'),
            'protocolo' => $ret('nProt'), 'dhRegistro' => self::dataHora($ret('dhRegEvento')),
            'cStat' => $ret('cStat'), 'xMotivo' => $ret('xMotivo'),
        ];
    }

    private static function dinheiro(string $v): string
    {
        return $v === '' ? '' : 'R$ '.number_format((float) $v, 2, ',', '.');
    }

    private static function pct(string $v): string
    {
        return $v === '' ? '' : number_format((float) $v, 4, ',', '.').'%';
    }

    private static function data(string $d): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $d, $m) ? "$m[3]/$m[2]/$m[1]" : '';
    }

    /** No horário informado no XML, sem converter o fuso. */
    private static function dataHora(string $d): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}T(\d{2}:\d{2}:\d{2})/', $d, $m) ? self::data($d).' '.$m[1] : self::data($d);
    }
}
