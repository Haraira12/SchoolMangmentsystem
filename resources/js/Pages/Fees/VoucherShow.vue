<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ReasonModal from './ReasonModal.vue'
import SummaryCard from './SummaryCard.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ArrowLeft, Printer, Receipt, Send, X } from 'lucide-vue-next'
import {
    badgeCls, btnGhost, btnPrimary, cardCls, classSection, fmtDate, fmtMonth, fmtRs,
    iconBtnCls, labelize, studentOf, tableWrapCls, tdCls, thCls, useBusinessError,
} from './shared'

const props = defineProps({
    voucher: { type: Object, default: () => ({}) },
    payments: { type: Array, default: () => [] },
    history: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const v = computed(() => props.voucher ?? {})
const student = computed(() => studentOf(v.value))
const lifecycle = computed(() => v.value.lifecycle_status ?? v.value.status ?? '')
const tab = ref('summary')
const tabs = [
    { key: 'summary', label: 'Summary' },
    { key: 'items', label: 'Fee Items' },
    { key: 'payments', label: 'Payments' },
    { key: 'history', label: 'History' },
]

function postOne() {
    if (!confirm(`Post voucher ${v.value.voucher_no ?? '#' + v.value.id}?`)) return
    businessError.value = ''
    router.post(`/fees/posting/${v.value.id}/post`, {}, { preserveScroll: true })
}
const showCancel = ref(false)
const cancelForm = useForm({ reason: '' })
function submitCancel(reason) {
    businessError.value = ''
    cancelForm.reason = reason
    cancelForm.post(`/fees/posting/${v.value.id}/cancel`, { preserveScroll: true, onSuccess: () => { showCancel.value = false } })
}
</script>

<template>
    <AppLayout>
        <Link href="/fees/posting" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Voucher Posting
        </Link>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Voucher {{ v.voucher_no ?? ('#' + v.id) }}
                    <span class="text-base font-normal text-slate-400">{{ v.month_label ?? fmtMonth(v.month) }}</span>
                </h1>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                    <span :class="badgeCls(lifecycle)">{{ labelize(lifecycle) }}</span>
                    <span v-if="v.status && v.lifecycle_status && v.status !== v.lifecycle_status" :class="badgeCls(v.status)">{{ labelize(v.status) }}</span>
                    <span class="text-slate-500 dark:text-slate-400">{{ student.name }} &bull; Class {{ classSection(student) }} &bull; Roll {{ student.roll_no }} &bull; {{ student.admission_no }}</span>
                </p>
                <p v-if="lifecycle === 'cancelled' && v.cancel_reason" class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                    Voucher cancelled — reason: {{ v.cancel_reason }}
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link :href="`/fees/printing/voucher/${v.id}`" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900"><Printer class="h-4 w-4" /> Print</Link>
                <Link v-if="student.id" :href="`/fees/collection?student=${student.id}`" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900"><Receipt class="h-4 w-4" /> Collect</Link>
                <button v-if="canManage && lifecycle === 'draft'" type="button" :class="btnPrimary" @click="postOne"><Send class="h-4 w-4" /> Post Voucher</button>
                <button v-if="canManage && lifecycle !== 'cancelled'" type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" @click="showCancel = true"><X class="h-4 w-4" /> Cancel Voucher</button>
            </div>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <SummaryCard label="Total Due" :value="fmtRs(v.total_due)" />
            <SummaryCard label="Paid" :value="fmtRs(v.paid_amount ?? 0)" tone="text-emerald-600 dark:text-emerald-400" />
            <SummaryCard label="Remaining" :value="fmtRs(v.remaining ?? v.total_due)" tone="text-amber-600 dark:text-amber-400" />
            <SummaryCard label="Due Date" :value="fmtDate(v.due_date)" :sub="v.posted_at ? 'posted ' + fmtDate(v.posted_at) : ''" />
        </div>

        <div class="mt-4 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-night-border">
            <button v-for="t in tabs" :key="t.key" @click="tab = t.key"
                :class="['shrink-0 rounded-t-lg px-4 py-2 text-sm font-medium transition', tab === t.key ? 'border-b-2 border-rose-accent text-rose-accent dark:border-cyan-accent dark:text-cyan-accent' : 'text-slate-500 hover:text-slate-800 dark:text-slate-400']">{{ t.label }}</button>
        </div>

        <div v-if="tab === 'summary'" :class="cardCls" class="mt-4 p-4">
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="[label, value] in [
                    ['Student', student.name], ['Admission No.', student.admission_no], ['Roll No.', student.roll_no],
                    ['Class / Section', classSection(student)], ['Guardian Phone', student.guardian_phone || '—'],
                    ['Month', v.month_label ?? fmtMonth(v.month)], ['Due Date', fmtDate(v.due_date)],
                    ['Posted At', v.posted_at ? fmtDate(v.posted_at) : '—'],
                    ['Fee Amount', fmtRs(v.fee_amount)], ['Discount', v.discount ? '− ' + fmtRs(v.discount) : '—'],
                    ['Late Fee', v.late_fee ? fmtRs(v.late_fee) : '—'], ['Total Due', fmtRs(v.total_due)],
                    ['Paid', fmtRs(v.paid_amount ?? 0)], ['Remaining', fmtRs(v.remaining ?? v.total_due)],
                ]" :key="label">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ label }}</dt>
                    <dd class="mt-0.5 text-sm">{{ value ?? '—' }}</dd>
                </div>
            </dl>
        </div>

        <div v-if="tab === 'items'" :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700"><tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                    <th :class="thCls">Fee Head</th><th :class="thCls">Type</th><th :class="thCls">Frequency</th><th :class="thCls" class="text-right">Amount</th>
                </tr></thead>
                <tbody>
                    <tr v-for="(item, i) in (v.items ?? [])" :key="item.id ?? i" class="border-t border-slate-100 dark:border-night-border">
                        <td :class="tdCls" class="font-medium">{{ item.name ?? labelize(item.fee_type) }}</td>
                        <td :class="tdCls">{{ labelize(item.fee_type) }}</td>
                        <td :class="tdCls">{{ labelize(item.frequency) }}</td>
                        <td :class="tdCls" class="text-right">{{ fmtRs(item.amount) }}</td>
                    </tr>
                    <tr v-if="!(v.items ?? []).length"><td colspan="4" class="px-4 py-8 text-center text-slate-400">No fee items on this voucher.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="tab === 'payments'" :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700"><tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                    <th :class="thCls">Receipt No.</th><th :class="thCls">Method</th><th :class="thCls">Date</th>
                    <th :class="thCls">Status</th><th :class="thCls" class="text-right">Amount</th><th :class="thCls" class="text-right">Actions</th>
                </tr></thead>
                <tbody>
                    <tr v-for="p in payments" :key="p.id ?? p.receipt_no" class="border-t border-slate-100 dark:border-night-border">
                        <td :class="tdCls">{{ p.receipt_no ?? ('#' + p.id) }}</td>
                        <td :class="tdCls">{{ labelize(p.method) }}</td>
                        <td :class="tdCls">{{ fmtDate(p.paid_at) }}</td>
                        <td :class="tdCls">
                            <span v-if="p.status" :class="badgeCls(p.status)">{{ labelize(p.status) }}</span><span v-else>—</span>
                            <span v-if="p.cancel_reason" class="block text-xs text-red-600 dark:text-red-400">{{ p.cancel_reason }}</span>
                        </td>
                        <td :class="tdCls" class="text-right font-medium">{{ fmtRs(p.amount) }}</td>
                        <td :class="tdCls">
                            <span class="flex justify-end">
                                <Link v-if="p.id" :href="`/fees/collection/receipt/${p.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print receipt"><Printer class="h-4 w-4" /></Link>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!payments.length"><td colspan="6" class="px-4 py-8 text-center text-slate-400">No payments against this voucher yet.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="tab === 'history'" :class="cardCls" class="mt-4 p-4">
            <ul v-if="history.length" class="space-y-3">
                <li v-for="(h, i) in history" :key="h.id ?? i" class="flex items-start gap-3 border-b border-slate-100 pb-3 last:border-0 dark:border-night-border">
                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-accent dark:bg-cyan-accent"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm">{{ h.description ?? h.action ?? labelize(h.event) }}</span>
                        <span v-if="h.reason" class="block text-xs text-red-600 dark:text-red-400">Reason: {{ h.reason }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ h.user ?? 'System' }} &bull; {{ fmtDate(h.time ?? h.created_at) }}</span>
                    </span>
                </li>
            </ul>
            <p v-else class="py-6 text-center text-sm text-slate-400">No history yet.</p>
        </div>

        <ReasonModal :show="showCancel" title="Cancel Voucher"
            :message="`Voucher ${v.voucher_no ?? '#' + v.id} will be cancelled and can no longer be collected against.`"
            :processing="cancelForm.processing" :error="cancelForm.errors.reason ?? ''"
            @close="showCancel = false" @confirm="submitCancel" />
    </AppLayout>
</template>
