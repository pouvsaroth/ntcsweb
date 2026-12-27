import { apiDelete, apiDownload, apiGet, apiGetWithMeta, apiPost, apiPut } from '@/services/http'
import type { CloseInvoice } from '@/services/leavingDebts'
import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'

export interface StudentGuardian {
  id?: number
  guardian_name: string
  guardian_type: string
  address: string
  phone: string
  email: string
  remark: string
}

export interface StudentEducation {
  id?: number
  school_name: string
  address: string
  start_date: string
  end_date: string
  skill: string
  detail: string
}

/** Students > Guardians / Education history tabs: which rows the tab is about. */
export type StudentDetailKind = 'guardians' | 'educations'
/** One guardian or school to save; blank optional fields go as null. */
export type StudentDetailInput = Record<string, string | null>

export type StudentStatus = 'active' | 'graduated' | 'withdrawn' | 'inactive' | 'transferred'

export interface Student {
  id: number
  student_code: string
  first_name: string
  last_name: string
  full_name: string
  english_name: string | null
  date_of_birth: string | null
  gender: string | null
  email: string | null
  phone: string | null
  house_no: string | null
  street_no: string | null
  village_code: string | null
  other_address: string | null
  /** Village, Commune, District, Province — resolved server-side from village_code; absent on create/update responses (present on list/show). */
  address?: string | null
  facebook: string | null
  telegram: string | null
  photo_url: string | null
  enrollment_date: string | null
  status: StudentStatus
  /** Present on the list endpoint. */
  guardians_count?: number
  educations_count?: number
  /** Present on `show`/`create`/`update`; absent (not empty) on the list endpoint. */
  guardians?: StudentGuardian[]
  educations?: StudentEducation[]
  created_at: string
  /** Marketing > Referrals. */
  referred_by_student_id?: number | null
  referred_by?: { id: number; name: string; student_code: string | null } | null
}

export interface StudentInput {
  /** Omitted on update when the admin isn't replacing the photo. */
  photo?: File
  first_name: string
  last_name: string
  english_name: string
  date_of_birth: string
  gender: string
  email: string
  phone: string
  house_no: string
  street_no: string
  village_code: string
  other_address: string
  facebook: string
  telegram: string
  enrollment_date: string
  status: StudentStatus
  /** Marketing > Referrals: the student who brought this one ('' = none). Left out = unchanged. */
  referred_by_student_id?: string
  guardians: StudentGuardian[]
  educations: StudentEducation[]
}

/**
 * Nested arrays travel as bracket-notation FormData keys
 * (`guardians[0][guardian_name]`, ...), which PHP parses back into the same
 * nested array shape automatically — same technique as aboutPage.ts.
 */
function toFormData(input: StudentInput, methodOverride?: 'PUT'): FormData {
  const form = new FormData()

  if (input.photo) form.append('photo', input.photo)
  form.append('first_name', input.first_name)
  form.append('last_name', input.last_name)
  if (input.english_name) form.append('english_name', input.english_name)
  if (input.date_of_birth) form.append('date_of_birth', input.date_of_birth)
  if (input.gender) form.append('gender', input.gender)
  if (input.email) form.append('email', input.email)
  if (input.phone) form.append('phone', input.phone)
  if (input.house_no) form.append('house_no', input.house_no)
  if (input.street_no) form.append('street_no', input.street_no)
  if (input.village_code) form.append('village_code', input.village_code)
  if (input.other_address) form.append('other_address', input.other_address)
  if (input.facebook) form.append('facebook', input.facebook)
  if (input.telegram) form.append('telegram', input.telegram)
  if (input.enrollment_date) form.append('enrollment_date', input.enrollment_date)
  form.append('status', input.status)
  if (input.referred_by_student_id !== undefined) form.append('referred_by_student_id', input.referred_by_student_id)

  input.guardians.forEach((guardian, index) => {
    form.append(`guardians[${index}][guardian_name]`, guardian.guardian_name)
    form.append(`guardians[${index}][guardian_type]`, guardian.guardian_type)
    if (guardian.address) form.append(`guardians[${index}][address]`, guardian.address)
    form.append(`guardians[${index}][phone]`, guardian.phone)
    if (guardian.email) form.append(`guardians[${index}][email]`, guardian.email)
    if (guardian.remark) form.append(`guardians[${index}][remark]`, guardian.remark)
  })

  input.educations.forEach((education, index) => {
    form.append(`educations[${index}][school_name]`, education.school_name)
    form.append(`educations[${index}][address]`, education.address)
    form.append(`educations[${index}][start_date]`, education.start_date)
    if (education.end_date) form.append(`educations[${index}][end_date]`, education.end_date)
    form.append(`educations[${index}][skill]`, education.skill)
    form.append(`educations[${index}][detail]`, education.detail)
  })

  if (methodOverride) form.append('_method', methodOverride)

  return form
}

/** Students > Student record (docs/academics/student-record.md). */
export interface StudentRecord {
  student: {
    id: number
    student_code: string | null
    name: string
    english_name: string | null
    gender: string | null
    date_of_birth: string | null
    phone: string | null
    email: string | null
    status: StudentStatus | 'pending'
    enrollment_date: string | null
    guardians: { name: string; type: string | null; phone: string | null; email: string | null; address: string | null }[]
  }
  classes: {
    enrollment_id: number
    enrollments_code: string | null
    class_id: number
    class: string | null
    grade_level: string | null
    academic_year: string | null
    course: string | null
    status: string
    enrolled_at: string | null
    subjects: { subject: string | null; score: number; exam_date: string | null }[]
    average: number | null
    attendance_rate: number | null
    absent_days: number
    promotion: { result: string; to_class: string | null; at: string | null } | null
  }[]
  status_history: { from: string | null; to: string; date: string | null; reason: string | null; to_school: string | null }[]
  transfers: { kind: 'class' | 'school'; date: string | null; from: string | null; to: string | null; reason: string | null }[]
}

export const studentRecordService = {
  get: (id: number) => apiGet<StudentRecord>(`/students/${id}/record`),
  changeStatus: (id: number, input: { status: StudentStatus; effective_date: string; reason: string | null; to_school: string | null; end_classes: boolean; close_invoices?: CloseInvoice[] }) =>
    apiPost<{ status: StudentStatus; ended_classes: number }>(`/students/${id}/status`, input),
  assignToClass: (classId: number, studentIds: number[]) => apiPost<{ added: number; skipped: number }>(`/classes/${classId}/assign-students`, { student_ids: studentIds }),
}

/** Parent portal login of a guardian (Students > a student > Guardians). */
export interface ParentLogin {
  id: number
  name: string
  phone: string | null
  email: string | null
  status: string
  /** How many children this login sees (siblings share one login). */
  children_count: number
  last_login_at: string | null
  /** Also a staff login: its password is reset in Settings > Users. */
  staff_login: boolean
}

export interface ParentAccessOverview {
  guardians: { id: number; name: string; type: string | null; phone: string | null; email: string | null; can_give: boolean; parent: ParentLogin | null }[]
  /** Logins linked to the student that no guardian phone matches any more. */
  others: ParentLogin[]
}

export const parentAccessService = {
  overview: (studentId: number) => apiGet<ParentAccessOverview>(`/students/${studentId}/parent-access`),
  give: (studentId: number, guardianId: number) =>
    apiPost<{ parent: ParentLogin; temporary_password: string | null; new_login: boolean; children: number }>(`/students/${studentId}/parent-access`, { guardian_id: guardianId }),
  remove: (studentId: number, userId: number) => apiDelete(`/students/${studentId}/parent-access/${userId}`),
  resetPassword: (studentId: number, userId: number) => apiPost<{ temporary_password: string }>(`/students/${studentId}/parent-access/${userId}/reset-password`),
}

/** Columns the Students > Export can include, in display order (No. is always first). */
export const studyingExportColumns = [
  'code', 'name', 'english_name', 'gender', 'date_of_birth', 'phone', 'class', 'course', 'enrolled_at', 'address', 'guardian',
] as const
export type StudyingExportColumn = (typeof studyingExportColumns)[number]

/** Students studying in a class now — see StudyingStudentsController. */
export interface StudyingStudentsList {
  columns: StudyingExportColumn[]
  total: number
  female: number
  rows: Partial<Record<StudyingExportColumn, string>>[]
}

export interface StudyingStudentsQuery {
  columns: string
  search?: string
  class_id?: string
  academic_year_id?: string
}

/** Drops blank filters so they aren't sent as empty strings. */
function studyingParams(query: StudyingStudentsQuery): Record<string, string> {
  return Object.fromEntries(Object.entries(query).filter(([, v]) => v !== undefined && v !== '')) as Record<string, string>
}

export const studentsService = {
  studying: (query: StudyingStudentsQuery) =>
    apiGetWithMeta<StudyingStudentsList>('/studying-students', { params: studyingParams(query) }).then((r) => r.data),
  downloadStudying: (format: 'excel' | 'pdf', query: StudyingStudentsQuery, filename: string) =>
    apiDownload(`/studying-students/${format}?${new URLSearchParams(studyingParams(query)).toString()}`, filename),
  /**
   * `page`/`per_page` are optional here (unlike usePaginatedResource's own
   * PaginatedQuery) so a simple one-off search — e.g. EnrollmentPackageForm's
   * student picker, which doesn't paginate at all — doesn't have to invent
   * values for fields it has no use for.
   */
  async list(query: Partial<PaginatedQuery> = {}): Promise<PaginatedResult<Student>> {
    const result = await apiGetWithMeta<Student[]>('/students', {
      params: { page: query.page, per_page: query.per_page, search: query.search, sort: query.sort, filter: query.filter },
    })

    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta }
  },

  /** Students studying in a class now, each with its guardians or schools (an empty list when none). */
  async listStudying(kind: StudentDetailKind, query: PaginatedQuery): Promise<PaginatedResult<Student>> {
    const result = await apiGetWithMeta<Student[]>('/students', {
      params: { page: query.page, per_page: query.per_page, search: query.search, sort: query.sort, filter: { studying: 1 }, include: kind },
    })

    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta }
  },
  addDetail: (kind: StudentDetailKind, studentId: number, input: StudentDetailInput) => apiPost(`/students/${studentId}/${kind}`, input),
  updateDetail: (kind: StudentDetailKind, studentId: number, id: number, input: StudentDetailInput) => apiPut(`/students/${studentId}/${kind}/${id}`, input),
  removeDetail: (kind: StudentDetailKind, studentId: number, id: number) => apiDelete(`/students/${studentId}/${kind}/${id}`),

  get: (id: number) => apiGetWithMeta<Student>(`/students/${id}`).then((r) => r.data),

  create: (input: StudentInput) => apiPost<Student>('/students', toFormData(input)),

  update: (id: number, input: StudentInput) => apiPost<Student>(`/students/${id}`, toFormData(input, 'PUT')),

  /**
   * A narrower sibling of update() for callers that only ever touch a
   * handful of profile fields (e.g. the Exam Application form) and have no
   * guardians/educations/status on hand — sends only the fields given
   * instead of forcing the full StudentInput shape. UpdateStudentRequest on
   * the backend already treats every field here as optional/"sometimes", so
   * omitting a key leaves it untouched, exactly like update() omitting
   * guardians/educations does.
   */
  updatePartial: (id: number, input: Partial<Pick<StudentInput, 'photo' | 'first_name' | 'last_name' | 'english_name' | 'gender' | 'date_of_birth' | 'phone' | 'village_code'>>) => {
    const form = new FormData()
    if (input.photo) form.append('photo', input.photo)
    if (input.first_name !== undefined) form.append('first_name', input.first_name)
    if (input.last_name !== undefined) form.append('last_name', input.last_name)
    if (input.english_name) form.append('english_name', input.english_name)
    if (input.gender) form.append('gender', input.gender)
    if (input.date_of_birth) form.append('date_of_birth', input.date_of_birth)
    if (input.phone) form.append('phone', input.phone)
    if (input.village_code) form.append('village_code', input.village_code)
    form.append('_method', 'PUT')
    return apiPost<Student>(`/students/${id}`, form)
  },
}
