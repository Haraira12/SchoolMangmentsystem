<script setup>
import StaffForm from './Form.vue'

defineProps({
    departments: { type: Array, default: () => [] },
    designations: { type: Array, default: () => [] },
    classSections: { type: Array, default: () => [] },
    subjects: { type: Array, default: () => [] },
    employmentTypes: { type: Array, default: () => [] },
})
</script>

<template>
    <StaffForm :departments="departments" :designations="designations" :class-sections="classSections" :subjects="subjects" :employment-types="employmentTypes" />
</template>
