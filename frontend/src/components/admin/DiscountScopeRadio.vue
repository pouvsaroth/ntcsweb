<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import type { DiscountScope } from '@/services/discountCodes'

/**
 * Personal / General above a discount-code dropdown (Record payment,
 * enrollment): Personal lists only the codes the school gave this student,
 * General every main code.
 */
defineProps<{ modelValue: DiscountScope; name: string; disabled?: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: DiscountScope] }>()

const { t } = useI18n()
const options: { value: DiscountScope; labelKey: string }[] = [
  { value: 'personal', labelKey: 'admin.discountCodes.scopePersonal' },
  { value: 'general', labelKey: 'admin.discountCodes.scopeGeneral' },
]
</script>

<template>
  <div class="flex flex-wrap items-center gap-6">
    <label v-for="option in options" :key="option.value" class="flex items-center gap-2 text-sm text-neutral-700">
      <input
        type="radio"
        :name="name"
        :value="option.value"
        :checked="modelValue === option.value"
        :disabled="disabled"
        class="h-4 w-4 border-neutral-300 text-primary-600 focus:ring-primary-500"
        @change="emit('update:modelValue', option.value)"
      />
      {{ t(option.labelKey) }}
    </label>
  </div>
</template>
