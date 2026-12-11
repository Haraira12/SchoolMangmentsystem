<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
    links: { type: Array, default: () => [] },
})
</script>

<template>
    <div v-if="links && links.length > 3" class="mt-4 flex flex-wrap items-center justify-center gap-1">
        <Link
            v-for="link in links"
            :key="link.label"
            :href="link.url ?? '#'"
            :class="[
                'rounded-lg px-3 py-1.5 text-sm transition',
                link.active
                    ? 'bg-rose-accent font-semibold text-white dark:bg-cyan-accent dark:text-night'
                    : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-300 dark:ring-night-border',
                !link.url ? 'pointer-events-none opacity-40' : '',
            ]"
            preserve-scroll
            preserve-state
        ><span v-html="link.label" /></Link>
    </div>
</template>
