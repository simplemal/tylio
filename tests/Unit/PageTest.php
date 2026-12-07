<?php
declare(strict_types=1);

namespace Tylio\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tylio\Config;
use Tylio\Controllers\PageController;
use Tylio\Services\I18n;
use Tylio\Services\PageContent;
use Tylio\Services\Renderer;

final class PageTest extends TestCase
{
    private function apps(array $items, bool $enabled = true, int $id = 7): array
    {
        return ['id' => $id, 'type' => 'apps', 'enabled' => $enabled ? 1 : 0, 'parent_id' => null, 'style' => [], 'data' => ['title' => 'Progetti', 'items' => $items]];
    }

    private function page(int $id, string $slug, array $content = [], string $title = 'Ripkie'): array
    {
        return ['id' => $id, 'type' => 'page', 'enabled' => 1, 'parent_id' => null, 'style' => [], 'data' => ['title' => $title, 'slug' => $slug, 'description' => 'Desc', 'image' => '', 'content' => $content]];
    }

    private function renderer(): array
    {
        if (!defined('TYLIO_BUILD')) define('TYLIO_BUILD', 'test');
        $root = dirname(__DIR__, 2);
        $ref = new ReflectionClass(Renderer::class);
        $renderer = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('config')->setValue($renderer, new Config($root . '/tests/fixtures'));
        $ref->getProperty('i18n')->setValue($renderer, new I18n(new Config($root)));
        $ref->getProperty('registry')->setValue($renderer, new \Tylio\Services\BlockRegistry());
        return [$renderer, $ref->getMethod('renderProjectWith'), $root];
    }

    public function test_page_slug_validation(): void
    {
        $this->assertSame('ripkie', Renderer::pageSlug('ripkie'));
        $this->assertSame('mac-anvil-2', Renderer::pageSlug(' mac-anvil-2 '));
        foreach (['Ripkie', 'rip kie', '-ripkie', 'ripkie-', 'rip--kie', '../x', '', 'admin', 'api', 'uploads', str_repeat('a', 61), null, 5] as $bad) {
            $this->assertSame('', Renderer::pageSlug($bad), var_export($bad, true));
        }
    }

    public function test_page_map_tracks_links_from_enabled_apps_only(): void
    {
        $map = Renderer::pageMap([
            $this->page(20, 'a'),
            $this->page(21, 'a'),
            $this->page(22, 'b'),
            $this->page(23, 'admin'),
            $this->apps([['name' => 'A', 'page_id' => 20], ['name' => 'X', 'page_id' => 99]]),
            $this->apps([['name' => 'B', 'page_id' => 22]], false, 8),
        ]);
        $this->assertSame([20, 22], array_keys($map['pages']));
        $this->assertSame([20], array_keys($map['linked']));
        $this->assertSame('A', $map['linked'][20]['name']);
        $this->assertSame(['a'], Renderer::linkedPageSlugs([$this->page(20, 'a'), $this->page(22, 'b'), $this->apps([['name' => 'A', 'page_id' => 20]])]));
    }

    public function test_sitemap_lists_only_linked_pages(): void
    {
        $xml = PageController::sitemapXml('https://example.com/', [$this->page(20, 'ripkie'), $this->page(21, 'draft'), $this->apps([['name' => 'A', 'page_id' => 20]])]);
        $this->assertStringContainsString('<loc>https://example.com/ripkie</loc>', $xml);
        $this->assertStringNotContainsString('draft', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_indexable_pages_join_the_sitemap_without_a_link(): void
    {
        $open = $this->page(21, 'macperms');
        $open['data']['indexable'] = true;
        $blocks = [$this->page(20, 'ripkie'), $open, $this->page(22, 'draft'), $this->apps([['name' => 'A', 'page_id' => 20]])];
        $this->assertSame(['ripkie', 'macperms'], Renderer::indexedPageSlugs($blocks));
        $xml = PageController::sitemapXml('https://example.com', $blocks);
        $this->assertStringContainsString('<loc>https://example.com/macperms</loc>', $xml);
        $this->assertStringNotContainsString('draft', $xml);
        $this->assertTrue(Renderer::pageIndexable($open, false));
        $this->assertFalse(Renderer::pageIndexable($this->page(22, 'draft'), false));
    }

    public function test_content_blocks_are_escaped_and_filtered(): void
    {
        [$renderer] = $this->renderer();
        $html = (new PageContent($renderer))->render([
            ['type' => 'heading', 'level' => 1, 'text' => 'Hi <b>'],
            ['type' => 'text', 'layout' => ['width' => 'wide', 'align' => 'center', 'background' => 'evil"'], 'doc' => ['type' => 'doc', 'content' => [
                ['type' => 'paragraph', 'content' => [
                    ['type' => 'text', 'text' => 'Bold', 'marks' => [['type' => 'bold']]],
                    ['type' => 'text', 'text' => 'bad', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
                    ['type' => 'text', 'text' => 'ok', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://x.test']]]],
                    ['type' => 'script', 'content' => [['type' => 'text', 'text' => '<script>']]],
                ]],
            ]]],
            ['type' => 'image', 'src' => 'javascript:x'],
            ['type' => 'video', 'url' => 'https://youtu.be/dQw4w9WgXcQ'],
            ['type' => 'buttons', 'items' => [['label' => 'Go', 'url' => '/ripkie', 'style' => 'ghost']]],
            ['type' => 'unknown', 'text' => 'x'],
        ]);
        $this->assertStringContainsString('<h1 class="pg-h">Hi &lt;b&gt;</h1>', $html);
        $this->assertStringContainsString('pg-w--wide pg-a--center', $html);
        $this->assertStringContainsString('pg-bg--none', $html);
        $this->assertStringContainsString('<strong>Bold</strong>', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringContainsString('<a href="https://x.test" target="_blank" rel="noopener noreferrer">ok</a>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('pg-b--image', $html);
        $this->assertStringContainsString('youtube-nocookie.com/embed/dQw4w9WgXcQ', $html);
        $this->assertStringContainsString('<a class="pg-btn pg-btn--ghost" href="/ripkie">Go</a>', $html);
    }

    public function test_image_options_and_groups(): void
    {
        [$renderer] = $this->renderer();
        $html = (new PageContent($renderer))->render([
            ['type' => 'image', 'src' => '/uploads/logo.png', 'size' => 's', 'frame' => false],
            ['type' => 'image', 'src' => '/uploads/shot.png', 'size' => 'huge'],
            ['type' => 'group', 'layout' => ['background' => 'accent', 'align' => 'center'], 'blocks' => [
                ['type' => 'heading', 'level' => 2, 'text' => 'Inside'],
                ['type' => 'group', 'blocks' => [['type' => 'heading', 'text' => 'Nested']]],
                ['type' => 'buttons', 'items' => [['label' => 'Go', 'url' => '/x']]],
            ]],
            ['type' => 'group', 'blocks' => [['type' => 'unknown']]],
        ]);
        $this->assertStringContainsString('<figure class="pg-fig pg-fig--s pg-bare">', $html);
        $this->assertStringContainsString('<figure class="pg-fig pg-fig--l">', $html);
        $this->assertStringContainsString('pg-b--group pg-w--wide pg-a--center', $html);
        $this->assertStringContainsString('pg-bg--accent"><div class="pg-b__in"><div class="pg-group">', $html);
        $this->assertStringContainsString('Inside', $html);
        $this->assertStringNotContainsString('Nested', $html);
        $this->assertSame(1, substr_count($html, 'pg-b--group'));
    }

    public function test_visual_page_is_sanitized_and_scoped(): void
    {
        [$renderer] = $this->renderer();
        $html = (new PageContent($renderer))->render([
            ['type' => 'heading', 'text' => 'Ignored'],
            ['type' => 'visual', 'html' => '<section class="pz-section c-a" onclick="x()"><div class="pz-text"><h1>Hi</h1><script>alert(1)</script><p>Ok <a href="javascript:alert(1)">bad</a> <a href="https://x.test" target="_blank">good</a></p></div><div class="pz-image"><img src="/uploads/a.png" alt="A" onerror="x()"></div><img src="javascript:x"><iframe src="https://evil.test/x"></iframe><iframe src="https://www.youtube-nocookie.com/embed/abc"></iframe><svg><script>x</script></svg><custom-tag>kept</custom-tag><div id="pz">dup</div></section>',
             'css' => 'body{background:red} .c-a{color:red;background:url(javascript:x);grid-column:1 / 3} .c-b,h2:hover{padding:4px} @media (min-width: 768px){.c-a{grid-row:2 / 4}} @import url(x.css); @font-face{font-family:x} .x{content:"</style><script>"} .y{background:url(/uploads/a.png)} @keyframes fade{from{opacity:0}to{opacity:1}}'],
        ]);
        $this->assertStringStartsWith('<style data-pz>', $html);
        $this->assertStringNotContainsString('Ignored', $html);
        $this->assertStringContainsString('<div id="pz" class="pz"><section class="pz-section c-a">', $html);
        $this->assertStringContainsString('<h1>Hi</h1>', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringNotContainsString('evil.test', $html);
        $this->assertStringNotContainsString('<svg', $html);
        $this->assertStringContainsString('<a>bad</a>', $html);
        $this->assertStringContainsString('<a href="https://x.test" target="_blank" rel="noopener noreferrer">good</a>', $html);
        $this->assertStringContainsString('<img src="/uploads/a.png" alt="A">', $html);
        $this->assertStringContainsString('<iframe src="https://www.youtube-nocookie.com/embed/abc"></iframe>', $html);
        $this->assertStringContainsString('kept', $html);
        $this->assertSame(1, substr_count($html, 'id="pz"'));
        $this->assertStringContainsString('#pz{background:red}', $html);
        $this->assertStringContainsString('#pz .c-a{color:red;grid-column:1 / 3}', $html);
        $this->assertStringContainsString('#pz .c-b,#pz h2:hover{padding:4px}', $html);
        $this->assertStringContainsString('@media (min-width: 768px){#pz .c-a{grid-row:2 / 4}}', $html);
        $this->assertStringContainsString('#pz .y{background:url(/uploads/a.png)}', $html);
        $this->assertStringContainsString('@keyframes fade{from{opacity:0}to{opacity:1}}', $html);
        $this->assertStringNotContainsString('@import', $html);
        $this->assertStringNotContainsString('font-face', $html);
        $this->assertSame(1, substr_count($html, '</style>'));
        $this->assertSame('', (new PageContent($renderer))->render([['type' => 'visual', 'html' => '<script>x</script>', 'css' => '.a{color:red}']]));
    }

    public function test_visual_page_accent_is_scoped_to_the_page(): void
    {
        $css = \Tylio\Services\VisualContent::scopeCss(':root{--accent:#ff79c6;--acc:#ff79c6;} .c-a{margin-left:-24px}');
        $this->assertStringContainsString('#pz{--accent:#ff79c6;--acc:#ff79c6}', $css);
        $this->assertStringContainsString('#pz .c-a{margin-left:-24px}', $css);
    }

    public function test_visual_fluid_values_survive_sanitising(): void
    {
        $css = \Tylio\Services\VisualContent::scopeCss('.c-a{padding-left:clamp(24px, calc(71.988vw - 528.87px), 263px);margin-right:clamp(-40px, calc(-5.8594vw + 35px), -10px)}');
        $this->assertStringContainsString('padding-left:clamp(24px, calc(71.988vw - 528.87px), 263px)', $css);
        $this->assertStringContainsString('margin-right:clamp(-40px, calc(-5.8594vw + 35px), -10px)', $css);
        $css = \Tylio\Services\VisualContent::scopeCss('.c-b{padding-left:clamp(25px, (100vw - 768px) * 0.62 + 25px, 230px);font-size:clamp(1rem, 2vw + 0.5rem, max(2rem, 4vh))}');
        $this->assertStringContainsString('padding-left:clamp(25px, (100vw - 768px) * 0.62 + 25px, 230px)', $css);
        $this->assertStringContainsString('font-size:clamp(1rem, 2vw + 0.5rem, max(2rem, 4vh))', $css);
    }

    public function test_visual_layout_containers_survive_sanitising(): void
    {
        [$renderer] = $this->renderer();
        $html = (new PageContent($renderer))->render([
            ['type' => 'visual', 'html' => '<section class="pz-section c-s"><div class="pz-stack pz-row pz-m-col pz-w-fill c-r"><div class="pz-shape pz-over pz-hide-m c-o"></div><div class="pz-text pz-w-fill pz-h-fill c-t"><p>A</p></div></div></section>',
             'css' => '.c-r{--pz-min:340px;--pz-grow:3;--pz-basis:calc(33.33% - 12px);gap:32px clamp(32px,5vw,72px);justify-content:space-between} .c-o{--pz-inset:-6% 12% 30% 12%} @media (max-width: 767px){.c-t{order:-1}}'],
        ]);
        $this->assertStringContainsString('<div class="pz-stack pz-row pz-m-col pz-w-fill c-r"><div class="pz-shape pz-over pz-hide-m c-o"></div>', $html);
        $this->assertStringContainsString('#pz .c-r{--pz-min:340px;--pz-grow:3;--pz-basis:calc(33.33% - 12px);gap:32px clamp(32px,5vw,72px);justify-content:space-between}', $html);
        $this->assertStringContainsString('#pz .c-o{--pz-inset:-6% 12% 30% 12%}', $html);
        $this->assertStringContainsString('@media (max-width: 767px){#pz .c-t{order:-1}}', $html);
    }

    public function test_visual_button_icons_are_restricted(): void
    {
        [$renderer] = $this->renderer();
        $html = (new PageContent($renderer))->render([
            ['type' => 'visual', 'html' => '<a class="pz-btn" href="/x"><iconify-icon icon="lucide:download" onload="x()"><b>no</b></iconify-icon>Go<iconify-icon icon="evil:x"></iconify-icon><iconify-icon icon="lucide:a\"b"></iconify-icon></a>', 'css' => ''],
        ]);
        $this->assertStringContainsString('<a class="pz-btn" href="/x"><iconify-icon icon="lucide:download"></iconify-icon>Go</a>', $html);
        $this->assertStringNotContainsString('onload', $html);
        $this->assertStringNotContainsString('evil', $html);
        $this->assertSame(1, substr_count($html, '<iconify-icon'));
    }

    public function test_unlinked_page_renders_with_noindex(): void
    {
        [$renderer, $method, $root] = $this->renderer();
        $blocks = [
            $this->page(20, 'ripkie', [['type' => 'heading', 'level' => 1, 'text' => 'Ripkie'], ['type' => 'image', 'src' => '/uploads/shot.png']]),
            ['id' => 9, 'type' => 'footer', 'enabled' => 1, 'parent_id' => null, 'style' => [], 'data' => ['text' => '© test']],
        ];
        $theme = ['skin' => 'mosaic', 'palette' => [], 'font' => []];
        $settings = ['site.title' => 'Sito', 'seo.canonical_url' => 'https://example.com'];
        $layout = $root . '/app/Templates/layout.php';
        $html = (string)$method->invoke($renderer, 'ripkie', $theme, $settings, $blocks, $layout, []);
        $this->assertStringContainsString('<title>Ripkie — Sito</title>', $html);
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://example.com/ripkie">', $html);
        $this->assertStringContainsString('content="https://example.com/uploads/shot.png"', $html);
        $this->assertStringContainsString('<h1 class="pg-h">Ripkie</h1>', $html);
        $this->assertStringContainsString('data-block-type="footer"', $html);

        $blocks[] = $this->apps([['name' => 'Ripkie', 'page_id' => 20]]);
        $linked = (string)$method->invoke($renderer, 'ripkie', $theme, $settings, $blocks, $layout, []);
        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $linked);
        $blocks[0]['data']['indexable'] = true;
        array_pop($blocks);
        $open = (string)$method->invoke($renderer, 'ripkie', $theme, $settings, $blocks, $layout, []);
        $this->assertStringContainsString('<meta name="robots" content="index, follow">', $open);
        $this->assertStringContainsString('"@type":"WebPage"', $open);
        $blocks[] = $this->apps([['name' => 'Ripkie', 'page_id' => 20]]);
        $this->assertSame('ripkie', Renderer::projectSlug(['page_id' => 20]));
        $this->assertNull($method->invoke($renderer, 'missing', $theme, $settings, $blocks, $layout, []));
        $this->assertNotNull($method->invoke($renderer, '', $theme, $settings, [$this->page(30, '')], $layout, [], 30));
    }

    public function test_legacy_project_conversion(): void
    {
        $content = PageContent::fromLegacyProject(['name' => 'Ripkie', 'tagline' => 'Video', 'cover_image' => '/c.png', 'page_body' => '## Body', 'url' => 'https://r.app', 'app_store' => 'https://apps.apple.com/x'], ['visit' => 'Visita il sito']);
        $this->assertSame(['heading', 'text', 'image', 'markdown', 'buttons'], array_column($content, 'type'));
        $this->assertSame('Visita il sito', $content[4]['items'][0]['label']);
        $this->assertSame('ghost', $content[4]['items'][1]['style']);
    }
}
