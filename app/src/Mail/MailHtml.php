<?php
declare(strict_types=1);

namespace Xperion\Mail;

/**
 * A formázható levelek (sablon és kész levél) HTML-je: tisztítás, levélbe illő stílusok, sima szöveges változat.
 *
 * Engedett elemek: bekezdés, sortörés, félkövér, dőlt, aláhúzott, felsorolás (pont és szám), link (http, https, mailto),
 * elválasztóvonal. Minden más elem kimarad (a szövege megmarad); attribútum csak a link címe lehet.
 * A szerkesztő (contenteditable) által létrehozott <div> bekezdés lesz, a <b>/<i> <strong>/<em>.
 */
final class MailHtml
{
    private const KEEP = ['p' => 'p', 'br' => 'br', 'strong' => 'strong', 'b' => 'strong', 'em' => 'em', 'i' => 'em', 'u' => 'u',
        'ul' => 'ul', 'ol' => 'ol', 'li' => 'li', 'a' => 'a', 'hr' => 'hr', 'div' => 'p', 'h1' => 'p', 'h2' => 'p', 'h3' => 'p', 'h4' => 'p', 'blockquote' => 'p'];
    private const DROP = ['script', 'style', 'head', 'title', 'meta', 'link', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'img', 'video', 'audio', 'form', 'input', 'button', 'select', 'textarea'];
    private const BLOCK = ['p', 'ul', 'ol', 'hr', 'li'];

    /** Tisztítás: csak az engedett elemek és a biztonságos linkek maradnak. */
    public static function sanitize(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body><div id="__root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('__root');
        if ($root === null) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }
        $out = self::children($root);
        // üres bekezdések és felesleges szóközök
        $out = preg_replace('~<p>(\s|&nbsp;|<br>)*</p>~u', '', $out) ?? $out;
        $out = preg_replace('~(<br>\s*)+</p>~u', '</p>', $out) ?? $out;
        return trim($out);
    }

    private static function children(\DOMNode $node): string
    {
        $s = '';
        foreach ($node->childNodes as $c) {
            $s .= self::node($c);
        }
        return $s;
    }

    private static function node(\DOMNode $n): string
    {
        if ($n instanceof \DOMText) {
            return htmlspecialchars($n->nodeValue ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        if (!$n instanceof \DOMElement) {
            return '';
        }
        $tag = strtolower($n->tagName);
        if (in_array($tag, self::DROP, true)) {
            return '';
        }
        $inner = self::children($n);
        $t = self::KEEP[$tag] ?? null;
        if ($t === null) {
            return $inner; // ismeretlen elem (pl. span, font): csak a tartalma marad
        }
        if ($t === 'br' || $t === 'hr') {
            return '<' . $t . '>';
        }
        if ($t === 'a') {
            $href = trim($n->getAttribute('href'));
            if (!preg_match('~^(https?://|mailto:)~i', $href)) {
                return $inner;
            }
            return '<a href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . ($inner !== '' ? $inner : htmlspecialchars($href, ENT_QUOTES, 'UTF-8')) . '</a>';
        }
        if ($t === 'p' && preg_match('~<(p|ul|ol|hr)\b~', $inner)) {
            return $inner; // bekezdésben nem lehet blokk: a belső blokkok maradnak
        }
        return '<' . $t . '>' . $inner . '</' . $t . '>';
    }

    /** A levélbe kerülő teljes HTML: a tisztított tartalom levelezőprogramokba illő, beágyazott stílusokkal. */
    public static function email(string $clean): string
    {
        $map = [
            '<p>' => '<p style="margin:0 0 12px 0">',
            '<ul>' => '<ul style="margin:0 0 12px 0;padding-left:20px">',
            '<ol>' => '<ol style="margin:0 0 12px 0;padding-left:20px">',
            '<li>' => '<li style="margin:0 0 6px 0">',
            '<hr>' => '<hr style="border:0;border-top:1px solid #d1d5db;margin:18px 0">',
            '<a href=' => '<a style="color:#1d4ed8" href=',
        ];
        return '<!doctype html><html lang="hu"><head><meta charset="utf-8"></head><body style="margin:0;padding:24px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#1f2937;background:#ffffff">'
            . '<div style="max-width:640px">' . strtr($clean, $map) . '</div></body></html>';
    }

    /** Sima szöveges változat (régi levelezőknek, értesítésekhez). */
    public static function toText(string $clean): string
    {
        $s = preg_replace_callback('~<a href="([^"]*)">(.*?)</a>~s', static function ($m) {
            $url = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
            $txt = trim(html_entity_decode(strip_tags($m[2]), ENT_QUOTES, 'UTF-8'));
            return $txt === '' || $txt === $url ? $url : $txt . ' (' . $url . ')';
        }, $clean) ?? $clean;
        $s = str_replace(['<br>', '<hr>', '<li>', '</li>', '</p>', '<ul>', '</ul>', '<ol>', '</ol>'], ["\n", "\n──────────\n", '- ', "\n", "\n\n", "\n", "\n", "\n", "\n"], $s);
        $s = html_entity_decode(strip_tags($s), ENT_QUOTES, 'UTF-8');
        $s = preg_replace("/[ \t]+\n/", "\n", $s) ?? $s;
        $s = preg_replace("/\n{3,}/", "\n\n", $s) ?? $s;
        return trim($s);
    }

    /** Régi, sima szöveges levél (0.22-ig) formázott alakja: bekezdések, felsorolás, kattintható link. */
    public static function fromText(string $text): string
    {
        $full = TextToHtml::convert($text);
        $a = strpos($full, '<div style="max-width:640px">');
        $b = strrpos($full, '</div></body>');
        return self::sanitize($a === false || $b === false ? $full : substr($full, $a + 29, $b - $a - 29));
    }
}
