<script setup lang="ts">
import { ref, watch } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'

const props = defineProps<{ sizes: string[]; qualities: string[]; balance: number }>()

const prompt = ref('')
const size = ref(props.sizes[0] ?? '512x512')
const quality = ref(props.qualities[0] ?? 'standard')
const referenceUrls = ref<string[]>([])
const estimateDollars = ref<string | null>(null)
const estimateMicros = ref(0)
const estimating = ref(false)
const submitting = ref(false)
const error = ref<string | null>(null)

let debounce: ReturnType<typeof setTimeout> | null = null
watch([prompt, size, quality], () => {
  if (debounce) clearTimeout(debounce)
  debounce = setTimeout(refreshEstimate, 250)
})

async function refreshEstimate() {
  if (!prompt.value.trim()) { estimateDollars.value = null; return }
  estimating.value = true
  try {
    const { data } = await axios.post('/generate/estimate', {
      prompt: prompt.value, size: size.value, quality: quality.value,
    })
    estimateDollars.value = data.user_dollars
    estimateMicros.value = data.user_micros
  } finally { estimating.value = false }
}

function addReference() { referenceUrls.value.push('') }
function removeReference(i: number) { referenceUrls.value.splice(i, 1) }

async function submit() {
  if (submitting.value) return
  submitting.value = true
  error.value = null
  try {
    await router.post('/generate', {
      prompt: prompt.value,
      size: size.value,
      quality: quality.value,
      reference_image_urls: referenceUrls.value.filter(Boolean),
    })
  } catch (e: any) {
    error.value = e?.response?.data?.errors?.prompt?.[0] ?? 'Something went wrong'
  } finally { submitting.value = false }
}

const canAfford = () => estimateMicros.value <= props.balance
</script>

<template>
  <div class="max-w-2xl mx-auto p-6 space-y-4">
    <h1 class="text-2xl font-semibold">Generate an image</h1>

    <div class="text-sm text-gray-600">
      Balance: <span class="font-mono">${{ (balance / 1_000_000).toFixed(4) }}</span>
    </div>

    <textarea v-model="prompt" rows="5" placeholder="Describe what you want..."
      class="w-full border rounded p-3 font-mono text-sm" />

    <div class="grid grid-cols-2 gap-4">
      <label class="block">
        <span class="text-sm">Size</span>
        <select v-model="size" class="w-full border rounded p-2">
          <option v-for="s in sizes" :key="s" :value="s">{{ s }}</option>
        </select>
      </label>
      <label class="block">
        <span class="text-sm">Quality</span>
        <select v-model="quality" class="w-full border rounded p-2">
          <option v-for="q in qualities" :key="q" :value="q">{{ q }}</option>
        </select>
      </label>
    </div>

    <div>
      <button type="button" @click="addReference" class="text-sm text-blue-600">+ Add reference image URL</button>
      <div v-for="(u, i) in referenceUrls" :key="i" class="flex gap-2 mt-2">
        <input v-model="referenceUrls[i]" type="url" placeholder="https://..." class="flex-1 border rounded p-2 text-sm" />
        <button type="button" @click="removeReference(i)" class="text-red-600 text-sm">Remove</button>
      </div>
    </div>

    <div class="border rounded p-4 bg-gray-50">
      <div class="text-xs uppercase text-gray-500">Estimated cost</div>
      <div class="text-2xl font-mono">
        <span v-if="estimating">calculating…</span>
        <span v-else-if="estimateDollars">≈ ${{ estimateDollars }}</span>
        <span v-else class="text-gray-400">Enter a prompt</span>
      </div>
      <div class="text-xs text-gray-500 mt-1">Estimate — final charge depends on actual token usage.</div>
      <div v-if="estimateMicros > 0 && !canAfford()" class="text-xs text-red-600 mt-1">
        You don't have enough credits for this generation.
      </div>
    </div>

    <div v-if="error" class="text-red-600 text-sm">{{ error }}</div>

    <button
      :disabled="submitting || !prompt.trim() || (estimateMicros > 0 && !canAfford())"
      @click="submit"
      class="w-full bg-black text-white rounded p-3 font-medium disabled:opacity-50"
    >
      {{ submitting ? 'Submitting…' : 'Generate' }}
    </button>
  </div>
</template>
