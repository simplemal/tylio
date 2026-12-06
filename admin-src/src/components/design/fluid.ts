export interface FluidSpec {
  w1: number
  v1: number
  w2: number
  v2: number
}

const round = (n: number, d: number) => {
  const f = 10 ** d
  return Math.round(n * f) / f
}

export function fluidCss({ w1, v1, w2, v2 }: FluidSpec): string {
  if (v1 === v2 || w1 === w2) return `${v2}px`
  const slope = (v2 - v1) / (w2 - w1)
  const vw = round(slope * 100, 4)
  const base = round(v1 - slope * w1, 2)
  const pref = base === 0 ? `${vw}vw` : `calc(${vw}vw ${base < 0 ? '-' : '+'} ${Math.abs(base)}px)`
  return `clamp(${Math.min(v1, v2)}px, ${pref}, ${Math.max(v1, v2)}px)`
}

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

export function parseFluid(value: string): FluidSpec | null {
  const m = value.trim().match(/^clamp\((.*)\)$/i)
  if (!m) return null
  const args = splitArgs(m[1])
  if (args.length !== 3) return null
  const lo = args[0].match(/^(-?\d*\.?\d+)px$/)
  const hi = args[2].match(/^(-?\d*\.?\d+)px$/)
  if (!lo || !hi) return null
  const pref = args[1].replace(/^calc\((.*)\)$/i, '$1').replace(/\s+/g, '')
  if (!/^[-+]?\d*\.?\d+(px|vw)([-+]\d*\.?\d+(px|vw))?$/.test(pref)) return null
  let a = 0
  let b = 0
  for (const t of pref.match(/[-+]?\d*\.?\d+(px|vw)/g) ?? []) {
    if (t.endsWith('vw')) b += parseFloat(t)
    else a += parseFloat(t)
  }
  if (!b) return null
  const vlo = parseFloat(lo[1])
  const vhi = parseFloat(hi[1])
  const at = (v: number) => Math.round(((v - a) * 100) / b)
  return b > 0 ? { w1: at(vlo), v1: vlo, w2: at(vhi), v2: vhi } : { w1: at(vhi), v1: vhi, w2: at(vlo), v2: vlo }
}

export function fluidAt(spec: FluidSpec, width: number): number {
  const { w1, v1, w2, v2 } = spec
  if (w1 === w2) return v2
  const v = v1 + ((v2 - v1) * (width - w1)) / (w2 - w1)
  return round(Math.min(Math.max(v, Math.min(v1, v2)), Math.max(v1, v2)), 1)
}
