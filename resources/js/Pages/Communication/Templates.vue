<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { router, useForm, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { ArrowLeft, FileText, Pencil, Plus, Save, Star, Trash2, X } from 'lucide-vue-next'
import {
    btnDanger, btnGhost, btnPrimary, cardCls, checkCls, errCls, fmtDate, iconBtnCls,
    iconBtnDangerCls, inputCls, insertPlaceholder, labelCls, normalizeOptions,
    normalizePlaceholders, renderTemplate, sampleData, typeBadgeCls, typeLabel,
} from './shared'

const props = defineProps({
    templates: { type: Array, default: () => [] },
    types: { type: Array, default: () => [] },
    placeholders: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const schoolName = computed(() => usePage().props.school?.name ?? '')

const typeOptions = computed(() => {
    const opts = normalizeOptions(props.types)
    return opts.length ? opts : [
        { value: 'voucher', label: 'Voucher' },
        { value: 'payment', label: 'Payment' },
        { value: 'general', label: 'General' },
    ]
})
const placeholderList = computed(() => normalizePlaceholders(props.placeholders))

// ---- List, grouped by type with a type filter ----
const typeFilter = ref('')
const grouped = computed(() => {
    const groups = new Map()
    for (const t of props.templates) {
        if (typeFilter.value && String(t.type) !== String(typeFilter.value)) continue
        const key = t.type ?? 'general'
        if (!groups.has(key)) groups.set(key, [])
        groups.get(key).push(t)
    }
    return [...groups.entries()].map(([type, items]) => ({ type, items }))
})

// ---- Create / edit (separate view state, like Fees forms) ----
const mode = ref('list') // list | create | edit
const editing = ref(null)
const bodyEl = ref(null)
const form = useForm({ name: '', type: 'general', body: '', is_default: false })

function openCreate() {
    editing.value = null
    form.reset()
    form.clearErrors()
    form.type = typeOptions.value[0]?.value ?? 'general'
    mode.value = 'create'
}
function openEdit(t) {
    editing.value = t
    form.clearErrors()
    form.name = t.name ?? ''
    form.type = t.type ?? 'general'
    form.body = t.body ?? ''
    form.is_default = !!t.is_default
    mode.value = 'edit'
}
function backToList() {
    mode.value = 'list'
    editing.value = null
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: backToList }
    if (mode.value === 'edit' && editing.value) form.put(`/communication/templates/${editing.value.id}`, opts)
    else form.post('/communication/templates', opts)
}
const preview = computed(() => renderTemplate(form.body, sampleData(schoolName.value)))

// ---- Delete with confirm ----
const deleting = ref(null)
const deleteProcessing = ref(false)
function confirmDelete() {
    if (!deleting.value) return
    deleteProcessing.value = true
    router.delete(`/communication/templates/${deleting.value.id}`, {
        preserveScroll: true,
        onFinish: () => { deleteProcessing.value = false; deleting.value = null },
    })
}
</script>

<template>
    <AppLayout>
        <!-- ============ LIST ============ -->
        <template v-if="mode === 'list'">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><FileText class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Message Templates</h1>
                    <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Reusable messages for vouchers, payment confirmations and parent communication. Placeholders fill in per student.</p>
                </div>
                <button type="button" :class="btnPrimary" :disabled="!canManage" data-testid="template-add-btn" @click="openCreate">
                    <Plus class="h-4 w-4" /> Add Template
                </button>
            </div>

            <div class="mt-4 flex flex-wrap gap-1.5">
                <button type="button" class="rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition"
                    :class="typeFilter === '' ? 'bg-rose-accent text-white ring-rose-accent dark:bg-cyan-accent dark:text-night dark:ring-cyan-accent' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-300 dark:ring-night-border'"
                    @click="typeFilter = ''">All Types</button>
                <button v-for="o in typeOptions" :key="o.value" type="button" class="rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition"
                    :class="String(typeFilter) === String(o.value) ? 'bg-rose-accent text-white ring-rose-accent dark:bg-cyan-accent dark:text-night dark:ring-cyan-accent' : 'bg-white text-slate-600 ring-slate-200 hover:bg-slate-50 dark:bg-night-card dark:text-slate-300 dark:ring-night-border'"
                    @click="typeFilter = o.value">{{ typeLabel(o.label) }}</button>
            </div>

            <div v-for="group in grouped" :key="group.type" class="mt-4">
                <h2 class="flex items-center gap-2 text-base font-semibold">
                    <span :class="typeBadgeCls(group.type)">{{ typeLabel(group.type) }}</span>
                    <span class="text-sm font-normal text-slate-400">{{ group.items.length }} template{{ group.items.length === 1 ? '' : 's' }}</span>
                </h2>
                <div class="mt-3 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    <div v-for="t in group.items" :key="t.id" :class="cardCls" class="flex flex-col p-4">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-semibold">{{ t.name }}</p>
                            <span class="flex shrink-0 items-center gap-1">
                                <span v-if="t.is_default" class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900">
                                    <Star class="h-3 w-3" /> Default
                                </span>
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" :disabled="!canManage" title="Edit template" @click="openEdit(t)"><Pencil class="h-4 w-4" /></button>
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900" :disabled="!canManage" title="Delete template" @click="deleting = t"><Trash2 class="h-4 w-4" /></button>
                            </span>
                        </div>
                        <p class="mt-2 line-clamp-4 flex-1 whitespace-pre-wrap text-sm text-slate-500 dark:text-slate-400">{{ t.body }}</p>
                        <p v-if="t.updated_at" class="mt-3 text-xs text-slate-400">Updated {{ fmtDate(t.updated_at) }}</p>
                    </div>
                </div>
            </div>
            <p v-if="!grouped.length" :class="cardCls" class="mt-4 px-4 py-10 text-center text-sm text-slate-400">
                No templates yet. Click “Add Template” to create the first one.
            </p>
        </template>

        <!-- ============ CREATE / EDIT ============ -->
        <template v-else>
            <button type="button" class="inline-flex items-center gap-1.5 text-sm font-semibold text-rose-700 transition hover:text-rose-900 dark:text-rose-400 dark:hover:text-rose-300" @click="backToList">
                <ArrowLeft class="h-4 w-4" /> Back to Templates
            </button>
            <h1 class="mt-3 flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100">
                <FileText class="h-6 w-6 text-rose-accent dark:text-cyan-accent" />
                {{ mode === 'edit' ? 'Edit Template' : 'Add Template' }}
            </h1>

            <form @submit.prevent="submit" class="mt-4 grid items-start gap-3 lg:grid-cols-5">
                <div :class="cardCls" class="p-4 lg:col-span-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label :class="labelCls">Template Name <span class="text-red-500">*</span></label>
                            <input v-model="form.name" type="text" :class="inputCls" class="w-full" required
                                placeholder="e.g. Fee Voucher Reminder" data-testid="template-name" />
                            <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">Type <span class="text-red-500">*</span></label>
                            <select v-model="form.type" :class="inputCls" class="w-full" required data-testid="template-type">
                                <option v-for="o in typeOptions" :key="o.value" :value="o.value">{{ typeLabel(o.label) }}</option>
                            </select>
                            <p v-if="form.errors.type" :class="errCls">{{ form.errors.type }}</p>
                        </div>
                    </div>

                    <div class="mt-4">
                        <label :class="labelCls">Message Body <span class="text-red-500">*</span></label>
                        <textarea ref="bodyEl" v-model="form.body" rows="8" :class="inputCls" class="w-full" required
                            data-testid="template-body"
                            placeholder="Assalam-o-Alaikum {guardian_name}, fee voucher {voucher_no} for {student_name}…"></textarea>
                        <p v-if="form.errors.body" :class="errCls">{{ form.errors.body }}</p>
                        <p class="mt-2 text-xs text-slate-500 dark:text-slate-400">Click a placeholder to insert it at the cursor:</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <button v-for="p in placeholderList" :key="p" type="button"
                                class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium text-rose-accent ring-1 ring-rose-200 transition hover:bg-rose-100 dark:bg-night-page dark:text-cyan-accent dark:ring-night-border"
                                :title="`Insert {${p}}`" @click="insertPlaceholder(bodyEl, form.body, p, (v) => (form.body = v))">
                                {{ '{' + p + '}' }}
                            </button>
                        </div>
                    </div>

                    <label class="mt-4 flex cursor-pointer items-center gap-2 text-sm">
                        <input v-model="form.is_default" type="checkbox" :class="checkCls" />
                        Set as default template for this type
                    </label>
                    <p v-if="form.errors.is_default" :class="errCls">{{ form.errors.is_default }}</p>

                    <div class="mt-4 flex gap-2">
                        <button type="submit" :class="btnPrimary" :disabled="form.processing || !canManage" data-testid="template-save-btn">
                            <Save class="h-4 w-4" /> {{ mode === 'edit' ? 'Save Changes' : 'Create Template' }}
                        </button>
                        <button type="button" :class="btnGhost" @click="backToList">Cancel</button>
                    </div>
                </div>

                <div :class="cardCls" class="p-4 lg:col-span-2">
                    <h2 class="text-base font-semibold">Live Preview</h2>
                    <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">With sample student data — placeholders fill in for each parent when sharing.</p>
                    <div class="mt-3 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200 dark:bg-night-page dark:ring-night-border">
                        <p class="min-h-24 whitespace-pre-wrap text-sm text-slate-600 dark:text-slate-300" data-testid="template-preview">{{ preview || 'Start typing the message body to see the preview…' }}</p>
                    </div>
                    <dl class="mt-4 space-y-1 text-xs text-slate-500 dark:text-slate-400">
                        <div class="flex justify-between"><dt>Student</dt><dd class="font-medium text-slate-700 dark:text-slate-200">Ahmed Ali (Class 5-A)</dd></div>
                        <div class="flex justify-between"><dt>Guardian</dt><dd class="font-medium text-slate-700 dark:text-slate-200">Muhammad Ali</dd></div>
                        <div class="flex justify-between"><dt>Voucher / Receipt</dt><dd class="font-medium text-slate-700 dark:text-slate-200">FV-2026-001 / RC-2026-001</dd></div>
                        <div class="flex justify-between"><dt>Amount</dt><dd class="font-medium text-slate-700 dark:text-slate-200">Rs 8,500</dd></div>
                    </dl>
                </div>
            </form>
        </template>

        <!-- Delete confirm -->
        <div v-if="deleting" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4 print:hidden" @click.self="deleting = null">
            <div :class="cardCls" class="w-full max-w-md p-4">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-semibold">Delete Template</h2>
                    <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900" title="Close" @click="deleting = null"><X class="h-4 w-4" /></button>
                </div>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    “{{ deleting.name }}” ({{ typeLabel(deleting.type) }}) will be permanently deleted. Past message history stays unchanged.
                </p>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" :class="btnGhost" :disabled="deleteProcessing" @click="deleting = null">Cancel</button>
                    <button type="button" :class="btnDanger" :disabled="deleteProcessing" @click="confirmDelete">
                        <Trash2 class="h-4 w-4" /> Delete
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
