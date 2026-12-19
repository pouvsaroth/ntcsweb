/**
 * The report tabs of Fund > Funds, in display order, after the Funds list tab —
 * shared by the tab bar (FundsLayout.vue), the `/admin/fund-reports` redirect
 * to the first tab this account can open, and Settings > Roles (a Show box per
 * tab; the paths are the hide-tab.fund-reports.* marks, so they never change).
 */
export interface FundReportTab {
  to: string
  labelKey: string
  permission: string
}

export const fundReportTabs: FundReportTab[] = [
  { to: '/admin/fund-reports/summary', labelKey: 'admin.fundReports.tabs.summary', permission: 'funds.view' },
  { to: '/admin/fund-reports/money-in-out', labelKey: 'admin.fundReports.tabs.moneyInOut', permission: 'funds.view' },
  { to: '/admin/fund-reports/providers-by-month', labelKey: 'admin.fundReports.tabs.byMonth', permission: 'funds.view' },
  { to: '/admin/fund-reports/unpaid-duty', labelKey: 'admin.fundReports.tabs.unpaidDuty', permission: 'funds.view' },
]
