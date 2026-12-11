<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ArrowLeft, Landmark, Pencil, Receipt, Trash2, X } from 'lucide-vue-next'
import { btnGhost, fmtRs, statusBadge } from '../shared'

const props = defineProps({
    student: { type: Object, required: true },
    registration: { type: Object, default: null },
    documents: { type: Array, default: () => [] },
    fee_summary: { type: Object, default: null },
    attendance: { type: Array, default: () => [] },
    history: { type: Array, default: () => [] },
    cancel_reason: { type: String, default: null },
    can: { type: Object, default: () => ({}) },
})

const canViewFees = computed(() => props.can?.view_fees ?? false)
const feeSummary = computed(() => ({
    total_due: 0, voucher_count: 0, paid: 0, paid_count: 0, pending: 0, pending_count: 0, recent_payments: [],
    ...(props.fee_summary ?? {}),
    recent_payments: props.fee_summary?.recent_payments ?? [],
}))
const tab = ref('personal')
const allTabs = [
    { key: 'personal', label: 'Personal' },
    { key: 'guardian', label: 'Guardian' },
    { key: 'academic', label: 'Academic' },
    { key: 'fee', label: 'Fee' },
    { key: 'attendance', label: 'Attendance' },
    { key: 'documents', label: 'Documents' },
    { key: 'history', label: 'History' },
]
const tabs = computed(() => allTabs.filter((t) => t.key !== 'fee' || canViewFees.value))

const showCancel = ref(false)
const cancelForm = useForm({ reason: '' })
function cancelAdmission() {
    cancelForm.post(`/students/admission/students/${props.student.id}/cancel`, { preserveScroll: true })
}
function destroyRow() {
    if (confirm('Delete this student? This cannot be undone.')) router.delete(`/students/admission/students/${props.student.id}`)
}

const reg = props.registration ?? {}
const personal = [
    ['Full Name', props.student.name],
    ['Date of Birth', props.student.date_of_birth],
    ['Gender', props.student.gender],
    ['Address', props.student.address],
    ['Category', reg.category],
    ['Religion', reg.religion],
    ['Medium', reg.medium],
]
const guardian = [
    ['Guardian Name', props.student.guardian_name],
    ['Guardian Phone', props.student.guardian_phone],
    ['Guardian CNIC', reg.guardian_cnic],
    ['Relation', reg.guardian_relation],
    ['Occupation', reg.guardian_occupation],
    ['WhatsApp', reg.whatsapp],
]
const academic = [
    ['Admission No.', props.student.admission_no],
    ['Roll No.', props.student.roll_no],
    ['Class / Section', props.student.class + '-' + props.student.section],
    ['Admission Date', props.student.admission_date],
    ['Session', reg.session],
    ['Academic Year', reg.academic_year],
    ['Previous School', reg.previous_school],
    ['Fee Type', reg.fee_type],
    ['Registration No.', reg.reg_no],
]
</script>

<template>
    <AppLayout>
        <Link href="/students/admission/admitted" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Admitted Students
        </Link>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ student.name }} <span class="text-base font-normal text-slate-400">{{ student.admission_no }} &bull; Roll {{ student.roll_no }}</span></h1>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(student.status)">{{ student.status }}</span>
                    <span class="text-slate-500 dark:text-slate-400">Class {{ student.class }}-{{ student.section }} &bull; {{ student.guardian_phone }}</span>
                </p>
                <p v-if="cancel_reason" class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                    Admission cancelled — reason: {{ cancel_reason }}
                </p>
            </div>
            <div v-if="can.manage || canViewFees" class="flex flex-wrap gap-2">
                <Link v-if="canViewFees" :href="`/fees/collection?student=${student.id}`" class="inline-flex items-center gap-1.5 rounded-lg bg-rose-accent px-3 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-rose-accent-dark dark:bg-cyan-accent dark:text-night"><Receipt class="h-4 w-4" /> Fee Collection</Link>
                <Link v-if="canViewFees" :href="`/reports/ledger/${student.id}`" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900"><Landmark class="h-4 w-4" /> Fee Ledger</Link>
                <Link v-if="can.manage" :href="`/students/admission/students/${student.id}/edit`" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900"><Pencil class="h-4 w-4" /> Edit</Link>
                <button v-if="can.manage && student.status === 'admitted'" @click="showCancel = !showCancel" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900"><X class="h-4 w-4" /> Cancel Admission</button>
                <button v-if="can.manage" @click="destroyRow" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900"><Trash2 class="h-4 w-4" /> Delete</button>
            </div>
        </div>

        <form v-if="showCancel" @submit.prevent="cancelAdmission" class="mt-3 max-w-xl rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30">
            <label class="mb-1 block text-sm font-medium text-red-800 dark:text-red-300">Cancellation reason (required)</label>
            <textarea v-model="cancelForm.reason" rows="2" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none dark:border-night-border dark:bg-night-page"></textarea>
            <p v-if="cancelForm.errors.reason" class="mt-1 text-xs text-red-600">{{ cancelForm.errors.reason }}</p>
            <button type="submit" :disabled="cancelForm.processing" class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700">Confirm Cancel</button>
        </form>

        <div class="mt-4 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-night-border">
            <button v-for="t in tabs" :key="t.key" @click="tab = t.key" :class="['shrink-0 rounded-t-lg px-4 py-2 text-sm font-medium transition', tab === t.key ? 'border-b-2 border-rose-accent text-rose-accent dark:border-cyan-accent dark:text-cyan-accent' : 'text-slate-500 hover:text-slate-800 dark:text-slate-400']">{{ t.label }}</button>
        </div>

        <div v-if="['personal', 'guardian', 'academic'].includes(tab)" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="[label, value] in (tab === 'personal' ? personal : tab === 'guardian' ? guardian : academic)" :key="label">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ label }}</dt>
                    <dd class="mt-0.5 text-sm">{{ value ?? '—' }}</dd>
                </div>
            </dl>
        </div>

        <div v-if="tab === 'fee' && canViewFees" class="mt-4 space-y-4">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold">{{ fmtRs(feeSummary.total_due) }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Total Due ({{ feeSummary.voucher_count }} vouchers)</p></div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-emerald-600">{{ fmtRs(feeSummary.paid) }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Paid ({{ feeSummary.paid_count }} vouchers)</p></div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-amber-600">{{ fmtRs(feeSummary.pending) }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Pending ({{ feeSummary.pending_count }} vouchers)</p></div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold">{{ feeSummary.recent_payments.length }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Recent Payments Shown</p></div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
                <table class="w-full text-sm">
                    <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                        <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                            <th class="px-3 py-2 font-semibold">Receipt No.</th>
                            <th class="px-3 py-2 font-semibold">Method</th>
                            <th class="px-3 py-2 font-semibold">Date</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2 text-right font-semibold">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in feeSummary.recent_payments" :key="p.receipt_no" class="border-t border-slate-100 dark:border-night-border">
                            <td class="px-3 py-2">{{ p.receipt_no }}</td>
                            <td class="px-3 py-2 capitalize">{{ p.method }}</td>
                            <td class="px-3 py-2">{{ p.paid_at }}</td>
                            <td class="px-3 py-2">
                                <span v-if="p.status" class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(p.status)">{{ p.status }}</span>
                                <span v-else>—</span>
                                <span v-if="p.cancel_reason" class="block text-xs text-red-600 dark:text-red-400">{{ p.cancel_reason }}</span>
                            </td>
                            <td class="px-3 py-2 text-right">{{ fmtRs(p.amount) }}</td>
                        </tr>
                        <tr v-if="!feeSummary.recent_payments.length"><td colspan="5" class="px-4 py-8 text-center text-slate-400">No fee payments yet. The full ledger lives in Reports &amp; Ledger.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="tab === 'attendance'" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <p class="py-6 text-center text-sm text-slate-400">No attendance records for this student yet.</p>
        </div>

        <div v-if="tab === 'documents'" class="mt-4 rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Document</th>
                        <th class="px-3 py-2 font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="d in documents" :key="d.type" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2 capitalize">{{ d.type.replace('_', ' ') }}</td>
                        <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(d.status)">{{ d.status }}</span></td>
                    </tr>
                    <tr v-if="!documents.length"><td colspan="2" class="px-4 py-8 text-center text-slate-400">No documents recorded.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="tab === 'history'" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <ul v-if="history.length" class="space-y-3">
                <li v-for="h in history" :key="h.id" class="flex items-start gap-3 border-b border-slate-100 pb-3 last:border-0 dark:border-night-border">
                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-accent"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm">{{ h.description }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ h.user ?? 'System' }} &bull; {{ h.time }}</span>
                    </span>
                </li>
            </ul>
            <p v-else class="py-6 text-center text-sm text-slate-400">No history yet.</p>
        </div>
    </AppLayout>
</template>
