<script setup>
import { cardCls } from './shared'
defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], default: '—' },
    sub: { type: String, default: '' },
    tone: { type: String, default: '' },
})
</script>

<template>
    <div :class="cardCls" class="p-4">
        <p class="truncate text-xl font-bold" :class="tone">{{ value }}</p>
        <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ label }}<span v-if="sub"> &bull; {{ sub }}</span></p>
    </div>
</template>
