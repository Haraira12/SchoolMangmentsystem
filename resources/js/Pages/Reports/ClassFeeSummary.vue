<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ReportShell from './ReportShell.vue'
import { computed, ref } from 'vue'
import { ChartColumn, RotateCcw, Search } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, classLabel, emptyRowCls, filterBarCls, filtersLine,
    fmtNum, fmtPct, fmtRs, inputCls, monthFilterLabel, normalizeOptions, num,
    reportTableWrapCls, reportTdCls, reportThCls, rowsOf, tbodyRowCls, theadRowCls,
} from './shared'

const props = defineProps({
    filters: { type: [Object, Array], default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    summary: { type: [Array, Object], default: () => [] },
    chart: { type: Array, default: null },
    rows: { type: [Array, Object], default: () => [] },
    exportUrls: { type: Object, default: () => ({}) },
})

const f = ref({ month: props.filters.month ?? '' })
const monthOptions = computed(() => normalizeOptions(props.options?.months))
const list = computed(() => rowsOf(props.rows))
const line = computed(() => filtersLine(f.value, { month: ['Month', monthFilterLabel] }))
const totals = computed(() => list.value.reduce((t, r) => ({
    students: t.students + num(r.students), total_due: t.total_due + num(r.total_due),
    collected: t.collected + num(r.collected), pending: t.pending + num(r.pending),
}), { students: 0, total_due: 0, collected: 0, pending: 0 }))
const totalPct = computed(() => (totals.value.total_due > 0 ? (totals.value.collected / totals.value.total_due) * 100 : 0))

function apply() { applyFilters('/reports/class-fee-summary', f.value) }
function reset() { f.value = { month: '' }; apply() }
const pctTone = (p) => (num(p) >= 90
    ? 'text-emerald-600 dark:text-emerald-400'
    : num(p) >= 60 ? 'text-amber-600 dark:text-amber-400' : 'text-red-600 dark:text-red-400')
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Class-wise Fee Summary" :icon="ChartColumn"
            description="Due, collected and pending fee for every class and section in the selected month."
            :summary="summary" :chart="chart" chart-title="Collected by Class" chart-format="money"
            :export-urls="exportUrls" :filters-line="line"
        >
            <template #filters>
                <form @submit.prevent="apply" :class="filterBarCls">
                    <label class="flex items-center gap-1.5 text-sm text-slate-500 dark:text-slate-400">Month
                        <select v-model="f.month" :class="inputCls" title="Month" @change="apply">
                            <option value="">Current month</option>
                            <option v-for="o in monthOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                    </label>
                    <span class="ml-auto flex gap-2">
                        <button type="submit" :class="btnPrimary"><Search class="h-4 w-4" /> Apply</button>
                        <button type="button" :class="btnGhost" title="Reset filters" @click="reset"><RotateCcw class="h-4 w-4" /> Reset</button>
                    </span>
                </form>
            </template>

            <div :class="reportTableWrapCls">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700 print:static">
                        <tr :class="theadRowCls">
                            <th :class="reportThCls">Class</th>
                            <th :class="reportThCls" class="text-right">Students</th>
                            <th :class="reportThCls" class="text-right">Total Due</th>
                            <th :class="reportThCls" class="text-right">Collected</th>
                            <th :class="reportThCls" class="text-right">Pending</th>
                            <th :class="reportThCls" class="min-w-44">Collection %</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in list" :key="classLabel(r) + i" :class="tbodyRowCls">
                            <td :class="reportTdCls" class="whitespace-nowrap font-medium">Class {{ classLabel(r) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(r.students) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(r.total_due) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right font-medium tabular-nums text-emerald-600 dark:text-emerald-400 print:text-slate-900">{{ fmtRs(r.collected) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums text-amber-600 dark:text-amber-400 print:text-slate-900">{{ fmtRs(r.pending) }}</td>
                            <td :class="reportTdCls">
                                <span class="flex items-center gap-2">
                                    <span class="h-2 min-w-16 flex-1 overflow-hidden rounded-full bg-rose-100 dark:bg-night-page print:bg-slate-200">
                                        <span class="block h-full rounded-full bg-gradient-to-r from-burgundy-soft to-rose-accent transition-all duration-500 dark:from-cyan-accent-dark dark:to-cyan-accent print:from-slate-700 print:to-slate-700"
                                            :style="{ width: Math.min(100, Math.max(0, num(r.collection_percent))) + '%' }"></span>
                                    </span>
                                    <span class="w-14 shrink-0 text-right font-semibold tabular-nums print:text-slate-900" :class="pctTone(r.collection_percent)">{{ fmtPct(r.collection_percent) }}</span>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!list.length"><td colspan="6" :class="emptyRowCls">No fee vouchers found for the selected month.</td></tr>
                    </tbody>
                    <tfoot v-if="list.length">
                        <tr class="border-t-2 border-slate-200 bg-rose-50/60 font-semibold dark:border-night-border dark:bg-night-page print:border-slate-400 print:bg-slate-50">
                            <td :class="reportTdCls">Total</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(totals.students) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(totals.total_due) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(totals.collected) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(totals.pending) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtPct(totalPct) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </ReportShell>
    </AppLayout>
</template>
