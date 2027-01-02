import { apiDelete, apiDownload, apiGet, apiGetWithMeta, apiPatch, apiPost, apiPut } from '@/services/http'
import type { AcademicProgram } from '@/services/academicPrograms'
import type { SchoolClass } from '@/services/classes'
import type { CoursePackage } from '@/services/coursePackages'
import type { ExamApplicationStatus } from '@/services/examApplications'
import type { CloseInvoice } from '@/services/leavingDebts'
import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'

/**
 * `dropped` is never chosen from the status-management menu — it only ever
 * happens as a side effect of EnrollmentService::cancel()/transferClass()
 * (a superseded row). `not_started`/`active`/`exam_ready`/`completed` are
 * routine; `abandoned`/`stopped`/`suspended` require a reason + effective
 * date — see STATUSES_REQUIRING_REASON below.
 */
export type EnrollmentStatus = 'not_started' | 'active' | 'exam_ready' | 'completed' | 'abandoned' | 'stopped' | 'suspended' | 'dropped'

/** Mirrors Enrollment::STATUSES_MANAGEABLE on the backend — the options the "change status" menu actually offers. */
export const enrollmentStatusesManageable: EnrollmentStatus[] = [
  'not_started', 'active', 'exam_ready', 'completed', 'abandoned', 'stopped', 'suspended',
]

/** Mirrors Enrollment::STATUSES_REQUIRING_REASON on the backend. */
export const enrollmentStatusesRequiringReason: EnrollmentStatus[] = ['abandoned', 'stopped', 'suspended']

/** Result of enrollmentsService.bulkChangeStatus(). */
export interface BulkStatusResult {
  saved: number
  skipped: number
  /** Back to Studying, but someone else now sits at their table — it was cleared. */
  tables_cleared: number
}

export interface EnrollmentStatusHistoryEntry {
  id: number
  from_status: EnrollmentStatus
  to_status: EnrollmentStatus
  reason: string | null
  effective_date: string | null
  changed_by: string | null
  created_at: string
}

/** One class/table/course change — see EnrollmentService::recordTransfer() on the backend. Names, not ids: purely for display. */
export interface EnrollmentTransferHistoryEntry {
  id: number
  from_class: string | null
  to_class: string | null
  from_table: string | null
  to_table: string | null
  from_course_package: string | null
  to_course_package: string | null
  /** Set when the move came from a student's class change request. */
  start_date: string | null
  class_change_request_id: number | null
  changed_by: string | null
  created_at: string
}

export interface EnrollmentStudent {
  id: number
  full_name: string
  student_code: string
  gender: string | null
}

export type FeeType = 'monthly' | 'term' | 'video' | 'monthly_online' | 'term_online'

/** One staff member in the Responsible Staff picker. */
export interface ResponsibleStaffOption {
  id: number
  name: string
  employee_code: string | null
}

export interface Enrollment {
  id: number
  /** Human-readable per-student sequence code, e.g. `NTS-000008-01`. */
  enrollments_code: string | null
  enrolled_at: string
  /** The day they start studying; later than today = Not started until then. */
  start_study_on: string | null
  status: EnrollmentStatus
  /** Class > Students > Note: the teacher's note on this student in the class. */
  note?: string | null
  /** Class > Students > Responsible Staff: who looks after this student today. List only. */
  responsible_staff?: { id: number; staff_id: number; name: string; from_date: string; to_date: string | null } | null
  /** The newest exam application; null = not in the exam list. List only. */
  exam?: { id: number; status: ExamApplicationStatus; exam_date: string | null } | null
  /** Days absent, late or with permission. List only. */
  absent_count?: number
  /** The day the current status started (completed on, abandoned on, ...); null when it never changed. List only. */
  status_date?: string | null
  /** Whether any money has been received against this enrollment — gates changing the course (not the class) via transfer(). */
  is_paid: boolean
  /** From the newest invoice that is not cancelled (monthly, term, ...); null = no invoice. Only on lists that load invoices. */
  payment_type?: FeeType | null
  student: EnrollmentStudent
  class: SchoolClass
  /** Which physical table in the class's classroom this student sits at — null when the room has no tables configured. */
  table_id: number | null
  table: { id: number; name: string } | null
  course_package_id: number | null
  course_package: CoursePackage | null
  academic_program_id: number | null
  academic_program: AcademicProgram | null
  created_at: string
  /** Only present right after enrollInPackage() creates the invoice alongside it — absent everywhere else this type is used. */
  invoice_id?: number
  /** Same as invoice_id — lets "Save and Print" go straight to downloading the PDF without fetching the invoice first just to learn its own number. */
  invoice_number?: string
}

/**
 * Deliberately has no fee/total field — the server computes it from the
 * package's `fee_type` tier, see EnrollmentService::enrollInPackage().
 * `discount_price`/`received_amount` are genuinely client-supplied (no
 * catalog value to derive them from), but both are capped server-side.
 */
export interface EnrollmentPackageInput {
  student_id: number
  class_id: number
  table_id: number | null
  course_package_id: number
  enrolled_at: string
  start_study_on?: string | null
  fee_type: FeeType
  discount_reason: string | null
  discount_price: number
  /** Invoices > Discount codes: replaces discount_price/discount_reason when set. */
  discount_code?: string | null
  received_amount: number
  payment_method: string | null
}

export const enrollmentsService = {
  async list(query: PaginatedQuery): Promise<PaginatedResult<Enrollment>> {
    const result = await apiGetWithMeta<Enrollment[]>('/enrollments', {
      params: { page: query.page, per_page: query.per_page, sort: query.sort, filter: query.filter },
    })

    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta }
  },

  /** Every enrollment matching a filter (e.g. one class's active roster) — mirrors every other module's listAll(). */
  async listAll(filter: Record<string, string | number>): Promise<Enrollment[]> {
    const result = await apiGetWithMeta<Enrollment[]>('/enrollments', { params: { per_page: 200, filter } })
    return result.data
  },

  /** Status isn't editable here — see changeStatus() below, the one path that also logs history. */
  update: (id: number, input: { enrolled_at: string; start_study_on?: string }) => apiPut<Enrollment>(`/enrollments/${id}`, input),
  /** Class > Students > Note: save many students' notes at once (an empty note clears it). */
  /** Class > Students > Export Excel: the given enrollments in this order; `labels` are the headers/gender words in the shown language. */
  exportExcel: (ids: number[], labels: Record<string, string>, title: string | null, filename: string) => {
    const query = new URLSearchParams({ ids: ids.join(',') })
    if (title) query.set('title', title)
    for (const [key, value] of Object.entries(labels)) query.set(`labels[${key}]`, value)
    return apiDownload(`/enrollment-export?${query.toString()}`, filename)
  },
  saveNotes: (notes: { enrollment_id: number; note: string | null }[]) => apiPut<{ saved: number }>('/enrollment-notes', { notes }),
  /** Class > Students > Responsible Staff: the active staff to pick from. */
  responsibleStaffOptions: () => apiGet<ResponsibleStaffOption[]>('/enrollment-responsible-staff/staff'),
  /** One staff for all the given students from `from_date` (an open earlier period ends the day before). */
  assignResponsibleStaff: (input: { enrollment_ids: number[]; staff_id: number; from_date: string; to_date: string | null }) =>
    apiPost<{ saved: number }>('/enrollment-responsible-staff', input),
  /** Class > Students > Change status: one status for all the given students (already in it, or dropped = skipped). */
  bulkChangeStatus: (input: { enrollment_ids: number[]; status: EnrollmentStatus; reason?: string | null; effective_date?: string | null; start_study_on?: string | null }) =>
    apiPost<BulkStatusResult>('/enrollment-status', input),
  remove: (id: number) => apiDelete(`/enrollments/${id}`),

  enrollInPackage: (input: EnrollmentPackageInput) => apiPost<Enrollment>('/enrollments/package', input),
  /** Enrollments > Add students to class: many students into a company class, no invoices. All or nothing; errors come back per row as students.{i}.student_id / students.{i}.table_id. */
  enrollClassBatch: (input: { class_id: number; course_package_id: number; enrolled_at: string; start_study_on?: string; students: { student_id: number; table_id: number | null }[] }) =>
    apiPost<Enrollment[]>('/enrollments/class-batch', input),
  cancel: (id: number, reason: string) => apiPost<Enrollment>(`/enrollments/${id}/cancel`, { reason }),

  /**
   * Omitting `course_package_id` (or passing the enrollment's current one)
   * moves only the class/room — always allowed. Passing a *different*
   * package also changes the course, which the backend refuses once
   * anything has been paid (see Enrollment.is_paid).
   */
  transfer: (id: number, input: { class_id: number; table_id?: number | null; course_package_id?: number | null; fee_type?: FeeType | null }) =>
    apiPost<Enrollment>(`/enrollments/${id}/transfer`, input),

  /** Reseats a student within their current class only — see ChangeEnrollmentTableRequest on the backend for why this can never touch class/course. */
  changeTable: (id: number, tableId: number | null) => apiPatch<Enrollment>(`/enrollments/${id}/table`, { table_id: tableId }),

  changeStatus: (id: number, input: { status: EnrollmentStatus; reason?: string | null; effective_date?: string | null; start_study_on?: string | null; close_invoices?: CloseInvoice[] }) =>
    apiPost<Enrollment>(`/enrollments/${id}/status`, input),

  statusHistory: (id: number) =>
    apiGetWithMeta<EnrollmentStatusHistoryEntry[]>(`/enrollments/${id}/status-history`).then((r) => r.data),

  transferHistory: (id: number) =>
    apiGetWithMeta<EnrollmentTransferHistoryEntry[]>(`/enrollments/${id}/transfer-history`).then((r) => r.data),
}
