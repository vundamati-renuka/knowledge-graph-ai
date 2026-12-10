<template>
  <a-card :style="{ borderRadius: '10px', borderLeft: `4px solid ${statusInfo.color}` }" size="small" :loading="!topic">
    <template v-if="topic">
      <!-- Header: name + progress -->
      <div class="header">
        <a-space align="center" wrap>
          <a-typography-title :level="5" style="margin:0">{{ topic.name }}</a-typography-title>
          <a-tag v-if="topic.category" color="purple">{{ topic.category }}</a-tag>
          <a-rate v-if="topic.difficulty" :value="topic.difficulty" disabled :count="5" style="font-size:12px" />
        </a-space>
        <a-space>
          <a-segmented
            :value="topic.status"
            :options="statusOptions"
            :disabled="saving"
            @change="setStatus"
          />
          <a-button type="primary" @click="$emit('ask-ai', topic.name)">
            <template #icon><RobotOutlined /></template>Ask AI
          </a-button>
          <a-button type="text" @click="$emit('close')"><CloseOutlined /></a-button>
        </a-space>
      </div>

      <a-tabs v-model:activeKey="tab" size="small">
        <!-- What next -->
        <a-tab-pane key="next" tab="What next">
          <a-typography-text type="secondary" style="font-size:12px">From your graph</a-typography-text>
          <div v-if="recommendations.length" class="rec-list">
            <a-tag
              v-for="r in recommendations" :key="r.topic.id"
              :color="STATUSES[r.topic.status]?.tag"
              style="cursor:pointer; border-radius:12px"
              @click="$emit('select', r.topic.id)"
            >{{ r.topic.name }} <span style="opacity:.65">· {{ r.reason }}</span></a-tag>
          </div>
          <a-typography-paragraph v-else type="secondary" style="font-size:13px; margin:6px 0 0">
            Nothing new connected to this topic. Add connections or ask the AI for ideas.
          </a-typography-paragraph>

          <a-divider style="margin:12px 0" />
          <a-typography-text type="secondary" style="font-size:12px">AI learning suggestion</a-typography-text>
          <a-skeleton v-if="aiLoading" active :paragraph="{ rows: 2 }" :title="false" style="margin-top:4px" />
          <div v-else-if="aiText" class="ai-text" v-html="renderMarkdown(aiText)" />
          <a-typography-text v-else-if="aiError" type="danger" style="display:block; font-size:12px">{{ aiError }}</a-typography-text>
        </a-tab-pane>

        <!-- Learning path -->
        <a-tab-pane key="path" tab="Learning path">
          <a-spin :spinning="pathLoading">
            <template v-if="path">
              <a-typography-paragraph style="font-size:13px; margin-bottom:8px">
                To learn <strong>{{ topic.name }}</strong>, follow these {{ path.total }} step(s) in order.
                <a-tag color="green" style="margin-left:4px">{{ path.mastered }}/{{ path.total }} mastered</a-tag>
              </a-typography-paragraph>
              <a-progress :percent="Math.round(path.mastered / path.total * 100)" size="small" :stroke-color="STATUSES.mastered.color" />
              <a-steps direction="vertical" size="small" :current="-1" :items="pathItems" style="margin-top:8px" />
              <a-alert
                v-if="path.total === 1"
                type="info" show-icon style="margin-top:8px"
                message='No prerequisites yet. Connect topics with "Prerequisite" to build a learning order.'
              />
            </template>
            <a-alert v-else-if="pathError" type="error" :message="pathError" show-icon />
          </a-spin>
        </a-tab-pane>

        <!-- Connections -->
        <a-tab-pane key="connections" :tab="`Connections (${topic.connections.length})`">
          <a-empty v-if="!topic.connections.length" description="No connections yet" :image="simpleImage" />
          <a-list v-else size="small" :data-source="topic.connections">
            <template #renderItem="{ item }">
              <a-list-item>
                <span>
                  <template v-if="item.direction === 'out'">
                    <strong>{{ topic.name }}</strong>
                    <span class="rel-label" :style="{ color: relColor(item.type) }">{{ RELATIONS[item.type]?.label }}</span>
                    <a @click="$emit('select', item.topic.id)">{{ item.topic.name }}</a>
                  </template>
                  <template v-else>
                    <a @click="$emit('select', item.topic.id)">{{ item.topic.name }}</a>
                    <span class="rel-label" :style="{ color: relColor(item.type) }">{{ RELATIONS[item.type]?.label }}</span>
                    <strong>{{ topic.name }}</strong>
                  </template>
                </span>
                <template #actions>
                  <a-popconfirm title="Remove this connection?" ok-text="Remove" :ok-button-props="{ danger: true }" @confirm="removeConnection(item)">
                    <a-button size="small" type="text" danger><DisconnectOutlined /></a-button>
                  </a-popconfirm>
                </template>
              </a-list-item>
            </template>
          </a-list>
        </a-tab-pane>

        <!-- Details & notes -->
        <a-tab-pane key="details" tab="Details & notes">
          <a-form layout="vertical" size="small">
            <a-row :gutter="12">
              <a-col :span="12">
                <a-form-item label="Name"><a-input v-model:value="form.name" :maxlength="100" /></a-form-item>
              </a-col>
              <a-col :span="12">
                <a-form-item label="Category"><a-input v-model:value="form.category" placeholder="e.g. Frontend" :maxlength="50" /></a-form-item>
              </a-col>
            </a-row>
            <a-form-item label="Difficulty">
              <a-rate v-model:value="form.difficulty" :count="5" allow-clear />
            </a-form-item>
            <a-form-item label="Description">
              <a-textarea v-model:value="form.description" :rows="2" :maxlength="500" show-count placeholder="What is this topic about?" />
            </a-form-item>
            <a-form-item label="My notes">
              <a-textarea v-model:value="form.notes" :rows="4" :maxlength="5000" placeholder="Links, key points, what you built…" />
            </a-form-item>
            <a-space>
              <a-button type="primary" :loading="saving" :disabled="!dirty" @click="saveDetails">Save</a-button>
              <a-popconfirm
                :title="`Delete &quot;${topic.name}&quot;?`"
                description="This also removes all its connections."
                ok-text="Delete" :ok-button-props="{ danger: true }"
                @confirm="remove"
              >
                <a-button danger><template #icon><DeleteOutlined /></template>Delete topic</a-button>
              </a-popconfirm>
            </a-space>
          </a-form>
        </a-tab-pane>
      </a-tabs>
    </template>
  </a-card>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue'
import { message, Empty } from 'ant-design-vue'
import { RobotOutlined, CloseOutlined, DeleteOutlined, DisconnectOutlined } from '@ant-design/icons-vue'
import { STATUSES, RELATIONS } from '../constants'
import {
  getTopic, updateTopic, deleteTopic, disconnectTopics,
  getLearningPath, getRecommendations, aiSuggestion, errorMessage,
} from '../services/api'
import { renderMarkdown } from '../utils/markdown'

const props = defineProps({
  topicId: { type: String, required: true },
  version: { type: Number, default: 0 }, // bump to force a reload after graph changes elsewhere
})
const emit = defineEmits(['changed', 'deleted', 'select', 'close', 'ask-ai', 'show-path'])

const simpleImage   = Empty.PRESENTED_IMAGE_SIMPLE
const statusOptions = Object.entries(STATUSES).map(([value, s]) => ({ value, label: s.label }))

const topic           = ref(null)
const recommendations = ref([])
const path            = ref(null)
const pathError       = ref('')
const pathLoading     = ref(false)
const aiText          = ref('')
const aiError         = ref('')
const aiLoading       = ref(false)
const saving          = ref(false)
const tab             = ref('next')
const form            = reactive({ name: '', category: '', difficulty: 0, description: '', notes: '' })

const statusInfo = computed(() => STATUSES[topic.value?.status] ?? STATUSES.not_started)
const relColor   = (type) => (type === 'RELATED_TO' ? '#8c8c8c' : RELATIONS[type]?.color)

const dirty = computed(() => topic.value && (
  form.name !== topic.value.name
  || form.category !== (topic.value.category ?? '')
  || form.difficulty !== (topic.value.difficulty ?? 0)
  || form.description !== (topic.value.description ?? '')
  || form.notes !== (topic.value.notes ?? '')
))

const pathItems = computed(() => (path.value?.steps ?? []).map((s) => {
  const st = s.topic.status
  const description = st === 'mastered' ? 'Mastered'
    : st === 'learning' ? 'Learning now'
    : s.ready ? 'Ready to start'
    : 'Finish the earlier steps first'
  return {
    title: s.topic.name,
    description,
    status: st === 'mastered' ? 'finish' : st === 'learning' ? 'process' : 'wait',
  }
}))

function fillForm(t) {
  Object.assign(form, {
    name: t.name, category: t.category ?? '', difficulty: t.difficulty ?? 0,
    description: t.description ?? '', notes: t.notes ?? '',
  })
}

async function loadTopic() {
  try {
    const [t, recs] = await Promise.all([getTopic(props.topicId), getRecommendations(props.topicId)])
    topic.value = t
    recommendations.value = recs
    fillForm(t)
  } catch (err) {
    message.error(errorMessage(err, 'Could not load topic'))
  }
}

async function loadPath() {
  pathLoading.value = true
  pathError.value = ''
  try {
    path.value = await getLearningPath(props.topicId)
    emit('show-path', path.value.steps.map(s => s.topic.id))
  } catch (err) {
    path.value = null
    pathError.value = errorMessage(err, 'Could not build the learning path')
  } finally {
    pathLoading.value = false
  }
}

async function loadAi(name) {
  aiLoading.value = true
  aiText.value = ''
  aiError.value = ''
  try {
    const text = await aiSuggestion(name)
    if (topic.value?.name === name) aiText.value = text
  } catch (err) {
    aiError.value = errorMessage(err, 'AI suggestion unavailable')
  } finally {
    aiLoading.value = false
  }
}

async function save(data, successText) {
  saving.value = true
  try {
    const updated = await updateTopic(props.topicId, data)
    topic.value = { ...topic.value, ...updated }
    fillForm(topic.value)
    if (successText) message.success(successText)
    emit('changed')
    if (tab.value === 'path') loadPath()
    getRecommendations(props.topicId).then(r => (recommendations.value = r)).catch(() => {})
  } catch (err) {
    message.error(errorMessage(err, 'Could not save'))
  } finally {
    saving.value = false
  }
}

const setStatus   = (status) => save({ status }, `Marked as ${STATUSES[status].label.toLowerCase()}`)
const saveDetails = () => save({
  name: form.name, category: form.category, difficulty: form.difficulty || null,
  description: form.description, notes: form.notes,
}, 'Saved')

async function removeConnection(item) {
  const [from, to] = item.direction === 'out' ? [topic.value.id, item.topic.id] : [item.topic.id, topic.value.id]
  try {
    await disconnectTopics(from, to, item.type)
    message.success('Connection removed')
    emit('changed')
    loadTopic()
  } catch (err) {
    message.error(errorMessage(err, 'Could not remove the connection'))
  }
}

async function remove() {
  try {
    await deleteTopic(props.topicId)
    message.success(`"${topic.value.name}" deleted`)
    emit('deleted')
  } catch (err) {
    message.error(errorMessage(err, 'Could not delete'))
  }
}

// New topic selected → reset and load everything.
watch(() => props.topicId, async () => {
  topic.value = null
  path.value = null
  await loadTopic()
  if (topic.value) loadAi(topic.value.name)
  if (tab.value === 'path') loadPath()
  else emit('show-path', [])
}, { immediate: true })

// Graph changed elsewhere (e.g. a new connection) → refresh data, keep the AI text.
watch(() => props.version, () => {
  loadTopic()
  if (tab.value === 'path') loadPath()
})

watch(tab, (t) => {
  if (t === 'path') loadPath()
  else emit('show-path', [])
})
</script>

<style scoped>
.header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 4px; }
.rec-list { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.ai-text {
  font-size: 13px; margin-top: 6px; color: var(--gm-text); line-height: 1.6;
  padding: 10px 12px; border-radius: 10px; background: rgba(139,92,246,0.08); border: 1px solid rgba(139,92,246,0.2);
}
.rel-label { margin: 0 6px; }
.ai-text :deep(p)      { margin: 0 0 6px; }
.ai-text :deep(p:last-child) { margin-bottom: 0; }
.ai-text :deep(ul)     { margin: 4px 0; padding-left: 20px; }
.ai-text :deep(strong) { color: #fff; }
.ai-text :deep(code)   { background: rgba(255,255,255,0.08); border-radius: 4px; padding: 1px 5px; color: #67e8f9; }
</style>
