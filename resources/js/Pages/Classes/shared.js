import { onMounted, onUnmounted, ref } from 'vue'

export const inputCls = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none transition focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20'

export const btnPrimary = 'inline-flex items-center gap-1.5 rounded-lg bg-rose-accent px-4 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-rose-accent-dark disabled:cursor-not-allowed disabled:opacity-50 dark:bg-cyan-accent dark:text-night dark:hover:opacity-90'

export const btnGhost = 'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium ring-1 transition disabled:cursor-not-allowed disabled:opacity-50 bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900'

export const cardCls = 'rounded-xl border border-slate-200 bg-white shadow-sm dark:border-night-border dark:bg-night-card'

export const iconBtnCls = 'rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-sky-100 text-sky-700 ring-sky-300 hover:bg-sky-200 hover:text-sky-800 dark:bg-sky-950/40 dark:text-sky-400 dark:ring-sky-900'

export const iconBtnDangerCls = 'rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-red-100 text-red-700 ring-red-300 hover:bg-red-200 hover:text-red-800 dark:bg-red-950/40 dark:text-red-400 dark:ring-red-900'

export function statusBadge(status) {
    const map = {
        admitted: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
        pending_admission: 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
        cancelled: 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/40 dark:text-red-300 dark:ring-red-900',
    }
    return map[status] ?? 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border'
}

export function progressBarCls(percent) {
    if (percent >= 100) return 'bg-red-500'
    if (percent >= 85) return 'bg-amber-500'
    return 'bg-rose-accent dark:bg-cyan-accent'
}

// Business-rule failures come back as abort(422, 'message') — a plain
// (non-Inertia) response. Without this hook Inertia would show its raw
// error modal; instead we intercept the 'invalid' event, pull the
// message out of the response and surface it as an inline banner.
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

    // Global Inertia events live on document ('inertia:invalid');
    // router.on() only covers internal events like 'navigate'.
    onMounted(() => document.addEventListener('inertia:invalid', onInvalid))
    onUnmounted(() => document.removeEventListener('inertia:invalid', onInvalid))

    return businessError
}

function extractMessage(data) {
    if (!data) return ''
    if (typeof data === 'object') return data.message ?? ''
    const html = String(data)
    // Laravel error pages (and Ignition in debug) carry the exception
    // message in the page; prefer a sentence that looks like one of our
    // business messages over the generic page title.
    const text = html
        .replace(/<script[\s\S]*?<\/script>/gi, ' ')
        .replace(/<style[\s\S]*?<\/style>/gi, ' ')
        .replace(/<[^>]+>/g, ' ')
        .replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&amp;/g, '&')
        .replace(/\s+/g, ' ')
    const patterns = [
        /(Section [^.]+\.)/,
        /(Class [^.]+\.)/,
        /(Student is already[^.]+\.)/,
        /(Duplicate section[^.]+\.)/,
        /(Capacity cannot[^.]+\.)/,
        /(One or more selected students[^.]+\.)/,
        /(The new class name[^.]+\.)/,
    ]
    for (const p of patterns) {
        const m = text.match(p)
        if (m) return m[1].trim()
    }
    return ''
}
