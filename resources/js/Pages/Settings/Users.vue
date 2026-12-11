<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import ImageUpload from './ImageUpload.vue'
import SettingsModal from './SettingsModal.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import {
    Eye, EyeOff, Info, KeyRound, LoaderCircle, Pencil, Plus, Power,
    Save, Search, UserCog,
} from 'lucide-vue-next'
import {
    badgeCls, btnGhost, btnPrimary, errCls, filterBarCls, fmtDate, helpCls,
    iconBtnCls, inputCls, labelCls, noticeInfoCls, pageSubCls, tableWrapCls,
    tdCls, thCls, truthy, useBusinessError,
} from './shared'

const props = defineProps({
    users: { type: Array, default: () => [] },
    roles: { type: Array, default: () => [] },
    branches: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
    current_user_id: { type: [Number, String], default: null },
})
const canManage = computed(() => props.can?.manage ?? false)
const canManageAll = computed(() => props.can?.manage_all ?? false)
const canCreateSuperAdmin = computed(() => props.can?.create_super_admin ?? false)
const businessError = useBusinessError()

const isSelf = (u) => truthy(u.is_self) || String(u.id) === String(props.current_user_id)

// ---- Filters (client-side; the full user list is already loaded) ----
const search = ref('')
const roleFilter = ref('')
const branchFilter = ref('')
const statusFilter = ref('')
const rows = computed(() => {
    const q = search.value.trim().toLowerCase()
    return props.users.filter((u) => {
        if (q && ![u.name, u.email, u.role_label, u.branch_name].some((v) => String(v ?? '').toLowerCase().includes(q))) return false
        if (roleFilter.value && u.role !== roleFilter.value) return false
        if (branchFilter.value && String(u.branch_id) !== String(branchFilter.value)) return false
        if (statusFilter.value === 'active' && !truthy(u.is_active)) return false
        if (statusFilter.value === 'inactive' && truthy(u.is_active)) return false
        return true
    })
})

// ---- Add / edit ----
const roleOptions = computed(() => canCreateSuperAdmin.value
    ? props.roles
    : props.roles.filter((r) => r.name !== 'super_admin'))

const form = useForm({
    name: '', email: '', password: '', password_confirmation: '',
    role: '', branch_id: '', photo: null, remove_photo: false,
})
const editing = ref(null)
const modalOpen = ref(false)
const photoPreview = ref(null)
const showPassword = ref(false)

function openCreate() {
    editing.value = null
    form.reset()
    Object.assign(form, {
        name: '', email: '', password: '', password_confirmation: '',
        role: '', branch_id: props.branches.length === 1 ? props.branches[0].id : '',
        photo: null, remove_photo: false,
    })
    form.clearErrors()
    photoPreview.value = null
    showPassword.value = false
    modalOpen.value = true
}
function openEdit(user) {
    editing.value = user
    form.clearErrors()
    Object.assign(form, {
        name: user.name ?? '', email: user.email ?? '', password: '', password_confirmation: '',
        role: user.role ?? '', branch_id: user.branch_id ?? '', photo: null, remove_photo: false,
    })
    photoPreview.value = user.photo_url ?? null
    modalOpen.value = true
}
function onPhoto(file) { form.photo = file; form.remove_photo = false; photoPreview.value = URL.createObjectURL(file) }
function onRemovePhoto() { form.photo = null; form.remove_photo = true; photoPreview.value = null }

const editingSelf = computed(() => editing.value && isSelf(editing.value))
const editingSuperAdmin = computed(() => editing.value?.role === 'super_admin' && !canCreateSuperAdmin.value)

function submit() {
    const opts = { forceFormData: true, preserveScroll: true, onSuccess: () => { modalOpen.value = false } }
    if (editing.value) {
        form.transform((d) => ({
            name: d.name, email: d.email, role: d.role, branch_id: d.branch_id,
            photo: d.photo, remove_photo: d.remove_photo ? 1 : 0, _method: 'put',
        })).post(`/administration/users/${editing.value.id}`, opts)
    } else {
        form.transform((d) => ({
            name: d.name, email: d.email, password: d.password,
            password_confirmation: d.password_confirmation,
            role: d.role, branch_id: d.branch_id, photo: d.photo,
        })).post('/administration/users', opts)
    }
}

// ---- Reset password ----
const passwordForm = useForm({ password: '', password_confirmation: '' })
const resetting = ref(null)
const showResetPassword = ref(false)
function openReset(user) {
    resetting.value = user
    passwordForm.reset()
    passwordForm.clearErrors()
    showResetPassword.value = false
}
function submitReset() {
    if (!resetting.value) return
    passwordForm.post(`/administration/users/${resetting.value.id}/password`, {
        preserveScroll: true,
        onSuccess: () => { resetting.value = null; passwordForm.reset() },
    })
}

// ---- Activate / deactivate ----
const togglingId = ref(null)
function toggleStatus(user) {
    const next = !truthy(user.is_active)
    if (!next && !confirm(`Deactivate ${user.name}? They will not be able to sign in until reactivated.`)) return
    togglingId.value = user.id
    router.patch(`/administration/users/${user.id}/status`, { is_active: next }, {
        preserveScroll: true,
        onFinish: () => { togglingId.value = null },
    })
}
</script>

<template>
    <Head title="Users" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><UserCog class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Users</h1>
                <p :class="pageSubCls">Login accounts for staff. Each user gets one role (what they can do) and one branch (whose data they see).</p>
            </div>
            <button v-if="canManage" type="button" :class="btnPrimary" data-testid="user-add-btn" @click="openCreate">
                <Plus class="h-4 w-4" /> Add User
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view users, but your role does not allow managing them.</span></p>
        <p v-else-if="!canManageAll" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You manage users of your own branch only. Branch assignment is fixed by the server.</span></p>

        <div :class="filterBarCls">
            <div class="relative min-w-52 flex-1 sm:max-w-xs">
                <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                <input v-model="search" type="search" placeholder="Search name or email…" :class="inputCls" class="w-full pl-9" />
            </div>
            <select v-model="roleFilter" :class="inputCls" title="Filter by role">
                <option value="">All roles</option>
                <option v-for="r in roles" :key="r.name" :value="r.name">{{ r.label ?? r.name }}</option>
            </select>
            <select v-model="branchFilter" :class="inputCls" title="Filter by branch">
                <option value="">All branches</option>
                <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}</option>
            </select>
            <select v-model="statusFilter" :class="inputCls" title="Filter by status">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
            </select>
            <span class="text-sm text-slate-500 dark:text-slate-400">{{ rows.length }} user(s)</span>
        </div>

        <div :class="tableWrapCls">
            <table class="w-full min-w-[920px] text-left text-sm">
                <thead class="border-b-2 border-rose-200 bg-rose-50 text-rose-900 dark:border-night-border dark:bg-night-page dark:text-rose-300 print:border-slate-300 print:bg-white print:text-slate-700">
                    <tr>
                        <th :class="thCls">User</th>
                        <th :class="thCls">Role</th>
                        <th :class="thCls">Branch</th>
                        <th :class="thCls">Last Login</th>
                        <th :class="thCls">Status</th>
                        <th :class="thCls" class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-night-border">
                    <tr v-for="u in rows" :key="u.id" class="transition hover:bg-rose-50/50 dark:hover:bg-night-page">
                        <td :class="tdCls">
                            <div class="flex items-center gap-3">
                                <img v-if="u.photo_url" :src="u.photo_url" alt="" class="h-9 w-9 shrink-0 rounded-full object-cover ring-1 ring-slate-200 dark:ring-night-border" />
                                <span v-else class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-rose-accent text-xs font-bold text-white dark:bg-cyan-accent dark:text-night">{{ u.initials ?? (u.name ?? 'U').trim().charAt(0).toUpperCase() }}</span>
                                <div class="min-w-0">
                                    <p class="truncate font-medium">
                                        {{ u.name }}
                                        <span v-if="isSelf(u)" class="ml-1 rounded-full bg-sky-50 px-2 py-0.5 text-[11px] font-semibold text-sky-700 ring-1 ring-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:ring-sky-900">You</span>
                                    </p>
                                    <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ u.email }}</p>
                                </div>
                            </div>
                        </td>
                        <td :class="tdCls"><span :class="badgeCls('draft')">{{ u.role_label ?? u.role ?? '—' }}</span></td>
                        <td :class="tdCls">{{ u.branch_name ?? '—' }}</td>
                        <td :class="tdCls">{{ u.last_login_at ? fmtDate(u.last_login_at) : 'Never' }}</td>
                        <td :class="tdCls">
                            <span :class="badgeCls(truthy(u.is_active) ? 'active' : 'inactive')">{{ truthy(u.is_active) ? 'Active' : 'Inactive' }}</span>
                        </td>
                        <td :class="tdCls">
                            <div v-if="canManage" class="flex items-center justify-end gap-1">
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-amber-100 text-amber-700 ring-amber-300 hover:bg-amber-200 hover:text-amber-800 dark:bg-amber-950/40 dark:text-amber-400 dark:ring-amber-900" :title="`Edit ${u.name}`" :aria-label="`Edit ${u.name}`" @click="openEdit(u)"><Pencil class="h-4 w-4" />
                                </button>
                                <button type="button" class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-violet-100 text-violet-700 ring-violet-300 hover:bg-violet-200 hover:text-violet-800 dark:bg-violet-950/40 dark:text-violet-400 dark:ring-violet-900" :title="`Reset password for ${u.name}`" :aria-label="`Reset password for ${u.name}`" @click="openReset(u)">
                                    <KeyRound class="h-4 w-4" />
                                </button>
                                <button
                                    type="button"
                                    class="rounded-lg p-1.5 ring-1 transition hover:-translate-y-px bg-rose-100 text-rose-700 ring-rose-300 hover:bg-rose-200 hover:text-rose-800 dark:bg-rose-950/40 dark:text-rose-400 dark:ring-rose-900"
                                    :disabled="isSelf(u) || togglingId === u.id"
                                    :title="isSelf(u) ? 'You cannot deactivate your own account' : (truthy(u.is_active) ? `Deactivate ${u.name}` : `Activate ${u.name}`)"
                                    :aria-label="truthy(u.is_active) ? `Deactivate ${u.name}` : `Activate ${u.name}`"
                                    @click="toggleStatus(u)"
                                >
                                    <LoaderCircle v-if="togglingId === u.id" class="h-4 w-4 animate-spin" />
                                    <Power v-else class="h-4 w-4" />
                                </button>
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!rows.length">
                        <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-400">No users match your filters.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Add / edit user -->
        <SettingsModal
            :show="modalOpen"
            wide
            :title="editing ? `Edit User — ${editing.name}` : 'Add User'"
            :subtitle="editing ? 'Role and branch decide what this user can see and do.' : 'The user signs in with this email and password.'"
            @close="modalOpen = false"
        >
            <form id="user-form" class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                <div>
                    <ImageUpload
                        label="Profile Photo"
                        shape="round"
                        help="Optional. Shown in the sidebar and header when this user is signed in."
                        :preview-url="photoPreview"
                        :error="form.errors.photo ?? ''"
                        :fallback-text="(form.name || 'U').trim().charAt(0).toUpperCase()"
                        @change="onPhoto"
                        @remove="onRemovePhoto"
                    />
                </div>
                <div>
                    <label :class="labelCls" for="user_name">Full Name *</label>
                    <input id="user_name" v-model="form.name" type="text" :class="inputCls" class="w-full" placeholder="e.g. Ahmed Ali" />
                    <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="user_email">Email *</label>
                    <input id="user_email" v-model="form.email" type="email" :class="inputCls" class="w-full" placeholder="name@school.local" />
                    <p v-if="form.errors.email" :class="errCls">{{ form.errors.email }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="user_role">Role *</label>
                    <select id="user_role" v-model="form.role" :class="inputCls" class="w-full" :disabled="editingSelf || editingSuperAdmin">
                        <option value="">Select role…</option>
                        <option v-if="editingSuperAdmin" value="super_admin">Super Admin</option>
                        <option v-for="r in roleOptions" :key="r.name" :value="r.name">{{ r.label ?? r.name }}</option>
                    </select>
                    <p v-if="editingSelf" :class="helpCls">You cannot change your own role.</p>
                    <p v-else-if="editingSuperAdmin" :class="helpCls">Only a Super Admin can change a Super Admin's role.</p>
                    <p v-else-if="!canCreateSuperAdmin" :class="helpCls">Super Admin accounts can only be created by a Super Admin.</p>
                    <p v-if="form.errors.role" :class="errCls">{{ form.errors.role }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="user_branch">Branch *</label>
                    <select id="user_branch" v-model="form.branch_id" :class="inputCls" class="w-full" :disabled="!canManageAll">
                        <option value="">Select branch…</option>
                        <option v-for="b in branches" :key="b.id" :value="b.id">{{ b.name }}<span v-if="b.code"> ({{ b.code }})</span></option>
                    </select>
                    <p v-if="!canManageAll" :class="helpCls">You can only assign users to your own branch.</p>
                    <p v-if="form.errors.branch_id" :class="errCls">{{ form.errors.branch_id }}</p>
                </div>
                <template v-if="!editing">
                    <div>
                        <label :class="labelCls" for="user_password">Password *</label>
                        <div class="relative">
                            <input id="user_password" v-model="form.password" :type="showPassword ? 'text' : 'password'" :class="inputCls" class="w-full pr-10" autocomplete="new-password" placeholder="Set a password" />
                            <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 transition hover:text-slate-600 dark:hover:text-slate-200" :aria-label="showPassword ? 'Hide password' : 'Show password'" @click="showPassword = !showPassword">
                                <EyeOff v-if="showPassword" class="h-4 w-4" /><Eye v-else class="h-4 w-4" />
                            </button>
                        </div>
                        <p v-if="form.errors.password" :class="errCls">{{ form.errors.password }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="user_password_confirmation">Confirm Password *</label>
                        <input id="user_password_confirmation" v-model="form.password_confirmation" :type="showPassword ? 'text' : 'password'" :class="inputCls" class="w-full" autocomplete="new-password" placeholder="Repeat the password" />
                        <p v-if="form.errors.password_confirmation" :class="errCls">{{ form.errors.password_confirmation }}</p>
                    </div>
                </template>
                <p v-else :class="helpCls" class="sm:col-span-2">
                    Password is not changed here — use the key icon in the user list to reset it.
                </p>
            </form>
            <template #footer>
                <button type="button" :class="btnGhost" @click="modalOpen = false">Cancel</button>
                <button type="submit" form="user-form" :class="btnPrimary" :disabled="form.processing">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                    {{ form.processing ? 'Saving…' : (editing ? 'Save User' : 'Add User') }}
                </button>
            </template>
        </SettingsModal>

        <!-- Reset password -->
        <SettingsModal
            :show="!!resetting"
            :title="resetting ? `Reset Password — ${resetting.name}` : 'Reset Password'"
            subtitle="The user will sign in with the new password. Share it with them securely."
            @close="resetting = null"
        >
            <form id="reset-password-form" class="space-y-4" @submit.prevent="submitReset">
                <div>
                    <label :class="labelCls" for="reset_password">New Password *</label>
                    <div class="relative">
                        <input id="reset_password" v-model="passwordForm.password" :type="showResetPassword ? 'text' : 'password'" :class="inputCls" class="w-full pr-10" autocomplete="new-password" placeholder="Set a new password" />
                        <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 transition hover:text-slate-600 dark:hover:text-slate-200" :aria-label="showResetPassword ? 'Hide password' : 'Show password'" @click="showResetPassword = !showResetPassword">
                            <EyeOff v-if="showResetPassword" class="h-4 w-4" /><Eye v-else class="h-4 w-4" />
                        </button>
                    </div>
                    <p v-if="passwordForm.errors.password" :class="errCls">{{ passwordForm.errors.password }}</p>
                </div>
                <div>
                    <label :class="labelCls" for="reset_password_confirmation">Confirm New Password *</label>
                    <input id="reset_password_confirmation" v-model="passwordForm.password_confirmation" :type="showResetPassword ? 'text' : 'password'" :class="inputCls" class="w-full" autocomplete="new-password" placeholder="Repeat the new password" />
                    <p v-if="passwordForm.errors.password_confirmation" :class="errCls">{{ passwordForm.errors.password_confirmation }}</p>
                </div>
            </form>
            <template #footer>
                <button type="button" :class="btnGhost" @click="resetting = null">Cancel</button>
                <button type="submit" form="reset-password-form" :class="btnPrimary" :disabled="passwordForm.processing">
                    <LoaderCircle v-if="passwordForm.processing" class="h-4 w-4 animate-spin" /><KeyRound v-else class="h-4 w-4" />
                    {{ passwordForm.processing ? 'Resetting…' : 'Reset Password' }}
                </button>
            </template>
        </SettingsModal>
    </AppLayout>
</template>
