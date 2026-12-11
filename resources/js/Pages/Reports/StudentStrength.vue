<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ReportShell from './ReportShell.vue'
import { computed, ref } from 'vue'
import { RotateCcw, Search, Users } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, classLabel, emptyRowCls, filterBarCls, filtersLine,
    fmtNum, fmtPct, inputCls, normalizeOptions, num,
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

// Contract sends no filters for this report; class/section selects only
// appear if the backend provides those options.
const f = ref({ class: props.filters.class ?? '', section: props.filters.section ?? '' })
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const sectionOptions = computed(() => normalizeOptions(props.options?.sections, 'Section'))
const hasFilterOptions = computed(() => classOptions.value.length || sectionOptions.value.length)

const list = computed(() => rowsOf(props.rows))
const line = computed(() => filtersLine(f.value, { class: ['Class'], section: ['Section'] }))
const totals = computed(() => list.value.reduce((t, r) => ({
    male: t.male + num(r.male), female: t.female + num(r.female), total: t.total + num(r.total),
}), { male: 0, female: 0, total: 0 }))
const share = (part, whole) => (num(whole) > 0 ? fmtPct((num(part) / num(whole)) * 100) : '—')

function apply() { applyFilters('/reports/student-strength', f.value) }
function reset() { f.value = { class: '', section: '' }; apply() }
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Student Strength" :icon="Users"
            description="Admitted students in every class and section, split by male and female."
            :summary="summary" :chart="chart" chart-title="Students by Class" chart-format="number"
            :export-urls="exportUrls" :filters-line="line"
        >
            <template v-if="hasFilterOptions" #filters>
                <form @submit.prevent="apply" :class="filterBarCls">
                    <select v-if="classOptions.length" v-model="f.class" :class="inputCls" title="Class" @change="apply">
                        <option value="">All classes</option>
                        <option v-for="o in classOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <select v-if="sectionOptions.length" v-model="f.section" :class="inputCls" title="Section" @change="apply">
                        <option value="">All sections</option>
                        <option v-for="o in sectionOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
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
                            <th :class="reportThCls" class="text-right">Male</th>
                            <th :class="reportThCls" class="text-right">Female</th>
                            <th :class="reportThCls" class="text-right">Total</th>
                            <th :class="reportThCls" class="min-w-48">Male / Female Share</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in list" :key="classLabel(r) + i" :class="tbodyRowCls">
                            <td :class="reportTdCls" class="whitespace-nowrap font-medium">Class {{ classLabel(r) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(r.male) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(r.female) }}</td>
                            <td :class="reportTdCls" class="text-right font-semibold tabular-nums">{{ fmtNum(r.total) }}</td>
                            <td :class="reportTdCls">
                                <span class="flex items-center gap-2" :title="`Male ${share(r.male, r.total)} • Female ${share(r.female, r.total)}`">
                                    <span class="flex h-2 min-w-20 flex-1 overflow-hidden rounded-full bg-rose-200 dark:bg-night-page print:bg-slate-300">
                                        <span class="block h-full bg-burgundy-soft transition-all duration-500 dark:bg-cyan-accent print:bg-slate-700"
                                            :style="{ width: (num(r.total) > 0 ? (num(r.male) / num(r.total)) * 100 : 0) + '%' }"></span>
                                    </span>
                                    <span class="shrink-0 text-xs tabular-nums text-slate-500 dark:text-slate-400 print:text-slate-600">{{ share(r.male, r.total) }} / {{ share(r.female, r.total) }}</span>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!list.length"><td colspan="5" :class="emptyRowCls">No admitted students found.</td></tr>
                    </tbody>
                    <tfoot v-if="list.length">
                        <tr class="border-t-2 border-slate-200 bg-rose-50/60 font-semibold dark:border-night-border dark:bg-night-page print:border-slate-400 print:bg-slate-50">
                            <td :class="reportTdCls">Total</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(totals.male) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(totals.female) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(totals.total) }}</td>
                            <td :class="reportTdCls" class="text-xs tabular-nums text-slate-500 dark:text-slate-400 print:text-slate-600">
                                Male {{ share(totals.male, totals.total) }} &bull; Female {{ share(totals.female, totals.total) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </ReportShell>
    </AppLayout>
</template>
