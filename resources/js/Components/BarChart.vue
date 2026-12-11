<script setup>
import { computed } from 'vue'

const props = defineProps({
    bars: { type: Array, required: true }, // [{label, value, sub?}]
    color: { type: String, default: '#BE123C' },
    format: { type: Function, default: (v) => v.toLocaleString() },
    height: { type: Number, default: 180 },
})
const emit = defineEmits(['select'])

const max = computed(() => Math.max(...props.bars.map((b) => b.value ?? 0), 1))
</script>

<template>
    <div>
        <div class="flex items-end gap-2 sm:gap-3" :style="{ height: height + 'px' }">
            <button
                v-for="b in bars"
                :key="b.label"
                type="button"
                @click="emit('select', b.label)"
                class="group flex h-full flex-1 flex-col items-center justify-end gap-1"
                :title="`${b.label}: ${format(b.value)}`"
            >
                <span class="text-[11px] font-semibold text-slate-600 opacity-0 transition group-hover:opacity-100 dark:text-slate-300">{{ format(b.value) }}</span>
                <span
                    class="w-full max-w-10 rounded-t-md transition-all group-hover:opacity-80"
                    :style="{ height: Math.max(4, ((b.value ?? 0) / max) * (height - 48)) + 'px', background: color }"
                ></span>
                <span class="truncate text-[11px] text-slate-500 dark:text-slate-400">{{ b.label }}</span>
            </button>
        </div>
        <p v-if="!bars.length" class="py-8 text-center text-sm text-slate-400">No data yet.</p>
    </div>
</template>
