import { createApp } from 'vue';
import DashboardApp from './vue/dashboard/DashboardApp.vue';

const el = document.getElementById('dashboard-app');

if (el) {
    const { apiUrl, statsUrl, csrfToken, newProjectUrl, projectUrlTemplate } = el.dataset;

    createApp(DashboardApp, {
        apiUrl,
        statsUrl,
        csrfToken,
        newProjectUrl,
        projectUrlTemplate,
    }).mount(el);
}
