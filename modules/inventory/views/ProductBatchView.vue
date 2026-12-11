<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  AlertCircle,
  ChevronLeft,
  ChevronRight,
  Eye,
  FileSpreadsheet,
  FileText,
  Package,
  Printer,
  RefreshCw,
  Search,
  X,
} from 'lucide-vue-next'

import { inventoryService } from '../services/inventoryService'
import type { InventoryPagination, ProductBatch } from '../types/inventory'
import InventoryLocationSelect from '../components/InventoryLocationSelect.vue'
import { useToast } from '@/shared/composables/useToast'
import { formatDate, formatNumber } from '@/core/utils/formatter'
import { formatCurrency } from '@/modules/sales/utils/format'
import { getApiErrorMessage } from '@/core/api/errors'

const toast = useToast()

const rows = ref<ProductBatch[]>([])
const loading = ref(false)
const exporting = ref(false)
const detailLoading = ref(false)
const listError = ref('')
const detailError = ref('')

const search = ref('')
const locationId = ref<number | null>(null)
const status = ref('')
const page = ref(1)
const perPage = ref(10)

const selectedBatch = ref<ProductBatch | null>(null)
const detailOpen = ref(false)

const pagination = ref<InventoryPagination>({
  page: 1,
  per_page: 10,
  total: 0,
  total_pages: 0,
  has_next: false,
  has_prev: false,
})

const isBusy = computed(() => loading.value || exporting.value)

const detailTitle = computed(() => {
  if (!selectedBatch.value) return 'Detail batch'
  return selectedBatch.value.batch_number || 'Detail batch'
})

function getExportFilters() {
  return {
    search: search.value.trim() || undefined,
    status: status.value || undefined,
    location_id: locationId.value ?? undefined,
  }
}

function saveExportBlob(blob: Blob, extension: string): void {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')

  link.href = url
  link.download = `product-batch.${extension}`
  document.body.appendChild(link)
  link.click()
  link.remove()

  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}

async function loadData(): Promise<void> {
  if (loading.value) return

  loading.value = true
  listError.value = ''

  try {
    const result = await inventoryService.getBatches({
      page: page.value,
      per_page: perPage.value,
      search: search.value.trim() || undefined,
      location_id: locationId.value ?? undefined,
      status: status.value || undefined,
    })

    rows.value = result.items ?? []
    pagination.value = result.pagination
  } catch (error: unknown) {
    listError.value = getApiErrorMessage(error)
    toast.error(listError.value)
  } finally {
    loading.value = false
  }
}

async function exportBatches(format: 'csv' | 'excel'): Promise<void> {
  if (isBusy.value) return

  exporting.value = true

  try {
    const blob =
      format === 'csv'
        ? await inventoryService.downloadBatchesCsv(getExportFilters())
        : await inventoryService.downloadBatchesExcel(getExportFilters())

    saveExportBlob(blob, format === 'csv' ? 'csv' : 'xlsx')
    toast.success(`Ekspor batch ${format.toUpperCase()} berhasil disiapkan.`)
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    exporting.value = false
  }
}

async function printBatches(): Promise<void> {
  if (isBusy.value) return

  const printWindow = window.open('', '_blank')

  if (!printWindow) {
    toast.error('Jendela cetak diblokir browser. Izinkan pop-up untuk mencetak laporan.')
    return
  }

  exporting.value = true

  try {
    printWindow.document.write(
      '<!doctype html><html><head><title>Menyiapkan laporan batch</title></head><body style="font-family:Arial,sans-serif;padding:24px">Menyiapkan laporan batch...</body></html>'
    )
    printWindow.document.close()

    const blob = await inventoryService.downloadBatchesPdf(getExportFilters())
    const url = URL.createObjectURL(blob)

    printWindow.location.href = url
    printWindow.addEventListener(
      'load',
      () => {
        window.setTimeout(() => URL.revokeObjectURL(url), 30000)
      },
      { once: true }
    )
  } catch (error: unknown) {
    printWindow.close()
    toast.error(getApiErrorMessage(error))
  } finally {
    exporting.value = false
  }
}

async function showDetail(id: number): Promise<void> {
  if (detailLoading.value) return

  detailOpen.value = true
  detailLoading.value = true
  detailError.value = ''
  selectedBatch.value = null

  try {
    selectedBatch.value = await inventoryService.getBatchDetail(id)
  } catch (error: unknown) {
    detailError.value = getApiErrorMessage(error)
    toast.error(detailError.value)
  } finally {
    detailLoading.value = false
  }
}

function closeDetail(): void {
  if (detailLoading.value) return

  detailOpen.value = false
  selectedBatch.value = null
  detailError.value = ''
}

function changeLocation(value: number | null): void {
  locationId.value = value
  page.value = 1
  closeDetail()
  void loadData()
}

function searchData(): void {
  page.value = 1
  closeDetail()
  void loadData()
}

function changePage(nextPage: number): void {
  if (nextPage < 1 || nextPage > pagination.value.total_pages || nextPage === page.value || loading.value) {
    return
  }

  page.value = nextPage
  closeDetail()
  void loadData()
}

function changePerPage(value: number | string): void {
  const nextValue = Number(value)

  if (![10, 25, 50].includes(nextValue)) return

  perPage.value = nextValue
  page.value = 1
  closeDetail()
  void loadData()
}

function isExpired(value: string | null): boolean {
  if (!value) return false

  const today = new Date()
  today.setHours(0, 0, 0, 0)

  const expiry = new Date(`${value.slice(0, 10)}T00:00:00`)

  return !Number.isNaN(expiry.getTime()) && expiry < today
}

function statusLabel(value: string): string {
  const labels: Record<string, string> = {
    available: 'Tersedia',
    depleted: 'Habis',
    expired: 'Kedaluwarsa',
    inactive: 'Tidak aktif',
  }

  return labels[value] ?? value
}

function statusClass(value: string): string {
  if (value === 'available') {
    return 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-400/10 dark:text-emerald-300 dark:ring-emerald-400/20'
  }

  if (value === 'expired') {
    return 'bg-rose-50 text-rose-700 ring-rose-600/20 dark:bg-rose-400/10 dark:text-rose-300 dark:ring-rose-400/20'
  }

  return 'bg-slate-100 text-slate-600 ring-slate-500/20 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-400/20'
}

onMounted(() => {
  void loadData()
})
</script>

<template>
  <section class="w-full space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div class="min-w-0">
        <div class="flex items-center gap-3">
          <div
            class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300"
          >
            <Package class="h-5 w-5" />
          </div>
          <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight text-slate-900 dark:text-white">Product Batches</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
              Pantau nomor batch, kedaluwarsa, saldo lokasi, dan nilai persediaan.
            </p>
          </div>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="isBusy"
          @click="printBatches"
        >
          <Printer class="h-4 w-4" />
          <span>Cetak PDF</span>
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="isBusy"
          @click="exportBatches('csv')"
        >
          <FileText class="h-4 w-4" />
          CSV
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="isBusy"
          @click="exportBatches('excel')"
        >
          <FileSpreadsheet class="h-4 w-4" />
          Excel
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-3 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500/40 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus:ring-offset-slate-950"
          :disabled="isBusy"
          @click="loadData"
        >
          <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': loading }" />
          Refresh
        </button>
      </div>
    </header>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
      <div class="border-b border-slate-200 p-4 dark:border-slate-800 sm:p-5">
        <div
          class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(220px,1fr)_minmax(260px,1.5fr)_minmax(160px,0.8fr)_120px_auto] xl:items-end"
        >
          <InventoryLocationSelect :model-value="locationId" :disabled="isBusy" @update:model-value="changeLocation" />

          <div class="min-w-0">
            <label for="batch-search" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">
              Cari batch atau produk
            </label>
            <input
              id="batch-search"
              v-model="search"
              type="search"
              autocomplete="off"
              placeholder="Nomor batch, SKU, atau nama produk..."
              :disabled="isBusy"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder:text-slate-500 dark:disabled:bg-slate-800"
              @keyup.enter="searchData"
            />
          </div>

          <div>
            <label for="batch-status" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Status batch</label>
            <select
              id="batch-status"
              v-model="status"
              :disabled="isBusy"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:disabled:bg-slate-800"
            >
              <option value="">Semua status</option>
              <option value="available">Tersedia</option>
            </select>
          </div>

          <div>
            <label for="batch-per-page" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Baris</label>
            <select
              id="batch-per-page"
              :value="perPage"
              :disabled="isBusy"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:disabled:bg-slate-800"
              @change="changePerPage(($event.target as HTMLSelectElement).value)"
            >
              <option :value="10">10</option>
              <option :value="25">25</option>
              <option :value="50">50</option>
            </select>
          </div>

          <button
            type="button"
            class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500/40 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus:ring-offset-slate-950"
            :disabled="isBusy"
            @click="searchData"
          >
            <Search class="h-4 w-4" />
            Cari
          </button>
        </div>
      </div>

      <div
        v-if="listError"
        class="m-4 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200"
      >
        <AlertCircle class="mt-0.5 h-5 w-5 shrink-0" />
        <div class="min-w-0 flex-1">
          <p class="font-medium">Data batch gagal dimuat</p>
          <p class="mt-1">{{ listError }}</p>
        </div>
        <button
          type="button"
          class="shrink-0 rounded-lg px-2 py-1 font-medium hover:bg-rose-100 focus:outline-none focus:ring-2 focus:ring-rose-500/30 dark:hover:bg-rose-900/40"
          @click="loadData"
        >
          Coba lagi
        </button>
      </div>

      <div class="relative">
        <div v-if="loading && rows.length" class="absolute inset-x-0 top-0 z-10 h-0.5 overflow-hidden bg-primary-100 dark:bg-primary-950">
          <div class="h-full w-1/3 animate-pulse bg-primary-600" />
        </div>

        <div class="overflow-x-auto">
          <table class="min-w-[1050px] w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead
              class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-950/60 dark:text-slate-400"
            >
              <tr>
                <th scope="col" class="w-14 px-4 py-3 text-center">No.</th>
                <th scope="col" class="px-4 py-3">Produk</th>
                <th scope="col" class="px-4 py-3">Nomor batch</th>
                <th scope="col" class="px-4 py-3">Saldo lokasi</th>
                <th scope="col" class="px-4 py-3">Kedaluwarsa</th>
                <th scope="col" class="px-4 py-3 text-right">Diterima</th>
                <th scope="col" class="px-4 py-3 text-right">Sisa stok</th>
                <th scope="col" class="px-4 py-3 text-right">Biaya / unit</th>
                <th scope="col" class="px-4 py-3">Status</th>
                <th scope="col" class="w-24 px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>

            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-if="loading && !rows.length">
                <td colspan="10" class="px-4 py-14 text-center">
                  <RefreshCw class="mx-auto h-6 w-6 animate-spin text-primary-600" />
                  <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Memuat data batch...</p>
                </td>
              </tr>

              <tr v-else-if="!listError && !rows.length">
                <td colspan="10" class="px-4 py-14 text-center">
                  <Package class="mx-auto h-9 w-9 text-slate-300 dark:text-slate-600" />
                  <p class="mt-3 font-medium text-slate-700 dark:text-slate-200">Data batch belum tersedia</p>
                  <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Ubah filter pencarian atau pilih lokasi yang berbeda.</p>
                </td>
              </tr>

              <tr
                v-for="(item, index) in rows"
                v-else
                :key="item.id"
                class="transition-colors hover:bg-slate-50/80 dark:hover:bg-slate-800/40"
              >
                <td class="px-4 py-3 text-center tabular-nums text-slate-500">
                  {{ (page - 1) * perPage + index + 1 }}
                </td>

                <td class="px-4 py-3">
                  <p class="font-medium text-slate-900 dark:text-slate-100">
                    {{ item.product_name || 'Produk tanpa nama' }}
                  </p>
                  <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">SKU: {{ item.sku || '-' }}</p>
                </td>

                <td class="px-4 py-3">
                  <span class="font-medium text-slate-800 dark:text-slate-200">
                    {{ item.batch_number || '-' }}
                  </span>
                </td>

                <td class="px-4 py-3">
                  <div v-if="item.location_balances?.length" class="max-w-56 space-y-1.5">
                    <div
                      v-for="balance in item.location_balances"
                      :key="balance.location_id"
                      class="flex items-start justify-between gap-3 text-xs"
                    >
                      <span class="min-w-0 truncate text-slate-600 dark:text-slate-300">
                        {{ balance.location_name }}
                      </span>
                      <span class="shrink-0 font-medium tabular-nums text-slate-800 dark:text-slate-200">
                        {{ formatNumber(balance.quantity_available) }}
                      </span>
                    </div>
                  </div>
                  <span
                    v-else-if="item.location_available !== undefined"
                    class="font-medium tabular-nums text-slate-700 dark:text-slate-300"
                  >
                    {{ formatNumber(item.location_available) }} tersedia
                  </span>
                  <span v-else class="text-slate-400">-</span>
                </td>

                <td class="px-4 py-3">
                  <span
                    :class="
                      isExpired(item.expired_at) ? 'font-semibold text-rose-600 dark:text-rose-400' : 'text-slate-600 dark:text-slate-300'
                    "
                  >
                    {{ formatDate(item.expired_at) }}
                  </span>
                </td>

                <td class="px-4 py-3 text-right tabular-nums text-slate-600 dark:text-slate-300">
                  {{ formatNumber(item.received_quantity) }}
                </td>

                <td class="px-4 py-3 text-right font-semibold tabular-nums text-slate-900 dark:text-white">
                  {{ formatNumber(item.quantity_remaining) }}
                </td>

                <td class="px-4 py-3 text-right tabular-nums text-slate-600 dark:text-slate-300">
                  {{ formatCurrency(item.unit_cost) }}
                </td>

                <td class="px-4 py-3">
                  <span
                    class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset"
                    :class="statusClass(item.status)"
                  >
                    {{ statusLabel(item.status) }}
                  </span>
                </td>

                <td class="px-4 py-3 text-right">
                  <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:border-primary-300 hover:bg-primary-50 hover:text-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:text-slate-300 dark:hover:border-primary-700 dark:hover:bg-primary-950/40 dark:hover:text-primary-300"
                    :disabled="detailLoading"
                    @click="showDetail(Number(item.id))"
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

      <footer
        class="flex flex-col gap-3 border-t border-slate-200 px-4 py-4 dark:border-slate-800 sm:flex-row sm:items-center sm:justify-between"
      >
        <p class="text-sm text-slate-500 dark:text-slate-400">
          <template v-if="pagination.total > 0">
            Menampilkan {{ (page - 1) * perPage + 1 }}–{{ Math.min(page * perPage, pagination.total) }} dari {{ pagination.total }} batch
          </template>
          <template v-else>Belum ada data untuk ditampilkan</template>
        </p>

        <div class="flex items-center justify-between gap-2 sm:justify-end">
          <span class="mr-2 text-sm text-slate-500 dark:text-slate-400">
            Halaman {{ pagination.page }} dari {{ Math.max(pagination.total_pages, 1) }}
          </span>

          <button
            type="button"
            class="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
            :disabled="!pagination.has_prev || loading"
            @click="changePage(page - 1)"
          >
            <ChevronLeft class="h-4 w-4" />
            Sebelumnya
          </button>

          <button
            type="button"
            class="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
            :disabled="!pagination.has_next || loading"
            @click="changePage(page + 1)"
          >
            Berikutnya
            <ChevronRight class="h-4 w-4" />
          </button>
        </div>
      </footer>
    </div>

    <Teleport to="body">
      <div
        v-if="detailOpen"
        class="fixed inset-0 z-100 flex items-center justify-center overflow-y-auto bg-slate-950/50 p-4 backdrop-blur-[2px]"
        @click.self="closeDetail"
        @keydown.esc="closeDetail"
      >
        <section
          role="dialog"
          aria-modal="true"
          aria-labelledby="batch-detail-title"
          class="my-auto w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900"
        >
          <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <div class="flex min-w-0 items-center gap-3">
              <div
                class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300"
              >
                <Package class="h-5 w-5" />
              </div>
              <div class="min-w-0">
                <h2 id="batch-detail-title" class="font-semibold text-slate-900 dark:text-white">Detail Product Batch</h2>
                <p class="mt-0.5 truncate text-sm text-slate-500 dark:text-slate-400">
                  {{ detailTitle }}
                </p>
              </div>
            </div>

            <button
              type="button"
              aria-label="Tutup detail batch"
              class="rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none focus:ring-2 focus:ring-primary-500/30 dark:hover:bg-slate-800 dark:hover:text-slate-200"
              :disabled="detailLoading"
              @click="closeDetail"
            >
              <X class="h-5 w-5" />
            </button>
          </header>

          <div v-if="detailLoading" class="px-5 py-14 text-center">
            <RefreshCw class="mx-auto h-6 w-6 animate-spin text-primary-600" />
            <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Memuat detail batch...</p>
          </div>

          <div v-else-if="detailError" class="p-5">
            <div
              class="flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200"
            >
              <AlertCircle class="mt-0.5 h-5 w-5 shrink-0" />
              <div>
                <p class="font-medium">Detail batch gagal dimuat</p>
                <p class="mt-1">{{ detailError }}</p>
              </div>
            </div>
          </div>

          <div v-else-if="selectedBatch" class="p-5">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-800/60 sm:col-span-2">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">Produk</p>
                <p class="mt-1 font-semibold text-slate-900 dark:text-white">
                  {{ selectedBatch.product_name || '-' }}
                </p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">SKU: {{ selectedBatch.sku || '-' }}</p>
              </div>

              <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Nomor batch</p>
                <p class="mt-1 font-medium text-slate-900 dark:text-white">
                  {{ selectedBatch.batch_number || '-' }}
                </p>
              </div>

              <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Status</p>
                <span
                  class="mt-1 inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium ring-1 ring-inset"
                  :class="statusClass(selectedBatch.status)"
                >
                  {{ statusLabel(selectedBatch.status) }}
                </span>
              </div>

              <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Tanggal kedaluwarsa</p>
                <p
                  class="mt-1 font-medium"
                  :class="isExpired(selectedBatch.expired_at) ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white'"
                >
                  {{ formatDate(selectedBatch.expired_at) }}
                </p>
              </div>

              <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Goods Receipt Item ID</p>
                <p class="mt-1 font-medium text-slate-900 dark:text-white">
                  {{ selectedBatch.goods_receipt_item_id ?? '-' }}
                </p>
              </div>

              <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Jumlah diterima</p>
                <p class="mt-1 font-semibold tabular-nums text-slate-900 dark:text-white">
                  {{ formatNumber(selectedBatch.received_quantity) }}
                </p>
              </div>

              <div>
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Sisa stok</p>
                <p class="mt-1 font-semibold tabular-nums text-slate-900 dark:text-white">
                  {{ formatNumber(selectedBatch.quantity_remaining) }}
                </p>
              </div>

              <div class="sm:col-span-2">
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">Biaya per unit</p>
                <p class="mt-1 font-semibold tabular-nums text-slate-900 dark:text-white">
                  {{ formatCurrency(selectedBatch.unit_cost) }}
                </p>
              </div>
            </div>

            <div v-if="selectedBatch.location_balances?.length" class="mt-5 border-t border-slate-200 pt-5 dark:border-slate-800">
              <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Saldo per lokasi</h3>
              <div class="mt-3 overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                <div
                  v-for="balance in selectedBatch.location_balances"
                  :key="balance.location_id"
                  class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 last:border-b-0 dark:border-slate-800"
                >
                  <div>
                    <p class="text-sm font-medium text-slate-800 dark:text-slate-200">
                      {{ balance.location_name }}
                    </p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                      {{ balance.location_code }}
                    </p>
                  </div>
                  <div class="text-right text-xs">
                    <p class="font-medium tabular-nums text-slate-800 dark:text-slate-200">
                      {{ formatNumber(balance.quantity_available) }} tersedia
                    </p>
                    <p class="mt-0.5 text-slate-500 dark:text-slate-400">
                      {{ formatNumber(balance.quantity_on_hand) }} fisik · {{ formatNumber(balance.quantity_reserved) }} dipesan
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <footer class="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-3 dark:border-slate-800 dark:bg-slate-950/50">
            <button
              type="button"
              class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
              :disabled="detailLoading"
              @click="closeDetail"
            >
              Tutup
            </button>
          </footer>
        </section>
      </div>
    </Teleport>
  </section>
</template>
