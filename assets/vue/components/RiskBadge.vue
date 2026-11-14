<script setup>
import { computed } from 'vue';

const props = defineProps({
    score: { type: Number, default: null },
    grade: { type: String, default: null },
    large: { type: Boolean, default: false },
});

const hasScore = computed(() => props.score !== null && !!props.grade);
const modifier = computed(() => (hasScore.value ? `risk--${props.grade.toLowerCase()}` : ''));
const title = computed(() => (hasScore.value
    ? `Оценка риска: ${props.score} из 100 (класс ${props.grade})`
    : 'Риск ещё не оценён'));
</script>

<template>
    <!-- Стили .risk / .risk--a…f / .risk--lg — глобальные (assets/styles/components/_badge.scss) -->
    <span class="risk" :class="[modifier, { 'risk--lg': large }]" :title="title">
        <template v-if="hasScore">{{ grade }} · {{ score }}</template>
        <template v-else>—</template>
    </span>
</template>
