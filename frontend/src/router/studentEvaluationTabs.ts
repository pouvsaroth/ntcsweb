/**
 * The tabs of Student evaluation, in display order — shared by the tab bar
 * (StudentEvaluationLayout.vue), the `/admin/student-evaluations` redirect
 * to the first tab this account can open, and Settings > Roles. My results
 * is self-service: any staff account (my-requests.view) sees what students
 * said about them as a teacher.
 */
export interface StudentEvaluationTab {
  to: string
  labelKey: string
  permission: string
}

export const studentEvaluationTabs: StudentEvaluationTab[] = [
  { to: '/admin/student-evaluations/rounds', labelKey: 'admin.studentEvaluation.tabs.rounds', permission: 'student-evaluations.view' },
  { to: '/admin/student-evaluations/forms', labelKey: 'admin.studentEvaluation.tabs.forms', permission: 'student-evaluations.view' },
  { to: '/admin/student-evaluations/services', labelKey: 'admin.studentEvaluation.tabs.services', permission: 'student-evaluations.view' },
  { to: '/admin/student-evaluations/my-results', labelKey: 'admin.studentEvaluation.tabs.myResults', permission: 'my-requests.view' },
]
