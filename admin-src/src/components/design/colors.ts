import { ref } from 'vue'
import { api } from '../../api'

const SETTING_KEY = 'design.colors'
const MAX_SAVED = 16
const FORMAT = /^(#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(?:rgba?|hsla?)\([^()]*\)|[a-z]+)$/i

export const PRESET_COLORS = [
  '#ffffff', '#f4f4f5', '#d4d4d8', '#a1a1aa', '#71717a', '#3f3f46', '#18181b', '#000000',
  '#ef4444', '#f97316', '#f59e0b', '#eab308', '#84cc16', '#22c55e', '#10b981', '#14b8a6',
  '#06b6d4', '#0ea5e9', '#3b82f6', '#6366f1', '#8b5cf6', '#a855f7', '#ec4899', 'transparent',
]

export const savedColors = ref<string[]>([])
let loading: Promise<void> | null = null

export function isColor(value: string): boolean {
  const v = value.trim()
  return FORMAT.test(v) && (typeof CSS === 'undefined' || CSS.supports('color', v))
}

export function sameColor(a: string, b: string): boolean {
  return a.replace(/\s+/g, '').toLowerCase() === b.replace(/\s+/g, '').toLowerCase()
}

export function loadColors(): Promise<void> {
  loading ??= api
    .getSettings()
    .then(({ settings }) => {
      const raw = settings[SETTING_KEY]
      let list: unknown = []
      try {
        list = typeof raw === 'string' ? JSON.parse(raw) : []
      } catch {
        list = []
      }
      savedColors.value = Array.isArray(list) ? list.filter((c): c is string => typeof c === 'string' && isColor(c)).slice(0, MAX_SAVED) : []
    })
    .catch(() => {
      loading = null
    })
  return loading
}

async function store(list: string[]) {
  savedColors.value = list
  await api.updateSettings({ [SETTING_KEY]: JSON.stringify(list) })
}

export function saveColor(color: string) {
  const c = color.trim()
  if (!isColor(c)) return Promise.resolve()
  return store([c, ...savedColors.value.filter((x) => !sameColor(x, c))].slice(0, MAX_SAVED))
}

export function removeColor(color: string) {
  return store(savedColors.value.filter((x) => !sameColor(x, color)))
}
