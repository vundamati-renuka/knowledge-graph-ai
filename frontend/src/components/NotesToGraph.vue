<template>
  <a-modal
    :open="open"
    :width="step === 'review' ? 1080 : 760"
    :footer="null"
    :mask-closable="!busy"
    :closable="!busy"
    destroy-on-close
    centered
    wrap-class-name="notes-modal"
    @cancel="close"
  >
    <!-- Hero header -->
    <div class="hero">
      <div class="hero-icon"><ThunderboltFilled /></div>
      <div>
        <div class="hero-title">Notes → Knowledge Graph</div>
        <div class="hero-sub">
          Type a subject you want to learn — or paste a course outline, roadmap or study notes. The AI finds the topics,
          works out what to learn first, and links everything into your graph.
        </div>
      </div>
      <div class="steps">
        <span :class="['step', { on: step === 'input' }]">1 · Paste</span>
        <span class="step-sep" />
        <span :class="['step', { on: step === 'review' }]">2 · Review</span>
        <span class="step-sep" />
        <span class="step">3 · Add</span>
      </div>
    </div>

    <!-- Step 1: paste notes -->
    <div v-if="step === 'input'" class="body">
      <template v-if="!busy">
        <div class="examples">
          <span class="examples-label">Try an example:</span>
          <a-tag class="example" @click="notes = 'Full-stack web development'">🎯 Just a subject</a-tag>
          <a-tag
            v-for="ex in EXAMPLES" :key="ex.title"
            class="example" @click="notes = ex.notes"
          >{{ ex.icon }} {{ ex.title }}</a-tag>
        </div>

        <a-textarea
          v-model:value="notes"
          :auto-size="{ minRows: 10, maxRows: 16 }"
          :maxlength="MAX_LENGTH"
          show-count
          class="notes-input"
          placeholder="Type a subject, e.g.  JavaScript  ·  Machine Learning  ·  System Design&#10;&#10;…or paste notes:&#10;Week 1: JavaScript basics — variables, functions, promises.&#10;Week 2: React — components, JSX, hooks (useState, useEffect).&#10;Week 3: State management with Redux…"
          @keydown.ctrl.enter="generate"
        />

        <div class="actions">
          <a-typography-text type="secondary" style="font-size:12px">
            Nothing is saved until you review it. <kbd>Ctrl</kbd> + <kbd>Enter</kbd> to build.
          </a-typography-text>
          <a-button type="primary" size="large" class="glow-btn" :disabled="notes.trim().length < MIN_LENGTH" @click="generate">
            <template #icon><ThunderboltOutlined /></template>Build my graph
          </a-button>
        </div>
      </template>

      <!-- Thinking animation -->
      <div v-else class="thinking">
        <div class="orbit">
          <span v-for="i in 6" :key="i" class="orbit-dot" :style="{ '--i': i }" />
          <ThunderboltFilled class="orbit-core" />
        </div>
        <transition name="fade" mode="out-in">
          <div :key="phase" class="thinking-text">{{ PHASES[phase] }}</div>
        </transition>
        <a-progress :percent="progress" :show-info="false" :stroke-color="{ '0%': '#8b5cf6', '100%': '#22d3ee' }" style="width:280px" />
      </div>
    </div>

    <!-- Step 2: review the draft -->
    <div v-else class="body review">
      <a-row :gutter="16">
        <a-col :xs="24" :md="14">
          <div class="preview">
            <GraphCanvas
              :topics="previewTopics"
              :relations="previewRelations"
              :glow-ids="previewNewIds"
              :height="430"
              :show-legend="false"
              empty-text="Select some topics to preview them"
            />
            <div class="preview-legend">
              <span><span class="ring" /> New topic</span>
              <span><span class="dot" :style="{ background: STATUSES.mastered.color }" /> Already in your graph</span>
            </div>
          </div>
        </a-col>

        <a-col :xs="24" :md="10">
          <div class="summary">
            <div class="summary-item">
              <div class="summary-num">{{ newCount }}</div><div class="summary-label">new topics</div>
            </div>
            <div class="summary-item">
              <div class="summary-num">{{ chosenRelations.length }}</div><div class="summary-label">connections</div>
            </div>
            <div class="summary-item">
              <div class="summary-num">{{ reusedCount }}</div><div class="summary-label">already known</div>
            </div>
          </div>

          <a-tabs v-model:active-key="tab" size="small">
            <a-tab-pane key="topics" :tab="`Topics (${draft.topics.length})`">
              <div class="list">
                <div
                  v-for="t in draft.topics" :key="t.name"
                  :class="['row', { off: !picked.has(t.name) }]"
                  @click="toggleTopic(t.name)"
                >
                  <a-checkbox :checked="picked.has(t.name)" @click.stop @change="toggleTopic(t.name)" />
                  <div class="row-main">
                    <div class="row-title">
                      {{ t.name }}
                      <a-tag v-if="t.existingId" :color="STATUSES[t.status]?.tag" class="mini-tag">in graph</a-tag>
                      <a-tag v-else color="purple" class="mini-tag">new</a-tag>
                    </div>
                    <div v-if="t.description" class="row-desc">{{ t.description }}</div>
                  </div>
                  <div class="row-meta">
                    <div v-if="t.category" class="category">{{ t.category }}</div>
                    <div v-if="t.difficulty" class="difficulty" :title="`Difficulty ${t.difficulty}/5`">
                      <span v-for="n in 5" :key="n" :class="['bar', { lit: n <= t.difficulty }]" />
                    </div>
                  </div>
                </div>
              </div>
            </a-tab-pane>

            <a-tab-pane key="links" :tab="`Connections (${chosenRelations.length}/${draft.relations.length})`">
              <div class="list">
                <a-empty v-if="!draft.relations.length" description="No connections found" />
                <div
                  v-for="(r, i) in draft.relations" :key="i"
                  :class="['row', { off: !relationOn(r, i) }]"
                  @click="usable(r) && toggleRelation(i)"
                >
                  <a-checkbox :checked="relationOn(r, i)" :disabled="!usable(r)" @click.stop @change="toggleRelation(i)" />
                  <div class="row-main link">
                    <b>{{ r.from }}</b>
                    <span class="rel" :style="{ color: relColor(r.type), borderColor: relColor(r.type) }">
                      {{ RELATIONS[r.type]?.label ?? r.type }}
                    </span>
                    <b>{{ r.to }}</b>
                  </div>
                </div>
              </div>
            </a-tab-pane>
          </a-tabs>
        </a-col>
      </a-row>

      <div class="actions">
        <a-button :disabled="busy" @click="step = 'input'"><template #icon><ArrowLeftOutlined /></template>Edit notes</a-button>
        <a-button
          type="primary" size="large" class="glow-btn"
          :loading="busy" :disabled="!picked.size"
          @click="save"
        >
          <template #icon><CheckOutlined /></template>
          Add {{ newCount }} topic{{ newCount === 1 ? '' : 's' }} &amp; {{ chosenRelations.length }} connection{{ chosenRelations.length === 1 ? '' : 's' }}
        </a-button>
      </div>
    </div>
  </a-modal>
</template>

<script setup>
import { ref, computed, watch, onUnmounted } from 'vue'
import { message, notification } from 'ant-design-vue'
import {
  ThunderboltFilled, ThunderboltOutlined, ArrowLeftOutlined, CheckOutlined,
} from '@ant-design/icons-vue'
import GraphCanvas from './GraphCanvas.vue'
import { STATUSES, RELATIONS } from '../constants'
import { notesToGraph, importGraph, errorMessage } from '../services/api'

const props = defineProps({ open: { type: Boolean, default: false } })
const emit  = defineEmits(['update:open', 'imported'])

const MIN_LENGTH = 2
const MAX_LENGTH = 8000

const PHASES = [
  'Reading what you wrote…',
  'Finding the key topics…',
  'Working out what to learn first…',
  'Linking topics together…',
  'Checking against your graph…',
]

const EXAMPLES = [
  {
    icon: '⚛️', title: 'React course',
    notes: `Module 1 – JavaScript refresher: ES6 syntax, arrow functions, destructuring, promises and async/await.
Module 2 – React fundamentals: components, JSX, props and state. React uses JSX to describe the UI.
Module 3 – Hooks: useState, useEffect and custom hooks. Hooks are part of React.
Module 4 – Routing with React Router, and data fetching with TanStack Query.
Module 5 – State management: Redux Toolkit (Zustand is a lighter alternative).
Module 6 – Testing React apps with Jest and React Testing Library. Build and deploy with Vite.`,
  },
  {
    icon: '🤖', title: 'AI engineer roadmap',
    notes: `Start with Python and basic statistics, then linear algebra for machine learning.
Learn NumPy and Pandas for data work before scikit-learn.
Deep learning: neural networks, then PyTorch. Transformers are the architecture behind LLMs.
Working with LLMs: prompt engineering, embeddings, vector databases (like Pinecone or pgvector).
RAG (retrieval-augmented generation) uses embeddings and a vector database. GraphRAG uses a knowledge graph like Neo4j.
Build agents with tool calling; serve models behind a FastAPI backend and deploy with Docker.`,
  },
  {
    icon: '🚀', title: 'DevOps notes',
    notes: `Linux command line and Bash scripting come first. Git for version control.
Docker: images, containers, Dockerfiles, Docker Compose for multi-container apps.
Kubernetes orchestrates containers: pods, deployments, services, Helm charts.
CI/CD pipelines with GitHub Actions (GitLab CI is an alternative).
Infrastructure as Code with Terraform on AWS. Monitoring with Prometheus and Grafana.`,
  },
]

const step     = ref('input')
const notes    = ref('')
const busy     = ref(false)
const phase    = ref(0)
const progress = ref(0)
const tab      = ref('topics')
const draft    = ref({ topics: [], relations: [] })
const picked   = ref(new Set())   // topic names
const dropped  = ref(new Set())   // relation indexes the user unticked
let timer = null

// ── Derived ────────────────────────────────────────────────────────────────
const byName = computed(() => new Map(draft.value.topics.map(t => [t.name.toLowerCase(), t])))
const idFor  = (name) => {
  const t = byName.value.get(name.toLowerCase())
  return t?.existingId ?? `new:${name.toLowerCase()}`
}

/** A connection can be added if each end is a ticked topic or already in the graph. */
const usable = (r) => [r.from, r.to].every(n => {
  const t = byName.value.get(n.toLowerCase())
  return t ? picked.value.has(t.name) || !!t.existingId : true // not in draft = existing topic
})
const relationOn = (r, i) => usable(r) && !dropped.value.has(i)
const chosenRelations = computed(() => draft.value.relations.filter((r, i) => relationOn(r, i)))

const chosenTopics = computed(() => draft.value.topics.filter(t => picked.value.has(t.name)))
const newCount     = computed(() => chosenTopics.value.filter(t => !t.existingId).length)
const reusedCount  = computed(() => chosenTopics.value.filter(t => t.existingId).length)

const previewTopics = computed(() => {
  const nodes = chosenTopics.value.map(t => ({ id: idFor(t.name), name: t.name, status: t.status ?? 'not_started' }))
  // Existing topics that only appear in a connection still need a node.
  const ids = new Set(nodes.map(n => n.id))
  chosenRelations.value.forEach(r => [r.from, r.to].forEach(name => {
    const id = idFor(name)
    if (!ids.has(id)) { ids.add(id); nodes.push({ id, name, status: 'mastered' }) }
  }))
  return nodes
})
const previewRelations = computed(() => chosenRelations.value.map(r => ({ from: idFor(r.from), to: idFor(r.to), type: r.type })))
const previewNewIds    = computed(() => previewTopics.value.filter(n => n.id.startsWith('new:')).map(n => n.id))

const relColor = (type) => (type === 'RELATED_TO' ? '#8c8c8c' : RELATIONS[type]?.color)

// ── Actions ────────────────────────────────────────────────────────────────
function startThinking() {
  phase.value = 0
  progress.value = 5
  timer = setInterval(() => {
    phase.value = Math.min(phase.value + 1, PHASES.length - 1)
    progress.value = Math.min(progress.value + 15 + Math.random() * 10, 92)
  }, 1400)
}
function stopThinking() {
  clearInterval(timer)
  timer = null
}

async function generate() {
  if (busy.value || notes.value.trim().length < MIN_LENGTH) return
  busy.value = true
  startThinking()
  try {
    draft.value = await notesToGraph(notes.value)
    picked.value = new Set(draft.value.topics.map(t => t.name))
    dropped.value = new Set()
    tab.value = 'topics'
    step.value = 'review'
  } catch (err) {
    message.error(errorMessage(err, 'The AI could not read these notes'))
  } finally {
    stopThinking()
    busy.value = false
  }
}

function toggleTopic(name) {
  const next = new Set(picked.value)
  next.has(name) ? next.delete(name) : next.add(name)
  picked.value = next
}

function toggleRelation(i) {
  const next = new Set(dropped.value)
  next.has(i) ? next.delete(i) : next.add(i)
  dropped.value = next
}

async function save() {
  busy.value = true
  try {
    const result = await importGraph({
      topics: chosenTopics.value.map(({ name, category, difficulty, description }) => ({ name, category, difficulty, description })),
      relations: chosenRelations.value,
    })
    emit('imported', result)
    report(result)
    reset()
    emit('update:open', false)
  } catch (err) {
    message.error(errorMessage(err, 'Could not add these topics'))
  } finally {
    busy.value = false
  }
}

function report({ created, connected, skipped }) {
  message.success(`Added ${created.length} topic${created.length === 1 ? '' : 's'} and ${connected.length} connection${connected.length === 1 ? '' : 's'} ✨`)
  if (skipped.length) {
    notification.warning({
      message: `${skipped.length} connection${skipped.length === 1 ? ' was' : 's were'} skipped`,
      description: skipped.slice(0, 4).map(s => `${s.from} → ${s.to}: ${s.reason}`).join('\n'),
      style: { whiteSpace: 'pre-line' },
      duration: 8,
    })
  }
}

function reset() {
  step.value = 'input'
  notes.value = ''
  draft.value = { topics: [], relations: [] }
}

function close() {
  if (!busy.value) emit('update:open', false)
}

watch(() => props.open, (isOpen) => { if (!isOpen) stopThinking() })
onUnmounted(stopThinking)
</script>

<style scoped>
.hero {
  display: flex; gap: 16px; align-items: flex-start; flex-wrap: wrap;
  margin: -20px -24px 0; padding: 24px 24px 20px;
  background: radial-gradient(circle at 15% 20%, #5b2a9e 0%, transparent 55%),
              linear-gradient(135deg, #0f0c29 0%, #302b63 60%, #24243e 100%);
  border-radius: 8px 8px 0 0; color: #fff;
}
.hero-icon {
  width: 46px; height: 46px; flex: none; border-radius: 12px;
  display: grid; place-items: center; font-size: 22px;
  background: linear-gradient(135deg, #9254de, #1677ff);
  box-shadow: 0 0 24px rgba(146, 84, 222, 0.6);
}
.hero > div:nth-child(2) { flex: 1; min-width: 240px; }
.hero-title { font-size: 20px; font-weight: 700; letter-spacing: 0.3px; }
.hero-sub   { color: rgba(255,255,255,0.7); font-size: 13px; margin-top: 4px; max-width: 560px; }
.steps { display: flex; align-items: center; gap: 8px; width: 100%; margin-top: 6px; }
.step  { font-size: 12px; color: rgba(255,255,255,0.45); }
.step.on { color: #fff; font-weight: 600; }
.step-sep { flex: 0 0 24px; height: 1px; background: rgba(255,255,255,0.25); }

.body { padding-top: 18px; }
.examples { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 10px; }
.examples-label { font-size: 12px; color: var(--gm-muted); margin-right: 2px; }
.example { cursor: pointer; border-radius: 14px; padding: 2px 10px; margin: 0; transition: all .2s; }
.example:hover { color: #c4b5fd; border-color: #8b5cf6; background: rgba(139,92,246,0.15); }
.notes-input { font-family: ui-monospace, Consolas, monospace; font-size: 13px; border-radius: 10px; }

.actions { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 18px; flex-wrap: wrap; }
.glow-btn {
  border: none; border-radius: 10px; font-weight: 600;
  background: var(--gm-gradient);
  box-shadow: 0 6px 20px rgba(139, 92, 246, 0.35);
}
.glow-btn:not(:disabled):hover { filter: brightness(1.1); box-shadow: 0 8px 26px rgba(114, 46, 209, 0.5); }
kbd { font-size: 11px; padding: 0 4px; border: 1px solid var(--gm-border); border-radius: 3px; background: rgba(255,255,255,0.06); }

/* Thinking animation */
.thinking { display: flex; flex-direction: column; align-items: center; gap: 18px; padding: 48px 0 40px; }
.orbit { position: relative; width: 96px; height: 96px; }
.orbit-core {
  position: absolute; inset: 0; margin: auto; width: 40px; height: 40px; font-size: 40px; color: #a78bfa;
  animation: pulse 1.4s ease-in-out infinite;
}
.orbit-dot {
  position: absolute; top: 50%; left: 50%; width: 10px; height: 10px; margin: -5px;
  border-radius: 50%; background: #60a5fa; box-shadow: 0 0 10px #3b82f6;
  animation: spin 2.4s linear infinite; animation-delay: calc(var(--i) * -0.4s);
  opacity: calc(1 - var(--i) * 0.12);
}
@keyframes spin  { from { transform: rotate(0deg) translateX(44px); } to { transform: rotate(360deg) translateX(44px); } }
@keyframes pulse { 50% { transform: scale(1.15); filter: drop-shadow(0 0 10px #9254de); } }
.thinking-text { font-size: 15px; font-weight: 500; color: var(--gm-text); }
.fade-enter-active, .fade-leave-active { transition: opacity .3s, transform .3s; }
.fade-enter-from { opacity: 0; transform: translateY(6px); }
.fade-leave-to   { opacity: 0; transform: translateY(-6px); }

/* Review */
.preview { border-radius: 12px; overflow: hidden; position: relative; }
.preview-legend {
  position: absolute; left: 10px; bottom: 10px; display: flex; gap: 14px;
  font-size: 11px; color: rgba(255,255,255,0.75);
}
.preview-legend > span { display: inline-flex; align-items: center; gap: 5px; }
.ring { width: 11px; height: 11px; border-radius: 50%; border: 2px solid #ffd666; box-shadow: 0 0 6px #ffd666; }
.dot  { width: 9px; height: 9px; border-radius: 50%; }

.summary { display: flex; gap: 8px; margin-bottom: 4px; }
.summary-item {
  flex: 1; text-align: center; padding: 8px 4px; border-radius: 10px;
  background: linear-gradient(180deg, rgba(139,92,246,0.16), rgba(139,92,246,0.04)); border: 1px solid rgba(139,92,246,0.3);
}
.summary-num   { font-size: 22px; font-weight: 800; color: #c4b5fd; line-height: 1.1; }
.summary-label { font-size: 11px; color: var(--gm-muted); }

.list { max-height: 300px; overflow-y: auto; padding-right: 4px; }
.row {
  display: flex; align-items: flex-start; gap: 10px; padding: 8px; border-radius: 8px;
  cursor: pointer; transition: background .15s, opacity .15s;
}
.row:hover { background: rgba(255,255,255,0.04); }
.row.off { opacity: 0.45; }
.row-main { flex: 1; min-width: 0; }
.row-title { font-weight: 600; font-size: 13px; }
.row-desc  { font-size: 12px; color: var(--gm-muted); margin-top: 1px; }
.mini-tag  { font-size: 10px; line-height: 16px; padding: 0 5px; margin-left: 4px; border-radius: 8px; }
.row-meta  { text-align: right; flex: none; }
.category  { font-size: 11px; color: var(--gm-muted); }
.difficulty { display: inline-flex; gap: 2px; margin-top: 4px; }
.bar     { width: 6px; height: 10px; border-radius: 2px; background: rgba(255,255,255,0.1); }
.bar.lit { background: linear-gradient(180deg, #c4b5fd, #8b5cf6); }
.link { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 13px; }
.rel  { font-size: 11px; border: 1px solid; border-radius: 10px; padding: 0 7px; }
</style>

<style>
/* Unscoped: the modal is rendered outside this component. */
.notes-modal .ant-modal-content { border-radius: 14px; overflow: hidden; }
.notes-modal .ant-modal-close { color: rgba(255,255,255,0.75); }
.notes-modal .ant-modal-close:hover { color: #fff; background: rgba(255,255,255,0.12); }
</style>
