<template>
  <a-card size="small" class="card">
    <template #title>
      <a-space><PlusOutlined style="color:#a78bfa" /><span>Add Topic</span></a-space>
    </template>

    <a-space-compact style="width:100%">
      <a-input ref="input" v-model:value="name" placeholder="e.g. Vue, Docker, Neo4j…" :maxlength="100" @press-enter="add(name)">
        <template #prefix><BulbOutlined style="color:#bfbfbf" /></template>
      </a-input>
      <a-button type="primary" :loading="adding" @click="add(name)">Add</a-button>
    </a-space-compact>

    <a-button size="small" style="margin-top:8px" :loading="loadingIdeas" @click="getIdeas">
      <template #icon><RobotOutlined /></template>AI: suggest related topics
    </a-button>

    <div v-if="ideas.length" style="margin-top:10px">
      <a-typography-text type="secondary" style="font-size:12px">
        Ideas for "{{ ideasFor }}" — click + to add:
      </a-typography-text>
      <div class="ideas">
        <a-tag v-for="idea in ideas" :key="idea" color="purple" class="idea">
          {{ idea }}
          <PlusCircleOutlined class="idea-add" @click="addIdea(idea)" />
        </a-tag>
      </div>
    </div>
  </a-card>
</template>

<script setup>
import { ref } from 'vue'
import { message } from 'ant-design-vue'
import { PlusOutlined, BulbOutlined, RobotOutlined, PlusCircleOutlined } from '@ant-design/icons-vue'
import { addTopic, aiRelated, errorMessage } from '../services/api'

const props = defineProps({
  existingNames: { type: Array, default: () => [] },
  selectedName:  { type: String, default: '' },
})
const emit = defineEmits(['added'])

const name         = ref('')
const adding       = ref(false)
const ideas        = ref([])
const ideasFor     = ref('')
const loadingIdeas = ref(false)
const input        = ref(null)

defineExpose({ focus: () => input.value?.focus() })

const exists = (n) => props.existingNames.some(e => e.toLowerCase() === n.trim().toLowerCase())

async function add(value) {
  if (!value?.trim()) return message.warning('Type a topic name first')
  if (exists(value)) return message.warning(`"${value.trim()}" is already in your graph`)
  adding.value = true
  try {
    const topic = await addTopic({ name: value })
    message.success(`"${topic.name}" added`)
    if (value === name.value) name.value = ''
    emit('added', topic)
    return topic
  } catch (err) {
    message.error(errorMessage(err, 'Could not add topic'))
  } finally {
    adding.value = false
  }
}

async function addIdea(idea) {
  if (await add(idea)) ideas.value = ideas.value.filter(i => i !== idea)
}

async function getIdeas() {
  const base = name.value.trim() || props.selectedName
  if (!base) return message.info('Type a topic or select one in the graph first')
  loadingIdeas.value = true
  try {
    ideasFor.value = base
    ideas.value = (await aiRelated(base)).filter(i => !exists(i))
    if (!ideas.value.length) message.info('No new ideas — they are all in your graph already')
  } catch (err) {
    message.error(errorMessage(err, 'AI suggestions unavailable'))
  } finally {
    loadingIdeas.value = false
  }
}
</script>

<style scoped>
.ideas { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.idea  { border-radius: 12px; margin: 0; }
.idea-add { cursor: pointer; margin-left: 4px; }
</style>
