<script setup>
import { X } from 'lucide-vue-next'
import { cardCls } from './shared'

defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: '' },
    subtitle: { type: String, default: '' },
    wide: { type: Boolean, default: false },
})
defineEmits(['close'])
</script>

<template>
    <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 print:hidden" @click.self="$emit('close')">
        <div :class="cardCls" class="flex max-h-[92vh] w-full flex-col" :style="{ maxWidth: wide ? '44rem' : '34rem' }" role="dialog" aria-modal="true" :aria-label="title">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-night-border">
                <div class="min-w-0">
                    <h2 class="text-base font-semibold">{{ title }}</h2>
                    <p v-if="subtitle" class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{{ subtitle }}</p>
                </div>
                <button type="button" class="rounded p-1.5 text-slate-500 transition hover:bg-slate-100 hover:text-slate-700 dark:text-slate-400 dark:hover:bg-night-page" title="Close" aria-label="Close" @click="$emit('close')">
                    <X class="h-5 w-5" />
                </button>
            </div>
            <div class="thin-scroll overflow-y-auto px-5 py-4">
                <slot />
            </div>
            <div v-if="$slots.footer" class="flex flex-wrap justify-end gap-2 border-t border-slate-100 px-5 py-4 dark:border-night-border">
                <slot name="footer" />
            </div>
        </div>
    </div>
</template>
