import { onMounted, onUnmounted, ref } from 'vue'
import { router } from '@inertiajs/vue3'

export const inputCls = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20'
export const btnPrimary = 'inline-flex items-center gap-1.5 rounded-lg bg-rose-accent px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-rose-accent-dark disabled:cursor-not-allowed disabled:opacity-50 dark:bg-cyan-accent dark:text-night dark:hover:opacity-90'
export const btnGhost = 'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition disabled:cursor-not-allowed disabled:opacity-50 bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900'
export const btnDanger = 'inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50'
export const cardCls = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card'
export const filterBarCls = 'mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card'
export const tableWrapCls = 'mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card'
export const thCls = 'whitespace-nowrap px-3 py-2 font-semibold'
export const tdCls = 'px-3 py-2'
export const iconBtnCls = 'rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900'
export const iconBtnDangerCls = 'rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900'
export const labelCls = 'mb-1 block text-sm font-medium'
export const errCls = 'mt-1 text-xs text-red-600 dark:text-red-400'
export const checkCls = 'h-4 w-4 rounded border-slate-300 accent-rose-accent dark:accent-cyan-accent'

export const fmtRs = (v) => (v === null || v === undefined || v === '' ? '—' : 'Rs ' + Number(v).toLocaleString('en-PK', { maximumFractionDigits: 2 }))
export const num = (v) => Number(v ?? 0) || 0

export function fmtDate(v) {
    if (!v) return '—'
    const m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})/)
    if (!m) return String(v)
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']
    return `${Number(m[3])} ${months[Number(m[2]) - 1]} ${m[1]}`
}
export function fmtMonth(v) {
    if (!v) return '—'
    const m = String(v).match(/^(\d{4})-(\d{2})/)
    if (!m) return String(v)
    const months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
    return `${months[Number(m[2]) - 1]} ${m[1]}`
}
export const labelize = (v) => (v === null || v === undefined || v === '' ? '—' : String(v).replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()))

const badgeMap = {
    active: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    inactive: 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border',
    allocated: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    unallocated: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
    draft: 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900',
    posted: 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950/40 dark:text-violet-300 dark:ring-violet-900',
    cancelled: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    canceled: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    paid: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    partial: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
    partially_paid: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
    unpaid: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    pending: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
    overdue: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    received: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    completed: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
}
export function statusBadge(status) {
    return badgeMap[String(status ?? '').toLowerCase()] ?? 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border'
}
export const badgeCls = (status) => `inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1 ${statusBadge(status)}`

// Options may arrive as strings, {value,label}, {id,name} or {class}/{section}.
export function normalizeOptions(list, labelPrefix = '') {
    return (list ?? []).map((o) => {
        if (o === null || o === undefined) return null
        if (typeof o !== 'object') return { value: o, label: labelPrefix ? `${labelPrefix} ${o}` : String(o) }
        const value = o.value ?? o.id ?? o.class ?? o.section ?? o.name ?? o.month ?? ''
        let label = o.label ?? o.name ?? o.month_label ?? (o.class !== undefined && o.section !== undefined ? `${o.class}-${o.section}` : value)
        if (labelPrefix && o.label === undefined && o.name === undefined) label = `${labelPrefix} ${label}`
        return { value, label: String(label) }
    }).filter((o) => o && o.value !== '')
}

export function cleanParams(obj) {
    const out = {}
    for (const [k, v] of Object.entries(obj ?? {})) {
        if (v !== '' && v !== null && v !== undefined) out[k] = v
    }
    return out
}
export function applyFilters(path, params) {
    router.get(path, cleanParams(params), { preserveState: true, replace: true, preserveScroll: true })
}

// Voucher/student rows may nest the student or carry flat fields.
export function studentOf(row) {
    if (!row) return {}
    const s = row.student ?? {}
    return {
        id: s.id ?? row.student_id ?? row.id,
        name: s.name ?? row.student_name ?? row.name ?? '—',
        admission_no: s.admission_no ?? row.admission_no ?? '—',
        roll_no: s.roll_no ?? row.roll_no ?? '—',
        class: s.class ?? row.class ?? '—',
        section: s.section ?? row.section ?? '—',
        guardian_phone: s.guardian_phone ?? row.guardian_phone ?? '',
    }
}
export const classSection = (s) => (s?.class === '—' || s?.class === undefined ? '—' : `${s.class}${s.section && s.section !== '—' ? '-' + s.section : ''}`)

// Business-rule failures come back as abort(422, 'message') — intercept
// Inertia's 'invalid' event and show an inline banner instead of its
// raw error modal. Broad enough for fee/voucher/allocation messages.
export function useBusinessError() {
    const businessError = ref('')
    function onInvalid(event) {
        const response = event.detail.response
        if (response?.status !== 422) return
        event.preventDefault()
        businessError.value = extractMessage(response.data)
            || 'This action could not be completed. Please check the details and try again.'
        window.scrollTo({ top: 0, behavior: 'smooth' })
    }
    onMounted(() => document.addEventListener('inertia:invalid', onInvalid))
    onUnmounted(() => document.removeEventListener('inertia:invalid', onInvalid))
    return businessError
}

function extractMessage(data) {
    if (!data) return ''
    if (typeof data === 'object') {
        if (data.errors && typeof data.errors === 'object') {
            const msgs = Object.values(data.errors).flat().filter(Boolean)
            if (msgs.length) return msgs.join(' ')
        }
        return data.message ?? ''
    }
    const text = String(data)
        .replace(/<script[\s\S]*?<\/script>/gi, ' ')
        .replace(/<style[\s\S]*?<\/style>/gi, ' ')
        .replace(/<[^>]+>/g, ' ')
        .replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&amp;/g, '&')
        .replace(/\s+/g, ' ')
    // First sentence mentioning a fee-domain keyword reads like our
    // business message; skip generic framework sentences.
    const sentences = text.split(/(?<=[.!])\s+/)
    const keywords = /(fee|voucher|allocation|discount|late fee|student|structure|payment|amount|receipt|posted|draft|cancel|duplicate|already|exceed|greater|less than|not found|inactive|class|section|month|due)/i
    const generic = /(exception|stack trace|laravel|symfony|whoops|server error|not found\.?$|the given data was invalid)/i
    for (const s of sentences) {
        const t = s.trim()
        if (t.length >= 12 && t.length <= 300 && keywords.test(t) && !generic.test(t)) return t
    }
    return ''
}
