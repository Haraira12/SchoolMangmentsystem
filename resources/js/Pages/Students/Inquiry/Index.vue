<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { reactive, watch } from 'vue'
import { ArrowLeft, Eye, Pencil, Plus, Search, Trash2, X } from 'lucide-vue-next'
import { inputCls, statusBadge, fmtDate } from '../shared'

const props = defineProps({
    rows: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})

const form = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? '',
    source: props.filters.source ?? '',
    class: props.filters.class ?? '',
    date: props.filters.date ?? '',
})
let timer = null
function applyFilters() {
    const params = {}
    for (const [k, v] of Object.entries(form)) if (v !== '' && v != null) params[k] = v
    router.get('/students/inquiry', params, { preserveState: true, replace: true, preserveScroll: true })
}
function onSearchInput() { clearTimeout(timer); timer = setTimeout(applyFilters, 400) }
watch(() => [form.status, form.source, form.class, form.date], applyFilters)

function destroyRow(id) {
    if (confirm('Delete this inquiry? This cannot be undone.')) {
        router.delete(`/students/inquiry/${id}`, { preserveScroll: true })
    }
}
function rejectRow(id) {
    const reason = prompt('Reason for rejecting this inquiry (required):')
    if (reason === null) return
    if (!reason.trim()) { alert('A reason is required to reject.'); return }
    router.post(`/students/inquiry/${id}/status`, { status: 'rejected', reject_reason: reason.trim() }, { preserveScroll: true })
}
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>
        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Inquiry</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">First contact — not a student yet. Convert an inquiry into a registration.</p>
            </div>
            <Link v-if="can.manage" href="/students/inquiry/create" class="inline-flex items-center gap-1.5 rounded-lg bg-rose-accent px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-rose-accent-dark dark:bg-cyan-accent dark:text-night">
                <Plus class="h-4 w-4" /> New Inquiry
            </Link>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="form.search" @input="onSearchInput" type="search" placeholder="Search name, enquiry no., phone…" :class="inputCls" class="w-full pl-9" />
            </div>
            <select v-model="form.status" :class="inputCls">
                <option value="">All statuses</option>
                <option v-for="s in options.statuses" :key="s" :value="s" class="capitalize">{{ s.replace('_', ' ') }}</option>
            </select>
            <select v-model="form.source" :class="inputCls">
                <option value="">All sources</option>
                <option v-for="s in options.sources" :key="s" :value="s" class="capitalize">{{ s }}</option>
            </select>
            <select v-model="form.class" :class="inputCls">
                <option value="">All classes</option>
                <option v-for="c in options.classes" :key="c" :value="c">Class {{ c }}</option>
            </select>
            <input v-model="form.date" type="date" :class="inputCls" />
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.total }} record{{ rows.total === 1 ? '' : 's' }}
                <span v-if="rows.last_page > 1">&bull; page {{ rows.current_page }} of {{ rows.last_page }}</span>
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Enquiry No.</th>
                        <th class="px-3 py-2 font-semibold">Name</th>
                        <th class="px-3 py-2 font-semibold">Contact</th>
                        <th class="px-3 py-2 font-semibold">Class</th>
                        <th class="px-3 py-2 font-semibold">Source</th>
                        <th class="px-3 py-2 font-semibold">Date</th>
                        <th class="px-3 py-2 font-semibold">Follow-up Date</th>
                        <th class="px-3 py-2 font-semibold">Status</th>
                        <th class="px-3 py-2 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2 font-medium">{{ r.enquiry_no }}</td>
                        <td class="px-3 py-2">
                            <span class="block font-medium">{{ r.student_name }}</span>
                            <span v-if="r.father_name" class="text-xs text-slate-400">{{ r.father_name }}</span>
                        </td>
                        <td class="px-3 py-2">{{ r.phone }}<span v-if="r.whatsapp" class="block text-xs text-slate-400">WA: {{ r.whatsapp }}</span></td>
                        <td class="px-3 py-2">Class {{ r.class_applying }}</td>
                        <td class="px-3 py-2 capitalize">{{ r.source }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ r.created_at }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ fmtDate(r.follow_up_date) }}</td>
                        <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(r.status)">{{ r.status.replace('_', ' ') }}</span></td>
                        <td class="px-3 py-2">
                            <span class="flex items-center justify-end gap-1">
                                <Link :href="`/students/inquiry/${r.id}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View"><Eye class="h-4 w-4" /></Link>
                                <Link v-if="can.manage && !['converted', 'rejected'].includes(r.status)" :href="`/students/inquiry/${r.id}/edit`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" title="Edit"><Pencil class="h-4 w-4" /></Link>
                                <button v-if="can.manage && !['converted', 'rejected'].includes(r.status)" @click="rejectRow(r.id)" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Reject"><X class="h-4 w-4" /></button>
                                <button v-if="can.manage" @click="destroyRow(r.id)" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" title="Delete"><Trash2 class="h-4 w-4" /></button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="9" class="px-4 py-8 text-center text-slate-400">No inquiries match these filters.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="rows.links && rows.links.length > 3" class="mt-4 flex flex-wrap items-center justify-center gap-1">
            <Link v-for="link in rows.links" :key="link.label" :href="link.url ?? '#'" :class="['rounded-lg px-3 py-1.5 text-sm transition', link.active ? 'bg-rose-accent font-semibold text-white dark:bg-cyan-accent dark:text-night' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-300 dark:ring-night-border', !link.url ? 'pointer-events-none opacity-40' : '']" preserve-scroll><span v-html="link.label" /></Link>
        </div>
    </AppLayout>
</template>
