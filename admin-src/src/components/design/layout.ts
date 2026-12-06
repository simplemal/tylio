import type { Component, Editor } from 'grapesjs'
import { MOBILE_MEDIA, ensureClass, hasClass, isContainer, isItem, isStack, ownClass } from './setup'

export type Media = '' | typeof MOBILE_MEDIA
export type SizeMode = 'fit' | 'fill' | 'fixed'
export type Axis = 'row' | 'col'
export type Place = 'start' | 'center' | 'end'

const EMPTY_TYPES = ['pz-image', 'pz-embed', 'pz-shape', 'pz-line']
const WIDTH_CLASSES = ['pz-w-fill', 'pz-w-fixed']
const HEIGHT_CLASSES = ['pz-h-fill', 'pz-h-fixed']

export const mediaOf = (editor: Editor): Media => (editor.getDevice() === 'mobile' ? MOBILE_MEDIA : '')
const ruleOpts = (media: Media) => (media ? { atRuleType: 'media', atRuleParams: media } : {})

export function readStyle(editor: Editor, c: Component, media: Media): Record<string, string> {
  const cls = ownClass(c)
  if (!cls) return {}
  return { ...((editor.Css.getRule(`.${cls}`, ruleOpts(media))?.getStyle() ?? {}) as Record<string, string>) }
}

export function readProp(editor: Editor, c: Component, prop: string, media: Media): string {
  const own = media ? readStyle(editor, c, media)[prop] : undefined
  return String(own ?? readStyle(editor, c, '')[prop] ?? '')
}

export function writeStyle(editor: Editor, c: Component, patch: Record<string, string>, media: Media) {
  const cls = ensureClass(editor, c)
  if (!cls) return
  const rule = editor.Css.getRule(`.${cls}`, ruleOpts(media))
  const style = { ...((rule?.getStyle() ?? {}) as Record<string, string>) }
  for (const [k, v] of Object.entries(patch)) {
    if (v === '') delete style[k]
    else style[k] = v
  }
  if (rule) rule.setStyle(style)
  else if (Object.keys(style).length) editor.Css.setRule(`.${cls}`, style, ruleOpts(media) as never)
  editor.trigger('pz:layout', c)
}

function clearEverywhere(editor: Editor, c: Component, props: string[]) {
  const patch = Object.fromEntries(props.map((p) => [p, '']))
  writeStyle(editor, c, patch, '')
  writeStyle(editor, c, patch, MOBILE_MEDIA)
}

export const needsSize = (c: Component) => EMPTY_TYPES.some((k) => hasClass(c, k))

export function widthMode(c: Component): SizeMode {
  if (hasClass(c, 'pz-w-fixed')) return 'fixed'
  return hasClass(c, 'pz-w-fill') || needsSize(c) ? 'fill' : 'fit'
}

export function heightMode(c: Component): SizeMode {
  if (hasClass(c, 'pz-h-fixed')) return 'fixed'
  return hasClass(c, 'pz-h-fill') ? 'fill' : 'fit'
}

const px = (n: number) => `${Math.round(n)}px`

export function setWidthMode(editor: Editor, c: Component, mode: SizeMode, value?: string) {
  c.removeClass(WIDTH_CLASSES)
  if (mode === 'fill' && !needsSize(c)) c.addClass('pz-w-fill')
  if (mode === 'fixed') c.addClass('pz-w-fixed')
  if (mode !== 'fixed') return clearEverywhere(editor, c, ['width'])
  const media = mediaOf(editor)
  const width = value ?? px(c.getEl()?.getBoundingClientRect().width ?? 240)
  if (media && !readStyle(editor, c, '').width) writeStyle(editor, c, { width }, '')
  writeStyle(editor, c, { width }, media)
}

export function setHeightMode(editor: Editor, c: Component, mode: SizeMode, value?: string) {
  c.removeClass(HEIGHT_CLASSES)
  if (mode === 'fill') c.addClass('pz-h-fill')
  if (mode === 'fixed') c.addClass('pz-h-fixed')
  if (mode !== 'fixed') return clearEverywhere(editor, c, ['height'])
  const media = mediaOf(editor)
  const height = value ?? px(c.getEl()?.getBoundingClientRect().height ?? 160)
  if (media && !readStyle(editor, c, '').height) writeStyle(editor, c, { height }, '')
  writeStyle(editor, c, { height }, media)
}

export const axisOf = (c: Component): Axis => (hasClass(c, 'pz-row') ? 'row' : 'col')

export function mobileAxis(c: Component): Axis {
  if (hasClass(c, 'pz-m-col')) return 'col'
  if (hasClass(c, 'pz-m-row')) return 'row'
  return axisOf(c)
}

export const axisIn = (c: Component, media: Media): Axis => (media ? mobileAxis(c) : axisOf(c))

const START = { start: 'flex-start', center: 'center', end: 'flex-end' } as const

function toPlace(v: string): Place | 'between' | null {
  if (/space-(between|around|evenly)/.test(v)) return 'between'
  if (/center/.test(v)) return 'center'
  if (/end|right/.test(v)) return 'end'
  if (/start|left|normal|stretch|flex-start/.test(v)) return 'start'
  return null
}

export interface Alignment {
  h: Place
  v: Place
  between: boolean
}

export function readAlignment(c: Component, axis: Axis): Alignment {
  const el = c.getEl()
  const cs = el?.ownerDocument.defaultView?.getComputedStyle(el)
  const ai = toPlace(cs?.alignItems ?? '') ?? 'start'
  const jc = toPlace(cs?.justifyContent ?? '') ?? 'start'
  const cross = ai === 'between' ? 'start' : ai
  const main = jc === 'between' ? 'start' : jc
  return axis === 'row' ? { h: main, v: cross, between: jc === 'between' } : { h: cross, v: main, between: jc === 'between' }
}

export function writeAlignment(editor: Editor, c: Component, a: Alignment, axis: Axis, media: Media) {
  const main = a.between ? 'space-between' : START[axis === 'row' ? a.h : a.v]
  const cross = START[axis === 'row' ? a.v : a.h]
  writeStyle(editor, c, { 'justify-content': main, 'align-items': cross }, media)
}

export function setAxis(editor: Editor, c: Component, axis: Axis) {
  if (axisOf(c) === axis) return
  const a = readAlignment(c, axisOf(c))
  c.removeClass(['pz-row', 'pz-col', 'pz-m-row', 'pz-m-col'])
  c.addClass(axis === 'row' ? 'pz-row' : 'pz-col')
  const base = readStyle(editor, c, '')
  if (base['justify-content'] || base['align-items']) writeAlignment(editor, c, a, axis, '')
  editor.trigger('pz:layout', c)
}

export function setMobileAxis(editor: Editor, c: Component, axis: Axis) {
  c.removeClass(['pz-m-row', 'pz-m-col'])
  if (axis !== axisOf(c)) c.addClass(axis === 'row' ? 'pz-m-row' : 'pz-m-col')
  editor.trigger('pz:layout', c)
}

export function initNew(editor: Editor, c: Component) {
  if (hasClass(c, 'pz-shape') && hasClass(c, 'pz-h-fixed') && !readStyle(editor, c, '').height) writeStyle(editor, c, { height: '160px' }, '')
}

const stackHtml = (axis: Axis, fill: boolean) => `<div class="pz-stack pz-${axis}${fill ? ' pz-w-fill' : ''}"></div>`

export function canGroup(list: Component[]) {
  const parent = list[0]?.parent()
  return !!parent && isContainer(parent) && list.every((c) => isItem(c) && c.parent() === parent)
}

export function group(editor: Editor, list: Component[]): Component | null {
  if (!canGroup(list)) return null
  const parent = list[0].parent() as Component
  const sorted = [...list].sort((a, b) => a.index() - b.index())
  const axis: Axis = sorted.length > 1 ? 'row' : 'col'
  const fill = axis === 'row' || sorted.some((c) => widthMode(c) === 'fill')
  const [stack] = parent.append(stackHtml(axis, fill), { at: sorted[0].index() })
  if (!stack) return null
  ensureClass(editor, stack)
  for (const c of sorted) c.move(stack, {})
  editor.select(stack)
  return stack
}

export function ungroup(editor: Editor, stack: Component | null | undefined): Component[] {
  const parent = stack?.parent()
  if (!stack || !parent || !isStack(stack)) return []
  let at = stack.index()
  const kids = [...stack.components().models]
  for (const k of kids) k.move(parent, { at: at++ })
  stack.remove()
  editor.select(kids)
  return kids
}

type Handle = 'e' | 'w' | 's' | 'se'

export function attachHandles(editor: Editor, onChange: () => void) {
  const canvasEl = editor.Canvas.getElement() as HTMLElement
  const layer = document.createElement('div')
  layer.className = 'pz-ov'
  const box = document.createElement('div')
  box.className = 'pz-ov__box'
  const tag = document.createElement('div')
  tag.className = 'pz-ov__tag'
  const handles: Handle[] = ['e', 'w', 's', 'se']
  for (const h of handles) {
    const el = document.createElement('div')
    el.className = `pz-ov__h pz-ov__h--${h}`
    el.dataset.h = h
    box.appendChild(el)
  }
  layer.append(box, tag)
  canvasEl.appendChild(layer)

  let raf = 0
  let drag: null | { handle: Handle; comp: Component; el: HTMLElement; x: number; y: number; w: number; h: number; cur: { w: number; h: number } } = null

  const frame = () => editor.Canvas.getFrameEl() as HTMLIFrameElement | undefined
  const offset = () => {
    const fr = frame()?.getBoundingClientRect()
    const cr = canvasEl.getBoundingClientRect()
    return { x: (fr?.left ?? 0) - cr.left, y: (fr?.top ?? 0) - cr.top }
  }
  const target = () => {
    const c = drag?.comp ?? editor.getSelected()
    return c && isItem(c) && !editor.getEditing() && editor.getSelectedAll().length === 1 ? c : undefined
  }

  function fitBadge() {
    const shown = (sel: string) => [...canvasEl.querySelectorAll<HTMLElement>(sel)].find((el) => el.offsetParent && el.getBoundingClientRect().width > 0)
    const badge = shown('.gjs-badge')
    if (!badge) return
    const bar = shown('.gjs-toolbar')
    let max = ''
    let hide = false
    const b = badge.getBoundingClientRect()
    const t = bar ? bar.getBoundingClientRect() : null
    const right = b.left + badge.scrollWidth
    if (b.width && t && t.width && b.top < t.bottom && b.bottom > t.top && right > t.left - 4 && b.left < t.right) {
      const room = t.left - b.left - 6
      if (room < 48) hide = true
      else max = `${room}px`
    }
    if (badge.style.maxWidth !== max) badge.style.maxWidth = max
    const vis = hide ? 'hidden' : ''
    if (badge.style.visibility !== vis) badge.style.visibility = vis
  }

  function tick() {
    raf = requestAnimationFrame(tick)
    fitBadge()
    const c = target()
    const el = c?.getEl()
    if (!c || !el || !el.isConnected || hasClass(c, 'pz-over') || el.getClientRects().length === 0) {
      box.style.display = 'none'
      tag.style.display = 'none'
      return
    }
    const o = offset()
    const r = el.getBoundingClientRect()
    box.style.display = 'block'
    box.style.transform = `translate(${o.x + r.left}px, ${o.y + r.top}px)`
    box.style.width = `${r.width}px`
    box.style.height = `${r.height}px`
    if (drag) {
      tag.style.display = 'block'
      tag.textContent = drag.handle === 's' ? `${Math.round(r.height)} px` : drag.handle === 'se' ? `${Math.round(r.width)} × ${Math.round(r.height)}` : `${Math.round(r.width)} px`
      tag.style.transform = `translate(${o.x + r.left + r.width / 2}px, ${o.y + r.bottom + 8}px) translateX(-50%)`
    } else {
      tag.style.display = 'none'
    }
  }
  raf = requestAnimationFrame(tick)

  const LIVE = ['width', 'height', 'flex', 'align-self', 'aspect-ratio', 'max-width']
  function update(x: number, y: number) {
    if (!drag) return
    const { handle, el } = drag
    const dx = x - drag.x
    const dy = y - drag.y
    const parent = el.parentElement
    const room = parent ? parent.getBoundingClientRect().width : Infinity
    if (handle !== 's') {
      const w = Math.max(16, Math.min(room, drag.w + (handle === 'w' ? -dx : dx)))
      drag.cur.w = w
      el.style.setProperty('flex', '0 0 auto')
      el.style.setProperty('align-self', 'auto')
      el.style.setProperty('width', `${w}px`)
    }
    if (handle !== 'e' && handle !== 'w') {
      const h = Math.max(8, drag.h + dy)
      drag.cur.h = h
      el.style.setProperty('height', `${h}px`)
      el.style.setProperty('aspect-ratio', 'auto')
    }
  }

  function end(commit: boolean) {
    if (!drag) return
    const { comp, el, handle, cur, w, h } = drag
    for (const k of LIVE) el.style.removeProperty(k)
    drag = null
    layer.classList.remove('is-dragging')
    if (!commit) return
    if (handle !== 's' && Math.round(cur.w) !== Math.round(w)) setWidthMode(editor, comp, 'fixed', px(cur.w))
    if (handle !== 'e' && handle !== 'w' && Math.round(cur.h) !== Math.round(h)) setHeightMode(editor, comp, 'fixed', px(cur.h))
    onChange()
  }

  box.addEventListener('pointerdown', (e) => {
    const h = (e.target as HTMLElement).dataset.h as Handle | undefined
    const c = target()
    const el = c?.getEl()
    if (!h || !c || !el || e.button !== 0) return
    e.preventDefault()
    e.stopPropagation()
    ;(e.target as HTMLElement).setPointerCapture(e.pointerId)
    const r = el.getBoundingClientRect()
    drag = { handle: h, comp: c, el, x: e.clientX, y: e.clientY, w: r.width, h: r.height, cur: { w: r.width, h: r.height } }
    layer.classList.add('is-dragging')
  })
  box.addEventListener('pointermove', (e) => drag && update(e.clientX, e.clientY))
  box.addEventListener('pointerup', () => end(true))
  box.addEventListener('pointercancel', () => end(false))
  box.addEventListener('dblclick', (e) => {
    const h = (e.target as HTMLElement).dataset.h as Handle | undefined
    const c = target()
    if (!h || !c) return
    if (h !== 's') setWidthMode(editor, c, needsSize(c) || hasClass(c, 'pz-text') ? 'fill' : 'fit')
    if (h !== 'e' && h !== 'w') setHeightMode(editor, c, 'fit')
    onChange()
  })
  const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && drag) end(false)
  }
  document.addEventListener('keydown', onKey)

  return {
    destroy() {
      cancelAnimationFrame(raf)
      document.removeEventListener('keydown', onKey)
      layer.remove()
    },
  }
}
