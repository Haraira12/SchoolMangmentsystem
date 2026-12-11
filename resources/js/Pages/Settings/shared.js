// Step 9 General Settings — shared helpers (reuses Fees conventions).
export * from '../Fees/shared'

export const helpCls = 'mt-1 text-xs leading-relaxed text-slate-500 dark:text-slate-400'
export const sectionCls = 'rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card'
export const sectionTitleCls = 'flex items-center gap-2 text-base font-semibold'
export const pageSubCls = 'mt-0.5 text-sm text-slate-500 dark:text-slate-400'
export const noticeInfoCls = 'mt-4 flex gap-2.5 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-sm leading-relaxed text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200'
export const noticeWarnCls = 'mt-4 flex gap-2.5 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm leading-relaxed text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200'

// Options arrive as strings or {value,label}; keep the current value
// selectable even if the backend list does not contain it.
export function withCurrent(options, current) {
    const list = [...(options ?? [])]
    if (current !== '' && current !== null && current !== undefined
        && !list.some((o) => String(o.value) === String(current))) {
        list.unshift({ value: current, label: String(current) })
    }
    return list
}

export const truthy = (v) => v === true || v === 1 || v === '1'

// Example document number using the same shape as NumberGenerator:
// inquiry/registration/admission PREFIX-YYYY-0001; staff/receipt
// PREFIX-BRANCH-001; voucher PREFIX-BRANCH-YYYYMM-0001.
export function exampleNumber(format, n = 1, key = '', branchCode = 'MAIN') {
    const prefix = String(format?.prefix ?? '')
    const digits = Math.min(12, Math.max(1, Number(format?.digits) || 4))
    const sequence = String(n).padStart(digits, '0')
    const now = new Date()
    const year = now.getFullYear()
    const yearMonth = `${year}${String(now.getMonth() + 1).padStart(2, '0')}`

    if (['inquiry', 'registration', 'admission'].includes(key)) return `${prefix}-${year}-${sequence}`
    if (key === 'voucher') return `${prefix}-${branchCode}-${yearMonth}-${sequence}`
    if (['staff', 'receipt'].includes(key)) return `${prefix}-${branchCode}-${sequence}`
    return `${prefix}-${sequence}`
}
