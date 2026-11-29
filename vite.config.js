import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/charts/index.js',
                'resources/js/visualize/index.js',
                'resources/js/reports/index.js',
                'resources/js/zones/index.js',
                'resources/js/admin/map-preview.js',
                'resources/js/surveyjs/form.js',
                'resources/js/surveyjs/creator.js',
            ],
            refresh: true,
            fonts: [
                bunny('Nunito Sans', {
                    weights: [400, 500, 600, 700, 800],
                }),
                bunny('IBM Plex Mono', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
