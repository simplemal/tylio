<?php
declare(strict_types=1);

use Tylio\Services\DB;
use Tylio\Services\PageContent;
use Tylio\Services\Renderer;

return function (PDO $pdo, DB $db): void {
    $columns = array_column($db->all('PRAGMA table_info(blocks)'), 'name');
    $scoped = in_array('tenant_id', $columns, true);
    $settingsScoped = in_array('tenant_id', array_column($db->all('PRAGMA table_info(settings)'), 'name'), true);
    $usedSlugs = [];
    $visitLabel = static function (int $tenant) use ($db, $settingsScoped): string {
        $row = $settingsScoped
            ? $db->one("SELECT value FROM settings WHERE key = 'site.locale' AND tenant_id = ?", [$tenant])
            : $db->one("SELECT value FROM settings WHERE key = 'site.locale'");
        $locale = $row ? (string)json_decode((string)$row['value'], true) : '';
        return str_starts_with($locale, 'en') ? 'Visit website' : 'Visita il sito';
    };

    foreach ($db->all("SELECT * FROM blocks WHERE type = 'apps' ORDER BY id") as $row) {
        $data = json_decode((string)$row['data'], true);
        if (!is_array($data) || !is_array($data['items'] ?? null)) continue;
        $tenant = $scoped ? (int)$row['tenant_id'] : 0;
        $changed = false;
        foreach ($data['items'] as $i => $item) {
            if (!is_array($item) || !(array_key_exists('page', $item) || array_key_exists('slug', $item) || array_key_exists('page_body', $item))) continue;
            $slug = Renderer::pageSlug($item['slug'] ?? '');
            if (!empty($item['page']) && $slug !== '' && !isset($usedSlugs[$tenant][$slug])) {
                $usedSlugs[$tenant][$slug] = true;
                $page = [
                    'title' => trim((string)($item['name'] ?? '')),
                    'slug' => $slug,
                    'description' => trim((string)($item['tagline'] ?? '')),
                    'image' => trim((string)($item['cover_image'] ?? '')),
                    'content' => PageContent::fromLegacyProject($item, ['visit' => $visitLabel($tenant)]),
                ];
                $values = [
                    'type' => 'page',
                    'position' => 0,
                    'enabled' => 1,
                    'data' => json_encode($page, JSON_UNESCAPED_UNICODE),
                    'style' => '{}',
                ];
                if ($scoped) $values['tenant_id'] = $tenant;
                $item['page_id'] = $db->insert('blocks', $values);
            }
            unset($item['page'], $item['slug'], $item['page_body']);
            $data['items'][$i] = $item;
            $changed = true;
        }
        if ($changed) {
            $db->update('blocks', ['data' => json_encode($data, JSON_UNESCAPED_UNICODE)], 'id = :id', ['id' => (int)$row['id']]);
        }
    }
};
