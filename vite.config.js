import { defineConfig } from 'vite';
import symfonyPlugin from 'vite-plugin-symfony';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        vue(),
        symfonyPlugin(),
    ],
    build: {
        // Картинки из assets/images не инлайнятся в data:-URL, чтобы попасть в manifest.json
        // и быть доступными в Twig через {{ asset('assets/images/…', 'vite') }}.
        assetsInlineLimit: 0,
        rollupOptions: {
            input: {
                app: './assets/app.js',
                dashboard: './assets/dashboard.js',
                project: './assets/project.js',
            },
        },
    },
});
