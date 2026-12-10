<template>
  <a-float-button
    type="primary"
    :style="{ right: '24px', bottom: '24px', width: '52px', height: '52px' }"
    tooltip="AI Assistant"
    @click="setOpen(true)"
  >
    <template #icon><RobotOutlined /></template>
  </a-float-button>

  <a-drawer
    :open="isOpen"
    placement="right"
    :width="480"
    @close="setOpen(false)"
    :body-style="{ padding: '12px 16px', display: 'flex', flexDirection: 'column', height: '100%' }"
  >
    <template #title>
      <a-space>
        <a-avatar :style="{ background: 'linear-gradient(135deg,#8b5cf6,#3b82f6)' }"><template #icon><RobotOutlined /></template></a-avatar>
        <span style="font-weight:600">Knowledge Graph Assistant</span>
      </a-space>
    </template>

    <div v-if="selectedTopic" :style="contextBannerStyle">
      🧠 Context: <strong>{{ selectedTopic }}</strong>
    </div>

    <div style="flex:1; overflow-y:auto; margin-bottom:12px">
      <div v-if="messages.length === 0" style="text-align:center; margin-top:60px">
        <RobotOutlined style="font-size:48px; color:#a78bfa; filter:drop-shadow(0 0 14px rgba(139,92,246,.6))" />
        <a-typography-text type="secondary" style="display:block; margin-top:12px">
          Ask anything about your knowledge graph,<br/>topics, or learning paths.
        </a-typography-text>
      </div>

      <div
        v-for="(msg, i) in messages"
        :key="i"
        :style="{ marginBottom:'16px', display:'flex', flexDirection: msg.role==='user' ? 'row-reverse' : 'row', alignItems:'flex-start', gap:'8px' }"
      >
        <a-avatar
          :size="32"
          :style="{ background: msg.role==='user' ? '#334155' : 'linear-gradient(135deg,#8b5cf6,#3b82f6)', flexShrink:0 }"
        >
          <template #icon>
            <UserOutlined v-if="msg.role==='user'" />
            <RobotOutlined v-else />
          </template>
        </a-avatar>
        <div :style="bubbleStyle(msg.role)">
          <span v-if="msg.role === 'user'" style="white-space:pre-wrap; word-break:break-word">{{ msg.content }}</span>
          <div v-else class="ai-text" v-html="renderMarkdown(msg.content)"></div>
        </div>
      </div>

      <div v-if="loading" style="display:flex; align-items:center; gap:8px; margin-bottom:16px">
        <a-avatar :size="32" :style="{ background:'linear-gradient(135deg,#8b5cf6,#3b82f6)' }"><template #icon><RobotOutlined /></template></a-avatar>
        <div :style="thinkingStyle">
          <a-spin size="small" />
          <span style="margin-left:8px; color:var(--gm-muted); font-size:13px">Thinking…</span>
        </div>
      </div>
      <div ref="listEnd"></div>
    </div>

    <div style="border-top:1px solid var(--gm-border); padding-top:12px; display:flex; gap:8px; align-items:flex-end">
      <a-textarea
        v-model:value="input"
        :rows="2"
        placeholder="Ask the assistant… (Enter to send)"
        :disabled="loading"
        :style="{ borderRadius:'12px', resize:'none', flex:1 }"
        @keydown.enter.exact.prevent="send"
      />
      <a-button
        type="primary"
        shape="circle"
        size="large"
        :loading="loading"
        :disabled="!input.trim()"
        @click="send"
      >
        <template #icon><SendOutlined /></template>
      </a-button>
    </div>
  </a-drawer>
</template>

<script setup>
import { ref, watch, nextTick, computed } from 'vue'
import { RobotOutlined, UserOutlined, SendOutlined } from '@ant-design/icons-vue'
import { chatWithGraph } from '../services/api'

const props = defineProps({
  selectedTopic: { type: String, default: '' },
  open: { type: Boolean, default: undefined },
})
const emit = defineEmits(['update:open'])

const localOpen = ref(false)
const isOpen    = computed(() => props.open !== undefined ? props.open : localOpen.value)
const setOpen   = (v) => {
  if (props.open !== undefined) emit('update:open', v)
  else localOpen.value = v
}

const messages = ref([])
const input    = ref('')
const loading  = ref(false)
const listEnd  = ref(null)

watch([messages, loading, isOpen], async () => {
  await nextTick()
  listEnd.value?.scrollIntoView({ behavior: 'smooth' })
})

const send = async () => {
  const text = input.value.trim()
  if (!text || loading.value) return

  const userMsg  = { role: 'user', content: text }
  const nextMsgs = [...messages.value, userMsg]
  messages.value = nextMsgs
  input.value    = ''
  await nextTick()
  loading.value  = true

  try {
    const reply = await chatWithGraph({ messages: nextMsgs, selectedTopic: props.selectedTopic || undefined })
    messages.value = [...messages.value, { role: 'assistant', content: reply }]
  } catch (e) {
    const raw = e?.response?.data?.error ?? e?.response?.data ?? e?.message ?? 'Chat request failed.'
    messages.value = [...messages.value, { role: 'assistant', content: `❌ ${typeof raw === 'string' ? raw : JSON.stringify(raw)}` }]
  } finally {
    loading.value = false
  }
}

function renderMarkdown(text) {
  return text
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    .replace(/\*(.+?)\*/g,    '<em>$1</em>')
    .replace(/`([^`]+)`/g,    '<code>$1</code>')
    .replace(/^#{1,3}\s+(.+)$/gm, '<h3>$1</h3>')
    .replace(/^\s*[-*]\s+(.+)$/gm, '<li>$1</li>')
    .replace(/(<li>.*<\/li>)/s, '<ul>$1</ul>')
    .replace(/\n\n/g, '</p><p>')
    .replace(/^(?!<[hul])(.+)$/gm, (m) => m.startsWith('<') ? m : `<p>${m}</p>`)
}

const contextBannerStyle = {
  background:'rgba(139,92,246,0.12)', border:'1px solid rgba(139,92,246,0.35)', borderRadius:'10px',
  padding:'6px 12px', marginBottom:'12px', fontSize:'13px', color:'#c4b5fd',
}
const thinkingStyle = {
  padding:'10px 16px', borderRadius:'4px 18px 18px 18px',
  background:'rgba(255,255,255,0.05)', border:'1px solid var(--gm-border)',
}
const bubbleStyle = (role) => ({
  maxWidth: '82%',
  padding: '10px 14px',
  borderRadius: role === 'user' ? '18px 4px 18px 18px' : '4px 18px 18px 18px',
  background: role === 'user' ? 'linear-gradient(135deg,#8b5cf6,#3b82f6)' : 'rgba(255,255,255,0.05)',
  color: role === 'user' ? '#fff' : 'var(--gm-text)',
  border: role === 'user' ? 'none' : '1px solid var(--gm-border)',
  boxShadow: role === 'user' ? '0 4px 14px rgba(139,92,246,0.3)' : 'none',
  fontSize: '14px',
  lineHeight: '1.6',
})
</script>

<style scoped>
.ai-text :deep(h3)    { margin:12px 0 6px; font-size:15px; font-weight:600; color:#c4b5fd; }
.ai-text :deep(p)     { margin:0 0 8px; }
.ai-text :deep(ul)    { margin:4px 0 8px; padding-left:20px; }
.ai-text :deep(li)    { margin-bottom:4px; }
.ai-text :deep(code)  { background:rgba(255,255,255,0.08); border-radius:4px; padding:1px 5px; font-size:13px; color:#67e8f9; }
.ai-text :deep(strong){ color:#fff; }
</style>
