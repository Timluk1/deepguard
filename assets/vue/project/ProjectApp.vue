<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { createApi } from '../../js/api';
import { ACTIVE_STATUSES, SEVERITIES, formatDate } from '../../js/format';
import RiskBadge from '../components/RiskBadge.vue';
import SeverityBadge from '../components/SeverityBadge.vue';
import StatusBadge from '../components/StatusBadge.vue';
import VulnerabilityTable from './VulnerabilityTable.vue';

const POLL_INTERVAL_MS = 3000;

const props = defineProps({
    projectId: { type: Number, required: true },
    apiUrl: { type: String, required: true },
    vulnerabilitiesUrl: { type: String, required: true },
    scanUrl: { type: String, required: true },
    scanStatusUrl: { type: String, required: true },
    dashboardUrl: { type: String, default: '/dashboard' },
    csrfToken: { type: String, default: '' },
    osvUrlBase: { type: String, default: 'https://osv.dev/vulnerability/' },
});

const api = createApi(props.csrfToken);

const project = ref(null);
const loading = ref(true);
const error = ref('');
const notice = ref('');

const vulnerabilities = ref([]);
const vulnerabilitiesLoading = ref(false);
const vulnerabilitiesError = ref('');
const filters = ref({ severity: '', q: '', sort: 'severity' });

const rescanning = ref(false);
const deleting = ref(false);

let pollTimer = null;
let vulnerabilitiesRequestId = 0;
let unmounted = false;

const isScanActive = computed(() => project.value && ACTIVE_STATUSES.includes(project.value.scanStatus));
const lastScan = computed(() => (project.value ? project.value.lastScan : null));

async function loadProject() {
    try {
        project.value = await api.get(props.apiUrl);
        error.value = '';
    } catch (e) {
        error.value = e.message || 'Не удалось загрузить проект.';
    }
}

async function loadVulnerabilities() {
    const requestId = ++vulnerabilitiesRequestId;
    vulnerabilitiesLoading.value = true;
    vulnerabilitiesError.value = '';
    try {
        const list = await api.get(props.vulnerabilitiesUrl, {
            severity: filters.value.severity,
            q: filters.value.q,
            sort: filters.value.sort,
        });
        if (requestId === vulnerabilitiesRequestId) {
            vulnerabilities.value = list || [];
        }
    } catch (e) {
        if (requestId === vulnerabilitiesRequestId) {
            vulnerabilitiesError.value = e.message || 'Не удалось загрузить уязвимости.';
        }
    } finally {
        if (requestId === vulnerabilitiesRequestId) {
            vulnerabilitiesLoading.value = false;
        }
    }
}

function stopPolling() {
    if (pollTimer !== null) {
        clearTimeout(pollTimer);
        pollTimer = null;
    }
}

function schedulePoll() {
    stopPolling();
    if (!unmounted) {
        pollTimer = setTimeout(poll, POLL_INTERVAL_MS);
    }
}

async function poll() {
    pollTimer = null;
    try {
        const status = await api.get(props.scanStatusUrl);
        if (unmounted || !project.value) {
            return;
        }
        project.value = {
            ...project.value,
            scanStatus: status.status,
            scanStatusLabel: status.statusLabel,
            riskScore: status.riskScore,
            grade: status.grade,
            lastScannedAt: status.lastScannedAt,
        };

        if (ACTIVE_STATUSES.includes(status.status)) {
            schedulePoll();
            return;
        }

        notice.value = status.status === 'done' ? 'Сканирование завершено.' : '';
        await Promise.all([loadProject(), loadVulnerabilities()]);
    } catch (e) {
        // Временная ошибка сети — пробуем ещё раз на следующем тике.
        schedulePoll();
    }
}

async function rescan() {
    if (rescanning.value || isScanActive.value) {
        return;
    }
    rescanning.value = true;
    notice.value = '';
    try {
        await api.post(props.scanUrl);
        project.value = { ...project.value, scanStatus: 'pending', scanStatusLabel: 'В очереди' };
        notice.value = 'Сканирование поставлено в очередь.';
        schedulePoll();
    } catch (e) {
        if (e.status === 409) {
            notice.value = e.message;
            schedulePoll();
        } else {
            error.value = e.message || 'Не удалось запустить сканирование.';
        }
    } finally {
        rescanning.value = false;
    }
}

async function removeProject() {
    if (deleting.value || !project.value) {
        return;
    }
    // eslint-disable-next-line no-alert
    if (!window.confirm(`Удалить проект «${project.value.name}»? Это действие нельзя отменить.`)) {
        return;
    }
    deleting.value = true;
    try {
        await api.del(props.apiUrl);
        window.location.href = props.dashboardUrl;
    } catch (e) {
        error.value = e.message || 'Не удалось удалить проект.';
        deleting.value = false;
    }
}

watch(() => [filters.value.severity, filters.value.q, filters.value.sort], loadVulnerabilities);

onMounted(async () => {
    await Promise.all([loadProject(), loadVulnerabilities()]);
    loading.value = false;
    if (isScanActive.value) {
        schedulePoll();
    }
});

onUnmounted(() => {
    unmounted = true;
    stopPolling();
});
</script>

<template>
    <div class="project">
        <div v-if="loading" class="text-muted">Загрузка…</div>

        <div v-else-if="!project" class="flash flash--error">{{ error || 'Проект не найден.' }}</div>

        <template v-else>
            <header class="card project__header">
                <div class="project__heading">
                    <h1 class="project__title">{{ project.name }}</h1>
                    <p v-if="project.description" class="project__description">{{ project.description }}</p>
                    <div class="project__meta">
                        <span>{{ project.ecosystemLabel || project.ecosystem }}</span>
                        <span>·</span>
                        <span>{{ project.dependenciesCount }} зависимостей</span>
                        <span>·</span>
                        <span>Создан: {{ formatDate(project.createdAt, false) }}</span>
                        <span>·</span>
                        <span>Последняя проверка: {{ formatDate(project.lastScannedAt) }}</span>
                    </div>
                </div>

                <div class="project__risk">
                    <RiskBadge :score="project.riskScore" :grade="project.grade" large />
                    <StatusBadge :status="project.scanStatus" />
                </div>

                <div class="project__actions">
                    <button
                        type="button"
                        class="btn btn--primary"
                        :disabled="rescanning || isScanActive"
                        @click="rescan"
                    >
                        {{ isScanActive ? 'Сканирование…' : 'Пересканировать' }}
                    </button>
                    <button
                        type="button"
                        class="btn btn--danger"
                        :disabled="deleting"
                        @click="removeProject"
                    >
                        Удалить проект
                    </button>
                </div>
            </header>

            <div v-if="error" class="flash flash--error">{{ error }}</div>
            <div v-if="notice" class="flash flash--success">{{ notice }}</div>

            <div
                v-if="lastScan && lastScan.status === 'failed' && lastScan.errorMessage"
                class="flash flash--warning"
            >
                Последнее сканирование завершилось с ошибкой: {{ lastScan.errorMessage }}
            </div>

            <section class="card project__summary">
                <SeverityBadge
                    v-for="severity in SEVERITIES"
                    :key="severity"
                    :severity="severity"
                    :count="project.vulnerabilities[severity] || 0"
                />
                <span v-if="lastScan && lastScan.status === 'done'" class="text-muted project__new">
                    Новых в последнем скане: {{ lastScan.newVulnerabilitiesCount }}
                </span>
            </section>

            <VulnerabilityTable
                v-model:severity="filters.severity"
                v-model:query="filters.q"
                v-model:sort="filters.sort"
                :vulnerabilities="vulnerabilities"
                :loading="vulnerabilitiesLoading"
                :error="vulnerabilitiesError"
                :osv-url-base="osvUrlBase"
            />
        </template>
    </div>
</template>

<style scoped lang="scss">
.project {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.project__header {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    gap: 1rem 2rem;
}

.project__heading {
    flex: 1 1 320px;
    min-width: 0;
}

.project__title {
    margin: 0 0 0.25rem;
    overflow-wrap: anywhere;
}

.project__description {
    margin: 0 0 0.5rem;
    white-space: pre-wrap;
}

.project__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 0.4rem;
    font-size: 0.9rem;
    opacity: 0.8;
}

.project__risk {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.5rem;
}

.project__actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
}

.project__summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem;
}

.project__new {
    margin-left: auto;
}
</style>
