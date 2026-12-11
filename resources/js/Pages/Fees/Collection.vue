<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ReasonModal from './ReasonModal.vue'
import SummaryCard from './SummaryCard.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Eye, Printer, Receipt, Search, X } from 'lucide-vue-next'
import {
    badgeCls, btnGhost, btnPrimary, cardCls, classSection, errCls, fmtDate, fmtMonth, fmtRs,
    iconBtnCls, iconBtnDangerCls, inputCls, labelCls, labelize, normalizeOptions, num,
    studentOf, tableWrapCls, tdCls, thCls, useBusinessError,
} from './shared'

const props = defineProps({
    filters: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    search_results: { type: Object, default: () => ({ students: [], vouchers: [] }) },
    selected_student: { type: Object, default: null },
    vouchers: { type: Array, default: () => [] },
    payments: { type: Array, default: () => [] },
    recent_payments: { type: Array, default: () => [] },
    options: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const methodOptions = computed(() => {
    const opts = normalizeOptions(props.options?.methods)
    return opts.length ? opts : [{ value: 'cash', label: 'Cash' }, { value: 'bank', label: 'Bank' }, { value: 'card', label: 'Card' }]
})
const resultStudents = computed(() => props.search_results?.students ?? [])
const resultVouchers = computed(() => props.search_results?.vouchers ?? [])
const selected = computed(() => (props.selected_student ? studentOf({ student: props.selected_student }) : null))

const search = ref(props.filters.search ?? '')
function doSearch() {
    router.get('/fees/collection', search.value ? { search: search.value } : {}, { preserveState: true, replace: true, preserveScroll: true })
}
let timer = null
function onSearchInput() { clearTimeout(timer); timer = setTimeout(doSearch, 400) }

// ---- Collect form (per selected voucher) ----
const collecting = ref(null)
const today = new Date().toISOString().slice(0, 10)
const form = useForm({ fee_voucher_id: null, amount: '', method: 'cash', paid_at: today })
function openCollect(v) {
    collecting.value = v
    form.clearErrors()
    form.fee_voucher_id = v.id
    form.amount = num(v.remaining ?? v.total_due)
    form.method = methodOptions.value[0]?.value ?? 'cash'
    form.paid_at = today
}
const lifecycle = (v) => v.lifecycle_status ?? v.status ?? ''
const collectible = (v) => lifecycle(v) === 'posted' && num(v.remaining ?? v.total_due) > 0
function submitCollect() {
    businessError.value = ''
    form.transform((data) => ({ ...data, amount: Number(data.amount) }))
        .post('/fees/collection', { preserveScroll: true })
}

// ---- Cancel payment ----
const cancelling = ref(null)
const cancelForm = useForm({ reason: '' })
function submitCancel(reason) {
    businessError.value = ''
    cancelForm.reason = reason
    cancelForm.post(`/fees/collection/payments/${cancelling.value.id}/cancel`, {
        preserveScroll: true,
        onSuccess: () => { cancelling.value = null },
    })
}
const paymentStudent = (p) => studentOf(p)
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Receipt class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Fee Collection &amp; Receipt</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Search a student or voucher, collect against a posted voucher, and print the receipt.</p>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <SummaryCard label="Collected Today" :value="fmtRs(summary.today_collected ?? 0)" :sub="summary.today_count !== undefined ? summary.today_count + ' payment(s)' : ''" tone="text-emerald-600 dark:text-emerald-400" />
            <SummaryCard :label="'Collected — ' + (summary.month_label ?? fmtMonth(summary.month))" :value="fmtRs(summary.month_collected ?? 0)" />
            <SummaryCard :label="'Pending — ' + (summary.month_label ?? fmtMonth(summary.month))" :value="fmtRs(summary.month_pending ?? 0)" tone="text-amber-600 dark:text-amber-400" />
            <SummaryCard :label="'Due — ' + (summary.month_label ?? fmtMonth(summary.month))" :value="fmtRs(summary.month_due ?? 0)" />
        </div>

        <!-- Search -->
        <form @submit.prevent="doSearch" class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-64 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" @input="onSearchInput" type="search" placeholder="Search student name, admission no., roll, voucher no.…" :class="inputCls" class="w-full pl-9" />
            </div>
            <button type="submit" :class="btnPrimary"><Search class="h-4 w-4" /> Search</button>
            <Link v-if="selected || search" href="/fees/collection" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900"><X class="h-4 w-4" /> Clear</Link>
        </form>

        <!-- Search results -->
        <div v-if="resultStudents.length || resultVouchers.length" class="mt-4 grid gap-3 lg:grid-cols-2">
            <div v-if="resultStudents.length" :class="cardCls" class="overflow-hidden">
                <h2 class="border-b border-slate-100 px-3 py-2 text-sm font-semibold dark:border-night-border">Students</h2>
                <Link v-for="s in resultStudents" :key="studentOf(s).id" :href="`/fees/collection?student=${studentOf(s).id}`"
                    class="flex items-center justify-between gap-3 border-b border-slate-100 px-3 py-2 text-sm transition last:border-0 hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                    <span>
                        <span class="block font-medium">{{ studentOf(s).name }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ studentOf(s).admission_no }} &bull; Class {{ classSection(studentOf(s)) }} &bull; Roll {{ studentOf(s).roll_no }}</span>
                    </span>
                    <span v-if="s.remaining !== undefined || s.pending !== undefined" class="font-medium text-amber-600 dark:text-amber-400">{{ fmtRs(s.remaining ?? s.pending) }}</span>
                </Link>
            </div>
            <div v-if="resultVouchers.length" :class="cardCls" class="overflow-hidden">
                <h2 class="border-b border-slate-100 px-3 py-2 text-sm font-semibold dark:border-night-border">Vouchers</h2>
                <Link v-for="v in resultVouchers" :key="v.id" :href="`/fees/collection?voucher=${v.id}`"
                    class="flex items-center justify-between gap-3 border-b border-slate-100 px-3 py-2 text-sm transition last:border-0 hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                    <span>
                        <span class="block font-medium">{{ v.voucher_no ?? ('#' + v.id) }} — {{ studentOf(v).name }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ v.month_label ?? fmtMonth(v.month) }} &bull; Class {{ classSection(studentOf(v)) }} &bull; {{ labelize(lifecycle(v)) }}</span>
                    </span>
                    <span class="font-medium">{{ fmtRs(v.remaining ?? v.total_due) }}</span>
                </Link>
            </div>
        </div>
        <p v-else-if="search && !selected" class="mt-4 rounded-xl border border-slate-200 bg-white px-4 py-6 text-center text-sm text-slate-400 dark:border-night-border dark:bg-night-card">No student or voucher matches “{{ search }}”.</p>

        <!-- Selected student -->
        <template v-if="selected">
            <div :class="cardCls" class="mt-4 flex flex-wrap items-center justify-between gap-3 p-4">
                <div>
                    <h2 class="text-lg font-semibold">{{ selected.name }}</h2>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ selected.admission_no }} &bull; Class {{ classSection(selected) }} &bull; Roll {{ selected.roll_no }}<span v-if="selected.guardian_phone"> &bull; {{ selected.guardian_phone }}</span></p>
                </div>
                <Link :href="`/students/admission/students/${selected.id}`" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900"><Eye class="h-4 w-4" /> Student Profile</Link>
            </div>

            <h2 class="mt-4 text-base font-semibold">Vouchers</h2>
            <div :class="tableWrapCls" class="mt-2">
                <table class="w-full text-sm">
                    <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700"><tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th :class="thCls">Voucher</th><th :class="thCls">Month</th><th :class="thCls">Due Date</th>
                        <th :class="thCls" class="text-right">Total Due</th><th :class="thCls" class="text-right">Paid</th>
                        <th :class="thCls" class="text-right">Remaining</th><th :class="thCls">Status</th><th :class="thCls" class="text-right">Actions</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="v in vouchers" :key="v.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page" :class="collecting?.id === v.id ? 'bg-rose-50/70 dark:bg-night-page' : ''">
                            <td :class="tdCls" class="font-medium">{{ v.voucher_no ?? ('#' + v.id) }}</td>
                            <td :class="tdCls" class="whitespace-nowrap">{{ v.month_label ?? fmtMonth(v.month) }}</td>
                            <td :class="tdCls" class="whitespace-nowrap">{{ fmtDate(v.due_date) }}</td>
                            <td :class="tdCls" class="text-right">{{ fmtRs(v.total_due) }}</td>
                            <td :class="tdCls" class="text-right">{{ fmtRs(v.paid_amount ?? 0) }}</td>
                            <td :class="tdCls" class="text-right font-medium">{{ fmtRs(v.remaining ?? v.total_due) }}</td>
                            <td :class="tdCls">
                                <span :class="badgeCls(lifecycle(v))">{{ labelize(lifecycle(v)) }}</span>
                                <span v-if="v.status && v.lifecycle_status && v.status !== v.lifecycle_status" :class="badgeCls(v.status)" class="ml-1">{{ labelize(v.status) }}</span>
                                <span v-if="lifecycle(v) === 'cancelled' && v.cancel_reason" class="block max-w-[180px] truncate text-xs text-red-600 dark:text-red-400" :title="v.cancel_reason">{{ v.cancel_reason }}</span>
                            </td>
                            <td :class="tdCls">
                                <span class="flex items-center justify-end gap-1">
                                    <Link :href="`/fees/vouchers/${v.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View voucher"><Eye class="h-4 w-4" /></Link>
                                    <Link :href="`/fees/printing/voucher/${v.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print voucher"><Printer class="h-4 w-4" /></Link>
                                    <button v-if="canManage && collectible(v)" type="button" :class="btnPrimary" class="px-3 py-1.5" title="Collect payment" @click="openCollect(v)">
                                        <Receipt class="h-4 w-4" /> Collect
                                    </button>
                                    <span v-else-if="lifecycle(v) === 'draft'" class="text-xs text-slate-400" title="Post the voucher before collecting">Draft — post first</span>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!vouchers.length"><td colspan="8" class="px-4 py-8 text-center text-slate-400">No vouchers for this student yet.</td></tr>
                    </tbody>
                </table>
            </div>

            <!-- Collect form -->
            <form v-if="collecting && canManage" @submit.prevent="submitCollect" :class="cardCls" class="mt-4 p-4">
                <div class="flex items-start justify-between">
                    <h2 class="text-base font-semibold">Collect — {{ collecting.voucher_no ?? ('#' + collecting.id) }}
                        <span class="text-sm font-normal text-slate-400">{{ collecting.month_label ?? fmtMonth(collecting.month) }} &bull; remaining {{ fmtRs(collecting.remaining ?? collecting.total_due) }}</span>
                    </h2>
                    <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close" @click="collecting = null"><X class="h-4 w-4" /></button>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <div>
                        <label :class="labelCls">Amount (Rs) <span class="text-red-500">*</span></label>
                        <input v-model.number="form.amount" type="number" min="1" step="any" :max="num(collecting.remaining ?? collecting.total_due) || undefined" :class="inputCls" class="w-full" required />
                        <p v-if="form.errors.amount" :class="errCls">{{ form.errors.amount }}</p>
                        <p v-if="form.errors.fee_voucher_id" :class="errCls">{{ form.errors.fee_voucher_id }}</p>
                    </div>
                    <div>
                        <label :class="labelCls">Method <span class="text-red-500">*</span></label>
                        <select v-model="form.method" :class="inputCls" class="w-full" required>
                            <option v-for="o in methodOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
                        </select>
                        <p v-if="form.errors.method" :class="errCls">{{ form.errors.method }}</p>
                    </div>
                    <div>
                        <label :class="labelCls">Paid Date <span class="text-red-500">*</span></label>
                        <input v-model="form.paid_at" type="date" :class="inputCls" class="w-full" required />
                        <p v-if="form.errors.paid_at" :class="errCls">{{ form.errors.paid_at }}</p>
                    </div>
                </div>
                <div class="mt-4 flex gap-2">
                    <button type="submit" :disabled="form.processing" :class="btnPrimary"><Receipt class="h-4 w-4" /> Receive &amp; Print Receipt</button>
                    <button type="button" :class="btnGhost" @click="collecting = null">Cancel</button>
                </div>
            </form>

            <h2 class="mt-4 text-base font-semibold">Payment History</h2>
            <div :class="tableWrapCls" class="mt-2">
                <table class="w-full text-sm">
                    <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700"><tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th :class="thCls">Receipt No.</th><th :class="thCls">Voucher</th><th :class="thCls">Method</th>
                        <th :class="thCls">Date</th><th :class="thCls">Status</th><th :class="thCls" class="text-right">Amount</th><th :class="thCls" class="text-right">Actions</th>
                    </tr></thead>
                    <tbody>
                        <tr v-for="p in payments" :key="p.id ?? p.receipt_no" class="border-t border-slate-100 dark:border-night-border">
                            <td :class="tdCls">{{ p.receipt_no ?? ('#' + p.id) }}</td>
                            <td :class="tdCls">{{ p.voucher_no ?? p.voucher?.voucher_no ?? '—' }}</td>
                            <td :class="tdCls">{{ labelize(p.method) }}</td>
                            <td :class="tdCls">{{ fmtDate(p.paid_at) }}</td>
                            <td :class="tdCls">
                                <span v-if="p.status" :class="badgeCls(p.status)">{{ labelize(p.status) }}</span><span v-else>—</span>
                                <span v-if="p.cancel_reason" class="block text-xs text-red-600 dark:text-red-400">{{ p.cancel_reason }}</span>
                            </td>
                            <td :class="tdCls" class="text-right font-medium">{{ fmtRs(p.amount) }}</td>
                            <td :class="tdCls">
                                <span class="flex items-center justify-end gap-1">
                                    <Link v-if="p.id" :href="`/fees/collection/receipt/${p.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print receipt"><Printer class="h-4 w-4" /></Link>
                                    <button v-if="canManage && p.id && p.status !== 'cancelled'" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Cancel payment" @click="cancelling = p"><X class="h-4 w-4" /></button>
                                </span>
                            </td>
                        </tr>
                        <tr v-if="!payments.length"><td colspan="7" class="px-4 py-8 text-center text-slate-400">No payments for this student yet.</td></tr>
                    </tbody>
                </table>
            </div>
        </template>

        <!-- Recent payments -->
        <h2 class="mt-4 text-base font-semibold">Recent Payments</h2>
        <div :class="tableWrapCls" class="mt-2">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700"><tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                    <th :class="thCls">Receipt No.</th><th :class="thCls">Student</th><th :class="thCls">Voucher</th>
                    <th :class="thCls">Method</th><th :class="thCls">Date</th><th :class="thCls">Status</th>
                    <th :class="thCls" class="text-right">Amount</th><th :class="thCls" class="text-right">Actions</th>
                </tr></thead>
                <tbody>
                    <tr v-for="p in recent_payments" :key="p.id ?? p.receipt_no" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td :class="tdCls">{{ p.receipt_no ?? ('#' + p.id) }}</td>
                        <td :class="tdCls">
                            <span class="block font-medium">{{ paymentStudent(p).name }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">Class {{ classSection(paymentStudent(p)) }}</span>
                        </td>
                        <td :class="tdCls">{{ p.voucher_no ?? p.voucher?.voucher_no ?? '—' }}</td>
                        <td :class="tdCls">{{ labelize(p.method) }}</td>
                        <td :class="tdCls">{{ fmtDate(p.paid_at) }}</td>
                        <td :class="tdCls">
                            <span v-if="p.status" :class="badgeCls(p.status)">{{ labelize(p.status) }}</span><span v-else>—</span>
                            <span v-if="p.cancel_reason" class="block text-xs text-red-600 dark:text-red-400">{{ p.cancel_reason }}</span>
                        </td>
                        <td :class="tdCls" class="text-right font-medium">{{ fmtRs(p.amount) }}</td>
                        <td :class="tdCls">
                            <span class="flex items-center justify-end gap-1">
                                <Link v-if="p.id" :href="`/fees/collection/receipt/${p.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print receipt"><Printer class="h-4 w-4" /></Link>
                                <button v-if="canManage && p.id && p.status !== 'cancelled'" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Cancel payment" @click="cancelling = p"><X class="h-4 w-4" /></button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!recent_payments.length"><td colspan="8" class="px-4 py-8 text-center text-slate-400">No payments collected yet.</td></tr>
                </tbody>
            </table>
        </div>

        <ReasonModal :show="!!cancelling" title="Cancel Payment"
            :message="cancelling ? `Receipt ${cancelling.receipt_no ?? '#' + cancelling.id} (${fmtRs(cancelling.amount)}) will be cancelled and the voucher balance restored.` : ''"
            :processing="cancelForm.processing" :error="cancelForm.errors.reason ?? ''"
            @close="cancelling = null" @confirm="submitCancel" />
    </AppLayout>
</template>
