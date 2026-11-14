<script setup>
import { computed } from 'vue';
import { SEVERITY_LABELS } from '../../js/format';

const props = defineProps({
    severity: { type: String, required: true },
    /** Если задано — показывается счётчик вместо подписи. */
    count: { type: Number, default: null },
    /** Короткая форма (только первая буква уровня), для компактных счётчиков. */
    compact: { type: Boolean, default: false },
});

const key = computed(() => (SEVERITY_LABELS[props.severity] ? props.severity : 'UNKNOWN'));
const label = computed(() => SEVERITY_LABELS[key.value]);
const modifier = computed(() => `badge--${key.value.toLowerCase()}`);
const isEmpty = computed(() => props.count === 0);
</script>

<template>
    <span
        class="badge"
        :class="[modifier, { 'badge--empty': isEmpty }]"
        :title="count !== null ? `${label}: ${count}` : label"
    >
        <template v-if="count !== null">
            <span class="badge__label">{{ compact ? label.charAt(0) : label }}</span>
            <span class="badge__count">{{ count }}</span>
        </template>
        <template v-else>{{ label }}</template>
    </span>
</template>

<style scoped lang="scss">
.badge__count {
    margin-left: 0.35em;
    font-weight: 700;
}

.badge--empty {
    opacity: 0.45;
}
</style>
