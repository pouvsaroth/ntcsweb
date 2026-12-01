<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { communeMembersService, type MemberImportOption, type MemberImportPreview, type MemberImportProblem, type MemberImportResult, type MemberImportRow } from '@/services/communeMembers'
import type { PlaceBrief } from '@/services/partyLocations'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'
import { genderLabel } from '@/utils/gender'

/**
 * Political Party > Candidates & Agents: load a year's candidates and agents
 * (and council seats) from the party's official workbook or the template.
 * The file is checked first: every row shows who it is, and anyone who may
 * already be in Staff has to be chosen. New people are added to Staff,
 * without a login. Nothing is saved before Import, or when a row has a problem.
 */
const props = defineProps<{ modelValue: boolean; year: number }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; imported: [year: number] }>()

const { t } = useI18n()

const year = ref('')
const file = ref<File | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const preview = ref<MemberImportPreview | null>(null)
/** Row key => the person picked ('' = not yet). */
const choices = ref<Record<string, string>>({})
/** The rows that had nobody suggested: shown first, and kept there once chosen. */
const unsure = ref<Set<string>>(new Set())
const onlyUnsure = ref(false)
const saveSeats = ref(false)
const problems = ref<MemberImportProblem[]>([])
const done = ref<MemberImportResult | null>(null)
const error = ref<string | null>(null)
const busy = ref<'check' | 'save' | null>(null)
/** An answer for a file or year that is no longer picked is dropped. */
let request = 0

function clear() {
  request++
  preview.value = null
  choices.value = {}
  problems.value = []
  done.value = null
  error.value = null
  busy.value = null
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    clear()
    year.value = String(props.year)
    file.value = null
    if (fileInput.value) fileInput.value.value = ''
  },
)

function pick(event: Event) {
  clear()
  file.value = (event.target as HTMLInputElement).files?.[0] ?? null
}
function onYear(value: string | number) {
  if (String(value) === year.value) return
  clear()
  year.value = String(value)
}

async function template() {
  error.value = null
  try {
    await communeMembersService.template()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.communeMembers.importFailed')
  }
}

/** Reads the file again; picks that are still possible are kept. */
async function load(kept: Record<string, string>): Promise<boolean> {
  if (!file.value) return false
  const id = ++request
  const result = await communeMembersService.previewImport(Number(year.value), file.value)
  if (id !== request) return false
  preview.value = result
  unsure.value = new Set(result.rows.filter((row) => row.choice === null).map((row) => row.key))
  onlyUnsure.value = false
  choices.value = Object.fromEntries(
    result.rows.map((row) => [row.key, kept[row.key] && possible(row, kept[row.key]) ? kept[row.key] : (row.choice ?? '')]),
  )
  return true
}
const possible = (row: MemberImportRow, value: string) => (value === 'new' && !row.fixed) || row.options.some((option) => option.value === value)

async function check() {
  clear()
  busy.value = 'check'
  const id = request + 1
  try {
    if (await load({})) {
      problems.value = preview.value?.problems ?? []
      // Seats already saved are only replaced when somebody ticks it.
      saveSeats.value = !!preview.value?.can_save_seats && changedSeats.value.length > 0 && changedSeats.value.every((seat) => seat.current === null)
    }
  } catch (e) {
    if (id === request) error.value = e instanceof ApiRequestError ? e.message : t('admin.communeMembers.importFailed')
  } finally {
    if (id === request) busy.value = null
  }
}

async function run() {
  if (!file.value || !preview.value || !ready.value) return
  busy.value = 'save'
  error.value = null
  problems.value = []
  const saved = { year: Number(year.value), choices: { ...choices.value } }
  try {
    const result = await communeMembersService.importFile(saved.year, file.value, preview.value.token, saved.choices, saveSeats.value && changedSeats.value.length > 0)
    if (result.problems.length) {
      // Staff or the lists may have changed: show how things are now.
      await load(saved.choices)
      problems.value = preview.value?.problems.length ? preview.value.problems : result.problems
    } else {
      done.value = result
      preview.value = null
      emit('imported', saved.year)
    }
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.communeMembers.importFailed')
  } finally {
    busy.value = null
  }
}

const changedSeats = computed(() => (preview.value?.seats ?? []).filter((seat) => seat.seats !== seat.current))
const left = computed(() => (preview.value?.rows ?? []).filter((row) => !choices.value[row.key]).length)
const ready = computed(() => !!preview.value && preview.value.rows.length > 0 && preview.value.problems.length === 0 && left.value === 0)
const counts = computed(() => {
  const rows = preview.value?.rows ?? []
  return {
    candidates: rows.filter((row) => row.list === 'candidate').length,
    agents: rows.filter((row) => row.list === 'agent').length,
    added: rows.filter((row) => choices.value[row.key] === 'new').length,
    linked: rows.filter((row) => choices.value[row.key]?.startsWith('staff:')).length,
  }
})
const shown = computed(() => {
  const rows = preview.value?.rows ?? []
  const first = rows.filter((row) => unsure.value.has(row.key))
  return onlyUnsure.value ? first : [...first, ...rows.filter((row) => !unsure.value.has(row.key))]
})

const placeName = (place: PlaceBrief | null | undefined) => (place ? `${place.name_km} (${place.name_latin})` : '')
const where = (sheet: string, n: number) => `${sheet} · ${t('admin.communeMembers.row', { n })}`
const details = (row: MemberImportRow) => [row.gender ? genderLabel(row.gender) : '', row.date_of_birth ? formatDate(row.date_of_birth) : '', row.phone].filter(Boolean).join(' · ')
const listName = (row: MemberImportRow) => (row.list === 'agent' ? t('admin.communeMembers.importAgent') : t(`admin.communeMembers.roles.${row.role ?? 'full'}`))

function optionLabel(option: MemberImportOption): string {
  if (option.kind === 'row') return t('admin.communeMembers.importSameAs', { name: option.name, place: where(option.sheet, option.row) })
  return [option.employee_code, option.name, option.date_of_birth ? formatDate(option.date_of_birth) : '', option.phone, option.position].filter(Boolean).join(' · ')
}
const optionsOf = (row: MemberImportRow) => [
  { value: '', label: t('admin.communeMembers.importChoose') },
  ...row.options.map((option) => ({ value: option.value, label: optionLabel(option) })),
  { value: 'new', label: t('admin.communeMembers.importNew') },
]

/** What happens to a person who is already on this list this year. */
function already(row: MemberImportRow): string {
  const option = row.options.find((o) => o.value === choices.value[row.key])
  if (!option || option.kind !== 'staff' || !option.on) return ''
  if (option.on.commune?.id === row.commune?.id && option.on.role === row.role) return t('admin.communeMembers.importUpdates')
  const from = [placeName(option.on.commune), option.on.role ? t(`admin.communeMembers.roles.${option.on.role}`) : ''].filter(Boolean).join(', ')
  return t('admin.communeMembers.importMoves', { from })
}
</script>

<template>
  <BaseModal :model-value="modelValue" size="xl" :title="t('admin.communeMembers.import')" @update:model-value="emit('update:modelValue', $event)">
    <div class="space-y-4">
      <p class="text-sm text-neutral-600">{{ t('admin.communeMembers.importHelp') }}</p>
      <button type="button" class="text-sm font-medium text-primary-700 hover:underline" @click="template">{{ t('admin.communeMembers.template') }}</button>
      <div class="grid items-end gap-3 sm:grid-cols-[10rem_1fr]">
        <BaseInput :model-value="year" type="number" required :disabled="busy !== null" :label="t('admin.communeMembers.year')" @update:model-value="onYear" />
        <input
          ref="fileInput"
          type="file"
          accept=".xlsx"
          :disabled="busy !== null"
          :aria-label="t('admin.communeMembers.import')"
          class="block w-full min-w-0 text-sm text-neutral-700 file:mr-3 file:rounded-lg file:border-0 file:bg-neutral-100 file:px-3 file:py-2 file:text-sm file:font-medium"
          @change="pick"
        />
      </div>

      <BaseAlert v-if="error" variant="danger">{{ error }}</BaseAlert>
      <BaseAlert v-if="done" variant="success">
        {{ t('admin.communeMembers.importDone', { added: done.added, agents: done.agents, moved: done.moved, updated: done.updated, staff: done.new_staff, seats: done.seats }) }}
      </BaseAlert>
      <div v-if="problems.length" class="space-y-2">
        <BaseAlert variant="danger">{{ t('admin.communeMembers.importProblems') }}</BaseAlert>
        <ul class="max-h-60 space-y-1 overflow-y-auto text-sm text-neutral-700">
          <li v-for="(p, i) in problems" :key="i">
            <span v-if="p.row" class="font-medium">{{ where(p.sheet, p.row) }}:</span> {{ p.message }}
          </li>
        </ul>
      </div>

      <template v-if="preview && preview.rows.length && !preview.problems.length">
        <div class="grid grid-cols-2 gap-3 rounded-lg bg-neutral-50 p-3 sm:grid-cols-4">
          <div v-for="(value, key) in counts" :key="key">
            <p class="text-xs text-neutral-500">{{ t(`admin.communeMembers.importCounts.${key}`) }}</p>
            <p class="text-xl font-semibold tabular-nums text-neutral-900">{{ value }}</p>
          </div>
        </div>
        <p class="text-sm text-neutral-600">{{ t('admin.communeMembers.importRules') }}</p>
        <BaseAlert v-if="left" variant="warning">{{ t('admin.communeMembers.importLeft', { n: left }) }}</BaseAlert>

        <div v-if="preview.seats.length || preview.unknown_seats.length" class="rounded-lg border border-neutral-200 p-3 text-sm">
          <label v-if="preview.can_save_seats && changedSeats.length" class="flex items-center gap-2 font-medium text-neutral-900">
            <input v-model="saveSeats" type="checkbox" :disabled="busy !== null" class="h-4 w-4 rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
            {{ t('admin.communeMembers.importSeats') }}
          </label>
          <p v-else class="font-medium text-neutral-900">{{ changedSeats.length ? t('admin.communeMembers.importSeatsNoAccess') : t('admin.communeMembers.importSeatsSame') }}</p>
          <ul v-if="changedSeats.length" class="mt-2 grid gap-1 text-neutral-700 sm:grid-cols-2">
            <li v-for="seat in changedSeats" :key="seat.commune?.id">
              {{ placeName(seat.commune) }}: <span v-if="seat.current !== null" class="tabular-nums text-neutral-500">{{ seat.current }} → </span><span class="font-semibold tabular-nums">{{ seat.seats }}</span>
            </li>
          </ul>
          <p v-if="preview.unknown_seats.length" class="mt-2 text-amber-700">{{ t('admin.communeMembers.importSeatsUnknown', { names: preview.unknown_seats.join(', ') }) }}</p>
        </div>

        <label v-if="unsure.size" class="flex items-center gap-2 text-sm text-neutral-700">
          <input v-model="onlyUnsure" type="checkbox" class="h-4 w-4 rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
          {{ t('admin.communeMembers.importOnlyUnsure', { n: unsure.size }) }}
        </label>

        <!-- One card per row on a phone; two columns side by side on a wider screen. -->
        <ul class="space-y-3 sm:space-y-0 sm:divide-y sm:divide-neutral-200 sm:rounded-lg sm:border sm:border-neutral-200">
          <li
            v-for="row in shown"
            :key="row.key"
            class="grid gap-2 rounded-lg border border-neutral-200 p-3 text-sm sm:grid-cols-2 sm:gap-4 sm:rounded-none sm:border-0"
            :class="{ 'bg-amber-50': !choices[row.key] }"
          >
            <div class="min-w-0">
              <p class="flex flex-wrap items-center gap-2">
                <span class="font-medium text-neutral-900">{{ row.name }}</span>
                <BaseBadge>{{ listName(row) }}</BaseBadge>
              </p>
              <p v-if="details(row)" class="mt-0.5 text-neutral-600">{{ details(row) }}</p>
              <p class="mt-0.5 text-neutral-600">{{ placeName(row.commune) }}</p>
              <p class="mt-0.5 text-xs text-neutral-500">
                {{ where(row.sheet, row.row) }}<template v-if="row.papers.length"> · {{ t('admin.communeMembers.importPapers', { n: row.papers.length }) }}</template>
              </p>
              <p v-if="row.repeats" class="mt-0.5 text-xs text-amber-700">{{ t('admin.communeMembers.importRepeats', { place: where(row.repeats.sheet, row.repeats.row) }) }}</p>
            </div>
            <div class="min-w-0">
              <p v-if="row.fixed" class="text-neutral-700">{{ row.options[0] ? optionLabel(row.options[0]) : '' }}</p>
              <p v-else-if="!row.options.length" class="text-primary-700">{{ t('admin.communeMembers.importNew') }}</p>
              <BaseSelect
                v-else
                :model-value="choices[row.key] ?? ''"
                :options="optionsOf(row)"
                :label="t('admin.communeMembers.importWho')"
                :disabled="busy !== null"
                @update:model-value="choices[row.key] = $event"
              />
              <p v-if="already(row)" class="mt-1 text-xs text-neutral-500">{{ already(row) }}</p>
            </div>
          </li>
        </ul>
      </template>
    </div>
    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
      <BaseButton v-if="!preview || preview.problems.length" :loading="busy === 'check'" :disabled="!file || !year || busy !== null" @click="check">{{ t('admin.communeMembers.importCheck') }}</BaseButton>
      <BaseButton v-else :loading="busy === 'save'" :disabled="!ready || busy !== null" @click="run">{{ t('admin.communeMembers.importRun') }}</BaseButton>
    </template>
  </BaseModal>
</template>
