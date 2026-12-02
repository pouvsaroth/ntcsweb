/**
 * The tabs of Political Party > Party Structure, in display order — shared by
 * the tab bar (PartyStructureLayout.vue), the menu link's redirect to the
 * first tab this account can open, and Settings > Roles (a Show box per tab).
 */
export interface PartyStructureTab {
  to: string
  labelKey: string
  permission: string
}

export const partyStructureTabs: PartyStructureTab[] = [
  { to: '/admin/party/structure/chart', labelKey: 'admin.partyStructure.tabs.chart', permission: 'party-structure.view' },
  { to: '/admin/party/structure/boxes', labelKey: 'admin.partyStructure.tabs.boxes', permission: 'party-structure.view' },
]
