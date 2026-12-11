<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { reactive, watch } from 'vue'
import { ArrowLeft, Eye, Pencil, Search, Trash2, X } from 'lucide-vue-next'
import { inputCls, statusBadge } from '../shared'

const props = defineProps({
    rows: { type: Object, required: true },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})

const form = reactive({
    search: props.filters.search ?? '',
    class: props.filters.class ?? '',
    section: props.filters.section ?? '',
    gender: props.filters.gender ?? '',
    status: props.filters.status ?? '',
})
let timer = null
function applyFilters() {
    const params = {}
    for (const [k, v] of Object.entries(form)) if (v !== '' && v != null) params[k] = v
    router.get('/students/admission/admitted', params, { preserveState: true, replace: true, preserveScroll: true })
}
function onSearchInput() { clearTimeout(timer); timer = setTimeout(applyFilters, 400) }
watch(() => [form.class, form.section, form.gender, form.status], applyFilters)

function destroyRow(id) {
    if (confirm('Delete this student? This cannot be undone.')) router.delete(`/students/admission/students/${id}`, { preserveScroll: true })
}
function cancelRow(id) {
    const reason = prompt('Reason for cancelling this admission (required):')
    if (reason === null) return
    if (!reason.trim()) { alert('A reason is required to cancel.'); return }
    router.post(`/students/admission/students/${id}/cancel`, { reason: reason.trim() }, { preserveScroll: true })
}
</script>

<template>
    <AppLayout>
        <Link href="/students/admission" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-rose-accent dark:text-slate-400">
            <ArrowLeft class="h-4 w-4" /> Back to Admission
        </Link>
        <div class="mt-3">
            <h1 class="text-2xl font-semibold">Admitted Students</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Students admitted through Admission. Click a student to open the full profile.</p>
        </div>

        <div class="mt-5 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="form.search" @input="onSearchInput" type="search" placeholder="Search admission no., name, roll no., phone…" :class="inputCls" class="w-full pl-9" />
            </div>
            <select v-model="form.class" :class="inputCls">
                <option value="">All classes</option>
                <option v-for="c in options.classes" :key="c" :value="c">Class {{ c }}</option>
            </select>
            <select v-model="form.section" :class="inputCls">
                <option value="">All sections</option>
                <option v-for="s in options.sections" :key="s" :value="s">Section {{ s }}</option>
            </select>
            <select v-model="form.gender" :class="inputCls">
                <option value="">All genders</option>
                <option value="male">Male</option>
                <option value="female">Female</option>
            </select>
            <select v-model="form.status" :class="inputCls">
                <option value="">All statuses</option>
                <option value="admitted">Admitted</option>
                <option value="cancelled">Cancelled</option>
                <option value="left">Left</option>
            </select>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.total }} record{{ rows.total === 1 ? '' : 's' }}
                <span v-if="rows.last_page > 1">&bull; page {{ rows.current_page }} of {{ rows.last_page }}</span>
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-400 dark:border-night-border">
                        <th class="px-4 py-3 font-medium">Admission No.</th>
                        <th class="px-4 py-3 font-medium">Name</th>
                        <th class="px-4 py-3 font-medium">Roll No.</th>
                        <th class="px-4 py-3 font-medium">Class / Section</th>
                        <th class="px-4 py-3 font-medium">Gender</th>
                        <th class="px-4 py-3 font-medium">Admission Date</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-4 py-2.5 font-medium">{{ r.admission_no }}</td>
                        <td class="px-4 py-2.5 font-medium">{{ r.name }}</td>
                        <td class="px-4 py-2.5">{{ r.roll_no }}</td>
                        <td class="px-4 py-2.5">{{ r.class }}-{{ r.section }}</td>
                        <td class="px-4 py-2.5 capitalize">{{ r.gender }}</td>
                        <td class="px-4 py-2.5">{{ r.admission_date }}</td>
                        <td class="px-4 py-2.5"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(r.status)">{{ r.status }}</span></td>
                        <td class="px-4 py-2.5">
                            <span class="flex items-center justify-end gap-1">
                                <Link :href="`/students/admission/students/${r.id}`" class="rounded p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-rose-accent dark:text-slate-400 dark:hover:bg-night-page" title="View Profile"><Eye class="h-4 w-4" /></Link>
                                <Link v-if="can.manage" :href="`/students/admission/students/${r.id}/edit`" class="rounded p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-rose-accent dark:text-slate-400 dark:hover:bg-night-page" title="Edit"><Pencil class="h-4 w-4" /></Link>
                                <button v-if="can.manage && r.status === 'admitted'" @click="cancelRow(r.id)" class="rounded p-1.5 text-slate-500 transition hover:bg-red-50 hover:text-red-600 dark:text-slate-400 dark:hover:bg-red-950/30" title="Cancel Admission"><X class="h-4 w-4" /></button>
                                <button v-if="can.manage" @click="destroyRow(r.id)" class="rounded p-1.5 text-slate-500 transition hover:bg-red-50 hover:text-red-600 dark:text-slate-400 dark:hover:bg-red-950/30" title="Delete"><Trash2 class="h-4 w-4" /></button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="8" class="px-4 py-8 text-center text-slate-400">No admitted students match these filters.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="rows.links && rows.links.length > 3" class="mt-4 flex flex-wrap items-center justify-center gap-1">
            <Link v-for="link in rows.links" :key="link.label" :href="link.url ?? '#'" :class="['rounded-lg px-3 py-1.5 text-sm transition', link.active ? 'bg-rose-accent font-semibold text-white dark:bg-cyan-accent dark:text-night' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-300 dark:ring-night-border', !link.url ? 'pointer-events-none opacity-40' : '']" preserve-scroll><span v-html="link.label" /></Link>
        </div>
    </AppLayout>
</template>
