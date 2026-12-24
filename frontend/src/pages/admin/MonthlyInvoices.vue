<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import ContinueStudyModal from '@/components/admin/ContinueStudyModal.vue'
import InvoicesTabs from '@/components/admin/InvoicesTabs.vue'
import MonthlyPaymentDetailsModal from '@/components/admin/MonthlyPaymentDetailsModal.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import DataTable from '@/components/ui/DataTable.vue'
import { usePaginatedResource } from '@/composables/usePaginatedResource'
import { invoicesService } from '@/services/invoices'
import { monthlyInvoicesService, type MonthlyInvoice } from '@/services/monthlyInvoices'
import { monthlyStudentsService, type ContinuableStudent } from '@/services/monthlyStudents'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()
const canCreate = computed(() => auth.can('invoices.create'))
const canChangeCourse = computed(() => auth.can('enrollments.update'))

const { items, meta, loading, error, fetch, setPage, setSort, sort } = usePaginatedResource<MonthlyInvoice>((query) =>
  monthlyInvoicesService.list(query),
)

onMounted(fetch)

const columns = [
  { key: 'student', label: t('admin.invoices.columnStudent') },
  { key: 'course', label: t('admin.invoices.monthlyColumnCourse') },
  { key: 'class', label: t('admin.invoices.monthlyColumnClass') },
  { key: 'start_date', label: t('admin.invoices.monthlyColumnStartDate'), sortable: true },
  { key: 'end_date', label: t('admin.invoices.monthlyColumnEndDate') },
  { key: 'monthly_invoices_count', label: t('admin.invoices.monthlyColumnInvoicesSoFar'), align: 'text-right' },
  { key: 'next_payment_date', label: t('admin.invoices.monthlyColumnNextPayment') },
  { key: 'actions', label: t('admin.invoices.columnActions'), align: 'text-right' },
]

// --- Next invoice ---------------------------------------------------------------
// One row: next month's invoice, then open it to print or take the payment.
// Ticked rows: all of them at once, then a summary (and who couldn't be billed).

const selectedIds = ref<number[]>([])
const creating = ref(false)
const nextNotice = ref<string | null>(null)
const nextError = ref<string | null>(null)
const nextFailed = ref<string[]>([])

async function createNext(rows: MonthlyInvoice[]) {
  if (rows.length === 0) return
  const message =
    rows.length === 1
      ? t('admin.invoices.monthlyNextConfirmOne', { name: rows[0]!.student?.name ?? '—', date: formatDate(rows[0]!.next_payment_date) })
      : t('admin.invoices.monthlyNextConfirmMany', { count: rows.length })
  if (!(await confirmDialog.confirm({ message }))) return

  creating.value = true
  nextNotice.value = null
  nextError.value = null
  nextFailed.value = []
  try {
    const result = await monthlyInvoicesService.next(rows.map((row) => row.id))
    const names = new Map(rows.map((row) => [row.id, row.student?.name ?? '—']))
    nextFailed.value = result.failed.map((f) => `${f.student ?? names.get(f.enrollment_id) ?? '—'}: ${f.message}`)
    if (rows.length === 1 && result.created.length === 1) {
      await router.push(`/admin/invoices/${result.created[0]!.invoice_id}`)
      return
    }
    nextNotice.value = t('admin.invoices.monthlyNextDone', { count: result.created.length })
    selectedIds.value = []
    await fetch()
  } catch (e) {
    nextError.value = e instanceof ApiRequestError ? e.message : t('admin.invoices.monthlyNextFailed')
  } finally {
    creating.value = false
  }
}

const selectedRows = computed(() => items.value.filter((row) => selectedIds.value.includes(row.id)))

// --- Details: every monthly invoice of one student, with its payments ----------
const detailsOpen = ref(false)
const detailsRow = ref<MonthlyInvoice | null>(null)
function openDetails(row: MonthlyInvoice) {
  detailsRow.value = row
  detailsOpen.value = true
}

// --- New course: go on to another course in the same class, no exam needed ----
const courseOpen = ref(false)
const courseStudents = ref<ContinuableStudent[]>([])
const courseLoadingId = ref<number | null>(null)
const courseNotice = ref<string | null>(null)
const courseError = ref<string | null>(null)
async function openNewCourse(row: MonthlyInvoice) {
  courseNotice.value = null
  courseError.value = null
  courseLoadingId.value = row.id
  try {
    courseStudents.value = await monthlyStudentsService.continuable({ enrollment_ids: [row.id] })
    if (courseStudents.value.length === 0) courseError.value = t('admin.continueStudy.notPossible')
    else courseOpen.value = true
  } catch (e) {
    courseError.value = e instanceof ApiRequestError ? e.message : t('admin.continueStudy.saveFailed')
  } finally {
    courseLoadingId.value = null
  }
}
function onCourseSaved(count: number) {
  courseNotice.value = t('admin.continueStudy.done', { count })
  fetch()
}

const reprintError = ref<string | null>(null)
const reprintingId = ref<number | null>(null)

async function reprint(row: MonthlyInvoice) {
  if (row.latest_invoice_id === null || row.latest_invoice_number === null) return

  reprintError.value = null
  reprintingId.value = row.id

  try {
    await invoicesService.downloadPdf(row.latest_invoice_id, row.latest_invoice_number)
  } catch (e) {
    reprintError.value = e instanceof ApiRequestError ? e.message : t('admin.invoices.downloadFailed')
  } finally {
    reprintingId.value = null
  }
}
</script>

<template>
  <div>
    <InvoicesTabs />

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <BaseAlert v-if="reprintError" variant="danger" class="mb-4">{{ reprintError }}</BaseAlert>
    <BaseAlert v-if="nextError" variant="danger" class="mb-4">{{ nextError }}</BaseAlert>
    <BaseAlert v-if="courseError" variant="danger" class="mb-4">{{ courseError }}</BaseAlert>
    <BaseAlert v-if="courseNotice" variant="success" class="mb-4">{{ courseNotice }}</BaseAlert>
    <BaseAlert v-if="nextNotice" variant="success" class="mb-4">{{ nextNotice }}</BaseAlert>
    <BaseAlert v-if="nextFailed.length" variant="warning" class="mb-4">
      <p class="font-medium">{{ t('admin.invoices.monthlyNextSkipped') }}</p>
      <ul class="mt-1 list-disc pl-5 text-sm">
        <li v-for="line in nextFailed" :key="line">{{ line }}</li>
      </ul>
    </BaseAlert>

    <div v-if="canCreate" class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-neutral-500">{{ t('admin.invoices.monthlyNextHint') }}</p>
      <BaseButton :loading="creating" :disabled="selectedRows.length === 0" @click="createNext(selectedRows)">
        {{ t('admin.invoices.monthlyNextSelected') }}<template v-if="selectedRows.length"> ({{ selectedRows.length }})</template>
      </BaseButton>
    </div>

    <DataTable
      :columns="columns"
      :rows="items"
      row-key="id"
      :loading="loading"
      :sort="sort"
      :empty-message="t('admin.invoices.monthlyEmptyMessage')"
      :selectable="canCreate"
      :selected="selectedIds"
      @update:selected="selectedIds = $event as number[]"
      @sort="(col) => setSort(sort === col ? `-${col}` : col)"
    >
      <template #cell-student="{ row }">
        <button type="button" class="text-left font-medium text-primary-700 hover:underline" @click="openDetails(row as MonthlyInvoice)">
          {{ row.student?.name ?? '—' }}
        </button>
      </template>
      <template #cell-course="{ row }">{{ row.course ?? '—' }}</template>
      <template #cell-class="{ row }">{{ row.class ?? '—' }}</template>
      <template #cell-start_date="{ row }">{{ formatDate(row.start_date) }}</template>
      <template #cell-end_date="{ row }">{{ formatDate(row.end_date) }}</template>
      <template #cell-next_payment_date="{ row }">{{ formatDate(row.next_payment_date) }}</template>
      <template #cell-actions="{ row }">
        <div class="flex justify-end gap-4">
          <button type="button" class="text-sm font-medium text-primary-700 hover:text-primary-800" @click="openDetails(row as MonthlyInvoice)">
            {{ t('admin.invoices.monthlyDetailsAction') }}
          </button>
          <button
            v-if="canCreate"
            type="button"
            class="text-sm font-medium text-primary-700 hover:text-primary-800 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="creating"
            @click="createNext([row as MonthlyInvoice])"
          >
            {{ t('admin.invoices.monthlyNextAction') }}
          </button>
          <button
            v-if="canChangeCourse"
            type="button"
            class="text-sm font-medium text-primary-700 hover:text-primary-800 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="courseLoadingId === row.id"
            @click="openNewCourse(row as MonthlyInvoice)"
          >
            {{ courseLoadingId === row.id ? t('common.loading') : t('admin.continueStudy.newCourseAction') }}
          </button>
          <button
            type="button"
            class="text-sm font-medium text-primary-700 hover:text-primary-800 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="row.latest_invoice_id === null || reprintingId === row.id"
            @click="reprint(row)"
          >
            {{ reprintingId === row.id ? t('common.loading') : t('admin.invoices.monthlyReprintAction') }}
          </button>
        </div>
      </template>
    </DataTable>

    <BasePagination v-if="meta" :meta="meta" sticky class="mt-4" @update:page="setPage" />

    <ContinueStudyModal v-model="courseOpen" :students="courseStudents" direct @saved="onCourseSaved" />
    <MonthlyPaymentDetailsModal v-model="detailsOpen" :enrollment-id="detailsRow?.id ?? null" :student-name="detailsRow?.student?.name ?? ''" />
  </div>
</template>
