<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import ReportShell from './ReportShell.vue'
import { computed, ref } from 'vue'
import { CalendarCheck, CalendarDays, RotateCcw, Search } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, emptyRowCls, filterBarCls, filtersLine, fmtDate,
    fmtNum, fmtPct, inputCls, isPaginated, labelize, monthFilterLabel, normalizeOptions, num,
    reportBadgeCls, reportTableWrapCls, reportTdCls, reportThCls, rowsOf, tbodyRowCls, theadRowCls,
} from './shared'

const props = defineProps({
    filters: { type: [Object, Array], default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    summary: { type: [Array, Object], default: () => [] },
    chart: { type: Array, default: null },
    rows: { type: [Array, Object], default: () => [] },
    mode: { type: String, default: 'daily' },
    exportUrls: { type: Object, default: () => ({}) },
})

const today = new Date().toISOString().slice(0, 10)
const mode = ref(props.mode === 'monthly' ? 'monthly' : 'daily')
const f = ref({
    month: props.filters.month ?? '', date: props.filters.date ?? '',
    department: props.filters.department ?? '',
})
const monthOptions = computed(() => normalizeOptions(props.options?.months))
const departmentOptions = computed(() => normalizeOptions(props.options?.departments))

const list = computed(() => rowsOf(props.rows))
const line = computed(() => filtersLine(
    { mode: mode.value === 'daily' ? 'Daily' : 'Monthly', ...f.value },
    { mode: ['View'], date: ['Date', fmtDate], month: ['Month', monthFilterLabel], department: ['Department', labelize] },
))

function apply() {
    // Daily view is driven by `date`, monthly view by `month` — send
    // only the active one (plus mode, harmless if ignored server-side).
    const params = { mode: mode.value, department: f.value.department }
    if (mode.value === 'daily') params.date = f.value.date || today
    else params.month = f.value.month
    applyFilters('/reports/staff-attendance', params)
}
function setMode(m) {
    if (mode.value === m) return
    mode.value = m
    if (m === 'daily' && !f.value.date) f.value.date = today
    apply()
}
function reset() {
    f.value = { month: '', date: mode.value === 'daily' ? today : '', department: '' }
    apply()
}
const attendancePct = (r) => (num(r.total_days) > 0 ? (num(r.present) / num(r.total_days)) * 100 : 0)
const toggleCls = (active) => [
    'inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition',
    active
        ? 'bg-rose-accent text-white shadow-sm dark:bg-cyan-accent dark:text-night'
        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-100',
]
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Staff Attendance Report" :icon="CalendarCheck"
            description="Daily attendance register or monthly present / absent / leave / late summary for all staff."
            :summary="summary" :chart="chart" chart-title="Attendance Summary"
            chart-format="number" :export-urls="exportUrls" :filters-line="line"
        >
            <template #filters>
                <form @submit.prevent="apply" :class="filterBarCls">
                    <span class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 dark:border-night-border dark:bg-night-page" role="tablist" aria-label="Attendance view">
                        <button type="button" :class="toggleCls(mode === 'daily')" title="Daily register" @click="setMode('daily')">
                            <CalendarDays class="h-4 w-4" /> Daily
                        </button>
                        <button type="button" :class="toggleCls(mode === 'monthly')" title="Monthly summary" @click="setMode('monthly')">
                            <CalendarCheck class="h-4 w-4" /> Monthly
                        </button>
                    </span>
                    <label v-if="mode === 'daily'" class="flex items-center gap-1.5 text-sm text-slate-500 dark:text-slate-400">Date
                        <input v-model="f.date" type="date" :class="inputCls" @change="apply" />
                    </label>
                    <label v-else class="flex items-center gap-1.5 text-sm text-slate-500 dark:text-slate-400">Month
                        <select v-model="f.month" :class="inputCls" title="Month" @change="apply">
                            <option value="">Current month</option>
                            <option v-for="o in monthOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                    </label>
                    <select v-model="f.department" :class="inputCls" title="Department" @change="apply">
                        <option value="">All departments</option>
                        <option v-for="o in departmentOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
                    </select>
                    <span class="ml-auto flex gap-2">
                        <button type="submit" :class="btnPrimary"><Search class="h-4 w-4" /> Apply</button>
                        <button type="button" :class="btnGhost" title="Reset filters" @click="reset"><RotateCcw class="h-4 w-4" /> Reset</button>
                    </span>
                </form>
            </template>

            <!-- Daily register -->
            <div v-if="mode === 'daily'" :class="reportTableWrapCls">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700 print:static">
                        <tr :class="theadRowCls">
                            <th :class="reportThCls">Staff Member</th>
                            <th :class="reportThCls">Designation</th>
                            <th :class="reportThCls">Department</th>
                            <th :class="reportThCls">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in list" :key="(r.staff_code ?? r.staff_name ?? i) + i" :class="tbodyRowCls">
                            <td :class="reportTdCls">
                                <span class="block font-medium">{{ r.staff_name ?? '—' }}</span>
                                <span v-if="r.staff_code" class="block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ r.staff_code }}</span>
                            </td>
                            <td :class="reportTdCls">{{ r.designation ?? '—' }}</td>
                            <td :class="reportTdCls">{{ labelize(r.department) }}</td>
                            <td :class="reportTdCls">
                                <span v-if="r.status" :class="reportBadgeCls(r.status)">{{ labelize(r.status) }}</span>
                                <span v-else class="text-slate-400">Not marked</span>
                            </td>
                        </tr>
                        <tr v-if="!list.length"><td colspan="4" :class="emptyRowCls">No staff attendance records for the selected date.</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Monthly summary -->
            <div v-else :class="reportTableWrapCls">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700 print:static">
                        <tr :class="theadRowCls">
                            <th :class="reportThCls">Staff Member</th>
                            <th :class="reportThCls">Designation</th>
                            <th :class="reportThCls">Department</th>
                            <th :class="reportThCls" class="text-right">Present</th>
                            <th :class="reportThCls" class="text-right">Absent</th>
                            <th :class="reportThCls" class="text-right">Leave</th>
                            <th :class="reportThCls" class="text-right">Late</th>
                            <th :class="reportThCls" class="text-right">Total Days</th>
                            <th :class="reportThCls" class="min-w-36">Attendance %</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in list" :key="(r.staff_code ?? r.staff_name ?? i) + i" :class="tbodyRowCls">
                            <td :class="reportTdCls">
                                <span class="block font-medium">{{ r.staff_name ?? '—' }}</span>
                                <span v-if="r.staff_code" class="block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ r.staff_code }}</span>
                            </td>
                            <td :class="reportTdCls">{{ r.designation ?? '—' }}</td>
                            <td :class="reportTdCls">{{ labelize(r.department) }}</td>
                            <td :class="reportTdCls" class="text-right font-medium tabular-nums text-emerald-600 dark:text-emerald-400 print:text-slate-900">{{ fmtNum(r.present) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums text-red-600 dark:text-red-400 print:text-slate-900">{{ fmtNum(r.absent) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums text-amber-600 dark:text-amber-400 print:text-slate-900">{{ fmtNum(r.leave) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(r.late) }}</td>
                            <td :class="reportTdCls" class="text-right tabular-nums">{{ fmtNum(r.total_days) }}</td>
                            <td :class="reportTdCls">
                                <span class="flex items-center gap-2">
                                    <span class="h-2 min-w-14 flex-1 overflow-hidden rounded-full bg-rose-100 dark:bg-night-page print:bg-slate-200">
                                        <span class="block h-full rounded-full bg-gradient-to-r from-burgundy-soft to-rose-accent transition-all duration-500 dark:from-cyan-accent-dark dark:to-cyan-accent print:from-slate-700 print:to-slate-700"
                                            :style="{ width: Math.min(100, attendancePct(r)) + '%' }"></span>
                                    </span>
                                    <span class="w-14 shrink-0 text-right font-semibold tabular-nums print:text-slate-900">{{ fmtPct(attendancePct(r)) }}</span>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!list.length"><td colspan="9" :class="emptyRowCls">No staff attendance records for the selected month.</td></tr>
                    </tbody>
                </table>
            </div>

            <div v-if="isPaginated(rows)" class="print:hidden">
                <p class="mt-3 text-center text-xs text-slate-400">Showing {{ list.length }} of {{ rows.total }} staff member(s)</p>
                <Pagination :links="rows.links" />
            </div>
        </ReportShell>
    </AppLayout>
</template>
