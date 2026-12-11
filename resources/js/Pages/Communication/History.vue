<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import SummaryCard from '../Fees/SummaryCard.vue'
import ShareFallbackModal from './ShareFallbackModal.vue'
import { router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Eye, History, LoaderCircle, Search, Share2, X } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, cardCls, filterBarCls, fmtDate, iconBtnCls, inputCls,
    labelize, normalizeOptions, noticeCls, tableWrapCls, tdCls, thCls, typeBadgeCls,
    typeLabel, useShareAction,
} from './shared'

const props = defineProps({
    logs: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)

const typeOptions = computed(() => {
    const opts = normalizeOptions(props.options?.types)
    return opts.length ? opts : [
        { value: 'voucher', label: 'Voucher' },
        { value: 'payment', label: 'Payment' },
        { value: 'general', label: 'General' },
    ]
})
const userOptions = computed(() => normalizeOptions(props.options?.users))

const f = ref({
    month: props.filters.month ?? '', date: props.filters.date ?? '', type: props.filters.type ?? '',
    shared_by: props.filters.shared_by ?? '', search: props.filters.search ?? '',
})
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(() => applyFilters('/communication/history', f.value), 350) }
function onFilter() { applyFilters('/communication/history', f.value) }
function clearFilters() {
    f.value = { month: '', date: '', type: '', shared_by: '', search: '' }
    applyFilters('/communication/history', f.value)
}
const hasFilters = computed(() => Object.values(f.value).some(Boolean))

const sharedLabel = (log) => {
    if (log.shared_at_label) return log.shared_at_label
    const d = fmtDate(log.shared_at)
    const t = String(log.shared_at ?? '').match(/(\d{2}):(\d{2})/)
    return t ? `${d}, ${t[1]}:${t[2]}` : d
}

// Re-share: voucher/payment rows regenerate the PDF + share sheet and
// write a fresh log entry; general rows re-share the text only.
const shareItem = (log) => {
    const base = {
        key: log.id,
        studentName: log.student_name ?? '—',
        guardianName: log.guardian_name ?? '',
        guardianPhone: log.guardian_phone ?? '',
        referenceLabel: log.reference_no ?? '',
        messageText: log.message_text ?? '',
    }
    if (log.fee_voucher_id) {
        return {
            ...base,
            pdfUrl: `/communication/vouchers/${log.fee_voucher_id}/pdf`,
            filename: `${log.reference_no ?? 'voucher-' + log.fee_voucher_id}.pdf`,
            logPayload: {
                type: 'voucher', student_id: log.student_id, fee_voucher_id: log.fee_voucher_id,
                message_text: log.message_text ?? '',
            },
        }
    }
    if (log.fee_payment_id) {
        return {
            ...base,
            pdfUrl: `/communication/payments/${log.fee_payment_id}/pdf`,
            filename: `${log.reference_no ?? 'receipt-' + log.fee_payment_id}.pdf`,
            logPayload: {
                type: 'payment', student_id: log.student_id, fee_payment_id: log.fee_payment_id,
                message_text: log.message_text ?? '',
            },
        }
    }
    return {
        ...base,
        logPayload: {
            type: log.type ?? 'general', student_id: log.student_id,
            message_text: log.message_text ?? '',
        },
    }
}

const { preparingId, notice, fallback, fallbackProcessing, run, fallbackDone, fallbackClose } =
    useShareAction({
        title: 'Share Again',
        onLogged: () => router.reload({ only: ['logs', 'summary'], preserveScroll: true }),
    })

const previewing = ref(null)
function sharePreview() {
    const log = previewing.value
    previewing.value = null
    if (log) run(shareItem(log))
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><History class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Message History</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Every voucher, receipt and parent message shared from this system. “Shared” means the share was initiated — delivery depends on the sending app.</p>
        </div>

        <p v-if="notice" :class="noticeCls(notice.kind)">{{ notice.msg }}</p>

        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-3">
            <SummaryCard label="Total Shares" :value="summary.total_shares ?? logs.total ?? 0" />
            <SummaryCard label="Shares Today" :value="summary.shares_today ?? 0" tone="text-emerald-600 dark:text-emerald-400" />
            <SummaryCard label="Shares This Month" :value="summary.shares_this_month ?? 0" />
        </div>

        <div :class="filterBarCls">
            <input v-model="f.month" @change="onFilter" type="month" :class="inputCls" title="Month" />
            <input v-model="f.date" @change="onFilter" type="date" :class="inputCls" title="Date" />
            <select v-model="f.type" @change="onFilter" :class="inputCls" title="Type">
                <option value="">All types</option>
                <option v-for="o in typeOptions" :key="o.value" :value="o.value">{{ typeLabel(o.label) }}</option>
            </select>
            <select v-if="userOptions.length" v-model="f.shared_by" @change="onFilter" :class="inputCls" title="Shared by">
                <option value="">Shared by anyone</option>
                <option v-for="o in userOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" @input="onSearch" type="search" placeholder="Search student, guardian, phone, reference…" :class="inputCls" class="w-full pl-9" />
            </div>
            <button v-if="hasFilters" type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" @click="clearFilters"><X class="h-4 w-4" /> Clear</button>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">{{ logs.total }} share{{ logs.total === 1 ? '' : 's' }}<span v-if="logs.last_page > 1"> &bull; page {{ logs.current_page }} of {{ logs.last_page }}</span></span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th :class="thCls">Date / Time</th><th :class="thCls">Student</th><th :class="thCls">Guardian</th>
                        <th :class="thCls">Type</th><th :class="thCls">Reference</th><th :class="thCls">Shared By</th>
                        <th :class="thCls">Status</th><th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="log in logs.data" :key="log.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td :class="tdCls" class="whitespace-nowrap">{{ sharedLabel(log) }}</td>
                        <td :class="tdCls" class="font-medium">{{ log.student_name ?? '—' }}</td>
                        <td :class="tdCls">
                            <span class="block">{{ log.guardian_name ?? '—' }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ log.guardian_phone ?? 'No phone' }}</span>
                        </td>
                        <td :class="tdCls"><span :class="typeBadgeCls(log.type)">{{ typeLabel(log.type) }}</span></td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ log.reference_no ?? '—' }}</td>
                        <td :class="tdCls">{{ log.shared_by_name ?? '—' }}</td>
                        <td :class="tdCls"><span :class="typeBadgeCls('shared')">{{ labelize(log.status ?? 'shared') }}</span></td>
                        <td :class="tdCls">
                            <span class="flex items-center justify-end gap-1">
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View message" @click="previewing = log"><Eye class="h-4 w-4" /></button>
                                <button type="button" :class="iconBtnCls" :disabled="!canManage || preparingId !== null"
                                    :title="canManage ? 'Share again' : 'No permission to share'"
                                    data-testid="reshare-btn" @click="run(shareItem(log))">
                                    <LoaderCircle v-if="preparingId === log.id" class="h-4 w-4 animate-spin" />
                                    <Share2 v-else class="h-4 w-4" />
                                </button>
                            </span>
                            <span v-if="preparingId === log.id" class="block text-right text-xs text-slate-400">Preparing…</span>
                        </td>
                    </tr>
                    <tr v-if="!logs.data?.length"><td colspan="8" class="px-4 py-8 text-center text-slate-400">No messages shared yet. Shares from vouchers, payments and parent communication will appear here.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="logs.links" />

        <!-- Full message preview -->
        <div v-if="previewing" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 print:hidden" @click.self="previewing = null">
            <div :class="cardCls" class="w-full max-w-lg p-4">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="flex items-center gap-2 text-base font-semibold">
                        Message
                        <span :class="typeBadgeCls(previewing.type)">{{ typeLabel(previewing.type) }}</span>
                        <span :class="typeBadgeCls('shared')">{{ labelize(previewing.status ?? 'shared') }}</span>
                    </h2>
                    <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close" @click="previewing = null"><X class="h-4 w-4" /></button>
                </div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    {{ sharedLabel(previewing) }} &bull; {{ previewing.student_name }} &bull; {{ previewing.guardian_name }}
                    <span v-if="previewing.guardian_phone">({{ previewing.guardian_phone }})</span>
                    <span v-if="previewing.reference_no"> &bull; {{ previewing.reference_no }}</span>
                    <span v-if="previewing.shared_by_name"> &bull; by {{ previewing.shared_by_name }}</span>
                </p>
                <p class="mt-3 max-h-72 overflow-y-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-night-page dark:text-slate-300 dark:ring-night-border">{{ previewing.message_text || '—' }}</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" :class="btnGhost" @click="previewing = null">Close</button>
                    <button type="button" :class="btnPrimary" :disabled="!canManage" @click="sharePreview">
                        <Share2 class="h-4 w-4" /> Share Again
                    </button>
                </div>
            </div>
        </div>

        <ShareFallbackModal :show="!!fallback" :data="fallback" :processing="fallbackProcessing"
            @done="fallbackDone" @close="fallbackClose" />
    </AppLayout>
</template>
