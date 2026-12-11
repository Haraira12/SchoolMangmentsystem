<script setup>
import { computed } from 'vue'
import { classSection, fmtDate, fmtMonth, labelize, num, studentOf } from './shared'

const props = defineProps({
    voucher: { type: Object, default: () => ({}) },
    copy: { type: String, default: 'school' },
    school: { type: Object, default: () => ({}) },
    branch: { type: Object, default: () => ({}) },
    printSettings: { type: Object, default: null },
    compact: { type: Boolean, default: false },
})

const ps = computed(() => props.printSettings ?? {})
const show = (key) => ps.value?.[key] !== false
const student = computed(() => studentOf(props.voucher))
const accent = computed(() => (/^#[0-9a-f]{3,8}$/i.test(ps.value?.accent_color ?? '') ? ps.value.accent_color : '#be123c'))
const logoUrl = computed(() => ps.value?.print_logo_url ?? props.school?.logo_url ?? null)
const initial = computed(() => (props.school?.name ?? 'S').trim().charAt(0).toUpperCase() || 'S')
const copyLabel = computed(() => `${labelize(props.copy)} Copy`)
const accountNumber = computed(() => String(ps.value?.bank_account_number ?? '').trim())
const bankName = computed(() => String(ps.value?.bank_name ?? '').trim())
const addressLine = computed(() => props.school?.address ?? props.branch?.address ?? '')
const phoneLine = computed(() => [props.school?.phone ?? props.branch?.phone, props.school?.email ?? props.branch?.email].filter(Boolean).join(' · '))
const branchLine = computed(() => [
    props.branch?.name ? props.branch.name + (props.branch?.code ? ` (${props.branch.code})` : '') : '',
    (props.branch?.session ?? props.school?.session) ? `Session ${props.branch?.session ?? props.school?.session}` : '',
].filter(Boolean).join(' · '))
const classValue = computed(() => {
    const base = classSection(student.value)
    return show('show_roll_no') && student.value.roll_no !== '—' ? `${base} · Roll ${student.value.roll_no}` : base
})
const fields = computed(() => [
    ['Issue Date', fmtDate(props.voucher.issue_date ?? props.voucher.posted_at)],
    ...(show('show_due_date') ? [['Due Date', fmtDate(props.voucher.due_date)]] : []),
    ['Fee Month', props.voucher.month_label ?? fmtMonth(props.voucher.month)],
    ...(show('show_admission_no') ? [['Admission No', student.value.admission_no]] : []),
    ['Invoice No', props.voucher.voucher_no ?? `#${props.voucher.id ?? ''}`],
    ['Name', student.value.name],
    ['Class', classValue.value],
    ...(show('show_guardian_phone') && student.value.guardian_phone ? [['Guardian Phone', student.value.guardian_phone]] : []),
])
const particulars = computed(() => {
    const items = (props.voucher.items ?? []).length
        ? props.voucher.items.map((item) => ({
            name: item.name ?? item.head_name ?? labelize(item.fee_type),
            detail: item.frequency ? labelize(item.frequency) : '',
            amount: num(item.amount),
        }))
        : [{ name: 'Fee', detail: '', amount: num(props.voucher.fee_amount) }]
    if (num(props.voucher.discount)) items.push({ name: 'Discount', detail: '', amount: -num(props.voucher.discount) })
    if (num(props.voucher.late_fee)) items.push({ name: 'Late Fee', detail: '', amount: num(props.voucher.late_fee) })
    return items
})
const blankRows = computed(() => Math.max(0, 8 - particulars.value.length))
const money = (value) => Number(value ?? 0).toLocaleString('en-PK', { maximumFractionDigits: 2 })
const signedMoney = (value) => `${num(value) < 0 ? '-' : ''}${money(Math.abs(num(value)))}`
const isCancelled = computed(() => (props.voucher.lifecycle_status ?? props.voucher.status) === 'cancelled')
</script>

<template>
    <article
        data-testid="voucher-copy"
        :data-copy="copy"
        class="flex h-full min-w-0 flex-col bg-white text-slate-900"
        :class="compact ? 'px-2.5 py-2 text-[9px] leading-tight' : 'px-4 py-3 text-[11px] leading-tight'"
    >
        <!-- Account number (Print Settings; blank line when not set) -->
        <div class="flex items-end gap-1.5" :class="compact ? 'min-h-4' : 'min-h-5'">
            <span class="shrink-0 font-semibold">Account No.</span>
            <span v-if="accountNumber" class="min-w-0 flex-1 truncate border-b border-slate-400 pb-0.5 font-bold" :class="compact ? 'text-[8px]' : 'tracking-wide'" :title="accountNumber">{{ accountNumber }}</span>
            <span v-else class="h-4 min-w-16 flex-1 border-b border-slate-400" aria-label="Account number blank"></span>
        </div>

        <!-- Copy label + white-label school identity -->
        <div class="mt-1.5 text-center">
            <p class="font-bold uppercase tracking-wide" :class="compact ? 'text-[10px]' : 'text-xs'" :style="{ color: accent }">{{ copyLabel }}</p>
            <div class="mt-1 flex items-center justify-center gap-2">
                <img v-if="logoUrl" :src="logoUrl" alt="" class="shrink-0 rounded object-contain" :class="compact ? 'h-7 w-7' : 'h-10 w-10'" />
                <span v-else class="flex shrink-0 items-center justify-center rounded font-bold text-white" :class="compact ? 'h-7 w-7 text-sm' : 'h-10 w-10 text-lg'" :style="{ backgroundColor: accent }">{{ initial }}</span>
                <p class="min-w-0 text-left font-bold leading-tight" :class="compact ? 'text-[13px]' : 'text-[17px]'" :style="{ color: accent }">{{ school?.name ?? 'School Name' }}</p>
            </div>
            <p v-if="branchLine" class="mt-0.5 text-slate-600">{{ branchLine }}</p>
            <p v-if="addressLine" class="text-slate-600">{{ addressLine }}</p>
            <p v-if="phoneLine" class="text-slate-500">{{ phoneLine }}</p>
            <p v-if="ps?.header_text" class="text-slate-500">{{ ps.header_text }}</p>
            <p class="mt-1 font-semibold uppercase tracking-[0.18em] text-slate-700">Fee Voucher</p>
        </div>

        <!-- Voucher / student fields -->
        <dl class="mt-2 border-y border-slate-300 py-1.5" :class="compact ? 'space-y-0.5' : 'space-y-1'">
            <div v-for="[label, value] in fields" :key="label" class="flex items-baseline justify-between gap-2">
                <dt class="shrink-0 text-slate-500">{{ label }}:-</dt>
                <dd class="min-w-0 truncate text-right font-semibold" :title="String(value ?? '')">{{ value ?? '—' }}</dd>
            </div>
        </dl>

        <!-- Bank name (Print Settings; blank line when not set) -->
        <div class="mt-1.5 flex min-h-5 items-end justify-center gap-1.5 text-center">
            <span class="shrink-0 text-slate-500">Bank:</span>
            <span v-if="bankName" class="min-w-0 truncate font-bold" :title="bankName">{{ bankName }}</span>
            <span v-else class="h-4 w-28 border-b border-slate-400" aria-label="Bank name blank"></span>
        </div>

        <!-- Particulars, reference-style numbered rows -->
        <table class="mt-1.5 w-full border-collapse">
            <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                <tr class="border-y text-left" :style="{ borderColor: accent }">
                    <th class="py-1 pr-1 font-semibold" :class="compact ? 'w-5' : 'w-8'">Sr#</th>
                    <th class="py-1 pr-1 font-semibold">Particulars</th>
                    <th class="py-1 text-right font-semibold" :class="compact ? 'w-14' : 'w-20'">Amount (Rs.)</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(item, index) in particulars" :key="`${item.name}-${index}`" class="border-b border-slate-200">
                    <td class="py-1 pr-1 align-top text-slate-500">{{ index + 1 }}</td>
                    <td class="py-1 pr-1 align-top">
                        {{ item.name }}<span v-if="item.detail" class="text-slate-400"> ({{ item.detail }})</span>
                    </td>
                    <td class="py-1 text-right align-top tabular-nums">{{ signedMoney(item.amount) }}</td>
                </tr>
                <tr v-for="index in blankRows" :key="`blank-${index}`" class="border-b border-slate-100" aria-hidden="true">
                    <td class="py-1 pr-1 text-slate-300">{{ particulars.length + index }}</td>
                    <td class="py-1">&nbsp;</td>
                    <td class="py-1">&nbsp;</td>
                </tr>
            </tbody>
        </table>

        <!-- Totals -->
        <div class="mt-2 space-y-0.5">
            <p class="flex justify-between border-y py-1 font-bold" :class="compact ? 'text-[11px]' : 'text-[13px]'" :style="{ borderColor: accent }">
                <span>Total Amount:-</span><span>Rs {{ money(voucher.total_due) }}</span>
            </p>
            <template v-if="num(voucher.paid_amount) > 0">
                <p class="flex justify-between text-slate-600"><span>Paid</span><span>Rs {{ money(voucher.paid_amount) }}</span></p>
                <p class="flex justify-between font-semibold"><span>Remaining</span><span>Rs {{ money(voucher.remaining ?? voucher.total_due) }}</span></p>
            </template>
            <p class="flex justify-between text-slate-500">
                <span>Status</span>
                <span>{{ labelize(voucher.lifecycle_status ?? voucher.status) }}<span v-if="voucher.status && voucher.lifecycle_status && voucher.status !== voucher.lifecycle_status"> / {{ labelize(voucher.status) }}</span></span>
            </p>
            <p v-if="isCancelled && voucher.cancel_reason" class="rounded border border-red-200 bg-red-50 px-2 py-1 text-red-700">
                Cancelled — {{ voucher.cancel_reason }}
            </p>
        </div>

        <!-- Footer + signature / stamp -->
        <div class="mt-auto pt-3">
            <p v-if="ps?.footer_text" class="mb-2 text-center text-slate-500">{{ ps.footer_text }}</p>
            <div class="grid grid-cols-2 gap-3">
                <div class="pt-5">
                    <div class="border-t border-slate-400 pt-1 text-center text-slate-500">Parent / Guardian Signature</div>
                </div>
                <div>
                    <img v-if="ps?.signature_url" :src="ps.signature_url" alt="" class="mx-auto mb-0.5 h-6 max-w-full object-contain" />
                    <div v-else class="h-6" aria-hidden="true"></div>
                    <div class="border-t border-slate-400 pt-1 text-center text-slate-500">School Office Signature &amp; Stamp</div>
                </div>
            </div>
        </div>
    </article>
</template>
