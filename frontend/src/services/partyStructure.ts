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
  /** Current members in chart order (empty for a per-branch box — see branch_count). */
  members: { name: string; role: PartyMemberRole; title: string | null }[]
  /** Current members, every branch together. */
  member_count: number
  /** Per-branch box: how many branches have a current member. */
  branch_count: number
}

export type PartyMemberRole = 'head' | 'deputy' | 'member'
export const PARTY_MEMBER_ROLES: PartyMemberRole[] = ['head', 'deputy', 'member']

/** One HRM staff member in a box (for a per-branch box, in one branch). */
export interface PartyUnitMember {
  id: number
  party_unit_id: number
  branch: { id: number; code: string | null; name: string } | null
  staff: { id: number; name: string; employee_code: string | null; phone: string | null; photo_url: string | null } | null
  role: PartyMemberRole
  title: string | null
  /** yyyy-mm-dd */
  started_on: string | null
  ended_on: string | null
  /** No end date, or one not passed yet. */
  current: boolean
  sort_order: number
  remark: string | null
}

export interface PartyUnitMemberInput {
  party_unit_id: number
  party_branch_id: number | null
  staff_id: number
  role: PartyMemberRole
  title: string | null
  started_on: string | null
  ended_on: string | null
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
  /** With a branch: boxes that repeat per branch list that branch's members. */
  list: (branchId: number | null = null) => apiGet<PartyUnit[]>('/party-units', { params: { branch_id: branchId ?? undefined } }),
  create: (input: PartyUnitInput) => apiPost<{ id: number; units: PartyUnit[] }>('/party-units', input),
  update: (id: number, input: PartyUnitInput) => apiPut<{ id: number; units: PartyUnit[] }>(`/party-units/${id}`, input),
  remove: (id: number) => apiDelete(`/party-units/${id}`),
  /** Fills an empty structure with the party's chart (Annex 4). */
  sample: () => apiPost<PartyUnit[]>('/party-units/sample'),

  members: (unitId: number, branchId: number | null) =>
    apiGet<PartyUnitMember[]>('/party-unit-members', { params: { unit_id: unitId, branch_id: branchId ?? undefined } }),
  addMember: (input: PartyUnitMemberInput) => apiPost<PartyUnitMember>('/party-unit-members', input),
  updateMember: (id: number, input: PartyUnitMemberInput) => apiPut<PartyUnitMember>(`/party-unit-members/${id}`, input),
  removeMember: (id: number) => apiDelete(`/party-unit-members/${id}`),
  /** Every active HRM staff member, party candidates and agents too. */
  staffOptions: () => apiGet<{ id: number; name: string; employee_code: string | null }[]>('/party-unit-members/staff-options'),
  /** Every active party branch. */
  branchOptions: () => apiGet<{ id: number; code: string | null; name: string; level: string }[]>('/party-unit-members/branch-options'),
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
