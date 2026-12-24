<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import type { EvaluationQuestionResult } from '@/services/studentEvaluations'

/**
 * One target's answers in a student evaluation (Rounds > results, and a
 * teacher's My results): per question the average stars with how many gave
 * each, how many picked each choice, or the comments. A comment shows the
 * student only when the server sent their name.
 */
const props = defineProps<{ questions: EvaluationQuestionResult[] }>()
const { t } = useI18n()

/** Questions grouped by their section, in order. */
const sections = computed(() => {
  const groups: { name: string; questions: EvaluationQuestionResult[] }[] = []
  for (const question of props.questions) {
    const name = question.section ?? ''
    const last = groups[groups.length - 1]
    if (last && last.name === name) last.questions.push(question)
    else groups.push({ name, questions: [question] })
  }
  return groups
})

const share = (count: number, total: number) => (total ? Math.round((count / total) * 100) : 0)
</script>

<template>
  <div class="space-y-4">
    <div v-for="(group, index) in sections" :key="index">
      <p v-if="group.name" class="mb-2 text-xs font-semibold uppercase tracking-wide text-neutral-500">{{ group.name }}</p>
      <div class="space-y-3">
        <div v-for="question in group.questions" :key="question.id" class="break-inside-avoid">
          <div class="flex items-start justify-between gap-3">
            <p class="text-sm text-neutral-800">{{ question.question }}</p>
            <span v-if="question.type === 'rating'" class="shrink-0 text-sm font-semibold text-amber-600">★ {{ question.average != null ? question.average.toFixed(2) : '—' }}</span>
          </div>

          <!-- Stars: 5 down to 1. -->
          <div v-if="question.type === 'rating' && question.stars" class="mt-1 space-y-0.5">
            <div v-for="star in [5, 4, 3, 2, 1]" :key="star" class="flex items-center gap-2 text-xs text-neutral-500">
              <span class="w-6 shrink-0 text-right">{{ star }}★</span>
              <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-neutral-100">
                <div class="h-full rounded-full bg-amber-400" :style="{ width: `${share(question.stars[star] ?? 0, question.count)}%` }"></div>
              </div>
              <span class="w-8 shrink-0">{{ question.stars[star] ?? 0 }}</span>
            </div>
          </div>

          <!-- Choices. -->
          <div v-else-if="question.type === 'choice' && question.choices" class="mt-1 space-y-0.5">
            <div v-for="(count, option) in question.choices" :key="option" class="flex items-center gap-2 text-xs text-neutral-600">
              <span class="w-28 shrink-0 truncate">{{ option }}</span>
              <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-neutral-100">
                <div class="h-full rounded-full bg-primary-500" :style="{ width: `${share(count, question.count)}%` }"></div>
              </div>
              <span class="w-14 shrink-0">{{ count }} ({{ share(count, question.count) }}%)</span>
            </div>
          </div>

          <!-- Comments. -->
          <div v-else-if="question.type === 'text'" class="mt-1">
            <p v-if="!question.comments || question.comments.length === 0" class="text-xs text-neutral-400">{{ t('admin.studentEvaluation.noComments') }}</p>
            <ul v-else class="space-y-1">
              <li v-for="(comment, i) in question.comments" :key="i" class="rounded-lg bg-neutral-50 px-3 py-2 text-sm text-neutral-700">
                <p class="whitespace-pre-line">{{ comment.text }}</p>
                <p v-if="comment.student || comment.class_name" class="mt-0.5 text-xs text-neutral-500">
                  {{ [comment.student ? `${comment.student.name}${comment.student.code ? ` (${comment.student.code})` : ''}` : null, comment.class_name].filter(Boolean).join(' · ') }}
                </p>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
