<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { inventoryService } from '../services/inventoryService'
import type { InventoryLocation } from '../types/inventory'

defineProps<{
  modelValue: number | null
  disabled?: boolean
  emptyLabel?: string
}>()

const emit = defineEmits<{
  'update:modelValue': [value: number | null]
}>()

const locations = ref<InventoryLocation[]>([])
const loading = ref(false)
const error = ref('')

onMounted(async () => {
  loading.value = true

  try {
    locations.value = await inventoryService.getLocations({
      is_active: true,
    })
  } catch {
    error.value = 'Lokasi tidak dapat dimuat.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="min-w-0">
    <label class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Lokasi Stok</label>

    <select
      :value="modelValue ?? ''"
      :disabled="disabled || loading"
      class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 outline-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:opacity-60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
      @change="
        emit('update:modelValue', ($event.target as HTMLSelectElement).value ? Number(($event.target as HTMLSelectElement).value) : null)
      "
    >
      <option value="">
        {{ emptyLabel ?? 'Semua lokasi' }}
      </option>

      <option v-for="location in locations" :key="location.id" :value="location.id">
        {{ location.location_name }}
        {{ Number(location.is_default) === 1 ? '(Default)' : '' }}
      </option>
    </select>

    <p v-if="error" class="mt-1 text-xs text-rose-600">
      {{ error }}
    </p>
  </div>
</template>
