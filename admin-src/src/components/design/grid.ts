import type { Component, Editor } from 'grapesjs'
import { DESKTOP_MEDIA, MOBILE_MEDIA, ensureClass, hasClass, isGridItem, isSection } from './setup'

interface Tracks {
  starts: number[]
  ends: number[]
}

interface Geometry {
  cols: Tracks
  rows: Tracks
}

export interface Placement {
  c1: number
  c2: number
  r1: number
  r2: number
}

type Handle = 'move' | 'n' | 's' | 'e' | 'w' | 'ne' | 'nw' | 'se' | 'sw'

const EXTRA_ROWS = 60

function tracks(list: string, origin: number, gap: number, extraPitch = 0, extra = 0): Tracks {
  const sizes = list
    .split(/\s+/)
    .map((v) => parseFloat(v))
    .filter((v) => !Number.isNaN(v))
  const starts: number[] = []
  const ends: number[] = []
  let x = origin
  for (const size of sizes) {
    starts.push(x)
    ends.push(x + size)
    x += size + gap
  }
  for (let i = 0; i < extra; i++) {
    starts.push(x)
    ends.push(x + extraPitch)
    x += extraPitch + gap
  }
  return { starts, ends }
}

function geometry(section: HTMLElement): Geometry {
  const win = section.ownerDocument.defaultView as Window
  const cs = win.getComputedStyle(section)
  const rect = section.getBoundingClientRect()
  const left = rect.left + parseFloat(cs.paddingLeft) + parseFloat(cs.borderLeftWidth)
  const top = rect.top + parseFloat(cs.paddingTop) + parseFloat(cs.borderTopWidth)
  const rowMin = parseFloat(cs.getPropertyValue('--pz-row')) || 24
  const rowGap = parseFloat(cs.rowGap) || 0
  const rowList = cs.gridTemplateRows === 'none' ? '' : cs.gridTemplateRows
  return {
    cols: tracks(cs.gridTemplateColumns, left, parseFloat(cs.columnGap) || 0),
    rows: tracks(rowList, top, rowGap, rowMin, EXTRA_ROWS),
  }
}

const nearest = (list: number[], v: number) => {
  let best = 0
  for (let i = 1; i < list.length; i++) if (Math.abs(list[i] - v) < Math.abs(list[best] - v)) best = i
  return best
}

function placementFromRect(g: Geometry, r: DOMRect): Placement {
  const c1 = nearest(g.cols.starts, r.left)
  const c2 = Math.max(c1, nearest(g.cols.ends, r.right))
  const r1 = nearest(g.rows.starts, r.top)
  const r2 = Math.max(r1, nearest(g.rows.ends, r.bottom))
  return { c1: c1 + 1, c2: c2 + 2, r1: r1 + 1, r2: r2 + 2 }
}

export function mediaFor(editor: Editor) {
  return editor.getDevice() === 'mobile' ? MOBILE_MEDIA : DESKTOP_MEDIA
}

function placementStyle(p: Placement): Record<string, string> {
  return { 'grid-column': `${p.c1} / ${p.c2}`, 'grid-row': `${p.r1} / ${p.r2}` }
}

function heightStyle(c: Component, start: Placement, p: Placement): Record<string, string> {
  const media = hasClass(c, 'pz-image') || hasClass(c, 'pz-embed')
  return media && p.r2 - p.r1 !== start.r2 - start.r1 ? { 'aspect-ratio': 'auto' } : {}
}

export function setFreeHeight(editor: Editor, c: Component, free: boolean, media = mediaFor(editor)) {
  const cls = ensureClass(editor, c)
  if (!cls) return
  const style = free
    ? { 'aspect-ratio': 'auto', 'align-self': 'stretch', height: 'auto', 'justify-self': 'stretch', width: 'auto' }
    : { 'aspect-ratio': 'var(--pz-ar, 4 / 3)', 'align-self': 'start', height: 'auto', 'justify-self': 'stretch', width: 'auto' }
  editor.Css.setRule(`.${cls}`, style, { atRuleType: 'media', atRuleParams: media, addStyles: true } as never)
  editor.trigger('pz:placement', c)
}

function fillStyle(c: Component, start: Placement, p: Placement): Record<string, string> {
  const style: Record<string, string> = {}
  if (p.c1 !== start.c1 || p.c2 !== start.c2) Object.assign(style, { 'justify-self': 'stretch', width: 'auto' })
  if ((p.r2 - p.r1 !== start.r2 - start.r1) && !hasClass(c, 'pz-line')) Object.assign(style, { 'align-self': 'stretch', height: 'auto' })
  return style
}

function writeFill(editor: Editor, c: Component, fill: Record<string, string>) {
  const cls = ensureClass(editor, c)
  if (!cls || !Object.keys(fill).length) return
  const media = mediaFor(editor)
  if (media === DESKTOP_MEDIA) {
    const rule = editor.Css.getRule(`.${cls}`, { atRuleType: 'media', atRuleParams: media })
    if (rule) {
      const style = { ...rule.getStyle() } as Record<string, string>
      for (const k of Object.keys(fill)) delete style[k]
      rule.setStyle(style)
    }
    editor.Css.setRule(`.${cls}`, fill, { addStyles: true } as never)
  } else {
    editor.Css.setRule(`.${cls}`, fill, { atRuleType: 'media', atRuleParams: media, addStyles: true } as never)
  }
}

export function writePlacement(editor: Editor, c: Component, p: Placement, media = mediaFor(editor), extra: Record<string, string> = {}) {
  const cls = ensureClass(editor, c)
  if (!cls) return
  editor.Css.setRule(`.${cls}`, { ...placementStyle(p), ...extra }, { atRuleType: 'media', atRuleParams: media, addStyles: true } as never)
  editor.trigger('pz:placement', c)
}

export function clearPlacement(editor: Editor, c: Component, media = mediaFor(editor)) {
  const cls = ensureClass(editor, c)
  if (!cls) return
  const rule = editor.Css.getRule(`.${cls}`, { atRuleType: 'media', atRuleParams: media })
  if (!rule) return
  const style = { ...rule.getStyle() } as Record<string, string>
  delete style['grid-column']
  delete style['grid-row']
  delete style['aspect-ratio']
  rule.setStyle(style)
  editor.trigger('pz:placement', c)
}

const DEFAULT_SIZE: Record<string, [number, number, number]> = {
  'pz-text': [3, 20, 3],
  'pz-image': [3, 12, 9],
  'pz-btn': [3, 6, 2],
  'pz-shape': [3, 10, 6],
  'pz-line': [3, 20, 1],
}

export function placeNew(editor: Editor, c: Component) {
  const section = c.parent()
  const el = c.getEl()
  const sectionEl = section?.getEl()
  if (!section || !el || !sectionEl) return
  const g = geometry(sectionEl)
  let lastRow = 0
  section.components().forEach((sib: Component) => {
    const sel = sib.getEl()
    if (sib === c || !sel) return
    const p = placementFromRect(g, sel.getBoundingClientRect())
    lastRow = Math.max(lastRow, p.r2 - 1)
  })
  const key = Object.keys(DEFAULT_SIZE).find((k) => hasClass(c, k))
  const own = ruleOf(editor, c, DESKTOP_MEDIA)
  const [col, span, rows] = own ? [own.c1, own.c2 - own.c1, own.r2 - own.r1] : key ? DEFAULT_SIZE[key] : [3, 20, 3]
  const cols = g.cols.starts.length || 24
  const c1 = Math.min(col, cols)
  const c2 = Math.min(cols + 1, c1 + span)
  const r1 = lastRow === 0 ? 1 : lastRow + 1
  writePlacement(editor, c, { c1, c2, r1, r2: r1 + rows }, DESKTOP_MEDIA)
}

const overlaps = (a: Placement, b: Placement) => a.c1 < b.c2 && b.c1 < a.c2 && a.r1 < b.r2 && b.r1 < a.r2

const colsOverlap = (a: Placement, b: Placement) => a.c1 < b.c2 && b.c1 < a.c2

function pushDown(start: Placement, current: Placement, others: { comp: Component; p: Placement }[]) {
  const grow = current.r2 - start.r2
  if (grow <= 0) return []
  const free = others.filter((o) => !overlaps(o.p, start))
  const moved: { from: Placement; delta: number }[] = [{ from: { ...start, c1: current.c1, c2: current.c2 }, delta: grow }]
  const shift = new Map<Component, number>()
  for (const o of [...free].sort((a, b) => a.p.r1 - b.p.r1)) {
    let delta = 0
    for (const m of moved) if (colsOverlap(o.p, m.from) && o.p.r1 >= m.from.r2) delta = Math.max(delta, m.delta)
    if (!delta) continue
    shift.set(o.comp, delta)
    moved.push({ from: o.p, delta })
  }
  let changed = true
  while (changed) {
    changed = false
    for (const a of free)
      for (const b of free) {
        if (a === b || !overlaps(a.p, b.p)) continue
        const d = Math.max(shift.get(a.comp) ?? 0, shift.get(b.comp) ?? 0)
        for (const x of [a, b])
          if ((shift.get(x.comp) ?? 0) < d) {
            shift.set(x.comp, d)
            changed = true
          }
      }
  }
  return free.filter((o) => shift.get(o.comp)).map((o) => {
    const d = shift.get(o.comp) as number
    return { comp: o.comp, p: { ...o.p, r1: o.p.r1 + d, r2: o.p.r2 + d } }
  })
}

function placementOf(g: Geometry, el: HTMLElement): Placement {
  const cs = el.ownerDocument.defaultView!.getComputedStyle(el)
  const lines = (v: string) => /^(\d+) \/ (\d+)$/.exec(v.trim())
  const col = lines(cs.gridColumn)
  const row = lines(cs.gridRow)
  const r = placementFromRect(g, el.getBoundingClientRect())
  return {
    c1: col ? +col[1] : r.c1,
    c2: col ? +col[2] : r.c2,
    r1: row ? +row[1] : r.r1,
    r2: row ? +row[2] : r.r2,
  }
}

function ruleOf(editor: Editor, c: Component, media: string): Placement | null {
  const cls = c.getClasses().find((n: string) => n.startsWith('c-'))
  const style = cls ? (editor.Css.getRule(`.${cls}`, { atRuleType: 'media', atRuleParams: media })?.getStyle() as Record<string, string> | undefined) : undefined
  const col = /^\s*(\d+)\s*\/\s*(\d+)\s*$/.exec(String(style?.['grid-column'] ?? ''))
  const row = /^\s*(\d+)\s*\/\s*(\d+)\s*$/.exec(String(style?.['grid-row'] ?? ''))
  return col && row ? { c1: +col[1], c2: +col[2], r1: +row[1], r2: +row[2] } : null
}

export function placeBelow(editor: Editor, copy: Component, original: Component) {
  const section = copy.parent()
  if (!section) return
  for (const media of [DESKTOP_MEDIA, MOBILE_MEDIA]) {
    const o = ruleOf(editor, original, media)
    if (!o) continue
    const p = { c1: o.c1, c2: o.c2, r1: o.r2, r2: o.r2 + (o.r2 - o.r1) }
    const others: { comp: Component; p: Placement }[] = []
    section.components().forEach((sib: Component) => {
      if (sib === copy || sib === original) return
      const sp = ruleOf(editor, sib, media)
      if (sp) others.push({ comp: sib, p: sp })
    })
    for (const x of pushDown(o, { ...o, r2: p.r2 }, others)) writePlacement(editor, x.comp, x.p, media)
    writePlacement(editor, copy, p, media)
  }
}

export function attachGrid(editor: Editor, onChange: () => void) {
  const canvasEl = editor.Canvas.getElement() as HTMLElement
  const layer = document.createElement('div')
  layer.className = 'pz-ov'
  const cols = document.createElement('div')
  cols.className = 'pz-ov__cols'
  const ghost = document.createElement('div')
  ghost.className = 'pz-ov__ghost'
  const box = document.createElement('div')
  box.className = 'pz-ov__box'
  const handles: Handle[] = ['n', 's', 'e', 'w', 'ne', 'nw', 'se', 'sw']
  for (const h of handles) {
    const el = document.createElement('div')
    el.className = `pz-ov__h pz-ov__h--${h}`
    el.dataset.h = h
    box.appendChild(el)
  }
  layer.append(cols, ghost, box)
  canvasEl.appendChild(layer)

  let raf = 0
  let drag: null | {
    handle: Handle
    comp: Component
    el: HTMLElement
    g: Geometry
    start: Placement
    rect: DOMRect
    x: number
    y: number
    current: Placement
    active: boolean
    others: { comp: Component; p: Placement }[]
  } = null
  let pending: null | { comp: Component; el: HTMLElement; x: number; y: number; id: number } = null

  const frame = () => editor.Canvas.getFrameEl() as HTMLIFrameElement | undefined
  const offset = () => {
    const f = frame()
    const fr = f?.getBoundingClientRect()
    const cr = canvasEl.getBoundingClientRect()
    return { x: (fr?.left ?? 0) - cr.left, y: (fr?.top ?? 0) - cr.top, fx: fr?.left ?? 0, fy: fr?.top ?? 0 }
  }
  const place = (el: HTMLElement, l: number, t: number, w: number, h: number) => {
    el.style.transform = `translate(${l}px, ${t}px)`
    el.style.width = `${Math.max(0, w)}px`
    el.style.height = `${Math.max(0, h)}px`
  }

  const selectedItem = () => {
    const c = editor.getSelected()
    return c && isGridItem(c) && !editor.getEditing() ? c : undefined
  }

  function drawCols(sectionEl: HTMLElement, g: Geometry) {
    const o = offset()
    const r = sectionEl.getBoundingClientRect()
    cols.innerHTML = ''
    g.cols.starts.forEach((s, i) => {
      const d = document.createElement('i')
      place(d, o.x + s, o.y + r.top, g.cols.ends[i] - s, r.height)
      cols.appendChild(d)
    })
  }

  function tick() {
    raf = requestAnimationFrame(tick)
    const c = drag?.comp ?? selectedItem()
    const el = c?.getEl()
    if (!c || !el || !el.isConnected) {
      box.style.display = 'none'
      if (!drag) {
        cols.style.display = 'none'
        ghost.style.display = 'none'
      }
      return
    }
    const o = offset()
    const r = el.getBoundingClientRect()
    box.style.display = 'block'
    place(box, o.x + r.left, o.y + r.top, r.width, r.height)
    if (drag?.active) {
      const g = drag.g
      const p = drag.current
      ghost.style.display = 'block'
      place(ghost, o.x + g.cols.starts[p.c1 - 1], o.y + g.rows.starts[p.r1 - 1], g.cols.ends[p.c2 - 2] - g.cols.starts[p.c1 - 1], g.rows.ends[p.r2 - 2] - g.rows.starts[p.r1 - 1])
    } else {
      ghost.style.display = 'none'
    }
  }
  raf = requestAnimationFrame(tick)

  function begin(handle: Handle, comp: Component, el: HTMLElement, x: number, y: number) {
    const sectionEl = comp.parent()?.getEl()
    if (!sectionEl) return
    const g = geometry(sectionEl)
    const rect = el.getBoundingClientRect()
    const start = placementOf(g, el)
    const others: { comp: Component; p: Placement }[] = []
    comp.parent()?.components().forEach((sib: Component) => {
      const sel = sib.getEl()
      if (sib !== comp && sel) others.push({ comp: sib, p: placementOf(g, sel) })
    })
    drag = { handle, comp, el, g, start, rect, x, y, current: start, active: true, others }
    cols.style.display = 'block'
    drawCols(sectionEl, g)
    layer.classList.add('is-dragging')
    const doc = el.ownerDocument
    doc.body.style.userSelect = 'none'
    doc.getSelection()?.removeAllRanges()
  }

  function update(x: number, y: number) {
    if (!drag) return
    const { g, start, rect, handle } = drag
    const dx = x - drag.x
    const dy = y - drag.y
    const nCols = g.cols.starts.length
    const nRows = g.rows.starts.length
    const p = { ...start }
    if (handle === 'move') {
      const span = start.c2 - start.c1
      const rspan = start.r2 - start.r1
      const dc = nearest(g.cols.starts, rect.left + dx) - nearest(g.cols.starts, rect.left)
      const dr = nearest(g.rows.starts, rect.top + dy) - nearest(g.rows.starts, rect.top)
      p.c1 = Math.min(Math.max(1, start.c1 + dc), nCols - span + 1)
      p.c2 = p.c1 + span
      p.r1 = Math.min(Math.max(1, start.r1 + dr), nRows - rspan + 1)
      p.r2 = p.r1 + rspan
    } else {
      const step = (list: number[], v: number, d: number) => nearest(list, v + d) - nearest(list, v)
      if (handle.includes('w')) p.c1 = Math.max(1, Math.min(start.c1 + step(g.cols.starts, rect.left, dx), start.c2 - 1))
      if (handle.includes('e')) p.c2 = Math.min(nCols + 1, Math.max(start.c2 + step(g.cols.ends, rect.right, dx), start.c1 + 1))
      if (handle.includes('n')) p.r1 = Math.max(1, Math.min(start.r1 + step(g.rows.starts, rect.top, dy), start.r2 - 1))
      if (handle.includes('s')) p.r2 = Math.max(start.r2 + step(g.rows.ends, rect.bottom, dy), start.r1 + 1)
    }
    drag.current = p
    const st = { ...placementStyle(p), ...(handle === 'move' ? {} : { ...fillStyle(drag.comp, start, p), ...heightStyle(drag.comp, start, p) }) }
    for (const [k, v] of Object.entries(st)) drag.el.style.setProperty(k, v)
  }

  function end(commit: boolean) {
    if (!drag) return
    const drag0 = drag
    const { comp, el, current, start, others } = drag
    for (const k of ['grid-column', 'grid-row', 'aspect-ratio', 'justify-self', 'align-self', 'width', 'height']) el.style.removeProperty(k)
    el.ownerDocument.body.style.userSelect = ''
    drag = null
    layer.classList.remove('is-dragging')
    cols.style.display = 'none'
    ghost.style.display = 'none'
    const changed = current.c1 !== start.c1 || current.c2 !== start.c2 || current.r1 !== start.r1 || current.r2 !== start.r2
    if (commit && changed) {
      if (drag0.handle !== 'move') writeFill(editor, comp, fillStyle(comp, start, current))
      writePlacement(editor, comp, current, mediaFor(editor), drag0.handle === 'move' ? {} : heightStyle(comp, start, current))
      if (drag0.handle.includes('s')) for (const o of pushDown(start, current, others)) writePlacement(editor, o.comp, o.p)
      onChange()
    }
  }

  box.addEventListener('pointerdown', (e) => {
    const h = (e.target as HTMLElement).dataset.h as Handle | undefined
    const c = selectedItem()
    const el = c?.getEl()
    if (!h || !c || !el || e.button !== 0) return
    e.preventDefault()
    e.stopPropagation()
    ;(e.target as HTMLElement).setPointerCapture(e.pointerId)
    const o = offset()
    begin(h, c, el, e.clientX - o.fx, e.clientY - o.fy)
  })
  box.addEventListener('pointermove', (e) => {
    if (!drag) return
    const o = offset()
    update(e.clientX - o.fx, e.clientY - o.fy)
  })
  box.addEventListener('pointerup', () => end(true))
  box.addEventListener('pointercancel', () => end(false))

  const onToolbarDown = (e: PointerEvent) => {
    const tb = (e.target as Element | null)?.closest?.('.pz-tb-move') as HTMLElement | null
    const c = selectedItem()
    const el = c?.getEl()
    if (!tb || !c || !el || e.button !== 0) return
    e.preventDefault()
    e.stopPropagation()
    tb.setPointerCapture(e.pointerId)
    const o = offset()
    begin('move', c, el, e.clientX - o.fx, e.clientY - o.fy)
    const move = (ev: PointerEvent) => {
      const p = offset()
      update(ev.clientX - p.fx, ev.clientY - p.fy)
    }
    const stop = (ev: PointerEvent) => {
      tb.removeEventListener('pointermove', move)
      tb.removeEventListener('pointerup', stop)
      tb.removeEventListener('pointercancel', stop)
      end(ev.type === 'pointerup')
    }
    tb.addEventListener('pointermove', move)
    tb.addEventListener('pointerup', stop)
    tb.addEventListener('pointercancel', stop)
  }
  document.addEventListener('pointerdown', onToolbarDown, true)

  let frameDoc: Document | null = null
  const itemAt = (target: Element | null): Component | undefined => {
    const el = target?.closest?.('.pz-section > *')
    if (!el) return undefined
    const sections = editor.getWrapper()?.components().filter((x: Component) => isSection(x)) ?? []
    for (const section of sections) {
      const found = section.components().find((child: Component) => child.getEl() === el)
      if (found) return found
    }
    return undefined
  }
  const onDown = (e: PointerEvent) => {
    if (e.button !== 0 || editor.getEditing()) return
    const c = itemAt(e.target as Element)
    const el = c?.getEl()
    if (!c || !el) return
    pending = { comp: c, el, x: e.clientX, y: e.clientY, id: e.pointerId }
  }
  const onMove = (e: PointerEvent) => {
    if (drag) {
      update(e.clientX, e.clientY)
      return
    }
    if (!pending || Math.hypot(e.clientX - pending.x, e.clientY - pending.y) < 6) return
    if (editor.getEditing()) {
      pending = null
      return
    }
    if (editor.getSelected() !== pending.comp) editor.select(pending.comp)
    begin('move', pending.comp, pending.el, pending.x, pending.y)
    pending = null
    update(e.clientX, e.clientY)
  }
  const onUp = () => {
    pending = null
    if (drag) end(true)
  }
  const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && drag) end(false)
  }
  const bindFrame = () => {
    const doc = frame()?.contentDocument
    if (!doc || doc === frameDoc) return
    frameDoc = doc
    doc.addEventListener('pointerdown', onDown, true)
    doc.addEventListener('pointermove', onMove, true)
    doc.addEventListener('pointerup', onUp, true)
    doc.addEventListener('keydown', onKey)
  }
  editor.on('canvas:frame:load', bindFrame)
  bindFrame()

  return {
    destroy() {
      cancelAnimationFrame(raf)
      document.removeEventListener('pointerdown', onToolbarDown, true)
      layer.remove()
      if (frameDoc) {
        frameDoc.removeEventListener('pointerdown', onDown, true)
        frameDoc.removeEventListener('pointermove', onMove, true)
        frameDoc.removeEventListener('pointerup', onUp, true)
        frameDoc.removeEventListener('keydown', onKey)
      }
    },
  }
}
