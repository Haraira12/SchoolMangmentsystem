<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ReportShell from './ReportShell.vue'
import { computed, ref } from 'vue'
import { ClipboardList, RotateCcw, Search } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, cardCls, emptyRowCls, filterBarCls, filtersLine,
    fmtDate, fmtNum, inputCls, labelize, num, reportBadgeCls,
} from './shared'

const props = defineProps({
    filters: { type: [Object, Array], default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    summary: { type: [Array, Object], default: () => [] },
    chart: { type: Array, default: null },
    tables: { type: Object, default: () => ({}) },
    exportUrls: { type: Object, default: () => ({}) },
})

const f = ref({ from: props.filters.from ?? '', to: props.filters.to ?? '' })
const line = computed(() => filtersLine(f.value, { from: ['From', fmtDate], to: ['To', fmtDate] }))

const sections = computed(() => [
    { key: 'by_status', title: 'Inquiries by Status', label: (r) => labelize(r.status), badge: (r) => r.status },
    { key: 'by_source', title: 'Inquiries by Source', label: (r) => labelize(r.source) },
    { key: 'registrations_by_status', title: 'Registrations by Status', label: (r) => labelize(r.status), badge: (r) => r.status },
    { key: 'admissions_by_class', title: 'Admissions by Class', label: (r) => `Class ${r.class ?? '—'}` },
].map((s) => {
    const rows = props.tables?.[s.key] ?? []
    return { ...s, rows, total: rows.reduce((n, r) => n + num(r.count), 0), max: Math.max(...rows.map((r) => num(r.count)), 1) }
}))

function apply() { applyFilters('/reports/inquiry-admission', f.value) }
function reset() { f.value = { from: '', to: '' }; apply() }
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Inquiry & Admission Report" :icon="ClipboardList"
            description="Admission funnel for the selected date range — inquiries, registrations and admissions."
            :summary="summary" :chart="chart" chart-title="Overview" chart-format="number"
            :export-urls="exportUrls" :filters-line="line"
        >
            <template #filters>
                <form @submit.prevent="apply" :class="filterBarCls">
                    <label class="flex items-center gap-1.5 text-sm text-slate-500 dark:text-slate-400">From
                        <input v-model="f.from" type="date" :class="inputCls" />
                    </label>
                    <label class="flex items-center gap-1.5 text-sm text-slate-500 dark:text-slate-400">To
                        <input v-model="f.to" type="date" :class="inputCls" />
                    </label>
                    <span class="ml-auto flex gap-2">
                        <button type="submit" :class="btnPrimary"><Search class="h-4 w-4" /> Apply</button>
                        <button type="button" :class="btnGhost" title="Reset filters" @click="reset"><RotateCcw class="h-4 w-4" /> Reset</button>
                    </span>
                </form>
            </template>

            <div class="mt-4 grid gap-4 lg:grid-cols-2 print:mt-3 print:grid-cols-2">
                <div v-for="s in sections" :key="s.key" :class="cardCls" class="overflow-hidden print:rounded-none print:border-slate-300 print:bg-white print:shadow-none">
                    <h2 class="flex items-center justify-between border-b border-slate-100 px-4 py-2.5 text-sm font-semibold dark:border-night-border print:border-slate-300">
                        {{ s.title }}
                        <span class="text-xs font-medium text-slate-400 print:text-slate-600">Total {{ fmtNum(s.total) }}</span>
                    </h2>
                    <table class="w-full text-sm">
                        <tbody>
                            <tr v-for="(r, i) in s.rows" :key="i" class="border-t border-slate-100 first:border-0 dark:border-night-border print:border-slate-200">
                                <td class="px-4 py-2.5 print:px-2 print:py-1.5">
                                    <span v-if="s.badge" :class="reportBadgeCls(s.badge(r))">{{ s.label(r) }}</span>
                                    <span v-else class="font-medium print:text-slate-900">{{ s.label(r) }}</span>
                                </td>
                                <td class="w-2/5 px-2 py-2.5 print:py-1.5">
                                    <span class="block h-2 overflow-hidden rounded-full bg-rose-100 dark:bg-night-page print:bg-slate-200">
                                        <span class="block h-full rounded-full bg-gradient-to-r from-burgundy-soft to-rose-accent transition-all duration-500 dark:from-cyan-accent-dark dark:to-cyan-accent print:from-slate-700 print:to-slate-700"
                                            :style="{ width: Math.max(num(r.count) > 0 ? 3 : 0, (num(r.count) / s.max) * 100) + '%' }"></span>
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 text-right font-semibold tabular-nums print:px-2 print:py-1.5 print:text-slate-900">{{ fmtNum(r.count) }}</td>
                            </tr>
                            <tr v-if="!s.rows.length"><td colspan="3" :class="emptyRowCls">No records in the selected date range.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </ReportShell>
    </AppLayout>
</template>
