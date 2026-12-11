<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ArrowLeft, Check, X } from 'lucide-vue-next'
import { inputCls, btnPrimary, statusBadge } from '../shared'

const props = defineProps({
    registration: { type: Object, required: true },
    documents: { type: Array, default: () => [] },
    class_sections: { type: Array, default: () => [] },
    classes: { type: Array, default: () => [] },
    admission_no_preview: { type: String, default: null },
    can: { type: Object, default: () => ({}) },
})

const tab = ref('personal')
const tabs = [
    { key: 'personal', label: 'Personal' },
    { key: 'guardian', label: 'Guardian' },
    { key: 'academic', label: 'Academic' },
    { key: 'documents', label: 'Documents' },
]

const admitForm = useForm({
    class: props.registration.class_applying ?? '',
    section: '',
    admission_date: new Date().toISOString().slice(0, 10),
})
const sectionsForClass = computed(() => props.class_sections.filter((cs) => cs.class === admitForm.class).map((cs) => cs.section))
const showReject = ref(false)
const rejectForm = useForm({ reject_reason: '' })

function admit() {
    admitForm.post(`/students/admission/${props.registration.id}/admit`, { preserveScroll: true })
}
function reject() {
    rejectForm.post(`/students/admission/${props.registration.id}/reject`, { preserveScroll: true })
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
        <Link href="/students/admission" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Pending Approvals
        </Link>

        <div class="mt-3">
            <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ registration.name }} <span class="text-base font-normal text-slate-400">{{ registration.reg_no }}</span></h1>
            <p class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(registration.status)">{{ registration.status.replace('_', ' ') }}</span>
                <span class="text-slate-500 dark:text-slate-400">Class {{ registration.class_applying }} &bull; {{ registration.guardian_phone }}</span>
            </p>
            <p v-if="registration.reject_reason" class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                Rejection reason: {{ registration.reject_reason }}
            </p>
        </div>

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
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="d in documents" :key="d.type" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2 capitalize">{{ d.type.replace('_', ' ') }}</td>
                        <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(d.status)">{{ d.status }}</span></td>
                    </tr>
                    <tr v-if="!documents.length"><td colspan="2" class="px-4 py-8 text-center text-slate-400">No documents recorded.</td></tr>
                </tbody>
            </table>
        </div>

        <!-- Admission Decision -->
        <section v-if="registration.status === 'pending_admission'" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <h2 class="text-base font-semibold">Admission Decision</h2>
            <p v-if="admission_no_preview" class="mt-1 text-sm text-slate-500 dark:text-slate-400">Admission No. (preview): <span class="font-semibold text-slate-800 dark:text-slate-100">{{ admission_no_preview }}</span> — Roll No. is assigned automatically for the chosen class &amp; section.</p>
            <p v-if="!can.admit" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-700 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-300">Your role can view this application but cannot admit or reject it.</p>
            <form v-if="can.admit" @submit.prevent="admit" class="mt-4 grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-sm font-medium">Class *</label>
                    <select v-model="admitForm.class" :class="inputCls" class="w-full">
                        <option value="">Select class</option>
                        <option v-for="c in classes" :key="c" :value="c">Class {{ c }}</option>
                    </select>
                    <p v-if="admitForm.errors.class" class="mt-1 text-xs text-red-600">{{ admitForm.errors.class }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Section *</label>
                    <select v-model="admitForm.section" :class="inputCls" class="w-full">
                        <option value="">Select section</option>
                        <option v-for="s in sectionsForClass" :key="s" :value="s">Section {{ s }}</option>
                    </select>
                    <p v-if="admitForm.errors.section" class="mt-1 text-xs text-red-600">{{ admitForm.errors.section }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Admission Date *</label>
                    <input v-model="admitForm.admission_date" type="date" :class="inputCls" class="w-full" />
                    <p v-if="admitForm.errors.admission_date" class="mt-1 text-xs text-red-600">{{ admitForm.errors.admission_date }}</p>
                </div>
                <div class="flex gap-2 sm:col-span-3">
                    <button type="submit" :disabled="admitForm.processing" :class="btnPrimary"><Check class="h-4 w-4" /> Admit</button>
                    <button type="button" @click="showReject = !showReject" class="inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700"><X class="h-4 w-4" /> Reject</button>
                </div>
            </form>
            <form v-if="showReject && can.admit" @submit.prevent="reject" class="mt-4 max-w-xl rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30">
                <label class="mb-1 block text-sm font-medium text-red-800 dark:text-red-300">Rejection reason (required)</label>
                <textarea v-model="rejectForm.reject_reason" rows="2" :class="inputCls" class="w-full"></textarea>
                <p v-if="rejectForm.errors.reject_reason" class="mt-1 text-xs text-red-600">{{ rejectForm.errors.reject_reason }}</p>
                <button type="submit" :disabled="rejectForm.processing" class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700">Confirm Reject</button>
            </form>
        </section>
    </AppLayout>
</template>
