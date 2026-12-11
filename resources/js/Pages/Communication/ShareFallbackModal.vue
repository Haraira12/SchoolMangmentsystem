<script setup>
// Fallback when the device/browser has no native file share sheet
// (most desktops): the PDF has already been downloaded and the message
// copied. The user sends both manually (e.g. WhatsApp Web) and only
// then confirms — the share is logged on "Done", never before.
import { onBeforeUnmount, ref, watch } from 'vue'
import { Check, Copy, Download, LoaderCircle, MessageCircle, X } from 'lucide-vue-next'
import { btnGhost, btnPrimary, cardCls, copyText, iconBtnCls, inputCls } from './shared'

const props = defineProps({
    show: { type: Boolean, default: false },
    // { text, copied, blobUrl, filename, guardianName, guardianPhone, studentName }
    data: { type: Object, default: null },
    processing: { type: Boolean, default: false },
})
const emit = defineEmits(['done', 'close'])

const copiedNow = ref(false)
watch(() => props.show, (v) => { if (v) copiedNow.value = !!props.data?.copied })
onBeforeUnmount(() => { if (props.data?.blobUrl) URL.revokeObjectURL(props.data.blobUrl) })

async function copyAgain() {
    copiedNow.value = await copyText(props.data?.text ?? '')
}
</script>

<template>
    <div v-if="show && data" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/40 p-4 print:hidden" @click.self="emit('close')">
        <div :class="cardCls" class="max-h-[90vh] w-full max-w-lg overflow-y-auto p-4" data-testid="share-fallback-modal">
            <div class="flex items-start justify-between gap-3">
                <h2 class="flex items-center gap-2 text-base font-semibold">
                    <MessageCircle class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Send Manually
                </h2>
                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close without marking as shared" @click="emit('close')"><X class="h-4 w-4" /></button>
            </div>

            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                This device has no share sheet, so
                <template v-if="data.blobUrl">the PDF <span class="font-medium text-slate-700 dark:text-slate-200">{{ data.filename }}</span> has been downloaded and</template>
                the message below {{ copiedNow ? 'has been copied' : 'is ready to copy' }}.
                Open WhatsApp (or any app), send it to
                <span v-if="data.guardianName" class="font-medium text-slate-700 dark:text-slate-200">{{ data.guardianName }}</span>
                <span v-if="data.guardianPhone" class="font-medium text-slate-700 dark:text-slate-200">{{ ' (' + data.guardianPhone + ')' }}</span>
                <span v-if="data.studentName"> for {{ data.studentName }}</span>, then confirm below.
            </p>

            <ol class="mt-3 list-decimal space-y-1 pl-5 text-sm text-slate-600 dark:text-slate-300">
                <li v-if="data.blobUrl">Attach the downloaded PDF in the chat.</li>
                <li>Paste the message text.</li>
                <li>Press send, then click “Done — Mark as Shared”.</li>
            </ol>

            <textarea :value="data.text" rows="6" readonly :class="inputCls" class="mt-3 w-full" data-testid="fallback-message"></textarea>

            <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-emerald-100 text-emerald-700 ring-emerald-300 hover:bg-emerald-200 hover:text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-400 dark:ring-emerald-900" @click="copyAgain"><Check v-if="copiedNow" class="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                    <Copy v-else class="h-4 w-4" />
                    {{ copiedNow ? 'Message Copied' : 'Copy Message' }}
                </button>
                <a v-if="data.blobUrl" :href="data.blobUrl" :download="data.filename" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-teal-100 text-teal-700 ring-teal-300 hover:bg-teal-200 hover:text-teal-800 dark:bg-teal-950/40 dark:text-teal-400 dark:ring-teal-900"><Download class="h-4 w-4" /> Download PDF Again
                </a>
            </div>

            <div class="mt-4 flex flex-wrap justify-end gap-2">
                <button type="button" :class="btnGhost" :disabled="processing" @click="emit('close')">Close Without Marking</button>
                <button type="button" :class="btnPrimary" :disabled="processing" data-testid="fallback-done-btn" @click="emit('done')">
                    <LoaderCircle v-if="processing" class="h-4 w-4 animate-spin" />
                    <Check v-else class="h-4 w-4" />
                    Done — Mark as Shared
                </button>
            </div>
        </div>
    </div>
</template>
