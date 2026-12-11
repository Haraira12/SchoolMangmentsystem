<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import PrintControls from './PrintControls.vue'
import PrintHeader from './PrintHeader.vue'
import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { paperFromSettings, resolvePrintSettings } from '../../printSettings'
import { classSection, fmtDate, fmtMonth, fmtRs, labelize, studentOf } from './shared'

const props = defineProps({
    payment: { type: Object, default: () => ({}) },
    voucher: { type: Object, default: () => ({}) },
    student: { type: Object, default: null },
    balance_after: { type: [Number, String], default: null },
    print: { type: Object, default: () => ({}) },
    school: { type: Object, default: () => ({}) },
    branch: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
    printSettings: { type: Object, default: null },
})
const ps = computed(() => resolvePrintSettings(props.printSettings, usePage().props))
const show = (key) => ps.value?.[key] !== false
const thermal = computed(() => String(props.print?.paper ?? paperFromSettings(ps.value) ?? 'a4').toLowerCase().includes('thermal'))
const p = computed(() => props.payment ?? {})
const v = computed(() => props.voucher ?? p.value.voucher ?? {})
const student = computed(() => studentOf({ student: props.student ?? v.value.student ?? p.value.student, ...v.value }))
const cancelled = computed(() => p.value.status === 'cancelled')
const balanceAfter = computed(() => props.balance_after ?? v.value.remaining ?? null)
</script>

<template>
    <AppLayout>
        <PrintControls :print="print" :show-copies="false" :print-settings="printSettings" />

        <div class="print-avoid-break relative mx-auto overflow-hidden bg-white text-slate-900 shadow-sm print:shadow-none"
            :class="thermal ? 'thermal-doc p-3 text-xs' : 'max-w-2xl p-8 text-sm'">
            <div v-if="cancelled" class="pointer-events-none absolute inset-0 flex items-center justify-center">
                <span class="-rotate-12 text-5xl font-black uppercase tracking-widest text-red-500/20">Cancelled</span>
            </div>

            <PrintHeader :school="school" :branch="branch" title="Fee Receipt" :thermal="thermal" :print-settings="printSettings" />

            <div class="mt-3 grid gap-x-6 gap-y-1" :class="thermal ? 'grid-cols-1' : 'grid-cols-2'">
                <p><span class="text-slate-500">Receipt No:</span> <strong>{{ p.receipt_no ?? ('#' + p.id) }}</strong></p>
                <p><span class="text-slate-500">Date:</span> {{ fmtDate(p.paid_at) }}</p>
                <p><span class="text-slate-500">Student:</span> <strong>{{ student.name }}</strong></p>
                <p><span class="text-slate-500">Voucher No:</span> {{ v.voucher_no ?? p.voucher_no ?? '—' }}</p>
                <p><span class="text-slate-500">Class / Section:</span> {{ classSection(student) }}<span v-if="show('show_roll_no')"> &bull; Roll {{ student.roll_no }}</span></p>
                <p><span class="text-slate-500">Month:</span> {{ v.month_label ?? fmtMonth(v.month) }}</p>
                <p v-if="show('show_admission_no')"><span class="text-slate-500">Admission No:</span> {{ student.admission_no }}</p>
                <p v-if="show('show_guardian_phone') && student.guardian_phone"><span class="text-slate-500">Guardian Phone:</span> {{ student.guardian_phone }}</p>
                <p v-if="show('show_due_date') && v.due_date"><span class="text-slate-500">Voucher Due Date:</span> {{ fmtDate(v.due_date) }}</p>
                <p><span class="text-slate-500">Method:</span> {{ labelize(p.method) }}</p>
            </div>

            <div class="mt-4 space-y-1 border-y border-slate-300 py-3" :class="thermal ? '' : 'ml-auto w-72'">
                <p v-if="v.total_due !== undefined" class="flex justify-between"><span class="text-slate-500">Voucher Total Due</span><span>{{ fmtRs(v.total_due) }}</span></p>
                <p class="flex justify-between text-base font-bold"><span>Amount Received</span><span>{{ fmtRs(p.amount) }}</span></p>
                <p v-if="balanceAfter !== null" class="flex justify-between font-semibold"><span>Balance After Payment</span><span>{{ fmtRs(balanceAfter) }}</span></p>
                <p v-if="p.status" class="flex justify-between"><span class="text-slate-500">Status</span><span>{{ labelize(p.status) }}</span></p>
            </div>

            <p v-if="cancelled && p.cancel_reason" class="mt-3 rounded border border-red-200 bg-red-50 px-3 py-2 text-red-700">
                Cancelled — reason: {{ p.cancel_reason }}
            </p>
            <p class="mt-3 text-xs text-slate-400">Received with thanks. Please keep this receipt for your record.</p>
            <p v-if="ps?.footer_text" class="mt-2 text-xs text-slate-500">{{ ps.footer_text }}</p>

            <div class="mt-10 grid grid-cols-2 gap-8" :class="thermal ? 'mt-8 gap-4' : ''">
                <div><div class="border-t border-slate-400 pt-1 text-center text-xs text-slate-500">Received By</div></div>
                <div>
                    <img v-if="ps?.signature_url" :src="ps.signature_url" alt="" class="mx-auto -mt-8 mb-1 h-8 object-contain" />
                    <div class="border-t border-slate-400 pt-1 text-center text-xs text-slate-500">School Office Signature &amp; Stamp</div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
