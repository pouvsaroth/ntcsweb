import { apiGet, apiGetBlob, apiPut } from '@/services/http'
import type { PlacePick } from '@/services/partyBranches'
import type { PlaceBrief } from '@/services/partyLocations'

/** Political Party > Candidates & Agents, Summary: counts per place for an election year. */
export interface PartyCounts {
  seats: number
  full: number
  full_women: number
  reserve: number
  reserve_women: number
  agents: number
  agents_women: number
  /** Full candidates still missing, added up commune by commune. */
  shortage: number
}

export type PartySummaryRow = PartyCounts & { place: PlaceBrief }

export interface PartySummary {
  election_year: number
  place: PlaceBrief | null
  /** What each row is. */
  level: 'province' | 'district' | 'commune'
  rows: PartySummaryRow[]
  totals: PartyCounts
}

export const PARTY_LEVELS = ['province', 'district', 'commune'] as const
export type PartyLevel = (typeof PARTY_LEVELS)[number]
export type PartyPeopleCounts = Omit<PartyCounts, 'seats' | 'shortage'>

export type PartyChartRow = PartyPeopleCounts & {
  place: PlaceBrief
  /** The places it is in, nearest first. */
  within: PlaceBrief[]
}

/** Political Party > Dashboard: candidates and agents at every level; only places with someone, most people first. */
export interface PartyDashboard {
  election_year: number
  /** Years with candidates or agents, newest first. */
  years: number[]
  place: PlaceBrief | null
  totals: PartyPeopleCounts
  levels: Record<PartyLevel, PartyChartRow[]>
}

/** The heading, reference codes and signer of the official documents. */
export interface PartyReportSettings {
  party_name: string | null
  motto: string | null
  candidate_ref: string | null
  agent_ref: string | null
  approver_name: string | null
}

export const PARTY_DOCUMENTS = ['all', 'summary', 'candidates', 'agents'] as const
export type PartyDocumentKind = (typeof PARTY_DOCUMENTS)[number]
export type PartyDocumentFormat = 'xlsx' | 'pdf' | 'png'

export interface PartyExport {
  year: number
  place: PlacePick
  /** The communes ticked in the grid; empty = the whole pick. */
  communeIds: number[]
  document: PartyDocumentKind
  papers: boolean
}

const placeParams = (place: PlacePick) => ({ province_id: place.province_id || undefined, district_id: place.district_id || undefined, commune_id: place.commune_id || undefined })

export const partyReportService = {
  /** @param year null = the newest year with candidates or agents */
  dashboard: (year: number | null, place: PlacePick) =>
    apiGet<PartyDashboard>('/party-report/dashboard', { params: { election_year: year ?? undefined, ...placeParams(place) } }),
  summary: (year: number, place: PlacePick) =>
    apiGet<PartySummary>('/party-report/summary', {
      params: { election_year: year, ...placeParams(place) },
    }),
  /** One document for the picked district, or only its picked or ticked communes. */
  export(format: PartyDocumentFormat, { year, place, communeIds, document, papers }: PartyExport, onProgress?: (fraction: number) => void): Promise<Blob> {
    const query = new URLSearchParams({ format, document, election_year: String(year), district_id: place.district_id, papers: papers ? '1' : '0' })
    if (place.commune_id) query.set('commune_id', place.commune_id)
    for (const id of communeIds) query.append('commune_ids[]', String(id))
    return apiGetBlob(`/party-report/export?${query}`, onProgress)
  },
  settings: () => apiGet<PartyReportSettings>('/party-report/settings'),
  saveSettings: (settings: PartyReportSettings) => apiPut<PartyReportSettings>('/party-report/settings', settings),
}
