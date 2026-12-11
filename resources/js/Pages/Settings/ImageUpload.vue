<script setup>
// Image picker with preview. Parent owns the File + remove flag:
//   @change(file)  — a new file was chosen
//   @remove        — user asked to remove the current image
// previewUrl is whatever should be shown right now (object URL for a
// freshly chosen file, saved URL otherwise, null after remove).
import { ref } from 'vue'
import { ImagePlus, Trash2 } from 'lucide-vue-next'
import { btnGhost, errCls, helpCls, labelCls } from './shared'

const props = defineProps({
    label: { type: String, default: 'Image' },
    help: { type: String, default: '' },
    previewUrl: { type: String, default: null },
    error: { type: String, default: '' },
    disabled: { type: Boolean, default: false },
    shape: { type: String, default: 'square' }, // square | round | wide
    fallbackText: { type: String, default: '' },
})
const emit = defineEmits(['change', 'remove'])
const input = ref(null)

function onPick(e) {
    const file = e.target.files?.[0] ?? null
    if (file) emit('change', file)
    e.target.value = ''
}
const boxCls = () => props.shape === 'round'
    ? 'h-16 w-16 rounded-full'
    : props.shape === 'wide'
        ? 'h-16 w-32 rounded-lg'
        : 'h-16 w-16 rounded-lg'
</script>

<template>
    <div>
        <label :class="labelCls">{{ label }}</label>
        <div class="flex flex-wrap items-center gap-3">
            <img v-if="previewUrl" :src="previewUrl" alt="" :class="boxCls()" class="shrink-0 border border-slate-200 bg-white object-contain dark:border-night-border" />
            <span v-else :class="boxCls()" class="flex shrink-0 items-center justify-center border border-dashed border-slate-300 bg-slate-50 text-lg font-bold text-slate-400 dark:border-night-border dark:bg-night-page">
                {{ fallbackText || '—' }}
            </span>
            <div class="flex flex-wrap gap-2">
                <button type="button" :class="btnGhost" :disabled="disabled" @click="input?.click()">
                    <ImagePlus class="h-4 w-4" /> {{ previewUrl ? 'Change image' : 'Upload image' }}
                </button>
                <button v-if="previewUrl" type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" :disabled="disabled" title="Remove image" @click="emit('remove')"><Trash2 class="h-4 w-4" /> Remove
                </button>
            </div>
            <input ref="input" type="file" accept="image/*" class="hidden" @change="onPick" />
        </div>
        <p v-if="help" :class="helpCls">{{ help }}</p>
        <p v-if="error" :class="errCls">{{ error }}</p>
    </div>
</template>
