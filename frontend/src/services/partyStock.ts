import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import { apiDelete, apiDownload, apiGet, apiGetWithMeta, apiPost, apiPut } from '@/services/http'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'

/**
 * Political Party > Gift stock — see backend PartyStockController. Items are
 * counted in their unit; their stock is what came in minus what went out.
 */
export type StockMoveType = 'in' | 'out'

export interface StockItem {
  id: number
  name: string
  unit: string
  category: string | null
  note: string | null
  status: 'active' | 'inactive'
  in: number
  out: number
  balance: number
}

export type StockItemInput = Pick<StockItem, 'name' | 'unit' | 'category' | 'note' | 'status'> & {
  /** Adding only: what was received of it, recorded as a receipt. */
  received_quantity?: number | null
  received_on?: string | null
  received_staff_id?: number | null
  received_from?: string | null
  received_phone?: string | null
}

export interface StockMove {
  id: number
  type: StockMoveType
  moved_on: string
  staff_id: number | null
  person_name: string
  person_phone: string | null
  person_place: string | null
  purpose: string | null
  note: string | null
  lines: { item_id: number; item_name: string | null; unit: string | null; quantity: number; note: string | null }[]
}

export interface StockMoveInput {
  type: StockMoveType
  moved_on: string
  staff_id: number | null
  person_name: string | null
  person_phone: string | null
  person_place: string | null
  purpose: string | null
  note: string | null
  lines: { party_stock_item_id: number; quantity: number; note: string | null }[]
}

export interface StockCardRow {
  move_id: number
  moved_on: string
  type: StockMoveType
  person: string
  purpose: string | null
  in: number | null
  out: number | null
  balance: number
  note: string | null
}

export interface StockPerson {
  id: number
  name: string
  employee_code: string | null
  phone: string | null
  position: string | null
}

/** Filters of the Received & issued tab ('' = any). */
export interface StockMoveFilters {
  type: '' | StockMoveType
  date_from: string
  date_to: string
  item_id: string
  staff_id: string
}

const today = () => new Date().toISOString().slice(0, 10)
const clean = (params: Record<string, string | undefined>) =>
  Object.fromEntries(Object.entries(params).filter(([, v]) => v !== undefined && v !== '')) as Record<string, string>

export const partyStockService = {
  items: (params: { search?: string; status?: string } = {}) => apiGet<StockItem[]>('/party-stock/items', { params: clean(params) }),
  saveItem: (id: number | null, input: StockItemInput) => (id ? apiPut<StockItem>(`/party-stock/items/${id}`, input) : apiPost<StockItem>('/party-stock/items', input)),
  removeItem: (id: number) => apiDelete(`/party-stock/items/${id}`),
  card: (id: number) => apiGet<{ item: StockItem; rows: StockCardRow[] }>(`/party-stock/items/${id}/card`),
  itemsPdf: (params: { search?: string; status?: string }) =>
    apiDownload(`/party-stock/items/pdf?${new URLSearchParams(clean(params)).toString()}`, `party-stock-${today()}.pdf`),

  async moves(query: PaginatedQuery): Promise<PaginatedResult<StockMove>> {
    const result = await apiGetWithMeta<StockMove[]>('/party-stock/moves', {
      params: { page: query.page, per_page: query.per_page, ...clean({ search: query.search, ...query.filter }) },
    })
    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta }
  },
  saveMove: (input: StockMoveInput) => apiPost<StockMove>('/party-stock/moves', input),
  removeMove: (id: number) => apiDelete(`/party-stock/moves/${id}`),
  movesPdf: (filters: Partial<StockMoveFilters>, search: string) =>
    apiDownload(`/party-stock/moves/pdf?${new URLSearchParams(clean({ ...filters, search })).toString()}`, `party-stock-moves-${today()}.pdf`),

  people: () => apiGet<StockPerson[]>('/party-stock/people'),
}
