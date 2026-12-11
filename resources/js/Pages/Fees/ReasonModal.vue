<script setup>
import { ref, watch } from 'vue'
import { X } from 'lucide-vue-next'
import { btnDanger, btnGhost, cardCls, errCls, inputCls, labelCls } from './shared'

const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: 'Cancel' },
    message: { type: String, default: '' },
    confirmLabel: { type: String, default: 'Confirm Cancel' },
    processing: { type: Boolean, default: false },
    error: { type: String, default: '' },
})
const emit = defineEmits(['close', 'confirm'])
const reason = ref('')
watch(() => props.show, (v) => { if (v) reason.value = '' })
function confirm() {
    if (!reason.value.trim()) return
    emit('confirm', reason.value.trim())
}
</script>

<template>
    <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 print:hidden" @click.self="emit('close')">
        <form :class="cardCls" class="w-full max-w-md p-4" @submit.prevent="confirm">
            <div class="flex items-start justify-between gap-3">
                <h2 class="text-base font-semibold">{{ title }}</h2>
                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close" @click="emit('close')"><X class="h-4 w-4" /></button>
            </div>
            <p v-if="message" class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ message }}</p>
            <div class="mt-4">
                <label :class="labelCls">Reason <span class="text-red-500">*</span></label>
                <textarea v-model="reason" rows="3" :class="inputCls" class="w-full" required autofocus placeholder="Why is this being cancelled?"></textarea>
                <p v-if="error" :class="errCls">{{ error }}</p>
            </div>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" :class="btnGhost" @click="emit('close')">Back</button>
                <button type="submit" :disabled="processing || !reason.trim()" :class="btnDanger">{{ confirmLabel }}</button>
            </div>
        </form>
    </div>
</template>
