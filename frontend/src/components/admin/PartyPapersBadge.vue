<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseBadge from '@/components/ui/BaseBadge.vue'
import { REQUIRED_PAPERS, type PaperType } from '@/services/partyPapers'

/** Candidates & Agents: how many of the papers everyone has to give were received (hover: what is missing). Opens the papers on click. */
const props = defineProps<{ papers: PaperType[]; labelled?: boolean }>()

const { t } = useI18n()
const missing = computed(() => REQUIRED_PAPERS.filter((type) => !props.papers.includes(type)))
const title = computed(() =>
  missing.value.length
    ? t('admin.partyPapers.missingList', { papers: missing.value.map((type) => t(`admin.partyPapers.types.${type}`)).join(', ') })
    : t('admin.partyPapers.filters.complete'),
)
</script>

<template>
  <button type="button" class="rounded-full focus:outline-none focus:ring-2 focus:ring-primary-200" :title="title">
    <BaseBadge :variant="missing.length ? 'warning' : 'success'" class="whitespace-nowrap">
      <template v-if="labelled">{{ t('admin.partyPapers.title') }}&nbsp;</template>{{ REQUIRED_PAPERS.length - missing.length }}/{{ REQUIRED_PAPERS.length }}
    </BaseBadge>
  </button>
</template>
