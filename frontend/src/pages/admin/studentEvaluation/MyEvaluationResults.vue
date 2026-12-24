<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import EvaluationQuestionResults from '@/components/admin/EvaluationQuestionResults.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import { myEvaluationResultsService, type MyEvaluationResult } from '@/services/studentEvaluations'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/**
 * Student evaluation > My results: what students said about me as a
 * teacher, per closed round — average stars and comments, never who said
 * what.
 */
const { t } = useI18n()

const rounds = ref<MyEvaluationResult[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const openId = ref<number | null>(null)

async function load() {
  loading.value = true
  error.value = null
  try {
    rounds.value = await myEvaluationResultsService.list()
    openId.value = rounds.value[0]?.id ?? null
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.loadFailed')
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <p class="mb-4 text-sm text-neutral-500">{{ t('admin.studentEvaluation.myResultsHint') }}</p>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <p v-else-if="rounds.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">{{ t('admin.studentEvaluation.noMyResults') }}</p>
    <div v-else class="space-y-3">
      <div v-for="round in rounds" :key="round.id" class="rounded-[--radius-card] border border-neutral-200 bg-white shadow-[--shadow-card]">
        <button type="button" class="flex w-full items-center justify-between gap-3 px-4 py-3 text-left" @click="openId = openId === round.id ? null : round.id">
          <span class="min-w-0">
            <span class="block truncate font-medium text-neutral-900">{{ round.name }}</span>
            <span class="text-xs text-neutral-500">{{ formatDate(round.opens_on) }} – {{ formatDate(round.closes_on) }} · {{ t('admin.studentEvaluation.responsesN', { count: round.responses }) }}</span>
          </span>
          <span class="shrink-0 text-lg font-semibold text-amber-600">★ {{ round.average != null ? round.average.toFixed(2) : '—' }}</span>
        </button>
        <div v-if="openId === round.id" class="border-t border-neutral-100 px-4 py-3">
          <EvaluationQuestionResults :questions="round.questions" />
        </div>
      </div>
    </div>
  </div>
</template>
