<script setup>
import AppLayout from '../../../Layouts/AppLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import { ArrowLeft } from 'lucide-vue-next'
import { inputCls, btnPrimary, btnGhost } from '../shared'

const props = defineProps({
    student: { type: Object, required: true },
    class_sections: { type: Array, default: () => [] },
    classes: { type: Array, default: () => [] },
})

const form = useForm({
    name: props.student.name ?? '',
    gender: props.student.gender ?? '',
    date_of_birth: props.student.date_of_birth ?? '',
    class: props.student.class ?? '',
    section: props.student.section ?? '',
    guardian_name: props.student.guardian_name ?? '',
    guardian_phone: props.student.guardian_phone ?? '',
    email: props.student.email ?? '',
    address: props.student.address ?? '',
})
const sectionsForClass = computed(() => props.class_sections.filter((cs) => cs.class === form.class).map((cs) => cs.section))
function submit() {
    form.put(`/students/admission/students/${props.student.id}`)
}
</script>

<template>
    <AppLayout>
        <Link :href="`/students/admission/students/${student.id}`" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Profile
        </Link>
        <h1 class="mt-3 text-xl font-semibold text-[#4C0519] dark:text-slate-100">Edit Student — {{ student.admission_no }}</h1>

        <form @submit.prevent="submit" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div><label class="mb-1 block text-sm font-medium">Full Name *</label><input v-model="form.name" type="text" :class="inputCls" class="w-full" /><p v-if="form.errors.name" class="mt-1 text-xs text-red-600">{{ form.errors.name }}</p></div>
                <div><label class="mb-1 block text-sm font-medium">Gender *</label><select v-model="form.gender" :class="inputCls" class="w-full"><option value="male">Male</option><option value="female">Female</option></select></div>
                <div><label class="mb-1 block text-sm font-medium">Date of Birth</label><input v-model="form.date_of_birth" type="date" :class="inputCls" class="w-full" /></div>
                <div><label class="mb-1 block text-sm font-medium">Class *</label><select v-model="form.class" :class="inputCls" class="w-full"><option v-for="c in classes" :key="c" :value="c">Class {{ c }}</option></select><p v-if="form.errors.class" class="mt-1 text-xs text-red-600">{{ form.errors.class }}</p></div>
                <div><label class="mb-1 block text-sm font-medium">Section *</label><select v-model="form.section" :class="inputCls" class="w-full"><option v-for="s in sectionsForClass" :key="s" :value="s">Section {{ s }}</option></select><p v-if="form.errors.section" class="mt-1 text-xs text-red-600">{{ form.errors.section }}</p></div>
                <div><label class="mb-1 block text-sm font-medium">Guardian Name</label><input v-model="form.guardian_name" type="text" :class="inputCls" class="w-full" /></div>
                <div><label class="mb-1 block text-sm font-medium">Guardian Phone</label><input v-model="form.guardian_phone" type="tel" :class="inputCls" class="w-full" /></div>
                <div><label class="mb-1 block text-sm font-medium">Email</label><input v-model="form.email" type="email" :class="inputCls" class="w-full" /></div>
                <div class="sm:col-span-2"><label class="mb-1 block text-sm font-medium">Address</label><input v-model="form.address" type="text" :class="inputCls" class="w-full" /></div>
            </div>
            <div class="mt-4 flex gap-2">
                <button type="submit" :disabled="form.processing" :class="btnPrimary">Save Changes</button>
                <Link :href="`/students/admission/students/${student.id}`" :class="btnGhost">Cancel</Link>
            </div>
        </form>
    </AppLayout>
</template>
