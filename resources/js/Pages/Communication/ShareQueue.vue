<script setup>
// Guided bulk-share queue: one recipient at a time. Each step opens
// the native share sheet (PDF attached when pdfUrl is set, text-only
// otherwise); a share is logged only after the sheet resolves, or
// after the user confirms the manual fallback. Cancelling the sheet
// logs nothing and keeps the current step.
import { computed, ref, watch } from 'vue'
import { Check, LoaderCircle, Phone, Share2, SkipForward, X } from 'lucide-vue-next'
import ShareFallbackModal from './ShareFallbackModal.vue'
import { btnGhost, btnPrimary, cardCls, iconBtnCls, logShare, noticeCls, sharePdf, shareText } from './shared'

const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: 'Share' },
    // [{ key, studentName, guardianName, guardianPhone, referenceLabel,
    //    messageText, pdfUrl?, filename?, logPayload }]
    items: { type: Array, default: () => [] },
})
const emit = defineEmits(['close'])

const index = ref(0)
const statuses = ref({}) // key -> 'shared' | 'skipped'
const preparing = ref(false)
const logging = ref(false)
const notice = ref(null) // { kind, msg }
const fallback = ref(null) // sharePdf/shareText fallback result + item meta

watch(() => props.show, (v) => {
    if (v) {
        index.value = 0
        statuses.value = {}
        preparing.value = false
        logging.value = false
        notice.value = null
        fallback.value = null
    }
})

const total = computed(() => props.items.length)
const current = computed(() => props.items[index.value] ?? null)
const sharedCount = computed(() => Object.values(statuses.value).filter((s) => s === 'shared').length)
const skippedCount = computed(() => Object.values(statuses.value).filter((s) => s === 'skipped').length)
const doneCount = computed(() => sharedCount.value + skippedCount.value)
const finished = computed(() => total.value > 0 && doneCount.value >= total.value)
const progressPct = computed(() => (total.value ? Math.round((doneCount.value / total.value) * 100) : 0))

function advance() {
    notice.value = null
    const next = props.items.findIndex((it, i) => i > index.value && !statuses.value[it.key])
    index.value = next === -1 ? total.value : next
}

async function markShared(item) {
    logging.value = true
    try {
        await logShare(item.logPayload)
    } catch (e) {
        // The share itself happened; be honest that the log failed.
        notice.value = { kind: 'warn', msg: `Shared with ${item.guardianName || item.studentName}, but the history log failed: ${e.message}` }
    } finally {
        logging.value = false
    }
    statuses.value = { ...statuses.value, [item.key]: 'shared' }
}

async function shareCurrent() {
    const item = current.value
    if (!item || preparing.value) return
    notice.value = null
    preparing.value = true
    try {
        const result = item.pdfUrl
            ? await sharePdf({ pdfUrl: item.pdfUrl, filename: item.filename, text: item.messageText, title: props.title })
            : await shareText({ text: item.messageText, title: props.title })
        if (result.result === 'cancelled') {
            notice.value = { kind: 'warn', msg: 'Share cancelled — nothing was logged. You can share again or skip.' }
            return
        }
        if (result.result === 'fallback') {
            fallback.value = {
                ...result,
                guardianName: item.guardianName,
                guardianPhone: item.guardianPhone,
                studentName: item.studentName,
            }
            return // logged only when the user confirms in the modal
        }
        await markShared(item)
        advance()
    } catch (e) {
        notice.value = { kind: 'error', msg: e.message ?? 'Sharing failed. Please try again.' }
    } finally {
        preparing.value = false
    }
}

async function fallbackDone() {
    const item = current.value
    if (!item) return
    await markShared(item)
    fallback.value = null
    advance()
}

function skipCurrent() {
    const item = current.value
    if (!item || preparing.value) return
    statuses.value = { ...statuses.value, [item.key]: 'skipped' }
    advance()
}

function close() {
    emit('close', { shared: sharedCount.value, skipped: skippedCount.value, total: total.value })
}
</script>

<template>
    <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 print:hidden" @click.self="close">
        <div :class="cardCls" class="flex max-h-[92vh] w-full max-w-2xl flex-col p-4" data-testid="share-queue">
            <div class="flex items-start justify-between gap-3">
                <h2 class="flex items-center gap-2 text-base font-semibold">
                    <Share2 class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> {{ title }}
                </h2>
                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close queue" @click="close"><X class="h-4 w-4" /></button>
            </div>

            <!-- Progress -->
            <div class="mt-3">
                <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                    <span>{{ doneCount }} of {{ total }} done</span>
                    <span>{{ sharedCount }} shared<span v-if="skippedCount"> &bull; {{ skippedCount }} skipped</span></span>
                </div>
                <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-night-page">
                    <div class="h-full rounded-full bg-rose-accent transition-all duration-200 dark:bg-cyan-accent" :style="{ width: progressPct + '%' }"></div>
                </div>
            </div>

            <p v-if="notice" :class="noticeCls(notice.kind)" class="mt-3">{{ notice.msg }}</p>

            <!-- Current recipient -->
            <div v-if="current && !finished" class="mt-4 rounded-xl border border-rose-200 bg-rose-50/50 p-4 dark:border-night-border dark:bg-night-page">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <p class="font-semibold">{{ current.studentName }}</p>
                        <p class="text-sm text-slate-500 dark:text-slate-400">
                            {{ current.guardianName || 'Guardian' }}
                            <span v-if="current.referenceLabel"> &bull; {{ current.referenceLabel }}</span>
                        </p>
                    </div>
                    <span v-if="current.guardianPhone" class="inline-flex items-center gap-1.5 rounded-full bg-white px-2.5 py-1 text-sm font-medium ring-1 ring-slate-200 dark:bg-night-card dark:ring-night-border">
                        <Phone class="h-3.5 w-3.5 text-rose-accent dark:text-cyan-accent" /> {{ current.guardianPhone }}
                    </span>
                </div>
                <p class="mt-3 max-h-40 overflow-y-auto whitespace-pre-wrap rounded-lg bg-white p-3 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-night-card dark:text-slate-300 dark:ring-night-border">{{ current.messageText }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <button type="button" :class="btnPrimary" :disabled="preparing || logging" data-testid="queue-share-btn" @click="shareCurrent">
                        <LoaderCircle v-if="preparing" class="h-4 w-4 animate-spin" />
                        <Share2 v-else class="h-4 w-4" />
                        {{ preparing ? (current.pdfUrl ? 'Preparing PDF…' : 'Opening share…') : `Share ${Math.min(index + 1, total)} of ${total}` }}
                    </button>
                    <button type="button" :class="btnGhost" :disabled="preparing || logging" @click="skipCurrent">
                        <SkipForward class="h-4 w-4" /> Skip
                    </button>
                </div>
            </div>

            <!-- Finished summary -->
            <div v-else-if="finished" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-center dark:border-emerald-900 dark:bg-emerald-950/40">
                <Check class="mx-auto h-8 w-8 text-emerald-600 dark:text-emerald-400" />
                <p class="mt-1 font-semibold">Queue complete</p>
                <p class="text-sm text-slate-600 dark:text-slate-300">{{ sharedCount }} shared<span v-if="skippedCount">, {{ skippedCount }} skipped</span> out of {{ total }}.</p>
            </div>

            <!-- Recipient list -->
            <ul class="mt-4 min-h-0 flex-1 divide-y divide-slate-100 overflow-y-auto dark:divide-night-border">
                <li v-for="(item, i) in items" :key="item.key"
                    class="flex items-center gap-3 px-2 py-2 text-sm transition"
                    :class="current && item.key === current.key && !finished ? 'rounded-lg bg-rose-50 font-medium dark:bg-night-page' : ''">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs ring-1"
                        :class="statuses[item.key] === 'shared'
                            ? 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900'
                            : statuses[item.key] === 'skipped'
                                ? 'bg-slate-100 text-slate-400 ring-slate-200 dark:bg-night-page dark:ring-night-border'
                                : 'bg-white text-slate-500 ring-slate-200 dark:bg-night-card dark:ring-night-border'">
                        <Check v-if="statuses[item.key] === 'shared'" class="h-3.5 w-3.5" />
                        <SkipForward v-else-if="statuses[item.key] === 'skipped'" class="h-3.5 w-3.5" />
                        <template v-else>{{ i + 1 }}</template>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate">{{ item.studentName }}<span v-if="item.referenceLabel" class="text-slate-400"> &bull; {{ item.referenceLabel }}</span></span>
                        <span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ item.guardianName }}<span v-if="item.guardianPhone"> &bull; {{ item.guardianPhone }}</span></span>
                    </span>
                    <span v-if="statuses[item.key] === 'shared'" class="text-xs font-medium text-emerald-600 dark:text-emerald-400">Shared ✓</span>
                    <span v-else-if="statuses[item.key] === 'skipped'" class="text-xs text-slate-400">Skipped</span>
                </li>
            </ul>

            <div class="mt-4 flex justify-end">
                <button type="button" :class="finished ? btnPrimary : btnGhost" @click="close">{{ finished ? 'Done' : 'Close Queue' }}</button>
            </div>
        </div>

        <ShareFallbackModal :show="!!fallback" :data="fallback" :processing="logging"
            @done="fallbackDone" @close="fallback = null" />
    </div>
</template>
