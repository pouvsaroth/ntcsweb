<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseMultiSelect from '@/components/ui/BaseMultiSelect.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import {
  studentEvaluationsService,
  type EvaluationForm,
  type EvaluationRound,
  type EvaluationRoundStatus,
} from '@/services/studentEvaluations'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/**
 * Student evaluation > Rounds: a form open to students from one day to
 * another, for every studying student or chosen classes. Each student
 * answers once; the round's results open from its card.
 */
const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()
const canManage = computed(() => auth.can('student-evaluations.manage'))

const rounds = ref<EvaluationRound[]>([])
const forms = ref<EvaluationForm[]>([])
const classes = ref<{ id: number; name: string; status: string }[]>([])
const loading = ref(false)
const error = ref<string | null>(null)

const statusVariant: Record<EvaluationRoundStatus, 'primary' | 'success' | 'neutral'> = { upcoming: 'primary', open: 'success', closed: 'neutral' }

async function load() {
  loading.value = true
  error.value = null
  try {
    rounds.value = await studentEvaluationsService.rounds()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.loadFailed')
  } finally {
    loading.value = false
  }
}

const percent = (round: EvaluationRound) => (round.eligible ? Math.round((round.submitted / round.eligible) * 100) : 0)

// --- Add / edit -------------------------------------------------------------------------------

const formOpen = ref(false)
const editing = ref<EvaluationRound | null>(null)
const today = () => new Date().toISOString().slice(0, 10)
const inDays = (days: number) => new Date(Date.now() + days * 86400000).toISOString().slice(0, 10)
const form = reactive({ name: '', form_id: '', opens_on: '', closes_on: '', all_classes: true, class_ids: [] as string[], note: '' })
const errors = ref<Record<string, string[]>>({})
const saveError = ref<string | null>(null)
const saving = ref(false)

const formOptions = computed(() =>
  forms.value
    .filter((f) => f.is_active || String(f.id) === form.form_id)
    .map((f) => ({ value: String(f.id), label: `${f.name} (${t('admin.studentEvaluation.questionsN', { count: f.questions.length })})` })),
)
const classOptions = computed(() => classes.value.map((c) => ({ value: String(c.id), label: c.name })))
const scopeOptions = computed(() => [
  { value: 'all', label: t('admin.studentEvaluation.allClasses') },
  { value: 'some', label: t('admin.studentEvaluation.someClasses') },
])

async function open(round: EvaluationRound | null) {
  editing.value = round
  errors.value = {}
  saveError.value = null
  if (forms.value.length === 0 || classes.value.length === 0) {
    const [formList, classList] = await Promise.all([
      studentEvaluationsService.forms().catch(() => [] as EvaluationForm[]),
      studentEvaluationsService.classOptions().catch(() => []),
    ])
    forms.value = formList
    classes.value = classList
  }
  form.name = round?.name ?? ''
  form.form_id = round ? String(round.student_evaluation_form_id) : String(forms.value.find((f) => f.is_active)?.id ?? '')
  form.opens_on = round?.opens_on ?? today()
  form.closes_on = round?.closes_on ?? inDays(14)
  form.all_classes = round?.all_classes ?? true
  form.class_ids = (round?.classes ?? []).map((c) => String(c.id))
  form.note = round?.note ?? ''
  formOpen.value = true
}

async function save() {
  saving.value = true
  errors.value = {}
  saveError.value = null
  const input = {
    name: form.name,
    student_evaluation_form_id: Number(form.form_id),
    opens_on: form.opens_on,
    closes_on: form.closes_on,
    all_classes: form.all_classes,
    class_ids: form.all_classes ? [] : form.class_ids.map(Number),
    note: form.note.trim() || null,
  }
  try {
    if (editing.value) await studentEvaluationsService.updateRound(editing.value.id, input)
    else await studentEvaluationsService.createRound(input)
    formOpen.value = false
    await load()
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else saveError.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.saveFailed')
  } finally {
    saving.value = false
  }
}

async function remove(round: EvaluationRound) {
  if (!(await confirmDialog.confirm({ message: t('admin.studentEvaluation.deleteRoundConfirm', { name: round.name }), danger: true }))) return
  error.value = null
  try {
    await studentEvaluationsService.removeRound(round.id)
    await load()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.deleteFailed')
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-neutral-500">{{ t('admin.studentEvaluation.roundsHint') }}</p>
      <BaseButton v-if="canManage" @click="open(null)">{{ t('admin.studentEvaluation.addRound') }}</BaseButton>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <p v-else-if="rounds.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">{{ t('admin.studentEvaluation.noRounds') }}</p>
    <div v-else class="grid gap-3 lg:grid-cols-2">
      <div v-for="round in rounds" :key="round.id" class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
        <div class="flex items-start justify-between gap-2">
          <div class="min-w-0">
            <p class="font-semibold text-neutral-800">{{ round.name }}</p>
            <p class="text-xs text-neutral-500">{{ formatDate(round.opens_on) }} – {{ formatDate(round.closes_on) }} · {{ round.form_name }}</p>
          </div>
          <BaseBadge :variant="statusVariant[round.status]">{{ t(`admin.studentEvaluation.status.${round.status}`) }}</BaseBadge>
        </div>
        <p class="mt-2 text-sm text-neutral-600">
          {{ round.all_classes ? t('admin.studentEvaluation.allClasses') : round.classes.map((c) => c.name).join(', ') }}
        </p>
        <div class="mt-3">
          <div class="flex justify-between text-xs text-neutral-500">
            <span>{{ t('admin.studentEvaluation.answered', { submitted: round.submitted, eligible: round.eligible ?? 0 }) }}</span>
            <span>{{ percent(round) }}%</span>
          </div>
          <div class="mt-1 h-2 overflow-hidden rounded-full bg-neutral-100">
            <div class="h-full rounded-full bg-primary-500" :style="{ width: `${percent(round)}%` }"></div>
          </div>
        </div>
        <div class="mt-3 flex items-center justify-end gap-3 border-t border-neutral-100 pt-2">
          <RouterLink :to="`/admin/student-evaluations/rounds/${round.id}`" class="mr-auto text-sm font-medium text-primary-700 hover:underline">{{ t('admin.studentEvaluation.viewResults') }}</RouterLink>
          <EditIconButton v-if="canManage" @click="open(round)" />
          <button v-if="canManage && round.submitted === 0" type="button" class="text-sm font-medium text-danger-600" @click="remove(round)">{{ t('admin.studentEvaluation.delete') }}</button>
        </div>
      </div>
    </div>

    <BaseModal v-model="formOpen" size="lg" :title="editing ? t('admin.studentEvaluation.editRound') : t('admin.studentEvaluation.addRound')">
      <form class="space-y-4" @submit.prevent="save">
        <BaseAlert v-if="saveError" variant="danger">{{ saveError }}</BaseAlert>
        <BaseAlert v-if="formOptions.length === 0" variant="warning">{{ t('admin.studentEvaluation.noFormsYet') }}</BaseAlert>
        <BaseInput v-model="form.name" required :label="t('admin.studentEvaluation.roundName')" :placeholder="t('admin.studentEvaluation.roundNamePlaceholder')" :error="errors.name?.[0]" />
        <BaseSelect v-model="form.form_id" :label="t('admin.studentEvaluation.form')" :options="formOptions" :error="errors.student_evaluation_form_id?.[0]" />
        <div class="grid gap-3 sm:grid-cols-2">
          <BaseInput v-model="form.opens_on" type="date" required :label="t('admin.studentEvaluation.opensOn')" :error="errors.opens_on?.[0]" />
          <BaseInput v-model="form.closes_on" type="date" required :label="t('admin.studentEvaluation.closesOn')" :error="errors.closes_on?.[0]" />
        </div>
        <BaseSelect
          :model-value="form.all_classes ? 'all' : 'some'"
          :label="t('admin.studentEvaluation.whoAnswers')"
          :options="scopeOptions"
          @update:model-value="form.all_classes = $event === 'all'"
        />
        <BaseMultiSelect
          v-if="!form.all_classes"
          v-model="form.class_ids"
          :options="classOptions"
          :label="t('admin.studentEvaluation.classes')"
          :hint="t('admin.studentEvaluation.classesHint')"
          :error="errors.class_ids?.[0]"
        />
        <BaseInput v-model="form.note" :label="t('admin.studentEvaluation.noteToStudents')" />
      </form>
      <template #footer>
        <BaseButton variant="outline" @click="formOpen = false">{{ t('common.close') }}</BaseButton>
        <BaseButton :loading="saving" :disabled="formOptions.length === 0" @click="save">{{ t('common.save') }}</BaseButton>
      </template>
    </BaseModal>
  </div>
</template>
