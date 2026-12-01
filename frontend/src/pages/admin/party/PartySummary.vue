<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import PartyReportSettingsModal from '@/components/admin/PartyReportSettingsModal.vue'
import PlaceSelects from '@/components/admin/PlaceSelects.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import TaskProgressOverlay from '@/components/ui/TaskProgressOverlay.vue'
import { useTaskProgress } from '@/composables/useTaskProgress'
import { communeMembersService } from '@/services/communeMembers'
import type { PlacePick } from '@/services/partyBranches'
import type { PlaceBrief } from '@/services/partyLocations'
import { PARTY_DOCUMENTS, partyReportService, type PartyCounts, type PartyDocumentFormat, type PartyDocumentKind, type PartySummary, type PartySummaryRow } from '@/services/partyReport'
import { useAuthStore } from '@/stores/auth'
import { useImagePreviewStore } from '@/stores/imagePreview'
import { ApiRequestError } from '@/types/api'

/**
 * Political Party > Candidates & Agents, Summary: seats, candidates, agents
 * and missing full candidates per place for an election year, and a picked
 * district's official documents as Excel, PDF (to print) or an image: all
 * its communes, or only the ones ticked in the grid.
 */
const { t } = useI18n()
const auth = useAuthStore()
const imagePreview = useImagePreviewStore()
const progress = useTaskProgress()
const canUpdate = computed(() => auth.can('commune-members.update'))

const year = ref<number>(new Date().getFullYear())
const years = ref<number[]>([])
const yearOptions = computed(() => [...new Set([...years.value, year.value])].sort((a, b) => b - a).map((y) => ({ value: String(y), label: String(y) })))
const place = ref<PlacePick>({ province_id: '', district_id: '', commune_id: '', village_id: '' })

const summary = ref<PartySummary | null>(null)
const loading = ref(true)
const error = ref<string | null>(null)
let request = 0
async function load() {
  const mine = ++request
  loading.value = true
  error.value = null
  try {
    const result = await partyReportService.summary(year.value, place.value)
    if (mine === request) summary.value = result
  } catch (e) {
    if (mine !== request) return
    summary.value = null
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyReport.loadFailed')
  } finally {
    if (mine === request) loading.value = false
  }
}
function onYear(value: string) {
  year.value = Number(value)
  void load()
}
function onPlace(next: PlacePick) {
  place.value = next
  ticked.value = new Set()
  void load()
}
/** Open a province's districts, or a district's communes. */
function openRow(row: PartySummaryRow) {
  if (summary.value?.level === 'province') onPlace({ province_id: String(row.place.id), district_id: '', commune_id: '', village_id: '' })
  else if (summary.value?.level === 'district') onPlace({ ...place.value, district_id: String(row.place.id), commune_id: '', village_id: '' })
}

const placeName = (brief: PlaceBrief) => `${brief.name_km} (${brief.name_latin})`
const pickedName = computed(() => (summary.value?.place ? placeName(summary.value.place) : t('admin.electionOffices.everywhere')))
const rows = computed(() => summary.value?.rows ?? [])

// --- Communes ticked for the documents (none = all). Documents are per district, so only communes have boxes. ---
const ticked = ref(new Set<number>())
const canTick = computed(() => summary.value?.level === 'commune' && place.value.district_id !== '')
const tickedRows = computed(() => (canTick.value ? rows.value.filter((row) => ticked.value.has(row.place.id)) : []))
const allTicked = computed(() => rows.value.length > 0 && tickedRows.value.length === rows.value.length)
const someTicked = computed(() => tickedRows.value.length > 0 && !allTicked.value)
function tick(id: number, on: boolean) {
  const next = new Set(ticked.value)
  if (on) next.add(id)
  else next.delete(id)
  ticked.value = next
}
function tickAll(on: boolean) {
  ticked.value = new Set(on ? rows.value.map((row) => row.place.id) : [])
}
const totals = computed(() => {
  const counts = summary.value?.totals
  return [
    { key: 'seats', value: counts?.seats ?? 0, women: null },
    { key: 'full', value: counts?.full ?? 0, women: counts?.full_women ?? 0 },
    { key: 'reserve', value: counts?.reserve ?? 0, women: counts?.reserve_women ?? 0 },
    { key: 'agents', value: counts?.agents ?? 0, women: counts?.agents_women ?? 0 },
    { key: 'shortage', value: counts?.shortage ?? 0, women: null },
  ]
})
const COUNTS: (keyof PartyCounts)[] = ['seats', 'full', 'full_women', 'reserve', 'reserve_women', 'agents', 'agents_women', 'shortage']

// --- Official documents ---
const documentKind = ref<PartyDocumentKind>('all')
const withPapers = ref(false)
const documentOptions = computed(() => PARTY_DOCUMENTS.map((value) => ({ value, label: t(`admin.partyReport.documents.${value}`) })))
const hasLists = computed(() => documentKind.value !== 'summary')
/** An image is one page: the summary, or one commune's list. */
const canImage = computed(() => documentKind.value === 'summary' || (documentKind.value !== 'all' && (place.value.commune_id !== '' || tickedRows.value.length === 1)))
const exportError = ref<string | null>(null)

const pdf = ref<{ url: string; name: string } | null>(null)
const pdfFrame = ref<HTMLIFrameElement | null>(null)
function closePdf() {
  if (pdf.value) URL.revokeObjectURL(pdf.value.url)
  pdf.value = null
}
function saveAs(url: string, name: string) {
  const link = document.createElement('a')
  link.href = url
  link.download = name
  document.body.appendChild(link)
  link.click()
  link.remove()
}

let left = false
async function exportAs(format: PartyDocumentFormat) {
  // While the grid reloads, its ticks may not match the filters yet.
  if (progress.percent.value !== null || !place.value.district_id || loading.value) return
  exportError.value = null
  const name = `party-${documentKind.value}-${year.value}.${format}`
  const title = `${t(`admin.partyReport.documents.${documentKind.value}`)} · ${tickedRows.value.length === 1 ? placeName(tickedRows.value[0]!.place) : pickedName.value} · ${year.value}`
  try {
    progress.creep(t('admin.partyReport.creating'), 85)
    const blob = await partyReportService.export(
      format,
      { year: year.value, place: place.value, communeIds: tickedRows.value.map((row) => row.place.id), document: documentKind.value, papers: hasLists.value && withPapers.value },
      (fraction) => progress.set(t('admin.partyReport.downloading'), 85 + fraction * 15),
    )
    await progress.done()
    if (left) return
    if (format === 'png') {
      imagePreview.show({ title, fileName: name, blob })
    } else if (format === 'pdf') {
      closePdf()
      pdf.value = { url: URL.createObjectURL(blob), name }
    } else {
      const url = URL.createObjectURL(blob)
      saveAs(url, name)
      URL.revokeObjectURL(url)
    }
  } catch (e) {
    exportError.value = e instanceof ApiRequestError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : t('admin.partyReport.exportFailed')
  } finally {
    progress.reset()
  }
}
function printPdf() {
  pdfFrame.value?.contentWindow?.focus()
  pdfFrame.value?.contentWindow?.print()
}

const settingsOpen = ref(false)

onMounted(async () => {
  years.value = await communeMembersService.years().catch(() => [])
  if (years.value.length) year.value = years.value[0]
  await load()
})
onBeforeUnmount(() => {
  left = true
  closePdf()
})
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0 flex-1 basis-64">
        <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.partyReport.title') }}</h1>
        <p class="mt-1 text-sm text-neutral-500">{{ t('admin.partyReport.subtitle') }}</p>
      </div>
      <BaseButton v-if="canUpdate" variant="outline" @click="settingsOpen = true">{{ t('admin.partyReport.heading') }}</BaseButton>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <BaseSelect :model-value="String(year)" :options="yearOptions" :label="t('admin.communeMembers.year')" @update:model-value="onYear" />
      <PlaceSelects :model-value="place" :depth="3" :all-label="t('admin.partyLocations.all')" @update:model-value="onPlace" />
    </div>

    <div class="mb-4 rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
      <p class="text-sm text-neutral-500">{{ pickedName }} · {{ year }}</p>
      <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-5">
        <div v-for="item in totals" :key="item.key">
          <p class="text-xs text-neutral-500">{{ t(`admin.partyReport.counts.${item.key}`) }}</p>
          <p class="mt-1 text-2xl font-semibold tabular-nums" :class="item.key === 'shortage' && item.value > 0 ? 'text-danger-600' : 'text-neutral-900'">{{ item.value }}</p>
          <p v-if="item.women !== null" class="text-xs text-neutral-500">{{ t('admin.partyAgents.women') }}: {{ item.women }}</p>
        </div>
      </div>
    </div>

    <div class="mb-4 rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
      <h2 class="font-semibold text-neutral-900">{{ t('admin.partyReport.official') }}</h2>
      <p class="mt-1 text-sm text-neutral-500">{{ place.district_id ? t('admin.partyReport.officialHint') : t('admin.partyReport.pickDistrict') }}</p>
      <div class="mt-3 flex flex-wrap items-end gap-3">
        <BaseSelect v-model="documentKind" class="w-full sm:w-64" :options="documentOptions" :label="t('admin.partyReport.document')" />
        <label v-if="hasLists" class="flex items-center gap-2 py-2 text-sm text-neutral-700">
          <input v-model="withPapers" type="checkbox" class="h-4 w-4 rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
          {{ t('admin.partyReport.withPapers') }}
        </label>
        <div class="flex flex-wrap gap-2">
          <BaseButton variant="outline" :disabled="!place.district_id || loading" @click="exportAs('xlsx')">{{ t('admin.partyReport.excel') }}</BaseButton>
          <BaseButton variant="outline" :disabled="!place.district_id || loading" @click="exportAs('pdf')">{{ t('admin.partyReport.pdf') }}</BaseButton>
          <BaseButton variant="outline" :disabled="!place.district_id || !canImage || loading" @click="exportAs('png')">{{ t('admin.partyReport.image') }}</BaseButton>
        </div>
      </div>
      <p v-if="tickedRows.length > 0" class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg bg-primary-50 px-3 py-2 text-sm text-primary-900">
        <span>{{ t('admin.partyReport.ticked', { n: tickedRows.length, total: rows.length }) }}</span>
        <button type="button" class="font-medium underline" @click="tickAll(false)">{{ t('admin.partyReport.untickAll') }}</button>
      </p>
      <p v-if="place.district_id && !canImage" class="mt-2 text-xs text-neutral-500">{{ t('admin.partyReport.imageHint') }}</p>
      <BaseAlert v-if="exportError" variant="danger" class="mt-3">{{ exportError }}</BaseAlert>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>

    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <p v-else-if="rows.length === 0 && !error" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">{{ t('admin.partyReport.empty') }}</p>
    <template v-else-if="summary && rows.length">
      <!-- Cards on small screens (below sm) instead of the table. -->
      <div class="space-y-2 sm:hidden">
        <label v-if="canTick" class="flex items-center gap-3 px-3 py-1 text-sm font-medium text-neutral-700">
          <input
            type="checkbox"
            :checked="allTicked"
            :indeterminate.prop="someTicked"
            class="h-4 w-4 rounded border-neutral-300 text-primary-600 focus:ring-primary-500"
            @change="tickAll(($event.target as HTMLInputElement).checked)"
          />
          {{ t('admin.partyReport.tickAll') }}
        </label>
        <div v-for="row in rows" :key="row.place.id" class="rounded-[--radius-card] border border-neutral-200 bg-white p-3 shadow-[--shadow-card]">
          <button v-if="summary.level !== 'commune'" type="button" class="text-left font-medium text-primary-700" @click="openRow(row)">{{ placeName(row.place) }}</button>
          <label v-else-if="canTick" class="flex items-center gap-3 font-medium text-neutral-900">
            <input
              type="checkbox"
              :checked="ticked.has(row.place.id)"
              class="h-4 w-4 shrink-0 rounded border-neutral-300 text-primary-600 focus:ring-primary-500"
              @change="tick(row.place.id, ($event.target as HTMLInputElement).checked)"
            />
            {{ placeName(row.place) }}
          </label>
          <p v-else class="font-medium text-neutral-900">{{ placeName(row.place) }}</p>
          <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
            <div v-for="key in COUNTS" :key="key" class="flex justify-between gap-2">
              <dt class="text-xs text-neutral-500">{{ t(`admin.partyReport.counts.${key}`) }}</dt>
              <dd class="font-medium tabular-nums" :class="key === 'shortage' && row[key] > 0 ? 'text-danger-600' : 'text-neutral-900'">{{ row[key] }}</dd>
            </div>
          </dl>
        </div>
      </div>

      <div class="hidden overflow-x-auto rounded-[--radius-card] border border-neutral-200 bg-white shadow-[--shadow-card] sm:block">
        <table class="min-w-full text-sm">
          <thead class="bg-neutral-50 text-xs text-neutral-500">
            <tr>
              <th v-if="canTick" class="w-10 px-3 py-3 text-left">
                <input
                  type="checkbox"
                  :checked="allTicked"
                  :indeterminate.prop="someTicked"
                  :title="t('admin.partyReport.tickAll')"
                  :aria-label="t('admin.partyReport.tickAll')"
                  class="h-4 w-4 rounded border-neutral-300 text-primary-600 focus:ring-primary-500"
                  @change="tickAll(($event.target as HTMLInputElement).checked)"
                />
              </th>
              <th class="px-3 py-3 text-left font-medium">{{ t('admin.partyReport.no') }}</th>
              <th class="px-3 py-3 text-left font-medium">{{ t(`admin.partyLocations.levels.${summary.level}`) }}</th>
              <th v-for="key in COUNTS" :key="key" class="px-3 py-3 text-right font-medium">{{ t(`admin.partyReport.counts.${key}`) }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-neutral-100">
            <tr v-for="(row, index) in rows" :key="row.place.id">
              <td v-if="canTick" class="px-3 py-3">
                <input
                  type="checkbox"
                  :checked="ticked.has(row.place.id)"
                  :aria-label="placeName(row.place)"
                  class="h-4 w-4 rounded border-neutral-300 text-primary-600 focus:ring-primary-500"
                  @change="tick(row.place.id, ($event.target as HTMLInputElement).checked)"
                />
              </td>
              <td class="px-3 py-3 tabular-nums text-neutral-500">{{ index + 1 }}</td>
              <td class="px-3 py-3">
                <button v-if="summary.level !== 'commune'" type="button" class="text-left font-medium text-primary-700 hover:underline" @click="openRow(row)">{{ placeName(row.place) }}</button>
                <span v-else class="font-medium text-neutral-900">{{ placeName(row.place) }}</span>
              </td>
              <td v-for="key in COUNTS" :key="key" class="px-3 py-3 text-right tabular-nums" :class="key === 'shortage' && row[key] > 0 ? 'font-semibold text-danger-600' : 'text-neutral-900'">{{ row[key] }}</td>
            </tr>
          </tbody>
          <tfoot class="border-t border-neutral-200 bg-neutral-50 font-semibold text-neutral-900">
            <tr>
              <td v-if="canTick" class="px-3 py-3"></td>
              <td class="px-3 py-3"></td>
              <td class="px-3 py-3">{{ t('admin.partyReport.total') }}</td>
              <td v-for="key in COUNTS" :key="key" class="px-3 py-3 text-right tabular-nums" :class="key === 'shortage' && summary.totals[key] > 0 ? 'text-danger-600' : ''">{{ summary.totals[key] }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </template>

    <BaseModal :model-value="pdf !== null" size="xl" :title="t('admin.partyReport.pdf')" @update:model-value="closePdf">
      <iframe v-if="pdf" ref="pdfFrame" :src="pdf.url" :title="pdf.name" class="h-[70vh] w-full rounded border border-neutral-200" />
      <template #footer>
        <BaseButton variant="outline" @click="closePdf">{{ t('common.close') }}</BaseButton>
        <BaseButton v-if="pdf" variant="outline" @click="saveAs(pdf.url, pdf.name)">{{ t('admin.partyReport.download') }}</BaseButton>
        <BaseButton class="hidden sm:inline-flex" @click="printPdf">{{ t('admin.partyReport.print') }}</BaseButton>
      </template>
    </BaseModal>

    <PartyReportSettingsModal v-model="settingsOpen" />
    <TaskProgressOverlay :percent="progress.percent.value" :label="progress.label.value" />
  </div>
</template>
