  <script>(()=>{const r=document.documentElement,f=()=>r.style.setProperty('--pz-sb',Math.max(0,window.innerWidth-r.clientWidth)+'px');f();if(window.ResizeObserver)new ResizeObserver(f).observe(r);else window.addEventListener('resize',f)})()</script>
  <script>
    // ===== Live preview: receive the theme from the admin via postMessage =====
    // Used by the iframe in the Theme editor: no reload needed.
    // SECURITY: messages from origins other than ours are ignored. Without
    // this check, a page that embeds the iframe could inject arbitrary CSS
    // variables. Whitelist of allowed `--*` keys + string-only values (no
    // objects, no functions).
    (() => {
      const SELF_ORIGIN = window.location.origin;
      const ALLOWED_VAR_PREFIX = '--';
      const ALLOWED_BG_PATTERN = /^[a-z][a-z0-9-]{0,30}$/;
      const ALLOWED_TILE_STYLE = /^(solid|transparent|glass)$/;
      const ALLOWED_MOBILE_SPACING = /^(desktop|minimal)$/;
      const VAR_VALUE_MAX = 200; // anti-blob threshold
      // STRICT whitelist for font names: ASCII letters, digits and spaces.
      // Without this regex a same-origin attacker could inject " into the
      // href and reach arbitrary Google Fonts URLs; with the regex the
      // name is then url-encoded and used in a fixed href shape.
      const ALLOWED_FONT_NAME = /^[A-Za-z0-9 ]{1,60}$/;
      const FONT_AXIS = ':wght@400;500;600;700';

      function ensureGoogleFont(name) {
        if (typeof name !== 'string' || !ALLOWED_FONT_NAME.test(name)) return;
        // Already loaded? Avoid duplicates. Unique data-attribute per name.
        const sel = 'link[data-tylio-font="' + CSS.escape(name) + '"]';
        if (document.head.querySelector(sel)) return;
        const family = encodeURIComponent(name).replace(/%20/g, '+');
        const href = 'https://fonts.googleapis.com/css2?family=' + family + FONT_AXIS + '&display=swap';
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = href;
        link.setAttribute('data-tylio-font', name);
        document.head.appendChild(link);
      }

      window.addEventListener('message', (e) => {
        if (e.origin !== SELF_ORIGIN) return;          // ← origin check
        const m = e?.data;
        if (!m || m.type !== 'tylio:applyTheme' || !m.vars) return;
        const root = document.documentElement.style;
        for (const [k, v] of Object.entries(m.vars)) {
          if (typeof k !== 'string' || !k.startsWith(ALLOWED_VAR_PREFIX)) continue;
          if (typeof v !== 'string' || v.length > VAR_VALUE_MAX) continue;
          root.setProperty(k, v);
        }
        // Dynamic fonts: append a Google Fonts <link> for the chosen fonts
        // if not already present. Name validated via ALLOWED_FONT_NAME.
        if (m.fonts && typeof m.fonts === 'object') {
          ensureGoogleFont(m.fonts.heading);
          ensureGoogleFont(m.fonts.body);
        }
        if (typeof m.bgPattern === 'string' && ALLOWED_BG_PATTERN.test(m.bgPattern)) {
          document.body.setAttribute('data-bg-pattern', m.bgPattern);
        }
        if (typeof m.tileStyle === 'string' && ALLOWED_TILE_STYLE.test(m.tileStyle)) {
          document.body.setAttribute('data-tile-style', m.tileStyle);
        }
        if (typeof m.tileFlush !== 'undefined') document.body.setAttribute('data-tile-flush', m.tileFlush ? '1' : '0');
        if (typeof m.tileCard !== 'undefined') document.body.setAttribute('data-tile-card', m.tileCard ? '1' : '0');
        if (typeof m.mobileSpacing === 'string' && ALLOWED_MOBILE_SPACING.test(m.mobileSpacing)) {
          document.body.setAttribute('data-mobile-spacing', m.mobileSpacing);
        }
      });
      // Signal the parent we're ready to receive — same-origin only.
      try { window.parent && window.parent.postMessage({ type: 'tylio:previewReady' }, SELF_ORIGIN); } catch (_) { /* noop */ }
    })();
  </script>
  <script>
    // Simple lightbox (gallery) + small enhancements (no framework)
    (() => {
      const lb = document.createElement('div');
      lb.className = 'm-lightbox';
      lb.innerHTML = '<button class="m-lightbox__close" aria-label="<?= $renderer->escape($renderer->t('public.lightbox.close')) ?>">×</button><img alt="">';
      document.body.appendChild(lb);
      const img = lb.querySelector('img');
      const close = () => lb.classList.remove('is-open');
      lb.addEventListener('click', e => { if (e.target === lb || e.target.classList.contains('m-lightbox__close')) close(); });
      document.addEventListener('keydown', e => { if (e.key === 'Escape') close(); });
      document.querySelectorAll('[data-lightbox]').forEach(el => {
        el.addEventListener('click', e => {
          e.preventDefault();
          img.src = el.getAttribute('data-lightbox');
          img.alt = el.getAttribute('data-alt') || '';
          lb.classList.add('is-open');
        });
      });

      // Reveal on scroll
      const io = new IntersectionObserver(entries => {
        for (const ent of entries) if (ent.isIntersecting) {
          ent.target.classList.add('is-revealed');
          io.unobserve(ent.target);
        }
      }, { threshold: 0.05 });
      document.querySelectorAll('.m-tile').forEach(t => io.observe(t));
    })();
  </script>
  <script>
    // Click tracking: every <a> inside a tile fires a beacon with the
    // block_id so the dashboard can show "most-clicked tiles". sendBeacon
    // is asynchronous and doesn't block navigation (it even fires after
    // the browser has started unloading the page).
    (() => {
      if (!('sendBeacon' in navigator)) return;
      document.addEventListener('click', (e) => {
        const a = e.target instanceof Element ? e.target.closest('a[href]') : null;
        if (!a) return;
        const tile = a.closest('[data-block-id]');
        if (!tile) return;
        const blockId = parseInt(tile.getAttribute('data-block-id'), 10);
        if (!blockId) return;
        try {
          const blob = new Blob([JSON.stringify({ block_id: blockId })], { type: 'application/json' });
          navigator.sendBeacon('/track-click', blob);
        } catch (_) { /* graceful: no JS = no tracking, OK */ }
      }, { capture: true });
    })();
  </script>
