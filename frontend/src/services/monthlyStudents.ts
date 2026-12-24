import { apiGet, apiPost } from '@/services/http'

/** A monthly student who just finished a course and could go on to a new one (backend MonthlyStudentController::continuable). */
export interface ContinuableStudent {
  enrollment_id: number
  enrollments_code: string | null
  student: { id: number; name: string; student_code: string | null }
  course: string | null
  course_package_id: number | null
  class: string | null
  /** The courses of the class's program to choose from. */
  courses: { id: number; name: string }[]
}

export const monthlyStudentsService = {
  continuable: (ids: { enrollment_ids?: number[]; exam_application_ids?: number[] }) =>
    apiGet<ContinuableStudent[]>('/monthly-students/continuable', { params: ids }),
  continue: (items: { enrollment_id: number; course_package_id: number; start_on: string }[]) =>
    apiPost<{ enrollment_id: number; enrollments_code: string; continues_enrollment_id: number; course: string | null }[]>('/monthly-students/continue', { items }),

}
