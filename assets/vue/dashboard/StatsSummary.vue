<script setup>
import RiskBadge from '../components/RiskBadge.vue';
import SeverityBadge from '../components/SeverityBadge.vue';
import { SEVERITIES } from '../../js/format';

defineProps({
    stats: { type: Object, required: true },
});
</script>

<template>
    <section class="card stats">
        <div class="stats__item">
            <span class="stats__value">{{ stats.projects }}</span>
            <span class="stats__label">проектов</span>
        </div>
        <div class="stats__item">
            <span class="stats__value">{{ stats.dependencies }}</span>
            <span class="stats__label">зависимостей</span>
        </div>
        <div class="stats__item">
            <span class="stats__value">{{ stats.vulnerabilities }}</span>
            <span class="stats__label">уникальных уязвимостей</span>
        </div>
        <div class="stats__item">
            <RiskBadge :score="stats.avgRisk" :grade="stats.avgGrade" large />
            <span class="stats__label">средний риск</span>
        </div>

        <div class="stats__severities">
            <SeverityBadge
                v-for="severity in SEVERITIES"
                :key="severity"
                :severity="severity"
                :count="stats.bySeverity[severity] || 0"
            />
        </div>

        <p v-if="stats.running || stats.pending || stats.failed" class="stats__statuses text-muted">
            <span v-if="stats.running">Сканируется: {{ stats.running }}. </span>
            <span v-if="stats.pending">В очереди: {{ stats.pending }}. </span>
            <span v-if="stats.failed">С ошибкой: {{ stats.failed }}.</span>
        </p>
    </section>
</template>

<style scoped lang="scss">
.stats {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 1.5rem 2.5rem;
}

.stats__item {
    display: flex;
    flex-direction: column;
}

.stats__value {
    font-size: 1.6rem;
    font-weight: 800;
}

.stats__label {
    font-size: 0.85rem;
    opacity: 0.75;
}

.stats__severities {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
}

.stats__statuses {
    flex-basis: 100%;
    margin: 0;
}
</style>
