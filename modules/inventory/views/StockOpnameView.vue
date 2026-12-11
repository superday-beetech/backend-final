<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Plus, Search, RefreshCw, FileSpreadsheet, FileText, ClipboardList, ChevronLeft, ChevronRight, X, Eye } from 'lucide-vue-next'

import { useToast } from '@/shared/composables/useToast'
import { getApiErrorMessage } from '@/core/api/errors'
import { inventoryService } from '../services/inventoryService'
import type { StockOpname, InventoryPagination, CreateStockOpnamePayload } from '../types/inventory'
import InventoryLocationSelect from '../components/InventoryLocationSelect.vue'

const router = useRouter()
const toast = useToast()

const loading = ref(false)
const exporting = ref(false)
const saving = ref(false)

const items = ref<StockOpname[]>([])
const pagination = ref<InventoryPagination | null>(null)
const showForm = ref(false)

const filters = ref({
  page: 1,
  per_page: 10,
  search: '',
  status: '',
  location_id: undefined as number | undefined,
})

const form = ref<CreateStockOpnamePayload>({
  opname_number: '',
  opname_date: new Date().toLocaleDateString('en-CA'),
  notes: '',
  location_id: undefined,
})

const hasFilters = computed(() => Boolean(filters.value.search.trim() || filters.value.status || filters.value.location_id))

const canCreate = computed(() => Boolean(form.value.opname_number.trim() && form.value.opname_date && !saving.value))

function getListParams() {
  return {
    page: filters.value.page,
    per_page: filters.value.per_page,
    search: filters.value.search.trim() || undefined,
    status: filters.value.status || undefined,
    location_id: filters.value.location_id,
  }
}

function getExportParams() {
  return {
    search: filters.value.search.trim() || undefined,
    status: filters.value.status || undefined,
    location_id: filters.value.location_id,
  }
}

async function loadData() {
  if (loading.value) return

  loading.value = true

  try {
    const result = await inventoryService.getOpnames(getListParams())
    items.value = result.items
    pagination.value = result.pagination
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    loading.value = false
  }
}

function searchData() {
  filters.value.page = 1
  loadData()
}

function resetFilters() {
  filters.value = {
    page: 1,
    per_page: 10,
    search: '',
    status: '',
    location_id: undefined,
  }

  loadData()
}

function changePage(page: number) {
  if (loading.value || !pagination.value || page < 1 || page > pagination.value.total_pages) {
    return
  }

  filters.value.page = page
  loadData()
}

function openCreateForm() {
  resetForm()
  showForm.value = true
}

function closeCreateForm() {
  if (saving.value) return
  showForm.value = false
}

function resetForm() {
  form.value = {
    opname_number: '',
    opname_date: new Date().toLocaleDateString('en-CA'),
    notes: '',
    location_id: filters.value.location_id,
  }
}

async function createOpname() {
  if (!canCreate.value) {
    toast.warning('Nomor dan tanggal stock opname wajib diisi.')
    return
  }

  saving.value = true

  try {
    const payload: CreateStockOpnamePayload = {
      opname_number: form.value.opname_number.trim(),
      opname_date: form.value.opname_date,
      notes: form.value.notes?.trim() || null,
      location_id: filters.value.location_id,
    }

    const result = await inventoryService.createStockOpname(payload)

    toast.success('Stock opname berhasil dibuat.')
    showForm.value = false
    resetForm()

    await router.push({
      path: '/inventory/stock-opname-detail',
      query: { id: result.id },
    })
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    saving.value = false
  }
}

function openDetail(id: number | string) {
  router.push({
    path: '/inventory/stock-opname-detail',
    query: { id: String(id) },
  })
}

function formatDate(value: string | null | undefined) {
  if (!value) return '-'

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) return value

  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(date)
}

function statusLabel(status: string) {
  const labels: Record<string, string> = {
    draft: 'Draft',
    posted: 'Diposting',
    cancelled: 'Dibatalkan',
  }

  return labels[status] ?? status
}

function statusClass(status: string) {
  const classes: Record<string, string> = {
    draft: 'bg-amber-50 text-amber-700 ring-amber-600/20 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-400/20',
    posted: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/20',
    cancelled: 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-400/10 dark:text-rose-300 dark:ring-rose-400/20',
  }

  return classes[status] ?? 'bg-slate-100 text-slate-700 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300'
}

function saveExportBlob(blob: Blob, extension: string) {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')

  link.href = url
  link.download = `stock-opname.${extension}`

  document.body.appendChild(link)
  link.click()
  link.remove()

  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}

async function exportOpnames(format: 'csv' | 'excel') {
  if (loading.value || exporting.value) return

  exporting.value = true

  try {
    const params = getExportParams()

    const blob =
      format === 'csv' ? await inventoryService.downloadStockOpnamesCsv(params) : await inventoryService.downloadStockOpnamesExcel(params)

    saveExportBlob(blob, format === 'csv' ? 'csv' : 'xlsx')

    toast.success(`Ekspor ${format.toUpperCase()} berhasil disiapkan.`)
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    exporting.value = false
  }
}

async function printOpnames() {
  if (loading.value || exporting.value) return

  const printWindow = window.open('', '_blank')

  if (!printWindow) {
    toast.error('Pop-up diblokir browser. Izinkan pop-up untuk mencetak laporan.')
    return
  }

  exporting.value = true

  try {
    printWindow.document.write(
      '<!doctype html><html><head><title>Menyiapkan laporan</title></head><body style="font-family:Arial,sans-serif;padding:24px">Menyiapkan laporan stock opname...</body></html>'
    )
    printWindow.document.close()

    const blob = await inventoryService.downloadStockOpnamesPdf(getExportParams())

    const url = URL.createObjectURL(blob)
    printWindow.location.href = url

    window.setTimeout(() => URL.revokeObjectURL(url), 60_000)
  } catch (error: unknown) {
    printWindow.close()
    toast.error(getApiErrorMessage(error))
  } finally {
    exporting.value = false
  }
}

onMounted(loadData)
</script>

<template>
  <div class="w-full space-y-5">
    <!-- Page header -->
    <section class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
      <div class="min-w-0">
        <div class="flex items-center gap-2">
          <div
            class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300"
          >
            <ClipboardList class="h-5 w-5" />
          </div>

          <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight text-slate-900 dark:text-white">Stock Opname</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Penghitungan fisik dan penyesuaian persediaan.</p>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="loading || exporting"
          @click="printOpnames"
        >
          <FileText class="h-4 w-4" />
          PDF
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="loading || exporting"
          @click="exportOpnames('csv')"
        >
          <FileSpreadsheet class="h-4 w-4" />
          CSV
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="loading || exporting"
          @click="exportOpnames('excel')"
        >
          <FileSpreadsheet class="h-4 w-4" />
          Excel
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus:ring-offset-slate-950"
          :disabled="loading || exporting"
          @click="openCreateForm"
        >
          <Plus class="h-4 w-4" />
          Buat Stock Opname
        </button>
      </div>
    </section>

    <!-- Filters -->
    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5">
      <div class="mb-4 flex items-center justify-between gap-3">
        <div>
          <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Filter Data</h2>
          <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Cari dokumen berdasarkan nomor, status, dan lokasi.</p>
        </div>

        <button
          v-if="hasFilters"
          type="button"
          class="inline-flex items-center gap-1.5 text-xs font-medium text-primary-700 hover:text-primary-800 dark:text-primary-300"
          :disabled="loading"
          @click="resetFilters"
        >
          <X class="h-3.5 w-3.5" />
          Reset filter
        </button>
      </div>

      <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4">
        <div class="min-w-0">
          <label for="opname-search" class="mb-1.5 block text-xs font-medium text-slate-600 dark:text-slate-300">Nomor Opname</label>

          <div class="relative">
            <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
            <input
              id="opname-search"
              v-model="filters.search"
              type="search"
              placeholder="Cari nomor dokumen..."
              class="w-full rounded-lg border border-slate-300 bg-white py-2 pl-9 pr-3 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
              :disabled="loading"
              @keyup.enter="searchData"
            />
          </div>
        </div>

        <div class="min-w-0">
          <label class="mb-1.5 block text-xs font-medium text-slate-600 dark:text-slate-300">Lokasi Stok</label>

          <InventoryLocationSelect
            :model-value="filters.location_id ?? null"
            :disabled="loading || saving"
            @update:model-value="
              (value) => {
                filters.location_id = value ?? undefined
                searchData()
              }
            "
          />
        </div>

        <div class="min-w-0">
          <label for="opname-status" class="mb-1.5 block text-xs font-medium text-slate-600 dark:text-slate-300">Status Dokumen</label>

          <select
            id="opname-status"
            v-model="filters.status"
            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
            :disabled="loading"
            @change="searchData"
          >
            <option value="">Semua Status</option>
            <option value="draft">Draft</option>
            <option value="posted">Diposting</option>
          </select>
        </div>

        <div class="flex items-end">
          <button
            type="button"
            class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-primary-600 px-4 py-2 text-sm font-semibold text-primary-700 transition hover:bg-primary-50 disabled:cursor-not-allowed disabled:opacity-50 dark:text-primary-300 dark:hover:bg-primary-400/10"
            :disabled="loading"
            @click="searchData"
          >
            <Search class="h-4 w-4" />
            Terapkan Filter
          </button>
        </div>
      </div>
    </section>

    <!-- List -->
    <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
      <div
        class="flex flex-col justify-between gap-2 border-b border-slate-200 px-4 py-4 dark:border-slate-800 sm:flex-row sm:items-center sm:px-5"
      >
        <div>
          <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Daftar Stock Opname</h2>
          <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Dokumen pemeriksaan persediaan per lokasi.</p>
        </div>

        <button
          type="button"
          class="inline-flex items-center justify-center gap-2 self-start rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-600 transition hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800 sm:self-auto"
          :disabled="loading"
          @click="loadData"
        >
          <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
      </div>

      <div v-if="loading && items.length === 0" class="flex flex-col items-center justify-center gap-3 px-5 py-16">
        <div class="h-8 w-8 animate-spin rounded-full border-2 border-primary-600 border-r-transparent" />
        <p class="text-sm text-slate-500 dark:text-slate-400">Memuat data stock opname...</p>
      </div>

      <div v-else-if="items.length === 0" class="px-5 py-16 text-center">
        <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400 dark:bg-slate-800">
          <ClipboardList class="h-6 w-6" />
        </div>

        <h3 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Belum ada dokumen stock opname</h3>

        <p class="mx-auto mt-1 max-w-sm text-xs text-slate-500 dark:text-slate-400">
          Dokumen yang sesuai dengan filter akan ditampilkan di sini.
        </p>

        <button
          v-if="hasFilters"
          type="button"
          class="mt-4 text-sm font-medium text-primary-700 hover:underline dark:text-primary-300"
          @click="resetFilters"
        >
          Hapus filter
        </button>
      </div>

      <div v-else class="relative">
        <div
          v-if="loading"
          class="absolute inset-0 z-10 flex items-center justify-center bg-white/60 backdrop-blur-[1px] dark:bg-slate-950/50"
        >
          <div class="h-7 w-7 animate-spin rounded-full border-2 border-primary-600 border-r-transparent" />
        </div>

        <div class="w-full overflow-x-auto">
          <table class="w-full min-w-[850px] border-collapse text-left text-sm">
            <thead
              class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-950/70 dark:text-slate-400"
            >
              <tr>
                <th class="px-5 py-3">Nomor Opname</th>
                <th class="px-5 py-3">Tanggal</th>
                <th class="px-5 py-3">Lokasi</th>
                <th class="px-5 py-3">Status</th>
                <th class="px-5 py-3">Catatan</th>
                <th class="px-5 py-3 text-right">Aksi</th>
              </tr>
            </thead>

            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="item in items" :key="item.id" class="transition hover:bg-slate-50/80 dark:hover:bg-slate-800/40">
                <td class="px-5 py-4">
                  <span class="font-semibold text-slate-900 dark:text-white">
                    {{ item.opname_number }}
                  </span>
                </td>

                <td class="whitespace-nowrap px-5 py-4 text-slate-600 dark:text-slate-300">
                  {{ formatDate(item.opname_date) }}
                </td>

                <td class="px-5 py-4">
                  <span class="text-slate-700 dark:text-slate-300">
                    {{ item.location_name || item.location_code || '-' }}
                  </span>
                </td>

                <td class="px-5 py-4">
                  <span
                    class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset"
                    :class="statusClass(item.status)"
                  >
                    {{ statusLabel(item.status) }}
                  </span>
                </td>

                <td class="max-w-[240px] px-5 py-4">
                  <span class="block truncate text-slate-500 dark:text-slate-400" :title="item.notes || ''">
                    {{ item.notes || '-' }}
                  </span>
                </td>

                <td class="px-5 py-4 text-right">
                  <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:border-primary-300 hover:bg-primary-50 hover:text-primary-700 dark:border-slate-700 dark:text-slate-200 dark:hover:border-primary-500 dark:hover:bg-primary-400/10 dark:hover:text-primary-300"
                    @click="openDetail(item.id)"
                  >
                    <Eye class="h-3.5 w-3.5" />
                    Detail
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Pagination -->
      <div
        v-if="pagination && pagination.total > 0"
        class="flex flex-col gap-3 border-t border-slate-200 px-4 py-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between sm:px-5"
      >
        <p class="text-xs text-slate-500 dark:text-slate-400">
          Menampilkan
          <span class="font-semibold text-slate-700 dark:text-slate-200">
            {{ (pagination.page - 1) * pagination.per_page + 1 }}
          </span>
          -
          <span class="font-semibold text-slate-700 dark:text-slate-200">
            {{ Math.min(pagination.page * pagination.per_page, pagination.total) }}
          </span>
          dari
          <span class="font-semibold text-slate-700 dark:text-slate-200">
            {{ pagination.total }}
          </span>
          dokumen
        </p>

        <div class="flex items-center justify-between gap-2 sm:justify-end">
          <span class="mr-2 text-xs text-slate-500 dark:text-slate-400">Halaman {{ pagination.page }} / {{ pagination.total_pages }}</span>

          <button
            type="button"
            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
            :disabled="loading || !pagination.has_prev"
            @click="changePage(pagination.page - 1)"
          >
            <ChevronLeft class="h-3.5 w-3.5" />
            Sebelumnya
          </button>

          <button
            type="button"
            class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-600 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
            :disabled="loading || !pagination.has_next"
            @click="changePage(pagination.page + 1)"
          >
            Berikutnya
            <ChevronRight class="h-3.5 w-3.5" />
          </button>
        </div>
      </div>
    </section>

    <!-- Create dialog -->
    <Teleport to="body">
      <div
        v-if="showForm"
        class="fixed inset-0 z-100 flex items-center justify-center overflow-y-auto bg-slate-950/50 p-4 backdrop-blur-sm"
        @click.self="closeCreateForm"
        @keydown.esc="closeCreateForm"
      >
        <section
          role="dialog"
          aria-modal="true"
          aria-labelledby="create-opname-title"
          class="w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900"
        >
          <header class="flex items-center justify-between border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <div>
              <h2 id="create-opname-title" class="text-base font-semibold text-slate-900 dark:text-white">Buat Stock Opname</h2>
              <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Buat dokumen penghitungan stok fisik baru.</p>
            </div>

            <button
              type="button"
              aria-label="Tutup form"
              class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:opacity-40 dark:hover:bg-slate-800 dark:hover:text-white"
              :disabled="saving"
              @click="closeCreateForm"
            >
              <X class="h-5 w-5" />
            </button>
          </header>

          <form class="space-y-4 p-5" @submit.prevent="createOpname">
            <div>
              <label for="opname-number" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">
                Nomor Opname
                <span class="text-rose-500">*</span>
              </label>

              <input
                id="opname-number"
                v-model="form.opname_number"
                type="text"
                maxlength="100"
                required
                placeholder="Contoh: SO-2026-001"
                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                :disabled="saving"
              />
            </div>

            <div>
              <label for="opname-date" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">
                Tanggal Opname
                <span class="text-rose-500">*</span>
              </label>

              <input
                id="opname-date"
                v-model="form.opname_date"
                type="date"
                required
                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                :disabled="saving"
              />
            </div>

            <div>
              <label for="opname-notes" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Catatan</label>

              <textarea
                id="opname-notes"
                v-model="form.notes"
                rows="3"
                maxlength="1000"
                placeholder="Catatan tambahan (opsional)"
                class="w-full resize-y rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:opacity-60 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100"
                :disabled="saving"
              />
            </div>

            <div class="flex flex-col-reverse gap-2 border-t border-slate-100 pt-4 dark:border-slate-800 sm:flex-row sm:justify-end">
              <button
                type="button"
                class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                :disabled="saving"
                @click="closeCreateForm"
              >
                Batal
              </button>

              <button
                type="submit"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-700 disabled:cursor-not-allowed disabled:opacity-50"
                :disabled="!canCreate"
              >
                <span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" />
                <Plus v-else class="h-4 w-4" />
                {{ saving ? 'Menyimpan...' : 'Buat Dokumen' }}
              </button>
            </div>
          </form>
        </section>
      </div>
    </Teleport>
  </div>
</template>
