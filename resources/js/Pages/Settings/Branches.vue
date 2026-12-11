<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import SettingsModal from './SettingsModal.vue'
import ToggleSwitch from './ToggleSwitch.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import {
    GraduationCap, Info, LoaderCircle, Network, Pencil, Plus, Power,
    Save, Search, Users, UserCog,
} from 'lucide-vue-next'
import {
    badgeCls, btnGhost, btnPrimary, errCls, helpCls, iconBtnCls, inputCls,
    labelCls, noticeInfoCls, pageSubCls, tableWrapCls, tdCls, thCls,
    truthy, useBusinessError,
} from './shared'

const props = defineProps({
    branches: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
    current_branch_id: { type: [Number, String], default: null },
})
const canManage = computed(() => props.can?.manage ?? false)
const canCreate = computed(() => props.can?.create ?? canManage.value)
const businessError = useBusinessError()

const search = ref('')
const rows = computed(() => {
    const q = search.value.trim().toLowerCase()
    if (!q) return props.branches
    return props.branches.filter((b) => [b.name, b.code, b.email, b.phone, b.session]
        .some((v) => String(v ?? '').toLowerCase().includes(q)))
})

const blank = () => ({
    name: '', code: '', address: '', phone: '', email: '', session: '',
    timezone: '', date_format: '', currency: '', language: '',
})
const form = useForm(blank())
const editing = ref(null) // branch row or null (create)
const modalOpen = ref(false)

function openCreate() {
    editing.value = null
    form.reset()
    Object.assign(form, blank())
    form.clearErrors()
    modalOpen.value = true
}
function openEdit(branch) {
    editing.value = branch
    form.clearErrors()
    Object.assign(form, {
        name: branch.name ?? '', code: branch.code ?? '', address: branch.address ?? '',
        phone: branch.phone ?? '', email: branch.email ?? '', session: branch.session ?? '',
        timezone: branch.timezone ?? '', date_format: branch.date_format ?? '',
        currency: branch.currency ?? '', language: branch.language ?? '',
    })
    modalOpen.value = true
}
function submit() {
    const opts = { preserveScroll: true, onSuccess: () => { modalOpen.value = false } }
    if (editing.value) form.put(`/administration/branches/${editing.value.id}`, opts)
    else form.post('/administration/branches', opts)
}

const togglingId = ref(null)
function toggleStatus(branch) {
    const next = !truthy(branch.is_active)
    if (!next && !confirm(`Deactivate branch "${branch.name}"? Its users will not be able to work in this branch until it is activated again.`)) return
    togglingId.value = branch.id
    router.patch(`/administration/branches/${branch.id}/status`, { is_active: next }, {
        preserveScroll: true,
        onFinish: () => { togglingId.value = null },
    })
}
</script>

<template>
    <Head title="Branch Management" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><Network class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Branch Management</h1>
                <p :class="pageSubCls">Every campus keeps its own settings and data. Add as many branches as you need — switch between them from the sidebar.</p>
            </div>
            <button v-if="canCreate" type="button" :class="btnPrimary" data-testid="branch-add-btn" @click="openCreate">
                <Plus class="h-4 w-4" /> Add Branch
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view branches, but your role does not allow changing them.</span></p>

        <div class="mt-4 flex flex-wrap items-center gap-2 rounded-xl border border-slate-200 bg-white p-3 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="relative min-w-56 flex-1 sm:max-w-sm">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" type="search" placeholder="Search branch name, code, email…" :class="inputCls" class="w-full pl-9" />
            </div>
            <span class="text-sm text-slate-500 dark:text-slate-400">{{ rows.length }} branch(es)</span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full min-w-[880px] text-left text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr>
                        <th :class="thCls">Branch</th>
                        <th :class="thCls">Contact</th>
                        <th :class="thCls">Session</th>
                        <th :class="thCls">Students</th>
                        <th :class="thCls">Staff</th>
                        <th :class="thCls">Users</th>
                        <th :class="thCls">Status</th>
                        <th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-night-border">
                    <tr v-for="b in rows" :key="b.id" class="transition hover:bg-rose-50/50 dark:hover:bg-night-page">
                        <td :class="tdCls">
                            <p class="font-medium">
                                {{ b.name }}
                                <span v-if="truthy(b.is_parent)" class="ml-1 rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-accent ring-1 ring-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:ring-rose-900">Main</span>
                                <span v-if="String(b.id) === String(current_branch_id)" class="ml-1 rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900">Current</span>
                            </p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ b.code || '—' }}<span v-if="b.address"> &bull; {{ b.address }}</span></p>
                        </td>
                        <td :class="tdCls">
                            <p>{{ b.phone || '—' }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ b.email || '' }}</p>
                        </td>
                        <td :class="tdCls">{{ b.session || '—' }}<span v-if="b.currency" class="block text-xs text-slate-500 dark:text-slate-400">{{ b.currency }}<span v-if="b.timezone"> &bull; {{ b.timezone }}</span></span></td>
                        <td :class="tdCls"><span class="inline-flex items-center gap-1.5"><GraduationCap class="h-4 w-4 text-slate-400" />{{ b.students_count ?? 0 }}</span></td>
                        <td :class="tdCls"><span class="inline-flex items-center gap-1.5"><Users class="h-4 w-4 text-slate-400" />{{ b.staff_count ?? 0 }}</span></td>
                        <td :class="tdCls"><span class="inline-flex items-center gap-1.5"><UserCog class="h-4 w-4 text-slate-400" />{{ b.users_count ?? 0 }}</span></td>
                        <td :class="tdCls">
                            <span :class="badgeCls(truthy(b.is_active) ? 'active' : 'inactive')">{{ truthy(b.is_active) ? 'Active' : 'Inactive' }}</span>
                        </td>
                        <td :class="tdCls">
                            <div class="flex items-center justify-end gap-1">
                                <button v-if="canManage" type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" :title="`Edit ${b.name}`" :aria-label="`Edit ${b.name}`" @click="openEdit(b)"><Pencil class="h-4 w-4" />
                                </button>
                                <button
                                    v-if="canManage"
                                    type="button"
                                    :class="iconBtnCls"
                                    :disabled="togglingId === b.id"
                                    :title="truthy(b.is_active) ? `Deactivate ${b.name}` : `Activate ${b.name}`"
                                    :aria-label="truthy(b.is_active) ? `Deactivate ${b.name}` : `Activate ${b.name}`"
                                    @click="toggleStatus(b)"
                                >
                                    <LoaderCircle v-if="togglingId === b.id" class="h-4 w-4 animate-spin" />
                                    <Power v-else class="h-4 w-4" />
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!rows.length">
                        <td colspan="8" class="px-4 py-10 text-center text-sm text-slate-400">No branches match your search.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <SettingsModal
            :show="modalOpen"
            wide
            :title="editing ? `Edit Branch — ${editing.name}` : 'Add Branch'"
            subtitle="Each branch has its own settings row; students, staff and fees stay separate per branch."
            @close="modalOpen = false"
        >
            <form id="branch-form" class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                <div>
                    <label :class="labelCls" for="branch_name">Branch Name *</label>
                    <input id="branch_name" v-model="form.name" type="text" :class="inputCls" class="w-full" placeholder="e.g. Main Campus" />
                    <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="branch_code">Branch Code</label>
                    <input id="branch_code" v-model="form.code" type="text" :class="inputCls" class="w-full" placeholder="e.g. MAIN" />
                    <p :class="helpCls">Short code shown next to the branch name on printed documents.</p>
                    <p v-if="form.errors.code" :class="errCls">{{ form.errors.code }}</p>
                </div>
                <div class="sm:col-span-2">
                    <label :class="labelCls" for="branch_address">Address</label>
                    <textarea id="branch_address" v-model="form.address" rows="2" :class="inputCls" class="w-full" placeholder="Street, area, city"></textarea>
                    <p v-if="form.errors.address" :class="errCls">{{ form.errors.address }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="branch_phone">Phone</label>
                    <input id="branch_phone" v-model="form.phone" type="tel" :class="inputCls" class="w-full" placeholder="03XX-XXXXXXX" />
                    <p v-if="form.errors.phone" :class="errCls">{{ form.errors.phone }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="branch_email">Email</label>
                    <input id="branch_email" v-model="form.email" type="email" :class="inputCls" class="w-full" placeholder="campus@school.edu.pk" />
                    <p v-if="form.errors.email" :class="errCls">{{ form.errors.email }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="branch_session">Session</label>
                    <input id="branch_session" v-model="form.session" type="text" :class="inputCls" class="w-full" placeholder="2026-27" />
                    <p v-if="form.errors.session" :class="errCls">{{ form.errors.session }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="branch_timezone">Timezone</label>
                    <input id="branch_timezone" v-model="form.timezone" type="text" :class="inputCls" class="w-full" placeholder="Asia/Karachi" />
                    <p v-if="form.errors.timezone" :class="errCls">{{ form.errors.timezone }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="branch_date_format">Date Format</label>
                    <input id="branch_date_format" v-model="form.date_format" type="text" :class="inputCls" class="w-full" placeholder="d M Y" />
                    <p v-if="form.errors.date_format" :class="errCls">{{ form.errors.date_format }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="branch_currency">Currency</label>
                    <input id="branch_currency" v-model="form.currency" type="text" :class="inputCls" class="w-full" placeholder="PKR" />
                    <p v-if="form.errors.currency" :class="errCls">{{ form.errors.currency }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="branch_language">Language</label>
                    <input id="branch_language" v-model="form.language" type="text" :class="inputCls" class="w-full" placeholder="en" />
                    <p v-if="form.errors.language" :class="errCls">{{ form.errors.language }}</p>
                </div>
                <div v-if="editing" class="sm:col-span-2">
                    <ToggleSwitch
                        :model-value="truthy(editing.is_active)"
                        label="Branch is active"
                        description="Use the power icon in the list to activate or deactivate this branch."
                        disabled
                    />
                </div>
            </form>
            <template #footer>
                <button type="button" :class="btnGhost" @click="modalOpen = false">Cancel</button>
                <button type="submit" form="branch-form" :class="btnPrimary" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                    {{ form.processing ? 'Saving…' : (editing ? 'Save Branch' : 'Add Branch') }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>
