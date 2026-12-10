<template>
  <a-card size="small" class="card">
    <template #title>
      <a-space><ShareAltOutlined style="color:#52c41a" /><span>Connect Topics</span></a-space>
    </template>

    <a-space direction="vertical" style="width:100%" :size="8">
      <a-select v-model:value="from" placeholder="From topic" :options="options" show-search option-filter-prop="label" style="width:100%" />
      <a-select v-model:value="type" :options="relationOptions" style="width:100%" />
      <a-select v-model:value="to" placeholder="To topic" :options="options" show-search option-filter-prop="label" style="width:100%" />

      <a-typography-text v-if="preview" type="secondary" style="font-size:12px">
        {{ preview }}
      </a-typography-text>

      <a-button type="primary" block :loading="saving" @click="connect">
        <template #icon><ShareAltOutlined /></template>Connect
      </a-button>
    </a-space>
  </a-card>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { message } from 'ant-design-vue'
import { ShareAltOutlined } from '@ant-design/icons-vue'
import { RELATIONS, relationOptions } from '../constants'
import { connectTopics, errorMessage } from '../services/api'

const props = defineProps({
  topics:     { type: Array, required: true },
  selectedId: { type: String, default: '' },
})
const emit = defineEmits(['connected'])

const from   = ref(null)
const to     = ref(null)
const type   = ref('PREREQUISITE_OF')
const saving = ref(false)

const options = computed(() => props.topics.map(t => ({ label: t.name, value: t.id })))
const nameOf  = (id) => props.topics.find(t => t.id === id)?.name

const preview = computed(() =>
  from.value && to.value ? `"${nameOf(from.value)}" ${RELATIONS[type.value].label} "${nameOf(to.value)}"` : '',
)

// Pre-fill "From" with the topic selected in the graph.
watch(() => props.selectedId, (id) => { if (id && !from.value) from.value = id })

async function connect() {
  if (!from.value || !to.value) return message.warning('Choose both topics')
  if (from.value === to.value) return message.warning('Choose two different topics')
  saving.value = true
  try {
    const res = await connectTopics(from.value, to.value, type.value)
    message.success(`"${res.from.name}" ${RELATIONS[res.type].label} "${res.to.name}"`)
    to.value = null
    emit('connected', res)
  } catch (err) {
    message.error(errorMessage(err, 'Could not connect topics'))
  } finally {
    saving.value = false
  }
}
</script>

<style scoped>
.card { border-radius: 10px; box-shadow: 0 1px 4px rgba(0,0,0,0.08); }
</style>
