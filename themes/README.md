# Themes

Drop a theme folder here to give the public page a different layout. The built-in **Mosaic** layout needs no folder; every other theme lives in `themes/<name>/` and shows up in Admin → Theme → Layout once installed.

Everything in this directory except this README is ignored by git, left out of release tarballs and preserved by the in-app updater, so your themes survive updates and stay private unless you publish them yourself.

## Folder layout

```
themes/<name>/            name: lowercase letters, digits, underscore
├── theme.json            required — manifest
├── layout.php            required — full page layout
├── functions.php         optional — loaded once before rendering (classes, helpers)
├── blocks/<type>.php     optional — per-block templates (fallback: core template)
├── partials/<name>.php   optional — reusable pieces, also overrides core partials
├── locales/<lang>.php    optional — `return ['key' => 'text', …];` merged into translations
└── *.css, *.js           optional — read with `$site->asset()`
```

## theme.json

```json
{
  "label": { "en": "My theme", "it": "Il mio tema" },
  "description": { "en": "One line shown in the admin." },
  "icon": "lucide:palette",
  "version": "1.0.0",
  "block_style": ["accent", "layout", "nav", "path", "ghost", "unit"],
  "block_style_skip": ["hero", "footer"],
  "update_repo": "owner/repo"
}
```

`block_style` lists the per-block controls the admin shows in the "Section" panel (stored in the block's `style`); `block_style_skip` hides that panel for some block types. When a theme other than Mosaic is active, the Mosaic-only controls (span, alignment, background, title size) are hidden.

`update_repo` (optional) enables updates from Admin → Theme: tylio compares `version` with the latest GitHub release of that repository and, when it is newer, offers an "Update theme" button that downloads the first `.tar.gz` asset of the release and replaces the theme folder. The archive must contain the theme files (optionally inside one top folder) and a `theme.json` with the same `update_repo`. For private repositories set `THEMES_GITHUB_TOKEN` in `.env` (fine-grained token, read-only *Contents*). The web server user must be able to write `themes/` and the theme folder.

## Template API

`layout.php`, block templates and partials receive `$site` (`Tylio\Services\ThemeSite`) and `$renderer` (`Tylio\Services\Renderer`). The layout also gets `$theme`, `$settings`, `$units` and `$blocks`; block templates get `$block`, `$data`, `$style` and `$blockId`.

| Call | Returns |
| --- | --- |
| `$site->blocks()` | enabled blocks with content, in page order (groups flattened) |
| `$site->blocksOfType('podcast')`, `$site->firstBlock('hero')` | filtered blocks |
| `$site->setting('site.title', $default)` | a site setting |
| `$site->option('palette.accent', $default)` | a theme value (dot path) |
| `$site->locale()`, `$site->t('key', [...])` | locale and translations |
| `$site->e($value)`, `$site->url($url)`, `$site->markdown($md)` | escaping and safe output |
| `$site->render($block)` | the block through the theme template, or the core one |
| `$site->renderBase($block)` | the block through the core template |
| `$site->hasTemplate('links')` | whether the theme has `blocks/links.php` |
| `$site->partial('name', [...])` | a theme partial, or a core one |
| `$site->head()` | title, meta, Open Graph, favicon, JSON-LD |
| `$site->cssVars()` | `:root{…}` with the theme palette and fonts |
| `$site->fontsHref([...extra families], '400;700')` | Google Fonts URL for the theme fonts |
| `$site->asset('style.css')` | contents of a theme file, for inlining |
| `$site->adminBanner()`, `$site->scripts()` | maintenance banner and core scripts (live preview, lightbox, click tracking) |

Assets are inlined because the public page runs under a strict Content Security Policy.
