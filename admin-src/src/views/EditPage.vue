<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import draggable from 'vuedraggable'
import { api } from '../api'
import type { PageBlock, PageBlockKind, PageBlockLayout, PageData, RichDoc } from '../types'
import { useConfirm } from '../composables/useConfirm'
import { useAuth } from '../stores/auth'
import { slugError, slugify, usePages, type PageBlockRow } from '../composables/usePages'
import MediaPicker from '../components/MediaPicker.vue'
import PageBlockEditor from '../components/page/PageBlockEditor.vue'

const { t } = useI18n()
const { confirm } = useConfirm()
const props = defineProps<{ id: string }>()
const router = useRouter()
const auth = useAuth()
const { linkedBy, load } = usePages()

const page = ref<PageBlockRow | null>(null)
const savedSnapshot = ref('')
const saving = ref(false)
const slugTouched = ref(false)
const openLayout = ref<string | null>(null)
const inserterAt = ref<number | null>(null)
const showSeo = ref(false)
const device = ref<'mobile' | 'desktop'>('desktop')
const cacheBust = ref(Date.now())
const previewForm = ref<HTMLFormElement | null>(null)
const previewIsDraft = ref(false)
let previewTimer: ReturnType<typeof setTimeout> | undefined
const frameBox = ref<HTMLElement | null>(null)
const boxWidth = ref(0)
let resizeObs: ResizeObserver | null = null
const frameWidth = computed(() => (device.value === 'desktop' ? 1280 : 390))
const frameScale = computed(() => (boxWidth.value > 0 ? Math.min(1, boxWidth.value / frameWidth.value) : 1))
const frameStyle = computed(() => ({
  width: `${frameWidth.value}px`,
  height: `${100 / frameScale.value}%`,
  transform: `scale(${frameScale.value})`,
}))

const data = computed(() => (page.value?.data ?? {}) as PageData)
const content = computed<PageBlock[]>({
  get: () => data.value.content ?? [],
  set: (v) => {
    if (page.value) (page.value.data as PageData).content = v
  },
})
const isDirty = computed(() => !!page.value && JSON.stringify(page.value) !== savedSnapshot.value)
const slugProblem = computed(() => (page.value ? slugError(data.value.slug ?? '', page.value.id) : ''))
const linkedName = computed(() => (page.value ? linkedBy.value[page.value.id] : undefined))
const savedSlug = computed(() => (savedSnapshot.value ? ((JSON.parse(savedSnapshot.value) as PageBlockRow).data as PageData).slug ?? '' : ''))
const draftJson = computed(() => (page.value ? JSON.stringify({ data: page.value.data, style: page.value.style ?? {} }) : ''))
const host = window.location.host

const CATALOG: { type: PageBlockKind; icon: string }[] = [
  { type: 'text', icon: 'lucide:pilcrow' },
  { type: 'heading', icon: 'lucide:heading' },
  { type: 'image', icon: 'lucide:image' },
  { type: 'gallery', icon: 'lucide:images' },
  { type: 'video', icon: 'lucide:youtube' },
  { type: 'media_text', icon: 'lucide:layout-panel-left' },
  { type: 'columns', icon: 'lucide:columns-3' },
  { type: 'buttons', icon: 'lucide:mouse-pointer-click' },
  { type: 'quote', icon: 'lucide:quote' },
  { type: 'code', icon: 'lucide:code-xml' },
  { type: 'markdown', icon: 'lucide:file-code-2' },
  { type: 'separator', icon: 'lucide:minus' },
  { type: 'spacer', icon: 'lucide:move-vertical' },
]
const iconOf = (type: string) => CATALOG.find((c) => c.type === type)?.icon ?? 'lucide:square'

const uid = () => Math.random().toString(16).slice(2, 14)
const emptyDoc = (): RichDoc => ({ type: 'doc', content: [{ type: 'paragraph' }] })

function makeBlock(type: PageBlockKind): PageBlock {
  const b: PageBlock = { id: uid(), type }
  if (type === 'text') b.doc = emptyDoc()
  if (type === 'heading') Object.assign(b, { level: 2, text: '' })
  if (type === 'markdown') b.md = ''
  if (type === 'image') Object.assign(b, { src: '', alt: '', caption: '', link: '' })
  if (type === 'gallery') Object.assign(b, { images: [], cols: 3 })
  if (type === 'video') Object.assign(b, { url: '', caption: '' })
  if (type === 'media_text') Object.assign(b, { src: '', alt: '', side: 'left', doc: emptyDoc() })
  if (type === 'columns') b.columns = [{ doc: emptyDoc() }, { doc: emptyDoc() }]
  if (type === 'buttons') b.items = [{ label: '', url: '', style: 'primary' }]
  if (type === 'quote') Object.assign(b, { text: '', cite: '' })
  if (type === 'code') b.code = ''
  if (type === 'spacer') b.size = 'm'
  return b
}

function insert(type: PageBlockKind, at: number) {
  const list = [...content.value]
  list.splice(at, 0, makeBlock(type))
  content.value = list
  inserterAt.value = null
}
function move(i: number, dir: -1 | 1) {
  const j = i + dir
  if (j < 0 || j >= content.value.length) return
  const list = [...content.value]
  ;[list[i], list[j]] = [list[j], list[i]]
  content.value = list
}
function duplicate(i: number) {
  const copy = JSON.parse(JSON.stringify(content.value[i])) as PageBlock
  copy.id = uid()
  const list = [...content.value]
  list.splice(i + 1, 0, copy)
  content.value = list
}
async function removeBlock(i: number) {
  if (!(await confirm({ message: t('pageEditor.removeBlockConfirm'), confirmLabel: t('common.delete'), destructive: true }))) return
  content.value = content.value.filter((_, k) => k !== i)
}

const WIDTHS = ['text', 'wide', 'full'] as const
const ALIGNS = [
  { id: 'left', icon: 'lucide:align-left' },
  { id: 'center', icon: 'lucide:align-center' },
  { id: 'right', icon: 'lucide:align-right' },
] as const
const SPACES = ['none', 's', 'm', 'l', 'xl'] as const
const BACKGROUNDS = ['none', 'soft', 'accent', 'dark'] as const
const WIDE_DEFAULT: PageBlockKind[] = ['gallery', 'media_text', 'columns', 'video']

function layoutOf(b: PageBlock): Required<PageBlockLayout> {
  const l = b.layout ?? {}
  return {
    width: l.width ?? (WIDE_DEFAULT.includes(b.type) ? 'wide' : 'text'),
    align: l.align ?? 'left',
    space_top: l.space_top ?? 'm',
    space_bottom: l.space_bottom ?? 'm',
    background: l.background ?? 'none',
  }
}
function setLayout<K extends keyof PageBlockLayout>(b: PageBlock, key: K, value: PageBlockLayout[K]) {
  b.layout = { ...(b.layout ?? {}), [key]: value }
}

function refreshPreview(force = false) {
  if (isDirty.value && previewForm.value) {
    previewForm.value.submit()
    previewIsDraft.value = true
  } else if (force || previewIsDraft.value) {
    cacheBust.value = Date.now()
    previewIsDraft.value = false
  }
}
watch(draftJson, () => {
  clearTimeout(previewTimer)
  previewTimer = setTimeout(() => refreshPreview(), 500)
})
onBeforeUnmount(() => {
  clearTimeout(previewTimer)
  resizeObs?.disconnect()
})
watch(frameBox, (el) => {
  resizeObs?.disconnect()
  if (!el) return
  resizeObs = new ResizeObserver(([entry]) => (boxWidth.value = entry.contentRect.width))
  resizeObs.observe(el)
})

watch(
  () => data.value.title,
  (title) => {
    if (!page.value || slugTouched.value) return
    ;(page.value.data as PageData).slug = slugify(title ?? '')
  },
)

onMounted(async () => {
  await load()
  const { blocks } = await api.listBlocks()
  const b = blocks.find((x) => x.id === Number(props.id))
  if (!b || b.type !== 'page') {
    router.push('/pages')
    return
  }
  const d = b.data as PageData
  b.data = { title: d.title ?? '', slug: d.slug ?? '', description: d.description ?? '', image: d.image ?? '', content: Array.isArray(d.content) ? d.content : [] }
  page.value = b
  slugTouched.value = (d.slug ?? '') !== '' && d.slug !== slugify(d.title ?? '')
  savedSnapshot.value = JSON.stringify(b)
})

async function save() {
  if (!page.value || saving.value || slugProblem.value) return
  saving.value = true
  try {
    const r = await api.updateBlock(page.value.id, { data: page.value.data })
    page.value = r.block as PageBlockRow
    savedSnapshot.value = JSON.stringify(r.block)
    previewIsDraft.value = false
    cacheBust.value = Date.now()
    await load()
  } finally {
    saving.value = false
  }
}

function discard() {
  if (savedSnapshot.value) page.value = JSON.parse(savedSnapshot.value)
}

async function remove() {
  if (!page.value) return
  const message = linkedName.value ? t('pages.deleteLinkedConfirm', { name: linkedName.value }) : t('pages.deleteConfirm')
  if (!(await confirm({ message, confirmLabel: t('common.delete'), destructive: true }))) return
  await api.deleteBlock(page.value.id)
  savedSnapshot.value = JSON.stringify(page.value)
  await load()
  router.push('/pages')
}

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
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <template v-if="page">
    <div class="flex flex-wrap items-center gap-3 mb-6">
      <button class="btn-icon" :aria-label="t('pageEditor.back')" @click="router.push('/pages')">
        <iconify-icon icon="lucide:arrow-left" width="18"></iconify-icon>
      </button>
      <div class="min-w-0">
        <p class="eyebrow">{{ t('pages.eyebrow') }}</p>
        <h1 class="heading truncate">{{ data.title || t('pages.untitled') }}</h1>
      </div>
      <div class="ml-auto flex flex-wrap items-center gap-2">
        <span v-if="linkedName" class="pg-status pg-status--on" :title="t('pages.linkedHelp')">
          <iconify-icon icon="lucide:link" width="13"></iconify-icon>{{ t('pages.linkedTo', { name: linkedName }) }}
        </span>
        <span v-else class="pg-status" :title="t('pages.hiddenHelp')">
          <iconify-icon icon="lucide:eye-off" width="13"></iconify-icon>{{ t('pages.hidden') }}
        </span>
        <a v-if="savedSlug && !slugError(savedSlug, page.id)" class="btn btn-ghost" :href="`/${savedSlug}`" target="_blank" rel="noopener">
          <iconify-icon icon="lucide:external-link" width="18"></iconify-icon>{{ t('pageEditor.open') }}
        </a>
        <button class="btn btn-danger" @click="remove">
          <iconify-icon icon="lucide:trash-2" width="18"></iconify-icon>{{ t('pages.delete') }}
        </button>
        <button v-if="isDirty" class="btn btn-ghost" @click="discard">{{ t('pageEditor.discard') }}</button>
        <button class="btn btn-primary" :disabled="!isDirty || saving || !!slugProblem" @click="save">
          <iconify-icon :icon="saving ? 'lucide:loader-circle' : 'lucide:check'" :class="saving ? 'animate-spin' : ''" width="18"></iconify-icon>
          {{ isDirty ? t('pageEditor.save') : t('pageEditor.saved') }}
        </button>
      </div>
    </div>

    <div class="grid xl:grid-cols-[minmax(0,1fr)_minmax(380px,0.8fr)] gap-6 items-start">
      <div class="space-y-4 min-w-0">
        <section class="tile">
          <div class="field">
            <label>{{ t('pageEditor.title') }}</label>
            <input v-model="(page.data as PageData).title" type="text" class="!text-lg" :placeholder="t('pageEditor.titlePlaceholder')" />
          </div>
          <div class="field !mb-0">
            <label>{{ t('pageEditor.slug') }}</label>
            <div class="flex items-center gap-2">
              <span class="text-ink-300 text-sm whitespace-nowrap">{{ host }}/</span>
              <input
                :value="data.slug"
                type="text"
                :class="{ 'input-invalid': slugProblem && slugProblem !== 'empty' }"
                @input="
                  (e) => {
                    slugTouched = true
                    ;(page!.data as PageData).slug = (e.target as HTMLInputElement).value.toLowerCase()
                  }
                "
              />
            </div>
            <p class="text-xs mt-1" :class="slugProblem ? 'text-red-300' : 'text-ink-300'">
              {{ slugProblem ? t('pageEditor.slugErrors.' + slugProblem) : t('pageEditor.slugHelp') }}
            </p>
          </div>
          <button type="button" class="mt-4 text-sm text-ink-300 hover:text-ink-100 flex items-center gap-1.5" @click="showSeo = !showSeo">
            <iconify-icon :icon="showSeo ? 'lucide:chevron-down' : 'lucide:chevron-right'" width="16"></iconify-icon>
            {{ t('pageEditor.seo') }}
          </button>
          <div v-if="showSeo" class="mt-3">
            <div class="field">
              <label>{{ t('pageEditor.description') }}</label>
              <textarea v-model="(page.data as PageData).description" rows="2"></textarea>
              <p class="text-xs text-ink-300 mt-1">{{ t('pageEditor.descriptionHelp') }}</p>
            </div>
            <div class="field !mb-0">
              <label>{{ t('pageEditor.image') }}</label>
              <MediaPicker :model-value="data.image ?? ''" @update:model-value="(page!.data as PageData).image = $event" />
              <p class="text-xs text-ink-300 mt-1">{{ t('pageEditor.imageHelp') }}</p>
            </div>
          </div>
        </section>

        <draggable v-model="content" item-key="id" handle=".pe-handle" :animation="160" class="space-y-0">
          <template #item="{ element: b, index: i }">
            <div>
              <div class="pe-insert">
                <button type="button" class="pe-insert__btn" :title="t('pageEditor.addBlock')" @click="inserterAt = inserterAt === i ? null : i">
                  <iconify-icon icon="lucide:plus" width="14"></iconify-icon>
                </button>
              </div>
              <div v-if="inserterAt === i" class="pe-catalog">
                <button v-for="c in CATALOG" :key="c.type" type="button" class="pe-catalog__item" @click="insert(c.type, i)">
                  <iconify-icon :icon="c.icon" width="18"></iconify-icon>{{ t('pageEditor.types.' + c.type) }}
                </button>
              </div>
              <section class="tile !p-4 pe-block">
                <header class="flex items-center gap-2 mb-3">
                  <button type="button" class="pe-handle" :title="t('pageEditor.drag')">
                    <iconify-icon icon="lucide:grip-vertical" width="16"></iconify-icon>
                  </button>
                  <iconify-icon :icon="iconOf(b.type)" width="16" class="text-ink-300"></iconify-icon>
                  <span class="text-sm font-medium">{{ t('pageEditor.types.' + b.type) }}</span>
                  <div class="ml-auto flex items-center gap-1">
                    <button type="button" class="pe-tool" :class="{ 'is-active': openLayout === b.id }" :title="t('pageEditor.layoutTitle')" @click="openLayout = openLayout === b.id ? null : b.id">
                      <iconify-icon icon="lucide:sliders-horizontal" width="15"></iconify-icon>
                    </button>
                    <button type="button" class="pe-tool" :disabled="i === 0" :title="t('pageEditor.moveUp')" @click="move(i, -1)">
                      <iconify-icon icon="lucide:arrow-up" width="15"></iconify-icon>
                    </button>
                    <button type="button" class="pe-tool" :disabled="i === content.length - 1" :title="t('pageEditor.moveDown')" @click="move(i, 1)">
                      <iconify-icon icon="lucide:arrow-down" width="15"></iconify-icon>
                    </button>
                    <button type="button" class="pe-tool" :title="t('pageEditor.duplicate')" @click="duplicate(i)">
                      <iconify-icon icon="lucide:copy" width="15"></iconify-icon>
                    </button>
                    <button type="button" class="pe-tool pe-tool--danger" :title="t('pageEditor.remove')" @click="removeBlock(i)">
                      <iconify-icon icon="lucide:trash-2" width="15"></iconify-icon>
                    </button>
                  </div>
                </header>
                <div v-if="openLayout === b.id" class="pe-layout">
                  <div class="pe-layout__row">
                    <span>{{ t('pageEditor.layout.width') }}</span>
                    <div class="pe-seg">
                      <button v-for="w in WIDTHS" :key="w" type="button" class="pe-seg__btn" :class="{ 'is-active': layoutOf(b).width === w }" @click="setLayout(b, 'width', w)">{{ t('pageEditor.layout.widths.' + w) }}</button>
                    </div>
                  </div>
                  <div class="pe-layout__row">
                    <span>{{ t('pageEditor.layout.align') }}</span>
                    <div class="pe-seg">
                      <button v-for="a in ALIGNS" :key="a.id" type="button" class="pe-seg__btn" :class="{ 'is-active': layoutOf(b).align === a.id }" :title="t('pageEditor.layout.' + a.id)" @click="setLayout(b, 'align', a.id)">
                        <iconify-icon :icon="a.icon" width="14"></iconify-icon>
                      </button>
                    </div>
                  </div>
                  <div class="pe-layout__row">
                    <span>{{ t('pageEditor.layout.spaceTop') }}</span>
                    <div class="pe-seg">
                      <button v-for="s in SPACES" :key="s" type="button" class="pe-seg__btn" :class="{ 'is-active': layoutOf(b).space_top === s }" @click="setLayout(b, 'space_top', s)">{{ t('pageEditor.space.' + s) }}</button>
                    </div>
                  </div>
                  <div class="pe-layout__row">
                    <span>{{ t('pageEditor.layout.spaceBottom') }}</span>
                    <div class="pe-seg">
                      <button v-for="s in SPACES" :key="s" type="button" class="pe-seg__btn" :class="{ 'is-active': layoutOf(b).space_bottom === s }" @click="setLayout(b, 'space_bottom', s)">{{ t('pageEditor.space.' + s) }}</button>
                    </div>
                  </div>
                  <div class="pe-layout__row">
                    <span>{{ t('pageEditor.layout.background') }}</span>
                    <div class="pe-seg">
                      <button v-for="bg in BACKGROUNDS" :key="bg" type="button" class="pe-seg__btn" :class="{ 'is-active': layoutOf(b).background === bg }" @click="setLayout(b, 'background', bg)">{{ t('pageEditor.layout.backgrounds.' + bg) }}</button>
                    </div>
                  </div>
                </div>
                <PageBlockEditor :block="b" />
              </section>
            </div>
          </template>
        </draggable>

        <div>
          <button type="button" class="pe-add" @click="inserterAt = inserterAt === content.length ? null : content.length">
            <iconify-icon icon="lucide:plus" width="18"></iconify-icon>{{ t('pageEditor.addBlock') }}
          </button>
          <div v-if="inserterAt === content.length" class="pe-catalog mt-2">
            <button v-for="c in CATALOG" :key="c.type" type="button" class="pe-catalog__item" @click="insert(c.type, content.length)">
              <iconify-icon :icon="c.icon" width="18"></iconify-icon>{{ t('pageEditor.types.' + c.type) }}
            </button>
          </div>
        </div>
      </div>

      <aside class="tile xl:sticky xl:top-6">
        <div class="flex items-center gap-2 mb-3">
          <h3 class="font-display text-lg">{{ t('pageEditor.preview') }}</h3>
          <div class="pe-seg ml-auto">
            <button type="button" class="pe-seg__btn" :class="{ 'is-active': device === 'desktop' }" @click="device = 'desktop'">
              <iconify-icon icon="lucide:monitor" width="14"></iconify-icon>
            </button>
            <button type="button" class="pe-seg__btn" :class="{ 'is-active': device === 'mobile' }" @click="device = 'mobile'">
              <iconify-icon icon="lucide:smartphone" width="14"></iconify-icon>
            </button>
          </div>
          <button class="btn-icon" :title="t('pageEditor.previewReload')" @click="refreshPreview(true)">
            <iconify-icon icon="lucide:refresh-cw" width="16"></iconify-icon>
          </button>
        </div>
        <div ref="frameBox" class="pe-frame">
          <iframe name="edit-page-preview" :style="frameStyle" :src="`/api/preview?only=${page.id}&view=page&t=${cacheBust}`" :title="t('pageEditor.preview')"></iframe>
        </div>
        <form ref="previewForm" method="post" action="/api/preview" target="edit-page-preview" class="hidden">
          <input type="hidden" name="_csrf" :value="auth.csrf ?? ''" />
          <input type="hidden" name="only" :value="page.id" />
          <input type="hidden" name="view" value="page" />
          <input type="hidden" name="draft" :value="draftJson" />
        </form>
        <p class="text-xs text-ink-300 mt-2">{{ isDirty ? t('pageEditor.previewDraft') : t('pageEditor.previewHint') }}</p>
      </aside>
    </div>
  </template>
  <div v-else class="text-ink-300">{{ t('pageEditor.loading') }}</div>
</template>

<style scoped>
.pg-status {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 12px;
  padding: 6px 11px;
  border-radius: 999px;
  border: 1px solid rgb(var(--ink-100-rgb) / 0.2);
  color: rgb(var(--ink-300-rgb));
}
.pg-status--on {
  color: rgb(74 222 128);
  border-color: rgb(74 222 128 / 0.4);
  background: rgb(74 222 128 / 0.08);
}
.pe-insert {
  height: 22px;
  display: grid;
  place-items: center;
  position: relative;
}
.pe-insert::before {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  top: 50%;
  border-top: 1px dashed rgb(var(--ink-100-rgb) / 0.15);
  opacity: 0;
  transition: opacity 0.15s;
}
.pe-insert:hover::before {
  opacity: 1;
}
.pe-insert__btn {
  position: relative;
  width: 22px;
  height: 22px;
  display: grid;
  place-items: center;
  border-radius: 999px;
  color: rgb(var(--ink-300-rgb));
  background: rgb(var(--ink-800-rgb));
  border: 1px solid rgb(var(--ink-700-rgb));
  opacity: 0.55;
  transition: opacity 0.15s;
}
.pe-insert:hover .pe-insert__btn,
.pe-insert__btn:focus-visible {
  opacity: 1;
  color: rgb(var(--ink-100-rgb));
}
.pe-catalog {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 6px;
  padding: 10px;
  margin-bottom: 8px;
  border-radius: 14px;
  border: 1px solid rgb(var(--ink-100-rgb) / 0.15);
  background: rgb(var(--ink-900-rgb));
}
.pe-catalog__item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 9px 10px;
  border-radius: 10px;
  font-size: 13px;
  text-align: left;
  color: rgb(var(--ink-100-rgb));
  background: rgb(var(--ink-800-rgb));
}
.pe-catalog__item:hover {
  background: rgb(var(--ink-700-rgb));
}
.pe-handle {
  cursor: grab;
  color: rgb(var(--ink-300-rgb));
  display: grid;
  place-items: center;
}
.pe-tool {
  width: 28px;
  height: 28px;
  display: grid;
  place-items: center;
  border-radius: 8px;
  color: rgb(var(--ink-300-rgb));
}
.pe-tool:hover:not(:disabled) {
  color: rgb(var(--ink-100-rgb));
  background: rgb(var(--ink-800-rgb));
}
.pe-tool:disabled {
  opacity: 0.3;
}
.pe-tool.is-active {
  color: rgb(var(--ink-900-rgb));
  background: rgb(var(--ink-100-rgb));
}
.pe-tool--danger:hover:not(:disabled) {
  color: rgb(252 165 165);
}
.pe-layout {
  display: grid;
  gap: 8px;
  padding: 10px 12px;
  margin-bottom: 12px;
  border-radius: 12px;
  background: rgb(var(--ink-800-rgb));
}
.pe-layout__row {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-wrap: wrap;
  font-size: 13px;
}
.pe-layout__row > span {
  width: 110px;
  color: rgb(var(--ink-300-rgb));
}
.pe-add {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 14px;
  margin-top: 12px;
  border-radius: 16px;
  border: 1.5px dashed rgb(var(--ink-100-rgb) / 0.25);
  color: rgb(var(--ink-300-rgb));
  font-size: 14px;
}
.pe-add:hover {
  color: rgb(var(--ink-100-rgb));
  border-color: rgb(var(--ink-100-rgb) / 0.5);
}
.pe-frame {
  position: relative;
  border-radius: 14px;
  overflow: hidden;
  border: 1px solid rgb(var(--ink-100-rgb) / 0.1);
  background: #000;
  height: 72vh;
}
.pe-frame iframe {
  position: absolute;
  top: 0;
  left: 50%;
  translate: -50% 0;
  transform-origin: top center;
  border: 0;
  max-width: none;
}
</style>
