<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import LeavingInvoices from '@/components/admin/LeavingInvoices.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import {
  enrollmentsService,
  enrollmentStatusesManageable,
  enrollmentStatusesRequiringReason,
  type Enrollment,
  type EnrollmentStatus,
} from '@/services/enrollments'
import type { CloseInvoice } from '@/services/leavingDebts'
import { ApiRequestError } from '@/types/api'
import { todayIso } from '@/utils/certificate'
import { formatDate } from '@/utils/date'

const props = defineProps<{
  modelValue: boolean
  enrollment: Enrollment | null
}>()

const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [] }>()

const { t } = useI18n()

function statusKey(status: EnrollmentStatus): string {
  return status
    .split('_')
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join('')
}

const statusOptions = enrollmentStatusesManageable.map((status) => ({ value: status, label: t(`admin.enrollments.status${statusKey(status)}`) }))

const form = reactive({
  status: 'active' as EnrollmentStatus,
  reason: '',
  effective_date: '',
  start_study_on: '',
})

const errors = ref<Record<string, string[]>>({})
const generalError = ref<string | null>(null)
const submitting = ref(false)
/**
 * Set when a student returns to Studying but their old table went to someone
 * else meanwhile — the server clears it (see EnrollmentService::changeStatus()),
 * so the dialog stays open to say so instead of closing silently.
 */
const clearedTableName = ref<string | null>(null)

/** Not started needs a start study date still to come, or the nightly job makes it Studying again. */
const startRequired = computed(() => form.status === 'not_started')
const startHint = computed(() =>
  form.start_study_on > todayIso()
    ? t('admin.enrollments.startStudyLater', { date: formatDate(form.start_study_on) })
    : t('admin.enrollments.startStudyMustBeLater'),
)

const reasonRequired = computed(() => enrollmentStatusesRequiringReason.includes(form.status))

// --- Unpaid invoices ---------------------------------------------------------
// Changing the status never touches the student's invoices by itself, so
// money still owed is shown right here — otherwise the debt is easy to forget
// once the student leaves the Studying lists. Abandoned and Stopped can also
// choose invoices not to collect; Suspended students may come back.

const leaving = computed(() => form.status === 'abandoned' || form.status === 'stopped')
const closeInvoices = ref<CloseInvoice[]>([])

watch(
  () => [props.modelValue, props.enrollment] as const,
  ([open, enrollment]) => {
    if (!open || !enrollment) return

    form.status = enrollment.status === 'dropped' ? 'active' : enrollment.status
    // Blank on every open — a new status change is a fresh reason, not an
    // edit of the last one (the full history is in the status-history modal).
    form.reason = ''
    form.effective_date = ''
    // The saved date only helps while it is still to come.
    form.start_study_on = enrollment.start_study_on && enrollment.start_study_on > todayIso() ? enrollment.start_study_on : ''
    errors.value = {}
    generalError.value = null
    clearedTableName.value = null
    closeInvoices.value = []
  },
  { immediate: true },
)

async function submit() {
  if (!props.enrollment) return

  submitting.value = true
  errors.value = {}
  generalError.value = null

  try {
    const updated = await enrollmentsService.changeStatus(props.enrollment.id, {
      status: form.status,
      reason: reasonRequired.value ? form.reason : null,
      effective_date: reasonRequired.value ? form.effective_date : null,
      start_study_on: startRequired.value ? form.start_study_on || null : null,
      ...(leaving.value && closeInvoices.value.length ? { close_invoices: closeInvoices.value } : {}),
    })
    emit('saved')

    if (props.enrollment.table_id !== null && updated.table_id === null) {
      clearedTableName.value = props.enrollment.table?.name ?? ''
      return
    }
    emit('update:modelValue', false)
  } catch (error) {
    if (error instanceof ApiRequestError && error.errors) {
      errors.value = error.errors
      // The school's plan is full (back office billing): not tied to any one field.
      generalError.value = error.fieldError('student_limit') ?? null
    } else {
      generalError.value = error instanceof ApiRequestError ? error.message : t('admin.enrollments.statusSaveFailed')
    }
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" :title="t('admin.enrollments.changeStatus')" @update:model-value="emit('update:modelValue', $event)">
    <form v-if="enrollment" class="space-y-4" @submit.prevent="submit">
      <BaseAlert v-if="generalError" variant="danger">{{ generalError }}</BaseAlert>
      <BaseAlert v-if="clearedTableName !== null" variant="warning">
        {{ t('admin.enrollments.tableClearedOnReturn', { table: clearedTableName }) }}
      </BaseAlert>

      <div class="rounded-lg bg-neutral-50 px-3 py-2 text-sm text-neutral-600">
        {{ enrollment.student.full_name }} — {{ enrollment.class.name }} — {{ enrollment.course_package?.name ?? '—' }}
      </div>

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

        <LeavingInvoices
          v-if="modelValue"
          v-model="closeInvoices"
          :student-id="enrollment.student.id"
          :ending="[enrollment.id]"
          :leaving="leaving"
          :error="errors.close_invoices?.[0]"
        />
      </template>
    </form>

    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
      <BaseButton v-if="clearedTableName === null" :loading="submitting" @click="submit">{{ t('common.save') }}</BaseButton>
    </template>
  </BaseModal>
</template>
