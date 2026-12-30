import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/u01.css', 'resources/css/pda-terminal.css', 'resources/js/pda-terminal.js', 'resources/css/dispatch-manifests.css', 'resources/css/order-presentation.css', 'resources/js/warehouse-visual/index.js', 'resources/js/warehouse-designer/index.js', 'resources/js/capacity-planning/index.js', 'resources/css/training.css'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: [
                '**/storage/app/codex-edge-profile/**',
                '**/storage/framework/**',
                '**/storage/logs/**',
                '**/vendor/**',
                '**/node_modules/**',
            ],
        },
    },
});
