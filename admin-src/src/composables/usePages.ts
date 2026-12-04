import { ref } from 'vue'
import { api } from '../api'
import type { Block, PageData } from '../types'

export type PageBlockRow = Extract<Block, { type: 'page' }>

export const RESERVED_SLUGS = ['admin', 'api', 'app', 'assets', 'data', 'favicons', 'go', 'install', 'login', 'logout', 'preview', 'privacy', 'public', 'signup', 'submit', 'terms', 'themes', 'track-click', 'uploads', 'vendor']

const pages = ref<PageBlockRow[]>([])
const linkedBy = ref<Record<number, string>>({})
const loaded = ref(false)

export function slugify(text: string): string {
  return text
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 60)
    .replace(/-+$/g, '')
}

export function slugError(slug: string, ownId: number | null = null): '' | 'empty' | 'format' | 'reserved' | 'taken' {
  if (slug === '') return 'empty'
  if (slug.length > 60 || !/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug)) return 'format'
  if (RESERVED_SLUGS.includes(slug)) return 'reserved'
  if (pages.value.some((p) => p.id !== ownId && (p.data as PageData).slug === slug)) return 'taken'
  return ''
}

export function usePages() {
  async function load(): Promise<void> {
    const { blocks } = await api.listBlocks()
    pages.value = blocks.filter((b): b is PageBlockRow => b.type === 'page')
    const map: Record<number, string> = {}
    for (const b of blocks) {
      if (b.type !== 'apps' || !b.enabled) continue
      for (const item of b.data.items ?? []) {
        const id = Number(item.page_id ?? 0)
        if (id > 0 && !(id in map)) map[id] = item.name || '—'
      }
    }
    linkedBy.value = map
    loaded.value = true
  }
  return { pages, linkedBy, loaded, load }
}
