import { apiDelete, apiGet, apiGetWithMeta, apiPost, apiPut } from '@/services/http'
import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'

/** Fund > Providers: people (or companies) who give money to the funds. */
export interface FundProvider {
  id: number
  /** P00001 — given from the id when added. */
  code: string | null
  name: string
  /** A GENDER base data code, e.g. male / female. */
  gender: string | null
  phone: string | null
  address: string | null
  notes: string | null
  is_active: boolean
  /** Added from HRM > Staff: name, gender and phone follow the staff record. */
  staff_id: number | null
  employee_code?: string | null
  /** Money given so far per currency (on the list only). */
  given?: { USD: number; KHR: number }
  /** Duty provider: every period, and the ones that run this month. */
  duties?: FundProviderDuty[]
  current_duties?: FundProviderDuty[]
  created_at: string | null
}

/** A duty provider gives `amount` to one fund every month from `from_month` (YYYY-MM) until `to_month` (null = no end). */
export interface FundProviderDuty {
  id: number
  fund: { id: number; name: string; currency: 'USD' | 'KHR' } | null
  amount: number
  from_month: string
  to_month: string | null
  note: string | null
}

export interface FundProviderDutyInput {
  fund_id: number
  amount: number
  from_month: string
  to_month: string | null
  note: string | null
}

/** Add from staff: a working staff member who is not a provider yet. */
export interface FundProviderStaffOption {
  id: number
  name: string
  employee_code: string | null
  gender: string | null
  phone: string | null
}

export interface FundProviderInput {
  name: string
  gender: string
  phone: string
  address: string
  notes: string
  is_active: boolean
}

/** Blank boxes go up as null, not empty strings. */
const payload = (input: FundProviderInput) => ({
  ...input,
  gender: input.gender || null,
  phone: input.phone || null,
  address: input.address || null,
  notes: input.notes || null,
})

export const fundProvidersService = {
  async list(query: PaginatedQuery): Promise<PaginatedResult<FundProvider>> {
    const result = await apiGetWithMeta<FundProvider[]>('/fund-providers', {
      params: { page: query.page, per_page: query.per_page, search: query.search, sort: query.sort, filter: query.filter },
    })
    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta }
  },

  /** Every active provider — for the Money in pickers. */
  async listAll(): Promise<FundProvider[]> {
    const result = await apiGetWithMeta<FundProvider[]>('/fund-providers', { params: { per_page: 500, filter: { is_active: 'true' } } })
    return result.data
  },

  create: (input: FundProviderInput) => apiPost<FundProvider>('/fund-providers', payload(input)),
  /** Add from staff: name, gender and phone are taken from the staff record. */
  staffOptions: () => apiGet<FundProviderStaffOption[]>('/fund-providers/staff-options'),
  createFromStaff: (input: { staff_id: number; address: string | null; notes: string | null }) => apiPost<FundProvider>('/fund-providers', input),
  addDuty: (providerId: number, input: FundProviderDutyInput) => apiPost<FundProviderDuty>(`/fund-providers/${providerId}/duties`, input),
  updateDuty: (id: number, input: FundProviderDutyInput) => apiPut<FundProviderDuty>(`/fund-provider-duties/${id}`, input),
  removeDuty: (id: number) => apiDelete(`/fund-provider-duties/${id}`),
  update: (id: number, input: FundProviderInput) => apiPut<FundProvider>(`/fund-providers/${id}`, payload(input)),
  remove: (id: number) => apiDelete(`/fund-providers/${id}`),
}
