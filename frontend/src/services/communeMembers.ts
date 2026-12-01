import { apiDelete, apiDownload, apiGet, apiGetWithMeta, apiPost, apiPostWithMeta } from '@/services/http'
import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import type { PlaceBrief } from '@/services/partyLocations'
import { papersService, type PaperType } from '@/services/partyPapers'
import type { PartyRole } from '@/services/positions'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'

export type MemberRole = 'full' | 'reserve'

/** Political Party > Candidates & Agents, Candidates: an HRM staff member on a commune's full or reserve list for an election year. */
export interface CommuneMember {
  id: number
  election_year: number
  province: PlaceBrief | null
  district: PlaceBrief | null
  commune: PlaceBrief | null
  village: PlaceBrief | null
  role: MemberRole
  /** No. in the commune's full or reserve list (1, 2, …). */
  position: number
  /** The village picked in the commune, or the one `address` names. */
  village_id: number | null
  /** Its Khmer name, or what an imported file says. */
  address: string | null
  /** When they became a party member, yyyy-mm-dd. */
  joined_on: string | null
  /** Election office where they vote. */
  office_code: string | null
  education: string | null
  remark: string | null
  /** The papers received for this election year. */
  papers: PaperType[]
  /** From the staff record (an employee's is edited in HRM > Staff only). */
  staff: {
    id: number
    employee_code: string | null
    name: string
    first_name: string | null
    last_name: string | null
    other_name: string | null
    gender: string | null
    /** yyyy-mm-dd */
    date_of_birth: string | null
    national_id: string | null
    phone: string | null
    position: string | null
    /** Set for a candidate / agent who is not an employee: editable here. */
    party_role: PartyRole | null
    has_login: boolean
    village: { name_km: string; name_latin: string } | null
    photo_url: string | null
    /** No longer working (left, suspended or deleted). */
    left: boolean
  } | null
}

/** A new person, or changes to a party person already on the row. */
export interface PartyPersonInput {
  first_name: string
  last_name: string
  gender: string | null
  date_of_birth: string | null
  national_id: string | null
  phone: string | null
  /** Make a login with the phone number (needs staff.create). */
  create_login: boolean
}

export interface CommuneMemberInput {
  election_year: number
  commune_id: number
  /** Left out for a new person. */
  staff_id?: number
  person?: PartyPersonInput
  role: MemberRole
  /** null = at the end of the list. */
  position: number | null
  village_id: number | null
  /** Kept only when there is no village. */
  address: string | null
  /** yyyy-mm-dd */
  joined_on: string | null
  office_code: string | null
  education: string | null
  remark: string | null
}

/** The pick's counts: full members vs the communes' council seats (Election offices). */
export interface MemberSummary {
  election_year: number
  place: PlaceBrief | null
  full: number
  reserve: number
  communes: number
  seats: number
  communes_with_seats: number
}

/** A working staff member to pick, and where they already are on the list in the year (`role` only for candidates). */
export interface MemberStaffOption {
  id: number
  name: string
  employee_code: string | null
  gender: string | null
  phone: string | null
  taken: { member_id: number; role: MemberRole | null; commune: PlaceBrief | null } | null
}

export interface MemberImportProblem {
  sheet: string
  row: number
  message: string
}

/** Who a row of the file may be: someone in Staff (`staff:5`), or a candidate in the same file (`row:1-9`). */
export type MemberImportOption =
  | {
      value: string
      kind: 'staff'
      name: string
      employee_code: string | null
      date_of_birth: string | null
      phone: string | null
      position: string | null
      /** Where they already are on this list that year. */
      on: { commune: PlaceBrief | null; role: MemberRole | null } | null
    }
  | { value: string; kind: 'row'; name: string; sheet: string; row: number }

export interface MemberImportRow {
  key: string
  sheet: string
  row: number
  list: 'candidate' | 'agent'
  role: MemberRole | null
  name: string
  gender: string | null
  date_of_birth: string | null
  phone: string | null
  papers: string[]
  commune: PlaceBrief | null
  /** Found by employee code: nothing to choose. */
  fixed: boolean
  options: MemberImportOption[]
  /** The suggested option or 'new'; null = somebody has to choose. */
  choice: string | null
  /** The same name earlier on this list in the file. */
  repeats: { sheet: string; row: number } | null
}

export interface MemberImportPreview {
  token: string
  rows: MemberImportRow[]
  seats: { commune: PlaceBrief | null; seats: number; current: number | null }[]
  unknown_seats: string[]
  can_save_seats: boolean
  problems: MemberImportProblem[]
}

export interface MemberImportResult {
  added: number
  moved: number
  updated: number
  agents: number
  new_staff: number
  seats: number
  problems: MemberImportProblem[]
}

/** The year, place picks and role go as plain query params. */
const listParams = (query: PaginatedQuery) => ({ page: query.page, per_page: query.per_page, search: query.search, ...query.filter })

/** Each candidate's papers, by the row's id. */
export const candidatePapersService = papersService('/commune-members')

export const communeMembersService = {
  years: () => apiGet<number[]>('/commune-members/years'),
  async list(query: PaginatedQuery): Promise<PaginatedResult<CommuneMember> & { summary: MemberSummary }> {
    const result = await apiGetWithMeta<CommuneMember[]>('/commune-members', { params: listParams(query) })
    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta, summary: result.meta?.summary as MemberSummary }
  },
  staffOptions: (year: number) => apiGet<MemberStaffOption[]>('/commune-members/staff-options', { params: { election_year: year } }),
  /** Saves the row; returns its id, and the first password when a login was made (shown once). */
  async save(id: number | null, input: CommuneMemberInput): Promise<{ id: number; password: string | null }> {
    const result = id === null
      ? await apiPostWithMeta<CommuneMember>('/commune-members', input)
      : await apiPostWithMeta<CommuneMember>(`/commune-members/${id}`, { ...input, _method: 'PUT' })
    return { id: result.data.id, password: (result.meta?.temporary_password as string) ?? null }
  },
  remove: (id: number) => apiDelete(`/commune-members/${id}`),
  template: () => apiDownload('/commune-members/template', 'commune-members-template.xlsx'),
  /** What the file would save; saves nothing. */
  previewImport(year: number, file: File) {
    const form = new FormData()
    form.append('election_year', String(year))
    form.append('file', file)
    return apiPost<MemberImportPreview>('/commune-members/import/preview', form)
  },
  /** Saves a previewed file. `choices`: row key => the person picked. */
  importFile(year: number, file: File, token: string, choices: Record<string, string>, saveSeats: boolean) {
    const form = new FormData()
    form.append('election_year', String(year))
    form.append('file', file)
    form.append('token', token)
    form.append('choices', JSON.stringify(choices))
    form.append('save_seats', saveSeats ? '1' : '0')
    return apiPost<MemberImportResult>('/commune-members/import', form)
  },
}
