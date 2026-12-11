<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { ArrowLeft } from 'lucide-vue-next'
import { inputCls, btnPrimary, btnGhost } from '../shared'

const props = defineProps({
    inquiry: { type: Object, default: null },
    options: { type: Object, required: true },
})
const isEdit = !!props.inquiry
const i = props.inquiry ?? {}

const form = useForm({
    student_name: i.student_name ?? '',
    father_name: i.father_name ?? '',
    date_of_birth: i.date_of_birth ?? '',
    gender: i.gender ?? '',
    class_applying: i.class_applying ?? '',
    previous_school: i.previous_school ?? '',
    phone: i.phone ?? '',
    whatsapp: i.whatsapp ?? '',
    email: i.email ?? '',
    address: i.address ?? '',
    source: i.source ?? 'walk-in',
    remarks: i.remarks ?? '',
    follow_up_date: i.follow_up_date ?? '',
})

function submit() {
    if (isEdit) form.put(`/students/inquiry/${props.inquiry.id}`)
    else form.post('/students/inquiry')
}
</script>

<template>
    <AppLayout>
        <Link href="/students/inquiry" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Inquiry
        </Link>
        <h1 class="mt-3 text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ isEdit ? 'Edit Inquiry — ' + inquiry.enquiry_no : 'New Inquiry' }}</h1>
        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Enquiry No. is generated automatically on save.</p>

        <form @submit.prevent="submit" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="mb-1 block text-sm font-medium">Student Name *</label>
                    <input v-model="form.student_name" type="text" :class="inputCls" class="w-full" />
                    <p v-if="form.errors.student_name" class="mt-1 text-xs text-red-600">{{ form.errors.student_name }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Father Name</label>
                    <input v-model="form.father_name" type="text" :class="inputCls" class="w-full" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Date of Birth</label>
                    <input v-model="form.date_of_birth" type="date" :class="inputCls" class="w-full" />
                    <p v-if="form.errors.date_of_birth" class="mt-1 text-xs text-red-600">{{ form.errors.date_of_birth }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Gender</label>
                    <select v-model="form.gender" :class="inputCls" class="w-full">
                        <option value="">Select</option>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Interested Class *</label>
                    <select v-model="form.class_applying" :class="inputCls" class="w-full">
                        <option value="">Select class</option>
                        <option v-for="c in options.classes" :key="c" :value="c">Class {{ c }}</option>
                    </select>
                    <p v-if="form.errors.class_applying" class="mt-1 text-xs text-red-600">{{ form.errors.class_applying }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Previous School</label>
                    <input v-model="form.previous_school" type="text" :class="inputCls" class="w-full" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Phone *</label>
                    <input v-model="form.phone" type="tel" :class="inputCls" class="w-full" />
                    <p v-if="form.errors.phone" class="mt-1 text-xs text-red-600">{{ form.errors.phone }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">WhatsApp</label>
                    <input v-model="form.whatsapp" type="tel" :class="inputCls" class="w-full" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Email</label>
                    <input v-model="form.email" type="email" :class="inputCls" class="w-full" />
                    <p v-if="form.errors.email" class="mt-1 text-xs text-red-600">{{ form.errors.email }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Source *</label>
                    <select v-model="form.source" :class="inputCls" class="w-full">
                        <option v-for="s in options.sources" :key="s" :value="s" class="capitalize">{{ s }}</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium">Address</label>
                    <input v-model="form.address" type="text" :class="inputCls" class="w-full" />
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Follow-up Date</label>
                    <input v-model="form.follow_up_date" type="date" :class="inputCls" class="w-full" />
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium">Remarks</label>
                    <textarea v-model="form.remarks" rows="3" :class="inputCls" class="w-full"></textarea>
                </div>
            </div>
            <div class="mt-4 flex gap-2">
                <button type="submit" :disabled="form.processing" :class="btnPrimary">{{ isEdit ? 'Save Changes' : 'Save Inquiry' }}</button>
                <Link href="/students/inquiry" :class="btnGhost">Cancel</Link>
            </div>
        </form>
    </AppLayout>
</template>
