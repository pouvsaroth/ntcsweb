<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { partyStockService, type StockItem, type StockMoveType, type StockPerson } from '@/services/partyStock'
import { ApiRequestError } from '@/types/api'

/**
 * Political Party > Gift stock: receive gifts (`in`, from someone) or give
 * them out (`out`, to someone) on a date, one line per item. The person is a
 * party person (HRM > Staff) or anyone else by name, phone and place. An issue
 * can't take more than is in stock (the server checks; shown here too).
 */
const props = defineProps<{ modelValue: boolean; type: StockMoveType; items: StockItem[]; people: StockPerson[] }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [] }>()

const { t } = useI18n()
const open = computed({ get: () => props.modelValue, set: (v) => emit('update:modelValue', v) })

interface Line {
  key: number
  item_id: string
  quantity: string
  note: string
}

let nextKey = 1
const form = reactive({ moved_on: '', who: 'party' as string, staff_id: '', person_name: '', person_phone: '', person_place: '', purpose: '', note: '' })
const lines = ref<Line[]>([])
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)
const saving = ref(false)

function today(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

watch(open, (isOpen) => {
  if (!isOpen) return
  Object.assign(form, { moved_on: today(), who: 'party', staff_id: '', person_name: '', person_phone: '', person_place: '', purpose: '', note: '' })
  lines.value = [{ key: nextKey++, item_id: '', quantity: '', note: '' }]
  errors.value = {}
  formError.value = null
})

const qty = (n: number) => n.toLocaleString(undefined, { maximumFractionDigits: 2 })
const activeItems = computed(() => props.items.filter((i) => i.status === 'active'))
const itemOptions = computed(() => [
  { value: '', label: t('admin.partyStock.pickItem') },
  ...activeItems.value.map((i) => ({ value: String(i.id), label: props.type === 'out' ? `${i.name} — ${qty(i.balance)} ${i.unit}` : `${i.name} (${i.unit})` })),
])
const peopleOptions = computed(() => props.people.map((p) => ({ value: String(p.id), label: [p.name, p.employee_code, p.position].filter(Boolean).join(' · ') })))
const itemById = (id: string) => props.items.find((i) => String(i.id) === id)

/** Issue: how much of each item is asked for over all lines, against what is in stock. */
function short(line: Line): string | null {
  if (props.type !== 'out' || !line.item_id) return null
  const item = itemById(line.item_id)
  if (!item) return null
  const asked = lines.value.filter((l) => l.item_id === line.item_id).reduce((sum, l) => sum + (Number(l.quantity) || 0), 0)
  if (asked <= item.balance + 0.001) return null
  // Nothing at all: say how to get some in, rather than "Only 0 … in stock".
  return item.balance <= 0 ? t('admin.partyStock.noneInStock') : t('admin.partyStock.onlyInStock', { n: qty(item.balance), unit: item.unit })
}

function addLine(): void {
  lines.value.push({ key: nextKey++, item_id: '', quantity: '', note: '' })
}
function removeLine(key: number): void {
  lines.value = lines.value.filter((l) => l.key !== key)
}

const canSave = computed(() =>
  !!form.moved_on &&
  (form.who === 'party' ? !!form.staff_id : form.person_name.trim() !== '') &&
  lines.value.some((l) => l.item_id && Number(l.quantity) > 0) &&
  !lines.value.some((l) => short(l)),
)

async function save(): Promise<void> {
  saving.value = true
  errors.value = {}
  formError.value = null
  const other = form.who === 'other'
  try {
    await partyStockService.saveMove({
      type: props.type,
      moved_on: form.moved_on,
      staff_id: other ? null : Number(form.staff_id),
      person_name: other ? form.person_name.trim() : null,
      person_phone: other ? form.person_phone.trim() || null : null,
      person_place: form.person_place.trim() || null,
      purpose: form.purpose.trim() || null,
      note: form.note.trim() || null,
      lines: lines.value
        .filter((l) => l.item_id && Number(l.quantity) > 0)
        .map((l) => ({ party_stock_item_id: Number(l.item_id), quantity: Number(l.quantity), note: l.note.trim() || null })),
    })
    open.value = false
    emit('saved')
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) {
      errors.value = e.errors
      formError.value = e.errors.lines?.[0] ?? null
    } else formError.value = e instanceof ApiRequestError ? e.message : t('admin.partyStock.saveFailed')
  } finally {
    saving.value = false
  }
}

const err = (k: string) => errors.value[k]?.[0]
</script>

<template>
  <BaseModal v-model="open" size="xl" :title="t(type === 'in' ? 'admin.partyStock.receiveTitle' : 'admin.partyStock.issueTitle')">
    <form id="party-stock-move-form" class="space-y-4" novalidate @submit.prevent="save">
      <BaseAlert v-if="formError" variant="danger">{{ formError }}</BaseAlert>

      <div class="grid gap-4 sm:grid-cols-3">
        <BaseInput v-model="form.moved_on" type="date" :label="t('admin.partyStock.date')" :error="err('moved_on')" required />
        <BaseSelect
          v-model="form.who"
          :options="[{ value: 'party', label: t('admin.partyStock.partyPerson') }, { value: 'other', label: t('admin.partyStock.otherPerson') }]"
          :label="t(type === 'in' ? 'admin.partyStock.from' : 'admin.partyStock.to')"
        />
        <SearchableSelect v-if="form.who === 'party'" v-model="form.staff_id" :options="peopleOptions" :label="t('admin.partyStock.person')" :error="err('staff_id')" required />
        <BaseInput v-else v-model="form.person_name" :label="t('admin.partyStock.personName')" :error="err('person_name')" required />
      </div>
      <div class="grid gap-4 sm:grid-cols-3">
        <BaseInput v-if="form.who === 'other'" v-model="form.person_phone" :label="t('admin.partyStock.phone')" :error="err('person_phone')" />
        <BaseInput v-model="form.person_place" :label="t('admin.partyStock.place')" :placeholder="t('admin.partyStock.placeHint')" :error="err('person_place')" />
        <BaseInput v-model="form.purpose" :label="t('admin.partyStock.purpose')" :placeholder="t(type === 'in' ? 'admin.partyStock.purposeInHint' : 'admin.partyStock.purposeOutHint')" :error="err('purpose')" />
      </div>

      <div>
        <p class="mb-2 text-sm font-medium text-neutral-700">{{ t('admin.partyStock.items') }}</p>
        <div class="space-y-2">
          <div v-for="(line, i) in lines" :key="line.key" class="grid grid-cols-[minmax(0,2fr)_8rem_minmax(0,1.5fr)_2rem] items-start gap-2">
            <BaseSelect v-model="line.item_id" :options="itemOptions" :error="err(`lines.${i}.party_stock_item_id`)" />
            <div>
              <BaseInput v-model="line.quantity" type="number" :placeholder="t('admin.partyStock.quantity')" :error="err(`lines.${i}.quantity`) ?? short(line) ?? undefined" />
              <p v-if="itemById(line.item_id)" class="mt-0.5 text-xs text-neutral-500">{{ itemById(line.item_id)?.unit }}</p>
            </div>
            <BaseInput v-model="line.note" :placeholder="t('admin.partyStock.lineNote')" />
            <button v-if="lines.length > 1" type="button" class="mt-2 text-lg leading-none text-red-600" :title="t('admin.partyStock.removeLine')" @click="removeLine(line.key)">×</button>
          </div>
        </div>
        <button type="button" class="mt-2 text-sm font-medium text-secondary-700 hover:underline" @click="addLine">+ {{ t('admin.partyStock.addLine') }}</button>
        <p v-if="activeItems.length === 0" class="mt-2 text-sm text-amber-700">{{ t('admin.partyStock.noItemsYet') }}</p>
      </div>

      <BaseInput v-model="form.note" :label="t('admin.partyStock.note')" :error="err('note')" />
    </form>
    <template #footer>
      <div class="flex w-full flex-wrap justify-end gap-2">
        <BaseButton variant="outline" @click="open = false">{{ t('common.cancel') }}</BaseButton>
        <BaseButton type="submit" form="party-stock-move-form" :loading="saving" :disabled="!canSave">{{ t('common.save') }}</BaseButton>
      </div>
    </template>
  </BaseModal>
</template>
