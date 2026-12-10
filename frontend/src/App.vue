<template>
  <a-layout style="min-height:100vh; background:#f0f2f5">

    <!-- Header -->
    <a-layout-header class="header">
      <a-space>
        <ApartmentOutlined style="font-size:26px; color:#40a9ff" />
        <a-typography-title :level="4" style="color:#fff; margin:0; letter-spacing:1px">GraphMind</a-typography-title>
        <a-tag color="blue" style="margin-left:8px">Neo4j · Groq AI</a-tag>
      </a-space>
      <a-typography-text style="color:#8c8c8c; font-size:12px">Your learning, as a knowledge graph</a-typography-text>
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
  SearchOutlined, ShareAltOutlined,
} from '@ant-design/icons-vue'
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

async function onDeleted() {
  clearSelection()
  await loadGraph()
}

onMounted(loadGraph)

const howToUse = [
  { title: 'Add topics',          description: 'Type a topic (e.g. JavaScript, React) and click Add. Use "AI: suggest" for ideas.', status: 'process' },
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
</style>
