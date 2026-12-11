<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { Link, router } from '@inertiajs/vue3'
import { reactive, watch } from 'vue'
import { ArrowLeft, Search } from 'lucide-vue-next'

const props = defineProps({
    type: { type: String, required: true }, // students | fees | staff | attendance
    title: { type: String, required: true },
    summary: { type: Array, required: true }, // [{label, value, url}]
    rows: { type: Object, required: true }, // paginator
    filters: { type: Object, default: () => ({}) },
    month_label: { type: String, default: '' },
})

const form = reactive({
    gender: props.filters.gender ?? '',
    class: props.filters.class ?? '',
    section: props.filters.section ?? '',
    status: props.filters.status ?? '',
    month: props.filters.month ?? '',
    department: props.filters.department ?? '',
    date: props.filters.date ?? '',
    search: props.filters.search ?? '',
})
const options = props.filters.options ?? { classes: [], sections: [], departments: [], months: [] }

let timer = null
function applyFilters() {
    const params = {}
    for (const [k, v] of Object.entries(form)) {
        if (v !== '' && v !== null && v !== undefined) params[k] = v
    }
    router.get(window.location.pathname, params, { preserveState: true, replace: true, preserveScroll: true })
}
function onSearchInput() {
    clearTimeout(timer)
    timer = setTimeout(applyFilters, 400)
}
watch(() => [form.gender, form.class, form.section, form.status, form.month, form.department, form.date], applyFilters)

const fmtRs = (v) => v === null || v === undefined ? '—' : 'Rs ' + Number(v).toLocaleString('en-PK')
const fmtMonth = (m) => {
    const [y, mo] = String(m).split('-')
    return new Date(Number(y), Number(mo) - 1, 1).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' })
}

function statusBadge(status) {
    return {
        present: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
        late: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
        absent: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
        leave: 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900',
        not_marked: 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border',
        paid: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
        partial: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
        unpaid: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    }[status] ?? 'bg-slate-100 text-slate-500 ring-slate-200'
}

const inputCls = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20'
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>

        <h1 class="mt-3 text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ title }}</h1>
        <p v-if="month_label" class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">{{ month_label }}</p>

        <!-- Summary on top -->
        <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
            <Link
                v-for="item in summary"
                :key="item.label"
                :href="item.url"
                class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-night-border dark:bg-night-card"
            >
                <p class="text-xl font-bold leading-tight sm:text-xl">{{ item.value }}</p>
                <p class="mt-0.5 text-xs font-medium text-slate-500 sm:text-sm dark:text-slate-400">{{ item.label }}</p>
            </Link>
        </div>

        <!-- Filters -->
        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="form.search" @input="onSearchInput" type="search" placeholder="Search…" :class="inputCls" class="w-full pl-9" />
            </div>
            <select v-if="type === 'students' || type === 'staff'" v-model="form.gender" :class="inputCls">
                <option value="">All genders</option>
                <option value="male">Male</option>
                <option value="female">Female</option>
            </select>
            <select v-if="type === 'students' || type === 'fees'" v-model="form.class" :class="inputCls">
                <option value="">All classes</option>
                <option v-for="c in options.classes" :key="c" :value="c">Class {{ c }}</option>
            </select>
            <select v-if="type === 'students' || type === 'fees'" v-model="form.section" :class="inputCls">
                <option value="">All sections</option>
                <option v-for="sec in options.sections" :key="sec" :value="sec">Section {{ sec }}</option>
            </select>
            <select v-if="type === 'fees'" v-model="form.status" :class="inputCls">
                <option value="">All statuses</option>
                <option value="paid">Paid</option>
                <option value="partial">Partial</option>
                <option value="unpaid">Unpaid</option>
                <option value="remaining">Remaining (unpaid + partial)</option>
            </select>
            <select v-if="type === 'fees'" v-model="form.month" :class="inputCls">
                <option v-for="m in options.months" :key="m" :value="m">{{ fmtMonth(m) }}</option>
            </select>
            <select v-if="type === 'staff' || type === 'attendance'" v-model="form.department" :class="inputCls">
                <option value="">All departments</option>
                <option v-for="d in options.departments" :key="d" :value="d" class="capitalize">{{ d }}</option>
            </select>
            <select v-if="type === 'attendance'" v-model="form.status" :class="inputCls">
                <option value="">All statuses</option>
                <option value="present">Present</option>
                <option value="absent">Absent</option>
                <option value="leave">Leave</option>
                <option value="late">Late</option>
                <option value="not_marked">Not marked</option>
            </select>
            <input v-if="type === 'attendance'" v-model="form.date" type="date" :class="inputCls" />
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.total }} record{{ rows.total === 1 ? '' : 's' }}
                <span v-if="rows.last_page > 1">&bull; page {{ rows.current_page }} of {{ rows.last_page }}</span>
            </span>
        </div>

        <!-- List -->
        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <!-- Students -->
            <table v-if="type === 'students'" class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Student</th>
                        <th class="px-3 py-2 font-semibold">Class</th>
                        <th class="px-3 py-2 font-semibold">Roll No.</th>
                        <th class="px-3 py-2 font-semibold">Guardian Phone</th>
                        <th class="px-3 py-2 text-right font-semibold">Fee ({{ month_label }})</th>
                        <th class="px-3 py-2 text-right font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2">
                            <span class="block font-medium">{{ r.name }}</span>
                            <span class="text-xs text-slate-400">{{ r.admission_no }} &bull; {{ r.gender }}</span>
                        </td>
                        <td class="px-3 py-2">{{ r.class }}-{{ r.section }}</td>
                        <td class="px-3 py-2">{{ r.roll_no }}</td>
                        <td class="px-3 py-2">{{ r.guardian_phone ?? '—' }}</td>
                        <td class="px-3 py-2 text-right">
                            <span v-if="r.fee_due !== null && r.fee_due !== undefined">{{ fmtRs(r.fee_paid) }} / {{ fmtRs(r.fee_due) }}</span>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                        <td class="px-3 py-2 text-right">
                            <span v-if="r.fee_status" class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(r.fee_status)">{{ r.fee_status }}</span>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="6" class="px-4 py-8 text-center text-slate-400">No students match these filters.</td></tr>
                </tbody>
            </table>

            <!-- Fees -->
            <table v-if="type === 'fees'" class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Student</th>
                        <th class="px-3 py-2 font-semibold">Voucher</th>
                        <th class="px-3 py-2 font-semibold">Class</th>
                        <th class="px-3 py-2 text-right font-semibold">Fee Amount</th>
                        <th class="px-3 py-2 text-right font-semibold">Paid</th>
                        <th class="px-3 py-2 text-right font-semibold">Remaining</th>
                        <th class="px-3 py-2 text-right font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2">
                            <span class="block font-medium">{{ r.student }}</span>
                            <span class="text-xs text-slate-400">{{ r.admission_no }} &bull; Roll {{ r.roll_no }}</span>
                        </td>
                        <td class="px-3 py-2">{{ r.voucher_no }}<span class="block text-xs text-slate-400">{{ r.month }} &bull; due {{ r.due_date }}</span></td>
                        <td class="px-3 py-2">{{ r.class }}-{{ r.section }}</td>
                        <td class="px-3 py-2 text-right">{{ fmtRs(r.fee_amount) }}</td>
                        <td class="px-3 py-2 text-right text-emerald-600">{{ fmtRs(r.paid) }}</td>
                        <td class="px-3 py-2 text-right text-amber-600">{{ fmtRs(r.remaining) }}</td>
                        <td class="px-3 py-2 text-right">
                            <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(r.status)">{{ r.status }}</span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="7" class="px-4 py-8 text-center text-slate-400">No vouchers match these filters.</td></tr>
                </tbody>
            </table>

            <!-- Staff -->
            <table v-if="type === 'staff'" class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Staff</th>
                        <th class="px-3 py-2 font-semibold">Designation</th>
                        <th class="px-3 py-2 font-semibold">Department</th>
                        <th class="px-3 py-2 font-semibold">Phone</th>
                        <th class="px-3 py-2 font-semibold">CNIC</th>
                        <th class="px-3 py-2 font-semibold">Joining</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2">
                            <span class="block font-medium">{{ r.name }}</span>
                            <span class="text-xs text-slate-400">{{ r.staff_code }} &bull; {{ r.gender }}</span>
                        </td>
                        <td class="px-3 py-2">{{ r.designation }}</td>
                        <td class="px-3 py-2 capitalize">{{ r.department }}</td>
                        <td class="px-3 py-2">{{ r.phone ?? '—' }}</td>
                        <td class="px-3 py-2">{{ r.cnic ?? '—' }}</td>
                        <td class="px-3 py-2">{{ r.joining_date ?? '—' }}</td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="6" class="px-4 py-8 text-center text-slate-400">No staff match these filters.</td></tr>
                </tbody>
            </table>

            <!-- Attendance -->
            <table v-if="type === 'attendance'" class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Staff</th>
                        <th class="px-3 py-2 font-semibold">Designation</th>
                        <th class="px-3 py-2 font-semibold">Department</th>
                        <th class="px-3 py-2 text-right font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2">
                            <span class="block font-medium">{{ r.name }}</span>
                            <span class="text-xs text-slate-400">{{ r.staff_code }}</span>
                        </td>
                        <td class="px-3 py-2">{{ r.designation }}</td>
                        <td class="px-3 py-2 capitalize">{{ r.department }}</td>
                        <td class="px-3 py-2 text-right">
                            <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(r.status)">{{ r.status.replace('_', ' ') }}</span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="4" class="px-4 py-8 text-center text-slate-400">No records match these filters.</td></tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div v-if="rows.links && rows.links.length > 3" class="mt-4 flex flex-wrap items-center justify-center gap-1">
            <Link
                v-for="link in rows.links"
                :key="link.label"
                :href="link.url ?? '#'"
                :class="[
                    'rounded-lg px-3 py-1.5 text-sm transition',
                    link.active ? 'bg-rose-accent font-semibold text-white dark:bg-cyan-accent dark:text-night' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-300 dark:ring-night-border',
                    !link.url ? 'pointer-events-none opacity-40' : '',
                ]"
                preserve-scroll
            ><span v-html="link.label" /></Link>
        </div>
    </AppLayout>
</template>
