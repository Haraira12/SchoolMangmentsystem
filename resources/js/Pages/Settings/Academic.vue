<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import SettingsModal from './SettingsModal.vue'
import ToggleSwitch from './ToggleSwitch.vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import {
    BookOpen, CalendarDays, ExternalLink, GraduationCap, Info, Layers,
    LayoutGrid, LoaderCircle, Pencil, Plus, Save, Search, Trash2,
} from 'lucide-vue-next'
import {
    badgeCls, btnGhost, btnPrimary, errCls, fmtDate, helpCls, iconBtnCls,
    iconBtnDangerCls, inputCls, labelCls, noticeInfoCls, pageSubCls,
    sectionCls, sectionTitleCls, tableWrapCls, tdCls, thCls, truthy,
    useBusinessError,
} from './shared'

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    classes: { type: Array, default: () => [] },
    sections: { type: Array, default: () => [] },
    subjects: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const s = props.settings ?? {}

const sessionForm = useForm({
    session: s.session ?? '',
    session_start: s.session_start ?? '',
    session_end: s.session_end ?? '',
})
function saveSession() {
    if (!canManage.value) return
    sessionForm.put('/settings/academic', { preserveScroll: true })
}

// ---- Subjects CRUD ----
const subjectSearch = ref('')
const subjectRows = computed(() => {
    const q = subjectSearch.value.trim().toLowerCase()
    if (!q) return props.subjects
    return props.subjects.filter((sub) => String(sub.name ?? '').toLowerCase().includes(q))
})
const subjectForm = useForm({ name: '', is_active: true })
const editingSubject = ref(null)
const subjectModalOpen = ref(false)

function openCreateSubject() {
    editingSubject.value = null
    subjectForm.reset()
    subjectForm.name = ''
    subjectForm.is_active = true
    subjectForm.clearErrors()
    subjectModalOpen.value = true
}
function openEditSubject(subject) {
    editingSubject.value = subject
    subjectForm.clearErrors()
    subjectForm.name = subject.name ?? ''
    subjectForm.is_active = truthy(subject.is_active)
    subjectModalOpen.value = true
}
function submitSubject() {
    const opts = { preserveScroll: true, onSuccess: () => { subjectModalOpen.value = false } }
    const payload = (d) => ({ name: d.name, is_active: d.is_active ? 1 : 0 })
    if (editingSubject.value) subjectForm.transform(payload).put(`/settings/academic/subjects/${editingSubject.value.id}`, opts)
    else subjectForm.transform(payload).post('/settings/academic/subjects', opts)
}
const togglingSubjectId = ref(null)
function toggleSubject(subject) {
    togglingSubjectId.value = subject.id
    router.put(`/settings/academic/subjects/${subject.id}`,
        { name: subject.name, is_active: truthy(subject.is_active) ? 0 : 1 },
        { preserveScroll: true, onFinish: () => { togglingSubjectId.value = null } })
}
function deleteSubject(subject) {
    if (!confirm(`Delete subject "${subject.name}"? Teachers linked to it will lose this subject.`)) return
    router.delete(`/settings/academic/subjects/${subject.id}`, { preserveScroll: true })
}

const totalStudents = computed(() => props.classes.reduce((n, c) => n + (Number(c.students_count) || 0), 0))
const totalCapacity = computed(() => props.sections.reduce((n, sec) => n + (Number(sec.capacity) || 0), 0))
const totalFilled = computed(() => props.sections.reduce((n, sec) => n + (Number(sec.filled) || 0), 0))
</script>

<template>
    <Head title="Academic Settings" />
    <AppLayout>
        <div>
            <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><GraduationCap class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Academic Settings</h1>
            <p :class="pageSubCls">Academic session, classes, sections and subjects for the current campus.</p>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view academic settings, but your role does not allow changing them.</span></p>

        <!-- Session -->
        <section :class="sectionCls" class="mt-4">
            <h2 :class="sectionTitleCls"><CalendarDays class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Academic Session</h2>
            <form class="mt-4 grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="saveSession">
                <div>
                    <label :class="labelCls" for="session">Session</label>
                    <input id="session" v-model="sessionForm.session" type="text" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="2026-27" />
                    <p v-if="sessionForm.errors.session" :class="errCls">{{ sessionForm.errors.session }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="session_start">Session Starts</label>
                    <input id="session_start" v-model="sessionForm.session_start" type="date" :class="inputCls" class="w-full" :disabled="!canManage" />
                    <p v-if="sessionForm.errors.session_start" :class="errCls">{{ sessionForm.errors.session_start }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="session_end">Session Ends</label>
                    <input id="session_end" v-model="sessionForm.session_end" type="date" :class="inputCls" class="w-full" :disabled="!canManage" />
                    <p v-if="sessionForm.errors.session_end" :class="errCls">{{ sessionForm.errors.session_end }}</p>
                </div>
                <div>
                    <button type="submit" :class="btnPrimary" :disabled="!canManage || sessionForm.processing" data-testid="settings-academic-save">
                        <LoaderCircle v-if="sessionForm.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                        {{ sessionForm.processing ? 'Saving…' : 'Save Session' }}
                    </button>
                </div>
            </form>
            <p v-if="s.session_start || s.session_end" :class="helpCls" class="mt-2">
                Current session runs {{ fmtDate(s.session_start) }} to {{ fmtDate(s.session_end) }}.
            </p>
        </section>

        <!-- Classes & sections summary (managed in Class & Section module) -->
        <div class="mt-4 grid items-start gap-5 lg:grid-cols-2">
            <section :class="sectionCls">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 :class="sectionTitleCls"><Layers class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Classes</h2>
                    <Link href="/classes" :class="btnGhost" title="Manage classes in the Class & Section module">
                        Manage Classes <ExternalLink class="h-4 w-4" />
                    </Link>
                </div>
                <p :class="helpCls">{{ classes.length }} class(es) &bull; {{ totalStudents }} admitted student(s). Add, rename or remove classes from Class &amp; Section &rarr; Classes.</p>
                <div class="mt-3 overflow-x-auto">
                    <table class="w-full min-w-[380px] text-left text-sm">
                        <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                            <tr><th :class="thCls">Class</th><th :class="thCls">Sections</th><th :class="thCls">Students</th><th :class="thCls">Capacity</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-night-border">
                            <tr v-for="c in classes" :key="c.name">
                                <td :class="tdCls" class="font-medium">Class {{ c.name }}</td>
                                <td :class="tdCls">{{ c.sections_count ?? 0 }}</td>
                                <td :class="tdCls">{{ c.students_count ?? 0 }}</td>
                                <td :class="tdCls">{{ c.capacity ?? '—' }}</td>
                            </tr>
                            <tr v-if="!classes.length"><td colspan="4" class="px-4 py-8 text-center text-sm text-slate-400">No classes yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <section :class="sectionCls">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 :class="sectionTitleCls"><LayoutGrid class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Sections</h2>
                    <Link href="/classes/sections" :class="btnGhost" title="Manage sections in the Class & Section module">
                        Manage Sections <ExternalLink class="h-4 w-4" />
                    </Link>
                </div>
                <p :class="helpCls">{{ sections.length }} section(s) &bull; {{ totalFilled }} of {{ totalCapacity }} seats filled. Capacities are managed from Class &amp; Section &rarr; Sections.</p>
                <div class="mt-3 max-h-80 overflow-y-auto">
                    <table class="w-full min-w-[380px] text-left text-sm">
                        <thead class="sticky top-0 border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700 print:static">
                            <tr><th :class="thCls">Class-Section</th><th :class="thCls">Capacity</th><th :class="thCls">Filled</th><th :class="thCls">Remaining</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-night-border">
                            <tr v-for="sec in sections" :key="sec.id">
                                <td :class="tdCls" class="font-medium">{{ sec.class }}-{{ sec.section }}</td>
                                <td :class="tdCls">{{ sec.capacity ?? '—' }}</td>
                                <td :class="tdCls">{{ sec.filled ?? 0 }}</td>
                                <td :class="tdCls">
                                    <span :class="badgeCls((sec.remaining ?? 0) > 0 ? 'active' : 'unpaid')">{{ sec.remaining ?? 0 }} seat(s)</span>
                                </td>
                            </tr>
                            <tr v-if="!sections.length"><td colspan="4" class="px-4 py-8 text-center text-sm text-slate-400">No sections yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <!-- Subjects -->
        <section :class="sectionCls" class="mt-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 :class="sectionTitleCls"><BookOpen class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Subjects</h2>
                    <p :class="helpCls">Subjects teachers can be assigned to in Staff profiles. Inactive subjects stay on old records but cannot be newly assigned.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="relative">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input v-model="subjectSearch" type="search" placeholder="Search subjects…" :class="inputCls" class="pl-9" />
                    </div>
                    <button v-if="canManage" type="button" :class="btnPrimary" data-testid="subject-add-btn" @click="openCreateSubject">
                        <Plus class="h-4 w-4" /> Add Subject
                    </button>
                </div>
            </div>

            <div :class="tableWrapCls">
                <table class="w-full min-w-[560px] text-left text-sm">
                    <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                        <tr><th :class="thCls">Subject</th><th :class="thCls">Teachers</th><th :class="thCls">Status</th><th :class="thCls" class="text-right">Actions</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-night-border">
                        <tr v-for="sub in subjectRows" :key="sub.id" class="transition hover:bg-rose-50/50 dark:hover:bg-night-page">
                            <td :class="tdCls" class="font-medium">{{ sub.name }}</td>
                            <td :class="tdCls">{{ sub.staff_count ?? 0 }}</td>
                            <td :class="tdCls">
                                <span :class="badgeCls(truthy(sub.is_active) ? 'active' : 'inactive')">{{ truthy(sub.is_active) ? 'Active' : 'Inactive' }}</span>
                            </td>
                            <td :class="tdCls">
                                <div v-if="canManage" class="flex items-center justify-end gap-1">
                                    <button type="button" :class="iconBtnCls" :disabled="togglingSubjectId === sub.id" :title="truthy(sub.is_active) ? `Deactivate ${sub.name}` : `Activate ${sub.name}`" :aria-label="truthy(sub.is_active) ? `Deactivate ${sub.name}` : `Activate ${sub.name}`" @click="toggleSubject(sub)">
                                        <LoaderCircle v-if="togglingSubjectId === sub.id" class="h-4 w-4 animate-spin" />
                                        <BookOpen v-else class="h-4 w-4" />
                                    </button>
                                    <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" :title="`Edit ${sub.name}`" :aria-label="`Edit ${sub.name}`" @click="openEditSubject(sub)"><Pencil class="h-4 w-4" />
                                    </button>
                                    <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" :title="`Delete ${sub.name}`" :aria-label="`Delete ${sub.name}`" @click="deleteSubject(sub)"><Trash2 class="h-4 w-4" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!subjectRows.length">
                            <td colspan="4" class="px-4 py-10 text-center text-sm text-slate-400">No subjects found.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <SettingsModal
            :show="subjectModalOpen"
            :title="editingSubject ? `Edit Subject — ${editingSubject.name}` : 'Add Subject'"
            @close="subjectModalOpen = false"
        >
            <form id="subject-form" class="space-y-4" @submit.prevent="submitSubject">
                <div>
                    <label :class="labelCls" for="subject_name">Subject Name *</label>
                    <input id="subject_name" v-model="subjectForm.name" type="text" :class="inputCls" class="w-full" placeholder="e.g. Mathematics" />
                    <p v-if="subjectForm.errors.name" :class="errCls">{{ subjectForm.errors.name }}</p>
                </div>
                <ToggleSwitch v-model="subjectForm.is_active" label="Subject is active" description="Inactive subjects cannot be newly assigned to teachers." />
            </form>
            <template #footer>
                <button type="button" :class="btnGhost" @click="subjectModalOpen = false">Cancel</button>
                <button type="submit" form="subject-form" :class="btnPrimary" :disabled="subjectForm.processing">
                    <LoaderCircle v-if="subjectForm.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                    {{ subjectForm.processing ? 'Saving…' : (editingSubject ? 'Save Subject' : 'Add Subject') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>
