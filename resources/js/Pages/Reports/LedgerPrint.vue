<script setup>
// Standalone printable student fee ledger (white-label header from the
// shared school/branch props, same pattern as Fees/ReceiptPrint.vue).
import AppLayout from '../../Layouts/AppLayout.vue'
import PrintHeader from '../Fees/PrintHeader.vue'
import LedgerEntries from './LedgerEntries.vue'
import { Link, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { ArrowLeft, FileDown, Printer } from 'lucide-vue-next'
import { btnGhost, btnPrimary, classLabel, fmtDate, fmtRs, generatedLabel, labelize } from './shared'
import { resolvePrintSettings } from '../../printSettings'

const props = defineProps({
    student: { type: Object, default: () => ({}) },
    entries: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
    pdfUrl: { type: String, default: '' },
    printUrl: { type: String, default: '' },
    school: { type: Object, default: null },
    branch: { type: Object, default: null },
    printSettings: { type: Object, default: null },
})

const page = usePage()
const school = computed(() => props.school ?? page.props.school ?? {})
const branch = computed(() => props.branch ?? page.props.currentBranch ?? {})
const ps = computed(() => resolvePrintSettings(props.printSettings, page.props))
const show = (key) => ps.value?.[key] !== false
const backHref = computed(() => (props.student?.id ? `/reports/ledger/${props.student.id}` : '/reports/ledger'))
const pdfHref = computed(() => props.pdfUrl || (props.student?.id ? `/reports/ledger/${props.student.id}/pdf` : ''))
const generated = generatedLabel()
function printPage() { window.print() }
</script>

<template>
    <AppLayout>
        <!-- Screen controls -->
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 print:hidden">
            <Link :href="backHref" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300 dark:hover:text-cyan-accent">
                <ArrowLeft class="h-4 w-4" /> Back to Fee Ledger
            </Link>
            <span class="flex gap-2">
                <a v-if="pdfHref" :href="pdfHref" :class="btnGhost" title="Download ledger PDF">
                    <FileDown class="h-4 w-4" /> PDF
                </a>
                <button type="button" :class="btnPrimary" title="Print this ledger" @click="printPage">
                    <Printer class="h-4 w-4" /> Print
                </button>
            </span>
        </div>

        <!-- Printable document -->
        <div class="mx-auto max-w-5xl bg-white p-6 text-sm text-slate-900 shadow-sm print:max-w-none print:p-0 print:shadow-none sm:p-8">
            <PrintHeader :school="school" :branch="branch" title="Student Fee Ledger" :print-settings="printSettings" />

            <div class="mt-4 grid gap-x-6 gap-y-1 sm:grid-cols-2">
                <p><span class="text-slate-500">Student:</span> <strong>{{ student.name ?? '—' }}</strong></p>
                <p v-if="show('show_admission_no')"><span class="text-slate-500">Admission No:</span> {{ student.admission_no ?? '—' }}</p>
                <p><span class="text-slate-500">Class / Section:</span> {{ classLabel(student) }}<span v-if="student.roll_no && show('show_roll_no')"> &bull; Roll {{ student.roll_no }}</span></p>
                <p><span class="text-slate-500">Guardian:</span> {{ student.guardian_name ?? '—' }}<span v-if="student.guardian_phone && show('show_guardian_phone')"> ({{ student.guardian_phone }})</span></p>
                <p v-if="student.admission_date"><span class="text-slate-500">Admission Date:</span> {{ fmtDate(student.admission_date) }}</p>
                <p v-if="student.status"><span class="text-slate-500">Status:</span> {{ labelize(student.status) }}</p>
            </div>

            <div class="mt-4 grid grid-cols-3 gap-3">
                <div class="rounded-lg border border-slate-300 p-3 text-center print:rounded-none">
                    <p class="text-base font-bold">{{ fmtRs(summary.total_due ?? 0) }}</p>
                    <p class="text-xs text-slate-500">Total Due<span v-if="summary.vouchers_count !== undefined"> ({{ summary.vouchers_count }} voucher(s))</span></p>
                </div>
                <div class="rounded-lg border border-slate-300 p-3 text-center print:rounded-none">
                    <p class="text-base font-bold">{{ fmtRs(summary.total_paid ?? 0) }}</p>
                    <p class="text-xs text-slate-500">Total Paid<span v-if="summary.payments_count !== undefined"> ({{ summary.payments_count }} payment(s))</span></p>
                </div>
                <div class="rounded-lg border border-slate-800 p-3 text-center print:rounded-none">
                    <p class="text-base font-bold">{{ fmtRs(summary.remaining ?? 0) }}</p>
                    <p class="text-xs text-slate-500">Remaining Balance</p>
                </div>
            </div>

            <LedgerEntries :entries="entries" :summary="summary" />

            <p class="mt-3 text-xs text-slate-500">
                Debit = amount charged on posted vouchers. Credit = payments received. Cancelled entries are shown struck through with their reason and do not affect the balance; draft vouchers are not due until posted.
            </p>
            <p class="mt-1 text-xs text-slate-400">Generated: {{ generated }}</p>
            <p v-if="ps?.footer_text" class="mt-2 text-xs text-slate-500">{{ ps.footer_text }}</p>

            <div class="mt-12 grid grid-cols-2 gap-8">
                <div><div class="border-t border-slate-400 pt-1 text-center text-xs text-slate-500">Parent / Guardian Signature</div></div>
                <div>
                    <img v-if="ps?.signature_url" :src="ps.signature_url" alt="" class="mx-auto -mt-8 mb-1 h-8 object-contain" />
                    <div class="border-t border-slate-400 pt-1 text-center text-xs text-slate-500">School Office Signature &amp; Stamp</div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
