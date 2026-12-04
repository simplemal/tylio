<?php
declare(strict_types=1);

namespace Tylio\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Tylio\Config;
use Tylio\Controllers\PageController;
use Tylio\Controllers\ThemeController;
use Tylio\Services\I18n;
use Tylio\Services\Renderer;
use Tylio\Services\ThemeSite;

final class RendererSkinTest extends TestCase
{
    private Renderer $renderer;
    private string $root;
    private string $themes;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
        $this->themes = $this->root . '/tests/fixtures/themes';
        $config = new Config($this->root . '/tests/fixtures');
        $ref = new ReflectionClass(Renderer::class);
        $this->renderer = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('config')->setValue($this->renderer, $config);
        $ref->getProperty('i18n')->setValue($this->renderer, new I18n(new Config($this->root)));
    }

    public function test_installed_themes_need_valid_name_manifest_and_layout(): void
    {
        $themes = $this->renderer->installedThemes();
        $this->assertSame(['demo'], array_keys($themes));
        $this->assertSame(['en' => 'Demo', 'it' => 'Prova'], $themes['demo']['label']);
        $this->assertSame(['accent', 'nav'], $themes['demo']['block_style']);
        $this->assertSame(['hero'], $themes['demo']['block_style_skip']);
        $this->assertSame('lucide:box', $themes['demo']['icon']);
    }

    public function test_sanitize_manifest_defaults(): void
    {
        $m = Renderer::sanitizeManifest('x', ['label' => '<b>', 'icon' => 'javascript:alert(1)', 'version' => '"1']);
        $this->assertSame(['en' => '<b>'], $m['label']);
        $this->assertSame(['en' => ''], $m['description']);
        $this->assertSame('lucide:palette', $m['icon']);
        $this->assertSame('', $m['version']);
        $this->assertSame([], $m['block_style']);
    }

    public function test_skin_defaults_to_mosaic(): void
    {
        $this->assertSame('mosaic', $this->renderer->skin([]));
        $this->assertSame('mosaic', $this->renderer->skin(['skin' => 'unknown']));
        $this->assertSame('mosaic', $this->renderer->skin(['skin' => 'broken']));
        $this->assertSame('mosaic', $this->renderer->skin(['skin' => ['demo']]));
        $this->assertSame('demo', $this->renderer->skin(['skin' => 'demo']));
    }

    public function test_template_path_prefers_theme_then_core(): void
    {
        $core = $this->root . '/app/Templates';
        $this->assertSame($core, $this->renderer->coreTemplatesDir());
        $this->assertSame($core . '/blocks/quote.php', $this->renderer->templatePath('blocks/quote.php'));
        $this->assertSame($this->themes . '/demo/blocks/quote.php', $this->renderer->templatePath('blocks/quote.php', 'demo'));
        $this->assertSame($core . '/blocks/bio.php', $this->renderer->templatePath('blocks/bio.php', 'demo'));
        $this->assertSame($this->themes . '/demo/layout.php', $this->renderer->templatePath('layout.php', 'demo'));
        $this->assertSame($core . '/public.css', $this->renderer->templatePath('public.css', 'demo'));
        $this->assertSame($core . '/partials/head_meta.php', $this->renderer->templatePath('partials/head_meta.php', 'demo'));
    }

    public function test_template_path_rejects_unsafe_names(): void
    {
        $this->assertNull($this->renderer->templatePath('../layout.php', 'demo'));
        $this->assertNull($this->renderer->templatePath('blocks/Hero.php'));
        $this->assertNull($this->renderer->templatePath('blocks/missing.php'));
        $this->assertNull($this->renderer->templatePath('blocks/hero.txt'));
    }

    public function test_has_skin_template(): void
    {
        $this->assertTrue($this->renderer->hasSkinTemplate('quote', 'demo'));
        $this->assertFalse($this->renderer->hasSkinTemplate('bio', 'demo'));
        $this->assertFalse($this->renderer->hasSkinTemplate('quote', 'mosaic'));
        $this->assertFalse($this->renderer->hasSkinTemplate('quote', 'broken'));
        $this->assertFalse($this->renderer->hasSkinTemplate('../quote', 'demo'));
    }

    public function test_flatten_blocks_inlines_group_children_in_order(): void
    {
        $blocks = [
            ['id' => 1, 'type' => 'hero', 'parent_id' => null],
            ['id' => 2, 'type' => 'group', 'parent_id' => null],
            ['id' => 3, 'type' => 'links', 'parent_id' => 2],
            ['id' => 4, 'type' => 'bio', 'parent_id' => 2],
            ['id' => 5, 'type' => 'footer', 'parent_id' => null],
            ['id' => 6, 'type' => 'quote', 'parent_id' => 99],
        ];
        $ids = array_map(static fn(array $u): int => $u['block']['id'], $this->renderer->flattenBlocks($blocks));
        $this->assertSame([1, 3, 4, 5, 6], $ids);
    }

    public function test_render_block_uses_theme_template_and_core_fallback(): void
    {
        $block = ['id' => 7, 'type' => 'quote', 'enabled' => true, 'data' => ['text' => 'Hi <b>', 'author' => 'Ann'], 'style' => []];
        $themed = $this->renderer->renderBlock($block, ['skin' => 'demo']);
        $this->assertSame("<blockquote class=\"demo-quote\">Hi &lt;b&gt;</blockquote>\n", $themed);
        $base = $this->renderer->renderBlock($block, []);
        $this->assertStringContainsString('m-quote', $base);
        $this->assertSame($base, $this->renderer->renderBaseBlock($block, ['skin' => 'demo']));
    }

    public function test_theme_layout_gets_site_api_functions_and_locales(): void
    {
        $method = new ReflectionMethod(Renderer::class, 'renderLayout');
        $units = [
            ['block' => ['id' => 1, 'type' => 'quote', 'enabled' => true, 'data' => ['text' => 'Q'], 'style' => []], 'grid' => ''],
            ['block' => ['id' => 2, 'type' => 'divider', 'enabled' => true, 'data' => [], 'style' => []], 'grid' => ''],
        ];
        $html = (string)$method->invoke($this->renderer, 'demo', '/nonexistent', [
            'theme' => ['skin' => 'demo'],
            'settings' => ['site.title' => 'My "site"'],
            'blocks' => [],
            'units' => $units,
            'adminMaintenanceBanner' => false,
        ]);
        $this->assertStringContainsString('data-theme="demo"', $html);
        $this->assertStringContainsString('data-title="My &quot;site&quot;"', $html);
        $this->assertStringContainsString('<blockquote class="demo-quote">Q</blockquote>', $html);
        $this->assertStringContainsString('<section class="demo-wrap">', $html);
        $this->assertStringContainsString('Hello from demo|booted', $html);
        $this->assertNull($this->renderer->site());
    }

    public function test_theme_site_reads_blocks_settings_and_options(): void
    {
        $site = new ThemeSite($this->renderer, 'demo', [
            'theme' => ['palette' => ['accent' => '#f00'], 'skin' => 'demo'],
            'settings' => ['site.locale' => 'it'],
            'units' => [
                ['block' => ['id' => 1, 'type' => 'hero']],
                ['block' => ['id' => 2, 'type' => 'links']],
                ['block' => ['id' => 3, 'type' => 'links']],
            ],
        ]);
        $this->assertSame([2, 3], array_column($site->blocksOfType('links'), 'id'));
        $this->assertSame(1, $site->firstBlock('hero')['id'] ?? null);
        $this->assertNull($site->firstBlock('podcast'));
        $this->assertSame('#f00', $site->option('palette.accent'));
        $this->assertSame('x', $site->option('palette.missing', 'x'));
        $this->assertSame('it', $site->locale());
        $this->assertSame('', $site->partial('missing'));
        $this->assertStringStartsWith('https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;700', $site->fontsHref(['Bad"Font', 'JetBrains+Mono:wght@400'], '400;700'));
        $this->assertStringNotContainsString('Bad', $site->fontsHref(['Bad"Font']));
    }

    public function test_theme_sanitizer_keeps_only_installed_skins(): void
    {
        $ref = new ReflectionClass(ThemeController::class);
        $controller = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('renderer')->setValue($controller, $this->renderer);
        $sanitize = new ReflectionMethod(ThemeController::class, 'sanitizeTheme');
        $this->assertSame('demo', $sanitize->invoke($controller, ['skin' => 'demo'])['skin'] ?? null);
        $this->assertSame('mosaic', $sanitize->invoke($controller, ['skin' => 'mosaic'])['skin'] ?? null);
        $this->assertArrayNotHasKey('skin', $sanitize->invoke($controller, ['skin' => 'broken']));
        $this->assertArrayNotHasKey('skin', $sanitize->invoke($controller, ['skin' => 'evil"}']));
        $this->assertArrayNotHasKey('skin', $sanitize->invoke($controller, ['skin' => ['demo']]));
    }

    public function test_mosaic_social_uses_custom_icon_image(): void
    {
        $html = $this->renderer->renderBaseBlock(['id' => 1, 'type' => 'social', 'data' => ['display' => 'icon_only', 'items' => [
            ['platform' => 'website', 'url' => 'https://example.com', 'icon_image' => '/uploads/m"a.png'],
            ['platform' => 'twitter', 'url' => 'https://x.com/a'],
            ['platform' => 'website', 'url' => 'https://e.com', 'icon_image' => 'javascript:alert(1)'],
        ]], 'style' => []], []);
        $this->assertSame(1, substr_count($html, 'class="m-social__img"'));
        $this->assertStringContainsString('--icon:url(&quot;/uploads/m%22a.png&quot;)', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertSame(2, substr_count($html, '<iconify-icon'));
    }

    public function test_draft_block_overrides_saved_data_for_preview(): void
    {
        $this->assertNull(PageController::parseDraft(['only' => 'x', 'draft' => '{"data":{}}']));
        $this->assertNull(PageController::parseDraft(['only' => '7', 'draft' => '{"style":{}}']));
        $this->assertNull(PageController::parseDraft(['only' => '7', 'draft' => ['data' => []]]));
        $draft = PageController::parseDraft(['only' => '7', 'draft' => '{"data":{"text":"New"},"style":"bad"}']);
        $this->assertSame(['id' => 7, 'data' => ['text' => 'New'], 'style' => []], $draft);
        $blocks = [['id' => 7, 'data' => ['text' => 'Old'], 'style' => ['accent' => 'red']], ['id' => 8, 'data' => ['text' => 'Keep'], 'style' => []]];
        $this->assertSame($blocks, $this->renderer->applyDraftBlock($blocks));
        $this->renderer->setDraftBlock($draft);
        $out = $this->renderer->applyDraftBlock($blocks);
        $this->assertSame(['text' => 'New'], $out[0]['data']);
        $this->assertSame([], $out[0]['style']);
        $this->assertSame($blocks[1], $out[1]);
    }
}
