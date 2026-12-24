<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import { monthlyInvoicesService, type MonthlyPaymentDetails } from '@/services/monthlyInvoices'
import { ApiRequestError } from '@/types/api'
import { formatMoney } from '@/utils/currency'
import { formatDate } from '@/utils/date'

/**
 * Invoices > Monthly Invoice > Details: one student's monthly billing —
 * every monthly invoice (month 1, 2, …), what it charged, what was paid
 * and when, and what is still owed, with totals.
 */
const props = defineProps<{ modelValue: boolean; enrollmentId: number | null; studentName: string }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>()

const { t } = useI18n()
const details = ref<MonthlyPaymentDetails | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)

watch(
  () => [props.modelValue, props.enrollmentId] as const,
  async ([open, id]) => {
    if (!open || id === null) return
    loading.value = true
    error.value = null
    details.value = null
    try {
      details.value = await monthlyInvoicesService.payments(id)
    } catch (e) {
      error.value = e instanceof ApiRequestError ? e.message : t('admin.invoices.monthlyDetailsLoadFailed')
    } finally {
      loading.value = false
    }
  },
  { immediate: true },
)

const statusVariant: Record<string, 'success' | 'warning' | 'danger' | 'neutral' | 'primary'> = {
  DRAFT: 'neutral',
  ISSUED: 'primary',
  PARTIALLY_PAID: 'warning',
  PAID: 'success',
  OVERDUE: 'danger',
  CANCELLED: 'neutral',
  VOID: 'neutral',
  STOPPED: 'neutral',
}
const pascal = (value: string) =>
  value
    .toLowerCase()
    .split('_')
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join('')
const money = (amount: number, currency: string) => formatMoney(amount, currency === 'KHR' ? 'KHR' : 'USD')
</script>

<template>
  <BaseModal
    :model-value="modelValue"
    size="xl"
    :title="t('admin.invoices.monthlyDetailsTitle', { name: studentName })"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <BaseAlert v-else-if="error" variant="danger">{{ error }}</BaseAlert>
    <template v-else-if="details">
      <p class="mb-4 text-sm text-neutral-600">
        {{ [details.course, details.class].filter(Boolean).join(' · ') }}
        <template v-if="details.start_date"> · {{ t('admin.invoices.monthlyColumnStartDate') }} {{ formatDate(details.start_date) }}</template>
      </p>

      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-neutral-200 bg-neutral-50 text-xs font-semibold text-neutral-500 uppercase">
            <tr>
              <th class="px-3 py-2">{{ t('admin.invoices.monthlyColumnMonth') }}</th>
              <th class="px-3 py-2">{{ t('admin.invoices.columnNumber') }}</th>
              <th class="px-3 py-2">{{ t('admin.invoices.monthlyColumnPeriod') }}</th>
              <th class="px-3 py-2">{{ t('admin.invoices.columnDueDate') }}</th>
              <th class="px-3 py-2 text-right">{{ t('admin.invoices.columnTotal') }}</th>
              <th class="px-3 py-2 text-right">{{ t('admin.invoices.monthlyColumnPaid') }}</th>
              <th class="px-3 py-2 text-right">{{ t('admin.invoices.columnBalance') }}</th>
              <th class="px-3 py-2">{{ t('admin.invoices.columnStatus') }}</th>
              <th class="px-3 py-2">{{ t('admin.invoices.monthlyColumnPayments') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-neutral-100">
            <tr v-for="inv in details.invoices" :key="inv.id" :class="inv.month === null ? 'opacity-60' : ''">
              <td class="px-3 py-2 font-semibold whitespace-nowrap">{{ inv.month ?? '—' }}</td>
              <td class="px-3 py-2 whitespace-nowrap">
                <RouterLink :to="`/admin/invoices/${inv.id}`" class="font-medium text-primary-700 hover:underline">{{ inv.invoice_number }}</RouterLink>
              </td>
              <td class="px-3 py-2 whitespace-nowrap">
                <template v-if="inv.period_from">{{ formatDate(inv.period_from) }} – {{ formatDate(inv.period_to) }}</template>
                <template v-else>{{ formatDate(inv.invoice_date) }}</template>
              </td>
              <td class="px-3 py-2 whitespace-nowrap">{{ inv.due_date ? formatDate(inv.due_date) : '—' }}</td>
              <td class="px-3 py-2 text-right whitespace-nowrap">{{ money(inv.total, inv.currency) }}</td>
              <td class="px-3 py-2 text-right whitespace-nowrap text-success-700">{{ money(inv.paid, inv.currency) }}</td>
              <td class="px-3 py-2 text-right font-semibold whitespace-nowrap" :class="inv.balance > 0 && inv.month !== null ? 'text-danger-600' : ''">
                {{ money(inv.balance, inv.currency) }}
              </td>
              <td class="px-3 py-2">
                <BaseBadge :variant="statusVariant[inv.status] ?? 'neutral'">{{ t(`admin.invoices.status${pascal(inv.status)}`) }}</BaseBadge>
              </td>
              <td class="px-3 py-2">
                <p v-if="inv.payments.length === 0" class="text-neutral-400">{{ t('admin.invoices.monthlyNoPayment') }}</p>
                <p v-for="p in inv.payments" :key="p.id" class="whitespace-nowrap" :class="p.status !== 'COMPLETED' ? 'text-neutral-400 line-through' : ''">
                  {{ formatDate(p.payment_date) }} · {{ money(p.amount, p.currency) }} · {{ t(`admin.payments.method${pascal(p.payment_method)}`) }}
                  <span class="text-neutral-400">({{ p.payment_number }})</span>
                </p>
              </td>
            </tr>
          </tbody>
          <tfoot v-if="Object.keys(details.totals).length" class="border-t-2 border-neutral-200 font-semibold">
            <tr v-for="(sum, currency) in details.totals" :key="currency">
              <td class="px-3 py-2" colspan="4">{{ t('admin.invoices.monthlyTotals') }}</td>
              <td class="px-3 py-2 text-right whitespace-nowrap">{{ money(sum.total, String(currency)) }}</td>
              <td class="px-3 py-2 text-right whitespace-nowrap text-success-700">{{ money(sum.paid, String(currency)) }}</td>
              <td class="px-3 py-2 text-right whitespace-nowrap" :class="sum.balance > 0 ? 'text-danger-600' : ''">{{ money(sum.balance, String(currency)) }}</td>
              <td colspan="2"></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <p class="mt-3 text-xs text-neutral-500">{{ t('admin.invoices.monthlyDetailsHint') }}</p>
    </template>
  </BaseModal>
</template>
