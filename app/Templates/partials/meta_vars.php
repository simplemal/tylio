<?php
$siteTitle = $renderer->settingsValue($settings, 'site.title', 'tylio');
$siteTagline = $renderer->settingsValue($settings, 'site.tagline', '');
$siteDescription = $renderer->settingsValue($settings, 'site.description', '');
// Public locale: explicit `settings.site.locale` wins; otherwise we use
// whatever I18n negotiated for this render (Accept-Language → default).
$locale = (string)$renderer->settingsValue($settings, 'site.locale', '');
if ($locale === '') $locale = $renderer->i18n()->currentLocale();
$author = $renderer->settingsValue($settings, 'site.author', '');
$ogImage = (string)$renderer->settingsValue($settings, 'seo.og_image', '');
$faviconVersion = (string)$renderer->settingsValue($settings, 'seo.favicon', '');
$faviconBase = '/favicons';
$hasFavicon = $faviconVersion !== '' && file_exists(dirname(__DIR__, 3) . '/favicons/icon-32.png');

// SEO extra
$canonical = trim((string)$renderer->settingsValue($settings, 'seo.canonical_url', ''));
if ($canonical === '') $canonical = $appUrl;
$canonical = rtrim($canonical, '/');
$ogImageAbs = $ogImage;
if ($ogImageAbs !== '' && !preg_match('#^https?://#i', $ogImageAbs)) {
    $ogImageAbs = $canonical . '/' . ltrim($ogImageAbs, '/');
}
$indexable = $renderer->settingsValue($settings, 'seo.robots_index', true);
$twitterHandle = trim((string)$renderer->settingsValue($settings, 'seo.twitter_handle', ''));
if ($twitterHandle && $twitterHandle[0] !== '@') $twitterHandle = '@' . ltrim($twitterHandle, '@');

$siteDescriptionBase = $siteDescription;
$siteImageAbs = $ogImageAbs;
$pageTitle = '';
$ogImageSized = true;
$pagePath = '/';
if (isset($page) && is_array($page)) {
    $pageTitle = trim((string)($page['title'] ?? ''));
    $pagePath = '/' . ltrim((string)($page['path'] ?? ''), '/');
    $pageDescription = trim((string)($page['description'] ?? ''));
    if ($pageDescription !== '') $siteDescription = $pageDescription;
    if (!empty($page['noindex'])) $indexable = false;
    $pageImage = trim((string)($page['image'] ?? ''));
    if ($pageImage !== '') {
        $ogImage = $pageImage;
        $ogImageSized = false;
        $ogImageAbs = preg_match('#^https?://#i', $pageImage) ? $pageImage : $canonical . '/' . ltrim($pageImage, '/');
    }
}
