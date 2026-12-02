<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import {
  PARTY_UNIT_KINDS,
  buildPartyTree,
  partyStructureService,
  partyUnitName,
  type PartyUnit,
  type PartyUnitKind,
  type PartyUnitNode,
  type PartyUnitPlacement,
} from '@/services/partyStructure'
import { ApiRequestError } from '@/types/api'

/**
 * Political Party > Party Structure: add or edit one box. "Under" picks the
 * box it hangs from (never itself or a box under it); "Drawn" puts it below
 * that box or beside it. Per branch repeats the box, and everything under
 * it, for every party branch.
 */
const props = defineProps<{ modelValue: boolean; unit?: PartyUnit | null; parentId?: number | null; units: PartyUnit[] }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [units: PartyUnit[]] }>()

const { t, locale } = useI18n()

const form = reactive({
  parent_id: '',
  name_km: '',
  name_en: '',
  kind: 'body' as PartyUnitKind,
  placement: 'below' as PartyUnitPlacement,
  per_branch: false,
  sort_order: '0',
  remark: '',
})
const errors = ref<Record<string, string[]>>({})
const saveError = ref<string | null>(null)
const saving = ref(false)

/** The box being edited and every box under it — none of them can be its parent. */
const excluded = computed(() => {
  const out = new Set<number>()
  if (!props.unit) return out
  const stack = [props.unit.id]
  while (stack.length) {
    const id = stack.pop()!
    out.add(id)
    props.units.filter((u) => u.parent_id === id).forEach((u) => stack.push(u.id))
  }
  return out
})

const parentOptions = computed(() => {
  const options = [{ value: '', label: t('admin.partyStructure.topOfChart') }]
  const walk = (nodes: PartyUnitNode[], depth: number) => {
    for (const node of nodes) {
      if (excluded.value.has(node.unit.id)) continue
      options.push({ value: String(node.unit.id), label: `${'— '.repeat(depth)}${partyUnitName(node.unit, locale.value)}` })
      walk([...node.side, ...node.below], depth + 1)
    }
  }
  walk(buildPartyTree(props.units), 0)
  return options
})

const kindOptions = computed(() => PARTY_UNIT_KINDS.map((value) => ({ value, label: t(`admin.partyStructure.kinds.${value}`) })))
const placementOptions = computed(() => [
  { value: 'below', label: t('admin.partyStructure.placements.below') },
  { value: 'side', label: t('admin.partyStructure.placements.side') },
])

/** Inside a per-branch box already: this one repeats anyway. */
const parentInBranch = computed(() => props.units.find((u) => String(u.id) === form.parent_id)?.in_branch ?? false)

/** Next free order under a parent, so a new box goes last. */
function nextOrder(parentId: string): number {
  const siblings = props.units.filter((u) => String(u.parent_id ?? '') === parentId)
  return siblings.reduce((max, u) => Math.max(max, u.sort_order), 0) + 1
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    const u = props.unit
    const parent = u ? String(u.parent_id ?? '') : props.parentId ? String(props.parentId) : ''
    Object.assign(form, {
      parent_id: parent,
      name_km: u?.name_km ?? '',
      name_en: u?.name_en ?? '',
      kind: u?.kind ?? 'body',
      placement: u?.placement ?? 'below',
      per_branch: u?.per_branch ?? false,
      sort_order: String(u?.sort_order ?? nextOrder(parent)),
      remark: u?.remark ?? '',
    })
    errors.value = {}
    saveError.value = null
  },
  { immediate: true },
)

async function save() {
  saving.value = true
  errors.value = {}
  saveError.value = null
  const input = {
    parent_id: form.parent_id ? Number(form.parent_id) : null,
    name_km: form.name_km.trim(),
    name_en: form.name_en.trim() || null,
    kind: form.kind,
    placement: form.parent_id ? form.placement : ('below' as const),
    per_branch: form.per_branch,
    sort_order: Math.max(0, Number(form.sort_order) || 0),
    remark: form.remark.trim() || null,
  }
  try {
    const result = props.unit ? await partyStructureService.update(props.unit.id, input) : await partyStructureService.create(input)
    emit('saved', result.units)
    emit('update:modelValue', false)
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else saveError.value = e instanceof ApiRequestError ? e.message : t('admin.partyStructure.saveFailed')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" :title="unit ? t('admin.partyStructure.edit') : t('admin.partyStructure.add')" @update:model-value="emit('update:modelValue', $event)">
    <form class="space-y-4" @submit.prevent="save">
      <BaseAlert v-if="saveError" variant="danger">{{ saveError }}</BaseAlert>
      <BaseInput v-model="form.name_km" required :label="t('admin.partyStructure.nameKm')" :error="errors.name_km?.[0]" />
      <BaseInput v-model="form.name_en" :label="t('admin.partyStructure.nameEn')" :error="errors.name_en?.[0]" />
      <div class="grid gap-4 sm:grid-cols-2">
        <BaseSelect v-model="form.kind" :options="kindOptions" required :label="t('admin.partyStructure.kind')" :error="errors.kind?.[0]" />
        <BaseInput v-model="form.sort_order" type="number" min="0" :label="t('admin.partyStructure.order')" :error="errors.sort_order?.[0]" />
      </div>
      <div class="grid gap-4 sm:grid-cols-2">
        <BaseSelect v-model="form.parent_id" :options="parentOptions" :label="t('admin.partyStructure.under')" :error="errors.parent_id?.[0]" />
        <BaseSelect
          v-if="form.parent_id"
          v-model="form.placement"
          :options="placementOptions"
          :label="t('admin.partyStructure.placement')"
          :error="errors.placement?.[0]"
        />
      </div>
      <label class="flex items-start gap-2 text-sm text-neutral-700">
        <input v-model="form.per_branch" type="checkbox" class="mt-0.5 rounded border-neutral-300" :disabled="parentInBranch" />
        <span>
          {{ t('admin.partyStructure.perBranch') }}
          <span class="block text-xs text-neutral-500">{{ parentInBranch ? t('admin.partyStructure.perBranchInherited') : t('admin.partyStructure.perBranchHint') }}</span>
        </span>
      </label>
      <BaseInput v-model="form.remark" :label="t('admin.partyStructure.remark')" :error="errors.remark?.[0]" />
    </form>
    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
      <BaseButton :loading="saving" :disabled="!form.name_km.trim()" @click="save">{{ t('admin.partyStructure.save') }}</BaseButton>
    </template>
  </BaseModal>
</template>
