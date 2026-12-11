<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from './Pagination.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { ArrowLeft, Eye, Pencil, Plus, Trash2 } from 'lucide-vue-next'
import { btnGhost, btnPrimary, cardCls, iconBtnCls, iconBtnDangerCls, inputCls, useBusinessError } from './shared'

const props = defineProps({
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({ classes: [] }) },
    can: { type: Object, default: () => ({}) },
})

const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const classOptions = computed(() => props.options?.classes ?? [])
const staffOptions = computed(() => props.options?.staff ?? [])
function staffLabel(s) {
    const base = [s.name, s.designation].filter(Boolean).join(' — ')
    const code = s.staff_code ? ` (${s.staff_code})` : ''
    const current = s.class_teacher_class ? ` · Class ${s.class_teacher_class}${s.class_teacher_section ? '-' + s.class_teacher_section : ''}` : ''
    return base + code + current
}

const classFilter = ref(props.filters.class ?? '')
watch(classFilter, (v) => {
    router.get('/classes/sections', v ? { class: v } : {}, { preserveState: true, replace: true, preserveScroll: true })
})

// ---- Add section (class teacher picked by name from options.staff) ----
const showAdd = ref(false)
const addForm = useForm({ class: '', section: '', capacity: 40, class_teacher_staff_id: '' })
function submitAdd() {
    businessError.value = ''
    addForm
        .transform((data) => ({
            ...data,
            class_teacher_staff_id: data.class_teacher_staff_id === '' ? null : Number(data.class_teacher_staff_id),
        }))
        .post('/classes/sections', {
            preserveScroll: true,
            onSuccess: () => { showAdd.value = false; addForm.reset() },
        })
}

// ---- Edit section (capacity + class teacher) ----
const editing = ref(null)
const editForm = useForm({ capacity: '', class_teacher_staff_id: '' })
function openEdit(row) {
    editing.value = row
    editForm.capacity = row.capacity
    editForm.class_teacher_staff_id = row.class_teacher_id ?? ''
    editForm.clearErrors()
}
function submitEdit() {
    businessError.value = ''
    editForm
        .transform((data) => ({
            capacity: Number(data.capacity),
            // Always sent: null clears the class teacher.
            class_teacher_staff_id: data.class_teacher_staff_id === '' || data.class_teacher_staff_id === null ? null : Number(data.class_teacher_staff_id),
        }))
        .put(`/classes/sections/${editing.value.id}`, {
            preserveScroll: true,
            onSuccess: () => { editing.value = null },
        })
}

function destroyRow(row) {
    if (confirm(`Delete Section ${row.class}-${row.section}? This cannot be undone.`)) {
        businessError.value = ''
        router.delete(`/classes/sections/${row.id}`, { preserveScroll: true })
    }
}
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>
        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Sections</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Every section with its class teacher, capacity and strength.</p>
            </div>
            <button v-if="canManage" type="button" :class="btnPrimary" @click="showAdd = !showAdd">
                <Plus class="h-4 w-4" /> Add Section
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <!-- Add section form -->
        <form v-if="showAdd && canManage" @submit.prevent="submitAdd" :class="cardCls" class="mt-4 p-4">
            <h2 class="text-base font-semibold">New Section</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium">Class <span class="text-red-500">*</span></label>
                    <select v-model="addForm.class" :class="inputCls" class="w-full" required>
                        <option value="">Select class</option>
                        <option v-for="c in classOptions" :key="c" :value="c">Class {{ c }}</option>
                    </select>
                    <p v-if="addForm.errors.class" class="mt-1 text-xs text-red-600">{{ addForm.errors.class }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Section <span class="text-red-500">*</span></label>
                    <input v-model="addForm.section" type="text" placeholder="e.g. C" :class="inputCls" class="w-full" required />
                    <p v-if="addForm.errors.section" class="mt-1 text-xs text-red-600">{{ addForm.errors.section }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Capacity <span class="text-red-500">*</span></label>
                    <input v-model.number="addForm.capacity" type="number" min="1" max="999" :class="inputCls" class="w-full" required />
                    <p v-if="addForm.errors.capacity" class="mt-1 text-xs text-red-600">{{ addForm.errors.capacity }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Class Teacher (optional)</label>
                    <select v-model="addForm.class_teacher_staff_id" :class="inputCls" class="w-full">
                        <option value="">No class teacher</option>
                        <option v-for="s in staffOptions" :key="s.id" :value="s.id">{{ staffLabel(s) }}</option>
                    </select>
                    <p v-if="addForm.errors.class_teacher_staff_id" class="mt-1 text-xs text-red-600">{{ addForm.errors.class_teacher_staff_id }}</p>
                </div>
            </div>
            <div class="mt-4 flex gap-2">
                <button type="submit" :disabled="addForm.processing" :class="btnPrimary">Save Section</button>
                <button type="button" :class="btnGhost" @click="showAdd = false">Cancel</button>
            </div>
        </form>

        <!-- Edit section form -->
        <form v-if="editing && canManage" @submit.prevent="submitEdit" :class="cardCls" class="mt-4 max-w-xl p-4">
            <h2 class="text-base font-semibold">Edit Section {{ editing.class }}-{{ editing.section }}</h2>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium">Capacity <span class="text-red-500">*</span></label>
                    <input v-model.number="editForm.capacity" type="number" min="1" max="999" :class="inputCls" class="w-full" required />
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">Currently {{ editing.filled }} student(s) enrolled.</p>
                    <p v-if="editForm.errors.capacity" class="mt-1 text-xs text-red-600">{{ editForm.errors.capacity }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">Class Teacher</label>
                    <select v-model="editForm.class_teacher_staff_id" :class="inputCls" class="w-full">
                        <option value="">No class teacher</option>
                        <option v-for="s in staffOptions" :key="s.id" :value="s.id">{{ staffLabel(s) }}</option>
                    </select>
                    <p v-if="editForm.errors.class_teacher_staff_id" class="mt-1 text-xs text-red-600">{{ editForm.errors.class_teacher_staff_id }}</p>
                </div>
            </div>
            <div class="mt-4 flex gap-2">
                <button type="submit" :disabled="editForm.processing" :class="btnPrimary">Save</button>
                <button type="button" :class="btnGhost" @click="editing = null">Cancel</button>
            </div>
        </form>

        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <select v-model="classFilter" :class="inputCls">
                <option value="">All classes</option>
                <option v-for="c in classOptions" :key="c" :value="c">Class {{ c }}</option>
            </select>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.total }} section{{ rows.total === 1 ? '' : 's' }}
                <span v-if="rows.last_page > 1">&bull; page {{ rows.current_page }} of {{ rows.last_page }}</span>
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Class</th>
                        <th class="px-3 py-2 font-semibold">Section</th>
                        <th class="px-3 py-2 font-semibold">Class Teacher</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Capacity</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Filled</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Remaining</th>
                        <th class="px-3 py-2 text-right font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td class="whitespace-nowrap px-3 py-2 font-medium">Class {{ r.class }}</td>
                        <td class="px-3 py-2 font-medium">{{ r.section }}</td>
                        <td class="px-3 py-2">{{ r.class_teacher }}</td>
                        <td class="px-3 py-2">{{ r.capacity }}</td>
                        <td class="px-3 py-2">{{ r.filled }}</td>
                        <td class="px-3 py-2">
                            <span :class="r.remaining === 0 ? 'font-medium text-red-600 dark:text-red-400' : ''">{{ r.remaining }}</span>
                        </td>
                        <td class="px-3 py-2">
                            <span class="flex items-center justify-end gap-1">
                                <Link :href="`/classes/strength/${encodeURIComponent(r.class)}/${encodeURIComponent(r.section)}`" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900" title="View students"><Eye class="h-4 w-4" /></Link>
                                <button v-if="canManage" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" title="Edit section" @click="openEdit(r)"><Pencil class="h-4 w-4" /></button>
                                <button v-if="canManage" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" title="Delete section" @click="destroyRow(r)"><Trash2 class="h-4 w-4" /></button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="7" class="px-4 py-8 text-center text-slate-400">No sections for this class.</td></tr>
                </tbody>
            </table>
        </div>

        <Pagination :links="rows.links" />
    </AppLayout>
</template>
