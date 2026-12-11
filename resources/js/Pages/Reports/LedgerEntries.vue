<script setup>
// Ledger entries table shared by LedgerShow (screen) and LedgerPrint
// (paper). Cancelled entries are struck through with their reason and
// do not affect the running balance; draft vouchers are badged
// "Draft — not due".
import { computed } from 'vue'
import {
    emptyRowCls, fmtDate, fmtRs, fmtSide, isCancelled, isDraft, labelize, num,
    reportBadgeCls, reportTableWrapCls, reportTdCls, reportThCls, tbodyRowCls, theadRowCls,
} from './shared'

const props = defineProps({
    entries: { type: Array, default: () => [] },
    summary: { type: Object, default: () => ({}) },
})

const hasTotals = computed(() =>
    props.summary && (props.summary.total_due !== undefined || props.summary.total_paid !== undefined))
</script>

<template>
    <div :class="reportTableWrapCls">
        <table class="w-full text-sm print:text-[11px]">
            <thead class="sticky top-0 border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700 print:static">
                <tr :class="theadRowCls">
                    <th :class="reportThCls">Date</th>
                    <th :class="reportThCls">Reference</th>
                    <th :class="reportThCls">Description</th>
                    <th :class="reportThCls" class="text-right">Debit</th>
                    <th :class="reportThCls" class="text-right">Credit</th>
                    <th :class="reportThCls" class="text-right">Balance</th>
                    <th :class="reportThCls">Status</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(e, i) in entries" :key="(e.reference ?? i) + '-' + (e.date ?? i)"
                    :class="[tbodyRowCls, isCancelled(e) ? 'opacity-60 print:opacity-70' : '']"
                >
                    <td :class="[reportTdCls, isCancelled(e) ? 'line-through' : '']" class="whitespace-nowrap align-top">{{ fmtDate(e.date) }}</td>
                    <td :class="reportTdCls" class="whitespace-nowrap align-top">
                        <span class="block font-medium" :class="isCancelled(e) ? 'line-through' : ''">{{ e.reference ?? '—' }}</span>
                        <span class="block text-xs capitalize text-slate-500 dark:text-slate-400 print:text-slate-600">{{ e.type === 'payment' ? 'Payment' : 'Voucher' }}</span>
                    </td>
                    <td :class="reportTdCls" class="min-w-44 align-top print:min-w-0">
                        <span class="block" :class="isCancelled(e) ? 'line-through' : ''">{{ e.description ?? '—' }}</span>
                        <span v-if="e.heads?.length" class="mt-1 block space-y-0.5 text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">
                            <span v-for="(h, hi) in e.heads" :key="hi" class="flex max-w-xs justify-between gap-6">
                                <span>{{ h.name }}</span><span class="tabular-nums">{{ fmtRs(h.amount) }}</span>
                            </span>
                        </span>
                        <span v-if="num(e.discount) > 0" class="mt-0.5 flex max-w-xs justify-between gap-6 text-xs text-emerald-600 dark:text-emerald-400 print:text-slate-700">
                            <span>Discount</span><span class="tabular-nums">− {{ fmtRs(e.discount) }}</span>
                        </span>
                        <span v-if="num(e.late_fee) > 0" class="mt-0.5 flex max-w-xs justify-between gap-6 text-xs text-amber-600 dark:text-amber-400 print:text-slate-700">
                            <span>Late Fee</span><span class="tabular-nums">+ {{ fmtRs(e.late_fee) }}</span>
                        </span>
                        <span v-if="e.type === 'payment' && e.method" class="mt-0.5 block text-xs text-slate-500 dark:text-slate-400 print:text-slate-600">
                            Paid via {{ labelize(e.method) }}
                        </span>
                        <span v-if="isCancelled(e) && e.cancel_reason" class="mt-1 block text-xs font-medium text-red-600 no-underline dark:text-red-400 print:text-red-700">
                            Cancelled — {{ e.cancel_reason }}
                        </span>
                    </td>
                    <td :class="[reportTdCls, isCancelled(e) ? 'line-through' : '']" class="whitespace-nowrap text-right align-top tabular-nums">{{ fmtSide(e.debit) }}</td>
                    <td :class="[reportTdCls, isCancelled(e) ? 'line-through' : '']" class="whitespace-nowrap text-right align-top tabular-nums text-emerald-600 dark:text-emerald-400 print:text-slate-900">{{ fmtSide(e.credit) }}</td>
                    <td :class="reportTdCls" class="whitespace-nowrap text-right align-top font-semibold tabular-nums">{{ e.balance === null || e.balance === undefined ? '—' : fmtRs(e.balance) }}</td>
                    <td :class="reportTdCls" class="align-top">
                        <span v-if="isDraft(e)" class="inline-block whitespace-nowrap rounded-full bg-sky-50 px-2 py-0.5 text-xs font-medium text-sky-700 ring-1 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900 print:bg-white print:text-slate-700 print:ring-slate-300">Draft — not due</span>
                        <span v-else-if="e.status" :class="reportBadgeCls(e.status)">{{ labelize(e.status) }}</span>
                        <span v-else>—</span>
                    </td>
                </tr>
                <tr v-if="!entries.length"><td colspan="7" :class="emptyRowCls">No fee vouchers or payments recorded for this student yet.</td></tr>
            </tbody>
            <tfoot v-if="entries.length && hasTotals">
                <tr class="border-t-2 border-slate-200 bg-rose-50/60 font-semibold dark:border-night-border dark:bg-night-page print:border-slate-400 print:bg-slate-50">
                    <td :class="reportTdCls" colspan="3">Totals (posted vouchers &amp; received payments)</td>
                    <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(summary.total_due ?? 0) }}</td>
                    <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(summary.total_paid ?? 0) }}</td>
                    <td :class="reportTdCls" class="whitespace-nowrap text-right tabular-nums">{{ fmtRs(summary.remaining ?? 0) }}</td>
                    <td :class="reportTdCls"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
