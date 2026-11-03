<?php

/**
 * Gera os arquivos sinteticos que os fluxos enviam ao sistema. Nada aqui vem
 * de dado real: CNPJ de exemplo (11.222.333/0001-81), produtos e valores
 * inventados. Os arquivos gerados ficam commitados ao lado; rode de novo so
 * se quiser muda-los.
 *
 * php tests/regressao/fixtures/gerar.php
 */

$aqui = __DIR__;

// PNG minimo (RGB, sem compressao de paleta), escrito a mao para nao depender do GD.
function png(int $largura, int $altura, callable $cor): string
{
    $bloco = function (string $tipo, string $dados): string {
        return pack('N', strlen($dados)) . $tipo . $dados . pack('N', crc32($tipo . $dados));
    };
    $bruto = '';
    for ($y = 0; $y < $altura; $y++) {
        $bruto .= "\0";
        for ($x = 0; $x < $largura; $x++) {
            $bruto .= pack('C3', ...$cor($x, $y));
        }
    }
    return "\x89PNG\r\n\x1a\n"
        . $bloco('IHDR', pack('NNCCCCC', $largura, $altura, 8, 2, 0, 0, 0))
        . $bloco('IDAT', gzcompress($bruto, 9))
        . $bloco('IEND', '');
}

// PDF de uma pagina com texto, com xref correto (o FPDI do carimbo exige).
function pdf(array $linhas): string
{
    $texto = "BT /F1 14 Tf 60 780 Td 18 TL\n";
    foreach ($linhas as $l) {
        $texto .= '(' . addcslashes($l, '()\\') . ") Tj T*\n";
    }
    $texto .= "ET\n";
    $objetos = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        "<< /Length " . strlen($texto) . " >>\nstream\n" . $texto . "endstream",
    ];
    $saida = "%PDF-1.4\n";
    $posicoes = [];
    foreach ($objetos as $i => $o) {
        $posicoes[] = strlen($saida);
        $saida .= ($i + 1) . " 0 obj\n$o\nendobj\n";
    }
    $xref = strlen($saida);
    $saida .= "xref\n0 " . (count($objetos) + 1) . "\n0000000000 65535 f \n";
    foreach ($posicoes as $p) {
        $saida .= sprintf("%010d 00000 n \n", $p);
    }
    $saida .= "trailer\n<< /Size " . (count($objetos) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
    return $saida;
}

// XLSX com strings inline, so o necessario para o PhpSpreadsheet ler.
function xlsx(string $destino, string $aba, array $linhas): void
{
    $esc = fn($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $xmlLinhas = '';
    foreach ($linhas as $i => $celulas) {
        $r = $i + 1;
        $xmlLinhas .= "<row r=\"$r\">";
        foreach ($celulas as $j => $v) {
            if ($v === null) {
                continue;
            }
            $ref = chr(65 + $j) . $r;
            $xmlLinhas .= is_int($v) || is_float($v)
                ? "<c r=\"$ref\"><v>$v</v></c>"
                : "<c r=\"$ref\" t=\"inlineStr\"><is><t>" . $esc($v) . '</t></is></c>';
        }
        $xmlLinhas .= '</row>';
    }
    $arquivos = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $esc($aba) . '" sheetId="1" r:id="rId1"/></sheets></workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . $xmlLinhas . '</sheetData></worksheet>',
    ];
    @unlink($destino);
    $zip = new ZipArchive();
    $zip->open($destino, ZipArchive::CREATE);
    foreach ($arquivos as $nome => $conteudo) {
        $zip->addFromString($nome, $conteudo);
        $zip->setMtimeName($nome, 1767225600); // 01/01/2026, para o arquivo sair igual a cada geracao
    }
    $zip->close();
}

file_put_contents("$aqui/item.png", png(16, 16, fn($x, $y) => [($x * 16) % 256, ($y * 16) % 256, 128]));
file_put_contents("$aqui/assinatura.png", png(120, 40, fn($x, $y) => abs($y - 20 - (int) (10 * sin($x / 8))) < 2 ? [20, 20, 120] : [255, 255, 255]));
file_put_contents("$aqui/nota-ficticia.pdf", pdf([
    'NOTA FISCAL FICTICIA - REDE DE REGRESSAO',
    'Emitente: FORNECEDOR FICTICIO LTDA - CNPJ 11.222.333/0001-81',
    'Produto: TIJOLO DE TESTE 6 FUROS - 1000 UN - R$ 850,00',
    'Documento sem valor fiscal, gerado para teste.',
]));
file_put_contents("$aqui/anexo.pdf", pdf(['ANEXO FICTICIO DE PROJETO - REDE DE REGRESSAO']));

$nfe = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00">
  <NFe>
    <infNFe Id="NFe00000000000000000000000000000000000000000000" versao="4.00">
      <ide><cUF>42</cUF><natOp>VENDA</natOp><mod>55</mod><serie>1</serie><nNF>990001</nNF><dhEmi>2026-08-20T09:30:00-03:00</dhEmi></ide>
      <emit>
        <CNPJ>11222333000181</CNPJ>
        <xNome>FORNECEDOR FICTICIO DE TESTE LTDA</xNome>
        <xFant>FICTICIO TESTE</xFant>
        <enderEmit><xLgr>RUA DO TESTE</xLgr><nro>100</nro><xBairro>CENTRO</xBairro><xMun>CIDADE TESTE</xMun><UF>SC</UF><CEP>88000000</CEP><fone>4800000000</fone></enderEmit>
        <IE>000000000</IE>
      </emit>
      <det nItem="1"><prod><cProd>FT-001</cProd><xProd>TIJOLO DE TESTE 6 FUROS</xProd><uCom>UN</uCom><qCom>1000.0000</qCom><vUnCom>0.8500000000</vUnCom><vProd>850.00</vProd></prod></det>
      <det nItem="2"><prod><cProd>FT-002</cProd><xProd>AREIA FICTICIA MEDIA</xProd><uCom>M3</uCom><qCom>3.0000</qCom><vUnCom>120.0000000000</vUnCom><vProd>360.00</vProd><vDesc>10.00</vDesc></prod></det>
      <cobr>
        <fat><nFat>990001</nFat><vOrig>1210.00</vOrig><vDesc>10.00</vDesc><vLiq>1200.00</vLiq></fat>
        <dup><nDup>001</nDup><dVenc>2026-09-20</dVenc><vDup>600.00</vDup></dup>
        <dup><nDup>002</nDup><dVenc>2026-10-20</dVenc><vDup>600.00</vDup></dup>
      </cobr>
    </infNFe>
  </NFe>
</nfeProc>
XML;
file_put_contents("$aqui/nfe-ficticia.xml", $nfe);

xlsx("$aqui/pedido-ficticio.xlsx", 'Solicitação', [
    ['Obra:', 'OBRA FICTICIA DE TESTE'],
    ['Nº Pedido:', '990001'],
    ['Data da Solicitação:', '20/08/2026'],
    ['Necessidade para:', '10/09/2026'],
    ['Para ser Usado em Qual Etapa da Obra:', 'FUNDACAO'],
    ['Obs:', 'Pedido ficticio da rede de regressao'],
    [],
    ['Item', 'Descrição', 'Quantidade', 'Unidade', 'Cod'],
    [1, 'TIJOLO DE TESTE 6 FUROS', 1000, 'UN', '990002'],
    [2, 'PRODUTO FICTICIO NOVO', 5, 'UN', '990001'],
]);

echo "fixtures geradas em $aqui\n";
