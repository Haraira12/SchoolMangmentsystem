<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from './Pagination.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { ArrowLeft, ArrowRight, ArrowRightLeft, Search } from 'lucide-vue-next'
import { btnPrimary, cardCls, inputCls, useBusinessError } from './shared'

const props = defineProps({
    students: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    history: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    class_sections: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})

const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()

const search = ref(props.filters.search ?? '')
let timer = null
function onSearchInput() {
    clearTimeout(timer)
    timer = setTimeout(() => {
        router.get('/classes/transfer', search.value ? { search: search.value } : {}, { preserveState: true, replace: true, preserveScroll: true })
    }, 400)
}

// ---- Student picker + transfer form ----
const selectedStudent = ref(null)
const classOptions = computed(() => [...new Set(props.class_sections.map((s) => s.class))])
const toClass = ref('')
const toSection = ref('')
const sectionOptions = computed(() => props.class_sections.filter((s) => s.class === toClass.value))
const target = computed(() => sectionOptions.value.find((s) => s.section === toSection.value) ?? null)
watch(toClass, () => { toSection.value = '' })

const form = useForm({ student_id: null, to_class: '', to_section: '', reason: '' })
const sameSection = computed(() =>
    selectedStudent.value && target.value
    && selectedStudent.value.class === target.value.class
    && selectedStudent.value.section === target.value.section,
)

function pickStudent(row) {
    selectedStudent.value = row
    businessError.value = ''
}

function submit() {
    businessError.value = ''
    if (!selectedStudent.value) {
        businessError.value = 'Please select a student first.'
        return
    }
    if (!target.value) {
        businessError.value = 'Please select the destination class and section.'
        return
    }
    if (sameSection.value) {
        businessError.value = `Student is already in Class ${target.value.class}-${target.value.section}.`
        return
    }
    if (!form.reason.trim()) {
        form.setError('reason', 'A reason is required for the transfer.')
        return
    }
    form.student_id = selectedStudent.value.id
    form.to_class = toClass.value
    form.to_section = toSection.value
    form.post('/classes/transfer', {
        preserveScroll: true,
        onSuccess: () => {
            selectedStudent.value = null
            toClass.value = ''
            toSection.value = ''
            form.reset()
        },
    })
}
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>
        <div class="mt-3">
            <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Transfer Student</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Move a student to another class/section — a reason is required and every transfer is recorded below.</p>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>

        <!-- Transfer form -->
        <form v-if="canManage" @submit.prevent="submit" :class="cardCls" class="mt-4 p-4">
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-52">
                    <label class="mb-1 block text-sm font-medium">Student</label>
                    <p :class="inputCls" class="bg-slate-50 dark:bg-night-page">
                        <template v-if="selectedStudent">
                            <span class="font-medium">{{ selectedStudent.name }}</span>
                            <span class="text-slate-500 dark:text-slate-400"> &middot; {{ selectedStudent.admission_no }}</span>
                        </template>
                        <span v-else class="text-slate-400">Select a student from the list below</span>
                    </p>
                </div>
                <div class="pb-2 text-center">
                    <p class="text-xs uppercase tracking-wide text-slate-400">From</p>
                    <p class="text-sm font-semibold">{{ selectedStudent ? `Class ${selectedStudent.class}-${selectedStudent.section}` : '—' }}</p>
                </div>
                <ArrowRight class="mb-3 h-5 w-5 shrink-0 text-rose-accent dark:text-cyan-accent" />
                <div>
                    <label class="mb-1 block text-sm font-medium">To Class</label>
                    <select v-model="toClass" data-testid="transfer-to-class" :class="inputCls">
                        <option value="">Select class</option>
                        <option v-for="c in classOptions" :key="c" :value="c">Class {{ c }}</option>
                    </select>
                    <p v-if="form.errors.to_class" class="mt-1 text-xs text-red-600">{{ form.errors.to_class }}</p>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium">To Section</label>
                    <select v-model="toSection" data-testid="transfer-to-section" :class="inputCls" :disabled="!toClass">
                        <option value="">Select section</option>
                        <option v-for="s in sectionOptions" :key="s.id" :value="s.section" :data-remaining="s.remaining">
                            {{ s.section }} — {{ s.remaining }} seat(s) left ({{ s.filled }}/{{ s.capacity }})
                        </option>
                    </select>
                    <p v-if="form.errors.to_section" class="mt-1 text-xs text-red-600">{{ form.errors.to_section }}</p>
                </div>
                <p v-if="target" class="pb-2 text-sm" :class="sameSection ? 'font-medium text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'">
                    {{ sameSection ? 'Already in this section' : `${target.remaining} seat(s) remaining` }}
                </p>
            </div>
            <div class="mt-4">
                <label class="mb-1 block text-sm font-medium">Reason <span class="text-red-500">*</span></label>
                <textarea v-model="form.reason" data-testid="transfer-reason" rows="2" placeholder="Why is this student being transferred?" :class="inputCls" class="w-full" required></textarea>
                <p v-if="form.errors.reason" class="mt-1 text-xs text-red-600">{{ form.errors.reason }}</p>
                <p v-if="form.errors.student_id" class="mt-1 text-xs text-red-600">{{ form.errors.student_id }}</p>
            </div>
            <button type="submit" data-testid="transfer-submit" :disabled="form.processing || !selectedStudent || !target" :class="btnPrimary" class="mt-4">
                <ArrowRightLeft class="h-4 w-4" /> Transfer Student
            </button>
        </form>

        <!-- Student picker -->
        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" @input="onSearchInput" type="search" placeholder="Search name, admission no. or roll no.…" :class="inputCls" class="w-full pl-9" />
            </div>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ students.total }} allocated student{{ students.total === 1 ? '' : 's' }}
                <span v-if="students.last_page > 1">&bull; page {{ students.current_page }} of {{ students.last_page }}</span>
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th v-if="canManage" class="w-10 px-3 py-2"></th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Admission No.</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Roll No.</th>
                        <th class="px-3 py-2 font-semibold">Student</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Current Class</th>
                        <th class="px-3 py-2 font-semibold">Guardian</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Guardian Phone</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="r in students.data"
                        :key="r.id"
                        class="border-t border-slate-100 transition dark:border-night-border"
                        :class="[
                            canManage ? 'cursor-pointer hover:bg-rose-50/50 dark:hover:bg-night-page' : '',
                            selectedStudent?.id === r.id ? 'bg-rose-50/70 dark:bg-night-page' : '',
                        ]"
                        @click="canManage && pickStudent(r)"
                    >
                        <td v-if="canManage" class="px-3 py-2">
                            <input
                                type="radio"
                                name="transfer-student"
                                data-testid="transfer-student"
                                :value="r.id"
                                :data-class="r.class"
                                :data-section="r.section"
                                :checked="selectedStudent?.id === r.id"
                                class="h-4 w-4 accent-rose-accent dark:accent-cyan-accent"
                                @change="pickStudent(r)"
                            />
                        </td>
                        <td class="whitespace-nowrap px-3 py-2">{{ r.admission_no ?? '—' }}</td>
                        <td class="px-3 py-2">{{ r.roll_no ?? '—' }}</td>
                        <td class="px-3 py-2 font-medium">{{ r.name }}</td>
                        <td class="whitespace-nowrap px-3 py-2">Class {{ r.class }}-{{ r.section }}</td>
                        <td class="px-3 py-2">{{ r.guardian_name ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ r.guardian_phone ?? '—' }}</td>
                    </tr>
                    <tr v-if="!students.data.length"><td :colspan="canManage ? 7 : 6" class="px-4 py-8 text-center text-slate-400">No allocated students match this search.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="students.links" />

        <!-- Transfer history -->
        <h2 class="mt-8 text-lg font-semibold">Transfer History</h2>
        <div class="mt-3 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm" data-testid="transfer-history">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th class="px-3 py-2 font-semibold">Student</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Admission No.</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">From</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">To</th>
                        <th class="px-3 py-2 font-semibold">Reason</th>
                        <th class="px-3 py-2 font-semibold">Transferred By</th>
                        <th class="min-w-36 whitespace-nowrap px-3 py-2 font-semibold">Date</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="h in history.data" :key="h.id" class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page">
                        <td class="px-3 py-2 font-medium">{{ h.student ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ h.admission_no ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ h.from }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ h.to }}</td>
                        <td class="px-3 py-2">{{ h.reason }}</td>
                        <td class="px-3 py-2">{{ h.transferred_by ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ h.date }}</td>
                    </tr>
                    <tr v-if="!history.data.length"><td colspan="7" class="px-4 py-8 text-center text-slate-400">No transfers yet.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="history.links" />
    </AppLayout>
</template>
