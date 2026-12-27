<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import ActionIconButton from '@/components/ui/ActionIconButton.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import LookupSelect from '@/components/ui/LookupSelect.vue'
import { usePaginatedResource } from '@/composables/usePaginatedResource'
import { lookupsService } from '@/services/lookups'
import { studentsService, type Student, type StudentDetailInput, type StudentDetailKind } from '@/services/students'
import { useAdminUiStore } from '@/stores/adminUi'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/**
 * Students > Guardians and Students > Education history: every student
 * studying now, one line per guardian (or school). A student with none still
 * has a line, with those columns blank. Pages count students, not lines.
 */
const props = defineProps<{ kind: StudentDetailKind }>()

interface Field {
  key: string
  label: string
  type?: 'date' | 'email' | 'guardian_type'
  required?: boolean
  hint?: string
}
/** A saved guardian or school, as plain fields. */
type Detail = { id: number } & Record<string, string | number | null>

const { t, locale } = useI18n()
const auth = useAuthStore()
const adminUi = useAdminUiStore()
const confirmDialog = useConfirmDialogStore()
const canManage = computed(() => auth.can('students.update'))
const isGuardians = computed(() => props.kind === 'guardians')

const fields = computed<Field[]>(() =>
  isGuardians.value
    ? [
        { key: 'guardian_name', label: t('admin.students.guardianName'), required: true },
        { key: 'guardian_type', label: t('admin.students.guardianType'), type: 'guardian_type', required: true },
        { key: 'phone', label: t('admin.students.guardianPhone'), required: true },
        { key: 'email', label: t('admin.students.guardianEmail'), type: 'email' },
        { key: 'address', label: t('admin.students.guardianAddress') },
        { key: 'remark', label: t('admin.students.guardianRemark') },
      ]
    : [
        { key: 'school_name', label: t('admin.students.schoolName'), required: true },
        { key: 'address', label: t('admin.students.schoolAddress'), required: true },
        { key: 'start_date', label: t('admin.students.startDate'), type: 'date', required: true },
        { key: 'end_date', label: t('admin.students.endDate'), type: 'date', hint: t('admin.students.endDateHint') },
        { key: 'skill', label: t('admin.students.skill'), required: true },
        { key: 'detail', label: t('admin.students.detail'), required: true },
      ],
)
const nameKey = computed(() => (isGuardians.value ? 'guardian_name' : 'school_name'))
const addLabel = computed(() => t(isGuardians.value ? 'admin.students.addGuardian' : 'admin.students.addEducation'))

const { items, meta, loading, error, perPage, setPage, setSearch, fetch } = usePaginatedResource<Student>((query) =>
  studentsService.listStudying(props.kind, query),
)
const perPageOptions = [10, 25, 50, 100]

function details(student: Student): Detail[] {
  return (student[props.kind] ?? []) as unknown as Detail[]
}
/** The student's lines; a single null one (blank columns) when nothing is recorded. */
function lines(student: Student): (Detail | null)[] {
  const rows = details(student)
  return rows.length ? rows : [null]
}

const guardianTypes = ref<Record<string, string>>({})
async function loadGuardianTypes(): Promise<void> {
  if (!isGuardians.value) return
  try {
    const options = await lookupsService.values('GUARDIAN_TYPE', locale.value)
    guardianTypes.value = Object.fromEntries(options.map((o) => [o.code, o.name]))
  } catch {
    // Not fatal: the stored relationship is shown as it is.
  }
}
watch(locale, loadGuardianTypes)
onMounted(() => {
  void fetch()
  void loadGuardianTypes()
})

function show(row: Detail | null, field: Field): string {
  const value = row?.[field.key]
  if (value === null || value === undefined || value === '') return ''
  if (field.type === 'date') return formatDate(String(value))
  if (field.type === 'guardian_type') return guardianTypes.value[String(value)] ?? String(value)
  return String(value)
}

// --- Add / edit ---------------------------------------------------------------
const formOpen = ref(false)
const student = ref<Student | null>(null)
const editingId = ref<number | null>(null)
const form = ref<Record<string, string>>({})
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)
const saving = ref(false)
const formTitle = computed(() => {
  if (editingId.value === null) return addLabel.value
  return t(isGuardians.value ? 'admin.students.detailTabs.editGuardian' : 'admin.students.detailTabs.editEducation')
})

function open(forStudent: Student, row: Detail | null): void {
  student.value = forStudent
  editingId.value = row?.id ?? null
  form.value = Object.fromEntries(fields.value.map((f) => [f.key, String(row?.[f.key] ?? '')]))
  errors.value = {}
  formError.value = null
  formOpen.value = true
}

async function save(): Promise<void> {
  if (!student.value || saving.value) return
  saving.value = true
  errors.value = {}
  formError.value = null
  const input: StudentDetailInput = Object.fromEntries(fields.value.map((f) => [f.key, form.value[f.key]?.trim() || null]))
  try {
    if (editingId.value === null) await studentsService.addDetail(props.kind, student.value.id, input)
    else await studentsService.updateDetail(props.kind, student.value.id, editingId.value, input)
    formOpen.value = false
    await fetch()
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else formError.value = e instanceof ApiRequestError ? e.message : t('admin.students.saveFailed')
  } finally {
    saving.value = false
  }
}

const deleteError = ref<string | null>(null)
async function remove(forStudent: Student, row: Detail): Promise<void> {
  deleteError.value = null
  const message = t('admin.students.detailTabs.deleteConfirm', { name: String(row[nameKey.value] ?? ''), student: forStudent.full_name })
  if (!(await confirmDialog.confirm({ message, danger: true }))) return
  try {
    await studentsService.removeDetail(props.kind, forStudent.id, row.id)
    await fetch()
  } catch (e) {
    deleteError.value = e instanceof ApiRequestError ? e.message : t('admin.students.detailTabs.deleteFailed')
  }
}
</script>

<template>
  <div>
    <div class="mb-6">
      <input
        type="search"
        :placeholder="t('admin.students.detailTabs.search')"
        :aria-label="t('admin.students.detailTabs.search')"
        class="block w-full max-w-sm rounded-lg border border-neutral-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
        @input="setSearch(($event.target as HTMLInputElement).value)"
      />
    </div>

    <BaseAlert v-if="error || deleteError" variant="danger" class="mb-4">{{ error || deleteError }}</BaseAlert>

    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <p v-else-if="items.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">
      {{ t('admin.students.detailTabs.empty') }}
    </p>

    <template v-else>
      <!-- Phone: a card per student -->
      <ul class="space-y-3 sm:hidden">
        <li v-for="s in items" :key="s.id" class="rounded-[--radius-card] border border-neutral-200 bg-white p-3 shadow-[--shadow-card]">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <RouterLink :to="`/admin/students/${s.id}`" class="block truncate text-sm font-medium text-primary-700 hover:underline">{{ s.full_name }}</RouterLink>
              <p class="truncate text-xs text-neutral-500">{{ [s.english_name, s.student_code].filter(Boolean).join(' · ') }}</p>
            </div>
            <BaseButton v-if="canManage" size="sm" variant="outline" class="shrink-0" @click="open(s, null)">{{ addLabel }}</BaseButton>
          </div>
          <div v-for="row in details(s)" :key="row.id" class="mt-3 border-t border-neutral-100 pt-2">
            <dl class="space-y-0.5 text-sm">
              <div v-for="field in fields" :key="field.key" class="flex gap-2">
                <dt class="w-28 shrink-0 text-neutral-500">{{ field.label }}</dt>
                <dd class="min-w-0 break-words text-neutral-800">{{ show(row, field) }}</dd>
              </div>
            </dl>
            <div v-if="canManage" class="mt-2 flex gap-4 text-sm">
              <button type="button" class="font-medium text-secondary-700 hover:underline" @click="open(s, row)">{{ t('common.edit') }}</button>
              <button type="button" class="font-medium text-danger-600 hover:underline" @click="remove(s, row)">{{ t('common.remove') }}</button>
            </div>
          </div>
        </li>
      </ul>

      <!-- Desktop: a table, the student's cells spanning all their lines -->
      <div class="hidden overflow-x-auto rounded-[--radius-card] border border-neutral-200 bg-white sm:block">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-neutral-200 bg-neutral-50">
            <tr>
              <th scope="col" class="px-4 py-3 font-medium text-neutral-600">{{ t('admin.students.detailTabs.student') }}</th>
              <th scope="col" class="px-4 py-3 font-medium whitespace-nowrap text-neutral-600">{{ t('admin.students.columnCode') }}</th>
              <th v-for="field in fields" :key="field.key" scope="col" class="px-4 py-3 font-medium whitespace-nowrap text-neutral-600">{{ field.label }}</th>
              <th v-if="canManage" scope="col" class="px-4 py-3 text-right font-medium text-neutral-600">{{ t('admin.students.columnActions') }}</th>
            </tr>
          </thead>
          <tbody v-for="s in items" :key="s.id" class="border-b border-neutral-100 last:border-b-0">
            <tr v-for="(row, index) in lines(s)" :key="row?.id ?? 'none'" class="align-top">
              <template v-if="index === 0">
                <td :rowspan="lines(s).length" class="px-4 py-3">
                  <RouterLink :to="`/admin/students/${s.id}`" class="font-medium whitespace-nowrap text-primary-700 hover:underline">{{ s.full_name }}</RouterLink>
                  <p v-if="s.english_name" class="text-xs text-neutral-500">{{ s.english_name }}</p>
                </td>
                <td :rowspan="lines(s).length" class="px-4 py-3 whitespace-nowrap text-neutral-700">{{ s.student_code }}</td>
              </template>
              <td v-for="field in fields" :key="field.key" class="px-4 py-3 text-neutral-700" :class="field.type === 'date' || field.key === 'phone' ? 'whitespace-nowrap' : ''">
                {{ show(row, field) }}
              </td>
              <td v-if="canManage" class="px-4 py-2">
                <div class="flex justify-end">
                  <ActionIconButton v-if="index === 0" :title="addLabel" @click="open(s, null)">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                  </ActionIconButton>
                  <template v-if="row">
                    <EditIconButton @click="open(s, row)" />
                    <ActionIconButton :title="t('common.remove')" variant="danger" @click="remove(s, row)">
                      <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 7h12M9.5 7V4.5h5V7M10 11v6M14 11v6M7 7l1 13h8l1-13" /></svg>
                    </ActionIconButton>
                  </template>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- Same fixed bar as the Students tab (see Students.vue). -->
    <div
      v-if="meta"
      class="fixed inset-x-0 bottom-[calc(3.5rem+env(safe-area-inset-bottom))] z-10 mt-4 flex flex-col items-center gap-3 border-t border-neutral-200 bg-white/95 px-4 py-3 backdrop-blur sm:flex-row sm:justify-between sm:px-6 lg:bottom-0"
      :class="adminUi.sidebarCollapsed ? 'lg:left-16' : 'lg:left-64'"
    >
      <label class="flex items-center gap-2 text-sm text-neutral-500">
        {{ t('admin.students.perPage') }}
        <select
          v-model.number="perPage"
          class="rounded-lg border border-neutral-300 py-1.5 pl-2 pr-7 text-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
        >
          <option v-for="option in perPageOptions" :key="option" :value="option">{{ option }}</option>
        </select>
      </label>
      <BasePagination :meta="meta" @update:page="setPage" />
    </div>

    <BaseModal v-model="formOpen" size="lg" :title="formTitle">
      <form id="student-detail-form" class="space-y-4" novalidate @submit.prevent="save">
        <BaseAlert v-if="formError" variant="danger">{{ formError }}</BaseAlert>
        <p v-if="student" class="text-sm text-neutral-600">
          {{ t('admin.students.detailTabs.student') }}: <span class="font-medium text-neutral-900">{{ student.full_name }}</span> ({{ student.student_code }})
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
          <template v-for="field in fields" :key="field.key">
            <LookupSelect
              v-if="field.type === 'guardian_type'"
              :model-value="form[field.key] ?? ''"
              category="GUARDIAN_TYPE"
              :label="field.label"
              :placeholder="t('admin.students.selectGuardianType')"
              :required="field.required"
              :error="errors[field.key]?.[0]"
              @update:model-value="form[field.key] = $event"
            />
            <BaseInput
              v-else
              :model-value="form[field.key] ?? ''"
              :type="field.type ?? 'text'"
              :label="field.label"
              :hint="field.hint"
              :required="field.required"
              :error="errors[field.key]?.[0]"
              @update:model-value="form[field.key] = $event"
            />
          </template>
        </div>
      </form>
      <template #footer>
        <div class="flex w-full flex-wrap justify-end gap-2">
          <BaseButton variant="outline" @click="formOpen = false">{{ t('common.cancel') }}</BaseButton>
          <BaseButton type="submit" form="student-detail-form" :loading="saving">{{ t('common.save') }}</BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
