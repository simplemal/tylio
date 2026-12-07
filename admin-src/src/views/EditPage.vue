<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { api } from '../api'
import type { PageBlock, PageData } from '../types'
import { useConfirm } from '../composables/useConfirm'
import { useAuth } from '../stores/auth'
import { slugError, slugify, usePages, type PageBlockRow } from '../composables/usePages'
import MediaPicker from '../components/MediaPicker.vue'
import PageBlockList from '../components/page/PageBlockList.vue'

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
const isVisual = computed(() => content.value.some((b) => b.type === 'visual'))
const isDirty = computed(() => !!page.value && JSON.stringify(page.value) !== savedSnapshot.value)
const slugProblem = computed(() => (page.value ? slugError(data.value.slug ?? '', page.value.id) : ''))
const linkedName = computed(() => (page.value ? linkedBy.value[page.value.id] : undefined))
const savedSlug = computed(() => (savedSnapshot.value ? ((JSON.parse(savedSnapshot.value) as PageBlockRow).data as PageData).slug ?? '' : ''))
const draftJson = computed(() => (page.value ? JSON.stringify({ data: page.value.data, style: page.value.style ?? {} }) : ''))
const host = window.location.host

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
        <button class="btn btn-ghost" @click="router.push(`/pages/${page.id}/design`)">
          <iconify-icon icon="lucide:layout-template" width="18"></iconify-icon>{{ t('design.open') }}
        </button>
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
            <div class="field !mb-0 mt-4">
              <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" :checked="!!data.indexable || !!linkedName" :disabled="!!linkedName" @change="(page!.data as PageData).indexable = ($event.target as HTMLInputElement).checked" />
                {{ t('pageEditor.indexable') }}
              </label>
              <p class="text-xs text-ink-300 mt-1">{{ linkedName ? t('pageEditor.indexableLinked') : t('pageEditor.indexableHelp') }}</p>
            </div>
          </div>
        </section>

        <section v-if="isVisual" class="tile flex flex-wrap items-center gap-3">
          <iconify-icon icon="lucide:layout-template" width="22"></iconify-icon>
          <p class="text-sm text-ink-200 flex-1">{{ t('design.visualNotice') }}</p>
          <button class="btn btn-primary" @click="router.push(`/pages/${page.id}/design`)">{{ t('design.open') }}</button>
        </section>
        <PageBlockList v-else v-model="content" />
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
