<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import PartyUnitFormModal from '@/components/admin/PartyUnitFormModal.vue'
import PartyUnitMembersModal from '@/components/admin/PartyUnitMembersModal.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import { buildPartyTree, partyStructureService, type PartyUnit, type PartyUnitNode } from '@/services/partyStructure'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'

/**
 * Political Party > Party Structure > Structure: every box of the chart as
 * an indented list, in chart order (boxes beside a box first, then the
 * ones below it). Add a box under any box, edit, or delete one with nothing
 * under it. An empty structure can start from the party's chart (Annex 4).
 */
const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()

const canCreate = computed(() => auth.can('party-structure.create'))
const canUpdate = computed(() => auth.can('party-structure.update'))
const canDelete = computed(() => auth.can('party-structure.delete'))

const units = ref<PartyUnit[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const busy = ref(false)

interface Row {
  node: PartyUnitNode
  depth: number
}

const rows = computed<Row[]>(() => {
  const out: Row[] = []
  const walk = (nodes: PartyUnitNode[], depth: number) => {
    for (const node of nodes) {
      out.push({ node, depth })
      walk([...node.side, ...node.below], depth + 1)
    }
  }
  walk(buildPartyTree(units.value), 0)
  return out
})

const hasChildren = (id: number) => units.value.some((u) => u.parent_id === id)

async function load() {
  loading.value = true
  error.value = null
  try {
    units.value = await partyStructureService.list()
  } catch {
    error.value = t('admin.partyStructure.loadFailed')
  } finally {
    loading.value = false
  }
}

const formOpen = ref(false)
const editing = ref<PartyUnit | null>(null)
const newParentId = ref<number | null>(null)

function openAdd(parentId: number | null) {
  editing.value = null
  newParentId.value = parentId
  formOpen.value = true
}

function openEdit(unit: PartyUnit) {
  editing.value = unit
  newParentId.value = null
  formOpen.value = true
}

const membersOpen = ref(false)
const membersOf = ref<PartyUnit | null>(null)

function openMembers(unit: PartyUnit) {
  membersOf.value = unit
  membersOpen.value = true
}

async function remove(unit: PartyUnit) {
  if (!(await confirmDialog.confirm({ message: t('admin.partyStructure.deleteConfirm', { name: unit.name_km }), danger: true }))) return
  error.value = null
  try {
    await partyStructureService.remove(unit.id)
    await load()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyStructure.deleteFailed')
  }
}

async function loadSample() {
  busy.value = true
  error.value = null
  try {
    units.value = await partyStructureService.sample()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyStructure.saveFailed')
  } finally {
    busy.value = false
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-neutral-500">{{ t('admin.partyStructure.boxesHint') }}</p>
      <BaseButton v-if="canCreate" @click="openAdd(null)">{{ t('admin.partyStructure.add') }}</BaseButton>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>

    <div v-if="loading" class="flex justify-center py-12"><BaseSpinner /></div>

    <div v-else-if="rows.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 bg-white p-8 text-center">
      <p class="text-sm text-neutral-600">{{ t('admin.partyStructure.empty') }}</p>
      <BaseButton v-if="canCreate" class="mt-4" :loading="busy" @click="loadSample">{{ t('admin.partyStructure.loadSample') }}</BaseButton>
    </div>

    <ul v-else class="divide-y divide-neutral-100 rounded-[--radius-card] border border-neutral-200 bg-white shadow-[--shadow-card]">
      <li
        v-for="{ node, depth } in rows"
        :key="node.unit.id"
        class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2.5 pr-3"
        :style="{ paddingLeft: `${Math.min(depth, 8) * 1.25 + 0.75}rem` }"
      >
        <div class="min-w-0 flex-1">
          <p class="text-sm font-medium text-neutral-900">{{ node.unit.name_km }}</p>
          <p v-if="node.unit.name_en" class="text-xs text-neutral-500">{{ node.unit.name_en }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
          <BaseBadge variant="neutral">{{ t(`admin.partyStructure.kinds.${node.unit.kind}`) }}</BaseBadge>
          <BaseBadge v-if="node.unit.placement === 'side'" variant="primary">{{ t('admin.partyStructure.placements.side') }}</BaseBadge>
          <BaseBadge v-if="node.unit.per_branch" variant="warning">{{ t('admin.partyStructure.perBranch') }}</BaseBadge>
        </div>
        <div class="flex items-center gap-3">
          <button type="button" class="text-sm font-medium text-neutral-700 hover:text-primary-700" @click="openMembers(node.unit)">
            {{ t('admin.partyStructure.membersButton') }}
            <span class="text-neutral-400">({{ node.unit.in_branch ? t('admin.partyStructure.branchCount', node.unit.branch_count) : node.unit.member_count }})</span>
          </button>
          <button v-if="canCreate" type="button" class="text-sm font-medium text-primary-700 hover:text-primary-800" @click="openAdd(node.unit.id)">
            {{ t('admin.partyStructure.addUnder') }}
          </button>
          <EditIconButton v-if="canUpdate" @click="openEdit(node.unit)" />
          <button
            v-if="canDelete && !hasChildren(node.unit.id) && node.unit.member_count === 0"
            type="button"
            class="text-sm font-medium text-danger-600 hover:text-red-700"
            @click="remove(node.unit)"
          >
            {{ t('admin.partyStructure.delete') }}
          </button>
        </div>
      </li>
    </ul>

    <PartyUnitMembersModal v-model="membersOpen" :unit="membersOf" @changed="load" />
    <PartyUnitFormModal v-model="formOpen" :unit="editing" :parent-id="newParentId" :units="units" @saved="units = $event" />
  </div>
</template>
