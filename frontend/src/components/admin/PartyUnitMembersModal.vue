<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import DateInput from '@/components/ui/DateInput.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import {
  PARTY_MEMBER_ROLES,
  partyStructureService,
  type PartyMemberRole,
  type PartyUnit,
  type PartyUnitMember,
} from '@/services/partyStructure'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/**
 * Political Party > Party Structure: the HRM staff in one box. A box that
 * repeats per branch shows one branch's members at a time (pick the branch
 * first). Ended members are history: hidden unless "Show past members".
 * Emits `changed` after every save / delete so the list and chart refresh.
 */
const props = defineProps<{ modelValue: boolean; unit: PartyUnit | null }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; changed: [] }>()

const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()

const canCreate = computed(() => auth.can('party-structure.create'))
const canUpdate = computed(() => auth.can('party-structure.update'))
const canDelete = computed(() => auth.can('party-structure.delete'))

const branchId = ref('')
const branches = ref<{ id: number; code: string | null; name: string; level: string }[]>([])
const staff = ref<{ id: number; name: string; employee_code: string | null }[]>([])
const members = ref<PartyUnitMember[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const showPast = ref(false)

const branchOptions = computed(() =>
  branches.value.map((b) => ({ value: String(b.id), label: b.name, hint: [b.code, t(`admin.partyBranches.levelBranch.${b.level}`)].filter(Boolean).join(' · ') })),
)
const staffOptions = computed(() => staff.value.map((s) => ({ value: String(s.id), label: s.name, hint: s.employee_code ?? undefined })))
const roleOptions = computed(() => PARTY_MEMBER_ROLES.map((value) => ({ value, label: t(`admin.partyStructure.roles.${value}`) })))

const needsBranch = computed(() => props.unit?.in_branch ?? false)
const ready = computed(() => !needsBranch.value || branchId.value !== '')
const shown = computed(() => members.value.filter((m) => showPast.value || m.current))
const pastCount = computed(() => members.value.filter((m) => !m.current).length)

async function loadMembers() {
  if (!props.unit || !ready.value) {
    members.value = []
    return
  }
  loading.value = true
  error.value = null
  try {
    members.value = await partyStructureService.members(props.unit.id, branchId.value ? Number(branchId.value) : null)
  } catch {
    error.value = t('admin.partyStructure.loadFailed')
  } finally {
    loading.value = false
  }
}

watch(
  () => props.modelValue,
  async (open) => {
    if (!open) return
    closeForm()
    showPast.value = false
    members.value = []
    error.value = null
    // The picker lists load once; the branch picked stays for the next box.
    if (!staff.value.length && (canCreate.value || canUpdate.value)) staff.value = await partyStructureService.staffOptions().catch(() => [])
    if (needsBranch.value && !branches.value.length) branches.value = await partyStructureService.branchOptions().catch(() => [])
    await loadMembers()
  },
)
watch(branchId, () => {
  closeForm()
  void loadMembers()
})

// --- Add / edit ---------------------------------------------------------------

const formOpen = ref(false)
const editing = ref<PartyUnitMember | null>(null)
const form = reactive({ staff_id: '', role: 'member' as PartyMemberRole, title: '', started_on: '', ended_on: '', remark: '' })
const errors = ref<Record<string, string[]>>({})
const saving = ref(false)

function openForm(member: PartyUnitMember | null) {
  editing.value = member
  Object.assign(form, {
    staff_id: member?.staff ? String(member.staff.id) : '',
    role: member?.role ?? 'member',
    title: member?.title ?? '',
    started_on: member?.started_on ?? '',
    ended_on: member?.ended_on ?? '',
    remark: member?.remark ?? '',
  })
  errors.value = {}
  formOpen.value = true
}

function closeForm() {
  formOpen.value = false
  editing.value = null
}

async function save() {
  if (!props.unit) return
  saving.value = true
  errors.value = {}
  error.value = null
  const input = {
    party_unit_id: props.unit.id,
    party_branch_id: branchId.value && needsBranch.value ? Number(branchId.value) : null,
    staff_id: Number(form.staff_id),
    role: form.role,
    title: form.title.trim() || null,
    started_on: form.started_on || null,
    ended_on: form.ended_on || null,
    remark: form.remark.trim() || null,
  }
  try {
    if (editing.value) await partyStructureService.updateMember(editing.value.id, input)
    else await partyStructureService.addMember(input)
    closeForm()
    await loadMembers()
    emit('changed')
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else error.value = e instanceof ApiRequestError ? e.message : t('admin.partyStructure.saveFailed')
  } finally {
    saving.value = false
  }
}

async function remove(member: PartyUnitMember) {
  if (!(await confirmDialog.confirm({ message: t('admin.partyStructure.removeMemberConfirm', { name: member.staff?.name ?? '' }), danger: true }))) return
  error.value = null
  try {
    await partyStructureService.removeMember(member.id)
    await loadMembers()
    emit('changed')
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.partyStructure.deleteFailed')
  }
}

function period(m: PartyUnitMember): string {
  if (!m.started_on && !m.ended_on) return ''
  return `${m.started_on ? formatDate(m.started_on) : '…'} – ${m.ended_on ? formatDate(m.ended_on) : t('admin.partyStructure.now')}`
}

const roleVariant: Record<PartyMemberRole, 'primary' | 'warning' | 'neutral'> = { head: 'primary', deputy: 'warning', member: 'neutral' }
</script>

<template>
  <BaseModal
    :model-value="modelValue"
    :title="t('admin.partyStructure.membersOf', { name: unit?.name_km ?? '' })"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <div class="space-y-4">
      <BaseAlert v-if="error" variant="danger">{{ error }}</BaseAlert>

      <div v-if="needsBranch">
        <SearchableSelect v-model="branchId" :options="branchOptions" required :label="t('admin.partyStructure.branch')" :placeholder="t('admin.partyStructure.pickBranch')" />
        <p class="mt-1 text-xs text-neutral-500">{{ t('admin.partyStructure.branchHint') }}</p>
      </div>

      <template v-if="ready">
        <div v-if="loading" class="flex justify-center py-6"><BaseSpinner /></div>

        <p v-else-if="shown.length === 0 && !formOpen" class="rounded-lg border border-dashed border-neutral-300 p-4 text-center text-sm text-neutral-500">
          {{ t('admin.partyStructure.noMembers') }}
        </p>

        <ul v-else-if="!formOpen" class="divide-y divide-neutral-100 rounded-lg border border-neutral-200">
          <li v-for="m in shown" :key="m.id" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2" :class="m.current ? '' : 'bg-neutral-50'">
            <div class="min-w-0 flex-1">
              <p class="text-sm font-medium" :class="m.current ? 'text-neutral-900' : 'text-neutral-500'">
                {{ m.staff?.name ?? '—' }}
                <span v-if="m.staff?.employee_code" class="text-xs font-normal text-neutral-400">· {{ m.staff.employee_code }}</span>
              </p>
              <p class="text-xs text-neutral-500">
                <template v-if="m.title">{{ m.title }}</template>
                <template v-if="m.title && (m.staff?.phone || period(m))"> · </template>
                <template v-if="m.staff?.phone">{{ m.staff.phone }}</template>
                <template v-if="m.staff?.phone && period(m)"> · </template>
                {{ period(m) }}
              </p>
            </div>
            <BaseBadge :variant="m.current ? roleVariant[m.role] : 'neutral'">{{ t(`admin.partyStructure.roles.${m.role}`) }}</BaseBadge>
            <BaseBadge v-if="!m.current" variant="neutral">{{ t('admin.partyStructure.past') }}</BaseBadge>
            <EditIconButton v-if="canUpdate" @click="openForm(m)" />
            <button v-if="canDelete" type="button" class="text-sm font-medium text-danger-600 hover:text-red-700" @click="remove(m)">
              {{ t('admin.partyStructure.remove') }}
            </button>
          </li>
        </ul>

        <div v-if="!formOpen" class="flex flex-wrap items-center justify-between gap-3">
          <label v-if="pastCount > 0" class="inline-flex items-center gap-2 text-sm text-neutral-600">
            <input v-model="showPast" type="checkbox" class="rounded border-neutral-300" />
            {{ t('admin.partyStructure.showPast', { count: pastCount }) }}
          </label>
          <span v-else />
          <BaseButton v-if="canCreate" size="sm" @click="openForm(null)">{{ t('admin.partyStructure.addMember') }}</BaseButton>
        </div>

        <!-- Add / edit one member -->
        <form v-if="formOpen" class="space-y-4 rounded-lg border border-neutral-200 p-3" @submit.prevent="save">
          <p class="text-sm font-medium text-neutral-800">{{ editing ? t('admin.partyStructure.editMember') : t('admin.partyStructure.addMember') }}</p>
          <SearchableSelect v-model="form.staff_id" :options="staffOptions" required :label="t('admin.partyStructure.staff')" :error="errors.staff_id?.[0]" />
          <div class="grid gap-4 sm:grid-cols-2">
            <BaseSelect v-model="form.role" :options="roleOptions" required :label="t('admin.partyStructure.role')" :error="errors.role?.[0]" />
            <BaseInput v-model="form.title" :label="t('admin.partyStructure.memberTitle')" :error="errors.title?.[0]" />
          </div>
          <div class="grid gap-4 sm:grid-cols-2">
            <div>
              <label class="mb-1 block text-sm font-medium text-neutral-700">{{ t('admin.partyStructure.startedOn') }}</label>
              <DateInput v-model="form.started_on" :invalid="!!errors.started_on" />
              <p v-if="errors.started_on" class="mt-1 text-xs text-danger-600">{{ errors.started_on[0] }}</p>
            </div>
            <div>
              <label class="mb-1 block text-sm font-medium text-neutral-700">{{ t('admin.partyStructure.endedOn') }}</label>
              <DateInput v-model="form.ended_on" :invalid="!!errors.ended_on" />
              <p v-if="errors.ended_on" class="mt-1 text-xs text-danger-600">{{ errors.ended_on[0] }}</p>
              <p v-else class="mt-1 text-xs text-neutral-500">{{ t('admin.partyStructure.endedOnHint') }}</p>
            </div>
          </div>
          <BaseInput v-model="form.remark" :label="t('admin.partyStructure.remark')" :error="errors.remark?.[0]" />
          <p v-if="errors.party_branch_id" class="text-xs text-danger-600">{{ errors.party_branch_id[0] }}</p>
          <div class="flex justify-end gap-2">
            <BaseButton variant="outline" size="sm" @click="closeForm">{{ t('common.cancel') }}</BaseButton>
            <BaseButton size="sm" :loading="saving" :disabled="!form.staff_id" @click="save">{{ t('admin.partyStructure.save') }}</BaseButton>
          </div>
        </form>
      </template>
    </div>
    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
    </template>
  </BaseModal>
</template>
