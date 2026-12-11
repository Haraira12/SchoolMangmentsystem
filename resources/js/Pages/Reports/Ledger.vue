<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import ReportShell from './ReportShell.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Eye, Landmark, Printer, RotateCcw, Search } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, classLabel, emptyRowCls, filterBarCls, filtersLine,
    fmtRs, iconBtnCls, inputCls, isPaginated, normalizeOptions, num,
    reportTableWrapCls, reportTdCls, reportThCls, rowsOf, tbodyRowCls, theadRowCls,
} from './shared'

const props = defineProps({
    // Contract: `students` paginator. Backend currently sends the same
    // paginator as `rows` plus summary/exportUrls — accept both.
    students: { type: [Array, Object], default: null },
    rows: { type: [Array, Object], default: null },
    summary: { type: [Array, Object], default: () => [] },
    exportUrls: { type: Object, default: null },
    filters: { type: [Object, Array], default: () => ({}) },
    options: { type: Object, default: () => ({}) },
})

const f = ref({
    search: props.filters.search ?? '', class: props.filters.class ?? '',
    section: props.filters.section ?? '',
})
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const sectionOptions = computed(() => normalizeOptions(props.options?.sections, 'Section'))

const paginator = computed(() => props.students ?? props.rows ?? [])
const list = computed(() => rowsOf(paginator.value))
const line = computed(() => filtersLine(f.value, {
    search: ['Search'], class: ['Class'], section: ['Section'],
}))

function apply() { applyFilters('/reports/ledger', f.value) }
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(apply, 400) }
function reset() {
    f.value = { search: '', class: '', section: '' }
    apply()
}
function openLedger(id) {
    if (id) router.visit(`/reports/ledger/${id}`)
}
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Student Fee Ledger" :icon="Landmark"
            description="Search a student and open their complete fee account — every voucher and payment with running balance."
            :summary="summary" :export-urls="exportUrls ?? {}" :filters-line="line"
        >
            <template #filters>
                <form @submit.prevent="apply" :class="filterBarCls">
                    <div class="relative min-w-64 flex-1">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input v-model="f.search" @input="onSearch" type="search" placeholder="Search student name, admission no., roll, guardian…" :class="inputCls" class="w-full pl-9" />
                    </div>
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
                            <th :class="reportThCls" class="text-right">Total Due</th>
                            <th :class="reportThCls" class="text-right">Total Paid</th>
                            <th :class="reportThCls" class="text-right">Remaining</th>
                            <th :class="reportThCls" class="text-right print:hidden">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="r in list" :key="r.id" :class="tbodyRowCls"
                            class="cursor-pointer print:cursor-auto" title="Open fee ledger"
                            @click="openLedger(r.id)"
                        >
                            <td :class="reportTdCls">
                                <span class="block font-medium">{{ r.name ?? '—' }}</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ r.admission_no ?? '—' }}<span v-if="r.roll_no"> &bull; Roll {{ r.roll_no }}</span></span>
                            </td>
                            <td :class="reportTdCls" class="whitespace-nowrap">{{ classLabel(r) }}</td>
                            <td :class="reportTdCls">
                                <span class="block">{{ r.guardian_name ?? '—' }}</span>
                                <span v-if="r.guardian_phone" class="block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">{{ r.guardian_phone }}</span>
                            </td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(r.total_due ?? 0) }}</td>
                            <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums text-emerald-600 dark:text-emerald-400 print:text-slate-900">{{ fmtRs(r.total_paid ?? 0) }}</td>
                            <td :class="[reportTdCls, num(r.remaining) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400']"
                                class="whitespace-nowrap text-right font-semibold tabular-nums print:text-slate-900">
                                {{ fmtRs(r.remaining ?? 0) }}
                            </td>
                            <td :class="reportTdCls" class="print:hidden" @click.stop>
                                <span class="flex items-center justify-end gap-1">
                                    <Link :href="`/reports/ledger/${r.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="Open fee ledger"><Eye class="h-4 w-4" /></Link>
                                    <Link :href="`/reports/ledger/${r.id}/print`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print fee ledger"><Printer class="h-4 w-4" /></Link>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!list.length"><td colspan="7" :class="emptyRowCls">No students found for the selected filters.</td></tr>
                    </tbody>
                </table>
            </div>
            <div v-if="isPaginated(paginator)" class="print:hidden">
                <p class="mt-3 text-center text-xs text-slate-400">Showing {{ list.length }} of {{ paginator.total }} student(s)</p>
                <Pagination :links="paginator.links" />
            </div>
        </ReportShell>
    </AppLayout>
</template>
