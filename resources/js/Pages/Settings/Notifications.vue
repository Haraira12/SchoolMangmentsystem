<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ToggleSwitch from './ToggleSwitch.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { computed } from 'vue'
import {
    Bell, CircleCheckBig, Clock, Info, LoaderCircle, MessageCircle, Save,
} from 'lucide-vue-next'
import {
    btnPrimary, noticeInfoCls, pageSubCls, sectionCls, sectionTitleCls,
    truthy, useBusinessError,
} from './shared'

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const s = props.settings ?? {}

const form = useForm({
    voucher_share_reminder: truthy(s.voucher_share_reminder ?? true),
    payment_confirmation_share: truthy(s.payment_confirmation_share ?? true),
    fee_reminder: truthy(s.fee_reminder ?? true),
    follow_up_alerts: truthy(s.follow_up_alerts ?? true),
})

function submit() {
    if (!canManage.value) return
    form.transform((d) => ({
        voucher_share_reminder: d.voucher_share_reminder ? 1 : 0,
        payment_confirmation_share: d.payment_confirmation_share ? 1 : 0,
        fee_reminder: d.fee_reminder ? 1 : 0,
        follow_up_alerts: d.follow_up_alerts ? 1 : 0,
    })).put('/settings/notifications', { preserveScroll: true })
}
</script>

<template>
    <Head title="Notification Settings" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Bell class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Notification Settings</h1>
                <p :class="pageSubCls">Choose which reminders and share prompts the system shows your staff.</p>
            </div>
            <button type="button" :class="btnPrimary" :disabled="!canManage || form.processing" data-testid="settings-notifications-save" @click="submit">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                {{ form.processing ? 'Saving…' : 'Save Settings' }}
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view notification settings, but your role does not allow changing them.</span></p>

        <div :class="noticeInfoCls">
            <Info class="mt-0.5 h-4 w-4 shrink-0" />
            <span>
                Nothing is ever sent automatically in the background — there is no WhatsApp provider, SMS gateway or email sender behind these switches.
                Each switch controls a real prompt inside the system: a share reminder for staff, or the follow-ups list on the dashboard.
                Staff still press <strong>Share</strong> themselves and pick WhatsApp from their device share sheet.
            </span>
        </div>

        <form class="mt-4" @submit.prevent="submit">
            <section :class="sectionCls">
                <h2 :class="sectionTitleCls"><Bell class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Reminders &amp; Prompts</h2>
                <div class="mt-2 divide-y divide-slate-100 dark:divide-night-border">
                    <div class="flex gap-3">
                        <MessageCircle class="mt-3 h-5 w-5 shrink-0 text-slate-400" />
                        <div class="min-w-0 flex-1">
                            <ToggleSwitch
                                v-model="form.voucher_share_reminder"
                                label="Voucher share reminders"
                                description="After vouchers are posted, staff are prompted to share them with parents from Communication → WhatsApp Voucher Notifications. Turning this off hides that prompt; vouchers can still be shared manually any time."
                                :disabled="!canManage"
                            />
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <CircleCheckBig class="mt-3 h-5 w-5 shrink-0 text-slate-400" />
                        <div class="min-w-0 flex-1">
                            <ToggleSwitch
                                v-model="form.payment_confirmation_share"
                                label="Payment confirmation sharing"
                                description="After a fee payment is collected, staff are prompted to share the receipt confirmation with the parent. Turning this off removes the prompt; receipts remain available in Fee Collection."
                                :disabled="!canManage"
                            />
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <Clock class="mt-3 h-5 w-5 shrink-0 text-slate-400" />
                        <div class="min-w-0 flex-1">
                            <ToggleSwitch
                                v-model="form.fee_reminder"
                                label="Fee reminders for overdue vouchers"
                                description="Overdue unpaid vouchers are highlighted for reminder sharing (using the Fee Reminder template from WhatsApp Settings). Reminders are shared by staff — they are never sent automatically."
                                :disabled="!canManage"
                            />
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <Bell class="mt-3 h-5 w-5 shrink-0 text-slate-400" />
                        <div class="min-w-0 flex-1">
                            <ToggleSwitch
                                v-model="form.follow_up_alerts"
                                label="Follow-up alerts on the dashboard"
                                description="Show the Follow-ups Due list (inquiry follow-ups due today or overdue) on the dashboard so staff see who to contact next."
                                :disabled="!canManage"
                            />
                        </div>
                    </div>
                </div>
            </section>

            <div class="mt-4 flex justify-end">
                <button type="submit" :class="btnPrimary" :disabled="!canManage || form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                    {{ form.processing ? 'Saving…' : 'Save Settings' }}
                </button>
            </div>
        </form>
    </AppLayout>
</template>
