<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import PartyChartBox from '@/components/admin/PartyChartBox.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import { buildPartyTree, partyStructureService, type PartyUnit } from '@/services/partyStructure'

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

onMounted(async () => {
  try {
    units.value = await partyStructureService.list()
  } catch {
    error.value = t('admin.partyStructure.loadFailed')
  } finally {
    loading.value = false
  }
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
