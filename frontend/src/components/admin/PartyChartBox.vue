<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import type { PartyUnit, PartyUnitNode } from '@/services/partyStructure'

/**
 * One box of the Party Structure chart with the boxes beside it (joined by a
 * short line on the same row) and, under it, the boxes below it joined by
 * the usual org-chart connectors. Recursive: draws the whole tree.
 */
defineProps<{ node: PartyUnitNode; lang: 'km' | 'en' }>()

const { t } = useI18n()

/** Names shown in a box before "and N more" (a full list is in Structure > Members). */
const MAX_NAMES = 6

const kindClass: Record<PartyUnit['kind'], string> = {
  body: 'border-primary-600 bg-primary-50',
  person: 'border-neutral-800 bg-white',
  department: 'border-neutral-400 bg-neutral-50',
  group: 'border-amber-500 bg-amber-50',
}

function name(unit: PartyUnit, lang: 'km' | 'en'): string {
  return lang === 'km' ? unit.name_km : unit.name_en || unit.name_km
}
</script>

<template>
  <div class="flex flex-col items-center">
    <div class="flex items-start">
      <!-- The side boxes again, invisible, on the left: keeps this box centred under the line above. -->
      <div v-if="node.side.length" class="invisible flex items-start" aria-hidden="true">
        <template v-for="side in node.side" :key="side.unit.id">
          <PartyChartBox :node="side" :lang="lang" />
          <div class="h-0.5 w-8 shrink-0" />
        </template>
      </div>
      <div
        class="max-w-64 min-w-32 rounded-md border-2 px-3 py-2 text-center text-sm font-medium text-neutral-900 shadow-sm"
        :class="[kindClass[node.unit.kind], node.unit.per_branch ? 'border-dashed' : '']"
      >
        {{ name(node.unit, lang) }}
        <span v-if="node.unit.per_branch" class="mt-1 block text-[11px] font-normal text-amber-700">{{ t('admin.partyStructure.perBranch') }}</span>
        <!-- Current members (head first); a per-branch box says how many branches have members. -->
        <span v-if="node.unit.members.length" class="mt-1.5 block border-t border-current/15 pt-1.5 text-xs font-normal text-neutral-700">
          <span v-for="(m, i) in node.unit.members.slice(0, MAX_NAMES)" :key="i" class="block">
            {{ m.name }}<span v-if="m.title || m.role !== 'member'" class="text-neutral-500"> — {{ m.title || t(`admin.partyStructure.roles.${m.role}`) }}</span>
          </span>
          <span v-if="node.unit.members.length > MAX_NAMES" class="block text-neutral-500">{{ t('admin.partyStructure.andMore', { count: node.unit.members.length - MAX_NAMES }) }}</span>
        </span>
        <span v-else-if="node.unit.in_branch && node.unit.branch_count" class="mt-1 block text-[11px] font-normal text-neutral-500">
          {{ t('admin.partyStructure.branchCount', node.unit.branch_count) }}
        </span>
      </div>
      <template v-for="side in node.side" :key="side.unit.id">
        <div class="h-0.5 w-8 shrink-0 bg-neutral-500" style="margin-top: 1.2rem" />
        <PartyChartBox :node="side" :lang="lang" />
      </template>
    </div>

    <template v-if="node.below.length">
      <div class="h-5 w-0.5 bg-neutral-500" />
      <div class="party-chart-children flex">
        <div v-for="child in node.below" :key="child.unit.id" class="party-chart-child relative px-2 pt-5">
          <PartyChartBox :node="child" :lang="lang" />
        </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
/* Connectors from the line above to each child: a vertical stub, plus the
   horizontal bar halves that join siblings (none past the first / last). */
.party-chart-child::before,
.party-chart-child::after {
  content: '';
  position: absolute;
  top: 0;
  height: 0;
  border-top: 2px solid var(--color-neutral-500, #737373);
  width: 50%;
}
.party-chart-child::before {
  left: 0;
}
.party-chart-child::after {
  right: 0;
}
.party-chart-child:first-child::before,
.party-chart-child:last-child::after {
  border-top-color: transparent;
}
.party-chart-children > .party-chart-child > :first-child::before {
  content: '';
  position: absolute;
  top: 0;
  left: 50%;
  height: 1.25rem;
  border-left: 2px solid var(--color-neutral-500, #737373);
  transform: translateX(-1px);
}
</style>
