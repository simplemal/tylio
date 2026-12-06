export type ClampParts = [string, string, string]

function splitArgs(s: string): string[] {
  const out: string[] = []
  let depth = 0
  let cur = ''
  for (const ch of s) {
    if (ch === '(') depth++
    if (ch === ')') depth--
    if (ch === ',' && depth === 0) {
      out.push(cur.trim())
      cur = ''
    } else cur += ch
  }
  out.push(cur.trim())
  return out
}

const unwrapCalc = (s: string) => {
  const m = s.match(/^calc\((.*)\)$/i)
  return m && splitArgs(m[1]).length === 1 ? m[1].trim() : s
}

export function splitClamp(value: string): ClampParts | null {
  const m = value.trim().match(/^clamp\((.*)\)$/i)
  if (!m) return null
  const args = splitArgs(m[1])
  if (args.length !== 3 || args.some((a) => !a)) return null
  return [args[0], unwrapCalc(args[1]), args[2]]
}

export function joinClamp([min, ideal, max]: ClampParts): string {
  return `clamp(${min.trim()}, ${ideal.trim()}, ${max.trim()})`
}

export function shortClamp(parts: ClampParts): string {
  const cut = (s: string) => (s.length > 9 ? `${s.slice(0, 8)}…` : s)
  return `${cut(parts[0])}…${cut(parts[2])}`
}
