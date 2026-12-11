<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import PrintControls from './PrintControls.vue'
import PrintHeader from './PrintHeader.vue'
import VoucherCopy from './VoucherCopy.vue'
import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { copiesFromSettings, paperFromSettings, resolvePrintSettings } from '../../printSettings'
import { classSection, fmtDate, fmtMonth, fmtRs, labelize, studentOf } from './shared'

const props = defineProps({
    vouchers: { type: Array, default: () => [] },
    print: { type: Object, default: () => ({}) },
    school: { type: Object, default: () => ({}) },
    branch: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
    printSettings: { type: Object, default: null },
})
const ps = computed(() => resolvePrintSettings(props.printSettings, usePage().props))
const show = (key) => ps.value?.[key] !== false
const thermal = computed(() => String(props.print?.paper ?? paperFromSettings(ps.value) ?? 'a4').toLowerCase().includes('thermal'))
const copyOrder = ['school', 'student', 'bank']
const copies = computed(() => {
    const c = props.print?.copies
    const list = Array.isArray(c) ? c : typeof c === 'string' && c ? c.split(',') : (copiesFromSettings(ps.value) ?? copyOrder)
    const normalized = list.map((copy) => String(copy).trim().toLowerCase().replace(/\s+copy$/, ''))
        .filter((copy) => copyOrder.includes(copy))
    const selected = copyOrder.filter((copy) => normalized.includes(copy))
    return selected.length ? selected : ['school']
})
const docs = computed(() => props.vouchers.flatMap((v) => copies.value.map((copy) => ({ voucher: v, copy }))))
const isCancelled = (v) => (v.lifecycle_status ?? v.status) === 'cancelled'
</script>

<template>
    <AppLayout>
        <PrintControls :print="print" :print-settings="printSettings" />
        <p v-if="!vouchers.length" class="rounded-xl border border-slate-200 bg-white px-4 py-8 text-center text-sm text-slate-400 print:hidden dark:border-night-border dark:bg-night-card">No vouchers to print for this selection.</p>

        <!-- A4: one landscape page per voucher, copies side by side
             (School | Student | Bank) with dashed cut lines. -->
        <template v-if="!thermal">
            <section
                v-for="voucher in vouchers"
                :key="voucher.id"
                data-testid="voucher-sheet"
                class="voucher-sheet print-avoid-break relative mx-auto mb-6 overflow-hidden bg-white text-slate-900 shadow-sm print:mb-0 print:shadow-none"
            >
                <div v-if="isCancelled(voucher)" class="pointer-events-none absolute inset-0 z-10 flex items-center justify-center">
                    <span class="-rotate-12 text-6xl font-black uppercase tracking-widest text-red-500/20">Cancelled</span>
                </div>
                <div
                    class="grid h-full"
                    :style="{ gridTemplateColumns: `repeat(${copies.length}, minmax(0, 1fr))` }"
                >
                    <div v-for="(copy, index) in copies" :key="copy" class="relative min-w-0">
                        <span
                            v-if="index > 0"
                            aria-hidden="true"
                            class="absolute inset-y-0 left-0 z-10 border-l border-dashed border-slate-400"
                        ></span>
                        <VoucherCopy
                            :voucher="voucher"
                            :copy="copy"
                            :school="school"
                            :branch="branch"
                            :print-settings="ps"
                        />
                    </div>
                </div>
            </section>
        </template>

        <!-- Thermal (80mm): unchanged single-copy documents. -->
        <template v-else>
            <div v-for="(doc, i) in docs" :key="doc.voucher.id + '-' + doc.copy + '-' + i"
                class="thermal-doc print-avoid-break relative mx-auto mb-6 overflow-hidden bg-white p-3 text-xs text-slate-900 shadow-sm print:mb-0 print:shadow-none">
                <div v-if="isCancelled(doc.voucher)" class="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <span class="-rotate-12 text-5xl font-black uppercase tracking-widest text-red-500/20">Cancelled</span>
                </div>

                <PrintHeader :school="school" :branch="branch" title="Fee Voucher" :copy-label="labelize(doc.copy) + ' Copy'" :thermal="thermal" :print-settings="printSettings" />

                <div class="mt-3 grid grid-cols-1 gap-x-6 gap-y-1">
                    <p><span class="text-slate-500">Student:</span> <strong>{{ studentOf(doc.voucher).name }}</strong></p>
                    <p><span class="text-slate-500">Voucher No:</span> <strong>{{ doc.voucher.voucher_no ?? ('#' + doc.voucher.id) }}</strong></p>
                    <p><span class="text-slate-500">Class / Section:</span> {{ classSection(studentOf(doc.voucher)) }}<span v-if="show('show_roll_no')"> &bull; Roll {{ studentOf(doc.voucher).roll_no }}</span></p>
                    <p><span class="text-slate-500">Month:</span> {{ doc.voucher.month_label ?? fmtMonth(doc.voucher.month) }}</p>
                    <p v-if="show('show_admission_no')"><span class="text-slate-500">Admission No:</span> {{ studentOf(doc.voucher).admission_no }}</p>
                    <p v-if="show('show_due_date')"><span class="text-slate-500">Due Date:</span> <strong>{{ fmtDate(doc.voucher.due_date) }}</strong></p>
                    <p v-if="show('show_guardian_phone') && studentOf(doc.voucher).guardian_phone"><span class="text-slate-500">Guardian Phone:</span> {{ studentOf(doc.voucher).guardian_phone }}</p>
                    <p><span class="text-slate-500">Status:</span> {{ labelize(doc.voucher.lifecycle_status ?? doc.voucher.status) }}<span v-if="doc.voucher.status && doc.voucher.lifecycle_status && doc.voucher.status !== doc.voucher.lifecycle_status"> / {{ labelize(doc.voucher.status) }}</span></p>
                </div>

                <table class="mt-4 w-full border-collapse">
                    <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                        <tr class="border-y border-slate-300 text-left text-slate-500">
                            <th class="py-1.5 pr-2 font-semibold">Fee Head</th>
                            <th class="py-1.5 text-right font-semibold">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, j) in (doc.voucher.items ?? [])" :key="item.id ?? j" class="border-b border-slate-100">
                            <td class="py-1.5 pr-2">{{ item.name ?? labelize(item.fee_type) }}<span v-if="item.frequency" class="text-slate-400"> ({{ labelize(item.frequency) }})</span></td>
                            <td class="py-1.5 text-right">{{ fmtRs(item.amount) }}</td>
                        </tr>
                        <tr v-if="!(doc.voucher.items ?? []).length" class="border-b border-slate-100">
                            <td class="py-1.5 pr-2">Fee</td>
                            <td class="py-1.5 text-right">{{ fmtRs(doc.voucher.fee_amount) }}</td>
                        </tr>
                    </tbody>
                </table>

                <div class="mt-3 space-y-1">
                    <p class="flex justify-between"><span class="text-slate-500">Fee Amount</span><span>{{ fmtRs(doc.voucher.fee_amount) }}</span></p>
                    <p v-if="doc.voucher.discount" class="flex justify-between"><span class="text-slate-500">Discount</span><span>&minus; {{ fmtRs(doc.voucher.discount) }}</span></p>
                    <p v-if="doc.voucher.late_fee" class="flex justify-between"><span class="text-slate-500">Late Fee</span><span>+ {{ fmtRs(doc.voucher.late_fee) }}</span></p>
                    <p class="flex justify-between border-t border-slate-300 pt-1 font-bold"><span>Total Due</span><span>{{ fmtRs(doc.voucher.total_due) }}</span></p>
                    <p class="flex justify-between"><span class="text-slate-500">Paid</span><span>{{ fmtRs(doc.voucher.paid_amount ?? 0) }}</span></p>
                    <p class="flex justify-between font-semibold"><span>Remaining</span><span>{{ fmtRs(doc.voucher.remaining ?? doc.voucher.total_due) }}</span></p>
                </div>

                <p v-if="isCancelled(doc.voucher) && doc.voucher.cancel_reason" class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-red-700">
                    Cancelled — reason: {{ doc.voucher.cancel_reason }}
                </p>
                <p v-if="doc.voucher.posted_at" class="mt-2 text-xs text-slate-400">Posted: {{ fmtDate(doc.voucher.posted_at) }}</p>
                <p v-if="ps?.footer_text" class="mt-3 text-xs text-slate-500">{{ ps.footer_text }}</p>

                <div class="mt-8 grid grid-cols-2 gap-4">
                    <div><div class="border-t border-slate-400 pt-1 text-center text-xs text-slate-500">Parent / Guardian Signature</div></div>
                    <div>
                        <img v-if="ps?.signature_url" :src="ps.signature_url" alt="" class="mx-auto -mt-8 mb-1 h-8 object-contain" />
                        <div class="border-t border-slate-400 pt-1 text-center text-xs text-slate-500">School Office Signature &amp; Stamp</div>
                    </div>
                </div>
            </div>
        </template>
    </AppLayout>
</template>
