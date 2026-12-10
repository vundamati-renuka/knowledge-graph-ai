<template>
  <a-layout style="min-height:100vh; background:#f0f2f5">

    <!-- Header -->
    <a-layout-header class="header">
      <a-space>
        <ApartmentOutlined style="font-size:26px; color:#40a9ff" />
        <a-typography-title :level="4" style="color:#fff; margin:0; letter-spacing:1px">GraphMind</a-typography-title>
        <a-tag color="blue" style="margin-left:8px">Neo4j · Groq AI</a-tag>
      </a-space>
      <a-space :size="16">
        <a-typography-text class="tagline" style="color:#8c8c8c; font-size:12px">Your learning, as a knowledge graph</a-typography-text>
        <a-button class="magic-btn" @click="notesOpen = true">
          <template #icon><ThunderboltFilled /></template>Notes → Graph
        </a-button>
      </a-space>
    </a-layout-header>

    <a-layout-content style="padding:20px 24px">

      <!-- Stats -->
      <a-row :gutter="16" style="margin-bottom:16px">
        <a-col :xs="12" :md="6" v-for="s in stats" :key="s.label">
          <a-card size="small" class="card" style="margin-bottom:8px">
            <a-space>
              <component :is="s.icon" :style="{ fontSize: '22px', color: s.color }" />
              <div>
                <div :style="{ fontSize: '22px', fontWeight: 700, color: s.color, lineHeight: 1 }">{{ s.value }}</div>
                <div style="font-size:12px; color:#8c8c8c">{{ s.label }}</div>
              </div>
            </a-space>
          </a-card>
        </a-col>
      </a-row>

      <a-alert v-if="loadError" type="error" :message="loadError" show-icon style="margin-bottom:16px">
        <template #action><a-button size="small" @click="loadGraph">Retry</a-button></template>
      </a-alert>

      <a-row :gutter="20">
        <!-- Left: add & connect -->
        <a-col :xs="24" :lg="7">
          <a-space direction="vertical" :size="12" style="width:100%">
            <div class="magic-card" @click="notesOpen = true">
              <div class="magic-card-icon"><ThunderboltFilled /></div>
              <div>
                <div class="magic-card-title">Build from your notes</div>
                <div class="magic-card-sub">Paste a syllabus or roadmap — AI turns it into connected topics in seconds.</div>
              </div>
              <RightOutlined class="magic-card-arrow" />
            </div>

            <AddTopicCard :existing-names="topicNames" :selected-name="selectedTopic?.name ?? ''" @added="onAdded" />
            <ConnectTopicsCard :topics="graph.topics" :selected-id="selectedId" @connected="onGraphChanged" />

            <a-card v-if="graph.topics.length === 0 && !loadError" title="How to use GraphMind" size="small" class="card">
              <a-steps direction="vertical" size="small" :items="howToUse" />
            </a-card>
          </a-space>
        </a-col>

        <!-- Right: graph + selected topic -->
        <a-col :xs="24" :lg="17">
          <a-space direction="vertical" :size="12" style="width:100%">
            <a-card class="card" :body-style="{ padding: 0 }">
              <template #title>
                <a-space><ClusterOutlined style="color:#1677ff" /><span>Knowledge Graph</span></a-space>
              </template>
              <template #extra>
                <a-select
                  v-model:value="searchId"
                  :options="topicOptions"
                  show-search
                  allow-clear
                  option-filter-prop="label"
                  placeholder="Find a topic…"
                  style="width:200px"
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
            <a-card v-else-if="graph.topics.length" size="small" class="card">
              <a-typography-text type="secondary">
                💡 Click a topic in the graph to track your progress, see what to learn next, and get its learning path.
              </a-typography-text>
            </a-card>
          </a-space>
        </a-col>
      </a-row>
    </a-layout-content>
  </a-layout>

  <NotesToGraph v-model:open="notesOpen" @imported="onImported" />

  <KnowledgeGraphChat
    :selected-topic="selectedTopic?.name ?? ''"
    :open="chatOpen"
    @update:open="chatOpen = $event"
  />
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import {
  ApartmentOutlined, CheckCircleOutlined, ClusterOutlined, ReadOutlined,
  SearchOutlined, ShareAltOutlined, ThunderboltFilled, RightOutlined,
} from '@ant-design/icons-vue'
import NotesToGraph from './components/NotesToGraph.vue'
import GraphCanvas from './components/GraphCanvas.vue'
import TopicPanel from './components/TopicPanel.vue'
import AddTopicCard from './components/AddTopicCard.vue'
import ConnectTopicsCard from './components/ConnectTopicsCard.vue'
import KnowledgeGraphChat from './components/KnowledgeGraphChat.vue'
import { STATUSES } from './constants'
import { getGraph, errorMessage } from './services/api'

// ── State ──────────────────────────────────────────────────────────────────
const graph      = ref({ topics: [], relations: [] })
const selectedId = ref('')
const searchId   = ref(null)
const pathIds    = ref([])
const chatOpen   = ref(false)
const loadError  = ref('')
const version    = ref(0)       // bumped when the graph changes, so the topic panel refreshes
const canvas     = ref(null)
const notesOpen  = ref(false)
const glowIds    = ref([])      // topics just added from notes: they pulse for a few seconds
let glowTimer = null

// ── Derived ────────────────────────────────────────────────────────────────
const selectedTopic = computed(() => graph.value.topics.find(t => t.id === selectedId.value) ?? null)
const topicNames    = computed(() => graph.value.topics.map(t => t.name))
const topicOptions  = computed(() => graph.value.topics.map(t => ({ label: t.name, value: t.id })))
const countStatus   = (s) => graph.value.topics.filter(t => t.status === s).length

const stats = computed(() => [
  { label: 'Topics',      value: graph.value.topics.length,    icon: ClusterOutlined,     color: '#1677ff' },
  { label: 'Connections', value: graph.value.relations.length, icon: ShareAltOutlined,    color: '#52c41a' },
  { label: 'Learning',    value: countStatus('learning'),      icon: ReadOutlined,        color: '#faad14' },
  { label: 'Mastered',    value: countStatus('mastered'),      icon: CheckCircleOutlined, color: STATUSES.mastered.color },
])

// ── Actions ────────────────────────────────────────────────────────────────
async function loadGraph() {
  try {
    graph.value = await getGraph()
    loadError.value = ''
    if (selectedId.value && !selectedTopic.value) clearSelection()
  } catch (err) {
    loadError.value = errorMessage(err, 'Could not load the graph')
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

const howToUse = [
  { title: 'Start from notes',    description: 'Click "Build from your notes" and paste a syllabus or roadmap — or add topics one by one below.', status: 'process' },
  { title: 'Connect them',        description: 'Pick a type, e.g. JavaScript "must be learned before" React.', status: 'wait' },
  { title: 'Track your progress', description: 'Click a topic and mark it Learning or Mastered — it is saved.', status: 'wait' },
  { title: 'Follow the path',     description: 'Open "Learning path" to see what to learn first, in order.', status: 'wait' },
]
</script>

<style scoped>
.header {
  background: linear-gradient(135deg, #0f0c29, #302b63, #24243e);
  display: flex; align-items: center; justify-content: space-between;
  padding: 0 32px; box-shadow: 0 2px 8px rgba(0,0,0,0.3);
}
.card { border-radius: 10px; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }

.magic-btn {
  border: none; border-radius: 18px; font-weight: 600; color: #fff;
  background: linear-gradient(135deg, #9254de, #1677ff);
  box-shadow: 0 0 18px rgba(146, 84, 222, 0.55);
}
.magic-btn:hover { color: #fff !important; filter: brightness(1.12); }

.magic-card {
  position: relative; overflow: hidden; cursor: pointer;
  display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 12px; color: #fff;
  background: radial-gradient(circle at 0% 0%, #6d3bbf 0%, transparent 60%), linear-gradient(135deg, #1a1446, #302b63);
  box-shadow: 0 6px 20px rgba(48, 43, 99, 0.35);
  transition: transform .2s, box-shadow .2s;
}
.magic-card:hover { transform: translateY(-2px); box-shadow: 0 10px 28px rgba(114, 46, 209, 0.45); }
.magic-card::after { /* moving shine */
  content: ''; position: absolute; top: 0; left: -60%; width: 40%; height: 100%;
  background: linear-gradient(100deg, transparent, rgba(255,255,255,0.14), transparent);
  animation: shine 3.5s ease-in-out infinite;
}
@keyframes shine { 0%, 60% { left: -60%; } 100% { left: 130%; } }
.magic-card-icon {
  width: 38px; height: 38px; flex: none; border-radius: 10px; display: grid; place-items: center; font-size: 18px;
  background: linear-gradient(135deg, #9254de, #1677ff); box-shadow: 0 0 16px rgba(146, 84, 222, 0.7);
}
.magic-card-title { font-weight: 700; font-size: 14px; }
.magic-card-sub   { font-size: 12px; color: rgba(255,255,255,0.7); margin-top: 2px; }
.magic-card-arrow { margin-left: auto; opacity: 0.7; }
@media (max-width: 768px) { .tagline { display: none; } }
</style>
