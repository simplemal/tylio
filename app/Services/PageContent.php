<?php
declare(strict_types=1);

namespace Tylio\Services;

final class PageContent
{
    public const TYPES = ['text', 'heading', 'markdown', 'image', 'gallery', 'video', 'media_text', 'columns', 'buttons', 'quote', 'code', 'separator', 'spacer', 'group'];
    private const WIDTHS = ['text', 'wide', 'full'];
    private const ALIGNS = ['left', 'center', 'right'];
    private const SPACES = ['none', 's', 'm', 'l', 'xl'];
    private const BACKGROUNDS = ['none', 'soft', 'accent', 'dark'];
    private const MAX_DEPTH = 24;

    public function __construct(private Renderer $renderer) {}

    public function render(mixed $content): string
    {
        if (!is_array($content)) return '';
        $visual = self::visualBlock($content);
        if ($visual !== null) return (new VisualContent($this->renderer))->render($visual['html'] ?? '', $visual['css'] ?? '');
        $out = '';
        foreach ($content as $block) {
            if (is_array($block)) $out .= $this->block($block);
        }
        return $out === '' ? '' : '<div class="pg">' . $out . '</div>';
    }

    /** @return array<string,mixed>|null */
    public static function visualBlock(mixed $content): ?array
    {
        if (!is_array($content)) return null;
        foreach ($content as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'visual') return $block;
        }
        return null;
    }

    /**
     * @param array<string,mixed> $b
     */
    private function block(array $b, bool $nested = false): string
    {
        $type = (string)($b['type'] ?? '');
        if (!in_array($type, self::TYPES, true) || ($nested && $type === 'group')) return '';
        $inner = match ($type) {
            'text' => $this->richText($b['doc'] ?? null),
            'heading' => $this->heading($b),
            'markdown' => $this->renderer->markdown((string)($b['md'] ?? '')),
            'image' => $this->image($b),
            'gallery' => $this->gallery($b),
            'video' => $this->video($b),
            'media_text' => $this->mediaText($b),
            'columns' => $this->columns($b),
            'buttons' => $this->buttons($b),
            'quote' => $this->quote($b),
            'code' => $this->code($b),
            'separator' => '<hr class="pg-sep">',
            'spacer' => '',
            'group' => $this->group($b),
        };
        if ($inner === '' && $type !== 'spacer') return '';
        $layout = is_array($b['layout'] ?? null) ? $b['layout'] : [];
        $defaultWidth = in_array($type, ['gallery', 'media_text', 'columns', 'video', 'group'], true) ? 'wide' : 'text';
        $width = self::pick($layout['width'] ?? null, self::WIDTHS, $defaultWidth);
        $align = self::pick($layout['align'] ?? null, self::ALIGNS, 'left');
        $top = self::pick($layout['space_top'] ?? null, self::SPACES, 'm');
        $bottom = self::pick($layout['space_bottom'] ?? null, self::SPACES, 'm');
        $bg = self::pick($layout['background'] ?? null, self::BACKGROUNDS, 'none');
        $class = "pg-b pg-b--$type pg-w--$width pg-a--$align pg-st--$top pg-sb--$bottom pg-bg--$bg";
        if ($type === 'spacer') {
            $size = self::pick($b['size'] ?? null, ['s', 'm', 'l', 'xl'], 'm');
            return '<div class="' . $class . ' pg-spacer--' . $size . '" aria-hidden="true"></div>';
        }
        return '<div class="' . $class . '"><div class="pg-b__in">' . $inner . '</div></div>';
    }

    private static function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    private function e(mixed $v): string
    {
        return htmlspecialchars(is_scalar($v) ? (string)$v : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function url(mixed $v): string
    {
        return $this->renderer->safeUrl(is_string($v) ? $v : '', '');
    }

    private function linkAttrs(string $href): string
    {
        $external = (bool)preg_match('#^https?://#i', $href);
        return ' href="' . $this->e($href) . '"' . ($external ? ' target="_blank" rel="noopener noreferrer"' : '');
    }

    /** @param array<string,mixed> $b */
    private function group(array $b): string
    {
        $out = '';
        foreach (is_array($b['blocks'] ?? null) ? $b['blocks'] : [] as $child) {
            if (is_array($child)) $out .= $this->block($child, true);
        }
        return $out === '' ? '' : '<div class="pg-group">' . $out . '</div>';
    }

    /** @param array<string,mixed> $b */
    private static function bare(array $b): bool
    {
        return array_key_exists('frame', $b) && $b['frame'] === false;
    }

    /** @param array<string,mixed> $b */
    private function heading(array $b): string
    {
        $text = trim((string)($b['text'] ?? ''));
        if ($text === '') return '';
        $level = (int)($b['level'] ?? 2);
        $level = $level >= 1 && $level <= 4 ? $level : 2;
        return "<h$level class=\"pg-h\">" . $this->e($text) . "</h$level>";
    }

    /** @param array<string,mixed> $b */
    private function image(array $b): string
    {
        $src = $this->url($b['src'] ?? '');
        if ($src === '') return '';
        $img = '<img src="' . $this->e($src) . '" alt="' . $this->e($b['alt'] ?? '') . '" loading="lazy">';
        $link = $this->url($b['link'] ?? '');
        if ($link !== '') $img = '<a' . $this->linkAttrs($link) . '>' . $img . '</a>';
        $caption = trim((string)($b['caption'] ?? ''));
        $size = self::pick($b['size'] ?? null, ['s', 'm', 'l'], 'l');
        return '<figure class="pg-fig pg-fig--' . $size . (self::bare($b) ? ' pg-bare' : '') . '">' . $img . ($caption !== '' ? '<figcaption>' . $this->e($caption) . '</figcaption>' : '') . '</figure>';
    }

    /** @param array<string,mixed> $b */
    private function gallery(array $b): string
    {
        $items = '';
        foreach (is_array($b['images'] ?? null) ? $b['images'] : [] as $img) {
            if (!is_array($img)) continue;
            $src = $this->url($img['src'] ?? '');
            if ($src === '') continue;
            $items .= '<figure><img src="' . $this->e($src) . '" alt="' . $this->e($img['alt'] ?? '') . '" loading="lazy"></figure>';
        }
        if ($items === '') return '';
        $cols = (int)($b['cols'] ?? 3);
        $cols = $cols >= 2 && $cols <= 4 ? $cols : 3;
        return '<div class="pg-gallery' . (self::bare($b) ? ' pg-bare' : '') . '" style="--pg-cols:' . $cols . '">' . $items . '</div>';
    }

    /** @param array<string,mixed> $b */
    private function video(array $b): string
    {
        $url = trim((string)($b['url'] ?? ''));
        $provider = preg_match('#vimeo\.com/#i', $url) ? 'vimeo' : 'youtube';
        $src = $this->renderer->embedUrl($provider, $url);
        if ($src === null) return '';
        $caption = trim((string)($b['caption'] ?? ''));
        return '<figure class="pg-video"><div class="pg-video__frame"><iframe src="' . $this->e($src) . '" title="' . $this->e($caption !== '' ? $caption : 'Video') . '" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe></div>'
            . ($caption !== '' ? '<figcaption>' . $this->e($caption) . '</figcaption>' : '') . '</figure>';
    }

    /** @param array<string,mixed> $b */
    private function mediaText(array $b): string
    {
        $src = $this->url($b['src'] ?? '');
        $text = $this->richText($b['doc'] ?? null);
        if ($src === '' && $text === '') return '';
        $side = ($b['side'] ?? '') === 'right' ? 'right' : 'left';
        $media = $src !== '' ? '<div class="pg-mt__media"><img src="' . $this->e($src) . '" alt="' . $this->e($b['alt'] ?? '') . '" loading="lazy"></div>' : '';
        return '<div class="pg-mt pg-mt--' . $side . (self::bare($b) ? ' pg-bare' : '') . '">' . $media . '<div class="pg-mt__text">' . $text . '</div></div>';
    }

    /** @param array<string,mixed> $b */
    private function columns(array $b): string
    {
        $cols = [];
        foreach (is_array($b['columns'] ?? null) ? array_slice($b['columns'], 0, 3) : [] as $col) {
            $cols[] = '<div class="pg-col">' . (is_array($col) ? $this->richText($col['doc'] ?? null) : '') . '</div>';
        }
        if (count($cols) < 2) return '';
        return '<div class="pg-cols" style="--pg-cols:' . count($cols) . '">' . implode('', $cols) . '</div>';
    }

    /** @param array<string,mixed> $b */
    private function buttons(array $b): string
    {
        $out = '';
        foreach (is_array($b['items'] ?? null) ? $b['items'] : [] as $it) {
            if (!is_array($it)) continue;
            $label = trim((string)($it['label'] ?? ''));
            $href = $this->url($it['url'] ?? '');
            if ($label === '' || $href === '') continue;
            $style = ($it['style'] ?? '') === 'ghost' ? 'ghost' : 'primary';
            $out .= '<a class="pg-btn pg-btn--' . $style . '"' . $this->linkAttrs($href) . '>' . $this->e($label) . '</a>';
        }
        return $out === '' ? '' : '<div class="pg-btns">' . $out . '</div>';
    }

    /** @param array<string,mixed> $b */
    private function quote(array $b): string
    {
        $text = trim((string)($b['text'] ?? ''));
        if ($text === '') return '';
        $cite = trim((string)($b['cite'] ?? ''));
        return '<blockquote class="pg-quote"><p>' . nl2br($this->e($text), false) . '</p>' . ($cite !== '' ? '<cite>' . $this->e($cite) . '</cite>' : '') . '</blockquote>';
    }

    /** @param array<string,mixed> $b */
    private function code(array $b): string
    {
        $code = rtrim((string)($b['code'] ?? ''));
        return $code === '' ? '' : '<pre class="pg-code"><code>' . $this->e($code) . '</code></pre>';
    }

    public function richText(mixed $doc): string
    {
        if (!is_array($doc)) return '';
        $html = $this->node($doc, 0);
        return trim(strip_tags($html, '<img>')) === '' ? '' : $html;
    }

    /** @param array<string,mixed> $node */
    private function node(array $node, int $depth): string
    {
        if ($depth > self::MAX_DEPTH) return '';
        $type = (string)($node['type'] ?? '');
        if ($type === 'text') return $this->text($node);
        $children = '';
        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (is_array($child)) $children .= $this->node($child, $depth + 1);
        }
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        return match ($type) {
            'doc' => $children,
            'paragraph' => '<p>' . $children . '</p>',
            'heading' => (static function () use ($attrs, $children): string {
                $l = (int)($attrs['level'] ?? 2);
                $l = $l >= 2 && $l <= 4 ? $l : 2;
                return "<h$l>$children</h$l>";
            })(),
            'bulletList' => '<ul>' . $children . '</ul>',
            'orderedList' => '<ol>' . $children . '</ol>',
            'listItem' => '<li>' . $children . '</li>',
            'blockquote' => '<blockquote>' . $children . '</blockquote>',
            'codeBlock' => '<pre><code>' . $children . '</code></pre>',
            'hardBreak' => '<br>',
            'horizontalRule' => '<hr>',
            default => $children,
        };
    }

    /** @param array<string,mixed> $node */
    private function text(array $node): string
    {
        $html = $this->e($node['text'] ?? '');
        if ($html === '') return '';
        foreach (is_array($node['marks'] ?? null) ? $node['marks'] : [] as $mark) {
            if (!is_array($mark)) continue;
            $html = match ((string)($mark['type'] ?? '')) {
                'bold' => '<strong>' . $html . '</strong>',
                'italic' => '<em>' . $html . '</em>',
                'strike' => '<s>' . $html . '</s>',
                'underline' => '<u>' . $html . '</u>',
                'code' => '<code>' . $html . '</code>',
                'link' => (function () use ($mark, $html): string {
                    $href = $this->url(is_array($mark['attrs'] ?? null) ? ($mark['attrs']['href'] ?? '') : '');
                    return $href === '' ? $html : '<a' . $this->linkAttrs($href) . '>' . $html . '</a>';
                })(),
                default => $html,
            };
        }
        return $html;
    }

    /**
     * @param array<string,mixed> $item
     * @param array{visit:string} $labels
     * @return list<array<string,mixed>>
     */
    public static function fromLegacyProject(array $item, array $labels): array
    {
        $id = static fn(): string => bin2hex(random_bytes(6));
        $content = [];
        $name = trim((string)($item['name'] ?? ''));
        if ($name !== '') $content[] = ['id' => $id(), 'type' => 'heading', 'level' => 1, 'text' => $name];
        $tagline = trim((string)($item['tagline'] ?? ''));
        if ($tagline !== '') {
            $content[] = ['id' => $id(), 'type' => 'text', 'doc' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $tagline]]]]]];
        }
        $cover = trim((string)($item['cover_image'] ?? ''));
        if ($cover !== '') $content[] = ['id' => $id(), 'type' => 'image', 'src' => $cover, 'alt' => $name, 'caption' => '', 'link' => '', 'layout' => ['width' => 'wide']];
        $body = trim((string)($item['page_body'] ?? ''));
        if ($body === '') $body = trim((string)($item['description'] ?? ''));
        if ($body !== '') $content[] = ['id' => $id(), 'type' => 'markdown', 'md' => $body];
        $buttons = [];
        $url = trim((string)($item['url'] ?? ''));
        if ($url !== '') $buttons[] = ['label' => $labels['visit'], 'url' => $url, 'style' => 'primary'];
        if (trim((string)($item['app_store'] ?? '')) !== '') $buttons[] = ['label' => 'App Store', 'url' => trim((string)$item['app_store']), 'style' => $buttons ? 'ghost' : 'primary'];
        if (trim((string)($item['play_store'] ?? '')) !== '') $buttons[] = ['label' => 'Google Play', 'url' => trim((string)$item['play_store']), 'style' => $buttons ? 'ghost' : 'primary'];
        if ($buttons) $content[] = ['id' => $id(), 'type' => 'buttons', 'items' => $buttons];
        return $content;
    }
}
