<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import {
    CalendarDays, Coins, Hash, Info, LoaderCircle, Save, TriangleAlert, Wallet,
} from 'lucide-vue-next'
import {
    btnPrimary, errCls, exampleNumber, fmtRs, helpCls, inputCls, labelCls,
    noticeInfoCls, noticeWarnCls, pageSubCls, sectionCls, sectionTitleCls,
    useBusinessError,
} from './shared'

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const page = usePage()
const branchCode = computed(() => page.props.currentBranch?.code ?? 'MAIN')
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const s = props.settings ?? {}

const numberTypes = [
    { key: 'inquiry', label: 'Inquiry Number', help: 'New student inquiries.' },
    { key: 'registration', label: 'Registration Number', help: 'New student registrations.' },
    { key: 'admission', label: 'Admission Number', help: 'Students admitted into the school.' },
    { key: 'staff', label: 'Staff ID', help: 'New staff members.' },
    { key: 'voucher', label: 'Fee Voucher Number', help: 'Newly generated fee vouchers.' },
    { key: 'receipt', label: 'Fee Receipt Number', help: 'New fee collection receipts.' },
]
const formatOf = (key) => ({
    prefix: s.number_formats?.[key]?.prefix ?? '',
    digits: s.number_formats?.[key]?.digits ?? 4,
})

const form = useForm({
    late_fee_amount: s.late_fee_amount ?? 0,
    late_fee_grace_days: s.late_fee_grace_days ?? 0,
    voucher_due_day: s.voucher_due_day ?? '',
    currency: s.currency ?? 'PKR',
    number_formats: Object.fromEntries(numberTypes.map((t) => [t.key, formatOf(t.key)])),
})

function submit() {
    if (!canManage.value) return
    form.put('/settings/fees', { preserveScroll: true })
}
</script>

<template>
    <Head title="Fee Settings" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Wallet class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Fee Settings</h1>
                <p :class="pageSubCls">Late-fee rules, the monthly voucher due day, currency and document number formats.</p>
            </div>
            <button type="button" :class="btnPrimary" :disabled="!canManage || form.processing" data-testid="settings-fees-save" @click="submit">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                {{ form.processing ? 'Saving…' : 'Save Settings' }}
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view fee settings, but your role does not allow changing them.</span></p>

        <form class="mt-4 space-y-4" @submit.prevent="submit">
            <section :class="sectionCls">
                <h2 :class="sectionTitleCls"><Wallet class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Late Fee &amp; Due Day</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label :class="labelCls" for="late_fee_amount">Late Fee Amount</label>
                        <input id="late_fee_amount" v-model="form.late_fee_amount" type="number" min="0" step="any" :class="inputCls" class="w-full" :disabled="!canManage" />
                        <p :class="helpCls">Added to a voucher paid after its due date (plus grace days). Set 0 for no late fee. Currently {{ fmtRs(form.late_fee_amount) }}.</p>
                        <p v-if="form.errors.late_fee_amount" :class="errCls">{{ form.errors.late_fee_amount }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="late_fee_grace_days">Grace Days</label>
                        <input id="late_fee_grace_days" v-model="form.late_fee_grace_days" type="number" min="0" max="31" step="1" :class="inputCls" class="w-full" :disabled="!canManage" />
                        <p :class="helpCls">Extra days after the due date before the late fee applies.</p>
                        <p v-if="form.errors.late_fee_grace_days" :class="errCls">{{ form.errors.late_fee_grace_days }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="voucher_due_day"><CalendarDays class="mr-1 inline h-4 w-4 text-slate-400" />Voucher Due Day</label>
                        <input id="voucher_due_day" v-model="form.voucher_due_day" type="number" min="1" max="31" step="1" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="10" />
                        <p :class="helpCls">Day of the month new vouchers fall due (1–31).</p>
                        <p v-if="form.errors.voucher_due_day" :class="errCls">{{ form.errors.voucher_due_day }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="currency"><Coins class="mr-1 inline h-4 w-4 text-slate-400" />Currency</label>
                        <input id="currency" v-model="form.currency" type="text" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="PKR" />
                        <p :class="helpCls">Currency code used for fee amounts at this campus.</p>
                        <p v-if="form.errors.currency" :class="errCls">{{ form.errors.currency }}</p>
                    </div>
                </div>
            </section>

            <section :class="sectionCls">
                <h2 :class="sectionTitleCls"><Hash class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Document Number Formats</h2>
                <p :class="noticeWarnCls" class="!mt-3">
                    <TriangleAlert class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>Changing a format only affects <strong>new</strong> documents created after saving. Existing inquiry, registration, admission, staff, voucher and receipt numbers never change.</span>
                </p>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-sm">
                        <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                            <tr>
                                <th class="whitespace-nowrap px-3 py-2.5 font-semibold">Document</th>
                                <th class="whitespace-nowrap px-3 py-2.5 font-semibold">Prefix</th>
                                <th class="whitespace-nowrap px-3 py-2.5 font-semibold">Digits</th>
                                <th class="whitespace-nowrap px-3 py-2.5 font-semibold">Example</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-night-border">
                            <tr v-for="t in numberTypes" :key="t.key">
                                <td class="px-3 py-3">
                                    <p class="font-medium">{{ t.label }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ t.help }}</p>
                                </td>
                                <td class="px-3 py-3">
                                    <input v-model="form.number_formats[t.key].prefix" type="text" :class="inputCls" class="w-32" :disabled="!canManage" :aria-label="`${t.label} prefix`" placeholder="FV-" />
                                    <p v-if="form.errors[`number_formats.${t.key}.prefix`]" :class="errCls">{{ form.errors[`number_formats.${t.key}.prefix`] }}</p>
                                </td>
                                <td class="px-3 py-3">
                                    <input v-model="form.number_formats[t.key].digits" type="number" min="1" max="12" step="1" :class="inputCls" class="w-24" :disabled="!canManage" :aria-label="`${t.label} digits`" />
                                    <p v-if="form.errors[`number_formats.${t.key}.digits`]" :class="errCls">{{ form.errors[`number_formats.${t.key}.digits`] }}</p>
                                </td>
                                <td class="px-3 py-3">
                                    <code class="rounded bg-slate-100 px-2 py-1 text-xs font-semibold dark:bg-night-page">{{ exampleNumber(form.number_formats[t.key], 1, t.key, branchCode) }}</code>
                                    <span class="ml-1 text-xs text-slate-400">next: {{ exampleNumber(form.number_formats[t.key], 2, t.key, branchCode) }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-if="form.errors.number_formats" :class="errCls">{{ form.errors.number_formats }}</p>
            </section>

            <div class="flex justify-end">
                <button type="submit" :class="btnPrimary" :disabled="!canManage || form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                    {{ form.processing ? 'Saving…' : 'Save Settings' }}
                </button>
            </div>
        </form>
    </AppLayout>
</template>
