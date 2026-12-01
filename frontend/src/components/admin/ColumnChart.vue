<script setup lang="ts">
import { computed, ref, watch } from 'vue'

/**
 * Columns side by side for each place / group, on one axis of whole numbers
 * from 0: columns up to 24px with a 2px gap, a recessive grid, a legend, the
 * number on every column (compact from 1,000) and a tooltip with the full
 * numbers on hover, tap or keyboard focus. Many groups scroll sideways; the
 * axis stays. Plain HTML, so long Khmer names wrap. Callers also show the
 * numbers as a table.
 */
export interface ChartGroup {
  key: string | number
  label: string
  /** More about the group, in the tooltip. */
  detail?: string
  /** One per series, in order. */
  values: number[]
  /** More lines for the tooltip, one per series ('' = none). */
  notes?: string[]
}

const props = defineProps<{ groups: ChartGroup[]; series: { key: string; name: string }[]; chartLabel: string }>()

/** The first slots of the validated palette (see ProgressChart): a series keeps its colour. */
const COLOURS = ['#2a78d6', '#eb6834', '#1baf7a']
const PLOT = 220

const full = new Intl.NumberFormat('en')
const compact = new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 })

/** Up to 5 steps of 1, 2 or 5 (x 10, 100 ...), never parts of a person. */
const ticks = computed(() => {
  const highest = Math.max(1, ...props.groups.flatMap((g) => g.values))
  const rough = Math.max(1, highest / 5)
  const power = 10 ** Math.floor(Math.log10(rough))
  const step = [1, 2, 5, 10].map((n) => n * power).find((n) => n >= rough)!
  return Array.from({ length: Math.ceil(highest / step) + 1 }, (_, i) => i * step)
})
const top = computed(() => ticks.value[ticks.value.length - 1]!)
const height = (value: number) => (value === 0 ? 0 : Math.max(2, (value / top.value) * PLOT))

const root = ref<HTMLElement | null>(null)
const tip = ref<{ group: ChartGroup; column: HTMLElement; left: number } | null>(null)
/** Above the group, kept inside the chart (the tooltip is 224px wide). */
function place(column: HTMLElement): number {
  const box = root.value!.getBoundingClientRect()
  const at = column.getBoundingClientRect()
  return Math.max(112, Math.min(box.width - 112, at.left + at.width / 2 - box.left))
}
function show(group: ChartGroup, event: Event) {
  const column = event.currentTarget as HTMLElement
  if (root.value) tip.value = { group, column, left: place(column) }
}
/** Moves with its group: keyboard focus scrolls a group into view. */
function onScroll() {
  if (tip.value && root.value) tip.value.left = place(tip.value.column)
}
// Never left showing a group that is gone (other filters, fewer groups).
watch(() => props.groups, () => (tip.value = null))
const spoken = (group: ChartGroup) => `${group.label}: ${props.series.map((s, i) => `${s.name} ${full.format(group.values[i] ?? 0)}`).join(', ')}`
</script>

<template>
  <div>
    <ul v-if="series.length > 1" class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-neutral-600">
      <li v-for="(s, i) in series" :key="s.key" class="flex items-center gap-1.5">
        <span class="inline-block h-2.5 w-2.5 rounded-sm" :style="{ background: COLOURS[i] }" />{{ s.name }}
      </li>
    </ul>

    <div ref="root" class="relative flex" role="group" :aria-label="chartLabel">
      <!-- The axis; the top padding leaves room for the numbers on the columns. -->
      <div class="relative w-10 shrink-0 pt-6" aria-hidden="true">
        <div class="relative" :style="{ height: `${PLOT}px` }">
          <span
            v-for="tick in ticks"
            :key="tick"
            class="absolute right-2 translate-y-1/2 text-[11px] leading-none tabular-nums text-neutral-500"
            :style="{ bottom: `${(tick / top) * PLOT}px` }"
          >{{ top >= 10000 ? compact.format(tick) : full.format(tick) }}</span>
        </div>
      </div>

      <div class="min-w-0 flex-1 overflow-x-auto pb-1" @scroll="onScroll">
        <div class="relative flex min-w-full pt-6" :style="{ width: `${groups.length * 88}px` }">
          <div class="pointer-events-none absolute inset-x-0 top-6" :style="{ height: `${PLOT}px` }" aria-hidden="true">
            <div v-for="tick in ticks" :key="tick" class="absolute inset-x-0 h-px" :class="tick === 0 ? 'bg-neutral-300' : 'bg-neutral-100'" :style="{ bottom: `${(tick / top) * PLOT}px` }" />
          </div>
          <div
            v-for="group in groups"
            :key="group.key"
            role="img"
            tabindex="0"
            :aria-label="spoken(group)"
            class="group relative min-w-[88px] flex-1 rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary-300"
            @pointerenter="show(group, $event)"
            @pointerleave="tip = null"
            @focus="show(group, $event)"
            @blur="tip = null"
          >
            <div class="flex items-end justify-center gap-0.5" :style="{ height: `${PLOT}px` }">
              <div
                v-for="(s, i) in series"
                :key="s.key"
                class="relative w-6 rounded-t group-hover:brightness-110"
                :style="{ height: `${height(group.values[i] ?? 0)}px`, background: COLOURS[i] }"
              >
                <span class="absolute inset-x-0 bottom-full pb-1 text-center text-[10px] font-medium leading-none tabular-nums text-neutral-700">{{ compact.format(group.values[i] ?? 0) }}</span>
              </div>
            </div>
            <p class="mt-2 line-clamp-3 break-words px-1 text-center text-xs leading-relaxed text-neutral-600">{{ group.label }}</p>
          </div>
        </div>
      </div>

      <div
        v-if="tip"
        class="pointer-events-none absolute top-0 z-10 w-56 -translate-x-1/2 rounded-lg border border-neutral-200 bg-white px-3 py-2 text-xs shadow-md"
        :style="{ left: `${tip.left}px` }"
      >
        <p class="font-semibold text-neutral-900">{{ tip.group.label }}</p>
        <p v-if="tip.group.detail" class="text-neutral-500">{{ tip.group.detail }}</p>
        <div v-for="(s, i) in series" :key="s.key" class="mt-1.5">
          <p class="flex items-center justify-between gap-3 text-neutral-600">
            <span class="flex items-center gap-1.5"><span class="inline-block h-0.5 w-3 rounded" :style="{ background: COLOURS[i] }" />{{ s.name }}</span>
            <span class="font-semibold tabular-nums text-neutral-900">{{ full.format(tip.group.values[i] ?? 0) }}</span>
          </p>
          <p v-if="tip.group.notes?.[i]" class="pl-[18px] text-neutral-500">{{ tip.group.notes[i] }}</p>
        </div>
      </div>
    </div>
  </div>
</template>
