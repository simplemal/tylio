<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { api } from '../api'
import type { PageBlock, PageData } from '../types'
import { useConfirm } from '../composables/useConfirm'
import { slugError, slugify, usePages, type PageBlockRow } from '../composables/usePages'

const { t } = useI18n()
const { confirm } = useConfirm()
const router = useRouter()
const { pages, linkedBy, loaded, load } = usePages()

const creating = ref(false)
const newTitle = ref('')
const titleInput = ref<HTMLInputElement | null>(null)
const busy = ref(false)

const sorted = computed(() =>
  [...pages.value].sort((a, b) => String(b.updated_at ?? '').localeCompare(String(a.updated_at ?? ''))),
)

onMounted(load)

async function startCreate() {
  creating.value = true
  await nextTick()
  titleInput.value?.focus()
}

function uniqueSlug(base: string): string {
  let slug = base || 'pagina'
  let n = 2
  while (slugError(slug) === 'taken' || slugError(slug) === 'reserved') slug = `${base}-${n++}`
  return slug
}

async function create() {
  const title = newTitle.value.trim()
  if (!title || busy.value) return
  busy.value = true
  try {
    const content: PageBlock[] = [
      { id: Math.random().toString(16).slice(2, 14), type: 'heading', level: 1, text: title },
      { id: Math.random().toString(16).slice(2, 14), type: 'text', doc: { type: 'doc', content: [{ type: 'paragraph' }] } },
    ]
    const data: PageData = { title, slug: uniqueSlug(slugify(title)), description: '', image: '', content }
    const { block } = await api.createBlock('page', data as Record<string, unknown>)
    await load()
    router.push(`/pages/${block.id}`)
  } finally {
    busy.value = false
  }
}

async function remove(p: PageBlockRow) {
  const name = linkedBy.value[p.id]
  const message = name ? t('pages.deleteLinkedConfirm', { name }) : t('pages.deleteConfirm')
  if (!(await confirm({ message, confirmLabel: t('common.delete'), destructive: true }))) return
  await api.deleteBlock(p.id)
  await load()
}

const slugOf = (p: PageBlockRow) => (p.data as PageData).slug ?? ''
</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
      <p class="eyebrow">{{ t('pages.eyebrow') }}</p>
      <h1 class="heading">{{ t('pages.title') }}</h1>
    </div>
    <button v-if="!creating" class="btn btn-primary" @click="startCreate">
      <iconify-icon icon="lucide:plus" width="18"></iconify-icon>{{ t('pages.new') }}
    </button>
  </div>

  <form v-if="creating" class="tile mb-6 flex flex-wrap items-end gap-3" @submit.prevent="create">
    <div class="flex-1 min-w-[240px]">
      <label class="block text-sm mb-1.5">{{ t('pages.newTitle') }}</label>
      <input ref="titleInput" v-model="newTitle" type="text" :placeholder="t('pages.newTitlePlaceholder')" />
    </div>
    <button type="button" class="btn btn-ghost" @click="creating = false">{{ t('common.cancel') }}</button>
    <button type="submit" class="btn btn-primary" :disabled="!newTitle.trim() || busy">
      <iconify-icon icon="lucide:arrow-right" width="18"></iconify-icon>{{ t('pages.create') }}
    </button>
  </form>

  <p class="text-sm text-ink-300 mb-4 max-w-3xl">{{ t('pages.intro') }}</p>

  <div v-if="!loaded" class="text-ink-300">{{ t('pageEditor.loading') }}</div>
  <div v-else-if="!sorted.length" class="tile text-center py-10 text-ink-300">
    <iconify-icon icon="lucide:file-text" width="36" class="mx-auto mb-2"></iconify-icon>
    <p>{{ t('pages.empty') }}</p>
  </div>
  <div v-else class="space-y-2">
    <article v-for="p in sorted" :key="p.id" class="tile tile-clickable !p-4 flex flex-wrap items-center gap-3" @click="router.push(`/pages/${p.id}`)">
      <iconify-icon icon="lucide:file-text" width="22" class="text-ink-300"></iconify-icon>
      <div class="min-w-0 flex-1">
        <h2 class="font-medium truncate">{{ (p.data as PageData).title || t('pages.untitled') }}</h2>
        <p class="text-xs text-ink-300 truncate">/{{ slugOf(p) || '—' }}</p>
      </div>
      <span v-if="linkedBy[p.id]" class="pl-status pl-status--on">
        <iconify-icon icon="lucide:link" width="12"></iconify-icon>{{ t('pages.linkedTo', { name: linkedBy[p.id] }) }}
      </span>
      <span v-else class="pl-status">
        <iconify-icon icon="lucide:eye-off" width="12"></iconify-icon>{{ t('pages.hidden') }}
      </span>
      <a
        v-if="slugOf(p) && !slugError(slugOf(p), p.id)"
        class="btn-icon"
        :href="`/${slugOf(p)}`"
        target="_blank"
        rel="noopener"
        :title="t('pageEditor.open')"
        @click.stop
      >
        <iconify-icon icon="lucide:external-link" width="16"></iconify-icon>
      </a>
      <button class="btn-icon hover:!text-red-300" :title="t('pages.delete')" @click.stop="remove(p)">
        <iconify-icon icon="lucide:trash-2" width="16"></iconify-icon>
      </button>
    </article>
  </div>
</template>

<style scoped>
.pl-status {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  font-size: 12px;
  padding: 4px 10px;
  border-radius: 999px;
  border: 1px solid rgb(var(--ink-100-rgb) / 0.2);
  color: rgb(var(--ink-300-rgb));
}
.pl-status--on {
  color: rgb(74 222 128);
  border-color: rgb(74 222 128 / 0.4);
  background: rgb(74 222 128 / 0.08);
}
</style>
