<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import VoucherCopy from '../Fees/VoucherCopy.vue'
import ImageUpload from './ImageUpload.vue'
import ToggleSwitch from './ToggleSwitch.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import {
    Eye, Info, Landmark, LoaderCircle, Palette, Printer, Save,
} from 'lucide-vue-next'
import {
    btnPrimary, errCls, helpCls, inputCls, labelCls, normalizeOptions,
    noticeInfoCls, pageSubCls, sectionCls, sectionTitleCls, truthy,
    useBusinessError, withCurrent,
} from './shared'

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    school: { type: Object, default: () => ({}) },
    branch: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const s = props.settings ?? {}

const form = useForm({
    branch_id: s.branch_id ?? props.branch?.id ?? null,
    print_logo: null,
    remove_print_logo: false,
    signature: null,
    remove_signature: false,
    header_text: s.header_text ?? '',
    footer_text: s.footer_text ?? '',
    accent_color: s.accent_color ?? '',
    paper_size: s.paper_size ?? 'a4',
    bank_name: s.bank_name ?? '',
    bank_account_number: s.bank_account_number ?? '',
    copy_school: truthy(s.copy_school ?? true),
    copy_student: truthy(s.copy_student ?? true),
    copy_bank: truthy(s.copy_bank ?? true),
    show_guardian_phone: truthy(s.show_guardian_phone ?? true),
    show_admission_no: truthy(s.show_admission_no ?? true),
    show_roll_no: truthy(s.show_roll_no ?? true),
    show_due_date: truthy(s.show_due_date ?? true),
})

const printLogoPreview = ref(s.print_logo_url ?? null)
const signaturePreview = ref(s.signature_url ?? null)
function onPrintLogo(file) { form.print_logo = file; form.remove_print_logo = false; printLogoPreview.value = URL.createObjectURL(file) }
function onRemovePrintLogo() { form.print_logo = null; form.remove_print_logo = true; printLogoPreview.value = null }
function onSignature(file) { form.signature = file; form.remove_signature = false; signaturePreview.value = URL.createObjectURL(file) }
function onRemoveSignature() { form.signature = null; form.remove_signature = true; signaturePreview.value = null }

const paperOptions = computed(() => withCurrent(normalizeOptions(props.options?.paper_sizes), form.paper_size))
const accentOptions = computed(() => withCurrent(normalizeOptions(props.options?.accent_colors), form.accent_color))
const isHex = (v) => /^#[0-9a-f]{3,8}$/i.test(String(v ?? ''))
const accent = computed(() => (isHex(form.accent_color) ? form.accent_color : '#1e293b'))
const thermal = computed(() => String(form.paper_size).toLowerCase().includes('thermal'))
const previewLogo = computed(() => printLogoPreview.value ?? props.school?.logo_url ?? null)
const schoolInitial = computed(() => (props.school?.name ?? 'S').trim().charAt(0).toUpperCase() || 'S')
const previewCopyKeys = computed(() => [
    form.copy_school ? 'school' : null,
    form.copy_student ? 'student' : null,
    form.copy_bank ? 'bank' : null,
].filter(Boolean))
const previewCopies = computed(() => previewCopyKeys.value.map((copy) => `${copy[0].toUpperCase()}${copy.slice(1)} Copy`))
const previewSettings = computed(() => ({
    print_logo_url: previewLogo.value,
    signature_url: signaturePreview.value,
    header_text: form.header_text,
    footer_text: form.footer_text,
    accent_color: accent.value,
    bank_name: form.bank_name,
    bank_account_number: form.bank_account_number,
    show_guardian_phone: form.show_guardian_phone,
    show_admission_no: form.show_admission_no,
    show_roll_no: form.show_roll_no,
    show_due_date: form.show_due_date,
}))
const previewVoucher = {
    id: 1,
    voucher_no: 'VCH-MAIN-202612-0001',
    issue_date: '2026-12-01',
    due_date: '2026-12-10',
    month: '2026-12',
    month_label: 'December 2026',
    fee_amount: 9500,
    discount: 0,
    late_fee: 0,
    total_due: 9500,
    paid_amount: 0,
    remaining: 9500,
    status: 'unpaid',
    lifecycle_status: 'posted',
    student: {
        name: 'Ahmed Ali',
        admission_no: 'ADM-0001',
        roll_no: '12',
        class: '5',
        section: 'A',
        guardian_phone: '03XX-XXXXXXX',
    },
    items: [
        { name: 'Monthly Tuition', frequency: 'monthly', amount: 8500 },
        { name: 'Exam Fee', frequency: 'term', amount: 1000 },
    ],
}

function submit() {
    if (!canManage.value) return
    form.transform((d) => ({
        ...d,
        _method: 'put',
        remove_print_logo: d.remove_print_logo ? 1 : 0,
        remove_signature: d.remove_signature ? 1 : 0,
        copy_school: d.copy_school ? 1 : 0,
        copy_student: d.copy_student ? 1 : 0,
        copy_bank: d.copy_bank ? 1 : 0,
        show_guardian_phone: d.show_guardian_phone ? 1 : 0,
        show_admission_no: d.show_admission_no ? 1 : 0,
        show_roll_no: d.show_roll_no ? 1 : 0,
        show_due_date: d.show_due_date ? 1 : 0,
    })).post('/settings/print', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.print_logo = null; form.signature = null
            form.remove_print_logo = false; form.remove_signature = false
        },
    })
}
</script>

<template>
    <Head title="Print Settings" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Printer class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Print Settings</h1>
                <p :class="pageSubCls">One place for every printed page — fee vouchers, receipts, reports and the student ledger all use this header, logo, accent colour and footer.</p>
            </div>
            <button type="button" :class="btnPrimary" :disabled="!canManage || form.processing" data-testid="settings-print-save" @click="submit">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                {{ form.processing ? 'Saving…' : 'Save Settings' }}
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view these settings, but your role does not allow changing them.</span></p>

        <form class="mt-4 grid items-start gap-5 xl:grid-cols-2" @submit.prevent="submit">
            <div class="space-y-4">
                <section :class="sectionCls">
                    <h2 :class="sectionTitleCls"><Palette class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Header, Logo &amp; Signature</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <ImageUpload
                            label="Print Logo"
                            help="Optional. If empty, the school logo from School/Campus Settings is printed."
                            :preview-url="printLogoPreview"
                            :error="form.errors.print_logo ?? ''"
                            :disabled="!canManage"
                            :fallback-text="schoolInitial"
                            @change="onPrintLogo"
                            @remove="onRemovePrintLogo"
                        />
                        <ImageUpload
                            label="Signature Image"
                            help="Printed above the School Office signature line on vouchers, receipts and ledgers."
                            shape="wide"
                            :preview-url="signaturePreview"
                            :error="form.errors.signature ?? ''"
                            :disabled="!canManage"
                            fallback-text="Sign"
                            @change="onSignature"
                            @remove="onRemoveSignature"
                        />
                        <div class="sm:col-span-2">
                            <label :class="labelCls" for="header_text">Header Text</label>
                            <input id="header_text" v-model="form.header_text" type="text" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="e.g. Registered with the Board of Intermediate & Secondary Education" />
                            <p :class="helpCls">Printed under the school name and contact line.</p>
                            <p v-if="form.errors.header_text" :class="errCls">{{ form.errors.header_text }}</p>
                        </div>
                        <div class="sm:col-span-2">
                            <label :class="labelCls" for="footer_text">Footer Text</label>
                            <textarea id="footer_text" v-model="form.footer_text" rows="2" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="e.g. Fees once paid are non-refundable. Please keep this copy for your record."></textarea>
                            <p :class="helpCls">Printed at the bottom of vouchers, receipts, reports and ledgers.</p>
                            <p v-if="form.errors.footer_text" :class="errCls">{{ form.errors.footer_text }}</p>
                        </div>
                    </div>
                </section>

                <section :class="sectionCls">
                    <h2 :class="sectionTitleCls"><Printer class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Paper, Accent &amp; Copies</h2>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label :class="labelCls" for="paper_size">Default Paper Size</label>
                            <select id="paper_size" v-model="form.paper_size" :class="inputCls" class="w-full" :disabled="!canManage">
                                <option v-for="o in paperOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                            </select>
                            <p :class="helpCls">Used when a voucher or receipt print page opens; staff can still change it there.</p>
                            <p v-if="form.errors.paper_size" :class="errCls">{{ form.errors.paper_size }}</p>
                        </div>
                        <div>
                            <label :class="labelCls">Accent Colour</label>
                            <div v-if="accentOptions.length" class="flex flex-wrap items-center gap-2">
                                <button
                                    v-for="o in accentOptions"
                                    :key="o.value"
                                    type="button"
                                    :disabled="!canManage"
                                    :title="o.label"
                                    :aria-label="`Accent colour ${o.label}`"
                                    class="h-9 w-9 rounded-full ring-2 ring-offset-2 transition disabled:cursor-not-allowed dark:ring-offset-night-card"
                                    :class="String(form.accent_color) === String(o.value) ? 'ring-rose-accent dark:ring-cyan-accent' : 'ring-transparent hover:ring-slate-300'"
                                    :style="{ backgroundColor: isHex(o.value) ? o.value : '#64748b' }"
                                    @click="form.accent_color = o.value"
                                ></button>
                                <span class="text-sm text-slate-500 dark:text-slate-400">{{ accentOptions.find((o) => String(o.value) === String(form.accent_color))?.label ?? form.accent_color }}</span>
                            </div>
                            <div v-else class="flex items-center gap-2">
                                <input v-model="form.accent_color" type="color" class="h-9 w-14 cursor-pointer rounded border border-slate-300 bg-white p-0.5 dark:border-night-border dark:bg-night-page" :disabled="!canManage" aria-label="Accent colour" />
                                <input v-model="form.accent_color" type="text" :class="inputCls" class="w-28" :disabled="!canManage" placeholder="#BE123C" />
                            </div>
                            <p :class="helpCls">Colour of the header rule and title on printed documents.</p>
                            <p v-if="form.errors.accent_color" :class="errCls">{{ form.errors.accent_color }}</p>
                        </div>
                    </div>
                    <div class="mt-3 divide-y divide-slate-100 dark:divide-night-border">
                        <ToggleSwitch v-model="form.copy_school" label="School copy" description="Print a copy for the school office by default." :disabled="!canManage" />
                        <ToggleSwitch v-model="form.copy_student" label="Student copy" description="Print a copy for the student / parent by default." :disabled="!canManage" />
                        <ToggleSwitch v-model="form.copy_bank" label="Bank copy" description="Print a copy for the bank by default." :disabled="!canManage" />
                    </div>
                </section>

                <section :class="sectionCls">
                    <h2 :class="sectionTitleCls"><Landmark class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Bank Details for Fee Voucher</h2>
                    <p :class="helpCls">Printed on every fee-voucher copy (School, Student and Bank). Leave blank to print a clean blank line for handwriting.</p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2">
                        <div>
                            <label :class="labelCls" for="bank_name">Bank Name</label>
                            <input id="bank_name" v-model="form.bank_name" type="text" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="e.g. Your Bank Name" autocomplete="off" />
                            <p v-if="form.errors.bank_name" :class="errCls">{{ form.errors.bank_name }}</p>
                        </div>
                        <div>
                            <label :class="labelCls" for="bank_account_number">Account Number</label>
                            <input id="bank_account_number" v-model="form.bank_account_number" type="text" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="e.g. PK00 BANK 0000 0000 0000" autocomplete="off" />
                            <p v-if="form.errors.bank_account_number" :class="errCls">{{ form.errors.bank_account_number }}</p>
                        </div>
                    </div>
                </section>

                <section :class="sectionCls">
                    <h2 :class="sectionTitleCls"><Eye class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Fields Shown on Documents</h2>
                    <div class="mt-2 divide-y divide-slate-100 dark:divide-night-border">
                        <ToggleSwitch v-model="form.show_guardian_phone" label="Guardian phone" description="Show the guardian's phone number on vouchers and receipts." :disabled="!canManage" />
                        <ToggleSwitch v-model="form.show_admission_no" label="Admission number" description="Show the student's admission number." :disabled="!canManage" />
                        <ToggleSwitch v-model="form.show_roll_no" label="Roll number" description="Show the student's roll number next to the class." :disabled="!canManage" />
                        <ToggleSwitch v-model="form.show_due_date" label="Due date" description="Show the voucher due date." :disabled="!canManage" />
                    </div>
                </section>
            </div>

            <!-- Live preview -->
            <section :class="sectionCls" class="xl:sticky xl:top-24">
                <h2 :class="sectionTitleCls"><Eye class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Live Preview</h2>
                <p :class="helpCls">Fee voucher preview with your current choices — nothing is saved until you press Save Settings.</p>
                <div class="mt-4 overflow-x-auto rounded-lg bg-slate-100 p-3 dark:bg-night-page">
                    <div
                        class="mx-auto overflow-hidden bg-white text-slate-900 shadow-sm transition-all duration-200"
                        :class="thermal ? 'w-[300px] max-w-full' : 'w-full'"
                    >
                        <div
                            class="grid"
                            :style="{ gridTemplateColumns: `repeat(${thermal ? 1 : Math.max(previewCopyKeys.length, 1)}, minmax(0, 1fr))` }"
                        >
                            <div
                                v-for="(copy, index) in (thermal ? ['school'] : (previewCopyKeys.length ? previewCopyKeys : ['school']))"
                                :key="copy"
                                class="relative min-w-0"
                            >
                                <span
                                    v-if="index > 0"
                                    aria-hidden="true"
                                    class="absolute inset-y-0 left-0 z-10 border-l border-dashed border-slate-400"
                                ></span>
                                <VoucherCopy
                                    :voucher="previewVoucher"
                                    :copy="copy"
                                    :school="school"
                                    :branch="branch"
                                    :print-settings="previewSettings"
                                    compact
                                />
                            </div>
                        </div>
                    </div>
                </div>
                <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">
                    Paper: <span class="font-medium text-slate-700 dark:text-slate-200">{{ thermal ? paperOptions.find((o) => String(o.value) === String(form.paper_size))?.label ?? form.paper_size : 'A4 Landscape (voucher)' }}</span>
                    &bull; Copies: <span class="font-medium text-slate-700 dark:text-slate-200">{{ previewCopies.join(', ') || 'none' }}</span>
                    &bull; Bank: <span class="font-medium text-slate-700 dark:text-slate-200">{{ form.bank_name || 'blank line' }}</span>
                </p>
            </section>

            <div class="flex justify-end xl:col-span-2">
                <button type="submit" :class="btnPrimary" :disabled="!canManage || form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                    {{ form.processing ? 'Saving…' : 'Save Settings' }}
                </button>
            </div>
        </form>
    </AppLayout>
</template>
