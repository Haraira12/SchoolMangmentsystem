<script setup>
// Shared report frame: back link, title, Print/CSV/PDF actions, filter
// slot, summary cards, CSS bar chart, and a white-label print header
// (school logo/name + campus/session from the shared Inertia props,
// same branding pattern as Fees/PrintHeader.vue).
import PrintHeader from '../Fees/PrintHeader.vue'
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { ArrowLeft, Download, FileDown, Printer } from 'lucide-vue-next'
import { btnGhost, cardCls, fmtNum, fmtRs, generatedLabel, num, summaryCards } from './shared'
import { resolvePrintSettings } from '../../printSettings'

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    icon: { type: [Object, Function], default: null },
    summary: { type: [Array, Object], default: () => [] },
    chart: { type: Array, default: null },
    chartTitle: { type: String, default: '' },
    chartFormat: { type: String, default: 'number' }, // 'money' | 'number'
    exportUrls: { type: Object, default: () => ({}) },
    filtersLine: { type: String, default: '' },
    backHref: { type: String, default: '/reports' },
    backLabel: { type: String, default: 'Back to Reports' },
    showExports: { type: Boolean, default: true },
    showPrint: { type: Boolean, default: true },
})

const page = usePage()
const school = computed(() => page.props.school ?? {})
const branch = computed(() => page.props.currentBranch ?? {})
const ps = computed(() => resolvePrintSettings(null, page.props))

const cards = computed(() => summaryCards(props.summary))
const bars = computed(() => (props.chart ?? []).filter((b) => b && b.label !== undefined))
const maxBar = computed(() => Math.max(...bars.value.map((b) => num(b.value)), 1))
const fmtChart = (v) => (props.chartFormat === 'money' ? fmtRs(v) : fmtNum(v))
// Long series (e.g. every day of a month) render compactly.
const denseChart = computed(() => bars.value.length > 14)
const generated = generatedLabel()

function printPage() {
    window.print()
}
</script>

<template>
    <div>
        <!-- Print-only white-label header -->
        <div class="hidden print:block">
            <PrintHeader :school="school" :branch="branch" :title="title" />
            <div class="mt-2 flex flex-wrap items-baseline justify-between gap-2 text-xs text-slate-600">
                <span v-if="filtersLine">{{ filtersLine }}</span>
                <span>Generated: {{ generated }}</span>
            </div>
        </div>

        <!-- Screen header -->
        <div class="print:hidden">
            <Link :href="backHref" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300 dark:hover:text-cyan-accent">
                <ArrowLeft class="h-4 w-4" /> {{ backLabel }}
            </Link>
            <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100">
                        <component :is="icon" v-if="icon" class="h-6 w-6 shrink-0 text-rose-accent dark:text-cyan-accent" />
                        {{ title }}
                    </h1>
                    <p v-if="description" class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ description }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button v-if="showPrint" type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print this report" @click="printPage"><Printer class="h-4 w-4" /> Print
                    </button>
                    <a v-if="showExports && exportUrls?.csv" :href="exportUrls.csv" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-teal-100 text-teal-700 ring-teal-300 hover:bg-teal-200 hover:text-teal-800 dark:bg-teal-950/40 dark:text-teal-400 dark:ring-teal-900" title="Download CSV"><Download class="h-4 w-4" /> CSV
                    </a>
                    <a v-if="showExports && exportUrls?.pdf" :href="exportUrls.pdf" :class="btnGhost" title="Download PDF">
                        <FileDown class="h-4 w-4" /> PDF
                    </a>
                    <slot name="actions" />
                </div>
            </div>
        </div>

        <!-- Filters (screen only) -->
        <div v-if="$slots.filters" class="print:hidden">
            <slot name="filters" />
        </div>

        <!-- Summary cards -->
        <div v-if="cards.length" class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4 print:mt-3 print:grid-cols-4">
            <div v-for="c in cards" :key="c.label" :class="cardCls" class="p-4 print:rounded-none print:border-slate-300 print:bg-white print:shadow-none">
                <p class="truncate text-xl font-bold print:text-slate-900" :class="c.tone" :title="String(c.value)">{{ c.value }}</p>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ c.label }}<span v-if="c.sub"> &bull; {{ c.sub }}</span></p>
            </div>
        </div>

        <!-- Bar chart (CSS bars, values labelled) -->
        <div v-if="bars.length" :class="cardCls" class="mt-4 p-4 print:rounded-none print:border-slate-300 print:bg-white print:shadow-none">
            <h2 v-if="chartTitle" class="text-sm font-semibold">{{ chartTitle }}</h2>
            <div class="mt-3" :class="denseChart ? 'space-y-1' : 'space-y-2'">
                <div v-for="b in bars" :key="b.label" class="flex items-center gap-3 text-sm" :title="`${b.label}: ${fmtChart(b.value)}`">
                    <span class="w-28 shrink-0 truncate text-right text-xs text-slate-500 dark:text-slate-400 print:text-slate-600 sm:w-36">{{ b.label }}</span>
                    <span class="min-w-0 flex-1 overflow-hidden rounded bg-rose-100/70 dark:bg-night-page print:bg-slate-100" :class="denseChart ? 'h-3.5' : 'h-5'">
                        <span
                            class="block h-full rounded bg-gradient-to-r from-burgundy-soft to-rose-accent transition-all duration-500 dark:from-cyan-accent-dark dark:to-cyan-accent print:from-slate-700 print:to-slate-700"
                            :style="{ width: Math.max(num(b.value) > 0 ? 2 : 0, (num(b.value) / maxBar) * 100) + '%' }"
                        ></span>
                    </span>
                    <span class="w-24 shrink-0 text-xs font-semibold tabular-nums print:text-slate-900">{{ fmtChart(b.value) }}</span>
                </div>
            </div>
        </div>

        <!-- Report body (table etc.) -->
        <slot />

        <!-- Print-only footer / signature from Print Settings -->
        <div v-if="ps?.footer_text || ps?.signature_url" class="mt-4 hidden print:block">
            <p v-if="ps?.footer_text" class="text-xs text-slate-500">{{ ps.footer_text }}</p>
            <div v-if="ps?.signature_url" class="ml-auto mt-8 w-56 text-center">
                <img :src="ps.signature_url" alt="" class="mx-auto mb-1 h-10 object-contain" />
                <div class="border-t border-slate-400 pt-1 text-xs text-slate-500">School Office Signature &amp; Stamp</div>
            </div>
        </div>
    </div>
</template>
