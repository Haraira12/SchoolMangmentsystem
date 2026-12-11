<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from './Pagination.vue'
import { Link, router } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { ArrowLeft, Eye } from 'lucide-vue-next'
import { cardCls, iconBtnCls, inputCls, progressBarCls } from './shared'

const props = defineProps({
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({ classes: [] }) },
    summary: { type: Object, default: () => ({ sections: 0, capacity: 0, filled: 0, remaining: 0 }) },
    can: { type: Object, default: () => ({}) },
})

const classOptions = computed(() => props.options?.classes ?? [])
const classFilter = ref(props.filters.class ?? '')
watch(classFilter, (v) => {
    router.get('/classes/strength', v ? { class: v } : {}, { preserveState: true, replace: true, preserveScroll: true })
})

function openSection(row) {
    router.get(`/classes/strength/${encodeURIComponent(row.class)}/${encodeURIComponent(row.section)}`)
}
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>
        <div class="mt-3">
            <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Section Strength</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Capacity, filled and remaining seats of every section — click a section for its student list.</p>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold">{{ summary.sections }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Sections</p>
            </div>
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold">{{ summary.capacity }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Total Capacity</p>
            </div>
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold text-emerald-600">{{ summary.filled }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Filled</p>
            </div>
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold text-amber-600">{{ summary.remaining }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Remaining Seats</p>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <select v-model="classFilter" :class="inputCls">
                <option value="">All classes</option>
                <option v-for="c in classOptions" :key="c" :value="c">Class {{ c }}</option>
            </select>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.total }} section{{ rows.total === 1 ? '' : 's' }}
                <span v-if="rows.last_page > 1">&bull; page {{ rows.current_page }} of {{ rows.last_page }}</span>
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Class</th>
                        <th class="px-3 py-2 font-semibold">Section</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Capacity</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Filled</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Remaining</th>
                        <th class="min-w-44 px-3 py-2 font-semibold">Strength</th>
                        <th class="px-3 py-2 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="r in rows.data"
                        :key="r.id"
                        class="cursor-pointer border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page"
                        @click="openSection(r)"
                    >
                        <td class="whitespace-nowrap px-3 py-2 font-medium">Class {{ r.class }}</td>
                        <td class="px-3 py-2 font-medium">{{ r.section }}</td>
                        <td class="px-3 py-2">{{ r.capacity }}</td>
                        <td class="px-3 py-2">{{ r.filled }}</td>
                        <td class="px-3 py-2">
                            <span :class="r.remaining === 0 ? 'font-medium text-red-600 dark:text-red-400' : ''">{{ r.remaining }}</span>
                        </td>
                        <td class="px-3 py-2">
                            <span class="flex items-center gap-2">
                                <span class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-night-page">
                                    <span class="block h-full rounded-full transition-all" :class="progressBarCls(r.percent)" :style="{ width: Math.min(100, r.percent) + '%' }"></span>
                                </span>
                                <span class="w-10 shrink-0 text-xs text-slate-500 dark:text-slate-400">{{ r.percent }}%</span>
                            </span>
                        </td>
                        <td class="px-3 py-2" @click.stop>
                            <span class="flex items-center justify-end">
                                <Link :href="`/classes/strength/${encodeURIComponent(r.class)}/${encodeURIComponent(r.section)}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View students"><Eye class="h-4 w-4" /></Link>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="7" class="px-4 py-8 text-center text-slate-400">No sections for this class.</td></tr>
                </tbody>
            </table>
        </div>

        <Pagination :links="rows.links" />
    </AppLayout>
</template>
