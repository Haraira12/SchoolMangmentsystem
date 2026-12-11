// Step 9 — print settings shared by every printable document.
// The backend may share these as page prop `printSettings` (camelCase)
// or `print_settings`, with snake_case or camelCase field names.
// normalizePrintSettings() returns null when nothing is shared, so
// existing print pages keep their previous behaviour untouched.

const pick = (obj, ...keys) => {
    for (const k of keys) {
        if (obj?.[k] !== undefined && obj?.[k] !== null) return obj[k]
    }
    return undefined
}
const boolOrUndef = (v) => (v === undefined ? undefined : !!v && v !== '0' && v !== 0)

export function normalizePrintSettings(raw) {
    if (!raw || typeof raw !== 'object' || !Object.keys(raw).length) return null
    const ps = {
        print_logo_url: pick(raw, 'print_logo_url', 'printLogoUrl', 'logo_url', 'logoUrl') ?? null,
        signature_url: pick(raw, 'signature_url', 'signatureUrl') ?? null,
        header_text: pick(raw, 'header_text', 'headerText') ?? '',
        footer_text: pick(raw, 'footer_text', 'footerText') ?? '',
        accent_color: pick(raw, 'accent_color', 'accentColor') ?? '',
        paper_size: pick(raw, 'paper_size', 'paperSize', 'paper') ?? '',
        bank_name: pick(raw, 'bank_name', 'bankName') ?? '',
        bank_account_number: pick(raw, 'bank_account_number', 'bankAccountNumber', 'account_number', 'accountNumber') ?? '',
        copy_school: boolOrUndef(pick(raw, 'copy_school', 'copySchool')),
        copy_student: boolOrUndef(pick(raw, 'copy_student', 'copyStudent')),
        copy_bank: boolOrUndef(pick(raw, 'copy_bank', 'copyBank')),
        show_guardian_phone: boolOrUndef(pick(raw, 'show_guardian_phone', 'showGuardianPhone')),
        show_admission_no: boolOrUndef(pick(raw, 'show_admission_no', 'showAdmissionNo')),
        show_roll_no: boolOrUndef(pick(raw, 'show_roll_no', 'showRollNo')),
        show_due_date: boolOrUndef(pick(raw, 'show_due_date', 'showDueDate')),
    }
    return ps
}

// Explicit page prop wins; otherwise fall back to the shared prop.
export function resolvePrintSettings(explicit, pageProps) {
    return normalizePrintSettings(explicit)
        ?? normalizePrintSettings(pageProps?.printSettings)
        ?? normalizePrintSettings(pageProps?.print_settings)
        ?? null
}

// ['school','student','bank'] subset from copy_* toggles, or null
// when no copy toggle was shared (caller keeps its old default).
export function copiesFromSettings(ps) {
    if (!ps) return null
    if (ps.copy_school === undefined && ps.copy_student === undefined && ps.copy_bank === undefined) return null
    const copies = []
    if (ps.copy_school) copies.push('school')
    if (ps.copy_student) copies.push('student')
    if (ps.copy_bank) copies.push('bank')
    return copies.length ? copies : ['school']
}

export function paperFromSettings(ps) {
    const v = String(ps?.paper_size ?? '').trim().toLowerCase()
    return v || null
}

// Communication (WhatsApp) settings, same sharing convention.
export function resolveCommunicationSettings(explicit, pageProps) {
    const raw = explicit ?? pageProps?.communicationSettings ?? pageProps?.communication_settings ?? null
    if (!raw || typeof raw !== 'object' || !Object.keys(raw).length) return null
    return {
        voucher_template_id: pick(raw, 'voucher_template_id', 'voucherTemplateId') ?? null,
        payment_template_id: pick(raw, 'payment_template_id', 'paymentTemplateId') ?? null,
        reminder_template_id: pick(raw, 'reminder_template_id', 'reminderTemplateId') ?? null,
        attach_pdf: boolOrUndef(pick(raw, 'attach_pdf', 'attachPdf')),
        include_message_text: boolOrUndef(pick(raw, 'include_message_text', 'includeMessageText')),
        guardian_phone_format: pick(raw, 'guardian_phone_format', 'guardianPhoneFormat') ?? '',
    }
}
