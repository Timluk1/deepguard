import { createApp } from 'vue';
import ProjectApp from './vue/project/ProjectApp.vue';

const el = document.getElementById('project-app');

if (el) {
    const {
        projectId,
        apiUrl,
        vulnerabilitiesUrl,
        scanUrl,
        scanStatusUrl,
        dashboardUrl,
        csrfToken,
        osvUrlBase,
    } = el.dataset;

    createApp(ProjectApp, {
        projectId: Number(projectId),
        apiUrl,
        vulnerabilitiesUrl,
        scanUrl,
        scanStatusUrl,
        dashboardUrl,
        csrfToken,
        osvUrlBase,
    }).mount(el);
}
