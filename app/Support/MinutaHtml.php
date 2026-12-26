<?php

namespace App\Support;

/**
 * Minutas em HTML (editor rico): converte o formato antigo em texto puro, preenche os campos {{nome}} e prepara o HTML para o mPDF.
 *
 * Convenções do HTML (o editor oferece todas):
 *   h1 = título do contrato (capa); p.subtitulo logo depois = linha de baixo da capa
 *   h2 = seção (faixa escura; "ANEXO" começa em página nova)   h3 = cláusula
 *   table.q = quadro rótulo/valor   table.f = tabela de valores   table.assinaturas = linhas de assinatura
 *   div.destaque / p.destaque = trecho em destaque (prazo de tolerância, resolução)
 * Campo sozinho num parágrafo (ex.: <p>{{fluxo_resumo}}</p>) é trocado pelo bloco pronto (tabela, lista), quando existir.
 */
class MinutaHtml
{
    public static function ehHtml(?string $t): bool
    {
        return (bool) preg_match('/^\s*<(h[1-6]|p|div|table|ul|ol|blockquote)[\s>]/i', (string) $t);
    }

    /** Texto só com o conteúdo (para contar caracteres e comparar). */
    public static function textoPuro(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</li>', '</td>', '</h'], ["\n<br", "</p>\n", "</li>\n", "</td> ", "\n</h"], $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** Garante HTML: texto antigo é convertido; HTML é limpo. */
    public static function normalizar(string $t): string
    {
        return HtmlSeguro::limpar(self::ehHtml($t) ? $t : self::deTexto($t));
    }

    // ------------------------------------------------------------------ texto puro (formato antigo) -> HTML

    public static function deTexto(string $texto): string
    {
        $linhas = explode("\n", str_replace(["\r\n", "\r"], "\n", trim($texto)));
        if ($linhas === [''] ) { return ''; }
        $h = '<h1>' . e(trim((string) array_shift($linhas))) . '</h1>';
        if ($linhas && preg_match('/^(minuta|versão)/iu', trim($linhas[0]))) { $h .= '<p class="subtitulo">' . e(trim((string) array_shift($linhas))) . '</p>'; }
        foreach (preg_split('/\n\s*\n/', trim(implode("\n", $linhas))) as $b) {
            if (trim($b) !== '') { $h .= self::bloco($b); }
        }
        return $h;
    }

    private static function bloco(string $b): string
    {
        $ls = explode("\n", rtrim($b));
        if (preg_match('/^_{8,}/', trim($ls[0]))) { return self::assinaturas($ls); }
        if (count($ls) === 1 && preg_match('/^(\d{1,2} de \p{L}+ de \d{4}\.?|\{\{\s*data_extenso\s*\}\})$/u', trim($ls[0]))) { return '<p style="text-align:right">' . e(trim($ls[0])) . '</p>'; }
        $h = ''; $i = 0; $fim = '';
        $t0 = trim($ls[0]);
        if (preg_match('/^CL[ÁA]USULA\b/u', $t0)) {
            $h .= '<h3>' . e($t0) . '</h3>'; $i = 1;
            if (preg_match('/TOLER[ÂA]NCIA|RESOLU[ÇC][ÃA]O/u', $t0)) { $h .= '<div class="destaque">'; $fim = '</div>'; }
        } elseif (preg_match('/^(SE[ÇC][ÃA]O|CAP[ÍI]TULO)\b/u', $t0)) {
            $h .= '<h2>' . e($t0) . '</h2>'; $i = 1;
        }
        $tab = []; $lista = [];
        $fechaTab = function () use (&$tab, &$h) { if ($tab) { $h .= self::tabela($tab); $tab = []; } };
        $fechaLista = function () use (&$lista, &$h) { if ($lista) { $h .= '<ul>' . implode('', array_map(function ($x) { return '<li>' . e($x) . '</li>'; }, $lista)) . '</ul>'; $lista = []; } };
        for ($n = count($ls); $i < $n; $i++) {
            $l = rtrim($ls[$i]);
            if (trim($l) === '') { continue; }
            if (preg_match('/^\s{2,}\S/', $l)) { $fechaLista(); $tab[] = $l; }
            elseif (preg_match('/^-\s+\S/', $l)) { $fechaTab(); $lista[] = trim(substr(ltrim($l), 1)); }
            else { $fechaTab(); $fechaLista(); $h .= self::paragrafo(trim($l)); }
        }
        $fechaTab(); $fechaLista();
        return $h . $fim;
    }

    private static function paragrafo(string $p): string
    {
        if (preg_match('/^(\d{1,2}(?:\.\d{1,2}){1,3})\s+(.+)$/su', $p, $y)) { return '<p><strong>' . e($y[1]) . '</strong> ' . e($y[2]) . '</p>'; }
        if (preg_match('/^([A-ZÇÃÕÉÊÍÓÚÂÔ][A-ZÇÃÕÉÊÍÓÚÂÔ()\/ ]{5,}):\s*(.*)$/u', $p, $y)) { return '<p><strong>' . e($y[1]) . ':</strong>' . ($y[2] !== '' ? ' ' . e($y[2]) : '') . '</p>'; }
        return '<p>' . e($p) . '</p>';
    }

    /** Linhas recuadas viram tabela: com duas colunas, quadro rótulo/valor; senão, tabela simples. */
    private static function tabela(array $tab): string
    {
        $linhas = array_map(function ($l) { return preg_split('/\s{2,}/u', trim($l)); }, $tab);
        $cols = max(array_map('count', $linhas));
        if ($cols === 1) { return implode('', array_map(function ($l) { return '<p>' . e($l[0]) . '</p>'; }, $linhas)); }
        $o = '<table class="' . ($cols === 2 ? 'q' : 'f') . '"><tbody>';
        foreach ($linhas as $l) {
            $o .= '<tr>';
            foreach ($l as $k => $c) { $o .= ($k === count($l) - 1 && count($l) < $cols) ? '<td colspan="' . ($cols - $k) . '">' . e($c) . '</td>' : '<td>' . e($c) . '</td>'; }
            $o .= '</tr>';
        }
        return $o . '</tbody></table>';
    }

    private static function assinaturas(array $ls): string
    {
        $n = count(preg_split('/\s{2,}/', trim($ls[0])));
        $cel = array_fill(0, $n, '');
        foreach (array_slice($ls, 1) as $k => $l) {
            foreach (preg_split('/\s{2,}/', trim($l)) as $i => $t) {
                if ($i >= $n || $t === '') { continue; }
                $cel[$i] .= $k === 0 ? '<p><strong>' . e($t) . '</strong></p>' : '<p>' . e($t) . (preg_match('/:$/', $t) ? ' ______________________' : '') . '</p>';
            }
        }
        return '<table class="assinaturas"><tbody><tr>' . implode('', array_map(function ($c) { return '<td>' . ($c ?: '<p>&nbsp;</p>') . '</td>'; }, $cel)) . '</tr></tbody></table>';
    }

    // ------------------------------------------------------------------ campos

    /**
     * Troca {{campo}}: $v tem os valores em texto (escapados aqui); $blocos tem HTML pronto para campo sozinho num parágrafo.
     */
    public static function renderizar(string $html, array $v, array $blocos = []): string
    {
        $html = preg_replace_callback('#<p\b[^>]*>\s*(?:<(?:strong|b|em|i|u|span)\b[^>]*>\s*)*\{\{\s*([A-Za-z0-9_]+)\s*\}\}\s*(?:</(?:strong|b|em|i|u|span)>\s*)*</p>#u', function ($m) use ($blocos) {
            $k = strtolower($m[1]);
            return array_key_exists($k, $blocos) ? (string) $blocos[$k] : $m[0];
        }, $html);
        $html = preg_replace_callback('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', function ($m) use ($v) {
            $k = strtolower($m[1]);
            return array_key_exists($k, $v) ? nl2br(e(trim((string) $v[$k])), false) : $m[0];
        }, $html);
        return preg_replace('#<p\b[^>]*>(?:\s|&nbsp;|\xC2\xA0)*</p>#u', '', $html);
    }

    // ------------------------------------------------------------------ PDF

    /** Separa o título (h1) e o subtítulo da capa do restante do corpo. */
    public static function capa(string $html): array
    {
        $t = ''; $s = '';
        if (preg_match('#^\s*<h1\b[^>]*>(.*?)</h1>#su', $html, $x)) { $t = $x[1]; $html = substr($html, strlen($x[0])); }
        if ($t !== '' && preg_match('#^\s*<p\b[^>]*class="[^"]*\bsubtitulo\b[^"]*"[^>]*>(.*?)</p>#su', $html, $x)) { $s = $x[1]; $html = substr($html, strlen($x[0])); }
        return [$t, $s, $html];
    }

    /** Ajustes para o mPDF: quebra de página do editor, Anexo em página nova e etiqueta nas caixas de destaque. */
    public static function paraPdf(string $html): string
    {
        $html = preg_replace('#<div\b[^>]*page-break-after\s*:\s*always[^>]*>.*?</div>#siu', '<pagebreak />', $html);
        $html = preg_replace('#(<h2\b[^>]*>(?:(?!</h2>).)*ANEXO)#siu', '<pagebreak />$1', $html);
        $html = preg_replace('#(<div\b[^>]*class="[^"]*\bdestaque\b[^"]*"[^>]*>)#iu', '$1<div class="tag">CLÁUSULA EM DESTAQUE — LEIA COM ATENÇÃO</div>', $html);
        // seção: o mPDF desenha um fundo vazio no pé da página com h2 + page-break-after; como div (igual ao formato antigo) não
        $html = preg_replace_callback('#<h2\b([^>]*)>(.*?)</h2>#siu', function ($m) { return '<div class="sec"' . preg_replace('/\sclass="[^"]*"/i', '', $m[1]) . '>' . $m[2] . '</div>'; }, $html);
        // quadro rótulo/valor: o mPDF não entende :first-child, então a 1ª célula de cada linha ganha a classe k
        $html = preg_replace_callback('#<table\b[^>]*class="[^"]*\bq\b[^"]*"[^>]*>.*?</table>#siu', function ($m) { return preg_replace('#(<tr\b[^>]*>\s*)<td\b(?![^>]*class=)#iu', '$1<td class="k"', $m[0]); }, $html);
        return $html;
    }
}
