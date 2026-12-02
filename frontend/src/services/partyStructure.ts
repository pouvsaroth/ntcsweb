import { apiDelete, apiGet, apiPost, apiPut } from '@/services/http'

/**
 * Political Party > Party Structure: the boxes of the party's chart, sent
 * flat — see backend PartyUnitController. `in_branch`: this box or one above
 * it is per branch, so it repeats for every party branch.
 */
export type PartyUnitKind = 'person' | 'body' | 'department' | 'group'
export type PartyUnitPlacement = 'below' | 'side'

export interface PartyUnit {
  id: number
  parent_id: number | null
  name_km: string
  name_en: string | null
  kind: PartyUnitKind
  placement: PartyUnitPlacement
  per_branch: boolean
  in_branch: boolean
  sort_order: number
  remark: string | null
}

export interface PartyUnitInput {
  parent_id: number | null
  name_km: string
  name_en: string | null
  kind: PartyUnitKind
  placement: PartyUnitPlacement
  per_branch: boolean
  sort_order: number
  remark: string | null
}

/** A box with the boxes drawn under it and beside it, in order. */
export interface PartyUnitNode {
  unit: PartyUnit
  below: PartyUnitNode[]
  side: PartyUnitNode[]
}

export const PARTY_UNIT_KINDS: PartyUnitKind[] = ['body', 'person', 'department', 'group']

export const partyStructureService = {
  list: () => apiGet<PartyUnit[]>('/party-units'),
  create: (input: PartyUnitInput) => apiPost<{ id: number; units: PartyUnit[] }>('/party-units', input),
  update: (id: number, input: PartyUnitInput) => apiPut<{ id: number; units: PartyUnit[] }>(`/party-units/${id}`, input),
  remove: (id: number) => apiDelete(`/party-units/${id}`),
  /** Fills an empty structure with the party's chart (Annex 4). */
  sample: () => apiPost<PartyUnit[]>('/party-units/sample'),
}

/** The flat list as trees (roots in order). A box whose parent is missing becomes a root. */
export function buildPartyTree(units: PartyUnit[]): PartyUnitNode[] {
  const nodes = new Map<number, PartyUnitNode>(units.map((unit) => [unit.id, { unit, below: [], side: [] }]))
  const roots: PartyUnitNode[] = []
  const ordered = [...units].sort((a, b) => a.sort_order - b.sort_order || a.id - b.id)
  for (const unit of ordered) {
    const node = nodes.get(unit.id)!
    const parent = unit.parent_id !== null ? nodes.get(unit.parent_id) : undefined
    if (!parent) roots.push(node)
    else if (unit.placement === 'side') parent.side.push(node)
    else parent.below.push(node)
  }
  return roots
}

/** The box's name in the reader's language: Khmer for km, else English when there is one. */
export function partyUnitName(unit: PartyUnit, locale: string): string {
  return locale === 'km' ? unit.name_km : unit.name_en || unit.name_km
}
