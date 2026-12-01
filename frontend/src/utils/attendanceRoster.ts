import type { AttendanceEntryInput, AttendanceRosterEntry, AttendanceStatusValue } from '@/services/attendance'

/**
 * One student's marks while attendance is being taken (one class or several).
 * Saving replaces the whole record, so everything a record keeps must be
 * here: a field left out is cleared for every student saved.
 */
export interface AttendanceRowState {
  status: AttendanceStatusValue
  /** '' = none; Vue gives a number once the box is edited. */
  lateMinutes: string | number
  remarks: string
}

/** A student not marked yet starts as Present. */
export function attendanceRowState(entry: AttendanceRosterEntry): AttendanceRowState {
  return {
    status: entry.status ?? 'PRESENT',
    lateMinutes: entry.late_minutes ?? '',
    remarks: entry.remarks ?? '',
  }
}

export function attendanceEntryInput(enrollmentId: number, state: AttendanceRowState): AttendanceEntryInput {
  return {
    enrollment_id: enrollmentId,
    status: state.status,
    late_minutes: state.status === 'LATE' && state.lateMinutes !== '' ? Number(state.lateMinutes) : null,
    remarks: state.remarks || null,
  }
}
