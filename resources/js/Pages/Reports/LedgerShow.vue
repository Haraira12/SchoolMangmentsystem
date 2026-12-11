<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import LedgerEntries from './LedgerEntries.vue'
import ReportShell from './ReportShell.vue'
import { Link } from '@inertiajs/vue3'
import { computed } from 'vue'
import { FileDown, Landmark, Printer } from 'lucide-vue-next'
import {
    btnGhost, cardCls, classLabel, fmtDate, fmtRs, labelize, num, reportBadgeCls,
} from './shared'

const props = defineProps({
    student: { type: Object, default: () => ({}) },
    entries: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    pdfUrl: { type: String, default: '' },
    printUrl: { type: String, default: '' },
})

const printHref = computed(() => props.printUrl || (props.student?.id ? `/reports/ledger/${props.student.id}/print` : ''))
const pdfHref = computed(() => props.pdfUrl || (props.student?.id ? `/reports/ledger/${props.student.id}/pdf` : ''))
const cards = computed(() => [
    {
        label: 'Total Due', value: fmtRs(props.summary.total_due ?? 0),
        sub: props.summary.vouchers_count !== undefined ? `${props.summary.vouchers_count} voucher(s)` : '',
    },
    {
        label: 'Total Paid', value: fmtRs(props.summary.total_paid ?? 0),
        sub: props.summary.payments_count !== undefined ? `${props.summary.payments_count} payment(s)` : '',
    },
    {
        label: 'Remaining Balance', value: fmtRs(props.summary.remaining ?? 0),
        sub: num(props.summary.remaining) > 0 ? 'payable' : 'fully paid',
        tone: num(props.summary.remaining) > 0 ? 'text-amber-600 dark:text-amber-400 print:text-amber-700' : 'text-emerald-600 dark:text-emerald-400 print:text-emerald-700',
    },
])
const printLine = computed(() => [
    props.student?.name, props.student?.admission_no,
    `Class ${classLabel(props.student)}`, props.student?.roll_no ? `Roll ${props.student.roll_no}` : '',
].filter(Boolean).join('  •  '))
</script>

<template>
    <AppLayout>
        <ReportShell
            title="Student Fee Ledger" :icon="Landmark"
            description="Complete fee account — vouchers, discounts, late fees and payments with running balance."
            :summary="cards" :show-exports="false" :show-print="false"
            back-href="/reports/ledger" back-label="Back to Student Fee Ledger"
            :filters-line="printLine"
        >
            <template #actions>
                <Link v-if="printHref" :href="printHref" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Open printable ledger"><Printer class="h-4 w-4" /> Print
                </Link>
                <a v-if="pdfHref" :href="pdfHref" :class="btnGhost" title="Download ledger PDF">
                    <FileDown class="h-4 w-4" /> PDF
                </a>
            </template>

            <!-- Student header -->
            <div :class="cardCls" class="mt-4 flex flex-wrap items-start justify-between gap-3 p-4 print:mt-3 print:rounded-none print:border-slate-300 print:bg-white print:shadow-none">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold print:text-slate-900">{{ student.name ?? '—' }}
                        <span class="text-sm font-normal text-slate-400 print:text-slate-600">{{ student.admission_no ?? '' }}<span v-if="student.roll_no"> &bull; Roll {{ student.roll_no }}</span></span>
                    </h2>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500 dark:text-slate-400 print:text-slate-700">
                        <span>Class {{ classLabel(student) }}</span>
                        <span v-if="student.guardian_name">&bull; Guardian: {{ student.guardian_name }}<span v-if="student.guardian_phone"> ({{ student.guardian_phone }})</span></span>
                        <span v-if="student.admission_date">&bull; Admitted {{ fmtDate(student.admission_date) }}</span>
                    </p>
                </div>
                <span v-if="student.status" :class="reportBadgeCls(student.status)">{{ labelize(student.status) }}</span>
            </div>

            <LedgerEntries :entries="entries" :summary="summary" />

            <p class="mt-3 text-xs text-slate-400 print:text-slate-600">
                Debit = amount charged on posted vouchers. Credit = payments received. Cancelled entries are shown struck through and do not affect the balance; draft vouchers are not due until posted.
            </p>
        </ReportShell>
    </AppLayout>
</template>
