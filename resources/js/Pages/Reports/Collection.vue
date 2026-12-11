<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import ReportShell from './ReportShell.vue'
import { computed, ref } from 'vue'
import { Receipt, RotateCcw, Search } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, classLabel, emptyRowCls, filterBarCls, filtersLine,
    fmtDate, fmtMonth, fmtRs, inputCls, isPaginated, labelize, normalizeOptions,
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
    from: props.filters.from ?? '', to: props.filters.to ?? '', month: props.filters.month ?? '',
    class: props.filters.class ?? '', section: props.filters.section ?? '', method: props.filters.method ?? '',
})
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const sectionOptions = computed(() => normalizeOptions(props.options?.sections, 'Section'))
const monthOptions = computed(() => normalizeOptions(props.options?.months))
const methodOptions = computed(() => normalizeOptions(props.options?.methods))

const list = computed(() => rowsOf(props.rows))
const line = computed(() => filtersLine(f.value, {
    from: ['From', fmtDate], to: ['To', fmtDate], month: ['Month', fmtMonth],
    class: ['Class'], section: ['Section'], method: ['Method', labelize],
}))

function apply() { applyFilters('/reports/collection', f.value) }
function reset() {
    f.value = { from: '', to: '', month: '', class: '', section: '', method: '' }
    apply()
}
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Fee Collection Report" :icon="Receipt"
            description="Fee payments received — filter by date range or month, class, section and payment method."
            :summary="summary" :chart="chart" chart-title="Collection" chart-format="money"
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
                    <select v-model="f.month" :class="inputCls" title="Month" @change="apply">
                        <option value="">Current month</option>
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
                    <select v-model="f.method" :class="inputCls" title="Payment method" @change="apply">
                        <option value="">All methods</option>
                        <option v-for="o in methodOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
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
                            <th :class="reportThCls">Receipt No.</th>
                            <th :class="reportThCls">Student</th>
                            <th :class="reportThCls">Class</th>
                            <th :class="reportThCls">Voucher No.</th>
                            <th :class="reportThCls">Method</th>
                            <th :class="reportThCls">Paid Date</th>
                            <th :class="reportThCls">Collected By</th>
                            <th :class="reportThCls" class="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in list" :key="r.receipt_no ?? i" :class="tbodyRowCls">
                            <td :class="reportTdCls" class="whitespace-nowrap font-medium">{{ r.receipt_no ?? '—' }}</td>
                            <td :class="reportTdCls">
                                <span class="block font-medium">{{ r.student_name ?? '—' }}</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ r.admission_no ?? '—' }}<span v-if="r.roll_no"> &bull; Roll {{ r.roll_no }}</span></span>
                            </td>
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ classLabel(r) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ r.voucher_no ?? '—' }}</td>
                            <td :class="reportTdCls">{{ labelize(r.method) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ fmtDate(r.paid_at) }}</td>
                            <td :class="reportTdCls">{{ r.collected_by ?? '—' }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right font-medium tabular-nums">{{ fmtRs(r.amount) }}</td>
                        </tr>
                        <tr v-if="!list.length"><td colspan="8" :class="emptyRowCls">No fee payments found for the selected filters.</td></tr>
                    </tbody>
                </table>
            </div>
            <div v-if="isPaginated(rows)" class="print:hidden">
                <p class="mt-3 text-center text-xs text-slate-400">Showing {{ list.length }} of {{ rows.total }} payment(s)</p>
                <Pagination :links="rows.links" />
            </div>
        </ReportShell>
    </AppLayout>
</template>
