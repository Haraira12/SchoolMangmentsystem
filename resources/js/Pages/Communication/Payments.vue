<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import SummaryCard from '../Fees/SummaryCard.vue'
import ShareQueue from './ShareQueue.vue'
import ShareFallbackModal from './ShareFallbackModal.vue'
import { router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Eye, LoaderCircle, Receipt, Search, Share2, X } from 'lucide-vue-next'
import {
    applyFilters, btnGhost, btnPrimary, cardCls, checkCls, filterBarCls, fmtDate, fmtMonth,
    fmtRs, iconBtnCls, inputCls, labelize, normalizeOptions, noticeCls, renderTemplate,
    tableWrapCls, tdCls, thCls, typeBadgeCls, useShareAction,
} from './shared'
import { resolveCommunicationSettings } from '../../printSettings'

const props = defineProps({
    payments: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    template: { type: Object, default: null },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const schoolName = computed(() => usePage().props.school?.name ?? '')
// Step 9 WhatsApp Settings (shared prop; absent = previous behaviour).
const commSettings = computed(() => resolveCommunicationSettings(null, usePage().props))
const attachPdf = computed(() => commSettings.value?.attach_pdf !== false)
const includeText = computed(() => commSettings.value?.include_message_text !== false)

const monthOptions = computed(() => normalizeOptions(props.options?.months).map((o) => ({ value: o.value, label: o.label === String(o.value) ? fmtMonth(o.value) : o.label })))
const methodOptions = computed(() => {
    const opts = normalizeOptions(props.options?.methods)
    return opts.length ? opts : [{ value: 'cash', label: 'Cash' }, { value: 'bank', label: 'Bank' }, { value: 'card', label: 'Card' }]
})

const f = ref({ month: props.filters.month ?? '', method: props.filters.method ?? '', search: props.filters.search ?? '' })
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(() => applyFilters('/communication/payments', f.value), 350) }
function onFilter() { applyFilters('/communication/payments', f.value) }

const paidLabel = (p) => {
    const d = fmtDate(p.paid_at)
    const t = String(p.paid_at ?? '').match(/(\d{2}):(\d{2})/)
    return t && !(t[1] === '00' && t[2] === '00') ? `${d}, ${t[1]}:${t[2]}` : d
}

function messageFor(p) {
    if (p.message_text) return p.message_text
    if (props.template?.body) {
        return renderTemplate(props.template.body, {
            student_name: p.student?.name, guardian_name: p.student?.guardian_name,
            class: p.student?.class, section: p.student?.section,
            voucher_no: p.voucher_no, amount: p.amount, receipt_no: p.receipt_no,
            remaining: p.remaining, school_name: schoolName.value,
            month: p.month_label ?? fmtMonth(p.month),
        })
    }
    return `Assalam-o-Alaikum ${p.student?.guardian_name ?? ''}, payment of ${fmtRs(p.amount)} for ${p.student?.name ?? ''} has been received (Receipt ${p.receipt_no ?? ''}). Remaining balance: ${fmtRs(p.remaining ?? 0)}. JazakAllah. — ${schoolName.value}`
}
const shareItem = (p) => ({
    key: p.id,
    studentName: p.student?.name ?? '—',
    guardianName: p.student?.guardian_name ?? '',
    guardianPhone: p.student?.guardian_phone ?? '',
    referenceLabel: p.receipt_no ?? `#${p.id}`,
    messageText: includeText.value ? messageFor(p) : '',
    pdfUrl: attachPdf.value ? `/communication/payments/${p.id}/pdf` : null,
    filename: `${p.receipt_no ?? 'receipt-' + p.id}.pdf`,
    logPayload: {
        type: 'payment', student_id: p.student?.id, fee_payment_id: p.id,
        fee_voucher_id: p.fee_voucher_id ?? null,
        message_template_id: props.template?.id ?? commSettings.value?.payment_template_id ?? null, message_text: includeText.value ? messageFor(p) : '',
    },
})

const reloadSummary = () => router.reload({ only: ['summary'], preserveScroll: true })
const { preparingId, notice, fallback, fallbackProcessing, run, fallbackDone, fallbackClose } =
    useShareAction({ title: 'Payment Receipt', onLogged: reloadSummary })

// ---- Bulk selection + guided queue ----
const selected = ref([])
const pageIds = computed(() => (props.payments.data ?? []).map((p) => p.id))
const allPageSelected = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => selected.value.includes(id)))
function toggleAll(e) {
    selected.value = e.target.checked
        ? [...new Set([...selected.value, ...pageIds.value])]
        : selected.value.filter((id) => !pageIds.value.includes(id))
}
function toggleOne(id, e) {
    selected.value = e.target.checked ? [...selected.value, id] : selected.value.filter((x) => x !== id)
}
const queueOpen = ref(false)
const queueItems = computed(() => (props.payments.data ?? []).filter((p) => selected.value.includes(p.id)).map(shareItem))
function onQueueClose({ shared }) {
    queueOpen.value = false
    if (shared > 0) {
        selected.value = []
        reloadSummary()
    }
}

const previewing = ref(null)
function sharePreview() {
    const p = previewing.value
    previewing.value = null
    if (p) run(shareItem(p))
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Receipt class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Payment Confirmations</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Share payment receipts with parents via your device share sheet — receipt PDF attached.</p>
            </div>
            <button type="button" :class="btnPrimary" :disabled="!canManage || !queueItems.length" data-testid="share-selected-btn" @click="queueOpen = true">
                <Share2 class="h-4 w-4" /> Share Selected ({{ queueItems.length }})
            </button>
        </div>

        <p v-if="notice" :class="noticeCls(notice.kind)">{{ notice.msg }}</p>
        <p v-if="template" class="mt-3 text-xs text-slate-500 dark:text-slate-400">Message template: <span class="font-medium text-slate-700 dark:text-slate-200">{{ template.name }}</span></p>

        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-3">
            <SummaryCard label="Payments This Month" :value="summary.payments_this_month ?? payments.total ?? 0" />
            <SummaryCard label="Shares Today" :value="summary.shares_today ?? 0" tone="text-emerald-600 dark:text-emerald-400" />
            <SummaryCard label="Shares This Month" :value="summary.shares_this_month ?? 0" />
        </div>

        <div :class="filterBarCls">
            <select v-if="monthOptions.length" v-model="f.month" @change="onFilter" :class="inputCls" title="Month">
                <option value="">All months</option>
                <option v-for="o in monthOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <input v-else v-model="f.month" @change="onFilter" type="month" :class="inputCls" title="Month" />
            <select v-model="f.method" @change="onFilter" :class="inputCls" title="Method">
                <option value="">All methods</option>
                <option v-for="o in methodOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
            </select>
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" @input="onSearch" type="search" placeholder="Search receipt, student, guardian, phone…" :class="inputCls" class="w-full pl-9" />
            </div>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">{{ payments.total }} payment{{ payments.total === 1 ? '' : 's' }}<span v-if="payments.last_page > 1"> &bull; page {{ payments.current_page }} of {{ payments.last_page }}</span></span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="w-10 px-3 py-2">
                            <input type="checkbox" :checked="allPageSelected" :disabled="!canManage" :class="checkCls" title="Select all on this page" @change="toggleAll" />
                        </th>
                        <th :class="thCls">Receipt</th><th :class="thCls">Student</th><th :class="thCls">Guardian</th>
                        <th :class="thCls">Voucher</th>
                        <th :class="thCls" class="text-right">Amount</th><th :class="thCls">Method</th>
                        <th :class="thCls">Paid</th><th :class="thCls" class="text-right">Remaining</th>
                        <th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in payments.data" :key="p.id"
                        class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page"
                        :class="selected.includes(p.id) ? 'bg-rose-50/70 dark:bg-night-page' : ''">
                        <td class="px-3 py-2">
                            <input type="checkbox" :checked="selected.includes(p.id)" :disabled="!canManage" :class="checkCls" @change="toggleOne(p.id, $event)" />
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap font-medium">{{ p.receipt_no ?? ('#' + p.id) }}</td>
                        <td :class="tdCls">
                            <span class="block font-medium">{{ p.student?.name ?? '—' }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">Class {{ p.student?.class ?? '—' }}<span v-if="p.student?.section">-{{ p.student.section }}</span> &bull; Roll {{ p.student?.roll_no ?? '—' }}</span>
                        </td>
                        <td :class="tdCls">
                            <span class="block">{{ p.student?.guardian_name ?? '—' }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ p.student?.guardian_phone ?? 'No phone' }}</span>
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ p.voucher_no ?? '—' }}</td>
                        <td :class="tdCls" class="whitespace-nowrap text-right font-medium">{{ fmtRs(p.amount) }}</td>
                        <td :class="tdCls"><span :class="typeBadgeCls('payment')">{{ labelize(p.method) }}</span></td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ paidLabel(p) }}</td>
                        <td :class="tdCls" class="whitespace-nowrap text-right">{{ fmtRs(p.remaining ?? 0) }}</td>
                        <td :class="tdCls">
                            <span class="flex items-center justify-end gap-1">
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="Preview message" @click="previewing = p"><Eye class="h-4 w-4" /></button>
                                <button type="button" :class="iconBtnCls" :disabled="!canManage || preparingId !== null"
                                    :title="canManage ? 'Share receipt PDF' : 'No permission to share'"
                                    data-testid="share-payment-btn" @click="run(shareItem(p))">
                                    <LoaderCircle v-if="preparingId === p.id" class="h-4 w-4 animate-spin" />
                                    <Share2 v-else class="h-4 w-4" />
                                </button>
                            </span>
                            <span v-if="preparingId === p.id" class="block text-right text-xs text-slate-400">Preparing PDF…</span>
                        </td>
                    </tr>
                    <tr v-if="!payments.data?.length"><td colspan="10" class="px-4 py-8 text-center text-slate-400">No payments match these filters.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="payments.links" />

        <div v-if="previewing" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 print:hidden" @click.self="previewing = null">
            <div :class="cardCls" class="w-full max-w-lg p-4">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-semibold">Message Preview</h2>
                    <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close" @click="previewing = null"><X class="h-4 w-4" /></button>
                </div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    {{ previewing.receipt_no }} &bull; {{ previewing.student?.name }} &bull; {{ previewing.student?.guardian_name }}
                    <span v-if="previewing.student?.guardian_phone">({{ previewing.student.guardian_phone }})</span>
                </p>
                <p class="mt-3 whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-night-page dark:text-slate-300 dark:ring-night-border">{{ messageFor(previewing) }}</p>
                <p class="mt-2 text-xs text-slate-400">The receipt PDF is attached when you share.</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" :class="btnGhost" @click="previewing = null">Close</button>
                    <button type="button" :class="btnPrimary" :disabled="!canManage" @click="sharePreview">
                        <Share2 class="h-4 w-4" /> Share
                    </button>
                </div>
            </div>
        </div>

        <ShareQueue :show="queueOpen" title="Share Payment Confirmations" :items="queueItems" @close="onQueueClose" />
        <ShareFallbackModal :show="!!fallback" :data="fallback" :processing="fallbackProcessing"
            @done="fallbackDone" @close="fallbackClose" />
    </AppLayout>
</template>
