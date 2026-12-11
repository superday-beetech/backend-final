<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RefreshCw, Search } from 'lucide-vue-next'
import { inventoryService } from '../services/inventoryService'
import type { InventoryPagination, StockOverview } from '../types/inventory'
import InventoryLocationSelect from '../components/InventoryLocationSelect.vue'
import { useToast } from '@/shared/composables/useToast'
import { getApiErrorMessage } from '@/core/api/errors'

const toast = useToast()

const rows = ref<StockOverview[]>([])
const loading = ref(false)
const exporting = ref(false)
const search = ref('')
const locationId = ref<number | null>(null)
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

async function loadData(): Promise<void> {
  loading.value = true

  try {
    const result = await inventoryService.getStockOverview({
      page: page.value,
      per_page: perPage.value,
      search: search.value.trim() || undefined,
      location_id: locationId.value ?? undefined,
    })

    rows.value = result.items ?? []
    pagination.value = result.pagination
  } catch (error) {
    console.error('Gagal memuat ringkasan stok:', error)
    toast.error('Gagal memuat ringkasan stok.')
  } finally {
    loading.value = false
  }
}

function getExportFilters() {
  return {
    search: search.value.trim() || undefined,
    location_id: locationId.value ?? undefined,
  }
}

function saveExportBlob(blob: Blob, extension: string): void {
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')

  link.href = url
  link.download = `ringkasan-stok.${extension}`

  document.body.appendChild(link)
  link.click()
  link.remove()

  window.setTimeout(() => URL.revokeObjectURL(url), 1000)
}

async function exportStockOverview(format: 'csv' | 'excel'): Promise<void> {
  if (loading.value || exporting.value) return

  exporting.value = true

  try {
    const blob =
      format === 'csv'
        ? await inventoryService.downloadStockOverviewCsv(getExportFilters())
        : await inventoryService.downloadStockOverviewExcel(getExportFilters())

    saveExportBlob(blob, format === 'csv' ? 'csv' : 'xlsx')
    toast.success(`Ekspor ringkasan stok ${format.toUpperCase()} berhasil disiapkan.`)
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    exporting.value = false
  }
}

async function printStockOverview(): Promise<void> {
  if (loading.value || exporting.value) return

  const printWindow = window.open('', '_blank')

  if (!printWindow) {
    toast.error('Jendela PDF diblokir browser. Izinkan pop-up untuk mencetak laporan.')
    return
  }

  exporting.value = true

  try {
    printWindow.document.write(
      '<!doctype html><html><head><title>Menyiapkan PDF</title></head><body style="font-family:Arial,sans-serif;padding:24px">Menyiapkan ringkasan stok...</body></html>'
    )
    printWindow.document.close()

    const blob = await inventoryService.downloadStockOverviewPdf(getExportFilters())
    printWindow.location.href = URL.createObjectURL(blob)
  } catch (error: unknown) {
    printWindow.close()
    toast.error(getApiErrorMessage(error))
  } finally {
    exporting.value = false
  }
}

function changeLocation(value: number | null): void {
  locationId.value = value
  page.value = 1
  loadData()
}

function searchData(): void {
  page.value = 1
  loadData()
}

function changePage(nextPage: number): void {
  if (nextPage < 1 || nextPage > pagination.value.total_pages || nextPage === page.value) {
    return
  }

  page.value = nextPage
  loadData()
}

function changePerPage(value: number | string): void {
  perPage.value = Number(value)
  page.value = 1
  loadData()
}

function formatNumber(value: number | string): string {
  return new Intl.NumberFormat('id-ID', {
    maximumFractionDigits: 2,
  }).format(Number(value) || 0)
}

onMounted(loadData)
</script>

<template>
  <div class="w-full">
    <div class="mb-4 flex flex-wrap items-center justify-between">
      <div>
        <h4 class="mb-1">Stock Overview</h4>
        <p class="mb-0 text-slate-500">Ringkasan persediaan produk berdasarkan lokasi.</p>
      </div>

      <div class="mt-3 flex flex-wrap gap-2 md:mt-0">
        <button
          type="button"
          class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
          :disabled="loading || exporting"
          @click="printStockOverview"
        >
          Cetak / PDF
        </button>

        <button
          type="button"
          class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
          :disabled="loading || exporting"
          @click="exportStockOverview('csv')"
        >
          CSV
        </button>

        <button
          type="button"
          class="inline-flex items-center justify-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
          :disabled="loading || exporting"
          @click="exportStockOverview('excel')"
        >
          Excel
        </button>

        <button
          type="button"
          class="inline-flex items-center justify-center gap-2 rounded-lg bg-primary-600 px-3 py-2 text-sm font-medium text-white transition hover:bg-primary-700 disabled:opacity-50"
          :disabled="loading || exporting"
          @click="loadData"
        >
          <RefreshCw class="h-4 w-4" />
          Refresh
        </button>
      </div>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
      <div class="p-5">
        <div class="mb-3 grid grid-cols-12 items-end gap-3">
          <div class="col-span-12 md:col-span-4">
            <InventoryLocationSelect :model-value="locationId" :disabled="loading || exporting" @update:model-value="changeLocation" />
          </div>

          <div class="col-span-12 md:col-span-6">
            <label class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Cari Produk</label>

            <input
              v-model="search"
              type="search"
              class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 outline-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
              placeholder="SKU, barcode, atau nama produk..."
              @keyup.enter="searchData"
            />
          </div>

          <div class="col-span-12 md:col-span-2">
            <label class="mb-1 block text-sm font-medium text-slate-700 dark:text-slate-300">Per Halaman</label>

            <select
              class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 outline-none focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"
              :value="perPage"
              @change="changePerPage(($event.target as HTMLSelectElement).value)"
            >
              <option :value="10">10</option>
              <option :value="25">25</option>
              <option :value="50">50</option>
            </select>
          </div>

          <div class="col-span-12 md:col-span-2">
            <button
              type="button"
              class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-primary-600 px-3 py-2 text-sm font-medium text-white transition hover:bg-primary-700 disabled:opacity-50"
              :disabled="loading || exporting"
              @click="searchData"
            >
              <Search class="h-4 w-4" />
              Cari
            </button>
          </div>

          <div class="col-span-12 md:col-span-2">
            <button
              type="button"
              class="inline-flex w-full items-center justify-center gap-2 rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-200 disabled:opacity-50 dark:bg-slate-800 dark:text-slate-200"
              :disabled="loading || exporting"
              @click="
                search = ''
                searchData()
              "
            >
              Reset
            </button>
          </div>
        </div>

        <div class="w-full overflow-x-auto">
          <table class="w-full border-collapse text-sm align-middle [&_tbody_tr:hover]:bg-slate-50 dark:[&_tbody_tr:hover]:bg-slate-800/50">
            <thead>
              <tr>
                <th class="w-[50px]">No.</th>
                <th>SKU</th>
                <th>Produk</th>
                <th class="text-right">Stok Tersedia</th>
                <th class="text-right">Stok Kedaluwarsa</th>
                <th class="text-center">Jumlah Batch</th>
              </tr>
            </thead>

            <tbody>
              <tr v-if="loading">
                <td colspan="6" class="py-5 text-center">
                  <div class="mr-2 inline-block h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" />
                  Memuat data stok...
                </td>
              </tr>

              <tr v-else-if="rows.length === 0">
                <td colspan="6" class="py-5 text-center text-slate-500">Data stok tidak ditemukan.</td>
              </tr>

              <tr v-for="(item, index) in rows" :key="item.product_id">
                <td>
                  {{ (page - 1) * perPage + index + 1 }}
                </td>

                <td>
                  <span class="font-semibold">{{ item.sku }}</span>
                  <div class="text-xs text-slate-500">
                    {{ item.barcode || '-' }}
                  </div>
                </td>

                <td>{{ item.product_name }}</td>

                <td class="text-right font-semibold">
                  {{ formatNumber(item.available_stock) }}
                </td>

                <td class="text-right">
                  <span :class="Number(item.expired_stock) > 0 ? 'font-semibold text-rose-600' : 'text-slate-500'">
                    {{ formatNumber(item.expired_stock) }}
                  </span>
                </td>

                <td class="text-center">
                  {{ item.batch_count }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="pagination.total > 0" class="mt-3 flex flex-wrap items-center justify-between gap-3">
          <small class="text-slate-500">
            Total {{ pagination.total }} produk · Halaman {{ pagination.page }} dari {{ pagination.total_pages }}
          </small>

          <div class="flex items-center gap-2">
            <button
              class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
              :disabled="!pagination.has_prev || loading"
              @click="changePage(page - 1)"
            >
              Sebelumnya
            </button>

            <button
              class="inline-flex items-center justify-center rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50 disabled:opacity-50"
              :disabled="!pagination.has_next || loading"
              @click="changePage(page + 1)"
            >
              Berikutnya
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
