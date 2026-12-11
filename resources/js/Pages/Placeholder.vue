<script setup>
import AppLayout from '../Layouts/AppLayout.vue'
import { Link } from '@inertiajs/vue3'
import { ArrowLeft, Construction } from 'lucide-vue-next'

defineProps({
    module: { type: Object, required: true }, // {key, title, group, step, description}
})
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>

        <div class="mx-auto mt-10 max-w-xl rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-sm dark:border-night-border dark:bg-night-card">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-rose-50 text-rose-accent dark:bg-rose-accent/15 dark:text-rose-400">
                <Construction class="h-7 w-7" />
            </span>
            <p class="mt-4 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ module.group }} &bull; {{ module.step }}</p>
            <h1 class="mt-1 text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ module.title }}</h1>
            <p class="mt-2 text-sm leading-relaxed text-slate-500 dark:text-slate-400">{{ module.description }}</p>
            <p class="mt-4 rounded-lg bg-slate-50 px-3 py-2 text-sm text-slate-600 dark:bg-night-page dark:text-slate-300">
                This module is built in its own milestone — after the Dashboard is approved.
                The Dashboard, with live numbers and drill-down, is ready now.
            </p>
            <Link href="/dashboard" class="mt-4 inline-flex items-center gap-2 rounded-lg bg-rose-accent px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-accent-dark dark:bg-cyan-accent dark:text-night dark:hover:bg-cyan-accent-dark dark:hover:text-white">
                Go to Dashboard
            </Link>
        </div>
    </AppLayout>
</template>
