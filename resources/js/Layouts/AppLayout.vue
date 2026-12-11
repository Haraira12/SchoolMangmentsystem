<script setup>
import { Link, router, usePage } from '@inertiajs/vue3'
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import {
    ArrowRightLeft, Bell, BookOpen, Briefcase, Building2, CalendarCheck, CalendarDays, ChartColumn,
    Check, ChevronDown, CircleCheckBig, ClipboardList, Clock,
    FileText, GraduationCap, IdCard, KeyRound, LayoutDashboard, LayoutGrid, LayoutTemplate,
    Landmark, Layers, Megaphone, Menu, MessageCircle, MessageSquare, Moon, Network, Power, Printer,
    Receipt, School, Search, Send, Settings, Shield, ShieldCheck, Sun, User, UserCheck, UserCog,
    UserPlus, Users, Wallet, X,
} from 'lucide-vue-next'
import { theme, toggleTheme } from '../theme'

const page = usePage()
const school = computed(() => page.props.school ?? { name: 'School Name', session: '2026-27', currency: 'PKR' })
const user = computed(() => page.props.auth?.user ?? null)
const permissions = computed(() => page.props.auth?.permissions ?? [])
const currentBranch = computed(() => page.props.currentBranch ?? null)
const branches = computed(() => page.props.branches ?? [])
const flash = computed(() => page.props.flash ?? {})

const can = (perm) => permissions.value.includes(perm)
const canAny = (perms) => !perms || (Array.isArray(perms) ? perms : [perms]).some((p) => can(p))
const schoolInitial = computed(() => (school.value.name ?? '').trim().charAt(0).toUpperCase() || 'S')
const roleLabel = computed(() => {
    const role = user.value?.roles?.[0] ?? ''
    return role.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) || 'User'
})

// ---- Sidebar menu (locked order, Lucide icons, permission-gated) ----
const menu = [
    { label: 'Dashboard', icon: LayoutDashboard, href: '/dashboard', perm: 'view_dashboard' },
    {
        label: 'Students', icon: Users, perm: 'view_students', children: [
            { label: 'Inquiry', icon: Search, href: '/students/inquiry' },
            { label: 'Registration', icon: ClipboardList, href: '/students/registration' },
            { label: 'Admission', icon: UserCheck, href: '/students/admission' },
        ],
    },
    {
        label: 'Staff', icon: Briefcase, perm: 'view_staff', children: [
            { label: 'Staff List', icon: Users, href: '/staff' },
            { label: 'Add Staff', icon: UserPlus, href: '/staff/create' },
            { label: 'Staff Profile', icon: IdCard, href: '/staff/profile' },
            { label: 'Attendance', icon: CalendarCheck, href: '/staff/attendance' },
        ],
    },
    {
        label: 'Class & Section', icon: BookOpen, perm: 'view_classes', children: [
            { label: 'Classes', icon: Layers, href: '/classes' },
            { label: 'Sections', icon: LayoutGrid, href: '/classes/sections' },
            { label: 'Allocate', icon: UserCheck, href: '/classes/allocate' },
            { label: 'Transfer', icon: ArrowRightLeft, href: '/classes/transfer' },
            { label: 'Section Strength', icon: ChartColumn, href: '/classes/strength' },
        ],
    },
    {
        label: 'Fees', icon: Wallet, perm: 'view_fees', children: [
            { label: 'Fee Structure', icon: Layers, href: '/fees/structure' },
            { label: 'Student Fee Allocation', icon: Wallet, href: '/fees/allocation' },
            { label: 'Voucher Generation', icon: FileText, href: '/fees/generation' },
            { label: 'Voucher Printing', icon: Printer, href: '/fees/printing' },
            { label: 'Voucher Posting', icon: Send, href: '/fees/posting' },
            { label: 'Fee Collection & Receipt', icon: Receipt, href: '/fees/collection' },
        ],
    },
    {
        label: 'Communication', icon: MessageSquare, perm: 'view_communication', children: [
            { label: 'WhatsApp Voucher Notifications', icon: MessageCircle, href: '/communication/vouchers' },
            { label: 'Payment Confirmations', icon: CircleCheckBig, href: '/communication/payments' },
            { label: 'Parent Communication', icon: Megaphone, href: '/communication/parents' },
            { label: 'Templates', icon: LayoutTemplate, href: '/communication/templates' },
            { label: 'Message History', icon: Clock, href: '/communication/history' },
        ],
    },
    {
        label: 'Reports & Ledger', icon: ChartColumn, perm: 'view_reports', children: [
            { label: 'Reports', icon: ChartColumn, href: '/reports' },
            { label: 'Student Fee Ledger', icon: Landmark, href: '/reports/ledger' },
        ],
    },
    {
        label: 'Administration', icon: Shield, perm: ['view_settings', 'manage_roles', 'manage_users'], prefix: '/administration/', children: [
            { label: 'Branch Management', icon: Network, href: '/administration/branches', perm: 'view_settings' },
            { label: 'Roles & Permissions', icon: ShieldCheck, href: '/administration/roles', perm: 'manage_roles' },
            { label: 'Users', icon: UserCog, href: '/administration/users', perm: 'manage_users' },
        ],
    },
    {
        label: 'General Settings', icon: Settings, perm: 'view_settings', prefix: '/settings/', children: [
            { label: 'School/Campus Settings', icon: School, href: '/settings/school', perm: 'view_settings' },
            { label: 'Print Settings', icon: Printer, href: '/settings/print', perm: 'view_settings' },
            { label: 'Academic Settings', icon: GraduationCap, href: '/settings/academic', perm: 'view_settings' },
            { label: 'Fee Settings', icon: Wallet, href: '/settings/fees', perm: 'view_settings' },
            { label: 'WhatsApp Settings', icon: MessageCircle, href: '/settings/whatsapp', perm: 'view_settings' },
            { label: 'Notification Settings', icon: Bell, href: '/settings/notifications', perm: 'view_settings' },
        ],
    },
]
const visibleMenu = computed(() => menu
    .filter((m) => canAny(m.perm))
    .map((m) => (m.children ? { ...m, children: m.children.filter((c) => canAny(c.perm)) } : m))
    .filter((m) => !m.children || m.children.length))

const currentPath = computed(() => page.url.split('?')[0])
const isActive = (href) => currentPath.value === href
const groupActive = (item) => (item.children?.some((c) => isActive(c.href)) ?? false)
    || (item.prefix ? currentPath.value.startsWith(item.prefix) : false)

const openGroups = ref({})
function groupIsOpen(item) {
    if (openGroups.value[item.label] !== undefined) return openGroups.value[item.label]
    return groupActive(item)
}
function toggleGroup(item) {
    openGroups.value[item.label] = !groupIsOpen(item)
}
watch(currentPath, () => { openGroups.value = {} })

// ---- Mobile sidebar ----
const sidebarOpen = ref(false)

// ---- Branch selector ----
const branchOpen = ref(false)
function switchBranch(id) {
    branchOpen.value = false
    router.post('/branch/switch', { branch_id: id }, { preserveScroll: true })
}

// ---- Avatar popup ----
const avatarOpen = ref(false)

// ---- Global search ----
const searchQuery = ref('')
const searchResults = ref(null)
const searchLoading = ref(false)
const searchOpen = ref(false)
let searchTimer = null
function onSearchInput() {
    clearTimeout(searchTimer)
    const q = searchQuery.value.trim()
    if (q.length < 2) {
        searchResults.value = null
        searchOpen.value = false
        return
    }
    searchLoading.value = true
    searchTimer = setTimeout(async () => {
        try {
            const res = await fetch(`/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } })
            searchResults.value = await res.json()
            searchOpen.value = true
        } catch (e) {
            searchResults.value = null
        } finally {
            searchLoading.value = false
        }
    }, 300)
}
function closeSearch() {
    setTimeout(() => { searchOpen.value = false }, 150)
}
const searchTotal = computed(() => {
    if (!searchResults.value) return 0
    return Object.values(searchResults.value).reduce((n, g) => n + g.length, 0)
})

// Close dropdowns on outside click / Escape
function onDocClick(e) {
    if (!e.target.closest('[data-dropdown]')) {
        branchOpen.value = false
        avatarOpen.value = false
    }
}
function onKey(e) {
    if (e.key === 'Escape') {
        branchOpen.value = false
        avatarOpen.value = false
        searchOpen.value = false
    }
}
onMounted(() => {
    document.addEventListener('click', onDocClick)
    document.addEventListener('keydown', onKey)
})
onUnmounted(() => {
    document.removeEventListener('click', onDocClick)
    document.removeEventListener('keydown', onKey)
})

const todayLabel = computed(() => new Date().toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }))
</script>

<template>
    <div class="min-h-screen bg-page text-slate-900 dark:bg-night-page dark:text-slate-100">
        <!-- ============ SIDEBAR ============ -->
        <aside
            class="fixed inset-y-0 left-0 z-40 flex w-60 flex-col bg-burgundy text-white transition-transform duration-200 print:hidden dark:bg-night lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <!-- User panel (dynamic role, never a person's name) — sidebar top, v13 lock: NO school name here -->
            <div class="flex items-center justify-between px-4 pt-4">
                <Link href="/profile" class="flex min-w-0 items-center gap-3 transition hover:opacity-90">
                    <span v-if="user?.photo_url">
                        <img :src="user.photo_url" alt="" class="h-10 w-10 rounded-full object-cover ring-2 ring-white/30" />
                    </span>
                    <span v-else class="flex h-10 w-10 items-center justify-center rounded-full bg-rose-accent text-sm font-bold text-white ring-2 ring-white/30">{{ user?.initials ?? 'U' }}</span>
                    <span class="min-w-0">
                        <span class="block truncate text-sm font-semibold">{{ roleLabel }}</span>
                    </span>
                </Link>
                <button class="rounded p-1 hover:bg-white/10 lg:hidden" @click="sidebarOpen = false" aria-label="Close menu">
                    <X class="h-5 w-5" />
                </button>
            </div>

            <!-- Branch selector -->
            <div class="px-4 pb-2" data-dropdown>
                <button
                    v-if="branches.length > 1"
                    type="button"
                    @click="branchOpen = !branchOpen"
                    class="flex w-full items-center gap-2 rounded-lg border border-white/15 bg-white/5 px-3 py-2 text-left text-sm transition hover:bg-white/10"
                >
                    <Building2 class="h-4 w-4 shrink-0 text-rose-100/80" />
                    <span class="min-w-0 flex-1 truncate">{{ currentBranch?.name ?? 'Select Branch' }}</span>
                    <ChevronDown class="h-4 w-4 shrink-0 transition-transform" :class="branchOpen ? 'rotate-180' : ''" />
                </button>
                <div v-else class="flex items-center gap-2 rounded-lg border border-white/15 bg-white/5 px-3 py-2 text-sm">
                    <Building2 class="h-4 w-4 shrink-0 text-rose-100/80" />
                    <span class="truncate">{{ currentBranch?.name ?? '—' }}</span>
                </div>
                <div v-if="branchOpen && branches.length > 1" class="mt-1 overflow-hidden rounded-lg border border-white/15 bg-burgundy-deep shadow-lg dark:bg-night-card">
                    <button
                        v-for="b in branches"
                        :key="b.id"
                        type="button"
                        @click="switchBranch(b.id)"
                        class="flex w-full items-center justify-between px-3 py-2 text-left text-sm transition hover:bg-white/10"
                    >
                        <span class="truncate">{{ b.name }}</span>
                        <Check v-if="currentBranch?.id === b.id" class="h-4 w-4 shrink-0" />
                    </button>
                </div>
            </div>

            <!-- Menu -->
            <nav class="thin-scroll flex-1 overflow-y-auto px-3 py-2">
                <template v-for="item in visibleMenu" :key="item.label">
                    <Link
                        v-if="!item.children"
                        :href="item.href"
                        class="mb-0.5 flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition"
                        :class="isActive(item.href) ? 'bg-rose-accent text-white shadow-sm dark:bg-cyan-accent dark:text-night' : 'text-white/85 hover:bg-white/10'"
                    >
                        <component :is="item.icon" class="h-[18px] w-[18px] shrink-0" />
                        <span class="truncate">{{ item.label }}</span>
                    </Link>
                    <div v-else class="mb-0.5">
                        <button
                            type="button"
                            @click="toggleGroup(item)"
                            class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="groupActive(item) ? 'bg-white/10 text-white' : 'text-white/85 hover:bg-white/10'"
                        >
                            <component :is="item.icon" class="h-[18px] w-[18px] shrink-0" />
                            <span class="min-w-0 flex-1 truncate text-left">{{ item.label }}</span>
                            <ChevronDown class="h-4 w-4 shrink-0 transition-transform" :class="groupIsOpen(item) ? 'rotate-180' : ''" />
                        </button>
                        <div v-show="groupIsOpen(item)" class="relative ml-5 mt-0.5 space-y-0.5 border-l border-white/15 pl-3">
                            <Link
                                v-for="child in item.children"
                                :key="child.label"
                                :href="child.href"
                                class="flex items-center gap-2.5 rounded-md px-2.5 py-1.5 text-[13px] transition"
                                :class="isActive(child.href) ? 'bg-rose-accent/90 font-semibold text-white dark:bg-cyan-accent dark:text-night' : 'text-white/75 hover:bg-white/10 hover:text-white'"
                                :title="child.label"
                            >
                                <component :is="child.icon" class="h-4 w-4 shrink-0" />
                                <span class="min-w-0 leading-tight">{{ child.label }}</span>
                            </Link>
                        </div>
                    </div>
                </template>
            </nav>

            <p class="px-4 py-3 text-[11px] leading-relaxed text-white/40">
                School Management System &bull; Session {{ school.session }}
            </p>
        </aside>
        <div v-if="sidebarOpen" class="fixed inset-0 z-30 bg-black/40 print:hidden lg:hidden" @click="sidebarOpen = false"></div>

        <!-- ============ MAIN COLUMN ============ -->
        <div class="print:pl-0 lg:pl-60">
            <!-- Header -->
            <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-slate-200 bg-white px-4 print:hidden sm:px-6 dark:border-night-border dark:bg-night-card">
                <button class="rounded-lg p-2 hover:bg-slate-100 lg:hidden dark:hover:bg-night-page" @click="sidebarOpen = true" aria-label="Open menu">
                    <Menu class="h-5 w-5" />
                </button>

                <!-- School logo + School Name (header left, v13 lock) -->
                <div class="flex min-w-0 items-center gap-2.5">
                    <img v-if="school.logo_url" :src="school.logo_url" alt="" class="h-9 w-9 shrink-0 rounded-lg bg-white object-contain shadow ring-1 ring-slate-200 dark:ring-night-border" />
                    <span v-else class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-rose-accent text-base font-bold text-white shadow dark:bg-cyan-accent dark:text-night">{{ schoolInitial }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold leading-tight sm:text-base">{{ school.name }}</p>
                        <p class="hidden truncate text-xs text-slate-500 sm:block dark:text-slate-400">{{ currentBranch?.name ?? '' }} &bull; Session {{ currentBranch?.session ?? school.session }}</p>
                    </div>
                </div>

                <!-- Global search -->
                <div class="relative mx-auto w-full max-w-md flex-1" data-dropdown>
                    <div class="relative">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            v-model="searchQuery"
                            @input="onSearchInput"
                            @focus="() => { if (searchResults) searchOpen = true }"
                            @blur="closeSearch"
                            type="search"
                            placeholder="Search students, staff, vouchers, receipts…"
                            class="w-full rounded-lg border border-slate-200 bg-slate-50 py-2 pl-9 pr-8 text-sm outline-none transition placeholder:text-slate-400 focus:border-rose-accent focus:bg-white focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20"
                        />
                        <span v-if="searchLoading" class="absolute right-3 top-1/2 h-4 w-4 -translate-y-1/2 animate-spin rounded-full border-2 border-slate-300 border-t-rose-accent"></span>
                    </div>
                    <div v-if="searchOpen && searchResults" class="absolute inset-x-0 top-full z-50 mt-2 max-h-96 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-xl dark:border-night-border dark:bg-night-card">
                        <p v-if="searchTotal === 0" class="px-4 py-3 text-sm text-slate-500 dark:text-slate-400">No results for “{{ searchQuery }}”.</p>
                        <template v-for="(group, key) in searchResults" :key="key">
                            <div v-if="group.length" class="border-b border-slate-100 last:border-0 dark:border-night-border">
                                <p class="bg-slate-50 px-4 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:bg-night-page dark:text-slate-400">{{ key }}</p>
                                <Link
                                    v-for="r in group"
                                    :key="r.url + r.label"
                                    :href="r.url"
                                    @click="searchOpen = false"
                                    class="block px-4 py-2 text-sm transition hover:bg-rose-50 dark:hover:bg-night-page"
                                >{{ r.label }}</Link>
                            </div>
                        </template>
                    </div>
                </div>

                <span class="hidden items-center gap-1.5 text-sm text-slate-500 md:flex dark:text-slate-400">
                    <CalendarDays class="h-4 w-4" /> {{ todayLabel }}
                </span>

                <!-- Theme toggle -->
                <button
                    type="button"
                    @click="toggleTheme"
                    class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-slate-200 text-slate-600 transition hover:bg-slate-50 dark:border-night-border dark:text-slate-300 dark:hover:bg-night-page"
                    :aria-label="theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
                    :title="theme === 'dark' ? 'Light theme' : 'Dark theme'"
                >
                    <Sun v-if="theme === 'dark'" class="h-4.5 w-4.5" />
                    <Moon v-else class="h-4.5 w-4.5" />
                </button>

                <!-- Avatar popup -->
                <div class="relative shrink-0" data-dropdown>
                    <button type="button" @click="avatarOpen = !avatarOpen" aria-label="Account menu">
                        <span v-if="user?.photo_url">
                            <img :src="user.photo_url" alt="" class="h-9 w-9 rounded-full object-cover ring-2 ring-rose-accent/40" />
                        </span>
                        <span v-else class="flex h-9 w-9 items-center justify-center rounded-full bg-rose-accent text-xs font-bold text-white ring-2 ring-rose-accent/40 dark:bg-cyan-accent dark:text-night">{{ user?.initials ?? 'U' }}</span>
                    </button>
                    <div v-if="avatarOpen" class="absolute right-0 top-full z-50 mt-2 w-52 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-night-border dark:bg-night-card">
                        <div class="border-b border-slate-100 px-4 py-3 dark:border-night-border">
                            <p class="text-sm font-semibold">{{ roleLabel }}</p>
                            <p class="truncate text-xs text-slate-500 dark:text-slate-400">{{ user?.email }}</p>
                        </div>
                        <Link href="/profile" @click="avatarOpen = false" class="flex items-center gap-2.5 px-4 py-2.5 text-sm transition hover:bg-slate-50 dark:hover:bg-night-page">
                            <User class="h-4 w-4 text-slate-400" /> My Profile
                        </Link>
                        <Link href="/profile/password" @click="avatarOpen = false" class="flex items-center gap-2.5 px-4 py-2.5 text-sm transition hover:bg-slate-50 dark:hover:bg-night-page">
                            <KeyRound class="h-4 w-4 text-slate-400" /> Change Password
                        </Link>
                        <Link href="/logout" method="post" as="button" class="flex w-full items-center gap-2.5 px-4 py-2.5 text-left text-sm font-medium text-red-600 transition hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/30">
                            <Power class="h-4 w-4" /> Logout
                        </Link>
                    </div>
                </div>
            </header>

            <!-- Flash message -->
            <div v-if="flash.success || flash.error" class="px-4 pt-4 print:hidden sm:px-6">
                <p v-if="flash.success" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-700 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300">{{ flash.success }}</p>
                <p v-if="flash.error" class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{{ flash.error }}</p>
            </div>

            <main class="mx-auto max-w-7xl px-3 py-4 print:max-w-none print:p-0 sm:px-5">
                <Transition name="page" mode="out-in">
                    <div :key="$page.url">
                        <slot />
                    </div>
                </Transition>
            </main>
        </div>
    </div>
</template>
