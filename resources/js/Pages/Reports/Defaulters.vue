<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import ReportShell from './ReportShell.vue'
import { Link } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Eye, RotateCcw, Search, TriangleAlert } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, classLabel, emptyRowCls, filterBarCls, filtersLine,
    fmtDate, fmtRs, iconBtnCls, inputCls, isPaginated, monthFilterLabel, normalizeOptions, num,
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

const f = ref({
    month: props.filters.month ?? '', class: props.filters.class ?? '',
    section: props.filters.section ?? '', search: props.filters.search ?? '',
})
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const sectionOptions = computed(() => normalizeOptions(props.options?.sections, 'Section'))
const monthOptions = computed(() => normalizeOptions(props.options?.months))

const list = computed(() => rowsOf(props.rows))
const line = computed(() => filtersLine(f.value, {
    month: ['Month', monthFilterLabel], class: ['Class'], section: ['Section'], search: ['Search'],
}))

function apply() { applyFilters('/reports/defaulters', f.value) }
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(apply, 400) }
function reset() {
    f.value = { month: '', class: '', section: '', search: '' }
    apply()
}
const overdueCls = (d) => (num(d) > 30
    ? 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900'
    : num(d) > 0
        ? 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900'
        : 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border')
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Fee Defaulters" :icon="TriangleAlert"
            description="Students with unpaid or partly-paid vouchers. Click a student to open their full fee ledger."
            :summary="summary" :chart="chart" chart-title="Outstanding by Class" chart-format="money"
            :export-urls="exportUrls" :filters-line="line"
        >
            <template #filters>
                <form @submit.prevent="apply" :class="filterBarCls">
                    <div class="relative min-w-56 flex-1">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input v-model="f.search" @input="onSearch" type="search" placeholder="Search student name, admission no., guardian…" :class="inputCls" class="w-full pl-9" />
                    </div>
                    <select v-model="f.month" :class="inputCls" title="Month" @change="apply">
                        <option value="">Current month</option>
                        <option value="all">All months</option>
                        <option v-for="o in monthOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <select v-model="f.class" :class="inputCls" title="Class" @change="apply">
                        <option value="">All classes</option>
                        <option v-for="o in classOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <select v-model="f.section" :class="inputCls" title="Section" @change="apply">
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
                            <th :class="reportThCls">Student</th>
                            <th :class="reportThCls">Class</th>
                            <th :class="reportThCls">Guardian</th>
                            <th :class="reportThCls">Voucher</th>
                            <th :class="reportThCls">Due Date</th>
                            <th :class="reportThCls" class="text-right">Total Due</th>
                            <th :class="reportThCls" class="text-right">Paid</th>
                            <th :class="reportThCls" class="text-right">Remaining</th>
                            <th :class="reportThCls">Overdue</th>
                            <th :class="reportThCls" class="text-right print:hidden">Ledger</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in list" :key="(r.student_id ?? i) + '-' + (r.voucher_no ?? i)" :class="tbodyRowCls">
                            <td :class="reportTdCls">
                                <Link v-if="r.student_id" :href="`/reports/ledger/${r.student_id}`" class="font-medium transition hover:text-rose-accent dark:hover:text-cyan-accent print:text-slate-900" title="Open fee ledger">{{ r.student_name ?? '—' }}</Link>
                                <span v-else class="font-medium">{{ r.student_name ?? '—' }}</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ r.admission_no ?? '—' }}<span v-if="r.roll_no"> &bull; Roll {{ r.roll_no }}</span></span>
                            </td>
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ classLabel(r) }}</td>
                            <td :class="reportTdCls">
                                <span class="block">{{ r.guardian_name ?? '—' }}</span>
                                <span v-if="r.guardian_phone" class="block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ r.guardian_phone }}</span>
                            </td>
                            <td :class="reportTdCls" class="whitespace-nowrap">
                                {{ r.voucher_no ?? '—' }}
                                <span v-if="r.month" class="block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ monthFilterLabel(r.month) }}</span>
                            </td>
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ fmtDate(r.due_date) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(r.total_due) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(r.paid_amount ?? 0) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right font-semibold tabular-nums text-amber-600 dark:text-amber-400 print:text-slate-900">{{ fmtRs(r.remaining) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap">
                                <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium ring-1" :class="overdueCls(r.days_overdue)">
                                    {{ num(r.days_overdue) > 0 ? `${r.days_overdue} day(s)` : 'Not due yet' }}
                                </span>
                            </td>
                            <td :class="reportTdCls" class="print:hidden">
                                <span class="flex justify-end">
                                    <Link v-if="r.student_id" :href="`/reports/ledger/${r.student_id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="Open fee ledger"><Eye class="h-4 w-4" /></Link>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!list.length"><td colspan="10" :class="emptyRowCls">No defaulters — every voucher for the selected filters is fully paid.</td></tr>
                    </tbody>
                </table>
            </div>
            <div v-if="isPaginated(rows)" class="print:hidden">
                <p class="mt-3 text-center text-xs text-slate-400">Showing {{ list.length }} of {{ rows.total }} defaulter voucher(s)</p>
                <Pagination :links="rows.links" />
            </div>
        </ReportShell>
    </AppLayout>
</template>
