import { apiGet, apiGetWithMeta, apiPost } from '@/services/http'
import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'

export interface MonthlyInvoiceStudent {
  id: number
  student_code: string
  name: string
}

export interface MonthlyInvoice {
  id: number
  student?: MonthlyInvoiceStudent
  course: string | null
  class: string | null
  start_date: string | null
  end_date: string | null
  status: string
  monthly_invoices_count: number
  next_payment_date: string | null
  /** The most recent monthly invoice actually issued for this enrollment — null only if none has been issued yet, which shouldn't happen for a row that appears here at all. */
  latest_invoice_id: number | null
  latest_invoice_number: string | null
}

export interface MonthlyPaymentDetails {
  student: { id: number | null; name: string | null; student_code: string | null }
  course: string | null
  class: string | null
  start_date: string | null
  invoices: {
    id: number
    invoice_number: string
    /** Which month this bills (1, 2, …); null for a cancelled / void invoice, which doesn't count. */
    month: number | null
    invoice_date: string | null
    due_date: string | null
    period_from: string | null
    period_to: string | null
    status: string
    currency: 'USD' | 'KHR'
    total: number
    discount: number
    paid: number
    balance: number
    payments: { id: number; payment_number: string; payment_date: string | null; amount: number; currency: 'USD' | 'KHR'; payment_method: string; status: string }[]
  }[]
  totals: Record<string, { total: number; paid: number; balance: number }>
}

export const monthlyInvoicesService = {
  async list(query: PaginatedQuery): Promise<PaginatedResult<MonthlyInvoice>> {
    const result = await apiGetWithMeta<MonthlyInvoice[]>('/monthly-invoices', {
      params: { page: query.page, per_page: query.per_page, sort: query.sort, filter: query.filter },
    })

    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta }
  },

  /** One student's monthly invoices with their payments (backend MonthlyInvoiceController::payments). */
  payments: (enrollmentId: number) => apiGet<MonthlyPaymentDetails>(`/monthly-invoices/${enrollmentId}/payments`),

  /** "Next invoice": next month's invoice for each ticked student (backend MonthlyNextInvoiceService). */
  next: (enrollmentIds: number[]) =>
    apiPost<{
      created: { enrollment_id: number; invoice_id: number; invoice_number: string; due_date: string | null }[]
      failed: { enrollment_id: number; student: string | null; message: string }[]
    }>('/monthly-invoices/next', { enrollment_ids: enrollmentIds }),
}
