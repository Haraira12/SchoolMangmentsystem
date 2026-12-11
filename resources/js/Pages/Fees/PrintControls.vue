<script setup>
import { router, usePage } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { Printer } from 'lucide-vue-next'
import { btnGhost, btnPrimary, checkCls, inputCls, labelize } from './shared'
import { copiesFromSettings, paperFromSettings, resolvePrintSettings } from '../../printSettings'

const props = defineProps({
    print: { type: Object, default: () => ({}) },
    showCopies: { type: Boolean, default: true },
    printSettings: { type: Object, default: null },
})
const ps = resolvePrintSettings(props.printSettings, usePage().props)
const paper = ref(props.print?.paper ?? paperFromSettings(ps) ?? 'a4')
const paperOptions = computed(() => {
    const opts = [{ value: 'a4', label: 'A4' }, { value: 'thermal', label: 'Thermal (80mm)' }]
    if (paper.value && !opts.some((o) => o.value === paper.value)) {
        opts.unshift({ value: paper.value, label: labelize(paper.value) })
    }
    return opts
})
const normalizeCopy = (copy) => String(copy).trim().toLowerCase().replace(/\s+copy$/, '')
const initialCopies = computed(() => {
    const c = props.print?.copies
    const list = Array.isArray(c) ? c : typeof c === 'string' && c ? c.split(',') : (copiesFromSettings(ps) ?? ['school', 'student', 'bank'])
    return list.map(normalizeCopy).filter((copy) => ['school', 'student', 'bank'].includes(copy))
})
const copies = ref([...initialCopies.value])
const copyOptions = [
    { value: 'school', label: 'School Copy' },
    { value: 'student', label: 'Student Copy' },
    { value: 'bank', label: 'Bank Copy' },
]
function doPrint() { window.print() }
function applyQuery() {
    const url = new URL(window.location.href)
    const params = Object.fromEntries(url.searchParams.entries())
    params.paper = paper.value
    if (props.showCopies) params.copies = copies.value.join(',') || 'school'
    router.get(url.pathname, params, { preserveScroll: true, replace: true })
}
</script>

<template>
    <div class="mb-4 flex flex-wrap items-center gap-x-5 gap-y-2 rounded-xl border border-slate-200 bg-white p-3 text-sm shadow-sm print:hidden dark:border-night-border dark:bg-night-card">
        <span class="flex items-center gap-2">
            <span class="font-medium">Paper</span>
            <select v-model="paper" :class="inputCls" @change="applyQuery">
                <option v-for="o in paperOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
        </span>
        <span v-if="showCopies" class="flex flex-wrap items-center gap-3">
            <span class="font-medium">Copies</span>
            <label v-for="c in copyOptions" :key="c.value" class="flex items-center gap-1.5">
                <input v-model="copies" type="checkbox" :value="c.value" :class="checkCls" @change="applyQuery" /> {{ c.label }}
            </label>
        </span>
        <span class="ml-auto flex gap-2">
            <button type="button" :class="btnGhost" @click="router.back()">Back</button>
            <button type="button" :class="btnPrimary" @click="doPrint"><Printer class="h-4 w-4" /> Print</button>
        </span>
    </div>
</template>
