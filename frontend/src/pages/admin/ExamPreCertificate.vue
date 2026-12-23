<script setup lang="ts">
import { computed, onMounted, ref, shallowReactive, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import PhotoReceivedModal from '@/components/admin/PhotoReceivedModal.vue'
import PreCertificateFormModal from '@/components/admin/PreCertificateFormModal.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import DataTable from '@/components/ui/DataTable.vue'
import DateInput from '@/components/ui/DateInput.vue'
import { usePaginatedResource } from '@/composables/usePaginatedResource'
import { academicYearsService } from '@/services/academicYears'
import { booksService } from '@/services/books'
import { preCertificatesService, type PreCertificate } from '@/services/preCertificates'
import { staffCardDesignsService, type StaffCardDesign } from '@/services/staffCardDesigns'
import { useAdminUiStore } from '@/stores/adminUi'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { certificateValues, todayIso } from '@/utils/certificate'
import { formatDate } from '@/utils/date'
import { printImages } from '@/utils/printImage'
import { addWatermark, renderCardImage, type CardSide } from '@/utils/staffCardRender'

/**
 * Examination > Pre Certificate: a certificate given to a student with its
 * details typed by hand (book, course, exam date, mention, score) instead
 * of coming from Exams / Grades. Add the students, tick them, then Print
 * Certificate on a certificate design — the same printing as the
 * Certificate tab, Temporary watermark included — and mark them Issued.
 */
const { t } = useI18n()
const auth = useAuthStore()
const adminUi = useAdminUiStore()
const confirmDialog = useConfirmDialogStore()

const canCreate = computed(() => auth.can('exam-applications.create'))
const canUpdate = computed(() => auth.can('exam-applications.update'))
const canDelete = computed(() => auth.can('exam-applications.delete'))

// --- Filters + list ------------------------------------------------------------

const academicYearId = ref('')
const academicYears = ref<{ value: string; label: string }[]>([])
const onlyNotIssued = ref(false)
const search = ref('')
const books = ref<{ value: string; label: string }[]>([])

const { items, meta, loading, error, perPage, setPage, setSearch, setFilter, fetch } = usePaginatedResource<PreCertificate>((query) =>
  preCertificatesService.list(query),
)
const perPageOptions = [10, 25, 50, 100]

function onAcademicYearChange(value: string) {
  academicYearId.value = value
  selectedIds.value = []
  setFilter('academic_year_id', value)
}
function onNotIssuedChange() {
  selectedIds.value = []
  setFilter('issued', onlyNotIssued.value ? 'no' : '')
}
function onSearchInput() {
  selectedIds.value = []
  setSearch(search.value.trim())
}

const selectedIds = ref<number[]>([])
// Ticks survive paging: every row seen so far is remembered by id.
const seenRows = shallowReactive(new Map<number, PreCertificate>())
watch(items, (rows) => rows.forEach((row) => seenRows.set(row.id, row)), { immediate: true })
const selectedRows = computed(() => {
  const order = [...seenRows.keys()]
  return selectedIds.value
    .map((id) => seenRows.get(id))
    .filter((row): row is PreCertificate => row !== undefined)
    .sort((a, b) => order.indexOf(a.id) - order.indexOf(b.id))
})

const columns = computed(() => [
  { key: 'temporary', label: t('admin.examCertificate.columnTemporary') },
  { key: 'issued', label: t('admin.examCertificate.columnIssued') },
  { key: 'full_name', label: t('admin.exams.columnFullName') },
  { key: 'book', label: t('admin.preCertificate.book') },
  { key: 'course', label: t('admin.preCertificate.course') },
  { key: 'academic_year', label: t('admin.examCertificate.academicYear') },
  { key: 'exam_date', label: t('admin.preCertificate.examDate') },
  { key: 'score', label: t('admin.examCertificate.columnScore'), align: 'text-right' },
  { key: 'mention', label: t('admin.examCertificate.columnMention') },
  { key: 'actions', label: '' },
])

const mentionVariant: Record<string, 'success' | 'warning' | 'neutral'> = { excellent: 'success', very_good: 'success', good: 'warning' }

// --- Add / edit / delete ---------------------------------------------------------

const formOpen = ref(false)
const editing = ref<PreCertificate | null>(null)
function openForm(row: PreCertificate | null) {
  editing.value = row
  formOpen.value = true
}

const actionError = ref<string | null>(null)
async function remove(row: PreCertificate) {
  const ok = await confirmDialog.confirm({
    message: t('admin.preCertificate.deleteConfirm', { name: row.student?.name ?? '—' }),
    danger: true,
  })
  if (!ok) return
  actionError.value = null
  try {
    await preCertificatesService.remove(row.id)
    selectedIds.value = selectedIds.value.filter((id) => id !== row.id)
    seenRows.delete(row.id)
    await fetch()
  } catch {
    actionError.value = t('admin.preCertificate.deleteFailed')
  }
}

const issuedOpen = ref(false)

async function onSaved() {
  selectedIds.value = []
  await fetch()
}

// --- Print Certificate (the same as the Certificate tab) --------------------------

const canViewDesigns = computed(() => auth.can('certificate-designs.view'))
const designs = ref<StaffCardDesign[]>([])
const designId = ref('')
const design = computed(() => designs.value.find((d) => String(d.id) === designId.value) ?? null)
const designOptions = computed(() => designs.value.map((d) => ({ value: String(d.id), label: d.name })))
/** Shared with the Certificate tab, so both start on the same design. */
const DESIGN_KEY = 'exam-certificate-design'

async function loadDesigns() {
  if (!canViewDesigns.value) return
  const result = await staffCardDesignsService.list({ page: 1, per_page: 100 }, 'certificate')
  designs.value = result.data
  let remembered: string | null = null
  try {
    remembered = localStorage.getItem(DESIGN_KEY)
  } catch {
    // Storage blocked: just start with the first design.
  }
  designId.value = designs.value.some((d) => String(d.id) === remembered) ? remembered! : designs.value[0] ? String(designs.value[0].id) : ''
}
watch(designId, (id) => {
  try {
    if (id) localStorage.setItem(DESIGN_KEY, id)
  } catch {
    // Not remembered — fine.
  }
})

const issueDate = ref(todayIso())
const markTemporary = ref(true)
const temporary = ref(false)
const WATERMARK = 'បណ្តោះអាសន្ន'
const printing = ref(false)
const printNotice = ref<string | null>(null)

function sourceFor(row: PreCertificate, d: StaffCardDesign) {
  return {
    name_km: row.student?.name ?? null,
    name_en: row.student?.english_name ?? null,
    gender: row.student?.gender ?? null,
    date_of_birth: row.student?.date_of_birth ?? null,
    course: row.course,
    book: row.book?.title ?? null,
    exam_date: row.exam_date,
    mention: row.mention,
    score: row.score,
    file_code: row.file_code,
    student_code: row.student?.student_code ?? null,
    academic_year: row.academic_year?.name ?? null,
    photo_url: row.student?.photo_url ?? null,
    issue_date: issueDate.value || null,
    logoUrl: d.school_logo_url,
    signatureUrl: d.signature_url,
  }
}

async function printCertificates() {
  const d = design.value
  if (!d) return
  printing.value = true
  actionError.value = null
  printNotice.value = null
  const rows = selectedRows.value
  try {
    const sides = (['front', 'back'] as CardSide[]).filter((side) => d[`has_${side}`])
    const pages: Blob[] = []
    for (const row of rows) {
      const values = certificateValues(sourceFor(row, d))
      for (const side of sides) {
        const page = await renderCardImage(d, values, [side])
        pages.push(temporary.value ? await addWatermark(page, WATERMARK) : page)
      }
    }
    await printImages(pages, t('admin.examCertificate.printCertificate'), `${d.width_mm}mm ${d.height_mm}mm`)
  } catch {
    actionError.value = t('admin.examCertificate.printFailed')
    printing.value = false
    return
  }

  // A real certificate is only marked Issued with the Issued button, never by printing.
  if (!temporary.value || !markTemporary.value || !canUpdate.value || rows.length === 0) {
    printing.value = false
    return
  }
  try {
    if (issueDate.value && issueDate.value <= todayIso()) {
      await preCertificatesService.markIssued(rows.map((row) => row.id), issueDate.value, null, true)
      printNotice.value = t('admin.examCertificate.markedTemporary', { count: rows.length, date: formatDate(issueDate.value) })
      await onSaved()
    } else {
      printNotice.value = t('admin.examCertificate.futureNotMarked')
    }
  } catch {
    actionError.value = t('admin.examCertificate.markIssuedFailed')
  } finally {
    printing.value = false
  }
}

onMounted(async () => {
  void fetch()
  void loadDesigns().catch(() => {
    // No designs offered — the hint below says where to add one.
  })
  void booksService
    .listAll()
    .then((list) => {
      books.value = list.map((b) => ({ value: String(b.id), label: b.title })).sort((a, b) => a.label.localeCompare(b.label))
    })
    .catch(() => {
      // The book picker just stays empty.
    })
  const years = await academicYearsService.listAll().catch(() => [])
  academicYears.value = years.map((year) => ({ value: String(year.id), label: year.name }))
})
</script>

<template>
  <div>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.preCertificate.title') }}</h1>
        <p class="mt-1 max-w-3xl text-sm text-neutral-500">{{ t('admin.preCertificate.subtitle') }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <BaseButton variant="outline" :loading="printing" :disabled="selectedRows.length === 0 || !design" @click="printCertificates">
          {{ t('admin.examCertificate.printCertificate') }}<template v-if="selectedRows.length"> ({{ selectedRows.length }})</template>
        </BaseButton>
        <BaseButton v-if="canUpdate" variant="outline" :disabled="selectedIds.length === 0" @click="issuedOpen = true">
          {{ t('admin.examCertificate.issued') }}<template v-if="selectedIds.length"> ({{ selectedIds.length }})</template>
        </BaseButton>
        <BaseButton v-if="canCreate" @click="openForm(null)">{{ t('admin.preCertificate.add') }}</BaseButton>
      </div>
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-x-6 gap-y-3">
      <BaseSelect
        class="w-56"
        :model-value="academicYearId"
        :options="[{ value: '', label: t('admin.examCertificate.allAcademicYears') }, ...academicYears]"
        @update:model-value="onAcademicYearChange"
      />
      <input
        v-model="search"
        type="search"
        :placeholder="t('admin.preCertificate.searchHint')"
        class="block w-64 rounded-lg border border-neutral-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
        @input="onSearchInput"
      />
      <label class="inline-flex items-center gap-2 text-sm text-neutral-700">
        <input v-model="onlyNotIssued" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" @change="onNotIssuedChange" />
        {{ t('admin.examCertificate.onlyNotIssued') }}
      </label>
    </div>

    <!-- Print settings: the design, and one issue date for every ticked student -->
    <div class="mb-4 rounded-[--radius-card] border border-neutral-200 bg-white p-3 shadow-[--shadow-card]">
      <div class="flex flex-wrap items-end gap-x-4 gap-y-3">
        <div v-if="designs.length" class="w-full sm:w-64">
          <label class="mb-1 block text-sm font-medium text-neutral-700">{{ t('admin.examCertificate.design') }}</label>
          <BaseSelect v-model="designId" :options="designOptions" />
        </div>
        <div class="w-full sm:w-44">
          <label class="mb-1 block text-sm font-medium text-neutral-700">{{ t('admin.examCertificate.issueDate') }}</label>
          <DateInput v-model="issueDate" />
        </div>
        <label class="inline-flex items-center gap-2 pb-2 text-sm font-medium text-neutral-700">
          <input v-model="temporary" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
          {{ t('admin.examCertificate.temporary') }}
        </label>
        <label v-if="canUpdate && temporary" class="inline-flex items-center gap-2 pb-2 text-sm text-neutral-700">
          <input v-model="markTemporary" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
          {{ t('admin.examCertificate.markTemporaryOnPrint') }}
        </label>
      </div>
      <p v-if="!designs.length" class="mt-2 text-xs text-neutral-500">
        {{ canViewDesigns ? t('admin.examCertificate.noDesign') : t('admin.examCertificate.noDesignAccess') }}
        <RouterLink v-if="canViewDesigns" to="/admin/exams/certificate-designs" class="font-medium text-primary-700 hover:underline">{{ t('admin.examCertificate.addDesign') }}</RouterLink>
      </p>
      <p v-else class="mt-2 text-xs text-neutral-500">{{ t('admin.examCertificate.printHint') }}</p>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <BaseAlert v-if="actionError" variant="danger" class="mb-4">{{ actionError }}</BaseAlert>
    <BaseAlert v-if="printNotice" variant="success" class="mb-4">{{ printNotice }}</BaseAlert>

    <DataTable
      :columns="columns"
      :rows="items"
      row-key="id"
      :loading="loading"
      selectable
      :selected="selectedIds"
      :empty-message="t('admin.preCertificate.empty')"
      @update:selected="selectedIds = $event as number[]"
    >
      <template #cell-full_name="{ row }">
        <span class="font-medium text-neutral-900">{{ (row as PreCertificate).student?.name ?? '—' }}</span>
        <p v-if="(row as PreCertificate).student?.english_name" class="text-xs text-neutral-500">{{ (row as PreCertificate).student!.english_name }}</p>
      </template>
      <template #cell-book="{ row }">{{ (row as PreCertificate).book?.title ?? '—' }}</template>
      <template #cell-course="{ row }">{{ (row as PreCertificate).course ?? '—' }}</template>
      <template #cell-academic_year="{ row }">{{ (row as PreCertificate).academic_year?.name ?? '—' }}</template>
      <template #cell-exam_date="{ row }">{{ formatDate((row as PreCertificate).exam_date) }}</template>
      <template #cell-score="{ row }">
        <span class="font-semibold text-neutral-900">{{ (row as PreCertificate).score ?? '—' }}</span>
      </template>
      <template #cell-mention="{ row }">
        <BaseBadge :variant="mentionVariant[(row as PreCertificate).mention] ?? 'neutral'">
          {{ t(`admin.myScores.mentions.${(row as PreCertificate).mention}`) }}
        </BaseBadge>
      </template>
      <template #cell-temporary="{ row }">
        <BaseBadge v-if="(row as PreCertificate).temporary_issued_date" variant="warning">
          {{ formatDate((row as PreCertificate).temporary_issued_date) }}
        </BaseBadge>
        <span v-else class="text-sm text-neutral-400">{{ t('admin.examCertificate.notIssued') }}</span>
      </template>
      <template #cell-issued="{ row }">
        <template v-if="(row as PreCertificate).issued_date">
          <BaseBadge variant="success">✓ {{ formatDate((row as PreCertificate).issued_date) }}</BaseBadge>
          <p v-if="(row as PreCertificate).issued_remark" class="mt-1 max-w-56 text-xs text-neutral-500">{{ (row as PreCertificate).issued_remark }}</p>
        </template>
        <span v-else class="text-sm text-neutral-400">{{ t('admin.examCertificate.notIssued') }}</span>
      </template>
      <template #cell-actions="{ row }">
        <div class="flex justify-end gap-3 whitespace-nowrap text-sm">
          <button v-if="canUpdate" type="button" class="font-medium text-primary-700 hover:underline" @click="openForm(row as PreCertificate)">
            {{ t('admin.preCertificate.edit') }}
          </button>
          <button v-if="canDelete" type="button" class="font-medium text-danger-600 hover:underline" @click="remove(row as PreCertificate)">
            {{ t('admin.preCertificate.delete') }}
          </button>
        </div>
      </template>
    </DataTable>

    <div
      v-if="meta"
      class="fixed inset-x-0 bottom-[calc(3.5rem+env(safe-area-inset-bottom))] z-10 lg:bottom-0 mt-4 flex flex-col items-center gap-3 border-t border-neutral-200 bg-white/95 px-4 py-3 backdrop-blur sm:flex-row sm:justify-between sm:px-6"
      :class="adminUi.sidebarCollapsed ? 'lg:left-16' : 'lg:left-64'"
    >
      <label class="flex items-center gap-2 text-sm text-neutral-500">
        {{ t('admin.examCertificate.perPage') }}
        <select
          v-model.number="perPage"
          class="rounded-lg border border-neutral-300 py-1.5 pl-2 pr-7 text-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
        >
          <option v-for="option in perPageOptions" :key="option" :value="option">{{ option }}</option>
        </select>
      </label>
      <BasePagination :meta="meta" @update:page="setPage" />
    </div>

    <PreCertificateFormModal v-model="formOpen" :certificate="editing" :books="books" :academic-years="academicYears" @saved="fetch" />
    <PhotoReceivedModal v-model="issuedOpen" mode="issued" source="pre" :ids="selectedIds" @saved="onSaved" />
  </div>
</template>
