<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import {
  myEvaluationsService,
  type MyEvaluation,
  type MyEvaluationAnswer,
  type MyEvaluationSection,
  type MyEvaluationTargetOption,
} from '@/services/studentEvaluations'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/**
 * A student answers one evaluation: the school, then each of their
 * teachers, their courses and each service — one card each, with the
 * form's questions for it (stars, a choice, or words). Sent once; teachers
 * never see the student's name.
 */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const evaluation = ref<MyEvaluation | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)
const errors = ref<Record<string, string>>({})
const sending = ref(false)
const sent = ref(false)

type Value = { rating: number | null; choice: string | null; text: string }
const values = reactive<Record<string, Value>>({})
const keyOf = (questionId: number, target: MyEvaluationTargetOption) => `${questionId}.${target.id ?? 'school'}`
const value = (questionId: number, target: MyEvaluationTargetOption): Value => (values[keyOf(questionId, target)] ??= { rating: null, choice: null, text: '' })

async function load() {
  loading.value = true
  error.value = null
  try {
    evaluation.value = await myEvaluationsService.get(Number(route.params.id))
    sent.value = evaluation.value.submitted_at !== null
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('myEvaluation.loadFailed')
  } finally {
    loading.value = false
  }
}

/** One card per target: the school once, then each teacher, course and service. */
const cards = computed(() =>
  (evaluation.value?.sections ?? []).flatMap((section: MyEvaluationSection) => section.targets.map((target) => ({ section, target }))),
)

function title(section: MyEvaluationSection, target: MyEvaluationTargetOption): string {
  if (section.target === 'school') return t('myEvaluation.aboutSchool')
  return target.name ?? ''
}

function subtitle(section: MyEvaluationSection, target: MyEvaluationTargetOption): string {
  const kind = section.target === 'teacher' && target.role === 'assistant' ? t('myEvaluation.assistant') : t(`myEvaluation.kind.${section.target}`)
  return [kind, target.class_name].filter(Boolean).join(' · ')
}

/** Questions grouped by their section, in order. */
function groups(section: MyEvaluationSection) {
  const out: { name: string; questions: MyEvaluationSection['questions'] }[] = []
  for (const question of section.questions) {
    const name = question.section ?? ''
    const last = out[out.length - 1]
    if (last && last.name === name) last.questions.push(question)
    else out.push({ name, questions: [question] })
  }
  return out
}

const answeredCount = computed(() => {
  let done = 0
  let total = 0
  for (const { section, target } of cards.value) {
    for (const q of section.questions.filter((question) => question.is_required)) {
      total++
      const v = value(q.id, target)
      if ((q.type === 'rating' && v.rating) || (q.type === 'choice' && v.choice) || (q.type === 'text' && v.text.trim())) done++
    }
  }
  return { done, total }
})

async function submit() {
  errors.value = {}
  error.value = null
  const answers: MyEvaluationAnswer[] = []
  for (const { section, target } of cards.value) {
    for (const q of section.questions) {
      const v = value(q.id, target)
      const empty = (q.type === 'rating' && !v.rating) || (q.type === 'choice' && !v.choice) || (q.type === 'text' && !v.text.trim())
      if (empty) {
        if (q.is_required) errors.value[`answers.${keyOf(q.id, target)}`] = t('myEvaluation.pleaseAnswer')
        continue
      }
      answers.push({ question_id: q.id, target_id: target.id, rating: v.rating, choice: v.choice, text: v.text.trim() || null })
    }
  }
  if (Object.keys(errors.value).length) {
    await scrollToFirstError()
    return
  }

  sending.value = true
  try {
    await myEvaluationsService.submit(Number(route.params.id), answers)
    sent.value = true
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) {
      errors.value = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k, v[0] ?? '']))
      if (errors.value.round) error.value = errors.value.round
      await scrollToFirstError()
    } else {
      error.value = e instanceof ApiRequestError ? e.message : t('myEvaluation.sendFailed')
    }
  } finally {
    sending.value = false
  }
}

async function scrollToFirstError() {
  await nextTick()
  document.querySelector('[data-error="true"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' })
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-3xl pb-4">
    <RouterLink to="/admin/my-evaluations" class="text-sm font-medium text-primary-700 hover:underline">← {{ t('myEvaluation.back') }}</RouterLink>

    <BaseAlert v-if="error" variant="danger" class="mt-4">{{ error }}</BaseAlert>
    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>

    <template v-if="evaluation">
      <div class="mt-4 mb-6">
        <h1 class="text-xl font-semibold text-neutral-900">{{ evaluation.name }}</h1>
        <p class="mt-1 text-sm text-neutral-500">{{ t('myEvaluation.openUntil', { date: formatDate(evaluation.closes_on) }) }}</p>
        <p v-if="evaluation.description" class="mt-2 text-sm text-neutral-700">{{ evaluation.description }}</p>
        <p v-if="evaluation.note" class="mt-2 rounded-lg bg-primary-50 px-3 py-2 text-sm text-primary-900">{{ evaluation.note }}</p>
      </div>

      <!-- Sent. -->
      <div v-if="sent" class="rounded-[--radius-card] border border-green-200 bg-green-50 p-6 text-center">
        <p class="text-3xl">🙏</p>
        <p class="mt-2 text-lg font-semibold text-green-800">{{ t('myEvaluation.thankYou') }}</p>
        <p class="mt-1 text-sm text-green-700">{{ t('myEvaluation.thankYouHint') }}</p>
        <BaseButton class="mt-4" variant="outline" @click="router.push('/admin/my-evaluations')">{{ t('myEvaluation.back') }}</BaseButton>
      </div>

      <BaseAlert v-else-if="evaluation.status !== 'open'" variant="warning">{{ t('myEvaluation.notOpen') }}</BaseAlert>

      <template v-else>
        <p class="mb-4 text-xs text-neutral-500">🔒 {{ t('myEvaluation.anonymousNote') }}</p>

        <div class="space-y-4">
          <section
            v-for="{ section, target } in cards"
            :key="`${section.target}-${target.id ?? 'school'}`"
            class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]"
          >
            <div class="mb-3 border-b border-neutral-100 pb-2">
              <h2 class="text-base font-semibold text-neutral-900">{{ title(section, target) }}</h2>
              <p class="text-xs text-neutral-500">{{ subtitle(section, target) }}</p>
            </div>

            <div v-for="(group, gi) in groups(section)" :key="gi" class="space-y-4">
              <p v-if="group.name && groups(section).length > 1" class="text-xs font-semibold uppercase tracking-wide text-neutral-500">{{ group.name }}</p>
              <div v-for="q in group.questions" :key="q.id" :data-error="!!errors[`answers.${keyOf(q.id, target)}`]">
                <p class="text-sm text-neutral-800">
                  {{ q.question }}
                  <span v-if="q.is_required" class="text-danger-600">*</span>
                </p>

                <!-- Stars. -->
                <div v-if="q.type === 'rating'" class="mt-2 flex items-center gap-1">
                  <button
                    v-for="star in 5"
                    :key="star"
                    type="button"
                    class="flex h-10 w-10 items-center justify-center rounded-lg text-2xl transition"
                    :class="(value(q.id, target).rating ?? 0) >= star ? 'text-amber-400' : 'text-neutral-300 hover:text-amber-200'"
                    :aria-label="t('myEvaluation.stars', { n: star })"
                    @click="value(q.id, target).rating = star"
                  >
                    ★
                  </button>
                  <span class="ml-2 text-xs text-neutral-500">{{ value(q.id, target).rating ? t(`myEvaluation.starLabel.${value(q.id, target).rating}`) : '' }}</span>
                </div>

                <!-- One choice. -->
                <div v-else-if="q.type === 'choice'" class="mt-2 flex flex-wrap gap-2">
                  <button
                    v-for="option in q.options"
                    :key="option"
                    type="button"
                    class="rounded-full border px-4 py-1.5 text-sm"
                    :class="value(q.id, target).choice === option ? 'border-primary-500 bg-primary-50 font-medium text-primary-800' : 'border-neutral-300 text-neutral-700 hover:bg-neutral-50'"
                    @click="value(q.id, target).choice = option"
                  >
                    {{ option }}
                  </button>
                </div>

                <!-- Words. -->
                <textarea
                  v-else
                  v-model="value(q.id, target).text"
                  rows="3"
                  maxlength="2000"
                  class="mt-2 w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm focus:border-primary-500 focus:ring-primary-500"
                  :placeholder="q.is_required ? '' : t('myEvaluation.optional')"
                ></textarea>

                <p v-if="errors[`answers.${keyOf(q.id, target)}`]" class="mt-1 text-xs text-danger-600">{{ errors[`answers.${keyOf(q.id, target)}`] }}</p>
              </div>
            </div>
          </section>
        </div>

        <!-- Send bar. -->
        <div class="sticky bottom-0 z-10 mt-4 rounded-[--radius-card] border border-neutral-200 bg-white/95 px-4 py-3 shadow-[--shadow-card] backdrop-blur">
          <div class="flex items-center justify-between gap-3">
            <span class="text-sm text-neutral-600">{{ t('myEvaluation.progress', { done: answeredCount.done, total: answeredCount.total }) }}</span>
            <BaseButton :loading="sending" @click="submit">{{ t('myEvaluation.send') }}</BaseButton>
          </div>
        </div>
      </template>
    </template>
  </div>
</template>
