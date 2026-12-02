<script setup lang="ts">
import { computed } from 'vue'

import RouteTabBar from '@/components/ui/RouteTabBar.vue'
import { approvalFlowTabs } from '@/router/approvalFlowTabs'
import { useAuthStore } from '@/stores/auth'

/**
 * Tab bar of E-Approvals > Approval Flow: Groups and Flow Setting. Each tab
 * has its own View permission; a tab a role hid in Settings > Roles never
 * shows (RouteTabBar).
 */
const auth = useAuthStore()

const tabs = computed(() => approvalFlowTabs.filter((tab) => auth.can(tab.permission)))
</script>

<template>
  <div class="mb-6">
    <RouteTabBar :tabs="tabs" />
  </div>
</template>
