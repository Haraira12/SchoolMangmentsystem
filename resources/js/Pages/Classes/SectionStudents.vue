<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from './Pagination.vue'
import { Link } from '@inertiajs/vue3'
import { ArrowLeft } from 'lucide-vue-next'
import { cardCls, progressBarCls, statusBadge } from './shared'

defineProps({
    class: { type: String, required: true },
    section: { type: String, required: true },
    capacity: { type: Number, default: 0 },
    filled: { type: Number, default: 0 },
    remaining: { type: Number, default: 0 },
    percent: { type: Number, default: 0 },
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
})
</script>

<template>
    <AppLayout>
        <Link href="/classes/strength" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-rose-accent dark:text-slate-400">
            <ArrowLeft class="h-4 w-4" /> Back to Section Strength
        </Link>
        <div class="mt-3">
            <h1 class="text-2xl font-semibold">Class {{ $props.class }}-{{ section }} Students</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Roll-number-wise list of this section.</p>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold">{{ capacity }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Capacity</p>
            </div>
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold text-emerald-600">{{ filled }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Filled</p>
            </div>
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold text-amber-600">{{ remaining }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Remaining Seats</p>
            </div>
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold">{{ percent }}%</p>
                <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-night-page">
                    <div class="h-full rounded-full transition-all" :class="progressBarCls(percent)" :style="{ width: Math.min(100, percent) + '%' }"></div>
                </div>
                <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Strength</p>
            </div>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-400 dark:border-night-border">
                        <th class="whitespace-nowrap px-4 py-3 font-medium">Roll No.</th>
                        <th class="whitespace-nowrap px-4 py-3 font-medium">Admission No.</th>
                        <th class="px-4 py-3 font-medium">Student</th>
                        <th class="px-4 py-3 font-medium">Gender</th>
                        <th class="px-4 py-3 font-medium">Guardian</th>
                        <th class="whitespace-nowrap px-4 py-3 font-medium">Guardian Phone</th>
                        <th class="min-w-28 whitespace-nowrap px-4 py-3 font-medium">Admission Date</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td class="px-4 py-2.5 font-medium">{{ r.roll_no ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5">{{ r.admission_no ?? '—' }}</td>
                        <td class="px-4 py-2.5 font-medium">{{ r.name }}</td>
                        <td class="px-4 py-2.5 capitalize">{{ r.gender ?? '—' }}</td>
                        <td class="px-4 py-2.5">{{ r.guardian_name ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5">{{ r.guardian_phone ?? '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-2.5">{{ r.admission_date ?? '—' }}</td>
                        <td class="px-4 py-2.5"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(r.status)">{{ (r.status ?? '').replace('_', ' ') }}</span></td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="8" class="px-4 py-8 text-center text-slate-400">No students in this section yet.</td></tr>
                </tbody>
            </table>
        </div>

        <Pagination :links="rows.links" />
    </AppLayout>
</template>
