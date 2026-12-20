import { apiGet, apiPost } from '@/services/http'

/** HRM > Staff > Position history: each position a staff member held, from start to end date. */
export interface StaffPositionHistory {
  id: number
  position: { id: number; name: string } | null
  start_date: string
  /** Empty = the position they hold now. */
  end_date: string | null
  note: string | null
  changed_by: string | null
}

export interface StaffPositionChange {
  position_id: number
  start_date: string
  note: string | null
}

export const staffPositionService = {
  /** Newest first. */
  list: (staffId: number) => apiGet<StaffPositionHistory[]>(`/staff/${staffId}/positions`),
  /** A new position from start_date: the current one ends the day before. Returns the history, newest first. */
  change: (staffId: number, input: StaffPositionChange) => apiPost<StaffPositionHistory[]>(`/staff/${staffId}/positions`, input),
}
