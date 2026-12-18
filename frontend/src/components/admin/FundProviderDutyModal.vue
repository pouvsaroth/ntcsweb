<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import { fundProvidersService, type FundProvider, type FundProviderDuty } from '@/services/fundProviders'
import { fundsService, type Fund } from '@/services/funds'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'
import { formatMoney } from '@/utils/currency'
import { formatMonth, thisMonth } from '@/utils/date'

/**
 * Fund > Providers > Duty: the provider gives a set amount to a fund every
 * month from a month (until a month, or with no end). To change the amount,
 * give the old period an end month and add a new one from the next month.
 * Providers by month shows what they still owe.
 */
const props = defineProps<{ modelValue: boolean; provider: FundProvider | null }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [] }>()

const { t } = useI18n()
const confirmDialog = useConfirmDialogStore()

const duties = ref<FundProviderDuty[]>([])
const funds = ref<Fund[]>([])
const editing = ref<FundProviderDuty | null>(null)
const formOpen = ref(false)
const form = reactive({ fund_id: '', amount: '', from_month: '', to_month: '', note: '' })
const errors = ref<Record<string, string[]>>({})
const error = ref<string | null>(null)
const saving = ref(false)
const changed = ref(false)

const fundOptions = computed(() => {
  const options = funds.value.map((f) => ({ value: String(f.id), label: `${f.name} (${f.currency})` }))
  const own = editing.value?.fund
  if (own && !options.some((o) => o.value === String(own.id))) options.unshift({ value: String(own.id), label: `${own.name} (${own.currency})` })
  return options
})
const pickedCurrency = computed(() => {
  const id = Number(form.fund_id)
  return funds.value.find((f) => f.id === id)?.currency ?? editing.value?.fund?.currency ?? 'USD'
})

const currentMonth = thisMonth()
const isCurrent = (d: FundProviderDuty) => d.from_month <= currentMonth && (d.to_month === null || d.to_month >= currentMonth)
const period = (d: FundProviderDuty) => `${formatMonth(d.from_month)} – ${d.to_month ? formatMonth(d.to_month) : t('admin.fundProviders.noEnd')}`

watch(
  () => props.modelValue,
  async (open) => {
    if (!open) {
      if (changed.value) emit('saved')
      changed.value = false
      return
    }
    duties.value = [...(props.provider?.duties ?? [])]
    formOpen.value = false
    error.value = null
    if (funds.value.length === 0) {
      funds.value = await fundsService
        .list({ page: 1, per_page: 200, filter: { status: 'active' } })
        .then((r) => r.data)
        .catch(() => [])
    }
    if (duties.value.length === 0) openAdd()
  },
)

/** After the last period ends, the next one starts the month after it. */
function nextMonth(month: string): string {
  const [y, m] = month.split('-').map(Number)
  const d = new Date(y!, m!, 1)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}

function openAdd() {
  editing.value = null
  const last = duties.value[duties.value.length - 1]
  Object.assign(form, {
    fund_id: last?.fund ? String(last.fund.id) : funds.value.length === 1 ? String(funds.value[0]!.id) : '',
    amount: last ? String(last.amount) : '',
    from_month: last?.to_month ? nextMonth(last.to_month) : currentMonth,
    to_month: '',
    note: '',
  })
  errors.value = {}
  formOpen.value = true
}

function openEdit(d: FundProviderDuty) {
  editing.value = d
  Object.assign(form, { fund_id: d.fund ? String(d.fund.id) : '', amount: String(d.amount), from_month: d.from_month, to_month: d.to_month ?? '', note: d.note ?? '' })
  errors.value = {}
  formOpen.value = true
}

async function save() {
  if (!props.provider) return
  saving.value = true
  errors.value = {}
  error.value = null
  const input = {
    fund_id: Number(form.fund_id),
    amount: Number(form.amount),
    from_month: form.from_month,
    to_month: form.to_month || null,
    note: form.note || null,
  }
  try {
    if (editing.value) {
      const saved = await fundProvidersService.updateDuty(editing.value.id, input)
      duties.value = duties.value.map((d) => (d.id === saved.id ? saved : d))
    } else {
      duties.value = [...duties.value, await fundProvidersService.addDuty(props.provider.id, input)]
    }
    duties.value.sort((a, b) => a.from_month.localeCompare(b.from_month))
    changed.value = true
    formOpen.value = false
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else error.value = e instanceof ApiRequestError ? e.message : t('admin.fundProviders.dutySaveFailed')
  } finally {
    saving.value = false
  }
}

async function remove(d: FundProviderDuty) {
  if (!(await confirmDialog.confirm({ message: t('admin.fundProviders.dutyDeleteConfirm'), danger: true }))) return
  error.value = null
  try {
    await fundProvidersService.removeDuty(d.id)
    duties.value = duties.value.filter((x) => x.id !== d.id)
    changed.value = true
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.fundProviders.dutySaveFailed')
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" size="lg" :title="t('admin.fundProviders.dutyTitle', { name: provider?.name ?? '' })" @update:model-value="emit('update:modelValue', $event)">
    <p class="mb-4 text-sm text-neutral-500">{{ t('admin.fundProviders.dutyHint') }}</p>
    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>

    <ul v-if="duties.length" class="mb-4 divide-y divide-neutral-100 rounded-lg border border-neutral-200">
      <li v-for="d in duties" :key="d.id" class="flex items-start justify-between gap-3 px-3 py-2 text-sm">
        <div class="min-w-0">
          <p class="font-medium text-neutral-900">
            {{ t('admin.fundProviders.perMonth', { amount: formatMoney(d.amount, d.fund?.currency ?? 'USD') }) }}
            <span class="font-normal text-neutral-500"> · {{ d.fund?.name ?? '—' }}</span>
            <span v-if="isCurrent(d)" class="ml-1 rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">{{ t('admin.fundProviders.now') }}</span>
          </p>
          <p class="text-xs text-neutral-500">{{ period(d) }}<template v-if="d.note"> · {{ d.note }}</template></p>
        </div>
        <div class="flex shrink-0 items-center gap-2">
          <EditIconButton @click="openEdit(d)" />
          <button type="button" class="text-xs font-medium text-danger-600 hover:text-red-700" @click="remove(d)">{{ t('admin.fundProviders.delete') }}</button>
        </div>
      </li>
    </ul>

    <form v-if="formOpen" id="fund-duty-form" class="grid grid-cols-1 gap-x-4 gap-y-3 rounded-lg bg-neutral-50 p-3 sm:grid-cols-2" @submit.prevent="save">
      <p class="text-sm font-semibold text-neutral-800 sm:col-span-2">{{ editing ? t('admin.fundProviders.editDuty') : t('admin.fundProviders.addDuty') }}</p>
      <BaseSelect
        v-model="form.fund_id"
        class="sm:col-span-2"
        :options="fundOptions"
        :label="t('admin.fundProviders.fund')"
        :placeholder="t('admin.fundProviders.pickFund')"
        :error="errors.fund_id?.[0]"
        required
      />
      <BaseInput v-model="form.amount" type="number" :label="t('admin.fundProviders.amountPerMonth', { currency: pickedCurrency })" :error="errors.amount?.[0]" required />
      <BaseInput v-model="form.note" :label="t('admin.fundProviders.notes')" :error="errors.note?.[0]" />
      <BaseInput v-model="form.from_month" type="month" :label="t('admin.fundProviders.fromMonth')" :error="errors.from_month?.[0]" required />
      <BaseInput v-model="form.to_month" type="month" :label="t('admin.fundProviders.toMonth')" :error="errors.to_month?.[0]" :hint="t('admin.fundProviders.toMonthHint')" />
      <div class="flex justify-end gap-2 sm:col-span-2">
        <BaseButton variant="outline" size="sm" @click="formOpen = false">{{ t('common.cancel') }}</BaseButton>
        <BaseButton type="submit" size="sm" :loading="saving" :disabled="!form.fund_id || !form.amount || !form.from_month">{{ t('common.save') }}</BaseButton>
      </div>
    </form>
    <BaseButton v-else variant="outline" size="sm" @click="openAdd">{{ t('admin.fundProviders.addDuty') }}</BaseButton>

    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
    </template>
  </BaseModal>
</template>
