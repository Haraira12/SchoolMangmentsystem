// Step 7 Communication — shared helpers.
//
// DESIGN LOCK (Haraira): NO WhatsApp provider/API. Sharing uses the
// device native share sheet (Web Share API) with the PDF file attached;
// the user picks WhatsApp (or any app) themselves. Where file sharing
// is unavailable (most desktops), we fall back to: download the PDF +
// copy the message text, with a clear instructions modal. We only ever
// log that a share was initiated/confirmed ("Shared") — never a fake
// "delivered" status.
import { ref } from 'vue'
import { fmtDate, fmtRs, labelize } from '../Fees/shared'

export * from '../Fees/shared'

// ------------------------------------------------------------------
// Templates / placeholders
// ------------------------------------------------------------------
export const PLACEHOLDERS = [
    'student_name', 'guardian_name', 'class', 'section', 'voucher_no',
    'amount', 'due_date', 'receipt_no', 'remaining', 'school_name', 'month',
]

// Normalise placeholder lists coming from the backend: entries may be
// "student_name", "{student_name}" or {value|name|placeholder}.
export function normalizePlaceholders(list) {
    const raw = (list?.length ? list : PLACEHOLDERS).map((p) => {
        if (p && typeof p === 'object') return p.value ?? p.name ?? p.placeholder ?? ''
        return String(p ?? '')
    })
    const cleaned = raw.map((p) => p.replace(/[{}]/g, '').trim()).filter(Boolean)
    return [...new Set(cleaned.length ? cleaned : PLACEHOLDERS)]
}

// Replace {placeholder} tokens. Numeric amount/remaining are formatted
// as Rs, ISO due_date as a readable date. Unknown/empty values keep the
// token visible so staff notice before sending (preview honesty).
export function renderTemplate(body, data = {}) {
    if (!body) return ''
    return String(body).replace(/\{(\w+)\}/g, (match, key) => {
        let v = data[key]
        if (v === null || v === undefined || v === '') return match
        if ((key === 'amount' || key === 'remaining') && !Number.isNaN(Number(v)) && !String(v).startsWith('Rs')) {
            v = fmtRs(v)
        } else if (key === 'due_date' && /^\d{4}-\d{2}-\d{2}/.test(String(v))) {
            v = fmtDate(v)
        }
        return String(v)
    })
}

// Placeholders present in a body that we have no value for.
export function unfilledPlaceholders(body, data = {}) {
    const found = [...String(body ?? '').matchAll(/\{(\w+)\}/g)].map((m) => m[1])
    return [...new Set(found.filter((k) => data[k] === null || data[k] === undefined || data[k] === ''))]
}

export const sampleData = (schoolName = 'School Name') => ({
    student_name: 'Ahmed Ali',
    guardian_name: 'Muhammad Ali',
    class: '5',
    section: 'A',
    voucher_no: 'FV-2026-001',
    amount: 8500,
    due_date: '2026-12-15',
    receipt_no: 'RC-2026-001',
    remaining: 0,
    school_name: schoolName,
    month: 'December 2026',
})

// ------------------------------------------------------------------
// Type badges (voucher / payment / general / template types)
// ------------------------------------------------------------------
const typeBadgeMap = {
    voucher: 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950/40 dark:text-violet-300 dark:ring-violet-900',
    fee_voucher: 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950/40 dark:text-violet-300 dark:ring-violet-900',
    payment: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    fee_payment: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
    general: 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900',
    shared: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
}
export const typeBadgeCls = (type) =>
    `inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium ring-1 ${typeBadgeMap[String(type ?? '').toLowerCase()] ?? 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border'}`
export const typeLabel = (type) => labelize(type)

export const noticeCls = (kind) => kind === 'error'
    ? 'mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300'
    : kind === 'warn'
        ? 'mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-700 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300'
        : 'mt-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300'

// Insert a {placeholder} at the cursor of a textarea, restoring focus
// and caret position. Returns the new value via the setter callback.
export function insertPlaceholder(el, value, placeholder, setter) {
    const token = `{${placeholder}}`
    const current = value ?? ''
    if (!el) { setter(current + token); return }
    const start = el.selectionStart ?? current.length
    const end = el.selectionEnd ?? current.length
    setter(current.slice(0, start) + token + current.slice(end))
    requestAnimationFrame(() => {
        el.focus()
        const pos = start + token.length
        el.setSelectionRange(pos, pos)
    })
}

// ------------------------------------------------------------------
// Share-log API
// ------------------------------------------------------------------
function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? ''
}

export async function logShare(payload) {
    const res = await fetch('/communication/share-log', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: JSON.stringify(payload),
    })
    if (!res.ok) {
        let msg = `Share log failed (${res.status}).`
        try {
            const data = await res.json()
            msg = data.message ?? Object.values(data.errors ?? {}).flat()[0] ?? msg
        } catch { /* keep default */ }
        throw new Error(msg)
    }
    return res.json().catch(() => ({ ok: true }))
}

// ------------------------------------------------------------------
// Native share sheet + fallback
// ------------------------------------------------------------------
export async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text ?? '')
        return true
    } catch {
        return false
    }
}

function triggerDownload(blobUrl, filename) {
    const a = document.createElement('a')
    a.href = blobUrl
    a.download = filename
    document.body.appendChild(a)
    a.click()
    a.remove()
}

const safeFilename = (name) => String(name || 'document.pdf').replace(/[^\w.\-]+/g, '_')

// Fetch the PDF, then share it as a file via the native share sheet.
// Returns one of:
//   { result: 'shared' }                          — share sheet resolved
//   { result: 'cancelled' }                       — user dismissed it (do NOT log)
//   { result: 'fallback', copied, blobUrl, filename, text }
//        — no file-share support: PDF download triggered + message
//          copied (copied=false if clipboard was blocked). Caller
//          shows ShareFallbackModal and logs only when the user
//          confirms with "Done — Mark as Shared".
// Throws if the PDF itself cannot be fetched.
export async function sharePdf({ pdfUrl, filename, text, title }) {
    const res = await fetch(pdfUrl, { credentials: 'same-origin', headers: { Accept: 'application/pdf' } })
    if (!res.ok) throw new Error(`Could not prepare the PDF (${res.status}). Please try again.`)
    const blob = await res.blob()
    const name = safeFilename(filename)
    const file = new File([blob], name, { type: 'application/pdf' })

    let canShareFiles = false
    try { canShareFiles = !!(navigator.canShare && navigator.canShare({ files: [file] })) } catch { canShareFiles = false }

    if (canShareFiles && navigator.share) {
        try {
            await navigator.share({ files: [file], text, title })
            return { result: 'shared' }
        } catch (e) {
            if (e?.name === 'AbortError') return { result: 'cancelled' }
            // Any other share failure drops through to the fallback.
        }
    }

    const blobUrl = URL.createObjectURL(blob)
    triggerDownload(blobUrl, name)
    const copied = await copyText(text)
    return { result: 'fallback', copied, blobUrl, filename: name, text }
}

// Text-only share (Parent Communication / general re-share).
// Same result contract as sharePdf (fallback has blobUrl: null).
export async function shareText({ text, title }) {
    if (navigator.share) {
        try {
            await navigator.share({ text, title })
            return { result: 'shared' }
        } catch (e) {
            if (e?.name === 'AbortError') return { result: 'cancelled' }
        }
    }
    const copied = await copyText(text)
    return { result: 'fallback', copied, blobUrl: null, filename: null, text }
}

// ------------------------------------------------------------------
// Single-row share action (Vouchers / Payments / History re-share).
// item: { key, studentName, guardianName, guardianPhone,
//         referenceLabel, messageText, pdfUrl?, filename?, logPayload }
// Logs only after the share sheet resolves, or after the user
// confirms the manual fallback modal. Cancel logs nothing.
// ------------------------------------------------------------------
export function useShareAction({ title = 'Share', onLogged = null } = {}) {
    const preparingId = ref(null)
    const notice = ref(null) // { kind: 'success'|'warn'|'error', msg }
    const fallback = ref(null)
    const fallbackProcessing = ref(false)
    let pendingItem = null

    async function log(item) {
        try {
            await logShare(item.logPayload)
            notice.value = { kind: 'success', msg: `Shared with ${item.guardianName || item.studentName}${item.guardianPhone ? ' (' + item.guardianPhone + ')' : ''} — recorded in Message History.` }
            onLogged?.()
        } catch (e) {
            notice.value = { kind: 'warn', msg: `Shared with ${item.guardianName || item.studentName}, but the history log failed: ${e.message}` }
        }
    }

    async function run(item) {
        if (preparingId.value !== null) return
        notice.value = null
        preparingId.value = item.key
        try {
            const result = item.pdfUrl
                ? await sharePdf({ pdfUrl: item.pdfUrl, filename: item.filename, text: item.messageText, title })
                : await shareText({ text: item.messageText, title })
            if (result.result === 'cancelled') {
                notice.value = { kind: 'warn', msg: 'Share cancelled — nothing was logged.' }
            } else if (result.result === 'fallback') {
                pendingItem = item
                fallback.value = {
                    ...result,
                    guardianName: item.guardianName,
                    guardianPhone: item.guardianPhone,
                    studentName: item.studentName,
                }
            } else {
                await log(item)
            }
        } catch (e) {
            notice.value = { kind: 'error', msg: e.message ?? 'Sharing failed. Please try again.' }
        } finally {
            preparingId.value = null
        }
    }

    async function fallbackDone() {
        if (!pendingItem) return
        fallbackProcessing.value = true
        await log(pendingItem)
        fallbackProcessing.value = false
        fallback.value = null
        pendingItem = null
    }

    function fallbackClose() {
        fallback.value = null
        pendingItem = null
        notice.value = { kind: 'warn', msg: 'Closed without marking as shared — nothing was logged.' }
    }

    return { preparingId, notice, fallback, fallbackProcessing, run, fallbackDone, fallbackClose }
}
