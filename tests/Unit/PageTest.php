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
