<script setup>
import { onMounted, ref } from 'vue';
import { createApi } from '../../js/api';
import StatsSummary from './StatsSummary.vue';
import ProjectCard from './ProjectCard.vue';

const props = defineProps({
    apiUrl: { type: String, required: true },
    statsUrl: { type: String, required: true },
    csrfToken: { type: String, default: '' },
    newProjectUrl: { type: String, required: true },
    /** URL страницы проекта с id = 0, например /projects/0 */
    projectUrlTemplate: { type: String, required: true },
});

const api = createApi(props.csrfToken);

const projects = ref([]);
const stats = ref(null);
const loading = ref(true);
const error = ref('');

function projectUrl(id) {
    return props.projectUrlTemplate.replace(/\/0$/, `/${id}`);
}

async function load() {
    loading.value = true;
    error.value = '';
    try {
        const [projectList, summary] = await Promise.all([
            api.get(props.apiUrl),
            api.get(props.statsUrl),
        ]);
        projects.value = projectList || [];
        stats.value = summary;
    } catch (e) {
        error.value = e.message || 'Не удалось загрузить проекты.';
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <div class="dashboard">
        <div v-if="loading" class="text-muted">Загрузка…</div>

        <div v-else-if="error" class="flash flash--error">
            {{ error }}
            <button type="button" class="btn btn--small" @click="load">Повторить</button>
        </div>

        <template v-else>
            <StatsSummary v-if="stats && projects.length" :stats="stats" />

            <div v-if="!projects.length" class="card dashboard__empty">
                <h2>Проектов пока нет</h2>
                <p class="text-muted">
                    Загрузите composer.lock или package-lock.json — DepGuard найдёт уязвимые зависимости.
                </p>
                <a class="btn btn--primary" :href="newProjectUrl">Создать проект</a>
            </div>

            <div v-else class="dashboard__grid">
                <ProjectCard
                    v-for="project in projects"
                    :key="project.id"
                    :project="project"
                    :url="projectUrl(project.id)"
                />
            </div>
        </template>
    </div>
</template>

<style scoped lang="scss">
.dashboard__grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
    gap: 1rem;
    margin-top: 1.5rem;
}

.dashboard__empty {
    text-align: center;
    padding: 2.5rem 1.5rem;
}
</style>
