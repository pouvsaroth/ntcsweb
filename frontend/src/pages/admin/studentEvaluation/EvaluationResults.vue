<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import EvaluationQuestionResults from '@/components/admin/EvaluationQuestionResults.vue'
import {
  EVALUATION_TARGETS,
  studentEvaluationsService,
  type EvaluationResults,
  type EvaluationTarget,
  type EvaluationTargetResult,
} from '@/services/studentEvaluations'
import { useAuthStore } from '@/stores/auth'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/**
 * Student evaluation > Rounds > one round's results: how many answered,
 * then per target (the school, each teacher, course and service) the
 * average stars, choices and comments. Names of who answered, and who
 * hasn't yet, only show with the "see names" permission.
 */
const { t } = useI18n()
const route = useRoute()
const auth = useAuthStore()

const results = ref<EvaluationResults | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)
const activeTarget = ref<EvaluationTarget>('school')
const openTarget = ref<string | null>(null)
const showPending = ref(false)

async function load() {
  loading.value = true
  error.value = null
  try {
    results.value = await studentEvaluationsService.results(Number(route.params.id))
    activeTarget.value = EVALUATION_TARGETS.find((target) => results.value?.targets[target]) ?? 'school'
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.loadFailed')
  } finally {
    loading.value = false
  }
}

const tabs = computed(() => EVALUATION_TARGETS.filter((target) => results.value?.targets[target] !== undefined))
const rows = computed<EvaluationTargetResult[]>(() => results.value?.targets[activeTarget.value] ?? [])
const percent = computed(() => (results.value?.eligible ? Math.round((results.value.submitted / results.value.eligible) * 100) : 0))
const keyOf = (row: EvaluationTargetResult) => `${activeTarget.value}-${row.id ?? 'school'}`
const printPage = () => window.print()
const stars = (average: number | null) => (average === null ? '—' : average.toFixed(2))

onMounted(load)
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
      <RouterLink to="/admin/student-evaluations/rounds" class="text-sm font-medium text-primary-700 hover:underline">← {{ t('admin.studentEvaluation.backToRounds') }}</RouterLink>
      <BaseButton v-if="results" variant="outline" @click="printPage">{{ t('admin.studentEvaluation.print') }}</BaseButton>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading && !results" class="flex justify-center py-10"><BaseSpinner /></div>

    <div v-if="results" class="print-area space-y-4">
      <div class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
        <p class="hidden text-xs text-neutral-500 print:block">{{ auth.tenantName }}</p>
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div>
            <h1 class="text-lg font-semibold text-neutral-900">{{ results.round.name }}</h1>
            <p class="text-sm text-neutral-500">{{ formatDate(results.round.opens_on) }} – {{ formatDate(results.round.closes_on) }} · {{ results.round.form_name }}</p>
          </div>
          <BaseBadge :variant="results.status === 'open' ? 'success' : results.status === 'upcoming' ? 'primary' : 'neutral'">{{ t(`admin.studentEvaluation.status.${results.status}`) }}</BaseBadge>
        </div>
        <div class="mt-3">
          <div class="flex justify-between text-sm text-neutral-600">
            <span>{{ t('admin.studentEvaluation.answered', { submitted: results.submitted, eligible: results.eligible }) }}</span>
            <span>{{ percent }}%</span>
          </div>
          <div class="mt-1 h-2 overflow-hidden rounded-full bg-neutral-100">
            <div class="h-full rounded-full bg-primary-500" :style="{ width: `${percent}%` }"></div>
          </div>
        </div>
        <p v-if="!results.with_names" class="mt-2 text-xs text-neutral-500">{{ t('admin.studentEvaluation.namesHidden') }}</p>

        <!-- Who hasn't answered yet (names permission only). -->
        <div v-if="results.pending && results.pending.length" class="mt-3 print:hidden">
          <button type="button" class="text-sm font-medium text-primary-700 hover:underline" @click="showPending = !showPending">
            {{ t('admin.studentEvaluation.pendingN', { count: results.pending.length }) }} {{ showPending ? '▲' : '▼' }}
          </button>
          <ul v-if="showPending" class="mt-2 divide-y divide-neutral-100 rounded-lg border border-neutral-200 text-sm">
            <li v-for="student in results.pending" :key="student.id" class="flex flex-wrap justify-between gap-2 px-3 py-2">
              <span class="font-medium text-neutral-800">{{ student.name }} <span class="text-xs text-neutral-500">{{ student.code }}</span></span>
              <span class="text-xs text-neutral-500">{{ [student.classes.join(', '), student.phone].filter(Boolean).join(' · ') }}</span>
            </li>
          </ul>
        </div>
      </div>

      <p v-if="results.submitted === 0" class="rounded-lg border border-dashed border-neutral-300 py-8 text-center text-sm text-neutral-500">{{ t('admin.studentEvaluation.noAnswersYet') }}</p>

      <template v-else>
        <div class="flex flex-wrap gap-2 print:hidden">
          <button
            v-for="target in tabs"
            :key="target"
            type="button"
            class="rounded-full border px-3 py-1 text-sm font-medium"
            :class="activeTarget === target ? 'border-primary-500 bg-primary-50 text-primary-800' : 'border-neutral-200 bg-white text-neutral-600 hover:bg-neutral-50'"
            @click="activeTarget = target; openTarget = null"
          >
            {{ t(`admin.studentEvaluation.targets.${target}`) }}
          </button>
        </div>

        <p v-if="rows.length === 0" class="rounded-lg border border-dashed border-neutral-300 py-6 text-center text-sm text-neutral-500">{{ t('admin.studentEvaluation.noAnswersForTarget') }}</p>

        <!-- The school: its questions straight away. -->
        <div v-else-if="activeTarget === 'school'" class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
          <EvaluationQuestionResults :questions="rows[0]!.questions" />
        </div>

        <!-- Teachers, courses, services: one row each, opened for its questions. -->
        <div v-else class="space-y-2">
          <div v-for="row in rows" :key="keyOf(row)" class="rounded-[--radius-card] border border-neutral-200 bg-white shadow-[--shadow-card]">
            <button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left" @click="openTarget = openTarget === keyOf(row) ? null : keyOf(row)">
              <span class="min-w-0">
                <span class="block truncate font-medium text-neutral-900">{{ row.name ?? '—' }}</span>
                <span class="text-xs text-neutral-500">{{ t('admin.studentEvaluation.responsesN', { count: row.responses }) }}</span>
              </span>
              <span class="shrink-0 text-right">
                <span class="text-lg font-semibold text-amber-600">★ {{ stars(row.average) }}</span>
              </span>
            </button>
            <div v-if="openTarget === keyOf(row)" class="border-t border-neutral-100 px-4 py-3">
              <EvaluationQuestionResults :questions="row.questions" />
            </div>
          </div>
        </div>
      </template>
    </div>
  </div>
</template>
