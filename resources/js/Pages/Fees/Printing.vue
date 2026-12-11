<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import SummaryCard from './SummaryCard.vue'
import { Link, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Eye, Printer, Search } from 'lucide-vue-next'
import {
    applyFilters, badgeCls, btnPrimary, checkCls, classSection, filterBarCls, fmtDate, fmtMonth,
    fmtRs, iconBtnCls, inputCls, labelize, normalizeOptions, studentOf, tableWrapCls, tdCls, thCls,
} from './shared'
import { copiesFromSettings, paperFromSettings, resolvePrintSettings } from '../../printSettings'

const props = defineProps({
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const sectionOptions = computed(() => normalizeOptions(props.options?.sections))
const monthOptions = computed(() => normalizeOptions(props.options?.months).map((o) => ({ value: o.value, label: o.label === String(o.value) ? fmtMonth(o.value) : o.label })))

const f = ref({
    month: props.filters.month ?? '', class: props.filters.class ?? '', section: props.filters.section ?? '',
    search: props.filters.search ?? '', lifecycle_status: props.filters.lifecycle_status ?? '',
})
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(() => applyFilters('/fees/printing', f.value), 350) }
function onFilter() { applyFilters('/fees/printing', f.value) }

// Print defaults come from Step 9 Print Settings when shared;
// staff can still change paper/copies here per print run.
const printSettings = resolvePrintSettings(null, usePage().props)
const paper = ref(paperFromSettings(printSettings) ?? 'a4')
const copies = ref(copiesFromSettings(printSettings) ?? ['school', 'student', 'bank'])
const copyOptions = [
    { value: 'school', label: 'School Copy' },
    { value: 'student', label: 'Student Copy' },
    { value: 'bank', label: 'Bank Copy' },
]
const copiesParam = computed(() => copies.value.join(',') || 'school')
const printHref = (id) => `/fees/printing/voucher/${id}?paper=${paper.value}&copies=${copiesParam.value}`
const bulkHref = computed(() => {
    const q = new URLSearchParams()
    if (f.value.month) q.set('month', f.value.month)
    if (f.value.class) q.set('class', f.value.class)
    if (f.value.section) q.set('section', f.value.section)
    if (f.value.lifecycle_status) q.set('lifecycle_status', f.value.lifecycle_status)
    q.set('paper', paper.value); q.set('copies', copiesParam.value)
    return `/fees/printing/bulk?${q.toString()}`
})
const summaryCards = computed(() => {
    const s = props.summary ?? {}
    const cards = []
    if (s.total !== undefined || s.total_count !== undefined) cards.push({ label: 'Vouchers', value: s.total ?? s.total_count })
    if (s.draft_count !== undefined) cards.push({ label: 'Draft', value: s.draft_count })
    if (s.posted_count !== undefined) cards.push({ label: 'Posted', value: s.posted_count })
    if (s.cancelled_count !== undefined) cards.push({ label: 'Cancelled', value: s.cancelled_count })
    if (s.total_due !== undefined) cards.push({ label: 'Total Due', value: fmtRs(s.total_due) })
    if (s.total_amount !== undefined && s.total_due === undefined) cards.push({ label: 'Total Amount', value: fmtRs(s.total_amount) })
    return cards
})
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Printer class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Voucher Printing</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Print single vouchers or a whole month / class in bulk — A4 or thermal, with school, student and bank copies.</p>
            </div>
            <Link :href="bulkHref" :class="btnPrimary"><Printer class="h-4 w-4" /> Bulk Print</Link>
        </div>

        <div v-if="summaryCards.length" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <SummaryCard v-for="c in summaryCards" :key="c.label" :label="c.label" :value="c.value" />
        </div>

        <div :class="filterBarCls">
            <select v-if="monthOptions.length" v-model="f.month" @change="onFilter" :class="inputCls" title="Month">
                <option value="">All months</option>
                <option v-for="o in monthOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <input v-else v-model="f.month" @change="onFilter" type="month" :class="inputCls" title="Month" />
            <select v-model="f.class" @change="onFilter" :class="inputCls" title="Class">
                <option value="">All classes</option>
                <option v-for="o in classOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <select v-model="f.section" @change="onFilter" :class="inputCls" title="Section">
                <option value="">All sections</option>
                <option v-for="o in sectionOptions" :key="o.value" :value="o.value">Section {{ o.label }}</option>
            </select>
            <select v-model="f.lifecycle_status" @change="onFilter" :class="inputCls" title="Status">
                <option value="">All statuses</option>
                <option value="draft">Draft</option>
                <option value="posted">Posted</option>
                <option value="cancelled">Cancelled</option>
            </select>
            <div class="relative">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" @input="onSearch" type="search" placeholder="Search voucher, student…" :class="inputCls" class="pl-9" />
            </div>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">{{ rows.total }} voucher{{ rows.total === 1 ? '' : 's' }}<span v-if="rows.last_page > 1"> &bull; page {{ rows.current_page }} of {{ rows.last_page }}</span></span>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 rounded-xl border border-slate-200 bg-white p-3 text-sm shadow-sm dark:border-night-border dark:bg-night-card">
            <span class="flex items-center gap-2">
                <span class="font-medium">Paper</span>
                <label class="flex items-center gap-1.5"><input v-model="paper" type="radio" value="a4" class="accent-rose-accent dark:accent-cyan-accent" /> A4</label>
                <label class="flex items-center gap-1.5"><input v-model="paper" type="radio" value="thermal" class="accent-rose-accent dark:accent-cyan-accent" /> Thermal (80mm)</label>
                <label v-if="paper !== 'a4' && paper !== 'thermal'" class="flex items-center gap-1.5"><input v-model="paper" type="radio" :value="paper" class="accent-rose-accent dark:accent-cyan-accent" /> {{ labelize(paper) }}</label>
            </span>
            <span class="flex flex-wrap items-center gap-3">
                <span class="font-medium">Copies</span>
                <label v-for="c in copyOptions" :key="c.value" class="flex items-center gap-1.5">
                    <input v-model="copies" type="checkbox" :value="c.value" :class="checkCls" /> {{ c.label }}
                </label>
            </span>
            <span v-if="!copies.length" class="text-xs text-amber-600 dark:text-amber-400">No copy selected — School Copy will be printed.</span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th :class="thCls">Voucher</th><th :class="thCls">Student</th><th :class="thCls">Month</th>
                        <th :class="thCls">Due Date</th><th :class="thCls" class="text-right">Total Due</th>
                        <th :class="thCls" class="text-right">Paid</th><th :class="thCls" class="text-right">Remaining</th>
                        <th :class="thCls">Status</th><th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="v in rows.data" :key="v.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td :class="tdCls" class="font-medium">{{ v.voucher_no ?? ('#' + v.id) }}</td>
                        <td :class="tdCls">
                            <span class="block font-medium">{{ studentOf(v).name }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ studentOf(v).admission_no }} &bull; Class {{ classSection(studentOf(v)) }} &bull; Roll {{ studentOf(v).roll_no }}</span>
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ v.month_label ?? fmtMonth(v.month) }}</td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ fmtDate(v.due_date) }}</td>
                        <td :class="tdCls" class="text-right font-medium">{{ fmtRs(v.total_due) }}</td>
                        <td :class="tdCls" class="text-right">{{ fmtRs(v.paid_amount ?? 0) }}</td>
                        <td :class="tdCls" class="text-right">{{ fmtRs(v.remaining ?? v.total_due) }}</td>
                        <td :class="tdCls">
                            <span :class="badgeCls(v.lifecycle_status ?? v.status)">{{ labelize(v.lifecycle_status ?? v.status) }}</span>
                            <span v-if="v.status && v.lifecycle_status && v.status !== v.lifecycle_status" :class="badgeCls(v.status)" class="ml-1">{{ labelize(v.status) }}</span>
                        </td>
                        <td :class="tdCls">
                            <span class="flex items-center justify-end gap-1">
                                <Link :href="`/fees/vouchers/${v.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View voucher"><Eye class="h-4 w-4" /></Link>
                                <Link :href="printHref(v.id)" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print voucher"><Printer class="h-4 w-4" /></Link>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data?.length"><td colspan="9" class="px-4 py-8 text-center text-slate-400">No vouchers match these filters. Generate vouchers first.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="rows.links" />
    </AppLayout>
</template>
