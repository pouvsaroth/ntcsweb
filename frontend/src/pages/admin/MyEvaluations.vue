<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import { myEvaluationsService, type MyEvaluationRound } from '@/services/studentEvaluations'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/**
 * "Evaluation" in the student's menu: the evaluations open for them right
 * now (rate the school, their teachers, course and services), and the ones
 * they already sent. Each is answered once.
 */
const { t } = useI18n()

const rounds = ref<MyEvaluationRound[]>([])
const loading = ref(false)
const error = ref<string | null>(null)

const toDo = computed(() => rounds.value.filter((r) => r.submitted_at === null && r.status === 'open'))
const done = computed(() => rounds.value.filter((r) => r.submitted_at !== null))

async function load() {
  loading.value = true
  error.value = null
  try {
    rounds.value = await myEvaluationsService.list()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('myEvaluation.loadFailed')
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="mx-auto max-w-3xl">
    <div class="mb-6">
      <h1 class="text-xl font-semibold text-neutral-900">{{ t('myEvaluation.title') }}</h1>
      <p class="mt-1 text-sm text-neutral-500">{{ t('myEvaluation.subtitle') }}</p>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>

    <template v-else>
      <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-neutral-500">{{ t('myEvaluation.toDo') }}</h2>
      <p v-if="toDo.length === 0" class="mb-6 rounded-[--radius-card] border border-dashed border-neutral-300 py-8 text-center text-sm text-neutral-500">{{ t('myEvaluation.nothingToDo') }}</p>
      <div v-else class="mb-6 space-y-3">
        <RouterLink
          v-for="round in toDo"
          :key="round.id"
          :to="`/admin/my-evaluations/${round.id}`"
          class="flex items-center justify-between gap-3 rounded-[--radius-card] border border-primary-200 bg-white p-4 shadow-[--shadow-card] hover:bg-primary-50"
        >
          <span class="min-w-0">
            <span class="block font-semibold text-neutral-900">{{ round.name }}</span>
            <span class="text-xs text-neutral-500">{{ t('myEvaluation.openUntil', { date: formatDate(round.closes_on) }) }}</span>
          </span>
          <span class="shrink-0 rounded-lg bg-primary-600 px-3 py-1.5 text-sm font-medium text-white">{{ t('myEvaluation.start') }}</span>
        </RouterLink>
      </div>

      <template v-if="done.length">
        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-neutral-500">{{ t('myEvaluation.sent') }}</h2>
        <ul class="divide-y divide-neutral-100 overflow-hidden rounded-[--radius-card] border border-neutral-200 bg-white">
          <li v-for="round in done" :key="round.id" class="flex items-center justify-between gap-3 px-4 py-3">
            <span class="min-w-0">
              <span class="block truncate font-medium text-neutral-800">{{ round.name }}</span>
              <span class="text-xs text-neutral-500">{{ t('myEvaluation.sentOn', { date: formatDate(round.submitted_at) }) }}</span>
            </span>
            <BaseBadge variant="success">{{ t('myEvaluation.thanks') }}</BaseBadge>
          </li>
        </ul>
      </template>
    </template>
  </div>
</template>
