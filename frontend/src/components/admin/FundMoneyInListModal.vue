<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import FundProviderFormModal from '@/components/admin/FundProviderFormModal.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { accountsService, type Account } from '@/services/accounting'
import { fundProvidersService, type FundProvider } from '@/services/fundProviders'
import { fundUnpaidDutyService } from '@/services/fundReports'
import { fundsService, providedByIds, type Fund, type FundStaffOption } from '@/services/funds'
import { useAuthStore } from '@/stores/auth'
import { ApiRequestError } from '@/types/api'
import { formatMoney } from '@/utils/currency'
import { thisMonth } from '@/utils/date'

/**
 * Fund > Money in, as a list: the date, For month and account once for all,
 * then one row per giver (staff or provider), amount and remark. "Load duty
 * providers" adds this fund's duty providers who still owe for that month,
 * with what they owe; "+ Add row" adds anyone else. The Paid box in front
 * of each row says what is saved: ticked = its amount, not ticked = 0, filled
 * in later by editing the row (a 0 is not posted to the ledger until then).
 * Duty rows start not ticked, rows added by hand ticked. Blank rows are left out.
 * Saved together (all or nothing) through the Copy endpoint.
 */
const props = defineProps<{ modelValue: boolean; fund: Fund | null }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [] }>()

const { t } = useI18n()
const auth = useAuthStore()
const canAddProvider = computed(() => auth.can('funds.create'))

interface Row {
  key: number
  /** 'staff:12' | 'provider:3' | '' — see providedByIds(). */
  provided_by: string
  amount: string
  remark: string
  /** "Paid" box: ticked = saved with its amount; not ticked = saved as 0 (filled in later). */
  paid: boolean
  /**
   * Filled from the duty list: who it is, the duty, what is given and owed.
   * `paid`: given equals the duty — shown, not editable, never saved. Any
   * other amount given (none, part, or a 0 still to fill in) stays editable.
   */
  duty?: { name: string; due: number; given: number; owes: number; paid: boolean; waiting: boolean }
}

function today(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

const accounts = ref<Account[]>([])
const accountOptions = computed(() => accounts.value.map((a) => ({ value: String(a.id), label: `${a.code} — ${a.name}` })))

// One list of givers for every row (same as FundProviderPicker, loaded once).
const staff = ref<FundStaffOption[]>([])
const providers = ref<FundProvider[]>([])
const giverOptions = computed(() => [
  ...staff.value.filter((s) => !s.provider_id).map((s) => ({
    value: `staff:${s.id}`,
    label: `${t('admin.funds.staffTag')}: ${s.name}${s.employee_code ? ` · ${s.employee_code}` : ''}`,
  })),
  ...providers.value.map((p) => ({ value: `provider:${p.id}`, label: p.phone ? `${p.name} · ${p.phone}` : p.name })),
])

const all = reactive({ transacted_on: '', for_month: '', cash_account_id: '' })
const rows = ref<Row[]>([])
let nextKey = 0
const errors = ref<Record<string, string[]>>({})
const saveError = ref<string | null>(null)
const saving = ref(false)
const loadingDuty = ref(false)
const dutyNotice = ref<string | null>(null)
const addProviderOpen = ref(false)
/** The row "+ New provider" fills in (null = a new row). */
const addProviderFor = ref<number | null>(null)

const money = (value: number) => formatMoney(value, props.fund?.currency ?? 'USD')
// Every row with a giver or an amount (never a duty already paid in full).
const toSave = computed(() => rows.value.filter((row) => !row.duty?.paid && (row.provided_by || Number(row.amount || 0) > 0)))
/** What a row saves: its amount when Paid is ticked, else 0 (filled in later). */
const savedAmount = (row: Row) => (row.paid ? Number(row.amount || 0) : 0)
const total = computed(() => toSave.value.reduce((sum, row) => sum + savedAmount(row), 0))
const paidCount = computed(() => toSave.value.filter((row) => row.paid).length)
// The header box ticks / unticks every row that can change (not the ones already paid in full).
const editable = computed(() => rows.value.filter((row) => !row.duty?.paid))
const allPaid = computed(() => editable.value.length > 0 && editable.value.every((row) => row.paid))
const somePaid = computed(() => editable.value.some((row) => row.paid) && !allPaid.value)
function toggleAllPaid() {
  const value = !allPaid.value
  for (const row of editable.value) row.paid = value
}
const after = computed(() => (props.fund?.balance ?? 0) + total.value)
const canSave = computed(() => toSave.value.length > 0 && !!all.cash_account_id && !!all.transacted_on && !!all.for_month)

/** Server errors come back as entries.<index of the rows sent>. */
const sentKeys = ref<number[]>([])
function rowError(row: Row, field: string): string | undefined {
  const index = sentKeys.value.indexOf(row.key)
  return index < 0 ? undefined : errors.value[`entries.${index}.${field}`]?.[0]
}

function blankRow(): Row {
  // Added by hand: someone who gave, so Paid starts ticked.
  return { key: nextKey++, provided_by: '', amount: '', remark: '', paid: true }
}

watch(
  () => props.modelValue,
  async (open) => {
    if (!open) return
    errors.value = {}
    saveError.value = null
    dutyNotice.value = null
    sentKeys.value = []
    all.transacted_on = today()
    all.for_month = thisMonth()
    rows.value = [blankRow()]
    const [accountList, staffList, providerList] = await Promise.all([
      accounts.value.length ? Promise.resolve(accounts.value) : accountsService.listAll().then((list) => list.filter((a) => a.is_bank_or_cash && a.is_active)).catch(() => []),
      fundsService.staffOptions().catch(() => []),
      fundProvidersService.listAll().catch(() => []),
    ])
    accounts.value = accountList
    staff.value = staffList
    providers.value = providerList
    if (!all.cash_account_id && accounts.value.length === 1) all.cash_account_id = String(accounts.value[0]!.id)
  },
  { immediate: true },
)

function addRow() {
  rows.value.push(blankRow())
}

function removeRow(row: Row) {
  rows.value = rows.value.filter((r) => r.key !== row.key)
  if (rows.value.length === 0) rows.value.push(blankRow())
}

/**
 * This fund's duty providers for the For month: the ones still owing with
 * what they owe (editable), the ones who gave the duty amount as Paid
 * (disabled). Loading again (or another month) replaces the duty rows; rows
 * added by hand stay.
 */
async function loadDuty() {
  if (!props.fund || !all.for_month) return
  loadingDuty.value = true
  dutyNotice.value = null
  saveError.value = null
  try {
    const result = await fundUnpaidDutyService.get({
      fund_id: String(props.fund.id),
      from_month: all.for_month,
      to_month: all.for_month,
      include_future: '1',
      include_paid: '1',
    })
    // Earlier duty rows (maybe another month) go; blank rows give way to the list.
    const kept = rows.value.filter((row) => !row.duty && (row.provided_by || row.amount || row.remark))
    const listed = new Set(kept.map((row) => row.provided_by).filter(Boolean))
    const added: Row[] = result.rows
      .filter((r) => r.month === all.for_month && !listed.has(`provider:${r.provider_id}`))
      .map((r) => {
        const paid = r.status === 'paid'
        return {
          key: nextKey++,
          provided_by: `provider:${r.provider_id}`,
          amount: String(paid ? r.given : r.owes),
          remark: '',
          // Duty rows start not ticked: tick the ones who paid. A duty paid in full shows ticked (disabled).
          paid,
          duty: { name: r.phone ? `${r.name} · ${r.phone}` : r.name, due: r.due, given: r.given, owes: r.owes, paid, waiting: !!r.waiting },
        }
      })
    rows.value = [...kept, ...added]
    if (rows.value.length === 0) rows.value.push(blankRow())
    const paidCount = added.filter((row) => row.duty?.paid).length
    dutyNotice.value = added.length
      ? t('admin.funds.dutyLoaded', { n: added.length - paidCount, paid: paidCount, month: all.for_month })
      : t('admin.funds.dutyNone', { month: all.for_month })
  } catch (e) {
    saveError.value = e instanceof ApiRequestError ? e.message : t('admin.funds.dutyLoadFailed')
  } finally {
    loadingDuty.value = false
  }
}

// Another For month: the duty rows loaded belong to the old one, so load them again.
watch(
  () => all.for_month,
  (month, before) => {
    if (month && before && month !== before && rows.value.some((row) => row.duty)) void loadDuty()
  },
)

function openAddProvider(row: Row | null) {
  addProviderFor.value = row?.key ?? null
  addProviderOpen.value = true
}

function onProviderAdded(provider: FundProvider) {
  providers.value = [...providers.value, provider].sort((a, b) => a.name.localeCompare(b.name))
  const value = `provider:${provider.id}`
  const target = rows.value.find((r) => r.key === addProviderFor.value) ?? rows.value.find((r) => !r.provided_by && !r.duty)
  if (target) target.provided_by = value
  else rows.value.push({ ...blankRow(), provided_by: value })
}

async function save() {
  if (!props.fund || !canSave.value) return
  saving.value = true
  errors.value = {}
  saveError.value = null
  const sending = toSave.value
  sentKeys.value = sending.map((row) => row.key)
  try {
    await fundsService.copyEntries(
      props.fund.id,
      sending.map((row) => ({
        amount: savedAmount(row),
        transacted_on: all.transacted_on,
        for_month: all.for_month,
        cash_account_id: Number(all.cash_account_id),
        ...providedByIds(row.provided_by),
        party: null,
        remark: row.remark.trim() || null,
      })),
    )
    emit('saved')
    emit('update:modelValue', false)
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) {
      errors.value = e.errors
      saveError.value = Object.values(e.errors)[0]?.[0] ?? e.message
    } else {
      saveError.value = e instanceof ApiRequestError ? e.message : t('admin.funds.saveFailed')
    }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" size="xl" :title="t('admin.funds.moneyInto', { name: fund?.name ?? '—' })" @update:model-value="emit('update:modelValue', $event)">
    <form v-if="fund" class="space-y-4" @submit.prevent="save">
      <BaseAlert v-if="saveError" variant="danger">{{ saveError }}</BaseAlert>
      <p class="text-sm text-neutral-600">
        {{ fund.fund_no }} · {{ t('admin.funds.balance') }}: <span class="font-semibold text-neutral-900">{{ money(fund.balance) }}</span>
      </p>

      <div class="grid gap-3 sm:grid-cols-3">
        <BaseInput v-model="all.transacted_on" type="date" required :label="t('admin.funds.date')" />
        <BaseInput v-model="all.for_month" type="month" required :label="t('admin.funds.forMonth')" />
        <SearchableSelect
          v-model="all.cash_account_id"
          required
          :options="accountOptions"
          :label="t('admin.funds.receivedInto')"
          :placeholder="t('admin.funds.selectAccount')"
          :error="errors['entries.0.cash_account_id']?.[0]"
        />
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <BaseButton variant="outline" :loading="loadingDuty" :disabled="!all.for_month" @click="loadDuty">{{ t('admin.funds.loadDuty') }}</BaseButton>
        <BaseButton variant="outline" @click="addRow">{{ t('admin.funds.addRow') }}</BaseButton>
        <button v-if="canAddProvider" type="button" class="text-sm font-medium text-primary-600 hover:text-primary-700" @click="openAddProvider(null)">
          {{ t('admin.funds.newProvider') }}
        </button>
      </div>
      <p v-if="dutyNotice" class="text-sm text-neutral-600">{{ dutyNotice }}</p>

      <!-- One row per giver. A grid, not a scrolling table, so the search dropdown is never cut off. -->
      <div class="space-y-2">
        <div class="hidden grid-cols-[3.5rem_minmax(0,2fr)_9rem_minmax(0,1.5fr)_4.5rem] gap-2 px-1 text-xs font-medium uppercase tracking-wide text-neutral-500 sm:grid">
          <label class="flex items-center gap-1.5">
            <input
              type="checkbox"
              class="h-4 w-4 rounded border-neutral-300 text-primary-600 focus:ring-primary-500"
              :checked="allPaid"
              :indeterminate="somePaid"
              :disabled="editable.length === 0"
              :aria-label="t('admin.funds.paidAll')"
              @change="toggleAllPaid"
            />
            {{ t('admin.funds.dutyPaid') }}
          </label>
          <span>{{ t('admin.funds.providedBy') }}</span>
          <span class="text-right">{{ t('admin.funds.amount') }}</span>
          <span>{{ t('admin.funds.remark') }}</span>
          <span></span>
        </div>
        <div
          v-for="row in rows"
          :key="row.key"
          class="grid grid-cols-1 gap-2 rounded-lg border border-neutral-200 p-2 sm:grid-cols-[3.5rem_minmax(0,2fr)_9rem_minmax(0,1.5fr)_4.5rem] sm:items-start sm:border-0 sm:p-0"
        >
          <label class="flex items-center gap-2 text-sm text-neutral-700 sm:justify-center sm:pt-2.5">
            <input
              v-model="row.paid"
              type="checkbox"
              class="h-4 w-4 rounded border-neutral-300 text-primary-600 focus:ring-primary-500 disabled:cursor-not-allowed disabled:opacity-60"
              :disabled="row.duty?.paid"
              :aria-label="t('admin.funds.dutyPaid')"
            />
            <span class="sm:hidden">{{ t('admin.funds.dutyPaid') }}</span>
          </label>
          <div class="min-w-0">
            <div v-if="row.duty" class="rounded-md border border-neutral-200 bg-neutral-50 px-3 py-1.5" :class="row.duty.paid ? 'opacity-60' : ''">
              <p class="truncate text-sm font-medium text-neutral-900">
                {{ row.duty.name }}
                <span v-if="row.duty.paid" class="ml-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700">{{ t('admin.funds.dutyPaid') }}</span>
              </p>
              <p class="text-xs text-neutral-500">
                <template v-if="row.duty.paid">{{ t('admin.funds.dutyPaidLine', { due: money(row.duty.due), given: money(row.duty.given) }) }}</template>
                <template v-else-if="row.duty.given > 0">{{ t('admin.funds.dutyPartLine', { due: money(row.duty.due), given: money(row.duty.given), owes: money(row.duty.owes) }) }}</template>
                <template v-else>{{ t('admin.funds.dutyOwes', { due: money(row.duty.due), owes: money(row.duty.owes) }) }}</template>
              </p>
              <p v-if="row.duty.waiting && !row.duty.paid" class="text-xs text-amber-700">{{ t('admin.funds.dutyWaiting') }}</p>
            </div>
            <SearchableSelect
              v-else
              v-model="row.provided_by"
              :options="giverOptions"
              :placeholder="t('admin.funds.selectProvider')"
              :aria-label="t('admin.funds.providedBy')"
              :error="rowError(row, 'fund_provider_id') ?? rowError(row, 'staff_id')"
            />
          </div>
          <div>
            <input
              v-model="row.amount"
              type="number"
              min="0"
              step="any"
              :disabled="row.duty?.paid"
              :placeholder="t('admin.funds.amount')"
              class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-right text-sm tabular-nums focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200 disabled:cursor-not-allowed disabled:opacity-60"
              :class="!row.paid && !row.duty?.paid ? 'text-neutral-400 line-through' : ''"
              :title="!row.paid && !row.duty?.paid ? t('admin.funds.notTickedZero') : undefined"
              :aria-label="t('admin.funds.amount')"
            />
            <p v-if="rowError(row, 'amount')" class="mt-1 text-xs text-danger-600">{{ rowError(row, 'amount') }}</p>
          </div>
          <div>
            <input
              v-model="row.remark"
              type="text"
              :disabled="row.duty?.paid"
              :placeholder="t('admin.funds.remark')"
              class="w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200 disabled:cursor-not-allowed disabled:opacity-60"
              :aria-label="t('admin.funds.remark')"
            />
            <p v-if="rowError(row, 'remark')" class="mt-1 text-xs text-danger-600">{{ rowError(row, 'remark') }}</p>
          </div>
          <div class="text-right sm:pt-2">
            <button type="button" class="text-sm font-medium text-danger-600 hover:text-red-700" @click="removeRow(row)">{{ t('admin.funds.removeEntry') }}</button>
          </div>
        </div>
      </div>
      <p class="text-xs text-neutral-500">{{ t('admin.funds.emptyAmountSkipped') }}</p>

      <div class="space-y-1 rounded-lg bg-neutral-50 px-3 py-2 text-sm text-neutral-700">
        <p>{{ t('admin.funds.copyTotal', { n: paidCount }) }}: <span class="font-semibold text-neutral-900">{{ money(total) }}</span></p>
        <p>{{ t('admin.funds.balanceAfter') }}: <span class="font-semibold text-neutral-900">{{ money(after) }}</span></p>
      </div>
    </form>
    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
      <BaseButton :loading="saving" :disabled="!canSave" @click="save">{{ t('admin.funds.moneyInSave', { n: toSave.length }) }}</BaseButton>
    </template>
    <FundProviderFormModal v-model="addProviderOpen" @saved="onProviderAdded" />
  </BaseModal>
</template>
