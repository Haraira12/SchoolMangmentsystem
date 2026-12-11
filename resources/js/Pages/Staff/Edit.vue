<script setup>
import StaffForm from './Form.vue'

defineProps({
    staff: { type: Object, required: true },
    departments: { type: Array, default: () => [] },
    designations: { type: Array, default: () => [] },
    classSections: { type: Array, default: () => [] },
    subjects: { type: Array, default: () => [] },
    employmentTypes: { type: Array, default: () => [] },
})
</script>

<template>
    <StaffForm :staff="staff" :departments="departments" :designations="designations" :class-sections="classSections" :subjects="subjects" :employment-types="employmentTypes" />
</template>
