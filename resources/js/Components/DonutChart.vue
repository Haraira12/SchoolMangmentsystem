<script setup>
import { computed } from 'vue'

const props = defineProps({
    segments: { type: Array, required: true }, // [{label, value, color}]
    size: { type: Number, default: 180 },
    centerLabel: { type: String, default: '' },
})
const emit = defineEmits(['select'])

const total = computed(() => props.segments.reduce((n, s) => n + (s.value ?? 0), 0))
const radius = 70
const circumference = 2 * Math.PI * radius

const arcs = computed(() => {
    let offset = 0
    return props.segments.map((s) => {
        const frac = total.value > 0 ? (s.value ?? 0) / total.value : 0
        const arc = {
            ...s,
            dash: `${Math.max(0, frac * circumference - (frac > 0 ? 2 : 0))} ${circumference}`,
            offset: -offset * circumference,
        }
        offset += frac
        return arc
    })
})

function pct(value) {
    return total.value > 0 ? Math.round(((value ?? 0) / total.value) * 100) : 0
}
</script>

<template>
    <div class="flex flex-col items-center gap-3 sm:flex-row sm:gap-5">
        <svg :width="size" :height="size" viewBox="0 0 180 180" class="shrink-0 -rotate-90" role="img" :aria-label="centerLabel">
            <circle cx="90" cy="90" :r="radius" fill="none" stroke-width="22" class="stroke-slate-100 dark:stroke-night-border" />
            <circle
                v-for="arc in arcs"
                :key="arc.label"
                cx="90" cy="90" :r="radius" fill="none"
                :stroke="arc.color" stroke-width="22"
                :stroke-dasharray="arc.dash" :stroke-dashoffset="arc.offset"
                class="cursor-pointer transition-opacity hover:opacity-80"
                @click="emit('select', arc.label)"
            >
                <title>{{ arc.label }}: {{ arc.value }} ({{ pct(arc.value) }}%)</title>
            </circle>
            <text x="90" y="86" text-anchor="middle" class="fill-slate-900 text-[22px] font-bold dark:fill-slate-100" transform="rotate(90 90 90)">{{ total.toLocaleString() }}</text>
            <text x="90" y="106" text-anchor="middle" class="fill-slate-500 text-[11px] dark:fill-slate-400" transform="rotate(90 90 90)">{{ centerLabel }}</text>
        </svg>
        <ul class="w-full space-y-2">
            <li v-for="s in segments" :key="s.label">
                <button type="button" @click="emit('select', s.label)" class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm transition hover:bg-slate-50 dark:hover:bg-night-page">
                    <span class="h-3 w-3 shrink-0 rounded-sm" :style="{ background: s.color }"></span>
                    <span class="min-w-0 flex-1 truncate">{{ s.label }}</span>
                    <span class="font-semibold">{{ (s.value ?? 0).toLocaleString() }}</span>
                    <span class="w-10 text-right text-xs text-slate-500 dark:text-slate-400">{{ pct(s.value) }}%</span>
                </button>
            </li>
        </ul>
    </div>
</template>
