<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import SummaryCard from '../Fees/SummaryCard.vue'
import ShareQueue from './ShareQueue.vue'
import ShareFallbackModal from './ShareFallbackModal.vue'
import { router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Bell, Eye, LoaderCircle, Search, Share2, X } from 'lucide-vue-next'
import {
    applyFilters, badgeCls, btnGhost, btnPrimary, cardCls, checkCls, filterBarCls, fmtDate,
    fmtMonth, fmtRs, iconBtnCls, inputCls, labelize, normalizeOptions, noticeCls,
    renderTemplate, tableWrapCls, tdCls, thCls, useShareAction,
} from './shared'
import { resolveCommunicationSettings } from '../../printSettings'

const props = defineProps({
    vouchers: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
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
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const sectionOptions = computed(() => normalizeOptions(props.options?.sections))
const statusOptions = computed(() => {
    const opts = normalizeOptions(props.options?.statuses)
    return opts.length ? opts : ['posted', 'unpaid', 'partially_paid', 'paid', 'overdue'].map((v) => ({ value: v, label: labelize(v) }))
})

const f = ref({
    month: props.filters.month ?? '', class: props.filters.class ?? '', section: props.filters.section ?? '',
    status: props.filters.status ?? '', search: props.filters.search ?? '',
})
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(() => applyFilters('/communication/vouchers', f.value), 350) }
function onFilter() { applyFilters('/communication/vouchers', f.value) }

// ---- Message + share item per voucher ----
function messageFor(v) {
    if (v.message_text) return v.message_text
    if (props.template?.body) {
        return renderTemplate(props.template.body, {
            student_name: v.student?.name, guardian_name: v.student?.guardian_name,
            class: v.student?.class, section: v.student?.section,
            voucher_no: v.voucher_no, amount: v.remaining ?? v.total_due,
            due_date: v.due_date, remaining: v.remaining, school_name: schoolName.value,
            month: v.month_label ?? fmtMonth(v.month),
        })
    }
    return `Assalam-o-Alaikum ${v.student?.guardian_name ?? ''}, fee voucher ${v.voucher_no ?? ''} for ${v.student?.name ?? ''} (${v.month_label ?? fmtMonth(v.month)}) of ${fmtRs(v.remaining ?? v.total_due)} is due by ${fmtDate(v.due_date)}. — ${schoolName.value}`
}
const shareItem = (v) => ({
    key: v.id,
    studentName: v.student?.name ?? '—',
    guardianName: v.student?.guardian_name ?? '',
    guardianPhone: v.student?.guardian_phone ?? '',
    referenceLabel: v.voucher_no ?? `#${v.id}`,
    messageText: includeText.value ? messageFor(v) : '',
    pdfUrl: attachPdf.value ? `/communication/vouchers/${v.id}/pdf` : null,
    filename: `${v.voucher_no ?? 'voucher-' + v.id}.pdf`,
    logPayload: {
        type: 'voucher', student_id: v.student?.id, fee_voucher_id: v.id,
        message_template_id: props.template?.id ?? commSettings.value?.voucher_template_id ?? null, message_text: includeText.value ? messageFor(v) : '',
    },
})

const reloadSummary = () => router.reload({ only: ['summary'], preserveScroll: true })
const { preparingId, notice, fallback, fallbackProcessing, run, fallbackDone, fallbackClose } =
    useShareAction({ title: 'Fee Voucher', onLogged: reloadSummary })

// ---- Bulk selection + guided queue ----
const selected = ref([])
const pageIds = computed(() => (props.vouchers.data ?? []).map((v) => v.id))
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
const queueItems = computed(() => (props.vouchers.data ?? []).filter((v) => selected.value.includes(v.id)).map(shareItem))
function onQueueClose({ shared }) {
    queueOpen.value = false
    if (shared > 0) {
        selected.value = []
        reloadSummary()
    }
}

// ---- Message preview ----
const previewing = ref(null)
function sharePreview() {
    const v = previewing.value
    previewing.value = null
    if (v) run(shareItem(v))
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Bell class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> WhatsApp Voucher Notifications</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Share posted fee vouchers with parents via your device share sheet — voucher PDF attached, no provider needed.</p>
            </div>
            <button type="button" :class="btnPrimary" :disabled="!canManage || !queueItems.length" data-testid="share-selected-btn" @click="queueOpen = true">
                <Share2 class="h-4 w-4" /> Share Selected ({{ queueItems.length }})
            </button>
        </div>

        <p v-if="notice" :class="noticeCls(notice.kind)">{{ notice.msg }}</p>
        <p v-if="template" class="mt-3 text-xs text-slate-500 dark:text-slate-400">Message template: <span class="font-medium text-slate-700 dark:text-slate-200">{{ template.name }}</span></p>

        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-3">
            <SummaryCard label="Posted Vouchers" :value="summary.posted_vouchers ?? vouchers.total ?? 0" />
            <SummaryCard label="Shares Today" :value="summary.shares_today ?? 0" tone="text-emerald-600 dark:text-emerald-400" />
            <SummaryCard label="Shares This Month" :value="summary.shares_this_month ?? 0" />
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
            <select v-model="f.status" @change="onFilter" :class="inputCls" title="Status">
                <option value="">All statuses</option>
                <option v-for="o in statusOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" @input="onSearch" type="search" placeholder="Search voucher, student, guardian, phone…" :class="inputCls" class="w-full pl-9" />
            </div>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">{{ vouchers.total }} voucher{{ vouchers.total === 1 ? '' : 's' }}<span v-if="vouchers.last_page > 1"> &bull; page {{ vouchers.current_page }} of {{ vouchers.last_page }}</span></span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="w-10 px-3 py-2">
                            <input type="checkbox" :checked="allPageSelected" :disabled="!canManage" :class="checkCls" title="Select all on this page" @change="toggleAll" />
                        </th>
                        <th :class="thCls">Voucher</th><th :class="thCls">Student</th><th :class="thCls">Guardian</th>
                        <th :class="thCls">Month</th><th :class="thCls">Due Date</th>
                        <th :class="thCls" class="text-right">Total</th><th :class="thCls" class="text-right">Paid</th>
                        <th :class="thCls" class="text-right">Remaining</th><th :class="thCls">Status</th>
                        <th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="v in vouchers.data" :key="v.id"
                        class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page"
                        :class="selected.includes(v.id) ? 'bg-rose-50/70 dark:bg-night-page' : ''">
                        <td class="px-3 py-2">
                            <input type="checkbox" :checked="selected.includes(v.id)" :disabled="!canManage" :class="checkCls" @change="toggleOne(v.id, $event)" />
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap font-medium">{{ v.voucher_no ?? ('#' + v.id) }}</td>
                        <td :class="tdCls">
                            <span class="block font-medium">{{ v.student?.name ?? '—' }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">Class {{ v.student?.class ?? '—' }}<span v-if="v.student?.section">-{{ v.student.section }}</span> &bull; Roll {{ v.student?.roll_no ?? '—' }}</span>
                        </td>
                        <td :class="tdCls">
                            <span class="block">{{ v.student?.guardian_name ?? '—' }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ v.student?.guardian_phone ?? 'No phone' }}</span>
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ v.month_label ?? fmtMonth(v.month) }}</td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ fmtDate(v.due_date) }}</td>
                        <td :class="tdCls" class="whitespace-nowrap text-right">{{ fmtRs(v.total_due) }}</td>
                        <td :class="tdCls" class="whitespace-nowrap text-right">{{ fmtRs(v.paid_amount ?? 0) }}</td>
                        <td :class="tdCls" class="whitespace-nowrap text-right font-medium">{{ fmtRs(v.remaining ?? v.total_due) }}</td>
                        <td :class="tdCls"><span :class="badgeCls(v.status)">{{ labelize(v.status) }}</span></td>
                        <td :class="tdCls">
                            <span class="flex items-center justify-end gap-1">
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="Preview message" @click="previewing = v"><Eye class="h-4 w-4" /></button>
                                <button type="button" :class="iconBtnCls" :disabled="!canManage || preparingId !== null"
                                    :title="canManage ? 'Share voucher PDF' : 'No permission to share'"
                                    data-testid="share-voucher-btn" @click="run(shareItem(v))">
                                    <LoaderCircle v-if="preparingId === v.id" class="h-4 w-4 animate-spin" />
                                    <Share2 v-else class="h-4 w-4" />
                                </button>
                            </span>
                            <span v-if="preparingId === v.id" class="block text-right text-xs text-slate-400">Preparing PDF…</span>
                        </td>
                    </tr>
                    <tr v-if="!vouchers.data?.length"><td colspan="11" class="px-4 py-8 text-center text-slate-400">No posted vouchers match these filters.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="vouchers.links" />

        <!-- Message preview -->
        <div v-if="previewing" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 print:hidden" @click.self="previewing = null">
            <div :class="cardCls" class="w-full max-w-lg p-4">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-semibold">Message Preview</h2>
                    <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close" @click="previewing = null"><X class="h-4 w-4" /></button>
                </div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    {{ previewing.voucher_no }} &bull; {{ previewing.student?.name }} &bull; {{ previewing.student?.guardian_name }}
                    <span v-if="previewing.student?.guardian_phone">({{ previewing.student.guardian_phone }})</span>
                </p>
                <p class="mt-3 whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-night-page dark:text-slate-300 dark:ring-night-border">{{ messageFor(previewing) }}</p>
                <p class="mt-2 text-xs text-slate-400">The voucher PDF is attached when you share.</p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" :class="btnGhost" @click="previewing = null">Close</button>
                    <button type="button" :class="btnPrimary" :disabled="!canManage" @click="sharePreview">
                        <Share2 class="h-4 w-4" /> Share
                    </button>
                </div>
            </div>
        </div>

        <ShareQueue :show="queueOpen" title="Share Vouchers" :items="queueItems" @close="onQueueClose" />
        <ShareFallbackModal :show="!!fallback" :data="fallback" :processing="fallbackProcessing"
            @done="fallbackDone" @close="fallbackClose" />
    </AppLayout>
</template>
