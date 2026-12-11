<script setup>
import { usePage } from '@inertiajs/vue3'
import { computed } from 'vue'
import { resolvePrintSettings } from '../../printSettings'

const props = defineProps({
    school: { type: Object, default: () => ({}) },
    branch: { type: Object, default: () => ({}) },
    title: { type: String, default: '' },
    copyLabel: { type: String, default: '' },
    thermal: { type: Boolean, default: false },
    // Step 9 Print Settings; falls back to the shared printSettings prop.
    printSettings: { type: Object, default: null },
})
const page = usePage()
const ps = computed(() => resolvePrintSettings(props.printSettings, page.props))
const logoUrl = computed(() => ps.value?.print_logo_url ?? props.school?.logo_url ?? null)
const accent = computed(() => (/^#[0-9a-f]{3,8}$/i.test(ps.value?.accent_color ?? '') ? ps.value.accent_color : null))
const initial = computed(() => (props.school?.name ?? '').trim().charAt(0).toUpperCase() || '?')
const contactLine = computed(() => [props.branch?.address ?? props.school?.address, props.branch?.phone ?? props.school?.phone, props.branch?.email ?? props.school?.email].filter(Boolean).join(' · '))
const branchLine = computed(() => [
    props.branch?.name ? props.branch.name + (props.branch?.code ? ` (${props.branch.code})` : '') : '',
    (props.branch?.session ?? props.school?.session) ? 'Session ' + (props.branch?.session ?? props.school?.session) : '',
].filter(Boolean).join(' · '))
</script>

<template>
    <div class="border-b-2 pb-3 text-center" :class="thermal ? 'pb-2' : ''" :style="{ borderColor: accent ?? '#1e293b' }">
        <div class="flex items-center justify-center gap-3">
            <img v-if="logoUrl" :src="logoUrl" alt="" :class="thermal ? 'h-10 w-10' : 'h-14 w-14'" class="shrink-0 rounded-lg object-contain" />
            <span v-else :class="thermal ? 'h-10 w-10 text-lg' : 'h-14 w-14 text-2xl'" class="flex shrink-0 items-center justify-center rounded-lg font-bold text-white" :style="{ backgroundColor: accent ?? '#1e293b' }">{{ initial }}</span>
            <div class="min-w-0 text-left">
                <p :class="thermal ? 'text-base' : 'text-2xl'" class="font-bold leading-tight" :style="{ color: accent ?? '#0f172a' }">{{ school?.name ?? 'School' }}</p>
                <p v-if="branchLine" :class="thermal ? 'text-[11px]' : 'text-sm'" class="text-slate-600">{{ branchLine }}</p>
                <p v-if="contactLine" :class="thermal ? 'text-[11px]' : 'text-xs'" class="text-slate-500">{{ contactLine }}</p>
                <p v-if="ps?.header_text" :class="thermal ? 'text-[11px]' : 'text-xs'" class="text-slate-500">{{ ps.header_text }}</p>
            </div>
        </div>
        <div class="mt-2 flex items-center justify-between">
            <span :class="thermal ? 'text-xs' : 'text-sm'" class="font-semibold uppercase tracking-wide" :style="{ color: accent ?? '#1e293b' }">{{ title }}</span>
            <span v-if="copyLabel" class="rounded border px-2 py-0.5 text-[11px] font-semibold uppercase tracking-wide" :style="{ borderColor: accent ?? '#94a3b8', color: accent ?? '#334155' }">{{ copyLabel }}</span>
        </div>
    </div>
</template>
