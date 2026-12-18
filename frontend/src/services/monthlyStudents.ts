import { apiDelete, apiGetWithMeta, apiPost, apiPut } from '@/services/http'

/** Invoices > Monthly students (backend: MonthlyStudentController). */
export interface MonthlyCourseAssignment {
  id: number
  course_package: { id: number; name: string } | null
  start_date: string
  /** null = still studying it. */
  end_date: string | null
  note: string | null
}

export interface MonthlyStudent {
  enrollment_id: number
  student: { id: number; student_code: string | null; name: string; phone: string | null }
  /** The course they enrolled (and pay) for, and their class. */
  course: string | null
  class: string | null
  study_start: string | null
  /** The assignment studied today, if any. */
  current_assignment_id: number | null
  assignments: MonthlyCourseAssignment[]
}

export interface MonthlyCourseInput {
  course_package_id: number
  start_date: string
  end_date: string | null
  note: string | null
}

export const monthlyStudentsService = {
  async list(): Promise<{ rows: MonthlyStudent[]; courses: { id: number; name: string }[] }> {
    const result = await apiGetWithMeta<MonthlyStudent[]>('/monthly-students')
    const meta = (result.meta ?? {}) as { courses?: { id: number; name: string }[] }
    return { rows: result.data, courses: meta.courses ?? [] }
  },
  create: (enrollmentId: number, input: MonthlyCourseInput) =>
    apiPost<MonthlyCourseAssignment>(`/monthly-students/${enrollmentId}/courses`, input),
  update: (id: number, input: MonthlyCourseInput) => apiPut<MonthlyCourseAssignment>(`/monthly-student-courses/${id}`, input),
  remove: (id: number) => apiDelete(`/monthly-student-courses/${id}`),
}
