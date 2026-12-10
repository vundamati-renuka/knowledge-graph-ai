<template>
  <a-layout style="min-height:100vh; background:#f0f2f5">

    <!-- Header -->
    <a-layout-header :style="headerStyle">
      <a-space>
        <ApartmentOutlined style="font-size:26px; color:#40a9ff" />
        <a-typography-title :level="4" style="color:#fff; margin:0; letter-spacing:1px">
          GraphMind
        </a-typography-title>
        <a-tag color="blue" style="margin-left:8px">Powered by Groq AI</a-tag>
      </a-space>
      <a-typography-text style="color:#8c8c8c; font-size:12px">
        Click any node to explore with AI
      </a-typography-text>
    </a-layout-header>

    <a-layout-content style="padding:20px 24px">

      <!-- Stats Bar -->
      <a-row :gutter="16" style="margin-bottom:16px">
        <a-col :span="8" v-for="s in stats" :key="s.label">
          <a-card size="small" :style="statCardStyle">
            <a-space>
              <component :is="s.icon" :style="{ fontSize:'22px', color:s.color }" />
              <div>
                <div :style="{ fontSize:'22px', fontWeight:700, color:s.color, lineHeight:1 }">{{ s.value }}</div>
                <div style="font-size:12px; color:#8c8c8c">{{ s.label }}</div>
              </div>
            </a-space>
          </a-card>
        </a-col>
      </a-row>

      <a-row :gutter="20">

        <!-- Left Sidebar -->
        <a-col :xs="24" :lg="7">
          <a-space direction="vertical" :size="12" style="width:100%">

            <!-- Add Topic -->
            <a-card size="small" :style="cardStyle">
              <template #title>
                <a-space><PlusOutlined style="color:#1677ff" /><span>Add Topic</span></a-space>
              </template>
              <a-space-compact style="width:100%">
                <a-input
                  v-model:value="topic"
                  placeholder="e.g. Vue, PHP, Neo4j…"
                  @press-enter="handleAdd"
                  @change="error = ''"
                >
                  <template #prefix><BulbOutlined style="color:#bfbfbf" /></template>
                </a-input>
                <a-button type="primary" @click="handleAdd">
                  <template #icon><PlusOutlined /></template>Add
                </a-button>
              </a-space-compact>
              <a-space style="margin-top:8px; flex-wrap:wrap" :size="4">
                <a-button size="small" @click="handleSearch"><template #icon><SearchOutlined /></template>Find in Graph</a-button>
                <a-button size="small" @click="handlePath"><template #icon><ApartmentOutlined /></template>Learning Path</a-button>
                <a-button size="small" @click="handleRec"><template #icon><ThunderboltOutlined /></template>Recommend</a-button>
                <a-button size="small" @click="loadGraph">Refresh Graph</a-button>
              </a-space>
            </a-card>

            <!-- Connect Topics -->
            <a-card size="small" :style="cardStyle">
              <template #title>
                <a-space><ShareAltOutlined style="color:#52c41a" /><span>Connect Topics</span></a-space>
              </template>
              <a-space direction="vertical" style="width:100%" :size="8">
                <a-select
                  v-model:value="topic1"
                  placeholder="From topic"
                  style="width:100%"
                  :options="topicSelectOptions"
                  show-search
                  option-filter-prop="label"
                  @click="loadTopics"
                />
                <a-select
                  v-model:value="topic2"
                  placeholder="To topic"
                  style="width:100%"
                  :options="topicSelectOptions"
                  show-search
                  option-filter-prop="label"
                />
                <a-button type="primary" block @click="handleConnect">
                  <template #icon><ShareAltOutlined /></template>Connect
                </a-button>
              </a-space>
            </a-card>

            <!-- Delete Topics -->
            <a-card v-if="topics.length > 0" size="small" :style="cardStyle">
              <template #title>
                <a-space><DeleteOutlined style="color:#ff4d4f" /><span>Delete Topic</span></a-space>
              </template>
              <a-space direction="vertical" style="width:100%" :size="4">
                <div
                  v-for="t in topics" :key="t.id"
                  style="display:flex; justify-content:space-between; align-items:center; padding:4px 0; border-bottom:1px solid #f5f5f5"
                >
                  <a-typography-text style="font-size:13px">{{ t.name }}</a-typography-text>
                  <a-popconfirm
                    :title="`Delete &quot;${t.name}&quot;?`"
                    description="This will remove it from the graph."
                    ok-text="Delete"
                    cancel-text="Cancel"
                    :ok-button-props="{ danger: true }"
                    @confirm="handleDelete(t.id, t.name)"
                  >
                    <a-button size="small" danger type="text">
                      <template #icon><DeleteOutlined /></template>
                    </a-button>
                  </a-popconfirm>
                </div>
              </a-space>
            </a-card>

            <a-alert v-if="error" type="error" :message="error" show-icon closable @close="error = ''" />

            <!-- Explored Topics -->
            <a-card v-if="learnedTopics.length > 0" size="small" :style="cardStyle">
              <template #title>
                <a-space><CheckCircleOutlined style="color:#fa8c16" /><span>Explored Topics</span></a-space>
              </template>
              <a-space wrap :size="4">
                <a-tag v-for="t in learnedTopics" :key="t" color="orange" style="border-radius:12px">{{ t }}</a-tag>
              </a-space>
            </a-card>

            <!-- Learning Path -->
            <a-card v-if="path.length > 0" size="small" :style="cardStyle">
              <template #title>
                <a-space><ApartmentOutlined style="color:#1677ff" /><span>Learning Path</span></a-space>
              </template>
              <a-steps direction="vertical" size="small" :current="path.length"
                :items="path.map(p => ({ title: p, status: 'finish' }))" />
            </a-card>

            <!-- Recommendations -->
            <a-card v-if="rec.length > 0" size="small" :style="cardStyle">
              <template #title>
                <a-space><ThunderboltOutlined style="color:#722ed1" /><span>Recommended Next</span></a-space>
              </template>
              <a-space wrap :size="4">
                <a-tag
                  v-for="(r, i) in rec" :key="i"
                  color="purple"
                  style="border-radius:12px; cursor:pointer"
                  @click="topic = r"
                >{{ r }}</a-tag>
              </a-space>
            </a-card>

          </a-space>
        </a-col>

        <!-- Main Graph Area -->
        <a-col :xs="24" :lg="17">
          <a-space direction="vertical" :size="12" style="width:100%">

            <!-- Graph Card -->
            <a-card :style="cardStyle" :body-style="{ padding: 0 }">
              <template #title>
                <a-space>
                  <ClusterOutlined style="color:#1677ff" />
                  <span>Knowledge Graph</span>
                  <a-typography-text v-if="graphData.nodes.length === 0" type="secondary" style="font-size:12px; font-weight:400">
                    — Add topics and click "Refresh Graph" to visualize
                  </a-typography-text>
                </a-space>
              </template>
              <template #extra>
                <a-typography-text type="secondary" style="font-size:12px">💡 Click a node to explore with AI</a-typography-text>
              </template>

              <div ref="graphContainer" :style="graphAreaStyle">
                <div v-show="graphData.nodes.length === 0" :style="emptyGraphStyle">
                  <ClusterOutlined style="font-size:48px; color:#303060; margin-bottom:12px" />
                  <a-typography-text style="color:#606080">No topics yet. Add some topics to get started!</a-typography-text>
                </div>
                <div ref="graphMount" v-show="graphData.nodes.length > 0" style="height:460px"></div>
              </div>
            </a-card>

            <!-- Selected Topic Panel -->
            <a-card v-if="selectedTopic" :style="{ ...cardStyle, borderLeft:'4px solid #1677ff' }" size="small">
              <a-row :gutter="16" align="middle">
                <a-col flex="auto">
                  <a-space align="center">
                    <a-badge status="processing" />
                    <a-typography-text strong style="font-size:15px">Exploring: </a-typography-text>
                    <a-tag color="blue" style="font-size:14px; padding:2px 10px; border-radius:12px">{{ selectedTopic }}</a-tag>
                  </a-space>
                  <div v-if="nodeRecommendations.length > 0" style="margin-top:8px">
                    <a-typography-text type="secondary" style="font-size:12px">Graph neighbors: </a-typography-text>
                    <a-space wrap :size="4" style="margin-top:4px">
                      <a-tag
                        v-for="(r, i) in nodeRecommendations" :key="i"
                        color="geekblue"
                        style="border-radius:12px; cursor:pointer"
                        @click="topic = r"
                      >{{ r }}</a-tag>
                    </a-space>
                  </div>
                </a-col>
                <a-col>
                  <a-button type="primary" :loading="loadingAI" @click="chatOpen = true">
                    <template #icon><BulbOutlined /></template>Ask AI about this
                  </a-button>
                </a-col>
              </a-row>
            </a-card>

            <!-- How to use -->
            <a-card v-if="graphData.nodes.length === 0" title="How to use this app" :style="cardStyle" size="small">
              <a-steps direction="vertical" size="small" :items="howToUse" />
            </a-card>

          </a-space>
        </a-col>
      </a-row>
    </a-layout-content>
  </a-layout>

  <KnowledgeGraphChat
    :selected-topic="selectedTopic"
    :open="chatOpen"
    @update:open="chatOpen = $event"
  />
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, nextTick, watch } from 'vue'
import { message } from 'ant-design-vue'
import {
  ApartmentOutlined, BulbOutlined, CheckCircleOutlined, ClusterOutlined,
  DeleteOutlined, PlusOutlined, SearchOutlined, ShareAltOutlined, ThunderboltOutlined,
} from '@ant-design/icons-vue'
import ForceGraph from 'force-graph'
import KnowledgeGraphChat from './components/KnowledgeGraphChat.vue'
import { addTopic, getGraph, connectTopics, getPath, recommend, aiRecommend, deleteTopic } from './services/api'

// ── State ──────────────────────────────────────────────────────────────────
const graphData        = reactive({ nodes: [], links: [] })
const topics           = ref([])
const selectedTopic    = ref('')
const learnedTopics    = ref([])
const nodeRecommendations = ref([])
const highlightNodes   = ref(new Set())
const highlightLinks   = ref(new Set())
const searchNode       = ref(null)
const topic            = ref('')
const topic1           = ref(null)
const topic2           = ref(null)
const path             = ref([])
const rec              = ref([])
const error            = ref('')
const chatOpen         = ref(false)
const loadingAI        = ref(false)
const graphWidth       = ref(600)
const graphContainer   = ref(null)
const graphMount       = ref(null)
let   fg               = null
let   ro               = null

// ── Computed ───────────────────────────────────────────────────────────────
const topicSelectOptions = computed(() =>
  topics.value.map(t => ({ label: t.name, value: t.id }))
)

const stats = computed(() => [
  { label: 'Topics',      value: graphData.nodes.length, icon: ClusterOutlined,      color: '#1677ff' },
  { label: 'Connections', value: graphData.links.length,  icon: ShareAltOutlined,     color: '#52c41a' },
  { label: 'Learned',     value: learnedTopics.value.length, icon: CheckCircleOutlined, color: '#fa8c16' },
])

// ── Graph init ─────────────────────────────────────────────────────────────
function initForceGraph() {
  if (!graphMount.value || fg) return
  fg = ForceGraph()(graphMount.value)
    .width(graphWidth.value)
    .height(460)
    .backgroundColor('transparent')
    .nodeRelSize(7)
    .linkDirectionalArrowLength(5)
    .linkDirectionalArrowRelPos(1)
    .onNodeClick(handleNodeClick)
    .onBackgroundClick(() => {
      highlightNodes.value = new Set()
      highlightLinks.value = new Set()
      searchNode.value = null
    })
    .linkColor(link => highlightLinks.value.has(link) ? '#40a9ff' : 'rgba(255,255,255,0.15)')
    .nodeCanvasObject((node, ctx, gs) => drawNode(node, ctx, gs))
    .nodeCanvasObjectMode(() => 'replace')
}

// Push new data into ForceGraph whenever graphData changes
watch(
  () => ({ nodes: [...graphData.nodes], links: [...graphData.links] }),
  (val) => {
    if (!fg) initForceGraph()
    fg?.graphData(val)
  },
  { deep: true }
)

watch(graphWidth, (w) => fg?.width(w))

onMounted(async () => {
  await nextTick()
  initForceGraph()
  loadGraph()
  ro = new ResizeObserver(() => {
    if (graphContainer.value) graphWidth.value = graphContainer.value.offsetWidth - 2
  })
  if (graphContainer.value) ro.observe(graphContainer.value)
})

onUnmounted(() => { ro?.disconnect(); fg?._destructor?.() })

// ── Draw node ─────────────────────────────────────────────────────────────
function drawNode(node, ctx, gs) {
  const isSelected    = node.id === selectedTopic.value
  const isSearch      = node.id === searchNode.value
  const isHighlighted = highlightNodes.value.has(node)
  const size = isSelected || isSearch ? 9 : isHighlighted ? 7 : 5

  const color = isSearch ? '#ff7f0e'
    : isSelected ? '#40a9ff'
    : isHighlighted ? '#73d13d'
    : highlightNodes.value.size > 0 ? 'rgba(255,255,255,0.15)'
    : '#52c4f0'

  if (isSelected || isSearch) {
    ctx.beginPath()
    ctx.arc(node.x, node.y, size + 5, 0, 2 * Math.PI)
    ctx.fillStyle = isSearch ? 'rgba(255,127,14,0.2)' : 'rgba(64,169,255,0.2)'
    ctx.fill()
  }
  ctx.beginPath()
  ctx.arc(node.x, node.y, size, 0, 2 * Math.PI)
  ctx.fillStyle = color
  ctx.fill()

  const fontSize = Math.max(11 / gs, 3)
  ctx.font = `${isSelected ? 'bold ' : ''}${fontSize}px Inter, sans-serif`
  ctx.fillStyle = isSelected || isSearch ? '#fff' : isHighlighted ? '#d9f7be' : 'rgba(255,255,255,0.7)'
  ctx.textAlign = 'left'
  ctx.fillText(node.id, node.x + size + 3, node.y + fontSize / 3)
}

// ── Handlers ──────────────────────────────────────────────────────────────
async function loadGraph() {
  try {
    const res  = await getGraph()
    const data = res.data
    topics.value = data
    const nodes = [], links = []
    data.forEach(t => {
      if (!t.name) return
      nodes.push({ id: t.name, _id: t.id })
      ;(t.relatedTopics || []).forEach(r => {
        if (!r.name) return
        nodes.push({ id: r.name })
        links.push({ source: t.name, target: r.name })
      })
    })
    graphData.nodes = [...new Map(nodes.map(n => [n.id, n])).values()]
    graphData.links = links
    error.value = ''
  } catch {
    error.value = 'Could not load graph. Is the backend running?'
  }
}

const loadTopics = loadGraph

async function handleAdd() {
  if (!topic.value.trim()) { error.value = 'Enter a valid topic name'; return }
  if (topics.value.some(t => t.name?.toLowerCase() === topic.value.toLowerCase())) {
    error.value = 'Topic already exists'; return
  }
  try {
    error.value = ''
    await addTopic({ name: topic.value })
    message.success(`"${topic.value}" added to graph`)
    topic.value = ''
    loadGraph()
  } catch (err) {
    error.value = err.response?.data?.error || err.response?.data || 'Failed to add topic'
  }
}

async function handleConnect() {
  if (!topic1.value || !topic2.value || topic1.value === topic2.value) {
    message.warning('Select two different topics'); return
  }
  await connectTopics(topic1.value, topic2.value)
  const t1n = topics.value.find(t => t.id === topic1.value)?.name || topic1.value
  const t2n = topics.value.find(t => t.id === topic2.value)?.name || topic2.value
  message.success(`Connected "${t1n}" → "${t2n}"`)
  loadGraph()
  topic1.value = null; topic2.value = null
}

function handleSearch() {
  const node = graphData.nodes.find(n => n.id.toLowerCase() === topic.value.toLowerCase())
  if (!node) { error.value = 'Topic not found in graph'; return }
  error.value     = ''
  searchNode.value = node.id
  fg?.centerAt(node.x, node.y, 800)
  fg?.zoom(4, 800)
}

async function handleDelete(id, name) {
  try {
    await deleteTopic(id)
    message.success(`"${name}" deleted`)
    if (selectedTopic.value === name) selectedTopic.value = ''
    learnedTopics.value = learnedTopics.value.filter(t => t !== name)
    loadGraph()
  } catch (err) {
    message.error(err.response?.data?.error || 'Failed to delete topic')
  }
}

async function handlePath() {
  if (!topic.value.trim()) { error.value = 'Enter a topic first'; return }
  const res = await getPath(topic.value); path.value = res.data
}

async function handleRec() {
  if (!topic.value.trim()) { error.value = 'Enter a topic first'; return }
  const res = await recommend(topic.value, learnedTopics.value); rec.value = res.data
}

async function handleNodeClick(node) {
  const newH = new Set([node])
  const newL = new Set()
  graphData.links.forEach(link => {
    const src = link.source?.id ?? link.source
    const tgt = link.target?.id ?? link.target
    if (src === node.id || tgt === node.id) {
      newL.add(link)
      newH.add(link.source); newH.add(link.target)
    }
  })
  highlightNodes.value = newH
  highlightLinks.value = newL
  selectedTopic.value  = node.id
  searchNode.value     = null
  chatOpen.value       = true

  const updatedLearned = [...new Set([...learnedTopics.value, node.id])]
  learnedTopics.value  = updatedLearned

  try {
    loadingAI.value          = true
    nodeRecommendations.value = []
    const [recRes, aiRes]    = await Promise.all([
      recommend(node.id, updatedLearned),
      aiRecommend(node.id),
    ])
    nodeRecommendations.value = recRes.data
  } catch (e) {
    console.error('Node click error', e)
  } finally {
    loadingAI.value = false
  }
}

// ── Styles ─────────────────────────────────────────────────────────────────
const headerStyle = {
  background: 'linear-gradient(135deg, #0f0c29, #302b63, #24243e)',
  display: 'flex', alignItems: 'center', justifyContent: 'space-between',
  padding: '0 32px', boxShadow: '0 2px 8px rgba(0,0,0,0.3)',
}
const cardStyle    = { borderRadius: '10px', boxShadow: '0 1px 4px rgba(0,0,0,0.08)' }
const statCardStyle = { ...cardStyle, textAlign: 'center' }
const graphAreaStyle = {
  height: '460px',
  background: 'linear-gradient(135deg, #0f0c29 0%, #1a1a4e 100%)',
  borderRadius: '0 0 10px 10px',
  overflow: 'hidden',
}
const emptyGraphStyle = {
  display: 'flex', flexDirection: 'column', alignItems: 'center',
  justifyContent: 'center', height: '100%', color: '#8c8c8c',
}
const howToUse = [
  { title: 'Add Topics', description: 'Type topic names (e.g. Vue, PHP, Neo4j) and click Add', status: 'process' },
  { title: 'Connect Topics', description: "Use 'Connect Topics' to create relationships between them", status: 'wait' },
  { title: 'Explore the Graph', description: "Click 'Refresh Graph' to visualize your knowledge map", status: 'wait' },
  { title: 'Click Any Node', description: 'Click a node to get AI suggestions and open the AI chat', status: 'wait' },
  { title: 'Chat with AI', description: 'Ask the AI anything — it knows your selected topic context', status: 'wait' },
]
</script>
