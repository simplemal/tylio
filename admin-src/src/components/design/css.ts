export interface ParsedRule {
  selectors: string
  style: Record<string, string>
  atRule?: string
  params?: string
}

function scan(s: string, from: number, stops: string): number {
  let quote = ''
  let depth = 0
  for (let i = from; i < s.length; i++) {
    const c = s[i]
    if (quote) {
      if (c === '\\') i++
      else if (c === quote) quote = ''
    } else if (c === '"' || c === "'") quote = c
    else if (c === '(') depth++
    else if (c === ')') depth = Math.max(0, depth - 1)
    else if (depth === 0 && stops.includes(c)) return i
  }
  return s.length
}

function matching(s: string, open: number): number {
  let quote = ''
  let depth = 0
  for (let i = open; i < s.length; i++) {
    const c = s[i]
    if (quote) {
      if (c === '\\') i++
      else if (c === quote) quote = ''
    } else if (c === '"' || c === "'") quote = c
    else if (c === '{') depth++
    else if (c === '}' && --depth === 0) return i
  }
  return s.length
}

export function parseDeclarations(body: string): Record<string, string> {
  const style: Record<string, string> = {}
  let i = 0
  while (i < body.length) {
    const end = scan(body, i, ';')
    const decl = body.slice(i, end)
    i = end + 1
    const colon = decl.indexOf(':')
    if (colon < 0) continue
    const raw = decl.slice(0, colon).trim()
    const prop = raw.startsWith('--') ? raw : raw.toLowerCase()
    const value = decl.slice(colon + 1).trim()
    if (prop && value) style[prop] = value
  }
  return style
}

function parseBlock(css: string, atRule?: string, params?: string): ParsedRule[] {
  const out: ParsedRule[] = []
  let i = 0
  while (i < css.length) {
    const stop = scan(css, i, '{;}')
    const prelude = css.slice(i, stop).trim()
    if (stop >= css.length) break
    if (css[stop] !== '{') {
      i = stop + 1
      continue
    }
    const end = matching(css, stop)
    const inner = css.slice(stop + 1, end)
    i = end + 1
    if (!prelude) continue
    const at = prelude.match(/^@([\w-]+)\s*([\s\S]*)$/)
    if (at) {
      const name = at[1].toLowerCase()
      if (['media', 'supports', 'container', 'keyframes'].includes(name)) out.push(...parseBlock(inner, name, at[2].trim()))
      continue
    }
    out.push({ selectors: prelude.replace(/\s+/g, ' '), style: parseDeclarations(inner), ...(atRule ? { atRule, params } : {}) })
  }
  return out
}

export function parseCss(css: string): ParsedRule[] {
  return parseBlock(css.replace(/\/\*[\s\S]*?\*\//g, ''))
}
