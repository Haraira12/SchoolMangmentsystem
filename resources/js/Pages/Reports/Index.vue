<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { Link } from '@inertiajs/vue3'
import {
    ArrowRight, CalendarCheck, ChartColumn, ClipboardList, Landmark,
    MessageSquare, Receipt, TriangleAlert, Users,
} from 'lucide-vue-next'
import { cardCls } from './shared'
import { computed } from 'vue'

const props = defineProps({
    // Backend may send the report list [{key,title,description,url}];
    // fall back to the local catalogue when it does not.
    reports: { type: Array, default: null },
    can: { type: Object, default: () => ({}) },
})

const icons = {
    collection: Receipt, defaulters: TriangleAlert, 'class-fee-summary': ChartColumn,
    'staff-attendance': CalendarCheck, 'student-strength': Users,
    'inquiry-admission': ClipboardList, messages: MessageSquare, ledger: Landmark,
}
const catalogue = [
    {
        key: 'collection', label: 'Fee Collection Report', href: '/reports/collection',
        description: 'Every fee payment received — receipt, student, class, method and who collected it, by date or month.',
    },
    {
        key: 'defaulters', label: 'Fee Defaulters', href: '/reports/defaulters',
        description: 'Students with unpaid or partly-paid vouchers, remaining amount and days overdue, with guardian contact.',
    },
    {
        key: 'class-fee-summary', label: 'Class-wise Fee Summary', href: '/reports/class-fee-summary',
        description: 'Due, collected and pending fee for every class and section in a month, with collection percentage.',
    },
    {
        key: 'staff-attendance', label: 'Staff Attendance Report', href: '/reports/staff-attendance',
        description: 'Daily staff attendance register and monthly present / absent / leave / late summary by department.',
    },
    {
        key: 'student-strength', label: 'Student Strength', href: '/reports/student-strength',
        description: 'Admitted students in every class and section, split by male and female.',
    },
    {
        key: 'inquiry-admission', label: 'Inquiry & Admission Report', href: '/reports/inquiry-admission',
        description: 'Inquiries by status and source, registrations by status, and admissions by class for a date range.',
    },
    {
        key: 'messages', label: 'Message History Report', href: '/reports/messages',
        description: 'Voucher, payment and parent messages shared with guardians — when, to whom and by whom.',
    },
    {
        key: 'ledger', label: 'Student Fee Ledger', href: '/reports/ledger',
        description: 'Complete account of any student — every voucher, discount, late fee and payment with running balance. Print or download as PDF.',
    },
]

function toPath(url) {
    if (!url) return ''
    try { return new URL(url, window.location.origin).pathname } catch { return url }
}

const cards = computed(() => {
    const source = props.reports?.length
        ? props.reports.map((r) => {
            const fallback = catalogue.find((c) => c.key === r.key) ?? {}
            return {
                key: r.key ?? fallback.key,
                label: r.title ?? r.label ?? fallback.label ?? 'Report',
                description: r.description ?? fallback.description ?? '',
                href: toPath(r.url ?? r.href ?? fallback.href ?? '/reports'),
            }
        })
        : catalogue
    return source.map((c) => ({ ...c, icon: icons[c.key] ?? ChartColumn }))
})
const ledgerCard = computed(() => cards.value.find((c) => c.key === 'ledger') ?? null)
const reportCards = computed(() => cards.value.filter((c) => c.key !== 'ledger'))
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100">
                <ChartColumn class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Reports &amp; Ledger
            </h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
                Pick a report to view, print or export it as CSV / PDF — or open a student's complete fee ledger.
            </p>
        </div>

        <!-- Student Fee Ledger (featured) -->
        <Link
            v-if="ledgerCard"
            :href="ledgerCard.href"
            class="group mt-4 flex flex-wrap items-center gap-3 rounded-xl bg-burgundy p-4 text-white shadow-sm transition hover:bg-burgundy-deep dark:bg-night-card dark:ring-1 dark:ring-night-border dark:hover:bg-night-page"
        >
            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-rose-accent text-white shadow dark:bg-cyan-accent dark:text-night">
                <Landmark class="h-6 w-6" />
            </span>
            <span class="min-w-0 flex-1">
                <span class="block text-lg font-semibold">{{ ledgerCard.label }}</span>
                <span class="mt-0.5 block text-sm text-white/75 dark:text-slate-400">{{ ledgerCard.description }}</span>
            </span>
            <ArrowRight class="h-5 w-5 shrink-0 transition-transform group-hover:translate-x-1" />
        </Link>

        <!-- Report cards -->
        <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <Link
                v-for="r in reportCards"
                :key="r.href"
                :href="r.href"
                :class="cardCls"
                class="group flex flex-col p-4 transition hover:-translate-y-0.5 hover:border-rose-accent/40 hover:shadow-md dark:hover:border-cyan-accent/40"
            >
                <span class="flex items-start justify-between gap-3">
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-rose-100 text-rose-accent transition group-hover:bg-rose-accent group-hover:text-white dark:bg-night-page dark:text-cyan-accent dark:group-hover:bg-cyan-accent dark:group-hover:text-night">
                        <component :is="r.icon" class="h-5 w-5" />
                    </span>
                    <ArrowRight class="mt-1 h-4 w-4 shrink-0 text-slate-300 transition group-hover:translate-x-1 group-hover:text-rose-accent dark:text-slate-600 dark:group-hover:text-cyan-accent" />
                </span>
                <span class="mt-3 block font-semibold">{{ r.label }}</span>
                <span class="mt-1 block text-sm leading-relaxed text-slate-500 dark:text-slate-400">{{ r.description }}</span>
            </Link>
        </div>
    </AppLayout>
</template>
