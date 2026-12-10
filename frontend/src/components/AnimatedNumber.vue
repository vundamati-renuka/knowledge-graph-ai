<template><span>{{ shown }}</span></template>

<script setup>
import { ref, watch, onUnmounted } from 'vue'

// Counts smoothly from the old value to the new one.
const props = defineProps({ value: { type: Number, default: 0 }, duration: { type: Number, default: 700 } })

const shown = ref(0)
let frame = 0

watch(() => props.value, (to) => {
  cancelAnimationFrame(frame)
  const from = shown.value
  const start = performance.now()
  const tick = (now) => {
    const t = Math.min((now - start) / props.duration, 1)
    const eased = 1 - Math.pow(1 - t, 3)
    shown.value = Math.round(from + (to - from) * eased)
    if (t < 1) frame = requestAnimationFrame(tick)
  }
  frame = requestAnimationFrame(tick)
}, { immediate: true })

onUnmounted(() => cancelAnimationFrame(frame))
</script>
