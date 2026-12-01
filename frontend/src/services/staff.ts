import { apiDelete, apiGetWithMeta, apiPost, apiPostWithMeta } from '@/services/http'
import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import type { Position } from '@/services/positions'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'

/** Mirrors Staff::STATUSES_MANAGEABLE on the backend — sourced from the STAFF_STATUS base-data lookup category, see LookupSelect. */
export type StaffStatus = 'active' | 'probation' | 'on_leave' | 'suspended' | 'resigned' | 'terminated' | 'retired'

export interface Staff {
  id: number
  employee_code: string
  first_name: string
  last_name: string
  full_name: string
  other_name: string | null
  gender: string | null
  date_of_birth: string | null
  birth_place: string | null
  national_id: string | null
  national_id_photo_url: string | null
  email: string | null
  /** null: saved without a login and without a phone. */
  phone: string | null
  house_no: string | null
  street_no: string | null
  village_code: string | null
  facebook: string | null
  telegram: string | null
  other_contact: string | null
  photo_url: string | null
  /** Printed on an invoice/receipt this staff member issues — see StaffForm.vue. */
  signature_url: string | null
  /** Their own bank KHQR, to pay their salary; only they can change it — see StaffBankQrController. */
  bank_qr_url: string | null
  /** Server-generated avatar fallback color — see StaffController::profileColorFor() on the backend. Never user-editable. */
  profile_color: string | null
  hire_date: string | null
  status: StaffStatus
  position: Position | null
  /** Where they sit in HRM > Organization Management — all optional. */
  branch_id: number | null
  department_id: number | null
  team_id: number | null
  job_grade_id: number | null
  job_level_id: number | null
  reports_to_staff_id: number | null
  branch?: { id: number; name: string } | null
  department?: { id: number; name: string } | null
  team?: { id: number; name: string } | null
  job_grade?: { id: number; name: string } | null
  job_level?: { id: number; name: string } | null
  reports_to?: { id: number; full_name: string; employee_code: string } | null
  user: { id: number; email: string | null; phone: string | null; status: string } | null
  created_at: string
}

export interface StaffInput {
  /** Omitted on update when the admin isn't replacing the photo. */
  photo?: File
  national_id_photo?: File
  signature?: File
  first_name: string
  last_name: string
  other_name: string
  gender: string
  date_of_birth: string
  birth_place: string
  national_id: string
  phone: string
  email: string
  house_no: string
  street_no: string
  village_code: string
  facebook: string
  telegram: string
  other_contact: string
  position_id: number | null
  hire_date: string
  status: StaffStatus
  /** Make a login (the phone is its sign-in and first password); ignored for someone who has one. */
  create_login: boolean
  branch_id: number | null
  department_id: number | null
  team_id: number | null
  job_grade_id: number | null
  job_level_id: number | null
  reports_to_staff_id: number | null
}

/** Always sent, empty when unset — so clearing one on edit really clears it (the backend turns '' into null). */
const ORGANIZATION_FIELDS = ['branch_id', 'department_id', 'team_id', 'job_grade_id', 'job_level_id', 'reports_to_staff_id'] as const

export interface StaffCreated {
  staff: Staff
  /** Shown once, right after the login is made; null when none was — see UserProvisioningService on the backend. */
  temporaryPassword: string | null
}

/**
 * Flat fields only (no nested arrays, unlike Student's guardians/educations)
 * — see students.ts's toFormData() for the bracket-notation technique this
 * would need if Staff ever grows a nested collection of its own.
 */
function toFormData(input: StaffInput, methodOverride?: 'PUT'): FormData {
  const form = new FormData()

  if (input.photo) form.append('photo', input.photo)
  if (input.national_id_photo) form.append('national_id_photo', input.national_id_photo)
  if (input.signature) form.append('signature', input.signature)

  form.append('first_name', input.first_name)
  form.append('last_name', input.last_name)
  if (input.other_name) form.append('other_name', input.other_name)
  if (input.gender) form.append('gender', input.gender)
  if (input.date_of_birth) form.append('date_of_birth', input.date_of_birth)
  if (input.birth_place) form.append('birth_place', input.birth_place)
  if (input.national_id) form.append('national_id', input.national_id)
  form.append('phone', input.phone)
  if (input.email) form.append('email', input.email)
  if (input.house_no) form.append('house_no', input.house_no)
  if (input.street_no) form.append('street_no', input.street_no)
  if (input.village_code) form.append('village_code', input.village_code)
  if (input.facebook) form.append('facebook', input.facebook)
  if (input.telegram) form.append('telegram', input.telegram)
  if (input.other_contact) form.append('other_contact', input.other_contact)
  if (input.position_id) form.append('position_id', String(input.position_id))
  if (input.hire_date) form.append('hire_date', input.hire_date)
  form.append('status', input.status)
  form.append('create_login', input.create_login ? '1' : '0')
  for (const field of ORGANIZATION_FIELDS) form.append(field, input[field] ? String(input[field]) : '')

  if (methodOverride) form.append('_method', methodOverride)

  return form
}

export const staffService = {
  async list(query: PaginatedQuery): Promise<PaginatedResult<Staff>> {
    const result = await apiGetWithMeta<Staff[]>('/staff', {
      params: { page: query.page, per_page: query.per_page, search: query.search, sort: query.sort, filter: query.filter },
    })

    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta }
  },

  get: (id: number) => apiGetWithMeta<Staff>(`/staff/${id}`).then((r) => r.data),

  /** Every active employee (not Political Party candidates / agents) matching a filter (e.g. a specific position) — for a select dropdown, mirrors every other module's listAll(). */
  async listAll(filter: Record<string, string | number> = {}, options: { excludeResigned?: boolean } = {}): Promise<Staff[]> {
    const params: Record<string, unknown> = { per_page: 200, employees_only: 1, filter: { status: 'active', ...filter } }
    if (options.excludeResigned) params.exclude_resigned = 1
    const result = await apiGetWithMeta<Staff[]>('/staff', { params })
    return result.data
  },

  async create(input: StaffInput): Promise<StaffCreated> {
    const result = await apiPostWithMeta<Staff>('/staff', toFormData(input))
    return { staff: result.data, temporaryPassword: (result.meta?.temporary_password as string) ?? null }
  },

  // File uploads can't ride a native PUT — same `_method` override trick as
  // studentsService.update().
  async update(id: number, input: StaffInput): Promise<StaffCreated> {
    const result = await apiPostWithMeta<Staff>(`/staff/${id}`, toFormData(input, 'PUT'))
    return { staff: result.data, temporaryPassword: (result.meta?.temporary_password as string) ?? null }
  },
  /** Only the signature (Staff list > Signature); every other field stays as it is. */
  uploadSignature: (id: number, file: File) => {
    const form = new FormData()
    form.append('signature', file)
    form.append('_method', 'PUT')
    return apiPost<Staff>(`/staff/${id}`, form)
  },

  remove: (id: number) => apiDelete(`/staff/${id}`),

  /** Their own bank KHQR — only the staff member themselves may call these. */
  uploadBankQr: (id: number, file: File) => {
    const form = new FormData()
    form.append('bank_qr', file)
    return apiPost<{ bank_qr_url: string | null }>(`/staff/${id}/bank-qr`, form)
  },
  removeBankQr: (id: number) => apiDelete(`/staff/${id}/bank-qr`),

  /** The tracked HR path — records who/why/when alongside the status change, see StaffStatusHistoryEntry. */
  changeStatus: (id: number, input: { status: StaffStatus; reason: string; requested_date: string; effective_date: string }) =>
    apiPost<Staff>(`/staff/${id}/status`, input),
}
