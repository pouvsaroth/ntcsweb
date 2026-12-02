import type { PartyUnit, PartyUnitNode } from '@/services/partyStructure'
import { wrap } from '@/utils/tableImage'

/**
 * Political Party > Party Structure: the chart drawn on a canvas as a PNG,
 * for the image preview and for Print / PDF. Same layout as the page's
 * PartyChartBox.vue: boxes beside a box sit on its line (mirrored on the
 * left so the box stays centred), boxes below hang from org-chart
 * connectors. Text uses the page's own font, so Khmer renders as on screen.
 */

export interface PartyChartImageOptions {
  roots: PartyUnitNode[]
  lang: 'km' | 'en'
  title: string
  subtitle: string
  /** Role / "Per branch" / "and N more" words in the reader's language. */
  labels: { roles: Record<string, string>; perBranch: string; andMore: (count: number) => string }
}

const BOX_TEXT = 220
const PAD_X = 12
const PAD_Y = 9
const NAME_LINE = 19
const SMALL_LINE = 16
const SIDE_GAP = 32
const CHILD_GAP = 16
const LEVEL_GAP = 40
const ROOT_GAP = 40
const MARGIN = 40
const MAX_NAMES = 6
const SCALE = 2
/** Browsers refuse canvases much past this on a side. */
const MAX_SIDE = 16000

const KIND_STYLE: Record<PartyUnit['kind'], { border: string; fill: string }> = {
  body: { border: '#b45309', fill: '#fffbeb' },
  person: { border: '#262626', fill: '#ffffff' },
  department: { border: '#a3a3a3', fill: '#fafafa' },
  group: { border: '#f59e0b', fill: '#fffbeb' },
}

interface BoxText {
  name: string[]
  tag: string | null
  members: string[]
}

interface Layout {
  node: PartyUnitNode
  box: { w: number; h: number; text: BoxText }
  sides: Layout[]
  below: Layout[]
  /** The row: box plus side boxes on both sides (mirrored). */
  rowWidth: number
  rowHeight: number
  childrenWidth: number
  width: number
  height: number
}

export async function renderPartyChart(options: PartyChartImageOptions): Promise<Blob> {
  await document.fonts?.ready
  const font = getComputedStyle(document.body).fontFamily || 'sans-serif'
  const measure = document.createElement('canvas').getContext('2d')!

  const nameFont = `500 14px ${font}`
  const smallFont = `12px ${font}`

  function boxText(unit: PartyUnit): BoxText {
    measure.font = nameFont
    const name = wrap(measure, options.lang === 'km' ? unit.name_km : unit.name_en || unit.name_km, BOX_TEXT)
    measure.font = smallFont
    const members = unit.members
      .slice(0, MAX_NAMES)
      .flatMap((m) => wrap(measure, m.title || m.role !== 'member' ? `${m.name} — ${m.title || options.labels.roles[m.role]}` : m.name, BOX_TEXT))
    if (unit.members.length > MAX_NAMES) members.push(options.labels.andMore(unit.members.length - MAX_NAMES))
    return { name, tag: unit.per_branch ? options.labels.perBranch : null, members }
  }

  function textWidth(text: BoxText): number {
    measure.font = nameFont
    let w = Math.max(...text.name.map((l) => measure.measureText(l).width))
    measure.font = smallFont
    for (const l of [...text.members, ...(text.tag ? [text.tag] : [])]) w = Math.max(w, measure.measureText(l).width)
    return Math.min(BOX_TEXT, Math.ceil(w))
  }

  function layout(node: PartyUnitNode): Layout {
    const text = boxText(node.unit)
    const h = PAD_Y * 2 + text.name.length * NAME_LINE + (text.tag ? SMALL_LINE : 0) + (text.members.length ? 8 + text.members.length * SMALL_LINE : 0)
    const box = { w: Math.max(110, textWidth(text) + PAD_X * 2), h, text }
    const sides = node.side.map(layout)
    const below = node.below.map(layout)
    const sideWidth = sides.reduce((sum, s) => sum + SIDE_GAP + s.width, 0)
    const rowWidth = box.w + 2 * sideWidth
    const rowHeight = Math.max(box.h, ...sides.map((s) => s.height))
    const childrenWidth = below.reduce((sum, c) => sum + c.width, 0) + CHILD_GAP * Math.max(0, below.length - 1)
    const width = Math.max(rowWidth, childrenWidth)
    const height = rowHeight + (below.length ? LEVEL_GAP + Math.max(...below.map((c) => c.height)) : 0)
    return { node, box, sides, below, rowWidth, rowHeight, childrenWidth, width, height }
  }

  const trees = options.roots.map(layout)
  const chartWidth = Math.max(0, ...trees.map((t) => t.width))
  const chartHeight = trees.reduce((sum, t) => sum + t.height, 0) + ROOT_GAP * Math.max(0, trees.length - 1)
  const headerHeight = 64
  const width = Math.max(chartWidth, 480) + MARGIN * 2
  const height = chartHeight + headerHeight + MARGIN * 2
  const scale = Math.min(SCALE, MAX_SIDE / width, MAX_SIDE / height)

  const canvas = document.createElement('canvas')
  canvas.width = Math.ceil(width * scale)
  canvas.height = Math.ceil(height * scale)
  const ctx = canvas.getContext('2d')!
  ctx.scale(scale, scale)
  ctx.fillStyle = '#ffffff'
  ctx.fillRect(0, 0, width, height)
  ctx.textBaseline = 'top'

  ctx.fillStyle = '#171717'
  ctx.textAlign = 'center'
  ctx.font = `600 20px ${font}`
  ctx.fillText(options.title, width / 2, MARGIN - 8)
  ctx.font = `13px ${font}`
  ctx.fillStyle = '#737373'
  ctx.fillText(options.subtitle, width / 2, MARGIN + 22)

  const line = (x1: number, y1: number, x2: number, y2: number) => {
    ctx.strokeStyle = '#737373'
    ctx.lineWidth = 2
    ctx.setLineDash([])
    ctx.beginPath()
    ctx.moveTo(x1, y1)
    ctx.lineTo(x2, y2)
    ctx.stroke()
  }

  function drawBox(l: Layout, left: number, top: number) {
    const { w, h, text } = l.box
    const style = KIND_STYLE[l.node.unit.kind]
    ctx.fillStyle = style.fill
    ctx.strokeStyle = style.border
    ctx.lineWidth = 2
    ctx.setLineDash(l.node.unit.per_branch ? [6, 4] : [])
    ctx.beginPath()
    ctx.roundRect(left, top, w, h, 6)
    ctx.fill()
    ctx.stroke()
    ctx.setLineDash([])

    const cx = left + w / 2
    let y = top + PAD_Y
    ctx.textAlign = 'center'
    ctx.fillStyle = '#171717'
    ctx.font = nameFont
    for (const l2 of text.name) {
      ctx.fillText(l2, cx, y)
      y += NAME_LINE
    }
    ctx.font = smallFont
    if (text.tag) {
      ctx.fillStyle = '#b45309'
      ctx.fillText(text.tag, cx, y)
      y += SMALL_LINE
    }
    if (text.members.length) {
      y += 3
      ctx.strokeStyle = '#e5e5e5'
      ctx.lineWidth = 1
      ctx.beginPath()
      ctx.moveTo(left + 8, y)
      ctx.lineTo(left + w - 8, y)
      ctx.stroke()
      y += 5
      ctx.fillStyle = '#404040'
      for (const m of text.members) {
        ctx.fillText(m, cx, y)
        y += SMALL_LINE
      }
    }
  }

  /** Draws a laid-out subtree with its top-left at (x, y); its own box is centred in its width. */
  function draw(l: Layout, x: number, y: number) {
    const cx = x + l.width / 2
    const boxLeft = cx - l.box.w / 2
    drawBox(l, boxLeft, y)

    let sx = cx + l.box.w / 2
    for (const side of l.sides) {
      const sideLeft = sx + SIDE_GAP
      const sideBoxLeft = sideLeft + (side.width - side.box.w) / 2
      line(sx, y + 18, sideBoxLeft, y + 18)
      draw(side, sideLeft, y)
      sx = sideLeft + side.width
    }

    if (!l.below.length) return
    const barY = y + l.rowHeight + LEVEL_GAP / 2
    const childTop = y + l.rowHeight + LEVEL_GAP
    line(cx, y + l.box.h, cx, barY)
    let childX = cx - l.childrenWidth / 2
    const centres: number[] = []
    for (const child of l.below) {
      const childCx = childX + child.width / 2
      centres.push(childCx)
      line(childCx, barY, childCx, childTop)
      draw(child, childX, childTop)
      childX += child.width + CHILD_GAP
    }
    if (centres.length > 1) line(centres[0]!, barY, centres[centres.length - 1]!, barY)
  }

  let top = MARGIN + headerHeight
  for (const tree of trees) {
    draw(tree, (width - tree.width) / 2, top)
    top += tree.height + ROOT_GAP
  }

  const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'))
  if (!blob) throw new Error('Could not create the image.')
  return blob
}
