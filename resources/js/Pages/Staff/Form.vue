<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { Link, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ArrowLeft, ImagePlus, Plus, Trash2, X } from 'lucide-vue-next'
import { inputCls, btnPrimary, btnGhost } from './shared'

const props = defineProps({
    staff: { type: Object, default: null },
    departments: { type: Array, default: () => [] },
    designations: { type: Array, default: () => [] },
    classSections: { type: Array, default: () => [] },
    subjects: { type: Array, default: () => [] },
    employmentTypes: { type: Array, default: () => [] },
})
const isEdit = !!props.staff
const s = props.staff ?? {}

const degreeLevels = [
    { value: 'matric', label: 'Matric' },
    { value: 'intermediate', label: 'Intermediate' },
    { value: 'diploma', label: 'Diploma' },
    { value: 'bachelor', label: 'Bachelor' },
    { value: 'master', label: 'Master' },
    { value: 'mphil', label: 'MPhil' },
    { value: 'phd', label: 'PhD' },
    { value: 'other', label: 'Other' },
]
const emptyDegree = () => ({ level: '', degree_name: '', university: '', passing_year: '', marks_grade: '' })

const form = useForm({
    name: s.name ?? '',
    father_name: s.father_name ?? '',
    date_of_birth: s.date_of_birth ?? '',
    gender: s.gender ?? '',
    cnic: s.cnic ?? '',
    phone: s.phone ?? '',
    whatsapp: s.whatsapp ?? '',
    email: s.email ?? '',
    address: s.address ?? '',
    emergency_contact: s.emergency_contact ?? '',
    photo: null,
    degrees: (s.degrees ?? []).length ? s.degrees.map((d) => ({ level: d.level ?? '', degree_name: d.degree_name ?? '', university: d.university ?? '', passing_year: d.passing_year ?? '', marks_grade: d.marks_grade ?? '' })) : [emptyDegree()],
    designation: s.designation ?? '',
    department: s.department ?? '',
    joining_date: s.joining_date_raw ?? s.joining_date ?? '',
    employment_type: s.employment_type ?? '',
    status: s.status ?? 'active',
    subjects: [...(s.subjects ?? [])],
    class_teacher_class: s.class_teacher?.class ?? '',
    class_teacher_section: s.class_teacher?.section ?? '',
    classes_taught: [...(s.classes_taught ?? [])],
    cnic_copy: null,
    degree_certificates: [],
    experience_letters: [],
})

const photoPreview = ref(s.photo_url ?? null)
function onPhoto(e) {
    const f = e.target.files?.[0] ?? null
    form.photo = f
    photoPreview.value = f ? URL.createObjectURL(f) : (s.photo_url ?? null)
}
function onDocs(e, field) {
    form[field] = Array.from(e.target.files ?? [])
}

const teacherSections = computed(() => {
    const found = props.classSections.find((c) => String(c.class) === String(form.class_teacher_class))
    return found?.sections ?? []
})
const allClassOptions = computed(() => {
    const out = []
    for (const c of props.classSections) for (const sec of c.sections ?? []) out.push(`${c.class}-${sec}`)
    return out
})
function toggleSubject(sub) {
    const i = form.subjects.indexOf(sub)
    if (i >= 0) form.subjects.splice(i, 1)
    else form.subjects.push(sub)
}
function toggleClassTaught(v) {
    const i = form.classes_taught.indexOf(v)
    if (i >= 0) form.classes_taught.splice(i, 1)
    else form.classes_taught.push(v)
}
function addDegree() { form.degrees.push(emptyDegree()) }
function removeDegree(i) { if (form.degrees.length > 1) form.degrees.splice(i, 1) }

function submit() {
    // Backend expects documents as [{type, file}] rows (type: cnic /
    // degree / experience / other) — build them from the three inputs.
    // (One transform only: a second transform() call would overwrite it.)
    form.transform((data) => {
        const { cnic_copy, degree_certificates, experience_letters, ...rest } = data
        const documents = []
        if (cnic_copy) documents.push({ type: 'cnic', file: cnic_copy })
        for (const f of degree_certificates ?? []) documents.push({ type: 'degree', file: f })
        for (const f of experience_letters ?? []) documents.push({ type: 'experience', file: f })
        return { ...rest, documents, ...(isEdit ? { _method: 'put' } : {}) }
    })
    if (isEdit) form.post(`/staff/${props.staff.id}`, { forceFormData: true })
    else form.post('/staff', { forceFormData: true })
}

const err = (k) => form.errors[k]
</script>

<template>
    <AppLayout>
        <Link href="/staff" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Staff List
        </Link>
        <h1 class="mt-3 text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ isEdit ? 'Edit Staff — ' + (staff.name ?? '') : 'Add Staff' }}</h1>
        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Staff Code is generated automatically on save.</p>

        <form @submit.prevent="submit" class="mt-4 space-y-4">
            <!-- Personal -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Personal Information</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Full Name *</label>
                        <input v-model="form.name" type="text" :class="inputCls" class="w-full" />
                        <p v-if="err('name')" class="mt-1 text-xs text-red-600">{{ err('name') }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Father Name</label>
                        <input v-model="form.father_name" type="text" :class="inputCls" class="w-full" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Date of Birth</label>
                        <input v-model="form.date_of_birth" type="date" :class="inputCls" class="w-full" />
                        <p v-if="err('date_of_birth')" class="mt-1 text-xs text-red-600">{{ err('date_of_birth') }}</p>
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
                        <label class="mb-1 block text-sm font-medium">CNIC</label>
                        <input v-model="form.cnic" type="text" placeholder="35202-1234567-1" :class="inputCls" class="w-full" />
                        <p v-if="err('cnic')" class="mt-1 text-xs text-red-600">{{ err('cnic') }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Phone *</label>
                        <input v-model="form.phone" type="tel" :class="inputCls" class="w-full" />
                        <p v-if="err('phone')" class="mt-1 text-xs text-red-600">{{ err('phone') }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">WhatsApp</label>
                        <input v-model="form.whatsapp" type="tel" :class="inputCls" class="w-full" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Email</label>
                        <input v-model="form.email" type="email" :class="inputCls" class="w-full" />
                        <p v-if="err('email')" class="mt-1 text-xs text-red-600">{{ err('email') }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Emergency Contact</label>
                        <input v-model="form.emergency_contact" type="tel" :class="inputCls" class="w-full" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="mb-1 block text-sm font-medium">Address</label>
                        <input v-model="form.address" type="text" :class="inputCls" class="w-full" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Photo</label>
                        <div class="flex items-center gap-3">
                            <img v-if="photoPreview" :src="photoPreview" alt="" class="h-14 w-14 rounded-full object-cover ring-1 ring-slate-200 dark:ring-night-border" />
                            <span v-else class="flex h-14 w-14 items-center justify-center rounded-full bg-slate-100 text-slate-400 dark:bg-night-page"><ImagePlus class="h-6 w-6" /></span>
                            <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-teal-100 text-teal-700 ring-teal-300 hover:bg-teal-200 hover:text-teal-800 dark:bg-teal-950/40 dark:text-teal-400 dark:ring-teal-900">
                                <ImagePlus class="h-4 w-4" /> {{ photoPreview ? 'Change photo' : 'Upload photo' }}
                                <input type="file" accept="image/*" class="hidden" @change="onPhoto" />
                            </label>
                        </div>
                        <p v-if="err('photo')" class="mt-1 text-xs text-red-600">{{ err('photo') }}</p>
                    </div>
                </div>
            </section>

            <!-- Degree / Qualification -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-semibold">Degree / Qualification</h2>
                    <button type="button" @click="addDegree" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-emerald-100 text-emerald-700 ring-emerald-300 hover:bg-emerald-200 hover:text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-400 dark:ring-emerald-900"><Plus class="h-4 w-4" /> Add More Degree</button>
                </div>
                <div v-for="(d, i) in form.degrees" :key="i" class="mt-4 rounded-lg border border-slate-100 p-4 dark:border-night-border">
                    <div class="flex items-center justify-between">
                        <p class="text-sm font-medium text-slate-500 dark:text-slate-400">Degree {{ i + 1 }}</p>
                        <button v-if="form.degrees.length > 1" type="button" @click="removeDegree(i)" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" title="Remove degree"><Trash2 class="h-4 w-4" /></button>
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <div>
                            <label class="mb-1 block text-sm font-medium">Highest Degree / Level</label>
                            <select v-model="d.level" :class="inputCls" class="w-full">
                                <option value="">Select level</option>
                                <option v-for="l in degreeLevels" :key="l.value" :value="l.value">{{ l.label }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">Degree Name</label>
                            <input v-model="d.degree_name" type="text" placeholder="e.g. BSc Mathematics" :class="inputCls" class="w-full" />
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">University / Board</label>
                            <input v-model="d.university" type="text" :class="inputCls" class="w-full" />
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">Passing Year</label>
                            <input v-model="d.passing_year" type="number" min="1950" max="2100" placeholder="2020" :class="inputCls" class="w-full" />
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium">Marks / Grade</label>
                            <input v-model="d.marks_grade" type="text" placeholder="e.g. 78% / A / 3.5 CGPA" :class="inputCls" class="w-full" />
                        </div>
                    </div>
                </div>
            </section>

            <!-- Job -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Job Details</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Designation *</label>
                        <input v-if="!designations.length" v-model="form.designation" type="text" :class="inputCls" class="w-full" />
                        <select v-else v-model="form.designation" :class="inputCls" class="w-full">
                            <option value="">Select designation</option>
                            <option v-for="d in designations" :key="d" :value="d">{{ d }}</option>
                        </select>
                        <p v-if="err('designation')" class="mt-1 text-xs text-red-600">{{ err('designation') }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Department *</label>
                        <select v-model="form.department" :class="inputCls" class="w-full">
                            <option value="">Select department</option>
                            <option v-for="d in departments" :key="d.value ?? d" :value="d.value ?? d">{{ d.label ?? d }}</option>
                        </select>
                        <p v-if="err('department')" class="mt-1 text-xs text-red-600">{{ err('department') }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Joining Date *</label>
                        <input v-model="form.joining_date" type="date" :class="inputCls" class="w-full" />
                        <p v-if="err('joining_date')" class="mt-1 text-xs text-red-600">{{ err('joining_date') }}</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Employment Type</label>
                        <select v-model="form.employment_type" :class="inputCls" class="w-full">
                            <option value="">Select</option>
                            <option v-for="t in employmentTypes" :key="t.value ?? t" :value="t.value ?? t">{{ t.label ?? t }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Status</label>
                        <select v-model="form.status" :class="inputCls" class="w-full">
                            <option value="active">Active</option>
                            <option value="on_leave">On Leave</option>
                            <option value="left">Left</option>
                        </select>
                    </div>
                </div>
            </section>

            <!-- Teaching assignment -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Teaching Assignment</h2>
                <div class="mt-4">
                    <p class="mb-2 text-sm font-medium">Subjects</p>
                    <div v-if="subjects.length" class="flex flex-wrap gap-2">
                        <button v-for="sub in subjects" :key="sub" type="button" @click="toggleSubject(sub)" :class="['rounded-full px-3 py-1.5 text-sm transition ring-1', form.subjects.includes(sub) ? 'bg-rose-accent font-medium text-white ring-rose-accent dark:bg-cyan-accent dark:text-night dark:ring-cyan-accent' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50 dark:bg-night-page dark:text-slate-300 dark:ring-night-border']">{{ sub }}</button>
                    </div>
                    <p v-else class="text-sm text-slate-400">No subjects configured yet.</p>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-sm font-medium">Class Teacher — Class</label>
                        <select v-model="form.class_teacher_class" :class="inputCls" class="w-full">
                            <option value="">Not a class teacher</option>
                            <option v-for="c in classSections" :key="c.class" :value="c.class">Class {{ c.class }}</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Class Teacher — Section</label>
                        <select v-model="form.class_teacher_section" :disabled="!form.class_teacher_class" :class="inputCls" class="w-full">
                            <option value="">Select section</option>
                            <option v-for="sec in teacherSections" :key="sec" :value="sec">{{ sec }}</option>
                        </select>
                    </div>
                </div>
                <div class="mt-4">
                    <p class="mb-2 text-sm font-medium">Classes Taught</p>
                    <div v-if="allClassOptions.length" class="flex flex-wrap gap-2">
                        <button v-for="c in allClassOptions" :key="c" type="button" @click="toggleClassTaught(c)" :class="['rounded-full px-3 py-1.5 text-sm transition ring-1', form.classes_taught.includes(c) ? 'bg-rose-accent font-medium text-white ring-rose-accent dark:bg-cyan-accent dark:text-night dark:ring-cyan-accent' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50 dark:bg-night-page dark:text-slate-300 dark:ring-night-border']">Class {{ c }}</button>
                    </div>
                    <p v-else class="text-sm text-slate-400">No classes configured yet.</p>
                </div>
            </section>

            <!-- Documents -->
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
                <h2 class="text-base font-semibold">Documents</h2>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">PDF, JPG or PNG only.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-sm font-medium">CNIC Copy</label>
                        <input type="file" accept=".pdf,.jpg,.jpeg,.png" :class="inputCls" class="w-full" @change="onDocs($event, 'cnic_copy')" />
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Degree Certificates</label>
                        <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png" :class="inputCls" class="w-full" @change="onDocs($event, 'degree_certificates')" />
                        <p v-if="form.degree_certificates.length" class="mt-1 text-xs text-slate-500">{{ form.degree_certificates.length }} file(s) selected</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium">Experience Letters</label>
                        <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png" :class="inputCls" class="w-full" @change="onDocs($event, 'experience_letters')" />
                        <p v-if="form.experience_letters.length" class="mt-1 text-xs text-slate-500">{{ form.experience_letters.length }} file(s) selected</p>
                    </div>
                </div>
                <div v-if="isEdit && (s.documents ?? []).length" class="mt-4">
                    <p class="text-sm font-medium">Already uploaded</p>
                    <ul class="mt-1 space-y-1 text-sm text-slate-500 dark:text-slate-400">
                        <li v-for="d in s.documents" :key="d.id">{{ d.type_label ?? d.type }} — {{ d.original_name }}</li>
                    </ul>
                </div>
            </section>

            <div class="flex gap-2 pb-4">
                <button type="submit" :disabled="form.processing" :class="btnPrimary">{{ isEdit ? 'Save Changes' : 'Save Staff' }}</button>
                <Link :href="isEdit ? `/staff/${staff.id}` : '/staff'" :class="btnGhost">Cancel</Link>
            </div>
        </form>
    </AppLayout>
</template>
