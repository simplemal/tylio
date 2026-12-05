<?php
/**
 * @var \Tylio\Services\Renderer $renderer
 * @var array $data
 * @var \Tylio\Services\ThemeSite $site
 */
$title = trim((string)($data['title'] ?? ''));
$siteTitle = (string)$renderer->settingsValue($site->settings(), 'site.title', '');
$body = $renderer->pageContent($data['content'] ?? []);
if (\Tylio\Services\PageContent::visualBlock($data['content'] ?? []) !== null && $body !== ''):
?>
<article class="m-page m-page--visual"><?= $body ?></article>
<?php return; endif; ?>
<article class="m-page">
  <a class="m-page__back" href="/">← <?= $renderer->escape($renderer->t('public.project.back', ['site' => $siteTitle !== '' ? $siteTitle : 'home'])) ?></a>
  <?php if ($body !== ''): ?>
    <?= $body ?>
  <?php elseif ($title !== ''): ?>
    <h1 class="m-page__title"><?= $renderer->escape($title) ?></h1>
  <?php endif; ?>
</article>
