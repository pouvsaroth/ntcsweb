import { apiDelete, apiGet, apiGetWithMeta, apiPostWithMeta } from '@/services/http'
import type { PaginatedQuery } from '@/composables/usePaginatedResource'
import type { CommuneMember, CommuneMemberInput, MemberStaffOption } from '@/services/communeMembers'
import type { PlaceBrief } from '@/services/partyLocations'
import { papersService } from '@/services/partyPapers'
import type { LengthAwarePaginationMeta, PaginatedResult } from '@/types/api'

/**
 * Political Party > Candidates & Agents, Agents: a polling and counting
 * agent in a commune, at an election office, for an election year. Like a
 * candidate's row, without the list type, No. and education.
 */
export type PartyAgent = Omit<CommuneMember, 'role' | 'position' | 'education'>

export type PartyAgentInput = Omit<CommuneMemberInput, 'role' | 'position' | 'education'>

export interface AgentSummary {
  election_year: number
  place: PlaceBrief | null
  total: number
  women: number
  /** Different election offices with an agent. */
  offices: number
  communes: number
}

/** Each agent's papers, by the row's id (shared with their candidate row in the same year). */
export const agentPapersService = papersService('/party-agents')

export const partyAgentsService = {
  /** Years with candidates or agents, newest first. */
  years: () => apiGet<number[]>('/party-agents/years'),
  async list(query: PaginatedQuery): Promise<PaginatedResult<PartyAgent> & { summary: AgentSummary }> {
    const result = await apiGetWithMeta<PartyAgent[]>('/party-agents', {
      params: { page: query.page, per_page: query.per_page, search: query.search, ...query.filter },
    })
    return { data: result.data, pagination: result.meta?.pagination as LengthAwarePaginationMeta, summary: result.meta?.summary as AgentSummary }
  },
  staffOptions: (year: number) => apiGet<MemberStaffOption[]>('/party-agents/staff-options', { params: { election_year: year } }),
  /** Saves the row; returns its id, and the first password when a login was made (shown once). */
  async save(id: number | null, input: PartyAgentInput): Promise<{ id: number; password: string | null }> {
    const result = id === null
      ? await apiPostWithMeta<PartyAgent>('/party-agents', input)
      : await apiPostWithMeta<PartyAgent>(`/party-agents/${id}`, { ...input, _method: 'PUT' })
    return { id: result.data.id, password: (result.meta?.temporary_password as string) ?? null }
  },
  remove: (id: number) => apiDelete(`/party-agents/${id}`),
}
