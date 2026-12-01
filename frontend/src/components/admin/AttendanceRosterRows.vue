<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { attendanceStatuses, type AttendanceRosterEntry, type AttendanceStatusValue } from '@/services/attendance'
import type { AttendanceRowState } from '@/utils/attendanceRoster'

/**
 * One class's students to mark: status, late minutes (only when Late) and
 * remarks. Shared by Student Attendance (one class) and the Classes list's
 * View > Attendance (several classes), so both always show the same.
 * `states` (by enrollment id) is the page's reactive object and is edited here.
 */
defineProps<{ entries: AttendanceRosterEntry[]; states: Record<number, AttendanceRowState> }>()

const { t } = useI18n()

const activeClass: Record<AttendanceStatusValue, string> = {
  PRESENT: 'border-green-500 bg-green-500 text-white',
  ABSENT: 'border-red-500 bg-red-500 text-white',
  LATE: 'border-amber-500 bg-amber-500 text-white',
  EXCUSED: 'border-neutral-500 bg-neutral-500 text-white',
}

function statusLabel(status: AttendanceStatusValue): string {
  return t(`admin.attendance.status${status.charAt(0)}${status.slice(1).toLowerCase()}`)
}
</script>

<template>
  <div class="divide-y divide-neutral-100 rounded-lg border border-neutral-200">
    <div v-for="entry in entries" :key="entry.enrollment_id" class="flex flex-col gap-3 p-3 sm:flex-row sm:items-center sm:gap-4">
      <div class="sm:w-56">
        <p class="font-medium text-neutral-800">{{ entry.student.name }}</p>
        <p class="text-xs text-neutral-500">{{ entry.table_no ?? '—' }}</p>
      </div>

      <div class="flex flex-wrap gap-1.5">
        <button
          v-for="status in attendanceStatuses"
          :key="status"
          type="button"
          class="rounded-full border px-2.5 py-1 text-xs font-medium transition-colors"
          :class="states[entry.enrollment_id]?.status === status ? activeClass[status] : 'border-neutral-300 text-neutral-600 hover:bg-neutral-50'"
          @click="states[entry.enrollment_id].status = status"
        >
          {{ statusLabel(status) }}
        </button>
      </div>

      <input
        v-if="states[entry.enrollment_id]?.status === 'LATE'"
        v-model="states[entry.enrollment_id].lateMinutes"
        type="number"
        min="0"
        max="600"
        :placeholder="t('admin.attendance.lateMinutesPlaceholder')"
        :aria-label="t('admin.attendance.lateMinutesPlaceholder')"
        class="w-28 rounded-lg border border-neutral-300 px-3 py-1.5 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
      />

      <input
        v-model="states[entry.enrollment_id].remarks"
        type="text"
        :placeholder="t('admin.attendance.remarksPlaceholder')"
        class="flex-1 rounded-lg border border-neutral-300 px-3 py-1.5 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
      />
    </div>
  </div>
</template>
