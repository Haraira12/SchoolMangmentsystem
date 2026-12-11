<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import ReportShell from './ReportShell.vue'
import { computed, ref } from 'vue'
import { MessageSquare, RotateCcw, Search } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, emptyRowCls, filterBarCls, filtersLine, fmtDateTime,
    inputCls, isPaginated, labelize, monthFilterLabel, normalizeOptions,
    reportBadgeCls, reportTableWrapCls, reportTdCls, reportThCls, rowsOf, tbodyRowCls, theadRowCls,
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
    month: props.filters.month ?? '', type: props.filters.type ?? '',
    shared_by: props.filters.shared_by ?? '', search: props.filters.search ?? '',
})
const monthOptions = computed(() => normalizeOptions(props.options?.months))
const typeOptions = computed(() => {
    const opts = normalizeOptions(props.options?.types)
    return opts.length ? opts : [
        { value: 'voucher', label: 'Voucher' },
        { value: 'payment', label: 'Payment' },
        { value: 'general', label: 'General' },
    ]
})
const userOptions = computed(() => normalizeOptions(props.options?.users))

const list = computed(() => rowsOf(props.rows))
const line = computed(() => filtersLine(f.value, {
    month: ['Month', monthFilterLabel], type: ['Type', labelize],
    shared_by: ['Shared By'], search: ['Search'],
}))

function apply() { applyFilters('/reports/messages', f.value) }
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(apply, 400) }
function reset() {
    f.value = { month: '', type: '', shared_by: '', search: '' }
    apply()
}
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Message History Report" :icon="MessageSquare"
            description="Voucher, payment and parent messages shared with guardians. “Shared” means the share was initiated — delivery depends on the sending app."
            :summary="summary" :chart="chart" chart-title="Messages by Type" chart-format="number"
            :export-urls="exportUrls" :filters-line="line"
        >
            <template #filters>
                <form @submit.prevent="apply" :class="filterBarCls">
                    <div class="relative min-w-56 flex-1">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input v-model="f.search" @input="onSearch" type="search" placeholder="Search student, phone, reference no.…" :class="inputCls" class="w-full pl-9" />
                    </div>
                    <select v-model="f.month" :class="inputCls" title="Month" @change="apply">
                        <option value="">Current month</option>
                        <option value="all">All months</option>
                        <option v-for="o in monthOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <select v-model="f.type" :class="inputCls" title="Message type" @change="apply">
                        <option value="">All types</option>
                        <option v-for="o in typeOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
                    </select>
                    <select v-if="userOptions.length" v-model="f.shared_by" :class="inputCls" title="Shared by" @change="apply">
                        <option value="">Shared by anyone</option>
                        <option v-for="o in userOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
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
                            <th :class="reportThCls">Shared At</th>
                            <th :class="reportThCls">Student</th>
                            <th :class="reportThCls">Guardian Phone</th>
                            <th :class="reportThCls">Type</th>
                            <th :class="reportThCls">Reference No.</th>
                            <th :class="reportThCls">Shared By</th>
                            <th :class="reportThCls">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(r, i) in list" :key="(r.reference_no ?? i) + '-' + (r.shared_at ?? i)" :class="tbodyRowCls">
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ fmtDateTime(r.shared_at) }}</td>
                            <td :class="reportTdCls" class="font-medium">{{ r.student_name ?? '—' }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ r.guardian_phone ?? '—' }}</td>
                            <td :class="reportTdCls">
                                <span v-if="r.type" :class="reportBadgeCls(r.type)">{{ labelize(r.type) }}</span><span v-else>—</span>
                            </td>
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ r.reference_no ?? '—' }}</td>
                            <td :class="reportTdCls">{{ r.shared_by ?? '—' }}</td>
                            <td :class="reportTdCls">
                                <span v-if="r.status" :class="reportBadgeCls(r.status)">{{ labelize(r.status) }}</span><span v-else>—</span>
                            </td>
                        </tr>
                        <tr v-if="!list.length"><td colspan="7" :class="emptyRowCls">No messages shared for the selected filters.</td></tr>
                    </tbody>
                </table>
            </div>
            <div v-if="isPaginated(rows)" class="print:hidden">
                <p class="mt-3 text-center text-xs text-slate-400">Showing {{ list.length }} of {{ rows.total }} message(s)</p>
                <Pagination :links="rows.links" />
            </div>
        </ReportShell>
    </AppLayout>
</template>
