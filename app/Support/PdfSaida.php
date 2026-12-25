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

    /**
     * Contrato / termo de aditivo (texto da minuta) em papel timbrado: logo e dados da empresa no cabeçalho, título centralizado,
     * cláusulas em destaque, texto justificado, quadros do cronograma e linhas de assinatura. O texto gravado não muda; só a apresentação.
     */
    public static function contrato(string $texto, string $titulo, string $arquivo, bool $previa = false, array $partes = [])
    {
        $em = null; try { $em = \App\Models\empresa::first(); } catch (\Throwable $x) { }
        $fmtCnpj = function ($v) { $d = preg_replace('/\D+/', '', (string) $v); return strlen($d) === 14 ? preg_replace('/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})$/', '$1.$2.$3/$4-$5', $d) : (string) $v; };
        $linhasEmp = []; if ($em) {
            $linhasEmp[] = '<b>' . e($em->razao) . '</b>'; if ($em->cnpj) { $linhasEmp[] = 'CNPJ ' . e($fmtCnpj($em->cnpj)); }
            $end = trim(implode(', ', array_filter([trim((string) $em->endereco) . ($em->numero ? ', ' . $em->numero : ''), trim((string) $em->bairro), trim((string) $em->cidade) . ($em->uf ? '/' . $em->uf : '')])), ', '); if ($end !== '') { $linhasEmp[] = e($end); }
            $c = array_filter([$em->telefone, $em->email]); if ($c) { $linhasEmp[] = e(implode('  ·  ', $c)); }
        }
        $logo = self::logoDocumento();
        $cab = '<table width="100%" style="border-bottom:1.2pt solid #0f2a4d;padding-bottom:3mm"><tr><td width="38%" style="vertical-align:middle"><img src="' . $logo . '" style="height:13mm"></td>'
            . '<td width="62%" style="text-align:right;font-size:7.5pt;color:#5b6b7e;line-height:1.35;vertical-align:middle">' . implode('<br>', $linhasEmp) . '</td></tr></table>';

        $linhas = preg_split('/\n/', str_replace(["\r\n", "\r"], "\n", trim($texto)));
        $tituloDoc = array_shift($linhas); $sub = ''; if ($linhas && preg_match('/^(minuta|versão)/i', trim($linhas[0]))) { $sub = array_shift($linhas); }
        $blocos = preg_split('/\n{2,}/', trim(implode("\n", $linhas)));
        $h = '<div style="text-align:center;margin:6mm 0 5mm"><div style="font-size:15pt;font-weight:bold;color:#0f2a4d;letter-spacing:.3pt">' . e($tituloDoc) . '</div>' . ($sub !== '' ? '<div style="font-size:8.5pt;color:#7a8898;margin-top:1mm">' . e($sub) . '</div>' : '') . '</div>';
        $mono = function (array $ls) { return '<div style="font-family:dejavusansmono;font-size:7.4pt;line-height:1.45;background:#f3f6fb;border-left:2.2pt solid #0f2a4d;padding:2.5mm 3.5mm;margin:1.5mm 0 2.5mm;color:#1b2a3d">' . implode('<br>', array_map(function ($l) { return str_replace(' ', '&nbsp;', e($l)); }, $ls)) . '</div>'; };
        foreach ($blocos as $b) {
            $ls = explode("\n", $b);
            if (preg_match('/^_{8,}/', trim($ls[0]))) {   // assinaturas
                $linha = preg_split('/\s{2,}/', trim($ls[0])); $rot = isset($ls[1]) ? preg_split('/\s{2,}/', trim($ls[1])) : [];
                $extra = array_slice($ls, 2);   // linhas a mais escritas no modelo (nomes etc.) ficam sob o rótulo
                $h .= '<table width="100%" style="margin-top:16mm"><tr>' . implode('', array_map(function ($i) use ($rot, $partes, $extra) {
                    $papel = $rot[$i] ?? ''; $sub = '';
                    if ($extra) { $col = array_map(function ($l) use ($i) { $p = preg_split('/\s{2,}/', trim($l)); return $p[$i] ?? ''; }, $extra); foreach ($col as $t) { if ($t !== '') { $sub .= '<div style="font-size:8pt;color:#334155;margin-top:0.6mm">' . e($t) . '</div>'; } } }
                    else { foreach ($partes as $p) { if (mb_strtoupper($p['papel']) === mb_strtoupper(trim($papel))) { $sub = '<div style="font-size:8.5pt;color:#1b2a3d;margin-top:0.8mm">' . e($p['nome']) . '</div>' . ($p['doc'] !== '' ? '<div style="font-size:7.5pt;color:#5b6b7e;margin-top:0.4mm">' . e($p['doc']) . '</div>' : '') . ($p['rep'] !== '' ? '<div style="font-size:7.5pt;color:#5b6b7e;margin-top:0.4mm">' . e($p['rep']) . '</div>' : ''); } } }
                    return '<td width="46%" style="text-align:center;border-top:0.8pt solid #1b2a3d;padding-top:1.5mm;vertical-align:top"><div style="font-size:8.5pt;font-weight:bold;color:#1b2a3d">' . e($papel) . '</div>' . $sub . '</td><td width="8%"></td>';
                }, array_keys($linha))) . '</tr></table>';
                continue;
            }
            if (count($ls) === 1 && preg_match('/^\d{1,2} de \p{L}+ de \d{4}\.?$/u', trim($ls[0]))) { $h .= '<p style="text-align:right;margin:6mm 0 0;font-size:9.5pt;color:#1b2a3d">' . e(trim($ls[0])) . '</p>'; continue; }
            $i = 0;
            if (preg_match('/^\s*(CLÁUSULA|CAPÍTULO|SEÇÃO)\b/u', $ls[0])) { $h .= '<div style="font-size:10pt;font-weight:bold;color:#0f2a4d;margin:4.5mm 0 1.2mm;border-bottom:0.5pt solid #c9d4e2;padding-bottom:0.8mm">' . e(trim($ls[0])) . '</div>'; $i = 1; }
            $para = []; $tab = [];
            $solta = function () use (&$para, &$h) { if ($para) { $h .= '<p style="text-align:justify;font-size:9.5pt;line-height:1.55;margin:0 0 2mm;color:#1b2a3d">' . implode('<br>', array_map('e', $para)) . '</p>'; $para = []; } };
            $fecha = function () use (&$tab, &$h, $mono) { if ($tab) { $h .= $mono($tab); $tab = []; } };
            for (; $i < count($ls); $i++) {
                $l = rtrim($ls[$i]);
                if (preg_match('/^\s{2,}\S/', $l)) { $solta(); $tab[] = $l; } else { $fecha(); $para[] = trim($l); }
            }
            $solta(); $fecha();
        }
        $m = self::mpdf(['margin_left' => 20, 'margin_right' => 18, 'margin_top' => 34, 'margin_bottom' => 18, 'margin_header' => 9, 'margin_footer' => 8, 'default_font' => 'dejavusans']);
        $m->SetTitle($titulo);
        $m->SetHTMLHeader($cab);
        $m->SetFooter('<span style="color:#7a8898;font-size:7.5pt">' . e($titulo) . '</span>||<span style="color:#7a8898;font-size:7.5pt">Página {PAGENO} de {nbpg}</span>');
        if ($previa) { $m->SetWatermarkText('PRÉVIA', 0.07); $m->showWatermarkText = true; }
        $m->WriteHTML('<style>body{font-family:dejavusans;}</style>' . $h);
        return self::resposta($m, $arquivo);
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
