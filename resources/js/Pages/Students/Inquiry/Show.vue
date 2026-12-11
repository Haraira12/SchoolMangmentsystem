<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { ref } from 'vue'
import { ArrowLeft, Pencil, PhoneCall, Trash2, UserCheck, X } from 'lucide-vue-next'
import { inputCls, btnPrimary, btnGhost, statusBadge } from '../shared'

const props = defineProps({
    inquiry: { type: Object, required: true },
    follow_ups: { type: Array, default: () => [] },
    history: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})

const tab = ref('basic')
const tabs = [
    { key: 'basic', label: 'Basic Info' },
    { key: 'followup', label: 'Follow-up' },
    { key: 'history', label: 'History' },
]

const fuForm = useForm({ due_date: '', next_date: '', response: '', note: '' })
function addFollowUp() {
    fuForm.post(`/students/inquiry/${props.inquiry.id}/follow-ups`, { preserveScroll: true, onSuccess: () => fuForm.reset() })
}

const showReject = ref(false)
const rejectForm = useForm({ status: 'rejected', reject_reason: '' })
function rejectInquiry() {
    rejectForm.post(`/students/inquiry/${props.inquiry.id}/status`, { preserveScroll: true })
}
function markStatus(status) {
    router.post(`/students/inquiry/${props.inquiry.id}/status`, { status }, { preserveScroll: true })
}
function destroyRow() {
    if (confirm('Delete this inquiry? This cannot be undone.')) router.delete(`/students/inquiry/${props.inquiry.id}`)
}

const fields = [
    ['Student Name', props.inquiry.student_name],
    ['Father Name', props.inquiry.father_name],
    ['Date of Birth', props.inquiry.date_of_birth],
    ['Gender', props.inquiry.gender],
    ['Interested Class', props.inquiry.class_applying ? 'Class ' + props.inquiry.class_applying : null],
    ['Previous School', props.inquiry.previous_school],
    ['Phone', props.inquiry.phone],
    ['WhatsApp', props.inquiry.whatsapp],
    ['Email', props.inquiry.email],
    ['Address', props.inquiry.address],
    ['Source', props.inquiry.source],
    ['Follow-up Date', props.inquiry.follow_up_date],
    ['Assigned To', props.inquiry.assigned_name],
    ['Created', props.inquiry.created_at],
]
</script>

<template>
    <AppLayout>
        <Link href="/students/inquiry" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Inquiry
        </Link>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ inquiry.student_name }} <span class="text-base font-normal text-slate-400">{{ inquiry.enquiry_no }}</span></h1>
                <p class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                    <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(inquiry.status)">{{ inquiry.status.replace('_', ' ') }}</span>
                    <span class="text-slate-500 dark:text-slate-400">Class {{ inquiry.class_applying }} &bull; {{ inquiry.phone }}</span>
                </p>
                <p v-if="inquiry.reject_reason" class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                    Rejection reason: {{ inquiry.reject_reason }}
                </p>
            </div>
            <div v-if="can.manage" class="flex flex-wrap gap-2">
                <Link v-if="inquiry.status !== 'converted'" :href="`/students/registration/create?inquiry_id=${inquiry.id}`" :class="btnPrimary"><UserCheck class="h-4 w-4" /> Convert to Registration</Link>
                <Link v-if="!['converted', 'rejected'].includes(inquiry.status)" :href="`/students/inquiry/${inquiry.id}/edit`" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900"><Pencil class="h-4 w-4" /> Edit</Link>
                <button @click="destroyRow" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900"><Trash2 class="h-4 w-4" /> Delete</button>
            </div>
        </div>

        <div v-if="can.manage && ['new', 'contacted'].includes(inquiry.status)" class="mt-4 flex flex-wrap gap-2">
            <button v-if="inquiry.status === 'new'" @click="markStatus('contacted')" class="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3 py-2 text-sm font-medium text-white transition hover:bg-amber-700"><PhoneCall class="h-4 w-4" /> Mark Contacted</button>
            <button v-if="inquiry.status === 'contacted'" @click="markStatus('visited')" class="inline-flex items-center gap-1.5 rounded-lg bg-violet-600 px-3 py-2 text-sm font-medium text-white transition hover:bg-violet-700"><UserCheck class="h-4 w-4" /> Mark Visited</button>
            <button @click="showReject = !showReject" class="inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-3 py-2 text-sm font-medium text-white transition hover:bg-red-700"><X class="h-4 w-4" /> Reject</button>
        </div>
        <form v-if="showReject" @submit.prevent="rejectInquiry" class="mt-3 max-w-xl rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30">
            <label class="mb-1 block text-sm font-medium text-red-800 dark:text-red-300">Rejection reason (required)</label>
            <textarea v-model="rejectForm.reject_reason" rows="2" :class="inputCls" class="w-full"></textarea>
            <p v-if="rejectForm.errors.reject_reason" class="mt-1 text-xs text-red-600">{{ rejectForm.errors.reject_reason }}</p>
            <button type="submit" :disabled="rejectForm.processing" class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700">Confirm Reject</button>
        </form>

        <div class="mt-4 flex gap-1 border-b border-slate-200 dark:border-night-border">
            <button v-for="t in tabs" :key="t.key" @click="tab = t.key" :class="['rounded-t-lg px-4 py-2 text-sm font-medium transition', tab === t.key ? 'border-b-2 border-rose-accent text-rose-accent dark:border-cyan-accent dark:text-cyan-accent' : 'text-slate-500 hover:text-slate-800 dark:text-slate-400']">{{ t.label }}</button>
        </div>

        <div v-if="tab === 'basic'" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="[label, value] in fields" :key="label">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ label }}</dt>
                    <dd class="mt-0.5 text-sm capitalize-first">{{ value ?? '—' }}</dd>
                </div>
            </dl>
            <div v-if="inquiry.remarks" class="mt-4">
                <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Remarks</p>
                <p class="mt-0.5 text-sm">{{ inquiry.remarks }}</p>
            </div>
        </div>

        <div v-if="tab === 'followup'" class="mt-4 space-y-4">
            <div class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
                <table class="w-full text-sm">
                    <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                        <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                            <th class="px-3 py-2 font-semibold">Due Date</th>
                            <th class="px-3 py-2 font-semibold">Next Date</th>
                            <th class="px-3 py-2 font-semibold">Response</th>
                            <th class="px-3 py-2 font-semibold">Note</th>
                            <th class="px-3 py-2 font-semibold">By</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="f in follow_ups" :key="f.id" class="border-t border-slate-100 dark:border-night-border">
                            <td class="px-3 py-2">{{ f.due_date }}</td>
                            <td class="px-3 py-2">{{ f.next_date ?? '—' }}</td>
                            <td class="px-3 py-2 capitalize">{{ f.response ?? '—' }}</td>
                            <td class="px-3 py-2">{{ f.note ?? '—' }}</td>
                            <td class="px-3 py-2">{{ f.by ?? '—' }}</td>
                        </tr>
                        <tr v-if="!follow_ups.length"><td colspan="5" class="px-4 py-8 text-center text-slate-400">No follow-ups yet.</td></tr>
                    </tbody>
                </table>
            </div>
            <form v-if="can.manage && !['converted', 'rejected'].includes(inquiry.status)" @submit.prevent="addFollowUp" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Add Follow-up</h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Due Date *</label>
                        <input v-model="fuForm.due_date" type="date" :class="inputCls" class="w-full" />
                        <p v-if="fuForm.errors.due_date" class="mt-1 text-xs text-red-600">{{ fuForm.errors.due_date }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Next Date</label>
                        <input v-model="fuForm.next_date" type="date" :class="inputCls" class="w-full" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Response</label>
                        <select v-model="fuForm.response" :class="inputCls" class="w-full">
                            <option value="">Select</option>
                            <option value="interested">Interested</option>
                            <option value="will_visit">Will Visit</option>
                            <option value="not_interested">Not Interested</option>
                            <option value="no_answer">No Answer</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Note</label>
                        <input v-model="fuForm.note" type="text" :class="inputCls" class="w-full" />
                    </div>
                </div>
                <button type="submit" :disabled="fuForm.processing" :class="btnPrimary" class="mt-4">Add Follow-up</button>
            </form>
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
