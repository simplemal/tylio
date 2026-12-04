<?php
/**
 * @var \Tylio\Services\Renderer $renderer
 * @var array $data
 */
$items = $data['items'] ?? [];
$title = $data['title'] ?? '';
$subtitle = $data['subtitle'] ?? '';
$cols = $data['columns'] ?? '2';
?>
<div class="m-apps">
  <?php if ($title || $subtitle): ?>
  <div class="m-apps__head">
    <div>
      <?php if ($title): ?><h2 class="<?= $renderer->titleClass($style) ?>"><?= $renderer->escape($title) ?></h2><?php endif; ?>
      <?php if ($subtitle): ?><p class="m-muted m-block__subtitle"><?= $renderer->escape($subtitle) ?></p><?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
  <div class="m-apps__grid" data-cols="<?= $renderer->escape($cols) ?>">
  <?php foreach ($items as $app):
      $name = (string)($app['name'] ?? '');
      if ($name === '') continue;
      // Validated as a CSS color (hex/rgb). null when unparseable →
      // prevents CSS injection.
      $accent = $renderer->cssColor((string)($app['accent'] ?? ''));
      $pageSlug = \Tylio\Services\Renderer::projectSlug($app);
      $appUrl = $pageSlug !== '' ? '/' . $pageSlug : $renderer->safeUrl((string)($app['url'] ?? ''), '');
      $hasUrl = $appUrl !== '';
      // Tag: a single-string text field, but we support multiple
      // comma-separated tags so the user can type "web, open source,
      // design" and see them as distinct badges. Trim + dedupe + max 4
      // to avoid saturating the card.
      $tagsRaw = strip_tags((string)($app['tag'] ?? ''));
      $tags = array_values(array_unique(array_filter(array_map(
          static fn($t) => trim($t),
          explode(',', $tagsRaw)
      ), static fn($t) => $t !== '')));
      $tags = array_slice($tags, 0, 4);
      // Inline: --app-accent + --app-accent-fg (auto WCAG-contrast text on the badge)
      $styleParts = [];
      if ($accent !== null) {
          $styleParts[] = '--app-accent:' . $accent;
          $styleParts[] = '--app-accent-fg:' . $renderer->contrastFg($accent);
      }
      $accentStyle = $styleParts ? ' style="' . $renderer->escape(implode(';', $styleParts)) . '"' : '';
      $appStoreUrl = $renderer->safeUrl((string)($app['app_store'] ?? ''), '');
      $playStoreUrl = $renderer->safeUrl((string)($app['play_store'] ?? ''), '');
  ?>
    <?= $hasUrl ? '<a' : '<div' ?> class="m-app"<?= $accentStyle ?><?= $hasUrl ? ' href="' . $renderer->escape($appUrl) . '"' . ($pageSlug === '' ? ' target="_blank" rel="noopener"' : '') : '' ?>>
      <?php if (!empty($app['cover_image'])): ?>
        <img class="m-app__cover" src="<?= $renderer->escape($app['cover_image']) ?>" alt="" aria-hidden="true" loading="lazy">
      <?php endif; ?>
      <div class="m-app__inner">
        <?php if ($tags): ?>
          <div class="m-app__tags">
            <?php foreach ($tags as $t): ?>
              <span class="m-app__tag"><?= $renderer->escape($t) ?></span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <div class="m-app__head">
          <?php if (!empty($app['icon_image'])): ?>
            <img class="m-app__icon" src="<?= $renderer->escape($app['icon_image']) ?>" alt="" loading="lazy">
          <?php endif; ?>
          <div>
            <h3 class="m-app__name"><?= $renderer->escape($name) ?></h3>
            <?php if (!empty($app['tagline'])): ?>
              <p class="m-app__tagline"><?= $renderer->escape($app['tagline']) ?></p>
            <?php endif; ?>
          </div>
        </div>
        <?php if (!empty($app['description'])): ?>
          <p class="m-app__desc"><?= $renderer->escape($app['description']) ?></p>
        <?php endif; ?>
        <?php require dirname(__DIR__) . '/partials/app_stores.php'; ?>
      </div>
    <?= $hasUrl ? '</a>' : '</div>' ?>
  <?php endforeach; ?>
  </div>
</div>
