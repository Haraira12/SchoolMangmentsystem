// Step 8 Reports & Ledger — shared helpers.
// Reuses the Fees design tokens / formatters so reports match the rest
// of the app (v13 Burgundy Rose light, v14 Midnight dark).
import { fmtDate, fmtMonth, fmtRs, labelize, num } from '../Fees/shared'

export * from '../Fees/shared'

// ------------------------------------------------------------------
// Numbers / money (backend sends integer rupees)
// ------------------------------------------------------------------
export const fmtNum = (v) => (v === null || v === undefined || v === '' ? '—' : Number(v).toLocaleString('en-PK'))
export const fmtPct = (v) => (v === null || v === undefined || v === '' ? '—' : `${Number(v).toLocaleString('en-PK', { maximumFractionDigits: 1 })}%`)

// "5-A" style class/section label from a flat report row.
export const classLabel = (row) => {
    if (!row || row.class === null || row.class === undefined || row.class === '') return '—'
    return `${row.class}${row.section ? '-' + row.section : ''}`
}

// Paginated props arrive as {data, links, total, ...}; aggregate
// reports send a plain array. Normalise both to a row list.
export const rowsOf = (rows) => (Array.isArray(rows) ? rows : (rows?.data ?? []))
export const isPaginated = (rows) => !!rows && !Array.isArray(rows) && Array.isArray(rows.links)

// Date + time for shared_at / paid_at style timestamps.
export function fmtDateTime(v) {
    if (!v) return '—'
    const d = fmtDate(v)
    const t = String(v).match(/[T ](\d{2}):(\d{2})/)
    if (!t) return d
    let h = Number(t[1])
    const ampm = h >= 12 ? 'PM' : 'AM'
    h = h % 12 || 12
    return `${d}, ${h}:${t[2]} ${ampm}`
}

export const generatedLabel = () =>
    new Date().toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) +
    ', ' +
    new Date().toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })

// ------------------------------------------------------------------
// Summary cards: contract is [{label, value, sub}]. Values may be raw
// numbers (money or counts) or pre-formatted strings — format money
// labels as Rs, leave strings untouched.
// ------------------------------------------------------------------
const moneyLabel = /(collected|collection|due|pending|remaining|amount|revenue|balance|paid|outstanding|fee|cash|bank|card|online)/i
const countLabel = /(student|staff|voucher|receipt|payment|message|inquir|registration|admission|defaulter|count|present|absent|leave|late|total shares|shares)/i

export function summaryCards(summary) {
    const list = Array.isArray(summary)
        ? summary
        : Object.entries(summary ?? {}).map(([label, value]) => ({ label: labelize(label), value }))
    return list.filter(Boolean).map((c) => {
        const label = c.label ?? '—'
        let value = c.value
        if (typeof value === 'number' || (typeof value === 'string' && value !== '' && !Number.isNaN(Number(value)))) {
            const n = Number(value)
            value = moneyLabel.test(label) && !countLabel.test(label) ? fmtRs(n) : fmtNum(n)
        }
        return { label, value: value ?? '—', sub: c.sub ?? '', tone: c.tone ?? toneFor(label) }
    })
}

function toneFor(label) {
    const l = String(label).toLowerCase()
    if (/(pending|remaining|outstanding|defaulter|absent|overdue|unpaid)/.test(l)) return 'text-amber-600 dark:text-amber-400 print:text-amber-700'
    if (/(collected|paid|present|admitted|received)/.test(l)) return 'text-emerald-600 dark:text-emerald-400 print:text-emerald-700'
    return ''
}

// ------------------------------------------------------------------
// Active-filters line (print header + screen hint). `defs` maps a
// filter key to [label, formatter?]; empty/'all' values are skipped
// unless the formatter says otherwise.
// ------------------------------------------------------------------
export function filtersLine(filters, defs) {
    const parts = []
    for (const [key, [label, fmt]] of Object.entries(defs ?? {})) {
        const v = filters?.[key]
        if (v === null || v === undefined || v === '') continue
        const shown = fmt ? fmt(v) : v
        if (shown === null || shown === undefined || shown === '') continue
        parts.push(`${label}: ${shown}`)
    }
    return parts.length ? parts.join('  •  ') : 'All records'
}

export const monthFilterLabel = (v) => (v === 'all' ? 'All months' : fmtMonth(v))

// ------------------------------------------------------------------
// Badges not covered by the Fees map (attendance + message types)
// ------------------------------------------------------------------
const extraBadgeMap = {
    present: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    absent: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    leave: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
    late: 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900',
    half_day: 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950/40 dark:text-violet-300 dark:ring-violet-900',
    voucher: 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950/40 dark:text-violet-300 dark:ring-violet-900',
    payment: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    general: 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900',
    shared: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    admitted: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    withdrawn: 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border',
}
export const reportBadgeCls = (status) =>
    `inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1 ${extraBadgeMap[String(status ?? '').toLowerCase()] ?? ''}`.trimEnd() +
    (extraBadgeMap[String(status ?? '').toLowerCase()] ? '' : ' bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border')

// Ledger entry helpers ------------------------------------------------
export const isCancelled = (e) => String(e?.status ?? '').toLowerCase() === 'cancelled'
export const isDraft = (e) => String(e?.status ?? '').toLowerCase() === 'draft'
// Debit/credit may be 0/null on the opposite side — show a dash.
export const fmtSide = (v) => (num(v) === 0 ? '—' : fmtRs(v))

// Print-safe table wrapper: on paper the card chrome disappears and
// the table goes full width in plain black-on-white.
export const reportTableWrapCls =
    'mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card print:mt-3 print:overflow-visible print:rounded-none print:border-0 print:bg-white print:shadow-none'
export const reportThCls = 'whitespace-nowrap px-4 py-3 font-medium print:px-2 print:py-2 print:text-slate-700'
export const reportTdCls = 'px-4 py-2.5 print:px-2 print:py-1.5 print:text-slate-900'
export const theadRowCls =
    'border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-400 dark:border-night-border print:border-slate-300'
export const tbodyRowCls =
    'border-t border-slate-100 transition hover:bg-rose-50/50 dark:border-night-border dark:hover:bg-night-page print:border-slate-200 print:hover:bg-transparent'
export const emptyRowCls = 'px-4 py-10 text-center text-slate-400 print:py-6 print:text-slate-500'
