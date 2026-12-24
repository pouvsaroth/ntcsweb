<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import {
  EVALUATION_TARGETS,
  studentEvaluationsService,
  type EvaluationForm,
  type EvaluationQuestion,
  type EvaluationQuestionType,
  type EvaluationTarget,
} from '@/services/studentEvaluations'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'

/**
 * Student evaluation > Forms: the questions a round asks, each about the
 * school, every teacher of the student, their course or every service —
 * rated 1–5 stars, one choice of a list, or answered in words. "Add the
 * ready-made form" adds a computer-school form to start from. Once students
 * have answered a round using a form, its questions are locked.
 */
const { t, locale } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()
const canManage = computed(() => auth.can('student-evaluations.manage'))

const forms = ref<EvaluationForm[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const addingDefault = ref(false)

async function load() {
  loading.value = true
  error.value = null
  try {
    forms.value = await studentEvaluationsService.forms()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.loadFailed')
  } finally {
    loading.value = false
  }
}

async function addDefault() {
  addingDefault.value = true
  error.value = null
  try {
    await studentEvaluationsService.createDefaultForm(locale.value)
    await load()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.saveFailed')
  } finally {
    addingDefault.value = false
  }
}

const countFor = (evaluation: EvaluationForm, target: EvaluationTarget) => evaluation.questions.filter((q) => q.target === target).length

// --- Add / edit -------------------------------------------------------------------------------

const targetOptions = computed(() => EVALUATION_TARGETS.map((target) => ({ value: target, label: t(`admin.studentEvaluation.targets.${target}`) })))
const typeOptions = computed(() => [
  { value: 'rating', label: t('admin.studentEvaluation.types.rating') },
  { value: 'choice', label: t('admin.studentEvaluation.types.choice') },
  { value: 'text', label: t('admin.studentEvaluation.types.text') },
])

const formOpen = ref(false)
const editing = ref<EvaluationForm | null>(null)
const form = reactive({ name: '', description: '', is_active: true, questions: [] as (EvaluationQuestion & { optionsText: string })[] })
const errors = ref<Record<string, string[]>>({})
const saveError = ref<string | null>(null)
const saving = ref(false)
const locked = computed(() => editing.value?.locked ?? false)

function open(evaluation: EvaluationForm | null, copy = false) {
  editing.value = copy ? null : evaluation
  form.name = evaluation ? (copy ? t('admin.studentEvaluation.copyOf', { name: evaluation.name }) : evaluation.name) : ''
  form.description = evaluation?.description ?? ''
  form.is_active = evaluation?.is_active ?? true
  form.questions = (evaluation?.questions ?? []).map((q) => ({ ...q, id: copy ? undefined : q.id, optionsText: q.options.join('\n') }))
  errors.value = {}
  saveError.value = null
  formOpen.value = true
}

/** A new question continues the last one's target and section. */
function addQuestion() {
  const last = form.questions[form.questions.length - 1]
  form.questions.push({ target: last?.target ?? 'school', section: last?.section ?? '', question: '', type: 'rating', options: [], is_required: true, optionsText: '' })
}

function move(index: number, by: number) {
  const to = index + by
  if (to < 0 || to >= form.questions.length) return
  const [question] = form.questions.splice(index, 1)
  form.questions.splice(to, 0, question!)
}

async function save() {
  saving.value = true
  errors.value = {}
  saveError.value = null
  const input = {
    name: form.name,
    description: form.description.trim() || null,
    is_active: form.is_active,
    questions: form.questions.map(({ optionsText, ...q }) => ({
      ...q,
      section: (q.section ?? '').trim() || null,
      options: q.type === 'choice' ? optionsText.split('\n').map((o) => o.trim()).filter(Boolean) : [],
    })),
  }
  try {
    if (editing.value) await studentEvaluationsService.updateForm(editing.value.id, input)
    else await studentEvaluationsService.createForm(input)
    formOpen.value = false
    await load()
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else saveError.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.saveFailed')
  } finally {
    saving.value = false
  }
}

async function remove(evaluation: EvaluationForm) {
  if (!(await confirmDialog.confirm({ message: t('admin.studentEvaluation.deleteFormConfirm', { name: evaluation.name }), danger: true }))) return
  error.value = null
  try {
    await studentEvaluationsService.removeForm(evaluation.id)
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
      <p class="text-sm text-neutral-500">{{ t('admin.studentEvaluation.formsHint') }}</p>
      <div v-if="canManage" class="flex flex-wrap gap-2">
        <BaseButton variant="outline" :loading="addingDefault" @click="addDefault">{{ t('admin.studentEvaluation.addDefaultForm') }}</BaseButton>
        <BaseButton @click="open(null)">{{ t('admin.studentEvaluation.addForm') }}</BaseButton>
      </div>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <p v-else-if="forms.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">{{ t('admin.studentEvaluation.noForms') }}</p>
    <div v-else class="grid gap-3 lg:grid-cols-2">
      <div v-for="evaluation in forms" :key="evaluation.id" class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
        <div class="flex items-start justify-between gap-2">
          <div>
            <p class="font-semibold text-neutral-800">{{ evaluation.name }}</p>
            <p class="text-xs text-neutral-500">
              {{ t('admin.studentEvaluation.questionsN', { count: evaluation.questions.length }) }} · {{ t('admin.studentEvaluation.roundsN', { count: evaluation.rounds_count }) }}
            </p>
          </div>
          <BaseBadge :variant="evaluation.is_active ? 'success' : 'neutral'">{{ evaluation.is_active ? t('admin.studentEvaluation.active') : t('admin.studentEvaluation.inactive') }}</BaseBadge>
        </div>
        <p v-if="evaluation.description" class="mt-1 text-sm text-neutral-600">{{ evaluation.description }}</p>
        <div class="mt-3 flex flex-wrap gap-2">
          <span v-for="target in EVALUATION_TARGETS" :key="target" class="rounded-full bg-neutral-100 px-2 py-0.5 text-xs text-neutral-600">
            {{ t(`admin.studentEvaluation.targets.${target}`) }}: {{ countFor(evaluation, target) }}
          </span>
        </div>
        <p v-if="evaluation.locked" class="mt-2 text-xs text-neutral-500">🔒 {{ t('admin.studentEvaluation.lockedHint') }}</p>
        <div v-if="canManage" class="mt-3 flex justify-end gap-3 border-t border-neutral-100 pt-2">
          <button type="button" class="mr-auto text-sm font-medium text-primary-700 hover:underline" @click="open(evaluation, true)">{{ t('admin.studentEvaluation.copy') }}</button>
          <EditIconButton @click="open(evaluation)" />
          <button v-if="evaluation.rounds_count === 0" type="button" class="text-sm font-medium text-danger-600" @click="remove(evaluation)">{{ t('admin.studentEvaluation.delete') }}</button>
        </div>
      </div>
    </div>

    <BaseModal v-model="formOpen" size="xl" :title="editing ? t('admin.studentEvaluation.editForm') : t('admin.studentEvaluation.addForm')">
      <form class="space-y-4" @submit.prevent="save">
        <BaseAlert v-if="saveError" variant="danger">{{ saveError }}</BaseAlert>
        <BaseAlert v-if="errors.questions" variant="danger">{{ errors.questions[0] }}</BaseAlert>
        <BaseAlert v-if="locked" variant="warning">{{ t('admin.studentEvaluation.lockedHint') }}</BaseAlert>
        <BaseInput v-model="form.name" required :label="t('admin.studentEvaluation.formName')" :error="errors.name?.[0]" />
        <BaseInput v-model="form.description" :label="t('admin.studentEvaluation.formDescription')" :hint="t('admin.studentEvaluation.formDescriptionHint')" />

        <section>
          <div class="mb-2 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-neutral-800">{{ t('admin.studentEvaluation.questions') }}</h3>
            <button v-if="!locked" type="button" class="text-sm font-medium text-primary-700 hover:underline" @click="addQuestion">+ {{ t('admin.studentEvaluation.addQuestion') }}</button>
          </div>
          <p v-if="form.questions.length === 0" class="rounded-lg bg-neutral-50 px-3 py-2 text-sm text-neutral-500">{{ t('admin.studentEvaluation.noQuestions') }}</p>
          <fieldset :disabled="locked">
            <div v-for="(question, index) in form.questions" :key="index" class="mb-3 rounded-lg border border-neutral-200 p-3">
              <div class="grid gap-2 sm:grid-cols-[9rem_10rem_minmax(0,1fr)]">
                <BaseSelect :model-value="question.target" :options="targetOptions" @update:model-value="question.target = $event as EvaluationTarget" />
                <BaseInput :model-value="question.section ?? ''" :placeholder="t('admin.studentEvaluation.section')" @update:model-value="question.section = $event" />
                <BaseInput v-model="question.question" :placeholder="t('admin.studentEvaluation.question')" :error="errors[`questions.${index}.question`]?.[0]" />
              </div>
              <div class="mt-2 flex flex-wrap items-center gap-3">
                <BaseSelect class="w-48" :model-value="question.type" :options="typeOptions" @update:model-value="question.type = $event as EvaluationQuestionType" />
                <label class="flex items-center gap-2 text-sm text-neutral-700">
                  <input v-model="question.is_required" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
                  {{ t('admin.studentEvaluation.required') }}
                </label>
                <div v-if="!locked" class="ml-auto flex gap-1">
                  <button type="button" class="rounded px-2 py-1 text-sm text-neutral-500 hover:bg-neutral-100" :aria-label="t('admin.studentEvaluation.moveUp')" @click="move(index, -1)">↑</button>
                  <button type="button" class="rounded px-2 py-1 text-sm text-neutral-500 hover:bg-neutral-100" :aria-label="t('admin.studentEvaluation.moveDown')" @click="move(index, 1)">↓</button>
                  <button type="button" class="rounded px-2 py-1 text-sm text-danger-600 hover:bg-red-50" :aria-label="t('admin.studentEvaluation.delete')" @click="form.questions.splice(index, 1)">✕</button>
                </div>
              </div>
              <div v-if="question.type === 'choice'" class="mt-2">
                <label class="mb-1 block text-xs font-medium text-neutral-600">{{ t('admin.studentEvaluation.choicesOnePerLine') }}</label>
                <textarea v-model="question.optionsText" rows="3" class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-primary-500"></textarea>
                <p v-if="errors[`questions.${index}.options`]" class="mt-1 text-xs text-danger-600">{{ errors[`questions.${index}.options`]?.[0] }}</p>
              </div>
            </div>
          </fieldset>
        </section>

        <label class="flex items-center gap-2 text-sm text-neutral-700">
          <input v-model="form.is_active" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
          {{ t('admin.studentEvaluation.active') }}
        </label>
      </form>
      <template #footer>
        <BaseButton variant="outline" @click="formOpen = false">{{ t('common.close') }}</BaseButton>
        <BaseButton :loading="saving" @click="save">{{ t('common.save') }}</BaseButton>
      </template>
    </BaseModal>
  </div>
</template>
