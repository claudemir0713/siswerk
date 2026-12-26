<?php

namespace App\Support;

use Mpdf\Mpdf;

/**
 * Toda impressão do sistema sai em PDF gerado pelo mPDF (nunca pelo window.print() do navegador).
 */
class PdfSaida
{
    public static function mpdf(array $opt = []): Mpdf
    {
        $dir = storage_path('app/mpdf');
        if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
        return new Mpdf($opt + ['format' => 'A4', 'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 10, 'margin_bottom' => 12, 'tempDir' => $dir, 'default_font' => 'arial']);
    }

    /** Resposta HTTP com o PDF aberto no navegador. */
    public static function resposta(Mpdf $m, string $arquivo)
    {
        return response($m->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '-', $arquivo) . '"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** HTML pronto -> PDF. */
    public static function html(string $html, string $arquivo, string $titulo = '', array $opt = [], string $rodape = '')
    {
        $m = self::mpdf($opt);
        if ($titulo !== '') { $m->SetTitle($titulo); }
        if ($rodape !== '') { $m->SetFooter($rodape); }
        $m->WriteHTML($html);
        return self::resposta($m, $arquivo);
    }

    /** Texto puro (minutas) -> PDF em fonte monoespaçada, preservando quebras e espaços. */
    public static function texto(string $texto, string $titulo, string $arquivo)
    {
        $html = '<div style="font-family:dejavusansmono;font-size:9pt;line-height:1.35">' . nl2br(str_replace('  ', '&nbsp; ', e($texto))) . '</div>';
        return self::html($html, $arquivo, $titulo, [], $titulo . '||Página {PAGENO}/{nbpg}');
    }

    /** Logo para documentos: a enviada em Dados da empresa; se não houver, a logo padrão do sistema. */
    private static function logoDocumento(): string
    {
        try {
            $e = \App\Models\empresa::first();
            if ($e && $e->logo) {
                $base = preg_replace('/[^A-Za-z0-9_-]/', '', (string) (session('base') ?: config('database.default')));
                $p = \Illuminate\Support\Facades\Storage::disk('public')->path('empresa/' . $base . '/' . basename((string) $e->logo));
                if (is_file($p)) { return $p; }
            }
        } catch (\Throwable $x) { }
        return public_path('img/logo-werk.png');
    }

    /** Cabeçalho timbrado (logo e dados da empresa) usado nos documentos. */
    public static function cabecalhoEmpresa(): string
    {
        $em = null; try { $em = \App\Models\empresa::first(); } catch (\Throwable $x) { }
        $fmtCnpj = function ($v) { $d = preg_replace('/\D+/', '', (string) $v); return strlen($d) === 14 ? preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d) : (string) $v; };
        $linhasEmp = []; if ($em) {
            $linhasEmp[] = '<b>' . e($em->razao) . '</b>'; if ($em->cnpj) { $linhasEmp[] = 'CNPJ ' . e($fmtCnpj($em->cnpj)); }
            $end = trim(implode(', ', array_filter([trim((string) $em->endereco) . ($em->numero ? ', ' . $em->numero : ''), trim((string) $em->bairro), trim((string) $em->cidade) . ($em->uf ? '/' . $em->uf : '')])), ', '); if ($end !== '') { $linhasEmp[] = e($end); }
            $c = array_filter([$em->telefone, $em->email]); if ($c) { $linhasEmp[] = e(implode('  ·  ', $c)); }
        }
        $logo = self::logoDocumento();
        return '<table width="100%" style="border-bottom:1.2pt solid #0f2a4d;padding-bottom:3mm"><tr><td width="38%" style="vertical-align:middle"><img src="' . $logo . '" style="height:13mm"></td>'
            . '<td width="62%" style="text-align:right;font-size:7.5pt;color:#5b6b7e;line-height:1.35;vertical-align:middle">' . implode('<br>', $linhasEmp) . '</td></tr></table>';
    }

    /**
     * Contrato / termo de aditivo (texto da minuta) em papel timbrado. O texto gravado não muda; só a apresentação:
     * capa com título e número, quadro-resumo e cronograma em tabelas, partes em cartões, cláusulas numeradas com recuo,
     * cláusulas de destaque (prazo de tolerância e resolução) em caixa própria, assinaturas sem quebra de página,
     * Anexo I em página própria, cabeçalho completo só na 1ª página e rubricas no rodapé.
     */
    public static function contrato(string $texto, string $titulo, string $arquivo, bool $previa = false, array $partes = [])
    {
        if (MinutaHtml::ehHtml($texto)) {   // minuta feita no editor rico
            [$tt, $ss, $corpo] = MinutaHtml::capa(HtmlSeguro::limpar($texto));
            $h = ($tt !== '' ? '<div class="capa"><div class="capa-t">' . $tt . '</div>' . ($ss !== '' ? '<div class="capa-s">' . $ss . '</div>' : '') . '</div>' : '')
                . '<div class="doc">' . MinutaHtml::paraPdf($corpo) . '</div>';
        } else {
            $linhas = preg_split('/\n/', str_replace(["\r\n", "\r"], "\n", trim($texto)));
            $tituloDoc = array_shift($linhas); $sub = '';
            if ($linhas && preg_match('/^(minuta|versão)/i', trim($linhas[0]))) { $sub = trim((string) array_shift($linhas)); }
            $blocos = preg_split('/\n{2,}/', trim(implode("\n", $linhas)));
            $h = '<div class="capa"><div class="capa-t">' . e(trim((string) $tituloDoc)) . '</div>' . ($sub !== '' ? '<div class="capa-s">' . e($sub) . '</div>' : '') . '</div>';
            foreach ($blocos as $b) { $h .= self::contratoBloco($b, $partes); }
        }

        $css = '
            body{font-family:dejavusans;color:#1b2a3d;font-size:9.2pt}
            .capa{text-align:center;margin:1mm 0 5mm;padding:3mm 0 3.5mm;border-bottom:0.6pt solid #0f2a4d}
            .capa-t{font-size:15.5pt;font-weight:bold;color:#0f2a4d;letter-spacing:.4pt;line-height:1.25}
            .capa-s{font-size:8.5pt;color:#6b7a8c;margin-top:1.6mm}
            .sec{background:#0f2a4d;color:#ffffff;font-size:9.6pt;font-weight:bold;letter-spacing:.3pt;padding:1.7mm 3mm;margin:6mm 0 2.5mm;page-break-after:avoid}
            .cl{font-size:10pt;font-weight:bold;color:#0f2a4d;margin:0 0 1.6mm;padding:0 0 1mm 2.6mm;border-left:3pt solid #c8a24a;border-bottom:0.5pt solid #c9d4e2;page-break-after:avoid}
            .cl .n{color:#a47c1f}
            .p{text-align:justify;line-height:1.55;margin:0 0 2mm}
            table.it{width:100%;border-collapse:collapse;margin:0 0 1.6mm}
            table.it td{vertical-align:top;line-height:1.55;text-align:justify;padding:0}
            td.no{width:11mm;font-weight:bold;color:#0f2a4d;text-align:left}
            .destaque{background:#fff7e0;border:0.8pt solid #e2c26b;border-left:3pt solid #c8a24a;padding:2.5mm 3.5mm 1mm;margin:1mm 0 3mm}
            .destaque table.it td{text-align:justify}
            .tag{font-size:6.8pt;color:#8a6414;font-weight:bold;letter-spacing:.5pt}
            table.q{width:100%;border-collapse:collapse;margin:0 0 3mm;border:0.6pt solid #c9d4e2}
            table.q td{padding:1.5mm 3mm;font-size:8.6pt;border-bottom:0.4pt solid #dfe6ef;vertical-align:top;line-height:1.4}
            table.q td.k{width:34mm;background:#eef2f8;color:#0f2a4d;font-weight:bold;font-size:8pt}
            table.q tr.z td.v{background:#f8fafd}
            table.f{width:100%;border-collapse:collapse;margin:1mm 0 3mm;border:0.6pt solid #c9d4e2}
            table.f th{background:#0f2a4d;color:#ffffff;font-size:7.8pt;padding:1.6mm 2.2mm;text-align:left;font-weight:bold}
            table.f td{font-size:8.3pt;padding:1.4mm 2.2mm;border-bottom:0.4pt solid #dfe6ef;vertical-align:top}
            table.f tr.z td{background:#f4f7fb}
            table.f tr.tot td{background:#e6ecf5;font-weight:bold;color:#0f2a4d;border-top:0.8pt solid #0f2a4d}
            td.r,th.r{text-align:right}
            td.c,th.c{text-align:center}
            .parte{border:0.6pt solid #c9d4e2;border-left:3pt solid #0f2a4d;background:#f8fafd;padding:1.8mm 3.5mm;margin:0 0 1.8mm}
            .parte .nm{font-size:9.6pt;font-weight:bold;color:#0f2a4d}
            .parte .pp{font-size:7.6pt;color:#6b7a8c;text-transform:uppercase;letter-spacing:.3pt}
            .parte .dd{font-size:8.3pt;color:#334155;margin-top:0.6mm}
            .rot{font-size:7.6pt;font-weight:bold;color:#a47c1f;letter-spacing:.5pt;margin:2.5mm 0 1mm}
            .data{text-align:right;margin:7mm 0 0;font-size:9.5pt}
            .ass{width:100%;margin-top:15mm;page-break-inside:avoid}
            .ass td.s{text-align:center;border-top:0.8pt solid #1b2a3d;padding-top:1.5mm;vertical-align:top}
            .ass .pap{font-size:8.5pt;font-weight:bold;color:#1b2a3d}
            .ass .nm{font-size:8.3pt;color:#334155;margin-top:0.8mm}
            .ass .ln{font-size:8pt;color:#334155;margin-top:3.2mm;text-align:left;border-bottom:0.5pt solid #7a8898;padding-bottom:0.3mm}
            .doc h1{font-size:13pt;font-weight:bold;color:#0f2a4d;margin:6mm 0 2.5mm;text-align:center}
            .doc h2{background:#0f2a4d;color:#ffffff;font-size:9.6pt;font-weight:bold;letter-spacing:.3pt;padding:1.7mm 3mm;margin:6mm 0 2.5mm;page-break-after:avoid}
            .doc h3{font-size:10pt;font-weight:bold;color:#0f2a4d;margin:5.5mm 0 1.6mm;padding:0 0 1mm 2.6mm;border-left:3pt solid #c8a24a;border-bottom:0.5pt solid #c9d4e2;page-break-after:avoid}
            .doc h4{font-size:9.4pt;font-weight:bold;color:#0f2a4d;margin:4mm 0 1.4mm;page-break-after:avoid}
            .doc p{text-align:justify;line-height:1.55;margin:0 0 2mm}
            .doc ul,.doc ol{margin:0 0 2.2mm 0;padding-left:7mm}
            .doc li{line-height:1.5;margin:0 0 1mm;text-align:justify}
            .doc blockquote{margin:1mm 0 2.5mm 6mm;padding-left:3mm;border-left:1.2pt solid #c9d4e2;color:#334155}
            .doc hr{color:#c9d4e2;height:0.6pt;margin:3mm 0}
            .doc table{width:100%;border-collapse:collapse;margin:1mm 0 3mm}
            .doc table td,.doc table th{border:0.4pt solid #c9d4e2;padding:1.4mm 2.2mm;font-size:8.6pt;vertical-align:top;line-height:1.4}
            .doc table th{background:#0f2a4d;color:#ffffff;font-weight:bold;font-size:7.8pt;text-align:left}
            .doc table td p,.doc table th p{margin:0 0 .6mm;text-align:left}
            .doc table.q td.k{width:34mm;background:#eef2f8;color:#0f2a4d;font-weight:bold;font-size:8pt}
            .doc table.f tr.tot td{background:#e6ecf5;font-weight:bold;color:#0f2a4d;border-top:0.8pt solid #0f2a4d}
            .doc table.assinaturas{margin-top:15mm;border-collapse:separate;border-spacing:6mm 0;page-break-inside:avoid}
            .doc table.assinaturas td{border:none;border-top:0.8pt solid #1b2a3d;text-align:center;padding:1.5mm 0 0;font-size:8.3pt}
            .doc table.assinaturas td p{text-align:center;margin:0 0 .8mm}
            .doc ul.partes{list-style:none;padding-left:0}
            .doc ul.partes li{border:0.6pt solid #c9d4e2;border-left:3pt solid #0f2a4d;background:#f8fafd;padding:1.8mm 3.5mm;margin:0 0 1.8mm;text-align:left}
            .doc .destaque{background:#fff7e0;border:0.8pt solid #e2c26b;border-left:3pt solid #c8a24a;padding:2.5mm 3.5mm 1mm;margin:1mm 0 3mm}
            .doc .subtitulo{text-align:center;color:#6b7a8c;font-size:8.5pt}
        ';
        $logoPeq = self::logoDocumento();
        $cabPeq = '<table width="100%" style="border-bottom:0.6pt solid #c9d4e2"><tr><td width="30%" style="vertical-align:middle"><img src="' . $logoPeq . '" style="height:7mm"></td>'
            . '<td width="70%" style="text-align:right;font-size:7.3pt;color:#7a8898;vertical-align:middle">' . e($titulo) . '</td></tr></table>';

        $m = self::mpdf(['margin_left' => 20, 'margin_right' => 18, 'margin_top' => 22, 'margin_bottom' => 20, 'margin_header' => 8, 'margin_footer' => 8, 'default_font' => 'dejavusans']);
        $m->SetTitle($titulo);
        $m->SetFooter('<table width="100%" style="font-size:7.3pt;color:#7a8898"><tr><td width="40%">' . e($titulo) . '</td><td width="34%" style="text-align:center">Rubricas: ____________ ____________</td><td width="26%" style="text-align:right">Página {PAGENO} de {nbpg}</td></tr></table>');
        if ($previa) { $m->SetWatermarkText('PRÉVIA', 0.07); $m->showWatermarkText = true; }
        $cabs = '<htmlpageheader name="cab1">' . self::cabecalhoEmpresa() . '</htmlpageheader><htmlpageheader name="cabN">' . $cabPeq . '</htmlpageheader>';
        $pg = '@page{margin-top:22mm;header:html_cabN} @page :first{margin-top:42mm;header:html_cab1}';
        $m->WriteHTML('<style>' . $pg . $css . '</style>' . $cabs . $h);
        return self::resposta($m, $arquivo);
    }

    /** Um bloco (separado por linha em branco) da minuta, já em HTML. */
    private static function contratoBloco(string $b, array $partes): string
    {
        $ls = explode("\n", $b);
        if (preg_match('/^_{8,}/', trim($ls[0]))) { return self::contratoAssinaturas($ls, $partes); }
        if (count($ls) === 1 && preg_match('/^\d{1,2} de \p{L}+ de \d{4}\.?$/u', trim($ls[0]))) { return '<p class="data">' . e(trim($ls[0])) . '</p>'; }

        $h = ''; $i = 0; $destaque = false; $fim = ''; $cab = '';
        $t0 = trim($ls[0]);
        if (preg_match('/^(CLÁUSULA)\s+(\S+)\s*[—–-]\s*(.+)$/u', $t0, $x)) {
            $destaque = (bool) preg_match('/TOLER[ÂA]NCIA|RESOLU[ÇC][ÃA]O/u', $x[3]);
            $cab = '<div class="cl"><span class="n">CLÁUSULA ' . e($x[2]) . '</span> &nbsp;—&nbsp; ' . e($x[3]) . '</div>'; $i = 1;
            if ($destaque) { $h .= $cab; $cab = ''; $h .= '<div class="destaque"><div class="tag">CLÁUSULA EM DESTAQUE — LEIA COM ATENÇÃO</div>'; $fim = '</div>'; }
        } elseif (preg_match('/^(SEÇÃO|CAPÍTULO)\b/u', $t0)) {
            if (preg_match('/ANEXO/u', $t0)) { $h .= '<pagebreak />'; }
            $cab = '<div class="sec">' . e($t0) . '</div>'; $i = 1;
        }
        $para = []; $tab = []; $pt = [];
        $solta = function () use (&$para, &$h, &$cab) {
            foreach ($para as $p) {
                if (preg_match('/^(\d{1,2}\.\d{1,2})\s+(.+)$/su', $p, $y)) {   // o título da cláusula vai junto do 1º item, para não ficar sozinho no fim da página
                    $h .= '<table class="it"' . ($cab !== '' ? ' style="page-break-inside:avoid"' : '') . '>' . ($cab !== '' ? '<tr><td colspan="2" style="padding-top:4.5mm">' . $cab . '</td></tr>' : '') . '<tr><td class="no">' . e($y[1]) . '</td><td>' . e($y[2]) . '</td></tr></table>'; $cab = '';
                    continue;
                }
                $h .= $cab; $cab = '';
                if (preg_match('/^([A-ZÇÃÕÉÊÍÓÚÂÔ][A-ZÇÃÕÉÊÍÓÚÂÔ()\/ ]{5,}):\s*(.*)$/u', $p, $y)) { $h .= '<div class="rot">' . e($y[1]) . '</div>' . ($y[2] !== '' ? '<p class="p">' . e($y[2]) . '</p>' : ''); }
                else { $h .= '<p class="p">' . e($p) . '</p>'; }
            }
            $para = [];
        };
        $fecha = function () use (&$tab, &$h, &$cab) { if ($tab) { $h .= $cab . self::contratoTabela($tab); $cab = ''; $tab = []; } };
        $partesH = function () use (&$pt, &$h, &$cab) { if ($pt) { $h .= $cab; $cab = ''; } foreach ($pt as $p) { $h .= self::contratoParte($p); } $pt = []; };
        for (; $i < count($ls); $i++) {
            $l = rtrim($ls[$i]);
            if (preg_match('/^\s{2,}\S/', $l)) { $solta(); $partesH(); $tab[] = $l; }
            elseif (preg_match('/^-\s+\S/', $l)) { $solta(); $fecha(); $pt[] = trim(substr(ltrim($l), 1)); }
            else { $fecha(); $partesH(); $para[] = trim($l); }
        }
        $solta(); $fecha(); $partesH();
        return $h . $cab . $fim;
    }

    /** Parte compradora: "Nome (papel), CPF ..., e-mail ..., telefone ..." em cartão. */
    private static function contratoParte(string $p): string
    {
        $nome = $p; $papel = ''; $resto = '';
        if (preg_match('/^(.+?)\s*\(([^)]+)\)\s*,?\s*(.*)$/u', $p, $x)) { $nome = $x[1]; $papel = $x[2]; $resto = $x[3]; }
        return '<div class="parte"><div class="nm">' . e($nome) . ($papel !== '' ? ' &nbsp;<span class="pp">' . e($papel) . '</span>' : '') . '</div>' . ($resto !== '' ? '<div class="dd">' . e(str_replace(', ', '   ·   ', $resto)) . '</div>' : '') . '</div>';
    }

    /** Linhas recuadas do texto (quadro-resumo, resumo do pagamento, cronograma) viram tabelas. */
    private static function contratoTabela(array $tab): string
    {
        $t0 = trim($tab[0]);
        if (preg_match('/^Parcela\s+Qtd\b/u', $t0)) {   // resumo do pagamento
            $o = '<table class="f"><tr><th>Parcela</th><th style="text-align:center">Qtd</th><th style="text-align:right">1ª parcela</th><th style="text-align:right">Total</th><th>Vencimentos / correção</th></tr>'; $z = false; $soma = 0.0;
            foreach (array_slice($tab, 1) as $l) {
                if (preg_match('/^\s*(.+?)\s+(\d+)\s+(R\$\s[\d.,]+)\s+(R\$\s[\d.,]+)\s+(.+)$/u', $l, $x)) {
                    $soma += (float) str_replace(['.', ','], ['', '.'], substr($x[4], 3));
                    $o .= '<tr' . ($z ? ' class="z"' : '') . '><td>' . e($x[1]) . '</td><td class="c">' . e($x[2]) . '</td><td class="r">' . e($x[3]) . '</td><td class="r">' . e($x[4]) . '</td><td>' . e(trim($x[5])) . '</td></tr>';
                } else { $o .= '<tr' . ($z ? ' class="z"' : '') . '><td colspan="5">' . e(trim($l)) . '</td></tr>'; }
                $z = !$z;
            }
            return $o . '<tr class="tot"><td colspan="3">Total do preço</td><td class="r">R$ ' . number_format($soma, 2, ',', '.') . '</td><td></td></tr></table>';
        }
        if (preg_match('/^\d+\)\s/u', $t0)) {   // Anexo I: uma parcela por linha
            $o = '<table class="f"><tr><th style="width:10mm;text-align:center">Nº</th><th>Parcela</th><th style="text-align:center">Vencimento</th><th style="text-align:right">Valor</th><th>Correção</th></tr>'; $z = false; $soma = 0.0;
            foreach ($tab as $l) {
                if (preg_match('/^\s*(\d+)\)\s+(.+?)\s+(\d{2}\/\d{2}\/\d{4}|a definir)\s+(R\$\s[\d.,]+)(?:\s+\[(.+)\])?\s*$/u', $l, $x)) {
                    $soma += (float) str_replace(['.', ','], ['', '.'], substr($x[4], 3));
                    $o .= '<tr' . ($z ? ' class="z"' : '') . '><td class="c">' . e($x[1]) . '</td><td>' . e($x[2]) . '</td><td class="c">' . e($x[3]) . '</td><td class="r">' . e($x[4]) . '</td><td>' . e($x[5] ?? '') . '</td></tr>';
                } else { $o .= '<tr' . ($z ? ' class="z"' : '') . '><td colspan="5">' . e(trim($l)) . '</td></tr>'; }
                $z = !$z;
            }
            return $o . '<tr class="tot"><td colspan="3">Total</td><td class="r">R$ ' . number_format($soma, 2, ',', '.') . '</td><td></td></tr></table>';
        }
        $o = '<table class="q">'; $z = false;   // quadro-resumo: rótulo e valor
        foreach ($tab as $l) {
            $p = preg_split('/\s{2,}/u', trim($l), 2);
            $o .= count($p) === 2 ? '<tr' . ($z ? ' class="z"' : '') . '><td class="k">' . e($p[0]) . '</td><td class="v">' . e($p[1]) . '</td></tr>' : '<tr><td colspan="2" class="v">' . e(trim($l)) . '</td></tr>';
            $z = !$z;
        }
        return $o . '</table>';
    }

    /** Linhas de assinatura: o rótulo e os nomes vêm do texto; "Nome:", "CPF:" viram linha para preencher à mão. */
    private static function contratoAssinaturas(array $ls, array $partes): string
    {
        $linha = preg_split('/\s{2,}/', trim($ls[0])); $rot = isset($ls[1]) ? preg_split('/\s{2,}/', trim($ls[1])) : [];
        $extra = array_slice($ls, 2); $n = count($linha); $w = (int) floor((100 - 6 * ($n - 1)) / $n);
        $tds = [];
        for ($i = 0; $i < $n; $i++) {
            $papel = $rot[$i] ?? ''; $sub = '';
            if ($extra) {
                foreach ($extra as $l) {
                    $p = preg_split('/\s{2,}/', trim($l)); $t = $p[$i] ?? '';
                    if ($t === '') { continue; }
                    $sub .= preg_match('/:$/', $t) ? '<table width="100%" style="margin-top:5mm"><tr><td style="font-size:8pt;color:#334155;text-align:left;border-bottom:0.5pt solid #7a8898">' . e($t) . '</td></tr></table>' : '<div style="font-size:8.3pt;color:#334155;margin-top:0.8mm">' . e($t) . '</div>';
                }
            } else {
                foreach ($partes as $q) {
                    if (mb_strtoupper($q['papel']) === mb_strtoupper(trim($papel))) {
                        $st = 'font-size:8.3pt;color:#334155;margin-top:0.8mm'; $sub = '<div style="' . $st . '">' . e($q['nome']) . '</div>' . ($q['doc'] !== '' ? '<div style="' . $st . '">' . e($q['doc']) . '</div>' : '') . ($q['rep'] !== '' ? '<div style="' . $st . '">' . e($q['rep']) . '</div>' : '');
                    }
                }
            }
            $tds[] = '<td width="' . $w . '%" style="text-align:center;border-top:0.8pt solid #1b2a3d;padding-top:1.5mm;vertical-align:top"><div style="font-size:8.5pt;font-weight:bold;color:#1b2a3d">' . e($papel) . '</div>' . $sub . '</td>';
        }
        return '<table width="100%" style="margin-top:15mm;page-break-inside:avoid"><tr>' . implode('<td width="6%"></td>', $tds) . '</tr></table>';
    }

    /** DANFE de conferência montado do XML da NF-e. */
    public static function danfeXml($x)
    {
        $html = view('suprimentos.danfe', ['x' => $x])->render();
        $ide = $x->NFe->infNFe->ide;
        $prot = $x->protNFe->infProt ?? null;
        $marca = trim((string) $ide->tpAmb) === '2' ? 'SEM VALOR FISCAL' : (in_array(trim((string) ($prot->cStat ?? '')), ['100', '150'], true) ? '' : 'NÃO AUTORIZADA');
        $m = self::mpdf(['margin_left' => 7, 'margin_right' => 7, 'margin_top' => 7, 'margin_bottom' => 12]);
        $m->SetTitle('DANFE ' . trim((string) $ide->nNF));
        if ($marca !== '') { $m->SetWatermarkText($marca, 0.12); $m->showWatermarkText = true; }
        $m->SetFooter('Conferência gerada do XML — não substitui o DANFE oficial||Página {PAGENO}/{nbpg}');
        $m->WriteHTML($html);
        return self::resposta($m, 'danfe-' . preg_replace('/\D+/', '', (string) $ide->nNF) . '.pdf');
    }
}
