<script setup lang="ts">
import { onMounted, onBeforeUnmount } from 'vue'
import { router } from '@inertiajs/vue3'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps<{
  generations: { data: any[]; links: any[] }
  hasPending: boolean
  status?: string
}>()

let timer: ReturnType<typeof setInterval> | null = null

function startPolling() {
  if (timer || !props.hasPending) return
  timer = setInterval(() => {
    router.reload({ only: ['generations', 'hasPending'] })
  }, 3000)
}

onMounted(startPolling)
onBeforeUnmount(() => {
  if (timer) clearInterval(timer)
})

const dollar = (micros: number | null) =>
  micros === null || micros === undefined ? '—' : '$' + (micros / 1_000_000).toFixed(6)

const statusColor = (s: string) =>
  ({
    queued: 'bg-gray-100 text-gray-700',
    processing: 'bg-blue-100 text-blue-700',
    succeeded: 'bg-green-100 text-green-700',
    failed: 'bg-red-100 text-red-700',
  }[s] ?? 'bg-gray-100 text-gray-700')
</script>

<template>
  <AuthenticatedLayout>
    <template #header>
      <h1 class="text-xl font-semibold leading-tight text-gray-800">History</h1>
    </template>

    <div class="max-w-4xl mx-auto p-6 space-y-4">
      <div v-if="status" class="text-sm p-3 rounded bg-blue-50 text-blue-800">{{ status }}</div>

      <div v-if="generations.data.length === 0" class="text-gray-500 text-center py-12">
        No generations yet.
      </div>

      <div class="space-y-3">
        <div
          v-for="g in generations.data"
          :key="g.id"
          class="border rounded p-4 flex gap-4 items-start bg-white"
        >
          <div
            class="w-32 h-32 flex-shrink-0 bg-gray-100 rounded overflow-hidden flex items-center justify-center"
          >
            <img
              v-if="g.output_image_url"
              :src="g.output_image_url"
              class="w-full h-full object-cover"
              alt=""
            />
            <span v-else class="text-xs text-gray-400 text-center px-2">
              {{ g.status === 'failed' ? 'failed' : 'pending' }}
            </span>
          </div>

          <div class="flex-1 min-w-0">
            <div class="flex items-center gap-2 mb-1">
              <span :class="['text-xs px-2 py-0.5 rounded font-medium', statusColor(g.status)]">
                {{ g.status }}
              </span>
              <span class="text-xs text-gray-500">{{ g.size }} · {{ g.quality }}</span>
            </div>

            <div class="font-mono text-sm line-clamp-2">{{ g.prompt }}</div>

            <div v-if="g.error_message" class="text-sm text-red-600 mt-2">
              {{ g.error_message }}
            </div>

            <div class="text-sm mt-3 flex flex-wrap gap-4 text-gray-700">
              <span>
                Est: <span class="font-mono">{{ dollar(g.estimated_cost_micros) }}</span>
              </span>
              <span v-if="g.actual_cost_micros !== null">
                Actual: <span class="font-mono">{{ dollar(g.actual_cost_micros) }}</span>
              </span>
              <span v-if="g.status === 'failed'" class="text-xs text-green-700 font-medium">
                Free
              </span>
              <span v-if="g.status !== 'succeeded' && g.status !== 'failed'" class="text-xs text-gray-400">
                Charged on completion
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>
