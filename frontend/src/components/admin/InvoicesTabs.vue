<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { useAuthStore } from '@/stores/auth'

/**
 * Shared tab bar between the "Invoice" list and the "Monthly Invoice"
 * billing-schedule view — mirrors ExaminationTabs.vue / ProgramsTabs.vue /
 * StudyBuildingTabs.vue.
 */
const { t } = useI18n()
const route = useRoute()

const auth = useAuthStore()
const tabs = [
  { to: '/admin/invoices', labelKey: 'admin.invoices.title' },
  { to: '/admin/invoices/monthly', labelKey: 'admin.invoices.monthlyTab' },
  { to: '/admin/invoices/monthly-students', labelKey: 'admin.monthlyStudents.title', permission: 'invoices.view' },
  { to: '/admin/invoices/left-owing', labelKey: 'admin.leftOwing.title', permission: 'invoices.view' },
  { to: '/admin/invoices/discount-codes', labelKey: 'admin.discountCodes.tab', permission: 'discount-codes.view' },
  { to: '/admin/invoices/discount-students', labelKey: 'admin.discountStudents.tab', permission: 'discount-codes.view' },
]
</script>

<template>
  <div class="mb-6 border-b border-neutral-200">
    <nav class="-mb-px flex gap-x-6 overflow-x-auto [scrollbar-width:none] sm:flex-wrap sm:gap-y-1 sm:overflow-visible [&::-webkit-scrollbar]:hidden">
      <RouterLink
        v-for="tab in auth.orderTabs(tabs).filter((tab) => auth.tabInBar(tab.to) && (!tab.permission || auth.can(tab.permission)))"
        :key="tab.to"
        :to="tab.to"
        class="whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium"
        :class="
          route.path === tab.to
            ? 'border-primary-600 text-primary-700'
            : 'border-transparent text-neutral-500 hover:border-neutral-300 hover:text-neutral-700'
        "
      >
        {{ t(tab.labelKey) }}
      </RouterLink>
    </nav>
  </div>
</template>
