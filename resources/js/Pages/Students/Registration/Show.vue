<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { ArrowLeft, Download, Pencil, Send, Trash2, X } from 'lucide-vue-next'
import { btnPrimary, btnGhost, statusBadge } from '../shared'

const props = defineProps({
    registration: { type: Object, required: true },
    documents: { type: Array, default: () => [] },
    history: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})

const tab = ref('personal')
const tabs = [
    { key: 'personal', label: 'Personal' },
    { key: 'guardian', label: 'Guardian' },
    { key: 'academic', label: 'Academic' },
    { key: 'documents', label: 'Documents' },
    { key: 'history', label: 'History' },
]

const showReject = ref(false)
const rejectForm = useForm({ reject_reason: '' })
function rejectReg() {
    rejectForm.post(`/students/registration/${props.registration.id}/reject`, { preserveScroll: true })
}
function destroyRow() {
    if (confirm('Delete this registration? This cannot be undone.')) router.delete(`/students/registration/${props.registration.id}`)
}
function sendToAdmission() {
    router.post(`/students/registration/${props.registration.id}/send-to-admission`, {}, { preserveScroll: true })
}

const personal = [
    ['Full Name', props.registration.name],
    ['Date of Birth', props.registration.date_of_birth],
    ['Gender', props.registration.gender],
    ['Address', props.registration.address],
    ['Category', props.registration.category],
    ['Religion', props.registration.religion],
    ['Medium', props.registration.medium],
]
const guardian = [
    ['Guardian Name', props.registration.guardian_name],
    ['Guardian Phone', props.registration.guardian_phone],
    ['Guardian CNIC', props.registration.guardian_cnic],
    ['Relation', props.registration.guardian_relation],
    ['Occupation', props.registration.guardian_occupation],
    ['WhatsApp', props.registration.whatsapp],
]
const academic = [
    ['Class Applying', props.registration.class_applying ? 'Class ' + props.registration.class_applying : null],
    ['Previous School', props.registration.previous_school],
    ['Session', props.registration.session],
    ['Academic Year', props.registration.academic_year],
    ['Fee Type', props.registration.fee_type],
    ['From Inquiry', props.registration.inquiry_no],
    ['Registered On', props.registration.created_at],
]
</script>

<template>
    <AppLayout>
        <Link href="/students/registration" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Registration
        </Link>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ registration.name }} <span class="text-base font-normal text-slate-400">{{ registration.reg_no }}</span></h1>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(registration.status)">{{ registration.status.replace('_', ' ') }}</span>
                    <span class="text-slate-500 dark:text-slate-400">Class {{ registration.class_applying }} &bull; {{ registration.guardian_phone }}</span>
                </p>
                <p v-if="registration.reject_reason" class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                    Rejection reason: {{ registration.reject_reason }}
                </p>
            </div>
            <div v-if="can.manage" class="flex flex-wrap gap-2">
                <button v-if="registration.status === 'registered'" @click="sendToAdmission" :class="btnPrimary"><Send class="h-4 w-4" /> Send to Admission</button>
                <Link v-if="!['admitted', 'rejected'].includes(registration.status)" :href="`/students/registration/${registration.id}/edit`" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900"><Pencil class="h-4 w-4" /> Edit</Link>
                <button v-if="registration.status === 'registered'" @click="showReject = !showReject" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900"><X class="h-4 w-4" /> Reject</button>
                <button @click="destroyRow" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900"><Trash2 class="h-4 w-4" /> Delete</button>
            </div>
        </div>

        <form v-if="showReject" @submit.prevent="rejectReg" class="mt-3 max-w-xl rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30">
            <label class="mb-1 block text-sm font-medium text-red-800 dark:text-red-300">Rejection reason (required)</label>
            <textarea v-model="rejectForm.reject_reason" rows="2" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none dark:border-night-border dark:bg-night-page"></textarea>
            <p v-if="rejectForm.errors.reject_reason" class="mt-1 text-xs text-red-600">{{ rejectForm.errors.reject_reason }}</p>
            <button type="submit" :disabled="rejectForm.processing" class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700">Confirm Reject</button>
        </form>

        <div class="mt-4 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-night-border">
            <button v-for="t in tabs" :key="t.key" @click="tab = t.key" :class="['shrink-0 rounded-t-lg px-4 py-2 text-sm font-medium transition', tab === t.key ? 'border-b-2 border-rose-accent text-rose-accent dark:border-cyan-accent dark:text-cyan-accent' : 'text-slate-500 hover:text-slate-800 dark:text-slate-400']">{{ t.label }}</button>
        </div>

        <div v-if="['personal', 'guardian', 'academic'].includes(tab)" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="[label, value] in (tab === 'personal' ? personal : tab === 'guardian' ? guardian : academic)" :key="label">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ label }}</dt>
                    <dd class="mt-0.5 text-sm">{{ value ?? '—' }}</dd>
                </div>
            </dl>
        </div>

        <div v-if="tab === 'documents'" class="mt-4 rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Document</th>
                        <th class="px-3 py-2 font-semibold">Status</th>
                        <th class="px-3 py-2 text-right font-semibold">File</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="d in documents" :key="d.type" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2">{{ d.label }}</td>
                        <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(d.status)">{{ d.status }}</span></td>
                        <td class="px-3 py-2 text-right">
                            <a v-if="d.file_path" :href="`/students/registration/documents/${d.id}/download`" class="inline-flex items-center gap-1 text-rose-accent hover:underline"><Download class="h-4 w-4" /> Download</a>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="tab === 'history'" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <ul v-if="history.length" class="space-y-3">
                <li v-for="h in history" :key="h.id" class="flex items-start gap-3 border-b border-slate-100 pb-3 last:border-0 dark:border-night-border">
                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-accent"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm">{{ h.description }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ h.user ?? 'System' }} &bull; {{ h.time }}</span>
                    </span>
                </li>
            </ul>
            <p v-else class="py-6 text-center text-sm text-slate-400">No history yet.</p>
        </div>
    </AppLayout>
</template>
