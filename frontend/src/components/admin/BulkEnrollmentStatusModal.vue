<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import {
  enrollmentsService,
  enrollmentStatusesManageable,
  enrollmentStatusesRequiringReason,
  type BulkStatusResult,
  type EnrollmentStatus,
} from '@/services/enrollments'
import { ApiRequestError } from '@/types/api'
import { todayIso } from '@/utils/certificate'
import { formatDate } from '@/utils/date'

/**
 * Class > Students > Change status: one status for all the checked students.
 * Same rules as the row action (EnrollmentStatusModal), except unpaid invoices
 * are never closed here — those are chosen per student, one at a time.
 */
const props = defineProps<{
  modelValue: boolean
  enrollmentIds: number[]
}>()

const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [result: BulkStatusResult] }>()

const { t } = useI18n()

function statusKey(status: EnrollmentStatus): string {
  return status
    .split('_')
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join('')
}

const statusOptions = computed(() =>
  enrollmentStatusesManageable.map((status) => ({ value: status, label: t(`admin.enrollments.status${statusKey(status)}`) })),
)

const form = reactive({
  status: 'completed' as EnrollmentStatus,
  reason: '',
  effective_date: '',
  start_study_on: '',
})

const errors = ref<Record<string, string[]>>({})
const generalError = ref<string | null>(null)
const submitting = ref(false)

const reasonRequired = computed(() => enrollmentStatusesRequiringReason.includes(form.status))
const startRequired = computed(() => form.status === 'not_started')
const startHint = computed(() =>
  form.start_study_on > todayIso()
    ? t('admin.enrollments.startStudyLater', { date: formatDate(form.start_study_on) })
    : t('admin.enrollments.startStudyMustBeLater'),
)

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    form.status = 'completed'
    form.reason = ''
    form.effective_date = ''
    form.start_study_on = ''
    errors.value = {}
    generalError.value = null
  },
  { immediate: true },
)

async function submit() {
  if (props.enrollmentIds.length === 0) return

  submitting.value = true
  errors.value = {}
  generalError.value = null

  try {
    const result = await enrollmentsService.bulkChangeStatus({
      enrollment_ids: props.enrollmentIds,
      status: form.status,
      reason: reasonRequired.value ? form.reason : null,
      effective_date: reasonRequired.value ? form.effective_date : null,
      start_study_on: startRequired.value ? form.start_study_on || null : null,
    })
    emit('saved', result)
    emit('update:modelValue', false)
  } catch (error) {
    if (error instanceof ApiRequestError && error.errors) {
      errors.value = error.errors
      // Not tied to a field on this form: which students, the plan's student limit, a closed enrollment.
      generalError.value = error.fieldError('enrollment_ids') ?? error.fieldError('student_limit') ?? (errors.value.status ? null : error.message)
    } else {
      generalError.value = error instanceof ApiRequestError ? error.message : t('admin.enrollments.statusSaveFailed')
    }
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <BaseModal
    :model-value="modelValue"
    :title="t('admin.classStudents.changeStatusTitle', { count: enrollmentIds.length })"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <form class="space-y-4" @submit.prevent="submit">
      <BaseAlert v-if="generalError" variant="danger">{{ generalError }}</BaseAlert>

      <BaseSelect v-model="form.status" :options="statusOptions" :label="t('admin.enrollments.status')" :error="errors.status?.[0]" />

      <BaseInput
        v-if="startRequired"
        v-model="form.start_study_on"
        type="date"
        required
        :label="t('admin.enrollments.startStudyOn')"
        :hint="startHint"
        :error="errors.start_study_on?.[0]"
      />

      <template v-if="reasonRequired">
        <div>
          <label class="mb-1.5 block text-sm font-medium text-neutral-700">
            {{ t('admin.enrollments.statusReason') }} <span class="text-danger-600">*</span>
          </label>
          <textarea
            v-model="form.reason"
            rows="3"
            required
            class="block w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm text-neutral-900 shadow-sm transition-colors placeholder:text-neutral-400 focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
          />
          <p v-if="errors.reason?.[0]" class="mt-1.5 text-sm text-danger-600">{{ errors.reason[0] }}</p>
        </div>

        <BaseInput
          v-model="form.effective_date"
          type="date"
          required
          :label="t('admin.enrollments.statusEffectiveDate')"
          :error="errors.effective_date?.[0]"
        />

        <p class="text-sm text-neutral-500">{{ t('admin.classStudents.changeStatusNoInvoices') }}</p>
      </template>
    </form>

    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
      <BaseButton :loading="submitting" :disabled="enrollmentIds.length === 0" @click="submit">{{ t('common.save') }}</BaseButton>
    </template>
  </BaseModal>
</template>
