<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import SummaryCard from '../Fees/SummaryCard.vue'
import ShareQueue from './ShareQueue.vue'
import { router, usePage } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import { MessageCircle, Search, Share2, Users } from 'lucide-vue-next'
import {
    PLACEHOLDERS, btnGhost, btnPrimary, cardCls, checkCls, fmtMonth, inputCls, insertPlaceholder,
    labelCls, normalizeOptions, noticeCls, renderTemplate, sampleData, typeLabel,
    unfilledPlaceholders,
} from './shared'
import { resolveCommunicationSettings } from '../../printSettings'

const props = defineProps({
    students: { type: Array, default: () => [] },
    templates: { type: Array, default: () => [] },
    options: { type: Object, default: () => ({}) },
    summary: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const schoolName = computed(() => usePage().props.school?.name ?? '')

const classOptions = computed(() => {
    const opts = normalizeOptions(props.options?.classes, 'Class')
    if (opts.length) return opts
    return [...new Set(props.students.map((s) => s.class).filter(Boolean))].map((c) => ({ value: c, label: `Class ${c}` }))
})
const sectionOptions = computed(() => {
    const opts = normalizeOptions(props.options?.sections)
    if (opts.length) return opts
    return [...new Set(props.students.map((s) => s.section).filter(Boolean))].map((s) => ({ value: s, label: s }))
})

// ---- Compose ----
// Step 9 WhatsApp Settings: preselect the default reminder template
// when the backend shares it and it exists in the template list.
const commSettings = resolveCommunicationSettings(null, usePage().props)
const defaultTemplateId = commSettings?.reminder_template_id
    && props.templates.some((t) => String(t.id) === String(commSettings.reminder_template_id))
    ? commSettings.reminder_template_id
    : ''
const templateId = ref(defaultTemplateId)
const body = ref('')
const bodyEl = ref(null)
const selectedTemplate = computed(() => props.templates.find((t) => String(t.id) === String(templateId.value)) ?? null)
watch(templateId, () => { if (selectedTemplate.value) body.value = selectedTemplate.value.body ?? '' }, { immediate: true })
const messageType = computed(() => selectedTemplate.value?.type ?? 'general')

// ---- Recipients ----
const scope = ref('individual') // individual | class | section | all
const scopeClass = ref('')
const scopeSection = ref('')
const search = ref('')
const selected = ref([])

const scopeStudents = computed(() => {
    let list = props.students
    if (scope.value === 'class') list = scopeClass.value ? list.filter((s) => String(s.class) === String(scopeClass.value)) : []
    else if (scope.value === 'section') {
        list = scopeClass.value && scopeSection.value
            ? list.filter((s) => String(s.class) === String(scopeClass.value) && String(s.section) === String(scopeSection.value))
            : []
    }
    return list
})
const visibleStudents = computed(() => {
    const q = search.value.trim().toLowerCase()
    const list = q
        ? scopeStudents.value.filter((s) => [s.name, s.guardian_name, s.guardian_phone, s.class, s.section, s.roll_no]
            .some((v) => String(v ?? '').toLowerCase().includes(q)))
        : scopeStudents.value
    return list.slice(0, 300)
})
// Bulk scopes pre-select everyone matching; individual starts empty.
watch([scope, scopeClass, scopeSection], () => {
    selected.value = scope.value === 'individual' ? [] : scopeStudents.value.map((s) => s.id)
})
const selectedStudents = computed(() => props.students.filter((s) => selected.value.includes(s.id)))
function toggleOne(id, e) {
    selected.value = e.target.checked ? [...selected.value, id] : selected.value.filter((x) => x !== id)
}
function selectVisible() {
    selected.value = [...new Set([...selected.value, ...visibleStudents.value.map((s) => s.id)])]
}

// ---- Per-recipient rendering + preview ----
const currentMonth = fmtMonth(new Date().toISOString().slice(0, 7))
const dataFor = (s) => ({
    student_name: s?.name, guardian_name: s?.guardian_name, class: s?.class, section: s?.section,
    school_name: schoolName.value, month: currentMonth,
})
const previewStudent = computed(() => selectedStudents.value[0] ?? visibleStudents.value[0] ?? null)
const preview = computed(() => previewStudent.value
    ? renderTemplate(body.value, dataFor(previewStudent.value))
    : renderTemplate(body.value, sampleData(schoolName.value)))
const unfilled = computed(() => previewStudent.value ? unfilledPlaceholders(body.value, dataFor(previewStudent.value)) : [])

const notice = ref(null)
const queueOpen = ref(false)
const queueItems = computed(() => selectedStudents.value.map((s) => {
    const text = renderTemplate(body.value, dataFor(s))
    return {
        key: s.id,
        studentName: s.name,
        guardianName: s.guardian_name ?? '',
        guardianPhone: s.guardian_phone ?? '',
        referenceLabel: `Class ${s.class ?? '—'}${s.section ? '-' + s.section : ''}`,
        messageText: text,
        logPayload: {
            type: messageType.value, student_id: s.id,
            message_template_id: selectedTemplate.value?.id ?? null, message_text: text,
        },
    }
}))
function openQueue() {
    notice.value = null
    if (!body.value.trim()) { notice.value = { kind: 'error', msg: 'Please write a message or choose a template first.' }; return }
    if (!selectedStudents.value.length) { notice.value = { kind: 'error', msg: 'Please select at least one parent.' }; return }
    queueOpen.value = true
}
function onQueueClose({ shared, skipped }) {
    queueOpen.value = false
    if (shared > 0) {
        notice.value = { kind: 'success', msg: `Shared with ${shared} parent(s)${skipped ? `, ${skipped} skipped` : ''} — recorded in Message History.` }
        router.reload({ only: ['summary'], preserveScroll: true })
    }
}

const scopes = [
    { value: 'individual', label: 'Individual' },
    { value: 'class', label: 'Class-wise' },
    { value: 'section', label: 'Section-wise' },
    { value: 'all', label: 'All Parents' },
]
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Users class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Parent Communication</h1>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Message parents individually, class-wise, section-wise or all at once — shared one by one via your device share sheet.</p>
        </div>

        <p v-if="notice" :class="noticeCls(notice.kind)">{{ notice.msg }}</p>

        <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-3">
            <SummaryCard label="Total Parents" :value="summary.total_parents ?? students.length" />
            <SummaryCard label="Shares Today" :value="summary.shares_today ?? 0" tone="text-emerald-600 dark:text-emerald-400" />
            <SummaryCard label="Shares This Month" :value="summary.shares_this_month ?? 0" />
        </div>

        <div class="mt-4 grid items-start gap-3 lg:grid-cols-5">
            <!-- Compose -->
            <div :class="cardCls" class="p-4 lg:col-span-2">
                <h2 class="flex items-center gap-2 text-base font-semibold"><MessageCircle class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Compose Message</h2>
                <div class="mt-4">
                    <label :class="labelCls">Template</label>
                    <select v-model="templateId" :class="inputCls" class="w-full" data-testid="parents-template-select">
                        <option value="">— Write your own —</option>
                        <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }} ({{ typeLabel(t.type) }})</option>
                    </select>
                </div>
                <div class="mt-4">
                    <label :class="labelCls">Message <span class="text-red-500">*</span></label>
                    <textarea ref="bodyEl" v-model="body" rows="7" :class="inputCls" class="w-full"
                        data-testid="parents-message-body"
                        placeholder="Assalam-o-Alaikum {guardian_name}, …"></textarea>
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        <button v-for="p in PLACEHOLDERS" :key="p" type="button"
                            class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-accent ring-1 ring-rose-200 transition hover:bg-rose-100 dark:bg-night-page dark:text-cyan-accent dark:ring-night-border"
                            :title="`Insert {${p}}`" @click="insertPlaceholder(bodyEl, body, p, (v) => (body = v))">
                            {{ '{' + p + '}' }}
                        </button>
                    </div>
                </div>

                <div class="mt-4">
                    <label :class="labelCls">Live Preview<span v-if="previewStudent" class="font-normal text-slate-400"> — for {{ previewStudent.name }}</span></label>
                    <p class="min-h-20 whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-sm text-slate-600 ring-1 ring-slate-200 dark:bg-night-page dark:text-slate-300 dark:ring-night-border" data-testid="parents-preview">{{ preview || 'Your message preview will appear here…' }}</p>
                    <p v-if="unfilled.length" class="mt-1.5 text-xs text-amber-600 dark:text-amber-400">
                        No value for {{ unfilled.map((u) => '{' + u + '}').join(', ') }} in parent messages — it will be sent as written.
                    </p>
                </div>

                <button type="button" :class="btnPrimary" class="mt-4 w-full justify-center"
                    :disabled="!canManage || !body.trim() || !selectedStudents.length"
                    data-testid="parents-share-btn" @click="openQueue">
                    <Share2 class="h-4 w-4" /> Share to Selected ({{ selectedStudents.length }})
                </button>
                <p v-if="!canManage" class="mt-2 text-center text-xs text-slate-400">You do not have permission to share messages.</p>
            </div>

            <!-- Recipients -->
            <div :class="cardCls" class="p-4 lg:col-span-3">
                <h2 class="flex items-center gap-2 text-base font-semibold"><Users class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Recipients</h2>

                <div class="mt-4 flex flex-wrap gap-1.5">
                    <button v-for="s in scopes" :key="s.value" type="button"
                        class="rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition"
                        :class="scope === s.value
                            ? 'bg-rose-accent text-white ring-rose-accent dark:bg-cyan-accent dark:text-night dark:ring-cyan-accent'
                            : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-300 dark:ring-night-border'"
                        @click="scope = s.value">
                        {{ s.label }}
                    </button>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <select v-if="scope === 'class' || scope === 'section'" v-model="scopeClass" :class="inputCls" title="Class">
                        <option value="">Select class</option>
                        <option v-for="o in classOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                    </select>
                    <select v-if="scope === 'section'" v-model="scopeSection" :class="inputCls" title="Section">
                        <option value="">Select section</option>
                        <option v-for="o in sectionOptions" :key="o.value" :value="o.value">Section {{ o.label }}</option>
                    </select>
                    <div class="relative min-w-52 flex-1">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input v-model="search" type="search" placeholder="Search student, guardian, phone…" :class="inputCls" class="w-full pl-9" />
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                    <span class="text-slate-500 dark:text-slate-400">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">{{ selectedStudents.length }}</span> selected
                        &bull; {{ scopeStudents.length }} in scope
                    </span>
                    <span class="ml-auto flex gap-2">
                        <button type="button" :class="btnGhost" class="px-2.5 py-1.5" @click="selectVisible">Select Visible</button>
                        <button type="button" :class="btnGhost" class="px-2.5 py-1.5" @click="selected = []">Clear</button>
                    </span>
                </div>

                <ul class="mt-2 max-h-[480px] divide-y divide-slate-100 overflow-y-auto dark:divide-night-border">
                    <li v-for="s in visibleStudents" :key="s.id">
                        <label class="flex cursor-pointer items-center gap-3 px-2 py-2.5 text-sm transition hover:bg-rose-50/50 dark:hover:bg-night-page"
                            :class="selected.includes(s.id) ? 'bg-rose-50/70 dark:bg-night-page' : ''">
                            <input type="checkbox" :checked="selected.includes(s.id)" :disabled="!canManage" :class="checkCls" @change="toggleOne(s.id, $event)" />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{ s.guardian_name || '—' }} <span class="font-normal text-slate-400">({{ s.name }})</span></span>
                                <span class="block text-xs text-slate-500 dark:text-slate-400">Class {{ s.class ?? '—' }}<span v-if="s.section">-{{ s.section }}</span> &bull; Roll {{ s.roll_no ?? '—' }}</span>
                            </span>
                            <span class="whitespace-nowrap text-slate-500 dark:text-slate-400">{{ s.guardian_phone || 'No phone' }}</span>
                        </label>
                    </li>
                    <li v-if="!visibleStudents.length" class="px-2 py-8 text-center text-sm text-slate-400">
                        <template v-if="(scope === 'class' && !scopeClass) || (scope === 'section' && (!scopeClass || !scopeSection))">Select a class{{ scope === 'section' ? ' and section' : '' }} to see parents.</template>
                        <template v-else>No parents match.</template>
                    </li>
                </ul>
                <p v-if="scopeStudents.length > visibleStudents.length" class="mt-2 text-xs text-slate-400">Showing first {{ visibleStudents.length }} — search to narrow the list. Selection still covers the whole scope.</p>
            </div>
        </div>

        <ShareQueue :show="queueOpen" title="Share to Parents" :items="queueItems" @close="onQueueClose" />
    </AppLayout>
</template>
