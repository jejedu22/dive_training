/**
 * Lecture d'un tableau (CSV ou Excel .xlsx) dans le navigateur, sans dépendance :
 * - CSV : séparateur « ; », « , » ou tabulation détecté, guillemets, UTF-8 ou Windows-1252 (CSV d'Excel en français) ;
 * - XLSX : archive ZIP décompressée avec DecompressionStream, première feuille, chaînes partagées.
 * Renvoie les lignes (tableaux de textes), lignes vides retirées.
 */
export async function readTable(file: File): Promise<string[][]> {
  const buf = new Uint8Array(await file.arrayBuffer())
  const isZip = buf[0] === 0x50 && buf[1] === 0x4b // « PK »
  if (isZip) return clean(await readXlsx(buf))
  if (/\.xls$/i.test(file.name)) throw new Error('Ancien format Excel (.xls) : enregistrez le fichier en .xlsx ou en CSV.')
  return clean(parseCsv(decode(buf)))
}

/** Éléments descendants d'un nœud XML portant ce nom de balise. */
const tags = (el: Element | Document | null | undefined, tag: string): Element[] => (el ? Array.from(el.getElementsByTagName(tag)) : [])

const clean = (rows: string[][]) => rows.map((r) => r.map((c) => (c ?? '').toString().trim())).filter((r) => r.some((c) => c !== ''))

function decode(buf: Uint8Array): string {
  try {
    return new TextDecoder('utf-8', { fatal: true }).decode(buf).replace(/^﻿/, '')
  } catch {
    return new TextDecoder('windows-1252').decode(buf)
  }
}

export function parseCsv(text: string): string[][] {
  const first = text.split(/\r?\n/, 1)[0] ?? ''
  const count = (ch: string) => first.split(ch).length - 1
  const sep = [';', ',', '\t'].sort((a, b) => count(b) - count(a))[0]
  const rows: string[][] = []
  let row: string[] = [], cell = '', quoted = false
  for (let i = 0; i < text.length; i++) {
    const ch = text[i]
    if (quoted) {
      if (ch === '"' && text[i + 1] === '"') { cell += '"'; i++ }
      else if (ch === '"') quoted = false
      else cell += ch
    } else if (ch === '"' && cell === '') quoted = true
    else if (ch === sep) { row.push(cell); cell = '' }
    else if (ch === '\n' || ch === '\r') {
      if (ch === '\r' && text[i + 1] === '\n') i++
      row.push(cell); rows.push(row); row = []; cell = ''
    } else cell += ch
  }
  if (cell !== '' || row.length) { row.push(cell); rows.push(row) }
  return rows
}

// ---------------------------------------------------------------- XLSX

async function readXlsx(buf: Uint8Array): Promise<string[][]> {
  const files = await unzip(buf, (name) => name === 'xl/sharedStrings.xml' || name === 'xl/workbook.xml' || name === 'xl/_rels/workbook.xml.rels' || /^xl\/worksheets\/sheet\d+\.xml$/.test(name))
  const xml = (name: string) => (files[name] ? new DOMParser().parseFromString(files[name], 'application/xml') : null)
  const shared = tags(xml('xl/sharedStrings.xml'), 'si').map((si) => tags(si, 't').map((t) => t.textContent ?? '').join(''))

  // première feuille du classeur (dans l'ordre des onglets)
  let sheetPath = Object.keys(files).filter((n) => n.startsWith('xl/worksheets/')).sort()[0]
  const wb = xml('xl/workbook.xml'), rels = xml('xl/_rels/workbook.xml.rels')
  const firstSheet = wb?.getElementsByTagName('sheet')[0]
  const rid = firstSheet?.getAttribute('r:id') ?? firstSheet?.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id')
  if (rid && rels) {
    const target = tags(rels, 'Relationship').find((r) => r.getAttribute('Id') === rid)?.getAttribute('Target')
    if (target) sheetPath = target.startsWith('/') ? target.slice(1) : `xl/${target.replace(/^\.\//, '')}`
  }
  const sheet = sheetPath ? xml(sheetPath) : null
  if (!sheet) throw new Error('Feuille Excel introuvable')

  const rows: string[][] = []
  for (const r of tags(sheet, 'row')) {
    const out: string[] = []
    let next = 0
    for (const c of tags(r, 'c')) {
      const ref = c.getAttribute('r')
      const col = ref ? colIndex(ref) : next
      next = col + 1
      const type = c.getAttribute('t')
      const v = c.getElementsByTagName('v')[0]?.textContent ?? ''
      let value = ''
      if (type === 's') value = shared[Number(v)] ?? ''
      else if (type === 'inlineStr') value = tags(c, 't').map((t) => t.textContent ?? '').join('')
      else if (type === 'b') value = v === '1' ? 'oui' : 'non'
      else value = v
      out[col] = value
    }
    rows.push(Array.from(out, (x) => x ?? ''))
  }
  return rows
}

function colIndex(ref: string): number {
  let n = 0
  for (const ch of ref.replace(/\d+$/, '')) n = n * 26 + (ch.charCodeAt(0) - 64)
  return n - 1
}

/** Lecture des entrées utiles d'une archive ZIP (répertoire central, méthodes « stockée » et « deflate »). */
async function unzip(buf: Uint8Array, want: (name: string) => boolean): Promise<Record<string, string>> {
  const dv = new DataView(buf.buffer, buf.byteOffset, buf.byteLength)
  let eocd = -1
  for (let i = buf.length - 22; i >= Math.max(0, buf.length - 65557); i--) if (dv.getUint32(i, true) === 0x06054b50) { eocd = i; break }
  if (eocd < 0) throw new Error('Fichier Excel illisible')
  const count = dv.getUint16(eocd + 10, true)
  let p = dv.getUint32(eocd + 16, true)
  const out: Record<string, string> = {}
  const utf8 = new TextDecoder()
  for (let i = 0; i < count; i++) {
    if (dv.getUint32(p, true) !== 0x02014b50) throw new Error('Fichier Excel illisible')
    const method = dv.getUint16(p + 10, true)
    const size = dv.getUint32(p + 20, true)
    const nameLen = dv.getUint16(p + 28, true), extraLen = dv.getUint16(p + 30, true), commentLen = dv.getUint16(p + 32, true)
    const local = dv.getUint32(p + 42, true)
    const name = utf8.decode(buf.subarray(p + 46, p + 46 + nameLen))
    p += 46 + nameLen + extraLen + commentLen
    if (!want(name)) continue
    const start = local + 30 + dv.getUint16(local + 26, true) + dv.getUint16(local + 28, true)
    const data = buf.subarray(start, start + size)
    if (method === 0) out[name] = utf8.decode(data)
    else if (method === 8) out[name] = utf8.decode(await inflate(data))
    else throw new Error('Compression du fichier Excel non prise en charge')
  }
  return out
}

async function inflate(data: Uint8Array): Promise<Uint8Array> {
  const stream = new Blob([data as BlobPart]).stream().pipeThrough(new DecompressionStream('deflate-raw'))
  return new Uint8Array(await new Response(stream).arrayBuffer())
}
