<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import { leavingDebtsService, owedText, type CloseInvoice, type UnpaidInvoice } from '@/services/leavingDebts'
import { useAuthStore } from '@/stores/auth'
import { formatMoney } from '@/utils/currency'
import { formatDate } from '@/utils/date'

/**
 * The student's unpaid invoices, in the windows that change a status. When the
 * student is leaving, each one either stays owed or is not collected any more
 * (v-model: the ones not to collect). Needs invoices.view; choosing needs
 * invoices.cancel. Show it with v-if so it loads again each time.
 */
const props = defineProps<{
  studentId: number
  /** The enrollments this change ends; 'all' = every one. */
  ending: number[] | 'all'
  /** Abandoned, Stopped or left the school. Otherwise (Suspended) the invoices are only shown. */
  leaving: boolean
  error?: string
}>()
const chosen = defineModel<CloseInvoice[]>({ required: true })

const { t } = useI18n()
const auth = useAuthStore()
const canView = computed(() => auth.can('invoices.view'))
const canChoose = computed(() => props.leaving && auth.can('invoices.cancel'))

const invoices = ref<UnpaidInvoice[]>([])
const state = ref<'loading' | 'ready' | 'failed'>('loading')

watch(
  () => props.studentId,
  async (id) => {
    invoices.value = []
    chosen.value = []
    state.value = 'loading'
    if (!canView.value) return
    try {
      const rows = await leavingDebtsService.unpaid(id)
      if (id !== props.studentId) return
      invoices.value = rows
      state.value = 'ready'
    } catch {
      if (id === props.studentId) state.value = 'failed'
    }
  },
  { immediate: true },
)

const isClosed = (invoice: UnpaidInvoice) => chosen.value.some((row) => row.id === invoice.id)

function choose(invoice: UnpaidInvoice, close: boolean) {
  const rest = chosen.value.filter((row) => row.id !== invoice.id)
  chosen.value = close ? [...rest, { id: invoice.id, balance: invoice.balance }] : rest
}

const coverNames = (invoice: UnpaidInvoice) => [...new Set(invoice.covers.map((cover) => cover.name))].join(', ')

/** Courses on this invoice the student keeps studying after this change. */
function alsoStudying(invoice: UnpaidInvoice): string {
  const { ending } = props
  if (ending === 'all') return ''
  const names = invoice.covers.filter((cover) => cover.enrollment_ids?.some((id) => !ending.includes(id))).map((cover) => cover.name)
  return [...new Set(names)].join(', ')
}
</script>

<template>
  <template v-if="canView">
    <p v-if="state === 'loading'" class="text-sm text-neutral-500">{{ t('common.loading') }}</p>
    <BaseAlert v-else-if="state === 'failed'" variant="warning">{{ t('admin.leftOwing.unpaidFailed') }}</BaseAlert>
    <p v-else-if="invoices.length === 0" class="text-sm text-neutral-500">{{ t('admin.enrollments.noUnpaidInvoices') }}</p>

    <BaseAlert v-else variant="warning">
      <p class="font-semibold">{{ t('admin.enrollments.unpaidInvoicesTitle', { count: invoices.length, total: owedText(invoices) }) }}</p>
      <ul class="mt-2 space-y-2">
        <li v-for="invoice in invoices" :key="invoice.id" class="rounded-lg border border-neutral-200 bg-white p-3 text-neutral-800">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <a :href="`/admin/invoices/${invoice.id}`" target="_blank" rel="noopener" class="font-medium text-primary-700 hover:underline">
                {{ invoice.invoice_number }}
              </a>
              <span class="ml-2 text-xs text-neutral-500">{{ formatDate(invoice.invoice_date) }}</span>
              <p class="text-xs text-neutral-500">{{ coverNames(invoice) }}</p>
            </div>
            <div class="shrink-0 text-right">
              <p class="font-medium text-danger-600">{{ formatMoney(invoice.balance, invoice.currency) }}</p>
              <p v-if="invoice.paid_amount > 0" class="text-xs text-neutral-500">
                {{ t('admin.leftOwing.paid', { amount: formatMoney(invoice.paid_amount, invoice.currency) }) }}
              </p>
            </div>
          </div>

          <template v-if="canChoose">
            <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm">
              <label class="flex items-center gap-2">
                <input type="radio" :name="`unpaid-${invoice.id}`" :checked="!isClosed(invoice)" @change="choose(invoice, false)" />
                {{ t('admin.leftOwing.stillOwes') }}
              </label>
              <label class="flex items-center gap-2">
                <input type="radio" :name="`unpaid-${invoice.id}`" :checked="isClosed(invoice)" @change="choose(invoice, true)" />
                {{ t('admin.leftOwing.dontCollect') }}
              </label>
            </div>
            <template v-if="isClosed(invoice)">
              <p class="mt-1 text-xs text-neutral-600">
                {{ t(invoice.paid_amount > 0 ? 'admin.leftOwing.willStop' : 'admin.leftOwing.willCancel') }}
              </p>
              <p v-if="alsoStudying(invoice)" class="mt-1 text-xs font-medium text-danger-600">
                {{ t('admin.leftOwing.alsoStudying', { courses: alsoStudying(invoice) }) }}
              </p>
            </template>
          </template>
        </li>
      </ul>
      <p v-if="canChoose" class="mt-2 text-xs">{{ t('admin.leftOwing.choiceHint') }}</p>
      <p v-else class="mt-2 text-xs">{{ t(leaving ? 'admin.leftOwing.noPermission' : 'admin.enrollments.unpaidInvoicesHint') }}</p>
    </BaseAlert>
  </template>
  <p v-if="error" class="text-sm text-danger-600" role="alert">{{ error }}</p>
</template>
