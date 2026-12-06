import { generateHTML, type JSONContent } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'
import type { PageBlock, RichDoc } from '../../types'

type Width = 'text' | 'wide' | 'full'
type Align = 'left' | 'center' | 'right'

const MAX: Record<Width, string> = { text: '760px', wide: '1100px', full: '' }
const IMAGE_WIDTH: Record<string, string> = { s: '320px', m: '560px' }
const SELF: Record<Align, string> = { left: '', center: 'align-self:center;', right: 'align-self:flex-end;' }
const JUSTIFY: Record<Align, string> = { left: '', center: 'justify-content:center;', right: 'justify-content:flex-end;' }

const esc = (s: unknown) =>
  String(s ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')

const extensions = [StarterKit.configure({ heading: { levels: [1, 2, 3, 4] }, link: { HTMLAttributes: { rel: null, target: null } } })]

function rich(doc: RichDoc | undefined): string {
  if (!doc) return ''
  try {
    const html = generateHTML(doc as JSONContent, extensions)
    return html === '<p></p>' ? '' : html
  } catch {
    return ''
  }
}

function markdown(md: string | undefined): string {
  return String(md ?? '')
    .split(/\n{2,}/)
    .map((p) => p.trim())
    .filter(Boolean)
    .map((p) => {
      const h = /^(#{1,4})\s+(.*)$/.exec(p)
      return h ? `<h${h[1].length}>${esc(h[2])}</h${h[1].length}>` : `<p>${esc(p).replace(/\n/g, '<br>')}</p>`
    })
    .join('')
}

class Builder {
  sections: string[] = []
  css: string[] = []
  private items: string[] = []
  private n = 0

  private cls(): string {
    this.n++
    return `c-${Date.now().toString(36).slice(-4)}${this.n.toString(36).padStart(3, '0')}`
  }

  add(html: (cls: string) => string, style = '') {
    const cls = this.cls()
    this.items.push(html(cls))
    if (style) this.css.push(`.${cls}{${style}}`)
  }

  wrap(classes: string, style: string, fill: () => void) {
    const outer = this.items
    this.items = []
    fill()
    const inner = this.items
    this.items = outer
    if (!inner.length) return false
    this.add((cls) => `<div class="pz-stack ${classes} ${cls}">${inner.join('')}</div>`, style)
    return true
  }

  flush(sectionStyle = '') {
    if (!this.items.length) return
    const cls = this.cls()
    if (sectionStyle) this.css.push(`.${cls}{${sectionStyle}}`)
    this.sections.push(`<section class="pz-section ${cls}">${this.items.join('')}</section>`)
    this.items = []
  }
}

function text(b: Builder, html: string, width: Width, align: Align) {
  if (!html) return
  const ta = align !== 'left' ? `text-align:${align};` : ''
  if (width === 'text' && align !== 'left') b.add((cls) => `<div class="pz-text pz-w-fixed ${cls}">${html}</div>`, `width:${MAX.text};${SELF[align]}${ta}`)
  else b.add((cls) => `<div class="pz-text pz-w-fill ${cls}">${html}</div>`, `${MAX[width] ? `max-width:${MAX[width]};` : ''}${ta}`)
}

function image(b: Builder, src: string | undefined, alt: string | undefined, style: string, extraClass = '', contain = false, square = false) {
  if (!src) return false
  const own = (contain ? '--pz-fit:contain;' : '') + (square ? '--pz-ar:1 / 1;' : '')
  b.add((cls) => `<div class="pz-image${extraClass ? ` ${extraClass}` : ''} ${cls}"><img src="${esc(src)}" alt="${esc(alt)}"></div>`, style + own)
  return true
}

const BACKGROUNDS: Record<string, string> = {
  soft: 'background-color:color-mix(in srgb, var(--text) 6%, transparent);',
  accent: 'background-color:color-mix(in srgb, var(--accent) 18%, transparent);',
  dark: 'background-color:#0d0d10;color:#f2f2f5;',
}

function block(b: Builder, x: PageBlock) {
  const width = (x.layout?.width ?? (['gallery', 'media_text', 'columns', 'video', 'group'].includes(x.type) ? 'wide' : 'text')) as Width
  const align = (x.layout?.align ?? 'left') as Align
  const bg = x.type !== 'group' ? BACKGROUNDS[x.layout?.background ?? ''] : undefined
  if (!bg) return content(b, x, MAX[width] ? width : 'full', align)
  b.wrap('pz-col pz-w-fill', `${bg}padding:clamp(24px,4vw,40px);border-radius:14px;${MAX[width] ? `max-width:${MAX[width]};` : ''}`, () => content(b, x, 'full', align))
}

function content(b: Builder, x: PageBlock, width: Width, align: Align) {
  const max = MAX[width] ? `max-width:${MAX[width]};` : ''
  switch (x.type) {
    case 'heading': {
      const level = x.level && x.level >= 1 && x.level <= 4 ? x.level : 2
      if (x.text?.trim()) text(b, `<h${level}>${esc(x.text.trim())}</h${level}>`, width, align)
      return
    }
    case 'text':
      return text(b, rich(x.doc), width, align)
    case 'markdown':
      return text(b, markdown(x.md), width, align)
    case 'quote':
      if (!x.text?.trim()) return
      return text(b, `<blockquote><p>${esc(x.text.trim()).replace(/\n/g, '<br>')}</p>${x.cite?.trim() ? `<cite>${esc(x.cite.trim())}</cite>` : ''}</blockquote>`, width, align)
    case 'code':
      if (!x.code?.trim()) return
      return text(b, `<pre><code>${esc(x.code.trimEnd())}</code></pre>`, width, 'left')
    case 'image': {
      const fixed = IMAGE_WIDTH[x.size ?? 'l']
      const style = fixed ? `width:${fixed};${SELF[align]}` : max
      if (!image(b, x.src, x.alt, style, fixed ? 'pz-w-fixed' : '', x.frame === false)) return
      if (x.caption?.trim()) text(b, `<p>${esc(x.caption.trim())}</p>`, width, align)
      return
    }
    case 'gallery': {
      const imgs = (x.images ?? []).filter((i) => i.src)
      if (!imgs.length) return
      const cols = x.cols && x.cols >= 2 && x.cols <= 4 ? x.cols : 3
      b.wrap('pz-row pz-w-fill', `gap:12px;${max}`, () => {
        for (const img of imgs) image(b, img.src, img.alt, `--pz-basis:calc(${Math.floor(10000 / cols) / 100}% - 12px);--pz-min:160px;`, '', false, true)
      })
      return
    }
    case 'media_text': {
      const html = rich(x.doc)
      const right = x.side === 'right'
      b.wrap('pz-row pz-w-fill', `align-items:center;gap:32px clamp(24px,4vw,56px);${max}`, () => {
        const pic = () => image(b, x.src, x.alt, '--pz-min:280px;', '', x.frame === false)
        if (!right) pic()
        if (html) b.add((cls) => `<div class="pz-text pz-w-fill ${cls}">${html}</div>`, '--pz-min:260px;')
        if (right) pic()
      })
      return
    }
    case 'columns': {
      const cols = (x.columns ?? []).slice(0, 3)
      if (cols.length < 2) return
      b.wrap('pz-row pz-w-fill', `gap:24px clamp(20px,3vw,40px);${max}`, () => {
        for (const col of cols) {
          const html = rich(col.doc)
          if (html) b.add((cls) => `<div class="pz-text pz-w-fill ${cls}">${html}</div>`)
        }
      })
      return
    }
    case 'buttons': {
      const items = (x.items ?? []).filter((i) => i.label?.trim() && i.url?.trim())
      if (!items.length) return
      b.wrap('pz-row pz-w-fill', `gap:12px;${JUSTIFY[align]}${max}`, () => {
        for (const it of items) {
          const external = /^https?:\/\//i.test(it.url)
          b.add((cls) => `<a class="pz-btn${it.style === 'ghost' ? ' pz-btn--ghost' : ''} ${cls}" href="${esc(it.url)}"${external ? ' target="_blank"' : ''}>${esc(it.label.trim())}</a>`)
        }
      })
      return
    }
    case 'video': {
      const url = String(x.url ?? '')
      const yt = /(?:youtu\.be\/|v=|embed\/|shorts\/)([\w-]{6,})/.exec(url)
      const vm = /vimeo\.com\/(?:video\/)?(\d+)/.exec(url)
      const src = yt ? `https://www.youtube-nocookie.com/embed/${yt[1]}` : vm ? `https://player.vimeo.com/video/${vm[1]}` : ''
      if (!src) return
      b.add((cls) => `<div class="pz-embed ${cls}"><iframe src="${src}" title="${esc(x.caption || 'Video')}" allowfullscreen></iframe></div>`, max)
      if (x.caption?.trim()) text(b, `<p>${esc(x.caption.trim())}</p>`, width, align)
      return
    }
    case 'separator':
      b.add((cls) => `<hr class="pz-line ${cls}">`, max)
      return
    case 'group': {
      b.flush()
      for (const child of x.blocks ?? []) if (child.type !== 'group') block(b, child)
      b.flush(BACKGROUNDS[x.layout?.background ?? ''] ?? '')
      return
    }
  }
}

export function blocksToVisual(blocks: PageBlock[]): { html: string; css: string } | null {
  const b = new Builder()
  for (const x of blocks) if (x.type !== 'visual') block(b, x)
  b.flush()
  return b.sections.length ? { html: b.sections.join(''), css: b.css.join('') } : null
}
