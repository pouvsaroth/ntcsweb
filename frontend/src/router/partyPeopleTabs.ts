/**
 * The tabs of Political Party > Candidates & Agents, in display order —
 * shared by the tab bar (PartyPeopleLayout.vue), the menu link's redirect to
 * the first tab this account can open, and Settings > Roles (a Show box per
 * tab). The menu keeps its old path: saved menu layouts use it.
 */
export interface PartyPeopleTab {
  to: string
  labelKey: string
  permission: string
}

export const partyPeopleTabs: PartyPeopleTab[] = [
  { to: '/admin/party/commune-members/summary', labelKey: 'admin.partyReport.title', permission: 'commune-members.view' },
  { to: '/admin/party/commune-members/candidates', labelKey: 'admin.partyAgents.tabs.candidates', permission: 'commune-members.view' },
  { to: '/admin/party/commune-members/agents', labelKey: 'admin.partyAgents.tabs.agents', permission: 'commune-members.view' },
]
