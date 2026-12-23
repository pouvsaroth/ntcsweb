<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import PartyStockMoveModal from '@/components/admin/PartyStockMoveModal.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { usePaginatedResource } from '@/composables/usePaginatedResource'
import { partyStockService, type StockItem, type StockMove, type StockMoveFilters, type StockMoveType, type StockPerson } from '@/services/partyStock'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'

/**
 * Political Party > Gift stock > Received & issued: every gift received and
 * given out, newest first, narrowed by type, dates, item, party person or a
 * search (name, place, purpose). PDF prints what the filters keep.
 */
const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()
const canReceive = computed(() => auth.can('party-stock.receive'))
const canIssue = computed(() => auth.can('party-stock.issue'))
const canManage = computed(() => auth.can('party-stock.manage'))

const { items: moves, meta, loading, error, setPage, setSearch, setFilter, fetch } = usePaginatedResource<StockMove>((query) => partyStockService.moves(query))

const filters = ref<StockMoveFilters>({ type: '', date_from: '', date_to: '', item_id: '', staff_id: '' })
const search = ref('')
function filter<K extends keyof StockMoveFilters>(key: K, value: StockMoveFilters[K]): void {
  filters.value[key] = value
  setFilter(key, value)
}
watch(search, (v) => setSearch(v.trim()))

const stockItems = ref<StockItem[]>([])
const people = ref<StockPerson[]>([])
/** Active items with what is in stock now, for the receive / issue form. */
const modalItems = ref<StockItem[]>([])
const typeTabs = computed(() => [
  { value: '' as const, label: t('admin.partyStock.all') },
  { value: 'in' as const, label: t('admin.partyStock.received') },
  { value: 'out' as const, label: t('admin.partyStock.issued') },
])
const itemOptions = computed(() => [{ value: '', label: t('admin.partyStock.allItems') }, ...stockItems.value.map((i) => ({ value: String(i.id), label: i.name }))])
const peopleOptions = computed(() => [{ value: '', label: t('admin.partyStock.everyone') }, ...people.value.map((p) => ({ value: String(p.id), label: p.name }))])

const qty = (n: number) => Number(n).toLocaleString(undefined, { maximumFractionDigits: 2 })
function dmy(iso: string): string {
  const [y, m, d] = iso.split('-')
  return `${d}-${m}-${y}`
}

const actionError = ref<string | null>(null)
const moveOpen = ref(false)
const moveType = ref<StockMoveType>('in')
async function openMove(type: StockMoveType): Promise<void> {
  moveType.value = type
  modalItems.value = await partyStockService.items({ status: 'active' }).catch(() => stockItems.value.filter((i) => i.status === 'active'))
  moveOpen.value = true
}
async function onSaved(): Promise<void> {
  await fetch()
}

async function remove(move: StockMove): Promise<void> {
  if (!(await confirmDialog.confirm({ message: t('admin.partyStock.deleteMoveConfirm', { date: dmy(move.moved_on), name: move.person_name }), danger: true }))) return
  actionError.value = null
  try {
    await partyStockService.removeMove(move.id)
    await fetch()
  } catch (e) {
    actionError.value = e instanceof ApiRequestError ? (e.errors?.move?.[0] ?? e.message) : t('admin.partyStock.saveFailed')
  }
}

const exporting = ref(false)
async function exportPdf(): Promise<void> {
  exporting.value = true
  actionError.value = null
  try {
    await partyStockService.movesPdf(filters.value, search.value.trim())
  } catch (e) {
    actionError.value = e instanceof ApiRequestError ? e.message : t('admin.partyStock.exportFailed')
  } finally {
    exporting.value = false
  }
}

onMounted(async () => {
  void fetch()
  ;[stockItems.value, people.value] = await Promise.all([
    partyStockService.items({}).catch(() => [] as StockItem[]),
    partyStockService.people().catch(() => [] as StockPerson[]),
  ])
})
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <div class="inline-flex rounded-lg border border-neutral-200 bg-white p-1">
        <button
          v-for="tab in typeTabs"
          :key="tab.value"
          type="button"
          class="rounded-md px-3 py-1.5 text-sm font-medium"
          :class="filters.type === tab.value ? 'bg-primary-50 text-primary-700' : 'text-neutral-600 hover:text-neutral-900'"
          @click="filter('type', tab.value)"
        >
          {{ tab.label }}
        </button>
      </div>
      <div class="flex flex-wrap gap-2">
        <BaseButton v-if="canReceive" @click="openMove('in')">{{ t('admin.partyStock.receive') }}</BaseButton>
        <BaseButton v-if="canIssue" @click="openMove('out')">{{ t('admin.partyStock.issue') }}</BaseButton>
        <BaseButton variant="outline" :loading="exporting" @click="exportPdf">PDF</BaseButton>
      </div>
    </div>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
      <BaseInput :model-value="filters.date_from" type="date" :label="t('admin.partyStock.dateFrom')" @update:model-value="filter('date_from', $event)" />
      <BaseInput :model-value="filters.date_to" type="date" :label="t('admin.partyStock.dateTo')" @update:model-value="filter('date_to', $event)" />
      <BaseSelect :model-value="filters.item_id" :options="itemOptions" :label="t('admin.partyStock.item')" @update:model-value="filter('item_id', $event)" />
      <SearchableSelect :model-value="filters.staff_id" :options="peopleOptions" :label="t('admin.partyStock.partyPerson')" @update:model-value="filter('staff_id', $event)" />
      <BaseInput v-model="search" :label="t('admin.partyStock.search')" :placeholder="t('admin.partyStock.searchMoveHint')" />
    </div>

    <BaseAlert v-if="error || actionError" variant="danger" class="mb-4">{{ actionError ?? error }}</BaseAlert>
    <div v-if="loading && moves.length === 0" class="flex justify-center py-10"><BaseSpinner /></div>
    <p v-else-if="moves.length === 0" class="rounded-lg border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">{{ t('admin.partyStock.noMoves') }}</p>
    <div v-else class="overflow-x-auto rounded-[--radius-card] border border-neutral-200 bg-white">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-neutral-200 bg-neutral-50 text-xs font-semibold tracking-wide text-neutral-500 uppercase">
          <tr>
            <th class="px-4 py-2">{{ t('admin.partyStock.date') }}</th>
            <th class="px-4 py-2">{{ t('admin.partyStock.type') }}</th>
            <th class="px-4 py-2">{{ t('admin.partyStock.person') }}</th>
            <th class="px-4 py-2">{{ t('admin.partyStock.purpose') }}</th>
            <th class="px-4 py-2">{{ t('admin.partyStock.items') }}</th>
            <th v-if="canManage" class="px-4 py-2"></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-neutral-100">
          <tr v-for="move in moves" :key="move.id" class="align-top">
            <td class="px-4 py-2.5 whitespace-nowrap">{{ dmy(move.moved_on) }}</td>
            <td class="px-4 py-2.5">
              <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="move.type === 'in' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800'">
                {{ move.type === 'in' ? t('admin.partyStock.received') : t('admin.partyStock.issued') }}
              </span>
            </td>
            <td class="px-4 py-2.5">
              <p class="font-medium text-neutral-900">{{ move.person_name }}</p>
              <p v-if="move.person_phone || move.person_place" class="text-xs text-neutral-500">{{ [move.person_phone, move.person_place].filter(Boolean).join(' · ') }}</p>
            </td>
            <td class="px-4 py-2.5 text-neutral-600">{{ move.purpose ?? '' }}<span v-if="move.note" class="block text-xs text-neutral-500">{{ move.note }}</span></td>
            <td class="px-4 py-2.5">
              <p v-for="line in move.lines" :key="line.item_id" class="whitespace-nowrap">
                {{ line.item_name }} — <strong class="tabular-nums">{{ qty(line.quantity) }}</strong> {{ line.unit }}
                <span v-if="line.note" class="text-xs text-neutral-500">· {{ line.note }}</span>
              </p>
            </td>
            <td v-if="canManage" class="px-4 py-2.5 text-right">
              <button type="button" class="text-sm font-medium text-red-600 hover:underline" @click="remove(move)">{{ t('admin.partyStock.delete') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <BasePagination v-if="meta" :meta="meta" class="mt-4" @update:page="setPage" />

    <PartyStockMoveModal v-model="moveOpen" :type="moveType" :items="modalItems" :people="people" @saved="onSaved" />
  </div>
</template>
