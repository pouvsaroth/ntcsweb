<script setup lang="ts">
import { computed } from 'vue'

import RouteTabBar from '@/components/ui/RouteTabBar.vue'
import { fundReportTabs } from '@/router/fundReportTabs'
import { useAuthStore } from '@/stores/auth'

/**
 * Fund > Funds — one sidebar link, one tab bar: Funds (the list) first, then
 * Summary, Money in & out, Providers by month and Unpaid duty. Each tab is a
 * child route rendered into the <RouterView> below (see router/admin.ts);
 * the report tabs keep their /admin/fund-reports/* paths, so a role's hidden
 * tabs (Settings > Roles) still apply. The tab bar is left out of prints.
 */
const auth = useAuthStore()

const fundsTab = { to: '/admin/funds', labelKey: 'adminNav.items.funds' }
// Funds first, then the report tabs in their own order (only they can be hidden per role).
const tabs = computed(() => [fundsTab, ...auth.orderTabs(fundReportTabs.filter((tab) => auth.can(tab.permission)))])
</script>

<template>
  <div>
    <div class="print:hidden">
      <RouteTabBar :tabs="tabs" />
    </div>

    <RouterView />
  </div>
</template>
