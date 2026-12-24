<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseBadge from '@/components/ui/BaseBadge.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import EditIconButton from '@/components/ui/EditIconButton.vue'
import { studentEvaluationsService, type EvaluationService } from '@/services/studentEvaluations'
import { useAuthStore } from '@/stores/auth'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'

/**
 * Student evaluation > Services: what students rate with the form's
 * "service" questions — Reception, Cashier, IT support ... Students rate
 * every active one. A service students have rated can only be turned off.
 */
const { t } = useI18n()
const auth = useAuthStore()
const confirmDialog = useConfirmDialogStore()
const canManage = computed(() => auth.can('student-evaluations.manage'))

const services = ref<EvaluationService[]>([])
const loading = ref(false)
const error = ref<string | null>(null)

async function load() {
  loading.value = true
  error.value = null
  try {
    services.value = await studentEvaluationsService.services()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.loadFailed')
  } finally {
    loading.value = false
  }
}

const formOpen = ref(false)
const editing = ref<EvaluationService | null>(null)
const form = reactive({ name: '', description: '', is_active: true, sort_order: '0' })
const errors = ref<Record<string, string[]>>({})
const saveError = ref<string | null>(null)
const saving = ref(false)

function open(service: EvaluationService | null) {
  editing.value = service
  form.name = service?.name ?? ''
  form.description = service?.description ?? ''
  form.is_active = service?.is_active ?? true
  form.sort_order = String(service?.sort_order ?? services.value.length)
  errors.value = {}
  saveError.value = null
  formOpen.value = true
}

async function save() {
  saving.value = true
  errors.value = {}
  saveError.value = null
  const input = { name: form.name, description: form.description.trim() || null, is_active: form.is_active, sort_order: Number(form.sort_order) || 0 }
  try {
    if (editing.value) await studentEvaluationsService.updateService(editing.value.id, input)
    else await studentEvaluationsService.createService(input)
    formOpen.value = false
    await load()
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) errors.value = e.errors
    else saveError.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.saveFailed')
  } finally {
    saving.value = false
  }
}

async function remove(service: EvaluationService) {
  if (!(await confirmDialog.confirm({ message: t('admin.studentEvaluation.deleteServiceConfirm', { name: service.name }), danger: true }))) return
  error.value = null
  try {
    await studentEvaluationsService.removeService(service.id)
    await load()
  } catch (e) {
    error.value = e instanceof ApiRequestError ? e.message : t('admin.studentEvaluation.deleteFailed')
  }
}

onMounted(load)
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
      <p class="text-sm text-neutral-500">{{ t('admin.studentEvaluation.servicesHint') }}</p>
      <BaseButton v-if="canManage" @click="open(null)">{{ t('admin.studentEvaluation.addService') }}</BaseButton>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <div v-if="loading" class="flex justify-center py-10"><BaseSpinner /></div>
    <p v-else-if="services.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 py-10 text-center text-sm text-neutral-500">{{ t('admin.studentEvaluation.noServices') }}</p>
    <div v-else class="overflow-hidden rounded-[--radius-card] border border-neutral-200 bg-white shadow-[--shadow-card]">
      <ul class="divide-y divide-neutral-100">
        <li v-for="service in services" :key="service.id" class="flex items-center justify-between gap-3 px-4 py-3">
          <div class="min-w-0">
            <p class="font-medium text-neutral-900">{{ service.name }}</p>
            <p v-if="service.description" class="text-xs text-neutral-500">{{ service.description }}</p>
          </div>
          <div class="flex shrink-0 items-center gap-3">
            <BaseBadge :variant="service.is_active ? 'success' : 'neutral'">{{ service.is_active ? t('admin.studentEvaluation.active') : t('admin.studentEvaluation.inactive') }}</BaseBadge>
            <EditIconButton v-if="canManage" @click="open(service)" />
            <button v-if="canManage" type="button" class="text-sm font-medium text-danger-600" @click="remove(service)">{{ t('admin.studentEvaluation.delete') }}</button>
          </div>
        </li>
      </ul>
    </div>

    <BaseModal v-model="formOpen" :title="editing ? t('admin.studentEvaluation.editService') : t('admin.studentEvaluation.addService')">
      <form class="space-y-4" @submit.prevent="save">
        <BaseAlert v-if="saveError" variant="danger">{{ saveError }}</BaseAlert>
        <BaseInput v-model="form.name" required :label="t('admin.studentEvaluation.serviceName')" :placeholder="t('admin.studentEvaluation.serviceNamePlaceholder')" :error="errors.name?.[0]" />
        <BaseInput v-model="form.description" :label="t('admin.studentEvaluation.serviceDescription')" :error="errors.description?.[0]" />
        <BaseInput v-model="form.sort_order" type="number" :label="t('admin.studentEvaluation.sortOrder')" :error="errors.sort_order?.[0]" />
        <label class="flex items-center gap-2 text-sm text-neutral-700">
          <input v-model="form.is_active" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
          {{ t('admin.studentEvaluation.active') }}
        </label>
      </form>
      <template #footer>
        <BaseButton variant="outline" @click="formOpen = false">{{ t('common.close') }}</BaseButton>
        <BaseButton :loading="saving" @click="save">{{ t('common.save') }}</BaseButton>
      </template>
    </BaseModal>
  </div>
</template>
