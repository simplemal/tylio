import { generateHTML, type JSONContent } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'
import type { PageBlock, RichDoc } from '../../types'
import { DESKTOP_MEDIA } from './setup'

const SPAN: Record<string, [number, number]> = { text: [5, 21], wide: [3, 23], full: [1, 25] }
const IMAGE_SPAN: Record<string, number> = { s: 6, m: 10 }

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
  private row = 1
  private n = 0

  private cls(): string {
    this.n++
    return `c-${Date.now().toString(36).slice(-4)}${this.n.toString(36).padStart(3, '0')}`
  }

  add(html: (cls: string) => string, c1: number, c2: number, extra = '', span = 1) {
    const cls = this.cls()
    this.items.push(html(cls))
    this.css.push(`@media ${DESKTOP_MEDIA}{.${cls}{grid-column:${c1} / ${c2};grid-row:${this.row} / ${this.row + span};}}`)
    if (extra) this.css.push(`.${cls}{${extra}}`)
  }

  next(rows = 1) {
    this.row += rows
  }

  mark() {
    return { at: this.items.length, row: this.row }
  }

  backdrop(m: { at: number; row: number }, c1: number, c2: number, style: string) {
    if (this.row === m.row) return
    const cls = this.cls()
    this.items.splice(m.at, 0, `<div class="pz-shape ${cls}"></div>`)
    this.css.push(`@media ${DESKTOP_MEDIA}{.${cls}{grid-column:${c1} / ${c2};grid-row:${m.row} / ${this.row};}}`)
    this.css.push(`.${cls}{${style}}`)
  }

  flush(sectionStyle = '') {
    if (!this.items.length) return
    const cls = this.cls()
    if (sectionStyle) this.css.push(`.${cls}{${sectionStyle}}`)
    this.sections.push(`<section class="pz-section ${cls}">${this.items.join('')}</section>`)
    this.items = []
    this.row = 1
  }
}

function text(b: Builder, html: string, c1: number, c2: number, align: string) {
  if (!html) return
  b.add((cls) => `<div class="pz-text ${cls}">${html}</div>`, c1, c2, align !== 'left' ? `text-align:${align};` : '')
  b.next()
}

function image(b: Builder, src: string | undefined, alt: string | undefined, c1: number, c2: number, contain = false, square = false) {
  if (!src) return false
  b.add((cls) => `<div class="pz-image ${cls}"><img src="${esc(src)}" alt="${esc(alt)}"></div>`, c1, c2, (contain ? '--pz-fit:contain;' : '') + (square ? '--pz-ar:1 / 1;' : ''))
  return true
}

const BACKGROUNDS: Record<string, string> = {
  soft: 'background-color:color-mix(in srgb, var(--text) 6%, transparent);',
  accent: 'background-color:color-mix(in srgb, var(--accent) 18%, transparent);',
  dark: 'background-color:#0d0d10;color:#f2f2f5;',
}

function block(b: Builder, x: PageBlock) {
  const width = x.layout?.width ?? (['gallery', 'media_text', 'columns', 'video', 'group'].includes(x.type) ? 'wide' : 'text')
  const align = x.layout?.align ?? 'left'
  const [c1, c2] = SPAN[width] ?? SPAN.text
  const bg = x.type !== 'group' ? BACKGROUNDS[x.layout?.background ?? ''] : undefined
  if (!bg) return content(b, x, c1, c2, align)
  const m = b.mark()
  b.next()
  const inner = c2 - c1 > 4 ? [c1 + 1, c2 - 1] : [c1, c2]
  const before = b.mark()
  content(b, x, inner[0], inner[1], align)
  if (b.mark().row === before.row) return
  b.next()
  b.backdrop(m, c1, c2, `${bg}border-radius:14px;z-index:0;`)
}

function content(b: Builder, x: PageBlock, c1: number, c2: number, align: string) {
  switch (x.type) {
    case 'heading': {
      const level = x.level && x.level >= 1 && x.level <= 4 ? x.level : 2
      if (x.text?.trim()) text(b, `<h${level}>${esc(x.text.trim())}</h${level}>`, c1, c2, align)
      return
    }
    case 'text':
      return text(b, rich(x.doc), c1, c2, align)
    case 'markdown':
      return text(b, markdown(x.md), c1, c2, align)
    case 'quote':
      if (!x.text?.trim()) return
      return text(b, `<blockquote><p>${esc(x.text.trim()).replace(/\n/g, '<br>')}</p>${x.cite?.trim() ? `<cite>${esc(x.cite.trim())}</cite>` : ''}</blockquote>`, c1, c2, align)
    case 'code':
      if (!x.code?.trim()) return
      return text(b, `<pre><code>${esc(x.code.trimEnd())}</code></pre>`, c1, c2, 'left')
    case 'image': {
      const w = IMAGE_SPAN[x.size ?? 'l'] ?? c2 - c1
      const start = align === 'center' ? Math.round((c1 + c2 - w) / 2) : align === 'right' ? c2 - w : c1
      if (!image(b, x.src, x.alt, start, start + w, x.frame === false)) return
      b.next()
      if (x.caption?.trim()) text(b, `<p>${esc(x.caption.trim())}</p>`, start, start + w, align)
      return
    }
    case 'gallery': {
      const imgs = (x.images ?? []).filter((i) => i.src)
      const cols = x.cols && x.cols >= 2 && x.cols <= 4 ? x.cols : 3
      const step = Math.floor((c2 - c1) / cols)
      imgs.forEach((img, i) => {
        const col = i % cols
        image(b, img.src, img.alt, c1 + col * step, c1 + (col + 1) * step, false, true)
        if (col === cols - 1 || i === imgs.length - 1) b.next()
      })
      return
    }
    case 'media_text': {
      const mid = Math.round((c1 + c2) / 2)
      const html = rich(x.doc)
      const right = x.side === 'right'
      const hasImg = image(b, x.src, x.alt, right ? mid : c1, right ? c2 : mid, x.frame === false)
      if (html) b.add((cls) => `<div class="pz-text ${cls}">${html}</div>`, hasImg ? (right ? c1 : mid) : c1, hasImg ? (right ? mid : c2) : c2, 'align-self:center;')
      if (hasImg || html) b.next()
      return
    }
    case 'columns': {
      const cols = (x.columns ?? []).slice(0, 3)
      if (cols.length < 2) return
      const step = Math.floor((c2 - c1) / cols.length)
      cols.forEach((col, i) => {
        const html = rich(col.doc)
        if (html) b.add((cls) => `<div class="pz-text ${cls}">${html}</div>`, c1 + i * step, i === cols.length - 1 ? c2 : c1 + (i + 1) * step)
      })
      b.next()
      return
    }
    case 'buttons': {
      const items = (x.items ?? []).filter((i) => i.label?.trim() && i.url?.trim())
      const total = Math.min(items.length * 6, c2 - c1)
      const first = align === 'center' ? Math.round((c1 + c2 - total) / 2) : align === 'right' ? c2 - total : c1
      items.forEach((it, i) => {
        const start = first + i * 6
        const external = /^https?:\/\//i.test(it.url)
        b.add(
          (cls) => `<a class="pz-btn${it.style === 'ghost' ? ' pz-btn--ghost' : ''} ${cls}" href="${esc(it.url)}"${external ? ' target="_blank"' : ''}>${esc(it.label.trim())}</a>`,
          start,
          Math.min(start + 6, 25),
          items.length === 1 && align !== 'left' ? `justify-self:${align === 'center' ? 'center' : 'end'};` : '',
        )
      })
      if (items.length) b.next()
      return
    }
    case 'video': {
      const url = String(x.url ?? '')
      const yt = /(?:youtu\.be\/|v=|embed\/|shorts\/)([\w-]{6,})/.exec(url)
      const vm = /vimeo\.com\/(?:video\/)?(\d+)/.exec(url)
      const src = yt ? `https://www.youtube-nocookie.com/embed/${yt[1]}` : vm ? `https://player.vimeo.com/video/${vm[1]}` : ''
      if (!src) return
      b.add((cls) => `<div class="pz-embed ${cls}"><iframe src="${src}" title="${esc(x.caption || 'Video')}" allowfullscreen></iframe></div>`, c1, c2)
      b.next()
      if (x.caption?.trim()) text(b, `<p>${esc(x.caption.trim())}</p>`, c1, c2, align)
      return
    }
    case 'separator':
      b.add((cls) => `<hr class="pz-line ${cls}">`, c1, c2)
      b.next()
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
