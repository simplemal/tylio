<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { shortClamp, splitClamp } from './fluid'

const props = defineProps<{ label: string; value: string; placeholder?: string; fluid?: boolean }>()
const emit = defineEmits<{ set: [value: string]; fluid: [] }>()
const { t } = useI18n()
const parts = computed(() => splitClamp(props.value))
</script>

<template>
  <label class="dz-css" :class="{ 'is-fluid': parts }">
    <span class="dz-css__label">{{ label }}</span>
    <span class="dz-css__row">
      <input
        type="text"
        :value="value"
        :placeholder="placeholder"
        spellcheck="false"
        autocomplete="off"
        @change="emit('set', ($event.target as HTMLInputElement).value)"
        @keydown.enter.prevent="($event.target as HTMLInputElement).blur()"
      />
      <button v-if="fluid" type="button" class="dz-css__fluid" :title="t('design.fluid.button')" @click.prevent="emit('fluid')">
        <iconify-icon icon="lucide:move-horizontal" width="12"></iconify-icon>
        <span v-if="parts">{{ shortClamp(parts) }}</span>
      </button>
    </span>
  </label>
</template>

<style scoped>
.dz-css {
  display: flex;
  flex-direction: column;
  gap: 5px;
  font-size: 11.5px;
  min-width: 0;
}
.dz-css__label {
  color: rgb(var(--ink-300-rgb));
}
.dz-css__row {
  display: flex;
  align-items: center;
  gap: 4px;
  border-radius: 8px;
  background: rgb(255 255 255 / 0.05);
  min-width: 0;
}
.dz-css input {
  flex: 1;
  min-width: 0;
  background: transparent;
  border: 0;
  padding: 7px 8px;
  color: #fff;
  font-size: 12px;
}
.dz-css input::placeholder {
  color: rgb(255 255 255 / 0.35);
}
.dz-css.is-fluid input {
  color: #93c5fd;
  font-size: 11px;
}
.dz-css__fluid {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  flex-shrink: 0;
  margin-right: 4px;
  padding: 3px 5px;
  border-radius: 6px;
  font-size: 10.5px;
  line-height: 1;
  color: rgb(var(--ink-300-rgb));
}
.dz-css__fluid:hover {
  background: rgb(255 255 255 / 0.08);
}
.dz-css.is-fluid .dz-css__fluid {
  color: #93c5fd;
  background: rgb(59 130 246 / 0.16);
}
</style>
