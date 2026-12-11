<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { useForm } from '@inertiajs/vue3'
import { LoaderCircle } from 'lucide-vue-next'

const props = defineProps({
    user: { type: Object, required: true },
})

const form = useForm({
    name: props.user.name,
    email: props.user.email,
})
</script>

<template>
    <AppLayout>
        <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">My Profile</h1>
        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Your account details. Your role is assigned by the Super Admin.</p>

        <div class="mt-4 max-w-2xl rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <div class="flex items-center gap-3">
                <span class="flex h-14 w-14 items-center justify-center rounded-full bg-rose-accent text-lg font-bold text-white dark:bg-cyan-accent dark:text-night">{{ user.initials }}</span>
                <div>
                    <p class="font-semibold">{{ user.name }}</p>
                    <p class="text-sm text-slate-500 dark:text-slate-400">{{ user.email }}</p>
                    <p class="mt-1 flex flex-wrap gap-1">
                        <span v-for="r in user.roles" :key="r" class="rounded-full bg-rose-50 px-2 py-0.5 text-xs font-medium capitalize text-rose-accent ring-1 ring-rose-100 dark:bg-rose-accent/10 dark:text-rose-300 dark:ring-rose-accent/30">{{ r.replace(/_/g, ' ') }}</span>
                    </p>
                </div>
            </div>

            <form @submit.prevent="form.put('/profile')" class="mt-4 space-y-4">
                <div>
                    <label for="name" class="mb-1.5 block text-sm font-medium">Name</label>
                    <input id="name" v-model="form.name" type="text" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none transition focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20" />
                    <p v-if="form.errors.name" class="mt-1.5 text-sm text-red-600">{{ form.errors.name }}</p>
                </div>
                <div>
                    <label for="email" class="mb-1.5 block text-sm font-medium">Email address</label>
                    <input id="email" v-model="form.email" type="email" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-sm outline-none transition focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20" />
                    <p v-if="form.errors.email" class="mt-1.5 text-sm text-red-600">{{ form.errors.email }}</p>
                </div>
                <button type="submit" :disabled="form.processing" class="inline-flex items-center gap-2 rounded-lg bg-rose-accent px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-accent-dark disabled:opacity-70 dark:bg-cyan-accent dark:text-night dark:hover:bg-cyan-accent-dark dark:hover:text-white">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    Save changes
                </button>
            </form>
        </div>
    </AppLayout>
</template>
