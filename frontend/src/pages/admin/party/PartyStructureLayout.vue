<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import RouteTabBar from '@/components/ui/RouteTabBar.vue'
import { partyStructureTabs } from '@/router/partyStructureTabs'
import { useAuthStore } from '@/stores/auth'

/**
 * Political Party > Party Structure — one sidebar link; Chart and Structure
 * are tabs rendered into the <RouterView> below as child routes (see
 * router/admin.ts). The tab bar is left out of prints.
 */
const { t } = useI18n()
const auth = useAuthStore()

const tabs = computed(() => partyStructureTabs.filter((tab) => auth.can(tab.permission)))
</script>

<template>
  <div>
    <div class="mb-4 print:hidden">
      <h1 class="text-xl font-semibold text-neutral-900">{{ t('adminNav.items.partyStructure') }}</h1>
      <p class="mt-1 text-sm text-neutral-500">{{ t('admin.partyStructure.subtitle') }}</p>
    </div>
    <div class="print:hidden">
      <RouteTabBar :tabs="tabs" />
    </div>

    <RouterView />
  </div>
</template>
