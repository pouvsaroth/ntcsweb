<script setup lang="ts">
import { computed } from 'vue'

import RouteTabBar from '@/components/ui/RouteTabBar.vue'
import { partyPeopleTabs } from '@/router/partyPeopleTabs'
import { useAuthStore } from '@/stores/auth'

/**
 * Political Party > Candidates & Agents — one sidebar link; Summary,
 * Candidates and Agents are tabs rendered into the <RouterView> below as child routes (see
 * router/admin.ts).
 */
const auth = useAuthStore()

const tabs = computed(() => partyPeopleTabs.filter((tab) => auth.can(tab.permission)))
</script>

<template>
  <div>
    <div class="print:hidden">
      <RouteTabBar :tabs="tabs" />
    </div>

    <RouterView />
  </div>
</template>
