<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import RouteTabBar from '@/components/ui/RouteTabBar.vue'
import { partyStockTabs } from '@/router/partyStockTabs'
import { useAuthStore } from '@/stores/auth'

/**
 * Political Party > Gift stock — one sidebar link; Stock and Received &
 * issued are tabs rendered into the <RouterView> below as child routes.
 */
const { t } = useI18n()
const auth = useAuthStore()

const tabs = computed(() => partyStockTabs.filter((tab) => auth.can(tab.permission)))
</script>

<template>
  <div>
    <div class="mb-4 print:hidden">
      <h1 class="text-xl font-semibold text-neutral-900">{{ t('adminNav.items.partyStock') }}</h1>
      <p class="mt-1 text-sm text-neutral-500">{{ t('admin.partyStock.subtitle') }}</p>
    </div>
    <div class="print:hidden">
      <RouteTabBar :tabs="tabs" />
    </div>

    <RouterView />
  </div>
</template>
