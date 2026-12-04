<?php
declare(strict_types=1);

namespace Tylio\Services;

use Tylio\Config;

class ThemeUpdater
{
    private const RELEASE_URL = 'https://api.github.com/repos/%s/releases/latest';
    private const ASSET_URL = 'https://api.github.com/repos/%s/releases/assets/%d';
    private const USER_AGENT = 'tylio-theme-updater/1.0';

    public function __construct(protected Renderer $renderer, protected Config $config) {}

    /**
     * @return array<string, array{current:string, latest:?string, outdated:bool, error:?string}>
     */
    public function check(): array
    {
        $out = [];
        foreach ($this->renderer->installedThemes() as $name => $manifest) {
            $repo = (string)($manifest['update_repo'] ?? '');
            if ($repo === '') continue;
            $release = $this->latestRelease($repo);
            $latest = $release['version'] ?? null;
            $out[$name] = [
                'current' => (string)$manifest['version'],
                'latest' => $latest,
                'outdated' => $latest !== null && self::isNewer($latest, (string)$manifest['version']),
                'error' => $release === null ? 'unreachable' : ($release['asset_id'] === null ? 'no_asset' : null),
            ];
        }
        return $out;
    }

    /**
     * @return array{ok:bool, version?:string, error?:string}
     */
    public function update(string $name): array
    {
        $manifest = $this->renderer->installedThemes()[$name] ?? null;
        $repo = (string)($manifest['update_repo'] ?? '');
        if ($manifest === null || $repo === '') return ['ok' => false, 'error' => 'not_updatable'];

        $themes = $this->renderer->themesDir();
        $target = $themes . '/' . $name;
        if (!is_writable($themes) || !is_writable($target)) return ['ok' => false, 'error' => 'not_writable'];

        $release = $this->latestRelease($repo);
        if ($release === null) return ['ok' => false, 'error' => 'unreachable'];
        if ($release['asset_id'] === null) return ['ok' => false, 'error' => 'no_asset'];

        $tmp = $this->tempDir();
        if ($tmp === null) return ['ok' => false, 'error' => 'temp_dir'];
        try {
            $archive = $tmp . '/theme.tar.gz';
            if (!$this->download(sprintf(self::ASSET_URL, $repo, $release['asset_id']), $archive)) {
                return ['ok' => false, 'error' => 'download_failed'];
            }
            $staging = $this->extract($archive, $tmp . '/staging');
            if ($staging === null) return ['ok' => false, 'error' => 'extract_failed'];
            $raw = json_decode((string)@file_get_contents($staging . '/theme.json'), true);
            if (!is_array($raw) || !is_file($staging . '/layout.php')) return ['ok' => false, 'error' => 'invalid_package'];
            $incoming = Renderer::sanitizeManifest($name, $raw);
            if ($incoming['update_repo'] !== $repo) return ['ok' => false, 'error' => 'invalid_package'];

            $previous = $themes . '/.' . $name . '-previous';
            $this->rmrf($previous);
            if (!@rename($target, $previous)) return ['ok' => false, 'error' => 'not_writable'];
            if (!$this->move($staging, $target)) {
                $this->rmrf($target);
                @rename($previous, $target);
                return ['ok' => false, 'error' => 'install_failed'];
            }
            $this->rmrf($previous);
            if (function_exists('opcache_reset')) @opcache_reset();
            return ['ok' => true, 'version' => $incoming['version']];
        } finally {
            $this->rmrf($tmp);
        }
    }

    public static function isNewer(string $candidate, string $current): bool
    {
        $a = ltrim(trim($candidate), 'vV');
        $b = ltrim(trim($current), 'vV');
        if ($a === '') return false;
        if ($b === '') return true;
        return version_compare($a, $b, '>');
    }

    /**
     * @return array{version:string, asset_id:?int}|null
     */
    protected function latestRelease(string $repo): ?array
    {
        $body = $this->request(sprintf(self::RELEASE_URL, $repo), 'application/vnd.github+json');
        if ($body === null) return null;
        $json = json_decode($body, true);
        if (!is_array($json) || !is_string($json['tag_name'] ?? null)) return null;
        $assetId = null;
        foreach (is_array($json['assets'] ?? null) ? $json['assets'] : [] as $asset) {
            if (is_array($asset) && is_string($asset['name'] ?? null) && str_ends_with($asset['name'], '.tar.gz') && is_int($asset['id'] ?? null)) {
                $assetId = $asset['id'];
                break;
            }
        }
        return ['version' => ltrim($json['tag_name'], 'vV'), 'asset_id' => $assetId];
    }

    protected function request(string $url, string $accept, ?string $saveTo = null): ?string
    {
        if (!function_exists('curl_init')) return null;
        $headers = ['Accept: ' . $accept, 'X-GitHub-Api-Version: 2022-11-28'];
        $token = trim((string)$this->config->get('THEMES_GITHUB_TOKEN', ''));
        if ($token !== '') $headers[] = 'Authorization: Bearer ' . $token;
        $out = $saveTo !== null ? @fopen($saveTo, 'wb') : null;
        if ($out === false) return null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $out !== null ? 120 : 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FAILONERROR => true,
        ]);
        if ($out !== null) {
            curl_setopt($ch, CURLOPT_FILE, $out);
        } else {
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        }
        $result = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($out !== null) fclose($out);
        if ($result === false || $code >= 400) return null;
        return $out !== null ? '' : (string)$result;
    }

    protected function download(string $url, string $path): bool
    {
        return $this->request($url, 'application/octet-stream', $path) !== null && is_file($path) && filesize($path) > 0;
    }

    protected function extract(string $archive, string $dir): ?string
    {
        if (!@mkdir($dir, 0750, true)) return null;
        try {
            (new \PharData($archive))->extractTo($dir, null, true);
        } catch (\Throwable) {
            return null;
        }
        $entries = array_values(array_filter(scandir($dir) ?: [], static fn(string $n): bool => $n !== '.' && $n !== '..' && !str_starts_with($n, '._')));
        if (count($entries) === 1 && is_dir($dir . '/' . $entries[0])) {
            return $dir . '/' . $entries[0];
        }
        return $dir;
    }

    protected function move(string $src, string $dst): bool
    {
        if (@rename($src, $dst)) return true;
        if (!@mkdir($dst, 0755, true)) return false;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        $len = strlen($src) + 1;
        foreach ($it as $file) {
            $path = $dst . '/' . substr($file->getPathname(), $len);
            if ($file->isDir()) {
                if (!is_dir($path) && !@mkdir($path, 0755, true)) return false;
            } elseif (!@copy($file->getPathname(), $path)) {
                return false;
            }
        }
        return is_file($dst . '/theme.json');
    }

    protected function tempDir(): ?string
    {
        $dir = $this->config->path('data/.theme-update-tmp/' . bin2hex(random_bytes(6)));
        return @mkdir($dir, 0750, true) ? $dir : null;
    }

    protected function rmrf(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) return;
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $this->rmrf($path . '/' . $entry);
        }
        @rmdir($path);
    }
}
