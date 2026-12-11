import { inputCls, btnPrimary, btnGhost, statusBadge, fmtRs, fmtDate } from '../Students/shared'

export { inputCls, btnPrimary, btnGhost, statusBadge, fmtRs, fmtDate }

const staffBadgeMap = {
    active: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    inactive: 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border',
    on_leave: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
    resigned: 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border',
    left: 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border',
    terminated: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    cancelled: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    deactivated: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
}

export function staffStatusBadge(status) {
    return staffBadgeMap[status] ?? 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border'
}

const attendanceBadgeMap = {
    present: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    absent: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    leave: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
    late: 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950/40 dark:text-violet-300 dark:ring-violet-900',
}

export function attendanceBadge(status) {
    return attendanceBadgeMap[status] ?? 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border'
}

export function initials(name) {
    if (!name) return '—'
    const parts = String(name).trim().split(/\s+/)
    return (parts[0]?.[0] ?? '') + (parts.length > 1 ? parts[parts.length - 1][0] : '')
}

// Normalise a select-options prop that may arrive as [{value,label}],
// ['a','b'], or an assoc map {value: 'Label'} (how the backend sends
// DEPARTMENTS / STATUSES) into [{value, label}].
export function toOptions(v) {
    if (!v) return []
    if (Array.isArray(v)) {
        return v.map((o) => (typeof o === 'object' ? { value: o.value, label: o.label ?? o.value } : { value: o, label: o }))
    }
    if (typeof v === 'object') return Object.entries(v).map(([value, label]) => ({ value, label }))
    return []
}
