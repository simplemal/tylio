<?php
/**
 * @var \Tylio\Services\Renderer $renderer
 * @var array $data
 * @var \Tylio\Services\ThemeSite $site
 */
$name = trim((string)($data['name'] ?? ''));
$tagline = trim((string)($data['tagline'] ?? ''));
$description = trim((string)($data['description'] ?? ''));
$body = trim((string)($data['page_body'] ?? ''));
$cover = $renderer->safeUrl(trim((string)($data['cover_image'] ?? '')), '');
$icon = $renderer->safeUrl(trim((string)($data['icon_image'] ?? '')), '');
$url = $renderer->safeUrl((string)($data['url'] ?? ''), '');
$appStoreUrl = $renderer->safeUrl((string)($data['app_store'] ?? ''), '');
$playStoreUrl = $renderer->safeUrl((string)($data['play_store'] ?? ''), '');
$accent = $renderer->cssColor((string)($data['accent'] ?? ''));
$tags = array_slice(array_values(array_unique(array_filter(array_map('trim', explode(',', strip_tags((string)($data['tag'] ?? '')))), static fn($t) => $t !== ''))), 0, 4);
$siteTitle = (string)$renderer->settingsValue($site->settings(), 'site.title', '');
$accentStyle = $accent !== null ? ' style="' . $renderer->escape('--app-accent:' . $accent . ';--app-accent-fg:' . $renderer->contrastFg($accent)) . '"' : '';
?>
<article class="m-project"<?= $accentStyle ?>>
  <a class="m-project__back" href="/">← <?= $renderer->escape($renderer->t('public.project.back', ['site' => $siteTitle !== '' ? $siteTitle : 'home'])) ?></a>
  <?php if ($tags): ?>
    <div class="m-app__tags">
      <?php foreach ($tags as $t): ?><span class="m-app__tag"><?= $renderer->escape($t) ?></span><?php endforeach; ?>
    </div>
  <?php endif; ?>
  <header class="m-app__head m-project__head">
    <?php if ($icon !== ''): ?><img class="m-app__icon" src="<?= $renderer->escape($icon) ?>" alt=""><?php endif; ?>
    <div>
      <h1 class="m-project__name"><?= $renderer->escape($name) ?></h1>
      <?php if ($tagline !== ''): ?><p class="m-app__tagline"><?= $renderer->escape($tagline) ?></p><?php endif; ?>
    </div>
  </header>
  <?php if ($cover !== ''): ?><img class="m-project__cover" src="<?= $renderer->escape($cover) ?>" alt=""><?php endif; ?>
  <?php if ($body !== ''): ?>
    <div class="m-project__body m-md"><?= $renderer->markdown($body) ?></div>
  <?php elseif ($description !== ''): ?>
    <p class="m-project__body"><?= $renderer->escape($description) ?></p>
  <?php endif; ?>
  <?php if ($url !== '' || $appStoreUrl !== '' || $playStoreUrl !== ''): ?>
    <div class="m-project__links">
      <?php if ($url !== ''): ?><a class="m-store" href="<?= $renderer->escape($url) ?>" target="_blank" rel="noopener"><span><?= $renderer->escape($renderer->t('public.project.visit')) ?></span></a><?php endif; ?>
      <?php require dirname(__DIR__) . '/partials/app_stores.php'; ?>
    </div>
  <?php endif; ?>
</article>
