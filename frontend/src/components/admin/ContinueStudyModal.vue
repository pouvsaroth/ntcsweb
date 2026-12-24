<script setup lang="ts">
import { reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import DateInput from '@/components/ui/DateInput.vue'
import { monthlyStudentsService, type ContinuableStudent } from '@/services/monthlyStudents'
import { ApiRequestError } from '@/types/api'
import { todayIso } from '@/utils/certificate'

/**
 * After a monthly student finishes a course (scored on Grades, or Not Exam on
 * Exams): Completed, or Studying — then a new course in the same class from
 * a start date, as a new enrollment with its own Enrollment Code that keeps
 * the monthly billing (backend EnrollmentService::continueMonthly()).
 */
const props = defineProps<{
  modelValue: boolean
  students: ContinuableStudent[]
  /** "New course" from Monthly Invoice: no exam, straight to Studying. */
  direct?: boolean
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [count: number] }>()

const { t } = useI18n()

interface Choice {
  next: 'completed' | 'studying'
  course_package_id: string
  start_on: string
}
const choices = reactive<Record<number, Choice>>({})
const saving = ref(false)
const error = ref<string | null>(null)

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    error.value = null
    for (const key of Object.keys(choices)) delete choices[Number(key)]
    for (const s of props.students) {
      // Suggest the next course of the class, not the one just finished.
      const other = s.courses.find((c) => c.id !== s.course_package_id)
      choices[s.enrollment_id] = { next: props.direct ? 'studying' : 'completed', course_package_id: other ? String(other.id) : '', start_on: todayIso() }
    }
  },
  { immediate: true },
)

const courseOptions = (s: ContinuableStudent) => s.courses.map((c) => ({ value: String(c.id), label: c.name }))

async function save() {
  const items = props.students
    .filter((s) => choices[s.enrollment_id]?.next === 'studying')
    .map((s) => ({
      enrollment_id: s.enrollment_id,
      course_package_id: Number(choices[s.enrollment_id]!.course_package_id),
      start_on: choices[s.enrollment_id]!.start_on,
    }))
  if (items.length === 0) {
    emit('update:modelValue', false)
    return
  }
  if (items.some((i) => !i.course_package_id || !i.start_on)) {
    error.value = t('admin.continueStudy.pickCourse')
    return
  }
  saving.value = true
  error.value = null
  try {
    await monthlyStudentsService.continue(items)
    emit('saved', items.length)
    emit('update:modelValue', false)
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) error.value = Object.values(e.errors).flat()[0] ?? e.message
    else error.value = e instanceof ApiRequestError ? e.message : t('admin.continueStudy.saveFailed')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" size="xl" :title="direct ? t('admin.continueStudy.directTitle') : t('admin.continueStudy.title')" @update:model-value="emit('update:modelValue', $event)">
    <p class="mb-4 text-sm text-neutral-600">{{ direct ? t('admin.continueStudy.directIntro') : t('admin.continueStudy.intro') }}</p>
    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>

    <div class="space-y-3">
      <div v-for="s in students" :key="s.enrollment_id" class="rounded-lg border border-neutral-200 p-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="font-medium text-neutral-900">{{ s.student.name }} <span class="text-sm text-neutral-400">({{ s.enrollments_code ?? s.student.student_code }})</span></p>
            <p class="text-sm text-neutral-500">{{ [s.course, s.class].filter(Boolean).join(' · ') }}</p>
          </div>
          <div v-if="choices[s.enrollment_id] && !direct" class="inline-flex overflow-hidden rounded-lg border border-neutral-300 text-sm">
            <button
              type="button"
              class="px-3 py-1.5"
              :class="choices[s.enrollment_id]!.next === 'completed' ? 'bg-primary-600 text-white' : 'bg-white text-neutral-700 hover:bg-neutral-50'"
              @click="choices[s.enrollment_id]!.next = 'completed'"
            >
              {{ t('admin.continueStudy.completed') }}
            </button>
            <button
              type="button"
              class="border-l border-neutral-300 px-3 py-1.5"
              :class="choices[s.enrollment_id]!.next === 'studying' ? 'bg-primary-600 text-white' : 'bg-white text-neutral-700 hover:bg-neutral-50'"
              @click="choices[s.enrollment_id]!.next = 'studying'"
            >
              {{ t('admin.continueStudy.studying') }}
            </button>
          </div>
        </div>
        <div v-if="choices[s.enrollment_id]?.next === 'studying'" class="mt-3 grid gap-3 sm:grid-cols-2">
          <BaseSelect
            v-model="choices[s.enrollment_id]!.course_package_id"
            :options="courseOptions(s)"
            :label="t('admin.continueStudy.newCourse')"
            :placeholder="t('admin.continueStudy.pickCourse')"
            required
          />
          <div>
            <label class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.continueStudy.startOn') }} <span class="text-danger-600">*</span></label>
            <DateInput v-model="choices[s.enrollment_id]!.start_on" />
          </div>
          <p class="text-xs text-neutral-500 sm:col-span-2">{{ t('admin.continueStudy.studyingHint') }}</p>
        </div>
      </div>
    </div>

    <template #footer>
      <div class="flex w-full flex-wrap justify-end gap-2">
        <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.cancel') }}</BaseButton>
        <BaseButton :loading="saving" @click="save">{{ t('common.save') }}</BaseButton>
      </div>
    </template>
  </BaseModal>
</template>
