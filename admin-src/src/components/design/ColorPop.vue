<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { PRESET_COLORS, isColor, loadColors, removeColor, sameColor, saveColor, savedColors } from './colors'

const props = defineProps<{
  anchor: DOMRect
  value: string
  accent: string
  accentValue: string
  accentLabel: string
  clearable?: boolean
}>()
const emit = defineEmits<{ pick: [value: string]; close: [] }>()
const { t } = useI18n()

const root = ref<HTMLElement | null>(null)
const pos = ref({ left: -9999, top: -9999 })
const current = computed(() => props.value.trim())
const draft = ref(current.value && !sameColor(current.value, props.accentValue) ? current.value : '')
const valid = computed(() => draft.value.trim() !== '' && isColor(draft.value))
const isAccent = computed(() => sameColor(current.value, props.accentValue))

function place() {
  const el = root.value
  if (!el) return
  const w = el.offsetWidth
  const h = el.offsetHeight
  const a = props.anchor
  const left = Math.min(Math.max(8, a.left), window.innerWidth - w - 8)
  let top = a.bottom + 6
  if (top + h > window.innerHeight - 8) top = Math.max(8, a.top - h - 6)
  pos.value = { left, top }
}

function pick(value: string) {
  emit('pick', value)
}

function apply() {
  if (valid.value) pick(draft.value.trim())
}

async function keep() {
  if (!valid.value) return
  const c = draft.value.trim()
  await saveColor(c)
  pick(c)
}

const onDown = (e: PointerEvent) => {
  if (root.value && !root.value.contains(e.target as Node)) emit('close')
}
const onKey = (e: KeyboardEvent) => {
  if (e.key === 'Escape') {
    e.stopPropagation()
    emit('close')
  }
}
const onResize = () => emit('close')

onMounted(async () => {
  document.addEventListener('pointerdown', onDown, true)
  document.addEventListener('keydown', onKey, true)
  window.addEventListener('resize', onResize)
  await nextTick()
  place()
  await loadColors()
  await nextTick()
  place()
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', onDown, true)
  document.removeEventListener('keydown', onKey, true)
  window.removeEventListener('resize', onResize)
})
</script>

<template>
  <Teleport to="body">
    <div ref="root" class="cpop" role="dialog" :aria-label="t('design.color.title')" :style="{ left: `${pos.left}px`, top: `${pos.top}px` }">
      <button type="button" class="cpop__theme" :class="{ 'is-on': isAccent }" @click="pick(accentValue)">
        <span class="cpop__sw" :style="{ background: accent }"></span>
        <span>{{ accentLabel }}</span>
        <iconify-icon v-if="isAccent" icon="lucide:check" width="14"></iconify-icon>
      </button>

      <p class="cpop__label">{{ t('design.color.presets') }}</p>
      <div class="cpop__grid">
        <button
          v-for="c in PRESET_COLORS"
          :key="c"
          type="button"
          class="cpop__sw"
          :class="{ 'is-on': sameColor(c, current), 'is-clear': c === 'transparent' }"
          :style="c === 'transparent' ? undefined : { background: c }"
          :title="c === 'transparent' ? t('design.color.transparent') : c"
          @click="pick(c)"
        ></button>
      </div>

      <template v-if="savedColors.length">
        <p class="cpop__label">{{ t('design.color.saved') }}</p>
        <div class="cpop__grid">
          <span v-for="c in savedColors" :key="c" class="cpop__saved">
            <button type="button" class="cpop__sw" :class="{ 'is-on': sameColor(c, current), 'is-clear': true }" :title="c" @click="pick(c)">
              <span :style="{ background: c }"></span>
            </button>
            <button type="button" class="cpop__del" :title="t('design.color.remove')" @click="removeColor(c)">
              <iconify-icon icon="lucide:x" width="10"></iconify-icon>
            </button>
          </span>
        </div>
      </template>

      <p class="cpop__label">{{ t('design.color.custom') }}</p>
      <div class="cpop__row">
        <span class="cpop__sw is-clear"><span :style="{ background: valid ? draft : 'transparent' }"></span></span>
        <input
          v-model="draft"
          type="text"
          spellcheck="false"
          placeholder="#3b82f6 · rgba(0, 0, 0, .5)"
          :class="{ 'is-bad': draft.trim() !== '' && !valid }"
          @keydown.enter.prevent="apply"
        />
      </div>
      <div class="cpop__actions">
        <button v-if="clearable" type="button" class="cpop__btn" :class="{ 'is-on': !current }" @click="pick('')">{{ t('design.color.auto') }}</button>
        <span class="cpop__gap"></span>
        <button type="button" class="cpop__btn" :disabled="!valid" @click="keep">{{ t('design.color.save') }}</button>
        <button type="button" class="cpop__btn cpop__btn--main" :disabled="!valid" @click="apply">{{ t('design.color.apply') }}</button>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.cpop {
  position: fixed;
  z-index: 80;
  width: 256px;
  padding: 12px;
  border-radius: 14px;
  background: #1b1b1f;
  border: 1px solid rgb(255 255 255 / 0.1);
  box-shadow: 0 18px 48px rgb(0 0 0 / 0.5);
  color: rgb(255 255 255 / 0.9);
  font-size: 12px;
}
.cpop__theme {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 6px 8px;
  border-radius: 9px;
  background: rgb(255 255 255 / 0.05);
  text-align: left;
}
.cpop__theme span:nth-child(2) {
  flex: 1;
}
.cpop__theme:hover,
.cpop__theme.is-on {
  background: rgb(255 255 255 / 0.1);
}
.cpop__label {
  margin: 12px 0 6px;
  color: rgb(255 255 255 / 0.5);
  font-size: 11px;
}
.cpop__grid {
  display: grid;
  grid-template-columns: repeat(8, 1fr);
  gap: 6px;
}
.cpop__sw {
  position: relative;
  display: block;
  width: 100%;
  aspect-ratio: 1;
  border-radius: 6px;
  box-shadow: inset 0 0 0 1px rgb(255 255 255 / 0.14);
  overflow: hidden;
}
.cpop__theme .cpop__sw {
  width: 22px;
  flex: none;
}
.cpop__sw.is-clear {
  background: conic-gradient(#555 25%, #2a2a2e 0 50%, #555 0 75%, #2a2a2e 0) 0 0 / 8px 8px;
}
.cpop__sw > span {
  position: absolute;
  inset: 0;
}
.cpop__sw.is-on {
  outline: 2px solid #fff;
  outline-offset: 1px;
}
.cpop__saved {
  position: relative;
}
.cpop__del {
  position: absolute;
  top: -5px;
  right: -5px;
  display: none;
  place-items: center;
  width: 15px;
  height: 15px;
  border-radius: 50%;
  background: #3f3f46;
  color: #fff;
}
.cpop__saved:hover .cpop__del {
  display: grid;
}
.cpop__row {
  display: flex;
  align-items: center;
  gap: 8px;
}
.cpop__row .cpop__sw {
  width: 30px;
  flex: none;
}
.cpop__row input {
  flex: 1;
  min-width: 0;
  height: 30px;
  padding: 0 8px;
  border-radius: 8px;
  font-size: 12px;
  font-family: ui-monospace, monospace;
}
.cpop__row input.is-bad {
  border-color: rgb(248 113 113 / 0.7);
}
.cpop__actions {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-top: 10px;
}
.cpop__gap {
  flex: 1;
}
.cpop__btn {
  height: 28px;
  padding: 0 10px;
  border-radius: 8px;
  background: rgb(255 255 255 / 0.07);
  font-size: 12px;
}
.cpop__btn:hover:not(:disabled),
.cpop__btn.is-on {
  background: rgb(255 255 255 / 0.14);
}
.cpop__btn:disabled {
  opacity: 0.4;
  cursor: default;
}
.cpop__btn--main {
  background: rgb(var(--accent-rgb, 98 170 249));
  color: #0b0b0d;
  font-weight: 600;
}
.cpop__btn--main:hover:not(:disabled) {
  background: rgb(var(--accent-rgb, 98 170 249) / 0.85);
}
</style>
