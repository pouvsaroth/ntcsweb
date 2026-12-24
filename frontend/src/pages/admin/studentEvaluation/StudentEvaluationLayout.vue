<script setup lang="ts">
import { computed } from 'vue'

import RouteTabBar from '@/components/ui/RouteTabBar.vue'
import { studentEvaluationTabs } from '@/router/studentEvaluationTabs'
import { useAuthStore } from '@/stores/auth'

/**
 * Student evaluation — one sidebar link, each section a tab rendered into
 * the <RouterView> below as a child route (see router/admin.ts). A round's
 * results open under Rounds, so the tab bar stays.
 */
const auth = useAuthStore()

const tabs = computed(() => studentEvaluationTabs.filter((tab) => auth.can(tab.permission)))
</script>

<template>
  <div>
    <RouteTabBar :tabs="tabs" />

    <RouterView :key="$route.path" />
  </div>
</template>
