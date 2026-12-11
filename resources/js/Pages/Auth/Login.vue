<script setup>
import { computed, ref } from 'vue'
import { useForm, usePage } from '@inertiajs/vue3'
import {
    Eye, EyeOff, LoaderCircle, Lock, Mail,
    Moon, Sun,
} from 'lucide-vue-next'
import { theme, toggleTheme } from '../../theme'

const props = defineProps({
    schoolName: { type: String, default: 'School Name' },
    session: { type: String, default: '2026-27' },
    // Step 9: backend may pass the school branding directly (name /
    // logo_url / session); shared `school` prop is the fallback.
    school: { type: Object, default: null },
})

const sharedSchool = computed(() => props.school ?? usePage().props.school ?? {})
const displayName = computed(() => sharedSchool.value.name ?? props.schoolName)
const displaySession = computed(() => sharedSchool.value.session ?? props.session)
const logoUrl = computed(() => sharedSchool.value.logo_url ?? null)
const campusName = computed(() => sharedSchool.value.branch_name ?? sharedSchool.value.campus ?? 'Main Campus')
const initial = computed(() => (displayName.value ?? '').trim().charAt(0).toUpperCase() || 'S')

const form = useForm({
    email: '',
    password: '',
    remember: false,
})

const showPassword = ref(false)

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    })
}
</script>

<template>
    <div class="min-h-screen flex bg-page text-slate-900 dark:bg-night-page dark:text-slate-100">
        <!-- Theme toggle -->
        <button
            type="button"
            @click="toggleTheme"
            class="fixed top-4 right-4 z-20 inline-flex h-10 w-10 items-center justify-center rounded-full border border-slate-200 bg-white/80 text-slate-600 shadow-sm backdrop-blur transition hover:bg-white dark:border-night-border dark:bg-night-card/80 dark:text-slate-300 dark:hover:bg-night-card"
            :aria-label="theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme'"
            :title="theme === 'dark' ? 'Light theme' : 'Dark theme'"
        >
            <Sun v-if="theme === 'dark'" class="h-5 w-5" />
            <Moon v-else class="h-5 w-5" />
        </button>

        <!-- Branding panel (desktop) — motto style, no feature list -->
        <aside class="hidden w-[44%] flex-col bg-burgundy p-10 text-white lg:flex dark:bg-night">
            <div class="flex items-center gap-3">
                <!-- Same logo tile as the dashboard header: rose square
                     with the school-name initial (placeholder until the
                     school uploads its own logo in Settings). -->
                <img v-if="logoUrl" :src="logoUrl" alt="" class="h-12 w-12 shrink-0 rounded-xl bg-white object-contain shadow-lg" />
                <span v-else class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-rose-accent text-2xl font-bold text-white shadow-lg">{{ initial }}</span>
                <div class="min-w-0">
                    <p class="truncate text-xl font-semibold leading-tight">{{ displayName }}</p>
                    <p class="text-sm text-rose-100/80 dark:text-slate-400">{{ campusName }} &bull; Session {{ displaySession }}</p>
                </div>
            </div>

            <div class="flex flex-1 flex-col justify-center">
                <p class="text-xs font-semibold uppercase tracking-[0.3em] text-rose-100/70 dark:text-slate-400">
                    School Management System
                </p>
                <h1 class="mt-5 text-5xl font-semibold leading-[1.15] tracking-tight">
                    Learn.<br />
                    Grow.<br />
                    Lead.
                </h1>
                <p class="mt-6 max-w-md text-[15px] leading-relaxed text-rose-100/80 dark:text-slate-400">
                    Your whole campus in one place — every student, every record, every day.
                </p>
            </div>

            <p class="text-xs text-rose-100/60 dark:text-slate-500">
                Session {{ displaySession }}
            </p>
        </aside>

        <!-- Form -->
        <main class="flex flex-1 items-center justify-center px-4 py-10 sm:px-6">
            <div class="w-full max-w-md">
                <!-- Mobile branding -->
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <img v-if="logoUrl" :src="logoUrl" alt="" class="h-11 w-11 shrink-0 rounded-xl bg-white object-contain shadow ring-1 ring-slate-200 dark:ring-night-border" />
                    <span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-rose-accent text-xl font-bold text-white shadow">{{ initial }}</span>
                    <div class="min-w-0">
                        <p class="truncate text-lg font-semibold leading-tight">{{ displayName }}</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ campusName }} &bull; Session {{ displaySession }}</p>
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-8 dark:border-night-border dark:bg-night-card dark:shadow-none">
                    <h2 class="text-2xl font-semibold">Welcome back</h2>
                    <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                        Sign in to your account to continue.
                    </p>

                    <form @submit.prevent="submit" class="mt-7 space-y-5" novalidate>
                        <div>
                            <label for="email" class="mb-1.5 block text-sm font-medium">Email address</label>
                            <div class="relative">
                                <Mail class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    id="email"
                                    v-model="form.email"
                                    type="email"
                                    required
                                    autocomplete="username"
                                    placeholder="you@school.local"
                                    class="w-full rounded-lg border bg-white py-2.5 pl-10 pr-3 text-sm outline-none transition placeholder:text-slate-400 focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20"
                                    :class="form.errors.email ? 'border-red-500' : 'border-slate-300'"
                                />
                            </div>
                            <p v-if="form.errors.email" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ form.errors.email }}</p>
                        </div>

                        <div>
                            <label for="password" class="mb-1.5 block text-sm font-medium">Password</label>
                            <div class="relative">
                                <Lock class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    id="password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your password"
                                    class="w-full rounded-lg border bg-white py-2.5 pl-10 pr-11 text-sm outline-none transition placeholder:text-slate-400 focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20"
                                    :class="form.errors.password ? 'border-red-500' : 'border-slate-300'"
                                />
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 transition hover:text-slate-600 dark:hover:text-slate-200"
                                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                >
                                    <EyeOff v-if="showPassword" class="h-4.5 w-4.5" />
                                    <Eye v-else class="h-4.5 w-4.5" />
                                </button>
                            </div>
                            <p v-if="form.errors.password" class="mt-1.5 text-sm text-red-600 dark:text-red-400">{{ form.errors.password }}</p>
                        </div>

                        <label class="flex cursor-pointer items-center gap-2 text-sm text-slate-600 select-none dark:text-slate-300">
                            <input
                                v-model="form.remember"
                                type="checkbox"
                                class="h-4 w-4 rounded border-slate-300 accent-rose-accent dark:accent-cyan-accent"
                            />
                            Remember me
                        </label>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="flex w-full items-center justify-center gap-2 rounded-lg bg-rose-accent py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-rose-accent-dark focus:outline-none focus:ring-2 focus:ring-rose-accent/40 disabled:cursor-not-allowed disabled:opacity-70 dark:bg-cyan-accent dark:text-night dark:hover:bg-cyan-accent-dark dark:hover:text-white dark:focus:ring-cyan-accent/40"
                        >
                            <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                            {{ form.processing ? 'Signing in…' : 'Sign in' }}
                        </button>
                    </form>
                </div>

                <p class="mt-6 text-center text-xs text-slate-400 dark:text-slate-500">
                    School Management System &bull; Session {{ displaySession }}
                </p>
            </div>
        </main>
    </div>
</template>
