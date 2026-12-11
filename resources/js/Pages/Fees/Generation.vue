<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import SummaryCard from './SummaryCard.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Eye, FileText, Printer } from 'lucide-vue-next'
import {
    applyFilters, badgeCls, btnPrimary, classSection, filterBarCls, fmtMonth, fmtRs,
    iconBtnCls, inputCls, normalizeOptions, studentOf, tableWrapCls, tdCls, thCls, useBusinessError,
} from './shared'

const props = defineProps({
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    preview: { type: Object, default: () => ({}) },
    recent_vouchers: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const sectionOptions = computed(() => normalizeOptions(props.options?.sections))
const monthOptions = computed(() => normalizeOptions(props.options?.months).map((o) => ({ value: o.value, label: o.label === String(o.value) ? fmtMonth(o.value) : o.label })))

const f = ref({ month: props.filters.month ?? props.preview?.month ?? '', class: props.filters.class ?? '', section: props.filters.section ?? '' })
function onFilter() { applyFilters('/fees/generation', f.value) }

const pv = computed(() => props.preview ?? {})
const previewStudents = computed(() => pv.value.students ?? [])
const eligible = computed(() => pv.value.eligible_count ?? previewStudents.value.length ?? 0)

const form = useForm({})
function generate() {
    businessError.value = ''
    form.transform(() => ({ month: f.value.month, class: f.value.class || null, section: f.value.section || null }))
        .post('/fees/generation', { preserveScroll: true })
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><FileText class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Voucher Generation</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Preview {{ pv.month_label ?? fmtMonth(f.month) }} vouchers, then generate drafts for allocated students.</p>
            </div>
            <button v-if="canManage" type="button" :disabled="form.processing || !eligible" :class="btnPrimary" @click="generate">
                <FileText class="h-4 w-4" /> Generate {{ eligible }} Voucher{{ eligible === 1 ? '' : 's' }}
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <div :class="filterBarCls">
            <select v-if="monthOptions.length" v-model="f.month" @change="onFilter" :class="inputCls" title="Month">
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
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">Generated vouchers start as drafts — post them from Voucher Posting.</span>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <SummaryCard label="Eligible Students" :value="eligible" tone="text-emerald-600 dark:text-emerald-400" />
            <SummaryCard label="Already Generated" :value="pv.already_exists_count ?? 0" />
            <SummaryCard label="No Allocation" :value="pv.no_allocation_count ?? 0" tone="text-amber-600 dark:text-amber-400" />
            <SummaryCard label="Total Due" :value="fmtRs(pv.total_due ?? pv.total_amount)" :sub="[pv.total_discount ? 'discount ' + fmtRs(pv.total_discount) : '', pv.total_late_fee ? 'late fee ' + fmtRs(pv.total_late_fee) : ''].filter(Boolean).join(' · ')" />
        </div>
        <p v-if="pv.total_amount !== undefined" class="mt-2 text-xs text-slate-500 dark:text-slate-400">
            Fee amount {{ fmtRs(pv.total_amount) }}<span v-if="pv.total_discount"> &minus; discount {{ fmtRs(pv.total_discount) }}</span><span v-if="pv.total_late_fee"> + late fee {{ fmtRs(pv.total_late_fee) }}</span> = {{ fmtRs(pv.total_due) }} total due.
        </p>

        <h2 class="mt-4 text-base font-semibold">Preview — {{ pv.month_label ?? fmtMonth(f.month) }}</h2>
        <div :class="tableWrapCls" class="mt-2">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th :class="thCls">Student</th><th :class="thCls">Class</th>
                        <th :class="thCls" class="text-right">Fee</th><th :class="thCls" class="text-right">Discount</th>
                        <th :class="thCls" class="text-right">Late Fee</th><th :class="thCls" class="text-right">Total Due</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(s, i) in previewStudents" :key="studentOf(s).id ?? i" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td :class="tdCls">
                            <span class="block font-medium">{{ studentOf(s).name }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ studentOf(s).admission_no }} &bull; Roll {{ studentOf(s).roll_no }}</span>
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap">Class {{ classSection(studentOf(s)) }}</td>
                        <td :class="tdCls" class="text-right">{{ fmtRs(s.fee_amount ?? s.amount ?? s.monthly_total) }}</td>
                        <td :class="tdCls" class="text-right">{{ s.discount ? '− ' + fmtRs(s.discount) : '—' }}</td>
                        <td :class="tdCls" class="text-right">{{ s.late_fee ? fmtRs(s.late_fee) : '—' }}</td>
                        <td :class="tdCls" class="text-right font-medium">{{ fmtRs(s.total_due ?? s.total ?? s.total_preview) }}</td>
                    </tr>
                    <tr v-if="!previewStudents.length"><td colspan="6" class="px-4 py-8 text-center text-slate-400">No eligible students for this month and filter. Check allocations, or vouchers may already exist.</td></tr>
                </tbody>
            </table>
        </div>

        <h2 class="mt-4 text-base font-semibold">Recent Vouchers</h2>
        <div :class="tableWrapCls" class="mt-2">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th :class="thCls">Voucher</th><th :class="thCls">Student</th><th :class="thCls">Month</th>
                        <th :class="thCls" class="text-right">Total Due</th><th :class="thCls">Status</th><th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="v in recent_vouchers" :key="v.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td :class="tdCls" class="font-medium">{{ v.voucher_no ?? ('#' + v.id) }}</td>
                        <td :class="tdCls">{{ studentOf(v).name }} <span class="text-xs text-slate-500 dark:text-slate-400">Class {{ classSection(studentOf(v)) }}</span></td>
                        <td :class="tdCls">{{ v.month_label ?? fmtMonth(v.month) }}</td>
                        <td :class="tdCls" class="text-right font-medium">{{ fmtRs(v.total_due) }}</td>
                        <td :class="tdCls"><span :class="badgeCls(v.lifecycle_status ?? v.status)">{{ v.lifecycle_status ?? v.status ?? '—' }}</span></td>
                        <td :class="tdCls">
                            <span class="flex items-center justify-end gap-1">
                                <Link :href="`/fees/vouchers/${v.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View voucher"><Eye class="h-4 w-4" /></Link>
                                <Link :href="`/fees/printing/voucher/${v.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print voucher"><Printer class="h-4 w-4" /></Link>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!recent_vouchers.length"><td colspan="6" class="px-4 py-8 text-center text-slate-400">No vouchers generated yet.</td></tr>
                </tbody>
            </table>
        </div>
    </AppLayout>
</template>
