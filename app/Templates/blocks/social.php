<?php
/**
 * @var \Tylio\Services\Renderer $renderer
 * @var array $data
 */
$items = $data['items'] ?? [];
$title = $data['title'] ?? '';
$display = $data['display'] ?? 'icon_platform';
// Pre-v0.3.2 stored align under data.align; v0.3.2+ uses the universal
// style.align widget. Read style first, fall back to data.align for
// legacy blocks. Three valid values now (left/center/right); the
// data-align attribute is bridged to the .m-tile--align-{x} class via
// CSS in public.css so the visual outcome matches either way.
$alignRaw = (string)($style['align'] ?? $data['align'] ?? 'left');
$align = in_array($alignRaw, ['center', 'right'], true) ? $alignRaw : 'left';

$map = require dirname(__DIR__) . '/partials/social_icons.php';

$onlyIcons = ($display === 'icon_only');
?>
<div class="m-social-wrap" data-align="<?= $renderer->escape($align) ?>">
<?php if ($title): ?><h3 class="<?= $renderer->titleClass($style) ?>"><?= $renderer->escape($title) ?></h3><?php endif; ?>
<div class="m-social" data-display="<?= $renderer->escape($display) ?>">
<?php foreach ($items as $it):
    $rawUrl = (string)($it['url'] ?? '');
    if ($rawUrl === '') continue;
    $platform = (string)($it['platform'] ?? 'other');
    [$iconName, $platformName] = $map[$platform] ?? $map['other'];
    $accountLabel = trim((string)($it['label'] ?? ''));
    $iconImage = strtr($renderer->safeUrl(trim((string)($it['icon_image'] ?? '')), ''), ['"' => '%22', '\\' => '%5C']);

    $showPlatform = in_array($display, ['icon_platform', 'icon_full'], true);
    $showAccount  = in_array($display, ['icon_account', 'icon_full'], true) && $accountLabel !== '';
    $textPieces = [];
    if ($showPlatform) $textPieces[] = $platformName;
    if ($showAccount)  $textPieces[] = $accountLabel;
    if ($display === 'icon_account' && !$showAccount) {
        // fallback: without a label, show the platform name
        $textPieces[] = $platformName;
    }
    $accessibleLabel = $accountLabel !== '' ? "$platformName · $accountLabel" : $platformName;

    // Pre-fix scheme: email/phone have dedicated schemes, anything else
    // MUST have http(s)://. Users often type "google.com" without the
    // protocol — previously safeUrl() silently dropped that. Now we auto-
    // prepend https:// so the link still shows up, no "mysterious
    // disappearing" social entries.
    $href = trim($rawUrl);
    if ($platform === 'email' && !str_starts_with($href, 'mailto:')) {
        $href = 'mailto:' . $href;
    } elseif ($platform === 'phone' && !str_starts_with($href, 'tel:')) {
        $href = 'tel:' . $href;
    } elseif ($href !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
        // No scheme at all → assume https://. The regex matches any
        // scheme (http:, https:, ftp:, …) so we don't wrongly pre-pend
        // when the user types e.g. "mailto:foo@bar" into a "website"
        // slot. Strip leading slashes to avoid "https:///example.com".
        $href = 'https://' . ltrim($href, '/');
    }
    $href = $renderer->safeUrl($href, '');
    if ($href === '') continue;

    // Bug fix: with platform=website + a display that includes the
    // platform name, multiple website entries all showed the same "Sito
    // web" label, indistinguishable. We use the domain instead (e.g.
    // "tylio.app", "github.com/user") so each entry is recognizable.
    if ($platform === 'website') {
        $host = parse_url($href, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $platformName = preg_replace('/^www\./i', '', $host) ?? $platformName;
        }
    }
?>
  <a class="m-social__a"
     href="<?= $renderer->escape($href) ?>"
     target="_blank" rel="noopener"
     aria-label="<?= $renderer->escape($accessibleLabel) ?>"
     title="<?= $renderer->escape($accessibleLabel) ?>">
    <?php if ($iconImage !== ''): ?>
    <span class="m-social__img" style="--icon:url(&quot;<?= $renderer->escape($iconImage) ?>&quot;)" aria-hidden="true"></span>
    <?php else: ?>
    <iconify-icon icon="<?= $renderer->escape($iconName) ?>" width="<?= $onlyIcons ? '20' : '18' ?>"></iconify-icon>
    <?php endif; ?>
    <?php if (!empty($textPieces)): ?>
      <span class="m-social__text"><?= $renderer->escape(implode(' · ', $textPieces)) ?></span>
    <?php endif; ?>
  </a>
<?php endforeach; ?>
</div>
</div>