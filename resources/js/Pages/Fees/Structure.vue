<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from '../Classes/Pagination.vue'
import { router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Layers, Pencil, Plus, Search, Trash2, X } from 'lucide-vue-next'
import {
    applyFilters, badgeCls, btnGhost, btnPrimary, cardCls, checkCls, errCls, filterBarCls,
    fmtRs, iconBtnCls, iconBtnDangerCls, inputCls, labelCls, labelize, normalizeOptions,
    tableWrapCls, tdCls, thCls, useBusinessError,
} from './shared'

const props = defineProps({
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const classOptions = computed(() => normalizeOptions(props.options?.classes, 'Class'))
const feeTypeOptions = computed(() => normalizeOptions(props.options?.fee_types))
const frequencyOptions = computed(() => normalizeOptions(props.options?.frequencies))
const sessionOptions = computed(() => normalizeOptions(props.options?.sessions))

const f = ref({
    search: props.filters.search ?? '', class: props.filters.class ?? '',
    fee_type: props.filters.fee_type ?? '', frequency: props.filters.frequency ?? '',
    status: props.filters.status ?? '', session: props.filters.session ?? '',
})
let timer = null
function onSearch() { clearTimeout(timer); timer = setTimeout(() => applyFilters('/fees/structure', f.value), 350) }
function onFilter() { applyFilters('/fees/structure', f.value) }

// ---- Add / edit form (separate panel) ----
const showForm = ref(false)
const editing = ref(null)
const form = useForm({ name: '', fee_type: '', class: '', amount: '', frequency: 'monthly', session: '', is_active: true })
function openAdd() {
    editing.value = null
    form.reset(); form.clearErrors()
    form.frequency = frequencyOptions.value[0]?.value ?? 'monthly'
    form.session = sessionOptions.value[0]?.value ?? ''
    form.is_active = true
    showForm.value = true
}
function openEdit(row) {
    editing.value = row
    form.clearErrors()
    form.name = row.name ?? ''; form.fee_type = row.fee_type ?? ''; form.class = row.class ?? ''
    form.amount = row.amount ?? ''; form.frequency = row.frequency ?? 'monthly'
    form.session = row.session ?? ''; form.is_active = !!row.is_active
    showForm.value = true
}
function submit() {
    businessError.value = ''
    const opts = { preserveScroll: true, onSuccess: () => { showForm.value = false; editing.value = null } }
    const payload = (data) => ({ ...data, amount: Number(data.amount), class: data.class === '' ? null : data.class, is_active: !!data.is_active })
    if (editing.value) form.transform(payload).put(`/fees/structure/${editing.value.id}`, opts)
    else form.transform(payload).post('/fees/structure', opts)
}
function destroyRow(row) {
    if (confirm(`Delete fee structure "${row.name}"? This cannot be undone.`)) {
        businessError.value = ''
        router.delete(`/fees/structure/${row.id}`, { preserveScroll: true })
    }
}
</script>

<template>
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Layers class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Fee Structure</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Fee heads per class, amount and frequency. Allocated to students from Student Fee Allocation.</p>
            </div>
            <button v-if="canManage" type="button" :class="btnPrimary" @click="showForm ? (showForm = false) : openAdd()">
                <Plus class="h-4 w-4" /> Add Fee Structure
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <form v-if="showForm && canManage" @submit.prevent="submit" :class="cardCls" class="mt-4 p-4">
            <div class="flex items-start justify-between">
                <h2 class="text-base font-semibold">{{ editing ? 'Edit Fee Structure' : 'New Fee Structure' }}</h2>
                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close" @click="showForm = false"><X class="h-4 w-4" /></button>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label :class="labelCls">Name <span class="text-red-500">*</span></label>
                    <input v-model="form.name" type="text" placeholder="e.g. Tuition Fee" :class="inputCls" class="w-full" required />
                    <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                </div>
                <div>
                    <label :class="labelCls">Fee Type <span class="text-red-500">*</span></label>
                    <select v-if="feeTypeOptions.length" v-model="form.fee_type" :class="inputCls" class="w-full" required>
                        <option value="">Select fee type</option>
                        <option v-for="o in feeTypeOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
                    </select>
                    <input v-else v-model="form.fee_type" type="text" placeholder="e.g. tuition" :class="inputCls" class="w-full" required />
                    <p v-if="form.errors.fee_type" :class="errCls">{{ form.errors.fee_type }}</p>
                </div>
                <div>
                    <label :class="labelCls">Class</label>
                    <select v-model="form.class" :class="inputCls" class="w-full">
                        <option value="">All classes</option>
                        <option v-for="o in classOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <p v-if="form.errors.class" :class="errCls">{{ form.errors.class }}</p>
                </div>
                <div>
                    <label :class="labelCls">Amount (Rs) <span class="text-red-500">*</span></label>
                    <input v-model.number="form.amount" type="number" min="0" step="any" :class="inputCls" class="w-full" required />
                    <p v-if="form.errors.amount" :class="errCls">{{ form.errors.amount }}</p>
                </div>
                <div>
                    <label :class="labelCls">Frequency <span class="text-red-500">*</span></label>
                    <select v-if="frequencyOptions.length" v-model="form.frequency" :class="inputCls" class="w-full" required>
                        <option v-for="o in frequencyOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
                    </select>
                    <input v-else v-model="form.frequency" type="text" :class="inputCls" class="w-full" required />
                    <p v-if="form.errors.frequency" :class="errCls">{{ form.errors.frequency }}</p>
                </div>
                <div>
                    <label :class="labelCls">Session</label>
                    <select v-if="sessionOptions.length" v-model="form.session" :class="inputCls" class="w-full">
                        <option value="">Current session</option>
                        <option v-for="o in sessionOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <input v-else v-model="form.session" type="text" placeholder="Session" :class="inputCls" class="w-full" />
                    <p v-if="form.errors.session" :class="errCls">{{ form.errors.session }}</p>
                </div>
                <label class="flex items-center gap-2 self-end pb-2 text-sm">
                    <input v-model="form.is_active" type="checkbox" :class="checkCls" /> Active
                </label>
            </div>
            <div class="mt-4 flex gap-2">
                <button type="submit" :disabled="form.processing" :class="btnPrimary">{{ editing ? 'Save Changes' : 'Save Fee Structure' }}</button>
                <button type="button" :class="btnGhost" @click="showForm = false">Cancel</button>
            </div>
        </form>

        <div :class="filterBarCls">
            <div class="relative">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="f.search" @input="onSearch" type="search" placeholder="Search name…" :class="inputCls" class="pl-9" />
            </div>
            <select v-model="f.class" @change="onFilter" :class="inputCls" title="Class">
                <option value="">All classes</option>
                <option v-for="o in classOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <select v-model="f.fee_type" @change="onFilter" :class="inputCls" title="Fee type">
                <option value="">All fee types</option>
                <option v-for="o in feeTypeOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
            </select>
            <select v-model="f.frequency" @change="onFilter" :class="inputCls" title="Frequency">
                <option value="">All frequencies</option>
                <option v-for="o in frequencyOptions" :key="o.value" :value="o.value">{{ labelize(o.label) }}</option>
            </select>
            <select v-model="f.status" @change="onFilter" :class="inputCls" title="Status">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
            <select v-if="sessionOptions.length" v-model="f.session" @change="onFilter" :class="inputCls" title="Session">
                <option value="">All sessions</option>
                <option v-for="o in sessionOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">{{ rows.total }} structure{{ rows.total === 1 ? '' : 's' }}<span v-if="rows.last_page > 1"> &bull; page {{ rows.current_page }} of {{ rows.last_page }}</span></span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th :class="thCls">Name</th><th :class="thCls">Fee Type</th><th :class="thCls">Class</th>
                        <th :class="thCls" class="text-right">Amount</th><th :class="thCls">Frequency</th><th :class="thCls">Session</th>
                        <th :class="thCls">Allocations</th><th :class="thCls">Status</th><th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td :class="tdCls" class="font-medium">{{ r.name }}</td>
                        <td :class="tdCls">{{ labelize(r.fee_type) }}</td>
                        <td :class="tdCls">{{ r.class_label ?? (r.class ? 'Class ' + r.class : 'All classes') }}</td>
                        <td :class="tdCls" class="text-right font-medium">{{ fmtRs(r.amount) }}</td>
                        <td :class="tdCls">{{ labelize(r.frequency) }}</td>
                        <td :class="tdCls">{{ r.session ?? '—' }}</td>
                        <td :class="tdCls">{{ r.allocation_count ?? 0 }}<span v-if="r.voucher_item_count" class="text-slate-400"> &bull; {{ r.voucher_item_count }} voucher items</span></td>
                        <td :class="tdCls"><span :class="badgeCls(r.is_active ? 'active' : 'inactive')">{{ r.is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td :class="tdCls">
                            <span v-if="canManage" class="flex items-center justify-end gap-1">
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" title="Edit fee structure" @click="openEdit(r)"><Pencil class="h-4 w-4" /></button>
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" title="Delete fee structure" @click="destroyRow(r)"><Trash2 class="h-4 w-4" /></button>
                            </span>
                            <span v-else class="block text-right text-slate-400">—</span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data?.length"><td colspan="9" class="px-4 py-8 text-center text-slate-400">No fee structures found. Add one to start allocating fees.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="rows.links" />
    </AppLayout>
</template>
