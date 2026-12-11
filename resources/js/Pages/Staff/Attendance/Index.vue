<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ArrowLeft, Save } from 'lucide-vue-next'
import { inputCls, btnPrimary, initials, toOptions } from '../shared'

const props = defineProps({
    date: { type: String, default: null },
    staff: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({ present: 0, absent: 0, leave: 0, late: 0, not_marked: 0, total: 0 }) },
    departments: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
})

const deptOptions = computed(() => toOptions(props.departments))
const today = new Date().toISOString().slice(0, 10)
const dateFilter = ref(props.date ?? props.filters.date ?? today)
const deptFilter = ref(props.filters.department ?? '')
const statusFilter = ref(props.filters.status ?? '')

const statuses = [
    { value: 'present', label: 'Present' },
    { value: 'absent', label: 'Absent' },
    { value: 'leave', label: 'Leave' },
    { value: 'late', label: 'Late' },
]

const marks = ref({})
for (const s of props.staff) marks.value[s.id] = s.status ?? null

const filtered = computed(() => props.staff.filter((s) => {
    if (deptFilter.value && String(s.department) !== String(deptFilter.value)) return false
    if (statusFilter.value === 'not_marked') return !marks.value[s.id]
    if (statusFilter.value) return marks.value[s.id] === statusFilter.value
    return true
}))

const liveSummary = computed(() => {
    const out = { present: 0, absent: 0, leave: 0, late: 0, not_marked: 0, total: props.staff.length }
    for (const s of props.staff) {
        const v = marks.value[s.id]
        if (v && out[v] !== undefined) out[v]++
        else out.not_marked++
    }
    return out
})
const summary = computed(() => props.summary?.total ? props.summary : liveSummary.value)

function applyFilters() {
    const params = { date: dateFilter.value }
    if (deptFilter.value) params.department = deptFilter.value
    if (statusFilter.value) params.status = statusFilter.value
    router.get('/staff/attendance', params, { preserveState: true, replace: true, preserveScroll: true })
}

const form = useForm({ date: dateFilter.value, statuses: [] })
function save() {
    // Backend expects statuses: [{staff_member_id, status, remarks?}] —
    // only marked staff are sent; unmarked stay Not Marked.
    form.date = dateFilter.value
    form.statuses = Object.entries(marks.value)
        .filter(([, v]) => v)
        .map(([id, v]) => ({ staff_member_id: Number(id), status: v }))
    form.post('/staff/attendance', { preserveScroll: true })
}

function statusBtnCls(v, current) {
    const base = 'rounded-lg px-3 py-1.5 text-xs font-medium ring-1 transition'
    if (current !== v) return base + ' bg-white text-slate-500 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-400 dark:ring-night-border'
    const active = {
        present: ' bg-emerald-600 text-white ring-emerald-600',
        absent: ' bg-red-600 text-white ring-red-600',
        leave: ' bg-amber-600 text-white ring-amber-600',
        late: ' bg-violet-600 text-white ring-violet-600',
    }
    return base + (active[v] ?? '')
}
</script>

<template>
    <AppLayout>
        <Link href="/staff" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Staff List
        </Link>
        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Staff Attendance</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Mark daily attendance for every active staff member.</p>
            </div>
            <div class="flex gap-2">
                <Link href="/staff/attendance/monthly" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-600 transition hover:bg-slate-50 dark:border-night-border dark:bg-night-card dark:text-slate-300 dark:hover:bg-night-page">Monthly View</Link>
                <button type="button" @click="save" :disabled="form.processing" :class="btnPrimary"><Save class="h-4 w-4" /> Save Attendance</button>
            </div>
        </div>

        <!-- Summary strip -->
        <div class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-6">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-emerald-600">{{ summary.present ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Present</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-red-600">{{ summary.absent ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Absent</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-amber-600">{{ summary.leave ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Leave</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-violet-600">{{ summary.late ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Late</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-slate-500">{{ summary.not_marked ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Not Marked</p></div>
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold">{{ summary.total ?? props.staff.length }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Total Staff</p></div>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <input v-model="dateFilter" @change="applyFilters" type="date" :class="inputCls" />
            <select v-model="deptFilter" @change="applyFilters" :class="inputCls">
                <option value="">All departments</option>
                <option v-for="d in deptOptions" :key="d.value" :value="d.value">{{ d.label }}</option>
            </select>
            <select v-model="statusFilter" @change="applyFilters" :class="inputCls">
                <option value="">All statuses</option>
                <option value="present">Present</option>
                <option value="absent">Absent</option>
                <option value="leave">Leave</option>
                <option value="late">Late</option>
                <option value="not_marked">Not Marked</option>
            </select>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">{{ filtered.length }} of {{ props.staff.length }} staff shown</span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Staff</th>
                        <th class="px-3 py-2 font-semibold">Designation</th>
                        <th class="px-3 py-2 font-semibold">Department</th>
                        <th class="px-3 py-2 font-semibold">Attendance</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in filtered" :key="s.id" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2">
                            <span class="flex items-center gap-3">
                                <img v-if="s.photo_url" :src="s.photo_url" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover ring-1 ring-slate-200 dark:ring-night-border" />
                                <span v-else class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-rose-accent text-xs font-bold uppercase text-white dark:bg-cyan-accent dark:text-night">{{ initials(s.name) }}</span>
                                <Link :href="`/staff/${s.id}`" class="font-medium transition hover:text-rose-accent">{{ s.name }}</Link>
                            </span>
                        </td>
                        <td class="px-3 py-2">{{ s.designation ?? '—' }}</td>
                        <td class="px-3 py-2 capitalize">{{ s.department ?? '—' }}</td>
                        <td class="px-3 py-2">
                            <span class="flex flex-wrap items-center gap-1.5">
                                <button v-for="st in statuses" :key="st.value" type="button" @click="marks[s.id] = st.value" :class="statusBtnCls(st.value, marks[s.id])">{{ st.label }}</button>
                                <span v-if="!marks[s.id]" class="ml-1 rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-500 ring-1 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border">Not Marked</span>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!filtered.length"><td colspan="4" class="px-4 py-8 text-center text-slate-400">No active staff for this branch / filter.</td></tr>
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex gap-2 pb-4">
            <button type="button" @click="save" :disabled="form.processing" :class="btnPrimary"><Save class="h-4 w-4" /> Save Attendance</button>
        </div>
    </AppLayout>
</template>
