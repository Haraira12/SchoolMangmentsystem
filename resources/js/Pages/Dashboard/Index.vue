<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import DonutChart from '../../Components/DonutChart.vue'
import BarChart from '../../Components/BarChart.vue'
import { Link, router } from '@inertiajs/vue3'
import {
    Briefcase, CalendarCheck, ChevronRight, CircleAlert, Eye, Lock,
    User, Users, Wallet,
} from 'lucide-vue-next'

const props = defineProps({
    summary: { type: Object, required: true },
    graphs: { type: Object, required: true },
    tables: { type: Object, required: true },
    can: { type: Object, required: true },
})

const fmtRs = (v) => v === null || v === undefined ? '—' : 'Rs ' + Number(v).toLocaleString('en-PK')
const fmtNum = (v) => v === null || v === undefined ? '—' : Number(v).toLocaleString('en-PK')
const fmtCompact = (v) => v === null ? '—' : (v >= 1000 ? 'Rs ' + Math.round(v / 1000) + 'k' : 'Rs ' + v)

const s = props.summary
const g = props.graphs
const t = props.tables

const genderSegments = [
    { label: 'Male', value: s.students.male, color: '#BE123C' },
    { label: 'Female', value: s.students.female, color: '#FB7185' },
]
const feeSegments = [
    { label: 'Collected', value: s.fees.collected, color: '#16A34A' },
    { label: 'Pending', value: s.fees.pending, color: '#F59E0B' },
]

function go(url) {
    router.visit(url)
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
</script>

<template>
    <AppLayout>
        <div class="mb-5 flex flex-wrap items-end justify-between gap-2">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Dashboard</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                    {{ summary.month_label }} &bull; All numbers are live from the database — click any number for its full detail.
                </p>
            </div>
            <span class="rounded-full bg-white px-3 py-1 text-xs font-medium text-slate-500 ring-1 ring-slate-200 dark:bg-night-card dark:text-slate-400 dark:ring-night-border">
                {{ s.attendance.date }}
            </span>
        </div>

        <!-- ============ CARDS ============ -->
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <!-- Total students -->
            <Link href="/dashboard/students" class="group flex items-center gap-3.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-night-border dark:bg-night-card">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-rose-50 text-rose-accent dark:bg-rose-accent/15 dark:text-rose-400"><Users class="h-5 w-5" /></span>
                    <ChevronRight class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-rose-accent" />
                <div class="min-w-0">
                <p class="text-xl font-bold leading-tight">{{ fmtNum(s.students.total) }}</p>
                <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">Total Admitted Students</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    <Link href="/dashboard/students?gender=male" class="underline decoration-dotted underline-offset-2 hover:text-rose-accent">Male {{ fmtNum(s.students.male) }}</Link>
                    &nbsp;&bull;&nbsp;
                    <Link href="/dashboard/students?gender=female" class="underline decoration-dotted underline-offset-2 hover:text-rose-accent">Female {{ fmtNum(s.students.female) }}</Link>
                </p>
                </div>
            </Link>

            <!-- Male -->
            <Link href="/dashboard/students?gender=male" class="group flex items-center gap-3.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-night-border dark:bg-night-card">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-rose-50 text-rose-accent dark:bg-rose-accent/15 dark:text-rose-400"><User class="h-5 w-5" /></span>
                    <ChevronRight class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-rose-accent" />
                <div class="min-w-0">
                <p class="text-xl font-bold leading-tight">{{ fmtNum(s.students.male) }}</p>
                <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">Male Students</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ s.students.total ? Math.round(s.students.male / s.students.total * 100) : 0 }}% of admitted students</p>
                </div>
            </Link>

            <!-- Female -->
            <Link href="/dashboard/students?gender=female" class="group flex items-center gap-3.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-night-border dark:bg-night-card">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-rose-50 text-rose-400 dark:bg-rose-accent/15 dark:text-rose-300"><User class="h-5 w-5" /></span>
                    <ChevronRight class="h-4 w-4 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-rose-accent" />
                <div class="min-w-0">
                <p class="text-xl font-bold leading-tight">{{ fmtNum(s.students.female) }}</p>
                <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">Female Students</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ s.students.total ? Math.round(s.students.female / s.students.total * 100) : 0 }}% of admitted students</p>
                </div>
            </Link>


            <!-- Male / Female graph (upar wali row mein) -->
            <div class="flex flex-col justify-center rounded-xl border border-slate-200 bg-white px-3 py-2 shadow-sm dark:border-night-border dark:bg-night-card">
                <p class="mb-1 text-sm font-semibold">Male / Female Students</p>
                <DonutChart :size="92" :segments="genderSegments" center-label="Students" @select="(label) => go('/dashboard/students?gender=' + label.toLowerCase())" />
            </div>

            <!-- Fee collected -->
            <Link v-if="can.view_fees" href="/dashboard/fees?status=paid" class="group flex items-center gap-3.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-night-border dark:bg-night-card">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400"><Wallet class="h-5 w-5" /></span>
                    <ChevronRight class="order-last ml-auto h-4 w-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-emerald-600" />
                <div class="min-w-0">
                <p class="text-xl font-bold leading-tight">{{ fmtRs(s.fees.collected) }}</p>
                <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">Fee Collected — {{ summary.month_label }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ fmtNum(s.fees.paid_students) }} students paid &bull; {{ fmtNum(s.fees.partial_count) }} partial</p>
                </div>
            </Link>
            <div v-else class="flex items-center gap-3.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm dark:border-night-border dark:bg-night-card">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-night-page"><Lock class="h-5 w-5" /></span>
                <div class="min-w-0">
                <p class="text-xl font-bold leading-tight text-slate-300 dark:text-slate-600">—</p>
                <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">Fee Collected</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Finance totals are hidden for your role.</p>
                </div>
            </div>

            <!-- Fee pending -->
            <Link v-if="can.view_fees" href="/dashboard/fees?status=remaining" class="group flex items-center gap-3.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-night-border dark:bg-night-card">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-400"><CircleAlert class="h-5 w-5" /></span>
                    <ChevronRight class="order-last ml-auto h-4 w-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-amber-600" />
                <div class="min-w-0">
                <p class="text-xl font-bold leading-tight">{{ fmtRs(s.fees.pending) }}</p>
                <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">Fee Pending — {{ summary.month_label }}</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ fmtNum(s.fees.remaining_students) }} students remaining &bull; of {{ fmtRs(s.fees.total_due) }} due</p>
                </div>
            </Link>
            <div v-else class="flex items-center gap-3.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm dark:border-night-border dark:bg-night-card">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-night-page"><Lock class="h-5 w-5" /></span>
                <div class="min-w-0">
                <p class="text-xl font-bold leading-tight text-slate-300 dark:text-slate-600">—</p>
                <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">Fee Pending</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Finance totals are hidden for your role.</p>
                </div>
            </div>

            <!-- Total staff -->
            <Link href="/dashboard/staff" class="group flex items-center gap-3.5 rounded-xl border border-slate-200 bg-white px-3 py-2.5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-night-border dark:bg-night-card">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-sky-50 text-sky-600 dark:bg-sky-950/50 dark:text-sky-400"><Briefcase class="h-5 w-5" /></span>
                    <ChevronRight class="order-last ml-auto h-4 w-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-sky-600" />
                <div class="min-w-0">
                <p class="text-xl font-bold leading-tight">{{ fmtNum(s.staff.total) }}</p>
                <p class="text-sm font-medium leading-tight text-slate-600 dark:text-slate-300">Total Staff</p>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                    Teaching {{ fmtNum(s.staff.teaching) }} &bull; Admin {{ fmtNum(s.staff.admin) }} &bull; Support {{ fmtNum(s.staff.support) }}
                    <span class="text-slate-300 dark:text-slate-600">|</span>
                    M {{ fmtNum(s.staff.male) }} / F {{ fmtNum(s.staff.female) }}
                </p>
                </div>
            </Link>

            <!-- Fee graph (doosri row mein) -->
            <div class="flex flex-col justify-center rounded-xl border border-slate-200 bg-white px-3 py-2 shadow-sm dark:border-night-border dark:bg-night-card">
                <p class="mb-1 text-sm font-semibold">Fee Collected vs Pending</p>
                <DonutChart v-if="can.view_fees" :size="92" :segments="feeSegments" center-label="Total Due" @select="(label) => go(label === 'Collected' ? '/dashboard/fees?status=paid' : '/dashboard/fees?status=remaining')" />
                <p v-else class="flex items-center gap-2 py-6 text-sm text-slate-500 dark:text-slate-400"><Lock class="h-4 w-4" /> Finance graphs are hidden for your role.</p>
            </div>
        </div>

        <!-- Today's attendance strip -->
        <Link href="/dashboard/attendance" class="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm transition hover:shadow-md dark:border-night-border dark:bg-night-card">
            <span class="flex items-center gap-2 text-sm font-semibold"><CalendarCheck class="h-5 w-5 text-rose-accent" /> Today's Staff Attendance</span>
            <span class="text-sm"><span class="font-bold text-emerald-600">{{ fmtNum(s.attendance.present) }}</span> <span class="text-slate-500 dark:text-slate-400">Present</span></span>
            <span class="text-sm"><span class="font-bold text-red-600">{{ fmtNum(s.attendance.absent) }}</span> <span class="text-slate-500 dark:text-slate-400">Absent</span></span>
            <span class="text-sm"><span class="font-bold text-sky-600">{{ fmtNum(s.attendance.leave) }}</span> <span class="text-slate-500 dark:text-slate-400">Leave</span></span>
            <span v-if="s.attendance.late" class="text-sm"><span class="font-bold text-amber-600">{{ fmtNum(s.attendance.late) }}</span> <span class="text-slate-500 dark:text-slate-400">Late</span></span>
            <span v-if="s.attendance.not_marked" class="text-sm"><span class="font-bold text-slate-500">{{ fmtNum(s.attendance.not_marked) }}</span> <span class="text-slate-500 dark:text-slate-400">Not marked</span></span>
            <ChevronRight class="order-last ml-auto h-4 w-4 text-slate-300" />
        </Link>

        <!-- ============ GRAPHS ============ -->
        <div class="mt-4 grid grid-cols-1 gap-3 xl:grid-cols-2">

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Monthly Collection Trend</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Actual payments received per month — click a bar for that month's vouchers.</p>
                <template v-if="can.view_fees">
                    <BarChart class="mt-4" :bars="g.trend.map((t) => ({ label: t.label, value: t.collected }))" color="#BE123C" :format="fmtCompact" @select="(label) => go('/dashboard/fees?month=' + g.trend.find((t) => t.label === label)?.month)" />
                </template>
                <p v-else class="mt-8 flex items-center gap-2 py-10 text-sm text-slate-500 dark:text-slate-400"><Lock class="h-4 w-4" /> Finance graphs are hidden for your role.</p>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Class-wise Students</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Admitted students per class — click a bar for that class.</p>
                <BarChart class="mt-4" :bars="g.classes.map((c) => ({ label: 'Class ' + c.class, value: c.total }))" color="#0EA5E9" @select="(label) => go('/dashboard/students?class=' + label.replace('Class ', ''))" />
            </div>
        </div>

        <!-- ============ TABLES ============ -->
        <div class="mt-4 grid grid-cols-1 gap-3 xl:grid-cols-2">
            <!-- Class-wise fee -->
            <div class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
                <div class="flex items-center justify-between px-5 pt-5">
                    <div>
                        <h2 class="text-base font-semibold">Class-wise Fee — {{ summary.month_label }}</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Click a row for that class's vouchers.</p>
                    </div>
                    <Link v-if="can.view_fees" href="/dashboard/fees" class="flex items-center gap-1 text-xs font-medium text-rose-accent hover:underline">View all <Eye class="h-3.5 w-3.5" /></Link>
                </div>
                <div class="overflow-x-auto px-2 pb-3 pt-3">
                    <table v-if="can.view_fees && t.class_fee.length" class="w-full text-sm">
                        <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                            <tr class="text-left text-xs uppercase tracking-wide text-rose-800 dark:text-rose-300">
                                <th class="px-3 py-2 font-semibold">Class</th>
                                <th class="px-3 py-2 text-right font-semibold">Total</th>
                                <th class="px-3 py-2 text-right font-semibold">Paid</th>
                                <th class="px-3 py-2 text-right font-semibold">Pending</th>
                                <th class="px-3 py-2 text-right font-semibold">Collected</th>
                                <th class="px-3 py-2 text-right font-semibold">Pending Amt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in t.class_fee"
                                :key="row.class + '-' + row.section"
                                @click="go('/dashboard/fees?class=' + row.class + '&section=' + row.section)"
                                class="cursor-pointer border-t border-slate-100 transition hover:bg-rose-50/60 dark:border-night-border dark:hover:bg-night-page"
                            >
                                <td class="px-3 py-2 font-medium">{{ row.class }}-{{ row.section }}</td>
                                <td class="px-3 py-2 text-right">{{ row.total }}</td>
                                <td class="px-3 py-2 text-right text-emerald-600">{{ row.paid }}</td>
                                <td class="px-3 py-2 text-right text-amber-600">{{ row.pending }}</td>
                                <td class="px-3 py-2 text-right">{{ fmtRs(row.collected) }}</td>
                                <td class="px-3 py-2 text-right">{{ fmtRs(row.pending_amount) }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="px-3 py-6 text-center text-sm text-slate-400">{{ can.view_fees ? 'No vouchers for this month yet.' : 'Finance data is hidden for your role.' }}</p>
                </div>
            </div>

            <!-- Today's attendance -->
            <div class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
                <div class="flex items-center justify-between px-5 pt-5">
                    <div>
                        <h2 class="text-base font-semibold">Today's Staff Attendance</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ s.attendance.present }} present &bull; {{ s.attendance.absent }} absent &bull; {{ s.attendance.leave }} leave</p>
                    </div>
                    <Link href="/dashboard/attendance" class="flex items-center gap-1 text-xs font-medium text-rose-accent hover:underline">View all <Eye class="h-3.5 w-3.5" /></Link>
                </div>
                <div class="overflow-x-auto px-2 pb-3 pt-3">
                    <table v-if="t.attendance.length" class="w-full text-sm">
                        <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                            <tr class="text-left text-xs uppercase tracking-wide text-rose-800 dark:text-rose-300">
                                <th class="px-3 py-2 font-semibold">Staff</th>
                                <th class="px-3 py-2 font-semibold">Designation</th>
                                <th class="px-3 py-2 font-semibold">Dept</th>
                                <th class="px-3 py-2 text-right font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in t.attendance.slice(0, 8)"
                                :key="row.id"
                                @click="go('/dashboard/attendance?status=' + row.status)"
                                class="cursor-pointer border-t border-slate-100 transition hover:bg-rose-50/60 dark:border-night-border dark:hover:bg-night-page"
                            >
                                <td class="px-3 py-2">
                                    <span class="block font-medium">{{ row.name }}</span>
                                    <span class="text-xs text-slate-400">{{ row.staff_code }}</span>
                                </td>
                                <td class="px-3 py-2 text-slate-600 dark:text-slate-300">{{ row.designation }}</td>
                                <td class="px-3 py-2 capitalize text-slate-600 dark:text-slate-300">{{ row.department }}</td>
                                <td class="px-3 py-2 text-right">
                                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium ring-1" :class="statusBadge(row.status)">{{ row.status.replace('_', ' ') }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <p v-else class="px-3 py-6 text-center text-sm text-slate-400">No staff records yet.</p>
                </div>
            </div>

            <!-- Follow-ups due -->
            <div class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
                <div class="px-5 pt-5">
                    <h2 class="text-base font-semibold">Follow-ups Due</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Pending follow-ups due today or overdue.</p>
                </div>
                <div class="px-2 pb-3 pt-3">
                    <ul v-if="t.follow_ups.length" class="divide-y divide-slate-100 dark:divide-night-border">
                        <li v-for="f in t.follow_ups" :key="f.id">
                            <Link :href="f.url ?? ('/dashboard/students?search=' + encodeURIComponent(f.contact_name))" class="flex items-center gap-3 px-3 py-2.5 transition hover:bg-rose-50/60 dark:hover:bg-night-page">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-medium">{{ f.contact_name }} <span v-if="f.type" class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-500 dark:bg-night-page dark:text-slate-400">{{ f.type }}</span></span>
                                    <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ f.title }} &bull; {{ f.contact_phone ?? '' }}</span>
                                </span>
                                <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium ring-1" :class="f.is_overdue ? 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900' : 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900'">
                                    {{ f.is_overdue ? 'Overdue' : 'Due' }} &bull; {{ f.due_date }}
                                </span>
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="px-3 py-6 text-center text-sm text-slate-400">No follow-ups due.</p>
                </div>
            </div>

            <!-- Recent activity -->
            <div class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
                <div class="px-5 pt-5">
                    <h2 class="text-base font-semibold">Recent Activity</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Latest actions in this branch (audit log).</p>
                </div>
                <div class="px-2 pb-3 pt-3">
                    <ul v-if="t.activity.length" class="divide-y divide-slate-100 dark:divide-night-border">
                        <li v-for="a in t.activity" :key="a.id" class="flex items-start gap-3 px-3 py-2.5">
                            <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-accent"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm">{{ a.description }}</span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ a.user ?? 'System' }} &bull; {{ a.time }}</span>
                            </span>
                        </li>
                    </ul>
                    <p v-else class="px-3 py-6 text-center text-sm text-slate-400">No activity yet.</p>
                </div>
            </div>
        </div>

        <p class="mt-4 text-center text-xs text-slate-400 dark:text-slate-500">
            Preview data — real numbers come from the live database. Every card, graph and table number opens its full list on click.
        </p>
    </AppLayout>
</template>
