<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import SummaryCard from './SummaryCard.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Pencil, Plus, Search, Trash2, Users, Wallet, X } from 'lucide-vue-next'
import {
    applyFilters, badgeCls, btnGhost, btnPrimary, cardCls, checkCls, classSection, errCls,
    filterBarCls, fmtRs, iconBtnCls, iconBtnDangerCls, inputCls, labelCls, labelize,
    normalizeOptions, num, studentOf, tableWrapCls, tdCls, thCls, useBusinessError,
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
const allStructures = computed(() => props.options?.structures ?? [])
const defaults = computed(() => props.options?.defaults ?? {})

function sectionsFor(cls) {
    const cs = props.options?.class_sections
    if (cs && !Array.isArray(cs) && cls) return normalizeOptions(cs[cls] ?? [])
    if (Array.isArray(cs) && cls) return normalizeOptions(cs.filter((x) => String(x.class ?? '') === String(cls)).map((x) => x.section ?? x))
    return normalizeOptions(props.options?.sections ?? [])
}

const f = ref({
    search: props.filters.search ?? '', class: props.filters.class ?? '',
    section: props.filters.section ?? '', allocation_status: props.filters.allocation_status ?? '',
})
const sectionOptions = computed(() => sectionsFor(f.value.class))
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(() => applyFilters('/fees/allocation', f.value), 350) }
function onClassFilter() { f.value.section = ''; applyFilters('/fees/allocation', f.value) }
function onFilter() { applyFilters('/fees/allocation', f.value) }

// ---- Allocation form: individual / bulk class-section / selected ----
const showForm = ref(false)
const mode = ref('individual') // individual | bulk | selected
const editing = ref(null) // allocation being edited
const targetStudent = ref(null)
const selectedIds = ref([])
const form = useForm({
    student_id: null, class: '', section: '', structure_ids: [],
    discount_type: 'none', discount_value: 0, late_fee_amount: 0, late_fee_grace_days: 0, is_active: true,
})

function applicableStructures() {
    const cls = mode.value === 'individual' ? targetStudent.value?.class : mode.value === 'bulk' ? form.class : ''
    return allStructures.value.filter((s) => {
        if (s.is_active === false) return false
        if (!cls) return true
        return !s.class || String(s.class) === String(cls)
    })
}
const structureOptions = computed(applicableStructures)
const bulkSectionOptions = computed(() => sectionsFor(form.class))

function seedDefaults() {
    const d = defaults.value
    form.structure_ids = [...(d.structure_ids ?? [])]
    form.discount_type = d.discount_type ?? 'none'
    form.discount_value = d.discount_value ?? 0
    form.late_fee_amount = d.late_fee_amount ?? 0
    form.late_fee_grace_days = d.late_fee_grace_days ?? 0
    form.is_active = d.is_active ?? true
}
function openIndividual(row) {
    const s = studentOf(row)
    mode.value = 'individual'; targetStudent.value = s; editing.value = row.allocation ?? null
    form.clearErrors(); form.student_id = s.id
    if (row.allocation) {
        const a = row.allocation
        form.structure_ids = [...(a.structure_ids ?? (a.structures ?? []).map((x) => x.id))]
        form.discount_type = a.discount_type ?? 'none'
        form.discount_value = a.discount_value ?? 0
        form.late_fee_amount = a.late_fee_amount ?? 0
        form.late_fee_grace_days = a.late_fee_grace_days ?? 0
        form.is_active = a.is_active ?? true
    } else seedDefaults()
    showForm.value = true
    window.scrollTo({ top: 0, behavior: 'smooth' })
}
function openBulk() {
    mode.value = selectedIds.value.length ? 'selected' : 'bulk'
    targetStudent.value = null; editing.value = null
    form.clearErrors(); form.student_id = null
    form.class = f.value.class ?? ''; form.section = f.value.section ?? ''
    seedDefaults(); showForm.value = true
    window.scrollTo({ top: 0, behavior: 'smooth' })
}
const estimate = computed(() => {
    const sum = allStructures.value.filter((s) => form.structure_ids.includes(s.id)).reduce((n, s) => n + num(s.amount), 0)
    let discount = 0
    if (form.discount_type === 'percentage') discount = (sum * num(form.discount_value)) / 100
    else if (form.discount_type === 'fixed') discount = num(form.discount_value)
    return { sum, discount, total: Math.max(0, sum - discount) }
})

function submit() {
    businessError.value = ''
    const opts = { preserveScroll: true, onSuccess: () => { showForm.value = false; selectedIds.value = [] } }
    const base = {
        structure_ids: form.structure_ids,
        discount_type: form.discount_type,
        discount_value: num(form.discount_value),
        late_fee_amount: num(form.late_fee_amount),
        late_fee_grace_days: Number(form.late_fee_grace_days) || 0,
        is_active: !!form.is_active,
    }
    if (mode.value === 'individual' && editing.value) {
        form.transform(() => ({ ...base, student_id: form.student_id })).put(`/fees/allocation/${editing.value.id}`, opts)
    } else if (mode.value === 'individual') {
        form.transform(() => ({ ...base, mode: 'individual', student_id: form.student_id, student_ids: [], class: null, section: null })).post('/fees/allocation', opts)
    } else if (mode.value === 'selected') {
        form.transform(() => ({ ...base, mode: 'selected', student_id: null, student_ids: selectedIds.value, class: form.class || null, section: form.section || null })).post('/fees/allocation', opts)
    } else {
        form.transform(() => ({ ...base, mode: 'bulk', student_id: null, student_ids: [], class: form.class, section: form.section || null })).post('/fees/allocation', opts)
    }
}
function destroyAllocation(row) {
    if (!row.allocation) return
    if (confirm(`Remove fee allocation for ${studentOf(row).name}?`)) {
        businessError.value = ''
        router.delete(`/fees/allocation/${row.allocation.id}`, { preserveScroll: true })
    }
}
function toggleSelect(id, checked) {
    selectedIds.value = checked ? [...new Set([...selectedIds.value, id])] : selectedIds.value.filter((x) => x !== id)
}
const structureNames = (a) => (a?.structures ?? []).map((s) => s.name ?? labelize(s.fee_type)).join(', ') || '—'
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Wallet class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Student Fee Allocation</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Assign fee structures, discount and late fee to each student — individually or in bulk.</p>
            </div>
            <button v-if="canManage" type="button" :class="btnPrimary" @click="showForm ? (showForm = false) : openBulk()">
                <Users class="h-4 w-4" /> Bulk Allocate{{ selectedIds.length ? ` (${selectedIds.length} selected)` : '' }}
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <div class="mt-4 grid grid-cols-3 gap-3">
            <SummaryCard label="Allocated" :value="summary.allocated ?? 0" tone="text-emerald-600 dark:text-emerald-400" />
            <SummaryCard label="Unallocated" :value="summary.unallocated ?? 0" tone="text-amber-600 dark:text-amber-400" />
            <SummaryCard label="Total Students" :value="summary.total_students ?? rows.total ?? 0" />
        </div>

        <!-- Allocation form panel -->
        <form v-if="showForm && canManage" @submit.prevent="submit" :class="cardCls" class="mt-4 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold">
                        <template v-if="mode === 'individual'">{{ editing ? 'Edit Allocation' : 'Allocate Fee' }} — {{ targetStudent?.name }} <span class="text-sm font-normal text-slate-400">Class {{ classSection(targetStudent) }} &bull; {{ targetStudent?.admission_no }}</span></template>
                        <template v-else-if="mode === 'selected'">Bulk Allocate — {{ selectedIds.length }} selected student(s)</template>
                        <template v-else>Bulk Allocate — Class / Section</template>
                    </h2>
                    <div v-if="!editing" class="mt-2 flex flex-wrap gap-1">
                        <button v-for="m in [{ k: 'bulk', l: 'Class / Section' }, { k: 'selected', l: `Selected (${selectedIds.length})` }]" :key="m.k" type="button"
                            :disabled="mode === 'individual' || (m.k === 'selected' && !selectedIds.length)"
                            class="rounded-lg px-3 py-1.5 text-sm font-medium transition disabled:opacity-40"
                            :class="mode === m.k ? 'bg-rose-accent text-white dark:bg-cyan-accent dark:text-night' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-night-page dark:text-slate-300'"
                            @click="mode = m.k">{{ m.l }}</button>
                    </div>
                </div>
                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close" @click="showForm = false"><X class="h-4 w-4" /></button>
            </div>

            <div v-if="mode === 'bulk'" class="mt-4 grid gap-3 sm:grid-cols-2 lg:max-w-xl">
                <div>
                    <label :class="labelCls">Class <span class="text-red-500">*</span></label>
                    <select v-model="form.class" :class="inputCls" class="w-full" required @change="form.section = ''">
                        <option value="">Select class</option>
                        <option v-for="o in classOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <p v-if="form.errors.class" :class="errCls">{{ form.errors.class }}</p>
                </div>
                <div>
                    <label :class="labelCls">Section</label>
                    <select v-model="form.section" :class="inputCls" class="w-full">
                        <option value="">All sections</option>
                        <option v-for="o in bulkSectionOptions" :key="o.value" :value="o.value">Section {{ o.label }}</option>
                    </select>
                    <p v-if="form.errors.section" :class="errCls">{{ form.errors.section }}</p>
                </div>
            </div>

            <div class="mt-4">
                <label :class="labelCls">Fee Structures <span class="text-red-500">*</span></label>
                <div v-if="structureOptions.length" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <label v-for="s in structureOptions" :key="s.id" class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-slate-200 px-3 py-2 text-sm transition hover:border-rose-accent/50 dark:border-night-border dark:hover:border-cyan-accent/50">
                        <input v-model="form.structure_ids" type="checkbox" :value="s.id" :class="checkCls" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate font-medium">{{ s.name }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ labelize(s.fee_type) }} &bull; {{ s.class_label ?? (s.class ? 'Class ' + s.class : 'All classes') }} &bull; {{ labelize(s.frequency) }}</span>
                        </span>
                        <span class="font-medium">{{ fmtRs(s.amount) }}</span>
                    </label>
                </div>
                <p v-else class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700 dark:bg-amber-950/40 dark:text-amber-300">No active fee structure applies here. Create one in Fee Structure first.</p>
                <p v-if="form.errors.structure_ids" :class="errCls">{{ form.errors.structure_ids }}</p>
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div>
                    <label :class="labelCls">Discount Type</label>
                    <select v-model="form.discount_type" :class="inputCls" class="w-full">
                        <option value="none">No discount</option>
                        <option value="percentage">Percentage (%)</option>
                        <option value="fixed">Fixed amount (Rs)</option>
                    </select>
                    <p v-if="form.errors.discount_type" :class="errCls">{{ form.errors.discount_type }}</p>
                </div>
                <div>
                    <label :class="labelCls">Discount Value</label>
                    <input v-model.number="form.discount_value" type="number" min="0" step="any" :disabled="form.discount_type === 'none'" :class="inputCls" class="w-full disabled:opacity-50" />
                    <p v-if="form.errors.discount_value" :class="errCls">{{ form.errors.discount_value }}</p>
                </div>
                <div>
                    <label :class="labelCls">Late Fee (Rs)</label>
                    <input v-model.number="form.late_fee_amount" type="number" min="0" step="any" :class="inputCls" class="w-full" />
                    <p v-if="form.errors.late_fee_amount" :class="errCls">{{ form.errors.late_fee_amount }}</p>
                </div>
                <div>
                    <label :class="labelCls">Late Fee Grace Days</label>
                    <input v-model.number="form.late_fee_grace_days" type="number" min="0" max="365" :class="inputCls" class="w-full" />
                    <p v-if="form.errors.late_fee_grace_days" :class="errCls">{{ form.errors.late_fee_grace_days }}</p>
                </div>
                <label class="flex items-center gap-2 self-end pb-2 text-sm"><input v-model="form.is_active" type="checkbox" :class="checkCls" /> Active</label>
            </div>

            <p class="mt-4 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600 dark:bg-night-page dark:text-slate-300">
                Estimate per student: structures {{ fmtRs(estimate.sum) }}<span v-if="estimate.discount"> &minus; discount {{ fmtRs(estimate.discount) }}</span> = <strong>{{ fmtRs(estimate.total) }}</strong>.
                Final monthly totals are calculated by the server when vouchers are generated.
            </p>
            <div class="mt-4 flex gap-2">
                <button type="submit" :disabled="form.processing || !form.structure_ids.length" :class="btnPrimary">
                    {{ mode === 'individual' ? (editing ? 'Save Allocation' : 'Allocate') : 'Apply Allocation' }}
                </button>
                <button type="button" :class="btnGhost" @click="showForm = false">Cancel</button>
            </div>
        </form>

        <div :class="filterBarCls">
            <div class="relative">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" @input="onSearch" type="search" placeholder="Search name, admission, roll…" :class="inputCls" class="pl-9" />
            </div>
            <select v-model="f.class" @change="onClassFilter" :class="inputCls" title="Class">
                <option value="">All classes</option>
                <option v-for="o in classOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <select v-model="f.section" @change="onFilter" :class="inputCls" title="Section">
                <option value="">All sections</option>
                <option v-for="o in sectionOptions" :key="o.value" :value="o.value">Section {{ o.label }}</option>
            </select>
            <select v-model="f.allocation_status" @change="onFilter" :class="inputCls" title="Allocation status">
                <option value="">All students</option>
                <option value="allocated">Allocated</option>
                <option value="unallocated">Unallocated</option>
            </select>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">{{ rows.total }} student{{ rows.total === 1 ? '' : 's' }}<span v-if="rows.last_page > 1"> &bull; page {{ rows.current_page }} of {{ rows.last_page }}</span></span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th v-if="canManage" :class="thCls" class="w-10"></th>
                        <th :class="thCls">Student</th><th :class="thCls">Class</th><th :class="thCls">Allocation</th>
                        <th :class="thCls">Discount</th><th :class="thCls" class="text-right">Monthly Total</th>
                        <th :class="thCls">Status</th><th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="studentOf(r).id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td v-if="canManage" :class="tdCls">
                            <input type="checkbox" :class="checkCls" :checked="selectedIds.includes(studentOf(r).id)" title="Select for bulk allocation" @change="toggleSelect(studentOf(r).id, $event.target.checked)" />
                        </td>
                        <td :class="tdCls">
                            <span class="block font-medium">{{ studentOf(r).name }}</span>
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ studentOf(r).admission_no }} &bull; Roll {{ studentOf(r).roll_no }}<span v-if="studentOf(r).guardian_phone"> &bull; {{ studentOf(r).guardian_phone }}</span></span>
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap">Class {{ classSection(studentOf(r)) }}</td>
                        <td :class="tdCls">
                            <template v-if="r.allocation">
                                <span class="block max-w-xs truncate" :title="structureNames(r.allocation)">{{ structureNames(r.allocation) }}</span>
                                <span v-if="num(r.allocation.late_fee_amount)" class="block text-xs text-slate-500 dark:text-slate-400">Late fee {{ fmtRs(r.allocation.late_fee_amount) }} after {{ r.allocation.late_fee_grace_days ?? 0 }} grace day(s)</span>
                            </template>
                            <span v-else class="text-slate-400">Not allocated</span>
                        </td>
                        <td :class="tdCls" class="whitespace-nowrap">
                            <template v-if="r.allocation && r.allocation.discount_type && r.allocation.discount_type !== 'none'">
                                {{ r.allocation.discount_type === 'percentage' ? r.allocation.discount_value + '%' : fmtRs(r.allocation.discount_value) }}
                                <span v-if="r.allocation.discount_preview" class="block text-xs text-slate-500 dark:text-slate-400">&minus; {{ fmtRs(r.allocation.discount_preview) }}</span>
                            </template>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td :class="tdCls" class="text-right font-medium">{{ r.allocation ? fmtRs(r.allocation.total_preview ?? r.allocation.monthly_total) : '—' }}</td>
                        <td :class="tdCls">
                            <span :class="badgeCls(r.allocation ? (r.allocation.is_active === false ? 'inactive' : 'allocated') : 'unallocated')">
                                {{ r.allocation ? (r.allocation.is_active === false ? 'Inactive' : 'Allocated') : 'Unallocated' }}
                            </span>
                        </td>
                        <td :class="tdCls">
                            <span v-if="canManage" class="flex items-center justify-end gap-1">
                                <button type="button" :class="iconBtnCls" :title="r.allocation ? 'Edit allocation' : 'Allocate fee'" @click="openIndividual(r)">
                                    <component :is="r.allocation ? Pencil : Plus" class="h-4 w-4" />
                                </button>
                                <button v-if="r.allocation" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" title="Remove allocation" @click="destroyAllocation(r)"><Trash2 class="h-4 w-4" /></button>
                            </span>
                            <span v-else class="block text-right text-slate-400">—</span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data?.length"><td :colspan="canManage ? 8 : 7" class="px-4 py-8 text-center text-slate-400">No students match these filters.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="rows.links" />
    </AppLayout>
</template>
