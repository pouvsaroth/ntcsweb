/**
 * The tabs of Political Party > Gift stock, in display order — shared by the
 * tab bar (PartyStockLayout.vue), the menu link's redirect to the first tab
 * this account can open, and Settings > Roles (a Show box per tab).
 */
export interface PartyStockTab {
  to: string
  labelKey: string
  permission: string
}

export const partyStockTabs: PartyStockTab[] = [
  { to: '/admin/party/stock/items', labelKey: 'admin.partyStock.tabs.items', permission: 'party-stock.view' },
  { to: '/admin/party/stock/moves', labelKey: 'admin.partyStock.tabs.moves', permission: 'party-stock.view' },
]
