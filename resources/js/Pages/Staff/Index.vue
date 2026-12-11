<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { reactive, watch, computed } from 'vue'
import { ArrowLeft, Eye, Pencil, Plus, Search, Trash2, X } from 'lucide-vue-next'
import { inputCls, staffStatusBadge, initials, toOptions } from './shared'

const props = defineProps({
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    departments: { type: Array, default: () => [] },
    designations: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})

const deptOptions = computed(() => toOptions(props.options?.departments ?? props.departments))
const desigOptions = computed(() => toOptions(props.options?.designations ?? props.designations))
const statusOptions = computed(() => {
    const o = toOptions(props.options?.statuses)
    return o.length ? o : [{ value: 'active', label: 'Active' }, { value: 'on_leave', label: 'On Leave' }, { value: 'left', label: 'Left' }]
})

const canManage = computed(() => props.can?.manage ?? true)

const form = reactive({
    search: props.filters.search ?? '',
    department: props.filters.department ?? '',
    designation: props.filters.designation ?? '',
    status: props.filters.status ?? '',
    gender: props.filters.gender ?? '',
})
let timer = null
function applyFilters() {
    const params = {}
    for (const [k, v] of Object.entries(form)) if (v !== '' && v != null) params[k] = v
    router.get('/staff', params, { preserveState: true, replace: true, preserveScroll: true })
}
function onSearchInput() { clearTimeout(timer); timer = setTimeout(applyFilters, 400) }
watch(() => [form.department, form.designation, form.status, form.gender], applyFilters)

function destroyRow(id, name) {
    if (confirm(`Delete staff member ${name}? This cannot be undone.`)) {
        router.delete(`/staff/${id}`, { preserveScroll: true })
    }
}
function cancelRow(id) {
    const reason = prompt('Reason for deactivating this staff member (required):')
    if (reason === null) return
    if (!reason.trim()) { alert('A reason is required to deactivate.'); return }
    router.post(`/staff/${id}/cancel`, { reason: reason.trim() }, { preserveScroll: true })
}
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>
        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Staff List</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">All staff of this branch — teaching, admin and support.</p>
            </div>
            <Link v-if="canManage" href="/staff/create" class="inline-flex items-center gap-1.5 rounded-lg bg-rose-accent px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-rose-accent-dark dark:bg-cyan-accent dark:text-night">
                <Plus class="h-4 w-4" /> Add Staff
            </Link>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="form.search" @input="onSearchInput" type="search" placeholder="Search name, CNIC, phone, designation…" :class="inputCls" class="w-full pl-9" />
            </div>
            <select v-model="form.department" :class="inputCls">
                <option value="">All departments</option>
                <option v-for="d in deptOptions" :key="d.value" :value="d.value">{{ d.label }}</option>
            </select>
            <select v-model="form.designation" :class="inputCls">
                <option value="">All designations</option>
                <option v-for="d in desigOptions" :key="d.value" :value="d.value">{{ d.label }}</option>
            </select>
            <select v-model="form.status" :class="inputCls">
                <option value="">All statuses</option>
                <option v-for="s in statusOptions" :key="s.value" :value="s.value">{{ s.label }}</option>
            </select>
            <select v-model="form.gender" :class="inputCls">
                <option value="">All genders</option>
                <option value="male">Male</option>
                <option value="female">Female</option>
            </select>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.total }} record{{ rows.total === 1 ? '' : 's' }}
                <span v-if="rows.last_page > 1">&bull; page {{ rows.current_page }} of {{ rows.last_page }}</span>
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Staff</th>
                        <th class="px-3 py-2 font-semibold">Designation</th>
                        <th class="px-3 py-2 font-semibold">Department</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Phone</th>
                        <th class="min-w-28 whitespace-nowrap px-3 py-2 font-semibold">Joining Date</th>
                        <th class="px-3 py-2 font-semibold">Status</th>
                        <th class="px-3 py-2 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="cursor-pointer border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page" @click="router.get(`/staff/${r.id}`)">
                        <td class="px-3 py-2">
                            <span class="flex items-center gap-3">
                                <img v-if="r.photo_url" :src="r.photo_url" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover ring-1 ring-slate-200 dark:ring-night-border" />
                                <span v-else class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-rose-accent text-xs font-bold uppercase text-white dark:bg-cyan-accent dark:text-night">{{ initials(r.name) }}</span>
                                <span class="min-w-0">
                                    <span class="block truncate font-medium">{{ r.name }}</span>
                                    <span v-if="r.staff_code" class="block text-xs text-slate-400">{{ r.staff_code }}</span>
                                </span>
                            </span>
                        </td>
                        <td class="px-3 py-2">{{ r.designation ?? '—' }}</td>
                        <td class="px-3 py-2 capitalize">{{ r.department_label ?? r.department ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ r.phone ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ r.joining_date ?? '—' }}</td>
                        <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="staffStatusBadge(r.status)">{{ r.status_label ?? (r.status ?? '').replace('_', ' ') }}</span></td>
                        <td class="px-3 py-2" @click.stop>
                            <span class="flex items-center justify-end gap-1">
                                <Link :href="`/staff/${r.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View profile"><Eye class="h-4 w-4" /></Link>
                                <Link v-if="canManage" :href="`/staff/${r.id}/edit`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" title="Edit"><Pencil class="h-4 w-4" /></Link>
                                <button v-if="canManage && r.status === 'active'" @click="cancelRow(r.id)" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Deactivate"><X class="h-4 w-4" /></button>
                                <button v-if="canManage" @click="destroyRow(r.id, r.name)" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" title="Delete"><Trash2 class="h-4 w-4" /></button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="7" class="px-4 py-8 text-center text-slate-400">No staff match these filters.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="rows.links && rows.links.length > 3" class="mt-4 flex flex-wrap items-center justify-center gap-1">
            <Link v-for="link in rows.links" :key="link.label" :href="link.url ?? '#'" :class="['rounded-lg px-3 py-1.5 text-sm transition', link.active ? 'bg-rose-accent font-semibold text-white dark:bg-cyan-accent dark:text-night' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-300 dark:ring-night-border', !link.url ? 'pointer-events-none opacity-40' : '']" preserve-scroll><span v-html="link.label" /></Link>
        </div>
    </AppLayout>
</template>
