import { apiDelete, apiGet, apiPost, apiPut } from '@/services/http'

/**
 * Student evaluation: students rate the school, their teachers, their course
 * and the school's services in rounds the admin opens. Admin: forms,
 * services, rounds and results. Student: my evaluations. Teacher: my results
 * (closed rounds only, never names).
 */

export type EvaluationTarget = 'school' | 'teacher' | 'course' | 'service'
export type EvaluationQuestionType = 'rating' | 'choice' | 'text'
export type EvaluationRoundStatus = 'upcoming' | 'open' | 'closed'

export const EVALUATION_TARGETS: EvaluationTarget[] = ['school', 'teacher', 'course', 'service']

export interface EvaluationQuestion {
  id?: number
  target: EvaluationTarget
  section: string | null
  question: string
  type: EvaluationQuestionType
  options: string[]
  is_required: boolean
}

export interface EvaluationForm {
  id: number
  name: string
  description: string | null
  is_active: boolean
  rounds_count: number
  /** Students have answered a round using it: only name, description and the switch can change. */
  locked: boolean
  questions: EvaluationQuestion[]
}

export interface EvaluationFormInput {
  name: string
  description: string | null
  is_active: boolean
  questions?: EvaluationQuestion[]
}

export interface EvaluationService {
  id: number
  name: string
  description: string | null
  is_active: boolean
  sort_order: number
}

export interface EvaluationRound {
  id: number
  name: string
  student_evaluation_form_id: number
  form_name: string | null
  opens_on: string
  closes_on: string
  all_classes: boolean
  classes: { id: number; name: string }[]
  note: string | null
  status: EvaluationRoundStatus
  submitted: number
  eligible: number | null
}

export interface EvaluationRoundInput {
  name: string
  student_evaluation_form_id: number
  opens_on: string
  closes_on: string
  all_classes: boolean
  class_ids: number[]
  note: string | null
}

export interface EvaluationComment {
  text: string
  class_name: string | null
  /** Only with the "see names" permission. */
  student?: { id: number; name: string; code: string | null } | null
}

export interface EvaluationQuestionResult {
  id: number
  section: string | null
  question: string
  type: EvaluationQuestionType
  count: number
  average?: number | null
  /** 1..5 => how many gave that many stars. */
  stars?: Record<string, number>
  choices?: Record<string, number>
  comments?: EvaluationComment[]
}

export interface EvaluationTargetResult {
  /** null: the school. */
  id: number | null
  name: string | null
  responses: number
  average: number | null
  questions: EvaluationQuestionResult[]
}

export interface EvaluationPendingStudent {
  id: number
  name: string
  code: string | null
  phone: string | null
  classes: string[]
}

export interface EvaluationResults {
  round: { id: number; name: string; form_name: string; opens_on: string; closes_on: string }
  status: EvaluationRoundStatus
  responses: number
  eligible: number
  submitted: number
  with_names: boolean
  targets: Partial<Record<EvaluationTarget, EvaluationTargetResult[]>>
  /** Only with the "see names" permission. */
  pending?: EvaluationPendingStudent[]
}

export const studentEvaluationsService = {
  forms: () => apiGet<EvaluationForm[]>('/student-evaluation-forms'),
  createForm: (input: EvaluationFormInput) => apiPost<EvaluationForm>('/student-evaluation-forms', input),
  createDefaultForm: (locale: string) => apiPost<EvaluationForm>('/student-evaluation-forms/default', { locale }),
  updateForm: (id: number, input: EvaluationFormInput) => apiPut<EvaluationForm>(`/student-evaluation-forms/${id}`, input),
  removeForm: (id: number) => apiDelete(`/student-evaluation-forms/${id}`),

  services: () => apiGet<EvaluationService[]>('/student-evaluation-services'),
  createService: (input: Partial<EvaluationService>) => apiPost<EvaluationService>('/student-evaluation-services', input),
  updateService: (id: number, input: Partial<EvaluationService>) => apiPut<EvaluationService>(`/student-evaluation-services/${id}`, input),
  removeService: (id: number) => apiDelete(`/student-evaluation-services/${id}`),

  rounds: () => apiGet<EvaluationRound[]>('/student-evaluation-rounds'),
  classOptions: () => apiGet<{ id: number; name: string; status: string }[]>('/student-evaluation-rounds/class-options'),
  createRound: (input: EvaluationRoundInput) => apiPost<EvaluationRound>('/student-evaluation-rounds', input),
  updateRound: (id: number, input: EvaluationRoundInput) => apiPut<EvaluationRound>(`/student-evaluation-rounds/${id}`, input),
  removeRound: (id: number) => apiDelete(`/student-evaluation-rounds/${id}`),
  results: (id: number) => apiGet<EvaluationResults>(`/student-evaluation-rounds/${id}/results`),
}

// --- Student: my evaluations ------------------------------------------------

export interface MyEvaluationRound {
  id: number
  name: string
  opens_on: string
  closes_on: string
  status: EvaluationRoundStatus
  submitted_at: string | null
}

export interface MyEvaluationTargetOption {
  /** null: the school. */
  id: number | null
  name: string | null
  class_id: number | null
  class_name: string | null
  role?: 'teacher' | 'assistant'
}

export interface MyEvaluationSection {
  target: EvaluationTarget
  targets: MyEvaluationTargetOption[]
  questions: (Required<Pick<EvaluationQuestion, 'id'>> & Omit<EvaluationQuestion, 'id' | 'target'>)[]
}

export interface MyEvaluation extends MyEvaluationRound {
  description: string | null
  note: string | null
  /** Empty once sent. */
  sections: MyEvaluationSection[]
}

export interface MyEvaluationAnswer {
  question_id: number
  target_id: number | null
  rating?: number | null
  choice?: string | null
  text?: string | null
}

export const myEvaluationsService = {
  list: () => apiGet<MyEvaluationRound[]>('/my-evaluations'),
  get: (id: number) => apiGet<MyEvaluation>(`/my-evaluations/${id}`),
  submit: (id: number, answers: MyEvaluationAnswer[]) => apiPost<{ id: number; submitted_at: string }>(`/my-evaluations/${id}`, { answers }),
}

// --- Teacher: my results ------------------------------------------------------

export interface MyEvaluationResult {
  id: number
  name: string
  form_name: string
  opens_on: string
  closes_on: string
  responses: number
  average: number | null
  questions: EvaluationQuestionResult[]
}

export const myEvaluationResultsService = {
  list: () => apiGet<MyEvaluationResult[]>('/my-student-evaluation-results'),
}
