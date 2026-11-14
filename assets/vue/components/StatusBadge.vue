<script setup>
import { computed } from 'vue';
import { STATUS_LABELS } from '../../js/format';

const props = defineProps({
    status: { type: String, required: true },
});

const label = computed(() => STATUS_LABELS[props.status] || props.status);
</script>

<template>
    <!-- Стили .status / .status--* — глобальные (assets/styles/components/_badge.scss) -->
    <span class="status" :class="`status--${status}`">{{ label }}</span>
</template>
