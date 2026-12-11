<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ArrowLeft, Eye } from 'lucide-vue-next'
import { inputCls, attendanceBadge, toOptions } from '../shared'

const props = defineProps({
    month: { type: String, default: null },
    departments: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
    selected: { type: Object, default: null },
    filters: { type: Object, default: () => ({}) },
})

const monthFilter = ref(props.month ?? props.filters.month ?? new Date().toISOString().slice(0, 7))
const deptFilter = ref(props.filters.department ?? '')
const deptOptions = computed(() => toOptions(props.departments))

function applyFilters(staffId = null) {
    const params = { month: monthFilter.value }
    if (deptFilter.value) params.department = deptFilter.value
    if (staffId) params.staff_id = staffId
    router.get('/staff/attendance/monthly', params, { preserveState: true, replace: true, preserveScroll: true })
}
function openDetail(row) { applyFilters(row.staff_id) }
function closeDetail() { applyFilters(null) }

const totals = computed(() => ({
    present: props.rows.reduce((n, r) => n + (r.present ?? 0), 0),
    absent: props.rows.reduce((n, r) => n + (r.absent ?? 0), 0),
    leave: props.rows.reduce((n, r) => n + (r.leave ?? 0), 0),
    late: props.rows.reduce((n, r) => n + (r.late ?? 0), 0),
    total_days: props.rows.reduce((n, r) => n + (r.total_days ?? 0), 0),
}))
</script>

<template>
    <AppLayout>
        <Link href="/staff/attendance" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Daily Attendance
        </Link>
        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Monthly Attendance</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Month-wise summary per staff member — click a row for the date-wise detail.</p>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <input v-model="monthFilter" @change="applyFilters()" type="month" :class="inputCls" />
            <select v-model="deptFilter" @change="applyFilters()" :class="inputCls">
                <option value="">All departments</option>
                <option v-for="d in deptOptions" :key="d.value" :value="d.value">{{ d.label }}</option>
            </select>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.length }} staff &bull; {{ totals.present }} present / {{ totals.absent }} absent / {{ totals.leave }} leave / {{ totals.late }} late
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Staff</th>
                        <th class="px-3 py-2 font-semibold">Designation</th>
                        <th class="px-3 py-2 text-center font-semibold">Present</th>
                        <th class="px-3 py-2 text-center font-semibold">Absent</th>
                        <th class="px-3 py-2 text-center font-semibold">Leave</th>
                        <th class="px-3 py-2 text-center font-semibold">Late</th>
                        <th class="px-3 py-2 text-center font-semibold">Total Days</th>
                        <th class="px-3 py-2 text-right font-semibold">Detail</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows" :key="r.staff_id" class="cursor-pointer border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page" :class="selected?.staff?.id === r.staff_id ? 'bg-rose-50/60 dark:bg-night-page' : ''" @click="openDetail(r)">
                        <td class="px-3 py-2 font-medium">{{ r.name }}</td>
                        <td class="px-3 py-2">{{ r.designation ?? '—' }}</td>
                        <td class="px-3 py-2 text-center font-medium text-emerald-600">{{ r.present ?? 0 }}</td>
                        <td class="px-3 py-2 text-center font-medium text-red-600">{{ r.absent ?? 0 }}</td>
                        <td class="px-3 py-2 text-center font-medium text-amber-600">{{ r.leave ?? 0 }}</td>
                        <td class="px-3 py-2 text-center font-medium text-violet-600">{{ r.late ?? 0 }}</td>
                        <td class="px-3 py-2 text-center font-medium">{{ r.total_days ?? 0 }}</td>
                        <td class="px-3 py-2 text-right"><span class="inline-flex rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="Date-wise detail"><Eye class="h-4 w-4" /></span></td>
                    </tr>
                    <tr v-if="!rows.length"><td colspan="8" class="px-4 py-8 text-center text-slate-400">No attendance records for this month.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="selected" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-base font-semibold">Date-wise Detail — {{ selected.staff?.name }}</h2>
                <button type="button" @click="closeDetail" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-600 transition hover:bg-slate-50 dark:border-night-border dark:text-slate-300">Close</button>
            </div>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                        <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                            <th class="px-3 py-2 font-semibold">Date</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in (selected.days ?? [])" :key="d.date" class="border-t border-slate-100 dark:border-night-border">
                            <td class="whitespace-nowrap px-3 py-2">{{ d.date_label ?? d.date }}</td>
                            <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="attendanceBadge(d.status)">{{ d.status ?? 'Not Marked' }}</span></td>
                        </tr>
                        <tr v-if="!(selected.days ?? []).length"><td colspan="2" class="px-4 py-8 text-center text-slate-400">No marked days for this staff member in {{ monthFilter }}.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </AppLayout>
</template>
