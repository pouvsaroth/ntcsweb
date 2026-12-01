<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import InvoicesTabs from '@/components/admin/InvoicesTabs.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import { leavingDebtsService, owedText, type LeftOwingStudent } from '@/services/leavingDebts'
import { useAuthStore } from '@/stores/auth'
import { ApiRequestError } from '@/types/api'
import { formatMoney } from '@/utils/currency'
import { formatDate } from '@/utils/date'

/**
 * Invoices > Left but still owes: students who left a course (or the school)
 * with money still owed, with phone numbers to follow up. Payments and
 * Stop payment / Cancel are on each invoice.
 */
const { t } = useI18n()
const auth = useAuthStore()
const canOpenStudent = computed(() => auth.can('students.view'))

const rows = ref<LeftOwingStudent[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const search = ref('')

const squash = (text: string | null) => (text ?? '').toLowerCase().replace(/\s+/g, '')

const shown = computed(() => {
  const q = squash(search.value)
  if (!q) return rows.value
  return rows.value.filter((row) =>
    [
      row.name,
      row.student_code,
      row.phone,
      ...row.guardians.flatMap((g) => [g.name, g.phone]),
      ...row.left.flatMap((l) => [l.course, l.class]),
      ...row.invoices.map((i) => i.invoice_number),
    ].some((text) => squash(text).includes(q)),
  )
})

const leftSchool = (row: LeftOwingStudent) => row.status === 'withdrawn' || row.status === 'transferred'
const statusText = (status: string) => t(`admin.enrollments.status${status.charAt(0).toUpperCase()}${status.slice(1)}`)
const tel = (phone: string) => `tel:${phone.replace(/[^\d+]/g, '')}`

/** The student's own number first, then the guardians'. */
const phones = (row: LeftOwingStudent) => [...(row.phone ? [{ name: null as string | null, phone: row.phone }] : []), ...row.guardians]

onMounted(async () => {
  try {
    rows.value = await leavingDebtsService.list()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.leftOwing.loadFailed')
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div>
    <InvoicesTabs />

    <div class="mb-4">
      <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.leftOwing.title') }}</h1>
      <p class="mt-1 text-sm text-neutral-500">{{ t('admin.leftOwing.subtitle') }}</p>
    </div>

    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <BaseAlert v-else-if="error" variant="danger">{{ error }}</BaseAlert>
    <EmptyState v-else-if="rows.length === 0" :title="t('admin.leftOwing.emptyTitle')" :message="t('admin.leftOwing.emptyMessage')" />

    <template v-else>
      <div class="mb-4 sm:max-w-md">
        <BaseInput v-model="search" type="search" :label="t('admin.discountStudents.search')" :placeholder="t('admin.leftOwing.searchPlaceholder')" />
      </div>
      <p v-if="shown.length === 0" class="rounded-lg bg-neutral-50 px-3 py-6 text-center text-sm text-neutral-500">{{ t('admin.discountStudents.noMatch') }}</p>
      <p v-else class="mb-3 text-sm text-neutral-600">
        {{ t('admin.leftOwing.count', { students: shown.length, total: owedText(shown.flatMap((row) => row.invoices)) }) }}
      </p>

      <!-- Phone: one card per student. -->
      <div class="space-y-3 sm:hidden">
        <div v-for="row in shown" :key="row.id" class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 text-sm shadow-[--shadow-card]">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <RouterLink v-if="canOpenStudent" :to="`/admin/students/${row.id}`" class="font-semibold text-primary-700">{{ row.name }}</RouterLink>
              <p v-else class="font-semibold text-neutral-900">{{ row.name }}</p>
              <p class="text-xs text-neutral-500">{{ row.student_code }}</p>
            </div>
            <p class="shrink-0 text-right font-semibold text-danger-600">{{ owedText(row.invoices) }}</p>
          </div>
          <div class="mt-1 flex flex-wrap gap-1">
            <BaseBadge v-if="leftSchool(row)" variant="danger">{{ t(`studentRecord.statuses.${row.status}`) }}</BaseBadge>
            <BaseBadge v-if="row.studying" variant="success">{{ t('admin.leftOwing.studying') }}</BaseBadge>
          </div>
          <p v-for="(p, i) in phones(row)" :key="i" class="mt-2">
            <a :href="tel(p.phone)" class="font-medium text-primary-700">{{ p.phone }}</a>
            <span v-if="p.name" class="text-neutral-500"> · {{ p.name }}</span>
          </p>
          <div v-for="l in row.left" :key="l.id" class="mt-2 border-t border-neutral-100 pt-2">
            <p class="text-neutral-800">{{ [l.course, l.class].filter(Boolean).join(' · ') || '—' }}</p>
            <p class="text-xs text-neutral-500">{{ [statusText(l.status), l.date && formatDate(l.date), l.reason].filter(Boolean).join(' · ') }}</p>
          </div>
          <div class="mt-2 border-t border-neutral-100 pt-2">
            <div v-for="invoice in row.invoices" :key="invoice.id" class="flex justify-between gap-2">
              <RouterLink :to="`/admin/invoices/${invoice.id}`" class="text-primary-700">{{ invoice.invoice_number }}</RouterLink>
              <span>{{ formatMoney(invoice.balance, invoice.currency) }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Wider screens: table. -->
      <div v-if="shown.length" class="hidden overflow-x-auto rounded-[--radius-card] border border-neutral-200 bg-white shadow-[--shadow-card] sm:block">
        <table class="min-w-full divide-y divide-neutral-200 text-sm">
          <thead class="bg-neutral-50 text-left text-xs font-semibold uppercase tracking-wide text-neutral-500">
            <tr>
              <th class="px-3 py-3">{{ t('admin.discountStudents.student') }}</th>
              <th class="px-3 py-3">{{ t('admin.leftOwing.phone') }}</th>
              <th class="px-3 py-3">{{ t('admin.leftOwing.left') }}</th>
              <th class="px-3 py-3">{{ t('admin.leftOwing.invoices') }}</th>
              <th class="px-3 py-3 text-right">{{ t('admin.leftOwing.owes') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-neutral-100 align-top">
            <tr v-for="row in shown" :key="row.id">
              <td class="px-3 py-2">
                <RouterLink v-if="canOpenStudent" :to="`/admin/students/${row.id}`" class="font-medium text-primary-700 hover:underline">{{ row.name }}</RouterLink>
                <p v-else class="font-medium text-neutral-900">{{ row.name }}</p>
                <p class="text-xs text-neutral-500">{{ row.student_code }}</p>
                <div class="mt-1 flex flex-wrap gap-1">
                  <BaseBadge v-if="leftSchool(row)" variant="danger">{{ t(`studentRecord.statuses.${row.status}`) }}</BaseBadge>
                  <BaseBadge v-if="row.studying" variant="success">{{ t('admin.leftOwing.studying') }}</BaseBadge>
                </div>
              </td>
              <td class="px-3 py-2">
                <p v-for="(p, i) in phones(row)" :key="i">
                  <a :href="tel(p.phone)" class="whitespace-nowrap text-neutral-800 hover:underline">{{ p.phone }}</a>
                  <span v-if="p.name" class="text-xs text-neutral-500"> · {{ p.name }}</span>
                </p>
                <span v-if="phones(row).length === 0">—</span>
              </td>
              <td class="px-3 py-2">
                <div v-for="l in row.left" :key="l.id" class="mb-1 last:mb-0">
                  <p class="text-neutral-800">{{ [l.course, l.class].filter(Boolean).join(' · ') || '—' }}</p>
                  <p class="text-xs text-neutral-500">{{ [statusText(l.status), l.date && formatDate(l.date), l.reason].filter(Boolean).join(' · ') }}</p>
                </div>
                <span v-if="row.left.length === 0">—</span>
              </td>
              <td class="whitespace-nowrap px-3 py-2">
                <p v-for="invoice in row.invoices" :key="invoice.id">
                  <RouterLink :to="`/admin/invoices/${invoice.id}`" class="text-primary-700 hover:underline">{{ invoice.invoice_number }}</RouterLink>
                  <span class="text-xs text-neutral-500"> · {{ formatDate(invoice.invoice_date) }} · {{ formatMoney(invoice.balance, invoice.currency) }}</span>
                </p>
              </td>
              <td class="whitespace-nowrap px-3 py-2 text-right font-semibold text-danger-600">{{ owedText(row.invoices) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>
