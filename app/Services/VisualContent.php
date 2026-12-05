<?php
declare(strict_types=1);

namespace Tylio\Services;

use DOMDocument;
use DOMElement;
use DOMNode;

final class VisualContent
{
    public const SCOPE = '#pz';
    private const MAX_DEPTH = 64;
    private const TAGS = [
        'section', 'div', 'span', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'a', 'img', 'figure', 'figcaption',
        'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'u', 's', 'br', 'hr', 'blockquote', 'code', 'pre', 'small',
        'sup', 'sub', 'mark', 'header', 'footer', 'article', 'aside', 'nav', 'main', 'iframe',
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'caption', 'dl', 'dt', 'dd', 'iconify-icon',
    ];
    private const ICON = '/^(lucide|simple-icons):[a-z0-9]+(-[a-z0-9]+)*$/';
    private const VOID = ['img', 'br', 'hr'];
    private const DROP = ['script', 'style', 'object', 'embed', 'template', 'noscript', 'svg', 'math', 'form', 'input', 'textarea', 'select', 'button', 'link', 'meta', 'base', 'head', 'title', 'frame', 'frameset', 'applet', 'audio', 'video', 'canvas'];
    private const GLOBAL_ATTRS = ['class', 'id', 'title', 'lang', 'dir', 'role', 'style'];
    private const TAG_ATTRS = [
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'loading', 'decoding'],
        'iframe' => ['src', 'title', 'allow', 'allowfullscreen', 'loading'],
        'iconify-icon' => ['icon', 'width', 'height'],
        'td' => ['colspan', 'rowspan'],
        'th' => ['colspan', 'rowspan', 'scope'],
        'ol' => ['start', 'reversed'],
    ];
    private const EMBED_HOSTS = '#^https://(www\.youtube-nocookie\.com/embed/|www\.youtube\.com/embed/|player\.vimeo\.com/video/)[A-Za-z0-9_\-/?=&.]+$#';

    public function __construct(private Renderer $renderer) {}

    public function render(mixed $html, mixed $css): string
    {
        $body = $this->sanitizeHtml(is_string($html) ? $html : '');
        if (trim($body) === '') return '';
        $style = self::scopeCss(is_string($css) ? $css : '');
        return ($style !== '' ? '<style data-pz>' . $style . '</style>' : '') . '<div id="pz" class="pz">' . $body . '</div>';
    }

    public function sanitizeHtml(string $html): string
    {
        if (trim($html) === '' || !extension_loaded('dom')) return '';
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div id="__pz">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('__pz');
        return $root ? $this->children($root, 0) : '';
    }

    private function children(DOMNode $node, int $depth): string
    {
        $out = '';
        foreach ($node->childNodes as $child) $out .= $this->node($child, $depth);
        return $out;
    }

    private function node(DOMNode $node, int $depth): string
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) return $this->e((string)$node->nodeValue);
        if (!$node instanceof DOMElement || $depth > self::MAX_DEPTH) return '';
        $tag = strtolower($node->tagName);
        if (in_array($tag, self::DROP, true)) return '';
        if (!in_array($tag, self::TAGS, true)) return $this->children($node, $depth + 1);
        $attrs = $this->attributes($node, $tag);
        if ($attrs === null) return '';
        if (in_array($tag, self::VOID, true)) return "<$tag$attrs>";
        return "<$tag$attrs>" . (in_array($tag, ['iframe', 'iconify-icon'], true) ? '' : $this->children($node, $depth + 1)) . "</$tag>";
    }

    private function attributes(DOMElement $el, string $tag): ?string
    {
        $allowed = array_merge(self::GLOBAL_ATTRS, self::TAG_ATTRS[$tag] ?? []);
        $out = [];
        $blank = false;
        foreach ($el->attributes ?? [] as $attr) {
            $name = strtolower($attr->name);
            $value = (string)$attr->value;
            if (str_starts_with($name, 'aria-') && preg_match('/^aria-[a-z]+$/', $name)) {
                $out[$name] = $value;
                continue;
            }
            if (!in_array($name, $allowed, true)) continue;
            $clean = match ($name) {
                'class' => trim((string)preg_replace('/[^A-Za-z0-9_\- ]+/', '', $value)),
                'id' => preg_match('/^[A-Za-z][A-Za-z0-9_\-]{0,63}$/', $value) && $value !== 'pz' ? $value : '',
                'href' => $this->renderer->safeUrl($value, ''),
                'src' => $tag === 'iframe' ? (preg_match(self::EMBED_HOSTS, $value) ? $value : '') : $this->renderer->safeUrl($value, ''),
                'style' => self::declarations($value),
                'target' => $value === '_blank' ? '_blank' : '',
                'rel' => '',
                'loading' => in_array($value, ['lazy', 'eager'], true) ? $value : '',
                'decoding' => in_array($value, ['async', 'sync', 'auto'], true) ? $value : '',
                'width', 'height', 'colspan', 'rowspan', 'start' => preg_match('/^\d{1,5}$/', $value) ? $value : '',
                'allowfullscreen', 'reversed' => $name,
                'allow' => (string)preg_replace('/[^a-z\-; ]+/', '', $value),
                'icon' => preg_match(self::ICON, $value) ? $value : '',
                default => $value,
            };
            if ($clean === '') continue;
            if ($name === 'target') $blank = true;
            $out[$name] = $clean;
        }
        if (in_array($tag, ['img', 'iframe'], true) && empty($out['src'])) return null;
        if ($tag === 'iconify-icon' && empty($out['icon'])) return null;
        if ($blank) $out['rel'] = 'noopener noreferrer';
        $s = '';
        foreach ($out as $k => $v) $s .= ' ' . $k . '="' . $this->e($v) . '"';
        return $s;
    }

    private function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function scopeCss(string $css, string $scope = self::SCOPE): string
    {
        $css = (string)preg_replace('#/\*.*?\*/#s', '', $css);
        return self::rules($css, $scope, 0);
    }

    private static function rules(string $css, string $scope, int $depth): string
    {
        if ($depth > 3) return '';
        $out = '';
        $len = strlen($css);
        $i = 0;
        while ($i < $len) {
            $stop = self::scan($css, $i, ['{', ';', '}']);
            $prelude = trim(substr($css, $i, $stop - $i));
            if ($stop >= $len) break;
            if ($css[$stop] !== '{') {
                $i = $stop + 1;
                continue;
            }
            $end = self::matching($css, $stop);
            $inner = substr($css, $stop + 1, $end - $stop - 1);
            $i = $end + 1;
            if ($prelude === '') continue;
            if ($prelude[0] === '@') {
                $out .= self::atRule($prelude, $inner, $scope, $depth);
                continue;
            }
            $selectors = self::selectors($prelude, $scope);
            $decls = self::declarations($inner);
            if ($selectors !== '' && $decls !== '') $out .= $selectors . '{' . $decls . '}';
        }
        return $out;
    }

    private static function atRule(string $prelude, string $inner, string $scope, int $depth): string
    {
        if (!preg_match('/^@(-webkit-)?([a-z]+)\s*(.*)$/is', $prelude, $m)) return '';
        $name = strtolower($m[2]);
        $params = trim($m[3]);
        if (in_array($name, ['media', 'supports', 'container'], true)) {
            if (!preg_match('/^[A-Za-z0-9\s():,.\-<>=\/]*$/', $params) || str_contains($params, '<')) return '';
            $body = self::rules($inner, $scope, $depth + 1);
            return $body === '' ? '' : '@' . $name . ' ' . $params . '{' . $body . '}';
        }
        if ($name === 'keyframes' && preg_match('/^[A-Za-z_][A-Za-z0-9_\-]{0,63}$/', $params)) {
            $frames = '';
            foreach (self::blocks($inner) as [$sel, $body]) {
                $sel = strtolower(trim($sel));
                if (!preg_match('/^(from|to|\d{1,3}(\.\d+)?%)(\s*,\s*(from|to|\d{1,3}(\.\d+)?%))*$/', $sel)) continue;
                $decls = self::declarations($body);
                if ($decls !== '') $frames .= $sel . '{' . $decls . '}';
            }
            return $frames === '' ? '' : '@keyframes ' . $params . '{' . $frames . '}';
        }
        return '';
    }

    /** @return list<array{0:string,1:string}> */
    private static function blocks(string $css): array
    {
        $out = [];
        $len = strlen($css);
        $i = 0;
        while ($i < $len) {
            $open = self::scan($css, $i, ['{']);
            if ($open >= $len) break;
            $end = self::matching($css, $open);
            $out[] = [substr($css, $i, $open - $i), substr($css, $open + 1, $end - $open - 1)];
            $i = $end + 1;
        }
        return $out;
    }

    private static function selectors(string $prelude, string $scope): string
    {
        if (preg_match('/[<>]\s*\/|[{}@;\\\\]/', $prelude) || str_contains($prelude, '<')) return '';
        $out = [];
        foreach (self::split($prelude, ',') as $sel) {
            $sel = trim((string)preg_replace('/\s+/', ' ', $sel));
            if ($sel === '') continue;
            if (preg_match('/^(?:html\s*)?(?:body|html|:root)(?=$|[\s.#:\[>+~])/i', $sel, $m)) {
                $out[] = $scope . substr($sel, strlen($m[0]));
                continue;
            }
            $out[] = $scope . ' ' . $sel;
        }
        return implode(',', $out);
    }

    public static function declarations(string $body): string
    {
        $out = [];
        foreach (self::split($body, ';') as $decl) {
            $pos = strpos($decl, ':');
            if ($pos === false) continue;
            $prop = strtolower(trim(substr($decl, 0, $pos)));
            $value = trim(substr($decl, $pos + 1));
            if ($value === '' || !preg_match('/^-{0,2}[a-z][a-z0-9\-]*$/', $prop)) continue;
            if (preg_match('/expression\s*\(|javascript:|vbscript:|behaviou?r\s*:|-moz-binding|@import|[<>{}]|\\\\/i', $value)) continue;
            if (!self::safeUrls($value)) continue;
            $out[] = $prop . ':' . $value;
        }
        return implode(';', $out);
    }

    private static function safeUrls(string $value): bool
    {
        if (!preg_match_all('/url\(\s*([\'"]?)(.*?)\1\s*\)/i', $value, $m)) return stripos($value, 'url(') === false;
        foreach ($m[2] as $url) {
            $url = trim($url);
            $ok = preg_match('#^/(?!/)#', $url) || preg_match('#^https://#i', $url) || preg_match('#^data:image/(png|jpe?g|gif|webp|avif|svg\+xml)[;,]#i', $url);
            if (!$ok) return false;
        }
        return true;
    }

    /** @return list<string> */
    private static function split(string $s, string $sep): array
    {
        $parts = [];
        $depth = 0;
        $quote = '';
        $buf = '';
        $len = strlen($s);
        for ($i = 0; $i < $len; $i++) {
            $c = $s[$i];
            if ($quote !== '') {
                if ($c === $quote) $quote = '';
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                $depth = max(0, $depth - 1);
            } elseif ($c === $sep && $depth === 0) {
                $parts[] = $buf;
                $buf = '';
                continue;
            }
            $buf .= $c;
        }
        $parts[] = $buf;
        return $parts;
    }

    /** @param list<string> $stops */
    private static function scan(string $s, int $from, array $stops): int
    {
        $len = strlen($s);
        $quote = '';
        for ($i = $from; $i < $len; $i++) {
            $c = $s[$i];
            if ($quote !== '') {
                if ($c === $quote) $quote = '';
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif (in_array($c, $stops, true)) {
                return $i;
            }
        }
        return $len;
    }

    private static function matching(string $s, int $open): int
    {
        $len = strlen($s);
        $depth = 0;
        $quote = '';
        for ($i = $open; $i < $len; $i++) {
            $c = $s[$i];
            if ($quote !== '') {
                if ($c === $quote) $quote = '';
            } elseif ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '{') {
                $depth++;
            } elseif ($c === '}' && --$depth === 0) {
                return $i;
            }
        }
        return $len;
    }
}
