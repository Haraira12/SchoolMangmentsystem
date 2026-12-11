<script setup>
import AppLayout from '../../Layouts/AppLayout.vue'
import { useForm } from '@inertiajs/vue3'
import { Eye, EyeOff, LoaderCircle } from 'lucide-vue-next'
import { ref } from 'vue'

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
})
const show = ref({ current: false, next: false, confirm: false })

const inputCls = 'w-full rounded-lg border border-slate-300 bg-white py-2.5 pl-3 pr-11 text-sm outline-none transition focus:border-rose-accent focus:ring-2 focus:ring-rose-accent/20 dark:border-night-border dark:bg-night-page dark:focus:border-cyan-accent dark:focus:ring-cyan-accent/20'
</script>

<template>
    <AppLayout>
        <h1 class="text-xl font-semibold text-[#4C0519] dark:text-slate-100">Change Password</h1>
        <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">Use at least 8 characters. You will stay signed in after changing it.</p>

        <div class="mt-4 max-w-2xl rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-night-border dark:bg-night-card">
            <form @submit.prevent="form.put('/profile/password', { onSuccess: () => form.reset() })" class="space-y-4">
                <div v-for="(field, key) in { current: ['current_password', 'Current password'], next: ['password', 'New password'], confirm: ['password_confirmation', 'Confirm new password'] }" :key="key">
                    <label :for="field[0]" class="mb-1.5 block text-sm font-medium">{{ field[1] }}</label>
                    <div class="relative">
                        <input :id="field[0]" v-model="form[field[0]]" :type="show[key] ? 'text' : 'password'" required autocomplete="off" :class="inputCls" />
                        <button type="button" @click="show[key] = !show[key]" class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded p-1 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" :aria-label="show[key] ? 'Hide password' : 'Show password'">
                            <EyeOff v-if="show[key]" class="h-4 w-4" />
                            <Eye v-else class="h-4 w-4" />
                        </button>
                    </div>
                    <p v-if="form.errors[field[0]]" class="mt-1.5 text-sm text-red-600">{{ form.errors[field[0]] }}</p>
                </div>
                <button type="submit" :disabled="form.processing" class="inline-flex items-center gap-2 rounded-lg bg-rose-accent px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-rose-accent-dark disabled:opacity-70 dark:bg-cyan-accent dark:text-night dark:hover:bg-cyan-accent-dark dark:hover:text-white">
                    <LoaderCircle v-if="form.processing" class="h-4 w-4 animate-spin" />
                    Change password
                </button>
            </form>
        </div>
    </AppLayout>
</template>
