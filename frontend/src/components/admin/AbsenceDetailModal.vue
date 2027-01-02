<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import { ABSENCE_STATUSES, attendanceService, type AttendanceRecord, type AttendanceStatusValue } from '@/services/attendance'
import type { Enrollment } from '@/services/enrollments'
import { ApiRequestError } from '@/types/api'
import { formatDate } from '@/utils/date'

/** Class > Students > Total absent: the days behind the number (absent, late and permission), newest first. */
const props = defineProps<{ modelValue: boolean; enrollment: Enrollment | null }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>()

const { t } = useI18n()

const records = ref<AttendanceRecord[]>([])
const loading = ref(false)
const error = ref<string | null>(null)

const variant: Record<AttendanceStatusValue, 'success' | 'danger' | 'warning' | 'neutral'> = {
  PRESENT: 'success',
  ABSENT: 'danger',
  LATE: 'warning',
  EXCUSED: 'neutral',
}
const labelKey: Record<AttendanceStatusValue, string> = {
  PRESENT: 'admin.attendance.sheetTotalPresent',
  ABSENT: 'admin.attendance.sheetTotalAbsent',
  LATE: 'admin.attendance.sheetTotalLate',
  EXCUSED: 'admin.attendance.sheetTotalPermission',
}
const totals = computed(() =>
  (['ABSENT', 'LATE', 'EXCUSED'] as const).map((status) => ({ status, count: records.value.filter((r) => r.status === status).length })),
)

// A slow answer for a student opened before must not replace the one shown now.
let request = 0
watch(
  () => props.modelValue,
  async (open) => {
    const current = ++request
    if (!open || !props.enrollment) return
    records.value = []
    error.value = null
    loading.value = true
    try {
      const result = await attendanceService.list({
        page: 1,
        per_page: 200,
        sort: '-date',
        filter: { enrollment_id: String(props.enrollment.id), status: ABSENCE_STATUSES.join(',') },
      })
      if (current === request) records.value = result.data
    } catch (e) {
      if (current === request) error.value = e instanceof ApiRequestError ? e.message : t('admin.attendance.loadFailed')
    } finally {
      if (current === request) loading.value = false
    }
  },
)
</script>

<template>
  <BaseModal
    :model-value="modelValue"
    :title="`${t('admin.classStudents.columnTotalAbsent')} — ${enrollment?.student.full_name ?? ''}`"
    size="lg"
    @update:model-value="emit('update:modelValue', $event)"
  >
    <BaseAlert v-if="error" variant="danger">{{ error }}</BaseAlert>
    <BaseSpinner v-else-if="loading" class="mx-auto" />
    <p v-else-if="records.length === 0" class="py-8 text-center text-sm text-neutral-400">{{ t('admin.attendance.emptyMessage') }}</p>

    <template v-else>
      <div class="mb-3 flex flex-wrap gap-2">
        <BaseBadge v-for="total in totals" :key="total.status" :variant="variant[total.status]">{{ t(labelKey[total.status]) }}: {{ total.count }}</BaseBadge>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-neutral-200 text-neutral-500">
            <tr>
              <th class="py-2 pr-3 font-medium">{{ t('admin.attendance.columnDate') }}</th>
              <th class="py-2 pr-3 font-medium">{{ t('admin.attendance.columnClass') }}</th>
              <th class="py-2 pr-3 font-medium">{{ t('admin.attendance.columnStatus') }}</th>
              <th class="py-2 pr-3 font-medium">{{ t('admin.attendance.columnLateMinutes') }}</th>
              <th class="py-2 font-medium">{{ t('admin.attendance.columnRemarks') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-neutral-100">
            <tr v-for="record in records" :key="record.id">
              <td class="py-2 pr-3 whitespace-nowrap text-neutral-700">{{ formatDate(record.date) }}</td>
              <td class="py-2 pr-3 text-neutral-700">{{ record.class?.name ?? '—' }}</td>
              <td class="py-2 pr-3"><BaseBadge :variant="variant[record.status]">{{ t(labelKey[record.status]) }}</BaseBadge></td>
              <td class="py-2 pr-3 tabular-nums text-neutral-700">{{ record.late_minutes ?? '—' }}</td>
              <td class="py-2 text-neutral-700">{{ record.remarks || '—' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </BaseModal>
</template>
