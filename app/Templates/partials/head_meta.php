<?php
// theme-color: paints the address bar of Safari (and equivalents on
// Chrome Android, Edge, Firefox mobile) with the theme background color.
// When the background is a PHOTO, the bg color is almost always hidden:
// in that case we fall back to `surface` (tile color), which stays
// visible in the borders and between tiles. The regex only allows hex
// formats (#RGB / #RRGGBB / #RRGGBBAA) to prevent injection.
$_themeColor = ($theme['background']['pattern'] ?? '') === 'image'
    ? ($theme['palette']['surface'] ?? '#1a1612')
    : ($theme['palette']['bg'] ?? '#0f0d0a');
if (!preg_match('/^#[0-9a-f]{3,8}$/i', (string)$_themeColor)) $_themeColor = '#0f0d0a';
?>
<meta name="theme-color" content="<?= $renderer->escape($_themeColor) ?>">
<title><?php if ($pageTitle !== ''): ?><?= $renderer->escape($pageTitle) ?> — <?= $renderer->escape($siteTitle) ?><?php else: ?><?= $renderer->escape($siteTitle) ?><?= $siteTagline ? ' — ' . $renderer->escape($siteTagline) : '' ?><?php endif; ?></title>
<meta name="description" content="<?= $renderer->escape($siteDescription) ?>">
<?php if ($author): ?><meta name="author" content="<?= $renderer->escape($author) ?>"><?php endif; ?>
<?php if ($canonical): ?><link rel="canonical" href="<?= $renderer->escape($canonical . $pagePath) ?>"><?php endif; ?>
<meta name="robots" content="<?= $indexable ? 'index, follow' : 'noindex, nofollow' ?>">

<meta property="og:title" content="<?= $renderer->escape($pageTitle !== '' ? $pageTitle : $siteTitle) ?>">
<meta property="og:description" content="<?= $renderer->escape($siteDescription) ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="<?= $renderer->escape(str_replace('-', '_', $locale)) ?>_<?= strtoupper(substr($locale, 0, 2)) ?>">
<?php if ($canonical): ?><meta property="og:url" content="<?= $renderer->escape($canonical . $pagePath) ?>"><?php endif; ?>
<?php if ($siteTitle): ?><meta property="og:site_name" content="<?= $renderer->escape($siteTitle) ?>"><?php endif; ?>
<?php if ($ogImageAbs): ?>
<meta property="og:image" content="<?= $renderer->escape($ogImageAbs) ?>">
<?php if ($ogImageSized): ?>
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<?php endif; ?>
<?php endif; ?>

<meta name="twitter:card" content="<?= $ogImage ? 'summary_large_image' : 'summary' ?>">
<meta name="twitter:title" content="<?= $renderer->escape($pageTitle !== '' ? $pageTitle : $siteTitle) ?>">
<meta name="twitter:description" content="<?= $renderer->escape($siteDescription) ?>">
<?php if ($ogImageAbs): ?><meta name="twitter:image" content="<?= $renderer->escape($ogImageAbs) ?>"><?php endif; ?>
<?php if ($twitterHandle): ?>
<meta name="twitter:site" content="<?= $renderer->escape($twitterHandle) ?>">
<meta name="twitter:creator" content="<?= $renderer->escape($twitterHandle) ?>">
<?php endif; ?>
<?php if ($hasFavicon):
    $v = $renderer->escape($faviconVersion);
?>
<link rel="icon" type="image/png" sizes="32x32" href="<?= $faviconBase ?>/icon-32.png?v=<?= $v ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?= $faviconBase ?>/icon-192.png?v=<?= $v ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?= $faviconBase ?>/icon-180.png?v=<?= $v ?>">
<?php else: ?>
<link rel="icon" type="image/svg+xml" href="/logo.svg?v=<?= TYLIO_BUILD ?>">
<?php endif; ?>
<link rel="manifest" href="/manifest.webmanifest">
