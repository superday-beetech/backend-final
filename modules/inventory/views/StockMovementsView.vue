<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import {
  ArrowDownLeft,
  ArrowUpRight,
  AlertCircle,
  ChevronLeft,
  ChevronRight,
  FileSpreadsheet,
  FileText,
  History,
  Printer,
  RefreshCw,
  RotateCcw,
  Search,
} from 'lucide-vue-next'

import { inventoryService } from '../services/inventoryService'
import type { InventoryPagination, StockMovement } from '../types/inventory'
import InventoryLocationSelect from '../components/InventoryLocationSelect.vue'
import { useToast } from '@/shared/composables/useToast'
import { formatNumber } from '@/core/utils/formatter'
import { formatCurrency } from '@/modules/sales/utils/format'
import { getApiErrorMessage } from '@/core/api/errors'

const toast = useToast()

const rows = ref<StockMovement[]>([])
const loading = ref(false)
const exporting = ref(false)
const listError = ref('')

const search = ref('')
const locationId = ref<number | null>(null)
const movementType = ref('')
const dateFrom = ref('')
const dateTo = ref('')

const page = ref(1)
const perPage = ref(10)

const pagination = ref<InventoryPagination>({
  page: 1,
  per_page: 10,
  total: 0,
  total_pages: 0,
  has_next: false,
  has_prev: false,
})

const isBusy = computed(() => loading.value || exporting.value)

const dateRangeInvalid = computed(() => Boolean(dateFrom.value && dateTo.value && dateFrom.value > dateTo.value))

const hasActiveFilters = computed(() =>
  Boolean(search.value.trim() || locationId.value !== null || movementType.value || dateFrom.value || dateTo.value)
)

function getFilters() {
  return {
    search: search.value.trim() || undefined,
    location_id: locationId.value ?? undefined,
    movement_type: movementType.value || undefined,
    date_from: dateFrom.value || undefined,
    date_to: dateTo.value || undefined,
  }
}

function validateFilters(): boolean {
  if (dateRangeInvalid.value) {
    toast.error('Tanggal mulai tidak boleh melebihi tanggal akhir.')
    return false
  }

  return true
}

function saveExportBlob(blob: Blob, extension: string): void {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')

  link.href = url
  link.download = `mutasi-stok.${extension}`
  document.body.appendChild(link)
  link.click()
  link.remove()

  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}

async function loadData(): Promise<void> {
  if (loading.value) return

  if (!validateFilters()) return

  loading.value = true
  listError.value = ''

  try {
    const result = await inventoryService.getMovements({
      page: page.value,
      per_page: perPage.value,
      ...getFilters(),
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

async function exportMovements(format: 'csv' | 'excel'): Promise<void> {
  if (isBusy.value || !validateFilters()) return

  exporting.value = true

  try {
    const filters = getFilters()
    const blob =
      format === 'csv' ? await inventoryService.downloadMovementsCsv(filters) : await inventoryService.downloadMovementsExcel(filters)

    saveExportBlob(blob, format === 'csv' ? 'csv' : 'xlsx')
    toast.success(`Ekspor mutasi ${format.toUpperCase()} berhasil disiapkan.`)
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    exporting.value = false
  }
}

async function printMovements(): Promise<void> {
  if (isBusy.value || !validateFilters()) return

  const printWindow = window.open('', '_blank')

  if (!printWindow) {
    toast.error('Jendela cetak diblokir browser. Izinkan pop-up untuk mencetak laporan.')
    return
  }

  exporting.value = true

  try {
    printWindow.document.write(
      '<!doctype html><html><head><title>Menyiapkan laporan mutasi stok</title></head><body style="font-family:Arial,sans-serif;padding:24px">Menyiapkan laporan mutasi stok...</body></html>'
    )
    printWindow.document.close()

    const blob = await inventoryService.downloadMovementsPdf(getFilters())
    const url = URL.createObjectURL(blob)

    printWindow.location.href = url
    printWindow.addEventListener('load', () => window.setTimeout(() => URL.revokeObjectURL(url), 30000), { once: true })
  } catch (error: unknown) {
    printWindow.close()
    toast.error(getApiErrorMessage(error))
  } finally {
    exporting.value = false
  }
}

function applyFilters(): void {
  if (!validateFilters()) return

  page.value = 1
  void loadData()
}

function resetFilters(): void {
  search.value = ''
  locationId.value = null
  movementType.value = ''
  dateFrom.value = ''
  dateTo.value = ''
  page.value = 1

  void loadData()
}

function changeLocation(value: number | null): void {
  locationId.value = value
  page.value = 1
  void loadData()
}

function changePage(nextPage: number): void {
  if (nextPage < 1 || nextPage > pagination.value.total_pages || nextPage === page.value || loading.value) {
    return
  }

  page.value = nextPage
  void loadData()
}

function changePerPage(value: number | string): void {
  const nextValue = Number(value)

  if (![10, 25, 50].includes(nextValue)) return

  perPage.value = nextValue
  page.value = 1
  void loadData()
}

function formatMovementDate(value: string): string {
  if (!value) return '-'

  const normalized = value.includes('T') ? value : value.replace(' ', 'T')
  const date = new Date(normalized)

  if (Number.isNaN(date.getTime())) return value

  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}

function movementTypeLabel(value: string): string {
  const labels: Record<string, string> = {
    in: 'Stok masuk',
    out: 'Stok keluar',
  }

  return labels[value] ?? value
}

function referenceLabel(value: string | null | undefined): string {
  if (!value) return '-'

  return value.replace(/[_-]+/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase())
}

onMounted(() => {
  void loadData()
})
</script>

<template>
  <section class="w-full space-y-6">
    <header class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
      <div class="flex min-w-0 items-center gap-3">
        <div
          class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300"
        >
          <History class="h-5 w-5" />
        </div>
        <div class="min-w-0">
          <h1 class="text-xl font-semibold tracking-tight text-slate-900 dark:text-white">Stock Movements</h1>
          <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
            Riwayat transaksi stok masuk, stok keluar, dan perpindahan persediaan.
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="isBusy"
          @click="printMovements"
        >
          <Printer class="h-4 w-4" />
          Cetak PDF
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="isBusy"
          @click="exportMovements('csv')"
        >
          <FileText class="h-4 w-4" />
          CSV
        </button>

        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 shadow-sm transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
          :disabled="isBusy"
          @click="exportMovements('excel')"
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
          class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(190px,1fr)_minmax(240px,1.4fr)_minmax(150px,0.8fr)_minmax(150px,0.8fr)_minmax(150px,0.8fr)_110px] xl:items-end"
        >
          <InventoryLocationSelect :model-value="locationId" :disabled="isBusy" @update:model-value="changeLocation" />

          <div class="min-w-0">
            <label for="movement-search" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Cari mutasi</label>
            <input
              id="movement-search"
              v-model="search"
              type="search"
              autocomplete="off"
              placeholder="SKU, produk, batch, catatan..."
              :disabled="isBusy"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:placeholder:text-slate-500 dark:disabled:bg-slate-800"
              @keyup.enter="applyFilters"
            />
          </div>

          <div>
            <label for="movement-type" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Jenis mutasi</label>
            <select
              id="movement-type"
              v-model="movementType"
              :disabled="isBusy"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:disabled:bg-slate-800"
            >
              <option value="">Semua jenis</option>
              <option value="in">Stok masuk</option>
              <option value="out">Stok keluar</option>
            </select>
          </div>

          <div>
            <label for="movement-date-from" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Dari tanggal</label>
            <input
              id="movement-date-from"
              v-model="dateFrom"
              type="date"
              :max="dateTo || undefined"
              :disabled="isBusy"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:disabled:bg-slate-800"
            />
          </div>

          <div>
            <label for="movement-date-to" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Sampai tanggal</label>
            <input
              id="movement-date-to"
              v-model="dateTo"
              type="date"
              :min="dateFrom || undefined"
              :disabled="isBusy"
              class="block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm text-slate-900 shadow-sm outline-none transition focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-50 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:disabled:bg-slate-800"
            />
          </div>

          <div>
            <label for="movement-per-page" class="mb-1.5 block text-sm font-medium text-slate-700 dark:text-slate-300">Baris</label>
            <select
              id="movement-per-page"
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
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
          <div v-if="dateRangeInvalid" class="flex items-center gap-2 text-sm text-rose-600 dark:text-rose-400">
            <AlertCircle class="h-4 w-4 shrink-0" />
            Tanggal mulai tidak boleh melebihi tanggal akhir.
          </div>
          <div v-else class="text-xs text-slate-500 dark:text-slate-400">Filter berlaku untuk daftar dan hasil ekspor.</div>

          <div class="flex flex-wrap items-center gap-2">
            <button
              type="button"
              class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm transition hover:bg-primary-700 focus:outline-none focus:ring-2 focus:ring-primary-500/40 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus:ring-offset-slate-950"
              :disabled="isBusy || dateRangeInvalid"
              @click="applyFilters"
            >
              <Search class="h-4 w-4" />
              Terapkan filter
            </button>

            <button
              type="button"
              class="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-primary-500/30 disabled:cursor-not-allowed disabled:opacity-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
              :disabled="isBusy || !hasActiveFilters"
              @click="resetFilters"
            >
              <RotateCcw class="h-4 w-4" />
              Reset
            </button>
          </div>
        </div>
      </div>

      <div
        v-if="listError"
        class="m-4 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/30 dark:text-rose-200"
      >
        <AlertCircle class="mt-0.5 h-5 w-5 shrink-0" />
        <div class="min-w-0 flex-1">
          <p class="font-medium">Riwayat mutasi gagal dimuat</p>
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
          <table class="min-w-[1120px] w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
            <thead
              class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-950/60 dark:text-slate-400"
            >
              <tr>
                <th scope="col" class="w-14 px-4 py-3 text-center">No.</th>
                <th scope="col" class="px-4 py-3">Tanggal</th>
                <th scope="col" class="px-4 py-3">Jenis</th>
                <th scope="col" class="px-4 py-3">Produk</th>
                <th scope="col" class="px-4 py-3">Batch</th>
                <th scope="col" class="px-4 py-3">Lokasi</th>
                <th scope="col" class="px-4 py-3">Referensi</th>
                <th scope="col" class="px-4 py-3 text-right">Masuk</th>
                <th scope="col" class="px-4 py-3 text-right">Keluar</th>
                <th scope="col" class="px-4 py-3 text-right">Biaya / unit</th>
                <th scope="col" class="px-4 py-3">Catatan</th>
              </tr>
            </thead>

            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-if="loading && !rows.length">
                <td colspan="10" class="px-4 py-14 text-center">
                  <RefreshCw class="mx-auto h-6 w-6 animate-spin text-primary-600" />
                  <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Memuat riwayat mutasi stok...</p>
                </td>
              </tr>

              <tr v-else-if="!listError && !rows.length">
                <td colspan="10" class="px-4 py-14 text-center">
                  <History class="mx-auto h-9 w-9 text-slate-300 dark:text-slate-600" />
                  <p class="mt-3 font-medium text-slate-700 dark:text-slate-200">Belum ada riwayat mutasi</p>
                  <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    Coba ubah filter atau rentang tanggal untuk melihat transaksi lainnya.
                  </p>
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

                <td class="whitespace-nowrap px-4 py-3 text-slate-600 dark:text-slate-300">
                  {{ formatMovementDate(item.movement_date) }}
                </td>
                <td class="px-4 py-3">
                  <span
                    class="inline-flex rounded-full px-2.5 py-1 text-xs font-medium"
                    :class="
                      item.movement_type === 'in'
                        ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300'
                        : 'bg-rose-50 text-rose-700 dark:bg-rose-400/10 dark:text-rose-300'
                    "
                  >
                    {{ movementTypeLabel(item.movement_type) }}
                  </span>
                </td>
                <td class="px-4 py-3">
                  <p class="font-medium text-slate-900 dark:text-slate-100">
                    {{ item.product_name || 'Produk tanpa nama' }}
                  </p>
                  <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">SKU: {{ item.sku || '-' }}</p>
                </td>

                <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                  {{ item.batch_number || '-' }}
                </td>

                <td class="px-4 py-3 text-slate-700 dark:text-slate-300">
                  {{ item.location_name || item.location_code || '-' }}
                </td>

                <td class="px-4 py-3">
                  <p class="font-medium text-slate-700 dark:text-slate-300">
                    {{ referenceLabel(item.reference_type) }}
                  </p>
                  <p class="mt-0.5 text-xs tabular-nums text-slate-500 dark:text-slate-400">#{{ item.reference_id }}</p>
                </td>

                <td class="px-4 py-3 text-right">
                  <span
                    v-if="Number(item.quantity_in) > 0"
                    class="inline-flex items-center justify-end gap-1.5 font-semibold tabular-nums text-emerald-700 dark:text-emerald-400"
                  >
                    <ArrowDownLeft class="h-3.5 w-3.5" />
                    {{ formatNumber(item.quantity_in) }}
                  </span>
                  <span v-else class="text-slate-400">—</span>
                </td>

                <td class="px-4 py-3 text-right">
                  <span
                    v-if="Number(item.quantity_out) > 0"
                    class="inline-flex items-center justify-end gap-1.5 font-semibold tabular-nums text-rose-700 dark:text-rose-400"
                  >
                    <ArrowUpRight class="h-3.5 w-3.5" />
                    {{ formatNumber(item.quantity_out) }}
                  </span>
                  <span v-else class="text-slate-400">—</span>
                </td>

                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-slate-600 dark:text-slate-300">
                  {{ formatCurrency(item.unit_cost) }}
                </td>

                <td class="max-w-64 px-4 py-3 text-slate-500 dark:text-slate-400">
                  <span class="line-clamp-2" :title="item.notes || undefined">
                    {{ item.notes || '-' }}
                  </span>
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
            Menampilkan {{ (page - 1) * perPage + 1 }}–{{ Math.min(page * perPage, pagination.total) }} dari {{ pagination.total }} mutasi
          </template>
          <template v-else>Belum ada data untuk ditampilkan</template>
        </p>

        <div class="flex flex-wrap items-center justify-between gap-2 sm:justify-end">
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
  </section>
</template>
