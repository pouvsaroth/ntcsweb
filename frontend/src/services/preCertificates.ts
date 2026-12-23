import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import { apiDelete, apiGetWithMeta, apiPost, apiPut } from '@/services/http'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'
import type { CertificateMention } from '@/utils/certificate'

/**
 * Examination > Pre Certificate — see backend PreCertificateController.
 * A certificate with its details typed by hand (not from Exams / Grades),
 * printed on the certificate designs like the Certificate tab.
 */
export interface PreCertificate {
  id: number
  student: {
    id: number
    student_code: string
    name: string
    english_name: string | null
    gender: string | null
    date_of_birth: string | null
    photo_url: string | null
  } | null
  book: { id: number; title: string } | null
  course: string | null
  exam_date: string
  mention: CertificateMention
  score: string | null
  academic_year: { id: number; name: string } | null
  file_code: string | null
  note: string | null
  temporary_issued_date: string | null
  issued_date: string | null
  issued_remark: string | null
}

export interface PreCertificateInput {
  student_id: number
  book_id: number | null
  course: string | null
  exam_date: string
  mention: CertificateMention
  score: number | null
  academic_year_id: number | null
  file_code: string | null
  note: string | null
}

export interface PreCertificateFilters {
  academic_year_id: string
  issued: '' | 'no'
}

const clean = (values: Record<string, unknown>) =>
  Object.fromEntries(Object.entries(values).filter(([, v]) => v !== '' && v !== null && v !== undefined)) as Record<string, string>

export const preCertificatesService = {
  async list(query: PaginatedQuery): Promise<PaginatedResult<PreCertificate>> {
    const result = await apiGetWithMeta<PreCertificate[]>('/pre-certificates', {
      params: { page: query.page, per_page: query.per_page, ...clean({ search: query.search, ...query.filter }) },
    })
    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta }
  },
  save: (id: number | null, input: PreCertificateInput) =>
    id === null ? apiPost<PreCertificate>('/pre-certificates', input) : apiPut<PreCertificate>(`/pre-certificates/${id}`, input),
  remove: (id: number) => apiDelete(`/pre-certificates/${id}`),
  markIssued: (ids: number[], issuedDate: string, remark: string | null, temporary = false) =>
    apiPost<PreCertificate[]>('/pre-certificates/issued', { ids, issued_date: issuedDate, remark, temporary }),
}
