/**
 * The tabs of E-Approvals > Approval Flow, in display order — shared by the
 * tab bar (components/admin/ApprovalFlowTabs.vue), the `/admin/approval-flow`
 * redirect to the first tab this account can open, and Settings > Roles (a
 * Show box per tab). Each tab has its own View permission.
 */
export interface ApprovalFlowTab {
  to: string
  labelKey: string
  permission: string
}

export const approvalFlowTabs: ApprovalFlowTab[] = [
  { to: '/admin/approval-flow/groups', labelKey: 'adminNav.items.approvalGroups', permission: 'approval-groups.view' },
  { to: '/admin/approval-flow/settings', labelKey: 'adminNav.items.flowSetting', permission: 'approval-flows.view' },
]
