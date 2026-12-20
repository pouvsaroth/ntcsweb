<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { fundProvidersService } from '@/services/fundProviders'
import { fundUnpaidDutyService, type FundDutyPdfShow, type FundUnpaidDuty, type FundUnpaidDutyRow } from '@/services/fundReports'
import { fundsService, type Fund } from '@/services/funds'
import { lookupsService, type LookupOption } from '@/services/lookups'
import { useAuthStore } from '@/stores/auth'
import { ApiRequestError } from '@/types/api'
import { formatMoney } from '@/utils/currency'
import { formatMonth } from '@/utils/date'

/**
 * Fund > Reports > Unpaid duty: one row per duty provider per month they did
 * not fully give to the duty's fund (Fund > Providers > duty), up to this
 * month. Each money in counts under its For month.
 */
const { t, locale } = useI18n()
const auth = useAuthStore()

// Empty From month: from the first duty's month.
const fromMonth = ref('')
const toMonth = ref('')
const fundType = ref('')
const fundId = ref('')
const providerId = ref('')

const funds = ref<Fund[]>([])
const types = ref<LookupOption[]>([])
const typeOptions = computed(() => [{ value: '', label: t('admin.fundUnpaidDuty.allTypes') }, ...types.value.map((type) => ({ value: type.code, label: type.name }))])
const providerOptions = ref<{ value: string; label: string; hint?: string }[]>([])
const fundOptions = computed(() => [{ value: '', label: t('admin.fundUnpaidDuty.allFunds') }, ...funds.value.filter((f) => !fundType.value || f.fund_type === fundType.value).map((f) => ({ value: String(f.id), label: `${f.name} (${f.currency})` }))])

const report = ref<FundUnpaidDuty | null>(null)
const loading = ref(false)
const exporting = ref(false)
const error = ref<string | null>(null)

const filters = () => ({
  from_month: fromMonth.value || undefined,
  to_month: toMonth.value || undefined,
  fund_type: fundType.value || undefined,
  fund_id: fundId.value || undefined,
  fund_provider_id: providerId.value || undefined,
})

// A fund of another type can't be picked with this type.
watch(fundType, () => {
  if (fundId.value && !fundOptions.value.some((o) => o.value === fundId.value)) fundId.value = ''
})

async function loadOptions() {
  types.value = await lookupsService.values('FUND_TYPE', locale.value).catch(() => [])
  const [fundList, providers] = await Promise.all([
    fundsService.list({ page: 1, per_page: 100 }).then((r) => r.data).catch(() => [] as Fund[]),
    fundProvidersService.listAll().catch(() => []),
  ])
  funds.value = fundList
  providerOptions.value = providers.map((p) => ({ value: String(p.id), label: p.name, hint: p.code ?? undefined }))
}

async function load() {
  loading.value = true
  error.value = null
  try {
    report.value = await fundUnpaidDutyService.get(filters())
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.fundUnpaidDuty.loadFailed')
  } finally {
    loading.value = false
  }
}

async function exportExcel() {
  exporting.value = true
  error.value = null
  try {
    await fundUnpaidDutyService.excel(filters())
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.fundUnpaidDuty.exportFailed')
  } finally {
    exporting.value = false
  }
}

/** Which PDF is downloading: who has not paid yet, who has paid in full, or both. */
const exportingPdf = ref<FundDutyPdfShow | null>(null)
async function exportPdf(kind: FundDutyPdfShow) {
  exportingPdf.value = kind
  error.value = null
  try {
    const typeName = fundType.value ? types.value.find((type) => type.code === fundType.value)?.name : undefined
    await fundUnpaidDutyService.pdf(filters(), typeName, kind)
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.fundUnpaidDuty.exportFailed')
  } finally {
    exportingPdf.value = null
  }
}

const printPage = () => window.print()

const money = (amount: number, currency: 'USD' | 'KHR') => formatMoney(amount, currency)
const statusLabel = (row: FundUnpaidDutyRow) => t(row.status === 'unpaid' ? 'admin.fundUnpaidDuty.unpaid' : 'admin.fundUnpaidDuty.partlyPaid')
const statusVariant = (row: FundUnpaidDutyRow) => (row.status === 'unpaid' ? 'danger' : 'warning')
/** A new month starts a new group of rows. */
const firstOfMonth = (i: number) => i === 0 || report.value?.rows[i - 1]?.month !== report.value?.rows[i]?.month

onMounted(() => {
  loadOptions()
  load()
})
</script>

<template>
  <div>
    <div class="mb-6 print:hidden">
      <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.fundUnpaidDuty.title') }}</h1>
      <p class="mt-1 text-sm text-neutral-500">{{ t('admin.fundUnpaidDuty.subtitle') }}</p>
    </div>

    <div class="mb-6 grid grid-cols-2 items-end gap-3 sm:flex sm:flex-wrap print:hidden">
      <BaseInput v-model="fromMonth" type="month" class="sm:w-44" :label="t('admin.fundUnpaidDuty.fromMonth')" />
      <BaseInput v-model="toMonth" type="month" class="sm:w-44" :label="t('admin.fundUnpaidDuty.toMonth')" />
      <BaseSelect v-model="fundType" class="col-span-2 sm:w-48" :label="t('admin.fundUnpaidDuty.type')" :options="typeOptions" />
      <BaseSelect v-model="fundId" class="col-span-2 sm:w-56" :label="t('admin.fundUnpaidDuty.fund')" :options="fundOptions" />
      <div class="col-span-2 sm:w-72">
        <SearchableSelect v-model="providerId" :options="providerOptions" :label="t('admin.fundUnpaidDuty.provider')" :placeholder="t('admin.fundUnpaidDuty.allProviders')" />
      </div>
      <div class="col-span-2 flex flex-wrap gap-2">
        <BaseButton :loading="loading" @click="load">{{ t('admin.fundUnpaidDuty.show') }}</BaseButton>
        <BaseButton v-if="report" variant="outline" :loading="exporting" @click="exportExcel">{{ t('admin.fundUnpaidDuty.excel') }}</BaseButton>
        <BaseButton v-if="report" variant="outline" :loading="exportingPdf === 'unpaid'" @click="exportPdf('unpaid')">{{ t('admin.fundUnpaidDuty.pdfUnpaid') }}</BaseButton>
        <BaseButton v-if="report" variant="outline" :loading="exportingPdf === 'paid'" @click="exportPdf('paid')">{{ t('admin.fundUnpaidDuty.pdfPaid') }}</BaseButton>
        <BaseButton v-if="report" variant="outline" :loading="exportingPdf === 'all'" @click="exportPdf('all')">{{ t('admin.fundUnpaidDuty.pdfAll') }}</BaseButton>
        <BaseButton v-if="report" variant="outline" @click="printPage">{{ t('admin.fundUnpaidDuty.print') }}</BaseButton>
      </div>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading && !report" class="flex justify-center py-10"><BaseSpinner /></div>

    <div v-if="report" class="print-area space-y-4">
      <div class="hidden print:block">
        <p class="text-xs text-neutral-500">{{ auth.tenantName }}</p>
        <h1 class="text-lg font-semibold">{{ t('admin.fundUnpaidDuty.title') }}</h1>
      </div>
      <p class="text-sm text-neutral-600">{{ t('admin.fundUnpaidDuty.period', { from: formatMonth(report.from_month), to: formatMonth(report.to_month) }) }}</p>

      <!-- Totals per currency. -->
      <div v-if="report.totals.length" class="flex flex-wrap gap-3">
        <div v-for="total in report.totals" :key="total.currency" class="rounded-[--radius-card] border border-red-200 bg-red-50 px-4 py-3">
          <p class="text-xs text-neutral-600">{{ t('admin.fundUnpaidDuty.totalOwes', { currency: total.currency }) }}</p>
          <p class="text-lg font-bold text-danger-600">{{ money(total.owes, total.currency) }}</p>
          <p class="text-xs text-neutral-500">{{ t('admin.fundUnpaidDuty.counts', { providers: total.providers, months: total.rows }) }}</p>
        </div>
      </div>

      <p v-if="report.rows.length === 0" class="rounded-lg border border-dashed border-neutral-300 py-8 text-center text-sm text-neutral-500">{{ t('admin.fundUnpaidDuty.nothing') }}</p>

      <template v-else>
        <!-- Phone: one card per unpaid month. -->
        <div class="space-y-3 sm:hidden print:hidden">
          <template v-for="(row, i) in report.rows" :key="`${row.duty_id}-${row.month}`">
            <h2 v-if="firstOfMonth(i)" class="pt-2 text-sm font-semibold text-neutral-900">{{ formatMonth(row.month) }}</h2>
            <div class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="truncate text-sm font-semibold text-neutral-900">{{ row.name }}</p>
                  <p class="text-xs text-neutral-500">{{ [row.code, row.phone].filter(Boolean).join(' · ') }}</p>
                  <p class="text-xs text-neutral-500">{{ row.fund_name }}</p>
                </div>
                <div class="shrink-0 text-right">
                  <p class="text-sm font-semibold text-danger-600">{{ money(row.owes, row.currency) }}</p>
                  <BaseBadge :variant="statusVariant(row)">{{ statusLabel(row) }}</BaseBadge>
                </div>
              </div>
              <p class="mt-2 text-xs text-neutral-500">{{ t('admin.fundUnpaidDuty.givenOf', { given: money(row.given, row.currency), due: money(row.due, row.currency) }) }}</p>
            </div>
          </template>
        </div>

        <!-- Wider screens and print: the table. -->
        <div class="hidden overflow-x-auto rounded-[--radius-card] border border-neutral-200 bg-white shadow-[--shadow-card] sm:block print:block">
          <table class="min-w-full divide-y divide-neutral-200 text-sm">
            <thead class="bg-neutral-50 text-xs font-semibold uppercase tracking-wide text-neutral-500">
              <tr>
                <th class="w-10 px-3 py-3 text-left">{{ t('admin.fundUnpaidDuty.no') }}</th>
                <th class="px-3 py-3 text-left">{{ t('admin.fundUnpaidDuty.month') }}</th>
                <th class="px-3 py-3 text-left">{{ t('admin.fundUnpaidDuty.provider') }}</th>
                <th class="px-3 py-3 text-left">{{ t('admin.fundUnpaidDuty.fund') }}</th>
                <th class="px-3 py-3 text-right">{{ t('admin.fundUnpaidDuty.due') }}</th>
                <th class="px-3 py-3 text-right">{{ t('admin.fundUnpaidDuty.given') }}</th>
                <th class="px-3 py-3 text-right">{{ t('admin.fundUnpaidDuty.owes') }}</th>
                <th class="px-3 py-3 text-left">{{ t('admin.fundUnpaidDuty.status') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-neutral-100">
              <tr v-for="(row, i) in report.rows" :key="`${row.duty_id}-${row.month}`" :class="firstOfMonth(i) && i > 0 ? 'border-t-2 border-neutral-200' : ''">
                <td class="px-3 py-2 text-neutral-500">{{ i + 1 }}</td>
                <td class="whitespace-nowrap px-3 py-2" :class="firstOfMonth(i) ? 'font-semibold text-neutral-900' : 'text-neutral-400'">{{ formatMonth(row.month) }}</td>
                <td class="px-3 py-2">
                  <p class="whitespace-nowrap font-medium text-neutral-900">{{ row.name }}</p>
                  <p class="whitespace-nowrap text-xs text-neutral-500">{{ [row.code, row.phone].filter(Boolean).join(' · ') }}</p>
                </td>
                <td class="whitespace-nowrap px-3 py-2 text-neutral-700">{{ row.fund_name }}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right text-neutral-700">{{ money(row.due, row.currency) }}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right" :class="row.given > 0 ? 'text-neutral-800' : 'text-neutral-300'">{{ row.given > 0 ? money(row.given, row.currency) : '—' }}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right font-semibold text-danger-600">{{ money(row.owes, row.currency) }}</td>
                <td class="px-3 py-2"><BaseBadge :variant="statusVariant(row)">{{ statusLabel(row) }}</BaseBadge></td>
              </tr>
            </tbody>
            <tfoot class="border-t-2 border-neutral-300 bg-neutral-50 font-semibold text-neutral-900">
              <tr v-for="total in report.totals" :key="total.currency">
                <td class="px-3 py-2" colspan="6">{{ t('admin.fundUnpaidDuty.totalOwes', { currency: total.currency }) }}</td>
                <td class="whitespace-nowrap px-3 py-2 text-right text-danger-600">{{ money(total.owes, total.currency) }}</td>
                <td class="px-3 py-2"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </template>
    </div>
  </div>
</template>
