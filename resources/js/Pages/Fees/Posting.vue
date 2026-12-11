<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import ReasonModal from './ReasonModal.vue'
import SummaryCard from './SummaryCard.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Eye, Pencil, Printer, Search, Send, Trash2, X } from 'lucide-vue-next'
import {
    applyFilters, badgeCls, btnGhost, btnPrimary, cardCls, checkCls, classSection, errCls,
    filterBarCls, fmtDate, fmtMonth, fmtRs, iconBtnCls, iconBtnDangerCls, inputCls, labelCls,
    labelize, normalizeOptions, studentOf, tableWrapCls, tdCls, thCls, useBusinessError,
} from './shared'

const props = defineProps({
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const sectionOptions = computed(() => normalizeOptions(props.options?.sections))
const monthOptions = computed(() => normalizeOptions(props.options?.months).map((o) => ({ value: o.value, label: o.label === String(o.value) ? fmtMonth(o.value) : o.label })))

const f = ref({
    month: props.filters.month ?? '', class: props.filters.class ?? '', section: props.filters.section ?? '',
    search: props.filters.search ?? '', lifecycle_status: props.filters.lifecycle_status ?? '',
})
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(() => applyFilters('/fees/posting', f.value), 350) }
function onFilter() { applyFilters('/fees/posting', f.value) }

const lifecycle = (v) => v.lifecycle_status ?? v.status ?? ''
const isDraft = (v) => lifecycle(v) === 'draft'

// Bulk post (drafts only)
const selectedIds = ref([])
const draftIdsOnPage = computed(() => (props.rows.data ?? []).filter(isDraft).map((v) => v.id))
function toggleSelect(id, checked) {
    selectedIds.value = checked ? [...new Set([...selectedIds.value, id])] : selectedIds.value.filter((x) => x !== id)
}
function toggleAll(checked) { selectedIds.value = checked ? [...draftIdsOnPage.value] : [] }
const bulkForm = useForm({})
function postSelected() {
    if (!selectedIds.value.length) return
    if (!confirm(`Post ${selectedIds.value.length} draft voucher(s)? Posted vouchers can be collected against.`)) return
    businessError.value = ''
    bulkForm.transform(() => ({ ids: selectedIds.value }))
        .post('/fees/posting/bulk', { preserveScroll: true, onSuccess: () => { selectedIds.value = [] } })
}
function postOne(v) {
    if (!confirm(`Post voucher ${v.voucher_no ?? '#' + v.id}?`)) return
    businessError.value = ''
    router.post(`/fees/posting/${v.id}/post`, {}, { preserveScroll: true })
}
function destroyRow(v) {
    if (confirm(`Delete draft voucher ${v.voucher_no ?? '#' + v.id}? This cannot be undone.`)) {
        businessError.value = ''
        router.delete(`/fees/posting/${v.id}`, { preserveScroll: true })
    }
}

// Edit due date (draft only)
const editing = ref(null)
const editForm = useForm({ due_date: '' })
function openEdit(v) {
    editing.value = v
    editForm.clearErrors()
    editForm.due_date = String(v.due_date ?? '').slice(0, 10)
}
function submitEdit() {
    businessError.value = ''
    editForm.put(`/fees/posting/${editing.value.id}`, { preserveScroll: true, onSuccess: () => { editing.value = null } })
}

// Cancel with reason
const cancelling = ref(null)
const cancelForm = useForm({ reason: '' })
function submitCancel(reason) {
    businessError.value = ''
    cancelForm.reason = reason
    cancelForm.post(`/fees/posting/${cancelling.value.id}/cancel`, {
        preserveScroll: true,
        onSuccess: () => { cancelling.value = null },
    })
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Send class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Voucher Posting</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Post draft vouchers so parents can pay against them. Posted vouchers cannot be edited or deleted.</p>
            </div>
            <button v-if="canManage" type="button" :disabled="!selectedIds.length || bulkForm.processing" :class="btnPrimary" @click="postSelected">
                <Send class="h-4 w-4" /> Post Selected{{ selectedIds.length ? ` (${selectedIds.length})` : '' }}
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            <SummaryCard label="Draft Vouchers" :value="summary.draft_count ?? 0" :sub="summary.draft_amount !== undefined ? fmtRs(summary.draft_amount) : ''" tone="text-sky-600 dark:text-sky-400" />
            <SummaryCard label="Posted Vouchers" :value="summary.posted_count ?? 0" :sub="summary.posted_amount !== undefined ? fmtRs(summary.posted_amount) : ''" tone="text-violet-600 dark:text-violet-400" />
            <SummaryCard label="Cancelled" :value="summary.cancelled_count ?? 0" tone="text-red-600 dark:text-red-400" />
            <SummaryCard label="Draft Amount" :value="fmtRs(summary.draft_amount)" />
            <SummaryCard label="Posted Amount" :value="fmtRs(summary.posted_amount)" />
        </div>

        <form v-if="editing && canManage" @submit.prevent="submitEdit" :class="cardCls" class="mt-4 max-w-md p-4">
            <h2 class="text-base font-semibold">Edit Due Date — {{ editing.voucher_no ?? ('#' + editing.id) }}</h2>
            <div class="mt-4">
                <label :class="labelCls">Due Date <span class="text-red-500">*</span></label>
                <input v-model="editForm.due_date" type="date" :class="inputCls" class="w-full" required />
                <p v-if="editForm.errors.due_date" :class="errCls">{{ editForm.errors.due_date }}</p>
            </div>
            <div class="mt-4 flex gap-2">
                <button type="submit" :disabled="editForm.processing" :class="btnPrimary">Save Due Date</button>
                <button type="button" :class="btnGhost" @click="editing = null">Cancel</button>
            </div>
        </form>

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
            <select v-model="f.lifecycle_status" @change="onFilter" :class="inputCls" title="Status">
                <option value="">All statuses</option>
                <option value="draft">Draft</option>
                <option value="posted">Posted</option>
                <option value="cancelled">Cancelled</option>
            </select>
            <div class="relative">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" @input="onSearch" type="search" placeholder="Search voucher, student…" :class="inputCls" class="pl-9" />
            </div>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">{{ rows.total }} voucher{{ rows.total === 1 ? '' : 's' }}<span v-if="rows.last_page > 1"> &bull; page {{ rows.current_page }} of {{ rows.last_page }}</span></span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th v-if="canManage" :class="thCls" class="w-10">
                            <input type="checkbox" :class="checkCls" title="Select all drafts on this page"
                                :checked="draftIdsOnPage.length > 0 && draftIdsOnPage.every((id) => selectedIds.includes(id))"
                                @change="toggleAll($event.target.checked)" />
                        </th>
                        <th :class="thCls">Voucher</th><th :class="thCls">Student</th><th :class="thCls">Month</th>
                        <th :class="thCls">Due Date</th><th :class="thCls" class="text-right">Total Due</th>
                        <th :class="thCls" class="text-right">Remaining</th><th :class="thCls">Status</th>
                        <th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="v in rows.data" :key="v.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td v-if="canManage" :class="tdCls">
                            <input v-if="isDraft(v)" type="checkbox" :class="checkCls" :checked="selectedIds.includes(v.id)" title="Select draft for bulk posting" @change="toggleSelect(v.id, $event.target.checked)" />
                        </td>
                        <td :class="tdCls" class="font-medium">{{ v.voucher_no ?? ('#' + v.id) }}</td>
                        <td :class="tdCls">
                            <span class="block font-medium">{{ studentOf(v).name }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ studentOf(v).admission_no }} &bull; Class {{ classSection(studentOf(v)) }} &bull; Roll {{ studentOf(v).roll_no }}</span>
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ v.month_label ?? fmtMonth(v.month) }}</td>
                        <td :class="tdCls" class="whitespace-nowrap">{{ fmtDate(v.due_date) }}</td>
                        <td :class="tdCls" class="text-right font-medium">{{ fmtRs(v.total_due) }}</td>
                        <td :class="tdCls" class="text-right">{{ fmtRs(v.remaining ?? v.total_due) }}</td>
                        <td :class="tdCls">
                            <span :class="badgeCls(lifecycle(v))">{{ labelize(lifecycle(v)) }}</span>
                            <span v-if="v.status && v.lifecycle_status && v.status !== v.lifecycle_status" :class="badgeCls(v.status)" class="ml-1">{{ labelize(v.status) }}</span>
                            <span v-if="lifecycle(v) === 'cancelled' && v.cancel_reason" class="block max-w-[180px] truncate text-xs text-red-600 dark:text-red-400" :title="v.cancel_reason">{{ v.cancel_reason }}</span>
                        </td>
                        <td :class="tdCls">
                            <span class="flex items-center justify-end gap-1">
                                <Link :href="`/fees/vouchers/${v.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View voucher"><Eye class="h-4 w-4" /></Link>
                                <Link :href="`/fees/printing/voucher/${v.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" title="Print voucher"><Printer class="h-4 w-4" /></Link>
                                <template v-if="canManage">
                                    <button v-if="isDraft(v)" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-emerald-100 text-emerald-700 ring-emerald-300 hover:bg-emerald-200 hover:text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-400 dark:ring-emerald-900" title="Post voucher" @click="postOne(v)"><Send class="h-4 w-4" /></button>
                                    <button v-if="isDraft(v)" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" title="Edit due date" @click="openEdit(v)"><Pencil class="h-4 w-4" /></button>
                                    <button v-if="lifecycle(v) !== 'cancelled'" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Cancel voucher" @click="cancelling = v"><X class="h-4 w-4" /></button>
                                    <button v-if="isDraft(v)" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" title="Delete draft voucher" @click="destroyRow(v)"><Trash2 class="h-4 w-4" /></button>
                                </template>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data?.length"><td :colspan="canManage ? 9 : 8" class="px-4 py-8 text-center text-slate-400">No vouchers match these filters.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="rows.links" />

        <ReasonModal :show="!!cancelling" title="Cancel Voucher"
            :message="cancelling ? `Voucher ${cancelling.voucher_no ?? '#' + cancelling.id} will be cancelled and can no longer be collected against.` : ''"
            :processing="cancelForm.processing" :error="cancelForm.errors.reason ?? ''"
            @close="cancelling = null" @confirm="submitCancel" />
    </AppLayout>
</template>
