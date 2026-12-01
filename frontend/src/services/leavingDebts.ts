import { apiGet } from '@/services/http'
import type { EnrollmentStatus } from '@/services/enrollments'
import type { StudentStatus } from '@/services/students'
import { formatMoney } from '@/utils/currency'

/** What students who leave still owe (backend: LeavingDebts). */
export interface OwedInvoice {
  id: number
  invoice_number: string
  invoice_date: string | null
  currency: 'USD' | 'KHR'
  balance: number
}

export interface UnpaidInvoice extends OwedInvoice {
  paid_amount: number
  /** `enrollment_ids`: the open enrollments it pays for (empty = all ended); null = not a course. */
  covers: { name: string; enrollment_ids: number[] | null }[]
}

/** An invoice not to collect, with the balance that was shown — the server refuses it when that has changed. */
export interface CloseInvoice {
  id: number
  balance: number
}

export interface LeftOwingStudent {
  id: number
  name: string
  student_code: string
  phone: string | null
  guardians: { name: string | null; phone: string }[]
  status: StudentStatus
  /** Still in another course, or back in this one. */
  studying: boolean
  /** The unpaid courses they left, newest first. Empty when they left the school owing something else. */
  left: { id: number; course: string | null; class: string | null; status: EnrollmentStatus; date: string | null; reason: string | null }[]
  invoices: OwedInvoice[]
}

export const leavingDebtsService = {
  list: () => apiGet<LeftOwingStudent[]>('/left-owing'),
  unpaid: (studentId: number) => apiGet<UnpaidInvoice[]>(`/students/${studentId}/unpaid-invoices`),
}

/** "$20.00 + 40,000 ៛": each currency on its own, never added together. */
export function owedText(invoices: OwedInvoice[]): string {
  const totals = new Map<OwedInvoice['currency'], number>()
  for (const invoice of invoices) totals.set(invoice.currency, (totals.get(invoice.currency) ?? 0) + invoice.balance)
  return [...totals].map(([currency, amount]) => formatMoney(amount, currency)).join(' + ')
}
