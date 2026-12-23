<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import DateInput from '@/components/ui/DateInput.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { preCertificatesService, type PreCertificate } from '@/services/preCertificates'
import { studentsService, type Student } from '@/services/students'
import { ApiRequestError } from '@/types/api'
import { todayIso, type CertificateMention } from '@/utils/certificate'

/**
 * Examination > Pre Certificate: add or edit one student's certificate,
 * with its details typed by hand — the student (searched by name or
 * code), book, course, exam date, mention, score, academic year, file code.
 */
const props = defineProps<{
  modelValue: boolean
  /** The certificate to edit, or null to add one. */
  certificate: PreCertificate | null
  books: { value: string; label: string }[]
  academicYears: { value: string; label: string }[]
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [] }>()

const { t } = useI18n()

const student = ref<{ id: number; name: string; code: string } | null>(null)
const studentSearch = ref('')
const studentResults = ref<Student[]>([])
const searching = ref(false)
let debounce: ReturnType<typeof setTimeout> | undefined

const form = reactive({
  book_id: '',
  course: '',
  exam_date: todayIso(),
  mention: 'good' as CertificateMention,
  score: '',
  academic_year_id: '',
  file_code: '',
  note: '',
})
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)
const saving = ref(false)

const mentionOptions = computed(() =>
  (['excellent', 'very_good', 'good'] as const).map((m) => ({ value: m, label: t(`admin.myScores.mentions.${m}`) })),
)

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    const c = props.certificate
    student.value = c?.student ? { id: c.student.id, name: c.student.name, code: c.student.student_code } : null
    studentSearch.value = ''
    studentResults.value = []
    form.book_id = c?.book ? String(c.book.id) : ''
    form.course = c?.course ?? ''
    form.exam_date = c?.exam_date ?? todayIso()
    form.mention = c?.mention ?? 'good'
    form.score = c?.score ?? ''
    form.academic_year_id = c?.academic_year ? String(c.academic_year.id) : ''
    form.file_code = c?.file_code ?? ''
    form.note = c?.note ?? ''
    errors.value = {}
    formError.value = null
  },
)

function onSearchInput() {
  clearTimeout(debounce)
  if (!studentSearch.value.trim()) {
    studentResults.value = []
    return
  }
  debounce = setTimeout(async () => {
    searching.value = true
    try {
      studentResults.value = (await studentsService.list({ search: studentSearch.value.trim(), per_page: 20 })).data
    } catch {
      studentResults.value = []
    } finally {
      searching.value = false
    }
  }, 350)
}

function pick(s: Student) {
  student.value = { id: s.id, name: s.full_name, code: s.student_code }
  studentResults.value = []
  studentSearch.value = ''
}

const err = (key: string) => errors.value[key]?.[0]

async function save() {
  if (!student.value) return
  saving.value = true
  errors.value = {}
  formError.value = null
  try {
    await preCertificatesService.save(props.certificate?.id ?? null, {
      student_id: student.value.id,
      book_id: form.book_id ? Number(form.book_id) : null,
      course: form.course.trim() || null,
      exam_date: form.exam_date,
      mention: form.mention,
      score: form.score.trim() === '' ? null : Number(form.score),
      academic_year_id: form.academic_year_id ? Number(form.academic_year_id) : null,
      file_code: form.file_code.trim() || null,
      note: form.note.trim() || null,
    })
    emit('saved')
    emit('update:modelValue', false)
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else formError.value = e instanceof ApiRequestError ? e.message : t('admin.preCertificate.saveFailed')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal
    :model-value="modelValue"
    size="lg"
    :title="t(certificate ? 'admin.preCertificate.editTitle' : 'admin.preCertificate.addTitle')"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <form id="pre-certificate-form" class="space-y-4" novalidate @submit.prevent="save">
      <BaseAlert v-if="formError" variant="danger">{{ formError }}</BaseAlert>

      <div>
        <label class="mb-1.5 block text-sm font-medium text-neutral-700">
          {{ t('admin.preCertificate.student') }} <span class="text-danger-600">*</span>
        </label>
        <div v-if="student" class="flex items-center justify-between rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
          <span>{{ student.name }} <span class="text-neutral-400">({{ student.code }})</span></span>
          <button type="button" class="font-medium text-secondary-600 hover:text-secondary-700" @click="student = null">
            {{ t('common.change') }}
          </button>
        </div>
        <template v-else>
          <input
            v-model="studentSearch"
            type="search"
            :placeholder="t('admin.preCertificate.searchStudent')"
            class="block w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
            @input="onSearchInput"
          />
          <p v-if="searching" class="mt-1 text-xs text-neutral-500">{{ t('admin.preCertificate.searching') }}</p>
          <ul v-if="studentResults.length > 0" class="mt-1 max-h-60 divide-y divide-neutral-100 overflow-y-auto rounded-lg border border-neutral-200">
            <li v-for="s in studentResults" :key="s.id">
              <button type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-neutral-50" @click="pick(s)">
                {{ s.full_name }} <span class="text-neutral-400">({{ s.student_code }})</span>
                <span v-if="s.english_name" class="text-neutral-500"> · {{ s.english_name }}</span>
              </button>
            </li>
          </ul>
        </template>
        <p v-if="err('student_id')" class="mt-1.5 text-sm text-danger-600">{{ err('student_id') }}</p>
        <p class="mt-1 text-xs text-neutral-500">{{ t('admin.preCertificate.studentHint') }}</p>
      </div>

      <div class="grid gap-4 sm:grid-cols-2">
        <div>
          <label class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.preCertificate.book') }}</label>
          <SearchableSelect v-model="form.book_id" :options="books" :placeholder="t('admin.preCertificate.pickBook')" />
          <p v-if="err('book_id')" class="mt-1.5 text-sm text-danger-600">{{ err('book_id') }}</p>
        </div>
        <BaseInput v-model="form.course" :label="t('admin.preCertificate.course')" :placeholder="t('admin.preCertificate.courseHint')" :error="err('course')" />
        <div>
          <label class="mb-1.5 block text-sm font-medium text-neutral-700">
            {{ t('admin.preCertificate.examDate') }} <span class="text-danger-600">*</span>
          </label>
          <DateInput v-model="form.exam_date" />
          <p v-if="err('exam_date')" class="mt-1.5 text-sm text-danger-600">{{ err('exam_date') }}</p>
        </div>
        <BaseSelect v-model="form.mention" :options="mentionOptions" :label="t('admin.preCertificate.mention')" :error="err('mention')" required />
        <BaseInput v-model="form.score" type="number" min="0" max="100" step="0.01" :label="t('admin.preCertificate.score')" :error="err('score')" />
        <BaseSelect v-model="form.academic_year_id" :options="[{ value: '', label: '—' }, ...academicYears]" :label="t('admin.preCertificate.academicYear')" :error="err('academic_year_id')" />
        <BaseInput v-model="form.file_code" :label="t('admin.preCertificate.fileCode')" :placeholder="t('admin.preCertificate.fileCodeHint')" :error="err('file_code')" />
        <BaseInput v-model="form.note" :label="t('admin.preCertificate.note')" :error="err('note')" />
      </div>
    </form>
    <template #footer>
      <div class="flex w-full flex-wrap justify-end gap-2">
        <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.cancel') }}</BaseButton>
        <BaseButton type="submit" form="pre-certificate-form" :loading="saving" :disabled="!student || !form.exam_date">{{ t('common.save') }}</BaseButton>
      </div>
    </template>
  </BaseModal>
</template>
