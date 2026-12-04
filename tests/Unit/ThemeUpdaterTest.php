<?php
declare(strict_types=1);

namespace Tylio\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Tylio\Config;
use Tylio\Services\Renderer;
use Tylio\Services\ThemeUpdater;

final class ThemeUpdaterTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/tylio-theme-updater-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/themes/demo', 0755, true);
        mkdir($this->root . '/data', 0755, true);
        file_put_contents($this->root . '/themes/demo/theme.json', json_encode(['version' => '1.0.0', 'update_repo' => 'owner/demo-theme']));
        file_put_contents($this->root . '/themes/demo/layout.php', 'old');
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        rmdir($this->root);
    }

    public function test_is_newer_compares_versions_ignoring_leading_v(): void
    {
        $this->assertTrue(ThemeUpdater::isNewer('v1.1.0', '1.0.9'));
        $this->assertFalse(ThemeUpdater::isNewer('1.0.0', 'v1.0.0'));
        $this->assertFalse(ThemeUpdater::isNewer('0.9', '1.0'));
        $this->assertTrue(ThemeUpdater::isNewer('1.0.0', ''));
        $this->assertFalse(ThemeUpdater::isNewer('', '1.0.0'));
    }

    public function test_manifest_accepts_only_owner_slash_repo(): void
    {
        $this->assertSame('simplemal/tylio-theme-sections', Renderer::sanitizeManifest('x', ['update_repo' => 'simplemal/tylio-theme-sections'])['update_repo']);
        foreach (['simplemal', '../etc/passwd', 'a/b/c', '../x', 'a/..', 'https://github.com/a/b', 7] as $bad) {
            $this->assertSame('', Renderer::sanitizeManifest('x', ['update_repo' => $bad])['update_repo']);
        }
    }

    public function test_update_installs_package_and_reports_version(): void
    {
        $updater = $this->updater($this->package('1.2.0', 'owner/demo-theme'));
        $this->assertSame(['ok' => true, 'version' => '1.2.0'], $updater->update('demo'));
        $this->assertSame('new', file_get_contents($this->root . '/themes/demo/layout.php'));
        $this->assertDirectoryDoesNotExist($this->root . '/themes/.demo-previous');
        $this->assertSame([], array_values(array_diff(scandir($this->root . '/data/.theme-update-tmp') ?: [], ['.', '..'])));
    }

    public function test_update_rejects_package_from_another_repo(): void
    {
        $updater = $this->updater($this->package('1.2.0', 'someone/else'));
        $this->assertSame(['ok' => false, 'error' => 'invalid_package'], $updater->update('demo'));
        $this->assertSame('old', file_get_contents($this->root . '/themes/demo/layout.php'));
    }

    public function test_check_flags_outdated_themes(): void
    {
        $updater = $this->updater($this->package('1.2.0', 'owner/demo-theme'));
        $this->assertSame(['demo' => ['current' => '1.0.0', 'latest' => '1.2.0', 'outdated' => true, 'error' => null]], $updater->check());
    }

    public function test_unknown_theme_is_not_updatable(): void
    {
        $this->assertSame(['ok' => false, 'error' => 'not_updatable'], $this->updater('')->update('missing'));
    }

    private function package(string $version, string $repo): string
    {
        $src = $this->root . '/pkg/demo';
        mkdir($src, 0755, true);
        file_put_contents($src . '/theme.json', json_encode(['version' => $version, 'update_repo' => $repo]));
        file_put_contents($src . '/layout.php', 'new');
        $tar = $this->root . '/pkg/demo.tar';
        $phar = new \PharData($tar);
        $phar->buildFromDirectory($this->root . '/pkg', '#/demo/#');
        $phar->compress(\Phar::GZ);
        unset($phar);
        unlink($tar);
        return $tar . '.gz';
    }

    private function updater(string $archive): ThemeUpdater
    {
        $config = new Config($this->root);
        $ref = new ReflectionClass(Renderer::class);
        $renderer = $ref->newInstanceWithoutConstructor();
        $ref->getProperty('config')->setValue($renderer, $config);
        return new class($renderer, $config, $archive) extends ThemeUpdater {
            public function __construct(Renderer $renderer, Config $config, private string $archive)
            {
                parent::__construct($renderer, $config);
            }

            protected function latestRelease(string $repo): ?array
            {
                return ['version' => '1.2.0', 'asset_id' => 1];
            }

            protected function download(string $url, string $path): bool
            {
                return copy($this->archive, $path);
            }
        };
    }
}
