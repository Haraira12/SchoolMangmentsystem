<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'
import {
    Check, Info, LoaderCircle, Lock, Plus, Save, ShieldCheck, Trash2, Users,
} from 'lucide-vue-next'
import {
    badgeCls, btnDanger, btnGhost, btnPrimary, checkCls, errCls, helpCls,
    inputCls, labelCls, noticeInfoCls, noticeWarnCls, pageSubCls, sectionCls,
    sectionTitleCls, truthy, useBusinessError,
} from './shared'

const props = defineProps({
    roles: { type: Array, default: () => [] },
    permission_groups: { type: Array, default: () => [] },
    can: { type: Object, default: () => ({}) },
})
const canManage = computed(() => props.can?.manage ?? false)
const businessError = useBusinessError()

const totalPermissions = computed(() =>
    props.permission_groups.reduce((n, g) => n + (g.permissions?.length ?? 0), 0))

const selectedId = ref(props.roles[0]?.id ?? null)
const creating = ref(false)
const savedMsg = ref('')
const selectedRole = computed(() => props.roles.find((r) => String(r.id) === String(selectedId.value)) ?? null)
const isSuperAdmin = computed(() => !creating.value && selectedRole.value?.name === 'super_admin')
const isSystemRole = computed(() => !creating.value && truthy(selectedRole.value?.is_system))
const readOnly = computed(() => !canManage.value || isSuperAdmin.value)

const form = useForm({ name: '', label: '', permissions: [] })

function loadRole(role) {
    form.clearErrors()
    form.name = role?.name ?? ''
    form.label = role?.label ?? ''
    form.permissions = [...(role?.permissions ?? [])]
}
watch(selectedRole, (role) => { if (!creating.value) loadRole(role) }, { immediate: true })
watch(() => props.roles, () => { if (!creating.value && selectedRole.value) loadRole(selectedRole.value) })

function selectRole(role) {
    creating.value = false
    savedMsg.value = ''
    selectedId.value = role.id
    loadRole(role)
}
function startCreate() {
    creating.value = true
    savedMsg.value = ''
    form.clearErrors()
    form.name = ''
    form.label = ''
    form.permissions = []
}
function cancelCreate() {
    creating.value = false
    if (selectedRole.value) loadRole(selectedRole.value)
}

const groupState = (group) => {
    const names = (group.permissions ?? []).map((p) => p.name)
    const checked = names.filter((n) => form.permissions.includes(n)).length
    return { checked, total: names.length, all: names.length > 0 && checked === names.length }
}
function toggleGroup(group, on) {
    const names = (group.permissions ?? []).map((p) => p.name)
    form.permissions = on
        ? [...new Set([...form.permissions, ...names])]
        : form.permissions.filter((n) => !names.includes(n))
}

function submit() {
    if (readOnly.value) return
    savedMsg.value = ''
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            savedMsg.value = creating.value
                ? `Role "${form.label || form.name}" created. Assign it to users from Administration → Users.`
                : `Permissions for "${form.label || form.name}" saved. They apply the next time affected users load a page.`
            creating.value = false
        },
    }
    if (creating.value) form.post('/administration/roles', opts)
    else if (selectedRole.value) form.put(`/administration/roles/${selectedRole.value.id}`, opts)
}

const deleting = ref(false)
function deleteRole() {
    const role = selectedRole.value
    if (!role || isSystemRole.value) return
    if (!confirm(`Delete role "${role.label ?? role.name}"? This cannot be undone.`)) return
    deleting.value = true
    router.delete(`/administration/roles/${role.id}`, {
        preserveScroll: true,
        onSuccess: () => { selectedId.value = props.roles.find((r) => r.id !== role.id)?.id ?? null },
        onFinish: () => { deleting.value = false },
    })
}
</script>

<template>
    <Head title="Roles & Permissions" />
    <AppLayout>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="flex items-center gap-2 text-xl font-semibold text-[#4C0519] dark:text-slate-100"><ShieldCheck class="h-6 w-6 text-rose-accent dark:text-cyan-accent" /> Roles &amp; Permissions</h1>
                <p :class="pageSubCls">Each role sees and can do only what its permissions allow — checked on the server for every page and action, not just hidden in the menu.</p>
            </div>
            <button v-if="canManage && !creating" type="button" :class="btnPrimary" data-testid="role-add-btn" @click="startCreate">
                <Plus class="h-4 w-4" /> Add Role
            </button>
        </div>

        <p v-if="businessError" class="mt-4 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ businessError }}</p>
        <p v-if="savedMsg" class="mt-4 flex gap-2.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">
            <Check class="mt-0.5 h-4 w-4 shrink-0" /><span>{{ savedMsg }}</span>
        </p>
        <p v-if="!canManage" :class="noticeInfoCls"><Info class="mt-0.5 h-4 w-4 shrink-0" /><span>You can view roles and permissions, but your role does not allow changing them.</span></p>

        <div class="mt-4 grid items-start gap-5 lg:grid-cols-[300px_1fr]">
            <!-- Role list -->
            <section :class="sectionCls" class="!p-3">
                <h2 class="px-2 pb-2 pt-1 text-sm font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">Roles ({{ roles.length }})</h2>
                <div class="space-y-1">
                    <button
                        v-for="role in roles"
                        :key="role.id"
                        type="button"
                        class="w-full rounded-lg px-3 py-2.5 text-left transition"
                        :class="!creating && String(selectedId) === String(role.id)
                            ? 'bg-rose-accent text-white shadow-sm dark:bg-cyan-accent dark:text-night'
                            : 'hover:bg-rose-50 dark:hover:bg-night-page'"
                        @click="selectRole(role)"
                    >
                        <span class="flex items-center gap-2">
                            <Lock v-if="role.name === 'super_admin'" class="h-4 w-4 shrink-0" />
                            <ShieldCheck v-else class="h-4 w-4 shrink-0" />
                            <span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ role.label ?? role.name }}</span>
                            <span v-if="truthy(role.is_system)" class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ring-1"
                                :class="!creating && String(selectedId) === String(role.id) ? 'bg-white/20 ring-white/40' : 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-night-page dark:text-slate-400 dark:ring-night-border'">System</span>
                        </span>
                        <span class="mt-1 flex items-center gap-3 text-xs"
                            :class="!creating && String(selectedId) === String(role.id) ? 'text-white/85 dark:text-night/80' : 'text-slate-500 dark:text-slate-400'">
                            <span class="inline-flex items-center gap-1"><Users class="h-3.5 w-3.5" />{{ role.users_count ?? 0 }} user(s)</span>
                            <span>{{ role.permissions?.length ?? 0 }} / {{ totalPermissions }} permissions</span>
                        </span>
                    </button>
                    <p v-if="!roles.length" class="px-3 py-6 text-center text-sm text-slate-400">No roles found.</p>
                </div>
            </section>

            <!-- Editor -->
            <form :class="sectionCls" @submit.prevent="submit">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 :class="sectionTitleCls">
                            <Lock v-if="isSuperAdmin" class="h-5 w-5 text-rose-accent dark:text-cyan-accent" />
                            <ShieldCheck v-else class="h-5 w-5 text-rose-accent dark:text-cyan-accent" />
                            {{ creating ? 'New Role' : (selectedRole?.label ?? selectedRole?.name ?? 'Select a role') }}
                        </h2>
                        <p :class="helpCls">
                            {{ form.permissions.length }} of {{ totalPermissions }} permissions selected.
                            <span v-if="!creating && selectedRole">{{ selectedRole.users_count ?? 0 }} user(s) currently have this role.</span>
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button v-if="creating" type="button" :class="btnGhost" @click="cancelCreate">Cancel</button>
                        <button
                            v-if="!creating && canManage && selectedRole && !isSystemRole"
                            type="button"
                            :class="btnDanger"
                            :disabled="deleting || (selectedRole.users_count ?? 0) > 0"
                            :title="(selectedRole.users_count ?? 0) > 0 ? 'Move its users to another role before deleting' : `Delete ${selectedRole.label ?? selectedRole.name}`"
                            @click="deleteRole"
                        >
                            <LoaderCircle v-if="deleting" class="h-4 w-4 animate-spin" /><Trash2 v-else class="h-4 w-4" /> Delete Role
                        </button>
                        <button v-if="canManage && !isSuperAdmin" type="submit" :class="btnPrimary" :disabled="form.processing" data-testid="role-save-btn">
                            <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                            {{ form.processing ? 'Saving…' : (creating ? 'Create Role' : 'Save Permissions') }}
                        </button>
                    </div>
                </div>

                <p v-if="isSuperAdmin" :class="noticeWarnCls">
                    <Lock class="mt-0.5 h-4 w-4 shrink-0" />
                    <span><strong>Super Admin is locked.</strong> It always has every permission in every branch and cannot be edited or deleted — this guarantees the school can never lock itself out.</span>
                </p>
                <p v-else-if="!creating && selectedRole && !isSystemRole && (selectedRole.users_count ?? 0) > 0" :class="noticeInfoCls">
                    <Info class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>This role cannot be deleted while {{ selectedRole.users_count }} user(s) still have it. Move them to another role in Administration &rarr; Users first.</span>
                </p>
                <p v-else-if="isSystemRole" :class="noticeInfoCls">
                    <Info class="mt-0.5 h-4 w-4 shrink-0" />
                    <span>System role — its name is fixed and it cannot be deleted, but you can adjust its permissions below.</span>
                </p>

                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div>
                        <label :class="labelCls" for="role_label">Role Name (shown in the system)</label>
                        <input id="role_label" v-model="form.label" type="text" :class="inputCls" class="w-full" :disabled="readOnly" placeholder="e.g. Front Desk Officer" />
                        <p v-if="form.errors.label" :class="errCls">{{ form.errors.label }}</p>
                    </div>
                    <div>
                        <label :class="labelCls" for="role_name">Role Key</label>
                        <input id="role_name" v-model="form.name" type="text" :class="inputCls" class="w-full" :disabled="readOnly || isSystemRole" placeholder="e.g. front_desk" />
                        <p :class="helpCls">{{ isSystemRole ? 'Fixed for system roles.' : 'Lowercase letters, numbers and underscores. Used internally; cannot be changed lightly once users rely on it.' }}</p>
                        <p v-if="form.errors.name" :class="errCls">{{ form.errors.name }}</p>
                    </div>
                </div>
                <p v-if="form.errors.permissions" :class="errCls">{{ form.errors.permissions }}</p>

                <!-- Permission matrix -->
                <div class="mt-4 space-y-4">
                    <fieldset v-for="group in permission_groups" :key="group.key" class="rounded-xl border border-slate-200 p-4 dark:border-night-border">
                        <legend class="sr-only">{{ group.label }}</legend>
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-semibold">{{ group.label }}</h3>
                            <span class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                                <span :class="badgeCls(groupState(group).all ? 'active' : 'inactive')">{{ groupState(group).checked }} / {{ groupState(group).total }}</span>
                                <template v-if="!readOnly">
                                    <button type="button" class="font-medium text-rose-accent hover:underline dark:text-cyan-accent" @click="toggleGroup(group, true)">Select all</button>
                                    <span aria-hidden="true">&bull;</span>
                                    <button type="button" class="font-medium text-rose-accent hover:underline dark:text-cyan-accent" @click="toggleGroup(group, false)">Clear</button>
                                </template>
                            </span>
                        </div>
                        <div class="mt-3 grid gap-x-4 gap-y-2 sm:grid-cols-2 xl:grid-cols-3">
                            <label
                                v-for="perm in group.permissions"
                                :key="perm.name"
                                class="flex items-start gap-2 rounded-lg px-2 py-1.5 text-sm transition"
                                :class="readOnly ? 'cursor-not-allowed opacity-80' : 'cursor-pointer hover:bg-rose-50 dark:hover:bg-night-page'"
                                :title="perm.name"
                            >
                                <input v-model="form.permissions" type="checkbox" :value="perm.name" :class="checkCls" class="mt-0.5 shrink-0" :disabled="readOnly" />
                                <span class="min-w-0">
                                    <span class="block leading-tight">{{ perm.label }}</span>
                                    <code class="block truncate text-[11px] text-slate-400">{{ perm.name }}</code>
                                </span>
                            </label>
                        </div>
                    </fieldset>
                    <p v-if="!permission_groups.length" class="py-8 text-center text-sm text-slate-400">No permissions were provided by the server.</p>
                </div>

                <div v-if="canManage && !isSuperAdmin" class="mt-4 flex justify-end gap-2">
                    <button v-if="creating" type="button" :class="btnGhost" @click="cancelCreate">Cancel</button>
                    <button type="submit" :class="btnPrimary" :disabled="form.processing">
                        <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" /><Save v-else class="h-4 w-4" />
                        {{ form.processing ? 'Saving…' : (creating ? 'Create Role' : 'Save Permissions') }}
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
