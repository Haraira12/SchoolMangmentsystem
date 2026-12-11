<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ToggleSwitch from './ToggleSwitch.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import {
    ExternalLink, Info, LayoutTemplate, LoaderCircle, MessageCircle,
    Phone, Save, Share2,
} from 'lucide-vue-next'
import {
    btnGhost, btnPrimary, errCls, helpCls, inputCls, labelCls, labelize,
    noticeInfoCls, pageSubCls, sectionCls, sectionTitleCls, truthy,
    useBusinessError,
} from './shared'

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    templates: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const s = props.settings ?? {}

const form = useForm({
    voucher_template_id: s.voucher_template_id ?? '',
    payment_template_id: s.payment_template_id ?? '',
    reminder_template_id: s.reminder_template_id ?? '',
    attach_pdf: truthy(s.attach_pdf ?? true),
    include_message_text: truthy(s.include_message_text ?? true),
    guardian_phone_format: s.guardian_phone_format ?? '',
})

const templatesFor = (types) => props.templates.filter((t) => types.includes(String(t.type ?? '').toLowerCase()))
const voucherTemplates = computed(() => {
    const list = templatesFor(['voucher', 'fee_voucher'])
    return list.length ? list : props.templates
})
const paymentTemplates = computed(() => {
    const list = templatesFor(['payment', 'fee_payment'])
    return list.length ? list : props.templates
})
const reminderTemplates = computed(() => {
    const list = templatesFor(['reminder', 'fee_reminder', 'general'])
    return list.length ? list : props.templates
})

function submit() {
    if (!canManage.value) return
    form.transform((d) => ({
        voucher_template_id: d.voucher_template_id || null,
        payment_template_id: d.payment_template_id || null,
        reminder_template_id: d.reminder_template_id || null,
        attach_pdf: d.attach_pdf ? 1 : 0,
        include_message_text: d.include_message_text ? 1 : 0,
        guardian_phone_format: d.guardian_phone_format,
    })).put('/settings/whatsapp', { preserveScroll: true })
}
</script>

<template>
    <Head title="WhatsApp Settings" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><MessageCircle class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> WhatsApp Settings</h1>
                <p :class="pageSubCls">Default message templates and sharing behaviour for vouchers, payment confirmations and fee reminders.</p>
            </div>
            <button type="button" :class="btnPrimary" :disabled="!canManage || form.processing" data-testid="settings-whatsapp-save" @click="submit">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                {{ form.processing ? 'Saving…' : 'Save Settings' }}
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view WhatsApp settings, but your role does not allow changing them.</span></p>

        <div :class="noticeInfoCls">
            <Share2 class="mt-0.5 h-4 w-4 shrink-0" />
            <span>
                This system has <strong>no WhatsApp provider or API account</strong> — there is no number, token or gateway to configure.
                When staff press <strong>Share</strong>, the device's own share sheet opens with the voucher/receipt PDF and message ready,
                and they choose WhatsApp (or any app) themselves. On computers without a share sheet, the PDF downloads and the message
                is copied so it can be pasted into WhatsApp Web. Shares are recorded in Message History as “Shared” — delivery is never faked.
            </span>
        </div>

        <form class="mt-4 space-y-4" @submit.prevent="submit">
            <section :class="sectionCls">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 :class="sectionTitleCls"><LayoutTemplate class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Default Templates</h2>
                    <Link href="/communication/templates" :class="btnGhost" title="Create or edit message templates">
                        Manage Templates <ExternalLink class="h-4 w-4" />
                    </Link>
                </div>
                <p :class="helpCls">The template pre-filled when sharing. Leave on “No default” to use the built-in message text.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label :class="labelCls" for="voucher_template_id">Fee Voucher Template</label>
                        <select id="voucher_template_id" v-model="form.voucher_template_id" :class="inputCls" class="w-full" :disabled="!canManage">
                            <option value="">No default (built-in message)</option>
                            <option v-for="t in voucherTemplates" :key="t.id" :value="t.id">{{ t.name }} ({{ labelize(t.type) }})</option>
                        </select>
                        <p v-if="form.errors.voucher_template_id" :class="errCls">{{ form.errors.voucher_template_id }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="payment_template_id">Payment Confirmation Template</label>
                        <select id="payment_template_id" v-model="form.payment_template_id" :class="inputCls" class="w-full" :disabled="!canManage">
                            <option value="">No default (built-in message)</option>
                            <option v-for="t in paymentTemplates" :key="t.id" :value="t.id">{{ t.name }} ({{ labelize(t.type) }})</option>
                        </select>
                        <p v-if="form.errors.payment_template_id" :class="errCls">{{ form.errors.payment_template_id }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="reminder_template_id">Fee Reminder Template</label>
                        <select id="reminder_template_id" v-model="form.reminder_template_id" :class="inputCls" class="w-full" :disabled="!canManage">
                            <option value="">No default (built-in message)</option>
                            <option v-for="t in reminderTemplates" :key="t.id" :value="t.id">{{ t.name }} ({{ labelize(t.type) }})</option>
                        </select>
                        <p v-if="form.errors.reminder_template_id" :class="errCls">{{ form.errors.reminder_template_id }}</p>
                    </div>
                </div>
                <p v-if="!templates.length" :class="helpCls" class="mt-3">
                    No templates exist yet — create them in
                    <Link href="/communication/templates" class="font-medium text-rose-accent hover:underline dark:text-cyan-accent">Communication &rarr; Templates</Link>,
                    then choose the defaults here.
                </p>
            </section>

            <section :class="sectionCls">
                <h2 :class="sectionTitleCls"><Share2 class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Sharing Behaviour</h2>
                <div class="mt-2 divide-y divide-slate-100 dark:divide-night-border">
                    <ToggleSwitch
                        v-model="form.attach_pdf"
                        label="Attach PDF when sharing"
                        description="Attach the voucher/receipt PDF file to the share sheet. Turn off to share message text only."
                        :disabled="!canManage"
                    />
                    <ToggleSwitch
                        v-model="form.include_message_text"
                        label="Include message text"
                        description="Include the template message text along with the PDF. Turn off to share the PDF on its own."
                        :disabled="!canManage"
                    />
                </div>
                <div class="mt-4 max-w-md">
                    <label :class="labelCls" for="guardian_phone_format"><Phone class="mr-1 inline h-4 w-4 text-slate-400" />Guardian Phone Format</label>
                    <input id="guardian_phone_format" v-model="form.guardian_phone_format" type="text" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="e.g. 03XX-XXXXXXX" />
                    <p :class="helpCls">How guardian phone numbers are expected to be written, so staff enter them consistently for sharing.</p>
                    <p v-if="form.errors.guardian_phone_format" :class="errCls">{{ form.errors.guardian_phone_format }}</p>
                </div>
            </section>

            <div class="flex justify-end">
                <button type="submit" :class="btnPrimary" :disabled="!canManage || form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                    {{ form.processing ? 'Saving…' : 'Save Settings' }}
                </button>
            </div>
        </form>
    </AppLayout>
</template>
