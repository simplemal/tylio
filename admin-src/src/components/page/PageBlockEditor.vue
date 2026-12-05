<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { PageBlock, RichDoc } from '../../types'
import MediaPicker from '../MediaPicker.vue'
import RichText from './RichText.vue'

const { t } = useI18n()
const props = defineProps<{ block: PageBlock }>()

const emptyDoc = (): RichDoc => ({ type: 'doc', content: [{ type: 'paragraph' }] })

function addImage() {
  props.block.images = [...(props.block.images ?? []), { src: '', alt: '' }]
}
function removeImage(i: number) {
  props.block.images = (props.block.images ?? []).filter((_, k) => k !== i)
}
function setColumnCount(n: number) {
  const cols = [...(props.block.columns ?? [])]
  while (cols.length < n) cols.push({ doc: emptyDoc() })
  props.block.columns = cols.slice(0, n)
}
function addButton() {
  props.block.items = [...(props.block.items ?? []), { label: '', url: '', style: (props.block.items ?? []).length ? 'ghost' : 'primary' }]
}
function removeButton(i: number) {
  props.block.items = (props.block.items ?? []).filter((_, k) => k !== i)
}
</script>

<template>
  <div class="pbe">
    <RichText v-if="block.type === 'text'" v-model="block.doc" />

    <div v-else-if="block.type === 'heading'" class="flex gap-2 items-start">
      <select v-model.number="block.level" class="!w-24 flex-shrink-0">
        <option :value="1">H1</option>
        <option :value="2">H2</option>
        <option :value="3">H3</option>
        <option :value="4">H4</option>
      </select>
      <input v-model="block.text" type="text" :placeholder="t('pageEditor.fields.headingPlaceholder')" class="pbe-heading" :class="`pbe-heading--${block.level ?? 2}`" />
    </div>

    <div v-else-if="block.type === 'markdown'">
      <textarea v-model="block.md" rows="8" class="font-mono text-sm" :placeholder="t('pageEditor.fields.markdownPlaceholder')"></textarea>
    </div>

    <div v-else-if="block.type === 'image'" class="space-y-3">
      <MediaPicker :model-value="block.src ?? ''" @update:model-value="block.src = $event" />
      <div class="grid sm:grid-cols-2 gap-3">
        <input v-model="block.alt" type="text" :placeholder="t('pageEditor.fields.alt')" />
        <input v-model="block.caption" type="text" :placeholder="t('pageEditor.fields.caption')" />
      </div>
      <input v-model="block.link" type="url" :placeholder="t('pageEditor.fields.imageLink')" />
      <div class="flex flex-wrap items-center gap-x-5 gap-y-2 text-sm">
        <div class="flex items-center gap-2">
          <span class="text-ink-300">{{ t('pageEditor.fields.imageSize') }}</span>
          <div class="pe-seg">
            <button v-for="s in ['s', 'm', 'l'] as const" :key="s" type="button" class="pe-seg__btn" :class="{ 'is-active': (block.size ?? 'l') === s }" @click="block.size = s">{{ t('pageEditor.fields.imageSizes.' + s) }}</button>
          </div>
        </div>
        <label class="flex items-center gap-2 text-sm text-ink-300 cursor-pointer">
          <input type="checkbox" class="!w-auto" :checked="block.frame !== false" @change="block.frame = ($event.target as HTMLInputElement).checked" />
          {{ t('pageEditor.fields.frame') }}
        </label>
      </div>
    </div>

    <div v-else-if="block.type === 'gallery'" class="space-y-3">
      <div class="flex items-center gap-2 text-sm">
        <span class="text-ink-300">{{ t('pageEditor.fields.galleryColumns') }}</span>
        <div class="pe-seg">
          <button v-for="n in [2, 3, 4]" :key="n" type="button" class="pe-seg__btn" :class="{ 'is-active': (block.cols ?? 3) === n }" @click="block.cols = n">{{ n }}</button>
        </div>
      </div>
      <div class="grid sm:grid-cols-2 gap-3">
        <div v-for="(img, i) in block.images ?? []" :key="i" class="pbe-sub">
          <MediaPicker :model-value="img.src" @update:model-value="img.src = $event" />
          <div class="flex gap-2 mt-2">
            <input v-model="img.alt" type="text" :placeholder="t('pageEditor.fields.alt')" />
            <button type="button" class="btn-icon flex-shrink-0" :title="t('pageEditor.remove')" @click="removeImage(i)">
              <iconify-icon icon="lucide:x" width="16"></iconify-icon>
            </button>
          </div>
        </div>
      </div>
      <button type="button" class="btn btn-ghost !py-1.5 text-sm" @click="addImage">
        <iconify-icon icon="lucide:plus" width="16"></iconify-icon>
        {{ t('pageEditor.fields.addImage') }}
      </button>
      <label class="flex items-center gap-2 text-sm text-ink-300 cursor-pointer">
        <input type="checkbox" class="!w-auto" :checked="block.frame !== false" @change="block.frame = ($event.target as HTMLInputElement).checked" />
        {{ t('pageEditor.fields.frame') }}
      </label>
    </div>

    <div v-else-if="block.type === 'video'" class="space-y-3">
      <input v-model="block.url" type="url" :placeholder="t('pageEditor.fields.videoUrl')" />
      <input v-model="block.caption" type="text" :placeholder="t('pageEditor.fields.caption')" />
    </div>

    <div v-else-if="block.type === 'media_text'" class="space-y-3">
      <div class="flex items-center gap-2 text-sm">
        <span class="text-ink-300">{{ t('pageEditor.fields.imageSide') }}</span>
        <div class="pe-seg">
          <button type="button" class="pe-seg__btn" :class="{ 'is-active': block.side !== 'right' }" @click="block.side = 'left'">
            <iconify-icon icon="lucide:panel-left" width="14"></iconify-icon>{{ t('pageEditor.layout.left') }}
          </button>
          <button type="button" class="pe-seg__btn" :class="{ 'is-active': block.side === 'right' }" @click="block.side = 'right'">
            <iconify-icon icon="lucide:panel-right" width="14"></iconify-icon>{{ t('pageEditor.layout.right') }}
          </button>
        </div>
      </div>
      <div class="grid md:grid-cols-2 gap-3">
        <div class="space-y-2" :class="{ 'md:order-2': block.side === 'right' }">
          <MediaPicker :model-value="block.src ?? ''" @update:model-value="block.src = $event" />
          <input v-model="block.alt" type="text" :placeholder="t('pageEditor.fields.alt')" />
        </div>
        <RichText v-model="block.doc" compact />
      </div>
      <label class="flex items-center gap-2 text-sm text-ink-300 cursor-pointer">
        <input type="checkbox" class="!w-auto" :checked="block.frame !== false" @change="block.frame = ($event.target as HTMLInputElement).checked" />
        {{ t('pageEditor.fields.frame') }}
      </label>
    </div>

    <div v-else-if="block.type === 'columns'" class="space-y-3">
      <div class="flex items-center gap-2 text-sm">
        <span class="text-ink-300">{{ t('pageEditor.fields.columnCount') }}</span>
        <div class="pe-seg">
          <button v-for="n in [2, 3]" :key="n" type="button" class="pe-seg__btn" :class="{ 'is-active': (block.columns ?? []).length === n }" @click="setColumnCount(n)">{{ n }}</button>
        </div>
      </div>
      <div class="grid gap-3" :class="(block.columns ?? []).length === 3 ? 'lg:grid-cols-3' : 'md:grid-cols-2'">
        <RichText v-for="(col, i) in block.columns ?? []" :key="i" v-model="col.doc" compact />
      </div>
    </div>

    <div v-else-if="block.type === 'buttons'" class="space-y-2">
      <div v-for="(b, i) in block.items ?? []" :key="i" class="flex flex-wrap gap-2 items-center">
        <input v-model="b.label" type="text" class="!w-auto flex-1 min-w-[140px]" :placeholder="t('pageEditor.fields.buttonLabel')" />
        <input v-model="b.url" type="url" class="!w-auto flex-[2] min-w-[200px]" :placeholder="t('pageEditor.fields.buttonUrl')" />
        <div class="pe-seg">
          <button type="button" class="pe-seg__btn" :class="{ 'is-active': b.style !== 'ghost' }" @click="b.style = 'primary'">{{ t('pageEditor.fields.buttonPrimary') }}</button>
          <button type="button" class="pe-seg__btn" :class="{ 'is-active': b.style === 'ghost' }" @click="b.style = 'ghost'">{{ t('pageEditor.fields.buttonGhost') }}</button>
        </div>
        <button type="button" class="btn-icon" :title="t('pageEditor.remove')" @click="removeButton(i)">
          <iconify-icon icon="lucide:x" width="16"></iconify-icon>
        </button>
      </div>
      <button type="button" class="btn btn-ghost !py-1.5 text-sm" @click="addButton">
        <iconify-icon icon="lucide:plus" width="16"></iconify-icon>
        {{ t('pageEditor.fields.addButton') }}
      </button>
    </div>

    <div v-else-if="block.type === 'quote'" class="space-y-2">
      <textarea v-model="block.text" rows="3" :placeholder="t('pageEditor.fields.quoteText')"></textarea>
      <input v-model="block.cite" type="text" :placeholder="t('pageEditor.fields.quoteCite')" />
    </div>

    <textarea v-else-if="block.type === 'code'" v-model="block.code" rows="8" class="font-mono text-sm" spellcheck="false" :placeholder="t('pageEditor.fields.codePlaceholder')"></textarea>

    <div v-else-if="block.type === 'spacer'" class="flex items-center gap-2 text-sm">
      <span class="text-ink-300">{{ t('pageEditor.fields.spacerSize') }}</span>
      <div class="pe-seg">
        <button v-for="s in ['s', 'm', 'l', 'xl'] as const" :key="s" type="button" class="pe-seg__btn" :class="{ 'is-active': (block.size ?? 'm') === s }" @click="block.size = s">{{ t('pageEditor.space.' + s) }}</button>
      </div>
    </div>

    <div v-else-if="block.type === 'separator'" class="pbe-sep" aria-hidden="true"></div>
  </div>
</template>

<style scoped>
.pbe-heading {
  font-weight: 600;
}
.pbe-heading--1 {
  font-size: 22px !important;
}
.pbe-heading--2 {
  font-size: 19px !important;
}
.pbe-sub {
  padding: 10px;
  border-radius: 12px;
  border: 1px solid rgb(var(--ink-700-rgb));
}
.pbe-sep {
  height: 1px;
  background: rgb(var(--ink-300-rgb) / 0.4);
  margin: 8px 0;
}
</style>
