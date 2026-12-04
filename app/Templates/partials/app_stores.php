<?php
/**
 * @var \Tylio\Services\Renderer $renderer
 * @var string $appStoreUrl
 * @var string $playStoreUrl
 */
?>
<?php if ($appStoreUrl !== '' || $playStoreUrl !== ''): ?>
          <div class="m-app__stores">
            <?php if ($appStoreUrl !== ''): ?>
              <a class="m-store" href="<?= $renderer->escape($appStoreUrl) ?>" target="_blank" rel="noopener" onclick="event.stopPropagation()">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M16.4 12.6c0-2.3 1.9-3.4 2-3.4-1.1-1.6-2.7-1.8-3.3-1.9-1.4-.1-2.7.8-3.5.8-.7 0-1.8-.8-3-.8-1.5 0-2.9.9-3.7 2.3-1.6 2.7-.4 6.7 1.1 8.9.8 1.1 1.6 2.3 2.8 2.2 1.1 0 1.6-.7 3-.7 1.4 0 1.8.7 3 .7 1.3 0 2.1-1.1 2.8-2.2.9-1.3 1.3-2.5 1.3-2.6-.1 0-2.5-1-2.5-3.3M14 5.4c.6-.7 1-1.7.9-2.7-.9.1-1.9.6-2.5 1.3-.5.6-1 1.6-.9 2.6 1 .1 2-.5 2.5-1.2"/></svg>
                <span>App Store</span>
              </a>
            <?php endif; ?>
            <?php if ($playStoreUrl !== ''): ?>
              <a class="m-store" href="<?= $renderer->escape($playStoreUrl) ?>" target="_blank" rel="noopener" onclick="event.stopPropagation()">
                <svg viewBox="0 0 24 24" fill="currentColor"><path d="M3.6 2.3C3.2 2.6 3 3.1 3 3.7v16.6c0 .6.2 1.1.6 1.4l9-9-9-9.4M14.3 13l2.5 2.5L5 21.7l9.3-8.7M14.3 11L5 2.3l11.8 6.2L14.3 11M21 12c0 .8-.4 1.5-1.1 1.9l-2.4 1.4-2.7-2.7L17.5 10l2.4 1.4c.7.4 1.1 1.1 1.1 1.6"/></svg>
                <span>Google Play</span>
              </a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
