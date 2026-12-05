<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import draggable from 'vuedraggable'
import type { PageBlock, PageBlockKind, PageBlockLayout, RichDoc } from '../../types'
import { useConfirm } from '../../composables/useConfirm'
import PageBlockEditor from './PageBlockEditor.vue'

const { t } = useI18n()
const { confirm } = useConfirm()
const props = defineProps<{ modelValue: PageBlock[]; nested?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [PageBlock[]] }>()

const blocks = computed<PageBlock[]>({
  get: () => props.modelValue,
  set: (v) => emit('update:modelValue', v),
})
const openLayout = ref<string | null>(null)
const inserterAt = ref<number | null>(null)

const ALL: { type: PageBlockKind; icon: string }[] = [
  { type: 'text', icon: 'lucide:pilcrow' },
  { type: 'heading', icon: 'lucide:heading' },
  { type: 'image', icon: 'lucide:image' },
  { type: 'gallery', icon: 'lucide:images' },
  { type: 'video', icon: 'lucide:youtube' },
  { type: 'media_text', icon: 'lucide:layout-panel-left' },
  { type: 'columns', icon: 'lucide:columns-3' },
  { type: 'buttons', icon: 'lucide:mouse-pointer-click' },
  { type: 'group', icon: 'lucide:square-dashed' },
  { type: 'quote', icon: 'lucide:quote' },
  { type: 'code', icon: 'lucide:code-xml' },
  { type: 'markdown', icon: 'lucide:file-code-2' },
  { type: 'separator', icon: 'lucide:minus' },
  { type: 'spacer', icon: 'lucide:move-vertical' },
]
const catalog = computed(() => (props.nested ? ALL.filter((c) => c.type !== 'group') : ALL))
const iconOf = (type: string) => ALL.find((c) => c.type === type)?.icon ?? 'lucide:square'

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
  if (type === 'group') Object.assign(b, { blocks: [makeBlock('heading'), makeBlock('text')], layout: { background: 'soft' } })
  return b
}

function insert(type: PageBlockKind, at: number) {
  const list = [...blocks.value]
  list.splice(at, 0, makeBlock(type))
  blocks.value = list
  inserterAt.value = null
}
function move(i: number, dir: -1 | 1) {
  const j = i + dir
  if (j < 0 || j >= blocks.value.length) return
  const list = [...blocks.value]
  ;[list[i], list[j]] = [list[j], list[i]]
  blocks.value = list
}
function reId(b: PageBlock): PageBlock {
  b.id = uid()
  b.blocks?.forEach(reId)
  return b
}
function duplicate(i: number) {
  const list = [...blocks.value]
  list.splice(i + 1, 0, reId(JSON.parse(JSON.stringify(blocks.value[i])) as PageBlock))
  blocks.value = list
}
async function removeBlock(i: number) {
  if (!(await confirm({ message: t('pageEditor.removeBlockConfirm'), confirmLabel: t('common.delete'), destructive: true }))) return
  blocks.value = blocks.value.filter((_, k) => k !== i)
}

const WIDTHS = ['text', 'wide', 'full'] as const
const ALIGNS = [
  { id: 'left', icon: 'lucide:align-left' },
  { id: 'center', icon: 'lucide:align-center' },
  { id: 'right', icon: 'lucide:align-right' },
] as const
const SPACES = ['none', 's', 'm', 'l', 'xl'] as const
const BACKGROUNDS = ['none', 'soft', 'accent', 'dark'] as const
const WIDE_DEFAULT: PageBlockKind[] = ['gallery', 'media_text', 'columns', 'video', 'group']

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
</script>

<template>
  <div>
    <draggable v-model="blocks" item-key="id" handle=".pe-handle" :animation="160">
      <template #item="{ element: b, index: i }">
        <div>
          <div class="pe-insert">
            <button type="button" class="pe-insert__btn" :title="t('pageEditor.addBlock')" @click="inserterAt = inserterAt === i ? null : i">
              <iconify-icon icon="lucide:plus" width="14"></iconify-icon>
            </button>
          </div>
          <div v-if="inserterAt === i" class="pe-catalog">
            <button v-for="c in catalog" :key="c.type" type="button" class="pe-catalog__item" @click="insert(c.type, i)">
              <iconify-icon :icon="c.icon" width="18"></iconify-icon>{{ t('pageEditor.types.' + c.type) }}
            </button>
          </div>
          <section class="pe-block" :class="nested ? 'pe-block--nested' : 'tile !p-4'">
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
                <button type="button" class="pe-tool" :disabled="i === blocks.length - 1" :title="t('pageEditor.moveDown')" @click="move(i, 1)">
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
            <PageBlockList v-if="b.type === 'group'" :model-value="b.blocks ?? []" nested @update:model-value="b.blocks = $event" />
            <PageBlockEditor v-else :block="b" />
          </section>
        </div>
      </template>
    </draggable>

    <div>
      <button type="button" class="pe-add" :class="{ 'pe-add--nested': nested }" @click="inserterAt = inserterAt === blocks.length ? null : blocks.length">
        <iconify-icon icon="lucide:plus" width="18"></iconify-icon>{{ nested ? t('pageEditor.addToGroup') : t('pageEditor.addBlock') }}
      </button>
      <div v-if="inserterAt === blocks.length" class="pe-catalog mt-2">
        <button v-for="c in catalog" :key="c.type" type="button" class="pe-catalog__item" @click="insert(c.type, blocks.length)">
          <iconify-icon :icon="c.icon" width="18"></iconify-icon>{{ t('pageEditor.types.' + c.type) }}
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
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
.pe-block--nested {
  padding: 12px;
  border-radius: 14px;
  border: 1px solid rgb(var(--ink-100-rgb) / 0.12);
  background: rgb(var(--ink-900-rgb) / 0.6);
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
.pe-add--nested {
  padding: 10px;
  font-size: 13px;
}
.pe-add:hover {
  color: rgb(var(--ink-100-rgb));
  border-color: rgb(var(--ink-100-rgb) / 0.5);
}
</style>
