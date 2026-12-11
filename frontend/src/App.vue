<template>
  <a-config-provider :theme="theme">
    <div class="shell">

      <!-- Header -->
      <header class="header">
        <div class="brand">
          <img src="/favicon.svg" alt="" class="logo" />
          <div>
            <div class="brand-name">Graph<span class="gm-gradient-text">Mind</span></div>
            <div class="brand-sub">Your learning, as a living knowledge graph</div>
          </div>
        </div>
        <div class="header-actions">
          <span class="stack">Neo4j · Groq AI · Vue 3</span>
          <a-button class="magic-btn" @click="notesOpen = true">
            <template #icon><ThunderboltFilled /></template>Notes → Graph
          </a-button>
        </div>
      </header>

      <main class="content">
        <!-- Stats -->
        <div class="stats gm-fade-up">
          <div v-for="s in stats" :key="s.label" class="stat">
            <div class="stat-icon" :style="{ background: s.bg, boxShadow: `0 0 18px ${s.glow}` }">
              <component :is="s.icon" />
            </div>
            <div>
              <div class="stat-value"><AnimatedNumber :value="s.value" /></div>
              <div class="stat-label">{{ s.label }}</div>
            </div>
          </div>
          <div class="stat mastery">
            <a-progress
              type="circle" :size="52" :stroke-width="9" :percent="masteryPercent"
              :stroke-color="{ '0%': '#8b5cf6', '100%': '#22d3ee' }" trail-color="rgba(255,255,255,0.08)"
            >
              <template #format><span class="ring-text">{{ masteryPercent }}%</span></template>
            </a-progress>
            <div>
              <div class="stat-value small">Mastery</div>
              <div class="stat-label">{{ countStatus('mastered') }} of {{ graph.topics.length }} topics</div>
            </div>
          </div>
        </div>

        <a-alert
          v-if="wakingUp && !loaded" type="info" show-icon class="gm-fade-up" style="margin-bottom:16px"
          message="Waking up the demo server…"
          description="This demo runs on free hosting, which sleeps when nobody is using it. The first load can take up to a minute — after that it is fast."
        />
        <a-alert v-if="loadError" type="error" :message="loadError" show-icon class="gm-fade-up" style="margin-bottom:16px">
          <template #action><a-button size="small" @click="loadGraph">Retry</a-button></template>
        </a-alert>

        <!-- Empty graph: welcome hero -->
        <section v-if="loaded && !graph.topics.length && !loadError" class="welcome gm-fade-up">
          <div class="welcome-orbs"><span /><span /><span /></div>
          <h1>Turn what you learn into a <span class="gm-gradient-text">living map</span></h1>
          <p>
            Paste a syllabus or roadmap and GraphMind's AI builds a knowledge graph for you — topics, what to learn first,
            and how everything connects. Then track your progress as you go.
          </p>
          <div class="welcome-actions">
            <a-button type="primary" size="large" @click="notesOpen = true">
              <template #icon><ThunderboltFilled /></template>Build from my notes
            </a-button>
            <a-button size="large" ghost @click="focusAdd">Add a topic by hand</a-button>
          </div>
          <div class="features">
            <div v-for="f in FEATURES" :key="f.title" class="feature">
              <component :is="f.icon" class="feature-icon" />
              <div class="feature-title">{{ f.title }}</div>
              <div class="feature-text">{{ f.text }}</div>
            </div>
          </div>
        </section>

        <a-row :gutter="20">
          <!-- Left: build & connect -->
          <a-col :xs="24" :lg="7">
            <a-space direction="vertical" :size="14" style="width:100%" class="gm-fade-up">
              <div class="magic-card" @click="notesOpen = true">
                <div class="magic-card-icon"><ThunderboltFilled /></div>
                <div>
                  <div class="magic-card-title">Build from your notes</div>
                  <div class="magic-card-sub">Paste a syllabus or roadmap — AI turns it into connected topics in seconds.</div>
                </div>
                <RightOutlined class="magic-card-arrow" />
              </div>

              <AddTopicCard ref="addCard" :existing-names="topicNames" :selected-name="selectedTopic?.name ?? ''" @added="onAdded" />
              <ConnectTopicsCard v-if="graph.topics.length > 1" :topics="graph.topics" :selected-id="selectedId" @connected="onGraphChanged" />
            </a-space>
          </a-col>

          <!-- Right: graph + selected topic -->
          <a-col :xs="24" :lg="17">
            <a-space direction="vertical" :size="14" style="width:100%" class="gm-fade-up">
              <a-card v-if="graph.topics.length" :body-style="{ padding: 0 }" class="graph-card">
                <template #title>
                  <a-space><ClusterOutlined style="color:#a78bfa" /><span>Knowledge Graph</span></a-space>
                </template>
                <template #extra>
                  <a-select
                    v-model:value="searchId"
                    :options="topicOptions"
                    show-search
                    allow-clear
                    option-filter-prop="label"
                    placeholder="Find a topic…"
                    style="width:210px"
                    @select="findTopic"
                  >
                    <template #suffixIcon><SearchOutlined /></template>
                  </a-select>
                </template>

                <GraphCanvas
                  ref="canvas"
                  :topics="graph.topics"
                  :relations="graph.relations"
                  :selected-id="selectedId"
                  :highlight-ids="pathIds"
                  :glow-ids="glowIds"
                  :height="560"
                  @select="select"
                  @clear="clearSelection"
                />
              </a-card>

              <TopicPanel
                v-if="selectedId"
                :topic-id="selectedId"
                :version="version"
                @changed="onGraphChanged"
                @deleted="onDeleted"
                @select="select"
                @close="clearSelection"
                @ask-ai="chatOpen = true"
                @show-path="ids => (pathIds = ids)"
              />
              <div v-else-if="graph.topics.length" class="hint">
                <BulbOutlined /> Click a topic in the graph to track your progress, see what to learn next, and get its learning path.
              </div>
            </a-space>
          </a-col>
        </a-row>
      </main>

      <footer class="footer">
        GraphMind · Vue 3 · PHP 8 · Neo4j · Groq LLM
      </footer>
    </div>

    <NotesToGraph v-model:open="notesOpen" @imported="onImported" />

    <KnowledgeGraphChat
      :selected-topic="selectedTopic?.name ?? ''"
      :open="chatOpen"
      @update:open="chatOpen = $event"
    />
  </a-config-provider>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import {
  CheckCircleOutlined, ClusterOutlined, ReadOutlined, SearchOutlined, ShareAltOutlined,
  ThunderboltFilled, RightOutlined, BulbOutlined, NodeIndexOutlined, RobotOutlined, RiseOutlined,
} from '@ant-design/icons-vue'
import GraphCanvas from './components/GraphCanvas.vue'
import TopicPanel from './components/TopicPanel.vue'
import AddTopicCard from './components/AddTopicCard.vue'
import ConnectTopicsCard from './components/ConnectTopicsCard.vue'
import KnowledgeGraphChat from './components/KnowledgeGraphChat.vue'
import NotesToGraph from './components/NotesToGraph.vue'
import AnimatedNumber from './components/AnimatedNumber.vue'
import { theme } from './theme'
import { getGraph, errorMessage } from './services/api'

// ── State ──────────────────────────────────────────────────────────────────
const graph      = ref({ topics: [], relations: [] })
const loaded     = ref(false)
const selectedId = ref('')
const searchId   = ref(null)
const pathIds    = ref([])
const chatOpen   = ref(false)
const notesOpen  = ref(false)
const loadError  = ref('')
const version    = ref(0)       // bumped when the graph changes, so the topic panel refreshes
const canvas     = ref(null)
const addCard    = ref(null)
const wakingUp   = ref(false)   // first load is slow: the free backend host is starting up
const glowIds    = ref([])      // topics just added from notes: they pulse for a few seconds
let glowTimer = null

// ── Derived ────────────────────────────────────────────────────────────────
const selectedTopic  = computed(() => graph.value.topics.find(t => t.id === selectedId.value) ?? null)
const topicNames     = computed(() => graph.value.topics.map(t => t.name))
const topicOptions   = computed(() => graph.value.topics.map(t => ({ label: t.name, value: t.id })))
const countStatus    = (s) => graph.value.topics.filter(t => t.status === s).length
const masteryPercent = computed(() =>
  graph.value.topics.length ? Math.round(countStatus('mastered') / graph.value.topics.length * 100) : 0)

const stats = computed(() => [
  { label: 'Topics',      value: graph.value.topics.length,    icon: ClusterOutlined,  bg: 'linear-gradient(135deg,#8b5cf6,#6d28d9)', glow: 'rgba(139,92,246,.5)' },
  { label: 'Connections', value: graph.value.relations.length, icon: ShareAltOutlined, bg: 'linear-gradient(135deg,#3b82f6,#1d4ed8)', glow: 'rgba(59,130,246,.5)' },
  { label: 'Learning',    value: countStatus('learning'),      icon: ReadOutlined,     bg: 'linear-gradient(135deg,#f59e0b,#d97706)', glow: 'rgba(245,158,11,.45)' },
  { label: 'Mastered',    value: countStatus('mastered'),      icon: CheckCircleOutlined, bg: 'linear-gradient(135deg,#22c55e,#15803d)', glow: 'rgba(34,197,94,.45)' },
])

const FEATURES = [
  { icon: ThunderboltFilled, title: 'AI builds the graph', text: 'Paste notes — get topics, categories, difficulty and links.' },
  { icon: NodeIndexOutlined, title: 'Learn in the right order', text: 'Prerequisite-ordered learning paths for any topic.' },
  { icon: RiseOutlined,      title: 'Track your progress', text: 'Mark topics as learning or mastered; see what to learn next.' },
  { icon: RobotOutlined,     title: 'Ask your graph', text: 'An AI assistant that knows your topics and connections.' },
]

// ── Actions ────────────────────────────────────────────────────────────────
async function loadGraph() {
  const slow = setTimeout(() => { wakingUp.value = true }, 3000)
  try {
    graph.value = await getGraph()
    loadError.value = ''
    if (selectedId.value && !selectedTopic.value) clearSelection()
  } catch (err) {
    loadError.value = errorMessage(err, 'Could not load the graph')
  } finally {
    clearTimeout(slow)
    wakingUp.value = false
    loaded.value = true
  }
}

function select(id) {
  selectedId.value = id
  pathIds.value = []
}

function clearSelection() {
  selectedId.value = ''
  pathIds.value = []
}

function findTopic(id) {
  select(id)
  canvas.value?.focusOn(id)
  searchId.value = null
}

function focusAdd() {
  addCard.value?.focus()
}

async function onGraphChanged() {
  await loadGraph()
  version.value++
}

async function onAdded(topic) {
  await loadGraph()
  select(topic.id)
}

async function onImported({ created }) {
  clearSelection()
  await loadGraph()
  glowIds.value = created.map(t => t.id)
  clearTimeout(glowTimer)
  glowTimer = setTimeout(() => { glowIds.value = [] }, 9000)
  setTimeout(() => canvas.value?.fit(), 1600) // after the new topics settle into place
}

async function onDeleted() {
  clearSelection()
  await loadGraph()
}

onMounted(loadGraph)
onUnmounted(() => clearTimeout(glowTimer))
</script>

<style scoped>
.shell { min-height: 100vh; display: flex; flex-direction: column; }

/* Header */
.header {
  position: sticky; top: 0; z-index: 20;
  display: flex; align-items: center; justify-content: space-between; gap: 16px;
  padding: 12px 28px;
  background: rgba(7, 8, 22, 0.65);
  backdrop-filter: blur(16px); -webkit-backdrop-filter: blur(16px);
  border-bottom: 1px solid var(--gm-border);
}
.brand { display: flex; align-items: center; gap: 12px; }
.logo  { width: 40px; height: 40px; border-radius: 12px; box-shadow: var(--gm-glow); }
.brand-name { font-size: 21px; font-weight: 800; letter-spacing: 0.2px; line-height: 1.1; color: #fff; }
.brand-sub  { font-size: 12px; color: var(--gm-muted); }
.header-actions { display: flex; align-items: center; gap: 16px; }
.stack { font-size: 12px; color: var(--gm-muted); padding: 4px 10px; border: 1px solid var(--gm-border); border-radius: 20px; }
.magic-btn {
  border: none; border-radius: 20px; font-weight: 600; color: #fff; height: 36px; padding: 0 18px;
  background: var(--gm-gradient); box-shadow: var(--gm-glow);
}
.magic-btn:hover { color: #fff !important; filter: brightness(1.12); }

.content { flex: 1; width: 100%; max-width: 1600px; margin: 0 auto; padding: 22px 28px; }

/* Stats */
.stats { display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-bottom: 20px; }
.stat {
  display: flex; align-items: center; gap: 14px; padding: 14px 16px;
  background: var(--gm-panel); border: 1px solid var(--gm-border); border-radius: var(--gm-radius);
  backdrop-filter: blur(14px); transition: transform .2s, border-color .2s;
}
.stat:hover { transform: translateY(-2px); border-color: rgba(139, 92, 246, 0.35); }
.stat-icon { width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center; color: #fff; font-size: 19px; flex: none; }
.stat-value { font-size: 26px; font-weight: 800; color: #fff; line-height: 1.05; }
.stat-value.small { font-size: 16px; }
.stat-label { font-size: 12px; color: var(--gm-muted); }
.ring-text  { font-size: 12px; font-weight: 700; color: #fff; }

/* Welcome */
.welcome {
  position: relative; overflow: hidden; text-align: center;
  padding: 56px 24px 40px; margin-bottom: 20px; border-radius: 20px;
  background: linear-gradient(180deg, rgba(139,92,246,0.12), rgba(59,130,246,0.05));
  border: 1px solid var(--gm-border);
}
.welcome h1 { font-size: clamp(28px, 4vw, 46px); font-weight: 800; color: #fff; margin: 0 auto 14px; max-width: 820px; line-height: 1.15; }
.welcome p  { font-size: 16px; color: var(--gm-muted); max-width: 640px; margin: 0 auto 26px; }
.welcome-actions { display: flex; justify-content: center; gap: 12px; flex-wrap: wrap; }
.welcome-orbs span {
  position: absolute; border-radius: 50%; filter: blur(50px); opacity: .55; animation: float 9s ease-in-out infinite;
}
.welcome-orbs span:nth-child(1) { width: 220px; height: 220px; background: #8b5cf6; top: -60px; left: 8%; }
.welcome-orbs span:nth-child(2) { width: 180px; height: 180px; background: #3b82f6; bottom: -70px; right: 10%; animation-delay: -3s; }
.welcome-orbs span:nth-child(3) { width: 120px; height: 120px; background: #22d3ee; top: 30%; right: 30%; opacity: .25; animation-delay: -6s; }
@keyframes float { 50% { transform: translate(20px, 16px) scale(1.08); } }
.welcome > *:not(.welcome-orbs) { position: relative; }
.features { display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px; margin-top: 40px; text-align: left; }
.feature { padding: 16px; border-radius: var(--gm-radius); background: var(--gm-panel-2); border: 1px solid var(--gm-border); }
.feature-icon  { font-size: 20px; color: #a78bfa; }
.feature-title { font-weight: 700; color: #fff; margin-top: 8px; }
.feature-text  { font-size: 13px; color: var(--gm-muted); margin-top: 2px; }

/* "Build from notes" card */
.magic-card {
  position: relative; overflow: hidden; cursor: pointer;
  display: flex; align-items: center; gap: 12px; padding: 16px; border-radius: var(--gm-radius); color: #fff;
  background: radial-gradient(circle at 0% 0%, rgba(139,92,246,0.55) 0%, transparent 60%), linear-gradient(135deg, #1a1446, #24205a);
  border: 1px solid rgba(139, 92, 246, 0.35);
  box-shadow: 0 8px 26px rgba(76, 29, 149, 0.35);
  transition: transform .2s, box-shadow .2s;
}
.magic-card:hover { transform: translateY(-2px); box-shadow: 0 12px 32px rgba(139, 92, 246, 0.45); }
.magic-card::after {
  content: ''; position: absolute; top: 0; left: -60%; width: 40%; height: 100%;
  background: linear-gradient(100deg, transparent, rgba(255,255,255,0.14), transparent);
  animation: shine 3.5s ease-in-out infinite;
}
@keyframes shine { 0%, 60% { left: -60%; } 100% { left: 130%; } }
.magic-card-icon {
  width: 40px; height: 40px; flex: none; border-radius: 12px; display: grid; place-items: center; font-size: 18px;
  background: var(--gm-gradient); box-shadow: var(--gm-glow);
}
.magic-card-title { font-weight: 700; font-size: 14px; }
.magic-card-sub   { font-size: 12px; color: rgba(255,255,255,0.7); margin-top: 2px; }
.magic-card-arrow { margin-left: auto; opacity: 0.7; }

.graph-card { overflow: hidden; }
.hint {
  padding: 14px 18px; border-radius: var(--gm-radius); font-size: 13px; color: var(--gm-muted);
  background: var(--gm-panel-2); border: 1px dashed var(--gm-border);
}
.footer { text-align: center; font-size: 12px; color: rgba(255,255,255,0.3); padding: 18px; }

@media (max-width: 1200px) {
  .stats { grid-template-columns: repeat(3, 1fr); }
  .features { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
  .header { padding: 10px 14px; }
  .brand-sub, .stack { display: none; }
  .content { padding: 14px; }
  .stats { grid-template-columns: repeat(2, 1fr); }
  .features { grid-template-columns: 1fr; }
}
</style>
