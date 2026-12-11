<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ArrowLeftRight, Plus, RefreshCw, Warehouse, MapPin, Package, ClipboardList, X, CheckCircle2, Clock3, Ban } from 'lucide-vue-next'
import { getApiErrorMessage } from '@/core/api/errors'
import { useToast } from '@/shared/composables/useToast'
import { inventoryService } from '../services/inventoryService'
import type { InventoryLocation, InventoryTransfer, ProductBatch } from '../types/inventory'

const toast = useToast()

const locations = ref<InventoryLocation[]>([])
const transfers = ref<InventoryTransfer[]>([])
const batches = ref<ProductBatch[]>([])

const loading = ref(false)
const loadingBatches = ref(false)
const saving = ref(false)
const postingId = ref<number | null>(null)

const showForm = ref(false)
const showLocationForm = ref(false)

const locationForm = ref({
  location_code: '',
  location_name: '',
  location_type: 'warehouse',
  is_default: false,
})

const form = ref({
  from_location_id: 0,
  to_location_id: 0,
  batch_id: 0,
  quantity: 1,
  notes: '',
})

const selectedBatch = computed(() => batches.value.find((batch) => Number(batch.id) === form.value.batch_id) ?? null)

const availableQuantity = computed(() => {
  return Number(selectedBatch.value?.location_available ?? 0)
})

const destinationLocations = computed(() => {
  return locations.value.filter((location) => location.id !== form.value.from_location_id)
})

const canCreateTransfer = computed(() => {
  return (
    form.value.from_location_id > 0 &&
    form.value.to_location_id > 0 &&
    form.value.from_location_id !== form.value.to_location_id &&
    form.value.batch_id > 0 &&
    Number.isFinite(form.value.quantity) &&
    form.value.quantity > 0 &&
    form.value.quantity <= availableQuantity.value
  )
})

const draftCount = computed(() => transfers.value.filter((item) => item.status === 'draft').length)

const postedCount = computed(() => transfers.value.filter((item) => item.status === 'posted').length)

function locationName(id: number): string {
  return locations.value.find((item) => item.id === id)?.location_name ?? '-'
}

function statusLabel(status: InventoryTransfer['status']): string {
  const labels: Record<InventoryTransfer['status'], string> = {
    draft: 'Draft',
    posted: 'Diposting',
    cancelled: 'Dibatalkan',
  }

  return labels[status] ?? status
}

function statusClass(status: InventoryTransfer['status']): string {
  const classes: Record<InventoryTransfer['status'], string> = {
    draft: 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-300',
    posted: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-400/10 dark:text-emerald-300',
    cancelled: 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-400/10 dark:text-rose-300',
  }

  return classes[status]
}

function formatQuantity(value: number | string): string {
  return new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 3,
  }).format(Number(value) || 0)
}

function formatDate(value: string): string {
  if (!value) return '-'

  const datePart = value.slice(0, 10)
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(datePart)

  if (match) {
    return `${match[3]}/${match[2]}/${match[1]}`
  }

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) return value

  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(date)
}

async function loadLocations(): Promise<void> {
  locations.value = await inventoryService.getLocations({
    is_active: true,
  })

  if (!locations.value.some((location) => location.id === form.value.from_location_id)) {
    const defaultLocation = locations.value.find((location) => Number(location.is_default) === 1)

    form.value.from_location_id = defaultLocation?.id ?? locations.value[0]?.id ?? 0
  }

  if (
    !locations.value.some((location) => location.id === form.value.to_location_id) ||
    form.value.to_location_id === form.value.from_location_id
  ) {
    form.value.to_location_id = locations.value.find((location) => location.id !== form.value.from_location_id)?.id ?? 0
  }
}

async function loadBatches(): Promise<void> {
  form.value.batch_id = 0
  batches.value = []

  if (!form.value.from_location_id) return

  loadingBatches.value = true

  try {
    const result = await inventoryService.getBatches({
      page: 1,
      per_page: 100,
      location_id: form.value.from_location_id,
      status: 'available',
    })

    batches.value = result.items.filter((batch) => Number(batch.location_available ?? 0) > 0)
  } catch (error) {
    toast.error(getApiErrorMessage(error, 'Gagal memuat batch pada lokasi asal.'))
  } finally {
    loadingBatches.value = false
  }
}

async function loadTransfers(): Promise<void> {
  const result = await inventoryService.getTransfers({
    page: 1,
    per_page: 100,
  })

  transfers.value = result.items
}

async function loadData(): Promise<void> {
  if (loading.value) return

  loading.value = true

  try {
    await loadLocations()

    await Promise.all([loadBatches(), loadTransfers()])
  } catch (error) {
    toast.error(getApiErrorMessage(error, 'Gagal memuat data transfer inventory.'))
  } finally {
    loading.value = false
  }
}

function resetLocationForm(): void {
  locationForm.value = {
    location_code: '',
    location_name: '',
    location_type: 'warehouse',
    is_default: false,
  }
}

function resetTransferForm(): void {
  form.value.batch_id = 0
  form.value.quantity = 1
  form.value.notes = ''
}

async function createLocation(): Promise<void> {
  const code = locationForm.value.location_code.trim()
  const name = locationForm.value.location_name.trim()

  if (!code || !name) {
    toast.warning('Kode dan nama lokasi wajib diisi.')
    return
  }

  saving.value = true

  try {
    await inventoryService.createLocation({
      location_code: code,
      location_name: name,
      location_type: locationForm.value.location_type,
      is_default: locationForm.value.is_default,
    })

    toast.success('Lokasi inventory berhasil dibuat.')

    resetLocationForm()
    showLocationForm.value = false

    await loadLocations()
    await loadBatches()
  } catch (error) {
    toast.error(getApiErrorMessage(error, 'Gagal membuat lokasi inventory.'))
  } finally {
    saving.value = false
  }
}

async function createDraft(): Promise<void> {
  if (!canCreateTransfer.value) {
    toast.warning('Periksa kembali lokasi, batch, dan jumlah transfer.')
    return
  }

  saving.value = true

  try {
    await inventoryService.createTransfer({
      from_location_id: form.value.from_location_id,
      to_location_id: form.value.to_location_id,
      notes: form.value.notes.trim() || null,
      items: [
        {
          batch_id: form.value.batch_id,
          quantity: form.value.quantity,
        },
      ],
    })

    toast.success('Draft transfer berhasil dibuat.')

    showForm.value = false
    resetTransferForm()

    await Promise.all([loadBatches(), loadTransfers()])
  } catch (error) {
    toast.error(getApiErrorMessage(error, 'Gagal membuat draft transfer.'))
  } finally {
    saving.value = false
  }
}

async function postTransfer(transfer: InventoryTransfer): Promise<void> {
  if (transfer.status !== 'draft' || postingId.value !== null) return

  const confirmed = window.confirm(`Posting transfer ${transfer.transfer_number}? Stok lokasi asal dan tujuan akan diperbarui.`)

  if (!confirmed) return

  postingId.value = transfer.id

  try {
    await inventoryService.postTransfer(transfer.id)

    toast.success('Transfer berhasil diposting.')

    await Promise.all([loadBatches(), loadTransfers()])
  } catch (error) {
    toast.error(getApiErrorMessage(error, 'Gagal memposting transfer.'))
  } finally {
    postingId.value = null
  }
}

function openTransferForm(): void {
  resetTransferForm()
  showLocationForm.value = false
  showForm.value = true
}

function openLocationForm(): void {
  showForm.value = false
  showLocationForm.value = true
}

onMounted(loadData)
</script>

<template>
  <section class="w-full space-y-6">
    <header class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div>
        <div class="flex items-center gap-2">
          <div
            class="flex h-10 w-10 items-center justify-center rounded-xl bg-primary-50 text-primary-600 dark:bg-primary-400/10 dark:text-primary-400"
          >
            <ArrowLeftRight class="h-5 w-5" />
          </div>
          <div>
            <h1 class="text-xl font-semibold tracking-tight text-slate-900 dark:text-slate-100">Transfer Stok</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Pemindahan stok antar lokasi dalam organisasi.</p>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="loading || saving"
          @click="loadData"
        >
          <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="loading || saving"
          @click="openLocationForm"
        >
          <MapPin class="h-4 w-4" />
          Tambah lokasi
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-3.5 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="loading || saving || locations.length < 2"
          @click="openTransferForm"
        >
          <Plus class="h-4 w-4" />
          Buat transfer
        </button>
      </div>
    </header>

    <div class="grid gap-3 sm:grid-cols-3">
      <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between">
          <span class="text-sm text-slate-500 dark:text-slate-400">Total dokumen</span>
          <ClipboardList class="h-5 w-5 text-slate-400" />
        </div>
        <p class="mt-2 text-2xl font-semibold tabular-nums text-slate-900 dark:text-slate-100">
          {{ transfers.length }}
        </p>
      </div>

      <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between">
          <span class="text-sm text-slate-500 dark:text-slate-400">Menunggu posting</span>
          <Clock3 class="h-5 w-5 text-amber-500" />
        </div>
        <p class="mt-2 text-2xl font-semibold tabular-nums text-slate-900 dark:text-slate-100">
          {{ draftCount }}
        </p>
      </div>

      <div class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between">
          <span class="text-sm text-slate-500 dark:text-slate-400">Sudah diposting</span>
          <CheckCircle2 class="h-5 w-5 text-emerald-500" />
        </div>
        <p class="mt-2 text-2xl font-semibold tabular-nums text-slate-900 dark:text-slate-100">
          {{ postedCount }}
        </p>
      </div>
    </div>

    <form
      v-if="showLocationForm"
      class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
      @submit.prevent="createLocation"
    >
      <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        <div>
          <h2 class="font-semibold text-slate-900 dark:text-slate-100">Tambah lokasi inventory</h2>
          <p class="mt-1 text-xs text-slate-500">Daftarkan lokasi penyimpanan baru untuk unit aktif.</p>
        </div>
        <button
          type="button"
          class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
          aria-label="Tutup form lokasi"
          :disabled="saving"
          @click="showLocationForm = false"
        >
          <X class="h-5 w-5" />
        </button>
      </div>

      <div class="grid gap-4 p-5 md:grid-cols-2">
        <label class="space-y-1.5 text-sm">
          <span class="font-medium text-slate-700 dark:text-slate-300">Kode lokasi</span>
          <input
            v-model="locationForm.location_code"
            type="text"
            maxlength="40"
            required
            placeholder="WH-01"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="saving"
          />
        </label>

        <label class="space-y-1.5 text-sm">
          <span class="font-medium text-slate-700 dark:text-slate-300">Nama lokasi</span>
          <input
            v-model="locationForm.location_name"
            type="text"
            maxlength="120"
            required
            placeholder="Gudang Utama"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="saving"
          />
        </label>

        <label class="space-y-1.5 text-sm">
          <span class="font-medium text-slate-700 dark:text-slate-300">Jenis lokasi</span>
          <select
            v-model="locationForm.location_type"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="saving"
          >
            <option value="warehouse">Gudang</option>
            <option value="store">Toko</option>
            <option value="rack">Rak</option>
            <option value="transit">Transit</option>
            <option value="other">Lainnya</option>
          </select>
        </label>

        <label class="flex items-center gap-2 self-end pb-2 text-sm text-slate-700 dark:text-slate-300">
          <input
            v-model="locationForm.is_default"
            type="checkbox"
            class="h-4 w-4 rounded border-slate-300 text-primary-600 focus:ring-primary-500"
            :disabled="saving"
          />
          Jadikan lokasi default unit
        </label>
      </div>

      <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-800">
        <button
          type="button"
          class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="saving"
          @click="showLocationForm = false"
        >
          Batal
        </button>
        <button
          type="submit"
          class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-primary-700 disabled:opacity-50"
          :disabled="saving"
        >
          {{ saving ? 'Menyimpan...' : 'Simpan lokasi' }}
        </button>
      </div>
    </form>

    <form
      v-if="showForm"
      class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"
      @submit.prevent="createDraft"
    >
      <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
        <div>
          <h2 class="font-semibold text-slate-900 dark:text-slate-100">Buat draft transfer</h2>
          <p class="mt-1 text-xs text-slate-500">Tentukan lokasi asal, tujuan, dan batch yang akan dipindahkan.</p>
        </div>
        <button
          type="button"
          class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
          aria-label="Tutup form transfer"
          :disabled="saving"
          @click="showForm = false"
        >
          <X class="h-5 w-5" />
        </button>
      </div>

      <div class="grid gap-4 p-5 md:grid-cols-2">
        <label class="space-y-1.5 text-sm">
          <span class="font-medium text-slate-700 dark:text-slate-300">Lokasi asal</span>
          <select
            v-model.number="form.from_location_id"
            required
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="saving || loadingBatches"
            @change="loadBatches"
          >
            <option :value="0" disabled>Pilih lokasi asal</option>
            <option v-for="location in locations" :key="location.id" :value="location.id">
              {{ location.location_name }}
            </option>
          </select>
        </label>

        <label class="space-y-1.5 text-sm">
          <span class="font-medium text-slate-700 dark:text-slate-300">Lokasi tujuan</span>
          <select
            v-model.number="form.to_location_id"
            required
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="saving"
          >
            <option :value="0" disabled>Pilih lokasi tujuan</option>
            <option v-for="location in destinationLocations" :key="location.id" :value="location.id">
              {{ location.location_name }}
            </option>
          </select>
        </label>

        <label class="space-y-1.5 text-sm md:col-span-2">
          <span class="font-medium text-slate-700 dark:text-slate-300">Batch yang dipindahkan</span>
          <select
            v-model.number="form.batch_id"
            required
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="saving || loadingBatches || batches.length === 0"
          >
            <option :value="0" disabled>
              {{ loadingBatches ? 'Memuat batch...' : 'Pilih batch tersedia' }}
            </option>
            <option v-for="batch in batches" :key="Number(batch.id)" :value="Number(batch.id)">
              {{ batch.product_name }} · {{ batch.batch_number }} · tersedia
              {{ formatQuantity(batch.location_available ?? 0) }}
            </option>
          </select>
          <span v-if="!loadingBatches && batches.length === 0" class="block text-xs text-amber-600 dark:text-amber-400">
            Tidak ada batch dengan stok tersedia pada lokasi asal.
          </span>
        </label>

        <label class="space-y-1.5 text-sm">
          <span class="font-medium text-slate-700 dark:text-slate-300">Jumlah transfer</span>
          <input
            v-model.number="form.quantity"
            type="number"
            min="0.001"
            step="0.001"
            :max="availableQuantity"
            required
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="saving || !selectedBatch"
          />
          <span class="block text-xs text-slate-500">
            Stok tersedia:
            <strong class="font-semibold text-slate-700 dark:text-slate-300">
              {{ formatQuantity(availableQuantity) }}
            </strong>
          </span>
        </label>

        <label class="space-y-1.5 text-sm">
          <span class="font-medium text-slate-700 dark:text-slate-300">Catatan</span>
          <input
            v-model="form.notes"
            type="text"
            maxlength="500"
            placeholder="Catatan transfer (opsional)"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="saving"
          />
        </label>

        <div class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-950 md:col-span-2">
          <div class="flex flex-wrap items-center gap-2 text-slate-600 dark:text-slate-300">
            <Warehouse class="h-4 w-4 text-slate-400" />
            <span>{{ locationName(form.from_location_id) }}</span>
            <ArrowLeftRight class="h-4 w-4 text-primary-500" />
            <span>{{ locationName(form.to_location_id) }}</span>
          </div>
          <p class="mt-2 text-xs text-slate-500">
            Draft belum mengubah saldo stok. Perubahan stok dilakukan setelah dokumen berhasil diposting.
          </p>
        </div>
      </div>

      <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-slate-800">
        <button
          type="button"
          class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="saving"
          @click="showForm = false"
        >
          Batal
        </button>
        <button
          type="submit"
          class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50"
          :disabled="saving || loadingBatches || !canCreateTransfer"
        >
          <ArrowLeftRight class="h-4 w-4" />
          {{ saving ? 'Menyimpan...' : 'Simpan draft' }}
        </button>
      </div>
    </form>

    <div class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
      <div
        class="flex flex-col gap-2 border-b border-slate-200 px-5 py-4 sm:flex-row sm:items-center sm:justify-between dark:border-slate-800"
      >
        <div>
          <h2 class="font-semibold text-slate-900 dark:text-slate-100">Riwayat transfer</h2>
          <p class="mt-1 text-xs text-slate-500">Dokumen transfer stok antar lokasi.</p>
        </div>
        <span class="text-xs text-slate-500">{{ transfers.length }} dokumen ditampilkan</span>
      </div>

      <div v-if="loading" class="flex flex-col items-center justify-center gap-3 px-5 py-14">
        <RefreshCw class="h-6 w-6 animate-spin text-primary-500" />
        <p class="text-sm text-slate-500">Memuat data transfer...</p>
      </div>

      <div v-else-if="transfers.length === 0" class="flex flex-col items-center justify-center px-5 py-14 text-center">
        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800">
          <Package class="h-6 w-6" />
        </div>
        <h3 class="mt-3 text-sm font-semibold text-slate-800 dark:text-slate-200">Belum ada transfer stok</h3>
        <p class="mt-1 max-w-sm text-sm text-slate-500">Dokumen transfer yang dibuat akan ditampilkan di sini.</p>
        <button
          v-if="locations.length >= 2"
          type="button"
          class="mt-4 inline-flex items-center gap-2 rounded-lg bg-primary-600 px-3.5 py-2 text-sm font-medium text-white transition hover:bg-primary-700"
          @click="openTransferForm"
        >
          <Plus class="h-4 w-4" />
          Buat transfer pertama
        </button>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-[850px] w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
          <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-950">
            <tr>
              <th class="px-5 py-3">Nomor dokumen</th>
              <th class="px-5 py-3">Lokasi asal</th>
              <th class="px-5 py-3">Lokasi tujuan</th>
              <th class="px-5 py-3">Tanggal</th>
              <th class="px-5 py-3">Status</th>
              <th class="px-5 py-3 text-right">Aksi</th>
            </tr>
          </thead>

          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <tr v-for="transfer in transfers" :key="transfer.id" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
              <td class="whitespace-nowrap px-5 py-3.5">
                <span class="font-medium text-slate-900 dark:text-slate-100">
                  {{ transfer.transfer_number }}
                </span>
              </td>

              <td class="px-5 py-3.5 text-slate-600 dark:text-slate-300">
                {{ transfer.from_location_name || '-' }}
              </td>

              <td class="px-5 py-3.5 text-slate-600 dark:text-slate-300">
                {{ transfer.to_location_name || '-' }}
              </td>

              <td class="whitespace-nowrap px-5 py-3.5 text-slate-600 dark:text-slate-300">
                {{ formatDate(transfer.transfer_date) }}
              </td>

              <td class="px-5 py-3.5">
                <span
                  class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset"
                  :class="statusClass(transfer.status)"
                >
                  <Clock3 v-if="transfer.status === 'draft'" class="h-3.5 w-3.5" />
                  <CheckCircle2 v-else-if="transfer.status === 'posted'" class="h-3.5 w-3.5" />
                  <Ban v-else class="h-3.5 w-3.5" />
                  {{ statusLabel(transfer.status) }}
                </span>
              </td>

              <td class="whitespace-nowrap px-5 py-3.5 text-right">
                <button
                  v-if="transfer.status === 'draft'"
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-medium text-white transition hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50"
                  :disabled="postingId !== null || saving"
                  @click="postTransfer(transfer)"
                >
                  <CheckCircle2 class="h-3.5 w-3.5" />
                  {{ postingId === transfer.id ? 'Memproses...' : 'Posting' }}
                </button>
                <span v-else class="text-xs text-slate-400">-</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div
      v-if="locations.length < 2 && !loading"
      class="flex gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 dark:border-amber-900/60 dark:bg-amber-400/5"
    >
      <MapPin class="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" />
      <div>
        <p class="text-sm font-medium text-amber-800 dark:text-amber-300">Minimal dua lokasi aktif diperlukan.</p>
        <p class="mt-1 text-sm text-amber-700 dark:text-amber-400">Tambahkan lokasi asal dan tujuan sebelum membuat transfer stok.</p>
      </div>
    </div>
  </section>
</template>
