<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import CommuneMemberFormModal from '@/components/admin/CommuneMemberFormModal.vue'
import CommuneMemberImportModal from '@/components/admin/CommuneMemberImportModal.vue'
import PartyPapersBadge from '@/components/admin/PartyPapersBadge.vue'
import PartyPapersModal from '@/components/admin/PartyPapersModal.vue'
import PlaceSelects from '@/components/admin/PlaceSelects.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import DataTable from '@/components/ui/DataTable.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import { usePaginatedResource } from '@/composables/usePaginatedResource'
import { agentPapersService, partyAgentsService, type AgentSummary, type PartyAgent } from '@/services/partyAgents'
import type { PlacePick } from '@/services/partyBranches'
import type { PlaceBrief } from '@/services/partyLocations'
import { PAPER_FILTERS } from '@/services/partyPapers'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'
import { genderLabel } from '@/utils/gender'

/**
 * Political Party > Candidates & Agents, Agents: the party's polling and
 * counting agents by commune and election office, for an election year: new
 * people, or picked from HRM staff (a candidate can be an agent too). Same
 * permissions and papers as the Candidates tab.
 */
const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()
const canCreate = computed(() => auth.can('commune-members.create'))
const canUpdate = computed(() => auth.can('commune-members.update'))
const canDelete = computed(() => auth.can('commune-members.delete'))
const canImport = computed(() => canCreate.value && canUpdate.value)

const summary = ref<AgentSummary | null>(null)
const { items, meta, loading, error, setPage, setSearch, setFilter, fetch } = usePaginatedResource<PartyAgent>(async (query) => {
  const result = await partyAgentsService.list(query)
  summary.value = result.summary
  return result
})

const year = ref<number>(new Date().getFullYear())
const years = ref<number[]>([])
const yearOptions = computed(() => [...new Set([...years.value, year.value])].sort((a, b) => b - a).map((y) => ({ value: String(y), label: String(y) })))
const place = ref<PlacePick>({ province_id: '', district_id: '', commune_id: '', village_id: '' })
const search = ref('')
const papers = ref('')
const paperOptions = computed(() => [
  { value: '', label: t('admin.partyPapers.filters.all') },
  ...PAPER_FILTERS.map((value) => ({ value, label: t(`admin.partyPapers.filters.${value}`) })),
])

function onPlace(next: PlacePick) {
  for (const key of ['province_id', 'district_id', 'commune_id'] as const) {
    if (place.value[key] !== next[key]) setFilter(key, next[key] || undefined)
  }
  place.value = next
}
function onYear(value: string) {
  year.value = Number(value)
  setFilter('election_year', value)
}
function onPapers(value: string) {
  papers.value = value
  setFilter('papers', value || undefined)
}
function onSearch(value: string) {
  search.value = value
  setSearch(value)
}
function reload() {
  void fetch()
  void partyAgentsService.years().then((list) => (years.value = list)).catch(() => undefined)
}

const pickedName = computed(() => {
  const brief = summary.value?.place
  return brief ? `${brief.name_km} (${brief.name_latin})` : t('admin.electionOffices.everywhere')
})
const totals = computed(() => [
  { key: 'total', label: t('admin.partyAgents.total'), value: summary.value?.total ?? 0 },
  { key: 'women', label: t('admin.partyAgents.women'), value: summary.value?.women ?? 0 },
  { key: 'offices', label: t('admin.partyAgents.offices'), value: summary.value?.offices ?? 0 },
  { key: 'communes', label: t('admin.communeMembers.communes'), value: summary.value?.communes ?? 0 },
])

const placeText = (row: PartyAgent) =>
  [row.commune, row.district, row.province]
    .filter((p): p is PlaceBrief => p !== null)
    .map((p) => `${p.name_km} (${p.name_latin})`)
    .join(' · ')
/** The village picked (or the address an imported file gave), else the staff record's village. */
const addressText = (row: PartyAgent) => row.address || (row.staff?.village ? `${row.staff.village.name_km} (${row.staff.village.name_latin})` : '')

const columns = computed(() => [
  { key: 'office_code', label: t('admin.communeMembers.office') },
  { key: 'name', label: t('admin.communeMembers.name') },
  { key: 'papers', label: t('admin.partyPapers.title') },
  { key: 'gender', label: t('admin.communeMembers.genderBirth') },
  { key: 'national_id', label: t('admin.communeMembers.idCard') },
  { key: 'phone', label: t('admin.communeMembers.phone') },
  { key: 'address', label: t('admin.communeMembers.village') },
  { key: 'joined_on', label: t('admin.communeMembers.joinedOn') },
  ...(place.value.commune_id ? [] : [{ key: 'commune', label: t('admin.partyLocations.levels.commune') }]),
  ...(canUpdate.value || canDelete.value ? [{ key: 'actions', label: '', align: 'text-right' }] : []),
])

const papersOpen = ref(false)
const papersOf = ref<PartyAgent | null>(null)
function openPapers(agent: PartyAgent) {
  papersOf.value = agent
  papersOpen.value = true
}

const importOpen = ref(false)
function onImported(importedYear: number) {
  if (importedYear !== year.value) onYear(String(importedYear))
  reload()
}

const formOpen = ref(false)
const editing = ref<PartyAgent | null>(null)
function open(agent: PartyAgent | null) {
  editing.value = agent
  formOpen.value = true
}

const actionError = ref<string | null>(null)
async function remove(agent: PartyAgent) {
  if (!(await confirmDialog.confirm({ message: t('admin.partyAgents.removeConfirm', { name: agent.staff?.name ?? '' }), danger: true }))) return
  actionError.value = null
  try {
    await partyAgentsService.remove(agent.id)
    reload()
  } catch (e) {
    actionError.value = e instanceof ApiRequestError ? e.message : t('admin.communeMembers.removeFailed')
  }
}

onMounted(async () => {
  years.value = await partyAgentsService.years().catch(() => [])
  if (years.value.length) year.value = years.value[0]
  setFilter('election_year', String(year.value))
})
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
      <div class="min-w-0 flex-1 basis-64">
        <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.partyAgents.title') }}</h1>
        <p class="mt-1 text-sm text-neutral-500">{{ t('admin.partyAgents.subtitle') }}</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <BaseButton v-if="canImport" variant="outline" @click="importOpen = true">{{ t('admin.communeMembers.import') }}</BaseButton>
        <BaseButton v-if="canCreate" @click="open(null)">{{ t('admin.partyAgents.add') }}</BaseButton>
      </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <BaseSelect :model-value="String(year)" :options="yearOptions" :label="t('admin.communeMembers.year')" @update:model-value="onYear" />
      <PlaceSelects :model-value="place" :depth="3" :all-label="t('admin.partyLocations.all')" @update:model-value="onPlace" />
    </div>

    <div class="mb-4 rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card]">
      <p class="text-sm text-neutral-500">{{ pickedName }} · {{ year }}</p>
      <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <div v-for="item in totals" :key="item.key">
          <p class="text-xs text-neutral-500">{{ item.label }}</p>
          <p class="mt-1 text-2xl font-semibold tabular-nums" :class="item.key === 'total' ? 'text-primary-700' : 'text-neutral-900'">{{ item.value }}</p>
        </div>
      </div>
    </div>

    <div class="mb-3 grid gap-3 sm:grid-cols-[1fr_14rem]">
      <input
        type="search"
        :value="search"
        :placeholder="t('admin.communeMembers.searchPlaceholder')"
        class="block w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
        @input="onSearch(($event.target as HTMLInputElement).value)"
      />
      <BaseSelect :model-value="papers" :options="paperOptions" @update:model-value="onPapers" />
    </div>

    <BaseAlert v-if="error || actionError" variant="danger" class="mb-4">{{ error || actionError }}</BaseAlert>

    <!-- Cards on small screens (below sm) instead of the table. -->
    <div class="sm:hidden">
      <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
      <p v-else-if="items.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">{{ t('admin.partyAgents.empty') }}</p>
      <div v-else class="space-y-2">
        <div v-for="row in items" :key="row.id" class="rounded-[--radius-card] border border-neutral-200 bg-white p-3 shadow-[--shadow-card]">
          <div class="flex items-start gap-3">
            <img v-if="row.staff?.photo_url" :src="row.staff.photo_url" alt="" class="h-12 w-12 shrink-0 rounded-full object-cover" />
            <div v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-neutral-100 text-sm font-medium text-neutral-500">{{ row.staff?.name?.charAt(0) ?? '?' }}</div>
            <div class="min-w-0 flex-1">
              <p class="font-medium text-neutral-900">{{ row.staff?.name ?? '—' }}</p>
              <p class="text-xs text-neutral-500">{{ row.staff?.employee_code }}<template v-if="row.staff?.other_name"> · {{ row.staff.other_name }}</template></p>
              <p class="mt-1 text-xs text-neutral-600">{{ genderLabel(row.staff?.gender) }}<template v-if="row.staff?.date_of_birth"> · {{ formatDate(row.staff.date_of_birth) }}</template><template v-if="row.staff?.phone"> · {{ row.staff.phone }}</template></p>
              <p v-if="row.staff?.national_id" class="text-xs text-neutral-600">{{ t('admin.communeMembers.idCard') }}: {{ row.staff.national_id }}</p>
              <p v-if="addressText(row)" class="text-xs text-neutral-500">{{ addressText(row) }}</p>
              <p v-if="row.joined_on" class="text-xs text-neutral-600">{{ t('admin.communeMembers.joinedOn') }}: {{ formatDate(row.joined_on) }}</p>
              <p v-if="row.remark" class="text-xs text-neutral-500">{{ t('admin.communeMembers.remark') }}: {{ row.remark }}</p>
              <p v-if="!place.commune_id" class="text-xs text-neutral-500">{{ placeText(row) }}</p>
            </div>
            <div class="text-right">
              <BaseBadge v-if="row.office_code" variant="primary" class="whitespace-nowrap">{{ t('admin.partyAgents.officeNo', { code: row.office_code }) }}</BaseBadge>
              <BaseBadge v-if="row.staff?.left" variant="warning" class="mt-1">{{ t('admin.communeMembers.left') }}</BaseBadge>
            </div>
          </div>
          <div class="mt-2 flex items-center justify-end gap-3">
            <PartyPapersBadge :papers="row.papers" :can-upload="canUpdate" class="mr-auto" @click="openPapers(row)" />
            <EditIconButton v-if="canUpdate" @click="open(row)" />
            <button v-if="canDelete" type="button" class="text-sm font-medium text-danger-600 hover:text-red-700" @click="remove(row)">{{ t('admin.communeMembers.remove') }}</button>
          </div>
        </div>
      </div>
    </div>

    <DataTable class="hidden sm:block" :columns="columns" :rows="items" row-key="id" :loading="loading" :empty-message="t('admin.partyAgents.empty')">
      <template #cell-office_code="{ row }"><span class="font-medium tabular-nums">{{ row.office_code ?? '—' }}</span></template>
      <template #cell-name="{ row }">
        <div class="flex items-center gap-3">
          <img v-if="row.staff?.photo_url" :src="row.staff.photo_url" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover" />
          <div v-else class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-neutral-100 text-xs font-medium text-neutral-500">{{ row.staff?.name?.charAt(0) ?? '?' }}</div>
          <div class="min-w-0">
            <p class="font-medium text-neutral-900">{{ row.staff?.name ?? '—' }}</p>
            <p class="text-xs text-neutral-500">
              {{ row.staff?.employee_code }}<template v-if="row.staff?.position"> · {{ row.staff.position }}</template>
              <BaseBadge v-if="row.staff?.left" variant="warning" class="ml-1">{{ t('admin.communeMembers.left') }}</BaseBadge>
            </p>
          </div>
        </div>
      </template>
      <template #cell-papers="{ row }"><PartyPapersBadge :papers="row.papers" :can-upload="canUpdate" @click="openPapers(row)" /></template>
      <template #cell-gender="{ row }">
        <p>{{ genderLabel(row.staff?.gender) }}</p>
        <p class="text-xs tabular-nums text-neutral-500">{{ row.staff?.date_of_birth ? formatDate(row.staff.date_of_birth) : '' }}</p>
      </template>
      <template #cell-national_id="{ row }"><span class="tabular-nums">{{ row.staff?.national_id ?? '—' }}</span></template>
      <template #cell-phone="{ row }"><span class="whitespace-nowrap tabular-nums">{{ row.staff?.phone ?? '—' }}</span></template>
      <template #cell-joined_on="{ row }"><span class="whitespace-nowrap tabular-nums">{{ row.joined_on ? formatDate(row.joined_on) : '—' }}</span></template>
      <template #cell-address="{ row }">
        <p class="text-sm text-neutral-700">{{ addressText(row) || '—' }}</p>
        <p v-if="row.remark" class="max-w-48 whitespace-normal text-xs text-neutral-500">{{ row.remark }}</p>
      </template>
      <template #cell-commune="{ row }"><span class="block min-w-40 max-w-xs whitespace-normal text-sm text-neutral-700">{{ placeText(row) }}</span></template>
      <template #cell-actions="{ row }">
        <div class="flex items-center justify-end gap-3">
          <EditIconButton v-if="canUpdate" @click="open(row)" />
          <button v-if="canDelete" type="button" class="text-sm font-medium text-danger-600 hover:text-red-700" @click="remove(row)">{{ t('admin.communeMembers.remove') }}</button>
        </div>
      </template>
    </DataTable>

    <BasePagination v-if="meta" :meta="meta" sticky class="mt-4" @update:page="setPage" />

    <CommuneMemberImportModal v-model="importOpen" :year="year" @imported="onImported" />
    <CommuneMemberFormModal v-model="formOpen" kind="agent" :member="editing" :year="year" :place="place" @saved="reload" />
    <PartyPapersModal v-model="papersOpen" :owner-id="papersOf?.id ?? null" :name="papersOf?.staff?.name ?? ''" :service="agentPapersService" :can-edit="canUpdate" @changed="fetch" />
  </div>
</template>
