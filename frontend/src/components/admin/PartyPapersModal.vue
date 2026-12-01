<script setup lang="ts">
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import { PAPER_MAX_BYTES, PAPER_MAX_FILES, type Paper, type PaperFile, type PapersService, type PaperType } from '@/services/partyPapers'
import { fileSize } from '@/services/partyDocuments'
import { useConfirmDialogStore } from '@/stores/confirmDialog'
import { ApiRequestError } from '@/types/api'

/**
 * A candidate's papers for their election year: tick what was received and
 * keep scans / photos (private). Every change is saved straight away.
 * Uploading ticks the paper; one with files can't be unticked.
 */
const props = defineProps<{
  modelValue: boolean
  /** Whose papers: the list row's id. */
  ownerId: number | null
  name: string
  service: PapersService
  canEdit: boolean
}>()
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; changed: [] }>()

const { t } = useI18n()
const confirmDialog = useConfirmDialogStore()

const papers = ref<Paper[]>([])
const loading = ref(false)
const busy = ref<PaperType | null>(null)
const error = ref<string | null>(null)

const message = (e: unknown, fallback: string) => (e instanceof ApiRequestError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : fallback)

watch(
  () => [props.modelValue, props.ownerId] as const,
  async ([open, id]) => {
    papers.value = []
    error.value = null
    if (!open || id === null) return
    loading.value = true
    try {
      const rows = await props.service.list(id)
      if (props.ownerId === id) papers.value = rows
    } catch (e) {
      error.value = message(e, t('admin.partyPapers.loadFailed'))
    } finally {
      loading.value = false
    }
  },
  { immediate: true },
)

/** Run a change on one paper, then show the papers as they are now. */
async function change(type: PaperType, run: (id: number) => Promise<Paper[]>) {
  const id = props.ownerId
  if (id === null || busy.value) return
  busy.value = type
  error.value = null
  try {
    const rows = await run(id)
    if (props.ownerId === id) papers.value = rows
    emit('changed')
  } catch (e) {
    error.value = message(e, t('admin.partyPapers.saveFailed'))
  } finally {
    busy.value = null
  }
}

async function tick(paper: Paper, event: Event) {
  const box = event.target as HTMLInputElement
  await change(paper.type, (id) => props.service.tick(id, paper.type, box.checked))
  // Show what was saved (a failed change puts the tick back).
  box.checked = papers.value.find((p) => p.type === paper.type)?.received ?? false
}

async function upload(paper: Paper, event: Event) {
  const input = event.target as HTMLInputElement
  const files = [...(input.files ?? [])]
  input.value = ''
  if (files.length === 0) return
  if (files.length > PAPER_MAX_FILES || files.some((f) => f.size > PAPER_MAX_BYTES)) {
    error.value = t('admin.partyPapers.tooBig')
    return
  }
  await change(paper.type, (id) => props.service.upload(id, paper.type, files))
}

async function removeFile(paper: Paper, file: PaperFile) {
  if (!(await confirmDialog.confirm({ message: t('admin.partyPapers.removeConfirm', { name: file.file_name }), danger: true }))) return
  await change(paper.type, (id) => props.service.removeFile(id, file.id))
}

async function download(file: PaperFile) {
  if (props.ownerId === null) return
  error.value = null
  try {
    await props.service.download(props.ownerId, file)
  } catch (e) {
    error.value = message(e, t('admin.partyPapers.loadFailed'))
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" :title="t('admin.partyPapers.titleFor', { name })" @update:model-value="emit('update:modelValue', $event)">
    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>
    <BaseSpinner v-if="loading" class="mx-auto" />
    <div v-else class="space-y-3">
      <p v-if="canEdit" class="text-xs text-neutral-500">{{ t('admin.partyPapers.hint') }}</p>
      <div v-for="paper in papers" :key="paper.type" class="rounded-lg border border-neutral-200 p-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <label class="flex items-center gap-2 text-sm font-medium text-neutral-900">
            <input
              type="checkbox"
              :checked="paper.received"
              :disabled="!canEdit || busy !== null || paper.files.length > 0"
              class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500 disabled:opacity-60"
              @change="tick(paper, $event)"
            />
            {{ t(`admin.partyPapers.types.${paper.type}`) }}
          </label>
          <label
            v-if="canEdit"
            class="cursor-pointer rounded-md text-sm font-medium text-primary-700 hover:text-primary-800 focus-within:ring-2 focus-within:ring-primary-200"
            :class="{ 'pointer-events-none opacity-50': busy !== null }"
          >
            {{ busy === paper.type ? t('admin.partyPapers.saving') : t('admin.partyPapers.upload') }}
            <input type="file" multiple accept=".pdf,image/jpeg,image/png,image/webp" :disabled="busy !== null" class="sr-only" @change="upload(paper, $event)" />
          </label>
        </div>
        <ul v-if="paper.files.length" class="mt-2 space-y-1 border-t border-neutral-100 pt-2">
          <li v-for="file in paper.files" :key="file.id" class="flex items-center justify-between gap-3 text-sm">
            <button type="button" class="min-w-0 truncate text-left text-primary-700 hover:underline" :title="file.file_name" @click="download(file)">{{ file.file_name }}</button>
            <span class="flex shrink-0 items-center gap-3">
              <span class="text-xs tabular-nums text-neutral-500">{{ fileSize(file.size) }}</span>
              <button v-if="canEdit" type="button" :disabled="busy !== null" class="text-xs font-medium text-danger-600 hover:text-red-700 disabled:opacity-50" @click="removeFile(paper, file)">{{ t('admin.partyPapers.remove') }}</button>
            </span>
          </li>
        </ul>
      </div>
    </div>
    <template #footer>
      <BaseButton variant="outline" @click="emit('update:modelValue', false)">{{ t('common.close') }}</BaseButton>
    </template>
  </BaseModal>
</template>
