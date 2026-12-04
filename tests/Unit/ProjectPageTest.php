<?php
declare(strict_types=1);

namespace Tylio\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tylio\Config;
use Tylio\Controllers\PageController;
use Tylio\Services\I18n;
use Tylio\Services\Renderer;

final class ProjectPageTest extends TestCase
{
    private function apps(array $items, bool $enabled = true): array
    {
        return ['id' => 7, 'type' => 'apps', 'enabled' => $enabled ? 1 : 0, 'parent_id' => null, 'style' => ['nav' => 'Progetti', 'path' => '~/progetti'], 'data' => ['title' => 'Progetti', 'items' => $items]];
    }

    public function test_slug_requires_toggle_valid_format_and_not_reserved(): void
    {
        $this->assertSame('ripkie', Renderer::projectSlug(['page' => true, 'slug' => 'ripkie']));
        $this->assertSame('mac-anvil-2', Renderer::projectSlug(['page' => true, 'slug' => ' mac-anvil-2 ']));
        $this->assertSame('', Renderer::projectSlug(['page' => false, 'slug' => 'ripkie']));
        $this->assertSame('', Renderer::projectSlug(['slug' => 'ripkie']));
        foreach (['Ripkie', 'rip kie', '-ripkie', 'ripkie-', 'rip--kie', '../x', '', 'admin', 'api', 'uploads', str_repeat('a', 61)] as $bad) {
            $this->assertSame('', Renderer::projectSlug(['page' => true, 'slug' => $bad]), $bad);
        }
    }

    public function test_project_pages_skip_disabled_blocks_and_keep_first_duplicate(): void
    {
        $pages = Renderer::projectPages([
            $this->apps([['name' => 'A', 'page' => true, 'slug' => 'a'], ['name' => 'A2', 'page' => true, 'slug' => 'a'], ['name' => 'B', 'slug' => 'b']]),
            $this->apps([['name' => 'C', 'page' => true, 'slug' => 'c']], false),
            ['id' => 8, 'type' => 'links', 'enabled' => 1, 'data' => ['items' => [['page' => true, 'slug' => 'd']]]],
        ]);
        $this->assertSame(['a'], array_keys($pages));
        $this->assertSame('A', $pages['a']['item']['name']);
        $this->assertSame(7, $pages['a']['block']['id']);
    }

    public function test_sitemap_lists_project_pages(): void
    {
        $xml = PageController::sitemapXml('https://example.com/', [$this->apps([['name' => 'A', 'page' => true, 'slug' => 'ripkie']])]);
        $this->assertStringContainsString('<loc>https://example.com/</loc>', $xml);
        $this->assertStringContainsString('<loc>https://example.com/ripkie</loc>', $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_mosaic_project_page_has_own_meta_and_content(): void
    {
        if (!defined('TYLIO_BUILD')) define('TYLIO_BUILD', 'test');
        $root = dirname(__DIR__, 2);
        $ref = new ReflectionClass(Renderer::class);
        $renderer = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('config')->setValue($renderer, new Config($root . '/tests/fixtures'));
        $ref->getProperty('i18n')->setValue($renderer, new I18n(new Config($root)));
        $ref->getProperty('registry')->setValue($renderer, new \Tylio\Services\BlockRegistry());
        $method = $ref->getMethod('renderProjectWith');
        $blocks = [
            $this->apps([['name' => 'Ripkie <b>', 'tagline' => 'Scarica video', 'page' => true, 'slug' => 'ripkie', 'page_body' => "## Cosa fa\n\nTesto", 'url' => 'https://ripkie.app', 'cover_image' => '/uploads/shot.png']]),
            ['id' => 9, 'type' => 'footer', 'enabled' => 1, 'parent_id' => null, 'style' => [], 'data' => ['text' => '© test']],
        ];
        $theme = ['skin' => 'mosaic', 'palette' => [], 'font' => []];
        $settings = ['site.title' => 'Sito', 'seo.canonical_url' => 'https://example.com'];
        $html = (string)$method->invoke($renderer, 'ripkie', $theme, $settings, $blocks, $root . '/app/Templates/layout.php', []);
        $this->assertStringContainsString('<title>Ripkie &lt;b&gt; — Sito</title>', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://example.com/ripkie">', $html);
        $this->assertStringContainsString('content="https://example.com/uploads/shot.png"', $html);
        $this->assertStringNotContainsString('og:image:width', $html);
        $this->assertStringContainsString('<h2>Cosa fa</h2>', $html);
        $this->assertStringContainsString('href="https://ripkie.app"', $html);
        $this->assertStringContainsString('data-block-type="footer"', $html);
        $this->assertNull($method->invoke($renderer, 'missing', $theme, $settings, $blocks, $root . '/app/Templates/layout.php', []));
    }
}
