<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { ArrowLeft, Download, Pencil, Trash2, X } from 'lucide-vue-next'
import { btnGhost, staffStatusBadge, attendanceBadge, fmtDate, initials } from './shared'

const props = defineProps({
    staff: { type: Object, required: true },
    attendance_summary: { type: Object, default: null },
    attendance_history: { type: Array, default: null },
    history: { type: Array, default: null },
    can: { type: Object, default: () => ({}) },
})

const canManage = computed(() => props.can?.manage ?? true)
const st = computed(() => props.staff ?? {})
const degrees = computed(() => st.value.degrees ?? [])
const documents = computed(() => st.value.documents ?? [])
// Backend sends attendance + history as top-level props (not nested in
// staff); fall back to nested values if a future backend nests them.
const allAttendance = computed(() => props.attendance_history ?? st.value.attendance_history ?? [])
const allHistory = computed(() => props.history ?? st.value.history ?? [])
const history = computed(() => allHistory.value)

const initialTab = new URLSearchParams(window.location.search).get('tab')
const tab = ref(['personal', 'qualification', 'job', 'documents', 'attendance', 'history'].includes(initialTab) ? initialTab : 'personal')
const tabs = [
    { key: 'personal', label: 'Personal' },
    { key: 'qualification', label: 'Qualification' },
    { key: 'job', label: 'Job & Teaching' },
    { key: 'documents', label: 'Documents' },
    { key: 'attendance', label: 'Attendance' },
    { key: 'history', label: 'History' },
]

const monthFilter = ref((props.attendance_summary ?? st.value.attendance_summary ?? {}).month ?? new Date().toISOString().slice(0, 7))
// Backend show() accepts ?month=YYYY-MM and returns that month's summary
// + history, so changing the picker refetches just those two props
// (partial reload, scroll + tab state preserved).
const attendanceHistory = computed(() => allAttendance.value)
const attendanceSummary = computed(() => props.attendance_summary ?? st.value.attendance_summary ?? { month: monthFilter.value, present: 0, absent: 0, leave: 0, late: 0, total_days: 0 })
watch(monthFilter, (month) => {
    if (!month || month === (props.attendance_summary ?? {}).month) return
    router.get(`/staff/${st.value.id}`, { month, tab: 'attendance' }, {
        preserveScroll: true,
        preserveState: true,
        replace: true,
        only: ['attendance_summary', 'attendance_history'],
    })
})

const showCancel = ref(false)
const cancelForm = useForm({ reason: '' })
function cancelStaff() {
    cancelForm.post(`/staff/${st.value.id}/cancel`, { preserveScroll: true })
}
function destroyRow() {
    if (confirm(`Delete staff member ${st.value.name}? This cannot be undone.`)) router.delete(`/staff/${st.value.id}`)
}

const personal = computed(() => [
    ['Full Name', st.value.name],
    ['Father Name', st.value.father_name],
    ['Date of Birth', fmtDate(st.value.date_of_birth)],
    ['Gender', st.value.gender],
    ['CNIC', st.value.cnic],
    ['Phone', st.value.phone],
    ['WhatsApp', st.value.whatsapp],
    ['Email', st.value.email],
    ['Address', st.value.address],
    ['Emergency Contact', st.value.emergency_contact],
])
const job = computed(() => [
    ['Staff Code', st.value.staff_code],
    ['Designation', st.value.designation],
    ['Department', st.value.department_label ?? st.value.department],
    ['Joining Date', st.value.joining_date],
    ['Employment Type', st.value.employment_type_label ?? st.value.employment_type],
    ['Status', st.value.status_label ?? st.value.status],
    ['Class Teacher', st.value.class_teacher ? `Class ${st.value.class_teacher.class}-${st.value.class_teacher.section}` : null],
    ['Subjects', (st.value.subjects ?? []).join(', ') || null],
    ['Classes Taught', (st.value.classes_taught ?? []).map((c) => 'Class ' + c).join(', ') || null],
])
</script>

<template>
    <AppLayout>
        <Link href="/staff" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Staff List
        </Link>

        <div class="mt-3 flex flex-wrap items-start justify-between gap-3">
            <div class="flex items-start gap-3">
                <img v-if="st.photo_url" :src="st.photo_url" alt="" class="h-16 w-16 shrink-0 rounded-full object-cover ring-2 ring-rose-accent/30" />
                <span v-else class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-rose-accent text-xl font-bold uppercase text-white dark:bg-cyan-accent dark:text-night">{{ initials(st.name) }}</span>
                <div>
                    <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">{{ st.name }} <span class="text-base font-normal text-slate-400">{{ st.staff_code }}</span></h1>
                    <p class="mt-1 flex flex-wrap items-center gap-2 text-sm">
                        <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="staffStatusBadge(st.status)">{{ st.status_label ?? (st.status ?? '').replace('_', ' ') }}</span>
                        <span class="text-slate-500 dark:text-slate-400">{{ st.designation }} &bull; {{ st.department_label ?? st.department }} &bull; {{ st.phone }}</span>
                    </p>
                    <p v-if="st.cancel_reason" class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                        Deactivated — reason: {{ st.cancel_reason }}
                    </p>
                </div>
            </div>
            <div v-if="canManage" class="flex flex-wrap gap-2">
                <Link :href="`/staff/${st.id}/edit`" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900"><Pencil class="h-4 w-4" /> Edit</Link>
                <button v-if="st.status === 'active'" @click="showCancel = !showCancel" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900"><X class="h-4 w-4" /> Cancel / Deactivate</button>
                <button @click="destroyRow" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900"><Trash2 class="h-4 w-4" /> Delete</button>
            </div>
        </div>

        <form v-if="showCancel" @submit.prevent="cancelStaff" class="mt-3 max-w-xl rounded-xl border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/30">
            <label class="mb-1 block text-sm font-medium text-red-800 dark:text-red-300">Deactivation reason (required)</label>
            <textarea v-model="cancelForm.reason" rows="2" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none dark:border-night-border dark:bg-night-page"></textarea>
            <p v-if="cancelForm.errors.reason" class="mt-1 text-xs text-red-600">{{ cancelForm.errors.reason }}</p>
            <button type="submit" :disabled="cancelForm.processing" class="mt-3 inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700">Confirm Deactivate</button>
        </form>

        <div class="mt-4 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-night-border">
            <button v-for="t in tabs" :key="t.key" @click="tab = t.key" :class="['shrink-0 rounded-t-lg px-4 py-2 text-sm font-medium transition', tab === t.key ? 'border-b-2 border-rose-accent text-rose-accent dark:border-cyan-accent dark:text-cyan-accent' : 'text-slate-500 hover:text-slate-800 dark:text-slate-400']">{{ t.label }}</button>
        </div>

        <div v-if="tab === 'personal'" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="[label, value] in personal" :key="label">
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-400">{{ label }}</dt>
                    <dd class="mt-0.5 text-sm">{{ value ?? '—' }}</dd>
                </div>
            </dl>
        </div>

        <div v-if="tab === 'qualification'" class="mt-4 rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Level</th>
                        <th class="px-3 py-2 font-semibold">Degree</th>
                        <th class="px-3 py-2 font-semibold">University / Board</th>
                        <th class="px-3 py-2 font-semibold">Passing Year</th>
                        <th class="px-3 py-2 font-semibold">Marks / Grade</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="d in degrees" :key="d.id ?? d.degree_name" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2 capitalize">{{ d.level ?? '—' }}</td>
                        <td class="px-3 py-2 font-medium">{{ d.degree_name ?? '—' }}</td>
                        <td class="px-3 py-2">{{ d.university ?? '—' }}</td>
                        <td class="px-3 py-2">{{ d.passing_year ?? '—' }}</td>
                        <td class="px-3 py-2">{{ d.marks_grade ?? '—' }}</td>
                    </tr>
                    <tr v-if="!degrees.length"><td colspan="5" class="px-4 py-8 text-center text-slate-400">No qualifications recorded.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="tab === 'job'" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <dl class="grid gap-x-8 gap-y-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="[label, value] in job" :key="label">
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
                        <th class="px-3 py-2 font-semibold">File</th>
                        <th class="px-3 py-2 font-semibold">Size</th>
                        <th class="px-3 py-2 text-right font-semibold">Download</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="d in documents" :key="d.id" class="border-t border-slate-100 dark:border-night-border">
                        <td class="px-3 py-2 capitalize">{{ d.type_label ?? d.type }}</td>
                        <td class="px-3 py-2">{{ d.original_name ?? '—' }}</td>
                        <td class="px-3 py-2">{{ d.size ?? '—' }}</td>
                        <td class="px-3 py-2 text-right">
                            <a v-if="d.download_url" :href="d.download_url" class="inline-flex rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-teal-100 text-teal-700 ring-teal-300 hover:bg-teal-200 hover:text-teal-800 dark:bg-teal-950/40 dark:text-teal-400 dark:ring-teal-900" title="Download"><Download class="h-4 w-4" /></a>
                            <span v-else class="text-slate-400">—</span>
                        </td>
                    </tr>
                    <tr v-if="!documents.length"><td colspan="4" class="px-4 py-8 text-center text-slate-400">No documents uploaded.</td></tr>
                </tbody>
            </table>
        </div>

        <div v-if="tab === 'attendance'" class="mt-4 space-y-4">
            <div class="flex flex-wrap items-center gap-2">
                <label class="text-sm font-medium">Month</label>
                <input v-model="monthFilter" type="month" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent" />
                <span class="text-sm text-slate-500 dark:text-slate-400">{{ attendanceSummary.month ?? monthFilter }}</span>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-emerald-600">{{ attendanceSummary.present ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Present</p></div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-red-600">{{ attendanceSummary.absent ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Absent</p></div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-amber-600">{{ attendanceSummary.leave ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Leave</p></div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold text-violet-600">{{ attendanceSummary.late ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Late</p></div>
                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card"><p class="text-xl font-bold">{{ attendanceSummary.total_days ?? 0 }}</p><p class="text-xs text-slate-500 dark:text-slate-400">Total Days</p></div>
            </div>
            <div class="rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
                <table class="w-full text-sm">
                    <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                        <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                            <th class="px-3 py-2 font-semibold">Date</th>
                            <th class="px-3 py-2 font-semibold">Status</th>
                            <th class="px-3 py-2 font-semibold">Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in attendanceHistory" :key="a.date" class="border-t border-slate-100 dark:border-night-border">
                            <td class="whitespace-nowrap px-3 py-2">{{ a.date_label ?? fmtDate(a.date) }}</td>
                            <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="attendanceBadge(a.status)">{{ a.status }}</span></td>
                            <td class="px-3 py-2">{{ a.remarks ?? '—' }}</td>
                        </tr>
                        <tr v-if="!attendanceHistory.length"><td colspan="3" class="px-4 py-8 text-center text-slate-400">No attendance records for this month.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="tab === 'history'" class="mt-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <ul v-if="history.length" class="space-y-3">
                <li v-for="h in history" :key="h.id ?? h.created_at" class="flex items-start gap-3 border-b border-slate-100 pb-3 last:border-0 dark:border-night-border">
                    <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-accent"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm">{{ h.description }}</span>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">{{ h.user_name ?? h.user ?? 'System' }} &bull; {{ h.created_at ?? h.time }}</span>
                    </span>
                </li>
            </ul>
            <p v-else class="py-6 text-center text-sm text-slate-400">No history yet.</p>
        </div>
    </AppLayout>
</template>
