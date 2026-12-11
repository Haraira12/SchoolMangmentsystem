<script setup>
defineProps({
    modelValue: { type: Boolean, default: false },
    label: { type: String, default: '' },
    description: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
})
defineEmits(['update:modelValue'])
</script>

<template>
    <div class="flex items-start justify-between gap-3 py-1">
        <div class="min-w-0">
            <p v-if="label" class="text-sm font-medium">{{ label }}</p>
            <p v-if="description" class="mt-0.5 text-xs leading-relaxed text-slate-500 dark:text-slate-400">{{ description }}</p>
        </div>
        <button
            type="button"
            role="switch"
            :aria-checked="modelValue"
            :aria-label="label || 'Toggle'"
            :disabled="disabled"
            class="relative h-6 w-11 shrink-0 rounded-full transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-rose-accent/40 disabled:cursor-not-allowed disabled:opacity-50 dark:focus:ring-cyan-accent/40"
            :class="modelValue ? 'bg-rose-accent dark:bg-cyan-accent' : 'bg-slate-300 dark:bg-night-border'"
            @click="$emit('update:modelValue', !modelValue)"
        >
            <span
                class="absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-all duration-200"
                :class="modelValue ? 'left-[22px]' : 'left-0.5'"
            ></span>
        </button>
    </div>
</template>
