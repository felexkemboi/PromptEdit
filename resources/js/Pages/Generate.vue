<script setup lang="ts">
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { useForm } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'

const props = defineProps<{
  sizes: string[]
  qualities: string[]
  balance: number
  balancesEnabled: boolean
}>()

const form = useForm({
  prompt: '',
  size: props.sizes[0] ?? '1024x1024',
  quality: props.qualities[1] ?? 'medium',
  reference_image_urls: [] as string[],
})

const estimate = ref<{ user_micros: number; user_dollars: string } | null>(null)
const estimating = ref(false)
const estimateError = ref<string | null>(null)
let debounceTimer: ReturnType<typeof setTimeout> | null = null

function scheduleEstimate() {
  if (debounceTimer) clearTimeout(debounceTimer)
  debounceTimer = setTimeout(refreshEstimate, 300)
}

async function refreshEstimate() {
  if (!form.prompt.trim()) {
    estimate.value = null
    return
  }
  estimating.value = true
  estimateError.value = null
  try {
    const { data } = await axios.post('/generate/estimate', {
      prompt: form.prompt,
      size: form.size,
      quality: form.quality,
    })
    estimate.value = data
  } catch {
    estimateError.value = 'Could not calculate estimate.'
  } finally {
    estimating.value = false
  }
}

watch(() => [form.prompt, form.size, form.quality], scheduleEstimate)

onBeforeUnmount(() => {
  if (debounceTimer) clearTimeout(debounceTimer)
})

function addReference() {
  if (form.reference_image_urls.length < 3) form.reference_image_urls.push('')
}
function removeReference(i: number) {
  form.reference_image_urls.splice(i, 1)
}

const canAfford = computed(() => {
  if (!props.balancesEnabled) return true
  if (!estimate.value) return true
  return estimate.value.user_micros <= props.balance
})

const dollar = (micros: number) => '$' + (micros / 1_000_000).toFixed(6)

function submit() {
  form
    .transform((data) => ({
      ...data,
      reference_image_urls: data.reference_image_urls.filter((u) => u.trim()),
    }))
    .post('/generate', { preserveScroll: true })
}
</script>

<template>
  <AuthenticatedLayout>
    <template #header>
      <h1 class="text-xl font-semibold leading-tight text-gray-800">Generate an image</h1>
    </template>

    <div class="max-w-2xl mx-auto p-6 space-y-6">
      <div v-if="balancesEnabled" class="text-sm text-gray-600">
        Balance:
        <span class="font-mono">{{ dollar(balance) }}</span>
      </div>

      <form @submit.prevent="submit" class="space-y-5">
        <div>
          <label class="block text-sm font-medium mb-1">Prompt</label>
          <textarea
            v-model="form.prompt"
            rows="5"
            placeholder="A red cube on a marble table, soft lighting..."
            class="w-full border rounded p-3 font-mono text-sm"
          />
          <p v-if="form.errors.prompt" class="text-sm text-red-600 mt-1">
            {{ form.errors.prompt }}
          </p>
        </div>

        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium mb-1">Size</label>
            <select v-model="form.size" class="w-full border rounded p-2">
              <option v-for="s in sizes" :key="s" :value="s">{{ s }}</option>
            </select>
          </div>
          <div>
            <label class="block text-sm font-medium mb-1">Quality</label>
            <select v-model="form.quality" class="w-full border rounded p-2">
              <option v-for="q in qualities" :key="q" :value="q">{{ q }}</option>
            </select>
          </div>
        </div>

        <div>
          <div class="flex items-center justify-between mb-1">
            <label class="block text-sm font-medium">Reference images (optional)</label>
            <button
              type="button"
              @click="addReference"
              :disabled="form.reference_image_urls.length >= 3"
              class="text-sm text-blue-600 disabled:text-gray-400"
            >
              + Add URL
            </button>
          </div>
          <div v-for="(_, i) in form.reference_image_urls" :key="i" class="flex gap-2 mt-2">
            <input
              v-model="form.reference_image_urls[i]"
              type="url"
              placeholder="https://..."
              class="flex-1 border rounded p-2 text-sm"
            />
            <button type="button" @click="removeReference(i)" class="text-sm text-red-600">Remove</button>
          </div>
        </div>

        <div class="border rounded p-4 bg-gray-50">
          <div class="text-xs uppercase tracking-wide text-gray-500 mb-1">Estimated cost</div>
          <div class="text-2xl font-mono">
            <span v-if="estimating" class="text-gray-400">calculating…</span>
            <span v-else-if="estimate">≈ {{ estimate.user_dollars }}</span>
            <span v-else class="text-gray-400">Enter a prompt</span>
          </div>
          <div class="text-xs text-gray-500 mt-1">
            Estimate only — final cost depends on actual token usage from Pixelforge.
          </div>
          <div v-if="!canAfford" class="text-sm text-red-600 mt-2">
            You don't have enough credits for this generation.
          </div>
        </div>

        <button
          type="submit"
          :disabled="form.processing || !form.prompt.trim() || !canAfford"
          class="w-full bg-black text-white rounded p-3 font-medium disabled:opacity-50"
        >
          {{ form.processing ? 'Submitting…' : 'Generate' }}
        </button>
      </form>
    </div>
  </AuthenticatedLayout>
</template>
