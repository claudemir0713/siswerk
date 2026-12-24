<?php

namespace App\Services\Sinapi;

use XMLReader;
use ZipArchive;

/**
 * Leitor XLSX em streaming (ZipArchive + XMLReader), sem PhpSpreadsheet: nao monta objetos de celula, le a aba linha a linha e usa memoria
 * baixa e constante. Equivale ao "readDataOnly" do PhpSpreadsheet: devolve o valor bruto da celula e, para formulas, o texto "=FORMULA"
 * (o SinapiLeitorXlsx so aceita =HYPERLINK). Colunas sao indices a partir de 1.
 */
class SinapiXlsxStream
{
    private $arq;
    private $abas;                 // nome => entrada dentro do zip
    private $strings;              // sharedStrings (carregadas sob demanda, uma vez por arquivo)

    public function __construct(string $arq)
    {
        $this->arq = $arq;
    }

    /** @return string[] nomes das abas na ordem do arquivo */
    public function nomesAbas(): array
    {
        return array_keys($this->mapaAbas());
    }

    /**
     * Gera [numeroDaLinha => [coluna => valor]] apenas das linhas com conteudo, em ordem.
     * $ate limita a leitura (deteccao de cabecalho nao precisa varrer a aba toda).
     */
    public function linhas(string $aba, ?int $ate = null): \Generator
    {
        $mapa = $this->mapaAbas();
        if (!isset($mapa[$aba])) {
            throw new \RuntimeException('Aba "' . $aba . '" não encontrada na planilha.');
        }
        $strings = $this->strings();
        $x = new XMLReader();
        if (!$x->open($this->url($mapa[$aba]), null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE)) {
            throw new \RuntimeException('Não foi possível abrir a aba "' . $aba . '".');
        }
        try {
            $lin = 0;
            while ($x->read()) {
                if ($x->nodeType !== XMLReader::ELEMENT || $x->name !== 'row') {
                    continue;
                }
                $lin = (int) $x->getAttribute('r') ?: $lin + 1;
                if ($ate !== null && $lin > $ate) {
                    return;
                }
                if ($x->isEmptyElement) {
                    continue;
                }
                $row = [];
                $col = 0;
                $prof = $x->depth;
                while ($x->read()) {
                    if ($x->nodeType === XMLReader::END_ELEMENT && $x->depth === $prof) {
                        break;                                          // </row>
                    }
                    if ($x->nodeType !== XMLReader::ELEMENT || $x->name !== 'c') {
                        continue;
                    }
                    $ref = $x->getAttribute('r');
                    $col = $ref ? self::coluna($ref) : $col + 1;
                    $t = $x->getAttribute('t');
                    $vazia = $x->isEmptyElement;
                    $f = null;
                    $v = null;
                    if (!$vazia) {
                        $pc = $x->depth;
                        while ($x->read()) {
                            if ($x->nodeType === XMLReader::END_ELEMENT && $x->depth === $pc) {
                                break;                                  // </c>
                            }
                            if ($x->nodeType !== XMLReader::ELEMENT) {
                                continue;
                            }
                            if ($x->name === 'f') {
                                $f = $x->readString();
                            } elseif ($x->name === 'v' || $x->name === 'is') {
                                $v = $x->readString();
                            }
                        }
                    }
                    $val = $this->valor($t, $f, $v, $strings);
                    if ($val !== null) {
                        $row[$col] = $val;
                    }
                }
                if ($row) {
                    yield $lin => $row;
                }
            }
        } finally {
            $x->close();
        }
    }

    private function valor(?string $t, ?string $f, ?string $v, array $strings)
    {
        if ($f !== null && $f !== '') {
            return '=' . $f;                                            // formula (HYPERLINK do codigo da composicao)
        }
        if ($v === null || $v === '') {
            return null;
        }
        switch ($t) {
            case 's':
                return $strings[(int) $v] ?? null;
            case 'str':
            case 'inlineStr':
                return $v;
            case 'b':
                return $v === '1';
            case 'e':
                return null;
            default:
                if (!is_numeric($v)) {
                    return $v;
                }
                return (strpbrk($v, '.eE') === false) ? (int) $v : (float) $v;
        }
    }

    private static function coluna(string $ref): int
    {
        $n = 0;
        for ($i = 0, $l = strlen($ref); $i < $l; $i++) {
            $c = ord($ref[$i]);
            if ($c < 65 || $c > 90) {
                if ($c >= 97 && $c <= 122) {
                    $c -= 32;
                } else {
                    break;
                }
            }
            $n = $n * 26 + ($c - 64);
        }
        return $n;
    }

    private function url(string $entrada): string
    {
        return 'zip://' . $this->arq . '#' . $entrada;
    }

    private function mapaAbas(): array
    {
        if ($this->abas !== null) {
            return $this->abas;
        }
        $zip = new ZipArchive();
        if ($zip->open($this->arq) !== true) {
            throw new \RuntimeException('Não foi possível abrir a planilha (arquivo corrompido?).');
        }
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        $zip->close();
        if ($wb === false || $rels === false) {
            throw new \RuntimeException('Estrutura XLSX inválida (workbook não encontrado).');
        }
        $alvo = [];
        $r = new \SimpleXMLElement($rels);
        foreach ($r->Relationship as $rel) {
            $alvo[(string) $rel['Id']] = (string) $rel['Target'];
        }
        $w = new \SimpleXMLElement($wb);
        $w->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $this->abas = [];
        foreach ($w->xpath('//m:sheets/m:sheet') as $s) {
            $rid = (string) $s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $t = $alvo[$rid] ?? null;
            if ($t === null) {
                continue;
            }
            $this->abas[(string) $s['name']] = ltrim($t[0] === '/' ? $t : 'xl/' . $t, '/');
        }
        return $this->abas;
    }

    private function strings(): array
    {
        if ($this->strings !== null) {
            return $this->strings;
        }
        $this->strings = [];
        $zip = new ZipArchive();
        $existe = $zip->open($this->arq) === true && $zip->locateName('xl/sharedStrings.xml') !== false;
        $zip->close();
        if (!$existe) {
            return $this->strings;
        }
        $x = new XMLReader();
        $x->open($this->url('xl/sharedStrings.xml'), null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        try {
            while ($x->read()) {
                if ($x->nodeType !== XMLReader::ELEMENT || $x->name !== 'si') {
                    continue;
                }
                $txt = '';
                if (!$x->isEmptyElement) {
                    $prof = $x->depth;
                    $fonetico = false;
                    while ($x->read()) {
                        if ($x->nodeType === XMLReader::END_ELEMENT) {
                            if ($x->depth === $prof) {
                                break;                                  // </si>
                            }
                            if ($x->name === 'rPh') {
                                $fonetico = false;
                            }
                            continue;
                        }
                        if ($x->nodeType !== XMLReader::ELEMENT) {
                            continue;
                        }
                        if ($x->name === 'rPh') {
                            $fonetico = !$x->isEmptyElement;
                        } elseif ($x->name === 't' && !$fonetico) {
                            $txt .= $x->readString();
                        }
                    }
                }
                $this->strings[] = $txt;
            }
        } finally {
            $x->close();
        }
        return $this->strings;
    }
}
