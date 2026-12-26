<?php

namespace App\Support;

/**
 * Limpa HTML vindo de editor rico (CKEditor) antes de gravar ou imprimir: só ficam tags de texto, listas e tabelas,
 * atributos e estilos de formatação. Script, eventos (on*), links, imagens, formulários e iframes são removidos.
 */
class HtmlSeguro
{
    private const TAGS = ['h1', 'h2', 'h3', 'h4', 'p', 'br', 'hr', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'span', 'div', 'blockquote',
        'ul', 'ol', 'li', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'col', 'colgroup'];
    private const DESCARTA = ['script', 'style', 'iframe', 'object', 'embed', 'head', 'title', 'meta', 'link', 'svg', 'math', 'form', 'input', 'button',
        'textarea', 'select', 'option', 'img', 'video', 'audio', 'canvas', 'noscript', 'template', 'frame', 'frameset', 'applet', 'base'];
    private const ATRIBUTOS = ['colspan', 'rowspan', 'class', 'style', 'start', 'type', 'width', 'border', 'cellpadding', 'cellspacing', 'align', 'valign'];
    private const CSS = ['text-align', 'width', 'height', 'background-color', 'color', 'margin-left', 'padding-left', 'vertical-align', 'font-size',
        'font-weight', 'font-style', 'text-decoration', 'border-collapse', 'page-break-after', 'page-break-before', 'list-style-type', 'text-indent', 'line-height'];

    public static function limpar(string $html): string
    {
        $html = trim(str_replace(["\r\n", "\r"], "\n", $html));
        if ($html === '') { return ''; }
        $d = new \DOMDocument('1.0', 'UTF-8');
        $antes = libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="UTF-8"><html><body><div id="raiz-html-seguro">' . $html . '</div></body></html>', LIBXML_NONET);
        libxml_clear_errors(); libxml_use_internal_errors($antes);
        $raiz = null;
        foreach ($d->getElementsByTagName('div') as $x) { if ($x->getAttribute('id') === 'raiz-html-seguro') { $raiz = $x; break; } }
        if (!$raiz) { return ''; }
        $raiz->removeAttribute('id');
        self::filhos($raiz);
        $o = '';
        foreach ($raiz->childNodes as $n) { $o .= $d->saveHTML($n); }
        return trim($o);
    }

    private static function filhos(\DOMNode $no): void
    {
        foreach (iterator_to_array($no->childNodes) as $f) {
            if ($f instanceof \DOMComment || $f instanceof \DOMProcessingInstruction || $f instanceof \DOMCdataSection) { $no->removeChild($f); continue; }
            if (!($f instanceof \DOMElement)) { continue; }
            $tag = strtolower($f->nodeName);
            if (in_array($tag, self::DESCARTA, true)) { $no->removeChild($f); continue; }
            if (!in_array($tag, self::TAGS, true)) {   // tag desconhecida: fica só o conteúdo
                self::filhos($f);
                while ($f->firstChild) { $no->insertBefore($f->firstChild, $f); }
                $no->removeChild($f);
                continue;
            }
            foreach (iterator_to_array($f->attributes) as $a) {
                $n = strtolower($a->nodeName);
                if (!in_array($n, self::ATRIBUTOS, true)) { $f->removeAttribute($a->nodeName); continue; }
                if ($n === 'style') {
                    $s = self::estilo($a->nodeValue);
                    if ($s === '') { $f->removeAttribute('style'); } else { $f->setAttribute('style', $s); }
                } elseif ($n === 'class') {
                    $c = implode(' ', array_filter(preg_split('/\s+/', (string) $a->nodeValue), function ($x) { return (bool) preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,30}$/', $x); }));
                    if ($c === '') { $f->removeAttribute('class'); } else { $f->setAttribute('class', $c); }
                } elseif (!preg_match('/^[A-Za-z0-9%#.\- ]{0,20}$/', (string) $a->nodeValue)) {
                    $f->removeAttribute($a->nodeName);
                }
            }
            self::filhos($f);
        }
    }

    private static function estilo(?string $s): string
    {
        $ok = [];
        foreach (explode(';', (string) $s) as $par) {
            $p = explode(':', $par, 2);
            if (count($p) !== 2) { continue; }
            $k = strtolower(trim($p[0])); $v = trim($p[1]);
            if (!in_array($k, self::CSS, true) || $v === '' || preg_match('/url\s*\(|expression|javascript|[<>"\\\\]|@import/i', $v)) { continue; }
            $ok[] = $k . ':' . $v;
        }
        return implode(';', $ok);
    }
}
