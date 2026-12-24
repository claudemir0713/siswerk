<?php

namespace App\Services\Suprimentos;

/**
 * Leitor do XML da NF-e (modelo 55) para a nota de compra do módulo. Só lê e valida; não grava nada.
 * Recusa DOCTYPE/ENTITY e rede (XXE), confere o dígito verificador da chave de acesso e o protocolo de autorização (quando o
 * arquivo traz protNFe). Devolve ['erros' => [...], 'dados' => [...]]; com erro, 'dados' é null.
 */
class SupNfeXml
{
    const NS = 'http://www.portalfiscal.inf.br/nfe';

    public static function ler(string $conteudo, array $modelos = ['55']): array
    {
        $bruto = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
        if (stripos($bruto, '<!DOCTYPE') !== false || stripos($bruto, '<!ENTITY') !== false) {
            return ['erros' => ['XML recusado: declarações DOCTYPE/ENTITY não são permitidas.'], 'dados' => null];
        }
        $anterior = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($bruto, 'SimpleXMLElement', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        if (!$xml) {
            return ['erros' => ['O arquivo não é um XML válido ou está corrompido.'], 'dados' => null];
        }
        $xml->registerXPathNamespace('n', self::NS);
        $infs = $xml->xpath('//n:infNFe');
        if (!$infs) {
            return ['erros' => ['O arquivo não é uma NF-e (grupo infNFe não encontrado no namespace portalfiscal.inf.br/nfe).'], 'dados' => null];
        }
        $inf = $infs[0];
        $inf->registerXPathNamespace('n', self::NS);
        $erros = [];
        $chave = preg_replace('/^NFe/', '', (string) $inf['Id']);
        if (!self::dvValido($chave)) {
            $erros[] = 'A chave de acesso da NF-e é inválida (44 dígitos com dígito verificador correto).';
        }
        $modelo = self::x($inf, 'n:ide/n:mod');
        if ($modelo !== '' && !in_array($modelo, $modelos, true)) {
            $erros[] = 'Só a NF-e modelo 55 é aceita (o arquivo é modelo ' . $modelo . ').';
        }
        $prot = null;
        foreach ($xml->xpath('//n:protNFe/n:infProt') ?: [] as $p) {
            $p->registerXPathNamespace('n', self::NS);
            if (self::x($p, 'n:chNFe') === $chave) { $prot = $p; break; }
        }
        $cstat = $prot ? self::x($prot, 'n:cStat') : null;
        if ($prot && !in_array($cstat, ['100', '150'], true)) {
            $erros[] = 'A NF-e não está autorizada (cStat ' . $cstat . ').';
        }
        $dh = self::x($inf, 'n:ide/n:dhEmi') ?: self::x($inf, 'n:ide/n:dEmi');
        $emissao = preg_match('/^(\d{4}-\d{2}-\d{2})/', $dh, $m) ? $m[1] : null;
        if (!$emissao) { $erros[] = 'Data de emissão não encontrada no XML.'; }
        $itens = [];
        foreach ($inf->xpath('n:det') ?: [] as $det) {
            $det->registerXPathNamespace('n', self::NS);
            $itens[] = ['n' => (int) $det['nItem'], 'cod' => self::x($det, 'n:prod/n:cProd'), 'descricao' => self::x($det, 'n:prod/n:xProd'), 'und' => strtoupper(self::x($det, 'n:prod/n:uCom')),
                'qtd' => (float) self::x($det, 'n:prod/n:qCom'), 'vlr_unit' => (float) self::x($det, 'n:prod/n:vUnCom'), 'valor' => round((float) self::x($det, 'n:prod/n:vProd'), 2), 'desconto' => round((float) self::x($det, 'n:prod/n:vDesc'), 2),
                'ncm' => self::x($det, 'n:prod/n:NCM') ?: null, 'cfop' => self::x($det, 'n:prod/n:CFOP') ?: null,
                'v_cbs' => (float) self::x($det, 'n:imposto/n:IBSCBS/n:gIBSCBS/n:gCBS/n:vCBS')];
        }
        if (!$itens) { $erros[] = 'A NF-e não tem itens.'; }
        $produtos = round(array_sum(array_column($itens, 'valor')), 2);
        $desc = round(array_sum(array_column($itens, 'desconto')), 2);
        $tot = ['produtos' => $produtos, 'frete' => 0.0, 'outras' => 0.0, 'desconto' => $desc, 'nf' => null];
        $icms = $inf->xpath('n:total/n:ICMSTot');
        if ($icms) {
            $it = $icms[0]; $it->registerXPathNamespace('n', self::NS);
            $tot = ['produtos' => round((float) self::x($it, 'n:vProd'), 2), 'frete' => round((float) self::x($it, 'n:vFrete'), 2), 'outras' => round((float) self::x($it, 'n:vSeg') + (float) self::x($it, 'n:vOutro'), 2), 'desconto' => round((float) self::x($it, 'n:vDesc'), 2), 'nf' => round((float) self::x($it, 'n:vNF'), 2)];
        }
        $tot['nf'] = $tot['nf'] ?: round($tot['produtos'] + $tot['frete'] + $tot['outras'] - $tot['desconto'], 2);
        $dups = [];
        foreach ($inf->xpath('n:cobr/n:dup') ?: [] as $d) {
            $d->registerXPathNamespace('n', self::NS);
            $dups[] = ['numero' => self::x($d, 'n:nDup'), 'vencimento' => self::x($d, 'n:dVenc'), 'valor' => round((float) self::x($d, 'n:vDup'), 2)];
        }
        if ($dups && abs(array_sum(array_column($dups, 'valor')) - $tot['nf']) > 0.05) {
            $erros[] = 'A soma das duplicatas (R$ ' . number_format(array_sum(array_column($dups, 'valor')), 2, ',', '.') . ') não confere com o valor da NF-e (R$ ' . number_format($tot['nf'], 2, ',', '.') . ').';
        }
        if ($erros) {
            return ['erros' => $erros, 'dados' => null];
        }
        return ['erros' => [], 'dados' => [
            'chave' => $chave, 'numero' => ltrim(self::x($inf, 'n:ide/n:nNF'), '0') ?: '0', 'serie' => self::x($inf, 'n:ide/n:serie'), 'emissao' => $emissao,
            'emitente' => ['doc' => self::digitos(self::x($inf, 'n:emit/n:CNPJ') ?: self::x($inf, 'n:emit/n:CPF')), 'nome' => self::x($inf, 'n:emit/n:xNome')],
            'destinatario' => ['doc' => self::digitos(self::x($inf, 'n:dest/n:CNPJ') ?: self::x($inf, 'n:dest/n:CPF'))],
            'itens' => $itens, 'totais' => $tot, 'duplicatas' => $dups, 'protocolo' => $prot ? ['cstat' => $cstat, 'numero' => self::x($prot, 'n:nProt')] : null,
        ]];
    }

    public static function dvValido(string $chave): bool
    {
        if (!preg_match('/^\d{44}$/', $chave)) {
            return false;
        }
        $soma = 0; $peso = 2;
        for ($i = 42; $i >= 0; $i--) {
            $soma += ((int) $chave[$i]) * $peso;
            $peso = $peso >= 9 ? 2 : $peso + 1;
        }
        $resto = $soma % 11;
        return ($resto < 2 ? 0 : 11 - $resto) === (int) $chave[43];
    }

    public static function digitos($v): string
    {
        return preg_replace('/\D+/', '', (string) $v);
    }

    private static function x($no, string $caminho): string
    {
        $r = $no->xpath($caminho);
        return $r ? trim((string) $r[0]) : '';
    }
}
