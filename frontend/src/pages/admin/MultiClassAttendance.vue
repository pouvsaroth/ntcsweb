<script setup lang="ts">
import { useAuthStore } from '@/stores/auth'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import AttendanceRosterRows from '@/components/admin/AttendanceRosterRows.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import {
  attendanceService,
  attendanceStatuses,
  type AttendanceRosterEntry,
  type AttendanceStatusValue,
} from '@/services/attendance'
import { classesService, type SchoolClass } from '@/services/classes'
import { ApiRequestError } from '@/types/api'
import { attendanceEntryInput, attendanceRowState, type AttendanceRowState } from '@/utils/attendanceRoster'
import { formatDate } from '@/utils/date'

/**
 * The "View" action on the Classes list: pick several classes there, land
 * here, and mark attendance for every one of their students in one screen.
 * There is no dedicated multi-class backend endpoint — each class's roster
 * is fetched with the existing per-class `attendanceService.roster()`, and
 * saving fans back out into one `attendanceService.save()` call per class
 * (see save() below), keyed by the `class_id` this page tags onto each
 * fetched entry since AttendanceRosterEntry itself doesn't carry one. The
 * student rows are the one-class screen's (AttendanceRosterRows).
 */
const { t } = useI18n()
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

interface TaggedEntry extends AttendanceRosterEntry {
  class_id: number
}

interface ClassGroup {
  class_id: number
  class_name: string
  entries: TaggedEntry[]
  /** The class's previous class day with no attendance — this class can't be saved for today until it is filled in. */
  missed_date: string | null
  /** The holiday or School Calendar closing day on the chosen date, if any. */
  day_off: string | null
  /** Teacher away and nobody covered (Teacher > Substitute). */
  not_held: boolean
}

function today(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

const statusVariant: Record<AttendanceStatusValue, 'success' | 'danger' | 'warning' | 'neutral'> = {
  PRESENT: 'success',
  ABSENT: 'danger',
  LATE: 'warning',
  EXCUSED: 'neutral',
}

const classIds = computed<number[]>(() => {
  const raw = route.query.class_ids
  const csv = typeof raw === 'string' ? raw : ''
  return csv
    .split(',')
    .map((s) => Number(s.trim()))
    .filter((n) => Number.isInteger(n) && n > 0)
})

const classNames = ref<Record<number, string>>({})
const date = ref(today())
const groups = ref<ClassGroup[]>([])
const rosterEntries = reactive<Record<number, AttendanceRowState>>({})
const loadingClasses = ref(true)
const loadingRoster = ref(false)
const loadError = ref<string | null>(null)
const saving = ref(false)
const saveError = ref<string | null>(null)
const saved = ref(false)

const totalStudents = computed(() => groups.value.reduce((sum, g) => sum + g.entries.length, 0))
/** Only classes not locked by a missed day are saved. */
const savableGroups = computed(() => groups.value.filter((g) => !g.missed_date))

async function loadRoster() {
  if (classIds.value.length === 0) {
    groups.value = []
    return
  }

  loadingRoster.value = true
  loadError.value = null
  saved.value = false

  try {
    const results = await Promise.all(
      classIds.value.map(async (classId) => {
        const { entries, missedDate, dayOff, notHeld } = await attendanceService.rosterWithLock(classId, date.value)
        return {
          class_id: classId,
          class_name: classNames.value[classId] ?? `#${classId}`,
          entries: entries.map((e) => ({ ...e, class_id: classId })),
          missed_date: missedDate,
          day_off: dayOff,
          not_held: notHeld,
        }
      }),
    )

    groups.value = results.filter((g) => g.entries.length > 0)

    for (const group of groups.value) {
      for (const entry of group.entries) {
        rosterEntries[entry.enrollment_id] = attendanceRowState(entry)
      }
    }
  } catch (error) {
    loadError.value = error instanceof ApiRequestError ? error.message : t('admin.attendance.loadFailed')
    groups.value = []
  } finally {
    loadingRoster.value = false
  }
}

function markAll(status: AttendanceStatusValue) {
  for (const group of groups.value) {
    for (const entry of group.entries) {
      rosterEntries[entry.enrollment_id].status = status
    }
  }
}

function statusLabel(status: AttendanceStatusValue): string {
  return t(`admin.attendance.status${status.charAt(0)}${status.slice(1).toLowerCase()}`)
}

async function save() {
  if (savableGroups.value.length === 0) return

  saving.value = true
  saveError.value = null
  saved.value = false

  try {
    await Promise.all(
      savableGroups.value.map((group) => {
        const entries = group.entries.map((entry) => attendanceEntryInput(entry.enrollment_id, rosterEntries[entry.enrollment_id]))
        return attendanceService.save(group.class_id, date.value, entries)
      }),
    )
    saved.value = true
    await loadRoster()
  } catch (error) {
    saveError.value = error instanceof ApiRequestError ? error.message : t('admin.attendance.saveFailed')
  } finally {
    saving.value = false
  }
}

watch(date, () => void loadRoster())

onMounted(async () => {
  loadingClasses.value = true
  try {
    const all = await classesService.listAll()
    const byId: Record<number, string> = {}
    for (const c of all as SchoolClass[]) byId[c.id] = c.name
    classNames.value = byId
  } finally {
    loadingClasses.value = false
  }

  await loadRoster()
})
</script>

<template>
  <div>
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.attendance.multiTitle') }}</h1>
        <p class="mt-1 text-sm text-neutral-500">
          {{ t('admin.attendance.multiSubtitle', { count: classIds.length }) }}
        </p>
      </div>
      <BaseButton variant="outline" size="sm" @click="router.push('/admin/classes')">{{ t('admin.classes.title') }}</BaseButton>
    </div>

    <div v-if="classIds.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">
      {{ t('admin.attendance.multiNoClasses') }}
    </div>

    <template v-else>
      <div class="mb-6 rounded-[--radius-card] border border-neutral-200 bg-white p-5">
        <BaseInput v-model="date" type="date" :label="t('admin.attendance.date')" class="max-w-xs" />

        <BaseAlert v-if="loadError" variant="danger" class="mt-4">{{ loadError }}</BaseAlert>
        <BaseAlert v-if="saveError" variant="danger" class="mt-4">{{ saveError }}</BaseAlert>
        <BaseAlert v-if="saved" variant="success" class="mt-4">{{ t('admin.attendance.saveSuccess') }}</BaseAlert>

        <div v-if="loadingClasses || loadingRoster" class="py-8 text-center"><BaseSpinner class="mx-auto" /></div>

        <template v-else-if="totalStudents > 0">
          <div class="mt-4 flex flex-wrap gap-2">
            <span class="self-center text-xs font-medium text-neutral-500">{{ t('admin.attendance.markAll') }}:</span>
            <button
              v-for="status in attendanceStatuses"
              :key="status"
              type="button"
              class="rounded-full px-2.5 py-1 text-xs font-medium"
              :class="statusVariant[status] === 'success' ? 'bg-green-100 text-green-700 hover:bg-green-200' : statusVariant[status] === 'danger' ? 'bg-red-100 text-red-700 hover:bg-red-200' : statusVariant[status] === 'warning' ? 'bg-amber-100 text-amber-700 hover:bg-amber-200' : 'bg-neutral-100 text-neutral-700 hover:bg-neutral-200'"
              @click="markAll(status)"
            >
              {{ statusLabel(status) }}
            </button>
          </div>

          <BaseAlert v-if="groups[0]?.day_off" variant="info" class="mt-4">{{ t('admin.attendance.dayOffNotice', { name: groups[0].day_off }) }}</BaseAlert>
          <div v-for="group in groups" :key="group.class_id" class="mt-5">
            <h2 class="mb-2 text-sm font-semibold text-neutral-800">{{ group.class_name }} <span class="font-normal text-neutral-400">({{ group.entries.length }})</span></h2>
            <BaseAlert v-if="group.not_held && !group.day_off" variant="info" class="mb-2">{{ t('admin.attendance.notHeldNotice') }}</BaseAlert>
            <BaseAlert v-if="group.missed_date" variant="danger" class="mb-2">
              {{ t('admin.attendance.missedDayLocked', { date: formatDate(group.missed_date) }) }}
              <!-- Only this class: the others may have no class that day. -->
              <RouterLink :to="{ path: '/admin/attendance', query: { class_id: group.class_id, date: group.missed_date } }" class="ml-1 font-semibold underline">
                {{ t('admin.attendance.goToMissedDay', { date: formatDate(group.missed_date) }) }}
              </RouterLink>
            </BaseAlert>
            <AttendanceRosterRows :entries="group.entries" :states="rosterEntries" />
          </div>

          <div class="mt-5">
            <BaseButton v-if="(auth.can('attendance.create') || auth.can('attendance.update')) && savableGroups.length > 0" :loading="saving" @click="save">{{ t('admin.attendance.save') }}</BaseButton>
          </div>
        </template>

        <p v-else class="py-8 text-center text-sm text-neutral-400">{{ t('admin.attendance.noStudents') }}</p>
      </div>
    </template>
  </div>
</template>
