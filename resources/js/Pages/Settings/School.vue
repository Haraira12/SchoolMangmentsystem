<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ImageUpload from './ImageUpload.vue'
import { Head, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import {
    Building2, CalendarDays, Coins, Globe, Info, Languages, LoaderCircle,
    Mail, MapPin, Phone, Save, School,
} from 'lucide-vue-next'
import {
    btnPrimary, errCls, helpCls, inputCls, labelCls, normalizeOptions,
    noticeInfoCls, pageSubCls, sectionCls, sectionTitleCls, useBusinessError, withCurrent,
} from './shared'

const props = defineProps({
    settings: { type: Object, default: () => ({}) },
    branch: { type: Object, default: () => ({}) },
    options: { type: Object, default: () => ({}) },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()
const s = props.settings ?? {}

const form = useForm({
    branch_id: s.branch_id ?? props.branch?.id ?? null,
    school_name: s.school_name ?? '',
    logo: null,
    remove_logo: false,
    address: s.address ?? '',
    phone: s.phone ?? '',
    email: s.email ?? '',
    session: s.session ?? '',
    timezone: s.timezone ?? '',
    date_format: s.date_format ?? '',
    currency: s.currency ?? '',
    language: s.language ?? '',
})

const logoPreview = ref(s.logo_url ?? null)
function onLogo(file) {
    form.logo = file
    form.remove_logo = false
    logoPreview.value = URL.createObjectURL(file)
}
function onRemoveLogo() {
    form.logo = null
    form.remove_logo = true
    logoPreview.value = null
}

const timezoneOptions = computed(() => withCurrent(normalizeOptions(props.options?.timezones), form.timezone))
const dateFormatOptions = computed(() => withCurrent(normalizeOptions(props.options?.date_formats), form.date_format))
const currencyOptions = computed(() => withCurrent(normalizeOptions(props.options?.currencies), form.currency))
const languageOptions = computed(() => withCurrent(normalizeOptions(props.options?.languages), form.language))

function submit() {
    if (!canManage.value) return
    // Multipart PUT via method spoofing (same pattern as Staff/Form.vue).
    form.transform((d) => ({ ...d, _method: 'put', remove_logo: d.remove_logo ? 1 : 0 }))
        .post('/settings/school', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => { form.logo = null; form.remove_logo = false },
        })
}
</script>

<template>
    <Head title="School/Campus Settings" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><School class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> School/Campus Settings</h1>
                <p :class="pageSubCls">School identity and regional defaults for {{ branch?.name ?? 'the current campus' }}<span v-if="branch?.code"> ({{ branch.code }})</span>. The name and logo appear in the header, on the login page and on printed documents.</p>
            </div>
            <button type="button" :class="btnPrimary" :disabled="!canManage || form.processing" data-testid="settings-school-save" @click="submit">
                <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                {{ form.processing ? 'Saving…' : 'Save Settings' }}
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view these settings, but your role does not allow changing them.</span></p>

        <form class="mt-4 space-y-4" @submit.prevent="submit">
            <section :class="sectionCls">
                <h2 :class="sectionTitleCls"><Building2 class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> School Identity</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label :class="labelCls" for="school_name">School Name</label>
                        <input id="school_name" v-model="form.school_name" type="text" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="e.g. Bright Future School" />
                        <p :class="helpCls">Shown in the top header, on the login page and at the top of vouchers, receipts and reports.</p>
                        <p v-if="form.errors.school_name" :class="errCls">{{ form.errors.school_name }}</p>
                    </div>
                    <div>
                        <ImageUpload
                            label="School Logo"
                            help="PNG or JPG works best. Shown in the header and on the login page; printed documents use it unless a separate print logo is set in Print Settings."
                            :preview-url="logoPreview"
                            :error="form.errors.logo ?? ''"
                            :disabled="!canManage"
                            :fallback-text="(form.school_name || 'S').trim().charAt(0).toUpperCase()"
                            @change="onLogo"
                            @remove="onRemoveLogo"
                        />
                    </div>
                    <div class="sm:col-span-2">
                        <label :class="labelCls" for="address"><MapPin class="mr-1 inline h-4 w-4 text-slate-400" />Address</label>
                        <textarea id="address" v-model="form.address" rows="2" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="Street, area, city"></textarea>
                        <p v-if="form.errors.address" :class="errCls">{{ form.errors.address }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="phone"><Phone class="mr-1 inline h-4 w-4 text-slate-400" />Phone</label>
                        <input id="phone" v-model="form.phone" type="tel" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="03XX-XXXXXXX" />
                        <p v-if="form.errors.phone" :class="errCls">{{ form.errors.phone }}</p>
                    </div>
                    <div class="sm:col-span-2">
                        <label :class="labelCls" for="email"><Mail class="mr-1 inline h-4 w-4 text-slate-400" />School Email</label>
                        <input id="email" v-model="form.email" type="email" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="info@school.edu.pk" />
                        <p v-if="form.errors.email" :class="errCls">{{ form.errors.email }}</p>
                    </div>
                </div>
            </section>

            <section :class="sectionCls">
                <h2 :class="sectionTitleCls"><Globe class="h-5 w-5 text-rose-accent dark:text-cyan-accent" /> Session &amp; Regional Defaults</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label :class="labelCls" for="session"><CalendarDays class="mr-1 inline h-4 w-4 text-slate-400" />Current Session</label>
                        <input id="session" v-model="form.session" type="text" :class="inputCls" class="w-full" :disabled="!canManage" placeholder="2026-27" />
                        <p :class="helpCls">Shown next to the campus name in the header and on printed documents.</p>
                        <p v-if="form.errors.session" :class="errCls">{{ form.errors.session }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="timezone">Timezone</label>
                        <select id="timezone" v-model="form.timezone" :class="inputCls" class="w-full" :disabled="!canManage">
                            <option value="">Select timezone…</option>
                            <option v-for="o in timezoneOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                        <p v-if="form.errors.timezone" :class="errCls">{{ form.errors.timezone }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="date_format">Date Format</label>
                        <select id="date_format" v-model="form.date_format" :class="inputCls" class="w-full" :disabled="!canManage">
                            <option value="">Select date format…</option>
                            <option v-for="o in dateFormatOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                        <p v-if="form.errors.date_format" :class="errCls">{{ form.errors.date_format }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="currency"><Coins class="mr-1 inline h-4 w-4 text-slate-400" />Currency</label>
                        <select id="currency" v-model="form.currency" :class="inputCls" class="w-full" :disabled="!canManage">
                            <option value="">Select currency…</option>
                            <option v-for="o in currencyOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                        <p v-if="form.errors.currency" :class="errCls">{{ form.errors.currency }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="language"><Languages class="mr-1 inline h-4 w-4 text-slate-400" />Language</label>
                        <select id="language" v-model="form.language" :class="inputCls" class="w-full" :disabled="!canManage">
                            <option value="">Select language…</option>
                            <option v-for="o in languageOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                        </select>
                        <p v-if="form.errors.language" :class="errCls">{{ form.errors.language }}</p>
                    </div>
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
