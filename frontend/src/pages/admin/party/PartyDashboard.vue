<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import ColumnChart, { type ChartGroup } from '@/components/admin/ColumnChart.vue'
import PlaceSelects from '@/components/admin/PlaceSelects.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import type { PlacePick } from '@/services/partyBranches'
import type { PlaceBrief } from '@/services/partyLocations'
import { PARTY_LEVELS, partyReportService, type PartyChartRow, type PartyDashboard, type PartyLevel } from '@/services/partyReport'
import { ApiRequestError } from '@/types/api'

/**
 * Political Party > Dashboard: how many candidates (full and reserve) and
 * agents there are for an election year, as columns by province, by district
 * and by commune. The filters apply to everything. Only places with someone
 * are shown, most people first; a long chart starts with the first ones.
 */
const { t, locale } = useI18n()

/** How many places a chart starts with. */
const FIRST = 30

/** Null until the server says which year is the newest. */
const year = ref<number | null>(null)
const place = ref<PlacePick>({ province_id: '', district_id: '', commune_id: '', village_id: '' })
const data = ref<PartyDashboard | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
const showAll = reactive<Record<PartyLevel, boolean>>({ province: false, district: false, commune: false })
const asTable = reactive<Record<PartyLevel, boolean>>({ province: false, district: false, commune: false })

let request = 0
async function load() {
  const mine = ++request
  loading.value = true
  error.value = null
  try {
    const result = await partyReportService.dashboard(year.value, place.value)
    if (mine !== request) return
    data.value = result
    year.value = result.election_year
  } catch (e) {
    if (mine !== request) return
    data.value = null
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyReport.loadFailed')
  } finally {
    if (mine === request) loading.value = false
  }
}
function reload() {
  for (const level of PARTY_LEVELS) showAll[level] = false
  void load()
}
function onYear(value: string) {
  year.value = Number(value)
  reload()
}
function onPlace(next: PlacePick) {
  place.value = next
  reload()
}
onMounted(load)

const yearOptions = computed(() => {
  const years = new Set([...(data.value?.years ?? []), ...(year.value === null ? [] : [year.value])])
  return [...years].sort((a, b) => b - a).map((y) => ({ value: String(y), label: String(y) }))
})

const number = new Intl.NumberFormat('en')
const placeName = (brief: PlaceBrief) => `${brief.name_km} (${brief.name_latin})`
const shortName = (brief: PlaceBrief) => (locale.value === 'km' ? brief.name_km : brief.name_latin)
const pickedName = computed(() => (data.value?.place ? placeName(data.value.place) : t('admin.electionOffices.everywhere')))
const candidates = (row: { full: number; reserve: number }) => row.full + row.reserve
const fullAndReserve = (row: { full: number; reserve: number }) =>
  `${t('admin.partyReport.counts.full')} ${number.format(row.full)} · ${t('admin.partyReport.counts.reserve')} ${number.format(row.reserve)}`
const within = (row: PartyChartRow) => row.within.map(shortName).join(' · ')

const tiles = computed(() => {
  const totals = data.value?.totals
  if (!totals) return []
  const women = (n: number) => `${t('admin.partyAgents.women')}: ${number.format(n)}`
  return [
    { key: 'candidates', label: t('admin.partyAgents.tabs.candidates'), value: candidates(totals), notes: [fullAndReserve(totals), women(totals.full_women + totals.reserve_women)] },
    { key: 'agents', label: t('admin.partyAgents.title'), value: totals.agents, notes: [women(totals.agents_women)] },
    ...PARTY_LEVELS.map((level) => ({ key: level, label: t(`admin.partyLocations.levels.${level}`), value: data.value!.levels[level].length, notes: [t('admin.partyDashboard.withPeople')] })),
  ]
})

const series = computed(() => [
  { key: 'candidates', name: t('admin.partyAgents.tabs.candidates') },
  { key: 'agents', name: t('admin.partyAgents.title') },
])
const charts = computed(() =>
  PARTY_LEVELS.map((level) => {
    const all = data.value?.levels[level] ?? []
    const rows = showAll[level] ? all : all.slice(0, FIRST)
    return {
      level,
      title: t(`admin.partyDashboard.by.${level}`),
      total: all.length,
      rows,
      groups: rows.map<ChartGroup>((row) => ({
        key: row.place.id,
        label: shortName(row.place),
        detail: within(row),
        values: [candidates(row), row.agents],
        notes: [fullAndReserve(row), ''],
      })),
    }
  }),
)
const empty = computed(() => !!data.value && data.value.levels.commune.length === 0)
</script>

<template>
  <div>
    <div class="mb-4">
      <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.partyDashboard.title') }}</h1>
      <p class="mt-1 text-sm text-neutral-500">{{ t('admin.partyDashboard.subtitle') }}</p>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <BaseSelect :model-value="year === null ? '' : String(year)" :options="yearOptions" :label="t('admin.communeMembers.year')" @update:model-value="onYear" />
      <PlaceSelects :model-value="place" :depth="3" :all-label="t('admin.partyLocations.all')" @update:model-value="onPlace" />
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading && !data" class="flex justify-center py-10"><BaseSpinner /></div>

    <!-- Reloading keeps the old numbers, faded, so the page does not jump. -->
    <div v-if="data" class="space-y-4 transition-opacity" :class="{ 'opacity-50': loading }" :aria-busy="loading">
      <div class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
        <p class="text-sm text-neutral-500">{{ pickedName }} · {{ data.election_year }}</p>
        <div class="mt-3 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
          <div v-for="tile in tiles" :key="tile.key">
            <p class="text-xs text-neutral-500">{{ tile.label }}</p>
            <p class="mt-1 text-2xl font-semibold text-neutral-900">{{ number.format(tile.value) }}</p>
            <p v-for="note in tile.notes" :key="note" class="text-xs text-neutral-500">{{ note }}</p>
          </div>
        </div>
      </div>

      <p v-if="empty" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">{{ t('admin.partyDashboard.empty') }}</p>

      <template v-else>
        <section v-for="chart in charts" :key="chart.level" class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
          <div class="mb-3 flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
            <div>
              <h2 class="font-semibold text-neutral-900">{{ chart.title }}</h2>
              <p class="text-xs text-neutral-500">{{ pickedName }} · {{ data.election_year }}</p>
            </div>
            <button type="button" class="text-sm font-medium text-primary-700 hover:underline" :aria-expanded="asTable[chart.level]" @click="asTable[chart.level] = !asTable[chart.level]">
              {{ asTable[chart.level] ? t('admin.partyDashboard.hideTable') : t('admin.partyDashboard.showTable') }}
            </button>
          </div>

          <ColumnChart :groups="chart.groups" :series="series" :chart-label="`${chart.title} · ${pickedName} · ${data.election_year}`" />

          <p v-if="chart.total > FIRST" class="mt-3 flex flex-wrap gap-x-3 text-xs text-neutral-500">
            <span v-if="!showAll[chart.level]">{{ t('admin.partyDashboard.firstOnly', { n: FIRST, total: number.format(chart.total) }) }}</span>
            <button type="button" class="font-medium text-primary-700 hover:underline" @click="showAll[chart.level] = !showAll[chart.level]">
              {{ showAll[chart.level] ? t('admin.partyDashboard.showFirst', { n: FIRST }) : t('admin.partyDashboard.showAll') }}
            </button>
          </p>

          <div v-if="asTable[chart.level]" class="mt-4 border-t border-neutral-100 pt-4">
            <!-- Cards on small screens (below sm) instead of the table. -->
            <div class="space-y-2 sm:hidden">
              <div v-for="row in chart.rows" :key="row.place.id" class="rounded-[--radius-card] border border-neutral-200 p-3 text-sm">
                <p class="font-medium text-neutral-900">{{ placeName(row.place) }}</p>
                <p v-if="row.within.length" class="text-xs text-neutral-500">{{ within(row) }}</p>
                <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1">
                  <div class="flex justify-between gap-2"><dt class="text-xs text-neutral-500">{{ series[0]!.name }}</dt><dd class="font-semibold tabular-nums">{{ number.format(candidates(row)) }}</dd></div>
                  <div class="flex justify-between gap-2"><dt class="text-xs text-neutral-500">{{ series[1]!.name }}</dt><dd class="font-semibold tabular-nums">{{ number.format(row.agents) }}</dd></div>
                  <div v-for="key in ['full', 'reserve'] as const" :key="key" class="flex justify-between gap-2"><dt class="text-xs text-neutral-500">{{ t(`admin.partyReport.counts.${key}`) }}</dt><dd class="tabular-nums">{{ number.format(row[key]) }}</dd></div>
                </dl>
              </div>
            </div>
            <div class="hidden overflow-x-auto sm:block">
              <table class="min-w-full text-sm">
                <thead class="bg-neutral-50 text-xs text-neutral-500">
                  <tr>
                    <th class="px-3 py-2 text-left font-medium">{{ t('admin.partyReport.no') }}</th>
                    <th class="px-3 py-2 text-left font-medium">{{ t(`admin.partyLocations.levels.${chart.level}`) }}</th>
                    <th class="px-3 py-2 text-right font-medium">{{ series[0]!.name }}</th>
                    <th class="px-3 py-2 text-right font-medium">{{ t('admin.partyReport.counts.full') }}</th>
                    <th class="px-3 py-2 text-right font-medium">{{ t('admin.partyReport.counts.reserve') }}</th>
                    <th class="px-3 py-2 text-right font-medium">{{ series[1]!.name }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-neutral-100">
                  <tr v-for="(row, index) in chart.rows" :key="row.place.id">
                    <td class="px-3 py-2 tabular-nums text-neutral-500">{{ index + 1 }}</td>
                    <td class="px-3 py-2">
                      <p class="font-medium text-neutral-900">{{ placeName(row.place) }}</p>
                      <p v-if="row.within.length" class="text-xs text-neutral-500">{{ within(row) }}</p>
                    </td>
                    <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ number.format(candidates(row)) }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ number.format(row.full) }}</td>
                    <td class="px-3 py-2 text-right tabular-nums">{{ number.format(row.reserve) }}</td>
                    <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ number.format(row.agents) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </section>
        <p class="text-xs text-neutral-500">{{ t('admin.partyDashboard.bothNote') }}</p>
      </template>
    </div>
  </div>
</template>
