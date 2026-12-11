<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import Pagination from './Pagination.vue'
import { Link, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { ArrowLeft, Search, UserCheck } from 'lucide-vue-next'
import { btnPrimary, cardCls, inputCls, statusBadge, useBusinessError } from './shared'

const props = defineProps({
    rows: { type: Object, default: () => ({ data: [], total: 0, links: [], current_page: 1, last_page: 1 }) },
    filters: { type: Object, default: () => ({}) },
    counts: { type: Object, default: () => ({ unallocated: 0, allocated: 0 }) },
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
        router.get('/classes/allocate', search.value ? { search: search.value } : {}, { preserveState: true, replace: true, preserveScroll: true })
    }, 400)
}

// ---- Target class/section picker (with live remaining seats) ----
const classOptions = computed(() => [...new Set(props.class_sections.map((s) => s.class))])
const targetClass = ref('')
const targetSection = ref('')
const sectionOptions = computed(() => props.class_sections.filter((s) => s.class === targetClass.value))
const target = computed(() => sectionOptions.value.find((s) => s.section === targetSection.value) ?? null)
watch(targetClass, () => { targetSection.value = '' })

// ---- Bulk selection ----
const selected = ref([])
const pageIds = computed(() => props.rows.data.map((r) => r.id))
const allPageSelected = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => selected.value.includes(id)))
function toggleAll(e) {
    selected.value = e.target.checked
        ? [...new Set([...selected.value, ...pageIds.value])]
        : selected.value.filter((id) => !pageIds.value.includes(id))
}
function toggleOne(id, e) {
    selected.value = e.target.checked ? [...selected.value, id] : selected.value.filter((x) => x !== id)
}

const form = useForm({ class: '', section: '', student_ids: [] })
const overCapacity = computed(() => target.value !== null && selected.value.length > target.value.remaining)

function submit() {
    businessError.value = ''
    if (!target.value) {
        businessError.value = 'Please select a class and section first.'
        return
    }
    if (!selected.value.length) {
        businessError.value = 'Please select at least one student to allocate.'
        return
    }
    if (overCapacity.value) {
        businessError.value = `Section ${target.value.class}-${target.value.section} has only ${target.value.remaining} seat(s) left — ${selected.value.length} student(s) selected.`
        return
    }
    form.class = targetClass.value
    form.section = targetSection.value
    form.student_ids = [...selected.value]
    form.post('/classes/allocate', {
        preserveScroll: true,
        onSuccess: () => { selected.value = [] },
    })
}
</script>

<template>
    <AppLayout>
        <Link href="/dashboard" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300">
            <ArrowLeft class="h-4 w-4" /> Back to Dashboard
        </Link>
        <div class="mt-3">
            <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Allocate Students</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Admitted students without a class/section — select them and allocate in bulk.</p>
        </div>

        <div class="mt-4 grid grid-cols-2 gap-3 sm:max-w-md">
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold text-amber-600">{{ counts.unallocated }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Unallocated</p>
            </div>
            <div :class="cardCls" class="p-4">
                <p class="text-xl font-bold text-emerald-600">{{ counts.allocated }}</p>
                <p class="text-xs text-slate-500 dark:text-slate-400">Allocated</p>
            </div>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm font-medium text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-for="(msg, key) in form.errors" :key="key" class="mt-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ msg }}</p>

        <!-- Target picker + allocate action -->
        <div v-if="canManage" :class="cardCls" class="mt-4 flex flex-wrap items-end gap-3 p-4">
            <div>
                <label class="mb-1 block text-sm font-medium">Allocate to Class</label>
                <select v-model="targetClass" data-testid="allocate-class" :class="inputCls">
                    <option value="">Select class</option>
                    <option v-for="c in classOptions" :key="c" :value="c">Class {{ c }}</option>
                </select>
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Section</label>
                <select v-model="targetSection" data-testid="allocate-section" :class="inputCls" :disabled="!targetClass">
                    <option value="">Select section</option>
                    <option v-for="s in sectionOptions" :key="s.id" :value="s.section" :data-remaining="s.remaining">
                        {{ s.section }} — {{ s.remaining }} seat(s) left ({{ s.filled }}/{{ s.capacity }})
                    </option>
                </select>
            </div>
            <p class="pb-2 text-sm text-slate-500 dark:text-slate-400">
                <span class="font-semibold text-slate-700 dark:text-slate-200">{{ selected.length }}</span> student(s) selected
                <span v-if="target">&bull; <span :class="overCapacity ? 'font-semibold text-red-600 dark:text-red-400' : ''">{{ target.remaining }} seat(s) remaining</span> in {{ target.class }}-{{ target.section }}</span>
            </p>
            <button type="button" data-testid="allocate-submit" :disabled="form.processing || !selected.length || !target" :class="btnPrimary" class="ml-auto" @click="submit">
                <UserCheck class="h-4 w-4" /> Allocate Selected
            </button>
        </div>

        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-52 flex-1">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" @input="onSearchInput" type="search" placeholder="Search name or admission no.…" :class="inputCls" class="w-full pl-9" />
            </div>
            <span class="ml-auto text-xs text-slate-500 dark:text-slate-400">
                {{ rows.total }} unallocated student{{ rows.total === 1 ? '' : 's' }}
                <span v-if="rows.last_page > 1">&bull; page {{ rows.current_page }} of {{ rows.last_page }}</span>
            </span>
        </div>

        <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card">
            <table class="w-full text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-rose-800 dark:border-night-border dark:text-rose-300">
                        <th v-if="canManage" class="w-10 px-3 py-2">
                            <input type="checkbox" :checked="allPageSelected" class="h-4 w-4 rounded border-slate-300 accent-rose-accent dark:accent-cyan-accent" title="Select all on this page" @change="toggleAll" />
                        </th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Admission No.</th>
                        <th class="px-3 py-2 font-semibold">Student</th>
                        <th class="px-3 py-2 font-semibold">Gender</th>
                        <th class="px-3 py-2 font-semibold">Guardian</th>
                        <th class="whitespace-nowrap px-3 py-2 font-semibold">Guardian Phone</th>
                        <th class="min-w-28 whitespace-nowrap px-3 py-2 font-semibold">Admission Date</th>
                        <th class="px-3 py-2 font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="r in rows.data"
                        :key="r.id"
                        class="border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page"
                        :class="selected.includes(r.id) ? 'bg-rose-50/70 dark:bg-night-page' : ''"
                    >
                        <td v-if="canManage" class="px-3 py-2">
                            <input
                                type="checkbox"
                                data-testid="allocate-student"
                                :value="r.id"
                                :checked="selected.includes(r.id)"
                                class="h-4 w-4 rounded border-slate-300 accent-rose-accent dark:accent-cyan-accent"
                                @change="toggleOne(r.id, $event)"
                            />
                        </td>
                        <td class="whitespace-nowrap px-3 py-2">{{ r.admission_no ?? '—' }}</td>
                        <td class="px-3 py-2 font-medium">{{ r.name }}</td>
                        <td class="px-3 py-2 capitalize">{{ r.gender ?? '—' }}</td>
                        <td class="px-3 py-2">{{ r.guardian_name ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ r.guardian_phone ?? '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-2">{{ r.admission_date ?? '—' }}</td>
                        <td class="px-3 py-2"><span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1" :class="statusBadge(r.status)">{{ (r.status ?? '').replace('_', ' ') }}</span></td>
                    </tr>
                    <tr v-if="!rows.data.length"><td :colspan="canManage ? 8 : 7" class="px-4 py-8 text-center text-slate-400">No unallocated students — every admitted student has a class/section.</td></tr>
                </tbody>
            </table>
        </div>

        <Pagination :links="rows.links" />
    </AppLayout>
</template>
