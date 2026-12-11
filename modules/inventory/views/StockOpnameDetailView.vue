<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, ClipboardCheck, Save, CheckCircle2, AlertTriangle, RefreshCw, Package } from 'lucide-vue-next'

import { useToast } from '@/shared/composables/useToast'
import { getApiErrorMessage } from '@/core/api/errors'
import { inventoryService } from '../services/inventoryService'
import type { StockOpnameDetail, StockOpnameItem, SaveStockOpnameCountsPayload } from '../types/inventory'

const route = useRoute()
const router = useRouter()
const toast = useToast()

const opnameId = computed(() => Number(route.query.id))

const loading = ref(false)
const saving = ref(false)
const posting = ref(false)
const detail = ref<StockOpnameDetail | null>(null)

const isBusy = computed(() => saving.value || posting.value)
const isDraft = computed(() => detail.value?.opname.status === 'draft')

const allCounted = computed(() => {
  const items = detail.value?.items ?? []

  return (
    items.length > 0 &&
    items.every(
      (item) =>
        item.counted_quantity !== null &&
        item.counted_quantity !== undefined &&
        Number.isFinite(Number(item.counted_quantity)) &&
        Number(item.counted_quantity) >= 0
    )
  )
})

const countedCount = computed(() => {
  return (detail.value?.items ?? []).filter(
    (item) =>
      item.counted_quantity !== null &&
      item.counted_quantity !== undefined &&
      Number.isFinite(Number(item.counted_quantity)) &&
      Number(item.counted_quantity) >= 0
  ).length
})

const totalDifference = computed(() => {
  return (detail.value?.items ?? []).reduce((total, item) => total + Number(item.difference_quantity ?? 0), 0)
})

const differenceSummary = computed(() => {
  const items = detail.value?.items ?? []

  return {
    surplus: items.filter((item) => Number(item.difference_quantity ?? 0) > 0).length,
    shortage: items.filter((item) => Number(item.difference_quantity ?? 0) < 0).length,
    matched: items.filter((item) => item.difference_quantity !== null && Number(item.difference_quantity) === 0).length,
  }
})

async function loadDetail() {
  if (!Number.isSafeInteger(opnameId.value) || opnameId.value < 1) {
    toast.error('ID stock opname tidak valid.')
    await router.replace('/inventory/stock-opname')
    return
  }

  loading.value = true

  try {
    detail.value = await inventoryService.getOpnameDetail(opnameId.value)
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    loading.value = false
  }
}

function updateCount(item: StockOpnameItem, value: string) {
  if (!isDraft.value || isBusy.value) return

  if (value.trim() === '') {
    item.counted_quantity = null
    item.difference_quantity = null
    return
  }

  const counted = Number(value)

  if (!Number.isFinite(counted) || counted < 0) return

  item.counted_quantity = counted
  item.difference_quantity = Math.round((counted - Number(item.system_quantity)) * 1000) / 1000
}

function buildPayload(): SaveStockOpnameCountsPayload {
  const items = detail.value?.items ?? []

  return {
    items: items
      .filter((item) => item.counted_quantity !== null && item.counted_quantity !== undefined)
      .map((item) => ({
        item_id: Number(item.id),
        counted_quantity: Number(item.counted_quantity),
        notes: item.notes?.trim() || null,
      })),
  }
}

async function saveCounts() {
  if (!detail.value || !isDraft.value || isBusy.value) return

  const payload = buildPayload()

  if (payload.items.length === 0) {
    toast.warning('Belum ada hasil penghitungan yang diisi.')
    return
  }

  saving.value = true

  try {
    await inventoryService.saveStockOpnameCounts(opnameId.value, payload)

    toast.success('Hasil penghitungan berhasil disimpan.')
    await loadDetail()
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    saving.value = false
  }
}

async function postOpname() {
  if (!detail.value || !isDraft.value || isBusy.value) return

  if (!allCounted.value) {
    toast.warning('Lengkapi jumlah fisik seluruh item sebelum posting.')
    return
  }

  const confirmed = window.confirm(
    'Posting stock opname akan menyesuaikan saldo persediaan berdasarkan hasil penghitungan fisik. Proses ini tidak dapat dibatalkan. Lanjutkan?'
  )

  if (!confirmed) return

  posting.value = true

  try {
    // Simpan seluruh hitungan sebelum meminta backend mem-posting dokumen.
    await inventoryService.saveStockOpnameCounts(opnameId.value, buildPayload())

    await inventoryService.postStockOpname(opnameId.value)

    toast.success('Stock opname berhasil diposting.')
    await loadDetail()
  } catch (error: unknown) {
    toast.error(getApiErrorMessage(error))
  } finally {
    posting.value = false
  }
}

function formatNumber(value: number | string | null | undefined) {
  return Number(value ?? 0).toLocaleString('id-ID', {
    maximumFractionDigits: 3,
  })
}

function formatDate(value: string | null | undefined) {
  if (!value) return '-'

  const date = new Date(value)

  if (Number.isNaN(date.getTime())) return value

  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'long',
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

function goBack() {
  router.push('/inventory/stock-opname')
}

onMounted(loadDetail)
</script>

<template>
  <div class="w-full space-y-5">
    <!-- Header -->
    <section class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
      <div class="flex items-center gap-3">
        <div
          class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary-50 text-primary-700 dark:bg-primary-400/10 dark:text-primary-300"
        >
          <ClipboardCheck class="h-5 w-5" />
        </div>

        <div>
          <h1 class="text-xl font-semibold tracking-tight text-slate-900 dark:text-white">Detail Stock Opname</h1>
          <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Pemeriksaan jumlah fisik dan selisih persediaan.</p>
        </div>
      </div>

      <button
        type="button"
        class="inline-flex items-center justify-center gap-2 self-start rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 transition hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200 dark:hover:bg-slate-800"
        @click="goBack"
      >
        <ArrowLeft class="h-4 w-4" />
        Kembali
      </button>
    </section>

    <!-- Loading -->
    <section
      v-if="loading && !detail"
      class="flex flex-col items-center justify-center rounded-2xl border border-slate-200 bg-white px-5 py-16 dark:border-slate-800 dark:bg-slate-900"
    >
      <div class="h-8 w-8 animate-spin rounded-full border-2 border-primary-600 border-r-transparent" />
      <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Memuat detail stock opname...</p>
    </section>

    <!-- Load failure -->
    <section
      v-else-if="!detail"
      class="rounded-2xl border border-slate-200 bg-white px-5 py-12 text-center dark:border-slate-800 dark:bg-slate-900"
    >
      <AlertTriangle class="mx-auto h-8 w-8 text-amber-500" />
      <h2 class="mt-3 text-sm font-semibold text-slate-900 dark:text-white">Detail stock opname tidak tersedia</h2>
      <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Data tidak dapat dimuat. Silakan coba kembali.</p>

      <div class="mt-4 flex justify-center gap-2">
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
          @click="goBack"
        >
          Kembali
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700"
          @click="loadDetail"
        >
          <RefreshCw class="h-4 w-4" />
          Coba Lagi
        </button>
      </div>
    </section>

    <template v-else>
      <!-- Document summary -->
      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div
          class="flex flex-col justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-center"
        >
          <div>
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">Nomor Dokumen</p>
            <h2 class="mt-1 text-lg font-semibold text-slate-900 dark:text-white">
              {{ detail.opname.opname_number }}
            </h2>
          </div>

          <span
            class="inline-flex w-fit items-center rounded-full px-3 py-1.5 text-xs font-semibold ring-1 ring-inset"
            :class="statusClass(detail.opname.status)"
          >
            {{ statusLabel(detail.opname.status) }}
          </span>
        </div>

        <div class="grid grid-cols-1 gap-5 p-5 sm:grid-cols-2 xl:grid-cols-4">
          <div>
            <p class="text-xs text-slate-500 dark:text-slate-400">Tanggal Opname</p>
            <p class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-100">
              {{ formatDate(detail.opname.opname_date) }}
            </p>
          </div>

          <div>
            <p class="text-xs text-slate-500 dark:text-slate-400">Lokasi Stok</p>
            <p class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-100">
              {{ detail.opname.location_name || detail.opname.location_code || '-' }}
            </p>
          </div>

          <div>
            <p class="text-xs text-slate-500 dark:text-slate-400">Jumlah Item</p>
            <p class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-100">{{ detail.items.length }} item</p>
          </div>

          <div>
            <p class="text-xs text-slate-500 dark:text-slate-400">Progres Penghitungan</p>
            <p class="mt-1 text-sm font-semibold text-slate-800 dark:text-slate-100">{{ countedCount }} / {{ detail.items.length }} item</p>
          </div>

          <div class="sm:col-span-2 xl:col-span-4">
            <p class="text-xs text-slate-500 dark:text-slate-400">Catatan Dokumen</p>
            <p class="mt-1 whitespace-pre-wrap text-sm text-slate-700 dark:text-slate-300">
              {{ detail.opname.notes || '-' }}
            </p>
          </div>
        </div>
      </section>

      <!-- Progress -->
      <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-3">
          <div>
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Progres Penghitungan</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
              {{ countedCount }} dari {{ detail.items.length }} item telah dihitung.
            </p>
          </div>

          <span class="text-sm font-semibold tabular-nums text-slate-700 dark:text-slate-200">
            {{ detail.items.length ? Math.round((countedCount / detail.items.length) * 100) : 0 }}%
          </span>
        </div>

        <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
          <div
            class="h-full rounded-full bg-primary-600 transition-all"
            :style="{
              width: `${detail.items.length ? (countedCount / detail.items.length) * 100 : 0}%`,
            }"
          />
        </div>
      </section>

      <!-- Counting table -->
      <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <header
          class="flex flex-col justify-between gap-2 border-b border-slate-200 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-center"
        >
          <div>
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Penghitungan Persediaan</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Masukkan kuantitas fisik sesuai hasil pemeriksaan.</p>
          </div>

          <span
            class="inline-flex w-fit items-center rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300"
          >
            {{ detail.items.length }} item
          </span>
        </header>

        <div v-if="detail.items.length === 0" class="px-5 py-14 text-center">
          <Package class="mx-auto h-8 w-8 text-slate-400" />
          <h3 class="mt-3 text-sm font-semibold text-slate-800 dark:text-slate-100">Tidak ada item untuk dihitung</h3>
          <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Dokumen ini tidak memiliki baris persediaan.</p>
        </div>

        <div v-else class="w-full overflow-x-auto">
          <table class="w-full min-w-[1050px] border-collapse text-left text-sm">
            <thead
              class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-950/70 dark:text-slate-400"
            >
              <tr>
                <th class="px-5 py-3">Produk / Batch</th>
                <th class="px-5 py-3">Kedaluwarsa</th>
                <th class="px-5 py-3 text-right">Saldo Sistem</th>
                <th class="w-44 px-5 py-3">Jumlah Fisik</th>
                <th class="px-5 py-3 text-right">Selisih</th>
                <th class="w-64 px-5 py-3">Catatan</th>
              </tr>
            </thead>

            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <tr v-for="item in detail.items" :key="item.id" class="transition hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                <td class="px-5 py-4">
                  <p class="font-semibold text-slate-900 dark:text-white">
                    {{ item.product_name || item.sku || `Produk #${item.product_id}` }}
                  </p>
                  <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    {{ item.batch_number || (item.batch_id ? `Batch #${item.batch_id}` : 'Tanpa batch') }}
                  </p>
                </td>

                <td class="whitespace-nowrap px-5 py-4 text-slate-600 dark:text-slate-300">
                  {{ formatDate(item.expired_at) }}
                </td>

                <td class="px-5 py-4 text-right font-medium tabular-nums text-slate-700 dark:text-slate-200">
                  {{ formatNumber(item.system_quantity) }}
                </td>

                <td class="px-5 py-4">
                  <input
                    type="number"
                    min="0"
                    step="0.001"
                    inputmode="decimal"
                    :value="item.counted_quantity !== null && item.counted_quantity !== undefined ? Number(item.counted_quantity) : ''"
                    :disabled="!isDraft || isBusy"
                    :aria-label="`Jumlah fisik ${item.product_name || item.sku || item.product_id}`"
                    placeholder="Jumlah fisik"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-right text-sm tabular-nums text-slate-800 outline-none transition placeholder:text-left placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:disabled:bg-slate-800"
                    @input="updateCount(item, ($event.target as HTMLInputElement).value)"
                  />
                </td>

                <td class="px-5 py-4 text-right tabular-nums">
                  <span
                    v-if="item.difference_quantity !== null"
                    class="font-semibold"
                    :class="
                      Number(item.difference_quantity) < 0
                        ? 'text-rose-600 dark:text-rose-400'
                        : Number(item.difference_quantity) > 0
                          ? 'text-emerald-600 dark:text-emerald-400'
                          : 'text-slate-500 dark:text-slate-400'
                    "
                  >
                    {{ Number(item.difference_quantity) > 0 ? '+' : '' }}{{ formatNumber(item.difference_quantity) }}
                  </span>
                  <span v-else class="text-slate-400">-</span>
                </td>

                <td class="px-5 py-4">
                  <input
                    v-model="item.notes"
                    type="text"
                    maxlength="500"
                    placeholder="Catatan item"
                    :disabled="!isDraft || isBusy"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100 dark:disabled:bg-slate-800"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Difference summary -->
        <div
          v-if="detail.items.length"
          class="grid grid-cols-1 gap-3 border-t border-slate-200 p-5 dark:border-slate-800 sm:grid-cols-2 xl:grid-cols-4"
        >
          <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60">
            <p class="text-xs text-slate-500 dark:text-slate-400">Total Selisih</p>
            <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900 dark:text-white">
              {{ formatNumber(totalDifference) }}
            </p>
          </div>

          <div class="rounded-xl bg-emerald-50 p-3 dark:bg-emerald-400/10">
            <p class="text-xs text-emerald-700 dark:text-emerald-300">Item Lebih</p>
            <p class="mt-1 text-lg font-semibold tabular-nums text-emerald-800 dark:text-emerald-200">
              {{ differenceSummary.surplus }}
            </p>
          </div>

          <div class="rounded-xl bg-rose-50 p-3 dark:bg-rose-400/10">
            <p class="text-xs text-rose-700 dark:text-rose-300">Item Kurang</p>
            <p class="mt-1 text-lg font-semibold tabular-nums text-rose-800 dark:text-rose-200">
              {{ differenceSummary.shortage }}
            </p>
          </div>

          <div class="rounded-xl bg-slate-50 p-3 dark:bg-slate-800/60">
            <p class="text-xs text-slate-500 dark:text-slate-400">Item Sesuai</p>
            <p class="mt-1 text-lg font-semibold tabular-nums text-slate-900 dark:text-white">
              {{ differenceSummary.matched }}
            </p>
          </div>
        </div>

        <!-- Actions -->
        <footer
          class="flex flex-col justify-between gap-3 border-t border-slate-200 px-5 py-4 dark:border-slate-800 sm:flex-row sm:items-center"
        >
          <div class="text-xs text-slate-500 dark:text-slate-400">
            <template v-if="isDraft">Lengkapi seluruh jumlah fisik sebelum posting.</template>
            <template v-else>Dokumen sudah diposting dan tidak dapat diubah dari halaman ini.</template>
          </div>

          <div v-if="isDraft" class="flex flex-col-reverse gap-2 sm:flex-row">
            <button
              type="button"
              class="inline-flex items-center justify-center gap-2 rounded-lg border border-primary-600 px-4 py-2.5 text-sm font-semibold text-primary-700 transition hover:bg-primary-50 disabled:cursor-not-allowed disabled:opacity-50 dark:text-primary-300 dark:hover:bg-primary-400/10"
              :disabled="isBusy || !detail.items.length || countedCount === 0"
              @click="saveCounts"
            >
              <span v-if="saving" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" />
              <Save v-else class="h-4 w-4" />
              {{ saving ? 'Menyimpan...' : 'Simpan Hitungan' }}
            </button>

            <button
              type="button"
              class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
              :disabled="isBusy || !allCounted"
              @click="postOpname"
            >
              <span v-if="posting" class="h-4 w-4 animate-spin rounded-full border-2 border-current border-r-transparent" />
              <CheckCircle2 v-else class="h-4 w-4" />
              {{ posting ? 'Memposting...' : 'Posting Opname' }}
            </button>
          </div>

          <div
            v-else-if="detail.opname.status === 'posted'"
            class="inline-flex items-center gap-2 rounded-lg bg-emerald-50 px-4 py-2.5 text-sm font-medium text-emerald-700 dark:bg-emerald-400/10 dark:text-emerald-300"
          >
            <CheckCircle2 class="h-4 w-4" />
            Stock opname sudah diposting
          </div>

          <div
            v-else
            class="inline-flex items-center gap-2 rounded-lg bg-slate-100 px-4 py-2.5 text-sm font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300"
          >
            <AlertTriangle class="h-4 w-4" />
            Dokumen tidak dalam status draft
          </div>
        </footer>
      </section>
    </template>
  </div>
</template>
