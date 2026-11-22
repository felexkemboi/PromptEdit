<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { router } from '@inertiajs/vue3'

const props = defineProps<{ generations: any; hasPending: boolean }>()

let timer: ReturnType<typeof setInterval> | null = null

function startPolling() {
  if (timer || !props.hasPending) return
  timer = setInterval(() => {
    router.reload({ only: ['generations', 'hasPending'] })
  }, 3000)
}

onMounted(startPolling)
onBeforeUnmount(() => { if (timer) clearInterval(timer) })

const rows = computed(() => props.generations.data)

function fmtMicros(m: number | null): string {
  if (m === null || m === undefined) return '—'
  return '$' + (m / 1_000_000).toFixed(6)
}
function statusColor(s: string) {
  return ({
    queued: 'bg-gray-200 text-gray-800',
    processing: 'bg-blue-100 text-blue-800',
    succeeded: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
  } as any)[s] ?? ''
}
</script>

<template>
  <div class="max-w-4xl mx-auto p-6">
    <h1 class="text-2xl font-semibold mb-4">History</h1>
    <div class="space-y-3">
      <div v-for="g in rows" :key="g.id" class="border rounded p-4 flex gap-4 items-start">
        <div class="w-32 h-32 flex-shrink-0 bg-gray-100 rounded overflow-hidden flex items-center justify-center">
          <img v-if="g.output_image_url" :src="g.output_image_url" class="w-full h-full object-cover" />
          <span v-else class="text-xs text-gray-400">pending</span>
        </div>
        <div class="flex-1 min-w-0">
          <div class="flex items-center gap-2 mb-1">
            <span :class="['text-xs px-2 py-0.5 rounded', statusColor(g.status)]">{{ g.status }}</span>
            <span class="text-xs text-gray-500">{{ g.size }} · {{ g.quality }}</span>
          </div>
          <div class="font-mono text-sm truncate">{{ g.prompt }}</div>
          <div v-if="g.error_message" class="text-xs text-red-600 mt-1">{{ g.error_message }}</div>
          <div class="text-sm mt-2 flex gap-4">
            <span>Est: <span class="font-mono">{{ fmtMicros(g.estimated_cost_micros) }}</span></span>
            <span v-if="g.actual_cost_micros !== null">
              Actual: <span class="font-mono">{{ fmtMicros(g.actual_cost_micros) }}</span>
            </span>
            <span v-if="g.status === 'failed'" class="text-green-700 text-xs">Free</span>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
