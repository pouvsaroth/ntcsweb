<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import InvoicesTabs from '@/components/admin/InvoicesTabs.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import DateInput from '@/components/ui/DateInput.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import EmptyState from '@/components/ui/EmptyState.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { monthlyStudentsService, type MonthlyCourseAssignment, type MonthlyStudent } from '@/services/monthlyStudents'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/**
 * Invoices > Monthly students: every studying student who pays by month,
 * and the courses they study on that payment, each with a start and end
 * date (e.g. MS Word for two weeks, then Excel). "Send to Exam" takes the
 * book of the course studied that day.
 */
const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()
const canEdit = computed(() => auth.can('enrollments.update'))
const canOpenStudent = computed(() => auth.can('students.view'))

const rows = ref<MonthlyStudent[]>([])
const courses = ref<{ id: number; name: string }[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const message = ref<string | null>(null)
const search = ref('')
const onlyWithout = ref(false)

const squash = (text: string | null | undefined) => (text ?? '').toLowerCase().replace(/\s+/g, '')

const current = (row: MonthlyStudent) => row.assignments.find((a) => a.id === row.current_assignment_id) ?? null

const shown = computed(() => {
  const q = squash(search.value)
  return rows.value.filter((row) => {
    if (onlyWithout.value && row.current_assignment_id !== null) return false
    if (!q) return true
    return [row.student.name, row.student.student_code, row.student.phone, row.course, row.class, ...row.assignments.map((a) => a.course_package?.name)].some((text) =>
      squash(text).includes(q),
    )
  })
})
const withoutCount = computed(() => rows.value.filter((row) => row.current_assignment_id === null).length)

const period = (a: MonthlyCourseAssignment) => `${formatDate(a.start_date)} – ${a.end_date ? formatDate(a.end_date) : t('admin.monthlyStudents.noEnd')}`

async function load() {
  try {
    const result = await monthlyStudentsService.list()
    rows.value = result.rows
    courses.value = result.courses
    error.value = null
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.monthlyStudents.loadFailed')
  } finally {
    loading.value = false
  }
}
onMounted(load)

// ── Add / edit a course ────────────────────────────────────────────────
const modalOpen = ref(false)
const saving = ref(false)
const editing = ref<MonthlyCourseAssignment | null>(null)
const forRow = ref<MonthlyStudent | null>(null)
const form = reactive({ course_package_id: '', start_date: '', end_date: '', note: '' })
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)

const courseOptions = computed(() => {
  const options = courses.value.map((c) => ({ value: String(c.id), label: c.name }))
  // A course turned off since keeps showing on its own row.
  const own = editing.value?.course_package
  if (own && !options.some((o) => o.value === String(own.id))) options.unshift({ value: String(own.id), label: own.name })
  return options
})

const today = () => new Date().toLocaleDateString('en-CA')

function openAdd(row: MonthlyStudent) {
  forRow.value = row
  editing.value = null
  // Next course starts the day after the last one ended, else today.
  const last = row.assignments[row.assignments.length - 1]
  let start = today()
  if (last?.end_date) {
    const next = new Date(`${last.end_date}T00:00:00`)
    next.setDate(next.getDate() + 1)
    start = next.toLocaleDateString('en-CA')
  }
  Object.assign(form, { course_package_id: '', start_date: start, end_date: '', note: '' })
  errors.value = {}
  formError.value = null
  modalOpen.value = true
}

function openEdit(row: MonthlyStudent, a: MonthlyCourseAssignment) {
  forRow.value = row
  editing.value = a
  Object.assign(form, { course_package_id: a.course_package ? String(a.course_package.id) : '', start_date: a.start_date, end_date: a.end_date ?? '', note: a.note ?? '' })
  errors.value = {}
  formError.value = null
  modalOpen.value = true
}

async function save() {
  if (!forRow.value) return
  saving.value = true
  errors.value = {}
  formError.value = null
  const input = {
    course_package_id: Number(form.course_package_id),
    start_date: form.start_date,
    end_date: form.end_date || null,
    note: form.note || null,
  }
  try {
    if (editing.value) await monthlyStudentsService.update(editing.value.id, input)
    else await monthlyStudentsService.create(forRow.value.enrollment_id, input)
    message.value = t('admin.monthlyStudents.saved', { name: forRow.value.student.name })
    modalOpen.value = false
    await load()
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else formError.value = e instanceof ApiRequestError ? e.message : t('admin.monthlyStudents.saveFailed')
  } finally {
    saving.value = false
  }
}

async function remove(row: MonthlyStudent, a: MonthlyCourseAssignment) {
  const ok = await confirmDialog.confirm({
    message: t('admin.monthlyStudents.deleteConfirm', { course: a.course_package?.name ?? '—', name: row.student.name }),
    danger: true,
  })
  if (!ok) return
  try {
    await monthlyStudentsService.remove(a.id)
    message.value = t('admin.monthlyStudents.deleted')
    await load()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.monthlyStudents.saveFailed')
  }
}
</script>

<template>
  <div>
    <InvoicesTabs />

    <div class="mb-4">
      <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.monthlyStudents.title') }}</h1>
      <p class="mt-1 text-sm text-neutral-500">{{ t('admin.monthlyStudents.subtitle') }}</p>
    </div>

    <BaseAlert v-if="message" variant="success" class="mb-4">{{ message }}</BaseAlert>

    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <BaseAlert v-else-if="error" variant="danger">{{ error }}</BaseAlert>
    <EmptyState v-else-if="rows.length === 0" :title="t('admin.monthlyStudents.emptyTitle')" :message="t('admin.monthlyStudents.emptyMessage')" />

    <template v-else>
      <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
        <div class="sm:w-96">
          <BaseInput v-model="search" type="search" :label="t('admin.discountStudents.search')" :placeholder="t('admin.monthlyStudents.searchPlaceholder')" />
        </div>
        <label class="inline-flex items-center gap-2 pb-2 text-sm text-neutral-700">
          <input v-model="onlyWithout" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
          {{ t('admin.monthlyStudents.onlyWithout', { count: withoutCount }) }}
        </label>
      </div>

      <p v-if="shown.length === 0" class="rounded-lg bg-neutral-50 px-3 py-6 text-center text-sm text-neutral-500">{{ t('admin.discountStudents.noMatch') }}</p>
      <p v-else class="mb-3 text-sm text-neutral-600">{{ t('admin.monthlyStudents.count', { students: shown.length }) }}</p>

      <!-- Phone: one card per student. -->
      <div class="space-y-3 sm:hidden">
        <div v-for="row in shown" :key="row.enrollment_id" class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 text-sm shadow-[--shadow-card]">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <RouterLink v-if="canOpenStudent" :to="`/admin/students/${row.student.id}`" class="font-semibold text-primary-700">{{ row.student.name }}</RouterLink>
              <p v-else class="font-semibold text-neutral-900">{{ row.student.name }}</p>
              <p class="text-xs text-neutral-500">{{ [row.student.student_code, row.student.phone].filter(Boolean).join(' · ') }}</p>
            </div>
            <BaseButton v-if="canEdit" size="sm" variant="outline" @click="openAdd(row)">{{ t('admin.monthlyStudents.add') }}</BaseButton>
          </div>
          <p class="mt-2 text-xs text-neutral-500">{{ t('admin.monthlyStudents.paysFor') }}: {{ [row.course, row.class].filter(Boolean).join(' · ') || '—' }}</p>
          <div class="mt-2">
            <BaseBadge v-if="current(row)" variant="success">{{ current(row)?.course_package?.name }}</BaseBadge>
            <BaseBadge v-else variant="warning">{{ t('admin.monthlyStudents.noCourseToday') }}</BaseBadge>
          </div>
          <div v-for="a in row.assignments" :key="a.id" class="mt-2 flex items-start justify-between gap-2 border-t border-neutral-100 pt-2">
            <div class="min-w-0">
              <p class="text-neutral-800" :class="{ 'font-semibold': a.id === row.current_assignment_id }">{{ a.course_package?.name ?? '—' }}</p>
              <p class="text-xs text-neutral-500">{{ period(a) }}<template v-if="a.note"> · {{ a.note }}</template></p>
            </div>
            <div v-if="canEdit" class="flex shrink-0 items-center gap-2">
              <EditIconButton @click="openEdit(row, a)" />
              <button type="button" class="text-xs font-medium text-danger-600 hover:text-red-700" @click="remove(row, a)">{{ t('admin.monthlyStudents.delete') }}</button>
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
              <th class="px-3 py-3">{{ t('admin.monthlyStudents.paysFor') }}</th>
              <th class="px-3 py-3">{{ t('admin.monthlyStudents.studyingNow') }}</th>
              <th class="px-3 py-3">{{ t('admin.monthlyStudents.courses') }}</th>
              <th v-if="canEdit" class="px-3 py-3"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-neutral-100 align-top">
            <tr v-for="row in shown" :key="row.enrollment_id">
              <td class="px-3 py-2">
                <RouterLink v-if="canOpenStudent" :to="`/admin/students/${row.student.id}`" class="font-medium text-primary-700 hover:underline">{{ row.student.name }}</RouterLink>
                <p v-else class="font-medium text-neutral-900">{{ row.student.name }}</p>
                <p class="text-xs text-neutral-500">{{ [row.student.student_code, row.student.phone].filter(Boolean).join(' · ') }}</p>
              </td>
              <td class="px-3 py-2">
                <p class="text-neutral-800">{{ row.course ?? '—' }}</p>
                <p class="text-xs text-neutral-500">{{ [row.class, row.study_start && t('admin.monthlyStudents.since', { date: formatDate(row.study_start) })].filter(Boolean).join(' · ') }}</p>
              </td>
              <td class="px-3 py-2">
                <template v-if="current(row)">
                  <p class="font-medium text-neutral-900">{{ current(row)?.course_package?.name }}</p>
                  <p class="text-xs text-neutral-500">{{ period(current(row)!) }}</p>
                </template>
                <BaseBadge v-else variant="warning">{{ t('admin.monthlyStudents.noCourseToday') }}</BaseBadge>
              </td>
              <td class="px-3 py-2">
                <div v-for="a in row.assignments" :key="a.id" class="mb-1 flex items-start gap-2 last:mb-0">
                  <div class="min-w-0 flex-1">
                    <p class="text-neutral-800" :class="{ 'font-semibold': a.id === row.current_assignment_id }">{{ a.course_package?.name ?? '—' }}</p>
                    <p class="text-xs text-neutral-500">{{ period(a) }}<template v-if="a.note"> · {{ a.note }}</template></p>
                  </div>
                  <div v-if="canEdit" class="flex shrink-0 items-center gap-2">
                    <EditIconButton @click="openEdit(row, a)" />
                    <button type="button" class="text-xs font-medium text-danger-600 hover:text-red-700" @click="remove(row, a)">{{ t('admin.monthlyStudents.delete') }}</button>
                  </div>
                </div>
                <span v-if="row.assignments.length === 0" class="text-neutral-400">—</span>
              </td>
              <td v-if="canEdit" class="whitespace-nowrap px-3 py-2 text-right">
                <BaseButton size="sm" variant="outline" @click="openAdd(row)">{{ t('admin.monthlyStudents.add') }}</BaseButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <BaseModal v-model="modalOpen" :title="editing ? t('admin.monthlyStudents.editTitle') : t('admin.monthlyStudents.addTitle')">
      <p v-if="forRow" class="mb-4 text-sm text-neutral-600">
        {{ forRow.student.name }} · {{ t('admin.monthlyStudents.paysFor') }}: {{ forRow.course ?? '—' }}
      </p>
      <BaseAlert v-if="formError" variant="danger" class="mb-4">{{ formError }}</BaseAlert>
      <form id="monthly-course-form" class="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2" @submit.prevent="save">
        <div class="sm:col-span-2">
          <SearchableSelect
            v-model="form.course_package_id"
            :options="courseOptions"
            :label="t('admin.monthlyStudents.course')"
            :placeholder="t('admin.monthlyStudents.pickCourse')"
            :error="errors.course_package_id?.[0]"
            required
          />
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.monthlyStudents.startDate') }} <span class="text-danger-600">*</span></label>
          <DateInput v-model="form.start_date" required :invalid="!!errors.start_date" />
          <p v-if="errors.start_date" class="mt-1 text-xs text-danger-600">{{ errors.start_date[0] }}</p>
        </div>
        <div>
          <label class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.monthlyStudents.endDate') }}</label>
          <DateInput v-model="form.end_date" :min="form.start_date || undefined" :invalid="!!errors.end_date" />
          <p v-if="errors.end_date" class="mt-1 text-xs text-danger-600">{{ errors.end_date[0] }}</p>
          <p v-else class="mt-1 text-xs text-neutral-500">{{ t('admin.monthlyStudents.endHint') }}</p>
        </div>
        <div class="sm:col-span-2">
          <BaseInput v-model="form.note" :label="t('admin.monthlyStudents.note')" :error="errors.note?.[0]" />
        </div>
      </form>
      <template #footer>
        <BaseButton variant="outline" @click="modalOpen = false">{{ t('common.close') }}</BaseButton>
        <BaseButton type="submit" form="monthly-course-form" :loading="saving" :disabled="!form.course_package_id || !form.start_date">{{ t('admin.monthlyStudents.save') }}</BaseButton>
      </template>
    </BaseModal>
  </div>
</template>
