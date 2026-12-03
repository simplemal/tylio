<?php
// Structured JSON-LD (Person/WebSite) for Google rich results.
$jsonLd = ['@context' => 'https://schema.org'];
if ($author) {
    $jsonLd['@graph'][] = [
        '@type' => 'Person',
        'name' => $author,
        'url' => $canonical ?: null,
        'image' => $ogImage ?: null,
        'sameAs' => [],   // socials will be added if present via blocks (future iteration)
    ];
}
if ($siteTitle && $canonical) {
    $jsonLd['@graph'][] = [
        '@type' => 'WebSite',
        'name' => $siteTitle,
        'description' => $siteDescription,
        'url' => $canonical . '/',
        'inLanguage' => $locale,
    ];
}
if (!empty($jsonLd['@graph'])):
    // cleanup: remove null/empty keys from the output
    $cleanGraph = array_map(static function ($item) {
        return array_filter($item, static fn($v) => $v !== null && $v !== '' && $v !== []);
    }, $jsonLd['@graph']);
    $jsonLd['@graph'] = $cleanGraph;
?>
<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
<?php endif; ?>
