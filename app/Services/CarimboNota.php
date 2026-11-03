<?php

namespace App\Services;

use Mpdf\Mpdf;
use setasign\Fpdi\PdfParser\CrossReference\CrossReferenceException;
use setasign\Fpdi\PdfParser\PdfParserException;

/**
 * Carimbo de recebimento de notas fiscais (PDF).
 *
 * Reduz a primeira pagina da nota e desenha o carimbo na faixa que sobra no
 * rodape. As demais paginas ficam como estao.
 *
 * $dados = [
 *   'obra'       => 'TARUMÃ',
 *   'data'       => '30/09/2026',
 *   'quantidade' => ['situacao' => 'C'|'NC', 'obs' => ''],
 *   'nota'       => ['situacao' => 'C'|'NC', 'obs' => ''],
 *   'qualidade'  => ['situacao' => 'C'|'NC', 'obs' => ''],
 * ]
 */
class CarimboNota
{
    const LARGURA = 70;   // carimbo em mm (a altura e metade)
    const MARGEM = 5;     // margem do rodape e do topo da pagina (mm)
    const ESPACO = 2;     // entre a nota e o carimbo (mm)

    private $assinatura;
    private $tempDir;

    public function __construct($assinatura = null, $tempDir = null)
    {
        $this->assinatura = $assinatura && is_file($assinatura) ? $assinatura : null;
        $this->tempDir = $tempDir ?: sys_get_temp_dir();
    }

    /** Gera o PDF carimbado em $destino. Lanca \RuntimeException se o PDF nao puder ser lido. */
    public function carimbar($origem, $destino, array $dados)
    {
        try {
            $this->gerar($origem, $destino, $dados);
        } catch (CrossReferenceException | PdfParserException $e) {
            // PDF com compressao que o parser gratuito do FPDI nao le:
            // o qpdf reescreve o arquivo no formato classico e tentamos de novo.
            $normalizado = $this->normalizar($origem);
            try {
                $this->gerar($normalizado, $destino, $dados);
            } catch (CrossReferenceException | PdfParserException $e2) {
                throw new \RuntimeException('Não foi possível ler este PDF.', 0, $e2);
            } finally {
                @unlink($normalizado);
            }
        }
        return $destino;
    }

    /** Junta varios PDFs (ja carimbados) em um so, na ordem recebida. */
    public function juntar(array $arquivos, $destino)
    {
        $mpdf = $this->novoMpdf();
        foreach ($arquivos as $arquivo) {
            $paginas = $mpdf->setSourceFile($arquivo);
            for ($p = 1; $p <= $paginas; $p++) {
                $this->adicionarPagina($mpdf, $mpdf->importPage($p), 1);
            }
        }
        $mpdf->Output($destino, \Mpdf\Output\Destination::FILE);
        return $destino;
    }

    /**
     * Converte uma foto/scan de assinatura (fundo claro) em PNG com fundo
     * transparente, recortado nas bordas da assinatura.
     */
    public static function prepararAssinatura($origem, $destino)
    {
        $img = @imagecreatefromstring(file_get_contents($origem));
        if (!$img) {
            throw new \RuntimeException('Imagem da assinatura inválida.');
        }
        // reduz fotos grandes de celular antes de varrer pixel a pixel
        if (imagesx($img) > 1200) {
            $img = imagescale($img, 1200);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $x0 = $w; $y0 = $h; $x1 = -1; $y1 = -1;
        $alfa = [];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorsforindex($img, imagecolorat($img, $x, $y));
                // pixel transparente conta como fundo branco
                $opaco = 1 - $c['alpha'] / 127;
                $lum = ($c['red'] + $c['green'] + $c['blue']) / 3 * $opaco + 255 * (1 - $opaco);
                if ($lum > 170) {
                    continue; // fundo
                }
                $alfa[$y][$x] = (int) ($lum / 170 * 127);
                $x0 = min($x0, $x); $y0 = min($y0, $y);
                $x1 = max($x1, $x); $y1 = max($y1, $y);
            }
        }
        if ($x1 < 0) {
            throw new \RuntimeException('Nenhuma assinatura encontrada na imagem.');
        }
        $out = imagecreatetruecolor($x1 - $x0 + 1, $y1 - $y0 + 1);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        foreach ($alfa as $y => $linha) {
            foreach ($linha as $x => $a) {
                imagesetpixel($out, $x - $x0, $y - $y0, imagecolorallocatealpha($out, 0, 0, 0, $a));
            }
        }
        imagepng($out, $destino);
        return $destino;
    }

    private function gerar($origem, $destino, array $dados)
    {
        $L = self::LARGURA;
        $A = $L / 2;
        $mpdf = $this->novoMpdf();

        $paginas = $mpdf->setSourceFile($origem);
        for ($p = 1; $p <= $paginas; $p++) {
            $tpl = $mpdf->importPage($p);
            if ($p > 1) {
                $this->adicionarPagina($mpdf, $tpl, 1);
                continue;
            }
            // reduz a nota para abrir uma faixa do tamanho do carimbo no rodape
            $t = $mpdf->getTemplateSize($tpl);
            $faixa = self::MARGEM + $A + self::ESPACO;
            $escala = ($t['height'] - $faixa - self::MARGEM) / $t['height'];
            $this->adicionarPagina($mpdf, $tpl, $escala, self::MARGEM);
            $this->desenharCarimbo($mpdf, ($t['width'] - $L) / 2, $t['height'] - self::MARGEM - $A, $L, $A, $dados);
        }

        $mpdf->Output($destino, \Mpdf\Output\Destination::FILE);
    }

    private function novoMpdf()
    {
        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0,
            'margin_header' => 0, 'margin_footer' => 0,
            'tempDir' => $this->tempDir . '/mpdf',
        ]);
        $mpdf->SetAutoPageBreak(false);
        return $mpdf;
    }

    /** Nova pagina do tamanho da original, com a original centralizada na escala dada. */
    private function adicionarPagina(Mpdf $mpdf, $tpl, $escala, $y = 0)
    {
        $t = $mpdf->getTemplateSize($tpl);
        $mpdf->AddPageByArray([
            'orientation' => $t['width'] > $t['height'] ? 'L' : 'P',
            'sheet-size' => [min($t['width'], $t['height']), max($t['width'], $t['height'])],
        ]);
        $w = $t['width'] * $escala;
        $mpdf->useTemplate($tpl, ($t['width'] - $w) / 2, $y, $w, $t['height'] * $escala);
    }

    private function normalizar($origem)
    {
        $saida = tempnam($this->tempDir, 'qpdf');
        $cmd = 'qpdf --object-streams=disable ' . escapeshellarg($origem) . ' ' . escapeshellarg($saida) . ' 2>&1';
        exec($cmd, $log, $codigo);
        // 0 = ok, 3 = ok com avisos
        if (!in_array($codigo, [0, 3], true) || !filesize($saida)) {
            @unlink($saida);
            throw new \RuntimeException('Não foi possível ler este PDF.');
        }
        return $saida;
    }

    private function desenharCarimbo(Mpdf $m, $x, $y, $L, $A, array $d)
    {
        $k = $L / 92; // fontes e linhas foram calibradas para 92 mm
        // colunas e linhas proporcionais ao carimbo de referencia (800x400)
        $cx = [0, .294, .379, .465, 1];
        $ly = [0, .193, .333, .47, .613, .75, 1];
        $X = array_map(function ($f) use ($x, $L) { return $x + $f * $L; }, $cx);
        $Y = array_map(function ($f) use ($y, $A) { return $y + $f * $A; }, $ly);

        $m->SetDrawColor(0, 0, 0);
        $m->SetLineWidth(0.5 * $k);
        $m->Rect($x, $y, $L, $A);
        $m->SetLineWidth(0.35 * $k);
        for ($i = 1; $i < count($Y) - 1; $i++) {
            $m->Line($x, $Y[$i], $x + $L, $Y[$i]);
        }
        $m->Line($X[1], $y, $X[1], $y + $A);
        $m->Line($X[2], $Y[1], $X[2], $y + $A);
        $m->Line($X[3], $Y[1], $X[3], $y + $A);

        $m->SetTextColor(0, 0, 0);
        $celula = function ($col, $lin, $texto, $tam, $alinha = 'L', $estilo = 'B', $colFim = null) use ($m, $X, $Y, $k) {
            $colFim = $colFim ?? $col + 1;
            $m->SetFont('dejavusanscondensed', $estilo, $tam * $k);
            $m->SetXY($X[$col] + $k, $Y[$lin]);
            $m->Cell($X[$colFim] - $X[$col] - 2 * $k, $Y[$lin + 1] - $Y[$lin], $texto, 0, 0, $alinha);
        };

        // cabecalho fixo
        $celula(0, 0, 'OBRA:', 13, 'C');
        $celula(0, 1, 'ITEM', 10);
        $celula(1, 1, 'C', 10, 'C');
        $celula(2, 1, 'NC', 10, 'C');
        $celula(3, 1, 'OBSERVAÇÕES', 10);
        $celula(0, 2, 'QUANTIDADE:', 6.5);
        $celula(0, 3, 'NOTA FISCAL:', 6.5);
        $celula(0, 4, 'QUALIDADE:', 6.5);
        $celula(0, 5, 'DATA:', 6.5);
        $celula(3, 5, 'RESP:', 6.5);

        // preenchimento
        $celula(1, 0, $this->ajustar($m, $d['obra'] ?? '', $X[4] - $X[1] - 2 * $k, 12 * $k), 12, 'C', 'B', 4);
        foreach (['quantidade' => 2, 'nota' => 3, 'qualidade' => 4] as $chave => $lin) {
            $item = $d[$chave] ?? [];
            $col = (($item['situacao'] ?? 'C') === 'NC') ? 2 : 1;
            $celula($col, $lin, 'X', 10, 'C');
            $obs = trim($item['obs'] ?? '');
            if ($obs !== '') {
                $this->observacao($m, $obs, $X[3] + $k, $Y[$lin], $X[4] - $X[3] - 2 * $k, $Y[$lin + 1] - $Y[$lin], $k);
            }
        }
        // data: na mesma celula do rotulo, alinhada a direita
        $celula(0, 5, $d['data'] ?? '', 7.5, 'R', '');

        if ($this->assinatura) {
            $alt = $Y[6] - $Y[5] - 2 * $k;
            $larg = $X[4] - $X[3] - 14 * $k;
            // encaixa a assinatura na celula sem distorcer
            [$iw, $ih] = getimagesize($this->assinatura);
            $w = min($larg, $alt * $iw / $ih);
            $h = $w * $ih / $iw;
            $m->Image($this->assinatura, $X[3] + 12 * $k, $Y[5] + ($Y[6] - $Y[5] - $h) / 2, $w, $h, 'png');
        }
    }

    /** Observacao em uma linha; se nao couber, fonte menor em ate duas linhas. */
    private function observacao(Mpdf $m, $texto, $x, $y, $largura, $altura, $k)
    {
        $m->SetFont('dejavusanscondensed', '', 7 * $k);
        if ($m->GetStringWidth($texto) <= $largura) {
            $m->SetXY($x, $y);
            $m->Cell($largura, $altura, $texto, 0, 0, 'L');
            return;
        }
        $tam = 5.5 * $k;
        $m->SetFont('dejavusanscondensed', '', $tam);
        $palavras = preg_split('/\s+/u', $texto);
        $linhas = [''];
        foreach ($palavras as $p) {
            $i = count($linhas) - 1;
            $tentativa = trim($linhas[$i] . ' ' . $p);
            if ($m->GetStringWidth($tentativa) <= $largura || $linhas[$i] === '') {
                $linhas[$i] = $tentativa;
            } elseif ($i === 0) {
                $linhas[] = $p;
            } else {
                $linhas[1] .= ' ' . $p; // sobra vai para a segunda linha e e cortada
            }
        }
        $linhas = array_map(function ($l) use ($m, $largura, $tam) {
            return $this->ajustar($m, $l, $largura, $tam, '');
        }, array_slice($linhas, 0, 2));
        $hLinha = $tam * 0.3528 * 1.25; // pt -> mm, com entrelinha
        $topo = $y + ($altura - $hLinha * count($linhas)) / 2;
        foreach ($linhas as $i => $l) {
            $m->SetXY($x, $topo + $i * $hLinha);
            $m->Cell($largura, $hLinha, $l, 0, 0, 'L');
        }
    }

    /** Corta o texto com reticencias se nao couber na largura. */
    private function ajustar(Mpdf $m, $texto, $largura, $tam, $estilo = 'B')
    {
        $m->SetFont('dejavusanscondensed', $estilo, $tam);
        if ($m->GetStringWidth($texto) <= $largura) {
            return $texto;
        }
        while (mb_strlen($texto) > 1 && $m->GetStringWidth($texto . '…') > $largura) {
            $texto = mb_substr($texto, 0, -1);
        }
        return rtrim($texto) . '…';
    }
}
