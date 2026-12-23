<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import PartyStockMoveModal from '@/components/admin/PartyStockMoveModal.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { partyStockService, type StockCardRow, type StockItem, type StockMoveType, type StockPerson } from '@/services/partyStock'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'

/**
 * Political Party > Gift stock > Stock: every item kept with what came in,
 * went out and is left. Receive gifts, give them out, add items, and open an
 * item's stock card (each movement with the stock after it).
 */
const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()
const canReceive = computed(() => auth.can('party-stock.receive'))
const canIssue = computed(() => auth.can('party-stock.issue'))
const canManage = computed(() => auth.can('party-stock.manage'))

const items = ref<StockItem[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const search = ref('')
const status = ref('active')
const statusOptions = computed(() => [
  { value: 'active', label: t('admin.partyStock.statusActive') },
  { value: 'inactive', label: t('admin.partyStock.statusInactive') },
  { value: '', label: t('admin.partyStock.statusAll') },
])

async function load(): Promise<void> {
  loading.value = true
  error.value = null
  try {
    items.value = await partyStockService.items({ search: search.value.trim(), status: status.value })
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyStock.loadFailed')
  } finally {
    loading.value = false
  }
}
let timer: ReturnType<typeof setTimeout> | undefined
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(load, 300)
})
watch(status, load)

const qty = (n: number) => Number(n).toLocaleString(undefined, { maximumFractionDigits: 2 })

// --- Receive / issue ---------------------------------------------------------
const people = ref<StockPerson[]>([])
const allActive = ref<StockItem[]>([])
const moveOpen = ref(false)
const moveType = ref<StockMoveType>('in')
async function openMove(type: StockMoveType): Promise<void> {
  moveType.value = type
  try {
    ;[allActive.value, people.value] = await Promise.all([partyStockService.items({ status: 'active' }), people.value.length ? people.value : partyStockService.people()])
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyStock.loadFailed')
    return
  }
  moveOpen.value = true
}

// --- Add / edit item ---------------------------------------------------------
const itemOpen = ref(false)
const editing = ref<StockItem | null>(null)
const form = reactive({ name: '', unit: '', category: '', note: '', status: 'active' })
/** Adding an item: what was received of it (optional), on a date, from someone. */
const received = reactive({ quantity: '', on: '', who: 'other', staff_id: '', from: '', phone: '' })
const peopleOptions = computed(() => people.value.map((p) => ({ value: String(p.id), label: [p.name, p.employee_code, p.position].filter(Boolean).join(' · ') })))
const hasReceived = computed(() => !editing.value && received.quantity.trim() !== '')
const receivedReady = computed(() => !hasReceived.value || (!!received.on && (received.who === 'party' ? !!received.staff_id : received.from.trim() !== '')))
const todayIso = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)
const saving = ref(false)

function openItem(item: StockItem | null): void {
  editing.value = item
  Object.assign(form, { name: item?.name ?? '', unit: item?.unit ?? '', category: item?.category ?? '', note: item?.note ?? '', status: item?.status ?? 'active' })
  Object.assign(received, { quantity: '', on: todayIso(), who: 'other', staff_id: '', from: '', phone: '' })
  errors.value = {}
  formError.value = null
  itemOpen.value = true
  if (!item && canReceive.value && people.value.length === 0) {
    partyStockService.people().then((list) => (people.value = list)).catch(() => {
      // No party people to pick: "Someone else" still works.
    })
  }
}

async function saveItem(): Promise<void> {
  saving.value = true
  errors.value = {}
  formError.value = null
  try {
    await partyStockService.saveItem(editing.value?.id ?? null, {
      name: form.name.trim(),
      unit: form.unit.trim(),
      category: form.category.trim() || null,
      note: form.note.trim() || null,
      status: form.status as StockItem['status'],
      ...(hasReceived.value
        ? {
            received_quantity: Number(received.quantity),
            received_on: received.on,
            received_staff_id: received.who === 'party' ? Number(received.staff_id) : null,
            received_from: received.who === 'party' ? null : received.from.trim(),
            received_phone: received.who === 'party' ? null : received.phone.trim() || null,
          }
        : {}),
    })
    itemOpen.value = false
    await load()
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else formError.value = e instanceof ApiRequestError ? e.message : t('admin.partyStock.saveFailed')
  } finally {
    saving.value = false
  }
}

async function removeItem(item: StockItem): Promise<void> {
  if (!(await confirmDialog.confirm({ message: t('admin.partyStock.deleteItemConfirm', { name: item.name }), danger: true }))) return
  try {
    await partyStockService.removeItem(item.id)
    await load()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? (e.errors?.item?.[0] ?? e.message) : t('admin.partyStock.saveFailed')
  }
}

// --- Stock card --------------------------------------------------------------
const cardOpen = ref(false)
const cardItem = ref<StockItem | null>(null)
const cardRows = ref<StockCardRow[]>([])
const cardLoading = ref(false)
async function openCard(item: StockItem): Promise<void> {
  cardItem.value = item
  cardRows.value = []
  cardOpen.value = true
  cardLoading.value = true
  try {
    const card = await partyStockService.card(item.id)
    cardItem.value = card.item
    cardRows.value = card.rows
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyStock.loadFailed')
    cardOpen.value = false
  } finally {
    cardLoading.value = false
  }
}
function dmy(iso: string): string {
  const [y, m, d] = iso.split('-')
  return `${d}-${m}-${y}`
}

const exporting = ref(false)
async function exportPdf(): Promise<void> {
  exporting.value = true
  try {
    await partyStockService.itemsPdf({ search: search.value.trim(), status: status.value })
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyStock.exportFailed')
  } finally {
    exporting.value = false
  }
}

onMounted(load)
const err = (k: string) => errors.value[k]?.[0]
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
      <div class="flex flex-wrap items-end gap-3">
        <div class="w-64"><BaseInput v-model="search" :label="t('admin.partyStock.search')" :placeholder="t('admin.partyStock.searchItemHint')" /></div>
        <div class="w-40"><BaseSelect v-model="status" :options="statusOptions" :label="t('admin.partyStock.status')" /></div>
      </div>
      <div class="flex flex-wrap gap-2">
        <BaseButton v-if="canReceive" @click="openMove('in')">{{ t('admin.partyStock.receive') }}</BaseButton>
        <BaseButton v-if="canIssue" @click="openMove('out')">{{ t('admin.partyStock.issue') }}</BaseButton>
        <BaseButton v-if="canManage" variant="outline" @click="openItem(null)">{{ t('admin.partyStock.addItem') }}</BaseButton>
        <BaseButton variant="outline" :loading="exporting" @click="exportPdf">PDF</BaseButton>
      </div>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <p v-else-if="items.length === 0" class="rounded-lg border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">
      {{ t('admin.partyStock.noItems') }}
    </p>
    <div v-else class="overflow-x-auto rounded-[--radius-card] border border-neutral-200 bg-white">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-neutral-200 bg-neutral-50 text-xs font-semibold tracking-wide text-neutral-500 uppercase">
          <tr>
            <th class="px-4 py-2">{{ t('admin.partyStock.item') }}</th>
            <th class="px-4 py-2">{{ t('admin.partyStock.unit') }}</th>
            <th class="px-4 py-2 text-right">{{ t('admin.partyStock.received') }}</th>
            <th class="px-4 py-2 text-right">{{ t('admin.partyStock.issued') }}</th>
            <th class="px-4 py-2 text-right">{{ t('admin.partyStock.inStock') }}</th>
            <th class="px-4 py-2"></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-neutral-100">
          <tr v-for="item in items" :key="item.id">
            <td class="px-4 py-2.5">
              <p class="font-medium text-neutral-900">
                {{ item.name }}
                <span v-if="item.status !== 'active'" class="ml-1 rounded-full bg-neutral-100 px-2 py-0.5 text-xs font-normal text-neutral-500">{{ t('admin.partyStock.statusInactive') }}</span>
              </p>
              <p v-if="item.category || item.note" class="text-xs text-neutral-500">{{ [item.category, item.note].filter(Boolean).join(' · ') }}</p>
            </td>
            <td class="px-4 py-2.5 text-neutral-700">{{ item.unit }}</td>
            <td class="px-4 py-2.5 text-right tabular-nums text-green-700">{{ qty(item.in) }}</td>
            <td class="px-4 py-2.5 text-right tabular-nums text-amber-700">{{ qty(item.out) }}</td>
            <td class="px-4 py-2.5 text-right text-base font-semibold tabular-nums" :class="item.balance <= 0 ? 'text-red-600' : 'text-neutral-900'">{{ qty(item.balance) }}</td>
            <td class="px-4 py-2.5 text-right whitespace-nowrap">
              <button type="button" class="text-sm font-medium text-secondary-700 hover:underline" @click="openCard(item)">{{ t('admin.partyStock.card') }}</button>
              <button v-if="canManage" type="button" class="ml-3 text-sm font-medium text-secondary-700 hover:underline" @click="openItem(item)">{{ t('admin.partyStock.edit') }}</button>
              <button v-if="canManage" type="button" class="ml-3 text-sm font-medium text-red-600 hover:underline" @click="removeItem(item)">{{ t('admin.partyStock.delete') }}</button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <PartyStockMoveModal v-model="moveOpen" :type="moveType" :items="allActive" :people="people" @saved="load" />

    <BaseModal v-model="itemOpen" size="md" :title="t(editing ? 'admin.partyStock.editItem' : 'admin.partyStock.addItem')">
      <form id="party-stock-item-form" class="space-y-4" novalidate @submit.prevent="saveItem">
        <BaseAlert v-if="formError" variant="danger">{{ formError }}</BaseAlert>
        <BaseInput v-model="form.name" :label="t('admin.partyStock.itemName')" :placeholder="t('admin.partyStock.itemNameHint')" :error="err('name')" required />
        <div class="grid gap-4 sm:grid-cols-2">
          <BaseInput v-model="form.unit" :label="t('admin.partyStock.unit')" :placeholder="t('admin.partyStock.unitHint')" :error="err('unit')" required />
          <BaseInput v-model="form.category" :label="t('admin.partyStock.category')" :error="err('category')" />
        </div>
        <BaseInput v-model="form.note" :label="t('admin.partyStock.note')" :error="err('note')" />
        <fieldset v-if="!editing && canReceive" class="space-y-4 rounded-lg border border-neutral-200 p-3">
          <legend class="px-1 text-sm font-semibold text-neutral-700">{{ t('admin.partyStock.receivedNow') }}</legend>
          <p class="text-xs text-neutral-500">{{ t('admin.partyStock.receivedNowHint') }}</p>
          <div class="grid gap-4 sm:grid-cols-2">
            <BaseInput
              v-model="received.quantity"
              type="number"
              min="0"
              step="any"
              :label="form.unit.trim() ? `${t('admin.partyStock.quantity')} (${form.unit.trim()})` : t('admin.partyStock.quantity')"
              :error="err('received_quantity')"
            />
            <BaseInput v-model="received.on" type="date" :label="t('admin.partyStock.stockDate')" :error="err('received_on')" :required="hasReceived" />
            <BaseSelect
              v-model="received.who"
              :options="[{ value: 'party', label: t('admin.partyStock.partyPerson') }, { value: 'other', label: t('admin.partyStock.otherPerson') }]"
              :label="t('admin.partyStock.from')"
            />
            <SearchableSelect v-if="received.who === 'party'" v-model="received.staff_id" :options="peopleOptions" :label="t('admin.partyStock.person')" :error="err('received_staff_id')" :required="hasReceived" />
            <BaseInput v-else v-model="received.from" :label="t('admin.partyStock.personName')" :error="err('received_from')" :required="hasReceived" />
            <BaseInput v-if="received.who === 'other'" v-model="received.phone" :label="t('admin.partyStock.phone')" :error="err('received_phone')" />
          </div>
        </fieldset>
        <BaseSelect v-if="editing" v-model="form.status" :options="statusOptions.slice(0, 2)" :label="t('admin.partyStock.status')" :hint="t('admin.partyStock.inactiveHint')" />
      </form>
      <template #footer>
        <div class="flex w-full flex-wrap justify-end gap-2">
          <BaseButton variant="outline" @click="itemOpen = false">{{ t('common.cancel') }}</BaseButton>
          <BaseButton type="submit" form="party-stock-item-form" :loading="saving" :disabled="!form.name.trim() || !form.unit.trim() || !receivedReady">{{ t('common.save') }}</BaseButton>
        </div>
      </template>
    </BaseModal>

    <BaseModal v-model="cardOpen" size="xl" :title="t('admin.partyStock.cardTitle', { name: cardItem?.name ?? '' })">
      <div v-if="cardLoading" class="flex justify-center py-8"><BaseSpinner /></div>
      <template v-else>
        <p v-if="cardItem" class="mb-3 text-sm text-neutral-600">
          {{ t('admin.partyStock.cardSummary', { in: qty(cardItem.in), out: qty(cardItem.out), left: qty(cardItem.balance), unit: cardItem.unit }) }}
        </p>
        <p v-if="cardRows.length === 0" class="py-6 text-center text-sm text-neutral-500">{{ t('admin.partyStock.noMoves') }}</p>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="border-b border-neutral-200 bg-neutral-50 text-xs font-semibold text-neutral-500 uppercase">
              <tr>
                <th class="px-3 py-2">{{ t('admin.partyStock.date') }}</th>
                <th class="px-3 py-2">{{ t('admin.partyStock.person') }}</th>
                <th class="px-3 py-2">{{ t('admin.partyStock.purpose') }}</th>
                <th class="px-3 py-2 text-right">{{ t('admin.partyStock.received') }}</th>
                <th class="px-3 py-2 text-right">{{ t('admin.partyStock.issued') }}</th>
                <th class="px-3 py-2 text-right">{{ t('admin.partyStock.inStock') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-neutral-100">
              <tr v-for="(r, i) in cardRows" :key="i">
                <td class="px-3 py-2 whitespace-nowrap">{{ dmy(r.moved_on) }}</td>
                <td class="px-3 py-2">{{ r.person }}</td>
                <td class="px-3 py-2 text-neutral-600">{{ r.purpose ?? '' }}<span v-if="r.note" class="block text-xs text-neutral-500">{{ r.note }}</span></td>
                <td class="px-3 py-2 text-right tabular-nums text-green-700">{{ r.in !== null ? qty(r.in) : '' }}</td>
                <td class="px-3 py-2 text-right tabular-nums text-amber-700">{{ r.out !== null ? qty(r.out) : '' }}</td>
                <td class="px-3 py-2 text-right font-semibold tabular-nums">{{ qty(r.balance) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
