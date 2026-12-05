<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { EditorContent, useEditor, type JSONContent } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'
import type { RichDoc } from '../../types'

const { t } = useI18n()
const props = defineProps<{ modelValue?: RichDoc; placeholder?: string; compact?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [RichDoc] }>()

const empty: RichDoc = { type: 'doc', content: [{ type: 'paragraph' }] }

const editor = useEditor({
  content: (props.modelValue ?? empty) as JSONContent,
  extensions: [
    StarterKit.configure({
      heading: { levels: [2, 3, 4] },
      link: { openOnClick: false, autolink: true, HTMLAttributes: { rel: null, target: null } },
    }),
  ],
  editorProps: { attributes: { class: 'rt-content' } },
  onUpdate: ({ editor: e }) => emit('update:modelValue', e.getJSON() as RichDoc),
})

watch(
  () => props.modelValue,
  (v) => {
    const e = editor.value
    if (!e || !v) return
    if (JSON.stringify(e.getJSON()) !== JSON.stringify(v)) e.commands.setContent(v as JSONContent, { emitUpdate: false })
  },
)

onBeforeUnmount(() => editor.value?.destroy())

function setLink() {
  const e = editor.value
  if (!e) return
  const current = (e.getAttributes('link').href as string | undefined) ?? ''
  const href = window.prompt(t('pageEditor.rich.linkPrompt'), current)
  if (href === null) return
  if (href.trim() === '') e.chain().focus().extendMarkRange('link').unsetLink().run()
  else e.chain().focus().extendMarkRange('link').setLink({ href: href.trim() }).run()
}

type Action = { icon: string; label: string; run: () => void; active?: () => boolean }
const actions: (Action | '|')[] = [
  { icon: 'lucide:bold', label: 'rich.bold', run: () => editor.value?.chain().focus().toggleBold().run(), active: () => !!editor.value?.isActive('bold') },
  { icon: 'lucide:italic', label: 'rich.italic', run: () => editor.value?.chain().focus().toggleItalic().run(), active: () => !!editor.value?.isActive('italic') },
  { icon: 'lucide:underline', label: 'rich.underline', run: () => editor.value?.chain().focus().toggleUnderline().run(), active: () => !!editor.value?.isActive('underline') },
  { icon: 'lucide:strikethrough', label: 'rich.strike', run: () => editor.value?.chain().focus().toggleStrike().run(), active: () => !!editor.value?.isActive('strike') },
  { icon: 'lucide:code', label: 'rich.code', run: () => editor.value?.chain().focus().toggleCode().run(), active: () => !!editor.value?.isActive('code') },
  { icon: 'lucide:link', label: 'rich.link', run: setLink, active: () => !!editor.value?.isActive('link') },
  '|',
  { icon: 'lucide:heading-2', label: 'rich.h2', run: () => editor.value?.chain().focus().toggleHeading({ level: 2 }).run(), active: () => !!editor.value?.isActive('heading', { level: 2 }) },
  { icon: 'lucide:heading-3', label: 'rich.h3', run: () => editor.value?.chain().focus().toggleHeading({ level: 3 }).run(), active: () => !!editor.value?.isActive('heading', { level: 3 }) },
  { icon: 'lucide:list', label: 'rich.bullet', run: () => editor.value?.chain().focus().toggleBulletList().run(), active: () => !!editor.value?.isActive('bulletList') },
  { icon: 'lucide:list-ordered', label: 'rich.ordered', run: () => editor.value?.chain().focus().toggleOrderedList().run(), active: () => !!editor.value?.isActive('orderedList') },
  { icon: 'lucide:text-quote', label: 'rich.quote', run: () => editor.value?.chain().focus().toggleBlockquote().run(), active: () => !!editor.value?.isActive('blockquote') },
  '|',
  { icon: 'lucide:undo-2', label: 'rich.undo', run: () => editor.value?.chain().focus().undo().run() },
  { icon: 'lucide:redo-2', label: 'rich.redo', run: () => editor.value?.chain().focus().redo().run() },
]
</script>

<template>
  <div class="rt" :class="{ 'rt--compact': compact }">
    <div class="rt-bar" role="toolbar">
      <template v-for="(a, i) in actions" :key="i">
        <span v-if="a === '|'" class="rt-sep"></span>
        <button
          v-else
          type="button"
          class="rt-btn"
          :class="{ 'is-active': a.active?.() }"
          :title="t('pageEditor.' + a.label)"
          :aria-label="t('pageEditor.' + a.label)"
          @mousedown.prevent
          @click="a.run()"
        >
          <iconify-icon :icon="a.icon" width="15"></iconify-icon>
        </button>
      </template>
    </div>
    <EditorContent :editor="editor" />
  </div>
</template>

<style scoped>
.rt {
  border: 1px solid rgb(var(--ink-700-rgb));
  border-radius: 12px;
  background: rgb(var(--ink-800-rgb));
}
.rt-bar {
  display: flex;
  flex-wrap: wrap;
  gap: 2px;
  padding: 4px;
  border-bottom: 1px solid rgb(var(--ink-700-rgb));
}
.rt--compact .rt-bar {
  gap: 0;
}
.rt-btn {
  width: 30px;
  height: 30px;
  display: grid;
  place-items: center;
  border-radius: 7px;
  color: rgb(var(--ink-300-rgb));
}
.rt-btn:hover {
  color: rgb(var(--ink-100-rgb));
  background: rgb(var(--ink-700-rgb));
}
.rt-btn.is-active {
  color: rgb(var(--ink-900-rgb));
  background: rgb(var(--ink-100-rgb));
}
.rt-sep {
  width: 1px;
  margin: 5px 4px;
  background: rgb(var(--ink-700-rgb));
}
:deep(.rt-content) {
  min-height: 200px;
  max-height: 70vh;
  overflow-y: auto;
  resize: vertical;
  padding: 12px 14px;
  outline: none;
  font-size: 15px;
  line-height: 1.6;
}
.rt--compact :deep(.rt-content) {
  min-height: 140px;
}
:deep(.rt-content p) {
  margin: 0 0 0.6em;
}
:deep(.rt-content > :last-child) {
  margin-bottom: 0;
}
:deep(.rt-content h2) {
  font-size: 1.4em;
  font-weight: 600;
  margin: 0.4em 0;
}
:deep(.rt-content h3) {
  font-size: 1.2em;
  font-weight: 600;
  margin: 0.4em 0;
}
:deep(.rt-content h4) {
  font-weight: 600;
  margin: 0.4em 0;
}
:deep(.rt-content ul) {
  list-style: disc;
  padding-left: 1.4em;
  margin: 0 0 0.6em;
}
:deep(.rt-content ol) {
  list-style: decimal;
  padding-left: 1.4em;
  margin: 0 0 0.6em;
}
:deep(.rt-content blockquote) {
  border-left: 3px solid rgb(var(--ink-300-rgb));
  padding-left: 0.8em;
  color: rgb(var(--ink-300-rgb));
}
:deep(.rt-content a) {
  text-decoration: underline;
  color: rgb(var(--backend-accent-rgb));
}
:deep(.rt-content code) {
  font-family: ui-monospace, Menlo, monospace;
  font-size: 0.9em;
  background: rgb(var(--ink-700-rgb));
  padding: 0.1em 0.3em;
  border-radius: 4px;
}
</style>
