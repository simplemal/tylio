<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { Component, Editor } from 'grapesjs'
import CssField from './CssField.vue'
import { MOBILE_MEDIA, fluidRequest, hasClass, isContainer, isItem, isSection, isStack } from './setup'
import {
  axisIn,
  axisOf,
  canGroup,
  group,
  heightMode,
  mediaOf,
  mobileAxis,
  needsSize,
  readAlignment,
  readProp,
  readStyle,
  setAxis,
  setHeightMode,
  setMobileAxis,
  setWidthMode,
  ungroup,
  widthMode,
  writeAlignment,
  writeStyle,
  type Axis,
  type Place,
  type SizeMode,
} from './layout'

const props = defineProps<{ editor: Editor; comp: Component; count: number; version: number }>()
const emit = defineEmits<{ change: [] }>()
const { t } = useI18n()

const PLACES: Place[] = ['start', 'center', 'end']
const NO_PX = new Set(['--pz-grow', 'order', 'z-index'])

const info = computed(() => {
  void props.version
  const ed = props.editor
  const c = props.comp
  const media = mediaOf(ed)
  const el = c.getEl()
  const cs = el?.ownerDocument.defaultView?.getComputedStyle(el)
  const parent = c.parent()
  const container = isContainer(c)
  const axis = container ? (isSection(c) ? 'col' : axisIn(c, media)) : 'col'
  const parentAxis: Axis = parent && isStack(parent) ? axisIn(parent, media) : 'col'
  const val = (p: string) => readProp(ed, c, p, media)
  return {
    media,
    container,
    section: isSection(c),
    stack: isStack(c),
    item: isItem(c),
    empty: needsSize(c),
    image: hasClass(c, 'pz-image') || hasClass(c, 'pz-embed'),
    axis,
    baseAxis: isStack(c) ? axisOf(c) : 'col',
    mAxis: isStack(c) ? mobileAxis(c) : 'col',
    wrap: (cs?.flexWrap ?? 'wrap') !== 'nowrap',
    align: container ? readAlignment(c, axis) : null,
    parentAxis,
    w: widthMode(c),
    h: heightMode(c),
    self: val('align-self'),
    over: hasClass(c, 'pz-over'),
    order: String(readStyle(ed, c, MOBILE_MEDIA).order ?? ''),
    hideD: hasClass(c, 'pz-hide-d'),
    hideM: hasClass(c, 'pz-hide-m'),
    v: {
      gap: val('gap'),
      '--pz-width': val('--pz-width'),
      width: val('width'),
      height: val('height'),
      'max-width': val('max-width'),
      'min-height': val('min-height'),
      '--pz-min': val('--pz-min'),
      '--pz-grow': val('--pz-grow'),
      '--pz-inset': val('--pz-inset'),
    } as Record<string, string>,
    ph: {
      gap: cs?.rowGap === cs?.columnGap ? (cs?.rowGap ?? '') : `${cs?.rowGap ?? ''} ${cs?.columnGap ?? ''}`,
      '--pz-width': cs?.getPropertyValue('--pz-width').trim() || '1200px',
      width: cs ? `${Math.round(parseFloat(cs.width))}px` : '',
      height: cs ? `${Math.round(parseFloat(cs.height))}px` : '',
      'max-width': cs?.maxWidth ?? '',
      'min-height': cs?.minHeight === 'auto' ? '0px' : (cs?.minHeight ?? ''),
      '--pz-min': cs?.getPropertyValue('--pz-min').trim() || '0px',
      '--pz-grow': cs?.getPropertyValue('--pz-grow').trim() || '1',
      '--pz-inset': '0',
    } as Record<string, string>,
  }
})

const multi = computed(() => {
  void props.version
  return props.editor.getSelectedAll()
})
const groupable = computed(() => canGroup(multi.value))

function done() {
  emit('change')
}

function supports(prop: string, value: string): boolean {
  const w = (props.comp.getEl()?.ownerDocument.defaultView ?? window) as typeof window
  return w.CSS.supports(prop, value)
}

function normalize(prop: string, raw: string): string | null {
  const v = raw.trim().replace(/;+$/, '')
  if (v === '') return ''
  const value = /^-?\d*\.?\d+$/.test(v) && !NO_PX.has(prop) ? `${v}px` : v
  if (prop.startsWith('--')) return /[;{}]/.test(value) ? null : value
  return supports(prop, value) ? value : null
}

function set(prop: string, raw: string) {
  const v = normalize(prop, raw)
  if (v === null) {
    emit('change')
    return
  }
  writeStyle(props.editor, props.comp, { [prop]: v }, info.value.media)
  done()
}

function fluid(prop: string, label: string, measureAs = prop) {
  const ed = props.editor
  const c = props.comp
  const media = info.value.media
  ed.trigger(
    'pz:fluid',
    fluidRequest(ed, prop, label, readProp(ed, c, prop, media), (v) => {
      writeStyle(ed, c, { [prop]: v }, media)
      done()
    }, measureAs),
  )
}

function setDirection(axis: Axis) {
  setAxis(props.editor, props.comp, axis)
  done()
}

function setMobileDirection(axis: Axis) {
  setMobileAxis(props.editor, props.comp, axis)
  done()
}

function setWrap(on: boolean) {
  writeStyle(props.editor, props.comp, { 'flex-wrap': on ? (info.value.media ? 'wrap' : '') : 'nowrap' }, info.value.media)
  done()
}

function setAlign(h: Place, v: Place) {
  const a = info.value.align
  if (!a) return
  writeAlignment(props.editor, props.comp, { h, v, between: a.between && (info.value.axis === 'row' ? h === a.h : v === a.v) }, info.value.axis, info.value.media)
  done()
}

function setBetween(on: boolean) {
  const a = info.value.align
  if (!a) return
  writeAlignment(props.editor, props.comp, { ...a, between: on }, info.value.axis, info.value.media)
  done()
}

function setW(mode: SizeMode) {
  setWidthMode(props.editor, props.comp, mode)
  done()
}

function setH(mode: SizeMode) {
  setHeightMode(props.editor, props.comp, mode)
  done()
}

function setSelf(v: string) {
  writeStyle(props.editor, props.comp, { 'align-self': v }, info.value.media)
  done()
}

function setOver(on: boolean) {
  const c = props.comp
  if (on) c.addClass('pz-over')
  else c.removeClass('pz-over')
  done()
}

function setOrder(v: string) {
  writeStyle(props.editor, props.comp, { order: v }, MOBILE_MEDIA)
  done()
}

function setHide(cls: 'pz-hide-d' | 'pz-hide-m', on: boolean) {
  const c = props.comp
  if (on) {
    c.addClass(cls)
    c.removeClass(cls === 'pz-hide-d' ? 'pz-hide-m' : 'pz-hide-d')
  } else c.removeClass(cls)
  done()
}

function doGroup() {
  group(props.editor, multi.value)
  done()
}

function doUngroup() {
  ungroup(props.editor, props.comp)
  done()
}

const selfOptions = computed(() => {
  const row = info.value.parentAxis === 'row'
  return [
    { v: '', icon: 'lucide:sparkles', title: t('design.layout.auto') },
    { v: 'flex-start', icon: row ? 'lucide:align-start-horizontal' : 'lucide:align-start-vertical', title: row ? t('design.layout.top') : t('design.layout.left') },
    { v: 'center', icon: row ? 'lucide:align-center-horizontal' : 'lucide:align-center-vertical', title: t('design.layout.center') },
    { v: 'flex-end', icon: row ? 'lucide:align-end-horizontal' : 'lucide:align-end-vertical', title: row ? t('design.layout.bottom') : t('design.layout.right') },
  ]
})

const showSelf = computed(() => {
  const i = info.value
  if (!i.item || i.over) return false
  return i.parentAxis === 'row' ? i.h !== 'fill' : i.w !== 'fill'
})
</script>

<template>
  <div class="lp">
    <div v-if="count > 1" class="lp-group">
      <p class="lp-note">{{ t('design.layout.multi', { n: count }) }}</p>
      <button type="button" class="lp-act" :disabled="!groupable" :title="t('design.layout.groupHint')" @click="doGroup">
        <iconify-icon icon="lucide:group" width="16"></iconify-icon><span>{{ t('design.layout.group') }}</span><kbd>⌘G</kbd>
      </button>
      <p v-if="!groupable" class="lp-note">{{ t('design.layout.groupSameParent') }}</p>
    </div>

    <template v-else>
      <p v-if="info.media" class="lp-note lp-note--mobile">{{ t('design.layout.mobileModesHint') }}</p>
      <section v-if="info.container" class="lp-sec">
        <h3>{{ t('design.layout.arrange') }}</h3>
        <div v-if="info.stack" class="lp-row">
          <span class="lp-label">{{ t('design.layout.direction') }}</span>
          <div class="lp-seg">
            <button type="button" :class="{ 'is-on': info.baseAxis === 'row' }" :title="t('design.layout.rowHint')" @click="setDirection('row')">
              <iconify-icon icon="lucide:arrow-right" width="15"></iconify-icon>{{ t('design.layout.row') }}
            </button>
            <button type="button" :class="{ 'is-on': info.baseAxis === 'col' }" :title="t('design.layout.colHint')" @click="setDirection('col')">
              <iconify-icon icon="lucide:arrow-down" width="15"></iconify-icon>{{ t('design.layout.col') }}
            </button>
          </div>
        </div>
        <div v-if="info.stack" class="lp-row">
          <span class="lp-label">{{ t('design.layout.mobileDirection') }}</span>
          <div class="lp-seg">
            <button type="button" :class="{ 'is-on': info.mAxis === info.baseAxis }" @click="setMobileDirection(info.baseAxis)">{{ t('design.layout.same') }}</button>
            <button type="button" :class="{ 'is-on': info.mAxis !== info.baseAxis }" @click="setMobileDirection(info.baseAxis === 'row' ? 'col' : 'row')">
              {{ info.baseAxis === 'row' ? t('design.layout.col') : t('design.layout.row') }}
            </button>
          </div>
        </div>
        <label v-if="info.stack && info.axis === 'row'" class="lp-check">
          <input type="checkbox" :checked="info.wrap" @change="setWrap(($event.target as HTMLInputElement).checked)" />
          {{ t('design.layout.wrap') }}
        </label>
        <div v-if="info.align" class="lp-row lp-row--top">
          <span class="lp-label">{{ t('design.layout.align') }}</span>
          <div class="lp-align">
            <div class="lp-pad">
              <template v-for="v in PLACES" :key="v">
                <button
                  v-for="h in PLACES"
                  :key="h + v"
                  type="button"
                  :class="{ 'is-on': info.align.h === h && info.align.v === v, 'is-line': info.align.between && (info.axis === 'row' ? info.align.v === v : info.align.h === h) }"
                  :title="t(`design.layout.pos.${v}-${h}`)"
                  @click="setAlign(h, v)"
                >
                  <i></i>
                </button>
              </template>
            </div>
            <label class="lp-check lp-check--small">
              <input type="checkbox" :checked="info.align.between" @change="setBetween(($event.target as HTMLInputElement).checked)" />
              {{ info.axis === 'row' ? t('design.layout.betweenRow') : t('design.layout.betweenCol') }}
            </label>
          </div>
        </div>
        <div class="lp-grid">
          <CssField :label="t('design.layout.gap')" :value="info.v.gap" :placeholder="info.ph.gap" fluid @set="set('gap', $event)" @fluid="fluid('gap', t('design.layout.gap'), 'row-gap')" />
          <CssField v-if="info.section" :label="t('design.layout.contentWidth')" :value="info.v['--pz-width']" :placeholder="info.ph['--pz-width']" fluid @set="set('--pz-width', $event)" @fluid="fluid('--pz-width', t('design.layout.contentWidth'), 'width')" />
          <CssField v-if="info.section" :label="t('design.layout.minHeight')" :value="info.v['min-height']" :placeholder="info.ph['min-height']" fluid @set="set('min-height', $event)" @fluid="fluid('min-height', t('design.layout.minHeight'))" />
        </div>
        <p class="lp-note">{{ info.section ? t('design.layout.sectionHint') : t('design.layout.stackHint') }}</p>
        <button v-if="info.stack" type="button" class="lp-act" :title="t('design.layout.ungroupHint')" @click="doUngroup">
          <iconify-icon icon="lucide:ungroup" width="16"></iconify-icon><span>{{ t('design.layout.ungroup') }}</span><kbd>⇧⌘G</kbd>
        </button>
      </section>

      <section v-if="info.item" class="lp-sec">
        <h3>{{ t('design.layout.size') }}</h3>
        <div class="lp-row">
          <span class="lp-label">{{ t('design.layout.width') }}</span>
          <div class="lp-seg">
            <button v-if="!info.empty" type="button" :class="{ 'is-on': info.w === 'fit' }" :title="t('design.layout.fitHint')" @click="setW('fit')">{{ t('design.layout.fit') }}</button>
            <button type="button" :class="{ 'is-on': info.w === 'fill' }" :title="t('design.layout.fillHint')" @click="setW('fill')">{{ t('design.layout.fill') }}</button>
            <button type="button" :class="{ 'is-on': info.w === 'fixed' }" :title="t('design.layout.fixedHint')" @click="setW('fixed')">{{ t('design.layout.fixed') }}</button>
          </div>
        </div>
        <div class="lp-grid">
          <CssField v-if="info.w === 'fixed'" :label="t('design.layout.widthValue')" :value="info.v.width" :placeholder="info.ph.width" fluid @set="set('width', $event)" @fluid="fluid('width', t('design.layout.widthValue'))" />
          <CssField v-if="info.w === 'fill' && info.parentAxis === 'row' && !info.over" :label="t('design.layout.min')" :value="info.v['--pz-min']" :placeholder="info.ph['--pz-min']" fluid @set="set('--pz-min', $event)" @fluid="fluid('--pz-min', t('design.layout.min'), 'width')" />
          <CssField v-if="info.w === 'fill' && info.parentAxis === 'row' && !info.over" :label="t('design.layout.grow')" :value="info.v['--pz-grow']" :placeholder="info.ph['--pz-grow']" @set="set('--pz-grow', $event)" />
          <CssField :label="t('design.layout.maxWidth')" :value="info.v['max-width']" :placeholder="info.ph['max-width']" fluid @set="set('max-width', $event)" @fluid="fluid('max-width', t('design.layout.maxWidth'))" />
          <p v-if="info.w === 'fill' && info.parentAxis === 'row' && !info.over" class="lp-note">{{ t('design.layout.fillRowHint') }}</p>
        </div>
        <div class="lp-row">
          <span class="lp-label">{{ t('design.layout.height') }}</span>
          <div class="lp-seg">
            <button type="button" :class="{ 'is-on': info.h === 'fit' }" :title="info.image ? t('design.layout.ratioHint') : t('design.layout.fitHint')" @click="setH('fit')">
              {{ info.image ? t('design.layout.ratio') : t('design.layout.fit') }}
            </button>
            <button type="button" :class="{ 'is-on': info.h === 'fill' }" :title="t('design.layout.fillHeightHint')" @click="setH('fill')">{{ t('design.layout.fill') }}</button>
            <button type="button" :class="{ 'is-on': info.h === 'fixed' }" :title="t('design.layout.fixedHint')" @click="setH('fixed')">{{ t('design.layout.fixed') }}</button>
          </div>
        </div>
        <div class="lp-grid">
          <CssField v-if="info.h === 'fixed'" :label="t('design.layout.heightValue')" :value="info.v.height" :placeholder="info.ph.height" fluid @set="set('height', $event)" @fluid="fluid('height', t('design.layout.heightValue'))" />
          <CssField :label="t('design.layout.minHeight')" :value="info.v['min-height']" :placeholder="info.ph['min-height']" fluid @set="set('min-height', $event)" @fluid="fluid('min-height', t('design.layout.minHeight'))" />
        </div>
        <div v-if="showSelf" class="lp-row">
          <span class="lp-label">{{ t('design.layout.self') }}</span>
          <div class="lp-seg lp-seg--icons">
            <button v-for="o in selfOptions" :key="o.v" type="button" :class="{ 'is-on': info.self === o.v }" :title="o.title" @click="setSelf(o.v)">
              <iconify-icon :icon="o.icon" width="15"></iconify-icon>
            </button>
          </div>
        </div>
        <div class="lp-row">
          <span class="lp-label">{{ t('design.layout.position') }}</span>
          <div class="lp-seg">
            <button type="button" :class="{ 'is-on': !info.over }" :title="t('design.layout.flowHint')" @click="setOver(false)">{{ t('design.layout.flow') }}</button>
            <button type="button" :class="{ 'is-on': info.over }" :title="t('design.layout.overHint')" @click="setOver(true)">{{ t('design.layout.over') }}</button>
          </div>
        </div>
        <div v-if="info.over" class="lp-grid">
          <CssField :label="t('design.layout.inset')" :value="info.v['--pz-inset']" :placeholder="info.ph['--pz-inset']" @set="set('--pz-inset', $event)" />
          <p class="lp-note">{{ t('design.layout.insetHint') }}</p>
        </div>
      </section>

      <section v-if="info.item" class="lp-sec">
        <h3>{{ t('design.layout.mobile') }}</h3>
        <div class="lp-row">
          <span class="lp-label">{{ t('design.layout.order') }}</span>
          <div class="lp-seg">
            <button type="button" :class="{ 'is-on': !info.order }" @click="setOrder('')">{{ t('design.layout.orderNormal') }}</button>
            <button type="button" :class="{ 'is-on': info.order === '-1' }" @click="setOrder('-1')">{{ t('design.layout.orderFirst') }}</button>
            <button type="button" :class="{ 'is-on': info.order === '99' }" @click="setOrder('99')">{{ t('design.layout.orderLast') }}</button>
          </div>
        </div>
        <label class="lp-check">
          <input type="checkbox" :checked="info.hideD" @change="setHide('pz-hide-d', ($event.target as HTMLInputElement).checked)" />
          {{ t('design.layout.hideDesktop') }}
        </label>
        <label class="lp-check">
          <input type="checkbox" :checked="info.hideM" @change="setHide('pz-hide-m', ($event.target as HTMLInputElement).checked)" />
          {{ t('design.layout.hideMobile') }}
        </label>
        <p v-if="info.hideD || info.hideM" class="lp-note">{{ t('design.layout.hiddenHint') }}</p>
      </section>

      <section v-if="info.item" class="lp-sec lp-sec--tools">
        <button type="button" class="lp-act" :title="t('design.layout.wrapHint')" @click="doGroup">
          <iconify-icon icon="lucide:group" width="16"></iconify-icon><span>{{ t('design.layout.wrapInStack') }}</span><kbd>⌘G</kbd>
        </button>
      </section>
    </template>
  </div>
</template>

<style scoped>
.lp {
  display: flex;
  flex-direction: column;
}
.lp-sec {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding-bottom: 14px;
  margin-bottom: 14px;
  border-bottom: 1px solid rgb(255 255 255 / 0.06);
}
.lp-sec h3 {
  margin: 0;
  font-size: 12.5px;
  font-weight: 600;
}
.lp-row {
  display: grid;
  grid-template-columns: 92px minmax(0, 1fr);
  align-items: center;
  gap: 8px;
}
.lp-row--top {
  align-items: start;
}
.lp-label {
  font-size: 11.5px;
  color: rgb(var(--ink-300-rgb));
}
.lp-seg {
  display: flex;
  padding: 3px;
  border-radius: 9px;
  background: rgb(255 255 255 / 0.05);
  min-width: 0;
}
.lp-seg button {
  flex: 1;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-width: 0;
  height: 26px;
  padding: 0 6px;
  border-radius: 7px;
  font-size: 11.5px;
  color: rgb(var(--ink-300-rgb));
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.lp-seg button.is-on {
  background: rgb(255 255 255 / 0.13);
  color: #fff;
}
.lp-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  align-items: end;
  gap: 8px;
}
.lp-grid > .lp-note {
  grid-column: 1 / -1;
}
.lp-check {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
}
.lp-check--small {
  font-size: 11px;
  color: rgb(var(--ink-300-rgb));
  align-items: flex-start;
}
.lp-check--small input {
  margin-top: 1px;
}
.lp-align {
  display: flex;
  gap: 10px;
  align-items: flex-start;
}
.lp-pad {
  display: grid;
  grid-template-columns: repeat(3, 22px);
  grid-template-rows: repeat(3, 22px);
  gap: 2px;
  padding: 4px;
  border-radius: 9px;
  background: rgb(255 255 255 / 0.05);
  flex-shrink: 0;
}
.lp-pad button {
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 5px;
}
.lp-pad button:hover {
  background: rgb(255 255 255 / 0.08);
}
.lp-pad i {
  width: 4px;
  height: 4px;
  border-radius: 2px;
  background: rgb(255 255 255 / 0.3);
}
.lp-pad button.is-line i {
  background: rgb(147 197 253 / 0.7);
}
.lp-pad button.is-on i {
  width: 10px;
  height: 10px;
  border-radius: 3px;
  background: #3b82f6;
}
.lp-note--mobile {
  margin-bottom: 12px !important;
  padding: 8px 10px;
  border-radius: 8px;
  background: rgb(245 158 11 / 0.1);
  color: #fcd34d;
}
.lp-note {
  margin: 0;
  font-size: 11.5px;
  line-height: 1.45;
  color: rgb(var(--ink-300-rgb));
}
.lp-act {
  display: flex;
  align-items: center;
  gap: 8px;
  width: 100%;
  padding: 8px 10px;
  border-radius: 10px;
  border: 1px solid rgb(255 255 255 / 0.08);
  background: rgb(255 255 255 / 0.03);
  font-size: 12.5px;
  color: rgb(var(--ink-100-rgb, 230 230 230));
}
.lp-act:hover:not(:disabled) {
  background: rgb(255 255 255 / 0.07);
  border-color: rgb(255 255 255 / 0.18);
}
.lp-act:disabled {
  opacity: 0.45;
}
.lp-act kbd {
  margin-left: auto;
  font: inherit;
  font-size: 11px;
  color: rgb(var(--ink-300-rgb));
}
.lp-group {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding-bottom: 14px;
  margin-bottom: 14px;
  border-bottom: 1px solid rgb(255 255 255 / 0.06);
}
.lp-sec--tools {
  border-bottom: 0;
  padding-bottom: 0;
}
</style>
