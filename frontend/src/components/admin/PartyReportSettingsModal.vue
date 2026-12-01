<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import { partyReportService, type PartyReportSettings } from '@/services/partyReport'
import { ApiRequestError } from '@/types/api'

/** What the party's official documents say at the top, and who signs the summary. */
const props = defineProps<{ modelValue: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>()

const { t } = useI18n()

const FIELDS = ['party_name', 'motto', 'candidate_ref', 'agent_ref', 'approver_name'] as const
const form = ref<Record<(typeof FIELDS)[number], string>>({ party_name: '', motto: '', candidate_ref: '', agent_ref: '', approver_name: '' })
const ready = ref(false)
const saving = ref(false)
const error = ref<string | null>(null)

watch(
  () => props.modelValue,
  async (open) => {
    if (!open) return
    // Saving before the saved values are in would blank them.
    ready.value = false
    error.value = null
    try {
      const saved = await partyReportService.settings()
      for (const field of FIELDS) form.value[field] = saved[field] ?? ''
      ready.value = true
    } catch (e) {
      error.value = e instanceof ApiRequestError ? e.message : t('admin.partyReport.loadFailed')
    }
  },
)

async function save() {
  if (!ready.value || saving.value) return
  saving.value = true
  error.value = null
  try {
    await partyReportService.saveSettings(Object.fromEntries(FIELDS.map((field) => [field, form.value[field].trim() || null])) as unknown as PartyReportSettings)
    emit('update:modelValue', false)
  } catch (e) {
    error.value = e instanceof ApiRequestError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : t('admin.communeMembers.saveFailed')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" :title="t('admin.partyReport.heading')" @update:model-value="emit('update:modelValue', $event)">
    <form class="space-y-4" @submit.prevent="save">
      <BaseAlert v-if="error" variant="danger">{{ error }}</BaseAlert>
      <p class="text-sm text-neutral-500">{{ t('admin.partyReport.headingHint') }}</p>
      <BaseInput
        v-for="field in FIELDS"
        :key="field"
        v-model="form[field]"
        :disabled="!ready"
        :label="t(`admin.partyReport.fields.${field}`)"
        :hint="field === 'party_name' ? t('admin.partyReport.partyNameHint') : undefined"
      />
      <button type="submit" class="hidden" />
    </form>
    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.cancel') }}</BaseButton>
      <BaseButton :loading="saving" :disabled="!ready" @click="save">{{ t('admin.communeMembers.save') }}</BaseButton>
    </template>
  </BaseModal>
</template>
