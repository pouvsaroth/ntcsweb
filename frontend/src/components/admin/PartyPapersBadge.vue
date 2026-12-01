<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { REQUIRED_PAPERS, type PaperType } from '@/services/partyPapers'

/**
 * Candidates & Agents: the button that opens someone's papers, to upload or
 * (view only) to see them, with how many of the papers everyone has to give
 * were received (hover: what is missing).
 */
const props = defineProps<{ papers: PaperType[]; canUpload: boolean }>()

const { t } = useI18n()
const missing = computed(() => REQUIRED_PAPERS.filter((type) => !props.papers.includes(type)))
const title = computed(() =>
  missing.value.length
    ? t('admin.partyPapers.missingList', { papers: missing.value.map((type) => t(`admin.partyPapers.types.${type}`)).join(', ') })
    : t('admin.partyPapers.filters.complete'),
)
</script>

<template>
  <button
    type="button"
    class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border border-neutral-300 bg-white px-2.5 py-1 text-xs font-medium text-primary-700 shadow-sm hover:bg-neutral-50 focus:outline-none focus:ring-2 focus:ring-primary-200"
    :title="title"
  >
    {{ t(canUpload ? 'admin.partyPapers.uploadDocuments' : 'admin.partyPapers.documents') }}
    <span class="rounded-full px-1.5 tabular-nums" :class="missing.length ? 'bg-amber-100 text-amber-700' : 'bg-green-100 text-green-700'">{{ REQUIRED_PAPERS.length - missing.length }}/{{ REQUIRED_PAPERS.length }}</span>
  </button>
</template>
