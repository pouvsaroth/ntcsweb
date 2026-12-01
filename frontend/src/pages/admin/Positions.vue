<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import PositionFormModal from '@/components/admin/PositionFormModal.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BasePagination from '@/components/ui/BasePagination.vue'
import DataTable from '@/components/ui/DataTable.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import { usePaginatedResource } from '@/composables/usePaginatedResource'
import { positionsService, type Position } from '@/services/positions'
import { useConfirmDialogStore } from '@/stores/confirmDialog'

const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()

const { items, meta, loading, error, setPage, setSearch, fetch } = usePaginatedResource<Position>((query) =>
  positionsService.list(query),
)

const columns = computed(() => [
  { key: 'name', label: t('admin.positions.columnName') },
  { key: 'role', label: t('admin.positions.columnRole') },
  { key: 'staff_count', label: t('admin.positions.columnStaffCount') },
  { key: 'status', label: t('admin.positions.columnStatus') },
  { key: 'actions', label: t('admin.positions.columnActions'), align: 'text-right' },
])

const modalOpen = ref(false)
const editingPosition = ref<Position | null>(null)

function openCreate() {
  editingPosition.value = null
  modalOpen.value = true
}

function openEdit(position: Position) {
  editingPosition.value = position
  modalOpen.value = true
}

async function remove(position: Position) {
  if (!(await confirmDialog.confirm({ message: t('admin.positions.deleteConfirm'), danger: true }))) return
  await positionsService.remove(position.id)
  await fetch()
}

onMounted(() => fetch())
</script>

<template>
  <div>
    <div class="mb-6 flex items-center justify-between">
      <input
        type="search"
        :placeholder="t('common.searchPlaceholder')"
        class="block w-full max-w-sm rounded-lg border border-neutral-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
        @input="setSearch(($event.target as HTMLInputElement).value)"
      />
      <BaseButton v-if="auth.can('positions.create')" @click="openCreate">{{ t('admin.positions.addPosition') }}</BaseButton>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>

    <DataTable
      :columns="columns"
      :rows="items"
      row-key="id"
      :loading="loading"
      :empty-message="t('admin.positions.emptyMessage')"
    >
      <template #cell-name="{ row }">
        {{ row.name }}
        <BaseBadge v-if="row.party_role" variant="neutral" class="ml-2">{{ t(row.party_role === 'candidate' ? 'admin.positions.forCandidate' : 'admin.positions.forAgent') }}</BaseBadge>
      </template>
      <template #cell-role="{ row }">{{ row.role?.name ?? '—' }}</template>
      <template #cell-staff_count="{ row }">{{ row.staff_count ?? 0 }}</template>
      <template #cell-status="{ row }">
        <BaseBadge :variant="row.status === 'active' ? 'success' : 'neutral'">
          {{ row.status === 'active' ? t('admin.positions.statusActive') : t('admin.positions.statusInactive') }}
        </BaseBadge>
      </template>
      <template #cell-actions="{ row }">
        <div class="flex justify-end gap-2">
          <EditIconButton v-if="auth.can('positions.update')" @click="openEdit(row)" />
          <button v-if="auth.can('positions.delete')" type="button" class="text-sm font-medium text-danger-600 hover:text-red-700" @click="remove(row)">
            {{ t('admin.positions.delete') }}
          </button>
        </div>
      </template>
    </DataTable>

    <BasePagination v-if="meta" :meta="meta" sticky class="mt-4" @update:page="setPage" />

    <PositionFormModal v-model="modalOpen" :position="editingPosition" @saved="fetch" />
  </div>
</template>
