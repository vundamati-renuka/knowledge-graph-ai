<template>
  <div>
  <div ref="container" class="graph-area" :style="{ minHeight: height + 'px' }">
    <div v-if="topics.length === 0" class="graph-empty" :style="{ height: height + 'px' }">
      <ClusterOutlined style="font-size:48px; color:#34346a; margin-bottom:12px" />
      <span>{{ emptyText }}</span>
    </div>
    <div ref="mount" v-show="topics.length > 0" />

    <transition name="hint">
      <div v-if="zoomHint" class="zoom-hint">Hold <kbd>Ctrl</kbd> and scroll to zoom</div>
    </transition>

    <a-tooltip v-if="topics.length > 0" title="Show all topics">
      <a-button class="fit-btn" size="small" @click="fit()"><template #icon><ExpandOutlined /></template>Fit</a-button>
    </a-tooltip>

  </div>

  <!-- Legend (below the graph, so it never covers topics) -->
    <div v-if="topics.length > 0 && showLegend" class="legend">
      <div class="legend-group">
        <span v-for="(s, key) in STATUSES" :key="key" class="legend-item">
          <span class="dot" :style="{ background: s.color }" />{{ s.label }}
        </span>
      </div>
      <div class="legend-group">
        <span v-for="(r, key) in RELATIONS" :key="key" class="legend-item">
          <span class="line" :style="{ borderTopColor: key === 'RELATED_TO' ? '#8c8c8c' : r.color, borderTopStyle: r.dash ? 'dashed' : 'solid' }" />{{ r.short }}
        </span>
      </div>
      <span class="legend-hint">Ctrl + scroll to zoom · drag to move · hover a dot or line for details</span>
    </div>
  </div>
</template>

<script setup>
import { ref, watch, onMounted, onUnmounted } from 'vue'
import ForceGraph from 'force-graph'
import { ClusterOutlined, ExpandOutlined } from '@ant-design/icons-vue'
import { STATUSES, RELATIONS } from '../constants'

const props = defineProps({
  topics:       { type: Array, required: true },   // [{id, name, status, ...}]
  relations:    { type: Array, required: true },   // [{from, to, type}]
  selectedId:   { type: String, default: '' },
  highlightIds: { type: Array, default: () => [] }, // e.g. a learning path
  height:       { type: Number, default: 480 },
  glowIds:      { type: Array, default: () => [] }, // e.g. topics just added: drawn with a pulsing ring
  showLegend:   { type: Boolean, default: true },
  emptyText:    { type: String, default: 'No topics yet. Add some topics to get started!' },
})
const emit = defineEmits(['select', 'clear'])

const container = ref(null)
const mount     = ref(null)
let fg = null
let ro = null
let fitPending = true
let lastStructure = ''   // ids of topics + connections; the layout is only rebuilt when this changes
let lastWidth = 0
let lastCount = -1
const nodeCache = new Map() // keep node objects (and their positions) between reloads
const zoomHint  = ref(false)
let hintTimer = null

// A plain mouse wheel scrolls the page; only Ctrl/⌘ + wheel (or a trackpad pinch) zooms the graph.
const isZoomGesture = (e) => e.type !== 'wheel' || e.ctrlKey || e.metaKey
function onWheel(e) {
  if (isZoomGesture(e) || !props.topics.length) return
  zoomHint.value = true
  clearTimeout(hintTimer)
  hintTimer = setTimeout(() => { zoomHint.value = false }, 1400)
}

// ── Highlight logic ──────────────────────────────────────────────────────
function activeIds() {
  if (props.highlightIds.length) return new Set(props.highlightIds)
  if (!props.selectedId) return null
  const ids = new Set([props.selectedId])
  props.relations.forEach(r => {
    if (r.from === props.selectedId) ids.add(r.to)
    if (r.to === props.selectedId) ids.add(r.from)
  })
  return ids
}

function linkEnds(link) {
  return [link.source?.id ?? link.source, link.target?.id ?? link.target]
}

// ── Drawing ──────────────────────────────────────────────────────────────
function drawNode(node, ctx, scale) {
  const active   = activeIds()
  const dimmed   = active && !active.has(node.id)
  const selected = node.id === props.selectedId
  // Never let a dot shrink below a few screen pixels, even when zoomed far out.
  const size     = Math.max(selected ? 9 : 6, (selected ? 5 : 3.5) / scale)
  const color    = STATUSES[node.status]?.color ?? STATUSES.not_started.color

  ctx.globalAlpha = dimmed ? 0.2 : 1
  if (props.glowIds.includes(node.id)) {
    const pulse = (Math.sin(Date.now() / 260) + 1) / 2   // 0..1, animates because redraw never pauses
    ctx.beginPath()
    ctx.arc(node.x, node.y, size + 4 + pulse * 4, 0, 2 * Math.PI)
    ctx.strokeStyle = `rgba(255, 214, 102, ${0.35 + pulse * 0.5})`
    ctx.lineWidth = 2 / Math.max(scale, 0.5)
    ctx.stroke()
  }
  if (selected) {
    ctx.beginPath()
    ctx.arc(node.x, node.y, size + 5, 0, 2 * Math.PI)
    ctx.fillStyle = 'rgba(255,255,255,0.15)'
    ctx.fill()
  }
  ctx.beginPath()
  ctx.arc(node.x, node.y, size, 0, 2 * Math.PI)
  ctx.fillStyle = color
  ctx.shadowColor = color
  ctx.shadowBlur = dimmed ? 0 : (selected ? 22 : 12)
  ctx.fill()
  ctx.shadowBlur = 0

  // When zoomed far out, only label the important topics (hover still shows every name).
  const important = selected || (active && active.has(node.id))
  if (scale < LABEL_MIN_SCALE && !important) { ctx.globalAlpha = 1; return }

  const fontSize = Math.max(11 / scale, 3)
  ctx.font = `${selected ? 'bold ' : ''}${fontSize}px Inter, system-ui, sans-serif`
  ctx.fillStyle = selected ? '#fff' : 'rgba(255,255,255,0.8)'
  ctx.textAlign = 'left'
  ctx.textBaseline = 'middle'
  ctx.fillText(node.name, node.x + size + 3, node.y)
  ctx.globalAlpha = 1
}

function linkVisible(link) {
  const active = activeIds()
  if (!active) return 1
  const [s, t] = linkEnds(link)
  return active.has(s) && active.has(t) ? 1 : 0.12
}

function withAlpha(color, alpha) {
  if (alpha === 1) return color
  if (color.startsWith('#')) {
    const n = parseInt(color.slice(1), 16)
    return `rgba(${n >> 16},${(n >> 8) & 255},${n & 255},${alpha})`
  }
  return color.replace(/[\d.]+\)$/, `${alpha})`)
}

const LABEL_MIN_SCALE = 0.45

// ── Gravity ──────────────────────────────────────────────────────────────
// Topics that are not connected to each other repel and would drift apart forever,
// forcing the view to zoom far out. A gentle pull towards the centre keeps every
// group of topics close together. The pull is stronger vertically, in proportion
// to the view's shape, so the graph spreads out to fill a wide view.
function gravityForce(strength = 0.03) {
  let nodes = []
  function force(alpha) {
    const aspect = Math.min(Math.max(lastWidth / props.height || 1, 1), 3)
    for (const n of nodes) {
      n.vx -= n.x * strength * alpha
      n.vy -= n.y * strength * aspect * 2 * alpha // labels are wide, so the label force pushes mostly up/down
    }
  }
  force.initialize = (n) => { nodes = n }
  return force
}

// ── Label collision ──────────────────────────────────────────────────────
// Each topic takes up a box: the dot plus its name to the right. When two boxes
// overlap, nudge the topics apart along the direction with the smaller overlap.
function labelCollisionForce() {
  let nodes = []
  const box = (n) => ({ left: 8, right: 14 + n.name.length * 6.2, half: 9 })

  function force(alpha) {
    const strength = 0.7 * alpha
    for (let i = 0; i < nodes.length; i++) {
      const a = nodes[i], ba = box(a)
      for (let j = i + 1; j < nodes.length; j++) {
        const b = nodes[j], bb = box(b)
        const overlapX = Math.min(a.x + ba.right, b.x + bb.right) - Math.max(a.x - ba.left, b.x - bb.left)
        const overlapY = Math.min(a.y + ba.half, b.y + bb.half) - Math.max(a.y - ba.half, b.y - bb.half)
        if (overlapX <= 0 || overlapY <= 0) continue

        if (overlapY < overlapX) {
          const push = overlapY * strength * (a.y < b.y ? -1 : 1)
          a.vy += push; b.vy -= push
        } else {
          const push = overlapX * strength * (a.x < b.x ? -1 : 1)
          a.vx += push; b.vx -= push
        }
      }
    }
  }
  force.initialize = (n) => { nodes = n }
  return force
}

// ── Setup ────────────────────────────────────────────────────────────────
function init() {
  fg = ForceGraph()(mount.value)
    .height(props.height)
    .backgroundColor('transparent')
    .enableZoomInteraction(isZoomGesture)
    .autoPauseRedraw(false)
    .nodeId('id')
    .nodeLabel(n => `${n.name} — ${STATUSES[n.status]?.label ?? ''}`)
    .nodeCanvasObject(drawNode)
    .nodeCanvasObjectMode(() => 'replace')
    .nodePointerAreaPaint((node, color, ctx) => {
      ctx.fillStyle = color
      ctx.beginPath()
      ctx.arc(node.x, node.y, 10, 0, 2 * Math.PI)
      ctx.fill()
    })
    .linkColor(l => withAlpha(RELATIONS[l.type]?.color ?? '#999', linkVisible(l)))
    .linkLineDash(l => RELATIONS[l.type]?.dash ?? null)
    .linkWidth(l => (l.type === 'PREREQUISITE_OF' ? 2 : 1.2))
    .linkDirectionalArrowLength(l => (RELATIONS[l.type]?.arrow ? 5 : 0))
    .linkDirectionalArrowRelPos(1)
    .linkLabel(l => {
      const s = l.source?.name ?? '', t = l.target?.name ?? ''
      return `${s} ${RELATIONS[l.type]?.label ?? l.type} ${t}`
    })
    .linkCurvature(l => l.curvature ?? 0)
    .onNodeClick(n => emit('select', n.id))
    .onBackgroundClick(() => emit('clear'))
    .cooldownTicks(150)
    // After the layout settles, zoom so every topic is visible (on first load and when topics are added/removed).
    .onEngineStop(() => {
      if (fitPending) {
        fitPending = false
        fit()
      }
    })

  // Push topics further apart, and stop their name labels from overlapping.
  fg.d3Force('charge').strength(-300).distanceMax(500)
  fg.d3Force('labels', labelCollisionForce())
  fg.d3Force('gravity', gravityForce())
  fg.d3Force('link').distance(l => (l.type === 'PREREQUISITE_OF' ? 60 : 75))
  resize()
  update()
}

function update() {
  if (!fg) return
  const ids = new Set(props.topics.map(t => t.id))
  const nodes = props.topics.map(t => {
    const node = nodeCache.get(t.id) ?? { id: t.id }
    Object.assign(node, { name: t.name, status: t.status })
    nodeCache.set(t.id, node)
    return node
  })
  for (const id of nodeCache.keys()) if (!ids.has(id)) nodeCache.delete(id)

  // Only a name or progress colour changed? Nodes were updated in place above —
  // keep the layout and zoom exactly as they are.
  const structure = [...ids].sort().join(',') + '|' +
    props.relations.map(r => `${r.from}>${r.to}:${r.type}`).sort().join(',')
  if (structure === lastStructure) return
  if (nodes.length !== lastCount) fitPending = true // first load, or topics added/removed
  lastStructure = structure
  lastCount = nodes.length

  // Curve links when two topics have more than one connection, so they don't overlap.
  const pairCount = {}
  const links = props.relations
    .filter(r => ids.has(r.from) && ids.has(r.to))
    .map(r => {
      const key = [r.from, r.to].sort().join('|')
      const i = (pairCount[key] = (pairCount[key] ?? 0) + 1) - 1
      return { source: r.from, target: r.to, type: r.type, curvature: i === 0 ? 0 : 0.25 * i }
    })

  fg.graphData({ nodes, links })
}

function resize() {
  if (!fg || !container.value) return
  const width = container.value.offsetWidth
  if (Math.abs(width - lastWidth) < 2) return
  const firstSize = lastWidth === 0
  lastWidth = width
  fg.width(width)
  if (!firstSize && !fitPending) fit(300) // window or panel resized: keep everything in view
}

/** Zoom so the whole graph fits in the view. */
function fit(ms = 600) {
  fg?.zoomToFit(ms, 80) // extra room so names to the right of edge dots are not cut off
}

/** Center and zoom on a topic. */
function focusOn(id) {
  const node = nodeCache.get(id)
  if (!fg || !node || node.x == null) return
  fg.centerAt(node.x, node.y, 800)
  fg.zoom(2.2, 800)
}

defineExpose({ focusOn, fit })

watch(() => [props.topics, props.relations], () => {
  if (!fg && props.topics.length && mount.value) init()
  else update()
}, { deep: true })

onMounted(() => {
  if (props.topics.length) init()
  ro = new ResizeObserver(resize)
  ro.observe(container.value)
  container.value.addEventListener('wheel', onWheel, { passive: true })
})

onUnmounted(() => {
  ro?.disconnect()
  container.value?.removeEventListener('wheel', onWheel)
  clearTimeout(hintTimer)
  fg?._destructor?.()
})
</script>

<style scoped>
.graph-area {
  position: relative;
  background:
    radial-gradient(600px 400px at 20% 10%, rgba(139,92,246,0.16), transparent 60%),
    radial-gradient(500px 400px at 90% 90%, rgba(59,130,246,0.12), transparent 60%),
    #0a0b1e;
  overflow: hidden;
}
.graph-empty {
  display: flex; flex-direction: column; align-items: center; justify-content: center;
  color: #606080;
}
.legend {
  display: flex; flex-wrap: wrap; align-items: center; gap: 6px 20px;
  font-size: 12px; color: var(--gm-muted);
  padding: 10px 16px; border-top: 1px solid var(--gm-border);
}
.legend-hint { color: rgba(255,255,255,0.35); font-size: 11px; margin-left: auto; }
.legend-group { display: flex; flex-wrap: wrap; gap: 10px; }
.zoom-hint {
  position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); z-index: 3; pointer-events: none;
  padding: 10px 18px; border-radius: 12px; font-size: 14px; color: #fff;
  background: rgba(10, 11, 30, 0.82); border: 1px solid var(--gm-border); backdrop-filter: blur(6px);
}
.zoom-hint kbd { font-size: 12px; padding: 1px 6px; border-radius: 4px; border: 1px solid rgba(255,255,255,0.3); background: rgba(255,255,255,0.08); }
.hint-enter-active, .hint-leave-active { transition: opacity .25s; }
.hint-enter-from, .hint-leave-to { opacity: 0; }
.fit-btn { position: absolute; top: 10px; right: 10px; z-index: 2; opacity: 0.85; }
.legend-item  { display: inline-flex; align-items: center; gap: 5px; }
.dot  { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }
.line { width: 18px; border-top-width: 2px; display: inline-block; }
</style>
