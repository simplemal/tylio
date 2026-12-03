<?php
declare(strict_types=1);

namespace Tylio\Services;

final class ThemeSite
{
    public function __construct(
        private Renderer $renderer,
        private string $name,
        private array $vars,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function dir(): ?string
    {
        return $this->renderer->themeDir($this->name);
    }

    public function manifest(): array
    {
        return $this->renderer->installedThemes()[$this->name] ?? [];
    }

    public function renderer(): Renderer
    {
        return $this->renderer;
    }

    public function units(): array
    {
        return array_values(array_filter((array)($this->vars['units'] ?? []), 'is_array'));
    }

    public function blocks(): array
    {
        $out = [];
        foreach ($this->units() as $u) {
            if (is_array($u['block'] ?? null)) $out[] = $u['block'];
        }
        return $out;
    }

    public function blocksOfType(string $type): array
    {
        return array_values(array_filter($this->blocks(), static fn(array $b): bool => ($b['type'] ?? '') === $type));
    }

    public function firstBlock(string $type): ?array
    {
        return $this->blocksOfType($type)[0] ?? null;
    }

    public function settings(): array
    {
        return (array)($this->vars['settings'] ?? []);
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->renderer->settingsValue($this->settings(), $key, $default);
    }

    public function theme(): array
    {
        return (array)($this->vars['theme'] ?? []);
    }

    public function option(string $path, mixed $default = null): mixed
    {
        $node = $this->theme();
        foreach (explode('.', $path) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) return $default;
            $node = $node[$part];
        }
        return $node;
    }

    public function locale(): string
    {
        $locale = (string)$this->setting('site.locale', '');
        return $locale !== '' ? $locale : $this->renderer->i18n()->currentLocale();
    }

    public function t(string $key, array $vars = []): string
    {
        return $this->renderer->t($key, $vars);
    }

    public function e(mixed $value): string
    {
        return $this->renderer->escape($value);
    }

    public function url(string $url, string $fallback = '#'): string
    {
        return $this->renderer->safeUrl($url, $fallback);
    }

    public function markdown(string $md): string
    {
        return $this->renderer->markdown($md);
    }

    public function hasTemplate(string $type): bool
    {
        return $this->renderer->hasSkinTemplate($type, $this->name);
    }

    public function render(array $block): string
    {
        return $this->renderer->renderBlock($block, $this->theme());
    }

    public function renderBase(array $block): string
    {
        return $this->renderer->renderBaseBlock($block, $this->theme());
    }

    public function partial(string $name, array $vars = []): string
    {
        $path = $this->renderer->templatePath('partials/' . $name . '.php', $this->name);
        if ($path === null) return '';
        return Renderer::includeTemplate($path, $vars + $this->vars + ['site' => $this, 'renderer' => $this->renderer]);
    }

    public function head(): string
    {
        return $this->partial('theme_head');
    }

    public function adminBanner(): string
    {
        return $this->partial('maintenance_banner');
    }

    public function scripts(): string
    {
        return $this->partial('scripts');
    }

    public function cssVars(): string
    {
        return ':root{' . $this->renderer->themeCssVars($this->theme()) . '}';
    }

    public function fontsHref(array $extraFamilies = [], string $weights = '400;500;600;700'): string
    {
        $axis = ':wght@' . (preg_match('/^[0-9;]{1,40}$/', $weights) ? $weights : '400;500;600;700');
        $head = (string)$this->option('font.heading', 'Space Grotesk');
        $body = (string)$this->option('font.body', 'Space Grotesk');
        $families = [urlencode($head) . $axis];
        if (strcasecmp($head, $body) !== 0) $families[] = urlencode($body) . $axis;
        foreach ($extraFamilies as $f) {
            if (is_string($f) && preg_match('/^[A-Za-z0-9+]+(:[a-z,@0-9;.]+)?$/', $f)) $families[] = $f;
        }
        return 'https://fonts.googleapis.com/css2?family=' . implode('&family=', $families) . '&display=swap';
    }

    public function asset(string $file): string
    {
        $path = $this->renderer->templatePath($file, $this->name);
        return $path !== null ? (string)file_get_contents($path) : '';
    }
}
