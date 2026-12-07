import grapesjs, { type Component, type Editor, type Selector } from 'grapesjs'
import { parseCss } from './css'
import { shortClamp, splitClamp } from './fluid'

export const ICONIFY_SCRIPT = 'https://code.iconify.design/iconify-icon/2.1.0/iconify-icon.min.js'
export const DESKTOP_MEDIA = '(min-width: 768px)'
export const MOBILE_MEDIA = '(max-width: 767px)'
export const PLACEHOLDER_IMG =
  "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 4 3'%3E%3Crect width='4' height='3' fill='%23888' fill-opacity='.18'/%3E%3C/svg%3E"

type T = (key: string) => string

export interface DesignMounts {
  canvas: HTMLElement
  styles: HTMLElement
  traits: HTMLElement
  layers: HTMLElement
  selectors: HTMLElement
}

export interface DesignBlock {
  id: string
  icon: string
  label: string
  content: string
  section?: boolean
}

export function designBlocks(t: T): DesignBlock[] {
  return [
    { id: 'section', icon: 'lucide:rows-3', label: t('design.blocks.section'), section: true, content: '<section class="pz-section"></section>' },
    {
      id: 'hero',
      icon: 'lucide:panel-top',
      label: t('design.blocks.hero'),
      section: true,
      content: `<section class="pz-section"><div class="pz-text pz-w-fill"><h1>${t('design.blocks.heroTitle')}</h1><p>${t('design.blocks.heroText')}</p></div><a class="pz-btn" href="#">${t('design.blocks.button')}</a></section>`,
    },
    { id: 'row', icon: 'lucide:columns-3', label: t('design.blocks.row'), content: '<div class="pz-stack pz-row pz-w-fill"></div>' },
    { id: 'col', icon: 'lucide:rows-2', label: t('design.blocks.col'), content: '<div class="pz-stack pz-col pz-w-fill"></div>' },
    { id: 'heading', icon: 'lucide:heading', label: t('design.blocks.heading'), content: `<div class="pz-text pz-w-fill"><h2>${t('design.blocks.headingText')}</h2></div>` },
    { id: 'text', icon: 'lucide:text', label: t('design.blocks.text'), content: `<div class="pz-text pz-w-fill"><p>${t('design.blocks.paragraph')}</p></div>` },
    { id: 'image', icon: 'lucide:image', label: t('design.blocks.image'), content: `<div class="pz-image"><img src="${PLACEHOLDER_IMG}" alt=""></div>` },
    { id: 'button', icon: 'lucide:mouse-pointer-click', label: t('design.blocks.button'), content: `<a class="pz-btn" href="#">${t('design.blocks.button')}</a>` },
    { id: 'ghost', icon: 'lucide:square-dashed-mouse-pointer', label: t('design.blocks.ghostButton'), content: `<a class="pz-btn pz-btn--ghost" href="#">${t('design.blocks.button')}</a>` },
    { id: 'shape', icon: 'lucide:square', label: t('design.blocks.shape'), content: '<div class="pz-shape pz-h-fixed"></div>' },
    { id: 'line', icon: 'lucide:minus', label: t('design.blocks.line'), content: '<hr class="pz-line">' },
  ]
}

const uid = () => 'c-' + Math.random().toString(36).slice(2, 8)

export const hasClass = (c: Component | undefined | null, name: string) => !!c && c.getClasses().includes(name)
export const isSection = (c: Component | undefined | null) => hasClass(c, 'pz-section')
export const isStack = (c: Component | undefined | null) => hasClass(c, 'pz-stack')
export const isContainer = (c: Component | undefined | null) => isSection(c) || isStack(c)
export const isItem = (c: Component | undefined | null) => !!c && isContainer(c.parent())
export const ownClass = (c: Component) => c.getClasses().find((n: string) => n.startsWith('c-'))

export function ensureClass(editor: Editor, c: Component | undefined | null): string | undefined {
  if (!c || c.is('wrapper') || c.is('textnode') || c.get('selectable') === false) return undefined
  const existing = ownClass(c)
  if (existing) return existing
  const name = uid()
  c.addClass(name)
  editor.Selectors.get(name)?.set({ private: false })
  return name
}

function rekey(editor: Editor, c: Component) {
  const old = ownClass(c)
  if (old) {
    const name = uid()
    c.removeClass(old)
    c.addClass(name)
    for (const rule of editor.Css.getRules(`.${old}`)) {
      const atRuleType = rule.get('atRuleType') || ''
      const atRuleParams = rule.get('mediaText') || ''
      const state = rule.get('state') || ''
      editor.Css.setRule(`.${name}${state ? ':' + state : ''}`, { ...rule.getStyle() }, { atRuleType, atRuleParams })
    }
  }
  c.components().forEach((child: Component) => rekey(editor, child))
}

const LOCKED = {
  selectable: false,
  hoverable: false,
  draggable: false,
  droppable: false,
  layerable: false,
  copyable: false,
  removable: false,
  highlightable: false,
  badgable: false,
}

function lockChildren(c: Component, extra: Record<string, boolean> = {}) {
  c.components().forEach((child: Component) => {
    child.set({ ...LOCKED, ...extra })
    lockChildren(child, extra)
  })
}

function watchChildren(c: Component, extra: Record<string, boolean> = {}) {
  lockChildren(c, extra)
  c.listenTo(c.components(), 'add reset', () => lockChildren(c, extra))
}

const clip = (s: string) => {
  const v = s.replace(/\s+/g, ' ').trim()
  return v.length > 30 ? `${v.slice(0, 29)}…` : v
}
const named = (base: string, extra: string | null | undefined) => (extra && clip(extra) ? `${base} · ${clip(extra)}` : base)

const toolIcon = (icon: string) => `<iconify-icon icon="${icon}" width="15" height="15"></iconify-icon>`

function registerTypes(editor: Editor, t: T) {
  const dc = editor.Components
  const move = { label: toolIcon('lucide:move'), command: () => undefined, attributes: { class: 'pz-tb-move', title: t('design.tbMove') } }
  const parent = {
    label: toolIcon('lucide:arrow-up-left'),
    command: (ed: Editor) => {
      const p = ed.getSelected()?.parent()
      if (p && !p.is('wrapper')) ed.select(p)
    },
    attributes: { title: t('design.parentHint') },
  }
  const copy = { label: toolIcon('lucide:copy'), command: (ed: Editor) => ed.trigger('pz:duplicate'), attributes: { title: t('design.duplicate') } }
  const remove = { label: toolIcon('lucide:trash-2'), command: 'tlb-delete', attributes: { title: t('common.delete') } }
  const toolbar = [move, parent, copy, remove]
  const into = '.pz-section, .pz-stack'
  dc.addType('wrapper', {
    model: {
      getName() {
        return t('design.types.page')
      },
    },
  })
  dc.addType('pz-section', {
    isComponent: (el: HTMLElement) => el.tagName === 'SECTION' && el.classList?.contains('pz-section'),
    model: {
      defaults: { name: t('design.types.section'), tagName: 'section', draggable: 'body', droppable: true, toolbar: [move, copy, remove] },
      getName(this: Component) {
        return named(t('design.types.section'), (this.getEl()?.querySelector('h1, h2, h3') as HTMLElement | null)?.innerText)
      },
    },
  })
  dc.addType('pz-stack', {
    isComponent: (el: HTMLElement) => el.tagName === 'DIV' && el.classList?.contains('pz-stack'),
    model: {
      defaults: {
        name: t('design.types.stack'),
        draggable: into,
        droppable: true,
        toolbar: [
          move,
          parent,
          { label: toolIcon('lucide:ungroup'), command: (ed: Editor) => ed.trigger('pz:ungroup'), attributes: { title: t('design.layout.ungroupHint') } },
          copy,
          remove,
        ],
      },
      getName(this: Component) {
        return `${t('design.types.stack')} · ${hasClass(this, 'pz-row') ? t('design.layout.row') : t('design.layout.col')}`
      },
    },
  })
  dc.addType('pz-shape', {
    isComponent: (el: HTMLElement) => el.tagName === 'DIV' && el.classList?.contains('pz-shape'),
    model: { defaults: { name: t('design.types.shape'), draggable: into, droppable: false, toolbar } },
  })
  dc.addType('pz-line', {
    isComponent: (el: HTMLElement) => el.tagName === 'HR' && el.classList?.contains('pz-line'),
    model: { defaults: { name: t('design.types.line'), tagName: 'hr', draggable: into, droppable: false, toolbar } },
  })
  dc.addType('pz-image', {
    isComponent: (el: HTMLElement) => el.tagName === 'DIV' && el.classList?.contains('pz-image'),
    model: {
      defaults: {
        name: t('design.types.image'),
        draggable: into,
        droppable: false,
        toolbar: [
          move,
          parent,
          { label: toolIcon('lucide:replace'), command: (ed: Editor) => ed.getSelected() && ed.trigger('pz:pick-image', ed.getSelected()), attributes: { title: t('design.tbReplace') } },
          remove,
        ],
      },
      init(this: Component) {
        watchChildren(this, { editable: false })
      },
      getName(this: Component) {
        return named(t('design.types.image'), String(this.components().at(0)?.getAttributes().alt ?? ''))
      },
    },
    view: {
      events: {
        dblclick(this: { model: Component }) {
          editor.trigger('pz:pick-image', this.model)
        },
      } as never,
    },
  })
  dc.addType('pz-text', {
    extend: 'text',
    isComponent: (el: HTMLElement) => el.tagName === 'DIV' && el.classList?.contains('pz-text'),
    model: {
      defaults: { name: t('design.types.text'), draggable: into, toolbar },
      init(this: Component) {
        watchChildren(this)
      },
      getName(this: Component) {
        return named(t('design.types.text'), this.getEl()?.innerText)
      },
    },
  })
  dc.addType('pz-btn', {
    extend: 'link',
    isComponent: (el: HTMLElement) => el.tagName === 'A' && el.classList?.contains('pz-btn'),
    model: {
      defaults: { name: t('design.types.button'), draggable: into, droppable: false, toolbar },
      init(this: Component) {
        watchChildren(this)
      },
      getName(this: Component) {
        return named(t('design.types.button'), this.getEl()?.innerText)
      },
    },
  })
}

function styleSectors(t: T) {
  const opt = (id: string, key: string) => ({ id, label: t(key) })
  return [
    {
      id: 'type',
      name: t('design.style.text'),
      open: true,
      properties: [
        {
          extend: 'font-family',
          label: t('design.style.font'),
          default: '',
          options: [
            opt('', 'design.style.fontSite'),
            opt('var(--font-heading)', 'design.style.fontHeading'),
            opt('var(--font-body)', 'design.style.fontBody'),
            opt('system-ui, sans-serif', 'design.style.fontSans'),
            opt('Georgia, serif', 'design.style.fontSerif'),
            opt('ui-monospace, monospace', 'design.style.fontMono'),
          ],
        },
        { extend: 'font-size', label: t('design.style.size') },
        {
          extend: 'font-weight',
          label: t('design.style.weight'),
          default: '',
          options: [
            opt('', 'design.style.auto'),
            opt('300', 'design.style.w300'),
            opt('400', 'design.style.w400'),
            opt('500', 'design.style.w500'),
            opt('600', 'design.style.w600'),
            opt('700', 'design.style.w700'),
            opt('800', 'design.style.w800'),
          ],
        },
        { extend: 'line-height', label: t('design.style.lineHeight') },
        { extend: 'letter-spacing', label: t('design.style.letterSpacing') },
        { extend: 'color', label: t('design.style.color') },
        {
          property: 'text-align',
          type: 'select',
          label: t('design.style.align'),
          default: '',
          options: [opt('', 'design.style.auto'), opt('left', 'design.style.left'), opt('center', 'design.style.middle'), opt('right', 'design.style.right'), opt('justify', 'design.style.justify')],
        },
        {
          property: 'text-transform',
          type: 'select',
          label: t('design.style.case'),
          default: '',
          options: [opt('', 'design.style.auto'), opt('none', 'design.style.caseNone'), opt('uppercase', 'design.style.caseUpper'), opt('lowercase', 'design.style.caseLower')],
        },
      ],
    },
    {
      id: 'background',
      name: t('design.style.background'),
      open: false,
      properties: [
        { extend: 'background-color', label: t('design.style.bgColor'), default: '' },
        { extend: 'background', label: t('design.style.bgImage') },
      ],
    },
    {
      id: 'box',
      name: t('design.style.box'),
      open: false,
      properties: [
        { extend: 'padding', label: t('design.style.padding'), detached: true },
        { extend: 'margin', label: t('design.style.margin'), detached: true },
      ],
    },
    {
      id: 'border',
      name: t('design.style.borders'),
      open: false,
      properties: [
        { extend: 'border-radius', label: t('design.style.radius'), detached: true },
        {
          extend: 'border',
          label: t('design.style.border'),
          properties: [
            { extend: 'border-width', id: 'border-width-sub', default: '' },
            {
              property: 'border-style',
              id: 'border-style-sub',
              type: 'select',
              default: '',
              options: [opt('', 'design.style.auto'), opt('none', 'design.style.borderNone'), opt('solid', 'design.style.borderSolid'), opt('dashed', 'design.style.borderDashed'), opt('dotted', 'design.style.borderDotted')],
            },
            { extend: 'border-color', id: 'border-color-sub', default: '' },
          ],
        },
        { extend: 'box-shadow', label: t('design.style.shadow') },
      ],
    },
    {
      id: 'effects',
      name: t('design.style.effects'),
      open: false,
      properties: [
        { property: 'opacity', type: 'slider', label: t('design.style.opacity'), default: '1', min: 0, max: 1, step: 0.01 },
        { property: 'z-index', type: 'number', label: t('design.style.layer'), default: '', min: -10, max: 100 },
      ],
    },
  ]
}

function editorMessages(t: T) {
  const g = (k: string) => t(`design.gjs.${k}`)
  const sides = (p: string) => ({ [`${p}-top-sub`]: g('top'), [`${p}-right-sub`]: g('right'), [`${p}-bottom-sub`]: g('bottom'), [`${p}-left-sub`]: g('left') })
  const repeat = { repeat: g('repeat'), 'repeat-x': g('repeatX'), 'repeat-y': g('repeatY'), 'no-repeat': g('noRepeat') }
  const attach = { scroll: g('scroll'), fixed: g('fixed'), local: g('local') }
  const size = { auto: g('auto'), cover: g('cover'), contain: g('contain') }
  return {
    styleManager: {
      empty: t('design.selectHint'),
      layer: g('layer'),
      fileButton: g('images'),
      properties: {
        ...sides('padding'),
        ...sides('margin'),
        'border-top-left-radius-sub': g('topLeft'),
        'border-top-right-radius-sub': g('topRight'),
        'border-bottom-right-radius-sub': g('bottomRight'),
        'border-bottom-left-radius-sub': g('bottomLeft'),
        'border-width-sub': g('width'),
        'border-style-sub': g('style'),
        'border-color-sub': g('color'),
        'box-shadow-h': 'X',
        'box-shadow-v': 'Y',
        'box-shadow-blur': g('blur'),
        'box-shadow-spread': g('spread'),
        'box-shadow-color': g('color'),
        'box-shadow-type': g('type'),
        'background-image-sub': g('image'),
        'background-repeat-sub': g('repeatLabel'),
        'background-position-sub': g('position'),
        'background-attachment-sub': g('attachment'),
        'background-size-sub': g('size'),
      },
      options: {
        'box-shadow-type': { '': g('outside'), inset: g('inside') },
        'background-repeat-sub': repeat,
        'background-repeat': repeat,
        'background-attachment-sub': attach,
        'background-attachment': attach,
        'background-size-sub': size,
        'background-size': size,
      },
    },
  }
}

const EDITOR_CANVAS_CSS = `
.pz-section{outline:1px dashed rgba(127,127,127,.35);outline-offset:-1px}
.pz-section:empty{min-height:240px}
.pz-stack{outline:1px dashed rgba(59,130,246,.3);outline-offset:-1px}
.pz-stack:empty{min-height:64px;min-width:120px;align-self:stretch}
.pz-over{pointer-events:auto}
@media (max-width:767px){.pz-hide-m:not(.gjs-selected){display:none}.pz-hide-m.gjs-selected{opacity:.35;outline:1px dashed #f59e0b;outline-offset:-1px}}
@media (min-width:768px){.pz-hide-d:not(.gjs-selected){display:none}.pz-hide-d.gjs-selected{opacity:.35;outline:1px dashed #f59e0b;outline-offset:-1px}}
.pz-image img[src^="data:image/svg"]{object-fit:fill}
a.pz-btn{cursor:default}
`

export interface DesignInit {
  t: T
  mounts: DesignMounts
  project?: Record<string, unknown>
  html?: string
  css?: string
}

export function createDesignEditor({ t, mounts, project, html, css }: DesignInit): Editor {
  const editor = grapesjs.init({
    container: mounts.canvas,
    height: '100%',
    width: 'auto',
    storageManager: false,
    fromElement: false,
    telemetry: false,
    cssIcons: '',
    undoManager: { trackSelection: false },
    i18n: { locale: 'tylio', localeFallback: 'en', detectLocale: false, messagesAdd: { tylio: editorMessages(t) } },
    avoidInlineStyle: true,
    protectedCss: '',
    canvasCss: EDITOR_CANVAS_CSS,
    parser: { parserCss: parseCss as never },
    canvas: {
      frameStyle: '* ::-webkit-scrollbar{width:10px} * ::-webkit-scrollbar-thumb{background:rgba(127,127,127,.35)}',
      scripts: [ICONIFY_SCRIPT],
    },
    panels: { defaults: [] },
    projectData: project ?? { pages: [{ component: html ?? '' }], styles: css ?? '' },
    blockManager: { custom: true },
    domComponents: { draggableComponents: false },
    assetManager: { custom: true },
    styleManager: { appendTo: mounts.styles, sectors: styleSectors(t) as never },
    selectorManager: { appendTo: mounts.selectors, componentFirst: false },
    traitManager: { appendTo: mounts.traits },
    layerManager: { appendTo: mounts.layers },
    deviceManager: {
      devices: [
        { id: 'desktop', name: t('design.desktop'), width: '', widthMedia: '' },
        { id: 'mobile', name: t('design.mobile'), width: '390px', widthMedia: '767px' },
      ],
    },
    richTextEditor: { actions: ['bold', 'italic', 'underline', 'strikethrough'] },
    plugins: [(ed: Editor) => registerTypes(ed, t)],
  })

  keepUnitChoice(mounts.styles)
  fluidFields(editor, mounts.styles, t)

  const rte = editor.RichTextEditor
  rte.add('pz-link', {
    icon: toolIcon('lucide:link'),
    attributes: { title: t('design.textLink') },
    state: (r: TextRte) => (r?.selection?.() && linkAt(r) ? 1 : 0),
    result: (r: TextRte) => textLink(editor, r),
  })
  const block = (tag: string, label: string) =>
    rte.add(`fmt-${tag}`, {
      icon: `<b style="font:600 11px/1 system-ui">${label}</b>`,
      attributes: { title: label },
      result: (r: { exec: (cmd: string, val?: string) => void }) => r.exec('formatBlock', `<${tag}>`),
    })
  block('h1', 'H1')
  block('h2', 'H2')
  block('h3', 'H3')
  block('p', 'P')
  rte.add('list', {
    icon: '<b style="font:600 13px/1 system-ui">•</b>',
    attributes: { title: t('design.list') },
    result: (r: { exec: (cmd: string, val?: string) => void }) => r.exec('insertUnorderedList'),
  })

  const hide = (s: Selector) => {
    if (!s.getName().startsWith('c-')) s.set({ private: true })
  }
  editor.Selectors.getAll().forEach(hide)
  editor.on('selector:add', hide)
  editor.on('component:selected', (c: Component) => ensureClass(editor, c))
  editor.on('component:clone', (c: Component) => rekey(editor, c))

  return editor
}

export const FLUID_PROPS = [
  'font-size',
  'line-height',
  'letter-spacing',
  'padding-top',
  'padding-right',
  'padding-bottom',
  'padding-left',
  'margin-top',
  'margin-right',
  'margin-bottom',
  'margin-left',
  'max-width',
  'border-top-left-radius',
  'border-top-right-radius',
  'border-bottom-right-radius',
  'border-bottom-left-radius',
]

export interface FluidRequest {
  prop: string
  label: string
  value: string
  computed: number
  apply: (value: string) => void
  measure: (value: string) => string | null
}

export function fluidRequest(editor: Editor, prop: string, label: string, value: string, apply: (value: string) => void, measureAs = prop): FluidRequest {
  const target = editor.getSelected()?.getEl()
  const computed = target ? parseFloat(getComputedStyle(target).getPropertyValue(measureAs)) : NaN
  return {
    prop: measureAs,
    label,
    value,
    computed: Number.isFinite(computed) ? computed : 0,
    apply,
    measure: (v) => {
      const host = target?.parentElement
      const win = host?.ownerDocument.defaultView
      if (!host || !win || !win.CSS.supports(measureAs, v)) return null
      const probe = host.ownerDocument.createElement('div')
      probe.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none'
      probe.style.setProperty(measureAs, v)
      host.appendChild(probe)
      const out = win.getComputedStyle(probe).getPropertyValue(measureAs)
      probe.remove()
      const px = out.match(/^(-?\d*\.?\d+)px$/)
      return px ? `${Math.round(parseFloat(px[1]) * 10) / 10} px` : out || null
    },
  }
}

function fluidFields(editor: Editor, root: HTMLElement, t: T) {
  const styleOf = () => ((editor.StyleManager.getSelected() as { getStyle?: () => Record<string, string> } | undefined)?.getStyle?.() ?? {})
  const propOf = (el: Element) => FLUID_PROPS.find((p) => el.classList.contains(`gjs-sm-property__${p}`))
  const open = (prop: string, el: Element) => {
    const label = el.querySelector('.gjs-sm-label')?.textContent?.trim() || prop
    editor.trigger('pz:fluid', fluidRequest(editor, prop, label, String(styleOf()[prop] ?? ''), (value) => editor.StyleManager.addStyleTargets({ [prop]: value }, {})))
  }
  let queued = false
  const decorate = () => {
    queued = false
    const style = styleOf()
    root.querySelectorAll('.gjs-sm-property').forEach((el) => {
      const prop = propOf(el)
      if (!prop) return
      let btn = el.querySelector<HTMLButtonElement>(':scope > .pz-fluid')
      if (!btn) {
        btn = document.createElement('button')
        btn.type = 'button'
        btn.className = 'pz-fluid'
        btn.title = t('design.fluid.button')
        btn.addEventListener('click', (e) => {
          e.preventDefault()
          e.stopPropagation()
          open(prop, el)
        })
        el.appendChild(btn)
      }
      const parts = splitClamp(String(style[prop] ?? ''))
      el.classList.toggle('is-fluid', !!parts)
      const icon = '<iconify-icon icon="lucide:move-horizontal" width="12"></iconify-icon>'
      btn.innerHTML = icon
      if (parts) {
        const span = document.createElement('span')
        span.textContent = shortClamp(parts)
        btn.appendChild(span)
      }
    })
  }
  const schedule = () => {
    if (queued) return
    queued = true
    setTimeout(decorate, 30)
  }
  const later = () => {
    schedule()
    setTimeout(schedule, 250)
  }
  editor.on('load update undo redo component:toggled component:styleUpdate style:target styleable:change device:select', later)
  new MutationObserver((list) => {
    if (list.some((m) => [...m.addedNodes].some((n) => n instanceof Element && !n.classList.contains('pz-fluid') && !n.closest('.pz-fluid')))) schedule()
  }).observe(root, { childList: true, subtree: true })
}

function keepUnitChoice(root: HTMLElement) {
  const pending = new WeakMap<Element, string>()
  const parts = (el: Element) => {
    const field = el.closest('.gjs-field')
    return { field, input: field?.querySelector('input'), unit: field?.querySelector('select.gjs-input-unit') as HTMLSelectElement | null }
  }
  root.addEventListener(
    'change',
    (e) => {
      const target = e.target as Element
      const { field, input, unit } = parts(target)
      if (!field || !input || !unit) return
      if (target === unit && input.value.trim() === '' && unit.value) {
        const chosen = unit.value
        pending.set(field, chosen)
        for (const ms of [0, 60, 200]) setTimeout(() => input.value.trim() === '' && (unit.value = chosen), ms)
      } else if (target === input && /^-?\d*\.?\d+$/.test(input.value.trim()) && pending.has(field)) {
        input.value = input.value.trim() + pending.get(field)
        pending.delete(field)
      }
    },
    true,
  )
}

interface TextRte {
  el: HTMLElement
  doc: Document
  selection: () => Selection | null
}

export interface TextLinkRequest {
  href: string
  blank: boolean
  editing: boolean
  apply: (href: string, blank: boolean) => void
  remove: () => void
}

function linkAt(r: TextRte): HTMLAnchorElement | null {
  const node = r.selection()?.anchorNode
  const el = node ? (node.nodeType === 1 ? (node as Element) : node.parentElement) : null
  const a = el?.closest('a')
  return a && r.el.contains(a) ? (a as HTMLAnchorElement) : null
}

function textLink(editor: Editor, r: TextRte) {
  const sel = r.selection()
  if (!sel || !sel.rangeCount) return
  const range = sel.getRangeAt(0).cloneRange()
  const existing = linkAt(r)
  const restore = () => {
    r.el.focus()
    const s = r.doc.getSelection()
    s?.removeAllRanges()
    s?.addRange(range)
  }
  const setTarget = (a: Element, blank: boolean) => (blank ? a.setAttribute('target', '_blank') : a.removeAttribute('target'))
  const request: TextLinkRequest = {
    href: existing?.getAttribute('href') ?? '',
    blank: existing?.getAttribute('target') === '_blank',
    editing: !!existing,
    apply(href, blank) {
      if (existing) {
        existing.setAttribute('href', href)
        setTarget(existing, blank)
      } else {
        restore()
        const mark = `#pz-link-${Date.now()}`
        if (range.collapsed) {
          const a = r.doc.createElement('a')
          a.href = mark
          a.textContent = href
          range.insertNode(a)
        } else {
          r.doc.execCommand('createLink', false, mark)
        }
        r.el.querySelectorAll(`a[href="${mark}"]`).forEach((a) => {
          a.setAttribute('href', href)
          setTarget(a, blank)
        })
      }
    },
    remove() {
      existing?.replaceWith(...Array.from(existing.childNodes))
    },
  }
  editor.trigger('pz:text-link', request)
}

export interface SiteStyles {
  imports: string[]
  inline: string[]
  htmlAttrs: Record<string, string>
  bodyAttrs: Record<string, string>
}

export async function loadSiteStyles(url: string): Promise<SiteStyles> {
  const res = await fetch(url, { credentials: 'same-origin' })
  const doc = new DOMParser().parseFromString(await res.text(), 'text/html')
  const attrs = (el: Element) => Object.fromEntries(Array.from(el.attributes).map((a) => [a.name, a.value]))
  const imports: string[] = []
  const inline: string[] = []
  doc.querySelectorAll('link[rel="stylesheet"], style').forEach((el) => {
    if (el.tagName === 'LINK') {
      const href = (el as HTMLLinkElement).getAttribute('href')
      if (href) imports.push(new URL(href, window.location.href).href)
    } else if (!el.hasAttribute('data-pz')) {
      inline.push(el.textContent ?? '')
    }
  })
  return { imports, inline, htmlAttrs: attrs(doc.documentElement), bodyAttrs: attrs(doc.body) }
}

export function applySiteStyles(doc: Document, site: SiteStyles) {
  doc.querySelectorAll('style[data-pz-site]').forEach((el) => el.remove())
  const add = (css: string) => {
    const el = doc.createElement('style')
    el.setAttribute('data-pz-site', '')
    el.textContent = css
    doc.head.prepend(el)
    return el
  }
  const blocks: string[] = []
  const imports: string[] = site.imports.map((href) => `@import url(${JSON.stringify(href)}) layer(site);`)
  for (const css of site.inline) {
    const body = css.replace(/@import\s+(url\()?\s*(['"]?)([^'")\s;]+)\2\s*\)?[^;]*;/g, (_m, _u, _q, href: string) => {
      imports.push(`@import url(${JSON.stringify(new URL(href, window.location.href).href)}) layer(site);`)
      return ''
    })
    blocks.push(`@layer site{${body}}`)
  }
  const ordered = [...imports.map((i) => i), `@layer site;`].reverse()
  add(blocks.join('\n'))
  for (const css of ordered) add(css)
  for (const [k, v] of Object.entries(site.htmlAttrs)) doc.documentElement.setAttribute(k, v)
  for (const [k, v] of Object.entries(site.bodyAttrs)) {
    if (k === 'class') v.split(/\s+/).filter(Boolean).forEach((c) => (doc.body.classList.add(c), doc.documentElement.classList.add(c)))
    else if (k !== 'id') doc.body.setAttribute(k, v)
  }
  doc.body.classList.add('pz', 'pz-edit')
  doc.documentElement.classList.add('pz-edit')
}

const SAME_AS: Record<string, Record<string, string>> = {
  'text-align': { start: 'left', end: 'right' },
}

export function syncComputedDefaults(editor: Editor, root: HTMLElement | null, autoLabel: string) {
  const el = editor.getSelected()?.getEl()
  const win = el?.ownerDocument.defaultView
  if (!el || !win || !root) return
  const cs = win.getComputedStyle(el)
  root.querySelectorAll<HTMLElement>('.gjs-sm-property').forEach((prop) => {
    const name = Array.from(prop.classList).find((c) => c.startsWith('gjs-sm-property__'))?.slice(17)
    if (!name || prop.classList.contains('gjs-sm-composite') || prop.classList.contains('gjs-sm-stack')) return
    const value = cs.getPropertyValue(name).trim()
    const shown = name === 'font-family' ? value.split(',')[0].replace(/["']/g, '') : value
    const input = prop.querySelector<HTMLInputElement>('input[type="text"]')
    if (input) input.placeholder = shown
    const select = prop.querySelector<HTMLSelectElement>('select:not(.gjs-input-unit)')
    const empty = select?.querySelector<HTMLOptionElement>('option[value=""]')
    if (select && empty) {
      const key = SAME_AS[name]?.[shown] ?? shown
      const match = Array.from(select.options).find((o) => o.value !== '' && o.value === key)
      const label = match?.textContent?.trim() ?? (['auto', 'normal'].includes(shown) ? '' : shown)
      empty.textContent = label ? `${autoLabel} (${label})` : autoLabel
    }
    const swatch = prop.querySelector<HTMLElement>('.gjs-field-color-picker')
    if (swatch && input && (!input.value || input.value.includes('var('))) swatch.style.backgroundColor = value
  })
}

interface StyleProp {
  view?: { el?: HTMLElement }
  getProperties?: () => StyleProp[]
  getValue: () => string
  hasValue?: (opts?: { noParent?: boolean }) => boolean
  upValue: (value: string) => void
}

export function stylePropertyAt(editor: Editor, el: Element): StyleProp | undefined {
  let found: StyleProp | undefined
  const visit = (p: StyleProp) => {
    if (!p.view?.el?.contains(el)) return
    found = p
    p.getProperties?.().forEach(visit)
  }
  const sectors = editor.StyleManager.getSectors() as unknown as { forEach: (fn: (s: { getProperties: () => StyleProp[] }) => void) => void }
  sectors.forEach((s) => s.getProperties().forEach(visit))
  return found
}
