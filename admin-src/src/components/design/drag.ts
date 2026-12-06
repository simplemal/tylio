import type { Component, Editor } from 'grapesjs'
import { hasClass, isContainer, isItem, isSection } from './setup'

interface Drop {
  container: Component
  at: number
  line: { x: number; y: number; w: number; h: number }
  box: DOMRect
}

const viewModel = (el: Element | null): Component | undefined => (el as unknown as { __gjsv?: { model?: Component } } | null)?.__gjsv?.model

function componentAt(el: Element | null): Component | undefined {
  let x: Element | null = el
  while (x) {
    const m = viewModel(x)
    if (m) return m
    x = x.parentElement
  }
  return undefined
}

const movable = (c: Component | undefined): boolean => !!c && (isItem(c) || isSection(c)) && c.get('selectable') !== false

function contains(a: Component, b: Component | undefined): boolean {
  let x = b
  while (x) {
    if (x === a) return true
    x = x.parent()
  }
  return false
}

export function attachDrag(editor: Editor, onChange: () => void) {
  const canvasEl = editor.Canvas.getElement() as HTMLElement
  const layer = document.createElement('div')
  layer.className = 'pz-dnd'
  const line = document.createElement('div')
  line.className = 'pz-dnd__line'
  const box = document.createElement('div')
  box.className = 'pz-dnd__box'
  layer.append(box, line)
  canvasEl.appendChild(layer)

  let pending: null | { comp: Component; x: number; y: number } = null
  let drag: null | { comp: Component; el: HTMLElement; drop: Drop | null; prev: { opacity: string; pe: string } } = null
  let swallowUntil = 0
  let frameDoc: Document | null = null

  const frame = () => editor.Canvas.getFrameEl() as HTMLIFrameElement | undefined
  const offset = () => {
    const fr = frame()?.getBoundingClientRect()
    const cr = canvasEl.getBoundingClientRect()
    return { x: (fr?.left ?? 0) - cr.left, y: (fr?.top ?? 0) - cr.top, fx: fr?.left ?? 0, fy: fr?.top ?? 0 }
  }
  const place = (el: HTMLElement, l: number, t: number, w: number, h: number) => {
    const o = offset()
    el.style.display = 'block'
    el.style.transform = `translate(${o.x + l}px, ${o.y + t}px)`
    el.style.width = `${Math.max(2, w)}px`
    el.style.height = `${Math.max(2, h)}px`
  }

  function pick(target: Element | null): Component | undefined {
    const hit = componentAt(target)
    const sel = editor.getSelected()
    if (sel && movable(sel) && !isSection(sel) && contains(sel, hit)) return sel
    let c = hit
    while (c && !movable(c)) c = c.parent()
    return c
  }

  function dropAt(x: number, y: number): Drop | null {
    if (!drag || !frameDoc) return null
    const dragged = drag.comp
    const hit = frameDoc.elementFromPoint(x, y)
    let container: Component | undefined
    if (isSection(dragged)) {
      container = editor.getWrapper() ?? undefined
    } else {
      let c = componentAt(hit)
      while (c && !(isContainer(c) && !contains(dragged, c))) c = c.parent()
      container = c
    }
    const cel = container?.getEl()
    if (!container || !cel) return null
    const cs = frameDoc.defaultView!.getComputedStyle(cel)
    const row = cs.display.includes('flex') && cs.flexDirection.startsWith('row')
    const cbox = cel.getBoundingClientRect()
    const padL = parseFloat(cs.paddingLeft) || 0
    const padR = parseFloat(cs.paddingRight) || 0
    const padT = parseFloat(cs.paddingTop) || 0
    const kids = container
      .components()
      .filter((k: Component) => k !== dragged && !hasClass(k, 'pz-over') && (isSection(dragged) ? isSection(k) : true))
      .map((k: Component) => ({ k, r: k.getEl()?.getBoundingClientRect() }))
      .filter((o): o is { k: Component; r: DOMRect } => !!o.r && o.r.width + o.r.height > 0)
    const coll = container.components()
    if (!kids.length) {
      return { container, at: coll.length, box: cbox, line: { x: cbox.left + padL, y: cbox.top + padT, w: cbox.width - padL - padR, h: 3 } }
    }
    if (!row) {
      const next = kids.find((o) => o.r.top + o.r.height / 2 > y)
      const prev = next ? kids[kids.indexOf(next) - 1] : kids[kids.length - 1]
      const ly = next && prev ? (prev.r.bottom + next.r.top) / 2 : next ? next.r.top - 4 : prev!.r.bottom + 4
      const left = isSection(dragged) ? cbox.left : cbox.left + padL
      const width = isSection(dragged) ? cbox.width : cbox.width - padL - padR
      return { container, at: next ? coll.indexOf(next.k) : coll.length, box: cbox, line: { x: left, y: ly - 1, w: width, h: 3 } }
    }
    const lines: { top: number; bottom: number; items: typeof kids }[] = []
    for (const o of kids) {
      const l = lines.find((ln) => o.r.top < ln.bottom - 2 && o.r.bottom > ln.top + 2)
      if (l) {
        l.items.push(o)
        l.top = Math.min(l.top, o.r.top)
        l.bottom = Math.max(l.bottom, o.r.bottom)
      } else lines.push({ top: o.r.top, bottom: o.r.bottom, items: [o] })
    }
    const ln = lines.find((l) => y >= l.top && y <= l.bottom) ?? lines.reduce((a, b) => (Math.abs((a.top + a.bottom) / 2 - y) <= Math.abs((b.top + b.bottom) / 2 - y) ? a : b))
    const next = ln.items.find((o) => o.r.left + o.r.width / 2 > x)
    const prev = next ? ln.items[ln.items.indexOf(next) - 1] : ln.items[ln.items.length - 1]
    const lx = next && prev ? (prev.r.right + next.r.left) / 2 : next ? next.r.left - 4 : prev!.r.right + 4
    let at: number
    if (next) at = coll.indexOf(next.k)
    else {
      const after = kids[kids.indexOf(prev!) + 1]
      at = after ? coll.indexOf(after.k) : coll.length
    }
    return { container, at, box: cbox, line: { x: lx - 1, y: ln.top, w: 3, h: ln.bottom - ln.top } }
  }

  function begin(comp: Component) {
    const el = comp.getEl()
    if (!el) return
    if (editor.getSelected() !== comp) editor.select(comp)
    drag = { comp, el, drop: null, prev: { opacity: el.style.opacity, pe: el.style.pointerEvents } }
    el.style.opacity = '0.35'
    el.style.pointerEvents = 'none'
    if (frameDoc) frameDoc.body.style.userSelect = 'none'
    frameDoc?.getSelection()?.removeAllRanges()
    layer.classList.add('is-on')
  }

  function update(x: number, y: number) {
    if (!drag) return
    const d = dropAt(x, y)
    drag.drop = d
    if (!d) {
      line.style.display = 'none'
      box.style.display = 'none'
      return
    }
    place(line, d.line.x, d.line.y, d.line.w, d.line.h)
    if (d.container.is('wrapper')) box.style.display = 'none'
    else place(box, d.box.left, d.box.top, d.box.width, d.box.height)
  }

  function end(commit: boolean) {
    if (!drag) return
    const { comp, el, drop, prev } = drag
    el.style.opacity = prev.opacity
    el.style.pointerEvents = prev.pe
    if (frameDoc) frameDoc.body.style.userSelect = ''
    drag = null
    layer.classList.remove('is-on')
    line.style.display = 'none'
    box.style.display = 'none'
    swallowUntil = Date.now() + 250
    if (!commit || !drop) return
    const sameSpot = drop.container === comp.parent() && (drop.at === comp.index() || drop.at === comp.index() + 1)
    if (sameSpot) return
    comp.move(drop.container, { at: drop.at })
    editor.select(comp)
    onChange()
  }

  const onDown = (e: PointerEvent) => {
    if (e.button !== 0 || editor.getEditing() || e.shiftKey || e.metaKey || e.ctrlKey) return
    const c = pick(e.target as Element)
    if (!c) return
    pending = { comp: c, x: e.clientX, y: e.clientY }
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
    begin(pending.comp)
    pending = null
    update(e.clientX, e.clientY)
  }
  const onUp = () => {
    pending = null
    if (drag) end(true)
  }
  const onClick = (e: MouseEvent) => {
    if (Date.now() < swallowUntil) {
      e.preventDefault()
      e.stopPropagation()
    }
  }
  const onKey = (e: KeyboardEvent) => {
    if (e.key === 'Escape' && drag) end(false)
  }

  const onToolbarDown = (e: PointerEvent) => {
    const tb = (e.target as Element | null)?.closest?.('.pz-tb-move') as HTMLElement | null
    const c = editor.getSelected()
    if (!tb || !c || !movable(c) || e.button !== 0) return
    e.preventDefault()
    e.stopPropagation()
    tb.setPointerCapture(e.pointerId)
    begin(c)
    const local = (ev: PointerEvent) => {
      const o = offset()
      return [ev.clientX - o.fx, ev.clientY - o.fy] as const
    }
    const move = (ev: PointerEvent) => update(...local(ev))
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
  document.addEventListener('keydown', onKey)

  const bindFrame = () => {
    const doc = frame()?.contentDocument
    if (!doc || doc === frameDoc) return
    frameDoc = doc
    doc.addEventListener('pointerdown', onDown, true)
    doc.addEventListener('pointermove', onMove, true)
    doc.addEventListener('pointerup', onUp, true)
    doc.addEventListener('click', onClick, true)
    doc.addEventListener('keydown', onKey)
  }
  editor.on('canvas:frame:load', bindFrame)
  bindFrame()

  return {
    destroy() {
      document.removeEventListener('pointerdown', onToolbarDown, true)
      document.removeEventListener('keydown', onKey)
      layer.remove()
      if (frameDoc) {
        frameDoc.removeEventListener('pointerdown', onDown, true)
        frameDoc.removeEventListener('pointermove', onMove, true)
        frameDoc.removeEventListener('pointerup', onUp, true)
        frameDoc.removeEventListener('click', onClick, true)
        frameDoc.removeEventListener('keydown', onKey)
      }
    },
  }
}
