<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { fundProvidersService, type FundProvider, type FundProviderStaffOption } from '@/services/fundProviders'
import { ApiRequestError } from '@/types/api'

/**
 * Fund > Providers > Add from staff: pick a working staff member who is not a
 * provider yet. Their name, gender and phone come from the staff record (and
 * follow it); money in they already gave as staff moves under the provider.
 */
const props = defineProps<{ modelValue: boolean }>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [provider: FundProvider] }>()

const { t } = useI18n()

const staff = ref<FundProviderStaffOption[]>([])
const loadingStaff = ref(false)
const form = reactive({ staff_id: '', address: '', notes: '' })
const errors = ref<Record<string, string[]>>({})
const saveError = ref<string | null>(null)
const saving = ref(false)

const options = computed(() =>
  staff.value.map((s) => ({ value: String(s.id), label: s.employee_code ? `${s.name} · ${s.employee_code}` : s.name })),
)
const picked = computed(() => staff.value.find((s) => String(s.id) === form.staff_id) ?? null)

watch(
  () => props.modelValue,
  async (open) => {
    if (!open) return
    Object.assign(form, { staff_id: '', address: '', notes: '' })
    errors.value = {}
    saveError.value = null
    loadingStaff.value = true
    try {
      staff.value = await fundProvidersService.staffOptions()
    } catch (e) {
      saveError.value = e instanceof ApiRequestError ? e.message : t('admin.fundProviders.staffLoadFailed')
    } finally {
      loadingStaff.value = false
    }
  },
)

async function save() {
  if (!form.staff_id) return
  saving.value = true
  errors.value = {}
  saveError.value = null
  try {
    const saved = await fundProvidersService.createFromStaff({ staff_id: Number(form.staff_id), address: form.address || null, notes: form.notes || null })
    emit('saved', saved)
    emit('update:modelValue', false)
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else saveError.value = e instanceof ApiRequestError ? e.message : t('admin.fundProviders.saveFailed')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" :title="t('admin.fundProviders.addFromStaff')" @update:model-value="emit('update:modelValue', $event)">
    <form class="space-y-4" @submit.prevent="save">
      <BaseAlert v-if="saveError" variant="danger">{{ saveError }}</BaseAlert>
      <div v-if="loadingStaff" class="flex justify-center py-6"><BaseSpinner /></div>
      <template v-else>
        <SearchableSelect
          v-model="form.staff_id"
          :options="options"
          :label="t('admin.fundProviders.staff')"
          :placeholder="t('admin.fundProviders.pickStaff')"
          :error="errors.staff_id?.[0]"
          required
        />
        <p v-if="options.length === 0" class="text-sm text-neutral-500">{{ t('admin.fundProviders.noStaffLeft') }}</p>
        <p v-if="picked" class="rounded-lg bg-neutral-50 px-3 py-2 text-sm text-neutral-700">
          {{ [picked.name, picked.phone].filter(Boolean).join(' · ') }}
          <span class="mt-1 block text-xs text-neutral-500">{{ t('admin.fundProviders.fromStaffHint') }}</span>
        </p>
        <BaseInput v-model="form.address" :label="t('admin.fundProviders.address')" :error="errors.address?.[0]" />
        <BaseInput v-model="form.notes" :label="t('admin.fundProviders.notes')" :error="errors.notes?.[0]" />
      </template>
    </form>
    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
      <BaseButton :loading="saving" :disabled="!form.staff_id" @click="save">{{ t('common.save') }}</BaseButton>
    </template>
  </BaseModal>
</template>
