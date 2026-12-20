<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { positionsService, type Position } from '@/services/positions'
import { staffPositionService, type StaffPositionHistory } from '@/services/staffPositions'
import { useAuthStore } from '@/stores/auth'
import { ApiRequestError } from '@/types/api'

/**
 * HRM > Staff > Position history: every position the staff member held, from
 * its start date to its end date. "Change position" adds the new one from a
 * start date and ends the current one the day before (the server does it).
 * A new staff member must be saved first.
 */
const props = defineProps<{ staffId: number | null }>()
const emit = defineEmits<{ changed: [position: { id: number; name: string }] }>()

const { t } = useI18n()
const auth = useAuthStore()
// Never on one's own profile (staff.update-own): the position sets the login's role.
const canChange = computed(() => auth.can('staff.update'))

const rows = ref<StaffPositionHistory[]>([])
const loading = ref(false)
const error = ref<string | null>(null)

async function load(): Promise<void> {
  if (props.staffId === null) return
  loading.value = true
  error.value = null
  try {
    rows.value = await staffPositionService.list(props.staffId)
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.staff.positionHistory.loadFailed')
  } finally {
    loading.value = false
  }
}
onMounted(load)
watch(() => props.staffId, load)

const current = computed(() => rows.value.find((r) => r.end_date === null) ?? null)

function dmy(iso: string | null): string {
  if (!iso) return ''
  const [y, m, d] = iso.split('-')
  return `${d}-${m}-${y}`
}

/** Whole months from start to end (or today), as "1 y 3 m". */
function length(r: StaffPositionHistory): string {
  const start = new Date(r.start_date)
  const end = r.end_date ? new Date(r.end_date) : new Date()
  let months = (end.getFullYear() - start.getFullYear()) * 12 + (end.getMonth() - start.getMonth())
  if (end.getDate() < start.getDate()) months--
  months = Math.max(0, months)
  const years = Math.floor(months / 12)
  return t('admin.staff.positionHistory.length', { y: years, m: months % 12 })
}

// --- Change position ------------------------------------------------------------
const positions = ref<Position[]>([])
const formOpen = ref(false)
const form = reactive({ position_id: '', start_date: '', note: '' })
const errors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)
const saving = ref(false)

const positionOptions = computed(() =>
  positions.value.filter((p) => p.id !== current.value?.position?.id).map((p) => ({ value: String(p.id), label: p.name })),
)

function today(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

/** The day before the new start: when the current position will end. */
const endsOn = computed(() => {
  if (!form.start_date || !current.value) return ''
  const d = new Date(`${form.start_date}T00:00:00`)
  d.setDate(d.getDate() - 1)
  return dmy(`${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`)
})

async function open(): Promise<void> {
  form.position_id = ''
  form.start_date = today()
  form.note = ''
  errors.value = {}
  formError.value = null
  formOpen.value = true
  if (positions.value.length === 0) {
    try {
      positions.value = await positionsService.listAll()
    } catch (e) {
      formError.value = e instanceof ApiRequestError ? e.message : t('admin.staff.positionHistory.loadFailed')
    }
  }
}

async function save(): Promise<void> {
  if (props.staffId === null) return
  saving.value = true
  errors.value = {}
  formError.value = null
  try {
    rows.value = await staffPositionService.change(props.staffId, {
      position_id: Number(form.position_id),
      start_date: form.start_date,
      note: form.note.trim() || null,
    })
    formOpen.value = false
    if (current.value?.position) emit('changed', current.value.position)
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else formError.value = e instanceof ApiRequestError ? e.message : t('admin.staff.positionHistory.saveFailed')
  } finally {
    saving.value = false
  }
}

const err = (k: string) => errors.value[k]?.[0]
</script>

<template>
  <div class="rounded-[--radius-card] border border-neutral-200 bg-white p-4 shadow-[--shadow-card] sm:p-6">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
      <div>
        <h2 class="text-sm font-semibold text-neutral-800">{{ t('admin.staff.tabPositionHistory') }}</h2>
        <p class="text-xs text-neutral-500">{{ t('admin.staff.positionHistory.hint') }}</p>
      </div>
      <BaseButton v-if="canChange && staffId !== null" size="sm" @click="open">{{ t('admin.staff.positionHistory.change') }}</BaseButton>
    </div>

    <BaseAlert v-if="staffId === null" variant="info">{{ t('admin.staff.positionHistory.saveFirst') }}</BaseAlert>
    <template v-else>
      <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
      <div v-if="loading" class="flex justify-center py-8"><BaseSpinner /></div>
      <p v-else-if="rows.length === 0" class="rounded-lg border border-dashed border-neutral-300 py-8 text-center text-sm text-neutral-500">{{ t('admin.staff.positionHistory.empty') }}</p>

      <template v-else>
        <!-- Desktop: a table -->
        <div class="hidden overflow-x-auto sm:block">
          <table class="w-full text-left text-sm">
            <thead class="border-b border-neutral-200 bg-neutral-50 text-xs font-semibold tracking-wide text-neutral-500 uppercase">
              <tr>
                <th class="px-3 py-2">{{ t('admin.staff.position') }}</th>
                <th class="px-3 py-2">{{ t('admin.staff.positionHistory.startDate') }}</th>
                <th class="px-3 py-2">{{ t('admin.staff.positionHistory.endDate') }}</th>
                <th class="px-3 py-2">{{ t('admin.staff.positionHistory.duration') }}</th>
                <th class="px-3 py-2">{{ t('admin.staff.positionHistory.note') }}</th>
                <th class="px-3 py-2">{{ t('admin.staff.positionHistory.changedBy') }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-neutral-100">
              <tr v-for="r in rows" :key="r.id" :class="r.end_date === null ? 'bg-primary-50/40' : ''">
                <td class="px-3 py-2.5 font-medium text-neutral-900">{{ r.position?.name ?? '—' }}</td>
                <td class="px-3 py-2.5 whitespace-nowrap text-neutral-700">{{ dmy(r.start_date) }}</td>
                <td class="px-3 py-2.5 whitespace-nowrap">
                  <span v-if="r.end_date" class="text-neutral-700">{{ dmy(r.end_date) }}</span>
                  <span v-else class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">{{ t('admin.staff.positionHistory.current') }}</span>
                </td>
                <td class="px-3 py-2.5 whitespace-nowrap text-neutral-600">{{ length(r) }}</td>
                <td class="px-3 py-2.5 text-neutral-600">{{ r.note ?? '' }}</td>
                <td class="px-3 py-2.5 text-neutral-500">{{ r.changed_by ?? '' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Phone: cards -->
        <ul class="space-y-3 sm:hidden">
          <li v-for="r in rows" :key="r.id" class="rounded-lg border border-neutral-200 p-3">
            <p class="font-medium text-neutral-900">{{ r.position?.name ?? '—' }}</p>
            <p class="text-sm text-neutral-600">
              {{ dmy(r.start_date) }} – {{ r.end_date ? dmy(r.end_date) : t('admin.staff.positionHistory.current') }} · {{ length(r) }}
            </p>
            <p v-if="r.note" class="mt-1 text-xs text-neutral-500">{{ r.note }}</p>
          </li>
        </ul>
      </template>
    </template>

    <BaseModal v-model="formOpen" size="md" :title="t('admin.staff.positionHistory.change')">
      <form id="staff-position-form" class="space-y-4" novalidate @submit.prevent="save">
        <BaseAlert v-if="formError" variant="danger">{{ formError }}</BaseAlert>
        <p v-if="current" class="text-sm text-neutral-600">
          {{ t('admin.staff.positionHistory.currentIs', { name: current.position?.name ?? '—', date: dmy(current.start_date) }) }}
        </p>
        <SearchableSelect v-model="form.position_id" :options="positionOptions" :label="t('admin.staff.positionHistory.newPosition')" :error="err('position_id')" required />
        <BaseInput v-model="form.start_date" type="date" :label="t('admin.staff.positionHistory.startDate')" :error="err('start_date')" required />
        <p v-if="endsOn" class="text-xs text-neutral-500">{{ t('admin.staff.positionHistory.endsOn', { name: current?.position?.name ?? '—', date: endsOn }) }}</p>
        <BaseInput v-model="form.note" :label="t('admin.staff.positionHistory.note')" :placeholder="t('admin.staff.positionHistory.noteHint')" :error="err('note')" />
      </form>
      <template #footer>
        <div class="flex w-full flex-wrap justify-end gap-2">
          <BaseButton variant="outline" @click="formOpen = false">{{ t('common.cancel') }}</BaseButton>
          <BaseButton type="submit" form="staff-position-form" :loading="saving" :disabled="!form.position_id || !form.start_date">{{ t('common.save') }}</BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
