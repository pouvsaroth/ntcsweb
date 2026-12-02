<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import PartyChartBox from '@/components/admin/PartyChartBox.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { PARTY_MEMBER_ROLES, buildPartyTree, partyStructureService, type PartyUnit } from '@/services/partyStructure'
import { useImagePreviewStore } from '@/stores/imagePreview'
import { formatDate } from '@/utils/date'
import { renderPartyChart } from '@/utils/partyChartImage'
import { printImages } from '@/utils/printImage'

/**
 * Political Party > Party Structure > Chart: the boxes from the Structure tab
 * drawn as the party's org chart, in Khmer or English. Dashed boxes are per
 * branch (repeated for every party branch). Wide charts scroll sideways.
 */
const { t, locale } = useI18n()

const units = ref<PartyUnit[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const lang = ref<'km' | 'en'>(locale.value === 'km' ? 'km' : 'en')

const roots = computed(() => buildPartyTree(units.value))

// Fit: the whole chart shrunk to the box's width (never enlarged); 100%: real size, scroll sideways.
const fit = ref(true)
const frame = ref<HTMLElement | null>(null)
const content = ref<HTMLElement | null>(null)
const naturalWidth = ref(0)
const frameWidth = ref(0)
const zoom = computed(() => (fit.value && naturalWidth.value > 0 ? Math.max(0.3, Math.min(1, frameWidth.value / naturalWidth.value)) : 1))

function measure() {
  if (!frame.value || !content.value) return
  const style = getComputedStyle(frame.value)
  frameWidth.value = frame.value.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)
  // On-screen width / the zoom in use = the chart's real width.
  naturalWidth.value = content.value.getBoundingClientRect().width / zoom.value
}
const observer = new ResizeObserver(measure)
onBeforeUnmount(() => observer.disconnect())
watch(lang, () => nextTick(measure))
// At real size a wide chart opens on its middle (the top box), not its left edge.
watch(fit, (on) => {
  if (on) return
  void nextTick(() => {
    if (frame.value) frame.value.scrollLeft = (frame.value.scrollWidth - frame.value.clientWidth) / 2
  })
})

// One branch: boxes that repeat per branch show that branch's members ('' = names only in the other boxes).
const branchId = ref('')
const branches = ref<{ id: number; code: string | null; name: string; level: string }[]>([])
const branchOptions = computed(() => [
  { value: '', label: t('admin.partyStructure.allBranches') },
  ...branches.value.map((b) => ({ value: String(b.id), label: b.name, hint: [b.code, t(`admin.partyBranches.levelBranch.${b.level}`)].filter(Boolean).join(' · ') })),
])
const hasBranchBoxes = computed(() => units.value.some((u) => u.per_branch))
const branchName = computed(() => branches.value.find((b) => String(b.id) === branchId.value)?.name ?? null)

async function load() {
  error.value = null
  try {
    units.value = await partyStructureService.list(branchId.value ? Number(branchId.value) : null)
  } catch {
    error.value = t('admin.partyStructure.loadFailed')
  }
  await nextTick()
  measure()
}
watch(branchId, load)

// --- Image and Print / PDF: the chart drawn on a canvas (utils/partyChartImage.ts) ---
const exporting = ref<'image' | 'print' | null>(null)

async function chartImage(): Promise<Blob> {
  // The image's own words follow the chart's language (Khmer / English), not the screen's.
  const inLang = { locale: lang.value }
  const roles = Object.fromEntries(PARTY_MEMBER_ROLES.map((role) => [role, t(`admin.partyStructure.roles.${role}`, {}, inLang)]))
  return renderPartyChart({
    roots: roots.value,
    lang: lang.value,
    title: t('adminNav.items.partyStructure', {}, inLang),
    subtitle: [branchName.value, formatDate(new Date().toISOString().slice(0, 10))].filter(Boolean).join('  ·  '),
    labels: {
      roles,
      perBranch: t('admin.partyStructure.perBranch', {}, inLang),
      andMore: (count) => t('admin.partyStructure.andMore', { count }, inLang),
    },
  })
}

function fileName(): string {
  return `party-structure-${new Date().toISOString().slice(0, 10)}.png`
}

async function exportImage() {
  exporting.value = 'image'
  error.value = null
  try {
    useImagePreviewStore().show({ title: t('adminNav.items.partyStructure'), fileName: fileName(), blob: await chartImage() })
  } catch {
    error.value = t('admin.partyStructure.exportFailed')
  } finally {
    exporting.value = null
  }
}

/** The browser's print preview of the chart image — "Save as PDF" there gives the PDF. Landscape unless the chart is taller than wide. */
async function printChart() {
  exporting.value = 'print'
  error.value = null
  try {
    const blob = await chartImage()
    const bitmap = await createImageBitmap(blob)
    const landscape = bitmap.width >= bitmap.height
    bitmap.close()
    await printImages([blob], t('adminNav.items.partyStructure'), landscape ? 'A4 landscape' : 'A4 portrait')
  } catch {
    error.value = t('admin.partyStructure.exportFailed')
  } finally {
    exporting.value = null
  }
}

onMounted(async () => {
  try {
    units.value = await partyStructureService.list()
  } catch {
    error.value = t('admin.partyStructure.loadFailed')
  } finally {
    loading.value = false
  }
  if (hasBranchBoxes.value) branches.value = await partyStructureService.branchOptions().catch(() => [])
  await nextTick()
  measure()
  if (frame.value) observer.observe(frame.value)
})
</script>

<template>
  <div>
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
      <p class="text-sm text-neutral-500">{{ t('admin.partyStructure.chartHint') }}</p>
      <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex rounded-lg border border-neutral-300 p-0.5 text-sm">
          <button
            v-for="option in [true, false]"
            :key="String(option)"
            type="button"
            class="rounded-md px-3 py-1"
            :class="fit === option ? 'bg-primary-600 text-white' : 'text-neutral-600 hover:bg-neutral-100'"
            @click="fit = option"
          >
            {{ option ? t('admin.partyStructure.fit') : '100%' }}
          </button>
        </div>
        <div class="inline-flex rounded-lg border border-neutral-300 p-0.5 text-sm">
          <button
            v-for="option in ['km', 'en'] as const"
            :key="option"
            type="button"
            class="rounded-md px-3 py-1"
            :class="lang === option ? 'bg-primary-600 text-white' : 'text-neutral-600 hover:bg-neutral-100'"
            @click="lang = option"
          >
            {{ option === 'km' ? 'ខ្មែរ' : 'English' }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="roots.length" class="mb-4 flex flex-wrap items-end justify-between gap-3 print:hidden">
      <div v-if="hasBranchBoxes" class="w-full sm:w-80">
        <SearchableSelect v-model="branchId" :options="branchOptions" :label="t('admin.partyStructure.showBranch')" />
      </div>
      <span v-else />
      <div class="flex flex-wrap gap-2">
        <BaseButton variant="outline" :loading="exporting === 'image'" :disabled="exporting !== null" @click="exportImage">{{ t('admin.partyStructure.exportImage') }}</BaseButton>
        <BaseButton variant="outline" :loading="exporting === 'print'" :disabled="exporting !== null" @click="printChart">{{ t('admin.partyStructure.printPdf') }}</BaseButton>
      </div>
    </div>

    <BaseAlert v-if="error" variant="danger" class="mb-4">{{ error }}</BaseAlert>

    <div v-if="loading" class="flex justify-center py-12"><BaseSpinner /></div>

    <p v-else-if="roots.length === 0" class="rounded-[--radius-card] border border-dashed border-neutral-300 bg-white p-8 text-center text-sm text-neutral-600">
      {{ t('admin.partyStructure.chartEmpty') }}
    </p>

    <div v-else ref="frame" class="overflow-x-auto rounded-[--radius-card] border border-neutral-200 bg-white p-6 shadow-[--shadow-card]">
      <!-- zoom (not transform) so the shrunk chart also takes less room. -->
      <div ref="content" class="mx-auto flex w-max flex-col items-center gap-10" :style="{ zoom }">
        <PartyChartBox v-for="root in roots" :key="root.unit.id" :node="root" :lang="lang" />
      </div>
    </div>
  </div>
</template>
