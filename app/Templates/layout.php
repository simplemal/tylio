<?php
/**
 * @var \Tylio\Services\Renderer $renderer
 * @var array $theme
 * @var array $settings
 * @var array $blocks
 * @var string $appUrl
 * @var bool $adminMaintenanceBanner injected by Renderer.renderPage when
 *   the logged-in admin is previewing the live site during maintenance.
 *   Optional — defaults to false for callers that don't set it (static
 *   export, preview routes, …).
 */
$adminMaintenanceBanner = $adminMaintenanceBanner ?? false;
require __DIR__ . '/partials/meta_vars.php';
$cssPath = __DIR__ . '/public.css';
$css = file_exists($cssPath) ? file_get_contents($cssPath) : '';
$themeVars = $renderer->themeCssVars($theme);
$fontHead = $theme['font']['heading'] ?? 'Fraunces';
$fontBody = $theme['font']['body'] ?? 'Inter';
// Generic @wght spec (compatible with any Google Font, variable or static).
// We no longer request `opsz` — it was Fraunces-specific and broke other
// fonts like Space Grotesk.
$wghtAxis = ':wght@400;500;600;700';
$families = [urlencode($fontHead) . $wghtAxis];
if (strcasecmp($fontHead, $fontBody) !== 0) {
    $families[] = urlencode($fontBody) . $wghtAxis;
}
$fontParam = 'family=' . implode('&family=', $families);
?><!doctype html>
<html lang="<?= $renderer->escape($locale) ?>" data-theme-mode="<?= $renderer->escape($theme['mode'] ?? 'auto') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<?php require __DIR__ . '/partials/head_meta.php'; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?<?= $fontParam ?>&display=swap" rel="stylesheet">
<script src="https://code.iconify.design/iconify-icon/2.1.0/iconify-icon.min.js" defer></script>
<style id="tylio-theme">:root{<?= $themeVars ?>}</style>
<style id="tylio-css"><?= $css ?></style>

<?php require __DIR__ . '/partials/jsonld.php'; ?>
</head>
<?php
$tileStyle = $theme['tile']['style'] ?? 'solid';
$tileOpacity = (float)($theme['tile']['opacity'] ?? 0.7);
// "card" = the page deserves a single perimeter shadow (visually opaque tiles)
$tileCard = (
    $tileStyle === 'solid'
    || $tileStyle === 'glass'
    || ($tileStyle === 'transparent' && $tileOpacity >= 0.95)
);
?>
<body class="m-body"
      data-bg-pattern="<?= $renderer->escape($theme['background']['pattern'] ?? 'mosaic') ?>"
      data-tile-style="<?= $renderer->escape($tileStyle) ?>"
      data-tile-flush="<?= ((float)($theme['tile']['gap'] ?? 14) <= 0) ? '1' : '0' ?>"
      data-tile-card="<?= $tileCard ? '1' : '0' ?>"
      data-mobile-spacing="<?= ($theme['tile']['mobile_spacing'] ?? 'desktop') === 'minimal' ? 'minimal' : 'desktop' ?>">
<?php require __DIR__ . '/partials/maintenance_banner.php'; ?>
  <div class="m-bg" aria-hidden="true">
    <div class="m-bg__pattern"></div>
  </div>

  <main class="m-mosaic" id="m-mosaic">
    <?php foreach ($units as $u):
        $block = $u['block'];
        // Tiles inside a group always behave as 1-column children:
        // their declared `full` span is ignored because the group's
        // column already constrains them. Top-level tiles use their
        // normal span (driven by `m-tile--span2` for full tiles).
        $span = !empty($block['parent_id']) ? 1 : $renderer->blockSpan($block);
        $disabledClass = $block['enabled'] ? '' : ' is-disabled';
        $orphanClass = !empty($block['__orphan']) ? ' m-tile--orphan' : '';
        // Per-block "No background" override: removes the tile's bg/border/shadow
        // ignoring the theme's tile-style. Set on block.style.no_bg.
        $noBgClass = !empty($block['style']['no_bg']) ? ' m-tile--no-bg' : '';
        // Per-block content alignment override. Default 'left' is not
        // persisted in style — so no class for left. center/right add
        // .m-tile--align-{x}. The actual CSS effect is block-type-aware:
        // some blocks (hero/social) have their own grid-level handling
        // that reads the class, others just apply text-align to their
        // own content.
        $alignRaw = $block['style']['align'] ?? '';
        $alignClass = ($alignRaw === 'center' || $alignRaw === 'right')
            ? ' m-tile--align-' . $alignRaw : '';
        // Grid placement: when the page contains groups, the planner emits
        // a `--ga` custom property (a `grid-area` shorthand) so .m-tile's
        // CSS rule can read it. Mobile resets `grid-area: auto` via media
        // query, falling back to natural document order.
        $gridStyle = !empty($u['grid']) ? ' style="' . $renderer->escape($u['grid']) . '"' : '';
    ?>
      <section class="m-tile m-tile--span<?= $span ?> m-tile--<?= $renderer->escape($block['type']) ?><?= $disabledClass ?><?= $orphanClass ?><?= $noBgClass ?><?= $alignClass ?>" data-block-id="<?= (int)$block['id'] ?>" data-block-type="<?= $renderer->escape($block['type']) ?>"<?= $gridStyle ?>>
        <?= $renderer->renderBlock($block, $theme) ?>
      </section>
    <?php endforeach; ?>

    <?php if (empty($units)): ?>
      <section class="m-tile m-tile--span2 m-tile--empty">
        <h1 class="m-empty-title"><?= $renderer->t('public.empty.title') /* contains <em> */ ?></h1>
        <p class="m-empty-msg"><?= $renderer->escape($renderer->t('public.empty.message')) ?></p>
      </section>
    <?php endif; ?>
  </main>

<?php require __DIR__ . '/partials/scripts.php'; ?>
</body>
</html>
