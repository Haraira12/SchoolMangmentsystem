<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft } from 'lucide-vue-next'
import { inputCls, btnPrimary, btnGhost } from '../shared'

const props = defineProps({
    registration: { type: Object, default: null },
    prefill: { type: Object, default: null },
    inquiry_no: { type: String, default: null },
    documents: { type: Array, default: () => [] },
    options: { type: Object, required: true },
})
const isEdit = !!props.registration
const r = props.registration ?? {}
const p = props.prefill ?? {}

const docs = {}
for (const d of props.documents) docs[d.type] = { status: d.status ?? 'pending', file: null }

const form = useForm({
    inquiry_id: p.inquiry_id ?? r.inquiry_id ?? null,
    name: r.name ?? p.name ?? '',
    date_of_birth: r.date_of_birth ?? p.date_of_birth ?? '',
    gender: r.gender ?? p.gender ?? '',
    address: r.address ?? p.address ?? '',
    category: r.category ?? '',
    religion: r.religion ?? '',
    medium: r.medium ?? '',
    guardian_name: r.guardian_name ?? p.guardian_name ?? '',
    guardian_phone: r.guardian_phone ?? p.guardian_phone ?? '',
    guardian_cnic: r.guardian_cnic ?? '',
    guardian_relation: r.guardian_relation ?? '',
    guardian_occupation: r.guardian_occupation ?? '',
    whatsapp: r.whatsapp ?? p.whatsapp ?? '',
    previous_school: r.previous_school ?? p.previous_school ?? '',
    class_applying: r.class_applying ?? p.class_applying ?? '',
    session: r.session ?? props.options.session ?? '2026-27',
    academic_year: r.academic_year ?? props.options.session ?? '2026-27',
    fee_type: r.fee_type ?? '',
    documents: docs,
})

function setFile(type, event) {
    form.documents[type].file = event.target.files[0] ?? null
    if (form.documents[type].file) form.documents[type].status = 'received'
}

function submit() {
    if (isEdit) {
        form.transform((d) => ({ ...d, _method: 'put' }))
            .post(`/students/registration/${props.registration.id}`, { forceFormData: true })
    } else {
        form.post('/students/registration', { forceFormData: true })
    }
}

const err = (k) => form.errors[k]
</script>

<template>
    <AppLayout>
        <Link href="/students/registration" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Registration
        </Link>
        <h1 class="mt-3 text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ isEdit ? 'Edit Registration — ' + registration.reg_no : 'New Registration' }}</h1>
        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">
            <span v-if="prefill">Converted from inquiry {{ inquiry_no }} — details are pre-filled, check and save.</span>
            <span v-else>Regd No. is generated automatically on save.</span>
        </p>

        <form @submit.prevent="submit" class="mt-4 space-y-4">
            <!-- Personal -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Personal</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div><label class="mb-1 block text-sm font-medium">Full Name *</label><input v-model="form.name" type="text" :class="inputCls" class="w-full" /><p v-if="err('name')" class="mt-1 text-xs text-red-600">{{ err('name') }}</p></div>
                    <div><label class="mb-1 block text-sm font-medium">Date of Birth</label><input v-model="form.date_of_birth" type="date" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">Gender *</label><select v-model="form.gender" :class="inputCls" class="w-full"><option value="">Select</option><option value="male">Male</option><option value="female">Female</option></select><p v-if="err('gender')" class="mt-1 text-xs text-red-600">{{ err('gender') }}</p></div>
                    <div><label class="mb-1 block text-sm font-medium">Category</label><input v-model="form.category" type="text" placeholder="General" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">Religion</label><input v-model="form.religion" type="text" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">Medium</label><select v-model="form.medium" :class="inputCls" class="w-full"><option value="">Select</option><option value="english">English</option><option value="urdu">Urdu</option></select></div>
                    <div class="sm:col-span-2"><label class="mb-1 block text-sm font-medium">Address</label><input v-model="form.address" type="text" :class="inputCls" class="w-full" /></div>
                </div>
            </section>

            <!-- Guardian -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Guardian</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div><label class="mb-1 block text-sm font-medium">Guardian Name *</label><input v-model="form.guardian_name" type="text" :class="inputCls" class="w-full" /><p v-if="err('guardian_name')" class="mt-1 text-xs text-red-600">{{ err('guardian_name') }}</p></div>
                    <div><label class="mb-1 block text-sm font-medium">Guardian Phone *</label><input v-model="form.guardian_phone" type="tel" :class="inputCls" class="w-full" /><p v-if="err('guardian_phone')" class="mt-1 text-xs text-red-600">{{ err('guardian_phone') }}</p></div>
                    <div><label class="mb-1 block text-sm font-medium">Guardian CNIC</label><input v-model="form.guardian_cnic" type="text" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">Relation</label><input v-model="form.guardian_relation" type="text" placeholder="Father / Mother" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">Occupation</label><input v-model="form.guardian_occupation" type="text" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">WhatsApp</label><input v-model="form.whatsapp" type="tel" :class="inputCls" class="w-full" /></div>
                </div>
            </section>

            <!-- Academic -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Academic</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div><label class="mb-1 block text-sm font-medium">Class Applying *</label><select v-model="form.class_applying" :class="inputCls" class="w-full"><option value="">Select class</option><option v-for="c in options.classes" :key="c" :value="c">Class {{ c }}</option></select><p v-if="err('class_applying')" class="mt-1 text-xs text-red-600">{{ err('class_applying') }}</p></div>
                    <div><label class="mb-1 block text-sm font-medium">Previous School</label><input v-model="form.previous_school" type="text" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">Session</label><input v-model="form.session" type="text" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">Academic Year</label><input v-model="form.academic_year" type="text" :class="inputCls" class="w-full" /></div>
                    <div><label class="mb-1 block text-sm font-medium">Fee Type</label><select v-model="form.fee_type" :class="inputCls" class="w-full"><option value="">Select</option><option value="monthly">Monthly</option><option value="quarterly">Quarterly</option><option value="annual">Annual</option></select></div>
                </div>
            </section>

            <!-- Documents -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Documents</h2>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Optional upload — PDF, JPG or PNG only, max 5 MB each.</p>
                <div class="mt-4 space-y-3">
                    <div v-for="d in documents" :key="d.type" class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-100 p-3 dark:border-night-border">
                        <span class="w-44 text-sm font-medium">{{ d.label }}</span>
                        <select v-model="form.documents[d.type].status" :class="inputCls">
                            <option value="pending">Pending</option>
                            <option value="received">Received</option>
                        </select>
                        <input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="setFile(d.type, $event)" class="text-sm" />
                        <span v-if="d.file_path" class="text-xs text-emerald-600">File uploaded</span>
                        <p v-if="form.errors[`documents.${d.type}.file`]" class="w-full text-xs text-red-600">{{ form.errors[`documents.${d.type}.file`] }}</p>
                    </div>
                </div>
            </section>

            <div class="flex gap-2 pb-4">
                <button type="submit" :disabled="form.processing" :class="btnPrimary">{{ isEdit ? 'Save Changes' : 'Save Registration' }}</button>
                <Link href="/students/registration" :class="btnGhost">Cancel</Link>
            </div>
        </form>
    </AppLayout>
</template>
