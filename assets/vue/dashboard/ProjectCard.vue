<script setup>
import { computed } from 'vue';
import RiskBadge from '../components/RiskBadge.vue';
import SeverityBadge from '../components/SeverityBadge.vue';
import StatusBadge from '../components/StatusBadge.vue';
import { SEVERITIES, formatDate, plural } from '../../js/format';

const props = defineProps({
    project: { type: Object, required: true },
    url: { type: String, required: true },
});

const total = computed(() => SEVERITIES.reduce(
    (sum, severity) => sum + (props.project.vulnerabilities[severity] || 0),
    0,
));
</script>

<template>
    <article class="card project-card">
        <header class="project-card__header">
            <h2 class="project-card__title">
                <a :href="url">{{ project.name }}</a>
            </h2>
            <RiskBadge :score="project.riskScore" :grade="project.grade" />
        </header>

        <div class="project-card__meta">
            <span class="project-card__ecosystem">{{ project.ecosystemLabel || project.ecosystem }}</span>
            <StatusBadge :status="project.scanStatus" />
        </div>

        <p class="project-card__summary text-muted">
            {{ project.dependenciesCount }}
            {{ plural(project.dependenciesCount, ['зависимость', 'зависимости', 'зависимостей']) }},
            {{ total }} {{ plural(total, ['уязвимость', 'уязвимости', 'уязвимостей']) }}
        </p>

        <div class="project-card__severities">
            <SeverityBadge
                v-for="severity in SEVERITIES"
                :key="severity"
                :severity="severity"
                :count="project.vulnerabilities[severity] || 0"
                compact
            />
        </div>

        <footer class="project-card__footer">
            <span class="text-muted">Проверен: {{ formatDate(project.lastScannedAt) }}</span>
            <a class="btn btn--small" :href="url">Открыть</a>
        </footer>
    </article>
</template>

<style scoped lang="scss">
.project-card {
    display: flex;
    flex-direction: column;
    gap: 0.75rem;
}

.project-card__header,
.project-card__meta,
.project-card__footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.5rem;
}

.project-card__title {
    margin: 0;
    font-size: 1.15rem;
    overflow-wrap: anywhere;
}

.project-card__summary {
    margin: 0;
}

.project-card__severities {
    display: flex;
    flex-wrap: wrap;
    gap: 0.3rem;
}

.project-card__footer {
    margin-top: auto;
    font-size: 0.85rem;
}
</style>
