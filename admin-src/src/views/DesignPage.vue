<script setup lang="ts">
import 'grapesjs/dist/css/grapes.min.css'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { onBeforeRouteLeave, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import type { AssetsCustomData, Block as GjsBlock, Component, Editor } from 'grapesjs'
import { api } from '../api'
import type { MediaItem, PageData } from '../types'
import { useConfirm } from '../composables/useConfirm'
import { slugError, slugify, usePages, type PageBlockRow } from '../composables/usePages'
import MediaLibraryDialog from '../components/MediaLibraryDialog.vue'
import MediaPicker from '../components/MediaPicker.vue'
import IconPicker from '../components/IconPicker.vue'
import {
  PLACEHOLDER_IMG,
  applySiteStyles,
  createDesignEditor,
  designBlocks,
  ensureClass,
  hasClass,
  isContainer,
  isItem,
  isSection,
  isStack,
  loadSiteStyles,
  syncComputedDefaults,
  ownClass,
  type SiteStyles,
  type FluidRequest,
  type TextLinkRequest,
  stylePropertyAt,
} from '../components/design/setup'
import { joinClamp, splitClamp, type ClampParts } from '../components/design/fluid'
import { attachHandles, canGroup, group, initNew, ungroup } from '../components/design/layout'
import LayoutPanel from '../components/design/LayoutPanel.vue'
import { attachDrag } from '../components/design/drag'
import { blocksToVisual } from '../components/design/convert'
import ColorPop from '../components/design/ColorPop.vue'

const { t } = useI18n()
const { confirm } = useConfirm()
const props = defineProps<{ id: string }>()
const router = useRouter()
const { load, linkedBy, pages } = usePages()

type Tab = 'add' | 'style' | 'settings' | 'layers' | 'page'
const tabs: { id: Tab; icon: string }[] = [
  { id: 'add', icon: 'lucide:plus' },
  { id: 'style', icon: 'lucide:paintbrush' },
  { id: 'settings', icon: 'lucide:sliders-horizontal' },
  { id: 'layers', icon: 'lucide:layers' },
  { id: 'page', icon: 'lucide:file-text' },
]

const page = ref<PageBlockRow | null>(null)
const savedMeta = ref('')
const tab = ref<Tab>('page')
const device = ref<'desktop' | 'mobile'>('desktop')
const changes = ref(0)
const saving = ref(false)
const slugTouched = ref(false)
const selected = shallowRef<Component | null>(null)
const selVersion = ref(0)
const mediaOpen = ref(false)
const importOpen = ref(false)
const iconOpen = ref(false)
const importHtml = ref('')
const importMode = ref<'replace' | 'append'>('replace')
const linkReq = shallowRef<TextLinkRequest | null>(null)
const fluidReq = shallowRef<FluidRequest | null>(null)
const fluid = ref<ClampParts>(['', '', ''])
const linkHref = ref('')
const linkBlank = ref(false)
const linkInput = ref<HTMLInputElement | null>(null)
const pageLinks = computed(() =>
  pages.value
    .map((p) => ({ url: `/${(p.data as PageData).slug ?? ''}`, title: (p.data as PageData).title ?? '' }))
    .filter((p) => p.url !== '/'),
)
let mediaTarget: ((m: MediaItem) => void) | null = null

const canvasEl = ref<HTMLElement | null>(null)
const stylesEl = ref<HTMLElement | null>(null)
const traitsEl = ref<HTMLElement | null>(null)
const layersEl = ref<HTMLElement | null>(null)
const selectorsEl = ref<HTMLElement | null>(null)
const editor = shallowRef<Editor | null>(null)
let handles: { destroy: () => void } | null = null
let dragger: { destroy: () => void } | null = null
let site: SiteStyles | null = null
let autoPlace = true
const selCount = ref(0)

const blocks = computed(() => designBlocks(t))
const data = computed(() => (page.value?.data ?? {}) as PageData)
const metaJson = computed(() => JSON.stringify({ title: data.value.title, slug: data.value.slug, description: data.value.description, image: data.value.image, indexable: !!data.value.indexable }))
const isDirty = computed(() => changes.value > 0 || (!!page.value && metaJson.value !== savedMeta.value))
const slugProblem = computed(() => (page.value ? slugError(data.value.slug ?? '', page.value.id) : ''))
const linkedName = computed(() => (page.value ? linkedBy.value[page.value.id] : undefined))
const host = window.location.host

const sel = computed(() => {
  void selVersion.value
  const c = selected.value
  if (!c) return null
  const img = hasClass(c, 'pz-image') ? c.components().at(0) : null
  return {
    name: c.getName(),
    cls: ownClass(c) ?? '',
    isImage: hasClass(c, 'pz-image'),
    isButton: hasClass(c, 'pz-btn'),
    isLink: c.get('tagName') === 'a',
    isSection: isSection(c),
    isItem: isItem(c),
    ghost: hasClass(c, 'pz-btn--ghost'),
    href: String(c.getAttributes().href ?? ''),
    blank: c.getAttributes().target === '_blank',
    src: img ? String(img.get('src') ?? '') : '',
    alt: img ? String(img.getAttributes().alt ?? '') : '',
    fit: styleOf(c, '--pz-fit') || 'cover',
    anchor: String(c.get('attributes')?.id ?? ''),
    tip: String(c.getAttributes().title ?? ''),
    ...buttonIcon(c),
  }
})

function buttonIcon(c: Component): { icon: string; iconAfter: boolean } {
  const comps = c.components()
  const i = comps.findIndex((x: Component) => x.get('tagName') === 'iconify-icon')
  if (i < 0) return { icon: '', iconAfter: false }
  return { icon: String(comps.at(i).getAttributes().icon ?? ''), iconAfter: i > 0 }
}

function setButtonIcon(name: string, after = sel.value?.iconAfter ?? false) {
  const c = selected.value
  if (!c) return
  c.components()
    .filter((x: Component) => x.get('tagName') === 'iconify-icon')
    .forEach((x: Component) => x.remove())
  if (/^(lucide|simple-icons):[a-z0-9-]+$/.test(name)) c.components().add(`<iconify-icon icon="${name}"></iconify-icon>`, after ? {} : { at: 0 })
  bump()
}

function styleOf(c: Component, prop: string): string {
  const cls = ownClass(c)
  const rule = cls ? editor.value?.Css.getRule(`.${cls}`) : null
  return String((rule?.getStyle() as Record<string, string> | undefined)?.[prop] ?? '')
}

function setStyle(c: Component, style: Record<string, string>, media = '') {
  const ed = editor.value
  const cls = ed ? ensureClass(ed, c) : undefined
  if (!ed || !cls) return
  ed.Css.setRule(`.${cls}`, style, { atRuleType: media ? 'media' : '', atRuleParams: media, addStyles: true } as never)
  selVersion.value++
}

function bump() {
  changes.value++
  selVersion.value++
}

let savedSnap: string | null = null
let snapTimer = 0
function snapshot(ed: Editor) {
  const wrapper = ed.getWrapper()
  return `${wrapper ? wrapper.getInnerHTML() : ''}\n${ed.getCss({ avoidProtected: true, keepUnusedStyles: false }) ?? ''}`
}
watch(changes, (n) => {
  window.clearTimeout(snapTimer)
  if (n === 0 || savedSnap === null) return
  snapTimer = window.setTimeout(() => {
    const ed = editor.value
    if (ed && savedSnap !== null && changes.value > 0 && snapshot(ed) === savedSnap) changes.value = 0
  }, 300)
})

async function init() {
  if (!page.value || !canvasEl.value || !stylesEl.value || !traitsEl.value || !layersEl.value || !selectorsEl.value) return
  const d = data.value
  const visual = (d.content ?? []).find((b) => b.type === 'visual')
  const fresh = !visual && !d.design?.project
  const converted = fresh ? blocksToVisual(d.content ?? []) : null
  const ed = createDesignEditor({
    t,
    mounts: { canvas: canvasEl.value, styles: stylesEl.value, traits: traitsEl.value, layers: layersEl.value, selectors: selectorsEl.value },
    project: d.design?.project,
    html: visual?.html ?? converted?.html ?? starter(),
    css: visual?.css ?? converted?.css ?? '',
  })
  editor.value = ed
  const sitePromise = loadSiteStyles(`/api/preview?only=${page.value.id}&view=page&t=${Date.now()}`).catch(() => null)
  const paint = async () => {
    site = site ?? (await sitePromise)
    const doc = ed.Canvas.getDocument()
    if (doc && site) applySiteStyles(doc, site)
    readAccent()
  }
  ed.on('canvas:frame:load', paint)
  ed.on('load', () => {
    void paint()
    handles = attachHandles(ed, bump)
    dragger = attachDrag(ed, bump)
    setTimeout(() => {
      ed.UndoManager.clear()
      savedSnap = fresh ? null : snapshot(ed)
      changes.value = fresh ? 1 : 0
      ed.on('update', () => changes.value++)
      if (converted) fitImageRatios(ed)
    }, 300)
    ed.on('component:add', (c: Component, opts?: object) => {
      const o = (opts ?? {}) as { fromUndo?: boolean; action?: string; temporary?: boolean }
      if (!autoPlace || o.fromUndo || o.temporary || o.action === 'move-component' || !isItem(c)) return
      requestAnimationFrame(() => {
        initNew(ed, c)
        if (hasClass(c, 'pz-image') && String(c.components().at(0)?.get('src') ?? '').startsWith('data:')) pickImage(c)
      })
    })
  })
  ed.Keymaps.add('pz:deselect', 'esc', () => {
    if (!ed.getEditing()) ed.selectRemove(ed.getSelectedAll())
  })
  ed.Keymaps.add('pz:group', '⌘+g, ctrl+g', () => groupSelected(), { prevent: true })
  ed.Keymaps.add('pz:ungroup', '⌘+shift+g, ctrl+shift+g', () => ungroupSelected(), { prevent: true })
  ed.on('component:selected component:deselected', () => {
    if (ed.getSelected()?.is('wrapper')) {
      ed.selectRemove(ed.getSelectedAll())
      return
    }
    syncSoon()
    selected.value = ed.getSelected() ?? null
    selCount.value = ed.getSelectedAll().length
    selVersion.value++
    if (selected.value && tab.value === 'page') tab.value = 'style'
    if (!selected.value && (tab.value === 'style' || tab.value === 'settings')) tab.value = 'page'
  })
  ed.on('component:update component:styleUpdate pz:layout', () => {
    selVersion.value++
    syncSoon()
  })
  ed.on('change:device', () => setTimeout(syncSoon, 350))
  ed.on('pz:pick-image', (c: Component) => pickImage(c))
  ed.on('pz:duplicate', duplicate)
  ed.on('pz:ungroup', ungroupSelected)
  ed.on('pz:fluid', openFluid)
  ed.on('pz:text-link', (req: TextLinkRequest) => {
    linkReq.value = req
    linkHref.value = req.href
    linkBlank.value = req.blank
    void nextTick(() => linkInput.value?.focus())
  })
  ed.on('asset:custom', (p: AssetsCustomData) => {
    if (!p.open) return
    openMedia((m) => {
      const asset = ed.Assets.add({ src: m.url })
      p.select(asset, true)
      p.close()
    })
  })
  ed.on('block:custom', (p: { dragStart: (b: GjsBlock, ev?: Event) => void; dragStop: (cancel?: boolean) => void }) => {
    blockDrag = p
  })
  for (const b of blocks.value) ed.Blocks.add(b.id, { label: b.label, content: b.content })
}

function fitImageRatios(ed: Editor) {
  const walk = (c: Component) => {
    if (hasClass(c, 'pz-image') && !styleOf(c, '--pz-ar')) {
      const src = String(c.components().at(0)?.get('src') ?? '')
      if (src && !src.startsWith('data:')) {
        const img = new Image()
        img.onload = () => img.naturalWidth && img.naturalHeight && setStyle(c, { '--pz-ar': `${img.naturalWidth} / ${img.naturalHeight}` })
        img.src = src
      }
    }
    c.components().forEach(walk)
  }
  ed.getWrapper()?.components().forEach(walk)
}

function syncSoon() {
  const ed = editor.value
  if (ed) setTimeout(() => syncComputedDefaults(ed, stylesEl.value, t('design.style.auto')), 30)
}

let blockDrag: { dragStart: (b: GjsBlock, ev?: Event) => void; dragStop: (cancel?: boolean) => void } | null = null

function starter(): string {
  const title = data.value.title || t('design.blocks.heroTitle')
  return `<section class="pz-section"><div class="pz-text pz-w-fill"><h1>${title.replace(/</g, '&lt;')}</h1><p>${t('design.blocks.heroText')}</p></div></section>`
}

function onBlockDragStart(id: string, e: DragEvent) {
  const b = editor.value?.Blocks.get(id)
  if (b && blockDrag) blockDrag.dragStart(b, e)
}
function onBlockDragEnd() {
  blockDrag?.dragStop(false)
}

function sectionOf(c: Component | undefined | null): Component | undefined {
  let x = c
  while (x && !isSection(x)) x = x.parent()
  return x ?? undefined
}

function currentSection(): Component | undefined {
  const ed = editor.value
  if (!ed) return undefined
  const found = sectionOf(ed.getSelected())
  if (found) return found
  const all = ed.getWrapper()?.components().filter((x: Component) => isSection(x)) ?? []
  return all[all.length - 1]
}

function addBlock(id: string) {
  const ed = editor.value
  const b = blocks.value.find((x) => x.id === id)
  const wrapper = ed?.getWrapper()
  if (!ed || !b || !wrapper) return
  if (b.section) {
    const cur = currentSection()
    const at = cur ? wrapper.components().indexOf(cur) + 1 : wrapper.components().length
    const [added] = wrapper.append(b.content, { at })
    if (added) {
      ed.select(added)
      added.getEl()?.scrollIntoView({ behavior: 'smooth', block: 'center' })
    }
    return
  }
  const cur = ed.getSelected()
  let added: Component | undefined
  if (cur && isContainer(cur)) [added] = cur.append(b.content)
  else if (cur && isItem(cur)) [added] = (cur.parent() as Component).append(b.content, { at: cur.index() + 1 })
  else {
    let section = currentSection()
    if (!section) [section] = wrapper.append('<section class="pz-section"></section>')
    ;[added] = section.append(b.content)
  }
  if (added) {
    ed.select(added)
    added.getEl()?.scrollIntoView({ behavior: 'smooth', block: 'center' })
  }
}

function groupSelected() {
  const ed = editor.value
  if (!ed || ed.getEditing()) return
  const list = ed.getSelectedAll()
  if (!canGroup(list)) return
  group(ed, list)
  bump()
}

function ungroupSelected() {
  const ed = editor.value
  const c = ed?.getSelected()
  if (!ed || ed.getEditing() || !c || !isStack(c)) return
  ungroup(ed, c)
  bump()
}

function pickImage(c: Component) {
  openMedia((m) => {
    const img = c.components().at(0)
    if (img) img.set('src', m.url)
    else c.append({ type: 'image', src: m.url })
    if (m.width && m.height) setStyle(c, { '--pz-ar': `${m.width} / ${m.height}` })
    bump()
  })
}

function openMedia(cb: (m: MediaItem) => void) {
  mediaTarget = cb
  mediaOpen.value = true
}
function onMediaPick(m: MediaItem) {
  mediaOpen.value = false
  mediaTarget?.(m)
  mediaTarget = null
}

const pageAccent = ref('')
const siteAccent = ref('#000000')
const ACCENT_RULE = ':root'

function readAccent() {
  const ed = editor.value
  if (!ed) return
  const style = (ed.Css.getRule(ACCENT_RULE)?.getStyle() ?? {}) as Record<string, string>
  pageAccent.value = String(style['--accent'] ?? '')
  const found = site?.inline.map((css) => /--accent\s*:\s*([^;}\s]+)/.exec(css)?.[1]).find(Boolean)
  if (found) siteAccent.value = toHex(found)
}

function toHex(color: string): string {
  if (/^#[0-9a-f]{6}$/i.test(color)) return color
  const ctx = document.createElement('canvas').getContext('2d')
  if (!ctx) return '#000000'
  ctx.fillStyle = color
  return /^#[0-9a-f]{6}$/i.test(ctx.fillStyle) ? ctx.fillStyle : '#000000'
}

interface ColorTarget {
  anchor: DOMRect
  value: string
  accent: string
  accentValue: string
  accentLabel: string
  clearable: boolean
  apply: (value: string) => void
}
const colorPop = shallowRef<ColorTarget | null>(null)

function onColorClick(e: Event) {
  const swatch = (e.target as Element | null)?.closest?.('.gjs-field-color-picker, .gjs-field-colorp')
  if (!swatch) return
  e.preventDefault()
  e.stopPropagation()
  if (e.type !== 'click') return
  const ed = editor.value
  const prop = ed ? stylePropertyAt(ed, swatch) : undefined
  if (!prop) return
  colorPop.value = {
    anchor: swatch.getBoundingClientRect(),
    value: prop.hasValue?.() === false ? '' : String(prop.getValue() ?? ''),
    accent: pageAccent.value || siteAccent.value,
    accentValue: 'var(--accent)',
    accentLabel: t('design.color.theme'),
    clearable: true,
    apply: (v) => {
      prop.upValue(v)
      syncSoon()
    },
  }
}

function openAccentColor(e: MouseEvent) {
  colorPop.value = {
    anchor: (e.currentTarget as HTMLElement).getBoundingClientRect(),
    value: pageAccent.value,
    accent: siteAccent.value,
    accentValue: '',
    accentLabel: t('design.pageAccentSite'),
    clearable: false,
    apply: setPageAccent,
  }
}

function onColorPick(value: string) {
  colorPop.value?.apply(value)
  colorPop.value = null
}

function setPageAccent(value: string) {
  const ed = editor.value
  if (!ed) return
  const v = value.trim()
  const rule = ed.Css.getRule(ACCENT_RULE)
  const style = { ...((rule?.getStyle() ?? {}) as Record<string, string>) }
  delete style['--accent']
  delete style['--acc']
  if (v) Object.assign(style, { '--accent': v, '--acc': v })
  if (rule) rule.setStyle(style)
  else if (v) ed.Css.setRule(ACCENT_RULE, style)
  pageAccent.value = v
}

const MOBILE_WIDTH = 390
const frameWidth = ref<number | null>(null)
const canvasWrap = ref<HTMLElement | null>(null)
const canvasW = ref(0)
const resizingWidth = ref(false)
const shownWidth = computed(() => Math.min(frameWidth.value ?? canvasW.value, canvasW.value))
const widthRange = computed(() => (device.value === 'mobile' ? [320, 767] : [768, Infinity]))
let canvasObserver: ResizeObserver | null = null

function applyWidth() {
  const ed = editor.value
  if (!ed) return
  ed.Devices.get(device.value)?.set('width', frameWidth.value ? `${frameWidth.value}px` : '')
  ;(ed.Canvas.getModel() as unknown as { updateDevice: () => void }).updateDevice()
}

function setDevice(d: 'desktop' | 'mobile') {
  device.value = d
  frameWidth.value = d === 'mobile' ? MOBILE_WIDTH : null
  editor.value?.setDevice(d)
  applyWidth()
  setTimeout(() => selVersion.value++, 350)
}

function resetWidth() {
  frameWidth.value = device.value === 'mobile' ? MOBILE_WIDTH : null
  applyWidth()
}

function startWidthDrag(e: PointerEvent) {
  const wrap = canvasWrap.value
  if (!wrap || e.button !== 0) return
  e.preventDefault()
  const handle = e.currentTarget as HTMLElement
  handle.setPointerCapture(e.pointerId)
  resizingWidth.value = true
  const move = (ev: PointerEvent) => {
    const r = wrap.getBoundingClientRect()
    const [min, max] = widthRange.value
    const w = Math.round(Math.min(max, Math.max(min, Math.abs(ev.clientX - (r.left + r.width / 2)) * 2)))
    frameWidth.value = device.value === 'desktop' && w >= r.width - 4 ? null : Math.min(w, Math.floor(r.width))
    applyWidth()
  }
  const stop = () => {
    resizingWidth.value = false
    handle.removeEventListener('pointermove', move)
    handle.removeEventListener('pointerup', stop)
    handle.removeEventListener('pointercancel', stop)
  }
  handle.addEventListener('pointermove', move)
  handle.addEventListener('pointerup', stop)
  handle.addEventListener('pointercancel', stop)
}

function setAttr(name: string, value: string | null) {
  const c = selected.value
  if (!c) return
  if (value === null || value === '') c.removeAttributes(name)
  else c.addAttributes({ [name]: value })
  bump()
}

function setAnchor(v: string) {
  const id = v.trim().toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9_-]+/g, '-').replace(/^[^a-z]+|-+$/g, '').slice(0, 64)
  const c = selected.value
  if (!c) return
  if (!id || id === 'pz') c.removeAttributes('id', { idUpdate: true } as Parameters<Component['removeAttributes']>[1])
  else c.addAttributes({ id })
  bump()
}

function setImageAlt(v: string) {
  const img = selected.value?.components().at(0)
  if (!img) return
  img.addAttributes({ alt: v })
  bump()
}

function setButtonStyle(ghost: boolean) {
  const c = selected.value
  if (!c) return
  if (ghost) c.addClass('pz-btn--ghost')
  else c.removeClass('pz-btn--ghost')
  bump()
}

function setFit(v: string) {
  if (selected.value) setStyle(selected.value, { '--pz-fit': v })
  bump()
}

function duplicate() {
  const ed = editor.value
  const c = selected.value
  const parent = c?.parent()
  if (!ed || !c || !parent) return
  const at = c.index()
  ed.select(c)
  ed.runCommand('core:copy')
  ed.runCommand('core:paste')
  const copy = parent.components().at(at + 1)
  if (copy && copy !== c) ed.select(copy)
  bump()
}

function removeSelected() {
  selected.value?.remove()
  selected.value = null
}

function selectParent() {
  const p = selected.value?.parent()
  if (p && !p.is('wrapper')) editor.value?.select(p)
}

function undo() {
  editor.value?.UndoManager.undo()
}
function redo() {
  editor.value?.UndoManager.redo()
}

const fluidCssValue = computed(() => (fluid.value.every((p) => p.trim()) ? joinClamp(fluid.value) : ''))
const fluidWidth = ref(0)
const fluidNow = computed(() => (fluidReq.value && fluidCssValue.value ? fluidReq.value.measure(fluidCssValue.value) : null))

function openFluid(req: FluidRequest) {
  const frame = editor.value?.Canvas.getFrameEl()?.getBoundingClientRect().width
  fluidWidth.value = Math.round(frame || shownWidth.value)
  const parts = splitClamp(req.value)
  if (parts) {
    fluid.value = parts
  } else {
    const px = req.value.trim().match(/^(-?\d*\.?\d+)px$/)
    const v = Math.round(px ? parseFloat(px[1]) : req.computed)
    const side = /^(padding|margin)-(left|right)$/.test(req.prop)
    const factor = req.prop === 'font-size' ? 0.75 : side ? 0.1 : 0.5
    const ideal = fluidWidth.value ? Math.round((v / fluidWidth.value) * 10000) / 100 : 0
    fluid.value = [`${Math.round(v * factor)}px`, `${ideal}vw`, `${v}px`]
  }
  fluidReq.value = req
}

function applyFluid() {
  if (!fluidReq.value || !fluidNow.value) return
  fluidReq.value.apply(fluidCssValue.value)
  fluidReq.value = null
}

function fixFluid() {
  if (!fluidReq.value) return
  const px = fluidNow.value?.match(/^(-?\d*\.?\d+) px$/)
  fluidReq.value.apply(px ? `${px[1]}px` : '')
  fluidReq.value = null
}

function applyLink() {
  const req = linkReq.value
  const href = linkHref.value.trim()
  if (!req) return
  if (href) req.apply(href, linkBlank.value)
  else req.remove()
  linkReq.value = null
  changes.value++
}

function removeLink() {
  linkReq.value?.remove()
  linkReq.value = null
  changes.value++
}

function openImport() {
  importHtml.value = ''
  importMode.value = 'replace'
  importOpen.value = true
}

function doImport() {
  const ed = editor.value
  if (!ed || importHtml.value.trim() === '') return
  autoPlace = false
  try {
    if (importMode.value === 'replace') {
      ed.Css.clear()
      ed.setComponents(importHtml.value)
    } else {
      ed.getWrapper()?.append(importHtml.value)
    }
  } finally {
    autoPlace = true
  }
  importOpen.value = false
  bump()
}

function exportPayload(ed: Editor) {
  const wrapper = ed.getWrapper()
  const html = wrapper ? wrapper.getInnerHTML() : ''
  const css = ed.getCss({ avoidProtected: true, keepUnusedStyles: false }) ?? ''
  return { html, css, project: ed.getProjectData() as Record<string, unknown> }
}

async function save() {
  const ed = editor.value
  if (!page.value || !ed || saving.value || slugProblem.value) return
  saving.value = true
  try {
    const { html, css, project } = exportPayload(ed)
    const d = page.value.data as PageData
    const next: PageData = { ...d, design: { project }, content: [{ id: 'visual', type: 'visual', html, css }] }
    const r = await api.updateBlock(page.value.id, { data: next })
    page.value = r.block as PageBlockRow
    savedMeta.value = metaJson.value
    savedSnap = `${html}\n${css}`
    changes.value = 0
    await load()
  } finally {
    saving.value = false
  }
}

watch(
  () => data.value.title,
  (title) => {
    if (!page.value || slugTouched.value) return
    ;(page.value.data as PageData).slug = slugify(title ?? '')
  },
)

onMounted(async () => {
  await load()
  const { blocks: all } = await api.listBlocks()
  const b = all.find((x) => x.id === Number(props.id))
  if (!b || b.type !== 'page') {
    router.push('/pages')
    return
  }
  const d = b.data as PageData
  b.data = { ...d, title: d.title ?? '', slug: d.slug ?? '', description: d.description ?? '', image: d.image ?? '', content: Array.isArray(d.content) ? d.content : [] }
  page.value = b
  slugTouched.value = (d.slug ?? '') !== '' && d.slug !== slugify(d.title ?? '')
  savedMeta.value = metaJson.value
  await nextTick()
  await init()
  window.addEventListener('keydown', onKey)
  for (const type of ['click', 'pointerdown', 'mousedown', 'touchstart']) stylesEl.value?.addEventListener(type, onColorClick, true)
  if (canvasWrap.value) {
    canvasObserver = new ResizeObserver(() => (canvasW.value = canvasWrap.value?.clientWidth ?? 0))
    canvasObserver.observe(canvasWrap.value)
  }
})

onBeforeUnmount(() => {
  window.clearTimeout(snapTimer)
  window.removeEventListener('keydown', onKey)
  for (const type of ['click', 'pointerdown', 'mousedown', 'touchstart']) stylesEl.value?.removeEventListener(type, onColorClick, true)
  canvasObserver?.disconnect()
  handles?.destroy()
  dragger?.destroy()
  editor.value?.destroy()
})

onBeforeRouteLeave(async () => {
  if (!isDirty.value) return true
  return await confirm({ message: t('pageEditor.leaveConfirm'), confirmLabel: t('pageEditor.leave'), destructive: true })
})

function onKey(e: KeyboardEvent) {
  if ((e.metaKey || e.ctrlKey) && e.key === 's') {
    e.preventDefault()
    save()
  }
}

const placeholder = PLACEHOLDER_IMG
</script>

<template>
  <div class="dz" :style="{ '--accent': pageAccent || siteAccent }">
    <header class="dz-top">
      <button class="btn-icon" :aria-label="t('pageEditor.back')" @click="router.push('/pages')">
        <iconify-icon icon="lucide:arrow-left" width="18"></iconify-icon>
      </button>
      <div class="dz-top__title">
        <strong>{{ page ? data.title || t('pages.untitled') : '' }}</strong>
        <span v-if="page">{{ linkedName ? t('pages.linkedTo', { name: linkedName }) : t('pages.hidden') }}</span>
      </div>
      <div class="dz-seg">
        <button type="button" :class="{ 'is-on': device === 'desktop' }" :title="t('design.desktop')" @click="setDevice('desktop')">
          <iconify-icon icon="lucide:monitor" width="16"></iconify-icon>
        </button>
        <button type="button" :class="{ 'is-on': device === 'mobile' }" :title="t('design.mobile')" @click="setDevice('mobile')">
          <iconify-icon icon="lucide:smartphone" width="16"></iconify-icon>
        </button>
      </div>
      <div class="dz-top__actions">
        <button class="btn-icon" :title="t('design.undo')" @click="undo"><iconify-icon icon="lucide:undo-2" width="17"></iconify-icon></button>
        <button class="btn-icon" :title="t('design.redo')" @click="redo"><iconify-icon icon="lucide:redo-2" width="17"></iconify-icon></button>
        <button class="btn btn-ghost" :title="t('design.import')" @click="openImport"><iconify-icon icon="lucide:file-code-2" width="17"></iconify-icon><span class="dz-lbl">{{ t('design.import') }}</span></button>
        <a v-if="page && data.slug && !slugProblem" class="btn btn-ghost" :href="`/${data.slug}`" :title="t('pageEditor.open')" target="_blank" rel="noopener">
          <iconify-icon icon="lucide:external-link" width="17"></iconify-icon><span class="dz-lbl">{{ t('pageEditor.open') }}</span>
        </a>
        <button class="btn btn-primary" :disabled="!isDirty || saving || !!slugProblem" @click="save">
          <iconify-icon :icon="saving ? 'lucide:loader-circle' : 'lucide:check'" :class="saving ? 'animate-spin' : ''" width="17"></iconify-icon>
          {{ isDirty ? t('pageEditor.save') : t('pageEditor.saved') }}
        </button>
      </div>
    </header>

    <div class="dz-main">
      <div ref="canvasWrap" class="dz-canvas" :class="{ 'is-mobile': device === 'mobile', 'is-resizing': resizingWidth }">
        <div ref="canvasEl" class="dz-canvas__gjs"></div>
        <template v-if="canvasW">
          <div
            v-for="side in ['l', 'r']"
            :key="side"
            class="dz-width__h"
            :style="{ left: `${side === 'l' ? (canvasW - shownWidth) / 2 : (canvasW + shownWidth) / 2}px` }"
            :title="t('design.widthHandle')"
            @pointerdown="startWidthDrag"
            @dblclick="resetWidth"
          ></div>
          <div v-if="resizingWidth || frameWidth !== (device === 'mobile' ? MOBILE_WIDTH : null)" class="dz-width__pill">
            <span>{{ Math.round(shownWidth) }} px</span>
            <span class="dz-width__scope">{{ device === 'mobile' ? t('design.widthMobile') : t('design.widthDesktop') }}</span>
            <button v-if="!resizingWidth" type="button" :title="t('design.widthReset')" @click="resetWidth"><iconify-icon icon="lucide:x" width="13"></iconify-icon></button>
          </div>
        </template>
      </div>

      <aside class="dz-panel">
        <nav class="dz-tabs">
          <button v-for="x in tabs" :key="x.id" type="button" :class="{ 'is-on': tab === x.id }" @click="tab = x.id">
            <iconify-icon :icon="x.icon" width="16"></iconify-icon>
            <span>{{ t('design.tabs.' + x.id) }}</span>
          </button>
        </nav>

        <div class="dz-body">
          <div v-show="tab === 'add'">
            <p class="dz-hint">{{ t('design.addHint') }}</p>
            <div class="dz-blocks">
              <button
                v-for="b in blocks"
                :key="b.id"
                type="button"
                class="dz-block"
                draggable="true"
                @click="addBlock(b.id)"
                @dragstart="onBlockDragStart(b.id, $event)"
                @dragend="onBlockDragEnd"
              >
                <iconify-icon :icon="b.icon" width="22"></iconify-icon>
                <span>{{ b.label }}</span>
              </button>
            </div>
          </div>

          <div v-show="tab === 'style'">
            <div v-if="sel" class="dz-selhead">
              <strong>{{ sel.name }}</strong>
              <code v-if="sel.cls">.{{ sel.cls }}</code>
              <span class="dz-chip">{{ device === 'mobile' ? t('design.mobileOnly') : t('design.allDevices') }}</span>
            </div>
            <p v-else class="dz-hint">{{ t('design.selectHint') }}</p>
              <div v-if="sel?.isImage" class="dz-group">
                <div class="dz-thumb" @click="selected && pickImage(selected)">
                  <img :src="sel.src || placeholder" alt="" />
                  <span>{{ t('design.changeImage') }}</span>
                </div>
                <label class="dz-field">
                  <span>{{ t('design.alt') }}</span>
                  <input type="text" :value="sel.alt" @change="setImageAlt(($event.target as HTMLInputElement).value)" />
                </label>
                <div class="dz-field">
                  <span>{{ t('design.fit') }}</span>
                  <div class="dz-seg dz-seg--full">
                    <button type="button" :class="{ 'is-on': sel.fit === 'cover' }" @click="setFit('cover')">{{ t('design.fitCover') }}</button>
                    <button type="button" :class="{ 'is-on': sel.fit === 'contain' }" @click="setFit('contain')">{{ t('design.fitContain') }}</button>
                  </div>
                </div>
              </div>
            <div v-if="sel?.isButton" class="dz-group">
              <div class="dz-field">
                <span>{{ t('design.icon') }}</span>
                <div class="dz-icon">
                  <button type="button" class="dz-icon__pick" @click="iconOpen = true">
                    <iconify-icon v-if="sel.icon" :icon="sel.icon" width="20"></iconify-icon>
                    <iconify-icon v-else icon="lucide:plus" width="18"></iconify-icon>
                    <span>{{ sel.icon || t('design.iconChoose') }}</span>
                  </button>
                  <button v-if="sel.icon" type="button" class="btn-icon" :title="t('design.iconRemove')" @click="setButtonIcon('')">
                    <iconify-icon icon="lucide:x" width="16"></iconify-icon>
                  </button>
                </div>
                <div v-if="sel.icon" class="dz-seg dz-seg--full">
                  <button type="button" :class="{ 'is-on': !sel.iconAfter }" @click="setButtonIcon(sel.icon, false)">{{ t('design.iconBefore') }}</button>
                  <button type="button" :class="{ 'is-on': sel.iconAfter }" @click="setButtonIcon(sel.icon, true)">{{ t('design.iconAfter') }}</button>
                </div>
              </div>
              <div v-if="sel.isButton" class="dz-field">
                <span>{{ t('design.buttonStyle') }}</span>
                <div class="dz-seg dz-seg--full">
                  <button type="button" :class="{ 'is-on': !sel.ghost }" @click="setButtonStyle(false)">{{ t('design.primary') }}</button>
                  <button type="button" :class="{ 'is-on': sel.ghost }" @click="setButtonStyle(true)">{{ t('design.ghost') }}</button>
                </div>
              </div>
            </div>
            <LayoutPanel v-if="sel && selected && editor" :editor="editor" :comp="selected" :count="selCount" :version="selVersion" @change="bump" />
            <div v-show="sel" ref="stylesEl" class="dz-gjs"></div>
            <div ref="selectorsEl" class="dz-hidden"></div>
          </div>

          <div v-show="tab === 'settings'">
            <p v-if="!sel" class="dz-hint">{{ t('design.selectHint') }}</p>
            <template v-if="sel">
              <div class="dz-selhead">
                <strong>{{ sel.name }}</strong>
                <code v-if="sel.cls">.{{ sel.cls }}</code>
              </div>
              <div v-if="sel.isLink" class="dz-group">
                <label class="dz-field">
                  <span>{{ t('design.link') }}</span>
                  <input type="text" :value="sel.href" placeholder="https://" @change="setAttr('href', ($event.target as HTMLInputElement).value)" />
                </label>
                <label class="dz-check">
                  <input type="checkbox" :checked="sel.blank" @change="setAttr('target', ($event.target as HTMLInputElement).checked ? '_blank' : null)" />
                  {{ t('design.newTab') }}
                </label>
              </div>
            </template>
            <div ref="traitsEl" class="dz-hidden"></div>
            <template v-if="sel">
              <div class="dz-group">
                <label class="dz-field">
                  <span>{{ t('design.anchor') }}</span>
                  <input type="text" :value="sel.anchor" :placeholder="t('design.anchorPlaceholder')" @change="setAnchor(($event.target as HTMLInputElement).value)" />
                  <small v-if="sel.anchor" class="dz-note">{{ t('design.anchorHint', { link: '#' + sel.anchor }) }}</small>
                </label>
                <label class="dz-field">
                  <span>{{ t('design.tooltip') }}</span>
                  <input type="text" :value="sel.tip" :placeholder="t('design.tooltipPlaceholder')" @change="setAttr('title', ($event.target as HTMLInputElement).value.trim())" />
                </label>
              </div>
              <div class="dz-actions">
                <button type="button" class="dz-act" :title="t('design.parentHint')" @click="selectParent"><iconify-icon icon="lucide:arrow-up-left" width="16"></iconify-icon><span>{{ t('design.parent') }}</span></button>
                <button type="button" class="dz-act" @click="duplicate"><iconify-icon icon="lucide:copy" width="16"></iconify-icon><span>{{ t('design.duplicate') }}</span></button>
                <button type="button" class="dz-act dz-act--danger" @click="removeSelected"><iconify-icon icon="lucide:trash-2" width="16"></iconify-icon><span>{{ t('common.delete') }}</span></button>
              </div>
            </template>
          </div>

          <div v-show="tab === 'layers'">
            <div ref="layersEl" class="dz-gjs"></div>
          </div>

          <div v-show="tab === 'page'" v-if="page">
            <label class="dz-field">
              <span>{{ t('pageEditor.title') }}</span>
              <input v-model="(page.data as PageData).title" type="text" />
            </label>
            <label class="dz-field">
              <span>{{ t('pageEditor.slug') }}</span>
              <div class="dz-slug">
                <small>{{ host }}/</small>
                <input
                  :value="data.slug"
                  type="text"
                  @input="
                    (e) => {
                      slugTouched = true
                      ;(page!.data as PageData).slug = (e.target as HTMLInputElement).value.toLowerCase()
                    }
                  "
                />
              </div>
              <small :class="slugProblem ? 'text-red-300' : 'text-ink-300'">{{ slugProblem ? t('pageEditor.slugErrors.' + slugProblem) : t('pageEditor.slugHelp') }}</small>
            </label>
            <label class="dz-field">
              <span>{{ t('pageEditor.description') }}</span>
              <textarea v-model="(page.data as PageData).description" rows="3"></textarea>
            </label>
            <div class="dz-field">
              <span>{{ t('pageEditor.image') }}</span>
              <MediaPicker :model-value="data.image ?? ''" @update:model-value="(page!.data as PageData).image = $event" />
            </div>
            <div class="dz-field">
              <label class="dz-check">
                <input type="checkbox" :checked="!!data.indexable || !!linkedName" :disabled="!!linkedName" @change="(page!.data as PageData).indexable = ($event.target as HTMLInputElement).checked" />
                {{ t('pageEditor.indexable') }}
              </label>
              <small class="text-ink-300">{{ linkedName ? t('pageEditor.indexableLinked') : t('pageEditor.indexableHelp') }}</small>
            </div>
            <div class="dz-field">
              <span>{{ t('design.pageAccent') }}</span>
              <div class="dz-accent">
                <button type="button" class="dz-swatch" :style="{ background: pageAccent || siteAccent }" :title="t('design.color.title')" @click="openAccentColor"></button>
                <input type="text" :value="pageAccent" :placeholder="t('design.pageAccentSite')" @change="setPageAccent(($event.target as HTMLInputElement).value)" />
                <button v-if="pageAccent" type="button" class="btn-icon" :title="t('design.pageAccentReset')" @click="setPageAccent('')">
                  <iconify-icon icon="lucide:rotate-ccw" width="15"></iconify-icon>
                </button>
              </div>
              <small class="text-ink-300">{{ t('design.pageAccentHelp') }}</small>
            </div>
          </div>
        </div>
      </aside>
    </div>

    <MediaLibraryDialog v-if="mediaOpen" @close="mediaOpen = false" @pick="onMediaPick" />
    <IconPicker v-model:open="iconOpen" :model-value="sel?.icon ?? ''" @update:model-value="setButtonIcon($event)" />

    <Teleport to="body">
      <div v-if="linkReq" class="fixed inset-0 z-50 bg-ink-950/70 flex items-center justify-center p-4" @click.self="linkReq = null">
        <form class="bg-ink-900 border border-white/5 rounded-tile w-full max-w-md p-5 flex flex-col gap-4" @submit.prevent="applyLink">
          <h2 class="font-display text-lg">{{ t('design.textLink') }}</h2>
          <label class="dz-field">
            <span>{{ t('design.linkUrl') }}</span>
            <input ref="linkInput" v-model="linkHref" type="text" list="dz-page-links" :placeholder="t('design.linkUrlPlaceholder')" @keydown.esc.prevent="linkReq = null" />
            <datalist id="dz-page-links">
              <option v-for="p in pageLinks" :key="p.url" :value="p.url">{{ p.title }}</option>
            </datalist>
          </label>
          <label class="dz-check">
            <input v-model="linkBlank" type="checkbox" />
            {{ t('design.newTab') }}
          </label>
          <div class="flex items-center gap-2">
            <button v-if="linkReq.editing" type="button" class="btn btn-ghost" @click="removeLink">{{ t('design.removeLink') }}</button>
            <div class="ml-auto flex gap-2">
              <button type="button" class="btn btn-ghost" @click="linkReq = null">{{ t('common.cancel') }}</button>
              <button type="submit" class="btn btn-primary">{{ t('common.confirm') }}</button>
            </div>
          </div>
        </form>
      </div>
      <div v-if="fluidReq" class="fixed inset-0 z-50 bg-ink-950/70 flex items-center justify-center p-4" @click.self="fluidReq = null">
        <form class="bg-ink-900 border border-white/5 rounded-tile w-full max-w-md p-5 flex flex-col gap-4" @submit.prevent="applyFluid" @keydown.esc.prevent="fluidReq = null">
          <h2 class="font-display text-lg">{{ t('design.fluid.title', { prop: fluidReq.label }) }}</h2>
          <p class="text-sm text-ink-300">{{ t('design.fluid.help') }}</p>
          <div class="dz-fluid">
            <label v-for="(key, i) in ['min', 'ideal', 'max']" :key="key" class="dz-fluid__row">
              <span>{{ t(`design.fluid.${key}`) }}</span>
              <input v-model="fluid[i]" type="text" spellcheck="false" autocomplete="off" />
            </label>
          </div>
          <code class="dz-fluid__css">{{ fluidCssValue || '—' }}</code>
          <p v-if="fluidNow !== null" class="text-sm">{{ t('design.fluid.now', { w: fluidWidth, v: fluidNow }) }}</p>
          <p v-else class="text-sm text-red-300">{{ t('design.fluid.invalid') }}</p>
          <div class="flex items-center gap-2">
            <button type="button" class="btn btn-ghost" :disabled="fluidNow === null" @click="fixFluid">{{ t('design.fluid.fixed') }}</button>
            <div class="ml-auto flex gap-2">
              <button type="button" class="btn btn-ghost" @click="fluidReq = null">{{ t('common.cancel') }}</button>
              <button type="submit" class="btn btn-primary" :disabled="fluidNow === null">{{ t('common.confirm') }}</button>
            </div>
          </div>
        </form>
      </div>
      <div v-if="importOpen" class="fixed inset-0 z-50 bg-ink-950/85 backdrop-blur-sm flex items-center justify-center p-4" @click.self="importOpen = false">
        <div class="bg-ink-900 border border-white/5 rounded-tile w-full max-w-3xl p-5 flex flex-col gap-4">
          <h2 class="font-display text-xl">{{ t('design.importTitle') }}</h2>
          <p class="text-sm text-ink-300">{{ t('design.importHelp') }}</p>
          <textarea v-model="importHtml" rows="14" class="font-mono text-xs" spellcheck="false"></textarea>
          <div class="flex items-center gap-3">
            <label class="dz-check"><input v-model="importMode" type="radio" value="replace" />{{ t('design.importReplace') }}</label>
            <label class="dz-check"><input v-model="importMode" type="radio" value="append" />{{ t('design.importAppend') }}</label>
            <div class="ml-auto flex gap-2">
              <button class="btn btn-ghost" @click="importOpen = false">{{ t('common.cancel') }}</button>
              <button class="btn btn-primary" :disabled="!importHtml.trim()" @click="doImport">{{ t('design.import') }}</button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>
    <ColorPop
      v-if="colorPop"
      :anchor="colorPop.anchor"
      :value="colorPop.value"
      :accent="colorPop.accent"
      :accent-value="colorPop.accentValue"
      :accent-label="colorPop.accentLabel"
      :clearable="colorPop.clearable"
      @pick="onColorPick"
      @close="colorPop = null"
    />
  </div>
</template>

<style scoped>
.dz {
  position: fixed;
  inset: 0;
  z-index: 40;
  display: grid;
  grid-template-rows: 56px minmax(0, 1fr);
  background: rgb(var(--ink-950-rgb, 10 10 12));
  color: rgb(var(--ink-50-rgb, 245 245 245));
}
.dz-top {
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 0 12px;
  border-bottom: 1px solid rgb(255 255 255 / 0.06);
}
.dz-top__title {
  display: flex;
  flex-direction: column;
  min-width: 0;
  flex: 1 1 auto;
  max-width: min(320px, calc((100% - 340px) / 2 - 110px));
  line-height: 1.2;
}
.dz-top__title strong {
  font-size: 14px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.dz-top__title span {
  font-size: 11px;
  color: rgb(var(--ink-300-rgb));
}
.dz-top__actions {
  margin-left: auto;
  display: flex;
  align-items: center;
  gap: 6px;
  flex-shrink: 0;
}
.dz-top .btn {
  height: 36px;
  padding: 0 14px;
  gap: 6px;
  font-size: 13px;
  white-space: nowrap;
}
.dz-top .btn-icon {
  flex-shrink: 0;
}
@media (max-width: 1180px) {
  .dz-top .btn-ghost {
    width: 36px;
    padding: 0;
    justify-content: center;
  }
  .dz-top .btn-ghost .dz-lbl {
    display: none;
  }
}
.dz-seg {
  display: inline-flex;
  flex-shrink: 0;
  padding: 3px;
  border-radius: 10px;
  background: rgb(255 255 255 / 0.05);
}
.dz-top > .dz-seg {
  position: absolute;
  top: 50%;
  left: calc((100% - 340px) / 2);
  transform: translate(-50%, -50%);
}
.dz-seg button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-width: 34px;
  height: 28px;
  padding: 0 10px;
  border-radius: 8px;
  font-size: 12px;
  color: rgb(var(--ink-300-rgb));
}
.dz-seg button.is-on {
  background: rgb(255 255 255 / 0.12);
  color: #fff;
}
.dz-seg--full {
  display: flex;
  margin: 0;
}
.dz-seg--full button {
  flex: 1;
}
.dz-main {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 340px;
  min-height: 0;
}
.dz-canvas {
  position: relative;
  min-width: 0;
  min-height: 0;
  background: #1b1b1f;
}
.dz-canvas__gjs {
  position: absolute;
  inset: 0;
}
.dz-canvas.is-resizing .dz-canvas__gjs {
  pointer-events: none;
}
.dz-width__h {
  position: absolute;
  top: 0;
  bottom: 0;
  z-index: 5;
  width: 12px;
  margin-left: -6px;
  cursor: ew-resize;
  touch-action: none;
}
.dz-width__h::after {
  content: '';
  position: absolute;
  top: 50%;
  left: 4px;
  width: 4px;
  height: 44px;
  margin-top: -22px;
  border-radius: 4px;
  background: rgb(255 255 255 / 0.22);
  transition: background 0.15s;
}
.dz-width__h:hover::after,
.dz-canvas.is-resizing .dz-width__h::after {
  background: rgb(var(--accent-rgb, 98 170 249));
}
.dz-accent {
  display: flex;
  align-items: center;
  gap: 8px;
}
.dz-swatch {
  flex: none;
  width: 36px;
  height: 36px;
  border-radius: 8px;
  box-shadow: inset 0 0 0 1px rgb(255 255 255 / 0.18);
  cursor: pointer;
}
.dz-accent input[type='text'] {
  flex: 1;
  min-width: 0;
}
.dz-width__pill {
  position: absolute;
  top: 10px;
  left: 50%;
  z-index: 6;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 4px 6px 4px 12px;
  border-radius: 999px;
  background: rgb(20 20 24 / 0.92);
  border: 1px solid rgb(255 255 255 / 0.1);
  font-size: 12px;
  white-space: nowrap;
}
.dz-width__scope {
  color: rgb(var(--ink-300-rgb));
}
.dz-width__pill button {
  display: inline-flex;
  padding: 3px;
  border-radius: 999px;
  color: rgb(var(--ink-300-rgb));
}
.dz-panel {
  display: flex;
  flex-direction: column;
  min-height: 0;
  border-left: 1px solid rgb(255 255 255 / 0.06);
  background: rgb(var(--ink-900-rgb, 20 20 24));
}
.dz-tabs {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  border-bottom: 1px solid rgb(255 255 255 / 0.06);
}
.dz-tabs button {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 3px;
  padding: 9px 2px 8px;
  font-size: 10.5px;
  color: rgb(var(--ink-300-rgb));
  border-bottom: 2px solid transparent;
}
.dz-tabs button.is-on {
  color: #fff;
  border-bottom-color: rgb(var(--ink-100-rgb));
}
.dz-body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  padding: 14px;
}
.dz-hint {
  font-size: 12.5px;
  color: rgb(var(--ink-300-rgb));
  margin: 0 0 12px;
  line-height: 1.5;
}
.dz-blocks {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
}
.dz-block {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  padding: 14px 6px 10px;
  border-radius: 12px;
  border: 1px solid rgb(255 255 255 / 0.07);
  background: rgb(255 255 255 / 0.03);
  font-size: 11.5px;
  text-align: center;
  cursor: grab;
}
.dz-block:hover {
  border-color: rgb(255 255 255 / 0.25);
}
.dz-selhead {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
  margin-bottom: 12px;
}
.dz-selhead strong {
  font-size: 14px;
}
.dz-selhead code {
  font-size: 11px;
  color: rgb(var(--ink-300-rgb));
}
.dz-chip {
  margin-left: auto;
  font-size: 10.5px;
  padding: 3px 8px;
  border-radius: 999px;
  background: rgb(255 255 255 / 0.07);
  color: rgb(var(--ink-200-rgb, 200 200 200));
}
.dz-group {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding-bottom: 14px;
  margin-bottom: 14px;
  border-bottom: 1px solid rgb(255 255 255 / 0.06);
}
.dz-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
  margin-bottom: 12px;
  font-size: 12px;
}
.dz-field > span {
  color: rgb(var(--ink-300-rgb));
}
.dz-group .dz-field {
  margin-bottom: 0;
}
.dz-slug {
  display: flex;
  align-items: center;
  gap: 6px;
}
.dz-slug small {
  color: rgb(var(--ink-300-rgb));
  white-space: nowrap;
}
.dz-check {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12.5px;
}
.dz-thumb {
  position: relative;
  border-radius: 10px;
  overflow: hidden;
  cursor: pointer;
  aspect-ratio: 16 / 10;
  background: rgb(255 255 255 / 0.04);
}
.dz-thumb img {
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.dz-thumb span {
  position: absolute;
  inset: auto 8px 8px auto;
  padding: 5px 10px;
  border-radius: 999px;
  font-size: 11.5px;
  background: rgb(0 0 0 / 0.7);
}
.dz-actions {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px;
}
.dz-act {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-width: 0;
  padding: 10px 6px 9px;
  border-radius: 10px;
  border: 1px solid rgb(255 255 255 / 0.07);
  background: rgb(255 255 255 / 0.03);
  color: rgb(var(--ink-100-rgb, 230 230 230));
  font-size: 11.5px;
  line-height: 1.2;
  transition: background 0.15s, border-color 0.15s;
}
.dz-act span {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.dz-act:hover {
  background: rgb(255 255 255 / 0.07);
  border-color: rgb(255 255 255 / 0.18);
}
.dz-act--wide {
  flex-direction: row;
  gap: 8px;
  padding: 9px 12px;
  font-size: 12.5px;
}
.dz-act--danger {
  color: #f19a9a;
}
.dz-act--danger:hover {
  background: rgb(220 60 60 / 0.14);
  border-color: rgb(220 60 60 / 0.4);
}
.dz-note {
  font-size: 11.5px;
  color: rgb(var(--ink-300-rgb));
}
.dz-hidden {
  display: none;
}
.dz-icon {
  display: flex;
  align-items: center;
  gap: 6px;
}
.dz-icon__pick {
  flex: 1;
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
  padding: 8px 10px;
  border-radius: 10px;
  border: 1px solid rgb(255 255 255 / 0.08);
  background: rgb(255 255 255 / 0.04);
  font-size: 12.5px;
  text-align: left;
}
.dz-icon__pick span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>

<style>
.dz .gjs-field-color .gjs-input-holder {
  padding-right: 40px;
}
.dz .gjs-field-color .gjs-field-colorp {
  width: 40px;
  padding: 9px;
  border-left: 0;
}
.dz .gjs-field-color .gjs-field-colorp-c,
.dz .gjs-field-color .gjs-field-color-picker {
  border-radius: 6px;
}
.dz .gjs-field-color .gjs-field-colorp-c {
  box-shadow: inset 0 0 0 1px rgb(255 255 255 / 0.18);
  cursor: pointer;
}
.dz .gjs-sm-property {
  position: relative;
}
.dz .pz-fluid {
  position: absolute;
  top: 3px;
  right: 2px;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 5px;
  border-radius: 6px;
  font-size: 10.5px;
  line-height: 1;
  color: rgb(var(--ink-300-rgb));
  opacity: 0.6;
}
.dz .pz-fluid:hover {
  opacity: 1;
  background: rgb(255 255 255 / 0.08);
}
.dz .gjs-sm-property.is-fluid .pz-fluid {
  opacity: 1;
  color: #93c5fd;
  background: rgb(59 130 246 / 0.16);
}
.dz .gjs-sm-property.is-fluid .gjs-fields {
  opacity: 0.35;
  pointer-events: none;
}
.dz-fluid {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.dz-fluid__row {
  display: grid;
  grid-template-columns: 7.5rem 1fr;
  align-items: center;
  gap: 10px;
  font-size: 13px;
}
.dz-fluid__row input {
  width: 100%;
  min-width: 0;
  background: rgb(255 255 255 / 0.05);
  border: 0;
  border-radius: 8px;
  padding: 7px 9px;
  color: #fff;
  font-family: ui-monospace, monospace;
  font-size: 12.5px;
}
.dz-fluid__css {
  display: block;
  font-size: 11.5px;
  color: rgb(var(--ink-300-rgb));
  word-break: break-all;
}
.dz .gjs-one-bg {
  background: transparent;
}
.dz .gjs-two-color {
  color: rgb(var(--ink-100-rgb, 230 230 230));
}
.dz .gjs-three-bg {
  background: rgb(var(--ink-100-rgb, 230 230 230));
  color: #111;
}
.dz .gjs-four-color,
.dz .gjs-four-color-h:hover {
  color: #fff;
}
.dz .gjs-editor,
.dz .gjs-cv-canvas {
  background: #1b1b1f;
}
.dz .gjs-cv-canvas {
  width: 100%;
  height: 100%;
  top: 0;
}
.dz .gjs-sm-sector {
  border-bottom: 1px solid rgb(255 255 255 / 0.06);
}
.dz .gjs-sm-sector-title {
  background: transparent;
  border: 0;
  padding: 12px 2px;
  font-size: 12.5px;
  font-weight: 600;
  letter-spacing: 0;
}
.dz .gjs-sm-properties {
  padding: 2px 0 12px;
}
.dz .gjs-sm-label,
.dz .gjs-trt-trait__label,
.dz .gjs-label {
  font-size: 11.5px;
  color: rgb(var(--ink-300-rgb));
}
.dz .gjs-field {
  background: rgb(255 255 255 / 0.05);
  border-radius: 8px;
  color: #fff;
}
.dz .gjs-field input,
.dz .gjs-field select,
.dz .gjs-field textarea {
  color: #fff;
  font-size: 12px;
  background: transparent;
  border: 0;
  padding: 7px 8px;
}
.dz .gjs-field select option {
  color: #111;
}
.dz .gjs-layer {
  background: transparent;
  font-size: 12px;
}
.dz .gjs-layer.gjs-selected .gjs-layer-item {
  background: rgb(255 255 255 / 0.1);
}
.dz .gjs-layer-item {
  border-bottom: 1px solid rgb(255 255 255 / 0.04);
}
.dz .gjs-rte-toolbar {
  border-radius: 10px;
  overflow: hidden;
  background: #16161a;
  border: 1px solid rgb(255 255 255 / 0.12);
}
.dz .gjs-rte-action {
  color: #eee;
  border-right: 1px solid rgb(255 255 255 / 0.08);
}
.dz .gjs-toolbar {
  border-radius: 8px;
  overflow: hidden;
  background: #3b82f6;
}
.dz .gjs-badge {
  background: #3b82f6;
  border-radius: 6px;
  font-size: 11px;
  overflow: hidden;
  text-overflow: ellipsis;
}
.dz .gjs-badge__name {
  display: inline;
}
.dz .gjs-selected,
.dz .gjs-highlighter {
  outline-color: #3b82f6 !important;
}
.dz .pz-dnd {
  position: absolute;
  inset: 0;
  pointer-events: none;
  z-index: 4;
  overflow: hidden;
}
.dz .pz-dnd > * {
  position: absolute;
  top: 0;
  left: 0;
  display: none;
}
.dz .pz-dnd__line {
  background: #3b82f6;
  border-radius: 2px;
  box-shadow: 0 0 0 1px rgb(255 255 255 / 0.6);
}
.dz .pz-dnd__box {
  outline: 2px solid rgb(59 130 246 / 0.55);
  outline-offset: -2px;
  background: rgb(59 130 246 / 0.06);
}
.dz .pz-ov {
  position: absolute;
  inset: 0;
  pointer-events: none;
  z-index: 3;
  overflow: hidden;
}
.dz .pz-ov > * {
  position: absolute;
  top: 0;
  left: 0;
}
.dz .pz-ov__box {
  display: none;
}
.dz .pz-ov__tag {
  display: none;
  padding: 3px 8px;
  border-radius: 6px;
  background: #3b82f6;
  color: #fff;
  font-size: 11px;
  white-space: nowrap;
}
.dz .pz-ov__h {
  position: absolute;
  width: 10px;
  height: 10px;
  margin: -5px 0 0 -5px;
  background: #fff;
  border: 1.5px solid #3b82f6;
  border-radius: 3px;
  pointer-events: auto;
  touch-action: none;
}
.dz .pz-ov__h--e,
.dz .pz-ov__h--w {
  height: 22px;
  margin-top: -11px;
  width: 8px;
  margin-left: -4px;
}
.dz .pz-ov__h--s {
  width: 22px;
  margin-left: -11px;
  height: 8px;
  margin-top: -4px;
}
.dz .pz-ov__h--e { left: 100%; top: 50%; cursor: ew-resize; }
.dz .pz-ov__h--w { left: 0; top: 50%; cursor: ew-resize; }
.dz .pz-ov__h--s { left: 50%; top: 100%; cursor: ns-resize; }
.dz .pz-ov__h--se { left: 100%; top: 100%; cursor: nwse-resize; }
</style>
