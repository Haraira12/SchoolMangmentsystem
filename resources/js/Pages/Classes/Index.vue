<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from './Pagination.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ArrowLeft, Eye, Pencil, Plus, Search, Trash2, X } from 'lucide-vue-next'
import { btnGhost, btnPrimary, cardCls, iconBtnCls, iconBtnDangerCls, inputCls, useBusinessError } from './shared'

const props = defineProps({
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})

const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()

const search = ref(props.filters.search ?? '')
let timer = null
function onSearchInput() {
    clearTimeout(timer)
    timer = setTimeout(() => {
        router.get('/classes', search.value ? { search: search.value } : {}, { preserveState: true, replace: true, preserveScroll: true })
    }, 400)
}

// ---- Add class (with its first sections) ----
const showAdd = ref(false)
const addForm = useForm({
    class: '',
    sections: [{ section: 'A', capacity: 40 }],
})
function addSectionRow() {
    addForm.sections.push({ section: '', capacity: 40 })
}
function removeSectionRow(i) {
    if (addForm.sections.length > 1) addForm.sections.splice(i, 1)
}
function submitAdd() {
    businessError.value = ''
    addForm.post('/classes', {
        preserveScroll: true,
        onSuccess: () => {
            showAdd.value = false
            addForm.reset()
            addForm.sections = [{ section: 'A', capacity: 40 }]
        },
    })
}

// ---- Rename class ----
const renaming = ref(null)
const renameForm = useForm({ class: '' })
function openRename(row) {
    renaming.value = row
    renameForm.class = row.class
    renameForm.clearErrors()
}
function submitRename() {
    businessError.value = ''
    renameForm.put(`/classes/${encodeURIComponent(renaming.value.class)}`, {
        preserveScroll: true,
        onSuccess: () => { renaming.value = null },
    })
}

function destroyRow(row) {
    if (confirm(`Delete Class ${row.class} and all its sections? This cannot be undone.`)) {
        businessError.value = ''
        router.delete(`/classes/${encodeURIComponent(row.class)}`, { preserveScroll: true })
    }
}

const sectionError = (i, field) => addForm.errors[`sections.${i}.${field}`]
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-medium text-slate-500 transition hover:text-rose-accent dark:text-slate-400">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>
        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold">Classes</h1>
                <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Every class of this branch with its sections, students and capacity.</p>
            </div>
            <button v-if="canManage" type="button" :class="btnPrimary" @click="showAdd = !showAdd">
                <Plus class="h-4 w-4" /> Add Class
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <!-- Add class form -->
        <form v-if="showAdd && canManage" @submit.prevent="submitAdd" :class="cardCls" class="mt-4 max-w-2xl p-5">
            <h2 class="text-base font-semibold">New Class</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-sm font-medium">Class Name <span class="text-red-500">*</span></label>
                    <input v-model="addForm.class" type="text" placeholder="e.g. 6" :class="inputCls" class="w-full" required />
                    <p v-if="addForm.errors.class" class="mt-1 text-xs text-red-600">{{ addForm.errors.class }}</p>
                </div>
            </div>
            <p class="mt-4 text-sm font-medium">Sections <span class="text-red-500">*</span></p>
            <div v-for="(s, i) in addForm.sections" :key="i" class="mt-2 flex flex-wrap items-start gap-2">
                <div>
                    <input v-model="s.section" type="text" placeholder="Section (e.g. A)" :class="inputCls" class="w-36" required />
                    <p v-if="sectionError(i, 'section')" class="mt-1 text-xs text-red-600">{{ sectionError(i, 'section') }}</p>
                </div>
                <div>
                    <input v-model.number="s.capacity" type="number" min="1" max="999" placeholder="Capacity" :class="inputCls" class="w-32" required />
                    <p v-if="sectionError(i, 'capacity')" class="mt-1 text-xs text-red-600">{{ sectionError(i, 'capacity') }}</p>
                </div>
                <button v-if="addForm.sections.length > 1" type="button" :class="iconBtnDangerCls" title="Remove section" @click="removeSectionRow(i)"><X class="h-4 w-4" /></button>
            </div>
            <p v-if="addForm.errors.sections" class="mt-1 text-xs text-red-600">{{ addForm.errors.sections }}</p>
            <button type="button" :class="btnGhost" class="mt-3" @click="addSectionRow"><Plus class="h-4 w-4" /> Add Section</button>
            <div class="mt-5 flex gap-2">
                <button type="submit" :disabled="addForm.processing" :class="btnPrimary">Save Class</button>
                <button type="button" :class="btnGhost" @click="showAdd = false">Cancel</button>
            </div>
        </form>

        <!-- Rename form -->
        <form v-if="renaming && canManage" @submit.prevent="submitRename" :class="cardCls" class="mt-4 max-w-xl p-5">
            <h2 class="text-base font-semibold">Rename Class {{ renaming.class }}</h2>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Its sections and students move to the new name together.</p>
            <div class="mt-4">
                <label class="mb-1 block text-sm font-medium">New Class Name <span class="text-red-500">*</span></label>
                <input v-model="renameForm.class" type="text" :class="inputCls" class="w-full" required />
                <p v-if="renameForm.errors.class" class="mt-1 text-xs text-red-600">{{ renameForm.errors.class }}</p>
            </div>
            <div class="mt-5 flex gap-2">
                <button type="submit" :disabled="renameForm.processing" :class="btnPrimary">Save</button>
                <button type="button" :class="btnGhost" @click="renaming = null">Cancel</button>
            </div>
        </form>

        <div class="mt-5 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" @input="onSearchInput" type="search" placeholder="Search class…" :class="inputCls" class="w-full pl-9" />
            </div>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.total }} class{{ rows.total === 1 ? '' : 'es' }}
                <span v-if="rows.last_page > 1">&bull; page {{ rows.current_page }} of {{ rows.last_page }}</span>
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-400 dark:border-night-border">
                        <th class="px-4 py-3 font-medium">Class</th>
                        <th class="px-4 py-3 font-medium">Sections</th>
                        <th class="whitespace-nowrap px-4 py-3 font-medium">Section Count</th>
                        <th class="whitespace-nowrap px-4 py-3 font-medium">Students</th>
                        <th class="whitespace-nowrap px-4 py-3 font-medium">Total Capacity</th>
                        <th class="px-4 py-3 text-right font-medium">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="r in rows.data" :key="r.class" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td class="whitespace-nowrap px-4 py-2.5 font-medium">Class {{ r.class }}</td>
                        <td class="px-4 py-2.5">
                            <span class="flex flex-wrap gap-1.5">
                                <Link
                                    v-for="s in r.sections"
                                    :key="s.id"
                                    :href="`/classes/strength/${encodeURIComponent(r.class)}/${encodeURIComponent(s.section)}`"
                                    class="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-accent-dark ring-1 ring-rose-200 transition hover:bg-rose-100 dark:bg-night-page dark:text-cyan-accent dark:ring-night-border"
                                    :title="`Class ${r.class}-${s.section} · Class Teacher: ${s.class_teacher}`"
                                >{{ s.section }} &middot; {{ s.filled }}/{{ s.capacity }}</Link>
                                <span v-if="!r.sections.length" class="text-slate-400">—</span>
                            </span>
                        </td>
                        <td class="px-4 py-2.5">{{ r.section_count }}</td>
                        <td class="px-4 py-2.5">{{ r.total_students }}</td>
                        <td class="px-4 py-2.5">{{ r.total_capacity }}</td>
                        <td class="px-4 py-2.5">
                            <span class="flex items-center justify-end gap-1">
                                <Link :href="`/classes/sections?class=${encodeURIComponent(r.class)}`" :class="iconBtnCls" title="View sections"><Eye class="h-4 w-4" /></Link>
                                <button v-if="canManage" type="button" :class="iconBtnCls" title="Rename class" @click="openRename(r)"><Pencil class="h-4 w-4" /></button>
                                <button v-if="canManage" type="button" :class="iconBtnDangerCls" title="Delete class" @click="destroyRow(r)"><Trash2 class="h-4 w-4" /></button>
                            </span>
                        </td>
                    </tr>
                    <tr v-if="!rows.data.length"><td colspan="6" class="px-4 py-8 text-center text-slate-400">No classes match this search.</td></tr>
                </tbody>
            </table>
        </div>

        <Pagination :links="rows.links" />
    </AppLayout>
</template>
